<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$stmt = $pdo->query("SELECT * FROM theaters");
$theaters = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Theaters in DB:\n";
foreach ($theaters as $t) {
    echo " - ID: {$t['id']}, Name: {$t['name']}, Slug: {$t['slug']}\n";
}

$stmt2 = $pdo->query("SELECT theater_id, section, COUNT(*) as count FROM seats GROUP BY theater_id, section");
$seats = $stmt2->fetchAll(PDO::FETCH_ASSOC);

echo "\nSeat Counts by Theater and Section:\n";
foreach ($seats as $s) {
    echo " - Theater ID: {$s['theater_id']}, Section: {$s['section']}, Count: {$s['count']}\n";
}
