<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "=== PRODUCTION DATABASE INVESTIGATION ===\n\n";

// 1. Get the Azbet El Nakhl show record
$show = \App\Models\Show::where('theater_type', 'azbet_el_nakhl')->first();
if (!$show) {
    echo "❌ No show with theater_type=azbet_el_nakhl found!\n";
    // Try to find all shows
    $allShows = \App\Models\Show::all();
    foreach ($allShows as $s) {
        echo "  Show #{$s->id}: title={$s->title}, theater_type={$s->theater_type}, hall_price={$s->hall_price}, balcony_price={$s->balcony_price}\n";
    }
    exit;
}

echo "--- Show Record ---\n";
echo "  ID:            {$show->id}\n";
echo "  Title:         {$show->title}\n";
echo "  theater_type:  '{$show->theater_type}'\n";
echo "  hall_price:    {$show->hall_price}\n";
echo "  balcony_price: {$show->balcony_price}\n";
echo "  is_active:     " . ($show->is_active ? 'true' : 'false') . "\n";
echo "  usesSeatMap(): " . ($show->usesSeatMap() ? 'true' : 'false') . "\n";

// Check usesSectionPricing
if (method_exists($show, 'usesSectionPricing')) {
    echo "  usesSectionPricing(): " . ($show->usesSectionPricing() ? 'true' : 'false') . "\n";
} else {
    echo "  usesSectionPricing(): METHOD DOES NOT EXIST\n";
}

echo "\n--- Show Times for Azbet El Nakhl ---\n";
$showTimes = \App\Models\ShowTime::where('show_id', $show->id)->get();
foreach ($showTimes as $st) {
    echo "  ShowTime #{$st->id}: date={$st->date}, time={$st->time}, ticket_price={$st->ticket_price}, is_active=" . ($st->is_active ? 'true' : 'false') . "\n";
}

echo "\n--- Theater Record ---\n";
$theater = \App\Models\Theater::where('slug', 'azbet_el_nakhl')->first();
if ($theater) {
    echo "  ID:   {$theater->id}\n";
    echo "  Name: {$theater->name}\n";
    echo "  Slug: {$theater->slug}\n";
    $seatCount = \App\Models\Seat::where('theater_id', $theater->id)->count();
    echo "  Total Seats: {$seatCount}\n";
    
    // Check sections
    $sections = \App\Models\Seat::where('theater_id', $theater->id)
        ->select('section')
        ->distinct()
        ->pluck('section')
        ->toArray();
    echo "  Sections: " . implode(', ', $sections) . "\n";
    
    foreach ($sections as $section) {
        $count = \App\Models\Seat::where('theater_id', $theater->id)->where('section', $section)->count();
        echo "    - {$section}: {$count} seats\n";
    }
} else {
    echo "  ❌ No theater record with slug='azbet_el_nakhl' found!\n";
    $allTheaters = \App\Models\Theater::all();
    foreach ($allTheaters as $t) {
        echo "  Theater #{$t->id}: name={$t->name}, slug={$t->slug}\n";
    }
}

echo "\n--- SEAT_MAP_THEATERS constant ---\n";
echo "  " . implode(', ', \App\Models\Show::SEAT_MAP_THEATERS) . "\n";

echo "\n--- Checking Show Model theaterInstance() ---\n";
if (method_exists($show, 'theaterInstance')) {
    $ti = $show->theaterInstance();
    if ($ti) {
        echo "  theaterInstance() returned: " . get_class($ti) . " (id={$ti->id}, slug={$ti->slug})\n";
    } else {
        echo "  theaterInstance() returned NULL\n";
    }
} else {
    echo "  theaterInstance() method does not exist\n";
}

echo "\n--- Checking BookingController baseBookingPayload ---\n";
// Simulate what the controller does
if (count($showTimes) > 0) {
    $st = $showTimes->first();
    $stShow = $st->show;
    echo "  Show from ShowTime relation: theater_type='{$stShow->theater_type}'\n";
    echo "  usesSeatMap: " . ($stShow->usesSeatMap() ? 'true' : 'false') . "\n";
    
    $hallPrice = (int) ($stShow->hall_price ?? 0);
    $balconyPrice = (int) ($stShow->balcony_price ?? 0);
    echo "  hallPrice passed to view: {$hallPrice}\n";
    echo "  balconyPrice passed to view: {$balconyPrice}\n";
}

echo "\n--- Checking _seat_picker.blade.php preset logic ---\n";
echo "  Available presets should include: azbet_el_nakhl_hall, azbet_el_nakhl_balcony\n";
echo "  Preset key formula: \$theater->slug . '_' . \$section\n";

echo "\n=== DONE ===\n";
