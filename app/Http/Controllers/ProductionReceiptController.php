<?php

namespace App\Http\Controllers;


use App\Models\ProductionReceipt;
use App\Models\ProductionReceiptItem;
use App\Models\JobCardEntry;
use App\Models\StoreType;
use App\Models\StockEntry;
use App\Models\StockEntryItem;
use App\Models\Task;
use App\Models\StoreLocation;
use App\Models\Item;
use App\Models\Warehouse;
use App\Models\WarehouseBrandCapacity;
use App\Models\Brand;
use App\Models\Style;
use App\Models\User;
use App\Models\JobCardMatrixQuantity;
use App\Models\JobCardPendingReason;
use Spatie\Permission\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Exports\ProductionReceiptExport;
use Maatwebsite\Excel\Facades\Excel;

class ProductionReceiptController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view production-receipts')) {
            return unauthorizedRedirect();
        }

        if ($request->ajax()) {
            $query = ProductionReceipt::with([
                'jobCard.serviceProvider',
                'jobCard.operations.operationStage',
                'jobCard.operations.serviceProvider',
                'storeType',
                'warehouse',
                'additionalBatch',
                'employee',
            ])
                ->withSum('items as total_qty_sum', 'qty_to_receive')
                ->orderBy('id', 'desc');

            $totalRecords = ProductionReceipt::count();
            $hasFilters = false;

            if ($request->filled('plant_id')) {
                $hasFilters = true;
                $plantId = $request->plant_id;
                $query->whereHas('jobCard', function ($q) use ($plantId) {
                    $q->where('service_provider_id', $plantId)
                      ->orWhereHas('operations', function ($oq) use ($plantId) {
                          $oq->where('service_provider_id', $plantId);
                      });
                });
            }

            if ($request->filled('warehouse_id')) {
                $hasFilters = true;
                $query->where('warehouse_id', $request->warehouse_id);
            }

            if ($request->filled('store_type_id')) {
                $hasFilters = true;
                $query->where('store_type_id', $request->store_type_id);
            }

            if ($request->filled('date_range')) {
                $hasFilters = true;
                try {
                    $rangeStr = $request->date_range;
                    if (str_contains($rangeStr, ' to ')) {
                        $dates = explode(' to ', $rangeStr);
                        $fromDate = \Carbon\Carbon::createFromFormat('d-m-Y', trim($dates[0]))->format('Y-m-d');
                        $toDate = \Carbon\Carbon::createFromFormat('d-m-Y', trim($dates[1]))->format('Y-m-d');
                        $query->whereDate('receipt_date', '>=', $fromDate)
                              ->whereDate('receipt_date', '<=', $toDate);
                    } else {
                        $fromDate = \Carbon\Carbon::createFromFormat('d-m-Y', trim($rangeStr))->format('Y-m-d');
                        $query->whereDate('receipt_date', '=', $fromDate);
                    }
                } catch (\Exception $e) {}
            } elseif ($request->filled('from_date') || $request->filled('to_date')) {
                $hasFilters = true;
                if ($request->filled('from_date')) {
                    try {
                        $fromDate = \Carbon\Carbon::createFromFormat('d-m-Y', $request->from_date)->format('Y-m-d');
                        $query->whereDate('receipt_date', '>=', $fromDate);
                    } catch (\Exception $e) {}
                }
                if ($request->filled('to_date')) {
                    try {
                        $toDate = \Carbon\Carbon::createFromFormat('d-m-Y', $request->to_date)->format('Y-m-d');
                        $query->whereDate('receipt_date', '<=', $toDate);
                    } catch (\Exception $e) {}
                }
            }

            if ($request->has('search') && !empty($request->input('search')['value'])) {
                $hasFilters = true;
                $search = trim($request->input('search')['value']);
                $numericSearch = preg_replace('/[₹,\s]/', '', $search);
                $cleanEmpSearch = str_replace('.', '', $search);

                $matchedPlantIds = \App\Models\ServiceProvider::where('name', 'like', "%{$search}%")->pluck('id')->all();
                $matchedPlantJcIds = !empty($matchedPlantIds)
                    ? JobCardEntry::whereIn('service_provider_id', $matchedPlantIds)->pluck('id')->all()
                    : [];
                $matchedJcIds = array_values(array_unique(array_merge(
                    JobCardEntry::where('job_card_no', 'like', "%{$search}%")->pluck('id')->all(),
                    $matchedPlantJcIds
                )));
                $matchedStoreTypeIds = StoreType::where('store_type_name', 'like', "%{$search}%")->pluck('id')->all();
                $matchedWarehouseIds = Warehouse::where('warehouse_name', 'like', "%{$search}%")->pluck('id')->all();
                $matchedEmployeeIds = User::where(function ($q6) use ($search, $cleanEmpSearch) {
                    $q6->where('name', 'like', "%{$search}%")
                       ->orWhere('emp_id', 'like', "%{$search}%")
                       ->orWhereRaw("CONCAT(name, ' (', COALESCE(emp_id, ''), ')') LIKE ?", ["%{$search}%"])
                       ->orWhereRaw("REPLACE(name, '.', '') LIKE ?", ["%{$cleanEmpSearch}%"]);
                })->pluck('id')->all();

                $matchedQtyReceiptIds = [];
                if ($numericSearch !== '' && is_numeric($numericSearch)) {
                    $matchedQtyReceiptIds = DB::table('production_receipt_items')
                        ->select('production_receipt_id')
                        ->groupBy('production_receipt_id')
                        ->havingRaw('SUM(qty_to_receive) = ? OR CAST(ROUND(SUM(qty_to_receive), 2) AS CHAR) LIKE ?', [(float)$numericSearch, "%{$numericSearch}%"])
                        ->pluck('production_receipt_id')
                        ->all();
                }

                $query->where(function ($q) use ($search, $matchedJcIds, $matchedStoreTypeIds, $matchedWarehouseIds, $matchedEmployeeIds, $matchedQtyReceiptIds) {
                    $q->where('receipt_no', 'like', "%{$search}%")
                        ->orWhereRaw("DATE_FORMAT(receipt_date, '%d-%m-%Y') LIKE ?", ["%{$search}%"]);

                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $search)) {
                        $q->orWhereDate('receipt_date', $search);
                    }
                    if (!empty($matchedJcIds)) {
                        $q->orWhereIn('job_card_id', $matchedJcIds);
                    }
                    if (!empty($matchedStoreTypeIds)) {
                        $q->orWhereIn('store_type_id', $matchedStoreTypeIds);
                    }
                    if (!empty($matchedWarehouseIds)) {
                        $q->orWhereIn('warehouse_id', $matchedWarehouseIds);
                    }
                    if (!empty($matchedEmployeeIds)) {
                        $q->orWhereIn('employee_id', $matchedEmployeeIds);
                    }
                    if (!empty($matchedQtyReceiptIds)) {
                        $q->orWhereIn('id', $matchedQtyReceiptIds);
                    }
                });
            }

            $filteredRecords = $hasFilters ? $query->count() : $totalRecords;

            $start = $request->input('start', 0);
            $length = $request->input('length', 10);

            if ($length != -1) {
                $query->skip($start)->take($length);
            }

            $receipts = $query->get();
            $data = [];
            $i = $start + 1;

            $jcIds = $receipts->pluck('job_card_id')->filter()->unique()->all();
            $jcPendingMap = [];
            if (!empty($jcIds)) {
                $jcs = JobCardEntry::whereIn('id', $jcIds)->get(['id', 'job_card_no', 'grand_total_qty']);
                $rcptTotals = DB::table('production_receipts as pr')
                    ->join('production_receipt_items as pri', 'pri.production_receipt_id', '=', 'pr.id')
                    ->whereIn('pr.job_card_id', $jcIds)
                    ->groupBy('pr.job_card_id')
                    ->select('pr.job_card_id', DB::raw('SUM(pri.qty_to_receive) as total_received'))
                    ->pluck('total_received', 'job_card_id');

                $savedReasonCounts = JobCardPendingReason::whereIn('job_card_id', $jcIds)
                    ->groupBy('job_card_id')
                    ->select('job_card_id', DB::raw('COUNT(*) as reason_count'), DB::raw('SUM(qty) as total_reason_qty'))
                    ->get()
                    ->keyBy('job_card_id');

                foreach ($jcs as $jc) {
                    $recv = (float) ($rcptTotals[$jc->id] ?? 0);
                    $planned = (float) $jc->grand_total_qty;
                    $pend = max(0, round($planned - $recv, 2));
                    $rInfo = $savedReasonCounts[$jc->id] ?? null;

                    $jcPendingMap[$jc->id] = [
                        'planned' => $planned,
                        'received' => $recv,
                        'pending' => $pend,
                        'reason_count' => $rInfo ? (int)$rInfo->reason_count : 0,
                        'total_reason_qty' => $rInfo ? (float)$rInfo->total_reason_qty : 0,
                    ];
                }
            }

            foreach ($receipts as $row) {
                $action = '<div class="button-box d-flex gap-1 align-items-center">';
                if ((auth()->id() == 1 || auth()->user()->can('edit production-receipts')) && $row->status !== 'Posted') {
                    $action .= '<a href="' . url('production_receipts/add/' . $row->id) . '" class="btn btn-edit"><i class="icon-base ri ri-edit-box-line"></i></a>';
                }
                if (auth()->id() == 1 || auth()->user()->can('view_details production-receipts')) {
                    $action .= '<a href="' . url('production_receipts/view/' . $row->id) . '" class="btn btn-view"><i class="icon-base ri ri-eye-line"></i></a>';
                }

                if ($row->job_card_id && isset($jcPendingMap[$row->job_card_id])) {
                    $pInfo = $jcPendingMap[$row->job_card_id];
                    if ($pInfo['pending'] > 0) {
                        if ($pInfo['reason_count'] > 0) {
                            $action .= '<button type="button" class="btn btn-xs btn-outline-success btn-pending-reason" data-job-card-id="' . $row->job_card_id . '" data-receipt-id="' . $row->id . '" data-job-card-no="' . e($row->jobCard?->job_card_no) . '" title="Pending: ' . $pInfo['pending'] . ' pcs (' . $pInfo['reason_count'] . ' reasons logged)" style="padding: 2px 7px; font-size: 0.75rem; white-space: nowrap;"><i class="ri ri-file-list-3-fill me-1"></i>Reason (' . $pInfo['reason_count'] . ')</button>';
                        } else {
                            $action .= '<button type="button" class="btn btn-xs btn-outline-warning btn-pending-reason" data-job-card-id="' . $row->job_card_id . '" data-receipt-id="' . $row->id . '" data-job-card-no="' . e($row->jobCard?->job_card_no) . '" title="Pending: ' . $pInfo['pending'] . ' pcs (Click to record reasons)" style="padding: 2px 7px; font-size: 0.75rem; white-space: nowrap;"><i class="ri ri-error-warning-line me-1"></i>+ Reason</button>';
                        }
                    }
                }
                $action .= '</div>';

                $statusBadge = $row->status == 'Posted'
                    ? '<span class="badge bg-label-success">Posted</span>'
                    : '<span class="badge bg-label-warning">Draft</span>';

                $jobCardLabel = $row->jobCard ? $row->jobCard->job_card_no : '-';
                if ($row->is_additional && $row->additionalBatch) {
                    $jobCardLabel .= ' <span class="badge bg-warning text-white" style="font-size: 10px;">+' . intval($row->additionalBatch->batch_total_qty ?? $row->additionalBatch->total_qty) . ' pcs</span>';
                } elseif ($row->is_additional && $row->jobCard && floatval($row->jobCard->additional_qty) > 0) {
                    $jobCardLabel .= ' <span class="badge bg-warning text-white" style="font-size: 10px;">+' . intval($row->jobCard->additional_qty) . ' pcs</span>';
                }

                $employeeName = '-';
                if ($row->employee) {
                    $employeeName = $row->employee->name;
                    if (!empty($row->employee->emp_id)) {
                        $employeeName .= ' <span class="text-muted">(' . $row->employee->emp_id . ')</span>';
                    }
                }

                $totalQty = (float) ($row->total_qty_sum ?? 0);

                $plantHtml = '<div class="fw-medium">' . e($row->jobCard?->serviceProvider?->name ?? '-') . '</div>';
                $stagePlants = [];
                if ($row->jobCard && $row->jobCard->operations) {
                    foreach ($row->jobCard->operations as $op) {
                        $stageNameUpper = strtoupper(trim((string) ($op->operationStage?->operation_stage_name ?? '')));
                        $opPlantName = trim((string) ($op->serviceProvider?->name ?? ''));
                        if ($opPlantName === '') {
                            continue;
                        }
                        if ($stageNameUpper === 'STITCHING READY' && !isset($stagePlants['stitching_ready'])) {
                            $stagePlants['stitching_ready'] = 'Stitching Ready : ' . $opPlantName;
                        } elseif (str_contains($stageNameUpper, 'IRONING') && str_contains($stageNameUpper, 'PACKING') && !isset($stagePlants['ironing_packing'])) {
                            $stagePlants['ironing_packing'] = 'Ironing & Packing : ' . $opPlantName;
                        }
                    }
                }
                foreach (['stitching_ready', 'ironing_packing'] as $spKey) {
                    if (!empty($stagePlants[$spKey])) {
                        $plantHtml .= '<div class="small text-muted" style="font-size: 0.72rem; line-height: 1.3; white-space: nowrap;">' . e($stagePlants[$spKey]) . '</div>';
                    }
                }

                $data[] = [
                    'DT_RowIndex' => $i++,
                    'receipt_no' => $row->receipt_no ?? ('RCPT-' . str_pad($row->id, 4, '0', STR_PAD_LEFT)),
                    'job_card_no' => $jobCardLabel,
                    'plant' => $plantHtml,
                    'receipt_date' => $row->receipt_date ? date('d-m-Y', strtotime($row->receipt_date)) : '-',
                    'warehouse' => $row->warehouse ? $row->warehouse->warehouse_name : '-',
                    'store' => $row->storeType ? $row->storeType->store_type_name : '-',
                    'responsible_person' => $employeeName,
                    'total_qty' => number_format($totalQty, 2),
                    'status' => $statusBadge,
                    'action' => $action,
                ];
            }

            return response()->json([
                'draw' => intval($request->input('draw')),
                'recordsTotal' => $totalRecords,
                'recordsFiltered' => $filteredRecords,
                'data' => $data
            ]);
        }

        $warehouses = Warehouse::where('status', 'Active')->orderBy('id','desc')->get();
        $storeTypes = \App\Models\StoreType::where('status', 'Active')->orderBy('id','desc')->get();
        $plants = \App\Models\ServiceProvider::whereNull('deleted_at')->orderBy('name')->get(['id', 'name']);

        return view('production_receipts.view', compact('warehouses', 'storeTypes', 'plants'));
    }

    public function add(Request $request, $id = null)
    {
        if ($id) {
            if (auth()->id() != 1 && !auth()->user()->can('edit production-receipts')) {
                return unauthorizedRedirect();
            }
        }
        else {
            if (auth()->id() != 1 && !auth()->user()->can('create production-receipts')) {
                return unauthorizedRedirect();
            }
        }

        $receipt = $id ? ProductionReceipt::with(['items'])->findOrFail($id) : null;

        if ($receipt && $receipt->status === 'Posted') {
            return redirect('production_receipts')->with('error', 'Cannot edit a Posted Production Receipt.');
        }

        $fullyReceivedJobCardIds = $this->getFullyReceivedJobCardIds($id);

        if ($id) {
            $currentReceipt = ProductionReceipt::find($id);
            $jobCards = JobCardEntry::with(['brand', 'serviceProvider', 'fabricDetails', 'tasks', 'issueItems.rawMaterial', 'issueItems.stockEntryItem.rawMaterial', 'issueItems.stockEntryItem.brand', 'issueItems.fabricDetail'])
                ->where(function ($query) use ($currentReceipt, $fullyReceivedJobCardIds) {
                    $query->where(function ($sub) use ($fullyReceivedJobCardIds) {
                        $sub->whereNotIn('id', $fullyReceivedJobCardIds)
                            ->whereHas('tasks');
                    });
                    if ($currentReceipt && $currentReceipt->job_card_id) {
                        $query->orWhere('id', $currentReceipt->job_card_id);
                    }
                })->orderBy('id', 'desc')->get()
                ->filter(function ($jc) use ($currentReceipt) {
                    if ($currentReceipt && $currentReceipt->job_card_id == $jc->id) {
                        return true;
                    }
                    return $this->isJobCardFullyIssued($jc);
                })->values();
        } else {
            $jobCards = JobCardEntry::with(['brand', 'serviceProvider', 'fabricDetails', 'tasks', 'issueItems.rawMaterial', 'issueItems.stockEntryItem.rawMaterial', 'issueItems.stockEntryItem.brand', 'issueItems.fabricDetail'])
                ->whereNotIn('id', $fullyReceivedJobCardIds)
                ->whereHas('tasks')
                ->orderBy('id', 'desc')->get()
                ->filter(fn($jc) => $this->isJobCardFullyIssued($jc))
                ->values();
        }

        $jobCardReceipts = ProductionReceipt::with('items')->whereIn('job_card_id', $jobCards->pluck('id'))->when($id, fn($q) => $q->where('id', '!=', $id))->get();

        $receiptsSummary = [];
        foreach ($jobCardReceipts as $r) {
            $jcId = $r->job_card_id;
            $qty = $r->items->sum('qty_to_receive');
            if ($r->is_additional && $r->job_card_fabric_detail_id) {
                $receiptsSummary[$jcId]['additional'][$r->job_card_fabric_detail_id] = ($receiptsSummary[$jcId]['additional'][$r->job_card_fabric_detail_id] ?? 0) + $qty;
            } else {
                $receiptsSummary[$jcId]['base'] = ($receiptsSummary[$jcId]['base'] ?? 0) + $qty;
            }
        }
        $notAllowedStores = StoreType::whereIn('store_type_name', ['FABRIC','SCRAP STORE','RETURN GOODS STORE'])->get();
        $storeTypes = StoreType::where('status', 'Active')->orderBy('id','desc')->whereNotIn('id', $notAllowedStores->pluck('id'))->get();
        $storeLocations = StoreLocation::where('status', 'Active')->orderBy('id','desc')->get();

        $allowedRoleNames = ['WAREHOUSE EXECUTIVE', 'WAREHOUSE INCHARGE', 'WAREHOUSE MANAGER', 'STORE EXECUTIVE', 'STORE INCHARGE'];
        $allowedRoleIds = Role::whereIn('name', $allowedRoleNames)->pluck('id')->toArray();

        $employees = User::where('status', 'Active')
            ->where('id', '!=', 1)
            ->where(function($q) use ($allowedRoleIds, $allowedRoleNames, $receipt) {
                $q->whereIn('role_id', $allowedRoleIds)
                  ->orWhereHas('roles', function($rq) use ($allowedRoleNames) {
                      $rq->whereIn('name', $allowedRoleNames);
                  });
                if ($receipt && $receipt->employee_id) {
                    $q->orWhere('id', $receipt->employee_id);
                }
            })
            ->orderBy('name', 'asc')
            ->get();

        if ($request->isMethod('post')) {
            $rawJobCardInput = $request->job_card_id;
            if (is_string($request->job_card_id) && str_contains($request->job_card_id, '_add_')) {
                $parts = explode('_add_', $request->job_card_id);
                $request->merge([
                    'job_card_id' => $parts[0],
                    'job_card_fabric_detail_id' => $parts[1],
                    'is_additional' => 1,
                    'job_card_id_raw' => $rawJobCardInput
                ]);
            } else {
                $request->merge([
                    'is_additional' => 0,
                    'job_card_fabric_detail_id' => null,
                    'job_card_id_raw' => $rawJobCardInput
                ]);
            }

            $isCanvas = false;
            if ($request->job_card_id) {
                $jc = JobCardEntry::with('brand')->find($request->job_card_id);
                if ($jc && $jc->brand && (in_array(strtoupper(trim($jc->brand->brand_name)), ['CANVAS ACCESSORIES', 'CANVAS ACCESSORIES (CAS)']) || stripos($jc->brand->brand_name, 'CANVAS') !== false)) {
                    $isCanvas = true;
                }
            }

            $rules = [
                'job_card_id' => 'required|exists:job_card_entries,id',
                'employee_id' => 'required|exists:users,id',
                'receipt_date' => 'required|date_format:d-m-Y',
                'doc_date' => 'required|date_format:d-m-Y',
                'warehouse_id' => $isCanvas ? 'nullable|exists:warehouses,id' : 'required|exists:warehouses,id',
                'store_type_id' => 'required|exists:store_types,id',
                'store_location_id' => 'nullable|exists:store_locations,id',
                'status' => 'required|in:Draft,Posted',
                'items' => 'required|array|min:1',
                'items.*.store_location_id' => 'nullable|exists:store_locations,id',
                'remarks' => 'nullable|min:5|max:255',
            ];

            $messages = [
                'required' => 'This field is required.',
                'min' => 'This field must be at least :min characters.',
                'max' => 'This field should not be more than :max characters.',
                'unique' => 'This field already exists.',
            ];

            $request->validate($rules, $messages);

            if ($request->has('items') && is_array($request->items)) {
                foreach ($request->items as $idx => $itemData) {
                    $scanQty = floatval($itemData['scan_qty'] ?? 0);
                    if ($scanQty > 0 && empty($itemData['store_location_id'])) {
                        return redirect()->back()->withInput()->withErrors([
                            "items.{$idx}.store_location_id" => 'Store Location is required for received items.'
                        ]);
                    }
                }
            }

            if (!$id && $request->job_card_id) {
                if ($request->is_additional && $request->job_card_fabric_detail_id) {
                    $batchFabDetailId = $request->job_card_fabric_detail_id;
                    $batchFab = \App\Models\JobCardFabricDetail::find($batchFabDetailId);
                    $batchFabricIds = [$batchFabDetailId];
                    if ($batchFab) {
                        $batchFabricIds = \App\Models\JobCardFabricDetail::where('job_card_entry_id', $request->job_card_id)
                            ->where('is_additional', 1)
                            ->where(function($q) use ($batchFab) {
                                if ($batchFab->additional_batch_no) {
                                    $q->where('additional_batch_no', $batchFab->additional_batch_no);
                                } else {
                                    $q->where('id', $batchFab->id);
                                }
                            })->pluck('id')->toArray();
                    }
                    $hasTasks = Task::where('job_card_entry_id', $request->job_card_id)->whereIn('job_card_fabric_detail_id', $batchFabricIds)->exists();
                    $hasIncompleteTasks = Task::where('job_card_entry_id', $request->job_card_id)->whereIn('job_card_fabric_detail_id', $batchFabricIds)->where('status', '!=', 'Completed')->exists();
                    if (!$hasTasks || $hasIncompleteTasks) {
                        return redirect()->back()->withInput()->withErrors([
                            'job_card_id' => 'Cannot create Production Receipt: All tasks for this Additional Batch must be assigned and Completed.'
                        ]);
                    }
                } else {
                    $hasTasks = Task::where('job_card_entry_id', $request->job_card_id)
                        ->where(function($q) {
                            $q->whereNull('is_additional')->orWhere('is_additional', 0);
                        })
                        ->where(function($q) {
                            $q->whereNull('job_card_fabric_detail_id')->orWhere('job_card_fabric_detail_id', 0);
                        })
                        ->exists();
                    $hasIncompleteTasks = Task::where('job_card_entry_id', $request->job_card_id)
                        ->where(function($q) {
                            $q->whereNull('is_additional')->orWhere('is_additional', 0);
                        })
                        ->where(function($q) {
                            $q->whereNull('job_card_fabric_detail_id')->orWhere('job_card_fabric_detail_id', 0);
                        })
                        ->where('status', '!=', 'Completed')
                        ->exists();
                    if (!$hasTasks || $hasIncompleteTasks) {
                        return redirect()->back()->withInput()->withErrors([
                            'job_card_id' => 'Cannot create Production Receipt: All production stage tasks for this Job Card must be assigned and Completed.'
                        ]);
                    }
                }
            }

            $capacityWarningMsg = $this->validateWarehouseBrandStyleCapacity($request, $id);

            DB::beginTransaction();
            try {

                $orderDueDate = $request->order_due_date ? date('Y-m-d', strtotime($request->order_due_date)) : null;
                if (!$orderDueDate && $request->job_card_id) {
                    $selectedJc = JobCardEntry::find($request->job_card_id);
                    if ($selectedJc && $selectedJc->delivery_date) {
                        $orderDueDate = date('Y-m-d', strtotime($selectedJc->delivery_date));
                    }
                }

                $receiptNo = $receipt ? $receipt->receipt_no : null;
                if (!$receiptNo || ($receipt && $receipt->status !== 'Posted')) {
                    $existingSe = $receiptNo ? StockEntry::where('reference_document', $receiptNo)->first() : null;
                    if (!$receiptNo || ($existingSe && $existingSe->stockEntryItems()->where('qty_out', '>', 0)->exists())) {
                        $lastReceipt = ProductionReceipt::where('receipt_no', 'like', 'RCPT-' . date('Y') . '-%')->orderByRaw("CAST(SUBSTRING_INDEX(receipt_no, '-', -1) AS UNSIGNED) DESC")->first();
                        $lastStockRef = StockEntry::where('reference_document', 'like', 'RCPT-' . date('Y') . '-%')->orderByRaw("CAST(SUBSTRING_INDEX(reference_document, '-', -1) AS UNSIGNED) DESC")->first();

                        $lastNum1 = $lastReceipt ? (int) substr(strrchr($lastReceipt->receipt_no, "-"), 1) : 0;
                        $lastNum2 = $lastStockRef ? (int) substr(strrchr($lastStockRef->reference_document, "-"), 1) : 0;
                        $nextNum = max($lastNum1, $lastNum2, ProductionReceipt::max('id') ?? 0) + 1;

                        $receiptNo = 'RCPT-' . date('Y') . '-' . str_pad($nextNum, 4, '0', STR_PAD_LEFT);
                    }
                }

                $firstStoreLocationId = null;
                if ($request->has('items') && is_array($request->items)) {
                    foreach ($request->items as $it) {
                        if (floatval($it['scan_qty'] ?? 0) > 0 && !empty($it['store_location_id'])) {
                            $firstStoreLocationId = $it['store_location_id'];
                            break;
                        }
                    }
                }

                $data = [
                    'job_card_id' => $request->job_card_id,
                    'is_additional' => $request->is_additional ?? 0,
                    'job_card_fabric_detail_id' => $request->job_card_fabric_detail_id ?? null,
                    'employee_id' => $request->employee_id,
                    'order_due_date' => $orderDueDate,
                    'receipt_no' => $receiptNo,
                    'receipt_date' => date('Y-m-d', strtotime($request->receipt_date)),
                    'doc_no' => $request->doc_no,
                    'doc_date' => $request->doc_date ? date('Y-m-d', strtotime($request->doc_date)) : null,
                    'store_type_id' => $request->store_type_id,
                    'store_location_id' => $firstStoreLocationId ?? $request->store_location_id ?? null,
                    'warehouse_id' => $request->warehouse_id ?? null,
                    'status' => $request->status,
                    'remarks' => $request->remarks,
                ];

                if ($receipt) {
                    $oldData = $receipt->load('items')->toArray();
                    $data['updated_by'] = Auth::id();
                    $receipt->update($data);
                    $receipt->items()->delete();
                }
                else {
                    $data['created_by'] = Auth::id();
                    $receipt = ProductionReceipt::create($data);
                }

                $jobCardForArtResolution = null;
                if ($request->job_card_id) {
                    $jobCardForArtResolution = JobCardEntry::with(['fabricDetails.quantities'])->find($request->job_card_id);
                }

                $hasQty = false;
                if ($request->has('items') && is_array($request->items)) {
                    foreach ($request->items as $itemData) {
                        if (floatval($itemData['scan_qty'] ?? 0) > 0) {
                            $hasQty = true;
                            break;
                        }
                    }
                }

                if (!$hasQty) {
                    throw new \Exception('Please enter Qty To Receive for at least one item.');
                }

                $groupTotals = [];
                if ($request->has('items') && is_array($request->items)) {
                    foreach ($request->items as $itemData) {
                        $scanQty = floatval($itemData['scan_qty'] ?? 0);
                        if ($scanQty > 0) {
                            $completedQty = floatval($itemData['completed_qty'] ?? 0);
                            $alreadyReceived = floatval($itemData['qty_already_received'] ?? 0);
                            $maxAllowed = $completedQty - $alreadyReceived;
                            $gKey = ($itemData['art_no'] ?? '') . '_' . ($itemData['size_variant'] ?? ($itemData['size'] ?? '')) . '_' . ($itemData['color_id'] ?? '');

                            $groupTotals[$gKey] = ($groupTotals[$gKey] ?? 0) + $scanQty;
                            if ($groupTotals[$gKey] > ($maxAllowed + 0.0001)) {
                                throw new \Exception('Total Qty To Receive (' . $groupTotals[$gKey] . ') across split rows cannot exceed available quantity (' . $maxAllowed . ') for item: ' . ($itemData['item_name'] ?? ''));
                            }
                        }
                    }
                }

                if ($request->has('items') && is_array($request->items)) {
                    foreach ($request->items as $itemData) {
                        $scanQty = floatval($itemData['scan_qty'] ?? 0);

                        if ($scanQty > 0) {
                            $completedQty = floatval($itemData['completed_qty'] ?? 0);
                            $alreadyReceived = floatval($itemData['qty_already_received'] ?? 0);
                            $qtyToReceive = $scanQty;
                            $maxAllowed = $completedQty - $alreadyReceived;
                            $gKey = ($itemData['art_no'] ?? '') . '_' . ($itemData['size_variant'] ?? ($itemData['size'] ?? '')) . '_' . ($itemData['color_id'] ?? '');

                            $balanceQty = max(0, $maxAllowed - ($groupTotals[$gKey] ?? $qtyToReceive));
                            $unitPrice = floatval($itemData['unit_price'] ?? 0);
                            $resolvedArtNo = $this->resolveReceiptItemArtNo($jobCardForArtResolution, $itemData);
                            ProductionReceiptItem::create([
                                'production_receipt_id' => $receipt->id,
                                'item_id' => $itemData['item_id'] ?? null,
                                'item_code' => $itemData['item_code'] ?? '',
                                'item_name' => $itemData['item_name'] ?? '',
                                'art_no' => $resolvedArtNo,
                                'size' => $itemData['size'] ?? null,
                                'color_id' => $itemData['color_id'] ?? null,
                                'description' => $itemData['description'] ?? '',
                                'size_variant' => $itemData['size_variant'] ?? '',
                                'unit_price' => $unitPrice,
                                'mrp' => floatval($itemData['mrp'] ?? 0), 
                                'total_value' => $qtyToReceive * $unitPrice,
                                'store_location_id' => $itemData['store_location_id'] ?? null,
                                'uom_id' => $itemData['uom_id'] ?? null,
                                'uom_code' => $itemData['uom_code'] ?? '',
                                'ordered_qty' => floatval($itemData['ordered_qty'] ?? 0),
                                'completed_qty' => $completedQty,
                                'qty_already_received' => $alreadyReceived,
                                'scan_qty' => floatval($itemData['scan_qty'] ?? 0),
                                'damage_qty' => floatval($itemData['damage_qty'] ?? 0),
                                'qty_to_receive' => $qtyToReceive,
                                'balance_qty' => $balanceQty,
                            ]);
                        }
                    }
                }

                $receipt->load('items');
                $newData = $receipt->toArray();
                if ($id) {
                    addLog('update', 'Production Receipt', 'production_receipts', $receipt->id, $oldData, $newData);
                }
                else {
                    addLog('create', 'Production Receipt', 'production_receipts', $receipt->id, null, $newData);
                }

                if ($newData['status'] == 'Posted') {
                    $this->createStockEntry($receipt, $request->store_location_id);
                    $this->updateActualConsumables($receipt);

                    if ($receipt->job_card_id) {
                        $jc = JobCardEntry::with('fabricDetails.quantities')->find($receipt->job_card_id);
                        if ($jc) {
                            $newJcStatus = $jc->isFullyConvertedToFg() ? 'Completed' : 'Inprogress';
                            $jc->status = $newJcStatus;
                            $jc->save();
                        }
                    }
                }
                else {
                    if (isset($oldData) && $oldData['status'] == 'Posted') {
                        $this->revertActualConsumables($receipt, $oldData);

                        if ($receipt->job_card_id) {
                            $jc = JobCardEntry::with('fabricDetails.quantities')->find($receipt->job_card_id);
                            if ($jc) {
                                $newJcStatus = $jc->isFullyConvertedToFg() ? 'Completed' : 'Inprogress';
                                $jc->status = $newJcStatus;
                                $jc->save();
                            }
                        }
                    }
                }

                $capacityWarning = null;
                if ($receipt->warehouse_id && $receipt->job_card_id) {
                    $jobCard = JobCardEntry::find($receipt->job_card_id);
                    if ($jobCard && $jobCard->brand_id) {
                        $capObj = \App\Models\WarehouseBrandCapacity::where('warehouse_id', $receipt->warehouse_id)->where('brand_id', $jobCard->brand_id)->where('status', 'Active')->first();
                        if ($capObj && $capObj->capacity_pcs > 0) {
                            $currentStock = (float) StockEntryItem::where('brand_id', $jobCard->brand_id)
                                ->where(function($q) use ($receipt) {
                                    $q->where('warehouse_id', $receipt->warehouse_id)
                                      ->orWhereHas('stockEntry', function($se) use ($receipt) {
                                          $se->where('warehouse_id', $receipt->warehouse_id);
                                      });
                                })
                                ->sum(DB::raw('qty_in - qty_out'));

                            $utilPct = round(($currentStock / $capObj->capacity_pcs) * 100, 1);
                            if ($utilPct > 100) {
                                $whName = $receipt->warehouse?->warehouse_name ?? 'Warehouse';
                                $brandName = $jobCard->brand?->brand_name ?? 'Brand';
                                $capacityWarning = "Notice: {$whName} capacity for {$brandName} is currently at {$utilPct}% ({$currentStock} / {$capObj->capacity_pcs} pcs).";
                            }
                        }
                    }
                }

                DB::commit();
                $redirect = redirect('production_receipts')->with('success', 'Production receipt saved successfully.');
                if (!empty($capacityWarningMsg)) {
                    $redirect->with('warning', $capacityWarningMsg);
                } elseif (!empty($capacityWarning)) {
                    $redirect->with('warning', $capacityWarning);
                }
                return $redirect;
            }
            catch (\Exception $e) {
                DB::rollBack();
                return back()->with('error', 'Error: ' . $e->getMessage())->withInput();
            }
        }

        $warehouses = \App\Models\Warehouse::where('status', 'Active')->orderBy('warehouse_name')->get();

        return view('production_receipts.add', compact('receipt', 'jobCards', 'storeTypes', 'storeLocations', 'employees', 'warehouses', 'receiptsSummary'));
    }

    private function resolveReceiptItemArtNo($jobCard, array $itemData): ?string
    {
        $existingArtNo = trim((string) ($itemData['art_no'] ?? ''));
        if ($existingArtNo !== '') {
            return $existingArtNo;
        }

        if (!$jobCard) {
            return null;
        }

        $size = trim((string) ($itemData['size'] ?? ''));
        $sizeVariant = trim((string) ($itemData['size_variant'] ?? ''));
        $colorId = $itemData['color_id'] ?? null;
        $sleeveCode = null;

        if ($sizeVariant !== '') {
            $parts = array_map('trim', explode(' - ', $sizeVariant));
            if ($size === '' && isset($parts[0])) {
                $size = $parts[0];
            }
            if (isset($parts[1])) {
                $sleeveCode = strtoupper($parts[1]);
            }
        }

        $matches = collect();

        foreach ($jobCard->fabricDetails as $fabricDetail) {
            foreach ($fabricDetail->quantities as $quantity) {
                if ($size !== '' && trim((string) $quantity->size) !== $size) {
                    continue;
                }

                if (!is_null($colorId) && !is_null($quantity->color_id) && (string) $quantity->color_id !== (string) $colorId) {
                    continue;
                }

                if ($sleeveCode === 'F/S' && floatval($quantity->qty_fs) <= 0) {
                    continue;
                }

                if ($sleeveCode === 'H/S' && floatval($quantity->qty_hs) <= 0) {
                    continue;
                }

                $matches->push(trim((string) $fabricDetail->art_no));
            }
        }

        $matches = $matches->filter()->unique()->values();

        if ($matches->count() === 1) {
            return $matches->first();
        }

        if ($jobCard->fabricDetails->count() === 1) {
            return trim((string) $jobCard->fabricDetails->first()->art_no) ?: null;
        }

        return null;
    }

    private function resolveItemStyleId($jobCard, array $itemData): ?int
    {
        if ($jobCard && !empty($jobCard->style_id)) {
            return (int) $jobCard->style_id;
        }

        $artNo = trim((string) ($itemData['art_no'] ?? ''));
        $size = trim((string) ($itemData['size'] ?? ''));
        $sizeVariant = trim((string) ($itemData['size_variant'] ?? ''));

        $sleeveTypeShort = null;
        if (str_contains($sizeVariant, ' - F/S')) {
            $sleeveTypeShort = 'F/S';
        } elseif (str_contains($sizeVariant, ' - H/S')) {
            $sleeveTypeShort = 'H/S';
        }

        $resolvedStyleId = null;
        if ($artNo !== '') {
            $bm = \App\Models\BarcodeMaster::where('art_no', $artNo)
                ->when($size !== '', function ($q) use ($size) { $q->where('size', $size); })
                ->when($sleeveTypeShort, function ($q) use ($sleeveTypeShort) { $q->where('sleeve_type', $sleeveTypeShort); })
                ->whereNotNull('style_id')
                ->first();
            if ($bm && !empty($bm->style_id)) {
                $resolvedStyleId = (int) $bm->style_id;
            }

            if (!$resolvedStyleId) {
                $bm2 = \App\Models\BarcodeMaster::where('art_no', $artNo)
                    ->whereNotNull('style_id')
                    ->first();
                if ($bm2 && !empty($bm2->style_id)) {
                    $resolvedStyleId = (int) $bm2->style_id;
                }
            }
        }

        if (!$resolvedStyleId && $jobCard) {
            $fallbackBm = \App\Models\BarcodeMaster::where('job_card_entry_id', $jobCard->id)
                ->whereNotNull('style_id')
                ->first();
            if ($fallbackBm && !empty($fallbackBm->style_id)) {
                $resolvedStyleId = (int) $fallbackBm->style_id;
            } elseif ($jobCard->item && !empty($jobCard->item->style_id)) {
                $resolvedStyleId = (int) $jobCard->item->style_id;
            }
        }

        if (!$resolvedStyleId && !empty($itemData['item_id'])) {
            $it = \App\Models\Item::find($itemData['item_id']);
            if ($it && !empty($it->style_id)) {
                $resolvedStyleId = (int) $it->style_id;
            }
        }

        // Convert STRIPED (id 4 / STD) to CHECKED (id 3 / CKD)
        if ($resolvedStyleId == 4) {
            $resolvedStyleId = 3;
        }

        return $resolvedStyleId;
    }

    private function validateWarehouseBrandStyleCapacity($request, $receiptId = null): ?string
    {
        $warehouseId = $request->warehouse_id;
        $jobCardId = $request->job_card_id;
        $status = $request->status ?? 'Draft';

        if (!$warehouseId || !$jobCardId) {
            return null;
        }

        $jobCard = JobCardEntry::with(['brand', 'item', 'fabricDetails.quantities'])->find($jobCardId);
        if (!$jobCard || !$jobCard->brand_id) {
            return null;
        }

        $brandId = $jobCard->brand_id;
        $brandName = $jobCard->brand?->brand_name ?? 'this Brand';
        $warehouse = Warehouse::find($warehouseId);
        $whName = $warehouse ? $warehouse->warehouse_name : 'Selected Warehouse';

        // Group incoming scan quantities by style_id
        $styleIncoming = [];
        if ($request->has('items') && is_array($request->items)) {
            foreach ($request->items as $itemData) {
                $qty = floatval($itemData['scan_qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $resolvedArtNo = $this->resolveReceiptItemArtNo($jobCard, $itemData);
                if ($resolvedArtNo) {
                    $itemData['art_no'] = $resolvedArtNo;
                }

                $styleId = $this->resolveItemStyleId($jobCard, $itemData);
                $styleKey = $styleId ?: 0;

                if (!isset($styleIncoming[$styleKey])) {
                    $styleIncoming[$styleKey] = [
                        'style_id' => $styleId,
                        'qty' => 0
                    ];
                }
                $styleIncoming[$styleKey]['qty'] += $qty;
            }
        }

        if (empty($styleIncoming)) {
            return null;
        }

        foreach ($styleIncoming as $entry) {
            $sId = $entry['style_id'];
            $incomingQty = $entry['qty'];

            $styleName = 'General / All Styles';
            if ($sId) {
                $styleObj = Style::find($sId);
                $styleName = $styleObj ? $styleObj->style_name : "Style #{$sId}";
            }

            // Check configured capacity in warehouse_brand_capacities
            $capObj = WarehouseBrandCapacity::where('warehouse_id', $warehouseId)
                ->where('brand_id', $brandId)
                ->where('status', 'Active')
                ->when($sId, function ($q) use ($sId) {
                    $q->where(function ($sub) use ($sId) {
                        $sub->where('style_id', $sId)
                            ->orWhereNull('style_id');
                    });
                }, function ($q) {
                    $q->whereNull('style_id');
                })
                ->orderByRaw('style_id IS NOT NULL DESC')
                ->first();

            // Check 1: Existence of capacity configuration
            if (!$capObj || $capObj->capacity_pcs <= 0) {
                return "Warehouse {$whName} has no storage capacity configured for Brand: {$brandName} - Style: {$styleName}. Please configure this capacity in Master > Warehouse.";
            }

            // Check 2: Numerical capacity limit check on 'Posted'
            if ($status === 'Posted') {
                $capPcs = (float) $capObj->capacity_pcs;

                // Current stock for this brand & style in this warehouse
                $currentStockQuery = StockEntryItem::where('brand_id', $brandId)
                    ->when($sId, function ($q) use ($sId) {
                        $q->where('style_id', $sId);
                    })
                    ->where(function ($q) use ($warehouseId) {
                        $q->where('warehouse_id', $warehouseId)
                          ->orWhereHas('stockEntry', function ($se) use ($warehouseId) {
                              $se->where('warehouse_id', $warehouseId);
                          });
                    });

                // If updating an existing receipt, exclude items already in stock from this receipt
                if ($receiptId) {
                    $currentReceipt = ProductionReceipt::find($receiptId);
                    if ($currentReceipt && $currentReceipt->receipt_no) {
                        $currentStockQuery->whereDoesntHave('stockEntry', function ($se) use ($currentReceipt) {
                            $se->where('reference_document', $currentReceipt->receipt_no);
                        });
                    }
                }

                $currentStock = (float) $currentStockQuery->sum(DB::raw('qty_in - qty_out'));
                $availablePcs = max(0, $capPcs - $currentStock);

                if (($currentStock + $incomingQty) > $capPcs) {
                    $exceededBy = ($currentStock + $incomingQty) - $capPcs;
                    return "Capacity limit exceeded for {$brandName} - Style: {$styleName} in {$whName}! " .
                           "Configured Capacity: " . number_format($capPcs) . " Pcs, " .
                           "Current Stock: " . number_format($currentStock) . " Pcs, " .
                           "Available Capacity: " . number_format($availablePcs) . " Pcs, " .
                           "Incoming: " . number_format($incomingQty) . " Pcs (Exceeds by " . number_format($exceededBy) . " Pcs).";
                }
            }
        }

        return null;
    }

    private function createStockEntry($receipt, $storeLocationId)
    {
        $isCanvas = false;
        if ($receipt->jobCard && $receipt->jobCard->brand && in_array(strtoupper(trim($receipt->jobCard->brand->brand_name)), ['CANVAS ACCESSORIES', 'CANVAS ACCESSORIES (CAS)'])) {
            $isCanvas = true;
        }

        $stockEntry = StockEntry::where('reference_document', $receipt->receipt_no)->first();

        $entryType = $isCanvas ? 'Raw Material' : 'Finished Goods';

        if ($stockEntry) {
            $hasIssuedStock = StockEntryItem::where('stock_entry_id', $stockEntry->id)->where('qty_out', '>', 0)->exists();

            if ($hasIssuedStock) {
                throw new \Exception('Cannot update Stock Entry because some items have already been issued/sold from this stock.');
            }

            $stockEntry->update([
                'stock_date' => $receipt->receipt_date,
                'entry_type' => $entryType,
                'to_store_location_id' => $storeLocationId,
                'warehouse_id' => $receipt->warehouse_id ?? null,
                'store_type_id' => $receipt->store_type_id ?? null,
                'remarks' => $receipt->remarks,
                'price' => $receipt->items->sum('total_value'),
                'updated_by' => Auth::id(),
            ]);

            StockEntryItem::where('stock_entry_id', $stockEntry->id)->forceDelete();
        } else {
            $lastEntry = StockEntry::where('stock_entry_no', 'REGEXP', '^SE[0-9]+$')->orderByRaw('CAST(SUBSTRING(stock_entry_no, 3) AS UNSIGNED) DESC')->first();
            $nextNumber = $lastEntry ? (int)substr($lastEntry->stock_entry_no, 2) + 1 : 1;
            $stockEntryNo = 'SE' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);

            $stockEntry = StockEntry::create([
                'stock_entry_no' => $stockEntryNo,
                'stock_date' => $receipt->receipt_date,
                'entry_type' => $entryType,
                'to_store_location_id' => $storeLocationId,
                'warehouse_id' => $receipt->warehouse_id ?? null,
                'store_type_id' => $receipt->store_type_id ?? null,
                'remarks' => $receipt->remarks,
                'reference_document' => $receipt->receipt_no,
                'status' => 'Posted',
                'created_by' => Auth::id(),
                'price' => $receipt->items->sum('total_value'),
            ]);
        }

        $fitId = null;
        $brandId = null;
        if ($receipt->job_card_id) {
            $jobCard = JobCardEntry::find($receipt->job_card_id);
            if ($jobCard) {
                $fitId = $jobCard->fit_id;
                $brandId = $jobCard->brand_id;
            }
            if (!$brandId) {
                throw new \Exception('Brand is required in the Job Card to post the Production Receipt.');
            }
        }

        $receipt->load('items');
        foreach ($receipt->items as $item) {
            if ($item->qty_to_receive > 0) {
                $itemCode = $item->item_code;
                $sleeve = 'Full';
                if (str_contains($item->size_variant, ' - ')) {
                    $parts = explode(' - ', $item->size_variant);
                    $sleevePart = trim($parts[1]);
                    $sleeve = ($sleevePart == 'F/S') ? 'Full' : (($sleevePart == 'H/S') ? 'Half' : $sleevePart);
                }

                $sleeveTypeShort = ($sleeve == 'Full') ? 'F/S' : (($sleeve == 'Half') ? 'H/S' : $sleeve);
                $barcodeMaster = \App\Models\BarcodeMaster::where('art_no', $item->art_no)->where('size', $item->size)->where('sleeve_type', $sleeveTypeShort)->first();

                if ($barcodeMaster) {
                    $sku = $barcodeMaster->barcode_no;
                    $itemCode = str_replace('/', '', $barcodeMaster->item_code ?: $itemCode);
                    $barcodeMasterId = $barcodeMaster->id;
                } else {
                    $formattedSize = str_pad(trim((string)$item->size), 2, '0', STR_PAD_LEFT);
                    $sleeveCode = '00';
                    if (isset($sleevePart)) {
                        if ($sleevePart == 'F/S') $sleeveCode = '01';
                        elseif ($sleevePart == 'H/S') $sleeveCode = '02';
                    } else {
                        if ($sleeve == 'Full') $sleeveCode = '01';
                        elseif ($sleeve == 'Half') $sleeveCode = '02';
                    }

                    $hasAlpha = preg_match('/[a-zA-Z]/', $item->art_no);
                    $matchesExistingPattern = preg_match('/^([a-zA-Z]*)(\d+)(?:-(\d+))?$/', $item->art_no);
                    
                    if ($hasAlpha && !$matchesExistingPattern) {
                        $cleanedArtNo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $item->art_no));
                        $cleanSize = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $item->size));
                        $sku = 'BC' . $cleanedArtNo . $cleanSize . $sleeveCode;
                    } else {
                        preg_match('/([a-zA-Z]*)(\d+)(?:-(\d+))?/', $item->art_no, $matches);
                        $numericBase = $matches[2] ?? '';
                        $suffix = $matches[3] ?? '1';
                        $formattedSuffix = str_pad((string)(int)$suffix, 2, '0', STR_PAD_LEFT);
                        $sku = 'BC' . $numericBase . $formattedSuffix . $formattedSize . $sleeveCode;
                    }
                    $barcodeMasterId = null;
                }

                $styleId = null;
                if ($barcodeMaster && !empty($barcodeMaster->style_id)) {
                    $styleId = $barcodeMaster->style_id;
                } else {
                    $fallbackBm = \App\Models\BarcodeMaster::where('job_card_entry_id', $receipt->job_card_id)->whereNotNull('style_id')->first();
                    if ($fallbackBm) {
                        $styleId = $fallbackBm->style_id;
                    } else {
                        $fallbackBm2 = \App\Models\BarcodeMaster::where('art_no', $item->art_no)->whereNotNull('style_id')->first();
                        if ($fallbackBm2) {
                            $styleId = $fallbackBm2->style_id;
                        }
                    }
                }

                $itemModel = Item::with('fabricType')->find($item->item_id);
                if (!$styleId && $itemModel && !empty($itemModel->style_id)) {
                    $styleId = $itemModel->style_id;
                }
                if (!$isCanvas && $styleId && preg_match('/^([^-]+)-(FS|HS)$/i', trim((string) $itemCode), $codeMatch)) {
                    $styleObj = \App\Models\Style::find($styleId);
                    $brandObj = $brandId ? \App\Models\Brand::find($brandId) : null;
                    if ($styleObj && !empty($styleObj->code)) {
                        $bCode = ($brandObj && !empty($brandObj->code)) ? trim($brandObj->code) : $codeMatch[1];
                        $itemCode = strtoupper($bCode . '-' . trim($styleObj->code) . '-' . $codeMatch[2]);
                    }
                }

                $fabric = 'Polyester';
                if ($itemModel && $itemModel->fabricType) {
                    $fabric = $itemModel->fabricType->fabric_type;
                }

                $design = $itemModel ? $itemModel->design_art_no : $item->art_no;
                $mrp = $itemModel ? $itemModel->mrp : $item->unit_price;

                $colorName = '-';
                if ($item->color_id) {
                    $c = \App\Models\Color::find($item->color_id);
                    $colorName = $c ? $c->color_name : '-';
                }

                $qrData = [
                    'sku' => $sku,
                    'design' => $design,
                    'fabric' => $fabric,
                    'size' => $item->size,
                    'color' => $colorName,
                    'sleeve' => $sleeve,
                    'price' => number_format($mrp, 2),
                    'quantity' => number_format($item->qty_to_receive, 2)
                ];

                $rawMatId = null;
                $uomId = $item->uom_id;
                if ($isCanvas) {
                    $size = trim((string)($item->size ?? ''));
                    $targetName = trim((string)($item->item_name ?: $item->item_code));
                    $cleanBaseName = trim(preg_replace('/\b(36|38|40|42|44|46)\s*SIZE\b/i', '', $targetName));

                    $rawMat = null;
                    if ($targetName !== '') {
                        $rawMat = \App\Models\RawMaterial::where('store_category_id', 2)
                            ->where(function($q) use ($targetName, $item) {
                                $q->where('name', $targetName)
                                  ->orWhere('code', $targetName);
                                if (!empty($item->art_no)) {
                                    $q->orWhere('code', $item->art_no)
                                      ->orWhere('name', $item->art_no);
                                }
                            })->first();

                        if (!$rawMat && $cleanBaseName !== '' && $size !== '') {
                            $targetWithSize = $cleanBaseName . ' ' . $size . ' SIZE';
                            $rawMat = \App\Models\RawMaterial::where('store_category_id', 2)
                                ->where(function($q) use ($targetWithSize, $cleanBaseName, $size) {
                                    $q->where('name', $targetWithSize)
                                      ->orWhere('name', 'like', "%{$cleanBaseName}%{$size}%");
                                })->first();
                        }
                    }

                    if ($rawMat) {
                        $rawMatId = $rawMat->id;
                        $uomId = $rawMat->uom_id ?: $uomId;
                        $itemCode = $rawMat->name;
                    } else {
                        // Default to NOS (UOM ID 3) if not found
                        $nosUom = \App\Models\Uom::whereIn('uom_code', ['NOS', 'PCS', 'NO'])->first();
                        if ($nosUom) {
                            $uomId = $nosUom->id;
                        }
                    }
                }

                StockEntryItem::create([
                    'stock_entry_id' => $stockEntry->id,
                    'stock_type' => $isCanvas ? 'raw_material' : 'finished_goods',
                    'finished_item_code' => $itemCode,
                    'raw_material_id' => $rawMatId,
                    'item_id' => $isCanvas ? null : $item->item_id,
                    'art_no' => ($isCanvas && $rawMat && !empty($rawMat->code)) ? $rawMat->code : $item->art_no,
                    'size' => $item->size,
                    'color_id' => $item->color_id,
                    'store_category_id' => $isCanvas ? 2 : null,
                    'store_location_id' => $item->store_location_id ?: ($storeLocationId ?: ($receipt->store_location_id ?? null)),
                    'warehouse_id' => $receipt->warehouse_id ?? null,
                    'store_type_id' => $receipt->store_type_id ?? null,
                    'uom_id' => $uomId,
                    'qty_in' => $item->qty_to_receive,
                    'qty_out' => 0,
                    'price' => $item->unit_price,
                    'sku' => $sku,
                    'qrcode' => json_encode($qrData),
                    'sleeve_type' => $sleeve,
                    'fit_id' => $fitId,
                    'brand_id' => $brandId,
                    'style_id' => $styleId,
                    'barcode_master_id' => $barcodeMasterId ?? null,
                ]);
            }
        }

        return $stockEntry;
    }

    private function getFullyReceivedJobCardIds($excludeReceiptId = null)
    {
        $usedJobCardIds = ProductionReceipt::whereNotNull('job_card_id')
            ->when($excludeReceiptId, function ($q) use ($excludeReceiptId) {
                return $q->where('id', '!=', $excludeReceiptId);
            })
            ->pluck('job_card_id')
            ->unique()
            ->filter()
            ->toArray();

        if (empty($usedJobCardIds)) {
            return [];
        }

        $jobCards = JobCardEntry::with(['fabricDetails'])->whereIn('id', $usedJobCardIds)->get();
        $fullyReceivedIds = [];

        foreach ($jobCards as $jc) {
            // 1. Check Base Portion
            $baseOrdered = max(0, floatval($jc->grand_total_qty) - floatval($jc->additional_qty ?? 0));
            if ($baseOrdered <= 0) {
                $baseFabrics = $jc->fabricDetails->where('is_additional', 0);
                if ($baseFabrics->isNotEmpty() && $baseFabrics->first()->quantities) {
                    $baseOrdered = $baseFabrics->first()->quantities->sum('total_qty');
                }
            }
            if ($baseOrdered <= 0) {
                $baseOrdered = ($jc->total_qty_fs ?? 0) + ($jc->total_qty_hs ?? 0);
            }
            if ($baseOrdered <= 0) {
                $baseOrdered = floatval($jc->grand_total_qty ?? 0);
            }

            $baseReceived = \DB::table('production_receipt_items as pri')
                ->join('production_receipts as pr', 'pri.production_receipt_id', '=', 'pr.id')
                ->where('pr.job_card_id', $jc->id)
                ->where(function ($q) {
                    $q->where('pr.is_additional', 0)
                      ->orWhereNull('pr.is_additional')
                      ->orWhereNull('pr.job_card_fabric_detail_id');
                })
                ->when($excludeReceiptId, function ($q) use ($excludeReceiptId) {
                    return $q->where('pr.id', '!=', $excludeReceiptId);
                })
                ->sum('pri.qty_to_receive');

            $isBaseFullyReceived = ($baseOrdered <= 0 || $baseReceived >= ($baseOrdered - 0.001));

            // 2. Check Additional Batches
            $additionalBatches = $jc->fabricDetails->where('is_additional', 1)->groupBy(function ($item) {
                return $item->additional_batch_no ?? ($item->created_at ? $item->created_at->format('Y-m-d H:i') : $item->id);
            });

            $allBatchesFullyReceived = true;
            foreach ($additionalBatches as $batchGroup) {
                $firstFab = $batchGroup->first();
                $bOrdered = ($firstFab && $firstFab->quantities) ? $firstFab->quantities->sum('total_qty') : 0;
                if ($bOrdered <= 0) {
                    $bOrdered = $batchGroup->sum('total_qty');
                }
                $bIds = $batchGroup->pluck('id')->toArray();
                $bReceived = \DB::table('production_receipt_items as pri')
                    ->join('production_receipts as pr', 'pri.production_receipt_id', '=', 'pr.id')
                    ->where('pr.job_card_id', $jc->id)
                    ->where('pr.is_additional', 1)
                    ->whereIn('pr.job_card_fabric_detail_id', $bIds)
                    ->when($excludeReceiptId, function ($q) use ($excludeReceiptId) {
                        return $q->where('pr.id', '!=', $excludeReceiptId);
                    })
                    ->sum('pri.qty_to_receive');

                if ($bOrdered > 0 && $bReceived < ($bOrdered - 0.001)) {
                    $allBatchesFullyReceived = false;
                    break;
                }
            }

            if ($isBaseFullyReceived && $allBatchesFullyReceived) {
                $fullyReceivedIds[] = $jc->id;
            }
        }

        return $fullyReceivedIds;
    }

    public function getJobCardDetails(Request $request, $id)
    {
        $jobCard = JobCardEntry::with([
            'serviceProvider',
            'brand',
            'style',
            'purchaseOrder.supplier',
            'purchaseOrder.items.style',
            'item',
            'item.uom',
            'item.brand',
            'item.style',
            'fabricDetails',
            'sleeveMeters',
            'cuttingSizeRatios',
            'processGroup'
        ])->find($id);

        if (!$jobCard) {
            return response()->json(['success' => false, 'message' => 'Job Card not found'], 404);
        }

        $issueItemsCount = \App\Models\JobCardIssueItem::where('job_card_entry_id', $jobCard->id)->count();
        if ($issueItemsCount == 0 || !$this->isJobCardFullyIssued($jobCard)) {
            return response()->json([
                'success' => false,
                'message' => 'The selected Job Card has not been fully issued yet (Fabric, Accessories, and Dhoti if applicable). Please issue all items before creating a Production Receipt.'
            ]);
        }

        $getStoreCategoryIdForArtNo = function ($artNo) {
            $normalizedArtNo = trim($artNo ?? '');
            if ($normalizedArtNo === '') {
                return null;
            }

            $stockItem = StockEntryItem::where('art_no', $normalizedArtNo)->orderByDesc('id')->first();
            if ($stockItem && $stockItem->store_category_id) {
                return $stockItem->store_category_id;
            }

            $row = \DB::table('grn_entry_items')->join('purchase_invoice_items', 'grn_entry_items.purchase_invoice_item_id', '=', 'purchase_invoice_items.id')->join('raw_materials', 'purchase_invoice_items.raw_material_id', '=', 'raw_materials.id')->where('grn_entry_items.art_no', $normalizedArtNo)->orderByDesc('grn_entry_items.id')->select('raw_materials.store_category_id')->first();

            if ($row && $row->store_category_id) {
                return $row->store_category_id;
            }

            $rawMaterial = \App\Models\RawMaterial::where('code', $normalizedArtNo)->orWhere('name', $normalizedArtNo)->first();
            if ($rawMaterial) {
                return $rawMaterial->store_category_id;
            }

            return null;
        };


        $fabricDetailId = $request->input('job_card_fabric_detail_id');
        $isAdditional = $request->input('is_additional');

        $isCanvas = false;
        if ($jobCard->brand && in_array(strtoupper(trim($jobCard->brand->brand_name)), ['CANVAS ACCESSORIES', 'CANVAS ACCESSORIES (CAS)'])) {
            $isCanvas = true;
        }

        $allMaterials = $jobCard->fabricDetails->values();
        if ($fabricDetailId) {
            $targetFabric = $jobCard->fabricDetails->firstWhere('id', $fabricDetailId);
            if ($targetFabric && !empty($targetFabric->additional_batch_no)) {
                $allMaterials = $jobCard->fabricDetails->where('additional_batch_no', $targetFabric->additional_batch_no)->values();
            } else {
                $allMaterials = $allMaterials->where('id', $fabricDetailId)->values();
            }
        } elseif ($isAdditional !== null && $isAdditional == '0') {
            $allMaterials = $allMaterials->where('is_additional', '!=', 1)->values();
        }

        $fabricDetails = $allMaterials->filter(function ($fd) use ($getStoreCategoryIdForArtNo, $isCanvas) {
            $cat = $getStoreCategoryIdForArtNo($fd->art_no);
            $hasMatrix = \App\Models\JobCardMatrixQuantity::where('job_card_fabric_detail_id', $fd->id)->exists();
            return $isCanvas || $cat === null || (int)$cat === 1 || $hasMatrix;
        })->values();
        
        $articlePrices = [];
        foreach ($allMaterials as $fabricDetail) {
            $artNo = trim($fabricDetail->art_no);
            $avgPrice = 0;

            $stockItems = \DB::table('stock_entry_items')->where('art_no', $artNo)->whereNull('deleted_at')->whereRaw('(qty_in - qty_out) > 0')->select('price', \DB::raw('(qty_in - qty_out) as available_qty'))->get();

            if ($stockItems->count() == 0) {
                $stockItems = \DB::table('stock_entry_items')->where('art_no', $artNo)->whereNull('deleted_at')->where('qty_in', '>', 0)->select('price', \DB::raw('qty_in as available_qty'))->get();
            }

            if ($stockItems->count() == 0) {
                $rawMaterial = \App\Models\RawMaterial::where('name', $artNo)->orWhere('code', $artNo)->first();
                if ($rawMaterial) {
                    $stockItems = \DB::table('stock_entry_items')->where('raw_material_id', $rawMaterial->id)->whereNull('deleted_at')->whereRaw('(qty_in - qty_out) > 0')->select('price', \DB::raw('(qty_in - qty_out) as available_qty'))->get();
                }
            }

            if ($stockItems->count() == 0 && isset($rawMaterial)) {
                $stockItems = \DB::table('stock_entry_items')->where('raw_material_id', $rawMaterial->id)->whereNull('deleted_at')->where('qty_in', '>', 0)->select('price', \DB::raw('qty_in as available_qty'))->get();
            }

            if ($stockItems->count() > 0) {
                $totalVal = 0;
                $totalQty = 0;
                foreach ($stockItems as $si) {
                    $totalVal += ($si->available_qty * $si->price);
                    $totalQty += $si->available_qty;
                }
                if ($totalQty > 0) {
                    $avgPrice = $totalVal / $totalQty;
                }
            }

            if ($avgPrice <= 0) {
                $latestGrnItem = \DB::table('grn_entry_items')->where('art_no', $artNo)->orderBy('id', 'desc')->first();
                if ($latestGrnItem) {
                    $avgPrice = $latestGrnItem->rate;
                }
            }

            if ($avgPrice <= 0) {
                $rawMaterial = \App\Models\RawMaterial::where('name', $artNo)->orWhere('code', $artNo)->first();
                if ($rawMaterial) {
                    $avgPrice = $rawMaterial->purchase_price ?: $rawMaterial->latest_price ?: 0;
                }
            }
            $articlePrices[$fabricDetail->id] = $avgPrice;
        }

        $excludeReceiptId = $request->input('exclude_receipt_id');
        $existingReceiptIds = ProductionReceipt::where('job_card_id', $id)
            ->when($fabricDetailId, function ($q) use ($fabricDetailId, $jobCard) {
                $targetFabric = $jobCard->fabricDetails->firstWhere('id', $fabricDetailId);
                if ($targetFabric && !empty($targetFabric->additional_batch_no)) {
                    $batchFabricIds = $jobCard->fabricDetails->where('additional_batch_no', $targetFabric->additional_batch_no)->pluck('id');
                    return $q->whereIn('job_card_fabric_detail_id', $batchFabricIds);
                }
                return $q->where('job_card_fabric_detail_id', $fabricDetailId);
            })
            ->when(!$fabricDetailId && $isAdditional !== null && $isAdditional == '0', function ($q) {
                return $q->where(function($sub) {
                    $sub->whereNull('is_additional')->orWhere('is_additional', 0);
                });
            })
            ->when($excludeReceiptId, function ($q) use ($excludeReceiptId) {
                return $q->where('id', '!=', $excludeReceiptId);
            })->pluck('id');
        
        $existingReceiptsItems = ProductionReceiptItem::whereIn('production_receipt_id', $existingReceiptIds)
            ->get()
            ->groupBy(function ($item) {
            return ($item->item_id ?? '0') . '|' . trim($item->art_no ?? '') . '|' . ($item->size_variant ?? '') . '|' . ($item->color_id ?? $item->color ?? '');
        })->map(function ($group) {
            return $group->sum('qty_to_receive');
        });

        $allPOItems = $jobCard->purchaseOrder?->items;
        if (!$allPOItems) {
            $firstArtNo = $fabricDetails->first()?->art_no;
            if ($firstArtNo) {
                $grnItem = \App\Models\GrnEntryItem::where('art_no', $firstArtNo)->whereHas('purchaseInvoiceItem.purchaseOrderItem')->first();
                $allPOItems = $grnItem?->purchaseInvoiceItem?->purchaseOrderItem?->purchaseOrder?->items ?? null;
            }
        }
        
        $fallbackStyleCode = '';
        $fallbackStyleName = '';
        if ($allPOItems) {
            $fabricPoItem = $allPOItems->where('store_category_id', 1)->whereNotNull('style_id')->first() ?: $allPOItems->whereNotNull('style_id')->first();
            $fallbackStyleCode = $fabricPoItem && $fabricPoItem->style ? $fabricPoItem->style->code : '';
            $fallbackStyleName = $fabricPoItem && $fabricPoItem->style ? $fabricPoItem->style->style_name : '';
        }

        $items = [];
        $tempGrouped = [];
        $serviceName = $jobCard->processGroup ? $jobCard->processGroup->name : 'Production Service';
        $artColorMap = [];

        foreach ($fabricDetails as $fabDetail) {
            $normalizedArtNo = trim($fabDetail->art_no ?? '');
            if ($normalizedArtNo === '' || isset($artColorMap[$normalizedArtNo])) {
                continue;
            }

            $grnColor = DB::table('grn_entry_items')
                ->leftJoin('colors', 'grn_entry_items.color_id', '=', 'colors.id')
                ->where('grn_entry_items.art_no', $normalizedArtNo)
                ->whereNotNull('grn_entry_items.color_id')
                ->orderByDesc('grn_entry_items.id')
                ->select('grn_entry_items.color_id', 'colors.color_name')
                ->first();

            if (!$grnColor) {
                $grnColor = DB::table('grn_entry_items')
                    ->join('purchase_invoice_items', 'grn_entry_items.purchase_invoice_item_id', '=', 'purchase_invoice_items.id')
                    ->join('purchase_order_items', 'purchase_invoice_items.purchase_order_item_id', '=', 'purchase_order_items.id')
                    ->leftJoin('colors', 'purchase_order_items.color_id', '=', 'colors.id')
                    ->where('grn_entry_items.art_no', $normalizedArtNo)
                    ->whereNotNull('purchase_order_items.color_id')
                    ->orderByDesc('grn_entry_items.id')
                    ->select('purchase_order_items.color_id', 'colors.color_name')
                    ->first();
            }
 
            if ($grnColor) {
                $artColorMap[$normalizedArtNo] = [
                    'color_id' => $grnColor->color_id,
                    'color' => $grnColor->color_name,
                ];
            }
        }

        $calculateItemUnitPrice = function ($artNo, $size, $sleeve) use ($allMaterials, $articlePrices, $getStoreCategoryIdForArtNo, $jobCard, $isCanvas) {
            $totalCost = 0;
            $consumptionDetails = [];
            $normalizedArtNo = trim($artNo ?? '');

            foreach ($allMaterials as $fd) {
                $fdCategoryId = $getStoreCategoryIdForArtNo($fd->art_no);
                
                if ($isCanvas) {
                    if ($normalizedArtNo !== '' && trim($fd->art_no ?? '') !== $normalizedArtNo) {
                        continue;
                    }
                } else {
                    if (($fdCategoryId === null || (int)$fdCategoryId === 1) && $normalizedArtNo !== '' && trim($fd->art_no ?? '') !== $normalizedArtNo) {
                        continue;
                    }
                }
                $rate = 0;
                $avgPrice = $articlePrices[$fd->id] ?? 0;

                $consumption = \App\Models\JobCardFabricConsumption::where('job_card_fabric_detail_id', $fd->id)->where('size', $size)->first();
                $formula = '';
                $source = 'Manual Entry';
                $layMarks = $fd->layMarks; 
                $marksForThisSize = [];
                $consInMarks = [];

                if ($layMarks && $layMarks->count() > 0) {
                    foreach ($layMarks as $lm) {
                        $lmSizes = is_array($lm->sizes) ? $lm->sizes : json_decode($lm->sizes, true);
                        $lmSleeve = ($lm->sleeve_type == 'H/S') ? 'H/S' : 'F/S';
                        
                        if ($lmSizes && in_array($size, $lmSizes) && $lmSleeve == $sleeve) {
                            $n = count($lmSizes);
                            if ($n > 0) {
                                $ci = floatval($lm->lay_mark_meter) / $n;
                                $marksForThisSize[] = $lm->lay_mark_meter . "m/" . $n;
                                $consInMarks[] = $ci;
                            }
                        }
                    }
                }

                if (!empty($consInMarks)) {
                    $rate = array_sum($consInMarks) / count($consInMarks);
                    $formula = (count($consInMarks) > 1) ? "(" . implode(" + ", $marksForThisSize) . ") / " . count($consInMarks) : $marksForThisSize[0];
                    $source = "Lay Marks";
                } elseif ($consumption && (($sleeve == 'F/S' && $consumption->fs_cons > 0) || ($sleeve == 'H/S' && $consumption->hs_cons > 0))) {
                    $rate = ($sleeve == 'F/S') ? $consumption->fs_cons : $consumption->hs_cons;
                    $formula = $rate . "m";
                }
                elseif ($fd->fs_qty > 0 || $fd->hs_qty > 0) {
                    $rate = ($sleeve == 'F/S') ? $fd->fs_qty : $fd->hs_qty;
                }
                else {
                    $globalSleeve = $jobCard->sleeveMeters->where('sleeve_type', ($sleeve == 'F/S' ? 'Full Sleeve' : 'Half Sleeve'))->first();
                    $rate = $globalSleeve ? $globalSleeve->meter : 0;
                }

                $rawMaterial = null;
                $stockItem = \DB::table('stock_entry_items')->where('art_no', $fd->art_no)->select('raw_material_id')->first();

                if ($stockItem) {
                    $rawMaterial = \App\Models\RawMaterial::with(['storeCategory', 'uom'])->find($stockItem->raw_material_id);
                }
                else {
                    $rawMaterial = \App\Models\RawMaterial::with(['storeCategory', 'uom'])->where('code', $fd->art_no)->orWhere('name', $fd->art_no)->first();
                }

                $materialName = '';
                if ($rawMaterial) {
                    $materialName = ($rawMaterial->storeCategory ? $rawMaterial->storeCategory->category_name . ' - ' : '') . $rawMaterial->name;
                }
                else {
                    $materialName = $fd->art_no;
                }
                $uomName = $rawMaterial && $rawMaterial->uom ? $rawMaterial->uom->uom_code : 'MTR';

                $cost = ($rate * $avgPrice);
                $totalCost += $cost;
                $consumptionDetails[] = [
                    'art_no' => $fd->art_no,
                    'material_name' => $materialName,
                    'uom' => $uomName,
                    'rate' => floatval($rate),
                    'price' => floatval($avgPrice),
                    'total_cost' => floatval($cost),
                    'formula' => $formula,
                    'source' => $source
                ];
            }

            return [
            'total_cost' => $totalCost,
            'consumption_details' => $consumptionDetails
            ];
        };
        $missingPriceArtNos = [];
        
        $processQty = function ($artNo, $sleeve, $size, $qty, $color = null, $colorId = null, $fgArtNo = null) use (&$tempGrouped, $jobCard, $serviceName, $calculateItemUnitPrice, $fallbackStyleCode, $fallbackStyleName, $artColorMap, $isCanvas, &$missingPriceArtNos) {
            if ($qty > 0) {
                if (!empty($fgArtNo)) {
                    $rawFg = trim((string)$fgArtNo);
                    if (str_starts_with($rawFg, '{') || str_starts_with($rawFg, '[')) {
                        $decoded = json_decode($rawFg, true);
                        if (is_array($decoded)) {
                            $fgArtNo = $decoded[$size] ?? ($decoded[(string)$size] ?? reset($decoded));
                        }
                    }
                }

                $sizeVariant = $sleeve ? $size . ' - ' . $sleeve : $size;
                $itemKey = $jobCard->item_id ?? '0';
                $normalizedArtNo = trim($artNo ?? '');
                $displayArtNo = !empty($fgArtNo) ? trim($fgArtNo) : $normalizedArtNo;
                $resolvedColorId = $artColorMap[$normalizedArtNo]['color_id'] ?? $colorId;
                $resolvedColor = $artColorMap[$normalizedArtNo]['color'] ?? $color;
                $key = $itemKey . '|' . $displayArtNo . '|' . $sizeVariant . '|' . ($resolvedColorId ?? $resolvedColor ?? '');

                if (!isset($tempGrouped[$key])) {
                    $pricing = $calculateItemUnitPrice($normalizedArtNo, $size, $sleeve);   
                    $brandCode = $jobCard->brand ? $jobCard->brand->code : '';
                    $brandName = $jobCard->brand ? $jobCard->brand->brand_name : '';
                    $stockStyle = \DB::table('stock_entry_items')
                        ->join('styles', 'stock_entry_items.style_id', '=', 'styles.id')
                        ->where('stock_entry_items.art_no', $normalizedArtNo)
                        ->select(
                            'styles.code as style_code',
                            'styles.style_name'
                        )
                        ->first();
                    $barcodeMaster = \App\Models\BarcodeMaster::where('job_card_entry_id', $jobCard->id)
                        ->where('size', $size)
                        ->where('sleeve_type', $sleeve)
                        ->first();
                    if (!$barcodeMaster) {
                        $barcodeMaster = \App\Models\BarcodeMaster::where('job_card_entry_id', $jobCard->id)
                            ->where('sleeve_type', $sleeve)
                            ->first();
                    }
                    if (!$barcodeMaster && !empty($normalizedArtNo)) {
                        $barcodeMaster = \App\Models\BarcodeMaster::where('art_no', $normalizedArtNo)
                            ->where('size', $size)
                            ->where('sleeve_type', $sleeve)
                            ->first();
                    }
                    if (!$barcodeMaster && !empty($normalizedArtNo)) {
                        $barcodeMaster = \App\Models\BarcodeMaster::where('art_no', $normalizedArtNo)
                            ->where('sleeve_type', $sleeve)
                            ->first();
                    }

                    $sleeveCode = str_replace('/', '', $sleeve);

                    if ($jobCard->style) {
                        $styleId = $jobCard->style->id;
                        $styleCode = $jobCard->style->code;
                        $styleName = $jobCard->style->style_name;
                        $fallbackCode = implode('-', array_filter([trim($brandCode), trim($styleCode), $sleeveCode], function($v) { return $v !== ''; }));
                        $itemCode = str_replace('/', '', $fallbackCode);
                        $itemName = trim($brandName . ' ' . $styleName . ($sleeve ? ' ' . $sleeve : ''));
                    } else {
                        $styleCode = $fallbackStyleCode;
                        $styleName = $fallbackStyleName;
                        
                        if (!$styleCode && isset($stockStyle) && $stockStyle) {
                            $styleCode = $stockStyle->style_code;
                            $styleName = $stockStyle->style_name;
                        }

                        $styleId = ($barcodeMaster && $barcodeMaster->style_id) ? $barcodeMaster->style_id : null;
                        if (!$styleId) {
                            $anyBm = \App\Models\BarcodeMaster::where('job_card_entry_id', $jobCard->id)->whereNotNull('style_id')->first();
                            if ($anyBm) {
                                $styleId = $anyBm->style_id;
                            } elseif (!empty($normalizedArtNo)) {
                                $anyBm = \App\Models\BarcodeMaster::where('art_no', $normalizedArtNo)->whereNotNull('style_id')->first();
                                if ($anyBm) {
                                    $styleId = $anyBm->style_id;
                                }
                            }
                        }

                        if ($styleId) {
                            if ($styleId == 4) {
                                $styleId = 3;
                            }
                            $style = \App\Models\Style::find($styleId);
                            if ($style && (strtoupper(trim($style->code ?? '')) === 'STD' || stripos($style->style_name ?? '', 'STRIPED') !== false)) {
                                $checkedStyle = \App\Models\Style::where('code', 'CKD')->orWhere('style_name', 'CHECKED')->first();
                                if ($checkedStyle) {
                                    $style = $checkedStyle;
                                    $styleId = $checkedStyle->id;
                                }
                            }
                            if ($style) {
                                $styleCode = $style->code;
                                $styleName = $style->style_name;
                            }
                        }
                        $fallbackCode = implode('-', array_filter([trim($brandCode), trim($styleCode), $sleeveCode], function($v) { return $v !== ''; }));
                        $useBmCode = $barcodeMaster && $barcodeMaster->item_code && ($barcodeMaster->style_id || empty($styleCode));
                        $itemCode = str_replace('/', '', $useBmCode ? $barcodeMaster->item_code : $fallbackCode);
                        $itemName = ($useBmCode && $barcodeMaster->item_name) ? $barcodeMaster->item_name : null;
                        if (!$itemName && isset($anyBm) && $anyBm && !empty($anyBm->item_name)) {
                            $baseName = trim(preg_replace('/\b(F\/S|H\/S|Full|Half)\b/i', '', $anyBm->item_name));
                            $itemName = trim($baseName . ($sleeve ? ' ' . $sleeve : ''));
                        }
                        if (!$itemName) {
                            $itemName = trim($brandName . ' ' . $styleName . ($sleeve ? ' ' . $sleeve : ''));
                        }

                        if (!empty($fgArtNo) && empty($styleName)) {
                            $styleCode = trim($fgArtNo);
                            $styleName = trim($fgArtNo);
                            $itemCode = str_replace('/', '', trim($fgArtNo));
                            $itemName = $brandName ? ($brandName . ' ' . trim($fgArtNo) . ($sleeve ? ' ' . $sleeve : '')) : trim($fgArtNo);
                        }
                    }

                    if ($isCanvas) {
                        $cleanBaseName = trim(preg_replace('/\b(36|38|40|42|44|46)\s*SIZE\b/i', '', $displayArtNo));

                        $matchedRm = null;
                        if (!empty($displayArtNo)) {
                            $matchedRm = \App\Models\RawMaterial::where('store_category_id', 2)
                                ->where(function($q) use ($displayArtNo) {
                                    $q->where('name', $displayArtNo)
                                      ->orWhere('code', $displayArtNo);
                                })->first();

                            if (!$matchedRm && $cleanBaseName !== '' && !empty($size)) {
                                $targetWithSize = $cleanBaseName . ' ' . $size . ' SIZE';
                                $matchedRm = \App\Models\RawMaterial::where('store_category_id', 2)
                                    ->where(function($q) use ($targetWithSize, $cleanBaseName, $size) {
                                        $q->where('name', $targetWithSize)
                                          ->orWhere('name', 'like', "%{$cleanBaseName}%{$size}%");
                                    })->first();
                            }
                        }

                        $itemCode = $matchedRm ? $matchedRm->name : (!empty($size) && $cleanBaseName !== '' ? ($cleanBaseName . ' ' . $size . ' SIZE') : $displayArtNo);
                        $itemName = $matchedRm ? $matchedRm->name : (!empty($size) && $cleanBaseName !== '' ? ($cleanBaseName . ' ' . $size . ' SIZE') : $displayArtNo);
                    }

                    if ($jobCard->style && !$isCanvas) {
                        $itemPrice = \App\Models\ItemPrice::where('status', 'Active')
                            ->where('finished_item_code', $itemCode)
                            ->where(function($q) use ($normalizedArtNo, $fgArtNo, $displayArtNo) {
                                $q->where('art_no', $normalizedArtNo)
                                  ->orWhere('art_no', $displayArtNo)
                                  ->orWhereNull('art_no')
                                  ->orWhere('art_no', '');
                                if (!empty($fgArtNo)) {
                                    $q->orWhere('art_no', trim($fgArtNo));
                                }
                            })
                            ->where(function($q) use ($size) {
                                $q->where('size', $size)->orWhereNull('size')->orWhere('size', '');
                            })
                            ->whereDate('effective_from', '<=', now())
                            ->orderByRaw('CASE WHEN art_no IS NOT NULL AND art_no != "" THEN 0 ELSE 1 END ASC')
                            ->orderBy('effective_from', 'desc')
                            ->orderBy('id', 'desc')
                            ->first();
                    } else {
                        $itemPrice = \App\Models\ItemPrice::where('status', 'Active')
                            ->where(function($q) use ($itemCode, $normalizedArtNo, $fgArtNo, $displayArtNo) {
                                $q->where('finished_item_code', $itemCode)
                                  ->orWhere('art_no', $normalizedArtNo)
                                  ->orWhere('art_no', $displayArtNo);
                                if (!empty($fgArtNo)) {
                                    $q->orWhere('art_no', trim($fgArtNo))
                                      ->orWhere('finished_item_code', trim($fgArtNo));
                                }
                            })
                            ->where(function($q) use ($size) {
                                $q->where('size', $size)->orWhereNull('size')->orWhere('size', '');
                            })
                            ->whereDate('effective_from', '<=', now())
                            ->orderBy('effective_from', 'desc')
                            ->orderBy('id', 'desc')
                            ->first();
                    }

                    if (!$itemPrice) {
                        $missingPriceArtNos[$displayArtNo] = $displayArtNo;
                    }

                    $unitPrice = $itemPrice ? $itemPrice->unit_price : $pricing['total_cost'];
                    $mrp = $itemPrice ? $itemPrice->selling_price : $pricing['total_cost'];

                    if ($isCanvas && !$itemPrice) {
                        $issueItem = \App\Models\JobCardIssueItem::where('job_card_entry_id', $jobCard->id)
                            ->where(function($q) use ($normalizedArtNo, $displayArtNo) {
                                $q->whereHas('fabricDetail', function($fq) use ($normalizedArtNo, $displayArtNo) {
                                    $fq->where('art_no', $normalizedArtNo)->orWhere('fg_art_no', $displayArtNo);
                                })
                                ->orWhereHas('rawMaterial', function($rq) use ($normalizedArtNo, $displayArtNo) {
                                    $rq->where('code', $normalizedArtNo)->orWhere('name', $normalizedArtNo)
                                       ->orWhere('name', $displayArtNo)->orWhere('code', $displayArtNo);
                                });
                            })->first();
                        
                        if (!$issueItem) {
                            $issueItem = \App\Models\JobCardIssueItem::where('job_card_entry_id', $jobCard->id)->where('qty_used', '>', 0)->first();
                        }

                        if ($issueItem) {
                            $qtyPerPc = $issueItem->produced_qty > 0 ? ($issueItem->qty_used / $issueItem->produced_qty) : 0;
                            $calculatedCost = $qtyPerPc > 0 ? ($qtyPerPc * $issueItem->unit_price) : 0;
                            
                            $cost = $calculatedCost > 0 ? $calculatedCost : ($issueItem->cost_per_pc > 0 ? $issueItem->cost_per_pc : $issueItem->unit_price);
                            if ($cost > 0) {
                                $unitPrice = $cost;
                                $mrp = $cost;
                            }
                        }
                    }

                    if ($unitPrice > 0) {
                        unset($missingPriceArtNos[$displayArtNo]);
                    }

                    $tempGrouped[$key] = [
                        'item_id' => $jobCard->item_id ?? null,
                        'item_code' => $isCanvas ? $itemName : ($jobCard->style ? $itemCode : ($barcodeMaster && $barcodeMaster->item_code ? str_replace('/', '', $barcodeMaster->item_code) : $itemCode)),
                        'service_name' => $serviceName,
                        'sleeve' => $sleeve,
                        'size' => $size,
                        'item_name' => $itemName,
                        'art_no' => $isCanvas ? '' : ($displayArtNo ?: null),
                        'description' => $isCanvas ? '' : trim($jobCard->style ? $itemName : ($barcodeMaster && $barcodeMaster->item_name ? $barcodeMaster->item_name : $itemName)),
                        'size_variant' => $sizeVariant,
                        'unit_price' => floatval($unitPrice),
                        'mrp' => floatval($mrp),
                        'uom_id' => $jobCard->item ? $jobCard->item->uom_id : null,
                        'uom_code' => 'PCS',
                        'ordered_qty' => 0,
                        'completed_qty' => 0,
                        'color' => $resolvedColor,
                        'color_id' => $resolvedColorId,
                        'consumption_details' => $pricing['consumption_details'],
                    ];
                }
                $tempGrouped[$key]['ordered_qty'] += $qty;
                $tempGrouped[$key]['completed_qty'] += $qty;
            }
        };

        foreach ($fabricDetails as $fabDetail) {
            $matrixQtys = \App\Models\JobCardMatrixQuantity::with('colorRel')->where('job_card_fabric_detail_id', $fabDetail->id)->get();
            foreach ($matrixQtys as $mq) {
                $colorToUse = $mq->color ?: ($mq->colorRel ? $mq->colorRel->color_name : null);
                if ($isCanvas) {
                    $qty = ($mq->qty_fs > 0) ? $mq->qty_fs : $mq->qty_hs;
                    $szFgArtNo = $fabDetail->fg_art_no;
                    if ($szFgArtNo) {
                        $rawFg = trim((string)$szFgArtNo);
                        if (str_starts_with($rawFg, '{') || str_starts_with($rawFg, '[')) {
                            $decoded = json_decode($rawFg, true);
                            if (is_array($decoded)) {
                                $szFgArtNo = $decoded[$mq->size] ?? ($decoded[(string)$mq->size] ?? reset($decoded));
                            }
                        }

                        if ($szFgArtNo && !is_array($szFgArtNo)) {
                            if (preg_match('/\b\d+(\s*SIZE)?\b/i', $szFgArtNo)) {
                                $szFgArtNo = preg_replace_callback('/\b\d+(\s*SIZE)?\b/i', function($m) use ($mq) {
                                    return stripos($m[0], 'SIZE') !== false ? ($mq->size . ' SIZE') : $mq->size;
                                }, $szFgArtNo);
                            } else {
                                $szFgArtNo = trim($szFgArtNo . ' ' . $mq->size . ' SIZE');
                            }
                        }
                    }
                    $processQty($fabDetail->art_no, '', $mq->size, $qty, $colorToUse, $mq->color_id, $szFgArtNo);
                } else {
                    $processQty($fabDetail->art_no, 'F/S', $mq->size, $mq->qty_fs, $colorToUse, $mq->color_id, $fabDetail->fg_art_no);
                    $processQty($fabDetail->art_no, 'H/S', $mq->size, $mq->qty_hs, $colorToUse, $mq->color_id, $fabDetail->fg_art_no);
                }
            }
        }

        foreach ($tempGrouped as $key => $itemData) {
            $alreadyRec = $existingReceiptsItems->get($key) ?? 0;
            $balance = $itemData['completed_qty'] - $alreadyRec;

            $buildReceiptItemQuery = function() use ($excludeReceiptId, $itemData, $isCanvas) {
                $q = ProductionReceiptItem::where('production_receipt_id', $excludeReceiptId);
                if ($isCanvas) {
                    $q->where(function($sub) use ($itemData) {
                        $sub->where('size', $itemData['size'])
                            ->orWhere('size_variant', $itemData['size_variant'])
                            ->orWhere('item_name', $itemData['item_name'])
                            ->orWhere('item_code', $itemData['item_code']);
                    });
                } else {
                    $q->where('item_id', $itemData['item_id'])
                      ->where('size_variant', $itemData['size_variant'])
                      ->where('art_no', $itemData['art_no']);
                    if (!is_null($itemData['color_id'])) {
                        $q->where('color_id', $itemData['color_id']);
                    } else {
                        $q->whereNull('color_id');
                    }
                }
                return $q;
            };

            $hasExistingCurrentItem = $excludeReceiptId ? $buildReceiptItemQuery()->exists() : false;

            if ($balance > 0 || $hasExistingCurrentItem) {
                if ($excludeReceiptId) {
                    $existingCurrentItems = $buildReceiptItemQuery()->get();
                    if ($existingCurrentItems->isNotEmpty()) {
                        foreach ($existingCurrentItems as $idx => $currentReceiptItem) {
                            $rowItemData = $itemData;
                            $scanQty = floatval($currentReceiptItem->qty_to_receive ?: $currentReceiptItem->scan_qty);
                            $rowItemData['store_location_id'] = $currentReceiptItem->store_location_id;
                            $rowItemData['qty_already_received'] = $alreadyRec;
                            $rowItemData['scan_qty'] = $scanQty;
                            $rowItemData['damage_qty'] = 0;
                            $rowItemData['qty_to_receive'] = $scanQty;
                            $rowItemData['balance_qty'] = $balance;
                            $rowItemData['total_value'] = $scanQty * $itemData['unit_price'];
                            $rowItemData['is_split'] = ($idx > 0);
                            $items[] = $rowItemData;
                        }
                        continue;
                    }
                }

                $itemData['qty_already_received'] = $alreadyRec;
                $itemData['scan_qty'] = 0;
                $itemData['damage_qty'] = 0;
                $itemData['qty_to_receive'] = 0;
                $itemData['balance_qty'] = $balance;
                $itemData['total_value'] = 0;
                $itemData['is_split'] = false;

                $items[] = $itemData;
            }
        }

        if (!empty($missingPriceArtNos)) {
            $unissuedArtNos = [];
            $priceMissingArtNos = [];

            foreach ($missingPriceArtNos as $artNo) {
                $isIssued = \App\Models\JobCardIssueItem::where('job_card_entry_id', $jobCard->id)
                    ->where(function($q) use ($artNo) {
                        $q->whereHas('fabricDetail', function($fq) use ($artNo) {
                            $fq->where('art_no', $artNo)->orWhere('fg_art_no', $artNo);
                        })
                        ->orWhereHas('rawMaterial', function($rq) use ($artNo) {
                            $rq->where('code', $artNo)->orWhere('name', $artNo);
                        });
                    })
                    ->where('qty_used', '>', 0)
                    ->exists();

                if (!$isIssued && $isCanvas) {
                    $isIssued = \App\Models\JobCardIssueItem::where('job_card_entry_id', $jobCard->id)->where('qty_used', '>', 0)->exists();
                }

                if (!$isIssued) {
                    $unissuedArtNos[] = $artNo;
                } else {
                    $priceMissingArtNos[] = $artNo;
                }
            }

            $errorMessages = [];
            if (!empty($unissuedArtNos)) {
                $unissuedList = implode(', ', array_unique($unissuedArtNos));
                $errorMessages[] = "Art No: [{$unissuedList}] does not exist or has not been issued in Job Card Issue Item. Please go to Job Card Issue Item and issue this item first.";
            }
            if (!empty($priceMissingArtNos)) {
                $priceList = implode(', ', array_unique($priceMissingArtNos));
                $errorMessages[] = "Art No: [{$priceList}] does not exist in the Item Price Master. Please configure the Item Price before creating the Production Receipt.";
            }

            return response()->json([
                'success' => false,
                'message' => implode(' ', $errorMessages)
            ]);
        }

        $accessoriesStore = \App\Models\StoreType::where('store_type_name', 'ACCESSORIES')->first();
        $finishedGoodsStore = \App\Models\StoreType::where('store_type_name', 'FINISHED GOODS')->first();
        $preselectedStoreTypeId = $isCanvas ? ($accessoriesStore->id ?? 2) : ($finishedGoodsStore->id ?? 3);

        return response()->json([
            'success' => true,
            'data' => [
                'job_card_no' => $jobCard->job_card_no,
                'employee_id' => null,
                'purchase_order_id' => $jobCard->purchase_order_id,
                'po_number' => $jobCard->purchaseOrder ? $jobCard->purchaseOrder->po_number : '',
                'plant_id' => $jobCard->service_provider_id,
                'plant_name' => $jobCard->serviceProvider ? $jobCard->serviceProvider->name : '',
                'order_due_date' => $jobCard->delivery_date ? date('d-m-Y', strtotime($jobCard->delivery_date)) : (($jobCard->purchaseOrder && $jobCard->purchaseOrder->due_date) ? date('d-m-Y', strtotime($jobCard->purchaseOrder->due_date)) : ''),
                'job_card_date' => $jobCard->job_card_date ? date('d-m-Y', strtotime($jobCard->job_card_date)) : '',
                'doc_no' => $jobCard->job_card_no,
                'is_canvas' => $isCanvas,
                'store_type_id' => $preselectedStoreTypeId,
                'items' => $items,
            ]
        ]);
    }

    public function getWarehouseCapacity(Request $request)
    {
        $warehouseId = $request->get('warehouse_id');
        $jobCardId = $request->get('job_card_id');

        if (!$warehouseId || !$jobCardId) {
            return response()->json(['has_capacity' => false]);
        }

        $jobCard = JobCardEntry::with('brand')->find($jobCardId);
        if (!$jobCard || !$jobCard->brand_id) {
            return response()->json(['has_capacity' => false]);
        }

        $warehouse = Warehouse::find($warehouseId);
        $brand = $jobCard->brand;

        $isCanvas = false;
        if ($brand && (in_array(strtoupper(trim($brand->brand_name ?? '')), ['CANVAS ACCESSORIES', 'CANVAS ACCESSORIES (CAS)']) || stripos($brand->brand_name ?? '', 'CANVAS') !== false)) {
            $isCanvas = true;
        }

        $capSum = WarehouseBrandCapacity::where('warehouse_id', $warehouseId)->where('brand_id', $jobCard->brand_id)->where('status', 'Active')->sum('capacity_pcs');

        if ($capSum <= 0) {
            if ($isCanvas) {
                return response()->json([
                    'has_capacity' => true,
                    'warehouse_name' => $warehouse?->warehouse_name,
                    'brand_name' => $brand?->brand_name,
                    'capacity_pcs' => 0,
                    'current_stock' => 0,
                    'utilization_pct' => 0,
                    'is_over_capacity' => false,
                    'message' => "{$warehouse?->warehouse_name} (Accessories - Storage Unrestricted)"
                ]);
            }

            return response()->json([
                'has_capacity' => false,
                'warehouse_name' => $warehouse?->warehouse_name,
                'brand_name' => $brand?->brand_name,
                'message' => "{$warehouse?->warehouse_name} has NO storage capacity configured for {$brand?->brand_name}."
            ]);
        }

        $currentStock = (float) StockEntryItem::where('brand_id', $jobCard->brand_id)
            ->where(function($q) use ($warehouseId) {
                $q->where('warehouse_id', $warehouseId)
                  ->orWhereHas('stockEntry', function($se) use ($warehouseId) {
                      $se->where('warehouse_id', $warehouseId);
                  });
            })
            ->sum(DB::raw('qty_in - qty_out'));

        $utilPct = round(($currentStock / $capSum) * 100, 1);
        $isOverCapacity = $utilPct > 100;

        return response()->json([
            'has_capacity' => true,
            'warehouse_name' => $warehouse?->warehouse_name,
            'brand_name' => $brand?->brand_name,
            'capacity_pcs' => $capSum,
            'current_stock' => $currentStock,
            'utilization_pct' => $utilPct,
            'is_over_capacity' => $isOverCapacity,
            'message' => "{$warehouse?->warehouse_name} Capacity for {$brand?->brand_name}: {$currentStock} / {$capSum} Pcs ({$utilPct}%)"
        ]);
    }

    private function updateActualConsumables($receipt)
    {
        $receipt->load('items');
        $receipt->load('items');
        foreach ($receipt->items as $item) {
            $qty = $item->qty_to_receive;
            if ($qty <= 0)
                continue;

            $sleeveType = 'All';
            if (str_contains($item->size_variant, ' - F/S')) {
                $sleeveType = 'F/S';
            }
            elseif (str_contains($item->size_variant, ' - H/S')) {
                $sleeveType = 'H/S';
            }

            $consumables = \App\Models\ProductionStageConsumable::where('job_card_id', $receipt->job_card_id)
                ->where(function ($q) use ($sleeveType) {
                $q->where('sleeve_type', $sleeveType)->orWhere('sleeve_type', 'All');
            })
                ->get();

            foreach ($consumables as $con) {
                $con->actual_qty += ($qty * $con->quantity_per_unit);
                $con->save();
            }
        }
    }

    private function revertActualConsumables($receipt, $oldData)
    {
        if (!isset($oldData['items']))
            return;

        foreach ($oldData['items'] as $item) {
            $qty = $item['qty_to_receive'] ?? 0;
            if ($qty <= 0)
                continue;

            $sleeveType = 'All';
            if (isset($item['size_variant'])) {
                if (str_contains($item['size_variant'], ' - F/S')) {
                    $sleeveType = 'F/S';
                }
                elseif (str_contains($item['size_variant'], ' - H/S')) {
                    $sleeveType = 'H/S';
                }
            }

            $consumables = \App\Models\ProductionStageConsumable::where('job_card_id', $receipt->job_card_id)
                ->where(function ($q) use ($sleeveType) {
                $q->where('sleeve_type', $sleeveType)->orWhere('sleeve_type', 'All');
            })
                ->get();

            foreach ($consumables as $con) {
                $con->actual_qty = max(0, $con->actual_qty - ($qty * $con->quantity_per_unit));
                $con->save();
            }
        }
    }

    public function view($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view_details production-receipts')) {
            return unauthorizedRedirect();
        }

        $receipt = ProductionReceipt::with([
            'jobCard.brand',
            'jobCard.fabricDetails.quantities',
            'jobCard.season',
            'jobCard.serviceProvider',
            'storeType',
            'storeLocation',
            'warehouse',
            'employee',
            'items.uom',
            'items.storeLocation',
            'additionalBatch'
        ])->findOrFail($id);

        $receipt->load('items');
        foreach ($receipt->items as $item) {
            $item->resolved_art_no = $this->resolveReceiptItemArtNo($receipt->jobCard, $item->toArray());
        }

        $capacityWarning = null;
        if ($receipt->warehouse_id && $receipt->jobCard && $receipt->jobCard->brand_id) {
            $capObj = \App\Models\WarehouseBrandCapacity::where('warehouse_id', $receipt->warehouse_id)->where('brand_id', $receipt->jobCard->brand_id)->where('status', 'Active')->first();
            if ($capObj && $capObj->capacity_pcs > 0) {
                $currentStock = (float) StockEntryItem::where('brand_id', $receipt->jobCard->brand_id)
                    ->where(function($q) use ($receipt) {
                        $q->where('warehouse_id', $receipt->warehouse_id)
                          ->orWhereHas('stockEntry', function($se) use ($receipt) {
                              $se->where('warehouse_id', $receipt->warehouse_id);
                          });
                    })
                    ->sum(DB::raw('qty_in - qty_out'));

                $utilPct = round(($currentStock / $capObj->capacity_pcs) * 100, 1);
                if ($utilPct > 100) {
                    $whName = $receipt->warehouse?->warehouse_name ?? 'Warehouse';
                    $brandName = $receipt->jobCard->brand?->brand_name ?? 'Brand';
                    $capacityWarning = "{$whName} capacity for {$brandName} is currently at {$utilPct}% ({$currentStock} / {$capObj->capacity_pcs} pcs).";
                }
            }
        }
        
        return view('production_receipts.view_details', compact('receipt', 'capacityWarning'));
    }

    public function print($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view production-receipts')) {
            return unauthorizedRedirect();
        }

        $receipt = ProductionReceipt::with([
            'jobCard.brand',
            'jobCard.fabricDetails.quantities',
            'jobCard.season',
            'jobCard.serviceProvider',
            'storeType',
            'storeLocation',
            'warehouse',
            'employee',
            'items.uom',
            'items.storeLocation',
            'additionalBatch'
        ])->findOrFail($id);

        $receipt->load('items');
        foreach ($receipt->items as $item) {
            $item->resolved_art_no = $this->resolveReceiptItemArtNo($receipt->jobCard, $item->toArray());
        }

        $is_print = true;
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('production_receipts.pdf', compact('receipt', 'is_print'));
        $pdf->setPaper('A4', 'landscape');
        return $pdf->stream('production_receipt.pdf');
    }

    public function downloadPdf($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view production-receipts')) {
            return unauthorizedRedirect();
        }

        $receipt = ProductionReceipt::with([
            'jobCard.brand',
            'jobCard.fabricDetails.quantities',
            'jobCard.season',
            'jobCard.serviceProvider',
            'storeType',
            'storeLocation',
            'warehouse',
            'employee',
            'items.uom',
            'items.storeLocation',
            'additionalBatch'
        ])->findOrFail($id);

        $receipt->load('items');
        foreach ($receipt->items as $item) {
            $item->resolved_art_no = $this->resolveReceiptItemArtNo($receipt->jobCard, $item->toArray());
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('production_receipts.pdf', compact('receipt'));
        $pdf->setPaper('A4', 'portrait');

        $filename = 'Production_Receipt_' . str_replace(['/', '\\'], '_', $receipt->receipt_no) . '.pdf';
        return $pdf->stream($filename);
    }

    public function exportExcel()
    {
        if (auth()->id() != 1 && !auth()->user()->can('view production-receipts')) {
            return unauthorizedRedirect();
        }
        return Excel::download(new ProductionReceiptExport, 'production_receipts_' . date('Ymd_His') . '.xlsx');
    }

    public function report(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view production-receipt-report')) {
            return unauthorizedRedirect();
        }

        if ($request->ajax()) {
            $query = \App\Models\ProductionReceiptItem::with('productionReceipt')->orderBy('id', 'desc');

            if (!empty($request->date_range)) {
                $dates = explode(' to ', $request->date_range);
                $startDate = isset($dates[0]) ? \Carbon\Carbon::parse($dates[0])->format('Y-m-d') : null;
                $endDate = isset($dates[1]) ? \Carbon\Carbon::parse($dates[1])->format('Y-m-d') : $startDate;

                if ($startDate && $endDate) {
                    $query->whereHas('productionReceipt', function ($q) use ($startDate, $endDate) {
                        $q->whereBetween('receipt_date', [$startDate, $endDate]);
                    });
                } elseif ($startDate) {
                    $query->whereHas('productionReceipt', function ($q) use ($startDate) {
                        $q->whereDate('receipt_date', $startDate);
                    });
                }
            }

            $totalRecords = $query->count();
            $filteredRecords = $totalRecords;

            $start = $request->input('start', 0);
            $length = $request->input('length', 10);

            if ($length != -1) {
                $query->skip($start)->take($length);
            }

            $items = $query->get();
            $data = [];
            $count = $start + 1;

            $sizeMappings = [
                '36' => 'S',
                '38' => 'M',
                '40' => 'L',
                '42' => 'XL',
                '44' => 'XXL',
                '46' => '3XL',
                '48' => '4XL',
                '50' => '5XL',
            ];

            foreach ($items as $item) {
                $date = '';
                if ($item->productionReceipt && $item->productionReceipt->receipt_date) {
                    $date = \Carbon\Carbon::parse($item->productionReceipt->receipt_date)->format('d-m-Y');
                }

                $rawSize = $item->size ?? '';
                $sizeChar = $sizeMappings[$rawSize] ?? '';
                $mappedSize = $rawSize . ($sizeChar ? ' ' . $sizeChar : '');
                
                $sleeveType = '';
                if (preg_match('/(F\/S|H\/S|Fs|Hs)/i', $item->item_name, $matches)) {
                    $sleeveType = str_ireplace(['Fs', 'Hs', 'F/s', 'H/s'], ['F/S', 'H/S', 'F/S', 'H/S'], $matches[1]);
                }
        
                $nameOfItem = trim(($item->art_no ?? '') . ' ' . $mappedSize . ' ' . $sleeveType);

                $data[] = [
                    'DT_RowIndex' => $count++,
                    'date' => $date,
                    'item' => $nameOfItem,
                    'quantity' => $item->qty_to_receive ?? 0,
                    'price' => '₹' . number_format($item->unit_price ?? 0, 2),
                    'amount' => '₹' . number_format($item->total_value ?? 0, 2),
                ];
            }

            return response()->json([
                'draw' => intval($request->input('draw')),
                'recordsTotal' => $totalRecords,
                'recordsFiltered' => $filteredRecords,
                'data' => $data
            ]);
        }

        return view('production_receipts.report');
    }

    public function exportReport(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('export production-receipt-report')) {
            return unauthorizedRedirect();
        }
        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\ProductionReceiptReportExport($request), 'production_receipt_report_' . date('Ymd_His') . '.xlsx');
    }

    public function getPendingReasons(Request $request, $jobCardId)
    {
        $jc = JobCardEntry::with('serviceProvider')->findOrFail($jobCardId);

        $receiptIds = ProductionReceipt::where('job_card_id', $jc->id)->pluck('id');
        $receivedQty = (float) ProductionReceiptItem::whereIn('production_receipt_id', $receiptIds)->sum('qty_to_receive');
        $plannedQty = floatval($jc->grand_total_qty);
        $pendingQty = max(0, round($plannedQty - $receivedQty, 2));

        $savedReasons = JobCardPendingReason::where('job_card_id', $jc->id)->get(['id', 'reason', 'qty', 'remarks']);
        $totalAllocated = (float) $savedReasons->sum('qty');

        return response()->json([
            'success' => true,
            'job_card_id' => $jc->id,
            'job_card_no' => $jc->job_card_no,
            'unit' => $jc->serviceProvider?->company_name ?? ($jc->cutting_issue_unit ?? '-'),
            'planned_qty' => $plannedQty,
            'received_qty' => $receivedQty,
            'pending_qty' => $pendingQty,
            'total_allocated' => $totalAllocated,
            'balance_unallocated' => max(0, round($pendingQty - $totalAllocated, 2)),
            'saved_reasons' => $savedReasons,
            'allowed_reasons' => JobCardPendingReason::REASONS,
        ]);
    }

    public function savePendingReasons(Request $request, $jobCardId)
    {
        $jc = JobCardEntry::findOrFail($jobCardId);

        $receiptIds = ProductionReceipt::where('job_card_id', $jc->id)->pluck('id');
        $receivedQty = (float) ProductionReceiptItem::whereIn('production_receipt_id', $receiptIds)->sum('qty_to_receive');
        $plannedQty = floatval($jc->grand_total_qty);
        $pendingQty = max(0, round($plannedQty - $receivedQty, 2));

        $reasonsInput = $request->input('reasons', []);
        if (!is_array($reasonsInput)) {
            $reasonsInput = [];
        }

        $sumReasonQty = 0;
        $cleanReasons = [];
        foreach ($reasonsInput as $r) {
            $reasonName = trim((string)($r['reason'] ?? ''));
            $qty = floatval($r['qty'] ?? 0);
            $remarks = trim((string)($r['remarks'] ?? ''));

            if ($reasonName !== '' && $qty > 0) {
                $sumReasonQty += $qty;
                $cleanReasons[] = [
                    'reason' => $reasonName,
                    'qty' => $qty,
                    'remarks' => $remarks ?: null,
                ];
            }
        }

        if ($sumReasonQty > ($pendingQty + 0.001)) {
            return response()->json([
                'success' => false,
                'message' => "Total reason quantity ({$sumReasonQty} pcs) cannot exceed pending quantity ({$pendingQty} pcs).",
            ], 422);
        }

        $latestReceiptId = $request->input('production_receipt_id') ?: ProductionReceipt::where('job_card_id', $jc->id)->latest('id')->value('id');

        DB::transaction(function () use ($jc, $cleanReasons, $latestReceiptId) {
            JobCardPendingReason::where('job_card_id', $jc->id)->delete();

            foreach ($cleanReasons as $cr) {
                JobCardPendingReason::create([
                    'job_card_id' => $jc->id,
                    'job_card_no' => $jc->job_card_no,
                    'production_receipt_id' => $latestReceiptId,
                    'reason' => $cr['reason'],
                    'qty' => $cr['qty'],
                    'remarks' => $cr['remarks'],
                    'created_by' => auth()->id(),
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Pending reasons saved successfully.',
            'total_allocated' => $sumReasonQty,
            'balance_unallocated' => max(0, round($pendingQty - $sumReasonQty, 2)),
            'saved_count' => count($cleanReasons),
        ]);
    }

    /**
     * Check whether all non-additional Job Card items (including Accessories and Dhoti when applicable) are issued.
     */
    private function isJobCardFullyIssued(JobCardEntry $jobCard): bool
    {
        $jobCard->loadMissing([
            'brand',
            'fabricDetails',
            'issueItems.rawMaterial',
            'issueItems.stockEntryItem.rawMaterial',
            'issueItems.stockEntryItem.brand',
            'issueItems.fabricDetail',
        ]);

        $issueItems = $jobCard->issueItems;
        if ($issueItems->isEmpty()) {
            return false;
        }

        $issuedByMatrixId = $issueItems->keyBy('job_card_article_matrix_id');
        foreach ($jobCard->fabricDetails as $fd) {
            if (!empty($fd->is_additional)) {
                continue;
            }
            $issued = $issuedByMatrixId->get($fd->id);
            if (!$issued || floatval($issued->qty_used ?? 0) <= 0) {
                return false;
            }
        }

        $hasAccessory = false;
        $hasDhoti = false;
        foreach ($issueItems as $ii) {
            if (floatval($ii->qty_used ?? 0) <= 0) {
                continue;
            }
            $catId = (int) ($ii->rawMaterial->store_category_id
                ?? ($ii->stockEntryItem->store_category_id
                    ?? ($ii->stockEntryItem->rawMaterial->store_category_id ?? 0)));
            if ($catId === 0 && $ii->fabricDetail && !empty($ii->fabricDetail->art_no)) {
                $artNo = trim((string) $ii->fabricDetail->art_no);
                $catId = (int) (StockEntryItem::where('art_no', $artNo)->whereNotNull('store_category_id')->orderByDesc('id')->value('store_category_id')
                    ?? RawMaterial::where('code', $artNo)->orWhere('name', $artNo)->value('store_category_id')
                    ?? 1);
            }
            $brandNameUpper = strtoupper(trim((string) ($ii->stockEntryItem->brand->brand_name ?? '')));
            $isDhotiItem = ($catId === 7 || in_array($brandNameUpper, ['DHOTIS', 'DHOTI'], true));
            if (!$isDhotiItem && !$hasDhoti && $catId === 1 && $ii->fabricDetail && (!empty($ii->fabricDetail->stock_entry_id) || !empty($ii->fabricDetail->art_no))) {
                $fdSeiQuery = StockEntryItem::with('brand:id,brand_name');
                if (!empty($ii->fabricDetail->stock_entry_id)) {
                    $fdSeiQuery->where('stock_entry_id', $ii->fabricDetail->stock_entry_id);
                }
                if (!empty($ii->fabricDetail->art_no)) {
                    $fdSeiQuery->where('art_no', trim((string) $ii->fabricDetail->art_no));
                }
                $fdSei = $fdSeiQuery->orderByDesc('id')->first();
                if ($fdSei) {
                    $fdBrandUpper = strtoupper(trim((string) ($fdSei->brand->brand_name ?? '')));
                    if ((int) $fdSei->store_category_id === 7 || in_array($fdBrandUpper, ['DHOTIS', 'DHOTI'], true)) {
                        $isDhotiItem = true;
                    }
                }
            }
            if ($isDhotiItem) {
                $hasDhoti = true;
            } elseif ($catId !== 1 && $catId !== 0) {
                $hasAccessory = true;
            }
        }

        $jcBrandName = strtoupper(trim((string) ($jobCard->brand->brand_name ?? '')));
        $isCanvas = in_array($jcBrandName, ['CANVAS ACCESSORIES', 'CANVAS ACCESSORIES (CAS)'], true);
        $isDhotiBrand = strpos($jcBrandName, 'DHOTI') !== false;

        if (!$isCanvas && !$hasAccessory) {
            return false;
        }
        if ($isDhotiBrand && !$hasDhoti) {
            return false;
        }

        return true;
    }
}
