<?php
require 'vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$validator = \Illuminate\Support\Facades\Validator::make(
    ['theater_type' => 'azbet_el_nakhl', 'balcony_price' => ''],
    [
        'theater_type' => 'required',
        'balcony_price' => 'nullable|integer|min:0|required_if:theater_type,anba_ruweis,azbet_el_nakhl',
    ]
);

var_dump($validator->fails());
var_dump($validator->errors()->all());
