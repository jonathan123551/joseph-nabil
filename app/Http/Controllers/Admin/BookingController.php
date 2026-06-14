<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateTicketImageJob;
use App\Jobs\SendWhatsAppTicketTemplateJob;
use App\Models\Booking;
use App\Models\Theater;
use App\Models\Ticket;
use Cloudinary\Configuration\Configuration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class BookingController extends Controller
{
    public function __construct()
    {
        Configuration::instance([
            'cloud' => [
                'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
                'api_key' => env('CLOUDINARY_API_KEY'),
                'api_secret' => env('CLOUDINARY_API_SECRET'),
            ],
            'url' => ['secure' => true],
        ]);
    }

    public function index(Request $request)
    {
        // The index page only needs ticket *counts* (total + sent) — not
        // the full ticket rows or their seat assignments.  withCount adds
        // two cheap SQL sub-selects instead of hydrating thousands of
        // Ticket + BookingSeat models that the Blade loop never reads.
        $bookings = Booking::with(['showTime.show'])
            ->withCount([
                'tickets',
                'tickets as tickets_sent_count' => fn ($q) => $q->where('whatsapp_sent', true),
                // Undelivered tickets whose last send attempt failed — drives
                // the "failed" delivery badge, the failed filter, and the
                // dashboard metric. (pending/in-flight tickets are neither
                // sent nor failed.)
                'tickets as tickets_failed_count' => fn ($q) => $q
                    ->where('whatsapp_sent', false)
                    ->where('delivery_status', 'failed'),
            ])
            ->latest()
            ->get();

        return view('admin.bookings.index', compact('bookings'));
    }

    public function show(Booking $booking)
    {
        // Eager-load each ticket's bookingSeat so the per-ticket row in the
        // booking-details view can display the assigned section+seat beside
        // the attendee name.
        $booking->load('showTime.show', 'tickets.bookingSeat');

        return view('admin.bookings.show', compact('booking'));
    }

    /* =======================
     |  APPROVE BOOKING
     ======================= */
    public function approve(Booking $booking)
    {
        if ($booking->status === 'approved') {
            return back()->with('status', 'الحجز معتمد بالفعل');
        }

        $booking->load('showTime.show', 'tickets');

        $show = $booking->showTime?->show;

        if (! $show || ! $show->ticket_template_path) {
            return back()->with('status', 'لا يوجد قالب تذكرة لهذا العرض');
        }

        $booking->update([
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        // Build each ticket's QR image ahead of time (idempotent on
        // qr_image_path) so it's ready in Cloudinary by the time the
        // customer taps "استلام التذكرة". The heavy GD + Cloudinary work
        // no longer blocks the admin's request.
        foreach ($booking->tickets as $ticket) {
            GenerateTicketImageJob::dispatch($ticket->id)->onQueue('high');
        }

        // ONE template per UNIQUE phone — not one per ticket. A 50-ticket
        // booking on the same number now sends a single "استلام التذكرة"
        // template instead of 50 identical ones. The customer's single tap
        // then drains every remaining ticket for that phone (see
        // WhatsAppWebhookController::handle).
        $uniquePhones = $booking->tickets
            ->pluck('phone')
            ->map(fn ($phone) => preg_replace('/[^0-9]/', '', (string) $phone))
            ->filter()
            ->unique()
            ->values();

        foreach ($uniquePhones as $phone) {
            SendWhatsAppTicketTemplateJob::dispatch($phone)->onQueue('high');
        }

        return redirect()
            ->route('admin.bookings.show', $booking->id)
            ->with('status', 'تم اعتماد الحجز وإرسال رسالة الاستلام ✅');
    }

    /* =======================
     | TEMPLATE
     ======================= */
    public function sendTicketTemplate($phone)
    {
        $phone = preg_replace('/[^0-9]/', '', $phone);

        $response = Http::withToken(env('WHATSAPP_TOKEN'))->post(
            'https://graph.facebook.com/v23.0/'.env('WHATSAPP_PHONE_ID').'/messages',
            [
                'messaging_product' => 'whatsapp',
                'to' => $phone,
                'type' => 'template',
                'template' => [
                    'name' => config('whatsapp.ticket_template'),
                    'language' => [
                        'code' => config('whatsapp.ticket_template_lang'),
                    ],
                    'components' => [], // 🔥 مهم جداً
                ],
            ]
        );

        // Capture Graph API response so silent Meta-side failures (e.g.
        // template not approved, language mismatch, 24h window issues for
        // followup sends) surface in Railway logs instead of being
        // discarded by the fire-and-forget HTTP call.
        //
        // body_raw is the response body as a raw string — needed because
        // Monolog truncates deeply nested error objects to the placeholder
        // "Over 9 levels deep, aborting normalization" when normalizing
        // them into the structured `body` field.
        \Log::info('WA OUTBOUND TEMPLATE', [
            'phone' => $phone,
            'status' => $response->status(),
            'ok' => $response->successful(),
            'body' => $response->json(),
            'body_raw' => $response->body(),
        ]);
    }

    /* =======================
     | SEND IMAGE
     |
     | Sends the customer's QR ticket as a WhatsApp image with a
     | cinematic confirmation caption. The QR PNG is uploaded to
     | Cloudinary by approve(); here we just stream that URL through
     | whatsAppMediaUrl() (see below) so Meta receives a properly
     | sized JPEG. The caption is built by buildTicketCaption() —
     | the ticket's booking / showTime / seat are looked up by
     | reference here so the existing call sites don't need to know
     | about the new dynamic fields.
     ======================= */
    public function sendWhatsAppTicket($phone, $imageUrl, $reference, $full_name, $showTimeText)
    {
        $phone = preg_replace('/[^0-9]/', '', $phone);

        // WhatsApp Cloud API rejects images larger than 5 MB. The ticket
        // PNGs we upload to Cloudinary in approve() are commonly 5–6 MB
        // at full resolution (2159×2699), which causes Meta to 200-accept
        // the /messages call and then asynchronously fail delivery with
        // error 131053 ("Media download error") via the statuses webhook.
        // Routing the link through whatsAppMediaUrl() injects a Cloudinary
        // transformation that downsizes the image to JPEG / 2000 px wide /
        // auto-quality — enough to stay well under 5 MB while keeping the
        // QR code legible. The DB still stores the original high-res PNG
        // URL; only the link sent to Meta is rewritten.
        $mediaUrl = $this->whatsAppMediaUrl($imageUrl);

        // Resolve the ticket by its `ticket_code` so we can render the
        // structured caption (show date, show time, seat label).
        // Falls back to a name-only caption if the lookup misses — e.g.
        // for legacy resends where the reference doesn't map to a row.
        $ticket = Ticket::with(['booking.showTime', 'booking.seats', 'bookingSeat'])
            ->where('ticket_code', $reference)
            ->first();

        $caption = $this->buildTicketCaption($ticket, $full_name);

        $response = Http::withToken(env('WHATSAPP_TOKEN'))->post(
            'https://graph.facebook.com/v23.0/'.env('WHATSAPP_PHONE_ID').'/messages',
            [
                'messaging_product' => 'whatsapp',
                'to' => $phone,
                'type' => 'image',
                'image' => [
                    'link' => $mediaUrl,
                    'caption' => $caption,
                ],
            ]
        );

        // Capture Graph API response so failures surface in Railway logs.
        // Freeform image sends are gated by the 24h customer service window
        // and will be rejected with code 131047 outside that window — making
        // that visible is the only way to debug silent resend failures.
        //
        // body_raw is the response body as a raw string — needed because
        // Monolog truncates deeply nested error objects to the placeholder
        // "Over 9 levels deep, aborting normalization" when normalizing
        // them into the structured `body` field.
        \Log::info('WA OUTBOUND IMAGE', [
            'phone' => $phone,
            'status' => $response->status(),
            'ok' => $response->successful(),
            'body' => $response->json(),
            'body_raw' => $response->body(),
            'link' => $mediaUrl,
        ]);
    }

    /* =======================
     | CAPTION BUILDER
     |
     | Builds the cinematic ticket caption sent next to the QR image.
     | Only customer name, show date, show time and seat label are
     | dynamic — the movie title and the surrounding flavour text are
     | intentionally hardcoded so the brand voice stays consistent.
     ======================= */
    private function buildTicketCaption(?Ticket $ticket, ?string $fallbackName = null): string
    {
        $customerName = trim((string) ($ticket?->name ?? $fallbackName ?? ''));
        $showTime = $ticket?->booking?->showTime;

        $showDate = $showTime?->date
            ? $showTime->date->format('d/m/Y')
            : '';
        $showTimeStr = $showTime?->time
            ? \Carbon\Carbon::parse($showTime->time)->format('h:i A')
            : '';

        $seatLabel = $ticket ? $this->seatLabelForTicket($ticket) : '';
        $seatLine = $seatLabel !== '' ? $seatLabel : '—';

        // Hardcoded film title — per product spec, this stays static.
        $filmTitle = 'قصة حياة الراهب بولس المقاري';

        return "مرحبًا {$customerName} 👋\n\n"
            ."🎬  تم تأكيد حجزك لفيلم العابد \n"
            ."\"{$filmTitle}\" 🎬\n\n"
            ."ننتظركم لنعيش معًا رحلة ممتعة من سيرة الراهب السائح ومبدد الأوجاع بصلواته ✨\n\n"
            ."📅 موعد العرض:\n"
            ."{$showDate}\n\n"
            ."🕔 الساعة:\n"
            ."{$showTimeStr}\n\n"
            ."🎟️ الكرسي:\n"
            ."{$seatLine}\n\n"
            ."⚠️ ملاحظة:\n"
            ."يرجى إحضار التذكرة عند الدخول.\n\n"
            .'✨ بركة أبونا بولس العابد تكون معكم.';
    }

    /* =======================
     | SEAT LABEL
     |
     | Resolves a ticket’s seat to the "صالةA11" / "بلكونB7" format.
     |   • Anba flow: 1 ticket → 1 booking_seat — single label.
     |   • Manual / "other" venue flow: ticket has no booking_seat,
     |     so we fall back to all seats on the parent booking joined
     |     with " • " ("صالةA11 • صالةA12"). Returns '' when no
     |     seats exist (purely-virtual / manual bookings).
     ======================= */
    private function seatLabelForTicket(Ticket $ticket): string
    {
        if ($ticket->booking_seat_id && $ticket->bookingSeat) {
            return $this->formatSeatLabel(
                $ticket->bookingSeat->section,
                $ticket->bookingSeat->row_letter,
                $ticket->bookingSeat->seat_number,
            );
        }

        $booking = $ticket->booking;
        if ($booking && $booking->seats && $booking->seats->isNotEmpty()) {
            return $booking->seats
                ->map(fn ($s) => $this->formatSeatLabel($s->section, $s->row_letter, $s->seat_number))
                ->implode(' • ');
        }

        return '';
    }

    /**
     * Render one seat as "صالةA11" / "بلكونB7". Defensive against
     * missing pieces so we never emit a partial label like "صالةnull".
     */
    private function formatSeatLabel(?string $section, ?string $rowLetter, $seatNumber): string
    {
        $sectionLabel = Theater::SECTION_LABELS[$section] ?? '';
        $row = strtoupper(trim((string) ($rowLetter ?? '')));
        $seat = trim((string) ($seatNumber ?? ''));

        if ($sectionLabel === '' && $row === '' && $seat === '') {
            return '';
        }

        return $sectionLabel.$row.$seat;
    }

    /* =======================
     | CLOUDINARY → WHATSAPP-SAFE URL
     |
     | Inject a Cloudinary transformation between "image/upload/" and the
     | version segment so Meta fetches a downsized JPEG instead of the raw
     | high-res PNG. Non-Cloudinary URLs (or already-transformed URLs)
     | pass through untouched.
     |
     |   /image/upload/v123/...png
     |     → /image/upload/q_auto,f_jpg,w_2000,c_limit/v123/...png
     |
     | q_auto:   automatic quality (Cloudinary chooses lossy level)
     | f_jpg:    deliver JPEG (PNG photographic content is much larger)
     | w_2000:   limit width to 2000 px
     | c_limit:  only downscale; never upscale a smaller original
     ======================= */
    private function whatsAppMediaUrl(string $url): string
    {
        if (! preg_match('#/image/upload/v\d+/#', $url)) {
            return $url;
        }

        return preg_replace(
            '#/image/upload/v#',
            '/image/upload/q_auto,f_jpg,w_2000,c_limit/v',
            $url,
            1
        );
    }

    /* =======================
     | WEBHOOK (استلام التذاكر)
     ======================= */
    public function receiveTicket(Request $request)
    {
        $phone = $request['from'];

        // تنظيف الرقم
        $phone = preg_replace('/[^0-9]/', '', $phone);

        \Log::info('USER CLICKED', ['phone' => $phone]);

        // هات كل التذاكر اللي لسه متبعتتش لنفس الرقم
        $tickets = Ticket::where('phone', $phone)
            ->where('whatsapp_sent', false)
            ->get();

        if ($tickets->isEmpty()) {
            return response()->json(['status' => 'no tickets']);
        }

        foreach ($tickets as $ticket) {

            if (! $ticket->qr_image_path) {
                continue;
            }

            $this->sendWhatsAppTicket(
                $ticket->phone,
                $ticket->qr_image_path,
                $ticket->ticket_code,
                $ticket->name,
                ''
            );

            $ticket->update([
                'whatsapp_sent' => true,
            ]);
        }

        return response()->json(['status' => 'sent']);
    }

    /* =======================
     | REJECT
     ======================= */
    public function reject(Booking $booking)
    {
        if ($booking->status === 'rejected') {
            return back()->with('status', 'الحجز مرفوض بالفعل');
        }

        if ($booking->status === 'approved') {
            return back()->with('status', 'لا يمكن رفض حجز تم اعتماده');
        }

        $booking->update([
            'status' => 'rejected',
            'rejected_at' => now(),
        ]);

        // Release the physical seats so they can be re-booked.
        // tickets.booking_seat_id is SET NULL (nullOnDelete FK) — tickets
        // themselves are preserved with their QR codes + scan history.
        $booking->seats()->delete();

        return redirect()
            ->route('admin.bookings.index')
            ->with('status', 'تم رفض الحجز بنجاح ❌');
    }

    /* =======================
     | TEMPLATE-BASED RESEND (shared)
     |
     | Re-deliver tickets via the approved WhatsApp TEMPLATE
     | (config('whatsapp.ticket_template') === 'ticket_clean_final').
     |
     | A template — NOT a free-form image — is used on EVERY resend path so
     | it works OUTSIDE Meta's 24-hour customer-service window. A customer can
     | request a resend days or weeks after booking; a direct image message
     | would be rejected with error 131047 once that window closes, but an
     | approved template is always deliverable. The customer's tap on the
     | template button reopens the 24h window; WhatsAppWebhookController then
     | drains every still-undelivered ticket for that phone as a QR image.
     |
     | The targeted tickets are reset to 'pending' so the tap re-delivers
     | them. Nothing here regenerates tickets, QR codes, or images — it only
     | re-sends what already exists. The image job's atomic claim still
     | de-dupes against any concurrent tap, so no QR is ever sent twice.
     |
     | @return int number of unique phone numbers a template was queued for
     ======================= */
    private function queueTemplateResend(\Illuminate\Support\Collection $tickets): int
    {
        if ($tickets->isEmpty()) {
            return 0;
        }

        Ticket::whereIn('id', $tickets->pluck('id'))
            ->update(['whatsapp_sent' => false, 'delivery_status' => 'pending']);

        $phones = $tickets
            ->pluck('phone')
            ->map(fn ($phone) => preg_replace('/[^0-9]/', '', (string) $phone))
            ->filter()
            ->unique()
            ->values();

        foreach ($phones as $phone) {
            SendWhatsAppTicketTemplateJob::dispatch($phone)->onQueue('high');
        }

        return $phones->count();
    }

    /* =======================
     | RESEND TICKET (single ticket)
     ======================= */
    public function resendTicket(Request $request, $id)
    {
        $ticket = Ticket::findOrFail($id);

        if (! $ticket->qr_image_path) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['ok' => false, 'reason' => 'no_qr'], 200);
            }

            return back()->with('status', '❌ التذكرة لم يتم إنشاؤها بعد');
        }

        // Resend the approved template to this ticket's phone (24h-window
        // safe). The customer's tap then re-delivers this ticket's QR image.
        $this->queueTemplateResend(collect([$ticket]));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['ok' => true], 200);
        }

        return back()->with('status', '✅ تم إعادة إرسال التذكرة');
    }

    /* =======================
     | RESEND TICKET (whole booking)
     |
     | The admin "إعادة إرسال التذكرة" action on an approved booking. Sends
     | the approved template to every unique phone on the booking so all of
     | its tickets are re-delivered — even if the original booking is weeks
     | old and the 24h window is long closed.
     ======================= */
    public function resendBookingTemplate(Request $request, Booking $booking)
    {
        if ($booking->status !== 'approved') {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['ok' => false, 'reason' => 'not_approved'], 200);
            }

            return back()->with('status', '❌ إعادة الإرسال متاحة للحجوزات المعتمدة فقط');
        }

        $booking->load('tickets');
        $queued = $this->queueTemplateResend($booking->tickets);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['ok' => $queued > 0, 'queued' => $queued], 200);
        }

        return back()->with('status', $queued > 0
            ? '✅ تم إعادة إرسال التذكرة على واتساب'
            : '❌ لا توجد تذاكر لإعادة إرسالها');
    }

    /* =======================
     | BULK RESEND — ALL NOT-YET-RECEIVED TICKETS
     |
     | Resends the approved template for EVERY ticket that has not been
     | received yet (whatsapp_sent = false), across all approved bookings.
     | This deliberately covers BOTH:
     |   • 'failed' tickets (a send attempt was rejected), and
     |   • 'pending' / never-sent tickets (e.g. customers from before the
     |     WhatsApp sender-number change who never got a message at all).
     | Only tickets already received (whatsapp_sent = true) are excluded.
     | One template per unique phone; everything goes through the queue.
     | Pending/rejected bookings have no QR built, so they are excluded.
     ======================= */
    public function resendAllUndelivered(Request $request)
    {
        $tickets = Ticket::where('whatsapp_sent', false)
            ->whereHas('booking', fn ($q) => $q->where('status', 'approved'))
            ->get(['id', 'phone', 'booking_id']);

        $bookingsCount = $tickets->pluck('booking_id')->unique()->count();
        $queued = $this->queueTemplateResend($tickets);

        return back()->with('status', $queued > 0
            ? "✅ تم جدولة إعادة إرسال {$queued} رسالة تذكرة لعدد {$bookingsCount} حجز"
            : 'لا توجد تذاكر غير مستلمة لإعادة إرسالها');
    }

    public function delete($id)
    {
        $booking = Booking::with('tickets')->findOrFail($id);

        // حذف التذاكر
        foreach ($booking->tickets as $ticket) {
            $ticket->delete();
        }

        // حذف الحجز
        $booking->delete();

        return redirect()->route('admin.bookings.index')
            ->with('status', 'تم حذف الحجز بالكامل');
    }

    /* =======================
     | PUBLIC TICKET-BY-REFERENCE LOOKUP
     |
     | Customer-facing self-serve page reachable at GET /ticket/{reference}.
     | Renders one of three variants based on booking status. Intentionally
     | minimal: no admin actions, no payment screenshot, masked phone. The
     | route stays public — same posture as the scanner — so a link sent in
     | a WhatsApp template / email keeps working without auth.
     ======================= */
    public function sendTicketsByReference(string $reference)
    {
        $booking = Booking::with(['tickets', 'seats', 'showTime.show'])
            ->where('reference_code', $reference)
            ->first();

        if (! $booking) {
            // Branded 404 — never throws so we don't leak debug info.
            return response()->view('errors.404', [], 404);
        }

        return view('tickets.show', [
            'booking' => $booking,
            'maskedPhone' => $this->maskPhone($booking->phone),
        ]);
    }

    /* =======================
     | RESEND BY REFERENCE
     |
     | Customer-initiated resend of an approved booking's tickets to the
     | phone already on file. Rate-limited to 1 request / 60s per booking.
     | Never accepts a user-supplied phone number.
     ======================= */
    public function resendByReference(Request $request, string $reference)
    {
        $booking = Booking::with('tickets')
            ->where('reference_code', $reference)
            ->first();

        if (! $booking) {
            return response()->view('errors.404', [], 404);
        }

        // Flash codes (not translated strings) — the view picks the right
        // localized text based on the active language. Keeps this code free
        // of Arabic/English string literals and respects the JS-side i18n
        // system the rest of the app uses.
        $redirect = redirect()->route('tickets.show', ['reference' => $reference]);

        if ($booking->status !== 'approved') {
            return $redirect->with('ticket_lookup_status', 'not_approved');
        }

        $cacheKey = 'ticket_resend:'.$booking->id;
        if (cache()->has($cacheKey)) {
            $secondsLeft = max(1, (int) cache()->get($cacheKey) - now()->timestamp);

            return $redirect
                ->with('ticket_lookup_status', 'cooldown')
                ->with('ticket_lookup_cooldown', $secondsLeft);
        }

        // Customer-initiated resend: re-send the approved template to the
        // phone on file. A template (not a direct image) is used so the resend
        // works even when the original booking is weeks old and the 24h
        // customer-service window is closed — the customer's tap reopens the
        // window and the webhook then redelivers every undelivered QR.
        $queued = $this->queueTemplateResend($booking->tickets);

        // 60-second cooldown — value stored is the unix timestamp at which
        // the cooldown expires, so the UI can show a precise countdown.
        cache()->put($cacheKey, now()->timestamp + 60, now()->addSeconds(60));

        return $redirect->with('ticket_lookup_status', $queued > 0 ? 'success' : 'no_qr');
    }

    /**
     * Mask a phone number to its last 4 digits — `********1234`.
     * Safe to display on a publicly-shareable page.
     */
    private function maskPhone(?string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);
        $len = strlen($digits);
        if ($len <= 4) {
            return $digits;
        }

        return str_repeat('•', max(4, $len - 4)).substr($digits, -4);
    }
}
