<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// Which bookings/tickets were targeted?
$stmt = $pdo->query("
    SELECT t.booking_id, b.status as booking_status, t.id as ticket_id, t.phone, t.delivery_status, t.whatsapp_sent
    FROM tickets t
    JOIN bookings b ON t.booking_id = b.id
    WHERE b.status = 'approved'
      AND t.whatsapp_sent = false
    ORDER BY t.booking_id, t.id
");
$tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Currently targeted by resend (whatsapp_sent=false & approved):\n";
$by_booking = [];
foreach ($tickets as $t) {
    $by_booking[$t['booking_id']][] = $t;
}
foreach ($by_booking as $b_id => $b_tickets) {
    echo "  Booking $b_id: " . count($b_tickets) . " tickets.\n";
    foreach ($b_tickets as $t) {
        $ws = $t['whatsapp_sent'] ? 'true' : 'false';
        echo "    Ticket {$t['ticket_id']} | Phone: {$t['phone']} | Status: {$t['delivery_status']} | ws: {$ws}\n";
    }
}

// Let's also check the actual jobs table if we can
$stmt2 = $pdo->query("SELECT count(*) as count FROM jobs");
$jobs = $stmt2->fetch(PDO::FETCH_ASSOC);
echo "\nPending jobs in queue: {$jobs['count']}\n";

$stmt3 = $pdo->query("SELECT count(*) as count FROM failed_jobs");
$failed_jobs = $stmt3->fetch(PDO::FETCH_ASSOC);
echo "Failed jobs in queue: {$failed_jobs['count']}\n";

