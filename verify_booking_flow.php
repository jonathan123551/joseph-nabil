<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$showTimes = \App\Models\ShowTime::with('show')->whereIn('show_id', [20, 21])->get();
foreach($showTimes as $showTime) {
    echo "Show: " . $showTime->show->title . " (Theater: " . $showTime->show->theater_type . ")\n";
    $usesSeatMap = $showTime->show->usesSeatMap();
    echo "usesSeatMap: " . ($usesSeatMap ? 'true' : 'false') . "\n";
    
    // Simulate what the controller passes to the view
    $data = [
        'showTime' => $showTime,
        'transferWallet' => '0123456789',
        'transferInsta' => '',
        'remaining' => 100,
        'usesSeatMap' => $usesSeatMap,
        'balconyPrice' => (int) ($showTime->show->balcony_price ?? 0),
        'hallPrice' => (int) ($showTime->show->hall_price ?? 0),
        'bulkDiscount' => null,
    ];
    
    $html = view('bookings.create', $data)->render();
    if (strpos($html, 'data-section="hall"') !== false) {
        echo "✅ SUCCESS: Seat Map flow (Section Picker) is rendering.\n";
    } else {
        echo "❌ FAILED: Fell back to 'Other' flow.\n";
    }
    
    if (strpos($html, (string) $data['hallPrice']) !== false) {
        echo "✅ SUCCESS: Hall price ({$data['hallPrice']}) found in HTML.\n";
    } else {
        echo "❌ FAILED: Hall price missing.\n";
    }
    
    echo "---------------------------\n";
}
