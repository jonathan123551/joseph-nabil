<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$stmt = $pdo->query("SELECT id, connection, queue, payload, exception, failed_at FROM failed_jobs WHERE failed_at >= '2026-06-17 00:00:00' ORDER BY id ASC");
$failed_jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Total failed jobs on June 17th: " . count($failed_jobs) . "\n\n";

foreach ($failed_jobs as $job) {
    $payload = json_decode($job['payload'], true);
    $commandName = $payload['displayName'] ?? 'unknown';
    
    // Extract phone from the payload command object string if possible
    $commandStr = $payload['data']['command'] ?? '';
    // The command is a serialized object. We can try to extract the phone via regex.
    preg_match('/s:5:"phone";s:\d+:"([^"]+)"/', $commandStr, $matches);
    $phone = $matches[1] ?? 'unknown';

    // Parse the exception
    $ex_lines = explode("\n", $job['exception']);
    $first_line = $ex_lines[0];
    
    echo "{$job['failed_at']} | Phone: {$phone} | {$commandName} | {$first_line}\n";
}

