<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// Find all tickets with whatsapp_sent = false and booking status = approved
$stmt = $pdo->query("
    SELECT t.id, t.booking_id, t.phone, t.delivery_status, t.whatsapp_sent
    FROM tickets t
    JOIN bookings b ON t.booking_id = b.id
    WHERE b.status = 'approved' AND t.whatsapp_sent = false
    ORDER BY t.id ASC
");
$tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

$phones = [];
foreach ($tickets as $t) {
    $clean_phone = preg_replace('/[^0-9]/', '', (string)$t['phone']);
    if ($clean_phone) {
        $phones[] = $clean_phone;
    }
}
$unique_phones = array_unique($phones);

echo "Total targeted tickets: " . count($tickets) . "\n";
echo "Total unique phones: " . count($unique_phones) . "\n\n";

echo "Ticket Details:\n";
foreach ($tickets as $t) {
    echo "  Ticket ID: {$t['id']} | Booking ID: {$t['booking_id']} | Phone: {$t['phone']} | Status: {$t['delivery_status']} | Sent: {$t['whatsapp_sent']}\n";
}

// Find Dashboard Counts
$stmt2 = $pdo->query("
    SELECT 
        (SELECT SUM(tickets_count) FROM bookings WHERE status = 'approved') as total_approved_tickets,
        (SELECT SUM(
            (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND t.whatsapp_sent = true)
        ) FROM bookings b WHERE b.status = 'approved') as total_sent_tickets
");
$counts = $stmt2->fetch(PDO::FETCH_ASSOC);
$total = $counts['total_approved_tickets'];
$sent = $counts['total_sent_tickets'];
$pending = max(0, $total - $sent);

echo "\nDashboard Counts:\n";
echo "Total Approved: $total\n";
echo "Total Sent: $sent\n";
echo "Pending: $pending\n";

