<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    protected $fillable = [
    'show_time_id',
    'full_name',
    'phone',
    'tickets_count',
    'total_price',

    // الخصم (bulk-discount offer — see App\Support\BookingPricing)
    'original_price',
    'discount_percent',
    'discount_amount',

    // الدفع
    'payment_method',
    'payment_status',
    'transfer_screenshot_path',
    'paid_at',

    // الحجز
    'status',              // ✅ ده سبب المشكلة
    'reference_code',
    'qr_code_path',        // ✅ ده سبب المشكلة
    'admin_notes',         // ✅ للرفض

    // الإدارة
    'approved_by_admin_id',
    'approved_at',

    // واتساب
    'whatsapp_sent',
    'whatsapp_sent_at',

    'transfer_screenshot_public_id',
    'qr_code_public_id',
];


    protected $casts = [
        'paid_at' => 'datetime',
        'approved_at' => 'datetime',
        'whatsapp_sent_at' => 'datetime',
        'original_price' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'discount_percent' => 'integer',
    ];

    /**
     * True when the bulk-discount offer was applied to this booking.
     * Safe against legacy rows (pre-migration) which carry NULL
     * original_price / 0 discount.
     */
    public function hasDiscount(): bool
    {
        return (int) $this->discount_percent > 0
            && (float) $this->discount_amount > 0;
    }

    /**
     * Aggregate WhatsApp delivery status for the whole booking, collapsed to
     * the three states the admin UI cares about: pending | sent | failed.
     *
     *   sent    → every ticket has been delivered
     *   failed  → not all delivered AND at least one ticket failed
     *   pending → anything else (not approved, nothing to send, or still
     *             in-flight / never-tapped)
     *
     * Works off withCount() aliases when present (index list — no ticket rows
     * hydrated) and falls back to the loaded `tickets` relation otherwise
     * (details page). Read-only / computed: no column, no migration, so it is
     * fully backward compatible with existing bookings and ticket records.
     */
    public function getWhatsappDeliveryStatusAttribute(): string
    {
        if ($this->status !== 'approved') {
            return 'pending';
        }

        $total = $this->tickets_count ?? $this->tickets->count();
        if ((int) $total === 0) {
            return 'pending';
        }

        $sent = $this->tickets_sent_count
            ?? $this->tickets->where('whatsapp_sent', true)->count();

        if ((int) $sent >= (int) $total) {
            return 'sent';
        }

        $failed = $this->tickets_failed_count
            ?? $this->tickets
                ->where('whatsapp_sent', false)
                ->where('delivery_status', 'failed')
                ->count();

        return (int) $failed > 0 ? 'failed' : 'pending';
    }

    public function showTime()
    {
        return $this->belongsTo(ShowTime::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function seats()
    {
        return $this->hasMany(BookingSeat::class);
    }
}
