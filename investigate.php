<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

echo "=== BOOKING 381 ===\n";
$stmt = $pdo->query('SELECT id, full_name, phone, tickets_count, status, payment_status, whatsapp_sent, whatsapp_sent_at, created_at FROM bookings WHERE id = 381');
$b = $stmt->fetch(PDO::FETCH_ASSOC);
print_r($b);

echo "\n=== TICKETS FOR BOOKING 381 ===\n";
$stmt = $pdo->query('SELECT id, name, phone, whatsapp_sent, delivery_status, is_scanned, scanned_at, booking_seat_id FROM tickets WHERE booking_id = 381 ORDER BY id');
$tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sent = 0;
$failed = 0;
$pending = 0;
$sending = 0;
$nullDs = 0;
foreach ($tickets as $t) {
    echo "Ticket ID={$t['id']}: whatsapp_sent={$t['whatsapp_sent']} delivery_status={$t['delivery_status']}\n";
    if ($t['delivery_status'] === 'sent') {
        $sent++;
    } elseif ($t['delivery_status'] === 'failed') {
        $failed++;
    } elseif ($t['delivery_status'] === 'pending') {
        $pending++;
    } elseif ($t['delivery_status'] === 'sending') {
        $sending++;
    } else {
        $nullDs++;
    }
}
echo "\nTotal tickets: ".count($tickets)."\n";
echo "delivery_status=sent: $sent\n";
echo "delivery_status=failed: $failed\n";
echo "delivery_status=pending: $pending\n";
echo "delivery_status=sending: $sending\n";
echo "delivery_status=NULL: $nullDs\n";

$wsSent = 0;
$wsNotSent = 0;
foreach ($tickets as $t) {
    if ($t['whatsapp_sent']) {
        $wsSent++;
    } else {
        $wsNotSent++;
    }
}
echo "whatsapp_sent=true: $wsSent\n";
echo "whatsapp_sent=false/null: $wsNotSent\n";

echo "\n=== CHECK OTHER PENDING BOOKINGS WITH SIMILAR ISSUE ===\n";
$stmt = $pdo->query("
    SELECT b.id, b.full_name, b.tickets_count, b.status, b.whatsapp_sent,
           (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND t.whatsapp_sent = true) as ws_sent_count,
           (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id AND t.delivery_status = 'sent') as ds_sent_count,
           (SELECT COUNT(*) FROM tickets t WHERE t.booking_id = b.id) as actual_ticket_count
    FROM bookings b
    WHERE b.status = 'approved'
    ORDER BY b.id DESC
    LIMIT 30
");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "ID  | Name                | tickets_count | ws_sent | ws_sent_count | ds_sent_count | actual_tickets\n";
echo str_repeat('-', 110)."\n";
foreach ($rows as $r) {
    printf("%-4s| %-20s| %-14s| %-8s| %-14s| %-14s| %s\n",
        $r['id'], substr($r['full_name'], 0, 20), $r['tickets_count'],
        $r['whatsapp_sent'] ? 'true' : 'false',
        $r['ws_sent_count'], $r['ds_sent_count'], $r['actual_ticket_count']);
}
