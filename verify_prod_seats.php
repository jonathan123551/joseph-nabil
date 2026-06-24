<?php
$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); 

$stmt = $pdo->query("SELECT COUNT(*) as c FROM seats s JOIN theaters t ON s.theater_id = t.id WHERE t.slug = 'azbet-el-nakhl'"); 
echo "Seats in Azbet El Nakhl: " . $stmt->fetchColumn() . "\n"; 

$stmt = $pdo->query("SELECT COUNT(*) as c FROM seats s JOIN theaters t ON s.theater_id = t.id WHERE t.slug = 'anba-ruweis'"); 
echo "Seats in Anba Ruweis: " . $stmt->fetchColumn() . "\n";
