<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\StockEntry;
use App\Models\StockEntryItem;
use App\Models\StockMovement;
use App\Models\StockMovementItem;
use App\Models\StockTakingItem;
use App\Models\StockTakingSession;
use App\Models\StoreLocation;
use App\Models\StoreType;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockMovementController extends Controller
{
    /**
     * Active Finished Goods Store Types.
     */
    protected function getActiveFgStoreTypes()
    {
        return StoreType::whereNull('deleted_at')
            ->where('status', 'Active')
            ->where(function ($q) {
                $q->where('store_type_name', 'not like', '%fabric%')
                  ->where('store_type_name', 'not like', '%accessor%')
                  ->where('store_type_name', 'not like', '%maint%');
            })
            ->orderBy('store_type_name')
            ->get();
    }

    /**
     * Query available Finished Goods stock grouped by location/store/item attributes.
     */
    protected function queryAvailableLocationStock(
        array $storeLocationIds,
        ?int $fromStoreTypeId,
        ?int $excludeStoreTypeId,
        ?int $brandId,
        ?int $warehouseId
    ) {
        $query = DB::table('stock_entry_items as sei')
            ->join('stock_entries as se', 'sei.stock_entry_id', '=', 'se.id')
            ->leftJoin('store_locations as sl', 'sei.store_location_id', '=', 'sl.id')
            ->leftJoin('brands as b', 'sei.brand_id', '=', 'b.id')
            ->leftJoin('styles as st', 'sei.style_id', '=', 'st.id')
            ->leftJoin('warehouses as w', 'sei.warehouse_id', '=', 'w.id')
            ->leftJoin('store_types as stp', 'sei.store_type_id', '=', 'stp.id')
            ->whereNull('se.deleted_at')
            ->whereNull('sei.deleted_at')
            ->where('sei.stock_type', 'finished_goods')
            ->whereIn('sei.store_location_id', $storeLocationIds);

        if ($fromStoreTypeId) {
            $query->whereRaw('COALESCE(sei.store_type_id, 3) = ?', [$fromStoreTypeId]);
        } elseif ($excludeStoreTypeId) {
            $query->where(function ($q) use ($excludeStoreTypeId) {
                $q->whereNull('sei.store_type_id')
                  ->orWhere('sei.store_type_id', '!=', $excludeStoreTypeId);
            });
        }

        if ($brandId) {
            $query->where('sei.brand_id', $brandId);
        }
        if ($warehouseId) {
            $query->where('sei.warehouse_id', $warehouseId);
        }

        return $query->select(
                'sei.warehouse_id',
                DB::raw("COALESCE(w.warehouse_name, '-') as warehouse_name"),
                'sei.store_location_id',
                DB::raw("COALESCE(sl.store_location, '-') as store_location"),
                DB::raw('COALESCE(sei.store_type_id, 3) as source_store_type_id'),
                DB::raw("COALESCE(stp.store_type_name, 'REGULAR STORE') as source_store_name"),
                'sei.brand_id',
                DB::raw("COALESCE(b.brand_name, '-') as brand_name"),
                'sei.style_id',
                DB::raw("COALESCE(st.style_name, '-') as style_name"),
                'sei.art_no',
                'sei.finished_item_code',
                'sei.sku',
                DB::raw('MAX(sei.barcode) as barcode'),
                'sei.size',
                'sei.sleeve_type',
                DB::raw('MAX(sei.color_id) as color_id'),
                DB::raw('MAX(sei.uom_id) as uom_id'),
                DB::raw('COALESCE(MAX(CASE WHEN COALESCE(sei.qty_in, 0) > 0 THEN sei.price END), MAX(sei.price), 0) as price'),
                DB::raw('MAX(sei.store_category_id) as store_category_id'),
                DB::raw('MAX(sei.fabric_type_id) as fabric_type_id'),
                DB::raw('MAX(sei.fit_id) as fit_id'),
                DB::raw('MAX(sei.fabric_width_id) as fabric_width_id'),
                DB::raw('ROUND(SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)), 2) as available_qty')
            )
            ->groupBy(
                'sei.warehouse_id',
                'w.warehouse_name',
                'sei.store_location_id',
                'sl.store_location',
                DB::raw('COALESCE(sei.store_type_id, 3)'),
                'stp.store_type_name',
                'sei.brand_id',
                'b.brand_name',
                'sei.style_id',
                'st.style_name',
                'sei.art_no',
                'sei.finished_item_code',
                'sei.sku',
                'sei.size',
                'sei.sleeve_type'
            )
            ->havingRaw('SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)) > 0.0001')
            ->orderBy('sl.store_location')
            ->orderBy('sei.art_no')
            ->orderBy('sei.size')
            ->get();
    }

    /**
     * Deterministic row key for preview <-> store matching.
     */
    protected function buildRowKey(object $row): string
    {
        return md5(implode('|', [
            (string) ($row->warehouse_id ?? ''),
            (string) ($row->store_location_id ?? ''),
            (string) ($row->source_store_type_id ?? ''),
            (string) ($row->brand_id ?? ''),
            (string) ($row->style_id ?? ''),
            (string) ($row->art_no ?? ''),
            (string) ($row->finished_item_code ?? ''),
            (string) ($row->sku ?? ''),
            (string) ($row->barcode ?? ''),
            (string) ($row->size ?? ''),
            (string) ($row->sleeve_type ?? ''),
            (string) ($row->color_id ?? ''),
            (string) ($row->uom_id ?? ''),
            (string) ($row->price ?? ''),
        ]));
    }

    /**
     * Stock Movement listing page (DataTable).
     */
    public function index()
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods') && !auth()->user()->can('view stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $movements = StockMovement::with([
                'brand',
                'warehouse',
                'fromStoreType',
                'toStoreType',
                'toStoreLocation',
                'outStockEntry',
                'inStockEntry',
                'items.fromStoreLocation',
            ])
            ->orderByDesc('id')
            ->limit(250)
            ->get();

        foreach ($movements as $movement) {
            $locs = $movement->items
                ->map(fn ($item) => $item->fromStoreLocation->store_location ?? null)
                ->filter()
                ->unique()
                ->values()
                ->all();
            $movement->source_locations = $locs;
        }

        return view('stock_movements.index', compact('movements'));
    }

    /**
     * Stock Movement add page.
     */
    public function add()
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $brands = Brand::active()
            ->where('brand_name', 'not like', '%accessor%')
            ->where('code', 'not like', '%-AS')
            ->whereNotIn('code', ['DAS', 'CAS', 'COM-AS'])
            ->orderBy('brand_name')
            ->get();
        $warehouses = Warehouse::active()->orderBy('warehouse_name')->get();
        $storeLocations = StoreLocation::active()->orderBy('store_location')->get();
        $storeTypes = $this->getActiveFgStoreTypes();

        return view('stock_movements.add', compact(
            'brands',
            'warehouses',
            'storeLocations',
            'storeTypes'
        ));
    }

    /**
     * AJAX preview of available Finished Goods stock in selected locations.
     */
    public function preview(Request $request)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods') && !auth()->user()->can('view stock-entry-finished-goods')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $storeLocationIds = array_values(array_filter(array_map('intval', (array) $request->input('store_location_ids', []))));
        if (empty($storeLocationIds)) {
            return response()->json(['success' => false, 'message' => 'Please select at least one store location.'], 422);
        }

        $fromStoreTypeId = $request->filled('from_store_type_id') ? (int) $request->from_store_type_id : null;
        $toStoreTypeId = $request->filled('to_store_type_id') ? (int) $request->to_store_type_id : null;
        $targetLocationMode = $request->input('target_location_mode', 'same');
        $brandId = $request->filled('brand_id') ? (int) $request->brand_id : null;
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->warehouse_id : null;

        // If moving within the same location to a specific store type, hide rows already in that store type
        $excludeStoreTypeId = (!$fromStoreTypeId && $toStoreTypeId && $targetLocationMode === 'same')
            ? $toStoreTypeId
            : null;

        $rows = $this->queryAvailableLocationStock($storeLocationIds, $fromStoreTypeId, $excludeStoreTypeId, $brandId, $warehouseId);

        $items = [];
        $allItemsMeta = [];
        $totalQty = 0.0;
        $locationsSet = [];

        foreach ($rows as $row) {
            $qty = round((float) $row->available_qty, 2);
            if ($qty <= 0) {
                continue;
            }
            $totalQty += $qty;
            $locationsSet[$row->store_location] = true;
            $rowKey = $this->buildRowKey($row);

            $allItemsMeta[] = [
                'row_key' => $rowKey,
                'store_location_id' => $row->store_location_id,
                'available_qty' => $qty,
            ];

            $items[] = [
                'row_key' => $rowKey,
                'warehouse_id' => $row->warehouse_id,
                'warehouse_name' => $row->warehouse_name,
                'store_location_id' => $row->store_location_id,
                'store_location' => $row->store_location,
                'source_store_type_id' => $row->source_store_type_id,
                'source_store_name' => $row->source_store_name,
                'brand_id' => $row->brand_id,
                'brand_name' => $row->brand_name,
                'style_id' => $row->style_id,
                'style_name' => $row->style_name,
                'art_no' => $row->art_no ?: '-',
                'finished_item_code' => $row->finished_item_code ?: '-',
                'sku' => $row->sku ?: '-',
                'barcode' => $row->barcode ?: '-',
                'size' => $row->size ?: '-',
                'sleeve_type' => $row->sleeve_type ?: '-',
                'price' => (float) $row->price,
                'available_qty' => $qty,
            ];
        }

        $search = mb_strtolower(trim((string) $request->input('search', '')));
        if ($search !== '') {
            $filteredItems = array_values(array_filter($items, function ($item) use ($search) {
                $haystack = mb_strtolower(implode(' ', [
                    $item['store_location'],
                    $item['warehouse_name'],
                    $item['source_store_name'],
                    $item['brand_name'],
                    $item['style_name'],
                    $item['art_no'],
                    $item['sku'],
                    $item['barcode'],
                    $item['size'],
                    $item['sleeve_type'],
                ]));
                return mb_strpos($haystack, $search) !== false;
            }));
        } else {
            $filteredItems = $items;
        }

        $perPage = max(1, min(100, (int) $request->input('per_page', 10)));
        $totalFiltered = count($filteredItems);
        $lastPage = max(1, (int) ceil($totalFiltered / $perPage));
        $page = max(1, min($lastPage, (int) $request->input('page', 1)));
        $offset = ($page - 1) * $perPage;
        $paginatedItems = array_slice($filteredItems, $offset, $perPage);

        $response = [
            'success' => true,
            'items' => $paginatedItems,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $totalFiltered,
                'last_page' => $lastPage,
                'from' => $totalFiltered > 0 ? $offset + 1 : 0,
                'to' => min($offset + $perPage, $totalFiltered),
            ],
            'summary' => [
                'total_skus' => count($items),
                'total_qty' => round($totalQty, 2),
                'total_locations' => count($locationsSet),
            ],
        ];

        if ($request->boolean('include_meta', true)) {
            $response['all_items_meta'] = $allItemsMeta;
        }

        return response()->json($response);
    }

    /**
     * Execute Stock Movement (Store-to-Store and/or Location-to-Location).
     */
    public function store(Request $request)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $storeLocationIds = array_values(array_filter(array_map('intval', (array) $request->input('store_location_ids', []))));
        if (empty($storeLocationIds)) {
            return response()->json(['success' => false, 'message' => 'Please select at least one source store location.'], 422);
        }

        $fromStoreTypeId = $request->filled('from_store_type_id') ? (int) $request->from_store_type_id : null;
        $toStoreTypeId = $request->filled('to_store_type_id') ? (int) $request->to_store_type_id : null;
        $targetLocationMode = $request->input('target_location_mode', 'same');
        $customTargetLocationId = $request->filled('target_location_id') ? (int) $request->target_location_id : null;

        if ($targetLocationMode === 'custom' && !$customTargetLocationId) {
            return response()->json(['success' => false, 'message' => 'Please select a target store location.'], 422);
        }

        if (!$toStoreTypeId && $targetLocationMode === 'same') {
            return response()->json(['success' => false, 'message' => 'Please select a To Store Type or choose a Custom Target Location.'], 422);
        }

        $brandId = $request->filled('brand_id') ? (int) $request->brand_id : null;
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->warehouse_id : null;

        $requestedQtyMap = [];
        foreach ((array) $request->input('selected_items', []) as $sel) {
            if (!empty($sel['row_key'])) {
                $requestedQtyMap[(string) $sel['row_key']] = round((float) ($sel['move_qty'] ?? 0), 2);
            }
        }
        $selectedKeys = array_filter((array) $request->input('selected_keys', []));

        if (empty($requestedQtyMap) && empty($selectedKeys)) {
            return response()->json(['success' => false, 'message' => 'Please select at least one item row to move.'], 422);
        }

        $movementDate = $request->input('movement_date') ?: now()->toDateString();
        $remarksInput = trim((string) $request->input('remarks', ''));
        $excludeStoreTypeId = (!$fromStoreTypeId && $toStoreTypeId && $targetLocationMode === 'same')
            ? $toStoreTypeId
            : null;

        try {
            $result = DB::transaction(function () use (
                $storeLocationIds,
                $fromStoreTypeId,
                $toStoreTypeId,
                $excludeStoreTypeId,
                $brandId,
                $warehouseId,
                $requestedQtyMap,
                $selectedKeys,
                $targetLocationMode,
                $customTargetLocationId,
                $movementDate,
                $remarksInput
            ) {
                $lockQuery = StockEntryItem::whereNull('deleted_at')
                    ->where('stock_type', 'finished_goods')
                    ->whereIn('store_location_id', $storeLocationIds);

                if ($fromStoreTypeId) {
                    $lockQuery->whereRaw('COALESCE(store_type_id, 3) = ?', [$fromStoreTypeId]);
                } elseif ($excludeStoreTypeId) {
                    $lockQuery->where(function ($q) use ($excludeStoreTypeId) {
                        $q->whereNull('store_type_id')
                          ->orWhere('store_type_id', '!=', $excludeStoreTypeId);
                    });
                }
                if ($brandId) {
                    $lockQuery->where('brand_id', $brandId);
                }
                if ($warehouseId) {
                    $lockQuery->where('warehouse_id', $warehouseId);
                }
                $lockQuery->lockForUpdate()->pluck('id');

                $rows = $this->queryAvailableLocationStock($storeLocationIds, $fromStoreTypeId, $excludeStoreTypeId, $brandId, $warehouseId);
                $selectedKeyMap = !empty($selectedKeys) ? array_flip($selectedKeys) : null;

                $toMove = [];
                $totalQty = 0.0;
                $locationNames = [];

                foreach ($rows as $row) {
                    $avail = round((float) $row->available_qty, 2);
                    if ($avail <= 0) {
                        continue;
                    }

                    $rowKey = $this->buildRowKey($row);
                    if (!empty($requestedQtyMap)) {
                        if (!array_key_exists($rowKey, $requestedQtyMap)) {
                            continue;
                        }
                        $moveQty = $requestedQtyMap[$rowKey];
                        if ($moveQty <= 0) {
                            return ['error' => "Move qty must be greater than 0 for {$row->art_no} ({$row->size})."];
                        }
                        if ($moveQty > $avail + 0.0001) {
                            return ['error' => "Move qty ({$moveQty}) exceeds available qty ({$avail}) for {$row->art_no} ({$row->size}) in {$row->store_location}."];
                        }
                    } else {
                        if ($selectedKeyMap !== null && !isset($selectedKeyMap[$rowKey])) {
                            continue;
                        }
                        $moveQty = $avail;
                    }

                    $resolvedTargetStoreId = $toStoreTypeId ?: (int) $row->source_store_type_id;
                    $resolvedTargetLocId = ($targetLocationMode === 'custom' && $customTargetLocationId)
                        ? $customTargetLocationId
                        : (int) $row->store_location_id;

                    if ($resolvedTargetStoreId === (int) $row->source_store_type_id && $resolvedTargetLocId === (int) $row->store_location_id) {
                        return ['error' => "Source and target store/location cannot be identical for {$row->art_no} ({$row->size}) in {$row->store_location}."];
                    }

                    $row->avail_qty = $avail;
                    $row->move_qty = $moveQty;
                    $row->target_store_type_id = $resolvedTargetStoreId;
                    $row->target_location_id = $resolvedTargetLocId;
                    $toMove[] = $row;
                    $totalQty += $moveQty;
                    $locationNames[$row->store_location] = true;
                }

                if (empty($toMove)) {
                    return ['empty' => true];
                }

                $firstWarehouseId = $warehouseId ?: ($toMove[0]->warehouse_id ?: null);
                $firstSourceStoreId = $fromStoreTypeId ?: (int) ($toMove[0]->source_store_type_id ?: 3);
                $firstTargetStoreId = $toStoreTypeId ?: $firstSourceStoreId;
                $movementType = ($firstSourceStoreId !== $firstTargetStoreId) ? 'store_conversion' : 'location_transfer';

                $locSummary = implode(', ', array_slice(array_keys($locationNames), 0, 5));
                if (count($locationNames) > 5) {
                    $locSummary .= ' (+' . (count($locationNames) - 5) . ' more)';
                }

                $smPrefix = 'SM-' . date('Ymd', strtotime($movementDate)) . '-';
                $smCount = StockMovement::withTrashed()
                    ->where('movement_no', 'like', $smPrefix . '%')
                    ->count();
                $movementNo = $smPrefix . str_pad((string) ($smCount + 1), 4, '0', STR_PAD_LEFT);

                $sePrefix = 'SE-MOV-' . date('Ymd', strtotime($movementDate)) . '-';
                $seCount = StockEntry::withTrashed()
                    ->where('stock_entry_no', 'like', $sePrefix . '%')
                    ->count();
                $outEntryNo = $sePrefix . str_pad((string) ($seCount + 1), 4, '0', STR_PAD_LEFT);
                $inEntryNo = $sePrefix . str_pad((string) ($seCount + 2), 4, '0', STR_PAD_LEFT);

                $baseRemarks = "Stock Movement {$movementNo} [{$locSummary}]";
                if ($remarksInput !== '') {
                    $baseRemarks .= ' - ' . $remarksInput;
                }

                $outEntry = StockEntry::create([
                    'stock_entry_no' => $outEntryNo,
                    'stock_date' => $movementDate,
                    'entry_type' => 'Stock Conversion',
                    'warehouse_id' => $firstWarehouseId,
                    'store_type_id' => $firstSourceStoreId,
                    'reference_document' => $movementNo,
                    'remarks' => $baseRemarks . ' (OUT)',
                    'status' => 'Posted',
                    'created_by' => auth()->id() ?? 1,
                ]);

                $inEntry = StockEntry::create([
                    'stock_entry_no' => $inEntryNo,
                    'stock_date' => $movementDate,
                    'entry_type' => 'Stock Conversion',
                    'warehouse_id' => $firstWarehouseId,
                    'store_type_id' => $firstTargetStoreId,
                    'to_store_location_id' => ($targetLocationMode === 'custom' ? $customTargetLocationId : null),
                    'reference_document' => $movementNo,
                    'remarks' => $baseRemarks . ' (IN)',
                    'status' => 'Posted',
                    'created_by' => auth()->id() ?? 1,
                ]);

                $movement = StockMovement::create([
                    'movement_no' => $movementNo,
                    'movement_date' => $movementDate,
                    'movement_type' => $movementType,
                    'warehouse_id' => $firstWarehouseId,
                    'brand_id' => $brandId,
                    'from_store_type_id' => $firstSourceStoreId,
                    'to_store_type_id' => $firstTargetStoreId,
                    'target_location_mode' => $targetLocationMode,
                    'to_store_location_id' => ($targetLocationMode === 'custom' ? $customTargetLocationId : null),
                    'out_stock_entry_id' => $outEntry->id,
                    'in_stock_entry_id' => $inEntry->id,
                    'total_qty' => round($totalQty, 2),
                    'total_skus' => count($toMove),
                    'status' => 'Posted',
                    'remarks' => $remarksInput !== '' ? $remarksInput : "Stock Movement ({$locSummary})",
                    'created_by' => auth()->id() ?? 1,
                ]);

                foreach ($toMove as $row) {
                    $qty = round((float) $row->move_qty, 2);

                    $commonAttrs = [
                        'stock_type' => 'finished_goods',
                        'art_no' => $row->art_no,
                        'finished_item_code' => $row->finished_item_code,
                        'sku' => $row->sku,
                        'barcode' => $row->barcode,
                        'style_id' => $row->style_id,
                        'brand_id' => $row->brand_id,
                        'sleeve_type' => $row->sleeve_type,
                        'size' => $row->size,
                        'color_id' => $row->color_id,
                        'uom_id' => $row->uom_id,
                        'store_category_id' => $row->store_category_id,
                        'fabric_type_id' => $row->fabric_type_id,
                        'fit_id' => $row->fit_id,
                        'fabric_width_id' => $row->fabric_width_id,
                        'warehouse_id' => $row->warehouse_id,
                        'price' => $row->price,
                    ];

                    StockEntryItem::create(array_merge($commonAttrs, [
                        'stock_entry_id' => $outEntry->id,
                        'store_type_id' => $row->source_store_type_id,
                        'store_location_id' => $row->store_location_id,
                        'qty_in' => 0,
                        'qty_out' => $qty,
                    ]));

                    StockEntryItem::create(array_merge($commonAttrs, [
                        'stock_entry_id' => $inEntry->id,
                        'store_type_id' => $row->target_store_type_id,
                        'store_location_id' => $row->target_location_id,
                        'qty_in' => $qty,
                        'qty_out' => 0,
                    ]));

                    StockMovementItem::create([
                        'stock_movement_id' => $movement->id,
                        'warehouse_id' => $row->warehouse_id,
                        'from_store_type_id' => $row->source_store_type_id,
                        'to_store_type_id' => $row->target_store_type_id,
                        'from_store_location_id' => $row->store_location_id,
                        'to_store_location_id' => $row->target_location_id,
                        'brand_id' => $row->brand_id,
                        'style_id' => $row->style_id,
                        'art_no' => $row->art_no,
                        'finished_item_code' => $row->finished_item_code,
                        'sku' => $row->sku,
                        'barcode' => $row->barcode,
                        'size' => $row->size,
                        'sleeve_type' => $row->sleeve_type,
                        'color_id' => $row->color_id,
                        'uom_id' => $row->uom_id,
                        'store_category_id' => $row->store_category_id,
                        'fabric_type_id' => $row->fabric_type_id,
                        'fit_id' => $row->fit_id,
                        'fabric_width_id' => $row->fabric_width_id,
                        'price' => $row->price,
                        'available_qty' => $row->avail_qty,
                        'move_qty' => $qty,
                    ]);
                }

                $summaryData = [
                    'empty' => false,
                    'movement_id' => $movement->id,
                    'movement_no' => $movementNo,
                    'out_entry_id' => $outEntry->id,
                    'out_entry_no' => $outEntryNo,
                    'in_entry_id' => $inEntry->id,
                    'in_entry_no' => $inEntryNo,
                    'total_qty' => round($totalQty, 2),
                    'total_skus' => count($toMove),
                    'total_locations' => count($locationNames),
                ];

                $userName = createdByName(auth()->id());
                addLog(
                    'create',
                    'Stock Movement',
                    'stock_movements',
                    $movement->id,
                    null,
                    $summaryData,
                    "Stock Movement {$movementNo} ({$summaryData['total_qty']} pcs, {$summaryData['total_skus']} SKUs) Created by {$userName}"
                );

                return $summaryData;
            });

            if (!empty($result['error'])) {
                return response()->json(['success' => false, 'message' => $result['error']], 422);
            }

            if (!empty($result['empty'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'No movable stock found for the selected locations/items.',
                ], 422);
            }

            $successMsg = "Stock transferred / converted successfully! Movement {$result['movement_no']}: {$result['total_qty']} pcs ({$result['total_skus']} SKUs across {$result['total_locations']} locations).";
            session()->flash('success', $successMsg);

            return response()->json([
                'success' => true,
                'message' => $successMsg,
                'redirect_url' => route('stock_movements.index'),
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Stock movement failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * View a single Stock Movement's details.
     */
    public function show($id)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('view stock-entry-finished-goods') && !auth()->user()->can('create stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $movement = StockMovement::with([
            'brand',
            'warehouse',
            'fromStoreType',
            'toStoreType',
            'toStoreLocation',
            'outStockEntry',
            'inStockEntry',
            'createdBy',
            'items.fromStoreLocation',
            'items.toStoreLocation',
            'items.fromStoreType',
            'items.toStoreType',
            'items.brand',
            'items.style',
        ])->findOrFail($id);

        return view('stock_movements.show', compact('movement'));
    }

    /**
     * Cancel a Posted Stock Movement and soft-delete its linked OUT/IN StockEntries.
     */
    public function cancel($id)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $movement = StockMovement::findOrFail($id);
        if ($movement->status === 'Cancelled') {
            return response()->json(['success' => false, 'message' => 'This stock movement is already cancelled.'], 422);
        }

        DB::transaction(function () use ($movement) {
            $entryIds = array_filter([$movement->out_stock_entry_id, $movement->in_stock_entry_id]);
            if (!empty($entryIds)) {
                StockEntryItem::whereIn('stock_entry_id', $entryIds)->delete();
                StockEntry::whereIn('id', $entryIds)->delete();
            }

            $oldData = $movement->toArray();
            $newData = [
                'status' => 'Cancelled',
                'updated_by' => auth()->id() ?? 1,
            ];
            $movement->update($newData);

            $userName = createdByName(auth()->id());
            addLog(
                'cancel',
                'Stock Movement',
                'stock_movements',
                $movement->id,
                $oldData,
                $newData,
                "Stock Movement {$movement->movement_no} Cancelled by {$userName}"
            );
        });

        return response()->json([
            'success' => true,
            'message' => "Stock Movement {$movement->movement_no} has been cancelled and stock restored.",
        ]);
    }

    /**
     * Show Stock Location Audit & Preview page (compare Stock Taking + Billing vs Current Rack Stock).
     */
    public function locationAudit()
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods') && !auth()->user()->can('view stock-entry-finished-goods')) {
            return unauthorizedRedirect();
        }

        $sessions = StockTakingSession::with('brand')
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN status = 'Completed' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get();

        $brands = Brand::active()
            ->where('brand_name', 'not like', '%accessor%')
            ->where('code', 'not like', '%-AS')
            ->whereNotIn('code', ['DAS', 'CAS', 'COM-AS'])
            ->orderBy('brand_name')
            ->get();

        $storeTypes = $this->getActiveFgStoreTypes();

        return view('stock_movements.location_audit', compact('sessions', 'brands', 'storeTypes'));
    }

    /**
     * AJAX preview comparing Expected (Open + Scanned - Billing) vs Actual Current Rack Locations.
     */
    public function locationAuditPreview(Request $request)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods') && !auth()->user()->can('view stock-entry-finished-goods')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $sessionId = (int) $request->input('session_id', 0);
        if (!$sessionId) {
            return response()->json(['success' => false, 'message' => 'Please select a Stock Taking session.'], 422);
        }

        $session = StockTakingSession::find($sessionId);
        if (!$session) {
            return response()->json(['success' => false, 'message' => 'Stock Taking session not found.'], 404);
        }

        $brandId = $request->filled('brand_id') ? (int) $request->input('brand_id') : (int) $session->brand_id;
        $storeTypeId = $request->filled('store_type_id') ? (int) $request->input('store_type_id') : 3;
        $artNoFilter = trim((string) $request->input('art_no', ''));
        $onlyMismatches = $request->boolean('only_mismatches');

        $itemsQuery = StockTakingItem::where('session_id', $session->id);
        if ($artNoFilter !== '') {
            $itemsQuery->where(function ($q) use ($artNoFilter) {
                $q->where('art_no', 'like', "%{$artNoFilter}%")
                  ->orWhere('sku', 'like', "%{$artNoFilter}%");
            });
        }
        $sessionItems = $itemsQuery->orderBy('art_no')->orderBy('size')->get();

        $openStockMap = FgStockTakingController::getSessionOpenStockMap($session);

        // 1. Physical scan logs per item & location
        $scanLogs = DB::table('stock_taking_scan_logs as l')
            ->leftJoin('store_locations as sl', 'sl.id', '=', 'l.store_location_id')
            ->where('l.session_id', $session->id)
            ->whereIn('l.scan_status', ['matched', 'excess'])
            ->select(
                'l.stock_taking_item_id',
                DB::raw("COALESCE(NULLIF(TRIM(sl.store_location), ''), 'Unassigned') as loc_name"),
                DB::raw('SUM(l.qty) as qty')
            )
            ->groupBy('l.stock_taking_item_id', 'loc_name')
            ->get();

        $scanLocByItem = [];
        foreach ($scanLogs as $sl) {
            $q = round((float) $sl->qty, 2);
            if ($q > 0 && $sl->loc_name !== 'Unassigned') {
                $scanLocByItem[$sl->stock_taking_item_id][$sl->loc_name] = ($scanLocByItem[$sl->stock_taking_item_id][$sl->loc_name] ?? 0) + $q;
            }
        }

        // 2. Billing qty since session started_at (non-cancelled invoices)
        $sessionStartDate = $session->started_at
            ? \Carbon\Carbon::parse($session->started_at)->toDateString()
            : ($session->created_at ? \Carbon\Carbon::parse($session->created_at)->toDateString() : date('Y-m-d'));

        $billedBySku = DB::table('sales_invoice_items as sii')
            ->join('sales_invoices as si', 'si.id', '=', 'sii.sales_invoice_id')
            ->whereNull('si.deleted_at')
            ->whereNull('sii.deleted_at')
            ->whereRaw("COALESCE(si.invoice_status, '') != 'Cancelled'")
            ->where('si.inv_date', '>=', $sessionStartDate)
            ->groupBy('sii.sku')
            ->select('sii.sku', DB::raw('ROUND(SUM(sii.quantity), 2) as billed_qty'))
            ->pluck('billed_qty', 'sku')
            ->all();

        $movedQuery = DB::table('stock_entry_items as sei')
            ->join('stock_entries as se', 'sei.stock_entry_id', '=', 'se.id')
            ->whereNull('se.deleted_at')
            ->whereNull('sei.deleted_at')
            ->where('sei.stock_type', 'finished_goods')
            ->whereRaw('COALESCE(sei.store_type_id, 3) != 3')
            ->where('se.stock_date', '>=', $sessionStartDate);
        if ($brandId > 0) {
            $movedQuery->where('sei.brand_id', $brandId);
        }
        $movedBySku = $movedQuery
            ->groupBy('sei.sku')
            ->select('sei.sku', DB::raw('ROUND(SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)), 2) as moved_qty'))
            ->pluck('moved_qty', 'sku')
            ->all();

        // 3. Actual current rack stock (excluding S1) per SKU & location
        $actualQuery = DB::table('stock_entry_items as sei')
            ->join('stock_entries as se', 'sei.stock_entry_id', '=', 'se.id')
            ->leftJoin('store_locations as sl', 'sei.store_location_id', '=', 'sl.id')
            ->whereNull('se.deleted_at')
            ->whereNull('sei.deleted_at')
            ->where('sei.stock_type', 'finished_goods')
            ->whereRaw("COALESCE(sl.store_location, '') != 'S1'");

        if ($brandId > 0) {
            $actualQuery->where('sei.brand_id', $brandId);
        }
        if ($storeTypeId > 0) {
            $actualQuery->whereRaw('COALESCE(sei.store_type_id, 3) = ?', [$storeTypeId]);
        }

        $actualRows = $actualQuery
            ->groupBy('sei.sku', 'sl.store_location')
            ->select(
                'sei.sku',
                DB::raw("COALESCE(NULLIF(TRIM(sl.store_location), ''), 'Unassigned') as loc_name"),
                DB::raw('ROUND(SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)), 2) as net_qty')
            )
            ->havingRaw('ABS(SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0))) > 0.0001')
            ->get();

        $actualTotalBySku = [];
        $actualLocsBySku = [];
        foreach ($actualRows as $ar) {
            $q = round((float) $ar->net_qty, 2);
            $actualTotalBySku[$ar->sku] = round(($actualTotalBySku[$ar->sku] ?? 0) + $q, 2);
            $actualLocsBySku[$ar->sku][$ar->loc_name] = round(($actualLocsBySku[$ar->sku][$ar->loc_name] ?? 0) + $q, 2);
        }

        $rows = [];
        $matchedCount = 0;
        $qtyMismatchCount = 0;
        $locMismatchCount = 0;
        $totalExpectedRemaining = 0.0;
        $totalActualRack = 0.0;

        foreach ($sessionItems as $it) {
            $openQty = round(FgStockTakingController::lookupOpenStockQty($openStockMap, $it->art_no, $it->sku, $it->size, $it->sleeve_type, $brandId), 2);
            $scannedQty = round((float) $it->scanned_qty, 2);
            $finalizedExpected = round($openQty + $scannedQty, 2);
            $billedQty = round((float) ($billedBySku[$it->sku] ?? 0), 2);
            $movedQty = round((float) ($movedBySku[$it->sku] ?? 0), 2);
            $expectedRemaining = round($finalizedExpected - $billedQty - $movedQty, 2);
            $actualRack = round((float) ($actualTotalBySku[$it->sku] ?? 0), 2);
            $diffQty = round($actualRack - $expectedRemaining, 2);

            // Build expected locations map (Open + Scanned), then scale to Expected Remaining (after Billed & Moved)
            $rawExpectedLocs = $scanLocByItem[$it->id] ?? [];
            $openLocs = FgStockTakingController::lookupOpenStockLocations($openStockMap, $it->art_no, $it->sku, $it->size, $it->sleeve_type, $brandId);
            foreach ($openLocs as $locName => $oQty) {
                $locName = trim((string) $locName);
                if ($locName !== '' && $locName !== 'Unassigned' && (float) $oQty > 0) {
                    $rawExpectedLocs[$locName] = round(($rawExpectedLocs[$locName] ?? 0) + (float) $oQty, 2);
                }
            }
            $expectedLocs = [];
            if ($expectedRemaining > 0.0001 && !empty($rawExpectedLocs)) {
                $expectedLocs = FgStockTakingController::allocateWholeUnitsProportionally($expectedRemaining, $rawExpectedLocs);
            }
            ksort($expectedLocs);

            $actualLocs = $actualLocsBySku[$it->sku] ?? [];
            ksort($actualLocs);

            $locsMatch = ($expectedLocs == $actualLocs);
            if (abs($diffQty) > 0.0001) {
                $status = 'qty_mismatch';
                $qtyMismatchCount++;
            } elseif (!$locsMatch) {
                $status = 'location_mismatch';
                $locMismatchCount++;
            } else {
                $status = 'matched';
                $matchedCount++;
            }

            $totalExpectedRemaining += $expectedRemaining;
            $totalActualRack += $actualRack;

            if ($onlyMismatches && $status === 'matched') {
                continue;
            }

            $rows[] = [
                'art_no' => $it->art_no ?: '-',
                'sku' => $it->sku ?: '-',
                'size' => $it->size ?: '-',
                'sleeve_type' => $it->sleeve_type ?: '-',
                'system_qty' => round((float) $it->system_qty, 2),
                'open_qty' => $openQty,
                'scanned_qty' => $scannedQty,
                'finalized_expected' => $finalizedExpected,
                'billed_qty' => $billedQty,
                'moved_qty' => $movedQty,
                'expected_remaining' => $expectedRemaining,
                'actual_rack' => $actualRack,
                'diff_qty' => $diffQty,
                'expected_locations' => $expectedLocs,
                'actual_locations' => $actualLocs,
                'status' => $status,
            ];
        }

        return response()->json([
            'success' => true,
            'session' => [
                'id' => $session->id,
                'session_no' => $session->session_no,
                'started_date' => $sessionStartDate,
                'status' => $session->status,
            ],
            'items' => $rows,
            'summary' => [
                'total_skus' => $sessionItems->count(),
                'matched_skus' => $matchedCount,
                'qty_mismatch_skus' => $qtyMismatchCount,
                'location_mismatch_skus' => $locMismatchCount,
                'total_expected_remaining' => round($totalExpectedRemaining, 2),
                'total_actual_rack' => round($totalActualRack, 2),
                'net_diff' => round($totalActualRack - $totalExpectedRemaining, 2),
            ],
        ]);
    }

    /**
     * Sync actual rack stock locations to match Expected (Open + Scanned - Billed).
     */
    public function syncLocationAudit(Request $request)
    {
        if (auth()->check() && auth()->id() != 1 && !auth()->user()->can('create stock-entry-finished-goods')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $sessionId = (int) $request->input('session_id', 0);
        if (!$sessionId) {
            return response()->json(['success' => false, 'message' => 'Please select a Stock Taking session.'], 422);
        }

        $session = StockTakingSession::with('brand')->find($sessionId);
        if (!$session) {
            return response()->json(['success' => false, 'message' => 'Stock Taking session not found.'], 404);
        }

        $brandId = $request->filled('brand_id') ? (int) $request->input('brand_id') : (int) $session->brand_id;
        $storeTypeId = $request->filled('store_type_id') ? (int) $request->input('store_type_id') : 3;
        $syncMode = $request->input('sync_mode', 'all_mismatches'); // all_mismatches | location_only
        $skusFilter = array_values(array_filter((array) $request->input('skus', [])));

        // Replace previous Stock Location Audit Sync entry for this session when syncing full session
        $replacedCount = 0;
        if (empty($skusFilter)) {
            $prevEntryIds = StockEntry::whereNull('deleted_at')
                ->where('reference_document', $session->session_no)
                ->where('remarks', 'like', 'Stock Location Audit Sync%')
                ->pluck('id')
                ->all();
            if (!empty($prevEntryIds)) {
                $replacedCount = count($prevEntryIds);
                StockEntryItem::whereIn('stock_entry_id', $prevEntryIds)->delete();
                StockEntry::whereIn('id', $prevEntryIds)->delete();
            }
        }

        $itemsQuery = StockTakingItem::where('session_id', $session->id);
        if (!empty($skusFilter)) {
            $itemsQuery->whereIn('sku', $skusFilter);
        }
        $sessionItems = $itemsQuery->orderBy('art_no')->orderBy('size')->get();

        $openStockMap = FgStockTakingController::getSessionOpenStockMap($session);

        $scanLogs = DB::table('stock_taking_scan_logs as l')
            ->leftJoin('store_locations as sl', 'sl.id', '=', 'l.store_location_id')
            ->where('l.session_id', $session->id)
            ->whereIn('l.scan_status', ['matched', 'excess'])
            ->select(
                'l.stock_taking_item_id',
                DB::raw("COALESCE(NULLIF(TRIM(sl.store_location), ''), 'Unassigned') as loc_name"),
                DB::raw('SUM(l.qty) as qty')
            )
            ->groupBy('l.stock_taking_item_id', 'loc_name')
            ->get();

        $scanLocByItem = [];
        foreach ($scanLogs as $sl) {
            $q = round((float) $sl->qty, 2);
            if ($q > 0 && $sl->loc_name !== 'Unassigned') {
                $scanLocByItem[$sl->stock_taking_item_id][$sl->loc_name] = ($scanLocByItem[$sl->stock_taking_item_id][$sl->loc_name] ?? 0) + $q;
            }
        }

        $sessionStartDate = $session->started_at
            ? \Carbon\Carbon::parse($session->started_at)->toDateString()
            : ($session->created_at ? \Carbon\Carbon::parse($session->created_at)->toDateString() : date('Y-m-d'));

        $billedBySku = DB::table('sales_invoice_items as sii')
            ->join('sales_invoices as si', 'si.id', '=', 'sii.sales_invoice_id')
            ->whereNull('si.deleted_at')
            ->whereNull('sii.deleted_at')
            ->whereRaw("COALESCE(si.invoice_status, '') != 'Cancelled'")
            ->where('si.inv_date', '>=', $sessionStartDate)
            ->groupBy('sii.sku')
            ->select('sii.sku', DB::raw('ROUND(SUM(sii.quantity), 2) as billed_qty'))
            ->pluck('billed_qty', 'sku')
            ->all();

        $movedQuery = DB::table('stock_entry_items as sei')
            ->join('stock_entries as se', 'sei.stock_entry_id', '=', 'se.id')
            ->whereNull('se.deleted_at')
            ->whereNull('sei.deleted_at')
            ->where('sei.stock_type', 'finished_goods')
            ->whereRaw('COALESCE(sei.store_type_id, 3) != 3')
            ->where('se.stock_date', '>=', $sessionStartDate);
        if ($brandId > 0) {
            $movedQuery->where('sei.brand_id', $brandId);
        }
        $movedBySku = $movedQuery
            ->groupBy('sei.sku')
            ->select('sei.sku', DB::raw('ROUND(SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)), 2) as moved_qty'))
            ->pluck('moved_qty', 'sku')
            ->all();

        $actualQuery = DB::table('stock_entry_items as sei')
            ->join('stock_entries as se', 'sei.stock_entry_id', '=', 'se.id')
            ->leftJoin('store_locations as sl', 'sei.store_location_id', '=', 'sl.id')
            ->whereNull('se.deleted_at')
            ->whereNull('sei.deleted_at')
            ->where('sei.stock_type', 'finished_goods')
            ->whereRaw("COALESCE(sl.store_location, '') != 'S1'");

        if ($brandId > 0) {
            $actualQuery->where('sei.brand_id', $brandId);
        }
        if ($storeTypeId > 0) {
            $actualQuery->whereRaw('COALESCE(sei.store_type_id, 3) = ?', [$storeTypeId]);
        }

        $actualRows = $actualQuery
            ->groupBy('sei.sku', 'sl.store_location')
            ->select(
                'sei.sku',
                DB::raw("COALESCE(NULLIF(TRIM(sl.store_location), ''), 'Unassigned') as loc_name"),
                DB::raw('ROUND(SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0)), 2) as net_qty')
            )
            ->havingRaw('ABS(SUM(COALESCE(sei.qty_in, 0) - COALESCE(sei.qty_out, 0))) > 0.0001')
            ->get();

        $actualLocsBySku = [];
        foreach ($actualRows as $ar) {
            $q = round((float) $ar->net_qty, 2);
            $actualLocsBySku[$ar->sku][$ar->loc_name] = round(($actualLocsBySku[$ar->sku][$ar->loc_name] ?? 0) + $q, 2);
        }

        $locationIdByName = StoreLocation::whereNull('deleted_at')
            ->pluck('id', 'store_location')
            ->mapWithKeys(fn ($id, $name) => [trim((string) $name) => (int) $id])
            ->all();

        $adjustments = [];
        $syncedSkus = [];

        foreach ($sessionItems as $it) {
            $openQty = round(FgStockTakingController::lookupOpenStockQty($openStockMap, $it->art_no, $it->sku, $it->size, $it->sleeve_type, $brandId), 2);
            $scannedQty = round((float) $it->scanned_qty, 2);
            $finalizedExpected = round($openQty + $scannedQty, 2);
            $billedQty = round((float) ($billedBySku[$it->sku] ?? 0), 2);
            $movedQty = round((float) ($movedBySku[$it->sku] ?? 0), 2);
            $expectedRemaining = max(0.0, round($finalizedExpected - $billedQty - $movedQty, 2));

            $expectedLocs = $scanLocByItem[$it->id] ?? [];
            $openLocs = FgStockTakingController::lookupOpenStockLocations($openStockMap, $it->art_no, $it->sku, $it->size, $it->sleeve_type, $brandId);
            foreach ($openLocs as $locName => $oQty) {
                $locName = trim((string) $locName);
                if ($locName !== '' && $locName !== 'Unassigned' && (float) $oQty > 0) {
                    $expectedLocs[$locName] = round(($expectedLocs[$locName] ?? 0) + (float) $oQty, 2);
                }
            }

            $targetLocs = [];
            if ($expectedRemaining > 0.0001 && !empty($expectedLocs)) {
                $targetLocs = FgStockTakingController::allocateWholeUnitsProportionally($expectedRemaining, $expectedLocs);
            }

            $actualLocs = $actualLocsBySku[$it->sku] ?? [];
            $actualTotal = round(array_sum($actualLocs), 2);
            $diffTotal = round($actualTotal - $expectedRemaining, 2);

            if ($syncMode === 'location_only' && abs($diffTotal) > 0.0001) {
                continue;
            }

            ksort($targetLocs);
            ksort($actualLocs);
            if ($targetLocs == $actualLocs) {
                continue;
            }

            $allLocNames = array_unique(array_merge(array_keys($actualLocs), array_keys($targetLocs)));
            $skuHasDelta = false;
            foreach ($allLocNames as $locName) {
                if ($locName === 'Unassigned' || !isset($locationIdByName[$locName])) {
                    continue;
                }
                $actQ = round((float) ($actualLocs[$locName] ?? 0), 2);
                $tgtQ = round((float) ($targetLocs[$locName] ?? 0), 2);
                $delta = round($tgtQ - $actQ, 2);
                if (abs($delta) <= 0.0001) {
                    continue;
                }
                $skuHasDelta = true;
                $adjustments[] = [
                    'item' => $it,
                    'store_location_id' => $locationIdByName[$locName],
                    'qty_in' => $delta > 0 ? $delta : 0.0,
                    'qty_out' => $delta < 0 ? abs($delta) : 0.0,
                ];
            }

            if ($skuHasDelta) {
                $syncedSkus[$it->sku] = true;
            }
        }

        if (empty($adjustments)) {
            return response()->json([
                'success' => false,
                'message' => 'No rack location adjustments needed for the selected criteria.',
            ], 422);
        }

        $entryNo = DB::transaction(function () use ($session, $brandId, $storeTypeId, $adjustments) {
            $lastEntry = StockEntry::where('stock_entry_no', 'REGEXP', '^SE[0-9]+$')
                ->orderByRaw('CAST(SUBSTRING(stock_entry_no, 3) AS UNSIGNED) DESC')
                ->first();
            $nextNumber = $lastEntry ? (int) substr($lastEntry->stock_entry_no, 2) + 1 : 1;
            $nextStockNo = 'SE' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);

            $warehouseId = $session->warehouse_id ? (int) $session->warehouse_id : null;
            $targetStoreTypeId = $storeTypeId > 0 ? $storeTypeId : ($session->store_type_id ?: 3);

            $entry = StockEntry::create([
                'stock_entry_no' => $nextStockNo,
                'stock_date' => now()->toDateString(),
                'entry_type' => 'Finished Goods',
                'warehouse_id' => $warehouseId,
                'store_type_id' => $targetStoreTypeId,
                'reference_document' => $session->session_no,
                'remarks' => "Stock Location Audit Sync ({$session->session_no} - {$session->brand?->brand_name})",
                'status' => 'Posted',
                'created_by' => auth()->id(),
            ]);

            $sampleBySku = StockEntryItem::whereIn('sku', collect($adjustments)->pluck('item.sku')->unique()->values())
                ->whereNull('deleted_at')
                ->orderByDesc('id')
                ->get()
                ->keyBy('sku');

            foreach ($adjustments as $adj) {
                $it = $adj['item'];
                $ref = $sampleBySku->get($it->sku);
                StockEntryItem::create([
                    'stock_entry_id' => $entry->id,
                    'stock_type' => 'finished_goods',
                    'warehouse_id' => $warehouseId ?: ($ref->warehouse_id ?? null),
                    'store_type_id' => $targetStoreTypeId,
                    'store_location_id' => $adj['store_location_id'],
                    'brand_id' => $brandId ?: ($ref->brand_id ?? null),
                    'style_id' => $it->style_id ?: ($ref->style_id ?? null),
                    'art_no' => $it->art_no,
                    'finished_item_code' => $it->finished_item_code ?: ($ref->finished_item_code ?? null),
                    'sku' => $it->sku,
                    'barcode' => $ref->barcode ?? $it->sku,
                    'size' => $it->size,
                    'sleeve_type' => $it->sleeve_type,
                    'color_id' => $ref->color_id ?? null,
                    'uom_id' => $ref->uom_id ?? 1,
                    'qty_in' => $adj['qty_in'],
                    'qty_out' => $adj['qty_out'],
                    'price' => $it->rate ?: ($ref->price ?? 0),
                ]);
            }

            $userName = createdByName(auth()->id());
            addLog(
                'create',
                'Stock Movement',
                'stock_entries',
                $entry->id,
                null,
                [
                    'stock_entry_no' => $nextStockNo,
                    'session_no' => $session->session_no,
                    'synced_skus' => count($syncedSkus),
                    'item_rows' => count($adjustments),
                ],
                "Stock Location Audit Sync {$nextStockNo} ({$session->session_no}, " . count($syncedSkus) . " SKUs) Created by {$userName}"
            );

            return $nextStockNo;
        });

        return response()->json([
            'success' => true,
            'stock_entry_no' => $entryNo,
            'synced_skus' => count($syncedSkus),
            'item_rows' => count($adjustments),
            'message' => "Synced " . count($syncedSkus) . " SKU(s) (" . count($adjustments) . " location adjustments) via Stock Entry {$entryNo}.",
        ]);
    }
}
