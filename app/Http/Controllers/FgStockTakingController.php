<?php

namespace App\Http\Controllers;

use App\Exports\FgStockTakingExport;
use App\Exports\OpenStockLogsExport;
use App\Models\Brand;
use App\Models\Color;
use App\Models\ItemPrice;
use App\Models\OpenStockEntryLog;
use App\Models\Setting;
use App\Models\StockEntry;
use App\Models\StockEntryItem;
use App\Models\StockTakingItem;
use App\Models\StockTakingScanLog;
use App\Models\StockTakingSession;
use App\Models\StoreLocation;
use App\Models\StoreType;
use App\Models\Style;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;

class FgStockTakingController extends Controller
{
    protected static array $masterBarcodeCache = [];
    protected static array $preloadedBrands = [];
    protected static array $syncedSessions = [];
    protected static array $syncedMovementSessions = [];

    protected function authorizeAccess(): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Unauthorized');
        }
        if (
            auth()->id() != 1
            && !$user->can('view stock-entry-finished-goods')
            && !$user->can('view stock-entry-raw-materials')
        ) {
            abort(403, 'Unauthorized action.');
        }
    }

    public static function effectiveSkuSql(): string
    {
        return "TRIM(COALESCE(NULLIF(TRIM(sei.sku), ''), CONCAT('NOSKU-', COALESCE(NULLIF(TRIM(sei.art_no), ''), 'UNKNOWN'), '-', COALESCE(TRIM(sei.size), ''), '-', COALESCE(TRIM(sei.sleeve_type), ''))))";
    }

    protected function parseCodePayload(string $rawCode): array
    {
        $raw = trim($rawCode);
        $code = $raw;
        $jsonArtNo = null;
        $jsonSize = null;

        if ($raw !== '' && str_starts_with($raw, '{')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                foreach (['sku', 'SKU', 'barcode', 'code', 'finished_item_code'] as $key) {
                    if (!empty($decoded[$key]) && is_string($decoded[$key])) {
                        $code = trim($decoded[$key]);
                        break;
                    }
                }
                if (!empty($decoded['art_no'])) {
                    $jsonArtNo = trim((string) $decoded['art_no']);
                }
                if (!empty($decoded['size'])) {
                    $jsonSize = trim((string) $decoded['size']);
                }
            }
        } elseif (str_contains($raw, '|')) {
            $code = trim(explode('|', $raw)[0]);
        }

        return [
            'raw' => $raw,
            'code' => $code,
            'art_no' => $jsonArtNo,
            'size' => $jsonSize,
        ];
    }

    public static function getBrandStoreCounts(int $brandId, ?int $warehouseId = null): array
    {
        $defaultFgStoreId = StoreType::whereNull('deleted_at')->where('store_type_name', 'like', '%FINISHED GOODS%')->value('id') ?? 3;

        $query = DB::table('stock_entry_items as sei')
            ->leftJoin('stock_entries as se', 'se.id', '=', 'sei.stock_entry_id')
            ->leftJoin('production_receipts as pr', 'pr.receipt_no', '=', 'se.reference_document')
            ->where('sei.stock_type', 'finished_goods')
            ->whereNull('sei.deleted_at')
            ->where(function ($q) {
                $q->whereNull('sei.stock_entry_id')
                  ->orWhereNull('se.deleted_at');
            })
            ->where('sei.brand_id', $brandId);

        $sub = $query->select(
            DB::raw("COALESCE(sei.store_type_id, se.store_type_id, pr.store_type_id, {$defaultFgStoreId}) as store_type_id"),
            DB::raw('SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) as sku_qty')
        )
            ->groupBy(
                DB::raw("COALESCE(sei.store_type_id, se.store_type_id, pr.store_type_id, {$defaultFgStoreId})"),
                'sei.art_no',
                'sei.size',
                'sei.sleeve_type'
            )
            ->havingRaw('SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) > 0.0001');

        $rows = DB::query()
            ->fromSub($sub, 's')
            ->select('s.store_type_id', DB::raw('SUM(s.sku_qty) as total_qty'))
            ->groupBy('s.store_type_id')
            ->get();

        $counts = [];
        foreach ($rows as $r) {
            $stId = (int) $r->store_type_id;
            if ($stId > 0) {
                $counts[$stId] = round(floatval($r->total_qty), 2);
            }
        }

        return $counts;
    }

    public static function baseFgQuery(?int $warehouseId = null, ?int $storeTypeId = null)
    {
        $query = DB::table('stock_entry_items as sei')
            ->leftJoin('stock_entries as se', 'se.id', '=', 'sei.stock_entry_id')
            ->where('sei.stock_type', 'finished_goods')
            ->whereNull('sei.deleted_at')
            ->where(function ($q) {
                $q->whereNull('sei.stock_entry_id')
                  ->orWhereNull('se.deleted_at');
            });

        if ($storeTypeId) {
            $query->leftJoin('production_receipts as pr', 'pr.receipt_no', '=', 'se.reference_document');

            $defaultFgStoreId = StoreType::whereNull('deleted_at')->where('store_type_name', 'like', '%FINISHED GOODS%')->value('id') ?? 3;

            if ((int) $storeTypeId === (int) $defaultFgStoreId) {
                $query->where(function ($q) use ($storeTypeId) {
                    $q->whereRaw('COALESCE(sei.store_type_id, se.store_type_id, pr.store_type_id) = ?', [$storeTypeId])
                      ->orWhereNull(DB::raw('COALESCE(sei.store_type_id, se.store_type_id, pr.store_type_id)'));
                });
            } else {
                $query->whereRaw('COALESCE(sei.store_type_id, se.store_type_id, pr.store_type_id) = ?', [$storeTypeId]);
            }
        }

        return $query;
    }

    protected function loadActivePriceMaps(?array $filterArtNos = null): array
    {
        $query = ItemPrice::whereNull('deleted_at')->where('status', 'Active');

        if (!empty($filterArtNos)) {
            $query->whereIn('art_no', $filterArtNos);
        }

        $prices = $query->orderByDesc('effective_from')->orderByDesc('id')->get(['art_no', 'size', 'selling_price', 'unit_price']);

        $byArtSize = [];
        $byArt = [];
        foreach ($prices as $p) {
            $val = floatval($p->selling_price ?: $p->unit_price ?: 0);
            if ($val <= 0 || !$p->art_no) {
                continue;
            }
            $artKey = strtoupper(trim((string) $p->art_no));
            $sizeKey = strtoupper(trim((string) $p->size));
            if ($sizeKey !== '' && !isset($byArtSize[$artKey . '|' . $sizeKey])) {
                $byArtSize[$artKey . '|' . $sizeKey] = $val;
            }
            if (!isset($byArt[$artKey])) {
                $byArt[$artKey] = $val;
            }
        }

        return [$byArtSize, $byArt];
    }

    protected function lookupRate(array $byArtSize, array $byArt, ?string $artNo, ?string $size, float $fallback = 0): float
    {
        $artKey = strtoupper(trim((string) $artNo));
        $sizeKey = strtoupper(trim((string) $size));
        if ($artKey !== '' && $sizeKey !== '' && isset($byArtSize[$artKey . '|' . $sizeKey])) {
            return $byArtSize[$artKey . '|' . $sizeKey];
        }
        if ($artKey !== '' && isset($byArt[$artKey])) {
            return $byArt[$artKey];
        }

        return $fallback > 0 ? $fallback : 0.0;
    }

    protected function resolveFgByCode(string $rawCode, ?int $warehouseId = null, ?int $brandFilterId = null, ?int $storeTypeId = null): array
    {
        $parsed = $this->parseCodePayload($rawCode);
        $code = $parsed['code'];
        if ($code === '') {
            return ['found' => false, 'parsed' => $parsed, 'matches' => []];
        }

        if (Schema::hasTable('barcode_aliases')) {
            $alias = DB::table('barcode_aliases')->where('old_barcode', $code)->first();
            if ($alias && !empty($alias->new_barcode)) {
                $code = $alias->new_barcode;
            }
        }

        if (preg_match('/^BC([0-9]{4,5})([0-9]{2})([0-9]{2})([0-9]{2})$/', $code, $m13)) {
            $artPrefix = $m13[1];
            $designIdx = (int)$m13[2];
            $legacyArt = 'CF' . $artPrefix . '-' . $designIdx;
            $legacySize = (string)(int)$m13[3];
            $legacySleeve = $m13[4] === '01' ? 'Full' : 'Half';

            if (empty($parsed['art_no'])) {
                $parsed['art_no'] = $legacyArt;
            }
            if (empty($parsed['size'])) {
                $parsed['size'] = $legacySize;
            }

            $matchedSei = StockEntryItem::where(function($q) use ($legacyArt, $artPrefix, $designIdx) {
                $q->where('art_no', $legacyArt)
                  ->orWhere('art_no', 'like', "%{$artPrefix}-{$designIdx}");
            })->where('size', $legacySize)->orderByDesc('id')->first();

            if ($matchedSei && !empty($matchedSei->sku)) {
                $code = $matchedSei->sku;
            }
        }

        $effectiveSku = $this->effectiveSkuSql();
        $runMatchQuery = function (callable $filter) use ($warehouseId, $brandFilterId, $storeTypeId, $effectiveSku) {
            $q = $this->baseFgQuery($warehouseId, $storeTypeId)
                ->leftJoin('brands as b', 'b.id', '=', 'sei.brand_id')
                ->leftJoin('styles as st', 'st.id', '=', 'sei.style_id')
                ->leftJoin('warehouses as w', 'w.id', '=', DB::raw('COALESCE(sei.warehouse_id, se.warehouse_id)'))
                ->leftJoin('store_locations as sl', 'sl.id', '=', 'sei.store_location_id');

            if ($brandFilterId) {
                $q->where('sei.brand_id', $brandFilterId);
            }

            $filter($q);

            return $q->select(
                DB::raw("{$effectiveSku} as sku"),
                'sei.brand_id',
                DB::raw("COALESCE(b.brand_name, 'Unassigned') as brand_name"),
                'sei.style_id',
                DB::raw("COALESCE(st.style_name, '-') as style_name"),
                DB::raw("COALESCE(sei.art_no, '') as art_no"),
                DB::raw("COALESCE(sei.finished_item_code, '') as finished_item_code"),
                DB::raw("COALESCE(sei.size, '') as size"),
                DB::raw("COALESCE(sei.sleeve_type, '') as sleeve_type"),
                DB::raw("COALESCE(w.warehouse_name, 'Main / Unassigned') as warehouse_name"),
                DB::raw("COALESCE(sl.store_location, '-') as location_name"),
                DB::raw('COALESCE(NULLIF(sei.price, 0), 0) as entry_price'),
                DB::raw('(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) as net_qty')
            )->get();
        };

        $rows = $runMatchQuery(fn($q) => $q->where('sei.sku', $code));

        if ($rows->isEmpty()) {
            $rows = $runMatchQuery(fn($q) => $q->where('sei.barcode', $code));
        }

        if ($rows->isEmpty()) {
            $escaped = addcslashes($code, '%_\\');
            $rawEscaped = addcslashes($parsed['raw'], '%_\\');
            $rows = $runMatchQuery(function ($q) use ($parsed, $escaped, $rawEscaped) {
                $q->where(function ($sub) use ($parsed, $escaped, $rawEscaped) {
                    $sub->where('sei.qrcode', 'like', '%"sku":"' . $escaped . '"%')
                        ->orWhere('sei.qrcode', $parsed['raw'])
                        ->orWhere('sei.sku', $parsed['raw']);
                    if ($parsed['raw'] !== $parsed['code']) {
                        $sub->orWhere('sei.qrcode', 'like', '%' . $rawEscaped . '%');
                    }
                });
            });
        }

        if ($rows->isEmpty() && $parsed['art_no']) {
            $rows = $runMatchQuery(function ($q) use ($parsed) {
                $q->where('sei.art_no', $parsed['art_no']);
                if ($parsed['size']) {
                    $q->where('sei.size', $parsed['size']);
                }
            });
        }

        if ($rows->isEmpty()) {
            $zeroSei = StockEntryItem::leftJoin('brands as b', 'b.id', '=', 'stock_entry_items.brand_id')
                ->leftJoin('styles as st', 'st.id', '=', 'stock_entry_items.style_id')
                ->where(function($q) use ($code, $parsed) {
                    $q->where('stock_entry_items.sku', $code)
                      ->orWhere('stock_entry_items.barcode', $code);
                    if (!empty($parsed['art_no']) && !empty($parsed['size'])) {
                        $q->orWhere(function($sub) use ($parsed) {
                            $sub->where('stock_entry_items.art_no', $parsed['art_no'])
                                ->where('stock_entry_items.size', $parsed['size']);
                        });
                    }
                });
            if ($brandFilterId) {
                $zeroSei->where('stock_entry_items.brand_id', $brandFilterId);
            }
            $zeroItem = $zeroSei->select(
                'stock_entry_items.sku',
                'stock_entry_items.brand_id',
                DB::raw("COALESCE(b.brand_name, 'Unassigned') as brand_name"),
                'stock_entry_items.style_id',
                DB::raw("COALESCE(st.style_name, '-') as style_name"),
                'stock_entry_items.art_no',
                'stock_entry_items.finished_item_code',
                'stock_entry_items.size',
                'stock_entry_items.sleeve_type'
            )->orderByDesc('stock_entry_items.id')->first();

            if ($zeroItem) {
                return [
                    'found' => true,
                    'parsed' => $parsed,
                    'matches' => [[
                        'sku' => $zeroItem->sku,
                        'brand_id' => $zeroItem->brand_id ? (int) $zeroItem->brand_id : null,
                        'brand_name' => $zeroItem->brand_name,
                        'style_id' => $zeroItem->style_id,
                        'style_name' => $zeroItem->style_name,
                        'art_no' => $zeroItem->art_no,
                        'finished_item_code' => $zeroItem->finished_item_code,
                        'size' => $zeroItem->size,
                        'sleeve_type' => $zeroItem->sleeve_type,
                        'rate' => 0.0,
                        'total_qty' => 0.0,
                        'locations' => [],
                    ]],
                ];
            }

            return ['found' => false, 'parsed' => $parsed, 'matches' => []];
        }

        [$byArtSize, $byArt] = $this->loadActivePriceMaps();

        $grouped = [];
        foreach ($rows as $row) {
            $key = ($row->brand_id ?? 0) . '||' . $row->sku;
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'sku' => $row->sku,
                    'brand_id' => $row->brand_id ? (int) $row->brand_id : null,
                    'brand_name' => $row->brand_name,
                    'style_id' => $row->style_id,
                    'style_name' => $row->style_name,
                    'art_no' => $row->art_no,
                    'finished_item_code' => $row->finished_item_code,
                    'size' => $row->size,
                    'sleeve_type' => $row->sleeve_type,
                    'rate' => $this->lookupRate($byArtSize, $byArt, $row->art_no, $row->size, floatval($row->entry_price)),
                    'total_qty' => 0.0,
                    'locations' => [],
                ];
            }
            $qty = floatval($row->net_qty);
            $grouped[$key]['total_qty'] += $qty;
            $locKey = $row->warehouse_name . '||' . $row->location_name;
            if (!isset($grouped[$key]['locations'][$locKey])) {
                $grouped[$key]['locations'][$locKey] = [
                    'warehouse' => $row->warehouse_name,
                    'location' => $row->location_name,
                    'qty' => 0.0,
                ];
            }
            $grouped[$key]['locations'][$locKey]['qty'] += $qty;
        }

        foreach ($grouped as &$g) {
            $g['total_qty'] = round($g['total_qty'], 2);
            $g['locations'] = array_values(array_filter(
                array_map(function ($loc) {
                    $loc['qty'] = round($loc['qty'], 2);
                    return $loc;
                }, $g['locations']),
                fn($loc) => abs($loc['qty']) > 0.0001
            ));
        }
        unset($g);

        $matches = array_values($grouped);
        usort($matches, fn($a, $b) => $b['total_qty'] <=> $a['total_qty']);

        return [
            'found' => true,
            'parsed' => $parsed,
            'matches' => $matches,
        ];
    }

    protected function createBrandSessionSnapshot(int $brandId, ?int $warehouseId, ?int $storeTypeId = null): ?StockTakingSession
    {
        $effectiveSku = $this->effectiveSkuSql();
        $subQuery = $this->baseFgQuery($warehouseId, $storeTypeId)
            ->leftJoin('styles as st', 'st.id', '=', 'sei.style_id')
            ->where('sei.brand_id', $brandId)
            ->select(
                DB::raw("{$effectiveSku} as effective_sku"),
                'sei.style_id',
                DB::raw("COALESCE(st.style_name, '') as style_name"),
                DB::raw("COALESCE(sei.art_no, '') as art_no"),
                DB::raw("COALESCE(sei.finished_item_code, '') as finished_item_code"),
                DB::raw("COALESCE(sei.size, '') as size"),
                DB::raw("COALESCE(sei.sleeve_type, '') as sleeve_type"),
                'sei.store_location_id',
                DB::raw('NULLIF(sei.price, 0) as entry_price'),
                DB::raw('(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) as net_delta')
            );

        $rows = DB::query()
            ->fromSub($subQuery, 'fg')
            ->select(
                'fg.effective_sku',
                'fg.art_no',
                'fg.size',
                'fg.sleeve_type',
                DB::raw('MAX(fg.style_id) as style_id'),
                DB::raw("COALESCE(MAX(fg.style_name), '') as style_name"),
                DB::raw("COALESCE(MAX(fg.finished_item_code), '') as finished_item_code"),
                DB::raw('MAX(CASE WHEN fg.net_delta > 0 THEN fg.store_location_id END) as system_store_location_id'),
                DB::raw('MAX(fg.entry_price) as entry_price'),
                DB::raw('SUM(fg.net_delta) as net_qty')
            )
            ->groupBy('fg.effective_sku', 'fg.art_no', 'fg.size', 'fg.sleeve_type')
            ->havingRaw('ABS(SUM(fg.net_delta)) > 0.0001')
            ->orderBy('style_name')
            ->orderBy('art_no')
            ->orderBy('size')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $artNos = $rows->pluck('art_no')->filter()->unique()->values()->all();
        [$byArtSize, $byArt] = $this->loadActivePriceMaps($artNos);

        return DB::transaction(function () use ($brandId, $warehouseId, $storeTypeId, $rows, $byArtSize, $byArt) {
            $now = now();
            $consolidated = [];
            foreach ($rows as $r) {
                if ((int) $brandId === 7) {
                    if (!empty($r->finished_item_code) && str_contains($r->finished_item_code, 'CW-PLN')) {
                        $r->finished_item_code = str_replace('CW-PLN', 'CW-WHT', $r->finished_item_code);
                    }
                    if ((int) $r->style_id === 1 || strtoupper(trim((string)$r->style_name)) === 'PLAIN') {
                        $r->style_id = 7;
                        $r->style_name = 'WHITE';
                    }
                }

                $rawSleeve = strtoupper(trim((string) ($r->sleeve_type ?? '')));
                $normSleeve = $r->sleeve_type ?: null;
                if ($rawSleeve === 'F/S' || $rawSleeve === 'FULL' || $rawSleeve === 'FULL SLEEVE') {
                    $normSleeve = 'Full';
                } elseif ($rawSleeve === 'H/S' || $rawSleeve === 'HALF' || $rawSleeve === 'HALF SLEEVE') {
                    $normSleeve = 'Half';
                }

                $rate = $this->lookupRate($byArtSize, $byArt, $r->art_no, $r->size, floatval($r->entry_price));
                $standardBarcode = self::resolveMasterBarcode($r->art_no, $r->size, $normSleeve, (int) $brandId) ?: $r->effective_sku;

                if (!isset($consolidated[$standardBarcode])) {
                    $consolidated[$standardBarcode] = [
                        'sku' => $standardBarcode,
                        'style_id' => $r->style_id ? (int) $r->style_id : null,
                        'style_name' => $r->style_name ?: null,
                        'art_no' => $r->art_no ?: null,
                        'finished_item_code' => $r->finished_item_code ?: null,
                        'size' => $r->size ?: null,
                        'sleeve_type' => $normSleeve,
                        'system_store_location_id' => $r->system_store_location_id ? (int) $r->system_store_location_id : null,
                        'store_location_id' => null,
                        'system_qty' => round(floatval($r->net_qty), 2),
                        'scanned_qty' => 0,
                        'rate' => round($rate, 2),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                } else {
                    $consolidated[$standardBarcode]['system_qty'] = round($consolidated[$standardBarcode]['system_qty'] + floatval($r->net_qty), 2);
                    if (empty($consolidated[$standardBarcode]['finished_item_code']) && !empty($r->finished_item_code)) {
                        $consolidated[$standardBarcode]['finished_item_code'] = $r->finished_item_code;
                    }
                    if (empty($consolidated[$standardBarcode]['system_store_location_id']) && !empty($r->system_store_location_id)) {
                        $consolidated[$standardBarcode]['system_store_location_id'] = (int) $r->system_store_location_id;
                    }
                }
            }

            $insertBatch = [];
            $totalQty = 0.0;
            foreach ($consolidated as $itemRow) {
                if (floatval($itemRow['system_qty']) > 0.0001) {
                    $totalQty += floatval($itemRow['system_qty']);
                    $insertBatch[] = $itemRow;
                }
            }

            if (empty($insertBatch)) {
                return null;
            }

            $todayPrefix = 'ST-' . date('Ymd') . '-';
            $maxSeq = (int) StockTakingSession::withTrashed()
                ->where('session_no', 'like', $todayPrefix . '%')
                ->lockForUpdate()
                ->pluck('session_no')
                ->map(function ($no) {
                    $parts = explode('-', (string) $no);
                    return (int) end($parts);
                })
                ->max();

            $nextSeq = $maxSeq + 1;
            $sessionNo = $todayPrefix . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);

            $session = StockTakingSession::create([
                'session_no' => $sessionNo,
                'brand_id' => $brandId,
                'warehouse_id' => $warehouseId,
                'store_type_id' => $storeTypeId,
                'is_blind' => false,
                'status' => 'In Progress',
                'total_system_skus' => count($insertBatch),
                'total_system_qty' => round($totalQty, 2),
                'total_scanned_qty' => 0,
                'started_by' => auth()->id(),
                'started_at' => now(),
            ]);

            foreach ($insertBatch as &$row) {
                $row['session_id'] = $session->id;
            }
            unset($row);

            foreach (array_chunk($insertBatch, 1000) as $chunk) {
                StockTakingItem::insert($chunk);
            }

            return $session;
        });
    }

    public static function getSessionMovementMap(StockTakingSession $session): array
    {
        if (!$session->started_at || !$session->brand_id) {
            return [];
        }

        $isLiveSession = ($session->status === 'In Progress');
        $cacheKey = "st_mv_map_{$session->id}";
        $ttl = $isLiveSession ? 10 : 60;

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, $ttl, function () use ($session, $isLiveSession) {
            $endAt = $session->completed_at ?? now();
            $effectiveSku = self::effectiveSkuSql();

            $subQuery = self::baseFgQuery(
                $session->warehouse_id ? (int) $session->warehouse_id : null,
                $session->store_type_id ? (int) $session->store_type_id : null
            )
                ->where('sei.brand_id', (int) $session->brand_id)
                ->where(function ($q) use ($session) {
                    $q->whereNull('se.reference_document')
                      ->orWhere('se.reference_document', '!=', $session->session_no);
                });

            if (!$isLiveSession) {
                $subQuery->where('sei.created_at', '>', $session->started_at)
                         ->where('sei.created_at', '<=', $endAt);
            }

            $subQuery->select(
                DB::raw("{$effectiveSku} as effective_sku"),
                DB::raw("COALESCE(sei.art_no, '') as art_no"),
                DB::raw("COALESCE(sei.size, '') as size"),
                DB::raw("COALESCE(sei.sleeve_type, '') as sleeve_type"),
                DB::raw('(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) as net_delta')
            );

            $rows = DB::query()
                ->fromSub($subQuery, 'mv')
                ->select('mv.effective_sku', 'mv.art_no', 'mv.size', 'mv.sleeve_type', DB::raw('SUM(mv.net_delta) as net_move'))
                ->groupBy('mv.effective_sku', 'mv.art_no', 'mv.size', 'mv.sleeve_type')
                ->get();

            $liveMap = [];
            foreach ($rows as $row) {
                $rawSleeve = strtoupper(trim((string) ($row->sleeve_type ?? '')));
                $normSleeve = $row->sleeve_type ?: null;
                if ($rawSleeve === 'F/S' || $rawSleeve === 'FULL' || $rawSleeve === 'FULL SLEEVE') {
                    $normSleeve = 'Full';
                } elseif ($rawSleeve === 'H/S' || $rawSleeve === 'HALF' || $rawSleeve === 'HALF SLEEVE') {
                    $normSleeve = 'Half';
                }
                $masterSku = self::resolveMasterBarcode($row->art_no, $row->size, $normSleeve, (int) $session->brand_id) ?: (string) $row->effective_sku;
                $liveMap[$masterSku] = round(($liveMap[$masterSku] ?? 0.0) + floatval($row->net_move), 2);
            }

            if (!$isLiveSession) {
                $map = [];
                foreach ($liveMap as $sku => $delta) {
                    if (abs($delta) > 0.0001) {
                        $map[$sku] = $delta;
                    }
                }
                return $map;
            }

            $snapMap = [];
            $snapRows = StockTakingItem::where('session_id', $session->id)->get(['sku', 'system_qty']);
            foreach ($snapRows as $sr) {
                $sku = (string) $sr->sku;
                $snapMap[$sku] = ($snapMap[$sku] ?? 0.0) + floatval($sr->system_qty);
            }

            $allSkus = array_unique(array_merge(array_keys($liveMap), array_keys($snapMap)));
            $map = [];
            foreach ($allSkus as $sku) {
                $liveQty = max(0.0, floatval($liveMap[$sku] ?? 0.0));
                $snapQty = floatval($snapMap[$sku] ?? 0.0);
                $delta = round($liveQty - $snapQty, 2);
                if (abs($delta) > 0.0001) {
                    $map[$sku] = $delta;
                }
            }

            return $map;
        });
    }

    public static function getItemScannedLocationsMap($sessionId, array $itemIds, ?array $openStockMap = null): array
    {
        if (empty($itemIds)) {
            return [];
        }

        // 1. Physical scan logs
        $logs = DB::table('stock_taking_scan_logs as l')
            ->leftJoin('store_locations as sl', 'sl.id', '=', 'l.store_location_id')
            ->where('l.session_id', $sessionId)
            ->whereIn('l.stock_taking_item_id', $itemIds)
            ->whereIn('l.scan_status', ['matched', 'excess'])
            ->select(
                'l.stock_taking_item_id',
                'l.store_location_id',
                DB::raw("COALESCE(NULLIF(TRIM(sl.store_location), ''), 'Unassigned') as loc_name"),
                DB::raw('SUM(l.qty) as total_qty'),
                DB::raw('MIN(l.id) as first_scan_id')
            )
            ->groupBy('l.stock_taking_item_id', 'l.store_location_id', 'loc_name')
            ->orderBy('first_scan_id', 'ASC')
            ->get();

        $itemLocQtyMap = [];
        foreach ($logs as $row) {
            $qty = (float)$row->total_qty;
            if ($qty > 0 && $row->loc_name !== 'Unassigned') {
                $itemLocQtyMap[$row->stock_taking_item_id][$row->loc_name] = ($itemLocQtyMap[$row->stock_taking_item_id][$row->loc_name] ?? 0) + $qty;
            }
        }

        // 2. Open Stock Entry logs
        if (Schema::hasTable('open_stock_entry_logs')) {
            $session = StockTakingSession::find($sessionId);
            if ($session && $session->brand_id) {
                if ($openStockMap === null) {
                    $openStockMap = self::getSessionOpenStockMap($session);
                }

                $items = DB::table('stock_taking_items')
                    ->whereIn('id', $itemIds)
                    ->select('id', 'art_no', 'sku', 'size', 'sleeve_type')
                    ->get();

                foreach ($items as $it) {
                    $openLocs = self::lookupOpenStockLocations($openStockMap, $it->art_no, $it->sku, $it->size, $it->sleeve_type, (int)$session->brand_id);
                    foreach ($openLocs as $locName => $oQty) {
                        $locName = trim((string)$locName);
                        if ($locName !== '' && $locName !== 'Unassigned' && (float)$oQty > 0) {
                            $itemLocQtyMap[$it->id][$locName] = ($itemLocQtyMap[$it->id][$locName] ?? 0) + (float)$oQty;
                        }
                    }
                }
            }
        }

        $result = [];
        foreach ($itemLocQtyMap as $itemId => $locs) {
            $parts = [];
            foreach ($locs as $locName => $qty) {
                $qtyFormatted = ((float)$qty == (int)$qty) ? (int)$qty : (float)$qty;
                $parts[] = $locName . ' (' . $qtyFormatted . ' pcs)';
            }
            if (!empty($parts)) {
                $result[$itemId] = implode(', ', $parts);
            }
        }

        return $result;
    }

    public static function getSessionOpenStockMap(StockTakingSession $session): array
    {
        if (!Schema::hasTable('open_stock_entry_logs')) {
            return [
                'by_art_sku' => [],
                'by_sku' => [],
                'by_art_size_sleeve' => [],
                'locs_by_art_sku' => [],
                'locs_by_sku' => [],
                'locs_by_art_size_sleeve' => [],
            ];
        }

        $cacheKey = "st_open_map_{$session->id}";
        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 300, function () use ($session) {
            $query = OpenStockEntryLog::where('open_stock_entry_logs.brand_id', (int) $session->brand_id);
            if (!empty($session->warehouse_id)) {
                $query->where('open_stock_entry_logs.warehouse_id', (int) $session->warehouse_id);
            }
            if (!empty($session->store_type_id)) {
                $query->where('open_stock_entry_logs.store_type_id', (int) $session->store_type_id);
            }

            $rows = $query->leftJoin('store_locations as sl', 'sl.id', '=', 'open_stock_entry_logs.store_location_id')
                ->select(
                    'open_stock_entry_logs.art_no',
                    'open_stock_entry_logs.sku',
                    'open_stock_entry_logs.size',
                    'open_stock_entry_logs.sleeve_type',
                    DB::raw("COALESCE(NULLIF(TRIM(sl.store_location), ''), 'Unassigned') as loc_name"),
                    DB::raw('SUM(open_stock_entry_logs.qty) as total_open_qty')
                )
                ->groupBy('open_stock_entry_logs.art_no', 'open_stock_entry_logs.sku', 'open_stock_entry_logs.size', 'open_stock_entry_logs.sleeve_type', 'loc_name')
                ->get();

            $map = [
                'by_art_sku' => [],
                'by_sku' => [],
                'by_art_size_sleeve' => [],
                'locs_by_art_sku' => [],
                'locs_by_sku' => [],
                'locs_by_art_size_sleeve' => [],
            ];

            foreach ($rows as $row) {
                $qty = round(floatval($row->total_open_qty), 2);
                if ($qty > 0) {
                    $cleanSku = preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', (string) $row->sku);
                    $skuKey = strtoupper($cleanSku);
                    $artKey = strtoupper(trim((string) $row->art_no));
                    $szKey = strtoupper(trim((string) $row->size));
                    $slKey = strtoupper(trim((string) $row->sleeve_type));
                    $normSl = (str_starts_with($slKey, 'H') || $slKey === 'HALF' || $slKey === 'H/S') ? 'HALF' : 'FULL';

                    $compositeKey = $artKey . '|' . $skuKey;
                    $artSizeSleeveKey = $artKey . '|' . $szKey . '|' . $normSl;
                    $locName = $row->loc_name;

                    if ($compositeKey !== '|') {
                        $map['by_art_sku'][$compositeKey] = ($map['by_art_sku'][$compositeKey] ?? 0.0) + $qty;
                        if ($locName && $locName !== 'Unassigned') {
                            $map['locs_by_art_sku'][$compositeKey][$locName] = ($map['locs_by_art_sku'][$compositeKey][$locName] ?? 0.0) + $qty;
                        }
                    }

                    if ($skuKey !== '') {
                        $map['by_sku'][$skuKey] = ($map['by_sku'][$skuKey] ?? 0.0) + $qty;
                        if ($locName && $locName !== 'Unassigned') {
                            $map['locs_by_sku'][$skuKey][$locName] = ($map['locs_by_sku'][$skuKey][$locName] ?? 0.0) + $qty;
                        }
                    }

                    if ($artKey !== '' && $szKey !== '') {
                        $map['by_art_size_sleeve'][$artSizeSleeveKey] = ($map['by_art_size_sleeve'][$artSizeSleeveKey] ?? 0.0) + $qty;
                        if ($locName && $locName !== 'Unassigned') {
                            $map['locs_by_art_size_sleeve'][$artSizeSleeveKey][$locName] = ($map['locs_by_art_size_sleeve'][$artSizeSleeveKey][$locName] ?? 0.0) + $qty;
                        }
                    }
                }
            }

            return $map;
        });
    }

    public static function lookupOpenStockQty(array $openStockMap, ?string $artNo, ?string $sku, ?string $size = null, ?string $sleeve = null, ?int $brandId = null): float
    {
        $cleanSku = preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', (string) $sku);
        $skuKey = strtoupper($cleanSku);
        $artKey = strtoupper(trim((string) $artNo));
        $compositeKey = $artKey . '|' . $skuKey;

        if ($skuKey !== '' && isset($openStockMap['by_sku'][$skuKey])) {
            return (float) $openStockMap['by_sku'][$skuKey];
        }

        if ($compositeKey !== '|' && isset($openStockMap['by_art_sku'][$compositeKey])) {
            return (float) $openStockMap['by_art_sku'][$compositeKey];
        }

        if ($artKey !== '' && $size) {
            $szKey = strtoupper(trim((string) $size));
            $slKey = strtoupper(trim((string) $sleeve));
            $normSl = (str_starts_with($slKey, 'H') || $slKey === 'HALF' || $slKey === 'H/S') ? 'HALF' : 'FULL';
            $assKey = $artKey . '|' . $szKey . '|' . $normSl;
            if (isset($openStockMap['by_art_size_sleeve'][$assKey])) {
                return (float) $openStockMap['by_art_size_sleeve'][$assKey];
            }
        }

        if (!empty($openStockMap['by_sku']) && $artNo && $size) {
            $master = self::resolveMasterBarcode($artNo, $size, $sleeve, $brandId);
            if ($master) {
                $mKey = strtoupper($master);
                if (isset($openStockMap['by_sku'][$mKey])) {
                    return (float) $openStockMap['by_sku'][$mKey];
                }
            }
        }

        return 0.0;
    }

    public static function lookupOpenStockLocations(array $openStockMap, ?string $artNo, ?string $sku, ?string $size = null, ?string $sleeve = null, ?int $brandId = null): array
    {
        $cleanSku = preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', (string) $sku);
        $skuKey = strtoupper($cleanSku);
        $artKey = strtoupper(trim((string) $artNo));
        $compositeKey = $artKey . '|' . $skuKey;

        if ($skuKey !== '' && !empty($openStockMap['locs_by_sku'][$skuKey])) {
            return $openStockMap['locs_by_sku'][$skuKey];
        }

        if ($compositeKey !== '|' && !empty($openStockMap['locs_by_art_sku'][$compositeKey])) {
            return $openStockMap['locs_by_art_sku'][$compositeKey];
        }

        if ($artKey !== '' && $size) {
            $szKey = strtoupper(trim((string) $size));
            $slKey = strtoupper(trim((string) $sleeve));
            $normSl = (str_starts_with($slKey, 'H') || $slKey === 'HALF' || $slKey === 'H/S') ? 'HALF' : 'FULL';
            $assKey = $artKey . '|' . $szKey . '|' . $normSl;
            if (!empty($openStockMap['locs_by_art_size_sleeve'][$assKey])) {
                return $openStockMap['locs_by_art_size_sleeve'][$assKey];
            }
        }

        if (!empty($openStockMap['locs_by_sku']) && $artNo && $size) {
            $master = self::resolveMasterBarcode($artNo, $size, $sleeve, $brandId);
            if ($master) {
                $mKey = strtoupper($master);
                if (!empty($openStockMap['locs_by_sku'][$mKey])) {
                    return $openStockMap['locs_by_sku'][$mKey];
                }
            }
        }

        return [];
    }

    public static function resolveItemLocationDisplay($it, array $scannedLocMap, array $calc): string
    {
        $id = is_object($it) ? ($it->id ?? null) : ($it['id'] ?? null);
        if ($id && !empty($scannedLocMap[$id])) {
            return $scannedLocMap[$id];
        }

        $storeLoc = is_object($it)
            ? ($it->storeLocation?->store_location ?? $it->systemStoreLocation?->store_location)
            : ($it['store_location'] ?? ($it['system_store_location'] ?? null));

        if ($storeLoc && $storeLoc !== '-') {
            $totScanned = floatval($calc['scanned_qty'] ?? 0);
            if ($totScanned > 0.0001) {
                $qtyFormatted = ((float)$totScanned == (int)$totScanned) ? (int)$totScanned : (float)$totScanned;
                return "{$storeLoc} ({$qtyFormatted} pcs)";
            }
            return $storeLoc;
        }

        return '-';
    }

    public static function preloadBrandMasterBarcodes(?int $brandId): void
    {
        if (!$brandId || isset(self::$preloadedBrands[$brandId])) {
            return;
        }
        self::$preloadedBrands[$brandId] = true;

        if (!Schema::hasTable('barcode_masters')) {
            return;
        }

        $rows = DB::table('barcode_masters')->where('brand_id', $brandId)->select('brand_id', 'art_no', 'size', 'sleeve_type', 'barcode_no')->get();

        foreach ($rows as $bm) {
            $cleanArt = strtoupper(trim((string) $bm->art_no));
            $cleanSize = strtoupper(trim((string) $bm->size));
            $normSleeve = null;
            if (!empty($bm->sleeve_type)) {
                $s = strtoupper(trim((string) $bm->sleeve_type));
                if ($s === 'FULL' || $s === 'F/S' || $s === 'FS' || str_contains($s, 'FULL') || str_contains($s, 'F/S')) {
                    $normSleeve = 'F/S';
                } elseif ($s === 'HALF' || $s === 'H/S' || $s === 'HS' || str_contains($s, 'HALF') || str_contains($s, 'H/S')) {
                    $normSleeve = 'H/S';
                }
            }

            $cleanArtNorm = preg_replace('/^([A-Za-z]+)-(\d)/', '$1$2', $cleanArt);
            $cleanArtNorm = trim(preg_replace('/\s*-\s*/', '-', $cleanArtNorm));
            $cleanArtAlpha = strtoupper(preg_replace('/[^A-Z0-9]/', '', $cleanArtNorm));
            $szD = str_pad(preg_replace('/[^0-9]/', '', $cleanSize), 2, '0', STR_PAD_LEFT);
            $slvD = ($normSleeve === 'H/S') ? '02' : '01';

            $hasNumericStyle = preg_match('/^(?:[A-Za-z]+[-_]?)?(\d{3,})(?:[-_](\d+))?$/', $cleanArtNorm, $artMatches);
            $resolvedBarcode = $bm->barcode_no;
            $hasInvalidBarcode = empty($resolvedBarcode)
                || str_contains($resolvedBarcode, 'G')
                || preg_match('/^BC(1089|1091|1159|1161|1162|1163|1165)/', $resolvedBarcode)
                || preg_match('/^BC[0-9]{4}0[1-9][0-9][0-9]{4}$/', $resolvedBarcode)
                || ($hasNumericStyle && preg_match('/^BC[A-Za-z]/', $resolvedBarcode));

            if ($hasInvalidBarcode) {
                if ($hasNumericStyle) {
                    $mainD = $artMatches[1];
                    $rawDesign = isset($artMatches[2]) ? (int)$artMatches[2] : 0;
                    $designD = str_pad((string)$rawDesign, 2, '0', STR_PAD_LEFT);
                    $resolvedBarcode = 'BC' . $mainD . $designD . $szD . $slvD;
                } else {
                    $resolvedBarcode = 'BC' . substr($cleanArtAlpha, 0, 8) . $szD . $slvD;
                }
            }

            $k1 = $brandId . '|' . $cleanArt . '|' . $cleanSize . '|' . ($normSleeve ?? '');
            self::$masterBarcodeCache[$k1] = $resolvedBarcode;
            $k2 = $brandId . '|' . $cleanArt . '|' . $cleanSize . '|';
            if (!isset(self::$masterBarcodeCache[$k2])) {
                self::$masterBarcodeCache[$k2] = $resolvedBarcode;
            }

            $alphaArt = preg_replace('/[^A-Z0-9]/', '', $cleanArt);
            if ($alphaArt !== $cleanArt) {
                $kAlpha1 = $brandId . '|' . $alphaArt . '|' . $cleanSize . '|' . ($normSleeve ?? '');
                if (!isset(self::$masterBarcodeCache[$kAlpha1])) {
                    self::$masterBarcodeCache[$kAlpha1] = $resolvedBarcode;
                }
                $kAlpha2 = $brandId . '|' . $alphaArt . '|' . $cleanSize . '|';
                if (!isset(self::$masterBarcodeCache[$kAlpha2])) {
                    self::$masterBarcodeCache[$kAlpha2] = $resolvedBarcode;
                }
            }
        }
    }

    public static function resolveMasterBarcode(?string $artNo, ?string $size, ?string $sleeve, $brandId = null): ?string
    {
        $brandId = is_numeric($brandId) ? (int)$brandId : null;
        if (empty($artNo) || empty($size)) {
            return null;
        }

        $cleanArt = preg_replace('/^([A-Za-z]+)-(\d)/', '$1$2', trim(preg_replace('/\s*-\s*/', '-', (string) $artNo)));
        $cleanSize = trim((string) $size);
        $normalizedSleeve = null;
        if (!empty($sleeve)) {
            $s = strtoupper(trim((string) $sleeve));
            if ($s === 'FULL' || $s === 'F/S' || $s === 'FS' || str_contains($s, 'FULL') || str_contains($s, 'F/S')) {
                $normalizedSleeve = 'F/S';
            } elseif ($s === 'HALF' || $s === 'H/S' || $s === 'HS' || str_contains($s, 'HALF') || str_contains($s, 'H/S')) {
                $normalizedSleeve = 'H/S';
            }
        }

        $cacheKey = ($brandId ?? 0) . '|' . strtoupper($cleanArt) . '|' . strtoupper($cleanSize) . '|' . ($normalizedSleeve ?? '');
        if (array_key_exists($cacheKey, self::$masterBarcodeCache)) {
            return self::$masterBarcodeCache[$cacheKey];
        }

        $alphaArtKey = ($brandId ?? 0) . '|' . preg_replace('/[^A-Z0-9]/', '', strtoupper($cleanArt)) . '|' . strtoupper($cleanSize) . '|' . ($normalizedSleeve ?? '');
        if (array_key_exists($alphaArtKey, self::$masterBarcodeCache)) {
            return self::$masterBarcodeCache[$alphaArtKey];
        }

        if ($brandId && !isset(self::$preloadedBrands[$brandId])) {
            self::preloadBrandMasterBarcodes($brandId);
            if (array_key_exists($cacheKey, self::$masterBarcodeCache)) {
                return self::$masterBarcodeCache[$cacheKey];
            }
            if (array_key_exists($alphaArtKey, self::$masterBarcodeCache)) {
                return self::$masterBarcodeCache[$alphaArtKey];
            }
        }

        $bm = null;
        $isBrandPreloaded = $brandId && isset(self::$preloadedBrands[$brandId]);

        // Only query DB if brand wasn't preloaded and table exists
        if (!$isBrandPreloaded && Schema::hasTable('barcode_masters')) {
            $q = DB::table('barcode_masters')->where('art_no', $cleanArt)->where('size', $cleanSize);

            if ($brandId) {
                $q->where('brand_id', $brandId);
            }

            if ($normalizedSleeve) {
                $q->where('sleeve_type', $normalizedSleeve);
            }

            $bm = $q->first();
            if (!$bm && $normalizedSleeve) {
                $bmQuery = DB::table('barcode_masters')
                    ->where('art_no', $cleanArt)
                    ->where('size', $cleanSize)
                    ->where(function($sq) use ($normalizedSleeve) {
                        $sq->whereNull('sleeve_type')
                           ->orWhere('sleeve_type', '')
                           ->orWhere('sleeve_type', $normalizedSleeve);
                    });
                if ($brandId) {
                    $bmQuery->where('brand_id', $brandId);
                }
                $bm = $bmQuery->first();
            }
        }

        $cleanArtNorm = preg_replace('/^([A-Za-z]+)-(\d)/', '$1$2', $cleanArt);
        $cleanArtNorm = trim(preg_replace('/\s*-\s*/', '-', $cleanArtNorm));
        $cleanArtAlpha = strtoupper(preg_replace('/[^A-Z0-9]/', '', $cleanArtNorm));
        $sizeCode = str_pad(preg_replace('/[^0-9]/', '', $cleanSize), 2, '0', STR_PAD_LEFT);
        $slvCode = ($normalizedSleeve === 'H/S') ? '02' : '01';

        $hasNumericStyle = preg_match('/^(?:[A-Za-z]+[-_]?)?(\d{3,})(?:[-_](\d+))?$/', $cleanArtNorm, $artMatches);

        $res = null;
        if ($bm && !empty($bm->barcode_no)
            && !str_contains($bm->barcode_no, 'G')
            && !preg_match('/^BC(1089|1091|1159|1161|1162|1163|1165)/', $bm->barcode_no)
            && !preg_match('/^BC[0-9]{4}0[1-9][0-9][0-9]{4}$/', $bm->barcode_no)
            && (!$hasNumericStyle || !preg_match('/^BC[A-Za-z]/', $bm->barcode_no))) {
            $res = $bm->barcode_no;
        } else {
            if ($hasNumericStyle) {
                $mainD = $artMatches[1];
                $rawDesign = isset($artMatches[2]) ? (int)$artMatches[2] : 0;
                $designD = str_pad((string)$rawDesign, 2, '0', STR_PAD_LEFT);
                $res = 'BC' . $mainD . $designD . $sizeCode . $slvCode;
            } else {
                $res = 'BC' . substr($cleanArtAlpha, 0, 8) . $sizeCode . $slvCode;
            }
        }

        self::$masterBarcodeCache[$cacheKey] = $res;
        self::$masterBarcodeCache[$alphaArtKey] = $res;
        return $res;
    }

    public static function syncSessionNewMovementItems(StockTakingSession $session): void
    {
        if ($session->status !== 'In Progress' || !$session->started_at || !$session->brand_id) {
            return;
        }
        if (isset(self::$syncedMovementSessions[$session->id])) {
            return;
        }
        self::$syncedMovementSessions[$session->id] = true;

        $effectiveSku = self::effectiveSkuSql();
        $subQuery = self::baseFgQuery(
            $session->warehouse_id ? (int) $session->warehouse_id : null,
            $session->store_type_id ? (int) $session->store_type_id : null
        )
            ->leftJoin('styles as st', 'st.id', '=', 'sei.style_id')
            ->where('sei.brand_id', (int) $session->brand_id)
            ->where(function ($q) use ($session) {
                $q->whereNull('se.reference_document')
                  ->orWhere('se.reference_document', '!=', $session->session_no);
            })
            ->select(
                DB::raw("{$effectiveSku} as effective_sku"),
                'sei.style_id',
                DB::raw("COALESCE(st.style_name, '') as style_name"),
                DB::raw("COALESCE(sei.art_no, '') as art_no"),
                DB::raw("COALESCE(sei.finished_item_code, '') as finished_item_code"),
                DB::raw("COALESCE(sei.size, '') as size"),
                DB::raw("COALESCE(sei.sleeve_type, '') as sleeve_type"),
                'sei.store_location_id',
                DB::raw('NULLIF(sei.price, 0) as entry_price'),
                DB::raw('(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) as net_delta')
            );

        $rows = DB::query()
            ->fromSub($subQuery, 'mv')
            ->select(
                'mv.effective_sku',
                'mv.art_no',
                'mv.size',
                'mv.sleeve_type',
                DB::raw('MAX(mv.style_id) as style_id'),
                DB::raw("COALESCE(MAX(mv.style_name), '') as style_name"),
                DB::raw("COALESCE(MAX(mv.finished_item_code), '') as finished_item_code"),
                DB::raw('MAX(CASE WHEN mv.net_delta > 0 THEN mv.store_location_id END) as system_store_location_id'),
                DB::raw('MAX(mv.entry_price) as entry_price'),
                DB::raw('SUM(mv.net_delta) as net_qty')
            )
            ->groupBy('mv.effective_sku', 'mv.art_no', 'mv.size', 'mv.sleeve_type')
            ->havingRaw('SUM(mv.net_delta) > 0.0001')
            ->get();

        if ($rows->isEmpty()) {
            return;
        }

        $existingItems = StockTakingItem::where('session_id', $session->id)
            ->get(['sku', 'art_no', 'size', 'sleeve_type']);

        $existingSkus = [];
        $existingKeys = [];
        foreach ($existingItems as $ei) {
            $sKey = strtoupper(preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', (string) $ei->sku));
            if ($sKey !== '') {
                $existingSkus[$sKey] = true;
            }
            $aKey = strtoupper(trim((string) $ei->art_no));
            $szKey = strtoupper(trim((string) $ei->size));
            $slKey = strtoupper(trim((string) $ei->sleeve_type));
            $normSl = (str_starts_with($slKey, 'H') || $slKey === 'HALF' || $slKey === 'H/S') ? 'HALF' : 'FULL';
            if ($aKey !== '' && $szKey !== '') {
                $existingKeys[$aKey . '|' . $szKey . '|' . $normSl] = true;
            }
        }

        $now = now();
        $toInsert = [];
        foreach ($rows as $r) {
            $rawSleeve = strtoupper(trim((string) ($r->sleeve_type ?? '')));
            $normSleeve = $r->sleeve_type ?: null;
            $normSlKey = 'FULL';
            if ($rawSleeve === 'H/S' || $rawSleeve === 'HALF' || $rawSleeve === 'HALF SLEEVE' || str_starts_with($rawSleeve, 'H')) {
                $normSleeve = 'Half';
                $normSlKey = 'HALF';
            } elseif ($rawSleeve === 'F/S' || $rawSleeve === 'FULL' || $rawSleeve === 'FULL SLEEVE' || str_starts_with($rawSleeve, 'F')) {
                $normSleeve = 'Full';
                $normSlKey = 'FULL';
            }

            $standardBarcode = self::resolveMasterBarcode($r->art_no, $r->size, $normSleeve, (int) $session->brand_id) ?: $r->effective_sku;
            $skuUpper = strtoupper(preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', (string) $standardBarcode));
            $artKey = strtoupper(trim((string) $r->art_no)) . '|' . strtoupper(trim((string) $r->size)) . '|' . $normSlKey;

            if (isset($existingSkus[$skuUpper]) || ($r->art_no !== '' && $r->size !== '' && isset($existingKeys[$artKey]))) {
                continue;
            }

            $existingSkus[$skuUpper] = true;
            if ($r->art_no !== '' && $r->size !== '') {
                $existingKeys[$artKey] = true;
            }

            $toInsert[] = [
                'session_id' => $session->id,
                'sku' => $standardBarcode,
                'style_id' => $r->style_id ? (int) $r->style_id : null,
                'style_name' => $r->style_name ?: null,
                'art_no' => $r->art_no ?: null,
                'finished_item_code' => $r->finished_item_code ?: null,
                'size' => $r->size ?: null,
                'sleeve_type' => $normSleeve,
                'system_store_location_id' => $r->system_store_location_id ? (int) $r->system_store_location_id : null,
                'store_location_id' => null,
                'system_qty' => 0,
                'scanned_qty' => 0,
                'rate' => round(floatval($r->entry_price ?? 0), 2),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (!empty($toInsert)) {
            foreach (array_chunk($toInsert, 500) as $chunk) {
                StockTakingItem::insert($chunk);
            }
            \Illuminate\Support\Facades\Cache::forget("st_mv_map_{$session->id}");
            \Illuminate\Support\Facades\Cache::forget("st_stats_{$session->id}");
        }
    }

    public static function syncSessionOpenStockItems(StockTakingSession $session): void
    {
        if (isset(self::$syncedSessions[$session->id])) {
            return;
        }
        self::$syncedSessions[$session->id] = true;
        if (!Schema::hasTable('open_stock_entry_logs')) {
            return;
        }

        $query = OpenStockEntryLog::where('brand_id', (int) $session->brand_id);
        if (!empty($session->warehouse_id)) {
            $query->where('warehouse_id', (int) $session->warehouse_id);
        }
        if (!empty($session->store_type_id)) {
            $query->where('store_type_id', (int) $session->store_type_id);
        }

        $openLogs = $query->orderBy('id', 'asc')->get();
        if ($openLogs->isEmpty()) {
            return;
        }

        $existingItems = StockTakingItem::where('session_id', $session->id)->get(['id', 'sku', 'art_no', 'size', 'sleeve_type', 'system_qty', 'scanned_qty']);

        $groupedByArtSizeSleeve = [];
        foreach ($existingItems as $ei) {
            $aKey = strtoupper(trim((string) $ei->art_no));
            $szKey = strtoupper(trim((string) $ei->size));
            $slKey = strtoupper(trim((string) $ei->sleeve_type));
            $normSl = (str_starts_with($slKey, 'H') || $slKey === 'HALF' || $slKey === 'H/S') ? 'HALF' : 'FULL';
            if ($aKey !== '' && $szKey !== '') {
                $groupedByArtSizeSleeve[$aKey . '|' . $szKey . '|' . $normSl][] = $ei;
            }
        }

        $redundantDeleted = false;
        foreach ($groupedByArtSizeSleeve as $groupKey => $groupItems) {
            if (count($groupItems) > 1) {
                $primary = null;
                $duplicates = [];
                foreach ($groupItems as $gi) {
                    if (!$primary && (floatval($gi->system_qty) > 0.0001 || floatval($gi->scanned_qty) > 0.0001)) {
                        $primary = $gi;
                    } else {
                        $duplicates[] = $gi;
                    }
                }
                if ($primary) {
                    foreach ($duplicates as $dup) {
                        StockTakingScanLog::where('stock_taking_item_id', $dup->id)
                            ->update(['stock_taking_item_id' => $primary->id]);
                        $primary->scanned_qty += floatval($dup->scanned_qty);
                        $primary->system_qty += floatval($dup->system_qty);
                        $dup->delete();
                        $redundantDeleted = true;
                    }
                    $primary->save();
                }
            }
        }

        if ($redundantDeleted) {
            $existingItems = StockTakingItem::where('session_id', $session->id)->get(['id', 'sku', 'art_no', 'size', 'sleeve_type', 'system_qty', 'scanned_qty']);
        }

        $existingArtSku = [];
        $existingSku = [];
        $existingArtSizeSleeve = [];
        foreach ($existingItems as $ei) {
            $sKey = strtoupper(preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', (string) $ei->sku));
            $aKey = strtoupper(trim((string) $ei->art_no));
            $szKey = strtoupper(trim((string) $ei->size));
            $slKey = strtoupper(trim((string) $ei->sleeve_type));
            $normSl = (str_starts_with($slKey, 'H') || $slKey === 'HALF' || $slKey === 'H/S') ? 'HALF' : 'FULL';

            if ($aKey !== '' && $sKey !== '') {
                $existingArtSku[$aKey . '|' . $sKey] = true;
            }
            if ($sKey !== '') {
                $existingSku[$sKey] = true;
            }
            if ($aKey !== '' && $szKey !== '') {
                $existingArtSizeSleeve[$aKey . '|' . $szKey . '|' . $normSl] = true;
            }
        }

        $hasCreated = false;
        foreach ($openLogs as $log) {
            $cleanSku = preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', (string) $log->sku);
            $sKey = strtoupper($cleanSku);
            $aKey = strtoupper(trim((string) $log->art_no));
            $szKey = strtoupper(trim((string) $log->size));
            $rawSl = strtoupper(trim((string) $log->sleeve_type));
            $normSl = (str_starts_with($rawSl, 'H') || $rawSl === 'HALF' || $rawSl === 'H/S') ? 'HALF' : 'FULL';
            $composite = $aKey . '|' . $sKey;
            $artSizeSleeveKey = $aKey . '|' . $szKey . '|' . $normSl;

            $masterBarcode = self::resolveMasterBarcode($log->art_no, $log->size, $log->sleeve_type, (int) $session->brand_id);
            $masterKey = $masterBarcode ? strtoupper($masterBarcode) : '';

            $targetSku = $masterKey ?: $sKey;
            if (($composite !== '|' && isset($existingArtSku[$composite]))
                || ($sKey !== '' && isset($existingSku[$sKey]))
                || ($masterKey !== '' && isset($existingSku[$masterKey]))
                || ($targetSku !== '' && isset($existingSku[$targetSku]))
                || ($aKey !== '' && $szKey !== '' && isset($existingArtSizeSleeve[$artSizeSleeveKey]))
            ) {
                if (!empty($log->store_location_id)) {
                    StockTakingItem::where('session_id', $session->id)
                        ->where(function($q) use ($targetSku, $sKey, $aKey, $szKey) {
                            if ($targetSku !== '') $q->where('sku', $targetSku);
                            elseif ($sKey !== '') $q->where('sku', $sKey);
                            elseif ($aKey !== '' && $szKey !== '') $q->where('art_no', $aKey)->where('size', $szKey);
                        })
                        ->whereNull('system_store_location_id')
                        ->update(['system_store_location_id' => (int)$log->store_location_id]);
                }
                continue;
            }

            $finalSku = $masterBarcode ?: ($cleanSku ?: $log->sku);

            StockTakingItem::create([
                'session_id' => $session->id,
                'sku' => $finalSku,
                'style_id' => $log->style_id ?: null,
                'style_name' => $log->style?->style_name ?: ($log->product_name ?: null),
                'art_no' => $log->art_no ?: null,
                'finished_item_code' => $log->product_name ?: null,
                'size' => $log->size ?: null,
                'sleeve_type' => $log->sleeve_type ?: null,
                'system_qty' => 0,
                'scanned_qty' => 0,
                'rate' => round(floatval($log->price ?? $log->mrp ?? 0), 2),
                'system_store_location_id' => $log->store_location_id ?: null,
                'store_location_id' => null,
            ]);

            $hasCreated = true;
            if ($composite !== '|') {
                $existingArtSku[$composite] = true;
            }
            if ($sKey !== '') {
                $existingSku[$sKey] = true;
            }
            if ($masterKey !== '') {
                $existingSku[$masterKey] = true;
            }
            if ($finalSku !== '') {
                $existingSku[strtoupper($finalSku)] = true;
            }
        }

        if ($hasCreated) {
            $session->total_system_skus = StockTakingItem::where('session_id', $session->id)->count();
            $session->saveQuietly();
        }
    }

    public static function classifyItemQuantities(float $snapshotSys, float $movementQty, float $scannedQty, float $rate = 0, float $openQty = 0, bool $countOpenStockAsScanned = false): array
    {
        $snapshotSys = round($snapshotSys, 2);
        $movementQty = round($movementQty, 2);
        $openQty = round($openQty, 2);
        $barcodeScanned = round($scannedQty, 2);

        $systemQty = max(0.0, round($snapshotSys + $movementQty, 2));

        // Option C: Pure physical stock taking - barcode scans only, unless fallback for open-stock-only summary.
        $totalCounted = $countOpenStockAsScanned ? round($barcodeScanned + $openQty, 2) : $barcodeScanned;

        $remaining = max(0.0, round($systemQty - $totalCounted, 2));
        $variance = round($totalCounted - $systemQty, 2);
        $shortageQty = $variance < -0.001 ? round(abs($variance), 2) : 0.0;
        $excessQty = $variance > 0.001 ? round($variance, 2) : 0.0;
        $matchedQty = min($totalCounted, $systemQty);

        if ($systemQty > 0.0001 && abs($variance) < 0.001) {
            $status = 'completed';
        } elseif ($variance > 0.001) {
            $status = 'excess';
        } elseif ($systemQty > 0.0001 && $totalCounted <= 0.0001) {
            $status = 'pending';
        } elseif ($systemQty > 0.0001 && $totalCounted < $systemQty - 0.001) {
            $status = 'in_progress';
        } else {
            $status = 'completed';
        }

        return [
            'snapshot_qty' => $snapshotSys,
            'movement_qty' => $movementQty,
            'open_qty' => $openQty,
            'raw_system_qty' => $systemQty,
            'system_qty' => $systemQty,
            'effective_system_qty' => $systemQty,
            'barcode_scanned_qty' => $barcodeScanned,
            'scanned_qty' => $totalCounted,
            'remaining_qty' => $remaining,
            'shortage_qty' => $shortageQty,
            'excess_qty' => $excessQty,
            'matched_qty' => round($matchedQty, 2),
            'variance' => $variance,
            'variance_value' => round($variance * $rate, 2),
            'status' => $status,
        ];
    }

    public static function computeSessionItemsState(StockTakingSession $session, bool $countOpenStockAsScanned = false): array
    {
        $items = $session->relationLoaded('items')
            ? $session->items
            : StockTakingItem::where('session_id', $session->id)->get();

        $movementMap = self::getSessionMovementMap($session);
        $openStockMap = self::getSessionOpenStockMap($session);

        $computed = [];
        $sumSnapshot = 0.0;
        $sumSnapshotValue = 0.0;
        $sumMovement = 0.0;
        $sumOpen = 0.0;
        $sumOpenValue = 0.0;
        $sumRawSys = 0.0;
        $sumSys = 0.0;
        $sumSysValue = 0.0;
        $sumBarcodeScanned = 0.0;
        $sumBarcodeScannedValue = 0.0;
        $sumScan = 0.0;
        $sumScanValue = 0.0;
        $sumMatchedQty = 0.0;
        $sumMatchedValue = 0.0;
        $sumRemaining = 0.0;
        $sumVarianceVal = 0.0;

        $matchedSkus = 0;
        $pendingSkus = 0;
        $inProgressSkus = 0;
        $shortageSkus = 0;
        $shortageQty = 0.0;
        $shortageValue = 0.0;
        $excessSkus = 0;
        $excessQty = 0.0;
        $excessValue = 0.0;
        $openSkus = 0;
        $barcodeScannedSkus = 0;
        $touchedSkus = 0;

        foreach ($items as $it) {
            $mv = floatval($movementMap[$it->sku] ?? 0);
            $openQty = self::lookupOpenStockQty($openStockMap, $it->art_no, $it->sku, $it->size, $it->sleeve_type, (int) $session->brand_id);
            $rate = floatval($it->rate);
            $q = self::classifyItemQuantities(floatval($it->system_qty), $mv, floatval($it->scanned_qty), $rate, $openQty, $countOpenStockAsScanned);

            $sumSnapshot += $q['snapshot_qty'];
            $sumSnapshotValue += $q['snapshot_qty'] * $rate;
            $sumMovement += $q['movement_qty'];
            $sumOpen += $q['open_qty'];
            $sumOpenValue += $q['open_qty'] * $rate;
            if ($q['open_qty'] > 0.0001) {
                $openSkus++;
            }
            $bScan = floatval($it->scanned_qty);
            $sumBarcodeScanned += $bScan;
            $sumBarcodeScannedValue += $bScan * $rate;
            if ($bScan > 0.0001) {
                $barcodeScannedSkus++;
            }
            $sumRawSys += $q['system_qty'];
            $sumSys += $q['system_qty'];
            $sumSysValue += $q['system_qty'] * $rate;
            $sumScan += $q['scanned_qty'];
            $sumScanValue += $q['scanned_qty'] * $rate;
            $sumMatchedQty += $q['matched_qty'];
            $sumMatchedValue += $q['matched_qty'] * $rate;
            $sumRemaining += $q['remaining_qty'];
            $sumVarianceVal += $q['variance_value'];

            if ($q['scanned_qty'] > 0.0001) {
                $touchedSkus++;
            }
            if ($q['status'] === 'completed') {
                $matchedSkus++;
            } elseif ($q['status'] === 'pending') {
                $pendingSkus++;
                $shortageSkus++;
                $shortageQty += $q['remaining_qty'];
                $shortageValue += $q['remaining_qty'] * $rate;
            } elseif ($q['status'] === 'in_progress') {
                $inProgressSkus++;
                $shortageSkus++;
                $shortageQty += $q['remaining_qty'];
                $shortageValue += $q['remaining_qty'] * $rate;
            } elseif ($q['status'] === 'excess') {
                $excessSkus++;
                $excessQty += $q['variance'];
                $excessValue += $q['variance'] * $rate;
            }

            $computed[] = [
                'model' => $it,
                'calc' => $q,
            ];
        }

        $pct = $sumSys > 0.0001 ? min(100.0, round(($sumMatchedQty / $sumSys) * 100, 1)) : 0.0;

        return [
            'rows' => $computed,
            'movement_map' => $movementMap,
            'open_stock_map' => $openStockMap,
            'stats' => [
                'total_skus' => count($computed),
                'touched_skus' => $touchedSkus,
                'total_snapshot_qty' => round($sumSnapshot, 2),
                'total_snapshot_value' => round($sumSnapshotValue, 2),
                'total_movement_qty' => round($sumMovement, 2),
                'total_open_qty' => round($sumOpen, 2),
                'total_open_value' => round($sumOpenValue, 2),
                'open_skus' => $openSkus,
                'total_barcode_scanned_qty' => round($sumBarcodeScanned, 2),
                'total_barcode_scanned_value' => round($sumBarcodeScannedValue, 2),
                'barcode_scanned_skus' => $barcodeScannedSkus,
                'total_raw_system_qty' => round($sumRawSys, 2),
                'total_system_qty' => round($sumSys, 2),
                'total_system_value' => round($sumSysValue, 2),
                'total_scanned_qty' => round($sumScan, 2),
                'total_scanned_value' => round($sumScanValue, 2),
                'total_matched_qty' => round($sumMatchedQty, 2),
                'total_matched_value' => round($sumMatchedValue, 2),
                'remaining_qty' => round($sumRemaining, 2),
                'variance_qty' => round($sumScan - $sumSys, 2),
                'variance_value' => round($sumVarianceVal, 2),
                'matched_skus' => $matchedSkus,
                'pending_skus' => $pendingSkus,
                'in_progress_skus' => $inProgressSkus,
                'shortage_skus' => $shortageSkus,
                'shortage_qty' => round($shortageQty, 2),
                'shortage_value' => round($shortageValue, 2),
                'excess_skus' => $excessSkus,
                'excess_qty' => round($excessQty, 2),
                'excess_value' => round($excessValue, 2),
                'coverage_pct' => $pct,
            ],
        ];
    }

    protected function formatSessionMeta(StockTakingSession $session): array
    {
        $session->loadMissing(['brand', 'storeType', 'warehouse', 'starter', 'completer']);

        return [
            'session_id' => $session->id,
            'session_no' => $session->session_no,
            'brand_name' => $session->brand?->brand_name ?? '-',
            'store_type_name' => $session->storeType?->store_type_name ?? 'All Stores',
            'warehouse_name' => $session->warehouse?->warehouse_name ?? 'All Warehouses',
            'status' => $session->status,
            'is_finalized' => $session->status !== 'In Progress',
            'started_date' => $session->started_at ? $session->started_at->format('d-m-Y') : '-',
            'started_at_display' => $session->started_at ? $session->started_at->format('d-m-Y h:i A') : '-',
            'counted_by' => $session->starter?->name ?? '-',
            'completed_at_display' => $session->completed_at ? $session->completed_at->format('d-m-Y h:i A') : null,
            'completed_by_name' => $session->completer?->name ?? null,
            'resumed_from_previous_day' => (bool) ($session->started_at && $session->started_at->lt(today()) && $session->status === 'In Progress'),
        ];
    }

    public static function getSessionLocationStats(StockTakingSession $session): array
    {
        $activeLocations = StoreLocation::whereNull('deleted_at')
            ->where('status', 'Active')
            ->orderBy('store_location', 'asc')
            ->get(['id', 'store_location']);

        $scannedRows = DB::table('stock_taking_scan_logs')
            ->where('session_id', $session->id)
            ->whereNotNull('store_location_id')
            ->whereIn('scan_status', ['matched', 'excess', 'converted'])
            ->select(
                'store_location_id',
                DB::raw('SUM(qty) as scanned_qty'),
                DB::raw('COUNT(DISTINCT stock_taking_item_id) as sku_count')
            )
            ->groupBy('store_location_id')
            ->get()
            ->keyBy('store_location_id');

        $locationCounts = [];
        $scannedLocations = [];
        $notScannedLocations = [];

        foreach ($activeLocations as $loc) {
            $row = $scannedRows->get($loc->id);
            $qty = $row ? round(floatval($row->scanned_qty), 2) : 0.0;
            $skus = $row ? (int) $row->sku_count : 0;

            if ($qty > 0.0001) {
                $entry = [
                    'id' => (int) $loc->id,
                    'name' => $loc->store_location,
                    'scanned_qty' => $qty,
                    'sku_count' => $skus,
                ];
                $locationCounts[$loc->id] = $entry;
                $scannedLocations[] = $entry;
            } else {
                $notScannedLocations[] = [
                    'id' => (int) $loc->id,
                    'name' => $loc->store_location,
                    'scanned_qty' => 0.0,
                    'sku_count' => 0,
                ];
            }
        }

        $totalLocations = $activeLocations->count();
        $scannedCount = count($scannedLocations);
        $notScannedCount = max(0, $totalLocations - $scannedCount);

        return [
            'total_store_locations' => $totalLocations,
            'scanned_store_locations' => $scannedCount,
            'not_scanned_store_locations' => $notScannedCount,
            'location_counts' => $locationCounts,
            'scanned_locations_list' => $scannedLocations,
            'not_scanned_locations_list' => $notScannedLocations,
        ];
    }

    protected function buildSummaryStats(StockTakingSession $session): array
    {
        $state = self::computeSessionItemsState($session);
        if ($session->status === 'Completed' && ($state['stats']['total_open_qty'] ?? 0) > 0.0001) {
            $state = self::computeSessionItemsState($session, true);
            $state = self::applyManualDiffEntryToState($session, $state);
        }

        $logCounts = DB::table('stock_taking_scan_logs')->where('session_id', $session->id)->selectRaw('COUNT(*) as total_logs')->selectRaw("SUM(CASE WHEN scan_status IN ('wrong_brand', 'zero_stock', 'not_found', 'duplicate') THEN 1 ELSE 0 END) as alert_logs")->selectRaw("SUM(CASE WHEN scan_status = 'wrong_brand' THEN 1 ELSE 0 END) as wrong_brand_logs")->selectRaw("SUM(CASE WHEN scan_status = 'duplicate' THEN 1 ELSE 0 END) as duplicate_logs")->selectRaw("SUM(CASE WHEN scan_status = 'converted' THEN qty ELSE 0 END) as total_assorted_qty")->selectRaw("COUNT(DISTINCT CASE WHEN scan_status = 'converted' THEN stock_taking_item_id ELSE NULL END) as assorted_skus")->first();

        $locStats = self::getSessionLocationStats($session);

        $stats = array_merge($state['stats'], $locStats, [
            'total_logs' => (int) ($logCounts->total_logs ?? 0),
            'alert_logs' => (int) ($logCounts->alert_logs ?? 0),
            'wrong_brand_logs' => (int) ($logCounts->wrong_brand_logs ?? 0),
            'duplicate_logs' => (int) ($logCounts->duplicate_logs ?? 0),
            'total_assorted_qty' => round(floatval($logCounts->total_assorted_qty ?? 0), 2),
            'assorted_skus' => (int) ($logCounts->assorted_skus ?? 0),
        ]);

        \Illuminate\Support\Facades\Cache::put("st_stats_{$session->id}", $stats, now()->addHours(6));

        return $stats;
    }

    protected function updateIncrementalStats(StockTakingSession $session, float $oldScanned, float $newScanned, float $sysQty, float $openQty = 0): array
    {
        $cacheKey = "st_stats_{$session->id}";
        $stats = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (!$stats) {
            return $this->buildSummaryStats($session);
        }

        $qtyDelta = round($newScanned - $oldScanned, 2);
        // Option C: Pure physical stock taking - system stock is not offset by open stock
        $effectiveSys = round($sysQty, 2);

        $wasPending = ($oldScanned <= 0.0001);
        $wasCompleted = ($effectiveSys > 0.0001 && $oldScanned >= $effectiveSys);
        $wasExcess = ($effectiveSys > 0.0001 && $oldScanned > $effectiveSys) || ($effectiveSys <= 0.0001 && $oldScanned > 0);
        $wasInProgress = (!$wasPending && !$wasCompleted && !$wasExcess);

        $isPending = ($newScanned <= 0.0001);
        $isCompleted = ($effectiveSys > 0.0001 && $newScanned >= $effectiveSys && abs($newScanned - $effectiveSys) <= 0.0001);
        $isExcess = ($effectiveSys > 0.0001 && $newScanned > $effectiveSys) || ($effectiveSys <= 0.0001 && $newScanned > 0);
        $isInProgress = (!$isPending && !$isCompleted && !$isExcess);

        $stats['total_scanned_qty'] = round(floatval($stats['total_scanned_qty'] ?? 0) + $qtyDelta, 2);
        if ($wasPending && !$isPending) {
            $stats['touched_skus'] = ($stats['touched_skus'] ?? 0) + 1;
            $stats['pending_skus'] = max(0, ($stats['pending_skus'] ?? 0) - 1);
        }

        if ($wasInProgress && !$isInProgress) {
            $stats['in_progress_skus'] = max(0, ($stats['in_progress_skus'] ?? 0) - 1);
        } elseif (!$wasInProgress && $isInProgress) {
            $stats['in_progress_skus'] = ($stats['in_progress_skus'] ?? 0) + 1;
        }

        if ($wasCompleted && !$isCompleted) {
            $stats['matched_skus'] = max(0, ($stats['matched_skus'] ?? 0) - 1);
        } elseif (!$wasCompleted && $isCompleted) {
            $stats['matched_skus'] = ($stats['matched_skus'] ?? 0) + 1;
        }

        if ($wasExcess && !$isExcess) {
            $stats['excess_skus'] = max(0, ($stats['excess_skus'] ?? 0) - 1);
        } elseif (!$wasExcess && $isExcess) {
            $stats['excess_skus'] = ($stats['excess_skus'] ?? 0) + 1;
        }

        $oldRem = max(0.0, round($effectiveSys - $oldScanned, 2));
        $newRem = max(0.0, round($effectiveSys - $newScanned, 2));
        $remDelta = $newRem - $oldRem;

        $stats['remaining_qty'] = max(0.0, round(floatval($stats['remaining_qty'] ?? 0) + $remDelta, 2));
        $stats['shortage_qty'] = $stats['remaining_qty'];

        $oldExc = max(0.0, round($oldScanned - $effectiveSys, 2));
        $newExc = max(0.0, round($newScanned - $effectiveSys, 2));
        $excDelta = $newExc - $oldExc;
        $stats['excess_qty'] = max(0.0, round(floatval($stats['excess_qty'] ?? 0) + $excDelta, 2));

        $totSys = floatval($stats['total_system_qty'] ?? 0);
        $totMatched = floatval($stats['total_matched_qty'] ?? 0) + ($isCompleted ? min($newScanned, $effectiveSys) - min($oldScanned, $effectiveSys) : 0);
        $stats['total_matched_qty'] = max(0.0, round($totMatched, 2));
        $stats['coverage_pct'] = $totSys > 0.0001 ? min(100.0, round(($stats['total_matched_qty'] / $totSys) * 100, 1)) : 0.0;

        $stats['total_logs'] = ($stats['total_logs'] ?? 0) + 1;
        $stats = array_merge($stats, self::getSessionLocationStats($session));

        \Illuminate\Support\Facades\Cache::put($cacheKey, $stats, now()->addHours(6));
        return $stats;
    }

    protected function updateIncrementalConvertStats(StockTakingSession $session, float $convertedQty): array
    {
        $cacheKey = "st_stats_{$session->id}";
        $stats = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (!$stats) {
            return $this->buildSummaryStats($session);
        }

        $totSys = floatval($stats['total_system_qty'] ?? 0);
        $stats['total_scanned_qty'] = round(floatval($stats['total_scanned_qty'] ?? 0) + $convertedQty, 2);
        $stats['total_assorted_qty'] = round(floatval($stats['total_assorted_qty'] ?? 0) + $convertedQty, 2);
        $stats['touched_skus'] = ($stats['touched_skus'] ?? 0) + 1;

        $remQty = max(0.0, round(floatval($stats['remaining_qty'] ?? 0) - $convertedQty, 2));
        $stats['remaining_qty'] = $remQty;
        $stats['shortage_qty'] = $remQty;

        $totMatched = floatval($stats['total_matched_qty'] ?? 0);
        $stats['coverage_pct'] = $totSys > 0.0001 ? min(100.0, round(($totMatched / $totSys) * 100, 1)) : 0.0;

        $stats['total_logs'] = ($stats['total_logs'] ?? 0) + 1;
        $stats = array_merge($stats, self::getSessionLocationStats($session));

        \Illuminate\Support\Facades\Cache::put($cacheKey, $stats, now()->addHours(6));
        return $stats;
    }

    protected function updateIncrementalUndoConvertStats(StockTakingSession $session, float $restoredQty): array
    {
        $cacheKey = "st_stats_{$session->id}";
        $stats = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (!$stats) {
            return $this->buildSummaryStats($session);
        }

        $totSys = floatval($stats['total_system_qty'] ?? 0);
        $stats['total_scanned_qty'] = max(0.0, round(floatval($stats['total_scanned_qty'] ?? 0) - $restoredQty, 2));
        $stats['total_assorted_qty'] = max(0.0, round(floatval($stats['total_assorted_qty'] ?? 0) - $restoredQty, 2));

        $remQty = round(floatval($stats['remaining_qty'] ?? 0) + $restoredQty, 2);
        $stats['remaining_qty'] = $remQty;
        $stats['shortage_qty'] = $remQty;

        $totMatched = floatval($stats['total_matched_qty'] ?? 0);
        $stats['coverage_pct'] = $totSys > 0.0001 ? min(100.0, round(($totMatched / $totSys) * 100, 1)) : 0.0;
        $stats = array_merge($stats, self::getSessionLocationStats($session));

        \Illuminate\Support\Facades\Cache::put($cacheKey, $stats, now()->addHours(6));
        return $stats;
    }

    public function index(Request $request)
    {
        $this->authorizeAccess();

        $effectiveSku = $this->effectiveSkuSql();
        $subQuery = DB::table('stock_entry_items as sei')
            ->leftJoin('stock_entries as se', 'se.id', '=', 'sei.stock_entry_id')
            ->where('sei.stock_type', 'finished_goods')
            ->whereNull('sei.deleted_at')
            ->whereNotNull('sei.brand_id')
            ->where(function ($q) {
                $q->whereNull('sei.stock_entry_id')
                  ->orWhereNull('se.deleted_at');
            })
            ->select(
                'sei.brand_id',
                DB::raw("{$effectiveSku} as effective_sku"),
                DB::raw('(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) as net_delta')
            );

        $brandStatsRows = DB::query()->fromSub($subQuery, 'fg')->select('fg.brand_id', 'fg.effective_sku', DB::raw('SUM(fg.net_delta) as net_qty'))->groupBy('fg.brand_id', 'fg.effective_sku')->havingRaw('SUM(fg.net_delta) > 0.0001')->get();

        $brandSummary = [];
        foreach ($brandStatsRows as $r) {
            $bid = (int) $r->brand_id;
            if (!isset($brandSummary[$bid])) {
                $brandSummary[$bid] = ['skus' => 0, 'qty' => 0.0];
            }
            $brandSummary[$bid]['skus']++;
            $brandSummary[$bid]['qty'] += floatval($r->net_qty);
        }

        $selectedBrandId = $request->filled('brand_id') ? (int) $request->input('brand_id') : null;
        $selectedStoreTypeId = $request->filled('store_type_id') ? (int) $request->input('store_type_id') : null;
        $selectedWarehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        $selectedStoreLocationId = $request->filled('store_location_id') ? (int) $request->input('store_location_id') : null;
        $selectedSessionId = $request->filled('session_id') ? (int) $request->input('session_id') : null;

        $allowedBrandIds = array_keys($brandSummary);
        if ($selectedSessionId) {
            $sess = StockTakingSession::find($selectedSessionId);
            if ($sess) {
                $sessionBrandId = (int) $sess->brand_id;
                $allowedBrandIds[] = $sessionBrandId;
                $selectedBrandId = $selectedBrandId ?: $sessionBrandId;
                $selectedStoreTypeId = $selectedStoreTypeId ?: ($sess->store_type_id ? (int) $sess->store_type_id : null);
                $selectedWarehouseId = $selectedWarehouseId ?: ($sess->warehouse_id ? (int) $sess->warehouse_id : null);
            }
        }
        if ($selectedBrandId) {
            $allowedBrandIds[] = $selectedBrandId;
        }
        $allowedBrandIds = array_values(array_unique(array_filter($allowedBrandIds)));

        $brands = Brand::whereNull('deleted_at')
            ->where('status', 'Active')
            ->whereIn('id', $allowedBrandIds ?: [0])
            ->orderBy('brand_name')
            ->get()
            ->map(function ($b) use ($brandSummary) {
                $stat = $brandSummary[$b->id] ?? ['skus' => 0, 'qty' => 0.0];
                $b->fg_sku_count = $stat['skus'];
                $b->fg_total_qty = round($stat['qty'], 2);
                return $b;
            });

        $storeTypes = StoreType::whereNull('deleted_at')
            ->where('status', 'Active')
            ->where(function ($q) {
                $q->where('store_type_name', 'not like', '%scrap%')
                  ->where('store_type_name', 'not like', '%fabric%')
                  ->where('store_type_name', 'not like', '%accessor%');
            })
            ->orderBy('id','desc')
            ->get();

        $warehouses = Warehouse::whereNull('deleted_at')->where('status', 'Active')->orderBy('id','desc')->get();

        $storeLocations = StoreLocation::whereNull('deleted_at')->where('status', 'Active')->orderBy('id','desc')->get();
        $allBrands = Brand::whereNull('deleted_at')->where('status', 'Active')->orderBy('id','desc')->get();
        $colors = Color::whereNull('deleted_at')->where('status', 'Active')->orderBy('id','desc')->get();
        $styles = Style::whereNull('deleted_at')->where('status', 'Active')->orderBy('id','desc')->get();
        $uoms = Uom::whereNull('deleted_at')->where('status', 'Active')->orderBy('id','desc')->get();

        $logsCount = StockTakingSession::count();

        $openStockLogsCount = 0;
        try {
            if (Schema::hasTable('open_stock_entry_logs')) {
                $openStockLogsCount = OpenStockEntryLog::count();
            }
        } catch (\Exception $e) {
            $openStockLogsCount = 0;
        }

        $storeCounts = [];
        if ($selectedBrandId) {
            $storeCounts = self::getBrandStoreCounts($selectedBrandId, $selectedWarehouseId);
        }
        

        return view('stock_taking.index', compact(
            'brands',
            'allBrands',
            'colors',
            'styles',
            'uoms',
            'storeTypes',
            'warehouses',
            'storeLocations',
            'selectedBrandId',
            'selectedStoreTypeId',
            'selectedWarehouseId',
            'selectedStoreLocationId',
            'selectedSessionId',
            'logsCount',
            'openStockLogsCount',
            'storeCounts'
        ));
    }

    public function logs()
    {
        $this->authorizeAccess();

        $brands = Brand::whereNull('deleted_at')->where('status', 'Active')->where('brand_name', 'not like', '%accessor%')->where('code', 'not like', '%-AS')->whereNotIn('code', ['DAS', 'CAS', 'COM-AS'])->orderBy('brand_name', 'asc')->get(['id', 'brand_name']);

        return view('stock_taking.logs', compact('brands'));
    }

    public function openStockLogs(Request $request)
    {
        $this->authorizeAccess();
        OpenStockEntryLog::ensureTableExists();

        if ($request->ajax()) {
            return $this->openStockLogsData($request);
        }

        $allBrands = Brand::whereNull('deleted_at')->where('status', 'Active')->where('brand_name', 'not like', '%accessor%')->where('code', 'not like', '%-AS')->whereNotIn('code', ['DAS', 'CAS', 'COM-AS'])->orderBy('brand_name', 'asc')->get();
        $warehouses = Warehouse::whereNull('deleted_at')->where('status', 'Active')->orderBy('warehouse_name', 'asc')->get();

        return view('stock_taking.open_stock_logs', compact(
            'allBrands',
            'warehouses'
        ));
    }

    public function openStockLogsData(Request $request)
    {
        $this->authorizeAccess();
        OpenStockEntryLog::ensureTableExists();

        $brandId = $request->input('brand_id');
        $warehouseId = $request->input('warehouse_id');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $dateRange = $request->input('date_range');

        if (!empty($dateRange)) {
            $dates = explode(' to ', $dateRange);
            if (count($dates) == 2) {
                try {
                    $fromDate = Carbon::createFromFormat('d-m-Y', trim($dates[0]))->format('Y-m-d');
                    $toDate = Carbon::createFromFormat('d-m-Y', trim($dates[1]))->format('Y-m-d');
                } catch (\Exception $e) {}
            } elseif (count($dates) == 1 && trim($dates[0]) !== '') {
                try {
                    $fromDate = Carbon::createFromFormat('d-m-Y', trim($dates[0]))->format('Y-m-d');
                    $toDate = $fromDate;
                } catch (\Exception $e) {}
            }
        }

        $rawSearch = $request->input('search');
        $search = trim((string) (is_array($rawSearch) ? ($rawSearch['value'] ?? '') : ($rawSearch ?? '')));

        $baseQuery = OpenStockEntryLog::query();

        if (!empty($brandId)) {
            $matchingEntryNos = OpenStockEntryLog::where('brand_id', $brandId)->distinct()->pluck('entry_no')->all();
            $baseQuery->whereIn('entry_no', !empty($matchingEntryNos) ? $matchingEntryNos : ['__NONE__']);
        }
        if (!empty($warehouseId)) {
            $baseQuery->where('warehouse_id', $warehouseId);
        }
        if (!empty($fromDate)) {
            $baseQuery->whereDate('entry_date', '>=', $fromDate);
        }
        if (!empty($toDate)) {
            $baseQuery->whereDate('entry_date', '<=', $toDate);
        }

        if ($search !== '') {
            $baseQuery->where(function ($q) use ($search) {
                $q->where('entry_no', 'like', "%{$search}%")
                    ->orWhere('product_name', 'like', "%{$search}%")
                    ->orWhere('art_no', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('size', 'like', "%{$search}%")
                    ->orWhere('remarks', 'like', "%{$search}%")
                    ->orWhere('header_remarks', 'like', "%{$search}%")
                    ->orWhereHas('brand', fn($b) => $b->where('brand_name', 'like', "%{$search}%"))
                    ->orWhereHas('warehouse', fn($w) => $w->where('warehouse_name', 'like', "%{$search}%"))
                    ->orWhereHas('creator', fn($u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        $recordsTotal = OpenStockEntryLog::distinct('entry_no')->count('entry_no');
        $recordsFiltered = (clone $baseQuery)->distinct('entry_no')->count('entry_no');

        $totalsRow = (clone $baseQuery)->selectRaw('SUM(qty) as overall_qty, SUM(qty * COALESCE(price, 0)) as overall_amount')->first();
        $overallTotalQty = (float) ($totalsRow->overall_qty ?? 0);
        $overallTotalAmount = (float) ($totalsRow->overall_amount ?? 0);

        $groupedQuery = (clone $baseQuery)
            ->select(
                'entry_no',
                'entry_date',
                'warehouse_id',
                'store_type_id',
                'header_remarks',
                'created_by',
                DB::raw('MIN(id) as first_id'),
                DB::raw('MIN(created_at) as created_at'),
                DB::raw('COUNT(id) as total_items'),
                DB::raw('SUM(qty) as total_qty'),
                DB::raw('SUM(qty * COALESCE(price, 0)) as total_amount'),
                DB::raw('GROUP_CONCAT(DISTINCT brand_id) as brand_ids'),
                DB::raw('GROUP_CONCAT(DISTINCT store_location_id) as location_ids')
            )
            ->groupBy('entry_no', 'entry_date', 'warehouse_id', 'store_type_id', 'header_remarks', 'created_by');

        $orderColIdx = $request->input('order.0.column');
        $dir = $request->input('order.0.dir', 'desc');
        $sortable = [
            1 => 'entry_date',
            2 => 'entry_no',
            5 => 'total_items',
            6 => 'total_qty',
            7 => 'total_amount',
        ];

        if ($orderColIdx !== null && isset($sortable[$orderColIdx])) {
            $groupedQuery->orderBy($sortable[$orderColIdx], $dir);
            if ((int) $orderColIdx === 1) {
                $groupedQuery->orderBy('first_id', $dir);
            }
        } else {
            $groupedQuery->orderBy('first_id', 'desc');
        }

        $start = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        if ($length > 0) {
            $groupedQuery->skip($start)->take($length);
        }

        $entries = $groupedQuery->get();

        $allBrandIds = [];
        $allLocationIds = [];
        $allWarehouseIds = [];
        $allStoreTypeIds = [];
        $allUserIds = [];

        foreach ($entries as $e) {
            if ($e->brand_ids) {
                foreach (explode(',', $e->brand_ids) as $bid) {
                    if ($bid) $allBrandIds[] = (int) $bid;
                }
            }
            if ($e->location_ids) {
                foreach (explode(',', $e->location_ids) as $lid) {
                    if ($lid) $allLocationIds[] = (int) $lid;
                }
            }
            if ($e->warehouse_id) $allWarehouseIds[] = (int) $e->warehouse_id;
            if ($e->store_type_id) $allStoreTypeIds[] = (int) $e->store_type_id;
            if ($e->created_by) $allUserIds[] = (int) $e->created_by;
        }

        $brandMap = Brand::whereIn('id', array_unique($allBrandIds))->pluck('brand_name', 'id');
        $locMap = StoreLocation::whereIn('id', array_unique($allLocationIds))->pluck('store_location', 'id');
        $whMap = Warehouse::whereIn('id', array_unique($allWarehouseIds))->pluck('warehouse_name', 'id');
        $stMap = StoreType::whereIn('id', array_unique($allStoreTypeIds))->pluck('store_type_name', 'id');
        $userMap = User::whereIn('id', array_unique($allUserIds))->pluck('name', 'id');

        $data = [];
        $rowIndex = $start + 1;
        foreach ($entries as $e) {
            $entryBrands = [];
            if ($e->brand_ids) {
                foreach (explode(',', $e->brand_ids) as $bid) {
                    if (isset($brandMap[$bid])) $entryBrands[] = $brandMap[$bid];
                }
            }
            $brandDisplay = !empty($entryBrands) ? implode(', ', array_unique($entryBrands)) : '-';

            $entryLocs = [];
            if ($e->location_ids) {
                foreach (explode(',', $e->location_ids) as $lid) {
                    if (isset($locMap[$lid])) $entryLocs[] = $locMap[$lid];
                }
            }
            $locDisplay = !empty($entryLocs) ? implode(', ', array_unique($entryLocs)) : 'HO';

            $whName = $whMap[$e->warehouse_id] ?? '-';
            $stName = $stMap[$e->store_type_id] ?? '-';
            $creatorName = $userMap[$e->created_by] ?? 'Admin';
            $createdAt = $e->created_at ? Carbon::parse($e->created_at)->format('d-m-Y h:i A') : '-';

            $editUrl = url('fg_stock_taking/open-stock-entry/edit/' . $e->first_id);
            $viewUrl = url('fg_stock_taking/open-stock-logs/view/' . urlencode($e->entry_no));

            $data[] = [
                'DT_RowIndex' => $rowIndex++,
                'id' => $e->first_id,
                'entry_date' => $e->entry_date ? Carbon::parse($e->entry_date)->format('d-m-Y') : '-',
                'entry_no' => $e->entry_no,
                'brand_name' => $brandDisplay,
                'warehouse' => $whName,
                'store_type' => $stName,
                'total_items' => (int) $e->total_items,
                'total_qty' => (float) $e->total_qty,
                'total_amount' => (float) $e->total_amount,
                'store_location' => $locDisplay,
                'remarks' => $e->header_remarks ?: '-',
                'created_by' => $creatorName,
                'created_at' => $createdAt,
                'edit_url' => $editUrl,
                'view_url' => $viewUrl,
            ];
        }

        return response()->json([
            'draw' => (int) $request->input('draw', 1),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
            'overallTotalQty' => $overallTotalQty,
            'overallTotalAmount' => $overallTotalAmount,
        ]);
    }

    public function openStockEntryDetails(Request $request)
    {
        $this->authorizeAccess();
        OpenStockEntryLog::ensureTableExists();

        $entryNo = trim((string) $request->input('entry_no'));
        if (!$entryNo) {
            return response()->json(['success' => false, 'message' => 'Entry number required.'], 400);
        }

        $items = OpenStockEntryLog::with(['brand', 'style', 'color', 'storeLocation', 'warehouse', 'storeType', 'creator'])->where('entry_no', $entryNo)->orderBy('id', 'asc')->get();

        if ($items->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'No items found for this entry.'], 404);
        }

        $formatted = $items->map(function ($it, $idx) {
            return [
                's_no' => $idx + 1,
                'product_name' => $it->product_name,
                'art_no' => $it->art_no,
                'style_name' => $it->style?->style_name ?? ($it->style?->name ?? '-'),
                'size' => $it->size,
                'sleeve_type' => $it->sleeve_type ?? '-',
                'qty' => (float) $it->qty,
                'mrp' => $it->mrp !== null && $it->mrp > 0 ? (float) $it->mrp : ($it->price ? round((float)$it->price * 1.5, 2) : 0),
                'price' => $it->price !== null ? (float) $it->price : 0,
                'total_val' => round((float)$it->qty * ((float)$it->price ?? 0), 2),
                'store_location' => $it->storeLocation?->store_location ?? ($it->storeLocation?->store_location_name ?? '-'),
                'sku' => $it->sku,
                'remarks' => $it->remarks ?: '-',
            ];
        });

        $first = $items->first();

        return response()->json([
            'success' => true,
            'entry_no' => $entryNo,
            'entry_date' => $first->entry_date ? $first->entry_date->format('d-m-Y') : '-',
            'warehouse' => $first->warehouse?->warehouse_name ?? '-',
            'store_type' => $first->storeType?->store_type_name ?? '-',
            'remarks' => $first->header_remarks ?: '-',
            'total_items' => $items->count(),
            'total_qty' => $items->sum('qty'),
            'total_amount' => $items->sum(fn($i) => (float)$i->qty * ((float)$i->price ?? 0)),
            'items' => $formatted,
        ]);
    }

    public function openStockEntryView($entryNo)
    {
        $this->authorizeAccess();
        OpenStockEntryLog::ensureTableExists();

        $entryNo = trim((string) $entryNo);
        $items = OpenStockEntryLog::with([
            'brand',
            'warehouse',
            'storeType',
            'storeLocation',
            'style',
            'color',
            'creator',
            'uom'
        ])
            ->where('entry_no', $entryNo)
            ->orderBy('id', 'asc')
            ->get();

        if ($items->isEmpty()) {
            return redirect('fg_stock_taking/open-stock-logs')->with('error', "Open Stock Entry {$entryNo} not found.");
        }

        $firstItem = $items->first();
        $totalItems = $items->count();
        $totalQty = $items->sum('qty');
        $totalAmount = $items->sum(function ($it) {
            return (float) $it->qty * ((float) ($it->price ?? 0));
        });

        $brands = $items->pluck('brand.brand_name')->filter()->unique()->values()->all();
        $brandDisplay = !empty($brands) ? implode(', ', $brands) : '-';

        $locations = $items->pluck('storeLocation.store_location')->filter()->unique()->values()->all();
        $locationDisplay = !empty($locations) ? implode(', ', $locations) : '-';

        return view('stock_taking.open_stock_view', compact(
            'entryNo',
            'items',
            'firstItem',
            'totalItems',
            'totalQty',
            'totalAmount',
            'brandDisplay',
            'locationDisplay'
        ));
    }

    public function exportOpenStockLogs(Request $request)
    {
        $this->authorizeAccess();
        OpenStockEntryLog::ensureTableExists();

        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $dateRange = $request->input('date_range');

        if (!empty($dateRange)) {
            $dates = explode(' to ', $dateRange);
            if (count($dates) == 2) {
                try {
                    $fromDate = Carbon::createFromFormat('d-m-Y', trim($dates[0]))->format('Y-m-d');
                    $toDate = Carbon::createFromFormat('d-m-Y', trim($dates[1]))->format('Y-m-d');
                } catch (\Exception $e) {}
            } elseif (count($dates) == 1 && trim($dates[0]) !== '') {
                try {
                    $fromDate = Carbon::createFromFormat('d-m-Y', trim($dates[0]))->format('Y-m-d');
                    $toDate = $fromDate;
                } catch (\Exception $e) {}
            }
        }

        $filters = [
            'brand_id' => $request->input('brand_id'),
            'warehouse_id' => $request->input('warehouse_id'),
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'search' => $request->input('search'),
        ];

        $filename = 'open_stock_entry_logs_' . date('Ymd_His') . '.xlsx';
        return Excel::download(new OpenStockLogsExport($filters), $filename);
    }

    public function deleteOpenStockLog(Request $request, $id)
    {
        $this->authorizeAccess();
        OpenStockEntryLog::ensureTableExists();

        $entryNo = $request->input('entry_no');
        if (!$entryNo) {
            $log = OpenStockEntryLog::find($id);
            $entryNo = $log ? $log->entry_no : null;
        }

        if ($entryNo) {
            $deletedCount = OpenStockEntryLog::where('entry_no', $entryNo)->delete();
            $activeSessionIds = StockTakingSession::where('status', 'In Progress')->pluck('id')->all();
            foreach ($activeSessionIds as $sid) {
                \Illuminate\Support\Facades\Cache::forget("st_open_map_{$sid}");
                \Illuminate\Support\Facades\Cache::forget("st_stats_{$sid}");
            }
            return response()->json([
                'success' => true,
                'message' => "Open stock entry {$entryNo} ({$deletedCount} items) deleted successfully."
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Entry not found.'
        ], 404);
    }

    public function openStockEntryPage(Request $request, $id = null)
    {
        $this->authorizeAccess();

        $editId = $id ?: ($request->input('id') ?: null);
        $editEntryNo = null;

        if ($editId) {
            if (is_numeric($editId)) {
                $log = OpenStockEntryLog::find($editId);
                $editEntryNo = $log ? $log->entry_no : null;
            } else {
                $editEntryNo = trim((string) $editId);
            }
        }

        if (!$editEntryNo && $request->filled('entry_no')) {
            $editEntryNo = trim((string) $request->input('entry_no'));
        }

        $existingItems = [];
        $isEdit = false;
        $entryDate = date('d-m-Y');
        $headerRemarks = '';

        $selectedBrandId = $request->filled('brand_id') ? (int) $request->input('brand_id') : null;
        $selectedWarehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        $selectedStoreTypeId = $request->filled('store_type_id') ? (int) $request->input('store_type_id') : null;
        $selectedStoreLocationId = $request->filled('store_location_id') ? (int) $request->input('store_location_id') : null;

        if ($editEntryNo) {
            $entryLogs = OpenStockEntryLog::where('entry_no', $editEntryNo)->orderBy('id', 'asc')->get();
            if ($entryLogs->isNotEmpty()) {
                $isEdit = true;
                $firstLog = $entryLogs->first();
                $selectedWarehouseId = (int) $firstLog->warehouse_id;
                $selectedStoreTypeId = (int) $firstLog->store_type_id;
                $selectedStoreLocationId = (int) $firstLog->store_location_id;
                $entryDate = $firstLog->entry_date ? $firstLog->entry_date->format('d-m-Y') : date('d-m-Y');
                $headerRemarks = $firstLog->header_remarks;

                $existingItems = $entryLogs->map(function ($l) {
                    $brandObj = $l->brand_id ? Brand::find($l->brand_id) : null;
                    return [
                        'id' => $l->id,
                        'product_name' => $l->product_name,
                        'art_no' => preg_replace('/^([A-Za-z]+)-(\d)/', '$1$2', (string)$l->art_no),
                        'brand_id' => $l->brand_id,
                        'brand_name' => $brandObj ? trim((string)$brandObj->brand_name) : '',
                        'style_id' => $l->style_id,
                        'size' => $l->size,
                        'color_id' => $l->color_id,
                        'sleeve_type' => $l->sleeve_type,
                        'qty_in' => (float) $l->qty,
                        'mrp' => $l->mrp !== null ? (float) $l->mrp : ($l->price ? round((float)$l->price * 1.5, 2) : '0.00'),
                        'price' => $l->price !== null ? (float) $l->price : '0.00',
                        'store_location_id' => $l->store_location_id,
                        'sku' => $l->sku,
                        'uom_id' => $l->uom_id,
                        'remarks' => $l->remarks,
                    ];
                })->values()->toArray();
            }
        }

        $allBrands = Brand::whereNull('deleted_at')->where('status', 'Active')->where('brand_name', 'not like', '%accessor%')->where('code', 'not like', '%-AS')->whereNotIn('code', ['DAS', 'CAS', 'COM-AS'])->orderBy('brand_name', 'asc')->get();

        $fgBrandCodes = $allBrands->pluck('code')->filter()->map(fn($c) => strtoupper(trim($c)))->all();

        $storeTypes = StoreType::whereNull('deleted_at')
            ->where('status', 'Active')
            ->where(function ($q) {
                $q->where('store_type_name', 'not like', '%scrap%')
                  ->where('store_type_name', 'not like', '%fabric%')
                  ->where('store_type_name', 'not like', '%accessor%');
            })
            ->orderBy('id','desc')
            ->get();

        $warehouses = Warehouse::whereNull('deleted_at')->where('status', 'Active')->orderBy('id','desc')->get();
        $storeLocations = StoreLocation::whereNull('deleted_at')->where('status', 'Active')->orderBy('id','desc')->get();
        $colors = Color::whereNull('deleted_at')->where('status', 'Active')->orderBy('id','desc')->get();
        $styles = Style::whereNull('deleted_at')->where('status', 'Active')->orderBy('id','asc')->get();
        $uoms = Uom::whereNull('deleted_at')->where('status', 'Active')->orderBy('id','desc')->get();

        $productSuggestions = [];
        foreach ($allBrands as $b) {
            $bCode = strtoupper(trim((string)($b->code ?? '')));
            if (!$bCode) continue;
            foreach ($styles as $s) {
                $sCode = strtoupper(trim((string)($s->code ?? '')));
                if (!$sCode) continue;
                foreach (['FS', 'HS'] as $slv) {
                    $comb = "{$bCode}-{$sCode}-{$slv}";
                    if (!in_array($comb, $productSuggestions)) {
                        $productSuggestions[] = $comb;
                    }
                }
            }
        }
        sort($productSuggestions);

        return view('stock_taking.open_stock_entry', compact(
            'allBrands',
            'storeTypes',
            'warehouses',
            'storeLocations',
            'colors',
            'styles',
            'uoms',
            'selectedBrandId',
            'selectedWarehouseId',
            'selectedStoreTypeId',
            'selectedStoreLocationId',
            'isEdit',
            'editEntryNo',
            'existingItems',
            'entryDate',
            'headerRemarks',
            'productSuggestions'
        ));
    }

    public function getItemPrice(Request $request)
    {
        $this->authorizeAccess();

        $artNo = trim((string) $request->input('art_no', ''));
        $productName = trim((string) $request->input('product_name', ''));
        $size = trim((string) $request->input('size', ''));
        $sleeve = strtoupper(trim((string) $request->input('sleeve', '')));
        $stockDateRaw = trim((string) $request->input('stock_date', ''));
        $stockDate = null;
        if ($stockDateRaw !== '') {
            try {
                $stockDate = Carbon::parse($stockDateRaw)->format('Y-m-d');
            } catch (\Exception $e) {
                $stockDate = null;
            }
        }

        if ($artNo === '') {
            return response()->json([
                'success' => true,
                'found' => false,
                'selling_price' => null,
                'unit_price' => null,
                'sku' => null,
            ]);
        }

        $sleeveCode = ($sleeve === 'HALF' || $sleeve === 'HS' || $sleeve === '02') ? 'HS' : 'FS';
        $sleeveLabel = $sleeveCode === 'HS' ? 'Half' : 'Full';

        $resolvedBrandId = null;
        if ($productName !== '' && str_contains($productName, '-')) {
            $brandCode = strtoupper(trim(explode('-', $productName)[0]));
            $resolvedBrandId = Brand::whereRaw('UPPER(TRIM(code)) = ?', [$brandCode])->value('id');
        }
        $masterSku = ($size !== '') ? self::resolveMasterBarcode($artNo, $size, $sleeveLabel, $resolvedBrandId ? (int) $resolvedBrandId : null) : null;

        $candidateCodes = [];
        if ($productName !== '') {
            $candidateCodes[] = strtoupper($productName);
            if (preg_match('/-(FS|HS)$/i', $productName)) {
                $base = preg_replace('/-(FS|HS)$/i', '', $productName);
                $candidateCodes[] = strtoupper($base . '-' . $sleeveCode);
            } else {
                $candidateCodes[] = strtoupper($productName . '-' . $sleeveCode);
            }
        }
        $candidateCodes = array_values(array_unique(array_filter($candidateCodes)));

        $price = null;

        if (!empty($candidateCodes) && $size !== '') {
            $priceQ = ItemPrice::where('status', 'Active')
                ->where(function ($q) use ($artNo) {
                    $q->where('art_no', $artNo)->orWhereRaw('TRIM(art_no) = ?', [$artNo]);
                })
                ->whereIn('finished_item_code', $candidateCodes)
                ->where('size', $size);
            if ($stockDate) {
                $priceQ->where('effective_from', '<=', $stockDate);
            }
            $price = $priceQ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();
        }

        if (!$price && !empty($candidateCodes)) {
            $price = ItemPrice::where('status', 'Active')
                ->where(function ($q) use ($artNo) {
                    $q->where('art_no', $artNo)->orWhereRaw('TRIM(art_no) = ?', [$artNo]);
                })
                ->whereIn('finished_item_code', $candidateCodes)
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();
        }

        if (!$price && $size !== '') {
            $price = ItemPrice::where('status', 'Active')
                ->where(function ($q) use ($artNo) {
                    $q->where('art_no', $artNo)->orWhereRaw('TRIM(art_no) = ?', [$artNo]);
                })
                ->where('size', $size)
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();
        }

        if (!$price) {
            $price = ItemPrice::where('status', 'Active')
                ->where(function ($q) use ($artNo) {
                    $q->where('art_no', $artNo)->orWhereRaw('TRIM(art_no) = ?', [$artNo]);
                })
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();
        }

        if ($price && (floatval($price->selling_price) > 0 || floatval($price->unit_price) > 0)) {
            $mrp = floatval($price->selling_price ?: 0);
            $wsp = floatval($price->unit_price ?: 0);
            if ($wsp <= 0 && $mrp > 0) {
                $wsp = round($mrp / 1.5, 2);
            } elseif ($mrp <= 0 && $wsp > 0) {
                $mrp = round($wsp * 1.5, 2);
            }
            return response()->json([
                'success' => true,
                'found' => true,
                'mrp' => number_format($mrp, 2, '.', ''),
                'wsp' => number_format($wsp, 2, '.', ''),
                'selling_price' => number_format($wsp, 2, '.', ''),
                'unit_price' => number_format($wsp, 2, '.', ''),
                'finished_item_code' => $price->finished_item_code,
                'size' => $price->size,
                'sku' => $masterSku,
            ]);
        }

        return response()->json([
            'success' => true,
            'found' => false,
            'mrp' => null,
            'wsp' => null,
            'selling_price' => null,
            'unit_price' => null,
            'sku' => $masterSku,
        ]);
    }

    /**
     * Validate Art No against the expected range for the given Item Name / Item Code.
     */
    private static function validateArtNoForItemCode(string $productName, string $artNo): ?string
    {
        $prodUpper = strtoupper(trim($productName));
        $artUpper = strtoupper(trim($artNo));
        if ($prodUpper === '' || $artUpper === '') {
            return null;
        }

        // Strip trailing -FS / -HS sleeve suffix to get Item Code (e.g. CDW-PLN-FS -> CDW-PLN)
        $itemCode = preg_replace('/-(FS|HS)$/i', '', $prodUpper);

        $rules = [
            'CDW-PLN' => ['pattern' => '/^CDW4\d{4}(?:-\d+)?$/', 'label' => 'CDW40001–CDW49999'],
            'CDW-PRT' => ['pattern' => '/^CDW5\d{4}(?:-\d+)?$/', 'label' => 'CDW50001–CDW59999'],
            'CDW-CKD' => ['pattern' => '/^CDW6\d{4}(?:-\d+)?$/', 'label' => 'CDW60001–CDW69999'],
            'CF-PLN'  => ['pattern' => '/^CF1\d{4}(?:-\d+)?$/', 'label' => 'CF10001–CF19999'],
            'CF-PRT'  => ['pattern' => '/^CF2\d{4}(?:-\d+)?$/', 'label' => 'CF20001–CF29999'],
            'CF-CKD'  => ['pattern' => '/^CF3\d{4}(?:-\d+)?$/', 'label' => 'CF30001–CF39999'],
            'CFC-PLN' => ['pattern' => '/^CFC7\d{3}(?:-\d+)?$/', 'label' => 'CFC7001–CFC7999'],
            'CB-PLN'  => ['pattern' => '/^(?:CB1\d{3}|CBC8\d{3})(?:-\d+)?$/', 'label' => 'CB1001–CB1999 or CBC8001–CBC8999'],
            'CB-PRT'  => ['pattern' => '/^CB2\d{3}(?:-\d+)?$/', 'label' => 'CB2001–CB2999'],
            'CB-CKD'  => ['pattern' => '/^CB3\d{3}(?:-\d+)?$/', 'label' => 'CB3001–CB3999'],
            'CC-PLN'  => ['pattern' => '/^CC[56]\d{3}(?:-\d+)?$/', 'label' => 'CC5001–CC6999'],
            'CDC-PLN' => ['pattern' => '/^CDC6\d{3}(?:-\d+)?$/', 'label' => 'CDC6001–CDC6999'],
        ];

        if (isset($rules[$itemCode])) {
            if (!preg_match($rules[$itemCode]['pattern'], $artUpper)) {
                return "Art No '{$artUpper}' does not match Item Code '{$itemCode}' (Expected: {$rules[$itemCode]['label']}).";
            }
        } elseif ($itemCode === 'CW-WHT' || $itemCode === 'CDS-PLN') {
            if (preg_match('/^(CDW|CF|CFC|CB|CBC|CC|CDC)\d/', $artUpper)) {
                return "Art No '{$artUpper}' is a numeric code belonging to another brand, not valid for '{$itemCode}'.";
            }
        }

        return null;
    }

    public function loadBrandSession(Request $request)
    {
        $this->authorizeAccess();

        $brandId = (int) $request->input('brand_id');
        $storeTypeId = $request->filled('store_type_id') ? (int) $request->input('store_type_id') : null;
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        $forceNew = $request->boolean('force_new', false);

        if ($storeTypeId) {
            $isExcludedStore = StoreType::where('id', $storeTypeId)
                ->where(function ($q) {
                    $q->where('store_type_name', 'like', '%scrap%')
                      ->orWhere('store_type_name', 'like', '%fabric%')
                      ->orWhere('store_type_name', 'like', '%accessor%');
                })
                ->exists();
            if ($isExcludedStore) {
                $storeTypeId = null;
            }
        }

        if (!$brandId) {
            return response()->json(['success' => false, 'message' => 'Please select a Brand.'], 422);
        }

        $session = null;
        $storeCounts = null;
        if (!$forceNew) {
            $query = StockTakingSession::with(['brand', 'storeType', 'warehouse', 'starter', 'completer'])->where('brand_id', $brandId)->where('status', 'In Progress')->orderByDesc('id');

            if ($storeTypeId) {
                $query->where('store_type_id', $storeTypeId);
            } else {
                $query->whereNull('store_type_id');
            }

            $session = $query->first();

            if ($session && floatval($session->total_scanned_qty) == 0) {
                $storeCounts = self::getBrandStoreCounts($brandId, $warehouseId);
                $liveStoreQty = round(floatval($storeTypeId ? ($storeCounts[$storeTypeId] ?? 0) : array_sum($storeCounts)), 2);
                if (abs(floatval($session->total_system_qty) - $liveStoreQty) > 0.001) {
                    DB::transaction(function () use ($session) {
                        StockTakingScanLog::where('session_id', $session->id)->delete();
                        StockTakingItem::where('session_id', $session->id)->delete();
                        $session->forceDelete();
                    });
                    $session = null;
                }
            }
        }

        $isNew = false;

        if (!$session) {
            $session = $this->createBrandSessionSnapshot($brandId, $warehouseId, $storeTypeId);
            if (!$session) {
                return response()->json([
                    'success' => false,
                    'empty_stock' => true,
                    'message' => 'Selected Brand / Store / Warehouse has no positive Finished Goods stock.',
                ], 404);
            }
            $isNew = true;
        }

        self::syncSessionOpenStockItems($session);
        self::syncSessionNewMovementItems($session);

        $meta = $this->formatSessionMeta($session);
        $stats = $this->buildSummaryStats($session);

        if ($storeCounts === null) {
            $storeCounts = self::getBrandStoreCounts($brandId, $warehouseId);
        }

        return response()->json([
            'success' => true,
            'is_new' => $isNew,
            'session_id' => $session->id,
            'session_no' => $session->session_no,
            'brand_name' => $meta['brand_name'],
            'store_type_name' => $meta['store_type_name'],
            'session' => $meta,
            'stats' => $stats,
            'store_counts' => $storeCounts,
            'total_brand_qty' => array_sum($storeCounts) ?: round(floatval($session->total_system_qty), 0),
        ]);
    }

    public function sessionsList(Request $request)
    {
        $this->authorizeAccess();

        $status = trim((string) $request->input('status', 'all'));
        $brandId = $request->input('brand_id');
        $rawSearch = $request->input('search');
        $search = trim((string) (is_array($rawSearch) ? ($rawSearch['value'] ?? '') : $rawSearch));

        $baseQuery = StockTakingSession::with(['brand', 'storeType', 'warehouse', 'starter', 'completer'])
            ->withSum('items as calculated_scanned_qty', 'scanned_qty');
        $recordsTotal = StockTakingSession::count();

        if ($status === 'in_progress') {
            $baseQuery->where('status', 'In Progress');
        } elseif ($status === 'finalized' || $status === 'completed') {
            $baseQuery->where('status', '!=', 'In Progress');
        }

        if (!empty($brandId) && $brandId !== 'all') {
            $baseQuery->where('brand_id', (int) $brandId);
        }

        if ($search !== '') {
            $baseQuery->where(function ($q) use ($search) {
                $q->where('session_no', 'like', "%{$search}%")
                    ->orWhereHas('brand', fn($b) => $b->where('brand_name', 'like', "%{$search}%"))
                    ->orWhereHas('storeType', fn($st) => $st->where('store_type_name', 'like', "%{$search}%"))
                    ->orWhereHas('warehouse', fn($w) => $w->where('warehouse_name', 'like', "%{$search}%"))
                    ->orWhereHas('starter', fn($u) => $u->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('completer', fn($u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        $formatRow = function ($s, int $rowIndex) {
            $sysQty = round(floatval($s->total_system_qty), 2);
            $actualScan = $s->calculated_scanned_qty !== null ? floatval($s->calculated_scanned_qty) : floatval($s->total_scanned_qty);
            $scanQty = round(max(0, $actualScan), 2);
            $varQty = round($scanQty - $sysQty, 2);

            if (abs(floatval($s->total_scanned_qty) - $scanQty) > 0.0001) {
                StockTakingSession::where('id', $s->id)->update(['total_scanned_qty' => $scanQty]);
            }
            $isFinalized = $s->status !== 'In Progress';
            $brandName = $s->brand?->brand_name ?? '-';
            $storeTypeName = $s->storeType?->store_type_name ?? 'All Stores';
            $warehouseName = $s->warehouse?->warehouse_name ?? 'All Warehouses';
            $countedBy = $s->starter?->name ?? '-';
            $finalizedBy = $s->completer?->name ?? '-';
            $completedAt = $s->completed_at ? $s->completed_at->format('d-m-Y h:i A') : '-';
            $exportUrl = url('fg_stock_taking/session/' . $s->id . '/export');
            $pdfUrl = url('fg_stock_taking/session/' . $s->id . '/pdf');
            $viewUrl = url('fg_stock_taking?session_id=' . $s->id);

            return [
                'DT_RowIndex' => $rowIndex,
                'id' => $s->id,
                'session_no' => $s->session_no,
                'brand_id' => $s->brand_id,
                'brand_name' => $brandName,
                'store_type_id' => $s->store_type_id,
                'store_type_name' => $storeTypeName,
                'warehouse_id' => $s->warehouse_id,
                'warehouse_name' => $warehouseName,
                'stock_taking_date' => $s->started_at ? $s->started_at->format('d-m-Y') : '-',
                'counted_by' => $countedBy,
                'finalized_by' => $finalizedBy,
                'completed_at' => $completedAt,
                'status' => $isFinalized ? 'Finalized' : 'In Progress',
                'raw_status' => $s->status,
                'total_system_skus' => (int) $s->total_system_skus,
                'total_system_qty' => $sysQty,
                'total_scanned_qty' => $scanQty,
                'variance_qty' => $varQty,
                'view_url' => $viewUrl,
                'export_url' => $exportUrl,
                'pdf_url' => $pdfUrl,
                'summary_pdf_url' => url("fg_stock_taking/session/{$s->id}/pdf?mode=summary"),
            ];
        };

        if ($request->has('draw')) {
            $recordsFiltered = (clone $baseQuery)->count();

            $sortableColumns = [
                1 => 'session_no',
                2 => 'started_at',
                7 => 'status',
            ];
            $orderColIdx = (int) data_get($request->input('order'), '0.column', -1);
            $orderDir = strtolower((string) data_get($request->input('order'), '0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';
            if (isset($sortableColumns[$orderColIdx])) {
                $baseQuery->orderBy($sortableColumns[$orderColIdx], $orderDir);
            } else {
                $baseQuery->orderByDesc('id');
            }

            $start = max(0, (int) $request->input('start', 0));
            $length = (int) $request->input('length', 10);
            if ($length <= 0) {
                $length = 1000;
            } else {
                $length = min(200, $length);
            }

            $items = $baseQuery->offset($start)->limit($length)->get();
            $data = $items->values()->map(fn($s, $idx) => $formatRow($s, $start + $idx + 1))->values();

            return response()->json([
                'draw' => (int) $request->input('draw', 1),
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data' => $data,
            ]);
        }

        $perPage = min(50, max(5, (int) $request->input('per_page', 10)));
        $page = max(1, (int) $request->input('page', 1));
        $paginator = $baseQuery->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);
        $offset = ($paginator->currentPage() - 1) * $paginator->perPage();
        $rows = $paginator->getCollection()->values()->map(fn($s, $idx) => $formatRow($s, $offset + $idx + 1))->values();

        return response()->json([
            'success' => true,
            'rows' => $rows,
            'pagination' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
            ],
        ]);
    }

    public function showSession($id)
    {
        $this->authorizeAccess();

        $session = StockTakingSession::with(['brand', 'storeType', 'warehouse', 'starter', 'completer'])->find($id);
        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => 'Stock taking session not found.',
            ], 404);
        }

        self::syncSessionNewMovementItems($session);
        $storeCounts = self::getBrandStoreCounts($session->brand_id, $session->warehouse_id);

        return response()->json([
            'success' => true,
            'session_id' => $session->id,
            'session_no' => $session->session_no,
            'brand_id' => $session->brand_id,
            'store_type_id' => $session->store_type_id,
            'warehouse_id' => $session->warehouse_id,
            'session' => $this->formatSessionMeta($session),
            'stats' => $this->buildSummaryStats($session),
            'store_counts' => $storeCounts,
            'total_brand_qty' => array_sum($storeCounts) ?: round(floatval($session->total_system_qty), 0),
        ]);
    }

    public function splitFinalizedLocations(Request $request)
    {
        $this->authorizeAccess();
        @set_time_limit(300);

        $params = [];
        if ($request->boolean('dry_run')) {
            $params['--dry-run'] = true;
        }
        if ($request->filled('session')) {
            $params['--session'] = (int) $request->input('session');
        }

        \Illuminate\Support\Facades\Artisan::call('fg-stock-taking:split-locations', $params);
        $output = \Illuminate\Support\Facades\Artisan::output();

        return response($output, 200)->header('Content-Type', 'text/plain; charset=utf-8');
    }

    public function fixHalfInvoiceSkus(Request $request)
    {
        $this->authorizeAccess();
        @set_time_limit(120);

        $dryRun = $request->boolean('dry_run');

        $query = DB::table('sales_invoice_items as sii')
            ->join('sales_invoices as si', 'sii.sales_invoice_id', '=', 'si.id')
            ->whereNull('sii.deleted_at')
            ->whereNull('si.deleted_at')
            ->whereIn(DB::raw('UPPER(TRIM(sii.sleeve_type))'), ['HS', 'H/S', 'HALF', 'HALF SLEEVE', 'H/S SLEEVE'])
            ->where('sii.sku', 'like', 'BC%01');

        $rowCount = (clone $query)->count();
        $invCount = (clone $query)->distinct('si.id')->count('si.id');

        if ($dryRun) {
            return response(
                "[DRY RUN] Half-sleeve invoice items with BC...01 SKU: {$rowCount} rows across {$invCount} invoices.\n",
                200
            )->header('Content-Type', 'text/plain; charset=utf-8');
        }

        $updated = DB::transaction(function () {
            return DB::table('sales_invoice_items as sii')
                ->join('sales_invoices as si', 'sii.sales_invoice_id', '=', 'si.id')
                ->whereNull('sii.deleted_at')
                ->whereNull('si.deleted_at')
                ->whereIn(DB::raw('UPPER(TRIM(sii.sleeve_type))'), ['HS', 'H/S', 'HALF', 'HALF SLEEVE', 'H/S SLEEVE'])
                ->where('sii.sku', 'like', 'BC%01')
                ->update([
                    'sii.sku' => DB::raw("CONCAT(LEFT(sii.sku, CHAR_LENGTH(sii.sku) - 2), '02')"),
                    'sii.updated_at' => now(),
                ]);
        });

        return response(
            "DONE: Updated {$updated} Half-sleeve invoice item rows (across {$invCount} invoices) from ...01 to ...02.\n",
            200
        )->header('Content-Type', 'text/plain; charset=utf-8');
    }

    public static function allocateWholeUnitsProportionally(float $totalQty, array $weightsByKey): array
    {
        if ($totalQty <= 0.0001 || empty($weightsByKey)) {
            return [];
        }

        $positiveWeights = [];
        foreach ($weightsByKey as $key => $w) {
            $val = floatval($w);
            if ($val > 0.0001) {
                $positiveWeights[$key] = $val;
            }
        }

        if (empty($positiveWeights)) {
            return [];
        }

        $weightSum = array_sum($positiveWeights);
        $isWhole = abs($totalQty - round($totalQty)) <= 0.0001;
        $scale = $isWhole ? 1 : 100;
        $targetUnits = (int) round($totalQty * $scale);

        $allocated = [];
        $remainders = [];
        $order = array_keys($positiveWeights);

        foreach ($order as $pos => $key) {
            $exact = ($targetUnits * $positiveWeights[$key]) / $weightSum;
            $base = (int) floor($exact);
            $allocated[$key] = $base;
            $remainders[$key] = ['rem' => $exact - $base, 'pos' => $pos];
        }

        $leftover = $targetUnits - array_sum($allocated);
        if ($leftover > 0) {
            $sortedKeys = $order;
            usort($sortedKeys, function ($a, $b) use ($remainders) {
                $cmp = $remainders[$b]['rem'] <=> $remainders[$a]['rem'];
                return $cmp !== 0 ? $cmp : ($remainders[$a]['pos'] <=> $remainders[$b]['pos']);
            });
            for ($i = 0; $i < $leftover && $i < count($sortedKeys); $i++) {
                $allocated[$sortedKeys[$i]]++;
            }
        }

        $result = [];
        foreach ($allocated as $key => $units) {
            if ($units > 0) {
                $result[$key] = round($units / $scale, 2);
            }
        }

        return $result;
    }

    public function mergeFinalizedOpenStock(Request $request)
    {
        $this->authorizeAccess();
        @set_time_limit(180);

        $brandCode = strtoupper(trim((string) $request->input('brand', '')));
        $dryRun = $request->boolean('dry_run');

        if (empty($brandCode)) {
            return response("Please pass ?brand=CF (or CFC, CC, CBC, CB, CDC, CDW). Add &dry_run=1 to preview.\n", 422)
                ->header('Content-Type', 'text/plain; charset=utf-8');
        }

        $brand = DB::table('brands')->whereRaw('UPPER(TRIM(code)) = ?', [$brandCode])->whereNull('deleted_at')->first();
        if (!$brand) {
            return response("Brand code '{$brandCode}' not found.\n", 404)
                ->header('Content-Type', 'text/plain; charset=utf-8');
        }

        $session = StockTakingSession::with('brand')
            ->where('brand_id', $brand->id)
            ->where('status', 'Completed')
            ->whereNull('deleted_at')
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->first();

        if (!$session) {
            return response("No Completed session found for {$brandCode}.\n", 404)
                ->header('Content-Type', 'text/plain; charset=utf-8');
        }

        $alreadyMerged = StockEntry::whereNull('deleted_at')
            ->where('reference_document', $session->session_no)
            ->where('remarks', 'like', '%Open+Scanned Merge%')
            ->exists();

        if ($alreadyMerged) {
            return response("SKIP: {$brandCode} ({$session->session_no}) already has Open+Scanned Merge posted.\n", 200)
                ->header('Content-Type', 'text/plain; charset=utf-8');
        }

        $stateMerged = self::computeSessionItemsState($session, true);
        $adjEntryIds = DB::table('stock_entries')
            ->where('reference_document', $session->session_no)
            ->where('remarks', 'like', '%Reconciliation Adjustment%')
            ->whereNull('deleted_at')
            ->pluck('id');

        $postedBySku = [];
        if ($adjEntryIds->isNotEmpty()) {
            $adjRows = DB::table('stock_entry_items')
                ->whereIn('stock_entry_id', $adjEntryIds)
                ->whereNull('deleted_at')
                ->select('sku', DB::raw('SUM(COALESCE(qty_in,0) - COALESCE(qty_out,0)) as net_adj'))
                ->groupBy('sku')
                ->get();
            foreach ($adjRows as $ar) {
                $postedBySku[$ar->sku] = floatval($ar->net_adj);
            }
        }

        // Preload open stock locations per SKU for this brand
        $openLogsQuery = OpenStockEntryLog::where('brand_id', (int) $session->brand_id);
        if (!empty($session->warehouse_id)) {
            $openLogsQuery->where('warehouse_id', (int) $session->warehouse_id);
        }
        if (!empty($session->store_type_id)) {
            $openLogsQuery->where('store_type_id', (int) $session->store_type_id);
        }
        $openLocBySku = [];
        foreach ($openLogsQuery->get(['sku', 'art_no', 'size', 'sleeve_type', 'store_location_id', 'qty']) as $ol) {
            $q = floatval($ol->qty);
            if ($q <= 0.0001) continue;
            $mSku = self::resolveMasterBarcode($ol->art_no, $ol->size, $ol->sleeve_type, (int) $session->brand_id) ?: (string) $ol->sku;
            $locId = $ol->store_location_id ? (int) $ol->store_location_id : 0;
            $openLocBySku[$mSku][$locId] = ($openLocBySku[$mSku][$locId] ?? 0.0) + $q;
        }

        $toAdd = [];
        $totalAddQty = 0.0;

        foreach ($stateMerged['rows'] as $entry) {
            $it = $entry['model'];
            $calc = $entry['calc'];
            $oq = floatval($calc['open_qty']);
            if ($oq <= 0.0001) continue;

            $postedNet = $postedBySku[$it->sku] ?? 0.0;
            $mergedNet = floatval($calc['excess_qty']) - floatval($calc['shortage_qty']);
            $diff = round($mergedNet - $postedNet, 2);
            if ($diff <= 0.0001) continue;

            $totalAddQty += $diff;
            $locMap = $openLocBySku[$it->sku] ?? [];
            $allocated = self::allocateWholeUnitsProportionally($diff, $locMap);
            if (!empty($allocated)) {
                foreach ($allocated as $locId => $part) {
                    $toAdd[] = [
                        'item' => $it,
                        'loc_id' => ((int) $locId) > 0 ? (int) $locId : ($it->store_location_id ?: $it->system_store_location_id),
                        'qty' => $part,
                    ];
                }
            } else {
                $toAdd[] = ['item' => $it, 'loc_id' => $it->store_location_id ?: $it->system_store_location_id, 'qty' => $diff];
            }
        }

        if ($dryRun) {
            return response(
                "[DRY RUN] {$brandCode} ({$session->session_no} - {$brand->brand_name}): " . count($toAdd) . " rows, Total Add-Back Qty: +{$totalAddQty}\n",
                200
            )->header('Content-Type', 'text/plain; charset=utf-8');
        }

        if (empty($toAdd)) {
            return response("DONE: {$brandCode} ({$session->session_no}) — 0 qty to add back.\n", 200)
                ->header('Content-Type', 'text/plain; charset=utf-8');
        }

        $entryNo = DB::transaction(function () use ($session, $brand, $toAdd) {
            $targetWarehouseId = $session->warehouse_id ? (int) $session->warehouse_id : null;
            $targetStoreTypeId = $session->store_type_id ?: (StoreType::where('store_type_name', 'like', '%finished%')->value('id') ?: 3);

            $lastEntry = StockEntry::where('stock_entry_no', 'REGEXP', '^SE[0-9]+$')
                ->orderByRaw('CAST(SUBSTRING(stock_entry_no, 3) AS UNSIGNED) DESC')
                ->first();
            $nextNumber = $lastEntry ? (int) substr($lastEntry->stock_entry_no, 2) + 1 : 1;
            $nextStockNo = 'SE' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);

            $entry = StockEntry::create([
                'stock_entry_no' => $nextStockNo,
                'stock_date' => now()->toDateString(),
                'entry_type' => 'Finished Goods',
                'warehouse_id' => $targetWarehouseId,
                'store_type_id' => $targetStoreTypeId,
                'reference_document' => $session->session_no,
                'remarks' => "Stock Taking {$session->session_no} Open+Scanned Merge ({$brand->brand_name})",
                'status' => 'Posted',
                'created_by' => auth()->id() ?? 1,
            ]);

            $now = now();
            $insertData = [];
            foreach ($toAdd as $row) {
                $it = $row['item'];
                $insertData[] = [
                    'stock_entry_id' => $entry->id,
                    'stock_type' => 'finished_goods',
                    'art_no' => $it->art_no,
                    'finished_item_code' => $it->finished_item_code,
                    'sku' => $it->sku,
                    'barcode' => $it->sku,
                    'style_id' => $it->style_id,
                    'brand_id' => $session->brand_id,
                    'size' => $it->size,
                    'sleeve_type' => $it->sleeve_type ? ucfirst(strtolower($it->sleeve_type)) : null,
                    'store_location_id' => $row['loc_id'],
                    'warehouse_id' => $targetWarehouseId,
                    'store_type_id' => $targetStoreTypeId,
                    'price' => floatval($it->rate),
                    'qty_in' => $row['qty'],
                    'qty_out' => 0.0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($insertData, 500) as $chunk) {
                DB::table('stock_entry_items')->insert($chunk);
            }

            return $nextStockNo;
        });

        return response(
            "DONE: {$brandCode} ({$session->session_no} - {$brand->brand_name}) -> Entry {$entryNo} | Rows: " . count($toAdd) . " | Added Qty: +{$totalAddQty}\n",
            200
        )->header('Content-Type', 'text/plain; charset=utf-8');
    }

    public function finalize(Request $request, $id)
    {
        $this->authorizeAccess();
        $mergeOpen = $request->boolean('merge_open', true);

        $res = DB::transaction(function () use ($id, $mergeOpen) {
            $session = StockTakingSession::with(['brand', 'storeType', 'warehouse', 'starter', 'completer'])->lockForUpdate()->find($id);
            if (!$session) {
                return ['missing' => true];
            }
            if ($session->status !== 'In Progress') {
                return ['already_finalized' => true, 'session' => $session];
            }

            self::syncSessionOpenStockItems($session);
            $state = self::computeSessionItemsState($session, $mergeOpen);
            $rows = $state['rows'];

            $adjustmentItems = [];
            foreach ($rows as $entry) {
                $item = $entry['model'];
                $calc = $entry['calc'];
                $ex = floatval($calc['excess_qty']);
                $sh = floatval($calc['shortage_qty']);
                $scanned = floatval($calc['scanned_qty'] ?? $item->scanned_qty);

                $oldBarcode = $item->sku;

                $masterBarcode = self::resolveMasterBarcode($item->art_no, $item->size, $item->sleeve_type, (int) $session->brand_id);
                if ($masterBarcode && $oldBarcode !== $masterBarcode) {
                    StockEntryItem::where('sku', $oldBarcode)
                        ->where('brand_id', (int) $session->brand_id)
                        ->update([
                            'sku' => $masterBarcode,
                            'barcode' => $masterBarcode,
                        ]);

                    StockTakingScanLog::where('session_id', $session->id)->where('resolved_sku', $oldBarcode)->update(['resolved_sku' => $masterBarcode]);

                    $existingMasterRow = StockTakingItem::where('session_id', $session->id)->where('sku', $masterBarcode)->where('id', '!=', $item->id)->first();

                    if ($existingMasterRow) {
                        $item->scanned_qty += floatval($existingMasterRow->scanned_qty);
                        $item->system_qty += floatval($existingMasterRow->system_qty);
                        $existingMasterRow->delete();
                    }

                    $item->sku = $masterBarcode;
                }

                if (Schema::hasColumn('stock_taking_items', 'excess_qty')) {
                    $item->excess_qty = $ex;
                }
                if (Schema::hasColumn('stock_taking_items', 'shortage_qty')) {
                    $item->shortage_qty = $sh;
                }
                $item->save();

                $targetBarcode = $masterBarcode ?: $item->sku;

                if ($ex > 0.0001 || $sh > 0.0001) {
                    $adjustmentItems[] = [
                        'item' => $item,
                        'sku' => $targetBarcode,
                        'qty_in' => $ex > 0 ? $ex : 0,
                        'qty_out' => $sh > 0 ? $sh : 0,
                        'excess_qty' => $ex,
                        'shortage_qty' => $sh,
                    ];
                }
            }

            $consolidated = [];
            foreach ($adjustmentItems as $adj) {
                $sku = $adj['sku'];
                $it = $adj['item'];
                $locId = $it->store_location_id ?: $it->system_store_location_id;
                $key = "{$sku}_{$locId}";

                if (!isset($consolidated[$key])) {
                    $consolidated[$key] = [
                        'item' => $it,
                        'sku' => $sku,
                        'store_location_id' => $locId,
                        'qty_in' => floatval($adj['qty_in']),
                        'qty_out' => floatval($adj['qty_out']),
                        'excess_qty' => floatval($adj['excess_qty']),
                        'shortage_qty' => floatval($adj['shortage_qty']),
                    ];
                } else {
                    $consolidated[$key]['qty_in'] += floatval($adj['qty_in']);
                    $consolidated[$key]['qty_out'] += floatval($adj['qty_out']);
                    $consolidated[$key]['excess_qty'] += floatval($adj['excess_qty']);
                    $consolidated[$key]['shortage_qty'] += floatval($adj['shortage_qty']);
                }
            }

            $targetWarehouseId = $session->warehouse_id ? (int) $session->warehouse_id : null;
            $targetStoreTypeId = $session->store_type_id ?: (StoreType::where('store_type_name', 'like', '%finished%')->value('id') ?: (StoreType::value('id') ?: 1));

            $liveBalanceMap = [];
            $liveLocBalanceMap = [];
            if (!empty($consolidated) && $session->brand_id) {
                $effSql = self::effectiveSkuSql();
                $balSub = self::baseFgQuery($targetWarehouseId, $targetStoreTypeId)
                    ->where('sei.brand_id', (int) $session->brand_id)
                    ->select(
                        DB::raw("{$effSql} as effective_sku"),
                        DB::raw("COALESCE(sei.art_no, '') as art_no"),
                        DB::raw("COALESCE(sei.size, '') as size"),
                        DB::raw("COALESCE(sei.sleeve_type, '') as sleeve_type"),
                        DB::raw("COALESCE(sei.store_location_id, 0) as store_location_id"),
                        DB::raw('(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) as net_delta')
                    );

                $balRows = DB::query()
                    ->fromSub($balSub, 'b')
                    ->select('b.effective_sku', 'b.art_no', 'b.size', 'b.sleeve_type', 'b.store_location_id', DB::raw('SUM(b.net_delta) as net_qty'))
                    ->groupBy('b.effective_sku', 'b.art_no', 'b.size', 'b.sleeve_type', 'b.store_location_id')
                    ->get();

                foreach ($balRows as $br) {
                    $rawSl = strtoupper(trim((string) ($br->sleeve_type ?? '')));
                    $normSl = $br->sleeve_type ?: null;
                    if ($rawSl === 'F/S' || $rawSl === 'FULL' || $rawSl === 'FULL SLEEVE') {
                        $normSl = 'Full';
                    } elseif ($rawSl === 'H/S' || $rawSl === 'HALF' || $rawSl === 'HALF SLEEVE') {
                        $normSl = 'Half';
                    }
                    $mSku = self::resolveMasterBarcode($br->art_no, $br->size, $normSl, (int) $session->brand_id) ?: (string) $br->effective_sku;
                    $netQty = floatval($br->net_qty);
                    $locKey = (int) $br->store_location_id;
                    $liveBalanceMap[$mSku] = ($liveBalanceMap[$mSku] ?? 0.0) + $netQty;
                    $liveLocBalanceMap[$mSku][$locKey] = ($liveLocBalanceMap[$mSku][$locKey] ?? 0.0) + $netQty;
                }
            }

            $finalAdjustments = [];
            foreach ($consolidated as $cAdj) {
                $net = $cAdj['qty_in'] - $cAdj['qty_out'];
                if ($net > 0.0001) {
                    $cAdj['qty_in'] = round($net, 2);
                    $cAdj['qty_out'] = 0.0;
                    $cAdj['excess_qty'] = round($net, 2);
                    $cAdj['shortage_qty'] = 0.0;
                    $finalAdjustments[] = $cAdj;
                } elseif ($net < -0.0001) {
                    $skuKey = (string) $cAdj['sku'];
                    $avail = max(0.0, floatval($liveBalanceMap[$skuKey] ?? 0.0));
                    $remainingToDeduct = min(round(abs($net), 2), round($avail, 2));
                    if ($remainingToDeduct > 0.0001) {
                        $liveBalanceMap[$skuKey] = max(0.0, $avail - $remainingToDeduct);
                        $scannedLocId = (int) ($cAdj['store_location_id'] ?? 0);

                        // Deduct from other/old locations first so the scanned location keeps its physical count
                        if (!empty($liveLocBalanceMap[$skuKey])) {
                            foreach ($liveLocBalanceMap[$skuKey] as $otherLocId => $locAvail) {
                                if ((int) $otherLocId === $scannedLocId || $locAvail <= 0.0001) {
                                    continue;
                                }
                                if ($remainingToDeduct <= 0.0001) {
                                    break;
                                }
                                $take = min($remainingToDeduct, round($locAvail, 2));
                                if ($take > 0.0001) {
                                    $liveLocBalanceMap[$skuKey][$otherLocId] = max(0.0, $locAvail - $take);
                                    $remainingToDeduct = round($remainingToDeduct - $take, 2);
                                    $locAdj = $cAdj;
                                    $locAdj['store_location_id'] = (int) $otherLocId > 0 ? (int) $otherLocId : null;
                                    $locAdj['qty_in'] = 0.0;
                                    $locAdj['qty_out'] = $take;
                                    $locAdj['excess_qty'] = 0.0;
                                    $locAdj['shortage_qty'] = $take;
                                    $finalAdjustments[] = $locAdj;
                                }
                            }
                        }

                        // Any remaining shortage is deducted from the scanned location itself
                        if ($remainingToDeduct > 0.0001) {
                            $cAdj['qty_in'] = 0.0;
                            $cAdj['qty_out'] = $remainingToDeduct;
                            $cAdj['excess_qty'] = 0.0;
                            $cAdj['shortage_qty'] = $remainingToDeduct;
                            $finalAdjustments[] = $cAdj;
                        }
                    }
                }
            }

            $adjustmentEntry = null;
            if (!empty($finalAdjustments)) {
                $lastEntry = StockEntry::where('stock_entry_no', 'REGEXP', '^SE[0-9]+$')->orderByRaw('CAST(SUBSTRING(stock_entry_no, 3) AS UNSIGNED) DESC')->first();
                $nextNumber = $lastEntry ? (int) substr($lastEntry->stock_entry_no, 2) + 1 : 1;
                $nextStockNo = 'SE' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);

                $targetWarehouseId = $session->warehouse_id ? (int) $session->warehouse_id : null;
                $targetStoreTypeId = $session->store_type_id ?: (StoreType::where('store_type_name', 'like', '%finished%')->value('id') ?: (StoreType::value('id') ?: 1));

                $adjustmentEntry = StockEntry::create([
                    'stock_entry_no' => $nextStockNo,
                    'stock_date' => now()->toDateString(),
                    'entry_type' => 'Finished Goods',
                    'warehouse_id' => $targetWarehouseId,
                    'store_type_id' => $targetStoreTypeId,
                    'reference_document' => $session->session_no,
                    'remarks' => "Stock Taking {$session->session_no} Reconciliation Adjustment ({$session->brand?->brand_name})",
                    'status' => 'Posted',
                    'created_by' => auth()->id(),
                ]);

                $hasSeiExcess = Schema::hasColumn('stock_entry_items', 'excess_qty');
                $hasSeiShortage = Schema::hasColumn('stock_entry_items', 'shortage_qty');

                foreach ($finalAdjustments as $adj) {
                    $it = $adj['item'];
                    $locId = $adj['store_location_id'];

                    $finishedCode = $it->finished_item_code;
                    if (empty($finishedCode)) {
                        $finishedCode = OpenStockEntryLog::where('art_no', $it->art_no)
                            ->whereNotNull('product_name')
                            ->value('product_name')
                            ?: (StockTakingItem::where('session_id', $session->id)
                                ->where('art_no', $it->art_no)
                                ->whereNotNull('finished_item_code')
                                ->value('finished_item_code')
                            ?: StockEntryItem::where('art_no', $it->art_no)
                                ->whereNotNull('finished_item_code')
                                ->value('finished_item_code'));
                    }

                    $seiData = [
                        'stock_entry_id' => $adjustmentEntry->id,
                        'stock_type' => 'finished_goods',
                        'art_no' => $it->art_no,
                        'finished_item_code' => $finishedCode,
                        'sku' => $adj['sku'],
                        'barcode' => $adj['sku'],
                        'style_id' => $it->style_id,
                        'brand_id' => $session->brand_id,
                        'size' => $it->size,
                        'sleeve_type' => $it->sleeve_type ? ucfirst(strtolower($it->sleeve_type)) : null,
                        'store_location_id' => $locId,
                        'warehouse_id' => $targetWarehouseId,
                        'store_type_id' => $targetStoreTypeId,
                        'price' => floatval($it->rate),
                        'qty_in' => $adj['qty_in'],
                        'qty_out' => $adj['qty_out'],
                    ];
                    if ($hasSeiExcess) {
                        $seiData['excess_qty'] = $adj['excess_qty'];
                    }
                    if ($hasSeiShortage) {
                        $seiData['shortage_qty'] = $adj['shortage_qty'];
                    }

                    StockEntryItem::create($seiData);
                }
            }

            // Sync store_location_id on active StockEntryItem rows for all scanned items
            // (including exact-matched items where excess_qty = 0 and shortage_qty = 0).
            // When an item was scanned across multiple store locations in stock_taking_scan_logs,
            // post a balanced location-split StockEntry (qty_out from old locations, qty_in per scanned location)
            // instead of overwriting all rows to a single location.
            $defaultFgStoreId = StoreType::whereNull('deleted_at')->where('store_type_name', 'like', '%FINISHED GOODS%')->value('id') ?? 3;
            $scanLocBreakdown = StockTakingScanLog::where('session_id', $session->id)
                ->whereNotNull('store_location_id')
                ->whereIn('scan_status', ['matched', 'excess'])
                ->select('stock_taking_item_id', 'store_location_id', DB::raw('SUM(qty) as loc_qty'))
                ->groupBy('stock_taking_item_id', 'store_location_id')
                ->get()
                ->groupBy('stock_taking_item_id');

            $openLocsBySku = [];
            if ($mergeOpen && Schema::hasTable('open_stock_entry_logs')) {
                $olq = OpenStockEntryLog::where('brand_id', (int) $session->brand_id)
                    ->whereNotNull('store_location_id');
                if ($targetWarehouseId) {
                    $olq->where('warehouse_id', $targetWarehouseId);
                }
                if ($session->store_type_id) {
                    $olq->where('store_type_id', (int) $session->store_type_id);
                }
                foreach ($olq->get(['sku', 'art_no', 'size', 'sleeve_type', 'store_location_id', 'qty']) as $ol) {
                    $q = floatval($ol->qty);
                    if ($q <= 0.0001) continue;
                    $mSku = self::resolveMasterBarcode($ol->art_no, $ol->size, $ol->sleeve_type, (int) $session->brand_id) ?: (string) $ol->sku;
                    $lid = (int) $ol->store_location_id;
                    $openLocsBySku[$mSku][$lid] = ($openLocsBySku[$mSku][$lid] ?? 0.0) + $q;
                }
            }

            $locationSplitRows = [];

            foreach ($rows as $entry) {
                $item = $entry['model'];
                $calc = $entry['calc'];
                $scanned = floatval($calc['scanned_qty'] ?? $item->scanned_qty);
                $scannedLocId = $item->store_location_id ? (int) $item->store_location_id : null;
                $targetBarcode = $item->sku;

                if ($scanned <= 0.0001 || empty($targetBarcode)) {
                    continue;
                }

                $combinedLocMap = [];
                foreach (($scanLocBreakdown->get($item->id) ?? collect()) as $r) {
                    $q = floatval($r->loc_qty);
                    if ($q > 0.0001) {
                        $lid = (int) $r->store_location_id;
                        $combinedLocMap[$lid] = ($combinedLocMap[$lid] ?? 0.0) + $q;
                    }
                }
                if ($mergeOpen && !empty($openLocsBySku[$targetBarcode])) {
                    foreach ($openLocsBySku[$targetBarcode] as $lid => $q) {
                        $combinedLocMap[$lid] = ($combinedLocMap[$lid] ?? 0.0) + $q;
                    }
                }

                $itemLocs = collect();
                foreach ($combinedLocMap as $lid => $q) {
                    $itemLocs->push((object) ['store_location_id' => $lid, 'loc_qty' => $q]);
                }

                if ($itemLocs->count() > 1) {
                    $liveLocQuery = DB::table('stock_entry_items')
                        ->whereNull('deleted_at')
                        ->where('stock_type', 'finished_goods')
                        ->where(function ($q) use ($targetBarcode) {
                            $q->where('sku', $targetBarcode)
                              ->orWhere('barcode', $targetBarcode);
                        });

                    if ($session->brand_id) {
                        $liveLocQuery->where('brand_id', (int) $session->brand_id);
                    }
                    if ($targetWarehouseId) {
                        $liveLocQuery->where('warehouse_id', $targetWarehouseId);
                    }
                    if ((int) $targetStoreTypeId === (int) $defaultFgStoreId) {
                        $liveLocQuery->where(function ($q) use ($targetStoreTypeId) {
                            $q->where('store_type_id', $targetStoreTypeId)
                              ->orWhereNull('store_type_id');
                        });
                    } else {
                        $liveLocQuery->where('store_type_id', $targetStoreTypeId);
                    }

                    $liveByLoc = $liveLocQuery
                        ->select('store_location_id', DB::raw('SUM(COALESCE(qty_in, 0) - COALESCE(qty_out, 0)) as loc_net_qty'))
                        ->groupBy('store_location_id')
                        ->get();

                    $liveNetByLoc = [];
                    $liveTotal = 0.0;
                    foreach ($liveByLoc as $r) {
                        $net = round(floatval($r->loc_net_qty), 2);
                        if (abs($net) <= 0.0001) {
                            continue;
                        }
                        $locKey = $r->store_location_id ? (int) $r->store_location_id : 0;
                        $liveNetByLoc[$locKey] = round(($liveNetByLoc[$locKey] ?? 0.0) + $net, 2);
                        $liveTotal = round($liveTotal + $net, 2);
                    }

                    if ($liveTotal > 0.0001) {
                        $weightsByLoc = [];
                        foreach ($itemLocs as $locRow) {
                            $lid = (int) $locRow->store_location_id;
                            $weightsByLoc[$lid] = ($weightsByLoc[$lid] ?? 0.0) + floatval($locRow->loc_qty);
                        }
                        $allocated = self::allocateWholeUnitsProportionally($liveTotal, $weightsByLoc);

                        $allLocKeys = array_unique(array_merge(array_keys($liveNetByLoc), array_keys($allocated)));
                        foreach ($allLocKeys as $locKey) {
                            $current = round($liveNetByLoc[$locKey] ?? 0.0, 2);
                            $target = round($allocated[$locKey] ?? 0.0, 2);
                            $delta = round($target - $current, 2);

                            if (abs($delta) <= 0.0001) {
                                continue;
                            }

                            $locationSplitRows[] = [
                                'item' => $item,
                                'sku' => $targetBarcode,
                                'store_location_id' => $locKey > 0 ? (int) $locKey : null,
                                'qty_in' => $delta > 0 ? $delta : 0.0,
                                'qty_out' => $delta < 0 ? abs($delta) : 0.0,
                            ];
                        }
                    }
                    continue;
                }

                if (!$scannedLocId) {
                    continue;
                }

                $locUpdateQuery = StockEntryItem::whereNull('deleted_at')
                    ->where('stock_type', 'finished_goods')
                    ->whereRaw('(COALESCE(qty_in, 0) - COALESCE(qty_out, 0)) > 0.0001')
                    ->where(function ($q) use ($targetBarcode) {
                        $q->where('sku', $targetBarcode)
                          ->orWhere('barcode', $targetBarcode);
                    })
                    ->where(function ($q) use ($scannedLocId) {
                        $q->whereNull('store_location_id')
                          ->orWhere('store_location_id', '!=', $scannedLocId);
                    });

                if ($session->brand_id) {
                    $locUpdateQuery->where('brand_id', (int) $session->brand_id);
                }
                if ($targetWarehouseId) {
                    $locUpdateQuery->where('warehouse_id', $targetWarehouseId);
                }
                if ((int) $targetStoreTypeId === (int) $defaultFgStoreId) {
                    $locUpdateQuery->where(function ($q) use ($targetStoreTypeId) {
                        $q->where('store_type_id', $targetStoreTypeId)
                          ->orWhereNull('store_type_id');
                    });
                } else {
                    $locUpdateQuery->where('store_type_id', $targetStoreTypeId);
                }

                $locUpdateQuery->update(['store_location_id' => $scannedLocId]);
            }

            if (!empty($locationSplitRows)) {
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
                    'created_by' => auth()->id(),
                ]);

                foreach ($locationSplitRows as $sr) {
                    $it = $sr['item'];
                    StockEntryItem::create([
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
                    ]);
                }
            }

            $session->status = 'Completed';
            $session->completed_by = auth()->id();
            $session->completed_at = now();
            $session->save();

            if ($session->brand_id) {
                $staleQuery = StockTakingSession::where('id', '!=', $session->id)
                    ->where('brand_id', (int) $session->brand_id)
                    ->where('status', 'In Progress')
                    ->where(function ($q) {
                        $q->whereNull('total_scanned_qty')
                          ->orWhere('total_scanned_qty', '<=', 0);
                    });

                if ($session->store_type_id) {
                    $staleQuery->where('store_type_id', (int) $session->store_type_id);
                }

                $staleIds = $staleQuery->pluck('id')->all();
                if (!empty($staleIds)) {
                    StockTakingScanLog::whereIn('session_id', $staleIds)->delete();
                    StockTakingItem::whereIn('session_id', $staleIds)->delete();
                    StockTakingSession::whereIn('id', $staleIds)->forceDelete();
                }
            }

            $session->load(['brand', 'storeType', 'warehouse', 'starter', 'completer']);

            return [
                'success' => true,
                'session' => $session,
                'adjustment_entry_no' => $adjustmentEntry?->stock_entry_no,
                'discrepancy_count' => count($finalAdjustments),
            ];
        });

        if (!empty($res['missing'])) {
            return response()->json([
                'success' => false,
                'session_expired' => true,
                'message' => 'Stock taking session not found.',
            ], 404);
        }

        $session = $res['session'];
        $alreadyFinalized = !empty($res['already_finalized']);
        $adjustmentEntryNo = $res['adjustment_entry_no'] ?? null;
        $discCount = $res['discrepancy_count'] ?? 0;

        if ($alreadyFinalized) {
            $msg = "Stock taking session {$session->session_no} is already finalized.";
        } elseif ($adjustmentEntryNo) {
            $msg = "Stock taking session {$session->session_no} has been finalized. Adjustment Stock Entry {$adjustmentEntryNo} created with {$discCount} discrepancy items (Stock ledger updated).";
        } else {
            $msg = "Stock taking session {$session->session_no} has been finalized. Perfect match! No discrepancies found.";
        }

        if (!$alreadyFinalized) {
            \App\Models\Log::create([
                'user_id' => auth()->id(),
                'action_type' => 'finalize',
                'module' => 'fg_stock_taking',
                'table_name' => 'stock_taking_sessions',
                'record_id' => $session->id,
                'old_values' => json_encode(['status' => 'In Progress']),
                'new_values' => json_encode([
                    'status' => $session->status,
                    'session_no' => $session->session_no,
                    'adjustment_entry_no' => $adjustmentEntryNo,
                    'discrepancy_count' => $discCount,
                ]),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'description' => $msg,
                'created_at' => now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'already_finalized' => $alreadyFinalized,
            'adjustment_entry_no' => $adjustmentEntryNo,
            'message' => $msg,
            'session' => $this->formatSessionMeta($session),
            'stats' => $this->buildSummaryStats($session),
        ]);
    }

    public function resetSession(Request $request, $id)
    {
        $this->authorizeAccess();

        $old = StockTakingSession::findOrFail($id);
        $brandId = (int) $old->brand_id;
        $warehouseId = $old->warehouse_id ? (int) $old->warehouse_id : null;
        $storeTypeId = $old->store_type_id ? (int) $old->store_type_id : null;

        DB::transaction(function () use ($old) {
            StockTakingScanLog::where('session_id', $old->id)->delete();
            StockTakingItem::where('session_id', $old->id)->delete();
            $old->forceDelete();
        });

        $fresh = $this->createBrandSessionSnapshot($brandId, $warehouseId, $storeTypeId);
        if (!$fresh) {
            return response()->json(['success' => false, 'message' => 'No positive stock found for this brand.'], 404);
        }

        return response()->json([
            'success' => true,
            'session_id' => $fresh->id,
            'session_no' => $fresh->session_no,
            'stats' => $this->buildSummaryStats($fresh),
            'message' => 'Count cleared and reloaded with latest live FG stock.',
        ]);
    }

    public function deleteSession($id)
    {
        $this->authorizeAccess();

        $session = StockTakingSession::findOrFail($id);

        if ($session->status !== 'In Progress') {
            return response()->json([
                'success' => false,
                'message' => 'Only In Progress sessions can be deleted.'
            ], 422);
        }

        $sessionNo = $session->session_no;
        $session->delete();

        return response()->json([
            'success' => true,
            'message' => "Session {$sessionNo} has been soft deleted successfully."
        ]);
    }

    public function searchItems(Request $request)
    {
        $this->authorizeAccess();

        $q = trim((string) $request->input('q', ''));
        if ($q === '') {
            return response()->json(['success' => true, 'items' => []]);
        }

        $escaped = addcslashes($q, '%_\\');
        $like = "%{$escaped}%";
        $prefix = "{$escaped}%";
        $normQ = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $q));

        $sessionId = $request->filled('session_id') ? (int) $request->input('session_id') : null;
        $brandId = $request->filled('brand_id') ? (int) $request->input('brand_id') : null;
        $storeTypeId = $request->filled('store_type_id') ? (int) $request->input('store_type_id') : null;
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;

        $norm13 = null;
        if (preg_match('/^BC([0-9]{4,5})0([1-9][0-9])([0-9]{4})$/', $normQ, $nm13)) {
            $norm13 = 'BC' . $nm13[1] . $nm13[2] . $nm13[3];
        }

        if ($sessionId) {
            $session = StockTakingSession::with('brand')->find($sessionId);
            if ($session) {
                $aliasSkus = [];
                if ($norm13) {
                    $aliasSkus[] = $norm13;
                }
                if (Schema::hasTable('barcode_aliases')) {
                    $aliasSkus = array_merge($aliasSkus, DB::table('barcode_aliases')
                        ->where('old_barcode', 'like', $like)
                        ->pluck('new_barcode')
                        ->toArray());
                }
                $seiMatches = DB::table('stock_entry_items')
                    ->where(function($sq) use ($like) {
                        $sq->where('sku', 'like', $like)->orWhere('barcode', 'like', $like);
                    })
                    ->whereNull('deleted_at')
                    ->select('art_no', 'size', 'sleeve_type', 'brand_id')
                    ->distinct()
                    ->limit(5)
                    ->get();

                foreach ($seiMatches as $sm) {
                    $mSku = self::resolveMasterBarcode($sm->art_no, (string)$sm->size, $sm->sleeve_type, (int)($sm->brand_id ?: $session->brand_id));
                    if ($mSku) {
                        $aliasSkus[] = $mSku;
                    }
                }
                $aliasSkus = array_values(array_unique(array_filter($aliasSkus)));

                $sessionItems = StockTakingItem::with('storeLocation')
                    ->where('session_id', $session->id)
                    ->where(function ($sub) use ($like, $normQ, $aliasSkus) {
                        $sub->where('sku', 'like', $like)
                            ->orWhere('art_no', 'like', $like)
                            ->orWhere('style_name', 'like', $like)
                            ->orWhere('finished_item_code', 'like', $like)
                            ->orWhere('size', 'like', $like);
                        if (!empty($aliasSkus)) {
                            $sub->orWhereIn('sku', $aliasSkus);
                        }
                        if (strlen($normQ) >= 2) {
                            $sub->orWhereRaw("REPLACE(REPLACE(UPPER(art_no), ' ', ''), '-', '') LIKE ?", ["%{$normQ}%"]);
                        }
                    })
                    ->orderByRaw(
                        'CASE WHEN sku LIKE ? THEN 0 WHEN art_no LIKE ? THEN 1 ELSE 2 END',
                        [$prefix, $prefix]
                    )
                    ->orderBy('art_no')
                    ->orderBy('size')
                    ->orderBy('sku')
                    ->limit(15)
                    ->get();

                if ($sessionItems->isNotEmpty()) {
                    $movementMap = self::getSessionMovementMap($session);
                    $openStockMap = self::getSessionOpenStockMap($session);
                    $brandName = $session->brand?->brand_name ?? '-';
                    $items = $sessionItems->map(function ($it) use ($movementMap, $openStockMap, $brandName, $session) {
                        $mv = floatval($movementMap[$it->sku] ?? 0);
                        $openQty = self::lookupOpenStockQty($openStockMap, $it->art_no, $it->sku, $it->size, $it->sleeve_type, (int) $session->brand_id);
                        $calc = self::classifyItemQuantities(floatval($it->system_qty), $mv, floatval($it->scanned_qty), floatval($it->rate), $openQty);
                        $cleanSku = preg_replace('/^BC([0-9]{4})0([1-9][0-9])([0-9]{4})$/', 'BC$1$2$3', $it->sku);
                        return [
                            'sku' => $cleanSku,
                            'art_no' => preg_replace('/^([A-Za-z]+)-(\d)/', '$1$2', (string) ($it->art_no ?: '-')),
                            'style_name' => $it->style_name ?: '-',
                            'finished_item_code' => $it->finished_item_code,
                            'item_name' => $it->finished_item_code ?: ($it->style_name ?: '-'),
                            'size' => $it->size ?: '-',
                            'sleeve_type' => $it->sleeve_type ?: '-',
                            'brand_name' => $brandName,
                            'system_qty' => $calc['system_qty'],
                            'open_qty' => $calc['open_qty'],
                            'scanned_qty' => $calc['scanned_qty'],
                            'remaining_qty' => $calc['remaining_qty'],
                            'status' => $calc['status'],
                            'store_location' => $it->storeLocation?->store_location,
                            'in_session' => true,
                        ];
                    })->values();

                    $sessionSkus = $sessionItems->pluck('sku')->map(fn($s) => strtoupper(trim((string)$s)))->all();

                    $extraRawRows = self::baseFgQuery($session->warehouse_id, $session->store_type_id)
                        ->leftJoin('brands as b', 'b.id', '=', 'sei.brand_id')
                        ->leftJoin('styles as st', 'st.id', '=', 'sei.style_id')
                        ->where('sei.brand_id', $session->brand_id)
                        ->whereNotNull('sei.sku')
                        ->where('sei.sku', '!=', '')
                        ->where(function ($sub) use ($like) {
                            $sub->where('sei.sku', 'like', $like)
                                ->orWhere('sei.art_no', 'like', $like)
                                ->orWhere('sei.finished_item_code', 'like', $like);
                        })
                        ->select(
                            'sei.sku',
                            DB::raw('MAX(sei.art_no) as art_no'),
                            DB::raw('MAX(st.style_name) as style_name'),
                            DB::raw('MAX(sei.finished_item_code) as finished_item_code'),
                            DB::raw('MAX(sei.size) as size'),
                            DB::raw('MAX(sei.sleeve_type) as sleeve_type'),
                            DB::raw('MAX(b.brand_name) as brand_name'),
                            DB::raw('SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) as net_qty')
                        )
                        ->groupBy('sei.sku')
                        ->limit(50)
                        ->get();

                    $mergedExtra = [];
                    foreach ($extraRawRows as $r) {
                        $rawSlv = strtoupper(trim((string) ($r->sleeve_type ?? '')));
                        $normSlv = $r->sleeve_type ?: '';
                        if ($rawSlv === 'F/S' || $rawSlv === 'FULL' || $rawSlv === 'FULL SLEEVE') {
                            $normSlv = 'Full';
                        } elseif ($rawSlv === 'H/S' || $rawSlv === 'HALF' || $rawSlv === 'HALF SLEEVE') {
                            $normSlv = 'Half';
                        }
                        $master = self::resolveMasterBarcode($r->art_no, (string)$r->size, $normSlv, (int)$session->brand_id);
                        $keySku = $master ?: $r->sku;
                        $keyUpper = strtoupper(trim((string)$keySku));

                        if (in_array($keyUpper, $sessionSkus, true)) {
                            continue;
                        }
                        if (!isset($mergedExtra[$keyUpper])) {
                            $mergedExtra[$keyUpper] = [
                                'sku' => $keySku,
                                'art_no' => $r->art_no ?: '-',
                                'style_name' => $r->style_name ?: '-',
                                'finished_item_code' => $r->finished_item_code,
                                'size' => $r->size ?: '-',
                                'sleeve_type' => $normSlv ?: '-',
                                'net_qty' => floatval($r->net_qty ?? 0),
                            ];
                        } else {
                            $mergedExtra[$keyUpper]['net_qty'] += floatval($r->net_qty ?? 0);
                        }
                    }

                    $extraItems = collect(array_values($mergedExtra))
                        ->filter(fn($m) => round($m['net_qty'], 2) > 0.0001)
                        ->take(10)
                        ->map(function ($m) use ($brandName) {
                            $stock = round($m['net_qty'], 2);
                            return [
                                'sku' => $m['sku'],
                                'art_no' => $m['art_no'],
                                'style_name' => $m['style_name'],
                                'finished_item_code' => $m['finished_item_code'],
                                'item_name' => $m['finished_item_code'] ?: ($m['style_name'] ?: '-'),
                                'size' => $m['size'],
                                'sleeve_type' => $m['sleeve_type'],
                                'brand_name' => $brandName,
                                'system_qty' => $stock,
                                'open_qty' => 0,
                                'scanned_qty' => 0,
                                'remaining_qty' => $stock,
                                'status' => 'pending',
                                'store_location' => null,
                            'in_session' => false,
                        ];
                    });

                    $allItems = $items->concat($extraItems)->values();
                    return response()->json(['success' => true, 'mode' => 'session', 'items' => $allItems]);
                }

                $brandId = $session->brand_id;
                $storeTypeId = $session->store_type_id;
                $warehouseId = $session->warehouse_id;
            }
        }

        $query = self::baseFgQuery($warehouseId, $storeTypeId)
            ->leftJoin('brands as b', 'b.id', '=', 'sei.brand_id')
            ->leftJoin('styles as st', 'st.id', '=', 'sei.style_id')
            ->whereNotNull('sei.sku')
            ->where('sei.sku', '!=', '')
            ->where(function ($sub) use ($like) {
                $sub->where('sei.sku', 'like', $like)
                    ->orWhere('sei.art_no', 'like', $like)
                    ->orWhere('sei.finished_item_code', 'like', $like)
                    ->orWhere('st.style_name', 'like', $like);
            });

        if ($brandId) {
            $query->where('sei.brand_id', $brandId);
        }

        $fgRows = $query->select(
                'sei.sku',
                DB::raw('MAX(sei.art_no) as art_no'),
                DB::raw('MAX(st.style_name) as style_name'),
                DB::raw('MAX(sei.finished_item_code) as finished_item_code'),
                DB::raw('MAX(sei.size) as size'),
                DB::raw('MAX(sei.sleeve_type) as sleeve_type'),
                DB::raw('MAX(b.brand_name) as brand_name'),
                DB::raw('SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) as net_qty')
            )
            ->groupBy('sei.sku')
            ->orderByRaw(
                'CASE WHEN sei.sku LIKE ? THEN 0 WHEN MAX(sei.art_no) LIKE ? THEN 1 ELSE 2 END',
                [$prefix, $prefix]
            )
            ->orderBy(DB::raw('MAX(sei.art_no)'))
            ->orderBy(DB::raw('MAX(sei.size)'))
            ->limit(15)
            ->get();

        $items = $fgRows->map(fn($r) => [
            'sku' => $r->sku,
            'art_no' => $r->art_no ?: '-',
            'style_name' => $r->style_name ?: '-',
            'finished_item_code' => $r->finished_item_code ?: null,
            'item_name' => $r->finished_item_code ?: ($r->style_name ?: '-'),
            'size' => $r->size ?: '-',
            'sleeve_type' => $r->sleeve_type ?: '-',
            'brand_name' => $r->brand_name ?: '-',
            'system_qty' => round(max(0, floatval($r->net_qty)), 2),
            'scanned_qty' => 0.0,
            'remaining_qty' => round(max(0, floatval($r->net_qty)), 2),
            'status' => floatval($r->net_qty) > 0.0001 ? 'pending' : 'zero_stock',
            'store_location' => null,
            'in_session' => false,
        ])->values();

        return response()->json(['success' => true, 'mode' => 'catalog', 'items' => $items]);
    }

    public function quickCheck(Request $request)
    {
        $this->authorizeAccess();

        $rawCode = (string) $request->input('code', '');
        $brandId = $request->filled('brand_id') ? (int) $request->input('brand_id') : null;
        $storeTypeId = $request->filled('store_type_id') ? (int) $request->input('store_type_id') : null;
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;

        if (trim($rawCode) === '') {
            return response()->json(['success' => false, 'status' => 'empty', 'message' => 'Please enter or scan a barcode / SKU.']);
        }

        $result = $this->resolveFgByCode($rawCode, $warehouseId, $brandId, $storeTypeId);
        $wrongBrandWarning = false;

        if (!$result['found'] && $brandId) {
            $fallback = $this->resolveFgByCode($rawCode, $warehouseId, null, $storeTypeId);
            if ($fallback['found']) {
                $result = $fallback;
                $wrongBrandWarning = true;
            }
        }

        if (!$result['found']) {
            return response()->json([
                'success' => false,
                'status' => 'not_found',
                'scanned_code' => $result['parsed']['code'],
                'message' => 'Barcode "' . $result['parsed']['code'] . '" not found in Finished Goods stock.',
            ]);
        }

        $primary = $result['matches'][0];
        $hasPositive = $primary['total_qty'] > 0.0001;

        return response()->json([
            'success' => true,
            'status' => $wrongBrandWarning ? 'wrong_brand' : ($hasPositive ? 'in_stock' : 'zero_stock'),
            'wrong_brand' => $wrongBrandWarning,
            'scanned_code' => $result['parsed']['code'],
            'item' => $primary,
            'other_matches' => array_slice($result['matches'], 1),
        ]);
    }

    public function scan(Request $request, $id)
    {
        $this->authorizeAccess();

        $rawBarcode = (string) $request->input('barcode', '');
        $qty = floatval($request->input('qty', 1));
        if ($qty <= 0) {
            $qty = 1;
        }
        $allowDuplicate = $request->boolean('allow_duplicate', false);
        $requestedLocationId = $request->filled('store_location_id') ? (int) $request->input('store_location_id') : null;
        $targetStoreId = $request->filled('convert_to_store_id') ? (int) $request->input('convert_to_store_id') : null;
        $scannedLocation = $requestedLocationId
            ? StoreLocation::whereNull('deleted_at')->find($requestedLocationId)
            : null;
        $scannedLocationId = $scannedLocation?->id;
        $scannedLocationName = $scannedLocation?->store_location;

        if (trim($rawBarcode) === '') {
            return response()->json(['success' => false, 'scan_status' => 'empty', 'message' => 'Please enter or scan a barcode / SKU.'], 422);
        }

        $parsed = $this->parseCodePayload($rawBarcode);
        $candidateCode = $parsed['code'];

        // Normalize rogue 13/14-digit barcode with extra 0 in design (e.g. BC60010113801 -> BC6001113801, BC401130123602 -> BC40113123602)
        if (preg_match('/^BC([0-9]{4,5})0([1-9][0-9])([0-9]{4})$/', $candidateCode, $nm13)) {
            $candidateCode = 'BC' . $nm13[1] . $nm13[2] . $nm13[3];
        }

        $result = DB::transaction(function () use ($id, $parsed, $candidateCode, $rawBarcode, $qty, $allowDuplicate, $scannedLocationId, $scannedLocationName, $targetStoreId) {
            $session = StockTakingSession::with(['brand', 'warehouse', 'starter', 'completer'])->lockForUpdate()->find($id);
            if (!$session) {
                return ['session_expired' => true];
            }

            if ($session->status !== 'In Progress') {
                return [
                    'finalized' => true,
                    'session' => $session,
                ];
            }

            $sessionItem = StockTakingItem::where('session_id', $session->id)->where('sku', $candidateCode)->lockForUpdate()->first();

            // 0. Check barcode_aliases first
            if (!$sessionItem && Schema::hasTable('barcode_aliases')) {
                $alias = DB::table('barcode_aliases')->where('old_barcode', $candidateCode)->first();
                if ($alias) {
                    $sessionItem = StockTakingItem::where('session_id', $session->id)->where('sku', $alias->new_barcode)->lockForUpdate()->first();
                    if (!$sessionItem && !empty($alias->art_no) && !empty($alias->size)) {
                        $aliasQuery = StockTakingItem::where('session_id', $session->id)
                            ->where('art_no', $alias->art_no)
                            ->where('size', $alias->size);
                        if (!empty($alias->sleeve_type)) {
                            $slv = strtoupper(trim($alias->sleeve_type));
                            $aliasQuery->where(function($q) use ($slv) {
                                $q->where('sleeve_type', 'like', "%{$slv}%")
                                  ->orWhere('sleeve_type', $slv === 'F/S' || $slv === 'FULL' ? 'Full' : 'Half');
                            });
                        }
                        $sessionItem = $aliasQuery->lockForUpdate()->first();
                    }
                }
            }

            if (!$sessionItem && Schema::hasTable('barcode_masters')) {
                $bm = DB::table('barcode_masters')->where('barcode_no', $candidateCode)->first();
                if ($bm) {
                    $bmSleeve = null;
                    if (!empty($bm->sleeve_type)) {
                        $s = strtoupper(trim((string)$bm->sleeve_type));
                        if ($s === 'FULL' || $s === 'F/S' || str_contains($s, 'FULL') || str_contains($s, 'F/S')) {
                            $bmSleeve = 'Full';
                        } elseif ($s === 'HALF' || $s === 'H/S' || str_contains($s, 'HALF') || str_contains($s, 'H/S')) {
                            $bmSleeve = 'Half';
                        }
                    }

                    $tryQuery = StockTakingItem::where('session_id', $session->id)
                        ->where('art_no', $bm->art_no)
                        ->where('size', $bm->size);

                    if ($bmSleeve) {
                        $tryQuery->where(function($q) use ($bmSleeve) {
                            $q->where('sleeve_type', 'like', "%{$bmSleeve}%")
                              ->orWhere('sleeve_type', $bmSleeve === 'Full' ? 'F/S' : 'H/S')
                              ->orWhere('sleeve_type', $bmSleeve === 'Full' ? 'FULL' : 'HALF');
                        });
                    }

                    $tryItem = $tryQuery->lockForUpdate()->first();
                    if ($tryItem) {
                        if ($tryItem->sku !== $bm->barcode_no) {
                            $conflict = StockTakingItem::where('session_id', $session->id)
                                ->where('sku', $bm->barcode_no)
                                ->where('id', '!=', $tryItem->id)
                                ->first();
                            if ($conflict) {
                                $sessionItem = $conflict;
                            } else {
                                $tryItem->sku = $bm->barcode_no;
                                $tryItem->save();
                                $sessionItem = $tryItem;
                            }
                        } else {
                            $sessionItem = $tryItem;
                        }
                    }
                }
            }

            if (!$sessionItem && !empty($bm) && (empty($bm->brand_id) || (int)$bm->brand_id === (int)$session->brand_id)) {
                $sessionItem = StockTakingItem::create([
                    'session_id' => $session->id,
                    'sku' => $bm->barcode_no,
                    'style_id' => !empty($bm->style_id) ? (int)$bm->style_id : null,
                    'style_name' => $bm->item_name ?: null,
                    'art_no' => $bm->art_no ?: null,
                    'finished_item_code' => $bm->item_code ?: null,
                    'size' => $bm->size ?: null,
                    'sleeve_type' => $bm->sleeve_type ?: null,
                    'system_qty' => 0,
                    'scanned_qty' => 0,
                    'rate' => 0,
                ]);
                $isZeroSystemStockItem = true;
            }

            if ($sessionItem) {
                $masterBarcode = self::resolveMasterBarcode($sessionItem->art_no, $sessionItem->size, $sessionItem->sleeve_type, (int) $session->brand_id);
                if ($masterBarcode && $sessionItem->sku !== $masterBarcode) {
                    $existingMasterRow = StockTakingItem::where('session_id', $session->id)->where('sku', $masterBarcode)->where('id', '!=', $sessionItem->id)->first();
                    if ($existingMasterRow) {
                        $sessionItem = $existingMasterRow;
                    } else {
                        $sessionItem->sku = $masterBarcode;
                        $sessionItem->save();
                    }
                }
            }

            $resolvedInfo = null;
            if (!$sessionItem) {
                $resolvedInfo = $this->resolveFgByCode(
                    $rawBarcode,
                    $session->warehouse_id ? (int) $session->warehouse_id : null,
                    null,
                    $session->store_type_id ? (int) $session->store_type_id : null
                );
                if ($resolvedInfo['found']) {
                    foreach ($resolvedInfo['matches'] as $match) {
                        if ((int) $match['brand_id'] === (int) $session->brand_id) {
                            $masterBarcode = self::resolveMasterBarcode($match['art_no'] ?? null, (string)($match['size'] ?? ''), $match['sleeve_type'] ?? null, (int)$session->brand_id);
                            $tryItem = StockTakingItem::where('session_id', $session->id)
                                ->where(function($q) use ($match, $masterBarcode) {
                                    $q->where('sku', $match['sku']);
                                    if (!empty($masterBarcode)) {
                                        $q->orWhere('sku', $masterBarcode);
                                    }
                                })
                                ->lockForUpdate()
                                ->first();

                            if (!$tryItem && !empty($match['art_no']) && !empty($match['size'])) {
                                $tryQuery = StockTakingItem::where('session_id', $session->id)
                                    ->where('art_no', $match['art_no'])
                                    ->where('size', $match['size']);
                                if (!empty($match['sleeve_type'])) {
                                    $slv = strtoupper(trim($match['sleeve_type']));
                                    $tryQuery->where(function($q) use ($slv) {
                                        $q->where('sleeve_type', 'like', "%{$slv}%")
                                          ->orWhere('sleeve_type', $slv === 'F/S' || $slv === 'FULL' ? 'Full' : 'Half');
                                    });
                                }
                                $tryItem = $tryQuery->lockForUpdate()->first();
                            }

                            if ($tryItem) {
                                $sessionItem = $tryItem;
                                break;
                            }
                        }
                    }
                }
            }

            $isZeroSystemStockItem = false;

            if (!$sessionItem) {
                if (!$resolvedInfo || !$resolvedInfo['found']) {
                    $resolvedInfo = $this->resolveFgByCode($rawBarcode, null);
                }

                if ($resolvedInfo['found']) {
                    $sameBrandMatch = null;
                    foreach ($resolvedInfo['matches'] as $m) {
                        if ((int) ($m['brand_id'] ?? 0) === (int) $session->brand_id) {
                            $sameBrandMatch = $m;
                            break;
                        }
                    }

                    if ($sameBrandMatch) {
                        $masterBarcode = self::resolveMasterBarcode($sameBrandMatch['art_no'] ?? null, (string)($sameBrandMatch['size'] ?? ''), $sameBrandMatch['sleeve_type'] ?? null, (int)$session->brand_id);
                        $sessionItem = StockTakingItem::where('session_id', $session->id)
                            ->where(function($q) use ($sameBrandMatch, $masterBarcode) {
                                $q->where('sku', $sameBrandMatch['sku']);
                                if (!empty($masterBarcode)) {
                                    $q->orWhere('sku', $masterBarcode);
                                }
                            })
                            ->lockForUpdate()
                            ->first();

                        if (!$sessionItem && !empty($sameBrandMatch['art_no']) && !empty($sameBrandMatch['size'])) {
                            $sameBrandQuery = StockTakingItem::where('session_id', $session->id)
                                ->where('art_no', $sameBrandMatch['art_no'])
                                ->where('size', $sameBrandMatch['size']);
                            if (!empty($sameBrandMatch['sleeve_type'])) {
                                $slv = strtoupper(trim($sameBrandMatch['sleeve_type']));
                                $sameBrandQuery->where(function($q) use ($slv) {
                                    $q->where('sleeve_type', 'like', "%{$slv}%")
                                      ->orWhere('sleeve_type', $slv === 'F/S' || $slv === 'FULL' ? 'Full' : 'Half');
                                });
                            }
                            $sessionItem = $sameBrandQuery->lockForUpdate()->first();
                        }

                        if (!$sessionItem) {
                            $targetSku = $masterBarcode ?: $sameBrandMatch['sku'];
                            $sessionItem = StockTakingItem::create([
                                'session_id' => $session->id,
                                'sku' => $targetSku,
                                'style_id' => !empty($sameBrandMatch['style_id']) ? (int) $sameBrandMatch['style_id'] : null,
                                'style_name' => $sameBrandMatch['style_name'] ?: null,
                                'art_no' => $sameBrandMatch['art_no'] ?: null,
                                'finished_item_code' => $sameBrandMatch['finished_item_code'] ?: null,
                                'size' => $sameBrandMatch['size'] ?: null,
                                'sleeve_type' => $sameBrandMatch['sleeve_type'] ?: null,
                                'system_qty' => 0,
                                'scanned_qty' => 0,
                                'rate' => round(floatval($sameBrandMatch['rate'] ?? 0), 2),
                            ]);
                        }
                        $isZeroSystemStockItem = floatval($sessionItem->system_qty) <= 0.0001;
                    } else {
                        $match = $resolvedInfo['matches'][0];
                        $brandName = $match['brand_name'] ?? 'Another Brand';
                        $scanStatus = 'wrong_brand';
                        $message = "WRONG BRAND: {$match['sku']} belongs to {$brandName} (Filter: {$session->brand?->brand_name})";

                        $log = StockTakingScanLog::create([
                            'session_id' => $session->id,
                            'stock_taking_item_id' => null,
                            'store_location_id' => $scannedLocationId,
                            'raw_code' => $parsed['raw'],
                            'resolved_sku' => $match['sku'],
                            'detected_brand_id' => $match['brand_id'],
                            'detected_brand_name' => $match['brand_name'],
                            'art_no' => $match['art_no'],
                            'size' => $match['size'],
                            'sleeve_type' => $match['sleeve_type'],
                            'qty' => $qty,
                            'scan_status' => $scanStatus,
                            'message' => $message,
                            'scanned_by' => auth()->id(),
                        ]);

                        return [
                            'success' => false,
                            'scan_status' => $scanStatus,
                            'message' => $message,
                            'item' => $match,
                            'log' => $log,
                            'session' => $session,
                        ];
                    }
                }
            }

            if (!$sessionItem && !empty($bm) && (empty($bm->brand_id) || (int)$bm->brand_id === (int)$session->brand_id)) {
                $sessionItem = StockTakingItem::create([
                    'session_id' => $session->id,
                    'sku' => $bm->barcode_no,
                    'style_id' => !empty($bm->style_id) ? (int)$bm->style_id : null,
                    'style_name' => $bm->item_name ?: null,
                    'art_no' => $bm->art_no ?: null,
                    'finished_item_code' => $bm->item_code ?: null,
                    'size' => $bm->size ?: null,
                    'sleeve_type' => $bm->sleeve_type ?: null,
                    'system_qty' => 0,
                    'scanned_qty' => 0,
                    'rate' => 0,
                ]);
                $isZeroSystemStockItem = true;
            }

            if ($sessionItem) {
                if ($targetStoreId) {
                    $currentStoreTypeId = $session->store_type_id ? (int)$session->store_type_id : 3;
                    if ($targetStoreId === $currentStoreTypeId) {
                        return [
                            'success' => false,
                            'scan_status' => 'not_found',
                            'message' => "Item {$sessionItem->sku} is already in this store.",
                            'item' => null,
                            'log' => null,
                            'session' => $session,
                        ];
                    }

                    // Fast direct lookup by brand_id and sku first
                    $sei = StockEntryItem::where('brand_id', $session->brand_id)
                        ->where('sku', $sessionItem->sku)
                        ->where(function($q) use ($currentStoreTypeId) {
                            $q->where('store_type_id', $currentStoreTypeId);
                            if ($currentStoreTypeId === 3) {
                                $q->orWhereNull('store_type_id');
                            }
                        })
                        ->whereRaw('(COALESCE(qty_in, 0) - COALESCE(qty_out, 0)) >= ?', [$qty])
                        ->orderByDesc('id')
                        ->lockForUpdate()
                        ->first();

                    if (!$sei) {
                        $seiQuery = StockEntryItem::where('brand_id', $session->brand_id)
                            ->where(function($q) use ($sessionItem) {
                                $q->where('sku', $sessionItem->sku)
                                  ->orWhere('barcode', $sessionItem->sku);
                                if (!empty($sessionItem->art_no) && !empty($sessionItem->size)) {
                                    $q->orWhere(function($sub) use ($sessionItem) {
                                        $sub->where('art_no', $sessionItem->art_no)
                                            ->where('size', $sessionItem->size);
                                        if (!empty($sessionItem->sleeve_type)) {
                                            $sub->where('sleeve_type', $sessionItem->sleeve_type);
                                        }
                                    });
                                }
                            })
                            ->where(function($q) use ($currentStoreTypeId) {
                                $q->where('store_type_id', $currentStoreTypeId);
                                if ($currentStoreTypeId === 3) {
                                    $q->orWhereNull('store_type_id');
                                }
                            })
                            ->whereRaw('(COALESCE(qty_in, 0) - COALESCE(qty_out, 0)) >= ?', [$qty])
                            ->orderByDesc('id');

                        $sei = $seiQuery->lockForUpdate()->first();
                    }

                    if (!$sei) {
                        $sei = StockEntryItem::where('brand_id', $session->brand_id)
                            ->where(function($q) use ($sessionItem) {
                                $q->where('sku', $sessionItem->sku)
                                  ->orWhere('barcode', $sessionItem->sku);
                                if (!empty($sessionItem->art_no) && !empty($sessionItem->size)) {
                                    $q->orWhere(function($sub) use ($sessionItem) {
                                        $sub->where('art_no', $sessionItem->art_no)
                                            ->where('size', $sessionItem->size);
                                    });
                                }
                            })
                            ->where(function($q) use ($currentStoreTypeId) {
                                $q->where('store_type_id', $currentStoreTypeId);
                                if ($currentStoreTypeId === 3) {
                                    $q->orWhereNull('store_type_id');
                                }
                            })
                            ->whereRaw('(COALESCE(qty_in, 0) - COALESCE(qty_out, 0)) > 0')
                            ->orderByDesc('id')
                            ->lockForUpdate()
                            ->first();
                    }

                    $targetStore = StoreType::find($targetStoreId);
                    $targetStoreName = $targetStore ? $targetStore->store_type_name : "Store #{$targetStoreId}";
                    $convertedSeiId = null;

                    if ($sei) {
                        $availableOnRow = floatval($sei->qty_in) - floatval($sei->qty_out);

                        if ($availableOnRow <= $qty && floatval($sei->qty_out) <= 0.0001) {
                            $sei->store_type_id = $targetStoreId;
                            if (!empty($candidateCode) && empty($sei->barcode)) {
                                $sei->barcode = $candidateCode;
                            }
                            $sei->save();
                            $convertedSeiId = $sei->id;
                        } else {
                            $sei->qty_in = max(0, round(floatval($sei->qty_in) - $qty, 2));
                            $sei->save();

                            $convertedSei = $sei->replicate();
                            $convertedSei->qty_in = $qty;
                            $convertedSei->qty_out = 0;
                            $convertedSei->store_type_id = $targetStoreId;
                            if (!empty($candidateCode)) {
                                $convertedSei->barcode = $candidateCode;
                            }
                            $convertedSei->save();
                            $convertedSeiId = $convertedSei->id;
                        }

                        $successMsg = "CONVERTED [SEI:{$convertedSeiId}]: {$qty} pc of {$sessionItem->sku} moved to {$targetStoreName}";
                    } else {
                        // System had 0 FG stock in current store, but garment physically scanned to convert:
                        // Find existing row in target store to increment, or create/replicate into target store!
                        $targetSei = StockEntryItem::where('brand_id', $session->brand_id)
                            ->where('store_type_id', $targetStoreId)
                            ->where(function($q) use ($sessionItem) {
                                $q->where('sku', $sessionItem->sku)
                                  ->orWhere('barcode', $sessionItem->sku);
                                if (!empty($sessionItem->art_no) && !empty($sessionItem->size)) {
                                    $q->orWhere(function($sub) use ($sessionItem) {
                                        $sub->where('art_no', $sessionItem->art_no)
                                            ->where('size', $sessionItem->size);
                                    });
                                }
                            })
                            ->orderByDesc('id')
                            ->lockForUpdate()
                            ->first();

                        if ($targetSei) {
                            $targetSei->qty_in = round(floatval($targetSei->qty_in) + $qty, 2);
                            if ($scannedLocationId && empty($targetSei->store_location_id)) {
                                $targetSei->store_location_id = $scannedLocationId;
                            }
                            $targetSei->save();
                            $convertedSeiId = $targetSei->id;
                        } else {
                            $anySei = StockEntryItem::where('brand_id', $session->brand_id)
                                ->where(function($q) use ($sessionItem) {
                                    $q->where('sku', $sessionItem->sku)
                                      ->orWhere('barcode', $sessionItem->sku);
                                    if (!empty($sessionItem->art_no) && !empty($sessionItem->size)) {
                                        $q->orWhere(function($sub) use ($sessionItem) {
                                            $sub->where('art_no', $sessionItem->art_no)
                                                ->where('size', $sessionItem->size);
                                        });
                                    }
                                })
                                ->orderByDesc('id')
                                ->first();

                            if ($anySei) {
                                $convertedSei = $anySei->replicate();
                                $convertedSei->qty_in = $qty;
                                $convertedSei->qty_out = 0;
                                $convertedSei->store_type_id = $targetStoreId;
                                $convertedSei->warehouse_id = $session->warehouse_id ?: $anySei->warehouse_id;
                                $convertedSei->store_location_id = $scannedLocationId ?: $anySei->store_location_id;
                                $convertedSei->save();
                                $convertedSeiId = $convertedSei->id;
                            } else {
                                $targetStockEntry = StockEntry::firstOrCreate(
                                    [
                                        'reference_document' => 'ST-CONV-' . $session->session_no,
                                        'entry_type' => 'Finished Goods',
                                        'store_type_id' => $targetStoreId,
                                    ],
                                    [
                                        'stock_entry_no' => 'SE-CONV-' . $session->id,
                                        'stock_date' => now()->toDateString(),
                                        'warehouse_id' => $session->warehouse_id,
                                        'remarks' => "Stock Taking {$session->session_no} Direct Conversion to {$targetStoreName}",
                                        'status' => 'Posted',
                                        'created_by' => auth()->id() ?? 1,
                                    ]
                                );

                                $convertedSei = StockEntryItem::create([
                                    'stock_entry_id' => $targetStockEntry->id,
                                    'stock_type' => 'finished_goods',
                                    'art_no' => $sessionItem->art_no,
                                    'finished_item_code' => $sessionItem->finished_item_code,
                                    'sku' => $sessionItem->sku,
                                    'barcode' => $sessionItem->barcode ?: $sessionItem->sku,
                                    'style_id' => $sessionItem->style_id,
                                    'brand_id' => $session->brand_id,
                                    'size' => $sessionItem->size,
                                    'sleeve_type' => $sessionItem->sleeve_type ? ucfirst(strtolower($sessionItem->sleeve_type)) : null,
                                    'store_location_id' => $scannedLocationId,
                                    'warehouse_id' => $session->warehouse_id,
                                    'store_type_id' => $targetStoreId,
                                    'price' => floatval($sessionItem->rate),
                                    'qty_in' => $qty,
                                    'qty_out' => 0,
                                ]);
                                $convertedSeiId = $convertedSei->id;
                            }
                        }

                        $successMsg = "CONVERTED [SEI:{$convertedSeiId}]: {$qty} pc of {$sessionItem->sku} added to {$targetStoreName} (Created Stock)";
                    }

                    // Record scanned conversion on session item so it immediately sorts to top of table & updates scanned count
                    $sessionItem->scanned_qty = round(floatval($sessionItem->scanned_qty) + $qty, 2);
                    $sessionItem->last_scanned_at = now();
                    if ($scannedLocationId) {
                        $sessionItem->store_location_id = $scannedLocationId;
                    }
                    $sessionItem->save();

                    $session->total_scanned_qty = round(floatval($session->total_scanned_qty) + $qty, 2);
                    $session->save();

                    if (!empty($candidateCode) && $sessionItem->sku !== $candidateCode && Schema::hasTable('barcode_aliases')) {
                        DB::table('barcode_aliases')->updateOrInsert(
                            ['old_barcode' => $candidateCode],
                            [
                                'brand_id'    => $session->brand_id,
                                'new_barcode' => $sessionItem->sku,
                                'art_no'      => $sessionItem->art_no,
                                'size'        => $sessionItem->size,
                                'sleeve_type' => $sessionItem->sleeve_type,
                                'updated_at'  => now(),
                                'created_at'  => now(),
                            ]
                        );
                    }

                    $log = StockTakingScanLog::create([
                        'session_id' => $session->id,
                        'stock_taking_item_id' => $sessionItem->id,
                        'store_location_id' => $scannedLocationId,
                        'raw_code' => $parsed['raw'],
                        'resolved_sku' => $sessionItem->sku,
                        'detected_brand_id' => $session->brand_id,
                        'detected_brand_name' => $session->brand?->brand_name,
                        'art_no' => $sessionItem->art_no,
                        'size' => $sessionItem->size,
                        'sleeve_type' => $sessionItem->sleeve_type,
                        'qty' => $qty,
                        'scan_status' => 'converted',
                        'message' => $successMsg,
                        'scanned_by' => auth()->id(),
                    ]);

                    return [
                        'success' => true,
                        'converted' => true,
                        'converted_qty' => $qty,
                        'scan_status' => 'converted',
                        'message' => "Converted {$qty} pc of {$sessionItem->sku} ({$sessionItem->art_no} {$sessionItem->size}) to {$targetStoreName}",
                        'item' => [
                            'id' => $sessionItem->id,
                            'sku' => $sessionItem->sku,
                            'style_name' => $sessionItem->style_name,
                            'art_no' => $sessionItem->art_no,
                            'size' => $sessionItem->size,
                            'sleeve_type' => $sessionItem->sleeve_type,
                            'system_qty' => $sessionItem->system_qty,
                            'scanned_qty' => $sessionItem->scanned_qty,
                        ],
                        'log' => $log,
                        'session' => $session,
                    ];
                }

                $isZeroSystemStockItem = $isZeroSystemStockItem || floatval($sessionItem->system_qty) <= 0.0001;

                $movementMap = self::getSessionMovementMap($session);
                $movementQty = floatval($movementMap[$sessionItem->sku] ?? 0);
                $openStockMap = self::getSessionOpenStockMap($session);
                $openQty = self::lookupOpenStockQty($openStockMap, $sessionItem->art_no, $sessionItem->sku, $sessionItem->size, $sessionItem->sleeve_type, (int) $session->brand_id);

                $currentScanned = floatval($sessionItem->scanned_qty);
                $newScanned = round($currentScanned + $qty, 2);
                $calc = self::classifyItemQuantities(floatval($sessionItem->system_qty), $movementQty, $newScanned, floatval($sessionItem->rate), $openQty);
                $effectiveSys = $calc['effective_system_qty'];
                $isExcess = $calc['status'] === 'excess';
                $scanStatus = $isExcess ? 'excess' : 'matched';

                $isExcessScan = ($effectiveSys > 0 && $newScanned > $effectiveSys) || ($effectiveSys <= 0.0001 && $currentScanned > 0);

                if ($isExcessScan && !$allowDuplicate) {
                    if ($effectiveSys > 0) {
                        $dupMessage = "EXCESS SCAN WARNING: {$sessionItem->sku} has reached system stock ({$currentScanned} / {$effectiveSys}). Quantity not increased.";
                    } else {
                        $dupMessage = "ZERO SYSTEM STOCK: {$sessionItem->sku} has 0 system stock (already scanned {$currentScanned}). Quantity not increased.";
                    }

                    $log = StockTakingScanLog::create([
                        'session_id' => $session->id,
                        'stock_taking_item_id' => $sessionItem->id,
                        'store_location_id' => $scannedLocationId,
                        'raw_code' => $parsed['raw'],
                        'resolved_sku' => $sessionItem->sku,
                        'detected_brand_id' => $session->brand_id,
                        'detected_brand_name' => $session->brand?->brand_name,
                        'art_no' => $sessionItem->art_no,
                        'size' => $sessionItem->size,
                        'sleeve_type' => $sessionItem->sleeve_type,
                        'qty' => $qty,
                        'scan_status' => 'duplicate',
                        'message' => $dupMessage,
                        'scanned_by' => auth()->id(),
                    ]);

                    return [
                        'success' => false,
                        'duplicate' => true,
                        'can_override' => true,
                        'scan_status' => 'duplicate',
                        'raw_code' => $parsed['raw'],
                        'qty' => $qty,
                        'message' => $dupMessage,
                        'item' => [
                            'id' => $sessionItem->id,
                            'sku' => $sessionItem->sku,
                            'style_name' => $sessionItem->style_name,
                            'art_no' => $sessionItem->art_no,
                            'size' => $sessionItem->size,
                            'sleeve_type' => $sessionItem->sleeve_type,
                            'system_qty' => $effectiveSys,
                            'scanned_qty' => $currentScanned,
                        ],
                        'log' => $log,
                        'session' => $session,
                    ];
                }

                $sessionItem->scanned_qty = $newScanned;
                if ($scannedLocationId) {
                    $sessionItem->store_location_id = $scannedLocationId;
                }
                $sessionItem->last_scanned_at = now();
                $sessionItem->save();
                $sessionItem->loadMissing(['systemStoreLocation', 'storeLocation']);

                if (!empty($candidateCode) && $sessionItem->sku !== $candidateCode) {
                    if (Schema::hasTable('barcode_aliases')) {
                        DB::table('barcode_aliases')->updateOrInsert(
                            ['old_barcode' => $candidateCode],
                            [
                                'brand_id'    => $session->brand_id,
                                'new_barcode' => $sessionItem->sku,
                                'art_no'      => $sessionItem->art_no,
                                'size'        => $sessionItem->size,
                                'sleeve_type' => $sessionItem->sleeve_type,
                                'updated_at'  => now(),
                                'created_at'  => now(),
                            ]
                        );
                    }
                    DB::table('stock_entry_items')
                        ->where('sku', $candidateCode)
                        ->where(function($q) use ($sessionItem) {
                            $q->whereNull('barcode')->orWhere('barcode', '')->orWhere('barcode', '!=', $sessionItem->sku);
                        })
                        ->update(['barcode' => $sessionItem->sku]);
                }

                $session->total_scanned_qty = round(floatval($session->total_scanned_qty) + $qty, 2);
                $session->save();

                $locSuffix = $scannedLocationName ? " [Loc: {$scannedLocationName}]" : '';
                if ($isZeroSystemStockItem && $isExcess) {
                    $message = "ZERO SYSTEM STOCK FOUND: {$sessionItem->sku} scanned ({$newScanned} / {$effectiveSys} sys) - Recorded as Excess{$locSuffix}";
                } elseif ($isExcess) {
                    $message = "EXCESS: {$sessionItem->sku} scanned ({$newScanned}) > system ({$effectiveSys}){$locSuffix}";
                } else {
                    $message = "MATCHED: {$sessionItem->sku} ({$newScanned} / {$effectiveSys}){$locSuffix}";
                }

                $log = StockTakingScanLog::create([
                    'session_id' => $session->id,
                    'stock_taking_item_id' => $sessionItem->id,
                    'store_location_id' => $scannedLocationId,
                    'raw_code' => $parsed['raw'],
                    'resolved_sku' => $sessionItem->sku,
                    'detected_brand_id' => $session->brand_id,
                    'detected_brand_name' => $session->brand?->brand_name,
                    'art_no' => $sessionItem->art_no,
                    'size' => $sessionItem->size,
                    'sleeve_type' => $sessionItem->sleeve_type,
                    'qty' => $qty,
                    'scan_status' => $scanStatus,
                    'message' => $message,
                    'scanned_by' => auth()->id(),
                ]);

                $scannedLocMap = self::getItemScannedLocationsMap($session->id, [$sessionItem->id]);
                $itemLocDisplay = self::resolveItemLocationDisplay($sessionItem, $scannedLocMap, $calc);

                return [
                    'success' => true,
                    'scan_status' => $scanStatus,
                    'zero_stock_found' => $isZeroSystemStockItem,
                    'message' => $message,
                    'current_scanned' => $currentScanned,
                    'new_scanned' => $newScanned,
                    'effective_sys' => $effectiveSys,
                    'open_qty' => $openQty,
                    'item' => [
                        'id' => $sessionItem->id,
                        'sku' => $sessionItem->sku,
                        'style_name' => $sessionItem->style_name,
                        'art_no' => $sessionItem->art_no,
                        'size' => $sessionItem->size,
                        'sleeve_type' => $sessionItem->sleeve_type,
                        'system_store_location_id' => $sessionItem->system_store_location_id,
                        'system_store_location' => $sessionItem->systemStoreLocation?->store_location,
                        'store_location_id' => $sessionItem->store_location_id,
                        'store_location' => $itemLocDisplay,
                        'snapshot_qty' => $calc['snapshot_qty'],
                        'movement_qty' => $calc['movement_qty'],
                        'system_qty' => $effectiveSys,
                        'scanned_qty' => $newScanned,
                        'remaining_qty' => $calc['remaining_qty'],
                        'variance' => $calc['variance'],
                    ],
                    'log' => $log,
                    'session' => $session,
                ];
            }

            $message = "NOT FOUND: Code '{$candidateCode}' does not exist in Finished Goods stock.";
            $log = StockTakingScanLog::create([
                'session_id' => $session->id,
                'stock_taking_item_id' => null,
                'store_location_id' => $scannedLocationId,
                'raw_code' => $parsed['raw'],
                'resolved_sku' => $candidateCode,
                'qty' => $qty,
                'scan_status' => 'not_found',
                'message' => $message,
                'scanned_by' => auth()->id(),
            ]);

            return [
                'success' => false,
                'scan_status' => 'not_found',
                'message' => $message,
                'item' => null,
                'log' => $log,
                'session' => $session,
            ];
        });

        if (!empty($result['session_expired'])) {
            return response()->json([
                'success' => false,
                'session_expired' => true,
                'message' => 'Session expired or was reset. Reloading Brand stock...',
            ], 404);
        }

        if (!empty($result['finalized'])) {
            $sessionNo = $result['session']->session_no ?? '';
            return response()->json([
                'success' => false,
                'finalized' => true,
                'scan_status' => 'finalized',
                'message' => "Stock taking session {$sessionNo} is already finalized. Scanning is disabled.",
            ], 422);
        }

        if (!empty($result['duplicate'])) {
            $stats = \Illuminate\Support\Facades\Cache::get("st_stats_{$result['session']->id}") ?: $this->buildSummaryStats($result['session']);
            return response()->json([
                'success' => false,
                'duplicate' => true,
                'can_override' => true,
                'scan_status' => 'duplicate',
                'raw_code' => $result['raw_code'],
                'qty' => $result['qty'],
                'message' => $result['message'],
                'item' => $result['item'],
                'log_id' => $result['log']->id,
                'stats' => $stats,
            ], 409);
        }

        $stats = !empty($result['converted'])
            ? $this->updateIncrementalConvertStats($result['session'], (float) ($result['converted_qty'] ?? 1))
            : (isset($result['current_scanned'], $result['new_scanned'], $result['effective_sys'])
                ? $this->updateIncrementalStats($result['session'], (float) $result['current_scanned'], (float) $result['new_scanned'], (float) $result['effective_sys'], (float) ($result['open_qty'] ?? 0))
                : ($this->buildSummaryStats($result['session'])));

        return response()->json([
            'success' => $result['success'],
            'scan_status' => $result['scan_status'],
            'zero_stock_found' => !empty($result['zero_stock_found']),
            'message' => $result['message'],
            'item' => $result['item'],
            'log_id' => !empty($result['log']) ? $result['log']->id : null,
            'stats' => $stats,
        ]);
    }

    public function undoScan(Request $request, $id)
    {
        $this->authorizeAccess();

        $logId = $request->input('log_id');
        $itemId = $request->input('item_id');
        $action = (string) $request->input('action', 'decrement');

        $res = DB::transaction(function () use ($id, $logId, $itemId, $action) {
            $session = StockTakingSession::lockForUpdate()->find($id);
            if (!$session) {
                return ['error' => 'Session expired or was reset.', 'session_expired' => true, 'code' => 404];
            }
            if ($session->status !== 'In Progress') {
                return ['error' => 'Session is finalized and cannot be modified.', 'code' => 422];
            }

            if ($action === 'reset_all') {
                $totalScanned = floatval($session->total_scanned_qty);

                StockTakingItem::where('session_id', $session->id)->update([
                    'scanned_qty' => 0,
                    'store_location_id' => null,
                    'last_scanned_at' => null,
                ]);

                $session->total_scanned_qty = 0;
                $session->save();

                StockTakingScanLog::where('session_id', $session->id)->delete();

                return [
                    'session' => $session,
                    'message' => "All scanned counts in this session have been reset to 0 (-{$totalScanned} pcs).",
                ];
            }

            if ($itemId && $action === 'reset') {
                $item = StockTakingItem::where('session_id', $session->id)->where('id', (int) $itemId)->lockForUpdate()->first();
                if (!$item) {
                    return ['error' => 'Item not found in this session.', 'code' => 404];
                }
                $revertedQty = floatval($item->scanned_qty);
                if ($revertedQty <= 0.0001) {
                    return ['error' => 'Item has no scanned quantity to reset.', 'code' => 422];
                }

                $item->scanned_qty = 0;
                $item->store_location_id = null;
                $item->last_scanned_at = null;
                $item->save();

                $session->total_scanned_qty = max(0, round(floatval($session->total_scanned_qty) - $revertedQty, 2));
                $session->save();

                StockTakingScanLog::where('session_id', $session->id)->where('stock_taking_item_id', $item->id)->delete();

                return [
                    'session' => $session,
                    'message' => "Reset scanned count for {$item->sku} to 0 (-{$revertedQty} pcs).",
                ];
            }

            $logQuery = StockTakingScanLog::where('session_id', $session->id)->orderByDesc('id');
            if ($logId) {
                $logQuery->where('id', (int) $logId);
            } elseif ($itemId) {
                $logQuery->where('stock_taking_item_id', (int) $itemId);
            }

            $log = $logQuery->lockForUpdate()->first();

            if (!$log && $itemId) {
                $item = StockTakingItem::where('session_id', $session->id)->where('id', (int) $itemId)->lockForUpdate()->first();
                if ($item && floatval($item->scanned_qty) > 0) {
                    $item->scanned_qty = max(0, round(floatval($item->scanned_qty) - 1, 2));
                    if ($item->scanned_qty <= 0.0001) {
                        $item->store_location_id = null;
                        $item->last_scanned_at = null;
                    }
                    $item->save();

                    $session->total_scanned_qty = max(0, round(floatval($session->total_scanned_qty) - 1, 2));
                    $session->save();

                    return [
                        'session' => $session,
                        'message' => "Decremented {$item->sku} scanned quantity by 1.",
                    ];
                }
            }

            if (!$log) {
                return ['error' => 'No scan entry found to undo.', 'code' => 404];
            }

            $revertedSku = $log->resolved_sku;
            $revertedQty = floatval($log->qty);

            $logIdToDelete = $log->id;
            $itemIdToUpdate = $log->stock_taking_item_id;

            if ($log->scan_status === 'converted') {
                if (preg_match('/\[SEI:(\d+)\]/', (string)$log->message, $mSei)) {
                    $cSeiId = (int)$mSei[1];
                    $cSei = StockEntryItem::find($cSeiId);
                    if ($cSei) {
                        $currentStoreTypeId = $session->store_type_id ? (int)$session->store_type_id : 3;
                        $cSei->store_type_id = $currentStoreTypeId;
                        $cSei->save();
                    }
                }

                if ($itemIdToUpdate) {
                    $item = StockTakingItem::where('session_id', $session->id)->where('id', $itemIdToUpdate)->lockForUpdate()->first();
                    if ($item) {
                        $item->scanned_qty = max(0, round(floatval($item->scanned_qty) - $revertedQty, 2));
                        $item->save();
                    }
                }

                $session->total_scanned_qty = max(0, round(floatval($session->total_scanned_qty) - $revertedQty, 2));
                $session->save();

                $stats = $this->updateIncrementalUndoConvertStats($session, $revertedQty);

                $log->delete();

                return [
                    'session' => $session,
                    'stats' => $stats,
                    'message' => "Undid conversion of {$revertedSku} (+{$revertedQty} pc restored to Finished Goods).",
                ];
            }

            $wasCountedScan = $log->scan_status !== 'duplicate';

            if ($itemIdToUpdate && $wasCountedScan) {
                $item = StockTakingItem::where('session_id', $session->id)->where('id', $itemIdToUpdate)->lockForUpdate()->first();
                if ($item) {
                    $actualDelta = min(floatval($item->scanned_qty), $revertedQty);
                    $item->scanned_qty = max(0, round(floatval($item->scanned_qty) - $actualDelta, 2));
                    if ($item->scanned_qty <= 0.0001) {
                        $item->store_location_id = null;
                        $item->last_scanned_at = null;
                    } else {
                        $prevLocationId = StockTakingScanLog::where('session_id', $session->id)->where('stock_taking_item_id', $item->id)->where('id', '!=', $logIdToDelete)->whereIn('scan_status', ['matched', 'excess'])->whereNotNull('store_location_id')->orderByDesc('id')->value('store_location_id');
                        $item->store_location_id = $prevLocationId ?: null;
                    }
                    $item->save();

                    $session->total_scanned_qty = max(0, round(floatval($session->total_scanned_qty) - $actualDelta, 2));
                    $session->save();
                }
            }

            $log->delete();

            return [
                'session' => $session,
                'message' => "Undid scan of {$revertedSku} (-{$revertedQty} pcs).",
            ];
        });

        if (!empty($res['error'])) {
            return response()->json(['success' => false, 'message' => $res['error']], $res['code']);
        }

        if (empty($res['stats'])) {
            \Illuminate\Support\Facades\Cache::forget("st_stats_{$res['session']->id}");
            $stats = $this->buildSummaryStats($res['session']);
        } else {
            $stats = $res['stats'];
        }
        return response()->json([
            'success' => true,
            'message' => $res['message'],
            'stats' => $stats,
        ]);
    }

    public function itemsData(Request $request, $id)
    {
        $this->authorizeAccess();

        $session = StockTakingSession::find($id);
        if (!$session) {
            return response()->json([
                'success' => false,
                'session_expired' => true,
                'message' => 'Session expired or was reset.',
            ], 404);
        }
        $filter = (string) $request->input('filter', 'all');

        $draw = (int) $request->input('draw', 1);
        $rawSearch = $request->input('search');
        $search = trim((string) (is_array($rawSearch) ? ($rawSearch['value'] ?? '') : ($rawSearch ?? '')));

        $length = $request->input('length');
        $start = $request->input('start');
        if ($length !== null && $start !== null) {
            $perPage = (int) $length > 0 ? (int) $length : 10;
            $offset = max(0, (int) $start);
            $page = (int) floor($offset / $perPage) + 1;
        } else {
            $perPage = min(250, max(10, (int) $request->input('per_page', 10)));
            $page = max(1, (int) $request->input('page', 1));
            $offset = ($page - 1) * $perPage;
        }

        $totalRecordsAll = StockTakingItem::where('session_id', $session->id)->count();

        if ($filter === 'alerts' || $filter === 'logs') {
            $logQuery = StockTakingScanLog::with(['scanner', 'storeLocation'])->where('session_id', $session->id)->orderByDesc('id');

            if ($filter === 'alerts') {
                $logQuery->whereIn('scan_status', ['wrong_brand', 'zero_stock', 'not_found', 'duplicate']);
            }
            if ($search !== '') {
                $logQuery->where(function ($q) use ($search) {
                    $q->where('resolved_sku', 'like', "%{$search}%")
                      ->orWhere('art_no', 'like', "%{$search}%")
                      ->orWhere('detected_brand_name', 'like', "%{$search}%")
                      ->orWhere('message', 'like', "%{$search}%")
                      ->orWhereHas('storeLocation', fn($sl) => $sl->where('store_location', 'like', "%{$search}%"));
                });
            }

            $paginator = $logQuery->paginate($perPage, ['*'], 'page', $page);
            $logs = $paginator->getCollection()->map(function ($l) {
                return [
                    'id' => $l->id,
                    'time' => $l->created_at?->format('d-m-Y h:i:s A'),
                    'raw_code' => $l->raw_code,
                    'resolved_sku' => $l->resolved_sku,
                    'detected_brand_name' => $l->detected_brand_name,
                    'art_no' => $l->art_no,
                    'size' => $l->size,
                    'sleeve_type' => $l->sleeve_type,
                    'store_location' => $l->storeLocation?->store_location ?? '-',
                    'qty' => floatval($l->qty),
                    'scan_status' => $l->scan_status,
                    'message' => $l->message,
                    'scanned_by' => $l->scanner?->name ?? '-',
                ];
            })->values();

            return response()->json([
                'mode' => 'logs',
                'rows' => $logs,
                'pagination' => [
                    'total' => $paginator->total(),
                    'per_page' => $paginator->perPage(),
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'from' => $paginator->firstItem() ?? 0,
                    'to' => $paginator->lastItem() ?? 0,
                ],
            ]);
        }

        $query = StockTakingItem::with(['systemStoreLocation', 'storeLocation'])->where('session_id', $session->id);

        $filterLocationId = $request->filled('store_location_id') ? (int) $request->input('store_location_id') : 0;
        $locationSummary = null;
        if ($filterLocationId > 0) {
            $query->where(function ($lq) use ($filterLocationId, $session) {
                $lq->where('store_location_id', $filterLocationId)
                   ->orWhere('system_store_location_id', $filterLocationId)
                   ->orWhereExists(function ($sub) use ($filterLocationId, $session) {
                       $sub->select(DB::raw(1))
                           ->from('stock_taking_scan_logs as stl')
                           ->whereColumn('stl.stock_taking_item_id', 'stock_taking_items.id')
                           ->where('stl.session_id', $session->id)
                           ->whereIn('stl.scan_status', ['matched', 'excess', 'converted'])
                           ->where('stl.store_location_id', $filterLocationId);
                   });
            });

            $locScanAgg = DB::table('stock_taking_scan_logs')
                ->where('session_id', $session->id)
                ->where('store_location_id', $filterLocationId)
                ->whereIn('scan_status', ['matched', 'excess', 'converted'])
                ->selectRaw('COALESCE(SUM(qty), 0) as scanned_qty, COUNT(DISTINCT stock_taking_item_id) as scanned_skus')
                ->first();

            $locScannedQty = round(floatval($locScanAgg->scanned_qty ?? 0), 2);
            $locScannedSkus = (int) ($locScanAgg->scanned_skus ?? 0);
            $locName = StoreLocation::where('id', $filterLocationId)->value('store_location') ?? '-';

            $locationSummary = [
                'id' => $filterLocationId,
                'name' => $locName,
                'scanned_qty' => $locScannedQty,
                'scanned_skus' => $locScannedSkus,
                'is_scanned' => $locScannedQty > 0.0001,
            ];
        }

        if ($search !== '') {
            $extraItemIds = [];
            if (preg_match('/^BC\d{4,}/i', $search)) {
                $digits = preg_replace('/[^0-9]/', '', $search);
                if (strlen($digits) >= 6) {
                    $artDigits = substr($digits, 0, -4);
                    $sizeDigits = substr($digits, -4, 2);
                    $sleeveCode = substr($digits, -2);
                    $normSleeve = ($sleeveCode === '02') ? 'Half' : (($sleeveCode === '01') ? 'Full' : null);

                    $qArt1 = substr($artDigits, 0, -2) . '-' . ltrim(substr($artDigits, -2), '0');
                    $qItem = StockTakingItem::where('session_id', $session->id)
                        ->where(function ($sub) use ($qArt1, $artDigits) {
                            $sub->where('art_no', 'like', "%{$qArt1}%")
                                ->orWhere('art_no', 'like', "%{$artDigits}%");
                        })
                        ->where('size', $sizeDigits);

                    if ($normSleeve) {
                        $qItem->where(function ($sq) use ($normSleeve) {
                            $sq->where('sleeve_type', $normSleeve)
                               ->orWhere('sleeve_type', 'like', "%{$normSleeve}%");
                        });
                    }
                    $ids = $qItem->pluck('id')->all();
                    $extraItemIds = array_merge($extraItemIds, $ids);
                }
            }

            $cleanSearch = trim($search);
            $normSearch = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $cleanSearch));
            $words = array_values(array_filter(preg_split('/\s+/', $cleanSearch), fn($w) => $w !== ''));

            $query->where(function ($q) use ($cleanSearch, $normSearch, $words, $extraItemIds, $session) {
                $q->where(function ($directQ) use ($cleanSearch, $normSearch, $session) {
                    $directQ->where('art_no', 'like', "%{$cleanSearch}%")
                            ->orWhere('sku', 'like', "%{$cleanSearch}%")
                            ->orWhere('finished_item_code', 'like', "%{$cleanSearch}%")
                            ->orWhere('style_name', 'like', "%{$cleanSearch}%")
                            ->orWhere('sleeve_type', 'like', "%{$cleanSearch}%")
                            ->orWhere('size', $cleanSearch)
                            ->orWhereHas('storeLocation', fn($sl) => $sl->where('store_location', 'like', "%{$cleanSearch}%"))
                            ->orWhereHas('systemStoreLocation', fn($sl) => $sl->where('store_location', 'like', "%{$cleanSearch}%"))
                            ->orWhereExists(function ($sub) use ($cleanSearch, $session) {
                                $sub->select(DB::raw(1))
                                    ->from('stock_taking_scan_logs as stl')
                                    ->join('store_locations as sl', 'sl.id', '=', 'stl.store_location_id')
                                    ->whereColumn('stl.stock_taking_item_id', 'stock_taking_items.id')
                                    ->where('stl.session_id', $session->id)
                                    ->whereIn('stl.scan_status', ['matched', 'excess'])
                                    ->where('sl.store_location', 'like', "%{$cleanSearch}%");
                            });

                    if (strlen($normSearch) >= 2) {
                        $directQ->orWhereRaw("REPLACE(REPLACE(UPPER(art_no), ' ', ''), '-', '') LIKE ?", ["%{$normSearch}%"])
                                ->orWhereRaw("REPLACE(REPLACE(UPPER(finished_item_code), ' ', ''), '-', '') LIKE ?", ["%{$normSearch}%"]);
                    }
                });

                if (count($words) > 1) {
                    $q->orWhere(function ($multiQ) use ($words, $session) {
                        foreach ($words as $w) {
                            $multiQ->where(function ($wSub) use ($w, $session) {
                                $isShortNum = is_numeric($w) && strlen($w) <= 2;
                                $wSub->where('art_no', 'like', "%{$w}%")
                                     ->orWhere('style_name', 'like', "%{$w}%")
                                     ->orWhere('finished_item_code', 'like', "%{$w}%")
                                     ->orWhere('sleeve_type', 'like', "%{$w}%")
                                     ->orWhere('size', $w)
                                     ->orWhereHas('storeLocation', fn($sl) => $sl->where('store_location', 'like', "%{$w}%"))
                                     ->orWhereHas('systemStoreLocation', fn($sl) => $sl->where('store_location', 'like', "%{$w}%"))
                                     ->orWhereExists(function ($sub) use ($w, $session) {
                                         $sub->select(DB::raw(1))
                                             ->from('stock_taking_scan_logs as stl')
                                             ->join('store_locations as sl', 'sl.id', '=', 'stl.store_location_id')
                                             ->whereColumn('stl.stock_taking_item_id', 'stock_taking_items.id')
                                             ->where('stl.session_id', $session->id)
                                             ->whereIn('stl.scan_status', ['matched', 'excess'])
                                             ->where('sl.store_location', 'like', "%{$w}%");
                                     });

                                if (!$isShortNum) {
                                    $wSub->orWhere('sku', 'like', "%{$w}%");
                                } else {
                                    $wSub->orWhere('sku', $w);
                                }
                            });
                        }
                    });
                }

                if (!empty($extraItemIds)) {
                    $q->orWhereIn('id', array_unique($extraItemIds));
                }
            });
        }

        $movementMap = self::getSessionMovementMap($session);
        $openStockMap = self::getSessionOpenStockMap($session);

        $canUseSqlFilter = in_array($filter, ['all', 'pending', 'in_progress', 'completed', 'matched', 'shortage', 'excess', 'scanned', 'converted'], true);

        if ($canUseSqlFilter) {
            if ($filter === 'pending') {
                $query->where('scanned_qty', '<=', 0.0001);
            } elseif ($filter === 'in_progress') {
                $query->where('scanned_qty', '>', 0.0001)->whereRaw('scanned_qty < system_qty');
            } elseif ($filter === 'completed' || $filter === 'matched') {
                $query->whereRaw('scanned_qty >= system_qty AND system_qty > 0.0001');
            } elseif ($filter === 'shortage') {
                $query->whereRaw('scanned_qty < system_qty');
            } elseif ($filter === 'excess') {
                $query->whereRaw('scanned_qty > system_qty');
            } elseif ($filter === 'scanned') {
                $query->where('scanned_qty', '>', 0.0001);
            } elseif ($filter === 'converted') {
                $query->whereExists(function ($sub) use ($session) {
                    $sub->select(DB::raw(1))
                        ->from('stock_taking_scan_logs')
                        ->where('session_id', $session->id)
                        ->where('scan_status', 'converted')
                        ->whereColumn('stock_taking_scan_logs.stock_taking_item_id', 'stock_taking_items.id');
                });
            }

            $total = (clone $query)->count();
            $lastPage = max(1, (int) ceil($total / $perPage));
            $currentPage = min($page, $lastPage);
            $offset = ($currentPage - 1) * $perPage;

            $pageItems = $query->orderByDesc('last_scanned_at')->orderBy('style_name')->orderBy('art_no')->orderBy('size')->offset($offset)->limit($perPage)->get();

            $pageItemIds = $pageItems->pluck('id')->all();
            $scannedLocMap = self::getItemScannedLocationsMap($session->id, $pageItemIds, $openStockMap);
            $convertedLogs = StockTakingScanLog::where('session_id', $session->id)
                ->whereIn('stock_taking_item_id', $pageItemIds)
                ->where('scan_status', 'converted')
                ->orderBy('id', 'desc')
                ->get(['stock_taking_item_id', 'qty', 'message']);

            $convertedCounts = [];
            $convertedStores = [];
            $allStoreTypes = \App\Models\StoreType::pluck('store_type_name', 'id')->all();

            foreach ($convertedLogs as $clog) {
                $cItemId = $clog->stock_taking_item_id;
                $convertedCounts[$cItemId] = ($convertedCounts[$cItemId] ?? 0) + floatval($clog->qty);
                if (!isset($convertedStores[$cItemId])) {
                    $foundStore = null;
                    if (!empty($clog->message)) {
                        foreach ($allStoreTypes as $stName) {
                            if (stripos($clog->message, $stName) !== false) {
                                $foundStore = $stName;
                                break;
                            }
                        }
                    }
                    $convertedStores[$cItemId] = $foundStore ?: 'Converted Store';
                }
            }

            $pageRows = [];
            foreach ($pageItems as $it) {
                $mv = floatval($movementMap[$it->sku] ?? 0);
                $openQty = self::lookupOpenStockQty($openStockMap, $it->art_no, $it->sku, $it->size, $it->sleeve_type, (int) $session->brand_id);
                $calc = self::classifyItemQuantities(floatval($it->system_qty), $mv, floatval($it->scanned_qty), floatval($it->rate), $openQty);

                $locDisplay = self::resolveItemLocationDisplay($it, $scannedLocMap, $calc);

                $masterBarcode = self::resolveMasterBarcode($it->art_no, $it->size, $it->sleeve_type, (int) $session->brand_id);

                $dispItemCode = $it->finished_item_code;
                $dispStyleName = $it->style_name ?: '-';
                if ((int)$session->brand_id === 7) {
                    if ($dispItemCode && str_contains($dispItemCode, 'CW-PLN')) {
                        $dispItemCode = str_replace('CW-PLN', 'CW-WHT', $dispItemCode);
                    }
                    if ($dispStyleName === 'PLAIN') {
                        $dispStyleName = 'WHITE';
                    }
                }

                $pageRows[] = [
                    'id' => $it->id,
                    'sku' => $it->sku,
                    'master_barcode' => $masterBarcode ?: $it->sku,
                    'style_name' => $dispStyleName,
                    'finished_item_code' => $dispItemCode,
                    'item_name' => $dispItemCode ?: $dispStyleName,
                    'art_no' => preg_replace('/^([A-Za-z]+)-(\d)/', '$1$2', (string) ($it->art_no ?: '-')),
                    'size' => $it->size ?: '-',
                    'sleeve_type' => $it->sleeve_type ?: '-',
                    'rate' => floatval($it->rate),
                    'snapshot_qty' => $calc['snapshot_qty'],
                    'movement_qty' => $calc['movement_qty'],
                    'open_qty' => $calc['open_qty'],
                    'raw_system_qty' => $calc['raw_system_qty'],
                    'effective_system_qty' => $calc['effective_system_qty'],
                    'system_qty' => $calc['system_qty'],
                    'scanned_qty' => $calc['scanned_qty'],
                    'converted_qty' => floatval($convertedCounts[$it->id] ?? 0),
                    'converted_store_name' => $convertedStores[$it->id] ?? '',
                    'remaining_qty' => $calc['remaining_qty'],
                    'shortage_qty' => $calc['shortage_qty'],
                    'excess_qty' => $calc['excess_qty'],
                    'variance' => $calc['variance'],
                    'status' => $calc['status'],
                    'system_store_location_id' => $it->system_store_location_id,
                    'system_store_location' => $it->systemStoreLocation?->store_location,
                    'store_location_id' => $it->store_location_id,
                    'store_location' => $locDisplay,
                    'last_scanned_at' => $it->last_scanned_at ? $it->last_scanned_at->format('h:i:s A') : '-',
                ];
            }

            if ($locationSummary !== null) {
                $locationSummary['matching_skus'] = $total;
            }

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $totalRecordsAll,
                'recordsFiltered' => $total,
                'data' => $pageRows,
                'mode' => 'items',
                'rows' => $pageRows,
                'location_summary' => $locationSummary,
                'pagination' => [
                    'total' => $total,
                    'per_page' => $perPage,
                    'current_page' => $currentPage,
                    'last_page' => $lastPage,
                    'from' => $total > 0 ? ($offset + 1) : 0,
                    'to' => $total > 0 ? ($offset + count($pageRows)) : 0,
                ],
            ]);
        }

        $allMatchingItems = $query->orderByDesc('last_scanned_at')->orderBy('style_name')->orderBy('art_no')->orderBy('size')->get();

        $filtered = [];
        foreach ($allMatchingItems as $it) {
            $mv = floatval($movementMap[$it->sku] ?? 0);
            $openQty = self::lookupOpenStockQty($openStockMap, $it->art_no, $it->sku, $it->size, $it->sleeve_type, (int) $session->brand_id);
            $calc = self::classifyItemQuantities(floatval($it->system_qty), $mv, floatval($it->scanned_qty), floatval($it->rate), $openQty);
            $status = $calc['status'];

            $include = match ($filter) {
                'all' => true,
                'pending' => $status === 'pending',
                'in_progress' => $status === 'in_progress',
                'completed', 'matched' => $status === 'completed',
                'shortage' => in_array($status, ['pending', 'in_progress'], true),
                'excess' => $status === 'excess',
                'scanned' => $calc['scanned_qty'] > 0.0001,
                'converted' => StockTakingScanLog::where('session_id', $session->id)->where('stock_taking_item_id', $it->id)->where('scan_status', 'converted')->exists(),
                default => true,
            };

            if (!$include) {
                continue;
            }

            $masterBarcode = self::resolveMasterBarcode($it->art_no, $it->size, $it->sleeve_type, (int) $session->brand_id);

            $filtered[] = [
                'id' => $it->id,
                'sku' => $it->sku,
                'master_barcode' => $masterBarcode ?: $it->sku,
                'style_name' => $it->style_name ?: '-',
                'finished_item_code' => $it->finished_item_code,
                'item_name' => $it->finished_item_code ?: ($it->style_name ?: '-'),
                'art_no' => preg_replace('/^([A-Za-z]+)-(\d)/', '$1$2', (string) ($it->art_no ?: '-')),
                'size' => $it->size ?: '-',
                'sleeve_type' => $it->sleeve_type ?: '-',
                'rate' => floatval($it->rate),
                'snapshot_qty' => $calc['snapshot_qty'],
                'movement_qty' => $calc['movement_qty'],
                'open_qty' => $calc['open_qty'],
                'raw_system_qty' => $calc['raw_system_qty'],
                'effective_system_qty' => $calc['effective_system_qty'],
                'system_qty' => $calc['system_qty'],
                'scanned_qty' => $calc['scanned_qty'],
                'remaining_qty' => $calc['remaining_qty'],
                'shortage_qty' => $calc['shortage_qty'],
                'excess_qty' => $calc['excess_qty'],
                'variance' => $calc['variance'],
                'status' => $status,
                'system_store_location_id' => $it->system_store_location_id,
                'system_store_location' => $it->systemStoreLocation?->store_location,
                'store_location_id' => $it->store_location_id,
                'store_location' => $it->storeLocation?->store_location,
                'last_scanned_at' => $it->last_scanned_at ? $it->last_scanned_at->format('h:i:s A') : '-',
            ];
        }

        $total = count($filtered);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min($page, $lastPage);
        $offset = ($currentPage - 1) * $perPage;
        $pageRows = array_slice($filtered, $offset, $perPage);

        $pageItemIds = array_column($pageRows, 'id');
        $scannedLocMap = self::getItemScannedLocationsMap($session->id, $pageItemIds, $openStockMap);
        $convertedLogs = StockTakingScanLog::where('session_id', $session->id)
            ->whereIn('stock_taking_item_id', $pageItemIds)
            ->where('scan_status', 'converted')
            ->orderBy('id', 'desc')
            ->get(['stock_taking_item_id', 'qty', 'message']);

        $convertedCounts = [];
        $convertedStores = [];
        $allStoreTypes = \App\Models\StoreType::pluck('store_type_name', 'id')->all();

        foreach ($convertedLogs as $clog) {
            $cItemId = $clog->stock_taking_item_id;
            $convertedCounts[$cItemId] = ($convertedCounts[$cItemId] ?? 0) + floatval($clog->qty);
            if (!isset($convertedStores[$cItemId])) {
                $foundStore = null;
                if (!empty($clog->message)) {
                    foreach ($allStoreTypes as $stName) {
                        if (stripos($clog->message, $stName) !== false) {
                            $foundStore = $stName;
                            break;
                        }
                    }
                }
                $convertedStores[$cItemId] = $foundStore ?: 'Converted Store';
            }
        }

        foreach ($pageRows as &$row) {
            $row['store_location'] = self::resolveItemLocationDisplay($row, $scannedLocMap, ['scanned_qty' => $row['scanned_qty']]);
            $row['converted_qty'] = floatval($convertedCounts[$row['id']] ?? 0);
            $row['converted_store_name'] = $convertedStores[$row['id']] ?? '';
        }
        unset($row);

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $totalRecordsAll,
            'recordsFiltered' => $total,
            'data' => array_values($pageRows),
            'mode' => 'items',
            'rows' => array_values($pageRows),
            'pagination' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'from' => $total > 0 ? ($offset + 1) : 0,
                'to' => $total > 0 ? ($offset + count($pageRows)) : 0,
            ],
        ]);
    }

    public function exportExcel($id)
    {
        $this->authorizeAccess();

        $session = StockTakingSession::with([
            'brand',
            'storeType',
            'warehouse',
            'storeLocation',
            'starter',
            'completer',
            'items.systemStoreLocation',
            'items.storeLocation',
            'scanLogs.scanner',
            'scanLogs.storeLocation',
        ])->findOrFail($id);

        $brandSlug = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) ($session->brand?->brand_name ?? 'BRAND'));
        $filename = $session->session_no . '_' . $brandSlug . '_StockTaking.xlsx';

        return Excel::download(new FgStockTakingExport($session), $filename);
    }

    public function exportPdf(Request $request, $id)
    {
        $this->authorizeAccess();

        $session = StockTakingSession::with([
            'brand',
            'storeType',
            'warehouse',
            'storeLocation',
            'starter',
            'completer',
            'items.systemStoreLocation',
            'items.storeLocation',
            'scanLogs.scanner',
            'scanLogs.storeLocation',
        ])->findOrFail($id);

        $state = self::computeSessionItemsState($session);
        $setting = Setting::first();

        $allItemIds = collect($state['rows'])->pluck('model.id')->filter()->all();
        $scannedLocMap = self::getItemScannedLocationsMap($session->id, $allItemIds);

        $isSummaryOnly = $request->query('summary_only') == '1' || $request->query('mode') === 'summary';
        $isOpenStockAsScanned = false;
        if ($isSummaryOnly) {
            $state = self::computeSessionItemsState($session, true);
            $isOpenStockAsScanned = ($state['stats']['total_open_qty'] ?? 0) > 0.0001;
            $state = self::applyManualDiffEntryToState($session, $state);
        }

        $brandSlug = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) ($session->brand?->brand_name ?? 'BRAND'));
        $filename = $session->session_no . '_' . $brandSlug . ($isSummaryOnly ? '_Audit_Summary.pdf' : '_StockTaking_Report.pdf');

        $viewName = $isSummaryOnly ? 'stock_taking.summary_pdf' : 'stock_taking.pdf';
        $pdf = Pdf::loadView($viewName, [
            'session' => $session,
            'state' => $state,
            'setting' => $setting,
            'scannedLocMap' => $scannedLocMap,
            'isSummaryOnly' => $isSummaryOnly,
            'isOpenStockAsScanned' => $isOpenStockAsScanned,
        ]); 

        $pdf->getDomPDF()->getOptions()->set('isRemoteEnabled', true);
        $pdf->setPaper('A4', $isSummaryOnly ? 'portrait' : 'landscape');

        if ($request->query('download') == '1') {
            return $pdf->download($filename);
        }
        // return view($viewName, [
        //     'session' => $session,
        //     'state' => $state,
        //     'setting' => $setting,
        //     'scannedLocMap' => $scannedLocMap,
        //     'isSummaryOnly' => $isSummaryOnly,
        // ]);
        return $pdf->stream($filename);
    }

    /**
     * Compute the official audit summary stats for a session (matching Summary PDF).
     */
    public static function computeSummaryStats(StockTakingSession $session): array
    {
        $session->loadMissing(['brand', 'items']);
        $state = self::computeSessionItemsState($session, true);
        $state = self::applyManualDiffEntryToState($session, $state);
        return $state['stats'] ?? [];
    }

    private static function applyManualDiffEntryToState(StockTakingSession $session, array $state): array
    {
        $brandNameUpper = strtoupper(trim((string) ($session->brand?->brand_name ?? '')));
        if (!in_array($brandNameUpper, ['CASINO DHOTI SET', 'CASINO WHITE'])) {
            return $state;
        }

        $diffEntryQuery = \App\Models\StockEntry::where('status', 'Posted')->whereNull('deleted_at');
        if ($brandNameUpper === 'CASINO DHOTI SET') {
            $diffEntryQuery->where('stock_entry_no', 'like', 'SE-DIFF-DHOTI-%');
        } else {
            $diffEntryQuery->where('stock_entry_no', 'like', 'SE-DIFF-%')
                ->where('stock_entry_no', 'not like', 'SE-DIFF-DHOTI-%');
        }
        $diffEntry = $diffEntryQuery->orderBy('id', 'desc')->first();
        if (!$diffEntry) {
            return $state;
        }

        $diffItems = \App\Models\StockEntryItem::where('stock_entry_id', $diffEntry->id)
            ->whereNull('deleted_at')
            ->get();
        if ($diffItems->isEmpty()) {
            return $state;
        }

        $normStr = function ($val) {
            return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $val));
        };
        $normSleeve = function ($val) {
            $u = strtoupper(trim((string) $val));
            return (str_starts_with($u, 'H') || $u === 'H/S' || $u === 'HALF') ? 'HALF' : 'FULL';
        };

        $skuIndex = [];
        $artIndex = [];
        foreach ($state['rows'] as $idx => $r) {
            $m = $r['model'];
            $sKey = $normStr($m->sku ?? '');
            if ($sKey !== '') {
                $skuIndex[$sKey] = $idx;
            }
            $aKey = $normStr($m->art_no ?? '') . '|' . strtoupper(trim((string) ($m->size ?? ''))) . '|' . $normSleeve($m->sleeve_type ?? '');
            if ($aKey !== '||') {
                $artIndex[$aKey] = $idx;
            }
        }

        $extraAddQty = 0.0;
        $extraAddVal = 0.0;
        $extraAddSkus = 0;
        $extraLessQty = 0.0;
        $extraLessVal = 0.0;
        $extraLessSkus = 0;

        foreach ($diffItems as $di) {
            $add = (float) ($di->qty_in ?? 0);
            $less = (float) ($di->qty_out ?? 0);
            $netDelta = $add - $less;
            if (abs($netDelta) < 0.0001) {
                continue;
            }

            $sKey = $normStr($di->sku ?: $di->barcode);
            $aKey = $normStr($di->art_no ?? '') . '|' . strtoupper(trim((string) ($di->size ?? ''))) . '|' . $normSleeve($di->sleeve_type ?? '');

            $matchIdx = $skuIndex[$sKey] ?? ($artIndex[$aKey] ?? null);
            if ($matchIdx !== null) {
                $row =& $state['rows'][$matchIdx];
                $m = $row['model'];
                $calc =& $row['calc'];
                $rate = (float) ($m->rate ?: $di->price ?: 0);
                $sysQty = (float) $calc['system_qty'];
                $newScanned = max(0.0, round((float) $calc['scanned_qty'] + $netDelta, 2));
                $newOpen = max(0.0, round((float) $calc['open_qty'] + $netDelta, 2));

                $variance = round($newScanned - $sysQty, 2);
                $calc['scanned_qty'] = $newScanned;
                $calc['open_qty'] = $newOpen;
                $calc['remaining_qty'] = max(0.0, round($sysQty - $newScanned, 2));
                $calc['shortage_qty'] = $variance < -0.001 ? round(abs($variance), 2) : 0.0;
                $calc['excess_qty'] = $variance > 0.001 ? round($variance, 2) : 0.0;
                $calc['matched_qty'] = round(min($newScanned, $sysQty), 2);
                $calc['variance'] = $variance;
                $calc['variance_value'] = round($variance * $rate, 2);

                if ($sysQty > 0.0001 && abs($variance) < 0.001) {
                    $calc['status'] = 'completed';
                } elseif ($variance > 0.001) {
                    $calc['status'] = 'excess';
                } elseif ($sysQty > 0.0001 && $newScanned <= 0.0001) {
                    $calc['status'] = 'pending';
                } elseif ($sysQty > 0.0001 && $newScanned < $sysQty - 0.001) {
                    $calc['status'] = 'in_progress';
                } else {
                    $calc['status'] = 'completed';
                }
                unset($row, $calc);
            } else {
                $price = (float) ($di->price ?: 0);
                if ($netDelta > 0) {
                    $extraAddQty += $netDelta;
                    $extraAddVal += $netDelta * $price;
                    $extraAddSkus++;
                } else {
                    $absL = abs($netDelta);
                    $extraLessQty += $absL;
                    $extraLessVal += $absL * $price;
                    $extraLessSkus++;
                }
            }
        }

        // Recompute stats from updated rows + unmatched diff items
        $sumScan = 0.0; $sumScanVal = 0.0; $touched = 0;
        $sumOpen = 0.0; $sumOpenVal = 0.0; $openSkus = 0;
        $matched = 0;
        $shortSkus = 0; $shortQty = 0.0; $shortVal = 0.0;
        $excSkus = 0; $excQty = 0.0; $excVal = 0.0;

        foreach ($state['rows'] as $r) {
            $c = $r['calc'];
            $rate = (float) $r['model']->rate;
            $sumScan += $c['scanned_qty'];
            $sumScanVal += $c['scanned_qty'] * $rate;
            if ($c['scanned_qty'] > 0.0001) $touched++;
            $sumOpen += $c['open_qty'];
            $sumOpenVal += $c['open_qty'] * $rate;
            if ($c['open_qty'] > 0.0001) $openSkus++;

            if ($c['status'] === 'completed') {
                $matched++;
            } elseif ($c['status'] === 'pending' || $c['status'] === 'in_progress') {
                $shortSkus++;
                $shortQty += $c['shortage_qty'];
                $shortVal += $c['shortage_qty'] * $rate;
            } elseif ($c['status'] === 'excess') {
                $excSkus++;
                $excQty += $c['excess_qty'];
                $excVal += $c['excess_qty'] * $rate;
            }
        }

        if ($extraLessQty > 0 || $extraLessSkus > 0) {
            $state['stats']['total_skus'] = (int) ($state['stats']['total_skus'] ?? 0) + $extraLessSkus;
            $state['stats']['total_snapshot_qty'] = round(floatval($state['stats']['total_snapshot_qty'] ?? 0) + $extraLessQty, 2);
            $state['stats']['total_snapshot_value'] = round(floatval($state['stats']['total_snapshot_value'] ?? 0) + $extraLessVal, 2);
            $state['stats']['total_raw_system_qty'] = round(floatval($state['stats']['total_raw_system_qty'] ?? 0) + $extraLessQty, 2);
            $state['stats']['total_system_qty'] = round(floatval($state['stats']['total_system_qty'] ?? 0) + $extraLessQty, 2);
            $state['stats']['total_system_value'] = round(floatval($state['stats']['total_system_value'] ?? 0) + $extraLessVal, 2);
        }

        $state['stats']['total_scanned_qty'] = round($sumScan + $extraAddQty, 2);
        $state['stats']['total_scanned_value'] = round($sumScanVal + $extraAddVal, 2);
        $state['stats']['touched_skus'] = $touched + $extraAddSkus;
        $state['stats']['total_open_qty'] = round($sumOpen + $extraAddQty, 2);
        $state['stats']['total_open_value'] = round($sumOpenVal + $extraAddVal, 2);
        $state['stats']['open_skus'] = $openSkus + $extraAddSkus;
        $state['stats']['matched_skus'] = $matched;
        $state['stats']['shortage_skus'] = $shortSkus + $extraLessSkus;
        $state['stats']['shortage_qty'] = round($shortQty + $extraLessQty, 2);
        $state['stats']['shortage_value'] = round($shortVal + $extraLessVal, 2);
        $state['stats']['excess_skus'] = $excSkus + $extraAddSkus;
        $state['stats']['excess_qty'] = round($excQty + $extraAddQty, 2);
        $state['stats']['excess_value'] = round($excVal + $extraAddVal, 2);
        $state['stats']['variance_qty'] = round($state['stats']['total_scanned_qty'] - floatval($state['stats']['total_system_qty'] ?? 0), 2);
        $state['stats']['variance_value'] = round($state['stats']['total_scanned_value'] - floatval($state['stats']['total_system_value'] ?? 0), 2);

        return $state;
    }

    public function storeOpenStockEntry(Request $request)
    {
        $this->authorizeAccess();

        $cleanUnicode = function ($val) {
            if ($val === null) return null;
            return trim(preg_replace('/[\x{00A0}\x{200B}\x{200E}\x{200F}\x{FEFF}]/u', ' ', (string) $val));
        };
        $cleanSku = function ($val) {
            if ($val === null) return null;
            return trim(preg_replace('/[\s\x{00A0}\x{200B}\x{200E}\x{200F}\x{FEFF}]+/u', '', (string) $val));
        };

        $rawItems = $request->input('items', []);
        if (is_array($rawItems)) {
            foreach ($rawItems as $k => $it) {
                if (is_array($it)) {
                    if (isset($it['product_name'])) $rawItems[$k]['product_name'] = $cleanUnicode($it['product_name']);
                    if (isset($it['art_no'])) $rawItems[$k]['art_no'] = $cleanUnicode($it['art_no']);
                    if (isset($it['size'])) $rawItems[$k]['size'] = $cleanUnicode($it['size']);
                    if (isset($it['sleeve_type'])) $rawItems[$k]['sleeve_type'] = $cleanUnicode($it['sleeve_type']);
                    if (isset($it['remarks'])) $rawItems[$k]['remarks'] = $cleanUnicode($it['remarks']);
                    if (isset($it['sku'])) $rawItems[$k]['sku'] = $cleanSku($it['sku']);
                }
            }
            $request->merge(['items' => $rawItems]);
        }
        if ($request->has('remarks')) {
            $request->merge(['remarks' => $cleanUnicode($request->input('remarks'))]);
        }

        $customAttributes = [
            'warehouse_id' => 'Warehouse',
            'store_type_id' => 'Store Type',
            'default_store_location_id' => 'Default Store Location',
            'items' => 'Stock Items',
        ];
        if ($request->has('items') && is_array($request->input('items'))) {
            foreach ($request->input('items') as $idx => $it) {
                $rowNum = $idx + 1;
                $customAttributes["items.{$idx}.product_name"] = "Row #{$rowNum} Product Name";
                $customAttributes["items.{$idx}.art_no"] = "Row #{$rowNum} Art No";
                $customAttributes["items.{$idx}.style_id"] = "Row #{$rowNum} Style";
                $customAttributes["items.{$idx}.size"] = "Row #{$rowNum} Size";
                $customAttributes["items.{$idx}.qty_in"] = "Row #{$rowNum} Qty In";
                $customAttributes["items.{$idx}.mrp"] = "Row #{$rowNum} MRP";
                $customAttributes["items.{$idx}.price"] = "Row #{$rowNum} WSP";
                $customAttributes["items.{$idx}.sku"] = "Row #{$rowNum} SKU / Barcode";
            }
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'existing_entry_no' => 'nullable|string',
            'warehouse_id' => 'required|exists:warehouses,id',
            'store_type_id' => 'required|exists:store_types,id',
            'default_store_location_id' => 'nullable|exists:store_locations,id',
            'entry_date' => 'required|string',
            'remarks' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.product_name' => 'required|string|max:255',
            'items.*.art_no' => 'required|string|max:100',
            'items.*.style_id' => 'required|exists:styles,id',
            'items.*.size' => 'required|string|max:50',
            'items.*.color_id' => 'nullable|exists:colors,id',
            'items.*.sleeve_type' => 'nullable|string|max:20',
            'items.*.qty_in' => 'required|integer|min:1',
            'items.*.mrp' => 'nullable|numeric|min:0',
            'items.*.price' => 'nullable|numeric|min:0',
            'items.*.store_location_id' => 'nullable|exists:store_locations,id',
            'items.*.sku' => 'required|string|max:100',
            'items.*.uom_id' => 'nullable|exists:uoms,id',
            'items.*.remarks' => 'nullable|string|max:255',
        ], [
            'warehouse_id.required' => 'Warehouse is required.',
            'warehouse_id.exists' => 'Selected Warehouse does not exist.',
            'store_type_id.required' => 'Store Type is required.',
            'store_type_id.exists' => 'Selected Store Type does not exist.',
            'entry_date.required' => 'Stock Date is required.',
            'items.required' => 'Please add at least one stock item.',
            'items.min' => 'Please add at least one stock item.',
            'items.*.product_name.required' => ':attribute is required.',
            'items.*.art_no.required' => ':attribute is required.',
            'items.*.style_id.required' => ':attribute is required.',
            'items.*.style_id.exists' => ':attribute is invalid.',
            'items.*.size.required' => ':attribute is required.',
            'items.*.qty_in.required' => ':attribute is required.',
            'items.*.qty_in.integer' => ':attribute must be a whole number (no decimals).',
            'items.*.qty_in.min' => ':attribute must be at least 1.',
            'items.*.sku.required' => ':attribute is required.',
        ], $customAttributes);

        $validator->after(function ($v) use ($request) {
            $items = $request->input('items', []);
            if (!is_array($items)) return;

            $allBrandsWithCode = Brand::whereNotNull('code')->where('code', '!=', '')->orderByRaw('LENGTH(code) DESC')->get();

            $allStyles = Style::all();

            $seenSkusInSubmission = [];

            foreach ($items as $idx => $it) {
                $rowNum = $idx + 1;
                $prod = trim((string) ($it['product_name'] ?? ''));
                $artNo = preg_replace('/^([A-Za-z]+)-(\d)/', '$1$2', trim((string) ($it['art_no'] ?? '')));
                $styleId = !empty($it['style_id']) ? (int) $it['style_id'] : null;
                $size = trim((string) ($it['size'] ?? ''));
                $sku = trim((string) ($it['sku'] ?? ''));
                $rawSleeve = trim((string) ($it['sleeve_type'] ?? 'FULL'));
                $sleeve = (strcasecmp($rawSleeve, 'half') === 0 || strcasecmp($rawSleeve, 'h/s') === 0) ? 'HALF' : 'FULL';

                if ($prod !== '' && str_contains($prod, '/')) {
                    $v->errors()->add("items.{$idx}.product_name", "Row #{$rowNum}: Product Name '{$prod}' cannot contain slashes ('/'). Please use 'FS' or 'HS' instead of 'F/S' or 'H/S' (e.g. CF-PLN-FS).");
                }

                $isCrystal = false;
                if ($artNo !== '') {
                    $artUpper = strtoupper($artNo);
                    if ($artUpper === 'CRYSTAL' || str_starts_with($artUpper, 'CRYSTAL')) {
                        $isCrystal = true;
                        $whiteStyle = $allStyles->first(function ($s) {
                            return strcasecmp(trim((string)$s->style_name), 'WHITE') === 0
                                || strcasecmp(trim((string)$s->code), 'WHITE') === 0
                                || strcasecmp(trim((string)$s->code), 'WHT') === 0;
                        });
                        if ($whiteStyle && $styleId !== (int) $whiteStyle->id) {
                            $v->errors()->add("items.{$idx}.style_id", "Row #{$rowNum}: If Art No is CRYSTAL, Style must be WHITE.");
                        }
                    }
                }

                $brandByArt = null;
                if ($artNo !== '' && !$isCrystal) {
                    $artUpper = strtoupper($artNo);
                    foreach ($allBrandsWithCode as $b) {
                        $bCode = strtoupper(trim((string)$b->code));
                        if ($bCode !== '' && str_starts_with($artUpper, $bCode)) {
                            $brandByArt = $b;
                            break;
                        }
                    }
                }

                $brandByProductCode = null;
                if ($prod !== '' && $artNo !== '') {
                    $artRangeErr = self::validateArtNoForItemCode($prod, $artNo);
                    if ($artRangeErr !== null) {
                        $v->errors()->add("items.{$idx}.art_no", "Row #{$rowNum}: {$artRangeErr}");
                    }
                }

                if ($prod !== '') {
                    $parts = explode('-', $prod);
                    if (count($parts) >= 2) {
                        $brandPart = trim($parts[0]);
                        $stylePart = trim($parts[1]);

                        $brandByProductCode = Brand::where('code', $brandPart)->orWhere('brand_name', $brandPart)->first();

                        if (!$brandByProductCode) {
                            $v->errors()->add("items.{$idx}.product_name", "Row #{$rowNum}: Brand prefix '{$brandPart}' from Product Name does not exist in Brands master.");
                        }

                        $styleByCode = $allStyles->first(function ($s) use ($stylePart) {
                            return strcasecmp(trim((string)$s->code), $stylePart) === 0
                                || strcasecmp(trim((string)$s->style_name), $stylePart) === 0;
                        });

                        if (!$styleByCode) {
                            $v->errors()->add("items.{$idx}.product_name", "Row #{$rowNum}: Style '{$stylePart}' from Product Name does not exist in Styles master.");
                        } else {
                            if ($styleId && (int) $styleId !== (int) $styleByCode->id) {
                                $v->errors()->add("items.{$idx}.style_id", "Row #{$rowNum}: Selected Style does not match '{$stylePart}' ({$styleByCode->style_name}) from Product Name.");
                            }
                        }
                    }
                }

                if ($brandByArt && $brandByProductCode && (int) $brandByArt->id !== (int) $brandByProductCode->id) {
                    $v->errors()->add("items.{$idx}.product_name", "Row #{$rowNum}: Art No belongs to Brand '{$brandByArt->brand_name}' ({$brandByArt->code}), but Product Name specifies Brand '{$brandByProductCode->brand_name}' ({$brandByProductCode->code}).");
                }

                $resolvedRowBrand = $brandByProductCode ?? $brandByArt;
                if (!$resolvedRowBrand && !$isCrystal) {
                    $v->errors()->add("items.{$idx}.product_name", "Row #{$rowNum}: Could not determine Brand from Product Name or Art No. Please provide a valid Brand prefix (e.g. CC-, CF-, CBC-).");
                }

                if ($prod !== '' && $artNo !== '') {
                    $artRangeErr = self::validateArtNoForItemCode($prod, $artNo);
                    if ($artRangeErr !== null) {
                        $v->errors()->add("items.{$idx}.art_no", "Row #{$rowNum}: {$artRangeErr}");
                    }
                }

                if ($prod !== '') {
                    $prodUpper = strtoupper($prod);
                    $isFs = preg_match('/(^|[-_\s])FS($|[-_\s])/i', $prodUpper) || str_ends_with($prodUpper, '-FS') || str_ends_with($prodUpper, ' FS');
                    $isHs = preg_match('/(^|[-_\s])HS($|[-_\s])/i', $prodUpper) || str_ends_with($prodUpper, '-HS') || str_ends_with($prodUpper, ' HS');

                    if ($isFs && $sleeve === 'HALF') {
                        $v->errors()->add("items.{$idx}.sleeve_type", "Row #{$rowNum}: Product Name has FS, sleeve must be FULL.");
                    } elseif ($isHs && $sleeve === 'FULL') {
                        $v->errors()->add("items.{$idx}.sleeve_type", "Row #{$rowNum}: Product Name has HS, sleeve must be HALF.");
                    }
                }

                if ($sku !== '' && $size !== '') {
                    if (isset($seenSkusInSubmission[$sku])) {
                        $prev = $seenSkusInSubmission[$sku];
                        if (strcasecmp($prev['size'], $size) !== 0) {
                            $v->errors()->add("items.{$idx}.sku", "Row #{$rowNum}: Barcode '{$sku}' is already entered with different Size '{$prev['size']}' in Row #{$prev['rowNum']}. Duplicate barcodes across different sizes are not allowed.");
                        }
                    } else {
                        $seenSkusInSubmission[$sku] = [
                            'size' => $size,
                            'rowNum' => $rowNum,
                        ];
                    }

                    $existingItem = StockEntryItem::where('sku', $sku)->where('stock_type', 'finished_goods')->whereNotNull('size')->first();

                    if ($existingItem && strcasecmp(trim((string)$existingItem->size), $size) !== 0) {
                        $v->errors()->add("items.{$idx}.sku", "Row #{$rowNum}: Barcode '{$sku}' already exists in database with Size '{$existingItem->size}'. Duplicate barcodes across different sizes are not allowed.");
                    }
                }
            }
        });

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $validated = $validator->validated();

        $warehouseId = (int) $validated['warehouse_id'];
        $storeTypeId = (int) $validated['store_type_id'];
        $defaultLocationId = !empty($validated['default_store_location_id']) ? (int) $validated['default_store_location_id'] : null;
        $headerRemarks = trim((string) ($validated['remarks'] ?? ''));
        $entryDate = Carbon::today();
        if (!empty($validated['entry_date'])) {
            try {
                $entryDate = Carbon::parse($validated['entry_date']);
            } catch (\Exception $e) {
                $entryDate = Carbon::today();
            }
        }
        $items = $validated['items'];

        $defaultUomId = Uom::where('uom_code', 'PCS')->orWhere('uom_name', 'PIECES')->value('id') ?? Uom::value('id') ?? 1;

        OpenStockEntryLog::ensureTableExists();

        $existingEntryNo = $request->filled('existing_entry_no') ? trim((string) $request->input('existing_entry_no')) : null;

        $savedItemsCount = 0;
        $totalQty = 0;
        $entryNo = null;

        try {
            DB::transaction(function () use (
                $warehouseId,
                $storeTypeId,
                $defaultLocationId,
                $headerRemarks,
                $entryDate,
                $items,
                $defaultUomId,
                $existingEntryNo,
                &$entryNo,
                &$savedItemsCount,
                &$totalQty
            ) {
                if ($existingEntryNo) {
                    if (!OpenStockEntryLog::where('entry_no', $existingEntryNo)->exists()) {
                        throw new \Exception("Entry {$existingEntryNo} does not exist.");
                    }
                    $entryNo = $existingEntryNo;
                    OpenStockEntryLog::where('entry_no', $existingEntryNo)->forceDelete();
                } else {
                    $datePrefix = Carbon::now()->format('Ymd');
                    $prefix = 'OSE-' . $datePrefix . '-';
                    $maxSeq = OpenStockEntryLog::withTrashed()->where('entry_no', 'like', "{$prefix}%")->selectRaw("MAX(CAST(SUBSTRING(entry_no, 14) AS UNSIGNED)) as max_seq")->value('max_seq');
                    $nextSeq = ((int) $maxSeq) + 1;
                    $entryNo = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
                    while (OpenStockEntryLog::withTrashed()->where('entry_no', $entryNo)->exists()) {
                        $nextSeq++;
                        $entryNo = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
                    }
                }

                $firstItemLocation = null;
                foreach ($items as $it) {
                    if (!empty($it['store_location_id'])) {
                        $firstItemLocation = (int) $it['store_location_id'];
                        break;
                    }
                }
                $hoLocationId = StoreLocation::whereNull('deleted_at')
                    ->where(function ($q) {
                        $q->whereRaw("UPPER(TRIM(store_location)) = 'HO'")
                          ->orWhereRaw("UPPER(TRIM(store_location)) = 'HEAD OFFICE'");
                    })
                    ->value('id');
                $primaryLocationId = $defaultLocationId ?: ($firstItemLocation ?: $hoLocationId);

                $allBrandsWithCode = Brand::whereNotNull('code')->where('code', '!=', '')->orderByRaw('LENGTH(code) DESC')->get();

                foreach ($items as $index => $item) {
                    $productName = trim((string) ($item['product_name'] ?? ''));
                    $artNo = preg_replace('/^([A-Za-z]+)-(\d)/', '$1$2', trim((string) ($item['art_no'] ?? '')));
                    $styleId = (int) ($item['style_id'] ?? 0);
                    $size = trim((string) ($item['size'] ?? ''));
                    $rawSleeve = trim((string) ($item['sleeve_type'] ?? 'FULL'));
                    $sleeveType = (strcasecmp($rawSleeve, 'half') === 0 || strcasecmp($rawSleeve, 'h/s') === 0) ? 'Half' : 'Full';
                    $colorId = !empty($item['color_id']) ? (int) $item['color_id'] : null;
                    $rowLocationId = !empty($item['store_location_id']) ? (int) $item['store_location_id'] : $primaryLocationId;
                    $qtyIn = floatval($item['qty_in'] ?? 0);
                    $mrp = isset($item['mrp']) && $item['mrp'] !== '' ? floatval($item['mrp']) : null;
                    $price = isset($item['price']) && $item['price'] !== '' ? floatval($item['price']) : null;
                    if (($mrp === null || $mrp <= 0) && $price && $price > 0) {
                        $mrp = round($price * 1.5, 2);
                    }
                    $uomId = !empty($item['uom_id']) ? (int) $item['uom_id'] : $defaultUomId;
                    $itemRemarks = trim((string) ($item['remarks'] ?? ''));

                    $rawSku = trim((string) ($item['sku'] ?? ''));
                    if ($rawSku === '') {
                        throw new \Exception("Row #" . ($index + 1) . ": SKU / Barcode is required.");
                    }
                    $sku = preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', $rawSku);

                    $itemBrand = null;
                    $parts = explode('-', $productName);
                    if (count($parts) >= 2) {
                        $brandPart = trim($parts[0]);
                        $itemBrand = Brand::where('code', $brandPart)->orWhere('brand_name', $brandPart)->first();
                    }
                    if (!$itemBrand && $artNo !== '') {
                        $artUpper = strtoupper($artNo);
                        foreach ($allBrandsWithCode as $b) {
                            $bCode = strtoupper(trim((string)$b->code));
                            if ($bCode !== '' && str_starts_with($artUpper, $bCode)) {
                                $itemBrand = $b;
                                break;
                            }
                        }
                    }
                    $rowBrandId = $itemBrand ? (int) $itemBrand->id : null;

                    $resolvedMasterBarcode = self::resolveMasterBarcode($artNo, $size, $sleeveType, $rowBrandId);
                    if (!empty($resolvedMasterBarcode)) {
                        $sku = $resolvedMasterBarcode;
                    }

                    OpenStockEntryLog::create([
                        'entry_no' => $entryNo,
                        'entry_date' => $entryDate->format('Y-m-d'),
                        'warehouse_id' => $warehouseId,
                        'store_type_id' => $storeTypeId,
                        'brand_id' => $rowBrandId,
                        'product_name' => $productName,
                        'art_no' => $artNo,
                        'style_id' => $styleId,
                        'size' => $size,
                        'color_id' => $colorId,
                        'sleeve_type' => $sleeveType,
                        'qty' => $qtyIn,
                        'mrp' => $mrp,
                        'price' => $price,
                        'store_location_id' => $rowLocationId,
                        'sku' => $sku,
                        'uom_id' => $uomId,
                        'remarks' => $itemRemarks,
                        'header_remarks' => $headerRemarks,
                        'status' => 'Logged',
                        'created_by' => auth()->id() ?? 1,
                    ]);

                    $savedItemsCount++;
                    $totalQty += $qtyIn;
                }
            });

            $activeSessionIds = StockTakingSession::where('status', 'In Progress')->pluck('id')->all();
            foreach ($activeSessionIds as $sid) {
                \Illuminate\Support\Facades\Cache::forget("st_open_map_{$sid}");
                \Illuminate\Support\Facades\Cache::forget("st_stats_{$sid}");
            }

            $successMessage = $existingEntryNo
                ? "Open Stock Entry {$entryNo} updated successfully."
                : 'Open Stock Created Successfully';

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $successMessage,
                    'redirect_url' => url('fg_stock_taking/open-stock-logs'),
                    'entry_no' => $entryNo,
                    'total_items' => $savedItemsCount,
                    'total_qty' => $totalQty,
                ]);
            }

            return redirect('fg_stock_taking/open-stock-logs')->with('success', $successMessage);
        } catch (\Exception $e) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to save Open Stock Entry: ' . $e->getMessage()
                ], 422);
            }

            return redirect()->back()->withInput()->with('error', 'Failed to save Open Stock Entry: ' . $e->getMessage());
        }
    }

    public function importWhiteStockMatrix(Request $request)
    {
        $this->authorizeAccess();

        $request->validate([
            'matrix_file' => 'required|file|mimes:xlsx,xls,csv',
            'warehouse_id' => 'required|exists:warehouses,id',
            'store_type_id' => 'required|exists:store_types,id',
            'brand_id' => 'nullable|exists:brands,id',
        ]);

        try {
            $file = $request->file('matrix_file');
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestRow();
            $highestColumn = $sheet->getHighestColumn();
            $highestColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn);

            $headerRowIndex = null;
            $colItemName = null;
            $colSleeve = null;
            $sizeColumns = []; 

            for ($r = 1; $r <= min(20, $highestRow); $r++) {
                $rowValues = [];
                for ($c = 1; $c <= $highestColIndex; $c++) {
                    $val = trim((string) $sheet->getCell([$c, $r])->getValue());
                    $rowValues[$c] = strtoupper($val);
                }

                $hasItemName = false;
                $hasSleeve = false;
                $tempSizes = [];

                foreach ($rowValues as $c => $val) {
                    if (str_contains($val, 'ITEM') || str_contains($val, 'PRODUCT')) {
                        $hasItemName = true;
                        $colItemName = $c;
                    } elseif ($val === 'S/L' || $val === 'SL' || $val === 'SLEEVE' || str_contains($val, 'SLEEVE') || $val === 'S / L') {
                        $hasSleeve = true;
                        $colSleeve = $c;
                    } elseif (preg_match('/^(3[4-9]|4[0-9]|5[0-4])$/', $val, $m)) {
                        $tempSizes[$m[1]] = $c;
                    }
                }

                if ($hasItemName && $hasSleeve && !empty($tempSizes)) {
                    $headerRowIndex = $r;
                    $sizeColumns = $tempSizes;
                    break;
                }
            }

            if (!$headerRowIndex) {
                return redirect()->back()->with('error', 'Could not detect table headers in the Excel sheet. Ensure columns: "ITEM NAME", "S/L", and Size columns (36, 38, 40...) exist.');
            }

            $brandId = (int) ($request->input('brand_id') ?: 7);
            $brand = Brand::find($brandId);
            $brandName = $brand ? $brand->brand_name : 'CASINO WHITE';
            $isDhoti = ($brandId === 10 || str_contains(strtoupper($brandName), 'DHOTI'));

            if ($isDhoti) {
                $brandId = 10;
                $styleId = 1;
                $defaultStoreLocationId = StoreLocation::where('store_location', 'like', '%CDS%')->value('id')
                    ?? StoreLocation::where('store_location', 'like', '%DHOTI%')->value('id')
                    ?? 155
                    ?? StoreLocation::value('id');
                $headerRemarks = 'Imported from Dhoti Stock Excel Matrix';
            } else {
                $brandId = 7;
                $styleId = 7; 
                $defaultStoreLocationId = StoreLocation::where('store_location', 'like', '%CW%')->value('id') ?? StoreLocation::value('id');
                $headerRemarks = 'Imported from White Stock Excel Matrix';
            }

            $warehouseId = (int) $request->warehouse_id;
            $storeTypeId = (int) $request->store_type_id;
            $defaultUomId = Uom::where('uom_code', 'PCS')->value('id') ?? Uom::value('id') ?? 1;

            OpenStockEntryLog::ensureTableExists();

            $datePrefix = Carbon::now()->format('Ymd');
            $prefix = 'OSE-' . $datePrefix . '-';
            $maxSeq = OpenStockEntryLog::withTrashed()->where('entry_no', 'like', "{$prefix}%")->selectRaw("MAX(CAST(SUBSTRING(entry_no, 14) AS UNSIGNED)) as max_seq")->value('max_seq');
            $nextSeq = ((int) $maxSeq) + 1;
            $entryNo = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            while (OpenStockEntryLog::withTrashed()->where('entry_no', $entryNo)->exists()) {
                $nextSeq++;
                $entryNo = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            }

            $entryDate = Carbon::today()->format('Y-m-d');
            $currentItemName = null;
            $savedCount = 0;
            $totalQty = 0;

            DB::beginTransaction();

            for ($r = $headerRowIndex + 1; $r <= $highestRow; $r++) {
                $rawItemName = trim((string) $sheet->getCell([$colItemName, $r])->getValue());
                if ($rawItemName !== '' && strtoupper($rawItemName) !== 'TOTAL') {
                    $currentItemName = trim(preg_replace('/\s*-\s*/', '-', $rawItemName));
                    if (strtoupper(trim($currentItemName)) === 'GERMAN') {
                        $currentItemName = 'GERMAN COTTON';
                    } elseif (preg_match('/^0910\d-\d$/i', trim($currentItemName))) {
                        $currentItemName = 'W' . strtoupper(trim($currentItemName));
                    }
                }

                if (empty($currentItemName) || strtoupper($currentItemName) === 'TOTAL') {
                    continue;
                }

                $rawSleeve = strtoupper(trim((string) $sheet->getCell([$colSleeve, $r])->getValue()));
                if (empty($rawSleeve) || strtoupper($rawSleeve) === 'TOTAL') {
                    continue;
                }

                $isHalf = (str_contains($rawSleeve, 'H') || $rawSleeve === 'HS' || $rawSleeve === 'H/S' || $rawSleeve === 'HALF');
                $sleeveType = $isHalf ? 'Half' : 'Full';
                $sleeveCode = $isHalf ? '02' : '01';

                if ($isDhoti) {
                    $productName = $isHalf ? 'CDS-PLN-HS' : 'CDS-PLN-FS';
                } else {
                    $productName = $isHalf ? 'CW-WHT-HS' : 'CW-WHT-FS';
                }

                foreach ($sizeColumns as $size => $cIdx) {
                    $cellVal = $sheet->getCell([$cIdx, $r])->getValue();
                    $qty = is_numeric($cellVal) ? floatval($cellVal) : 0;

                    if ($qty <= 0) {
                        continue;
                    }

                    $masterBarcode = self::resolveMasterBarcode($currentItemName, (string)$size, $sleeveType, $brandId);
                    if (empty($masterBarcode)) {
                        $cleanArt = strtoupper(preg_replace('/[^A-Z0-9]/', '', $currentItemName));
                        $masterBarcode = 'BC' . substr($cleanArt, 0, 8) . str_pad($size, 2, '0', STR_PAD_LEFT) . $sleeveCode;
                    }

                    $cleanArtAlpha = strtoupper(preg_replace('/[^A-Z0-9]/', '', $currentItemName));
                    $cleanSize = trim((string) $size);

                    $itemPrice = DB::table('item_prices')->whereRaw("REPLACE(REPLACE(UPPER(art_no), ' ', ''), '-', '') = ?", [$cleanArtAlpha])->where('size', $cleanSize)->where('status', 'Active')->whereNull('deleted_at')->orderBy('effective_from', 'desc')->first();

                    if (!$itemPrice) {
                        $itemPrice = DB::table('item_prices')
                            ->whereRaw("REPLACE(REPLACE(UPPER(art_no), ' ', ''), '-', '') = ?", [$cleanArtAlpha])
                            ->where(function($q) {
                                $q->whereNull('size')->orWhere('size', '');
                            })
                            ->where('status', 'Active')
                            ->whereNull('deleted_at')
                            ->orderBy('effective_from', 'desc')
                            ->first();
                    }

                    if (!$itemPrice) {
                        $itemPrice = DB::table('item_prices')->whereRaw("REPLACE(REPLACE(UPPER(art_no), ' ', ''), '-', '') = ?", [$cleanArtAlpha])->where('status', 'Active')->whereNull('deleted_at')->orderBy('effective_from', 'desc')->first();
                    }

                    $wsp = $itemPrice ? floatval($itemPrice->unit_price) : ($isDhoti ? 570.00 : 399.00);
                    $mrp = $itemPrice ? floatval($itemPrice->selling_price) : ($isDhoti ? 855.00 : 599.00);

                    OpenStockEntryLog::create([
                        'entry_no' => $entryNo,
                        'entry_date' => $entryDate,
                        'warehouse_id' => $warehouseId,
                        'store_type_id' => $storeTypeId,
                        'brand_id' => $brandId,
                        'product_name' => $productName,
                        'art_no' => $currentItemName,
                        'style_id' => $styleId,
                        'size' => (string) $size,
                        'color_id' => null,
                        'sleeve_type' => $sleeveType,
                        'qty' => $qty,
                        'mrp' => $mrp,
                        'price' => $wsp,
                        'store_location_id' => $defaultStoreLocationId,
                        'sku' => $masterBarcode,
                        'uom_id' => $defaultUomId,
                        'remarks' => "Excel Matrix Import (Row {$r})",
                        'header_remarks' => $headerRemarks,
                        'status' => 'Logged',
                        'created_by' => auth()->id() ?? 1,
                    ]);

                    $savedCount++;
                    $totalQty += $qty;
                }
            }

            DB::commit();
            \Illuminate\Support\Facades\Cache::flush();

            if ($savedCount === 0) {
                return redirect()->back()->with('warning', 'No stock quantities found to import in the uploaded Excel.');
            }

            $label = $isDhoti ? 'Casino Dhoti Set' : 'White Stock';
            return redirect('fg_stock_taking/open-stock-logs')->with('success', "{$label} Excel imported successfully! {$savedCount} items (" . number_format($totalQty) . " pcs total) recorded under entry {$entryNo}. You can now review in Stock Taking.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Failed to import Excel: ' . $e->getMessage());
        }
    }
}

