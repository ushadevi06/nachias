<?php

namespace App\Http\Controllers;

use App\Models\JobCardEntry;
use App\Models\JobCardCuttingSizeRatio;
use App\Models\JobCardMatrixQuantity;
use App\Models\BarcodeMaster;
use App\Models\JobCardImage;
use App\Models\JobCardFabricDetail;
use App\Models\StockEntryItem;
use App\Models\StockEntry;
use App\Models\JobCardOperation;
use App\Models\PurchaseOrder;
use App\Models\Brand;
use App\Models\Season;
use App\Models\ProcessGroup;
use App\Models\SizeRatio;
use App\Models\User;
use App\Models\Production;
use App\Models\ProcessSchedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\ProductionStageConsumable;
use App\Models\Color;
use App\Models\Fit;
use App\Models\PattiType;
use App\Models\CollarType;
use App\Models\CuffType;
use App\Models\PocketType;
use App\Models\BottomCut;
use App\Models\BrandCategory;
use App\Models\GrnEntry;
use App\Models\GrnEntryItem;
use App\Models\PurchaseInvoice;
use App\Models\JobCardIssueItem;
use App\Models\ServiceProvider;
use App\Models\StoreType;
use App\Models\RawMaterial;
use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\Style;
use App\Models\OperationStage;
use App\Models\StandardConsumption;
use App\Models\Task;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class JobCardEntryController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view job-card')) {
            return unauthorizedRedirect();
        }
        if ($request->ajax()) {
            $totalRecords = JobCardEntry::count();

            $query = $this->buildJobCardIndexQuery($request)
                ->with([
                    'brand',
                    'season',
                    'processGroup',
                    'serviceProvider',
                    'fabricDetails.layMarks',
                    'fabricSize',
                    'style',
                    'purchaseOrder.items.style',
                    'item.style',
                ])
                ->orderBy('job_card_date', 'desc')
                ->orderBy('id', 'desc');

            $filteredRecords = $query->count();

            $start = $request->input('start', 0);
            $length = $request->input('length', 10);

            if ($length != -1) {
                $query->skip($start)->take($length);
            }
        
            $jobCards = $query->get();

            $data = [];
            foreach ($jobCards as $index => $jc) {
                $rawStatus = strtolower($jc->status ?? '');
                $isClosed = ($rawStatus === 'closed');

                if (!$isClosed) {
                    $isFullyFg = $jc->isFullyConvertedToFg();
                    if ($isFullyFg && !str_contains($rawStatus, 'complet')) {
                        \App\Models\JobCardEntry::where('id', $jc->id)->update(['status' => 'Completed']);
                        $rawStatus = 'completed';
                    } elseif (!$isFullyFg && str_contains($rawStatus, 'complet')) {
                        \App\Models\JobCardEntry::where('id', $jc->id)->update(['status' => 'Inprogress']);
                        $rawStatus = 'inprogress';
                    }
                }

                if ($isClosed) {
                    $displayStatus = 'Closed';
                    $statusClass = 'bg-label-secondary';
                } elseif (str_contains($rawStatus, 'hold')) {
                    $displayStatus = 'Hold';
                    $statusClass = 'bg-label-danger';
                } elseif (str_contains($rawStatus, 'complet')) {
                    $displayStatus = 'Completed';
                    $statusClass = 'bg-label-success';
                } else {
                    $displayStatus = 'Inprogress';
                    $statusClass = 'bg-label-warning';
                }
                
                $status = '<span class="badge ' . $statusClass . '">' . $displayStatus . '</span>';
                $action = '<div class="d-inline-block text-nowrap">';
                if (!$isClosed && (auth()->id() == 1 || auth()->user()->can('edit job-card'))) {
                    $action .= '<a href="' . url('job_card_entries/add/' . $jc->id) . '" class="btn btn-edit"><i class="icon-base ri ri-edit-box-line"></i></a>';
                }

                $action .= '<button class="btn dropdown-toggle hide-arrow" data-bs-toggle="dropdown"><i class="icon-base ri ri-more-2-fill"></i></button>';
                $action .= '<div class="dropdown-menu dropdown-menu-end m-0">';

                if (auth()->id() == 1 || auth()->user()->can('view_details job-card')) {
                    $action .= '<a href="' . url('job_card_entries/view/' . $jc->id) . '" class="dropdown-item"><i class="icon-base ri ri-eye-line me-2"></i>View</a>';
                }
                if (auth()->id() == 1 || auth()->user()->can('issue-item job-card')) {
                    $action .= '<a href="' . url('job_card_entries/view-item/' . $jc->id) . '" class="dropdown-item"><i class="icon-base ri ri-list-check-2 me-2"></i>Issue Item</a>';
                }
                $isCanvas = (isset($jc->brand) && stripos($jc->brand->brand_name ?? '', 'CANVAS') !== false);
                if (!$isClosed && (auth()->id() == 1 || auth()->user()->can('issue-item job-card') || auth()->user()->can('edit job-card')) && !$isCanvas) {
                    if ($displayStatus !== 'Completed') {
                        $addBadge = ($jc->additional_qty > 0) ? ' <span class="badge bg-warning text-dark rounded-pill ms-auto" style="font-size: 10px;">+' . $jc->additional_qty . '</span>' : '';
                        $action .= '<a href="' . url('job_card_entries/additional-qty/' . $jc->id) . '" class="dropdown-item d-flex align-items-center justify-content-between"><span class="d-flex align-items-center"><i class="icon-base ri ri-add-circle-line me-2"></i>Additional Qty</span>' . $addBadge . '</a>';
                    }
                }

                $action .= '</div></div>';
                $jcTypeBadge = '<br><span class="badge bg-label-info mt-1" style="font-size: 10px;">' . ($jc->job_card_type ?? 'Regular') . '</span>';
                $totalMeter = 0;
                if ($jc->fabricDetails) {
                    foreach ($jc->fabricDetails as $fabric) {
                        if ($fabric->layMarks && $fabric->layMarks->count() > 0) {
                            foreach ($fabric->layMarks as $lm) {
                                $lay = floatval($lm->no_of_lay);
                                if ($lay <= 0) $lay = 1;
                                $totalMeter += (floatval($lm->lay_mark_meter) * $lay);
                            }
                        } elseif (!empty($fabric->total_meter)) {
                            $totalMeter += floatval($fabric->total_meter);
                        }
                    }
                }


                $width = $jc->fabricSize->width ?? '-';

                $styleName = $jc->style->style_name ?? null;

                $checkboxHtml = $isClosed
                    ? '<input type="checkbox" class="form-check-input" disabled title="Closed">'
                    : '<input type="checkbox" class="form-check-input jc-row-checkbox" value="' . $jc->id . '" data-jc-no="' . e($jc->job_card_no) . '">';

                $data[] = [
                    'checkbox' => $checkboxHtml,
                    'DT_RowIndex' => $start + $index + 1,
                    'job_card_no' => $jc->job_card_no . $jcTypeBadge,
                    'plant' => $jc->serviceProvider->name ?? '-',
                    'job_card_date' => date('d-m-Y', strtotime($jc->job_card_date)),
                    'brand' => $jc->brand->brand_name ?? '-',
                    'season' => $jc->season->name ?? '-',
                    'process_group' => $jc->processGroup->name ?? '-',
                    'width' => $width,
                    'style' => $styleName ?: '-',
                    'total_meter' => number_format($totalMeter, 2),
                    'total_qty' => $jc->grand_total_qty,
                    'job_card_type' => $jc->job_card_type ?? 'Regular',
                    'status' => $status,
                    'action' => $action
                ];
            }
            return response()->json([
                'draw' => intval($request->input('draw')),
                'recordsTotal' => $totalRecords,
                'recordsFiltered' => $filteredRecords,
                'data' => $data
            ]);
        }
        $brands = \App\Models\Brand::active()->orderBy('brand_name', 'asc')->get();
        $seasons = \App\Models\Season::active()->orderBy('name', 'asc')->get();
        return view('job_card_entry/view', compact('brands', 'seasons'));
    }

    private function buildJobCardIndexQuery(Request $request)
    {
        $query = JobCardEntry::query();

        $searchVal = $request->input('search');
        $search = is_array($searchVal) ? ($searchVal['value'] ?? '') : (is_string($searchVal) ? $searchVal : '');
        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('job_card_no', 'like', "%{$search}%")
                    ->orWhereHas('brand', function ($q2) use ($search) {
                        $q2->where('brand_name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('season', function ($q3) use ($search) {
                        $q3->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('processGroup', function ($q4) use ($search) {
                        $q4->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('brand_id')) {
            $query->where('brand_id', $request->brand_id);
        }
        if ($request->filled('season_id')) {
            $query->where('season_id', $request->season_id);
        }
        if ($request->filled('job_card_type')) {
            $query->where('job_card_type', $request->job_card_type);
        }
        $statusFilter = $request->has('status_filter') ? $request->input('status_filter') : $request->input('status');
        if (!empty($statusFilter)) {
            if ($statusFilter == 'In Progress' || $statusFilter == 'In_progress') {
                $query->whereIn('status', ['In_progress', 'In Progress', 'Production In Progress', 'Inprogress']);
            } elseif ($statusFilter == 'Hold') {
                $query->whereIn('status', ['Hold', 'Production Hold']);
            } elseif ($statusFilter == 'Completed') {
                $query->whereIn('status', ['Completed', 'Production Completed']);
            } else {
                $query->where('status', $statusFilter);
            }
        }

        if (!empty($request->date_range)) {
            $dates = explode(' to ', $request->date_range);
            if (count($dates) == 2) {
                $startDate = Carbon::createFromFormat('d-m-Y', trim($dates[0]))->startOfDay();
                $endDate = Carbon::createFromFormat('d-m-Y', trim($dates[1]))->endOfDay();
                $query->whereBetween('job_card_date', [$startDate, $endDate]);
            } elseif (count($dates) == 1) {
                $startDate = Carbon::createFromFormat('d-m-Y', trim($dates[0]))->startOfDay();
                $query->whereDate('job_card_date', $startDate);
            }
        }

        return $query;
    }

    public function bulkUpdateStatus(Request $request)
    {
        $request->validate([
            'status' => 'required|string|in:Closed',
            'select_all_matching' => 'nullable|boolean',
            'jc_ids' => 'nullable|array',
            'jc_ids.*' => 'integer',
        ]);

        $newStatus = $request->input('status');
        $selectAllMatching = filter_var($request->input('select_all_matching', false), FILTER_VALIDATE_BOOLEAN);

        if ($selectAllMatching) {
            $jobCards = $this->buildJobCardIndexQuery($request)->get();
        } else {
            $jcIds = $request->input('jc_ids', []);
            if (empty($jcIds)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please select at least one Job Card.'
                ], 422);
            }
            $jobCards = JobCardEntry::whereIn('id', $jcIds)
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', '!=', 'Closed');
                })
                ->get();
        }

        if ($jobCards->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No matching open Job Cards found.'
            ], 404);
        }

        $updatedCount = 0;
        $skippedCount = 0;

        DB::transaction(function () use ($jobCards, $newStatus, &$updatedCount, &$skippedCount) {
            foreach ($jobCards as $jc) {
                if ($jc->status === $newStatus) {
                    $skippedCount++;
                    continue;
                }
                $oldStatus = $jc->status;
                $jc->status = $newStatus;
                $jc->save();
                addLog('update', 'Job Card Entry', 'job_card_entries', $jc->id, ['status' => $oldStatus], ['status' => $newStatus]);
                $updatedCount++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "{$updatedCount} Job Card(s) marked as {$newStatus}." . ($skippedCount > 0 ? " ({$skippedCount} already {$newStatus})" : ''),
            'updated_count' => $updatedCount,
            'skipped_count' => $skippedCount,
        ]);
    }
    public function add(Request $request, $id = null)
    {
        $restrictedRoleIds = [4, 9, 12, 18, 28]; 
        $hasRestrictedRole = false;
        if (auth()->check() && auth()->id() != 1) {
            $hasRestrictedRole = in_array(auth()->user()->role_id, $restrictedRoleIds);
        }
        $canEdit = auth()->id() == 1 || auth()->user()->can('edit job-card');
        
        $isRestrictedEdit = false;
        
        if ($id) {
            if ($hasRestrictedRole) {
                $isRestrictedEdit = true;
            } elseif (!$canEdit) {
                return unauthorizedRedirect();
            }
        } else {
            if ($hasRestrictedRole) {
                return unauthorizedRedirect();
            }
            if (!$canEdit && !auth()->user()->can('create job-card')) {
                return unauthorizedRedirect();
            }
        }

        if ($request->isMethod('post')) {
            set_time_limit(600); 
            ini_set('memory_limit', '1024M'); 

            if ($isRestrictedEdit && $id) {
                $jobCard = JobCardEntry::with('issueItems.fabricDetail')->findOrFail($id);
                $oldData = $jobCard->toArray();
                
                if ($request->has('production_stages')) {
                    $jobCard->operations()->delete();
                    foreach ($request->production_stages as $stageData) {
                        if (!empty($stageData['stage_id'])) {
                            $jobCard->operations()->create([
                                'operation_stage_id' => $stageData['stage_id'],
                                'service_provider_id' => $stageData['service_provider_id'] ?? null,
                                'employee_id' => $stageData['employee_id'] ?? null,
                                'assigned_date' => !empty($stageData['issue_date']) ? date('Y-m-d', strtotime($stageData['issue_date'])) : null,
                                'deadline_date' => !empty($stageData['deadline_date']) ? date('Y-m-d', strtotime($stageData['deadline_date'])) : null,
                                'inward_date' => !empty($stageData['inward_date']) ? date('Y-m-d', strtotime($stageData['inward_date'])) : null,
                                'outward_date' => !empty($stageData['outward_date']) ? date('Y-m-d', strtotime($stageData['outward_date'])) : null,
                                'remarks' => $stageData['remarks'] ?? null,
                                'rate' => $stageData['rate'] ?? 0,
                                'total_cost' => ($stageData['rate'] ?? 0) * $jobCard->grand_total_qty,
                            ]);
                        }
                    }
                }
                
                $this->syncSchedulesFromJobCard($jobCard, $request->production_stages ?? []);
                
                $newData = $jobCard->fresh()->toArray();
                addLog('update', 'Job Card Entry', 'job_card_entries', $id, $oldData, $newData);
                
                return redirect('job_card_entries')->with('success', 'Production stages saved successfully');
            }
            $isCanvas = false;
            if ($request->filled('brand_id')) {
                $brand = \App\Models\Brand::find($request->input('brand_id'));
                if ($brand && in_array(strtoupper(trim($brand->brand_name)), ['CANVAS ACCESSORIES', 'CANVAS ACCESSORIES (CAS)'])) {
                    $isCanvas = true;
                }
            }
            if ($isCanvas && $request->filled('fabrics') && is_array($request->input('fabrics'))) {
                foreach ($request->input('fabrics') as $f) {
                    if (($f['store_category_id'] ?? null) == 1) {
                        $isCanvas = false;
                        break;
                    }
                }
            }

            $rules = [
                'job_card_no' => ['required', 'string', 'min:5', 'max:50', 'not_regex:/^0+$/', 'unique:job_card_entries,job_card_no' . ($id ? ',' . $id : '')],
                'purchase_order_id' => 'nullable|exists:purchase_orders,id',
                'service_provider_id' => 'required|exists:service_providers,id',
                'issue_store_id' => 'required|exists:store_types,id',
                'issue_date' => 'required|date_format:d-m-Y',
                'delivery_date' => 'required|date_format:d-m-Y',
                'washing' => 'nullable|in:Yes,No',
                'width' => 'required|exists:fabric_sizes,id',
                'mrp' => 'nullable|numeric',
                'total_qty_fs' => 'nullable|numeric',
                'total_qty_hs' => 'nullable|numeric',
                'season_id' => 'required|exists:seasons,id',
                'brand_id' => 'required|exists:brands,id',
                'receipt_store_id' => 'required|exists:store_types,id',
                'process_group_id' => 'required|exists:process_groups,id',
                'style_id' => 'required|exists:styles,id',
                'reference_no' => 'required|string|max:255|same:job_card_no',
                'status' => 'required|string',
                'job_card_type' => 'required|string|in:Regular,Urgent,Sample,Special Order',
                'remarks' => 'nullable|string',
                'attachment' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,csv|max:5120',
                'fit_id' => 'nullable|exists:fits,id',
                'patti_type_id' => 'nullable|exists:patti_types,id',
                'collar_type_id' => 'nullable|exists:collar_types,id',
                'cuff_type_id' => 'nullable|exists:cuff_types,id',
                'pocket_type_id' => 'nullable|exists:pocket_types,id',
                'bottom_cut_id' => 'nullable|exists:bottom_cuts,id',
                'stock_entry_ids' => 'nullable|array',
                'stock_entry_ids.*' => 'distinct',
                'sleeve_instances' => [
                    $isCanvas ? 'nullable' : 'required',
                    function ($attribute, $value, $fail) use ($isCanvas) {
                        if ($isCanvas) return;
                        $decoded = json_decode($value, true);
                        if (!$decoded || empty($decoded['instances'])) {
                            $fail('Please add at least one Sleeve Configuration.');
                        }
                    },
                ],
                'production_stages' => 'required|array|min:1',
                'production_stages.*.stage_id' => 'required|exists:operation_stages,id',
                'production_stages.*.service_provider_id' => $isCanvas ? 'nullable|exists:service_providers,id' : 'required|exists:service_providers,id',
                'production_stages.*.issue_date' => $isCanvas ? 'nullable|date_format:d-m-Y' : 'required|date_format:d-m-Y',
                'production_stages.*.deadline_date' => $isCanvas ? 'nullable|date_format:d-m-Y' : 'required|date_format:d-m-Y',
                'production_stages.*.inward_date' => 'nullable|date_format:d-m-Y',
                'production_stages.*.outward_date' => 'nullable|date_format:d-m-Y',
                'production_stages.*.rate' => $isCanvas ? 'nullable|numeric|min:0' : 'required|numeric|min:0',
                'fabrics.*.mtr' => 'nullable|numeric|min:0.01',
                'fabrics.*.stock_date' => 'nullable|date_format:d-m-Y',
                'fabrics.*.lay_marks.*.sizes' => 'required|array|min:1',
                'fabrics.*.lay_marks.*.sleeve' => 'required|string',
                'fabrics.*.lay_marks.*.meter' => 'required|numeric|gt:0',
                'fabrics.*.lay_marks.*.no_of_lay' => 'required|numeric|gt:0',
            ];

            $messages = [
                '*.required' => 'This field is required',
                '*.not_regex' => 'This field is an invalid format.',
                'job_card_no.unique' => 'This field already exists.',
                'reference_no.same' => 'Reference No must be the same as Job Card No.',
                'production_stages.*.stage_id.required' => 'This field is required',
                'production_stages.*.service_provider_id.required' => 'This field is required',
                'production_stages.*.issue_date.required' => 'This field is required',
                'production_stages.*.deadline_date.required' => 'This field is required',
                'production_stages.*.rate.required' => 'This field is required',
                'production_stages.required' => 'At least one production stage is required',
                'production_stages.min' => 'At least one production stage is required',
                'stock_entry_ids.*.distinct' => 'Duplicate Stock Entries are not allowed.',
                '*.min' => 'This field must be at least :min characters.',
                '*.max' => 'This field should not be more than :max characters.',
                'fabrics.*.mtr.min' => 'The Issued Meters must be greater than 0 for fabric material.',
                'fabrics.*.lay_marks.*.sizes.required' => 'Size is mandatory for all Lay Marks.',
                'fabrics.*.lay_marks.*.sizes.min' => 'Please select at least one Size for Lay Marks.',
                'fabrics.*.lay_marks.*.sleeve.required' => 'Sleeve is mandatory for all Lay Marks.',
                'fabrics.*.lay_marks.*.meter.required' => 'Lay Mark Meter is mandatory.',
                'fabrics.*.lay_marks.*.meter.gt' => 'Lay Mark Meter must be greater than 0.',
                'fabrics.*.lay_marks.*.no_of_lay.required' => 'No. of Lay is mandatory.',
                'fabrics.*.lay_marks.*.no_of_lay.gt' => 'No. of Lay must be greater than 0.',
            ];

            $validator = Validator::make($request->all(), $rules, $messages);

            $validator->after(function ($validator) use ($request, $id, $isCanvas) {
                $totalFs = (float) ($request->total_qty_fs ?? 0);
                $totalHs = (float) ($request->total_qty_hs ?? 0);
                $submittedGrandTotal = $totalFs + $totalHs;
                if ($submittedGrandTotal <= 0) {
                    $validator->errors()->add('article_matrix', 'Please enter at least one quantity in the Article Quantity Matrix.');
                }

                $requestedStatus = strtolower($request->status ?? '');
                if (str_contains($requestedStatus, 'complet')) {
                    if ($id) {
                        $existingJc = JobCardEntry::with('fabricDetails.quantities')->find($id);
                        if ($existingJc && !$existingJc->isFullyConvertedToFg()) {
                            $totalFgReceived = (float) \DB::table('production_receipt_items as pri')->join('production_receipts as pr', 'pri.production_receipt_id', '=', 'pr.id')->where('pr.job_card_id', $existingJc->id)->where('pr.status', 'Posted')->sum('pri.qty_to_receive');
                            $grandTotal = floatval($existingJc->grand_total_qty ?? 0);
                            $validator->errors()->add('status', "Cannot mark Job Card as Completed: All quantities must be fully converted into Finished Goods (FG) via Posted Production Receipts (Currently Received in FG: {$totalFgReceived} / {$grandTotal} pcs).");
                        }
                    } else {
                        $validator->errors()->add('status', "Cannot mark a new Job Card as Completed before production tasks and FG receipts are completed.");
                    }
                }

                if ($id) {
                    $existingJc = JobCardEntry::find($id);
                    if ($existingJc) {
                        $hasAssignedTasks = $existingJc->tasks()->where(function($q) {
                            $q->where('is_additional', 0)->orWhereNull('is_additional');
                        })->exists();
                        $hasIssued = $existingJc->issueItems()->exists();
                        $hasReceipts = \App\Models\ProductionReceipt::where('job_card_id', $existingJc->id)->exists();
                        $isFg = ($existingJc->status === 'Production Completed' || $hasReceipts);

                        $originalTarget = (float) ($existingJc->grand_total_qty ?? 0) - (float) ($existingJc->additional_qty ?? 0);
                        if ($isFg) {
                            if (abs($submittedGrandTotal - $originalTarget) > 0.01) {
                                $validator->errors()->add('article_matrix', "Production Receipt has already been created for this Job Card ({$originalTarget} pcs). Total cutting quantity is locked and cannot be changed (Current Total: {$submittedGrandTotal} pcs).");
                            }
                        } elseif ($hasAssignedTasks) {
                            if ($submittedGrandTotal < ($originalTarget - 0.01)) {
                                $validator->errors()->add('article_matrix', "Tasks have already been assigned for {$originalTarget} pcs. Total cutting quantity cannot be decreased while tasks are assigned (Current Total: {$submittedGrandTotal} pcs). The total must be at least {$originalTarget} pcs.");
                            }
                        }
                    }
                }

                $fabrics = $request->input('fabrics', []);
                $articleMatrix = collect($request->input('article_matrix', []));

                if (is_array($fabrics) && count($fabrics) > 0 && $articleMatrix->isEmpty()) {
                    $validator->errors()->add('article_matrix', 'Article Quantity Matrix data was not received (possible PHP max_input_vars limit). Please increase max_input_vars or try again.');
                }

                $isJobCardCompleted = false;
                if ($id) {
                    $jcStatusCheck = JobCardEntry::where('id', $id)->value('status');
                    $isJobCardCompleted = str_contains(strtolower((string) $jcStatusCheck), 'complet');
                }

                if (!$isJobCardCompleted && !$isCanvas && is_array($fabrics) && count($fabrics) > 0) {
                    $hasFabricItem = false;
                    foreach ($fabrics as $fCheck) {
                        $fArtNo = isset($fCheck['art_no']) ? trim($fCheck['art_no']) : '';
                        if ($fArtNo === '') {
                            continue;
                        }
                        $fCatId = (int) ($fCheck['store_category_id'] ?? 0);
                        $fIsDhoti = !empty($fCheck['is_dhoti']) || ($fCatId === 7);
                        if ($fCatId === 0) {
                            $fRm = RawMaterial::where('code', $fArtNo)->orWhere('name', $fArtNo)->first();
                            $fCatId = (int) ($fRm->store_category_id ?? 0);
                        }
                        if (!$fIsDhoti && $fCatId === 1) {
                            $hasFabricItem = true;
                            break;
                        }
                    }
                    if (!$hasFabricItem) {
                        $validator->errors()->add('fabrics', 'Please select at least one Fabric to proceed.');
                    }
                }

                foreach ($fabrics as $index => $fabric) {
                    $artNo = isset($fabric['art_no']) ? trim($fabric['art_no']) : null;
                    if ($artNo) {
                        $matrixRow = $articleMatrix->first(function($m) use ($artNo) {
                            return trim(strtoupper($m['art_no'] ?? '')) === trim(strtoupper($artNo));
                        });
                        if ($matrixRow) {
                            $catId = $fabric['store_category_id'] ?? null;
                            $rm = RawMaterial::where('code', $artNo)->orWhere('name', $artNo)->first();
                            if (!$catId && $rm) {
                                $catId = $rm->store_category_id ?? ($rm->category_id ?? null);
                            }
                            $isFabric = ($catId == 1);
                            $artName = $rm->name ?? '';
                            $isVisible = $isFabric || (stripos($artName, 'BUTTONS') !== false) || (stripos($artName, 'LABEL') !== false);

                            if ($isVisible && (empty($fabric['mtr']) || (float) $fabric['mtr'] <= 0)) {
                                $validator->errors()->add("fabrics.$index.mtr", "The Issued Meters field is required for material: $artNo ($artName).");
                            }

                            $totalNeeded = 0;

                            $layMarks = $fabric['lay_marks'] ?? [];
                            $hasLayMarks = is_array($layMarks) && count($layMarks) > 0 && collect($layMarks)->some(function($lm) {
                                return !empty($lm['meter']) && !empty($lm['no_of_lay']);
                            });

                            if ($isFabric || $hasLayMarks) {
                                if ($hasLayMarks) {
                                    foreach ($layMarks as $lm) {
                                        $mkMeter = (float) ($lm['meter'] ?? 0);
                                        $mkLay = (float) ($lm['no_of_lay'] ?? 0);
                                        $totalNeeded += ($mkMeter * $mkLay);
                                    }
                                } else {
                                    $consumptions = $fabric['consumptions'] ?? [];
                                    foreach ($matrixRow as $key => $val) {
                                        if (str_starts_with($key, 'fs_')) {
                                            $size = substr($key, 3);
                                            $cons = (float) ($consumptions[$size]['fs_cons'] ?? 0);
                                            $totalNeeded += (float) ($val ?? 0) * $cons;
                                        } elseif (str_starts_with($key, 'hs_')) {
                                            $size = substr($key, 3);
                                            $cons = (float) ($consumptions[$size]['hs_cons'] ?? 0);
                                            $totalNeeded += (float) ($val ?? 0) * $cons;
                                        }
                                    }
                                }
                            } else {
                                $consumptions = $fabric['consumptions'] ?? [];
                                if (!empty($consumptions)) {
                                    foreach ($matrixRow as $key => $val) {
                                        if (str_starts_with($key, 'fs_')) {
                                            $size = substr($key, 3);
                                            $cons = (float) ($consumptions[$size]['fs_cons'] ?? 0);
                                            $totalNeeded += (float) ($val ?? 0) * $cons;
                                        } elseif (str_starts_with($key, 'hs_')) {
                                            $size = substr($key, 3);
                                            $cons = (float) ($consumptions[$size]['hs_cons'] ?? 0);
                                            $totalNeeded += (float) ($val ?? 0) * $cons;
                                        }
                                    }
                                } else {
                                    foreach ($matrixRow as $key => $val) {
                                        if (str_starts_with($key, 'fs_') || str_starts_with($key, 'hs_')) {
                                            $totalNeeded += (float) ($val ?? 0);
                                        }
                                    }
                                }
                            }

                            $used = (float) ($fabric['mtr'] ?? 0);

                            if (($totalNeeded - $used) > 0.001) {
                                $unit = ($isFabric || $hasLayMarks) ? ' MTR' : '';
                                $totalNeededFormatted = (fmod($totalNeeded, 1) == 0) ? (int) $totalNeeded : number_format($totalNeeded, 2, '.', '');
                                $validator->errors()->add("fabrics.$index.mtr", "Shortage for $artNo! Matrix Needs: $totalNeededFormatted$unit, but only $used was entered.");
                            }
                        }
                    }
                }

                $productionStages = $request->input('production_stages', []);
                if (is_array($productionStages)) {
                    foreach ($productionStages as $index => $stageData) {
                        $stageId = $stageData['stage_id'] ?? null;
                        $issueDateStr = $stageData['issue_date'] ?? null;
                        $deadlineDateStr = $stageData['deadline_date'] ?? null;

                        if ($stageId && $issueDateStr && $deadlineDateStr) {
                            try {
                                $issueDate = Carbon::createFromFormat('d-m-Y', $issueDateStr);
                                $deadlineDate = Carbon::createFromFormat('d-m-Y', $deadlineDateStr);

                                if ($deadlineDate->lessThan($issueDate)) {
                                    $stage = OperationStage::find($stageId);
                                    $stageName = $stage ? $stage->name : ('Stage ' . ($index + 1));
                                    $validator->errors()->add("production_stages.$index.deadline_date", "$stageName deadline date must be date after or equal to $stageName issue date");
                                }
                            } catch (\Exception $e) {
                            }
                        }
                    }
                }
            });

            if ($validator->fails()) {
                return back()->withErrors($validator)->withInput();
            }

            DB::beginTransaction();
            try {
                $existingAddQty = 0;
                $existingAddFs = 0;
                $existingAddHs = 0;
                if ($id) {
                    $existingJc = JobCardEntry::find($id);
                    if ($existingJc) {
                        $existingAddQty = (float) ($existingJc->additional_qty ?? 0);
                        $existingAddFs = (float) $existingJc->fabricDetails()->where('is_additional', 1)->sum('fs_qty');
                        $existingAddHs = (float) $existingJc->fabricDetails()->where('is_additional', 1)->sum('hs_qty');
                    }
                }

                $baseFs = (float) ($request->total_qty_fs ?? 0);
                $baseHs = (float) ($request->total_qty_hs ?? 0);

                $data = [
                    'job_card_no' => $request->job_card_no,
                    'reference_no' => $request->reference_no,
                    'purchase_order_id' => $request->purchase_order_id,
                    'stock_entry_ids' => $request->stock_entry_ids ? json_encode($request->stock_entry_ids) : null,
                    'service_provider_id' => $request->service_provider_id,
                    'issue_store_id' => $request->issue_store_id,
                    'receipt_store_id' => $request->receipt_store_id,
                    'job_card_date' => ($id && $existingJc && $existingJc->job_card_date) ? $existingJc->job_card_date : date('Y-m-d'),
                    'delivery_date' => $request->delivery_date ? date('Y-m-d', strtotime($request->delivery_date)) : null,
                    'no_of_days' => $request->no_of_days,
                    'washing' => $request->washing,
                    'width' => $request->width,
                    'season_id' => $request->season_id,
                    'brand_id' => $request->brand_id,
                    'fs_qty' => $request->fs,
                    'hs_qty' => $request->hs,
                    'remarks' => $request->remarks,
                    'status' => $request->status ?? '',
                    'fit_id' => $request->fit_id,
                    'patti_type_id' => $request->patti_type_id,
                    'collar_type_id' => $request->collar_type_id,
                    'cuff_type_id' => $request->cuff_type_id,
                    'pocket_type_id' => $request->pocket_type_id,
                    'bottom_cut_id' => $request->bottom_cut_id,
                    'total_qty_fs' => $baseFs + $existingAddFs,
                    'total_qty_hs' => $baseHs + $existingAddHs,
                    'grand_total_qty' => $baseFs + $baseHs + $existingAddQty,
                    'process_group_id' => $request->process_group_id,
                    'style_id' => $request->style_id,
                    'size_ratio_id' => $request->size_ratio_id,
                    'ex_1_label' => $request->ex_1_label,
                    'ex_2_label' => $request->ex_2_label,
                    'fabric_type_id' => $request->fabric_type_id,
                    'sleeve_instances' => $request->sleeve_instances ? json_decode($request->sleeve_instances, true) : null,
                    'job_card_type' => $request->job_card_type ?? 'Regular',
                ];

                if ($request->hasFile('attachment')) {
                    $attachmentPath = public_path('uploads/job_card/attachments');
                    if (!file_exists($attachmentPath)) {
                        mkdir($attachmentPath, 0755, true);
                    }
                    if ($id) {
                        $existingJc = JobCardEntry::find($id);
                        if ($existingJc && $existingJc->attachment) {
                            $oldFile = public_path($existingJc->attachment);
                            if (file_exists($oldFile)) {
                                unlink($oldFile);
                            }
                        }
                    }
                    $file = $request->file('attachment');
                    $fileName = time() . '_' . uniqid() . '_' . $file->getClientOriginalName();
                    $file->move($attachmentPath, $fileName);
                    $data['attachment'] = 'uploads/job_card/attachments/' . $fileName;
                }
                if ($request->season) {
                    $season = Season::where('name', $request->season)->first();
                    $data['season_id'] = $season ? $season->id : null;
                }
                if ($request->brand) {
                    $brand = Brand::where('brand_name', $request->brand)->first();
                    $data['brand_id'] = $brand ? $brand->id : null;
                }
                if ($request->process_group) {
                    $pgCode = explode(' - ', $request->process_group)[0];
                    $pg = ProcessGroup::where('name', 'like', $pgCode . '%')->first();
                    $data['process_group_id'] = $pg ? $pg->id : null;
                }

                if ($id) {
                    $jobCard = JobCardEntry::with('issueItems.fabricDetail')->findOrFail($id);
                    $oldData = $jobCard->toArray();
                    $issueBackup = [];
                    foreach ($jobCard->issueItems as $issue) {
                        $artNo = $issue->fabricDetail->art_no ?? null;
                        if ($artNo) {
                            $issueBackup[$artNo] = [
                                'qty_issue' => $issue->qty_issue,
                                'qty_adjusted' => $issue->qty_adjusted,
                                'qty_wastage' => $issue->qty_wastage,
                                'qty_used' => $issue->qty_used,
                                'bit' => $issue->bit,
                                'balance' => $issue->balance,
                                'average' => $issue->average,
                                'produced_qty' => $issue->produced_qty,
                                'raw_material_id' => $issue->raw_material_id,
                            ];
                        }
                    }
                }
                $hasTasks = $id ? $jobCard->tasks()->exists() : false;
                $hasIssuedItems = $id ? $jobCard->issueItems()->exists() : false;
                $previousFabricMtrs = [];
                if ($id) {
                    $previousFabricMtrs = $jobCard->fabricDetails()
                        ->where(function ($q) {
                            $q->where('is_additional', 0)->orWhereNull('is_additional');
                        })
                        ->get()
                        ->groupBy(function ($fd) {
                            return trim($fd->art_no);
                        })
                        ->map(function ($fds) {
                            return (float) $fds->sum('mtr');
                        })
                        ->toArray();
                    $jobCard->update($data);
                    if (!$hasTasks && !$hasIssuedItems) {
                        $jobCard->cuttingSizeRatios()->forceDelete();
                        $jobCard->fabricDetails()->forceDelete();
                    }
                    $newData = $jobCard->fresh()->toArray();
                    addLog('update', 'Job Card Entry', 'job_card_entries', $id, $oldData, $newData);
                } else {
                    $data['created_by'] = auth()->id();
                    $jobCard = JobCardEntry::create($data);
                    $newData = $jobCard->toArray();
                    addLog('create', 'Job Card Entry', 'job_card_entries', $jobCard->id, null, $newData);
                    $issueBackup = [];
                }

                if ($request->matrix_items) {
                    foreach ($request->matrix_items as $item) {
                        $match = ['size' => $item['size']];
                        $val = [
                            'ratio' => $item['ratio'] ?? 0,
                            'qty_fs' => $item['qty_fs'] ?? 0,
                            'qty_hs' => $item['qty_hs'] ?? 0,
                            'total_qty' => ($item['qty_fs'] ?? 0) + ($item['qty_hs'] ?? 0),
                        ];
                        if ($hasTasks || $hasIssuedItems) {
                            $jobCard->cuttingSizeRatios()->updateOrCreate($match, $val);
                        } else {
                            $jobCard->cuttingSizeRatios()->create(array_merge($match, $val));
                        }
                    }
                }

                $savedFabricDetailIds = [];
                if ($request->fabrics) {
                    foreach ($request->fabrics as $index => $fabric) {
                        $artNo = $fabric['art_no'] ?? null;
                        if (!$artNo)
                            continue;

                        $seId = $fabric['stock_entry_id'] ?? null;

                        $grnImage = $fabric['grn_image'] ?? null;
                        if (!$grnImage) {
                            $grnImage = $this->getLatestGrnImageForArtNo($artNo);
                        }

                        $matrix = collect($request->article_matrix ?? [])->first(function($m) use ($artNo) {
                            $mArt = trim(explode('|', $m['art_no'] ?? '')[0]);
                            return $mArt === trim(explode('|', $artNo)[0]);
                        });

                        $fgArtNo = null;
                        $sizeFgNos = $matrix['size_fg_art_nos'] ?? ($matrix['size_materials'] ?? null);
                        if (!empty($sizeFgNos) && is_array($sizeFgNos)) {
                            $validSizeNos = array_filter($sizeFgNos, function($v) {
                                return !empty($v) && trim((string)$v) !== '' && trim((string)$v) !== 'null';
                            });
                            if (!empty($validSizeNos)) {
                                $uniqueValues = array_unique(array_values($validSizeNos));
                                if (count($uniqueValues) === 1) {
                                    $fgArtNo = reset($uniqueValues);
                                } else {
                                    $fgArtNo = json_encode($validSizeNos);
                                }
                            }
                        }

                        if (empty($fgArtNo) || trim((string)$fgArtNo) === 'null' || trim((string)$fgArtNo) === 'NULL') {
                            $fgArtNo = $matrix['material_name'] ?? ($matrix['fg_art_no'] ?? ($fabric['fg_art_no'] ?? null));
                        }

                        if (empty($fgArtNo) || trim((string)$fgArtNo) === 'null' || trim((string)$fgArtNo) === 'NULL') {
                            $fgArtNo = !empty($artNo) ? trim($artNo) : null;
                        }

                        $parsedStockDate = null;
                        if (!empty($fabric['stock_date'])) {
                            try {
                                $parsedStockDate = Carbon::createFromFormat('d-m-Y', trim((string) $fabric['stock_date']))->format('Y-m-d');
                            } catch (\Exception $e) {
                                $parsedStockDate = null;
                            }
                        }

                        $fdMatch = ['art_no' => $artNo, 'stock_entry_id' => $seId, 'is_additional' => 0];
                        $fdVal = [
                            'is_additional' => 0,
                            'stock_date' => $parsedStockDate,
                            'fg_art_no' => !empty($fgArtNo) ? trim($fgArtNo) : null,
                            'width' => $fabric['width'] ?? null,
                            'mtr' => $fabric['mtr'] ?? null,
                            'in_out' => $fabric['in_out'] ?? null,
                            'n_patti' => $fabric['n_patti'] ?? null,
                            'fs_qty' => $fabric['fs_qty'] ?? null,
                            'hs_qty' => $fabric['hs_qty'] ?? null,
                            'total_qty' => $fabric['total_qty'] ?? null,
                            'used_qty' => $fabric['used_qty'] ?? null,
                            'remaining_qty' => $fabric['remaining_qty'] ?? null,
                            'grn_image' => $grnImage,
                            'row_total' => 0
                        ];

                        $incomingStockTotalQty = isset($fabric['stock_total_qty']) && $fabric['stock_total_qty'] !== '' && $fabric['stock_total_qty'] !== null
                            ? (float) $fabric['stock_total_qty']
                            : null;

                        if ($hasTasks || $hasIssuedItems) {
                            $existing = $jobCard->fabricDetails()->where(function($q) { $q->where('is_additional', 0)->orWhereNull('is_additional'); })->where('art_no', $artNo)->where('stock_entry_id', $seId)->first();
                            if ($existing && $existing->stock_total_qty === null && $incomingStockTotalQty !== null) {
                                $fdVal['stock_total_qty'] = $incomingStockTotalQty;
                            }
                            $fabricDetail = $jobCard->fabricDetails()->updateOrCreate($fdMatch, $fdVal);
                        } else {
                            if ($incomingStockTotalQty !== null) {
                                $fdVal['stock_total_qty'] = $incomingStockTotalQty;
                            }
                            $fabricDetail = $jobCard->fabricDetails()->create(array_merge($fdMatch, $fdVal));
                        }

                        if (isset($fabric['consumptions']) && is_array($fabric['consumptions'])) {
                            foreach ($fabric['consumptions'] as $sz => $cons) {
                                $cMatch = ['size' => $sz];
                                $cVal = [
                                    'fs_cons' => $cons['fs_cons'] ?? null,
                                    'hs_cons' => $cons['hs_cons'] ?? null,
                                ];
                                if ($hasTasks || $hasIssuedItems) {
                                    $fabricDetail->consumptions()->updateOrCreate($cMatch, $cVal);
                                } else {
                                    $fabricDetail->consumptions()->create(array_merge($cMatch, $cVal));
                                }
                            }
                        } else {
                            $rm = RawMaterial::where('code', $artNo)->orWhere('name', $artNo)->first();
                            if ($rm) {
                                $std = StandardConsumption::where('raw_material_id', $rm->id)->active()->first();
                                if ($std) {
                                    $allMatrixSizes = collect($request->matrix_items ?? [])->pluck('size')->unique();
                                    foreach ($allMatrixSizes as $sz) {
                                        if (!$sz)
                                            continue;
                                        $fabricDetail->consumptions()->create([
                                            'size' => $sz,
                                            'fs_cons' => $std->fs_qty,
                                            'hs_cons' => $std->hs_qty,
                                        ]);
                                    }
                                }
                            }
                        }

                        if (isset($fabric['lay_marks']) && is_array($fabric['lay_marks'])) {
                            $existingMarkNos = [];
                            foreach ($fabric['lay_marks'] as $index => $layMark) {
                                if (!empty($layMark['sizes'])) {
                                    $markNo = $index + 1;
                                    $existingMarkNos[] = $markNo;
                                    $lmMatch = ['mark_no' => $markNo];
                                    $lmVal = [
                                        'sizes' => $layMark['sizes'],
                                        'sleeve_type' => $layMark['sleeve'] ?? null,
                                        'lay_mark_meter' => $layMark['meter'] ?? null,
                                        'no_of_lay' => $layMark['no_of_lay'] ?? null,
                                    ];

                                    if ($hasTasks || $hasIssuedItems) {
                                        $fabricDetail->layMarks()->updateOrCreate($lmMatch, $lmVal);
                                    } else {
                                        $fabricDetail->layMarks()->updateOrCreate($lmMatch, $lmVal);
                                    }
                                }
                            }
                            $fabricDetail->layMarks()->whereNotIn('mark_no', $existingMarkNos)->delete();
                        }

                        $rowTotal = 0;
                        if ($matrix) {
                            $sizeQtys = [];
                            $rowColorId = null;

                            $seIds = [];
                            if ($request->stock_entry_ids) {
                                foreach ($request->stock_entry_ids as $cid) {
                                    $seIds[] = strpos($cid, '::') !== false ? explode('::', $cid)[0] : $cid;
                                }
                            }

                            $searchSeIds = !empty($seId) ? [$seId] : $seIds;
                            if (!empty($searchSeIds) && $artNo) {
                                $stockItem = StockEntryItem::whereIn('stock_entry_id', $searchSeIds)
                                    ->where(function ($q) use ($artNo) {
                                        $q->where('art_no', $artNo)
                                          ->orWhereHas('rawMaterial', function ($q2) use ($artNo) {
                                              $q2->where('code', $artNo)->orWhere('name', $artNo);
                                          });
                                    })
                                    ->first();
                                if ($stockItem) {
                                    $rowColorId = $stockItem->color_id ?? ($stockItem->grnEntryItem->color_id ?? null);
                                }
                            }

                            foreach ($matrix as $key => $val) {
                                if (str_starts_with($key, 'fs_')) {
                                    $size = substr($key, 3);
                                    $sizeQtys[$size]['fs'] = $val;
                                } elseif (str_starts_with($key, 'hs_')) {
                                    $size = substr($key, 3);
                                    $sizeQtys[$size]['hs'] = $val;
                                }
                            }

                            foreach ($sizeQtys as $size => $qtys) {
                                $qFs = floatval($qtys['fs'] ?? 0);
                                $qHs = floatval($qtys['hs'] ?? 0);
                                if ($qFs > 0 || $qHs > 0) {
                                    $mqMatch = ['size' => $size];
                                    $mqVal = [
                                        'qty_fs' => $qFs,
                                        'qty_hs' => $qHs,
                                        'total_qty' => $qFs + $qHs,
                                        'color_id' => $rowColorId
                                    ];
                                    if ($hasTasks || $hasIssuedItems) {
                                        $fabricDetail->quantities()->updateOrCreate($mqMatch, $mqVal);
                                    } else {
                                        $fabricDetail->quantities()->create(array_merge($mqMatch, $mqVal));
                                    }
                                    $rowTotal += ($qFs + $qHs);
                                } else {
                                    if ($hasTasks || $hasIssuedItems) {
                                        $fabricDetail->quantities()->where('size', $size)->delete();
                                    }
                                }
                            }
                        }
                        $savedFabricDetailIds[] = $fabricDetail->id;
                        $fabricDetail->update(['row_total' => $rowTotal]);

                        /*  if (isset($issueBackup[$artNo]) && !$hasTasks) {
                            JobCardIssueItem::create(array_merge($issueBackup[$artNo], [
                                'job_card_entry_id' => $jobCard->id,
                                'job_card_article_matrix_id' => $fabricDetail->id,
                                'created_by' => auth()->id(),
                                'updated_by' => auth()->id(),
                             ]));
                        } */
                    }
                }

                if ($id) {
                    $removedFabricDetails = $jobCard->fabricDetails()->where(function($q) {
                        $q->where('is_additional', 0)->orWhereNull('is_additional');
                    })->whereNotIn('id', $savedFabricDetailIds)->get();
                    foreach ($removedFabricDetails as $removedFd) {
                        $removedIssues = JobCardIssueItem::where('job_card_article_matrix_id', $removedFd->id)->get();
                        foreach ($removedIssues as $removedIssue) {
                            $this->revertIssueItemStock($jobCard, $removedIssue, $removedFd);
                            $removedIssue->delete();
                        }
                        $removedFd->quantities()->delete();
                        $removedFd->consumptions()->delete();
                        $removedFd->layMarks()->delete();
                        $removedFd->delete();
                    }
                }

                $baseFabricIds = $jobCard->fabricDetails()
                    ->where(function ($q) {
                        $q->where('is_additional', 0)->orWhereNull('is_additional');
                    })
                    ->pluck('id');
                $actualBaseFs = (float) JobCardMatrixQuantity::whereIn('job_card_fabric_detail_id', $baseFabricIds)->sum('qty_fs');
                $actualBaseHs = (float) JobCardMatrixQuantity::whereIn('job_card_fabric_detail_id', $baseFabricIds)->sum('qty_hs');
                if (($actualBaseFs + $actualBaseHs) > 0) {
                    $jobCard->update([
                        'total_qty_fs' => $actualBaseFs + $existingAddFs,
                        'total_qty_hs' => $actualBaseHs + $existingAddHs,
                        'grand_total_qty' => $actualBaseFs + $actualBaseHs + $existingAddQty,
                    ]);
                }

                if ($request->has('production_stages')) {
                    $jobCard->operations()->delete();
                    foreach ($request->production_stages as $stageData) {
                        if (!empty($stageData['stage_id'])) {
                            $jobCard->operations()->create([
                                'operation_stage_id' => $stageData['stage_id'],
                                'service_provider_id' => $stageData['service_provider_id'] ?? null,
                                'employee_id' => $stageData['employee_id'] ?? null,
                                'assigned_date' => !empty($stageData['issue_date']) ? date('Y-m-d', strtotime($stageData['issue_date'])) : null,
                                'deadline_date' => !empty($stageData['deadline_date']) ? date('Y-m-d', strtotime($stageData['deadline_date'])) : null,
                                'inward_date' => !empty($stageData['inward_date']) ? date('Y-m-d', strtotime($stageData['inward_date'])) : null,
                                'outward_date' => !empty($stageData['outward_date']) ? date('Y-m-d', strtotime($stageData['outward_date'])) : null,
                                'remarks' => $stageData['remarks'] ?? null,
                                'rate' => $stageData['rate'] ?? 0,
                                'total_cost' => ($stageData['rate'] ?? 0) * $jobCard->grand_total_qty,
                            ]);
                        }
                    }
                }

                $this->syncSchedulesFromJobCard($jobCard, $request->production_stages ?? []);

                if ($request->has('fabric_images')) {
                    $uploadPath = public_path('uploads/job_card');
                    if (!file_exists($uploadPath)) {
                        mkdir($uploadPath, 0755, true);
                    }

                    foreach ($request->fabric_images as $index => $files) {
                        if (is_array($files) && count(array_filter($files)) > 0) {
                            $currentArtNo = $request->fabrics[$index]['art_no'] ?? null;

                            if ($id && $currentArtNo) {
                                $oldArtImages = $jobCard->images()->where('art_no', $currentArtNo)->get();
                                foreach ($oldArtImages as $oldImage) {
                                    $oldImagePath = public_path($oldImage->image);
                                    if (file_exists($oldImagePath)) {
                                        unlink($oldImagePath);
                                    }
                                    $oldImage->delete();
                                }
                            }

                            foreach ($files as $file) {
                                if ($file && $file->isValid()) {
                                    $fileName = time() . '_' . uniqid() . '_' . $file->getClientOriginalName();
                                    $file->move($uploadPath, $fileName);
                                    $jobCard->images()->create([
                                        'image' => 'uploads/job_card/' . $fileName,
                                        'art_no' => $currentArtNo
                                    ]);
                                }
                            }
                        }
                    }
                }

                $totalFabricMtr = $jobCard->fabricDetails()->sum('mtr');
                $grandTotalQty = $jobCard->grand_total_qty ?? 0;
                $overallAverage = ($grandTotalQty > 0) ? ($totalFabricMtr / $grandTotalQty) : 0;
                $jobCard->update(['average' => $overallAverage]);
                $this->syncStockDeduction($jobCard, $request->fabrics ?? [], $previousFabricMtrs);

                $this->generateProductionConsumables($jobCard);

                DB::commit();
                return redirect('job_card_entries')->with('success', 'Job Card saved successfully');
            } catch (\Exception $e) {
                DB::rollBack();
                return back()->withInput()->with('danger', 'Error: ' . $e->getMessage());
            }
        }

        $jobCard = $id ? JobCardEntry::with(['cuttingSizeRatios', 'images', 'sizeRatio', 'fabricDetails.quantities', 'fabricDetails.consumptions', 'fabricDetails.layMarks', 'issueItems', 'sleeveMeters', 'operations'])->findOrFail($id) : null;

        $grnImageMap = [];
        if ($jobCard && $jobCard->fabricDetails->isNotEmpty()) {
            $grnImageMap = $this->getGrnImageMapForArtNos($jobCard->fabricDetails->pluck('art_no')->all());
        }
        $allPurchaseOrders = PurchaseOrder::with(['items'])->orderBy('id', 'desc')->get();
        $purchaseOrders = $allPurchaseOrders->filter(function ($po) use ($jobCard) {
            if ($jobCard && $po->id == $jobCard->purchase_order_id) {
                return true;
            }
            if (JobCardEntry::where('purchase_order_id', $po->id)->exists()) {
                return false;
            }
            $hasStock = StockEntry::whereHas('grnEntry.purchaseInvoice', function ($q) use ($po) {
                $q->where('purchase_order_id', $po->id);
            })->exists();

            if (!$hasStock) {
                return false;
            }

            return true;
        });

        $brands = Brand::active()->orderBy('id', 'desc')->get();
        $seasons = Season::active()->orderBy('id', 'desc')->get();
        $processGroups = ProcessGroup::active()->orderBy('id', 'desc')->get();
        $sizeRatios = SizeRatio::active()->orderBy('id', 'desc')->get();
        $employees = User::active()->where('id', '!=', 1)->orderBy('id', 'desc')->get();
        $colors = Color::active()->orderBy('id', 'desc')->get();

        $fits = Fit::active()->orderBy('id', 'desc')->get();
        $pattiTypes = PattiType::active()->orderBy('id', 'desc')->get();
        $collarTypes = CollarType::active()->orderBy('id', 'desc')->get();
        $cuffTypes = CuffType::active()->orderBy('id', 'desc')->get();
        $pocketTypes = PocketType::active()->orderBy('id', 'desc')->get();
        $bottomCuts = BottomCut::active()->orderBy('id', 'desc')->get();
        $cuttingMasters = User::active()->where('id', '!=', 1)->orderBy('id', 'desc')->get();

        $plants = ServiceProvider::active()->orderBy('id', 'desc')->get();
        $storeTypes = StoreType::where('status', 'Active')->orderBy('id', 'desc')->get();
        $operationStages = OperationStage::active()->orderBy('id', 'desc')->get();
        $fabricSizes = \App\Models\FabricSize::active()->orderBy('id','desc')->get();

        $canvasRawMaterials = RawMaterial::with('uom')
            ->active()
            ->where(function ($q) {
                $q->where('name', 'like', '%canvas%')
                  ->orWhere('code', 'like', '%canvas%');
            })
            ->whereHas('uom', function ($q) {
                $q->where('uom_code', 'NOS')
                  ->orWhere('name', 'like', '%NOS%')
                  ->orWhere('name', 'like', '%Nos%')
                  ->orWhere('name', 'like', '%nos%');
            })
            ->orderBy('name', 'asc')
            ->get(['id', 'code', 'name', 'uom_id']);

        if ($canvasRawMaterials->isEmpty()) {
            $canvasRawMaterials = RawMaterial::with('uom')
                ->active()
                ->where(function ($q) {
                    $q->where('name', 'like', '%canvas%')
                      ->orWhere('code', 'like', '%canvas%');
                })
                ->orderBy('name', 'asc')
                ->get(['id', 'code', 'name', 'uom_id']);
        }

        $stageTaskStatus = [];
        if ($jobCard) {
            $tasks = Task::with('stage')->where('job_card_entry_id', $jobCard->id)->where(function($q) {
                $q->where('is_additional', 0)->orWhereNull('is_additional');
            })->get();
            foreach ($tasks as $task) {
                $osId = ($task->stage && $task->stage->operation_stage_id) ? $task->stage->operation_stage_id : $task->stage_id;
                if ($osId) {
                    $stageTaskStatus[$osId] = [
                        'status' => $task->status,
                        'task_no' => $task->task_no,
                    ];
                }
            }
        }
        $hasTasks = $jobCard ? $jobCard->tasks()->where(function($q) { $q->where('is_additional', 0)->orWhereNull('is_additional'); })->exists() : false;
        $hasIssuedItems = $jobCard ? $jobCard->issueItems()->exists() : false;
        $hasProductionReceipts = $jobCard ? \App\Models\ProductionReceipt::where('job_card_id', $jobCard->id)->exists() : false;
        $isFgConverted = $jobCard ? ($jobCard->status === 'Production Completed' || $hasProductionReceipts) : false;
        $styles = Style::where('status', 'Active')->orderBy('style_name')->get();
        return view('job_card_entry/add', compact(
            'jobCard',
            'grnImageMap',
            'purchaseOrders',
            'brands',
            'seasons',
            'processGroups',
            'styles',
            'sizeRatios',
            'employees',
            'fits',
            'pattiTypes',
            'collarTypes',
            'cuffTypes',
            'pocketTypes',
            'bottomCuts',
            'cuttingMasters',
            'plants',
            'storeTypes',
            'operationStages',
            'stageTaskStatus',
            'hasTasks',
            'hasIssuedItems',
            'hasProductionReceipts',
            'isFgConverted',
            'colors',
            'isRestrictedEdit',
            'fabricSizes',
            'canvasRawMaterials'
        ));
    }
    public function view_details($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view_details job-card')) {
            return unauthorizedRedirect();
        }
        $jobCard = JobCardEntry::with(['purchaseOrder.items.rawMaterial', 'brand', 'sizeRatio', 'season', 'processGroup', 'cuttingSizeRatios', 'fabricDetails.quantities', 'fabricDetails.consumptions', 'images', 'sleeveMeters', 'fit', 'pattiType', 'collarType', 'cuffType', 'pocketType', 'bottomCut', 'fabricType', 'issueItems.stockEntryItem', 'issueItems.rawMaterial'])->findOrFail($id);

        $maps = $this->getJobCardMaps($jobCard);
        $artMaterialMap = $maps['artMaterialMap'];
        $artCategoryMap = $maps['artCategoryMap'];
        $artDhotiMap = $maps['artDhotiMap'] ?? [];

        $this->hydrateJobCardGrnImages($jobCard);

        return view('job_card_entry/view_details', compact('jobCard', 'artMaterialMap', 'artCategoryMap', 'artDhotiMap'));
    }

    private function getJobCardMaps($jobCard)
    {
        $artMaterialMap = [];
        $artCategoryMap = [];
        $artDhotiMap = [];

        $fabricArtNos = $jobCard->fabricDetails->pluck('art_no')->map(fn($a) => trim($a))->filter()->unique()->toArray();

        $seIds = [];
        if ($jobCard->stock_entry_ids) {
            $ids = is_array($jobCard->stock_entry_ids) ? $jobCard->stock_entry_ids : json_decode($jobCard->stock_entry_ids, true);
            if ($ids) {
                foreach ($ids as $idStr) {
                    $seIds[] = strpos($idStr, '::') !== false ? explode('::', $idStr)[0] : $idStr;
                }
            }
        }
        if (!empty($seIds)) {
            $stockItems = StockEntryItem::whereIn('stock_entry_id', $seIds)->with(['rawMaterial', 'item', 'storeLocation', 'uom', 'brand'])->get();
            foreach ($stockItems as $si) {
                $trimmedArtNo = trim($si->art_no ?? '');
                if (!$trimmedArtNo) continue;
                if (!isset($artMaterialMap[$trimmedArtNo])) {
                    $artMaterialMap[$trimmedArtNo] = $si->rawMaterial->name ?? ($si->item->name ?? $trimmedArtNo);
                }
                if (!isset($artCategoryMap[$trimmedArtNo])) {
                    if ($si->rawMaterial && $si->rawMaterial->store_category_id) {
                        $artCategoryMap[$trimmedArtNo] = $si->rawMaterial->store_category_id;
                    } elseif ($si->store_category_id) {
                        $artCategoryMap[$trimmedArtNo] = $si->store_category_id;
                    }
                }
                $siBrandName = strtoupper(trim((string) ($si->brand->brand_name ?? '')));
                $siCatId = (int) ($si->store_category_id ?? 0);
                $rmCatId = (int) ($si->rawMaterial->store_category_id ?? 0);
                if ($siCatId === 7 || $rmCatId === 7 || in_array($siBrandName, ['DHOTIS', 'DHOTI'], true)) {
                    $artDhotiMap[$trimmedArtNo] = true;
                }
            }
        }

        if ($jobCard->purchase_order_id) {
            $invoiceIds = PurchaseInvoice::where('purchase_order_id', $jobCard->purchase_order_id)->pluck('id');
            $grnItems = GrnEntryItem::whereIn('grn_entry_id', function ($query) use ($invoiceIds) {
                $query->select('id')->from('grn_entries')->whereIn('purchase_invoice_id', $invoiceIds);
            })->with(['purchaseInvoiceItem.rawMaterial', 'fabricType', 'purchaseInvoiceItem.purchaseOrderItem'])->get();

            foreach ($grnItems as $item) {
                $trimmedArtNo = trim($item->art_no ?? '');
                if (!$trimmedArtNo) continue;
                $name = $item->purchaseInvoiceItem->rawMaterial->name ?? ($item->fabricType->operation_stage_name ?? ($item->fabricType->name ?? null));
                if ($name && !isset($artMaterialMap[$trimmedArtNo])) {
                    $artMaterialMap[$trimmedArtNo] = $name;
                }
                if (!isset($artCategoryMap[$trimmedArtNo])) {
                    $artCategoryMap[$trimmedArtNo] = $item->purchaseInvoiceItem->purchaseOrderItem->store_category_id
                        ?? ($item->purchaseInvoiceItem->rawMaterial->store_category_id
                            ?? ($item->purchaseInvoiceItem->store_category_id ?? 1));
                }
            }

            if ($jobCard->purchaseOrder && $jobCard->purchaseOrder->items) {
                foreach ($jobCard->purchaseOrder->items as $poItem) {
                    $artNo = trim($poItem->rawMaterial->code ?? '');
                    if (!$artNo)
                        continue;

                    if (!isset($artMaterialMap[$artNo])) {
                        $artMaterialMap[$artNo] = $poItem->rawMaterial->name ?? null;
                    }
                    if (!isset($artCategoryMap[$artNo])) {
                        $artCategoryMap[$artNo] = $poItem->store_category_id ?? ($poItem->rawMaterial->store_category_id ?? 1);
                    }
                }
            }
        }

        $missingArtNos = array_diff($fabricArtNos, array_keys($artCategoryMap));
        if (!empty($missingArtNos)) {
            $otherGrnItems = GrnEntryItem::whereIn('art_no', $missingArtNos)->with(['purchaseInvoiceItem.rawMaterial', 'purchaseInvoiceItem.purchaseOrderItem'])->orderBy('id', 'desc')->get();
            foreach ($otherGrnItems as $item) {
                $trimmedArtNo = trim($item->art_no ?? '');
                if (!$trimmedArtNo) continue;
                if (!isset($artCategoryMap[$trimmedArtNo])) {
                    $artCategoryMap[$trimmedArtNo] = $item->purchaseInvoiceItem->purchaseOrderItem->store_category_id
                        ?? ($item->purchaseInvoiceItem->rawMaterial->store_category_id
                            ?? ($item->purchaseInvoiceItem->store_category_id ?? 1));
                }
            }

            foreach ($missingArtNos as $mArtNo) {
                if (!isset($artCategoryMap[$mArtNo])) {
                    $sei = \App\Models\StockEntryItem::where('art_no', $mArtNo)->with('brand')->orderBy('id', 'desc')->first();
                    if ($sei && $sei->store_category_id) {
                        $artCategoryMap[$mArtNo] = $sei->store_category_id;
                    }
                    if ($sei) {
                        $seiBrandName = strtoupper(trim((string) ($sei->brand->brand_name ?? '')));
                        if ((int) ($sei->store_category_id ?? 0) === 7 || in_array($seiBrandName, ['DHOTIS', 'DHOTI'], true)) {
                            $artDhotiMap[$mArtNo] = true;
                        }
                    }

                    $rm = RawMaterial::where('code', $mArtNo)->orWhere('name', $mArtNo)->first();
                    if ($rm) {
                        if (!isset($artCategoryMap[$mArtNo])) {
                            $artCategoryMap[$mArtNo] = $rm->store_category_id ?? 1;
                        }
                        if ((int) ($rm->store_category_id ?? 0) === 7) {
                            $artDhotiMap[$mArtNo] = true;
                        }
                        if (!isset($artMaterialMap[$mArtNo]))
                            $artMaterialMap[$mArtNo] = $rm->name;
                    }
                }
            }
        }

        $isCanvas = false;
        if ($jobCard->brand && in_array(strtoupper(trim($jobCard->brand->brand_name)), ['CANVAS ACCESSORIES', 'CANVAS ACCESSORIES (CAS)'])) {
            $isCanvas = true;
        }

        foreach ($jobCard->fabricDetails as $detail) {
            $trimmedArt = trim($detail->art_no ?? '');
            if (!$trimmedArt) continue;
            if ($isCanvas) {
                $artCategoryMap[$trimmedArt] = 2;
            } elseif (!isset($artCategoryMap[$trimmedArt])) {
                if ($detail->fs_qty > 0 || $detail->hs_qty > 0 || $detail->quantities->sum('qty_fs') > 0 || $detail->quantities->sum('qty_hs') > 0) {
                    $artCategoryMap[$trimmedArt] = 1;
                }
            }
        }

        return ['artMaterialMap' => $artMaterialMap, 'artCategoryMap' => $artCategoryMap, 'artDhotiMap' => $artDhotiMap];
    }

    private function getJobCardMrpMap($jobCard)
    {
        $artMrpMap = [];
        $allArtNos = [];
        foreach ($jobCard->fabricDetails as $fd) {
            if ($fd->art_no) $allArtNos[] = trim($fd->art_no);
            if ($fd->fg_art_no) $allArtNos[] = trim($fd->fg_art_no);
        }
        $allArtNos = array_values(array_unique(array_filter($allArtNos)));

        if (!empty($allArtNos)) {
            $prices = \App\Models\ItemPrice::where('status', 'Active')
                ->where(function($q) use ($allArtNos) {
                    $q->whereIn('art_no', $allArtNos);
                    foreach ($allArtNos as $art) {
                        $clean = str_replace([' ', '-'], '', $art);
                        $q->orWhereRaw("REPLACE(REPLACE(art_no, ' ', ''), '-', '') = ?", [$clean]);
                    }
                })
                ->orderByRaw("CASE WHEN size = '38' THEN 0 WHEN size IS NULL THEN 1 ELSE 2 END")
                ->orderBy('effective_from', 'desc')
                ->get();

            $formatPrice = function($rec) use ($jobCard) {
                if ($rec) {
                    $val = (float)($rec->selling_price > 0 ? $rec->selling_price : ($rec->mrp ?? 0));
                    if ($val > 0) {
                        return (fmod($val, 1) == 0) ? (string)(int)$val : number_format($val, 2);
                    }
                }
                if (!empty($jobCard->mrp) && (float)$jobCard->mrp > 0) {
                    $val = (float)$jobCard->mrp;
                    return (fmod($val, 1) == 0) ? (string)(int)$val : number_format($val, 2);
                }
                return '-';
            };

            foreach ($allArtNos as $art) {
                $cleanArt = str_replace([' ', '-'], '', $art);
                $artPrices = $prices->filter(function($p) use ($art, $cleanArt) {
                    return trim($p->art_no) === $art || str_replace([' ', '-'], '', $p->art_no) === $cleanArt;
                });

                // FS Price (prefer -FS or -F/S, else neutral code, size 38 first)
                $fsPriceRecord = $artPrices->first(function($p) {
                    $code = strtoupper($p->finished_item_code ?? '');
                    return str_ends_with($code, '-FS') || str_ends_with($code, 'FS') || str_ends_with($code, '-F/S') || str_ends_with($code, 'F/S');
                }) ?: $artPrices->first(function($p) {
                    $code = strtoupper($p->finished_item_code ?? '');
                    return !str_ends_with($code, '-HS') && !str_ends_with($code, 'HS') && !str_ends_with($code, '-H/S') && !str_ends_with($code, 'H/S');
                });

                // HS Price (prefer -HS or -H/S, else neutral code, size 38 first)
                $hsPriceRecord = $artPrices->first(function($p) {
                    $code = strtoupper($p->finished_item_code ?? '');
                    return str_ends_with($code, '-HS') || str_ends_with($code, 'HS') || str_ends_with($code, '-H/S') || str_ends_with($code, 'H/S');
                }) ?: $artPrices->first(function($p) {
                    $code = strtoupper($p->finished_item_code ?? '');
                    return !str_ends_with($code, '-FS') && !str_ends_with($code, 'FS') && !str_ends_with($code, '-F/S') && !str_ends_with($code, 'F/S');
                });

                $artMrpMap[$art] = [
                    'fs' => $formatPrice($fsPriceRecord),
                    'hs' => $formatPrice($hsPriceRecord),
                ];
            }
        }

        return $artMrpMap;
    }

    public function view_jc_item($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('issue-item job-card')) {
            return unauthorizedRedirect();
        }
        $jobCard = JobCardEntry::with(['brand', 'issueStore', 'fabricDetails.quantities', 'fabricDetails.consumptions', 'fabricDetails.layMarks', 'purchaseOrder.items.rawMaterial.uom', 'purchaseOrder.supplier', 'purchaseOrder.items.uom', 'purchaseOrder.items.brand', 'purchaseOrder.items.style', 'issueItems', 'sleeveMeters', 'operations', 'cuttingSizeRatios'])->findOrFail($id);
        $issueItemMap = $jobCard->issueItems->keyBy('job_card_article_matrix_id');
        $invoiceIds = PurchaseInvoice::where('purchase_order_id', $jobCard->purchase_order_id)->pluck('id');
        $grnItems = GrnEntryItem::whereIn('grn_entry_id', function ($query) use ($invoiceIds) {
            $query->select('id')->from('grn_entries')->whereIn('purchase_invoice_id', $invoiceIds);
        })->with(['purchaseInvoiceItem.rawMaterial.uom', 'purchaseInvoiceItem.uom', 'purchaseInvoiceItem.purchaseOrderItem.fabricWidth', 'fabricType', 'storeLocation'])->get();

        $seIds = [];
        if ($jobCard->stock_entry_ids) {
            $ids = json_decode($jobCard->stock_entry_ids, true);
            if ($ids) {
                foreach ($ids as $idStr) {
                    $seIds[] = strpos($idStr, '::') !== false ? explode('::', $idStr)[0] : $idStr;
                }
            }
        }

        $artMaterialMap = [];
        $artLocationMap = [];
        $artUomMap = [];
        $artPriceMap = [];

        if (!empty($seIds)) {
            $stockItems = StockEntryItem::whereIn('stock_entry_id', $seIds)->with(['rawMaterial', 'item', 'storeLocation', 'uom'])->get();

            foreach ($stockItems as $si) {
                if (!isset($artMaterialMap[$si->art_no])) {
                    $artMaterialMap[$si->art_no] = $si->rawMaterial->name ?? ($si->item->name ?? $si->art_no);
                }
                if ($si->storeLocation && !isset($artLocationMap[$si->art_no])) {
                    $artLocationMap[$si->art_no] = $si->storeLocation->store_location;
                }
                if ($si->uom && !isset($artUomMap[$si->art_no])) {
                    $artUomMap[$si->art_no] = $si->uom->uom_code;
                }
                if ($si->price > 0 && !isset($artPriceMap[$si->art_no])) {
                    $artPriceMap[$si->art_no] = $si->price;
                }

                if ($si->rawMaterial) {
                    $artCategoryMap[$si->art_no] = $si->rawMaterial->store_category_id;
                    $artRawMaterialIdMap[$si->art_no] = $si->rawMaterial->id;
                }
            }
        }

        foreach ($grnItems as $item) {
            $name = $item->purchaseInvoiceItem->rawMaterial->name ?? ($item->fabricType->name ?? null);
            if ($name && !isset($artMaterialMap[$item->art_no])) {
                $artMaterialMap[$item->art_no] = $name;
            }
            if ($item->storeLocation && !isset($artLocationMap[$item->art_no])) {
                $artLocationMap[$item->art_no] = $item->storeLocation->store_location;
            }

            $rate = $item->purchaseInvoiceItem->rate ?? ($item->rate ?? 0);
            if ($rate > 0 && !isset($artPriceMap[$item->art_no])) {
                $artPriceMap[$item->art_no] = $rate;
            }

            $uom = $item->purchaseInvoiceItem->uom->uom_code ?? ($item->purchaseInvoiceItem->rawMaterial->uom->uom_code ?? null);
            if (!$uom) {
                $rm = RawMaterial::where('code', $item->art_no)->first();
                $uom = $rm->uom->uom_code ?? null;
            }
            if ($uom && !isset($artUomMap[$item->art_no])) {
                $artUomMap[$item->art_no] = $uom;
            }

            $rm = $item->purchaseInvoiceItem->rawMaterial ?? null;
            if ($rm) {
                $artCategoryMap[$item->art_no] = $rm->store_category_id;
                $artRawMaterialIdMap[$item->art_no] = $rm->id;
            }
        }

        $allArtNos = array_unique(array_merge(
            array_keys($artMaterialMap),
            $jobCard->fabricDetails->pluck('art_no')->toArray()
        ));

        $missingArtNos = array_diff($allArtNos, array_keys($artCategoryMap));
        if (!empty($missingArtNos)) {
            $fallbackRms = RawMaterial::whereIn('code', $missingArtNos)->orWhereIn('name', $missingArtNos)->get();
            foreach ($fallbackRms as $rm) {
                if (!isset($artCategoryMap[$rm->code]))
                    $artCategoryMap[$rm->code] = $rm->store_category_id;
                if (!isset($artRawMaterialIdMap[$rm->code]))
                    $artRawMaterialIdMap[$rm->code] = $rm->id;
                if (!isset($artCategoryMap[$rm->name]))
                    $artCategoryMap[$rm->name] = $rm->store_category_id;
                if (!isset($artRawMaterialIdMap[$rm->name]))
                    $artRawMaterialIdMap[$rm->name] = $rm->id;
            }
        }

        $standardConsumptions = StandardConsumption::whereIn('raw_material_id', array_values($artRawMaterialIdMap))->active()->get()->keyBy('raw_material_id');

        $allJobCardMatrix = JobCardMatrixQuantity::whereIn('job_card_fabric_detail_id', $jobCard->fabricDetails->pluck('id'))->get();
        $availableSizes = $allJobCardMatrix->pluck('size')->unique()->sort('compareSizes')->values();
        
        $sizeSleeveOptions = [];
        foreach ($availableSizes as $sz) {
            $matchingMq = $allJobCardMatrix->where('size', $sz);
            $fsCount = $matchingMq->where('qty_fs', '>', 0)->count();
            $hsCount = $matchingMq->where('qty_hs', '>', 0)->count();
            if ($fsCount > 0) {
                $sizeSleeveOptions[] = [
                    'size' => $sz,
                    'sleeve' => 'F/S',
                    'label' => "$sz - F/S",
                    'full_label' => "Size: $sz (Full Sleeve)",
                    'art_count' => $fsCount,
                    'total_qty' => (float)$matchingMq->sum('qty_fs')
                ];
            }
            if ($hsCount > 0) {
                $sizeSleeveOptions[] = [
                    'size' => $sz,
                    'sleeve' => 'H/S',
                    'label' => "$sz - H/S",
                    'full_label' => "Size: $sz (Half Sleeve)",
                    'art_count' => $hsCount,
                    'total_qty' => (float)$matchingMq->sum('qty_hs')
                ];
            }
        }

        $maps = $this->getJobCardMaps($jobCard);
        $artDhotiMap = $maps['artDhotiMap'] ?? [];
        foreach ($maps['artCategoryMap'] ?? [] as $k => $v) {
            if (!isset($artCategoryMap[$k])) {
                $artCategoryMap[$k] = $v;
            }
        }
        foreach ($maps['artMaterialMap'] ?? [] as $k => $v) {
            if (!isset($artMaterialMap[$k])) {
                $artMaterialMap[$k] = $v;
            }
        }

        return view('job_card_entry/view_jc_item', compact('jobCard', 'artMaterialMap', 'artLocationMap', 'artUomMap', 'artPriceMap', 'issueItemMap', 'artCategoryMap', 'artRawMaterialIdMap', 'standardConsumptions', 'sizeSleeveOptions', 'artDhotiMap'));
    }

    public function issue_items(Request $request, $id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('issue-item job-card')) {
            return unauthorizedRedirect();
        }
        $jobCard = JobCardEntry::with(['purchaseOrder.items.style', 'purchaseOrder.items.rawMaterial', 'item.style', 'brand'])->findOrFail($id);
        $oldData = $jobCard->load('issueItems')->toArray();

        if ($request->isMethod('post')) {
            $seIds = [];
            if ($jobCard->stock_entry_ids) {
                $decoded = json_decode($jobCard->stock_entry_ids, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $cid) {
                        $seIds[] = strpos($cid, '::') !== false ? explode('::', $cid)[0] : $cid;
                    }
                }
            }
            $seIds = array_unique($seIds);

            DB::beginTransaction();
            try {
                if ($request->items) {
                    $existingItems = JobCardIssueItem::where('job_card_entry_id', $jobCard->id)->get();
                    $updatedItems = [];
                    $totalIssuedFabric = 0;
                    foreach ($request->items as $matrixId => $itemData) {
                        $matrix = JobCardFabricDetail::find($matrixId);
                        if (!$matrix)
                            continue;
                        $artNo = trim($matrix->art_no ?? '');

                        $qtyIssue = floatval($itemData['qty_issue'] ?? 0);
                        $qtyUsed = floatval($itemData['qty_used'] ?? 0);
                        $qtyAdjusted = floatval($itemData['qty_adjusted'] ?? 0);
                        $qtyWastage = floatval($itemData['qty_wastage'] ?? 0);
                        $totalToDeduct = $qtyUsed + $qtyWastage;
                        $totalIssuedFabric += $totalToDeduct;

                        $existingItem = $existingItems->first(function ($item) use ($matrixId) {
                            return $item->job_card_article_matrix_id == $matrixId;
                        });

                        // Stock is already deducted when saving Quantity Issued on the Job Card.
                        // Issue Item only tracks usage, wastage, costing, and barcodes without modifying qty_out.
                        $firstStockItemId = $existingItem->stock_entry_item_id ?? null;
                        $unitPrice = !empty($itemData['unit_price']) ? floatval($itemData['unit_price']) : 0;

                        if ($unitPrice <= 0 && $existingItem && floatval($existingItem->unit_price ?? 0) > 0) {
                            $unitPrice = floatval($existingItem->unit_price);
                        }

                        if (!$firstStockItemId && $artNo) {
                            $targetSeId = $matrix->stock_entry_id ?? null;
                            $lookupQuery = StockEntryItem::where('stock_type', 'raw_material');
                            if ($targetSeId) {
                                $lookupQuery->where('stock_entry_id', $targetSeId);
                            } elseif (!empty($seIds)) {
                                $lookupQuery->whereIn('stock_entry_id', $seIds);
                            }
                            $lookupQuery->where(function ($q) use ($artNo) {
                                $q->where('art_no', $artNo)
                                    ->orWhereHas('grnEntryItem', function ($q2) use ($artNo) {
                                        $q2->where('art_no', $artNo); })
                                    ->orWhereHas('rawMaterial', function ($q2) use ($artNo) {
                                        $q2->where('code', $artNo)->orWhere('name', $artNo); })
                                    ->orWhereHas('grnEntryItem.purchaseInvoiceItem.purchaseOrderItem', function ($q2) use ($artNo) {
                                        $q2->where('art_no', $artNo); });
                            });
                            $matchedStockItem = $lookupQuery->orderBy('id', 'asc')->first();
                            if ($matchedStockItem) {
                                $firstStockItemId = $matchedStockItem->id;
                                if ($unitPrice <= 0) {
                                    $unitPrice = floatval($matchedStockItem->price ?? 0);
                                }
                            }
                        } elseif ($unitPrice <= 0 && $firstStockItemId) {
                            $matchedStockItem = StockEntryItem::find($firstStockItemId);
                            $unitPrice = floatval($matchedStockItem->price ?? 0);
                        }

                        $producedQty = floatval($itemData['produced_qty'] ?? 0);
                        $totalCost = $totalToDeduct * $unitPrice;
                        $costPerPc = ($producedQty > 0) ? ($totalCost / $producedQty) : 0;

                        $matrixFgArtNo = !empty($matrix->fg_art_no) ? trim((string)$matrix->fg_art_no) : '';
                        $effectiveArtNo = ($matrixFgArtNo !== '' && $matrixFgArtNo !== 'null' && $matrixFgArtNo !== 'NULL') ? $matrixFgArtNo : $artNo;

                        $isStringArtNo = false;
                        $cleanedArtNo = '';
                        if ($effectiveArtNo) {
                            if (preg_match('/^([a-zA-Z\s]+)(?:-|_\s*)?(\d{1,2})$/', trim($effectiveArtNo), $m)) {
                                $isStringArtNo = true;
                                $cleanedArtNo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $m[1])) . str_pad((string)(int)$m[2], 2, '0', STR_PAD_LEFT);
                            } else {
                                $hasAlpha = preg_match('/[a-zA-Z]/', $effectiveArtNo);
                                $matchesExistingPattern = preg_match('/^([a-zA-Z]*)(\d+)(?:-(\d+))?$/', $effectiveArtNo);
                                if ($hasAlpha && !$matchesExistingPattern) {
                                    $isStringArtNo = true;
                                    $cleanedArtNo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $effectiveArtNo));
                                }
                            }
                        }

                        if ($isStringArtNo) {
                            $barcodeNo = 'BC' . $cleanedArtNo . '0000';
                        } else {
                            preg_match('/([a-zA-Z]*)(\d+)(?:-(\d+))?/', $effectiveArtNo, $matches);
                            $numericBase = $matches[2] ?? '';
                            $suffix = $matches[3] ?? '1';
                            $formattedSuffix = str_pad((string)(int)$suffix, 2, '0', STR_PAD_LEFT);

                            if ($numericBase === '') {
                                throw new \Exception("Art No is required to generate barcodes! Please enter a valid Art No in Fabric / Article details.");
                            }
                            $formattedSize = "00"; 
                            $sleeveCode = "00";

                            $barcodeNo = 'BC' . $numericBase . $formattedSuffix . $formattedSize . $sleeveCode;
                        }

                        $qrData = [
                            'sku' => $barcodeNo,
                            'jc_no' => $jobCard->job_card_no,
                            'art_no' => $effectiveArtNo,
                            'material' => $artMaterialMap[$artNo] ?? $artNo,
                            'qty' => $qtyUsed,
                            'uom' => $artUomMap[$artNo] ?? '',
                            'brand' => $jobCard->brand->brand_name ?? '',
                            'date' => date('Y-m-d')
                        ];

                        $data = [
                            'job_card_entry_id' => $jobCard->id,
                            'job_card_article_matrix_id' => $matrixId,
                            'qty_issue' => $qtyIssue,
                            'qty_adjusted' => $qtyAdjusted,
                            'qty_wastage' => $itemData['qty_wastage'] ?? 0,
                            'qty_used' => $qtyUsed,
                            'bit' => $itemData['bit'] ?? 0,
                            'balance' => $itemData['balance'] ?? 0,
                            'average' => $itemData['average'] ?? 0,
                            'produced_qty' => $producedQty,
                            'unit_price' => $unitPrice,
                            'total_cost' => $totalCost,
                            'cost_per_pc' => $costPerPc,
                            'stock_entry_item_id' => $firstStockItemId ?? null,
                            'raw_material_id' => ($firstStockItemId ? StockEntryItem::find($firstStockItemId)->raw_material_id : null),
                            'updated_by' => auth()->id(),
                            'barcode_no' => $barcodeNo,
                            'qrcode_data' => json_encode($qrData),
                        ];

                        $match = [
                            'job_card_entry_id' => $jobCard->id,
                            'job_card_article_matrix_id' => $matrixId,
                        ];
                        
                        $checkExisting = JobCardIssueItem::where($match)->first();
                        if (!$checkExisting) {
                            $data['created_by'] = auth()->id();
                        }

                        JobCardIssueItem::updateOrCreate($match, $data);

                        $maps = $this->getJobCardMaps($jobCard);
                        $artCategoryMap = $maps['artCategoryMap'];
                        $artDhotiMap = $maps['artDhotiMap'] ?? [];
                        $trimmedArtNo = trim((string) $artNo);
                        $isFabric = (($artCategoryMap[$trimmedArtNo] ?? 1) == 1) || (($artCategoryMap[$trimmedArtNo] ?? 1) == 7) || !empty($artDhotiMap[$trimmedArtNo]);

                        if ($isFabric) {
                        $matrixQuantities = JobCardMatrixQuantity::where('job_card_fabric_detail_id', $matrixId)->get();
                        $brand = $jobCard->brand;

                        $style = null;
                        if ($firstStockItemId) {
                            $stockItem = StockEntryItem::with(['style', 'grnEntryItem.purchaseInvoiceItem.purchaseOrderItem.style'])->find($firstStockItemId);
                            $style = $stockItem->style ?? ($stockItem->grnEntryItem->purchaseInvoiceItem->purchaseOrderItem->style ?? null);
                        }

                        if (!$style && $artNo) {
                            $otherStockItem = StockEntryItem::with('style')->where('art_no', $artNo)->whereNotNull('style_id')->first();
                            $style = $otherStockItem->style ?? null;
                        }

                        if (!$style) {
                            $allPOItems = $jobCard->purchaseOrder?->items;
                            if (!$allPOItems && $artNo) {
                                $grnItem = \App\Models\GrnEntryItem::where('art_no', $artNo)->whereHas('purchaseInvoiceItem.purchaseOrderItem')->first();
                                $allPOItems = $grnItem?->purchaseInvoiceItem?->purchaseOrderItem?->purchaseOrder?->items;
                            }
                            $matchingPOItem = $allPOItems ? (
                                $allPOItems->where('store_category_id', 1)->whereNotNull('style_id')->first() 
                                ?: $allPOItems->whereNotNull('style_id')->first() 
                                ?: $allPOItems->first()
                            ) : null;
                            $style = $matchingPOItem->style ?? ($allPOItems?->whereNotNull('style_id')->first()?->style ?? null);
                        }

                        if (!$style) {
                            $style = $jobCard->item->style ?? null;
                        }

                        // Convert STRIPED (STD) to CHECKED (CKD) because stripes are priced and categorized under CHECKED
                        if ($style && (strtoupper(trim($style->code ?? '')) === 'STD' || stripos($style->style_name ?? '', 'STRIPED') !== false || ($style->id ?? 0) == 4)) {
                            $checkedStyle = \App\Models\Style::where('code', 'CKD')->orWhere('style_name', 'CHECKED')->first();
                            if ($checkedStyle) {
                                $style = $checkedStyle;
                            }
                        }

                        $missingPrices = [];

                        foreach ($matrixQuantities as $mq) {
                            $sizeCode = is_numeric($mq->size) ? str_pad($mq->size, 2, '0', STR_PAD_LEFT) : '00';

                            if ($isStringArtNo) {
                                $cleanSize = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $mq->size));
                                $barcodeFS = 'BC' . $cleanedArtNo . $cleanSize . '01';
                                $barcodeHS = 'BC' . $cleanedArtNo . $cleanSize . '02';
                            } else {
                                $barcodeFS = 'BC' . $numericBase . $formattedSuffix . $sizeCode . '01';
                                $barcodeHS = 'BC' . $numericBase . $formattedSuffix . $sizeCode . '02';
                            }

                            if ($mq->qty_fs > 0) {
                                $itemCodeFS = implode('-', array_filter([trim($brand->code ?? ''), trim($style->code ?? ''), 'FS'], function($v) { return $v !== ''; }));
                                $itemNameFS = trim(($brand->brand_name ?? '') . ' ' . ($style->style_name ?? '') . ' F/S');
                                
                                $cleanEffectiveArtNo = trim($effectiveArtNo);
                                $cleanNoHyphenFS = str_replace([' ', '-'], '', $cleanEffectiveArtNo);
                                $priceExistsFS = \App\Models\ItemPrice::where('status', 'Active')
                                    ->where('finished_item_code', $itemCodeFS)
                                    ->where(function($q) use ($cleanEffectiveArtNo, $cleanNoHyphenFS) {
                                        $q->where('art_no', $cleanEffectiveArtNo)
                                          ->orWhereRaw("REPLACE(art_no, ' ', '') = ?", [str_replace(' ', '', $cleanEffectiveArtNo)])
                                          ->orWhereRaw("REPLACE(REPLACE(art_no, ' ', ''), '-', '') = ?", [$cleanNoHyphenFS]);
                                    })
                                    ->where(function($q) use ($mq) {
                                        $q->where('size', $mq->size)->orWhereNull('size')->orWhere('size', '');
                                    })
                                    ->whereDate('effective_from', '<=', now())
                                    ->exists();
                                
                                if (!$priceExistsFS) {
                                    $missingPrices[] = [
                                        'item_name' => $itemNameFS,
                                        'finished_item_code' => $itemCodeFS,
                                        'art_no' => $effectiveArtNo,
                                        'size' => $mq->size,
                                        'sleeve' => 'F/S'
                                    ];
                                }

                                BarcodeMaster::updateOrCreate(
                                    ['barcode_no' => $barcodeFS],
                                    [
                                        'job_card_entry_id' => $jobCard->id,
                                        'item_code' => $itemCodeFS,
                                        'art_no' => $effectiveArtNo,
                                        'item_name' => $itemNameFS,
                                        'sleeve_type' => 'F/S',
                                        'size' => $mq->size,
                                        'quantity' => $mq->qty_fs,
                                        'brand_id' => $jobCard->brand_id,
                                        'style_id' => $style->id ?? null,
                                        'lot_no' => $jobCard->job_card_no,
                                        'color_id' => $mq->color_id,
                                        'fabric_type_id' => $jobCard->fabric_type_id
                                    ]
                                );
                            }

                            // Create/Update for Half Sleeve (H/S)
                            if ($mq->qty_hs > 0) {
                                $itemCodeHS = implode('-', array_filter([trim($brand->code ?? ''), trim($style->code ?? ''), 'HS'], function($v) { return $v !== ''; }));
                                $itemNameHS = trim(($brand->brand_name ?? '') . ' ' . ($style->style_name ?? '') . ' H/S');

                                $cleanEffectiveArtNo = trim($effectiveArtNo);
                                $cleanNoHyphenHS = str_replace([' ', '-'], '', $cleanEffectiveArtNo);
                                $priceExistsHS = \App\Models\ItemPrice::where('status', 'Active')
                                    ->where('finished_item_code', $itemCodeHS)
                                    ->where(function($q) use ($cleanEffectiveArtNo, $cleanNoHyphenHS) {
                                        $q->where('art_no', $cleanEffectiveArtNo)
                                          ->orWhereRaw("REPLACE(art_no, ' ', '') = ?", [str_replace(' ', '', $cleanEffectiveArtNo)])
                                          ->orWhereRaw("REPLACE(REPLACE(art_no, ' ', ''), '-', '') = ?", [$cleanNoHyphenHS]);
                                    })
                                    ->where(function($q) use ($mq) {
                                        $q->where('size', $mq->size)->orWhereNull('size')->orWhere('size', '');
                                    })
                                    ->whereDate('effective_from', '<=', now())
                                    ->exists();

                                if (!$priceExistsHS) {
                                    $missingPrices[] = [
                                        'item_name' => $itemNameHS,
                                        'finished_item_code' => $itemCodeHS,
                                        'art_no' => $effectiveArtNo,
                                        'size' => $mq->size,
                                        'sleeve' => 'H/S'
                                    ];
                                }

                                BarcodeMaster::updateOrCreate(
                                    ['barcode_no' => $barcodeHS],
                                    [
                                        'job_card_entry_id' => $jobCard->id,
                                        'item_code' => $itemCodeHS,
                                        'art_no' => $effectiveArtNo,
                                        'item_name' => $itemNameHS,
                                        'sleeve_type' => 'H/S',
                                        'size' => $mq->size,
                                        'quantity' => $mq->qty_hs,
                                        'brand_id' => $jobCard->brand_id,
                                        'style_id' => $style->id ?? null,
                                        'lot_no' => $jobCard->job_card_no,
                                        'color_id' => $mq->color_id,
                                        'fabric_type_id' => $jobCard->fabric_type_id
                                    ]
                                );
                            }
                        }

                        if (!empty($missingPrices)) {
                            DB::rollBack();
                            if ($request->ajax()) {
                                return response()->json([
                                    'success' => false,
                                    'error_type' => 'missing_prices',
                                    'missing_prices' => array_values(array_unique($missingPrices, SORT_REGULAR)),
                                    'message' => 'Missing pricing for generated items.'
                                ]);
                            }
                            return back()->with('danger', 'Missing pricing for generated items.');
                        }
                        }

                        $updatedItems[$matrixId] = [
                            'id' => $existingItem ? $existingItem->id : JobCardIssueItem::where('job_card_entry_id', $jobCard->id)->where('job_card_article_matrix_id', $matrixId)->first()->id,
                            'unit_price' => number_format($unitPrice, 2, '.', ''),
                            'total_cost' => number_format($totalCost, 2, '.', ''),
                            'cost_per_pc' => number_format($costPerPc, 2, '.', ''),
                        ];
                    }
                    $totalFabricMtr = $jobCard->fabricDetails()->sum('mtr');
                    $grandTotalQty = $jobCard->grand_total_qty ?? 0;
                    $overallAverage = ($grandTotalQty > 0) ? ($totalFabricMtr / $grandTotalQty) : 0;

                    $totalPrice = 0;
                    foreach ($updatedItems as $matrixId => $itemData) {
                        if (isset($itemData['cost_per_pc'])) {
                            $totalPrice += floatval($itemData['cost_per_pc']);
                        }
                    }

                    $jobCard->update([
                        'average' => $overallAverage,
                        'price_fs' => $totalPrice,
                        'price_hs' => 0
                    ]);
                }
                $newData = $jobCard->fresh(['issueItems'])->toArray();
                addLog('update', 'Job Card Issue Items', 'job_card_entries', $id, $oldData, $newData);
                DB::commit();
                if ($request->ajax()) {
                    return response()->json([
                        'success' => true,
                        'message' => 'Item updated and stock deducted successfully',
                        'updated_items' => $updatedItems ?? [],
                        'total_price' => $totalPrice ?? $jobCard->price_fs
                    ]);
                }
                return redirect('job_card_entries')->with('success', 'Issue Items saved successfully');
            } catch (\Exception $e) {
                DB::rollBack();
                if ($request->ajax()) {
                    return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
                }
                return back()->with('danger', 'Error: ' . $e->getMessage());
            }
        }
    }

    /**
     * Get available stock meters for a given raw material / fabric Art No
     */
    public static function getAvailableStockForArtNo($artNo, $stockEntryId = null)
    {
        $artNo = trim($artNo);
        if (!$artNo) return 0.0;

        $query = StockEntryItem::where('stock_type', 'raw_material')
            ->whereRaw('(qty_in - COALESCE(qty_out, 0)) > 0');
        if ($stockEntryId) {
            $query->where(function($sq) use ($stockEntryId) {
                $sq->where('stock_entry_id', $stockEntryId)
                   ->orWhere('id', $stockEntryId);
            });
        }
        $query->where(function ($q) use ($artNo) {
            $q->where('art_no', $artNo)
                ->orWhereHas('grnEntryItem', function ($q2) use ($artNo) {
                    $q2->where('art_no', $artNo);
                })
                ->orWhereHas('rawMaterial', function ($q2) use ($artNo) {
                    $q2->where('code', $artNo)->orWhere('name', $artNo);
                })
                ->orWhereHas('grnEntryItem.purchaseInvoiceItem.purchaseOrderItem', function ($q2) use ($artNo) {
                    $q2->where('art_no', $artNo);
                });
        });

        $items = $query->select('id', 'qty_in', 'qty_out')->get();
        $priorShortages = \App\Services\FabricStockAdjustmentService::getPriorShortagesByStockItemIds($items->pluck('id')->all());
        $total = $items->sum(function ($it) use ($priorShortages) {
            $shortage = (float) ($priorShortages[$it->id] ?? 0.0);
            return max(0, round((float) $it->qty_in - (float) ($it->qty_out ?? 0) - $shortage, 2));
        });

        return round(floatval($total), 2);
    }

    /**
     * Display Additional Quantity / Supplementary Cutting Page
     */
    public function additional_qty($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('issue-item job-card') && !auth()->user()->can('edit job-card')) {
            return unauthorizedRedirect();
        }

        $jobCard = JobCardEntry::with([
            'brand',
            'style',
            'item',
            'serviceProvider',
            'sizeRatio',
            'cuttingSizeRatios',
            'fabricDetails.quantities',
            'fabricDetails.layMarks',
            'fabricDetails.consumptions',
            'fabricDetails.stockEntry',
            'operations.operationStage',
            'operations.serviceProvider',
            'images'
        ])->findOrFail($id);

        if (str_contains(strtolower($jobCard->status ?? ''), 'complet')) {
            return redirect('job_card_entries')->with('warning', 'Cannot add or edit Additional Quantity for a Completed Job Card.');
        }

        $plants = ServiceProvider::active()->orderBy('id', 'desc')->get();
        if ($plants->isEmpty()) {
            $plants = ServiceProvider::all();
        }
        $operationStages = OperationStage::active()->orderBy('id', 'desc')->get();
        if ($operationStages->isEmpty()) {
            $operationStages = OperationStage::orderBy('id', 'desc')->get();
        }
        $fabricSizes = \App\Models\FabricSize::active()->orderBy('id','desc')->get();
        if ($fabricSizes->isEmpty()) {
            $fabricSizes = \App\Models\FabricSize::all();
        }

        $sizes = [];
        if ($jobCard->sizeRatio && $jobCard->sizeRatio->size) {
            $sizes = array_values(array_filter(array_map('trim', explode(',', $jobCard->sizeRatio->size))));
        }
        if (empty($sizes) && $jobCard->cuttingSizeRatios && $jobCard->cuttingSizeRatios->count() > 0) {
            $sizes = $jobCard->cuttingSizeRatios->pluck('size')->unique()->toArray();
        }
        if (empty($sizes)) {
            $sizes = ['36', '38', '40', '42', '44', '46', '48', '50'];
        }
        if (!empty($sizes)) {
            usort($sizes, function($a, $b) {
                if (is_numeric($a) && is_numeric($b)) {
                    return (float)$a <=> (float)$b;
                }
                return strnatcasecmp($a, $b);
            });
        }

        $additionalBatches = $jobCard->fabricDetails->where('is_additional', 1)->values();

        $editingBatch = null;
        $editingBatchGroup = collect();
        $batchIndex = null;
        if (request()->has('batch_id')) {
            $editingBatch = $additionalBatches->where('id', request('batch_id'))->first();
            if ($editingBatch) {
                $batchNo = $editingBatch->additional_batch_no;
                $editingBatchGroup = $additionalBatches->filter(function($f) use ($batchNo, $editingBatch) {
                    return $batchNo ? ($f->additional_batch_no == $batchNo) : ($f->id == $editingBatch->id);
                })->values();

                if ($editingBatchGroup->contains(fn($b) => $b->isPostedToWarehouse())) {
                    return redirect()->route('job_card_entries.additional_qty_view', ['id' => $jobCard->id, 'batch_id' => $editingBatch->id])
                        ->with('info', 'This batch has already been posted to the warehouse and is opened in View Details mode.');
                }
                $batchIndex = $batchNo ?? ($additionalBatches->search(fn($b) => $b->id == $editingBatch->id) + 1);
            }
        }

        $stageTaskStatus = [];
        $taskQuery = Task::with('stage')->where('job_card_entry_id', $jobCard->id);
        if ($editingBatch) {
            $targetBatchIds = $editingBatchGroup->isNotEmpty() ? $editingBatchGroup->pluck('id')->toArray() : [$editingBatch->id];
            $taskQuery->whereIn('job_card_fabric_detail_id', $targetBatchIds);
        } else {
            $taskQuery->where('is_additional', 1);
        }
        $tasks = $taskQuery->get();
        foreach ($tasks as $task) {
            $osId = ($task->stage && $task->stage->operation_stage_id) ? $task->stage->operation_stage_id : $task->stage_id;
            if ($osId) {
                $stageTaskStatus[$osId] = [
                    'status' => $task->status,
                    'task_no' => $task->task_no,
                ];
            }
        }
        $jobCardArtNos = $jobCard->fabricDetails->pluck('art_no')->filter()->map(fn($a) => trim($a))->unique()->values()->toArray();

        // 1. Get initial base fabrics or editing batch fabrics from the job card
        $allJobFabrics = $jobCard->fabricDetails->where('is_additional', 0)->values();
        if ($allJobFabrics->isEmpty()) {
            $allJobFabrics = $jobCard->fabricDetails->values();
        }

        $fabricsList = [];
        $seenKeys = [];

        // First, add the job card's configured fabrics (so they stay at top and are default-selected)
        foreach ($allJobFabrics as $bf) {
            $art = trim($bf->art_no);
            if (!$art) continue;
            $seId = $bf->stock_entry_id;
            $key = $art . '_' . ($seId ?? 0);
            $seenKeys[$key] = true;

            $stockItem = \App\Models\StockEntryItem::with(['rawMaterial', 'stockEntry'])->where('art_no', $art)->where('stock_entry_id', $seId)->first();
            if (!$stockItem) {
                $stockItem = \App\Models\StockEntryItem::with(['rawMaterial', 'stockEntry'])->where('art_no', $art)->first();
            }

            $rmName = '-';
            if ($stockItem && $stockItem->rawMaterial) {
                $rmName = $stockItem->rawMaterial->name;
            } elseif ($bf->stockEntryItem && $bf->stockEntryItem->rawMaterial) {
                $rmName = $bf->stockEntryItem->rawMaterial->name;
            } else {
                $rm = \App\Models\RawMaterial::where('code', $art)->orWhere('name', $art)->first();
                $rmName = $rm ? $rm->name : ($jobCard->item->name ?? 'COTTON');
            }

            $seNo = '';
            if ($bf->stockEntry) {
                $seNo = $bf->stockEntry->stock_entry_no;
            } elseif ($stockItem && $stockItem->stockEntry) {
                $seNo = $stockItem->stockEntry->stock_entry_no;
                $seId = $stockItem->stock_entry_id;
            }

            $warehouseStock = self::getAvailableStockForArtNo($art, $seId);
            $jobCardMtr = floatval($bf->mtr ?? 0);
            if ($jobCardMtr <= 0 && $jobCard->issueItems) {
                $jobCardMtr = floatval($jobCard->issueItems->where('stock_entry_item_id', $stockItem?->id)->sum('qty_issue'));
            }
            if ($jobCardMtr <= 0) {
                $jobCardMtr = $warehouseStock;
            }

            $avail = $jobCardMtr > 0 ? $jobCardMtr : $warehouseStock;

            $existingBatchFab = null;
            if ($editingBatch) {
                $existingBatchFab = (!empty($editingBatchGroup) && $editingBatchGroup->count() > 0) 
                    ? $editingBatchGroup->first(fn($f) => trim(strtolower($f->art_no)) === strtolower($art))
                    : ((trim(strtolower($editingBatch->art_no)) === strtolower($art)) ? $editingBatch : null);
                if ($existingBatchFab) {
                    $avail += floatval($existingBatchFab->mtr ?? 0);
                }
            }

            $fabFgArtNo = '';
            if ($existingBatchFab && !empty($existingBatchFab->fg_art_no)) {
                $fabFgArtNo = $existingBatchFab->fg_art_no;
            } elseif (!empty($bf->fg_art_no)) {
                $fabFgArtNo = $bf->fg_art_no;
            }

            $isDefaultSelected = $editingBatch ? ($existingBatchFab !== null) : true;

            $fabricsList[] = (object)[
                'art_no' => $art,
                'fg_art_no' => $fabFgArtNo,
                'stock_entry_id' => $seId,
                'stock_entry_no' => $seNo,
                'raw_material_name' => $rmName,
                'available_stock' => $avail,
                'job_card_allocated_mtr' => $jobCardMtr,
                'warehouse_stock' => $warehouseStock,
                'is_base_job_fabric' => true,
                'is_default_selected' => $isDefaultSelected,
                'existing_batch_fab' => $existingBatchFab,
                'fabric_detail_id' => $bf->id ?? null,
            ];
        }

        // Also add any fabric from editing batch group that might not have been in base fabrics
        if ($editingBatch && !empty($editingBatchGroup) && $editingBatchGroup->count() > 0) {
            foreach ($editingBatchGroup as $ebFab) {
                $ebArt = trim($ebFab->art_no);
                if (!$ebArt) continue;
                $ebSeId = $ebFab->stock_entry_id;
                $ebKey = $ebArt . '_' . ($ebSeId ?? 0);

                if (!isset($seenKeys[$ebKey])) {
                    $seenKeys[$ebKey] = true;
                    $stockItem = \App\Models\StockEntryItem::with(['rawMaterial', 'stockEntry'])->where('art_no', $ebArt)->where('stock_entry_id', $ebSeId)->first()
                        ?? \App\Models\StockEntryItem::with(['rawMaterial', 'stockEntry'])->where('art_no', $ebArt)->first();
                    $rmName = ($stockItem && $stockItem->rawMaterial) ? $stockItem->rawMaterial->name : ($jobCard->item->name ?? 'COTTON');
                    $seNo = ($stockItem && $stockItem->stockEntry) ? $stockItem->stockEntry->stock_entry_no : ($ebFab->stockEntry ? $ebFab->stockEntry->stock_entry_no : '');
                    $warehouseStock = self::getAvailableStockForArtNo($ebArt, $ebSeId);
                    $avail = $warehouseStock + floatval($ebFab->mtr ?? 0);

                    $fabricsList[] = (object)[
                        'art_no' => $ebArt,
                        'fg_art_no' => $ebFab->fg_art_no ?? $ebArt,
                        'stock_entry_id' => $ebSeId,
                        'stock_entry_no' => $seNo,
                        'raw_material_name' => $rmName,
                        'available_stock' => $avail,
                        'job_card_allocated_mtr' => floatval($ebFab->mtr ?? 0),
                        'warehouse_stock' => $warehouseStock,
                        'is_base_job_fabric' => false,
                        'is_default_selected' => true,
                        'existing_batch_fab' => $ebFab,
                        'fabric_detail_id' => $ebFab->id ?? null,
                    ];
                }
            }
        }

        $baseFabrics = collect($fabricsList);

        if ($editingBatch) {
            $batchFabricIds = (!empty($editingBatchGroup) && $editingBatchGroup->count() > 0) 
                ? $editingBatchGroup->pluck('id')->toArray() 
                : [$editingBatch->id];
            $hasIssuedItems = \App\Models\JobCardIssueItem::whereIn('job_card_article_matrix_id', $batchFabricIds)->exists();
        } else {
            $hasIssuedItems = false;
        }

        return view('job_card_entry.additional_qty', compact(
            'jobCard', 
            'plants', 
            'operationStages', 
            'fabricSizes', 
            'sizes',
            'additionalBatches',
            'editingBatch',
            'editingBatchGroup',
            'batchIndex',
            'stageTaskStatus',
            'hasIssuedItems',
            'baseFabrics'
        ));
    }

    /**
     * Dedicated page for Job Card Additional Quantity History & Batch Logs
     */
    public function additionalQtyHistory($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view job-card') && !auth()->user()->can('edit job-card')) {
            return unauthorizedRedirect();
        }

        $jobCard = JobCardEntry::with([
            'brand',
            'style',
            'item',
            'serviceProvider',
            'sizeRatio',
            'cuttingSizeRatios',
            'fabricDetails.quantities',
            'fabricDetails.stockEntry',
            'fabricDetails.productionReceipts'
        ])->findOrFail($id);

        $firstFabric = $jobCard->fabricDetails->where('is_additional', 0)->first() ?? $jobCard->fabricDetails->first();
        $additionalBatches = $jobCard->fabricDetails->where('is_additional', 1)
            ->groupBy(function($item) {
                return $item->additional_batch_no ?? ($item->created_at ? $item->created_at->format('Y-m-d H:i') : $item->id);
            })
            ->values();

        return view('job_card_entry.additional_qty_history', compact('jobCard', 'firstFabric', 'additionalBatches'));
    }

    /**
     * Dedicated View Details page for an Additional Quantity Batch
     */
    public function additionalQtyView($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view job-card') && !auth()->user()->can('edit job-card')) {
            return unauthorizedRedirect();
        }

        $jobCard = JobCardEntry::with([
            'brand',
            'style',
            'item',
            'serviceProvider',
            'sizeRatio',
            'cuttingSizeRatios',
            'fabricDetails.quantities',
            'fabricDetails.layMarks',
            'fabricDetails.consumptions',
            'fabricDetails.stockEntry',
            'operations.operationStage',
            'operations.serviceProvider',
            'images'
        ])->findOrFail($id);

        $allAdditionalFabrics = $jobCard->fabricDetails->where('is_additional', 1)->values();
        $batchId = request('batch_id');
        $targetFabric = $allAdditionalFabrics->where('id', $batchId)->first() ?? $allAdditionalFabrics->first();

        if (!$targetFabric) {
            return redirect()->route('job_card_entries.additional_qty_history', $jobCard->id)->with('danger', 'Additional batch not found.');
        }

        $batchNo = $targetFabric->additional_batch_no;
        $batchGroup = $allAdditionalFabrics->filter(function($f) use ($batchNo, $targetFabric) {
            return $batchNo ? ($f->additional_batch_no == $batchNo) : ($f->id == $targetFabric->id);
        })->values();

        if ($batchGroup->isEmpty()) {
            $batchGroup = collect([$targetFabric]);
        }

        $batch = $targetFabric;
        $batchIndex = $batchNo ?? 1;

        $batchOps = $jobCard->operations;

        $tasks = Task::with('stage')->where('job_card_entry_id', $jobCard->id)->whereIn('job_card_fabric_detail_id', $batchGroup->pluck('id')->toArray())->get();

        $stageTaskStatus = [];
        foreach ($tasks as $task) {
            $osId = ($task->stage && $task->stage->operation_stage_id) ? $task->stage->operation_stage_id : $task->stage_id;
            if ($osId) {
                $stageTaskStatus[$osId] = [
                    'status' => $task->status,
                    'task_no' => $task->task_no,
                    'issued_qty' => $task->issue_qty,
                    'employee' => $task->employee?->name,
                ];
            }
        }

        $productionReceipts = \App\Models\ProductionReceipt::with(['storeType', 'storeLocation', 'warehouse', 'employee'])->whereIn('job_card_fabric_detail_id', $batchGroup->pluck('id')->toArray())->get();

        $isPosted = $batchGroup->contains(fn($b) => $b->isPostedToWarehouse());

        $sizes = [];
        if ($jobCard->sizeRatio && $jobCard->sizeRatio->size) {
            $sizes = array_values(array_filter(array_map('trim', explode(',', $jobCard->sizeRatio->size))));
        }
        if (empty($sizes)) {
            $sizes = $batchGroup->flatMap->quantities->pluck('size')->unique()->toArray();
        }
        if (empty($sizes)) {
            $sizes = ['36', '38', '40', '42', '44', '46', '48', '50'];
        }
        if (!empty($sizes)) {
            usort($sizes, function($a, $b) {
                if (is_numeric($a) && is_numeric($b)) {
                    return (float)$a <=> (float)$b;
                }
                return strnatcasecmp($a, $b);
            });
        }

        return view('job_card_entry.additional_qty_view', compact(
            'jobCard',
            'batch',
            'batchGroup',
            'batchIndex',
            'batchOps',
            'stageTaskStatus',
            'productionReceipts',
            'isPosted',
            'sizes'
        ));
    }

    /**
     * Store Additional Quantity / Supplementary Cutting for a Job Card (Supports Multi-Art)
     */
    public function storeAdditionalQty(Request $request, $id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('issue-item job-card') && !auth()->user()->can('edit job-card')) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized action.'], 403);
            }
            return unauthorizedRedirect();
        }

        $jobCard = JobCardEntry::with(['fabricDetails', 'cuttingSizeRatios', 'operations'])->findOrFail($id);

        if (str_contains(strtolower($jobCard->status ?? ''), 'complet')) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Cannot add Additional Quantity for a Completed Job Card.'], 422);
            }
            return redirect('job_card_entries')->with('warning', 'Cannot add Additional Quantity for a Completed Job Card.');
        }

        $fabricsData = $request->input('fabrics', []);
        if (empty($fabricsData) && $request->has('art_no')) {
            $fabricsData = [
                0 => [
                    'art_no' => $request->art_no,
                    'stock_entry_id' => $request->stock_entry_id,
                    'width' => $request->width,
                    'in_out' => $request->in_out,
                    'n_patti' => $request->n_patti,
                    'total_fabric_meters' => $request->total_fabric_meters,
                    'sizes' => $request->sizes,
                    'lay_marks' => $request->lay_marks,
                ]
            ];
        }

        $totalGrandExtraFs = 0;
        $totalGrandExtraHs = 0;
        $totalGrandExtraQty = 0;
        $totalGrandFabricMeters = 0;

        $validFabrics = [];
        foreach ($fabricsData as $idx => $fData) {
            $artNo = trim($fData['art_no'] ?? '');
            if (!$artNo) continue;

            $fabricFs = 0;
            $fabricHs = 0;
            if (isset($fData['sizes']) && is_array($fData['sizes'])) {
                foreach ($fData['sizes'] as $s) {
                    $fabricFs += intval($s['qty_fs'] ?? 0);
                    $fabricHs += intval($s['qty_hs'] ?? 0);
                }
            }
            $fabricQty = $fabricFs + $fabricHs;
            $fabricMtr = floatval($fData['total_fabric_meters'] ?? 0);

            if ($fabricQty > 0 || $fabricMtr > 0) {
                $fData['calc_fs'] = $fabricFs;
                $fData['calc_hs'] = $fabricHs;
                $fData['calc_total_qty'] = $fabricQty;
                $fData['calc_mtr'] = $fabricMtr;
                $validFabrics[$idx] = $fData;

                $totalGrandExtraFs += $fabricFs;
                $totalGrandExtraHs += $fabricHs;
                $totalGrandExtraQty += $fabricQty;
                $totalGrandFabricMeters += $fabricMtr;
            }
        }

        // Server-Side Field Level Validation
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'production_stages' => 'required|array|min:1',
            'production_stages.*.stage_id' => 'required',
            'production_stages.*.service_provider_id' => 'required',
            'production_stages.*.issue_date' => 'required',
            'production_stages.*.deadline_date' => 'required',
        ], [
            'production_stages.required' => 'At least one production stage is required.',
            'production_stages.min' => 'At least one production stage is required.',
            'production_stages.*.stage_id.required' => 'This field is required',
            'production_stages.*.service_provider_id.required' => 'This field is required',
            'production_stages.*.issue_date.required' => 'This field is required',
            'production_stages.*.deadline_date.required' => 'This field is required',
        ]);

        // Validate Fabric Meters & Lay Marks for each submitted fabric
        foreach ($fabricsData as $fIdx => $fData) {
            $artNo = trim($fData['art_no'] ?? '');
            if (!$artNo) continue;

            $fabricMtr = floatval($fData['total_fabric_meters'] ?? 0);
            if ($fabricMtr <= 0) {
                $validator->errors()->add("fabrics.{$fIdx}.total_fabric_meters", "This field is required");
            }

            if (isset($fData['lay_marks']) && is_array($fData['lay_marks'])) {
                foreach ($fData['lay_marks'] as $lmIdx => $lm) {
                    if (empty($lm['sizes'])) {
                        $validator->errors()->add("fabrics.{$fIdx}.lay_marks.{$lmIdx}.sizes", "This field is required");
                    }
                    if (empty($lm['sleeve'])) {
                        $validator->errors()->add("fabrics.{$fIdx}.lay_marks.{$lmIdx}.sleeve", "This field is required");
                    }
                    if (!isset($lm['meter']) || $lm['meter'] === '' || floatval($lm['meter']) <= 0) {
                        $validator->errors()->add("fabrics.{$fIdx}.lay_marks.{$lmIdx}.meter", "This field is required");
                    }
                    if (!isset($lm['no_of_lay']) || $lm['no_of_lay'] === '' || intval($lm['no_of_lay']) <= 0 || floor((float)$lm['no_of_lay']) != (float)$lm['no_of_lay']) {
                        $validator->errors()->add("fabrics.{$fIdx}.lay_marks.{$lmIdx}.no_of_lay", "This field must be a whole number");
                    }
                }
            }
        }

        // Validate Stock Availability for each fabric
        foreach ($validFabrics as $idx => $fData) {
            $artNo = trim($fData['art_no'] ?? '');
            $reqMtr = floatval($fData['calc_mtr'] ?? 0);
            $seId = $fData['stock_entry_id'] ?? null;
            if ($reqMtr > 0 && $artNo) {
                $isBaseJobFabric = $jobCard->fabricDetails->where('is_additional', 0)->contains(fn($bf) => trim($bf->art_no) === $artNo);
                if (!$isBaseJobFabric) {
                    $availStock = self::getAvailableStockForArtNo($artNo, $seId);

                    if ($reqMtr > $availStock + 0.0001) {
                        $validator->errors()->add("fabrics.{$idx}.total_fabric_meters", "Exceeds available stock (" . number_format($availStock, 2) . " MTR available)");
                    }
                }
            }
        }

        if ($totalGrandExtraQty <= 0 && $totalGrandFabricMeters <= 0) {
            $validator->errors()->add("matrix_error", "Please enter additional pieces in the Article Quantity Matrix or Fabric Lay Marks.");
        }

        if ($validator->errors()->isNotEmpty()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();
        try {
            $oldData = $jobCard->toArray();

            $maxBatchNo = JobCardFabricDetail::where('job_card_entry_id', $jobCard->id)->where('is_additional', 1)->max('additional_batch_no');
            $newBatchNo = ($maxBatchNo ? intval($maxBatchNo) : 0) + 1;

            foreach ($validFabrics as $fData) {
                if (isset($fData['sizes']) && is_array($fData['sizes'])) {
                    foreach ($fData['sizes'] as $s) {
                        $sizeName = trim($s['size'] ?? '');
                        $fs = intval($s['qty_fs'] ?? 0);
                        $hs = intval($s['qty_hs'] ?? 0);
                        $tot = $fs + $hs;

                        if ($sizeName !== '') {
                            $ratio = JobCardCuttingSizeRatio::where('job_card_entry_id', $jobCard->id)->where('size', $sizeName)->first();

                            if ($ratio) {
                                $ratio->qty_fs = intval($ratio->qty_fs) + $fs;
                                $ratio->qty_hs = intval($ratio->qty_hs) + $hs;
                                $ratio->total_qty = intval($ratio->total_qty) + $tot;
                                $ratio->save();
                            } elseif ($tot > 0) {
                                JobCardCuttingSizeRatio::create([
                                    'job_card_entry_id' => $jobCard->id,
                                    'size' => $sizeName,
                                    'ratio' => $s['ratio'] ?? 0,
                                    'qty_fs' => $fs,
                                    'qty_hs' => $hs,
                                    'total_qty' => $tot,
                                ]);
                            }
                        }
                    }
                }
            }

            $createdFabricDetails = [];
            foreach ($validFabrics as $idx => $fData) {
                $imagePath = null;
                if ($request->hasFile("fabrics.$idx.fabric_image")) {
                    $destinationPath = public_path('uploads/job_card/fabric');
                    if (!file_exists($destinationPath)) {
                        mkdir($destinationPath, 0755, true);
                    }
                    $file = $request->file("fabrics.$idx.fabric_image");
                    $fileName = time() . '_' . uniqid() . '_' . $file->getClientOriginalName();
                    $file->move($destinationPath, $fileName);
                    $imagePath = 'uploads/job_card/fabric/' . $fileName;
                }

                $baseFabric = $jobCard->fabricDetails->where('art_no', $fData['art_no'])->first() ?? $jobCard->fabricDetails->first();
                $stockEntryId = !empty($fData['stock_entry_id']) ? $fData['stock_entry_id'] : ($baseFabric ? $baseFabric->stock_entry_id : null);
                $width = !empty($fData['width']) ? $fData['width'] : ($baseFabric ? $baseFabric->width : null);
                $fgArtNo = !empty($fData['fg_art_no']) ? trim($fData['fg_art_no']) : ($baseFabric ? $baseFabric->fg_art_no : null);

                $newFabricDetail = JobCardFabricDetail::create([
                    'job_card_entry_id' => $jobCard->id,
                    'is_additional' => 1,
                    'additional_batch_no' => $newBatchNo,
                    'art_no' => $fData['art_no'],
                    'fg_art_no' => $fgArtNo,
                    'stock_entry_id' => $stockEntryId,
                    'width' => $width,
                    'mtr' => $fData['calc_mtr'],
                    'in_out' => $fData['in_out'] ?? 'NO',
                    'n_patti' => $fData['n_patti'] ?? 'WHITE',
                    'fs_qty' => $fData['calc_fs'],
                    'hs_qty' => $fData['calc_hs'],
                    'total_qty' => $fData['calc_total_qty'],
                    'used_qty' => $fData['calc_mtr'],
                    'remaining_qty' => 0,
                    'grn_image' => $imagePath,
                ]);

                $createdFabricDetails[] = $newFabricDetail;

                if (isset($fData['sizes']) && is_array($fData['sizes'])) {
                    foreach ($fData['sizes'] as $s) {
                        $sizeName = trim($s['size'] ?? '');
                        $fs = intval($s['qty_fs'] ?? 0);
                        $hs = intval($s['qty_hs'] ?? 0);
                        $tot = $fs + $hs;
                        if ($sizeName !== '' && $tot > 0) {
                            JobCardMatrixQuantity::create([
                                'job_card_fabric_detail_id' => $newFabricDetail->id,
                                'size' => $sizeName,
                                'qty_fs' => $fs,
                                'qty_hs' => $hs,
                                'total_qty' => $tot,
                            ]);
                        }
                    }
                }

                if (isset($fData['lay_marks']) && is_array($fData['lay_marks'])) {
                    foreach ($fData['lay_marks'] as $lmIdx => $lm) {
                        if (!empty($lm['sizes'])) {
                            $newFabricDetail->layMarks()->create([
                                'mark_no' => $lmIdx + 1,
                                'sizes' => is_array($lm['sizes']) ? $lm['sizes'] : explode(',', $lm['sizes']),
                                'sleeve_type' => $lm['sleeve'] ?? null,
                                'lay_mark_meter' => $lm['meter'] ?? null,
                                'no_of_lay' => $lm['no_of_lay'] ?? null,
                            ]);
                        }
                    }
                }
            }

            $newGrandTotal = intval($jobCard->grand_total_qty) + $totalGrandExtraQty;
            $newFs = intval($jobCard->total_qty_fs ?? 0) + $totalGrandExtraFs;
            $newHs = intval($jobCard->total_qty_hs ?? 0) + $totalGrandExtraHs;
            $newAdditionalQty = intval($jobCard->additional_qty ?? 0) + $totalGrandExtraQty;

            // Sync issue items (JobCardIssueItem) to reflect total fabric meters and total produced pieces
            foreach ($validFabrics as $fData) {
                $fArt = $fData['art_no'];
                $allArtFabrics = $jobCard->fabricDetails()->where('art_no', $fArt)->get();
                $totArtMtr = $allArtFabrics->sum('mtr');
                $totArtQty = $allArtFabrics->flatMap->quantities->sum('total_qty');

                $issueItem = JobCardIssueItem::where('job_card_entry_id', $jobCard->id)
                    ->whereIn('job_card_article_matrix_id', $allArtFabrics->pluck('id'))
                    ->first();
                if ($issueItem) {
                    $issueItem->update([
                        'qty_issue' => $totArtMtr,
                        'produced_qty' => $totArtQty > 0 ? $totArtQty : $newGrandTotal,
                    ]);
                }
            }

            $totalMtrAll = $jobCard->fabricDetails()->sum('mtr');
            $newAverage = ($newGrandTotal > 0) ? round($totalMtrAll / $newGrandTotal, 3) : ($jobCard->average ?? 0);

            $jobCard->update([
                'grand_total_qty' => $newGrandTotal,
                'total_qty_fs' => $newFs,
                'total_qty_hs' => $newHs,
                'additional_qty' => $newAdditionalQty,
                'average' => $newAverage,
            ]);

            if ($request->has('production_stages') && is_array($request->production_stages)) {
                $validStages = array_values(array_filter($request->production_stages, function($s) {
                    return !empty($s['stage_id']);
                }));
                if (!empty($validStages)) {
                    $jobCard->operations()->delete();
                    foreach ($validStages as $stageData) {
                        $jobCard->operations()->create([
                            'operation_stage_id' => $stageData['stage_id'],
                            'service_provider_id' => $stageData['service_provider_id'] ?? null,
                            'employee_id' => $stageData['employee_id'] ?? null,
                            'assigned_date' => !empty($stageData['issue_date']) ? date('Y-m-d', strtotime($stageData['issue_date'])) : null,
                            'deadline_date' => !empty($stageData['deadline_date']) ? date('Y-m-d', strtotime($stageData['deadline_date'])) : null,
                            'inward_date' => !empty($stageData['inward_date']) ? date('Y-m-d', strtotime($stageData['inward_date'])) : null,
                            'outward_date' => !empty($stageData['outward_date']) ? date('Y-m-d', strtotime($stageData['outward_date'])) : null,
                            'remarks' => $stageData['remarks'] ?? null,
                            'rate' => $stageData['rate'] ?? 0,
                            'total_cost' => ($stageData['rate'] ?? 0) * $newGrandTotal,
                        ]);
                    }
                    $this->syncSchedulesFromJobCard($jobCard, $validStages);
                }
            }

            $newData = $jobCard->fresh()->toArray();
            $artList = implode(', ', array_column($validFabrics, 'art_no'));
            addLog('update', 'Job Card Additional Qty Added (+ ' . $totalGrandExtraQty . ' pcs for ' . $artList . ')', 'job_card_entries', $jobCard->id, $oldData, $newData);

            DB::commit();

            $successMsg = "Job Card additional quantity updated successfully (+$totalGrandExtraQty pcs)";
            session()->flash('success', $successMsg);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $successMsg,
                    'redirect' => url('job_card_entries'),
                    'new_grand_total' => $newGrandTotal,
                    'additional_qty' => $newAdditionalQty,
                ]);
            }

            return redirect('job_card_entries')->with('success', $successMsg);
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error adding additional quantity: ' . $e->getMessage()
                ], 500);
            }
            return back()->withInput()->with('danger', 'Error adding additional quantity: ' . $e->getMessage());
        }
    }

    public function updateAdditionalBatch(Request $request, $id, $batchId)
    {
        if (auth()->id() != 1 && !auth()->user()->can('issue-item job-card') && !auth()->user()->can('edit job-card')) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized action.'], 403);
            }
            return unauthorizedRedirect();
        }

        $jobCard = JobCardEntry::with(['fabricDetails.quantities', 'cuttingSizeRatios', 'operations'])->findOrFail($id);
        $batch = JobCardFabricDetail::with('quantities')->where('job_card_entry_id', $jobCard->id)->where('is_additional', 1)->findOrFail($batchId);

        if ($batch->isPostedToWarehouse()) {
            $msg = 'This additional quantity batch has already been posted to the warehouse and cannot be edited.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->withInput()->with('danger', $msg);
        }

        $fabricsData = $request->input('fabrics', []);
        if (empty($fabricsData) && $request->has('art_no')) {
            $fabricsData = [
                0 => [
                    'art_no' => $request->art_no,
                    'stock_entry_id' => $request->stock_entry_id,
                    'width' => $request->width,
                    'in_out' => $request->in_out,
                    'n_patti' => $request->n_patti,
                    'total_fabric_meters' => $request->total_fabric_meters,
                    'sizes' => $request->sizes,
                    'lay_marks' => $request->lay_marks,
                ]
            ];
        }

        $totalGrandExtraFs = 0;
        $totalGrandExtraHs = 0;
        $totalGrandExtraQty = 0;
        $totalGrandFabricMeters = 0;

        $validFabrics = [];
        foreach ($fabricsData as $idx => $fData) {
            $artNo = trim($fData['art_no'] ?? '');
            if (!$artNo) continue;

            $fabricFs = 0;
            $fabricHs = 0;
            if (isset($fData['sizes']) && is_array($fData['sizes'])) {
                foreach ($fData['sizes'] as $s) {
                    $fabricFs += intval($s['qty_fs'] ?? 0);
                    $fabricHs += intval($s['qty_hs'] ?? 0);
                }
            }
            $fabricQty = $fabricFs + $fabricHs;
            $fabricMtr = floatval($fData['total_fabric_meters'] ?? 0);

            if ($fabricQty > 0 || $fabricMtr > 0) {
                $fData['calc_fs'] = $fabricFs;
                $fData['calc_hs'] = $fabricHs;
                $fData['calc_total_qty'] = $fabricQty;
                $fData['calc_mtr'] = $fabricMtr;
                $validFabrics[$idx] = $fData;

                $totalGrandExtraFs += $fabricFs;
                $totalGrandExtraHs += $fabricHs;
                $totalGrandExtraQty += $fabricQty;
                $totalGrandFabricMeters += $fabricMtr;
            }
        }

        // Server-Side Field Level Validation
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'production_stages' => 'required|array|min:1',
            'production_stages.*.stage_id' => 'required',
            'production_stages.*.service_provider_id' => 'required',
            'production_stages.*.issue_date' => 'required',
            'production_stages.*.deadline_date' => 'required',
        ], [
            'production_stages.required' => 'At least one production stage is required.',
            'production_stages.min' => 'At least one production stage is required.',
            'production_stages.*.stage_id.required' => 'This field is required',
            'production_stages.*.service_provider_id.required' => 'This field is required',
            'production_stages.*.issue_date.required' => 'This field is required',
            'production_stages.*.deadline_date.required' => 'This field is required',
        ]);

        // Validate Fabric Meters & Lay Marks for each submitted fabric
        foreach ($fabricsData as $fIdx => $fData) {
            $artNo = trim($fData['art_no'] ?? '');
            if (!$artNo) continue;

            $fabricMtr = floatval($fData['total_fabric_meters'] ?? 0);
            if ($fabricMtr <= 0) {
                $validator->errors()->add("fabrics.{$fIdx}.total_fabric_meters", "This field is required");
            }

            if (isset($fData['lay_marks']) && is_array($fData['lay_marks'])) {
                foreach ($fData['lay_marks'] as $lmIdx => $lm) {
                    if (empty($lm['sizes'])) {
                        $validator->errors()->add("fabrics.{$fIdx}.lay_marks.{$lmIdx}.sizes", "This field is required");
                    }
                    if (empty($lm['sleeve'])) {
                        $validator->errors()->add("fabrics.{$fIdx}.lay_marks.{$lmIdx}.sleeve", "This field is required");
                    }
                    if (!isset($lm['meter']) || $lm['meter'] === '' || floatval($lm['meter']) <= 0) {
                        $validator->errors()->add("fabrics.{$fIdx}.lay_marks.{$lmIdx}.meter", "This field is required");
                    }
                    if (!isset($lm['no_of_lay']) || $lm['no_of_lay'] === '' || intval($lm['no_of_lay']) <= 0 || floor((float)$lm['no_of_lay']) != (float)$lm['no_of_lay']) {
                        $validator->errors()->add("fabrics.{$fIdx}.lay_marks.{$lmIdx}.no_of_lay", "This field must be a whole number");
                    }
                }
            }
        }

        $batchGroup = collect([$batch]);
        if (!empty($batch->additional_batch_no)) {
            $batchGroup = JobCardFabricDetail::where('job_card_entry_id', $jobCard->id)->where('is_additional', 1)->where('additional_batch_no', $batch->additional_batch_no)->get();
        }

        foreach ($validFabrics as $idx => $fData) {
            $artNo = trim($fData['art_no'] ?? '');
            $reqMtr = floatval($fData['calc_mtr'] ?? 0);
            $isBaseJobFabric = $jobCard->fabricDetails->where('is_additional', 0)->contains(fn($bf) => trim($bf->art_no) === $artNo);
            
            if (!$isBaseJobFabric) {
                $existingFab = $batchGroup->firstWhere('art_no', $artNo);
                $oldMtr = $existingFab ? floatval($existingFab->mtr) : 0;
                $diffMtr = $reqMtr - $oldMtr;

                $seId = $fData['stock_entry_id'] ?? null;
                if ($diffMtr > 0 && $artNo) {
                    $availStock = self::getAvailableStockForArtNo($artNo, $seId);

                    if ($diffMtr > $availStock + 0.0001) {
                        $validator->errors()->add("fabrics.{$idx}.total_fabric_meters", "Insufficient stock for Art No: {$artNo}. Additional required: " . number_format($diffMtr, 2) . " MTR, Available in Stock: " . number_format($availStock, 2) . " MTR.");
                    }
                }
            }
        }

        if ($totalGrandExtraQty <= 0 && $totalGrandFabricMeters <= 0) {
            $validator->errors()->add("matrix_error", "Please enter additional pieces in the Article Quantity Matrix or Fabric Lay Marks.");
        }

        if ($validator->errors()->isNotEmpty()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();
        try {
            $oldData = $jobCard->toArray();

            // Find all fabrics in this batch group
            if (!empty($batch->additional_batch_no)) {
                $batchGroup = JobCardFabricDetail::with(['quantities', 'layMarks'])->where('job_card_entry_id', $jobCard->id)->where('is_additional', 1)->where('additional_batch_no', $batch->additional_batch_no)->get();
            }

            $oldBatchQty = $batchGroup->sum('total_qty');
            $oldBatchFs = $batchGroup->sum('fs_qty');
            $oldBatchHs = $batchGroup->sum('hs_qty');
            $additionalBatchNo = $batch->additional_batch_no ?? ('BATCH-' . time() . '-' . $batch->id);

            // 1. Revert Old Cutting Size Ratios for this batch group
            foreach ($batchGroup as $oldFab) {
                foreach ($oldFab->quantities as $oldQ) {
                    $ratio = JobCardCuttingSizeRatio::where('job_card_entry_id', $jobCard->id)
                        ->where('size', $oldQ->size)
                        ->first();
                    if ($ratio) {
                        $ratio->qty_fs = max(0, intval($ratio->qty_fs) - intval($oldQ->qty_fs));
                        $ratio->qty_hs = max(0, intval($ratio->qty_hs) - intval($oldQ->qty_hs));
                        $ratio->total_qty = max(0, intval($ratio->total_qty) - intval($oldQ->total_qty));
                        $ratio->save();
                    }
                }
            }

            // 2. Add New Cutting Size Ratios for all fabrics
            foreach ($validFabrics as $fData) {
                if (isset($fData['sizes']) && is_array($fData['sizes'])) {
                    foreach ($fData['sizes'] as $s) {
                        $sizeName = trim($s['size'] ?? '');
                        $fs = intval($s['qty_fs'] ?? 0);
                        $hs = intval($s['qty_hs'] ?? 0);
                        $tot = $fs + $hs;

                        if ($sizeName !== '') {
                            $ratio = JobCardCuttingSizeRatio::where('job_card_entry_id', $jobCard->id)->where('size', $sizeName)->first();
                            if ($ratio) {
                                $ratio->qty_fs = intval($ratio->qty_fs) + $fs;
                                $ratio->qty_hs = intval($ratio->qty_hs) + $hs;
                                $ratio->total_qty = intval($ratio->total_qty) + $tot;
                                $ratio->save();
                            } elseif ($tot > 0) {
                                JobCardCuttingSizeRatio::create([
                                    'job_card_entry_id' => $jobCard->id,
                                    'size' => $sizeName,
                                    'ratio' => $s['ratio'] ?? 0,
                                    'qty_fs' => $fs,
                                    'qty_hs' => $hs,
                                    'total_qty' => $tot,
                                ]);
                            }
                        }
                    }
                }
            }

            // 3. Update or Create JobCardFabricDetails in this batch group
            foreach ($validFabrics as $idx => $fData) {
                $artNo = $fData['art_no'];
                $fabDetail = $batchGroup->firstWhere('art_no', $artNo);
                
                $baseFabric = $jobCard->fabricDetails->where('art_no', $artNo)->first() ?? $jobCard->fabricDetails->first();
                $stockEntryId = !empty($fData['stock_entry_id']) ? $fData['stock_entry_id'] : ($baseFabric ? $baseFabric->stock_entry_id : null);
                $width = !empty($fData['width']) ? $fData['width'] : ($baseFabric ? $baseFabric->width : null);
                $inOut = $fData['in_out'] ?? ($fabDetail ? $fabDetail->in_out : 'NO');
                $nPatti = $fData['n_patti'] ?? ($fabDetail ? $fabDetail->n_patti : 'WHITE');

                $imagePath = $fabDetail ? $fabDetail->grn_image : null;
                if ($request->hasFile("fabrics.{$idx}.fabric_image")) {
                    $destinationPath = public_path('uploads/job_card/fabric');
                    if (!file_exists($destinationPath)) {
                        mkdir($destinationPath, 0755, true);
                    }
                    $file = $request->file("fabrics.{$idx}.fabric_image");
                    $fileName = time() . '_' . uniqid() . '_' . $file->getClientOriginalName();
                    $file->move($destinationPath, $fileName);
                    $imagePath = 'uploads/job_card/fabric/' . $fileName;
                }

                $oldFabMtr = $fabDetail ? floatval($fabDetail->mtr) : 0;
                $diffFabMtr = $fData['calc_mtr'] - $oldFabMtr;
                $diffFabQty = $fData['calc_total_qty'] - ($fabDetail ? intval($fabDetail->total_qty) : 0);
                $fgArtNo = !empty($fData['fg_art_no']) ? trim($fData['fg_art_no']) : ($fabDetail && $fabDetail->fg_art_no ? $fabDetail->fg_art_no : ($baseFabric ? $baseFabric->fg_art_no : null));

                if ($fabDetail) {
                    $fabDetail->update([
                        'fg_art_no' => $fgArtNo,
                        'stock_entry_id' => $stockEntryId ?: $fabDetail->stock_entry_id,
                        'width' => $width ?: $fabDetail->width,
                        'mtr' => $fData['calc_mtr'],
                        'in_out' => $inOut,
                        'n_patti' => $nPatti,
                        'fs_qty' => $fData['calc_fs'],
                        'hs_qty' => $fData['calc_hs'],
                        'total_qty' => $fData['calc_total_qty'],
                        'used_qty' => $fData['calc_mtr'],
                        'grn_image' => $imagePath,
                        'additional_batch_no' => $additionalBatchNo,
                    ]);
                } else {
                    $fabDetail = JobCardFabricDetail::create([
                        'job_card_entry_id' => $jobCard->id,
                        'is_additional' => 1,
                        'additional_batch_no' => $additionalBatchNo,
                        'art_no' => $artNo,
                        'fg_art_no' => $fgArtNo,
                        'stock_entry_id' => $stockEntryId,
                        'width' => $width,
                        'mtr' => $fData['calc_mtr'],
                        'in_out' => $inOut,
                        'n_patti' => $nPatti,
                        'fs_qty' => $fData['calc_fs'],
                        'hs_qty' => $fData['calc_hs'],
                        'total_qty' => $fData['calc_total_qty'],
                        'used_qty' => $fData['calc_mtr'],
                        'remaining_qty' => 0,
                        'grn_image' => $imagePath,
                    ]);
                }

                // Matrix quantities
                $fabDetail->quantities()->delete();
                if (isset($fData['sizes']) && is_array($fData['sizes'])) {
                    foreach ($fData['sizes'] as $s) {
                        $szName = trim($s['size'] ?? '');
                        $fs = intval($s['qty_fs'] ?? 0);
                        $hs = intval($s['qty_hs'] ?? 0);
                        $tot = $fs + $hs;
                        if ($szName !== '' && $tot > 0) {
                            JobCardMatrixQuantity::create([
                                'job_card_fabric_detail_id' => $fabDetail->id,
                                'size' => $szName,
                                'qty_fs' => $fs,
                                'qty_hs' => $hs,
                                'total_qty' => $tot,
                            ]);
                        }
                    }
                }

                // Lay marks
                $fabDetail->layMarks()->delete();
                if (isset($fData['lay_marks']) && is_array($fData['lay_marks'])) {
                    foreach ($fData['lay_marks'] as $lmIdx => $lm) {
                        if (!empty($lm['sizes'])) {
                            $fabDetail->layMarks()->create([
                                'mark_no' => $lmIdx + 1,
                                'sizes' => is_array($lm['sizes']) ? $lm['sizes'] : explode(',', $lm['sizes']),
                                'sleeve_type' => $lm['sleeve'] ?? null,
                                'lay_mark_meter' => $lm['meter'] ?? null,
                                'no_of_lay' => $lm['no_of_lay'] ?? null,
                            ]);
                        }
                    }
                }

                // Update Batch Task Targets by difference if assigned
                if ($diffFabQty != 0) {
                    Task::where('job_card_fabric_detail_id', $fabDetail->id)->increment('issue_qty', $diffFabQty);
                }

                // Auto-update Issue Item (JobCardIssueItem) if already created
                $allArtFabrics = $jobCard->fabricDetails()->where('art_no', $artNo)->get();
                $totArtMtr = $allArtFabrics->sum('mtr');
                $totArtQty = $allArtFabrics->flatMap->quantities->sum('total_qty');

                $issueItem = JobCardIssueItem::where('job_card_entry_id', $jobCard->id)
                    ->whereIn('job_card_article_matrix_id', $allArtFabrics->pluck('id'))
                    ->first();
                if ($issueItem) {
                    $issueItem->update([
                        'qty_issue' => $totArtMtr,
                        'produced_qty' => $totArtQty > 0 ? $totArtQty : $jobCard->grand_total_qty,
                    ]);
                }
            }

            // 4. Update JobCardEntry grand totals and additional_qty
            $diffQty = $totalGrandExtraQty - $oldBatchQty;
            $diffFs = $totalGrandExtraFs - $oldBatchFs;
            $diffHs = $totalGrandExtraHs - $oldBatchHs;

            $newGrandTotal = max(0, intval($jobCard->grand_total_qty) + $diffQty);
            $newFs = max(0, intval($jobCard->total_qty_fs ?? 0) + $diffFs);
            $newHs = max(0, intval($jobCard->total_qty_hs ?? 0) + $diffHs);
            $newAdditionalQty = max(0, intval($jobCard->additional_qty ?? 0) + $diffQty);

            $totalMtrAll = $jobCard->fabricDetails()->sum('mtr');
            $newAverage = ($newGrandTotal > 0) ? round($totalMtrAll / $newGrandTotal, 3) : ($jobCard->average ?? 0);

            $jobCard->update([
                'grand_total_qty' => $newGrandTotal,
                'total_qty_fs' => $newFs,
                'total_qty_hs' => $newHs,
                'additional_qty' => $newAdditionalQty,
                'average' => $newAverage,
            ]);

            // 5. Update/Sync Production Stages if provided
            if ($request->has('production_stages') && is_array($request->production_stages)) {
                $validStages = array_values(array_filter($request->production_stages, function($s) {
                    return !empty($s['stage_id']);
                }));
                if (!empty($validStages)) {
                    $jobCard->operations()->delete();
                    foreach ($validStages as $stageData) {
                        $jobCard->operations()->create([
                            'operation_stage_id' => $stageData['stage_id'],
                            'service_provider_id' => $stageData['service_provider_id'] ?? null,
                            'employee_id' => $stageData['employee_id'] ?? null,
                            'assigned_date' => !empty($stageData['issue_date']) ? date('Y-m-d', strtotime($stageData['issue_date'])) : null,
                            'deadline_date' => !empty($stageData['deadline_date']) ? date('Y-m-d', strtotime($stageData['deadline_date'])) : null,
                            'inward_date' => !empty($stageData['inward_date']) ? date('Y-m-d', strtotime($stageData['inward_date'])) : null,
                            'outward_date' => !empty($stageData['outward_date']) ? date('Y-m-d', strtotime($stageData['outward_date'])) : null,
                            'remarks' => $stageData['remarks'] ?? null,
                            'rate' => $stageData['rate'] ?? 0,
                            'total_cost' => ($stageData['rate'] ?? 0) * $newGrandTotal,
                        ]);
                    }
                    $this->syncSchedulesFromJobCard($jobCard, $validStages);
                }
            }

            // 6. Log activity
            $newData = $jobCard->fresh()->toArray();
            addLog('update', 'Job Card Additional Batch #' . $batchId . ' Updated (Diff: ' . ($diffQty >= 0 ? '+' : '') . $diffQty . ' pcs)', 'job_card_entries', $jobCard->id, $oldData, $newData);

            DB::commit();

            $successMsg = "Job Card additional quantity batch updated successfully (" . ($diffQty >= 0 ? '+' : '') . "$diffQty pcs)";
            session()->flash('success', $successMsg);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $successMsg,
                    'redirect' => url('job_card_entries'),
                    'new_grand_total' => $newGrandTotal,
                    'additional_qty' => $newAdditionalQty,
                ]);
            }

            return redirect('job_card_entries')->with('success', $successMsg);
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error updating batch: ' . $e->getMessage()
                ], 500);
            }
            return back()->withInput()->with('danger', 'Error updating batch: ' . $e->getMessage());
        }
    }

    /**
     * Delete an Additional Quantity Batch and revert quantities and stock (Soft Delete)
     */
    public function deleteAdditionalBatch(Request $request, $id, $batchId)
    {
        if (auth()->id() != 1 && !auth()->user()->can('issue-item job-card') && !auth()->user()->can('edit job-card')) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Unauthorized action.'], 403);
            }
            return unauthorizedRedirect();
        }

        $jobCard = JobCardEntry::with(['fabricDetails.quantities', 'cuttingSizeRatios'])->findOrFail($id);
        $targetFabric = JobCardFabricDetail::with('quantities')->where('job_card_entry_id', $jobCard->id)->where('is_additional', 1)->findOrFail($batchId);

        // Find all fabrics belonging to this batch group
        if (!empty($targetFabric->additional_batch_no)) {
            $batchGroup = JobCardFabricDetail::with('quantities')
                ->where('job_card_entry_id', $jobCard->id)
                ->where('is_additional', 1)
                ->where('additional_batch_no', $targetFabric->additional_batch_no)
                ->get();
        } else {
            $batchGroup = collect([$targetFabric]);
        }

        $batchFabricIds = $batchGroup->pluck('id')->toArray();

        // 1. Validation: Prevent deletion if task has already been assigned
        $hasTaskAssigned = Task::where('job_card_entry_id', $jobCard->id)
            ->whereIn('job_card_fabric_detail_id', $batchFabricIds)
            ->exists();

        if ($hasTaskAssigned) {
            $msg = 'Cannot delete this Batch because a Task has already been assigned for it.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->with('danger', $msg);
        }

        // 2. Validation: Prevent deletion if already posted to warehouse
        if ($batchGroup->contains(fn($f) => $f->isPostedToWarehouse())) {
            $msg = 'This additional quantity batch has already been posted to the warehouse and cannot be deleted.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->with('danger', $msg);
        }

        DB::beginTransaction();
        try {
            $oldData = $jobCard->toArray();
            $batchNo = $targetFabric->additional_batch_no ?? $batchId;
            $batchGrandExtraFs = intval($targetFabric->fs_qty ?? 0);
            $batchGrandExtraHs = intval($targetFabric->hs_qty ?? 0);
            $batchGrandExtraQty = intval($targetFabric->total_qty ?? 0);

            // 3. Revert size pieces from Cutting Size Ratios & Soft delete fabric details + matrix quantities
            foreach ($batchGroup as $fab) {
                foreach ($fab->quantities as $mq) {
                    $ratio = JobCardCuttingSizeRatio::where('job_card_entry_id', $jobCard->id)->where('size', $mq->size)->first();
                    if ($ratio) {
                        $ratio->qty_fs = max(0, intval($ratio->qty_fs) - intval($mq->qty_fs));
                        $ratio->qty_hs = max(0, intval($ratio->qty_hs) - intval($mq->qty_hs));
                        $ratio->total_qty = max(0, intval($ratio->total_qty) - intval($mq->total_qty));
                        $ratio->save();
                    }
                }
                // Soft delete related quantities
                $fab->quantities()->delete();

                // Delete issue items specifically tied to this fabric detail if any
                JobCardIssueItem::where('job_card_entry_id', $jobCard->id)->where('job_card_article_matrix_id', $fab->id)->delete();

                // Soft delete the fabric detail
                $fab->delete();
            }

            // 4. Sync Issue Items for remaining fabrics
            $remainingFabrics = $jobCard->fabricDetails()->get();
            foreach ($remainingFabrics->groupBy('art_no') as $artNo => $artFabs) {
                $totArtMtr = $artFabs->sum('mtr');
                $totArtQty = $artFabs->flatMap->quantities->sum('total_qty');
                $issueItem = JobCardIssueItem::where('job_card_entry_id', $jobCard->id)
                    ->whereIn('job_card_article_matrix_id', $artFabs->pluck('id'))
                    ->first();
                if ($issueItem) {
                    $issueItem->update([
                        'qty_issue' => $totArtMtr,
                        'produced_qty' => $totArtQty > 0 ? $totArtQty : $jobCard->grand_total_qty,
                    ]);
                }
            }

            // 5. Revert JobCardEntry grand totals and additional_qty
            $newGrandTotal = max(0, intval($jobCard->grand_total_qty) - $batchGrandExtraQty);
            $newFs = max(0, intval($jobCard->total_qty_fs ?? 0) - $batchGrandExtraFs);
            $newHs = max(0, intval($jobCard->total_qty_hs ?? 0) - $batchGrandExtraHs);
            $newAdditionalQty = max(0, intval($jobCard->additional_qty ?? 0) - $batchGrandExtraQty);

            $totalMtrAll = $jobCard->fabricDetails()->sum('mtr');
            $newAverage = ($newGrandTotal > 0) ? round($totalMtrAll / $newGrandTotal, 3) : ($jobCard->average ?? 0);

            $jobCard->update([
                'grand_total_qty' => $newGrandTotal,
                'total_qty_fs' => $newFs,
                'total_qty_hs' => $newHs,
                'additional_qty' => $newAdditionalQty,
                'average' => $newAverage,
            ]);

            // 6. Log activity
            $newData = $jobCard->fresh()->toArray();
            addLog('delete', 'Job Card Additional Batch #' . $batchNo . ' Deleted (- ' . $batchGrandExtraQty . ' pcs)', 'job_card_entries', $jobCard->id, $oldData, $newData);

            DB::commit();

            $successMsg = "Additional Batch #{$batchNo} deleted and quantities reverted successfully!";
            session()->flash('success', $successMsg);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $successMsg,
                    'redirect' => url('job_card_entries/additional-qty-history/' . $jobCard->id),
                    'new_grand_total' => $newGrandTotal,
                    'additional_qty' => $newAdditionalQty,
                ]);
            }

            return redirect('job_card_entries/additional-qty-history/' . $jobCard->id)->with('success', $successMsg);
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error deleting batch: ' . $e->getMessage()
                ], 500);
            }
            return back()->with('danger', 'Error deleting batch: ' . $e->getMessage());
        }
    }

    public function searchStockEntries(Request $request)
    {
        $term = $request->input('q', '');
        $isCanvas = false;
        
        if ($request->has('brand_id')) {
            $brand = \App\Models\Brand::find($request->input('brand_id'));
            if ($brand && stripos($brand->brand_name ?? '', 'CANVAS') !== false) {
                $isCanvas = true;
            }
        }

        $entries = StockEntry::with(['stockEntryItems.rawMaterial.uom', 'stockEntryItems.uom'])
            ->where(function ($q) use ($term) {
                $q->where('stock_entry_no', 'like', "%{$term}%")
                    ->orWhereHas('stockEntryItems', function ($q2) use ($term) {
                        $q2->where('art_no', 'like', "%{$term}%")
                            ->orWhereHas('rawMaterial', function ($q3) use ($term) {
                                $q3->where('name', 'like', "%{$term}%");
                            });
                    });
            });

        $entries = $entries->where(function ($q) {
            $q->where('entry_type', '!=', 'Stock Adjustment')
              ->orWhereNull('entry_type')
              ->orWhereHas('stockEntryItems', function ($sei) {
                  $sei->where('qty_in', '>', 0);
              });
        })->orderBy('id', 'desc')->limit(30)->get();

        $allItemIds = $entries->flatMap(fn ($e) => $e->stockEntryItems->pluck('id'))->all();
        $priorShortages = \App\Services\FabricStockAdjustmentService::getPriorShortagesByStockItemIds($allItemIds);

        $results = [];
        foreach ($entries as $entry) {
            $materialGroups = [];
            foreach ($entry->stockEntryItems as $item) {
                if (!$item->raw_material_id || !$item->rawMaterial) {
                    continue;
                }
                if ($entry->entry_type === 'Stock Adjustment' && (float) $item->qty_in <= 0) {
                    continue;
                }

                $uomCode = strtoupper(trim($item->uom->uom_code ?? ($item->rawMaterial->uom->uom_code ?? '')));

                if ($isCanvas) {
                    if ($item->rawMaterial->store_category_id != 2) {
                        continue;
                    }
                    if (in_array($uomCode, ['NOS', 'PCS', 'NO', 'NUMBER', 'NUMBERS'])) {
                        continue;
                    }
                }

                $name = $item->rawMaterial->name;

                $matchSe = stripos($entry->stock_entry_no, $term) !== false;
                $matchName = stripos($name, $term) !== false;
                $matchArtNo = stripos($item->art_no, $term) !== false;

                if ($term && !$matchSe && !$matchName && !$matchArtNo) {
                    continue;
                }

                $groupKey = 'art|' . $item->art_no;

                if (!isset($materialGroups[$groupKey])) {
                    $materialGroups[$groupKey] = [
                        'name' => $name,
                        'art_no' => $item->art_no,
                        'net_qty' => 0,
                        'uom' => $item->uom->uom_code ?? '',
                    ];
                }
                $shortage = (float) ($priorShortages[$item->id] ?? 0.0);
                $materialGroups[$groupKey]['net_qty'] += max(0, (float) $item->qty_in - (float) ($item->qty_out ?? 0) - $shortage);
            }

            foreach ($materialGroups as $key => $group) {
                $netQty = round($group['net_qty'], 3);

                if ($netQty <= 0) {
                    continue;
                }

                $combinedId = $entry->id . '::' . $key;
                $results[] = [
                    'id' => $combinedId,
                    'text' => $entry->stock_entry_no . ' | ' . $group['art_no'] . ' | ' . $group['name'] . ' | Qty: ' . $netQty . ' ' . $group['uom'],
                    'se_no' => $entry->stock_entry_no,
                    'art_no' => $group['art_no'],
                    'name' => $group['name'],
                    'qty' => $netQty . ' ' . $group['uom'],
                ];
            }
        }

        $seen = [];
        $unique = [];
        foreach ($results as $r) {
            if (!in_array($r['id'], $seen)) {
                $seen[] = $r['id'];
                $unique[] = $r;
            }
        }

        return response()->json(['results' => $unique]);
    }

    private function revertIssueItemStock(JobCardEntry $jobCard, JobCardIssueItem $existingItem, ?JobCardFabricDetail $fabricDetail = null): void
    {
        $qtyToRevert = floatval($existingItem->qty_issue ?? 0);
        if ($qtyToRevert <= 0) {
            return;
        }

        if ($existingItem->stock_entry_item_id) {
            $stockItem = StockEntryItem::find($existingItem->stock_entry_item_id);
            if ($stockItem) {
                $revert = min((float) ($stockItem->qty_out ?? 0), $qtyToRevert);
                $stockItem->qty_out = (float) ($stockItem->qty_out ?? 0) - $revert;
                $stockItem->save();
                $qtyToRevert = round($qtyToRevert - $revert, 4);
            }
        }

        if ($qtyToRevert <= 0) {
            return;
        }

        $matrix = $fabricDetail ?? JobCardFabricDetail::find($existingItem->job_card_article_matrix_id);
        $artNo = $matrix ? trim($matrix->art_no ?? '') : '';
        if (!$artNo && $existingItem->rawMaterial) {
            $artNo = trim($existingItem->rawMaterial->code ?? ($existingItem->rawMaterial->name ?? ''));
        }
        if (!$artNo) {
            return;
        }

        $artFilter = function ($q) use ($artNo) {
            $q->where('art_no', $artNo)
                ->orWhereHas('grnEntryItem', function ($q2) use ($artNo) {
                    $q2->where('art_no', $artNo);
                })
                ->orWhereHas('rawMaterial', function ($q2) use ($artNo) {
                    $q2->where('code', $artNo)->orWhere('name', $artNo);
                })
                ->orWhereHas('grnEntryItem.purchaseInvoiceItem.purchaseOrderItem', function ($q2) use ($artNo) {
                    $q2->where('art_no', $artNo);
                });
        };

        $seIds = [];
        if ($jobCard->stock_entry_ids) {
            $decoded = json_decode($jobCard->stock_entry_ids, true);
            if (is_array($decoded)) {
                foreach ($decoded as $cid) {
                    $seIds[] = strpos($cid, '::') !== false ? explode('::', $cid)[0] : $cid;
                }
            }
        }
        $seIds = array_values(array_unique(array_filter($seIds)));

        $revQuery = StockEntryItem::where('stock_type', 'raw_material')
            ->whereRaw('qty_out > 0')
            ->where($artFilter)
            ->orderBy('id', 'desc');

        if ($matrix && $matrix->stock_entry_id) {
            $revQuery->where('stock_entry_id', $matrix->stock_entry_id);
        } elseif (!empty($seIds)) {
            $revQuery->whereIn('stock_entry_id', $seIds);
        }

        foreach ($revQuery->get() as $ri) {
            if ($qtyToRevert <= 0) {
                break;
            }
            $take = min((float) $ri->qty_out, $qtyToRevert);
            $ri->qty_out = (float) $ri->qty_out - $take;
            $ri->save();
            $qtyToRevert = round($qtyToRevert - $take, 4);
        }

        // If a merged multi-SE fabric row still has qty left to revert, fall back to other selected SEs on the job card
        if ($qtyToRevert > 0.0001 && $matrix && $matrix->stock_entry_id && !empty($seIds)) {
            $otherSeIds = array_values(array_diff($seIds, [$matrix->stock_entry_id]));
            if (!empty($otherSeIds)) {
                $fallbackRev = StockEntryItem::where('stock_type', 'raw_material')
                    ->whereRaw('qty_out > 0')
                    ->whereIn('stock_entry_id', $otherSeIds)
                    ->where($artFilter)
                    ->orderBy('id', 'desc')
                    ->get();

                foreach ($fallbackRev as $ri) {
                    if ($qtyToRevert <= 0) {
                        break;
                    }
                    $take = min((float) $ri->qty_out, $qtyToRevert);
                    $ri->qty_out = (float) $ri->qty_out - $take;
                    $ri->save();
                    $qtyToRevert = round($qtyToRevert - $take, 4);
                }
            }
        }
    }

    private function syncStockDeduction($jobCard, $fabrics, array $previousFabricMtrs = [])
    {
        $seIds = [];
        if (request()->stock_entry_ids) {
            foreach (request()->stock_entry_ids as $cid) {
                $seIds[] = strpos($cid, '::') !== false ? explode('::', $cid)[0] : $cid;
            }
        }
        $seIds = array_values(array_unique(array_filter($seIds)));

        $artNoCounts = [];
        foreach ($fabrics as $f) {
            $fArt = trim((string) ($f['art_no'] ?? ''));
            if ($fArt !== '') {
                $artNoCounts[$fArt] = ($artNoCounts[$fArt] ?? 0) + 1;
            }
        }

        foreach ($fabrics as $index => $fabric) {
            $artNo = $fabric['art_no'] ?? null;
            $seId = $fabric['stock_entry_id'] ?? null;
            $qtyIssued = floatval($fabric['mtr'] ?? 0);
            if (!$artNo) {
                continue;
            }

            $fdQuery = $jobCard->fabricDetails()
                ->where(function ($q) {
                    $q->where('is_additional', 0)->orWhereNull('is_additional');
                })
                ->where('art_no', $artNo);
            if ($seId) {
                $fdQuery->where('stock_entry_id', $seId);
            }
            $fabricDetail = $fdQuery->first();
            if (!$fabricDetail) {
                continue;
            }

            $issueItem = JobCardIssueItem::where('job_card_entry_id', $jobCard->id)
                ->where('job_card_article_matrix_id', $fabricDetail->id)
                ->first();

            if ($issueItem) {
                $this->revertIssueItemStock($jobCard, $issueItem, $fabricDetail);
            }

            if ($qtyIssued <= 0) {
                if ($issueItem) {
                    $issueItem->delete();
                }
                continue;
            }

            $firstStockItemId = null;
            $weightedCost = 0;
            $remainingToDeduct = $qtyIssued;

            $rawStockDate = $fabric['stock_date'] ?? ($fabricDetail->stock_date ?? null);
            $targetDate = null;
            if (!empty($rawStockDate)) {
                try {
                    $targetDate = preg_match('/^\d{2}-\d{2}-\d{4}$/', trim((string) $rawStockDate))
                        ? Carbon::createFromFormat('d-m-Y', trim((string) $rawStockDate))->format('Y-m-d')
                        : Carbon::parse($rawStockDate)->format('Y-m-d');
                } catch (\Exception $e) {
                    $targetDate = null;
                }
            }

            $targetSeId = $fabricDetail->stock_entry_id ?? null;
            $candQuery = StockEntryItem::where('stock_type', 'raw_material')
                ->whereRaw('(qty_in - COALESCE(qty_out, 0)) > 0');

            $isMergedMultiSe = $targetSeId && count($seIds) > 1 && (($artNoCounts[trim((string) $artNo)] ?? 1) === 1);
            if ($isMergedMultiSe) {
                $candQuery->whereIn('stock_entry_id', $seIds);
            } elseif ($targetSeId) {
                $candQuery->where('stock_entry_id', $targetSeId);
            } elseif (!empty($seIds)) {
                $candQuery->whereIn('stock_entry_id', $seIds);
            }

            if ($targetDate) {
                $candQuery->whereHas('stockEntry', function ($q) use ($targetDate) {
                    $q->whereDate('stock_date', '<=', $targetDate);
                });
            }

            $candQuery->where(function ($q) use ($artNo) {
                $q->where('art_no', $artNo)
                    ->orWhereHas('grnEntryItem', function ($q2) use ($artNo) {
                        $q2->where('art_no', $artNo);
                    })
                    ->orWhereHas('rawMaterial', function ($q2) use ($artNo) {
                        $q2->where('code', $artNo)->orWhere('name', $artNo);
                    })
                    ->orWhereHas('grnEntryItem.purchaseInvoiceItem.purchaseOrderItem', function ($q2) use ($artNo) {
                        $q2->where('art_no', $artNo);
                    });
            });

            if ($targetDate) {
                $candQuery->orderByRaw(
                    "CASE WHEN DATE((SELECT stock_date FROM stock_entries WHERE stock_entries.id = stock_entry_items.stock_entry_id)) = ? THEN 0 ELSE 1 END ASC",
                    [$targetDate]
                )->orderByRaw(
                    "(SELECT stock_date FROM stock_entries WHERE stock_entries.id = stock_entry_items.stock_entry_id) ASC"
                );
            }
            if ($isMergedMultiSe) {
                $candQuery->orderByRaw('CASE WHEN stock_entry_id = ? THEN 0 ELSE 1 END', [(int) $targetSeId]);
            }

            $stockCandidates = $candQuery->orderBy('id', 'asc')->get();
            $priorShortages = \App\Services\FabricStockAdjustmentService::getPriorShortagesByStockItemIds($stockCandidates->pluck('id')->all());

            foreach ($stockCandidates as $stockItem) {
                if ($remainingToDeduct <= 0) {
                    break;
                }

                $shortage = (float) ($priorShortages[$stockItem->id] ?? 0.0);
                $available = max(0, round((float) $stockItem->qty_in - (float) ($stockItem->qty_out ?? 0) - $shortage, 4));
                if ($available <= 0) {
                    continue;
                }

                $take = min($available, $remainingToDeduct);
                $stockItem->qty_out = (float) ($stockItem->qty_out ?? 0) + $take;
                $stockItem->save();

                if (!$firstStockItemId) {
                    $firstStockItemId = $stockItem->id;
                }
                $weightedCost += ($take * $stockItem->price);
                $remainingToDeduct = round($remainingToDeduct - $take, 4);
            }

            $deductedQty = round($qtyIssued - $remainingToDeduct, 4);
            $artKey = trim((string) $artNo);
            $previousMtr = (float) ($previousFabricMtrs[$artKey] ?? 0);

            if ($remainingToDeduct > 0.001) {
                $absorbable = max(0, round($previousMtr - $deductedQty, 4));
                if ($absorbable > 0) {
                    $absorbed = min($remainingToDeduct, $absorbable);
                    $remainingToDeduct = round($remainingToDeduct - $absorbed, 4);
                    $previousFabricMtrs[$artKey] = max(0, round($previousMtr - $deductedQty - $absorbed, 4));
                }
                if ($remainingToDeduct > 0.001) {
                    throw new \Exception("Insufficient stock for $artNo! Shortage: $remainingToDeduct. Please adjust your Stock Entry selection.");
                }
            } else {
                $previousFabricMtrs[$artKey] = max(0, round($previousMtr - $deductedQty, 4));
            }

            // Do not create or keep a fake JobCardIssueItem when stock was already written off via prior adjustments
            if ($deductedQty <= 0.001) {
                if ($issueItem) {
                    $issueItem->delete();
                }
                continue;
            }

            $effectiveIssuedQty = $deductedQty;
            $unitPrice = ($effectiveIssuedQty > 0) ? ($weightedCost / $effectiveIssuedQty) : 0;
            $producedQty = $jobCard->grand_total_qty ?? 0;
            $totalCost = $effectiveIssuedQty * $unitPrice;
            $costPerPc = ($producedQty > 0) ? ($totalCost / $producedQty) : 0;

            $preservedQtyUsed = $issueItem && $issueItem->qty_used !== null && abs(floatval($issueItem->qty_used) - floatval($issueItem->qty_issue)) > 0.001
                ? $issueItem->qty_used
                : $effectiveIssuedQty;

            $issueData = [
                'job_card_entry_id' => $jobCard->id,
                'job_card_article_matrix_id' => $fabricDetail->id,
                'qty_issue' => $effectiveIssuedQty,
                'qty_used' => $preservedQtyUsed,
                'unit_price' => $unitPrice,
                'total_cost' => $totalCost,
                'produced_qty' => $producedQty,
                'cost_per_pc' => $costPerPc,
                'stock_entry_item_id' => $firstStockItemId,
                'raw_material_id' => ($firstStockItemId ? StockEntryItem::find($firstStockItemId)->raw_material_id : null),
                'updated_by' => auth()->id()
            ];

            $match = [
                'job_card_entry_id' => $jobCard->id,
                'job_card_article_matrix_id' => $fabricDetail->id,
            ];

            if (!$issueItem) {
                $issueData['created_by'] = auth()->id();
            }

            JobCardIssueItem::updateOrCreate($match, $issueData);
        }

        $this->updateJobCardOverallPricing($jobCard);
    }

    private function updateJobCardOverallPricing($jobCard)
    {
        $totalFabricMtr = $jobCard->fabricDetails()->sum('mtr');
        $grandTotalQty = $jobCard->grand_total_qty ?? 0;
        $overallAverage = ($grandTotalQty > 0) ? ($totalFabricMtr / $grandTotalQty) : 0;

        $totalPrice = $jobCard->issueItems()->sum('cost_per_pc');

        $jobCard->update([
            'average' => $overallAverage,
            'price_fs' => $totalPrice,
            'price_hs' => 0
        ]);
    }

    public function getStockEntryDetails(Request $request)
    {
        $ids = $request->input('ids', []);
        $jobCardId = $request->input('job_card_id');

        if (empty($ids)) {
            return response()->json(['art_data' => [], 'art_numbers' => []]);
        }

        $issuedQtys = collect();
        if ($jobCardId) {
            $issuedQtys = JobCardIssueItem::where('job_card_entry_id', $jobCardId)
                ->with(['fabricDetail', 'rawMaterial', 'stockEntryItem'])
                ->get()
                ->groupBy(function ($item) {
                    return trim($item->fabricDetail->art_no ?? ($item->stockEntryItem->art_no ?? ($item->rawMaterial->code ?? '')));
                })
                ->map(function ($items) {
                    return $items->sum('qty_issue');
                });
        }

        $savedFabricDetails = collect();
        $savedFabricMtrs = collect();
        if ($jobCardId) {
            $allSavedFabrics = JobCardFabricDetail::where('job_card_entry_id', $jobCardId)->get();
            $savedFabricDetails = $allSavedFabrics->keyBy(function ($item) {
                return trim($item->art_no);
            });
            $savedFabricMtrs = $allSavedFabrics->groupBy(function ($item) {
                return trim($item->art_no);
            })->map(function ($items) {
                return $items->sum('mtr');
            });
        }

        $stockEntryIds = [];
        $filters = [];
        foreach ($ids as $combinedId) {
            if (strpos($combinedId, '::') !== false) {
                list($seId, $target) = explode('::', $combinedId, 2);
                $stockEntryIds[] = $seId;
                if (strpos($target, '|') !== false) {
                    list($type, $val) = explode('|', $target, 2);
                    $filters[$seId][] = ['type' => $type, 'val' => $val];
                }
            } else {
                $stockEntryIds[] = $combinedId;
            }
        }

        $stockEntryIds = array_unique($stockEntryIds);

        $stockItems = StockEntryItem::whereIn('stock_entry_id', $stockEntryIds)->with(['stockEntry', 'rawMaterial.uom', 'storeCategory', 'uom', 'brand', 'grnEntryItem.purchaseInvoiceItem.fabricWidth'])->get();

        $filteredItems = $stockItems->filter(function ($item) use ($filters) {
            $seId = $item->stock_entry_id;
            if (!isset($filters[$seId])) {
                return true;
            }

            foreach ($filters[$seId] as $f) {
                if ($f['type'] === 'rm' && $item->raw_material_id == $f['val'])
                    return true;
                if ($f['type'] === 'item' && $item->item_id == $f['val'])
                    return true;
                if ($f['type'] === 'art' && $item->art_no == $f['val'])
                    return true;
            }

            return false;
        });

        $idOrderMap = array_flip($ids);
        $filteredItems = $filteredItems->sortBy(function ($item) use ($idOrderMap, $filters) {
            $seId = (string) $item->stock_entry_id;
            if (isset($filters[$seId])) {
                foreach ($filters[$seId] as $f) {
                    if (
                        ($f['type'] === 'rm' && $item->raw_material_id == $f['val']) ||
                        ($f['type'] === 'item' && $item->item_id == $f['val']) ||
                        ($f['type'] === 'art' && $item->art_no == $f['val'])
                    ) {
                        $combinedId = $seId . '::' . $f['type'] . '|' . $f['val'];
                        if (isset($idOrderMap[$combinedId]))
                            return $idOrderMap[$combinedId];
                    }
                }
            }

            return $idOrderMap[$seId] ?? 999;
        });

        $filteredItems = $filteredItems->map(function ($item) {
            $item->composite_key = trim($item->art_no);
            return $item;
        });

        $allKeys = $filteredItems->pluck('composite_key')->unique()->toArray();

        // Only return items belonging to currently selected stock entries.
        // Saved issued quantities are used below to restore total_available for selected items,
        // not to re-inject removed/orphaned rows with blank name & missing SE number.
        $finalKeys = array_values($allKeys);

        $groupedItems = $filteredItems->groupBy('composite_key');
        $priorShortages = \App\Services\FabricStockAdjustmentService::getPriorShortagesByStockItemIds($filteredItems->pluck('id')->all());

        $artData = collect($finalKeys)->map(function ($artNo) use ($groupedItems, $issuedQtys, $savedFabricDetails, $savedFabricMtrs, $priorShortages) {
            $items = $groupedItems->get($artNo) ?? collect();
            $firstItem = $items->first();

            $seId = $firstItem ? $firstItem->stock_entry_id : null;
            $rawMaterial = $firstItem ? $firstItem->rawMaterial : RawMaterial::where('code', $artNo)->first();

            $uomCode = null;
            if ($firstItem && $firstItem->uom) {
                $uomCode = $firstItem->uom->uom_code;
            } elseif ($rawMaterial && $rawMaterial->uom) {
                $uomCode = $rawMaterial->uom->uom_code;
            }
            $totalPriorShortage = 0.0;
            $netQty = $items->sum(function ($item) use ($priorShortages, &$totalPriorShortage) {
                $shortage = (float) ($priorShortages[$item->id] ?? 0.0);
                $totalPriorShortage += $shortage;
                return max(0, (float) ($item->qty_in ?? 0) - (float) ($item->qty_out ?? 0) - $shortage);
            });

            $alreadyIssued = (float) ($issuedQtys[$artNo] ?? 0);
            $savedMtrSum = (float) ($savedFabricMtrs[$artNo] ?? 0);
            $totalDeducted = (float) $items->sum('qty_out') + $totalPriorShortage;
            if ($savedMtrSum > 0 && $totalDeducted > 0) {
                $alreadyIssued = max($alreadyIssued, min($savedMtrSum, $totalDeducted));
            }
            
            $savedDetail = $savedFabricDetails->get($artNo);
            $savedStockTotalQty = $savedDetail ? $savedDetail->stock_total_qty : null;
            $savedMtr = $savedDetail ? $savedDetail->mtr : null;
            $savedStockDate = ($savedDetail && $savedDetail->stock_date) ? Carbon::parse($savedDetail->stock_date)->format('d-m-Y') : null;

            $stockBatches = $items->map(function ($item) use ($priorShortages) {
                $shortage = (float) ($priorShortages[$item->id] ?? 0.0);
                $avail = max(0, (float) ($item->qty_in ?? 0) - (float) ($item->qty_out ?? 0) - $shortage);
                $seDate = ($item->stockEntry && $item->stockEntry->stock_date)
                    ? Carbon::parse($item->stockEntry->stock_date)->format('Y-m-d')
                    : null;
                return [
                    'stock_date' => $seDate,
                    'available' => $avail,
                ];
            })->values();

            $seNos = $items->map(function($item) {
                return $item->stockEntry ? $item->stockEntry->stock_entry_no : null;
            })->filter()->unique()->implode(', ');

            $itemBrandName = strtoupper(trim((string) ($firstItem && $firstItem->brand ? $firstItem->brand->brand_name : '')));
            $itemStoreCatId = $firstItem ? (int) ($firstItem->store_category_id ?? 0) : 0;
            $rmStoreCatId = $rawMaterial ? (int) ($rawMaterial->store_category_id ?? 0) : 0;
            $isDhoti = ($itemStoreCatId === 7 || $rmStoreCatId === 7 || in_array($itemBrandName, ['DHOTIS', 'DHOTI'], true));

            return [
                'art_no' => $artNo,
                'actual_art_no' => $artNo,
                'stock_entry_id' => $seId != '0' ? $seId : null,
                'art_name' => $rawMaterial ? $rawMaterial->name : null,
                'stock_entry_nos' => $seNos,
                'mtr' => $netQty,
                'already_issued' => $alreadyIssued,
                'total_available' => $netQty + $alreadyIssued,
                'saved_stock_total_qty' => $savedStockTotalQty,
                'saved_mtr' => $savedMtr,
                'saved_stock_date' => $savedStockDate,
                'stock_batches' => $stockBatches,
                'uom_code' => $uomCode,
                'store_category_id' => $rawMaterial ? $rawMaterial->store_category_id : 1,
                'is_dhoti' => $isDhoti,
                'raw_material_id' => $rawMaterial ? $rawMaterial->id : null,
                'fabric_type_id' => $firstItem ? ($firstItem->fabric_type_id ?? ($firstItem->grnEntryItem->fabric_type_id ?? null)) : null,
                'width' => $firstItem && $firstItem->grnEntryItem && $firstItem->grnEntryItem->purchaseInvoiceItem && $firstItem->grnEntryItem->purchaseInvoiceItem->fabricWidth ? $firstItem->grnEntryItem->purchaseInvoiceItem->fabricWidth->id : null,
                'fs_cons' => $rawMaterial && $rawMaterial->standardConsumption ? $rawMaterial->standardConsumption->fs_qty : null,
                'hs_cons' => $rawMaterial && $rawMaterial->standardConsumption ? $rawMaterial->standardConsumption->hs_qty : null,
            ];
        })->values();
        $artData = $this->attachGrnImagesToArtData($artData);
        return response()->json([
            'art_data' => $artData,
            'art_numbers' => $artData->pluck('art_no'),
        ]);
    }


    public function getSizeRatioDetails($id)
    {
        $sizeRatio = SizeRatio::find($id);
        return response()->json($sizeRatio);
    }

    public function getPoDetails($id)
    {
        $po = PurchaseOrder::with(['items.fabricWidth'])->find($id);
        if (!$po)
            return response()->json(['error' => 'PO not found'], 404);
        $invoiceIds = PurchaseInvoice::where('purchase_order_id', $po->id)->pluck('id');
        $grns = GrnEntry::whereIn('purchase_invoice_id', $invoiceIds)->get();
        $grnIds = $grns->pluck('id');
        $artData = GrnEntryItem::whereIn('grn_entry_id', $grnIds)->with(['purchaseInvoiceItem.uom', 'purchaseInvoiceItem.rawMaterial.uom', 'purchaseInvoiceItem.fabricWidth', 'grnEntry', 'stockEntryItems'])
            ->get()->groupBy('art_no')
            ->map(function ($items, $artNo) {
                $firstItem = $items->first();
                $uom = $firstItem->purchaseInvoiceItem->uom->uom_code ?? ($firstItem->purchaseInvoiceItem->rawMaterial->uom->uom_code ?? null);

                $rawMaterial = $firstItem->purchaseInvoiceItem->rawMaterial ?? null;
                $catId = $rawMaterial ? $rawMaterial->store_category_id : 1;

                $grnStockItems = $items->filter(function ($item) {
                    return $item->stockEntryItems->isNotEmpty();
                })->flatMap(function ($item) {
                    return $item->stockEntryItems;
                });
                $grnPriorShortages = \App\Services\FabricStockAdjustmentService::getPriorShortagesByStockItemIds($grnStockItems->pluck('id')->all());

                return [
                    'art_no' => $artNo,
                    'art_name' => $firstItem->purchaseInvoiceItem->rawMaterial->name ?? ($firstItem->fabricType->name ?? null),
                    'mtr' => $grnStockItems->sum(function ($stockItem) use ($grnPriorShortages) {
                        $shortage = (float) ($grnPriorShortages[$stockItem->id] ?? 0.0);
                        return max(0, (float) $stockItem->qty_in - (float) ($stockItem->qty_out ?? 0) - $shortage);
                    }),
                    'uom_code' => $uom,
                    'store_category_id' => $catId,
                    'raw_material_id' => $rawMaterial ? $rawMaterial->id : null,
                    'grn_no' => $firstItem->grnEntry->grn_number ?? null,
                    'width' => $firstItem->purchaseInvoiceItem->fabricWidth->id ?? null
                ];
            })->values();

        if ($artData->isEmpty()) {
            $po->load(['items.uom', 'items.rawMaterial.uom']);
            $artData = collect($po->items)->map(function ($item) use ($grnIds) {
                $item->load('fabricWidth');
                $uom = null;
                if ($item->uom) {
                    $uom = $item->uom->uom_code;
                } elseif ($item->rawMaterial && $item->rawMaterial->uom) {
                    $uom = $item->rawMaterial->uom->uom_code;
                }

                $catId = ($item->rawMaterial) ? $item->rawMaterial->store_category_id : 1;

                $fallbackStock = 0;
                if ($item->raw_material_id) {
                    $fallbackStock = StockEntryItem::whereIn('grn_entry_item_id', function ($q) use ($grnIds) {
                        $q->select('id')->from('grn_entry_items')->whereIn('grn_entry_id', $grnIds);
                    })->where('raw_material_id', $item->raw_material_id)->sum(DB::raw('qty_in - COALESCE(qty_out, 0)'));
                }

                return [
                    'art_no' => $item->art_no,
                    'art_name' => $item->rawMaterial->name ?? ($item->fabricType->name ?? null),
                    'mtr' => $fallbackStock > 0 ? $fallbackStock : $item->quantity,
                    'uom_code' => $uom,
                    'store_category_id' => $catId,
                    'raw_material_id' => $item->raw_material_id,
                    'grn_no' => $item->grn_no,
                    'width' => $item->fabricWidth->id ?? null
                ];
            })->unique('art_no')->values();
        }
        $artData = $this->attachGrnImagesToArtData($artData);
        return response()->json([
            'po' => $po,
            'art_data' => $artData,
            'art_numbers' => $artData->pluck('art_no'),
            'linked_grns' => $grnIds
        ]);
    }

    public function checkStock(Request $request, $id)
    {
        $po = PurchaseOrder::with(['items.rawMaterial'])->find($id);
        if (!$po)
            return response()->json(['error' => 'PO not found'], 404);

        $jobCardId = $request->query('job_card_id');
        $issuedQtys = [];
        if ($jobCardId) {
            $issuedQtys = JobCardIssueItem::where('job_card_entry_id', $jobCardId)
                ->with(['fabricDetail', 'rawMaterial', 'stockEntryItem'])
                ->get()
                ->groupBy(function ($item) {
                    return trim($item->fabricDetail->art_no ?? ($item->stockEntryItem->art_no ?? ($item->rawMaterial->code ?? '')));
                })
                ->map(function ($items) {
                    return $items->sum('qty_issue');
                });
        }

        $invoiceIds = PurchaseInvoice::where('purchase_order_id', $po->id)->pluck('id');
        $grnIds = GrnEntry::whereIn('purchase_invoice_id', $invoiceIds)->pluck('id');

        $artData = GrnEntryItem::whereIn('grn_entry_id', $grnIds)->with(['purchaseInvoiceItem.rawMaterial', 'purchaseInvoiceItem.fabricWidth', 'grnEntry', 'stockEntryItems'])->get()->groupBy('art_no')->map(function ($items, $artNo) use ($issuedQtys, $jobCardId) {
            $firstItem = $items->first();
            $rawMaterial = $firstItem->purchaseInvoiceItem->rawMaterial ?? null;
            $catId = $rawMaterial ? $rawMaterial->store_category_id : 1;

            $netStock = $items->flatMap(function ($item) {
                return $item->stockEntryItems;
            })->sum(function ($stockItem) use ($jobCardId) {
                return $jobCardId ? ($stockItem->qty_in ?? 0) : (($stockItem->qty_in ?? 0) - ($stockItem->qty_out ?? 0));
            });

            $alreadyIssued = (float) ($issuedQtys[$artNo] ?? 0);
            if ($alreadyIssued <= 0) {
                $savedMtrSum = (float) ($savedFabricMtrs[$artNo] ?? 0);
                $totalOut = (float) $items->sum('qty_out');
                if ($savedMtrSum > 0 && $totalOut > 0) {
                    $alreadyIssued = min($savedMtrSum, $totalOut);
                }
            }

            return [
                'art_no' => $artNo,
                'art_name' => $rawMaterial->name ?? ($firstItem->fabricType->name ?? null),
                'mtr' => (float) $netStock,
                'already_issued' => $alreadyIssued,
                'total_available' => $jobCardId ? (float) $netStock : ((float) $netStock + $alreadyIssued),
                'store_category_id' => $catId,
                'raw_material_id' => $rawMaterial ? $rawMaterial->id : null,
                'grn_no' => $firstItem->grnEntry->grn_number ?? null,
                'uom_code' => $rawMaterial->uom->uom_code ?? null,
                'width' => $firstItem->purchaseInvoiceItem->fabricWidth->id ?? null
            ];
        })->values();

        if ($artData->isEmpty()) {
            $artData = $po->items->map(function ($item) use ($grnIds, $issuedQtys) {
                $netStock = 0;
                if ($item->raw_material_id) {
                    $netStock = StockEntryItem::whereIn('grn_entry_item_id', function ($q) use ($grnIds) {
                        $q->select('id')->from('grn_entry_items')->whereIn('grn_entry_id', $grnIds);
                    })
                        ->where('raw_material_id', $item->raw_material_id)
                        ->sum(DB::raw('qty_in - COALESCE(qty_out, 0)'));
                } else {
                    $netStock = GrnEntryItem::where('art_no', $item->art_no)
                        ->whereHas('grnEntry.purchaseInvoice', function ($q) use ($item) {
                            $q->where('purchase_order_id', $item->purchase_order_id);
                        })->with('stockEntryItems')->get()
                        ->flatMap(function ($item) {
                            return $item->stockEntryItems;
                        })
                        ->sum(function ($si) {
                            return $si->qty_in - ($si->qty_out ?? 0);
                        });
                }

                $alreadyIssued = (float) ($issuedQtys[$item->art_no] ?? 0);

                return [
                    'art_no' => $item->art_no,
                    'art_name' => $item->rawMaterial->name ?? ($item->fabricType->name ?? null),
                    'mtr' => (float) $netStock + $alreadyIssued,
                    'already_issued' => $alreadyIssued,
                    'store_category_id' => $item->rawMaterial ? $item->rawMaterial->store_category_id : 1,
                    'raw_material_id' => $item->raw_material_id,
                    'grn_no' => $item->grn_no,
                    'uom_code' => $item->rawMaterial->uom->uom_code ?? null,
                    'width' => $item->fabricWidth->id ?? null
                ];
            })->unique('art_no')->values();
        }
        $artData = $this->attachGrnImagesToArtData($artData);
        return response()->json(['art_data' => $artData]);
    }

    public function deleteImage($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('edit job-card')) {
            return unauthorizedRedirect();
        }
        $image = JobCardImage::findOrFail($id);
        $oldData = $image->toArray();
        $filePath = public_path($image->image);
        if (file_exists($filePath)) {
            unlink($filePath);
        }
        $image->delete();
        addLog('delete', 'Job Card Image', 'job_card_images', $id, $oldData, null);
        return response()->json(['success' => true, 'message' => 'Image deleted successfully']);
    }

    public function fabricConsumptionPdf($id)
    {
        $jobCard = JobCardEntry::with([
            'brand',
            'fabricDetails.quantities',
            'purchaseOrder.items.rawMaterial.uom',
            'purchaseOrder.supplier',
            'purchaseOrder.items.uom',
            'purchaseOrder.items.brand',
            'issueItems.fabricDetail.quantities',
            'issueItems.rawMaterial',
            'issueItems.stockEntryItem.grnEntryItem.purchaseInvoiceItem.purchaseOrderItem.fabricWidth'
        ])->findOrFail($id);

        $maps = $this->getJobCardMaps($jobCard);
        $artCategoryMap = $maps['artCategoryMap'];
        $artDhotiMap = $maps['artDhotiMap'] ?? [];

        $artTotalMap = [];
        $artMtrMap = [];
        foreach ($jobCard->fabricDetails as $detail) {
            $trimmedArtNo = trim($detail->art_no ?? '');

            if (($artCategoryMap[$trimmedArtNo] ?? 1) != 1 || !empty($artDhotiMap[$trimmedArtNo])) {
                continue;
            }

            $total = $detail->quantities->sum('total_qty');
            if (!isset($artTotalMap[$trimmedArtNo])) {
                $artTotalMap[$trimmedArtNo] = 0;
                $artMtrMap[$trimmedArtNo] = 0;
            }
            $artTotalMap[$trimmedArtNo] += $total;
            $artMtrMap[$trimmedArtNo] += floatval($detail->mtr);
        }

        $filteredIssueItems = $jobCard->issueItems->filter(function ($item) use ($artCategoryMap, $artDhotiMap) {
            $artNo = trim($item->fabricDetail->art_no ?? ($item->rawMaterial?->code ?? ''));
            if ($item->rawMaterial && $item->rawMaterial->store_category_id != 1) {
                return false;
            }
            if (!empty($artDhotiMap[$artNo])) {
                return false;
            }
            return (($artCategoryMap[$artNo] ?? 1) == 1);
        });

        $issueItemsGrouped = $filteredIssueItems->groupBy(function ($item) {
            return trim($item->fabricDetail->art_no ?? ($item->rawMaterial?->code ?? 'N/A'));
        });

        $allFabricArtNos = array_unique(array_merge(
            array_keys($artTotalMap),
            $issueItemsGrouped->keys()->toArray()
        ));

        $issueItems = collect($allFabricArtNos)->map(function ($artNo) use ($issueItemsGrouped, $artTotalMap, $artMtrMap, $jobCard) {
            $items = $issueItemsGrouped->get($artNo) ?? collect();

            $stockUnitPrice = $items->map(function ($item) {
                return $item->stockEntryItem->price ?? null;
            })->filter(function ($price) {
                return $price !== null && $price > 0;
            })->avg();

            $sizeLabel = $items->map(function ($item) {
                return $item->stockEntryItem?->grnEntryItem?->purchaseInvoiceItem?->purchaseOrderItem?->fabricWidth?->width;
            })->filter(function ($width) {
                return !is_null($width) && $width !== '';
            })->first();

            $finalPrice = $stockUnitPrice > 0 ? $stockUnitPrice : $items->average('unit_price');
            if ($finalPrice <= 0) {
                $seIds = [];
                if ($jobCard->stock_entry_ids) {
                    $ids = is_array($jobCard->stock_entry_ids) ? $jobCard->stock_entry_ids : json_decode($jobCard->stock_entry_ids, true);
                    if ($ids) {
                        foreach ($ids as $idStr) {
                            $seIds[] = strpos($idStr, '::') !== false ? explode('::', $idStr)[0] : $idStr;
                        }
                    }
                }
                if (!empty($seIds)) {
                    $finalPrice = \App\Models\StockEntryItem::whereIn('stock_entry_id', $seIds)->where('art_no', $artNo)->where('price', '>', 0)->value('price') ?? 0;
                }
                if ($finalPrice <= 0 && $jobCard->purchase_order_id) {
                    $invoiceIds = \App\Models\PurchaseInvoice::where('purchase_order_id', $jobCard->purchase_order_id)->pluck('id');
                    $grnItem = \App\Models\GrnEntryItem::whereIn('grn_entry_id', function ($query) use ($invoiceIds) {
                        $query->select('id')->from('grn_entries')->whereIn('purchase_invoice_id', $invoiceIds);
                    })->where('art_no', $artNo)
                      ->with('purchaseInvoiceItem')
                      ->first();
                    if ($grnItem) {
                        $finalPrice = $grnItem->purchaseInvoiceItem->rate ?? ($grnItem->rate ?? 0);
                    }
                }
            }

            $width = $items->map(function ($item) {
                return $item->fabricDetail && $item->fabricDetail->fabricSize ? $item->fabricDetail->fabricSize->width : null;
            })->filter()->first();

            $producedQty = ($artTotalMap[trim($artNo)] ?? 0) > 0 ? $artTotalMap[trim($artNo)] : ($jobCard->grand_total_qty ?? $items->max('produced_qty'));
            $allocatedMtr = $artMtrMap[trim($artNo)] ?? 0;
            $qtyIssue = $items->isNotEmpty() ? max($items->sum('qty_issue'), $allocatedMtr) : $allocatedMtr;
            $qtyUsed = $items->sum('qty_used');
            $qtyWastage = $items->sum('qty_wastage');
            $qtyAdjusted = $items->sum('qty_adjusted');
            $balance = ($qtyIssue + $qtyAdjusted) - $qtyUsed - $qtyWastage;

            return (object) [
                'art_no' => $artNo,
                'raw_material_id' => $items->pluck('raw_material_id')->filter()->first(),
                'produced_qty' => $producedQty,
                'qty_issue' => $qtyIssue,
                'qty_wastage' => $qtyWastage,
                'qty_used' => $qtyUsed,
                'qty_adjusted' => $qtyAdjusted,
                'balance' => $balance,
                'unit_price' => $finalPrice,
                'size_label' => $sizeLabel,
                'width' => $width,
            ];
        })->values();
        $invoiceIds = PurchaseInvoice::where('purchase_order_id', $jobCard->purchase_order_id)->pluck('id');
        $grnItems = GrnEntryItem::whereIn('grn_entry_id', function ($query) use ($invoiceIds) {
            $query->select('id')->from('grn_entries')->whereIn('purchase_invoice_id', $invoiceIds);
        })->with(['purchaseInvoiceItem.rawMaterial.uom', 'purchaseInvoiceItem.uom', 'purchaseInvoiceItem.fabricWidth', 'purchaseInvoiceItem.purchaseOrderItem.fabricWidth', 'fabricType', 'storeLocation'])->get();

        $artMaterialMap = [];
        $artUomMap = [];
        $artLocationMap = [];

        foreach ($grnItems as $item) {
            $trimmedArtNo = trim($item->art_no ?? '');
            $purchaseOrderItem = $item->purchaseInvoiceItem->purchaseOrderItem ?? null;
            $name = $item->purchaseInvoiceItem->rawMaterial->name ?? ($item->fabricType->name ?? null);
            if ($name && !isset($artMaterialMap[$trimmedArtNo])) {
                $artMaterialMap[$trimmedArtNo] = $name;
            }
            if ($item->storeLocation && !isset($artLocationMap[$trimmedArtNo])) {
                $artLocationMap[$trimmedArtNo] = $item->storeLocation->store_location;
            }
            $uom = $item->purchaseInvoiceItem->uom->uom_code ?? ($item->purchaseInvoiceItem->rawMaterial->uom->uom_code ?? null);
            if ($uom && !isset($artUomMap[$trimmedArtNo])) {
                $artUomMap[$trimmedArtNo] = $uom;
            }
        }

        $pdf = Pdf::loadView('job_card_entry.fabric_consumption_pdf', compact('jobCard', 'issueItems', 'artMaterialMap', 'artUomMap', 'artLocationMap'));
        $pdf->setPaper('A4', 'landscape');

        $filename = 'Fabric_Consumption_' . str_replace(['/', '\\'], '_', $jobCard->job_card_no) . '.pdf';
        return $pdf->stream($filename);
    }

    public function accessoriesConsumptionPdf($id)
    {
        $jobCard = JobCardEntry::with([
            'brand',
            'fabricDetails.quantities',
            'purchaseOrder.items.rawMaterial.uom',
            'purchaseOrder.supplier',
            'purchaseOrder.items.uom',
            'purchaseOrder.items.brand',
            'issueItems.fabricDetail.quantities',
            'issueItems.rawMaterial',
            'issueItems.stockEntryItem.grnEntryItem.purchaseInvoiceItem.purchaseOrderItem.fabricWidth'
        ])->findOrFail($id);

        $maps = $this->getJobCardMaps($jobCard);
        $artCategoryMap = $maps['artCategoryMap'];
        $artDhotiMap = $maps['artDhotiMap'] ?? [];

        $artTotalMap = [];
        foreach ($jobCard->fabricDetails as $detail) {
            $trimmedArtNo = trim($detail->art_no ?? '');

            $catId = (int) ($artCategoryMap[$trimmedArtNo] ?? 1);
            if ($catId == 1 || $catId == 7 || !empty($artDhotiMap[$trimmedArtNo])) {
                continue;
            }

            $total = $detail->quantities->sum('total_qty');
            if (!isset($artTotalMap[$trimmedArtNo])) {
                $artTotalMap[$trimmedArtNo] = 0;
            }
            $artTotalMap[$trimmedArtNo] += $total;
        }

        $filteredIssueItems = $jobCard->issueItems->filter(function ($item) use ($artCategoryMap, $artDhotiMap) {
            $artNo = trim($item->fabricDetail->art_no ?? ($item->rawMaterial?->code ?? ''));
            if ($item->rawMaterial && in_array((int) $item->rawMaterial->store_category_id, [1, 7], true)) {
                return false;
            }
            if (!empty($artDhotiMap[$artNo])) {
                return false;
            }
            $catId = (int) ($artCategoryMap[$artNo] ?? 2);
            return ($catId != 1 && $catId != 7);
        });

        $issueItemsGrouped = $filteredIssueItems->groupBy(function ($item) {
            return trim($item->fabricDetail->art_no ?? ($item->rawMaterial?->code ?? 'N/A'));
        });

        $allAccArtNos = array_unique(array_merge(
            array_keys($artTotalMap),
            $issueItemsGrouped->keys()->toArray()
        ));

        $issueItems = collect($allAccArtNos)->map(function ($artNo) use ($issueItemsGrouped, $artTotalMap, $jobCard) {
            $items = $issueItemsGrouped->get($artNo) ?? collect();

            $stockUnitPrice = $items->map(function ($item) {
                return $item->stockEntryItem->price ?? null;
            })->filter(function ($price) {
                return $price !== null && $price > 0;
            })->avg();

            $finalPrice = $stockUnitPrice > 0 ? $stockUnitPrice : $items->average('unit_price');
            if ($finalPrice <= 0) {
                $seIds = [];
                if ($jobCard->stock_entry_ids) {
                    $ids = is_array($jobCard->stock_entry_ids) ? $jobCard->stock_entry_ids : json_decode($jobCard->stock_entry_ids, true);
                    if ($ids) {
                        foreach ($ids as $idStr) {
                            $seIds[] = strpos($idStr, '::') !== false ? explode('::', $idStr)[0] : $idStr;
                        }
                    }
                }
                if (!empty($seIds)) {
                    $finalPrice = \App\Models\StockEntryItem::whereIn('stock_entry_id', $seIds)->where('art_no', $artNo)->where('price', '>', 0)->value('price') ?? 0;
                }
                if ($finalPrice <= 0 && $jobCard->purchase_order_id) {
                    $invoiceIds = \App\Models\PurchaseInvoice::where('purchase_order_id', $jobCard->purchase_order_id)->pluck('id');
                    $grnItem = \App\Models\GrnEntryItem::whereIn('grn_entry_id', function ($query) use ($invoiceIds) {
                        $query->select('id')->from('grn_entries')->whereIn('purchase_invoice_id', $invoiceIds);
                    })->where('art_no', $artNo)
                      ->with('purchaseInvoiceItem')
                      ->first();
                    if ($grnItem) {
                        $finalPrice = $grnItem->purchaseInvoiceItem->rate ?? ($grnItem->rate ?? 0);
                    }
                }
            }

            $producedQty = ($artTotalMap[trim($artNo)] ?? 0) > 0 ? $artTotalMap[trim($artNo)] : ($jobCard->grand_total_qty ?? $items->max('produced_qty'));
            $qtyIssue = $items->sum('qty_issue');
            $qtyUsed = $items->sum('qty_used');
            $qtyWastage = $items->sum('qty_wastage');
            $qtyAdjusted = $items->sum('qty_adjusted');
            $balance = $items->isNotEmpty() ? $items->sum('balance') : (($qtyIssue + $qtyAdjusted) - $qtyUsed - $qtyWastage);

            return (object) [
                'art_no' => $artNo,
                'raw_material_id' => $items->pluck('raw_material_id')->filter()->first(),
                'produced_qty' => $producedQty,
                'qty_issue' => $qtyIssue,
                'qty_wastage' => $qtyWastage,
                'qty_used' => $qtyUsed,
                'qty_adjusted' => $qtyAdjusted,
                'balance' => $balance,
                'unit_price' => $finalPrice,
            ];
        })->values();

        $invoiceIds = PurchaseInvoice::where('purchase_order_id', $jobCard->purchase_order_id)->pluck('id');
        $grnItems = GrnEntryItem::whereIn('grn_entry_id', function ($query) use ($invoiceIds) {
            $query->select('id')->from('grn_entries')->whereIn('purchase_invoice_id', $invoiceIds);
        })->with(['purchaseInvoiceItem.rawMaterial.uom', 'purchaseInvoiceItem.uom', 'fabricType', 'storeLocation'])->get();

        $artMaterialMap = [];
        $artUomMap = [];
        $artLocationMap = [];

        foreach ($grnItems as $item) {
            $trimmedArtNo = trim($item->art_no ?? '');
            $name = $item->purchaseInvoiceItem->rawMaterial->name ?? ($item->fabricType->name ?? null);
            if ($name && !isset($artMaterialMap[$trimmedArtNo])) {
                $artMaterialMap[$trimmedArtNo] = $name;
            }
            if ($item->storeLocation && !isset($artLocationMap[$trimmedArtNo])) {
                $artLocationMap[$trimmedArtNo] = $item->storeLocation->store_location;
            }
            $uom = $item->purchaseInvoiceItem->uom->uom_code ?? ($item->purchaseInvoiceItem->rawMaterial->uom->uom_code ?? null);
            if ($uom && !isset($artUomMap[$trimmedArtNo])) {
                $artUomMap[$trimmedArtNo] = $uom;
            }
        }

        foreach ($jobCard->issueItems as $issueItem) {
            $artNo = trim($issueItem->fabricDetail->art_no ?? ($issueItem->rawMaterial?->code ?? ''));
            if ($artNo && !isset($artMaterialMap[$artNo]) && $issueItem->rawMaterial) {
                $artMaterialMap[$artNo] = $issueItem->rawMaterial->name;
            }
        }

        $pdf = Pdf::loadView('job_card_entry.accessories_consumption_pdf', compact('jobCard', 'issueItems', 'artMaterialMap', 'artUomMap', 'artLocationMap'));
        $pdf->setPaper('A4', 'landscape');

        $filename = 'Accessories_Consumption_' . str_replace(['/', '\\'], '_', $jobCard->job_card_no) . '.pdf';
        return $pdf->stream($filename);
    }

    public function dhotiConsumptionPdf($id)
    {
        $jobCard = JobCardEntry::with([
            'brand',
            'fabricDetails.quantities',
            'purchaseOrder.items.rawMaterial.uom',
            'purchaseOrder.supplier',
            'purchaseOrder.items.uom',
            'purchaseOrder.items.brand',
            'issueItems.fabricDetail.quantities',
            'issueItems.rawMaterial',
            'issueItems.stockEntryItem.grnEntryItem.purchaseInvoiceItem.purchaseOrderItem.fabricWidth'
        ])->findOrFail($id);

        $maps = $this->getJobCardMaps($jobCard);
        $artCategoryMap = $maps['artCategoryMap'];
        $artDhotiMap = $maps['artDhotiMap'] ?? [];

        $artTotalMap = [];
        $artMtrMap = [];
        foreach ($jobCard->fabricDetails as $detail) {
            $trimmedArtNo = trim($detail->art_no ?? '');
            $catId = (int) ($artCategoryMap[$trimmedArtNo] ?? 1);
            $isDhoti = ($catId === 7) || !empty($artDhotiMap[$trimmedArtNo]);

            if (!$isDhoti) {
                continue;
            }

            $total = $detail->quantities->sum('total_qty');
            if (!isset($artTotalMap[$trimmedArtNo])) {
                $artTotalMap[$trimmedArtNo] = 0;
                $artMtrMap[$trimmedArtNo] = 0;
            }
            $artTotalMap[$trimmedArtNo] += $total;
            $artMtrMap[$trimmedArtNo] += floatval($detail->mtr);
        }

        $filteredIssueItems = $jobCard->issueItems->filter(function ($item) use ($artCategoryMap, $artDhotiMap) {
            $artNo = trim($item->fabricDetail->art_no ?? ($item->rawMaterial?->code ?? ''));
            $rmCatId = (int) ($item->rawMaterial->store_category_id ?? 0);
            $catId = (int) ($artCategoryMap[$artNo] ?? 0);
            return ($rmCatId === 7 || $catId === 7 || !empty($artDhotiMap[$artNo]));
        });

        $issueItemsGrouped = $filteredIssueItems->groupBy(function ($item) {
            return trim($item->fabricDetail->art_no ?? ($item->rawMaterial?->code ?? 'N/A'));
        });

        $allDhotiArtNos = array_unique(array_merge(
            array_keys($artTotalMap),
            $issueItemsGrouped->keys()->toArray()
        ));

        $issueItems = collect($allDhotiArtNos)->map(function ($artNo) use ($issueItemsGrouped, $artTotalMap, $artMtrMap, $jobCard) {
            $items = $issueItemsGrouped->get($artNo) ?? collect();

            $stockUnitPrice = $items->map(function ($item) {
                return $item->stockEntryItem->price ?? null;
            })->filter(function ($price) {
                return $price !== null && $price > 0;
            })->avg();

            $finalPrice = $stockUnitPrice > 0 ? $stockUnitPrice : $items->average('unit_price');
            if ($finalPrice <= 0) {
                $seIds = [];
                if ($jobCard->stock_entry_ids) {
                    $ids = is_array($jobCard->stock_entry_ids) ? $jobCard->stock_entry_ids : json_decode($jobCard->stock_entry_ids, true);
                    if ($ids) {
                        foreach ($ids as $idStr) {
                            $seIds[] = strpos($idStr, '::') !== false ? explode('::', $idStr)[0] : $idStr;
                        }
                    }
                }
                if (!empty($seIds)) {
                    $finalPrice = \App\Models\StockEntryItem::whereIn('stock_entry_id', $seIds)->where('art_no', $artNo)->where('price', '>', 0)->value('price') ?? 0;
                }
                if ($finalPrice <= 0 && $jobCard->purchase_order_id) {
                    $invoiceIds = \App\Models\PurchaseInvoice::where('purchase_order_id', $jobCard->purchase_order_id)->pluck('id');
                    $grnItem = \App\Models\GrnEntryItem::whereIn('grn_entry_id', function ($query) use ($invoiceIds) {
                        $query->select('id')->from('grn_entries')->whereIn('purchase_invoice_id', $invoiceIds);
                    })->where('art_no', $artNo)
                      ->with('purchaseInvoiceItem')
                      ->first();
                    if ($grnItem) {
                        $finalPrice = $grnItem->purchaseInvoiceItem->rate ?? ($grnItem->rate ?? 0);
                    }
                }
            }

            $producedQty = ($artTotalMap[trim($artNo)] ?? 0) > 0 ? $artTotalMap[trim($artNo)] : ($jobCard->grand_total_qty ?? $items->max('produced_qty'));
            $allocatedMtr = $artMtrMap[trim($artNo)] ?? 0;
            $qtyIssue = $items->isNotEmpty() ? max($items->sum('qty_issue'), $allocatedMtr) : $allocatedMtr;
            $qtyUsed = $items->sum('qty_used');
            $qtyWastage = $items->sum('qty_wastage');
            $qtyAdjusted = $items->sum('qty_adjusted');
            $balance = $items->isNotEmpty() ? $items->sum('balance') : (($qtyIssue + $qtyAdjusted) - $qtyUsed - $qtyWastage);

            return (object) [
                'art_no' => $artNo,
                'raw_material_id' => $items->pluck('raw_material_id')->filter()->first(),
                'produced_qty' => $producedQty,
                'qty_issue' => $qtyIssue,
                'qty_wastage' => $qtyWastage,
                'qty_used' => $qtyUsed,
                'qty_adjusted' => $qtyAdjusted,
                'balance' => $balance,
                'unit_price' => $finalPrice,
            ];
        })->values();

        $invoiceIds = PurchaseInvoice::where('purchase_order_id', $jobCard->purchase_order_id)->pluck('id');
        $grnItems = GrnEntryItem::whereIn('grn_entry_id', function ($query) use ($invoiceIds) {
            $query->select('id')->from('grn_entries')->whereIn('purchase_invoice_id', $invoiceIds);
        })->with(['purchaseInvoiceItem.rawMaterial.uom', 'purchaseInvoiceItem.uom', 'fabricType', 'storeLocation'])->get();

        $artMaterialMap = $maps['artMaterialMap'] ?? [];
        $artUomMap = [];
        $artLocationMap = [];

        foreach ($grnItems as $item) {
            $trimmedArtNo = trim($item->art_no ?? '');
            $name = $item->purchaseInvoiceItem->rawMaterial->name ?? ($item->fabricType->name ?? null);
            if ($name && !isset($artMaterialMap[$trimmedArtNo])) {
                $artMaterialMap[$trimmedArtNo] = $name;
            }
            if ($item->storeLocation && !isset($artLocationMap[$trimmedArtNo])) {
                $artLocationMap[$trimmedArtNo] = $item->storeLocation->store_location;
            }
            $uom = $item->purchaseInvoiceItem->uom->uom_code ?? ($item->purchaseInvoiceItem->rawMaterial->uom->uom_code ?? null);
            if ($uom && !isset($artUomMap[$trimmedArtNo])) {
                $artUomMap[$trimmedArtNo] = $uom;
            }
        }

        foreach ($jobCard->issueItems as $issueItem) {
            $artNo = trim($issueItem->fabricDetail->art_no ?? ($issueItem->rawMaterial?->code ?? ''));
            if ($artNo && !isset($artMaterialMap[$artNo]) && $issueItem->rawMaterial) {
                $artMaterialMap[$artNo] = $issueItem->rawMaterial->name;
            }
        }

        $pdf = Pdf::loadView('job_card_entry.dhoti_consumption_pdf', compact('jobCard', 'issueItems', 'artMaterialMap', 'artUomMap', 'artLocationMap'));
        $pdf->setPaper('A4', 'landscape');

        $filename = 'Dhoti_Consumption_' . str_replace(['/', '\\'], '_', $jobCard->job_card_no) . '.pdf';
        return $pdf->stream($filename);
    }

    public function workOrderPdf($id)
    {
        $jobCard = JobCardEntry::with([
            'brand',
            'style',
            'item',
            'serviceProvider', 'receiptStore', 
            'fabricDetails.quantities',
            'purchaseOrder.items.brand',
            'purchaseOrder.items.uom',
            'purchaseOrder.items.style',
            'season',
            'processGroup',
            'issueItems.rawMaterial'
        ])->findOrFail($id);

        $invoiceIds = PurchaseInvoice::where('purchase_order_id', $jobCard->purchase_order_id)->pluck('id');
        $grnItems = GrnEntryItem::whereIn('grn_entry_id', function ($query) use ($invoiceIds) {
            $query->select('id')->from('grn_entries')->whereIn('purchase_invoice_id', $invoiceIds);
        })->with(['purchaseInvoiceItem.rawMaterial.uom', 'purchaseInvoiceItem.uom', 'fabricType'])->get();

        $artUomMap = [];
        foreach ($grnItems as $item) {
            $uom = $item->purchaseInvoiceItem->uom->uom_code ?? ($item->purchaseInvoiceItem->rawMaterial->uom->uom_code ?? null);
            if ($uom && !isset($artUomMap[$item->art_no])) {
                $artUomMap[$item->art_no] = $uom;
            }
        }

        $maps = $this->getJobCardMaps($jobCard);
        $artCategoryMap = $maps['artCategoryMap'];
        $artMaterialMap = $maps['artMaterialMap'];
        
        foreach ($jobCard->issueItems as $issueItem) {
            $artNo = trim($issueItem->fabricDetail->art_no ?? ($issueItem->rawMaterial?->code ?? ''));
            if ($artNo && $issueItem->rawMaterial) {
                $artMaterialMap[$artNo] = $issueItem->rawMaterial->name;
            }
        }

        $seIds = [];
        if ($jobCard->stock_entry_ids) {
            $ids = json_decode($jobCard->stock_entry_ids, true);
            if ($ids) {
                foreach ($ids as $idStr) {
                    $seIds[] = strpos($idStr, '::') !== false ? explode('::', $idStr)[0] : $idStr;
                }
            }
        }

        if (!empty($seIds)) {
            $stockItems = \App\Models\StockEntryItem::whereIn('stock_entry_id', $seIds)->with(['rawMaterial', 'item'])->get();
            foreach ($stockItems as $si) {
                if ($si->rawMaterial && $si->rawMaterial->name) {
                    $artMaterialMap[$si->art_no] = $si->rawMaterial->name;
                } elseif ($si->item && $si->item->name) {
                    $artMaterialMap[$si->art_no] = $si->item->name;
                }
            }
        }

        $pdf = Pdf::loadView('job_card_entry.work_order_pdf', compact('jobCard', 'artUomMap', 'artCategoryMap', 'artMaterialMap'));
        $pdf->setPaper('A4', 'landscape');

        $filename = 'Work_Order_' . str_replace(['/', '\\'], '_', $jobCard->job_card_no) . '.pdf';
        return $pdf->stream($filename);
    }

    public function viewDetailsPdf($id, $is_print = false)
    {
        $jobCard = JobCardEntry::with([
            'purchaseOrder.items.rawMaterial',
            'brand',
            'season',
            'processGroup',
            'cuttingSizeRatios',
            'fabricDetails.quantities',
            'fabricDetails.layMarks',
            'images',
            'cuttingMaster',
            'sizeRatio',
            'sleeveMeters',
            'fit',
            'pattiType',
            'collarType',
            'cuffType',
            'pocketType',
            'bottomCut',
            'fabricType',
            'operations.stage',
            'operations.serviceProvider'
        ])->findOrFail($id);

        $maps = $this->getJobCardMaps($jobCard);
        $artMaterialMap = $maps['artMaterialMap'];
        $artCategoryMap = $maps['artCategoryMap'];
        $artDhotiMap = $maps['artDhotiMap'] ?? [];
        $this->hydrateJobCardGrnImages($jobCard);

        if ($is_print) {
            return view('job_card_entry.view_details_pdf', compact('jobCard', 'is_print', 'artCategoryMap', 'artMaterialMap', 'artDhotiMap'));
        }

        $pdf = Pdf::loadView('job_card_entry.view_details_pdf', compact('jobCard', 'artCategoryMap', 'artMaterialMap', 'artDhotiMap'));
        $pdf->setPaper('A4', 'landscape');

        $filename = 'Job_Card_Details_' . str_replace(['/', '\\'], '_', $jobCard->job_card_no) . '.pdf';
        return $pdf->stream($filename);
    }

    public function print_details($id)
    {
        $is_print = true;
        return $this->viewDetailsPdf($id, $is_print);
    }

    public function download_details($id)
    {
        return $this->viewDetailsPdf($id);
    }

    public function getItemsByBrandCategory(Request $request)
    {
        $brandCategoryId = $request->input('brand_category_id');
        if (!$brandCategoryId) {
            return response()->json(['items' => []]);
        }
        $items = Item::where('brand_category_id', $brandCategoryId)->where('status', 'Active')->get(['id', 'name', 'code']);
        return response()->json(['items' => $items]);
    }

    private function syncSchedulesFromJobCard($jobCard, $stagesData)
    {
        ProcessSchedule::where('job_card_entry_id', $jobCard->id)->delete();

        foreach ($stagesData as $stage) {
            if (empty($stage['stage_id']))
                continue;

            $os = OperationStage::find($stage['stage_id']);
            if (!$os)
                continue;

            ProcessSchedule::create([
                'job_card_entry_id' => $jobCard->id,
                'production_id' => null,
                'operation_stage_id' => $os->id,
                'stage' => $os->operation_stage_name,
                'planned_qty' => $jobCard->grand_total_qty ?? 0,
                'uom' => 'PCS',
                'scheduled_to' => $stage['service_provider_id'] ?? null,
                'start_date' => !empty($stage['issue_date']) ? date('Y-m-d', strtotime($stage['issue_date'])) : null,
                'due_date' => !empty($stage['deadline_date']) ? date('Y-m-d', strtotime($stage['deadline_date'])) : null,
                'inward_date' => !empty($stage['inward_date']) ? date('Y-m-d', strtotime($stage['inward_date'])) : null,
                'outward_date' => !empty($stage['outward_date']) ? date('Y-m-d', strtotime($stage['outward_date'])) : null,
                'status' => 'Planned',
                'created_by' => auth()->id(),
            ]);
        }
    }

    private function generateProductionConsumables($jobCard)
    {
        ProductionStageConsumable::where('job_card_id', $jobCard->id)->forceDelete();

        $stages = $jobCard->operations;
        if ($stages->isEmpty())
            return;

        $matrixItems = $jobCard->cuttingSizeRatios;

        $fabricDetails = $jobCard->fabricDetails()->with('consumptions')->get();

        $issueItems = $jobCard->issueItems;

        foreach ($stages as $stage) {
            $stageId = $stage->operation_stage_id;
            $stageName = $stage->operationStage->operation_stage_name ?? 'Unknown';

            foreach ($fabricDetails as $fabricDetail) {
                $artNo = trim($fabricDetail->art_no);

                $totalFsCons = 0;
                $totalHsCons = 0;

                if ($fabricDetail->consumptions->isNotEmpty()) {
                    foreach ($matrixItems as $mx) {
                        $cons = $fabricDetail->consumptions->where('size', $mx->size)->first();
                        if ($cons) {
                            $totalFsCons += ($mx->qty_fs * ($cons->fs_cons ?? 0));
                            $totalHsCons += ($mx->qty_hs * ($cons->hs_cons ?? 0));
                        }
                    }
                } else {
                    $totalFsCons = ($jobCard->total_qty_fs ?? 0) * ($fabricDetail->fs_qty ?? 0);
                    $totalHsCons = ($jobCard->total_qty_hs ?? 0) * ($fabricDetail->hs_qty ?? 0);
                }

                $totalActual = $totalFsCons + $totalHsCons;

                if ($totalActual > 0) {
                    $stockItem = \DB::table('stock_entry_items')->where('art_no', $artNo)->select('raw_material_id', 'uom_id')->first();

                    $rawMaterialId = $stockItem->raw_material_id ?? null;
                    $uomId = $stockItem->uom_id ?? null;

                    if (!$rawMaterialId && $artNo) {
                        $rm = RawMaterial::where('code', $artNo)->orWhere('name', $artNo)->first();
                        if ($rm) {
                            $rawMaterialId = $rm->id;
                            $uomId = $uomId ?? $rm->uom_id;
                        }
                    }

                    $sleeveType = 'All';
                    if ($totalFsCons > 0 && $totalHsCons == 0)
                        $sleeveType = 'F/S';
                    elseif ($totalHsCons > 0 && $totalFsCons == 0)
                        $sleeveType = 'H/S';

                    if ($rawMaterialId) {
                        ProductionStageConsumable::create([
                            'job_card_id' => $jobCard->id,
                            'production_stage_id' => $stageId,
                            'stage' => $stageName,
                            'art_no' => $artNo,
                            'item_type' => 'Consumable',
                            'raw_material_id' => $rawMaterialId,
                            'planned_qty' => $jobCard->grand_total_qty,
                            'fs_qty' => $totalFsCons,
                            'hs_qty' => $totalHsCons,
                            'total_qty' => $totalActual,
                            'actual_qty' => $totalActual,
                            'uom_id' => $uomId,
                            'sleeve_type' => $sleeveType,
                            'status' => 'Active',
                            'remarks' => "Derived from Job Card Fabric Details. Article: {$artNo}",
                            'created_by' => auth()->id()
                        ]);
                    }
                }
            }

            foreach ($issueItems as $issueItem) {
                $rate = $issueItem->average ?? 0;
                $fsCons = ($jobCard->total_qty_fs ?? 0) * $rate;
                $hsCons = ($jobCard->total_qty_hs ?? 0) * $rate;
                $totalConsumption = $fsCons + $hsCons;

                if ($totalConsumption > 0) {
                    $stockInfo = null;
                    if ($issueItem->stock_entry_item_id) {
                        $stockInfo = \DB::table('stock_entry_items')->where('id', $issueItem->stock_entry_item_id)->select('art_no', 'raw_material_id', 'uom_id')->first();
                    }

                    $issueArtNo = $stockInfo->art_no ?? null;
                    $issueRawMaterialId = $stockInfo->raw_material_id ?? ($issueItem->raw_material_id ?? null);
                    $issueUomId = $stockInfo->uom_id ?? null;

                    if (!$issueRawMaterialId && $issueArtNo) {
                        $rm = \App\Models\RawMaterial::where('code', $issueArtNo)->orWhere('name', $issueArtNo)->first();
                        if ($rm) {
                            $issueRawMaterialId = $rm->id;
                            $issueUomId = $issueUomId ?? $rm->uom_id;
                        }
                    }

                    $sleeveType = 'All';
                    if ($fsCons > 0 && $hsCons == 0)
                        $sleeveType = 'F/S';
                    elseif ($hsCons > 0 && $fsCons == 0)
                        $sleeveType = 'H/S';

                    if ($issueRawMaterialId) {
                        ProductionStageConsumable::create([
                            'job_card_id' => $jobCard->id,
                            'production_stage_id' => $stageId,
                            'stage' => $stageName,
                            'art_no' => $issueArtNo,
                            'item_type' => 'Consumable',
                            'raw_material_id' => $issueRawMaterialId,
                            'planned_qty' => $jobCard->grand_total_qty,
                            'fs_qty' => $fsCons,
                            'hs_qty' => $hsCons,
                            'total_qty' => $totalConsumption,
                            'actual_qty' => $totalConsumption,
                            'uom_id' => $issueUomId,
                            'sleeve_type' => $sleeveType,
                            'status' => 'Active',
                            'remarks' => "Derived from Job Card Issue Items.",
                            'created_by' => auth()->id()
                        ]);
                    }
                }
            }
        }
    }
    public function costing_analysis($id)
    {
        $jobCard = JobCardEntry::with([
            'brand',
            'fabricDetails.quantities',
            'issueItems.stockEntryItem',
            'issueItems.rawMaterial',
            'operations.operationStage'
        ])->findOrFail($id);

        $totalProduced = (float) ($jobCard->grand_total_qty ?? 0);
        $additionalQty = floatval($jobCard->additional_qty ?? 0);
        $baseQty = max(0, $totalProduced - $additionalQty);

        $maps = $this->getJobCardMaps($jobCard);
        $artCategoryMap = $maps['artCategoryMap'];

        // 1. Fabric Cost (Base + Additional Batches)
        $totalFabricCost = 0;
        $fabricArtGroups = $jobCard->fabricDetails->groupBy('art_no');

        foreach ($fabricArtGroups as $artNo => $fabrics) {
            $catId = $artCategoryMap[$artNo] ?? 1;
            if ($catId != 1) continue;

            $totalArtMtr = $fabrics->sum('mtr');
            $issueItem = $jobCard->issueItems->first(function($i) use ($fabrics) {
                return $fabrics->pluck('id')->contains($i->job_card_article_matrix_id);
            });

            $unitPrice = 0;
            if ($issueItem && $issueItem->unit_price > 0) {
                $unitPrice = floatval($issueItem->unit_price);
            } elseif ($issueItem && $issueItem->stockEntryItem && $issueItem->stockEntryItem->price > 0) {
                $unitPrice = floatval($issueItem->stockEntryItem->price);
            } else {
                $unitPrice = StockEntryItem::where('art_no', $artNo)->where('price', '>', 0)->latest()->value('price') ?? 0;
            }

            $usedMtr = $issueItem ? (floatval($issueItem->qty_used) + floatval($issueItem->qty_wastage)) : 0;
            $effectiveMtr = ($usedMtr > 0) ? $usedMtr : $totalArtMtr;
            $totalFabricCost += ($effectiveMtr * $unitPrice);
        }

        // 2. Accessory Cost
        $totalAccessoryCost = 0;
        $accessoryIssueItems = $jobCard->issueItems->filter(fn($i) => ($i->rawMaterial?->store_category_id != 1));

        if ($accessoryIssueItems->count() > 0) {
            $totalAccessoryCost = $accessoryIssueItems->sum(function($i) use ($totalProduced) {
                $qtyPerPc = $totalProduced > 0 ? ($i->qty_used + $i->qty_wastage) / $totalProduced : 0;
                $costPerPc = round($qtyPerPc * ($i->stockEntryItem->price ?? ($i->unit_price ?? 0)), 2);
                return $costPerPc * $totalProduced;
            });
        }

        // 3. Process Cost (All production stages)
        $totalProcessCost = $jobCard->operations->sum(function ($op) use ($totalProduced) {
            if ($op->total_cost > 0)
                return $op->total_cost;
            return ($op->rate ?? 0) * $totalProduced;
        });

        $grandTotalCost = $totalFabricCost + $totalAccessoryCost + $totalProcessCost;

        $analysis = [
            'total_produced' => $totalProduced,
            'base_qty' => $baseQty,
            'additional_qty' => $additionalQty,
            'fabric' => [
                'total' => $totalFabricCost,
                'avg' => $totalProduced > 0 ? $totalFabricCost / $totalProduced : 0
            ],
            'accessories' => [
                'total' => $totalAccessoryCost,
                'avg' => $totalProduced > 0 ? $totalAccessoryCost / $totalProduced : 0
            ],
            'process' => [
                'total' => $totalProcessCost,
                'avg' => $totalProduced > 0 ? $totalProcessCost / $totalProduced : 0
            ],
            'grand_total' => [
                'total' => $grandTotalCost,
                'avg' => $totalProduced > 0 ? $grandTotalCost / $totalProduced : 0
            ]
        ];

        return view('job_card_entry.costing_analysis', compact('jobCard', 'analysis'));
    }

    public function printLabelTag($id, Request $request)
    {
        $request->merge(['format' => 'tag']);
        return $this->printLabel($id, $request);
    }

    public function printLabelSticker($id, Request $request)
    {
        $request->merge(['format' => 'sticker']);
        return $this->printLabel($id, $request);
    }
    public function printLabelSquare($id, Request $request)
    {
        $request->merge(['format' => 'square']);
        return $this->printLabel($id, $request);
    }
    public function printLabel($id, Request $request)
    {
        $issueItem = JobCardIssueItem::with([
            'jobCard.brand',
            'jobCard.item.style',
            'stockEntryItem.color',
            'stockEntryItem.style',
            'stockEntryItem.grnEntryItem.purchaseInvoiceItem.purchaseOrderItem.style',
            'rawMaterial.uom',
            'stockEntryItem.grnEntryItem.color'
        ])->findOrFail($id);
        $jobCard = $issueItem->jobCard;
        $colorName = $request->custom_color ?: ($issueItem->stockEntryItem->color->color_name ?? ($issueItem->stockEntryItem->grnEntryItem->color->color_name ?? '-'));
        $fabricName = $request->custom_fabric ?: ($issueItem->rawMaterial->name ?? '-');
        $format = $request->format ?? 'tag';
        
        if ($format === 'sticker') {
            $width = $request->width ?? 70;
            $height = $request->height ?? 50;
		} elseif ($format === 'square') {
            $width = $request->width ?? 45;
            $height = $request->height ?? 45;
        } else {
            $width = $request->width ?? 45;
            $height = $request->height ?? 85;
        }
        
        $orientation = $request->orientation ?? 'portrait';
        $margin = $request->margin ?? 2;
        $bg_color = $request->bg_color ?? '#ffffff';
        $v_align = $request->v_align ?? 'top';
        $order = $request->order ?? 'header,product,brand,art,color,fabric,size,mrp,mfg,footer';

        $settings = Setting::first();
        $matrix = $issueItem->job_card_article_matrix_id ? JobCardFabricDetail::find($issueItem->job_card_article_matrix_id) : ($issueItem->fabricDetail ?? null);

        $isValidArt = function($val) {
            if (empty($val)) return false;
            $lower = strtolower(trim((string)$val));
            return !in_array($lower, ['null', 'undefined', 'nan', '-', 'none', '']);
        };

        $artNo = '';
        if ($matrix && $isValidArt($matrix->fg_art_no)) {
            $artNo = trim($matrix->fg_art_no);
        } elseif ($matrix && $isValidArt($matrix->art_no)) {
            $artNo = trim($matrix->art_no);
        } elseif ($isValidArt($issueItem->stockEntryItem?->art_no ?? '')) {
            $artNo = trim($issueItem->stockEntryItem->art_no);
        } elseif ($isValidArt($issueItem->stockEntryItem?->grnEntryItem?->art_no ?? '')) {
            $artNo = trim($issueItem->stockEntryItem->grnEntryItem->art_no);
        } else {
            if ($jobCard && $jobCard->fabricDetails) {
                foreach ($jobCard->fabricDetails as $fd) {
                    if ($isValidArt($fd->fg_art_no)) {
                        $artNo = trim($fd->fg_art_no);
                        break;
                    } elseif ($isValidArt($fd->art_no)) {
                        $artNo = trim($fd->art_no);
                        break;
                    }
                }
            }
        }
        if (!$isValidArt($artNo) && $isValidArt($issueItem->rawMaterial?->code ?? '')) {
            $artNo = trim($issueItem->rawMaterial->code);
        }

        $artNo = $isValidArt($artNo) ? $artNo : '-';
        $isStringArtNo = false;
        $cleanedArtNo = '';
        if ($artNo && $artNo !== '-') {
            if (preg_match('/^([a-zA-Z\s]+)(?:-|_\s*)?(\d{1,2})$/', trim($artNo), $m)) {
                $isStringArtNo = true;
                $cleanedArtNo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $m[1])) . str_pad((string)(int)$m[2], 2, '0', STR_PAD_LEFT);
            } else {
                $hasAlpha = preg_match('/[a-zA-Z]/', $artNo);
                $matchesExistingPattern = preg_match('/^([a-zA-Z]*)(\d+)(?:-(\d+))?$/', $artNo);
                if ($hasAlpha && !$matchesExistingPattern) {
                    $cleanedCandidate = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $artNo));
                    if (!in_array(strtolower($cleanedCandidate), ['null', 'undefined', 'nan', ''])) {
                        $isStringArtNo = true;
                        $cleanedArtNo = $cleanedCandidate;
                    }
                }
            }
        }

        if (!$isStringArtNo) {
            preg_match('/([a-zA-Z]*)(\d+)(?:-(\d+))?/', $artNo !== '-' ? $artNo : '', $matches);
            $numericBase = $matches[2] ?? '';
            $suffix = $matches[3] ?? '1';
            $formattedSuffix = str_pad((string)(int)$suffix, 2, '0', STR_PAD_LEFT);

            if ($numericBase === '') {
                throw new \Exception("Cannot print barcode: Art No is missing or invalid for Job Card item (" . ($artNo ?: 'Empty Art No') . ").");
            }
        }

        $style = $issueItem->stockEntryItem->style ?? ($issueItem->stockEntryItem->grnEntryItem->purchaseInvoiceItem->purchaseOrderItem->style ?? null);
        $rawArtNo = ($matrix && !empty($matrix->art_no)) ? trim((string) $matrix->art_no) : null;
        if (!$style && $matrix && !empty($matrix->stock_entry_id) && $rawArtNo) {
            $rmStock = StockEntryItem::with('style')
                ->where('stock_entry_id', $matrix->stock_entry_id)
                ->where('art_no', $rawArtNo)
                ->whereNotNull('style_id')
                ->whereNull('deleted_at')
                ->first();
            $style = $rmStock->style ?? null;
        }
        if (!$style && $rawArtNo) {
            $rmStock2 = StockEntryItem::with('style')
                ->where('art_no', $rawArtNo)
                ->whereNotNull('style_id')
                ->whereNull('deleted_at')
                ->first();
            $style = $rmStock2->style ?? null;
        }
        if (!$style && $artNo) {
            $otherStockItem = StockEntryItem::with('style')->where('art_no', $artNo)->whereNotNull('style_id')->whereNull('deleted_at')->first();
            $style = $otherStockItem->style ?? null;
        }
        if (!$style) {
            $allPOItems = $jobCard->purchaseOrder?->items;
            $lookupArt = $rawArtNo ?: $artNo;
            if (!$allPOItems && $lookupArt) {
                $grnItem = \App\Models\GrnEntryItem::where('art_no', $lookupArt)->whereHas('purchaseInvoiceItem.purchaseOrderItem')->first();
                $allPOItems = $grnItem?->purchaseInvoiceItem?->purchaseOrderItem?->purchaseOrder?->items;
            }
            $matchingPOItem = $allPOItems ? (
                $allPOItems->where('store_category_id', 1)->whereNotNull('style_id')->first() 
                ?: $allPOItems->whereNotNull('style_id')->first() 
                ?: $allPOItems->first()
            ) : null;
            $style = $matchingPOItem->style ?? ($allPOItems?->whereNotNull('style_id')->first()?->style ?? null);
        }
        if (!$style) {
            $style = $jobCard->item->style ?? null;
        }

        // Convert STRIPED (STD) to CHECKED (CKD) because stripes are priced and categorized under CHECKED
        if ($style && (strtoupper(trim($style->code ?? '')) === 'STD' || stripos($style->style_name ?? '', 'STRIPED') !== false || ($style->id ?? 0) == 4)) {
            $checkedStyle = \App\Models\Style::where('code', 'CKD')->orWhere('style_name', 'CHECKED')->first();
            if ($checkedStyle) {
                $style = $checkedStyle;
            }
        }

        $brandName = $jobCard->brand->brand_name ?? '';
        $styleName = $style->style_name ?? '';
        $brandCode = $jobCard->brand->code ?? '';
        $styleCode = $style->code ?? '';

        $records = [];
        $artNoToMatch = trim($artNo !== '-' ? $artNo : ($issueItem->fabricDetail->art_no ?? ''));
        $matchingFabricDetails = $jobCard->fabricDetails->filter(function($fd) use ($artNoToMatch) {
            return empty($artNoToMatch) || trim($fd->art_no) === $artNoToMatch || trim($fd->fg_art_no) === $artNoToMatch;
        });
        if ($matchingFabricDetails->isEmpty()) {
            $matchingFabricDetails = $jobCard->fabricDetails;
        }

        $allMatrixQuantities = JobCardMatrixQuantity::whereIn('job_card_fabric_detail_id', $matchingFabricDetails->pluck('id'))->get();
        $groupedSizes = $allMatrixQuantities->groupBy('size')->sortKeysUsing('compareSizes');

        if ($request->bulk_print == 1 && $allMatrixQuantities->count() > 0) {
            foreach ($groupedSizes as $sz => $mql) {
                $totFs = $mql->sum('qty_fs');
                $totHs = $mql->sum('qty_hs');
                if ($totFs > 0) {
                    $records[] = ['size' => $sz, 'sleeve' => 'F/S', 'qty' => $totFs];
                }
                if ($totHs > 0) {
                    $records[] = ['size' => $sz, 'sleeve' => 'H/S', 'qty' => $totHs];
                }
            }
        } else {
            $qty = $issueItem->qty_used;
            if ($request->size && $request->sleeve && $allMatrixQuantities->count() > 0) {
                $sizeGroup = $groupedSizes->get($request->size);
                if ($sizeGroup) {
                    if ($request->sleeve == 'F/S' || $request->sleeve == 'Full Sleeve') {
                        $totFs = $sizeGroup->sum('qty_fs');
                        $qty = $totFs > 0 ? $totFs : $qty;
                    } elseif ($request->sleeve == 'H/S' || $request->sleeve == 'Half Sleeve') {
                        $totHs = $sizeGroup->sum('qty_hs');
                        $qty = $totHs > 0 ? $totHs : $qty;
                    }
                }
            }
            $records[] = ['size' => $request->size ?? 'Bulk', 'sleeve' => $request->sleeve, 'qty' => $qty];
        }

        $labels = [];

        foreach ($records as $record) {
            $selectedSize = $record['size'];
            $selectedSleeve = $record['sleeve'];
            
            $formattedSize = is_numeric($selectedSize) ? str_pad($selectedSize, 2, '0', STR_PAD_LEFT) : '00';
            
            $sleeveCode = '00';
            $sleeveText = '-';

            if ($selectedSleeve) {
                $sleeveText = $selectedSleeve;
                $sleeveCode = ($selectedSleeve == 'F/S') ? '01' : (($selectedSleeve == 'H/S') ? '02' : '00');
            } else {
                $sleeveTypes = [];
                if ($jobCard->total_qty_fs > 0) {
                    $sleeveTypes[] = 'F/S';
                    $sleeveCode = '01';
                }
                if ($jobCard->total_qty_hs > 0) {
                    $sleeveTypes[] = 'H/S';
                    if ($sleeveCode == '01')
                        $sleeveCode = '03';
                    else
                        $sleeveCode = '02';
                }
                $sleeveText = implode(' & ', $sleeveTypes);
            }

            if ($isStringArtNo) {
                $cleanSize = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $selectedSize));
                $barcodeNo = 'BC' . $cleanedArtNo . $cleanSize . $sleeveCode;
            } else {
                $barcodeNo = 'BC' . $numericBase . $formattedSuffix . $formattedSize . $sleeveCode;
            }

            $priceRecord = null;
            if ($artNo && $artNo !== '-') {
                $priceRecord = \App\Models\ItemPrice::where('status', 'Active')
                    ->where(function($q) use ($artNo) {
                        $q->where('art_no', $artNo)
                          ->orWhereRaw("REPLACE(art_no, ' ', '') = ?", [str_replace(' ', '', $artNo)]);
                    })
                    ->where(function($q) use ($jobCard, $selectedSleeve) {
                        if ($jobCard->item) {
                            $q->where('finished_item_code', $jobCard->item->code)
                              ->orWhereIn('finished_item_code', function($subQuery) use ($jobCard) {
                                  $subQuery->select('finished_item_code')
                                           ->from('stock_entry_items')
                                           ->where('item_id', $jobCard->item->id)
                                           ->whereNull('deleted_at');
                              });
                        } else if ($selectedSleeve && $selectedSleeve !== 'All Sleeves') {
                            if ($selectedSleeve == 'F/S') {
                                $q->where(function($sub) {
                                    $sub->where('finished_item_code', 'like', '%-FS%')
                                        ->orWhere('finished_item_code', 'like', '%-F/S%');
                                });
                            } elseif ($selectedSleeve == 'H/S') {
                                $q->where(function($sub) {
                                    $sub->where('finished_item_code', 'like', '%-HS%')
                                        ->orWhere('finished_item_code', 'like', '%-H/S%');
                                });
                            }
                        }
                    })
                    ->whereDate('effective_from', '<=', now())
                    ->orderByRaw("CASE WHEN size = ? THEN 0 WHEN size IS NULL THEN 1 ELSE 2 END", [$selectedSize])
                    ->orderBy('effective_from', 'desc')
                    ->orderBy('id', 'desc')
                    ->first();

                if (!$priceRecord) {
                    $priceRecord = \App\Models\ItemPrice::where('status', 'Active')
                        ->where(function($q) use ($artNo) {
                            $q->where('art_no', $artNo)
                              ->orWhereRaw("REPLACE(art_no, ' ', '') = ?", [str_replace(' ', '', $artNo)]);
                        })
                        ->whereDate('effective_from', '<=', now())
                        ->orderByRaw("CASE WHEN size = ? THEN 0 WHEN size IS NULL THEN 1 ELSE 2 END", [$selectedSize])
                        ->orderBy('effective_from', 'desc')
                        ->orderBy('id', 'desc')
                        ->first();
                }
            }

            $mrpPrice = $priceRecord ? ($priceRecord->mrp > 0 ? $priceRecord->mrp : $priceRecord->selling_price) : ($jobCard->mrp > 0 ? $jobCard->mrp : $issueItem->unit_price);

            $sleeveShort = ($selectedSleeve == 'F/S' || $selectedSleeve == 'Full Sleeve') ? 'F/S' : (($selectedSleeve == 'H/S' || $selectedSleeve == 'Half Sleeve') ? 'H/S' : '');
            $customItemName = trim("$brandName $styleName $sleeveShort");
            $sleeveCodeClean = str_replace('/', '', $sleeveShort);
            $customItemCode = implode('-', array_filter([$brandCode, $styleCode, $sleeveCodeClean]));

            $labelData = [
                'company_name' => $settings->company_name ?? 'NACHIAS',
                'company_email' => $settings->email ?? 'info@nachias.com',
                'company_gstin' => $settings->gst_no ?? '',
                'company_address' => $settings->address ?? '-',
                'toll_free' => $settings->toll_free_no ?? '-',
                'phone_number' => $settings->phone_number ?? '',
                'working_days' => $settings->working_days ?? 'MONDAY - SATURDAY',
                'opening_time' => $settings->opening_time ? date('h A', strtotime($settings->opening_time)) : '10 AM',
                'closing_time' => $settings->closing_time ? date('h A', strtotime($settings->closing_time)) : '6 PM',
                'product_name' => $jobCard->item->name ?? 'SHIRTS',
                'item_name_full' => $customItemName,
                'item_code' => $customItemCode,
                'brand_name' => $jobCard->brand->brand_name ?? '-',
                'design' => $artNo,
                'color' => $colorName,
                'fabric' => $fabricName,
                'size' => $selectedSize,
                'sleeve' => $sleeveText,
                'fit' => $jobCard->fit->fit_name ?? 'Tailor Fit',
                'price' => number_format($mrpPrice, 2),
                'raw_price' => $mrpPrice,
                'mfg_date' => date('F Y'),
                'lot_no' => $jobCard->job_card_no,
                'sku' => $barcodeNo,
                'barcode_no' => $barcodeNo,
                'quantity' => '1 ' . ($record['size'] !== 'Bulk' ? 'Number' : ($issueItem->rawMaterial->uom->uom_code ?? ''))
            ];

            $existingBm = !$style ? BarcodeMaster::where('barcode_no', $barcodeNo)->first() : null;
            if (!$style && (!$existingBm || empty($existingBm->style_id))) {
                throw new \Exception("Style is missing for Art No '{$artNo}'. Please set Style in Raw Material Stock or Item Master before printing barcode.");
            }

            BarcodeMaster::updateOrCreate(
                ['barcode_no' => $barcodeNo],
                [
                    'job_card_entry_id' => $jobCard->id,
                    'item_code' => $style ? $customItemCode : ($existingBm->item_code ?? $customItemCode),
                    'art_no' => $artNo,
                    'item_name' => $style ? $customItemName : ($existingBm->item_name ?? $customItemName),
                    'sleeve_type' => $sleeveText,
                    'size' => $selectedSize,
                    'quantity' => $record['qty'],
                    'brand_id' => $jobCard->brand_id,
                    'style_id' => $style->id ?? $existingBm->style_id,
                    'lot_no' => $jobCard->job_card_no,
                    'color_id' => $issueItem->stockEntryItem->grnEntryItem->color_id ?? null,
                    'fabric_type_id' => $jobCard->fabric_type_id
                ]
            );

            $labels[] = $labelData;
        }

        $labelData = count($labels) > 0 ? $labels[0] : [];

        $viewName = ($format === 'square') ? 'labels.print_square_sticker' : (($format === 'tag') ? 'labels.print_tag' : 'labels.print_sticker');
        return view($viewName, compact('labelData', 'labels', 'orientation', 'width', 'height', 'margin', 'bg_color', 'v_align', 'order', 'format'));
    }

    public function barcodePreview($id, Request $request)
    {
        $issueItem = JobCardIssueItem::with(['jobCard.brand', 'jobCard.item.style', 'jobCard.purchaseOrder.items.style', 'jobCard.purchaseOrder.items.rawMaterial', 'rawMaterial.uom', 'stockEntryItem.color', 'stockEntryItem.grnEntryItem.color'])->findOrFail($id);
        $jobCard = $issueItem->jobCard;
        $selectedSize = $request->bulk_print ? 'All Sizes' : ($request->size ?? 'Bulk');
        $selectedSleeve = $request->bulk_print ? 'All Sleeves' : $request->sleeve;

        $matrix = $issueItem->job_card_article_matrix_id ? JobCardFabricDetail::find($issueItem->job_card_article_matrix_id) : ($issueItem->fabricDetail ?? null);

        $isValidArt = function($val) {
            if (empty($val)) return false;
            $lower = strtolower(trim((string)$val));
            return !in_array($lower, ['null', 'undefined', 'nan', '-', 'none', '']);
        };

        $artNo = '';
        if ($matrix && $isValidArt($matrix->fg_art_no)) {
            $artNo = trim($matrix->fg_art_no);
        } elseif ($matrix && $isValidArt($matrix->art_no)) {
            $artNo = trim($matrix->art_no);
        } elseif ($isValidArt($issueItem->stockEntryItem?->art_no ?? '')) {
            $artNo = trim($issueItem->stockEntryItem->art_no);
        } elseif ($isValidArt($issueItem->stockEntryItem?->grnEntryItem?->art_no ?? '')) {
            $artNo = trim($issueItem->stockEntryItem->grnEntryItem->art_no);
        } else {
            if ($jobCard && $jobCard->fabricDetails) {
                foreach ($jobCard->fabricDetails as $fd) {
                    if ($isValidArt($fd->fg_art_no)) {
                        $artNo = trim($fd->fg_art_no);
                        break;
                    } elseif ($isValidArt($fd->art_no)) {
                        $artNo = trim($fd->art_no);
                        break;
                    }
                }
            }
        }
        if (!$isValidArt($artNo) && $isValidArt($issueItem->rawMaterial?->code ?? '')) {
            $artNo = trim($issueItem->rawMaterial->code);
        }

        $artNo = $isValidArt($artNo) ? $artNo : '-';

        $priceRecord = null;
        if ($artNo && $artNo !== '-') {
            $priceRecord = \App\Models\ItemPrice::where('status', 'Active')
                ->where(function($q) use ($artNo) {
                    $q->where('art_no', $artNo)
                      ->orWhereRaw("REPLACE(art_no, ' ', '') = ?", [str_replace(' ', '', $artNo)]);
                })
                ->where(function($q) use ($jobCard, $selectedSleeve) {
                    if ($jobCard->item) {
                        $q->where('finished_item_code', $jobCard->item->code)
                          ->orWhereIn('finished_item_code', function($subQuery) use ($jobCard) {
                              $subQuery->select('finished_item_code')
                                       ->from('stock_entry_items')
                                       ->where('item_id', $jobCard->item->id)
                                       ->whereNull('deleted_at');
                          });
                    } else if ($selectedSleeve && $selectedSleeve !== 'All Sleeves') {
                        if ($selectedSleeve == 'F/S') {
                            $q->where(function($sub) {
                                $sub->where('finished_item_code', 'like', '%-FS%')
                                    ->orWhere('finished_item_code', 'like', '%-F/S%');
                            });
                        } elseif ($selectedSleeve == 'H/S') {
                            $q->where(function($sub) {
                                $sub->where('finished_item_code', 'like', '%-HS%')
                                    ->orWhere('finished_item_code', 'like', '%-H/S%');
                            });
                        }
                    }
                })
                ->whereDate('effective_from', '<=', now())
                ->orderByRaw("CASE WHEN size = ? THEN 0 WHEN size IS NULL THEN 1 ELSE 2 END", [$selectedSize])
                ->orderBy('effective_from', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            if (!$priceRecord) {
                $priceRecord = \App\Models\ItemPrice::where('status', 'Active')
                    ->where(function($q) use ($artNo) {
                        $q->where('art_no', $artNo)
                          ->orWhereRaw("REPLACE(art_no, ' ', '') = ?", [str_replace(' ', '', $artNo)]);
                    })
                    ->whereDate('effective_from', '<=', now())
                    ->orderByRaw("CASE WHEN size = ? THEN 0 WHEN size IS NULL THEN 1 ELSE 2 END", [$selectedSize])
                    ->orderBy('effective_from', 'desc')
                    ->orderBy('id', 'desc')
                    ->first();
            }
        }

        $mrpPrice = $priceRecord ? ($priceRecord->mrp > 0 ? $priceRecord->mrp : $priceRecord->selling_price) : ($jobCard->mrp > 0 ? $jobCard->mrp : $issueItem->unit_price);

        $labelData = [
            'id' => $id,
            'product_name' => $jobCard->item->name ?? 'SHIRTS',
            'brand_name' => $jobCard->brand->brand_name ?? '-',
            'design' => $artNo,
            'color' => $issueItem->stockEntryItem->color->color_name ?? ($issueItem->stockEntryItem->grnEntryItem->color->color_name ?? '-'),
            'fabric' => $issueItem->rawMaterial->name ?? '-',
            'size' => $selectedSize,
            'sleeve' => $selectedSleeve ?? '-',
            'fit' => $jobCard->fit->fit_name ?? 'Tailor Fit',
            'price' => number_format($mrpPrice, 2),
            'mfg_date' => date('F Y'),
            'lot_no' => $jobCard->job_card_no,
            'sku' => ($issueItem->rawMaterial->code ?? '') . '-' . $selectedSize . '-' . ($selectedSleeve ?? ''),
            'company_name' => Setting::first()->company_name ?? 'NACHIAS',
            'company_email' => Setting::first()->email ?? 'info@nachias.com',
            'company_gstin' => Setting::first()->gst_no ?? '',
            'company_address' => Setting::first()->address ?? '-',
            'toll_free' => Setting::first()->toll_free_no ?? '-',
            'working_days' => Setting::first()->working_days ?? 'MONDAY - SATURDAY',
            'opening_time' => Setting::first()->opening_time ? date('h A', strtotime(Setting::first()->opening_time)) : '10 AM',
            'closing_time' => Setting::first()->closing_time ? date('h A', strtotime(Setting::first()->closing_time)) : '6 PM',
        ];

        return view('labels.barcode_preview', compact('labelData', 'jobCard'));
    }

    public function getSizes($id)
    {
        $issueItem = JobCardIssueItem::findOrFail($id);
        $jobCard = $issueItem->jobCard;
        $sizes = JobCardMatrixQuantity::whereIn('job_card_fabric_detail_id', $jobCard->fabricDetails->pluck('id'))->where('total_qty', '>', 0)->pluck('size')->unique()->sort('compareSizes')->values();
        return response()->json(['sizes' => $sizes]);
    }

    public function barcodeMatrix($id)
    {
        $currentIssueItem = JobCardIssueItem::find($id);
        if ($currentIssueItem) {
            $jobCard = $currentIssueItem->jobCard;
        } else {
            $jobCard = JobCardEntry::findOrFail($id);
            $currentIssueItem = $jobCard->issueItems->first();
        }

        $allIssueItems = JobCardIssueItem::with(['rawMaterial', 'stockEntryItem.style', 'stockEntryItem.grnEntryItem.purchaseInvoiceItem.purchaseOrderItem.style', 'stockEntryItem.color', 'stockEntryItem.grnEntryItem.color', 'fabricDetail.quantities'])->where('id', $currentIssueItem ? $currentIssueItem->id : 0)->get();

        $missingPrices = [];
        $fabrics = [];
        foreach ($allIssueItems as $issueItem) {
            $fabricRecords = [];

            $artNoToMatch = trim($issueItem->fabricDetail->art_no ?? ($issueItem->stockEntryItem?->art_no ?? ($issueItem->rawMaterial->code ?? '')));
            $matrixFgArtNo = !empty($issueItem->fabricDetail->fg_art_no) ? trim((string)$issueItem->fabricDetail->fg_art_no) : '';
            $effectiveArtNo = ($matrixFgArtNo !== '' && $matrixFgArtNo !== 'null' && $matrixFgArtNo !== 'NULL') ? $matrixFgArtNo : $artNoToMatch;

            $brand = $jobCard->brand;
            $style = $issueItem->stockEntryItem->style ?? ($issueItem->stockEntryItem->grnEntryItem->purchaseInvoiceItem->purchaseOrderItem->style ?? null);
            if (!$style && $artNoToMatch) {
                $otherStockItem = StockEntryItem::with('style')->where('art_no', $artNoToMatch)->whereNotNull('style_id')->first();
                $style = $otherStockItem->style ?? null;
            }

            $matchingFabricDetails = $jobCard->fabricDetails->filter(function($fd) use ($artNoToMatch) {
                return empty($artNoToMatch) || trim($fd->art_no) === $artNoToMatch || trim($fd->fg_art_no) === $artNoToMatch;
            });
            if ($matchingFabricDetails->isEmpty()) {
                $matchingFabricDetails = $jobCard->fabricDetails;
            }

            $allMatrixQuantities = JobCardMatrixQuantity::whereIn('job_card_fabric_detail_id', $matchingFabricDetails->pluck('id'))->get();
            $groupedSizes = $allMatrixQuantities->groupBy('size')->sortKeysUsing('compareSizes');

            if ($allMatrixQuantities->count() > 0) {
                $cleanEffectiveArtNo = trim($effectiveArtNo);
                $cleanNoHyphen = str_replace([' ', '-'], '', $cleanEffectiveArtNo);
                foreach ($groupedSizes as $sz => $mql) {
                    $totFs = $mql->sum('qty_fs');
                    $totHs = $mql->sum('qty_hs');
                    foreach (['F/S' => $totFs, 'H/S' => $totHs] as $slv => $totQty) {
                        if ($totQty <= 0) {
                            continue;
                        }
                        $slvCode = $slv === 'F/S' ? 'FS' : 'HS';
                        $itemCode = implode('-', array_filter([trim($brand->code ?? ''), trim($style->code ?? ''), $slvCode], function ($v) { return $v !== ''; }));
                        $priceExists = \App\Models\ItemPrice::where('status', 'Active')
                            ->where('finished_item_code', $itemCode)
                            ->where(function ($q) use ($cleanEffectiveArtNo, $cleanNoHyphen) {
                                $q->where('art_no', $cleanEffectiveArtNo)
                                    ->orWhereRaw("REPLACE(art_no, ' ', '') = ?", [str_replace(' ', '', $cleanEffectiveArtNo)])
                                    ->orWhereRaw("REPLACE(REPLACE(art_no, ' ', ''), '-', '') = ?", [$cleanNoHyphen]);
                            })
                            ->where(function ($q) use ($sz) {
                                $q->where('size', $sz)->orWhereNull('size')->orWhere('size', '');
                            })
                            ->whereDate('effective_from', '<=', now())
                            ->exists();
                        if (!$priceExists) {
                            $missingPrices[] = $effectiveArtNo . " ($sz - $slv)";
                        }
                    }
                    if ($totFs > 0) {
                        $fabricRecords[] = [
                            'size' => $sz,
                            'sleeve' => 'F/S',
                            'qty' => $totFs
                        ];
                    }
                    if ($totHs > 0) {
                        $fabricRecords[] = [
                            'size' => $sz,
                            'sleeve' => 'H/S',
                            'qty' => $totHs
                        ];
                    }
                }
            }

            $fabricRecords[] = [
                'size' => 'Bulk',
                'sleeve' => 'Common',
                'qty' => $issueItem->qty_used
            ];

            $fabrics[] = [
                'issueItem' => $issueItem,
                'records' => $fabricRecords,
                'is_current' => ($issueItem->id == $id)
            ];
        }

        if (!empty($missingPrices)) {
            $missingList = implode(', ', array_unique($missingPrices));
            return redirect('job_card_entries/view-item/' . $jobCard->id)
                ->with('danger', 'Missing Item Price for: ' . $missingList . '. Please add Item Price before printing barcode.');
        }

        $allJobCardMatrix = JobCardMatrixQuantity::whereIn('job_card_fabric_detail_id', $jobCard->fabricDetails->pluck('id'))->get();
        $availableSizes = $allJobCardMatrix->pluck('size')->unique()->sort('compareSizes')->values();
        $hasFs = $allJobCardMatrix->where('qty_fs', '>', 0)->isNotEmpty();
        $hasHs = $allJobCardMatrix->where('qty_hs', '>', 0)->isNotEmpty();

        $matrixSummary = [];
        foreach ($allJobCardMatrix as $mq) {
            $sz = (string)$mq->size;
            if (!isset($matrixSummary[$sz])) {
                $matrixSummary[$sz] = ['FS' => 0, 'HS' => 0, 'qty_fs' => 0, 'qty_hs' => 0];
            }
            if ($mq->qty_fs > 0) {
                $matrixSummary[$sz]['FS']++;
                $matrixSummary[$sz]['qty_fs'] += (float)$mq->qty_fs;
            }
            if ($mq->qty_hs > 0) {
                $matrixSummary[$sz]['HS']++;
                $matrixSummary[$sz]['qty_hs'] += (float)$mq->qty_hs;
            }
        }

        return view('labels.barcode_matrix', compact('jobCard', 'fabrics', 'availableSizes', 'hasFs', 'hasHs', 'matrixSummary'));
    }

    public function batchPrintLabels($id, Request $request)
    {
        $jobCard = JobCardEntry::with([
            'brand',
            'style',
            'item.style',
            'fabricDetails.quantities',
            'fabricDetails.rawMaterial',
            'fabricType',
            'issueItems.rawMaterial',
            'fit'
        ])->find($id);

        if (!$jobCard) {
            $currentIssueItem = JobCardIssueItem::findOrFail($id);
            $jobCard = $currentIssueItem->jobCard;
            $jobCard->loadMissing([
                'brand',
                'style',
                'item.style',
                'fabricDetails.quantities',
                'fabricDetails.rawMaterial',
                'fabricType',
                'issueItems.rawMaterial',
                'fit'
            ]);
        }

        $selectedSize = $request->size;
        $selectedSleeve = $request->sleeve;
        $format = $request->format ?? 'square';
        $qtyMode = $request->qty_mode ?? 'matrix_qty';

        if ($format === 'sticker') {
            $width = $request->width ?? 70;
            $height = $request->height ?? 50;
            $orientation = 'landscape';
            $viewName = 'labels.print_sticker';
        } elseif ($format === 'tag') {
            $width = $request->width ?? 45;
            $height = $request->height ?? 85;
            $orientation = 'portrait';
            $viewName = 'labels.print_tag';
        } else {
            $width = $request->width ?? 45;
            $height = $request->height ?? 45;
            $orientation = 'portrait';
            $viewName = 'labels.print_square_sticker';
        }

        $margin = $request->margin ?? 0;
        $bg_color = $request->bg_color ?? '#ffffff';
        $v_align = $request->v_align ?? 'top';
        $order = $request->order ?? 'header,product,brand,art,color,fabric,size,mrp,mfg,footer';

        $settings = Setting::first();
        $brandName = $jobCard->brand->brand_name ?? '';
        $brandCode = $jobCard->brand->code ?? '';

        $style = $jobCard->style;
        if (!$style) {
            if ($jobCard->item && $jobCard->item->style) {
                $style = $jobCard->item->style;
            }
            if (!$style) {
                $allPOItems = $jobCard->purchaseOrder?->items;
                $matchingPOItem = $allPOItems ? (
                    $allPOItems->where('store_category_id', 1)->whereNotNull('style_id')->first() 
                    ?: $allPOItems->whereNotNull('style_id')->first() 
                    ?: $allPOItems->first()
                ) : null;
                $style = $matchingPOItem->style ?? ($allPOItems?->whereNotNull('style_id')->first()?->style ?? null);
            }
            if ($style && (strtoupper(trim($style->code ?? '')) === 'STD' || stripos($style->style_name ?? '', 'STRIPED') !== false || ($style->id ?? 0) == 4)) {
                $checkedStyle = Style::where('code', 'CKD')->orWhere('style_name', 'CHECKED')->first();
                if ($checkedStyle) {
                    $style = $checkedStyle;
                }
            }
        }
        $styleName = $style->style_name ?? '';
        $styleCode = $style->code ?? '';

        $mqQuery = JobCardMatrixQuantity::with(['fabricDetail.rawMaterial'])
            ->whereIn('job_card_fabric_detail_id', $jobCard->fabricDetails->pluck('id'));

        if ($selectedSize && $selectedSize !== 'All') {
            $mqQuery->where('size', $selectedSize);
        }

        $mqList = $mqQuery->get();

        $artNos = [];
        foreach ($mqList as $mq) {
            $fd = $mq->fabricDetail;
            if (!$fd) continue;
            $a = trim($fd->fg_art_no ?: ($fd->art_no ?? ''));
            if ($a && !in_array(strtolower($a), ['null', 'undefined', 'nan', '-', 'none', ''])) {
                $artNos[] = $a;
            }
        }
        $artNos = array_values(array_unique($artNos));

        $normalizedArtNos = array_values(array_unique(array_map(function ($a) {
            return strtoupper(str_replace(' ', '', $a));
        }, $artNos)));

        $pricesByArt = collect();
        if (!empty($normalizedArtNos)) {
            $placeholders = implode(',', array_fill(0, count($normalizedArtNos), '?'));
            $pricesByArt = ItemPrice::where('status', 'Active')
                ->whereRaw("UPPER(REPLACE(art_no, ' ', '')) IN ($placeholders)", $normalizedArtNos)
                ->whereDate('effective_from', '<=', now())
                ->orderBy('effective_from', 'desc')
                ->orderBy('id', 'desc')
                ->get()
                ->groupBy(function ($p) {
                    return strtoupper(str_replace(' ', '', trim($p->art_no)));
                });
        }

        $existingBarcodes = BarcodeMaster::where('job_card_entry_id', $jobCard->id)->get()->keyBy(function($b) {
            return trim($b->art_no) . '_' . trim($b->size) . '_' . trim($b->sleeve_type);
        });

        $artStyleMap = [];
        if (!empty($artNos)) {
            $checkedStyle = Style::where('code', 'CKD')->orWhere('style_name', 'CHECKED')->first();
            $normalizeStyle = function ($stObj) use ($checkedStyle) {
                if (!$stObj) return null;
                if ($checkedStyle && (strtoupper(trim($stObj->code ?? '')) === 'STD' || stripos($stObj->style_name ?? '', 'STRIPED') !== false || ($stObj->id ?? 0) == 4)) {
                    return $checkedStyle;
                }
                return $stObj;
            };

            $seiStyles = DB::table('stock_entry_items as sei')
                ->join('styles as s', 's.id', '=', 'sei.style_id')
                ->whereIn('sei.art_no', $artNos)
                ->whereNull('sei.deleted_at')
                ->whereNotNull('sei.style_id')
                ->orderByDesc('sei.id')
                ->select('sei.art_no', 's.id', 's.code', 's.style_name')
                ->get();
            foreach ($seiStyles as $ss) {
                $k = trim($ss->art_no);
                if (!isset($artStyleMap[$k])) {
                    $artStyleMap[$k] = $normalizeStyle($ss);
                }
            }

            $missingStyleArts = array_values(array_diff($artNos, array_keys($artStyleMap)));
            if (!empty($missingStyleArts)) {
                $grnStyles = DB::table('grn_entry_items as gei')
                    ->join('purchase_invoice_items as pii', 'pii.id', '=', 'gei.purchase_invoice_item_id')
                    ->join('purchase_order_items as poi', 'poi.id', '=', 'pii.purchase_order_item_id')
                    ->join('styles as s', 's.id', '=', 'poi.style_id')
                    ->whereIn('gei.art_no', $missingStyleArts)
                    ->whereNotNull('poi.style_id')
                    ->orderByDesc('gei.id')
                    ->select('gei.art_no', 's.id', 's.code', 's.style_name')
                    ->get();
                foreach ($grnStyles as $gs) {
                    $k = trim($gs->art_no);
                    if (!isset($artStyleMap[$k])) {
                        $artStyleMap[$k] = $normalizeStyle($gs);
                    }
                }
            }
        }

        $labels = [];
        $barcodeMastersToUpsert = [];

        foreach ($mqList as $mq) {
            $fd = $mq->fabricDetail;
            if (!$fd) continue;

            $artNo = trim($fd->fg_art_no ?: ($fd->art_no ?? ''));
            if (!$artNo || in_array(strtolower($artNo), ['null', 'undefined', 'nan', '-', 'none', ''])) continue;

            $sleevesToProcess = [];
            if ($selectedSleeve === 'F/S' || $selectedSleeve === 'Full Sleeve') {
                if ($mq->qty_fs > 0) $sleevesToProcess[] = ['type' => 'F/S', 'qty' => (float)$mq->qty_fs, 'code' => '01'];
            } elseif ($selectedSleeve === 'H/S' || $selectedSleeve === 'Half Sleeve') {
                if ($mq->qty_hs > 0) $sleevesToProcess[] = ['type' => 'H/S', 'qty' => (float)$mq->qty_hs, 'code' => '02'];
            } else {
                if ($mq->qty_fs > 0) $sleevesToProcess[] = ['type' => 'F/S', 'qty' => (float)$mq->qty_fs, 'code' => '01'];
                if ($mq->qty_hs > 0) $sleevesToProcess[] = ['type' => 'H/S', 'qty' => (float)$mq->qty_hs, 'code' => '02'];
            }

            $normalizedArtKey = strtoupper(str_replace(' ', '', $artNo));
            $matchedIssueItem = $jobCard->issueItems->first(function ($ii) use ($fd, $normalizedArtKey) {
                $iiArt = strtoupper(str_replace(' ', '', trim($ii->art_no ?? '')));
                return ($fd->raw_material_id && $ii->raw_material_id == $fd->raw_material_id)
                    || ($iiArt !== '' && $iiArt === $normalizedArtKey);
            }) ?: $jobCard->issueItems->first();

            $colorName = '-';
            $fabricName = $fd->rawMaterial?->name
                ?? $matchedIssueItem?->rawMaterial?->name
                ?? $jobCard->fabricType?->fabric_type
                ?? '-';

            foreach ($sleevesToProcess as $slv) {
                $slvType = $slv['type'];
                $slvQty = $slv['qty'];
                $sleeveCode = $slv['code'];

                $key = $artNo . '_' . $mq->size . '_' . $slvType;
                $existingBm = $existingBarcodes->get($key);

                if ($existingBm && !empty($existingBm->barcode_no)) {
                    $barcodeNo = $existingBm->barcode_no;
                } else {
                    $artNoCleaned = $artNo;
                    $hasAlpha = preg_match('/[a-zA-Z]/', $artNoCleaned);
                    $matchesExistingPattern = preg_match('/^([a-zA-Z]*)(\d+)(?:-(\d+))?$/', $artNoCleaned);
                    $isStringArtNo = false;
                    $cleanedArtNo = '';
                    if (preg_match('/^([a-zA-Z\s]+)(?:-|_\s*)?(\d{1,2})$/', trim($artNoCleaned), $m)) {
                        $isStringArtNo = true;
                        $cleanedArtNo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $m[1])) . str_pad((string)(int)$m[2], 2, '0', STR_PAD_LEFT);
                    } else {
                        $hasAlpha = preg_match('/[a-zA-Z]/', $artNoCleaned);
                        $matchesExistingPattern = preg_match('/^([a-zA-Z]*)(\d+)(?:-(\d+))?$/', $artNoCleaned);
                        if ($hasAlpha && !$matchesExistingPattern) {
                            $cleanedCandidate = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $artNoCleaned));
                            if (!in_array(strtolower($cleanedCandidate), ['null', 'undefined', 'nan', ''])) {
                                $isStringArtNo = true;
                                $cleanedArtNo = $cleanedCandidate;
                            }
                        }
                    }

                    $formattedSize = is_numeric($mq->size) ? str_pad($mq->size, 2, '0', STR_PAD_LEFT) : '00';
                    if ($isStringArtNo) {
                        $cleanSize = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $mq->size));
                        $barcodeNo = 'BC' . $cleanedArtNo . $cleanSize . $sleeveCode;
                    } else {
                        preg_match('/([a-zA-Z]*)(\d+)(?:-(\d+))?/', $artNoCleaned, $matches);
                        $numericBase = $matches[2] ?? '';
                        $suffix = $matches[3] ?? '1';
                        $formattedSuffix = str_pad((string)(int)$suffix, 2, '0', STR_PAD_LEFT);
                        $barcodeNo = 'BC' . $numericBase . $formattedSuffix . $formattedSize . $sleeveCode;
                    }
                }

                $rowStyle = $jobCard->style ?: ($artStyleMap[$artNo] ?? $style);
                if (!$rowStyle && $existingBm && $existingBm->style_id) {
                    $rowStyle = Style::find($existingBm->style_id);
                }
                $rowStyleId = $rowStyle->id ?? ($existingBm->style_id ?? null);
                $rowStyleName = $rowStyle->style_name ?? $styleName;
                $rowStyleCode = $rowStyle->code ?? $styleCode;

                $customItemName = trim("$brandName $rowStyleName $slvType");
                $sleeveCodeClean = str_replace('/', '', $slvType);
                $customItemCode = implode('-', array_filter([$brandCode, $rowStyleCode, $sleeveCodeClean]));

                $artPrices = $pricesByArt->get($normalizedArtKey);
                $priceRecord = null;
                if ($artPrices) {
                    $filteredPrices = $artPrices->filter(function($p) use ($customItemCode) {
                        return strcasecmp(trim((string) $p->finished_item_code), $customItemCode) === 0;
                    });
                    if ($filteredPrices->isEmpty()) {
                        $filteredPrices = $artPrices->filter(function($p) use ($sleeveCodeClean) {
                            $code = strtoupper(trim((string) $p->finished_item_code));
                            return str_ends_with($code, '-' . $sleeveCodeClean) || str_ends_with($code, $sleeveCodeClean);
                        });
                    }
                    if ($filteredPrices->isEmpty()) {
                        $filteredPrices = $artPrices;
                    }

                    $priceRecord = $filteredPrices->first(function($p) use ($mq) {
                        return $p->size == $mq->size;
                    }) ?: $filteredPrices->first(function($p) {
                        return empty($p->size);
                    }) ?: $filteredPrices->first();
                }

                $mrpPrice = $priceRecord
                    ? ($priceRecord->mrp > 0 ? $priceRecord->mrp : $priceRecord->selling_price)
                    : ($jobCard->mrp > 0 ? $jobCard->mrp : ($matchedIssueItem?->unit_price ?? 0));

                $labelData = [
                    'company_name' => $settings->company_name ?? 'NACHIAS',
                    'company_email' => $settings->email ?? 'info@nachias.com',
                    'company_gstin' => $settings->gst_no ?? '',
                    'company_address' => $settings->address ?? '-',
                    'toll_free' => $settings->toll_free_no ?? '-',
                    'phone_number' => $settings->phone_number ?? '',
                    'working_days' => $settings->working_days ?? 'MONDAY - SATURDAY',
                    'opening_time' => $settings->opening_time ? date('h A', strtotime($settings->opening_time)) : '10 AM',
                    'closing_time' => $settings->closing_time ? date('h A', strtotime($settings->closing_time)) : '6 PM',
                    'product_name' => $jobCard->item->name ?? 'SHIRTS',
                    'item_name_full' => $customItemName,
                    'item_code' => $customItemCode,
                    'brand_name' => $brandName,
                    'design' => $artNo,
                    'color' => $colorName,
                    'fabric' => $fabricName,
                    'size' => $mq->size,
                    'sleeve' => $slvType,
                    'fit' => $jobCard->fit->fit_name ?? 'Tailor Fit',
                    'price' => number_format($mrpPrice, 2),
                    'raw_price' => $mrpPrice,
                    'mfg_date' => date('F Y'),
                    'lot_no' => $jobCard->job_card_no,
                    'sku' => $barcodeNo,
                    'barcode_no' => $barcodeNo,
                    'quantity' => '1 Number',
                ];

                $repeatCount = ($qtyMode === 'single') ? 1 : max(1, (int)$slvQty);
                for ($i = 0; $i < $repeatCount; $i++) {
                    $labels[] = $labelData;
                }

                $barcodeMastersToUpsert[] = [
                    'barcode_no' => $barcodeNo,
                    'job_card_entry_id' => $jobCard->id,
                    'item_code' => $customItemCode,
                    'art_no' => $artNo,
                    'item_name' => $customItemName,
                    'sleeve_type' => $slvType,
                    'size' => $mq->size,
                    'quantity' => $slvQty,
                    'brand_id' => $jobCard->brand_id,
                    'style_id' => $rowStyleId,
                    'lot_no' => $jobCard->job_card_no,
                    'color_id' => null,
                    'fabric_type_id' => $jobCard->fabric_type_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        if (!empty($barcodeMastersToUpsert)) {
            try {
                foreach (array_chunk($barcodeMastersToUpsert, 50) as $chunk) {
                    BarcodeMaster::upsert(
                        $chunk,
                        ['barcode_no'],
                        ['job_card_entry_id', 'item_code', 'art_no', 'item_name', 'sleeve_type', 'size', 'quantity', 'brand_id', 'style_id', 'lot_no', 'updated_at']
                    );
                }
            } catch (\Exception $e) {
                Log::warning('BarcodeMaster upsert in batch print: ' . $e->getMessage());
            }
        }

        $labelData = count($labels) > 0 ? $labels[0] : [];
        return view($viewName, compact('labelData', 'labels', 'orientation', 'width', 'height', 'margin', 'bg_color', 'v_align', 'order', 'format'));
    }

    private function calculateNoOfDays(?string $issueDate, ?string $deliveryDate): ?int
    {
        if (!$issueDate || !$deliveryDate) {
            return null;
        }

        try {
            $issue = Carbon::createFromFormat('d-m-Y', $issueDate)->startOfDay();
            $delivery = Carbon::createFromFormat('d-m-Y', $deliveryDate)->startOfDay();

            if ($delivery->lessThan($issue)) {
                return null;
            }

            return $issue->diffInDays($delivery);
        } catch (\Exception $e) {
            return null;
        }
    }
    private function getGrnImageMapForArtNos(array $artNos): array
    {
        $normalizedArtNos = collect($artNos)->filter()->map(fn($artNo) => trim((string) $artNo))->unique()->values();
        if ($normalizedArtNos->isEmpty()) {
            return [];
        }

        $items = GrnEntryItem::whereNotNull('image')->where('image', '!=', '')->whereIn(DB::raw('TRIM(art_no)'), $normalizedArtNos->all())->orderByDesc('id')->get(['art_no', 'image']);

        $imageMap = [];
        foreach ($items as $item) {
            $artNo = trim((string) $item->art_no);
            if (!$artNo || isset($imageMap[$artNo])) {
                continue;
            }
            $imageMap[$artNo] = ['art_no' => $artNo, 'image' => $item->image, 'url' => url('uploads/grn_items/' . $item->image),];
        }

        return $imageMap;
    }

    private function hydrateJobCardGrnImages(JobCardEntry $jobCard): void
    {
        // Ensure GRN images are available even if job_card_fabric_details.grn_image is empty.
        $grnImageMap = $this->getGrnImageMapForArtNos($jobCard->fabricDetails->pluck('art_no')->all());
        foreach ($jobCard->fabricDetails as $detail) {
            $artNo = trim((string) ($detail->art_no ?? ''));
            $grnImage = $grnImageMap[$artNo] ?? null;
            if (!$grnImage) {
                continue;
            }

            if (empty($detail->grn_image)) {
                $detail->grn_image = $grnImage['image'] ?? null;
            }
            $detail->grn_image_url = $grnImage['url'] ?? null;
        }
    }

    private function getLatestGrnImageForArtNo(?string $artNo): ?string
    {
        $artNo = trim((string) $artNo);
        if ($artNo === '') {
            return null;
        }

        return GrnEntryItem::whereRaw('TRIM(art_no) = ?', [$artNo])->whereNotNull('image')->where('image', '!=', '')->orderByDesc('id')->value('image');
    }


    private function attachGrnImagesToArtData(Collection $artData): Collection
    {
        $imageMap = $this->getGrnImageMapForArtNos($artData->pluck('art_no')->all());

        return $artData->map(function ($row) use ($imageMap) {
            $artNo = trim((string) ($row['art_no'] ?? ''));
            $grnImage = $imageMap[$artNo] ?? null;
            $row['grn_image'] = $grnImage['image'] ?? null;
            $row['grn_image_url'] = $grnImage['url'] ?? null;
            return $row;
        });
    }

    public function destroy($id)
    {
        if (auth()->id() != 1 && !auth()->user()->can('delete job-card')) {
            return unauthorizedRedirect();
        }

        $jobCard = JobCardEntry::findOrFail($id);
        if (strtolower($jobCard->status ?? '') === 'closed') {
            return redirect('job_card_entries')->with('danger', 'Closed Job Card cannot be deleted.');
        }

        DB::beginTransaction();
        try {
            // Revert all stock deductions from all issue items
            $issueItems = JobCardIssueItem::where('job_card_entry_id', $jobCard->id)->get();
            foreach ($issueItems as $existingItem) {
                $this->revertIssueItemStock($jobCard, $existingItem);
                $existingItem->forceDelete();
            }

            $oldData = $jobCard->toArray();
            $jobCard->delete();

            addLog('delete', 'Job Card Entry', 'job_card_entries', $id, $oldData, null);

            DB::commit();
            return response()->json(['success' => true, 'message' => 'Job Card deleted successfully']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
    }
}



