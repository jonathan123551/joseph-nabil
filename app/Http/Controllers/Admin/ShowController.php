<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Show;
use App\Support\ImageOptimizer;
use Cloudinary\Api\Upload\UploadApi;
use Cloudinary\Configuration\Configuration;
use Illuminate\Http\Request;

class ShowController extends Controller
{
    public function __construct()
    {
        // Cloudinary config (مرة واحدة)
        Configuration::instance([
            'cloud' => [
                'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
                'api_key'    => env('CLOUDINARY_API_KEY'),
                'api_secret' => env('CLOUDINARY_API_SECRET'),
            ],
            'url' => ['secure' => true],
        ]);
    }

    public function index()
    {
        $shows = Show::latest()->get();
        return view('admin.shows.index', compact('shows'));
    }

    public function create()
    {
        return view('admin.shows.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title'           => 'required|string|max:255',
            'description'     => 'nullable|string',
            'poster'          => 'nullable|image|max:20480',
            'ticket_template' => 'nullable|image|max:20480',
            'ticket_qr_x'     => 'nullable|integer|min:0',
            'ticket_qr_y'     => 'nullable|integer|min:0',
            'ticket_qr_size'  => 'nullable|integer|min:10',
            'is_active'       => 'nullable|boolean',
            'theater_type'    => 'required|in:' . implode(',', array_keys(\App\Models\Show::THEATER_TYPES)),
            'balcony_price'   => 'nullable|integer|min:0|required_if:theater_type,' . implode(',', Show::SEAT_MAP_THEATERS),
            'hall_price'      => 'nullable|integer|min:0|required_if:theater_type,' . implode(',', Show::SEAT_MAP_THEATERS),
        ]);

        $uploader = new UploadApi();

        // 🎭 Poster — optimized before upload
        if ($request->hasFile('poster')) {
            $optimized = ImageOptimizer::optimize($request->file('poster'), 1600, 82);

            $poster = $uploader->upload($optimized, ['folder' => 'shows/posters']);

            if ($optimized !== $request->file('poster')->getRealPath()) {
                @unlink($optimized);
            }

            $data['poster_path'] = $poster['secure_url'];
            $data['poster_public_id'] = $poster['public_id'];
        }

        // 🎟️ Ticket template — NOT resized: admin places the QR using
        // pixel-perfect coordinates (ticket_qr_x/y) against the original
        // image. Resizing would invalidate those numbers.
        if ($request->hasFile('ticket_template')) {
            $ticket = $uploader->upload(
                $request->file('ticket_template')->getRealPath(),
                ['folder' => 'tickets/templates']
            );

            $data['ticket_template_path'] = $ticket['secure_url'];
            $data['ticket_template_public_id'] = $ticket['public_id'];
        }

        $usesSeatMap = in_array($data['theater_type'] ?? Show::THEATER_OTHER, Show::SEAT_MAP_THEATERS, true);

        $show = Show::create([
            'title'                       => $data['title'],
            'description'                 => $data['description'] ?? null,
            'poster_path'                 => $data['poster_path'] ?? null,
            'poster_public_id'            => $data['poster_public_id'] ?? null,
            'ticket_template_path'        => $data['ticket_template_path'] ?? null,
            'ticket_template_public_id'   => $data['ticket_template_public_id'] ?? null,
            'ticket_qr_x'                 => $data['ticket_qr_x'] ?? 0,
            'ticket_qr_y'                 => $data['ticket_qr_y'] ?? 0,
            'ticket_qr_size'              => $data['ticket_qr_size'] ?? 220,
            'is_active'                   => $request->boolean('is_active'),
            'theater_type'                => $data['theater_type'],
            'balcony_price'               => $usesSeatMap ? ($data['balcony_price'] ?? null) : null,
            'hall_price'                  => $usesSeatMap ? ($data['hall_price']    ?? null) : null,
        ]);

