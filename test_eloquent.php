<?php
require 'vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$show20 = \App\Models\Show::find(20);
if ($show20) {
    echo "Show 20 (DB raw): " . $show20->getRawOriginal('theater_type') . "\n";
    echo "Show 20 (Attr): " . $show20->theater_type . "\n";
    echo "usesSeatMap(): " . ($show20->usesSeatMap() ? 'true' : 'false') . "\n";
    echo "in_array strict: " . (in_array($show20->theater_type, \App\Models\Show::SEAT_MAP_THEATERS, true) ? 'true' : 'false') . "\n";
}

$show21 = \App\Models\Show::find(21);
if ($show21) {
    echo "Show 21 (DB raw): " . $show21->getRawOriginal('theater_type') . "\n";
    echo "Show 21 (Attr): " . $show21->theater_type . "\n";
    echo "usesSeatMap(): " . ($show21->usesSeatMap() ? 'true' : 'false') . "\n";
}
