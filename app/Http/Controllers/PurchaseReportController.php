<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;

class PurchaseReportController extends Controller
{
    public function fabricStore(Request $request)
    {
        if ($request->has('export') && $request->export === 'brandwise-minstock-excel') {
            return $this->exportBrandwiseMinStockExcel($request);
        }
        if ($request->has('export') && in_array($request->export, ['casino-po-excel', 'casino-po-merged-excel'])) {
            return $this->exportCasinoPoMergedExcel($request);
        }
        if ($request->has('export') && $request->export === 'casino-po-drilldown-excel') {
            return $this->exportCasinoPoDrilldownExcel($request);
        }
        if ($request->has('export') && $request->export === 'fabric-stock-excel') {
            return $this->exportFabricStockExcel($request);
        }
        if ($request->has('export') && $request->export === 'fabric-stock-pdf') {
            return $this->exportFabricStockPdf($request);
        }
        if ($request->has('export') && $request->export === 'consumption-pdf') {
            return $this->exportFabricConsumptionPdf($request);
        }

        if ($request->ajax() && ($request->has('draw') || ($request->has('report_type') && !$request->has('fetch_report')))) {
            if ($request->report_type === 'stock-report-drilldown') {
                return $this->getStockReportDrilldownData($request);
            }
            if ($request->report_type === 'brandwise-po-drilldown') {
                return $this->getBrandwisePoDrilldownData($request);
            }
            if ($request->report_type === 'casino-po-drilldown') {
                return $this->getCasinoPoDrilldownData($request);
            }
            return $this->getReportJson($request, true);
        }

        if ($request->ajax() && $request->has('fetch_report')) {
            $tabMap = [
                'po-report' => ['reports.purchase_reports._po_supplier_wise', ['qtyLabel' => 'Meters']],
                'stock-report' => ['reports.purchase_reports._stock_report', ['isFabric' => true]],
                'ageing-report' => ['reports.purchase_reports._ageing_report', ['isFabric' => true]],
                'consumption-report' => ['reports.purchase_reports._consumption_report', []],
                'minstock-report' => ['reports.purchase_reports._minstock_report', ['isFabric' => true]],
                'brandwise-minstock-report' => ['reports.purchase_reports._brandwise_minstock_report', []],
                'return-report' => ['reports.purchase_reports._return_report', ['isFabric' => true]],
                'performance-report' => ['reports.purchase_reports._supplier_performance', []],
                'casino-po-report' => ['reports.purchase_reports._casino_po_report', []],
                'supplier-outstanding' => ['reports.purchase_reports._supplier_outstanding', ['storeCategoryId' => 1, 'storeLabel' => 'Fabric Store']],
            ];

            $requestedTab = $request->input('tab');
            if ($requestedTab && isset($tabMap[$requestedTab])) {
                [$viewName, $viewData] = $tabMap[$requestedTab];
                return response()->json([
                    $requestedTab => view($viewName, $viewData)->render(),
                ]);
            }

            $html = [];
            foreach ($tabMap as $tabId => [$viewName, $viewData]) {
                $html[$tabId] = view($viewName, $viewData)->render();
            }

            return response()->json($html);
        }

        $suppliers = Supplier::where('status', 'Active')->get();
        $brands = \App\Models\Brand::active()->orderBy('brand_name', 'asc')->get();
        $styles = \App\Models\Style::where('status', 'Active')->orderBy('style_name', 'asc')->get();
        $artNos = \App\Models\GrnEntryItem::whereNotNull('art_no')->where('art_no', '!=', '')->distinct()->orderBy('art_no', 'asc')->pluck('art_no');
        return view('reports.purchase_reports.fabric_store', compact('suppliers', 'artNos', 'brands', 'styles'));
    }

    public function accessoriesStore(Request $request)
    {
        if ($request->has('export') && $request->export === 'accessories-stock-excel') {
            return $this->exportAccessoriesStockExcel($request);
        }

        if ($request->has('export') && $request->export === 'accessories-stock-pdf') {
            return $this->exportAccessoriesStockPdf($request);
        }
        if ($request->ajax() && ($request->has('draw') || ($request->has('report_type') && !$request->has('fetch_report')))) {
            return $this->getReportJson($request, false);
        }

        if ($request->ajax() && $request->has('fetch_report')) {
            $html = [
                'po-report' => view('reports.purchase_reports._po_supplier_wise', ['qtyLabel' => 'Qty'])->render(),
                'stock-report' => view('reports.purchase_reports._stock_report', ['isFabric' => false, 'storeCategoryId' => 2, 'storeLabel' => 'Accessories Store'])->render(),
                'ageing-report' => view('reports.purchase_reports._ageing_report', ['isFabric' => false])->render(),
                'cost-report' => view('reports.purchase_reports._cost_report')->render(),
                'consumption-report' => view('reports.purchase_reports._accessories_consumption_report')->render(),
                'minstock-report' => view('reports.purchase_reports._minstock_report', ['isFabric' => false])->render(),
                'return-report' => view('reports.purchase_reports._return_report', ['isFabric' => false])->render(),
                'performance-report' => view('reports.purchase_reports._supplier_performance')->render(),
                'supplier-outstanding' => view('reports.purchase_reports._supplier_outstanding', ['storeCategoryId' => 2, 'storeLabel' => 'Accessories Store'])->render(),
            ];

            return response()->json($html);
        }

        $stockBrandIds = DB::table('stock_entry_items as sei')
            ->leftJoin('raw_materials as rm', 'sei.raw_material_id', '=', 'rm.id')
            ->whereNotNull('sei.brand_id')
            ->where('sei.brand_id', '>', 0)
            ->where(function($q) {
                $q->where('sei.store_category_id', 2)
                  ->orWhere('sei.store_type_id', 2)
                  ->orWhere('rm.store_category_id', 2);
            })
            ->whereNull('sei.deleted_at')
            ->pluck('sei.brand_id')
            ->toArray();

        $poBrandIds = DB::table('purchase_order_items as poi')
            ->leftJoin('purchase_orders as po', 'poi.purchase_order_id', '=', 'po.id')
            ->leftJoin('raw_materials as rm', 'poi.raw_material_id', '=', 'rm.id')
            ->whereNotNull('poi.brand_id')
            ->where('poi.brand_id', '>', 0)
            ->where(function($q) {
                $q->where('poi.store_category_id', 2)
                  ->orWhere('po.store_type_id', 2)
                  ->orWhere('rm.store_category_id', 2);
            })
            ->whereNull('poi.deleted_at')
            ->pluck('poi.brand_id')
            ->toArray();

        $accessoriesBrandIds = array_unique(array_merge($stockBrandIds, $poBrandIds));
        $brands = \App\Models\Brand::whereIn('id', $accessoriesBrandIds)->orderBy('brand_name', 'asc')->get();

        $suppliers = Supplier::where('status', 'Active')->get();
        return view('reports.purchase_reports.accessories_store', compact('suppliers', 'brands'));
    }

    public function dhotiesStore(Request $request)
    {
        if ($request->has('export') && $request->export === 'dhoties-stock-excel') {
            return $this->exportDhotiesStockExcel($request);
        }

        if ($request->has('export') && $request->export === 'dhoties-stock-pdf') {
            return $this->exportAccessoriesStockPdf($request, 7, 'DHOTIES STOCK REPORT', 'Dhoties_Stock_Report_');
        }

        if ($request->ajax() && ($request->has('draw') || ($request->has('report_type') && !$request->has('fetch_report')))) {
            return $this->getReportJson($request, false, 7);
        }

        if ($request->ajax() && $request->has('fetch_report')) {
            $html = [
                'po-report' => view('reports.purchase_reports._po_supplier_wise', ['qtyLabel' => 'Qty'])->render(),
                'stock-report' => view('reports.purchase_reports._stock_report', ['isFabric' => false, 'storeCategoryId' => 7, 'storeLabel' => 'Dhoties Store'])->render(),
                'ageing-report' => view('reports.purchase_reports._ageing_report', ['isFabric' => false])->render(),
                'cost-report' => view('reports.purchase_reports._cost_report')->render(),
                'consumption-report' => view('reports.purchase_reports._accessories_consumption_report')->render(),
                'minstock-report' => view('reports.purchase_reports._minstock_report', ['isFabric' => false])->render(),
                'return-report' => view('reports.purchase_reports._return_report', ['isFabric' => false])->render(),
                'performance-report' => view('reports.purchase_reports._supplier_performance')->render(),
                'supplier-outstanding' => view('reports.purchase_reports._supplier_outstanding', ['storeCategoryId' => 7, 'storeLabel' => 'Dhoties Store'])->render(),
            ];

            return response()->json($html);
        }

        $dhotiBrandIds = $this->getMappedStoreBrandIds(7);
        if (empty($dhotiBrandIds)) {
            $dhotiBrandIds = DB::table('stock_entry_items')
                ->whereNotNull('brand_id')
                ->where('brand_id', '>', 0)
                ->where('store_category_id', 7)
                ->whereNull('deleted_at')
                ->distinct()
                ->pluck('brand_id')
                ->toArray();
        }
        $brands = empty($dhotiBrandIds)
            ? collect()
            : \App\Models\Brand::whereIn('id', $dhotiBrandIds)->orderBy('brand_name', 'asc')->get();

        $suppliers = Supplier::where('status', 'Active')->get();
        return view('reports.purchase_reports.dhoties_store', compact('suppliers', 'brands'));
    }

    /**
     * Get brand IDs explicitly mapped to a store category in Brand Master.
     */
    private function getMappedStoreBrandIds(int $storeCategoryId): array
    {
        return DB::table('brand_store_categories')
            ->where('store_category_id', $storeCategoryId)
            ->pluck('brand_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function buildSupplierPerformanceData($suppliers, Request $request)
    {
        $supplierIds = $suppliers->pluck('id')->all();
        if (empty($supplierIds)) {
            return [];
        }

        $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime($request->to_date)) : null;

        $poQuery = PurchaseOrder::with('items')
            ->whereIn('supplier_id', $supplierIds);
        if ($fromDate) {
            $poQuery->where('po_date', '>=', $fromDate);
        }
        if ($toDate) {
            $poQuery->where('po_date', '<=', $toDate);
        }
        $posBySupplier = $poQuery->get()->groupBy('supplier_id');

        $dnQuery = \App\Models\DebitNote::whereIn('supplier_id', $supplierIds);
        if ($fromDate) {
            $dnQuery->where('debit_note_date', '>=', $fromDate);
        }
        if ($toDate) {
            $dnQuery->where('debit_note_date', '<=', $toDate);
        }
        $dnsBySupplier = $dnQuery->orderByDesc('debit_note_date')->get()->groupBy('supplier_id');

        $grnQuery = \App\Models\GrnEntry::with([
            'purchaseInvoice.purchaseOrder',
            'grnEntryItems.purchaseInvoiceItem.purchaseOrderItem.purchaseOrder',
        ])->whereIn('supplier_id', $supplierIds);
        if ($fromDate) {
            $grnQuery->where('grn_date', '>=', $fromDate);
        }
        if ($toDate) {
            $grnQuery->where('grn_date', '<=', $toDate);
        }
        $grnsBySupplier = $grnQuery->get()->groupBy('supplier_id');

        $performanceData = [];
        foreach ($suppliers as $supplier) {
            $pos = $posBySupplier->get($supplier->id, collect());
            $dns = $dnsBySupplier->get($supplier->id, collect());
            $grns = $grnsBySupplier->get($supplier->id, collect());

            $poCount = $pos->count();
            $totalPoValue = (float) $pos->sum('total_amount');
            $orderedQty = (float) $pos->sum(function ($po) {
                $qty = (float) ($po->total_qty ?? 0);
                if ($qty <= 0 && $po->relationLoaded('items')) {
                    $qty = (float) $po->items->sum('quantity');
                }
                return $qty;
            });

            $receivedQty = 0.0;
            $receivedValue = 0.0;
            $rejectedQty = 0.0;
            $rejectedItemCount = 0;
            $deliveredWithDueDate = 0;
            $onTimeCount = 0;
            $delayedCount = 0;
            $totalDelayDays = 0;
            $maxDelayDays = 0;

            foreach ($grns as $grn) {
                $dueDate = $grn->purchaseInvoice?->purchaseOrder?->due_date;
                if (!$dueDate) {
                    foreach ($grn->grnEntryItems as $gItem) {
                        $itemDueDate = $gItem->purchaseInvoiceItem?->purchaseOrderItem?->purchaseOrder?->due_date;
                        if ($itemDueDate) {
                            $dueDate = $itemDueDate;
                            break;
                        }
                    }
                }

                if ($grn->grn_date && $dueDate) {
                    $deliveredWithDueDate++;
                    $grnDate = \Carbon\Carbon::parse($grn->grn_date)->startOfDay();
                    $dueDateCarbon = \Carbon\Carbon::parse($dueDate)->startOfDay();
                    $delayDays = $grnDate->gt($dueDateCarbon) ? $dueDateCarbon->diffInDays($grnDate) : 0;
                    if ($delayDays === 0) {
                        $onTimeCount++;
                    } else {
                        $delayedCount++;
                        $totalDelayDays += $delayDays;
                        $maxDelayDays = max($maxDelayDays, $delayDays);
                    }
                }

                foreach ($grn->grnEntryItems as $gItem) {
                    $receivedQty += (float) ($gItem->qty_received ?? 0);
                    $receivedValue += (float) ($gItem->amount ?? 0);
                    $rejQty = (float) ($gItem->qty_rejected ?? 0);
                    $rejectedQty += $rejQty;
                    $qcStatus = strtolower(trim((string) ($gItem->quality_check_status ?? '')));
                    if ($rejQty > 0 || in_array($qcStatus, ['rejected', 'failed', 'fail'], true)) {
                        $rejectedItemCount++;
                    }
                }
            }

            $dnCount = $dns->count();
            $dnValue = (float) $dns->sum('grand_total');
            $returnRate = $poCount > 0 ? ($dnCount / $poCount) * 100 : 0.0;
            $fulfillmentRate = $orderedQty > 0 ? min(100.0, ($receivedQty / $orderedQty) * 100) : ($receivedQty > 0 ? 100.0 : 0.0);
            $onTimeRate = $deliveredWithDueDate > 0 ? ($onTimeCount / $deliveredWithDueDate) * 100 : null;
            $avgDelayDays = $delayedCount > 0 ? ($totalDelayDays / $delayedCount) : 0.0;

            $rejectionRate = $receivedQty > 0 ? ($rejectedQty / $receivedQty) * 100 : 0.0;
            $qualityPenalty = min(100.0, max($returnRate, $rejectionRate));
            $qualityScore = max(0.0, 100.0 - $qualityPenalty);

            $kpiScore = $onTimeRate !== null
                ? round(($onTimeRate * 0.5) + ($qualityScore * 0.5), 1)
                : round($qualityScore, 1);

            if ($kpiScore >= 90) {
                $kpiGrade = 'A';
                $kpiLabel = 'Excellent';
            } elseif ($kpiScore >= 75) {
                $kpiGrade = 'B';
                $kpiLabel = 'Good';
            } elseif ($kpiScore >= 60) {
                $kpiGrade = 'C';
                $kpiLabel = 'Average';
            } else {
                $kpiGrade = 'D';
                $kpiLabel = 'Poor';
            }

            $correctiveNotes = $dns->map(function ($dn) {
                $parts = array_filter([
                    trim((string) ($dn->reason ?? '')),
                    trim((string) ($dn->remarks ?? '')),
                ]);
                return implode(' - ', $parts);
            })->filter()->unique()->take(2)->implode(' | ');

            if ($poCount > 0 || $dnCount > 0 || $grns->count() > 0) {
                $performanceData[] = [
                    'supplier_name' => $supplier->name,
                    'po_count' => $poCount,
                    'ordered_qty' => round($orderedQty, 2),
                    'total_po_value' => round($totalPoValue, 2),
                    'received_qty' => round($receivedQty, 2),
                    'received_value' => round($receivedValue, 2),
                    'fulfillment_rate' => round($fulfillmentRate, 1),
                    'delivered_count' => $deliveredWithDueDate,
                    'on_time_count' => $onTimeCount,
                    'on_time_rate' => $onTimeRate !== null ? round($onTimeRate, 1) : null,
                    'delayed_count' => $delayedCount,
                    'total_delay_days' => $totalDelayDays,
                    'avg_delay_days' => round($avgDelayDays, 1),
                    'max_delay_days' => $maxDelayDays,
                    'dn_count' => $dnCount,
                    'dn_value' => round($dnValue, 2),
                    'rejected_qty' => round($rejectedQty, 2),
                    'rejected_item_count' => $rejectedItemCount,
                    'return_rate' => number_format($returnRate, 2),
                    'corrective_action' => $correctiveNotes !== '' ? $correctiveNotes : ($rejectedItemCount > 0 ? 'QC Rejection Review Needed' : 'No Issues'),
                    'kpi_score' => $kpiScore,
                    'kpi_grade' => $kpiGrade,
                    'kpi_label' => $kpiLabel,
                ];
            }
        }
        return $performanceData;
    }

    private function getFabricSupplierPerformanceData(Request $request)
    {
        $query = Supplier::with(['purchaseOrders', 'debitNotes', 'storeType'])->where('status', 'Active')->whereHas('storeType', function($q) { $q->where('id', 1); }); 
        if ($request->supplier_id) {
            $query->where('id', $request->supplier_id);
        }
        $suppliers = $query->get();
        return $this->buildSupplierPerformanceData($suppliers, $request);
    }

    private function getAccessoriesSupplierPerformanceData(Request $request, int $storeCategoryId = 2)
    {
        $storeTypeId = ($storeCategoryId === 7) ? 16 : $storeCategoryId;
        $query = Supplier::with(['purchaseOrders', 'debitNotes', 'storeType'])->where('status', 'Active')->whereHas('storeType', function($q) use ($storeTypeId) { $q->where('id', $storeTypeId); }); 
        if ($request->supplier_id) {
            $query->where('id', $request->supplier_id);
        }
        $suppliers = $query->get();
        return $this->buildSupplierPerformanceData($suppliers, $request);
    }

    private function getAverageCostData(Request $request, int $storeCategoryId = 2)
    {
        $query = \App\Models\PurchaseInvoiceItem::with(['rawMaterial', 'purchaseInvoice.supplier'])
            ->whereHas('rawMaterial', function($q) use ($storeCategoryId) {
                $q->where('store_category_id', $storeCategoryId);
            });

        if ($request->from_date) {
            $query->whereHas('purchaseInvoice', function($q) use ($request) {
                $q->whereDate('invoice_date', '>=', date('Y-m-d', strtotime($request->from_date)));
            });
        }
        if ($request->to_date) {
            $query->whereHas('purchaseInvoice', function($q) use ($request) {
                $q->whereDate('invoice_date', '<=', date('Y-m-d', strtotime($request->to_date)));
            });
        }
        if ($request->supplier_id) {
            $query->whereHas('purchaseInvoice', function($q) use ($request) {
                $q->where('supplier_id', $request->supplier_id);
            });
        }
        if ($request->brand_id) {
            $query->where('brand_id', $request->brand_id);
        }

        if ($request->style_id) {
            $query->where('style_id', $request->style_id);
        }

        $items = $query->get();
        $grouped = [];

        foreach ($items as $item) {
            $key = $item->raw_material_id;
            if (!$key) continue;

            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'item_name' => $item->rawMaterial ? $item->rawMaterial->name : 'N/A',
                    'total_qty' => 0,
                    'total_amount' => 0,
                ];
            }

            $grouped[$key]['total_qty'] += $item->quantity;
            $grouped[$key]['total_amount'] += $item->amount;
        }

        $result = [];
        foreach ($grouped as $g) {
            if ($g['total_qty'] > 0) {
                $g['average_cost'] = $g['total_amount'] / $g['total_qty'];
                $result[] = $g;
            }
        }

