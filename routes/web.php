<?php

use App\Http\Controllers\Admin\BookingController as AdminBookingController;
/*
|--------------------------------------------------------------------------
| Controllers (Site)
|--------------------------------------------------------------------------
*/
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ManifestController;
use App\Http\Controllers\Admin\ScannerController;
use App\Http\Controllers\Admin\SeatBlockController;
use App\Http\Controllers\Admin\SettingsController;
/*
|--------------------------------------------------------------------------
| Controllers (Admin)
|--------------------------------------------------------------------------
*/
use App\Http\Controllers\Admin\ShowController as AdminShowController;
use App\Http\Controllers\Admin\ShowTimeController as AdminShowTimeController;
use App\Http\Controllers\Admin\TeamApplicationController as AdminTeamApplicationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ShowController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\WhatsAppWebhookController;
/*
|--------------------------------------------------------------------------
| Controllers (WhatsApp)
|--------------------------------------------------------------------------
*/
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

// Home
Route::get('/', [SiteController::class, 'home'])->name('home');

// Shows
Route::get('/shows', [ShowController::class, 'index'])->name('shows.index');
Route::get('/shows/{show}', [ShowController::class, 'show'])->name('shows.show');

// Booking — 3-step UX for Anba Ruweis (section → seats → form), single-page
// otherwise. The POST endpoint is unchanged; the new GET routes are display-
// only sub-pages of the same booking flow.
Route::get('/book/{showTime}', [BookingController::class, 'create'])
    ->name('bookings.create');
Route::get('/book/{showTime}/seats', [BookingController::class, 'seats'])
    ->name('bookings.seats');
Route::get('/book/{showTime}/form', [BookingController::class, 'form'])
    ->name('bookings.form');
Route::post('/book/{showTime}', [BookingController::class, 'store'])
    ->name('bookings.store');

// POST-redirect-GET landing for booking confirmations. The store() handlers
// 303-redirect here instead of rendering thankyou directly so refresh +
// back-button no longer trigger Safari's "Resubmit form?" prompt and there's
// no risk of an accidental double booking. The URL uses reference_code (the
// same opaque string the customer already sees), so it's shareable but never
// leaks a sequential booking ID.
Route::get('/book/thankyou/{reference}', [BookingController::class, 'thankyou'])
    ->name('bookings.thankyou');

/*
|--------------------------------------------------------------------------
| Public ticket lookup
|--------------------------------------------------------------------------
| Customer-facing "look up my booking by reference" page. Reachable
| without auth so a link from a WhatsApp template / email keeps working.
| The page itself only renders public-safe info (status, show metadata,
| masked phone) and offers a "Resend tickets to WhatsApp" action that
| sends only to the phone already on file, rate-limited to 1/60s.
|--------------------------------------------------------------------------
*/
Route::get('/ticket/{reference}', [AdminBookingController::class, 'sendTicketsByReference'])
    ->name('tickets.show');

Route::post('/ticket/{reference}/resend', [AdminBookingController::class, 'resendByReference'])
    ->middleware('throttle:30,1')
    ->name('tickets.resend');

/*
|--------------------------------------------------------------------------
| WhatsApp Webhook (Meta → Laravel)
|--------------------------------------------------------------------------
*/

// Meta verification (GET)
Route::get('/webhook/whatsapp', [WhatsAppWebhookController::class, 'verify']);

// Incoming messages (POST)
Route::post('/webhook/whatsapp', [WhatsAppWebhookController::class, 'handle']);

