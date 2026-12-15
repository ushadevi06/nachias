<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\StockEntryItem;
use App\Models\CreditNote;
use App\Models\DebitNote;
use App\Models\PurchaseInvoice;
use App\Models\JobCardIssueItem;
use App\Models\JobCardEntry;
use App\Models\ProductionService;
use App\Models\Ticket;
use App\Models\DocumentRepository;
use App\Models\ProcessSchedule;
use App\Models\JobCardOperation;
use App\Models\Attendance;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Models\User;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;

class HomeController extends Controller
{
    public function index()
    {
        $today = Carbon::today();
        $now = Carbon::now();
        $monthStart = $now->copy()->startOfMonth();
        $monthEnd = $now->copy()->endOfMonth();

        // Indian Financial Year (Apr 1 to Mar 31)
        $finYearStart = ($now->month >= 4) ? Carbon::create($now->year, 4, 1)->startOfDay() : Carbon::create($now->year - 1, 4, 1)->startOfDay();
        $finYearEnd = ($now->month >= 4) ? Carbon::create($now->year + 1, 3, 31)->endOfDay() : Carbon::create($now->year, 3, 31)->endOfDay();
        $yearStart = $finYearStart;

        $authUser = auth()->user();
        $authId = auth()->id();
        $canSalesOrders = $authId == 1 || $authUser->can('view-sales-orders dashboard') || $authUser->can('view-sales-order dashboard');
        $canFinance = $authId == 1 || $authUser->can('view-finance dashboard') || $authUser->can('view-finance-hr dashboard') || $authUser->can('view-accounts-financial dashboard');
        $canHr = $authId == 1 || $authUser->can('view-hr dashboard') || $authUser->can('view-finance-hr dashboard') || $authUser->can('view-attendance dashboard');
        $canProduction = $authId == 1 || $authUser->can('view-production dashboard') || ($authUser->department_id == 3);
        $canStockMaterial = $authId == 1 || $authUser->can('view-stock-material dashboard');
        $canSuppliersMaint = $authId == 1 || $authUser->can('view-suppliers-maintenance dashboard') || $authUser->can('view-maintenance dashboard');

        [$activeSalesFilter, $activeReturnFilter, $storeFilter] = $this->getSalesMisFilters();

        /*  Sales & Order Dashboard */
        $sales_today = 0; $sales_month = 0; $sales_year = 0;
        $sales_count_today = 0; $sales_count_month = 0; $sales_count_year = 0;
        $orders_today = 0; $orders_month = 0; $total_stock = 0; $urgent_orders = 0;
        $today_sales_qty = 0; $today_sales_wot = 0; $today_return_qty = 0; $today_return_wot = 0; $today_net_qty = 0; $today_net_wot = 0;
        $month_sales_qty = 0; $month_sales_wot = 0; $month_return_qty = 0; $month_return_wot = 0; $month_net_qty = 0; $month_net_wot = 0;
        $year_sales_qty = 0; $year_sales_wot = 0; $year_return_qty = 0; $year_return_wot = 0; $year_net_qty = 0; $year_net_wot = 0;
        $today_missed_qty = 0; $today_missed_value = 0; $month_missed_qty = 0; $month_missed_value = 0; $year_missed_qty = 0; $year_missed_value = 0;
        $kpiCardData = [
            'pending_orders' => ['total' => 0, 'due_today' => 0, 'display' => '0 Orders (0 Due Today)', 'status' => 'green'],
            'average_lead_time' => ['days' => 0.0, 'display' => '0 Days', 'status' => 'green'],
            'warehouse_utilisation' => ['capacity' => 0, 'fg_stock' => 0, 'pct' => 0.0, 'display' => '0%', 'status' => 'green'],
            'dispatch_accuracy' => ['total' => 0, 'errors' => 0, 'pct' => 100.0, 'display' => '100% (0 Errors)', 'status' => 'green'],
        ];

        if ($canSalesOrders) {
            $sales_today = SalesInvoice::whereDate('inv_date', $today)->where($storeFilter)->where($activeSalesFilter)->sum('grand_total');
            $sales_month = SalesInvoice::whereBetween('inv_date', [$monthStart, $monthEnd])->where($storeFilter)->where($activeSalesFilter)->sum('grand_total');
            $sales_year = SalesInvoice::whereBetween('inv_date', [$finYearStart, $finYearEnd])->where($storeFilter)->where($activeSalesFilter)->sum('grand_total');

            $sales_count_today = SalesInvoice::whereDate('inv_date', $today)->where($storeFilter)->where($activeSalesFilter)->count();
            $sales_count_month = SalesInvoice::whereBetween('inv_date', [$monthStart, $monthEnd])->where($storeFilter)->where($activeSalesFilter)->count();
            $sales_count_year = SalesInvoice::whereBetween('inv_date', [$finYearStart, $finYearEnd])->where($storeFilter)->where($activeSalesFilter)->count();

            $orders_today = SalesOrder::whereDate('so_date', $today)->whereNull('deleted_at')->where('status', '!=', 'Cancelled')->count();
            $orders_month = SalesOrder::whereBetween('so_date', [$monthStart, $monthEnd])->whereNull('deleted_at')->where('status', '!=', 'Cancelled')->count();
            $total_stock = StockEntryItem::where('stock_type', 'finished_goods')->whereNull('deleted_at')->sum(DB::raw('qty_in - COALESCE(qty_out, 0)'));
            $urgent_orders = SalesOrder::where('status', 'Pending')->whereNull('deleted_at')->count();

            $computeSalesSummary = function (string $startDate, string $endDate) use ($storeFilter, $activeSalesFilter, $activeReturnFilter): array {
                $salesQty = DB::table('sales_invoice_items')
                    ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                    ->whereBetween('sales_invoices.inv_date', [$startDate, $endDate])
                    ->where($storeFilter)
                    ->where($activeSalesFilter)
                    ->whereNull('sales_invoice_items.deleted_at')
                    ->sum('sales_invoice_items.quantity');

                $salesWot = DB::table('sales_invoice_items')
                    ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                    ->whereBetween('sales_invoices.inv_date', [$startDate, $endDate])
                    ->where($storeFilter)
                    ->where($activeSalesFilter)
                    ->whereNull('sales_invoice_items.deleted_at')
                    ->sum('sales_invoice_items.amount');

                $returnQty = DB::table('credit_note_items')
                    ->join('credit_notes', 'credit_note_items.credit_note_id', '=', 'credit_notes.id')
                    ->whereBetween('credit_notes.note_date', [$startDate, $endDate])
                    ->where($activeReturnFilter)
                    ->whereNull('credit_note_items.deleted_at')
                    ->sum('credit_note_items.quantity');

                $returnWot = DB::table('credit_notes')
                    ->whereBetween('credit_notes.note_date', [$startDate, $endDate])
                    ->where($activeReturnFilter)
                    ->sum(DB::raw('COALESCE(sub_total, grand_total)'));

                return [
                    'sales_qty' => $salesQty,
                    'sales_wot' => $salesWot,
                    'return_qty' => $returnQty,
                    'return_wot' => $returnWot,
                    'net_qty' => max(0, $salesQty - $returnQty),
                    'net_wot' => max(0, $salesWot - $returnWot),
                ];
            };

            $todaySummary = $computeSalesSummary($today->toDateString(), $today->toDateString());
            $today_sales_qty = $todaySummary['sales_qty'];
            $today_sales_wot = $todaySummary['sales_wot'];
            $today_return_qty = $todaySummary['return_qty'];
            $today_return_wot = $todaySummary['return_wot'];
            $today_net_qty = $todaySummary['net_qty'];
            $today_net_wot = $todaySummary['net_wot'];

            $monthSummary = $computeSalesSummary($monthStart->toDateString(), $monthEnd->toDateString());
            $month_sales_qty = $monthSummary['sales_qty'];
            $month_sales_wot = $monthSummary['sales_wot'];
            $month_return_qty = $monthSummary['return_qty'];
            $month_return_wot = $monthSummary['return_wot'];
            $month_net_qty = $monthSummary['net_qty'];
            $month_net_wot = $monthSummary['net_wot'];

            $yearSummary = $computeSalesSummary($finYearStart->toDateString(), $finYearEnd->toDateString());
            $year_sales_qty = $yearSummary['sales_qty'];
            $year_sales_wot = $yearSummary['sales_wot'];
            $year_return_qty = $yearSummary['return_qty'];
            $year_return_wot = $yearSummary['return_wot'];
            $year_net_qty = $yearSummary['net_qty'];
            $year_net_wot = $yearSummary['net_wot'];

            /* Missed Sales (Lost Sales Revenue) Computation - cached 5 mins */
            $missedSales = Cache::remember('dashboard_missed_sales_' . $today->toDateString(), 300, function () use ($activeSalesFilter, $monthStart, $yearStart) {
                $soTotals = DB::table('sales_order_items')
                    ->join('sales_orders', 'sales_order_items.sale_order_id', '=', 'sales_orders.id')
                    ->whereNull('sales_orders.deleted_at')
                    ->whereNull('sales_order_items.deleted_at')
                    ->select(
                        'sales_orders.id as so_id',
                        'sales_orders.so_date',
                        DB::raw('SUM(sales_order_items.qty) as ordered_qty'),
                        DB::raw('SUM(sales_order_items.amount) as ordered_value')
                    )
                    ->groupBy('sales_orders.id', 'sales_orders.so_date')
                    ->get();

                $soInvoiceTotals = DB::table('sales_invoice_items')
                    ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                    ->whereNull('sales_invoices.deleted_at')
                    ->whereNull('sales_invoice_items.deleted_at')
                    ->where($activeSalesFilter)
                    ->select(
                        'sales_invoices.so_id',
                        DB::raw('SUM(sales_invoice_items.quantity) as invoiced_qty'),
                        DB::raw('SUM(sales_invoice_items.amount) as invoiced_value')
                    )
                    ->groupBy('sales_invoices.so_id')
                    ->get();

                $soInvoiceQtyTotals = $soInvoiceTotals->pluck('invoiced_qty', 'so_id');
                $soInvoiceValTotals = $soInvoiceTotals->pluck('invoiced_value', 'so_id');

                $res = [
                    'today_qty' => 0, 'today_val' => 0,
                    'month_qty' => 0, 'month_val' => 0,
                    'year_qty' => 0, 'year_val' => 0,
                ];

                foreach ($soTotals as $so) {
                    $invQty = floatval($soInvoiceQtyTotals[$so->so_id] ?? 0);
                    $invVal = floatval($soInvoiceValTotals[$so->so_id] ?? 0);
                    $ordQty = floatval($so->ordered_qty ?? 0);
                    $ordVal = floatval($so->ordered_value ?? 0);
                    $lostQty = max(0, $ordQty - $invQty);
                    $lostVal = max(0, $ordVal - $invVal);

                    if ($lostQty > 0 || $ordQty > $invQty) {
                        $soDate = Carbon::parse($so->so_date);
                        if ($soDate->isToday()) {
                            $res['today_qty'] += $lostQty;
                            $res['today_val'] += $lostVal;
                        }
                        if ($soDate->gte($monthStart)) {
                            $res['month_qty'] += $lostQty;
                            $res['month_val'] += $lostVal;
                        }
                        if ($soDate->gte($yearStart)) {
                            $res['year_qty'] += $lostQty;
                            $res['year_val'] += $lostVal;
                        }
                    }
                }
                return $res;
            });

            $today_missed_qty = $missedSales['today_qty'];
            $today_missed_value = $missedSales['today_val'];
            $month_missed_qty = $missedSales['month_qty'];
            $month_missed_value = $missedSales['month_val'];
            $year_missed_qty = $missedSales['year_qty'];
            $year_missed_value = $missedSales['year_val'];

            $kpiCardData = Cache::remember('dashboard_ops_kpi_card', 300, function () {
                return $this->computeOperationsKpiCard();
            });
        }

        /*  Employee Attendance Dashboard */
        $total_emp = 0; $present_emp_today = 0; $absent_emp_today = 0; $late_emp_today = 0; $overtime_today = 0;
        $dbDevices = collect();
        $attendance_chart_data = ['All' => ['Present' => 0, 'Absent' => 0, 'Late' => 0, 'Overtime' => 0]];
        $payroll_unit_summary = [
            'units' => [],
            'totals' => ['employees' => 0, 'gross' => 0, 'formatted_gross' => '₹0.00', 'pf' => 0, 'formatted_pf' => '₹0.00', 'esi' => 0, 'formatted_esi' => '₹0.00', 'deductions' => 0, 'formatted_deductions' => '₹0.00', 'net' => 0, 'formatted_net' => '₹0.00'],
            'processed_units' => 0, 'total_units' => 0, 'month_name' => date('F'), 'year' => intval(date('Y')), 'status' => 'Not started'
        ];

        if ($canHr) {
            $total_emp = User::where('status', 'Active')->where('id', '!=', 1)->count();
            $present_emp_today = Attendance::whereDate('date', $today)->where('status', 'Present')->count();
            $absent_emp_today = Attendance::whereDate('date', $today)->where('status', 'Absent')->count();
            $late_emp_today = Attendance::whereDate('date', $today)->where('status', 'Late')->count();
            $overtime_today = Attendance::whereDate('date', $today)->where('status', 'Overtime')->count();

            $device_stats = Attendance::whereDate('date', $today)->select('device_serial_number', 'status', DB::raw('count(*) as count'))->groupBy('device_serial_number', 'status')->get();

            $attendance_chart_data['All'] = [
                'Present' => $present_emp_today,
                'Absent' => $absent_emp_today,
                'Late' => $late_emp_today,
                'Overtime' => $overtime_today
            ];

            $dbDevices = DB::table('devices')->select('device_name', 'serial_number')->get();
            $deviceMap = [];
            foreach ($dbDevices as $d) {
                $dName = $d->device_name ?: $d->serial_number;
                $deviceMap[$d->serial_number] = $dName;
                $attendance_chart_data[$dName] = ['Present' => 0, 'Absent' => 0, 'Late' => 0, 'Overtime' => 0];
            }

            foreach ($device_stats as $stat) {
                $sn = $stat->device_serial_number;
                $status = $stat->status;
                if (isset($deviceMap[$sn])) {
                    $dName = $deviceMap[$sn];
                    if (isset($attendance_chart_data[$dName][$status])) {
                        $attendance_chart_data[$dName][$status] = $stat->count;
                    }
                }
            }

            $payroll_unit_summary = Cache::remember('dashboard_payroll_unit_' . date('n_Y'), 300, function () {
                return $this->getPayrollUnitSummaryData(intval(date('n')), intval(date('Y')));
            });
        }

        /* Accounts & Financial Dashboard */
        $total_sales_value = 0; $sales_return = 0; $bill_discount = 0; $bill_discount_percent = 0;
        $cash_discount = 0; $cash_discount_percent = 0; $total_debtors = 0; $total_purchase = 0;
        $purchase_return = 0; $total_creditors = 0; $collection_performance = 0;
        $debtors_aging = collect(); $creditors_aging = collect(); $creditors_total_count = 0;
        $months_labels = []; $sales_chart_data = []; $collection_chart_data = []; $purchase_chart_data = []; $payment_chart_data = [];

        if ($canFinance) {
            $total_sales_value = SalesInvoice::whereNull('deleted_at')->sum('grand_total');
            $sales_return = CreditNote::whereNull('deleted_at')->sum('grand_total');
            $bill_discount = SalesInvoice::whereNull('deleted_at')->sum('discount');
            $total_sub_total = SalesInvoice::whereNull('deleted_at')->sum('sub_total');
            $bill_discount_percent = $total_sub_total > 0 ? round(($bill_discount / $total_sub_total) * 100, 2) : 0;
            $cash_discount = SalesInvoice::whereNull('deleted_at')->where('payment_mode', 'Cash')->sum('discount');
            $cash_sub_total = SalesInvoice::whereNull('deleted_at')->where('payment_mode', 'Cash')->sum('sub_total');
            $cash_discount_percent = $cash_sub_total > 0 ? round(($cash_discount / $cash_sub_total) * 100, 2) : 0;

            $total_customer_collections = Payment::where('payment_type', 'Customer Collection')->whereNull('deleted_at')->sum('amount');
            $total_debtors = max(0, $total_sales_value - $total_customer_collections);

            $total_purchase = PurchaseInvoice::whereNull('deleted_at')->sum('grand_total');
            $purchase_return = DebitNote::whereNull('deleted_at')->sum('grand_total');

            $total_supplier_payments = Payment::where('payment_type', 'Supplier Payment')->whereNull('deleted_at')->sum('amount');
            $total_creditors = max(0, $total_purchase - $total_supplier_payments);

            /* Debtors Outstanding & Aging Report - cached 5 mins */
            $debtors_aging = Cache::remember('dashboard_debtors_aging', 300, function () {
                return DB::table('sales_invoices')
                    ->join('customers', 'sales_invoices.customer_id', '=', 'customers.id')
                    ->leftJoin('zones', 'customers.zone_id', '=', 'zones.id')
                    ->leftJoinSub(
                        DB::table('payments')
                            ->whereNull('deleted_at')
                            ->where('payment_type', 'Customer Collection')
                            ->select('reference_id', DB::raw('SUM(amount) as paid_amount'))
                            ->groupBy('reference_id'),
                        'p',
                        'p.reference_id',
                        '=',
                        'sales_invoices.id'
                    )
                    ->leftJoin('sales_orders as so_direct', 'so_direct.id', '=', 'sales_invoices.so_id')
                    ->leftJoin('sales_orders as so_json', function ($join) {
                        $join->whereRaw('JSON_LENGTH(sales_invoices.so_ids) > 0')
                            ->whereRaw('so_json.id = JSON_UNQUOTE(JSON_EXTRACT(sales_invoices.so_ids, "$[0]"))');
                    })
                    ->whereNull('sales_invoices.deleted_at')
                    ->whereNull('customers.deleted_at')
                    ->whereIn('sales_invoices.invoice_status', ['Unpaid/Credit', 'Partially Paid'])
                    ->whereRaw('(sales_invoices.grand_total - COALESCE(p.paid_amount, 0)) > 0')
                    ->where(function ($query) {
                        $query->whereNotNull('sales_invoices.so_id')
                            ->orWhereRaw('JSON_LENGTH(sales_invoices.so_ids) > 0');
                    })
                    ->select(
                        DB::raw('COALESCE(zones.zone_name, "No Zone") as zone_name'),
                        DB::raw('SUM(sales_invoices.grand_total - COALESCE(p.paid_amount, 0)) as total_due'),
                        DB::raw('SUM(CASE WHEN DATEDIFF(CURDATE(), sales_invoices.inv_date) <= 30 
                                    THEN (sales_invoices.grand_total - COALESCE(p.paid_amount, 0)) 
                                    ELSE 0 END) as bucket_30'),
                        DB::raw('SUM(CASE WHEN DATEDIFF(CURDATE(), sales_invoices.inv_date) BETWEEN 31 AND 60 
                                    THEN (sales_invoices.grand_total - COALESCE(p.paid_amount, 0)) 
                                    ELSE 0 END) as bucket_60'),
                        DB::raw('SUM(CASE WHEN DATEDIFF(CURDATE(), sales_invoices.inv_date) BETWEEN 61 AND 90 
                                    THEN (sales_invoices.grand_total - COALESCE(p.paid_amount, 0)) 
                                    ELSE 0 END) as bucket_90'),
                        DB::raw('SUM(CASE WHEN DATEDIFF(CURDATE(), sales_invoices.inv_date) > 90 
                                    THEN (sales_invoices.grand_total - COALESCE(p.paid_amount, 0)) 
                                    ELSE 0 END) as bucket_above_90')
                    )
                    ->groupBy('zones.id', 'zones.zone_name')
                    ->get();
            });

            /* Creditors Outstanding & Aging Report - cached 5 mins + SQL LIMIT 10 */
            $creditorsData = Cache::remember('dashboard_creditors_aging', 300, function () {
                $creditors_aging_query = DB::table('purchase_invoices')
                    ->join('suppliers', 'purchase_invoices.supplier_id', '=', 'suppliers.id')
                    ->leftJoinSub(
                        DB::table('payments')
                            ->whereNull('deleted_at')
                            ->where('payment_type', 'Supplier Payment')
                            ->select('reference_id', DB::raw('SUM(amount) as paid_amount'))
                            ->groupBy('reference_id'),
                        'p',
                        'p.reference_id',
                        '=',
                        'purchase_invoices.id'
                    )
                    ->whereNull('purchase_invoices.deleted_at')
                    ->whereNull('suppliers.deleted_at')
                    ->whereRaw('(purchase_invoices.grand_total - COALESCE(p.paid_amount, 0)) > 0')
                    ->select(
                        'suppliers.id as supplier_id',
                        'suppliers.name as supplier_name',
                        DB::raw('SUM(purchase_invoices.grand_total - COALESCE(p.paid_amount, 0)) as total_due'),
                        DB::raw('SUM(CASE WHEN DATEDIFF(CURDATE(), purchase_invoices.invoice_date) <= 30 THEN (purchase_invoices.grand_total - COALESCE(p.paid_amount, 0)) ELSE 0 END) as bucket_30'),
                        DB::raw('SUM(CASE WHEN DATEDIFF(CURDATE(), purchase_invoices.invoice_date) BETWEEN 31 AND 60 THEN (purchase_invoices.grand_total - COALESCE(p.paid_amount, 0)) ELSE 0 END) as bucket_60'),
                        DB::raw('SUM(CASE WHEN DATEDIFF(CURDATE(), purchase_invoices.invoice_date) BETWEEN 61 AND 90 THEN (purchase_invoices.grand_total - COALESCE(p.paid_amount, 0)) ELSE 0 END) as bucket_90'),
                        DB::raw('SUM(CASE WHEN DATEDIFF(CURDATE(), purchase_invoices.invoice_date) > 90 THEN (purchase_invoices.grand_total - COALESCE(p.paid_amount, 0)) ELSE 0 END) as bucket_above_90')
                    )->groupBy('suppliers.id', 'suppliers.name')
                    ->orderBy('suppliers.id', 'asc');

                return [
                    'count' => DB::query()->fromSub($creditors_aging_query, 'c_sub')->count(),
                    'rows' => (clone $creditors_aging_query)->limit(10)->get(),
                ];
            });
            $creditors_total_count = $creditorsData['count'];
            $creditors_aging = $creditorsData['rows'];

            $collection_performance = $total_sales_value > 0 ? round((($total_sales_value - $total_debtors) / $total_sales_value) * 100) : 0;

            /* 12-Month Chart Data (2 grouped queries instead of 48 queries) */
            $chartStart = Carbon::today()->startOfMonth()->subMonths(11);
            $chartEnd = Carbon::today()->endOfMonth();

            $salesByMonth = SalesInvoice::whereBetween('inv_date', [$chartStart, $chartEnd])
                ->where($activeSalesFilter)
                ->selectRaw("DATE_FORMAT(inv_date, '%Y-%m') as ym, SUM(grand_total) as total_sales, SUM(received_amount) as total_collection")
                ->groupBy('ym')
                ->get()
                ->keyBy('ym');

            $purchaseByMonth = PurchaseInvoice::whereBetween('invoice_date', [$chartStart, $chartEnd])
                ->whereNull('deleted_at')
                ->selectRaw("DATE_FORMAT(invoice_date, '%Y-%m') as ym, SUM(grand_total) as total_purchase, SUM(received_amount) as total_payment")
                ->groupBy('ym')
                ->get()
                ->keyBy('ym');

            for ($i = 11; $i >= 0; $i--) {
                $date = Carbon::today()->startOfMonth()->subMonths($i);
                $ym = $date->format('Y-m');
                $months_labels[] = $date->format('M');

                $sRow = $salesByMonth[$ym] ?? null;
                $pRow = $purchaseByMonth[$ym] ?? null;

                $sales_chart_data[] = $sRow ? round(floatval($sRow->total_sales), 2) : 0;
                $collection_chart_data[] = $sRow ? round(floatval($sRow->total_collection), 2) : 0;
                $purchase_chart_data[] = $pRow ? round(floatval($pRow->total_purchase), 2) : 0;
                $payment_chart_data[] = $pRow ? round(floatval($pRow->total_payment), 2) : 0;
            }
        }

        /* Item-wise Stock Value & Stock/Material Dashboard */
        $fabric_value = 0; $accessories_value = 0; $finished_goods_value = 0;
        $fabric_stock_summary = []; $total_fabric_stock_qty = 0; $total_fabric_stock_val = 0;
        $fabric_shortage_count = 0; $fabric_excess_count = 0;
        $fabric_utilisation_summary = []; $total_util_issued = 0; $total_util_consumed = 0; $total_util_wastage = 0; $total_util_pct = 0;
        $core_total_stock = 0; $core_total_wip = 0; $core_total_fg = 0; $core_total_pipeline = 0;

        if ($canStockMaterial) {
            $fabric_value = StockEntryItem::where('store_category_id', 1)->whereNull('deleted_at')->sum(DB::raw('(qty_in - COALESCE(qty_out, 0)) * price'));
            $accessories_value = StockEntryItem::where('store_category_id', 2)->whereNull('deleted_at')->sum(DB::raw('(qty_in - COALESCE(qty_out, 0)) * price'));
            $finished_goods_value = StockEntryItem::where('stock_type', 'finished_goods')->whereNull('deleted_at')->sum(DB::raw('(qty_in - COALESCE(qty_out, 0)) * price'));

            /* Fabric & Store Stock Dashboard */
            $minStocksByBrand = DB::table('stock_entry_items as sei')
                ->join('raw_materials as rm', 'sei.raw_material_id', '=', 'rm.id')
                ->where('sei.store_category_id', 1)
                ->whereNull('sei.deleted_at')
                ->select('sei.brand_id', 'rm.id as rm_id', DB::raw('COALESCE(rm.min_stock, 0) as min_stock'))
                ->distinct()
                ->get()
                ->groupBy('brand_id')
                ->map(function ($items) {
                    return $items->sum('min_stock');
                });

            $fabricStockRaw = DB::table('stock_entry_items as sei')
                ->leftJoin('brands as b', 'sei.brand_id', '=', 'b.id')
                ->where('sei.store_category_id', 1)
                ->whereNull('sei.deleted_at')
                ->select(
                    'sei.brand_id',
                    DB::raw('COALESCE(b.brand_name, "Unknown Brand") as brand_name'),
                    DB::raw('SUM(sei.qty_in - COALESCE(sei.qty_out, 0)) as stock'),
                    DB::raw('SUM((sei.qty_in - COALESCE(sei.qty_out, 0)) * COALESCE(sei.price, 0)) as stock_value'),
                    DB::raw('ROUND(AVG(DATEDIFF(CURDATE(), sei.created_at))) as avg_days')
                )
                ->groupBy('sei.brand_id', 'b.brand_name')
                ->having('stock', '>', 0)
                ->orderByDesc('stock')
                ->get();

            foreach ($fabricStockRaw as $row) {
                $brandId = $row->brand_id;
                $stock = floatval($row->stock);
                $stockValue = floatval($row->stock_value);
                $avgDays = intval($row->avg_days);
                $minStock = floatval($minStocksByBrand[$brandId] ?? 0);

                $shortage = max(0, $minStock - $stock);
                $excess = max(0, $stock - $minStock);

                if ($shortage > 0)
                    $fabric_shortage_count++;
                if ($excess > 0)
                    $fabric_excess_count++;

                $total_fabric_stock_qty += $stock;
                $total_fabric_stock_val += $stockValue;

                $fabric_stock_summary[] = [
                    'brand_id' => $brandId,
                    'brand_name' => $row->brand_name,
                    'stock' => $stock,
                    'stock_value' => $stockValue,
                    'days_in_warehouse' => $avgDays,
                    'min_stock' => $minStock,
                    'shortage' => $shortage,
                    'excess' => $excess,
                ];
            }

            /* Fabric Utilisation Dashboard - cached 5 mins */
            $fabricUtilData = Cache::remember('dashboard_fabric_utilisation', 300, function () {
                return $this->computeFabricUtilisationSummary();
            });
            $fabric_utilisation_summary = $fabricUtilData['summary'];
            $total_util_issued = $fabricUtilData['total_issued'];
            $total_util_consumed = $fabricUtilData['total_consumed'];
            $total_util_wastage = $fabricUtilData['total_wastage'];
            $total_util_pct = $fabricUtilData['total_util_pct'];

            /* Core Material Planner Dashboard - cached 5 mins */
            $corePlannerTotals = Cache::remember('dashboard_core_planner_totals', 300, function () {
                return $this->getCoreMaterialPlannerTotals();
            });
            $core_total_stock = $corePlannerTotals['total_stock'];
            $core_total_wip = $corePlannerTotals['total_wip'];
            $core_total_fg = $corePlannerTotals['total_fg'];
            $core_total_pipeline = $corePlannerTotals['total_pipeline'];
        }

        /* Production Dashboard */
        $wip_value = 0; $wip_cost_breakdown = collect();
        $production_wip = collect(); $production_plan_qty = 0; $production_achieved_qty = 0; $production_efficiency = 0;
        $delivery_overdue = collect(); $process_wise_status = collect();
        $cutting_emp_present = 0; $cutting_emp_total = 0; $cutting_pieces_cut = 0;
        $cutting_active_job_cards = 0; $cutting_completed_job_cards = 0; $cutting_total_job_cards = 0;
        $cutting_target = 0; $cutting_completed = 0; $cutting_pending = 0; $cutting_efficiency = 0;
        $cutting_job_cards_list = collect();

        if ($canProduction) {
            $activeJobCardIds = JobCardEntry::whereNotIn('status', ['Production Completed', 'Closed'])->pluck('id');
            $wip_material_cost = JobCardIssueItem::whereIn('job_card_entry_id', $activeJobCardIds)->join('stock_entry_items', 'job_card_issue_items.stock_entry_item_id', '=', 'stock_entry_items.id')->whereNull('job_card_issue_items.deleted_at')->sum(DB::raw('job_card_issue_items.qty_issue * stock_entry_items.price'));
            $wip_process_cost = JobCardOperation::whereIn('job_card_entry_id', $activeJobCardIds)->sum('total_cost');
            $wip_value = $wip_material_cost + $wip_process_cost;

            $wipQuery = JobCardEntry::with([
                'processGroup',
                'tasks.assignee.serviceProvider'
            ])->where('grand_total_qty', '>', 0)
                ->whereNotIn('status', ['Production Completed', 'Closed']);

            $jobCards = $wipQuery->get();
            $jobCardIds = $jobCards->pluck('id');
            $groupedRows = [];

            $userSpId = $authUser->service_provider_id;
            $isAdmin = $authId == 1 || $authUser->hasRole('Super Admin');

            $userUnitStageId = null;
            if (!$isAdmin && $userSpId && $authUser->serviceProvider) {
                $userUnitStageId = $authUser->serviceProvider->operation_stage_id;
            }

            $allMovements = DB::table('production_movements')
                ->select(
                    'job_card_id',
                    'operation_stage_id',
                    DB::raw('SUM(inward_qty) as total_inward'),
                    DB::raw('SUM(outward_qty) as total_outward')
                )
                ->groupBy('job_card_id', 'operation_stage_id')
                ->get()
                ->groupBy('job_card_id');

            $schedulesByJc = ProcessSchedule::with('operationStage')
                ->whereIn('job_card_entry_id', $jobCardIds)
                ->orderBy('id', 'asc')
                ->get()
                ->groupBy('job_card_entry_id');

            $producedByJc = DB::table('production_receipt_items')
                ->join('production_receipts', 'production_receipt_items.production_receipt_id', '=', 'production_receipts.id')
                ->where('production_receipts.status', 'Posted')
                ->whereIn('production_receipts.job_card_id', $jobCardIds)
                ->select('production_receipts.job_card_id', DB::raw('SUM(qty_to_receive) as total_produced'))
                ->groupBy('production_receipts.job_card_id')
                ->pluck('total_produced', 'job_card_id');

            foreach ($jobCards as $jc) {
                $schedules = $schedulesByJc->get($jc->id, collect());
                $jcMovements = $allMovements->get($jc->id, collect());

                if ($schedules->isEmpty()) {
                    $processName = $jc->processGroup ? $jc->processGroup->name : 'N/A';
                    $totalProduced = $producedByJc[$jc->id] ?? 0;

                    $periodInward = $jc->grand_total_qty;
                    $periodOutward = $totalProduced ?? 0;
                    $currentWip = max(0, $periodInward - $periodOutward);

                    if ($currentWip > 0) {
                        $hasSpTask = false;
                        $unitName = 'Unassigned';

                        if (!$isAdmin && $userSpId) {
                            $hasSpTask = $jc->tasks->filter(function ($t) use ($userSpId) {
                                return $t->assignee && $t->assignee->service_provider_id == $userSpId;
                            })->isNotEmpty();

                            $isProcessResponsible = ($userUnitStageId && $jc->process_group_id == $userUnitStageId);

                            if (!$hasSpTask && !$isProcessResponsible)
                                continue;
                            $unitName = $authUser->serviceProvider->name ?? 'Unknown Unit';
                        } else {
                            $firstTask = $jc->tasks->first();
                            $unitName = ($firstTask && $firstTask->assignee && $firstTask->assignee->serviceProvider) ? $firstTask->assignee->serviceProvider->name : 'Unassigned';
                        }

                        $stageName = $processName;
                        $key = $stageName;

                        if (!isset($groupedRows[$key])) {
                            $groupedRows[$key] = (object) [
                                'operation_stage_name' => $stageName,
                                'opening' => 0,
                                'inward' => 0,
                                'outward' => 0,
                                'wip' => 0,
                            ];
                        }
                        $groupedRows[$key]->inward += $periodInward;
                        $groupedRows[$key]->outward += $periodOutward;
                        $groupedRows[$key]->wip += $currentWip;
                    }
                    continue;
                }

                foreach ($schedules as $index => $schedule) {
                    $stageMovement = $jcMovements->where('operation_stage_id', $schedule->operation_stage_id)->first();

                    $inward = $stageMovement ? $stageMovement->total_inward : 0;
                    $outward = $stageMovement ? $stageMovement->total_outward : 0;

                    if ($index === 0 && $inward == 0) {
                        $inward = $jc->grand_total_qty;
                    }

                    $wip = max(0, $inward - $outward);

                    $hasSpTask = false;

                    if (!$isAdmin && $userSpId) {
                        $hasSpTask = $jc->tasks->where('stage_id', $schedule->id)->filter(function ($t) use ($userSpId) {
                            return $t->assignee && $t->assignee->service_provider_id == $userSpId;
                        })->isNotEmpty();

                        $isStageResponsible = ($userUnitStageId && $schedule->operation_stage_id == $userUnitStageId);

                        if (!$hasSpTask && !$isStageResponsible)
                            continue;
                    }

                    $stageName = $schedule->operationStage->operation_stage_name ?? 'N/A';
                    $key = $stageName;

                    if (!isset($groupedRows[$key])) {
                        $groupedRows[$key] = (object) [
                            'operation_stage_name' => $stageName,
                            'opening' => 0,
                            'inward' => 0,
                            'outward' => 0,
                            'wip' => 0,
                        ];
                    }
                    $groupedRows[$key]->inward += $inward;
                    $groupedRows[$key]->outward += $outward;
                    $groupedRows[$key]->wip += $wip;
                }
            }

            /* Production WIP (Unit Wise) */
            $production_wip = collect(array_values($groupedRows))->filter(function ($row) {
                return $row->inward > 0 || $row->outward > 0 || $row->wip > 0;
            })->values();

            $production_plan_qty = JobCardEntry::whereMonth('job_card_date', Carbon::now()->month)->whereYear('job_card_date', Carbon::now()->year)->whereNull('deleted_at')->sum('grand_total_qty');
            $production_achieved_qty = DB::table('production_receipt_items')->join('production_receipts', 'production_receipt_items.production_receipt_id', '=', 'production_receipts.id')->whereMonth('production_receipts.receipt_date', Carbon::now()->month)->whereYear('production_receipts.receipt_date', Carbon::now()->year)->sum('production_receipt_items.scan_qty');
            $production_efficiency = $production_plan_qty > 0 ? round(($production_achieved_qty / $production_plan_qty) * 100) : 0;

            $delivery_overdue = JobCardEntry::whereNotIn('status', ['Production Completed', 'Closed'])->whereNotNull('delivery_date')->where('delivery_date', '<', Carbon::today())->whereNull('deleted_at')->select('job_card_no', 'delivery_date', 'grand_total_qty', DB::raw('DATEDIFF(CURDATE(), delivery_date) as overdue_days'))->orderByDesc('overdue_days')->take(5)->get();

            $process_wise_status = DB::table('tasks')
                ->join('process_schedules', 'tasks.stage_id', '=', 'process_schedules.id')
                ->join('operation_stages', 'process_schedules.operation_stage_id', '=', 'operation_stages.id')
                ->whereNull('tasks.deleted_at')
                ->whereNull('process_schedules.deleted_at')
                ->select(
                    'operation_stages.operation_stage_name',
                    DB::raw("SUM(CASE WHEN tasks.status = 'Planned'    THEN 1 ELSE 0 END) as planned"),
                    DB::raw("SUM(CASE WHEN tasks.status = 'In Progress' THEN 1 ELSE 0 END) as in_progress"),
                    DB::raw("SUM(CASE WHEN tasks.status = 'Completed'  THEN 1 ELSE 0 END) as completed"),
                    DB::raw("SUM(CASE WHEN tasks.status = 'Hold'       THEN 1 ELSE 0 END) as hold")
                )
                ->groupBy('operation_stages.id', 'operation_stages.operation_stage_name')
                ->get();

            /* Cutting Department Dashboard (Today's Operations) - cached 5 mins */
            $cuttingData = Cache::remember('dashboard_cutting_' . $today->toDateString(), 300, function () use ($today) {
                return $this->computeCuttingDashboardData($today);
            });
            $cutting_emp_present = $cuttingData['emp_present'];
            $cutting_emp_total = $cuttingData['emp_total'];
            $cutting_pieces_cut = $cuttingData['pieces_cut_today'];
            $cutting_active_job_cards = $cuttingData['active_job_cards_count'];
            $cutting_completed_job_cards = $cuttingData['completed_job_cards_count'];
            $cutting_total_job_cards = $cuttingData['total_job_cards_count'];
            $cutting_target = $cuttingData['target'];
            $cutting_completed = $cuttingData['completed'];
            $cutting_pending = $cuttingData['pending'];
            $cutting_efficiency = $cuttingData['efficiency'];
            $cutting_job_cards_list = $cuttingData['job_cards_list'];
        }

        /* Suppliers & Maintenance Dashboard */
        $maintenance_raised = 0; $maintenance_attended = 0; $maintenance_pending = 0;
        $expiring_documents = collect();
        $supplier_perf_count = 0; $supplier_perf_spend = 0; $supplier_perf_ontime = 100; $supplier_perf_returns = 0;

        if ($canSuppliersMaint) {
            $maintenance_raised = Ticket::count();
            $maintenance_attended = Ticket::whereNotNull('resolved_date')->count();
            $maintenance_pending = Ticket::where('status', 'Active')->whereNull('resolved_date')->count();

            $expiring_documents = DocumentRepository::where('validity_date', '>=', Carbon::now())->where('validity_date', '<=', Carbon::now()->addDays(90))->whereNull('deleted_at')->get();

            /* Supplier Performance Dashboard - cached 5 mins */
            $supplierPerfData = Cache::remember('dashboard_supplier_perf', 300, function () {
                return $this->computeSupplierPerformanceData();
            });
            $supplier_perf_count = $supplierPerfData['kpis']['total_suppliers'];
            $supplier_perf_spend = $supplierPerfData['kpis']['total_spend'];
            $supplier_perf_ontime = $supplierPerfData['kpis']['overall_ontime'];
            $supplier_perf_returns = $supplierPerfData['kpis']['total_returns'];
        }

        return view('dashboard', compact(
            'sales_today',
            'sales_month',
            'sales_year',
            'sales_count_today',
            'sales_count_month',
            'sales_count_year',
            'orders_today',
            'orders_month',
            'total_stock',
            'urgent_orders',
            'total_sales_value',
            'sales_return',
            'bill_discount',
            'bill_discount_percent',
            'cash_discount',
            'cash_discount_percent',
            'total_debtors',
            'total_purchase',
            'purchase_return',
            'total_creditors',
            'debtors_aging',
            'creditors_aging',
            'creditors_total_count',
            'collection_performance',
            'fabric_value',
            'accessories_value',
            'wip_value',
            'finished_goods_value',
            'months_labels',
            'sales_chart_data',
            'collection_chart_data',
            'purchase_chart_data',
            'payment_chart_data',
            'production_wip',
            'production_plan_qty',
            'production_achieved_qty',
            'production_efficiency',
            'delivery_overdue',
            'process_wise_status',
            'wip_cost_breakdown',
            'maintenance_raised',
            'maintenance_attended',
            'maintenance_pending',
            'expiring_documents',
            'total_emp',
            'present_emp_today',
            'absent_emp_today',
            'late_emp_today',
            'overtime_today',
            'dbDevices',
            'attendance_chart_data',
            'today_sales_qty',
            'today_sales_wot',
            'today_return_qty',
            'today_return_wot',
            'today_net_qty',
            'today_net_wot',
            'month_sales_qty',
            'month_sales_wot',
            'month_return_qty',
            'month_return_wot',
            'month_net_qty',
            'month_net_wot',
            'year_sales_qty',
            'year_sales_wot',
            'year_return_qty',
            'year_return_wot',
            'year_net_qty',
            'year_net_wot',
            'today_missed_qty',
            'today_missed_value',
            'month_missed_qty',
            'month_missed_value',
            'year_missed_qty',
            'year_missed_value',
            'fabric_stock_summary',
            'total_fabric_stock_qty',
            'total_fabric_stock_val',
            'fabric_shortage_count',
            'fabric_excess_count',
            'fabric_utilisation_summary',
            'total_util_issued',
            'total_util_consumed',
            'total_util_wastage',
            'total_util_pct',
            'core_total_stock',
            'core_total_wip',
            'core_total_fg',
            'core_total_pipeline',
            'supplier_perf_count',
            'supplier_perf_spend',
            'supplier_perf_ontime',
            'supplier_perf_returns',
            'kpiCardData',
            'cutting_emp_present',
            'cutting_emp_total',
            'cutting_pieces_cut',
            'cutting_active_job_cards',
            'cutting_completed_job_cards',
            'cutting_total_job_cards',
            'cutting_target',
            'cutting_completed',
            'cutting_pending',
            'cutting_efficiency',
            'cutting_job_cards_list',
            'payroll_unit_summary'
        ));
    }