        return $result;
    }

    private function getPurchaseOrders($storeTypeId, Request $request)
    {
        $query = PurchaseOrder::with(['supplier', 'items.purchaseInvoiceItems'])->where('store_type_id', $storeTypeId);

        if ($request->from_date) {
            $query->whereDate('po_date', '>=', date('Y-m-d', strtotime($request->from_date)));
        }
        if ($request->to_date) {
            $query->whereDate('po_date', '<=', date('Y-m-d', strtotime($request->to_date)));
        }
        if ($request->supplier_id) {
            $query->where('supplier_id', $request->supplier_id);
        }

        $purchaseOrders = $query->get();

        foreach ($purchaseOrders as $po) {
            $po->total_ordered = $po->items->sum('quantity');
            $po->total_received = 0;
            foreach ($po->items as $item) {
                $po->total_received += $item->purchaseInvoiceItems->sum('qty_received');
            }
            $po->total_pending = max(0, $po->total_ordered - $po->total_received);
        }

        return $purchaseOrders;
    }

    private function fetchOutwardByStockItemIds(array $stockItemIds, string $mode, string $fromDate, string $toDateYmd): array
    {
        $totals = [];
        if (empty($stockItemIds)) {
            return $totals;
        }

        $whereDate = function ($query, string $dateExpr) use ($mode, $fromDate, $toDateYmd) {
            if ($mode === 'after') {
                $query->whereRaw("{$dateExpr} > ?", [$toDateYmd]);
            } else {
                $query->whereRaw("{$dateExpr} BETWEEN ? AND ?", [$fromDate, $toDateYmd]);
            }
        };

        foreach (array_chunk($stockItemIds, 5000) as $idChunk) {
            $jcQuery = DB::table('job_card_issue_items as jcii')
                ->join('job_card_entries as jce', 'jcii.job_card_entry_id', '=', 'jce.id')
                ->leftJoin('job_card_fabric_details as jcfd', function ($join) {
                    $join->on('jcii.job_card_article_matrix_id', '=', 'jcfd.id')
                        ->whereNull('jcfd.deleted_at');
                })
                ->whereIn('jcii.stock_entry_item_id', $idChunk)
                ->whereNull('jcii.deleted_at')
                ->whereNull('jce.deleted_at');
            $whereDate($jcQuery, 'DATE(COALESCE(jcfd.stock_date, jce.job_card_date, jcii.created_at))');
            $jcOut = $jcQuery->groupBy('jcii.stock_entry_item_id')
                ->selectRaw('jcii.stock_entry_item_id as item_id, SUM(jcii.qty_issue) as total_qty')
                ->pluck('total_qty', 'item_id');

            foreach ($jcOut as $id => $sum) {
                $totals[$id] = ($totals[$id] ?? 0.0) + (float) $sum;
            }

            $dnQuery = DB::table('debit_note_items as dni')
                ->join('debit_notes as dn', 'dni.debit_note_id', '=', 'dn.id')
                ->whereIn('dni.stock_entry_item_id', $idChunk)
                ->whereNull('dni.deleted_at')
                ->whereNull('dn.deleted_at')
                ->where('dn.status', '!=', 'Cancelled');
            $whereDate($dnQuery, 'DATE(COALESCE(dn.debit_note_date, dni.created_at))');
            $dnOut = $dnQuery->groupBy('dni.stock_entry_item_id')
                ->selectRaw('dni.stock_entry_item_id as item_id, SUM(dni.quantity) as total_qty')
                ->pluck('total_qty', 'item_id');

            foreach ($dnOut as $id => $sum) {
                $totals[$id] = ($totals[$id] ?? 0.0) + (float) $sum;
            }
        }

        return $totals;
    }

    private function getStockData($storeCategoryId, Request $request, $isStockReport = false, $isMinStock = false)
    {
        $relations = ($storeCategoryId == 1 && $isStockReport)
            ? ['item.brand', 'brand', 'style', 'fabricWidth', 'grnEntryItem', 'stockEntry']
            : ['rawMaterial.artNos', 'item.brand', 'brand', 'style', 'color', 'fabricType', 'fabricWidth', 'stockEntry'];
        $query = \App\Models\StockEntryItem::with($relations)
            ->where('stock_type', 'raw_material')
            ->where('store_category_id', $storeCategoryId);

        if ($isStockReport && (int) $storeCategoryId !== 1) {
            $query->whereHas('rawMaterial', function ($q) use ($storeCategoryId) {
                $q->where('store_category_id', $storeCategoryId);
            });
        }

        if ((int) $storeCategoryId === 7) {
            $mappedBrandIds = $this->getMappedStoreBrandIds(7);
            if (!empty($mappedBrandIds)) {
                $query->whereIn('brand_id', $mappedBrandIds);
            }
        }

        if ($request->supplier_id) {
            $query->where(function($outer) use ($request) {
                $outer->whereHas('grnEntryItem.grnEntry', function($q) use ($request) {
                    $q->where('supplier_id', $request->supplier_id);
                })->orWhereHas('stockEntry.grnEntry', function($q) use ($request) {
                    $q->where('supplier_id', $request->supplier_id);
                });
            });
        }

        if ($request->brand_id) {
            $query->where('brand_id', $request->brand_id);
        }

        if ($request->style_id) {
            $query->where('style_id', $request->style_id);
        }

        if ($isMinStock && $request->art_no) {
            $query->where(function($q) use ($request) {
                $q->where('art_no', $request->art_no)
                  ->orWhereHas('rawMaterial.artNos', function($sub) use ($request) {
                      $sub->where('art_no', $request->art_no);
                  });
            });
        }

        $toDate = $request->to_date ? date('Y-m-d 23:59:59', strtotime($request->to_date)) : now();
        $query->where('created_at', '<=', $toDate);
        
        $stockItems = $query->get();

        if ($storeCategoryId == 1 && $isStockReport) {
            $grouped = [];
            $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : date('Y-m-d');
            $toDateYmd = $request->to_date ? date('Y-m-d', strtotime($request->to_date)) : date('Y-m-d');

            $stockItemIds = $stockItems->pluck('id')->all();
            $outwardInPeriodByItem = $this->fetchOutwardByStockItemIds($stockItemIds, 'period', $fromDate, $toDateYmd);
            $outwardAfterToDateByItem = $this->fetchOutwardByStockItemIds($stockItemIds, 'after', $fromDate, $toDateYmd);

            $defaultWidth = \App\Models\FabricSize::where('width', '36')->first();
            $defaultWidthId = $defaultWidth ? (int) $defaultWidth->id : 0;
            $casinoDhotiSetBrand = \App\Models\Brand::whereRaw('UPPER(TRIM(brand_name)) = ?', ['CASINO DHOTI SET'])->first();

            foreach ($stockItems as $item) {
                $brandId = $item->brand_id ?: 0;
                $brandName = 'N/A';
                if ($item->brand) {
                    $brandName = $item->brand->brand_name;
                } elseif ($item->item && $item->item->brand) {
                    $brandName = $item->item->brand->name;
                }

                // Merge CASINO DHOTI SHIRT into CASINO DHOTI SET
                if (strtoupper(trim((string) $brandName)) === 'CASINO DHOTI SHIRT') {
                    $brandName = $casinoDhotiSetBrand ? $casinoDhotiSetBrand->brand_name : 'CASINO DHOTI SET';
                    if ($casinoDhotiSetBrand) {
                        $brandId = (int) $casinoDhotiSetBrand->id;
                    }
                }

                $sizeVal = trim((string) ($item->size ?? ''));
                $widthLabel = $item->fabricWidth
                    ? $item->fabricWidth->width
                    : ($sizeVal !== '' ? $sizeVal : '36');
                $fabricWidthId = $item->fabricWidth ? (int) $item->fabric_width_id : 0;
                if ($fabricWidthId === 0 && $widthLabel === '36' && $defaultWidthId > 0) {
                    $fabricWidthId = $defaultWidthId;
                }
                $key = $brandId . '-' . ($fabricWidthId > 0 ? $fabricWidthId : ('w_' . $widthLabel));

                if (!isset($grouped[$key])) {
                    $grouped[$key] = [
                        'brand_id' => $brandId,
                        'fabric_width_id' => $fabricWidthId,
                        'brand' => $brandName,
                        'width' => $widthLabel,
                        'opening' => 0,
                        'opening_styles' => [],
                        'inward' => 0,
                        'inward_styles' => [],
                        'outward' => 0,
                        'outward_styles' => [],
                        'closing' => 0,
                        'closing_styles' => [],
                        'closing_value' => 0,
                        'average' => 0,
                        'avg_shirts' => 0,
                        'avg_cost' => 0,
                        'closing_cost' => 0
                    ];
                }

            $effectiveOut = (float) ($item->qty_out ?? 0);
                $qty = (float) $item->qty_in - $effectiveOut;
                $outwardInPeriod = (float) ($outwardInPeriodByItem[$item->id] ?? 0.0);
                $outwardAfterToDate = (float) ($outwardAfterToDateByItem[$item->id] ?? 0.0);
                $closingAsOfToDate = $qty + $outwardAfterToDate;
                $rate = ($item->grnEntryItem && (float) $item->grnEntryItem->rate > 0)
                    ? (float) $item->grnEntryItem->rate
                    : (float) ($item->price ?? 0);
                $grouped[$key]['closing_value'] += ($closingAsOfToDate * $rate);
                $date = $item->created_at->format('Y-m-d');

                $styleName = $item->style && trim((string) $item->style->style_name) !== ''
                    ? strtoupper(trim((string) $item->style->style_name))
                    : 'OTHER';

                if ($date < $fromDate) {
                    $openingQty = $closingAsOfToDate + $outwardInPeriod;
                    $grouped[$key]['opening'] += $openingQty;
                    $grouped[$key]['outward'] += $outwardInPeriod;
                    $grouped[$key]['opening_styles'][$styleName] = ($grouped[$key]['opening_styles'][$styleName] ?? 0) + $openingQty;
                    $grouped[$key]['outward_styles'][$styleName] = ($grouped[$key]['outward_styles'][$styleName] ?? 0) + $outwardInPeriod;
                    $grouped[$key]['closing_styles'][$styleName] = ($grouped[$key]['closing_styles'][$styleName] ?? 0) + ($openingQty - $outwardInPeriod);
                } else {
                    $isAdjOutward = $item->stockEntry
                        && $item->stockEntry->entry_type === 'Stock Adjustment'
                        && (float) $item->qty_in <= 0;
                    $periodOut = $isAdjOutward ? (float) ($item->qty_out ?? 0) : $outwardInPeriod;
                    $grouped[$key]['inward'] += $item->qty_in;
                    $grouped[$key]['outward'] += $periodOut;
                    $grouped[$key]['inward_styles'][$styleName] = ($grouped[$key]['inward_styles'][$styleName] ?? 0) + (float) $item->qty_in;
                    $grouped[$key]['outward_styles'][$styleName] = ($grouped[$key]['outward_styles'][$styleName] ?? 0) + $periodOut;
                    $grouped[$key]['closing_styles'][$styleName] = ($grouped[$key]['closing_styles'][$styleName] ?? 0) + ($item->qty_in - $periodOut);
                }
            }

            foreach ($grouped as &$group) {
                $group['closing'] = $group['opening'] + $group['inward'] - $group['outward'];
                $w = trim((string) ($group['width'] ?? ''));
                $avg = ($w === '58') ? 1.5 : (($w === '36') ? 2.5 : 0.0);
                $group['average'] = $avg;
                $group['avg_shirts'] = $avg > 0 ? ($group['closing'] / $avg) : 0.0;
                foreach (['opening_styles', 'inward_styles', 'outward_styles', 'closing_styles'] as $styleBucket) {
                    $group[$styleBucket] = array_filter($group[$styleBucket], function ($val) {
                        return round((float) $val, 2) != 0.0;
                    });
                    arsort($group[$styleBucket]);
                }
            }
            unset($group);

            return array_values(array_filter($grouped, function($g) {
                return round((float) $g['opening'], 2) != 0.0
                    || round((float) $g['inward'], 2) != 0.0
                    || round((float) $g['outward'], 2) != 0.0
                    || round((float) $g['closing'], 2) != 0.0;
            }));
        }

        $grouped = [];
        $hasDateFilter = !empty($request->from_date) || !empty($request->to_date);
        $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : date('Y-m-d');
        $toDateYmd = $request->to_date ? date('Y-m-d', strtotime($request->to_date)) : date('Y-m-d');
        $stockItemIds = $stockItems->pluck('id')->all();
        $outwardInPeriodByItem = $hasDateFilter
            ? $this->fetchOutwardByStockItemIds($stockItemIds, 'period', $fromDate, $toDateYmd)
            : [];
        $outwardAfterToDateByItem = $hasDateFilter
            ? $this->fetchOutwardByStockItemIds($stockItemIds, 'after', $fromDate, $toDateYmd)
            : [];

        foreach ($stockItems as $item) {
            $artNoVal = trim($item->art_no ?? '');
            if (empty($artNoVal) && $item->rawMaterial && $item->rawMaterial->artNos->count() > 0) {
                $artNoVal = $item->rawMaterial->artNos->pluck('art_no')->implode(', ');
            }
            if (empty($artNoVal)) {
                $artNoVal = 'N/A';
            }

            $itemName = 'N/A';
            if ($item->rawMaterial) {
                $itemName = $item->rawMaterial->name;
            } elseif ($item->item) {
                $itemName = $item->item->name;
            } elseif (!empty($item->finished_item_code)) {
                $itemName = $item->finished_item_code;
            }

            $rawMatId = $item->raw_material_id ?: 0;

            if (in_array((int) $storeCategoryId, [2, 7], true) && $isStockReport) {
                if (!$rawMatId && $itemName !== 'N/A') {
                    $foundRm = \App\Models\RawMaterial::where('store_category_id', $storeCategoryId)->where('name', $itemName)->first();
                    if ($foundRm) {
                        $rawMatId = $foundRm->id;
                    }
                }
                $itemKey = $rawMatId > 0 ? ('rm_' . $rawMatId) : ($item->item_id ? ('item_' . $item->item_id) : ('name_' . strtoupper(trim($itemName))));
                $key = ($item->brand_id ?: 0) . '-' . $itemKey;
            } else {
                $key = $artNoVal . '-' . ($item->raw_material_id ?: 0) . '-' . ($item->item_id ?: 0) . '-' . ($item->style_id ?: 0) . '-' . ($item->color_id ?: 0) . '-' . ($item->fabric_type_id ?: 0) . '-' . ($item->size ?: '') . '-' . ($item->brand_id ?: 0) . '-' . ($item->fabric_width_id ?: 0);
            }
            
            if (!isset($grouped[$key])) {
                $brandName = 'N/A';
                if ($item->brand) {
                    $brandName = $item->brand->brand_name;
                } elseif ($item->item && $item->item->brand) {
                    $brandName = $item->item->brand->name;
                }

                $minStock = 0;
                if ($item->rawMaterial) {
                    $minStock = $item->rawMaterial->min_stock;
                } elseif ($item->item) {
                    $minStock = $item->item->min_stock ?? 0;
                }

                $grouped[$key] = [
                    'raw_material_id' => $rawMatId ?: ($item->raw_material_id ?: 0),
                    'item_id' => $item->item_id ?: 0,
                    'brand_id' => $item->brand_id ?: 0,
                    'art_no' => $artNoVal,
                    'brand' => $brandName,
                    'item_name' => $itemName,
                    'style' => $item->style ? $item->style->style_name : 'N/A',
                    'color' => $item->color ? $item->color->color_name : 'N/A',
                    'fabric_type' => $item->fabricType ? $item->fabricType->fabric_type : 'N/A',
                    'width' => $item->fabricWidth ? $item->fabricWidth->width : ($item->size ?: 'N/A'),
                    'min_stock' => $minStock,
                    'opening' => 0,
                    'inward' => 0,
                    'outward' => 0,
                    'closing' => 0,
                    'avg_cost'        => 0,
                    'closing_cost'    => 0,
                ];
            }

            $date = $item->created_at ? $item->created_at->format('Y-m-d') : $fromDate;
            $remarks = strtolower($item->stockEntry ? ($item->stockEntry->remarks ?? '') : '');
            $rawEntryType = strtolower($item->stockEntry ? ($item->stockEntry->entry_type ?? '') : '');
            $isOpeningEntry = str_contains($remarks, 'opening') || str_contains($rawEntryType, 'opening');

            $effectiveOut = (float) ($item->qty_out ?? 0);

            if (!$hasDateFilter) {
                if ($isOpeningEntry) {
                    $grouped[$key]['opening'] += (float) $item->qty_in;
                } else {
                    $grouped[$key]['inward'] += (float) $item->qty_in;
                }
                $grouped[$key]['outward'] += $effectiveOut;
            } else {
                $qty = (float) $item->qty_in - $effectiveOut;
                $outwardInPeriod = (float) ($outwardInPeriodByItem[$item->id] ?? 0.0);
                $outwardAfterToDate = (float) ($outwardAfterToDateByItem[$item->id] ?? 0.0);
                $closingAsOfToDate = $qty + $outwardAfterToDate;

                if ($date < $fromDate || $isOpeningEntry) {
                    $openingQty = $closingAsOfToDate + $outwardInPeriod;
                    $grouped[$key]['opening'] += $openingQty;
                    $grouped[$key]['outward'] += $outwardInPeriod;
                } else {
                    $isAdjOutward = $item->stockEntry
                        && $item->stockEntry->entry_type === 'Stock Adjustment'
                        && (float) $item->qty_in <= 0;
                    $periodOut = $isAdjOutward ? $effectiveOut : $outwardInPeriod;
                    $grouped[$key]['inward'] += (float) $item->qty_in;
                    $grouped[$key]['outward'] += $periodOut;
                }
            }
        }
        $rawMaterialIds = collect($grouped)->pluck('raw_material_id')->filter()->unique()->toArray();
        $avgCosts = [];
        if (!empty($rawMaterialIds)) {
            $costQuery = \App\Models\PurchaseInvoiceItem::whereIn('raw_material_id', $rawMaterialIds);

            if ($request->to_date) {
                $costQuery->whereHas('purchaseInvoice', function($q) use ($request) {
                    $q->whereDate('invoice_date', '<=', date('Y-m-d', strtotime($request->to_date)));
                });
            }

            $costItems = $costQuery->select(
                'raw_material_id',
                DB::raw('SUM(amount) as total_amount'),
                DB::raw('SUM(quantity) as total_qty')
            )->groupBy('raw_material_id')->get();

            foreach ($costItems as $c) {
                $avgCosts[$c->raw_material_id] = $c->total_qty > 0 ? (float) $c->total_amount / (float) $c->total_qty : 0;
            }
        }

        foreach ($grouped as &$group) {
            $group['closing']      = $group['opening'] + $group['inward'] - $group['outward'];
            $avgCost = $avgCosts[$group['raw_material_id']] ?? 0;
            if ($avgCost == 0 && !empty($group['raw_material_id'])) {
                $latestStockPrice = \App\Models\StockEntryItem::where('raw_material_id', $group['raw_material_id'])->where('price', '>', 0)->latest('id')->value('price');
                if ($latestStockPrice) {
                    $avgCost = (float)$latestStockPrice;
                }
            }
            $group['avg_cost']     = $avgCost;
            $group['closing_cost'] = $group['closing'] * $group['avg_cost'];
        }
        unset($group);
        return array_values(array_filter($grouped, function($g) {
            return round((float) $g['opening'], 2) != 0.0
                || round((float) $g['inward'], 2) != 0.0
                || round((float) $g['outward'], 2) != 0.0
                || round((float) $g['closing'], 2) != 0.0;
        }));
    }

    private function getStockAgeingData($storeCategoryId, Request $request)
    {
        $query = \App\Models\StockEntryItem::with([
            'rawMaterial.artNos',
            'item.brand',
            'brand',
            'style',
            'color',
            'fabricType',
            'fabricWidth',
            'grnEntryItem.grnEntry.supplier',
            'stockEntry.grnEntry.supplier',
        ])->where('store_category_id', $storeCategoryId);

        if ($request->supplier_id) {
            $query->where(function($outer) use ($request) {
                $outer->whereHas('grnEntryItem.grnEntry', function($q) use ($request) {
                    $q->where('supplier_id', $request->supplier_id);
                })->orWhereHas('stockEntry.grnEntry', function($q) use ($request) {
                    $q->where('supplier_id', $request->supplier_id);
                });
            });
        }

        if ($request->brand_id) {
            if ($storeCategoryId == 1) {
                $query->whereIn('brand_id', $this->getMergedStockBrandIds((int) $request->brand_id));
            } else {
                $query->where('brand_id', $request->brand_id);
            }
        }

        if ($request->style_id) {
            $query->where('style_id', $request->style_id);
        }

        $toDate = $request->to_date ? date('Y-m-d 23:59:59', strtotime($request->to_date)) : now();
        $query->where('created_at', '<=', $toDate);
        
        $stockItems = $query->get();
        $priorShortages = [];

        $grouped = [];

        foreach ($stockItems as $item) {
            $itemArtNo = trim((string)($item->art_no ?? ''));
            if ($itemArtNo === '' && $item->grnEntryItem) {
                $itemArtNo = trim((string)($item->grnEntryItem->art_no ?? ''));
            }

            $key = ($item->raw_material_id ?: 0) . '-' . ($item->item_id ?: 0) . '-' . ($item->style_id ?: 0) . '-' . ($item->color_id ?: 0) . '-' . ($item->fabric_type_id ?: 0) . '-' . ($item->size ?: '') . '-' . ($item->brand_id ?: 0) . '-' . ($item->fabric_width_id ?: 0) . '-' . strtolower($itemArtNo);
            
            if (!isset($grouped[$key])) {
                $brandName = 'N/A';
                if ($item->brand) {
                    $brandName = $item->brand->brand_name;
                } elseif ($item->item && $item->item->brand) {
                    $brandName = $item->item->brand->name;
                }

                $itemName = 'N/A';
                if ($item->rawMaterial) {
                    $itemName = $item->rawMaterial->name;
                } elseif ($item->item) {
                    $itemName = $item->item->name;
                }

                $grouped[$key] = [
                    'art_no' => ($itemArtNo !== '' && $itemArtNo !== '-') ? $itemArtNo : '-',
                    '_art_nos' => [],
                    '_supplier_names' => [],
                    'brand' => $brandName,
                    'item_name' => $itemName,
                    'style' => $item->style ? $item->style->style_name : '-',
                    'color' => $item->color ? $item->color->color_name : '-',
                    'fabric_type' => $item->fabricType ? $item->fabricType->fabric_type : '-',
                    'width' => $item->fabricWidth ? $item->fabricWidth->width : ($item->size ?: '-'),
                    '0_30' => 0,
                    '31_60' => 0,
                    '61_90' => 0,
                    '91_plus' => 0,
                    'total' => 0,
                ];
            }

            if ($itemArtNo !== '' && $itemArtNo !== '-' && !in_array($itemArtNo, $grouped[$key]['_art_nos'])) {
                $grouped[$key]['_art_nos'][] = $itemArtNo;
            }

            $itemSupplierName = trim((string)($item->grnEntryItem?->grnEntry?->supplier?->name ?? ($item->stockEntry?->grnEntry?->supplier?->name ?? '')));
            if ($itemSupplierName !== '' && $itemSupplierName !== '-' && !in_array($itemSupplierName, $grouped[$key]['_supplier_names'])) {
                $grouped[$key]['_supplier_names'][] = $itemSupplierName;
            }

            $effectiveOut = (float) ($item->qty_out ?? 0);
            $netQty = (float) $item->qty_in - $effectiveOut;
            
            if ($netQty > 0) {
                $targetDate = $request->to_date ? \Carbon\Carbon::parse($request->to_date) : now();
                $itemDate = \Carbon\Carbon::parse($item->created_at);
                $ageInDays = $itemDate->diffInDays($targetDate);

                if ($ageInDays <= 30) {
                    $grouped[$key]['0_30'] += $netQty;
                } elseif ($ageInDays <= 60) {
                    $grouped[$key]['31_60'] += $netQty;
                } elseif ($ageInDays <= 90) {
                    $grouped[$key]['61_90'] += $netQty;
                } else {
                    $grouped[$key]['91_plus'] += $netQty;
                }
                $grouped[$key]['total'] += $netQty;
            }
        }

        return array_values(array_map(function($g) {
            $g['art_no'] = !empty($g['_art_nos']) ? implode(', ', $g['_art_nos']) : ($g['art_no'] ?? '-');
            $g['supplier_name'] = !empty($g['_supplier_names']) ? implode(', ', $g['_supplier_names']) : '-';
            unset($g['_art_nos'], $g['_supplier_names']);
            return $g;
        }, array_filter($grouped, function($g) {
            return $g['total'] > 0;
        })));
    }

    private function getConsumptionData(Request $request)
    {
        $query = DB::table('job_card_entries as jce')
            ->leftJoin('brands as b', 'jce.brand_id', '=', 'b.id')
            ->leftJoin('service_providers as sp', 'jce.service_provider_id', '=', 'sp.id')
            ->leftJoin('fabric_sizes as fs', 'jce.width', '=', 'fs.id')
            ->where('jce.status', '!=', 'cancelled')
            ->whereNotNull('jce.job_card_date')
            ->whereNull('jce.deleted_at');

        if ($request->from_date) {
            $query->whereDate('jce.job_card_date', '>=', date('Y-m-d', strtotime($request->from_date)));
        }
        if ($request->to_date) {
            $query->whereDate('jce.job_card_date', '<=', date('Y-m-d', strtotime($request->to_date)));
        }
        if ($request->brand_id) {
            $query->where('jce.brand_id', $request->brand_id);
        }

        $jobCards = $query->select(
            'jce.id',
            'jce.job_card_date',
            'jce.job_card_no',
            'jce.width',
            'fs.width as fabric_width_label',
            'jce.grand_total_qty',
            'jce.average',
            'jce.status',
            'jce.purchase_order_id',
            'jce.stock_entry_ids',
            'jce.item_id',
            'b.brand_name',
            'sp.name as plant_name'
        )->orderBy('jce.id', 'desc')->get();

        if ($jobCards->isEmpty()) {
            return [];
        }

        $jcIds = $jobCards->pluck('id')->toArray();

        // Bulk load fabric details + summed matrix quantities
        $fabricDetailsByJc = DB::table('job_card_fabric_details as jcfd')
            ->leftJoin(
                DB::raw('(SELECT job_card_fabric_detail_id, SUM(total_qty) as matrix_qty FROM job_card_matrix_quantities WHERE deleted_at IS NULL GROUP BY job_card_fabric_detail_id) as mq'),
                'mq.job_card_fabric_detail_id',
                '=',
                'jcfd.id'
            )
            ->whereIn('jcfd.job_card_entry_id', $jcIds)
            ->whereNull('jcfd.deleted_at')
            ->select(
                'jcfd.id',
                'jcfd.job_card_entry_id',
                'jcfd.art_no',
                'jcfd.mtr',
                'jcfd.used_qty',
                DB::raw('COALESCE(mq.matrix_qty, 0) as matrix_qty')
            )
            ->get()
            ->groupBy('job_card_entry_id');

        // Map fabric_detail_id -> art_no for fast lookup
        $fdArtMap = [];
        $allArtNos = [];
        foreach ($fabricDetailsByJc as $details) {
            foreach ($details as $d) {
                $art = trim((string) ($d->art_no ?? ''));
                $fdArtMap[$d->id] = $art;
                if ($art !== '') {
                    $allArtNos[$art] = true;
                }
            }
        }
        $allArtNos = array_keys($allArtNos);

        // Bulk load issue items with raw_material, stock_entry_item, and direct style
        $issueItemsByJc = DB::table('job_card_issue_items as jcii')
            ->leftJoin('raw_materials as rm', 'jcii.raw_material_id', '=', 'rm.id')
            ->leftJoin('stock_entry_items as sei', 'jcii.stock_entry_item_id', '=', 'sei.id')
            ->leftJoin('styles as st', 'sei.style_id', '=', 'st.id')
            ->whereIn('jcii.job_card_entry_id', $jcIds)
            ->whereNull('jcii.deleted_at')
            ->select(
                'jcii.job_card_entry_id',
                'jcii.job_card_article_matrix_id',
                'jcii.qty_issue',
                'jcii.qty_wastage',
                'jcii.qty_used',
                'jcii.produced_qty',
                'jcii.unit_price',
                'rm.store_category_id as rm_cat_id',
                'rm.code as rm_code',
                'sei.price as sei_price',
                'sei.store_category_id as sei_cat_id',
                'sei.grn_entry_item_id',
                'st.style_name as sei_style_name'
            )
            ->get()
            ->groupBy('job_card_entry_id');

        // Bulk preload fallback styles
        $grnItemIds = [];
        foreach ($issueItemsByJc as $items) {
            foreach ($items as $it) {
                if (empty($it->sei_style_name) && !empty($it->grn_entry_item_id)) {
                    $grnItemIds[$it->grn_entry_item_id] = true;
                }
            }
        }
        $grnStylesById = !empty($grnItemIds)
            ? DB::table('grn_entry_items as gei')
                ->join('purchase_invoice_items as pii', 'gei.purchase_invoice_item_id', '=', 'pii.id')
                ->join('purchase_order_items as poi', 'pii.purchase_order_item_id', '=', 'poi.id')
                ->join('styles as st', 'poi.style_id', '=', 'st.id')
                ->whereIn('gei.id', array_keys($grnItemIds))
                ->pluck('st.style_name', 'gei.id')
            : collect();

        $artStylesByArt = !empty($allArtNos)
            ? DB::table('stock_entry_items as sei')
                ->join('styles as st', 'sei.style_id', '=', 'st.id')
                ->whereIn('sei.art_no', $allArtNos)
                ->whereNotNull('sei.style_id')
                ->whereNull('sei.deleted_at')
                ->select('sei.art_no', 'st.style_name')
                ->get()
                ->groupBy(fn($r) => trim((string) $r->art_no))
            : collect();

        $poIds = $jobCards->pluck('purchase_order_id')->filter()->unique()->values()->toArray();
        $poStylesByPo = !empty($poIds)
            ? DB::table('purchase_order_items as poi')
                ->join('styles as st', 'poi.style_id', '=', 'st.id')
                ->whereIn('poi.purchase_order_id', $poIds)
                ->whereNotNull('poi.style_id')
                ->select('poi.purchase_order_id', 'poi.store_category_id', 'st.style_name')
                ->get()
                ->groupBy('purchase_order_id')
            : collect();

        $itemIds = $jobCards->pluck('item_id')->filter()->unique()->values()->toArray();
        $itemStylesById = !empty($itemIds)
            ? DB::table('items as i')
                ->join('styles as st', 'i.style_id', '=', 'st.id')
                ->whereIn('i.id', $itemIds)
                ->pluck('st.style_name', 'i.id')
            : collect();

        // Bulk preload fallback prices for stock_entry_ids and purchase_order_id
        $parseSeIds = function ($raw): array {
            if (empty($raw)) {
                return [];
            }
            $ids = is_array($raw) ? $raw : json_decode((string) $raw, true);
            if (is_string($ids)) {
                $ids = json_decode($ids, true) ?: [$ids];
            }
            if (!is_array($ids)) {
                return is_numeric($raw) ? [(int) $raw] : [];
            }
            $out = [];
            foreach ($ids as $idStr) {
                $seId = strpos((string) $idStr, '::') !== false ? explode('::', (string) $idStr)[0] : $idStr;
                if ($seId && is_numeric($seId)) {
                    $out[] = (int) $seId;
                }
            }
            return $out;
        };

        $allSeIds = [];
        foreach ($jobCards as $jc) {
            foreach ($parseSeIds($jc->stock_entry_ids) as $seId) {
                $allSeIds[$seId] = true;
            }
        }
        $sePricesBySeArt = !empty($allSeIds)
            ? DB::table('stock_entry_items')
                ->whereIn('stock_entry_id', array_keys($allSeIds))
                ->where('price', '>', 0)
                ->whereNull('deleted_at')
                ->select('stock_entry_id', 'art_no', 'price')
                ->get()
                ->groupBy(fn($r) => $r->stock_entry_id . '::' . trim((string) $r->art_no))
            : collect();

        $poPricesByPoArt = !empty($poIds)
            ? DB::table('purchase_invoices as pi')
                ->join('grn_entries as ge', 'ge.purchase_invoice_id', '=', 'pi.id')
                ->join('grn_entry_items as gei', 'gei.grn_entry_id', '=', 'ge.id')
                ->leftJoin('purchase_invoice_items as pii', 'gei.purchase_invoice_item_id', '=', 'pii.id')
                ->whereIn('pi.purchase_order_id', $poIds)
                ->select('pi.purchase_order_id', 'gei.art_no', DB::raw('COALESCE(pii.rate, gei.rate, 0) as price'))
                ->get()
                ->groupBy(fn($r) => $r->purchase_order_id . '::' . trim((string) $r->art_no))
            : collect();

        $consumptionData = [];

        foreach ($jobCards as $jc) {
            $garments = floatval($jc->grand_total_qty);
            $jcIssueItems = $issueItemsByJc->get($jc->id) ?? collect();
            $jcFabricDetails = $fabricDetailsByJc->get($jc->id) ?? collect();

            $wastage = floatval($jcIssueItems->sum('qty_wastage'));
            $usedFromItems = floatval($jcIssueItems->sum('qty_used'));
            $issueFromItems = floatval($jcIssueItems->sum('qty_issue'));
            $usedFromFd = floatval($jcFabricDetails->sum('used_qty'));
            $allocatedMtr = floatval($jcFabricDetails->sum('mtr'));

            if ($usedFromItems > 0) {
                $fabricUsed = $usedFromItems;
            } elseif ($issueFromItems > 0) {
                $fabricUsed = max(0, $issueFromItems - $wastage);
            } elseif ($usedFromFd > 0) {
                $fabricUsed = max(0, $usedFromFd - $wastage);
            } else {
                $fabricUsed = max(0, ($garments * floatval($jc->average)) - $wastage);
            }

            $issueMtrs = $issueFromItems > 0 ? $issueFromItems : $allocatedMtr;
            $totalFabric = $fabricUsed + $wastage;
            $average = $garments > 0 ? round($totalFabric / $garments, 2) : floatval($jc->average);

            if ($garments > 0 && $totalFabric > 0) {
                // Resolve style name
                $styleName = 'N/A';
                foreach ($jcIssueItems as $it) {
                    if (!empty($it->sei_style_name) && trim((string) $it->sei_style_name) !== '') {
                        $styleName = trim((string) $it->sei_style_name);
                        break;
                    }
                    if (!empty($it->grn_entry_item_id) && $grnStylesById->has($it->grn_entry_item_id)) {
                        $styleName = trim((string) $grnStylesById->get($it->grn_entry_item_id));
                        break;
                    }
                }
                if ($styleName === 'N/A') {
                    foreach ($jcFabricDetails as $fd) {
                        $art = trim((string) ($fd->art_no ?? ''));
                        if ($art !== '' && $artStylesByArt->has($art)) {
                            $styleName = trim((string) $artStylesByArt->get($art)->first()->style_name);
                            break;
                        }
                    }
                }
                if ($styleName === 'N/A' && $jc->purchase_order_id && $poStylesByPo->has($jc->purchase_order_id)) {
                    $poStyles = $poStylesByPo->get($jc->purchase_order_id);
                    $matchPo = $poStyles->firstWhere('store_category_id', 1) ?: $poStyles->first();
                    if ($matchPo) {
                        $styleName = trim((string) $matchPo->style_name);
                    }
                }
                if ($styleName === 'N/A' && $jc->item_id && $itemStylesById->has($jc->item_id)) {
                    $styleName = trim((string) $itemStylesById->get($jc->item_id));
                }

                // Compute fabric consumption Cost/Pc
                $artTotalMap = [];
                foreach ($jcFabricDetails as $fd) {
                    $art = trim((string) ($fd->art_no ?? ''));
                    if ($art !== '') {
                        $artTotalMap[$art] = ($artTotalMap[$art] ?? 0) + floatval($fd->matrix_qty);
                    }
                }

                $fabricIssueItems = $jcIssueItems->filter(function ($it) {
                    if ($it->rm_cat_id && $it->rm_cat_id != 1) {
                        return false;
                    }
                    if ($it->sei_cat_id && $it->sei_cat_id != 1) {
                        return false;
                    }
                    return true;
                });

                $dhotiIssueItems = $jcIssueItems->filter(function ($it) {
                    return (int) ($it->rm_cat_id ?? 0) === 7 || (int) ($it->sei_cat_id ?? 0) === 7;
                });

                $accIssueItems = $jcIssueItems->filter(function ($it) {
                    $rmCat = (int) ($it->rm_cat_id ?? 0);
                    $seiCat = (int) ($it->sei_cat_id ?? 0);
                    $isDhoti = $rmCat === 7 || $seiCat === 7;
                    if ($isDhoti) {
                        return false;
                    }
                    $hasNonFabricCat = ($rmCat && $rmCat !== 1) || ($seiCat && $seiCat !== 1);
                    $notFabricRm = !$rmCat || $rmCat !== 1;
                    $notFabricSei = !$seiCat || $seiCat !== 1;
                    return $hasNonFabricCat && $notFabricRm && $notFabricSei;
                });

                $jcSeIds = $parseSeIds($jc->stock_entry_ids);
                $totalCost = $this->computeIssueItemsCost(
                    $fabricIssueItems,
                    $fdArtMap,
                    $artTotalMap,
                    $garments,
                    $jcSeIds,
                    $sePricesBySeArt,
                    $poPricesByPoArt,
                    $jc->purchase_order_id ? (int) $jc->purchase_order_id : null,
                    true
                );
                $rmTotalCost = $this->computeIssueItemsCost(
                    $accIssueItems,
                    $fdArtMap,
                    $artTotalMap,
                    $garments,
                    $jcSeIds,
                    $sePricesBySeArt,
                    $poPricesByPoArt,
                    $jc->purchase_order_id ? (int) $jc->purchase_order_id : null,
                    false
                );
                $dhotiTotalCost = $this->computeIssueItemsCost(
                    $dhotiIssueItems,
                    $fdArtMap,
                    $artTotalMap,
                    $garments,
                    $jcSeIds,
                    $sePricesBySeArt,
                    $poPricesByPoArt,
                    $jc->purchase_order_id ? (int) $jc->purchase_order_id : null,
                    false
                );

                $costPerPc = round($totalCost / $garments, 2);
                $rmCostPerPc = round($rmTotalCost / $garments, 2);
                $dhotiCostPerPc = round($dhotiTotalCost / $garments, 2);

                $rawWidth = trim((string) ($jc->width ?? ''));
                $widthLabel = '-';
                if ($rawWidth !== '') {
                    $resolvedWidth = (!empty($jc->fabric_width_label)) ? trim((string) $jc->fabric_width_label) : $rawWidth;
                    $widthLabel = $resolvedWidth . '"';
                }

                $consumptionData[] = [
                    'date' => $jc->job_card_date,
                    'job_card_no' => $jc->job_card_no,
                    'brand' => $jc->brand_name ?: 'N/A',
                    'width' => $widthLabel,
                    'style' => $styleName,
                    'total_fabric' => $fabricUsed,
                    'wastage' => $wastage,
                    'total_garments' => $garments,
                    'issue_mtrs' => $issueMtrs,
                    'issue_plant' => $jc->plant_name ?: 'N/A',
                    'average' => $average,
                    'cost_per_pc' => $costPerPc,
                    'rm_cost_per_pc' => $rmCostPerPc,
                    'dhoti_cost_per_pc' => $dhotiCostPerPc,
                    'status' => $jc->status,
                ];
            }
        }

        return $consumptionData;
    }

    /**
     * Compute total consumption cost across grouped issue items for a job card.
     */
    private function computeIssueItemsCost(
        $issueItems,
        array $fdArtMap,
        array $artTotalMap,
        float $garments,
        array $jcSeIds,
        $sePricesBySeArt,
        $poPricesByPoArt,
        ?int $purchaseOrderId,
        bool $includeWastage = false
    ): float {
        if (!$issueItems || $issueItems->isEmpty()) {
            return 0.0;
        }

        $groupedByArt = $issueItems->groupBy(function ($it) use ($fdArtMap) {
            return $fdArtMap[$it->job_card_article_matrix_id] ?? trim((string) ($it->rm_code ?? 'N/A'));
        });

        $totalCost = 0.0;
        foreach ($groupedByArt as $artNo => $items) {
            $seiPrices = $items->pluck('sei_price')->filter(fn($p) => $p !== null && $p > 0);
            $finalPrice = $seiPrices->isNotEmpty()
                ? floatval($seiPrices->avg())
                : floatval($items->avg('unit_price'));

            if ($finalPrice <= 0 && !empty($jcSeIds)) {
                foreach ($jcSeIds as $seId) {
                    $key = $seId . '::' . $artNo;
                    if ($sePricesBySeArt->has($key)) {
                        $finalPrice = floatval($sePricesBySeArt->get($key)->first()->price);
                        break;
                    }
                }
            }

            if ($finalPrice <= 0 && $purchaseOrderId) {
                $key = $purchaseOrderId . '::' . $artNo;
                if ($poPricesByPoArt->has($key)) {
                    $finalPrice = floatval($poPricesByPoArt->get($key)->first()->price);
                }
            }

            $producedQty = ($artTotalMap[$artNo] ?? 0) > 0
                ? floatval($artTotalMap[$artNo])
                : ($garments > 0 ? $garments : floatval($items->max('produced_qty')));

            $qtyUsed = floatval($items->sum('qty_used'));
            $qtyWastage = $includeWastage ? floatval($items->sum('qty_wastage')) : 0.0;
            $qtyPerPc = $producedQty > 0 ? ($qtyUsed + $qtyWastage) / $producedQty : 0;
            $artCostPerPc = round($qtyPerPc * $finalPrice, 2);
            $totalCost += $artCostPerPc * $producedQty;
        }

        return $totalCost;
    }

    /**
     * Fetch accessories average consumption and Cost/Pc per job card using bulk queries.
     */
    private function getAccessoriesConsumptionData(Request $request, int $storeCategoryId = 2)
    {
        $query = DB::table('job_card_entries as jce')
            ->leftJoin('brands as b', 'jce.brand_id', '=', 'b.id')
            ->leftJoin('fabric_sizes as fs', 'jce.width', '=', 'fs.id')
            ->where('jce.status', '!=', 'cancelled')
            ->whereNotNull('jce.job_card_date')
            ->whereNull('jce.deleted_at');

        if ($request->from_date) {
            $query->whereDate('jce.job_card_date', '>=', date('Y-m-d', strtotime($request->from_date)));
        }
        if ($request->to_date) {
            $query->whereDate('jce.job_card_date', '<=', date('Y-m-d', strtotime($request->to_date)));
        }
        if ($request->brand_id) {
            $query->where('jce.brand_id', $request->brand_id);
        }

        $jobCards = $query->select(
            'jce.id',
            'jce.job_card_date',
            'jce.job_card_no',
            'jce.width',
            'fs.width as fabric_width_label',
            'jce.grand_total_qty',
            'jce.status',
            'jce.purchase_order_id',
            'jce.stock_entry_ids',
            'b.brand_name'
        )->orderBy('jce.id', 'desc')->get();

        if ($jobCards->isEmpty()) {
            return [];
        }

        $jcIds = $jobCards->pluck('id')->toArray();

        $fabricDetailsByJc = DB::table('job_card_fabric_details as jcfd')
            ->leftJoin(
                DB::raw('(SELECT job_card_fabric_detail_id, SUM(total_qty) as matrix_qty FROM job_card_matrix_quantities WHERE deleted_at IS NULL GROUP BY job_card_fabric_detail_id) as mq'),
                'mq.job_card_fabric_detail_id',
                '=',
                'jcfd.id'
            )
            ->whereIn('jcfd.job_card_entry_id', $jcIds)
            ->whereNull('jcfd.deleted_at')
            ->select('jcfd.id', 'jcfd.job_card_entry_id', 'jcfd.art_no', DB::raw('COALESCE(mq.matrix_qty, 0) as matrix_qty'))
            ->get()
            ->groupBy('job_card_entry_id');

        $fdArtMap = [];
        foreach ($fabricDetailsByJc as $details) {
            foreach ($details as $d) {
                $fdArtMap[$d->id] = trim((string) ($d->art_no ?? ''));
            }
        }

        $issueItemsByJc = DB::table('job_card_issue_items as jcii')
            ->leftJoin('raw_materials as rm', 'jcii.raw_material_id', '=', 'rm.id')
            ->leftJoin('stock_entry_items as sei', 'jcii.stock_entry_item_id', '=', 'sei.id')
            ->whereIn('jcii.job_card_entry_id', $jcIds)
            ->whereNull('jcii.deleted_at')
            ->when($storeCategoryId === 7, function ($query) {
                $query->where(function ($q) {
                    $q->where('rm.store_category_id', 7)
                      ->orWhere('sei.store_category_id', 7);
                });
            }, function ($query) {
                $query->where(function ($q) {
                    $q->where('rm.store_category_id', '!=', 1)
                      ->orWhere('sei.store_category_id', '!=', 1);
                })
                ->where(function ($q) {
                    $q->whereNull('rm.store_category_id')
                      ->orWhere('rm.store_category_id', '!=', 1);
                })
                ->where(function ($q) {
                    $q->whereNull('sei.store_category_id')
                      ->orWhere('sei.store_category_id', '!=', 1);
                });
            })
            ->select(
                'jcii.job_card_entry_id',
                'jcii.job_card_article_matrix_id',
                'jcii.qty_used',
                'jcii.produced_qty',
                'jcii.unit_price',
                'rm.code as rm_code',
                'sei.price as sei_price'
            )
            ->get()
            ->groupBy('job_card_entry_id');

        if ($issueItemsByJc->isEmpty()) {
            return [];
        }

        $parseSeIds = function ($raw): array {
            if (empty($raw)) {
                return [];
            }
            $ids = is_array($raw) ? $raw : json_decode((string) $raw, true);
            if (is_string($ids)) {
                $ids = json_decode($ids, true) ?: [$ids];
            }
            if (!is_array($ids)) {
                return is_numeric($raw) ? [(int) $raw] : [];
            }
            $out = [];
            foreach ($ids as $idStr) {
                $seId = strpos((string) $idStr, '::') !== false ? explode('::', (string) $idStr)[0] : $idStr;
                if ($seId && is_numeric($seId)) {
                    $out[] = (int) $seId;
                }
            }
            return $out;
        };

        $allSeIds = [];
        foreach ($jobCards as $jc) {
            foreach ($parseSeIds($jc->stock_entry_ids) as $seId) {
                $allSeIds[$seId] = true;
            }
        }
        $sePricesBySeArt = !empty($allSeIds)
            ? DB::table('stock_entry_items')
                ->whereIn('stock_entry_id', array_keys($allSeIds))
                ->where('price', '>', 0)
                ->whereNull('deleted_at')
                ->select('stock_entry_id', 'art_no', 'price')
                ->get()
                ->groupBy(fn($r) => $r->stock_entry_id . '::' . trim((string) $r->art_no))
            : collect();

        $poIds = $jobCards->pluck('purchase_order_id')->filter()->unique()->values()->toArray();
        $poPricesByPoArt = !empty($poIds)
            ? DB::table('purchase_invoices as pi')
                ->join('grn_entries as ge', 'ge.purchase_invoice_id', '=', 'pi.id')
                ->join('grn_entry_items as gei', 'gei.grn_entry_id', '=', 'ge.id')
                ->leftJoin('purchase_invoice_items as pii', 'gei.purchase_invoice_item_id', '=', 'pii.id')
                ->whereIn('pi.purchase_order_id', $poIds)
                ->select('pi.purchase_order_id', 'gei.art_no', DB::raw('COALESCE(pii.rate, gei.rate, 0) as price'))
                ->get()
                ->groupBy(fn($r) => $r->purchase_order_id . '::' . trim((string) $r->art_no))
            : collect();

        $consumptionData = [];

        foreach ($jobCards as $jc) {
            $garments = floatval($jc->grand_total_qty);
            $accIssueItems = $issueItemsByJc->get($jc->id);
            if ($garments <= 0 || !$accIssueItems || $accIssueItems->isEmpty()) {
                continue;
            }

            $jcFabricDetails = $fabricDetailsByJc->get($jc->id) ?? collect();
            $artTotalMap = [];
            foreach ($jcFabricDetails as $fd) {
                $art = trim((string) ($fd->art_no ?? ''));
                if ($art !== '') {
                    $artTotalMap[$art] = ($artTotalMap[$art] ?? 0) + floatval($fd->matrix_qty);
                }
            }

            $jcSeIds = $parseSeIds($jc->stock_entry_ids);
            $totalQtyUsed = floatval($accIssueItems->sum('qty_used'));
            $totalCost = $this->computeIssueItemsCost(
                $accIssueItems,
                $fdArtMap,
                $artTotalMap,
                $garments,
                $jcSeIds,
                $sePricesBySeArt,
                $poPricesByPoArt,
                $jc->purchase_order_id ? (int) $jc->purchase_order_id : null,
                false
            );

            if ($totalQtyUsed > 0) {
                $consumptionData[] = [
                    'date' => $jc->job_card_date,
                    'job_card_no' => $jc->job_card_no,
                    'brand' => $jc->brand_name ?: 'N/A',
                    'total_garments' => $garments,
                    'total_qty_used' => $totalQtyUsed,
                    'total_cost' => $totalCost,
                    'average' => round($totalQtyUsed / $garments, 4),
                    'cost_per_pc' => round($totalCost / $garments, 2),
                    'status' => $jc->status,
                ];
            }
        }

        return $consumptionData;
    }

    private function getMinStockData($storeCategoryId, Request $request)
    {
        $allStock = $this->getStockData($storeCategoryId, $request, false, true);
        $lowStockItems = [];
        
        foreach ($allStock as $item) {
            $shortage = $item['min_stock'] - $item['closing'];
            $item['shortage'] = $shortage > 0 ? $shortage : 0;
            $lowStockItems[] = $item;
        }
        
        return $lowStockItems;
    }

    private function getReturnGoodsData($storeCategoryId, Request $request)
    {
        $query = DB::table('debit_note_items as items')->join('debit_notes as dn', 'items.debit_note_id', '=', 'dn.id')
            ->join('raw_materials as rm', 'items.raw_material_id', '=', 'rm.id')
            ->leftJoin('suppliers as sup', 'dn.supplier_id', '=', 'sup.id')
            ->where('rm.store_category_id', $storeCategoryId)->whereNull('dn.deleted_at')->whereNull('items.deleted_at');

        if ($request->from_date) {
            $query->whereDate('dn.debit_note_date', '>=', date('Y-m-d', strtotime($request->from_date)));
        }
        if ($request->to_date) {
            $query->whereDate('dn.debit_note_date', '<=', date('Y-m-d', strtotime($request->to_date)));
        }
        if ($request->supplier_id) {
            $query->where('dn.supplier_id', $request->supplier_id);
        }

        return $query->select([
            'dn.id as debit_note_id',
            'dn.debit_note_date as return_date',
            'dn.debit_note_no as return_no',
            'dn.reference_no as reference_no',
            DB::raw("COALESCE(sup.name, '-') as supplier_name"),
            'rm.name as item_name',
            'items.quantity',
            'items.rate',
            'items.amount as item_amount',
            'dn.sub_total as dn_sub_total',
            'dn.discount_percent as dn_discount_percent',
            'dn.discount_amount as dn_discount_amount',
            'dn.taxable_amount as dn_taxable_amount',
            'dn.cgst_percent as dn_cgst_percent',
            'dn.sgst_percent as dn_sgst_percent',
            'dn.igst_percent as dn_igst_percent',
            'dn.tax_amount as dn_tax_amount',
            'dn.round_off as dn_round_off',
            'dn.round_off_type as dn_round_off_type',
            'dn.grand_total as dn_grand_total',
            'dn.reason'
        ])->orderBy('dn.debit_note_date', 'desc')->get();
    }

    private function getCasinoPoData(Request $request)
    {
        $styles = \App\Models\Style::all()->keyBy(function($s) {
            return strtoupper($s->style_name);
        });
        
        $plainStyleId = isset($styles['PLAIN']) ? $styles['PLAIN']->id : null;
        $whiteStyleId = isset($styles['WHITE']) ? $styles['WHITE']->id : null;
        $printStyleId = isset($styles['PRINT']) ? $styles['PRINT']->id : null;
        $checkedStyleId = isset($styles['CHECKED']) ? $styles['CHECKED']->id : null;
        $stripedStyleId = isset($styles['STRIPED']) ? $styles['STRIPED']->id : null;
        
        $query = \App\Models\PurchaseOrderItem::with(['brand', 'fabricWidth'])
            ->whereHas('purchaseOrder', function($q) use ($request) {
                $q->where('store_type_id', 1);
                if ($request->from_date) {
                    $q->whereDate('po_date', '>=', date('Y-m-d', strtotime($request->from_date)));
                }
                if ($request->to_date) {
                    $q->whereDate('po_date', '<=', date('Y-m-d', strtotime($request->to_date)));
                }
                if ($request->supplier_id) {
                    $q->where('supplier_id', $request->supplier_id);
                }
            })
            ->whereHas('brand', function($q) {
                $q->where('brand_name', 'like', 'CASINO%');
            });

        if ($request->brand_id) {
            $query->where('brand_id', $request->brand_id);
        }

        if ($request->style_id) {
            $query->where('style_id', $request->style_id);
        }
            
        $items = $query->get();
        $grouped = [];
        
        $casinoBrandsQuery = \App\Models\Brand::where('brand_name', 'like', 'CASINO%');
        if ($request->brand_id) {
            $casinoBrandsQuery->where('id', $request->brand_id);
        }
        $casinoBrands = $casinoBrandsQuery->get();
            
        foreach ($casinoBrands as $brand) {
            $brandItems = $items->where('brand_id', $brand->id);
            
            if (!$brandItems->isEmpty()) {
                $byWidth = $brandItems->groupBy('fabric_width_id');
                foreach ($byWidth as $widthId => $wItems) {
                    $widthVal = '';
                    if ($wItems->first() && $wItems->first()->fabricWidth) {
                        $widthVal = $wItems->first()->fabricWidth->width;
                    }
                    
                    $plainWItems = $wItems->where('style_id', $plainStyleId);
                    $whiteWItems = $wItems->where('style_id', $whiteStyleId);
                    $printWItems = $wItems->where('style_id', $printStyleId);
                    $checkedWItems = $wItems->where('style_id', $checkedStyleId);
                    $stripedWItems = $wItems->where('style_id', $stripedStyleId);

                    $plainMeters = $plainWItems->sum('quantity');
                    $plainCount = $plainWItems->count();

                    $whiteMeters = $whiteWItems->sum('quantity');
                    $whiteCount = $whiteWItems->count();

                    $printMeters = $printWItems->sum('quantity');
                    $printCount = $printWItems->count();

                    $checkedMeters = $checkedWItems->sum('quantity');
                    $checkedCount = $checkedWItems->count();

                    $stripedMeters = $stripedWItems->sum('quantity');
                    $stripedCount = $stripedWItems->count();

                    $totalMeters = $wItems->sum('quantity');
                    $totalCount = $wItems->count();
                    
                    $grouped[] = [
                        'brand_name' => $brand->brand_name,
                        'width' => $widthVal,
                        'plain' => $plainMeters,
                        'plain_count' => $plainCount,
                        'white' => $whiteMeters,
                        'white_count' => $whiteCount,
                        'print' => $printMeters,
                        'print_count' => $printCount,
                        'checked' => $checkedMeters,
                        'checked_count' => $checkedCount,
                        'striped' => $stripedMeters,
                        'striped_count' => $stripedCount,
                        'total' => $totalMeters,
                        'total_count' => $totalCount,
                    ];
                }
            }
        }
        
        return $grouped;
    }

    private function getReportJson(Request $request, $isFabric, $storeCategoryId = null)
    {
        $reportType = $request->report_type;
        $storeCategoryId = $storeCategoryId ?? ($isFabric ? 1 : 2);
        $start = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $draw = (int) $request->input('draw', 1);
        $search = $request->input('search');
        if (is_array($search)) {
            $search = $search['value'] ?? null;
        }

        $data = [];
        $totalRecords = 0;
        $filteredRecords = 0;
        $totals = null;

        switch ($reportType) {
            case 'stock-report-brand-items':
                $reqBrandId = $request->has('brand_id') && $request->brand_id !== '' ? (int) $request->brand_id : null;
                $itemsData = $this->getStockData($storeCategoryId, $request, true);
                if ($reqBrandId !== null) {
                    $itemsData = array_values(array_filter($itemsData, function ($item) use ($reqBrandId) {
                        return (int) ($item['brand_id'] ?? 0) === $reqBrandId;
                    }));
                }
                usort($itemsData, function ($a, $b) {
                    return strcasecmp((string) ($a['item_name'] ?? ''), (string) ($b['item_name'] ?? ''));
                });

                $itemTotals = [
                    'opening' => number_format(collect($itemsData)->sum('opening'), 2),
                    'inward' => number_format(collect($itemsData)->sum('inward'), 2),
                    'outward' => number_format(collect($itemsData)->sum('outward'), 2),
                    'closing' => number_format(collect($itemsData)->sum('closing'), 2),
                    'closing_cost' => '₹ ' . number_format(collect($itemsData)->sum('closing_cost'), 2),
                ];

                $formattedItems = [];
                $idx = 1;
                foreach ($itemsData as $it) {
                    $formattedItems[] = [
                        'DT_RowIndex' => $idx++,
                        'item_name' => $it['item_name'],
                        'raw_material_id' => $it['raw_material_id'] ?? 0,
                        'item_id' => $it['item_id'] ?? 0,
                        'opening' => number_format((float) $it['opening'], 2),
                        'inward' => number_format((float) $it['inward'], 2),
                        'outward' => number_format((float) $it['outward'], 2),
                        'closing' => number_format((float) $it['closing'], 2),
                        'closing_cost' => '₹ ' . number_format((float) $it['closing_cost'], 2),
                    ];
                }

                return response()->json([
                    'data' => $formattedItems,
                    'totals' => $itemTotals,
                ]);

            case 'stock-report-styles':
                return $this->getStockReportStylesData($request);

            case 'stock-report-drilldown':
                return $this->getStockReportDrilldownData($request, $storeCategoryId);

            case 'po-report':
                $poStoreTypeId = ($storeCategoryId == 7) ? 16 : $storeCategoryId;
                $baseQuery = PurchaseOrder::where('store_type_id', $poStoreTypeId);
                if ($request->from_date) {
                    $baseQuery->whereDate('po_date', '>=', date('Y-m-d', strtotime($request->from_date)));
                }
                if ($request->to_date) {
                    $baseQuery->whereDate('po_date', '<=', date('Y-m-d', strtotime($request->to_date)));
                }
                if ($request->supplier_id) {
                    $baseQuery->where('supplier_id', $request->supplier_id);
                }
                if ($request->brand_id) {
                    $baseQuery->whereHas('items', function($q) use ($request) {
                        $q->where('brand_id', $request->brand_id);
                    });
                }

                $purchaseOrders = $baseQuery->with([
                    'supplier',
                    'items' => function($q) use ($request) {
                        if ($request->brand_id) {
                            $q->where('brand_id', $request->brand_id);
                        }
                    },
                    'items.rawMaterial',
                    'items.brand',
                    'items.style',
                    'items.purchaseInvoiceItems.purchaseInvoice',
                    'purchaseInvoices'
                ])->orderBy('id', 'desc')->get();

                $rows = [];
                foreach ($purchaseOrders as $po) {
                    $totalOrderedPo = (float) $po->items->sum('quantity');
                    $poItemCount = $po->items->count();
                    $totalReceivedPo = 0;
                    $itemsData = [];
                    $itemSno = 1;
                    $latestReceiptDate = null;
                    $materialNames = [];
                    $brandNamesList = [];
                    $orderStyles = [];
					$receivedStyles = [];
                    $balanceStyles = [];
                    $receivedStyles = [];
                    $balanceStyles = [];

                    if ($po->purchaseInvoices && $po->purchaseInvoices->isNotEmpty()) {
                        foreach ($po->purchaseInvoices as $inv) {
                            $iDate = $inv->invoice_date ?: $inv->created_at;
                            if ($iDate) {
                                $parsed = \Carbon\Carbon::parse($iDate)->startOfDay();
                                if (!$latestReceiptDate || $parsed->gt($latestReceiptDate)) {
                                    $latestReceiptDate = $parsed;
                                }
                            }
                        }
                    }

                    foreach ($po->items as $item) {
                        $itemOrd = (float) $item->quantity;
                        $itemRec = (float) $item->purchaseInvoiceItems->sum('qty_received');
                        $itemBal = max(0, $itemOrd - $itemRec);
                        $totalReceivedPo += $itemRec;

                        $matName = optional($item->rawMaterial)->name ?: 'N/A';
                        $materialNames[] = $matName;

                        $bName = optional($item->brand)->brand_name ?: '';
                        if ($bName && !in_array($bName, $brandNamesList)) {
                            $brandNamesList[] = $bName;
                        }

                        if ($isFabric) {
                            $styleName = $item->style && trim((string) $item->style->style_name) !== ''
                                ? strtoupper(trim((string) $item->style->style_name))
                                : 'OTHER';
                            $orderStyles[$styleName] = ($orderStyles[$styleName] ?? 0.0) + $itemOrd;
                            $receivedStyles[$styleName] = ($receivedStyles[$styleName] ?? 0.0) + $itemRec;
                            $balanceStyles[$styleName] = ($balanceStyles[$styleName] ?? 0.0) + $itemBal;
                        }

                        foreach ($item->purchaseInvoiceItems as $pItem) {
                            $iDate = ($pItem->purchaseInvoice ? $pItem->purchaseInvoice->invoice_date : null) ?: $pItem->created_at;
                            if ($iDate) {
                                $parsed = \Carbon\Carbon::parse($iDate)->startOfDay();
                                if (!$latestReceiptDate || $parsed->gt($latestReceiptDate)) {
                                    $latestReceiptDate = $parsed;
                                }
                            }
                        }

                        $supplierDesignName = trim((string) ($item->supplier_design_name ?? ''));
                        $itemsData[] = [
                            'sno' => $itemSno++,
                            'material_name' => $matName,
                            'brand_name' => $bName ?: '-',
                            'supplier_design_name' => $supplierDesignName !== '' ? $supplierDesignName : '-',
                            'ordered' => number_format($itemOrd, 2),
                            'received' => number_format($itemRec, 2),
                            'balance' => number_format($itemBal, 2),
                        ];
                    }
                    $totalPendingPo = max(0, $totalOrderedPo - $totalReceivedPo);
                    $brandNamesText = !empty($brandNamesList) ? implode(', ', $brandNamesList) : '-';

                    $delayHtml = '-';
                    $delayText = '';
                    if ($po->due_date) {
                        $dueDate = \Carbon\Carbon::parse($po->due_date)->startOfDay();

                        if ($totalPendingPo <= 0 || strtolower($po->status) == 'closed' || $po->is_self_closed) {
                            if ($latestReceiptDate) {
                                if ($latestReceiptDate->gt($dueDate)) {
                                    $diffDays = $latestReceiptDate->diffInDays($dueDate);
                                    $delayHtml = '<span class="badge bg-danger rounded-pill">' . $diffDays . ' Days Delay</span>';
                                    $delayText = $diffDays . ' Days Delay';
                                } else {
                                    $delayHtml = '<span class="badge bg-success rounded-pill">On Time</span>';
                                    $delayText = 'On Time';
                                }
                            } else {
                                $delayHtml = '<span class="badge bg-success rounded-pill">On Time</span>';
                                $delayText = 'On Time';
                            }
                        } else {
                            $today = \Carbon\Carbon::now()->startOfDay();
                            if ($today->gt($dueDate)) {
                                $diffDays = $today->diffInDays($dueDate);
                                $delayHtml = '<span class="badge bg-danger rounded-pill">' . $diffDays . ' Days Overdue</span>';
                                $delayText = $diffDays . ' Days Overdue';
                            } else {
                                $daysLeft = $today->diffInDays($dueDate, false);
                                $delayHtml = '<span class="badge bg-info rounded-pill">' . abs($daysLeft) . ' Days Left</span>';
                                $delayText = abs($daysLeft) . ' Days Left';
                            }
                        }
                    }

                    $poDateFormatted = $po->po_date ? \Carbon\Carbon::parse($po->po_date)->format('d-M-Y') : '-';
                    $orderDateFormatted = $po->reference_date ? \Carbon\Carbon::parse($po->reference_date)->format('d-M-Y') : $poDateFormatted;
                    $expectedDeliveryFormatted = $po->due_date ? \Carbon\Carbon::parse($po->due_date)->format('d-M-Y') : '-';
                    $supplierName = optional($po->supplier)->name ?: 'N/A';
                    $remarksText = $po->remarks ?: '-';
                    $grandTotalPo = (float) ($po->total_amount ?: 0);

                    $formatPoStyleMap = function (array $map) use ($isFabric): array {
                        if (!$isFabric || empty($map)) {
                            return [];
                        }
                        $map = array_filter($map, function ($val) {
                            return round((float) $val, 2) != 0.0;
                        });
                        arsort($map);
                        $out = [];
                        foreach ($map as $sName => $sQty) {
                            $out[] = [
                                'style' => $sName,
                                'qty' => number_format((float) $sQty, 2),
                            ];
                        }
                        return $out;
                    };

                    $orderStylesFormatted = $formatPoStyleMap($orderStyles);
                    $receivedStylesFormatted = $formatPoStyleMap($receivedStyles);
                    $balanceStylesFormatted = $formatPoStyleMap($balanceStyles);

                    $rows[] = [
                        'po_number' => $po->po_number,
                        'po_date' => $poDateFormatted,
                        'brand_name' => $brandNamesText,
                        'supplier' => $supplierName,
                        'supplier_name' => $supplierName,
                        'total_count' => $poItemCount,
                        'total_ordered' => number_format($totalOrderedPo, 2),
                        'order_styles' => $orderStylesFormatted,
                        'total_received' => number_format($totalReceivedPo, 2),
                        'received_styles' => $receivedStylesFormatted,
                        'total_pending' => number_format($totalPendingPo, 2),
                        'balance_styles' => $balanceStylesFormatted,
                        'total_value' => number_format($grandTotalPo, 2),
                        'order_date' => $orderDateFormatted,
                        'expected_delivery' => $expectedDeliveryFormatted,
                        'delay' => $delayHtml,
                        'remarks' => htmlspecialchars($remarksText),
                        'items' => $itemsData,
                        '_raw_total_count' => $poItemCount,
                        '_raw_ordered' => $totalOrderedPo,
                        '_raw_received' => $totalReceivedPo,
                        '_raw_pending' => $totalPendingPo,
                        '_raw_total_value' => $grandTotalPo,
                        '_search_text' => strtolower(implode(' ', [
                            $po->po_number,
                            $poDateFormatted,
                            $po->po_date ? date('d-m-Y', strtotime($po->po_date)) : '',
                            $brandNamesText,
                            $supplierName,
                            $poItemCount,
                            $totalOrderedPo,
                            number_format($totalOrderedPo, 2),
                            $totalReceivedPo,
                            number_format($totalReceivedPo, 2),
                            $totalPendingPo,
                            number_format($totalPendingPo, 2),
                            $grandTotalPo,
                            number_format($grandTotalPo, 2),
                            $orderDateFormatted,
                            $expectedDeliveryFormatted,
                            $delayText,
                            $remarksText,
                            implode(' ', $materialNames)
                        ]))
                    ];
                }

                $totalRecords = count($rows);

                if (!empty($search)) {
                    $lowerSearch = strtolower(trim($search));
                    $cleanSearch = str_replace([',', ' ', '%'], '', $lowerSearch);

                    $filteredRows = array_values(array_filter($rows, function ($r) use ($lowerSearch, $cleanSearch) {
                        $st = $r['_search_text'] ?? '';
                        if (strpos($st, $lowerSearch) !== false) {
                            return true;
                        }
                        if ($cleanSearch !== '') {
                            $stClean = str_replace([',', ' ', '%'], '', $st);
                            if (strpos($stClean, $cleanSearch) !== false) {
                                return true;
                            }
                        }
                        return false;
                    }));
                } else {
                    $filteredRows = $rows;
                }

                $filteredRecords = count($filteredRows);

                // Calculate totals for filtered rows
                $sumTotalCount = array_sum(array_column($filteredRows, '_raw_total_count'));
                $sumOrdered = array_sum(array_column($filteredRows, '_raw_ordered'));
                $sumReceived = array_sum(array_column($filteredRows, '_raw_received'));
                $sumPending = array_sum(array_column($filteredRows, '_raw_pending'));
                $sumTotalValue = array_sum(array_column($filteredRows, '_raw_total_value'));

                $totals = [
                    'total_count' => $sumTotalCount,
                    'total_ordered' => number_format($sumOrdered, 2),
                    'total_received' => number_format($sumReceived, 2),
                    'total_pending' => number_format($sumPending, 2),
                    'total_value' => number_format($sumTotalValue, 2),
                ];

                if ($length != -1) {
                    $pageRows = array_slice($filteredRows, $start, $length);
                } else {
                    $pageRows = $filteredRows;
                }

                // Add DT_RowIndex for display
                $count = $start + 1;
                foreach ($pageRows as &$pRow) {
                    $pRow['DT_RowIndex'] = $count++;
                }
                unset($pRow);

                return response()->json([
                    'draw' => intval($draw),
                    'recordsTotal' => $totalRecords,
                    'recordsFiltered' => $filteredRecords,
                    'data' => $pageRows,
                    'totals' => $totals,
                ]);

            case 'stock-report':
                $stockData = $this->getStockData($storeCategoryId, $request, true);

                if (!$isFabric) {
                    $brandGrouped = [];
                    foreach ($stockData as $row) {
                        $bId = (int) ($row['brand_id'] ?? 0);
                        $bName = $row['brand'] ?? 'N/A';
                        $bKey = $bId > 0 ? ('b_' . $bId) : ('n_' . strtoupper(trim((string) $bName)));
                        if (!isset($brandGrouped[$bKey])) {
                            $brandGrouped[$bKey] = [
                                'brand_id' => $bId,
                                'brand' => $bName,
                                'opening' => 0.0,
                                'inward' => 0.0,
                                'outward' => 0.0,
                                'closing' => 0.0,
                                'closing_cost' => 0.0,
                            ];
                        }
                        $brandGrouped[$bKey]['opening'] += (float) ($row['opening'] ?? 0);
                        $brandGrouped[$bKey]['inward'] += (float) ($row['inward'] ?? 0);
                        $brandGrouped[$bKey]['outward'] += (float) ($row['outward'] ?? 0);
                        $brandGrouped[$bKey]['closing'] += (float) ($row['closing'] ?? 0);
                        $brandGrouped[$bKey]['closing_cost'] += (float) ($row['closing_cost'] ?? 0);
                    }
                    $stockData = array_values($brandGrouped);
                    usort($stockData, function ($a, $b) {
                        return strcasecmp((string) ($a['brand'] ?? ''), (string) ($b['brand'] ?? ''));
                    });
                }

                $totalRecords = count($stockData);
        
                if (!empty($search)) {
                    $search = strtolower(trim($search));

                    $stockData = array_filter($stockData, function ($item) use ($search) {

                        return
                            strpos(strtolower((string)($item['brand'] ?? '')), $search) !== false ||
                            strpos(strtolower((string)($item['item_name'] ?? '')), $search) !== false ||
                            strpos(strtolower((string)($item['width'] ?? '')), $search) !== false ||

                            strpos((string)($item['plain'] ?? ''), $search) !== false ||
                            strpos(number_format((float)($item['plain'] ?? 0), 2), $search) !== false ||
                            strpos((string)($item['print'] ?? ''), $search) !== false ||
                            strpos(number_format((float)($item['print'] ?? 0), 2), $search) !== false ||
                            strpos((string)($item['checked'] ?? ''), $search) !== false ||
                            strpos(number_format((float)($item['checked'] ?? 0), 2), $search) !== false ||

                            strpos((string)($item['opening'] ?? ''), $search) !== false ||
                            strpos(number_format((float)($item['opening'] ?? 0), 2), $search) !== false ||
                            strpos((string)($item['inward'] ?? ''), $search) !== false ||
                            strpos(number_format((float)($item['inward'] ?? 0), 2), $search) !== false ||
                            strpos((string)($item['outward'] ?? ''), $search) !== false ||
                            strpos(number_format((float)($item['outward'] ?? 0), 2), $search) !== false ||
                            strpos((string)($item['closing'] ?? ''), $search) !== false ||
                            strpos(number_format((float)($item['closing'] ?? 0), 2), $search) !== false ||
                            strpos((string)($item['closing_cost'] ?? ''), $search) !== false ||
                            strpos(number_format((float)($item['closing_cost'] ?? 0), 2), $search) !== false;
                    });
                }
                $filteredRecords = count($stockData);

                $highlights = null;
                if ($isFabric) {
                    $totalClosingSum = (float) collect($stockData)->sum('closing');
                    $totalShirtsSum = (float) collect($stockData)->sum('avg_shirts');
                    $totals = [
                        'opening' => number_format(collect($stockData)->sum('opening'), 2),
                        'inward' => number_format(collect($stockData)->sum('inward'), 2),
                        'outward' => number_format(collect($stockData)->sum('outward'), 2),
                        'closing' => number_format($totalClosingSum, 2),
                        'closing_value' => '₹ ' . number_format(collect($stockData)->sum('closing_value'), 2),
                        'avg_shirts' => number_format($totalShirtsSum, 0),
                    ];

                    if (!empty($stockData)) {
                        $stockColl = collect($stockData);
                        $topStock = $stockColl->sortByDesc('closing')->first();
                        $lowestStock = $stockColl->filter(fn ($r) => (float) $r['closing'] > 0)->sortBy('closing')->first() ?: $stockColl->sortBy('closing')->first();
                        $topValue = $stockColl->sortByDesc('closing_value')->first();
                        $topShirts = $stockColl->sortByDesc('avg_shirts')->first();
                        $topInward = $stockColl->sortByDesc('inward')->first();
                        $topOutward = $stockColl->sortByDesc('outward')->first();

                        $topStockShare = $totalClosingSum > 0
                            ? round(((float) $topStock['closing'] / $totalClosingSum) * 100, 1)
                            : 0;

                        $totalValueSum = (float) $stockColl->sum('closing_value');
                        $w58Sum = (float) $stockColl->filter(fn ($r) => trim((string) ($r['width'] ?? '')) === '58')->sum('closing');
                        $w36Sum = (float) $stockColl->filter(fn ($r) => trim((string) ($r['width'] ?? '')) === '36')->sum('closing');
                        $w58Share = $totalClosingSum > 0 ? round(($w58Sum / $totalClosingSum) * 100, 1) : 0;
                        $w36Share = $totalClosingSum > 0 ? round(($w36Sum / $totalClosingSum) * 100, 1) : 0;

                        $top2 = $stockColl->sortByDesc('closing')->take(2);
                        $top2Names = $top2->map(fn ($r) => $r['brand'] . ' (' . $r['width'] . '")')->implode(' and ');
                        $top2Closing = (float) $top2->sum('closing');
                        $top2Value = (float) $top2->sum('closing_value');
                        $top2Share = $totalClosingSum > 0 ? round(($top2Closing / $totalClosingSum) * 100, 1) : 0;

                        $sortedForChart = $stockColl->sortByDesc('closing')->values();
                        $maxClosing = $sortedForChart->isNotEmpty() ? (float) $sortedForChart->first()['closing'] : 0;
                        $chartRows = $sortedForChart->take(10)->map(function ($r) use ($totalClosingSum, $maxClosing) {
                            $c = (float) $r['closing'];
                            return [
                                'label' => $r['brand'] . ' (' . $r['width'] . '")',
                                'width' => (string) $r['width'],
                                'closing_fmt' => number_format($c, 2) . ' m',
                                'value_fmt' => '₹ ' . number_format((float) ($r['closing_value'] ?? 0), 2),
                                'shirts_fmt' => ($r['average'] ?? 0) > 0 ? number_format((float) ($r['avg_shirts'] ?? 0), 0) . ' pcs' : '-',
                                'share_pct' => $totalClosingSum > 0 ? round(($c / $totalClosingSum) * 100, 1) : 0,
                                'bar_pct' => $maxClosing > 0 ? round(($c / $maxClosing) * 100, 1) : 0,
                            ];
                        })->all();

                        $highlights = [
                            'top_stock' => [
                                'label' => $topStock['brand'] . ' (' . $topStock['width'] . '")',
                                'value' => number_format((float) $topStock['closing'], 2) . ' m',
                                'sub' => $topStockShare . '% of total stock',
                            ],
                            'lowest_stock' => [
                                'label' => $lowestStock['brand'] . ' (' . $lowestStock['width'] . '")',
                                'value' => number_format((float) $lowestStock['closing'], 2) . ' m',
                                'value_amt' => '₹ ' . number_format((float) ($lowestStock['closing_value'] ?? 0), 2),
                                'sub' => ($totalClosingSum > 0 ? round(((float) $lowestStock['closing'] / $totalClosingSum) * 100, 2) : 0) . '% of total stock',
                            ],
                            'top_value' => [
                                'label' => $topValue['brand'] . ' (' . $topValue['width'] . '")',
                                'value' => '₹ ' . number_format((float) $topValue['closing_value'], 2),
                                'sub' => 'Total Value: ₹ ' . number_format($totalValueSum, 2),
                            ],
                            'top_shirts' => [
                                'label' => $topShirts['brand'] . ' (' . $topShirts['width'] . '")',
                                'value' => number_format((float) $topShirts['avg_shirts'], 0) . ' pcs',
                                'sub' => 'Total: ' . number_format($totalShirtsSum, 0) . ' shirts',
                            ],
                            'top_mover' => [
                                'inward_label' => ($topInward && (float) $topInward['inward'] > 0)
                                    ? $topInward['brand'] . ' (' . $topInward['width'] . '")'
                                    : 'No inward',
                                'inward_value' => ($topInward && (float) $topInward['inward'] > 0)
                                    ? '+' . number_format((float) $topInward['inward'], 2) . ' m'
                                    : '0.00 m',
                                'outward_label' => ($topOutward && (float) $topOutward['outward'] > 0)
                                    ? $topOutward['brand'] . ' (' . $topOutward['width'] . '")'
                                    : 'No outward',
                                'outward_value' => ($topOutward && (float) $topOutward['outward'] > 0)
                                    ? '-' . number_format((float) $topOutward['outward'], 2) . ' m'
                                    : '0.00 m',
                            ],
                            'width_split' => '58" Width: ' . number_format($w58Sum, 2) . ' m (' . $w58Share . '%) | 36" Width: ' . number_format($w36Sum, 2) . ' m (' . $w36Share . '%)',
                            'concentration' => $top2Names . ' contribute ' . number_format($top2Closing, 2) . ' m (' . $top2Share . '% of closing stock; ₹ ' . number_format($top2Value, 2) . ').',
                            'chart' => $chartRows,
                        ];
                    }
                } else {
                    $totals = [
                        'opening' => number_format(collect($stockData)->sum('opening'), 2),
                        'inward' => number_format(collect($stockData)->sum('inward'), 2),
                        'outward' => number_format(collect($stockData)->sum('outward'), 2),
                        'closing' => number_format(collect($stockData)->sum('closing'), 2),
                        'closing_cost' => '₹ ' . number_format(collect($stockData)->sum('closing_cost'), 2),
                    ];
                }

                if ($length != -1) {
                    $stockData = array_slice($stockData, $start, $length);
                }

                $count = $start + 1;
                
                foreach ($stockData as $stock) {
                    if ($isFabric) {
                        $formatStyles = function ($styles) {
                            $out = [];
                            foreach (($styles ?? []) as $sName => $sQty) {
                                $out[] = [
                                    'style' => $sName,
                                    'qty' => number_format((float) $sQty, 2),
                                ];
                            }
                            return $out;
                        };
                        $data[] = [
                            'DT_RowIndex' => $count++,
                            'brand' => $stock['brand'],
                            'width' => $stock['width'],
                            'opening' => number_format($stock['opening'], 2),
                            'opening_styles' => $formatStyles($stock['opening_styles'] ?? []),
                            'inward' => number_format($stock['inward'], 2),
                            'inward_styles' => $formatStyles($stock['inward_styles'] ?? []),
                            'outward' => number_format($stock['outward'], 2),
                            'outward_styles' => $formatStyles($stock['outward_styles'] ?? []),
                            'closing' => number_format($stock['closing'], 2),
                            'closing_styles' => $formatStyles($stock['closing_styles'] ?? []),
                            'closing_value' => '₹ ' . number_format((float) ($stock['closing_value'] ?? 0), 2),
                            'average' => ($stock['average'] ?? 0) > 0 ? number_format((float) $stock['average'], 2) : '-',
                            'avg_shirts' => ($stock['average'] ?? 0) > 0 ? number_format((float) ($stock['avg_shirts'] ?? 0), 0) : '-',
                            'brand_id' => $stock['brand_id'] ?? 0,
                            'fabric_width_id' => $stock['fabric_width_id'] ?? 0,
                        ];
                    } else {
                        $data[] = [
                            'DT_RowIndex' => $count++,
                            'brand_id' => $stock['brand_id'] ?? 0,
                            'brand' => $stock['brand'] ?? 'N/A',
                            'opening' => number_format($stock['opening'], 2),
                            'inward' => number_format($stock['inward'], 2),
                            'outward' => number_format($stock['outward'], 2),
                            'closing' => number_format($stock['closing'], 2),
                            'closing_cost' => '₹ ' . number_format($stock['closing_cost'], 2),
                        ];
                    }
                }
                break;

            case 'ageing-report':
                $ageingData = $this->getStockAgeingData($storeCategoryId, $request);
                $totalRecords = count($ageingData);

                if (!empty($search)) {
                    $searchLower = strtolower(trim($search));
                    $ageingData = array_filter($ageingData, function($item) use ($searchLower) {
                        return (strpos(strtolower($item['brand'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['item_name'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['art_no'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['supplier_name'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['style'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['color'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['fabric_type'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['width'] ?? ''), $searchLower) !== false)
                            || (strpos((string)($item['0_30'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['0_30'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['31_60'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['31_60'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['61_90'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['61_90'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['91_plus'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['91_plus'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['total'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['total'] ?? 0), 2), $searchLower) !== false);
                    });
                }

                $filteredRecords = count($ageingData);

                $totals = [
                    '0_30' => number_format(collect($ageingData)->sum('0_30'), 2),
                    '31_60' => number_format(collect($ageingData)->sum('31_60'), 2),
                    '61_90' => number_format(collect($ageingData)->sum('61_90'), 2),
                    '91_plus' => number_format(collect($ageingData)->sum('91_plus'), 2),
                    'total' => number_format(collect($ageingData)->sum('total'), 2)
                ];

                if ($length != -1) {
                    $ageingData = array_slice($ageingData, $start, $length);
                }

                $count = $start + 1;
                foreach ($ageingData as $row) {
                    if ($isFabric) {
                        $data[] = [
                            'DT_RowIndex' => $count++,
                            'item_name' => $row['item_name'],
                            'art_no' => $row['art_no'] ?? '-',
                            'supplier_name' => $row['supplier_name'] ?? '-',
                            'brand' => $row['brand'],
                            'style' => $row['style'],
                            'color' => $row['color'],
                            'fabric_type' => $row['fabric_type'],
                            'width' => $row['width'],
                            'age_0_30' => number_format($row['0_30'], 2),
                            'age_31_60' => number_format($row['31_60'], 2),
                            'age_61_90' => number_format($row['61_90'], 2),
                            'age_91_plus' => number_format($row['91_plus'], 2),
                            'total' => number_format($row['total'], 2),
                        ];
                    } else {
                        $data[] = [
                            'DT_RowIndex' => $count++,
                            'item_name' => $row['item_name'],
                            'age_0_30' => number_format($row['0_30'], 2),
                            'age_31_60' => number_format($row['31_60'], 2),
                            'age_61_90' => number_format($row['61_90'], 2),
                            'age_91_plus' => number_format($row['91_plus'], 2),
                            'total' => number_format($row['total'], 2),
                        ];
                    }
                }
                break;

            case 'consumption-report':
                if (!$isFabric) {
                    $consumptionData = $this->getAccessoriesConsumptionData($request, (int) $storeCategoryId);
                    $totalRecords = count($consumptionData);

                    if (!empty($search)) {
                        $searchLower = strtolower(trim($search));
                        $consumptionData = array_filter($consumptionData, function($item) use ($searchLower) {
                            $dtStr = $item['date'] ? date('d-M-Y', strtotime($item['date'])) : '';
                            return (strpos(strtolower($item['job_card_no'] ?? ''), $searchLower) !== false)
                                || (strpos(strtolower($item['brand'] ?? ''), $searchLower) !== false)
                                || (strpos(strtolower($item['status'] ?? ''), $searchLower) !== false)
                                || (strpos(strtolower($dtStr), $searchLower) !== false)
                                || (strpos((string)($item['average'] ?? ''), $searchLower) !== false)
                                || (strpos(number_format((float)($item['average'] ?? 0), 4), $searchLower) !== false)
                                || (strpos((string)($item['cost_per_pc'] ?? ''), $searchLower) !== false)
                                || (strpos(number_format((float)($item['cost_per_pc'] ?? 0), 2), $searchLower) !== false);
                        });
                    }

                    $filteredRecords = count($consumptionData);

                    $sumGarments = collect($consumptionData)->sum('total_garments');
                    $sumQtyUsed = collect($consumptionData)->sum('total_qty_used');
                    $sumCost = collect($consumptionData)->sum('total_cost');
                    $totals = [
                        'avg_consumption' => $sumGarments > 0 ? number_format($sumQtyUsed / $sumGarments, 4) : '0.0000',
                        'avg_cost_per_pc' => $sumGarments > 0 ? number_format($sumCost / $sumGarments, 2) : '0.00',
                    ];

                    if ($length != -1) {
                        $consumptionData = array_slice($consumptionData, $start, $length);
                    }

                    $count = $start + 1;
                    foreach ($consumptionData as $row) {
                        $statusBadge = '<span class="badge bg-label-primary rounded-pill">' . ucfirst($row['status']) . '</span>';
                        $data[] = [
                            'DT_RowIndex' => $count++,
                            'date' => $row['date'] ? date('d-M-Y', strtotime($row['date'])) : '-',
                            'job_card_no' => $row['job_card_no'],
                            'brand' => $row['brand'],
                            'average' => number_format($row['average'], 4),
                            'cost_per_pc' => number_format($row['cost_per_pc'], 2),
                            'status' => $statusBadge,
                        ];
                    }
                    break;
                }

                $consumptionData = $this->getConsumptionData($request);
                $totalRecords = count($consumptionData);

                if (!empty($search)) {
                    $consumptionData = $this->filterFabricConsumptionRows($consumptionData, (string) $search);
                }

                $filteredRecords = count($consumptionData);

                $totals = [
                    'total_fabric' => number_format(collect($consumptionData)->sum('total_fabric'), 2),
                    'total_wastage' => number_format(collect($consumptionData)->sum('wastage'), 2),
                    'total_garments' => number_format(collect($consumptionData)->sum('total_garments')),
                    'total_issue_mtrs' => number_format(collect($consumptionData)->sum('issue_mtrs'), 2),
                ];

                if ($length != -1) {
                    $consumptionData = array_slice($consumptionData, $start, $length);
                }

                $count = $start + 1;
                foreach ($consumptionData as $row) {
                    $statusBadge = '<span class="badge bg-label-primary rounded-pill">' . ucfirst($row['status']) . '</span>';
                    $data[] = [
                        'DT_RowIndex' => $count++,
                        'date' => $row['date'] ? date('d-M-Y', strtotime($row['date'])) : '-',
                        'job_card_no' => $row['job_card_no'],
                        'brand' => $row['brand'],
                        'width' => $row['width'] ?? '-',
                        'style' => $row['style'],
                        'total_fabric' => number_format($row['total_fabric'], 2),
                        'wastage' => number_format($row['wastage'], 2),
                        'total_garments' => number_format($row['total_garments']),
                        'issue_mtrs' => number_format($row['issue_mtrs'], 2),
                        'issue_plant' => $row['issue_plant'],
                        'average' => number_format($row['average'], 2),
                        'cost_per_pc' => number_format($row['cost_per_pc'], 2),
                        'rm_cost_per_pc' => number_format($row['rm_cost_per_pc'] ?? 0, 2),
                        'dhoti_cost_per_pc' => number_format($row['dhoti_cost_per_pc'] ?? 0, 2),
                        'status' => $statusBadge,
                    ];
                }
                break;

            case 'minstock-report':
                $minStockData = $this->getMinStockData($storeCategoryId, $request);
                $totalRecords = count($minStockData);

                if (!empty($search)) {
                    $searchLower = strtolower(trim($search));
                    $minStockData = array_filter($minStockData, function($item) use ($searchLower) {
                        $stText = '';
                        if ($item['closing'] <= 0) {
                            $stText = 'out of stock';
                        } elseif ($item['closing'] <= $item['min_stock']) {
                            $stText = 'low stock';
                        } else {
                            $stText = 'excess stock';
                        }

                        return (strpos(strtolower($item['art_no'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['brand'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['item_name'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['style'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['color'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['fabric_type'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['width'] ?? ''), $searchLower) !== false)
                            || (strpos($stText, $searchLower) !== false)
                            || (strpos((string)($item['min_stock'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['min_stock'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['closing'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['closing'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['shortage'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['shortage'] ?? 0), 2), $searchLower) !== false);
                    });
                }

                $filteredRecords = count($minStockData);

                $totals = [
                    'min_stock' => number_format(collect($minStockData)->sum('min_stock'), 2),
                    'closing' => number_format(collect($minStockData)->sum('closing'), 2),
                    'shortage' => number_format(collect($minStockData)->sum('shortage'), 2),
                ];

                if ($length != -1) {
                    $minStockData = array_slice($minStockData, $start, $length);
                }

                $count = $start + 1;
                foreach ($minStockData as $row) {
                    if ($row['closing'] <= 0) {
                        $statusBadge = '<span class="badge bg-label-danger">Out of Stock</span>';
                    } elseif ($row['closing'] <= $row['min_stock']) {
                        $statusBadge = '<span class="badge bg-label-warning">Low Stock</span>';
                    } else {
                        $statusBadge = '<span class="badge bg-label-success">Excess Stock</span>';
                    }

                    if ($isFabric) {
                        $data[] = [
                            'DT_RowIndex' => $count++,
                            'art_no' => $row['art_no'] ?? 'N/A',
                            'item_name' => $row['item_name'],
                            'brand' => $row['brand'],
                            'style' => $row['style'],
                            'color' => $row['color'],
                            'fabric_type' => $row['fabric_type'],
                            'width' => $row['width'],
                            'min_stock' => number_format($row['min_stock'], 2),
                            'closing' => number_format($row['closing'], 2),
                            'shortage' => number_format($row['shortage'], 2),
                            'status' => $statusBadge,
                        ];
                    } else {
                        $data[] = [
                            'DT_RowIndex' => $count++,
                            'item_name' => $row['item_name'],
                            'min_stock' => number_format($row['min_stock'], 2),
                            'closing' => number_format($row['closing'], 2),
                            'shortage' => number_format($row['shortage'], 2),
                            'status' => $statusBadge,
                        ];
                    }
                }
                break;

            case 'return-report':
                $returnGoodsData = $this->getReturnGoodsData($storeCategoryId, $request)->toArray();
                $totalRecords = count($returnGoodsData);

                if (!empty($search)) {
                    $searchLower = strtolower(trim($search));
                    $returnGoodsData = array_filter($returnGoodsData, function($item) use ($searchLower) {
                        $itemArr = (array) $item;
                        $retDt = $itemArr['return_date'] ? date('d-M-Y', strtotime($itemArr['return_date'])) : '';
                        return (strpos(strtolower($itemArr['return_no'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($itemArr['reference_no'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($itemArr['supplier_name'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($itemArr['item_name'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($itemArr['reason'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($retDt), $searchLower) !== false)
                            || (strpos((string)($itemArr['quantity'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($itemArr['quantity'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($itemArr['rate'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($itemArr['rate'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($itemArr['dn_grand_total'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($itemArr['dn_grand_total'] ?? 0), 2), $searchLower) !== false);
                    });
                }

                $filteredRecords = count($returnGoodsData);

                $calcRows = [];
                $totalQty = 0;
                $totalSubTotal = 0;
                $totalDiscount = 0;
                $totalTaxable = 0;
                $totalCgst = 0;
                $totalSgst = 0;
                $totalIgst = 0;
                $totalRoundOff = 0;
                $totalGrandTotal = 0;

                foreach ($returnGoodsData as $row) {
                    $rowArr = (array) $row;
                    $itemQty = (float) ($rowArr['quantity'] ?? 0);
                    $itemRate = (float) ($rowArr['rate'] ?? 0);
                    $itemAmount = (float) ($rowArr['item_amount'] ?? ($itemQty * $itemRate));
                    $dnSubTotal = (float) ($rowArr['dn_sub_total'] ?? 0);
                    $ratio = ($dnSubTotal > 0) ? ($itemAmount / $dnSubTotal) : 1.0;

                    $subTotal = $itemAmount;
                    $dnDiscount = (float) ($rowArr['dn_discount_amount'] ?? 0);
                    $discount = round($dnDiscount * $ratio, 2);

                    $dnTaxable = (float) ($rowArr['dn_taxable_amount'] ?? 0);
                    if ($dnTaxable > 0) {
                        $taxableValue = round($dnTaxable * $ratio, 2);
                    } else {
                        $taxableValue = round($subTotal - $discount, 2);
                    }

                    $cgstPercent = (float) ($rowArr['dn_cgst_percent'] ?? 0);
                    $sgstPercent = (float) ($rowArr['dn_sgst_percent'] ?? 0);
                    $igstPercent = (float) ($rowArr['dn_igst_percent'] ?? 0);

                    $cgstAmount = round($taxableValue * ($cgstPercent / 100), 2);
                    $sgstAmount = round($taxableValue * ($sgstPercent / 100), 2);
                    $igstAmount = round($taxableValue * ($igstPercent / 100), 2);

                    $dnRoundOff = (float) ($rowArr['dn_round_off'] ?? 0);
                    $roundOffType = $rowArr['dn_round_off_type'] ?? 'Add';
                    $signedRoundOff = ($roundOffType === 'Less') ? -$dnRoundOff : $dnRoundOff;
                    $itemRoundOff = round($signedRoundOff * $ratio, 2);

                    $dnGrandTotal = (float) ($rowArr['dn_grand_total'] ?? 0);
                    if ($ratio >= 0.999 && $ratio <= 1.001) {
                        $totalAmount = $dnGrandTotal;
                        $itemRoundOff = $signedRoundOff;
                        $discount = $dnDiscount;
                        if ($dnTaxable > 0) $taxableValue = $dnTaxable;
                        if ($igstPercent > 0 && (float)($rowArr['dn_tax_amount'] ?? 0) > 0 && $cgstPercent == 0 && $sgstPercent == 0) {
                            $igstAmount = (float)$rowArr['dn_tax_amount'];
                        }
                    } else {
                        $totalAmount = round($taxableValue + $cgstAmount + $sgstAmount + $igstAmount + $itemRoundOff, 2);
                    }

                    $totalQty += $itemQty;
                    $totalSubTotal += $subTotal;
                    $totalDiscount += $discount;
                    $totalTaxable += $taxableValue;
                    $totalCgst += $cgstAmount;
                    $totalSgst += $sgstAmount;
                    $totalIgst += $igstAmount;
                    $totalRoundOff += $itemRoundOff;
                    $totalGrandTotal += $totalAmount;

                    $calcRows[] = [
                        'row' => $rowArr,
                        'sub_total' => $subTotal,
                        'discount' => $discount,
                        'taxable_value' => $taxableValue,
                        'cgst_percent' => $cgstPercent,
                        'cgst_amount' => $cgstAmount,
                        'sgst_percent' => $sgstPercent,
                        'sgst_amount' => $sgstAmount,
                        'igst_percent' => $igstPercent,
                        'igst_amount' => $igstAmount,
                        'round_off' => $itemRoundOff,
                        'total_amount' => $totalAmount,
                    ];
                }

                $totals = [
                    'quantity' => number_format($totalQty, 2),
                    'sub_total' => number_format($totalSubTotal, 2),
                    'discount' => number_format($totalDiscount, 2),
                    'taxable_value' => number_format($totalTaxable, 2),
                    'cgst_amount' => number_format($totalCgst, 2),
                    'sgst_amount' => number_format($totalSgst, 2),
                    'igst_amount' => number_format($totalIgst, 2),
                    'round_off' => ($totalRoundOff != 0 ? ($totalRoundOff > 0 ? '+' : '') . number_format($totalRoundOff, 2) : '0.00'),
                    'grand_total' => number_format($totalGrandTotal, 2),
                ];

                if ($length != -1) {
                    $calcRows = array_slice($calcRows, $start, $length);
                }

                $count = $start + 1;
                foreach ($calcRows as $calc) {
                    $rowArr = $calc['row'];
                    $cgstDisplay = ($calc['cgst_percent'] > 0 || $calc['cgst_amount'] > 0)
                        ? number_format($calc['cgst_percent'], 2) . '% (' . number_format($calc['cgst_amount'], 2) . ')'
                        : '-';
                    $sgstDisplay = ($calc['sgst_percent'] > 0 || $calc['sgst_amount'] > 0)
                        ? number_format($calc['sgst_percent'], 2) . '% (' . number_format($calc['sgst_amount'], 2) . ')'
                        : '-';
                    $igstDisplay = ($calc['igst_percent'] > 0 || $calc['igst_amount'] > 0)
                        ? number_format($calc['igst_percent'], 2) . '% (' . number_format($calc['igst_amount'], 2) . ')'
                        : '-';
                    $roundOffDisplay = ($calc['round_off'] != 0)
                        ? (($calc['round_off'] > 0 ? '+' : '') . number_format($calc['round_off'], 2))
                        : '0.00';

                    $refNo = trim((string) ($rowArr['reference_no'] ?? ''));
                    $returnNoDisplay = '<div class="fw-semibold">' . e($rowArr['return_no'] ?? '-') . '</div>';
                    if ($refNo !== '') {
                        $returnNoDisplay .= '<div class="small text-muted">Ref: ' . e($refNo) . '</div>';
                    }

                    $data[] = [
                        'DT_RowIndex' => $count++,
                        'return_date' => $rowArr['return_date'] ? date('d-M-Y', strtotime($rowArr['return_date'])) : '-',
                        'return_no' => $returnNoDisplay,
                        'supplier_name' => $rowArr['supplier_name'],
                        'item_name' => $rowArr['item_name'],
                        'quantity' => number_format($rowArr['quantity'], 2),
                        'rate' => number_format($rowArr['rate'], 2),
                        'sub_total' => number_format($calc['sub_total'], 2),
                        'discount' => number_format($calc['discount'], 2),
                        'taxable_value' => number_format($calc['taxable_value'], 2),
                        'cgst_percent' => ($calc['cgst_percent'] > 0) ? number_format($calc['cgst_percent'], 2) . '%' : '-',
                        'cgst_amount' => ($calc['cgst_amount'] > 0) ? number_format($calc['cgst_amount'], 2) : '0.00',
                        'sgst_percent' => ($calc['sgst_percent'] > 0) ? number_format($calc['sgst_percent'], 2) . '%' : '-',
                        'sgst_amount' => ($calc['sgst_amount'] > 0) ? number_format($calc['sgst_amount'], 2) : '0.00',
                        'igst_percent' => ($calc['igst_percent'] > 0) ? number_format($calc['igst_percent'], 2) . '%' : '-',
                        'igst_amount' => ($calc['igst_amount'] > 0) ? number_format($calc['igst_amount'], 2) : '0.00',
                        'cgst' => $cgstDisplay,
                        'sgst' => $sgstDisplay,
                        'igst' => $igstDisplay,
                        'round_off' => $roundOffDisplay,
                        'total_amount' => number_format($calc['total_amount'], 2),
                        'reason' => $rowArr['reason'] ?: '-',
                    ];
                }
                break;

            case 'supplier-outstanding':
                $catId = $isFabric ? 1 : (int) $storeCategoryId;
                $summary = $this->buildSupplierOutstandingSummary($request, $catId, (string) ($search ?? ''));
                $totalRecords = $summary['total_records'];
                $filteredRecords = $summary['filtered_records'];
                $totals = $summary['totals'];
                $rows = $summary['rows'];
                if ($length != -1) {
                    $rows = array_slice($rows, $start, $length);
                }
                $data = array_values($rows);
                break;

            case 'supplier-outstanding-bills':
                $catId = $request->filled('store_category_id') ? (int) $request->store_category_id : ($isFabric ? 1 : (int) $storeCategoryId);
                $payload = $this->buildSupplierOutstandingBillsData($request, $catId);
                $parties = $payload['parties'];
                $totalParties = count($parties);
                $loadAll = ($request->get('all') == '1' || $request->get('all') === 'true');
                $page = max(1, (int) ($request->get('page', 1)));
                $perPage = max(1, min(50, (int) ($request->get('per_page', 10))));

                if ($loadAll) {
                    $pagedParties = $parties;
                    $hasMore = false;
                } else {
                    $offset = ($page - 1) * $perPage;
                    $pagedParties = array_slice($parties, $offset, $perPage);
                    $hasMore = ($offset + count($pagedParties)) < $totalParties;
                }

                return response()->json([
                    'store_label' => $payload['store_label'],
                    'party_title' => $payload['party_title'],
                    'period' => $payload['period'],
                    'parties' => array_values($pagedParties),
                    'page' => $page,
                    'per_page' => $perPage,
                    'total_parties' => $totalParties,
                    'has_more' => $hasMore,
                    'grand_total' => $payload['grand_total'],
                ]);

            case 'performance-report':
                $performanceData = $isFabric 
                    ? $this->getFabricSupplierPerformanceData($request) 
                    : $this->getAccessoriesSupplierPerformanceData($request, (int) $storeCategoryId);
                $totalRecords = count($performanceData);

                if (!empty($search)) {
                    $searchLower = strtolower(trim($search));
                    $performanceData = array_filter($performanceData, function($item) use ($searchLower) {
                        return (strpos(strtolower($item['supplier_name'] ?? ''), $searchLower) !== false)
                            || (strpos((string)($item['po_count'] ?? ''), $searchLower) !== false)
                            || (strpos((string)($item['total_po_value'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['total_po_value'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['dn_count'] ?? ''), $searchLower) !== false)
                            || (strpos((string)($item['return_rate'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['corrective_action'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['kpi_grade'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower($item['kpi_label'] ?? ''), $searchLower) !== false);
                    });
                }

                $filteredRecords = count($performanceData);

                $perfCollection = collect($performanceData);
                $totPoCount = $perfCollection->sum('po_count');
                $totOrderedQty = $perfCollection->sum('ordered_qty');
                $totPoValue = $perfCollection->sum('total_po_value');
                $totReceivedQty = $perfCollection->sum('received_qty');
                $totReceivedValue = $perfCollection->sum('received_value');
                $totDelivered = $perfCollection->sum('delivered_count');
                $totOnTime = $perfCollection->sum('on_time_count');
                $totDelayed = $perfCollection->sum('delayed_count');
                $totDelayDays = $perfCollection->sum('total_delay_days');
                $totDnCount = $perfCollection->sum('dn_count');
                $totRejectedQty = $perfCollection->sum('rejected_qty');

                $overallOnTimeRate = $totDelivered > 0 ? round(($totOnTime / $totDelivered) * 100, 1) . '%' : 'N/A';
                $overallAvgDelay = $totDelayed > 0 ? round($totDelayDays / $totDelayed, 1) . ' days' : '0 days';
                $overallReturnRate = ($totPoCount > 0) ? round(($totDnCount / $totPoCount) * 100, 2) : 0;
                $overallKpi = $perfCollection->count() > 0 ? round($perfCollection->avg('kpi_score'), 1) . '%' : '0%';

                $totals = [
                    'po_count' => number_format($totPoCount),
                    'total_po_value' => '₹ ' . number_format($totPoValue, 2),
                    'dn_count' => number_format($totDnCount),
                    'return_rate' => number_format($overallReturnRate, 2) . '%',
                    'order_summary' => number_format($totOrderedQty, 2) . ' / ₹ ' . number_format($totPoValue, 2),
                    'received_summary' => number_format($totReceivedQty, 2) . ' / ₹ ' . number_format($totReceivedValue, 2),
                    'delivery_perf' => $overallOnTimeRate,
                    'delay_days' => $overallAvgDelay,
                    'quality_issues' => number_format($totDnCount) . ' DN | ' . number_format($totRejectedQty, 2) . ' Rej (' . number_format($overallReturnRate, 2) . '%)',
                    'kpi_rating' => $overallKpi,
                ];

                if ($length != -1) {
                    $performanceData = array_slice($performanceData, $start, $length);
                }

                $count = $start + 1;
                foreach ($performanceData as $row) {
                    $orderSummaryHtml = '<div><span class="fw-semibold">' . number_format($row['po_count']) . ' POs</span> · ' . number_format($row['ordered_qty'], 2) . ' Qty</div>'
                        . '<small class="text-primary fw-semibold">₹' . number_format($row['total_po_value'], 2) . '</small>';

                    $fulfillBadge = $row['fulfillment_rate'] >= 90 ? 'text-success' : ($row['fulfillment_rate'] >= 60 ? 'text-warning' : 'text-danger');
                    $receivedSummaryHtml = '<div><span class="fw-semibold">' . number_format($row['received_qty'], 2) . ' Qty</span> <small class="' . $fulfillBadge . '">(' . $row['fulfillment_rate'] . '%)</small></div>'
                        . '<small class="text-muted">₹' . number_format($row['received_value'], 2) . '</small>';

                    if ($row['on_time_rate'] !== null) {
                        $delivBadge = $row['on_time_rate'] >= 90 ? 'bg-label-success' : ($row['on_time_rate'] >= 70 ? 'bg-label-warning' : 'bg-label-danger');
                        $deliveryHtml = '<span class="badge ' . $delivBadge . '">' . $row['on_time_rate'] . '%</span>'
                            . '<div class="small text-muted mt-1">' . $row['on_time_count'] . '/' . $row['delivered_count'] . ' On-Time</div>';
                    } else {
                        $deliveryHtml = '<span class="badge bg-label-secondary">N/A</span>';
                    }

                    if ($row['delayed_count'] > 0) {
                        $delayHtml = '<span class="badge bg-label-danger">' . $row['avg_delay_days'] . ' avg days</span>'
                            . '<div class="small text-muted mt-1">Max: ' . $row['max_delay_days'] . 'd (' . $row['delayed_count'] . ' late)</div>';
                    } else {
                        $delayHtml = '<span class="badge bg-label-success">0 days</span>';
                    }

                    $returnRateVal = (float) $row['return_rate'];
                    $qBadgeClass = 'bg-label-success';
                    if ($returnRateVal > 20 || $row['rejected_qty'] > 0) {
                        $qBadgeClass = $returnRateVal > 20 ? 'bg-label-danger' : 'bg-label-warning';
                    } elseif ($returnRateVal > 5) {
                        $qBadgeClass = 'bg-label-warning';
                    }
                    $qualityHtml = '<span class="badge ' . $qBadgeClass . '">' . $row['dn_count'] . ' DN (' . $row['return_rate'] . '%)</span>'
                        . '<div class="small text-muted mt-1">Rej Qty: ' . number_format($row['rejected_qty'], 2) . '</div>';

                    $correctiveText = e($row['corrective_action']);
                    $correctiveHtml = $row['corrective_action'] === 'No Issues'
                        ? '<span class="text-muted small">No Issues</span>'
                        : '<span class="small text-dark" title="' . $correctiveText . '">' . \Illuminate\Support\Str::limit($correctiveText, 45) . '</span>';

                    $kpiBadgeClass = match ($row['kpi_grade']) {
                        'A' => 'bg-label-success',
                        'B' => 'bg-label-info',
                        'C' => 'bg-label-warning',
                        default => 'bg-label-danger',
                    };
                    $kpiHtml = '<span class="badge ' . $kpiBadgeClass . '">Grade ' . $row['kpi_grade'] . ' (' . $row['kpi_score'] . '%)</span>'
                        . '<div class="small text-muted mt-1">' . $row['kpi_label'] . '</div>';

                    $returnBadgeClass = $returnRateVal > 20 ? 'bg-label-danger' : ($returnRateVal > 5 ? 'bg-label-warning' : 'bg-label-success');
                    $data[] = [
                        'DT_RowIndex' => $count++,
                        'supplier_name' => '<span class="fw-semibold">' . e($row['supplier_name']) . '</span>',
                        'po_count' => number_format($row['po_count']),
                        'total_po_value' => '₹ ' . number_format($row['total_po_value'], 2),
                        'dn_count' => number_format($row['dn_count']),
                        'return_rate' => '<span class="badge ' . $returnBadgeClass . '">' . $row['return_rate'] . '%</span>',
                        'order_summary' => $orderSummaryHtml,
                        'received_summary' => $receivedSummaryHtml,
                        'delivery_perf' => $deliveryHtml,
                        'delay_days' => $delayHtml,
                        'quality_issues' => $qualityHtml,
                        'corrective_action' => $correctiveHtml,
                        'kpi_rating' => $kpiHtml,
                    ];
                }
                break;

            case 'casino-po-report':
                $casinoData = $this->getCasinoPoData($request);
                $totalRecords = count($casinoData);

                if (!empty($search)) {
                    $searchLower = strtolower(trim($search));
                    $casinoData = array_filter($casinoData, function($item) use ($searchLower) {
                        return (strpos(strtolower($item['brand_name'] ?? ''), $searchLower) !== false)
                            || (strpos(strtolower((string)($item['width'] ?? '')), $searchLower) !== false)
                            || (strpos((string)($item['plain'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['plain'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['plain_count'] ?? ''), $searchLower) !== false)
                            || (strpos((string)($item['white'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['white'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['white_count'] ?? ''), $searchLower) !== false)
                            || (strpos((string)($item['print'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['print'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['print_count'] ?? ''), $searchLower) !== false)
                            || (strpos((string)($item['checked'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['checked'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['checked_count'] ?? ''), $searchLower) !== false)
                            || (strpos((string)($item['striped'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['striped'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['striped_count'] ?? ''), $searchLower) !== false)
                            || (strpos((string)($item['total'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['total'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['total_count'] ?? ''), $searchLower) !== false);
                    });
                }

                $filteredRecords = count($casinoData);

                $sumPlain = collect($casinoData)->sum('plain');
                $sumPlainCount = collect($casinoData)->sum('plain_count');
                $sumWhite = collect($casinoData)->sum('white');
                $sumWhiteCount = collect($casinoData)->sum('white_count');
                $sumPrint = collect($casinoData)->sum('print');
                $sumPrintCount = collect($casinoData)->sum('print_count');
                $sumChecked = collect($casinoData)->sum('checked');
                $sumCheckedCount = collect($casinoData)->sum('checked_count');
                $sumStriped = collect($casinoData)->sum('striped');
                $sumStripedCount = collect($casinoData)->sum('striped_count');
                $sumTotal = collect($casinoData)->sum('total');
                $sumTotalCount = collect($casinoData)->sum('total_count');

                $totals = [
                    'plain' => number_format($sumPlain, 2) . ' <span class="badge bg-label-primary rounded-pill ms-1">' . $sumPlainCount . '</span>',
                    'white' => number_format($sumWhite, 2) . ' <span class="badge bg-label-primary rounded-pill ms-1">' . $sumWhiteCount . '</span>',
                    'print' => number_format($sumPrint, 2) . ' <span class="badge bg-label-primary rounded-pill ms-1">' . $sumPrintCount . '</span>',
                    'checked' => number_format($sumChecked, 2) . ' <span class="badge bg-label-primary rounded-pill ms-1">' . $sumCheckedCount . '</span>',
                    'striped' => number_format($sumStriped, 2) . ' <span class="badge bg-label-primary rounded-pill ms-1">' . $sumStripedCount . '</span>',
                    'total' => number_format($sumTotal, 2) . ' <span class="badge bg-primary text-white rounded-pill ms-1">' . $sumTotalCount . '</span>'
                ];

                if ($length != -1) {
                    $casinoData = array_slice($casinoData, $start, $length);
                }

                $count = $start + 1;
                foreach ($casinoData as $row) {
                    $bName = $row['brand_name'] ?? '';
                    $wVal = $row['width'] ?: '';

                    $formatCell = function($meters, $itemCount, $styleName, $isTotal = false) use ($bName, $wVal) {
                        $mFormatted = number_format((float) $meters, 2);
                        $hasData = ($itemCount > 0 || (float)$meters > 0);
                        $badgeClass = $isTotal ? 'bg-primary text-white' : ($itemCount > 0 ? 'bg-label-primary' : 'bg-label-secondary');
                        $cursorClass = $hasData ? 'cursor-pointer text-primary fw-semibold casino-drilldown-cell text-decoration-underline' : 'text-dark';

                        return '<span class="' . $cursorClass . '" data-brand="' . htmlspecialchars($bName) . '" data-width="' . htmlspecialchars($wVal) . '" data-style="' . $styleName . '" style="' . ($hasData ? 'cursor: pointer;' : '') . '">' .
                            '<span class="' . ($isTotal ? 'fw-bold' : '') . '">' . $mFormatted . '</span> ' .
                            '<span class="badge ' . $badgeClass . ' rounded-pill ms-1">' . $itemCount . '</span>' .
                        '</span>';
                    };

                    $data[] = [
                        'DT_RowIndex' => $count++,
                        'brand_name' => $row['brand_name'],
                        'width' => $row['width'] ?: '-',
                        'plain' => $formatCell($row['plain'], $row['plain_count'] ?? 0, 'PLAIN'),
                        'white' => $formatCell($row['white'], $row['white_count'] ?? 0, 'WHITE'),
                        'print' => $formatCell($row['print'], $row['print_count'] ?? 0, 'PRINT'),
                        'checked' => $formatCell($row['checked'], $row['checked_count'] ?? 0, 'CHECKED'),
                        'striped' => $formatCell($row['striped'], $row['striped_count'] ?? 0, 'STRIPED'),
                        'total' => $formatCell($row['total'], $row['total_count'] ?? 0, 'TOTAL', true),
                    ];
                }
                break;

            case 'brandwise-minstock-report':
                $brandwiseData = $this->getBrandwiseMinStockData($request);
                $totalRecords = count($brandwiseData);

                if (!empty($search)) {
                    $searchLower = strtolower($search);
                    $brandwiseData = array_filter($brandwiseData, function($item) use ($searchLower) {
                        // Search art_no
                        if (strpos(strtolower($item['art_no'] ?? ''), $searchLower) !== false) return true;
                        if (strpos(strtolower($item['brand_name'] ?? ''), $searchLower) !== false) return true;
                        // Search inside WIP rows c_no & remarks
                        foreach ($item['matrix']['wips'] ?? [] as $wip) {
                            if (strpos(strtolower($wip['unit'] ?? ''), $searchLower) !== false) return true;
                            if (strpos(strtolower($wip['c_no'] ?? ''), $searchLower) !== false) return true;
                            if (strpos(strtolower($wip['remarks'] ?? ''), $searchLower) !== false) return true;
                        }
                        return false;
                    });
                }

                $filteredRecords = count($brandwiseData);

                if ($length != -1) {
                    $brandwiseData = array_slice($brandwiseData, $start, $length);
                }

                $data = array_values($brandwiseData);
                break;

            case 'brandwise-po-drilldown':
                return $this->getBrandwisePoDrilldownData($request);

            case 'cost-report':
                $costData = $this->getAverageCostData($request, (int) $storeCategoryId);
                $totalRecords = count($costData);

                if (!empty($search)) {
                    $searchLower = strtolower(trim($search));
                    $costData = array_filter($costData, function($item) use ($searchLower) {
                        return (strpos(strtolower($item['item_name'] ?? ''), $searchLower) !== false)
                            || (strpos((string)($item['total_qty'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['total_qty'] ?? 0)), $searchLower) !== false)
                            || (strpos((string)($item['total_amount'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['total_amount'] ?? 0), 2), $searchLower) !== false)
                            || (strpos((string)($item['average_cost'] ?? ''), $searchLower) !== false)
                            || (strpos(number_format((float)($item['average_cost'] ?? 0), 2), $searchLower) !== false);
                    });
                }

                $filteredRecords = count($costData);

                $totQty = collect($costData)->sum('total_qty');
                $totAmount = collect($costData)->sum('total_amount');
                $overallAvgCost = ($totQty > 0) ? round($totAmount / $totQty, 2) : 0;

                $totals = [
                    'total_qty' => number_format($totQty, 2),
                    'total_amount' => '₹ ' . number_format($totAmount, 2),
                    'average_cost' => '₹ ' . number_format($overallAvgCost, 2),
                ];

                if ($length != -1) {
                    $costData = array_slice($costData, $start, $length);
                }

                $count = $start + 1;
                foreach ($costData as $row) {
                    $data[] = [
                        'DT_RowIndex' => $count++,
                        'item_name' => $row['item_name'],
                        'total_qty' => number_format($row['total_qty'], 2),
                        'total_amount' => number_format($row['total_amount'], 2),
                        'average_cost' => number_format($row['average_cost'], 2),
                    ];
                }
                break;
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $data,
            'totals' => $totals,
            'highlights' => $highlights ?? null,
        ]);
    }

    public function getBrandwiseMinStockData(Request $request, bool $forExport = false)
    {
        $brandId  = $request->brand_id;
        $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : null;
        $toDate   = $request->to_date   ? date('Y-m-d', strtotime($request->to_date))   : null;
        
        if (!$brandId) {
            $firstBrand = DB::table('brands')->where('status', 'Active')->whereNull('deleted_at')->where('brand_name', 'like', 'CASINO%')->first() ?? DB::table('brands')->where('status', 'Active')->whereNull('deleted_at')->first();
            $brandId = $firstBrand ? $firstBrand->id : null;
        }

        if (!$brandId) {
            return [];
        }

        $artNos = DB::table('stock_entry_items')->where('brand_id', $brandId)->whereNotNull('art_no')->where('art_no', '!=', '')->whereNull('deleted_at')->distinct()->pluck('art_no')->toArray();

        if (empty($artNos)) {
            $artNos = DB::table('job_card_fabric_details as jcfd')->join('job_card_entries as jce', 'jcfd.job_card_entry_id', '=', 'jce.id')->where('jce.brand_id', $brandId)->whereNotNull('jcfd.art_no')->where('jcfd.art_no', '!=', '')->whereNull('jcfd.deleted_at')->distinct()->pluck('jcfd.art_no')->toArray();
        }

        if (empty($artNos)) {
            return [];
        }

        // -------------------------------------------------------------
        // BRAND-LEVEL AGGREGATES (Run ONCE, outside loop)
        // -------------------------------------------------------------
        // Dhoti Stock (store_type_id = 2 or store_category_id = 2 for selected brand)
        $dhotiStockVal = floatval(DB::table('stock_entry_items as sei')
            ->leftJoin('stock_entries as se', 'sei.stock_entry_id', '=', 'se.id')
            ->leftJoin('grn_entries as ge', 'se.grn_entry_id', '=', 'ge.id')
            ->leftJoin('purchase_invoices as pi', 'ge.purchase_invoice_id', '=', 'pi.id')
            ->leftJoin('purchase_orders as po', 'pi.purchase_order_id', '=', 'po.id')
            ->leftJoin('raw_materials as rm', 'sei.item_id', '=', 'rm.id')
            ->leftJoin('items as it', 'sei.item_id', '=', 'it.id')
            ->where('sei.brand_id', $brandId)
            ->where(function($q) {
                $q->where('sei.store_type_id', 2)
                  ->orWhere('se.store_type_id', 2)
                  ->orWhere('po.store_type_id', 2)
                  ->orWhere('rm.store_category_id', 2)
                  ->orWhere('it.store_category_id', 2);
            })
            ->whereNull('sei.deleted_at')
            ->sum(DB::raw('sei.qty_in - COALESCE(sei.qty_out, 0)')));

        // Dhoti Reorder (PO Qty for store_type_id = 2 or store_category_id = 2 for selected brand)
        $dhotiReorderVal = floatval(DB::table('purchase_order_items as poi')
            ->join('purchase_orders as po', 'poi.purchase_order_id', '=', 'po.id')
            ->leftJoin('raw_materials as rm', 'poi.raw_material_id', '=', 'rm.id')
            ->where('poi.brand_id', $brandId)
            ->where(function($q) {
                $q->where('po.store_type_id', 2)
                  ->orWhere('rm.store_category_id', 2);
            })
            ->whereNull('po.deleted_at')
            ->whereNull('poi.deleted_at')
            ->sum('poi.quantity'));

        // Dhoti Received (for selected brand)
        $dhotiReceivedVal = floatval(DB::table('grn_entry_items as gei')
            ->join('grn_entries as ge', 'gei.grn_entry_id', '=', 'ge.id')
            ->leftJoin('purchase_invoices as pi', 'ge.purchase_invoice_id', '=', 'pi.id')
            ->leftJoin('purchase_orders as po', 'pi.purchase_order_id', '=', 'po.id')
            ->leftJoin('purchase_order_items as poi', 'poi.purchase_order_id', '=', 'po.id')
            ->leftJoin('raw_materials as rm', 'poi.raw_material_id', '=', 'rm.id')
            ->where('poi.brand_id', $brandId)
            ->where(function($q) {
                $q->where('po.store_type_id', 2)
                  ->orWhere('rm.store_category_id', 2);
            })
            ->whereNull('ge.deleted_at')
            ->whereNull('gei.deleted_at')
            ->whereNull('pi.deleted_at')
            ->whereNull('po.deleted_at')
            ->sum('gei.qty_received'));

        $dhotiPendingVal = max(0, $dhotiReorderVal - $dhotiReceivedVal);

        // -------------------------------------------------------------
        // BULK QUERIES FOR ALL ART NOS (Run ONCE, outside loop)
        // -------------------------------------------------------------
        // Order Fabric PO Qty per art_no
        $orderFabricMap = DB::table('grn_entry_items as gei')->join('grn_entries as ge', 'gei.grn_entry_id', '=', 'ge.id')->leftJoin('purchase_invoices as pi', 'ge.purchase_invoice_id', '=', 'pi.id')->leftJoin('purchase_orders as po', 'pi.purchase_order_id', '=', 'po.id')->where('po.store_type_id', 1)->whereIn('gei.art_no', $artNos)->whereNull('ge.deleted_at')->whereNull('gei.deleted_at')->whereNull('pi.deleted_at')->whereNull('po.deleted_at')->select('gei.art_no', DB::raw('SUM(gei.qty_ordered) as total_qty'))->groupBy('gei.art_no')->pluck('total_qty', 'art_no');

        // Order Fabric PO Numbers per art_no (skip during Excel export where PO numbers are not rendered)
        $orderFabricPoNumbers = $forExport
            ? collect()
            : DB::table('grn_entry_items as gei')->join('grn_entries as ge', 'gei.grn_entry_id', '=', 'ge.id')->leftJoin('purchase_invoices as pi', 'ge.purchase_invoice_id', '=', 'pi.id')->leftJoin('purchase_orders as po', 'pi.purchase_order_id', '=', 'po.id')->where('po.store_type_id', 1)->whereIn('gei.art_no', $artNos)->whereNotNull('po.po_number')->whereNull('ge.deleted_at')->whereNull('gei.deleted_at')->whereNull('pi.deleted_at')->whereNull('po.deleted_at')->select('gei.art_no', 'po.po_number')->distinct()->orderBy('po.id', 'desc')->get()->groupBy('art_no');

        // Fabric Stock per art_no (include store_type_id = 1 or stock_type = raw_material)
        $fabricStockMap = DB::table('stock_entry_items')
            ->where(function($q) {
                $q->where('store_type_id', 1)
                  ->orWhere('stock_type', 'raw_material');
            })
            ->where('brand_id', $brandId)
            ->whereIn('art_no', $artNos)
            ->whereNull('deleted_at')
            ->select('art_no', DB::raw('SUM(qty_in - COALESCE(qty_out, 0)) as total_stock'))->groupBy('art_no')->pluck('total_stock', 'art_no');

        // FG Min Stock records bulk
        $minRecordsBulk = DB::table('fg_min_stocks as fms')->join('stock_entry_items as sei', 'fms.stock_entry_item_id', '=', 'sei.id')->whereIn('sei.art_no', $artNos)->where('fms.status', 'Active')->whereNull('fms.deleted_at')->whereNull('sei.deleted_at')->select('sei.art_no', 'sei.sleeve_type', 'sei.size', 'fms.min_stock')->get()->groupBy('art_no');

        // FG Current Stock bulk
        $fgQuery = DB::table('stock_entry_items')->whereIn('art_no', $artNos)->where('stock_type', 'finished_goods')->whereNull('deleted_at');
        if ($fromDate) {
            $fgQuery->whereDate('created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $fgQuery->whereDate('created_at', '<=', $toDate);
        }
        $fgRecordsBulk = $fgQuery->select('art_no', 'sleeve_type', 'size', DB::raw('SUM(qty_in - COALESCE(qty_out, 0)) as total_qty'))->groupBy('art_no', 'sleeve_type', 'size')->get()->groupBy('art_no');

        // Job Cards moved to FG via Posted Production Receipts
        $fgJcIds = DB::table('production_receipts')
            ->where('status', 'Posted')
            ->whereNotNull('job_card_id')
            ->pluck('job_card_id')
            ->unique()
            ->toArray();

        // WIP bulk - Group by art_no, job_card_id, job_card_no, remarks, size
        $wipQuery = DB::table('job_card_matrix_quantities as jcmq')
            ->join('job_card_fabric_details as jcfd', 'jcmq.job_card_fabric_detail_id', '=', 'jcfd.id')
            ->join('job_card_entries as jce', 'jcfd.job_card_entry_id', '=', 'jce.id')
            ->leftJoin('service_providers as sp', 'jce.service_provider_id', '=', 'sp.id')
            ->whereIn('jcfd.art_no', $artNos)
            ->whereNotIn('jce.status', ['cancelled'])
            ->whereNotIn('jce.id', $fgJcIds)
            ->whereNull('jcmq.deleted_at')
            ->whereNull('jcfd.deleted_at');
        if ($fromDate) {
            $wipQuery->whereDate('jce.job_card_date', '>=', $fromDate);
        }
        if ($toDate) {
            $wipQuery->whereDate('jce.job_card_date', '<=', $toDate);
        }
        $wipRecordsBulk = $wipQuery->select(
                'jcfd.art_no',
                'jce.id as job_card_id',
                'jce.job_card_no',
                'jce.remarks',
                'sp.name as unit_name',
                'jcmq.size',
                DB::raw('SUM(COALESCE(jcmq.qty_fs, 0)) as wip_fs'),
                DB::raw('SUM(COALESCE(jcmq.qty_hs, 0)) as wip_hs')
            )
            ->groupBy('jcfd.art_no', 'jce.id', 'jce.job_card_no', 'jce.remarks', 'sp.name', 'jcmq.size')
            ->get()
            ->groupBy('art_no');

        // Bulk preload schedules and tasks for all WIP job cards to resolve Stage Status
        $allWipJcIds = [];
        foreach ($wipRecordsBulk as $artRecords) {
            foreach ($artRecords as $r) {
                if (!empty($r->job_card_id)) {
                    $allWipJcIds[$r->job_card_id] = $r->job_card_id;
                }
            }
        }
        $allWipJcIds = array_values($allWipJcIds);

        $schedulesByJc = collect();
        $tasksByJc = collect();
        $opsByJc = collect();
        if (!empty($allWipJcIds)) {
            $schedulesByJc = DB::table('process_schedules')->whereIn('job_card_entry_id', $allWipJcIds)->whereNull('deleted_at')->select('id', 'job_card_entry_id', 'stage', 'status')->orderBy('id', 'asc')->get()->groupBy('job_card_entry_id');

            $tasksByJc = DB::table('tasks')->whereIn('job_card_entry_id', $allWipJcIds)->whereNull('deleted_at')->select('id', 'job_card_entry_id', 'stage_id', 'status')->get()->groupBy('job_card_entry_id');

            $opsByJc = DB::table('job_card_operations as jco')->leftJoin('operation_stages as os', 'jco.operation_stage_id', '=', 'os.id')->whereIn('jco.job_card_entry_id', $allWipJcIds)->select('jco.id', 'jco.job_card_entry_id', 'jco.operation_stage_id', 'os.operation_stage_name')->orderBy('jco.id', 'asc')->get()->groupBy('job_card_entry_id');
        }

        // Pre-index MIN and FG records in O(N) to avoid repeated Collection::filter() closures inside the art_no loop
        $fsSleeves = ['F/S', 'FULL', 'F', 'FS'];
        $hsSleeves = ['H/S', 'HALF', 'H', 'HS'];

        $minIndexed = [];
        foreach ($minRecordsBulk as $art => $recs) {
            foreach ($recs as $item) {
                $st = strtoupper(trim($item->sleeve_type ?? ''));
                $sz = (string) ($item->size ?? '');
                $val = floatval($item->min_stock ?? 0);
                if (in_array($st, $fsSleeves, true)) {
                    $minIndexed[$art]['fs'][$sz] = ($minIndexed[$art]['fs'][$sz] ?? 0) + $val;
                } elseif (in_array($st, $hsSleeves, true)) {
                    $minIndexed[$art]['hs'][$sz] = ($minIndexed[$art]['hs'][$sz] ?? 0) + $val;
                }
            }
        }

        $fgIndexed = [];
        foreach ($fgRecordsBulk as $art => $recs) {
            foreach ($recs as $item) {
                $st = strtoupper(trim($item->sleeve_type ?? ''));
                $sz = (string) ($item->size ?? '');
                $val = floatval($item->total_qty ?? 0);
                if (in_array($st, $fsSleeves, true)) {
                    $fgIndexed[$art]['fs'][$sz] = ($fgIndexed[$art]['fs'][$sz] ?? 0) + $val;
                } elseif (in_array($st, $hsSleeves, true)) {
                    $fgIndexed[$art]['hs'][$sz] = ($fgIndexed[$art]['hs'][$sz] ?? 0) + $val;
                }
            }
        }

        $sizes = ['36', '38', '40', '42', '44', '46', '48', '50'];
        $result = [];

        foreach ($artNos as $artNo) {
            $orderFabricVal = floatval($orderFabricMap[$artNo] ?? 0);
            $fabricStockVal = floatval($fabricStockMap[$artNo] ?? 0);

            $artWipRecords = $wipRecordsBulk->get($artNo, collect());

            // Build Matrix Arrays
            $matrixMin = ['fs' => [], 'hs' => [], 'fs_tl' => 0, 'hs_tl' => 0, 'gross_total' => 0];
            $matrixFg  = ['fs' => [], 'hs' => [], 'fs_tl' => 0, 'hs_tl' => 0, 'gross_total' => 0];
            $matrixTot = ['fs' => [], 'hs' => [], 'fs_tl' => 0, 'hs_tl' => 0, 'gross_total' => 0];

            // 1. MIN & 2. FG
            foreach ($sizes as $sz) {
                $minFsVal = floatval($minIndexed[$artNo]['fs'][$sz] ?? 0);
                $minHsVal = floatval($minIndexed[$artNo]['hs'][$sz] ?? 0);

                $matrixMin['fs'][$sz] = $minFsVal;
                $matrixMin['hs'][$sz] = $minHsVal;
                $matrixMin['fs_tl'] += $minFsVal;
                $matrixMin['hs_tl'] += $minHsVal;

                $fgFsVal = floatval($fgIndexed[$artNo]['fs'][$sz] ?? 0);
                $fgHsVal = floatval($fgIndexed[$artNo]['hs'][$sz] ?? 0);

                $matrixFg['fs'][$sz] = $fgFsVal;
                $matrixFg['hs'][$sz] = $fgHsVal;
                $matrixFg['fs_tl'] += $fgFsVal;
                $matrixFg['hs_tl'] += $fgHsVal;

                // Seed total with FG
                $matrixTot['fs'][$sz] = $fgFsVal;
                $matrixTot['hs'][$sz] = $fgHsVal;
            }
            $matrixMin['gross_total'] = $matrixMin['fs_tl'] + $matrixMin['hs_tl'];
            $matrixFg['gross_total'] = $matrixFg['fs_tl'] + $matrixFg['hs_tl'];

            // 3. WIP rows (WIP-1, WIP-2, ...)
            $wipByJc = $artWipRecords->groupBy('job_card_no');
            $wipList = [];
            $wipIdx = 1;

            if ($wipByJc->count() > 0) {
                foreach ($wipByJc as $jcNo => $jcSizes) {
                    $firstRec = $jcSizes->first();
                    $stageStatus = $this->resolveJobCardCurrentStage($firstRec->job_card_id ?? 0, $schedulesByJc, $tasksByJc, $opsByJc);

                    // Skip completed or moved to FG
                    if (in_array($firstRec->job_card_id ?? 0, $fgJcIds)) {
                        continue;
                    }

                    $wipItem = [
                        'label' => 'WIP-' . $wipIdx++,
                        'unit' => ($firstRec && !empty($firstRec->unit_name)) ? $firstRec->unit_name : '-',
                        'c_no' => $jcNo,
                        'stage_status' => $stageStatus,
                        'remarks' => ($firstRec && !empty($firstRec->remarks)) ? $firstRec->remarks : '-',
                        'fs' => [],
                        'hs' => [],
                        'fs_tl' => 0,
                        'hs_tl' => 0,
                        'gross_total' => 0,
                    ];
                    $jcBySize = [];
                    foreach ($jcSizes as $szRow) {
                        $jcBySize[(string) ($szRow->size ?? '')] = $szRow;
                    }
                    foreach ($sizes as $sz) {
                        $szRow = $jcBySize[$sz] ?? null;
                        $wFs = floatval($szRow ? $szRow->wip_fs : 0);
                        $wHs = floatval($szRow ? $szRow->wip_hs : 0);
                        $wipItem['fs'][$sz] = $wFs;
                        $wipItem['hs'][$sz] = $wHs;
                        $wipItem['fs_tl'] += $wFs;
                        $wipItem['hs_tl'] += $wHs;

                        // Add to TOTAL
                        $matrixTot['fs'][$sz] += $wFs;
                        $matrixTot['hs'][$sz] += $wHs;
                    }
                    $wipItem['gross_total'] = $wipItem['fs_tl'] + $wipItem['hs_tl'];
                    $wipList[] = $wipItem;
                }
            }

            if (empty($wipList)) {
                $emptyWip = [
                    'label' => 'WIP-1',
                    'unit' => '-',
                    'c_no' => '-',
                    'stage_status' => '-',
                    'remarks' => '-',
                    'fs' => [],
                    'hs' => [],
                    'fs_tl' => 0,
                    'hs_tl' => 0,
                    'gross_total' => 0,
                ];
                foreach ($sizes as $sz) {
                    $emptyWip['fs'][$sz] = 0;
                    $emptyWip['hs'][$sz] = 0;
                }
                $wipList[] = $emptyWip;
            }

            // Calculate TOTAL T/L and gross_total
            foreach ($sizes as $sz) {
                $matrixTot['fs_tl'] += $matrixTot['fs'][$sz];
                $matrixTot['hs_tl'] += $matrixTot['hs'][$sz];
            }
            $matrixTot['gross_total'] = $matrixTot['fs_tl'] + $matrixTot['hs_tl'];

            $artPoNumbers = isset($orderFabricPoNumbers[$artNo]) 
                ? $orderFabricPoNumbers[$artNo]->pluck('po_number')->unique()->values()->toArray() 
                : [];

            $result[] = [
                'art_no'        => $artNo,
                'order_fabric'  => number_format($orderFabricVal, 2),
                'po_numbers'    => $artPoNumbers,
                'fabric_stock'  => number_format($fabricStockVal, 2),
                'dhoti_stock'   => number_format($dhotiStockVal, 2),
                'dhoti_reorder' => number_format($dhotiReorderVal, 2),
                'dhoti_pending' => number_format($dhotiPendingVal, 2),
                'matrix'        => [
                    'min'   => $matrixMin,
                    'fg'    => $matrixFg,
                    'wips'  => $wipList,
                    'total' => $matrixTot,
                ]
            ];
        }

        return $result;
    }

    private function resolveJobCardCurrentStage($jobCardId, $schedulesByJc, $tasksByJc, $opsByJc)
    {
        if (!$jobCardId) return '-';

        $schedules = $schedulesByJc->get($jobCardId, collect());
        if ($schedules->isNotEmpty()) {
            $tasks = $tasksByJc->get($jobCardId, collect());

            foreach ($schedules as $schedule) {
                $scheduleTasks = $tasks->where('stage_id', $schedule->id);

                $isCompleted = false;
                if (strtolower(trim($schedule->status ?? '')) === 'completed') {
                    $isCompleted = true;
                } elseif ($scheduleTasks->isNotEmpty() && $scheduleTasks->every(function($t) {
                    return strtolower(trim($t->status ?? '')) === 'completed';
                })) {
                    $isCompleted = true;
                }

                if (!$isCompleted) {
                    return strtoupper(trim($schedule->stage ?? ''));
                }
            }

            return 'COMPLETED';
        }

        $operations = $opsByJc->get($jobCardId, collect());
        if ($operations->isNotEmpty()) {
            $tasks = $tasksByJc->get($jobCardId, collect());

            foreach ($operations as $op) {
                $stageName = strtoupper(trim($op->operation_stage_name ?? ''));
                $osId = $op->operation_stage_id;

                $opTasks = $tasks->filter(function($t) use ($osId) {
                    return $t->stage_id == $osId;
                });

                $isCompleted = false;
                if ($opTasks->isNotEmpty() && $opTasks->every(function($t) {
                    return strtolower(trim($t->status ?? '')) === 'completed';
                })) {
                    $isCompleted = true;
                }

                if (!$isCompleted) {
                    return $stageName ?: 'CUTTING';
                }
            }

            return 'COMPLETED';
        }

        return 'CUTTING';
    }

    public function exportBrandwiseMinStockExcel(Request $request)
    {
        $brandwiseData = $this->getBrandwiseMinStockData($request);

        $search = $request->search;
        if (!empty($search)) {
            $searchLower = strtolower($search);
            $brandwiseData = array_filter($brandwiseData, function($item) use ($searchLower) {
                if (strpos(strtolower($item['art_no'] ?? ''), $searchLower) !== false) return true;
                foreach ($item['matrix']['wips'] ?? [] as $wip) {
                    if (strpos(strtolower($wip['unit'] ?? ''), $searchLower) !== false) return true;
                    if (strpos(strtolower($wip['c_no'] ?? ''), $searchLower) !== false) return true;
                    if (strpos(strtolower($wip['stage_status'] ?? ''), $searchLower) !== false) return true;
                    if (strpos(strtolower($wip['remarks'] ?? ''), $searchLower) !== false) return true;
                }
                return false;
            });
        }

        $brandwiseData = array_values($brandwiseData);

        $brandName = 'CASINO DHOTI MATCHING';
        if ($request->filled('brand_id')) {
            $brandObj = \App\Models\Brand::find($request->brand_id);
            if ($brandObj) {
                $brandName = $brandObj->brand_name;
            }
        }
        $reportDate = date('d.m.Y');
        $title = strtoupper($brandName) . ' STOCK DETAILS ' . $reportDate;
        $fileName = str_replace([' ', '/', '\\', ':', '*'], '_', strtoupper($brandName)) . '_STOCK_DETAILS_' . date('Ymd_His') . '.xlsx';
        $isDhotiBrand = (strpos(strtoupper($brandName), 'CASINO DHOTI SHIRT') !== false);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\BrandwiseMinStockExport($brandwiseData, $brandName, $reportDate, $title, $isDhotiBrand),
            $fileName
        );
    }

    private function applyFabricWidthFilter($query, $fabricWidthId, string $widthName): void
    {
        $wIds = !empty($widthName) && $widthName !== 'N/A' && $widthName !== '-'
            ? DB::table('fabric_sizes')->where('width', $widthName)->pluck('id')->toArray()
            : [];
        $defaultWidthIds = DB::table('fabric_sizes')->where('width', '36')->pluck('id')->map('intval')->toArray();
        $isDefault36Width = ($widthName === '36')
            || ($fabricWidthId && in_array((int) $fabricWidthId, $defaultWidthIds, true));

        $includeMissingWidth = function ($sub) use ($widthName) {
            $sub->where(function ($w) {
                $w->whereNull('fabric_width_id')->orWhere('fabric_width_id', 0);
            })->where(function ($s) use ($widthName) {
                $s->whereNull('size')->orWhere('size', '');
                if (!empty($widthName) && $widthName !== 'N/A' && $widthName !== '-') {
                    $s->orWhere('size', $widthName);
                }
            });
        };

        if ($fabricWidthId && $fabricWidthId > 0) {
            if ($isDefault36Width) {
                $query->where(function ($q) use ($fabricWidthId, $includeMissingWidth) {
                    $q->where('fabric_width_id', $fabricWidthId)
                      ->orWhere($includeMissingWidth);
                });
            } else {
                $query->where(function ($q) use ($fabricWidthId, $widthName) {
                    $q->where('fabric_width_id', $fabricWidthId);
                    if (!empty($widthName) && $widthName !== 'N/A' && $widthName !== '-') {
                        $q->orWhere(function ($sub) use ($widthName) {
                            $sub->where(function ($w) {
                                $w->whereNull('fabric_width_id')->orWhere('fabric_width_id', 0);
                            })->where('size', $widthName);
                        });
                    }
                });
            }
        } elseif (!empty($widthName) && $widthName !== 'N/A' && $widthName !== '-') {
            $query->where(function ($q) use ($wIds, $widthName, $isDefault36Width, $includeMissingWidth) {
                if (!empty($wIds)) {
                    $q->whereIn('fabric_width_id', $wIds)->orWhere('size', $widthName);
                } else {
                    $q->where('size', $widthName);
                }
                if ($isDefault36Width) {
                    $q->orWhere($includeMissingWidth);
                }
            });
        }
    }

    /**
     * Expand brand IDs for fabric stock report so CASINO DHOTI SHIRT is merged with CASINO DHOTI SET.
     */
    private function getMergedStockBrandIds(?int $brandId = null, string $brandName = ''): array
    {
        $resolvedName = strtoupper(trim($brandName));
        if ($resolvedName === '' && $brandId && $brandId > 0) {
            $b = \App\Models\Brand::find($brandId);
            $resolvedName = $b ? strtoupper(trim((string) $b->brand_name)) : '';
        }

        if (in_array($resolvedName, ['CASINO DHOTI SET', 'CASINO DHOTI SHIRT'], true)) {
            $ids = \App\Models\Brand::whereIn(DB::raw('UPPER(TRIM(brand_name))'), ['CASINO DHOTI SET', 'CASINO DHOTI SHIRT'])
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            if (!empty($ids)) {
                return $ids;
            }
        }

        return ($brandId && $brandId > 0) ? [(int) $brandId] : [];
    }

    private function getStockReportStylesData(Request $request)
    {
        $brandId = $request->brand_id;
        $brandName = trim($request->brand ?? '');
        $fabricWidthId = $request->fabric_width_id;
        $widthName = trim($request->width ?? '');
        $toDate = $request->to_date ? date('Y-m-d 23:59:59', strtotime($request->to_date)) : null;

        $bIds = !empty($brandName) && $brandName !== 'N/A' ? DB::table('brands')->where('brand_name', $brandName)->pluck('id')->toArray() : [];

        $query = \App\Models\StockEntryItem::with(['style', 'grnEntryItem'])
            ->where('stock_type', 'raw_material')
            ->where('store_category_id', 1)
            ->whereNull('deleted_at');

        $mergedBrandIds = $this->getMergedStockBrandIds($brandId ? (int) $brandId : null, $brandName);
        if (!empty($mergedBrandIds)) {
            $query->whereIn('brand_id', $mergedBrandIds);
        } elseif (!empty($bIds)) {
            $query->whereIn('brand_id', $bIds);
        } elseif (!empty($brandName) && $brandName !== 'N/A') {
            $query->whereHas('brand', function($b) use ($brandName) {
                $b->where('brand_name', $brandName);
            });
        }

        $this->applyFabricWidthFilter($query, $fabricWidthId, $widthName);

        if ($toDate) {
            $query->where('created_at', '<=', $toDate);
        }
        if ($request->supplier_id) {
            $query->whereHas('grnEntryItem.grnEntry', function($q) use ($request) {
                $q->where('supplier_id', $request->supplier_id);
            });
        }

        $stockItems = $query->get();
        $styleGroups = [];

        foreach ($stockItems as $item) {
            $styleName = $item->style ? strtoupper($item->style->style_name) : 'OTHER';
            $styleId = $item->style_id ?: 0;
            
            if (!isset($styleGroups[$styleId])) {
                $styleGroups[$styleId] = [
                    'style_id' => $styleId,
                    'style' => $styleName,
                    'total_qty_raw' => 0,
                    'stock_value_raw' => 0,
                ];
            }
            
            $effectiveOut = (float) ($item->qty_out ?? 0);
            $qty = round((float) $item->qty_in - $effectiveOut, 2);
            $rate = (float)($item->price ?: 0);
            if ($item->grnEntryItem && $item->grnEntryItem->rate > 0) {
                $rate = (float)$item->grnEntryItem->rate;
            }
            
            $styleGroups[$styleId]['total_qty_raw'] += $qty;
            $styleGroups[$styleId]['stock_value_raw'] += ($qty * $rate);
        }

        $rows = [];
        $totQty = 0;
        $totVal = 0;

        foreach ($styleGroups as $sg) {
            if (round($sg['total_qty_raw'], 2) == 0 && round($sg['stock_value_raw'], 2) == 0) continue;
            
            $totQty += $sg['total_qty_raw'];
            $totVal += $sg['stock_value_raw'];

            $rows[] = [
                'style_id' => $sg['style_id'],
                'style' => $sg['style'],
                'total_qty' => number_format($sg['total_qty_raw'], 2),
                'stock_value' => '₹' . number_format($sg['stock_value_raw'], 2),
                'total_qty_raw' => $sg['total_qty_raw'],
                'stock_value_raw' => $sg['stock_value_raw'],
            ];
        }

        return response()->json([
            'draw' => intval($request->draw ?? 1),
            'recordsTotal' => count($rows),
            'recordsFiltered' => count($rows),
            'data' => $rows,
            'totals' => [
                'total_qty' => number_format($totQty, 2),
                'stock_value' => '₹' . number_format($totVal, 2),
            ]
        ]);
    }

    private function getStockReportDrilldownData(Request $request, $storeCategoryId = null)
    {
        $resolvedCategoryId = (int) ($storeCategoryId ?? $request->store_category_id ?? 1);
        if (in_array($resolvedCategoryId, [2, 7], true) || $request->is_fabric === 'false' || ($request->has('item_name') && !$request->has('brand'))) {
            $drillCategoryId = $resolvedCategoryId !== 1 ? $resolvedCategoryId : 2;
            return $this->getAccessoriesStockDrilldownData($request, $drillCategoryId);
        }

        $brandId = $request->brand_id;
        $brandName = trim($request->brand ?? '');
        $fabricWidthId = $request->fabric_width_id;
        $widthName = trim($request->width ?? '');
        $styleId = $request->style_id;
        $styleName = trim($request->style_name ?? ($request->style ?? ''));
        $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : null;
        $toDate = $request->to_date ? date('Y-m-d 23:59:59', strtotime($request->to_date)) : null;

        $bIds = !empty($brandName) && $brandName !== 'N/A' ? DB::table('brands')->where('brand_name', $brandName)->pluck('id')->toArray() : [];

        $query = \App\Models\StockEntryItem::with([
            'stockEntry.grnEntry.purchaseInvoice',
            'grnEntryItem.grnEntry.purchaseInvoice',
            'storeLocation',
            'uom',
            'fabricWidth',
            'rawMaterial',
            'brand',
            'style'
        ])
        ->where('stock_type', 'raw_material')
        ->where('store_category_id', 1)
        ->whereNull('deleted_at');

        $mergedBrandIds = $this->getMergedStockBrandIds($brandId ? (int) $brandId : null, $brandName);
        if (!empty($mergedBrandIds)) {
            $query->whereIn('brand_id', $mergedBrandIds);
        } elseif (!empty($bIds)) {
            $query->whereIn('brand_id', $bIds);
        } elseif (!empty($brandName) && $brandName !== 'N/A') {
            $query->whereHas('brand', function($b) use ($brandName) {
                $b->where('brand_name', $brandName);
            });
        }

        $this->applyFabricWidthFilter($query, $fabricWidthId, $widthName);

        if ($styleId && $styleId > 0) {
            $query->where('style_id', $styleId);
        } elseif (!empty($styleName) && $styleName !== 'N/A' && $styleName !== 'OTHER') {
            $query->whereHas('style', function($st) use ($styleName) {
                $st->where('style_name', 'like', "%{$styleName}%");
            });
        }

        if ($toDate) {
            $query->where('created_at', '<=', $toDate);
        }
        if ($request->supplier_id) {
            $query->whereHas('grnEntryItem.grnEntry', function($q) use ($request) {
                $q->where('supplier_id', $request->supplier_id);
            });
        }

        // Limit maximum records to prevent browser crash if filters are empty
        $stockItems = $query->take(2000)->get();

        $stockItemIds = $stockItems->pluck('id')->toArray();

        $jcIssuesByStockItem = [];
        $adjOutwardsByStockItem = [];
        $dnOutwardsByStockItem = [];
        $dnOutwardsByStockItem = [];
        $priorShortagesByStockItem = [];
        if (!empty($stockItemIds)) {
            $jcIssuesByStockItem = DB::table('job_card_issue_items as jcii')
                ->join('job_card_entries as jce', 'jcii.job_card_entry_id', '=', 'jce.id')
                ->leftJoin('job_card_fabric_details as jcfd', function ($join) {
                    $join->on('jcii.job_card_article_matrix_id', '=', 'jcfd.id')
                        ->whereNull('jcfd.deleted_at');
                })
                ->whereIn('jcii.stock_entry_item_id', $stockItemIds)
                ->whereNull('jcii.deleted_at')
                ->whereNull('jce.deleted_at')
                ->select(
                    'jcii.stock_entry_item_id',
                    'jce.job_card_no',
                    DB::raw('COALESCE(jcfd.stock_date, jce.job_card_date) as job_card_date'),
                    'jcii.qty_issue',
                    'jcii.unit_price',
                    'jcii.total_cost'
                )
                ->get()
                ->groupBy('stock_entry_item_id');

            $adjOutwardsByStockItem = DB::table('stock_entry_adjustments')
                ->whereIn('stock_entry_item_id', $stockItemIds)
                ->where('qty', '<', 0)
                ->whereNull('deleted_at')
                ->select('stock_entry_item_id', 'adjustment_no', 'qty', 'created_at')
                ->get()
                ->groupBy('stock_entry_item_id');

            $coveredAdjEntryNos = [];
            foreach ($adjOutwardsByStockItem as $adjGroup) {
                foreach ($adjGroup as $adj) {
                    $baseNo = explode('-L', (string) ($adj->adjustment_no ?? ''))[0];
                    if ($baseNo !== '') {
                        $coveredAdjEntryNos[$baseNo] = true;
                    }
                }
            }

            $dnOutwardsByStockItem = DB::table('debit_note_items as dni')
                ->join('debit_notes as dn', 'dni.debit_note_id', '=', 'dn.id')
                ->whereIn('dni.stock_entry_item_id', $stockItemIds)
                ->whereNull('dni.deleted_at')
                ->whereNull('dn.deleted_at')
                ->where('dn.status', '!=', 'Cancelled')
                ->select('dni.stock_entry_item_id', 'dn.debit_note_no', 'dn.debit_note_date', 'dni.quantity')
                ->get()
                ->groupBy('stock_entry_item_id');

            // Outward qty is recorded directly on stock_entry_items (including Stock Adjustment outward rows)
            $priorShortagesByStockItem = [];
        }

        $drilldownRows = [];
        $sno = 1;

        $totOpeningQty = 0; $totOpeningVal = 0;
        $totInwardQty = 0;  $totInwardVal = 0;
        $totOutwardQty = 0; $totOutwardVal = 0;
        $totClosingQty = 0; $totClosingVal = 0;

        foreach ($stockItems as $item) {
            $width = $item->fabricWidth ? $item->fabricWidth->width : ($item->size ?: ($widthName ?: '36'));
            $location = $item->storeLocation ? $item->storeLocation->store_location : '-';
            $artNo = $item->art_no ?: ($item->rawMaterial ? $item->rawMaterial->name : '-');
            $uom = $item->uom ? $item->uom->uom_code : 'MTR';
            
            $inwardDate = '-';
            $docType = 'RECEIPTS';
            $docNumber = '-';
            $rate = (float)($item->price ?: 0);
            
            $invoiceNo = null;
            if ($item->grnEntryItem) {
                $rate = (float)($item->grnEntryItem->rate ?: $rate);
                if ($item->grnEntryItem->grnEntry) {
                    if ($item->grnEntryItem->grnEntry->purchaseInvoice && !empty($item->grnEntryItem->grnEntry->purchaseInvoice->invoice_no)) {
                        $invoiceNo = $item->grnEntryItem->grnEntry->purchaseInvoice->invoice_no;
                    }
                    $docNumber = $item->grnEntryItem->grnEntry->grn_number ?: ($item->grnEntryItem->grnEntry->grn_no ?: $docNumber);
                }
            }
            
            if ($item->stockEntry) {
                $stockDate = $item->stockEntry->stock_date ? date('d-m-Y', strtotime($item->stockEntry->stock_date)) : '-';
                $inwardDate = $stockDate;
                
                if ($item->stockEntry->grnEntry) {
                    if (!$invoiceNo && $item->stockEntry->grnEntry->purchaseInvoice && !empty($item->stockEntry->grnEntry->purchaseInvoice->invoice_no)) {
                        $invoiceNo = $item->stockEntry->grnEntry->purchaseInvoice->invoice_no;
                    }
                    $docNumber = $item->stockEntry->grnEntry->grn_number ?: ($item->stockEntry->grnEntry->grn_no ?: $docNumber);
                    if ($item->stockEntry->grnEntry->grn_date) {
                        $inwardDate = date('d-m-Y', strtotime($item->stockEntry->grnEntry->grn_date));
                    }
                } elseif ($docNumber === '-') {
                    $docNumber = $item->stockEntry->stock_entry_no ?: '-';
                }
            }

            $qtyIn = (float)$item->qty_in;
            $date = $item->created_at ? $item->created_at->format('Y-m-d') : '';
            $remarks = strtolower($item->stockEntry ? ($item->stockEntry->remarks ?? '') : '');
            $rawEntryType = strtolower($item->stockEntry ? ($item->stockEntry->entry_type ?? '') : '');
            $stockEntryNo = (string) ($item->stockEntry->stock_entry_no ?? '');

            if ($rawEntryType === 'stock adjustment' && $qtyIn <= 0 && $stockEntryNo !== '' && isset($coveredAdjEntryNos[$stockEntryNo])) {
                continue;
            }
            
            $isOpening = ($fromDate && $date && $date < $fromDate) || str_contains($remarks, 'opening') || str_contains($rawEntryType, 'opening');

            if ($invoiceNo) {
                $docType = 'INVOICE';
                $docNumber = $invoiceNo;
            } elseif ($rawEntryType === 'stock adjustment') {
                $docType = 'ADJUSTMENT';
            } else {
                $docType = $isOpening ? 'OPENING' : 'RECEIPTS';
            }
            
            $openingQty = $isOpening ? $qtyIn : 0;
            $openingVal = $isOpening ? ($openingQty * $rate) : 0;
            
            $inwardQty = !$isOpening ? $qtyIn : 0;
            $inwardVal = !$isOpening ? ($inwardQty * $rate) : 0;

            // Batch-loaded Jobcard, Adjustment & Debit Note Outward Issues (for outward doc references)
            $jcIssues = $jcIssuesByStockItem[$item->id] ?? collect();
            $adjOutwards = $adjOutwardsByStockItem[$item->id] ?? collect();
            $dnOutwards = $dnOutwardsByStockItem[$item->id] ?? collect();
            $priorShortage = (float) ($priorShortagesByStockItem[$item->id] ?? 0.0);

            $outwardDocTypes = [];
            $outwardDocNos = [];
            if (count($jcIssues) > 0) {
                $outwardDocTypes[] = 'Jobcard';
                foreach ($jcIssues as $jc) {
                    if (!empty($jc->job_card_no)) {
                        $outwardDocNos[] = $jc->job_card_no;
                    }
                }
            }
            $adjOutwardQty = 0.0;
            if (count($adjOutwards) > 0) {
                $outwardDocTypes[] = 'Adjustment';
                foreach ($adjOutwards as $adj) {
                    $adjOutwardQty += abs((float) ($adj->qty ?? 0));
                    if (!empty($adj->adjustment_no)) {
                        $outwardDocNos[] = $adj->adjustment_no;
                    }
                }
            }
            if (count($dnOutwards) > 0) {
                $outwardDocTypes[] = 'Debit Note';
                foreach ($dnOutwards as $dn) {
                    if (!empty($dn->debit_note_no)) {
                        $dnQty = (float) ($dn->quantity ?? 0);
                        $outwardDocNos[] = $dnQty > 0
                            ? $dn->debit_note_no . ' (' . number_format($dnQty, 2) . ')'
                            : $dn->debit_note_no;
                    }
                }
            }

            $outwardDocType = !empty($outwardDocTypes) ? implode(', ', array_unique($outwardDocTypes)) : '-';
            $outwardDocNumber = !empty($outwardDocNos)
                ? implode(', ', array_values(array_unique($outwardDocNos)))
                : '-';

            $outwardQty = round((float)($item->qty_out ?? 0) + $adjOutwardQty, 2);
            $outwardVal = $outwardQty * $rate;
            $closingBal = round($qtyIn - $outwardQty, 2);
            $closingVal = $closingBal * $rate;

            $totOpeningQty += $openingQty; $totOpeningVal += $openingVal;
            $totInwardQty += $inwardQty;   $totInwardVal += $inwardVal;
            $totOutwardQty += $outwardQty; $totOutwardVal += $outwardVal;
            $totClosingQty += $closingBal; $totClosingVal += $closingVal;

            $drilldownRows[] = [
                'sno' => $sno++,
                'width' => $width,
                'location' => $location,
                'art_no' => $artNo,
                'material_name' => ($item->rawMaterial && trim((string) $item->rawMaterial->name) !== '') ? $item->rawMaterial->name : '-',
                'uom' => $uom,
                'inward_date' => $inwardDate,
                'doc_type' => $docType,
                'doc_number' => $docNumber,
                'opening_qty' => number_format($openingQty, 2),
                'opening_value' => '₹ ' . number_format($openingVal, 2),
                'inward_qty' => number_format($inwardQty, 2),
                'inward_value' => '₹ ' . number_format($inwardVal, 2),
                'outward_doc_type' => $outwardDocType,
                'outward_doc_number' => $outwardDocNumber,
                'outward_date' => '-',
                'outward_qty' => number_format($outwardQty, 2),
                'outward_value' => '₹ ' . number_format($outwardVal, 2),
                'closing_qty' => number_format($closingBal, 2),
                'closing_value' => '₹ ' . number_format($closingVal, 2),
            ];
        }

        return response()->json([
            'draw' => intval($request->draw ?? 1),
            'recordsTotal' => count($drilldownRows),
            'recordsFiltered' => count($drilldownRows),
            'data' => $drilldownRows,
            'totals' => [
                'opening_qty' => number_format($totOpeningQty, 2),
                'opening_value' => '₹ ' . number_format($totOpeningVal, 2),
                'inward_qty' => number_format($totInwardQty, 2),
                'inward_value' => '₹ ' . number_format($totInwardVal, 2),
                'outward_qty' => number_format($totOutwardQty, 2),
                'outward_value' => '₹ ' . number_format($totOutwardVal, 2),
                'closing_qty' => number_format($totClosingQty, 2),
                'closing_value' => '₹ ' . number_format($totClosingVal, 2),
            ]
        ]);
    }

    private function getAccessoriesStockDrilldownData(Request $request, $storeCategoryId = null)
    {
        $storeCategoryId = (int) ($storeCategoryId ?? $request->store_category_id ?? 2);
        $rawMaterialId = $request->raw_material_id;
        $itemId = $request->item_id;
        $itemName = trim($request->item_name ?? '');
        $fromDate = $request->from_date ? date('Y-m-d', strtotime($request->from_date)) : null;
        $toDate = $request->to_date ? date('Y-m-d 23:59:59', strtotime($request->to_date)) : null;

        $query = \App\Models\StockEntryItem::with([
            'stockEntry.grnEntry.supplier',
            'grnEntryItem.grnEntry.supplier',
            'grnEntryItem.grnEntry.purchaseInvoice.purchaseOrder.supplier',
            'storeLocation',
            'uom',
            'rawMaterial',
            'item'
        ])
        ->where('store_category_id', $storeCategoryId)
        ->whereNull('deleted_at');

        if ((int) $storeCategoryId === 7) {
            $mappedBrandIds = $this->getMappedStoreBrandIds(7);
            if (!empty($mappedBrandIds)) {
                $query->whereIn('brand_id', $mappedBrandIds);
            }
        }

        if ($rawMaterialId && $rawMaterialId > 0) {
            $query->where('raw_material_id', $rawMaterialId);
        } elseif ($itemId && $itemId > 0) {
            $query->where('item_id', $itemId);
        } elseif (!empty($itemName) && $itemName !== 'N/A') {
            $query->where(function($q) use ($itemName) {
                $q->whereHas('rawMaterial', function($rm) use ($itemName) {
                    $rm->where('name', $itemName);
                })->orWhereHas('item', function($it) use ($itemName) {
                    $it->where('name', $itemName);
                });
            });
        }

        if ($toDate) {
            $query->where('created_at', '<=', $toDate);
        }
        if ($request->supplier_id) {
            $query->whereHas('grnEntryItem.grnEntry', function($q) use ($request) {
                $q->where('supplier_id', $request->supplier_id);
            });
        }

        $stockItems = $query->take(2000)->get();
        $stockItemIds = $stockItems->pluck('id')->toArray();

        $jcIssuesByStockItem = [];
        $adjOutwardsByStockItem = [];
        $dnOutwardsByStockItem = [];
        if (!empty($stockItemIds)) {
            $jcIssuesByStockItem = DB::table('job_card_issue_items as jcii')
                ->join('job_card_entries as jce', 'jcii.job_card_entry_id', '=', 'jce.id')
                ->leftJoin('job_card_fabric_details as jcfd', function ($join) {
                    $join->on('jcii.job_card_article_matrix_id', '=', 'jcfd.id')
                        ->whereNull('jcfd.deleted_at');
                })
                ->whereIn('jcii.stock_entry_item_id', $stockItemIds)
                ->whereNull('jcii.deleted_at')
                ->whereNull('jce.deleted_at')
                ->select(
                    'jcii.stock_entry_item_id',
                    'jce.job_card_no',
                    DB::raw('COALESCE(jcfd.stock_date, jce.job_card_date) as job_card_date'),
                    'jcii.qty_issue',
                    'jcii.unit_price',
                    'jcii.total_cost'
                )
                ->get()
                ->groupBy('stock_entry_item_id');

            $adjOutwardsByStockItem = DB::table('stock_entry_adjustments')
                ->whereIn('stock_entry_item_id', $stockItemIds)
                ->where('qty', '<', 0)
                ->whereNull('deleted_at')
                ->select('stock_entry_item_id', 'adjustment_no', 'qty', 'created_at')
                ->get()
                ->groupBy('stock_entry_item_id');

            $coveredAdjEntryNos = [];
            foreach ($adjOutwardsByStockItem as $adjGroup) {
                foreach ($adjGroup as $adj) {
                    $baseNo = explode('-L', (string) ($adj->adjustment_no ?? ''))[0];
                    if ($baseNo !== '') {
                        $coveredAdjEntryNos[$baseNo] = true;
                    }
                }
            }

            $dnOutwardsByStockItem = DB::table('debit_note_items as dni')
                ->join('debit_notes as dn', 'dni.debit_note_id', '=', 'dn.id')
                ->whereIn('dni.stock_entry_item_id', $stockItemIds)
                ->whereNull('dni.deleted_at')
                ->whereNull('dn.deleted_at')
                ->where('dn.status', '!=', 'Cancelled')
                ->select('dni.stock_entry_item_id', 'dn.debit_note_no', 'dn.debit_note_date', 'dni.quantity')
                ->get()
                ->groupBy('stock_entry_item_id');
        }

        $drilldownRows = [];
        $sno = 1;

        $totOpeningQty = 0; $totOpeningVal = 0;
        $totInwardQty = 0;  $totInwardVal = 0;
        $totOutwardQty = 0; $totOutwardVal = 0;
        $totClosingQty = 0; $totClosingVal = 0;

        foreach ($stockItems as $item) {
            $desc = $item->rawMaterial ? $item->rawMaterial->name : ($item->item ? $item->item->name : ($itemName ?: 'N/A'));
            $uom = $item->uom ? $item->uom->uom_code : 'NOS';
            $rate = (float)($item->price ?: ($item->grnEntryItem ? $item->grnEntryItem->rate : 0));

            $docNumber = '-';
            $inwardDate = '-';
            $supplierName = '-';
            $orderInfo = '-';
            $deliveryDate = '-';

            if ($item->grnEntryItem && $item->grnEntryItem->grnEntry) {
                $grn = $item->grnEntryItem->grnEntry;
                $docNumber = $grn->grn_number ?: ($grn->grn_no ?: $docNumber);
                if ($grn->grn_date) {
                    $inwardDate = date('d-m-Y', strtotime($grn->grn_date));
                }
                if ($grn->supplier) {
                    $supplierName = $grn->supplier->name;
                }
                if ($grn->purchaseInvoice && $grn->purchaseInvoice->purchaseOrder) {
                    $po = $grn->purchaseInvoice->purchaseOrder;
                    $orderInfo = 'PO ' . $po->po_number . ($po->po_date ? ' (' . date('d-m-Y', strtotime($po->po_date)) . ')' : '');
                    if ($po->due_date) {
                        $deliveryDate = date('d-m-Y', strtotime($po->due_date));
                    }
                    if ($supplierName === '-' && $po->supplier) {
                        $supplierName = $po->supplier->name;
                    }
                }
            }

            if ($docNumber === '-' && $item->stockEntry) {
                $docNumber = $item->stockEntry->stock_entry_no ?: '-';
                if ($item->stockEntry->stock_date) {
                    $inwardDate = date('d-m-Y', strtotime($item->stockEntry->stock_date));
                }
            }

            if ($inwardDate === '-' && $item->created_at) {
                $inwardDate = $item->created_at->format('d-m-Y');
            }

            $qtyIn = (float)$item->qty_in;
            $date = $item->created_at ? $item->created_at->format('Y-m-d') : '';
            $remarks = strtolower($item->stockEntry ? ($item->stockEntry->remarks ?? '') : '');
            $rawEntryType = strtolower($item->stockEntry ? ($item->stockEntry->entry_type ?? '') : '');
            $stockEntryNo = (string) ($item->stockEntry->stock_entry_no ?? '');

            if ($rawEntryType === 'stock adjustment' && $qtyIn <= 0 && $stockEntryNo !== '' && isset($coveredAdjEntryNos[$stockEntryNo])) {
                continue;
            }
            
            $isOpening = ($fromDate && $date && $date < $fromDate) || str_contains($remarks, 'opening') || str_contains($rawEntryType, 'opening');

            $openingQty = $isOpening ? $qtyIn : 0;
            $openingVal = $isOpening ? ($openingQty * $rate) : 0;

            $inwardQty = !$isOpening ? $qtyIn : 0;
            $inwardVal = !$isOpening ? ($inwardQty * $rate) : 0;

            $minStock = (float)($item->rawMaterial ? $item->rawMaterial->min_stock : ($item->item ? ($item->item->min_stock ?? 0) : 0));
            $deliveryDays = 15;

            $jcIssues = $jcIssuesByStockItem[$item->id] ?? collect();
            $dnOutwards = $dnOutwardsByStockItem[$item->id] ?? collect();
            $adjOutwards = $adjOutwardsByStockItem[$item->id] ?? collect();

            $outwardEvents = [];
            foreach ($jcIssues as $jc) {
                $evQty = (float) $jc->qty_issue;
                $evUnitPrice = (float) ($jc->unit_price ?: $rate);
                $evVal = (float) ($jc->total_cost ?: ($evQty * $evUnitPrice));
                $outwardEvents[] = [
                    'doc_type' => 'JOB CARD',
                    'doc_number' => $jc->job_card_no ?: '-',
                    'date' => $jc->job_card_date ? date('d-m-Y', strtotime($jc->job_card_date)) : '-',
                    'qty' => $evQty,
                    'val' => $evVal,
                ];
            }
            foreach ($dnOutwards as $dn) {
                $evQty = (float) ($dn->quantity ?? 0);
                $outwardEvents[] = [
                    'doc_type' => 'DEBIT NOTE',
                    'doc_number' => $dn->debit_note_no ?: '-',
                    'date' => $dn->debit_note_date ? date('d-m-Y', strtotime($dn->debit_note_date)) : '-',
                    'qty' => $evQty,
                    'val' => $evQty * $rate,
                ];
            }
            foreach ($adjOutwards as $adj) {
                $evQty = abs((float) ($adj->qty ?? 0));
                $outwardEvents[] = [
                    'doc_type' => 'ADJUSTMENT',
                    'doc_number' => $adj->adjustment_no ?: '-',
                    'date' => $adj->created_at ? date('d-m-Y', strtotime($adj->created_at)) : '-',
                    'qty' => $evQty,
                    'val' => $evQty * $rate,
                ];
            }

            if (count($outwardEvents) > 0) {
                $outwardDocTypes = [];
                $outwardDocNos = [];
                $outwardDates = [];
                $outwardQty = 0.0;
                $outwardVal = 0.0;

                foreach ($outwardEvents as $ev) {
                    if (!empty($ev['doc_type']) && $ev['doc_type'] !== '-') {
                        $outwardDocTypes[] = $ev['doc_type'];
                    }
                    if (!empty($ev['doc_number']) && $ev['doc_number'] !== '-') {
                        $outwardDocNos[] = $ev['doc_number'];
                    }
                    if (!empty($ev['date']) && $ev['date'] !== '-') {
                        $outwardDates[] = $ev['date'];
                    }
                    $outwardQty += (float) $ev['qty'];
                    $outwardVal += (float) $ev['val'];
                }

                $outwardDocType = !empty($outwardDocTypes) ? implode(', ', array_values(array_unique($outwardDocTypes))) : '-';
                $outwardDocNumber = !empty($outwardDocNos) ? implode(', ', array_values(array_unique($outwardDocNos))) : '-';
                $outwardDate = !empty($outwardDates) ? implode(', ', array_values(array_unique($outwardDates))) : '-';
                $closingBal = max(0, $qtyIn - $outwardQty);
            } else {
                $outwardDocType = '-';
                $outwardDocNumber = '-';
                $outwardDate = '-';
                $outwardQty = max(0, (float)($item->qty_out ?? 0));
                $outwardVal = $outwardQty * $rate;
                $closingBal = max(0, (float)($item->qty_in - $item->qty_out));
            }

            $closingVal = $closingBal * $rate;

            $diff = $closingBal - $minStock;
            $diffHtml = $diff >= 0
                ? '<span class="badge bg-label-success fw-bold">+' . number_format($diff, 2) . '</span>'
                : '<span class="badge bg-label-danger fw-bold">' . number_format($diff, 2) . '</span>';

            $reorderQty = $minStock > 0 ? max(0, ($minStock * 2) - $closingBal) : 0;

            $totOpeningQty += $openingQty; $totOpeningVal += $openingVal;
            $totInwardQty += $inwardQty;   $totInwardVal += $inwardVal;
            $totOutwardQty += $outwardQty; $totOutwardVal += $outwardVal;
            $totClosingQty += $closingBal; $totClosingVal += $closingVal;

            $drilldownRows[] = [
                'sno' => $sno++,
                'description' => $desc,
                'uom' => $uom,
                'rate' => '₹ ' . number_format($rate, 2),
                'opening_qty' => number_format($openingQty, 2),
                'opening_value' => '₹ ' . number_format($openingVal, 2),
                'doc_number' => $docNumber,
                'inward_date' => $inwardDate,
                'inward_qty' => number_format($inwardQty, 2),
                'inward_value' => '₹ ' . number_format($inwardVal, 2),
                'outward_doc_type' => $outwardDocType,
                'outward_doc_number' => $outwardDocNumber,
                'outward_date' => $outwardDate,
                'outward_qty' => number_format($outwardQty, 2),
                'outward_value' => '₹ ' . number_format($outwardVal, 2),
                'closing_stock' => number_format($closingBal, 2),
                'total_value' => '₹ ' . number_format($closingVal, 2),
                'delivery_days' => $deliveryDays,
                'min_stock' => number_format($minStock, 2),
                'diff' => $diffHtml,
                'reorder' => number_format($reorderQty, 2),
                'supplier_name' => $supplierName,
                'order_info' => $orderInfo,
                'delivery_date' => $deliveryDate,
            ];
        }

        return response()->json([
            'draw' => intval($request->draw ?? 1),
            'recordsTotal' => count($drilldownRows),
            'recordsFiltered' => count($drilldownRows),
            'data' => $drilldownRows,
            'totals' => [
                'opening_qty' => number_format($totOpeningQty, 2),
                'opening_value' => '₹ ' . number_format($totOpeningVal, 2),
                'inward_qty' => number_format($totInwardQty, 2),
                'inward_value' => '₹ ' . number_format($totInwardVal, 2),
                'outward_qty' => number_format($totOutwardQty, 2),
                'outward_value' => '₹ ' . number_format($totOutwardVal, 2),
                'closing_stock' => number_format($totClosingQty, 2),
                'total_value' => '₹ ' . number_format($totClosingVal, 2),
            ]
        ]);
    }

    public function getBrandwisePoDrilldownData(Request $request)
    {
        $artNo = $request->art_no;
        if (empty($artNo)) {
            return response()->json([
                'draw' => intval($request->draw ?? 1),
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'totals' => [
                    'order_qty' => '0.00',
                    'received_qty' => '0.00',
                    'balance_qty' => '0.00',
                ]
            ]);
        }

        $query = DB::table('grn_entry_items as gei')
            ->join('grn_entries as ge', 'gei.grn_entry_id', '=', 'ge.id')
            ->leftJoin('purchase_invoices as pi', 'ge.purchase_invoice_id', '=', 'pi.id')
            ->leftJoin('purchase_orders as po', 'pi.purchase_order_id', '=', 'po.id')
            ->leftJoin('suppliers as sup', 'po.supplier_id', '=', 'sup.id')
            ->where('po.store_type_id', 1)
            ->where('gei.art_no', $artNo)
            ->whereNull('ge.deleted_at')
            ->whereNull('gei.deleted_at')
            ->whereNull('pi.deleted_at')
            ->whereNull('po.deleted_at');

        if ($request->filled('supplier_id')) {
            $query->where('po.supplier_id', $request->supplier_id);
        }

        $records = $query->select(
            'po.id as po_id',
            'po.po_number',
            'po.po_date',
            'po.due_date',
            'po.reference_date',
            'po.status',
            'po.is_self_closed',
            'po.remarks',
            'sup.name as supplier_name',
            'gei.art_no',
            DB::raw('SUM(gei.qty_ordered) as order_qty'),
            DB::raw('SUM(gei.qty_received) as received_qty'),
            DB::raw('MAX(pi.invoice_date) as latest_inv_date')
        )
        ->groupBy(
            'po.id',
            'po.po_number',
            'po.po_date',
            'po.due_date',
            'po.reference_date',
            'po.status',
            'po.is_self_closed',
            'po.remarks',
            'sup.name',
            'gei.art_no'
        )
        ->orderBy('po.id', 'desc')
        ->get();

        $data = [];
        $today = \Carbon\Carbon::today();
        $totalOrder = 0;
        $totalReceived = 0;
        $totalBalance = 0;

        foreach ($records as $index => $row) {
            $orderQty = floatval($row->order_qty ?? 0);
            $receivedQty = floatval($row->received_qty ?? 0);
            $balanceQty = max(0, $orderQty - $receivedQty);

            $totalOrder += $orderQty;
            $totalReceived += $receivedQty;
            $totalBalance += $balanceQty;

            $delayHtml = '<span class="text-muted">-</span>';
            $dueDateObj = !empty($row->due_date) ? \Carbon\Carbon::parse($row->due_date)->startOfDay() : null;
            $isCompleted = ($balanceQty <= 0) || (strtolower($row->status) === 'completed') || (strtolower($row->status) === 'closed') || ($row->is_self_closed == 1);

            if ($dueDateObj) {
                if ($isCompleted) {
                    $compDate = !empty($row->latest_inv_date) ? \Carbon\Carbon::parse($row->latest_inv_date)->startOfDay() : null;
                    if ($compDate && $compDate->gt($dueDateObj)) {
                        $diffDays = $compDate->diffInDays($dueDateObj);
                        $delayHtml = '<span class="text-danger fw-bold">' . $diffDays . ' Days Delay</span>';
                    } else {
                        $delayHtml = '<span class="text-success fw-bold">On Time</span>';
                    }
                } else {
                    if ($today->gt($dueDateObj)) {
                        $diffDays = $today->diffInDays($dueDateObj);
                        $delayHtml = '<span class="text-danger fw-bold">' . $diffDays . ' Days Delay</span>';
                    } else {
                        $delayHtml = '<span class="text-success fw-bold">On Time</span>';
                    }
                }
            }

            $statusText = $row->status ?: 'Pending';
            if ($row->is_self_closed) {
                $statusBadge = '<span class="badge bg-secondary">Self Closed</span>';
            } elseif ($balanceQty <= 0 || strtolower($row->status) === 'completed' || strtolower($row->status) === 'received') {
                $statusBadge = '<span class="badge bg-success">' . ucfirst($statusText) . '</span>';
            } elseif (strtolower($row->status) === 'approved') {
                $statusBadge = '<span class="badge bg-primary">Approved</span>';
            } else {
                $statusBadge = '<span class="badge bg-warning text-dark">' . ucfirst($statusText) . '</span>';
            }

            $data[] = [
                'DT_RowIndex' => $index + 1,
                'po_number' => '<strong>' . htmlspecialchars($row->po_number) . '</strong>',
                'po_date' => $row->po_date ? \Carbon\Carbon::parse($row->po_date)->format('d-M-Y') : '-',
                'supplier_name' => $row->supplier_name ?: '-',
                'art_no' => $row->art_no ?: '-',
                'order_qty' => number_format($orderQty, 2),
                'received_qty' => number_format($receivedQty, 2),
                'balance_qty' => number_format($balanceQty, 2),
                'due_date' => $row->due_date ? \Carbon\Carbon::parse($row->due_date)->format('d-M-Y') : '-',
                'delay' => $delayHtml,
                'status' => $statusBadge,
                'remarks' => htmlspecialchars($row->remarks ?: '-'),
            ];
        }

        return response()->json([
            'draw' => intval($request->draw ?? 1),
            'recordsTotal' => count($data),
            'recordsFiltered' => count($data),
            'data' => $data,
            'totals' => [
                'order_qty' => number_format($totalOrder, 2),
                'received_qty' => number_format($totalReceived, 2),
                'balance_qty' => number_format($totalBalance, 2),
            ]
        ]);
    }

    public function getCasinoPoDrilldownData(Request $request)
    {
        $brandName = trim($request->brand_name ?? '');
        $width = trim($request->width ?? '');
        $styleName = strtoupper(trim($request->style_name ?? ''));

        $query = \App\Models\PurchaseOrderItem::with(['brand', 'fabricWidth', 'style', 'purchaseOrder', 'rawMaterial'])
            ->whereHas('purchaseOrder', function($q) use ($request) {
                $q->where('store_type_id', 1);
                if ($request->from_date) {
                    $q->whereDate('po_date', '>=', date('Y-m-d', strtotime($request->from_date)));
                }
                if ($request->to_date) {
                    $q->whereDate('po_date', '<=', date('Y-m-d', strtotime($request->to_date)));
                }
                if ($request->supplier_id) {
                    $q->where('supplier_id', $request->supplier_id);
                }
            });

        if (!empty($brandName) && $brandName !== 'N/A') {
            $query->whereHas('brand', function($b) use ($brandName) {
                $b->where('brand_name', $brandName);
            });
        } elseif ($request->brand_id) {
            $query->where('brand_id', $request->brand_id);
        } else {
            $query->whereHas('brand', function($b) {
                $b->where('brand_name', 'like', 'CASINO%');
            });
        }

        if (!empty($width) && $width !== '-' && $width !== 'N/A') {
            $query->whereHas('fabricWidth', function($w) use ($width) {
                $w->where('width', $width);
            });
        }

        if (!empty($styleName) && !in_array($styleName, ['TOTAL', 'ALL'])) {
            $query->whereHas('style', function($st) use ($styleName) {
                $st->where('style_name', 'like', "%{$styleName}%");
            });
        }

        $items = $query->get();

        // Define PR Range Slabs
        $slabs = [
            ['label' => '50 to 64',   'min' => 50,   'max' => 64.999],
            ['label' => '65 to 79',   'min' => 65,   'max' => 79.999],
            ['label' => '80 to 94',   'min' => 80,   'max' => 94.999],
            ['label' => '95 to 110',  'min' => 95,   'max' => 110.999],
            ['label' => '111 to 130', 'min' => 111,  'max' => 130.999],
            ['label' => '131 to 150', 'min' => 131,  'max' => 150.999],
            ['label' => '151 to 180', 'min' => 151,  'max' => 180.999],
            ['label' => '181 to 210', 'min' => 181,  'max' => 210.999],
            ['label' => '211 above',  'min' => 211,  'max' => 99999999],
        ];

        // Check for any below 50
        $hasBelow50 = false;
        foreach ($items as $item) {
            $rate = (float)($item->rate ?: ($item->unit_price ?: ($item->price ?: 0)));
            if ($rate < 50 && $rate > 0) {
                $hasBelow50 = true;
                break;
            }
        }
        if ($hasBelow50) {
            array_unshift($slabs, ['label' => 'Below 50', 'min' => 0, 'max' => 49.999]);
        }

        $slabData = [];
        foreach ($slabs as $s) {
            $slabData[$s['label']] = [
                'label' => $s['label'],
                'min' => $s['min'],
                'max' => $s['max'],
                'art_nos' => [],
                'meters' => 0,
            ];
        }

        foreach ($items as $item) {
            $rate = (float)($item->rate ?: ($item->unit_price ?: ($item->price ?: 0)));
            $qty = (float)($item->quantity ?: 0);
            $designId = trim((string)($item->supplier_design_name ?: ($item->rawMaterial->name ?? $item->id)));

            foreach ($slabs as $s) {
                if ($rate >= $s['min'] && $rate <= $s['max']) {
                    if ($designId && !in_array($designId, $slabData[$s['label']]['art_nos'])) {
                        $slabData[$s['label']]['art_nos'][] = $designId;
                    }
                    $slabData[$s['label']]['meters'] += $qty;
                    break;
                }
            }
        }

        $rows = [];
        $sno = 1;
        $grandTotalDesigns = 0;
        $grandTotalMeters = 0;

        foreach ($slabData as $dataItem) {
            $designCount = count($dataItem['art_nos']);
            $meters = $dataItem['meters'];

            $grandTotalDesigns += $designCount;
            $grandTotalMeters += $meters;

            $rows[] = [
                'sno' => $sno++,
                'pr_range' => $dataItem['label'],
                'design_count' => $designCount,
                'meters' => number_format($meters, 2),
                'raw_meters' => $meters,
            ];
        }

        return response()->json([
            'draw' => intval($request->draw ?? 1),
            'recordsTotal' => count($rows),
            'recordsFiltered' => count($rows),
            'data' => $rows,
            'totals' => [
                'design_count' => $grandTotalDesigns,
                'meters' => number_format($grandTotalMeters, 2),
            ]
        ]);
    }

    public function exportCasinoPoMergedExcel(Request $request)
    {
        $summaryData = $this->getCasinoPoData($request);

        $search = $request->search;
        if (is_array($search)) {
            $search = $search['value'] ?? null;
        }
        if (!empty($search)) {
            $searchLower = strtolower(trim($search));
            $summaryData = array_filter($summaryData, function($item) use ($searchLower) {
                return (strpos(strtolower($item['brand_name'] ?? ''), $searchLower) !== false)
                    || (strpos(strtolower((string)($item['width'] ?? '')), $searchLower) !== false)
                    || (strpos((string)($item['plain'] ?? ''), $searchLower) !== false)
                    || (strpos((string)($item['print'] ?? ''), $searchLower) !== false)
                    || (strpos((string)($item['checked'] ?? ''), $searchLower) !== false)
                    || (strpos((string)($item['striped'] ?? ''), $searchLower) !== false)
                    || (strpos((string)($item['total'] ?? ''), $searchLower) !== false);
            });
        }

        $summaryData = array_values($summaryData);

        $summaryTotals = [
            'plain' => collect($summaryData)->sum('plain'),
            'plain_count' => collect($summaryData)->sum('plain_count'),
            'print' => collect($summaryData)->sum('print'),
            'print_count' => collect($summaryData)->sum('print_count'),
            'checked' => collect($summaryData)->sum('checked'),
            'checked_count' => collect($summaryData)->sum('checked_count'),
            'striped' => collect($summaryData)->sum('striped'),
            'striped_count' => collect($summaryData)->sum('striped_count'),
            'total' => collect($summaryData)->sum('total'),
            'total_count' => collect($summaryData)->sum('total_count'),
        ];

        // Build PR Range detailed breakdown for all active styles in summary
        $breakdownData = [];
        $styleKeys = [
            'PLAIN' => 'plain',
            'PRINT' => 'print',
            'CHECKED' => 'checked',
            'STRIPED' => 'striped',
        ];

        foreach ($summaryData as $row) {
            $brandName = $row['brand_name'] ?? '';
            $width = $row['width'] ?? '';

            foreach ($styleKeys as $styleName => $key) {
                $styleMtr = floatval($row[$key] ?? 0);
                $styleCnt = intval($row[$key . '_count'] ?? 0);

                if ($styleMtr > 0 || $styleCnt > 0) {
                    $subReq = new Request([
                        'brand_name' => $brandName,
                        'width' => $width,
                        'style_name' => $styleName,
                        'from_date' => $request->from_date,
                        'to_date' => $request->to_date,
                        'supplier_id' => $request->supplier_id,
                        'brand_id' => $request->brand_id,
                    ]);

                    $drilldownRes = $this->getCasinoPoDrilldownData($subReq);
                    $drilldownJson = $drilldownRes->getData(true);
                    $slabRows = $drilldownJson['data'] ?? [];

                    $breakdownData[] = [
                        'brand_name' => $brandName,
                        'width' => $width,
                        'style_name' => $styleName,
                        'rows' => $slabRows,
                        'total_designs' => $drilldownJson['totals']['design_count'] ?? $styleCnt,
                        'total_meters' => floatval(str_replace(',', '', $drilldownJson['totals']['meters'] ?? $styleMtr)),
                    ];
                }
            }
        }

        $dateRange = '';
        if ($request->from_date || $request->to_date) {
            $dateRange = ($request->from_date ?: 'Start') . ' to ' . ($request->to_date ?: date('d-m-Y'));
        }

        $title = 'CASINO PURCHASE ORDER CONSOLIDATED REPORT';
        $fileName = 'CASINO_PO_CONSOLIDATED_REPORT_' . date('Ymd_His') . '.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\CasinoPoMergedExport($summaryData, $breakdownData, $dateRange, $title, $summaryTotals),
            $fileName
        );
    }

    public function exportCasinoPoDrilldownExcel(Request $request)
    {
        return $this->exportCasinoPoMergedExcel($request);
    }

    /**
     * Export Fabric Store Closing Stock in a Tally-style 3-level hierarchy
     * (Brand -> Width + Brand + Style -> Art No + Supplier) with Closing Balance (Qty, Rate, Value).
     */
    public function exportFabricStockExcel(Request $request)
    {
        $brandId = $request->brand_id;
        $supplierId = $request->supplier_id;
        $search = trim((string) ($request->search ?? ''));
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('Y-m-d 23:59:59', strtotime(str_replace('/', '-', $request->to_date))) : null;

        $supplierNameExpr = 'COALESCE(sup.name, se_sup.name)';
        $widthExpr = "COALESCE(NULLIF(TRIM(fw.width), ''), NULLIF(TRIM(sei.size), ''), '36')";
        $styleExpr = "COALESCE(NULLIF(TRIM(st.style_name), ''), 'OTHER')";

        $query = DB::table('stock_entry_items as sei')
            ->leftJoin('brands as b', 'sei.brand_id', '=', 'b.id')
            ->leftJoin('fabric_sizes as fw', 'sei.fabric_width_id', '=', 'fw.id')
            ->leftJoin('styles as st', 'sei.style_id', '=', 'st.id')
            ->leftJoin('grn_entry_items as gei', 'sei.grn_entry_item_id', '=', 'gei.id')
            ->leftJoin('grn_entries as ge', 'gei.grn_entry_id', '=', 'ge.id')
            ->leftJoin('suppliers as sup', 'ge.supplier_id', '=', 'sup.id')
            ->leftJoin('stock_entries as se', 'sei.stock_entry_id', '=', 'se.id')
            ->leftJoin('grn_entries as se_ge', 'se.grn_entry_id', '=', 'se_ge.id')
            ->leftJoin('suppliers as se_sup', 'se_ge.supplier_id', '=', 'se_sup.id')
            ->where('sei.stock_type', 'raw_material')
            ->where('sei.store_category_id', 1)
            ->whereNull('sei.deleted_at')
            ->select(
                DB::raw("COALESCE(b.brand_name, 'N/A') as brand_name"),
                DB::raw("{$widthExpr} as width_label"),
                DB::raw("{$styleExpr} as style_name"),
                DB::raw("COALESCE(NULLIF(TRIM(sei.art_no), ''), '-') as art_no"),
                DB::raw("{$supplierNameExpr} as supplier_name"),
                DB::raw('SUM(sei.qty_in - sei.qty_out) as net_qty'),
                DB::raw('SUM((sei.qty_in - sei.qty_out) * COALESCE(NULLIF(gei.rate, 0), sei.price, 0)) as net_val')
            );

        if ($toDate) {
            $query->where('sei.created_at', '<=', $toDate);
        }
        if ($brandId) {
            $query->where('sei.brand_id', $brandId);
        }
        if ($supplierId) {
            $query->where(function ($q) use ($supplierId) {
                $q->where('ge.supplier_id', $supplierId)
                  ->orWhere('se_ge.supplier_id', $supplierId);
            });
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search, $supplierNameExpr, $widthExpr, $styleExpr) {
                $q->where('b.brand_name', 'like', "%{$search}%")
                  ->orWhere('sei.art_no', 'like', "%{$search}%")
                  ->orWhereRaw("{$widthExpr} LIKE ?", ["%{$search}%"])
                  ->orWhereRaw("{$styleExpr} LIKE ?", ["%{$search}%"])
                  ->orWhereRaw("{$supplierNameExpr} LIKE ?", ["%{$search}%"]);
            });
        }

        $rows = $query
            ->groupBy(
                'b.brand_name',
                'fw.width',
                'sei.size',
                'st.style_name',
                'sei.art_no',
                'sup.name',
                'se_sup.name'
            )
            ->havingRaw('ROUND(SUM(sei.qty_in - sei.qty_out), 2) != 0')
            ->orderBy('brand_name', 'asc')
            ->orderBy('width_label', 'asc')
            ->orderBy('style_name', 'asc')
            ->orderBy('art_no', 'asc')
            ->orderBy('supplier_name', 'asc')
            ->get();

        $groupedItems = [];
        foreach ($rows as $row) {
            $brandLabel = strtoupper(trim((string) $row->brand_name));
            $widthVal = trim((string) $row->width_label);
            $styleVal = strtoupper(trim((string) $row->style_name));
            $subGroupLabel = $widthVal !== '' ? "{$widthVal} WIDTH {$brandLabel} {$styleVal}" : "{$brandLabel} {$styleVal}";

            $supName = trim((string) ($row->supplier_name ?? ''));
            $artNo = trim((string) $row->art_no);

            if (!isset($groupedItems[$brandLabel][$subGroupLabel][$artNo])) {
                $groupedItems[$brandLabel][$subGroupLabel][$artNo] = [
                    'art_no' => $artNo,
                    'suppliers' => [],
                    'qty' => 0.0,
                    'value' => 0.0,
                ];
            }
            if ($supName !== '') {
                $groupedItems[$brandLabel][$subGroupLabel][$artNo]['suppliers'][$supName] = true;
            }
            $groupedItems[$brandLabel][$subGroupLabel][$artNo]['qty'] += floatval($row->net_qty ?? 0);
            $groupedItems[$brandLabel][$subGroupLabel][$artNo]['value'] += floatval($row->net_val ?? 0);
        }

        $tree = [];
        foreach ($groupedItems as $brandLabel => $subGroups) {
            foreach ($subGroups as $subGroupLabel => $itemsByArt) {
                $subGroupItems = [];
                foreach ($itemsByArt as $entry) {
                    if (round($entry['qty'], 2) == 0.0) {
                        continue;
                    }
                    $supList = implode(', ', array_keys($entry['suppliers']));
                    $particulars = $supList !== '' ? "{$entry['art_no']} {$supList}" : $entry['art_no'];
                    $subGroupItems[] = [
                        'particulars' => $particulars,
                        'qty' => $entry['qty'],
                        'value' => $entry['value'],
                    ];
                }
                if (!empty($subGroupItems)) {
                    $tree[$brandLabel][$subGroupLabel] = $subGroupItems;
                }
            }
        }

        $companyName = DB::table('settings')->value('company_name') ?: 'NACHIAS FASHION PRIVATE LIMITED';
        $periodLabel = ($fromDate && $toDate)
            ? date('d-m-Y', strtotime($fromDate)) . ' to ' . date('d-m-Y', strtotime($toDate))
            : ($fromDate ? 'From ' . date('d-m-Y', strtotime($fromDate)) : ($toDate ? 'Up to ' . date('d-m-Y', strtotime($toDate)) : 'All Dates'));
        $brandFilterLabel = $brandId ? (\App\Models\Brand::find($brandId)?->brand_name ?? 'Selected Brand') : 'All Brands';
        $supplierFilterLabel = $supplierId ? (Supplier::find($supplierId)?->name ?? 'Selected Supplier') : 'All Suppliers';

        $meta = [
            'report_title' => 'RAW FABRIC',
            'company_name' => $companyName,
            'filter_summary' => "Period: {$periodLabel}  |  Brand: {$brandFilterLabel}  |  Supplier: {$supplierFilterLabel}",
        ];

        $fileName = 'Raw_Fabric_Stock_' . date('Ymd_His') . '.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\FabricRawStockExport($tree, $meta),
            $fileName
        );
    }

    public function exportAccessoriesStockExcel(Request $request)
    {
        return $this->exportGroupedRawStockExcel(
            $request,
            2,
            'ACCESSORIES STOCK',
            'ACCESSORIES',
            'Accessories_Stock_'
        );
    }

    public function exportDhotiesStockExcel(Request $request)
    {
        return $this->exportGroupedRawStockExcel(
            $request,
            7,
            'DHOTIES STOCK',
            'DHOTIES',
            'Dhoties_Stock_'
        );
    }

    /**
     * Export 2-level grouped raw material stock (Brand header -> Raw Materials) to Excel.
     */
    private function exportGroupedRawStockExcel(
        Request $request,
        int $storeCategoryId,
        string $reportTitle,
        string $sheetTitle,
        string $filePrefix
    ) {
        $brandId = $request->brand_id;
        $supplierId = $request->supplier_id;
        $search = trim((string) ($request->search ?? ''));
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('Y-m-d 23:59:59', strtotime(str_replace('/', '-', $request->to_date))) : null;

        $supplierNameExpr = 'COALESCE(sup.name, se_sup.name)';
        $itemNameExpr = "COALESCE(NULLIF(TRIM(rm.name), ''), NULLIF(TRIM(itm.name), ''), NULLIF(TRIM(sei.finished_item_code), ''), 'N/A')";

        $query = DB::table('stock_entry_items as sei')
            ->leftJoin('brands as b', 'sei.brand_id', '=', 'b.id')
            ->leftJoin('raw_materials as rm', 'sei.raw_material_id', '=', 'rm.id')
            ->leftJoin('items as itm', 'sei.item_id', '=', 'itm.id')
            ->leftJoin('grn_entry_items as gei', 'sei.grn_entry_item_id', '=', 'gei.id')
            ->leftJoin('grn_entries as ge', 'gei.grn_entry_id', '=', 'ge.id')
            ->leftJoin('suppliers as sup', 'ge.supplier_id', '=', 'sup.id')
            ->leftJoin('stock_entries as se', 'sei.stock_entry_id', '=', 'se.id')
            ->leftJoin('grn_entries as se_ge', 'se.grn_entry_id', '=', 'se_ge.id')
            ->leftJoin('suppliers as se_sup', 'se_ge.supplier_id', '=', 'se_sup.id')
            ->where('sei.stock_type', 'raw_material')
            ->where('sei.store_category_id', $storeCategoryId)
            ->whereNull('sei.deleted_at')
            ->select(
                DB::raw("COALESCE(b.brand_name, 'N/A') as brand_name"),
                DB::raw("COALESCE(sei.raw_material_id, 0) as raw_material_id"),
                DB::raw("{$itemNameExpr} as item_name"),
                DB::raw('SUM(sei.qty_in - sei.qty_out) as net_qty')
            );

        if ($toDate) {
            $query->where('sei.created_at', '<=', $toDate);
        }
        if ((int) $storeCategoryId === 7) {
            $mappedBrandIds = $this->getMappedStoreBrandIds(7);
            if (!empty($mappedBrandIds)) {
                $query->whereIn('sei.brand_id', $mappedBrandIds);
            }
        }
        if ($brandId) {
            $query->where('sei.brand_id', $brandId);
        }
        if ($supplierId) {
            $query->where(function ($q) use ($supplierId) {
                $q->where('ge.supplier_id', $supplierId)
                  ->orWhere('se_ge.supplier_id', $supplierId);
            });
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search, $supplierNameExpr, $itemNameExpr) {
                $q->where('b.brand_name', 'like', "%{$search}%")
                  ->orWhereRaw("{$itemNameExpr} LIKE ?", ["%{$search}%"])
                  ->orWhereRaw("{$supplierNameExpr} LIKE ?", ["%{$search}%"]);
            });
        }

        $rows = $query
            ->groupBy(
                'b.brand_name',
                'sei.raw_material_id',
                'rm.name',
                'itm.name',
                'sei.finished_item_code'
            )
            ->havingRaw('ROUND(SUM(sei.qty_in - sei.qty_out), 2) != 0')
            ->orderBy('brand_name', 'asc')
            ->orderBy('item_name', 'asc')
            ->get();

        $rawMaterialIds = $rows->pluck('raw_material_id')->filter(fn($id) => (int) $id > 0)->unique()->values()->toArray();
        $avgCosts = [];
        if (!empty($rawMaterialIds)) {
            $costQuery = \App\Models\PurchaseInvoiceItem::whereIn('raw_material_id', $rawMaterialIds);
            if ($request->to_date) {
                $costQuery->whereHas('purchaseInvoice', function ($q) use ($request) {
                    $q->whereDate('invoice_date', '<=', date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))));
                });
            }
            $costItems = $costQuery->select(
                'raw_material_id',
                DB::raw('SUM(amount) as total_amount'),
                DB::raw('SUM(quantity) as total_qty')
            )->groupBy('raw_material_id')->get();

            foreach ($costItems as $c) {
                $avgCosts[$c->raw_material_id] = $c->total_qty > 0 ? (float) $c->total_amount / (float) $c->total_qty : 0.0;
            }

            $missingCostIds = array_values(array_filter($rawMaterialIds, fn($id) => ($avgCosts[$id] ?? 0.0) == 0.0));
            if (!empty($missingCostIds)) {
                $latestPrices = DB::table('stock_entry_items')
                    ->whereIn('raw_material_id', $missingCostIds)
                    ->where('price', '>', 0)
                    ->whereNull('deleted_at')
                    ->orderByDesc('id')
                    ->get(['raw_material_id', 'price'])
                    ->unique('raw_material_id');
                foreach ($latestPrices as $lp) {
                    $avgCosts[$lp->raw_material_id] = (float) $lp->price;
                }
            }
        }

        $groupedItems = [];
        foreach ($rows as $row) {
            $brandLabel = strtoupper(trim((string) $row->brand_name));
            $itemLabel = strtoupper(trim((string) $row->item_name));
            $rmId = (int) ($row->raw_material_id ?? 0);
            $qty = floatval($row->net_qty ?? 0);
            $rate = $avgCosts[$rmId] ?? 0.0;

            if (!isset($groupedItems[$brandLabel][$itemLabel])) {
                $groupedItems[$brandLabel][$itemLabel] = [
                    'particulars' => $itemLabel,
                    'qty' => 0.0,
                    'value' => 0.0,
                ];
            }
            $groupedItems[$brandLabel][$itemLabel]['qty'] += $qty;
            $groupedItems[$brandLabel][$itemLabel]['value'] += ($qty * $rate);
        }

        $tree = [];
        foreach ($groupedItems as $brandLabel => $itemsByName) {
            $brandItems = array_values(array_filter($itemsByName, fn($it) => round($it['qty'], 2) != 0.0));
            if (!empty($brandItems)) {
                $tree[$brandLabel] = $brandItems;
            }
        }

        $companyName = DB::table('settings')->value('company_name') ?: 'NACHIAS FASHION PRIVATE LIMITED';
        $periodLabel = ($fromDate && $toDate)
            ? date('d-m-Y', strtotime($fromDate)) . ' to ' . date('d-m-Y', strtotime($toDate))
            : ($fromDate ? 'From ' . date('d-m-Y', strtotime($fromDate)) : ($toDate ? 'Up to ' . date('d-m-Y', strtotime($toDate)) : 'All Dates'));
        $brandFilterLabel = $brandId ? (\App\Models\Brand::find($brandId)?->brand_name ?? 'Selected Brand') : 'All Brands';
        $supplierFilterLabel = $supplierId ? (Supplier::find($supplierId)?->name ?? 'Selected Supplier') : 'All Suppliers';

        $meta = [
            'report_title' => $reportTitle,
            'sheet_title' => $sheetTitle,
            'qty_format' => '#,##0.00',
            'two_level' => true,
            'company_name' => $companyName,
            'filter_summary' => "Period: {$periodLabel}  |  Brand: {$brandFilterLabel}  |  Supplier: {$supplierFilterLabel}",
        ];

        $fileName = $filePrefix . date('Ymd_His') . '.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\FabricRawStockExport($tree, $meta),
            $fileName
        );
    }

    public function exportFabricStockPdf(Request $request)
    {
        $search = trim((string) ($request->search ?? ''));
        $stockData = $this->getStockData(1, $request, true);

        if ($search !== '') {
            $searchLower = strtolower($search);
            $stockData = array_values(array_filter($stockData, function ($item) use ($searchLower) {
                return strpos(strtolower((string) ($item['brand'] ?? '')), $searchLower) !== false
                    || strpos(strtolower((string) ($item['width'] ?? '')), $searchLower) !== false
                    || strpos(number_format((float) ($item['opening'] ?? 0), 2), $searchLower) !== false
                    || strpos(number_format((float) ($item['inward'] ?? 0), 2), $searchLower) !== false
                    || strpos(number_format((float) ($item['outward'] ?? 0), 2), $searchLower) !== false
                    || strpos(number_format((float) ($item['closing'] ?? 0), 2), $searchLower) !== false;
            }));
        }

        $stockColl = collect($stockData);
        $totalClosingSum = (float) $stockColl->sum('closing');
        $totalShirtsSum = (float) $stockColl->sum('avg_shirts');
        $totalValueSum = (float) $stockColl->sum('closing_value');

        $totals = [
            'opening' => number_format((float) $stockColl->sum('opening'), 2),
            'inward' => number_format((float) $stockColl->sum('inward'), 2),
            'outward' => number_format((float) $stockColl->sum('outward'), 2),
            'closing' => number_format($totalClosingSum, 2),
            'closing_value' => '₹ ' . number_format($totalValueSum, 2),
            'avg_shirts' => number_format($totalShirtsSum, 0),
        ];

        $highlights = null;
        if (!empty($stockData)) {
            $topStock = $stockColl->sortByDesc('closing')->first();
            $lowestStock = $stockColl->filter(fn ($r) => (float) $r['closing'] > 0)->sortBy('closing')->first() ?: $stockColl->sortBy('closing')->first();
            $topValue = $stockColl->sortByDesc('closing_value')->first();
            $topShirts = $stockColl->sortByDesc('avg_shirts')->first();
            $topInward = $stockColl->sortByDesc('inward')->first();
            $topOutward = $stockColl->sortByDesc('outward')->first();

            $topStockShare = $totalClosingSum > 0 ? round(((float) $topStock['closing'] / $totalClosingSum) * 100, 1) : 0;
            $w58Sum = (float) $stockColl->filter(fn ($r) => trim((string) ($r['width'] ?? '')) === '58')->sum('closing');
            $w36Sum = (float) $stockColl->filter(fn ($r) => trim((string) ($r['width'] ?? '')) === '36')->sum('closing');
            $w58Share = $totalClosingSum > 0 ? round(($w58Sum / $totalClosingSum) * 100, 1) : 0;
            $w36Share = $totalClosingSum > 0 ? round(($w36Sum / $totalClosingSum) * 100, 1) : 0;

            $top2 = $stockColl->sortByDesc('closing')->take(2);
            $top2Names = $top2->map(fn ($r) => $r['brand'] . ' (' . $r['width'] . '")')->implode(' and ');
            $top2Closing = (float) $top2->sum('closing');
            $top2Value = (float) $top2->sum('closing_value');
            $top2Share = $totalClosingSum > 0 ? round(($top2Closing / $totalClosingSum) * 100, 1) : 0;

            $sortedForChart = $stockColl->sortByDesc('closing')->values();
            $maxClosing = $sortedForChart->isNotEmpty() ? (float) $sortedForChart->first()['closing'] : 0;
            $chartRows = $sortedForChart->take(10)->map(function ($r) use ($totalClosingSum, $maxClosing) {
                $c = (float) $r['closing'];
                return [
                    'label' => $r['brand'] . ' (' . $r['width'] . '")',
                    'width' => (string) $r['width'],
                    'closing_fmt' => number_format($c, 2) . ' m',
                    'value_fmt' => '₹ ' . number_format((float) ($r['closing_value'] ?? 0), 2),
                    'share_pct' => $totalClosingSum > 0 ? round(($c / $totalClosingSum) * 100, 1) : 0,
                    'bar_pct' => $maxClosing > 0 ? round(($c / $maxClosing) * 100, 1) : 0,
                ];
            })->all();

            $highlights = [
                'top_stock' => [
                    'label' => $topStock['brand'] . ' (' . $topStock['width'] . '")',
                    'value' => number_format((float) $topStock['closing'], 2) . ' m',
                    'sub' => $topStockShare . '% of total stock',
                ],
                'lowest_stock' => [
                    'label' => $lowestStock['brand'] . ' (' . $lowestStock['width'] . '")',
                    'value' => number_format((float) $lowestStock['closing'], 2) . ' m',
                    'value_amt' => '₹ ' . number_format((float) ($lowestStock['closing_value'] ?? 0), 2),
                    'sub' => ($totalClosingSum > 0 ? round(((float) $lowestStock['closing'] / $totalClosingSum) * 100, 2) : 0) . '% of total stock',
                ],
                'top_value' => [
                    'label' => $topValue['brand'] . ' (' . $topValue['width'] . '")',
                    'value' => '₹ ' . number_format((float) $topValue['closing_value'], 2),
                    'sub' => 'Total Value: ₹ ' . number_format($totalValueSum, 2),
                ],
                'top_shirts' => [
                    'label' => $topShirts['brand'] . ' (' . $topShirts['width'] . '")',
                    'value' => number_format((float) $topShirts['avg_shirts'], 0) . ' pcs',
                    'sub' => 'Total: ' . number_format($totalShirtsSum, 0) . ' shirts',
                ],
                'top_mover' => [
                    'inward_label' => ($topInward && (float) $topInward['inward'] > 0)
                        ? $topInward['brand'] . ' (' . $topInward['width'] . '")'
                        : 'No inward',
                    'inward_value' => ($topInward && (float) $topInward['inward'] > 0)
                        ? '+' . number_format((float) $topInward['inward'], 2) . ' m'
                        : '0.00 m',
                    'outward_label' => ($topOutward && (float) $topOutward['outward'] > 0)
                        ? $topOutward['brand'] . ' (' . $topOutward['width'] . '")'
                        : 'No outward',
                    'outward_value' => ($topOutward && (float) $topOutward['outward'] > 0)
                        ? '-' . number_format((float) $topOutward['outward'], 2) . ' m'
                        : '0.00 m',
                ],
                'width_split' => '58" Width: ' . number_format($w58Sum, 2) . ' m (' . $w58Share . '%) | 36" Width: ' . number_format($w36Sum, 2) . ' m (' . $w36Share . '%)',
                'concentration' => $top2Names . ' contribute ' . number_format($top2Closing, 2) . ' m (' . $top2Share . '% of closing stock; ₹ ' . number_format($top2Value, 2) . ').',
                'chart' => $chartRows,
            ];
        }

        $fromDate = $request->from_date ? date('d-m-Y', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('d-m-Y', strtotime(str_replace('/', '-', $request->to_date))) : null;
        $periodLabel = ($fromDate && $toDate)
            ? "{$fromDate} to {$toDate}"
            : ($fromDate ? "From {$fromDate}" : ($toDate ? "Up to {$toDate}" : 'Today (' . date('d-m-Y') . ')'));
        $brandLabel = $request->brand_id ? (\App\Models\Brand::find($request->brand_id)?->brand_name ?? 'Selected Brand') : 'All Brands';
        $supplierLabel = $request->supplier_id ? (Supplier::find($request->supplier_id)?->name ?? 'Selected Supplier') : 'All Suppliers';

        $meta = [
            'filter_summary' => "Period: {$periodLabel}  |  Brand: {$brandLabel}  |  Supplier: {$supplierLabel}",
            'as_on_date' => $toDate ?: date('d M Y'),
            'generated_at' => date('d-m-Y h:i A'),
        ];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.purchase_reports.fabric_stock_pdf', [
            'rows' => $stockData,
            'totals' => $totals,
            'highlights' => $highlights,
            'meta' => $meta,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('Fabric_Stock_Report_' . date('Ymd_His') . '.pdf');
    }

    /**
     * Filter fabric consumption rows by search text (shared between DataTable and PDF export).
     */
    private function filterFabricConsumptionRows(array $consumptionData, string $search): array
    {
        $searchLower = strtolower(trim($search));
        if ($searchLower === '') {
            return $consumptionData;
        }

        return array_values(array_filter($consumptionData, function ($item) use ($searchLower) {
            $dtStr = !empty($item['date']) ? date('d-M-Y', strtotime($item['date'])) : '';
            return strpos(strtolower((string) ($item['job_card_no'] ?? '')), $searchLower) !== false
                || strpos(strtolower((string) ($item['brand'] ?? '')), $searchLower) !== false
                || strpos(strtolower((string) ($item['style'] ?? '')), $searchLower) !== false
                || strpos(strtolower((string) ($item['issue_plant'] ?? '')), $searchLower) !== false
                || strpos(strtolower((string) ($item['status'] ?? '')), $searchLower) !== false
                || strpos(strtolower($dtStr), $searchLower) !== false
                || strpos((string) ($item['total_fabric'] ?? ''), $searchLower) !== false
                || strpos(number_format((float) ($item['total_fabric'] ?? 0), 2), $searchLower) !== false
                || strpos((string) ($item['wastage'] ?? ''), $searchLower) !== false
                || strpos(number_format((float) ($item['wastage'] ?? 0), 2), $searchLower) !== false
                || strpos((string) ($item['total_garments'] ?? ''), $searchLower) !== false
                || strpos(number_format((float) ($item['total_garments'] ?? 0)), $searchLower) !== false
                || strpos((string) ($item['issue_mtrs'] ?? ''), $searchLower) !== false
                || strpos(number_format((float) ($item['issue_mtrs'] ?? 0), 2), $searchLower) !== false
                || strpos((string) ($item['average'] ?? ''), $searchLower) !== false
                || strpos(number_format((float) ($item['average'] ?? 0), 2), $searchLower) !== false
                || strpos((string) ($item['cost_per_pc'] ?? ''), $searchLower) !== false
                || strpos(number_format((float) ($item['cost_per_pc'] ?? 0), 2), $searchLower) !== false
                || strpos((string) ($item['rm_cost_per_pc'] ?? ''), $searchLower) !== false
                || strpos(number_format((float) ($item['rm_cost_per_pc'] ?? 0), 2), $searchLower) !== false
                || strpos((string) ($item['dhoti_cost_per_pc'] ?? ''), $searchLower) !== false
                || strpos(number_format((float) ($item['dhoti_cost_per_pc'] ?? 0), 2), $searchLower) !== false;
        }));
    }

    /**
     * Export Fabric Average Consumption report as a formatted A4 Landscape PDF.
     */
    public function exportFabricConsumptionPdf(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        $search = trim((string) ($request->search ?? ''));
        $consumptionData = $this->getConsumptionData($request);
        if ($search !== '') {
            $consumptionData = $this->filterFabricConsumptionRows($consumptionData, $search);
        }

        $coll = collect($consumptionData);
        $totals = [
            'total_fabric' => number_format((float) $coll->sum('total_fabric'), 2),
            'total_wastage' => number_format((float) $coll->sum('wastage'), 2),
            'total_garments' => number_format((float) $coll->sum('total_garments')),
            'total_issue_mtrs' => number_format((float) $coll->sum('issue_mtrs'), 2),
        ];

        $fromDate = $request->from_date ? date('d-m-Y', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('d-m-Y', strtotime(str_replace('/', '-', $request->to_date))) : null;
        $periodLabel = ($fromDate && $toDate)
            ? "{$fromDate} to {$toDate}"
            : ($fromDate ? "From {$fromDate}" : ($toDate ? "Up to {$toDate}" : 'All Dates'));
        $brandLabel = $request->brand_id ? (\App\Models\Brand::find($request->brand_id)?->brand_name ?? 'Selected Brand') : 'All Brands';
        $supplierLabel = $request->supplier_id ? (Supplier::find($request->supplier_id)?->name ?? 'Selected Supplier') : 'All Suppliers';
        $companyName = DB::table('settings')->value('company_name') ?: 'NACHIAS FASHION PRIVATE LIMITED';

        $meta = [
            'company_name' => $companyName,
            'filter_summary' => "Period: {$periodLabel}  |  Brand: {$brandLabel}  |  Supplier: {$supplierLabel}"
                . ($search !== '' ? "  |  Search: {$search}" : ''),
            'generated_at' => date('d-m-Y h:i A'),
        ];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.purchase_reports.fabric_consumption_pdf', [
            'rows' => $consumptionData,
            'totals' => $totals,
            'meta' => $meta,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('Average_Consumption_Report_' . date('Ymd_His') . '.pdf');
    }

    /**
     * Export Accessories Store Stock Report as styled DomPDF (brand-wise).
     */
    private function exportAccessoriesStockPdf(Request $request, int $storeCategoryId = 2, string $reportTitle = 'ACCESSORIES STOCK REPORT', string $filePrefix = 'Accessories_Stock_Report_')
    {
        $stockData = $this->getStockData($storeCategoryId, $request, true);

        $brandGrouped = [];
        foreach ($stockData as $row) {
            $bId = (int) ($row['brand_id'] ?? 0);
            $bName = $row['brand'] ?? 'N/A';
            $bKey = $bId > 0 ? ('b_' . $bId) : ('n_' . strtoupper(trim((string) $bName)));
            if (!isset($brandGrouped[$bKey])) {
                $brandGrouped[$bKey] = [
                    'brand_id' => $bId,
                    'brand' => $bName,
                    'opening' => 0.0,
                    'inward' => 0.0,
                    'outward' => 0.0,
                    'closing' => 0.0,
                    'closing_cost' => 0.0,
                ];
            }
            $brandGrouped[$bKey]['opening'] += (float) ($row['opening'] ?? 0);
            $brandGrouped[$bKey]['inward'] += (float) ($row['inward'] ?? 0);
            $brandGrouped[$bKey]['outward'] += (float) ($row['outward'] ?? 0);
            $brandGrouped[$bKey]['closing'] += (float) ($row['closing'] ?? 0);
            $brandGrouped[$bKey]['closing_cost'] += (float) ($row['closing_cost'] ?? 0);
        }

        $rows = array_values($brandGrouped);
        usort($rows, function ($a, $b) {
            return strcasecmp((string) ($a['brand'] ?? ''), (string) ($b['brand'] ?? ''));
        });

        $search = trim((string) ($request->input('search', '')));
        if ($search !== '') {
            $sLower = strtolower($search);
            $rows = array_values(array_filter($rows, function ($item) use ($sLower) {
                return strpos(strtolower((string) ($item['brand'] ?? '')), $sLower) !== false
                    || strpos(number_format((float) ($item['opening'] ?? 0), 2), $sLower) !== false
                    || strpos(number_format((float) ($item['inward'] ?? 0), 2), $sLower) !== false
                    || strpos(number_format((float) ($item['outward'] ?? 0), 2), $sLower) !== false
                    || strpos(number_format((float) ($item['closing'] ?? 0), 2), $sLower) !== false
                    || strpos(number_format((float) ($item['closing_cost'] ?? 0), 2), $sLower) !== false;
            }));
        }

        $coll = collect($rows);
        $totals = [
            'opening' => number_format((float) $coll->sum('opening'), 2),
            'inward' => number_format((float) $coll->sum('inward'), 2),
            'outward' => number_format((float) $coll->sum('outward'), 2),
            'closing' => number_format((float) $coll->sum('closing'), 2),
            'closing_cost' => '₹ ' . number_format((float) $coll->sum('closing_cost'), 2),
        ];

        $periodLabel = ($request->from_date && $request->to_date)
            ? date('d-m-Y', strtotime($request->from_date)) . ' to ' . date('d-m-Y', strtotime($request->to_date))
            : 'All Dates';
        $brandLabel = 'All Brands';
        if ($request->brand_id) {
            $brandLabel = \App\Models\Brand::where('id', $request->brand_id)->value('brand_name') ?: 'Selected Brand';
        }
        $supplierLabel = 'All Suppliers';
        if ($request->supplier_id) {
            $supplierLabel = Supplier::where('id', $request->supplier_id)->value('supplier_name') ?: 'Selected Supplier';
        }

        $meta = [
            'title' => $reportTitle,
            'filter_summary' => 'Period: ' . $periodLabel . ' | Brand: ' . $brandLabel . ' | Supplier: ' . $supplierLabel,
            'as_on_date' => $request->to_date ? date('d M Y', strtotime($request->to_date)) : date('d M Y'),
            'generated_at' => date('d-m-Y h:i A'),
        ];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.purchase_reports.accessories_stock_pdf', [
            'rows' => $rows,
            'meta' => $meta,
            'totals' => $totals,
        ])->setPaper('a4', 'landscape');

        return $pdf->download($filePrefix . date('Ymd_His') . '.pdf');
    }

    private function resolvePurchaseStoreLabel(int $storeCategoryId): string
    {
        return match ($storeCategoryId) {
            1 => 'Fabric Store',
            2 => 'Accessories Store',
            7 => 'Dhoties Store',
            default => 'Purchase Store',
        };
    }

    private function getPendingPurchaseInvoicesForStore(Request $request, int $storeCategoryId)
    {
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;

        $query = DB::table('purchase_invoices as pi')
            ->join('suppliers as s', 'pi.supplier_id', '=', 's.id')
            ->leftJoin('purchase_orders as po', 'pi.purchase_order_id', '=', 'po.id')
            ->whereNull('pi.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereIn('pi.invoice_status', ['Unpaid/Credit', 'Partially Paid'])
            ->whereRaw('(COALESCE(pi.grand_total, 0) - COALESCE(pi.received_amount, 0)) > 0.01');

        if ($storeCategoryId === 7) {
            $query->where(function ($q) {
                $q->where('po.store_type_id', 7)
                    ->orWhereExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('purchase_invoice_items as pii')
                            ->join('raw_materials as rm', 'rm.id', '=', 'pii.raw_material_id')
                            ->whereColumn('pii.purchase_invoice_id', 'pi.id')
                            ->whereNull('pii.deleted_at')
                            ->where('rm.store_category_id', 7);
                    });
            });
        } else {
            $query->where(function ($q) use ($storeCategoryId) {
                $q->where('po.store_type_id', $storeCategoryId)
                    ->orWhereExists(function ($sub) use ($storeCategoryId) {
                        $sub->select(DB::raw(1))
                            ->from('purchase_invoice_items as pii')
                            ->join('raw_materials as rm', 'rm.id', '=', 'pii.raw_material_id')
                            ->whereColumn('pii.purchase_invoice_id', 'pi.id')
                            ->whereNull('pii.deleted_at')
                            ->where('rm.store_category_id', $storeCategoryId);
                    });
            });
        }

        if ($request->filled('supplier_id')) {
            $query->where('pi.supplier_id', $request->supplier_id);
        }
        if ($fromDate) {
            $query->whereDate('pi.invoice_date', '>=', $fromDate);
        }
        if ($toDate) {
            $query->whereDate('pi.invoice_date', '<=', $toDate);
        }

        return $query->select(
            'pi.id',
            'pi.supplier_id',
            's.name as supplier_name',
            's.code as supplier_code',
            'pi.invoice_no',
            'pi.invoice_date',
            'pi.grand_total',
            'pi.received_amount'
        )->orderBy('s.name', 'asc')->orderBy('pi.invoice_date', 'asc')->orderBy('pi.id', 'asc')->get();
    }

    private function buildSupplierOutstandingSummary(Request $request, int $storeCategoryId, string $search = ''): array
    {
        $invoices = $this->getPendingPurchaseInvoicesForStore($request, $storeCategoryId);
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;
        $referenceDate = $toDate ? \Carbon\Carbon::parse($toDate) : \Carbon\Carbon::now();

        $bySupplier = [];
        foreach ($invoices as $inv) {
            $bal = max(0, round((float) $inv->grand_total - (float) $inv->received_amount, 2));
            if ($bal <= 0) {
                continue;
            }
            $sid = (int) $inv->supplier_id;
            if (!isset($bySupplier[$sid])) {
                $bySupplier[$sid] = [
                    'supplier_id' => $sid,
                    'supplier_name' => (string) $inv->supplier_name,
                    'supplier_code' => (string) ($inv->supplier_code ?? ''),
                    'bills' => 0,
                    'total' => 0.0,
                    'b_lt_30' => 0.0,
                    'b_30_60' => 0.0,
                    'b_60_90' => 0.0,
                    'b_gt_90' => 0.0,
                ];
            }
            $invDate = $inv->invoice_date ? \Carbon\Carbon::parse($inv->invoice_date) : null;
            $days = $invDate ? (int) $invDate->diffInDays($referenceDate, false) : 0;
            if ($days < 0) {
                $days = 0;
            }

            $bySupplier[$sid]['bills']++;
            $bySupplier[$sid]['total'] += $bal;
            if ($days < 30) {
                $bySupplier[$sid]['b_lt_30'] += $bal;
            } elseif ($days <= 60) {
                $bySupplier[$sid]['b_30_60'] += $bal;
            } elseif ($days <= 90) {
                $bySupplier[$sid]['b_60_90'] += $bal;
            } else {
                $bySupplier[$sid]['b_gt_90'] += $bal;
            }
        }

        $totalRecords = count($bySupplier);
        if ($search !== '') {
            $searchLower = strtolower(trim($search));
            $bySupplier = array_filter($bySupplier, function ($r) use ($searchLower) {
                return str_contains(strtolower($r['supplier_name']), $searchLower)
                    || str_contains(strtolower($r['supplier_code']), $searchLower);
            });
        }

        $filteredRecords = count($bySupplier);
        $sumBills = 0;
        $sumTotal = 0.0;
        $sumLt30 = 0.0;
        $sum30_60 = 0.0;
        $sum60_90 = 0.0;
        $sumGt90 = 0.0;

        $rows = [];
        $i = 1;
        foreach ($bySupplier as $r) {
            $sumBills += $r['bills'];
            $sumTotal += $r['total'];
            $sumLt30 += $r['b_lt_30'];
            $sum30_60 += $r['b_30_60'];
            $sum60_90 += $r['b_60_90'];
            $sumGt90 += $r['b_gt_90'];

            $supName = htmlspecialchars($r['supplier_name']);
            $supLink = '<a href="javascript:void(0)" class="fw-bold text-primary" onclick="drillDownSupplierOutstanding(' . $r['supplier_id'] . ', \'' . addslashes($supName) . '\')">' . $supName . ' <i class="ri ri-arrow-right-s-line small"></i></a>';

            $rows[] = [
                'DT_RowIndex' => $i++,
                'supplier_id' => $r['supplier_id'],
                'supplier_name_raw' => $r['supplier_name'],
                'supplier' => $supLink,
                'pending_bills' => '<span class="badge rounded-pill bg-label-info">' . $r['bills'] . '</span>',
                'total_pending' => '<span class="fw-bold text-danger">' . number_format($r['total'], 2) . ' Cr</span>',
                'b_lt_30' => number_format($r['b_lt_30'], 2) . ' Cr',
                'b_30_60' => number_format($r['b_30_60'], 2) . ' Cr',
                'b_60_90' => number_format($r['b_60_90'], 2) . ' Cr',
                'b_gt_90' => number_format($r['b_gt_90'], 2) . ' Cr',
            ];
        }

        return [
            'total_records' => $totalRecords,
            'filtered_records' => $filteredRecords,
            'rows' => $rows,
            'totals' => [
                'pending_bills' => number_format($sumBills),
                'total_pending' => number_format($sumTotal, 2) . ' Cr',
                'b_lt_30' => number_format($sumLt30, 2) . ' Cr',
                'b_30_60' => number_format($sum30_60, 2) . ' Cr',
                'b_60_90' => number_format($sum60_90, 2) . ' Cr',
                'b_gt_90' => number_format($sumGt90, 2) . ' Cr',
            ],
        ];
    }

    private function buildSupplierOutstandingBillsData(Request $request, int $storeCategoryId): array
    {
        $invoices = $this->getPendingPurchaseInvoicesForStore($request, $storeCategoryId);
        $fromDate = $request->from_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->from_date))) : null;
        $toDate = $request->to_date ? date('Y-m-d', strtotime(str_replace('/', '-', $request->to_date))) : null;
        $referenceDate = $toDate ? \Carbon\Carbon::parse($toDate) : \Carbon\Carbon::now();
        $searchLower = strtolower(trim((string) ($request->search ?? '')));

        $grouped = $invoices->groupBy('supplier_id');
        $parties = [];
        $grandTotal = 0.0;
        $grandLt30 = 0.0;
        $grand30_60 = 0.0;
        $grand60_90 = 0.0;
        $grandGt90 = 0.0;

        foreach ($grouped as $sid => $supInvs) {
            $first = $supInvs->first();
            $supName = (string) ($first->supplier_name ?? 'N/A');
            $supCode = (string) ($first->supplier_code ?? '');
            $nameMatch = $searchLower !== '' && (str_contains(strtolower($supName), $searchLower) || str_contains(strtolower($supCode), $searchLower));

            $bills = [];
            $subTotal = 0.0;
            $subLt30 = 0.0;
            $sub30_60 = 0.0;
            $sub60_90 = 0.0;
            $subGt90 = 0.0;

            foreach ($supInvs as $inv) {
                $bal = max(0, round((float) $inv->grand_total - (float) $inv->received_amount, 2));
                if ($bal <= 0) {
                    continue;
                }
                if ($searchLower !== '' && !$nameMatch && !str_contains(strtolower((string) $inv->invoice_no), $searchLower)) {
                    continue;
                }

                $invDate = $inv->invoice_date ? \Carbon\Carbon::parse($inv->invoice_date) : null;
                $days = $invDate ? (int) $invDate->diffInDays($referenceDate, false) : 0;
                if ($days < 0) {
                    $days = 0;
                }

                $bLt30 = 0.0;
                $b30_60 = 0.0;
                $b60_90 = 0.0;
                $bGt90 = 0.0;

                if ($days < 30) {
                    $bLt30 = $bal;
                } elseif ($days <= 60) {
                    $b30_60 = $bal;
                } elseif ($days <= 90) {
                    $b60_90 = $bal;
                } else {
                    $bGt90 = $bal;
                }

                $subTotal += $bal;
                $subLt30 += $bLt30;
                $sub30_60 += $b30_60;
                $sub60_90 += $b60_90;
                $subGt90 += $bGt90;

                $bills[] = [
                    'date' => $invDate ? $invDate->format('d-M-y') : '-',
                    'invoice_no' => $inv->invoice_no,
                    'pending_amount' => $bal,
                    'b_lt_30' => $bLt30,
                    'b_30_60' => $b30_60,
                    'b_60_90' => $b60_90,
                    'b_gt_90' => $bGt90,
                    'due_by_days' => $days,
                ];
            }

            if (empty($bills) || $subTotal <= 0) {
                continue;
            }

            $grandTotal += $subTotal;
            $grandLt30 += $subLt30;
            $grand30_60 += $sub30_60;
            $grand60_90 += $sub60_90;
            $grandGt90 += $subGt90;

            $parties[] = [
                'supplier_name' => $supName,
                'supplier_code' => $supCode,
                'bills' => $bills,
                'subtotal' => [
                    'pending_amount' => round($subTotal, 2),
                    'b_lt_30' => round($subLt30, 2),
                    'b_30_60' => round($sub30_60, 2),
                    'b_60_90' => round($sub60_90, 2),
                    'b_gt_90' => round($subGt90, 2),
                ],
            ];
        }

        $periodText = ($fromDate && $toDate)
            ? (\Carbon\Carbon::parse($fromDate)->format('j-M-y') . ' to ' . \Carbon\Carbon::parse($toDate)->format('j-M-y'))
            : ($fromDate ? ('From ' . \Carbon\Carbon::parse($fromDate)->format('j-M-y')) : ($toDate ? ('Up to ' . \Carbon\Carbon::parse($toDate)->format('j-M-y')) : 'All Dates'));

        $partyTitle = count($parties) === 1 ? $parties[0]['supplier_name'] : 'All Suppliers';

        return [
            'store_label' => $this->resolvePurchaseStoreLabel($storeCategoryId),
            'party_title' => $partyTitle,
            'period' => $periodText,
            'parties' => $parties,
            'grand_total' => [
                'pending_amount' => round($grandTotal, 2),
                'b_lt_30' => round($grandLt30, 2),
                'b_30_60' => round($grand30_60, 2),
                'b_60_90' => round($grand60_90, 2),
                'b_gt_90' => round($grandGt90, 2),
            ],
        ];
    }

    public function exportSupplierOutstandingExcel(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $catId = (int) ($request->store_category_id ?: 1);
        $data = $this->buildSupplierOutstandingBillsData($request, $catId);
        $slug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $data['store_label'] . '_' . $data['party_title']);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\SupplierOutstandingExport(
                $data['store_label'],
                $data['party_title'],
                $data['period'],
                $data['parties'],
                $data['grand_total']
            ),
            'Supplier_Outstanding_' . $slug . '_' . date('Ymd_His') . '.xlsx'
        );
    }

    public function exportSupplierOutstandingPdf(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $catId = (int) ($request->store_category_id ?: 1);
        $data = $this->buildSupplierOutstandingBillsData($request, $catId);
        $companyName = DB::table('settings')->value('company_name') ?: 'NACHIAS FASHION PRIVATE LIMITED';

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.purchase_reports.supplier_outstanding_pdf', [
            'store_label' => $data['store_label'],
            'party_title' => $data['party_title'],
            'period' => $data['period'],
            'parties' => $data['parties'],
            'grand_total' => $data['grand_total'],
            'company_name' => $companyName,
        ])->setPaper('a4', 'landscape');

        $slug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $data['store_label'] . '_' . $data['party_title']);
        return $pdf->download('Supplier_Outstanding_' . $slug . '_' . date('Ymd_His') . '.pdf');
    }
}


