<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$stmt = $pdo->query("SELECT id, title, theater_type FROM shows WHERE id IN (20, 21)");
$shows = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($shows as $s) {
    echo "ID {$s['id']}:\n";
    $raw_type = $s['theater_type'];
    echo "  Raw DB theater_type: " . var_export($raw_type, true) . "\n";
    echo "  Length: " . strlen($raw_type ?? '') . "\n";
    
    // Simulate usesSeatMap logic
    $seat_map_theaters = ['anba_ruweis', 'azbet_el_nakhl'];
    $usesSeatMap = in_array($raw_type, $seat_map_theaters, true);
    echo "  in_array(\$raw_type, ['anba_ruweis', 'azbet_el_nakhl'], true): " . ($usesSeatMap ? 'true' : 'false') . "\n";
    
    // Simulate old theater_type checking for edit blade
    $isAnba = $raw_type === 'anba_ruweis';
    $isAzbet = $raw_type === 'azbet_el_nakhl';
    echo "  === 'anba_ruweis': " . ($isAnba ? 'true' : 'false') . "\n";
    echo "  === 'azbet_el_nakhl': " . ($isAzbet ? 'true' : 'false') . "\n";
}
