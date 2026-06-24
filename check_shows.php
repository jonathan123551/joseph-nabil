<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$stmt = $pdo->query("SELECT id, title, theater_type, hall_price, balcony_price FROM shows ORDER BY id DESC LIMIT 5");
$shows = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Shows in DB:\n";
foreach ($shows as $s) {
    echo " - ID: {$s['id']}, Title: {$s['title']}, Theater Type: {$s['theater_type']}, Hall Price: {$s['hall_price']}, Balcony Price: {$s['balcony_price']}\n";
}
