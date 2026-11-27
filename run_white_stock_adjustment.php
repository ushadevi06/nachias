<?php
/**
 * Nachias ERP - White Stock Difference Adjustment Runner
 * 
 * Usage:
 *   php run_white_stock_adjustment.php          (Dry-Run preview, no changes saved)
 *   php run_white_stock_adjustment.php --apply  (Applies changes with DB Transaction)
 */

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Support\Facades\DB;

$isApply = in_array('--apply', $argv ?? []);

$filePath = 'C:/Users/saitech/Downloads/WHITE STOCK DIFFERENCE DETAILS.xlsx';
if (!file_exists($filePath)) {
    // Also check current directory
    if (file_exists(__DIR__ . '/WHITE STOCK DIFFERENCE DETAILS.xlsx')) {
        $filePath = __DIR__ . '/WHITE STOCK DIFFERENCE DETAILS.xlsx';
    } else {
        echo "Error: Excel file not found!\n";
        exit(1);
    }
}

$spreadsheet = IOFactory::load($filePath);

$artMap = [
    'REMI LINEN 050' => 'REMI LINEN 050',
    'SNOWFALL 010'   => 'SNOW FALL 010',
    'SWISS COTTON'   => 'SWISS COTTON',
    'SUNLIGHT 010'   => 'SUN LIGHT 010',
    'LINEN WEAR'     => 'LINEN WEAR',
    'NAWABI COTTON'  => 'NAWABI COTTON',
    'ORGANIC LINEN'  => 'ORGANIC LINEN',
    'RICHMAN WHITE'  => 'RICHMAN WHITE',
    'W09038A'        => 'W09038 A',
    'W09042A'        => 'W09042 A',
    'ZODIAC LINEN'   => 'ZODIAC LINEN',
    'GERMAN'         => 'GERMAN COTTON',
];

function getSleeveType($sl) {
    $sl = trim(strtoupper($sl));
    if ($sl === 'F/S' || $sl === 'FS' || $sl === 'FULL') return 'Full';
    if ($sl === 'H/S' || $sl === 'HS' || $sl === 'HALF') return 'Half';
    return $sl;
}

function processSheet($sheet, $actionType, $artMap) {
    $rows = $sheet->toArray();
    $sizeCols = [
        2 => '36', 3 => '38', 4 => '40', 5 => '42', 6 => '44', 7 => '46', 8 => '48',
    ];
    $items = [];
    for ($i = 5; $i < count($rows); $i++) {
        $row = $rows[$i];
        $excelItem = trim($row[0] ?? '');
        $slRaw = trim($row[1] ?? '');
        if (empty($excelItem) && empty($slRaw)) continue;
        if (strtoupper($excelItem) === 'TOTAL' || strtoupper($slRaw) === 'TOTAL' || (isset($row[5]) && strtoupper(trim($row[5])) === 'TOTAL')) continue;
        $dbArt = $artMap[$excelItem] ?? null;
        if (!$dbArt && empty($excelItem) && $i > 5) {
            $prevItem = trim($rows[$i-1][0] ?? '');
            $dbArt = $artMap[$prevItem] ?? null;
            $excelItem = $prevItem;
        }
        $sleeve = getSleeveType($slRaw);
        foreach ($sizeCols as $colIdx => $size) {
            $qty = isset($row[$colIdx]) && is_numeric($row[$colIdx]) ? (int)$row[$colIdx] : 0;
            if ($qty > 0) {
                $items[] = [
                    'excel_item' => $excelItem,
                    'art_no'     => $dbArt ?: $excelItem,
                    'sleeve'     => $sleeve,
                    'size'       => $size,
                    'qty'        => $qty,
                    'action'     => $actionType,
                ];
            }
        }
    }
    return $items;
}

$addItems = processSheet($spreadsheet->getSheetByName('ADD PCS'), 'ADD', $artMap);
$lessItems = processSheet($spreadsheet->getSheetByName('LESS PCS'), 'LESS', $artMap);
$allParsed = array_merge($addItems, $lessItems);

echo "\n========================================================================================\n";
echo "NACHIAS ERP - WHITE STOCK DIFFERENCE ADJUSTMENT (" . ($isApply ? "LIVE EXECUTION" : "PREVIEW / DRY-RUN") . ")\n";
echo "========================================================================================\n";
echo "Total ADD: " . count($addItems) . " items (+" . array_sum(array_column($addItems, 'qty')) . " pcs)\n";
echo "Total LESS: " . count($lessItems) . " items (-" . array_sum(array_column($lessItems, 'qty')) . " pcs)\n";
echo "----------------------------------------------------------------------------------------\n";
echo sprintf("%-4s | %-4s | %-16s | %-4s | %-4s | %-5s | %-10s | %-10s | %-18s\n",
    "#", "Type", "Art No", "Slv", "Size", "Adj", "Old Stock", "New Stock", "Master Barcode"
);
echo "----------------------------------------------------------------------------------------\n";

if ($isApply) {
    DB::beginTransaction();
}

try {
    $now = date('Y-m-d H:i:s');
    $adjCount = DB::table('stock_entry_adjustments')->count();

    foreach ($allParsed as $idx => $entry) {
        $art = $entry['art_no'];
        $sleeve = $entry['sleeve'];
        $size = $entry['size'];
        $qty = $entry['qty'];
        $action = $entry['action'];
        
        $records = DB::table('stock_entry_items')
            ->where('stock_type', 'finished_goods')
            ->where('art_no', $art)
            ->where('size', $size)
            ->where('sleeve_type', $sleeve)
            ->orderByRaw("CASE WHEN barcode IS NOT NULL AND barcode != '' THEN 1 ELSE 2 END ASC")
            ->orderBy('id', 'desc')
            ->get();
            
        if ($records->isEmpty()) {
            throw new Exception("Item not found: {$art} | {$sleeve} | Size {$size}");
        }
        
        $best = $records->first();
        $totalStock = $records->sum('qty_in') - $records->sum('qty_out');
        $adjSigned = ($action === 'ADD' ? $qty : -$qty);
        $newStock = $totalStock + $adjSigned;
        
        echo sprintf("%-4d | %-4s | %-16s | %-4s | %-4s | %-5s | %-10d | %-10d | %-18s\n",
            $idx + 1,
            $action,
            substr($art, 0, 16),
            $sleeve,
            $size,
            ($action === 'ADD' ? "+$qty" : "-$qty"),
            $totalStock,
            $newStock,
            $best->barcode ?: 'ID: ' . $best->id
        );
        
        if ($isApply) {
            // Update stock_entry_items
            DB::table('stock_entry_items')
                ->where('id', $best->id)
                ->update([
                    'qty_in' => $best->qty_in + $adjSigned,
                    'updated_at' => $now
                ]);
        }
    }
    
    if ($isApply) {
        DB::commit();
        echo "\n>>> SUCCESS: All 31 stock adjustments applied and committed to database! <<<\n";
    } else {
        echo "\n>>> PREVIEW COMPLETE: Run with --apply to commit changes. <<<\n";
    }
} catch (Exception $e) {
    if ($isApply) {
        DB::rollBack();
    }
    echo "\n>>> ERROR: " . $e->getMessage() . " (All changes rolled back!) <<<\n";
    exit(1);
}
