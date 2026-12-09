<?php

namespace App\Console\Commands;

use App\Models\StoreType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixOverConvertedAssortedStock extends Command
{
    protected $signature = 'stock:fix-over-converted-assorted
        {--dry-run : Preview affected items without modifying the database}';

    protected $description = 'Find and fix Location-to-Assorted Stock Conversion entries that over-converted due to price-grouped negative adjustments';

    /**
     * Build the list of over-converted Location-to-Assorted items and any skipped rows.
     *
     * @return array{plan: array<int, array<string, mixed>>, skipped: array<int, array<int, mixed>>, total_deduct: float}
     */
    public static function buildPlan(): array
    {
        $targetStoreTypeId = (int) (StoreType::whereRaw('UPPER(TRIM(store_type_name)) = ?', ['SINGLE STORE (ASSORTED)'])
            ->orWhereRaw('UPPER(store_type_name) LIKE ?', ['%ASSORTED%'])
            ->value('id') ?? 12);

        $rows = DB::table('stock_entries as se_out')
            ->join('stock_entry_items as sei_out', function ($join) {
                $join->on('sei_out.stock_entry_id', '=', 'se_out.id')
                    ->whereNull('sei_out.deleted_at');
            })
            ->join('stock_entries as se_in', function ($join) {
                $join->on('se_in.reference_document', '=', 'se_out.reference_document')
                    ->where('se_in.entry_type', '=', 'Stock Conversion')
                    ->where('se_in.remarks', 'like', '%(IN)%')
                    ->whereNull('se_in.deleted_at');
            })
            ->join('stock_entry_items as sei_in', function ($join) {
                $join->on('sei_in.stock_entry_id', '=', 'se_in.id')
                    ->whereNull('sei_in.deleted_at')
                    ->whereRaw('sei_in.sku <=> sei_out.sku')
                    ->whereRaw('sei_in.size <=> sei_out.size')
                    ->whereRaw('sei_in.brand_id <=> sei_out.brand_id')
                    ->whereRaw('sei_in.warehouse_id <=> sei_out.warehouse_id')
                    ->whereRaw('sei_in.style_id <=> sei_out.style_id')
                    ->whereRaw('sei_in.sleeve_type <=> sei_out.sleeve_type')
                    ->whereRaw('sei_in.color_id <=> sei_out.color_id')
                    ->whereRaw('sei_in.uom_id <=> sei_out.uom_id')
                    ->whereRaw('sei_in.price <=> sei_out.price')
                    ->whereRaw('sei_in.store_location_id = COALESCE(se_in.to_store_location_id, sei_out.store_location_id)');
            })
            ->join(DB::raw("(
                SELECT
                    sei.warehouse_id,
                    sei.store_location_id,
                    sei.brand_id,
                    sei.sku,
                    sei.size,
                    SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) AS remaining_source_qty
                FROM stock_entry_items sei
                JOIN stock_entries se ON se.id = sei.stock_entry_id
                WHERE se.deleted_at IS NULL
                  AND sei.deleted_at IS NULL
                  AND sei.stock_type = 'finished_goods'
                  AND (sei.store_type_id IS NULL OR sei.store_type_id != {$targetStoreTypeId})
                GROUP BY sei.warehouse_id, sei.store_location_id, sei.brand_id, sei.sku, sei.size
                HAVING SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) < -0.0001
            ) as src"), function ($join) {
                $join->whereRaw('src.warehouse_id <=> sei_out.warehouse_id')
                    ->whereRaw('src.store_location_id <=> sei_out.store_location_id')
                    ->whereRaw('src.brand_id <=> sei_out.brand_id')
                    ->whereRaw('src.sku <=> sei_out.sku')
                    ->whereRaw('src.size <=> sei_out.size');
            })
            ->leftJoin('store_locations as sl', 'sl.id', '=', 'sei_out.store_location_id')
            ->where('se_out.entry_type', 'Stock Conversion')
            ->where('se_out.remarks', 'like', '%Location to Assorted%(OUT)%')
            ->whereNull('se_out.deleted_at')
            ->select(
                'se_out.id as out_entry_id',
                'se_out.stock_entry_no as out_entry_no',
                'se_out.stock_date',
                'se_in.id as in_entry_id',
                'se_in.stock_entry_no as in_entry_no',
                'sei_out.id as out_item_id',
                'sei_in.id as in_item_id',
                'sei_out.warehouse_id',
                'sei_out.store_location_id',
                'sei_out.brand_id',
                'sl.store_location',
                'sei_out.sku',
                'sei_out.art_no',
                'sei_out.size',
                'sei_out.qty_out as out_qty_out',
                'sei_in.qty_in as in_qty_in',
                'sei_in.qty_out as in_qty_out',
                'src.remaining_source_qty'
            )
            ->orderByDesc('se_out.id')
            ->orderBy('sl.store_location')
            ->orderBy('sei_out.sku')
            ->get();

        // Track remaining negative balance per source key so multiple conversions aren't double-adjusted
        $remainingExcessByKey = [];
        $plan = [];
        $skipped = [];

        foreach ($rows as $row) {
            $key = implode('|', [
                $row->warehouse_id ?? '',
                $row->store_location_id ?? '',
                $row->brand_id ?? '',
                $row->sku ?? '',
                $row->size ?? '',
            ]);

            if (!array_key_exists($key, $remainingExcessByKey)) {
                $remainingExcessByKey[$key] = round(abs((float) $row->remaining_source_qty), 2);
            }

            $excessLeft = $remainingExcessByKey[$key];
            if ($excessLeft <= 0.0001) {
                continue;
            }

            $oldOut = round((float) $row->out_qty_out, 2);
            $oldIn = round((float) $row->in_qty_in, 2);
            $inQtyOut = round((float) $row->in_qty_out, 2);

            $deduct = min($excessLeft, $oldOut, $oldIn);
            $newOut = round($oldOut - $deduct, 2);
            $newIn = round($oldIn - $deduct, 2);

            if ($newIn < $inQtyOut - 0.0001) {
                $skipped[] = [
                    $row->out_entry_no,
                    $row->store_location ?? '-',
                    $row->sku ?? '-',
                    $oldIn,
                    $inQtyOut,
                    $newIn,
                    'Skipped: new_in < existing qty_out',
                ];
                continue;
            }

            $remainingExcessByKey[$key] = round($excessLeft - $deduct, 2);
            $softDelete = ($newOut <= 0.0001 && $newIn <= 0.0001 && $inQtyOut <= 0.0001);

            $plan[] = [
                'out_entry_no' => $row->out_entry_no,
                'in_entry_no' => $row->in_entry_no,
                'out_item_id' => $row->out_item_id,
                'in_item_id' => $row->in_item_id,
                'location' => $row->store_location ?? '-',
                'sku' => $row->sku ?? '-',
                'art_no' => $row->art_no ?? '-',
                'size' => $row->size ?? '-',
                'old_qty' => $oldOut,
                'deduct_qty' => $deduct,
                'new_qty' => $newOut,
                'in_qty_out' => $inQtyOut,
                'action' => $softDelete ? 'SOFT_DELETE' : 'UPDATE',
            ];
        }

        return [
            'plan' => $plan,
            'skipped' => $skipped,
            'total_deduct' => round(array_sum(array_column($plan, 'deduct_qty')), 2),
        ];
    }

    /**
     * Apply the computed fix plan inside a database transaction.
     */
    public static function applyPlan(array $plan): int
    {
        if (empty($plan)) {
            return 0;
        }

        $now = now();
        DB::transaction(function () use ($plan, $now) {
            foreach ($plan as $p) {
                if ($p['action'] === 'SOFT_DELETE') {
                    DB::table('stock_entry_items')
                        ->whereIn('id', [$p['out_item_id'], $p['in_item_id']])
                        ->update([
                            'qty_in' => 0,
                            'qty_out' => 0,
                            'deleted_at' => $now,
                            'updated_at' => $now,
                        ]);
                } else {
                    DB::table('stock_entry_items')
                        ->where('id', $p['out_item_id'])
                        ->update([
                            'qty_out' => $p['new_qty'],
                            'updated_at' => $now,
                        ]);
                    DB::table('stock_entry_items')
                        ->where('id', $p['in_item_id'])
                        ->update([
                            'qty_in' => $p['new_qty'],
                            'updated_at' => $now,
                        ]);
                }
            }
        });

        return count($plan);
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = self::buildPlan();
        $plan = $result['plan'];
        $skipped = $result['skipped'];
        $totalDeduct = $result['total_deduct'];

        if (empty($plan) && empty($skipped)) {
            $this->info('No over-converted Location-to-Assorted stock items found.');
            return self::SUCCESS;
        }

        $this->table(
            ['OUT Entry', 'IN Entry', 'Location', 'SKU', 'Art No', 'Size', 'Old Qty', 'Deduct', 'New Qty', 'IN Outward', 'Action'],
            array_map(fn ($p) => [
                $p['out_entry_no'],
                $p['in_entry_no'],
                $p['location'],
                $p['sku'],
                $p['art_no'],
                $p['size'],
                number_format($p['old_qty'], 2),
                number_format($p['deduct_qty'], 2),
                number_format($p['new_qty'], 2),
                number_format($p['in_qty_out'], 2),
                $p['action'],
            ], $plan)
        );

        $this->info(sprintf(
            '%s: %d item(s) to fix, total over-converted qty = %.2f pcs.',
            $dryRun ? '[DRY RUN]' : '[APPLY]',
            count($plan),
            $totalDeduct
        ));

        if (!empty($skipped)) {
            $this->warn(count($skipped) . ' item(s) skipped due to existing outward exceeding new_in:');
            $this->table(['OUT Entry', 'Location', 'SKU', 'Old IN', 'IN Outward', 'New IN', 'Reason'], $skipped);
        }

        if ($dryRun) {
            $this->line('Dry run complete. Re-run without --dry-run to apply changes.');
            return self::SUCCESS;
        }

        $updatedCount = self::applyPlan($plan);
        $this->info("Successfully updated all {$updatedCount} over-converted item(s).");
        return self::SUCCESS;
    }
}