/*
|--------------------------------------------------------------------------
| Chatwoot Webhook (Chatwoot → Laravel)
|--------------------------------------------------------------------------
| مهم: ده علشان ميطلعش 404
| هنرجع OK بس حالياً
*/
Route::post('/chatwoot-webhook', function () {
    \Log::info('Chatwoot Webhook Hit');

    return response()->json(['ok' => true]);
});

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
*/
Route::middleware('admin')
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        // Dashboard
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        // 🎭 Team Applications
        Route::get('/team-applications',
            [AdminTeamApplicationController::class, 'index']
        )->name('team_applications.index');

        Route::get('/team-applications/export',
            [AdminTeamApplicationController::class, 'export']
        )->name('team_applications.export');

        // Shows
        Route::get('/shows', [AdminShowController::class, 'index'])->name('shows.index');
        Route::get('/shows/create', [AdminShowController::class, 'create'])->name('shows.create');
        Route::post('/shows', [AdminShowController::class, 'store'])->name('shows.store');
        Route::get('/shows/{show}/edit', [AdminShowController::class, 'edit'])->name('shows.edit');
        Route::put('/shows/{show}', [AdminShowController::class, 'update'])->name('shows.update');
        Route::delete('/shows/{show}', [AdminShowController::class, 'destroy'])->name('shows.destroy');
        Route::post('/shows/{show}/toggle', [AdminShowController::class, 'toggleActive'])
            ->name('shows.toggle');

        // Show Times
        Route::get('/shows/{show}/times', [AdminShowTimeController::class, 'index'])
            ->name('shows.times.index');
        Route::get('/shows/{show}/times/create', [AdminShowTimeController::class, 'create'])
            ->name('shows.times.create');
        Route::post('/shows/{show}/times', [AdminShowTimeController::class, 'store'])
            ->name('shows.times.store');
        Route::get('/shows/{show}/times/{showTime}/edit', [AdminShowTimeController::class, 'edit'])
            ->name('shows.times.edit');
        Route::put('/shows/{show}/times/{showTime}', [AdminShowTimeController::class, 'update'])
            ->name('shows.times.update');
        Route::delete('/shows/{show}/times/{showTime}', [AdminShowTimeController::class, 'destroy'])
            ->name('shows.times.destroy');

        Route::patch(
            '/show-times/{showTime}/update-tickets',
            [AdminShowTimeController::class, 'updateTickets']
        )->name('show-times.update-tickets');
        Route::patch(
            '/shows/{show}/times/{showTime}/toggle',
            [AdminShowTimeController::class, 'toggle']
        )->name('shows.times.toggle');
        // Bookings
        Route::prefix('bookings')->name('bookings.')->group(function () {
            Route::get('/', [AdminBookingController::class, 'index'])->name('index');
            // Bulk: resend the approved template to every undelivered ticket
            // across all approved bookings. Defined before /{booking} so the
            // literal segment isn't captured as a booking id.
            Route::post('/resend-undelivered', [AdminBookingController::class, 'resendAllUndelivered'])
                ->name('resend-undelivered');
            Route::post('/{booking}/approve', [AdminBookingController::class, 'approve'])->name('approve');
            Route::post('/{booking}/reject', [AdminBookingController::class, 'reject'])->name('reject');
            // Whole-booking resend (admin "إعادة إرسال التذكرة") — template-based.
            Route::post('/{booking}/resend', [AdminBookingController::class, 'resendBookingTemplate'])
                ->name('resend');
            Route::get('/{booking}', [AdminBookingController::class, 'show'])->name('show');
        });

        Route::post('/resend-ticket/{id}', [AdminBookingController::class, 'resendTicket'])
            ->name('resend.ticket');

        Route::delete('/admin/booking/{id}', [AdminBookingController::class, 'delete'])
            ->name('booking.delete');
        // 🎭 Anba Ruweis seat management (per show time)
        Route::get('/show-times/{showTime}/seats', [SeatBlockController::class, 'index'])
            ->name('show-times.seats.index');
        Route::post('/show-times/{showTime}/seats/{seat}/toggle', [SeatBlockController::class, 'toggle'])
            ->name('show-times.seats.toggle');
        Route::post('/show-times/{showTime}/seats/bulk-toggle', [SeatBlockController::class, 'bulkToggle'])
            ->name('show-times.seats.bulk-toggle');

        // 📋 Seat Occupancy / Attendee Manifest (read-only event-day view).
        // One page per showtime that maps every physical seat to its
        // attendee. Three operator surfaces (Operations / Floor / Paper)
        // share the same Blade and the same single eager-loaded query
        // (booked seats + admin blocks + full venue layout). CSV export
        // streams the same shape to disk. The .json variant is the live-
        // polling endpoint that keeps the capacity gauge + check-in ✓
        // markers fresh without a full page reload.
        Route::get('/show-times/{showTime}/manifest', [ManifestController::class, 'show'])
            ->name('show-times.manifest');
        Route::get('/show-times/{showTime}/manifest.json', [ManifestController::class, 'showJson'])
            ->name('show-times.manifest.json');
        Route::get('/show-times/{showTime}/manifest/export.csv', [ManifestController::class, 'exportCsv'])
            ->name('show-times.manifest.csv');

        // Payments
        Route::get('/settings/payments', [SettingsController::class, 'editPayments'])
            ->name('settings.payments.edit');
        Route::post('/settings/payments', [SettingsController::class, 'updatePayments'])
            ->name('settings.payments.update');
    });

/*
|--------------------------------------------------------------------------
| Scanner (publicly reachable)
|--------------------------------------------------------------------------
| The QR scanner is intentionally exposed without admin auth so staff can
| use it on shared devices at the door without logging in. The endpoint
| only echoes the ticket holder's name/phone + show metadata for a single
| validated code at a time — no listing, no booking management, no admin
| data is exposed.
|--------------------------------------------------------------------------
*/
Route::get('/admin/scanner', [ScannerController::class, 'index'])->name('admin.scanner');
Route::post('/admin/scanner/check', [ScannerController::class, 'check'])->name('admin.scanner.check');
