<?php

namespace App\Services;

use App\Models\StockEntry;
use App\Models\StockEntryAdjustment;
use App\Models\StockEntryItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FabricStockAdjustmentService
{
    /**
     * Build base query for matching fabric raw_material StockEntryItems.
     */
    private function buildMatchingQuery(array $filters)
    {
        $storeCategoryId = !empty($filters['store_category_id']) ? (int) $filters['store_category_id'] : 1;

        $query = StockEntryItem::query()
            ->leftJoin('stock_entries as se', 'stock_entry_items.stock_entry_id', '=', 'se.id')
            ->where('stock_entry_items.stock_type', 'raw_material')
            ->where(function ($q) use ($storeCategoryId) {
                $q->where('stock_entry_items.store_category_id', $storeCategoryId);
                if ($storeCategoryId === 1) {
                    $q->orWhereNull('stock_entry_items.store_category_id');
                }
            })
            ->whereNull('stock_entry_items.deleted_at')
            ->whereNull('se.deleted_at')
            ->where(function ($q) {
                $q->where('se.entry_type', '!=', 'Stock Adjustment')
                  ->orWhereNull('se.entry_type')
                  ->orWhere('stock_entry_items.qty_in', '>', 0);
            })
            ->select('stock_entry_items.*', 'se.stock_entry_no', 'se.stock_date');

        if ($storeCategoryId !== 1) {
            $query->join('raw_materials as rm', 'stock_entry_items.raw_material_id', '=', 'rm.id')
                ->where('rm.store_category_id', $storeCategoryId)
                ->whereNull('rm.deleted_at');
        }

        if (!empty($filters['brand_id'])) {
            $query->where('stock_entry_items.brand_id', (int)$filters['brand_id']);
        } elseif (!empty($filters['brand']) && $filters['brand'] !== 'N/A') {
            $bIds = DB::table('brands')->where('brand_name', trim($filters['brand']))->pluck('id')->toArray();
            if (!empty($bIds)) {
                $query->whereIn('stock_entry_items.brand_id', $bIds);
            }
        }

        if (!empty($filters['style_id'])) {
            $query->where('stock_entry_items.style_id', (int)$filters['style_id']);
        } elseif (!empty($filters['style_name']) && $filters['style_name'] !== 'N/A' && $filters['style_name'] !== 'OTHER') {
            $styleName = trim($filters['style_name']);
            $sIds = DB::table('styles')->where('style_name', 'like', "%{$styleName}%")->pluck('id')->toArray();
            if (!empty($sIds)) {
                $query->whereIn('stock_entry_items.style_id', $sIds);
            }
        }

        if (!empty($filters['fabric_width_id'])) {
            $query->where('stock_entry_items.fabric_width_id', (int)$filters['fabric_width_id']);
        } elseif (!empty($filters['width']) && $filters['width'] !== 'N/A' && $filters['width'] !== '-') {
            $width = trim((string)$filters['width']);
            $wIds = DB::table('fabric_sizes')->where('width', $width)->pluck('id')->toArray();
            $query->where(function ($q) use ($wIds, $width) {
                if (!empty($wIds)) {
                    $q->whereIn('stock_entry_items.fabric_width_id', $wIds)
                      ->orWhere('stock_entry_items.size', $width);
                } else {
                    $q->where('stock_entry_items.size', $width);
                }
            });
        }

        if (!empty($filters['raw_material_id'])) {
            $query->where('stock_entry_items.raw_material_id', (int) $filters['raw_material_id']);
        } else {
            $artNo = trim((string)($filters['art_no'] ?? ''));
            if ($artNo !== '') {
                $query->where('stock_entry_items.art_no', $artNo);
            }
        }

        return $query;
    }

    /**
     * Get prior shortage adjustments (qty < 0) per stock_entry_item_id that were recorded
     * via separate Stock Adjustment Outward entries (not by mutating original qty_out).
     */
    public static function getPriorShortagesByStockItemIds(array $itemIds): array
    {
        if (empty($itemIds)) {
            return [];
        }

        $itemIdSet = array_flip($itemIds);

        $validEntryNos = DB::table('stock_entries as se2')
            ->join('stock_entry_items as sei2', 'sei2.stock_entry_id', '=', 'se2.id')
            ->where('se2.entry_type', 'Stock Adjustment')
            ->where('sei2.qty_in', 0)
            ->where('sei2.qty_out', '>', 0)
            ->whereNull('se2.deleted_at')
            ->whereNull('sei2.deleted_at')
            ->distinct()
            ->pluck('se2.stock_entry_no')
            ->flip()
            ->all();

        if (empty($validEntryNos)) {
            return [];
        }

        $rows = StockEntryAdjustment::where('qty', '<', 0)
            ->whereNull('deleted_at')
            ->select('stock_entry_item_id', 'adjustment_no', 'qty')
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            $itemId = $row->stock_entry_item_id;
            if (!isset($itemIdSet[$itemId])) {
                continue;
            }
            $baseNo = explode('-L', (string) $row->adjustment_no)[0];
            if (isset($validEntryNos[$baseNo])) {
                $totals[$itemId] = ($totals[$itemId] ?? 0.0) + abs((float) $row->qty);
            }
        }

        foreach ($totals as $itemId => $val) {
            $totals[$itemId] = round($val, 2);
        }

        return $totals;
    }

    private function getPriorShortageByItem(array $itemIds): array
    {
        return self::getPriorShortagesByStockItemIds($itemIds);
    }

    /**
     * Get current closing stock summary and FIFO lot breakdown for a fabric art_no.
     */
    public function getClosingSummary(array $filters): array
    {
        $items = $this->buildMatchingQuery($filters)
            ->orderByRaw('COALESCE(se.stock_date, DATE(stock_entry_items.created_at)) ASC')
            ->orderBy('stock_entry_items.id', 'asc')
            ->get();

        $priorShortages = $this->getPriorShortageByItem($items->pluck('id')->all());

        $totalClosing = 0.0;
        $lots = [];

        foreach ($items as $item) {
            $priorShortage = (float) ($priorShortages[$item->id] ?? 0.0);
            $effectiveOutward = round((float)$item->qty_out + $priorShortage, 2);
            $bal = round((float)$item->qty_in - $effectiveOutward, 2);
            if ($bal <= 0) {
                continue;
            }
            $totalClosing = round($totalClosing + $bal, 2);
            $lots[] = [
                'id' => $item->id,
                'stock_entry_no' => $item->stock_entry_no ?: '-',
                'stock_date' => $item->stock_date ? date('d-m-Y', strtotime($item->stock_date)) : '-',
                'qty_in' => round((float)$item->qty_in, 2),
                'qty_out' => $effectiveOutward,
                'balance' => $bal,
                'price' => round((float)$item->price, 2),
            ];
        }

        return [
            'current_closing' => $totalClosing,
            'total_lots' => count($lots),
            'lots' => $lots,
        ];
    }

    /**
     * Get current closing stock summary grouped by Art No & Width for bulk adjustment.
     */
    public function getBulkClosingSummary(array $filters): array
    {
        $storeCategoryId = !empty($filters['store_category_id']) ? (int) $filters['store_category_id'] : 1;

        if ($storeCategoryId !== 1) {
            $items = $this->buildMatchingQuery($filters)
                ->addSelect('rm.name as rm_name', 'rm.code as rm_code')
                ->orderBy('rm.name', 'asc')
                ->orderByRaw('COALESCE(se.stock_date, DATE(stock_entry_items.created_at)) ASC')
                ->orderBy('stock_entry_items.id', 'asc')
                ->get();

            if ($items->isEmpty()) {
                return [];
            }

            $priorShortages = $this->getPriorShortageByItem($items->pluck('id')->all());
            $grouped = [];

            foreach ($items as $item) {
                $rmId = $item->raw_material_id ? (int) $item->raw_material_id : null;
                $materialName = trim((string) ($item->rm_name ?? ''));
                $materialCode = trim((string) ($item->rm_code ?? ''));
                $artNo = trim((string) ($item->art_no ?? ''));
                $displayName = $materialName !== '' ? $materialName : ($artNo !== '' ? $artNo : ('Item #' . $item->id));
                $groupKey = $rmId ? ('rm:' . $rmId) : ('art:' . $displayName);

                if (!isset($grouped[$groupKey])) {
                    $grouped[$groupKey] = [
                        'raw_material_id' => $rmId,
                        'material_name' => $displayName,
                        'material_code' => $materialCode,
                        'art_no' => $materialCode !== '' ? $materialCode : $artNo,
                        'fabric_width_id' => null,
                        'width' => '-',
                        'current_closing' => 0.0,
                        'total_lots' => 0,
                        'lots' => [],
                    ];
                }

                $priorShortage = (float) ($priorShortages[$item->id] ?? 0.0);
                $effectiveOutward = round((float) $item->qty_out + $priorShortage, 2);
                $bal = round((float) $item->qty_in - $effectiveOutward, 2);

                if ($bal <= 0) {
                    continue;
                }

                $grouped[$groupKey]['current_closing'] = round($grouped[$groupKey]['current_closing'] + $bal, 2);
                $grouped[$groupKey]['lots'][] = [
                    'id' => $item->id,
                    'stock_entry_no' => $item->stock_entry_no ?: '-',
                    'stock_date' => $item->stock_date ? date('d-m-Y', strtotime($item->stock_date)) : '-',
                    'qty_in' => round((float) $item->qty_in, 2),
                    'qty_out' => $effectiveOutward,
                    'balance' => $bal,
                    'price' => round((float) $item->price, 2),
                ];
                $grouped[$groupKey]['total_lots'] = count($grouped[$groupKey]['lots']);
            }

            $rows = array_values($grouped);
            usort($rows, fn ($a, $b) => strnatcasecmp($a['material_name'], $b['material_name']));
            return $rows;
        }

        $items = $this->buildMatchingQuery($filters)
            ->whereNotNull('stock_entry_items.art_no')
            ->where('stock_entry_items.art_no', '!=', '')
            ->orderBy('stock_entry_items.art_no', 'asc')
            ->orderByRaw('COALESCE(se.stock_date, DATE(stock_entry_items.created_at)) ASC')
            ->orderBy('stock_entry_items.id', 'asc')
            ->get();

        if ($items->isEmpty()) {
            return [];
        }

        $priorShortages = $this->getPriorShortageByItem($items->pluck('id')->all());
        $widthMap = DB::table('fabric_sizes')
            ->whereNull('deleted_at')
            ->pluck('width', 'id')
            ->toArray();

        $grouped = [];

        foreach ($items as $item) {
            $artNo = trim((string) $item->art_no);
            if ($artNo === '') {
                continue;
            }

            $widthId = $item->fabric_width_id ? (int) $item->fabric_width_id : null;
            $widthLabel = $widthId && isset($widthMap[$widthId])
                ? (string) $widthMap[$widthId]
                : (trim((string) $item->size) !== '' ? trim((string) $item->size) : '-');

            $groupKey = $artNo . '||' . ($widthId ? ('id:' . $widthId) : ('sz:' . $widthLabel));

            if (!isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'art_no' => $artNo,
                    'fabric_width_id' => $widthId,
                    'width' => $widthLabel,
                    'current_closing' => 0.0,
                    'total_lots' => 0,
                    'lots' => [],
                ];
            }

            $priorShortage = (float) ($priorShortages[$item->id] ?? 0.0);
            $effectiveOutward = round((float) $item->qty_out + $priorShortage, 2);
            $bal = round((float) $item->qty_in - $effectiveOutward, 2);

            if ($bal <= 0) {
                continue;
            }

            $grouped[$groupKey]['current_closing'] = round($grouped[$groupKey]['current_closing'] + $bal, 2);
            $grouped[$groupKey]['lots'][] = [
                'id' => $item->id,
                'stock_entry_no' => $item->stock_entry_no ?: '-',
                'stock_date' => $item->stock_date ? date('d-m-Y', strtotime($item->stock_date)) : '-',
                'qty_in' => round((float) $item->qty_in, 2),
                'qty_out' => $effectiveOutward,
                'balance' => $bal,
                'price' => round((float) $item->price, 2),
            ];
            $grouped[$groupKey]['total_lots'] = count($grouped[$groupKey]['lots']);
        }

        $rows = array_values($grouped);
        usort($rows, function ($a, $b) {
            $cmp = strnatcasecmp($a['art_no'], $b['art_no']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return strnatcasecmp($a['width'], $b['width']);
        });

        return $rows;
    }

    /**
     * Bulk adjust closing stock for multiple Art Nos in a single transaction.
     */
    public function adjustBulkClosing(array $items, string $reason, string $approvedBy, array $baseFilters = []): array
    {
        return DB::transaction(function () use ($items, $reason, $approvedBy, $baseFilters) {
            $count = StockEntryAdjustment::withTrashed()->count();
            do {
                $count++;
                $masterAdjNo = 'ADJ-SE-' . date('Ymd') . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);
            } while (
                StockEntryAdjustment::withTrashed()
                    ->where(function ($q) use ($masterAdjNo) {
                        $q->where('adjustment_no', $masterAdjNo)
                          ->orWhere('adjustment_no', 'like', $masterAdjNo . '-A%');
                    })
                    ->exists()
            );

            $results = [];

            foreach (array_values($items) as $idx => $entry) {
                $itemAdjNo = count($items) > 1 ? ($masterAdjNo . '-A' . ($idx + 1)) : $masterAdjNo;
                $params = [
                    'store_category_id' => !empty($baseFilters['store_category_id']) ? (int) $baseFilters['store_category_id'] : 1,
                    'brand_id' => $baseFilters['brand_id'] ?? null,
                    'style_id' => $baseFilters['style_id'] ?? null,
                    'raw_material_id' => !empty($entry['raw_material_id']) ? (int) $entry['raw_material_id'] : null,
                    'fabric_width_id' => !empty($entry['fabric_width_id']) ? $entry['fabric_width_id'] : null,
                    'width' => (empty($entry['fabric_width_id']) && !empty($entry['width']) && $entry['width'] !== '-') ? $entry['width'] : null,
                    'art_no' => trim((string) ($entry['art_no'] ?? '')),
                    'target_closing' => $entry['target_closing'],
                    'reason' => $reason,
                    'approved_by' => $approvedBy,
                    'batch_adj_no' => $itemAdjNo,
                ];

                $res = $this->adjustClosing($params);
                $res['master_adjustment_no'] = $masterAdjNo;
                $res['art_no'] = $params['art_no'];
                $res['raw_material_id'] = $params['raw_material_id'];
                $res['material_name'] = $entry['material_name'] ?? $params['art_no'];
                $res['width'] = $entry['width'] ?? '-';
                $results[] = $res;
            }

            return $results;
        });
    }

    /**
     * Adjust closing stock to a target physical closing qty using FIFO knock-off for shortages
     * or an explicit Stock Adjustment entry for excesses.
     */
    public function adjustClosing(array $params): array
    {
        $targetClosing = round((float)$params['target_closing'], 2);
        if ($targetClosing < 0) {
            throw ValidationException::withMessages(['target_closing' => ['Target closing cannot be negative.']]);
        }

        return DB::transaction(function () use ($params, $targetClosing) {
            $items = $this->buildMatchingQuery($params)
                ->orderByRaw('COALESCE(se.stock_date, DATE(stock_entry_items.created_at)) ASC')
                ->orderBy('stock_entry_items.id', 'asc')
                ->lockForUpdate()
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['art_no' => ['No matching fabric stock items found for the selected filters.']]);
            }

            $priorShortages = $this->getPriorShortageByItem($items->pluck('id')->all());

            $currentClosing = 0.0;
            foreach ($items as $item) {
                $priorShortage = (float) ($priorShortages[$item->id] ?? 0.0);
                $currentClosing = round($currentClosing + max(0.0, (float)$item->qty_in - (float)$item->qty_out - $priorShortage), 2);
            }

            $diff = round($targetClosing - $currentClosing, 2);
            if (abs($diff) < 0.005) {
                throw ValidationException::withMessages(['target_closing' => ["No adjustment needed. Current closing is already {$currentClosing}."]]);
            }

            if (!empty($params['batch_adj_no'])) {
                $batchAdjNo = $params['batch_adj_no'];
            } else {
                $count = StockEntryAdjustment::withTrashed()->count();
                do {
                    $count++;
                    $batchAdjNo = 'ADJ-SE-' . date('Ymd') . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);
                } while (StockEntryAdjustment::withTrashed()->where('adjustment_no', $batchAdjNo)->exists());
            }

            $affectedLots = [];
            $lotIndex = 0;

            if ($diff < 0) {
                // Shortage: Create one batch Stock Adjustment Outward transaction without mutating original qty_out
                $remainingToDeduct = abs($diff);
                $template = $items->first(function ($it) use ($priorShortages) {
                    $priorShortage = (float) ($priorShortages[$it->id] ?? 0.0);
                    return round((float)$it->qty_in - (float)$it->qty_out - $priorShortage, 2) > 0;
                }) ?? $items->first();

                $outwardEntry = StockEntry::create([
                    'stock_entry_no' => $batchAdjNo,
                    'stock_date' => date('Y-m-d'),
                    'warehouse_id' => $template->warehouse_id,
                    'entry_type' => 'Stock Adjustment',
                    'remarks' => $params['reason'],
                    'status' => 'Posted',
                    'created_by' => auth()->id() ?? 1,
                ]);

                StockEntryItem::create([
                    'stock_entry_id' => $outwardEntry->id,
                    'stock_type' => 'raw_material',
                    'art_no' => $template->art_no,
                    'raw_material_id' => $template->raw_material_id,
                    'store_category_id' => $template->store_category_id ?? 1,
                    'store_location_id' => $template->store_location_id,
                    'warehouse_id' => $template->warehouse_id,
                    'style_id' => $template->style_id,
                    'fabric_width_id' => $template->fabric_width_id,
                    'size' => $template->size,
                    'color_id' => $template->color_id,
                    'brand_id' => $template->brand_id,
                    'uom_id' => $template->uom_id,
                    'qty_in' => 0,
                    'qty_out' => $remainingToDeduct,
                    'price' => $template->price,
                ]);

                foreach ($items as $item) {
                    if ($remainingToDeduct <= 0) {
                        break;
                    }
                    $priorShortage = (float) ($priorShortages[$item->id] ?? 0.0);
                    $avail = round((float)$item->qty_in - (float)$item->qty_out - $priorShortage, 2);
                    if ($avail <= 0) {
                        continue;
                    }

                    $deduct = round(min($avail, $remainingToDeduct), 2);

                    $lotIndex++;
                    $lotAdjNo = $lotIndex === 1 ? $batchAdjNo : ($batchAdjNo . '-L' . $lotIndex);

                    $newBal = round($avail - $deduct, 2);
                    StockEntryAdjustment::create([
                        'adjustment_no' => $lotAdjNo,
                        'stock_entry_item_id' => $item->id,
                        'raw_material_id' => $item->raw_material_id,
                        'store_category_id' => $item->store_category_id ?? (!empty($params['store_category_id']) ? (int) $params['store_category_id'] : 1),
                        'qty' => -$deduct,
                        'previous_stock' => $avail,
                        'new_stock' => $newBal,
                        'approved_by' => $params['approved_by'],
                        'reason' => $params['reason'],
                        'status' => 'Posted',
                        'created_by' => auth()->id() ?? 1,
                    ]);

                    $affectedLots[] = [
                        'adjustment_no' => $lotAdjNo,
                        'stock_entry_item_id' => $item->id,
                        'stock_entry_no' => $item->stock_entry_no,
                        'deducted' => $deduct,
                        'new_balance' => $newBal,
                    ];

                    $remainingToDeduct = round($remainingToDeduct - $deduct, 2);
                }
            } else {
                // Excess: Create an explicit Stock Adjustment inward entry so historical GRN/Invoice rows stay intact
                $adjNo = $batchAdjNo;
                $template = $items->last();
                $stockEntry = StockEntry::create([
                    'stock_entry_no' => $adjNo,
                    'stock_date' => date('Y-m-d'),
                    'warehouse_id' => $template->warehouse_id,
                    'entry_type' => 'Stock Adjustment',
                    'remarks' => $params['reason'],
                    'status' => 'Posted',
                    'created_by' => auth()->id() ?? 1,
                ]);

                $newItem = StockEntryItem::create([
                    'stock_entry_id' => $stockEntry->id,
                    'stock_type' => 'raw_material',
                    'art_no' => $template->art_no,
                    'raw_material_id' => $template->raw_material_id,
                    'store_category_id' => $template->store_category_id ?? 1,
                    'store_location_id' => $template->store_location_id,
                    'warehouse_id' => $template->warehouse_id,
                    'style_id' => $template->style_id,
                    'fabric_width_id' => $template->fabric_width_id,
                    'size' => $template->size,
                    'color_id' => $template->color_id,
                    'brand_id' => $template->brand_id,
                    'uom_id' => $template->uom_id,
                    'qty_in' => $diff,
                    'qty_out' => 0,
                    'price' => $template->price,
                ]);

                StockEntryAdjustment::create([
                    'adjustment_no' => $adjNo,
                    'stock_entry_item_id' => $newItem->id,
                    'raw_material_id' => $newItem->raw_material_id,
                    'store_category_id' => $newItem->store_category_id ?? (!empty($params['store_category_id']) ? (int) $params['store_category_id'] : 1),
                    'qty' => $diff,
                    'previous_stock' => $currentClosing,
                    'new_stock' => $targetClosing,
                    'approved_by' => $params['approved_by'],
                    'reason' => $params['reason'],
                    'status' => 'Posted',
                    'created_by' => auth()->id() ?? 1,
                ]);

                $affectedLots[] = [
                    'stock_entry_item_id' => $newItem->id,
                    'stock_entry_no' => $adjNo,
                    'added' => $diff,
                    'new_balance' => $diff,
                ];
            }

            return [
                'adjustment_no' => $batchAdjNo,
                'previous_closing' => $currentClosing,
                'target_closing' => $targetClosing,
                'difference' => $diff,
                'affected_lots' => $affectedLots,
            ];
        });
    }
}
