<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "Starting extraction from 'Before Barcode Updation.sql'...\n";

$f = fopen('Before Barcode Updation.sql', 'r');
if (!$f) {
    die("Cannot open 'Before Barcode Updation.sql'\n");
}

$inSei = false;
$uniqueAliases = [];
$totalRowsScanned = 0;

while (($line = fgets($f)) !== false) {
    if (strpos($line, 'INSERT INTO `stock_entry_items`') !== false) {
        $inSei = true;
    }
    if ($inSei) {
        if (preg_match_all('/\(([0-9]+),\s*([0-9]+),\s*\'([^\']+)\',\s*(NULL|[0-9]+),\s*(\'[^\']*\'|NULL),\s*(NULL|[0-9]+),\s*(NULL|[0-9]+),\s*(\'[^\']*\'|NULL),\s*(\'[^\']*\'|NULL),/i', $line, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $totalRowsScanned++;
                $id = (int)$m[1];
                $oldSku = trim($m[9], "'");
                if ($oldSku === 'NULL' || empty($oldSku)) continue;

                $lookupKey = strtolower(trim($oldSku));
                if (isset($uniqueAliases[$lookupKey])) continue;

                $current = \DB::table('stock_entry_items')->where('id', $id)->first(['id', 'sku', 'art_no', 'brand_id', 'size', 'sleeve_type']);
                if ($current && $current->sku && strtolower($current->sku) !== $lookupKey) {
                    $sleeve = ($current->sleeve_type == 'Full') ? 'F/S' : (($current->sleeve_type == 'Half') ? 'H/S' : $current->sleeve_type);
                    $uniqueAliases[$lookupKey] = [
                        'brand_id'    => $current->brand_id ?: null,
                        'old_barcode' => $oldSku,
                        'new_barcode' => $current->sku,
                        'art_no'      => $current->art_no ?: '',
                        'size'        => $current->size ?: '',
                        'sleeve_type' => $sleeve ?: '',
                        'created_at'  => date('Y-m-d H:i:s'),
                        'updated_at'  => date('Y-m-d H:i:s'),
                    ];
                }
            }
        }
        if (substr(trim($line), -1) === ';') {
            $inSei = false;
        }
    }
}
fclose($f);

echo "Total rows scanned: {$totalRowsScanned}\n";
echo "Total unique old_barcodes found: " . count($uniqueAliases) . "\n";

// 1. Truncate and insert into local barcode_aliases
echo "\nPopulating local `barcode_aliases` table...\n";
\DB::table('barcode_aliases')->truncate();

$chunks = array_chunk(array_values($uniqueAliases), 500);
$insertedCount = 0;
foreach ($chunks as $chunk) {
    \DB::table('barcode_aliases')->insert($chunk);
    $insertedCount += count($chunk);
    echo "  Inserted {$insertedCount} / " . count($uniqueAliases) . " records...\n";
}

$localCount = \DB::table('barcode_aliases')->count();
echo "\nLocal table `barcode_aliases` successfully populated with: {$localCount} rows.\n";

// 2. Generate insert_barcode_aliases.sql for Live DB import
$sqlFile = 'insert_barcode_aliases.sql';
echo "\nGenerating '{$sqlFile}' for Live server...\n";

$sqlHandle = fopen($sqlFile, 'w');
fwrite($sqlHandle, "-- Barcode Aliases Migration for Nachias ERP\n");
fwrite($sqlHandle, "-- Total Records: " . count($uniqueAliases) . "\n");
fwrite($sqlHandle, "-- Generated at: " . date('Y-m-d H:i:s') . "\n\n");
fwrite($sqlHandle, "TRUNCATE TABLE `barcode_aliases`;\n\n");

foreach ($chunks as $chunk) {
    $values = [];
    foreach ($chunk as $row) {
        $brandId = $row['brand_id'] !== null ? (int)$row['brand_id'] : 'NULL';
        $oldBc = addslashes($row['old_barcode']);
        $newBc = addslashes($row['new_barcode']);
        $artNo = addslashes($row['art_no']);
        $size = addslashes($row['size']);
        $sleeve = addslashes($row['sleeve_type']);
        $now = date('Y-m-d H:i:s');
        $values[] = "({$brandId}, '{$oldBc}', '{$newBc}', '{$artNo}', '{$size}', '{$sleeve}', '{$now}', '{$now}')";
    }
    $insertStmt = "INSERT INTO `barcode_aliases` (`brand_id`, `old_barcode`, `new_barcode`, `art_no`, `size`, `sleeve_type`, `created_at`, `updated_at`) VALUES\n" . implode(",\n", $values) . ";\n\n";
    fwrite($sqlHandle, $insertStmt);
}
fclose($sqlHandle);

echo "Successfully created '{$sqlFile}' (size: " . number_format(filesize($sqlFile)) . " bytes)!\n";
echo "ALL DONE SUCCESSFULLY!\n";
