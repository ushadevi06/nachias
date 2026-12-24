<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Brand;
use App\Models\BrandCategory;
use App\Models\GrnEntry;
use App\Models\GrnEntryItem;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesOrder;
use App\Models\Customer;
use App\Models\StoreType;
use App\Models\StockEntryItem;
use App\Models\StoreLocation;
use App\Models\Warehouse;
use App\Models\WarehouseBrandCapacity;
use App\Exports\BrandwiseFgStockExport;
use App\Exports\StockInwardSalesExport;
use App\Models\Style;
use App\Models\JobCardEntry;
use App\Models\JobCardPendingReason;
use App\Models\ProductionReceipt;
use App\Models\ProductionReceiptItem;
use App\Models\ServiceProvider;
use App\Models\StockTakingSession;
use App\Models\StockTakingItem;
use App\Http\Controllers\FgStockTakingController;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;

class WarehouseReportController extends Controller
{
    public function brandwiseStockDetails($id)
    {
        $brand = Brand::find($id);
        return view('reports.warehouse_report.brandwise_stock_details', compact('id', 'brand'));
    }

    public function index(Request $request)
    {
        $brands = Brand::where('status', 'Active')->get();
        $stores = StoreType::where('status', 'Active')->get();
        $storeLocations = StoreLocation::whereNull('deleted_at')->where('status', 'Active')->orderBy('store_location', 'asc')->get(['id', 'store_location']);
        $warehouses = Warehouse::where('status', 'Active')->orderBy('id', 'desc')->get();
        $customers = Customer::where('status', 'Active')->orderBy('id','desc')->get();
        $serviceProviders = ServiceProvider::where('status', 'Active')->orderBy('name', 'asc')->get(['id', 'name', 'code']);
        $defaultWarehouseId = $warehouses->first()?->id;

        if ($request->ajax()) {
            $activeTab = $request->get('active_tab');

            if ($activeTab == 'warehouse-summary') {
                $selectedWarehouseId = $request->get('warehouse_id', 'all');
                $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
                $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;
                $filterBrandId = $request->get('brand_id');

                $capQuery = WarehouseBrandCapacity::where('status', 'Active');
                if ($selectedWarehouseId != 'all' && !empty($selectedWarehouseId)) {
                    $capQuery->where('warehouse_id', $selectedWarehouseId);
                }
                $capacities = $capQuery->groupBy('brand_id')->select('brand_id', DB::raw('SUM(capacity_pcs) as total_capacity'))->pluck('total_capacity', 'brand_id')->toArray();

                $brandStockQuery = StockEntryItem::where('stock_type', 'finished_goods');

                if ($selectedWarehouseId != 'all' && !empty($selectedWarehouseId)) {
                    $brandStockQuery->where(function($q) use ($selectedWarehouseId) {
                        $q->where('warehouse_id', $selectedWarehouseId)
                          ->orWhereHas('stockEntry', function($se) use ($selectedWarehouseId) {
                              $se->where('warehouse_id', $selectedWarehouseId);
                          });
                    });
                }

                if ($fromDate || $toDate) {
                    $brandStockQuery->where(function($q) use ($fromDate, $toDate) {
                        $q->whereHas('stockEntry', function($se) use ($fromDate, $toDate) {
                            if ($fromDate && $toDate) {
                                $se->whereBetween('stock_date', [$fromDate, $toDate]);
                            } elseif ($fromDate) {
                                $se->where('stock_date', '>=', $fromDate);
                            } elseif ($toDate) {
                                $se->where('stock_date', '<=', $toDate);
                            }
                        })->orWhere(function($sub) use ($fromDate, $toDate) {
                            $sub->whereNull('stock_entry_id');
                            if ($fromDate && $toDate) {
                                $sub->whereBetween(DB::raw('DATE(created_at)'), [$fromDate, $toDate]);
                            } elseif ($fromDate) {
                                $sub->where(DB::raw('DATE(created_at)'), '>=', $fromDate);
                            } elseif ($toDate) {
                                $sub->where(DB::raw('DATE(created_at)'), '<=', $toDate);
                            }
                        });
                    });
                }

                $brandIdsWithStock = $brandStockQuery->distinct()->pluck('brand_id')->toArray();

                $targetBrandIds = array_unique(array_merge(array_keys($capacities), $brandIdsWithStock));
                $brandsQuery = Brand::where('status', 'Active');
                if ($filterBrandId) {
                    $brandsQuery->where('id', $filterBrandId);
                } else {
                    $brandsQuery->whereIn('id', $targetBrandIds);
                }
                $activeBrands = $brandsQuery->orderBy('id','desc')->get();
                $reportData = [];

                $totalCapacity = 0;
                $totalSetwise = 0;
                $totalSingle = 0;
                $totalTotalStock = 0;
                $totalDamage = 0;
                $utilCapacity = 0;
                $utilStock = 0;

                foreach ($activeBrands as $brand) {
                    $capacityPcs = $capacities[$brand->id] ?? 0;

                    $stockItemsQuery = StockEntryItem::where('brand_id', $brand->id)->where('stock_type', 'finished_goods');

                    if ($selectedWarehouseId != 'all' && !empty($selectedWarehouseId)) {
                        $stockItemsQuery->where(function($q) use ($selectedWarehouseId) {
                            $q->where('warehouse_id', $selectedWarehouseId)
                              ->orWhereHas('stockEntry', function($se) use ($selectedWarehouseId) {
                                  $se->where('warehouse_id', $selectedWarehouseId);
                              });
                        });
                    }

                    if ($fromDate || $toDate) {
                        $stockItemsQuery->where(function($q) use ($fromDate, $toDate) {
                            $q->whereHas('stockEntry', function($se) use ($fromDate, $toDate) {
                                if ($fromDate && $toDate) {
                                    $se->whereBetween('stock_date', [$fromDate, $toDate]);
                                } elseif ($fromDate) {
                                    $se->where('stock_date', '>=', $fromDate);
                                } elseif ($toDate) {
                                    $se->where('stock_date', '<=', $toDate);
                                }
                            })->orWhere(function($sub) use ($fromDate, $toDate) {
                                $sub->whereNull('stock_entry_id');
                                if ($fromDate && $toDate) {
                                    $sub->whereBetween(DB::raw('DATE(created_at)'), [$fromDate, $toDate]);
                                } elseif ($fromDate) {
                                    $sub->where(DB::raw('DATE(created_at)'), '>=', $fromDate);
                                } elseif ($toDate) {
                                    $sub->where(DB::raw('DATE(created_at)'), '<=', $toDate);
                                }
                            });
                        });
                    }

                    $stockItems = $stockItemsQuery->with('stockEntry.productionReceipt')->get();

                    $setwiseStock = 0;
                    $singleStoreStock = 0;
                    $damageStock = 0;

                    foreach ($stockItems as $item) {
                        $netQty = (float)($item->qty_in - $item->qty_out);
                        $storeTypeId = $item->store_type_id ?? $item->stockEntry?->store_type_id ?? $item->stockEntry?->productionReceipt?->store_type_id;

                        if ($storeTypeId == 12) {
                            // Single Store Stock (Store Type ID 12)
                            $singleStoreStock += $netQty;
                        } elseif ($storeTypeId == 6) {
                            // Damage Store Stock (Store Type ID 6)
                            $damageStock += $netQty;
                        } else {
                            // Setwise Stock (Store Type ID 3 or Default Finished Goods)
                            $setwiseStock += $netQty;
                        }
                    }

                    $totalStock = $setwiseStock + $singleStoreStock;
                    $utilizationPct = $capacityPcs > 0 ? round(($totalStock / $capacityPcs) * 100, 2) : 0;

                    $totalCapacity += $capacityPcs;
                    $totalSetwise += $setwiseStock;
                    $totalSingle += $singleStoreStock;
                    $totalTotalStock += $totalStock;
                    $totalDamage += $damageStock;

                    // Only count brands with configured capacity towards utilization %
                    if ($capacityPcs > 0) {
                        $utilCapacity += $capacityPcs;
                        $utilStock    += $totalStock;
                    }

                    $reportData[] = [
                        'brand_id' => $brand->id,
                        'brand_name' => $brand->brand_name,
                        'capacity_pcs' => $capacityPcs,
                        'setwise_stock' => $setwiseStock,
                        'single_store_stock' => $singleStoreStock,
                        'total_stock' => $totalStock,
                        'utilization_pct' => $utilizationPct,
                        'damage_stock' => $damageStock,
                    ];
                }

                $totalUtilizationPct = $utilCapacity > 0 ? round(($utilStock / $utilCapacity) * 100, 2) : 0;

                $totals = [
                    'capacity_pcs' => $totalCapacity,
                    'setwise_stock' => $totalSetwise,
                    'single_store_stock' => $totalSingle,
                    'total_stock' => $totalTotalStock,
                    'utilization_pct' => $totalUtilizationPct,
                    'damage_stock' => $totalDamage,
                ];

                return response()->json([
                    'warehouse-summary' => view('reports.warehouse_report.warehouse_summary', compact('reportData', 'totals', 'selectedWarehouseId'))->render()
                ]);
            }

            $tabViews = [
                'brand-stock' => 'reports.warehouse_report.brandwise_stock',
                'brandwise-stock' => 'reports.warehouse_report.brandwise_stock',
                'brand-sales' => 'reports.warehouse_report.brandwise_sales',
                'brandwise-sales' => 'reports.warehouse_report.brandwise_sales',
                'assorted-stock' => 'reports.warehouse_report.assorted_stock',
                'order-dispatch' => 'reports.warehouse_report.order_vs_dispatch',
                'sales-return' => 'reports.warehouse_report.sales_return',
                'white-dhoti' => 'reports.warehouse_report.white_dhoti',
                'dispatch' => 'reports.warehouse_report.dispatch_report',
                'inward' => 'reports.warehouse_report.stock_inward',
                'discount' => 'reports.warehouse_report.regular_discount',
                'damage' => 'reports.warehouse_report.damage_sales_split',
                'urgent-orders' => 'reports.warehouse_report.urgent_orders',
                'brandwise-lost-sales' => 'reports.warehouse_report.brandwise_lost_sales',
                'stock-inward-sales' => 'reports.warehouse_report.stock_inward_sales',
                'job-card-tracking' => 'reports.warehouse_report.job_card_tracking',
            ];

            if ($activeTab && isset($tabViews[$activeTab])) {
                return response()->json([
                    $activeTab => view($tabViews[$activeTab])->render()
                ]);
            }

            $priorityStock = collect([]);
            if ($activeTab == 'priority' || !$activeTab) {
                $priorityStockQuery = StockEntryItem::query()
                    ->select(
                        'art_no',
                        DB::raw('SUM(qty_in - qty_out) as current_stock'),
                        DB::raw('DATEDIFF(NOW(), MIN(created_at)) as ageing_days'),
                        DB::raw('MAX(price) as latest_price'),
                        DB::raw('SUM((qty_in - qty_out) * price) as stock_value')
                    )
                    ->whereNull('deleted_at');

                if ($request->brand_id) {
                    $priorityStockQuery->where('brand_id', $request->brand_id);
                }
                if ($request->store_id) {
                    $priorityStockQuery->where('store_location_id', $request->store_id);
                }

                $priorityStock = $priorityStockQuery->groupBy('art_no')->having('current_stock', '>', 0)->having('ageing_days', '>=', 90)->orderBy('ageing_days', 'desc')->get();

                if ($activeTab == 'priority') {
                    return response()->json([
                        'priority' => view('reports.warehouse_report.priority_stock', compact('priorityStock'))->render()
                    ]);
                }
            }

            return response()->json([
                'sales-return' => view('reports.warehouse_report.sales_return')->render(),
                'white-dhoti' => view('reports.warehouse_report.white_dhoti')->render(),
                'priority' => view('reports.warehouse_report.priority_stock', compact('priorityStock'))->render(),
                'damage' => view('reports.warehouse_report.damage_sales_split')->render(),
                'urgent-orders' => view('reports.warehouse_report.urgent_orders')->render(),
                'brandwise-lost-sales' => view('reports.warehouse_report.brandwise_lost_sales')->render(),
                'stock-inward-sales' => view('reports.warehouse_report.stock_inward_sales')->render(),
            ]);
        }

        $priorityStock = collect([]);

        return view('reports/warehouse_report', compact(
            'priorityStock',
            'brands',
            'stores',
            'storeLocations',
            'warehouses',
            'customers',
            'defaultWarehouseId',
            'serviceProviders'
        ));
    }

    public function getBrandwiseStyles(Request $request)
    {
        $draw = intval($request->draw);
        $start = intval($request->start);
        $rawLen = intval($request->length); $length = ($rawLen > 0 || $rawLen === -1) ? $rawLen : 10;
        $searchVal = $request->search;
        $search = is_array($searchVal) ? ($searchVal['value'] ?? '') : (is_string($searchVal) ? $searchVal : '');

        $brandId = $request->brand_id;
        $agingFilter = $request->aging_filter;
        $warehouseId = ($request->warehouse_id && $request->warehouse_id !== 'all') ? $request->warehouse_id : null;
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;
        
        $stockQuery = StockEntryItem::query()
            ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
            ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
            ->select(
                DB::raw('COALESCE(styles.id, 0) as style_id'),
                DB::raw("COALESCE(styles.style_name, '(No Style)') as style_name"),
                DB::raw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as total_qty'),
                DB::raw('SUM((stock_entry_items.qty_in - stock_entry_items.qty_out) * stock_entry_items.price) as stock_value'),
                DB::raw('ROUND(AVG(DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)))) as avg_stock_days')
            )
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->whereNull('stock_entry_items.deleted_at');

        if ($fromDate || $toDate) {
            if ($fromDate && $toDate) {
                $stockQuery->whereBetween(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), [$fromDate, $toDate]);
            } elseif ($fromDate) {
                $stockQuery->where(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), '>=', $fromDate);
            } elseif ($toDate) {
                $stockQuery->where(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), '<=', $toDate);
            }
        }

        if ($agingFilter === '0-30') {
            $stockQuery->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) <= 30');
        } elseif ($agingFilter === '31-60') {
            $stockQuery->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) BETWEEN 31 AND 60');
        } elseif ($agingFilter === '61-90') {
            $stockQuery->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) BETWEEN 61 AND 90');
        } elseif ($agingFilter === '91+') {
            $stockQuery->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) > 90');
        }

        if ($warehouseId) {
            $stockQuery->where('stock_entry_items.warehouse_id', $warehouseId);
        }

        if ($brandId !== null && $brandId !== '' && $brandId != 0) {
            $stockQuery->where(function($q) use ($brandId) {
                $q->where('stock_entry_items.brand_id', $brandId)
                  ->orWhere(function($q2) use ($brandId) {
                      $q2->whereNull('stock_entry_items.brand_id')
                         ->whereExists(function($sub) use ($brandId) {
                             $sub->select(DB::raw(1))
                                 ->from('brands')
                                 ->where('brands.id', $brandId)
                                 ->whereRaw('stock_entry_items.art_no LIKE CONCAT(brands.code, \'%\')')
                                 ->whereRaw('NOT EXISTS (SELECT 1 FROM brands b2 WHERE stock_entry_items.art_no LIKE CONCAT(b2.code, \'%\') AND LENGTH(b2.code) > LENGTH(brands.code))');
                         });
                  });
            });
        } elseif ($brandId === 0 || $brandId === '0') {
            $stockQuery->whereNull('stock_entry_items.brand_id');
        }

        if ($request->store_id) {
            $stockQuery->where('stock_entry_items.store_location_id', $request->store_id);
        }

        if ($search) {
            $stockQuery->where('styles.style_name', 'like', "%{$search}%");
        }

        $stockQuery->groupBy(DB::raw('COALESCE(styles.id, 0)'), DB::raw("COALESCE(styles.style_name, '(No Style)')"))
                  ->havingRaw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) > 0');

        $recordsTotal = DB::query()->fromSub($stockQuery, 'sub')->count();
        $recordsFiltered = $recordsTotal;

        $totalsRow = DB::query()->fromSub($stockQuery, 'sub')->selectRaw('
            SUM(CASE WHEN total_qty > 0 THEN total_qty ELSE 0 END) as sum_qty, 
            SUM(CASE WHEN stock_value > 0 THEN stock_value ELSE 0 END) as sum_value
        ')->first();
        $totals = [
            'total_qty' => number_format($totalsRow->sum_qty ?? 0, 0),
            'stock_value' => '₹' . number_format($totalsRow->sum_value ?? 0, 2),
        ];

        if ($request->has('order')) {
            $orderColIdx = intval($request->input('order.0.column'));
            $orderDir = $request->input('order.0.dir') === 'desc' ? 'desc' : 'asc';
            $columnsMap = [
                0 => 'styles.style_name',
                1 => 'total_qty',
                2 => 'avg_stock_days',
                3 => 'stock_value',
            ];
            if (isset($columnsMap[$orderColIdx])) {
                $stockQuery->orderBy($columnsMap[$orderColIdx], $orderDir);
            } else {
                $stockQuery->orderBy('styles.style_name', 'asc');
            }
        } else {
            $stockQuery->orderBy('styles.style_name', 'asc');
        }

        if ($length != -1) {
            $stockQuery->skip($start)->take($length);
        }

        $styles = $stockQuery->get();

        if ($draw) {
            $data = [];
            $brandName = $request->brand_name ?? '';

            foreach ($styles as $item) {
                $sId = $item->style_id ?? 0;
                $sName = addslashes($item->style_name);
                $bId = $brandId ?? 0;
                $bNameEsc = addslashes($brandName);

                $avgDays = $item->avg_stock_days;
                if ($avgDays !== null && $item->total_qty > 0) {
                    $d = intval($avgDays);
                    $badgeClass = ($d <= 30) ? 'bg-label-success' : (($d <= 60) ? 'bg-label-info' : (($d <= 90) ? 'bg-label-warning' : 'bg-label-danger'));
                    $daysBadge = '<span class="badge ' . $badgeClass . ' fw-bold">' . $d . ' Days</span>';
                } else {
                    $daysBadge = '-';
                }

                $data[] = [
                    'DT_RowAttr' => [
                        'onclick' => "drillDownToArtNo({$bId}, '" . htmlspecialchars($bNameEsc, ENT_QUOTES) . "', {$sId}, '" . htmlspecialchars($sName, ENT_QUOTES) . "')",
                        'style' => 'cursor: pointer;'
                    ],
                    'brand' => '<strong class="text-uppercase text-primary">' . htmlspecialchars($item->style_name) . '</strong>',
                    'total_qty' => '<span class="badge bg-label-primary fs-6 fw-bold">' . number_format($item->total_qty ?? 0, 0) . '</span>',
                    'stock_days' => $daysBadge,
                    'stock_value' => '₹' . number_format($item->stock_value ?? 0, 2),
                ];
            }

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data' => $data,
                'totals' => $totals,
            ]);
        }

        return response()->json($styles);
    }

    public function getWarehouseSummaryStyles(Request $request)
    {
        $draw = intval($request->draw);
        $start = intval($request->start);
        $rawLen = intval($request->length); $length = ($rawLen > 0 || $rawLen === -1) ? $rawLen : 10;
        $searchVal = $request->search;
        $search = is_array($searchVal) ? ($searchVal['value'] ?? '') : (is_string($searchVal) ? $searchVal : '');

        $brandId = $request->brand_id;
        $warehouseId = $request->warehouse_id ?: 'all';
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;

        if ($warehouseId == 'all') {
            $capacities = WarehouseBrandCapacity::where('brand_id', $brandId)->where('status', 'Active')->groupBy('style_id')->select('style_id', DB::raw('SUM(capacity_pcs) as total_capacity'))->pluck('total_capacity', 'style_id')->toArray();

            $stockStyleQuery = StockEntryItem::where('brand_id', $brandId)->where('stock_type', 'finished_goods')->whereNotNull('style_id');

            if ($fromDate || $toDate) {
                $stockStyleQuery->where(function($q) use ($fromDate, $toDate) {
                    $q->whereHas('stockEntry', function($se) use ($fromDate, $toDate) {
                        if ($fromDate && $toDate) {
                            $se->whereBetween('stock_date', [$fromDate, $toDate]);
                        } elseif ($fromDate) {
                            $se->where('stock_date', '>=', $fromDate);
                        } elseif ($toDate) {
                            $se->where('stock_date', '<=', $toDate);
                        }
                    })->orWhere(function($sub) use ($fromDate, $toDate) {
                        $sub->whereNull('stock_entry_id');
                        if ($fromDate && $toDate) {
                            $sub->whereBetween(DB::raw('DATE(created_at)'), [$fromDate, $toDate]);
                        } elseif ($fromDate) {
                            $sub->where(DB::raw('DATE(created_at)'), '>=', $fromDate);
                        } elseif ($toDate) {
                            $sub->where(DB::raw('DATE(created_at)'), '<=', $toDate);
                        }
                    });
                });
            }

            $stockStyleIds = $stockStyleQuery->distinct()->pluck('style_id')->toArray();
        } else {
            $capacities = WarehouseBrandCapacity::where('warehouse_id', $warehouseId)->where('brand_id', $brandId)->where('status', 'Active')->pluck('capacity_pcs', 'style_id')->toArray();

            $stockStyleQuery = StockEntryItem::where('brand_id', $brandId)
                ->where('stock_type', 'finished_goods')
                ->where(function($q) use ($warehouseId) {
                    $q->where('warehouse_id', $warehouseId)
                      ->orWhereHas('stockEntry', function($se) use ($warehouseId) {
                          $se->where('warehouse_id', $warehouseId);
                      });
                })
                ->whereNotNull('style_id');

            if ($fromDate || $toDate) {
                $stockStyleQuery->where(function($q) use ($fromDate, $toDate) {
                    $q->whereHas('stockEntry', function($se) use ($fromDate, $toDate) {
                        if ($fromDate && $toDate) {
                            $se->whereBetween('stock_date', [$fromDate, $toDate]);
                        } elseif ($fromDate) {
                            $se->where('stock_date', '>=', $fromDate);
                        } elseif ($toDate) {
                            $se->where('stock_date', '<=', $toDate);
                        }
                    })->orWhere(function($sub) use ($fromDate, $toDate) {
                        $sub->whereNull('stock_entry_id');
                        if ($fromDate && $toDate) {
                            $sub->whereBetween(DB::raw('DATE(created_at)'), [$fromDate, $toDate]);
                        } elseif ($fromDate) {
                            $sub->where(DB::raw('DATE(created_at)'), '>=', $fromDate);
                        } elseif ($toDate) {
                            $sub->where(DB::raw('DATE(created_at)'), '<=', $toDate);
                        }
                    });
                });
            }

            $stockStyleIds = $stockStyleQuery->distinct()->pluck('style_id')->toArray();
        }

        $allActiveStyles = Style::where('status', 'Active')->orderBy('style_name', 'asc')->get();

        $configuredStyleIds = array_keys($capacities);
        $targetStyles = $allActiveStyles->filter(function($s) use ($configuredStyleIds, $stockStyleIds) {
            return in_array($s->id, $configuredStyleIds) || in_array($s->id, $stockStyleIds);
        });

        if ($targetStyles->isEmpty()) {
            $targetStyles = $allActiveStyles;
        }

        $hasNullStyleCap = isset($capacities['']) || isset($capacities[null]) || isset($capacities[0]);

        $data = [];
        $totalCapacity = 0;
        $totalSetwise = 0;
        $totalSingle = 0;
        $totalTotalStock = 0;
        $totalDamage = 0;
        $utilCapacity = 0;
        $utilStock = 0;

        foreach ($targetStyles as $style) {
            if ($search && stripos($style->style_name, $search) === false) {
                continue;
            }

            $capPcs = $capacities[$style->id] ?? 0;

            $stockItemsQuery = StockEntryItem::where('brand_id', $brandId)->where('style_id', $style->id)->where('stock_type', 'finished_goods');

            if ($warehouseId != 'all') {
                $stockItemsQuery->where(function($q) use ($warehouseId) {
                    $q->where('warehouse_id', $warehouseId)
                      ->orWhereHas('stockEntry', function($se) use ($warehouseId) {
                          $se->where('warehouse_id', $warehouseId);
                      });
                });
            }

            if ($fromDate || $toDate) {
                $stockItemsQuery->where(function($q) use ($fromDate, $toDate) {
                    $q->whereHas('stockEntry', function($se) use ($fromDate, $toDate) {
                        if ($fromDate && $toDate) {
                            $se->whereBetween('stock_date', [$fromDate, $toDate]);
                        } elseif ($fromDate) {
                            $se->where('stock_date', '>=', $fromDate);
                        } elseif ($toDate) {
                            $se->where('stock_date', '<=', $toDate);
                        }
                    })->orWhere(function($sub) use ($fromDate, $toDate) {
                        $sub->whereNull('stock_entry_id');
                        if ($fromDate && $toDate) {
                            $sub->whereBetween(DB::raw('DATE(created_at)'), [$fromDate, $toDate]);
                        } elseif ($fromDate) {
                            $sub->where(DB::raw('DATE(created_at)'), '>=', $fromDate);
                        } elseif ($toDate) {
                            $sub->where(DB::raw('DATE(created_at)'), '<=', $toDate);
                        }
                    });
                });
            }

            $stockItems = $stockItemsQuery->with('stockEntry.productionReceipt')->get();

            $setwiseStock = 0;
            $singleStoreStock = 0;
            $damageStock = 0;

            foreach ($stockItems as $item) {
                $netQty = (float)($item->qty_in - $item->qty_out);
                $storeTypeId = $item->store_type_id ?? $item->stockEntry?->store_type_id ?? $item->stockEntry?->productionReceipt?->store_type_id;

                if ($storeTypeId == 12) {
                    $singleStoreStock += $netQty;
                } elseif ($storeTypeId == 6) {
                    $damageStock += $netQty;
                } else {
                    $setwiseStock += $netQty;
                }
            }

            $totalStock = $setwiseStock + $singleStoreStock;
            $utilizationPct = $capPcs > 0 ? round(($totalStock / $capPcs) * 100, 2) : 0;
            $badgeClass = $utilizationPct > 95 ? 'bg-danger' : ($utilizationPct > 80 ? 'bg-warning text-dark' : 'bg-primary');

            $totalCapacity += $capPcs;
            $totalSetwise += $setwiseStock;
            $totalSingle += $singleStoreStock;
            $totalTotalStock += $totalStock;
            $totalDamage += $damageStock;

            if ($capPcs > 0) {
                $utilCapacity += $capPcs;
                $utilStock    += $totalStock;
            }

            $data[] = [
                'style_name' => '<strong class="text-uppercase text-dark">' . e($style->style_name) . '</strong>',
                'capacity_pcs' => number_format($capPcs),
                'setwise_stock' => '<span class="text-primary fw-semibold">' . number_format($setwiseStock) . '</span>',
                'single_store_stock' => '<span class="text-info fw-semibold">' . number_format($singleStoreStock) . '</span>',
                'total_stock' => '<span class="fw-bold">' . number_format($totalStock) . '</span>',
                'utilization' => '<span class="badge ' . $badgeClass . ' px-3 py-2 fs-6">' . $utilizationPct . '%</span>',
                'damage_stock' => '<span class="text-danger fw-semibold">' . number_format($damageStock) . '</span>',
            ];
        }

        if ($hasNullStyleCap) {
            $nullCapPcs = $capacities[''] ?? ($capacities[null] ?? ($capacities[0] ?? 0));
            if ($nullCapPcs > 0 && (!$search || stripos('General / Unassigned', $search) !== false)) {
                $stockItemsQuery = StockEntryItem::where('brand_id', $brandId)->whereNull('style_id')->where('stock_type', 'finished_goods');

                if ($warehouseId != 'all') {
                    $stockItemsQuery->where(function($q) use ($warehouseId) {
                        $q->where('warehouse_id', $warehouseId)
                          ->orWhereHas('stockEntry', function($se) use ($warehouseId) {
                              $se->where('warehouse_id', $warehouseId);
                          });
                    });
                }

                if ($fromDate || $toDate) {
                    $stockItemsQuery->where(function($q) use ($fromDate, $toDate) {
                        $q->whereHas('stockEntry', function($se) use ($fromDate, $toDate) {
                            if ($fromDate && $toDate) {
                                $se->whereBetween('stock_date', [$fromDate, $toDate]);
                            } elseif ($fromDate) {
                                $se->where('stock_date', '>=', $fromDate);
                            } elseif ($toDate) {
                                $se->where('stock_date', '<=', $toDate);
                            }
                        })->orWhere(function($sub) use ($fromDate, $toDate) {
                            $sub->whereNull('stock_entry_id');
                            if ($fromDate && $toDate) {
                                $sub->whereBetween(DB::raw('DATE(created_at)'), [$fromDate, $toDate]);
                            } elseif ($fromDate) {
                                $sub->where(DB::raw('DATE(created_at)'), '>=', $fromDate);
                            } elseif ($toDate) {
                                $sub->where(DB::raw('DATE(created_at)'), '<=', $toDate);
                            }
                        });
                    });
                }

                $stockItems = $stockItemsQuery->with('stockEntry.productionReceipt')->get();

                $setwiseStock = 0;
                $singleStoreStock = 0;
                $damageStock = 0;

                foreach ($stockItems as $item) {
                    $netQty = (float)($item->qty_in - $item->qty_out);
                    $storeTypeId = $item->store_type_id ?? $item->stockEntry?->store_type_id ?? $item->stockEntry?->productionReceipt?->store_type_id;

                    if ($storeTypeId == 12) {
                        $singleStoreStock += $netQty;
                    } elseif ($storeTypeId == 6) {
                        $damageStock += $netQty;
                    } else {
                        $setwiseStock += $netQty;
                    }
                }

                $totalStock = $setwiseStock + $singleStoreStock;
                $utilizationPct = $nullCapPcs > 0 ? round(($totalStock / $nullCapPcs) * 100, 2) : 0;
                $badgeClass = $utilizationPct > 95 ? 'bg-danger' : ($utilizationPct > 80 ? 'bg-warning text-dark' : 'bg-primary');

                $totalCapacity += $nullCapPcs;
                $totalSetwise += $setwiseStock;
                $totalSingle += $singleStoreStock;
                $totalTotalStock += $totalStock;
                $totalDamage += $damageStock;

                $utilCapacity += $nullCapPcs;
                $utilStock    += $totalStock;

                $data[] = [
                    'style_name' => '<strong class="text-muted fst-italic">General / Unassigned</strong>',
                    'capacity_pcs' => number_format($nullCapPcs),
                    'setwise_stock' => '<span class="text-primary fw-semibold">' . number_format($setwiseStock) . '</span>',
                    'single_store_stock' => '<span class="text-info fw-semibold">' . number_format($singleStoreStock) . '</span>',
                    'total_stock' => '<span class="fw-bold">' . number_format($totalStock) . '</span>',
                    'utilization' => '<span class="badge ' . $badgeClass . ' px-3 py-2 fs-6">' . $utilizationPct . '%</span>',
                    'damage_stock' => '<span class="text-danger fw-semibold">' . number_format($damageStock) . '</span>',
                ];
            }
        }

        $totalUtilPct = $utilCapacity > 0 ? round(($utilStock / $utilCapacity) * 100, 2) : 0;
        $totBadgeClass = $totalUtilPct > 95 ? 'bg-danger' : ($totalUtilPct > 80 ? 'bg-warning text-dark' : 'bg-primary');

        $totals = [
            'capacity_pcs' => number_format($totalCapacity),
            'setwise_stock' => number_format($totalSetwise),
            'single_store_stock' => number_format($totalSingle),
            'total_stock' => number_format($totalTotalStock),
            'utilization' => '<span class="badge ' . $totBadgeClass . ' px-3 py-2 fs-6">' . $totalUtilPct . '%</span>',
            'utilization_text' => $totalUtilPct . '%',
            'damage_stock' => number_format($totalDamage),
        ];

        $recordsTotal = count($data);
        $recordsFiltered = $recordsTotal;

        if ($length != -1) {
            $pagedData = array_slice($data, $start, $length);
        } else {
            $pagedData = $data;
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $pagedData,
            'totals' => $totals
        ]);
    }

    public function getBrandwiseArtNos(Request $request)
    {
        $draw = intval($request->draw);
        $start = intval($request->start);
        $rawLen = intval($request->length); $length = ($rawLen > 0 || $rawLen === -1) ? $rawLen : 10;
        $searchVal = $request->search;
        $search = is_array($searchVal) ? ($searchVal['value'] ?? '') : (is_string($searchVal) ? $searchVal : '');

        $brandId = $request->brand_id;
        $styleId = $request->style_id;
        $agingFilter = $request->aging_filter;
        $warehouseId = ($request->warehouse_id && $request->warehouse_id !== 'all') ? $request->warehouse_id : null;
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;
        
        $sleeveNormalizedSql = "CASE 
            WHEN UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, ''))) IN ('FS', 'F/S', 'FULL', 'FULL SLEEVE') THEN 'Full'
            WHEN UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, ''))) IN ('HS', 'H/S', 'HALF', 'HALF SLEEVE') THEN 'Half'
            ELSE COALESCE(NULLIF(stock_entry_items.sleeve_type, ''), '-')
        END";

        $stockQuery = StockEntryItem::query()
            ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
            ->select(
                'stock_entry_items.art_no',
                DB::raw("{$sleeveNormalizedSql} as sleeve_type"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '36' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q36"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '38' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q38"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '40' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q40"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '42' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q42"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '44' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q44"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '46' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q46"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '48' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q48"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '50' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q50"),
                DB::raw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as total_qty'),
                DB::raw('SUM((stock_entry_items.qty_in - stock_entry_items.qty_out) * stock_entry_items.price) as stock_value'),
                DB::raw('MIN(CASE WHEN (stock_entry_items.qty_in - stock_entry_items.qty_out) > 0 THEN COALESCE(stock_entries.stock_date, stock_entry_items.created_at) ELSE NULL END) as oldest_stock_date')
            )
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->whereNull('stock_entry_items.deleted_at');

        if ($fromDate || $toDate) {
            if ($fromDate && $toDate) {
                $stockQuery->whereBetween(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), [$fromDate, $toDate]);
            } elseif ($fromDate) {
                $stockQuery->where(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), '>=', $fromDate);
            } elseif ($toDate) {
                $stockQuery->where(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), '<=', $toDate);
            }
        }

        if ($agingFilter === '0-30') {
            $stockQuery->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) <= 30');
        } elseif ($agingFilter === '31-60') {
            $stockQuery->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) BETWEEN 31 AND 60');
        } elseif ($agingFilter === '61-90') {
            $stockQuery->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) BETWEEN 61 AND 90');
        } elseif ($agingFilter === '91+') {
            $stockQuery->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) > 90');
        }

        if ($warehouseId) {
            $stockQuery->where('stock_entry_items.warehouse_id', $warehouseId);
        }

        if ($styleId !== null && $styleId !== '') {
            if ($styleId === 0 || $styleId === '0') {
                $stockQuery->where(function($q) {
                    $q->whereNull('stock_entry_items.style_id')
                      ->orWhere('stock_entry_items.style_id', 0);
                });
            } else {
                $stockQuery->where('stock_entry_items.style_id', $styleId);
            }
        }

        if ($brandId !== null && $brandId !== '' && $brandId != 0) {
            $stockQuery->where(function($q) use ($brandId) {
                $q->where('stock_entry_items.brand_id', $brandId)
                  ->orWhere(function($q2) use ($brandId) {
                      $q2->whereNull('stock_entry_items.brand_id')
                         ->whereExists(function($sub) use ($brandId) {
                            $sub->select(DB::raw(1))
                                ->from('brands')
                                ->where('brands.id', $brandId)
                                ->whereRaw('stock_entry_items.art_no LIKE CONCAT(brands.code, \'%\')')
                                ->whereRaw('NOT EXISTS (SELECT 1 FROM brands b2 WHERE stock_entry_items.art_no LIKE CONCAT(b2.code, \'%\') AND LENGTH(b2.code) > LENGTH(brands.code))');
                         });
                  });
            });
        } elseif ($brandId === 0 || $brandId === '0') {
            $stockQuery->whereNull('stock_entry_items.brand_id');
        }

        if ($request->store_id) {
            $stockQuery->where('stock_entry_items.store_location_id', $request->store_id);
        }

        if ($search) {
            $cleanSearch = trim(preg_replace('/\s*-\s*/', '-', $search));
            $collapsedSearch = preg_replace('/[^a-zA-Z0-9]/', '', $search);
            $stockQuery->where(function($q) use ($search, $cleanSearch, $collapsedSearch, $sleeveNormalizedSql) {
                $q->where('stock_entry_items.art_no', 'like', "%{$search}%")
                  ->orWhere('stock_entry_items.art_no', 'like', "%{$cleanSearch}%")
                  ->orWhere(DB::raw($sleeveNormalizedSql), 'like', "%{$search}%");
                if ($collapsedSearch !== '') {
                    $q->orWhereRaw("REPLACE(REPLACE(stock_entry_items.art_no, '-', ''), ' ', '') LIKE ?", ["%{$collapsedSearch}%"]);
                }
            });
        }
        $stockQuery->groupBy('stock_entry_items.art_no', DB::raw('sleeve_type'))->havingRaw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) > 0');

        if ($request->has('order')) {
            $orderColIdx = intval($request->input('order.0.column'));
            $orderDir = $request->input('order.0.dir') === 'desc' ? 'desc' : 'asc';
            $columnsMap = [
                0 => 'stock_entry_items.art_no',
                1 => 'sleeve_type',
                2 => 'q36',
                3 => 'q38',
                4 => 'q40',
                5 => 'q42',
                6 => 'q44',
                7 => 'q46',
                8 => 'q48',
                9 => 'q50',
                10 => 'total_qty',
                11 => 'oldest_stock_date',
                12 => 'stock_value',
            ];
            if (isset($columnsMap[$orderColIdx])) {
                $stockQuery->orderBy($columnsMap[$orderColIdx], $orderDir);
            } else {
                $stockQuery->orderBy('stock_entry_items.art_no', 'asc')->orderBy('sleeve_type', 'asc');
            }
        } else {
            $stockQuery->orderBy('stock_entry_items.art_no', 'asc')->orderBy('sleeve_type', 'asc');
        }

        $recordsTotal = DB::query()->fromSub($stockQuery, 'sub')->count();
        $recordsFiltered = $recordsTotal;

        $totalsRow = DB::query()->fromSub($stockQuery, 'sub')->selectRaw('
            SUM(CASE WHEN total_qty > 0 THEN total_qty ELSE 0 END) as sum_qty, 
            SUM(CASE WHEN stock_value > 0 THEN stock_value ELSE 0 END) as sum_value,
            SUM(q36) as sum_36,
            SUM(q38) as sum_38,
            SUM(q40) as sum_40,
            SUM(q42) as sum_42,
            SUM(q44) as sum_44,
            SUM(q46) as sum_46,
            SUM(q48) as sum_48,
            SUM(q50) as sum_50
        ')->first();
        $totals = [
            'sum_36' => number_format($totalsRow->sum_36 ?? 0, 0),
            'sum_38' => number_format($totalsRow->sum_38 ?? 0, 0),
            'sum_40' => number_format($totalsRow->sum_40 ?? 0, 0),
            'sum_42' => number_format($totalsRow->sum_42 ?? 0, 0),
            'sum_44' => number_format($totalsRow->sum_44 ?? 0, 0),
            'sum_46' => number_format($totalsRow->sum_46 ?? 0, 0),
            'sum_48' => number_format($totalsRow->sum_48 ?? 0, 0),
            'sum_50' => number_format($totalsRow->sum_50 ?? 0, 0),
            'total_qty' => number_format($totalsRow->sum_qty ?? 0, 0),
            'stock_value' => '₹' . number_format($totalsRow->sum_value ?? 0, 2),
        ];

        if ($length != -1) {
            $stockQuery->skip($start)->take($length);
        }

        $artNos = $stockQuery->get();

        if ($draw) {
            $data = [];
            $fmtCell = function($val) {
                return $val > 0 
                    ? '<span class="fw-bold text-dark">' . number_format($val, 0) . '</span>' 
                    : '<span class="text-muted" style="opacity: 0.4;">-</span>';
            };

            foreach ($artNos as $artNo) {
                $displayQty = max(0, floatval($artNo->total_qty ?? 0));
                $stockValue = max(0, floatval($artNo->stock_value ?? 0));

                $stockDays = '-';
                if ($artNo->oldest_stock_date && $displayQty > 0) {
                    $d = \Carbon\Carbon::now()->diffInDays(\Carbon\Carbon::parse($artNo->oldest_stock_date));
                    $badgeClass = ($d <= 30) ? 'bg-label-success' : (($d <= 60) ? 'bg-label-info' : (($d <= 90) ? 'bg-label-warning' : 'bg-label-danger'));
                    $stockDays = '<span class="badge ' . $badgeClass . ' fw-bold">' . $d . ' Days</span>';
                }

                $rawSleeve = trim((string)($artNo->sleeve_type ?? ''));
                $sleeveUpper = strtoupper($rawSleeve);
                if (in_array($sleeveUpper, ['FS', 'F/S', 'FULL', 'FULL SLEEVE'])) {
                    $sleeveFormatted = 'Full';
                    $sleeveBadgeClass = 'bg-label-success';
                } elseif (in_array($sleeveUpper, ['HS', 'H/S', 'HALF', 'HALF SLEEVE'])) {
                    $sleeveFormatted = 'Half';
                    $sleeveBadgeClass = 'bg-label-warning';
                } else {
                    $sleeveFormatted = $rawSleeve !== '' ? htmlspecialchars($rawSleeve) : '-';
                    $sleeveBadgeClass = 'bg-label-secondary';
                }

                $data[] = [
                    'brand' => '<strong class="text-uppercase text-primary">' . htmlspecialchars($artNo->art_no ?? '-') . '</strong>',
                    'art_no' => '<strong class="text-uppercase text-primary">' . htmlspecialchars($artNo->art_no ?? '-') . '</strong>',
                    'sleeve' => '<span class="badge ' . $sleeveBadgeClass . ' fw-semibold">' . $sleeveFormatted . '</span>',
                    'size_36' => $fmtCell($artNo->q36 ?? 0),
                    'size_38' => $fmtCell($artNo->q38 ?? 0),
                    'size_40' => $fmtCell($artNo->q40 ?? 0),
                    'size_42' => $fmtCell($artNo->q42 ?? 0),
                    'size_44' => $fmtCell($artNo->q44 ?? 0),
                    'size_46' => $fmtCell($artNo->q46 ?? 0),
                    'size_48' => $fmtCell($artNo->q48 ?? 0),
                    'size_50' => $fmtCell($artNo->q50 ?? 0),
                    'total_qty' => '<span class="badge bg-label-primary fs-6 fw-bold">' . number_format($displayQty, 0) . '</span>',
                    'stock_days' => $stockDays,
                    'stock_value' => '₹' . number_format($stockValue, 2),
                ];
            }

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data' => $data,
                'totals' => $totals,
            ]);
        }

        return response()->json($artNos);
    }

    protected function resolveAssortedStoreTypeId(): int
    {
        return (int) (StoreType::whereRaw('UPPER(TRIM(store_type_name)) = ?', ['SINGLE STORE (ASSORTED)'])
            ->orWhereRaw('UPPER(store_type_name) LIKE ?', ['%ASSORTED%'])
            ->value('id') ?? 12);
    }

    public function getAssortedStyles(Request $request)
    {
        $draw = intval($request->draw);
        $start = intval($request->start);
        $rawLen = intval($request->length); $length = ($rawLen > 0 || $rawLen === -1) ? $rawLen : 10;
        $searchVal = $request->search;
        $search = is_array($searchVal) ? ($searchVal['value'] ?? '') : (is_string($searchVal) ? $searchVal : '');

        $brandId = $request->brand_id;
        $storeIdFilter = $request->store_id;
        $warehouseId = ($request->warehouse_id && $request->warehouse_id !== 'all') ? $request->warehouse_id : null;
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;

        $sleeveNormalizedSql = "CASE 
            WHEN UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, ''))) IN ('FS', 'F/S', 'FULL', 'FULL SLEEVE') THEN 'Full'
            WHEN UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, ''))) IN ('HS', 'H/S', 'HALF', 'HALF SLEEVE') THEN 'Half'
            ELSE COALESCE(NULLIF(stock_entry_items.sleeve_type, ''), '-')
        END";

        $assortedStoreTypeId = $this->resolveAssortedStoreTypeId();

        $subQuery = StockEntryItem::query()
            ->select(
                'stock_entry_items.brand_id',
                'stock_entry_items.style_id',
                'stock_entry_items.art_no',
                DB::raw("{$sleeveNormalizedSql} as sleeve_type"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '36' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q36"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '38' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q38"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '40' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q40"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '42' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q42"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '44' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q44"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '46' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q46"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '48' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q48"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '50' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q50"),
                DB::raw("SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as total_qty")
            )
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->where('stock_entry_items.store_type_id', $assortedStoreTypeId)
            ->whereNull('stock_entry_items.deleted_at');

        if ($brandId && $search === '') {
            $subQuery->where('stock_entry_items.brand_id', $brandId);
        }
        if ($warehouseId) {
            $subQuery->where('stock_entry_items.warehouse_id', $warehouseId);
        }
        if ($storeIdFilter) {
            $subQuery->where('stock_entry_items.store_location_id', $storeIdFilter);
        }
        if ($fromDate || $toDate) {
            $subQuery->where(function($q) use ($fromDate, $toDate) {
                $q->whereHas('stockEntry', function($se) use ($fromDate, $toDate) {
                    if ($fromDate && $toDate) {
                        $se->whereBetween('stock_date', [$fromDate, $toDate]);
                    } elseif ($fromDate) {
                        $se->where('stock_date', '>=', $fromDate);
                    } elseif ($toDate) {
                        $se->where('stock_date', '<=', $toDate);
                    }
                })->orWhere(function($sub) use ($fromDate, $toDate) {
                    $sub->whereNull('stock_entry_id');
                    if ($fromDate && $toDate) {
                        $sub->whereBetween(DB::raw('DATE(created_at)'), [$fromDate, $toDate]);
                    } elseif ($fromDate) {
                        $sub->where(DB::raw('DATE(created_at)'), '>=', $fromDate);
                    } elseif ($toDate) {
                        $sub->where(DB::raw('DATE(created_at)'), '<=', $toDate);
                    }
                });
            });
        }

        $subQuery->groupBy(
            'stock_entry_items.brand_id',
            'stock_entry_items.style_id',
            'stock_entry_items.art_no',
            DB::raw('sleeve_type')
        )->havingRaw('total_qty > 0');

        $query = DB::query()->fromSub($subQuery, 'assorted')
            ->leftJoin('styles', 'assorted.style_id', '=', 'styles.id')
            ->select(
                DB::raw('COALESCE(styles.id, 0) as style_id'),
                DB::raw("COALESCE(styles.style_name, '(No Style)') as style_name"),
                'assorted.sleeve_type',
                DB::raw('COUNT(DISTINCT assorted.art_no) as art_count'),
                DB::raw('SUM(assorted.q36) as q36'),
                DB::raw('SUM(assorted.q38) as q38'),
                DB::raw('SUM(assorted.q40) as q40'),
                DB::raw('SUM(assorted.q42) as q42'),
                DB::raw('SUM(assorted.q44) as q44'),
                DB::raw('SUM(assorted.q46) as q46'),
                DB::raw('SUM(assorted.q48) as q48'),
                DB::raw('SUM(assorted.q50) as q50'),
                DB::raw('SUM(assorted.total_qty) as assorted_qty')
            );

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('styles.style_name', 'like', "%{$search}%")
                  ->orWhere('assorted.sleeve_type', 'like', "%{$search}%");
            });
        }

        $query->groupBy(
            DB::raw('COALESCE(styles.id, 0)'),
            DB::raw("COALESCE(styles.style_name, '(No Style)')"),
            'assorted.sleeve_type'
        );

        $recordsTotal = DB::query()->fromSub($query, 'sub')->count();
        $recordsFiltered = $recordsTotal;

        $totalsRow = DB::query()->fromSub($query, 'sub')->selectRaw('
            SUM(art_count) as total_art_count,
            SUM(q36) as sum_36,
            SUM(q38) as sum_38,
            SUM(q40) as sum_40,
            SUM(q42) as sum_42,
            SUM(q44) as sum_44,
            SUM(q46) as sum_46,
            SUM(q48) as sum_48,
            SUM(q50) as sum_50,
            SUM(assorted_qty) as sum_total
        ')->first();

        if ($request->has('order')) {
            $orderColIdx = intval($request->input('order.0.column'));
            $orderDir = $request->input('order.0.dir') === 'desc' ? 'desc' : 'asc';
            $columnsMap = [
                0 => 'styles.style_name',
                1 => 'art_count',
                2 => 'assorted.sleeve_type',
                3 => 'q36',
                4 => 'q38',
                5 => 'q40',
                6 => 'q42',
                7 => 'q44',
                8 => 'q46',
                9 => 'q48',
                10 => 'q50',
                11 => 'assorted_qty',
            ];
            if (isset($columnsMap[$orderColIdx])) {
                $query->orderBy($columnsMap[$orderColIdx], $orderDir);
            } else {
                $query->orderBy('styles.style_name', 'asc')->orderBy('assorted.sleeve_type', 'asc');
            }
        } else {
            $query->orderBy('styles.style_name', 'asc')->orderBy('assorted.sleeve_type', 'asc');
        }

        if ($length != -1) {
            $query->skip($start)->take($length);
        }

        $stylesList = $query->get();
        $data = [];
        $brandName = $request->brand_name ?? '';

        $fmtCell = function($val) {
            return $val > 0 
                ? '<span class="fw-bold text-dark">' . number_format($val, 0) . '</span>' 
                : '<span class="text-muted" style="opacity: 0.4;">-</span>';
        };

        foreach ($stylesList as $item) {
            $sId = $item->style_id;
            $sName = addslashes($item->style_name);
            $bId = $brandId ?? 0;
            $bNameEsc = addslashes($brandName);

            $rawSleeve = trim((string)($item->sleeve_type ?? ''));
            $sleeveUpper = strtoupper($rawSleeve);
            if (in_array($sleeveUpper, ['FS', 'F/S', 'FULL', 'FULL SLEEVE'])) {
                $sleeveFormatted = 'Full';
                $sleeveBadgeClass = 'bg-label-success';
            } elseif (in_array($sleeveUpper, ['HS', 'H/S', 'HALF', 'HALF SLEEVE'])) {
                $sleeveFormatted = 'Half';
                $sleeveBadgeClass = 'bg-label-warning';
            } else {
                $sleeveFormatted = $rawSleeve !== '' ? htmlspecialchars($rawSleeve) : '-';
                $sleeveBadgeClass = 'bg-label-secondary';
            }

            $sleeveEsc = addslashes($sleeveFormatted);
            $data[] = [
                'DT_RowAttr' => [
                    'onclick' => "drillDownToAssortedArtNo({$bId}, '" . htmlspecialchars($bNameEsc, ENT_QUOTES) . "', {$sId}, '" . htmlspecialchars($sName, ENT_QUOTES) . "', '" . htmlspecialchars($sleeveEsc, ENT_QUOTES) . "')",
                    'style' => 'cursor: pointer;'
                ],
                'style' => '<strong class="text-uppercase text-primary">' . htmlspecialchars($item->style_name) . '</strong>',
                'art_count' => '<span class="badge bg-label-info">' . number_format($item->art_count ?? 0, 0) . ' Art Nos</span>',
                'sleeve' => '<span class="badge ' . $sleeveBadgeClass . ' fw-semibold">' . $sleeveFormatted . '</span>',
                'size_36' => $fmtCell($item->q36 ?? 0),
                'size_38' => $fmtCell($item->q38 ?? 0),
                'size_40' => $fmtCell($item->q40 ?? 0),
                'size_42' => $fmtCell($item->q42 ?? 0),
                'size_44' => $fmtCell($item->q44 ?? 0),
                'size_46' => $fmtCell($item->q46 ?? 0),
                'size_48' => $fmtCell($item->q48 ?? 0),
                'size_50' => $fmtCell($item->q50 ?? 0),
                'stock_qty' => '<span class="badge bg-label-primary fs-6 fw-bold">' . number_format($item->assorted_qty ?? 0, 0) . '</span>',
            ];
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
            'totals' => [
                'art_count' => number_format($totalsRow->total_art_count ?? 0, 0) . ' Art Nos',
                'sum_36' => number_format($totalsRow->sum_36 ?? 0, 0),
                'sum_38' => number_format($totalsRow->sum_38 ?? 0, 0),
                'sum_40' => number_format($totalsRow->sum_40 ?? 0, 0),
                'sum_42' => number_format($totalsRow->sum_42 ?? 0, 0),
                'sum_44' => number_format($totalsRow->sum_44 ?? 0, 0),
                'sum_46' => number_format($totalsRow->sum_46 ?? 0, 0),
                'sum_48' => number_format($totalsRow->sum_48 ?? 0, 0),
                'sum_50' => number_format($totalsRow->sum_50 ?? 0, 0),
                'stock_qty' => number_format($totalsRow->sum_total ?? 0, 0)
            ]
        ]);
    }

    public function getAssortedArtNos(Request $request)
    {
        $draw = intval($request->draw);
        $start = intval($request->start);
        $rawLen = intval($request->length); $length = ($rawLen > 0 || $rawLen === -1) ? $rawLen : 10;
        $searchVal = $request->search;
        $search = is_array($searchVal) ? ($searchVal['value'] ?? '') : (is_string($searchVal) ? $searchVal : '');

        $brandId = $request->brand_id;
        $styleId = $request->style_id;
        $storeIdFilter = $request->store_id;
        $warehouseId = ($request->warehouse_id && $request->warehouse_id !== 'all') ? $request->warehouse_id : null;
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;

        $sleeveNormalizedSql = "CASE 
            WHEN UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, ''))) IN ('FS', 'F/S', 'FULL', 'FULL SLEEVE') THEN 'Full'
            WHEN UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, ''))) IN ('HS', 'H/S', 'HALF', 'HALF SLEEVE') THEN 'Half'
            ELSE COALESCE(NULLIF(stock_entry_items.sleeve_type, ''), '-')
        END";

        $assortedStoreTypeId = $this->resolveAssortedStoreTypeId();

        $query = StockEntryItem::query()
            ->select(
                'stock_entry_items.art_no',
                DB::raw("{$sleeveNormalizedSql} as sleeve_type"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '36' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q36"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '38' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q38"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '40' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q40"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '42' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q42"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '44' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q44"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '46' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q46"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '48' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q48"),
                DB::raw("SUM(CASE WHEN stock_entry_items.size = '50' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q50"),
                DB::raw("SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as total_qty")
            )
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->where('stock_entry_items.store_type_id', $assortedStoreTypeId)
            ->whereNull('stock_entry_items.deleted_at');

        if ($brandId && $search === '') {
            $query->where('stock_entry_items.brand_id', $brandId);
        }
        if ($styleId !== null && $styleId !== '') {
            if ($styleId === 0 || $styleId === '0') {
                $query->where(function($q) {
                    $q->whereNull('stock_entry_items.style_id')->orWhere('stock_entry_items.style_id', 0);
                });
            } else {
                $query->where('stock_entry_items.style_id', $styleId);
            }
        }
        if ($warehouseId) {
            $query->where('stock_entry_items.warehouse_id', $warehouseId);
        }
        if ($storeIdFilter) {
            $query->where('stock_entry_items.store_location_id', $storeIdFilter);
        }
        if ($fromDate || $toDate) {
            $query->where(function($q) use ($fromDate, $toDate) {
                $q->whereHas('stockEntry', function($se) use ($fromDate, $toDate) {
                    if ($fromDate && $toDate) {
                        $se->whereBetween('stock_date', [$fromDate, $toDate]);
                    } elseif ($fromDate) {
                        $se->where('stock_date', '>=', $fromDate);
                    } elseif ($toDate) {
                        $se->where('stock_date', '<=', $toDate);
                    }
                })->orWhere(function($sub) use ($fromDate, $toDate) {
                    $sub->whereNull('stock_entry_id');
                    if ($fromDate && $toDate) {
                        $sub->whereBetween(DB::raw('DATE(created_at)'), [$fromDate, $toDate]);
                    } elseif ($fromDate) {
                        $sub->where(DB::raw('DATE(created_at)'), '>=', $fromDate);
                    } elseif ($toDate) {
                        $sub->where(DB::raw('DATE(created_at)'), '<=', $toDate);
                    }
                });
            });
        }
        if ($request->filled('sleeve') && $request->sleeve !== '' && $request->sleeve !== '-') {
            $sleeveUpper = strtoupper(trim($request->sleeve));
            if ($sleeveUpper === 'FULL') {
                $query->whereIn(DB::raw("UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, '')))"), ['FS', 'F/S', 'FULL', 'FULL SLEEVE']);
            } elseif ($sleeveUpper === 'HALF') {
                $query->whereIn(DB::raw("UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, '')))"), ['HS', 'H/S', 'HALF', 'HALF SLEEVE']);
            }
        }

        if ($search) {
            $cleanSearch = trim(preg_replace('/\s*-\s*/', '-', $search));
            $collapsedSearch = preg_replace('/[^a-zA-Z0-9]/', '', $search);
            $query->where(function ($q) use ($search, $cleanSearch, $collapsedSearch, $sleeveNormalizedSql) {
                $q->where('stock_entry_items.art_no', 'like', "%{$search}%")
                  ->orWhere('stock_entry_items.art_no', 'like', "%{$cleanSearch}%")
                  ->orWhere(DB::raw($sleeveNormalizedSql), 'like', "%{$search}%");
                if ($collapsedSearch !== '') {
                    $q->orWhereRaw("REPLACE(REPLACE(stock_entry_items.art_no, '-', ''), ' ', '') LIKE ?", ["%{$collapsedSearch}%"]);
                }
            });
        }

        $query->groupBy('stock_entry_items.art_no', DB::raw('sleeve_type'))
              ->havingRaw('total_qty > 0');

        $recordsTotal = DB::query()->fromSub($query, 'sub')->count();
        $recordsFiltered = $recordsTotal;

        $totalsRow = DB::query()->fromSub($query, 'sub')->selectRaw('
            SUM(q36) as sum_36,
            SUM(q38) as sum_38,
            SUM(q40) as sum_40,
            SUM(q42) as sum_42,
            SUM(q44) as sum_44,
            SUM(q46) as sum_46,
            SUM(q48) as sum_48,
            SUM(q50) as sum_50,
            SUM(total_qty) as sum_total
        ')->first();

        $query->orderBy('stock_entry_items.art_no', 'asc');

        if ($length != -1) {
            $query->skip($start)->take($length);
        }

        $artNosList = $query->get();
        $data = [];

        foreach ($artNosList as $row) {
            $rawSleeve = trim((string)($row->sleeve_type ?? ''));
            $sleeveUpper = strtoupper($rawSleeve);
            if (in_array($sleeveUpper, ['FS', 'F/S', 'FULL', 'FULL SLEEVE'])) {
                $sleeveFormatted = 'Full';
                $sleeveBadgeClass = 'bg-label-success';
            } elseif (in_array($sleeveUpper, ['HS', 'H/S', 'HALF', 'HALF SLEEVE'])) {
                $sleeveFormatted = 'Half';
                $sleeveBadgeClass = 'bg-label-warning';
            } else {
                $sleeveFormatted = $rawSleeve !== '' ? htmlspecialchars($rawSleeve) : '-';
                $sleeveBadgeClass = 'bg-label-secondary';
            }

            $fmtCell = function($val) {
                return $val > 0 
                    ? '<span class="fw-bold text-dark">' . number_format($val, 0) . '</span>' 
                    : '<span class="text-muted" style="opacity: 0.4;">-</span>';
            };

            $data[] = [
                'art_no' => '<strong class="text-dark">' . htmlspecialchars($row->art_no ?? '-') . '</strong>',
                'sleeve' => '<span class="badge ' . $sleeveBadgeClass . ' fw-semibold">' . $sleeveFormatted . '</span>',
                'size_36' => $fmtCell($row->q36),
                'size_38' => $fmtCell($row->q38),
                'size_40' => $fmtCell($row->q40),
                'size_42' => $fmtCell($row->q42),
                'size_44' => $fmtCell($row->q44),
                'size_46' => $fmtCell($row->q46),
                'size_48' => $fmtCell($row->q48),
                'size_50' => $fmtCell($row->q50),
                'stock_qty' => '<span class="badge bg-label-primary fs-6 fw-bold">' . number_format($row->total_qty ?? 0, 0) . '</span>',
            ];
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
            'totals' => [
                'sum_36' => number_format($totalsRow->sum_36 ?? 0, 0),
                'sum_38' => number_format($totalsRow->sum_38 ?? 0, 0),
                'sum_40' => number_format($totalsRow->sum_40 ?? 0, 0),
                'sum_42' => number_format($totalsRow->sum_42 ?? 0, 0),
                'sum_44' => number_format($totalsRow->sum_44 ?? 0, 0),
                'sum_46' => number_format($totalsRow->sum_46 ?? 0, 0),
                'sum_48' => number_format($totalsRow->sum_48 ?? 0, 0),
                'sum_50' => number_format($totalsRow->sum_50 ?? 0, 0),
                'stock_qty' => number_format($totalsRow->sum_total ?? 0, 0),
            ]
        ]);
    }


    public function ajaxReportData(Request $request, $type)
    {
        $draw = intval($request->draw);
        $start = intval($request->start);
        $length = intval($request->length ? $request->length : 10);
        $searchVal = $request->search;
        $search = is_array($searchVal) ? ($searchVal['value'] ?? '') : (is_string($searchVal) ? $searchVal : '');

        switch ($type) {
            case 'stock-inward-sales':
                $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : date('Y-m-d');
                $toDate = $request->to_date ? date('Y-m-d', strtotime($request->to_date)) : date('Y-m-d');
                $brandIdFilter = $request->brand_id;
                $storeIdFilter = $request->store_id;
                $warehouseIdFilter = ($request->warehouse_id && $request->warehouse_id !== 'all') ? $request->warehouse_id : null;
                $storeTypeIdFilter = ($request->store_type_id && $request->store_type_id !== 'all') ? (int) $request->store_type_id : null;

                $brandsQuery = Brand::where('status', 'Active');
                if ($brandIdFilter) {
                    $brandsQuery->where('id', $brandIdFilter);
                }
                if ($search) {
                    $brandsQuery->where('brand_name', 'like', "%{$search}%");
                }
                $brands = $brandsQuery->get();

                $warehousesQuery = Warehouse::whereNull('deleted_at')
                    ->where('status', 'Active')
                    ->orderBy('id');
                if ($warehouseIdFilter) {
                    $warehousesQuery->where('id', $warehouseIdFilter);
                }
                $warehouses = $warehousesQuery->get()->map(function ($wh) {
                    return [
                        'id' => (int) $wh->id,
                        'name' => $wh->warehouse_name,
                        'label' => $wh->code ? trim($wh->code) : $wh->warehouse_name,
                    ];
                })->values()->all();
                $activeWhIds = array_column($warehouses, 'id');
                $hasUnassignedWh = false;

                $inwardQuery = DB::table('stock_entry_items')
                    ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
                    ->leftJoin('store_locations', 'stock_entry_items.store_location_id', '=', 'store_locations.id')
                    ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
                    ->leftJoin('brands', function($join) {
                        $join->on(function($query) {
                            $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                                ->orOn(function($sub) {
                                    $sub->whereNull('stock_entry_items.brand_id')
                                        ->on('stock_entry_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                        ->whereRaw("NOT EXISTS (
                                            SELECT 1 FROM brands b2 
                                            WHERE stock_entry_items.art_no LIKE CONCAT(b2.code, '%') 
                                            AND LENGTH(b2.code) > LENGTH(brands.code)
                                        )");
                                });
                        });
                    })
                    ->where('stock_entry_items.stock_type', 'finished_goods')
                    ->where('stock_entry_items.qty_in', '>', 0)
                    ->whereNull('stock_entry_items.deleted_at')
                    ->whereBetween(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), [$fromDate, $toDate]);

                if ($brandIdFilter) {
                    $inwardQuery->where('brands.id', $brandIdFilter);
                }
                if ($storeIdFilter) {
                    $inwardQuery->where('stock_entry_items.store_location_id', $storeIdFilter);
                }
                if ($warehouseIdFilter) {
                    $inwardQuery->whereRaw('COALESCE(stock_entry_items.warehouse_id, store_locations.warehouse_id) = ?', [$warehouseIdFilter]);
                }
                if ($storeTypeIdFilter) {
                    $this->applyFgStoreTypeFilter($inwardQuery, (int) $storeTypeIdFilter);
                }

                $inwardRows = $inwardQuery->select(
                    'brands.id as brand_id',
                    'styles.style_name',
                    DB::raw('COALESCE(stock_entry_items.warehouse_id, store_locations.warehouse_id, 0) as resolved_warehouse_id'),
                    DB::raw('SUM(stock_entry_items.qty_in) as inward_qty')
                )->groupBy('brands.id', 'styles.style_name', DB::raw('COALESCE(stock_entry_items.warehouse_id, store_locations.warehouse_id, 0)'))->get();

                $inwardByBrandWh = [];
                $inwardPerBrand = [];
                $inwardStylesByBrandWh = [];
                $inwardStylesPerBrand = [];
                foreach ($inwardRows as $r) {
                    $bId = (int) $r->brand_id;
                    $wId = (int) $r->resolved_warehouse_id;
                    if (!in_array($wId, $activeWhIds, true)) {
                        $wId = 0;
                    }
                    $qty = floatval($r->inward_qty);
                    $sName = trim((string) ($r->style_name ?? ''));
                    $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
                    if ($wId === 0 && $qty != 0.0) {
                        $hasUnassignedWh = true;
                    }
                    $inwardByBrandWh[$bId][$wId] = ($inwardByBrandWh[$bId][$wId] ?? 0) + $qty;
                    $inwardPerBrand[$bId] = ($inwardPerBrand[$bId] ?? 0) + $qty;
                    $inwardStylesByBrandWh[$bId][$wId][$sKey] = ($inwardStylesByBrandWh[$bId][$wId][$sKey] ?? 0) + $qty;
                    $inwardStylesPerBrand[$bId][$sKey] = ($inwardStylesPerBrand[$bId][$sKey] ?? 0) + $qty;
                }

                $salesQuery = DB::table('sales_invoice_items')
                    ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                    ->leftJoin('stock_entry_items', 'sales_invoice_items.stock_entry_item_id', '=', 'stock_entry_items.id')
                    ->leftJoin('store_locations', 'stock_entry_items.store_location_id', '=', 'store_locations.id')
                    ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
                    ->leftJoin('brands', function($join) {
                        $join->on(function($query) {
                            $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                                ->orOn(function($sub) {
                                    $sub->whereNull('stock_entry_items.brand_id')
                                        ->on('sales_invoice_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                        ->whereRaw("NOT EXISTS (
                                            SELECT 1 FROM brands b2 
                                            WHERE sales_invoice_items.art_no LIKE CONCAT(b2.code, '%') 
                                            AND LENGTH(b2.code) > LENGTH(brands.code)
                                        )");
                                });
                        });
                    })
                    ->whereNull('sales_invoices.deleted_at')
                    ->whereNull('sales_invoice_items.deleted_at')
                    ->whereBetween('sales_invoices.inv_date', [$fromDate, $toDate]);

                if ($brandIdFilter) {
                    $salesQuery->where('brands.id', $brandIdFilter);
                }
                if ($storeIdFilter) {
                    $salesQuery->where('stock_entry_items.store_location_id', $storeIdFilter);
                }
                if ($warehouseIdFilter) {
                    $salesQuery->whereRaw('COALESCE(stock_entry_items.warehouse_id, store_locations.warehouse_id) = ?', [$warehouseIdFilter]);
                }
                if ($storeTypeIdFilter) {
                    $salesQuery->whereRaw('COALESCE(stock_entry_items.store_type_id, sales_invoices.store_id) = ?', [$storeTypeIdFilter]);
                }

                $salesRows = $salesQuery->select(
                    'brands.id as brand_id',
                    'styles.style_name',
                    DB::raw('COALESCE(stock_entry_items.warehouse_id, store_locations.warehouse_id, 0) as resolved_warehouse_id'),
                    DB::raw('SUM(sales_invoice_items.quantity) as sales_qty')
                )->groupBy('brands.id', 'styles.style_name', DB::raw('COALESCE(stock_entry_items.warehouse_id, store_locations.warehouse_id, 0)'))->get();

                $salesByBrandWh = [];
                $salesPerBrand = [];
                $salesStylesByBrandWh = [];
                $salesStylesPerBrand = [];
                foreach ($salesRows as $r) {
                    $bId = (int) $r->brand_id;
                    $wId = (int) $r->resolved_warehouse_id;
                    if (!in_array($wId, $activeWhIds, true)) {
                        $wId = 0;
                    }
                    $qty = floatval($r->sales_qty);
                    $sName = trim((string) ($r->style_name ?? ''));
                    $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
                    if ($wId === 0 && $qty != 0.0) {
                        $hasUnassignedWh = true;
                    }
                    $salesByBrandWh[$bId][$wId] = ($salesByBrandWh[$bId][$wId] ?? 0) + $qty;
                    $salesPerBrand[$bId] = ($salesPerBrand[$bId] ?? 0) + $qty;
                    $salesStylesByBrandWh[$bId][$wId][$sKey] = ($salesStylesByBrandWh[$bId][$wId][$sKey] ?? 0) + $qty;
                    $salesStylesPerBrand[$bId][$sKey] = ($salesStylesPerBrand[$bId][$sKey] ?? 0) + $qty;
                }

                if ($hasUnassignedWh && !$warehouseIdFilter) {
                    $warehouses[] = [
                        'id' => 0,
                        'name' => 'Unassigned',
                        'label' => 'Unassigned',
                    ];
                }

                $returnData = $this->getStockInwardReturnsWithStylesPerBrand(
                    $brandIdFilter,
                    $storeIdFilter,
                    $warehouseIdFilter,
                    $storeTypeIdFilter,
                    fn ($q) => $q->whereBetween('credit_notes.note_date', [$fromDate, $toDate])
                );
                $returnPerBrand = $returnData['totals'];
                $returnStylesPerBrand = $returnData['styles'];

                $currentStockQuery = DB::table('stock_entry_items')
                    ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
                    ->leftJoin('brands', function($join) {
                        $join->on(function($query) {
                            $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                                ->orOn(function($sub) {
                                    $sub->whereNull('stock_entry_items.brand_id')
                                        ->on('stock_entry_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                        ->whereRaw("NOT EXISTS (
                                            SELECT 1 FROM brands b2 
                                            WHERE stock_entry_items.art_no LIKE CONCAT(b2.code, '%') 
                                            AND LENGTH(b2.code) > LENGTH(brands.code)
                                        )");
                                });
                        });
                    })
                    ->where('stock_entry_items.stock_type', 'finished_goods')
                    ->whereNull('stock_entry_items.deleted_at');

                if ($brandIdFilter) {
                    $currentStockQuery->where('brands.id', $brandIdFilter);
                }
                if ($storeIdFilter) {
                    $currentStockQuery->where('stock_entry_items.store_location_id', $storeIdFilter);
                }
                if ($warehouseIdFilter) {
                    $currentStockQuery->where('stock_entry_items.warehouse_id', $warehouseIdFilter);
                }
                if ($storeTypeIdFilter) {
                    $this->applyFgStoreTypeFilter($currentStockQuery, (int) $storeTypeIdFilter);
                }

                $currentStockRows = $currentStockQuery->select(
                    'brands.id as brand_id',
                    'styles.style_name',
                    DB::raw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as total_qty'),
                    DB::raw('SUM(CASE WHEN (stock_entry_items.qty_in - stock_entry_items.qty_out) > 0 THEN (stock_entry_items.qty_in - stock_entry_items.qty_out) * COALESCE(stock_entry_items.price, 0) ELSE 0 END) as total_value'),
                    DB::raw('SUM(CASE WHEN (stock_entry_items.qty_in - stock_entry_items.qty_out) > 0 AND COALESCE(stock_entry_items.price, 0) > 0 THEN (stock_entry_items.qty_in - stock_entry_items.qty_out) ELSE 0 END) as priced_qty')
                )->groupBy('brands.id', 'styles.style_name')->get();
                $currentStockPerBrand = [];
                $currentStockStylesPerBrand = [];
                $currentStockValuePerBrand = [];
                $currentStockPricedQtyPerBrand = [];
                foreach ($currentStockRows as $r) {
                    $bId = (int) $r->brand_id;
                    $qty = floatval($r->total_qty);
                    $sName = trim((string) ($r->style_name ?? ''));
                    $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
                    $currentStockPerBrand[$bId] = ($currentStockPerBrand[$bId] ?? 0) + $qty;
                    $currentStockStylesPerBrand[$bId][$sKey] = ($currentStockStylesPerBrand[$bId][$sKey] ?? 0) + $qty;
                    $currentStockValuePerBrand[$bId] = ($currentStockValuePerBrand[$bId] ?? 0) + floatval($r->total_value ?? 0);
                    $currentStockPricedQtyPerBrand[$bId] = ($currentStockPricedQtyPerBrand[$bId] ?? 0) + floatval($r->priced_qty ?? 0);
                }

                $inwardFromDateTillNowQuery = DB::table('stock_entry_items')
                    ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
                    ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
                    ->leftJoin('brands', function($join) {
                        $join->on(function($query) {
                            $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                                ->orOn(function($sub) {
                                    $sub->whereNull('stock_entry_items.brand_id')
                                        ->on('stock_entry_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                        ->whereRaw("NOT EXISTS (
                                            SELECT 1 FROM brands b2 
                                            WHERE stock_entry_items.art_no LIKE CONCAT(b2.code, '%') 
                                            AND LENGTH(b2.code) > LENGTH(brands.code)
                                        )");
                                });
                        });
                    })
                    ->where('stock_entry_items.stock_type', 'finished_goods')
                    ->where('stock_entry_items.qty_in', '>', 0)
                    ->whereNull('stock_entry_items.deleted_at')
                    ->where(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), '>=', $fromDate);

                if ($brandIdFilter) {
                    $inwardFromDateTillNowQuery->where('brands.id', $brandIdFilter);
                }
                if ($storeIdFilter) {
                    $inwardFromDateTillNowQuery->where('stock_entry_items.store_location_id', $storeIdFilter);
                }
                if ($warehouseIdFilter) {
                    $inwardFromDateTillNowQuery->where('stock_entry_items.warehouse_id', $warehouseIdFilter);
                }
                if ($storeTypeIdFilter) {
                    $this->applyFgStoreTypeFilter($inwardFromDateTillNowQuery, (int) $storeTypeIdFilter);
                }
                $inwardTillNowRows = $inwardFromDateTillNowQuery->select(
                    'brands.id as brand_id',
                    'styles.style_name',
                    DB::raw('SUM(stock_entry_items.qty_in) as inward_qty')
                )->groupBy('brands.id', 'styles.style_name')->get();
                $inwardTillNowPerBrand = [];
                $inwardTillNowStylesPerBrand = [];
                foreach ($inwardTillNowRows as $r) {
                    $bId = (int) $r->brand_id;
                    $qty = floatval($r->inward_qty);
                    $sName = trim((string) ($r->style_name ?? ''));
                    $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
                    $inwardTillNowPerBrand[$bId] = ($inwardTillNowPerBrand[$bId] ?? 0) + $qty;
                    $inwardTillNowStylesPerBrand[$bId][$sKey] = ($inwardTillNowStylesPerBrand[$bId][$sKey] ?? 0) + $qty;
                }

                $salesFromDateTillNowQuery = DB::table('sales_invoice_items')
                    ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                    ->leftJoin('stock_entry_items', 'sales_invoice_items.stock_entry_item_id', '=', 'stock_entry_items.id')
                    ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
                    ->leftJoin('brands', function($join) {
                        $join->on(function($query) {
                            $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                                ->orOn(function($sub) {
                                    $sub->whereNull('stock_entry_items.brand_id')
                                        ->on('sales_invoice_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                        ->whereRaw("NOT EXISTS (
                                            SELECT 1 FROM brands b2 
                                            WHERE sales_invoice_items.art_no LIKE CONCAT(b2.code, '%') 
                                            AND LENGTH(b2.code) > LENGTH(brands.code)
                                        )");
                                });
                        });
                    })
                    ->whereNull('sales_invoices.deleted_at')
                    ->whereNull('sales_invoice_items.deleted_at')
                    ->where('sales_invoices.inv_date', '>=', $fromDate);

                if ($brandIdFilter) {
                    $salesFromDateTillNowQuery->where('brands.id', $brandIdFilter);
                }
                if ($storeIdFilter) {
                    $salesFromDateTillNowQuery->where('stock_entry_items.store_location_id', $storeIdFilter);
                }
                if ($warehouseIdFilter) {
                    $salesFromDateTillNowQuery->where('stock_entry_items.warehouse_id', $warehouseIdFilter);
                }
                if ($storeTypeIdFilter) {
                    $salesFromDateTillNowQuery->whereRaw('COALESCE(stock_entry_items.store_type_id, sales_invoices.store_id) = ?', [$storeTypeIdFilter]);
                }
                $salesTillNowRows = $salesFromDateTillNowQuery->select(
                    'brands.id as brand_id',
                    'styles.style_name',
                    DB::raw('SUM(sales_invoice_items.quantity) as sales_qty')
                )->groupBy('brands.id', 'styles.style_name')->get();
                $salesTillNowPerBrand = [];
                $salesTillNowStylesPerBrand = [];
                foreach ($salesTillNowRows as $r) {
                    $bId = (int) $r->brand_id;
                    $qty = floatval($r->sales_qty);
                    $sName = trim((string) ($r->style_name ?? ''));
                    $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
                    $salesTillNowPerBrand[$bId] = ($salesTillNowPerBrand[$bId] ?? 0) + $qty;
                    $salesTillNowStylesPerBrand[$bId][$sKey] = ($salesTillNowStylesPerBrand[$bId][$sKey] ?? 0) + $qty;
                }

                $returnsTillNowData = $this->getStockInwardReturnsWithStylesPerBrand(
                    $brandIdFilter,
                    $storeIdFilter,
                    $warehouseIdFilter,
                    $storeTypeIdFilter,
                    fn ($q) => $q->where('credit_notes.note_date', '>=', $fromDate)
                );
                $returnsTillNowPerBrand = $returnsTillNowData['totals'];
                $returnsTillNowStylesPerBrand = $returnsTillNowData['styles'];

                $data = [];
                $totOpStock = 0;
                $totInward = 0;
                $totSales = 0;
                $totInwardByWh = [];
                $totSalesByWh = [];
                foreach ($warehouses as $wh) {
                    $totInwardByWh[$wh['id']] = 0;
                    $totSalesByWh[$wh['id']] = 0;
                }
                $totClosing = 0;
                $totSalesReturn = 0;
                $totNetClosing = 0;
                $totNetTotal = 0;

                foreach ($brands as $brand) {
                    $bId = $brand->id;

                    $currStock = floatval($currentStockPerBrand[$bId] ?? 0);
                    $inwardTillNow = floatval($inwardTillNowPerBrand[$bId] ?? 0);
                    $salesTillNow = floatval($salesTillNowPerBrand[$bId] ?? 0);
                    $returnsTillNow = floatval($returnsTillNowPerBrand[$bId] ?? 0);

                    $opStock = max(0, $currStock - $inwardTillNow + $salesTillNow - $returnsTillNow);

                    $inward = floatval($inwardPerBrand[$bId] ?? 0);
                    $sales = floatval($salesPerBrand[$bId] ?? 0);
                    $closing = $opStock + $inward - $sales;
                    $salesReturn = floatval($returnPerBrand[$bId] ?? 0);
                    $netClosing = $closing + $salesReturn;

                    if ($opStock == 0 && $inward == 0 && $sales == 0 && $closing == 0 && $salesReturn == 0 && $netClosing == 0) {
                        continue;
                    }

                    $brandPricedQty = floatval($currentStockPricedQtyPerBrand[$bId] ?? 0);
                    $brandAvgPrice = $brandPricedQty > 0 ? (floatval($currentStockValuePerBrand[$bId] ?? 0) / $brandPricedQty) : 0;
                    $netTotalAmount = $netClosing * $brandAvgPrice;

                    $totOpStock += $opStock;
                    $totInward += $inward;
                    $totSales += $sales;
                    $totClosing += $closing;
                    $totSalesReturn += $salesReturn;
                    $totNetClosing += $netClosing;
                    $totNetTotal += $netTotalAmount;

                    $formatStyleLines = function (array $styleMap): string {
                        $clean = [];
                        foreach ($styleMap as $sName => $sQty) {
                            if (round((float) $sQty, 0) != 0) {
                                $clean[$sName] = (float) $sQty;
                            }
                        }
                        if (empty($clean)) {
                            return '';
                        }
                        arsort($clean);
                        $html = '<div class="mt-1">';
                        foreach ($clean as $sName => $sQty) {
                            $html .= '<div class="text-muted style-split-item" style="font-size: 0.70rem; line-height: 1.3; white-space: nowrap;">'
                                . e($sName) . ': ' . number_format($sQty, 0)
                                . '</div>';
                        }
                        $html .= '</div>';
                        return $html;
                    };

                    $allBrandStyleKeys = array_unique(array_merge(
                        array_keys($currentStockStylesPerBrand[$bId] ?? []),
                        array_keys($inwardTillNowStylesPerBrand[$bId] ?? []),
                        array_keys($salesTillNowStylesPerBrand[$bId] ?? []),
                        array_keys($returnsTillNowStylesPerBrand[$bId] ?? []),
                        array_keys($inwardStylesPerBrand[$bId] ?? []),
                        array_keys($salesStylesPerBrand[$bId] ?? []),
                        array_keys($returnStylesPerBrand[$bId] ?? [])
                    ));
                    $opStyleMap = [];
                    $closingStyleMap = [];
                    $netClosingStyleMap = [];
                    foreach ($allBrandStyleKeys as $sKey) {
                        $cs = floatval($currentStockStylesPerBrand[$bId][$sKey] ?? 0);
                        $itn = floatval($inwardTillNowStylesPerBrand[$bId][$sKey] ?? 0);
                        $stn = floatval($salesTillNowStylesPerBrand[$bId][$sKey] ?? 0);
                        $rtn = floatval($returnsTillNowStylesPerBrand[$bId][$sKey] ?? 0);
                        $inP = floatval($inwardStylesPerBrand[$bId][$sKey] ?? 0);
                        $saP = floatval($salesStylesPerBrand[$bId][$sKey] ?? 0);
                        $retP = floatval($returnStylesPerBrand[$bId][$sKey] ?? 0);
                        $opS = $cs - $itn + $stn - $rtn;
                        $clS = $opS + $inP - $saP;
                        $netClS = $clS + $retP;
                        $opStyleMap[$sKey] = $opS;
                        $closingStyleMap[$sKey] = $clS;
                        $netClosingStyleMap[$sKey] = $netClS;
                    }

                    $bNameSafe = addslashes($brand->brand_name);
                    $salesLink = $sales > 0 
                        ? '<a href="javascript:void(0)" onclick="drillDownToStockInwardSalesInvoices(event, ' . $bId . ', \'' . $bNameSafe . '\', \'\')" class="text-primary fw-bold text-decoration-underline" title="View Sales Invoices">' . number_format($sales, 0) . '</a>' . $formatStyleLines($salesStylesPerBrand[$bId] ?? [])
                        : '';

                    $rowArr = [
                        'DT_RowAttr' => [
                            'onclick' => "drillDownToStockInwardSalesDetails({$bId}, '{$bNameSafe}')",
                            'style' => 'cursor: pointer;',
                            'data-brand-id' => $bId,
                            'data-brand-name' => $brand->brand_name
                        ],
                        'brand' => '<strong>' . htmlspecialchars($brand->brand_name) . '</strong>',
                        'op_stock' => $opStock != 0 ? ('<div class="fw-bold text-dark">' . number_format($opStock, 0) . '</div>' . $formatStyleLines($opStyleMap)) : '',
                        'inward' => $inward > 0 ? ('<div class="fw-bold text-dark">' . number_format($inward, 0) . '</div>' . $formatStyleLines($inwardStylesPerBrand[$bId] ?? [])) : '',
                        'sales' => $salesLink,
                        'closing' => $closing != 0 ? ('<div class="fw-bold text-dark">' . number_format($closing, 0) . '</div>' . $formatStyleLines($closingStyleMap)) : '',
                        'sales_return' => $salesReturn > 0 ? ('<div class="fw-bold text-dark">' . number_format($salesReturn, 0) . '</div>' . $formatStyleLines($returnStylesPerBrand[$bId] ?? [])) : '',
                        'net_closing' => $netClosing != 0 ? ('<div class="fw-bold text-dark">' . number_format($netClosing, 0) . '</div>' . $formatStyleLines($netClosingStyleMap)) : '',
                        'net_total' => $netTotalAmount != 0 ? ('<div class="fw-bold text-dark text-nowrap">&#8377; ' . number_format($netTotalAmount, 2) . '</div>') : '',
                    ];

                    foreach ($warehouses as $wh) {
                        $wId = $wh['id'];
                        $whIn = floatval($inwardByBrandWh[$bId][$wId] ?? 0);
                        $whSa = floatval($salesByBrandWh[$bId][$wId] ?? 0);
                        $totInwardByWh[$wId] += $whIn;
                        $totSalesByWh[$wId] += $whSa;

                        $rowArr['inward_wh_' . $wId] = $whIn > 0
                            ? ('<div class="fw-bold text-dark">' . number_format($whIn, 0) . '</div>' . $formatStyleLines($inwardStylesByBrandWh[$bId][$wId] ?? []))
                            : '';
                        $rowArr['sales_wh_' . $wId] = $whSa > 0
                            ? ('<div><a href="javascript:void(0)" onclick="drillDownToStockInwardSalesInvoices(event, ' . $bId . ', \'' . $bNameSafe . '\', \'\')" class="text-primary fw-bold text-decoration-underline" title="View Sales Invoices">' . number_format($whSa, 0) . '</a></div>' . $formatStyleLines($salesStylesByBrandWh[$bId][$wId] ?? []))
                            : '';
                    }

                    $data[] = $rowArr;
                }

                $recordsTotal = count($data);
                $recordsFiltered = $recordsTotal;

                if ($length != -1) {
                    $data = array_slice($data, $start, $length);
                }

                $totalsArr = [
                    'op_stock' => number_format($totOpStock, 0),
                    'inward' => number_format($totInward, 0),
                    'sales' => number_format($totSales, 0),
                    'closing' => number_format($totClosing, 0),
                    'sales_return' => number_format($totSalesReturn, 0),
                    'net_closing' => number_format($totNetClosing, 0),
                    'net_total' => '&#8377; ' . number_format($totNetTotal, 2),
                ];
                foreach ($warehouses as $wh) {
                    $wId = $wh['id'];
                    $totalsArr['inward_wh_' . $wId] = number_format($totInwardByWh[$wId], 0);
                    $totalsArr['sales_wh_' . $wId] = number_format($totSalesByWh[$wId], 0);
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'warehouses' => $warehouses,
                    'data' => $data,
                    'totals' => $totalsArr,
                ]);

            case 'brandwise-sales':
                $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : date('Y-m-d', strtotime('-30 days'));
                $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : date('Y-m-d');

                $allowedStoreIds = DB::table('store_types')
                    ->whereIn('store_type_name', ['FINISHED GOODS', 'SINGLE STORE (ASSORTED)'])
                    ->pluck('id')
                    ->toArray();
                if (empty($allowedStoreIds)) {
                    $allowedStoreIds = [3, 12];
                }

                $query = SalesInvoiceItem::query()
                    ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                    ->leftJoin('stock_entry_items', 'sales_invoice_items.stock_entry_item_id', '=', 'stock_entry_items.id')
                    ->leftJoin('brands', function($join) {
                        $join->on(function($query) {
                            $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                                ->orOn(function($sub) {
                                    $sub->whereNull('stock_entry_items.brand_id')
                                        ->on('sales_invoice_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                        ->whereRaw("NOT EXISTS (
                                            SELECT 1 FROM brands b2 
                                            WHERE sales_invoice_items.art_no LIKE CONCAT(b2.code, '%') 
                                            AND LENGTH(b2.code) > LENGTH(brands.code)
                                        ) ");
                                });
                        });
                    })
                    ->whereNull('sales_invoices.deleted_at')
                    ->whereNull('sales_invoice_items.deleted_at')
                    ->where(function ($q) {
                        $q->whereNull('sales_invoices.invoice_status')
                          ->orWhereRaw('LOWER(sales_invoices.invoice_status) != ?', ['cancelled']);
                    })
                    ->where(function ($q) {
                        $q->whereNull('sales_invoices.einvoice_status')
                          ->orWhereRaw('LOWER(sales_invoices.einvoice_status) != ?', ['cancelled']);
                    })
                    ->whereNull('sales_invoices.cancellation_date')
                    ->where(function ($q) use ($allowedStoreIds) {
                        $q->whereIn('sales_invoices.store_id', $allowedStoreIds)
                          ->orWhereNull('sales_invoices.store_id');
                    })
                    ->whereBetween('sales_invoices.inv_date', [$fromDate, $toDate]);

                if ($request->brand_id) {
                    $query->where('brands.id', $request->brand_id);
                }
                if ($request->store_id) {
                    $query->where('sales_invoices.store_location_id', $request->store_id);
                }
                if ($request->customer_id) {
                    $query->where('sales_invoices.customer_id', $request->customer_id);
                }
                if ($search) {
                    $query->where(DB::raw("COALESCE(brands.brand_name, 'Unassigned')"), 'like', "%{$search}%");
                }

                $query->select(
                    DB::raw("COALESCE(brands.brand_name, 'Unassigned') as brand"),
                    DB::raw('COALESCE(brands.id, 0) as brand_id'),
                    DB::raw('SUM(sales_invoice_items.quantity) as sold_qty'),
                    DB::raw('SUM(sales_invoice_items.amount) as without_tax_amount'),
                    DB::raw('SUM(CASE WHEN sales_invoices.sub_total > 0 THEN sales_invoice_items.amount * (sales_invoices.total / sales_invoices.sub_total) ELSE sales_invoice_items.amount END) as taxable_amount'),
                    DB::raw('SUM(CASE WHEN sales_invoices.sub_total > 0 THEN sales_invoice_items.amount * (sales_invoices.tax_amount / sales_invoices.sub_total) ELSE 0 END) as tax_amount'),
                    DB::raw('SUM(CASE WHEN sales_invoices.sub_total > 0 THEN sales_invoice_items.amount * ((sales_invoices.grand_total - sales_invoices.total - sales_invoices.tax_amount) / sales_invoices.sub_total) ELSE 0 END) as round_off_amount'),
                    DB::raw('SUM(CASE WHEN sales_invoices.sub_total > 0 THEN sales_invoice_items.amount * (sales_invoices.grand_total / sales_invoices.sub_total) ELSE sales_invoice_items.amount END) as total_amount')
                )->groupBy(DB::raw("COALESCE(brands.brand_name, 'Unassigned')"), DB::raw('COALESCE(brands.id, 0)'));

                $recordsTotal = DB::query()->fromSub($query, 'sub')->count();
                $recordsFiltered = $recordsTotal;

                $salesTotalsRow = DB::query()->fromSub($query, 'sub')->selectRaw('
                    SUM(sold_qty) as sum_qty,
                    SUM(without_tax_amount) as sum_without_tax,
                    SUM(taxable_amount) as sum_taxable,
                    SUM(tax_amount) as sum_tax,
                    SUM(round_off_amount) as sum_round_off,
                    SUM(total_amount) as sum_total
                ')->first();

                $sumRoundOff = (float)($salesTotalsRow->sum_round_off ?? 0);
                $sumRoundOffFormatted = ($sumRoundOff < 0 ? '-₹' . number_format(abs($sumRoundOff), 2) : '₹' . number_format($sumRoundOff, 2));

                $totals = [
                    'sold_qty' => number_format($salesTotalsRow->sum_qty ?? 0, 0),
                    'without_tax_amount' => '₹' . number_format($salesTotalsRow->sum_without_tax ?? 0, 2),
                    'taxable_amount' => '₹' . number_format($salesTotalsRow->sum_taxable ?? 0, 2),
                    'tax_amount' => '₹' . number_format($salesTotalsRow->sum_tax ?? 0, 2),
                    'round_off_amount' => $sumRoundOffFormatted,
                    'total_amount' => '₹' . number_format($salesTotalsRow->sum_total ?? 0, 2),
                    'sales_value' => '₹' . number_format($salesTotalsRow->sum_without_tax ?? 0, 2),
                ];

                if ($length != -1) {
                    $query->skip($start)->take($length);
                }

                $brandwiseSales = $query->get();

                $totalAmountSum = $salesTotalsRow->sum_total ?? 0;

                $data = [];
                foreach ($brandwiseSales as $sale) {
                    $trend = $totalAmountSum > 0 ? round(($sale->total_amount / $totalAmountSum) * 100, 1) : 0;

                    $trendHtml = '';
                    if ($trend > 0) {
                        $trendHtml = '<span class="text-success fw-bold">' . number_format($trend, 1) . '%</span>';
                    } else {
                        $trendHtml = '<span class="text-muted">0.0%</span>';
                    }

                    $roundOffVal = (float)($sale->round_off_amount ?? 0);
                    $roundOffFormatted = ($roundOffVal < 0 ? '-₹' . number_format(abs($roundOffVal), 2) : '₹' . number_format($roundOffVal, 2));

                    $data[] = [
                        'brand' => '<strong>' . ($sale->brand ?: 'Unassigned') . '</strong>',
                        'sold_qty' => number_format($sale->sold_qty ?? 0, 0),
                        'without_tax_amount' => '₹' . number_format($sale->without_tax_amount ?? 0, 2),
                        'taxable_amount' => '₹' . number_format($sale->taxable_amount ?? 0, 2),
                        'tax_amount' => '₹' . number_format($sale->tax_amount ?? 0, 2),
                        'round_off_amount' => $roundOffFormatted,
                        'total_amount' => '₹' . number_format($sale->total_amount ?? 0, 2),
                        'sales_value' => '₹' . number_format($sale->without_tax_amount ?? 0, 2),
                        'trend' => $trendHtml,
                    ];
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'data' => $data,
                    'totals' => $totals,
                ]);

            case 'brandwise-stock':
                $agingFilter = $request->aging_filter;
                $warehouseId = ($request->warehouse_id && $request->warehouse_id !== 'all') ? $request->warehouse_id : null;
                $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
                $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;

                $sleeveNormalizedSql = "CASE
                    WHEN UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, ''))) IN ('FS', 'F/S', 'FULL', 'FULL SLEEVE') THEN 'Full'
                    WHEN UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, ''))) IN ('HS', 'H/S', 'HALF', 'HALF SLEEVE') THEN 'Half'
                    ELSE COALESCE(NULLIF(TRIM(stock_entry_items.sleeve_type), ''), '-')
                END";

                $weightedValueSql = "ROUND(
                    SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) *
                    CASE
                        WHEN SUM(CASE WHEN stock_entry_items.qty_in > 0 THEN stock_entry_items.qty_in ELSE 0 END) > 0
                            THEN SUM(CASE WHEN stock_entry_items.qty_in > 0 THEN stock_entry_items.qty_in * stock_entry_items.price ELSE 0 END)
                                / SUM(CASE WHEN stock_entry_items.qty_in > 0 THEN stock_entry_items.qty_in ELSE 0 END)
                        WHEN SUM(CASE WHEN stock_entry_items.qty_out > 0 THEN stock_entry_items.qty_out ELSE 0 END) > 0
                            THEN SUM(CASE WHEN stock_entry_items.qty_out > 0 THEN stock_entry_items.qty_out * stock_entry_items.price ELSE 0 END)
                                / SUM(CASE WHEN stock_entry_items.qty_out > 0 THEN stock_entry_items.qty_out ELSE 0 END)
                        ELSE 0
                    END
                , 2)";

                $itemQuery = StockEntryItem::query()
                    ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
                    ->leftJoin('brands', function($join) {
                        $join->on(function($query) {
                            $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                                ->orOn(function($sub) {
                                    $sub->whereNull('stock_entry_items.brand_id')
                                        ->on('stock_entry_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                        ->whereRaw("NOT EXISTS (
                                            SELECT 1 FROM brands b2 
                                            WHERE stock_entry_items.art_no LIKE CONCAT(b2.code, '%') 
                                            AND LENGTH(b2.code) > LENGTH(brands.code)
                                        )");
                                });
                        });
                    })
                    ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
                    ->select(
                        'brands.id as brand_id',
                        'brands.brand_name as brand',
                        DB::raw('COALESCE(styles.id, 0) as style_id'),
                        DB::raw("COALESCE(styles.style_name, '(No Style)') as style_name"),
                        'stock_entry_items.art_no',
                        DB::raw("{$sleeveNormalizedSql} as sleeve"),
                        DB::raw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as item_qty'),
                        DB::raw("{$weightedValueSql} as item_value"),
                        DB::raw('AVG(DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at))) as avg_stock_days')
                    )
                    ->where('stock_entry_items.stock_type', 'finished_goods')
                    ->whereNull('stock_entry_items.deleted_at')
                    ->whereNotNull('brands.id');

                if ($fromDate || $toDate) {
                    if ($fromDate && $toDate) {
                        $itemQuery->whereBetween(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), [$fromDate, $toDate]);
                    } elseif ($fromDate) {
                        $itemQuery->where(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), '>=', $fromDate);
                    } elseif ($toDate) {
                        $itemQuery->where(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), '<=', $toDate);
                    }
                }

                if ($agingFilter === '0-30') {
                    $itemQuery->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) <= 30');
                } elseif ($agingFilter === '31-60') {
                    $itemQuery->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) BETWEEN 31 AND 60');
                } elseif ($agingFilter === '61-90') {
                    $itemQuery->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) BETWEEN 61 AND 90');
                } elseif ($agingFilter === '91+') {
                    $itemQuery->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) > 90');
                }

                if ($warehouseId) {
                    $itemQuery->where('stock_entry_items.warehouse_id', $warehouseId);
                }

                if ($request->brand_id) {
                    $itemQuery->where('brands.id', $request->brand_id);
                }
                if ($request->store_id) {
                    $itemQuery->where('stock_entry_items.store_location_id', $request->store_id);
                }
                
                if ($search) {
                    $itemQuery->where('brands.brand_name', 'like', "%{$search}%");
                }

                $itemQuery->groupBy(
                    'brands.id',
                    'brands.brand_name',
                    DB::raw('COALESCE(styles.id, 0)'),
                    DB::raw("COALESCE(styles.style_name, '(No Style)')"),
                    'stock_entry_items.art_no',
                    DB::raw('sleeve')
                )->havingRaw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) > 0');

                $query = DB::query()
                    ->fromSub($itemQuery, 'fg')
                    ->select(
                        'fg.brand_id',
                        'fg.brand',
                        DB::raw('SUM(fg.item_qty) as total_qty'),
                        DB::raw('SUM(fg.item_value) as stock_value'),
                        DB::raw('ROUND(AVG(fg.avg_stock_days)) as avg_stock_days')
                    )
                    ->groupBy('fg.brand_id', 'fg.brand');

                $recordsTotal = DB::query()->fromSub($query, 'sub')->count();
                $recordsFiltered = $recordsTotal;

                $totalsRow = DB::query()->fromSub($query, 'sub')->selectRaw('
                    SUM(CASE WHEN total_qty > 0 THEN total_qty ELSE 0 END) as sum_qty, 
                    SUM(CASE WHEN stock_value > 0 THEN stock_value ELSE 0 END) as sum_value
                ')->first();
                $totals = [
                    'total_qty' => number_format($totalsRow->sum_qty ?? 0, 0),
                    'stock_value' => '₹' . number_format($totalsRow->sum_value ?? 0, 2),
                ];

                if ($request->has('order')) {
                    $orderColIdx = intval($request->input('order.0.column'));
                    $orderDir = $request->input('order.0.dir') === 'desc' ? 'desc' : 'asc';
                    $columnsMap = [
                        0 => 'fg.brand',
                        1 => 'total_qty',
                        2 => 'avg_stock_days',
                        3 => 'stock_value',
                    ];
                    if (isset($columnsMap[$orderColIdx])) {
                        $query->orderBy($columnsMap[$orderColIdx], $orderDir);
                    } else {
                        $query->orderBy('fg.brand', 'asc');
                    }
                } else {
                    $query->orderBy('fg.brand', 'asc');
                }

                if ($length != -1) {
                    $query->skip($start)->take($length);
                }

                $brandwiseStock = $query->get();

                $pageBrandIds = $brandwiseStock->pluck('brand_id')->filter()->values()->all();
                $styleBreakdown = [];
                if (!empty($pageBrandIds)) {
                    $styleItemQuery = (clone $itemQuery)->whereIn('brands.id', $pageBrandIds);
                    $styleRows = DB::query()
                        ->fromSub($styleItemQuery, 'fg')
                        ->select(
                            'fg.brand_id',
                            'fg.style_name',
                            DB::raw('SUM(fg.item_qty) as style_qty')
                        )
                        ->groupBy('fg.brand_id', 'fg.style_name')
                        ->get();

                    $mergedStyles = [];
                    foreach ($styleRows as $sr) {
                        $sName = trim((string) ($sr->style_name ?? ''));
                        $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
                        $mergedStyles[$sr->brand_id][$sKey] = ($mergedStyles[$sr->brand_id][$sKey] ?? 0.0) + (float) $sr->style_qty;
                    }
                    foreach ($mergedStyles as $bId => $sMap) {
                        $sMap = array_filter($sMap, fn ($v) => round((float) $v, 2) != 0.0);
                        arsort($sMap);
                        foreach ($sMap as $sName => $sQty) {
                            $styleBreakdown[$bId][] = [
                                'style' => $sName,
                                'qty' => (float) $sQty,
                            ];
                        }
                    }
                }

                $data = [];
                
                foreach ($brandwiseStock as $stock) {
                    $brandId = $stock->brand_id ?? 0;
                    $brandName = addslashes($stock->brand ?? '-');

                    $avgDays = $stock->avg_stock_days;
                    if ($avgDays !== null && $stock->total_qty > 0) {
                        $d = intval($avgDays);
                        $badgeClass = ($d <= 30) ? 'bg-label-success' : (($d <= 60) ? 'bg-label-info' : (($d <= 90) ? 'bg-label-warning' : 'bg-label-danger'));
                        $daysBadge = '<span class="badge ' . $badgeClass . ' fw-bold">' . $d . ' Days</span>';
                    } else {
                        $daysBadge = '-';
                    }

                    $stockHtml = '<div><span class="badge bg-label-primary fs-6 fw-bold">' . number_format($stock->total_qty ?? 0, 0) . '</span></div>';
                    if (!empty($styleBreakdown[$brandId])) {
                        $stockHtml .= '<div class="mt-1">';
                        foreach ($styleBreakdown[$brandId] as $sb) {
                            $stockHtml .= '<div class="text-muted style-split-item" style="font-size: 0.72rem; line-height: 1.35; white-space: nowrap;">'
                                . e($sb['style']) . ': ' . number_format($sb['qty'], 0)
                                . '</div>';
                        }
                        $stockHtml .= '</div>';
                    }

                    $data[] = [
                        'DT_RowAttr' => [
                            'onclick' => "drillDownToStyle({$brandId}, '{$brandName}')",
                            'style' => 'cursor: pointer;',
                            'data-brand-id' => $brandId,
                            'data-brand-name' => $stock->brand ?? '-'
                        ],
                        'brand' => '<strong class="text-uppercase text-primary">' . ($stock->brand ?? '-') . '</strong>',
                        'total_qty' => $stockHtml,
                        'stock_days' => $daysBadge,
                        'stock_value' => '₹' . number_format($stock->stock_value ?? 0, 2),
                    ];
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'data' => $data,
                    'totals' => $totals,
                ]);

            case 'assorted-stock':
                $brandIdFilter = $request->brand_id;
                $storeIdFilter = $request->store_id;
                $warehouseId = ($request->warehouse_id && $request->warehouse_id !== 'all') ? $request->warehouse_id : null;
                $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
                $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;

                $assortedStoreTypeId = $this->resolveAssortedStoreTypeId();

                $subQuery = StockEntryItem::query()
                    ->select(
                        'stock_entry_items.brand_id',
                        'stock_entry_items.style_id',
                        'stock_entry_items.art_no',
                        'stock_entry_items.sleeve_type',
                        DB::raw("SUM(CASE WHEN stock_entry_items.size = '38' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q38"),
                        DB::raw("SUM(CASE WHEN stock_entry_items.size = '40' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q40"),
                        DB::raw("SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as total_qty")
                    )
                    ->where('stock_entry_items.stock_type', 'finished_goods')
                    ->where('stock_entry_items.store_type_id', $assortedStoreTypeId)
                    ->whereNull('stock_entry_items.deleted_at');

                if ($warehouseId) {
                    $subQuery->where('stock_entry_items.warehouse_id', $warehouseId);
                }
                if ($storeIdFilter) {
                    $subQuery->where('stock_entry_items.store_location_id', $storeIdFilter);
                }
                if ($brandIdFilter) {
                    $subQuery->where('stock_entry_items.brand_id', $brandIdFilter);
                }
                if ($fromDate || $toDate) {
                    $subQuery->where(function($q) use ($fromDate, $toDate) {
                        $q->whereHas('stockEntry', function($se) use ($fromDate, $toDate) {
                            if ($fromDate && $toDate) {
                                $se->whereBetween('stock_date', [$fromDate, $toDate]);
                            } elseif ($fromDate) {
                                $se->where('stock_date', '>=', $fromDate);
                            } elseif ($toDate) {
                                $se->where('stock_date', '<=', $toDate);
                            }
                        })->orWhere(function($sub) use ($fromDate, $toDate) {
                            $sub->whereNull('stock_entry_id');
                            if ($fromDate && $toDate) {
                                $sub->whereBetween(DB::raw('DATE(created_at)'), [$fromDate, $toDate]);
                            } elseif ($fromDate) {
                                $sub->where(DB::raw('DATE(created_at)'), '>=', $fromDate);
                            } elseif ($toDate) {
                                $sub->where(DB::raw('DATE(created_at)'), '<=', $toDate);
                            }
                        });
                    });
                }

                $subQuery->groupBy(
                    'stock_entry_items.brand_id',
                    'stock_entry_items.style_id',
                    'stock_entry_items.art_no',
                    'stock_entry_items.sleeve_type'
                )->havingRaw('total_qty > 0');

                $query = DB::query()->fromSub($subQuery, 'assorted')
                    ->join('brands', 'assorted.brand_id', '=', 'brands.id')
                    ->select(
                        'brands.id as brand_id',
                        'brands.brand_name',
                        DB::raw('COUNT(DISTINCT assorted.style_id) as style_count'),
                        DB::raw('COUNT(DISTINCT assorted.art_no) as art_count'),
                        DB::raw('SUM(assorted.total_qty) as assorted_qty')
                    );

                if ($search) {
                    $query->where('brands.brand_name', 'like', "%{$search}%");
                }

                $query->groupBy('brands.id', 'brands.brand_name');

                $recordsTotal = DB::query()->fromSub($query, 'sub')->count();
                $recordsFiltered = $recordsTotal;

                $totalQtySum = DB::query()->fromSub($query, 'sub')->sum('assorted_qty');

                $query->orderBy('assorted_qty', 'desc');

                if ($length != -1) {
                    $query->skip($start)->take($length);
                }

                $brandsList = $query->get();
                $data = [];

                foreach ($brandsList as $item) {
                    $bId = $item->brand_id;
                    $bName = addslashes($item->brand_name);
                    $data[] = [
                        'DT_RowAttr' => [
                            'onclick' => "drillDownToAssortedStyle({$bId}, '" . htmlspecialchars($bName, ENT_QUOTES) . "')",
                            'style' => 'cursor: pointer;'
                        ],
                        'brand' => '<strong class="text-uppercase text-primary">' . htmlspecialchars($item->brand_name) . '</strong>',
                        'style_count' => '<span class="badge bg-label-info">' . number_format($item->style_count ?? 0, 0) . ' Styles</span>',
                        'art_count' => '<span class="badge bg-label-secondary">' . number_format($item->art_count ?? 0, 0) . ' Art Nos</span>',
                        'stock_qty' => '<span class="badge bg-label-primary fs-6 fw-bold">' . number_format($item->assorted_qty ?? 0, 0) . '</span>',
                    ];
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'data' => $data,
                    'totals' => [
                        'stock_qty' => number_format($totalQtySum ?? 0, 0)
                    ]
                ]);

            case 'order-dispatch':
                $soArtSub = DB::table('sales_order_items')->select('sale_order_id', 'art_no', DB::raw('SUM(qty) as ord_art_qty'))->whereNull('deleted_at')->groupBy('sale_order_id', 'art_no');

                $invArtSub = DB::table('sales_invoices as si')->join('sales_invoice_items as sii', 'si.id', '=', 'sii.sales_invoice_id')->whereNull('si.deleted_at')->whereNull('sii.deleted_at')->whereNotNull('si.so_id')->select('si.so_id', 'sii.art_no', DB::raw('SUM(sii.quantity) as inv_art_qty'))->groupBy('si.so_id', 'sii.art_no');

                $invSummarySub = DB::query()->fromSub($invArtSub, 'inv')
                    ->leftJoinSub($soArtSub, 'so_art', function($join) {
                        $join->on('inv.so_id', '=', 'so_art.sale_order_id')
                             ->on('inv.art_no', '=', 'so_art.art_no');
                    })
                    ->selectRaw('
                        inv.so_id,
                        SUM(CASE 
                            WHEN so_art.ord_art_qty IS NOT NULL THEN LEAST(so_art.ord_art_qty, inv.inv_art_qty) 
                            ELSE 0 
                        END) as ordered_invoiced_qty,
                        SUM(CASE 
                            WHEN so_art.ord_art_qty IS NOT NULL THEN GREATEST(0, inv.inv_art_qty - so_art.ord_art_qty) 
                            ELSE inv.inv_art_qty 
                        END) as open_order_qty,
                        SUM(inv.inv_art_qty) as dispatched_qty
                    ')
                    ->groupBy('inv.so_id');

                // 3. Main Query on sales_orders
                $query = DB::table('sales_orders')
                    ->leftJoin('customers', 'sales_orders.customer_id', '=', 'customers.id')
                    ->leftJoin('places', 'customers.place_id', '=', 'places.id')
                    ->leftJoin('cities', 'customers.city_id', '=', 'cities.id')
                    ->leftJoinSub($invSummarySub, 'inv_sum', 'sales_orders.id', '=', 'inv_sum.so_id')
                    ->select(
                        'sales_orders.id',
                        'sales_orders.so_no',
                        'sales_orders.order_no',
                        'sales_orders.orderaxe_ref_id',
                        'sales_orders.so_date',
                        'sales_orders.delivery_date',
                        'sales_orders.request_date',
                        'sales_orders.order_type',
                        'customers.name as customer_name',
                        DB::raw("COALESCE(places.place_name, cities.city_name, '-') as place_name"),
                        DB::raw('COALESCE(sales_orders.total_qty, 0) as ordered_qty'),
                        DB::raw('COALESCE(inv_sum.ordered_invoiced_qty, 0) as ordered_invoiced_qty'),
                        DB::raw('COALESCE(inv_sum.open_order_qty, 0) as open_order_qty'),
                        DB::raw('COALESCE(inv_sum.dispatched_qty, 0) as dispatched_qty'),
                        'sales_orders.status'
                    )
                    ->whereNull('sales_orders.deleted_at');

                if ($request->from_date) {
                    $query->where('sales_orders.so_date', '>=', date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))));
                }
                if ($request->to_date) {
                    $query->where('sales_orders.so_date', '<=', date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))));
                }
                if ($request->brand_id) {
                    $query->whereExists(function ($q) use ($request) {
                        $q->select(DB::raw(1))
                            ->from('sales_order_items')
                            ->leftJoin('brands', function($join) {
                                $join->on('sales_order_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                    ->whereRaw("NOT EXISTS (
                                    SELECT 1 FROM brands b2 
                                    WHERE sales_order_items.art_no LIKE CONCAT(b2.code, '%') 
                                    AND LENGTH(b2.code) > LENGTH(brands.code)
                                    )");
                            })
                            ->whereColumn('sales_order_items.sale_order_id', 'sales_orders.id')
                            ->where('brands.id', $request->brand_id)
                            ->whereNull('sales_order_items.deleted_at');
                    });
                }
                if ($request->customer_id) {
                    $query->where('sales_orders.customer_id', $request->customer_id);
                }
                if ($request->store_id) {
                    $query->where('sales_orders.store_id', $request->store_id);
                }

                if ($request->order_status) {
                    $stFilter = strtolower(trim($request->order_status));
                    if ($stFilter === 'cancelled') {
                        $query->whereRaw('LOWER(sales_orders.status) = ?', ['cancelled']);
                    } elseif ($stFilter === 'dispatched' || $stFilter === 'completed') {
                        $query->whereRaw('LOWER(COALESCE(sales_orders.status, "")) != ?', ['cancelled'])
                              ->where(function($sub) {
                                  $sub->whereRaw('LOWER(sales_orders.status) = ?', ['dispatched'])
                                      ->orWhereRaw('(COALESCE(sales_orders.total_qty, 0) > 0 AND GREATEST(0, COALESCE(sales_orders.total_qty, 0) - COALESCE(inv_sum.ordered_invoiced_qty, 0)) = 0 AND (COALESCE(inv_sum.dispatched_qty, 0) > 0 OR COALESCE(inv_sum.ordered_invoiced_qty, 0) > 0))');
                              });
                    } elseif ($stFilter === 'partially_delivery' || $stFilter === 'partial') {
                        $query->whereRaw('LOWER(COALESCE(sales_orders.status, "")) != ?', ['cancelled'])
                              ->whereRaw('LOWER(COALESCE(sales_orders.status, "")) != ?', ['dispatched'])
                              ->whereRaw('(COALESCE(inv_sum.dispatched_qty, 0) > 0 OR COALESCE(inv_sum.ordered_invoiced_qty, 0) > 0)')
                              ->whereRaw('GREATEST(0, COALESCE(sales_orders.total_qty, 0) - COALESCE(inv_sum.ordered_invoiced_qty, 0)) > 0');
                    } elseif ($stFilter === 'pending') {
                        $query->whereRaw('LOWER(COALESCE(sales_orders.status, "")) != ?', ['cancelled'])
                              ->whereRaw('LOWER(COALESCE(sales_orders.status, "")) != ?', ['dispatched'])
                              ->whereRaw('(COALESCE(inv_sum.dispatched_qty, 0) = 0 AND COALESCE(inv_sum.ordered_invoiced_qty, 0) = 0)');
                    }
                }
                
                if ($search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('sales_orders.so_no', 'like', "%{$search}%")
                          ->orWhere('sales_orders.order_no', 'like', "%{$search}%")
                          ->orWhere('sales_orders.orderaxe_ref_id', 'like', "%{$search}%")
                          ->orWhere('customers.name', 'like', "%{$search}%")
                          ->orWhere('places.place_name', 'like', "%{$search}%")
                          ->orWhere('cities.city_name', 'like', "%{$search}%");
                    });
                }

                $recordsTotal = DB::query()->fromSub($query, 'sub')->count();
                $recordsFiltered = $recordsTotal;

                $totalsRow = DB::query()->fromSub($query, 'sub')->selectRaw('
                    SUM(ordered_qty) as total_ordered,
                    SUM(ordered_invoiced_qty) as total_invoiced,
                    SUM(open_order_qty) as total_open_order,
                    SUM(dispatched_qty) as total_dispatched,
                    SUM(GREATEST(0, ordered_qty - ordered_invoiced_qty)) as total_pending
                ')->first();

                if ($request->has('order')) {
                    $orderColIdx = intval($request->input('order.0.column'));
                    $orderDir = $request->input('order.0.dir') === 'desc' ? 'desc' : 'asc';
                    $columnsMap = [
                        0 => 'sales_orders.so_date',
                        1 => 'sales_orders.order_no',
                        2 => 'sales_orders.delivery_date',
                        3 => 'sales_orders.order_type',
                        4 => 'customers.name',
                        5 => 'place_name',
                        6 => 'ordered_qty',
                        7 => 'ordered_invoiced_qty',
                        8 => 'open_order_qty',
                        9 => 'dispatched_qty',
                        10 => 'ordered_qty',
                        11 => 'ordered_invoiced_qty',
                        12 => 'sales_orders.status',
                    ];
                    if (isset($columnsMap[$orderColIdx])) {
                        $query->orderBy($columnsMap[$orderColIdx], $orderDir);
                    } else {
                        $query->orderBy('sales_orders.id', 'desc');
                    }
                } else {
                    $query->orderBy('sales_orders.id', 'desc');
                }

                if ($length != -1) {
                    $query->skip($start)->take($length);
                }

                $orderVsDispatch = $query->get();
                $data = [];
                
                foreach ($orderVsDispatch as $so) {
                    $orderNo = !empty($so->order_no) ? $so->order_no : (!empty($so->orderaxe_ref_id) ? $so->orderaxe_ref_id : $so->so_no);
                    $orderNoHtml = '<strong class="text-primary">' . htmlspecialchars($orderNo) . '</strong>';
                    if ($orderNo !== $so->so_no) {
                        $orderNoHtml .= '<br><span class="text-muted" style="font-size: 0.72rem;">(' . htmlspecialchars($so->so_no) . ')</span>';
                    }

                    $orderDate = !empty($so->so_date) ? date('d-m-Y', strtotime($so->so_date)) : '-';
                    $delDate = (!empty($so->delivery_date) && $so->delivery_date != '0000-00-00')
                        ? date('d-m-Y', strtotime($so->delivery_date))
                        : ((!empty($so->request_date) && $so->request_date != '0000-00-00') ? date('d-m-Y', strtotime($so->request_date)) : '-');

                    $prioRaw = strtoupper(trim($so->order_type ?: 'Regular'));
                    $prioClass = match($prioRaw) {
                        'URGENT' => 'bg-label-danger',
                        'CUSTOMER ORDER' => 'bg-label-primary',
                        'OPEN' => 'bg-label-info',
                        'SAMPLE' => 'bg-label-warning',
                        default => 'bg-label-secondary'
                    };
                    $priorityHtml = '<span class="badge ' . $prioClass . ' fw-semibold">' . htmlspecialchars($so->order_type ?: 'Regular') . '</span>';

                    $ordQty = (float)($so->ordered_qty ?? 0);
                    $ordInvQty = (float)($so->ordered_invoiced_qty ?? 0);
                    $openOrdQty = (float)($so->open_order_qty ?? 0);
                    $dispQty = (float)($so->dispatched_qty ?? 0);
                    $pendingQty = max(0, $ordQty - $ordInvQty);

                    $completionPc = $ordQty > 0 ? min(100, round(($ordInvQty / $ordQty) * 100)) : ($dispQty > 0 ? 100 : 0);
                    $pcClass = ($completionPc >= 100) ? 'bg-success' : (($completionPc >= 50) ? 'bg-warning' : 'bg-danger');
                    $completionHtml = '
                        <div class="d-flex align-items-center justify-content-center gap-1">
                            <span class="fw-bold me-1" style="font-size: 0.75rem;">' . $completionPc . '%</span>
                            <div class="progress" style="height: 6px; width: 45px;">
                                <div class="progress-bar ' . $pcClass . '" role="progressbar" style="width: ' . $completionPc . '%"></div>
                            </div>
                        </div>';

                    $isCancelled = (strtolower(trim($so->status ?? '')) === 'cancelled');
                    $isDispatchedInSO = (strtolower(trim($so->status ?? '')) === 'dispatched');

                    if ($isCancelled) {
                        $statusRaw = 'Cancelled';
                        $statusClass = 'bg-label-danger';
                    } elseif ($isDispatchedInSO) {
                        $statusRaw = 'Dispatched';
                        $statusClass = 'bg-label-info';
                    } elseif ($ordQty > 0 && $pendingQty == 0 && ($dispQty > 0 || $ordInvQty > 0)) {
                        $statusRaw = 'Dispatched';
                        $statusClass = 'bg-label-info';
                    } elseif ($pendingQty > 0 && ($dispQty > 0 || $ordInvQty > 0)) {
                        $statusRaw = 'Partially Delivery';
                        $statusClass = 'bg-label-warning';
                    } else {
                        $statusRaw = $so->status ?: 'Pending';
                        $statusClass = match(strtolower($statusRaw)) {
                            'approved', 'completed' => 'bg-label-success',
                            'pending' => 'bg-label-warning',
                            default => 'bg-label-secondary'
                        };
                    }
                    $statusHtml = '<span class="badge ' . $statusClass . ' fw-semibold">' . htmlspecialchars($statusRaw) . '</span>';

                    $data[] = [
                        'order_date' => '<span class="fw-semibold text-muted">' . $orderDate . '</span>',
                        'order_no' => $orderNoHtml,
                        'delivery_date' => '<span class="fw-semibold text-muted">' . $delDate . '</span>',
                        'priority' => $priorityHtml,
                        'customer' => '<span class="fw-semibold text-dark">' . htmlspecialchars($so->customer_name ?? '-') . '</span>',
                        'place' => '<span class="text-muted">' . htmlspecialchars($so->place_name ?? '-') . '</span>',
                        'ordered_qty' => '<span class="fw-bold text-dark">' . number_format($ordQty, 0) . '</span>',
                        'ordered_invoiced_qty' => $ordInvQty > 0
                            ? '<span class="fw-bold text-success">' . number_format($ordInvQty, 0) . '</span>'
                            : '<span class="text-muted">0</span>',
                        'open_order_qty' => $openOrdQty > 0
                            ? '<span class="fw-bold text-info">' . number_format($openOrdQty, 0) . '</span>'
                            : '<span class="text-muted">0</span>',
                        'dispatched_qty' => '<span class="fw-bold text-primary">' . number_format($dispQty, 0) . '</span>',
                        'pending_qty' => $pendingQty > 0
                            ? '<span class="fw-bold text-danger">' . number_format($pendingQty, 0) . '</span>'
                            : '<span class="text-muted">0</span>',
                        'order_completed' => $completionHtml,
                        'status' => $statusHtml
                    ];
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'data' => $data,
                    'totals' => [
                        'ordered_qty' => number_format($totalsRow->total_ordered ?? 0, 0),
                        'ordered_invoiced_qty' => number_format($totalsRow->total_invoiced ?? 0, 0),
                        'open_order_qty' => number_format($totalsRow->total_open_order ?? 0, 0),
                        'dispatched_qty' => number_format($totalsRow->total_dispatched ?? 0, 0),
                        'pending_qty' => number_format($totalsRow->total_pending ?? 0, 0),
                    ]
                ]);

            case 'dispatch-report':
                $query = SalesOrder::with(['customer.city', 'salesInvoices.items'])
                    ->where(function ($q) {
                        $q->where('status', 'Dispatched')
                          ->orWhereHas('salesInvoices');
                    })
                    ->whereNull('deleted_at');

                $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
                $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;

                if ($fromDate && $toDate) {
                    $query->where(function ($q) use ($fromDate, $toDate) {
                        $q->whereHas('salesInvoices', function ($iq) use ($fromDate, $toDate) {
                            $iq->whereBetween('inv_date', [$fromDate, $toDate]);
                        })->orWhere(function ($sq) use ($fromDate, $toDate) {
                            $sq->whereDoesntHave('salesInvoices')
                               ->whereBetween('so_date', [$fromDate, $toDate]);
                        });
                    });
                } elseif ($fromDate) {
                    $query->where(function ($q) use ($fromDate) {
                        $q->whereHas('salesInvoices', function ($iq) use ($fromDate) {
                            $iq->where('inv_date', '>=', $fromDate);
                        })->orWhere(function ($sq) use ($fromDate) {
                            $sq->whereDoesntHave('salesInvoices')
                               ->where('so_date', '>=', $fromDate);
                        });
                    });
                } elseif ($toDate) {
                    $query->where(function ($q) use ($toDate) {
                        $q->whereHas('salesInvoices', function ($iq) use ($toDate) {
                            $iq->where('inv_date', '<=', $toDate);
                        })->orWhere(function ($sq) use ($toDate) {
                            $sq->whereDoesntHave('salesInvoices')
                               ->where('so_date', '<=', $toDate);
                        });
                    });
                }
                if ($request->brand_id) {
                    $query->whereExists(function ($q) use ($request) {
                        $q->select(DB::raw(1))
                            ->from('sales_order_items')
                            ->leftJoin('brands', function($join) {
                                $join->on('sales_order_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                    ->whereRaw("NOT EXISTS (
                                    SELECT 1 FROM brands b2 
                                    WHERE sales_order_items.art_no LIKE CONCAT(b2.code, '%') 
                                    AND LENGTH(b2.code) > LENGTH(brands.code)
                                    )");
                            })
                            ->whereColumn('sales_order_items.sale_order_id', 'sales_orders.id')
                            ->where('brands.id', $request->brand_id);
                    });
                }
                if ($request->customer_id) {
                    $query->where('sales_orders.customer_id', $request->customer_id);
                }
                
                if ($search) {
                    $rawSearch = $search;
                    $dbInvNo = SalesInvoice::formatDbInvNo($rawSearch);
                    $query->where(function ($q) use ($rawSearch, $dbInvNo) {
                        $q->where('so_no', 'like', "%{$rawSearch}%")
                          ->orWhereHas('customer', function($q2) use ($rawSearch) {
                              $q2->where('name', 'like', "%{$rawSearch}%");
                          })
                          ->orWhereHas('salesInvoices', function($iq) use ($rawSearch, $dbInvNo) {
                              $iq->where('inv_no', 'like', "%{$rawSearch}%")
                                ->orWhere('inv_no', 'like', "%{$dbInvNo}%");
                          });
                    });
                }

                $dispatchReport = $query->orderBy('id', 'desc')->get();
                $grouped = [];
                foreach ($dispatchReport as $so) {
                    $relevantInvoices = $so->salesInvoices;
                    if ($fromDate || $toDate) {
                        $relevantInvoices = $relevantInvoices->filter(function($inv) use ($fromDate, $toDate) {
                            $invDate = $inv->inv_date ? date('Y-m-d', strtotime($inv->inv_date)) : null;
                            if (!$invDate) return false;
                            if ($fromDate && $toDate) {
                                return $invDate >= $fromDate && $invDate <= $toDate;
                            } elseif ($fromDate) {
                                return $invDate >= $fromDate;
                            } elseif ($toDate) {
                                return $invDate <= $toDate;
                            }
                            return true;
                        });
                    }

                    $targetInvoices = $relevantInvoices->isNotEmpty() ? $relevantInvoices : $so->salesInvoices;

                    $invoicesData = $targetInvoices->map(function($inv) {
                        return [
                            'id' => $inv->id,
                            'no' => SalesInvoice::formatDisplayInvNo($inv->inv_no),
                        ];
                    })->filter(function($item) {
                        return !empty($item['no']);
                    })->values();

                    $latestInv = $targetInvoices->sortByDesc('inv_date')->first();
                    $rawDate = $latestInv && $latestInv->inv_date
                        ? date('Y-m-d', strtotime($latestInv->inv_date))
                        : date('Y-m-d', strtotime($so->so_date));
                    $displayDate = date('d M Y', strtotime($rawDate));

                    $invoicedQty = $targetInvoices->sum(function($inv) {
                        return $inv->items->sum('quantity');
                    });
                    $dispatchedQty = $invoicedQty > 0 ? $invoicedQty : (float)$so->total_qty;

                    $groupKey = ($so->customer_id ?? 0) . '_' . $rawDate;
                    if (!isset($grouped[$groupKey])) {
                        $grouped[$groupKey] = [
                            'raw_date' => $rawDate,
                            'date' => $displayDate,
                            'so_nos' => [],
                            'customer' => $so->customer->name ?? '-',
                            'destination' => $so->customer->city->city_name ?? '-',
                            'qty' => 0,
                            'invoices' => collect(),
                            'max_so_id' => $so->id,
                        ];
                    }

                    if (!empty($so->so_no) && !in_array($so->so_no, $grouped[$groupKey]['so_nos'], true)) {
                        $grouped[$groupKey]['so_nos'][] = $so->so_no;
                    }
                    $grouped[$groupKey]['qty'] += $dispatchedQty;
                    $grouped[$groupKey]['invoices'] = $grouped[$groupKey]['invoices']
                        ->merge($invoicesData)
                        ->unique('id')
                        ->values();
                    if ($so->id > $grouped[$groupKey]['max_so_id']) {
                        $grouped[$groupKey]['max_so_id'] = $so->id;
                    }
                }

                $groupedRows = array_values($grouped);
                usort($groupedRows, function ($a, $b) {
                    $dateCmp = strcmp($b['raw_date'], $a['raw_date']);
                    if ($dateCmp !== 0) {
                        return $dateCmp;
                    }
                    return $b['max_so_id'] <=> $a['max_so_id'];
                });

                $recordsTotal = count($groupedRows);
                $recordsFiltered = $recordsTotal;

                if ($start >= $recordsTotal && $recordsTotal > 0) {
                    $start = 0;
                }

                $pagedRows = ($length != -1) ? array_slice($groupedRows, $start, $length) : $groupedRows;

                $data = [];
                foreach ($pagedRows as $row) {
                    $invoicesData = $row['invoices'];
                    if ($invoicesData->isNotEmpty()) {
                        $allInvoicesStr = $invoicesData->pluck('no')->implode(', ');
                        $chunks = $invoicesData->chunk(3);
                        $rowsHtml = [];
                        foreach ($chunks as $chunk) {
                            $rowBadges = [];
                            foreach ($chunk as $inv) {
                                $url = url('sales_invoices/view/' . $inv['id']);
                                $rowBadges[] = '<a href="' . $url . '" target="_blank" class="badge bg-label-info text-nowrap px-2 py-1 fw-semibold text-decoration-none" style="font-size: 0.72rem;" title="View Invoice">' . htmlspecialchars($inv['no']) . '</a>';
                            }
                            $rowsHtml[] = '<div class="d-flex flex-wrap gap-1 justify-content-center">' . implode('', $rowBadges) . '</div>';
                        }
                        $invoicesHtml = '<div class="d-flex flex-column gap-1 py-1" data-export="' . htmlspecialchars($allInvoicesStr) . '" style="max-height: 180px; overflow-y: auto; min-width: 260px; margin: 0 auto; padding: 4px 2px;">' . implode('', $rowsHtml) . '</div>';
                    } else {
                        $invoicesHtml = '-';
                    }

                    $data[] = [
                        'date' => $row['date'],
                        'so_no' => '<strong>' . htmlspecialchars(implode(', ', $row['so_nos'])) . '</strong>',
                        'customer' => $row['customer'],
                        'destination' => $row['destination'],
                        'qty' => number_format($row['qty'], 0),
                        'invoices' => $invoicesHtml,
                        'status' => '<span class="badge bg-label-success"><i class="ri ri-check-double-line align-middle me-1"></i> Dispatched</span>'
                    ];
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'data' => $data,
                ]);

            case 'stock-inward':
                $query = DB::table('production_receipts')
                    ->leftJoin('job_card_entries', 'production_receipts.job_card_id', '=', 'job_card_entries.id')
                    ->leftJoin('service_providers', 'job_card_entries.service_provider_id', '=', 'service_providers.id')
                    ->leftJoin('warehouses', 'production_receipts.warehouse_id', '=', 'warehouses.id')
                    ->leftJoin('store_types', 'production_receipts.store_type_id', '=', 'store_types.id')
                    ->leftJoin('users', 'production_receipts.employee_id', '=', 'users.id')
                    ->leftJoin('production_receipt_items', 'production_receipts.id', '=', 'production_receipt_items.production_receipt_id')
                    ->whereNull('job_card_entries.deleted_at')
                    ->select(
                        'production_receipts.id',
                        'production_receipts.receipt_no',
                        'production_receipts.receipt_date',
                        'job_card_entries.job_card_no',
                        'service_providers.name as plant_name',
                        'warehouses.warehouse_name',
                        'store_types.store_type_name',
                        'users.name as employee_name',
                        'users.emp_id',
                        DB::raw('COALESCE(SUM(production_receipt_items.qty_to_receive), 0) as total_qty')
                    );

                if ($request->from_date) {
                    $query->where('production_receipts.receipt_date', '>=', date('Y-m-d', strtotime($request->from_date)));
                }
                if ($request->to_date) {
                    $query->where('production_receipts.receipt_date', '<=', date('Y-m-d', strtotime($request->to_date)));
                }
                if ($request->brand_id) {
                    $query->where('job_card_entries.brand_id', $request->brand_id);
                }
                if ($request->warehouse_id && $request->warehouse_id !== 'all') {
                    $query->where('production_receipts.warehouse_id', $request->warehouse_id);
                }

                if ($search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('job_card_entries.job_card_no', 'like', "%{$search}%")
                          ->orWhere('service_providers.name', 'like', "%{$search}%")
                          ->orWhere('warehouses.warehouse_name', 'like', "%{$search}%")
                          ->orWhere('store_types.store_type_name', 'like', "%{$search}%")
                          ->orWhere('users.name', 'like', "%{$search}%")
                          ->orWhere('users.emp_id', 'like', "%{$search}%")
                          ->orWhere('production_receipts.receipt_no', 'like', "%{$search}%");
                    });
                }

                $query->groupBy(
                    'production_receipts.id',
                    'production_receipts.receipt_no',
                    'production_receipts.receipt_date',
                    'job_card_entries.job_card_no',
                    'service_providers.name',
                    'warehouses.warehouse_name',
                    'store_types.store_type_name',
                    'users.name',
                    'users.emp_id'
                );

                $recordsTotal = DB::query()->fromSub($query, 'sub')->count();
                $recordsFiltered = $recordsTotal;
                $overallTotalQty = DB::query()->fromSub($query, 'sub')->sum('total_qty');

                if ($length != -1) {
                    $query->skip($start)->take($length);
                }

                $stockInward = $query->orderBy('production_receipts.receipt_date', 'desc')->orderBy('production_receipts.id', 'desc')->get();
                $data = [];

                foreach ($stockInward as $row) {
                    $empText = $row->employee_name ?? '-';
                    if (!empty($row->employee_name) && !empty($row->emp_id)) {
                        $empText = $row->employee_name . ' <span class="text-muted">(' . $row->emp_id . ')</span>';
                    }

                    $data[] = [
                        'cutting_no' => '<strong>' . ($row->job_card_no ?? '-') . '</strong>',
                        'inward_date' => $row->receipt_date ? date('d-m-Y', strtotime($row->receipt_date)) : '-',
                        'unit_plant' => $row->plant_name ?? '-',
                        'warehouse' => $row->warehouse_name ?? '-',
                        'store' => $row->store_type_name ?? '-',
                        'responsible_person' => $empText,
                        'total_qty' => number_format($row->total_qty, 0),
                    ];
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'total_qty' => $overallTotalQty,
                    'data' => $data,
                ]);

            case 'job-card-tracking':
                $baseQuery = DB::table('job_card_entries as jc')
                    ->leftJoin('production_receipts as pr', function ($join) {
                        $join->on('jc.id', '=', 'pr.job_card_id')
                             ->where('pr.status', '!=', 'Cancelled');
                    })
                    ->leftJoin('production_receipt_items as pri', 'pr.id', '=', 'pri.production_receipt_id')
                    ->whereNull('jc.deleted_at')
                    ->select(
                        'jc.id',
                        'jc.job_card_no',
                        'jc.job_card_date',
                        DB::raw('COALESCE(jc.grand_total_qty, 0) as planned_qty'),
                        DB::raw('SUM(COALESCE(pri.scan_qty, pri.qty_to_receive, 0)) as total_received_qty'),
                        DB::raw('MAX(pr.receipt_date) as last_receipt_date')
                    )
                    ->groupBy('jc.id', 'jc.job_card_no', 'jc.job_card_date', 'jc.grand_total_qty');

                $fDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
                $tDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;
                if ($fDate || $tDate) {
                    $baseQuery->whereExists(function ($q) use ($fDate, $tDate) {
                        $q->select(DB::raw(1))
                          ->from('production_receipts as pr_filter')
                          ->whereColumn('pr_filter.job_card_id', 'jc.id')
                          ->where('pr_filter.status', '!=', 'Cancelled');
                        if ($fDate) {
                            $q->where('pr_filter.receipt_date', '>=', $fDate);
                        }
                        if ($tDate) {
                            $q->where('pr_filter.receipt_date', '<=', $tDate);
                        }
                    });
                }
                if ($request->brand_id) {
                    $baseQuery->where('jc.brand_id', $request->brand_id);
                }
                if ($request->unit_id) {
                    $baseQuery->where('jc.service_provider_id', $request->unit_id);
                }
                if ($request->warehouse_id && $request->warehouse_id !== 'all') {
                    $baseQuery->where('pr.warehouse_id', $request->warehouse_id);
                }
                if ($search) {
                    $baseQuery->leftJoin('service_providers as sp', 'jc.service_provider_id', '=', 'sp.id')
                        ->leftJoin('warehouses as wh', 'pr.warehouse_id', '=', 'wh.id')
                        ->leftJoin('store_locations as item_sl', 'pri.store_location_id', '=', 'item_sl.id')
                        ->leftJoin('store_locations as header_sl', 'pr.store_location_id', '=', 'header_sl.id')
                        ->where(function ($q) use ($search) {
                            $q->where('jc.job_card_no', 'like', "%{$search}%")
                              ->orWhere('sp.name', 'like', "%{$search}%")
                              ->orWhere('wh.warehouse_name', 'like', "%{$search}%")
                              ->orWhere('item_sl.store_location', 'like', "%{$search}%")
                              ->orWhere('header_sl.store_location', 'like', "%{$search}%");
                        });
                }

                $subQuery = DB::query()->fromSub($baseQuery, 'sub')
                    ->select(
                        'sub.*',
                        DB::raw('GREATEST(0, sub.planned_qty - sub.total_received_qty) as pending_qty'),
                        DB::raw("CASE 
                            WHEN sub.total_received_qty >= sub.planned_qty AND sub.planned_qty > 0 THEN 'Fully Received'
                            WHEN sub.total_received_qty > 0 THEN 'Partially Received'
                            ELSE 'Pending'
                        END as tracking_status")
                    );

                if ($request->tracking_status) {
                    if ($request->tracking_status === 'fully_received') {
                        $subQuery->where('sub.total_received_qty', '>=', DB::raw('sub.planned_qty'))->where('sub.planned_qty', '>', 0);
                    } elseif ($request->tracking_status === 'partially_received') {
                        $subQuery->where('sub.total_received_qty', '>', 0)
                                 ->where(function ($q) {
                                     $q->where('sub.total_received_qty', '<', DB::raw('sub.planned_qty'))
                                       ->orWhere('sub.planned_qty', '<=', 0);
                                 });
                    } elseif ($request->tracking_status === 'pending') {
                        $subQuery->where('sub.total_received_qty', '<=', 0);
                    }
                }

                $kpiSub = clone $subQuery;
                $kpiData = DB::query()->fromSub($kpiSub, 'kpi_sub')
                    ->select(
                        DB::raw('COUNT(*) as total_count'),
                        DB::raw("SUM(CASE WHEN tracking_status = 'Fully Received' THEN 1 ELSE 0 END) as fully_count"),
                        DB::raw("SUM(CASE WHEN tracking_status = 'Partially Received' THEN 1 ELSE 0 END) as partial_count"),
                        DB::raw("SUM(CASE WHEN tracking_status = 'Pending' THEN 1 ELSE 0 END) as pending_count"),
                        DB::raw('COALESCE(SUM(planned_qty), 0) as total_planned_qty'),
                        DB::raw('COALESCE(SUM(total_received_qty), 0) as total_received_qty'),
                        DB::raw('COALESCE(SUM(pending_qty), 0) as total_pending_qty')
                    )->first();

                $recordsTotal = (int)($kpiData->total_count ?? 0);
                $recordsFiltered = $recordsTotal;

                if ($length != -1) {
                    $subQuery->skip($start)->take($length);
                }

                $records = $subQuery->orderBy('sub.last_receipt_date', 'desc')->orderBy('sub.id', 'desc')->get();

                $jcIds = $records->pluck('id')->toArray();

                // Fetch metadata only for paginated job cards (avoids full-table GROUP_CONCAT & extra joins)
                $jcMeta = [];
                $warehousesByJc = [];
                $locationsByJc = [];
                $pendingReasons = collect();

                if (!empty($jcIds)) {
                    $jcMeta = DB::table('job_card_entries as jc')
                        ->leftJoin('service_providers as sp', 'jc.service_provider_id', '=', 'sp.id')
                        ->leftJoin('brands as b', 'jc.brand_id', '=', 'b.id')
                        ->leftJoin('styles as st', 'jc.style_id', '=', 'st.id')
                        ->whereIn('jc.id', $jcIds)
                        ->select('jc.id', 'sp.name as unit_name', 'b.brand_name', 'st.style_name')
                        ->get()
                        ->keyBy('id');

                    $unStyledJcIds = [];
                    foreach ($jcMeta as $m) {
                        if (trim((string) ($m->style_name ?? '')) === '') {
                            $unStyledJcIds[] = $m->id;
                        }
                    }

                    $fallbackStylesByJc = [];
                    if (!empty($unStyledJcIds)) {
                        $fdRows = DB::table('job_card_fabric_details')
                            ->whereIn('job_card_entry_id', $unStyledJcIds)
                            ->whereNotNull('art_no')
                            ->where('art_no', '!=', '')
                            ->select('job_card_entry_id', 'art_no')
                            ->get();

                        $artNos = $fdRows->pluck('art_no')->map(fn ($a) => trim((string) $a))->filter()->unique()->values()->all();
                        $artStyleMap = [];
                        if (!empty($artNos)) {
                            $seiStyleRows = DB::table('stock_entry_items as sei')
                                ->join('styles as s', 's.id', '=', 'sei.style_id')
                                ->whereIn('sei.art_no', $artNos)
                                ->whereNotNull('sei.style_id')
                                ->whereNull('sei.deleted_at')
                                ->select('sei.art_no', 's.style_name')
                                ->distinct()
                                ->get();
                            foreach ($seiStyleRows as $sr) {
                                $aKey = trim((string) $sr->art_no);
                                $sName = trim((string) $sr->style_name);
                                if ($aKey !== '' && $sName !== '') {
                                    $artStyleMap[$aKey][$sName] = $sName;
                                }
                            }
                        }

                        foreach ($fdRows as $fdr) {
                            $aKey = trim((string) $fdr->art_no);
                            if (!empty($artStyleMap[$aKey])) {
                                foreach ($artStyleMap[$aKey] as $sName) {
                                    $fallbackStylesByJc[$fdr->job_card_entry_id][$sName] = $sName;
                                }
                            }
                        }
                    }

                    $locQuery = DB::table('production_receipts as pr')
                        ->leftJoin('production_receipt_items as pri', 'pr.id', '=', 'pri.production_receipt_id')
                        ->leftJoin('warehouses as wh', 'pr.warehouse_id', '=', 'wh.id')
                        ->leftJoin('store_locations as item_sl', 'pri.store_location_id', '=', 'item_sl.id')
                        ->leftJoin('store_locations as header_sl', 'pr.store_location_id', '=', 'header_sl.id')
                        ->whereIn('pr.job_card_id', $jcIds)
                        ->where('pr.status', '!=', 'Cancelled')
                        ->select(
                            'pr.job_card_id',
                            DB::raw('COALESCE(wh.code, wh.warehouse_name) as warehouse_name'),
                            DB::raw('COALESCE(item_sl.store_location, header_sl.store_location) as store_location')
                        )
                        ->distinct();

                    if ($fDate) {
                        $locQuery->where('pr.receipt_date', '>=', $fDate);
                    }
                    if ($tDate) {
                        $locQuery->where('pr.receipt_date', '<=', $tDate);
                    }
                    if ($request->warehouse_id && $request->warehouse_id !== 'all') {
                        $locQuery->where('pr.warehouse_id', $request->warehouse_id);
                    }

                    foreach ($locQuery->get() as $lr) {
                        $wName = trim((string) ($lr->warehouse_name ?? ''));
                        if ($wName !== '') {
                            $warehousesByJc[$lr->job_card_id][$wName] = $wName;
                        }
                        $sLoc = trim((string) ($lr->store_location ?? ''));
                        if ($sLoc !== '') {
                            $locationsByJc[$lr->job_card_id][$sLoc] = $sLoc;
                        }
                    }

                    $pendingReasons = JobCardPendingReason::whereIn('job_card_id', $jcIds)->get()->groupBy('job_card_id');

                    $stagePlantsByJc = [];
                    $stageOpRows = DB::table('job_card_operations as jco')
                        ->leftJoin('operation_stages as os', 'os.id', '=', 'jco.operation_stage_id')
                        ->leftJoin('service_providers as sp', 'sp.id', '=', 'jco.service_provider_id')
                        ->whereIn('jco.job_card_entry_id', $jcIds)
                        ->select('jco.job_card_entry_id', 'os.operation_stage_name', 'sp.name as plant_name')
                        ->get();
                    foreach ($stageOpRows as $opRow) {
                        $stageNameUpper = strtoupper(trim((string) ($opRow->operation_stage_name ?? '')));
                        $opPlantName = trim((string) ($opRow->plant_name ?? ''));
                        if ($opPlantName === '') {
                            continue;
                        }
                        if ($stageNameUpper === 'STITCHING READY' && !isset($stagePlantsByJc[$opRow->job_card_entry_id]['stitching_ready'])) {
                            $stagePlantsByJc[$opRow->job_card_entry_id]['stitching_ready'] = 'Stitching Ready : ' . $opPlantName;
                        } elseif (str_contains($stageNameUpper, 'IRONING') && str_contains($stageNameUpper, 'PACKING') && !isset($stagePlantsByJc[$opRow->job_card_entry_id]['ironing_packing'])) {
                            $stagePlantsByJc[$opRow->job_card_entry_id]['ironing_packing'] = 'Ironing & Packing : ' . $opPlantName;
                        }
                    }
                }

                $data = [];
                $rowIdx = $start + 1;
                foreach ($records as $r) {
                    $meta = $jcMeta[$r->id] ?? null;
                    $unitName = $meta->unit_name ?? null;
                    $whNames = !empty($warehousesByJc[$r->id]) ? implode(', ', array_values($warehousesByJc[$r->id])) : '';
                    $locList = !empty($locationsByJc[$r->id]) ? array_values($locationsByJc[$r->id]) : [];

                    $reasonsHtml = '';
                    $reasonsList = $pendingReasons->get($r->id);
                    if ($r->pending_qty > 0 && $reasonsList && $reasonsList->count() > 0) {
                        foreach ($reasonsList as $pr) {
                            $reasonsHtml .= '<span class="badge bg-label-warning me-1 mb-1" style="font-size: 11px;">' . e($pr->reason) . ' - ' . floatval($pr->qty) . '</span>';
                        }
                    } else {
                        $reasonsHtml = '<span class="text-muted">-</span>';
                    }

                    $statusBadge = '';
                    if ($r->tracking_status === 'Fully Received') {
                        $statusBadge = '<span class="badge bg-label-success">Fully Received</span>';
                    } elseif ($r->tracking_status === 'Partially Received') {
                        $statusBadge = '<span class="badge bg-label-warning">Partially Received</span>';
                    } else {
                        $statusBadge = '<span class="badge bg-label-danger">Pending</span>';
                    }

                    $pendingDisplay = number_format($r->pending_qty, 0);

                    $whDisplay = $whNames !== '' ? '<span class="badge bg-label-info">' . e($whNames) . '</span>' : '<span class="text-muted">-</span>';

                    if (!empty($locList)) {
                        $visibleLocs = array_slice($locList, 0, 5);
                        $remainingCount = count($locList) - count($visibleLocs);
                        $locHtml = '<div class="d-flex flex-wrap justify-content-center gap-1" style="max-width: 300px; margin: 0 auto;">';
                        foreach ($visibleLocs as $loc) {
                            $locHtml .= '<span class="badge bg-label-secondary" style="font-size: 10.5px;">' . e($loc) . '</span>';
                        }
                        if ($remainingCount > 0) {
                            $remainingJson = e(json_encode($locList));
                            $locHtml .= '<button type="button" class="btn btn-xs btn-label-primary btn-view-store-locations px-2 py-0" style="font-size: 10.5px; line-height: 1.6;" data-jc-no="' . e($r->job_card_no) . '" data-locations="' . $remainingJson . '">+' . $remainingCount . ' See more</button>';
                        }
                        $locHtml .= '</div>';
                        $locDisplay = $locHtml;
                    } else {
                        $locDisplay = '<span class="text-muted">-</span>';
                    }

                    $dateDisplay = $r->last_receipt_date ? date('d-m-Y', strtotime($r->last_receipt_date)) : '<span class="text-muted">-</span>';

                    $unitHtml = '<div class="fw-medium">' . e($unitName ?: '-') . '</div>';
                    foreach (['stitching_ready', 'ironing_packing'] as $spKey) {
                        if (!empty($stagePlantsByJc[$r->id][$spKey])) {
                            $unitHtml .= '<div class="small text-muted" style="font-size: 0.72rem; line-height: 1.3; white-space: nowrap;">' . e($stagePlantsByJc[$r->id][$spKey]) . '</div>';
                        }
                    }

                    $savedStyle = trim((string) ($meta->style_name ?? ''));
                    $styleDisplay = $savedStyle !== ''
                        ? $savedStyle
                        : (!empty($fallbackStylesByJc[$r->id]) ? implode(', ', array_values($fallbackStylesByJc[$r->id])) : '-');

                    $data[] = [
                        'index' => $rowIdx++,
                        'job_card_no' => '<strong>' . e($r->job_card_no) . '</strong>',
                        'unit_from' => $unitHtml,
                        'style' => e($styleDisplay),
                        'warehouse_to' => $whDisplay,
                        'store_location' => $locDisplay,
                        'receipt_date' => $dateDisplay,
                        'job_qty' => number_format($r->planned_qty, 0),
                        'received_qty' => number_format($r->total_received_qty, 0),
                        'pending_qty' => $pendingDisplay,
                        'reasons' => $reasonsHtml,
                        'status' => $statusBadge,
                        'action' => '<a href="' . url('warehouse_reports/job_card_tracking_pdf/' . $r->id) . '" target="_blank" class="btn btn-xs btn-outline-danger" title="Print/View Tracking PDF" style="padding: 2px 7px; font-size: 0.75rem; white-space: nowrap;"><i class="ri ri-file-pdf-line me-1"></i>PDF</a>',
                    ];
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'kpi' => [
                        'total_job_cards' => (int)($kpiData->total_count ?? 0),
                        'fully_received' => (int)($kpiData->fully_count ?? 0),
                        'partially_received' => (int)($kpiData->partial_count ?? 0),
                        'pending' => (int)($kpiData->pending_count ?? 0),
                        'total_job_qty' => (float)($kpiData->total_planned_qty ?? 0),
                        'total_received_qty' => (float)($kpiData->total_received_qty ?? 0),
                        'total_pending_qty' => (float)($kpiData->total_pending_qty ?? 0),
                    ],
                    'data' => $data,
                ]);

            case 'regular-discount':
                $query = SalesInvoice::query()
                    ->select(
                        DB::raw("DATE_FORMAT(inv_date, '%b %Y') as period"),
                        DB::raw("YEAR(inv_date) as yr"),
                        DB::raw("MONTH(inv_date) as mn"),
                        DB::raw("SUM(sub_total) as total_sales"),
                        DB::raw("SUM(CASE WHEN discount = 0 THEN sub_total ELSE 0 END) as regular_sales"),
                        DB::raw("SUM(CASE WHEN discount > 0 THEN sub_total ELSE 0 END) as discount_sales_raw"),
                        DB::raw("SUM(discount) as discount_amount"),
                        DB::raw("SUM(sub_total - discount) as net_revenue")
                    )
                    ->whereNull('deleted_at');

                if ($request->from_date) {
                    $query->where('inv_date', '>=', date('Y-m-d', strtotime($request->from_date)));
                }
                if ($request->to_date) {
                    $query->where('inv_date', '<=', date('Y-m-d', strtotime($request->to_date)));
                }
                if ($request->store_id) {
                    $query->where('store_id', $request->store_id);
                }
                if ($request->customer_id) {
                    $query->where('customer_id', $request->customer_id);
                }
                if ($request->brand_id) {
                    $query->whereExists(function ($q) use ($request) {
                        $q->select(DB::raw(1))
                            ->from('sales_invoice_items')
                            ->leftJoin('brands', function($join) {
                                $join->on('sales_invoice_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                    ->whereRaw("NOT EXISTS (
                                    SELECT 1 FROM brands b2 
                                    WHERE sales_invoice_items.art_no LIKE CONCAT(b2.code, '%') 
                                    AND LENGTH(b2.code) > LENGTH(brands.code)
                                    )");
                            })
                            ->whereColumn('sales_invoice_items.sales_invoice_id', 'sales_invoices.id')
                            ->where('brands.id', $request->brand_id);
                    });
                }
                
                if ($search) {
                    $query->where(DB::raw("DATE_FORMAT(inv_date, '%b %Y')"), 'like', "%{$search}%");
                }

                $query->groupBy(DB::raw("DATE_FORMAT(inv_date, '%b %Y')"), DB::raw("YEAR(inv_date)"), DB::raw("MONTH(inv_date)"));

                $recordsTotal = DB::query()->fromSub($query, 'sub')->count();
                $recordsFiltered = $recordsTotal;

                if ($length != -1) {
                    $query->skip($start)->take($length);
                }

                $regularDiscount = $query->orderBy('yr', 'desc')->orderBy('mn', 'desc')->get();
                $data = [];
                
                foreach ($regularDiscount as $item) {
                    $discount_pc = $item->discount_sales_raw > 0 ? ($item->discount_amount / $item->discount_sales_raw) * 100 : 0;
                    
                    $data[] = [
                        'period' => '<strong>' . $item->period . '</strong>',
                        'total_sales' => '₹' . number_format($item->total_sales ?? 0, 2),
                        'regular_sales' => '₹' . number_format($item->regular_sales ?? 0, 2),
                        'discount_sales' => '₹' . number_format($item->discount_sales_raw ?? 0, 2),
                        'discount_amount' => '₹' . number_format($item->discount_amount ?? 0, 2),
                        'discount_pc' => '<span class="text-danger">' . number_format($discount_pc, 1) . '%</span>',
                        'net_revenue' => '<span class="text-success fw-bold">₹' . number_format($item->net_revenue ?? 0, 2) . '</span>'
                    ];
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'data' => $data,
                ]);

            case 'urgent-orders':
                $query = SalesOrder::with(['customer'])
                    ->leftJoin('sales_invoices', 'sales_orders.id', '=', 'sales_invoices.so_id')
                    ->leftJoin('sales_invoice_items', 'sales_invoices.id', '=', 'sales_invoice_items.sales_invoice_id')
                    ->select(
                        'sales_orders.id',
                        'sales_orders.customer_id',
                        'sales_orders.so_no',
                        'sales_orders.so_date',
                        'sales_orders.request_date',
                        'sales_orders.delivery_date',
                        'sales_orders.orderaxe_id',
                        'sales_orders.orderaxe_ref_id',
                        'sales_orders.order_no',
                        'sales_orders.status',
                        'sales_orders.total_qty as ordered_qty',
                        DB::raw('COALESCE(SUM(sales_invoice_items.quantity), 0) as dispatched_qty')
                    )
                    ->where('sales_orders.status', 'Pending')
                    ->whereNull('sales_orders.deleted_at')
                    ->whereNull('sales_invoices.deleted_at')
                    ->whereNull('sales_invoice_items.deleted_at');

                if ($request->from_date) {
                    $query->where(DB::raw('COALESCE(NULLIF(sales_orders.request_date, "0000-00-00"), sales_orders.so_date)'), '>=', date('Y-m-d', strtotime($request->from_date)));
                }
                if ($request->to_date) {
                    $query->where(DB::raw('COALESCE(NULLIF(sales_orders.request_date, "0000-00-00"), sales_orders.so_date)'), '<=', date('Y-m-d', strtotime($request->to_date)));
                }
                if ($request->store_id) {
                    $query->where('sales_orders.store_id', $request->store_id);
                }
                if ($request->customer_id) {
                    $query->where('sales_orders.customer_id', $request->customer_id);
                }
                if ($request->brand_id) {
                    $query->whereExists(function ($q) use ($request) {
                        $q->select(DB::raw(1))
                            ->from('sales_order_items')
                            ->leftJoin('brands', function($join) {
                                $join->on('sales_order_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                    ->whereRaw("NOT EXISTS (
                                    SELECT 1 FROM brands b2 
                                    WHERE sales_order_items.art_no LIKE CONCAT(b2.code, '%') 
                                    AND LENGTH(b2.code) > LENGTH(brands.code)
                                    )");
                            })
                            ->whereColumn('sales_order_items.sale_order_id', 'sales_orders.id')
                            ->where('brands.id', $request->brand_id);
                    });
                }

                if ($search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('sales_orders.so_no', 'like', "%{$search}%")
                          ->orWhere('sales_orders.orderaxe_ref_id', 'like', "%{$search}%")
                          ->orWhere('sales_orders.order_no', 'like', "%{$search}%")
                          ->orWhereHas('customer', function($q2) use ($search) {
                              $q2->where('name', 'like', "%{$search}%");
                          });
                    });
                }

                $query->groupBy(
                    'sales_orders.id',
                    'sales_orders.customer_id',
                    'sales_orders.so_no',
                    'sales_orders.so_date',
                    'sales_orders.request_date',
                    'sales_orders.delivery_date',
                    'sales_orders.orderaxe_id',
                    'sales_orders.orderaxe_ref_id',
                    'sales_orders.order_no',
                    'sales_orders.status',
                    'sales_orders.total_qty'
                );

                $recordsTotal = DB::query()->fromSub($query, 'sub')->count();
                $recordsFiltered = $recordsTotal;

                if ($length != -1) {
                    $query->skip($start)->take($length);
                }

                $urgentOrders = $query->orderBy('sales_orders.id', 'desc')->get();
                $soIds = $urgentOrders->pluck('id')->toArray();

                $allBrands = Brand::orderByRaw('LENGTH(code) DESC')->orderByRaw('LENGTH(brand_name) DESC')->get();

                $soItemsList = DB::table('sales_order_items')
                    ->leftJoin('stock_entry_items', 'sales_order_items.stock_entry_item_id', '=', 'stock_entry_items.id')
                    ->leftJoin('brands as b_stock', 'stock_entry_items.brand_id', '=', 'b_stock.id')
                    ->leftJoin('brand_categories', 'sales_order_items.brand_cat_id', '=', 'brand_categories.id')
                    ->select(
                        'sales_order_items.sale_order_id',
                        'sales_order_items.art_no',
                        'sales_order_items.sku',
                        'sales_order_items.item_name',
                        'b_stock.brand_name as stock_brand_name',
                        'brand_categories.name as cat_brand_name'
                    )
                    ->whereIn('sales_order_items.sale_order_id', $soIds)
                    ->whereNull('sales_order_items.deleted_at')
                    ->get();

                $itemsWithBrands = [];
                foreach ($soItemsList as $soItem) {
                    $foundBrand = null;
                    if (!empty($soItem->stock_brand_name)) {
                        $foundBrand = $soItem->stock_brand_name;
                    } elseif (!empty($soItem->cat_brand_name)) {
                        $foundBrand = $soItem->cat_brand_name;
                    } else {
                        $artNo = trim($soItem->art_no ?? '');
                        $sku = trim($soItem->sku ?? '');
                        $itemName = trim($soItem->item_name ?? '');

                        foreach ($allBrands as $b) {
                            $bCode = trim($b->code);
                            $bName = trim($b->brand_name);

                            if (($bCode && $artNo && stripos($artNo, $bCode) === 0) ||
                                ($bCode && $sku && stripos($sku, $bCode) === 0) ||
                                ($bName && $artNo && stripos($artNo, $bName) !== false) ||
                                ($bName && $sku && stripos($sku, $bName) !== false) ||
                                ($bName && $itemName && stripos($itemName, $bName) !== false)) {
                                $foundBrand = $b->brand_name;
                                break;
                            }
                        }
                    }

                    if ($foundBrand) {
                        $itemsWithBrands[$soItem->sale_order_id][$foundBrand] = true;
                    }
                }

                $stockMap = DB::table('stock_entry_items')->select('art_no', DB::raw('SUM(qty_in - qty_out) as current_stock'))->where('stock_type', 'finished_goods')->whereNull('deleted_at')->groupBy('art_no')->pluck('current_stock', 'art_no');

                $soItems = DB::table('sales_order_items')->select('sale_order_id', 'art_no', 'qty')->whereIn('sale_order_id', $soIds)->whereNull('deleted_at')->get()->groupBy('sale_order_id');

                $data = [];
                $today = \Carbon\Carbon::today();

                foreach ($urgentOrders as $so) {
                    $pending_qty = max(0, $so->ordered_qty - $so->dispatched_qty);

                    $soNoHtml = '<a href="' . url('sales_orders/view/' . $so->id) . '" target="_blank" class="fw-bold text-primary" data-bs-toggle="tooltip" title="Click to view full Sales Order">' . $so->so_no . '</a>';
                    if (!empty($so->orderaxe_id) || !empty($so->orderaxe_ref_id) || !empty($so->order_no)) {
                        $soNoHtml .= ' <span class="badge bg-label-info ms-1" style="font-size:10px;">Orderaxe</span>';
                    }
                    if (!empty($so->order_no)) {
                        $soNoHtml .= '<br><span class="text-muted small" style="font-size: 0.75rem;">Ref: ' . $so->order_no . '</span>';
                    } elseif (!empty($so->orderaxe_ref_id)) {
                        $soNoHtml .= '<br><span class="text-muted small" style="font-size: 0.75rem;">Ref: ' . $so->orderaxe_ref_id . '</span>';
                    }

                    $soDateFormatted = !empty($so->so_date) ? date('d M Y', strtotime($so->so_date)) : '-';
                    $effectiveOrderDate = (!empty($so->request_date) && $so->request_date != '0000-00-00') ? $so->request_date : $so->so_date;
                    $orderDateFormatted = !empty($effectiveOrderDate) ? date('d M Y', strtotime($effectiveOrderDate)) : '-';
                    $daysPending = $today->diffInDays(\Carbon\Carbon::parse($effectiveOrderDate));
                    $daysPendingHtml = '<span class="badge bg-label-warning text-dark fw-bold px-2 py-1" style="font-size: 11px;">' . $daysPending . ' ' . ($daysPending == 1 ? 'Day' : 'Days') . '</span>';

                    $deliveryHtml = '-';
                    if (!empty($so->delivery_date)) {
                        $delDate = \Carbon\Carbon::parse($so->delivery_date);
                        $diffDays = $today->diffInDays($delDate, false);
                        if ($diffDays < 0) {
                            $deliveryHtml = '<span class="text-danger fw-bold">' . date('d M Y', strtotime($so->delivery_date)) . '</span><br><span class="badge bg-label-danger" style="font-size:10px;">' . abs($diffDays) . ' Days Overdue</span>';
                        } elseif ($diffDays == 0) {
                            $deliveryHtml = '<span class="text-warning fw-bold">' . date('d M Y', strtotime($so->delivery_date)) . '</span><br><span class="badge bg-label-warning" style="font-size:10px;">Due Today</span>';
                        } else {
                            $deliveryHtml = '<span class="text-dark">' . date('d M Y', strtotime($so->delivery_date)) . '</span><br><span class="badge bg-label-success" style="font-size:10px;">Due in ' . $diffDays . ' Days</span>';
                        }
                    }

                    $brandList = isset($itemsWithBrands[$so->id]) ? array_keys($itemsWithBrands[$so->id]) : [];
                    $brandBadges = [];
                    foreach ($brandList as $bName) {
                        $brandBadges[] = '<span class="badge bg-label-primary mb-1 me-1">' . htmlspecialchars($bName) . '</span>';
                    }
                    $brandHtml = !empty($brandBadges) ? implode('', $brandBadges) : '<span class="text-muted">-</span>';

                    $actionHtml = '<a href="' . url('sales_orders/view/' . $so->id) . '" target="_blank" class="btn btn-sm btn-primary rounded-pill"><i class="ri ri-eye-line me-1"></i>View Order</a>';

                    $data[] = [
                        'so_no' => $soNoHtml,
                        'customer' => $so->customer->name ?? '-',
                        'so_date' => $soDateFormatted,
                        'order_date' => $orderDateFormatted,
                        'days_pending' => $daysPendingHtml,
                        'delivery_date' => $deliveryHtml,
                        'brands' => $brandHtml,
                        'ordered_qty' => number_format($so->ordered_qty, 0),
                        'action' => $actionHtml
                    ];
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'data' => $data,
                ]);

            case 'brandwise-lost-sales':
                $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : '2026-04-01';
                $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : date('Y-m-d');

                $allBrands = Brand::where('status', 'Active')->orderByRaw('LENGTH(code) DESC')->orderByRaw('LENGTH(brand_name) DESC')->get();

                $orderQuery = DB::table('sales_order_items')
                    ->join('sales_orders', 'sales_order_items.sale_order_id', '=', 'sales_orders.id')
                    ->leftJoin('stock_entry_items', 'sales_order_items.stock_entry_item_id', '=', 'stock_entry_items.id')
                    ->leftJoin('brands as b_stock', 'stock_entry_items.brand_id', '=', 'b_stock.id')
                    ->leftJoin('brand_categories', 'sales_order_items.brand_cat_id', '=', 'brand_categories.id')
                    ->select(
                        'sales_orders.id as so_id',
                        'sales_order_items.art_no',
                        'sales_order_items.sku',
                        'sales_order_items.item_name',
                        'sales_order_items.category_name',
                        'sales_order_items.categories_path_val',
                        'sales_order_items.qty',
                        'sales_order_items.amount',
                        'b_stock.brand_name as stock_brand_name',
                        'b_stock.id as stock_brand_id',
                        'brand_categories.name as cat_brand_name'
                    )
                    ->whereNull('sales_orders.deleted_at')
                    ->whereNull('sales_order_items.deleted_at')
                    ->where(function($q) {
                        $q->whereNull('sales_orders.status')
                          ->orWhereNotIn(DB::raw('LOWER(sales_orders.status)'), ['cancelled', 'cancel', 'dispatched', 'despatched']);
                    })
                    ->where(function($q) {
                        $q->whereNull('sales_orders.status')
                          ->orWhereNotIn(DB::raw('LOWER(sales_orders.status)'), ['cancelled', 'cancel', 'dispatched', 'despatched']);
                    });

                if ($fromDate) {
                    $orderQuery->where('sales_orders.so_date', '>=', $fromDate);
                }
                if ($toDate) {
                    $orderQuery->where('sales_orders.so_date', '<=', $toDate);
                }
                if ($request->store_id) {
                    $orderQuery->where('sales_orders.store_id', $request->store_id);
                }
                if ($request->customer_id) {
                    $orderQuery->where('sales_orders.customer_id', $request->customer_id);
                }

                $orderItems = $orderQuery->get();
                $brandMap = $this->buildArtNoBrandMap($orderItems, $allBrands);

                $brandSoTotals = [];
                $soIdsList = [];

                foreach ($orderItems as $item) {
                    $resolved = $brandMap[spl_object_id($item)] ?? null;

                    if (!$resolved || empty($resolved['name']) || strtolower($resolved['name']) === 'uncategorized') {
                        continue; 
                    }

                    $brandName = $resolved['name'];
                    $brandId = $resolved['id'];

                    if ($request->brand_id && $brandId != $request->brand_id) {
                        continue;
                    }

                    $soId = $item->so_id;
                    $soIdsList[] = $soId;

                    if (!isset($brandSoTotals[$brandName][$soId])) {
                        $brandSoTotals[$brandName][$soId] = ['ordered_qty' => 0, 'ordered_value' => 0];
                    }
                    $brandSoTotals[$brandName][$soId]['ordered_qty'] += floatval($item->qty ?? 0);
                    $brandSoTotals[$brandName][$soId]['ordered_value'] += floatval($item->amount ?? 0);
                }

                $soInvoiceMap = [];
                if (!empty($soIdsList)) {
                    $invoices = DB::table('sales_invoice_items')
                        ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                        ->whereIn('sales_invoices.so_id', array_unique($soIdsList))
                        ->whereNull('sales_invoices.deleted_at')
                        ->whereNull('sales_invoice_items.deleted_at')
                        ->select(
                            'sales_invoices.so_id',
                            DB::raw('SUM(sales_invoice_items.quantity) as invoiced_qty'),
                            DB::raw('SUM(sales_invoice_items.amount) as invoiced_value')
                        )
                        ->groupBy('sales_invoices.so_id')
                        ->get();

                    foreach ($invoices as $inv) {
                        $soInvoiceMap[$inv->so_id] = [
                            'invoiced_qty' => floatval($inv->invoiced_qty ?? 0),
                            'invoiced_value' => floatval($inv->invoiced_value ?? 0),
                        ];
                    }
                }

                $data = [];
                $overallMissedOrders = 0;
                $overallLostRevenue = 0;
                foreach ($brandSoTotals as $bName => $soList) {
                    if ($search && stripos($bName, $search) === false) {
                        continue;
                    }

                    $missedOrdersCount = 0;
                    $totalLostValue = 0;

                    foreach ($soList as $soId => $totals) {
                        $ordQty = $totals['ordered_qty'];
                        $ordVal = $totals['ordered_value'];
                        $invQty = floatval($soInvoiceMap[$soId]['invoiced_qty'] ?? 0);
                        $invVal = floatval($soInvoiceMap[$soId]['invoiced_value'] ?? 0);

                        $lostQty = max(0, $ordQty - $invQty);
                        $lostVal = max(0, $ordVal - $invVal);

                        if ($lostQty > 0 || $ordQty > $invQty) {
                            $missedOrdersCount++;
                            $totalLostValue += $lostVal;
                        }
                    }

                    if ($missedOrdersCount > 0 || $totalLostValue > 0) {
                        $overallMissedOrders += $missedOrdersCount;
                        $overallLostRevenue += $totalLostValue;

                        $data[] = [
                            'DT_RowAttr' => [
                                'onclick' => "drillDownToLostSalesBrand('" . addslashes($bName) . "')",
                                'style' => 'cursor: pointer;',
                                'class' => 'clickable-brand-row'
                            ],
                            'brand' => '<strong class="text-uppercase text-primary">' . htmlspecialchars($bName) . ' <i class="ri ri-arrow-right-s-line ms-1 small"></i></strong>',
                            'missed_orders' => '<span class="badge bg-label-danger px-3 py-1 fs-6 fw-bold">' . number_format($missedOrdersCount, 0) . '</span>',
                            'lost_value' => '<span class="text-danger fw-bold fs-6">₹' . number_format($totalLostValue, 2) . '</span>'
                        ];
                    }
                }

                $recordsTotal = count($data);
                $recordsFiltered = $recordsTotal;

                if ($length != -1) {
                    $data = array_slice($data, $start, $length);
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'data' => $data,
                    'totals' => [
                        'missed_orders' => $overallMissedOrders,
                        'lost_revenue' => $overallLostRevenue,
                    ]
                ]);

           
            case 'order-processing-time':
            case 'order-processing-summary':
                $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : null;
                $toDate = $request->to_date ? date('Y-m-d', strtotime($request->to_date)) : null;
                $brandIdFilter = $request->brand_id;
                $storeIdFilter = $request->store_id;
                $searchValue = $request->search['value'] ?? null;

                $allBrands = Brand::orderByRaw('LENGTH(code) DESC')->orderByRaw('LENGTH(brand_name) DESC')->get();

                $query = DB::table('sales_orders')
                    ->leftJoin('customers', 'sales_orders.customer_id', '=', 'customers.id')
                    ->leftJoin('places', 'customers.place_id', '=', 'places.id')
                    ->leftJoin('cities', 'customers.city_id', '=', 'cities.id')
                    ->select(
                        'sales_orders.id as so_id',
                        'sales_orders.so_no',
                        'sales_orders.so_date',
                        'sales_orders.request_date',
                        'sales_orders.delivery_date',
                        'sales_orders.order_type',
                        'sales_orders.order_no',
                        'sales_orders.total_qty',
                        'sales_orders.status as so_status',
                        'sales_orders.reason_for_delay',
                        'sales_orders.internal_remarks',
                        'customers.name as customer_name',
                        'places.place_name as place_name',
                        'cities.city_name as city_name'
                    )
                    ->whereNull('sales_orders.deleted_at');

                if ($fromDate) {
                    $query->where('sales_orders.so_date', '>=', $fromDate);
                }
                if ($toDate) {
                    $query->where('sales_orders.so_date', '<=', $toDate);
                }
                if ($storeIdFilter) {
                    $query->where('sales_orders.store_id', $storeIdFilter);
                }
                if ($request->customer_id) {
                    $query->where('sales_orders.customer_id', $request->customer_id);
                }
                if ($brandIdFilter) {
                    $query->whereExists(function ($q) use ($brandIdFilter) {
                        $q->select(DB::raw(1))
                            ->from('sales_order_items')
                            ->leftJoin('brands', function($join) {
                                $join->on('sales_order_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                    ->whereRaw("NOT EXISTS (
                                    SELECT 1 FROM brands b2 
                                    WHERE sales_order_items.art_no LIKE CONCAT(b2.code, '%') 
                                    AND LENGTH(b2.code) > LENGTH(brands.code)
                                    )");
                            })
                            ->whereColumn('sales_order_items.sale_order_id', 'sales_orders.id')
                            ->where('brands.id', $brandIdFilter);
                    });
                }
                if ($searchValue) {
                    $query->where(function($q) use ($searchValue) {
                        $q->where('sales_orders.so_no', 'LIKE', "%{$searchValue}%")
                          ->orWhere('customers.name', 'LIKE', "%{$searchValue}%")
                          ->orWhere('places.place_name', 'LIKE', "%{$searchValue}%")
                          ->orWhere('cities.city_name', 'LIKE', "%{$searchValue}%");
                    });
                }

                $statusFilter = strtolower(trim($request->order_status ?: $request->status ?: ''));
                if (!empty($statusFilter) && $statusFilter !== 'all') {
                    if ($statusFilter === 'cancelled') {
                        $query->whereRaw('LOWER(sales_orders.status) = ?', ['cancelled']);
                    } elseif ($statusFilter === 'pending') {
                        $query->whereRaw('LOWER(COALESCE(sales_orders.status, "")) != ?', ['cancelled'])
                              ->whereNotExists(function($q) {
                            $q->select(DB::raw(1))
                              ->from('sales_invoices as si')
                              ->join('sales_invoice_items as sii', 'si.id', '=', 'sii.sales_invoice_id')
                              ->whereColumn('si.so_id', 'sales_orders.id')
                              ->whereNull('si.deleted_at')
                              ->whereNull('sii.deleted_at')
                              ->where('sii.quantity', '>', 0);
                        });
                    } elseif ($statusFilter === 'completed' || $statusFilter === 'partially_delivery' || $statusFilter === 'partial' || $statusFilter === 'partial_delivery') {
                        $query->whereRaw('LOWER(COALESCE(sales_orders.status, "")) != ?', ['cancelled']);

                        $soArtSub = DB::table('sales_order_items')->select('sale_order_id', 'art_no', DB::raw('SUM(qty) as ord_art_qty'))->whereNull('deleted_at')->groupBy('sale_order_id', 'art_no');

                        $invArtSub = DB::table('sales_invoices as si')->join('sales_invoice_items as sii', 'si.id', '=', 'sii.sales_invoice_id')->whereNull('si.deleted_at')->whereNull('sii.deleted_at')->whereNotNull('si.so_id')->select('si.so_id', 'sii.art_no', DB::raw('SUM(sii.quantity) as inv_art_qty'))->groupBy('si.so_id', 'sii.art_no');

                        $invSummarySub = DB::query()->fromSub($invArtSub, 'inv')
                            ->leftJoinSub($soArtSub, 'so_art', function($join) {
                                $join->on('inv.so_id', '=', 'so_art.sale_order_id')
                                     ->on('inv.art_no', '=', 'so_art.art_no');
                            })
                            ->selectRaw('
                                inv.so_id,
                                SUM(CASE 
                                    WHEN so_art.ord_art_qty IS NOT NULL THEN LEAST(so_art.ord_art_qty, inv.inv_art_qty) 
                                    ELSE 0 
                                END) as ordered_invoiced_qty,
                                SUM(CASE 
                                    WHEN so_art.ord_art_qty IS NOT NULL THEN GREATEST(0, inv.inv_art_qty - so_art.ord_art_qty) 
                                    ELSE inv.inv_art_qty 
                                END) as open_order_qty,
                                SUM(inv.inv_art_qty) as dispatched_qty
                            ')
                            ->groupBy('inv.so_id');

                        $query->leftJoinSub($invSummarySub, 'inv_sum', 'sales_orders.id', '=', 'inv_sum.so_id');

                        if ($statusFilter === 'completed') {
                            $query->whereRaw('COALESCE(inv_sum.ordered_invoiced_qty, 0) >= COALESCE(sales_orders.total_qty, 0) AND COALESCE(sales_orders.total_qty, 0) > 0');
                        } else {
                            $query->whereRaw('(COALESCE(inv_sum.ordered_invoiced_qty, 0) > 0 OR COALESCE(inv_sum.dispatched_qty, 0) > 0) AND COALESCE(inv_sum.ordered_invoiced_qty, 0) < COALESCE(sales_orders.total_qty, 0)');
                        }
                    }
                }

                $recordsTotal = (clone $query)->count();
                $recordsFiltered = $recordsTotal;

                $salesOrders = $query->orderBy('sales_orders.so_date', 'desc')->orderBy('sales_orders.id', 'desc')->skip($start)->take($length)->get();

                $soIds = $salesOrders->pluck('so_id')->toArray();

                $soItemsList = collect();
                if (!empty($soIds)) {
                    $soItemsList = DB::table('sales_order_items')
                        ->leftJoin('stock_entry_items', 'sales_order_items.stock_entry_item_id', '=', 'stock_entry_items.id')
                        ->leftJoin('brands as b_stock', 'stock_entry_items.brand_id', '=', 'b_stock.id')
                        ->leftJoin('brand_categories', 'sales_order_items.brand_cat_id', '=', 'brand_categories.id')
                        ->select(
                            'sales_order_items.sale_order_id',
                            'sales_order_items.art_no',
                            'sales_order_items.sku',
                            'sales_order_items.item_name',
                            'sales_order_items.category_name',
                            'sales_order_items.qty',
                            'b_stock.brand_name as stock_brand_name',
                            'b_stock.id as stock_brand_id',
                            'brand_categories.name as cat_brand_name'
                        )
                        ->whereIn('sales_order_items.sale_order_id', $soIds)
                        ->whereNull('sales_order_items.deleted_at')
                        ->get();
                }

                $soArtNoInvoicedMap = [];
                $invSummaryMap = [];
                if (!empty($soIds)) {
                    $soArtSub = DB::table('sales_order_items')->select('sale_order_id', 'art_no', DB::raw('SUM(qty) as ord_art_qty'))->whereIn('sale_order_id', $soIds)->whereNull('deleted_at')->groupBy('sale_order_id', 'art_no');

                    $invArtSub = DB::table('sales_invoices as si')->join('sales_invoice_items as sii', 'si.id', '=', 'sii.sales_invoice_id')->whereIn('si.so_id', $soIds)->whereNull('si.deleted_at')->whereNull('sii.deleted_at')->whereNotNull('si.so_id')->select('si.so_id', 'sii.art_no', DB::raw('SUM(sii.quantity) as inv_art_qty'))->groupBy('si.so_id', 'sii.art_no');

                    $invSummaryMap = DB::query()->fromSub($invArtSub, 'inv')
                        ->leftJoinSub($soArtSub, 'so_art', function($join) {
                            $join->on('inv.so_id', '=', 'so_art.sale_order_id')
                                 ->on('inv.art_no', '=', 'so_art.art_no');
                        })
                        ->selectRaw('
                            inv.so_id,
                            SUM(CASE 
                                WHEN so_art.ord_art_qty IS NOT NULL THEN LEAST(so_art.ord_art_qty, inv.inv_art_qty) 
                                ELSE 0 
                            END) as ordered_invoiced_qty,
                            SUM(CASE 
                                WHEN so_art.ord_art_qty IS NOT NULL THEN GREATEST(0, inv.inv_art_qty - so_art.ord_art_qty) 
                                ELSE inv.inv_art_qty 
                            END) as open_order_qty,
                            SUM(inv.inv_art_qty) as dispatched_qty
                        ')
                        ->groupBy('inv.so_id')
                        ->get()
                        ->keyBy('so_id');

                    $invoices = DB::table('sales_invoice_items')
                        ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                        ->whereIn('sales_invoices.so_id', $soIds)
                        ->whereNull('sales_invoices.deleted_at')
                        ->whereNull('sales_invoice_items.deleted_at')
                        ->select(
                            'sales_invoices.so_id',
                            'sales_invoice_items.art_no',
                            DB::raw('SUM(sales_invoice_items.quantity) as inv_qty')
                        )
                        ->groupBy('sales_invoices.so_id', 'sales_invoice_items.art_no')
                        ->get();

                    foreach ($invoices as $inv) {
                        $soId = $inv->so_id;
                        $qty = floatval($inv->inv_qty ?? 0);
                        if ($inv->art_no) {
                            $soArtNoInvoicedMap[$soId][$inv->art_no] = ($soArtNoInvoicedMap[$soId][$inv->art_no] ?? 0) + $qty;
                        }
                    }
                }

                $data = [];
                $snoCounter = $start + 1;

                foreach ($salesOrders as $so) {
                    $itemsForSo = array_filter($soItemsList->toArray(), function($item) use ($so) {
                        return $item->sale_order_id == $so->so_id;
                    });

                    $brands = [];
                    foreach ($itemsForSo as $itm) {
                        $bName = null;
                        if (!empty($itm->stock_brand_name)) {
                            $bName = $itm->stock_brand_name;
                        } elseif (!empty($itm->cat_brand_name)) {
                            $bName = $itm->cat_brand_name;
                        } else {
                            $artNo = trim($itm->art_no ?? '');
                            $sku = trim($itm->sku ?? '');
                            $itemName = trim($itm->item_name ?? '');
                            $catName = trim($itm->category_name ?? '');
                            foreach ($allBrands as $b) {
                                $bCode = trim($b->code ?? '');
                                $bNameCandidate = trim($b->brand_name ?? '');
                                $isMatched = false;

                                if ($bCode) {
                                    if (($artNo && stripos($artNo, $bCode) === 0) ||
                                        ($sku && stripos($sku, $bCode) === 0) ||
                                        ($itemName && (stripos($itemName, $bCode) === 0 || stripos($itemName, $bCode . '-') !== false || stripos($itemName, $bCode . ' ') !== false || stripos($itemName, $bCode . '_') !== false)) ||
                                        ($catName && (stripos($catName, $bCode) === 0 || stripos($catName, $bCode . '-') !== false || stripos($catName, $bCode . ' ') !== false || stripos($catName, $bCode . '_') !== false))) {
                                        $isMatched = true;
                                    }
                                }
                                if (!$isMatched && $bNameCandidate) {
                                    if (($artNo && stripos($artNo, $bNameCandidate) !== false) ||
                                        ($sku && stripos($sku, $bNameCandidate) !== false) ||
                                        ($itemName && stripos($itemName, $bNameCandidate) !== false) ||
                                        ($catName && stripos($catName, $bNameCandidate) !== false)) {
                                        $isMatched = true;
                                    }
                                }

                                if ($isMatched) {
                                    $bName = $b->brand_name;
                                    break;
                                }
                            }
                        }
                        if (!$bName) {
                            $bName = 'Uncategorized';
                        }
                        $brands[$bName] = true;
                    }

                    $totalOrderedQty = floatval($so->total_qty ?? 0);
                    if ($totalOrderedQty <= 0) {
                        foreach ($itemsForSo as $itm) {
                            $totalOrderedQty += floatval($itm->qty ?? 0);
                        }
                    }

                    $totalInvoicedQty = floatval($invSummaryMap[$so->so_id]->ordered_invoiced_qty ?? 0);
                    $openOrderQty = floatval($invSummaryMap[$so->so_id]->open_order_qty ?? 0);
                    $dispatchedQty = floatval($invSummaryMap[$so->so_id]->dispatched_qty ?? 0);
                    $pendingQty = max(0, $totalOrderedQty - $totalInvoicedQty);
                    $completionPct = $totalOrderedQty > 0 ? min(100, round(($totalInvoicedQty / $totalOrderedQty) * 100, 2)) : 0;

                    $artNoRemainingInv = $soArtNoInvoicedMap[$so->so_id] ?? [];
                    $pendingArtNos = [];
                    foreach ($itemsForSo as $itm) {
                        $artNo = $itm->art_no;
                        $ordQ = floatval($itm->qty ?? 0);
                        $availInv = floatval($artNoRemainingInv[$artNo] ?? 0);
                        $alloc = min($ordQ, $availInv);
                        $artNoRemainingInv[$artNo] = max(0, $availInv - $alloc);
                        $remOrd = $ordQ - $alloc;
                        if ($remOrd > 0 && !empty($artNo)) {
                            $pendingArtNos[] = $artNo;
                        }
                    }

                    $brandBadges = [];
                    foreach (array_keys($brands) as $bName) {
                        $brandBadges[] = '<span class="badge bg-label-primary mb-1 me-1" style="font-size:10px;">' . htmlspecialchars($bName) . '</span>';
                    }
                    $brandHtml = !empty($brandBadges) ? implode('', $brandBadges) : '<span class="text-muted">-</span>';

                    $priority = strtoupper($so->order_type ?: 'REGULAR');
                    $priorityClass = ($priority == 'URGENT') ? 'bg-label-danger' : (($priority == 'SAMPLE') ? 'bg-label-info' : 'bg-label-secondary');
                    $priorityHtml = '<span class="badge ' . $priorityClass . ' font-monospace" style="font-size:11px;">' . $priority . '</span>';

                    $pcBadgeStyle = 'background-color: #fef9c3; color: #854d0e;';
                    if ($completionPct < 80) {
                        $pcBadgeStyle = 'background-color: #f8d7da; color: #842029;';
                    } elseif ($completionPct >= 90) {
                        $pcBadgeStyle = 'background-color: #d1e7dd; color: #0f5132;';
                    }
                    $completionHtml = '<span class="badge px-2 py-1 fw-bold" style="' . $pcBadgeStyle . ' font-size: 11px;">' . $completionPct . '%</span>';

                    $isCancelled = (strtolower(trim($so->so_status ?? '')) === 'cancelled');

                    if ($isCancelled) {
                        $statusHtml = '<span class="badge bg-secondary text-white fw-bold px-2 py-1" style="background-color:#6c757d !important; font-size:10px;">CANCELLED</span>';
                    } elseif ($completionPct >= 100) {
                        $statusHtml = '<span class="badge bg-success text-white fw-bold px-2 py-1" style="font-size:10px;">COMPLETED</span>';
                    } elseif ($totalInvoicedQty > 0 || $dispatchedQty > 0) {
                        $statusHtml = '<span class="badge bg-danger text-white fw-bold px-2 py-1" style="background-color:#e63946 !important; font-size:10px;">PARTIAL DELIVERY</span>';
                    } else {
                        $statusHtml = '<span class="badge bg-danger text-white fw-bold px-2 py-1" style="background-color:#e63946 !important; font-size:10px;">PENDING</span>';
                    }

                    $soNoHtml = '<a href="' . url('sales_orders/view/' . $so->so_id) . '" target="_blank" class="fw-bold text-primary">' . htmlspecialchars($so->so_no) . '</a>';

                    $uniquePendingArtNos = array_unique($pendingArtNos);
                    if (!empty($uniquePendingArtNos)) {
                        $countArtNos = count($uniquePendingArtNos);
                        $awaitingHtml = '<button type="button" class="btn btn-sm btn-outline-danger py-1 px-2 text-nowrap view-awaiting-art-nos" data-so-id="' . $so->so_id . '" data-so-no="' . htmlspecialchars($so->so_no) . '" data-count="' . $countArtNos . '" data-bs-toggle="tooltip" title="Click to view pending Art Nos hierarchy"><i class="ri ri-eye-line me-1"></i>View Art No (' . $countArtNos . ')</button>';
                    } else {
                        $awaitingHtml = '<span class="text-success small fw-bold"><i class="ri ri-check-double-line me-1"></i>None / Closed</span>';
                    }

                    $place = $so->place_name ?: ($so->city_name ?: '-');

                    $data[] = [
                        'date' => date('d-m-Y', strtotime($so->so_date)),
                        'sno' => $snoCounter++,
                        'request_date' => !empty($so->request_date) ? date('d-m-Y', strtotime($so->request_date)) : (!empty($so->so_date) ? date('d-m-Y', strtotime($so->so_date)) : '-'),
                        'so_no' => $soNoHtml,
                        'orderaxe_order_no' => htmlspecialchars($so->order_no ?: '-'),
                        'delivery_date' => !empty($so->delivery_date) ? date('d-m-Y', strtotime($so->delivery_date)) : '-',
                        'priority' => $priorityHtml,
                        'customer' => htmlspecialchars($so->customer_name ?? '-'),
                        'place' => htmlspecialchars($place),
                        'brand' => $brandHtml,
                        'ordered_qty' => number_format($totalOrderedQty, 0),
                        'invoiced_qty' => number_format($totalInvoicedQty, 0),
                        'open_order_qty' => number_format($openOrderQty, 0),
                        'dispatched_qty' => number_format($dispatchedQty, 0),
                        'pending_qty' => '<span class="' . ($pendingQty > 0 ? 'text-danger fw-bold' : 'text-success fw-bold') . '">' . number_format($pendingQty, 0) . '</span>',
                        'completion' => $completionHtml,
                        'status' => $statusHtml,
                        'awaiting_art_nos' => $awaitingHtml,
                        'wip' => '-',
                        'action_required' => htmlspecialchars($so->reason_for_delay ?: '-')
                    ];
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'data' => $data,
                ]);

            case 'brandwise-lost-sales':
                $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : null;
                $toDate = $request->to_date ? date('Y-m-d', strtotime($request->to_date)) : null;
                $storeId = $request->store_id;
                $brandIdFilter = $request->brand_id;

                $allBrands = DB::table('brands')->get();

                $orderQuery = DB::table('sales_order_items')
                    ->join('sales_orders', 'sales_order_items.sale_order_id', '=', 'sales_orders.id')
                    ->leftJoin('stock_entry_items', 'sales_order_items.stock_entry_item_id', '=', 'stock_entry_items.id')
                    ->leftJoin('brands', 'stock_entry_items.brand_id', '=', 'brands.id')
                    ->leftJoin('brand_categories', 'sales_order_items.brand_cat_id', '=', 'brand_categories.id')
                    ->whereNull('sales_orders.deleted_at')
                    ->whereNull('sales_order_items.deleted_at')
                    ->where(function($q) {
                        $q->whereNull('sales_orders.status')
                          ->orWhereNotIn(DB::raw('LOWER(sales_orders.status)'), ['cancelled', 'cancel', 'dispatched', 'despatched']);
                    })
                    ->select(
                        'sales_order_items.sale_order_id',
                        'sales_order_items.art_no',
                        'sales_order_items.sku',
                        'sales_order_items.item_name',
                        'sales_order_items.qty',
                        'sales_order_items.amount',
                        'brands.id as stock_brand_id',
                        'brands.brand_name as stock_brand_name',
                        'brand_categories.name as cat_brand_name'
                    );

                if ($fromDate && $toDate) {
                    $orderQuery->whereBetween('sales_orders.so_date', [$fromDate, $toDate]);
                }
                if ($storeId) {
                    $orderQuery->where('sales_orders.store_id', $storeId);
                }

                $orderItems = $orderQuery->get();

                $brandMap = [];
                foreach ($orderItems as $item) {
                    $brandName = null;
                    $brandId = null;

                    if (!empty($item->stock_brand_name)) {
                        $brandName = $item->stock_brand_name;
                        $brandId = $item->stock_brand_id;
                    } elseif (!empty($item->cat_brand_name)) {
                        $brandName = $item->cat_brand_name;
                    } else {
                        $artNo = trim($item->art_no ?? '');
                        $sku = trim($item->sku ?? '');
                        $itemName = trim($item->item_name ?? '');

                        foreach ($allBrands as $b) {
                            $bCode = trim($b->code ?? '');
                            $bNameCandidate = trim($b->brand_name ?? '');
                            $isMatched = false;

                            if ($bCode) {
                                if (($artNo && stripos($artNo, $bCode) === 0) ||
                                    ($sku && stripos($sku, $bCode) === 0) ||
                                    ($itemName && (stripos($itemName, $bCode) === 0 || stripos($itemName, $bCode . '-') !== false || stripos($itemName, $bCode . ' ') !== false || stripos($itemName, $bCode . '_') !== false))) {
                                    $isMatched = true;
                                }
                            }
                            if (!$isMatched && $bNameCandidate) {
                                if (($artNo && stripos($artNo, $bNameCandidate) !== false) ||
                                    ($sku && stripos($sku, $bNameCandidate) !== false) ||
                                    ($itemName && stripos($itemName, $bNameCandidate) !== false)) {
                                    $isMatched = true;
                                }
                            }

                            if ($isMatched) {
                                $brandName = $b->brand_name;
                                $brandId = $b->id;
                                break;
                            }
                        }
                    }

                    if (!$brandName || $brandName === 'Unassigned Brand') {
                        continue;
                    }

                    if ($brandIdFilter && $brandId != $brandIdFilter) {
                        continue;
                    }

                    if (!isset($brandMap[$brandName])) {
                        $brandMap[$brandName] = [
                            'brand_id' => $brandId,
                            'brand_name' => $brandName,
                            'so_ids' => [],
                            'items' => []
                        ];
                    }

                    $soId = $item->sale_order_id;
                    $brandMap[$brandName]['so_ids'][$soId] = true;
                    $brandMap[$brandName]['items'][] = $item;
                }

                $data = [];
                foreach ($brandMap as $bName => $bData) {
                    $soIds = array_keys($bData['so_ids']);
                    $invoicedArtNos = [];

                    if (!empty($soIds)) {
                        $invoicedArtNos = DB::table('sales_invoice_items')
                            ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                            ->whereIn('sales_invoices.so_id', $soIds)
                            ->whereNull('sales_invoices.deleted_at')
                            ->whereNull('sales_invoice_items.deleted_at')
                            ->select(
                                DB::raw('COALESCE(sales_invoice_items.art_no, "") as art_no'),
                                DB::raw('SUM(sales_invoice_items.quantity) as inv_qty')
                            )
                            ->groupBy('art_no')
                            ->pluck('inv_qty', 'art_no')
                            ->toArray();
                    }

                    $missedOrdersSet = [];
                    $totalLostValue = 0;

                    foreach ($bData['items'] as $item) {
                        $artNo = $item->art_no;
                        $ordQty = floatval($item->qty ?? 0);
                        $ordAmt = floatval($item->amount ?? 0);
                        $rate = $ordQty > 0 ? ($ordAmt / $ordQty) : 0;
                        $invQty = floatval($invoicedArtNos[$artNo] ?? 0);

                        $itemPending = max(0, $ordQty - $invQty);
                        if ($itemPending > 0) {
                            $missedOrdersSet[$item->sale_order_id] = true;
                            $totalLostValue += ($itemPending * $rate);
                        }
                    }

                    $missedOrdersCount = count($missedOrdersSet);
                    if ($missedOrdersCount <= 0) {
                        continue;
                    }

                    if ($search && stripos($bName, $search) === false) {
                        continue;
                    }

                    $brandLink = '<a href="javascript:void(0)" class="fw-bold text-primary" onclick="drillDownToLostSalesBrand(\'' . htmlspecialchars($bName, ENT_QUOTES) . '\')">' . htmlspecialchars($bName) . '</a>';

                    $data[] = [
                        'brand' => $brandLink,
                        'missed_orders' => '<span class="badge bg-danger fw-bold px-2 py-1">' . number_format($missedOrdersCount, 0) . '</span>',
                        'lost_value' => '<span class="text-danger fw-bold">₹' . number_format($totalLostValue, 2) . '</span>',
                    ];
                }

                $recordsTotal = count($data);
                $recordsFiltered = $recordsTotal;

                if ($length != -1) {
                    $data = array_slice($data, $start, $length);
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'data' => $data,
                ]);

            case 'brandwise-completion':
                $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : null;
                $toDate = $request->to_date ? date('Y-m-d', strtotime($request->to_date)) : null;
                $storeId = $request->store_id;
                $brandIdFilter = $request->brand_id;

                $allBrands = DB::table('brands')->get();

                $orderQuery = DB::table('sales_order_items')
                    ->join('sales_orders', 'sales_order_items.sale_order_id', '=', 'sales_orders.id')
                    ->leftJoin('stock_entry_items', 'sales_order_items.stock_entry_item_id', '=', 'stock_entry_items.id')
                    ->leftJoin('brands', 'stock_entry_items.brand_id', '=', 'brands.id')
                    ->leftJoin('brand_categories', 'sales_order_items.brand_cat_id', '=', 'brand_categories.id')
                    ->whereNull('sales_orders.deleted_at')
                    ->whereNull('sales_order_items.deleted_at')
                    ->where(function($q) {
                        $q->whereNull('sales_orders.status')
                          ->orWhereNotIn(DB::raw('LOWER(sales_orders.status)'), ['cancelled', 'cancel', 'dispatched', 'despatched']);
                    })
                    ->select(
                        'sales_order_items.sale_order_id',
                        'sales_order_items.art_no',
                        'sales_order_items.sku',
                        'sales_order_items.item_name',
                        'sales_order_items.category_name',
                        'sales_order_items.qty',
                        'brands.id as stock_brand_id',
                        'brands.brand_name as stock_brand_name',
                        'brand_categories.name as cat_brand_name',
                        'sales_orders.so_no',
                        'sales_orders.so_date',
                        'sales_orders.reason_for_delay'
                    );

                if ($fromDate && $toDate) {
                    $orderQuery->whereBetween('sales_orders.so_date', [$fromDate, $toDate]);
                }
                if ($storeId) {
                    $orderQuery->where('sales_orders.store_id', $storeId);
                }
                if ($request->customer_id) {
                    $orderQuery->where('sales_orders.customer_id', $request->customer_id);
                }

                $orderItems = $orderQuery->get();

                $brandMap = [];

                foreach ($orderItems as $item) {
                    $brandName = null;
                    $brandId = null;

                    if (!empty($item->stock_brand_name)) {
                        $brandName = $item->stock_brand_name;
                        $brandId = $item->stock_brand_id;
                    } elseif (!empty($item->cat_brand_name)) {
                        $brandName = $item->cat_brand_name;
                    } else {
                        $artNo = trim($item->art_no ?? '');
                        $sku = trim($item->sku ?? '');
                        $itemName = trim($item->item_name ?? '');
                        $catName = trim($item->category_name ?? '');

                        foreach ($allBrands as $b) {
                            $bCode = trim($b->code ?? '');
                            $bNameCandidate = trim($b->brand_name ?? '');
                            $isMatched = false;

                            if ($bCode) {
                                if (($artNo && stripos($artNo, $bCode) === 0) ||
                                    ($sku && stripos($sku, $bCode) === 0) ||
                                    ($itemName && (stripos($itemName, $bCode) === 0 || stripos($itemName, $bCode . '-') !== false || stripos($itemName, $bCode . ' ') !== false || stripos($itemName, $bCode . '_') !== false)) ||
                                    ($catName && (stripos($catName, $bCode) === 0 || stripos($catName, $bCode . '-') !== false || stripos($catName, $bCode . ' ') !== false || stripos($catName, $bCode . '_') !== false))) {
                                    $isMatched = true;
                                }
                            }
                            if (!$isMatched && $bNameCandidate) {
                                if (($artNo && stripos($artNo, $bNameCandidate) !== false) ||
                                    ($sku && stripos($sku, $bNameCandidate) !== false) ||
                                    ($itemName && stripos($itemName, $bNameCandidate) !== false) ||
                                    ($catName && stripos($catName, $bNameCandidate) !== false)) {
                                    $isMatched = true;
                                }
                            }

                            if ($isMatched) {
                                $brandName = $b->brand_name;
                                $brandId = $b->id;
                                break;
                            }
                        }
                    }

                    if (!$brandName || $brandName === 'Unassigned Brand' || empty($brandId)) {
                        continue;
                    }

                    if ($brandIdFilter && $brandId != $brandIdFilter) {
                        continue;
                    }

                    if (!isset($brandMap[$brandName])) {
                        $brandMap[$brandName] = [
                            'brand_id' => $brandId,
                            'brand_name' => $brandName,
                            'so_ids' => [],
                            'total_qty' => 0,
                            'items' => []
                        ];
                    }

                    $soId = $item->sale_order_id;
                    $brandMap[$brandName]['so_ids'][$soId] = true;
                    $brandMap[$brandName]['total_qty'] += floatval($item->qty ?? 0);
                    $brandMap[$brandName]['items'][] = $item;
                }

                $data = [];
                $snoCounter = 1;

                foreach ($brandMap as $bName => $bData) {
                    $soIds = array_keys($bData['so_ids']);
                    $ordersCount = count($soIds);
                    $totalQty = $bData['total_qty'];
                    $invoicedQty = 0;
                    $pendingArtNosList = [];
                    $reasonsList = [];

                    if (!empty($soIds)) {
                        $invoicedArtNos = DB::table('sales_invoice_items')
                            ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                            ->whereIn('sales_invoices.so_id', $soIds)
                            ->whereNull('sales_invoices.deleted_at')
                            ->whereNull('sales_invoice_items.deleted_at')
                            ->select(
                                DB::raw('COALESCE(sales_invoice_items.art_no, "") as art_no'),
                                DB::raw('SUM(sales_invoice_items.quantity) as inv_qty')
                            )
                            ->groupBy('art_no')
                            ->pluck('inv_qty', 'art_no');

                        foreach ($bData['items'] as $item) {
                            $artNo = $item->art_no;
                            $itemOrdQty = floatval($item->qty ?? 0);
                            $itemInvQty = floatval($invoicedArtNos[$artNo] ?? 0);
                            $invoicedQty += min($itemOrdQty, $itemInvQty);

                            $itemPending = max(0, $itemOrdQty - $itemInvQty);
                            if ($itemPending > 0 && !empty($artNo)) {
                                $pendingArtNosList[] = $artNo;
                            }
                        }

                        $delays = DB::table('sales_orders')->whereIn('id', $soIds)->whereNotNull('reason_for_delay')->where('reason_for_delay', '!=', '')->pluck('reason_for_delay')->toArray();

                        $reasonsList = array_unique($delays);
                    }

                    $pendingQty = max(0, $totalQty - $invoicedQty);
                    $completionPct = $totalQty > 0 ? min(100, ($invoicedQty / $totalQty) * 100) : 0;

                    $pctBadgeClass = $completionPct >= 100 ? 'bg-success' : ($completionPct >= 50 ? 'bg-warning text-dark' : 'bg-danger');

                    if ($completionPct >= 100 || $pendingQty <= 0) {
                        $statusHtml = '<span class="badge bg-success">Completed</span>';
                    } elseif ($invoicedQty > 0) {
                        $statusHtml = '<span class="badge bg-warning text-dark">Partially Completed</span>';
                    } else {
                        $statusHtml = '<span class="badge bg-danger">Pending</span>';
                    }

                    $uniquePendingArtNos = array_unique($pendingArtNosList);
                    $awaitingStr = !empty($uniquePendingArtNos) ? implode(', ', array_slice($uniquePendingArtNos, 0, 5)) . (count($uniquePendingArtNos) > 5 ? '...' : '') : 'None / Closed';
                    $reasonsStr = !empty($reasonsList) ? implode('; ', array_slice($reasonsList, 0, 3)) : '-';

                    $brandLink = '<a href="javascript:void(0)" class="fw-bold text-primary view-brand-orders-link" data-brand-id="' . $bData['brand_id'] . '" data-brand-name="' . htmlspecialchars($bName) . '">' . htmlspecialchars($bName) . '</a>';

                    $data[] = [
                        'sno' => $snoCounter++,
                        'brand' => $brandLink,
                        'orders_count' => number_format($ordersCount, 0),
                        'total_qty' => number_format($totalQty, 0),
                        'invoiced_qty' => number_format($invoicedQty, 0),
                        'completion_pct' => '<span class="badge ' . $pctBadgeClass . ' fw-bold px-2 py-1">' . number_format($completionPct, 2) . '%</span>',
                        'pending_qty' => '<span class="fw-bold text-danger">' . number_format($pendingQty, 0) . '</span>',
                        'status' => $statusHtml,
                        'awaiting_art_nos' => htmlspecialchars($awaitingStr),
                        'wip' => '-',
                        'action_required' => htmlspecialchars($reasonsStr)
                    ];
                }

                $recordsTotal = count($data);
                $recordsFiltered = $recordsTotal;

                if ($length != -1) {
                    $data = array_slice($data, $start, $length);
                }

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'data' => $data,
                ]);

            case 'brandwise-finalized-stock':
                $result = $this->buildBrandwiseFinalizedStockData($request, $search);
                $allData = $result['data'];
                $recordsTotal = count($allData);
                $recordsFiltered = $recordsTotal;
                $pagedData = ($length != -1) ? array_slice($allData, $start, $length) : $allData;

                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => $recordsTotal,
                    'recordsFiltered' => $recordsFiltered,
                    'data' => $pagedData,
                    'summary' => $result['summary'],
                    'chart' => $result['chart'],
                    'insights' => $result['insights'],
                    'management_decision' => $result['management_decision'] ?? '',
                ]);

            default:
                return response()->json([
                    'draw' => $draw,
                    'recordsTotal' => 0,
                    'recordsFiltered' => 0,
                    'data' => [],
                ]);
        }
    }

    public function getBrandwiseCompletionOrders(Request $request)
    {
        $brandId = $request->brand_id;
        $brandNameParam = $request->brand_name;
        $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime($request->to_date)) : null;
        $storeId = $request->store_id;

        $draw = intval($request->draw ?? 1);
        $start = intval($request->start ?? 0);
        $length = intval($request->length ?? 10);
        $searchValue = $request->search['value'] ?? null;

        $allBrands = DB::table('brands')->get();

        $query = DB::table('sales_order_items')
            ->join('sales_orders', 'sales_order_items.sale_order_id', '=', 'sales_orders.id')
            ->leftJoin('stock_entry_items', 'sales_order_items.stock_entry_item_id', '=', 'stock_entry_items.id')
            ->leftJoin('brands', 'stock_entry_items.brand_id', '=', 'brands.id')
            ->leftJoin('brand_categories', 'sales_order_items.brand_cat_id', '=', 'brand_categories.id')
            ->leftJoin('customers', 'sales_orders.customer_id', '=', 'customers.id')
            ->whereNull('sales_orders.deleted_at')
            ->whereNull('sales_order_items.deleted_at')
            ->select(
                'sales_orders.id as so_id',
                'sales_order_items.art_no',
                'sales_order_items.sku',
                'sales_order_items.item_name',
                'sales_order_items.category_name',
                'brands.id as stock_brand_id',
                'brands.brand_name as stock_brand_name',
                'brand_categories.name as cat_brand_name'
            );

        if ($storeId) {
            $query->where('sales_orders.store_id', $storeId);
        }
        if ($request->customer_id) {
            $query->where('sales_orders.customer_id', $request->customer_id);
        }
        if ($fromDate && $toDate) {
            $query->whereBetween('sales_orders.so_date', [$fromDate, $toDate]);
        }

        $items = $query->get();

        $matchedSoIds = [];
        foreach ($items as $item) {
            $bName = null;
            $bId = null;

            if (!empty($item->stock_brand_name)) {
                $bName = $item->stock_brand_name;
                $bId = $item->stock_brand_id;
            } elseif (!empty($item->cat_brand_name)) {
                $bName = $item->cat_brand_name;
            } else {
                $artNo = trim($item->art_no ?? '');
                $sku = trim($item->sku ?? '');
                $itemName = trim($item->item_name ?? '');
                $catName = trim($item->category_name ?? '');

                foreach ($allBrands as $b) {
                    $bCode = trim($b->code ?? '');
                    $bBrandName = trim($b->brand_name ?? '');
                    $isMatched = false;

                    if ($bCode) {
                        if (($artNo && stripos($artNo, $bCode) === 0) ||
                            ($sku && stripos($sku, $bCode) === 0) ||
                            ($itemName && (stripos($itemName, $bCode) === 0 || stripos($itemName, $bCode . '-') !== false || stripos($itemName, $bCode . ' ') !== false || stripos($itemName, $bCode . '_') !== false)) ||
                            ($catName && (stripos($catName, $bCode) === 0 || stripos($catName, $bCode . '-') !== false || stripos($catName, $bCode . ' ') !== false || stripos($catName, $bCode . '_') !== false))) {
                            $isMatched = true;
                        }
                    }
                    if (!$isMatched && $bBrandName) {
                        if (($artNo && stripos($artNo, $bBrandName) !== false) ||
                            ($sku && stripos($sku, $bBrandName) !== false) ||
                            ($itemName && stripos($itemName, $bBrandName) !== false) ||
                            ($catName && stripos($catName, $bBrandName) !== false)) {
                            $isMatched = true;
                        }
                    }

                    if ($isMatched) {
                        $bName = $b->brand_name;
                        $bId = $b->id;
                        break;
                    }
                }
            }

            if (($brandId && $bId == $brandId) || ($brandNameParam && strcasecmp($bName, $brandNameParam) === 0)) {
                $matchedSoIds[$item->so_id] = true;
            }
        }

        $soIds = array_keys($matchedSoIds);

        $soQuery = DB::table('sales_orders')
            ->leftJoin('customers', 'sales_orders.customer_id', '=', 'customers.id')
            ->whereIn('sales_orders.id', $soIds)
            ->whereNull('sales_orders.deleted_at')
            ->select(
                'sales_orders.id as so_id',
                'sales_orders.so_no',
                'sales_orders.order_no as orderaxe_order_no',
                'sales_orders.order_type',
                'sales_orders.request_date',
                'sales_orders.so_date',
                'sales_orders.delivery_date',
                'customers.name as customer_name',
                'sales_orders.reason_for_delay',
                'sales_orders.status'
            );

        if (!empty($searchValue)) {
            $soQuery->where(function($q) use ($searchValue) {
                $q->where('sales_orders.so_no', 'like', "%{$searchValue}%")
                  ->orWhere('sales_orders.order_no', 'like', "%{$searchValue}%")
                  ->orWhere('sales_orders.order_type', 'like', "%{$searchValue}%")
                  ->orWhere('customers.name', 'like', "%{$searchValue}%")
                  ->orWhere('sales_orders.reason_for_delay', 'like', "%{$searchValue}%");
            });
        }

        $recordsTotal = count($soIds);
        $recordsFiltered = $soQuery->count();

        $soQuery->orderBy('sales_orders.id', 'desc');

        if ($length != -1) {
            $soQuery->skip($start)->take($length);
        }

        $orders = $soQuery->get();

        $data = [];
        $sno = $start + 1;
        foreach ($orders as $so) {
            $soItems = DB::table('sales_order_items')->where('sale_order_id', $so->so_id)->whereNull('deleted_at')->get();

            $orderedQty = $soItems->sum('qty');

            $invoicedArtNos = DB::table('sales_invoice_items')
                ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                ->where('sales_invoices.so_id', $so->so_id)
                ->whereNull('sales_invoices.deleted_at')
                ->whereNull('sales_invoice_items.deleted_at')
                ->select(
                    DB::raw('COALESCE(sales_invoice_items.art_no, "") as art_no'),
                    DB::raw('SUM(sales_invoice_items.quantity) as inv_qty')
                )
                ->groupBy('art_no')
                ->pluck('inv_qty', 'art_no');

            $invoicedQty = 0;
            $pendingArtNos = [];

            foreach ($soItems as $item) {
                $artNo = $item->art_no;
                $itemOrdQty = floatval($item->qty ?? 0);
                $itemInvQty = floatval($invoicedArtNos[$artNo] ?? 0);
                $invoicedQty += min($itemOrdQty, $itemInvQty);

                $itemPending = max(0, $itemOrdQty - $itemInvQty);
                if ($itemPending > 0 && !empty($artNo)) {
                    $pendingArtNos[] = $artNo;
                }
            }

            $pendingQty = max(0, $orderedQty - $invoicedQty);
            $uniquePendingArtNos = array_unique($pendingArtNos);
            $countArtNos = count($uniquePendingArtNos);

            $completionPct = $orderedQty > 0 ? min(100, round(($invoicedQty / $orderedQty) * 100, 1)) : 0;
            $pctBadgeClass = ($completionPct >= 100) ? 'bg-label-success' : (($completionPct > 0) ? 'bg-label-warning' : 'bg-label-secondary');
            $completionHtml = '<span class="badge ' . $pctBadgeClass . ' fw-bold px-2 py-1">' . number_format($completionPct, 1) . '%</span>';

            if ($countArtNos > 0) {
                $awaitingHtml = '<button type="button" class="btn btn-sm btn-outline-danger py-1 px-2 text-nowrap view-awaiting-art-nos" data-so-id="' . $so->so_id . '" data-so-no="' . htmlspecialchars($so->so_no) . '" data-count="' . $countArtNos . '"><i class="ri ri-eye-line me-1"></i>View Art No (' . $countArtNos . ')</button>';
            } else {
                $awaitingHtml = '<span class="text-success small fw-bold"><i class="ri ri-check-double-line me-1"></i>None / Closed</span>';
            }

            $statusHtml = ($pendingQty <= 0) 
                ? '<span class="badge bg-success">COMPLETED</span>' 
                : '<span class="badge bg-danger">PENDING</span>';

            $orderTypeBadge = '-';
            if (!empty($so->order_type)) {
                $typeClass = ($so->order_type === 'Regular') ? 'bg-label-primary' : 'bg-label-warning';
                $orderTypeBadge = '<span class="badge ' . $typeClass . '">' . htmlspecialchars($so->order_type) . '</span>';
            }

            $orderaxeNoHtml = !empty($so->orderaxe_order_no) ? '<span class="fw-semibold text-dark">' . htmlspecialchars($so->orderaxe_order_no) . '</span>' : '<span class="text-muted">-</span>';

            $orderDateStr = !empty($so->request_date) ? date('d-m-Y', strtotime($so->request_date)) : (!empty($so->so_date) ? date('d-m-Y', strtotime($so->so_date)) : '-');
            $soDateStr = !empty($so->so_date) ? date('d-m-Y', strtotime($so->so_date)) : '-';
            $deliveryDateStr = !empty($so->delivery_date) ? date('d-m-Y', strtotime($so->delivery_date)) : '-';

            $data[] = [
                'sno' => $sno++,
                'order_date' => $orderDateStr,
                'so_date' => $soDateStr,
                'delivery_date' => $deliveryDateStr,
                'so_no' => '<a href="' . url('sales_orders/view/' . $so->so_id) . '" target="_blank" class="fw-bold text-primary">' . htmlspecialchars($so->so_no) . '</a>',
                'orderaxe_order_no' => $orderaxeNoHtml,
                'order_type' => $orderTypeBadge,
                'customer' => htmlspecialchars($so->customer_name ?: '-'),
                'total_qty' => number_format($orderedQty, 0),
                'invoiced_qty' => number_format($invoicedQty, 0),
                'pending_qty' => '<span class="fw-bold text-danger">' . number_format($pendingQty, 0) . '</span>',
                'order_completed' => $completionHtml,
                'status' => $statusHtml,
                'awaiting_art_nos' => $awaitingHtml,
                'action_required' => htmlspecialchars($so->reason_for_delay ?: '-')
            ];
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'status' => true,
            'data' => $data
        ]);
    }

    public function getOrderProcessingTimeArtNos(Request $request)
    {
        $soId = $request->so_id;

        $so = DB::table('sales_orders')->where('id', $soId)->first(['status']);
        $isCancelled = $so && (strtolower(trim($so->status ?? '')) === 'cancelled');

        $items = DB::table('sales_order_items')
            ->leftJoin('stock_entry_items', 'sales_order_items.stock_entry_item_id', '=', 'stock_entry_items.id')
            ->select(
                'sales_order_items.art_no',
                'sales_order_items.sku',
                'sales_order_items.item_name',
                'sales_order_items.category_name',
                'sales_order_items.qty',
                'sales_order_items.size_id',
                'sales_order_items.sleeve',
                'stock_entry_items.size as stock_size',
                'stock_entry_items.sleeve_type as stock_sleeve'
            )
            ->where('sales_order_items.sale_order_id', $soId)
            ->whereNull('sales_order_items.deleted_at')
            ->get();

        // Fetch active job card cuttings for art numbers in this SO
        $allArtNos = [];
        foreach ($items as $it) {
            if (!empty($it->art_no)) {
                $trimmedArt = trim($it->art_no);
                $allArtNos[] = $trimmedArt;
                $norm = strtoupper(preg_replace('/\s+/', '', $trimmedArt));
                $allArtNos[] = $norm;
                foreach (['-HS', '-FS', '-H/S', '-F/S', '-HALF', '-FULL'] as $sfx) {
                    $cleanSfx = str_replace(['/', '-'], '', $sfx);
                    if (str_ends_with($norm, $cleanSfx)) {
                        $allArtNos[] = substr($norm, 0, -strlen($cleanSfx));
                        break;
                    }
                }
                if (str_contains($trimmedArt, '-')) {
                    $parts = explode('-', $trimmedArt);
                    $allArtNos[] = trim($parts[0]);
                }
            }
        }
        $allArtNos = array_values(array_unique(array_filter($allArtNos)));

        $cuttingMap = [];
        if (!empty($allArtNos)) {
            $activeJcs = DB::table('job_card_entries as jce')
                ->join('job_card_fabric_details as jcfd', 'jce.id', '=', 'jcfd.job_card_entry_id')
                ->leftJoin('service_providers as sp', 'jce.service_provider_id', '=', 'sp.id')
                ->where(function($q) use ($allArtNos) {
                    $q->whereIn('jcfd.art_no', $allArtNos)
                      ->orWhereIn('jcfd.fg_art_no', $allArtNos);
                })
                ->whereNull('jce.deleted_at')
                ->whereNull('jcfd.deleted_at')
                ->whereNotIn('jce.status', ['Completed', 'Cancel', 'Cancelled'])
                ->select(
                    'jce.id',
                    'jce.job_card_no',
                    'jce.status as jc_status',
                    'jcfd.art_no',
                    'jcfd.fg_art_no',
                    'sp.name as unit_name',
                    'sp.code as unit_code'
                )
                ->distinct()
                ->get();

            $jcIds = $activeJcs->pluck('id')->unique()->toArray();

            $schedulesByJc = DB::table('process_schedules')
                ->whereIn('job_card_entry_id', $jcIds)
                ->whereNull('deleted_at')
                ->orderBy('operation_stage_id', 'asc')
                ->get()
                ->groupBy('job_card_entry_id');

            $tasksByJc = DB::table('tasks')
                ->whereIn('job_card_entry_id', $jcIds)
                ->whereNull('deleted_at')
                ->get()
                ->groupBy('job_card_entry_id');

            foreach ($activeJcs as $jc) {
                $matchedArts = array_filter([$jc->art_no, $jc->fg_art_no]);
                $schedules = $schedulesByJc->get($jc->id, collect());
                $currentStage = 'CUTTING';

                if ($schedules->isNotEmpty()) {
                    $tasks = $tasksByJc->get($jc->id, collect());
                    $isAllDone = true;
                    foreach ($schedules as $sched) {
                        $schedTasks = $tasks->where('stage_id', $sched->id);
                        $isDone = false;
                        if (strtolower(trim($sched->status ?? '')) === 'completed') {
                            $isDone = true;
                        } elseif ($schedTasks->isNotEmpty() && $schedTasks->every(function($t) {
                            return strtolower(trim($t->status ?? '')) === 'completed';
                        })) {
                            $isDone = true;
                        }
                        if (!$isDone) {
                            $currentStage = strtoupper(trim($sched->stage ?? ''));
                            $isAllDone = false;
                            break;
                        }
                    }
                    if ($isAllDone) {
                        $currentStage = 'COMPLETED';
                    }
                }

                if ($currentStage === 'COMPLETED' || in_array(strtolower(trim($jc->jc_status ?? '')), ['completed', 'production completed', 'cancel', 'cancelled'])) {
                    continue;
                }

                $unitDisplay = !empty($jc->unit_name) ? $jc->unit_name : (!empty($jc->unit_code) ? $jc->unit_code : '-');

                foreach ($matchedArts as $aNo) {
                    $normArt = strtoupper(preg_replace('/\s+/', '', $aNo));
                    if (!isset($cuttingMap[$normArt])) {
                        $cuttingMap[$normArt] = [];
                    }
                    $exists = false;
                    foreach ($cuttingMap[$normArt] as $existing) {
                        if ($existing['id'] == $jc->id) {
                            $exists = true;
                            break;
                        }
                    }
                    if (!$exists) {
                        $cuttingMap[$normArt][] = [
                            'id'          => $jc->id,
                            'job_card_no' => $jc->job_card_no,
                            'unit'        => $unitDisplay,
                            'stage'       => $currentStage,
                        ];
                    }
                }
            }
        }

        $invoicedArtNos = DB::table('sales_invoice_items')
            ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
            ->where('sales_invoices.so_id', $soId)
            ->whereNull('sales_invoices.deleted_at')
            ->whereNull('sales_invoice_items.deleted_at')
            ->select(
                DB::raw('COALESCE(sales_invoice_items.art_no, "") as art_no'),
                DB::raw('SUM(sales_invoice_items.quantity) as inv_qty')
            )
            ->groupBy('art_no')
            ->pluck('inv_qty', 'art_no');

        $artNoRemaining = $invoicedArtNos ? $invoicedArtNos->toArray() : [];
        $artNosData = [];
        $sno = 1;
        foreach ($items as $item) {
            $artNo = $item->art_no;
            $ordQty = floatval($item->qty ?? 0);
            $availInv = floatval($artNoRemaining[$artNo] ?? 0);
            $alloc = min($ordQty, $availInv);
            $artNoRemaining[$artNo] = max(0, $availInv - $alloc);
            $pendingQty = max(0, $ordQty - $alloc);

            if ($pendingQty <= 0) {
                continue;
            }

            if ($isCancelled) {
                $status = '<span class="badge bg-secondary text-white">Cancelled</span>';
            } elseif ($alloc > 0) {
                $status = '<span class="badge bg-warning text-dark">Partial</span>';
            } else {
                $status = '<span class="badge bg-danger">Pending</span>';
            }

            $rawSleeve = $item->sleeve ?: $item->stock_sleeve;
            if (!empty($rawSleeve) && is_string($rawSleeve) && str_starts_with(trim($rawSleeve), '[')) {
                $decoded = json_decode($rawSleeve, true);
                if (is_array($decoded) && !empty($decoded)) {
                    $rawSleeve = $decoded[0];
                }
            }
            $sleeveUpper = strtoupper(trim((string)$rawSleeve));
            if ($sleeveUpper === 'FS' || $sleeveUpper === 'F/S' || $sleeveUpper === 'FULL' || $sleeveUpper === 'FULL SLEEVE') {
                $sleeveFormatted = 'Full';
                $sleeveBadge = '<span class="badge bg-label-success fw-semibold">Full</span>';
            } elseif ($sleeveUpper === 'HS' || $sleeveUpper === 'H/S' || $sleeveUpper === 'HALF' || $sleeveUpper === 'HALF SLEEVE') {
                $sleeveFormatted = 'Half';
                $sleeveBadge = '<span class="badge bg-label-warning fw-semibold">Half</span>';
            } else {
                $sleeveFormatted = $rawSleeve ? htmlspecialchars($rawSleeve) : '-';
                $sleeveBadge = '<span class="badge bg-label-secondary fw-semibold">' . $sleeveFormatted . '</span>';
            }

            $sizeVal = $item->size_id ?: ($item->stock_size ?: '-');

            $formattedCategory = null;
            if (!empty($item->category_name)) {
                $catStr = str_replace([' ', '_'], '-', trim($item->category_name));
                $parts = array_filter(explode('-', $catStr));
                $formattedParts = array_map(function($p) {
                    $pUpper = strtoupper($p);
                    if ($pUpper === 'FS' || $pUpper === 'F/S') return 'F/S';
                    if ($pUpper === 'HS' || $pUpper === 'H/S') return 'H/S';
                    return ucfirst(strtolower($p));
                }, $parts);
                $formattedCategory = implode('-', $formattedParts);
            }

            $itemNameDisplay = $formattedCategory ? htmlspecialchars($formattedCategory) : htmlspecialchars($item->item_name ?: ($item->sku ?: '-'));

            // Match active cuttings for this art number
            $itemArt = strtoupper(preg_replace('/\s+/', '', $artNo ?? ''));
            $baseArt = $itemArt;
            foreach (['-HS', '-FS', '-H/S', '-F/S', '-HALF', '-FULL'] as $sfx) {
                $cleanSfx = str_replace(['/', '-'], '', $sfx);
                if (str_ends_with($itemArt, $cleanSfx)) {
                    $baseArt = substr($itemArt, 0, -strlen($cleanSfx));
                    break;
                }
            }
            if ($baseArt === $itemArt && str_contains($artNo ?? '', '-')) {
                $baseArt = strtoupper(preg_replace('/\s+/', '', explode('-', $artNo)[0]));
            }

            $cuttings = $cuttingMap[$itemArt] ?? ($cuttingMap[$baseArt] ?? []);

            if (!empty($cuttings)) {
                $cutLines = [];
                $unitLines = [];
                $stageLines = [];

                $maxShow = 3;
                $sliceCuttings = array_slice($cuttings, 0, $maxShow);
                $remainingCount = count($cuttings) - $maxShow;
                $rowUniqueId = 'opt_cut_' . $soId . '_' . $sno . '_' . substr(md5($itemArt . ($sizeVal ?? '')), 0, 6);

                foreach ($sliceCuttings as $c) {
                    $cutLines[] = '<div class="text-nowrap fw-bold text-primary mb-1">' . htmlspecialchars($c['job_card_no']) . '</div>';
                    $unitLines[] = '<div class="text-nowrap fw-semibold text-dark mb-1">' . htmlspecialchars($c['unit']) . '</div>';

                    $stg = $c['stage'];
                    $badgeClass = 'bg-label-primary';
                    if (str_contains($stg, 'STITCHING')) {
                        $badgeClass = 'bg-label-warning text-dark';
                    } elseif (str_contains($stg, 'KAJA') || str_contains($stg, 'BUTTON')) {
                        $badgeClass = 'bg-label-info';
                    } elseif (str_contains($stg, 'TRIMMING') || str_contains($stg, 'CHECKING')) {
                        $badgeClass = 'bg-label-dark';
                    } elseif (str_contains($stg, 'IRONING') || str_contains($stg, 'PACKING') || str_contains($stg, 'COMPLETED')) {
                        $badgeClass = 'bg-label-success';
                    }

                    $stageLines[] = '<div class="text-nowrap mb-1"><span class="badge ' . $badgeClass . '">' . htmlspecialchars($stg) . '</span></div>';
                }

                if ($remainingCount > 0) {
                    $extraCutLines = [];
                    $extraUnitLines = [];
                    $extraStageLines = [];

                    foreach (array_slice($cuttings, $maxShow) as $remC) {
                        $extraCutLines[] = '<div class="text-nowrap fw-bold text-primary mb-1">' . htmlspecialchars($remC['job_card_no']) . '</div>';
                        $extraUnitLines[] = '<div class="text-nowrap fw-semibold text-dark mb-1">' . htmlspecialchars($remC['unit']) . '</div>';

                        $remStg = $remC['stage'];
                        $remBadgeClass = 'bg-label-primary';
                        if (str_contains($remStg, 'STITCHING')) {
                            $remBadgeClass = 'bg-label-warning text-dark';
                        } elseif (str_contains($remStg, 'KAJA') || str_contains($remStg, 'BUTTON')) {
                            $remBadgeClass = 'bg-label-info';
                        } elseif (str_contains($remStg, 'TRIMMING') || str_contains($remStg, 'CHECKING')) {
                            $remBadgeClass = 'bg-label-dark';
                        } elseif (str_contains($remStg, 'IRONING') || str_contains($remStg, 'PACKING') || str_contains($remStg, 'COMPLETED')) {
                            $remBadgeClass = 'bg-label-success';
                        }

                        $extraStageLines[] = '<div class="text-nowrap mb-1"><span class="badge ' . $remBadgeClass . '">' . htmlspecialchars($remStg) . '</span></div>';
                    }

                    $cutLines[] = '<div class="extra-cuttings extra-cut-' . $rowUniqueId . '" style="display: none;">' . implode('', $extraCutLines) . '</div>';
                    $unitLines[] = '<div class="extra-cuttings extra-cut-' . $rowUniqueId . '" style="display: none;">' . implode('', $extraUnitLines) . '</div>';
                    $stageLines[] = '<div class="extra-cuttings extra-cut-' . $rowUniqueId . '" style="display: none;">' . implode('', $extraStageLines) . '</div>';

                    $cutLines[] = '<a href="javascript:void(0)" class="toggle-cut-btn badge bg-label-info text-primary fw-bold text-decoration-none d-inline-block mt-1" onclick="toggleCuttingExpansion(\'' . $rowUniqueId . '\', this, ' . $remainingCount . ')">+ ' . $remainingCount . ' more <i class="ri-arrow-down-s-line"></i></a>';
                    $unitLines[] = '<div class="toggle-cut-spacer-' . $rowUniqueId . '" style="height: 22px;">&nbsp;</div>';
                    $stageLines[] = '<div class="toggle-cut-spacer-' . $rowUniqueId . '" style="height: 22px;">&nbsp;</div>';
                }

                $cuttingNoHtml = implode('', $cutLines);
                $unitHtml = implode('', $unitLines);
                $stageStatusHtml = implode('', $stageLines);
            } else {
                $cuttingNoHtml = '<span class="text-muted">-</span>';
                $unitHtml = '<span class="text-muted">-</span>';
                $stageStatusHtml = '<span class="badge bg-label-secondary">Not in Production</span>';
            }

            $artNosData[] = [
                'sno' => $sno++,
                'art_no' => '<span class="fw-bold text-dark">' . htmlspecialchars($artNo ?: '-') . '</span>',
                'item_name' => $itemNameDisplay,
                'sleeve' => $sleeveBadge,
                'size' => '<span class="badge bg-label-secondary">' . htmlspecialchars($sizeVal) . '</span>',
                'ordered_qty' => number_format($ordQty, 0),
                'invoiced_qty' => number_format($alloc, 0),
                'pending_qty' => number_format($pendingQty, 0),
                'status' => $status,
                'cutting_no' => $cuttingNoHtml,
                'unit' => $unitHtml,
                'stage_status' => $stageStatusHtml,
            ];
        }

        $start = intval($request->start ?? 0);
        $length = intval($request->length ?? 10);
        $draw = intval($request->draw ?? 1);

        $recordsTotal = count($artNosData);
        $searchValue = $request->input('search.value');
        if (!empty($searchValue)) {
            $searchValueLower = strtolower($searchValue);
            $artNosData = array_values(array_filter($artNosData, function($row) use ($searchValueLower) {
                return (
                    str_contains(strtolower(strip_tags($row['art_no'])), $searchValueLower) ||
                    str_contains(strtolower(strip_tags($row['item_name'])), $searchValueLower) ||
                    str_contains(strtolower(strip_tags($row['sleeve'])), $searchValueLower) ||
                    str_contains(strtolower(strip_tags($row['size'])), $searchValueLower) ||
                    str_contains(strtolower(strip_tags($row['cutting_no'] ?? '')), $searchValueLower) ||
                    str_contains(strtolower(strip_tags($row['unit'] ?? '')), $searchValueLower) ||
                    str_contains(strtolower(strip_tags($row['stage_status'] ?? '')), $searchValueLower)
                );
            }));
        }

        $recordsFiltered = count($artNosData);

        $totOrdAll = 0;
        $totInvAll = 0;
        $totPendAll = 0;
        foreach ($artNosData as $r) {
            $totOrdAll += floatval(str_replace(',', '', $r['ordered_qty'] ?? 0));
            $totInvAll += floatval(str_replace(',', '', $r['invoiced_qty'] ?? 0));
            $totPendAll += floatval(str_replace(',', '', $r['pending_qty'] ?? 0));
        }

        $pagedData = $length > 0 ? array_slice($artNosData, $start, $length) : $artNosData;

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'status' => true,
            'data' => $pagedData,
            'items' => $pagedData,
            'totals' => [
                'ordered_qty' => number_format($totOrdAll, 0),
                'invoiced_qty' => number_format($totInvAll, 0),
                'pending_qty' => number_format($totPendAll, 0),
            ]
        ]);
    }

    public function getBrandwiseCompletionArtNos(Request $request)
    {
        return $this->getOrderProcessingTimeArtNos($request);
    }

    protected function resolveBrandFromOrderItem($item, $allBrands)
    {
        if (!empty($item->stock_brand_name)) {
            return ['name' => trim($item->stock_brand_name), 'id' => $item->stock_brand_id ?? null];
        }
        if (!empty($item->cat_brand_name)) {
            return ['name' => trim($item->cat_brand_name), 'id' => null];
        }

        $artNo = trim($item->art_no ?? '');
        $sku = trim($item->sku ?? '');
        $itemName = trim($item->item_name ?? '');
        $catName = trim($item->category_name ?? '');
        $catPath = trim($item->categories_path_val ?? '');

        if (stripos($artNo, 'BC') === 0 || stripos($sku, 'BC') === 0 || stripos($itemName, 'BC-') === 0 || stripos($catName, 'BC-') === 0) {
            $cbc = $allBrands->firstWhere('code', 'CBC');
            if ($cbc) {
                return ['name' => $cbc->brand_name, 'id' => $cbc->id];
            }
        }

        foreach ($allBrands as $b) {
            $bCode = trim($b->code ?? '');
            $bName = trim($b->brand_name ?? '');

            if (empty($bCode) && empty($bName)) {
                continue;
            }

            if ($bCode) {
                if (($artNo && (stripos($artNo, $bCode) === 0 || stripos($artNo, $bCode . '-') === 0)) ||
                    ($sku && (stripos($sku, $bCode) === 0 || stripos($sku, $bCode . '-') === 0)) ||
                    ($itemName && (stripos($itemName, $bCode) === 0 || stripos($itemName, $bCode . '-') === 0 || stripos($itemName, $bCode . ' ') === 0)) ||
                    ($catName && (stripos($catName, $bCode) === 0 || stripos($catName, $bCode . '-') === 0 || stripos($catName, $bCode . ' ') === 0)) ||
                    ($catPath && (stripos($catPath, $bCode) === 0 || stripos($catPath, $bCode . '-') === 0))) {
                    return ['name' => $b->brand_name, 'id' => $b->id];
                }
            }

            if ($bName) {
                if (($artNo && stripos($artNo, $bName) !== false) ||
                    ($sku && stripos($sku, $bName) !== false) ||
                    ($itemName && stripos($itemName, $bName) !== false) ||
                    ($catName && stripos($catName, $bName) !== false) ||
                    ($catPath && stripos($catPath, $bName) !== false)) {
                    return ['name' => $b->brand_name, 'id' => $b->id];
                }
            }
        }

        return null;
    }

    protected function buildArtNoBrandMap($orderItems, $allBrands)
    {
        $map = []; 
        $artNoMap = [];

        foreach ($orderItems as $item) {
            if (!empty($item->stock_brand_name)) {
                $artNoMap[spl_object_id($item)] = ['name' => trim($item->stock_brand_name), 'id' => $item->stock_brand_id ?? null];
                continue;
            }
            if (!empty($item->cat_brand_name)) {
                $artNoMap[spl_object_id($item)] = ['name' => trim($item->cat_brand_name), 'id' => null];
                continue;
            }

            $cacheKey = ($item->art_no ?? '') . '|||' . ($item->sku ?? '') . '|||' . ($item->item_name ?? '') . '|||' . ($item->category_name ?? '');
            if (!array_key_exists($cacheKey, $map)) {
                $map[$cacheKey] = $this->resolveBrandFromOrderItem($item, $allBrands);
            }
            $artNoMap[spl_object_id($item)] = $map[$cacheKey];
        }

        return $artNoMap;
    }

    public function getBrandwiseLostSalesOrders(Request $request)
    {
        $draw = intval($request->draw);
        $start = intval($request->start);
        $rawLen = intval($request->length); $length = ($rawLen > 0 || $rawLen === -1) ? $rawLen : 10;
        $search = trim(is_array($request->search) ? ($request->search['value'] ?? '') : (string)($request->search ?? ''));

        $brandName = $request->brand_name;
        $storeId = $request->store_id;
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : '2026-04-01';
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : date('Y-m-d');

        $allBrands = Brand::where('status', 'Active')->orderByRaw('LENGTH(code) DESC')->orderByRaw('LENGTH(brand_name) DESC')->get();

        $orderQuery = DB::table('sales_order_items')
            ->join('sales_orders', 'sales_order_items.sale_order_id', '=', 'sales_orders.id')
            ->leftJoin('customers', 'sales_orders.customer_id', '=', 'customers.id')
            ->leftJoin('stock_entry_items', 'sales_order_items.stock_entry_item_id', '=', 'stock_entry_items.id')
            ->leftJoin('brands as b_stock', 'stock_entry_items.brand_id', '=', 'b_stock.id')
            ->leftJoin('brand_categories', 'sales_order_items.brand_cat_id', '=', 'brand_categories.id')
            ->select(
                'sales_orders.id as so_id',
                'sales_orders.so_no',
                'sales_orders.orderaxe_id',
                'sales_orders.orderaxe_ref_id',
                'sales_orders.order_no',
                'sales_orders.so_date',
                'sales_orders.reason_for_delay',
                'sales_orders.internal_remarks',
                'customers.name as customer_name',
                'sales_order_items.art_no',
                'sales_order_items.sku',
                'sales_order_items.item_name',
                'sales_order_items.category_name',
                'sales_order_items.categories_path_val',
                'sales_order_items.qty',
                'sales_order_items.amount',
                'b_stock.brand_name as stock_brand_name',
                'brand_categories.name as cat_brand_name'
            )
            ->whereNull('sales_orders.deleted_at')
            ->whereNull('sales_order_items.deleted_at')
            ->where(function($q) {
                $q->whereNull('sales_orders.status')
                  ->orWhereNotIn(DB::raw('LOWER(sales_orders.status)'), ['cancelled', 'cancel', 'dispatched', 'despatched']);
            });

        if ($fromDate) {
            $orderQuery->where('sales_orders.so_date', '>=', $fromDate);
        }
        if ($toDate) {
            $orderQuery->where('sales_orders.so_date', '<=', $toDate);
        }
        if ($storeId) {
            $orderQuery->where('sales_orders.store_id', $storeId);
        }
        if ($search) {
            $orderQuery->where(function($q) use ($search) {
                $q->where('sales_orders.so_no', 'like', "%{$search}%")
                  ->orWhere('sales_orders.order_no', 'like', "%{$search}%")
                  ->orWhere('sales_orders.orderaxe_ref_id', 'like', "%{$search}%")
                  ->orWhere('customers.name', 'like', "%{$search}%")
                  ->orWhere('sales_order_items.art_no', 'like', "%{$search}%");
            });
        }

        if ($brandName) {
            $targetBrand = $allBrands->first(function($b) use ($brandName) {
                return strtolower(trim($b->brand_name)) === strtolower(trim($brandName));
            });
            $bCode = $targetBrand ? trim($targetBrand->code) : '';

            if ($targetBrand) {
                $orderQuery->where(function($q) use ($targetBrand, $bCode, $brandName) {
                    $q->where('stock_entry_items.brand_id', $targetBrand->id)
                      ->orWhere('brand_categories.name', $brandName);
                    if (!empty($bCode)) {
                        $q->orWhere('sales_order_items.art_no', 'like', $bCode . '%')
                          ->orWhere('sales_order_items.sku', 'like', $bCode . '%')
                          ->orWhere('sales_order_items.item_name', 'like', $bCode . '%')
                          ->orWhere('sales_order_items.category_name', 'like', $bCode . '%')
                          ->orWhere('sales_order_items.categories_path_val', 'like', $bCode . '%');
                    }
                    $q->orWhere('sales_order_items.item_name', 'like', '%' . $brandName . '%')
                      ->orWhere('sales_order_items.art_no', 'like', '%' . $brandName . '%');
                });
            }
        }

        $orderItems = $orderQuery->get();

        // Pre-build brand map — resolve each unique art_no combo only once
        $brandMap = $this->buildArtNoBrandMap($orderItems, $allBrands);

        $soMap = [];
        $matchedSoIds = [];

        foreach ($orderItems as $item) {
            $resolved = $brandMap[spl_object_id($item)] ?? null;

            if (!$resolved || empty($resolved['name']) || strtolower($resolved['name']) === 'uncategorized') {
                continue;
            }

            $resolvedBrand = $resolved['name'];

            if ($brandName && strtolower($resolvedBrand) !== strtolower($brandName)) {
                continue;
            }

            $soId    = $item->so_id;
            $artNo   = trim($item->art_no ?? '');
            $ordQ    = floatval($item->qty ?? 0);
            $ordAmt  = floatval($item->amount ?? 0);
            $normArtNo = strtoupper(preg_replace('/\s+/', '', $artNo));

            if (!isset($soMap[$soId])) {
                $matchedSoIds[] = $soId;
                $reasonText = !empty($item->reason_for_delay) ? trim($item->reason_for_delay) : '-';
                $orderaxeOrderNo = !empty($item->order_no) ? trim($item->order_no) : (!empty($item->orderaxe_ref_id) ? trim($item->orderaxe_ref_id) : '-');
                $soMap[$soId] = [
                    'so_id'             => $soId,
                    'so_no'             => $item->so_no,
                    'orderaxe_order_no' => $orderaxeOrderNo,
                    'orderaxe_ref_id'   => $item->orderaxe_ref_id ?? $item->order_no,
                    'is_orderaxe'       => !empty($item->orderaxe_id) || !empty($item->orderaxe_ref_id) || !empty($item->order_no),
                    'customer'          => $item->customer_name ?? '-',
                    'so_date'           => date('d M Y', strtotime($item->so_date)),
                    'reason'            => $reasonText,
                    'ordered_qty'       => 0,
                    'ordered_value'     => 0,
                    'so_art_nos'        => [],   
                    'art_rates'         => [],  
                ];
            }

            $soMap[$soId]['ordered_qty']   += $ordQ;
            $soMap[$soId]['ordered_value'] += $ordAmt;

            if (!empty($normArtNo)) {
                $soMap[$soId]['so_art_nos'][$normArtNo] = ($soMap[$soId]['so_art_nos'][$normArtNo] ?? 0) + $ordQ;
                if ($ordQ > 0) {
                    $soMap[$soId]['art_rates'][$normArtNo] = $ordAmt / $ordQ;
                }
            }
        }

        $invoicedArtNosMap = [];
        if (!empty($matchedSoIds)) {
            $invoices = DB::table('sales_invoice_items')
                ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                ->whereIn('sales_invoices.so_id', array_unique($matchedSoIds))
                ->whereNull('sales_invoices.deleted_at')
                ->whereNull('sales_invoice_items.deleted_at')
                ->select(
                    'sales_invoices.so_id',
                    DB::raw('COALESCE(sales_invoice_items.art_no, "") as art_no'),
                    DB::raw('SUM(sales_invoice_items.quantity) as invoiced_qty')
                )
                ->groupBy('sales_invoices.so_id', 'art_no')
                ->get();

            foreach ($invoices as $inv) {
                $normalizedArtNo = strtoupper(preg_replace('/\s+/', '', trim($inv->art_no)));
                $invoicedArtNosMap[$inv->so_id][$normalizedArtNo] = ($invoicedArtNosMap[$inv->so_id][$normalizedArtNo] ?? 0) + floatval($inv->invoiced_qty ?? 0);
            }
        }

        $allOrders = [];
        $orderSno = 1;
        $totOrdAll     = 0;
        $totInvAll     = 0;
        $totOpenOrdAll = 0;
        $totQtyAll     = 0;
        $totLostQtyAll = 0;
        $totLostValAll = 0;

        foreach ($soMap as $soId => $data) {
            $soInvQty  = 0;
            $lostValue = 0;
            $soArtNos  = $data['so_art_nos'];   
            $artRates  = $data['art_rates'];

            foreach ($soArtNos as $normArt => $ordQ) {
                $invQ = floatval($invoicedArtNosMap[$soId][$normArt] ?? 0);
                $effectiveInvQ = min($ordQ, $invQ);
                $soInvQty += $effectiveInvQ;

                $itemPending = max(0, $ordQ - $invQ);
                $rate = $artRates[$normArt] ?? 0;
                $lostValue += ($itemPending * $rate);
            }

            $openOrderQty = 0;
            if (!empty($invoicedArtNosMap[$soId])) {
                foreach ($invoicedArtNosMap[$soId] as $invNormArtNo => $invQ) {
                    if (!isset($soArtNos[$invNormArtNo])) {
                        $openOrderQty += $invQ;
                    } elseif ($invQ > $soArtNos[$invNormArtNo]) {
                        $openOrderQty += ($invQ - $soArtNos[$invNormArtNo]);
                    }
                }
            }

            $totalOrdQty = $data['ordered_qty'];
            $pendingQty  = max(0, $totalOrdQty - $soInvQty);

            if ($pendingQty <= 0) {
                continue;
            }

            $totalInvoicedQty = $soInvQty + $openOrderQty;

            $totOrdAll     += $totalOrdQty;
            $totInvAll     += $soInvQty;
            $totOpenOrdAll += $openOrderQty;
            $totQtyAll     += $totalInvoicedQty;
            $totLostQtyAll += $pendingQty;
            $totLostValAll += $lostValue;

            $soNoHtml = '<a href="' . url('sales_orders/view/' . $soId) . '" target="_blank" class="fw-bold text-primary">' . htmlspecialchars($data['so_no']) . '</a>';
            if ($data['is_orderaxe']) {
                $orderaxeText = ($data['orderaxe_order_no'] !== '-') ? htmlspecialchars($data['orderaxe_order_no']) : '';
                $soNoHtml .= '<div class="d-flex align-items-center mt-1">' . ($orderaxeText ? '<span class="text-secondary fw-semibold small ms-1">' . $orderaxeText . '</span>' : '') . '</div>';
            }

            $orderaxeNoHtml = $data['orderaxe_order_no'] !== '-'
                ? '<span class="fw-semibold text-dark">' . htmlspecialchars($data['orderaxe_order_no']) . '</span>'
                : '<span class="text-muted">-</span>';

            $reasonHtml = $data['reason'] !== '-' ? htmlspecialchars($data['reason']) : '<span class="text-muted">-</span>';

            $allOrders[] = [
                'sno' => $orderSno++,
                'so_id' => $soId,
                'so_no_plain' => $data['so_no'],
                'so_no' => $soNoHtml,
                'orderaxe_order_no' => $orderaxeNoHtml,
                'customer' => htmlspecialchars($data['customer']),
                'so_date' => $data['so_date'],
                'ordered_qty' => number_format($totalOrdQty, 0),
                'invoiced_qty' => '<span class="text-primary fw-bold">' . number_format($soInvQty, 0) . '</span>',
                'open_order_qty' => $openOrderQty > 0
                    ? '<span class="text-info fw-bold">' . number_format($openOrderQty, 0) . '</span>'
                    : '<span class="text-muted">0</span>',
                'total_qty' => '<span class="text-dark fw-bold">' . number_format($totalInvoicedQty, 0) . '</span>',
                'lost_qty' => '<span class="text-danger fw-bold">' . number_format($pendingQty, 0) . '</span>',
                'lost_value' => '<span class="text-danger fw-bold">₹' . number_format($lostValue, 2) . '</span>',
                'reason' => $reasonHtml,
            ];
        }

        $recordsTotal = count($allOrders);
        $recordsFiltered = $recordsTotal;

        $pagedOrders = $length != -1 ? array_slice($allOrders, $start, $length) : $allOrders;

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $pagedOrders,
            'totals' => [
                'ordered_qty'    => $totOrdAll,
                'invoiced_qty'   => $totInvAll,
                'open_order_qty' => $totOpenOrdAll,
                'total_qty'      => $totQtyAll,
                'lost_qty'       => $totLostQtyAll,
                'lost_value'     => $totLostValAll,
            ],
        ]);
    }

    public function getLostItemsDetail(Request $request, $so_id = null)
    {
        $soId = $so_id ?: $request->so_id;
        $so = DB::table('sales_orders')
            ->leftJoin('customers', 'sales_orders.customer_id', '=', 'customers.id')
            ->where('sales_orders.id', $soId)
            ->whereNull('sales_orders.deleted_at')
            ->first([
                'sales_orders.id',
                'sales_orders.so_no',
                'sales_orders.so_date',
                'customers.name as customer_name'
            ]);

        if (!$so) {
            return response()->json([
                'draw' => intval($request->draw ?? 1),
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'status' => false,
                'message' => 'Sales Order not found'
            ], 404);
        }

        $brandName = $request->brand_name;
        $allBrands = \App\Models\Brand::where('status', 'Active')->orderByRaw('LENGTH(code) DESC')->orderByRaw('LENGTH(brand_name) DESC')->get();

        $soItems = DB::table('sales_order_items')
            ->leftJoin('stock_entry_items', 'sales_order_items.stock_entry_item_id', '=', 'stock_entry_items.id')
            ->leftJoin('brands as b_stock', 'stock_entry_items.brand_id', '=', 'b_stock.id')
            ->leftJoin('brand_categories', 'sales_order_items.brand_cat_id', '=', 'brand_categories.id')
            ->leftJoin('colors', 'sales_order_items.color_id', '=', 'colors.id')
            ->where('sales_order_items.sale_order_id', $soId)
            ->whereNull('sales_order_items.deleted_at')
            ->select(
                'sales_order_items.art_no',
                'sales_order_items.item_name',
                'sales_order_items.sku',
                'sales_order_items.sleeve',
                'sales_order_items.qty',
                'sales_order_items.api_color',
                'sales_order_items.size_id',
                'sales_order_items.category_name',
                'sales_order_items.categories_path_val',
                'colors.color_name',
                'stock_entry_items.size as stock_size',
                'stock_entry_items.sleeve_type as stock_sleeve',
                'stock_entry_items.barcode',
                'b_stock.brand_name as stock_brand_name',
                'brand_categories.name as cat_brand_name'
            )
            ->get();

        if (!empty($brandName)) {
            $brandMap = $this->buildArtNoBrandMap($soItems, $allBrands);
            $soItems = $soItems->filter(function($item) use ($brandMap, $brandName) {
                $resolved = $brandMap[spl_object_id($item)] ?? null;
                return $resolved && strtolower(trim($resolved['name'])) === strtolower(trim($brandName));
            })->values();
        }

        $soArtNos = [];
        foreach ($soItems as $item) {
            $norm = strtoupper(preg_replace('/\s+/', '', trim($item->art_no ?? '')));
            if (!empty($norm)) {
                $soArtNos[$norm] = ($soArtNos[$norm] ?? 0) + floatval($item->qty);
            }
        }

        $invRows = DB::table('sales_invoice_items')
            ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
            ->where('sales_invoices.so_id', $soId)
            ->whereNull('sales_invoices.deleted_at')
            ->whereNull('sales_invoice_items.deleted_at')
            ->select(
                'sales_invoice_items.sku',
                'sales_invoice_items.art_no',
                'sales_invoice_items.quantity'
            )
            ->get();

        $invSkuPool = [];
        $invArtNoTotals = [];

        foreach ($invRows as $row) {
            $sku = trim($row->sku ?? '');
            $q = floatval($row->quantity ?? 0);
            if (!empty($sku)) {
                $invSkuPool[$sku] = ($invSkuPool[$sku] ?? 0) + $q;
            }
            $norm = strtoupper(preg_replace('/\s+/', '', trim($row->art_no ?? '')));
            if (!empty($norm)) {
                $invArtNoTotals[$norm] = ($invArtNoTotals[$norm] ?? 0) + $q;
            }
        }

        // Pass 1: Match by exact SKU / barcode first across all SO items
        $soRemMap = [];
        $consumedFromArt = [];

        foreach ($soItems as $idx => $item) {
            $sku = trim($item->barcode ?: ($item->sku ?: ''));
            $norm = strtoupper(preg_replace('/\s+/', '', trim($item->art_no ?? '')));
            $soQ = floatval($item->qty ?? 0);

            $usedSku = 0;
            if (!empty($sku) && isset($invSkuPool[$sku]) && $invSkuPool[$sku] > 0) {
                $usedSku = min($soQ, $invSkuPool[$sku]);
                $invSkuPool[$sku] -= $usedSku;
                if (!empty($norm)) {
                    $consumedFromArt[$norm] = ($consumedFromArt[$norm] ?? 0) + $usedSku;
                }
            }

            $soRemMap[$idx] = [
                'item' => $item,
                'norm' => $norm,
                'remQ' => $soQ - $usedSku,
            ];
        }

        $unallocatedArtPool = [];
        foreach ($invArtNoTotals as $norm => $totInv) {
            $matched = $consumedFromArt[$norm] ?? 0;
            $unallocatedArtPool[$norm] = max(0, $totInv - $matched);
        }

        $lostItems = [];
        $itemSno = 1;
        $totalLostQty = 0;

        foreach ($soRemMap as $idx => $entry) {
            $remQ = $entry['remQ'];
            $norm = $entry['norm'];
            $item = $entry['item'];

            if ($remQ > 0 && !empty($norm) && isset($unallocatedArtPool[$norm]) && $unallocatedArtPool[$norm] > 0) {
                $usedArt = min($remQ, $unallocatedArtPool[$norm]);
                $unallocatedArtPool[$norm] -= $usedArt;
                $remQ -= $usedArt;
            }

            if ($remQ > 0) {
                $row = $this->buildLostItemRow($item, $remQ, $itemSno++);
                $lostItems[] = $row;
                $totalLostQty += $remQ;
            }
        }

        $search = trim(is_array($request->search) ? ($request->search['value'] ?? '') : (string)($request->search ?? ''));
        $filteredItems = $lostItems;
        if (!empty($search)) {
            $searchLower = strtolower($search);
            $filteredItems = array_values(array_filter($lostItems, function($it) use ($searchLower) {
                return (str_contains(strtolower($it['art_no_raw'] ?? ''), $searchLower))
                    || (str_contains(strtolower($it['description'] ?? ''), $searchLower))
                    || (str_contains(strtolower($it['barcode_raw'] ?? ''), $searchLower))
                    || (str_contains(strtolower($it['color'] ?? ''), $searchLower))
                    || (str_contains(strtolower($it['size'] ?? ''), $searchLower))
                    || (str_contains(strtolower($it['sleeve'] ?? ''), $searchLower));
            }));
        }

        $draw = intval($request->draw ?? 1);
        $start = intval($request->start ?? 0);
        $rawLen = intval($request->length ?? 10);
        $length = ($rawLen > 0 || $rawLen === -1) ? $rawLen : 10;
        $pagedItems = $length != -1 ? array_slice($filteredItems, $start, $length) : $filteredItems;

        return response()->json([
            'draw'            => $draw,
            'recordsTotal'    => count($lostItems),
            'recordsFiltered' => count($filteredItems),
            'data'            => $pagedItems,
            'total_lost_qty'  => number_format($totalLostQty, 0),
            'so_no'           => $so->so_no,
            'customer'        => $so->customer_name ?? '-',
            'so_date'         => $so->so_date ? date('d-m-Y', strtotime($so->so_date)) : '-',
            'status'          => true,
            'items'           => $lostItems,
        ]);
    }

    private function buildLostItemRow($item, $qty, $sno = 1)
    {
        $rawSleeve = $item->sleeve ?: ($item->stock_sleeve ?? '');
        if (!empty($rawSleeve) && is_string($rawSleeve) && str_starts_with(trim($rawSleeve), '[')) {
            $decoded = json_decode($rawSleeve, true);
            $rawSleeve = is_array($decoded) && !empty($decoded) ? $decoded[0] : $rawSleeve;
        }
        $sleeveUpper = strtoupper(trim((string)$rawSleeve));
        if ($sleeveUpper === 'FS' || $sleeveUpper === 'F/S' || $sleeveUpper === 'FULL' || $sleeveUpper === 'FULL SLEEVE') {
            $sleeveFormatted = 'Full';
        } elseif ($sleeveUpper === 'HS' || $sleeveUpper === 'H/S' || $sleeveUpper === 'HALF' || $sleeveUpper === 'HALF SLEEVE') {
            $sleeveFormatted = 'Half';
        } else {
            $sleeveFormatted = $rawSleeve ?: '-';
        }

        $color = !empty($item->color_name) ? $item->color_name : (!empty($item->api_color) ? $item->api_color : '-');
        $size = !empty($item->size_id) ? $item->size_id : (!empty($item->stock_size) ? $item->stock_size : '-');
        $barcode = !empty($item->barcode) ? $item->barcode : (!empty($item->sku) ? $item->sku : '-');
        $artNo = !empty($item->art_no) ? $item->art_no : '-';

        $formattedCategory = null;
        if (!empty($item->category_name)) {
            $catStr = str_replace([' ', '_'], '-', trim($item->category_name));
            $parts = array_filter(explode('-', $catStr));
            $formattedParts = array_map(function($p) {
                $pUpper = strtoupper($p);
                if ($pUpper === 'FS' || $pUpper === 'F/S') return 'F/S';
                if ($pUpper === 'HS' || $pUpper === 'H/S') return 'H/S';
                return ucfirst(strtolower($p));
            }, $parts);
            $formattedCategory = implode('-', $formattedParts);
        }
        $desc = $formattedCategory ?: ($item->item_name ?: ($item->sku ?: '-'));

        return [
            'sno'         => $sno,
            'art_no'      => '<span class="fw-bold text-primary">' . htmlspecialchars($artNo) . '</span>',
            'art_no_raw'  => $artNo,
            'description' => htmlspecialchars($desc),
            'barcode'     => '<span class="badge bg-label-secondary font-monospace">' . htmlspecialchars($barcode) . '</span>',
            'barcode_raw' => $barcode,
            'color'       => htmlspecialchars($color),
            'size'        => '<span class="badge bg-label-info">' . htmlspecialchars($size) . '</span>',
            'sleeve'      => '<span class="badge bg-label-secondary">' . htmlspecialchars($sleeveFormatted) . '</span>',
            'qty'         => '<span class="text-danger fw-bold">' . number_format($qty, 0) . '</span>',
            'qty_raw'     => $qty,
        ];
    }

    public function getUrgentOrderDetails($id)
    {

        $so = SalesOrder::with(['customer', 'items.stockEntryItem', 'items.size', 'items.color'])->find($id);

        if (!$so) {
            return response()->json(['status' => false, 'message' => 'Sales Order not found'], 404);
        }

        $dispatchedItemMap = DB::table('sales_invoice_items')->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')->where('sales_invoices.so_id', $id)->whereNull('sales_invoices.deleted_at')->whereNull('sales_invoice_items.deleted_at')->select('sales_invoice_items.art_no', DB::raw('SUM(sales_invoice_items.quantity) as total_dispatched'))->groupBy('sales_invoice_items.art_no')->pluck('total_dispatched', 'art_no');
        $stockMap = DB::table('stock_entry_items')->select('art_no', DB::raw('SUM(qty_in - qty_out) as current_stock'))->where('stock_type', 'finished_goods')->whereNull('deleted_at')->groupBy('art_no')->pluck('current_stock', 'art_no');

        $allBrands = Brand::orderByRaw('LENGTH(code) DESC')->orderByRaw('LENGTH(brand_name) DESC')->get();

        $items = [];
        foreach ($so->items as $item) {
            $artNo = trim($item->art_no ?? '');
            $sku = trim($item->sku ?? '');
            $itemName = trim($item->item_name ?? '');
            $ordered = floatval($item->qty);
            $dispatched = floatval($dispatchedItemMap[$artNo] ?? 0);
            $pending = max(0, $ordered - $dispatched);
            $whStock = floatval($stockMap[$artNo] ?? 0);

            $brandName = '-';
            if ($item->stockEntryItem && $item->stockEntryItem->brand) {
                $brandName = $item->stockEntryItem->brand->brand_name;
            } elseif ($item->brandCategory) {
                $brandName = $item->brandCategory->name;
            } else {
                foreach ($allBrands as $b) {
                    $bCode = trim($b->code);
                    $bName = trim($b->brand_name);
                    if (($bCode && $artNo && stripos($artNo, $bCode) === 0) ||
                        ($bCode && $sku && stripos($sku, $bCode) === 0) ||
                        ($bName && $artNo && stripos($artNo, $bName) !== false) ||
                        ($bName && $sku && stripos($sku, $bName) !== false) ||
                        ($bName && $itemName && stripos($itemName, $bName) !== false)) {
                        $brandName = $b->brand_name;
                        break;
                    }
                }
            }

            $items[] = [
                'art_no' => $artNo ?: '-',
                'item_name' => $item->item_name ?? '-',
                'brand_name' => $brandName,
                'size' => $item->size->size_name ?? ($item->size_id ?? '-'),
                'color' => $item->color->color_name ?? ($item->color_id ?? '-'),
                'ordered_qty' => number_format($ordered, 0),
                'dispatched_qty' => number_format($dispatched, 0),
                'pending_qty' => number_format($pending, 0),
                'wh_stock' => number_format($whStock, 0),
                'stock_status' => $whStock >= $pending ? '<span class="badge bg-label-success">Available</span>' : ($whStock > 0 ? '<span class="badge bg-label-warning">Partial</span>' : '<span class="badge bg-label-danger">Out of Stock</span>')
            ];
        }

        return response()->json([
            'status' => true,
            'so_no' => $so->so_no,
            'orderaxe_ref_id' => $so->orderaxe_ref_id ?? $so->order_no,
            'customer_name' => $so->customer->name ?? '-',
            'so_date' => date('d M Y', strtotime((!empty($so->request_date) && $so->request_date != '0000-00-00') ? $so->request_date : $so->so_date)),
            'delivery_date' => $so->delivery_date ? date('d M Y', strtotime($so->delivery_date)) : '-',
            'status_name' => $so->status,
            'items' => $items
        ]);
    }

    public function getStockInwardSalesDetails(Request $request)
    {
        $draw = intval($request->draw);
        $start = intval($request->start);
        $rawLen = intval($request->length); $length = ($rawLen > 0 || $rawLen === -1) ? $rawLen : 10;
        $search = trim(is_array($request->search) ? ($request->search['value'] ?? '') : (string)($request->search ?? ''));

        $brandId = $request->brand_id;
        $brandName = $request->brand_name;
        $brandCode = null;
        if ($brandId && $search === '') {
            $brandObj = DB::table('brands')->where('id', $brandId)->first();
            if ($brandObj) {
                if (!$brandName) $brandName = $brandObj->brand_name;
                $brandCode = $brandObj->code;
            }
        }
        $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : date('Y-m-d');
        $toDate = $request->to_date ? date('Y-m-d', strtotime($request->to_date)) : date('Y-m-d');
        $storeId = $request->store_id;
        $warehouseId = ($request->warehouse_id && $request->warehouse_id !== 'all') ? $request->warehouse_id : null;
        $storeTypeId = ($request->store_type_id && $request->store_type_id !== 'all') ? (int) $request->store_type_id : null;

        $makeKey = function($artNo, $sleeve, $size) {
            return strtolower(trim($artNo ?? '')) . '_' . strtolower(trim($sleeve ?? '')) . '_' . strtolower(trim($size ?? ''));
        };

        $makeSimpleKey = function($artNo, $size) {
            return strtolower(trim($artNo ?? '')) . '_' . strtolower(trim($size ?? ''));
        };

        $stockItemsQuery = DB::table('stock_entry_items')
            ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
            ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
            ->leftJoin('store_locations', 'stock_entry_items.store_location_id', '=', 'store_locations.id')
            ->select(
                'stock_entry_items.art_no',
                DB::raw("MAX(COALESCE(NULLIF(stock_entry_items.barcode, ''), NULLIF(stock_entry_items.sku, ''))) as barcode"),
                DB::raw('MAX(stock_entry_items.finished_item_code) as finished_item_code'),
                'stock_entry_items.size',
                'stock_entry_items.sleeve_type',
                DB::raw('MAX(styles.style_name) as style_name'),
                DB::raw("COALESCE(NULLIF(GROUP_CONCAT(DISTINCT CASE WHEN (stock_entry_items.qty_in - stock_entry_items.qty_out) > 0 THEN store_locations.store_location END ORDER BY store_locations.store_location SEPARATOR ', '), ''), GROUP_CONCAT(DISTINCT store_locations.store_location ORDER BY store_locations.store_location SEPARATOR ', '), '-') as store_location"),
                DB::raw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as current_stock')
            )
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->whereNull('stock_entry_items.deleted_at');

        if ($brandId && $search === '') {
            $stockItemsQuery->where(function($q) use ($brandId, $brandCode) {
                $q->where('stock_entry_items.brand_id', $brandId);
                if ($brandCode) {
                    $q->orWhere(function($sub) use ($brandCode) {
                        $sub->whereNull('stock_entry_items.brand_id')
                            ->where('stock_entry_items.art_no', 'like', $brandCode . '%');
                    });
                }
            });
        }
        if ($storeId) {
            $stockItemsQuery->where('stock_entry_items.store_location_id', $storeId);
        }
        if ($warehouseId) {
            $stockItemsQuery->where('stock_entry_items.warehouse_id', $warehouseId);
        }
        if ($storeTypeId) {
            $this->applyFgStoreTypeFilter($stockItemsQuery, (int) $storeTypeId);
        }
        if ($search !== '') {
            $searchArtCandidates = [];
            if (preg_match('/^BC([0-9]{6,})/i', $search, $sm)) {
                $digits = $sm[1];
                $searchArtCandidates[] = substr($digits, 0, 4) . '-' . (int)substr($digits, 4, 2);
                if (strlen($digits) >= 7) {
                    $searchArtCandidates[] = substr($digits, 0, 5) . '-' . (int)substr($digits, 5, 2);
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('barcode_masters')) {
                $bmArtNos = DB::table('barcode_masters')
                    ->where('barcode_no', 'like', "%{$search}%")
                    ->pluck('art_no')
                    ->filter()
                    ->unique()
                    ->toArray();
                $searchArtCandidates = array_merge($searchArtCandidates, $bmArtNos);
            }
            $searchArtCandidates = array_values(array_unique($searchArtCandidates));

            $stockItemsQuery->where(function($q) use ($search, $searchArtCandidates) {
                $q->where('stock_entry_items.art_no', 'like', "%{$search}%")
                  ->orWhere('stock_entry_items.barcode', 'like', "%{$search}%")
                  ->orWhere('stock_entry_items.sku', 'like', "%{$search}%")
                  ->orWhere('stock_entry_items.finished_item_code', 'like', "%{$search}%")
                  ->orWhere('stock_entry_items.size', 'like', "%{$search}%")
                  ->orWhere('stock_entry_items.sleeve_type', 'like', "%{$search}%")
                  ->orWhere('styles.style_name', 'like', "%{$search}%")
                  ->orWhere('store_locations.store_location', 'like', "%{$search}%");
                foreach ($searchArtCandidates as $artCandidate) {
                    $q->orWhere('stock_entry_items.art_no', 'like', "%{$artCandidate}%");
                }
            });
        }

        $stockItems = $stockItemsQuery->groupBy(
            'stock_entry_items.art_no',
            'stock_entry_items.size',
            'stock_entry_items.sleeve_type'
        )->get();

        $inwardQuery = DB::table('stock_entry_items')
            ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
            ->select(
                'stock_entry_items.art_no',
                'stock_entry_items.sleeve_type',
                'stock_entry_items.size',
                DB::raw('SUM(stock_entry_items.qty_in) as inward_qty')
            )
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->where('stock_entry_items.qty_in', '>', 0)
            ->whereNull('stock_entry_items.deleted_at')
            ->whereBetween(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), [$fromDate, $toDate]);

        if ($brandId && $search === '') {
            $inwardQuery->where(function($q) use ($brandId, $brandCode) {
                $q->where('stock_entry_items.brand_id', $brandId);
                if ($brandCode) {
                    $q->orWhere(function($sub) use ($brandCode) {
                        $sub->whereNull('stock_entry_items.brand_id')
                            ->where('stock_entry_items.art_no', 'like', $brandCode . '%');
                    });
                }
            });
        }
        if ($storeId) {
            $inwardQuery->where('stock_entry_items.store_location_id', $storeId);
        }
        if ($warehouseId) {
            $inwardQuery->where('stock_entry_items.warehouse_id', $warehouseId);
        }
        if ($storeTypeId) {
            $this->applyFgStoreTypeFilter($inwardQuery, (int) $storeTypeId);
        }

        $inwardMap = $inwardQuery->groupBy('stock_entry_items.art_no', 'stock_entry_items.sleeve_type', 'stock_entry_items.size')
            ->get()
            ->keyBy(function($item) use ($makeKey) {
                return $makeKey($item->art_no, $item->sleeve_type, $item->size);
            });

        $inwardTillNowQuery = DB::table('stock_entry_items')
            ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
            ->select(
                'stock_entry_items.art_no',
                'stock_entry_items.sleeve_type',
                'stock_entry_items.size',
                DB::raw('SUM(stock_entry_items.qty_in) as inward_qty')
            )
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->where('stock_entry_items.qty_in', '>', 0)
            ->whereNull('stock_entry_items.deleted_at')
            ->where(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), '>=', $fromDate);

        if ($brandId && $search === '') {
            $inwardTillNowQuery->where(function($q) use ($brandId, $brandCode) {
                $q->where('stock_entry_items.brand_id', $brandId);
                if ($brandCode) {
                    $q->orWhere(function($sub) use ($brandCode) {
                        $sub->whereNull('stock_entry_items.brand_id')
                            ->where('stock_entry_items.art_no', 'like', $brandCode . '%');
                    });
                }
            });
        }
        if ($storeId) {
            $inwardTillNowQuery->where('stock_entry_items.store_location_id', $storeId);
        }
        if ($warehouseId) {
            $inwardTillNowQuery->where('stock_entry_items.warehouse_id', $warehouseId);
        }
        if ($storeTypeId) {
            $this->applyFgStoreTypeFilter($inwardTillNowQuery, (int) $storeTypeId);
        }

        $inwardTillNowMap = $inwardTillNowQuery->groupBy('stock_entry_items.art_no', 'stock_entry_items.sleeve_type', 'stock_entry_items.size')
            ->get()
            ->keyBy(function($item) use ($makeKey) {
                return $makeKey($item->art_no, $item->sleeve_type, $item->size);
            });

        $salesQuery = DB::table('sales_invoice_items')
            ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
            ->leftJoin('stock_entry_items', 'sales_invoice_items.stock_entry_item_id', '=', 'stock_entry_items.id')
            ->select(
                'sales_invoice_items.art_no',
                DB::raw('COALESCE(stock_entry_items.sleeve_type, sales_invoice_items.sleeve_type, "") as sleeve_type'),
                'sales_invoice_items.size',
                DB::raw('SUM(sales_invoice_items.quantity) as sales_qty')
            )
            ->whereNull('sales_invoices.deleted_at')
            ->whereNull('sales_invoice_items.deleted_at')
            ->whereBetween('sales_invoices.inv_date', [$fromDate, $toDate]);

        if ($brandId && $search === '') {
            $salesQuery->where(function($q) use ($brandId, $brandCode) {
                $q->where('stock_entry_items.brand_id', $brandId);
                if ($brandCode) {
                    $q->orWhere(function($sub) use ($brandCode) {
                        $sub->whereNull('stock_entry_items.brand_id')
                            ->where('sales_invoice_items.art_no', 'like', $brandCode . '%');
                    });
                }
            });
        }
        if ($storeId) {
            $salesQuery->where('stock_entry_items.store_location_id', $storeId);
        }
        if ($warehouseId) {
            $salesQuery->where('stock_entry_items.warehouse_id', $warehouseId);
        }
        if ($storeTypeId) {
            $salesQuery->whereRaw('COALESCE(stock_entry_items.store_type_id, sales_invoices.store_id) = ?', [$storeTypeId]);
        }

        $salesMap = $salesQuery->groupBy(
            'sales_invoice_items.art_no',
            DB::raw('COALESCE(stock_entry_items.sleeve_type, sales_invoice_items.sleeve_type, "")'),
            'sales_invoice_items.size'
        )->get()->keyBy(function($item) use ($makeKey) {
            return $makeKey($item->art_no, $item->sleeve_type, $item->size);
        });

        $salesTillNowQuery = DB::table('sales_invoice_items')
            ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
            ->leftJoin('stock_entry_items', 'sales_invoice_items.stock_entry_item_id', '=', 'stock_entry_items.id')
            ->select(
                'sales_invoice_items.art_no',
                DB::raw('COALESCE(stock_entry_items.sleeve_type, sales_invoice_items.sleeve_type, "") as sleeve_type'),
                'sales_invoice_items.size',
                DB::raw('SUM(sales_invoice_items.quantity) as sales_qty')
            )
            ->whereNull('sales_invoices.deleted_at')
            ->whereNull('sales_invoice_items.deleted_at')
            ->where('sales_invoices.inv_date', '>=', $fromDate);

        if ($brandId && $search === '') {
            $salesTillNowQuery->where(function($q) use ($brandId, $brandCode) {
                $q->where('stock_entry_items.brand_id', $brandId);
                if ($brandCode) {
                    $q->orWhere(function($sub) use ($brandCode) {
                        $sub->whereNull('stock_entry_items.brand_id')
                            ->where('sales_invoice_items.art_no', 'like', $brandCode . '%');
                    });
                }
            });
        }
        if ($storeId) {
            $salesTillNowQuery->where('stock_entry_items.store_location_id', $storeId);
        }
        if ($warehouseId) {
            $salesTillNowQuery->where('stock_entry_items.warehouse_id', $warehouseId);
        }
        if ($storeTypeId) {
            $salesTillNowQuery->whereRaw('COALESCE(stock_entry_items.store_type_id, sales_invoices.store_id) = ?', [$storeTypeId]);
        }

        $salesTillNowMap = $salesTillNowQuery->groupBy(
            'sales_invoice_items.art_no',
            DB::raw('COALESCE(stock_entry_items.sleeve_type, sales_invoice_items.sleeve_type, "")'),
            'sales_invoice_items.size'
        )->get()->keyBy(function($item) use ($makeKey) {
            return $makeKey($item->art_no, $item->sleeve_type, $item->size);
        });

        $returnsQuery = DB::table('credit_note_items')
            ->join('credit_notes', 'credit_note_items.credit_note_id', '=', 'credit_notes.id')
            ->leftJoin('sales_invoice_items', 'credit_note_items.sales_invoice_item_id', '=', 'sales_invoice_items.id')
            ->leftJoin('stock_entry_items', function($join) {
                $join->on('credit_note_items.stock_entry_item_id', '=', 'stock_entry_items.id')
                     ->orOn('sales_invoice_items.stock_entry_item_id', '=', 'stock_entry_items.id');
            })
            ->select(
                DB::raw('COALESCE(credit_note_items.art_no, sales_invoice_items.art_no) as art_no'),
                DB::raw('COALESCE(credit_note_items.sleeve_type, stock_entry_items.sleeve_type, sales_invoice_items.sleeve_type, "") as sleeve_type'),
                DB::raw('COALESCE(credit_note_items.size, sales_invoice_items.size) as size'),
                DB::raw('SUM(credit_note_items.quantity) as return_qty')
            )
            ->whereNull('credit_notes.deleted_at')
            ->whereNull('credit_note_items.deleted_at')
            ->where(function ($sq) {
                $sq->whereNull('credit_notes.status')
                    ->orWhereRaw('LOWER(credit_notes.status) != ?', ['cancelled']);
            })
            ->where(function ($sq) {
                $sq->whereNull('credit_notes.einvoice_status')
                    ->orWhereRaw('LOWER(credit_notes.einvoice_status) != ?', ['cancelled']);
            })
            ->whereBetween('credit_notes.note_date', [$fromDate, $toDate]);

        if ($brandId && $search === '') {
            $returnsQuery->where(function($q) use ($brandId, $brandCode) {
                $q->where('stock_entry_items.brand_id', $brandId);
                if ($brandCode) {
                    $q->orWhere(function($sub) use ($brandCode) {
                        $sub->whereNull('stock_entry_items.brand_id')
                            ->where(DB::raw('COALESCE(credit_note_items.art_no, sales_invoice_items.art_no)'), 'like', $brandCode . '%');
                    });
                }
            });
        }
        if ($storeId) {
            $returnsQuery->where('stock_entry_items.store_location_id', $storeId);
        }
        if ($warehouseId) {
            $returnsQuery->where('stock_entry_items.warehouse_id', $warehouseId);
        }
        if ($storeTypeId) {
            $this->applyFgStoreTypeFilter($returnsQuery, (int) $storeTypeId);
        }

        $returnsMap = $returnsQuery->groupBy(
            DB::raw('COALESCE(credit_note_items.art_no, sales_invoice_items.art_no)'),
            DB::raw('COALESCE(credit_note_items.sleeve_type, stock_entry_items.sleeve_type, sales_invoice_items.sleeve_type, "")'),
            DB::raw('COALESCE(credit_note_items.size, sales_invoice_items.size)')
        )->get()->keyBy(function($item) use ($makeKey) {
            return $makeKey($item->art_no, $item->sleeve_type, $item->size);
        });

        $returnsTillNowQuery = DB::table('credit_note_items')
            ->join('credit_notes', 'credit_note_items.credit_note_id', '=', 'credit_notes.id')
            ->leftJoin('sales_invoice_items', 'credit_note_items.sales_invoice_item_id', '=', 'sales_invoice_items.id')
            ->leftJoin('stock_entry_items', function($join) {
                $join->on('credit_note_items.stock_entry_item_id', '=', 'stock_entry_items.id')
                     ->orOn('sales_invoice_items.stock_entry_item_id', '=', 'stock_entry_items.id');
            })
            ->select(
                DB::raw('COALESCE(credit_note_items.art_no, sales_invoice_items.art_no) as art_no'),
                DB::raw('COALESCE(credit_note_items.sleeve_type, stock_entry_items.sleeve_type, sales_invoice_items.sleeve_type, "") as sleeve_type'),
                DB::raw('COALESCE(credit_note_items.size, sales_invoice_items.size) as size'),
                DB::raw('SUM(credit_note_items.quantity) as return_qty')
            )
            ->whereNull('credit_notes.deleted_at')
            ->whereNull('credit_note_items.deleted_at')
            ->where(function ($sq) {
                $sq->whereNull('credit_notes.status')
                    ->orWhereRaw('LOWER(credit_notes.status) != ?', ['cancelled']);
            })
            ->where(function ($sq) {
                $sq->whereNull('credit_notes.einvoice_status')
                    ->orWhereRaw('LOWER(credit_notes.einvoice_status) != ?', ['cancelled']);
            })
            ->where('credit_notes.note_date', '>=', $fromDate);

        if ($brandId && $search === '') {
            $returnsTillNowQuery->where(function($q) use ($brandId, $brandCode) {
                $q->where('stock_entry_items.brand_id', $brandId);
                if ($brandCode) {
                    $q->orWhere(function($sub) use ($brandCode) {
                        $sub->whereNull('stock_entry_items.brand_id')
                            ->where(DB::raw('COALESCE(credit_note_items.art_no, sales_invoice_items.art_no)'), 'like', $brandCode . '%');
                    });
                }
            });
        }
        if ($storeId) {
            $returnsTillNowQuery->where('stock_entry_items.store_location_id', $storeId);
        }
        if ($warehouseId) {
            $returnsTillNowQuery->where('stock_entry_items.warehouse_id', $warehouseId);
        }
        if ($storeTypeId) {
            $this->applyFgStoreTypeFilter($returnsTillNowQuery, (int) $storeTypeId);
        }

        $returnsTillNowMap = $returnsTillNowQuery->groupBy(
            DB::raw('COALESCE(credit_note_items.art_no, sales_invoice_items.art_no)'),
            DB::raw('COALESCE(credit_note_items.sleeve_type, stock_entry_items.sleeve_type, sales_invoice_items.sleeve_type, "")'),
            DB::raw('COALESCE(credit_note_items.size, sales_invoice_items.size)')
        )->get()->keyBy(function($item) use ($makeKey) {
            return $makeKey($item->art_no, $item->sleeve_type, $item->size);
        });

        $totOpStock = 0;
        $totInward = 0;
        $totSales = 0;
        $totClosing = 0;
        $totSalesReturn = 0;
        $totNetClosing = 0;

        // Fetch live per-location rack stock from stock_entry_items (reflects stock movements, sales, inward)
        $liveLocQuery = DB::table('stock_entry_items as sei')
            ->leftJoin('store_locations as sl', 'sl.id', '=', 'sei.store_location_id')
            ->where('sei.stock_type', 'finished_goods')
            ->whereNull('sei.deleted_at')
            ->whereNotNull('sl.store_location')
            ->select(
                'sei.art_no',
                'sei.sleeve_type',
                'sei.size',
                'sl.store_location',
                DB::raw('SUM(sei.qty_in - sei.qty_out) as total_qty')
            );

        if ($brandId) {
            $liveLocQuery->where(function($q) use ($brandId, $brandCode) {
                $q->where('sei.brand_id', $brandId);
                if ($brandCode) {
                    $q->orWhere(function($sub) use ($brandCode) {
                        $sub->whereNull('sei.brand_id')
                            ->where('sei.art_no', 'like', $brandCode . '%');
                    });
                }
            });
        }
        if ($storeId) {
            $liveLocQuery->where('sei.store_location_id', $storeId);
        }
        if ($warehouseId) {
            $liveLocQuery->where('sei.warehouse_id', $warehouseId);
        }
        if ($storeTypeId) {
            $this->applyFgStoreTypeFilter($liveLocQuery, (int) $storeTypeId, 'sei.store_type_id');
        }

        $liveLocRows = $liveLocQuery
            ->groupBy('sei.art_no', 'sei.sleeve_type', 'sei.size', 'sl.store_location')
            ->havingRaw('SUM(sei.qty_in - sei.qty_out) > 0')
            ->orderBy('sl.store_location')
            ->get();

        $liveLocMap = [];
        foreach ($liveLocRows as $row) {
            $k = $makeKey($row->art_no, $row->sleeve_type, $row->size);
            $sk = $makeSimpleKey($row->art_no, $row->size);
            $qty = (float)$row->total_qty == (int)$row->total_qty ? (int)$row->total_qty : (float)$row->total_qty;
            $badge = '<span class="badge bg-light text-dark border me-1 mb-1 d-inline-flex align-items-center gap-1" style="font-weight: 500; font-size: 0.75rem;"><i class="ri ri-map-pin-line text-muted"></i><span>' . htmlspecialchars($row->store_location) . '</span>' . ($qty > 0 ? '<span class="badge bg-primary text-white rounded-pill px-1" style="font-size: 0.65rem;">' . $qty . ' pcs</span>' : '') . '</span>';

            $liveLocMap[$k][$row->store_location] = $badge;
            $liveLocMap[$sk][$row->store_location] = $badge;
        }

        // Fetch physical locations from Stock Taking scan logs / open stock logs (fallback)
        $stLocMap = [];
        $sessionQuery = DB::table('stock_taking_sessions as s')
            ->whereExists(function($q) {
                $q->select(DB::raw(1))->from('stock_taking_scan_logs as l')
                  ->whereColumn('l.session_id', 's.id')
                  ->whereIn('l.scan_status', ['matched', 'excess', 'duplicate']);
            });

        if ($brandId) {
            $sessionQuery->where('s.brand_id', $brandId);
        }
        if ($warehouseId) {
            $sessionQuery->where('s.warehouse_id', $warehouseId);
        }

        $latestSessionIds = $sessionQuery
            ->orderByRaw("CASE WHEN s.status = 'Completed' THEN 0 ELSE 1 END")
            ->orderByDesc('s.id')
            ->pluck('s.id')
            ->all();
        if (!empty($latestSessionIds)) {
            $targetSessionIds = $brandId ? [reset($latestSessionIds)] : $latestSessionIds;

            $scanLogs = DB::table('stock_taking_scan_logs as l')
                ->leftJoin('store_locations as sl', 'sl.id', '=', 'l.store_location_id')
                ->whereIn('l.session_id', $targetSessionIds)
                ->whereIn('l.scan_status', ['matched', 'excess', 'duplicate'])
                ->whereNotNull('sl.store_location')
                ->select(
                    'l.art_no',
                    'l.sleeve_type',
                    'l.size',
                    'sl.store_location',
                    DB::raw('SUM(l.qty) as total_qty')
                )
                ->groupBy('l.art_no', 'l.sleeve_type', 'l.size', 'sl.store_location')
                ->get();

            foreach ($scanLogs as $row) {
                $k = $makeKey($row->art_no, $row->sleeve_type, $row->size);
                $sk = $makeSimpleKey($row->art_no, $row->size);
                $qty = (float)$row->total_qty == (int)$row->total_qty ? (int)$row->total_qty : (float)$row->total_qty;
                $badge = '<span class="badge bg-light text-dark border me-1 mb-1 d-inline-flex align-items-center gap-1" style="font-weight: 500; font-size: 0.75rem;"><i class="ri ri-map-pin-line text-muted"></i><span>' . htmlspecialchars($row->store_location) . '</span>' . ($qty > 0 ? '<span class="badge bg-primary text-white rounded-pill px-1" style="font-size: 0.65rem;">' . $qty . ' pcs</span>' : '') . '</span>';

                $stLocMap[$k][$row->store_location] = $badge;
                $stLocMap[$sk][$row->store_location] = $badge;
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('open_stock_entry_logs')) {
            $openQuery = DB::table('open_stock_entry_logs as o')
                ->leftJoin('store_locations as sl', 'sl.id', '=', 'o.store_location_id')
                ->whereNotNull('sl.store_location');

            if ($brandId && $search === '') {
                $openQuery->where('o.brand_id', $brandId);
            }
            if ($warehouseId) {
                $openQuery->where('o.warehouse_id', $warehouseId);
            }

            $openLogs = $openQuery->select(
                'o.art_no',
                'o.sleeve_type',
                'o.size',
                'sl.store_location',
                DB::raw('SUM(o.qty) as total_qty')
            )->groupBy('o.art_no', 'o.sleeve_type', 'o.size', 'sl.store_location')->get();

            foreach ($openLogs as $row) {
                $k = $makeKey($row->art_no, $row->sleeve_type, $row->size);
                $sk = $makeSimpleKey($row->art_no, $row->size);
                $qty = (float)$row->total_qty == (int)$row->total_qty ? (int)$row->total_qty : (float)$row->total_qty;
                $badge = '<span class="badge bg-light text-dark border me-1 mb-1 d-inline-flex align-items-center gap-1" style="font-weight: 500; font-size: 0.75rem;"><i class="ri ri-map-pin-line text-muted"></i><span>' . htmlspecialchars($row->store_location) . '</span>' . ($qty > 0 ? '<span class="badge bg-primary text-white rounded-pill px-1" style="font-size: 0.65rem;">' . $qty . ' pcs</span>' : '') . '</span>';

                if (!isset($stLocMap[$k][$row->store_location])) {
                    $stLocMap[$k][$row->store_location] = $badge;
                }
                if (!isset($stLocMap[$sk][$row->store_location])) {
                    $stLocMap[$sk][$row->store_location] = $badge;
                }
            }
        }

        $allItems = [];
        foreach ($stockItems as $item) {
            $key = $makeKey($item->art_no, $item->sleeve_type, $item->size);
            $simpleKey = $makeSimpleKey($item->art_no, $item->size);

            $currStock = floatval($item->current_stock ?? 0);
            $inwardTillNow = floatval($inwardTillNowMap[$key]->inward_qty ?? ($inwardTillNowMap[$simpleKey]->inward_qty ?? 0));
            $salesTillNow = floatval($salesTillNowMap[$key]->sales_qty ?? ($salesTillNowMap[$simpleKey]->sales_qty ?? 0));
            $returnsTillNow = floatval($returnsTillNowMap[$key]->return_qty ?? ($returnsTillNowMap[$simpleKey]->return_qty ?? 0));

            $opStock = max(0, $currStock - $inwardTillNow + $salesTillNow - $returnsTillNow);
            $inward = floatval($inwardMap[$key]->inward_qty ?? ($inwardMap[$simpleKey]->inward_qty ?? 0));
            $sales = floatval($salesMap[$key]->sales_qty ?? ($salesMap[$simpleKey]->sales_qty ?? 0));
            $closing = $opStock + $inward - $sales;
            $salesReturn = floatval($returnsMap[$key]->return_qty ?? ($returnsMap[$simpleKey]->return_qty ?? 0));
            $netClosing = $closing + $salesReturn;

            if ($opStock == 0 && $inward == 0 && $sales == 0 && $closing == 0 && $salesReturn == 0 && $netClosing == 0) {
                continue;
            }

            $stBadges = $liveLocMap[$key] ?? ($liveLocMap[$simpleKey] ?? ($stLocMap[$key] ?? ($stLocMap[$simpleKey] ?? null)));
            if ($stBadges && !empty($stBadges)) {
                $locHtml = implode(' ', $stBadges);
            } elseif (!empty($item->store_location) && $item->store_location !== '-') {
                $locHtml = '<span class="badge bg-label-info font-monospace">' . htmlspecialchars($item->store_location) . '</span>';
            } else {
                $locHtml = '<span class="text-muted">-</span>';
            }

            $barcodeVal = !empty($item->barcode) ? trim($item->barcode) : '';
            if (empty($barcodeVal) || strlen($barcodeVal) <= 8 || preg_match('/^BC[0-9]{4,6}$/i', $barcodeVal)) {
                $masterBc = \App\Http\Controllers\FgStockTakingController::resolveMasterBarcode($item->art_no, $item->size, $item->sleeve_type, (int)($brandId ?: 0));
                if (!empty($masterBc)) {
                    $barcodeVal = $masterBc;
                }
            }
            $barcodeHtml = $barcodeVal !== '' ? '<span class="text-dark">' . htmlspecialchars($barcodeVal) . '</span>' : '<span class="text-muted">-</span>';

            $itemNameText = (string)($item->finished_item_code ?: ($item->style_name ?: '-'));
            if ($search !== '') {
                $locText = strip_tags($locHtml);
                $matched = (
                    stripos((string)($item->art_no ?? ''), $search) !== false ||
                    stripos($barcodeVal, $search) !== false ||
                    stripos((string)($item->barcode ?? ''), $search) !== false ||
                    stripos($itemNameText, $search) !== false ||
                    stripos((string)($item->style_name ?? ''), $search) !== false ||
                    stripos((string)($item->sleeve_type ?? ''), $search) !== false ||
                    stripos((string)($item->size ?? ''), $search) !== false ||
                    stripos($locText, $search) !== false
                );
                if (!$matched) {
                    continue;
                }
            }

            $totOpStock += $opStock;
            $totInward += $inward;
            $totSales += $sales;
            $totClosing += $closing;
            $totSalesReturn += $salesReturn;
            $totNetClosing += $netClosing;

            $artNoClean = (string)($item->art_no ?? '');
            $artNoSafe = addslashes($artNoClean);
            $bNameSafe = addslashes($brandName ?? '');
            $salesLink = $sales > 0 
                ? '<a href="javascript:void(0)" onclick="drillDownToStockInwardSalesInvoices(event, ' . ($brandId ?: 'null') . ', \'' . $bNameSafe . '\', \'' . $artNoSafe . '\')" class="text-primary fw-bold text-decoration-underline" title="View Sales Invoices">' . number_format($sales, 0) . '</a>'
                : '';

            $allItems[] = [
                'art_no' => '<strong>' . htmlspecialchars($item->art_no ?: '-') . '</strong>',
                'barcode' => $barcodeHtml,
                'item_name' => htmlspecialchars($itemNameText),
                'sleeve_type' => htmlspecialchars($item->sleeve_type ?: '-'),
                'size' => htmlspecialchars($item->size ?: '-'),
                'store_location' => $locHtml,
                'op_stock' => $opStock > 0 ? number_format($opStock, 0) : '',
                'inward' => $inward > 0 ? number_format($inward, 0) : '',
                'sales' => $salesLink,
                'closing' => $closing > 0 ? number_format($closing, 0) : '',
                'sales_return' => $salesReturn > 0 ? number_format($salesReturn, 0) : '',
                'net_closing' => '<strong class="text-primary">' . number_format($netClosing, 0) . '</strong>',
            ];
        }

        $recordsTotal = count($allItems);
        $recordsFiltered = $recordsTotal;

        $pagedData = $length != -1 ? array_slice($allItems, $start, $length) : $allItems;

        if ($brandId && $search === '') {
            $brandCurrStockQuery = DB::table('stock_entry_items')
                ->leftJoin('brands', function($join) {
                    $join->on(function($query) {
                        $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                            ->orOn(function($sub) {
                                $sub->whereNull('stock_entry_items.brand_id')
                                    ->on('stock_entry_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                    ->whereRaw("NOT EXISTS (
                                        SELECT 1 FROM brands b2 
                                        WHERE stock_entry_items.art_no LIKE CONCAT(b2.code, '%') 
                                        AND LENGTH(b2.code) > LENGTH(brands.code)
                                    )");
                            });
                    });
                })
                ->where('stock_entry_items.stock_type', 'finished_goods')
                ->whereNull('stock_entry_items.deleted_at')
                ->where('brands.id', $brandId);
            if ($storeId) $brandCurrStockQuery->where('stock_entry_items.store_location_id', $storeId);
            if ($warehouseId) $brandCurrStockQuery->where('stock_entry_items.warehouse_id', $warehouseId);
            if ($storeTypeId) $this->applyFgStoreTypeFilter($brandCurrStockQuery, (int) $storeTypeId);
            $bCurrStock = floatval($brandCurrStockQuery->sum(DB::raw('stock_entry_items.qty_in - stock_entry_items.qty_out')));

            $inwQuery = DB::table('stock_entry_items')
                ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
                ->leftJoin('brands', function($join) {
                    $join->on(function($query) {
                        $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                            ->orOn(function($sub) {
                                $sub->whereNull('stock_entry_items.brand_id')
                                    ->on('stock_entry_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                    ->whereRaw("NOT EXISTS (
                                        SELECT 1 FROM brands b2 
                                        WHERE stock_entry_items.art_no LIKE CONCAT(b2.code, '%') 
                                        AND LENGTH(b2.code) > LENGTH(brands.code)
                                    )");
                            });
                    });
                })
                ->where('stock_entry_items.stock_type', 'finished_goods')
                ->where('stock_entry_items.qty_in', '>', 0)
                ->whereNull('stock_entry_items.deleted_at')
                ->whereBetween(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), [$fromDate, $toDate])
                ->where('brands.id', $brandId);
            if ($storeId) $inwQuery->where('stock_entry_items.store_location_id', $storeId);
            if ($warehouseId) $inwQuery->where('stock_entry_items.warehouse_id', $warehouseId);
            if ($storeTypeId) $this->applyFgStoreTypeFilter($inwQuery, (int) $storeTypeId);
            $brandInward = floatval($inwQuery->sum('stock_entry_items.qty_in'));

            $inwTillNowQuery = DB::table('stock_entry_items')
                ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
                ->leftJoin('brands', function($join) {
                    $join->on(function($query) {
                        $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                            ->orOn(function($sub) {
                                $sub->whereNull('stock_entry_items.brand_id')
                                    ->on('stock_entry_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                    ->whereRaw("NOT EXISTS (
                                        SELECT 1 FROM brands b2 
                                        WHERE stock_entry_items.art_no LIKE CONCAT(b2.code, '%') 
                                        AND LENGTH(b2.code) > LENGTH(brands.code)
                                    )");
                            });
                    });
                })
                ->where('stock_entry_items.stock_type', 'finished_goods')
                ->where('stock_entry_items.qty_in', '>', 0)
                ->whereNull('stock_entry_items.deleted_at')
                ->where(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), '>=', $fromDate)
                ->where('brands.id', $brandId);
            if ($storeId) $inwTillNowQuery->where('stock_entry_items.store_location_id', $storeId);
            if ($warehouseId) $inwTillNowQuery->where('stock_entry_items.warehouse_id', $warehouseId);
            if ($storeTypeId) $this->applyFgStoreTypeFilter($inwTillNowQuery, (int) $storeTypeId);
            $bInwTillNow = floatval($inwTillNowQuery->sum('stock_entry_items.qty_in'));

            $salesQuery = DB::table('sales_invoice_items')
                ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                ->leftJoin('stock_entry_items', 'sales_invoice_items.stock_entry_item_id', '=', 'stock_entry_items.id')
                ->leftJoin('brands', function($join) {
                    $join->on(function($query) {
                        $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                            ->orOn(function($sub) {
                                $sub->whereNull('stock_entry_items.brand_id')
                                    ->on('sales_invoice_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                    ->whereRaw("NOT EXISTS (
                                        SELECT 1 FROM brands b2 
                                        WHERE sales_invoice_items.art_no LIKE CONCAT(b2.code, '%') 
                                        AND LENGTH(b2.code) > LENGTH(brands.code)
                                    )");
                            });
                    });
                })
                ->whereNull('sales_invoices.deleted_at')
                ->whereNull('sales_invoice_items.deleted_at')
                ->whereBetween('sales_invoices.inv_date', [$fromDate, $toDate])
                ->where('brands.id', $brandId);
            if ($storeId) $salesQuery->where('stock_entry_items.store_location_id', $storeId);
            if ($warehouseId) $salesQuery->where('stock_entry_items.warehouse_id', $warehouseId);
            if ($storeTypeId) $salesQuery->whereRaw('COALESCE(stock_entry_items.store_type_id, sales_invoices.store_id) = ?', [$storeTypeId]);
            $brandSales = floatval($salesQuery->sum('sales_invoice_items.quantity'));

            $salesTillNowQuery = DB::table('sales_invoice_items')
                ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                ->leftJoin('stock_entry_items', 'sales_invoice_items.stock_entry_item_id', '=', 'stock_entry_items.id')
                ->leftJoin('brands', function($join) {
                    $join->on(function($query) {
                        $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                            ->orOn(function($sub) {
                                $sub->whereNull('stock_entry_items.brand_id')
                                    ->on('sales_invoice_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                    ->whereRaw("NOT EXISTS (
                                        SELECT 1 FROM brands b2 
                                        WHERE sales_invoice_items.art_no LIKE CONCAT(b2.code, '%') 
                                        AND LENGTH(b2.code) > LENGTH(brands.code)
                                    )");
                            });
                    });
                })
                ->whereNull('sales_invoices.deleted_at')
                ->whereNull('sales_invoice_items.deleted_at')
                ->where('sales_invoices.inv_date', '>=', $fromDate)
                ->where('brands.id', $brandId);
            if ($storeId) $salesTillNowQuery->where('stock_entry_items.store_location_id', $storeId);
            if ($warehouseId) $salesTillNowQuery->where('stock_entry_items.warehouse_id', $warehouseId);
            if ($storeTypeId) $salesTillNowQuery->whereRaw('COALESCE(stock_entry_items.store_type_id, sales_invoices.store_id) = ?', [$storeTypeId]);
            $bSalTillNow = floatval($salesTillNowQuery->sum('sales_invoice_items.quantity'));

            $brandReturns = floatval(
                $this->getStockInwardReturnsPerBrand(
                    $brandId,
                    $storeId,
                    $warehouseId,
                    $storeTypeId ? (int) $storeTypeId : null,
                    fn ($q) => $q->whereBetween('credit_notes.note_date', [$fromDate, $toDate])
                )->get($brandId, 0)
            );

            $bRetTillNow = floatval(
                $this->getStockInwardReturnsPerBrand(
                    $brandId,
                    $storeId,
                    $warehouseId,
                    $storeTypeId ? (int) $storeTypeId : null,
                    fn ($q) => $q->where('credit_notes.note_date', '>=', $fromDate)
                )->get($brandId, 0)
            );

            $brandOpStock = max(0, $bCurrStock - $bInwTillNow + $bSalTillNow - $bRetTillNow);
            $brandClosing = $brandOpStock + $brandInward - $brandSales;
            $brandNetClosing = $brandClosing + $brandReturns;

            $brandTotals = [
                'op_stock' => number_format($brandOpStock, 0),
                'inward' => number_format($brandInward, 0),
                'sales' => number_format($brandSales, 0),
                'closing' => number_format($brandClosing, 0),
                'sales_return' => number_format($brandReturns, 0),
                'net_closing' => number_format($brandNetClosing, 0),
            ];
        } else {
            $brandTotals = [
                'op_stock' => number_format($totOpStock, 0),
                'inward' => number_format($totInward, 0),
                'sales' => number_format($totSales, 0),
                'closing' => number_format($totClosing, 0),
                'sales_return' => number_format($totSalesReturn, 0),
                'net_closing' => number_format($totNetClosing, 0),
            ];
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $pagedData,
            'totals' => $brandTotals
        ]);
    }

    public function getStockInwardSalesInvoices(Request $request)
    {
        $draw = intval($request->draw);
        $start = intval($request->start);
        $rawLen = intval($request->length); $length = ($rawLen > 0 || $rawLen === -1) ? $rawLen : 10;
        $search = trim(is_array($request->search) ? ($request->search['value'] ?? '') : (string)($request->search ?? ''));

        $brandId = $request->brand_id;
        $artNo = $request->art_no;
        $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : date('Y-m-d');
        $toDate = $request->to_date ? date('Y-m-d', strtotime($request->to_date)) : date('Y-m-d');
        $storeId = $request->store_id;
        $warehouseId = ($request->warehouse_id && $request->warehouse_id !== 'all') ? $request->warehouse_id : null;
        $storeTypeId = ($request->store_type_id && $request->store_type_id !== 'all') ? (int) $request->store_type_id : null;
        $customerId = $request->customer_id;

        $query = DB::table('sales_invoice_items')
            ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
            ->leftJoin('customers', 'sales_invoices.customer_id', '=', 'customers.id')
            ->leftJoin('sales_orders', 'sales_invoices.so_id', '=', 'sales_orders.id')
            ->leftJoin('stock_entry_items', 'sales_invoice_items.stock_entry_item_id', '=', 'stock_entry_items.id')
            ->leftJoin('brands', function($join) {
                $join->on(function($query) {
                    $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                        ->orOn(function($sub) {
                            $sub->whereNull('stock_entry_items.brand_id')
                                ->on('sales_invoice_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                ->whereRaw("NOT EXISTS (
                                    SELECT 1 FROM brands b2 
                                    WHERE sales_invoice_items.art_no LIKE CONCAT(b2.code, '%') 
                                    AND LENGTH(b2.code) > LENGTH(brands.code)
                                )");
                        });
                });
            })
            ->whereNull('sales_invoices.deleted_at')
            ->whereNull('sales_invoice_items.deleted_at')
            ->whereBetween('sales_invoices.inv_date', [$fromDate, $toDate]);

        if ($brandId && $search === '') {
            $query->where('brands.id', $brandId);
        }
        if ($artNo) {
            $query->where('sales_invoice_items.art_no', $artNo);
        }
        if ($warehouseId) {
            $query->where('stock_entry_items.warehouse_id', $warehouseId);
        }
        if ($customerId) {
            $query->where('sales_invoices.customer_id', $customerId);
        }
        if ($storeId) {
            $query->where('stock_entry_items.store_location_id', $storeId);
        }
        if ($storeTypeId) {
            $query->whereRaw('COALESCE(stock_entry_items.store_type_id, sales_invoices.store_id) = ?', [$storeTypeId]);
        }

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('sales_invoices.inv_no', 'like', "%{$search}%");

                if (preg_match('/^CD\/(\d+)/i', $search, $sm)) {
                    $sNum = (int)$sm[1];
                    if ($sNum > SalesInvoice::CDW_CD_OFFSET) {
                        $dbNum = ($sNum >= 316) ? ($sNum - SalesInvoice::CDW_CD_OFFSET + 1) : ($sNum - SalesInvoice::CDW_CD_OFFSET);
                        $q->orWhere('sales_invoices.inv_no', 'like', "%CDW/{$dbNum}%");
                    }
                } elseif (is_numeric(trim($search))) {
                    $numVal = (int)trim($search);
                    if ($numVal > SalesInvoice::CDW_CD_OFFSET) {
                        $cdwNum = ($numVal >= 316) ? ($numVal - SalesInvoice::CDW_CD_OFFSET + 1) : ($numVal - SalesInvoice::CDW_CD_OFFSET);
                        $q->orWhere('sales_invoices.inv_no', 'like', "%CDW/{$cdwNum}/%");
                    }
                } elseif (stripos($search, 'CD') !== false && stripos($search, 'CDW') === false) {
                    $q->orWhere('sales_invoices.inv_no', 'like', "%CDW/%");
                }

                $q->orWhere('sales_orders.so_no', 'like', "%{$search}%")
                  ->orWhere('customers.name', 'like', "%{$search}%")
                  ->orWhere('sales_invoice_items.art_no', 'like', "%{$search}%");
            });
        }

        $query->select(
            'sales_invoices.id as invoice_id',
            'sales_invoices.inv_no',
            'sales_invoices.inv_date',
            'sales_invoices.invoice_status',
            'sales_invoices.grand_total',
            'sales_orders.so_no',
            'customers.name as customer_name',
            DB::raw('GROUP_CONCAT(DISTINCT sales_invoice_items.art_no SEPARATOR ", ") as art_nos'),
            DB::raw('SUM(sales_invoice_items.quantity) as sold_qty'),
            DB::raw('SUM(sales_invoice_items.amount) as items_amount')
        )->groupBy(
            'sales_invoices.id',
            'sales_invoices.inv_no',
            'sales_invoices.inv_date',
            'sales_invoices.invoice_status',
            'sales_invoices.grand_total',
            'sales_orders.so_no',
            'customers.name'
        );

        $recordsTotal = DB::query()->fromSub($query, 'sub')->count();
        $recordsFiltered = $recordsTotal;

        $query->orderBy('sales_invoices.id', 'desc');

        if ($length != -1) {
            $query->skip($start)->take($length);
        }

        $rows = $query->get();

        $data = [];
        $sno = $start + 1;
        $totSoldQty = 0;
        $totAmount = 0;

        foreach ($rows as $row) {
            $soldQty = floatval($row->sold_qty ?? 0);
            $amount = floatval($row->items_amount ?? 0);
            $totSoldQty += $soldQty;
            $totAmount += $amount;

            $invUrl = url('sales_invoices/view/' . $row->invoice_id);
            $displayInvNo = SalesInvoice::formatDisplayInvNo($row->inv_no);
            $invBadge = '<a href="' . $invUrl . '" target="_blank" class="fw-bold text-primary text-decoration-underline">' . htmlspecialchars($displayInvNo) . '</a>';

            $statusBadge = '<span class="badge bg-label-success">Active</span>';
            if ($row->invoice_status == 1 || strtolower($row->invoice_status) === 'paid') {
                $statusBadge = '<span class="badge bg-label-success">Paid</span>';
            } elseif ($row->invoice_status == 2 || strtolower($row->invoice_status) === 'partially paid') {
                $statusBadge = '<span class="badge bg-label-warning">Partial</span>';
            } elseif (strtolower($row->invoice_status) === 'cancelled') {
                $statusBadge = '<span class="badge bg-label-danger">Cancelled</span>';
            }

            $actionBtn = '<a href="' . $invUrl . '" target="_blank" class="btn btn-sm btn-outline-primary py-1 px-2"><i class="ri ri-eye-line me-1"></i>View</a>';

            $data[] = [
                'sno' => $sno++,
                'inv_no' => $invBadge,
                'inv_date' => $row->inv_date ? date('d-m-Y', strtotime($row->inv_date)) : '-',
                'so_no' => htmlspecialchars($row->so_no ?: '-'),
                'customer' => htmlspecialchars($row->customer_name ?: '-'),
                'art_nos' => htmlspecialchars($row->art_nos ?: '-'),
                'sold_qty' => number_format($soldQty, 0),
                'amount' => '₹' . number_format($amount, 2),
                'status' => $statusBadge,
                'action' => $actionBtn
            ];
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
            'totals' => [
                'sold_qty' => number_format($totSoldQty, 0),
                'amount' => '₹' . number_format($totAmount, 2),
            ]
        ]);
    }

    /**
     * Export Brandwise Finished Goods stock in a Tally-style abstract Excel hierarchy
     * (Brand -> Style -> Art No with Sleeve and size-wise Closing Balance).
     */
    public function exportBrandwiseFgStock(Request $request)
    {
        $warehouseId = ($request->warehouse_id && $request->warehouse_id !== 'all') ? $request->warehouse_id : null;
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;
        $agingFilter = $request->aging_filter;
        $brandId = $request->brand_id;
        $storeId = $request->store_id;

        $sleeveNormalizedSql = "CASE
            WHEN UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, ''))) IN ('FS', 'F/S', 'FULL', 'FULL SLEEVE') THEN 'Full'
            WHEN UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, ''))) IN ('HS', 'H/S', 'HALF', 'HALF SLEEVE') THEN 'Half'
            ELSE COALESCE(NULLIF(TRIM(stock_entry_items.sleeve_type), ''), '-')
        END";

        $sizeCols = ['36', '38', '40', '42', '44', '46', '48', '50'];
        $sizeSelects = [];
        foreach ($sizeCols as $sz) {
            $sizeSelects[] = DB::raw("SUM(CASE WHEN TRIM(COALESCE(stock_entry_items.size, '')) = '{$sz}' THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q{$sz}");
        }
        $sizeListSql = "'" . implode("','", $sizeCols) . "'";
        $sizeSelects[] = DB::raw("SUM(CASE WHEN TRIM(COALESCE(stock_entry_items.size, '')) NOT IN ({$sizeListSql}) THEN stock_entry_items.qty_in - stock_entry_items.qty_out ELSE 0 END) as q_other");

        $query = StockEntryItem::query()
            ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
            ->leftJoin('brands', function ($join) {
                $join->on(function ($q) {
                    $q->on('stock_entry_items.brand_id', '=', 'brands.id')
                        ->orOn(function ($sub) {
                            $sub->whereNull('stock_entry_items.brand_id')
                                ->on('stock_entry_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                ->whereRaw("NOT EXISTS (
                                    SELECT 1 FROM brands b2
                                    WHERE stock_entry_items.art_no LIKE CONCAT(b2.code, '%')
                                    AND LENGTH(b2.code) > LENGTH(brands.code)
                                )");
                        });
                });
            })
            ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
            ->select(array_merge([
                'brands.id as brand_id',
                DB::raw("COALESCE(brands.brand_name, '-') as brand_name"),
                DB::raw('COALESCE(styles.id, 0) as style_id'),
                DB::raw("COALESCE(styles.style_name, '(No Style)') as style_name"),
                'stock_entry_items.art_no',
                DB::raw("{$sleeveNormalizedSql} as sleeve"),
                DB::raw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as total_qty'),
                DB::raw('SUM(CASE WHEN stock_entry_items.qty_in > 0 THEN stock_entry_items.qty_in ELSE 0 END) as total_in_qty'),
                DB::raw('SUM(CASE WHEN stock_entry_items.qty_in > 0 THEN stock_entry_items.qty_in * stock_entry_items.price ELSE 0 END) as total_in_value'),
                DB::raw('SUM(CASE WHEN stock_entry_items.qty_out > 0 THEN stock_entry_items.qty_out ELSE 0 END) as total_out_qty'),
                DB::raw('SUM(CASE WHEN stock_entry_items.qty_out > 0 THEN stock_entry_items.qty_out * stock_entry_items.price ELSE 0 END) as total_out_value'),
            ], $sizeSelects))
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->whereNull('stock_entry_items.deleted_at')
            ->whereNotNull('brands.id');

        $stockDateExpr = 'DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))';
        if ($fromDate && $toDate) {
            $query->whereBetween(DB::raw($stockDateExpr), [$fromDate, $toDate]);
        } elseif ($fromDate) {
            $query->where(DB::raw($stockDateExpr), '>=', $fromDate);
        } elseif ($toDate) {
            $query->where(DB::raw($stockDateExpr), '<=', $toDate);
        }

        $ageDaysExpr = 'DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at))';
        $agingConditions = [
            '0-30' => "{$ageDaysExpr} <= 30",
            '31-60' => "{$ageDaysExpr} BETWEEN 31 AND 60",
            '61-90' => "{$ageDaysExpr} BETWEEN 61 AND 90",
            '91+' => "{$ageDaysExpr} > 90",
        ];
        if (isset($agingConditions[$agingFilter])) {
            $query->whereRaw($agingConditions[$agingFilter]);
        }

        if ($warehouseId) {
            $query->where('stock_entry_items.warehouse_id', $warehouseId);
        }
        if ($brandId) {
            $query->where('brands.id', $brandId);
        }
        if ($storeId) {
            $query->where('stock_entry_items.store_location_id', $storeId);
        }

        $rows = $query
            ->groupBy(
                'brands.id',
                'brands.brand_name',
                DB::raw('COALESCE(styles.id, 0)'),
                DB::raw("COALESCE(styles.style_name, '(No Style)')"),
                'stock_entry_items.art_no',
                DB::raw('sleeve')
            )
            ->havingRaw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) > 0')
            ->orderBy('brands.brand_name', 'asc')
            ->orderBy('style_name', 'asc')
            ->orderBy('stock_entry_items.art_no', 'asc')
            ->orderBy('sleeve', 'asc')
            ->get();

        $tree = [];
        $hasOtherSize = false;

        foreach ($rows as $row) {
            $brandLabel = trim((string) ($row->brand_name ?: '-'));
            $styleLabel = trim((string) ($row->style_name ?: '(No Style)'));
            $otherQty = floatval($row->q_other ?? 0);
            if (abs($otherQty) > 0.0001) {
                $hasOtherSize = true;
            }

            $sizes = [];
            foreach ($sizeCols as $sz) {
                $sizes[$sz] = floatval($row->{"q{$sz}"} ?? 0);
            }
            $sizes['other'] = $otherQty;

            $totalQty = floatval($row->total_qty ?? 0);
            $inQty = floatval($row->total_in_qty ?? 0);
            $inValue = floatval($row->total_in_value ?? 0);
            $outQty = floatval($row->total_out_qty ?? 0);
            $outValue = floatval($row->total_out_value ?? 0);

            if ($inQty > 0) {
                $avgRate = $inValue / $inQty;
            } elseif ($outQty > 0) {
                $avgRate = $outValue / $outQty;
            } else {
                $avgRate = 0.0;
            }
            $stockValue = round($totalQty * $avgRate, 2);

            $tree[$brandLabel][$styleLabel][] = [
                'art_no' => trim((string) ($row->art_no ?: '-')),
                'sleeve' => $row->sleeve ?: '-',
                'sizes' => $sizes,
                'total_qty' => $totalQty,
                'stock_value' => $stockValue,
            ];
        }

        $companyName = DB::table('settings')->value('company_name') ?: 'NACHIAS FASHION PRIVATE LIMITED';
        $periodLabel = ($fromDate && $toDate)
            ? date('d-m-Y', strtotime($fromDate)) . ' to ' . date('d-m-Y', strtotime($toDate))
            : ($fromDate ? 'From ' . date('d-m-Y', strtotime($fromDate)) : ($toDate ? 'Up to ' . date('d-m-Y', strtotime($toDate)) : 'All Dates'));
        $warehouseLabel = $warehouseId ? (Warehouse::find($warehouseId)?->warehouse_name ?? 'Selected Warehouse') : 'All Warehouses';
        $brandLabelFilter = $brandId ? (Brand::find($brandId)?->brand_name ?? 'Selected Brand') : 'All Brands';
        $agingLabels = [
            '0-30' => '0 - 30 Days (Fresh)',
            '31-60' => '31 - 60 Days',
            '61-90' => '61 - 90 Days',
            '91+' => '91+ Days (Old / Aged)',
        ];
        $agingLabel = $agingLabels[$agingFilter] ?? 'All Stock';

        $meta = [
            'report_title' => 'BRANDWISE FG STOCKS',
            'company_name' => $companyName,
            'filter_summary' => "Period: {$periodLabel}  |  Brand: {$brandLabelFilter}  |  Warehouse: {$warehouseLabel}  |  Aging: {$agingLabel}",
        ];

        $fileName = 'Brandwise_FG_Stocks_' . date('Ymd_His') . '.xlsx';

        return Excel::download(new BrandwiseFgStockExport($tree, $meta, $hasOtherSize), $fileName);
    }

    public function exportStockInwardSales(Request $request)
    {
        $data = $this->buildStockInwardSalesExportData($request);
        $fileName = 'Stock_Inward_Sales_Report_' . date('Ymd_His') . '.xlsx';

        return Excel::download(
            new StockInwardSalesExport($data['warehouses'], $data['rows'], $data['totals'], $data['meta']),
            $fileName
        );
    }

    public function exportStockInwardSalesPdf(Request $request)
    {
        $data = $this->buildStockInwardSalesExportData($request);

        $pdf = Pdf::loadView('reports.warehouse_report.stock_inward_sales_pdf', [
            'warehouses' => $data['warehouses'],
            'rows' => $data['rows'],
            'totals' => $data['totals'],
            'meta' => $data['meta'],
            'generatedAt' => date('d-m-Y h:i A'),
        ]);
        $pdf->setPaper('A4', 'landscape');

        return $pdf->download('Stock_Inward_Sales_Report_' . date('Ymd_His') . '.pdf');
    }

    private function buildStockInwardSalesExportData(Request $request): array
    {
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : date('Y-m-d');
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : date('Y-m-d');
        $brandIdFilter = $request->brand_id;
        $storeIdFilter = $request->store_id;
        $warehouseIdFilter = ($request->warehouse_id && $request->warehouse_id !== 'all') ? (int) $request->warehouse_id : null;
        $storeTypeIdFilter = ($request->store_type_id && $request->store_type_id !== 'all') ? (int) $request->store_type_id : null;

        $warehousesQuery = Warehouse::whereNull('deleted_at')
            ->where('status', 'Active')
            ->orderBy('id');
        if ($warehouseIdFilter) {
            $warehousesQuery->where('id', $warehouseIdFilter);
        }
        $warehouses = $warehousesQuery->get()->map(function ($wh) {
            return [
                'id' => (int) $wh->id,
                'name' => $wh->warehouse_name,
                'label' => $wh->code ? trim($wh->code) : $wh->warehouse_name,
            ];
        })->values()->all();

        $brandsQuery = Brand::where('status', 'Active');
        if ($brandIdFilter) {
            $brandsQuery->where('id', $brandIdFilter);
        }
        $brands = $brandsQuery->get();

        $brandJoin = function ($table) {
            return function ($join) use ($table) {
                $join->on(function ($query) use ($table) {
                    $query->on("{$table}.brand_id", '=', 'brands.id')
                        ->orOn(function ($sub) use ($table) {
                            $sub->whereNull("{$table}.brand_id")
                                ->on("{$table}.art_no", 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                ->whereRaw("NOT EXISTS (
                                    SELECT 1 FROM brands b2 
                                    WHERE {$table}.art_no LIKE CONCAT(b2.code, '%') 
                                    AND LENGTH(b2.code) > LENGTH(brands.code)
                                )");
                        });
                });
            };
        };

        $inwardQuery = DB::table('stock_entry_items')
            ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
            ->leftJoin('store_locations', 'stock_entry_items.store_location_id', '=', 'store_locations.id')
            ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
            ->leftJoin('brands', $brandJoin('stock_entry_items'))
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->where('stock_entry_items.qty_in', '>', 0)
            ->whereNull('stock_entry_items.deleted_at')
            ->whereBetween(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), [$fromDate, $toDate]);

        if ($brandIdFilter) {
            $inwardQuery->where('brands.id', $brandIdFilter);
        }
        if ($storeIdFilter) {
            $inwardQuery->where('stock_entry_items.store_location_id', $storeIdFilter);
        }
        if ($warehouseIdFilter) {
            $inwardQuery->whereRaw('COALESCE(stock_entry_items.warehouse_id, store_locations.warehouse_id) = ?', [$warehouseIdFilter]);
        }
        if ($storeTypeIdFilter) {
            $this->applyFgStoreTypeFilter($inwardQuery, $storeTypeIdFilter);
        }

        $inwardRows = $inwardQuery->select(
            'brands.id as brand_id',
            'styles.style_name',
            DB::raw('COALESCE(stock_entry_items.warehouse_id, store_locations.warehouse_id, 0) as resolved_warehouse_id'),
            DB::raw('SUM(stock_entry_items.qty_in) as inward_qty')
        )->groupBy('brands.id', 'styles.style_name', DB::raw('COALESCE(stock_entry_items.warehouse_id, store_locations.warehouse_id, 0)'))->get();

        $inwardByBrandWh = [];
        $inwardPerBrand = [];
        $inwardStylesByBrandWh = [];
        $inwardStylesPerBrand = [];
        $activeWhIds = array_column($warehouses, 'id');
        $hasUnassignedWh = false;
        foreach ($inwardRows as $r) {
            $bId = (int) $r->brand_id;
            $wId = (int) $r->resolved_warehouse_id;
            if (!in_array($wId, $activeWhIds, true)) {
                $wId = 0;
            }
            $qty = floatval($r->inward_qty);
            $sName = trim((string) ($r->style_name ?? ''));
            $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
            if ($wId === 0 && $qty != 0.0) {
                $hasUnassignedWh = true;
            }
            $inwardByBrandWh[$bId][$wId] = ($inwardByBrandWh[$bId][$wId] ?? 0) + $qty;
            $inwardPerBrand[$bId] = ($inwardPerBrand[$bId] ?? 0) + $qty;
            $inwardStylesByBrandWh[$bId][$wId][$sKey] = ($inwardStylesByBrandWh[$bId][$wId][$sKey] ?? 0) + $qty;
            $inwardStylesPerBrand[$bId][$sKey] = ($inwardStylesPerBrand[$bId][$sKey] ?? 0) + $qty;
        }

        $salesQuery = DB::table('sales_invoice_items')
            ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
            ->leftJoin('stock_entry_items', 'sales_invoice_items.stock_entry_item_id', '=', 'stock_entry_items.id')
            ->leftJoin('store_locations', 'stock_entry_items.store_location_id', '=', 'store_locations.id')
            ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
            ->leftJoin('brands', function ($join) {
                $join->on(function ($query) {
                    $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                        ->orOn(function ($sub) {
                            $sub->whereNull('stock_entry_items.brand_id')
                                ->on('sales_invoice_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                ->whereRaw("NOT EXISTS (
                                    SELECT 1 FROM brands b2 
                                    WHERE sales_invoice_items.art_no LIKE CONCAT(b2.code, '%') 
                                    AND LENGTH(b2.code) > LENGTH(brands.code)
                                )");
                        });
                });
            })
            ->whereNull('sales_invoices.deleted_at')
            ->whereNull('sales_invoice_items.deleted_at')
            ->whereBetween('sales_invoices.inv_date', [$fromDate, $toDate]);

        if ($brandIdFilter) {
            $salesQuery->where('brands.id', $brandIdFilter);
        }
        if ($storeIdFilter) {
            $salesQuery->where('stock_entry_items.store_location_id', $storeIdFilter);
        }
        if ($warehouseIdFilter) {
            $salesQuery->whereRaw('COALESCE(stock_entry_items.warehouse_id, store_locations.warehouse_id) = ?', [$warehouseIdFilter]);
        }
        if ($storeTypeIdFilter) {
            $salesQuery->whereRaw('COALESCE(stock_entry_items.store_type_id, sales_invoices.store_id) = ?', [$storeTypeIdFilter]);
        }

        $salesRows = $salesQuery->select(
            'brands.id as brand_id',
            'styles.style_name',
            DB::raw('COALESCE(stock_entry_items.warehouse_id, store_locations.warehouse_id, 0) as resolved_warehouse_id'),
            DB::raw('SUM(sales_invoice_items.quantity) as sales_qty')
        )->groupBy('brands.id', 'styles.style_name', DB::raw('COALESCE(stock_entry_items.warehouse_id, store_locations.warehouse_id, 0)'))->get();

        $salesByBrandWh = [];
        $salesPerBrand = [];
        $salesStylesByBrandWh = [];
        $salesStylesPerBrand = [];
        foreach ($salesRows as $r) {
            $bId = (int) $r->brand_id;
            $wId = (int) $r->resolved_warehouse_id;
            if (!in_array($wId, $activeWhIds, true)) {
                $wId = 0;
            }
            $qty = floatval($r->sales_qty);
            $sName = trim((string) ($r->style_name ?? ''));
            $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
            if ($wId === 0 && $qty != 0.0) {
                $hasUnassignedWh = true;
            }
            $salesByBrandWh[$bId][$wId] = ($salesByBrandWh[$bId][$wId] ?? 0) + $qty;
            $salesPerBrand[$bId] = ($salesPerBrand[$bId] ?? 0) + $qty;
            $salesStylesByBrandWh[$bId][$wId][$sKey] = ($salesStylesByBrandWh[$bId][$wId][$sKey] ?? 0) + $qty;
            $salesStylesPerBrand[$bId][$sKey] = ($salesStylesPerBrand[$bId][$sKey] ?? 0) + $qty;
        }

        if ($hasUnassignedWh && !$warehouseIdFilter) {
            $warehouses[] = [
                'id' => 0,
                'name' => 'Unassigned',
                'label' => 'Unassigned',
            ];
        }

        $returnData = $this->getStockInwardReturnsWithStylesPerBrand(
            $brandIdFilter,
            $storeIdFilter,
            $warehouseIdFilter,
            $storeTypeIdFilter,
            fn ($q) => $q->whereBetween('credit_notes.note_date', [$fromDate, $toDate])
        );
        $returnPerBrand = $returnData['totals'];
        $returnStylesPerBrand = $returnData['styles'];

        $currentStockQuery = DB::table('stock_entry_items')
            ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
            ->leftJoin('brands', $brandJoin('stock_entry_items'))
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->whereNull('stock_entry_items.deleted_at');

        if ($brandIdFilter) {
            $currentStockQuery->where('brands.id', $brandIdFilter);
        }
        if ($storeIdFilter) {
            $currentStockQuery->where('stock_entry_items.store_location_id', $storeIdFilter);
        }
        if ($warehouseIdFilter) {
            $currentStockQuery->where('stock_entry_items.warehouse_id', $warehouseIdFilter);
        }
        if ($storeTypeIdFilter) {
            $this->applyFgStoreTypeFilter($currentStockQuery, $storeTypeIdFilter);
        }

        $currentStockRows = $currentStockQuery->select(
            'brands.id as brand_id',
            'styles.style_name',
            DB::raw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as total_qty'),
            DB::raw('SUM(CASE WHEN (stock_entry_items.qty_in - stock_entry_items.qty_out) > 0 THEN (stock_entry_items.qty_in - stock_entry_items.qty_out) * COALESCE(stock_entry_items.price, 0) ELSE 0 END) as total_value'),
            DB::raw('SUM(CASE WHEN (stock_entry_items.qty_in - stock_entry_items.qty_out) > 0 AND COALESCE(stock_entry_items.price, 0) > 0 THEN (stock_entry_items.qty_in - stock_entry_items.qty_out) ELSE 0 END) as priced_qty')
        )->groupBy('brands.id', 'styles.style_name')->get();
        $currentStockPerBrand = [];
        $currentStockStylesPerBrand = [];
        $currentStockValuePerBrand = [];
        $currentStockPricedQtyPerBrand = [];
        foreach ($currentStockRows as $r) {
            $bId = (int) $r->brand_id;
            $qty = floatval($r->total_qty);
            $sName = trim((string) ($r->style_name ?? ''));
            $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
            $currentStockPerBrand[$bId] = ($currentStockPerBrand[$bId] ?? 0) + $qty;
            $currentStockStylesPerBrand[$bId][$sKey] = ($currentStockStylesPerBrand[$bId][$sKey] ?? 0) + $qty;
            $currentStockValuePerBrand[$bId] = ($currentStockValuePerBrand[$bId] ?? 0) + floatval($r->total_value ?? 0);
            $currentStockPricedQtyPerBrand[$bId] = ($currentStockPricedQtyPerBrand[$bId] ?? 0) + floatval($r->priced_qty ?? 0);
        }

        $inwardFromDateTillNowQuery = DB::table('stock_entry_items')
            ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
            ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
            ->leftJoin('brands', $brandJoin('stock_entry_items'))
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->where('stock_entry_items.qty_in', '>', 0)
            ->whereNull('stock_entry_items.deleted_at')
            ->where(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), '>=', $fromDate);

        if ($brandIdFilter) {
            $inwardFromDateTillNowQuery->where('brands.id', $brandIdFilter);
        }
        if ($storeIdFilter) {
            $inwardFromDateTillNowQuery->where('stock_entry_items.store_location_id', $storeIdFilter);
        }
        if ($warehouseIdFilter) {
            $inwardFromDateTillNowQuery->where('stock_entry_items.warehouse_id', $warehouseIdFilter);
        }
        if ($storeTypeIdFilter) {
            $this->applyFgStoreTypeFilter($inwardFromDateTillNowQuery, $storeTypeIdFilter);
        }
        $inwardTillNowRows = $inwardFromDateTillNowQuery->select(
            'brands.id as brand_id',
            'styles.style_name',
            DB::raw('SUM(stock_entry_items.qty_in) as inward_qty')
        )->groupBy('brands.id', 'styles.style_name')->get();
        $inwardTillNowPerBrand = [];
        $inwardTillNowStylesPerBrand = [];
        foreach ($inwardTillNowRows as $r) {
            $bId = (int) $r->brand_id;
            $qty = floatval($r->inward_qty);
            $sName = trim((string) ($r->style_name ?? ''));
            $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
            $inwardTillNowPerBrand[$bId] = ($inwardTillNowPerBrand[$bId] ?? 0) + $qty;
            $inwardTillNowStylesPerBrand[$bId][$sKey] = ($inwardTillNowStylesPerBrand[$bId][$sKey] ?? 0) + $qty;
        }

        $salesFromDateTillNowQuery = DB::table('sales_invoice_items')
            ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
            ->leftJoin('stock_entry_items', 'sales_invoice_items.stock_entry_item_id', '=', 'stock_entry_items.id')
            ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
            ->leftJoin('brands', function ($join) {
                $join->on(function ($query) {
                    $query->on('stock_entry_items.brand_id', '=', 'brands.id')
                        ->orOn(function ($sub) {
                            $sub->whereNull('stock_entry_items.brand_id')
                                ->on('sales_invoice_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                                ->whereRaw("NOT EXISTS (
                                    SELECT 1 FROM brands b2 
                                    WHERE sales_invoice_items.art_no LIKE CONCAT(b2.code, '%') 
                                    AND LENGTH(b2.code) > LENGTH(brands.code)
                                )");
                        });
                });
            })
            ->whereNull('sales_invoices.deleted_at')
            ->whereNull('sales_invoice_items.deleted_at')
            ->where('sales_invoices.inv_date', '>=', $fromDate);

        if ($brandIdFilter) {
            $salesFromDateTillNowQuery->where('brands.id', $brandIdFilter);
        }
        if ($storeIdFilter) {
            $salesFromDateTillNowQuery->where('stock_entry_items.store_location_id', $storeIdFilter);
        }
        if ($warehouseIdFilter) {
            $salesFromDateTillNowQuery->where('stock_entry_items.warehouse_id', $warehouseIdFilter);
        }
        if ($storeTypeIdFilter) {
            $salesFromDateTillNowQuery->whereRaw('COALESCE(stock_entry_items.store_type_id, sales_invoices.store_id) = ?', [$storeTypeIdFilter]);
        }
        $salesTillNowRows = $salesFromDateTillNowQuery->select(
            'brands.id as brand_id',
            'styles.style_name',
            DB::raw('SUM(sales_invoice_items.quantity) as sales_qty')
        )->groupBy('brands.id', 'styles.style_name')->get();
        $salesTillNowPerBrand = [];
        $salesTillNowStylesPerBrand = [];
        foreach ($salesTillNowRows as $r) {
            $bId = (int) $r->brand_id;
            $qty = floatval($r->sales_qty);
            $sName = trim((string) ($r->style_name ?? ''));
            $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
            $salesTillNowPerBrand[$bId] = ($salesTillNowPerBrand[$bId] ?? 0) + $qty;
            $salesTillNowStylesPerBrand[$bId][$sKey] = ($salesTillNowStylesPerBrand[$bId][$sKey] ?? 0) + $qty;
        }

        $returnsTillNowData = $this->getStockInwardReturnsWithStylesPerBrand(
            $brandIdFilter,
            $storeIdFilter,
            $warehouseIdFilter,
            $storeTypeIdFilter,
            fn ($q) => $q->where('credit_notes.note_date', '>=', $fromDate)
        );
        $returnsTillNowPerBrand = $returnsTillNowData['totals'];
        $returnsTillNowStylesPerBrand = $returnsTillNowData['styles'];

        $rows = [];
        $totals = [
            'op_stock' => 0,
            'inward_by_wh' => [],
            'sales_by_wh' => [],
            'closing' => 0,
            'sales_return' => 0,
            'net_closing' => 0,
            'net_total' => 0,
        ];

        foreach ($warehouses as $wh) {
            $totals['inward_by_wh'][$wh['id']] = 0;
            $totals['sales_by_wh'][$wh['id']] = 0;
        }

        foreach ($brands as $brand) {
            $bId = (int) $brand->id;
            $currStock = floatval($currentStockPerBrand[$bId] ?? 0);
            $inwardTillNow = floatval($inwardTillNowPerBrand[$bId] ?? 0);
            $salesTillNow = floatval($salesTillNowPerBrand[$bId] ?? 0);
            $returnsTillNow = floatval($returnsTillNowPerBrand[$bId] ?? 0);

            $opStock = max(0, $currStock - $inwardTillNow + $salesTillNow - $returnsTillNow);
            $inwardTotal = floatval($inwardPerBrand[$bId] ?? 0);
            $salesTotal = floatval($salesPerBrand[$bId] ?? 0);
            $closing = $opStock + $inwardTotal - $salesTotal;
            $salesReturn = floatval($returnPerBrand[$bId] ?? 0);
            $netClosing = $closing + $salesReturn;

            if ($opStock == 0 && $inwardTotal == 0 && $salesTotal == 0 && $closing == 0 && $salesReturn == 0 && $netClosing == 0) {
                continue;
            }

            $cleanStyles = function (array $styleMap): array {
                $out = [];
                foreach ($styleMap as $sName => $sQty) {
                    if (round((float) $sQty, 0) != 0) {
                        $out[$sName] = (float) $sQty;
                    }
                }
                arsort($out);
                return $out;
            };

            $allBrandStyleKeys = array_unique(array_merge(
                array_keys($currentStockStylesPerBrand[$bId] ?? []),
                array_keys($inwardTillNowStylesPerBrand[$bId] ?? []),
                array_keys($salesTillNowStylesPerBrand[$bId] ?? []),
                array_keys($returnsTillNowStylesPerBrand[$bId] ?? []),
                array_keys($inwardStylesPerBrand[$bId] ?? []),
                array_keys($salesStylesPerBrand[$bId] ?? []),
                array_keys($returnStylesPerBrand[$bId] ?? [])
            ));
            $opStyleMap = [];
            $closingStyleMap = [];
            $netClosingStyleMap = [];
            foreach ($allBrandStyleKeys as $sKey) {
                $cs = floatval($currentStockStylesPerBrand[$bId][$sKey] ?? 0);
                $itn = floatval($inwardTillNowStylesPerBrand[$bId][$sKey] ?? 0);
                $stn = floatval($salesTillNowStylesPerBrand[$bId][$sKey] ?? 0);
                $rtn = floatval($returnsTillNowStylesPerBrand[$bId][$sKey] ?? 0);
                $inP = floatval($inwardStylesPerBrand[$bId][$sKey] ?? 0);
                $saP = floatval($salesStylesPerBrand[$bId][$sKey] ?? 0);
                $retP = floatval($returnStylesPerBrand[$bId][$sKey] ?? 0);
                $opS = $cs - $itn + $stn - $rtn;
                $clS = $opS + $inP - $saP;
                $netClS = $clS + $retP;
                $opStyleMap[$sKey] = $opS;
                $closingStyleMap[$sKey] = $clS;
                $netClosingStyleMap[$sKey] = $netClS;
            }

            $brandInwardWh = [];
            $brandSalesWh = [];
            $brandInwardStylesWh = [];
            $brandSalesStylesWh = [];
            foreach ($warehouses as $wh) {
                $wId = $wh['id'];
                $inQty = floatval($inwardByBrandWh[$bId][$wId] ?? 0);
                $saQty = floatval($salesByBrandWh[$bId][$wId] ?? 0);
                $brandInwardWh[$wId] = $inQty;
                $brandSalesWh[$wId] = $saQty;
                $brandInwardStylesWh[$wId] = $cleanStyles($inwardStylesByBrandWh[$bId][$wId] ?? []);
                $brandSalesStylesWh[$wId] = $cleanStyles($salesStylesByBrandWh[$bId][$wId] ?? []);
                $totals['inward_by_wh'][$wId] += $inQty;
                $totals['sales_by_wh'][$wId] += $saQty;
            }

            $brandPricedQty = floatval($currentStockPricedQtyPerBrand[$bId] ?? 0);
            $brandAvgPrice = $brandPricedQty > 0 ? (floatval($currentStockValuePerBrand[$bId] ?? 0) / $brandPricedQty) : 0;
            $netTotalAmount = $netClosing * $brandAvgPrice;

            $totals['op_stock'] += $opStock;
            $totals['closing'] += $closing;
            $totals['sales_return'] += $salesReturn;
            $totals['net_closing'] += $netClosing;
            $totals['net_total'] += $netTotalAmount;

            $rows[] = [
                'brand_name' => $brand->brand_name,
                'op_stock' => $opStock,
                'op_stock_styles' => $cleanStyles($opStyleMap),
                'inward_by_wh' => $brandInwardWh,
                'inward_styles_by_wh' => $brandInwardStylesWh,
                'sales_by_wh' => $brandSalesWh,
                'sales_styles_by_wh' => $brandSalesStylesWh,
                'closing' => $closing,
                'closing_styles' => $cleanStyles($closingStyleMap),
                'sales_return' => $salesReturn,
                'sales_return_styles' => $cleanStyles($returnStylesPerBrand[$bId] ?? []),
                'net_closing' => $netClosing,
                'net_closing_styles' => $cleanStyles($netClosingStyleMap),
                'net_total' => $netTotalAmount,
            ];
        }

        $brandName = ($brandIdFilter)
            ? (Brand::find((int) $brandIdFilter)?->brand_name ?? 'All Brands')
            : 'All Brands';
        $warehouseName = ($warehouseIdFilter)
            ? (Warehouse::find((int) $warehouseIdFilter)?->warehouse_name ?? 'All Warehouses')
            : 'All Warehouses';
        $storeName = ($storeIdFilter)
            ? (StoreLocation::find((int) $storeIdFilter)?->store_location ?? 'All Store Locations')
            : 'All Store Locations';
        $storeTypeName = ($storeTypeIdFilter)
            ? (StoreType::find((int) $storeTypeIdFilter)?->store_type_name ?? 'All Store Types')
            : 'All Store Types';

        $meta = [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'brand_name' => $brandName,
            'warehouse_name' => $warehouseName,
            'store_name' => $storeName,
            'store_type_name' => $storeTypeName,
        ];

        return [
            'warehouses' => $warehouses,
            'rows' => $rows,
            'totals' => $totals,
            'meta' => $meta,
        ];
    }

    public function getJobCardTrackingDetails($id)
    {
        $jobCard = JobCardEntry::with(['serviceProvider', 'brand'])->find($id);
        if (!$jobCard) {
            return response()->json(['success' => false, 'message' => 'Job Card not found'], 404);
        }

        $receipts = ProductionReceipt::where('job_card_id', $id)
            ->where('status', '!=', 'Cancelled')
            ->with(['warehouse', 'storeLocation', 'employee', 'items.storeLocation'])
            ->orderByDesc('receipt_date')
            ->get();

        $receiptsData = [];
        $cumulativeReceived = 0;
        foreach ($receipts as $r) {
            $rQty = $r->items->sum(function($it) {
                return (float)($it->scan_qty ?: $it->qty_to_receive ?: 0);
            });
            $cumulativeReceived += $rQty;

            $locations = $r->items->map(function($it) {
                return $it->storeLocation?->store_location;
            })->filter()->unique()->values()->toArray();

            $receiptsData[] = [
                'receipt_no' => $r->receipt_no ?: $r->doc_no,
                'receipt_date' => $r->receipt_date ? date('d-m-Y', strtotime($r->receipt_date)) : '-',
                'warehouse' => $r->warehouse?->warehouse_name ?: '-',
                'store_location' => count($locations) > 0 ? implode(', ', $locations) : ($r->storeLocation?->store_location ?: '-'),
                'received_qty' => number_format($rQty, 0),
                'employee' => $r->employee?->name ?: '-',
                'status' => $r->status,
            ];
        }

        $plannedQty = (float)($jobCard->grand_total_qty ?: 0);
        $pendingQty = max(0, $plannedQty - $cumulativeReceived);

        $pendingReasons = JobCardPendingReason::where('job_card_id', $id)->orderByDesc('id')->get();
        $reasonsData = [];
        foreach ($pendingReasons as $pr) {
            $reasonsData[] = [
                'id' => $pr->id,
                'reason' => $pr->reason,
                'qty' => floatval($pr->qty),
                'remarks' => $pr->remarks ?: '-',
                'created_at' => $pr->created_at ? $pr->created_at->format('d-m-Y H:i') : '-',
            ];
        }

        return response()->json([
            'success' => true,
            'job_card' => [
                'id' => $jobCard->id,
                'job_card_no' => $jobCard->job_card_no,
                'job_card_date' => $jobCard->job_card_date ? date('d-m-Y', strtotime($jobCard->job_card_date)) : '-',
                'unit_name' => $jobCard->serviceProvider?->name ?: '-',
                'brand_name' => $jobCard->brand?->brand_name ?: '-',
                'planned_qty' => number_format($plannedQty, 0),
                'received_qty' => number_format($cumulativeReceived, 0),
                'pending_qty' => number_format($pendingQty, 0),
                'raw_pending_qty' => $pendingQty,
                'status' => ($cumulativeReceived >= $plannedQty && $plannedQty > 0) ? 'Fully Received' : (($cumulativeReceived > 0) ? 'Partially Received' : 'Pending'),
            ],
            'receipts' => $receiptsData,
            'pending_reasons' => $reasonsData,
            'reason_options' => JobCardPendingReason::REASONS,
        ]);
    }

    public function saveJobCardTrackingReason(Request $request)
    {
        $request->validate([
            'job_card_id' => 'required|exists:job_card_entries,id',
            'reason' => 'required|string',
            'qty' => 'required|numeric|min:0.01',
            'remarks' => 'nullable|string|max:500',
        ]);

        $jobCard = JobCardEntry::find($request->job_card_id);

        $reason = JobCardPendingReason::create([
            'job_card_id' => $jobCard->id,
            'job_card_no' => $jobCard->job_card_no,
            'reason' => $request->reason,
            'qty' => $request->qty,
            'remarks' => $request->remarks,
            'created_by' => auth()->id(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pending reason logged successfully.',
            'data' => $reason,
        ]);
    }

    public function deleteJobCardTrackingReason($id)
    {
        $reason = JobCardPendingReason::find($id);
        if (!$reason) {
            return response()->json(['success' => false, 'message' => 'Reason not found'], 404);
        }
        $reason->delete();

        return response()->json([
            'success' => true,
            'message' => 'Pending reason removed successfully.',
        ]);
    }

    public function jobCardTrackingPdf($id)
    {
        $jobCard = JobCardEntry::with([
            'purchaseOrder.items.rawMaterial',
            'brand',
            'season',
            'serviceProvider',
            'fabricDetails.quantities',
            'sizeRatio',
            'item',
            'receiptStore',
            'issueItems.rawMaterial'
        ])->findOrFail($id);

        $receipts = ProductionReceipt::with([
            'items.storeLocation',
            'warehouse',
            'storeLocation'
        ])->where('job_card_id', $id)
          ->where('status', '!=', 'Cancelled')
          ->orderBy('receipt_date', 'asc')
          ->get();

        $inwardMap = [];
        $artLocationMap = [];
        $storeLocations = [];
        $warehouses = [];
        $totalInwardedQty = 0;
        $receiptDates = [];

        // Build canonical map between fabric art_no and fg_art_no
        $canonicalMap = [];
        foreach ($jobCard->fabricDetails as $fd) {
            $canonical = strtolower(trim((string)$fd->art_no));
            $fabClean = strtolower(trim((string)$fd->art_no));
            $fgClean = strtolower(trim((string)$fd->fg_art_no));

            if ($fabClean !== '') $canonicalMap[$fabClean] = $canonical;
            if ($fgClean !== '') $canonicalMap[$fgClean] = $canonical;

            $fabNorm = preg_replace('/[^a-z0-9]/', '', $fabClean);
            $fgNorm = preg_replace('/[^a-z0-9]/', '', $fgClean);
            if ($fabNorm !== '') $canonicalMap[$fabNorm] = $canonical;
            if ($fgNorm !== '') $canonicalMap[$fgNorm] = $canonical;
        }

        $resolveArt = function($str) use ($canonicalMap) {
            $clean = strtolower(trim((string)$str));
            $norm = preg_replace('/[^a-z0-9]/', '', $clean);
            return $canonicalMap[$clean] ?? ($canonicalMap[$norm] ?? $clean);
        };

        foreach ($receipts as $rc) {
            if ($rc->receipt_date) {
                $receiptDates[] = date('d-m-Y', strtotime($rc->receipt_date));
            }
            if ($rc->warehouse) {
                $warehouses[] = $rc->warehouse->warehouse_name ?? $rc->warehouse->code;
            }
            if ($rc->storeLocation && !empty($rc->storeLocation->store_location)) {
                $storeLocations[] = $rc->storeLocation->store_location;
            }

            foreach ($rc->items as $it) {
                $rawArt = strtolower(trim((string)$it->art_no));
                $art = $resolveArt($it->art_no);
                $sz = strtolower(trim((string)$it->size));
                $variant = $it->size_variant ?? '';
                $itemCode = $it->item_code ?? '';
                $sleeve = 'FS';
                if (stripos($variant, 'H/S') !== false || stripos($variant, 'HS') !== false || stripos($itemCode, '-HS') !== false || stripos($itemCode, '-H/S') !== false) {
                    $sleeve = 'HS';
                }

                $qty = (float)($it->scan_qty ?? $it->qty_to_receive ?? 0);
                $totalInwardedQty += $qty;

                $artKeys = array_unique(array_filter([$art, $rawArt]));
                foreach ($artKeys as $aKey) {
                    $key = $aKey . '|' . $sleeve . '|' . $sz;
                    $keySlash = $aKey . '|' . ($sleeve === 'FS' ? 'F/S' : 'H/S') . '|' . $sz;
                    $fallbackArtKey = $aKey . '|' . $sz;

                    $inwardMap[$key] = ($inwardMap[$key] ?? 0) + $qty;
                    if ($keySlash !== $key) {
                        $inwardMap[$keySlash] = ($inwardMap[$keySlash] ?? 0) + $qty;
                    }
                    $inwardMap[$fallbackArtKey] = ($inwardMap[$fallbackArtKey] ?? 0) + $qty;
                }

                $loc = $it->storeLocation->store_location ?? ($rc->storeLocation->store_location ?? null);
                if ($loc) {
                    $storeLocations[] = $loc;
                    foreach ($artKeys as $aKey) {
                        $locKeyWithSleeve = $aKey . '|' . $sleeve;
                        $locKeySlash = $aKey . '|' . ($sleeve === 'FS' ? 'F/S' : 'H/S');
                        $locKeyArt = $aKey;

                        if (!isset($artLocationMap[$locKeyWithSleeve])) $artLocationMap[$locKeyWithSleeve] = [];
                        if (!in_array($loc, $artLocationMap[$locKeyWithSleeve])) $artLocationMap[$locKeyWithSleeve][] = $loc;

                        if (!isset($artLocationMap[$locKeySlash])) $artLocationMap[$locKeySlash] = [];
                        if (!in_array($loc, $artLocationMap[$locKeySlash])) $artLocationMap[$locKeySlash][] = $loc;

                        if (!isset($artLocationMap[$locKeyArt])) $artLocationMap[$locKeyArt] = [];
                        if (!in_array($loc, $artLocationMap[$locKeyArt])) $artLocationMap[$locKeyArt][] = $loc;
                    }
                }
            }
        }

        $uniqueLocations = array_values(array_unique(array_filter($storeLocations)));
        $uniqueWarehouses = array_values(array_unique(array_filter($warehouses)));
        $uniqueDates = array_values(array_unique(array_filter($receiptDates)));

        $pendingReasons = JobCardPendingReason::where('job_card_id', $id)->get();

        $pdf = Pdf::loadView('reports.warehouse_report.job_card_tracking_pdf', compact(
            'jobCard',
            'receipts',
            'inwardMap',
            'artLocationMap',
            'uniqueLocations',
            'uniqueWarehouses',
            'uniqueDates',
            'totalInwardedQty',
            'pendingReasons'
        ));
        $pdf->setPaper('A4', 'landscape');

        $filename = 'Job_Card_Tracking_' . str_replace(['/', '\\'], '_', $jobCard->job_card_no) . '.pdf';
        return $pdf->stream($filename);
    }

    /**
     * Build brand-wise finalized FG stock taking summary, chart data, and management insights.
     */
    private function buildBrandwiseFinalizedStockData(Request $request, string $search = ''): array
    {
        $warehouseId = ($request->warehouse_id && $request->warehouse_id !== 'all') ? (int) $request->warehouse_id : null;
        $storeId = ($request->store_id && $request->store_id !== 'all') ? (int) $request->store_id : null;
        $brandId = ($request->brand_id && $request->brand_id !== 'all') ? (int) $request->brand_id : null;
        $sessionMode = $request->input('session_mode', 'latest');
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;

        $sessionsQuery = StockTakingSession::query()
            ->whereNull('deleted_at')
            ->where('status', '!=', 'In Progress')
            ->whereNotNull('completed_at')
            ->whereNotNull('brand_id');

        if ($brandId && $search === '') {
            $sessionsQuery->where('brand_id', $brandId);
        }
        if ($warehouseId) {
            $sessionsQuery->where('warehouse_id', $warehouseId);
        }
        if ($storeId) {
            $sessionsQuery->where('store_location_id', $storeId);
        }
        if ($fromDate && $toDate) {
            $sessionsQuery->whereBetween(DB::raw('DATE(completed_at)'), [$fromDate, $toDate]);
        } elseif ($fromDate) {
            $sessionsQuery->where(DB::raw('DATE(completed_at)'), '>=', $fromDate);
        } elseif ($toDate) {
            $sessionsQuery->where(DB::raw('DATE(completed_at)'), '<=', $toDate);
        }

        $sessions = $sessionsQuery
            ->with('brand')
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->get();

        if ($sessionMode !== 'all') {
            $latestMap = [];
            foreach ($sessions as $s) {
                $key = $s->brand_id . '_' . ($s->warehouse_id ?? 0) . '_' . ($s->store_location_id ?? 0);
                if (!isset($latestMap[$key])) {
                    $latestMap[$key] = $s;
                }
            }
            $targetSessions = array_values($latestMap);
        } else {
            $targetSessions = $sessions->all();
        }

        if (empty($targetSessions)) {
            return [
                'data' => [],
                'summary' => [
                    'brands_count' => 0,
                    'system_qty' => 0,
                    'scanned_qty' => 0,
                    'excess_qty' => 0,
                    'shortage_qty' => 0,
                    'difference_qty' => 0,
                    'final_qty' => 0,
                    'final_value' => 0,
                    'accuracy_pct' => 0,
                    'old_90_qty' => 0,
                    'old_90_value' => 0,
                    'old_90_pct' => 0,
                    'dead_stock_qty' => 0,
                ],
                'chart' => [],
                'insights' => ['No finalized stock-taking sessions found for the selected filters.'],
                'management_decision' => '',
            ];
        }

        $statsBySession = [];
        $uncachedSessions = [];
        foreach ($targetSessions as $sess) {
            $cacheKey = 'finalized_sess_stats_v2_' . $sess->id . '_' . ($sess->updated_at ? $sess->updated_at->timestamp : 0);
            $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
            if (is_array($cached)) {
                $statsBySession[$sess->id] = $cached;
            } else {
                $uncachedSessions[] = $sess;
            }
        }

        if (!empty($uncachedSessions)) {
            $uncachedIds = array_map(fn($s) => $s->id, $uncachedSessions);
            $itemsBySession = \App\Models\StockTakingItem::whereIn('session_id', $uncachedIds)
                ->get()
                ->groupBy('session_id');
            foreach ($uncachedSessions as $sess) {
                $sess->setRelation('items', $itemsBySession->get($sess->id, collect()));
                $stats = FgStockTakingController::computeSummaryStats($sess);
                $statsBySession[$sess->id] = $stats;
                $cacheKey = 'finalized_sess_stats_v2_' . $sess->id . '_' . ($sess->updated_at ? $sess->updated_at->timestamp : 0);
                \Illuminate\Support\Facades\Cache::put($cacheKey, $stats, 600);
            }
        }

        $brandAgg = [];
        foreach ($targetSessions as $sess) {
            if (!$sess->brand || $sess->brand->deleted_at) {
                continue;
            }
            if ($search) {
                $bName = strtolower((string) $sess->brand->brand_name);
                $bCode = strtolower((string) $sess->brand->code);
                $sTerm = strtolower($search);
                if (!str_contains($bName, $sTerm) && !str_contains($bCode, $sTerm)) {
                    continue;
                }
            }

            $stats = $statsBySession[$sess->id] ?? [];
            $bId = (int) $sess->brand_id;

            if (!isset($brandAgg[$bId])) {
                $brandAgg[$bId] = [
                    'brand_id' => $bId,
                    'brand' => $sess->brand->brand_name,
                    'system_qty' => 0.0,
                    'scanned_qty' => 0.0,
                    'excess_qty' => 0.0,
                    'shortage_qty' => 0.0,
                    'final_value' => 0.0,
                    'session_count' => 0,
                    'last_finalized_at' => $sess->completed_at,
                ];
            }

            $brandAgg[$bId]['system_qty'] += (float) ($stats['total_system_qty'] ?? 0);
            $brandAgg[$bId]['scanned_qty'] += (float) ($stats['total_scanned_qty'] ?? 0);
            $brandAgg[$bId]['excess_qty'] += (float) ($stats['excess_qty'] ?? 0);
            $brandAgg[$bId]['shortage_qty'] += (float) ($stats['shortage_qty'] ?? 0);
            $brandAgg[$bId]['final_value'] += (float) ($stats['total_scanned_value'] ?? 0);
            $brandAgg[$bId]['session_count'] += 1;
            if ($sess->completed_at && (!$brandAgg[$bId]['last_finalized_at'] || $sess->completed_at > $brandAgg[$bId]['last_finalized_at'])) {
                $brandAgg[$bId]['last_finalized_at'] = $sess->completed_at;
            }
        }

        // Compute brand-wise old stock (90+ days) & slow/dead stock (60+ days without outward movement)
        $agingByBrand = [];
        $brandIds = array_keys($brandAgg);
        if (!empty($brandIds)) {
            $agingQuery = StockEntryItem::query()
                ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
                ->select(
                    'stock_entry_items.brand_id',
                    'stock_entry_items.art_no',
                    DB::raw('SUM(stock_entry_items.qty_in - COALESCE(stock_entry_items.qty_out, 0)) as current_qty'),
                    DB::raw('SUM((stock_entry_items.qty_in - COALESCE(stock_entry_items.qty_out, 0)) * stock_entry_items.price) as current_value'),
                    DB::raw('SUM(CASE WHEN (stock_entry_items.qty_in - COALESCE(stock_entry_items.qty_out, 0)) > 0 AND DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) >= 90 THEN (stock_entry_items.qty_in - COALESCE(stock_entry_items.qty_out, 0)) ELSE 0 END) as old_90_qty'),
                    DB::raw('SUM(CASE WHEN (stock_entry_items.qty_in - COALESCE(stock_entry_items.qty_out, 0)) > 0 AND DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) >= 90 THEN (stock_entry_items.qty_in - COALESCE(stock_entry_items.qty_out, 0)) * stock_entry_items.price ELSE 0 END) as old_90_value'),
                    DB::raw('MAX(CASE WHEN (stock_entry_items.qty_in - COALESCE(stock_entry_items.qty_out, 0)) > 0 THEN DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) ELSE 0 END) as oldest_days'),
                    DB::raw('DATEDIFF(NOW(), MAX(CASE WHEN stock_entry_items.qty_out > 0 THEN COALESCE(stock_entries.stock_date, stock_entry_items.created_at) ELSE NULL END)) as last_out_days')
                )
                ->where('stock_entry_items.stock_type', 'finished_goods')
                ->whereNull('stock_entry_items.deleted_at')
                ->where(function ($q) {
                    $q->whereNull('stock_entries.id')->orWhereNull('stock_entries.deleted_at');
                })
                ->whereIn('stock_entry_items.brand_id', $brandIds);

            if ($warehouseId) {
                $agingQuery->where('stock_entry_items.warehouse_id', $warehouseId);
            }
            if ($storeId) {
                $agingQuery->where('stock_entry_items.store_location_id', $storeId);
            }

            $artRows = $agingQuery
                ->groupBy('stock_entry_items.brand_id', 'stock_entry_items.art_no')
                ->havingRaw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) > 0')
                ->get();

            foreach ($artRows as $ar) {
                $bId = (int) $ar->brand_id;
                if (!isset($agingByBrand[$bId])) {
                    $agingByBrand[$bId] = [
                        'current_qty' => 0.0,
                        'old_90_qty' => 0.0,
                        'old_90_value' => 0.0,
                        'old_art_count' => 0,
                        'dead_stock_qty' => 0.0,
                        'dead_stock_value' => 0.0,
                        'max_age_days' => 0,
                        'old_articles' => [],
                    ];
                }
                $qty = (float) $ar->current_qty;
                $val = max(0.0, (float) $ar->current_value);
                $artOld90Qty = max(0.0, (float) ($ar->old_90_qty ?? 0));
                $artOld90Val = max(0.0, (float) ($ar->old_90_value ?? 0));
                $age = max(0, (int) $ar->oldest_days);
                $lastOut = $ar->last_out_days !== null ? (int) $ar->last_out_days : null;

                $agingByBrand[$bId]['current_qty'] += $qty;
                if ($age > $agingByBrand[$bId]['max_age_days']) {
                    $agingByBrand[$bId]['max_age_days'] = $age;
                }
                if ($artOld90Qty > 0) {
                    $agingByBrand[$bId]['old_90_qty'] += $artOld90Qty;
                    $agingByBrand[$bId]['old_90_value'] += $artOld90Val;
                    $agingByBrand[$bId]['old_art_count'] += 1;
                    $agingByBrand[$bId]['old_articles'][] = [
                        'art_no' => $ar->art_no ?: '-',
                        'qty' => round($artOld90Qty, 2),
                        'value' => round($artOld90Val, 2),
                        'age_days' => $age,
                        'last_out_days' => $lastOut,
                    ];
                }
                if ($age >= 60 && ($lastOut === null || $lastOut >= 60)) {
                    $agingByBrand[$bId]['dead_stock_qty'] += $qty;
                    $agingByBrand[$bId]['dead_stock_value'] += $val;
                }
            }

            foreach ($agingByBrand as $bId => &$ab) {
                usort($ab['old_articles'], fn($a, $b) => $b['age_days'] <=> $a['age_days']);
                $ab['old_articles'] = array_slice($ab['old_articles'], 0, 10);
            }
            unset($ab);
        }

        $allData = [];
        $totSystem = 0;
        $totScanned = 0;
        $totExcess = 0;
        $totShortage = 0;
        $totValue = 0;
        $totOld90Qty = 0;
        $totOld90Value = 0;
        $totDeadQty = 0;

        foreach ($brandAgg as $row) {
            $sys = (float) $row['system_qty'];
            $scan = (float) $row['scanned_qty'];
            $exc = (float) $row['excess_qty'];
            $shrt = (float) $row['shortage_qty'];
            $diff = $scan - $sys;
            $final = $scan;
            $val = (float) $row['final_value'];
            $acc = $sys > 0 ? round(max(0, (1 - (abs($diff) / $sys)) * 100), 1) : ($scan > 0 ? 100.0 : 0.0);

            $ab = $agingByBrand[$row['brand_id']] ?? null;
            $rawOld90Qty = $ab ? (float) $ab['old_90_qty'] : 0.0;
            $old90Qty = $final > 0 ? min($final, $rawOld90Qty) : $rawOld90Qty;
            $old90Val = $ab ? (float) $ab['old_90_value'] : 0.0;
            $oldArtCount = $ab ? (int) $ab['old_art_count'] : 0;
            $deadQty = $ab ? (float) $ab['dead_stock_qty'] : 0.0;
            $deadVal = $ab ? (float) $ab['dead_stock_value'] : 0.0;
            $maxAgeDays = $ab ? (int) $ab['max_age_days'] : 0;
            $old90Pct = $final > 0 ? min(100.0, round(($old90Qty / $final) * 100, 1)) : 0.0;

            $totSystem += $sys;
            $totScanned += $scan;
            $totExcess += $exc;
            $totShortage += $shrt;
            $totValue += $val;
            $totOld90Qty += $old90Qty;
            $totOld90Value += $old90Val;
            $totDeadQty += $deadQty;

            $allData[] = [
                'brand_id' => $row['brand_id'],
                'brand' => $row['brand'],
                'session_count' => $row['session_count'],
                'last_finalized_at' => $row['last_finalized_at'] ? date('d-m-Y', strtotime($row['last_finalized_at'])) : '-',
                'system_qty' => round($sys, 2),
                'scanned_qty' => round($scan, 2),
                'excess_qty' => round($exc, 2),
                'shortage_qty' => round($shrt, 2),
                'difference_qty' => round($diff, 2),
                'final_qty' => round($final, 2),
                'accuracy_pct' => $acc,
                'final_value' => round($val, 2),
                'old_90_qty' => round($old90Qty, 2),
                'old_90_value' => round($old90Val, 2),
                'old_90_pct' => $old90Pct,
                'old_art_count' => $oldArtCount,
                'dead_stock_qty' => round($deadQty, 2),
                'dead_stock_value' => round($deadVal, 2),
                'max_age_days' => $maxAgeDays,
                'old_articles' => $ab ? $ab['old_articles'] : [],
            ];
        }

        usort($allData, function ($a, $b) {
            return $b['final_qty'] <=> $a['final_qty'];
        });

        $totDiff = $totScanned - $totSystem;
        $totAcc = $totSystem > 0 ? round(max(0, (1 - (abs($totDiff) / $totSystem)) * 100), 1) : ($totScanned > 0 ? 100.0 : 0.0);

        $insights = [];
        $managementDecision = '';
        if (count($allData) > 0) {
            $netSign = $totDiff > 0 ? '+' : '';
            $insights[] = "<strong>Overall reconciliation:</strong> <strong>" . number_format($totScanned) . " pcs</strong> scanned against <strong>" . number_format($totSystem) . " pcs</strong> system stock, achieving <strong>{$totAcc}%</strong> accuracy. Net variance is <strong>{$netSign}" . number_format($totDiff) . " pcs</strong> (Excess: +" . number_format($totExcess) . ", Shortage: -" . number_format($totShortage) . "). Audit variances before posting stock adjustments.";

            $byAccAsc = $allData;
            usort($byAccAsc, fn($a, $b) => $a['accuracy_pct'] <=> $b['accuracy_pct']);
            $weakest = $byAccAsc[0];
            if ($weakest['accuracy_pct'] < 98) {
                $wSign = $weakest['difference_qty'] > 0 ? '+' : '';
                $insights[] = "<strong>Weakest accuracy brand:</strong> <strong>{$weakest['brand']}</strong> recorded <strong>{$weakest['accuracy_pct']}%</strong> accuracy (net variance <strong>{$wSign}" . number_format($weakest['difference_qty']) . " pcs</strong>). Review article-level bin counts, barcode scans, and recent movements.";
            }

            $byShortage = $allData;
            usort($byShortage, fn($a, $b) => $b['shortage_qty'] <=> $a['shortage_qty']);
            $topShortageBrand = null;
            if ($byShortage[0]['shortage_qty'] > 0) {
                $s1 = $byShortage[0];
                $topShortageBrand = $s1['brand'];
                $sNote = "<strong>Shortage concentration:</strong> <strong>{$s1['brand']}</strong> has the largest shortage (<strong>-" . number_format($s1['shortage_qty']) . " pcs</strong>)";
                if (isset($byShortage[1]) && $byShortage[1]['shortage_qty'] > 0) {
                    $sNote .= ", followed by <strong>{$byShortage[1]['brand']}</strong> (<strong>-" . number_format($byShortage[1]['shortage_qty']) . " pcs</strong>)";
                }
                $insights[] = $sNote . ". Audit unbilled dispatches, pending transfers, or missing stock.";
            }

            $byExcess = $allData;
            usort($byExcess, fn($a, $b) => $b['excess_qty'] <=> $a['excess_qty']);
            $topExcessBrand = null;
            if ($byExcess[0]['excess_qty'] > 0) {
                $e1 = $byExcess[0];
                $topExcessBrand = $e1['brand'];
                $eNote = "<strong>Excess concentration:</strong> <strong>{$e1['brand']}</strong> recorded the highest excess (<strong>+" . number_format($e1['excess_qty']) . " pcs</strong>)";
                if (isset($byExcess[1]) && $byExcess[1]['excess_qty'] > 0) {
                    $eNote .= ", followed by <strong>{$byExcess[1]['brand']}</strong> (<strong>+" . number_format($byExcess[1]['excess_qty']) . " pcs</strong>)";
                }
                $insights[] = $eNote . ". Verify unposted production receipts, sales returns, or SKU mismatches.";
            }

            $byAccDesc = $allData;
            usort($byAccDesc, fn($a, $b) => $b['accuracy_pct'] <=> $a['accuracy_pct']);
            $strongest = array_values(array_filter($byAccDesc, fn($r) => $r['accuracy_pct'] >= 98));
            if (count($strongest) >= 2) {
                $insights[] = "<strong>Strongest accuracy:</strong> <strong>{$strongest[0]['brand']}</strong> (<strong>{$strongest[0]['accuracy_pct']}%</strong>) and <strong>{$strongest[1]['brand']}</strong> (<strong>{$strongest[1]['accuracy_pct']}%</strong>) are tightly reconciled and ready for booking and dispatch commitments.";
            } elseif (count($strongest) === 1) {
                $insights[] = "<strong>Strongest accuracy:</strong> <strong>{$strongest[0]['brand']}</strong> achieved <strong>{$strongest[0]['accuracy_pct']}%</strong> accuracy and is ready for immediate dispatch commitments.";
            }

            if ($totScanned > 0 && count($allData) >= 2) {
                $top2 = array_slice($allData, 0, 2);
                $top2Sum = $top2[0]['final_qty'] + $top2[1]['final_qty'];
                $top2Val = $top2[0]['final_value'] + $top2[1]['final_value'];
                $top2Share = round(($top2Sum / $totScanned) * 100, 1);
                $insights[] = "<strong>Stock &amp; value concentration:</strong> <strong>{$top2[0]['brand']}</strong> and <strong>{$top2[1]['brand']}</strong> contribute <strong>" . number_format($top2Sum) . " pcs</strong> (<strong>{$top2Share}%</strong> of finalized stock; <strong>&#8377;" . number_format($top2Val, 2) . "</strong>).";
            } elseif ($totScanned > 0) {
                $insights[] = "<strong>Stock &amp; value concentration:</strong> <strong>{$allData[0]['brand']}</strong> accounts for <strong>" . number_format($allData[0]['final_qty']) . " pcs</strong> (<strong>&#8377;" . number_format($allData[0]['final_value'], 2) . "</strong>) of finalized stock.";
            }

            $byDeadStock = $allData;
            usort($byDeadStock, fn($a, $b) => $b['dead_stock_qty'] <=> $a['dead_stock_qty']);
            if ($byDeadStock[0]['dead_stock_qty'] > 0) {
                $d1 = $byDeadStock[0];
                $deadNote = "<span class=\"badge bg-label-danger me-1\">SLOW / DEAD</span><strong>Zero outward movement (60+ days):</strong> <strong>{$d1['brand']}</strong> has <strong>" . number_format($d1['dead_stock_qty']) . " pcs</strong> (<strong>&#8377;" . number_format($d1['dead_stock_value'], 2) . "</strong>) with no dispatch/sale in 60+ days";
                if (isset($byDeadStock[1]) && $byDeadStock[1]['dead_stock_qty'] > 0) {
                    $d2 = $byDeadStock[1];
                    $deadNote .= ", and <strong>{$d2['brand']}</strong> (<strong>" . number_format($d2['dead_stock_qty']) . " pcs</strong>)";
                }
                $insights[] = $deadNote . ". Hold fresh production and push clearance.";
            }

            $actionParts = [];
            if ($topShortageBrand) {
                $actionParts[] = "assign owners to reconcile <strong>{$topShortageBrand}</strong> shortages";
            }
            if ($topExcessBrand) {
                $actionParts[] = "verify unposted receipts/returns for <strong>{$topExcessBrand}</strong>";
            }
            if (!empty($actionParts)) {
                $managementDecision = ucfirst(implode(', ', $actionParts)) . ", and clear high-accuracy brands for booking and dispatch.";
            } else {
                $managementDecision = "All finalized brands are reconciled with minimal variance; stock figures are cleared for booking and dispatch planning.";
            }
        }

        $totOld90Pct = $totScanned > 0 ? min(100.0, round(($totOld90Qty / $totScanned) * 100, 1)) : 0.0;

        return [
            'data' => $allData,
            'summary' => [
                'brands_count' => count($allData),
                'system_qty' => round($totSystem, 2),
                'scanned_qty' => round($totScanned, 2),
                'excess_qty' => round($totExcess, 2),
                'shortage_qty' => round($totShortage, 2),
                'difference_qty' => round($totDiff, 2),
                'final_qty' => round($totScanned, 2),
                'final_value' => round($totValue, 2),
                'accuracy_pct' => $totAcc,
                'old_90_qty' => round($totOld90Qty, 2),
                'old_90_value' => round($totOld90Value, 2),
                'old_90_pct' => $totOld90Pct,
                'dead_stock_qty' => round($totDeadQty, 2),
            ],
            'chart' => array_map(function ($r) {
                return [
                    'brand_id' => $r['brand_id'],
                    'brand' => $r['brand'],
                    'system_qty' => $r['system_qty'],
                    'final_qty' => $r['final_qty'],
                    'old_90_qty' => $r['old_90_qty'],
                    'old_90_pct' => $r['old_90_pct'],
                ];
            }, $allData),
            'insights' => $insights,
            'management_decision' => $managementDecision,
        ];
    }

    /**
     * Export Brandwise Finalized Stock Report as PDF including KPIs, table, and Management Interpretation.
     */
    public function exportBrandwiseFinalizedStockPdf(Request $request)
    {
        $result = $this->buildBrandwiseFinalizedStockData($request);

        $brandName = ($request->brand_id && $request->brand_id !== 'all')
            ? (Brand::find((int) $request->brand_id)?->brand_name ?? 'All Brands')
            : 'All Brands';
        $warehouseName = ($request->warehouse_id && $request->warehouse_id !== 'all')
            ? (Warehouse::find((int) $request->warehouse_id)?->warehouse_name ?? 'All Warehouses')
            : 'All Warehouses';
        $storeName = ($request->store_id && $request->store_id !== 'all')
            ? (StoreLocation::find((int) $request->store_id)?->store_location ?? 'All Store Locations')
            : 'All Store Locations';
        $sessionModeLabel = ($request->input('session_mode', 'latest') === 'all')
            ? 'All Finalized Sessions in Range'
            : 'Latest Snapshot (Per Brand & Location)';
        $dateRangeLabel = ($request->from_date || $request->to_date)
            ? trim(($request->from_date ?: 'Start') . ' to ' . ($request->to_date ?: 'Today'))
            : 'All Dates';

        $pdf = Pdf::loadView('reports.warehouse_report.brandwise_finalized_stock_pdf', [
            'rows' => $result['data'],
            'summary' => $result['summary'],
            'chart' => $result['chart'],
            'insights' => $result['insights'],
            'managementDecision' => $result['management_decision'] ?? '',
            'filters' => [
                'brand' => $brandName,
                'warehouse' => $warehouseName,
                'store' => $storeName,
                'session_mode' => $sessionModeLabel,
                'date_range' => $dateRangeLabel,
            ],
            'generatedAt' => date('d-m-Y h:i A'),
        ]);
        $pdf->setPaper('A4', 'landscape');

        return $pdf->download('Brandwise_Finalized_Stock_' . date('Ymd_His') . '.pdf');
    }

    /**
     * Aggregate credit note return quantities by brand, resolving brand/stock from either the linked invoice item or directly from the credit note item.
     */
    private function getStockInwardReturnsPerBrand($brandIdFilter, $storeIdFilter, $warehouseIdFilter, ?int $storeTypeIdFilter, callable $dateFilter)
    {
        $query = DB::table('credit_note_items')
            ->join('credit_notes', 'credit_note_items.credit_note_id', '=', 'credit_notes.id')
            ->leftJoin('sales_invoice_items', 'credit_note_items.sales_invoice_item_id', '=', 'sales_invoice_items.id')
            ->leftJoin('stock_entry_items', DB::raw('COALESCE(sales_invoice_items.stock_entry_item_id, credit_note_items.stock_entry_item_id)'), '=', 'stock_entry_items.id')
            ->leftJoin('brands', function ($join) {
                $join->on(function ($q) {
                    $q->on('stock_entry_items.brand_id', '=', 'brands.id')
                        ->orOn(function ($sub) {
                            $sub->whereNull('stock_entry_items.brand_id')
                                ->whereRaw("COALESCE(sales_invoice_items.art_no, credit_note_items.art_no) LIKE CONCAT(brands.code, '%')")
                                ->whereRaw("NOT EXISTS (
                                    SELECT 1 FROM brands b2
                                    WHERE COALESCE(sales_invoice_items.art_no, credit_note_items.art_no) LIKE CONCAT(b2.code, '%')
                                    AND LENGTH(b2.code) > LENGTH(brands.code)
                                )");
                        });
                });
            })
            ->whereNull('credit_notes.deleted_at')
            ->whereNull('credit_note_items.deleted_at')
            ->where(function ($sq) {
                $sq->whereNull('credit_notes.status')
                    ->orWhereRaw('LOWER(credit_notes.status) != ?', ['cancelled']);
            })
            ->where(function ($sq) {
                $sq->whereNull('credit_notes.einvoice_status')
                    ->orWhereRaw('LOWER(credit_notes.einvoice_status) != ?', ['cancelled']);
            });

        $dateFilter($query);

        if ($brandIdFilter) {
            $query->where('brands.id', $brandIdFilter);
        }
        if ($storeIdFilter) {
            $query->where('stock_entry_items.store_location_id', $storeIdFilter);
        }
        if ($warehouseIdFilter) {
            $query->where('stock_entry_items.warehouse_id', $warehouseIdFilter);
        }
        if ($storeTypeIdFilter) {
            $this->applyFgStoreTypeFilter($query, $storeTypeIdFilter);
        }

        return $query->select(
            'brands.id as brand_id',
            DB::raw('SUM(credit_note_items.quantity) as return_qty')
        )->groupBy('brands.id')->pluck('return_qty', 'brand_id');
    }

    /**
     * Aggregate credit note return quantities by brand AND style name.
     */
    private function getStockInwardReturnsWithStylesPerBrand($brandIdFilter, $storeIdFilter, $warehouseIdFilter, ?int $storeTypeIdFilter, callable $dateFilter): array
    {
        $query = DB::table('credit_note_items')
            ->join('credit_notes', 'credit_note_items.credit_note_id', '=', 'credit_notes.id')
            ->leftJoin('sales_invoice_items', 'credit_note_items.sales_invoice_item_id', '=', 'sales_invoice_items.id')
            ->leftJoin('stock_entry_items', DB::raw('COALESCE(sales_invoice_items.stock_entry_item_id, credit_note_items.stock_entry_item_id)'), '=', 'stock_entry_items.id')
            ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
            ->leftJoin('brands', function ($join) {
                $join->on(function ($q) {
                    $q->on('stock_entry_items.brand_id', '=', 'brands.id')
                        ->orOn(function ($sub) {
                            $sub->whereNull('stock_entry_items.brand_id')
                                ->whereRaw("COALESCE(sales_invoice_items.art_no, credit_note_items.art_no) LIKE CONCAT(brands.code, '%')")
                                ->whereRaw("NOT EXISTS (
                                    SELECT 1 FROM brands b2
                                    WHERE COALESCE(sales_invoice_items.art_no, credit_note_items.art_no) LIKE CONCAT(b2.code, '%')
                                    AND LENGTH(b2.code) > LENGTH(brands.code)
                                )");
                        });
                });
            })
            ->whereNull('credit_notes.deleted_at')
            ->whereNull('credit_note_items.deleted_at')
            ->where(function ($sq) {
                $sq->whereNull('credit_notes.status')
                    ->orWhereRaw('LOWER(credit_notes.status) != ?', ['cancelled']);
            })
            ->where(function ($sq) {
                $sq->whereNull('credit_notes.einvoice_status')
                    ->orWhereRaw('LOWER(credit_notes.einvoice_status) != ?', ['cancelled']);
            });

        $dateFilter($query);

        if ($brandIdFilter) {
            $query->where('brands.id', $brandIdFilter);
        }
        if ($storeIdFilter) {
            $query->where('stock_entry_items.store_location_id', $storeIdFilter);
        }
        if ($warehouseIdFilter) {
            $query->where('stock_entry_items.warehouse_id', $warehouseIdFilter);
        }
        if ($storeTypeIdFilter) {
            $this->applyFgStoreTypeFilter($query, $storeTypeIdFilter);
        }

        $rows = $query->select(
            'brands.id as brand_id',
            'styles.style_name',
            DB::raw('SUM(credit_note_items.quantity) as return_qty')
        )->groupBy('brands.id', 'styles.style_name')->get();

        $totals = [];
        $styles = [];
        foreach ($rows as $r) {
            $bId = (int) $r->brand_id;
            $qty = floatval($r->return_qty);
            $sName = trim((string) ($r->style_name ?? ''));
            $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
            $totals[$bId] = ($totals[$bId] ?? 0) + $qty;
            $styles[$bId][$sKey] = ($styles[$bId][$sKey] ?? 0) + $qty;
        }

        return ['totals' => $totals, 'styles' => $styles];
    }

    public function exportBrandwiseStockPdf(Request $request)
    {
        $agingFilter = $request->aging_filter;
        $warehouseId = ($request->warehouse_id && $request->warehouse_id !== 'all') ? $request->warehouse_id : null;
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;

        $applyFilters = function ($q) use ($fromDate, $toDate, $agingFilter, $warehouseId, $request) {
            if ($fromDate || $toDate) {
                if ($fromDate && $toDate) {
                    $q->whereBetween(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), [$fromDate, $toDate]);
                } elseif ($fromDate) {
                    $q->where(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), '>=', $fromDate);
                } elseif ($toDate) {
                    $q->where(DB::raw('DATE(COALESCE(stock_entries.stock_date, stock_entry_items.created_at))'), '<=', $toDate);
                }
            }
            if ($agingFilter === '0-30') {
                $q->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) <= 30');
            } elseif ($agingFilter === '31-60') {
                $q->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) BETWEEN 31 AND 60');
            } elseif ($agingFilter === '61-90') {
                $q->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) BETWEEN 61 AND 90');
            } elseif ($agingFilter === '91+') {
                $q->whereRaw('DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at)) > 90');
            }
            if ($warehouseId) {
                $q->where('stock_entry_items.warehouse_id', $warehouseId);
            }
            if ($request->brand_id) {
                $q->where('brands.id', $request->brand_id);
            }
            if ($request->store_id) {
                $q->where('stock_entry_items.store_location_id', $request->store_id);
            }
        };

        $brandJoin = function ($join) {
            $join->on(function ($q) {
                $q->on('stock_entry_items.brand_id', '=', 'brands.id')
                    ->orOn(function ($sub) {
                        $sub->whereNull('stock_entry_items.brand_id')
                            ->on('stock_entry_items.art_no', 'LIKE', DB::raw("CONCAT(brands.code, '%')"))
                            ->whereRaw("NOT EXISTS (
                                SELECT 1 FROM brands b2 
                                WHERE stock_entry_items.art_no LIKE CONCAT(b2.code, '%') 
                                AND LENGTH(b2.code) > LENGTH(brands.code)
                            )");
                    });
            });
        };

        $sleeveNormalizedSql = "CASE
            WHEN UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, ''))) IN ('FS', 'F/S', 'FULL', 'FULL SLEEVE') THEN 'Full'
            WHEN UPPER(TRIM(COALESCE(stock_entry_items.sleeve_type, ''))) IN ('HS', 'H/S', 'HALF', 'HALF SLEEVE') THEN 'Half'
            ELSE COALESCE(NULLIF(TRIM(stock_entry_items.sleeve_type), ''), '-')
        END";

        $weightedValueSql = "ROUND(
            SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) *
            CASE
                WHEN SUM(CASE WHEN stock_entry_items.qty_in > 0 THEN stock_entry_items.qty_in ELSE 0 END) > 0
                    THEN SUM(CASE WHEN stock_entry_items.qty_in > 0 THEN stock_entry_items.qty_in * stock_entry_items.price ELSE 0 END)
                        / SUM(CASE WHEN stock_entry_items.qty_in > 0 THEN stock_entry_items.qty_in ELSE 0 END)
                WHEN SUM(CASE WHEN stock_entry_items.qty_out > 0 THEN stock_entry_items.qty_out ELSE 0 END) > 0
                    THEN SUM(CASE WHEN stock_entry_items.qty_out > 0 THEN stock_entry_items.qty_out * stock_entry_items.price ELSE 0 END)
                        / SUM(CASE WHEN stock_entry_items.qty_out > 0 THEN stock_entry_items.qty_out ELSE 0 END)
                ELSE 0
            END
        , 2)";

        $itemQuery = StockEntryItem::query()
            ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
            ->leftJoin('brands', $brandJoin)
            ->leftJoin('styles', 'stock_entry_items.style_id', '=', 'styles.id')
            ->select(
                'brands.id as brand_id',
                'brands.brand_name as brand',
                DB::raw('COALESCE(styles.id, 0) as style_id'),
                DB::raw("COALESCE(styles.style_name, '(No Style)') as style_name"),
                'stock_entry_items.art_no',
                DB::raw("{$sleeveNormalizedSql} as sleeve"),
                DB::raw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as item_qty'),
                DB::raw("{$weightedValueSql} as item_value"),
                DB::raw('AVG(DATEDIFF(NOW(), COALESCE(stock_entries.stock_date, stock_entry_items.created_at))) as avg_stock_days')
            )
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->whereNull('stock_entry_items.deleted_at')
            ->whereNotNull('brands.id');
        $applyFilters($itemQuery);
        $itemQuery->groupBy(
            'brands.id',
            'brands.brand_name',
            DB::raw('COALESCE(styles.id, 0)'),
            DB::raw("COALESCE(styles.style_name, '(No Style)')"),
            'stock_entry_items.art_no',
            DB::raw('sleeve')
        )->havingRaw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) > 0');

        $brandRows = DB::query()
            ->fromSub($itemQuery, 'fg')
            ->select(
                'fg.brand_id',
                'fg.brand',
                DB::raw('SUM(fg.item_qty) as total_qty'),
                DB::raw('SUM(fg.item_value) as stock_value'),
                DB::raw('ROUND(AVG(fg.avg_stock_days)) as avg_stock_days')
            )
            ->groupBy('fg.brand_id', 'fg.brand')
            ->orderBy('fg.brand', 'asc')
            ->get();

        $styleBreakdown = [];
        $brandIds = $brandRows->pluck('brand_id')->filter()->values()->all();
        if (!empty($brandIds)) {
            $styleItemQuery = (clone $itemQuery)->whereIn('brands.id', $brandIds);
            $styleRows = DB::query()
                ->fromSub($styleItemQuery, 'fg')
                ->select(
                    'fg.brand_id',
                    'fg.style_name',
                    DB::raw('SUM(fg.item_qty) as style_qty')
                )
                ->groupBy('fg.brand_id', 'fg.style_name')
                ->get();

            $mergedStyles = [];
            foreach ($styleRows as $sr) {
                $sName = trim((string) ($sr->style_name ?? ''));
                $sKey = $sName !== '' ? strtoupper($sName) : 'OTHER';
                $mergedStyles[$sr->brand_id][$sKey] = ($mergedStyles[$sr->brand_id][$sKey] ?? 0.0) + (float) $sr->style_qty;
            }
            foreach ($mergedStyles as $bId => $sMap) {
                $sMap = array_filter($sMap, fn ($v) => round((float) $v, 2) != 0.0);
                arsort($sMap);
                foreach ($sMap as $sName => $sQty) {
                    $styleBreakdown[$bId][] = [
                        'style' => $sName,
                        'qty' => (float) $sQty,
                    ];
                }
            }
        }

        $rows = [];
        $sumQty = 0.0;
        $sumValue = 0.0;
        foreach ($brandRows as $r) {
            $qty = (float) ($r->total_qty ?? 0);
            $val = (float) ($r->stock_value ?? 0);
            if ($qty > 0) {
                $sumQty += $qty;
            }
            if ($val > 0) {
                $sumValue += $val;
            }
            $rows[] = [
                'brand' => $r->brand ?? '-',
                'total_qty' => $qty,
                'styles' => $styleBreakdown[$r->brand_id] ?? [],
                'avg_days_label' => ($r->avg_stock_days !== null && $qty > 0) ? intval($r->avg_stock_days) . ' Days' : '-',
                'stock_value' => $val,
            ];
        }

        $brandLabel = 'All Brands';
        if ($request->brand_id) {
            $brandLabel = Brand::where('id', $request->brand_id)->value('brand_name') ?: 'Selected Brand';
        }
        $periodLabel = ($fromDate && $toDate)
            ? date('d-m-Y', strtotime($fromDate)) . ' to ' . date('d-m-Y', strtotime($toDate))
            : 'All Dates';
        $agingLabel = $agingFilter ? ('Aging: ' . $agingFilter . ' Days') : 'All Aging';

        $meta = [
            'filter_summary' => 'Period: ' . $periodLabel . ' | Brand: ' . $brandLabel . ' | ' . $agingLabel,
            'as_on_date' => $toDate ? date('d M Y', strtotime($toDate)) : date('d M Y'),
            'generated_at' => date('d-m-Y h:i A'),
        ];

        $totals = [
            'total_qty' => number_format($sumQty, 0),
            'stock_value' => '₹ ' . number_format($sumValue, 2),
        ];

        $pdf = Pdf::loadView('reports.warehouse_report.brandwise_stock_pdf', compact('rows', 'meta', 'totals'))
            ->setPaper('a4', 'landscape');

        return $pdf->download('Brandwise_Stock_Report_' . date('Ymd_His') . '.pdf');
    }

    /**
     * Include legacy finished_goods rows where store_type_id is NULL when filtering by FINISHED GOODS (3).
     */
    private function applyFgStoreTypeFilter($query, int $storeTypeId, string $column = 'stock_entry_items.store_type_id'): void
    {
        if ($storeTypeId === 3) {
            $query->where(function ($q) use ($column) {
                $q->where($column, 3)->orWhereNull($column);
            });
        } else {
            $query->where($column, $storeTypeId);
        }
    }
}
