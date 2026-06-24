<?php

$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$show20 = \App\Models\Show::find(20);
$show21 = \App\Models\Show::find(21);

echo "Show 20 (anba_ruweis):\n";
echo " theater_type: '{$show20->theater_type}'\n";
echo " usesSeatMap(): " . ($show20->usesSeatMap() ? 'true' : 'false') . "\n";
echo " hall_price: {$show20->hall_price}\n";

echo "Show 21 (azbet_el_nakhl):\n";
echo " theater_type: '{$show21->theater_type}'\n";
echo " usesSeatMap(): " . ($show21->usesSeatMap() ? 'true' : 'false') . "\n";
echo " hall_price: {$show21->hall_price}\n";

$seatMapTheaters = \App\Models\Show::SEAT_MAP_THEATERS;
echo "\nSEAT_MAP_THEATERS array:\n";
var_dump($seatMapTheaters);

echo "\nStrict check show20: " . (in_array($show20->theater_type, $seatMapTheaters, true) ? 'true' : 'false') . "\n";
