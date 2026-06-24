<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$stmt = $pdo->query("SELECT id, connection, queue, payload, exception, failed_at FROM failed_jobs ORDER BY id DESC LIMIT 5");
$failed_jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($failed_jobs as $job) {
    echo "Job ID: {$job['id']} | Queue: {$job['queue']} | Failed at: {$job['failed_at']}\n";
    $payload = json_decode($job['payload'], true);
    echo "  Class: " . ($payload['displayName'] ?? 'unknown') . "\n";
    // echo "  Exception: " . substr($job['exception'], 0, 500) . "...\n\n";
    
    // Parse the exception for standard errors
    $ex_lines = explode("\n", $job['exception']);
    echo "  Exception: " . $ex_lines[0] . "\n\n";
}