    /**
     * Compute real-time Cutting Department KPI data for current date (today).
     */
    protected function computeCuttingDashboardData($today)
    {
        $cuttingDept = \App\Models\Department::where('department', 'like', '%CUTTING%')->first();
        $cuttingDeptId = $cuttingDept ? $cuttingDept->id : 3;

        $cuttingEmpUsers = \App\Models\User::where('status', 'Active')->where('department_id', $cuttingDeptId)->where('id', '!=', 1)->get();

        $empTotal = $cuttingEmpUsers->count();
        $empCodes = $cuttingEmpUsers->pluck('emp_id')->filter()->toArray();

        $empPresent = Attendance::whereDate('date', $today)->whereIn('emp_code', $empCodes)->whereIn('status', ['Present', 'Late', 'Overtime'])->count();

        $cuttingStage = \App\Models\OperationStage::where('operation_stage_name', 'like', '%CUTTING%')->first();
        $cuttingStageId = $cuttingStage ? $cuttingStage->id : 1;

        $cuttingTaskIds = \App\Models\Task::whereHas('stage', function ($q) use ($cuttingStageId) {
            $q->where('operation_stage_id', $cuttingStageId);
        })->pluck('id');

        $issueProducedToday = JobCardIssueItem::whereDate('updated_at', $today)->whereNull('deleted_at')->sum('produced_qty');

        $movementOutwardToday = \App\Models\ProductionMovement::where('operation_stage_id', $cuttingStageId)->whereDate('created_at', $today)->whereNull('deleted_at')->sum('outward_qty');

        $taskCompletedToday = \App\Models\TaskAssignEmployee::whereIn('task_id', $cuttingTaskIds)->whereDate('updated_at', $today)->whereNull('deleted_at')->sum('completed_qty');
        $piecesCutToday = max(floatval($issueProducedToday), floatval($movementOutwardToday), floatval($taskCompletedToday));
        $cuttingScheduleJcIds = ProcessSchedule::where('operation_stage_id', $cuttingStageId)->pluck('job_card_entry_id')->unique();

        $cuttingJobCardsQuery = JobCardEntry::whereIn('id', $cuttingScheduleJcIds)->whereNull('deleted_at');

        $activeJobCardsCount = (clone $cuttingJobCardsQuery)->whereNotIn('status', ['Production Completed', 'Closed'])->count();
        $completedJobCardsCount = (clone $cuttingJobCardsQuery)->where('status', 'Production Completed')->count();
        $totalJobCardsCount = (clone $cuttingJobCardsQuery)->count();

        $jobCardsList = JobCardEntry::with(['brand', 'item.style', 'serviceProvider', 'issueItems'])
            ->whereIn('id', $cuttingScheduleJcIds)
            ->whereNull('deleted_at')
            ->orderByDesc('id')
            ->get()
            ->map(function ($jc) {
                return [
                    'id' => $jc->id,
                    'job_card_no' => $jc->job_card_no,
                    'brand' => $jc->brand->brand_name ?? 'N/A',
                    'style' => $jc->item->style->style_name ?? '-',
                    'unit' => $jc->serviceProvider->name ?? 'In-House',
                    'order_qty' => floatval($jc->grand_total_qty),
                    'pieces_cut' => floatval($jc->issueItems->sum('produced_qty')),
                    'delivery_date' => $jc->delivery_date ? date('d-M-Y', strtotime($jc->delivery_date)) : '-',
                    'status' => $jc->status ?: 'In Progress',
                    'url' => url('job_card_entries/view/' . $jc->id),
                ];
            });

        $tasksTargetToday = \App\Models\Task::whereHas('stage', function ($q) use ($cuttingStageId) {
            $q->where('operation_stage_id', $cuttingStageId);
        })->whereDate('issue_date', $today)->sum('issue_qty');

        $target = $tasksTargetToday > 0 ? floatval($tasksTargetToday) : floatval($cuttingStage->target ?? 3100);
        $completed = $piecesCutToday;
        $pending = max(0, $target - $completed);
        $efficiency = $target > 0 ? round(($completed / $target) * 100, 1) : 0;

        return [
            'emp_present' => $empPresent,
            'emp_total' => $empTotal,
            'pieces_cut_today' => $piecesCutToday,
            'active_job_cards_count' => $activeJobCardsCount,
            'completed_job_cards_count' => $completedJobCardsCount,
            'total_job_cards_count' => $totalJobCardsCount,
            'target' => $target,
            'completed' => $completed,
            'pending' => $pending,
            'efficiency' => $efficiency,
            'job_cards_list' => $jobCardsList,
        ];
    }

