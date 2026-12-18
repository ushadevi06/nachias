<?php

namespace App\Console\Commands;

use App\Models\StockEntry;
use App\Models\StockEntryItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ConvertDhotiStoreStock extends Command
{
    protected $signature = 'stock:convert-dhoti-store
                            {--from-category=2 : Source store_category_id (default 2 = ACCESSORIES)}
                            {--to-category=7 : Target store_category_id (default 7 = DHOTIES STORE)}
                            {--raw-material-id= : Optional single raw_material_id to test/convert one item}
                            {--outward-only : Only nil out source store balances without creating target inward entries}
                            {--dry-run : Preview the conversion without modifying the database}';

    protected $description = 'Transfer remaining stock balances of raw materials belonging to DHOTIES STORE from ACCESSORIES to DHOTIES STORE without altering historical POs or Stock Entries';

    public function handle(): int
    {
        $fromCategory = (int) $this->option('from-category');
        $toCategory = (int) $this->option('to-category');
        $rawMaterialId = $this->option('raw-material-id') ? (int) $this->option('raw-material-id') : null;
        $outwardOnly = (bool) $this->option('outward-only');
        $dryRun = (bool) $this->option('dry-run');

        $itemsQuery = StockEntryItem::query()
            ->join('raw_materials as rm', 'stock_entry_items.raw_material_id', '=', 'rm.id')
            ->where('rm.store_category_id', $toCategory)
            ->where('stock_entry_items.store_category_id', $fromCategory)
            ->whereRaw('(stock_entry_items.qty_in - COALESCE(stock_entry_items.qty_out, 0)) > 0')
            ->whereNull('stock_entry_items.deleted_at')
            ->whereNull('rm.deleted_at');

        if ($rawMaterialId) {
            $itemsQuery->where('stock_entry_items.raw_material_id', $rawMaterialId);
        }

        $items = $itemsQuery
            ->select('stock_entry_items.*', 'rm.code as rm_code', 'rm.name as rm_name')
            ->orderBy('stock_entry_items.id')
            ->get();

        if ($items->isEmpty()) {
            $this->info('No mismatched stock rows found to convert.');
            return self::SUCCESS;
        }

        $totalBalance = $items->sum(fn ($item) => round((float) $item->qty_in - (float) ($item->qty_out ?? 0), 2));
        $this->info(sprintf(
            'Found %d stock_entry_items rows (Total Balance Qty: %s) to move from category %d -> %d.',
            $items->count(),
            number_format($totalBalance, 2),
            $fromCategory,
            $toCategory
        ));

        $grouped = $items->groupBy(fn ($item) => ($item->warehouse_id ?? 'null') . '|' . ($item->store_type_id ?? 'null'));

        if ($dryRun) {
            foreach ($grouped as $key => $group) {
                $groupQty = $group->sum(fn ($i) => round((float) $i->qty_in - (float) ($i->qty_out ?? 0), 2));
                $this->line(sprintf('  [DRY-RUN] Group (%s): %d rows, Qty: %s', $key, $group->count(), number_format($groupQty, 2)));
            }
            $this->comment('Dry run complete. Re-run without --dry-run to apply changes.');
            return self::SUCCESS;
        }

        $today = now()->toDateString();
        $datePrefix = 'SE-CONV-' . now()->format('Ymd') . '-';
        $lastNo = StockEntry::where('stock_entry_no', 'like', $datePrefix . '%')
            ->orderByDesc('id')
            ->value('stock_entry_no');
        $seq = $lastNo ? ((int) substr($lastNo, strlen($datePrefix))) + 1 : 1;

        DB::transaction(function () use ($grouped, $toCategory, $outwardOnly, $today, $datePrefix, &$seq) {
            if ($outwardOnly) {
                $nilledCount = 0;
                $nilledQty = 0.0;
                foreach ($grouped as $group) {
                    foreach ($group as $src) {
                        $balance = round((float) $src->qty_in - (float) ($src->qty_out ?? 0), 2);
                        if ($balance <= 0) {
                            continue;
                        }
                        $src->qty_out = round((float) ($src->qty_out ?? 0) + $balance, 2);
                        $src->save();
                        $nilledCount++;
                        $nilledQty += $balance;
                    }
                }
                $this->info(sprintf('Outward-only complete: Nilled %d rows (Total Qty: %s) in source category. No target inward entries created.', $nilledCount, number_format($nilledQty, 2)));
                return;
            }

            foreach ($grouped as $group) {
                $first = $group->first();
                $entryNo = $datePrefix . str_pad((string) $seq++, 4, '0', STR_PAD_LEFT);
                $totalValue = 0.0;

                $conversionEntry = StockEntry::create([
                    'stock_entry_no' => $entryNo,
                    'price' => 0,
                    'stock_date' => $today,
                    'entry_type' => 'Stock Conversion',
                    'warehouse_id' => $first->warehouse_id,
                    'store_type_id' => $first->store_type_id,
                    'remarks' => 'Store Category Conversion: ACCESSORIES to DHOTIES STORE',
                    'status' => 'Posted',
                    'created_by' => 1,
                ]);

                foreach ($group as $src) {
                    $balance = round((float) $src->qty_in - (float) ($src->qty_out ?? 0), 2);
                    if ($balance <= 0) {
                        continue;
                    }

                    $src->qty_out = round((float) ($src->qty_out ?? 0) + $balance, 2);
                    $src->save();

                    $unitPrice = (float) ($src->price ?? 0);
                    $totalValue += $balance * $unitPrice;

                    StockEntryItem::create([
                        'stock_entry_id' => $conversionEntry->id,
                        'stock_type' => $src->stock_type,
                        'grn_entry_item_id' => $src->grn_entry_item_id,
                        'art_no' => $src->art_no,
                        'raw_material_id' => $src->raw_material_id,
                        'item_id' => $src->item_id,
                        'finished_item_code' => $src->finished_item_code,
                        'sku' => $src->sku,
                        'qrcode' => $src->qrcode,
                        'barcode' => $src->barcode,
                        'fabric_type_id' => $src->fabric_type_id,
                        'style_id' => $src->style_id,
                        'brand_id' => $src->brand_id,
                        'fabric_width_id' => $src->fabric_width_id,
                        'fit_id' => $src->fit_id,
                        'sleeve_type' => $src->sleeve_type,
                        'size' => $src->size,
                        'color_id' => $src->color_id,
                        'store_category_id' => $toCategory,
                        'store_location_id' => $src->store_location_id,
                        'warehouse_id' => $src->warehouse_id,
                        'store_type_id' => $src->store_type_id,
                        'uom_id' => $src->uom_id,
                        'qty_in' => $balance,
                        'qty_out' => 0,
                        'price' => $unitPrice,
                    ]);
                }

                $conversionEntry->update(['price' => round($totalValue, 2)]);
                $this->info(sprintf('Created %s (%d items, Value: %s)', $entryNo, $group->count(), number_format($totalValue, 2)));
            }
        });

        $this->info('Store conversion completed successfully.');
        return self::SUCCESS;
    }
}
