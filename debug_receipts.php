<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$receipts = App\Models\ProductionReceipt::latest('id')->take(10)->get();
foreach ($receipts as $r) {
    echo "ID: {$r->id} | ReceiptNo: {$r->receipt_no} | JC_ID: {$r->job_card_id} | JC: " . ($r->jobCard ? $r->jobCard->job_card_no : 'NULL') . " | Date: {$r->receipt_date} | Status: {$r->status}" . PHP_EOL;
}
