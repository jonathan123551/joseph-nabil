<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$stmt = $pdo->query("
    SELECT t.id, t.booking_id, t.phone, t.delivery_status, t.whatsapp_sent, t.updated_at
    FROM tickets t
    JOIN bookings b ON t.booking_id = b.id
    WHERE b.status = 'approved' AND t.whatsapp_sent = false
    ORDER BY t.updated_at DESC
");
$tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($tickets as $t) {
    echo "Ticket ID: {$t['id']} | Phone: {$t['phone']} | Updated at: {$t['updated_at']}\n";
}
