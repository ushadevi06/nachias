<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\JobCardEntry;
use App\Models\ProductionReceipt;
use App\Models\ProductionReceiptItem;
use App\Models\ServiceProvider;
use App\Models\Task;
use App\Models\TaskAssignEmployee;
use App\Models\StockEntryItem;
use App\Models\OperationStage;
use App\Models\Attendance;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\ProductionPlanningExport;
use App\Exports\EmployeeServiceMatrixExport;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\ProductionService;
use App\Models\Brand;
use App\Models\Style;
use App\Models\ProcessSchedule;
use App\Models\OperationStageTarget;
use App\Models\User;
use App\Models\Department;

class ProductionReportController extends Controller
{
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $type = $request->route('type') ?? $request->get('report_type') ?? $request->get('type') ?? 'production-wip';
            return $this->ajaxReportData($request, $type);
        }

        $units = ServiceProvider::where('status', 'Active')->orderBy('id', 'desc')->get();
        $cuttingEmployees = $this->getCuttingEmployees();
        $cuttingPlants = $this->getCuttingPlants();
        $operationStages = OperationStage::whereNull('deleted_at')->orderBy('id')->get();
        $departments = Department::where('status', 'Active')->whereNull('deleted_at')->orderBy('department')->get(['id', 'department']);
        $usedBrandIds = DB::table('job_card_entries')->whereNotNull('brand_id')->distinct()->pluck('brand_id')->toArray();
        $brands = Brand::whereNull('deleted_at')->whereIn('id', $usedBrandIds)->orderBy('brand_name')->get();
        $allStageServices = ProductionService::whereNull('deleted_at')->where('status', 'Active')->orderBy('sequence')->orderBy('id')->get(['id', 'operation_stage_id', 'service_name', 'service_code'])
            ->map(function ($s) {
                return [
                    'id' => $s->id,
                    'operation_stage_id' => $s->operation_stage_id,
                    'service_name' => $s->service_name,
                    'service_code' => $s->service_code,
                    'name' => $s->service_name,
                    'code' => $s->service_code,
                ];
            })
            ->groupBy('operation_stage_id');

        $jcStatuses = ['Production In Progress', 'Production Completed'];

        return view('reports/production_report', compact('units', 'cuttingEmployees', 'cuttingPlants', 'operationStages', 'departments', 'brands', 'allStageServices', 'jcStatuses'));
    }

    public function getCuttingEmployees()
    {
        $cuttingRoleIds = DB::table('roles')->where('name', 'like', 'CUTTING%')->pluck('id')->toArray();

        return \App\Models\User::where('status', 'Active')
            ->whereIn('role_id', $cuttingRoleIds)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'emp_id']);
    }

    public function getCuttingPlants()
    {
        return ServiceProvider::where('status', 'Active')->where('is_plant', 1)->orderBy('name', 'asc')->get(['id', 'name', 'code']);
    }

    public function ajaxReportData(Request $request, $type)
    {
        $draw = intval($request->draw ?? 1);
        $start = intval($request->start ?? 0);
        $rawLength = $request->get('length');
        $length = ($rawLength !== null && intval($rawLength) == -1) ? -1 : intval($rawLength > 0 ? $rawLength : 10);
        $isExport = ($request->get('export') == 1) || ($request->get('all') == 1) || ($length < 0);
        $searchVal = $request->search;
        $search = is_array($searchVal) ? ($searchVal['value'] ?? '') : (is_string($searchVal) ? $searchVal : '');
        $search = trim($search);

        try {
            $parseDate = function ($dateStr) {
                return $this->parseReportDate($dateStr);
            };

            $fromDate = $parseDate($request->from_date);
            $toDate = $parseDate($request->to_date);
            $unitId = $request->unit_id;
            $brandId = $request->brand_id;

            switch ($type) {
                case 'production-wip':
                    $wipQuery = JobCardEntry::with([
                        'processGroup',
                        'serviceProvider',
                        'operations.operationStage',
                        'operations.serviceProvider',
                        'tasks.stage.serviceProvider',
                        'tasks.assignments'
                    ])->where('grand_total_qty', '>', 0)
                        ->where(function ($q) {
                            $q->whereNull('status')->orWhere('status', '!=', 'Closed');
                        });

                    if ($unitId) {
                        $wipQuery->where(function ($q) use ($unitId) {
                            $q->where('service_provider_id', $unitId)
                                ->orWhereHas('operations', function ($oq) use ($unitId) {
                                    $oq->where('service_provider_id', $unitId);
                                })
                                ->orWhereHas('tasks.stage', function ($sq) use ($unitId) {
                                    $sq->where('scheduled_to', $unitId);
                                });
                        });
                    }

                    if ($brandId) {
                        $wipQuery->where('brand_id', $brandId);
                    }

                    if ($toDate) {
                        $wipQuery->where('job_card_date', '<=', $toDate);
                    }

                    $jobCards = $wipQuery->get();
                    $rows = [];

                    $openingDate = $fromDate ?: '1970-01-01';
                    $closingDate = $toDate ?: date('Y-m-d');

                    foreach ($jobCards as $jc) {
                        $stages = $jc->operations->pluck('operationStage')->unique('id')->filter();

                        if ($stages->isEmpty()) {
                            $processName = $jc->processGroup ? $jc->processGroup->name : 'N/A';

                            $totalProduced = DB::table('production_receipt_items')
                                ->join('production_receipts', 'production_receipt_items.production_receipt_id', '=', 'production_receipts.id')
                                ->where('production_receipts.job_card_id', $jc->id)
                                ->where('production_receipts.status', 'Posted')
                                ->select(
                                    DB::raw("SUM(CASE WHEN production_receipts.receipt_date < '$openingDate' THEN qty_to_receive ELSE 0 END) as opening_outward"),
                                    DB::raw("SUM(CASE WHEN production_receipts.receipt_date >= '$openingDate' AND production_receipts.receipt_date <= '$closingDate' THEN qty_to_receive ELSE 0 END) as period_outward")
                                )->first();

                            $openingInward = ($fromDate && $jc->job_card_date < $openingDate) ? $jc->grand_total_qty : 0;
                            $periodInward = ($jc->job_card_date >= $openingDate && $jc->job_card_date <= $closingDate) ? $jc->grand_total_qty : 0;
                            if (!$fromDate && $jc->job_card_date <= $closingDate) {
                                $periodInward = $jc->grand_total_qty;
                                $openingInward = 0;
                            }

                            $openingOutward = $totalProduced->opening_outward ?? 0;
                            $periodOutward = $totalProduced->period_outward ?? 0;

                            $openingWip = max(0, $openingInward - $openingOutward);
                            $periodOutward = min($openingWip + $periodInward, $periodOutward);
                            $currentWip = max(0, $openingWip + $periodInward - $periodOutward);

                            if ((!$unitId || $jc->service_provider_id == $unitId) && ($openingWip > 0 || $periodInward > 0 || $periodOutward > 0 || $currentWip > 0)) {
                                $unitName = $jc->serviceProvider ? $jc->serviceProvider->name : 'N/A';
                                $rows[] = [
                                    'job_card_no' => '<strong>' . htmlspecialchars($jc->job_card_no ?? '') . '</strong>',
                                    'process' => htmlspecialchars($processName),
                                    'unit' => htmlspecialchars($unitName),
                                    'opening' => number_format($openingWip),
                                    'inward' => '<span class="text-success">' . number_format($periodInward) . '</span>',
                                    'outward' => '<span class="text-primary">' . number_format($periodOutward) . '</span>',
                                    'current_wip' => '<span class="fw-bold">' . number_format($currentWip) . '</span>',
                                    '_search_text' => strtolower(implode(' ', [
                                        $jc->job_card_no ?? '',
                                        $processName,
                                        $unitName,
                                        $openingWip,
                                        number_format($openingWip),
                                        $periodInward,
                                        number_format($periodInward),
                                        $periodOutward,
                                        number_format($periodOutward),
                                        $currentWip,
                                        number_format($currentWip)
                                    ]))
                                ];
                            }
                            continue;
                        }

                        $prevStageOpeningOutward = ($fromDate && $jc->job_card_date < $openingDate) ? $jc->grand_total_qty : 0;
                        $prevStagePeriodOutward = ($jc->job_card_date >= $openingDate && $jc->job_card_date <= $closingDate) ? $jc->grand_total_qty : 0;

                        if (!$fromDate && $jc->job_card_date <= $closingDate) {
                            $prevStagePeriodOutward = $jc->grand_total_qty;
                            $prevStageOpeningOutward = 0;
                        }

                        foreach ($stages as $stage) {
                            $stageId = $stage->id;

                            $stageTasks = $jc->tasks->filter(function ($t) use ($stageId) {
                                return $t->stage_id == $stageId || ($t->stage && $t->stage->operation_stage_id == $stageId);
                            });

                            $openingInward = $prevStageOpeningOutward;
                            $periodInward = $prevStagePeriodOutward;

                            $allStageTasksCompleted = $stageTasks->isNotEmpty()
                                && $stageTasks->every(function ($t) {
                                    return strtolower(trim($t->status ?? '')) === 'completed';
                                });

                            $assignments = $stageTasks->flatMap->assignments;

                            if ($allStageTasksCompleted) {
                                $latestTaskDate = $assignments->isNotEmpty()
                                    ? ($assignments->max('updated_at') ?? $stageTasks->max('updated_at'))
                                    : $stageTasks->max('updated_at');
                                if ($fromDate && $latestTaskDate && $latestTaskDate < $openingDate . ' 00:00:00') {
                                    $openingOutward = $openingInward;
                                    $periodOutward = 0;
                                } elseif ($latestTaskDate && $latestTaskDate > $closingDate . ' 23:59:59') {
                                    $openingOutward = 0;
                                    $periodOutward = 0;
                                } else {
                                    $openingOutward = 0;
                                    $periodOutward = $openingInward + $periodInward;
                                }
                            } elseif ($assignments->isEmpty()) {
                                $openingOutward = 0;
                                $periodOutward = 0;
                            } else {
                                $serviceCompletions = $assignments->groupBy('service_id')->map(function ($group) use ($openingDate, $closingDate, $openingInward, $periodInward) {
                                    $issued = floatval($group->sum('issue_qty'));
                                    $opening = floatval($group->where('updated_at', '<', $openingDate . ' 00:00:00')->sum('completed_qty'));
                                    $period = floatval($group->where('updated_at', '>=', $openingDate . ' 00:00:00')->where('updated_at', '<=', $closingDate . ' 23:59:59')->sum('completed_qty'));

                                    // If a partial/sleeve-specific service (e.g. Fusing Cuff 59/59) completed 100% of its issue_qty,
                                    // it should not cap the stage below the full inward quantity.
                                    if ($issued > 0 && $opening >= $issued) {
                                        $opening = $openingInward;
                                    }
                                    if ($issued > 0 && ($opening + $period) >= $issued) {
                                        $period = $periodInward + max(0, $openingInward - $opening);
                                    }

                                    return [
                                        'opening' => $opening,
                                        'period' => $period,
                                    ];
                                });

                                $openingOutward = min($openingInward, $serviceCompletions->min('opening'));
                                $periodOutward = min($periodInward + max(0, $openingInward - $openingOutward), $serviceCompletions->min('period'));
                            }

                            $openingWip = max(0, $openingInward - $openingOutward);
                            $periodOutward = min($openingWip + $periodInward, $periodOutward);
                            $currentWip = max(0, $openingWip + $periodInward - $periodOutward);

                            $stageTaskWithUnit = $stageTasks->first(function ($t) {
                                return $t->stage && $t->stage->serviceProvider;
                            });
                            $stageOp = $jc->operations->firstWhere('operation_stage_id', $stageId);
                            $unitIdForStage = ($stageTaskWithUnit && $stageTaskWithUnit->stage && $stageTaskWithUnit->stage->scheduled_to)
                                ? $stageTaskWithUnit->stage->scheduled_to
                                : (($stageOp && $stageOp->service_provider_id)
                                    ? $stageOp->service_provider_id
                                    : $jc->service_provider_id);

                            if ((!$unitId || $unitIdForStage == $unitId) && ($openingWip > 0 || $periodInward > 0 || $periodOutward > 0 || $currentWip > 0)) {
                                $unitName = ($stageTaskWithUnit && $stageTaskWithUnit->stage && $stageTaskWithUnit->stage->serviceProvider)
                                    ? $stageTaskWithUnit->stage->serviceProvider->name
                                    : (($stageOp && $stageOp->serviceProvider)
                                        ? $stageOp->serviceProvider->name
                                        : ($jc->serviceProvider ? $jc->serviceProvider->name : 'N/A'));

                                $rows[] = [
                                    'job_card_no' => '<strong>' . htmlspecialchars($jc->job_card_no ?? '') . '</strong>',
                                    'process' => htmlspecialchars($stage->operation_stage_name ?? 'N/A'),
                                    'unit' => htmlspecialchars($unitName),
                                    'opening' => number_format($openingWip),
                                    'inward' => '<span class="text-success">' . number_format($periodInward) . '</span>',
                                    'outward' => '<span class="text-primary">' . number_format($periodOutward) . '</span>',
                                    'current_wip' => '<span class="fw-bold">' . number_format($currentWip) . '</span>',
                                    '_raw_opening' => $openingWip,
                                    '_raw_inward' => $periodInward,
                                    '_raw_outward' => $periodOutward,
                                    '_raw_current_wip' => $currentWip,
                                    '_search_text' => strtolower(implode(' ', [
                                        $jc->job_card_no ?? '',
                                        $stage->operation_stage_name ?? '',
                                        $unitName,
                                        $openingWip,
                                        number_format($openingWip),
                                        $periodInward,
                                        number_format($periodInward),
                                        $periodOutward,
                                        number_format($periodOutward),
                                        $currentWip,
                                        number_format($currentWip)
                                    ]))
                                ];
                            }

                            $prevStageOpeningOutward = $openingOutward;
                            $prevStagePeriodOutward = $periodOutward;
                        }
                    }

                    $totalRecords = count($rows);
                    if ($search !== '') {
                        $lowerSearch = strtolower($search);
                        $filteredRows = array_values(array_filter($rows, function ($r) use ($lowerSearch) {
                            return strpos($r['_search_text'], $lowerSearch) !== false;
                        }));
                    } else {
                        $filteredRows = $rows;
                    }
                    $recordsFiltered = count($filteredRows);
                    $pageData = $isExport ? $filteredRows : array_slice($filteredRows, $start, $length);

                    $totOpening = 0;
                    $totInward = 0;
                    $totOutward = 0;
                    $totCurrentWip = 0;
                    foreach ($filteredRows as $fr) {
                        $totOpening += floatval($fr['_raw_opening'] ?? 0);
                        $totInward += floatval($fr['_raw_inward'] ?? 0);
                        $totOutward += floatval($fr['_raw_outward'] ?? 0);
                        $totCurrentWip += floatval($fr['_raw_current_wip'] ?? 0);
                    }

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'totals' => [
                            'opening' => number_format($totOpening),
                            'inward' => number_format($totInward),
                            'outward' => number_format($totOutward),
                            'current_wip' => number_format($totCurrentWip),
                        ]
                    ]);

                case 'performance-report':
                    $perfQuery = DB::table('task_assign_employees as tae')
                        ->leftJoin('tasks as t', function ($join) {
                            $join->on('tae.task_id', '=', 't.id')
                                ->whereNull('t.deleted_at');
                        })
                        ->leftJoin('job_card_entries as jc', function ($join) {
                            $join->on('t.job_card_entry_id', '=', 'jc.id')
                                ->whereNull('jc.deleted_at');
                        })
                        ->leftJoin('process_schedules as ps', 't.stage_id', '=', 'ps.id')
                        ->leftJoin('operation_stages as os', function ($join) {
                            $join->on('ps.operation_stage_id', '=', 'os.id')
                                ->whereNull('os.deleted_at');
                        })
                        ->leftJoin('users as u', function ($join) {
                            $join->on('tae.issued_to', '=', 'u.id')
                                ->whereNull('u.deleted_at');
                        })
                        ->leftJoin('production_services as srv', function ($join) {
                            $join->on('tae.service_id', '=', 'srv.id')
                                ->whereNull('srv.deleted_at');
                        })
                        ->whereNull('tae.deleted_at');

                    if ($fromDate) {
                        $perfQuery->where('tae.issue_date', '>=', $fromDate);
                    }
                    if ($toDate) {
                        $perfQuery->where('tae.issue_date', '<=', $toDate);
                    }
                    if ($unitId) {
                        $perfQuery->where('jc.service_provider_id', $unitId);
                    }
                    if (!empty($request->stage_id)) {
                        $perfQuery->where('ps.operation_stage_id', $request->stage_id);
                    }
                    if (!empty($request->service_id)) {
                        $perfQuery->where('tae.service_id', $request->service_id);
                    }

                    $totalRecords = (clone $perfQuery)->count();

                    if ($search !== '') {
                        $likeSearch = '%' . $search . '%';
                        $perfQuery->where(function ($q) use ($likeSearch) {
                            $q->where('t.job_card_no', 'like', $likeSearch)
                                ->orWhere('jc.job_card_no', 'like', $likeSearch)
                                ->orWhere('srv.service_name', 'like', $likeSearch)
                                ->orWhere('u.name', 'like', $likeSearch)
                                ->orWhere('os.operation_stage_name', 'like', $likeSearch);
                        });
                    }

                    $summary = (clone $perfQuery)->selectRaw('
                        COUNT(*) as cnt,
                        COALESCE(SUM(COALESCE(tae.issue_qty, 0)), 0) as tot_assigned,
                        COALESCE(SUM(COALESCE(tae.completed_qty, 0)), 0) as tot_completed,
                        COALESCE(SUM(GREATEST(0, COALESCE(tae.issue_qty, 0) - (COALESCE(tae.completed_qty, 0) + COALESCE(tae.wastage_qty, 0)))), 0) as tot_pending
                    ')->first();

                    $recordsFiltered = (int) ($summary->cnt ?? 0);
                    $totAssigned = (float) ($summary->tot_assigned ?? 0);
                    $totCompleted = (float) ($summary->tot_completed ?? 0);
                    $totPending = (float) ($summary->tot_pending ?? 0);
                    $overallEfficiency = ($totAssigned > 0) ? round(($totCompleted / $totAssigned) * 100, 1) : 0;

                    $perfQuery->select(
                        DB::raw("COALESCE(NULLIF(t.job_card_no, ''), jc.job_card_no, 'N/A') as jc_no"),
                        DB::raw("COALESCE(srv.service_name, 'N/A') as serv_name"),
                        DB::raw("COALESCE(u.name, 'N/A') as emp_name"),
                        DB::raw("COALESCE(os.operation_stage_name, 'N/A') as stage_name"),
                        DB::raw('COALESCE(tae.issue_qty, 0) as assigned_qty'),
                        DB::raw('COALESCE(tae.completed_qty, 0) as completed_qty'),
                        DB::raw('COALESCE(tae.wastage_qty, 0) as wastage_qty')
                    )->orderBy('tae.id', 'desc');

                    if (!$isExport) {
                        $perfQuery->offset($start)->limit($length);
                    }

                    $pageData = [];
                    foreach ($perfQuery->get() as $assign) {
                        $assigned = (float) $assign->assigned_qty;
                        $completed = (float) $assign->completed_qty;
                        $pending = max(0, $assigned - ($completed + (float) $assign->wastage_qty));
                        $efficiency = ($assigned > 0) ? round(($completed / $assigned) * 100, 2) : 0;

                        $badgeClass = 'bg-label-danger';
                        if ($efficiency >= 90) {
                            $badgeClass = 'bg-label-success';
                        } elseif ($efficiency >= 70) {
                            $badgeClass = 'bg-label-warning';
                        }

                        $pageData[] = [
                            'job_card_no' => '<strong>' . htmlspecialchars($assign->jc_no) . '</strong>',
                            'service' => htmlspecialchars($assign->serv_name),
                            'employee' => htmlspecialchars($assign->emp_name),
                            'stage' => htmlspecialchars($assign->stage_name),
                            'assigned_qty' => number_format($assigned),
                            'completed_qty' => '<span class="text-success">' . number_format($completed) . '</span>',
                            'pending_qty' => '<span class="text-danger">' . number_format($pending) . '</span>',
                            'efficiency' => '<span class="badge ' . $badgeClass . ' rounded-pill">' . $efficiency . '%</span>',
                        ];
                    }

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'totals' => [
                            'assigned_qty' => number_format($totAssigned),
                            'completed_qty' => number_format($totCompleted),
                            'pending_qty' => number_format($totPending),
                            'efficiency' => $overallEfficiency . '%'
                        ]
                    ]);

                case 'process-wise':
                    $sectionQuery = DB::table('task_assign_employees as tae')
                        ->leftJoin('tasks as t', function ($join) {
                            $join->on('tae.task_id', '=', 't.id')
                                ->whereNull('t.deleted_at');
                        })
                        ->leftJoin('job_card_entries as jc', function ($join) {
                            $join->on('t.job_card_entry_id', '=', 'jc.id')
                                ->whereNull('jc.deleted_at');
                        })
                        ->leftJoin('process_schedules as ps', 't.stage_id', '=', 'ps.id')
                        ->leftJoin('operation_stages as os', function ($join) {
                            $join->on('ps.operation_stage_id', '=', 'os.id')
                                ->whereNull('os.deleted_at');
                        })
                        ->leftJoin('production_services as srv', function ($join) {
                            $join->on('tae.service_id', '=', 'srv.id')
                                ->whereNull('srv.deleted_at');
                        })
                        ->whereNull('tae.deleted_at');

                    if ($unitId) {
                        $sectionQuery->where('jc.service_provider_id', $unitId);
                    }
                    if ($brandId) {
                        $sectionQuery->where('jc.brand_id', $brandId);
                    }
                    if ($fromDate) {
                        $sectionQuery->where('tae.issue_date', '>=', $fromDate);
                    }
                    if ($toDate) {
                        $sectionQuery->where('tae.issue_date', '<=', $toDate);
                    }

                    $groupedQuery = $sectionQuery
                        ->groupBy(
                            DB::raw('COALESCE(t.job_card_entry_id, 0)'),
                            DB::raw('COALESCE(t.stage_id, 0)'),
                            DB::raw('COALESCE(tae.service_id, 0)')
                        )
                        ->select(
                            DB::raw("COALESCE(NULLIF(MAX(t.job_card_no), ''), MAX(jc.job_card_no), 'N/A') as jc_no"),
                            DB::raw("COALESCE(MAX(srv.service_name), 'N/A') as serv_name"),
                            DB::raw("COALESCE(MAX(os.operation_stage_name), 'N/A') as stage_name"),
                            DB::raw('SUM(COALESCE(tae.issue_qty, 0)) as plan_qty'),
                            DB::raw('SUM(COALESCE(tae.inprogress_qty, 0)) as inproc_qty'),
                            DB::raw('SUM(COALESCE(tae.completed_qty, 0)) as comp_qty'),
                            DB::raw("SUM(CASE WHEN t.status = 'Hold' THEN COALESCE(tae.issue_qty, 0) ELSE 0 END) as hold_qty")
                        );

                    $outerQuery = DB::query()->fromSub($groupedQuery, 'pw');

                    $totalRecords = (clone $outerQuery)->count();

                    if ($search !== '') {
                        $likeSearch = '%' . $search . '%';
                        $outerQuery->where(function ($q) use ($likeSearch) {
                            $q->where('jc_no', 'like', $likeSearch)
                                ->orWhere('serv_name', 'like', $likeSearch)
                                ->orWhere('stage_name', 'like', $likeSearch);
                        });
                    }

                    $summary = (clone $outerQuery)->selectRaw('
                        COUNT(*) as cnt,
                        COALESCE(SUM(plan_qty), 0) as tot_plan,
                        COALESCE(SUM(inproc_qty), 0) as tot_inproc,
                        COALESCE(SUM(comp_qty), 0) as tot_comp,
                        COALESCE(SUM(hold_qty), 0) as tot_hold
                    ')->first();

                    $recordsFiltered = (int) ($summary->cnt ?? 0);
                    $totPlan = (float) ($summary->tot_plan ?? 0);
                    $totInprocess = (float) ($summary->tot_inproc ?? 0);
                    $totCompleted = (float) ($summary->tot_comp ?? 0);
                    $totHold = (float) ($summary->tot_hold ?? 0);

                    if (!$isExport) {
                        $outerQuery->offset($start)->limit($length);
                    }

                    $pageData = [];
                    foreach ($outerQuery->get() as $row) {
                        $planQty = (float) $row->plan_qty;
                        $inprocQty = (float) $row->inproc_qty;
                        $compQty = (float) $row->comp_qty;
                        $holdQty = (float) $row->hold_qty;

                        $pageData[] = [
                            'job_card_no' => '<strong>' . htmlspecialchars($row->jc_no) . '</strong>',
                            'service_name' => $row->serv_name,
                            'process_name' => $row->stage_name,
                            'task_plan' => '<span class="text-primary">' . number_format($planQty) . '</span>',
                            'inprocess' => '<span class="text-warning">' . number_format($inprocQty) . '</span>',
                            'completed' => '<span class="text-success">' . number_format($compQty) . '</span>',
                            'hold' => '<span class="text-danger">' . number_format($holdQty) . '</span>',
                        ];
                    }

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'totals' => [
                            'task_plan' => number_format($totPlan),
                            'inprocess' => number_format($totInprocess),
                            'completed' => number_format($totCompleted),
                            'hold' => number_format($totHold)
                        ]
                    ]);

                case 'completion-report':
                    $statusFilter = trim((string) $request->get('jc_status', ''));
                    $compQuery = JobCardEntry::with(['serviceProvider'])->where('grand_total_qty', '>', 0);
                    if ($unitId) {
                        $compQuery->where('service_provider_id', $unitId);
                    }
                    if ($brandId) {
                        $compQuery->where('brand_id', $brandId);
                    }
                    if ($fromDate) {
                        $compQuery->where('job_card_date', '>=', $fromDate);
                    }
                    if ($toDate) {
                        $compQuery->where('job_card_date', '<=', $toDate);
                    }

                    $jobCards = $compQuery->orderBy('id', 'desc')->get();
                    $rows = [];

                    foreach ($jobCards as $jc) {
                        $totalReceived = DB::table('production_receipt_items')
                            ->join('production_receipts', 'production_receipt_items.production_receipt_id', '=', 'production_receipts.id')
                            ->where('production_receipts.job_card_id', $jc->id)
                            ->where('production_receipts.status', 'Posted')
                            ->sum('qty_to_receive');

                        $lastReceiptDate = DB::table('production_receipts')
                            ->where('job_card_id', $jc->id)
                            ->where('status', 'Posted')
                            ->max('receipt_date');

                        $isCompleted = ($jc->grand_total_qty > 0) && ($totalReceived >= $jc->grand_total_qty);

                        $completionState = ($isCompleted && $lastReceiptDate)
                            ? 'Completed'
                            : ($totalReceived > 0 ? 'In Progress' : 'Pending');

                        if ($statusFilter !== '') {
                            if (in_array(strtolower($statusFilter), ['completed', 'in progress', 'pending'], true)) {
                                if (strcasecmp($completionState, $statusFilter) !== 0) {
                                    continue;
                                }
                            } elseif (strcasecmp((string) ($jc->status ?? ''), $statusFilter) !== 0) {
                                continue;
                            }
                        }

                        $statusLabel = 'Pending';
                        $statusClass = 'warning';

                        if ($isCompleted && $lastReceiptDate) {
                            if ($jc->delivery_date) {
                                $delivery = strtotime($jc->delivery_date);
                                $actual = strtotime($lastReceiptDate);
                                $diff = floor(($delivery - $actual) / (60 * 60 * 24));

                                if ($diff > 0) {
                                    $statusLabel = $diff . " Days Early";
                                    $statusClass = "success";
                                } elseif ($diff < 0) {
                                    $statusLabel = abs($diff) . " Days Late";
                                    $statusClass = "danger";
                                } else {
                                    $statusLabel = "On Time";
                                    $statusClass = "primary";
                                }
                            } else {
                                $statusLabel = "Completed";
                                $statusClass = "success";
                            }
                        } elseif ($totalReceived > 0) {
                            $percentage = round(($totalReceived / ($jc->grand_total_qty ?: 1)) * 100);
                            $statusLabel = "In Progress ({$percentage}%)";
                            $statusClass = "info";
                        }

                        $jcNo = $jc->job_card_no ?? '';
                        $uName = $jc->serviceProvider->name ?? 'N/A';
                        $qtyVal = (float) ($jc->grand_total_qty ?? 0);
                        $issueDt = $jc->job_card_date ? date('d-M-Y', strtotime($jc->job_card_date)) : 'N/A';
                        $targetDt = $jc->delivery_date ? date('d-M-Y', strtotime($jc->delivery_date)) : 'N/A';
                        $compDt = ($isCompleted && $lastReceiptDate) ? date('d-M-Y', strtotime($lastReceiptDate)) : '-';

                        $rows[] = [
                            'job_card_no' => '<strong>' . htmlspecialchars($jcNo) . '</strong>',
                            'unit' => htmlspecialchars($uName),
                            'quantity' => number_format($qtyVal),
                            'issue_date' => $issueDt,
                            'target_date' => $targetDt,
                            'completed_date' => $compDt,
                            'days_taken' => '<span class="badge bg-label-' . $statusClass . ' rounded-pill">' . $statusLabel . '</span>',
                            '_raw_qty' => $qtyVal,
                            '_search_text' => strtolower(implode(' ', [
                                $jcNo,
                                $uName,
                                $qtyVal,
                                number_format($qtyVal),
                                $issueDt,
                                $targetDt,
                                $compDt,
                                $statusLabel
                            ]))
                        ];
                    }

                    $totalRecords = count($rows);
                    if ($search !== '') {
                        $lowerSearch = strtolower($search);
                        $filteredRows = array_values(array_filter($rows, function ($r) use ($lowerSearch) {
                            return strpos($r['_search_text'], $lowerSearch) !== false;
                        }));
                    } else {
                        $filteredRows = $rows;
                    }
                    $recordsFiltered = count($filteredRows);
                    $pageData = $isExport ? $filteredRows : array_slice($filteredRows, $start, $length);

                    $totQty = array_sum(array_column($filteredRows, '_raw_qty'));

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'totals' => [
                            'quantity' => number_format($totQty)
                        ]
                    ]);

                case 'brand-production':
                    $brandId = $request->brand_id;
                    $receiptItemsQuery = ProductionReceiptItem::with([
                        'productionReceipt.jobCard.brand',
                        'productionReceipt.jobCard.item.style',
                        'productionReceipt.jobCard.serviceProvider',
                        'productionReceipt.jobCard.fabricDetails'
                    ])
                        ->whereHas('productionReceipt', function ($q) use ($unitId, $brandId, $fromDate, $toDate) {
                            if ($unitId || $brandId) {
                                $q->whereHas('jobCard', function ($jcQuery) use ($unitId, $brandId) {
                                    if ($unitId) {
                                        $jcQuery->where('service_provider_id', $unitId);
                                    }
                                    if ($brandId) {
                                        $jcQuery->where('brand_id', $brandId);
                                    }
                                });
                            }
                            if ($fromDate) {
                                $q->where('receipt_date', '>=', $fromDate);
                            }
                            if ($toDate) {
                                $q->where('receipt_date', '<=', $toDate);
                            }
                            $q->where('status', 'Posted');
                        });

                    $resolveSleeve = function ($item) {
                        $jc = $item->productionReceipt->jobCard ?? null;
                        $brandName = strtoupper(trim((string) ($jc->brand->brand_name ?? '')));
                        if (
                            str_contains($brandName, 'ACCESSORIES') ||
                            in_array($brandName, ['DHOTIS', 'MAINTANCE'], true)
                        ) {
                            return '-';
                        }

                        $variant = strtoupper(trim((string) ($item->size_variant ?? '')));
                        if (str_contains($variant, 'F/S') || str_contains($variant, 'FULL')) {
                            return 'Full Sleeve';
                        }
                        if (str_contains($variant, 'H/S') || str_contains($variant, 'HALF')) {
                            return 'Half Sleeve';
                        }
                        if ($variant !== '') {
                            return '-';
                        }

                        if ($jc && (float) $jc->total_qty_fs > 0) {
                            return 'Full Sleeve';
                        }
                        if ($jc && (float) $jc->total_qty_hs > 0) {
                            return 'Half Sleeve';
                        }
                        return '-';
                    };

                    $groups = $receiptItemsQuery->get()->groupBy(function ($item) use ($resolveSleeve) {
                        $jc = $item->productionReceipt->jobCard;
                        $sleeve = $resolveSleeve($item);
                        return ($jc->brand_id ?? 0) . '-' . ($jc->item_id ?? 0) . '-' . ($jc->service_provider_id ?? 0) . '-' . $sleeve;
                    });

                    $rows = [];
                    foreach ($groups as $group) {
                        $first = $group->first();
                        $jc = $first->productionReceipt->jobCard;
                        $sleeve = $resolveSleeve($first);
                        $qty = (float) $group->sum('qty_to_receive');
                        if ($qty <= 0) {
                            continue;
                        }

                        $brandName = $jc->brand->brand_name ?? 'N/A';
                        $isAccessoryBrand = str_contains(strtoupper(trim((string) $brandName)), 'ACCESSORIES');

                        $styleName = $isAccessoryBrand ? '-' : 'N/A';
                        if ($jc && $jc->item && $jc->item->style) {
                            $styleName = $jc->item->style->style_name ?? $jc->item->name;
                        } elseif ($jc && $jc->fabricDetails && $jc->fabricDetails->first()) {
                            $firstFabric = $jc->fabricDetails->first();
                            if ($firstFabric && $firstFabric->art_no) {
                                $stockItem = StockEntryItem::with('style')
                                    ->where('art_no', $firstFabric->art_no)
                                    ->whereNotNull('style_id')
                                    ->first();
                                if ($stockItem && $stockItem->style) {
                                    $styleName = $stockItem->style->style_name;
                                } elseif (!$isAccessoryBrand) {
                                    $styleName = $firstFabric->art_no;
                                }
                            }
                        }

                        $unitName = $jc->serviceProvider->name ?? 'N/A';
                        $sleeveShort = $sleeve === 'Full Sleeve' ? 'FS' : ($sleeve === 'Half Sleeve' ? 'HS' : $sleeve);

                        $rows[] = [
                            'brand' => '<strong>' . htmlspecialchars($brandName) . '</strong>',
                            'style' => htmlspecialchars($styleName),
                            'sleeve' => $sleeve,
                            'qty' => number_format($qty),
                            'unit' => htmlspecialchars($unitName),
                            '_raw_qty' => $qty,
                            '_search_text' => strtolower(implode(' ', [
                                $brandName,
                                $styleName,
                                $sleeve,
                                $sleeveShort,
                                $unitName,
                                $qty,
                                number_format($qty)
                            ]))
                        ];
                    }

                    $totalRecords = count($rows);
                    if ($search !== '') {
                        $lowerSearch = strtolower($search);
                        $filteredRows = array_values(array_filter($rows, function ($r) use ($lowerSearch) {
                            return strpos($r['_search_text'], $lowerSearch) !== false;
                        }));
                    } else {
                        $filteredRows = $rows;
                    }
                    $recordsFiltered = count($filteredRows);
                    $pageData = $isExport ? $filteredRows : array_slice($filteredRows, $start, $length);

                    $totProduced = array_sum(array_column($filteredRows, '_raw_qty'));

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'totals' => [
                            'qty' => number_format($totProduced)
                        ]
                    ]);

                case 'incentive-report':
                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => 1,
                        'recordsFiltered' => 1,
                        'data' => [
                            [
                                'employee' => '<strong>Karthick</strong>',
                                'total_production' => '1,200',
                                'incentive_rate' => '₹2.50',
                                'total_incentive' => '<span class="text-primary fw-bold">₹3,000</span>'
                            ]
                        ]
                    ]);

                case 'production-cost':
                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => 1,
                        'recordsFiltered' => 1,
                        'data' => [
                            [
                                'unit' => 'Unit II (Stitching)',
                                'process' => 'Cuff Attachment',
                                'material_cost' => '₹45,000',
                                'labor_cost' => '₹12,000',
                                'overheads' => '₹5,000',
                                'total_cost' => '<span class="text-danger fw-bold">₹62,000</span>'
                            ]
                        ]
                    ]);

                case 'alteration-report':
                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => 1,
                        'recordsFiltered' => 1,
                        'data' => [
                            [
                                'job_card_no' => '<strong>JC/2026/005</strong>',
                                'unit' => 'Unit II',
                                'total_produced' => '500',
                                'alteration_qty' => '<span class="text-danger">15</span>',
                                'alteration_pc' => '3%'
                            ]
                        ]
                    ]);

                case 'department-efficiency':
                    $stages = OperationStage::active()->orderBy('id', 'asc')->get();
                    $stageTargetsQuery = OperationStageTarget::query();
                    if ($unitId) {
                        $stageTargetsQuery->where('service_provider_id', $unitId);
                    }
                    $stageTargetsByStage = $stageTargetsQuery
                        ->select('operation_stage_id', DB::raw('SUM(target_qty) as total_target'))
                        ->groupBy('operation_stage_id')
                        ->pluck('total_target', 'operation_stage_id');

                    $wdStart = $fromDate ? Carbon::parse($fromDate) : Carbon::now()->startOfMonth();
                    $wdEnd = $toDate ? Carbon::parse($toDate) : Carbon::now()->endOfMonth();
                    if ($wdStart->gt($wdEnd)) {
                        [$wdStart, $wdEnd] = [$wdEnd, $wdStart];
                    }
                    $workingDays = 0;
                    $wdCurr = $wdStart->copy();
                    while ($wdCurr->lte($wdEnd)) {
                        if (!$wdCurr->isSunday()) {
                            $workingDays++;
                        }
                        $wdCurr->addDay();
                    }
                    $workingDays = max(1, $workingDays);

                    $rows = [];
                    $totalTarget = 0;
                    $totalCost = 0;
                    $totalTargetTotal = 0;
                    $totalPlan = 0;
                    $totalActual = 0;
                    $totalActualCost = 0;

                    foreach ($stages as $stage) {
                        $tasksQuery = Task::with(['jobCard.serviceProvider', 'assignments', 'stage'])
                            ->whereHas('stage', function ($q) use ($stage) {
                                $q->where('operation_stage_id', $stage->id);
                            });

                        if ($fromDate) {
                            $tasksQuery->where(function ($q) use ($fromDate) {
                                $q->where('issue_date', '>=', $fromDate)
                                    ->orWhere(function ($sub) use ($fromDate) {
                                        $sub->whereNull('issue_date')->whereDate('created_at', '>=', $fromDate);
                                    });
                            });
                        }
                        if ($toDate) {
                            $tasksQuery->where(function ($q) use ($toDate) {
                                $q->where('issue_date', '<=', $toDate)
                                    ->orWhere(function ($sub) use ($toDate) {
                                        $sub->whereNull('issue_date')->whereDate('created_at', '<=', $toDate);
                                    });
                            });
                        }
                        if ($unitId) {
                            $tasksQuery->whereHas('jobCard', function ($q) use ($unitId) {
                                $q->where('service_provider_id', $unitId);
                            });
                        }

                        $tasks = $tasksQuery->get();

                        $stagePlan = 0;
                        $stageActual = 0;
                        $delayedCount = 0;

                        foreach ($tasks as $task) {
                            $taskPlan = (float) ($task->issue_qty ?? 0);

                            $taskActual = 0;
                            if ($task->status === 'Completed') {
                                $taskActual = $taskPlan;
                            } elseif ($task->assignments->isNotEmpty()) {
                                $services = $task->assignments->groupBy('service_id');
                                if ($services->isNotEmpty()) {
                                    $taskActual = (float) $services->map(function ($grp) {
                                        return $grp->sum('completed_qty');
                                    })->min();
                                } else {
                                    $taskActual = (float) $task->assignments->sum('completed_qty');
                                }
                            }

                            $stagePlan += $taskPlan;
                            $stageActual += $taskActual;

                            $isDelayed = false;
                            if ($task->due_date) {
                                $dueDate = Carbon::parse($task->due_date)->startOfDay();
                                $now = Carbon::now()->startOfDay();
                                if ($task->status === 'Completed') {
                                    $completedDate = Carbon::parse($task->updated_at)->startOfDay();
                                    if ($completedDate->gt($dueDate)) {
                                        $isDelayed = true;
                                    }
                                } else {
                                    if ($now->gt($dueDate)) {
                                        $isDelayed = true;
                                    }
                                }
                            }
                            if ($isDelayed || $task->status === 'Hold') {
                                $delayedCount++;
                            }
                        }

                        $unitTargetSum = $stageTargetsByStage->get($stage->id);
                        if ($unitTargetSum !== null && (float) $unitTargetSum > 0) {
                            $targetVal = (float) $unitTargetSum;
                        } elseif ($stage->target !== null && (float) $stage->target > 0) {
                            $targetVal = (float) $stage->target;
                        } else {
                            $targetVal = null;
                        }

                        $costVal = ($stage->cost !== null && (float) $stage->cost > 0) ? (float) $stage->cost : null;
                        $hasTarget = $targetVal !== null && $targetVal > 0;

                        $targetTotal = $hasTarget ? ($targetVal * $workingDays) : 0;
                        if ($hasTarget) {
                            $totalTarget += $targetVal;
                            $totalTargetTotal += $targetTotal;
                        }
                        if ($costVal !== null) {
                            $totalCost += $costVal;
                        }
                        $totalPlan += $stagePlan;
                        $totalActual += $stageActual;

                        $stagePending = $hasTarget ? ($stageActual - $targetTotal) : ($stageActual - $stagePlan);
                        if ($hasTarget && $targetTotal > 0) {
                            $stageEfficiency = round(($stageActual / $targetTotal) * 100, 1);
                        } elseif ($stagePlan > 0) {
                            $stageEfficiency = round(($stageActual / $stagePlan) * 100, 1);
                        } else {
                            $stageEfficiency = 0;
                        }

                        $perDayRaw = $workingDays > 0 ? ($stageActual / $workingDays) : 0;
                        $perDayRounded = round($perDayRaw);

                        $actualCostVal = null;
                        $diffVal = null;
                        if ($hasTarget && $costVal !== null && $perDayRaw > 0) {
                            $actualCostVal = ($targetVal * $costVal) / $perDayRaw;
                            $diffVal = $costVal - $actualCostVal;
                            $totalActualCost += $actualCostVal;
                        }

                        $effBadgeClass = 'bg-label-danger';
                        if ($stageEfficiency >= 95)
                            $effBadgeClass = 'bg-label-success';
                        elseif ($stageEfficiency >= 75)
                            $effBadgeClass = 'bg-label-warning';

                        $tasksCount = $tasks->count();
                        if ($tasksCount === 0) {
                            $delayDetailsHtml = '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 view-dept-tasks" data-stage-id="' . $stage->id . '" data-stage-name="' . htmlspecialchars($stage->operation_stage_name) . '"><i class="ri ri-file-list-line me-1"></i> No Tasks</button>';
                        } else {
                            if ($delayedCount > 0) {
                                $delayDetailsHtml = '<button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 view-dept-tasks" data-stage-id="' . $stage->id . '" data-stage-name="' . htmlspecialchars($stage->operation_stage_name) . '" title="Click to view ' . $delayedCount . ' delayed tasks"><i class="ri ri-alarm-warning-line me-1"></i> ' . $delayedCount . ' Delayed / View (' . $tasksCount . ')</button>';
                            } else {
                                $delayDetailsHtml = '<button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 view-dept-tasks" data-stage-id="' . $stage->id . '" data-stage-name="' . htmlspecialchars($stage->operation_stage_name) . '" title="Click to view tasks & delay status"><i class="ri ri-eye-line me-1"></i> View Tasks (' . $tasksCount . ')</button>';
                            }
                        }

                        $deptHtml = '<a href="javascript:void(0)" class="fw-bold text-primary view-dept-tasks text-decoration-none" data-stage-id="' . $stage->id . '" data-stage-name="' . htmlspecialchars($stage->operation_stage_name) . '">' . htmlspecialchars($stage->operation_stage_name) . ' <i class="ri ri-external-link-line small opacity-75 ms-1"></i></a>';

                        $pendingClass = $stagePending >= 0 ? 'text-success' : 'text-danger';
                        $diffHtml = '<span class="text-muted">-</span>';
                        $lossProfitHtml = '<span class="text-muted">-</span>';
                        if ($diffVal !== null) {
                            $diffRounded = round($diffVal, 2);
                            $diffClass = $diffRounded >= 0 ? 'text-success' : 'text-danger';
                            $diffHtml = '<span class="fw-bold ' . $diffClass . '">' . number_format($diffRounded, 2) . '</span>';
                            if ($diffRounded > 0) {
                                $lossProfitHtml = '<span class="badge bg-label-success rounded-pill px-2">Profit</span>';
                            } elseif ($diffRounded < 0) {
                                $lossProfitHtml = '<span class="badge bg-label-danger rounded-pill px-2">Loss</span>';
                            }
                        }

                        $rows[] = [
                            'stage_id' => $stage->id,
                            'operation' => $deptHtml,
                            'target' => $hasTarget ? number_format($targetVal) : '<span class="text-muted">-</span>',
                            'cost' => $costVal !== null ? number_format($costVal, 2) : '<span class="text-muted">-</span>',
                            'working_days' => $hasTarget ? (string) $workingDays : '<span class="text-muted">-</span>',
                            'target_total' => $hasTarget ? number_format($targetTotal) : '<span class="text-muted">-</span>',
                            'plan' => '<span class="text-primary fw-bold">' . number_format($stagePlan) . '</span>',
                            'actual' => '<span class="text-success fw-bold">' . number_format($stageActual) . '</span>',
                            'pending' => ($hasTarget || $stageActual > 0 || $stagePlan > 0) ? '<span class="' . $pendingClass . ' fw-bold">' . number_format($stagePending) . '</span>' : '<span class="text-muted">-</span>',
                            'efficiency' => ($hasTarget || $stagePlan > 0) ? '<span class="badge ' . $effBadgeClass . ' rounded-pill px-3 py-1 fs-6">' . $stageEfficiency . '%</span>' : '<span class="text-muted">-</span>',
                            'per_day' => ($stageActual > 0) ? number_format($perDayRounded) : '<span class="text-muted">-</span>',
                            'actual_cost' => $actualCostVal !== null ? number_format($actualCostVal, 2) : '<span class="text-muted">-</span>',
                            'diff' => $diffHtml,
                            'loss_profit' => $lossProfitHtml,
                            'delay_details' => $delayDetailsHtml,
                            '_search_text' => strtolower(implode(' ', [
                                $stage->operation_stage_name,
                                $targetVal ?? '',
                                $costVal ?? '',
                                $workingDays,
                                $targetTotal,
                                $stagePlan,
                                $stageActual,
                                $stagePending,
                                $stageEfficiency . '%',
                                $perDayRounded,
                                $actualCostVal !== null ? number_format($actualCostVal, 2) : '',
                                $diffVal !== null ? number_format($diffVal, 2) : '',
                                ($diffVal !== null ? ($diffVal > 0 ? 'profit' : ($diffVal < 0 ? 'loss' : '')) : '')
                            ]))
                        ];
                    }

                    $totalRecords = count($rows);
                    if ($search !== '') {
                        $lowerSearch = strtolower($search);
                        $filteredRows = array_values(array_filter($rows, function ($r) use ($lowerSearch) {
                            return strpos($r['_search_text'], $lowerSearch) !== false;
                        }));
                    } else {
                        $filteredRows = $rows;
                    }
                    $recordsFiltered = count($filteredRows);
                    $pageData = $isExport ? $filteredRows : array_slice($filteredRows, $start, $length);

                    $overallEfficiency = ($totalTargetTotal > 0)
                        ? round(($totalActual / $totalTargetTotal) * 100, 1)
                        : (($totalPlan > 0) ? round(($totalActual / $totalPlan) * 100, 1) : 0);
                    $totalPending = $totalTargetTotal > 0 ? ($totalActual - $totalTargetTotal) : ($totalActual - $totalPlan);
                    $totalDiff = $totalCost - $totalActualCost;
                    $totalLossProfit = $totalDiff > 0 ? 'Profit' : ($totalDiff < 0 ? 'Loss' : '-');

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'meta' => [
                            'total_target' => number_format($totalTarget) . ' Pcs',
                            'total_cost' => number_format($totalCost, 2),
                            'working_days' => $workingDays,
                            'total_target_total' => number_format($totalTargetTotal) . ' Pcs',
                            'total_plan' => number_format($totalPlan) . ' Pcs',
                            'total_actual' => number_format($totalActual) . ' Pcs',
                            'total_pending' => number_format($totalPending) . ' Pcs',
                            'overall_efficiency' => $overallEfficiency . '%',
                            'efficiency_val' => $overallEfficiency,
                            'total_actual_cost' => number_format($totalActualCost, 2),
                            'total_diff' => number_format($totalDiff, 2),
                            'total_loss_profit' => $totalLossProfit,
                        ],
                        'totals' => [
                            'target' => ($totalTarget > 0) ? number_format($totalTarget) . ' Pcs' : '-',
                            'plan' => number_format($totalPlan) . ' Pcs',
                            'actual' => number_format($totalActual) . ' Pcs',
                            'pending' => number_format($totalPending) . ' Pcs',
                            'efficiency' => $overallEfficiency . '%'
                        ]
                    ]);

                case 'department-tasks':
                    $stageId = intval($request->stage_id ?? 0);
                    $stage = OperationStage::find($stageId);
                    if (!$stage) {
                        return response()->json(['success' => false, 'message' => 'Operation stage not found'], 404);
                    }

                    $tasksQuery = Task::with(['jobCard.serviceProvider', 'assignments', 'stage'])
                        ->whereHas('stage', function ($q) use ($stageId) {
                            $q->where('operation_stage_id', $stageId);
                        });

                    if ($fromDate) {
                        $tasksQuery->where(function ($q) use ($fromDate) {
                            $q->where('issue_date', '>=', $fromDate)
                                ->orWhere(function ($sub) use ($fromDate) {
                                    $sub->whereNull('issue_date')->whereDate('created_at', '>=', $fromDate);
                                });
                        });
                    }
                    if ($toDate) {
                        $tasksQuery->where(function ($q) use ($toDate) {
                            $q->where('issue_date', '<=', $toDate)
                                ->orWhere(function ($sub) use ($toDate) {
                                    $sub->whereNull('issue_date')->whereDate('created_at', '<=', $toDate);
                                });
                        });
                    }
                    if ($unitId) {
                        $tasksQuery->whereHas('jobCard', function ($q) use ($unitId) {
                            $q->where('service_provider_id', $unitId);
                        });
                    }

                    $tasks = $tasksQuery->orderBy('id', 'desc')->get();

                    $tasksData = [];
                    $totalPlan = 0;
                    $totalActual = 0;

                    foreach ($tasks as $task) {
                        $taskPlan = (float) ($task->issue_qty ?? 0);

                        $taskActual = 0;
                        if ($task->status === 'Completed') {
                            $taskActual = $taskPlan;
                        } elseif ($task->assignments->isNotEmpty()) {
                            $services = $task->assignments->groupBy('service_id');
                            if ($services->isNotEmpty()) {
                                $taskActual = (float) $services->map(function ($grp) {
                                    return $grp->sum('completed_qty');
                                })->min();
                            } else {
                                $taskActual = (float) $task->assignments->sum('completed_qty');
                            }
                        }

                        $efficiency = ($taskPlan > 0) ? round(($taskActual / $taskPlan) * 100, 1) : 0;
                        $totalPlan += $taskPlan;
                        $totalActual += $taskActual;

                        $delayReason = '-';
                        $delayBadge = 'secondary';

                        if (!empty($task->remarks)) {
                            $delayReason = $task->remarks;
                            $delayBadge = 'info';
                        } elseif ($task->jobCard && !empty($task->jobCard->remarks)) {
                            $delayReason = $task->jobCard->remarks;
                            $delayBadge = 'info';
                        } elseif ($task->status === 'Hold') {
                            $delayReason = 'On Hold';
                            $delayBadge = 'warning';
                        } elseif ($task->due_date) {
                            $dueDate = Carbon::parse($task->due_date)->startOfDay();
                            $now = Carbon::now()->startOfDay();
                            if ($task->status === 'Completed') {
                                $completedDate = Carbon::parse($task->updated_at)->startOfDay();
                                if ($completedDate->gt($dueDate)) {
                                    $diff = $completedDate->diffInDays($dueDate);
                                    $delayReason = "Delayed by {$diff} day" . ($diff > 1 ? 's' : '');
                                    $delayBadge = 'danger';
                                } else {
                                    $delayReason = "Completed on time";
                                    $delayBadge = 'success';
                                }
                            } else {
                                if ($now->gt($dueDate)) {
                                    $diff = $now->diffInDays($dueDate);
                                    $delayReason = "Overdue by {$diff} day" . ($diff > 1 ? 's' : '');
                                    $delayBadge = 'danger';
                                } else {
                                    $delayReason = "On Track";
                                    $delayBadge = 'primary';
                                }
                            }
                        } elseif ($task->status === 'Completed') {
                            $delayReason = 'Completed';
                            $delayBadge = 'success';
                        }

                        $statusBadge = 'secondary';
                        if ($task->status === 'Completed')
                            $statusBadge = 'success';
                        elseif ($task->status === 'In Progress')
                            $statusBadge = 'primary';
                        elseif ($task->status === 'Hold')
                            $statusBadge = 'warning';
                        elseif ($task->status === 'Planned')
                            $statusBadge = 'info';

                        $jcNo = $task->job_card_no ?? ($task->jobCard->job_card_no ?? 'N/A');
                        $unitName = $task->jobCard && $task->jobCard->serviceProvider ? $task->jobCard->serviceProvider->name : 'N/A';
                        $taskNo = $task->task_no ?? 'N/A';
                        $issueDateFormatted = $task->issue_date ? Carbon::parse($task->issue_date)->format('d-m-Y') : '-';
                        $dueDateFormatted = $task->due_date ? Carbon::parse($task->due_date)->format('d-m-Y') : '-';

                        $tasksData[] = [
                            'id' => $task->id,
                            'task_no' => $taskNo,
                            'job_card_no' => $jcNo,
                            'unit' => $unitName,
                            'issue_date' => $issueDateFormatted,
                            'due_date' => $dueDateFormatted,
                            'plan' => number_format($taskPlan) . ' Pcs',
                            'actual' => number_format($taskActual) . ' Pcs',
                            'efficiency' => $efficiency . '%',
                            'status' => $task->status ?: 'Planned',
                            'status_badge' => $statusBadge,
                            'delay_reason' => $delayReason,
                            'delay_badge' => $delayBadge,
                            'view_url' => url('task_management/view_details/' . $task->id),
                            '_search_text' => strtolower(implode(' ', [
                                $taskNo,
                                $jcNo,
                                $unitName,
                                $issueDateFormatted,
                                $dueDateFormatted,
                                ($task->status ?: 'Planned'),
                                $delayReason,
                                $taskPlan,
                                number_format($taskPlan),
                                $taskActual,
                                number_format($taskActual),
                                $efficiency,
                                $efficiency . '%'
                            ]))
                        ];
                    }

                    $totalRecords = count($tasksData);
                    if ($search !== '') {
                        $lowerSearch = strtolower($search);
                        $filteredRows = array_values(array_filter($tasksData, function ($r) use ($lowerSearch) {
                            return strpos($r['_search_text'], $lowerSearch) !== false;
                        }));
                    } else {
                        $filteredRows = $tasksData;
                    }
                    $recordsFiltered = count($filteredRows);

                    $isExport = ($request->get('export') == 1) || ($request->get('all') == 1) || ($length < 0);
                    if ($isExport) {
                        $pageData = $filteredRows;
                    } else {
                        $pageData = array_slice($filteredRows, $start, $length);
                    }

                    $deptEfficiency = ($totalPlan > 0) ? round(($totalActual / $totalPlan) * 100, 1) : 0;

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'success' => true,
                        'stage_name' => $stage->operation_stage_name,
                        'stage_target' => $stage->target !== null ? number_format($stage->target) . ' Pcs' : '-',
                        'summary' => [
                            'total_tasks' => $totalRecords,
                            'total_plan' => number_format($totalPlan) . ' Pcs',
                            'total_actual' => number_format($totalActual) . ' Pcs',
                            'efficiency' => $deptEfficiency . '%'
                        ],
                        'tasks' => $filteredRows
                    ]);

                case 'casino-cutting-wip':
                    $cuttingQuery = JobCardEntry::with([
                        'brand',
                        'season',
                        'serviceProvider',
                        'issueItems',
                        'purchaseOrder.items.style',
                        'item.style',
                        'fabricDetails',
                        'fabricType',
                        'tasks.assignments.service',
                        'operations.operationStage'
                    ]);

                    if ($unitId) {
                        $cuttingQuery->where('service_provider_id', $unitId);
                    }
                    if ($brandId) {
                        $cuttingQuery->where('brand_id', $brandId);
                    }
                    if ($request->filled('jc_status')) {
                        $cuttingQuery->where('status', $request->jc_status);
                    }
                    if ($fromDate) {
                        $cuttingQuery->where('job_card_date', '>=', $fromDate);
                    }
                    if ($toDate) {
                        $cuttingQuery->where('job_card_date', '<=', $toDate);
                    }

                    $jobCards = $cuttingQuery->orderBy('id', 'desc')->get();
                    $rows = [];

                    $fabricArtNos = [];
                    foreach ($jobCards as $jc) {
                        if ((!$jc->purchaseOrder || $jc->purchaseOrder->items->isEmpty()) && (!$jc->item || !$jc->item->style)) {
                            foreach ($jc->fabricDetails as $fd) {
                                if ($fd->art_no) {
                                    $fabricArtNos[] = trim($fd->art_no);
                                }
                            }
                        }
                    }
                    $artStyleMap = [];
                    if (!empty($fabricArtNos)) {
                        $stockItems = StockEntryItem::with('style')
                            ->whereIn('art_no', array_unique($fabricArtNos))
                            ->whereNotNull('style_id')
                            ->get();
                        foreach ($stockItems as $si) {
                            if ($si->style) {
                                $artStyleMap[trim($si->art_no)] = $si->style;
                            }
                        }
                    }

                    $styleBrandConsumptions = DB::table('style_brand_consumptions')
                        ->get()
                        ->groupBy(function ($item) {
                            return $item->style_id . '_' . $item->brand_id;
                        });

                    foreach ($jobCards as $jc) {
                        $jcNo = $jc->job_card_no ?? 'N/A';
                        $issueDateStr = $jc->job_card_date ? date('d-M-Y', strtotime($jc->job_card_date)) : '-';
                        $deliveryDateStr = $jc->delivery_date ? date('d-M-Y', strtotime($jc->delivery_date)) : '-';
                        $cuttingOp = $jc->operations->first(function ($op) {
                            return $op->operationStage && stripos($op->operationStage->operation_stage_name, 'cut') !== false;
                        });
                        $inwardDateStr = ($cuttingOp && $cuttingOp->inward_date) ? date('d-M-Y', strtotime($cuttingOp->inward_date)) : '-';
                        $outwardDateStr = ($cuttingOp && $cuttingOp->outward_date) ? date('d-M-Y', strtotime($cuttingOp->outward_date)) : '-';
                        $ageDays = ($jc->no_of_days !== null && $jc->no_of_days !== '') ? intval($jc->no_of_days) : ($jc->job_card_date ? Carbon::parse($jc->job_card_date)->diffInDays(Carbon::now()) : 0);
                        $brandName = $jc->brand->brand_name ?? 'N/A';
                        $seasonName = $jc->season->name ?? '-';
                        $patternNames = [];
                        $resolvedStyles = [];

                        if ($jc->purchaseOrder && $jc->purchaseOrder->items->isNotEmpty()) {
                            foreach ($jc->purchaseOrder->items as $poItem) {
                                if ($poItem->style) {
                                    $patternNames[] = $poItem->style->style_name;
                                    $resolvedStyles[] = $poItem->style;
                                }
                            }
                        }

                        if (empty($patternNames) && $jc->item && $jc->item->style) {
                            $patternNames[] = $jc->item->style->style_name;
                            $resolvedStyles[] = $jc->item->style;
                        }

                        if (empty($patternNames) && $jc->fabricDetails->isNotEmpty()) {
                            foreach ($jc->fabricDetails as $fd) {
                                $art = trim($fd->art_no ?? '');
                                if (isset($artStyleMap[$art])) {
                                    $patternNames[] = $artStyleMap[$art]->style_name;
                                    $resolvedStyles[] = $artStyleMap[$art];
                                }
                            }
                        }

                        $patternNames = array_unique(array_filter($patternNames));
                        $patternDisplay = !empty($patternNames) ? implode(', ', $patternNames) : '-';
                        $fabricDisplay = ($jc->fabricType && $jc->fabricType->fabric_type) ? htmlspecialchars($jc->fabricType->fabric_type) : '-';
                        $issueMts = floatval($jc->issueItems->sum('qty_issue'));
                        $jcBrandId = $jc->brand_id;
                        $styleAvgCons = 0;
                        if (!empty($resolvedStyles)) {
                            // 1. Check brand-specific consumption first from style_brand_consumptions
                            if ($jcBrandId) {
                                foreach ($resolvedStyles as $st) {
                                    $brandKey = $st->id . '_' . $jcBrandId;
                                    if (isset($styleBrandConsumptions[$brandKey])) {
                                        $bConsVal = floatval($styleBrandConsumptions[$brandKey]->first()->average_consumption ?? 0);
                                        if ($bConsVal > 0) {
                                            $styleAvgCons = $bConsVal;
                                            break;
                                        }
                                    }
                                }
                            }
                            // 2. Fallback to style default average_consumption if brand-specific consumption not configured
                            if ($styleAvgCons <= 0) {
                                foreach ($resolvedStyles as $st) {
                                    if (floatval($st->average_consumption ?? 0) > 0) {
                                        $styleAvgCons = floatval($st->average_consumption);
                                        break;
                                    }
                                }
                            }
                        }
                        $estQty = ($styleAvgCons > 0) ? round($issueMts / $styleAvgCons) : 0;
                        $cutQty = floatval($jc->issueItems->sum('produced_qty'));
                        $bundledQty = 0;
                        if ($jc->tasks->isNotEmpty()) {
                            foreach ($jc->tasks as $t) {
                                if ($t->assignments->isNotEmpty()) {
                                    foreach ($t->assignments as $asgn) {
                                        if ($asgn->service && stripos($asgn->service->service_name, 'bundle') !== false) {
                                            $bundledQty += floatval($asgn->issue_qty ?? 0);
                                        }
                                    }
                                }
                            }
                        }

                        $baseCutOrEst = ($cutQty > 0) ? $cutQty : $estQty;
                        $balanceBundle = max(0, $baseCutOrEst - $bundledQty);
                        $fullQty = floatval($jc->total_qty_fs ?? $jc->fs_qty ?? 0);
                        $halfQty = floatval($jc->total_qty_hs ?? $jc->hs_qty ?? 0);
                        $unitAssigned = $jc->serviceProvider->name ?? 'Not Assigned';
                        $rawStatus = trim($jc->status ?: 'Waiting');
                        $statusClass = 'secondary';
                        if (stripos($rawStatus, 'complete') !== false) {
                            $statusClass = 'success';
                        } elseif (stripos($rawStatus, 'progress') !== false || stripos($rawStatus, 'running') !== false) {
                            $statusClass = 'primary';
                        } elseif (stripos($rawStatus, 'pending') !== false || stripos($rawStatus, 'hold') !== false) {
                            $statusClass = 'warning';
                        } elseif (stripos($rawStatus, 'overdue') !== false) {
                            $statusClass = 'danger';
                        }
                        $statusBadge = '<span class="badge bg-label-' . $statusClass . ' rounded-pill px-2 py-1">' . htmlspecialchars($rawStatus) . '</span>';

                        $priorityText = 'Normal';
                        $priorityBadge = '<span class="badge bg-label-secondary rounded-pill px-2 py-1">Normal</span>';

                        $isJcCompleted = stripos($rawStatus, 'complete') !== false;
                        if ($isJcCompleted) {
                            $priorityText = 'Completed';
                            $priorityBadge = '<span class="text-success fw-bold"><i class="ri ri-check-line me-1"></i>Completed</span>';
                        } elseif ($jc->delivery_date) {
                            $today = Carbon::now()->startOfDay();
                            $delDate = Carbon::parse($jc->delivery_date)->startOfDay();
                            if ($today->gt($delDate)) {
                                $priorityText = 'Critical';
                                $priorityBadge = '<span class="badge bg-label-danger rounded-pill px-2 py-1"><i class="ri ri-record-circle-fill text-danger me-1"></i>Critical</span>';
                            } elseif ($today->diffInDays($delDate, false) <= 2) {
                                $priorityText = 'High';
                                $priorityBadge = '<span class="badge bg-label-warning rounded-pill px-2 py-1">High</span>';
                            }
                        }

                        $remarksText = $jc->remarks ?: '-';

                        $rows[] = [
                            'job_card_no' => '<strong>' . htmlspecialchars($jcNo) . '</strong>',
                            'issue_date' => $issueDateStr,
                            'delivery_date' => $deliveryDateStr,
                            'inward_date' => $inwardDateStr,
                            'outward_date' => $outwardDateStr,
                            'age_days' => $ageDays,
                            'brand' => htmlspecialchars($brandName),
                            'season' => htmlspecialchars($seasonName),
                            'pattern' => htmlspecialchars($patternDisplay),
                            'fabric' => $fabricDisplay,
                            'issue_mts' => number_format($issueMts),
                            'estimate_qty' => number_format($estQty),
                            'cut_qty' => number_format($cutQty),
                            'bundle' => number_format($bundledQty),
                            'balance_bundle' => number_format($balanceBundle),
                            'full_sleeve' => number_format($fullQty),
                            'half_sleeve' => number_format($halfQty),
                            'unit_assigned' => htmlspecialchars($unitAssigned),
                            'status' => $statusBadge,
                            'priority' => $priorityBadge,
                            'remarks' => htmlspecialchars($remarksText),
                            '_raw_issue_mts' => $issueMts,
                            '_raw_est_qty' => $estQty,
                            '_raw_cut_qty' => $cutQty,
                            '_search_text' => strtolower(implode(' ', [
                                $jcNo,
                                $issueDateStr,
                                $deliveryDateStr,
                                $inwardDateStr,
                                $outwardDateStr,
                                $ageDays,
                                $brandName,
                                $seasonName,
                                $patternDisplay,
                                $fabricDisplay,
                                $issueMts,
                                number_format($issueMts),
                                $estQty,
                                number_format($estQty),
                                $cutQty,
                                number_format($cutQty),
                                $bundledQty,
                                number_format($bundledQty),
                                $balanceBundle,
                                number_format($balanceBundle),
                                $fullQty,
                                number_format($fullQty),
                                $halfQty,
                                number_format($halfQty),
                                $unitAssigned,
                                $rawStatus,
                                $priorityText,
                                $remarksText
                            ]))
                        ];
                    }

                    $totalRecords = count($rows);
                    if ($search !== '') {
                        $lowerSearch = strtolower($search);
                        $filteredRows = array_values(array_filter($rows, function ($r) use ($lowerSearch) {
                            return strpos($r['_search_text'], $lowerSearch) !== false;
                        }));
                    } else {
                        $filteredRows = $rows;
                    }
                    $recordsFiltered = count($filteredRows);

                    $isExport = ($request->get('export') == 1) || ($request->get('all') == 1) || ($length < 0);
                    if ($isExport) {
                        $pageData = $filteredRows;
                    } else {
                        $pageData = array_slice($filteredRows, $start, $length);
                    }

                    $totIssueMts = 0;
                    $totEstQty = 0;
                    $totCutQty = 0;
                    $totBundle = 0;
                    $totBalanceBundle = 0;
                    $totFull = 0;
                    $totHalf = 0;

                    foreach ($filteredRows as $fr) {
                        $totIssueMts += floatval($fr['_raw_issue_mts'] ?? 0);
                        $totEstQty += floatval($fr['_raw_est_qty'] ?? 0);
                        $totCutQty += floatval($fr['_raw_cut_qty'] ?? 0);
                        $totBundle += floatval($fr['_raw_bundle'] ?? 0);
                        $totBalanceBundle += floatval($fr['_raw_balance_bundle'] ?? 0);
                        $totFull += floatval($fr['_raw_full'] ?? 0);
                        $totHalf += floatval($fr['_raw_half'] ?? 0);
                    }

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'totals' => [
                            'issue_mts' => number_format($totIssueMts),
                            'estimate_qty' => number_format($totEstQty),
                            'cut_qty' => number_format($totCutQty),
                            'bundle' => number_format($totBundle),
                            'balance_bundle' => number_format($totBalanceBundle),
                            'full_sleeve' => number_format($totFull),
                            'half_sleeve' => number_format($totHalf),
                        ]
                    ]);

                case 'employee-efficiency':
                    $empEffQuery = DB::table('task_assign_employees as tae')
                        ->join('users as u', function ($join) {
                            $join->on('tae.issued_to', '=', 'u.id')
                                ->whereNull('u.deleted_at');
                        })
                        ->leftJoin('tasks as t', function ($join) {
                            $join->on('tae.task_id', '=', 't.id')
                                ->whereNull('t.deleted_at');
                        })
                        ->leftJoin('job_card_entries as jc', function ($join) {
                            $join->on('t.job_card_entry_id', '=', 'jc.id')
                                ->whereNull('jc.deleted_at');
                        })
                        ->leftJoin('process_schedules as ps', 't.stage_id', '=', 'ps.id')
                        ->leftJoin('operation_stages as os', function ($join) {
                            $join->on('ps.operation_stage_id', '=', 'os.id')
                                ->whereNull('os.deleted_at');
                        })
                        ->whereNull('tae.deleted_at')
                        ->whereNotNull('tae.issued_to');

                    if ($fromDate) {
                        $empEffQuery->where(function ($q) use ($fromDate) {
                            $q->where('tae.issue_date', '>=', $fromDate)
                                ->orWhere(function ($sub) use ($fromDate) {
                                    $sub->whereNull('tae.issue_date')->whereDate('tae.created_at', '>=', $fromDate);
                                });
                        });
                    }
                    if ($toDate) {
                        $empEffQuery->where(function ($q) use ($toDate) {
                            $q->where('tae.issue_date', '<=', $toDate)
                                ->orWhere(function ($sub) use ($toDate) {
                                    $sub->whereNull('tae.issue_date')->whereDate('tae.created_at', '<=', $toDate);
                                });
                        });
                    }
                    if ($unitId) {
                        $empEffQuery->where(function ($q) use ($unitId) {
                            $q->where('jc.service_provider_id', $unitId)
                                ->orWhere('u.service_provider_id', $unitId);
                        });
                    }

                    $groupedRows = $empEffQuery
                        ->groupBy('u.id', 'u.emp_id', 'u.name', 'u.operation_stage_id')
                        ->select(
                            'u.id as user_id',
                            'u.emp_id as user_emp_id',
                            'u.name as user_name',
                            'u.operation_stage_id',
                            DB::raw('SUM(COALESCE(tae.total_hrs, 0)) as total_hours'),
                            DB::raw('SUM(COALESCE(tae.issue_qty, 0)) as target_qty'),
                            DB::raw("SUM(CASE WHEN COALESCE(tae.completed_qty, 0) > 0 THEN tae.completed_qty WHEN tae.status = 'Completed' THEN COALESCE(tae.issue_qty, 0) ELSE 0 END) as completed_qty"),
                            DB::raw("GROUP_CONCAT(DISTINCT NULLIF(TRIM(tae.remarks), '') SEPARATOR ', ') as remarks_str"),
                            DB::raw("GROUP_CONCAT(DISTINCT os.operation_stage_name SEPARATOR ', ') as fallback_stages")
                        )
                        ->get();

                    $stageNameMap = OperationStage::pluck('operation_stage_name', 'id')->toArray();

                    $rows = [];
                    $summaryTotalHours = 0;
                    $summaryTotalTarget = 0;
                    $summaryTotalCompleted = 0;

                    foreach ($groupedRows as $grp) {
                        $totalHours = (float) $grp->total_hours;
                        $targetQty = (float) $grp->target_qty;
                        $completedQty = (float) $grp->completed_qty;
                        $pendingQty = max(0, $targetQty - $completedQty);
                        $efficiency = ($targetQty > 0) ? round(($completedQty / $targetQty) * 100, 1) : 0;

                        $summaryTotalHours += $totalHours;
                        $summaryTotalTarget += $targetQty;
                        $summaryTotalCompleted += $completedQty;

                        $remarksStr = !empty($grp->remarks_str) ? $grp->remarks_str : '-';

                        $designation = '-';
                        if (!empty($grp->operation_stage_id)) {
                            $stageIds = is_string($grp->operation_stage_id) ? json_decode($grp->operation_stage_id, true) : $grp->operation_stage_id;
                            if (is_numeric($stageIds)) {
                                $stageIds = [(int) $stageIds];
                            }
                            if (is_array($stageIds) && !empty($stageIds)) {
                                $names = array_values(array_filter(array_map(function ($sid) use ($stageNameMap) {
                                    return $stageNameMap[$sid] ?? null;
                                }, $stageIds)));
                                if (!empty($names)) {
                                    $designation = implode(', ', $names);
                                }
                            }
                        }
                        if ($designation === '-' && !empty($grp->fallback_stages)) {
                            $designation = $grp->fallback_stages;
                        }

                        $effBadge = 'bg-label-danger';
                        if ($efficiency >= 95) {
                            $effBadge = 'bg-label-success';
                        } elseif ($efficiency >= 75) {
                            $effBadge = 'bg-label-warning';
                        }

                        $empCode = $grp->user_emp_id ?: 'EMP' . $grp->user_id;

                        $empNameHtml = '<a href="javascript:void(0)" class="fw-bold text-primary view-emp-tasks text-decoration-none" data-emp-id="' . $grp->user_id . '" data-emp-name="' . htmlspecialchars($grp->user_name) . '" data-emp-code="' . htmlspecialchars($empCode) . '" data-designation="' . htmlspecialchars($designation) . '" title="Click to view task-wise breakdown">' . htmlspecialchars($grp->user_name) . ' <i class="ri ri-external-link-line small opacity-75 ms-1"></i></a>';

                        $targetQtyHtml = '<a href="javascript:void(0)" class="fw-bold text-primary view-emp-jobs text-decoration-none" data-emp-id="' . $grp->user_id . '" data-emp-name="' . htmlspecialchars($grp->user_name) . '" data-emp-code="' . htmlspecialchars($empCode) . '" data-designation="' . htmlspecialchars($designation) . '" title="Click to view job card summary">' . number_format($targetQty) . ' Pcs <i class="ri ri-file-list-line small opacity-75 ms-1"></i></a>';

                        $hoursFormatted = fmod($totalHours, 1) !== 0.0 ? number_format($totalHours, 1) : number_format($totalHours, 0);

                        $rows[] = [
                            'emp_id_raw' => $empCode,
                            'emp_id' => '<span class="badge bg-label-secondary font-monospace">' . htmlspecialchars($empCode) . '</span>',
                            'employee_name' => $empNameHtml,
                            'designation' => htmlspecialchars($designation),
                            'hours_working' => '<span class="fw-bold">' . $hoursFormatted . '</span>',
                            'target_qty' => $targetQtyHtml,
                            'completed' => '<span class="text-success fw-bold">' . number_format($completedQty) . ' Pcs</span>',
                            'pending' => '<span class="text-danger fw-semibold">' . number_format($pendingQty) . ' Pcs</span>',
                            'efficiency' => '<span class="badge ' . $effBadge . ' rounded-pill px-3 py-1 fs-6">' . $efficiency . '%</span>',
                            'remark' => htmlspecialchars($remarksStr),
                            '_search_text' => strtolower(implode(' ', [
                                $empCode,
                                $grp->user_name,
                                $designation,
                                $remarksStr,
                                $totalHours,
                                $hoursFormatted,
                                $targetQty,
                                number_format($targetQty),
                                $completedQty,
                                number_format($completedQty),
                                $pendingQty,
                                number_format($pendingQty),
                                $efficiency,
                                $efficiency . '%'
                            ]))
                        ];
                    }

                    $totalRecords = count($rows);
                    if ($search !== '') {
                        $lowerSearch = strtolower($search);
                        $filteredRows = array_values(array_filter($rows, function ($r) use ($lowerSearch) {
                            return strpos($r['_search_text'], $lowerSearch) !== false;
                        }));
                    } else {
                        $filteredRows = $rows;
                    }
                    $recordsFiltered = count($filteredRows);
                    $pageData = $isExport ? $filteredRows : array_slice($filteredRows, $start, $length);

                    $overallEfficiency = ($summaryTotalTarget > 0) ? round(($summaryTotalCompleted / $summaryTotalTarget) * 100, 1) : 0;
                    $summaryTotalPending = max(0, $summaryTotalTarget - $summaryTotalCompleted);

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'meta' => [
                            'total_employees' => $totalRecords,
                            'total_hours' => (fmod($summaryTotalHours, 1) !== 0.0 ? number_format($summaryTotalHours, 1) : number_format($summaryTotalHours, 0)) . ' Hrs',
                            'total_target' => number_format($summaryTotalTarget) . ' Pcs',
                            'total_completed' => number_format($summaryTotalCompleted) . ' Pcs',
                            'total_pending' => number_format($summaryTotalPending) . ' Pcs',
                            'overall_efficiency' => $overallEfficiency . '%',
                            'efficiency_val' => $overallEfficiency
                        ],
                        'totals' => [
                            'hours' => (fmod($summaryTotalHours, 1) !== 0.0 ? number_format($summaryTotalHours, 1) : number_format($summaryTotalHours, 0)),
                            'target' => number_format($summaryTotalTarget) . ' Pcs',
                            'completed' => number_format($summaryTotalCompleted) . ' Pcs',
                            'pending' => number_format($summaryTotalPending) . ' Pcs',
                            'efficiency' => $overallEfficiency . '%'
                        ]
                    ]);

                case 'employee-tasks':
                    $empId = intval($request->emp_id ?? 0);
                    $empUser = \App\Models\User::find($empId);
                    if (!$empUser) {
                        return response()->json(['success' => false, 'message' => 'Employee not found'], 404);
                    }

                    $taskQuery = TaskAssignEmployee::with([
                        'employee',
                        'service',
                        'task.jobCard.serviceProvider',
                        'task.stage.operationStage',
                        'task.operationStage'
                    ])->where('issued_to', $empId);

                    if ($fromDate) {
                        $taskQuery->where(function ($q) use ($fromDate) {
                            $q->where('issue_date', '>=', $fromDate)
                                ->orWhere(function ($sub) use ($fromDate) {
                                    $sub->whereNull('issue_date')->whereDate('created_at', '>=', $fromDate);
                                });
                        });
                    }
                    if ($toDate) {
                        $taskQuery->where(function ($q) use ($toDate) {
                            $q->where('issue_date', '<=', $toDate)
                                ->orWhere(function ($sub) use ($toDate) {
                                    $sub->whereNull('issue_date')->whereDate('created_at', '<=', $toDate);
                                });
                        });
                    }
                    if ($unitId) {
                        $taskQuery->whereHas('task.jobCard', function ($jcQ) use ($unitId) {
                            $jcQ->where('service_provider_id', $unitId);
                        });
                    }

                    $assignments = $taskQuery->orderBy('id', 'desc')->get();

                    $taskRows = [];
                    $totalEmpHours = 0;
                    $totalEmpTarget = 0;
                    $totalEmpCompleted = 0;

                    foreach ($assignments as $a) {
                        $tHours = (float) ($a->total_hrs ?? 0);
                        $tTarget = (float) ($a->issue_qty ?? 0);
                        $tCompleted = (float) ($a->completed_qty > 0 ? $a->completed_qty : ($a->status === 'Completed' ? $a->issue_qty : 0));
                        $tPending = max(0, $tTarget - $tCompleted);
                        $tEfficiency = ($tTarget > 0) ? round(($tCompleted / $tTarget) * 100, 1) : 0;

                        $totalEmpHours += $tHours;
                        $totalEmpTarget += $tTarget;
                        $totalEmpCompleted += $tCompleted;

                        $taskNo = $a->task ? $a->task->task_no : 'N/A';
                        $jcNo = $a->task ? ($a->task->job_card_no ?? ($a->task->jobCard ? $a->task->jobCard->job_card_no : 'N/A')) : 'N/A';
                        $serviceName = $a->service ? $a->service->service_name : '-';

                        $stageName = '-';
                        if ($a->task && $a->task->stage && $a->task->stage->operationStage) {
                            $stageName = $a->task->stage->operationStage->operation_stage_name;
                        } elseif ($a->task && $a->task->operationStage) {
                            $stageName = $a->task->operationStage->operation_stage_name;
                        }

                        $statusVal = $a->status ?: ($a->task ? $a->task->status : 'Planned');
                        $statusBadge = 'secondary';
                        if ($statusVal === 'Completed')
                            $statusBadge = 'success';
                        elseif ($statusVal === 'In Progress')
                            $statusBadge = 'primary';
                        elseif ($statusVal === 'Hold')
                            $statusBadge = 'warning';
                        elseif ($statusVal === 'Open')
                            $statusBadge = 'info';

                        $effBadge = 'bg-label-danger';
                        if ($tEfficiency >= 95)
                            $effBadge = 'bg-label-success';
                        elseif ($tEfficiency >= 75)
                            $effBadge = 'bg-label-warning';

                        $remark = $a->remarks ?: ($a->task && $a->task->remarks ? $a->task->remarks : '-');

                        $taskRows[] = [
                            'task_no' => '<strong>' . htmlspecialchars($taskNo) . '</strong>',
                            'job_card_no' => htmlspecialchars($jcNo),
                            'service' => '<span class="badge bg-label-primary">' . htmlspecialchars($serviceName) . '</span>',
                            'stage' => htmlspecialchars($stageName),
                            'hours_worked' => (fmod($tHours, 1) !== 0.0 ? number_format($tHours, 1) : number_format($tHours, 0)),
                            'target_qty' => number_format($tTarget) . ' Pcs',
                            'completed_qty' => '<span class="text-success fw-bold">' . number_format($tCompleted) . ' Pcs</span>',
                            'pending_qty' => '<span class="text-danger">' . number_format($tPending) . ' Pcs</span>',
                            'efficiency' => '<span class="badge ' . $effBadge . ' rounded-pill">' . $tEfficiency . '%</span>',
                            'status' => '<span class="badge bg-label-' . $statusBadge . ' rounded-pill">' . htmlspecialchars($statusVal) . '</span>',
                            'remarks' => htmlspecialchars($remark),
                            '_search_text' => strtolower(implode(' ', [
                                $taskNo,
                                $jcNo,
                                $serviceName,
                                $stageName,
                                $statusVal,
                                $remark,
                                $tHours,
                                (fmod($tHours, 1) !== 0.0 ? number_format($tHours, 1) : number_format($tHours, 0)),
                                $tTarget,
                                number_format($tTarget),
                                $tCompleted,
                                number_format($tCompleted),
                                $tPending,
                                number_format($tPending),
                                $tEfficiency,
                                $tEfficiency . '%'
                            ]))
                        ];
                    }

                    $totalRecords = count($taskRows);
                    if ($search !== '') {
                        $lowerSearch = strtolower($search);
                        $filteredRows = array_values(array_filter($taskRows, function ($r) use ($lowerSearch) {
                            return strpos($r['_search_text'], $lowerSearch) !== false;
                        }));
                    } else {
                        $filteredRows = $taskRows;
                    }
                    $recordsFiltered = count($filteredRows);
                    $pageData = $isExport ? $filteredRows : array_slice($filteredRows, $start, $length);

                    $overallEmpEff = ($totalEmpTarget > 0) ? round(($totalEmpCompleted / $totalEmpTarget) * 100, 1) : 0;
                    $designation = $empUser->operation_stages_names ?: '-';
                    if ($designation === '-') {
                        $stageNames = $assignments->map(function ($a) {
                            if ($a->task && $a->task->stage && $a->task->stage->operationStage) {
                                return $a->task->stage->operationStage->operation_stage_name;
                            } elseif ($a->task && $a->task->operationStage) {
                                return $a->task->operationStage->operation_stage_name;
                            }
                            return null;
                        })->filter()->unique()->values();
                        if ($stageNames->isNotEmpty()) {
                            $designation = $stageNames->implode(', ');
                        }
                    }

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'success' => true,
                        'employee' => [
                            'id' => $empUser->id,
                            'name' => $empUser->name,
                            'emp_id' => $empUser->emp_id ?: 'EMP' . $empUser->id,
                            'designation' => $designation,
                        ],
                        'summary' => [
                            'total_tasks' => $totalRecords,
                            'total_hours' => (fmod($totalEmpHours, 1) !== 0.0 ? number_format($totalEmpHours, 1) : number_format($totalEmpHours, 0)) . ' Hrs',
                            'total_target' => number_format($totalEmpTarget) . ' Pcs',
                            'total_completed' => number_format($totalEmpCompleted) . ' Pcs',
                            'total_pending' => number_format(max(0, $totalEmpTarget - $totalEmpCompleted)) . ' Pcs',
                            'efficiency' => $overallEmpEff . '%'
                        ]
                    ]);

                case 'employee-jobs':
                    $empId = intval($request->emp_id ?? 0);
                    $empUser = \App\Models\User::find($empId);
                    if (!$empUser) {
                        return response()->json(['success' => false, 'message' => 'Employee not found'], 404);
                    }

                    $jobQuery = TaskAssignEmployee::with([
                        'employee',
                        'service',
                        'task.jobCard.serviceProvider',
                        'task.stage.operationStage',
                        'task.operationStage'
                    ])->where('issued_to', $empId);

                    if ($fromDate) {
                        $jobQuery->where(function ($q) use ($fromDate) {
                            $q->where('issue_date', '>=', $fromDate)
                                ->orWhere(function ($sub) use ($fromDate) {
                                    $sub->whereNull('issue_date')->whereDate('created_at', '>=', $fromDate);
                                });
                        });
                    }
                    if ($toDate) {
                        $jobQuery->where(function ($q) use ($toDate) {
                            $q->where('issue_date', '<=', $toDate)
                                ->orWhere(function ($sub) use ($toDate) {
                                    $sub->whereNull('issue_date')->whereDate('created_at', '<=', $toDate);
                                });
                        });
                    }
                    if ($unitId) {
                        $jobQuery->whereHas('task.jobCard', function ($jcQ) use ($unitId) {
                            $jcQ->where('service_provider_id', $unitId);
                        });
                    }

                    $assignments = $jobQuery->orderBy('id', 'desc')->get();
                    $groupedJobs = $assignments->groupBy(function ($a) {
                        return $a->task ? ($a->task->job_card_entry_id ?: $a->task->job_card_no) : 'no_jc_' . $a->id;
                    });

                    $jobRows = [];
                    $totalEmpTarget = 0;
                    $totalEmpCompleted = 0;

                    foreach ($groupedJobs as $jcKey => $group) {
                        $first = $group->first();
                        $jcNo = $first->task ? ($first->task->job_card_no ?? ($first->task->jobCard ? $first->task->jobCard->job_card_no : 'N/A')) : 'N/A';
                        $unit = ($first->task && $first->task->jobCard && $first->task->jobCard->serviceProvider) ? $first->task->jobCard->serviceProvider->name : '-';

                        $tasksList = $group->map(function ($a) {
                            return $a->service ? $a->service->service_name : ($a->task ? $a->task->task_no : null);
                        })->filter()->unique()->values()->implode(', ');

                        $target = (float) $group->sum('issue_qty');
                        $completed = (float) $group->sum(function ($a) {
                            return (float) ($a->completed_qty > 0 ? $a->completed_qty : ($a->status === 'Completed' ? $a->issue_qty : 0));
                        });
                        $pending = max(0, $target - $completed);
                        $eff = ($target > 0) ? round(($completed / $target) * 100, 1) : 0;

                        $totalEmpTarget += $target;
                        $totalEmpCompleted += $completed;

                        $effBadge = 'bg-label-danger';
                        if ($eff >= 95)
                            $effBadge = 'bg-label-success';
                        elseif ($eff >= 75)
                            $effBadge = 'bg-label-warning';

                        $statusVal = $first->status ?: ($first->task ? $first->task->status : 'Planned');
                        $statusBadge = 'secondary';
                        if ($statusVal === 'Completed')
                            $statusBadge = 'success';
                        elseif ($statusVal === 'In Progress')
                            $statusBadge = 'primary';
                        elseif ($statusVal === 'Hold')
                            $statusBadge = 'warning';

                        $remarks = $group->pluck('remarks')->filter(function ($r) {
                            return !empty(trim($r));
                        })->unique()->implode(', ');
                        if (empty($remarks)) {
                            $remarks = $first->task && $first->task->remarks ? $first->task->remarks : '-';
                        }

                        $jobRows[] = [
                            'job_card_no' => '<strong>' . htmlspecialchars($jcNo) . '</strong>',
                            'unit' => htmlspecialchars($unit),
                            'tasks' => '<span class="fw-semibold">' . htmlspecialchars($tasksList ?: '-') . '</span>',
                            'target_qty' => number_format($target) . ' Pcs',
                            'completed_qty' => '<span class="text-success fw-bold">' . number_format($completed) . ' Pcs</span>',
                            'pending_qty' => '<span class="text-danger">' . number_format($pending) . ' Pcs</span>',
                            'efficiency' => '<span class="badge ' . $effBadge . ' rounded-pill">' . $eff . '%</span>',
                            'status' => '<span class="badge bg-label-' . $statusBadge . ' rounded-pill">' . htmlspecialchars($statusVal) . '</span>',
                            'remarks' => htmlspecialchars($remarks ?: '-'),
                            '_search_text' => strtolower(implode(' ', [
                                $jcNo,
                                $unit,
                                $tasksList,
                                $statusVal,
                                $remarks,
                                $target,
                                number_format($target),
                                $completed,
                                number_format($completed),
                                $pending,
                                number_format($pending),
                                $eff,
                                $eff . '%'
                            ]))
                        ];
                    }

                    $totalRecords = count($jobRows);
                    if ($search !== '') {
                        $lowerSearch = strtolower($search);
                        $filteredRows = array_values(array_filter($jobRows, function ($r) use ($lowerSearch) {
                            return strpos($r['_search_text'], $lowerSearch) !== false;
                        }));
                    } else {
                        $filteredRows = $jobRows;
                    }
                    $recordsFiltered = count($filteredRows);
                    $pageData = $isExport ? $filteredRows : array_slice($filteredRows, $start, $length);

                    $overallEmpEff = ($totalEmpTarget > 0) ? round(($totalEmpCompleted / $totalEmpTarget) * 100, 1) : 0;
                    $designation = $empUser->operation_stages_names ?: '-';
                    if ($designation === '-') {
                        $stageNames = $assignments->map(function ($a) {
                            if ($a->task && $a->task->stage && $a->task->stage->operationStage) {
                                return $a->task->stage->operationStage->operation_stage_name;
                            } elseif ($a->task && $a->task->operationStage) {
                                return $a->task->operationStage->operation_stage_name;
                            }
                            return null;
                        })->filter()->unique()->values();
                        if ($stageNames->isNotEmpty()) {
                            $designation = $stageNames->implode(', ');
                        }
                    }

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'success' => true,
                        'employee' => [
                            'id' => $empUser->id,
                            'name' => $empUser->name,
                            'emp_id' => $empUser->emp_id ?: 'EMP' . $empUser->id,
                            'designation' => $designation,
                        ],
                        'summary' => [
                            'total_jobs' => $totalRecords,
                            'total_target' => number_format($totalEmpTarget) . ' Pcs',
                            'total_completed' => number_format($totalEmpCompleted) . ' Pcs',
                            'total_pending' => number_format(max(0, $totalEmpTarget - $totalEmpCompleted)) . ' Pcs',
                            'efficiency' => $overallEmpEff . '%'
                        ]
                    ]);

                case 'cutting-section-average':
                    $reportData = $this->getCuttingSectionAverageData($request);
                    $rows = $reportData['rows'];
                    $totalRecords = count($rows);
                    $filteredRows = $this->filterReportRows($rows, $search);
                    $recordsFiltered = count($filteredRows);
                    $pageData = $isExport ? $filteredRows : array_slice($filteredRows, $start, $length);

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'meta' => $reportData['meta']
                    ]);

                case 'stage-wise-wip':
                    return $this->getStageWiseWipData($request);

                case 'final-finishing-average':
                    $reportData = $this->getFinalFinishingAverageData($request);
                    $rows = $reportData['rows'];
                    $totalRecords = count($rows);
                    $filteredRows = $this->filterReportRows($rows, $search);
                    $recordsFiltered = count($filteredRows);
                    $pageData = $isExport ? $filteredRows : ($length > 0 ? array_slice($filteredRows, $start, $length) : $filteredRows);

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'meta' => $reportData['meta']
                    ]);

                case 'unit-line-average':
                    $reportData = $this->getUnitLineAverageData($request);
                    $rows = $reportData['rows'];
                    $totalRecords = count($rows);
                    $filteredRows = $this->filterReportRows($rows, $search);
                    $recordsFiltered = count($filteredRows);
                    $pageData = $isExport ? $filteredRows : ($length > 0 ? array_slice($filteredRows, $start, $length) : $filteredRows);

                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $pageData,
                        'meta' => $reportData['meta']
                    ]);

                case 'unit-line-drilldown':
                    return $this->getUnitLineDrilldownData($request);

                case 'production-planning':
                    return $this->getProductionPlanningData($request);

                case 'employee-service-matrix':
                    return $this->getEmployeeServiceMatrixData($request);

                default:
                    return response()->json([
                        'draw' => $draw,
                        'recordsTotal' => 0,
                        'recordsFiltered' => 0,
                        'data' => []
                    ]);
            }
        } catch (\Exception $e) {
            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getCuttingSectionAverageData(Request $request)
    {
        $fromDate = $this->parseReportDate($request->from_date);
        $toDate = $this->parseReportDate($request->to_date);
        $unitId = $request->unit_id;
        $unitName = null;
        if ($unitId) {
            $unitObj = ServiceProvider::find($unitId);
            if ($unitObj) {
                $unitName = $unitObj->name;
            }
        }

        $cuttingStage = OperationStage::where('operation_stage_name', 'like', '%CUT%')->first();
        $stageId = $cuttingStage ? $cuttingStage->id : 1;

        if ($unitId) {
            $targetRecord = \App\Models\OperationStageTarget::where('operation_stage_id', $stageId)->where('service_provider_id', $unitId)->first();

            if ($targetRecord && $targetRecord->target_qty > 0) {
                $defaultDailyTarget = (float) $targetRecord->target_qty;
            } elseif ($cuttingStage && $cuttingStage->target > 0) {
                $defaultDailyTarget = (float) $cuttingStage->target;
            } else {
                $defaultDailyTarget = 2000;
            }
        } else {
            $sumTargets = (float) \App\Models\OperationStageTarget::where('operation_stage_id', $stageId)->sum('target_qty');

            if ($sumTargets > 0) {
                $defaultDailyTarget = $sumTargets;
            } elseif ($cuttingStage && $cuttingStage->target > 0) {
                $defaultDailyTarget = (float) $cuttingStage->target;
            } else {
                $defaultDailyTarget = 2000;
            }
        }

        $otDailyTarget = (int) round($defaultDailyTarget + ($defaultDailyTarget / 8));

        if (!$fromDate || !$toDate) {
            $latestDate = Task::where(function ($q) {
                $q->where('stage_id', 1)
                    ->orWhereHas('stage', function ($sq) {
                        $sq->where('operation_stage_id', 1);
                    });
            })->whereNotNull('issue_date')->max('issue_date');

            if (!$latestDate) {
                $latestDate = JobCardEntry::max('job_card_date') ?: date('Y-m-d');
            }

            $latestCarbon = Carbon::parse($latestDate);
            $calcFromDate = $fromDate ?: $latestCarbon->copy()->startOfMonth()->format('Y-m-d');
            $calcToDate = $toDate ?: $latestCarbon->copy()->endOfMonth()->format('Y-m-d');
        } else {
            $calcFromDate = $fromDate;
            $calcToDate = $toDate;
        }

        $cuttingTasksQuery = Task::where(function ($q) {
            $q->where('stage_id', 1)
                ->orWhereHas('stage', function ($sq) {
                    $sq->where('operation_stage_id', 1);
                });
        })
            ->whereBetween('issue_date', [$calcFromDate, $calcToDate])
            ->with(['jobCard.serviceProvider', 'assignments.service', 'assignments.employee']);

        if ($unitId) {
            $cuttingTasksQuery->whereHas('jobCard', function ($jq) use ($unitId) {
                $jq->where('service_provider_id', $unitId);
            });
        }
        $cuttingTasks = $cuttingTasksQuery->get();

        $assignQuery = TaskAssignEmployee::whereBetween('issue_date', [$calcFromDate, $calcToDate])
            ->with(['service', 'employee', 'task.jobCard.serviceProvider']);

        if ($unitId) {
            $assignQuery->whereHas('task.jobCard', function ($jq) use ($unitId) {
                $jq->where('service_provider_id', $unitId);
            });
        }
        $allAssignments = $assignQuery->get();

        $jcQuery = JobCardEntry::whereBetween('job_card_date', [$calcFromDate, $calcToDate])
            ->with('serviceProvider');
        if ($unitId) {
            $jcQuery->where(function ($uq) use ($stageId, $unitId) {
                $uq->whereExists(function ($opSub) use ($stageId, $unitId) {
                    $opSub->select(DB::raw(1))
                        ->from('job_card_operations as jco_u')
                        ->whereColumn('jco_u.job_card_entry_id', 'job_card_entries.id')
                        ->where('jco_u.operation_stage_id', $stageId)
                        ->where('jco_u.service_provider_id', $unitId);
                })->orWhere(function ($fallbackQ) use ($stageId, $unitId) {
                    $fallbackQ->where('job_card_entries.service_provider_id', $unitId)
                        ->whereNotExists(function ($opAny) use ($stageId) {
                            $opAny->select(DB::raw(1))
                                ->from('job_card_operations as jco_any')
                                ->whereColumn('jco_any.job_card_entry_id', 'job_card_entries.id')
                                ->where('jco_any.operation_stage_id', $stageId)
                                ->whereNotNull('jco_any.service_provider_id');
                        });
                });
            });
        }
        $jobCards = $jcQuery->get();

        $attendanceRecords = Attendance::whereBetween('date', [$calcFromDate, $calcToDate])
            ->where(function ($q) {
                $q->where('status', 'Overtime')
                    ->orWhere('work_hours', '>', 9);
            })
            ->get();

        $otDatesMap = [];
        foreach ($attendanceRecords as $att) {
            $dStr = Carbon::parse($att->date)->format('Y-m-d');
            $otDatesMap[$dStr] = true;
        }

        $activeDates = collect();
        foreach ($cuttingTasks as $ct) {
            if ($ct->issue_date)
                $activeDates->push(Carbon::parse($ct->issue_date)->format('Y-m-d'));
        }
        foreach ($allAssignments as $as) {
            if ($as->issue_date)
                $activeDates->push(Carbon::parse($as->issue_date)->format('Y-m-d'));
        }
        foreach ($jobCards as $jc) {
            if ($jc->job_card_date)
                $activeDates->push(Carbon::parse($jc->job_card_date)->format('Y-m-d'));
        }
        foreach ($attendanceRecords as $att) {
            if ($att->date)
                $activeDates->push(Carbon::parse($att->date)->format('Y-m-d'));
        }
        $activeDates = $activeDates->unique()->sort()->values();

        if ($activeDates->isEmpty()) {
            $curr = Carbon::parse($calcFromDate);
            $end = Carbon::parse($calcToDate);
            while ($curr->lte($end)) {
                if (!$curr->isSunday()) {
                    $activeDates->push($curr->format('Y-m-d'));
                }
                $curr->addDay();
            }
        }

        $cuttingEmployees = $this->getCuttingEmployees();
        $cuttingPlants = $this->getCuttingPlants();

        $visiblePlantsParam = trim((string) $request->get('visible_plants', ''));
        if ($visiblePlantsParam !== '') {
            if ($visiblePlantsParam === 'none') {
                $cuttingPlants = collect();
            } else {
                $allowedPlantIds = array_map('intval', array_filter(explode(',', $visiblePlantsParam)));
                $cuttingPlants = $cuttingPlants->filter(function ($p) use ($allowedPlantIds) {
                    return in_array((int) $p->id, $allowedPlantIds, true);
                })->values();
            }
        }

        // Store Stock (Stage 1 - Cutting): Production Movements outward_qty where not issued to next stage (> 1)
        $jcIdsForStore = $jobCards->pluck('id')->all();
        $storeMovementsMap = [];
        if (!empty($jcIdsForStore)) {
            $storeMovementsMap = DB::table('production_movements')
                ->whereIn('job_card_id', $jcIdsForStore)
                ->where('operation_stage_id', 1)
                ->whereNull('deleted_at')
                ->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('tasks as nt')
                        ->leftJoin('process_schedules as nps', 'nt.stage_id', '=', 'nps.id')
                        ->join('task_assign_employees as ntae', 'ntae.task_id', '=', 'nt.id')
                        ->whereColumn('nt.job_card_entry_id', 'production_movements.job_card_id')
                        ->whereNull('nt.deleted_at')
                        ->whereNull('ntae.deleted_at')
                        ->whereRaw('COALESCE(nps.operation_stage_id, nt.stage_id) > ?', [1]);
                })
                ->select('job_card_id', DB::raw('SUM(outward_qty) as total_outward'))
                ->groupBy('job_card_id')
                ->pluck('total_outward', 'job_card_id')
                ->toArray();
        }

        $rows = [];
        $summaryColTotals = [
            'master_total' => 0,
            'cutting_bundleing_qty' => 0,
            'fusing_qty' => 0,
            'logo_qty' => 0,
            'store_stock' => 0,
            'issue_total' => 0,
            'target_per_day' => 0
        ];
        foreach ($cuttingEmployees as $emp) {
            $summaryColTotals['emp_' . $emp->id] = 0;
        }
        foreach ($cuttingPlants as $plant) {
            $summaryColTotals['plant_' . $plant->id] = 0;
        }

        $otDaysWorkedCount = 0;
        $regularDaysWorkedCount = 0;

        $tasksByDate = $cuttingTasks->groupBy(fn($t) => Carbon::parse($t->issue_date)->format('Y-m-d'));
        $assignsByDate = $allAssignments->groupBy(fn($a) => Carbon::parse($a->issue_date)->format('Y-m-d'));
        $jcsByDate = $jobCards->groupBy(fn($j) => Carbon::parse($j->job_card_date)->format('Y-m-d'));

        foreach ($activeDates as $dateStr) {
            $cDate = Carbon::parse($dateStr);
            $dFormatted = $cDate->format('d-m-Y');

            $dayAssigns = $assignsByDate->get($dateStr, collect());
            $dayTasks = $tasksByDate->get($dateStr, collect());
            $dayJcs = $jcsByDate->get($dateStr, collect());

            $empQuantities = [];
            $masterTotal = 0;

            foreach ($cuttingEmployees as $emp) {
                $eQty = 0;
                foreach ($dayAssigns as $as) {
                    if ($as->issued_to == $emp->id) {
                        $sName = strtoupper($as->service ? $as->service->service_name : '');
                        $isCutting = ($as->service_id == 16) || (strpos($sName, 'CUTTING') !== false);
                        if ($isCutting) {
                            $eQty += (float) $as->issue_qty;
                        }
                    }
                }
                $empQuantities[$emp->id] = $eQty;
                $masterTotal += $eQty;
                $summaryColTotals['emp_' . $emp->id] += $eQty;
            }
            $summaryColTotals['master_total'] += $masterTotal;

            $bundleingQty = 0;
            $fusingQty = 0;
            $logoQty = 0;

            foreach ($dayAssigns as $as) {
                $sName = strtoupper($as->service ? $as->service->service_name : '');
                if (strpos($sName, 'BUNDLE') !== false) {
                    $bundleingQty += (float) $as->issue_qty;
                }
                if (strpos($sName, 'FUSING') !== false) {
                    $fusingQty += (float) $as->issue_qty;
                }
                if (strpos($sName, 'LOGO') !== false) {
                    $logoQty += (float) $as->issue_qty;
                }
            }
            $summaryColTotals['cutting_bundleing_qty'] += $bundleingQty;
            $summaryColTotals['fusing_qty'] += $fusingQty;
            $summaryColTotals['logo_qty'] += $logoQty;

            $storeStockQty = 0;
            foreach ($dayJcs as $jc) {
                $storeStockQty += isset($storeMovementsMap[$jc->id]) ? (float) $storeMovementsMap[$jc->id] : 0;
            }
            $summaryColTotals['store_stock'] += $storeStockQty;

            $plantQuantities = [];
            $issueTotal = 0;

            foreach ($cuttingPlants as $plant) {
                $pQty = 0;
                foreach ($dayTasks as $t) {
                    if ($t->jobCard && $t->jobCard->service_provider_id == $plant->id) {
                        $tQty = (float) ($t->issue_qty > 0 ? $t->issue_qty : ($t->jobCard ? $t->jobCard->grand_total_qty : 0));
                        $pQty += $tQty;
                    }
                }
                $plantQuantities[$plant->id] = $pQty;
                $issueTotal += $pQty;
            }

            if ($issueTotal == 0 && $dayJcs->isNotEmpty()) {
                foreach ($cuttingPlants as $plant) {
                    $jcQty = 0;
                    foreach ($dayJcs as $jc) {
                        if ($jc->service_provider_id == $plant->id) {
                            $jcQty += (float) $jc->grand_total_qty;
                        }
                    }
                    $plantQuantities[$plant->id] = $jcQty;
                    $issueTotal += $jcQty;
                }
            }

            foreach ($cuttingPlants as $plant) {
                $summaryColTotals['plant_' . $plant->id] += $plantQuantities[$plant->id];
            }
            $summaryColTotals['issue_total'] += $issueTotal;

            $isOt = isset($otDatesMap[$dateStr]);
            if ($isOt) {
                $otDaysWorkedCount++;
            } else {
                $regularDaysWorkedCount++;
            }

            $targetPerDay = $defaultDailyTarget; 
            $efficiencyVal = ($targetPerDay > 0 && $masterTotal > 0) ? round(($masterTotal / $targetPerDay) * 100) : 0;
            $summaryColTotals['target_per_day'] += $targetPerDay;

            $effClass = 'text-danger';
            if ($efficiencyVal >= 100)
                $effClass = 'text-success fw-bold';
            elseif ($efficiencyVal >= 75)
                $effClass = 'text-primary fw-bold';
            elseif ($efficiencyVal >= 50)
                $effClass = 'text-warning fw-bold';

            $otBadge = $isOt
                ? '<span class="badge bg-label-success fw-bold px-2 py-1">Yes</span>'
                : '<span class="text-muted">No</span>';

            $formatNum = function ($v) {
                return $v > 0 ? number_format($v) : '-';
            };

            $row = [
                'date' => '<strong>' . htmlspecialchars($dFormatted) . '</strong>',
                'date_clean' => $dFormatted,
                'date_raw' => $dateStr,
            ];
            $searchTextParts = [$dFormatted];

            foreach ($cuttingEmployees as $emp) {
                $ev = $empQuantities[$emp->id];
                $row['emp_' . $emp->id] = $formatNum($ev);
                if ($ev > 0)
                    $searchTextParts[] = (string) $ev . ' ' . $emp->name;
            }
            $row['master_total'] = '<strong class="text-dark">' . $formatNum($masterTotal) . '</strong>';
            $row['master_total_clean'] = $formatNum($masterTotal);
            $searchTextParts[] = (string) $masterTotal;

            $row['cutting_bundleing_qty'] = $formatNum($bundleingQty);
            $row['fusing_qty'] = $formatNum($fusingQty);
            $row['logo_qty'] = $formatNum($logoQty);
            $row['store_stock'] = $formatNum($storeStockQty);
            if ($bundleingQty > 0) { $searchTextParts[] = (string) $bundleingQty . ' ' . number_format($bundleingQty); }
            if ($fusingQty > 0) { $searchTextParts[] = (string) $fusingQty . ' ' . number_format($fusingQty); }
            if ($logoQty > 0) { $searchTextParts[] = (string) $logoQty . ' ' . number_format($logoQty); }
            if ($storeStockQty > 0) { $searchTextParts[] = (string) $storeStockQty . ' ' . number_format($storeStockQty); }
            $searchTextParts[] = (string) $masterTotal . ' ' . number_format($masterTotal);
            $searchTextParts[] = (string) $issueTotal . ' ' . number_format($issueTotal);
            $searchTextParts[] = (string) $targetPerDay . ' ' . number_format($targetPerDay);
            $searchTextParts[] = (string) $efficiencyVal . '%';

            foreach ($cuttingPlants as $plant) {
                $pv = $plantQuantities[$plant->id];
                $row['plant_' . $plant->id] = $formatNum($pv);
                if ($pv > 0)
                    $searchTextParts[] = (string) $pv . ' ' . number_format($pv) . ' ' . ($plant->code ?: $plant->name);
            }
            $row['issue_total'] = '<strong class="text-dark">' . $formatNum($issueTotal) . '</strong>';
            $row['issue_total_clean'] = $formatNum($issueTotal);

            $row['efficiency'] = '<span class="' . $effClass . '">' . ($efficiencyVal > 0 ? $efficiencyVal . '%' : '-') . '</span>';
            $row['efficiency_clean'] = $efficiencyVal > 0 ? $efficiencyVal . '%' : '-';
            $row['efficiency_val'] = $efficiencyVal;
            $row['ot'] = $otBadge;
            $row['ot_clean'] = $isOt ? 'Yes' : 'No';
            $row['ot_val'] = $isOt ? 'Yes' : 'No';
            $row['target_per_day'] = number_format($targetPerDay);
            $row['_search_text'] = strtolower(implode(' ', $searchTextParts) . ' ' . ($isOt ? 'Yes' : 'No'));

            $rows[] = $row;
        }

        $totalDaysWorked = count($rows);
        $targetForDaysWorked = ($regularDaysWorkedCount * $defaultDailyTarget) + ($otDaysWorkedCount * $otDailyTarget);
        $actualIssueTotal = $summaryColTotals['issue_total'];
        $loss = $actualIssueTotal - $targetForDaysWorked;
        $avgDailyActual = ($totalDaysWorked > 0) ? round($actualIssueTotal / $totalDaysWorked) : 0;
        $actualMasterTotal = $summaryColTotals['master_total'];
        $overallEfficiency = ($targetForDaysWorked > 0 && $actualMasterTotal > 0) ? round(($actualMasterTotal / $targetForDaysWorked) * 100) : 0;

        $dailyTargetAvg = ($totalDaysWorked > 0) ? ($targetForDaysWorked / $totalDaysWorked) : $defaultDailyTarget;
        $daysBackward = ($dailyTargetAvg > 0) ? round(abs($loss) / $dailyTargetAvg, 2) : 0;

        $monthCarbon = Carbon::parse($calcFromDate);
        $totalMonthDays = $monthCarbon->daysInMonth;
        $remainingDays = max(1, $totalMonthDays - $totalDaysWorked);
        $targetPerDayToAchieve = ($remainingDays > 0) ? round(abs($loss) / $remainingDays) : 0;

        $totalRow = [
            'date' => 'TOTAL',
        ];
        foreach ($cuttingEmployees as $emp) {
            $totalRow['emp_' . $emp->id] = number_format($summaryColTotals['emp_' . $emp->id]);
        }
        $totalRow['master_total'] = number_format($summaryColTotals['master_total']);
        $totalRow['cutting_bundleing_qty'] = number_format($summaryColTotals['cutting_bundleing_qty']);
        $totalRow['fusing_qty'] = number_format($summaryColTotals['fusing_qty']);
        $totalRow['logo_qty'] = number_format($summaryColTotals['logo_qty']);
        $totalRow['store_stock'] = number_format($summaryColTotals['store_stock']);
        foreach ($cuttingPlants as $plant) {
            $totalRow['plant_' . $plant->id] = number_format($summaryColTotals['plant_' . $plant->id]);
        }
        $totalRow['issue_total'] = number_format($summaryColTotals['issue_total']);
        $totalRow['efficiency'] = $overallEfficiency . '%';
        $totalRow['ot'] = $otDaysWorkedCount > 0 ? $otDaysWorkedCount . ' Days' : 'No';
        $totalRow['target_per_day'] = number_format($summaryColTotals['target_per_day']);

        $daysCountForAvg = max(1, $totalDaysWorked);
        $avgRow = [
            'date' => 'AVERAGE',
        ];
        foreach ($cuttingEmployees as $emp) {
            $avgRow['emp_' . $emp->id] = number_format(round($summaryColTotals['emp_' . $emp->id] / $daysCountForAvg));
        }
        $avgRow['master_total'] = number_format(round($summaryColTotals['master_total'] / $daysCountForAvg));
        $avgRow['cutting_bundleing_qty'] = number_format(round($summaryColTotals['cutting_bundleing_qty'] / $daysCountForAvg));
        $avgRow['fusing_qty'] = number_format(round($summaryColTotals['fusing_qty'] / $daysCountForAvg));
        $avgRow['logo_qty'] = number_format(round($summaryColTotals['logo_qty'] / $daysCountForAvg));
        $avgRow['store_stock'] = number_format(round($summaryColTotals['store_stock'] / $daysCountForAvg));
        foreach ($cuttingPlants as $plant) {
            $avgRow['plant_' . $plant->id] = number_format(round($summaryColTotals['plant_' . $plant->id] / $daysCountForAvg));
        }
        $avgRow['issue_total'] = number_format($avgDailyActual);
        $avgRow['efficiency'] = $overallEfficiency . '%';
        $avgRow['ot'] = '-';
        $avgRow['target_per_day'] = number_format($defaultDailyTarget);

        $meta = [
            'total_row' => $totalRow,
            'average_row' => $avgRow,
            'cutting_employees' => $cuttingEmployees->map(fn($e) => ['id' => $e->id, 'name' => $e->name, 'emp_id' => $e->emp_id]),
            'cutting_plants' => $cuttingPlants->map(fn($p) => ['id' => $p->id, 'name' => $p->name, 'code' => $p->code ?: $p->name]),
            'report_title' => 'HO CUTTING SECTION AVERAGE REPORT ' . strtoupper(Carbon::parse($calcFromDate)->format('F Y')) . ' - (' . number_format($defaultDailyTarget) . ' PCS PER DAY)',
            'report_period' => Carbon::parse($calcFromDate)->format('M Y'),
            'monthly_target' => number_format($targetForDaysWorked),
            'timing_reg_days' => $regularDaysWorkedCount,
            'timing_ot_days' => $otDaysWorkedCount,
            'timing_total_days' => $totalDaysWorked,
            'target_reg_days' => number_format($regularDaysWorkedCount * $defaultDailyTarget),
            'target_ot_days' => number_format($otDaysWorkedCount * $otDailyTarget),
            'target_total_days' => number_format($targetForDaysWorked),
            'actual_issue' => number_format($actualIssueTotal),
            'loss' => ($loss < 0 ? '-' : '+') . number_format(abs($loss)),
            'loss_is_negative' => $loss < 0,
            'average' => number_format($avgDailyActual),
            'efficiency' => $overallEfficiency . '%',
            'days_backward' => $daysBackward,
            'target_per_day_to_achieve' => number_format($targetPerDayToAchieve)
        ];

        return [
            'calcFromDate' => $calcFromDate,
            'calcToDate' => $calcToDate,
            'unitId' => $unitId,
            'unitName' => $unitName,
            'cuttingEmployees' => $cuttingEmployees,
            'cuttingPlants' => $cuttingPlants,
            'rows' => $rows,
            'totalRow' => $totalRow,
            'avgRow' => $avgRow,
            'summaryColTotals' => $summaryColTotals,
            'meta' => $meta
        ];
    }

    public function getFinalFinishingAverageData(Request $request)
    {
        $fromDate = $this->parseReportDate($request->from_date);
        $toDate = $this->parseReportDate($request->to_date);
        $unitId = $request->unit_id;
        $unitName = null;
        if ($unitId) {
            $unitObj = ServiceProvider::find($unitId);
            if ($unitObj) {
                $unitName = $unitObj->name;
            }
        }

        if (!$fromDate || !$toDate) {
            $latestDate = Task::where(function ($q) {
                $q->whereIn('stage_id', [5, 6])
                    ->orWhereHas('stage', function ($sq) {
                        $sq->whereIn('operation_stage_id', [5, 6]);
                    });
            })->whereNotNull('issue_date')->max('issue_date');

            if (!$latestDate) {
                $latestDate = date('Y-m-d');
            }

            $latestCarbon = Carbon::parse($latestDate);
            $calcFromDate = $fromDate ?: $latestCarbon->copy()->startOfMonth()->format('Y-m-d');
            $calcToDate = $toDate ?: $latestCarbon->copy()->endOfMonth()->format('Y-m-d');
        } else {
            $calcFromDate = $fromDate;
            $calcToDate = $toDate;
        }

        $finishingStage = OperationStage::where('operation_stage_name', 'like', '%IRON%')->orWhere('operation_stage_name', 'like', '%PACK%')->orWhere('operation_stage_name', 'like', '%FINISH%')->first();
        $stageId = $finishingStage ? $finishingStage->id : 6;

        $fromCarbon = Carbon::parse($calcFromDate);
        $toCarbon = Carbon::parse($calcToDate);
        if ($fromCarbon->format('Y-m') === $toCarbon->format('Y-m')) {
            $periodLabel = strtoupper($fromCarbon->format('F Y'));
            $periodShortLabel = $fromCarbon->format('M Y');
        } else {
            $periodLabel = strtoupper($fromCarbon->format('F Y')) . ' - ' . strtoupper($toCarbon->format('F Y'));
            $periodShortLabel = $fromCarbon->format('M Y') . ' - ' . $toCarbon->format('M Y');
        }

        if ($unitId) {
            $targetRecord = \App\Models\OperationStageTarget::where('operation_stage_id', $stageId)->where('service_provider_id', $unitId)->first();

            if ($targetRecord && $targetRecord->target_qty > 0) {
                $defaultDailyTarget = (float) $targetRecord->target_qty;
            } elseif ($finishingStage && $finishingStage->target > 0) {
                $defaultDailyTarget = (float) $finishingStage->target;
            } else {
                $defaultDailyTarget = 2105; 
            }

            $unitDisplayName = $unitName ? strtoupper($unitName) : 'UNIT #' . $unitId;
            $reportTitle = 'FINAL FINISHING AVERAGE REPORT ' . $periodLabel . ' - ' . $unitDisplayName . ' (' . number_format($defaultDailyTarget) . ' PCS)';
            $unitLabel = $unitDisplayName;
        } else {
            $sumTargets = (float) \App\Models\OperationStageTarget::where('operation_stage_id', $stageId)->sum('target_qty');

            if ($sumTargets > 0) {
                $defaultDailyTarget = $sumTargets;
            } elseif ($finishingStage && $finishingStage->target > 0) {
                $defaultDailyTarget = (float) $finishingStage->target;
            } else {
                $defaultDailyTarget = 2105; 
            }

            $reportTitle = 'FINAL FINISHING AVERAGE REPORT ' . $periodLabel . ' (ALL UNITS - ' . number_format($defaultDailyTarget) . ' PCS)';
            $unitLabel = 'ALL UNITS';
        }

        $otDailyTarget = (int) round($defaultDailyTarget + ($defaultDailyTarget / 8));

        $assignQuery = TaskAssignEmployee::whereBetween('issue_date', [$calcFromDate, $calcToDate])->whereNull('deleted_at')->with(['service', 'task.jobCard.serviceProvider']);

        if ($unitId) {
            $assignQuery->whereHas('task.jobCard', function ($jq) use ($unitId) {
                $jq->where('service_provider_id', $unitId);
            });
        }
        $allAssignments = $assignQuery->get();

        $finishingTaskQuery = Task::whereBetween('issue_date', [$calcFromDate, $calcToDate])
            ->whereHas('stage', function ($sq) use ($stageId) {
                $sq->where('operation_stage_id', $stageId);
            });

        if ($unitId) {
            $finishingTaskQuery->whereHas('jobCard', function ($jq) use ($unitId) {
                $jq->where('service_provider_id', $unitId);
            });
        }

        $dailyIroningPacking = $finishingTaskQuery->get()
            ->groupBy(fn($t) => Carbon::parse($t->issue_date)->format('Y-m-d'))
            ->map(fn($group) => (float) $group->sum('issue_qty'))
            ->toArray();

        $receiptQuery = DB::table('production_receipts')
            ->join('production_receipt_items', 'production_receipts.id', '=', 'production_receipt_items.production_receipt_id')
            ->whereBetween('production_receipts.receipt_date', [$calcFromDate, $calcToDate])
            ->select('production_receipts.receipt_date', DB::raw('SUM(production_receipt_items.completed_qty) as total_delivery'))
            ->groupBy('production_receipts.receipt_date');

        if ($unitId) {
            $receiptQuery->join('job_card_entries', 'production_receipts.job_card_id', '=', 'job_card_entries.id')
                ->where('job_card_entries.service_provider_id', $unitId);
        }
        $dailyDeliveries = $receiptQuery->pluck('total_delivery', 'receipt_date')->toArray();

        $attendanceQuery = Attendance::whereBetween('date', [$calcFromDate, $calcToDate])
            ->where(function ($q) {
                $q->where('status', 'Overtime')->orWhere('work_hours', '>', 9);
            });

        if ($unitId) {
            $unitEmpCodes = DB::table('users')->where('service_provider_id', $unitId)->whereNotNull('emp_id')->whereNull('deleted_at')->pluck('emp_id')->filter()->toArray();

            if (!empty($unitEmpCodes)) {
                $attendanceQuery->whereIn('emp_code', $unitEmpCodes);
            }
        }

        $attendanceRecords = $attendanceQuery->get();
        $otDates = $attendanceRecords->pluck('date')->map(fn($d) => Carbon::parse($d)->format('Y-m-d'))->unique()->flip()->toArray();

        $curr = Carbon::parse($calcFromDate);
        $end = Carbon::parse($calcToDate);
        $activeDates = collect();
        while ($curr->lte($end)) {
            if (!$curr->isSunday()) {
                $activeDates->push($curr->format('Y-m-d'));
            }
            $curr->addDay();
        }

        $assignsByDate = $allAssignments->groupBy(fn($a) => Carbon::parse($a->issue_date)->format('Y-m-d'));

        $rows = [];
        $summaryColTotals = [
            'trimming' => 0,
            'checking' => 0,
            'ironing' => 0,
            'ironing_packing' => 0,
            'despatch' => 0,
            'delivery' => 0,
            'target' => 0,
        ];

        $workedDaysCount = 0;
        $countSeq = 0;

        foreach ($activeDates as $dateStr) {
            $cDate = Carbon::parse($dateStr);
            $dFormatted = $cDate->format('d-m-Y');

            $dayAssigns = $assignsByDate->get($dateStr, collect());

            $trimmingQty = 0;
            $checkingQty = 0;
            $ironingQty = 0;
            $despatchQty = 0;

            foreach ($dayAssigns as $as) {
                $sName = strtoupper($as->service ? $as->service->service_name : '');
                $sCode = strtoupper($as->service ? $as->service->service_code : '');

                if (str_contains($sName, 'TRIM') || str_contains($sCode, 'TRIM')) {
                    $trimmingQty += (float) ($as->completed_qty > 0 ? $as->completed_qty : $as->issue_qty);
                }
                if (str_contains($sName, 'CHECK') || str_contains($sCode, 'CHECK')) {
                    $checkingQty += (float) ($as->completed_qty > 0 ? $as->completed_qty : $as->issue_qty);
                }
                if (str_contains($sName, 'IRON') || str_contains($sCode, 'IRON')) {
                    $ironingQty += (float) $as->issue_qty;
                    $despatchQty += (float) $as->completed_qty;
                }
            }

            $ironingPackingQty = (float) ($dailyIroningPacking[$dateStr] ?? 0);
            $deliveryQty = (float) ($dailyDeliveries[$dateStr] ?? 0);

            $hasOt = isset($otDates[$dateStr]);
            $targetPerDay = $hasOt ? $otDailyTarget : $defaultDailyTarget;

            $effPercent = $targetPerDay > 0 ? round(($despatchQty / $targetPerDay) * 100, 1) : 0;
            if ($ironingQty > 0 || $ironingPackingQty > 0 || $despatchQty > 0) {
                $countSeq += 2;
                $displayCount = $countSeq;
                $workedDaysCount++;
            } else {
                $displayCount = '';
            }

            $summaryColTotals['trimming'] += $trimmingQty;
            $summaryColTotals['checking'] += $checkingQty;
            $summaryColTotals['ironing'] += $ironingQty;
            $summaryColTotals['ironing_packing'] += $ironingPackingQty;
            $summaryColTotals['despatch'] += $despatchQty;
            $summaryColTotals['delivery'] += $deliveryQty;
            $summaryColTotals['target'] += $targetPerDay;

            $rows[] = [
                'date' => $dFormatted,
                'trimming' => $trimmingQty > 0 ? number_format($trimmingQty, 0) : '-',
                'checking' => $checkingQty > 0 ? number_format($checkingQty, 0) : '-',
                'ironing' => $ironingQty > 0 ? number_format($ironingQty, 0) : '-',
                'ironing_packing' => $ironingPackingQty > 0 ? number_format($ironingPackingQty, 0) : '-',
                'despatch' => $despatchQty > 0 ? number_format($despatchQty, 0) : '-',
                'delivery' => $deliveryQty > 0 ? number_format($deliveryQty, 0) : '-',
                'efficiency' => $despatchQty > 0 ? ($effPercent . '%') : '-',
                'efficiency_val' => $effPercent,
                'target_per_day' => number_format($targetPerDay, 0),
                'count' => $displayCount !== '' ? $displayCount : '-',
                '_search_text' => strtolower(implode(' ', [
                    $dFormatted,
                    $trimmingQty,
                    number_format($trimmingQty, 0),
                    $checkingQty,
                    number_format($checkingQty, 0),
                    $ironingQty,
                    number_format($ironingQty, 0),
                    $ironingPackingQty,
                    number_format($ironingPackingQty, 0),
                    $despatchQty,
                    number_format($despatchQty, 0),
                    $deliveryQty,
                    number_format($deliveryQty, 0),
                    $effPercent,
                    $effPercent . '%',
                    $targetPerDay,
                    number_format($targetPerDay, 0),
                    $displayCount
                ]))
            ];
        }

        $overallEfficiency = $summaryColTotals['target'] > 0  ? round(($summaryColTotals['despatch'] / $summaryColTotals['target']) * 100, 1) : 0;

        $totalRow = [
            'date' => 'TOTAL',
            'trimming' => $summaryColTotals['trimming'] > 0 ? number_format($summaryColTotals['trimming'], 0) : '-',
            'checking' => $summaryColTotals['checking'] > 0 ? number_format($summaryColTotals['checking'], 0) : '-',
            'ironing' => number_format($summaryColTotals['ironing'], 0),
            'ironing_packing' => number_format($summaryColTotals['ironing_packing'], 0),
            'despatch' => number_format($summaryColTotals['despatch'], 0),
            'delivery' => number_format($summaryColTotals['delivery'], 0),
            'efficiency' => $overallEfficiency . '%',
            'target_per_day' => '-',
            'count' => '-'
        ];

        $effectiveDays = max(1, $activeDates->count());
        $avgRow = [
            'date' => 'AVERAGE',
            'trimming' => $summaryColTotals['trimming'] > 0 ? number_format(round($summaryColTotals['trimming'] / $effectiveDays), 0) : '-',
            'checking' => $summaryColTotals['checking'] > 0 ? number_format(round($summaryColTotals['checking'] / $effectiveDays), 0) : '-',
            'ironing' => number_format(round($summaryColTotals['ironing'] / $effectiveDays), 0),
            'ironing_packing' => number_format(round($summaryColTotals['ironing_packing'] / $effectiveDays), 0),
            'despatch' => number_format(round($summaryColTotals['despatch'] / $effectiveDays), 0),
            'delivery' => number_format(round($summaryColTotals['delivery'] / $effectiveDays), 0),
            'efficiency' => '-',
            'target_per_day' => '-',
            'count' => '-'
        ];

        $meta = [
            'report_title' => $reportTitle,
            'report_period' => $periodShortLabel,
            'base_target' => $defaultDailyTarget,
            'unit_label' => $unitLabel,
            'worked_days' => $workedDaysCount,
            'total_row' => $totalRow,
            'average_row' => $avgRow,
        ];

        return [
            'calcFromDate' => $calcFromDate,
            'calcToDate' => $calcToDate,
            'unitId' => $unitId,
            'unitName' => $unitName,
            'rows' => $rows,
            'totalRow' => $totalRow,
            'avgRow' => $avgRow,
            'meta' => $meta
        ];
    }

    public function getUnitLineAverageData(Request $request)
    {
        $fromDate = $this->parseReportDate($request->from_date);
        $toDate = $this->parseReportDate($request->to_date);
        $unitId = $request->unit_id;
        $brandId = $request->brand_id;
        $unitName = null;
        if ($unitId) {
            $unitObj = ServiceProvider::find($unitId);
            if ($unitObj) {
                $unitName = $unitObj->name;
            }
        }

        if (!$fromDate || !$toDate) {
            $latestDate = TaskAssignEmployee::whereNotNull('issue_date')->max('issue_date');
            if (!$latestDate) {
                $latestDate = date('Y-m-d');
            }
            $latestCarbon = Carbon::parse($latestDate);
            $calcFromDate = $fromDate ?: $latestCarbon->copy()->startOfMonth()->format('Y-m-d');
            $calcToDate = $toDate ?: $latestCarbon->copy()->endOfMonth()->format('Y-m-d');
        } else {
            $calcFromDate = $fromDate;
            $calcToDate = $toDate;
        }

        $fromCarbon = Carbon::parse($calcFromDate);
        $toCarbon = Carbon::parse($calcToDate);
        if ($fromCarbon->format('Y-m') === $toCarbon->format('Y-m')) {
            $periodLabel = strtoupper($fromCarbon->format('F Y'));
            $periodShortLabel = $fromCarbon->format('M Y');
        } else {
            $periodLabel = strtoupper($fromCarbon->format('F Y')) . ' - ' . strtoupper($toCarbon->format('F Y'));
            $periodShortLabel = $fromCarbon->format('M Y') . ' - ' . $toCarbon->format('M Y');
        }

        // Operation Stage for Stitching / Assemble
        $stitchingStage = OperationStage::where('operation_stage_name', 'like', '%ASSEMBLE%')
            ->orWhere('operation_stage_name', 'like', '%STITCH%')
            ->first();
        $stitchingStageId = $stitchingStage ? $stitchingStage->id : 3;

        // Target Resolution from Master (strictly required from master)
        if ($unitId) {
            $targetRecord = OperationStageTarget::where('service_provider_id', $unitId)
                ->where(function ($q) use ($stitchingStageId) {
                    $q->where('operation_stage_id', $stitchingStageId)
                      ->orWhereIn('operation_stage_id', [2, 3]);
                })->first();

            if (!$targetRecord) {
                $targetRecord = OperationStageTarget::where('service_provider_id', $unitId)->first();
            }

            if ($targetRecord && (float)$targetRecord->target_qty > 0) {
                $dailyTarget = (float)$targetRecord->target_qty;
            } elseif ($stitchingStage && (float)$stitchingStage->target > 0) {
                $dailyTarget = (float)$stitchingStage->target;
            } else {
                $dailyTarget = 900;
            }

            $unitDisplayName = $unitName ? strtoupper($unitName) : 'UNIT #' . $unitId;
            $reportTitle = $unitDisplayName . ' AVERAGE REPORT - ' . $periodLabel;
            $unitLabel = $unitDisplayName;
        } else {
            $sumTargets = (float) OperationStageTarget::whereIn('operation_stage_id', [2, 3])->sum('target_qty');
            if ($sumTargets > 0) {
                $dailyTarget = $sumTargets;
            } elseif ($stitchingStage && (float)$stitchingStage->target > 0) {
                $dailyTarget = (float)$stitchingStage->target;
            } else {
                $dailyTarget = 900;
            }

            $unitDisplayName = 'ALL UNITS';
            $reportTitle = 'ALL UNITS AVERAGE REPORT - ' . $periodLabel;
            $unitLabel = 'ALL UNITS';
        }

        // Assignments query
        $assignQuery = TaskAssignEmployee::whereBetween('issue_date', [$calcFromDate, $calcToDate])
            ->whereNull('deleted_at')
            ->with(['service', 'task.jobCard.serviceProvider']);

        if ($unitId) {
            $assignQuery->whereHas('task.jobCard', function ($jq) use ($unitId) {
                $jq->where('service_provider_id', $unitId);
            });
        }
        if ($brandId) {
            $assignQuery->whereHas('task.jobCard', function ($jq) use ($brandId) {
                $jq->where('brand_id', $brandId);
            });
        }
        $allAssignments = $assignQuery->get();

        // Deliveries to Head Office query
        $receiptQuery = DB::table('production_receipts')
            ->join('production_receipt_items', 'production_receipts.id', '=', 'production_receipt_items.production_receipt_id')
            ->whereBetween('production_receipts.receipt_date', [$calcFromDate, $calcToDate])
            ->select('production_receipts.receipt_date', DB::raw('SUM(production_receipt_items.completed_qty) as total_delivery'))
            ->groupBy('production_receipts.receipt_date');

        if ($unitId) {
            $receiptQuery->join('job_card_entries', 'production_receipts.job_card_id', '=', 'job_card_entries.id')
                ->where('job_card_entries.service_provider_id', $unitId);
            if ($brandId) {
                $receiptQuery->where('job_card_entries.brand_id', $brandId);
            }
        }
        $dailyDeliveries = $receiptQuery->pluck('total_delivery', 'receipt_date')->toArray();

        // Attendance OT query
        $attendanceQuery = Attendance::whereBetween('date', [$calcFromDate, $calcToDate])
            ->where(function ($q) {
                $q->where('status', 'Overtime')->orWhere('work_hours', '>', 9);
            });

        if ($unitId) {
            $unitEmpCodes = DB::table('users')->where('service_provider_id', $unitId)->whereNotNull('emp_id')->whereNull('deleted_at')->pluck('emp_id')->filter()->toArray();
            if (!empty($unitEmpCodes)) {
                $attendanceQuery->whereIn('emp_code', $unitEmpCodes);
            }
        }
        $otDates = $attendanceQuery->pluck('date')->map(fn($d) => Carbon::parse($d)->format('Y-m-d'))->unique()->flip()->toArray();

        // Active non-Sunday dates
        $curr = Carbon::parse($calcFromDate);
        $end = Carbon::parse($calcToDate);
        $activeDates = collect();
        while ($curr->lte($end)) {
            if (!$curr->isSunday()) {
                $activeDates->push($curr->format('Y-m-d'));
            }
            $curr->addDay();
        }

        $totalWorkingDaysInMonth = $activeDates->count();
        $assignsByDate = $allAssignments->groupBy(fn($a) => Carbon::parse($a->issue_date)->format('Y-m-d'));

        $rows = [];
        $summaryColTotals = [
            'n_patti' => 0,
            'back_shoulder' => 0,
            'sleeve' => 0,
            'collar' => 0,
            'cuff' => 0,
            'assemble' => 0,
            'kaja' => 0,
            'button' => 0,
            'trimming' => 0,
            'checking' => 0,
            'ho_deliver' => 0,
        ];

        $workedDaysCount = 0;
        $cumulativeDeliveries = 0;
        $cumulativeTarget = 0;

        foreach ($activeDates as $dateStr) {
            $cDate = Carbon::parse($dateStr);
            $dFormatted = $cDate->format('d-m-Y');

            $dayAssigns = $assignsByDate->get($dateStr, collect());

            $colQuantities = [
                'n_patti' => 0,
                'back_shoulder' => 0,
                'sleeve' => 0,
                'collar' => 0,
                'cuff' => 0,
                'assemble' => 0,
                'kaja' => 0,
                'button' => 0,
                'trimming' => 0,
                'checking' => 0,
            ];

            foreach ($dayAssigns as $as) {
                $sName = strtoupper($as->service ? $as->service->service_name : '');
                $sCode = strtoupper($as->service ? $as->service->service_code : '');
                $qty = (float) ($as->completed_qty > 0 ? $as->completed_qty : $as->issue_qty);

                if (str_contains($sName, 'N.PATTI') || str_contains($sCode, 'N.PATTI') || str_contains($sName, 'BUTTON PATTI')) {
                    $colQuantities['n_patti'] += $qty;
                } elseif (str_contains($sName, 'BACK & SHOULDER') || str_contains($sCode, 'BACK & SHOULDER') || (str_contains($sName, 'SHOULDER') && !str_contains($sName, 'SLEEVE'))) {
                    $colQuantities['back_shoulder'] += $qty;
                } elseif ((str_contains($sName, 'SLEEVE') || str_contains($sCode, 'SLEEVE')) && !str_contains($sName, 'SIDE ATTACH')) {
                    $colQuantities['sleeve'] += $qty;
                } elseif (str_contains($sName, 'COLLAR') || str_contains($sCode, 'COLLAR')) {
                    $colQuantities['collar'] += $qty;
                } elseif (str_contains($sName, 'CUFF') || str_contains($sCode, 'CUFF')) {
                    $colQuantities['cuff'] += $qty;
                } elseif (str_contains($sName, 'ASSAMBLE') || str_contains($sName, 'ASSEMBLE') || str_contains($sName, 'FRONT ATTACH') || str_contains($sName, 'SIDE ATTACH')) {
                    $colQuantities['assemble'] += $qty;
                } elseif (str_contains($sName, 'KAJA') || str_contains($sCode, 'KAJA')) {
                    $colQuantities['kaja'] += $qty;
                } elseif (str_contains($sName, 'BUTTON') || str_contains($sCode, 'BUTTON')) {
                    $colQuantities['button'] += $qty;
                } elseif (str_contains($sName, 'TRIM') || str_contains($sCode, 'TRIM')) {
                    $colQuantities['trimming'] += $qty;
                } elseif (str_contains($sName, 'CHECK') || str_contains($sCode, 'CHECK')) {
                    $colQuantities['checking'] += $qty;
                }
            }

            $deliveryQty = (float) ($dailyDeliveries[$dateStr] ?? 0);

            // Cumulative MTD Efficiency calculation
            $workedDaysCount++;
            $cumulativeDeliveries += $deliveryQty;
            $cumulativeTarget += $dailyTarget;
            $effPercent = $cumulativeTarget > 0 ? round(($cumulativeDeliveries / $cumulativeTarget) * 100, 1) : 0;

            $hasOt = isset($otDates[$dateStr]);
            $otText = $hasOt ? 'YES' : 'NO';

            foreach ($colQuantities as $k => $v) {
                $summaryColTotals[$k] += $v;
            }
            $summaryColTotals['ho_deliver'] += $deliveryQty;

            $rows[] = [
                'date' => $dFormatted,
                'raw_date' => $dateStr,
                'n_patti' => $colQuantities['n_patti'] > 0 ? number_format($colQuantities['n_patti'], 0) : '-',
                'back_shoulder' => $colQuantities['back_shoulder'] > 0 ? number_format($colQuantities['back_shoulder'], 0) : '-',
                'sleeve' => $colQuantities['sleeve'] > 0 ? number_format($colQuantities['sleeve'], 0) : '-',
                'collar' => $colQuantities['collar'] > 0 ? number_format($colQuantities['collar'], 0) : '-',
                'cuff' => $colQuantities['cuff'] > 0 ? number_format($colQuantities['cuff'], 0) : '-',
                'assemble' => $colQuantities['assemble'] > 0 ? number_format($colQuantities['assemble'], 0) : '-',
                'kaja' => $colQuantities['kaja'] > 0 ? number_format($colQuantities['kaja'], 0) : '-',
                'button' => $colQuantities['button'] > 0 ? number_format($colQuantities['button'], 0) : '-',
                'trimming' => $colQuantities['trimming'] > 0 ? number_format($colQuantities['trimming'], 0) : '-',
                'checking' => $colQuantities['checking'] > 0 ? number_format($colQuantities['checking'], 0) : '-',
                'ho_deliver' => $deliveryQty > 0 ? number_format($deliveryQty, 0) : '-',
                'efficiency' => $effPercent . '%',
                'efficiency_val' => $effPercent,
                'ot' => $otText,
                '_search_text' => strtolower(implode(' ', array_merge(
                    [$dFormatted, $deliveryQty, number_format($deliveryQty, 0), $effPercent, $effPercent . '%', $otText],
                    array_values($colQuantities),
                    array_map(fn($v) => number_format($v, 0), array_values($colQuantities))
                )))
            ];
        }

        // Store Stock: Checked qty ready in unit store waiting for delivery
        $storeStockQty = max(0, $summaryColTotals['checking'] - $summaryColTotals['ho_deliver']);
        $storeStockEff = $cumulativeTarget > 0 ? round(($storeStockQty / $cumulativeTarget) * 100, 1) : 0;

        $storeStockRow = [
            'label' => 'Store Stock',
            'ho_deliver' => $storeStockQty > 0 ? number_format($storeStockQty, 0) : '-',
            'efficiency' => $storeStockQty > 0 ? ($storeStockEff . '%') : '-',
        ];

        // Overall month efficiency
        $overallEfficiency = $cumulativeTarget > 0 ? round(($summaryColTotals['ho_deliver'] / $cumulativeTarget) * 100, 1) : 0;

        $totalRow = [
            'date' => 'Total',
            'n_patti' => $summaryColTotals['n_patti'] > 0 ? number_format($summaryColTotals['n_patti'], 0) : '-',
            'back_shoulder' => $summaryColTotals['back_shoulder'] > 0 ? number_format($summaryColTotals['back_shoulder'], 0) : '-',
            'sleeve' => $summaryColTotals['sleeve'] > 0 ? number_format($summaryColTotals['sleeve'], 0) : '-',
            'collar' => $summaryColTotals['collar'] > 0 ? number_format($summaryColTotals['collar'], 0) : '-',
            'cuff' => $summaryColTotals['cuff'] > 0 ? number_format($summaryColTotals['cuff'], 0) : '-',
            'assemble' => $summaryColTotals['assemble'] > 0 ? number_format($summaryColTotals['assemble'], 0) : '-',
            'kaja' => $summaryColTotals['kaja'] > 0 ? number_format($summaryColTotals['kaja'], 0) : '-',
            'button' => $summaryColTotals['button'] > 0 ? number_format($summaryColTotals['button'], 0) : '-',
            'trimming' => $summaryColTotals['trimming'] > 0 ? number_format($summaryColTotals['trimming'], 0) : '-',
            'checking' => $summaryColTotals['checking'] > 0 ? number_format($summaryColTotals['checking'], 0) : '-',
            'ho_deliver' => $summaryColTotals['ho_deliver'] > 0 ? number_format($summaryColTotals['ho_deliver'], 0) : '-',
            'efficiency' => $overallEfficiency . '%',
            'ot' => '-'
        ];

        $divDays = $workedDaysCount > 0 ? $workedDaysCount : 1;
        $avgRow = [
            'date' => 'AVG',
            'n_patti' => number_format($summaryColTotals['n_patti'] / $divDays, 0),
            'back_shoulder' => number_format($summaryColTotals['back_shoulder'] / $divDays, 0),
            'sleeve' => number_format($summaryColTotals['sleeve'] / $divDays, 0),
            'collar' => number_format($summaryColTotals['collar'] / $divDays, 0),
            'cuff' => number_format($summaryColTotals['cuff'] / $divDays, 0),
            'assemble' => number_format($summaryColTotals['assemble'] / $divDays, 0),
            'kaja' => number_format($summaryColTotals['kaja'] / $divDays, 0),
            'button' => number_format($summaryColTotals['button'] / $divDays, 0),
            'trimming' => number_format($summaryColTotals['trimming'] / $divDays, 0),
            'checking' => number_format($summaryColTotals['checking'] / $divDays, 0),
            'ho_deliver' => number_format($summaryColTotals['ho_deliver'] / $divDays, 0),
            'efficiency' => '-',
            'ot' => '-'
        ];

        $meta = [
            'report_title' => $reportTitle,
            'report_period' => $periodShortLabel,
            'target_qty' => number_format($dailyTarget, 0),
            'unit_label' => $unitLabel,
            'working_days' => $totalWorkingDaysInMonth,
            'monthly_target' => number_format($dailyTarget * $totalWorkingDaysInMonth, 0),
            'store_stock_row' => $storeStockRow,
            'total_row' => $totalRow,
            'avg_row' => $avgRow,
        ];

        return [
            'calcFromDate' => $calcFromDate,
            'calcToDate' => $calcToDate,
            'unitId' => $unitId,
            'unitName' => $unitName,
            'rows' => $rows,
            'totalRow' => $totalRow,
            'avgRow' => $avgRow,
            'meta' => $meta
        ];
    }

    public function getUnitLineDrilldownData(Request $request)
    {
        $dateStr = $this->parseReportDate($request->date);
        if (!$dateStr) {
            $dateStr = $request->date;
        }
        $op = strtolower(trim($request->op ?? ''));
        $unitId = $request->unit_id;
        $brandId = $request->brand_id;

        $unitObj = $unitId ? ServiceProvider::find($unitId) : null;
        $unitName = $unitObj ? $unitObj->name : 'All Units';
        $displayDate = $dateStr ? Carbon::parse($dateStr)->format('d-m-Y') : '';

        // If op is ho_deliver
        if ($op === 'ho_deliver') {
            $query = DB::table('production_receipts')
                ->join('production_receipt_items', 'production_receipts.id', '=', 'production_receipt_items.production_receipt_id')
                ->join('job_card_entries', 'production_receipts.job_card_id', '=', 'job_card_entries.id')
                ->leftJoin('service_providers', 'job_card_entries.service_provider_id', '=', 'service_providers.id')
                ->leftJoin('users', 'production_receipts.employee_id', '=', 'users.id')
                ->where('production_receipts.receipt_date', $dateStr)
                ->select([
                    'production_receipts.receipt_no',
                    'production_receipts.receipt_date',
                    'job_card_entries.job_card_no',
                    'production_receipt_items.completed_qty',
                    'users.name as employee_name',
                    'service_providers.name as unit_name'
                ]);

            if ($unitId) {
                $query->where('job_card_entries.service_provider_id', $unitId);
            }
            if ($brandId) {
                $query->where('job_card_entries.brand_id', $brandId);
            }

            $items = $query->get();
            $totalQty = $items->sum('completed_qty');

            $rows = [];
            foreach ($items as $idx => $it) {
                $rows[] = [
                    'sno' => $idx + 1,
                    'job_card_no' => $it->job_card_no ?: '-',
                    'task_no' => $it->receipt_no ?: '-',
                    'service_code' => 'H.O DELIVER',
                    'service_name' => 'HEAD OFFICE RECEIPT',
                    'employee_name' => $it->employee_name ?: '-',
                    'issue_qty' => number_format((float)$it->completed_qty, 0),
                    'completed_qty' => number_format((float)$it->completed_qty, 0),
                    'status' => 'DELIVERED'
                ];
            }

            return response()->json([
                'success' => true,
                'title' => 'H.O DELIVER Breakdown',
                'date' => $displayDate,
                'unit_name' => $unitName,
                'op' => 'H.O DELIVER',
                'summary' => [
                    'total_qty' => number_format($totalQty, 0),
                    'total_tasks' => count($rows),
                    'total_employees' => $items->pluck('employee_name')->unique()->filter(fn($n) => $n && $n !== '-')->count()
                ],
                'rows' => $rows
            ]);
        }

        // For line operations from task_assign_employees
        $query = TaskAssignEmployee::whereDate('issue_date', $dateStr)
            ->whereNull('deleted_at')
            ->with(['service', 'employee', 'assignee', 'task.jobCard.serviceProvider']);

        if ($unitId) {
            $query->whereHas('task.jobCard', function ($jq) use ($unitId) {
                $jq->where('service_provider_id', $unitId);
            });
        }
        if ($brandId) {
            $query->whereHas('task.jobCard', function ($jq) use ($brandId) {
                $jq->where('brand_id', $brandId);
            });
        }

        $allAssigns = $query->get();

        $matchingAssigns = $allAssigns->filter(function ($as) use ($op) {
            $sName = strtoupper($as->service ? $as->service->service_name : '');
            $sCode = strtoupper($as->service ? $as->service->service_code : '');

            switch ($op) {
                case 'n_patti':
                    return str_contains($sName, 'N.PATTI') || str_contains($sCode, 'N.PATTI') || str_contains($sName, 'BUTTON PATTI');
                case 'back_shoulder':
                    return str_contains($sName, 'BACK & SHOULDER') || str_contains($sCode, 'BACK & SHOULDER') || (str_contains($sName, 'SHOULDER') && !str_contains($sName, 'SLEEVE'));
                case 'sleeve':
                    return (str_contains($sName, 'SLEEVE') || str_contains($sCode, 'SLEEVE')) && !str_contains($sName, 'SIDE ATTACH');
                case 'collar':
                    return str_contains($sName, 'COLLAR') || str_contains($sCode, 'COLLAR');
                case 'cuff':
                    return str_contains($sName, 'CUFF') || str_contains($sCode, 'CUFF');
                case 'assemble':
                    return str_contains($sName, 'ASSAMBLE') || str_contains($sName, 'ASSEMBLE') || str_contains($sName, 'FRONT ATTACH') || str_contains($sName, 'SIDE ATTACH');
                case 'kaja':
                    return str_contains($sName, 'KAJA') || str_contains($sCode, 'KAJA');
                case 'button':
                    return str_contains($sName, 'BUTTON') || str_contains($sCode, 'BUTTON');
                case 'trimming':
                    return str_contains($sName, 'TRIM') || str_contains($sCode, 'TRIM');
                case 'checking':
                    return str_contains($sName, 'CHECK') || str_contains($sCode, 'CHECK');
                default:
                    return true;
            }
        });

        $opTitles = [
            'n_patti' => 'N.PATTI',
            'back_shoulder' => 'BACK SHOULDER',
            'sleeve' => 'SLEEVE',
            'collar' => 'COLLAR',
            'cuff' => 'CUFF',
            'assemble' => 'ASSEMBLE',
            'kaja' => 'KAJA',
            'button' => 'BUTTON',
            'trimming' => 'TRIMMING',
            'checking' => 'CHECKING',
        ];
        $opTitle = $opTitles[$op] ?? strtoupper(str_replace('_', ' ', $op));

        $rows = [];
        $totalCompleted = 0;
        $idx = 0;
        foreach ($matchingAssigns as $as) {
            $idx++;
            $effQty = (float)($as->completed_qty > 0 ? $as->completed_qty : $as->issue_qty);
            $totalCompleted += $effQty;

            $empName = $as->employee ? $as->employee->name : ($as->assignee ? $as->assignee->name : '-');

            $rows[] = [
                'sno' => $idx,
                'job_card_no' => $as->task && $as->task->jobCard ? $as->task->jobCard->job_card_no : '-',
                'task_no' => $as->task ? $as->task->task_no : '-',
                'service_code' => $as->service ? ($as->service->service_code ?: '-') : '-',
                'service_name' => $as->service ? $as->service->service_name : '-',
                'employee_name' => $empName,
                'issue_qty' => number_format((float)$as->issue_qty, 0),
                'completed_qty' => number_format((float)$effQty, 0),
                'status' => $as->task ? strtoupper($as->task->status ?? 'ACTIVE') : 'ACTIVE'
            ];
        }

        $uniqueEmployees = $matchingAssigns->map(function ($as) {
            return $as->employee ? $as->employee->name : ($as->assignee ? $as->assignee->name : null);
        })->filter()->unique()->count();

        return response()->json([
            'success' => true,
            'title' => $opTitle . ' Breakdown',
            'date' => $displayDate,
            'unit_name' => $unitName,
            'op' => $opTitle,
            'summary' => [
                'total_qty' => number_format($totalCompleted, 0),
                'total_tasks' => count($rows),
                'total_employees' => $uniqueEmployees
            ],
            'rows' => $rows
        ]);
    }

    public function exportCuttingSectionAverageExcel(Request $request)
    {
        $reportData = $this->getCuttingSectionAverageData($request);
        $period = str_replace([' ', '/', '\\', ':', '*'], '_', $reportData['meta']['report_period'] ?? date('M_Y'));
        $fileName = 'HO_CUTTING_SECTION_AVERAGE_REPORT_' . $period . '_' . date('Ymd_His') . '.xlsx';

        return Excel::download(
            new CuttingSectionAverageExport(
                $reportData['cuttingEmployees'],
                $reportData['cuttingPlants'],
                $reportData['rows'],
                $reportData['totalRow'],
                $reportData['avgRow'],
                $reportData['meta']
            ),
            $fileName
        );
    }

    public function exportCuttingSectionAveragePdf(Request $request)
    {
        $reportData = $this->getCuttingSectionAverageData($request);
        $period = str_replace([' ', '/', '\\', ':', '*'], '_', $reportData['meta']['report_period'] ?? date('M_Y'));
        $fileName = 'HO_CUTTING_SECTION_AVERAGE_REPORT_' . $period . '_' . date('Ymd_His') . '.pdf';

        $pdf = Pdf::loadView('reports.production_report._cutting_section_average_print', [
            'cuttingEmployees' => $reportData['cuttingEmployees'],
            'cuttingPlants' => $reportData['cuttingPlants'],
            'rows' => $reportData['rows'],
            'totalRow' => $reportData['totalRow'],
            'avgRow' => $reportData['avgRow'],
            'meta' => $reportData['meta'],
            'unitName' => $reportData['unitName'] ?? null,
            'isPrint' => false
        ]);
        $pdf->setPaper('A3', 'landscape');

        return $pdf->download($fileName);
    }

    public function exportCuttingSectionAveragePrint(Request $request)
    {
        $reportData = $this->getCuttingSectionAverageData($request);

        return view('reports.production_report._cutting_section_average_print', [
            'cuttingEmployees' => $reportData['cuttingEmployees'],
            'cuttingPlants' => $reportData['cuttingPlants'],
            'rows' => $reportData['rows'],
            'totalRow' => $reportData['totalRow'],
            'avgRow' => $reportData['avgRow'],
            'meta' => $reportData['meta'],
            'unitName' => $reportData['unitName'] ?? null,
            'isPrint' => true
        ]);
    }

    public function exportStageWiseWipPdf(Request $request)
    {
        $request->merge([
            'export' => 1,
            'length' => -1,
            'start' => 0,
        ]);

        $payload = $this->getStageWiseWipData($request)->getData(true);
        $rows = $payload['data'] ?? [];
        $meta = $payload['meta'] ?? [];
        $allServices = $meta['services'] ?? [];

        $visibleServicesParam = trim((string) $request->get('visible_services', ''));
        if ($visibleServicesParam !== '') {
            if ($visibleServicesParam === 'none') {
                $visibleServices = [];
            } else {
                $allowedIds = array_map('strval', array_filter(explode(',', $visibleServicesParam)));
                $visibleServices = array_values(array_filter($allServices, function ($svc) use ($allowedIds) {
                    return in_array((string) ($svc['id'] ?? ''), $allowedIds, true);
                }));
            }
        } else {
            $visibleServices = $allServices;
        }

        $stageName = $meta['stage_name'] ?? 'CUTTING';
        $title = 'HO ' . $stageName . ' Section Stage Wise WIP Report';
        $safeStage = preg_replace('/[^A-Za-z0-9_-]+/', '_', $stageName);
        $fileName = 'HO_' . $safeStage . '_Stage_Wise_WIP_Report_' . date('Ymd_His') . '.pdf';

        $pdf = Pdf::loadView('reports.production_report._stage_wise_wip_pdf', [
            'title' => $title,
            'rows' => $rows,
            'meta' => $meta,
            'visibleServices' => $visibleServices,
            'filters' => [
                'from_date' => $request->get('from_date'),
                'to_date' => $request->get('to_date'),
                'search' => is_array($request->search) ? ($request->search['value'] ?? '') : $request->get('search', ''),
            ],
        ]);

        $pdf->setPaper('A3', 'landscape');

        return $pdf->download($fileName);
    }

    public function exportProductionPlanningPdf(Request $request)
    {
        $request->merge([
            'view_mode' => 'register',
            'export' => 1,
            'length' => -1,
            'start' => 0,
        ]);

        $payload = $this->getProductionPlanningData($request)->getData(true);
        $groups = $payload['register_groups'] ?? [];
        $meta = $payload['meta'] ?? [];

        $title = 'Production Planning Report';
        $fileName = 'Production_Planning_Report_' . date('Ymd_His') . '.pdf';

        $pdf = Pdf::loadView('reports.production_report._production_planning_pdf', [
            'title' => $title,
            'groups' => $groups,
            'meta' => $meta,
            'filters' => [
                'from_date' => $request->get('from_date'),
                'to_date' => $request->get('to_date'),
                'stage_id' => $request->get('stage_id'),
                'search' => is_array($request->search) ? ($request->search['value'] ?? '') : $request->get('search', ''),
            ],
        ]);

        $pdf->setPaper('A4', 'portrait');

        return $pdf->download($fileName);
    }

    public function exportProductionPlanningExcel(Request $request)
    {
        $request->merge([
            'view_mode' => 'register',
            'export' => 1,
            'length' => -1,
            'start' => 0,
        ]);

        $payload = $this->getProductionPlanningData($request)->getData(true);
        $groups = $payload['register_groups'] ?? [];
        $meta = $payload['meta'] ?? [];

        $title = 'Production Planning Report';
        $fileName = 'Production_Planning_Report_' . date('Ymd_His') . '.xlsx';

        return Excel::download(
            new ProductionPlanningExport(
                $title,
                $groups,
                $meta,
                [
                    'from_date' => $request->get('from_date'),
                    'to_date' => $request->get('to_date'),
                    'stage_id' => $request->get('stage_id'),
                    'search' => is_array($request->search) ? ($request->search['value'] ?? '') : $request->get('search', ''),
                ]
            ),
            $fileName
        );
    }

    private function parseReportDate($dateStr)
    {
        if (empty($dateStr) || $dateStr === 'DD-MM-YYYY' || trim($dateStr) === '') {
            return null;
        }
        try {
            return Carbon::createFromFormat('d-m-Y', trim($dateStr))->format('Y-m-d');
        } catch (\Exception $e) {
            try {
                $ts = strtotime(trim($dateStr));
                return ($ts !== false && $ts > 0) ? date('Y-m-d', $ts) : null;
            } catch (\Exception $e2) {
                return null;
            }
        }
    }

    public function getStageWiseWipData(Request $request)
    {
        $draw = intval($request->draw ?? 1);
        $start = intval($request->start ?? 0);
        $rawLength = $request->get('length');
        $length = ($rawLength !== null && intval($rawLength) == -1) ? -1 : intval($rawLength > 0 ? $rawLength : 10);
        $isExport = ($request->get('export') == 1) || ($request->get('all') == 1) || ($length < 0);
        $searchVal = $request->search;
        $search = is_array($searchVal) ? ($searchVal['value'] ?? '') : (is_string($searchVal) ? $searchVal : '');
        $search = trim($search);

        $stageId = $request->operation_stage_id ?: $request->stage_id;
        if (!$stageId) {
            $stageId = OperationStage::where('operation_stage_name', 'like', '%CUTTING%')->value('id') ?? 1;
        }
        $currentStage = OperationStage::find($stageId);

        $fromDate = $this->parseReportDate($request->from_date);
        $toDate = $this->parseReportDate($request->to_date);
        $brandId = $request->brand_id;
        $unitId = $request->unit_id;

        $services = ProductionService::where('operation_stage_id', $stageId)
            ->whereNull('deleted_at')
            ->where('status', 'Active')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['id', 'service_name', 'service_code']);

        // Base filter query without eager-loading so aggregate/ID queries stay lightweight
        $jcQuery = JobCardEntry::query()
            ->where('grand_total_qty', '>', 0)
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'Closed');
            })
            ->where(function ($q) use ($stageId) {
                $q->whereHas('operations', function ($oq) use ($stageId) {
                    $oq->where('operation_stage_id', $stageId);
                })
                ->orWhereExists(function ($tsub) use ($stageId) {
                    $tsub->select(DB::raw(1))
                        ->from('tasks')
                        ->leftJoin('process_schedules', 'tasks.stage_id', '=', 'process_schedules.id')
                        ->whereColumn('tasks.job_card_entry_id', 'job_card_entries.id')
                        ->whereNull('tasks.deleted_at')
                        ->where(function ($sq) use ($stageId) {
                            $sq->where('tasks.stage_id', $stageId)
                               ->orWhere('process_schedules.operation_stage_id', $stageId);
                        });
                });
            })
            ->whereNotExists(function ($sub) use ($stageId) {
                $sub->select(DB::raw(1))
                    ->from('tasks')
                    ->leftJoin('process_schedules', 'tasks.stage_id', '=', 'process_schedules.id')
                    ->whereColumn('tasks.job_card_entry_id', 'job_card_entries.id')
                    ->whereNull('tasks.deleted_at')
                    ->where('tasks.status', 'Completed')
                    ->where(function ($sq) use ($stageId) {
                        $sq->where('tasks.stage_id', $stageId)
                           ->orWhere('process_schedules.operation_stage_id', $stageId);
                    })
                    ->whereExists(function ($prSub) {
                        $prSub->select(DB::raw(1))
                            ->from('production_receipts')
                            ->whereColumn('production_receipts.job_card_id', 'job_card_entries.id');
                    });
            })
            ->whereNotExists(function ($laterSub) use ($stageId) {
                $laterSub->select(DB::raw(1))
                    ->from('tasks')
                    ->leftJoin('process_schedules', 'tasks.stage_id', '=', 'process_schedules.id')
                    ->whereColumn('tasks.job_card_entry_id', 'job_card_entries.id')
                    ->whereNull('tasks.deleted_at')
                    ->where(function ($lq) use ($stageId) {
                        $lq->whereExists(function ($laterOp) use ($stageId) {
                            $laterOp->select(DB::raw(1))
                                ->from('job_card_operations as jco_later')
                                ->whereColumn('jco_later.job_card_entry_id', 'job_card_entries.id')
                                ->whereRaw('jco_later.operation_stage_id = COALESCE(process_schedules.operation_stage_id, tasks.stage_id)')
                                ->whereRaw('jco_later.id > (
                                    SELECT MAX(jco_cur.id)
                                    FROM job_card_operations as jco_cur
                                    WHERE jco_cur.job_card_entry_id = job_card_entries.id
                                      AND jco_cur.operation_stage_id = ?
                                )', [$stageId]);
                        })->orWhere(function ($noCurOp) use ($stageId) {
                            $noCurOp->whereNotExists(function ($curCheck) use ($stageId) {
                                $curCheck->select(DB::raw(1))
                                    ->from('job_card_operations as jco_cur2')
                                    ->whereColumn('jco_cur2.job_card_entry_id', 'job_card_entries.id')
                                    ->where('jco_cur2.operation_stage_id', $stageId);
                            })->whereRaw('COALESCE(process_schedules.operation_stage_id, tasks.stage_id) > ?', [$stageId]);
                        });
                    });
            });

        if ((int) $stageId > 1) {
            $jcQuery->where(function ($readyQ) use ($stageId) {
                $readyQ->whereExists(function ($curTask) use ($stageId) {
                    $curTask->select(DB::raw(1))
                        ->from('tasks')
                        ->leftJoin('process_schedules', 'tasks.stage_id', '=', 'process_schedules.id')
                        ->whereColumn('tasks.job_card_entry_id', 'job_card_entries.id')
                        ->whereNull('tasks.deleted_at')
                        ->whereRaw('COALESCE(process_schedules.operation_stage_id, tasks.stage_id) = ?', [$stageId]);
                })
                ->orWhereExists(function ($curOp) use ($stageId) {
                    $curOp->select(DB::raw(1))
                        ->from('job_card_operations')
                        ->whereColumn('job_card_operations.job_card_entry_id', 'job_card_entries.id')
                        ->where('job_card_operations.operation_stage_id', $stageId)
                        ->whereNotNull('job_card_operations.inward_date');
                })
                ->orWhereExists(function ($prevTask) use ($stageId) {
                    $prevTask->select(DB::raw(1))
                        ->from('tasks')
                        ->leftJoin('process_schedules', 'tasks.stage_id', '=', 'process_schedules.id')
                        ->whereColumn('tasks.job_card_entry_id', 'job_card_entries.id')
                        ->whereNull('tasks.deleted_at')
                        ->where('tasks.status', 'Completed')
                        ->whereRaw('COALESCE(process_schedules.operation_stage_id, tasks.stage_id) = (
                            SELECT jco_prev.operation_stage_id
                            FROM job_card_operations as jco_prev
                            WHERE jco_prev.job_card_entry_id = job_card_entries.id
                              AND jco_prev.id < (
                                  SELECT MIN(jco_cur.id)
                                  FROM job_card_operations as jco_cur
                                  WHERE jco_cur.job_card_entry_id = job_card_entries.id
                                    AND jco_cur.operation_stage_id = ?
                              )
                            ORDER BY jco_prev.id DESC
                            LIMIT 1
                        )', [$stageId]);
                });
            });
        }

        $dateType = $request->get('date_type', 'issue_date');
        if ($fromDate || $toDate) {
            if ($dateType === 'inward_date') {
                $jcQuery->whereHas('operations', function ($oq) use ($stageId, $fromDate, $toDate) {
                    $oq->where('operation_stage_id', $stageId)
                       ->whereNotNull('inward_date');
                    if ($fromDate) {
                        $oq->where('inward_date', '>=', $fromDate);
                    }
                    if ($toDate) {
                        $oq->where('inward_date', '<=', $toDate);
                    }
                });
            } else {
                if ($fromDate) {
                    $jcQuery->where('job_card_date', '>=', $fromDate);
                }
                if ($toDate) {
                    $jcQuery->where('job_card_date', '<=', $toDate);
                }
            }
        }
        if ($brandId) {
            $jcQuery->where('brand_id', $brandId);
        }
        if ($unitId) {
            $jcQuery->where(function ($uq) use ($stageId, $unitId) {
                $uq->whereExists(function ($opSub) use ($stageId, $unitId) {
                    $opSub->select(DB::raw(1))
                        ->from('job_card_operations as jco_u')
                        ->whereColumn('jco_u.job_card_entry_id', 'job_card_entries.id')
                        ->where('jco_u.operation_stage_id', $stageId)
                        ->where('jco_u.service_provider_id', $unitId);
                })->orWhere(function ($fallbackQ) use ($stageId, $unitId) {
                    $fallbackQ->where('job_card_entries.service_provider_id', $unitId)
                        ->whereNotExists(function ($opAny) use ($stageId) {
                            $opAny->select(DB::raw(1))
                                ->from('job_card_operations as jco_any')
                                ->whereColumn('jco_any.job_card_entry_id', 'job_card_entries.id')
                                ->where('jco_any.operation_stage_id', $stageId)
                                ->whereNotNull('jco_any.service_provider_id');
                        });
                });
            });
        }

        if ($search !== '') {
            $jcQuery->where(function ($q) use ($search) {
                $q->where('job_card_no', 'like', "%{$search}%")
                  ->orWhere('reference_no', 'like', "%{$search}%")
                  ->orWhere('grand_total_qty', 'like', "%{$search}%")
                  ->orWhere('total_qty_fs', 'like', "%{$search}%")
                  ->orWhere('total_qty_hs', 'like', "%{$search}%")
                  ->orWhere('job_card_date', 'like', "%{$search}%")
                  ->orWhere('delivery_date', 'like', "%{$search}%")
                  ->orWhereHas('brand', function ($bq) use ($search) {
                      $bq->where('brand_name', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%");
                  })
                  ->orWhereHas('fabricDetails', function ($fq) use ($search) {
                      $fq->where('art_no', 'like', "%{$search}%")
                         ->orWhere('mtr', 'like', "%{$search}%");
                  });
            });
        }

        // Single query for count, all matching IDs, brand_ids, and header qty sums
        $matchingJcs = (clone $jcQuery)
            ->select('id', 'brand_id', 'grand_total_qty', 'total_qty_fs', 'total_qty_hs')
            ->get();

        $totalRecords = $matchingJcs->count();
        $recordsFiltered = $totalRecords;
        $allJcIds = $matchingJcs->pluck('id')->all();

        $totalCuttingSum = (float) $matchingJcs->sum('grand_total_qty');
        $totalFsSum = (float) $matchingJcs->sum('total_qty_fs');
        $totalHsSum = (float) $matchingJcs->sum('total_qty_hs');

        $allStyles = Style::whereNull('deleted_at')->orderBy('id')->get(['id', 'style_name', 'code']);
        $styleKeys = [];
        foreach ($allStyles as $st) {
            $sKey = $st->code ?: $st->style_name;
            $styleKeys[$sKey] = $sKey;
        }

        $matrix = [];
        $matrix['TOTAL'] = array_fill_keys(array_keys($styleKeys), 0);
        $matrix['TOTAL']['TOTAL'] = 0;

        $totalMtrsSum = 0.0;
        $totalEstQtySum = 0.0;
        $totalStoreStockSum = 0.0;
        $serviceWipSums = [];
        $rows = [];
        $moreThan5DaysCount = 0;

        if (!empty($allJcIds)) {
            $pageQuery = (clone $jcQuery)
                ->orderBy('job_card_date', 'asc')
                ->orderBy('id', 'asc')
                ->with([
                    'brand:id,brand_name,code',
                    'issueItems:id,job_card_entry_id,qty_issue',
                    'purchaseOrder.items.style:id,style_name,code',
                    'fabricDetails:id,job_card_entry_id,stock_entry_id,art_no,mtr,fs_qty,hs_qty',
                    'fabricDetails.layMarks:id,job_card_fabric_detail_id,lay_mark_meter,no_of_lay',
                    'operations' => function ($q) use ($stageId) {
                        $q->where('operation_stage_id', $stageId);
                    },
                ]);
            if (!$isExport) {
                $pageQuery->skip($start)->take($length);
            }
            $pageJobCards = $pageQuery->get();
            $pageJobCardIds = $pageJobCards->pluck('id')->all();

            $seStyles = [];
            $nextSchedules = collect();
            $receipts = [];
            $movements = [];
            $pageServiceStats = [];

            if (!empty($pageJobCardIds)) {
                $pageSeIds = $pageJobCards->flatMap->fabricDetails->pluck('stock_entry_id')->filter()->unique()->values()->all();
                if (!empty($pageSeIds)) {
                    $seStyles = DB::table('stock_entry_items')
                        ->join('styles', 'stock_entry_items.style_id', '=', 'styles.id')
                        ->whereIn('stock_entry_items.stock_entry_id', $pageSeIds)
                        ->whereNull('stock_entry_items.deleted_at')
                        ->select('stock_entry_items.stock_entry_id', 'styles.id as style_id', 'styles.code', 'styles.style_name', 'stock_entry_items.art_no')
                        ->distinct()
                        ->get()
                        ->groupBy('stock_entry_id');
                }

                $nextSchedules = DB::table('process_schedules as ps')
                    ->leftJoin('service_providers as sp', 'ps.scheduled_to', '=', 'sp.id')
                    ->whereIn('ps.job_card_entry_id', $pageJobCardIds)
                    ->where('ps.operation_stage_id', '>', $stageId)
                    ->whereNotNull('ps.start_date')
                    ->where('ps.start_date', '!=', '0000-00-00')
                    ->orderBy('ps.operation_stage_id', 'asc')
                    ->select('ps.*', 'sp.name as scheduled_unit_name')
                    ->get()
                    ->groupBy('job_card_entry_id');

                $nextOperations = DB::table('job_card_operations as jco')
                    ->leftJoin('service_providers as sp', 'jco.service_provider_id', '=', 'sp.id')
                    ->whereIn('jco.job_card_entry_id', $pageJobCardIds)
                    ->where('jco.operation_stage_id', '>', $stageId)
                    ->orderBy('jco.operation_stage_id', 'asc')
                    ->select('jco.job_card_entry_id', 'jco.operation_stage_id', 'sp.name as unit_name')
                    ->get()
                    ->groupBy('job_card_entry_id');

                $receipts = DB::table('production_receipts')
                    ->join('production_receipt_items', 'production_receipts.id', '=', 'production_receipt_items.production_receipt_id')
                    ->whereIn('production_receipts.job_card_id', $pageJobCardIds)
                    ->whereNotExists(function ($sub) use ($stageId) {
                        $sub->select(DB::raw(1))
                            ->from('job_card_operations as jco')
                            ->whereColumn('jco.job_card_entry_id', 'production_receipts.job_card_id')
                            ->where('jco.operation_stage_id', '>=', $stageId)
                            ->whereNotNull('jco.outward_date');
                    })
                    ->select('production_receipts.job_card_id', DB::raw('SUM(production_receipt_items.completed_qty) as total_received'))
                    ->groupBy('production_receipts.job_card_id')
                    ->pluck('total_received', 'production_receipts.job_card_id')
                    ->toArray();

                $movements = DB::table('production_movements')
                    ->whereIn('job_card_id', $pageJobCardIds)
                    ->where('operation_stage_id', $stageId)
                    ->whereNull('deleted_at')
                    ->whereNotExists(function ($sub) use ($stageId) {
                        $sub->select(DB::raw(1))
                            ->from('job_card_operations as jco')
                            ->whereColumn('jco.job_card_entry_id', 'production_movements.job_card_id')
                            ->where('jco.operation_stage_id', '>=', $stageId)
                            ->whereNotNull('jco.outward_date');
                    })
                    ->select('job_card_id', DB::raw('SUM(outward_qty) as total_outward'))
                    ->groupBy('job_card_id')
                    ->pluck('total_outward', 'job_card_id')
                    ->toArray();

                $serviceIds = $services->pluck('id')->all();
                if (!empty($serviceIds)) {
                    $statsRows = DB::table('task_assign_employees as tae')
                        ->join('tasks as t', 'tae.task_id', '=', 't.id')
                        ->whereIn('t.job_card_entry_id', $pageJobCardIds)
                        ->whereIn('tae.service_id', $serviceIds)
                        ->whereNull('tae.deleted_at')
                        ->whereNull('t.deleted_at')
                        ->select(
                            't.job_card_entry_id',
                            'tae.service_id',
                            DB::raw('SUM(tae.issue_qty) as issued'),
                            DB::raw('SUM(tae.completed_qty) as completed')
                        )
                        ->groupBy('t.job_card_entry_id', 'tae.service_id')
                        ->get();

                    foreach ($statsRows as $sr) {
                        $pageServiceStats[$sr->job_card_entry_id][$sr->service_id] = $sr;
                    }
                }
            }

            $serviceIds = $services->pluck('id')->all();
            $jcQtyById = $matchingJcs->pluck('grand_total_qty', 'id')->all();
            foreach ($serviceIds as $svcId) {
                $serviceWipSums[$svcId] = 0.0;
            }

            // Global totals across all matching job cards
            $jcTotalMtrsById = [];
            foreach (array_chunk($allJcIds, 1000) as $idChunk) {
                $chunkMtrsRows = DB::table('job_card_lay_marks as jclm')
                    ->join('job_card_fabric_details as jcfd', 'jclm.job_card_fabric_detail_id', '=', 'jcfd.id')
                    ->whereIn('jcfd.job_card_entry_id', $idChunk)
                    ->whereNull('jcfd.deleted_at')
                    ->select(
                        'jcfd.job_card_entry_id',
                        DB::raw('SUM(jclm.lay_mark_meter * CASE WHEN COALESCE(jclm.no_of_lay, 0) > 0 THEN jclm.no_of_lay ELSE 1 END) as jc_mtrs')
                    )
                    ->groupBy('jcfd.job_card_entry_id')
                    ->get();

                foreach ($chunkMtrsRows as $mr) {
                    $jcMtrs = (float) $mr->jc_mtrs;
                    $totalMtrsSum += $jcMtrs;
                    $jcTotalMtrsById[$mr->job_card_entry_id] = ($jcTotalMtrsById[$mr->job_card_entry_id] ?? 0.0) + $jcMtrs;
                }

                $chunkHasCompleted = [];
                $chunkHasPending = [];
                if (!empty($serviceIds)) {
                    $chunkSvcStats = DB::table('task_assign_employees')
                        ->join('tasks', 'task_assign_employees.task_id', '=', 'tasks.id')
                        ->whereIn('tasks.job_card_entry_id', $idChunk)
                        ->whereIn('task_assign_employees.service_id', $serviceIds)
                        ->whereNull('task_assign_employees.deleted_at')
                        ->whereNull('tasks.deleted_at')
                        ->select(
                            'tasks.job_card_entry_id',
                            'task_assign_employees.service_id',
                            DB::raw('SUM(task_assign_employees.issue_qty) as issued'),
                            DB::raw('SUM(task_assign_employees.completed_qty) as completed')
                        )
                        ->groupBy('tasks.job_card_entry_id', 'task_assign_employees.service_id')
                        ->get();

                    foreach ($chunkSvcStats as $cs) {
                        $issued = (float) $cs->issued;
                        $completed = (float) $cs->completed;
                        if ($issued > 0 || $completed > 0) {
                            $wip = max(0, $issued - $completed);
                            $serviceWipSums[$cs->service_id] = ($serviceWipSums[$cs->service_id] ?? 0) + $wip;
                            if ($wip == 0 && $completed > 0) {
                                $chunkHasCompleted[$cs->job_card_entry_id] = true;
                            } elseif ($wip > 0) {
                                $chunkHasPending[$cs->job_card_entry_id] = true;
                            }
                        }
                    }
                }

                $eligibleStoreJcIds = [];
                foreach ($idChunk as $cid) {
                    if (!empty($chunkHasCompleted[$cid]) && empty($chunkHasPending[$cid])) {
                        $eligibleStoreJcIds[] = $cid;
                    }
                }
                if (!empty($eligibleStoreJcIds)) {
                    $chunkReceipts = DB::table('production_receipts')
                        ->join('production_receipt_items', 'production_receipts.id', '=', 'production_receipt_items.production_receipt_id')
                        ->whereIn('production_receipts.job_card_id', $eligibleStoreJcIds)
                        ->whereNotExists(function ($sub) use ($stageId) {
                            $sub->select(DB::raw(1))
                                ->from('job_card_operations as jco')
                                ->whereColumn('jco.job_card_entry_id', 'production_receipts.job_card_id')
                                ->where('jco.operation_stage_id', '>=', $stageId)
                                ->whereNotNull('jco.outward_date');
                        })
                        ->select('production_receipts.job_card_id', DB::raw('SUM(production_receipt_items.completed_qty) as total_received'))
                        ->groupBy('production_receipts.job_card_id')
                        ->pluck('total_received', 'production_receipts.job_card_id')
                        ->toArray();

                    $chunkMovements = DB::table('production_movements')
                        ->whereIn('job_card_id', $eligibleStoreJcIds)
                        ->where('operation_stage_id', $stageId)
                        ->whereNull('deleted_at')
                        ->whereNotExists(function ($sub) use ($stageId) {
                            $sub->select(DB::raw(1))
                                ->from('job_card_operations as jco')
                                ->whereColumn('jco.job_card_entry_id', 'production_movements.job_card_id')
                                ->where('jco.operation_stage_id', '>=', $stageId)
                                ->whereNotNull('jco.outward_date');
                        })
                        ->select('job_card_id', DB::raw('SUM(outward_qty) as total_outward'))
                        ->groupBy('job_card_id')
                        ->pluck('total_outward', 'job_card_id')
                        ->toArray();

                    foreach ($eligibleStoreJcIds as $cid) {
                        $totalStoreStockSum += isset($chunkReceipts[$cid])
                            ? (float) $chunkReceipts[$cid]
                            : (isset($chunkMovements[$cid]) ? (float) $chunkMovements[$cid] : 0);
                    }
                }
            }

            // Abstract matrix: Brand x Style
            $matchingBrandIds = $matchingJcs->pluck('brand_id')->filter()->unique()->all();
            $brandsById = !empty($matchingBrandIds)
                ? Brand::whereNull('deleted_at')->whereIn('id', $matchingBrandIds)->orderBy('brand_name')->get(['id', 'brand_name', 'code'])->keyBy('id')
                : collect();

            foreach ($brandsById as $br) {
                $bKey = $br->code ?: $br->brand_name;
                $matrix[$bKey] = array_fill_keys(array_keys($styleKeys), 0);
                $matrix[$bKey]['TOTAL'] = 0;
            }
            // Keep TOTAL at the end of $matrix
            $totalRowInit = $matrix['TOTAL'];
            unset($matrix['TOTAL']);
            $matrix['TOTAL'] = $totalRowInit;

            $allFdSeList = collect();
            foreach (array_chunk($allJcIds, 1000) as $idChunk) {
                $allFdSeList = $allFdSeList->concat(
                    DB::table('job_card_fabric_details')
                        ->whereIn('job_card_entry_id', $idChunk)
                        ->whereNull('deleted_at')
                        ->whereNotNull('stock_entry_id')
                        ->select('job_card_entry_id', 'stock_entry_id')
                        ->distinct()
                        ->get()
                );
            }

            $allSeIds = $allFdSeList->pluck('stock_entry_id')->unique()->all();
            $seToStyleMap = [];
            $seStyleConsMap = [];
            if (!empty($allSeIds)) {
                foreach (array_chunk($allSeIds, 1000) as $seChunk) {
                    $chunkRows = DB::table('stock_entry_items')
                        ->join('styles', 'stock_entry_items.style_id', '=', 'styles.id')
                        ->whereIn('stock_entry_items.stock_entry_id', $seChunk)
                        ->whereNull('stock_entry_items.deleted_at')
                        ->select('stock_entry_items.stock_entry_id', 'styles.id as style_id', DB::raw('COALESCE(styles.code, styles.style_name) as style_code'))
                        ->distinct()
                        ->get();
                    foreach ($chunkRows as $cr) {
                        if (!isset($seToStyleMap[$cr->stock_entry_id])) {
                            $seToStyleMap[$cr->stock_entry_id] = $cr->style_code;
                        }
                        $seStyleConsMap[$cr->stock_entry_id][] = [
                            'style_id' => $cr->style_id,
                        ];
                    }
                }
            }

            $styleBrandConsumptions = DB::table('style_brand_consumptions')
                ->get()
                ->groupBy(function ($item) {
                    return $item->style_id . '_' . $item->brand_id;
                });

            $jcSeListMap = [];
            foreach ($allFdSeList as $fdSe) {
                $jcSeListMap[$fdSe->job_card_entry_id][] = $fdSe->stock_entry_id;
            }

            foreach ($matchingJcs as $mRow) {
                $mMtrs = (float) ($jcTotalMtrsById[$mRow->id] ?? 0.0);
                if ($mMtrs <= 0) {
                    continue;
                }
                $mStyleAvgCons = 0.0;
                $mBrandId = $mRow->brand_id;
                $mResolved = [];
                foreach (($jcSeListMap[$mRow->id] ?? []) as $seId) {
                    foreach (($seStyleConsMap[$seId] ?? []) as $stMeta) {
                        $mResolved[] = $stMeta;
                    }
                }
                if ($mBrandId && !empty($mResolved)) {
                    foreach ($mResolved as $stMeta) {
                        $bKey = $stMeta['style_id'] . '_' . $mBrandId;
                        if (isset($styleBrandConsumptions[$bKey])) {
                            $bVal = (float) ($styleBrandConsumptions[$bKey]->first()->average_consumption ?? 0);
                            if ($bVal > 0) {
                                $mStyleAvgCons = $bVal;
                                break;
                            }
                        }
                    }
                }
                if ($mStyleAvgCons > 0) {
                    $totalEstQtySum += round($mMtrs / $mStyleAvgCons);
                }
            }

            $jcPrimaryStyle = [];
            foreach ($allFdSeList as $fdSe) {
                if (!isset($jcPrimaryStyle[$fdSe->job_card_entry_id]) && isset($seToStyleMap[$fdSe->stock_entry_id])) {
                    $jcPrimaryStyle[$fdSe->job_card_entry_id] = $seToStyleMap[$fdSe->stock_entry_id];
                }
            }

            foreach ($matchingJcs as $mRow) {
                $brandObj = $mRow->brand_id ? ($brandsById[$mRow->brand_id] ?? null) : null;
                $bKey = $brandObj ? ($brandObj->code ?: $brandObj->brand_name) : 'OTHER';
                $stCode = $jcPrimaryStyle[$mRow->id] ?? 'PLN';
                if (!isset($styleKeys[$stCode])) {
                    $stCode = 'PLN';
                }
                $qty = (float) $mRow->grand_total_qty;
                if (!isset($matrix[$bKey])) {
                    $matrix[$bKey] = array_fill_keys(array_keys($styleKeys), 0);
                    $matrix[$bKey]['TOTAL'] = 0;
                }
                $matrix[$bKey][$stCode] = ($matrix[$bKey][$stCode] ?? 0) + $qty;
                $matrix[$bKey]['TOTAL'] += $qty;
                $matrix['TOTAL'][$stCode] = ($matrix['TOTAL'][$stCode] ?? 0) + $qty;
                $matrix['TOTAL']['TOTAL'] += $qty;
            }

            foreach ($matrix as $bKey => $bData) {
                if ($bKey !== 'TOTAL' && empty($bData['TOTAL'])) {
                    unset($matrix[$bKey]);
                }
            }

            $index = $start + 1;
            $now = Carbon::now();

            foreach ($pageJobCards as $jc) {
                $dateStr = $jc->job_card_date ? date('d-m-Y', strtotime($jc->job_card_date)) : '-';
                $stageOp = $jc->operations->first();
                $inwardDateStr = ($stageOp && $stageOp->inward_date) ? date('d-m-Y', strtotime($stageOp->inward_date)) : '-';
                $cutNo = $jc->job_card_no ?? $jc->reference_no ?? '-';
                $totalMtrs = 0.0;
                foreach ($jc->fabricDetails as $fd) {
                    if ($fd->layMarks && $fd->layMarks->count() > 0) {
                        foreach ($fd->layMarks as $lm) {
                            $lay = (float) $lm->no_of_lay;
                            if ($lay <= 0) {
                                $lay = 1;
                            }
                            $totalMtrs += ((float) $lm->lay_mark_meter * $lay);
                        }
                    } elseif (!empty($fd->total_meter)) {
                        $totalMtrs += (float) $fd->total_meter;
                    }
                }

                $jcStyles = [];
                $whiteArtNos = [];
                foreach ($jc->fabricDetails as $fd) {
                    $fdArt = trim($fd->art_no ?? '');
                    if ($fd->stock_entry_id && isset($seStyles[$fd->stock_entry_id])) {
                        foreach ($seStyles[$fd->stock_entry_id] as $st) {
                            $stCode = $st->code ?: $st->style_name;
                            $jcStyles[$stCode] = $stCode;
                            $isWhite = (strtoupper($stCode) === 'WHT' || strtoupper($st->style_name ?? '') === 'WHITE');
                            if ($isWhite) {
                                $art = $fdArt ?: trim($st->art_no ?? '');
                                if ($art !== '') {
                                    $whiteArtNos[$art] = $art;
                                }
                            }
                        }
                    }
                }

                $hasWhiteStyle = false;
                foreach ($jcStyles as $stCode) {
                    if (strtoupper($stCode) === 'WHT' || strtoupper($stCode) === 'WHITE') {
                        $hasWhiteStyle = true;
                        break;
                    }
                }
                if ($hasWhiteStyle && empty($whiteArtNos)) {
                    foreach ($jc->fabricDetails as $fd) {
                        $art = trim($fd->art_no ?? '');
                        if ($art !== '') {
                            $whiteArtNos[$art] = $art;
                        }
                    }
                }

                $styleParts = [];
                foreach ($jcStyles as $stCode) {
                    $isWhite = (strtoupper($stCode) === 'WHT' || strtoupper($stCode) === 'WHITE');
                    if ($isWhite && !empty($whiteArtNos)) {
                        $styleParts[] = $stCode . ' - ' . implode(', ', $whiteArtNos);
                    } else {
                        $styleParts[] = $stCode;
                    }
                }
                $styleDisplay = !empty($styleParts) ? implode(', ', $styleParts) : 'PLN';

                $fsQty = (float) ($jc->total_qty_fs ?: $jc->fs_qty ?: $jc->fabricDetails->sum('fs_qty'));
                $hsQty = (float) ($jc->total_qty_hs ?: $jc->hs_qty ?: $jc->fabricDetails->sum('hs_qty'));
                $totalCuttingQty = (float) ($jc->grand_total_qty ?: ($fsQty + $hsQty));
                $deliveryDate = $jc->delivery_date ? date('d-m-Y', strtotime($jc->delivery_date)) : '-';

                $pageStyleAvgCons = 0.0;
                $pageResolvedStyleIds = [];
                if ($jc->purchaseOrder && $jc->purchaseOrder->items->isNotEmpty()) {
                    foreach ($jc->purchaseOrder->items as $poItem) {
                        if ($poItem->style) {
                            $pageResolvedStyleIds[] = $poItem->style->id;
                        }
                    }
                }
                if (empty($pageResolvedStyleIds)) {
                    foreach ($jc->fabricDetails as $fd) {
                        if ($fd->stock_entry_id && isset($seStyles[$fd->stock_entry_id])) {
                            foreach ($seStyles[$fd->stock_entry_id] as $st) {
                                $pageResolvedStyleIds[] = $st->style_id;
                            }
                        }
                    }
                }
                if ($jc->brand_id && !empty($pageResolvedStyleIds)) {
                    foreach ($pageResolvedStyleIds as $stId) {
                        $bKey = $stId . '_' . $jc->brand_id;
                        if (isset($styleBrandConsumptions[$bKey])) {
                            $bVal = (float) ($styleBrandConsumptions[$bKey]->first()->average_consumption ?? 0);
                            if ($bVal > 0) {
                                $pageStyleAvgCons = $bVal;
                                break;
                            }
                        }
                    }
                }
                $estQty = ($pageStyleAvgCons > 0) ? round($totalMtrs / $pageStyleAvgCons) : 0;

                $daysInWip = $jc->job_card_date ? Carbon::parse($jc->job_card_date)->diffInDays($now) : 0;
                if ($daysInWip > 5) {
                    $moreThan5DaysCount++;
                }

                $nextSched = isset($nextSchedules[$jc->id]) ? $nextSchedules[$jc->id]->first() : null;
                $cuttingSentDate = ($nextSched && $nextSched->start_date) ? date('d-m-Y', strtotime($nextSched->start_date)) : '-';
                $daysTaken = ($nextSched && $nextSched->start_date && $jc->job_card_date) ? Carbon::parse($jc->job_card_date)->diffInDays(Carbon::parse($nextSched->start_date)) : '-';
                $outwardDateStr = ($stageOp && $stageOp->outward_date) ? date('d-m-Y', strtotime($stageOp->outward_date)) : '-';
                $nextOp = isset($nextOperations[$jc->id]) ? $nextOperations[$jc->id]->first() : null;
                $outwardUnit = ($nextOp && !empty($nextOp->unit_name))
                    ? $nextOp->unit_name
                    : (($nextSched && !empty($nextSched->scheduled_unit_name)) ? $nextSched->scheduled_unit_name : '-');

                $stStock = isset($receipts[$jc->id]) ? (float) $receipts[$jc->id] : (isset($movements[$jc->id]) ? (float) $movements[$jc->id] : 0);

                $jcStats = $pageServiceStats[$jc->id] ?? [];
                $serviceCols = [];
                $hasCompletedService = false;
                $hasPendingService = false;
                foreach ($services as $svc) {
                    $stat = $jcStats[$svc->id] ?? null;
                    if ($stat) {
                        $issued = (float) $stat->issued;
                        $completed = (float) $stat->completed;
                        $wip = max(0, $issued - $completed);

                        if ($wip == 0 && $completed > 0) {
                            $hasCompletedService = true;
                            $serviceCols['svc_' . $svc->id] = '<span class="text-success fw-bold fs-5" title="Completed"><i class="ri ri-check-line"></i></span>';
                        } elseif ($wip > 0) {
                            $hasPendingService = true;
                            $serviceCols['svc_' . $svc->id] = '<span class="fw-bold text-dark">' . number_format($wip, 0) . '</span>';
                        } else {
                            $serviceCols['svc_' . $svc->id] = '<span class="text-muted">-</span>';
                        }
                    } else {
                        $serviceCols['svc_' . $svc->id] = '<span class="text-muted">-</span>';
                    }
                }

                if (!$hasCompletedService || $hasPendingService) {
                    $stStock = 0;
                }

                $rows[] = array_merge([
                    's_no' => $index++,
                    'date' => $dateStr,
                    'inward_date' => $inwardDateStr,
                    'cut_no' => '<strong>' . htmlspecialchars($cutNo) . '</strong>',
                    'mtrs' => number_format($totalMtrs, 1),
                    'est_qty' => number_format($estQty, 0),
                    'style' => htmlspecialchars($styleDisplay),
                    'fs_qty' => number_format($fsQty, 0),
                    'hs_qty' => number_format($hsQty, 0),
                    'total_cutting_qty' => '<strong>' . number_format($totalCuttingQty, 0) . '</strong>',
                    'delivery_date' => $deliveryDate,
                ], $serviceCols, [
                    'days_in_wip' => $daysInWip,
                    'is_over_5_days' => $daysInWip > 5,
                    'cutting_sent_date' => $cuttingSentDate,
                    'days_taken' => $daysTaken,
                    'outward_date' => $outwardDateStr,
                    'outward_unit' => htmlspecialchars($outwardUnit),
                    'store_stock' => $stStock > 0 ? number_format($stStock, 0) : '-',
                ]);
            }
        }

        $serviceTotals = [];
        foreach ($services as $svc) {
            $serviceTotals[$svc->id] = (float) ($serviceWipSums[$svc->id] ?? 0);
        }

        $pageData = $rows;

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $recordsFiltered,
            'data' => $pageData,
            'meta' => [
                'stage_id' => $stageId,
                'stage_name' => $currentStage->operation_stage_name ?? 'CUTTING',
                'services' => $services->map(fn($s) => ['id' => $s->id, 'name' => $s->service_name, 'code' => $s->service_code])->values(),
                'more_than_5_days' => $moreThan5DaysCount,
                'totals' => [
                    'mtrs' => number_format($totalMtrsSum, 1),
                    'est_qty' => number_format($totalEstQtySum, 0),
                    'fs_qty' => number_format($totalFsSum, 0),
                    'hs_qty' => number_format($totalHsSum, 0),
                    'total_cutting_qty' => number_format($totalCuttingSum, 0),
                    'services' => array_map(fn($v) => $v > 0 ? number_format($v, 0) : '-', $serviceTotals),
                    'store_stock' => number_format($totalStoreStockSum, 0),
                ],
                'abstract_matrix' => [
                    'columns' => array_values($styleKeys),
                    'rows' => $matrix,
                ]
            ]
        ]);
    }

    public function getProductionPlanningData(Request $request)
    {
        $draw = intval($request->draw ?? 1);
        $start = intval($request->start ?? 0);
        $rawLength = $request->get('length');
        $length = ($rawLength !== null && intval($rawLength) == -1) ? -1 : intval($rawLength > 0 ? $rawLength : 10);
        $isExport = ($request->get('export') == 1) || ($request->get('all') == 1) || ($length < 0);
        $searchVal = $request->search;
        $search = is_array($searchVal) ? ($searchVal['value'] ?? '') : (is_string($searchVal) ? $searchVal : '');
        $search = trim($search);

        $fromDate = $this->parseReportDate($request->from_date);
        $toDate = $this->parseReportDate($request->to_date);

        if (!$fromDate && !$toDate) {
            $fromDate = Carbon::today()->format('Y-m-d');
            $toDate = Carbon::today()->format('Y-m-d');
        } elseif (!$fromDate) {
            $fromDate = $toDate;
        } elseif (!$toDate) {
            $toDate = $fromDate;
        }

        $stageId = intval($request->get('stage_id', 1));
        if ($stageId <= 0) {
            $stageId = 1;
        }

        $currentStage = OperationStage::find($stageId);
        $stageName = $currentStage ? strtoupper($currentStage->operation_stage_name) : 'CUTTING';

        $unitId = $request->unit_id;
        $brandId = $request->brand_id;

        $assignQuery = TaskAssignEmployee::with([
            'employee:id,name,emp_id',
            'service:id,service_name,service_code,operation_stage_id,timing,pcs',
            'task.jobCard.brand',
            'task.jobCard.style',
            'task.jobCard.item.style',
            'task.jobCard.fabricDetails:id,job_card_entry_id,stock_entry_id,art_no',
            'task.stage',
        ])->where(function ($q) use ($stageId) {
            $q->whereHas('service', function ($sq) use ($stageId) {
                $sq->where('operation_stage_id', $stageId);
            })->orWhereHas('task.stage', function ($sq) use ($stageId) {
                $sq->where('operation_stage_id', $stageId);
            });
        });

        $assignQuery->whereHas('task.jobCard', function ($jq) {
            $jq->whereNull('status')->orWhere('status', '!=', 'Closed');
        });

        $assignQuery->where(function ($q) use ($fromDate, $toDate) {
            $q->whereBetween('issue_date', [$fromDate, $toDate])
              ->orWhere(function ($sub) use ($fromDate, $toDate) {
                  $sub->whereNull('issue_date')->whereDate('created_at', '>=', $fromDate)->whereDate('created_at', '<=', $toDate);
              });
        });

        if ($unitId) {
            $assignQuery->whereHas('task.jobCard', function ($jq) use ($unitId) {
                $jq->where('service_provider_id', $unitId);
            });
        }

        if ($brandId) {
            $assignQuery->whereHas('task.jobCard', function ($jq) use ($brandId) {
                $jq->where('brand_id', $brandId);
            });
        }

        $assignments = $assignQuery->orderBy('id', 'asc')->get();

        $empCodes = $assignments->map(fn($a) => $a->employee->emp_id ?? null)->filter()->unique()->toArray();
        $attendances = Attendance::whereIn('emp_code', $empCodes)->whereBetween('date', [$fromDate, $toDate])->get()->groupBy('emp_code');

        $rows = [];
        $sNo = 1;
        $totalHours = 0;
        $totalPlan = 0;
        $totalIssue = 0;
        $totalFinish = 0;
        $totalPending = 0;

        foreach ($assignments as $a) {
            $emp = $a->employee;
            $empName = $emp ? $emp->name : 'N/A';
            $empCode = $emp ? $emp->emp_id : null;

            $hrs = (float) ($a->total_hrs ?? 0);
            if ($hrs == 0 && $empCode && isset($attendances[$empCode])) {
                $hrs = (float) ($attendances[$empCode]->first()->work_hours ?? 0);
            }
            if ($hrs == 0) {
                $hrs = 8.0;
            }

            $workName = $a->service ? $a->service->service_name : 'N/A';
            $cutNo = $a->task ? ($a->task->job_card_no ?? ($a->task->jobCard ? $a->task->jobCard->job_card_no : '-')) : '-';

            $planQty = 0;
            if ($a->task && $a->task->stage && $a->task->stage->planned_qty > 0) {
                $planQty = (float) $a->task->stage->planned_qty;
            } elseif ($a->task && $a->task->issue_qty > 0) {
                $planQty = (float) $a->task->issue_qty;
            } elseif ($a->task && $a->task->jobCard && $a->task->jobCard->grand_total_qty > 0) {
                $planQty = (float) $a->task->jobCard->grand_total_qty;
            } else {
                $planQty = (float) $a->issue_qty;
            }

            $issueQty = (float) $a->issue_qty;
            $finishQty = (float) $a->completed_qty;
            $pendingQty = max(0, $issueQty - $finishQty - (float) ($a->wastage_qty ?? 0));

            $totalHours += $hrs;
            $totalPlan += $planQty;
            $totalIssue += $issueQty;
            $totalFinish += $finishQty;
            $totalPending += $pendingQty;

            $rows[] = [
                's_no' => $sNo++,
                'name' => htmlspecialchars($empName),
                'working_hours' => number_format($hrs, 1),
                'work' => htmlspecialchars($workName),
                'cut_no' => '<strong>' . htmlspecialchars($cutNo) . '</strong>',
                'plan_qty' => number_format($planQty, 0),
                'issue_qty' => number_format($issueQty, 0),
                'completed_qty' => number_format($finishQty, 0),
                'pending_qty' => number_format($pendingQty, 0),
                'remarks' => htmlspecialchars($a->remarks ?: '-'),
                '_search_text' => strtolower(implode(' ', [
                    $empName,
                    $workName,
                    $cutNo,
                    ($a->remarks ?: ''),
                    $hrs,
                    number_format($hrs, 1),
                    $planQty,
                    number_format($planQty, 0),
                    $issueQty,
                    number_format($issueQty, 0),
                    $finishQty,
                    number_format($finishQty, 0),
                    $pendingQty,
                    number_format($pendingQty, 0)
                ]))
            ];
        }

        $recordsTotal = count($rows);
        if (!empty($search)) {
            $rows = $this->filterReportRows($rows, $search);
            // Re-number s_no
            foreach ($rows as $idx => &$rowRef) {
                $rowRef['s_no'] = $idx + 1;
            }
        }
        $recordsFiltered = count($rows);

        if ($request->get('view_mode') === 'register') {
            $fabricArtNos = [];
            $fabricSeIds = [];
            foreach ($assignments as $a) {
                $jc = $a->task ? $a->task->jobCard : null;
                if ($jc && !$jc->style && (!$jc->item || !$jc->item->style)) {
                    foreach ($jc->fabricDetails as $fd) {
                        if (!empty($fd->art_no)) {
                            $fabricArtNos[] = trim($fd->art_no);
                        }
                        if (!empty($fd->stock_entry_id)) {
                            $fabricSeIds[] = $fd->stock_entry_id;
                        }
                    }
                }
            }

            $artStyleMap = [];
            $seStyleMap = [];
            if (!empty($fabricArtNos) || !empty($fabricSeIds)) {
                $stockItemsQuery = StockEntryItem::with('style:id,style_name,code')
                    ->whereNotNull('style_id')
                    ->where(function ($q) use ($fabricArtNos, $fabricSeIds) {
                        if (!empty($fabricArtNos)) {
                            $q->whereIn('art_no', array_unique($fabricArtNos));
                        }
                        if (!empty($fabricSeIds)) {
                            $q->orWhereIn('stock_entry_id', array_unique($fabricSeIds));
                        }
                    });
                foreach ($stockItemsQuery->get() as $si) {
                    if ($si->style) {
                        $sVal = $si->style->style_name ?? ($si->style->code ?? null);
                        if ($sVal) {
                            if (!empty($si->art_no)) {
                                $artStyleMap[strtolower(trim($si->art_no))] = $sVal;
                            }
                            if (!empty($si->stock_entry_id)) {
                                $seStyleMap[$si->stock_entry_id] = $sVal;
                            }
                        }
                    }
                }
            }

            $registerGroups = [];
            $uniqueEmployees = [];
            foreach ($assignments as $a) {
                $emp = $a->employee;
                $empName = $emp ? $emp->name : 'N/A';
                $empCode = $emp ? $emp->emp_id : null;
                $workName = $a->service ? $a->service->service_name : 'N/A';
                $hourlyRate = $this->resolveServiceHourlyRate($a->service);
                $assignDate = $a->issue_date ? date('Y-m-d', strtotime($a->issue_date)) : ($a->created_at ? $a->created_at->format('Y-m-d') : $fromDate);
                $taskHrs = (float) ($a->total_hrs ?? 0);
                if ($taskHrs > 0) {
                    $empHrs = $taskHrs;
                } else {
                    $attHrs = ($empCode && isset($attendances[$empCode])) ? (float) ($attendances[$empCode]->first()->work_hours ?? 0) : 0;
                    $empHrs = $attHrs > 0 ? $attHrs : 8.0;
                }
                $jc = $a->task ? $a->task->jobCard : null;
                $cutNo = $a->task ? ($a->task->job_card_no ?? ($jc ? $jc->job_card_no : '-')) : '-';
                $brandName = ($jc && $jc->brand) ? ($jc->brand->brand_name ?? ($jc->brand->code ?? '-')) : '-';

                $styleName = '-';
                if ($jc && $jc->style) {
                    $styleName = $jc->style->style_name ?? ($jc->style->code ?? '-');
                } elseif ($jc && $jc->item && $jc->item->style) {
                    $styleName = $jc->item->style->style_name ?? ($jc->item->style->code ?? '-');
                } elseif ($jc && $jc->fabricDetails->isNotEmpty()) {
                    $resolvedStyles = [];
                    foreach ($jc->fabricDetails as $fd) {
                        $artKey = strtolower(trim($fd->art_no ?? ''));
                        if (!empty($fd->stock_entry_id) && isset($seStyleMap[$fd->stock_entry_id])) {
                            $resolvedStyles[] = $seStyleMap[$fd->stock_entry_id];
                        } elseif ($artKey !== '' && isset($artStyleMap[$artKey])) {
                            $resolvedStyles[] = $artStyleMap[$artKey];
                        }
                    }
                    $resolvedStyles = array_values(array_unique(array_filter($resolvedStyles)));
                    if (!empty($resolvedStyles)) {
                        $styleName = implode(', ', $resolvedStyles);
                    }
                }

                $jcQty = $jc ? (float) ($jc->grand_total_qty ?? 0) : (float) $a->issue_qty;

                $issueQty = (float) $a->issue_qty;
                $finishQty = (float) $a->completed_qty;
                $pendingQty = max(0, $issueQty - $finishQty - (float) ($a->wastage_qty ?? 0));

                if ($search !== '') {
                    $haystack = strtolower(implode(' ', [$empName, $workName, $cutNo, $brandName, $styleName, $a->remarks ?? '']));
                    if (strpos($haystack, strtolower($search)) === false) {
                        continue;
                    }
                }

                $uniqueEmployees[$empName] = true;

                $serviceKey = $workName;
                if (!isset($registerGroups[$serviceKey])) {
                    $rateFmt = $hourlyRate > 0
                        ? (fmod($hourlyRate, 1) == 0.0 ? number_format($hourlyRate, 0) : number_format($hourlyRate, 1))
                        : '';
                    $targetLabel = $hourlyRate > 0 ? '(1 hr / ' . $rateFmt . ' pcs)' : '';
                    $registerGroups[$serviceKey] = [
                        'work' => $workName,
                        'work_target_label' => $targetLabel,
                        'hourly_rate' => $hourlyRate,
                        '_date_emp_hours' => [],
                        'employees' => [],
                        'total_issue' => 0,
                        'total_finish' => 0,
                        'total_pending' => 0,
                    ];
                }

                if (!isset($registerGroups[$serviceKey]['employees'][$empName])) {
                    $registerGroups[$serviceKey]['employees'][$empName] = [
                        'employee' => $empName,
                        'total_hours' => 0,
                        '_counted_fallback_dates' => [],
                        'total_issue' => 0,
                        'total_finish' => 0,
                        'total_pending' => 0,
                        'items' => [],
                    ];
                }

                if ($taskHrs > 0) {
                    $registerGroups[$serviceKey]['employees'][$empName]['total_hours'] += $empHrs;
                    $registerGroups[$serviceKey]['_date_emp_hours'][$assignDate][$empName] =
                        ($registerGroups[$serviceKey]['_date_emp_hours'][$assignDate][$empName] ?? 0) + $empHrs;
                } elseif (!isset($registerGroups[$serviceKey]['employees'][$empName]['_counted_fallback_dates'][$assignDate])) {
                    $registerGroups[$serviceKey]['employees'][$empName]['total_hours'] += $empHrs;
                    $registerGroups[$serviceKey]['employees'][$empName]['_counted_fallback_dates'][$assignDate] = true;
                    $registerGroups[$serviceKey]['_date_emp_hours'][$assignDate][$empName] =
                        max($registerGroups[$serviceKey]['_date_emp_hours'][$assignDate][$empName] ?? 0, $empHrs);
                }

                $registerGroups[$serviceKey]['total_issue'] += $issueQty;
                $registerGroups[$serviceKey]['total_finish'] += $finishQty;
                $registerGroups[$serviceKey]['total_pending'] += $pendingQty;

                $registerGroups[$serviceKey]['employees'][$empName]['total_issue'] += $issueQty;
                $registerGroups[$serviceKey]['employees'][$empName]['total_finish'] += $finishQty;
                $registerGroups[$serviceKey]['employees'][$empName]['total_pending'] += $pendingQty;
                $registerGroups[$serviceKey]['employees'][$empName]['items'][] = [
                    'cut_no' => $cutNo,
                    'brand' => $brandName,
                    'style' => $styleName,
                    'qty' => $jcQty > 0 ? number_format($jcQty, 0) : '-',
                    'issue' => number_format($issueQty, 0),
                    'finish' => number_format($finishQty, 0),
                    'pending' => number_format($pendingQty, 0),
                ];
            }

            $formattedGroups = array_values(array_map(function ($g) {
                $hourlyRate = (float) ($g['hourly_rate'] ?? 0);
                $empList = array_values(array_map(function ($eg) use ($hourlyRate) {
                    unset($eg['_counted_fallback_dates']);
                    $empTarget = $hourlyRate > 0 ? round($eg['total_hours'] * $hourlyRate) : 0;
                    $comp = $this->buildTargetComparison((float) $eg['total_finish'], (float) $empTarget);
                    $eg['total_hours_fmt'] = number_format($eg['total_hours'], 1);
                    $eg['total_issue_fmt'] = number_format($eg['total_issue'], 0);
                    $eg['total_finish_fmt'] = number_format($eg['total_finish'], 0);
                    $eg['total_pending_fmt'] = number_format($eg['total_pending'], 0);
                    return array_merge($eg, $comp);
                }, $g['employees']));

                $serviceHours = 0.0;
                foreach (($g['_date_emp_hours'] ?? []) as $empHoursMap) {
                    if (!empty($empHoursMap)) {
                        $serviceHours += (float) max($empHoursMap);
                    }
                }
                $serviceTarget = $hourlyRate > 0 ? round($serviceHours * $hourlyRate) : 0;
                $serviceComp = $this->buildTargetComparison((float) $g['total_finish'], (float) $serviceTarget);

                return array_merge([
                    'work' => $g['work'],
                    'work_target_label' => $g['work_target_label'] ?? '',
                    'hourly_rate' => $hourlyRate,
                    'service_hours' => $serviceHours,
                    'employee' => implode(', ', array_column($empList, 'employee')),
                    'employees' => $empList,
                    'total_issue' => $g['total_issue'],
                    'total_finish' => $g['total_finish'],
                    'total_pending' => $g['total_pending'],
                    'total_issue_fmt' => number_format($g['total_issue'], 0),
                    'total_finish_fmt' => number_format($g['total_finish'], 0),
                    'total_pending_fmt' => number_format($g['total_pending'], 0),
                ], $serviceComp);
            }, $registerGroups));

            $overallTarget = array_sum(array_column($formattedGroups, 'target'));
            $targetedFinish = array_sum(array_map(fn($g) => ($g['target'] ?? 0) > 0 ? (float) $g['total_finish'] : 0, $formattedGroups));
            $overallComp = $this->buildTargetComparison((float) $targetedFinish, (float) $overallTarget);

            return response()->json([
                'register_groups' => $formattedGroups,
                'meta' => [
                    'stage_id' => $stageId,
                    'stage_name' => $stageName,
                    'total_employees' => count($uniqueEmployees),
                    'total_hours' => number_format($totalHours, 1),
                    'total_plan' => number_format($totalPlan, 0),
                    'total_issue' => number_format($totalIssue, 0),
                    'total_finish' => number_format($totalFinish, 0),
                    'total_pending' => number_format($totalPending, 0),
                    'total_target' => $overallComp['target_fmt'],
                    'total_target_raw' => $overallTarget,
                    'target_pct' => $overallComp['target_pct'],
                    'target_status' => $overallComp['target_status'],
                    'target_status_key' => $overallComp['target_status_key'],
                    'from_date' => date('d-m-Y', strtotime($fromDate)),
                    'to_date' => date('d-m-Y', strtotime($toDate)),
                ]
            ]);
        }

        if ($isExport) {
            $pageData = $rows;
        } else {
            $pageData = array_slice($rows, $start, $length);
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $pageData,
            'meta' => [
                'stage_id' => $stageId,
                'stage_name' => $stageName,
                'total_employees' => count(array_unique(array_column($rows, 'name'))),
                'total_hours' => number_format($totalHours, 1),
                'total_plan' => number_format($totalPlan, 0),
                'total_issue' => number_format($totalIssue, 0),
                'total_finish' => number_format($totalFinish, 0),
                'total_pending' => number_format($totalPending, 0),
                'from_date' => date('d-m-Y', strtotime($fromDate)),
                'to_date' => date('d-m-Y', strtotime($toDate)),
            ]
        ]);
    }

    private function resolveServiceHourlyRate($service): float
    {
        if (!$service || !$service->pcs || (float) $service->pcs <= 0) {
            return 0.0;
        }
        $timingHours = 1;
        if (!empty($service->timing) && preg_match('/\d+/', (string) $service->timing, $matches)) {
            $parsed = (int) $matches[0];
            if ($parsed > 0) {
                $timingHours = $parsed;
            }
        }
        return (float) $service->pcs / $timingHours;
    }

    private function buildTargetComparison(float $finish, float $target): array
    {
        if ($target <= 0) {
            return [
                'target' => 0,
                'target_fmt' => '-',
                'target_pct' => null,
                'target_diff' => null,
                'target_diff_fmt' => '-',
                'target_status' => 'No Target',
                'target_status_key' => 'none',
            ];
        }

        $pct = round(($finish / $target) * 100, 1);
        $diff = $finish - $target;
        $achieved = $finish >= $target;

        return [
            'target' => $target,
            'target_fmt' => number_format($target, 0),
            'target_pct' => $pct,
            'target_diff' => $diff,
            'target_diff_fmt' => ($diff > 0 ? '+' : '') . number_format($diff, 0),
            'target_status' => $achieved ? 'Achieved' : 'Below Target',
            'target_status_key' => $achieved ? 'achieved' : 'below',
        ];
    }

    private function filterReportRows(array $rows, string $search): array
    {
        if (trim($search) === '') {
            return $rows;
        }

        $lowerSearch = strtolower(trim($search));
        $cleanSearch = str_replace([',', ' ', '%'], '', $lowerSearch);

        return array_values(array_filter($rows, function ($r) use ($lowerSearch, $cleanSearch) {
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
    }

    public function getEmployeeServiceMatrixData(Request $request)
    {
        $searchVal = $request->search;
        $search = is_array($searchVal) ? ($searchVal['value'] ?? '') : (is_string($searchVal) ? $searchVal : '');
        $search = trim($search);

        $fromDate = $this->parseReportDate($request->from_date);
        $toDate = $this->parseReportDate($request->to_date);

        if (!$fromDate && !$toDate) {
            $fromDate = Carbon::today()->format('Y-m-d');
            $toDate = Carbon::today()->format('Y-m-d');
        } elseif (!$fromDate) {
            $fromDate = $toDate;
        } elseif (!$toDate) {
            $toDate = $fromDate;
        }

        $stageId = intval($request->get('stage_id', 0));
        $departmentId = intval($request->get('department_id', 0));
        $unitId = $request->unit_id;
        $brandId = $request->brand_id;

        $currentStage = $stageId > 0 ? OperationStage::find($stageId) : null;
        $stageName = $currentStage ? strtoupper($currentStage->operation_stage_name) : 'ALL STAGES';

        $currentDept = $departmentId > 0 ? Department::find($departmentId) : null;
        $departmentName = $currentDept ? strtoupper($currentDept->department) : 'ALL DEPARTMENTS';

        $assignQuery = TaskAssignEmployee::with([
            'employee:id,name,emp_id,department_id',
            'service:id,service_name,service_code,operation_stage_id,sequence',
        ])->where(function ($q) use ($fromDate, $toDate) {
            $q->whereBetween('issue_date', [$fromDate, $toDate])
              ->orWhere(function ($sub) use ($fromDate, $toDate) {
                  $sub->whereNull('issue_date')
                      ->whereDate('created_at', '>=', $fromDate)
                      ->whereDate('created_at', '<=', $toDate);
              });
        });

        if ($stageId > 0) {
            $assignQuery->where(function ($q) use ($stageId) {
                $q->whereHas('service', function ($sq) use ($stageId) {
                    $sq->where('operation_stage_id', $stageId);
                })->orWhereHas('task.stage', function ($sq) use ($stageId) {
                    $sq->where('operation_stage_id', $stageId);
                });
            });
        }

        if ($departmentId > 0) {
            $assignQuery->whereHas('employee', function ($eq) use ($departmentId) {
                $eq->where('department_id', $departmentId);
            });
        }

        if ($unitId) {
            $assignQuery->whereHas('task.jobCard', function ($jq) use ($unitId) {
                $jq->where('service_provider_id', $unitId);
            });
        }

        if ($brandId) {
            $assignQuery->whereHas('task.jobCard', function ($jq) use ($brandId) {
                $jq->where('brand_id', $brandId);
            });
        }

        $assignments = $assignQuery->orderBy('id', 'asc')->get();

        // Dynamic columns: services present on the selected date & stage
        $servicesMap = [];
        foreach ($assignments as $a) {
            if ($a->service && !isset($servicesMap[$a->service->id])) {
                $servicesMap[$a->service->id] = $a->service;
            }
        }
        uasort($servicesMap, function ($a, $b) {
            $seqA = (int) ($a->sequence ?? 999999);
            $seqB = (int) ($b->sequence ?? 999999);
            if ($seqA === $seqB) {
                return $a->id <=> $b->id;
            }
            return $seqA <=> $seqB;
        });

        $columns = [];
        $colTotals = [];
        foreach ($servicesMap as $svc) {
            $columns[] = [
                'id' => $svc->id,
                'name' => $svc->service_code ?: $svc->service_name,
                'full_name' => $svc->service_name,
            ];
            $colTotals[$svc->id] = 0;
        }

        // Rows: all active employees in selected department, or assigned employees if All Departments
        $employeeMap = [];
        if ($departmentId > 0) {
            $deptUsers = User::where('status', 'Active')
                ->whereNull('deleted_at')
                ->where('department_id', $departmentId)
                ->orderBy('name', 'asc')
                ->get(['id', 'name', 'emp_id']);

            foreach ($deptUsers as $u) {
                $employeeMap[$u->id] = [
                    'id' => $u->id,
                    'name' => $u->name,
                    'emp_id' => $u->emp_id ?? '',
                    'services' => [],
                    'row_total' => 0,
                ];
            }
        }

        foreach ($assignments as $a) {
            $emp = $a->employee;
            $empId = $emp ? $emp->id : ($a->issued_to ?: 0);
            if (!$empId) {
                continue;
            }
            if (!isset($employeeMap[$empId])) {
                $employeeMap[$empId] = [
                    'id' => $empId,
                    'name' => $emp ? $emp->name : 'N/A',
                    'emp_id' => $emp ? ($emp->emp_id ?? '') : '',
                    'services' => [],
                    'row_total' => 0,
                ];
            }

            $svcId = $a->service_id;
            $qty = (float) ($a->completed_qty ?? 0);
            if ($svcId && isset($colTotals[$svcId])) {
                if (!isset($employeeMap[$empId]['services'][$svcId])) {
                    $employeeMap[$empId]['services'][$svcId] = 0;
                }
                $employeeMap[$empId]['services'][$svcId] += $qty;
                $employeeMap[$empId]['row_total'] += $qty;
                $colTotals[$svcId] += $qty;
            }
        }

        if ($departmentId <= 0) {
            uasort($employeeMap, function ($a, $b) {
                return strcasecmp($a['name'], $b['name']);
            });
        }

        if ($search !== '') {
            $lowerSearch = strtolower($search);
            $employeeMap = array_filter($employeeMap, function ($e) use ($lowerSearch) {
                return strpos(strtolower($e['name'] . ' ' . $e['emp_id']), $lowerSearch) !== false;
            });
            foreach ($colTotals as $k => $v) {
                $colTotals[$k] = 0;
            }
            foreach ($employeeMap as $e) {
                foreach ($e['services'] as $sId => $qVal) {
                    if (isset($colTotals[$sId])) {
                        $colTotals[$sId] += $qVal;
                    }
                }
            }
        }

        $rows = [];
        $sNo = 1;
        $grandTotal = 0;
        foreach ($employeeMap as $e) {
            $formattedServices = [];
            foreach ($columns as $col) {
                $val = (float) ($e['services'][$col['id']] ?? 0);
                $formattedServices[$col['id']] = $val > 0 ? number_format($val, 0) : '';
            }
            $grandTotal += $e['row_total'];
            $rows[] = [
                's_no' => $sNo++,
                'id' => $e['id'],
                'name' => $e['name'],
                'emp_id' => $e['emp_id'],
                'services' => $formattedServices,
                'services_raw' => $e['services'],
                'row_total' => $e['row_total'],
                'row_total_fmt' => $e['row_total'] > 0 ? number_format($e['row_total'], 0) : '',
            ];
        }

        $formattedColTotals = [];
        foreach ($colTotals as $sId => $val) {
            $formattedColTotals[$sId] = $val > 0 ? number_format($val, 0) : '0';
        }

        return response()->json([
            'columns' => $columns,
            'rows' => $rows,
            'totals' => [
                'services' => $formattedColTotals,
                'grand_total' => $grandTotal,
                'grand_total_fmt' => number_format($grandTotal, 0),
            ],
            'meta' => [
                'stage_id' => $stageId,
                'stage_name' => $stageName,
                'department_id' => $departmentId,
                'department_name' => $departmentName,
                'total_employees' => count($rows),
                'total_services' => count($columns),
                'grand_total' => number_format($grandTotal, 0),
                'from_date' => date('d-m-Y', strtotime($fromDate)),
                'to_date' => date('d-m-Y', strtotime($toDate)),
            ],
        ]);
    }

    public function exportEmployeeServiceMatrixPdf(Request $request)
    {
        $payload = $this->getEmployeeServiceMatrixData($request)->getData(true);
        $columns = $payload['columns'] ?? [];
        $rows = $payload['rows'] ?? [];
        $totals = $payload['totals'] ?? [];
        $meta = $payload['meta'] ?? [];

        $title = 'Employee Service Report';
        $fileName = 'Employee_Service_Report_' . date('Ymd_His') . '.pdf';

        $pdf = Pdf::loadView('reports.production_report._employee_service_matrix_pdf', [
            'title' => $title,
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $totals,
            'meta' => $meta,
            'filters' => [
                'from_date' => $request->get('from_date'),
                'to_date' => $request->get('to_date'),
                'search' => is_array($request->search) ? ($request->search['value'] ?? '') : $request->get('search', ''),
            ],
        ]);

        $pdf->setPaper('A4', 'landscape');

        return $pdf->download($fileName);
    }

    public function exportEmployeeServiceMatrixExcel(Request $request)
    {
        $payload = $this->getEmployeeServiceMatrixData($request)->getData(true);
        $columns = $payload['columns'] ?? [];
        $rows = $payload['rows'] ?? [];
        $totals = $payload['totals'] ?? [];
        $meta = $payload['meta'] ?? [];

        $title = 'Employee Service Report';
        $fileName = 'Employee_Service_Report_' . date('Ymd_His') . '.xlsx';

        return Excel::download(
            new EmployeeServiceMatrixExport(
                $title,
                $columns,
                $rows,
                $totals,
                $meta,
                [
                    'from_date' => $request->get('from_date'),
                    'to_date' => $request->get('to_date'),
                    'search' => is_array($request->search) ? ($request->search['value'] ?? '') : $request->get('search', ''),
                ]
            ),
            $fileName
        );
    }

    public function exportDepartmentEfficiencyPdf(Request $request)
    {
        $request->merge([
            'export' => 1,
            'length' => -1,
            'start' => 0,
        ]);

        $payload = $this->ajaxReportData($request, 'department-efficiency')->getData(true);
        $rows = $payload['data'] ?? [];
        $meta = $payload['meta'] ?? [];

        $unitId = $request->get('unit_id');
        $unitName = null;
        if (!empty($unitId)) {
            $unitName = ServiceProvider::where('id', $unitId)->value('name');
        }

        $title = 'Department Wise Efficiency Report';
        $fileName = 'Department_Wise_Efficiency_Report_' . date('Y-m-d') . '.pdf';

        $pdf = Pdf::loadView('reports.production_report._department_efficiency_pdf', [
            'title' => $title,
            'rows' => $rows,
            'meta' => $meta,
            'unitName' => $unitName,
            'filters' => [
                'from_date' => $request->get('from_date'),
                'to_date' => $request->get('to_date'),
                'unit_id' => $unitId,
                'search' => is_array($request->search) ? ($request->search['value'] ?? '') : $request->get('search', ''),
            ],
        ]);

        $pdf->setPaper('A4', 'landscape');

        return $pdf->download($fileName);
    }

    public function exportEmployeeEfficiencyExcel(Request $request)
    {
        if (auth()->id() != 1 && !auth()->user()->can('view production-report')) {
            return unauthorizedRedirect();
        }

        $fromDate = $this->parseReportDate($request->get('from_date'));
        $toDate = $this->parseReportDate($request->get('to_date'));
        $unitId = $request->get('unit_id');
        $brandId = $request->get('brand_id');

        $query = DB::table('task_assign_employees as tae')
            ->join('users as u', function ($join) {
                $join->on('tae.issued_to', '=', 'u.id')
                    ->whereNull('u.deleted_at');
            })
            ->leftJoin('tasks as t', function ($join) {
                $join->on('tae.task_id', '=', 't.id')
                    ->whereNull('t.deleted_at');
            })
            ->leftJoin('job_card_entries as jc', function ($join) {
                $join->on('t.job_card_entry_id', '=', 'jc.id')
                    ->whereNull('jc.deleted_at');
            })
            ->leftJoin('process_groups as pg', 'jc.process_group_id', '=', 'pg.id')
            ->leftJoin('process_schedules as ps', 't.stage_id', '=', 'ps.id')
            ->leftJoin('operation_stages as os', function ($join) {
                $join->on('ps.operation_stage_id', '=', 'os.id')
                    ->whereNull('os.deleted_at');
            })
            ->leftJoin('production_services as svc', 'tae.service_id', '=', 'svc.id')
            ->whereNull('tae.deleted_at')
            ->whereNotNull('tae.issued_to');

        if ($fromDate) {
            $query->where(function ($q) use ($fromDate) {
                $q->where('tae.issue_date', '>=', $fromDate)
                    ->orWhere(function ($sub) use ($fromDate) {
                        $sub->whereNull('tae.issue_date')->whereDate('tae.created_at', '>=', $fromDate);
                    });
            });
        }
        if ($toDate) {
            $query->where(function ($q) use ($toDate) {
                $q->where('tae.issue_date', '<=', $toDate)
                    ->orWhere(function ($sub) use ($toDate) {
                        $sub->whereNull('tae.issue_date')->whereDate('tae.created_at', '<=', $toDate);
                    });
            });
        }
        if ($unitId) {
            $query->where(function ($q) use ($unitId) {
                $q->where('jc.service_provider_id', $unitId)
                    ->orWhere('u.service_provider_id', $unitId);
            });
        }
        if ($brandId) {
            $query->where('jc.brand_id', $brandId);
        }

        $records = $query
            ->orderByRaw('COALESCE(tae.issue_date, DATE(tae.created_at)) ASC')
            ->orderBy('u.name', 'ASC')
            ->select(
                'tae.issue_date',
                'tae.created_at',
                'tae.total_hrs',
                'tae.issue_qty',
                'tae.completed_qty',
                'tae.unit_rate as tae_unit_rate',
                'tae.status as tae_status',
                'tae.remarks',
                'u.id as emp_id_num',
                'u.name as emp_name',
                'u.gross_salary',
                'u.fixed_gross',
                'os.operation_stage_name as section_name',
                'os.working_days as stage_working_days',
                'svc.service_name',
                'svc.cost as svc_cost',
                'svc.timing as svc_timing',
                'svc.pcs as svc_pcs',
                'pg.name as process_group_name'
            )
            ->get();

        $workedSundaysByEmpMonth = [];
        $sundayRows = DB::table('task_assign_employees')
            ->whereNull('deleted_at')
            ->whereNotNull('issued_to')
            ->whereRaw('DAYOFWEEK(COALESCE(issue_date, DATE(created_at))) = 1')
            ->selectRaw('issued_to, DATE_FORMAT(COALESCE(issue_date, DATE(created_at)), "%Y-%m") as ym, COUNT(DISTINCT COALESCE(issue_date, DATE(created_at))) as sun_cnt')
            ->groupBy('issued_to', 'ym')
            ->get();
        foreach ($sundayRows as $sr) {
            $workedSundaysByEmpMonth[$sr->issued_to . '|' . $sr->ym] = (int) $sr->sun_cnt;
        }

        $exportRows = [];
        foreach ($records as $r) {
            $rawDate = $r->issue_date ?: ($r->created_at ? date('Y-m-d', strtotime($r->created_at)) : null);
            $dateFormatted = $rawDate ? date('d-m-Y', strtotime($rawDate)) : '-';

            $pcs = (float) ($r->svc_pcs ?? 0);
            $timing = trim((string) ($r->svc_timing ?? ''));
            $targetLabel = ($timing !== '' && $pcs > 0) ? "{$timing}/{$pcs}" : ($pcs > 0 ? "1hr/{$pcs}" : '-');

            $cost = (float) ($r->svc_cost ?: $r->tae_unit_rate ?: 0);
            $finishedQty = (float) ($r->completed_qty ?? 0);
            if ($finishedQty <= 0 && $r->tae_status === 'Completed') {
                $finishedQty = (float) ($r->issue_qty ?? 0);
            }

            $grossSalary = (float) ($r->fixed_gross ?: $r->gross_salary ?: 0);
            if ($rawDate) {
                $dt = \Carbon\Carbon::parse($rawDate);
                $daysInMonth = $dt->daysInMonth;
                $workingDays = 0;
                for ($d = 1; $d <= $daysInMonth; $d++) {
                    if ($dt->copy()->day($d)->dayOfWeek !== \Carbon\Carbon::SUNDAY) {
                        $workingDays++;
                    }
                }
                $ymKey = $r->emp_id_num . '|' . $dt->format('Y-m');
                $workingDays += (int) ($workedSundaysByEmpMonth[$ymKey] ?? 0);
            } else {
                $workingDays = 26;
            }
            $perDaySalary = ($grossSalary > 0 && $workingDays > 0) ? ($grossSalary / $workingDays) : 0;

            $exportRows[] = [
                'date' => $dateFormatted,
                'name' => $r->emp_name ?? '-',
                'section' => $r->section_name ?? '-',
                'service' => $r->service_name ?? '-',
                'style' => $r->process_group_name ?? '-',
                'target_label' => $targetLabel,
                'pcs' => $pcs,
                'cost' => $cost,
                'hours_worked' => (float) ($r->total_hrs ?? 0),
                'issue_qty' => (float) ($r->issue_qty ?? 0),
                'finished_qty' => $finishedQty,
                'per_day_salary' => $perDaySalary,
                'remarks' => !empty($r->remarks) ? $r->remarks : ($r->tae_status ?? '-'),
            ];
        }

        $fileName = 'Employee_Performance_Report_' . date('Y-m-d') . '.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\EmployeePerformanceExport($exportRows), $fileName);
    }
}
