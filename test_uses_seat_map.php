<?php

$pdo = new PDO('pgsql:host=tramway.proxy.rlwy.net;port=40555;dbname=railway', 'postgres', 'HetGcQHzDBkcnHrilcPKohbtbJhwkhLh', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$stmt = $pdo->query("SELECT id, theater_type FROM shows WHERE id = 20");
$show = $stmt->fetch(PDO::FETCH_ASSOC);

var_dump($show);
$theater_type = $show['theater_type'];

$seat_map_theaters = ['anba_ruweis', 'azbet_el_nakhl'];

$usesSeatMap = in_array($theater_type, $seat_map_theaters, true);
var_dump($usesSeatMap);
