<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "\n--- PRE-FLIGHT VERIFICATION ---\n";

$booking171 = DB::table('bookings')->where('id', 171)->first();
if (! $booking171) {
    echo "ERROR: booking_id=171 not found.\n";
    exit(1);
}
echo '1. Booking 171 status: '.$booking171->status."\n";

$seats171 = DB::table('booking_seats')->where('booking_id', 171)->get();
echo '2. Booking 171 booking_seats count: '.$seats171->count()."\n";
if ($seats171->count() > 0) {
    echo '   Seat IDs: '.$seats171->pluck('seat_id')->implode(', ')."\n";
}

$orphanedRows = DB::table('booking_seats')
    ->join('bookings', 'bookings.id', '=', 'booking_seats.booking_id')
    ->where('bookings.status', 'rejected')
    ->select('booking_seats.id as bs_id', 'booking_seats.booking_id', 'booking_seats.seat_id')
    ->get();

echo "\n--- ROWS TO BE AFFECTED ---\n";
echo 'Total rows to delete: '.$orphanedRows->count()."\n";
foreach ($orphanedRows as $r) {
    echo " - booking_seats.id: {$r->bs_id} | booking_id: {$r->booking_id} | seat_id: {$r->seat_id}\n";
}

$deletedCount = 0;
$deletedBsIds = [];
$affectedBookingIds = [];

if ($orphanedRows->count() > 0) {
    $bsIds = $orphanedRows->pluck('bs_id')->toArray();
    $deletedCount = DB::table('booking_seats')->whereIn('id', $bsIds)->delete();
    $deletedBsIds = $bsIds;
    $affectedBookingIds = $orphanedRows->pluck('booking_id')->unique()->toArray();
}

echo "\n--- EXECUTION RESULTS ---\n";
echo 'Rows deleted: '.$deletedCount."\n";
echo 'booking_seat IDs deleted: '.implode(', ', $deletedBsIds)."\n";
echo 'booking IDs affected: '.implode(', ', $affectedBookingIds)."\n";

echo "\n--- POST-EXECUTION VERIFICATION ---\n";
$booking171After = DB::table('bookings')->where('id', 171)->first();
echo 'Booking 171 still exists? '.($booking171After ? "YES (Status: {$booking171After->status})" : 'NO')."\n";

$seat1095Exists = DB::table('booking_seats')->where('seat_id', 1095)->exists();
echo 'seat_id=1095 still exists in booking_seats? '.($seat1095Exists ? 'YES' : 'NO')."\n";

$rejectedBookingsCount = DB::table('bookings')->where('status', 'rejected')->count();
echo 'Rejected bookings still visible in admin (bookings table count)? '.$rejectedBookingsCount." rows.\n";

echo "\nDone.\n";