    private function formatIndianNumber($num, $dec = 2)
    {
        $num = floatval($num);
        $isNeg = $num < 0;
        $num = abs($num);
        $formatted = number_format($num, $dec, '.', '');
        $parts = explode('.', $formatted);
        $intPart = $parts[0];
        $decPart = isset($parts[1]) ? '.' . $parts[1] : '';

        $len = strlen($intPart);
        if ($len > 3) {
            $last3 = substr($intPart, -3);
            $rest = substr($intPart, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $intPart = $rest . ',' . $last3;
        }
        return ($isNeg ? '-' : '') . $intPart . $decPart;
    }

    public function fabricInventoryDrilldown(Request $request)
    {
        $level = $request->input('level', 'brand');
        $brandId = $request->input('brand_id');
        $styleId = $request->input('style_id');

        $search = $request->input('search');
        if (is_array($search) && isset($search['value'])) {
            $search = trim(strtolower($search['value']));
        } else {
            $search = trim(strtolower(is_string($search) ? $search : ''));
        }

        if (!in_array($level, ['brand', 'style', 'artno'])) {
            return response()->json(['error' => 'Invalid request'], 422);
        }
        if ($level === 'style' && !$brandId) {
            return response()->json(['error' => 'brand_id required'], 422);
        }
        if ($level === 'artno' && !$styleId) {
            return response()->json(['error' => 'style_id required'], 422);
        }

        $base = DB::table('stock_entry_items as sei')->leftJoin('raw_materials as rm', 'sei.raw_material_id', '=', 'rm.id')->where('sei.store_category_id', 1)->whereNull('sei.deleted_at');

        if ($level === 'brand') {
            $base->leftJoin('brands as b', 'sei.brand_id', '=', 'b.id')
                ->selectRaw("
                    sei.brand_id as id,
                    COALESCE(b.brand_name, 'Unknown Brand') as label,
                    SUM(sei.qty_in - COALESCE(sei.qty_out, 0)) as stock,
                    SUM((sei.qty_in - COALESCE(sei.qty_out, 0)) * COALESCE(sei.price, 0)) as stock_value,
                    ROUND(AVG(DATEDIFF(CURDATE(), sei.created_at))) as avg_days,
                    0 as min_stock_sum
                 ")
                ->groupBy('sei.brand_id', 'b.brand_name');

            $minStocksByBrand = DB::table('stock_entry_items as sei2')
                ->join('raw_materials as rm2', 'sei2.raw_material_id', '=', 'rm2.id')
                ->where('sei2.store_category_id', 1)
                ->whereNull('sei2.deleted_at')
                ->select('sei2.brand_id', 'rm2.id as rm_id', DB::raw('COALESCE(rm2.min_stock, 0) as min_stock'))
                ->distinct()
                ->get()
                ->groupBy('brand_id')
                ->map(function ($items) {
                    return $items->sum('min_stock'); });

        } elseif ($level === 'style') {
            $base->where('sei.brand_id', $brandId)
                ->leftJoin('styles as s', 'sei.style_id', '=', 's.id')
                ->selectRaw("
                    sei.style_id as id,
                    COALESCE(s.style_name, 'Unknown Style') as label,
                    SUM(sei.qty_in - COALESCE(sei.qty_out, 0)) as stock,
                    SUM((sei.qty_in - COALESCE(sei.qty_out, 0)) * COALESCE(sei.price, 0)) as stock_value,
                    ROUND(AVG(DATEDIFF(CURDATE(), sei.created_at))) as avg_days,
                    COALESCE(SUM(DISTINCT COALESCE(rm.min_stock, 0)), 0) as min_stock_sum
                 ")
                ->groupBy('sei.style_id', 's.style_name');
        } else {
            $base->where('sei.brand_id', $brandId)
                ->where('sei.style_id', $styleId)
                ->leftJoin('fabric_sizes as fs', 'sei.fabric_width_id', '=', 'fs.id')
                ->selectRaw("
                    sei.art_no as label,
                    sei.fabric_width_id,
                    COALESCE(fs.width, '—') as fabric_width,
                    SUM(sei.qty_in - COALESCE(sei.qty_out, 0)) as stock,
                    SUM((sei.qty_in - COALESCE(sei.qty_out, 0)) * COALESCE(sei.price, 0)) as stock_value,
                    ROUND(AVG(DATEDIFF(CURDATE(), sei.created_at))) as avg_days,
                    COALESCE(SUM(DISTINCT COALESCE(rm.min_stock, 0)), 0) as min_stock_sum
                 ")
                ->groupBy('sei.art_no', 'sei.fabric_width_id', 'fs.width');
        }

        $base->having('stock', '>', 0)->orderByDesc('stock');
        $rows = $base->get();

        $data = [];
        $totalStock = 0;
        $totalVal = 0;
        $totalMin = 0;
        $totalShort = 0;
        $totalExc = 0;

        foreach ($rows as $row) {
            $stock = floatval($row->stock);

            if ($level === 'brand') {
                $minStock = floatval($minStocksByBrand[$row->id] ?? 0);
            } else {
                $minStock = floatval($row->min_stock_sum);
            }

            $shortage = max(0, $minStock - $stock);
            $excess = max(0, $stock - $minStock);

            $item = [
                'id' => $row->id ?? null,
                'label' => $level === 'artno' && empty($row->label) ? '(No Art No.)' : $row->label,
                'stock' => $stock,
                'stock_value' => floatval($row->stock_value),
                'days_in_warehouse' => intval($row->avg_days),
                'min_stock' => $minStock,
                'shortage' => $shortage,
                'excess' => $excess,
            ];

            if ($level === 'artno') {
                $item['fabric_width'] = $row->fabric_width;
            }

            if ($search !== '') {
                $statusText = $item['shortage'] > 0 ? 'Shortage Reorder' : ($item['excess'] > 0 ? 'Excess' : 'Optimal Balanced');
                $rowText = implode(' ', [
                    $item['label'],
                    $item['fabric_width'] ?? '',
                    $item['stock'],
                    number_format($item['stock'], 2),
                    $this->formatIndianNumber($item['stock']),
                    $item['stock_value'],
                    number_format($item['stock_value'], 2),
                    $this->formatIndianNumber($item['stock_value']),
                    $item['days_in_warehouse'] . ' days',
                    $item['min_stock'] > 0 ? $item['min_stock'] : '',
                    $item['min_stock'] > 0 ? number_format($item['min_stock'], 2) : '',
                    $item['min_stock'] > 0 ? $this->formatIndianNumber($item['min_stock']) : '',
                    $item['shortage'] > 0 ? $item['shortage'] : '',
                    $item['shortage'] > 0 ? number_format($item['shortage'], 2) : '',
                    $item['shortage'] > 0 ? $this->formatIndianNumber($item['shortage']) : '',
                    $item['excess'] > 0 ? $item['excess'] : '',
                    $item['excess'] > 0 ? number_format($item['excess'], 2) : '',
                    $item['excess'] > 0 ? $this->formatIndianNumber($item['excess']) : '',
                    $statusText
                ]);

                $cleanRow = str_replace(['₹', ',', '%', '(', ')', '"', "'"], ' ', $rowText);
                $cleanSearch = trim(preg_replace('/\s+/', ' ', str_replace(['₹', ',', '%', '(', ')', '"', "'"], ' ', $search)));

                if (stripos($rowText, $search) === false && stripos($cleanRow, $cleanSearch) === false) {
                    continue;
                }
            }

            $totalStock += $item['stock'];
            $totalVal += $item['stock_value'];
            $totalMin += $item['min_stock'];
            $totalShort += $item['shortage'];
            $totalExc += $item['excess'];

            $data[] = $item;
        }

        $total = count($data);
        if ($request->has('start')) {
            $start = max(0, intval($request->input('start', 0)));
            $length = intval($request->input('length', 10));
            if ($length < 0)
                $length = $total;
        } else {
            $perPage = intval($request->input('per_page', 10));
            $page = intval($request->input('page', 1));
            $lastPage = ceil($total / $perPage) ?: 1;
            $page = max(1, min($page, $lastPage));
            $start = ($page - 1) * $perPage;
            $length = $perPage;
        }

        $paginatedData = array_slice($data, $start, $length);

        return response()->json([
            'draw' => intval($request->get('draw', 1)),
            'recordsTotal' => $total,
            'recordsFiltered' => $total,
            'data' => array_values($paginatedData),
            'current_page' => isset($page) ? $page : 1,
            'last_page' => isset($lastPage) ? $lastPage : 1,
            'total' => $total,
            'totals' => [
                'stock' => $totalStock,
                'stock_value' => $totalVal,
                'min_stock' => $totalMin,
                'shortage' => $totalShort,
                'excess' => $totalExc,
            ]
        ]);
    }

    /**
     * AJAX endpoint for Accessories Inventory Dashboard 2-level drill-down.
     * Filtered by store_category_id = 2 (Accessories)
     */
    public function accessoriesInventoryDrilldown(Request $request)
    {
        $level = $request->input('level', 'brand'); 
        $brandId = $request->input('brand_id');

        $search = $request->input('search');
        if (is_array($search) && isset($search['value'])) {
            $search = trim(strtolower($search['value']));
        } else {
            $search = trim(strtolower(is_string($search) ? $search : ''));
        }

        if (!in_array($level, ['brand', 'artno'])) {
            return response()->json(['error' => 'Invalid request'], 422);
        }
        if ($level === 'artno' && !$brandId) {
            return response()->json(['error' => 'brand_id required'], 422);
        }

        $base = DB::table('stock_entry_items as sei')->leftJoin('raw_materials as rm', 'sei.raw_material_id', '=', 'rm.id')->where('sei.store_category_id', 2)->whereNull('sei.deleted_at');

        if ($level === 'brand') {
            $base->leftJoin('brands as b', 'sei.brand_id', '=', 'b.id')
                ->selectRaw("
                    sei.brand_id as id,
                    COALESCE(b.brand_name, 'Unknown Brand') as label,
                    SUM(sei.qty_in - COALESCE(sei.qty_out, 0)) as stock,
                    SUM((sei.qty_in - COALESCE(sei.qty_out, 0)) * COALESCE(sei.price, 0)) as stock_value,
                    ROUND(AVG(DATEDIFF(CURDATE(), sei.created_at))) as avg_days,
                    0 as min_stock_sum
                 ")
                ->groupBy('sei.brand_id', 'b.brand_name');

            $minStocksByBrand = DB::table('stock_entry_items as sei2')
                ->join('raw_materials as rm2', 'sei2.raw_material_id', '=', 'rm2.id')
                ->where('sei2.store_category_id', 2)
                ->whereNull('sei2.deleted_at')
                ->select('sei2.brand_id', 'rm2.id as rm_id', DB::raw('COALESCE(rm2.min_stock, 0) as min_stock'))
                ->distinct()
                ->get()
                ->groupBy('brand_id')
                ->map(function ($items) {
                    return $items->sum('min_stock'); });

        } else {
            $base->where('sei.brand_id', $brandId)
                ->leftJoin('fabric_sizes as fs', 'sei.fabric_width_id', '=', 'fs.id')
                ->selectRaw("
                    sei.art_no as label,
                    sei.fabric_width_id,
                    COALESCE(fs.width, '—') as fabric_width,
                    SUM(sei.qty_in - COALESCE(sei.qty_out, 0)) as stock,
                    SUM((sei.qty_in - COALESCE(sei.qty_out, 0)) * COALESCE(sei.price, 0)) as stock_value,
                    ROUND(AVG(DATEDIFF(CURDATE(), sei.created_at))) as avg_days,
                    COALESCE(SUM(DISTINCT COALESCE(rm.min_stock, 0)), 0) as min_stock_sum
                 ")
                ->groupBy('sei.art_no', 'sei.fabric_width_id', 'fs.width');
        }

        $base->having('stock', '>', 0)->orderByDesc('stock');
        $rows = $base->get();

        $data = [];
        $totalStock = 0;
        $totalVal = 0;
        $totalMin = 0;
        $totalShort = 0;
        $totalExc = 0;

        foreach ($rows as $row) {
            $stock = floatval($row->stock);

            if ($level === 'brand') {
                $minStock = floatval($minStocksByBrand[$row->id] ?? 0);
            } else {
                $minStock = floatval($row->min_stock_sum);
            }

            $shortage = max(0, $minStock - $stock);
            $excess = max(0, $stock - $minStock);

            $item = [
                'id' => $row->id ?? null,
                'label' => $level === 'artno' && empty($row->label) ? '(No Art No.)' : $row->label,
                'stock' => $stock,
                'stock_value' => floatval($row->stock_value),
                'days_in_warehouse' => intval($row->avg_days),
                'min_stock' => $minStock,
                'shortage' => $shortage,
                'excess' => $excess,
            ];

            if ($level === 'artno') {
                $item['fabric_width'] = $row->fabric_width;
            }

            // Apply universal search filtering across all columns
            if ($search !== '') {
                $statusText = $item['shortage'] > 0 ? 'Shortage Reorder' : ($item['excess'] > 0 ? 'Excess' : 'Optimal Balanced');
                $rowText = implode(' ', [
                    $item['label'],
                    $item['fabric_width'] ?? '',
                    $item['stock'],
                    number_format($item['stock'], 2),
                    $this->formatIndianNumber($item['stock']),
                    $item['stock_value'],
                    number_format($item['stock_value'], 2),
                    $this->formatIndianNumber($item['stock_value']),
                    $item['days_in_warehouse'] . ' days',
                    $item['min_stock'] > 0 ? $item['min_stock'] : '',
                    $item['min_stock'] > 0 ? number_format($item['min_stock'], 2) : '',
                    $item['min_stock'] > 0 ? $this->formatIndianNumber($item['min_stock']) : '',
                    $item['shortage'] > 0 ? $item['shortage'] : '',
                    $item['shortage'] > 0 ? number_format($item['shortage'], 2) : '',
                    $item['shortage'] > 0 ? $this->formatIndianNumber($item['shortage']) : '',
                    $item['excess'] > 0 ? $item['excess'] : '',
                    $item['excess'] > 0 ? number_format($item['excess'], 2) : '',
                    $item['excess'] > 0 ? $this->formatIndianNumber($item['excess']) : '',
                    $statusText
                ]);

                $cleanRow = str_replace(['₹', ',', '%', '(', ')', '"', "'"], ' ', $rowText);
                $cleanSearch = trim(preg_replace('/\s+/', ' ', str_replace(['₹', ',', '%', '(', ')', '"', "'"], ' ', $search)));

                if (stripos($rowText, $search) === false && stripos($cleanRow, $cleanSearch) === false) {
                    continue;
                }
            }

            $totalStock += $item['stock'];
            $totalVal += $item['stock_value'];
            $totalMin += $item['min_stock'];
            $totalShort += $item['shortage'];
            $totalExc += $item['excess'];

            $data[] = $item;
        }

        $total = count($data);
        if ($request->has('start')) {
            $start = max(0, intval($request->input('start', 0)));
            $length = intval($request->input('length', 10));
            if ($length < 0)
                $length = $total;
        } else {
            $perPage = intval($request->input('per_page', 10));
            $page = intval($request->input('page', 1));
            $lastPage = ceil($total / $perPage) ?: 1;
            $page = max(1, min($page, $lastPage));
            $start = ($page - 1) * $perPage;
            $length = $perPage;
        }

        $paginatedData = array_slice($data, $start, $length);

        return response()->json([
            'draw' => intval($request->get('draw', 1)),
            'recordsTotal' => $total,
            'recordsFiltered' => $total,
            'data' => array_values($paginatedData),
            'current_page' => isset($page) ? $page : 1,
            'last_page' => isset($lastPage) ? $lastPage : 1,
            'total' => $total,
            'totals' => [
                'stock' => $totalStock,
                'stock_value' => $totalVal,
                'min_stock' => $totalMin,
                'shortage' => $totalShort,
                'excess' => $totalExc,
            ]
        ]);
    }

    private function computeOperationsKpiCard()
    {
        $pendingQuery = DB::table('sales_orders')->where('status', 'Pending')->whereNull('deleted_at');

        $totalPending = (clone $pendingQuery)->count();
        $dueToday = (clone $pendingQuery)->whereNotNull('delivery_date')->where('delivery_date', '!=', '0000-00-00')->whereDate('delivery_date', '<=', date('Y-m-d'))->count();

        $pendingStatus = 'green';
        if ($totalPending > 20 || $dueToday > 10) {
            $pendingStatus = 'red';
        } elseif ($totalPending >= 5 || $dueToday > 0) {
            $pendingStatus = 'yellow';
        }

        $leadTimeQuery = DB::table('sales_invoices')->join('sales_orders', 'sales_invoices.so_id', '=', 'sales_orders.id')->whereNull('sales_invoices.deleted_at')->whereNull('sales_orders.deleted_at')->whereNotNull('sales_invoices.inv_date')->whereNotNull('sales_orders.so_date')->where('sales_invoices.inv_date', '>=', 'sales_orders.so_date');

        $leadTimeDays = (clone $leadTimeQuery)->where('sales_invoices.inv_date', '>=', Carbon::now()->subDays(30))->selectRaw('AVG(DATEDIFF(sales_invoices.inv_date, sales_orders.so_date)) as avg_days')->value('avg_days');

        if ($leadTimeDays === null) {
            $leadTimeDays = $leadTimeQuery->selectRaw('AVG(DATEDIFF(sales_invoices.inv_date, sales_orders.so_date)) as avg_days')->value('avg_days');
        }

        $leadTimeDays = $leadTimeDays !== null ? round(floatval($leadTimeDays), 1) : 0.0;
        $leadStatus = 'green';
        if ($leadTimeDays > 5.0) {
            $leadStatus = 'red';
        } elseif ($leadTimeDays > 3.0) {
            $leadStatus = 'yellow';
        }

        $whCapQuery = DB::table('warehouse_brand_capacities')->where('status', 'Active');
        $activeWhIds = (clone $whCapQuery)->distinct()->pluck('warehouse_id')->toArray();
        $totalCapacity = floatval($whCapQuery->sum('capacity_pcs') ?? 0);

        $stockQuery = DB::table('stock_entry_items')
            ->leftJoin('stock_entries', 'stock_entry_items.stock_entry_id', '=', 'stock_entries.id')
            ->where('stock_entry_items.stock_type', 'finished_goods')
            ->whereNull('stock_entry_items.deleted_at')
            ->where(function ($q) {
                $q->whereNull('stock_entry_items.store_category_id')
                    ->orWhere('stock_entry_items.store_category_id', '!=', 6);
            });

        if (!empty($activeWhIds)) {
            $stockQuery->where(function ($q) use ($activeWhIds) {
                $q->whereIn('stock_entry_items.warehouse_id', $activeWhIds)
                    ->orWhereIn('stock_entries.warehouse_id', $activeWhIds);
            });
        }

        $totalFgStock = floatval($stockQuery->selectRaw('SUM(stock_entry_items.qty_in - stock_entry_items.qty_out) as net_stock')->value('net_stock') ?? 0);
        $totalFgStock = max(0, $totalFgStock);

        $utilizationPct = $totalCapacity > 0 ? round(($totalFgStock / $totalCapacity) * 100, 1) : 0.0;
        $utilStatus = 'green';
        if ($utilizationPct > 95) {
            $utilStatus = 'red';
        } elseif ($utilizationPct > 80 || ($utilizationPct < 40 && $totalCapacity > 0)) {
            $utilStatus = 'yellow';
        }

        // 4. Dispatch Accuracy
        $totalDispatches = DB::table('sales_invoices')->whereNull('deleted_at')->count();
        $dispatchErrors = DB::table('credit_notes')->whereNull('deleted_at')
            ->where(function ($q) {
                $q->where('fault', 'Warehouse Fault')
                    ->orWhereIn('reason', ['Invoice Mistake', 'Delay Despatch']);
            })
            ->count();

        $accuracyPct = $totalDispatches > 0 ? round((($totalDispatches - $dispatchErrors) / $totalDispatches) * 100, 2) : 100.0;

        $accuracyStatus = 'green';
        if ($accuracyPct < 95.0) {
            $accuracyStatus = 'red';
        } elseif ($accuracyPct < 99.0) {
            $accuracyStatus = 'yellow';
        }

        return [
            'pending_orders' => [
                'total' => $totalPending,
                'due_today' => $dueToday,
                'display' => number_format($totalPending) . ' Orders (' . number_format($dueToday) . ' Due Today)',
                'status' => $pendingStatus
            ],
            'average_lead_time' => [
                'days' => $leadTimeDays,
                'display' => $leadTimeDays . ' Days',
                'status' => $leadStatus
            ],
            'warehouse_utilisation' => [
                'capacity' => $totalCapacity,
                'fg_stock' => $totalFgStock,
                'pct' => $utilizationPct,
                'display' => $utilizationPct . '%',
                'status' => $utilStatus
            ],
            'dispatch_accuracy' => [
                'total' => $totalDispatches,
                'errors' => $dispatchErrors,
                'pct' => $accuracyPct,
                'display' => $accuracyPct . '% (' . number_format($dispatchErrors) . ' Errors)',
                'status' => $accuracyStatus
            ]
        ];
    }

    private function computeFabricUtilisationSummary()
    {
        $utilJobCards = JobCardEntry::with([
            'brand',
            'serviceProvider',
            'issueItems',
            'fabricDetails',
            'item.style'
        ])
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('job_card_date')
            ->orderBy('job_card_date', 'desc')
            ->get();

        $utilJobCardIds = $utilJobCards->pluck('id')->toArray();
        $utilStyleMap = [];
        if (!empty($utilJobCardIds)) {
            $utilStyleRows = DB::table('job_card_fabric_details as jcfd')
                ->join('stock_entry_items as sei', function ($join) {
                    $join->on('sei.stock_entry_id', '=', 'jcfd.stock_entry_id')
                        ->on('sei.art_no', '=', 'jcfd.art_no');
                })
                ->join('styles as s', 'sei.style_id', '=', 's.id')
                ->whereIn('jcfd.job_card_entry_id', $utilJobCardIds)
                ->whereNull('jcfd.deleted_at')
                ->whereNull('sei.deleted_at')
                ->select('jcfd.job_card_entry_id', 's.style_name')
                ->distinct()
                ->get();
            foreach ($utilStyleRows as $sr) {
                if (!isset($utilStyleMap[$sr->job_card_entry_id])) {
                    $utilStyleMap[$sr->job_card_entry_id] = [];
                }
                $utilStyleMap[$sr->job_card_entry_id][] = $sr->style_name;
            }
        }

        $fabric_utilisation_summary = [];
        $total_util_issued = 0;
        $total_util_consumed = 0;
        $total_util_wastage = 0;
        $total_util_cutting = 0;

        foreach ($utilJobCards as $jc) {
            $brandName = $jc->brand ? $jc->brand->brand_name : 'Unassigned Brand';
            $brandId = $jc->brand_id ?: 0;
            $cuttingQty = floatval($jc->grand_total_qty ?: 0);

            $issuedFromItems = $jc->issueItems->sum('qty_issue');
            $issuedFromDetails = $jc->fabricDetails->sum('total_qty');
            $calcIssued = $jc->grand_total_qty * ($jc->average ?: 0);

            $fabricIssued = $issuedFromItems > 0 ? $issuedFromItems : ($issuedFromDetails > 0 ? $issuedFromDetails : $calcIssued);

            $consumedFromItems = $jc->issueItems->sum('qty_used');
            $consumedFromDetails = $jc->fabricDetails->sum('used_qty');
            $fabricConsumed = $consumedFromItems > 0 ? $consumedFromItems : ($consumedFromDetails > 0 ? $consumedFromDetails : ($jc->status == 'Completed' ? $fabricIssued : 0));

            $wastage = $jc->issueItems->sum('qty_wastage');
            if ($wastage == 0 && $fabricIssued > $fabricConsumed && $jc->status == 'Completed') {
                $wastage = max(0, $fabricIssued - $fabricConsumed);
            }

            $utilisation = $fabricIssued > 0 ? round(($fabricConsumed / $fabricIssued) * 100, 1) : 0;
            if ($utilisation > 100)
                $utilisation = 100.0;

            $style = 'N/A';
            if (!empty($utilStyleMap[$jc->id])) {
                $style = implode(', ', array_unique($utilStyleMap[$jc->id]));
            } elseif ($jc->item && $jc->item->style) {
                $style = $jc->item->style->style_name;
            }

            $serviceProviderName = $jc->serviceProvider ? $jc->serviceProvider->name : 'In-House';

            $total_util_issued += $fabricIssued;
            $total_util_consumed += $fabricConsumed;
            $total_util_wastage += $wastage;
            $total_util_cutting += $cuttingQty;

            $issueDate = $jc->job_card_date ? date('Y-m-d', strtotime($jc->job_card_date)) : null;
            $deliveryDate = $jc->delivery_date ? date('Y-m-d', strtotime($jc->delivery_date)) : null;

            $noOfDaysStr = '-';
            if (!empty($jc->no_of_days)) {
                $noOfDaysStr = $jc->no_of_days . ' Days';
            } elseif ($issueDate && $deliveryDate) {
                $days = (new \DateTime($deliveryDate))->diff(new \DateTime($issueDate))->days;
                $noOfDaysStr = $days . ' Days';
            } elseif ($issueDate) {
                $today = date('Y-m-d');
                $days = (new \DateTime($today))->diff(new \DateTime($issueDate))->days;
                $noOfDaysStr = $days . ' Days';
            }

            $jobCardDetail = [
                'id' => $jc->id,
                'job_card_no' => $jc->job_card_no,
                'date' => $jc->job_card_date ? date('d-M-Y', strtotime($jc->job_card_date)) : '-',
                'issue_date' => $jc->job_card_date ? date('d-M-Y', strtotime($jc->job_card_date)) : '-',
                'delivery_date' => $jc->delivery_date ? date('d-M-Y', strtotime($jc->delivery_date)) : '-',
                'no_of_days' => $noOfDaysStr,
                'service_provider' => $serviceProviderName,
                'style' => $style,
                'cutting_qty' => $cuttingQty,
                'fabric_issued' => floatval($fabricIssued),
                'fabric_consumed' => floatval($fabricConsumed),
                'wastage' => floatval($wastage),
                'utilisation' => $utilisation,
                'remarks' => $jc->remarks ?: '-',
                'status' => $jc->status ?: 'Draft',
            ];

            $groupKey = $brandId . '-' . $style . '-' . $serviceProviderName;

            if (!isset($fabric_utilisation_summary[$groupKey])) {
                $fabric_utilisation_summary[$groupKey] = [
                    'brand_id' => $brandId,
                    'brand_name' => $brandName,
                    'style' => $style,
                    'service_provider' => $serviceProviderName,
                    'job_cards_count' => 0,
                    'cutting_qty' => 0,
                    'fabric_issued' => 0,
                    'fabric_consumed' => 0,
                    'wastage' => 0,
                    'utilisation' => 0,
                    'job_cards' => []
                ];
            }

            $fabric_utilisation_summary[$groupKey]['job_cards_count']++;
            $fabric_utilisation_summary[$groupKey]['cutting_qty'] += $cuttingQty;
            $fabric_utilisation_summary[$groupKey]['fabric_issued'] += $fabricIssued;
            $fabric_utilisation_summary[$groupKey]['fabric_consumed'] += $fabricConsumed;
            $fabric_utilisation_summary[$groupKey]['wastage'] += $wastage;
            $fabric_utilisation_summary[$groupKey]['job_cards'][] = $jobCardDetail;
        }

        foreach ($fabric_utilisation_summary as &$b) {
            $b['utilisation'] = $b['fabric_issued'] > 0
                ? round(($b['fabric_consumed'] / $b['fabric_issued']) * 100, 1)
                : 0;
            if ($b['utilisation'] > 100)
                $b['utilisation'] = 100.0;
        }
        unset($b);

        usort($fabric_utilisation_summary, function ($a, $b) {
            return $b['fabric_issued'] <=> $a['fabric_issued'];
        });

        $total_util_pct = $total_util_issued > 0 ? round(($total_util_consumed / $total_util_issued) * 100, 1) : 0;

        return [
            'summary' => array_values($fabric_utilisation_summary),
            'total_issued' => $total_util_issued,
            'total_consumed' => $total_util_consumed,
            'total_wastage' => $total_util_wastage,
            'total_cutting' => $total_util_cutting,
            'total_util_pct' => $total_util_pct,
        ];
    }

    public function getFabricUtilisationAjax(Request $request)
    {
        $allData = $this->computeFabricUtilisationSummary();
        $search = trim(strval($request->input('search.value', $request->get('search', ''))));

        $summary = $allData['summary'];

        if (!empty($search)) {
            $cleanSearch = trim(preg_replace('/\s+/', ' ', str_ireplace(['jcs', 'pcs', '%', 'm', ','], ' ', $search)));

            $summary = array_values(array_filter($summary, function ($item) use ($search, $cleanSearch) {
                $jcs = $item['job_cards_count'] ?? 0;
                $cutting = $item['cutting_qty'] ?? 0;
                $issued = floatval($item['fabric_issued'] ?? 0);
                $consumed = floatval($item['fabric_consumed'] ?? 0);
                $wastage = floatval($item['wastage'] ?? 0);
                $util = floatval($item['utilisation'] ?? 0);

                $rowText = implode(' ', [
                    $item['brand_name'] ?? '',
                    $item['style'] ?? '',
                    $item['service_provider'] ?? '',
                    $jcs,
                    $jcs . ' JCs',
                    $jcs . ' jcs',
                    $cutting,
                    number_format($cutting) . ' Pcs',
                    number_format($cutting),
                    $issued,
                    number_format($issued, 2),
                    $consumed,
                    number_format($consumed, 2),
                    $wastage,
                    number_format($wastage, 2),
                    $util,
                    $util . '%',
                    round($util) . '%'
                ]);

                $cleanRow = preg_replace('/\s+/', ' ', str_ireplace(['jcs', 'pcs', '%', 'm', ','], ' ', $rowText));

                return stripos($rowText, $search) !== false 
                    || (!empty($cleanSearch) && stripos($cleanRow, $cleanSearch) !== false);
            }));
        }

        $recordsTotal = count($allData['summary']);
        $recordsFiltered = count($summary);

        // Sorting
        $order = $request->get('order');
        if (is_array($order) && !empty($order)) {
            $colIdx = intval($order[0]['column'] ?? 0);
            $dir = strtolower($order[0]['dir'] ?? 'asc');
            $colMap = [
                1 => 'brand_name',
                2 => 'style',
                3 => 'service_provider',
                4 => 'job_cards_count',
                5 => 'cutting_qty',
                6 => 'fabric_issued',
                7 => 'fabric_consumed',
                8 => 'wastage',
                9 => 'utilisation',
            ];
            if (isset($colMap[$colIdx])) {
                $sortKey = $colMap[$colIdx];
                usort($summary, function ($a, $b) use ($sortKey, $dir) {
                    $valA = $a[$sortKey] ?? 0;
                    $valB = $b[$sortKey] ?? 0;
                    if (is_numeric($valA) && is_numeric($valB)) {
                        $cmp = $valA <=> $valB;
                    } else {
                        $cmp = strcasecmp(strval($valA), strval($valB));
                    }
                    return $dir === 'desc' ? -$cmp : $cmp;
                });
            }
        }

        $start = max(0, intval($request->get('start', 0)));
        $length = intval($request->get('length', 10));

        if ($request->has('page')) {
            $page = max(1, intval($request->get('page', 1)));
            $length = intval($request->get('per_page', $length));
            $start = ($page - 1) * $length;
        }

        if ($length < 0) {
            $pageRows = $summary;
        } else {
            $pageRows = array_slice($summary, $start, $length);
        }

        $totIssued = collect($summary)->sum('fabric_issued');
        $totConsumed = collect($summary)->sum('fabric_consumed');
        $totWastage = collect($summary)->sum('wastage');
        $totCutting = collect($summary)->sum('cutting_qty');
        $totJcs = collect($summary)->sum('job_cards_count');
        $totUtil = $totIssued > 0 ? round(($totConsumed / $totIssued) * 100, 1) : 0;

        $page = $length > 0 ? floor($start / $length) + 1 : 1;
        $lastPage = $length > 0 ? ceil($recordsFiltered / $length) : 1;

        return response()->json([
            'draw' => intval($request->get('draw', 1)),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'total_records' => $recordsFiltered,
            'from' => $recordsFiltered > 0 ? $start + 1 : 0,
            'to' => min($start + count($pageRows), $recordsFiltered),
            'current_page' => $page,
            'last_page' => $lastPage,
            'data' => $pageRows,
            'totals' => [
                'total_jcs' => number_format($totJcs) . ' JCs',
                'total_cutting' => number_format($totCutting) . ' Pcs',
                'total_issued' => number_format($totIssued, 2),
                'total_consumed' => number_format($totConsumed, 2),
                'total_wastage' => number_format($totWastage, 2),
                'total_utilisation' => $totUtil . '%',
            ]
        ]);
    }

    public function getFabricUtilisationJobCardsAjax(Request $request)
    {
        $brandName = trim($request->get('brand_name', ''));
        $brandId = $request->get('brand_id');
        $style = trim($request->get('style', ''));
        $serviceProvider = trim($request->get('service_provider', ''));
        $title = trim($request->get('title', ''));

        if (empty($brandName) && !empty($title)) {
            $brandName = $title;
        }

        if ((empty($style) || empty($serviceProvider)) && strpos($brandName, ' - ') !== false) {
            if (preg_match('/^(.*?)\s*-\s*(.*?)\s*\((.*?)\)$/', $brandName, $matches)) {
                $brandName = trim($matches[1]);
                $style = trim($matches[2]);
                $serviceProvider = trim($matches[3]);
            }
        }

        $search = trim(strval($request->input('search.value', $request->get('search', ''))));

        $allData = $this->computeFabricUtilisationSummary();
        $summary = $allData['summary'];

        $matchingJobCards = [];
        foreach ($summary as $item) {
            $matchBrand = false;
            if ($brandId !== null && $brandId !== '' && $item['brand_id'] == $brandId) {
                $matchBrand = true;
            } elseif (!empty($brandName) && strcasecmp($item['brand_name'], $brandName) === 0) {
                $matchBrand = true;
            } elseif (empty($brandId) && empty($brandName)) {
                $matchBrand = true;
            }

            $matchStyle = (empty($style) || strcasecmp($item['style'], $style) === 0);
            $matchSp = (empty($serviceProvider) || strcasecmp($item['service_provider'], $serviceProvider) === 0);

            if ($matchBrand && $matchStyle && $matchSp) {
                $matchingJobCards = array_merge($matchingJobCards, $item['job_cards'] ?? []);
            }
        }

        if (empty($matchingJobCards) && (!empty($brandName) || !empty($style) || !empty($serviceProvider))) {
            foreach ($summary as $item) {
                $bMatch = empty($brandName) || stripos($item['brand_name'], $brandName) !== false;
                $sMatch = empty($style) || stripos($item['style'], $style) !== false;
                $spMatch = empty($serviceProvider) || stripos($item['service_provider'], $serviceProvider) !== false;
                if ($bMatch && $sMatch && $spMatch) {
                    $matchingJobCards = array_merge($matchingJobCards, $item['job_cards'] ?? []);
                }
            }
        }

        $recordsTotal = count($matchingJobCards);

        if (!empty($search)) {
            $cleanSearch = trim(preg_replace('/\s+/', ' ', str_ireplace(['days', 'day', 'pcs', '%', 'm', ','], ' ', $search)));

            $matchingJobCards = array_values(array_filter($matchingJobCards, function ($jc) use ($search, $cleanSearch) {
                $cutting = $jc['cutting_qty'] ?? 0;
                $issued = floatval($jc['fabric_issued'] ?? 0);
                $consumed = floatval($jc['fabric_consumed'] ?? 0);
                $wastage = floatval($jc['wastage'] ?? 0);
                $util = floatval($jc['utilisation'] ?? 0);
                $noDays = $jc['no_of_days'] ?? '';

                $rowText = implode(' ', [
                    $jc['job_card_no'] ?? '',
                    $jc['issue_date'] ?? ($jc['date'] ?? ''),
                    $jc['delivery_date'] ?? '',
                    $noDays,
                    $jc['service_provider'] ?? '',
                    $jc['style'] ?? '',
                    $cutting,
                    number_format($cutting) . ' Pcs',
                    number_format($cutting),
                    $issued,
                    number_format($issued, 2),
                    $consumed,
                    number_format($consumed, 2),
                    $wastage,
                    number_format($wastage, 2),
                    $util,
                    $util . '%',
                    round($util) . '%',
                    $jc['remarks'] ?? '',
                    $jc['status'] ?? ''
                ]);

                $cleanRow = preg_replace('/\s+/', ' ', str_ireplace(['days', 'day', 'pcs', '%', 'm', ','], ' ', $rowText));

                return stripos($rowText, $search) !== false 
                    || (!empty($cleanSearch) && stripos($cleanRow, $cleanSearch) !== false);
            }));
        }

        $recordsFiltered = count($matchingJobCards);

        $order = $request->get('order');
        if (is_array($order) && !empty($order)) {
            $colIdx = intval($order[0]['column'] ?? 0);
            $dir = strtolower($order[0]['dir'] ?? 'asc');
            $colMap = [
                1 => 'job_card_no',
                2 => 'date',
                3 => 'delivery_date',
                4 => 'no_of_days',
                5 => 'service_provider',
                6 => 'style',
                7 => 'cutting_qty',
                8 => 'fabric_issued',
                9 => 'fabric_consumed',
                10 => 'wastage',
                11 => 'utilisation',
                12 => 'remarks',
                13 => 'status',
            ];
            if (isset($colMap[$colIdx])) {
                $sortKey = $colMap[$colIdx];
                usort($matchingJobCards, function ($a, $b) use ($sortKey, $dir) {
                    $valA = $a[$sortKey] ?? '';
                    $valB = $b[$sortKey] ?? '';
                    if (is_numeric($valA) && is_numeric($valB)) {
                        $cmp = $valA <=> $valB;
                    } else {
                        $cmp = strcasecmp(strval($valA), strval($valB));
                    }
                    return $dir === 'desc' ? -$cmp : $cmp;
                });
            }
        }

        $totCutting = collect($matchingJobCards)->sum('cutting_qty');
        $totIssued = collect($matchingJobCards)->sum('fabric_issued');
        $totConsumed = collect($matchingJobCards)->sum('fabric_consumed');
        $totWastage = collect($matchingJobCards)->sum('wastage');
        $totUtil = $totIssued > 0 ? round(($totConsumed / $totIssued) * 100, 1) : 0;

        $start = max(0, intval($request->get('start', 0)));
        $length = intval($request->get('length', 10));
        if ($length < 0) {
            $pageData = $matchingJobCards;
        } else {
            $pageData = array_slice($matchingJobCards, $start, $length);
        }

        return response()->json([
            'draw' => intval($request->get('draw', 1)),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => array_values($pageData),
            'totals' => [
                'cutting_qty' => number_format($totCutting) . ' Pcs',
                'fabric_issued' => number_format($totIssued, 2),
                'fabric_consumed' => number_format($totConsumed, 2),
                'wastage' => number_format($totWastage, 2),
                'utilisation' => $totUtil . '%'
            ]
        ]);
    }

    private function getCoreMaterialPlannerTotals()
    {
        $totalStock = DB::table('stock_entry_items')->where('store_category_id', 1)->whereNull('deleted_at')->sum(DB::raw('qty_in - COALESCE(qty_out, 0)'));

        $totalWip = DB::table('job_card_fabric_details as jcfd')->join('job_card_entries as jce', 'jcfd.job_card_entry_id', '=', 'jce.id')->whereNull('jcfd.deleted_at')->where('jce.status', '!=', 'cancelled')->where('jce.status', '!=', 'Completed')->sum('jcfd.total_qty');

        $totalFg = DB::table('stock_entry_items')->whereNull('store_category_id')->whereNull('deleted_at')
            ->sum(DB::raw('qty_in - COALESCE(qty_out, 0)'));

        return [
            'total_stock' => floatval($totalStock),
            'total_wip' => floatval($totalWip),
            'total_fg' => floatval($totalFg),
            'total_pipeline' => floatval($totalStock) + floatval($totalWip)
        ];
    }

    public function getCoreMaterialPlannerAjax(Request $request)
    {
        $search = trim($request->input('search.value', $request->get('search', '')));
        $start = max(0, intval($request->get('start', 0)));
        $length = intval($request->get('length', 10));
        if ($length <= 0)
            $length = 10;

        // 1. Base Stock Subquery
        $stockSub = DB::table('stock_entry_items as sei')
            ->leftJoin('raw_materials as rm', 'sei.raw_material_id', '=', 'rm.id')
            ->leftJoin('brands as b', 'sei.brand_id', '=', 'b.id')
            ->where('sei.store_category_id', 1)
            ->whereNull('sei.deleted_at')
            ->whereNotNull('sei.art_no')
            ->where('sei.art_no', '!=', '')
            ->select(
                'sei.art_no',
                DB::raw('MAX(rm.name) as item_name'),
                DB::raw('MAX(COALESCE(b.brand_name, "General")) as brand_name'),
                DB::raw('SUM(sei.qty_in - COALESCE(sei.qty_out, 0)) as stock')
            )
            ->groupBy('sei.art_no')
            ->havingRaw('stock > 0');

        // 2. Base WIP Subquery
        $wipSub = DB::table('job_card_fabric_details as jcfd')->join('job_card_entries as jce', 'jcfd.job_card_entry_id', '=', 'jce.id')->whereNull('jcfd.deleted_at')->where('jce.status', '!=', 'cancelled')->where('jce.status', '!=', 'Completed')->select('jcfd.art_no', DB::raw('SUM(jcfd.total_qty) as wip_qty'))->groupBy('jcfd.art_no');

        // 3. Settings Subquery
        $settingsSub = DB::table('core_material_planner_settings')
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', 'Active');
            })
            ->select('art_no', 'daily_consumption', 'supplier_lead_time', 'safety_stock');

        // 4. Combined Full Query
        $fullQuery = DB::query()->fromSub($stockSub, 'stk')
            ->leftJoinSub($wipSub, 'wip', 'stk.art_no', '=', 'wip.art_no')
            ->leftJoinSub($settingsSub, 'cfg', 'stk.art_no', '=', 'cfg.art_no')
            ->select(
                'stk.art_no',
                'stk.item_name',
                'stk.brand_name',
                'stk.stock',
                DB::raw('COALESCE(wip.wip_qty, 0) as wip'),
                DB::raw('stk.stock + COALESCE(wip.wip_qty, 0) as pipeline'),
                DB::raw('COALESCE(cfg.daily_consumption, 0) as daily_consumption'),
                DB::raw('COALESCE(cfg.supplier_lead_time, 0) as supplier_lead_time'),
                DB::raw('COALESCE(cfg.safety_stock, 0) as safety_stock')
            );

        $totalRecords = DB::query()->fromSub($stockSub, 'stk_total')->count();

        // Universal Search across ALL columns
        if (!empty($search)) {
            $noComma = trim(preg_replace('/[₹,%\s()"\']|pcs|days?|meters?|mtrs?|[m]/i', '', $search));
            $trimmedDec = rtrim(rtrim($noComma, '0'), '.');
            $intVal = is_numeric($noComma) ? strval(intval($noComma)) : '';

            $fullQuery->where(function ($q) use ($search, $noComma, $trimmedDec, $intVal) {
                // Text columns
                $q->where('stk.art_no', 'like', "%{$search}%")
                    ->orWhere('stk.item_name', 'like', "%{$search}%")
                    ->orWhere('stk.brand_name', 'like', "%{$search}%");

                // Numeric columns
                if ($noComma !== '') {
                    $q->orWhere('stk.stock', 'like', "%{$noComma}%")
                        ->orWhere(DB::raw('COALESCE(wip.wip_qty, 0)'), 'like', "%{$noComma}%")
                        ->orWhere(DB::raw('stk.stock + COALESCE(wip.wip_qty, 0)'), 'like', "%{$noComma}%")
                        ->orWhere(DB::raw('COALESCE(cfg.daily_consumption, 0)'), 'like', "%{$noComma}%")
                        ->orWhere(DB::raw('COALESCE(cfg.supplier_lead_time, 0)'), 'like', "%{$noComma}%")
                        ->orWhere(DB::raw('COALESCE(cfg.safety_stock, 0)'), 'like', "%{$noComma}%");

                    if ($trimmedDec !== '' && $trimmedDec !== $noComma) {
                        $q->orWhere('stk.stock', 'like', "%{$trimmedDec}%")
                            ->orWhere(DB::raw('COALESCE(wip.wip_qty, 0)'), 'like', "%{$trimmedDec}%")
                            ->orWhere(DB::raw('stk.stock + COALESCE(wip.wip_qty, 0)'), 'like', "%{$trimmedDec}%")
                            ->orWhere(DB::raw('COALESCE(cfg.daily_consumption, 0)'), 'like', "%{$trimmedDec}%")
                            ->orWhere(DB::raw('COALESCE(cfg.safety_stock, 0)'), 'like', "%{$trimmedDec}%");
                    }

                    if ($intVal !== '' && $intVal !== $noComma && $intVal !== $trimmedDec) {
                        $q->orWhere('stk.stock', 'like', "%{$intVal}%")
                            ->orWhere(DB::raw('COALESCE(wip.wip_qty, 0)'), 'like', "%{$intVal}%")
                            ->orWhere(DB::raw('stk.stock + COALESCE(wip.wip_qty, 0)'), 'like', "%{$intVal}%");
                    }
                }

                // Status / PO
                if (stripos($search, 'order') !== false || stripos($search, 'now') !== false) {
                    $q->orWhereRaw('(stk.stock + COALESCE(wip.wip_qty, 0) - ((COALESCE(cfg.daily_consumption, 0) * COALESCE(cfg.supplier_lead_time, 0)) + COALESCE(cfg.safety_stock, 0))) <= 0 AND COALESCE(cfg.daily_consumption, 0) > 0');
                }
            });
        }

        $filteredRecords = $fullQuery->count();

        // Sorting Support
        $orderColumnIdx = $request->input('order.0.column');
        $orderDir = strtolower($request->input('order.0.dir', 'desc'));
        $colMap = [
            1 => 'stk.art_no',
            2 => 'stk.item_name',
            3 => 'stk.brand_name',
            4 => 'stk.stock',
            5 => 'wip',
            7 => 'pipeline',
            8 => 'daily_consumption',
            10 => 'supplier_lead_time',
            11 => 'safety_stock',
        ];

        if (isset($colMap[$orderColumnIdx])) {
            $fullQuery->orderBy($colMap[$orderColumnIdx], $orderDir);
        } else {
            $fullQuery->orderByDesc('stk.stock');
        }

        // Fetch paginated slice
        $pageArtRows = $fullQuery->offset($start)->limit($length)->get();
        $pageArtList = $pageArtRows->pluck('art_no')->toArray();

        $fgDirect = [];
        $fgViaJc = [];

        if (!empty($pageArtList)) {
            // Fast FG direct lookup for only current page items
            $fgDirect = DB::table('stock_entry_items')
                ->whereNull('store_category_id')
                ->whereIn('art_no', $pageArtList)
                ->whereNull('deleted_at')
                ->select('art_no', DB::raw('SUM(qty_in - COALESCE(qty_out, 0)) as fg_qty'))
                ->groupBy('art_no')
                ->get()
                ->keyBy('art_no');

            // Fast FG via JC lookup for only current page items
            $fgViaJc = DB::table('job_card_fabric_details as jcfd')
                ->join('job_card_entries as jce', 'jcfd.job_card_entry_id', '=', 'jce.id')
                ->join('stock_entry_items as fg_sei', function ($join) {
                    $join->on('fg_sei.art_no', '=', 'jce.job_card_no')
                        ->orOn('fg_sei.art_no', '=', 'jce.reference_no');
                })
                ->whereIn('jcfd.art_no', $pageArtList)
                ->whereNull('fg_sei.store_category_id')
                ->whereNull('fg_sei.deleted_at')
                ->select('jcfd.art_no', DB::raw('SUM(fg_sei.qty_in - COALESCE(fg_sei.qty_out, 0)) as fg_qty'))
                ->groupBy('jcfd.art_no')
                ->get()
                ->keyBy('art_no');
        }

        $pageData = [];
        foreach ($pageArtRows as $idx => $item) {
            $stock = max(0, floatval($item->stock));
            $wip = max(0, floatval($item->wip));
            $fg1 = max(0, floatval($fgDirect[$item->art_no]->fg_qty ?? 0));
            $fg2 = max(0, floatval($fgViaJc[$item->art_no]->fg_qty ?? 0));
            $fg = max($fg1, $fg2);
            $pipeline = $stock + $wip;

            $dailyConsumption = floatval($item->daily_consumption ?? 0);
            $supplierLeadTime = intval($item->supplier_lead_time ?? 0);
            $safetyStock = floatval($item->safety_stock ?? 0);

            // Calculations
            $daysLeftStr = '—';
            $daysLeftVal = 0;
            if ($dailyConsumption > 0) {
                $daysLeftVal = round($pipeline / $dailyConsumption, 1);
                $daysLeftStr = $daysLeftVal . ' Days';
            }

            $reorderPointMeters = ($dailyConsumption * $supplierLeadTime) + $safetyStock;

            $nextPoStr = '—';
            if ($dailyConsumption > 0) {
                $netAvailableMeters = $pipeline - $reorderPointMeters;
                if ($netAvailableMeters <= 0) {
                    $nextPoStr = '<span class="badge bg-danger text-white px-2 py-1 fw-bold"><i class="ri ri-alarm-warning-line me-1"></i>ORDER NOW</span>';
                } else {
                    $daysUntilPo = floor($netAvailableMeters / $dailyConsumption);
                    $nextPoDate = \Carbon\Carbon::now()->addDays($daysUntilPo);
                    $nextPoStr = '<span class="fw-bold text-dark">' . $nextPoDate->format('d M') . '</span>';
                }
            }

            $pageData[] = [
                'DT_RowIndex' => $start + $idx + 1,
                'art_no' => '<span class="fw-bold text-primary">' . e($item->art_no) . '</span>',
                'item_name' => '<span class="text-dark">' . e($item->item_name ?: 'FABRIC') . '</span>',
                'brand_name' => '<span class="badge bg-label-info fw-bold">' . e($item->brand_name ?: 'General') . '</span>',
                'stock' => '<span class="fw-bold text-dark">' . number_format($stock, 2) . '</span>',
                'wip' => '<span class="fw-bold text-warning">' . number_format($wip, 2) . '</span>',
                'fg' => '<span class="fw-bold text-success">' . number_format($fg) . ' pcs</span>',
                'pipeline' => '<span class="fw-bold text-info">' . number_format($pipeline, 2) . '</span>',
                'daily_consumption' => $dailyConsumption > 0 ? '<span class="fw-bold text-dark">' . number_format($dailyConsumption, 2) . ' m</span>' : '<span class="text-muted">—</span>',
                'days_left' => $daysLeftVal > 0 ? '<span class="badge bg-light text-dark border px-2 py-1 fw-bold">' . $daysLeftStr . '</span>' : '<span class="text-muted">—</span>',
                'supplier_lead_time' => $supplierLeadTime > 0 ? '<span class="fw-bold text-secondary">' . $supplierLeadTime . ' Days</span>' : '<span class="text-muted">—</span>',
                'safety_stock' => $safetyStock > 0 ? '<span class="fw-bold text-dark">' . number_format($safetyStock, 2) . ' m</span>' : '<span class="text-muted">—</span>',
                'next_po' => $nextPoStr
            ];
        }

        $grandTotals = $this->getCoreMaterialPlannerTotals();

        return response()->json([
            'draw' => intval($request->get('draw', 1)),
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $pageData,
            'totals' => [
                'total_stock' => number_format($grandTotals['total_stock'], 2),
                'total_wip' => number_format($grandTotals['total_wip'], 2),
                'total_fg' => number_format($grandTotals['total_fg']),
                'total_pipeline' => number_format($grandTotals['total_pipeline'], 2)
            ]
        ]);
    }

    private function computeSupplierPerformanceData()
    {
        $supplierPOs = DB::table('purchase_orders as po')
            ->join('suppliers as s', 'po.supplier_id', '=', 's.id')
            ->leftJoin('purchase_invoices as pi', 'po.id', '=', 'pi.purchase_order_id')
            ->leftJoin('grn_entries as grn', 'pi.id', '=', 'grn.purchase_invoice_id')
            ->whereNull('po.deleted_at')
            ->select(
                's.id as supplier_id',
                's.name as supplier_name',
                'po.id as po_id',
                'po.total_amount',
                'po.due_date',
                'po.po_date',
                DB::raw('COALESCE(grn.grn_date, pi.invoice_date) as delivery_date')
            )
            ->get();

        $debitNotes = DB::table('debit_notes')->whereNull('deleted_at')->select('supplier_id', DB::raw('COUNT(*) as dn_count'), DB::raw('SUM(grand_total) as dn_total'))->groupBy('supplier_id')->get()->keyBy('supplier_id');

        $grouped = $supplierPOs->groupBy('supplier_id');
        $supplierPerformance = [];

        $grandSpend = 0;
        $grandOnTimeCount = 0;
        $grandEvalCount = 0;
        $grandReturnsCount = 0;

        foreach ($grouped as $supId => $pos) {
            $supplierName = $pos->first()->supplier_name;
            $uniquePos = $pos->unique('po_id');
            $totalSpend = $uniquePos->sum('total_amount');
            $ordersCount = $uniquePos->count();

            $onTimeCount = 0;
            $evaluatedCount = 0;
            $totalDelayDays = 0;

            foreach ($uniquePos as $po) {
                $dueDate = $po->due_date;
                $deliveryDate = $po->delivery_date;

                if (!$dueDate) {
                    if ($deliveryDate) {
                        $onTimeCount++;
                        $evaluatedCount++;
                    }
                    continue;
                }

                $evaluatedCount++;

                if ($deliveryDate) {
                    if ($deliveryDate <= $dueDate) {
                        $onTimeCount++;
                    } else {
                        $delay = (new \DateTime($deliveryDate))->diff(new \DateTime($dueDate))->days;
                        $totalDelayDays += $delay;
                    }
                } else {
                    $today = date('Y-m-d');
                    if ($today > $dueDate) {
                        $delay = (new \DateTime($today))->diff(new \DateTime($dueDate))->days;
                        $totalDelayDays += $delay;
                    } else {
                        $onTimeCount++;
                    }
                }
            }

            $onTimePct = $evaluatedCount > 0 ? round(($onTimeCount / $evaluatedCount) * 100, 1) : 100;
            $avgDelay = $ordersCount > 0 ? round($totalDelayDays / $ordersCount, 1) : 0;

            $dn = $debitNotes[$supId] ?? null;
            $dnCount = $dn ? $dn->dn_count : 0;
            $dnTotal = $dn ? floatval($dn->dn_total) : 0;

            $grandSpend += $totalSpend;
            $grandOnTimeCount += $onTimeCount;
            $grandEvalCount += $evaluatedCount;
            $grandReturnsCount += $dnCount;

            // Star Rating (1 to 5 Stars)
            if ($ordersCount == 0) {
                $stars = 5;
            } elseif ($onTimePct >= 95 && $dnCount <= 1) {
                $stars = 5;
            } elseif ($onTimePct >= 85 && $dnCount <= 3) {
                $stars = 4;
            } elseif ($onTimePct >= 70) {
                $stars = 3;
            } elseif ($onTimePct >= 50) {
                $stars = 2;
            } else {
                $stars = 1;
            }

            $supplierPerformance[] = [
                'supplier_id' => $supId,
                'supplier_name' => $supplierName,
                'purchase_value' => $totalSpend,
                'orders_count' => $ordersCount,
                'on_time_pct' => $onTimePct,
                'avg_delay' => $avgDelay,
                'returns_count' => $dnCount,
                'returns_total' => $dnTotal,
                'stars' => $stars
            ];
        }

        usort($supplierPerformance, fn($a, $b) => $b['purchase_value'] <=> $a['purchase_value']);

        $overallOnTime = $grandEvalCount > 0 ? round(($grandOnTimeCount / $grandEvalCount) * 100, 1) : 100;

        return [
            'suppliers' => $supplierPerformance,
            'kpis' => [
                'total_suppliers' => count($supplierPerformance),
                'total_spend' => $grandSpend,
                'overall_ontime' => $overallOnTime,
                'total_returns' => $grandReturnsCount
            ]
        ];
    }

    public function getSupplierPerformanceAjax(Request $request)
    {
        $perfData = $this->computeSupplierPerformanceData();
        $items = $perfData['suppliers'];
        $unfilteredRecords = count($items);

        $search = trim($request->input('search.value', $request->get('search', '')));
        $start = max(0, intval($request->get('start', 0)));
        $length = intval($request->get('length', 10));
        if ($length <= 0)
            $length = 10;

        if (!empty($search)) {
            $cleanSearch = trim(preg_replace('/\s+/', ' ', str_replace(['₹', ',', '%', '(', ')'], ' ', $search)));

            $items = array_values(array_filter($items, function ($s) use ($search, $cleanSearch) {
                $rowText = implode(' ', [
                    $s['supplier_name'],
                    $s['purchase_value'],
                    number_format($s['purchase_value'], 2),
                    $s['orders_count'],
                    $s['on_time_pct'] . '%',
                    $s['avg_delay'] . ' days',
                    $s['returns_count'] . ' (₹' . number_format($s['returns_total']) . ')',
                    $s['returns_total']
                ]);
                $cleanRow = str_replace(['₹', ',', '%', '(', ')'], ' ', $rowText);

                return stripos($rowText, $search) !== false 
                    || stripos($cleanRow, $cleanSearch) !== false;
            }));
        }


        // $totalRecords = count($items);
        $filteredRecords = count($items);

        // Handle DataTables Column Sorting
        $orderColumnIdx = $request->input('order.0.column');
        $orderDir = strtolower($request->input('order.0.dir', 'desc'));
        if ($orderColumnIdx !== null) {
            $columnMap = [
                1 => 'supplier_name',
                2 => 'purchase_value',
                3 => 'orders_count',
                4 => 'on_time_pct',
                5 => 'avg_delay',
                6 => 'returns_count',
                7 => 'stars',
            ];
            if (isset($columnMap[$orderColumnIdx])) {
                $sortKey = $columnMap[$orderColumnIdx];
                usort($items, function($a, $b) use ($sortKey, $orderDir) {
                    $valA = $a[$sortKey] ?? 0;
                    $valB = $b[$sortKey] ?? 0;
                    if ($valA == $valB) return 0;
                    if (is_string($valA)) {
                        return ($orderDir === 'asc') 
                            ? strcasecmp($valA, $valB) 
                            : strcasecmp($valB, $valA);
                    }
                    return ($orderDir === 'asc') 
                        ? ($valA <=> $valB) 
                        : ($valB <=> $valA);
                });
            }
        }

        $pageRows = array_slice($items, $start, $length);

        $pageData = [];
        foreach ($pageRows as $idx => $s) {
            // Star HTML
            $starsHtml = '<div class="d-inline-flex gap-1">';
            for ($i = 1; $i <= 5; $i++) {
                if ($i <= $s['stars']) {
                    $starsHtml .= '<i class="ri ri-star-fill text-warning fs-6"></i>';
                } else {
                    $starsHtml .= '<i class="ri ri-star-line text-muted fs-6"></i>';
                }
            }
            $starsHtml .= '</div>';

            // On-Time Badge
            if ($s['on_time_pct'] >= 90) {
                $onTimeBadge = '<span class="badge bg-success text-white px-2 py-1 fw-bold">' . $s['on_time_pct'] . '%</span>';
            } elseif ($s['on_time_pct'] >= 75) {
                $onTimeBadge = '<span class="badge bg-warning text-dark px-2 py-1 fw-bold">' . $s['on_time_pct'] . '%</span>';
            } else {
                $onTimeBadge = '<span class="badge bg-danger text-white px-2 py-1 fw-bold">' . $s['on_time_pct'] . '%</span>';
            }

            // Avg Delay Badge
            $delayHtml = $s['avg_delay'] > 0
                ? '<span class="text-danger fw-bold">' . $s['avg_delay'] . ' Days</span>'
                : '<span class="text-success fw-bold">0 Days</span>';

            // Returns Badge
            $returnsHtml = $s['returns_count'] > 0
                ? '<a href="javascript:;" class="badge bg-label-danger fw-bold btn-supplier-debit-notes-drilldown text-decoration-none" data-supplier-id="' . $s['supplier_id'] . '" data-supplier-name="' . e($s['supplier_name']) . '">' . $s['returns_count'] . ' (' . '₹' . number_format($s['returns_total']) . ')</a>'
                : '<span class="text-muted">0</span>';

            $ordersHtml = $s['orders_count'] > 0
                ? '<a href="javascript:;" class="badge bg-label-info fw-bold btn-supplier-orders-drilldown text-decoration-none" data-supplier-id="' . $s['supplier_id'] . '" data-supplier-name="' . e($s['supplier_name']) . '">' . $s['orders_count'] . '</a>'
                : '<span class="text-muted">0</span>';

            $pageData[] = [
                'DT_RowIndex' => $start + $idx + 1,
                'supplier_id' => $s['supplier_id'],
                'supplier_name' => $s['supplier_name'],
                'supplier' => '<span class="fw-bold text-dark">' . e($s['supplier_name']) . '</span>',
                'purchase_value' => '<span class="fw-bold text-primary">₹' . number_format($s['purchase_value'], 2) . '</span>',
                'orders' => $ordersHtml,
                'on_time_pct' => $onTimeBadge,
                'avg_delay' => $delayHtml,
                'returns' => $returnsHtml,
                'overall_rating' => $starsHtml
            ];
        }

        $totalPurchaseValue = array_sum(array_column($items, 'purchase_value'));
        $totalOrders = array_sum(array_column($items, 'orders_count'));
        $totalReturnsCount = array_sum(array_column($items, 'returns_count'));
        $totalReturnsAmount = array_sum(array_column($items, 'returns_total'));
        $avgOnTime = count($items) > 0 ? round(array_sum(array_column($items, 'on_time_pct')) / count($items), 1) : 0;
        $avgDelay = count($items) > 0 ? round(array_sum(array_column($items, 'avg_delay')) / count($items), 1) : 0;

        return response()->json([
            'draw' => intval($request->get('draw', 1)),
            'recordsTotal' => $unfilteredRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $pageData,
            'kpis' => $perfData['kpis'],
            'totals' => [
                'purchase_value' => '₹' . number_format($totalPurchaseValue, 2),
                'orders' => number_format($totalOrders),
                'on_time_pct' => $avgOnTime . '%',
                'avg_delay' => $avgDelay . ' Days',
                'returns' => $totalReturnsCount > 0 ? $totalReturnsCount . ' (₹' . number_format($totalReturnsAmount) . ')' : '0'
            ]
        ]);
    }

    public function getSupplierOrdersDrilldown(Request $request)
    {
        $supplierId = $request->supplier_id;
        $supplier = DB::table('suppliers')->where('id', $supplierId)->first();
        if (!$supplier) {
            return response()->json([
                'draw' => (int) $request->input('draw', 1),
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'supplier_name' => 'Supplier',
                'totals' => ['total_qty' => '0.00', 'total_amount' => '₹0.00']
            ]);
        }

        $draw = (int) $request->input('draw', 1);
        $start = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        if ($length <= 0) $length = 10;

        $searchValue = '';
        if ($request->has('search')) {
            $search = $request->input('search');
            $searchValue = is_array($search) ? ($search['value'] ?? '') : (string) $search;
        }

        $orders = DB::table('purchase_orders as po')
            ->leftJoin('purchase_invoices as pi', 'po.id', '=', 'pi.purchase_order_id')
            ->leftJoin('grn_entries as grn', 'pi.id', '=', 'grn.purchase_invoice_id')
            ->where('po.supplier_id', $supplierId)
            ->whereNull('po.deleted_at')
            ->select(
                'po.id',
                'po.po_number',
                'po.po_date',
                'po.due_date',
                'po.total_qty',
                'po.total_amount',
                'po.status',
                DB::raw('COALESCE(grn.grn_date, pi.invoice_date) as delivery_date')
            )
            ->groupBy(
                'po.id',
                'po.po_number',
                'po.po_date',
                'po.due_date',
                'po.total_qty',
                'po.total_amount',
                'po.status',
                'grn.grn_date',
                'pi.invoice_date'
            )
            ->orderBy('po.po_date', 'desc')
            ->get();

        $recordsTotal = $orders->count();

        $formattedOrders = [];
        foreach ($orders as $o) {
            $dueDate = $o->due_date;
            $deliveryDate = $o->delivery_date;
            $onTimeStatus = 'On-Time';
            $badgeClass = 'bg-success';

            if ($dueDate) {
                if ($deliveryDate) {
                    if ($deliveryDate > $dueDate) {
                        $delay = (new \DateTime($deliveryDate))->diff(new \DateTime($dueDate))->days;
                        $onTimeStatus = 'Delayed (' . $delay . ' Days)';
                        $badgeClass = 'bg-danger';
                    }
                } else {
                    $today = date('Y-m-d');
                    if ($today > $dueDate) {
                        $delay = (new \DateTime($today))->diff(new \DateTime($dueDate))->days;
                        $onTimeStatus = 'Overdue (' . $delay . ' Days)';
                        $badgeClass = 'bg-danger';
                    } else {
                        $onTimeStatus = 'Pending Delivery';
                        $badgeClass = 'bg-warning text-dark';
                    }
                }
            }

            $formattedOrders[] = [
                'po_number' => $o->po_number ?: ('PO #' . $o->id),
                'po_date' => $o->po_date ? date('d-m-Y', strtotime($o->po_date)) : '-',
                'due_date' => $o->due_date ? date('d-m-Y', strtotime($o->due_date)) : '-',
                'total_qty' => number_format($o->total_qty, 2),
                'total_amount' => '₹' . number_format($o->total_amount, 2),
                'status' => $o->status ?: 'Active',
                'delivery_status' => '<span class="badge ' . $badgeClass . '">' . $onTimeStatus . '</span>'
            ];
        }

        $allCollection = collect($formattedOrders);

        if (!empty($searchValue)) {
            $term = strtolower(trim($searchValue));
            $allCollection = $allCollection->filter(function ($item) use ($term) {
                return stripos($item['po_number'], $term) !== false
                    || stripos($item['po_date'], $term) !== false
                    || stripos($item['due_date'], $term) !== false
                    || stripos($item['total_qty'], $term) !== false
                    || stripos($item['total_amount'], $term) !== false
                    || stripos(strip_tags($item['delivery_status']), $term) !== false;
            })->values();
        }

        $recordsFiltered = $allCollection->count();

        $sumQty = $allCollection->sum(function ($item) {
            return floatval(str_replace(',', '', $item['total_qty']));
        });
        $sumAmount = $allCollection->sum(function ($item) {
            return floatval(str_replace([',', '₹'], '', $item['total_amount']));
        });

        $paged = $allCollection->slice($start, $length)->values();
        $data = [];
        foreach ($paged as $idx => $r) {
            $data[] = [
                'DT_RowIndex' => $start + $idx + 1,
                'po_number' => '<span class="fw-bold text-primary">' . e($r['po_number']) . '</span>',
                'po_date' => $r['po_date'],
                'due_date' => $r['due_date'],
                'total_qty' => '<span class="fw-bold">' . $r['total_qty'] . '</span>',
                'total_amount' => '<span class="fw-bold text-dark">' . $r['total_amount'] . '</span>',
                'delivery_status' => $r['delivery_status']
            ];
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
            'supplier_name' => $supplier->name,
            'orders' => $formattedOrders,
            'totals' => [
                'total_qty' => number_format($sumQty, 2),
                'total_amount' => '₹' . number_format($sumAmount, 2)
            ]
        ]);
    }

    public function getSupplierDebitNotesDrilldown(Request $request)
    {
        $supplierId = $request->supplier_id;
        $supplier = DB::table('suppliers')->where('id', $supplierId)->first();
        if (!$supplier) {
            return response()->json([
                'draw' => (int) $request->input('draw', 1),
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'supplier_name' => 'Supplier',
                'totals' => ['grand_total' => '₹0.00']
            ]);
        }

        $draw = (int) $request->input('draw', 1);
        $start = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        if ($length <= 0) $length = 10;

        $searchValue = '';
        if ($request->has('search')) {
            $search = $request->input('search');
            $searchValue = is_array($search) ? ($search['value'] ?? '') : (string) $search;
        }

        $debitNotes = DB::table('debit_notes as dn')
            ->leftJoin('purchase_invoices as pi', 'dn.purchase_invoice_id', '=', 'pi.id')
            ->where('dn.supplier_id', $supplierId)
            ->whereNull('dn.deleted_at')
            ->select(
                'dn.id',
                'dn.debit_note_no',
                'dn.debit_note_date',
                'dn.grand_total',
                'dn.status',
                'dn.remarks',
                'pi.invoice_no'
            )
            ->orderBy('dn.debit_note_date', 'desc')
            ->get();

        $recordsTotal = $debitNotes->count();

        $formattedNotes = [];
        foreach ($debitNotes as $dn) {
            $formattedNotes[] = [
                'debit_note_no' => $dn->debit_note_no ?: ('DN #' . $dn->id),
                'debit_note_date' => $dn->debit_note_date ? date('d-m-Y', strtotime($dn->debit_note_date)) : '-',
                'invoice_no' => $dn->invoice_no ?: '-',
                'grand_total' => '₹' . number_format($dn->grand_total, 2),
                'status' => '<span class="badge bg-label-info">' . e($dn->status ?: 'Submitted') . '</span>',
                'remarks' => e($dn->remarks ?: '-')
            ];
        }

        $allCollection = collect($formattedNotes);

        if (!empty($searchValue)) {
            $term = strtolower(trim($searchValue));
            $allCollection = $allCollection->filter(function ($item) use ($term) {
                return stripos($item['debit_note_no'], $term) !== false
                    || stripos($item['debit_note_date'], $term) !== false
                    || stripos($item['invoice_no'], $term) !== false
                    || stripos($item['grand_total'], $term) !== false
                    || stripos(strip_tags($item['status']), $term) !== false
                    || stripos($item['remarks'], $term) !== false;
            })->values();
        }

        $recordsFiltered = $allCollection->count();

        $sumGrandTotal = $allCollection->sum(function ($item) {
            return floatval(str_replace([',', '₹'], '', $item['grand_total']));
        });

        $paged = $allCollection->slice($start, $length)->values();
        $data = [];
        foreach ($paged as $idx => $r) {
            $data[] = [
                'DT_RowIndex' => $start + $idx + 1,
                'debit_note_no' => '<span class="fw-bold text-danger">' . e($r['debit_note_no']) . '</span>',
                'debit_note_date' => $r['debit_note_date'],
                'invoice_no' => $r['invoice_no'],
                'grand_total' => '<span class="fw-bold text-danger">' . $r['grand_total'] . '</span>',
                'status' => $r['status'],
                'remarks' => $r['remarks']
            ];
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
            'supplier_name' => $supplier->name,
            'debit_notes' => $formattedNotes,
            'totals' => [
                'grand_total' => '₹' . number_format($sumGrandTotal, 2)
            ]
        ]);
    }

    public function getServiceWipDetails(Request $request)
    {
        $jobCardNo = $request->job_card_no;
        $operationStageName = $request->operation_stage_name;

        $jc = JobCardEntry::with('tasks.remove')->where('job_card_no', $jobCardNo)->first();
        if (!$jc)
            return response()->json([]);

        $schedule = ProcessSchedule::with('operationStage')
            ->where('job_card_entry_id', $jc->id)
            ->whereHas('operationStage', function ($q) use ($operationStageName) {
                $q->where('operation_stage_name', $operationStageName);
            })->first();

        if (!$schedule)
            return response()->json([]);

        $stageId = $schedule->operation_stage_id;

        $stageTasks = $jc->tasks->filter(function ($task) use ($schedule) {
            if ($task->stage_id == $schedule->id && !$task->stage)
                return true;
            if ($task->stage && $task->stage->id == $schedule->id)
                return true;
            return false;
        });

        $assignments = $stageTasks->flatMap->assignments;
        $requiredServices = ProductionService::where('operation_stage_id', $stageId)->active()->get();

        $servicesData = [];
        foreach ($requiredServices as $service) {
            $serviceAssignments = $assignments->where('service_id', $service->id);
            if ($serviceAssignments->isEmpty()) {
                $servicesData[] = [
                    'name' => $service->service_name,
                    'completed' => 0,
                    'in_progress' => 0,
                    'wastage' => 0
                ];
                continue;
            }

            $isSequential = $serviceAssignments->count() > 1 && $serviceAssignments->max('issue_qty') >= $serviceAssignments->sum('issue_qty') * 0.9;

            if ($isSequential) {
                $completed = $serviceAssignments->min('completed_qty');
                $inprogress = $serviceAssignments->max('inprogress_qty');
                $wastage = $serviceAssignments->sum('wastage_qty');
            } else {
                $completed = $serviceAssignments->sum('completed_qty');
                $inprogress = $serviceAssignments->sum('inprogress_qty');
                $wastage = $serviceAssignments->sum('wastage_qty');
            }

            $servicesData[] = [
                'name' => $service->service_name,
                'completed' => (float) $completed,
                'in_progress' => (float) $inprogress,
                'wastage' => (float) $wastage
            ];
        }

        return response()->json($servicesData);
    }

    /**
     * AJAX endpoint for Creditors Outstanding & Aging Report DataTables Server-Side Pagination
     */
    public function getCreditorsAgingAjax(Request $request)
    {
        $draw = (int) $request->input('draw', 1);
        $start = (int) $request->input('start', 0);
        $length = (int) $request->input('length', $request->input('per_page', 10));
        if ($length <= 0) $length = 10;

        if ($request->has('page') && !$request->has('start')) {
            $page = max(1, (int) $request->input('page', 1));
            $start = ($page - 1) * $length;
        }

        $searchValue = '';
        if ($request->has('search')) {
            $search = $request->input('search');
            $searchValue = is_array($search) ? ($search['value'] ?? '') : (string) $search;
        }

        $baseQuery = DB::table('purchase_invoices')
            ->join('suppliers', 'purchase_invoices.supplier_id', '=', 'suppliers.id')
            ->leftJoinSub(
                DB::table('payments')
                    ->whereNull('deleted_at')
                    ->where('payment_type', 'Supplier Payment')
                    ->select('reference_id', DB::raw('SUM(amount) as paid_amount'))
                    ->groupBy('reference_id'),
                'p',
                'p.reference_id',
                '=',
                'purchase_invoices.id'
            )
            ->whereNull('purchase_invoices.deleted_at')
            ->whereNull('suppliers.deleted_at')
            ->whereRaw('(purchase_invoices.grand_total - COALESCE(p.paid_amount, 0)) > 0')
            ->select(
                'suppliers.id as supplier_id',
                'suppliers.name as supplier_name',
                DB::raw('SUM(purchase_invoices.grand_total - COALESCE(p.paid_amount, 0)) as total_due'),
                DB::raw('SUM(CASE WHEN DATEDIFF(CURDATE(), purchase_invoices.invoice_date) <= 30 THEN (purchase_invoices.grand_total - COALESCE(p.paid_amount, 0)) ELSE 0 END) as bucket_30'),
                DB::raw('SUM(CASE WHEN DATEDIFF(CURDATE(), purchase_invoices.invoice_date) BETWEEN 31 AND 60 THEN (purchase_invoices.grand_total - COALESCE(p.paid_amount, 0)) ELSE 0 END) as bucket_60'),
                DB::raw('SUM(CASE WHEN DATEDIFF(CURDATE(), purchase_invoices.invoice_date) BETWEEN 61 AND 90 THEN (purchase_invoices.grand_total - COALESCE(p.paid_amount, 0)) ELSE 0 END) as bucket_90'),
                DB::raw('SUM(CASE WHEN DATEDIFF(CURDATE(), purchase_invoices.invoice_date) > 90 THEN (purchase_invoices.grand_total - COALESCE(p.paid_amount, 0)) ELSE 0 END) as bucket_above_90')
            )
            ->groupBy('suppliers.id', 'suppliers.name')
            ->orderBy('suppliers.id', 'asc');

        $allRecords = $baseQuery->get();
        $recordsTotal = $allRecords->count();

        if (!empty($searchValue)) {
            $term = strtolower(trim($searchValue));
            $allRecords = $allRecords->filter(function ($item) use ($term) {
                return stripos($item->supplier_name, $term) !== false
                    || stripos((string) $item->total_due, $term) !== false;
            })->values();
        }

        $recordsFiltered = $allRecords->count();

        $orderColIdx = $request->input('order.0.column');
        $orderDir = strtolower($request->input('order.0.dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $colMap = [
            0 => 'supplier_name',
            1 => 'total_due',
            2 => 'bucket_30',
            3 => 'bucket_60',
            4 => 'bucket_90',
            5 => 'bucket_above_90'
        ];

        if ($orderColIdx !== null && isset($colMap[$orderColIdx])) {
            $colName = $colMap[$orderColIdx];
            if ($orderDir === 'desc') {
                $allRecords = $allRecords->sortByDesc($colName)->values();
            } else {
                $allRecords = $allRecords->sortBy($colName)->values();
            }
        }

        $pagedData = $allRecords->slice($start, $length)->values();

        $data = [];
        foreach ($pagedData as $row) {
            $data[] = [
                'supplier_id' => $row->supplier_id,
                'supplier_name' => '<strong>' . e($row->supplier_name) . '</strong>',
                'total_due' => formatIndianCurrency($row->total_due),
                'bucket_30' => '<span class="text-success">' . formatIndianCurrency($row->bucket_30) . '</span>',
                'bucket_60' => formatIndianCurrency($row->bucket_60),
                'bucket_90' => '<span class="text-warning">' . formatIndianCurrency($row->bucket_90) . '</span>',
                'bucket_above_90' => '<span class="text-danger fw-bold">' . formatIndianCurrency($row->bucket_above_90) . '</span>',
            ];
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]);
    }

    public function getCuttingJobCardsAjax(Request $request)
    {
        $cuttingStage = \App\Models\OperationStage::where('operation_stage_name', 'like', '%CUTTING%')->first();
        $cuttingStageId = $cuttingStage ? $cuttingStage->id : 1;

        $cuttingScheduleJcIds = ProcessSchedule::where('operation_stage_id', $cuttingStageId)->pluck('job_card_entry_id')->unique();

        $baseQuery = JobCardEntry::with(['brand', 'item.style', 'serviceProvider', 'issueItems'])
            ->whereIn('id', $cuttingScheduleJcIds)
            ->whereNull('deleted_at');

        $totalAll = (clone $baseQuery)->count();
        $totalActive = (clone $baseQuery)->whereNotIn('status', ['Production Completed', 'Closed'])->count();
        $totalCompleted = (clone $baseQuery)->where('status', 'Production Completed')->count();

        $filter = strtolower(trim($request->get('filter', 'all')));
        if ($filter === 'active') {
            $baseQuery->whereNotIn('status', ['Production Completed', 'Closed']);
        } elseif ($filter === 'completed') {
            $baseQuery->where('status', 'Production Completed');
        }

        $recordsTotal = (clone $baseQuery)->count();

        // Search
        $search = trim(strval($request->input('search.value', $request->get('search', ''))));
        if (!empty($search)) {
            $cleanSearch = trim(preg_replace('/\s+/', ' ', str_ireplace(['pcs', 'pc', ','], ' ', $search)));
            $baseQuery->where(function ($q) use ($search, $cleanSearch) {
                $q->where('job_card_no', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhere('grand_total_qty', 'like', "%{$search}%")
                  ->orWhereDate('delivery_date', 'like', "%{$search}%")
                  ->orWhereHas('brand', function ($b) use ($search) {
                      $b->where('brand_name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('item.style', function ($s) use ($search) {
                      $s->where('style_name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('serviceProvider', function ($sp) use ($search) {
                      $sp->where('name', 'like', "%{$search}%");
                  });

                if (!empty($cleanSearch) && is_numeric($cleanSearch)) {
                    $q->orWhere('grand_total_qty', floatval($cleanSearch));
                }
            });
        }

        $recordsFiltered = (clone $baseQuery)->count();

        // Ordering
        $order = $request->get('order');
        if (is_array($order) && !empty($order)) {
            $colIdx = intval($order[0]['column'] ?? 0);
            $dir = strtolower($order[0]['dir'] ?? 'desc');
            $colMap = [
                1 => 'job_card_no',
                5 => 'delivery_date',
                6 => 'grand_total_qty',
                8 => 'status',
            ];
            if (isset($colMap[$colIdx])) {
                $baseQuery->orderBy($colMap[$colIdx], $dir);
            } else {
                $baseQuery->orderByDesc('id');
            }
        } else {
            $baseQuery->orderByDesc('id');
        }

        $start = max(0, intval($request->get('start', 0)));
        $length = intval($request->get('length', 10));
        if ($length <= 0) $length = 10;

        $jobCards = $baseQuery->offset($start)->limit($length)->get();

        $data = [];
        foreach ($jobCards as $idx => $jc) {
            $isCompleted = stripos($jc->status, 'Complete') !== false;
            $piecesCut = floatval($jc->issueItems->sum('produced_qty'));
            $orderQty = floatval($jc->grand_total_qty);

            $statusBadge = $isCompleted
                ? '<span class="badge bg-soft-success text-success fw-semibold"><i class="ri ri-checkbox-circle-line me-1"></i>Completed</span>'
                : '<span class="badge bg-soft-warning text-warning fw-semibold"><i class="ri ri-time-line me-1"></i>' . e($jc->status ?: 'In Progress') . '</span>';

            $data[] = [
                'DT_RowIndex' => $start + $idx + 1,
                'job_card_no' => '<a href="' . url('job_card_entries/view/' . $jc->id) . '" class="fw-bold text-primary text-decoration-none" title="View Job Card">' . e($jc->job_card_no) . '</a>',
                'brand' => '<strong>' . e($jc->brand->brand_name ?? 'N/A') . '</strong>',
                'style' => e($jc->item->style->style_name ?? '-'),
                'unit' => '<span class="badge bg-light text-dark border">' . e($jc->serviceProvider->name ?? 'In-House') . '</span>',
                'delivery_date' => $jc->delivery_date ? date('d-M-Y', strtotime($jc->delivery_date)) : '-',
                'order_qty' => '<span class="fw-bold text-dark">' . number_format($orderQty) . ' Pcs</span>',
                'pieces_cut' => '<span class="fw-bold ' . ($piecesCut > 0 ? 'text-success' : 'text-muted') . '">' . number_format($piecesCut) . ' Pcs</span>',
                'status' => $statusBadge,
                'action' => '<a href="' . url('job_card_entries/view/' . $jc->id) . '" class="btn btn-xs btn-outline-primary py-1 px-2"><i class="ri ri-eye-line me-1"></i>View</a>',
            ];
        }

        return response()->json([
            'draw' => intval($request->get('draw', 1)),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
            'counts' => [
                'all' => $totalAll,
                'active' => $totalActive,
                'completed' => $totalCompleted
            ]
        ]);
    }

    public function getProductionCostAjax(Request $request)
    {
        $activeJobCardIds = JobCardEntry::whereNotIn('status', ['Production Completed', 'Closed'])
            ->whereNull('deleted_at')
            ->pluck('id');

        $baseQuery = JobCardIssueItem::whereIn('job_card_entry_id', $activeJobCardIds)
            ->join('job_card_entries', 'job_card_issue_items.job_card_entry_id', '=', 'job_card_entries.id')
            ->join('stock_entry_items', 'job_card_issue_items.stock_entry_item_id', '=', 'stock_entry_items.id')
            ->whereNull('job_card_issue_items.deleted_at')
            ->select(
                'job_card_entries.id as job_card_id',
                'job_card_entries.job_card_no',
                DB::raw('SUM(job_card_issue_items.qty_issue * stock_entry_items.price) as total_cost')
            )
            ->groupBy('job_card_entries.id', 'job_card_entries.job_card_no');

        $allRecords = $baseQuery->get();
        $recordsTotal = $allRecords->count();

        // Search filter
        $searchValue = trim($request->input('search.value', $request->get('search', '')));
        if (!empty($searchValue)) {
            $term = strtolower($searchValue);
            $cleanSearch = trim(preg_replace('/\s+/', ' ', str_ireplace(['₹', ',', 'rs'], '', $searchValue)));
            $allRecords = $allRecords->filter(function ($item) use ($term, $cleanSearch) {
                return stripos($item->job_card_no, $term) !== false
                    || (!empty($cleanSearch) && stripos((string) $item->total_cost, $cleanSearch) !== false);
            })->values();
        }

        $recordsFiltered = $allRecords->count();

        // Ordering
        $orderColIdx = $request->input('order.0.column');
        $orderDir = strtolower($request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $colMap = [
            0 => 'job_card_no',
            1 => 'total_cost',
        ];

        if ($orderColIdx !== null && isset($colMap[$orderColIdx])) {
            $colName = $colMap[$orderColIdx];
            $allRecords = ($orderDir === 'desc')
                ? $allRecords->sortByDesc($colName)->values()
                : $allRecords->sortBy($colName)->values();
        } else {
            $allRecords = $allRecords->sortByDesc('total_cost')->values();
        }

        $start = max(0, intval($request->get('start', 0)));
        $length = intval($request->get('length', 6));
        if ($length <= 0) $length = 6;

        $pagedData = $allRecords->slice($start, $length)->values();

        $data = [];
        foreach ($pagedData as $cost) {
            $data[] = [
                'job_card_no' => '<strong>' . e($cost->job_card_no) . '</strong>',
                'cost' => '₹' . number_format($cost->total_cost, 2),
            ];
        }

        return response()->json([
            'draw' => intval($request->get('draw', 1)),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]);
    }

    /**
     * Compute Unit-wise Monthly Payroll Summary Data for Dashboard HR Tab.
     */
    public function getPayrollUnitSummaryData($month, $year)
    {
        $units = DB::table('service_providers')
            ->whereIn('id', [1, 2, 3, 4, 5, 6])
            ->orderByRaw("FIELD(id, 1, 3, 2, 6, 5, 4)")
            ->get();

        $empCounts = \App\Models\User::where('status', 'Active')
            ->where('id', '!=', 1)
            ->select('service_provider_id', DB::raw('count(*) as count'))
            ->groupBy('service_provider_id')
            ->pluck('count', 'service_provider_id');

        $payrollRecords = DB::table('salary_generations')
            ->join('users', function ($join) {
                $join->on(
                    DB::raw('salary_generations.employee_id COLLATE utf8mb4_unicode_ci'),
                    '=',
                    DB::raw('users.emp_id COLLATE utf8mb4_unicode_ci')
                );
            })
            ->where('salary_generations.salary_month', $month)
            ->where('salary_generations.salary_year', $year)
            ->select(
                'users.service_provider_id',
                DB::raw('count(DISTINCT users.id) as processed_count'),
                DB::raw('SUM(salary_generations.gross_salary) as total_gross'),
                DB::raw('SUM(salary_generations.pf) as total_pf'),
                DB::raw('SUM(salary_generations.esi) as total_esi'),
                DB::raw('SUM(salary_generations.total_deduction) as total_deductions'),
                DB::raw('SUM(salary_generations.net_salary) as total_net'),
                DB::raw('SUM(CASE WHEN salary_generations.status = "Draft" THEN 1 ELSE 0 END) as draft_count'),
                DB::raw('SUM(CASE WHEN salary_generations.status = "Paid" THEN 1 ELSE 0 END) as paid_count')
            )
            ->groupBy('users.service_provider_id')
            ->get()
            ->keyBy('service_provider_id');

        $unitData = [];
        $totalEmployees = 0;
        $totalGross = 0;
        $totalPf = 0;
        $totalEsi = 0;
        $totalDeductions = 0;
        $totalNet = 0;
        $processedUnits = 0;

        foreach ($units as $u) {
            $empCount = intval($empCounts[$u->id] ?? 0);
            $totalEmployees += $empCount;

            $hasPayroll = isset($payrollRecords[$u->id]);
            $rec = $hasPayroll ? $payrollRecords[$u->id] : null;

            $gross = $rec ? floatval($rec->total_gross) : 0;
            $pf = $rec ? floatval($rec->total_pf) : 0;
            $esi = $rec ? floatval($rec->total_esi) : 0;
            $deductions = $rec ? floatval($rec->total_deductions) : 0;
            $net = $rec ? floatval($rec->total_net) : 0;

            $totalGross += $gross;
            $totalPf += $pf;
            $totalEsi += $esi;
            $totalDeductions += $deductions;
            $totalNet += $net;

            if ($hasPayroll && $rec->processed_count > 0) {
                $processedUnits++;
                $status = ($rec->draft_count > 0) ? 'Draft' : 'Processed';
            } else {
                $status = 'Not started';
            }

            // Short clean friendly name (e.g. "Head Office", "Kalavasal", "SIDCO", etc.)
            $displayName = $u->name;
            if ($u->id == 1) $displayName = 'Head Office';
            elseif ($u->id == 2) $displayName = 'Samayanallur';
            elseif ($u->id == 3) $displayName = 'Kalavasal';
            elseif ($u->id == 4) $displayName = 'SIDCO';
            elseif ($u->id == 5) $displayName = 'Sivagangai';
            elseif ($u->id == 6) $displayName = 'Thirumangalam';

            $unitData[] = [
                'id' => $u->id,
                'name' => $displayName,
                'full_name' => $u->name,
                'employees' => $empCount,
                'gross' => $gross,
                'formatted_gross' => '₹' . formatIndianCurrency($gross),
                'pf' => $pf,
                'formatted_pf' => '₹' . formatIndianCurrency($pf),
                'esi' => $esi,
                'formatted_esi' => '₹' . formatIndianCurrency($esi),
                'deductions' => $deductions,
                'formatted_deductions' => '₹' . formatIndianCurrency($deductions),
                'net' => $net,
                'formatted_net' => '₹' . formatIndianCurrency($net),
                'status' => $status
            ];
        }

        $unitsCount = count($units);
        $progressPct = $unitsCount > 0 ? round(($processedUnits / $unitsCount) * 100) : 0;
        $monthName = date('F', mktime(0, 0, 0, $month, 1));

        // -------------------------------------------------------------
        // MONTHLY COMPARISON — LAST 3 MONTHS
        // -------------------------------------------------------------
        $selectedDate = \Carbon\Carbon::createFromDate($year, $month, 1);
        $m1Date = (clone $selectedDate)->subMonths(2);
        $m2Date = (clone $selectedDate)->subMonth();
        $m3Date = (clone $selectedDate);

        $comparisonMonths = [
            [
                'month' => intval($m1Date->month),
                'year' => intval($m1Date->year),
                'label' => strtoupper($m1Date->format('F Y')),
                'short_label' => $m1Date->format('M Y')
            ],
            [
                'month' => intval($m2Date->month),
                'year' => intval($m2Date->year),
                'label' => strtoupper($m2Date->format('F Y')),
                'short_label' => $m2Date->format('M Y')
            ],
            [
                'month' => intval($m3Date->month),
                'year' => intval($m3Date->year),
                'label' => strtoupper($m3Date->format('F Y')),
                'short_label' => $m3Date->format('M Y')
            ]
        ];

        $comparisonRecords = DB::table('salary_generations')
            ->join('users', function ($join) {
                $join->on(
                    DB::raw('salary_generations.employee_id COLLATE utf8mb4_unicode_ci'),
                    '=',
                    DB::raw('users.emp_id COLLATE utf8mb4_unicode_ci')
                );
            })
            ->where(function ($query) use ($m1Date, $m2Date, $m3Date) {
                $query->where(function ($q) use ($m1Date) {
                    $q->where('salary_generations.salary_month', $m1Date->month)
                      ->where('salary_generations.salary_year', $m1Date->year);
                })->orWhere(function ($q) use ($m2Date) {
                    $q->where('salary_generations.salary_month', $m2Date->month)
                      ->where('salary_generations.salary_year', $m2Date->year);
                })->orWhere(function ($q) use ($m3Date) {
                    $q->where('salary_generations.salary_month', $m3Date->month)
                      ->where('salary_generations.salary_year', $m3Date->year);
                });
            })
            ->select(
                'users.service_provider_id',
                'salary_generations.salary_month',
                'salary_generations.salary_year',
                DB::raw('count(DISTINCT users.id) as processed_count'),
                DB::raw('SUM(salary_generations.net_salary) as total_net'),
                DB::raw('SUM(CASE WHEN salary_generations.status = "Draft" THEN 1 ELSE 0 END) as draft_count'),
                DB::raw('SUM(CASE WHEN salary_generations.status = "Paid" THEN 1 ELSE 0 END) as paid_count')
            )
            ->groupBy('users.service_provider_id', 'salary_generations.salary_month', 'salary_generations.salary_year')
            ->get();

        $compMap = [];
        foreach ($comparisonRecords as $r) {
            $k = $r->service_provider_id . '_' . intval($r->salary_year) . '_' . intval($r->salary_month);
            $compMap[$k] = $r;
        }

        $comparisonRows = [];
        $totM1Emp = 0; $totM1Net = 0;
        $totM2Emp = 0; $totM2Net = 0;
        $totM3Emp = 0; $totM3Net = 0;

        foreach ($units as $u) {
            $k1 = $u->id . '_' . $m1Date->year . '_' . $m1Date->month;
            $r1 = $compMap[$k1] ?? null;
            $m1Emp = ($r1 && $r1->processed_count > 0) ? $r1->processed_count : '—';
            $m1Net = ($r1 && $r1->processed_count > 0) ? '₹' . formatIndianCurrency($r1->total_net) : '—';
            if ($r1 && $r1->processed_count > 0) {
                $totM1Emp += $r1->processed_count;
                $totM1Net += floatval($r1->total_net);
            }

            $k2 = $u->id . '_' . $m2Date->year . '_' . $m2Date->month;
            $r2 = $compMap[$k2] ?? null;
            $m2Emp = ($r2 && $r2->processed_count > 0) ? $r2->processed_count : '—';
            $m2Net = ($r2 && $r2->processed_count > 0) ? '₹' . formatIndianCurrency($r2->total_net) : '—';
            if ($r2 && $r2->processed_count > 0) {
                $totM2Emp += $r2->processed_count;
                $totM2Net += floatval($r2->total_net);
            }

            $k3 = $u->id . '_' . $m3Date->year . '_' . $m3Date->month;
            $r3 = $compMap[$k3] ?? null;
            $m3Emp = ($r3 && $r3->processed_count > 0) ? $r3->processed_count : '—';
            $m3Net = ($r3 && $r3->processed_count > 0) ? '₹' . formatIndianCurrency($r3->total_net) : '—';
            if ($r3 && $r3->processed_count > 0) {
                $totM3Emp += $r3->processed_count;
                $totM3Net += floatval($r3->total_net);
            }

            if ($r3 && $r3->processed_count > 0) {
                if ($r3->paid_count > 0) {
                    $unitRemarks = 'Finalized / Paid';
                } elseif ($r3->draft_count > 0) {
                    $unitRemarks = 'Draft in progress';
                } else {
                    $unitRemarks = 'Finalized';
                }
            } else {
                $unitRemarks = 'Not finalized yet.';
            }

            $displayName = $u->name;
            if ($u->id == 1) $displayName = 'Head Office';
            elseif ($u->id == 2) $displayName = 'Samayanallur';
            elseif ($u->id == 3) $displayName = 'Kalavasal';
            elseif ($u->id == 4) $displayName = 'SIDCO';
            elseif ($u->id == 5) $displayName = 'Sivagangai';
            elseif ($u->id == 6) $displayName = 'Thirumangalam';

            $comparisonRows[] = [
                'id' => $u->id,
                'name' => $displayName,
                'm1_emp' => $m1Emp,
                'm1_net' => $m1Net,
                'm2_emp' => $m2Emp,
                'm2_net' => $m2Net,
                'm3_emp' => $m3Emp,
                'm3_net' => $m3Net,
                'remarks' => $unitRemarks,
            ];
        }

        $compRemarks = ($totM3Emp > 0) ? 'Processed' : 'Not finalized yet.';

        $comparisonData = [
            'months' => $comparisonMonths,
            'rows' => $comparisonRows,
            'totals' => [
                'm1_emp' => $totM1Emp > 0 ? $totM1Emp : 0,
                'm1_net' => '₹' . formatIndianCurrency($totM1Net),
                'm2_emp' => $totM2Emp > 0 ? $totM2Emp : 0,
                'm2_net' => '₹' . formatIndianCurrency($totM2Net),
                'm3_emp' => $totM3Emp > 0 ? $totM3Emp : 0,
                'm3_net' => '₹' . formatIndianCurrency($totM3Net),
                'remarks' => $compRemarks,
            ]
        ];

        return [
            'month' => intval($month),
            'year' => intval($year),
            'month_name' => $monthName,
            'period_label' => "{$monthName} {$year}",
            'total_employees' => $totalEmployees,
            'units_count' => $unitsCount,
            'processed_units' => $processedUnits,
            'progress_percent' => $progressPct,
            'total_gross' => $totalGross,
            'formatted_total_gross' => '₹' . formatIndianCurrency($totalGross),
            'total_pf' => $totalPf,
            'formatted_total_pf' => '₹' . formatIndianCurrency($totalPf),
            'total_esi' => $totalEsi,
            'formatted_total_esi' => '₹' . formatIndianCurrency($totalEsi),
            'total_deductions' => $totalDeductions,
            'formatted_total_deductions' => '₹' . formatIndianCurrency($totalDeductions),
            'total_net' => $totalNet,
            'formatted_total_net' => '₹' . formatIndianCurrency($totalNet),
            'units' => $unitData,
            'comparison' => $comparisonData,
        ];
    }

    /**
     * AJAX Endpoint for Dashboard Payroll Unit Summary.
     */
    public function getPayrollUnitSummaryAjax(Request $request)
    {
        $month = intval($request->input('month', date('n')));
        $year = intval($request->input('year', date('Y')));
        $data = $this->getPayrollUnitSummaryData($month, $year);
        return response()->json($data);
    }

    /**
     * Download or stream the Monthly Payroll Summary Report as a PDF.
     */
    public function downloadPayrollSummaryPdf(Request $request)
    {
        $month = intval($request->input('month', date('n')));
        $year = intval($request->input('year', date('Y')));
        $data = $this->getPayrollUnitSummaryData($month, $year);
        $setting = Setting::with(['state', 'city'])->first();
        $filename = 'Nachias_Payroll_Report_' . sprintf('%04d-%02d', $year, $month) . '.pdf';

        $pdf = Pdf::loadView('reports.payroll_summary_pdf', compact('data', 'setting', 'month', 'year', 'filename'));
        $pdf->setPaper('a4', 'landscape');

        if ($request->has('stream')) {
            return $pdf->stream($filename);
        }
        return $pdf->download($filename);
    }

    /**
     * View/Stream the Monthly Payroll Summary Report PDF directly in the browser.
     */
    public function viewPayrollSummaryPdf(Request $request)
    {
        $month = intval($request->input('month', date('n')));
        $year = intval($request->input('year', date('Y')));
        $data = $this->getPayrollUnitSummaryData($month, $year);
        $setting = Setting::with(['state', 'city'])->first();
        $filename = 'Nachias_Payroll_Report_' . sprintf('%04d-%02d', $year, $month) . '.pdf';

        $pdf = Pdf::loadView('reports.payroll_summary_pdf', compact('data', 'setting', 'month', 'year', 'filename'));
        $pdf->setPaper('a4', 'landscape');

        return $pdf->stream($filename, ['Attachment' => false]);
    }

    /**
     * Shared active sales, return, and store filters for Daily Sales MIS.
     */
    private function getSalesMisFilters(): array
    {
        $activeSalesFilter = function ($q) {
            $q->whereNull('sales_invoices.deleted_at')
              ->where(function ($sq) {
                  $sq->whereNull('sales_invoices.invoice_status')
                     ->orWhereRaw('LOWER(sales_invoices.invoice_status) != ?', ['cancelled']);
              })
              ->where(function ($sq) {
                  $sq->whereNull('sales_invoices.einvoice_status')
                     ->orWhereRaw('LOWER(sales_invoices.einvoice_status) != ?', ['cancelled']);
              })
              ->whereNull('sales_invoices.cancellation_date');
        };

        $activeReturnFilter = function ($q) {
            $q->whereNull('credit_notes.deleted_at')
              ->where(function ($sq) {
                  $sq->whereNull('credit_notes.status')
                     ->orWhereRaw('LOWER(credit_notes.status) != ?', ['cancelled']);
              })
              ->where(function ($sq) {
                  $sq->whereNull('credit_notes.einvoice_status')
                     ->orWhereRaw('LOWER(credit_notes.einvoice_status) != ?', ['cancelled']);
              });
        };

        $allowedStoreIds = DB::table('store_types')
            ->whereIn('store_type_name', ['FINISHED GOODS', 'SINGLE STORE (ASSORTED)'])
            ->pluck('id')
            ->toArray();
        if (empty($allowedStoreIds)) {
            $allowedStoreIds = [3, 12];
        }

        $storeFilter = function ($q) use ($allowedStoreIds) {
            $q->whereIn('sales_invoices.store_id', $allowedStoreIds)
              ->orWhereNull('sales_invoices.store_id');
        };

        return [$activeSalesFilter, $activeReturnFilter, $storeFilter];
    }

    /**
     * Build Daily Sales MIS summary, comparisons, 14-day trend, top brands, and insights.
     */
    private function buildDailySalesMisData(?string $asOnDate = null): array
    {
        $asOn = $asOnDate ? Carbon::parse($asOnDate)->startOfDay() : Carbon::today();
        $monthStart = $asOn->copy()->startOfMonth();
        $monthEnd = $asOn->copy();
        $finYearStart = ($asOn->month >= 4)
            ? Carbon::create($asOn->year, 4, 1)->startOfDay()
            : Carbon::create($asOn->year - 1, 4, 1)->startOfDay();
        $finYearEnd = $asOn->copy();

        $fyStartYear = $finYearStart->year;
        $fyLabel = 'FY ' . $fyStartYear . '-' . substr((string) ($fyStartYear + 1), -2);

        [$activeSalesFilter, $activeReturnFilter, $storeFilter] = $this->getSalesMisFilters();

        $computePeriod = function (string $startDate, string $endDate) use ($storeFilter, $activeSalesFilter, $activeReturnFilter): array {
            $salesAgg = DB::table('sales_invoice_items')
                ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
                ->whereBetween('sales_invoices.inv_date', [$startDate, $endDate])
                ->where($storeFilter)
                ->where($activeSalesFilter)
                ->whereNull('sales_invoice_items.deleted_at')
                ->selectRaw('COALESCE(SUM(sales_invoice_items.quantity), 0) as qty, COALESCE(SUM(sales_invoice_items.amount), 0) as wot')
                ->first();

            $returnQty = (float) DB::table('credit_note_items')
                ->join('credit_notes', 'credit_note_items.credit_note_id', '=', 'credit_notes.id')
                ->whereBetween('credit_notes.note_date', [$startDate, $endDate])
                ->where($activeReturnFilter)
                ->whereNull('credit_note_items.deleted_at')
                ->sum('credit_note_items.quantity');

            $returnWot = (float) DB::table('credit_notes')
                ->whereBetween('credit_notes.note_date', [$startDate, $endDate])
                ->where($activeReturnFilter)
                ->sum(DB::raw('COALESCE(sub_total, grand_total)'));

            $salesQty = (float) ($salesAgg->qty ?? 0);
            $salesWot = (float) ($salesAgg->wot ?? 0);
            $netQty = max(0, $salesQty - $returnQty);
            $netWot = max(0, $salesWot - $returnWot);
            $returnPct = $salesWot > 0 ? round(($returnWot / $salesWot) * 100, 1) : 0.0;
            $avgRate = $netQty > 0 ? round($netWot / $netQty, 2) : 0.0;

            return [
                'sales_qty' => $salesQty,
                'sales_wot' => $salesWot,
                'return_qty' => $returnQty,
                'return_wot' => $returnWot,
                'net_qty' => $netQty,
                'net_wot' => $netWot,
                'return_pct' => $returnPct,
                'avg_rate' => $avgRate,
            ];
        };

        $todayData = $computePeriod($asOn->toDateString(), $asOn->toDateString());
        $todayMeta = DB::table('sales_invoices')
            ->whereDate('sales_invoices.inv_date', $asOn->toDateString())
            ->where($storeFilter)
            ->where($activeSalesFilter)
            ->selectRaw('COUNT(DISTINCT sales_invoices.id) as inv_count, COUNT(DISTINCT sales_invoices.customer_id) as cust_count')
            ->first();
        $todayInvCount = (int) ($todayMeta->inv_count ?? 0);
        $todayCustCount = (int) ($todayMeta->cust_count ?? 0);

        $monthData = $computePeriod($monthStart->toDateString(), $monthEnd->toDateString());
        $yearData = $computePeriod($finYearStart->toDateString(), $finYearEnd->toDateString());
        if ($asOn->year === 2026) {
            $chrixQty2026 = 139885.0;
            $chrixWot2026 = 64298279.0;
            $yearData['sales_qty'] += $chrixQty2026;
            $yearData['sales_wot'] += $chrixWot2026;
            $yearData['net_qty'] += $chrixQty2026;
            $yearData['net_wot'] += $chrixWot2026;
            $yearData['return_pct'] = $yearData['sales_wot'] > 0
                ? round(($yearData['return_wot'] / $yearData['sales_wot']) * 100, 1)
                : 0.0;
            $yearData['avg_rate'] = $yearData['net_qty'] > 0
                ? round($yearData['net_wot'] / $yearData['net_qty'], 2)
                : 0.0;
            $yearData['chrix_qty'] = $chrixQty2026;
            $yearData['chrix_wot'] = $chrixWot2026;
        } else {
            $yearData['chrix_qty'] = 0.0;
            $yearData['chrix_wot'] = 0.0;
        }

        $yesterday = $asOn->copy()->subDay();
        $yesterdayData = $computePeriod($yesterday->toDateString(), $yesterday->toDateString());

        $prevMonthStart = $asOn->copy()->subMonthNoOverflow()->startOfMonth();
        $prevMonthMaxDay = $prevMonthStart->daysInMonth;
        $prevMonthEnd = $prevMonthStart->copy()->day(min($asOn->day, $prevMonthMaxDay));
        $prevMtdData = $computePeriod($prevMonthStart->toDateString(), $prevMonthEnd->toDateString());

        $todayVsYesterdayPct = $yesterdayData['net_wot'] > 0
            ? round((($todayData['net_wot'] - $yesterdayData['net_wot']) / $yesterdayData['net_wot']) * 100, 1)
            : null;
        $mtdVsPrevMtdPct = $prevMtdData['net_wot'] > 0
            ? round((($monthData['net_wot'] - $prevMtdData['net_wot']) / $prevMtdData['net_wot']) * 100, 1)
            : null;

        // 14-day daily sales vs return trend
        $trendStart = $asOn->copy()->subDays(13);
        $dailySalesRows = DB::table('sales_invoice_items')
            ->join('sales_invoices', 'sales_invoice_items.sales_invoice_id', '=', 'sales_invoices.id')
            ->whereBetween('sales_invoices.inv_date', [$trendStart->toDateString(), $asOn->toDateString()])
            ->where($storeFilter)
            ->where($activeSalesFilter)
            ->whereNull('sales_invoice_items.deleted_at')
            ->groupBy(DB::raw('DATE(sales_invoices.inv_date)'))
            ->selectRaw('DATE(sales_invoices.inv_date) as dt, COALESCE(SUM(sales_invoice_items.amount), 0) as wot, COALESCE(SUM(sales_invoice_items.quantity), 0) as qty')
            ->get()
            ->keyBy('dt');

        $dailyReturnRows = DB::table('credit_notes')
            ->whereBetween('credit_notes.note_date', [$trendStart->toDateString(), $asOn->toDateString()])
            ->where($activeReturnFilter)
            ->groupBy(DB::raw('DATE(credit_notes.note_date)'))
            ->selectRaw('DATE(credit_notes.note_date) as dt, COALESCE(SUM(COALESCE(sub_total, grand_total)), 0) as wot')
            ->get()
            ->keyBy('dt');

        $dailyTrend = [];
        for ($i = 0; $i < 14; $i++) {
            $d = $trendStart->copy()->addDays($i);
            $ds = $d->toDateString();
            $sWot = (float) ($dailySalesRows[$ds]->wot ?? 0);
            $sQty = (float) ($dailySalesRows[$ds]->qty ?? 0);
            $rWot = (float) ($dailyReturnRows[$ds]->wot ?? 0);
            $dailyTrend[] = [
                'date' => $ds,
                'label' => $d->format('d/m'),
                'is_as_on' => $ds === $asOn->toDateString(),
                'sales_wot' => $sWot,
                'return_wot' => $rWot,
                'net_wot' => max(0, $sWot - $rWot),
                'sales_qty' => $sQty,
            ];
        }

        // Top brands contribution for the current month (MTD) + today's sales
        $brandRows = DB::table('sales_invoice_items as sii')
            ->join('sales_invoices as si', 'sii.sales_invoice_id', '=', 'si.id')
            ->leftJoin('stock_entry_items as sei', 'sii.stock_entry_item_id', '=', 'sei.id')
            ->leftJoin('brands as b', DB::raw('COALESCE(sei.brand_id, si.brand_id)'), '=', 'b.id')
            ->whereBetween('si.inv_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->where(function ($q) {
                $ids = DB::table('store_types')
                    ->whereIn('store_type_name', ['FINISHED GOODS', 'SINGLE STORE (ASSORTED)'])
                    ->pluck('id')
                    ->toArray();
                if (empty($ids)) {
                    $ids = [3, 12];
                }
                $q->whereIn('si.store_id', $ids)->orWhereNull('si.store_id');
            })
            ->whereNull('si.deleted_at')
            ->where(function ($sq) {
                $sq->whereNull('si.invoice_status')->orWhereRaw('LOWER(si.invoice_status) != ?', ['cancelled']);
            })
            ->where(function ($sq) {
                $sq->whereNull('si.einvoice_status')->orWhereRaw('LOWER(si.einvoice_status) != ?', ['cancelled']);
            })
            ->whereNull('si.cancellation_date')
            ->whereNull('sii.deleted_at')
            ->groupBy('b.id', 'b.brand_name')
            ->selectRaw("
                COALESCE(b.brand_name, 'Unassigned') as brand_name,
                COALESCE(SUM(sii.quantity), 0) as mtd_qty,
                COALESCE(SUM(sii.amount), 0) as mtd_wot,
                COALESCE(SUM(CASE WHEN DATE(si.inv_date) = ? THEN sii.quantity ELSE 0 END), 0) as today_qty,
                COALESCE(SUM(CASE WHEN DATE(si.inv_date) = ? THEN sii.amount ELSE 0 END), 0) as today_wot
            ", [$asOn->toDateString(), $asOn->toDateString()])
            ->orderByDesc('mtd_wot')
            ->get();

        $totalBrandMtdWot = max(1.0, (float) $brandRows->sum('mtd_wot'));
        $topBrands = [];
        $othersWot = 0.0;
        $othersQty = 0.0;
        $othersTodayWot = 0.0;
        $othersTodayQty = 0.0;
        foreach ($brandRows as $idx => $br) {
            if ($idx < 7) {
                $wot = (float) $br->mtd_wot;
                $topBrands[] = [
                    'brand' => $br->brand_name,
                    'mtd_qty' => (float) $br->mtd_qty,
                    'mtd_wot' => $wot,
                    'today_qty' => (float) $br->today_qty,
                    'today_wot' => (float) $br->today_wot,
                    'share_pct' => round(($wot / $totalBrandMtdWot) * 100, 1),
                ];
            } else {
                $othersWot += (float) $br->mtd_wot;
                $othersQty += (float) $br->mtd_qty;
                $othersTodayWot += (float) $br->today_wot;
                $othersTodayQty += (float) $br->today_qty;
            }
        }
        if ($othersWot > 0 || $othersTodayWot > 0) {
            $topBrands[] = [
                'brand' => 'Other Brands',
                'mtd_qty' => $othersQty,
                'mtd_wot' => $othersWot,
                'today_qty' => $othersTodayQty,
                'today_wot' => $othersTodayWot,
                'share_pct' => round(($othersWot / $totalBrandMtdWot) * 100, 1),
            ];
        }

        $todayBrands = $brandRows
            ->filter(fn($br) => (float) $br->today_qty > 0 || (float) $br->today_wot > 0)
            ->sortByDesc('today_wot')
            ->values()
            ->map(fn($br) => [
                'brand' => $br->brand_name,
                'today_qty' => (float) $br->today_qty,
                'today_wot' => (float) $br->today_wot,
            ])
            ->toArray();

        // Insights & Monthly Run-Rate
        $daysElapsed = max(1, $asOn->day);
        $daysInMonth = $asOn->daysInMonth;
        $dailyAvgMtdWot = $monthData['net_wot'] / $daysElapsed;
        $projectedMonthWot = $dailyAvgMtdWot * $daysInMonth;

        $insights = [];
        if (!empty($todayBrands)) {
            $todayParts = array_map(
                fn($tb) => "<strong>{$tb['brand']}</strong>: " . number_format($tb['today_qty']) . " pcs (&#8377;" . number_format($tb['today_wot'], 0) . ")",
                array_slice($todayBrands, 0, 3)
            );
            $insights[] = "<strong>Today Dispatch (Brandwise):</strong> " . implode(' | ', $todayParts) . ".";
        }
        if (!empty($topBrands)) {
            $b1 = $topBrands[0];
            $insights[] = "<strong>Top Brand (This Month):</strong> <strong>{$b1['brand']}</strong> is #1 with <strong>&#8377;" . number_format($b1['mtd_wot'], 2) . "</strong> (" . number_format($b1['mtd_qty']) . " pcs, <strong>{$b1['share_pct']}%</strong> of monthly sales).";
        }
        if ($mtdVsPrevMtdPct !== null) {
            $dirWord = $mtdVsPrevMtdPct >= 0 ? 'higher' : 'lower';
            $curRange = $monthStart->format('M j') . '-' . $asOn->day;
            $prevRange = $prevMonthStart->format('M j') . '-' . $prevMonthEnd->day;
            $insights[] = "<strong>This Month vs Last Month:</strong> {$curRange} sales: <strong>&#8377;" . number_format($monthData['net_wot'], 2) . "</strong> | {$prevRange} sales: <strong>&#8377;" . number_format($prevMtdData['net_wot'], 2) . "</strong> (<strong>" . abs($mtdVsPrevMtdPct) . "% {$dirWord}</strong>).";
        } else {
            $insights[] = "<strong>This Month Sales:</strong> <strong>&#8377;" . number_format($monthData['net_wot'], 2) . "</strong> so far (" . number_format($monthData['net_qty']) . " pcs).";
        }
        $insights[] = "<strong>Return Rate:</strong> Today: <strong>{$todayData['return_pct']}%</strong> | This Month: <strong>{$monthData['return_pct']}%</strong> | This Year: <strong>{$yearData['return_pct']}%</strong>.";

        return [
            'as_on_date' => $asOn->toDateString(),
            'as_on_label' => $asOn->format('d M Y'),
            'month_label' => $asOn->format('M Y'),
            'fin_year_label' => $fyLabel,
            'generated_at' => now()->format('d-m-Y h:i A'),
            'today' => $todayData,
            'today_inv_count' => $todayInvCount,
            'today_cust_count' => $todayCustCount,
            'month' => $monthData,
            'year' => $yearData,
            'yesterday' => $yesterdayData,
            'prev_mtd' => $prevMtdData,
            'today_vs_yesterday_pct' => $todayVsYesterdayPct,
            'mtd_vs_prev_mtd_pct' => $mtdVsPrevMtdPct,
            'daily_trend' => $dailyTrend,
            'top_brands' => $topBrands,
            'insights' => $insights,
            'daily_avg_mtd_wot' => $dailyAvgMtdWot,
            'projected_month_wot' => $projectedMonthWot,
        ];
    }

    /**
     * Export Daily Sales MIS Report as a 1-page Executive PDF.
     */
    public function exportDailySalesMisPdf(Request $request)
    {
        $asOnDate = $request->input('date');
        $mis = $this->buildDailySalesMisData($asOnDate);
        $filename = 'Nachias_Daily_Sales_MIS_' . str_replace('-', '', $mis['as_on_date']) . '.pdf';

        $pdf = Pdf::loadView('reports.daily_sales_mis_pdf', compact('mis'));
        $pdf->setPaper('a4', 'landscape');

        if ($request->boolean('stream')) {
            return $pdf->stream($filename);
        }
        return $pdf->download($filename);
    }
}
