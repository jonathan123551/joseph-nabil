<?php

$host = 'tramway.proxy.rlwy.net';
$port = 40555;
$db = 'railway';
$user = 'postgres';
$pass = 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh';

try {
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$db", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    echo "Connected to production database.\n\n";

    echo "--- PRE-FLIGHT VERIFICATION ---\n";

    $stmt = $pdo->query('SELECT status FROM bookings WHERE id = 171');
    $booking171 = $stmt->fetch(PDO::FETCH_ASSOC);
    if (! $booking171) {
        echo "ERROR: booking_id=171 not found.\n";
        exit(1);
    }
    echo '1. Booking 171 status: '.$booking171['status']."\n";

    $stmt = $pdo->query('SELECT id, seat_id FROM booking_seats WHERE booking_id = 171');
    $seats171 = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo '2. Booking 171 booking_seats count: '.count($seats171)."\n";
    if (count($seats171) > 0) {
        $seatIds = array_map(function ($r) {
            return $r['seat_id'];
        }, $seats171);
        echo '   Seat IDs: '.implode(', ', $seatIds)."\n";
    }

    $stmt = $pdo->query("
        SELECT bs.id as bs_id, bs.booking_id, bs.seat_id 
        FROM booking_seats bs 
        JOIN bookings b ON b.id = bs.booking_id 
        WHERE b.status = 'rejected'
    ");
    $orphanedRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "\n--- ROWS TO BE AFFECTED ---\n";
    echo 'Total rows to delete: '.count($orphanedRows)."\n";
    foreach ($orphanedRows as $r) {
        echo " - booking_seats.id: {$r['bs_id']} | booking_id: {$r['booking_id']} | seat_id: {$r['seat_id']}\n";
    }

    $deletedCount = 0;
    $deletedBsIds = [];
    $affectedBookingIds = [];

    if (count($orphanedRows) > 0) {
        $bsIds = array_map(function ($r) {
            return $r['bs_id'];
        }, $orphanedRows);
        $deletedBsIds = $bsIds;
        $affectedBookingIds = array_unique(array_map(function ($r) {
            return $r['booking_id'];
        }, $orphanedRows));

        $placeholders = str_repeat('?,', count($bsIds) - 1).'?';
        $stmt = $pdo->prepare("DELETE FROM booking_seats WHERE id IN ($placeholders)");
        $stmt->execute($bsIds);
        $deletedCount = $stmt->rowCount();
    }

    echo "\n--- EXECUTION RESULTS ---\n";
    echo 'Rows deleted: '.$deletedCount."\n";
    echo 'booking_seat IDs deleted: '.implode(', ', $deletedBsIds)."\n";
    echo 'booking IDs affected: '.implode(', ', $affectedBookingIds)."\n";

    echo "\n--- POST-EXECUTION VERIFICATION ---\n";
    $stmt = $pdo->query('SELECT status FROM bookings WHERE id = 171');
    $booking171After = $stmt->fetch(PDO::FETCH_ASSOC);
    echo 'Booking 171 still exists? '.($booking171After ? "YES (Status: {$booking171After['status']})" : 'NO')."\n";

    $stmt = $pdo->query('SELECT count(*) as count FROM booking_seats WHERE seat_id = 1095');
    $seat1095 = $stmt->fetch(PDO::FETCH_ASSOC);
    echo 'seat_id=1095 still exists in booking_seats? '.($seat1095['count'] > 0 ? 'YES' : 'NO')."\n";

    $stmt = $pdo->query("SELECT count(*) as count FROM bookings WHERE status = 'rejected'");
    $rejectedCount = $stmt->fetch(PDO::FETCH_ASSOC);
    echo 'Rejected bookings still visible in admin (bookings table count)? '.$rejectedCount['count']." rows.\n";

    echo "\nDone.\n";
} catch (PDOException $e) {
    echo 'Error: '.$e->getMessage()."\n";
}
