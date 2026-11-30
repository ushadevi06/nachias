<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$invoices = DB::table('sales_invoices')->whereIn('id', [8708, 8734])->get(['id', 'inv_no', 'lr_no', 'tran_doc_no', 'tran_doc_date', 'transporter_name', 'vehicle_no', 'delivery_status']);
echo "=== SALES INVOICES ===\n";
foreach ($invoices as $inv) {
    echo json_encode($inv) . "\n";
}

$bookings = DB::table('transport_bookings')->whereIn('sales_invoice_id', [8708, 8734])->get();
echo "\n=== TRANSPORT BOOKINGS ===\n";
foreach ($bookings as $b) {
    echo json_encode($b) . "\n";
}
