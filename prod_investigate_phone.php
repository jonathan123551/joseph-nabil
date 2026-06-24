<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$stmt = $pdo->query("SELECT id, booking_id, phone, delivery_status, whatsapp_sent, wamid, updated_at FROM tickets WHERE phone LIKE '%201223665445%'");
$tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($tickets as $t) {
    echo "Ticket {$t['id']} | Status: {$t['delivery_status']} | Sent: {$t['whatsapp_sent']} | WAMID: " . ($t['wamid'] ?? 'NULL') . " | Updated: {$t['updated_at']}\n";
}