        return redirect()
            ->route('admin.shows.times.index', $show)
            ->with('status', 'تم إضافة العرض بنجاح 🎉');
    }

    public function edit(Show $show)
    {
        return view('admin.shows.edit', compact('show'));
    }

    public function update(Request $request, Show $show)
    {
        $data = $request->validate([
            'title'           => 'required|string|max:255',
            'description'     => 'nullable|string',
            'poster'          => 'nullable|image|max:20480',
            'ticket_template' => 'nullable|image|max:20480',
            'ticket_qr_x'     => 'nullable|integer|min:0',
            'ticket_qr_y'     => 'nullable|integer|min:0',
            'ticket_qr_size'  => 'nullable|integer|min:10',
            'is_active'       => 'nullable|boolean',
            'theater_type'    => 'required|in:' . implode(',', array_keys(\App\Models\Show::THEATER_TYPES)),
            'balcony_price'   => 'nullable|integer|min:0|required_if:theater_type,' . implode(',', Show::SEAT_MAP_THEATERS),
            'hall_price'      => 'nullable|integer|min:0|required_if:theater_type,' . implode(',', Show::SEAT_MAP_THEATERS),
        ]);

        $uploader = new UploadApi();

        // 🖼️ Update poster — optimized before upload
        if ($request->hasFile('poster')) {
            if ($show->poster_public_id) {
                $uploader->destroy($show->poster_public_id);
            }

            $optimized = ImageOptimizer::optimize($request->file('poster'), 1600, 82);

            $poster = $uploader->upload($optimized, ['folder' => 'shows/posters']);

            if ($optimized !== $request->file('poster')->getRealPath()) {
                @unlink($optimized);
            }

            $show->poster_path = $poster['secure_url'];
            $show->poster_public_id = $poster['public_id'];
        }

        // 🎟️ Update ticket template
        if ($request->hasFile('ticket_template')) {
            if ($show->ticket_template_public_id) {
                $uploader->destroy($show->ticket_template_public_id);
            }

            $ticket = $uploader->upload(
                $request->file('ticket_template')->getRealPath(),
                ['folder' => 'tickets/templates']
            );

            $show->ticket_template_path = $ticket['secure_url'];
            $show->ticket_template_public_id = $ticket['public_id'];
        }

        $usesSeatMap = in_array($data['theater_type'] ?? Show::THEATER_OTHER, Show::SEAT_MAP_THEATERS, true);

        $show->title          = $data['title'];
        $show->description    = $data['description'] ?? null;
        $show->ticket_qr_x    = $data['ticket_qr_x'] ?? 0;
        $show->ticket_qr_y    = $data['ticket_qr_y'] ?? 0;
        $show->ticket_qr_size = $data['ticket_qr_size'] ?? 220;
        // Only update visibility when the form actually submitted the field.
        // Otherwise an unchecked checkbox (or a form variant that omits it)
        // would silently flip the show to inactive on every save.
        if ($request->has('is_active')) {
            $show->is_active = $request->boolean('is_active');
        }
        $show->theater_type   = $data['theater_type'];
        $show->balcony_price  = $usesSeatMap ? ($data['balcony_price'] ?? null) : null;
        $show->hall_price     = $usesSeatMap ? ($data['hall_price']    ?? null) : null;

        $show->save();

        return redirect()
            ->route('admin.shows.index')
            ->with('status', 'تم تحديث العرض بنجاح ✨');
    }

    public function destroy(Show $show)
    {
        $uploader = new UploadApi();

        // 🗑️ Poster
        if ($show->poster_public_id) {
            $uploader->destroy($show->poster_public_id);
        }

        // 🗑️ Ticket template
        if ($show->ticket_template_public_id) {
            $uploader->destroy($show->ticket_template_public_id);
        }

        // 🗑️ ShowTimes + Bookings
        foreach ($show->showTimes as $time) {
            foreach ($time->bookings as $booking) {

                if ($booking->transfer_screenshot_public_id) {
                    $uploader->destroy($booking->transfer_screenshot_public_id);
                }

                if ($booking->qr_code_public_id) {
                    $uploader->destroy($booking->qr_code_public_id);
                }

                $booking->delete();
            }

            $time->delete();
        }

        $show->delete();

        return redirect()
            ->route('admin.shows.index')
            ->with('status', 'تم حذف العرض وكل ما يتعلق به 🗑️');
    }

    public function toggleActive(Show $show)
    {
        $show->is_active = ! $show->is_active;
        $show->save();

        return back()->with('status', 'تم تحديث حالة العرض');
    }
}
