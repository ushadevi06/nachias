<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\StockEntry;
use App\Models\StockEntryItem;
use App\Models\StoreType;

return new class extends Migration
{
    public function up(): void
    {
        $brandId = 7; // CASINO WHITE

        // Check current net stock of Brand 7
        $currentStock = DB::table('stock_entry_items')
            ->where('stock_type', 'finished_goods')
            ->whereNull('deleted_at')
            ->where('brand_id', $brandId)
            ->sum(DB::raw('qty_in - qty_out'));

        // If already 11,570 or greater, no reconciliation needed
        if ($currentStock >= 11570) {
            return;
        }

        // Current stock in stock_entry_items by SKU
        $currRows = DB::table('stock_entry_items')
            ->where('stock_type', 'finished_goods')
            ->whereNull('deleted_at')
            ->where('brand_id', $brandId)
            ->groupBy('art_no', 'sleeve_type', 'size')
            ->select(
                'art_no',
                'sleeve_type',
                'size',
                DB::raw('SUM(qty_in - qty_out) as current_qty'),
                DB::raw('MAX(style_id) as style_id'),
                DB::raw('MAX(color_id) as color_id'),
                DB::raw('MAX(price) as price'),
                DB::raw('MAX(store_location_id) as store_location_id'),
                DB::raw('MAX(sku) as sku'),
                DB::raw('MAX(finished_item_code) as finished_item_code'),
                DB::raw('MAX(uom_id) as uom_id')
            )
            ->get();

        $currMap = [];
        foreach ($currRows as $r) {
            $k = strtolower(trim($r->art_no ?? '')) . '_' . strtolower(trim($r->sleeve_type ?? '')) . '_' . strtolower(trim($r->size ?? ''));
            $currMap[$k] = $r;
        }

        // Open stock in open_stock_entry_logs
        $openRows = DB::table('open_stock_entry_logs')
            ->where('brand_id', $brandId)
            ->groupBy('art_no', 'sleeve_type', 'size')
            ->select(
                'art_no',
                'sleeve_type',
                'size',
                DB::raw('SUM(qty) as open_qty'),
                DB::raw('MAX(style_id) as style_id'),
                DB::raw('MAX(color_id) as color_id'),
                DB::raw('MAX(price) as price'),
                DB::raw('MAX(store_location_id) as store_location_id'),
                DB::raw('MAX(sku) as sku'),
                DB::raw('MAX(uom_id) as uom_id')
            )
            ->get();

        $openMap = [];
        foreach ($openRows as $r) {
            $k = strtolower(trim($r->art_no ?? '')) . '_' . strtolower(trim($r->sleeve_type ?? '')) . '_' . strtolower(trim($r->size ?? ''));
            $openMap[$k] = $r;
        }

        $allKeys = array_unique(array_merge(array_keys($currMap), array_keys($openMap)));

        $adjustments = [];
        $totalDiff = 0;

        foreach ($allKeys as $k) {
            $c = isset($currMap[$k]) ? (float)$currMap[$k]->current_qty : 0.0;
            $o = isset($openMap[$k]) ? (float)$openMap[$k]->open_qty : 0.0;
            $diff = $o - $c;

            if (abs($diff) > 0.001) {
                $meta = $openMap[$k] ?? $currMap[$k];
                $adjustments[] = [
                    'art_no' => $meta->art_no,
                    'sleeve_type' => $meta->sleeve_type,
                    'size' => $meta->size,
                    'style_id' => $meta->style_id ?: 1,
                    'color_id' => $meta->color_id,
                    'price' => (float)$meta->price ?: 550,
                    'store_location_id' => $meta->store_location_id ?: 1,
                    'sku' => $meta->sku,
                    'finished_item_code' => $meta->finished_item_code ?? null,
                    'uom_id' => $meta->uom_id ?: 1,
                    'current' => $c,
                    'target' => $o,
                    'diff' => $diff
                ];
                $totalDiff += $diff;
            }
        }

        if (empty($adjustments)) {
            return;
        }

        // Generate next stock entry no
        $lastEntry = StockEntry::where('stock_entry_no', 'REGEXP', '^SE[0-9]+$')
            ->orderByRaw('CAST(SUBSTRING(stock_entry_no, 3) AS UNSIGNED) DESC')
            ->first();
        $nextNumber = $lastEntry ? (int) substr($lastEntry->stock_entry_no, 2) + 1 : 1;
        $nextStockNo = 'SE' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);

        $storeTypeId = StoreType::where('store_type_name', 'like', '%finished%')->value('id') ?: 1;

        $stockEntry = StockEntry::create([
            'stock_entry_no' => $nextStockNo,
            'stock_date' => now()->toDateString(),
            'entry_type' => 'Finished Goods',
            'warehouse_id' => null,
            'store_type_id' => $storeTypeId,
            'remarks' => 'Stock Taking ST-20261123-019 Negative Stock Reconciliation Adjustment (CASINO WHITE)',
            'created_by' => 1,
        ]);

        foreach ($adjustments as $adj) {
            $qtyIn = $adj['diff'] > 0 ? round($adj['diff'], 2) : 0;
            $qtyOut = $adj['diff'] < 0 ? round(abs($adj['diff']), 2) : 0;

            StockEntryItem::create([
                'stock_entry_id' => $stockEntry->id,
                'brand_id' => $brandId,
                'style_id' => $adj['style_id'],
                'color_id' => $adj['color_id'],
                'uom_id' => $adj['uom_id'],
                'art_no' => $adj['art_no'],
                'size' => $adj['size'],
                'sleeve_type' => $adj['sleeve_type'],
                'qty_in' => $qtyIn,
                'qty_out' => $qtyOut,
                'price' => $adj['price'],
                'stock_type' => 'finished_goods',
                'store_location_id' => $adj['store_location_id'],
                'sku' => $adj['sku'],
                'finished_item_code' => $adj['finished_item_code'],
                'barcode' => $adj['sku'],
                'remarks' => 'Reconciliation adjustment to match counted physical stock (11,570)',
            ]);
        }
    }

    public function down(): void
    {
        // Revert adjustment entry if rolled back
        $entry = StockEntry::where('remarks', 'Stock Taking ST-20261123-019 Negative Stock Reconciliation Adjustment (CASINO WHITE)')->first();
        if ($entry) {
            StockEntryItem::where('stock_entry_id', $entry->id)->delete();
            $entry->delete();
        }
    }
};
