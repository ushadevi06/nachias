<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$pdfContent = \App\Services\DocumentPdfMergerService::generateAccountsCopyPdf(8844);
file_put_contents('public/test_8844.pdf', $pdfContent);
echo "Saved public/test_8844.pdf (" . strlen($pdfContent) . " bytes)\n";
