<?php

namespace App\Console\Commands;

use App\Models\StockEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ZeroNegativeStock extends Command
{
    protected $signature = 'stock:zero-negative
        {--dry-run : Preview affected rows and generate CSV without modifying the database}
        {--warehouse= : Optional warehouse_id filter}
        {--location= : Optional store_location_id filter}';

    protected $description = 'Zero out negative finished-goods stock balances at Store + Location level via a single traceable Stock Adjustment (IN) entry';

    /**
     * Build the list of negative Store + Location stock balances.
     *
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     total_rows: int,
     *     distinct_skus: int,
     *     total_qty: float
     * }
     */
    public static function buildPlan(?int $warehouseId = null, ?int $storeLocationId = null): array
    {
        $query = DB::table('stock_entry_items as sei')
            ->join('stock_entries as se', function ($join) {
                $join->on('se.id', '=', 'sei.stock_entry_id')
                    ->whereNull('se.deleted_at');
            })
            ->leftJoin('warehouses as w', 'w.id', '=', 'sei.warehouse_id')
            ->leftJoin('store_types as st', 'st.id', '=', 'sei.store_type_id')
            ->leftJoin('store_locations as sl', 'sl.id', '=', 'sei.store_location_id')
            ->leftJoin('brands as b', 'b.id', '=', 'sei.brand_id')
            ->whereNull('sei.deleted_at')
            ->where('sei.stock_type', 'finished_goods');

        if ($warehouseId !== null) {
            $query->where('sei.warehouse_id', $warehouseId);
        }
        if ($storeLocationId !== null) {
            $query->where('sei.store_location_id', $storeLocationId);
        }

        $records = $query
            ->groupBy(
                'sei.store_location_id',
                'sei.brand_id',
                'sei.sku',
                'sei.size'
            )
            ->havingRaw('SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) < -0.0001')
            ->select(
                'sei.store_location_id',
                'sei.brand_id',
                'sei.sku',
                'sei.size',
                DB::raw('MAX(sei.warehouse_id) as warehouse_id'),
                DB::raw('MAX(sei.store_type_id) as store_type_id'),
                DB::raw('MAX(w.warehouse_name) as warehouse_name'),
                DB::raw('MAX(st.store_type_name) as store_type_name'),
                DB::raw('MAX(sl.store_location) as store_location'),
                DB::raw('MAX(b.brand_name) as brand_name'),
                DB::raw('MAX(sei.art_no) as art_no'),
                DB::raw('MAX(sei.finished_item_code) as finished_item_code'),
                DB::raw('MAX(sei.barcode) as barcode'),
                DB::raw('MAX(sei.style_id) as style_id'),
                DB::raw('MAX(sei.sleeve_type) as sleeve_type'),
                DB::raw('MAX(sei.color_id) as color_id'),
                DB::raw('MAX(sei.uom_id) as uom_id'),
                DB::raw('MAX(sei.price) as price'),
                DB::raw('MAX(sei.item_id) as item_id'),
                DB::raw('MAX(sei.store_category_id) as store_category_id'),
                DB::raw('MAX(sei.fit_id) as fit_id'),
                DB::raw('SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) as net_qty')
            )
            ->orderBy('warehouse_name')
            ->orderBy('store_location')
            ->orderBy('sei.sku')
            ->orderBy('sei.size')
            ->get();

        $rows = [];
        $skuSet = [];
        $totalQty = 0.0;

        foreach ($records as $r) {
            $netQty = round((float) $r->net_qty, 2);
            $adjustQty = round(abs($netQty), 2);
            if ($adjustQty <= 0) {
                continue;
            }

            $skuKey = (string) ($r->sku ?? '');
            if ($skuKey !== '') {
                $skuSet[$skuKey] = true;
            }
            $totalQty = round($totalQty + $adjustQty, 2);

            $rows[] = [
                'warehouse_id' => $r->warehouse_id,
                'warehouse_name' => $r->warehouse_name ?? '-',
                'store_type_id' => $r->store_type_id,
                'store_type_name' => $r->store_type_name ?? '-',
                'store_location_id' => $r->store_location_id,
                'store_location' => $r->store_location ?? '-',
                'brand_id' => $r->brand_id,
                'brand_name' => $r->brand_name ?? '-',
                'sku' => $r->sku ?? '',
                'art_no' => $r->art_no ?? '',
                'finished_item_code' => $r->finished_item_code ?? '',
                'barcode' => $r->barcode ?? '',
                'size' => $r->size ?? '',
                'style_id' => $r->style_id,
                'sleeve_type' => $r->sleeve_type,
                'color_id' => $r->color_id,
                'uom_id' => $r->uom_id,
                'price' => $r->price !== null ? (float) $r->price : 0.0,
                'item_id' => $r->item_id,
                'store_category_id' => $r->store_category_id,
                'fit_id' => $r->fit_id,
                'current_net_qty' => $netQty,
                'adjust_qty' => $adjustQty,
            ];
        }

        return [
            'rows' => $rows,
            'total_rows' => count($rows),
            'distinct_skus' => count($skuSet),
            'total_qty' => $totalQty,
        ];
    }

    /**
     * Write the preview rows to a CSV file and return the path.
     */
    public static function writeCsv(array $rows, string $filePath): string
    {
        $dir = dirname($filePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $handle = fopen($filePath, 'w');
        fputcsv($handle, [
            'Warehouse',
            'Store Type',
            'Store Location',
            'Brand',
            'SKU',
            'Art No',
            'Finished Item Code',
            'Size',
            'Price',
            'Current Net Qty',
            'Adjustment IN Qty',
            'New Net Qty',
        ]);

        foreach ($rows as $row) {
            fputcsv($handle, [
                $row['warehouse_name'],
                $row['store_type_name'],
                $row['store_location'],
                $row['brand_name'],
                $row['sku'],
                $row['art_no'],
                $row['finished_item_code'],
                $row['size'],
                number_format((float) $row['price'], 2, '.', ''),
                number_format((float) $row['current_net_qty'], 2, '.', ''),
                number_format((float) $row['adjust_qty'], 2, '.', ''),
                '0.00',
            ]);
        }

        fclose($handle);
        return $filePath;
    }

    /**
     * Apply the zero-negative adjustment inside a single DB transaction.
     *
     * @return array{
     *     stock_entry_id: int,
     *     stock_entry_no: string,
     *     reference_document: string,
     *     inserted_rows: int,
     *     total_qty: float
     * }
     */
    public static function applyPlan(array $rows, ?int $userId = null): array
    {
        if (empty($rows)) {
            throw new \InvalidArgumentException('No negative stock rows to adjust.');
        }

        $now = now();
        $stamp = $now->format('Ymd-His');
        $entryNo = 'SE-ZNS-' . $stamp;
        $refDoc = 'ZERO-NEG-' . $stamp;
        $actorId = $userId ?? (auth()->id() ?? 1);
        $totalQty = round(array_sum(array_column($rows, 'adjust_qty')), 2);

        return DB::transaction(function () use ($rows, $now, $entryNo, $refDoc, $actorId, $totalQty) {
            $stockEntry = StockEntry::create([
                'stock_entry_no' => $entryNo,
                'stock_date' => $now->toDateString(),
                'entry_type' => 'Stock Adjustment',
                'reference_document' => $refDoc,
                'remarks' => sprintf(
                    'Auto Stock Adjustment (IN) to zero out negative Store + Location balances (%d rows, %.2f qty)',
                    count($rows),
                    $totalQty
                ),
                'status' => 'Posted',
                'created_by' => $actorId,
            ]);

            $insertBatch = [];
            foreach ($rows as $row) {
                $insertBatch[] = [
                    'stock_entry_id' => $stockEntry->id,
                    'stock_type' => 'finished_goods',
                    'warehouse_id' => $row['warehouse_id'],
                    'store_type_id' => $row['store_type_id'],
                    'store_location_id' => $row['store_location_id'],
                    'brand_id' => $row['brand_id'],
                    'sku' => $row['sku'] !== '' ? $row['sku'] : null,
                    'art_no' => $row['art_no'] !== '' ? $row['art_no'] : null,
                    'finished_item_code' => $row['finished_item_code'] !== '' ? $row['finished_item_code'] : null,
                    'barcode' => $row['barcode'] !== '' ? $row['barcode'] : null,
                    'size' => $row['size'] !== '' ? $row['size'] : null,
                    'style_id' => $row['style_id'],
                    'sleeve_type' => $row['sleeve_type'],
                    'color_id' => $row['color_id'],
                    'uom_id' => $row['uom_id'],
                    'price' => $row['price'],
                    'item_id' => $row['item_id'],
                    'store_category_id' => $row['store_category_id'],
                    'fit_id' => $row['fit_id'],
                    'qty_in' => $row['adjust_qty'],
                    'qty_out' => 0.00,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($insertBatch, 500) as $chunk) {
                DB::table('stock_entry_items')->insert($chunk);
            }

            return [
                'stock_entry_id' => (int) $stockEntry->id,
                'stock_entry_no' => $entryNo,
                'reference_document' => $refDoc,
                'inserted_rows' => count($rows),
                'total_qty' => $totalQty,
            ];
        });
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $warehouseId = $this->option('warehouse') !== null ? (int) $this->option('warehouse') : null;
        $locationId = $this->option('location') !== null ? (int) $this->option('location') : null;

        $plan = self::buildPlan($warehouseId, $locationId);
        $rows = $plan['rows'];

        if (empty($rows)) {
            $this->info('No negative finished-goods stock balances found at Store + Location level.');
            return self::SUCCESS;
        }

        $csvPath = self::writeCsv($rows, storage_path('app/negative_stock_preview.csv'));

        $this->table(
            ['Warehouse', 'Store Location', 'SKU', 'Size', 'Current Net', 'Adjust IN'],
            array_map(fn ($r) => [
                $r['warehouse_name'],
                $r['store_location'],
                $r['sku'],
                $r['size'],
                number_format($r['current_net_qty'], 2),
                '+' . number_format($r['adjust_qty'], 2),
            ], array_slice($rows, 0, 25))
        );

        if (count($rows) > 25) {
            $this->line(sprintf('... showing first 25 of %d rows (full list exported to CSV).', count($rows)));
        }

        $this->info(sprintf(
            '%s: %d Store+Location row(s), %d distinct SKU(s), total adjustment = +%.2f qty.',
            $dryRun ? '[DRY RUN]' : '[APPLY]',
            $plan['total_rows'],
            $plan['distinct_skus'],
            $plan['total_qty']
        ));
        $this->line('Preview CSV: ' . $csvPath);

        if ($dryRun) {
            $this->line('Dry run complete. Re-run without --dry-run to apply changes.');
            return self::SUCCESS;
        }

        $result = self::applyPlan($rows);
        $this->info(sprintf(
            'Created Stock Entry %s (ref: %s) with %d item(s), total +%.2f qty.',
            $result['stock_entry_no'],
            $result['reference_document'],
            $result['inserted_rows'],
            $result['total_qty']
        ));

        return self::SUCCESS;
    }
}
