<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$stmt = $pdo->query("
    SELECT t.id, t.booking_id, t.phone, t.delivery_status, t.whatsapp_sent, t.wamid, t.updated_at
    FROM tickets t
    JOIN bookings b ON t.booking_id = b.id
    WHERE b.status = 'approved' AND t.whatsapp_sent = false
    ORDER BY t.phone, t.id
");
$tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "ticket_id | booking_id | phone | delivery_status | wamid | updated_at\n";
foreach ($tickets as $t) {
    $wamid = $t['wamid'] ? 'yes' : 'null';
    echo "{$t['id']} | {$t['booking_id']} | {$t['phone']} | {$t['delivery_status']} | {$wamid} | {$t['updated_at']}\n";
}
