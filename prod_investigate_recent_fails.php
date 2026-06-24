<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$stmt = $pdo->query("SELECT COUNT(*) FROM failed_jobs WHERE failed_at >= '2026-06-17 19:10:00'");
$count = $stmt->fetchColumn();

echo "Failed jobs since deployment: $count\n";

$stmt2 = $pdo->query("SELECT id, failed_at, exception FROM failed_jobs WHERE failed_at >= '2026-06-17 19:10:00'");
$recent_failed = $stmt2->fetchAll(PDO::FETCH_ASSOC);

foreach ($recent_failed as $f) {
    $ex_lines = explode("\n", $f['exception']);
    echo "{$f['id']} | {$f['failed_at']} | " . $ex_lines[0] . "\n";
}
