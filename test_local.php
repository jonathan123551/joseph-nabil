<?php

$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$show = new \App\Models\Show();
$show->theater_type = 'anba_ruweis';
echo "anba_ruweis usesSeatMap: " . ($show->usesSeatMap() ? 'true' : 'false') . "\n";

$show->theater_type = 'azbet_el_nakhl';
echo "azbet_el_nakhl usesSeatMap: " . ($show->usesSeatMap() ? 'true' : 'false') . "\n";

$show->theater_type = 'other';
echo "other usesSeatMap: " . ($show->usesSeatMap() ? 'true' : 'false') . "\n";

echo "implode SEAT_MAP_THEATERS: " . implode(',', \App\Models\Show::SEAT_MAP_THEATERS) . "\n";
