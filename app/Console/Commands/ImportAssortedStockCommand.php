<?php

namespace App\Console\Commands;

use App\Http\Controllers\FgStockTakingController;
use App\Models\Brand;
use App\Models\StockEntry;
use App\Models\StockEntryItem;
use App\Models\Style;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportAssortedStockCommand extends Command
{
    protected $signature = 'assorted:import
        {file : Path to the Assorted Stock Excel file}
        {--warehouse=4 : Target warehouse_id (default 4 = HEAD OFFICE)}
        {--store-type=12 : Target store_type_id (default 12 = SINGLE STORE (ASSORTED))}
        {--location=155 : Target store_location_id (default 155 = S1)}
        {--date=2026-12-02 : Stock entry date (Y-m-d)}
        {--dry-run : Preview without writing to the database}';

    protected $description = 'Import scanned assorted stock from Sheet2 (resolved via Consolidate) into SINGLE STORE (ASSORTED)';

    public function handle(): int
    {
        $filePath = $this->argument('file');
        if (!file_exists($filePath)) {
            $this->error("File not found: {$filePath}");
            return self::FAILURE;
        }

        $warehouseId = (int) $this->option('warehouse');
        $storeTypeId = (int) $this->option('store-type');
        $locationId = (int) $this->option('location');
        $stockDate = (string) $this->option('date');
        $dryRun = (bool) $this->option('dry-run');

        $this->info("Loading Excel: {$filePath}");

        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly(['Sheet2', 'Consolidate']);
        $spreadsheet = $reader->load($filePath);

        $sheet2 = $spreadsheet->getSheetByName('Sheet2');
        $consolidate = $spreadsheet->getSheetByName('Consolidate');
        if (!$sheet2 || !$consolidate) {
            $this->error('Both Sheet2 and Consolidate sheets are required.');
            return self::FAILURE;
        }

        // 1. Auto-detect Barcode & Location columns from Sheet2 header row (Row 1)
        $headerRow = $sheet2->rangeToArray('A1:Z1', null, false, false, true)[1] ?? [];
        $bcCol = 'B';
        $locCol = 'A';
        foreach ($headerRow as $col => $val) {
            $h = strtoupper(trim((string) $val));
            if ($h === 'BARCODE') {
                $bcCol = $col;
            } elseif ($h === 'LOCATION') {
                $locCol = $col;
            }
        }

        $locationBarcodeCounts = [];
        $uniqueBarcodes = [];
        $totalScannedPcs = 0;
        $currentLocation = '';
        $highestS2Row = $sheet2->getHighestDataRow();
        $readRange = min($bcCol, $locCol) . '2:' . max($bcCol, $locCol) . $highestS2Row;
        $s2Rows = $sheet2->rangeToArray($readRange, null, false, false, true);
        foreach ($s2Rows as $r) {
            $rawLoc = trim((string) ($r[$locCol] ?? ''));
            if ($rawLoc !== '' && !is_numeric($rawLoc)) {
                $currentLocation = $rawLoc;
            }
            $rawBc = (string) ($r[$bcCol] ?? '');
            $bc = strtoupper(trim(explode('|', $rawBc)[0]));
            if ($bc === '') {
                continue;
            }
            $groupKey = $currentLocation . '||' . $bc;
            if (!isset($locationBarcodeCounts[$groupKey])) {
                $locationBarcodeCounts[$groupKey] = [
                    'location' => $currentLocation,
                    'barcode' => $bc,
                    'qty' => 0,
                ];
            }
            $locationBarcodeCounts[$groupKey]['qty']++;
            $uniqueBarcodes[$bc] = true;
            $totalScannedPcs++;
        }

        $this->info("Sheet2 scanned pcs: {$totalScannedPcs} | Location+SKU groups: " . count($locationBarcodeCounts) . " | Unique barcodes: " . count($uniqueBarcodes));
        if (empty($locationBarcodeCounts)) {
            $this->warn('No barcodes found in Sheet2.');
            return self::SUCCESS;
        }

        // 2. Build lookup map from Consolidate ONLY for barcodes present in Sheet2
        $catalog = [];
        $highestConRow = $consolidate->getHighestDataRow();
        for ($start = 3; $start <= $highestConRow; $start += 5000) {
            $end = min($highestConRow, $start + 4999);
            $chunk = $consolidate->rangeToArray("A{$start}:P{$end}", null, false, false, true);
            foreach ($chunk as $r) {
                $bc = strtoupper(trim((string) ($r['D'] ?? '')));
                if ($bc === '' || !isset($uniqueBarcodes[$bc]) || isset($catalog[$bc])) {
                    continue;
                }
                $catalog[$bc] = [
                    'size' => trim((string) ($r['A'] ?? '')),
                    'sleeve_raw' => trim((string) ($r['C'] ?? '')),
                    'mrp' => (float) ($r['E'] ?? 0),
                    'wsp' => (float) ($r['F'] ?? 0),
                    'art_no' => trim((string) ($r['J'] ?? $r['I'] ?? '')),
                    'category_tree' => trim((string) ($r['O'] ?? '')),
                    'brand_name' => trim((string) ($r['P'] ?? '')),
                ];
            }
            if (count($catalog) === count($uniqueBarcodes)) {
                break;
            }
        }

        $brands = Brand::whereNull('deleted_at')->get();
        $styles = Style::whereNull('deleted_at')->get();

        $resolvedItems = [];
        $unmatched = [];
        $aliasesToAdd = [];

        foreach ($locationBarcodeCounts as $entry) {
            $bc = $entry['barcode'];
            $qty = $entry['qty'];
            $locName = $entry['location'];
            $cat = $catalog[$bc] ?? null;

            // Fallback to DB if barcode is missing from Consolidate
            $artNo = $cat['art_no'] ?? '';
            $size = $cat['size'] ?? '';
            $sleeveRaw = $cat['sleeve_raw'] ?? '';
            $brandName = $cat['brand_name'] ?? '';
            $categoryTree = $cat['category_tree'] ?? '';
            $price = ($cat && $cat['wsp'] > 0) ? $cat['wsp'] : (($cat && $cat['mrp'] > 0) ? $cat['mrp'] : 0.0);

            if (!$cat) {
                $bm = DB::table('barcode_masters')->where('barcode_no', $bc)->first();
                if ($bm) {
                    $artNo = trim((string) $bm->art_no);
                    $size = trim((string) $bm->size);
                    $sleeveRaw = trim((string) $bm->sleeve_type);
                } else {
                    $sei = DB::table('stock_entry_items')
                        ->where(function ($q) use ($bc) {
                            $q->where('sku', $bc)->orWhere('barcode', $bc);
                        })
                        ->whereNull('deleted_at')
                        ->orderByDesc('id')
                        ->first();
                    if ($sei) {
                        $artNo = trim((string) $sei->art_no);
                        $size = trim((string) $sei->size);
                        $sleeveRaw = trim((string) $sei->sleeve_type);
                        $price = (float) ($sei->price ?? 0);
                    }
                }
            }

            if ($artNo === '' || $size === '') {
                $unmatched[] = "{$bc} (qty: {$qty})";
                continue;
            }

            $normSleeve = $this->normalizeSleeve($sleeveRaw);
            $brand = $this->resolveBrand($brands, $brandName, $artNo);
            $style = $this->resolveStyle($styles, $categoryTree, $artNo);

            $brandId = $brand?->id;
            $styleId = $style?->id;
            $brandCode = trim((string) ($brand?->code ?? ''));
            $styleCode = trim((string) ($style?->code ?? ''));
            $slvCode = $normSleeve === 'Half' ? 'HS' : 'FS';
            $finishedItemCode = implode('-', array_filter([$brandCode, $styleCode, $slvCode], fn($v) => $v !== ''));

            $masterSku = $brandId
                ? FgStockTakingController::resolveMasterBarcode($artNo, $size, $normSleeve, (int) $brandId)
                : null;
            $finalSku = $masterSku ?: $bc;

            if ($masterSku && strtoupper($masterSku) !== $bc && $brandId) {
                $aliasesToAdd[$bc] = [
                    'brand_id' => (int) $brandId,
                    'new_barcode' => $masterSku,
                    'art_no' => $artNo,
                    'size' => $size,
                    'sleeve_type' => $normSleeve,
                ];
            }

            if ($price <= 0) {
                $ip = DB::table('item_prices')
                    ->where('art_no', $artNo)
                    ->where('status', 'Active')
                    ->whereNull('deleted_at')
                    ->orderByDesc('effective_from')
                    ->first();
                if ($ip) {
                    $price = (float) ($ip->unit_price ?: $ip->selling_price ?: 0);
                }
            }

            $resolvedItems[] = [
                'location_name' => $locName,
                'excel_barcode' => $bc,
                'sku' => $finalSku,
                'art_no' => $artNo,
                'size' => $size,
                'sleeve_type' => $normSleeve,
                'brand_id' => $brandId,
                'style_id' => $styleId,
                'finished_item_code' => $finishedItemCode ?: null,
                'qty' => $qty,
                'price' => round($price, 2),
            ];
        }

        $this->info('Resolved unique SKUs: ' . count($resolvedItems) . ' | Total Pcs: ' . array_sum(array_column($resolvedItems, 'qty')));
        $this->info('Old barcodes to map in barcode_aliases: ' . count($aliasesToAdd));

        if (!empty($unmatched)) {
            $this->warn('Unmatched barcodes (' . count($unmatched) . '):');
            foreach ($unmatched as $u) {
                $this->line("  - {$u}");
            }
        }

        $this->table(
            ['Excel Barcode', 'Master SKU', 'Art No', 'Size', 'Sleeve', 'Item Code', 'Qty', 'Price'],
            array_map(fn($r) => [
                $r['excel_barcode'],
                $r['sku'],
                $r['art_no'],
                $r['size'],
                $r['sleeve_type'],
                $r['finished_item_code'] ?? '-',
                $r['qty'],
                $r['price'],
            ], array_slice($resolvedItems, 0, 10))
        );

        if ($dryRun) {
            $this->info('[DRY RUN] No changes written to database.');
            return self::SUCCESS;
        }

        if (empty($resolvedItems)) {
            $this->error('Nothing to import.');
            return self::FAILURE;
        }

        $entryNo = DB::transaction(function () use ($resolvedItems, $aliasesToAdd, $warehouseId, $storeTypeId, $locationId, $stockDate, $filePath) {
            $locIdMap = [];
            foreach (array_unique(array_filter(array_column($resolvedItems, 'location_name'))) as $locName) {
                $existingLoc = DB::table('store_locations')
                    ->where('store_location', $locName)
                    ->whereNull('deleted_at')
                    ->first();
                if ($existingLoc) {
                    $locIdMap[$locName] = (int) $existingLoc->id;
                } else {
                    $locIdMap[$locName] = (int) DB::table('store_locations')->insertGetId([
                        'store_location' => $locName,
                        'status' => 'Active',
                        'created_by' => 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $lastEntry = StockEntry::where('stock_entry_no', 'REGEXP', '^SE[0-9]+$')
                ->orderByRaw('CAST(SUBSTRING(stock_entry_no, 3) AS UNSIGNED) DESC')
                ->first();
            $nextNum = $lastEntry ? ((int) substr($lastEntry->stock_entry_no, 2) + 1) : 1;
            $nextStockNo = 'SE' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);

            $fileBase = pathinfo($filePath, PATHINFO_FILENAME);
            $entry = StockEntry::create([
                'stock_entry_no' => $nextStockNo,
                'stock_date' => $stockDate,
                'entry_type' => 'Finished Goods',
                'warehouse_id' => $warehouseId,
                'store_type_id' => $storeTypeId,
                'reference_document' => 'ASSORTED-' . $stockDate,
                'remarks' => 'Assorted Stock Import: ' . $fileBase,
                'status' => 'Posted',
                'created_by' => 1,
            ]);

            foreach ($resolvedItems as $item) {
                $itemLocId = ($item['location_name'] !== '' && isset($locIdMap[$item['location_name']]))
                    ? $locIdMap[$item['location_name']]
                    : $locationId;

                StockEntryItem::create([
                    'stock_entry_id' => $entry->id,
                    'stock_type' => 'finished_goods',
                    'art_no' => $item['art_no'],
                    'finished_item_code' => $item['finished_item_code'],
                    'sku' => $item['sku'],
                    'barcode' => $item['sku'],
                    'style_id' => $item['style_id'],
                    'brand_id' => $item['brand_id'],
                    'sleeve_type' => $item['sleeve_type'],
                    'size' => $item['size'],
                    'store_location_id' => $itemLocId,
                    'warehouse_id' => $warehouseId,
                    'store_type_id' => $storeTypeId,
                    'price' => $item['price'],
                    'qty_in' => $item['qty'],
                    'qty_out' => 0,
                ]);
            }

            if (Schema::hasTable('barcode_aliases') && !empty($aliasesToAdd)) {
                $now = now();
                foreach ($aliasesToAdd as $oldBc => $aliasData) {
                    $exists = DB::table('barcode_aliases')->where('old_barcode', $oldBc)->exists();
                    if (!$exists) {
                        DB::table('barcode_aliases')->insert([
                            'brand_id' => $aliasData['brand_id'],
                            'old_barcode' => $oldBc,
                            'new_barcode' => $aliasData['new_barcode'],
                            'art_no' => $aliasData['art_no'],
                            'size' => $aliasData['size'],
                            'sleeve_type' => $aliasData['sleeve_type'],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            return $nextStockNo;
        });

        $this->info("Successfully imported! Stock Entry No: {$entryNo}");
        return self::SUCCESS;
    }

    private function normalizeSleeve(string $raw): string
    {
        $u = strtoupper(trim($raw));
        if (in_array($u, ['H/S', 'HS', 'HALF', 'HALF SLEEVE'], true) || str_starts_with($u, 'H')) {
            return 'Half';
        }
        return 'Full';
    }

    private function resolveBrand($brands, string $brandName, string $artNo): ?Brand
    {
        if ($brandName !== '') {
            $exact = $brands->first(fn($b) => strcasecmp(trim($b->brand_name), $brandName) === 0);
            if ($exact) {
                return $exact;
            }
        }
        $artUpper = strtoupper(trim($artNo));
        $sorted = $brands->sortByDesc(fn($b) => strlen((string) $b->code));
        foreach ($sorted as $b) {
            $code = strtoupper(trim((string) $b->code));
            if ($code !== '' && str_starts_with($artUpper, $code)) {
                return $b;
            }
        }
        return null;
    }

    private function resolveStyle($styles, string $categoryTree, string $artNo): ?Style
    {
        $catUpper = strtoupper($categoryTree);
        foreach ($styles as $s) {
            $name = strtoupper(trim((string) $s->style_name));
            if ($name !== '' && str_contains($catUpper, $name)) {
                return $s;
            }
        }
        $seiStyleId = DB::table('stock_entry_items')
            ->where('art_no', $artNo)
            ->whereNotNull('style_id')
            ->whereNull('deleted_at')
            ->value('style_id');
        if ($seiStyleId) {
            return $styles->firstWhere('id', (int) $seiStyleId);
        }
        return null;
    }
}
