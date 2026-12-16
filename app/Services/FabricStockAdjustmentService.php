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
        $query = StockEntryItem::query()
            ->leftJoin('stock_entries as se', 'stock_entry_items.stock_entry_id', '=', 'se.id')
            ->where('stock_entry_items.stock_type', 'raw_material')
            ->where(function ($q) {
                $q->where('stock_entry_items.store_category_id', 1)
                  ->orWhereNull('stock_entry_items.store_category_id');
            })
            ->whereNull('stock_entry_items.deleted_at')
            ->whereNull('se.deleted_at')
            ->select('stock_entry_items.*', 'se.stock_entry_no', 'se.stock_date');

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

        $artNo = trim((string)($filters['art_no'] ?? ''));
        if ($artNo !== '') {
            $query->where('stock_entry_items.art_no', $artNo);
        }

        return $query;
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

        $totalClosing = 0.0;
        $lots = [];

        foreach ($items as $item) {
            $bal = round((float)$item->qty_in - (float)$item->qty_out, 2);
            if ($bal <= 0) {
                continue;
            }
            $totalClosing = round($totalClosing + $bal, 2);
            $lots[] = [
                'id' => $item->id,
                'stock_entry_no' => $item->stock_entry_no ?: '-',
                'stock_date' => $item->stock_date ? date('d-m-Y', strtotime($item->stock_date)) : '-',
                'qty_in' => round((float)$item->qty_in, 2),
                'qty_out' => round((float)$item->qty_out, 2),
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

            $currentClosing = 0.0;
            foreach ($items as $item) {
                $currentClosing = round($currentClosing + max(0.0, (float)$item->qty_in - (float)$item->qty_out), 2);
            }

            $diff = round($targetClosing - $currentClosing, 2);
            if (abs($diff) < 0.005) {
                throw ValidationException::withMessages(['target_closing' => ["No adjustment needed. Current closing is already {$currentClosing}."]]);
            }

            $count = StockEntryAdjustment::withTrashed()->count();
            $batchAdjNo = 'ADJ-SE-' . date('Ymd') . '-' . str_pad($count + 1, 4, '0', STR_PAD_LEFT);
            $affectedLots = [];

            if ($diff < 0) {
                // Shortage: FIFO knock-off oldest positive-balance lots without mutating historical qty_in
                $remainingToDeduct = abs($diff);

                foreach ($items as $item) {
                    if ($remainingToDeduct <= 0) {
                        break;
                    }
                    $avail = round((float)$item->qty_in - (float)$item->qty_out, 2);
                    if ($avail <= 0) {
                        continue;
                    }

                    $deduct = round(min($avail, $remainingToDeduct), 2);
                    $item->qty_out = round((float)$item->qty_out + $deduct, 2);
                    $item->save();

                    $count++;
                    $lotAdjNo = 'ADJ-SE-' . date('Ymd') . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);

                    $newBal = round($avail - $deduct, 2);
                    StockEntryAdjustment::create([
                        'adjustment_no' => $lotAdjNo,
                        'stock_entry_item_id' => $item->id,
                        'raw_material_id' => $item->raw_material_id,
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
