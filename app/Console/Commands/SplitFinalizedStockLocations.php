<?php

namespace App\Console\Commands;

use App\Models\StockEntry;
use App\Models\StockTakingScanLog;
use App\Models\StockTakingSession;
use App\Models\StoreType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SplitFinalizedStockLocations extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fg-stock-taking:split-locations
                            {--session= : Specific StockTakingSession ID to split}
                            {--dry-run : Preview sessions and SKUs without modifying the database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Post balanced store-location split StockEntry rows for already-finalized FG stock taking sessions';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $specificId = $this->option('session');
        $defaultFgStoreId = StoreType::whereNull('deleted_at')
            ->where('store_type_name', 'like', '%FINISHED GOODS%')
            ->value('id') ?? 3;

        if ($specificId) {
            $sessions = StockTakingSession::with('brand')
                ->whereNull('deleted_at')
                ->where('status', 'Completed')
                ->where('id', (int) $specificId)
                ->get();
        } else {
            // Only pick the latest Completed session per (brand_id, warehouse_id, store_type_id)
            // so older superseded sessions never overwrite newer stock locations.
            $allCompleted = StockTakingSession::with('brand')
                ->whereNull('deleted_at')
                ->where('status', 'Completed')
                ->orderByDesc('completed_at')
                ->orderByDesc('id')
                ->get();

            $seenScopes = [];
            $sessions = $allCompleted->filter(function ($s) use (&$seenScopes, $defaultFgStoreId) {
                $scopeKey = (int) ($s->brand_id ?? 0) . '|' . (int) ($s->store_type_id ?: $defaultFgStoreId);
                if (isset($seenScopes[$scopeKey])) {
                    return false;
                }
                $seenScopes[$scopeKey] = true;
                return true;
            })->values();
        }

        if ($sessions->isEmpty()) {
            $this->info('No matching Completed stock taking sessions found.');
            return self::SUCCESS;
        }

        $this->info(($dryRun ? '[DRY RUN] ' : '') . "Checking {$sessions->count()} latest Completed session(s)...");

        foreach ($sessions as $session) {
            $alreadyExists = StockEntry::whereNull('deleted_at')
                ->where('reference_document', $session->session_no)
                ->where('remarks', 'like', '%Store Location Split%')
                ->exists();

            if ($alreadyExists) {
                $this->line("SKIP  ID:{$session->id} ({$session->session_no} - {$session->brand?->brand_name}) — already split.");
                continue;
            }

            $totalBefore = (float) DB::table('stock_entry_items')
                ->whereNull('deleted_at')
                ->where('stock_type', 'finished_goods')
                ->where('brand_id', $session->brand_id)
                ->sum(DB::raw('COALESCE(qty_in, 0) - COALESCE(qty_out, 0)'));

            $res = $this->processSession($session, (int) $defaultFgStoreId, $dryRun);

            $totalAfter = $dryRun
                ? $totalBefore
                : (float) DB::table('stock_entry_items')
                    ->whereNull('deleted_at')
                    ->where('stock_type', 'finished_goods')
                    ->where('brand_id', $session->brand_id)
                    ->sum(DB::raw('COALESCE(qty_in, 0) - COALESCE(qty_out, 0)'));

            $entryLabel = $res['entry_no'] ?? ($dryRun ? 'DRY-RUN' : 'NONE');
            $this->info(sprintf(
                "%s ID:%-4d | %-16s | %-20s | Entry:%-8s | SKUs:%-4d | Rows:%-4d | Before:%.2f | After:%.2f",
                $dryRun ? 'PLAN ' : 'DONE ',
                $session->id,
                $session->session_no,
                $session->brand?->brand_name ?? 'N/A',
                $entryLabel,
                $res['skus'],
                $res['rows'],
                $totalBefore,
                $totalAfter
            ));
        }

        return self::SUCCESS;
    }

    /**
     * Build and optionally persist the balanced store location split for one session.
     */
    private function processSession(StockTakingSession $session, int $defaultFgStoreId, bool $dryRun): array
    {
        $run = function () use ($session, $defaultFgStoreId, $dryRun) {
            $targetWarehouseId = $session->warehouse_id ? (int) $session->warehouse_id : null;
            $targetStoreTypeId = $session->store_type_id ?: (StoreType::where('store_type_name', 'like', '%finished%')->value('id') ?: $defaultFgStoreId);

            $scanLocBreakdown = StockTakingScanLog::where('session_id', $session->id)
                ->whereNotNull('store_location_id')
                ->select('stock_taking_item_id', 'store_location_id', DB::raw('SUM(qty) as loc_qty'))
                ->groupBy('stock_taking_item_id', 'store_location_id')
                ->get()
                ->groupBy('stock_taking_item_id');

            $items = DB::table('stock_taking_items')->where('session_id', $session->id)->get();
            $multiItems = [];
            foreach ($items as $item) {
                if (floatval($item->scanned_qty) <= 0.0001 || empty($item->sku)) {
                    continue;
                }
                $itemLocs = ($scanLocBreakdown->get($item->id) ?? collect())
                    ->filter(fn ($r) => floatval($r->loc_qty) > 0.0001)
                    ->values();
                if ($itemLocs->count() > 1) {
                    $multiItems[] = ['item' => $item, 'locs' => $itemLocs];
                }
            }

            if (empty($multiItems)) {
                return ['skus' => 0, 'rows' => 0, 'entry_no' => null];
            }

            // Bulk-fetch live balances by (sku/barcode, store_location_id) in ONE query
            // instead of 1 query per SKU so live web requests never hit 503 timeout.
            $liveBaseQuery = DB::table('stock_entry_items')
                ->whereNull('deleted_at')
                ->where('stock_type', 'finished_goods');

            if ($session->brand_id) {
                $liveBaseQuery->where('brand_id', (int) $session->brand_id);
            }
            if ($targetWarehouseId) {
                $liveBaseQuery->where('warehouse_id', $targetWarehouseId);
            }
            if ((int) $targetStoreTypeId === $defaultFgStoreId) {
                $liveBaseQuery->where(function ($q) use ($targetStoreTypeId) {
                    $q->where('store_type_id', $targetStoreTypeId)
                        ->orWhereNull('store_type_id');
                });
            } else {
                $liveBaseQuery->where('store_type_id', $targetStoreTypeId);
            }

            $allLiveRows = $liveBaseQuery
                ->select(
                    'sku',
                    'barcode',
                    'store_location_id',
                    DB::raw('SUM(COALESCE(qty_in, 0) - COALESCE(qty_out, 0)) as loc_net_qty')
                )
                ->groupBy('sku', 'barcode', 'store_location_id')
                ->get();

            $liveBySkuLoc = [];
            foreach ($allLiveRows as $lr) {
                $qty = floatval($lr->loc_net_qty);
                if (abs($qty) <= 0.0001) {
                    continue;
                }
                $locKey = $lr->store_location_id ? (int) $lr->store_location_id : 0;
                if (!empty($lr->sku)) {
                    $liveBySkuLoc[$lr->sku][$locKey] = ($liveBySkuLoc[$lr->sku][$locKey] ?? 0.0) + $qty;
                } elseif (!empty($lr->barcode)) {
                    $liveBySkuLoc[$lr->barcode][$locKey] = ($liveBySkuLoc[$lr->barcode][$locKey] ?? 0.0) + $qty;
                }
            }

            $splitRows = [];
            $skusSplit = 0;

            foreach ($multiItems as $entry) {
                $item = $entry['item'];
                $itemLocs = $entry['locs'];

                $locMap = $liveBySkuLoc[$item->sku] ?? [];
                $positiveLive = [];
                $liveTotal = 0.0;
                foreach ($locMap as $locKey => $netQty) {
                    if ($netQty > 0.0001) {
                        $positiveLive[] = (object) [
                            'store_location_id' => $locKey > 0 ? $locKey : null,
                            'loc_net_qty' => $netQty,
                        ];
                        $liveTotal += $netQty;
                    }
                }
                $liveTotal = round($liveTotal, 2);

                if ($liveTotal <= 0.0001) {
                    continue;
                }

                $scanLocTotal = round($itemLocs->sum(fn ($r) => floatval($r->loc_qty)), 2);
                $remainingToAssign = $liveTotal;
                $inSplits = [];

                foreach ($itemLocs as $idx => $locRow) {
                    if ($remainingToAssign <= 0.0001) {
                        break;
                    }
                    if (abs($liveTotal - $scanLocTotal) <= 0.01) {
                        $assignQty = round(floatval($locRow->loc_qty), 2);
                    } elseif ($idx === $itemLocs->count() - 1) {
                        $assignQty = round($remainingToAssign, 2);
                    } else {
                        $assignQty = round(($liveTotal * floatval($locRow->loc_qty)) / max($scanLocTotal, 0.0001), 2);
                    }
                    $assignQty = min($assignQty, $remainingToAssign);
                    if ($assignQty > 0.0001) {
                        $inSplits[] = [
                            'store_location_id' => (int) $locRow->store_location_id,
                            'qty' => $assignQty,
                        ];
                        $remainingToAssign = round($remainingToAssign - $assignQty, 2);
                    }
                }

                if (!empty($inSplits)) {
                    $skusSplit++;
                    foreach ($positiveLive as $pl) {
                        $splitRows[] = [
                            'item' => $item,
                            'sku' => $item->sku,
                            'store_location_id' => $pl->store_location_id ? (int) $pl->store_location_id : null,
                            'qty_in' => 0.0,
                            'qty_out' => round(floatval($pl->loc_net_qty), 2),
                        ];
                    }
                    foreach ($inSplits as $ins) {
                        $splitRows[] = [
                            'item' => $item,
                            'sku' => $item->sku,
                            'store_location_id' => $ins['store_location_id'],
                            'qty_in' => $ins['qty'],
                            'qty_out' => 0.0,
                        ];
                    }
                }
            }

            if (empty($splitRows) || $dryRun) {
                return ['skus' => $skusSplit, 'rows' => count($splitRows), 'entry_no' => null];
            }

            $lastSplitEntry = StockEntry::where('stock_entry_no', 'REGEXP', '^SE[0-9]+$')
                ->orderByRaw('CAST(SUBSTRING(stock_entry_no, 3) AS UNSIGNED) DESC')
                ->first();
            $nextSplitNum = $lastSplitEntry ? (int) substr($lastSplitEntry->stock_entry_no, 2) + 1 : 1;
            $nextSplitNo = 'SE' . str_pad($nextSplitNum, 5, '0', STR_PAD_LEFT);

            $splitEntry = StockEntry::create([
                'stock_entry_no' => $nextSplitNo,
                'stock_date' => now()->toDateString(),
                'entry_type' => 'Finished Goods',
                'warehouse_id' => $targetWarehouseId,
                'store_type_id' => $targetStoreTypeId,
                'reference_document' => $session->session_no,
                'remarks' => "Stock Taking {$session->session_no} Store Location Split ({$session->brand?->brand_name})",
                'status' => 'Posted',
                'created_by' => 1,
            ]);

            $now = now();
            $insertData = [];
            foreach ($splitRows as $sr) {
                $it = $sr['item'];
                $insertData[] = [
                    'stock_entry_id' => $splitEntry->id,
                    'stock_type' => 'finished_goods',
                    'art_no' => $it->art_no,
                    'finished_item_code' => $it->finished_item_code,
                    'sku' => $sr['sku'],
                    'barcode' => $sr['sku'],
                    'style_id' => $it->style_id,
                    'brand_id' => $session->brand_id,
                    'size' => $it->size,
                    'sleeve_type' => $it->sleeve_type ? ucfirst(strtolower($it->sleeve_type)) : null,
                    'store_location_id' => $sr['store_location_id'],
                    'warehouse_id' => $targetWarehouseId,
                    'store_type_id' => $targetStoreTypeId,
                    'price' => floatval($it->rate),
                    'qty_in' => $sr['qty_in'],
                    'qty_out' => $sr['qty_out'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($insertData, 500) as $chunk) {
                DB::table('stock_entry_items')->insert($chunk);
            }

            return ['skus' => $skusSplit, 'rows' => count($splitRows), 'entry_no' => $nextSplitNo];
        };

        return $dryRun ? $run() : DB::transaction($run);
    }
}
