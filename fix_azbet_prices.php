<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$show = \App\Models\Show::find(21);

echo "=== BEFORE ===\n";
echo "Show #{$show->id}: {$show->title}\n";
echo "  theater_type:  {$show->theater_type}\n";
echo "  hall_price:    " . var_export($show->hall_price, true) . "\n";
echo "  balcony_price: " . var_export($show->balcony_price, true) . "\n\n";

// Set correct prices
$show->hall_price = 100;
$show->balcony_price = 100;
$show->save();

// Re-fetch from DB to confirm
$show->refresh();

echo "=== AFTER ===\n";
echo "Show #{$show->id}: {$show->title}\n";
echo "  theater_type:  {$show->theater_type}\n";
echo "  hall_price:    " . var_export($show->hall_price, true) . "\n";
echo "  balcony_price: " . var_export($show->balcony_price, true) . "\n";

if ($show->hall_price == 100 && $show->balcony_price == 100) {
    echo "\n✅ SUCCESS: Prices updated and confirmed in database.\n";
} else {
    echo "\n❌ FAILED: Prices did not persist.\n";
}
