@extends('layouts.common')
@section('title', 'Warehouse Report - ' . env('WEBSITE_NAME'))
@section('content')
@php($selectedReportType = request('report_type', 'warehouse-summary'))
<div class="container-xxl section-padding">
    <!-- Header Section -->
    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h4 class="fw-bold mb-0 text-primary">Warehouse Report</h4>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ url('/') }}">Dashboard</a></li>
                    <li class="breadcrumb-item active">Reports</li>
                </ol>
            </nav>
        </div>
        <div class="d-flex gap-2">
            <button id="btn-excel" class="btn btn-outline-primary btn-sm rounded-pill"><i class="ri ri-file-excel-line me-1"></i> Excel</button>
            <button id="btn-pdf" class="btn btn-outline-danger btn-sm rounded-pill"><i class="ri ri-file-pdf-line me-1"></i> PDF</button>
            <button id="btn-print" class="btn btn-primary btn-sm rounded-pill px-3"><i class="ri ri-printer-line me-1"></i> Print</button>
        </div>
    </div>

    <!-- Global Filter Card -->
    <div class="card shadow-sm border-0 mb-4 premium-filter-card">
        <div class="card-body py-4">
            <form id="warehouseReportForm" class="row g-3 align-items-end" method="GET" action="{{ url('warehouse_reports') }}" onsubmit="return false;">
                <div class="col-12 col-md-4 col-xl-2">
                    <label class="form-label small fw-bold text-primary"><i class="ri ri-file-chart-line me-1"></i>Select Report Type</label>
                    <select class="form-select select2" id="report_type_select" name="report_type">
                        <option value="warehouse-summary" {{ $selectedReportType === 'warehouse-summary' ? 'selected' : '' }}>🏬 Warehouse Summary</option>
                        <option value="brand-sales" {{ $selectedReportType === 'brand-sales' ? 'selected' : '' }}>📊 Brandwise Sales</option>
                        <option value="brand-stock" {{ $selectedReportType === 'brand-stock' ? 'selected' : '' }}>📦 Brandwise Stock</option>
                        <option value="brandwise-finalized-stock" {{ $selectedReportType === 'brandwise-finalized-stock' ? 'selected' : '' }}>✅ Brandwise Finalized Stock</option>
                        <option value="assorted-stock" {{ $selectedReportType === 'assorted-stock' ? 'selected' : '' }}>🏷️ Assorted Stock</option>
                        <option value="order-dispatch" {{ $selectedReportType === 'order-dispatch' ? 'selected' : '' }}>🔄 Order vs Dispatch</option>
                        <option value="urgent-orders" {{ $selectedReportType === 'urgent-orders' ? 'selected' : '' }}>🔥 Urgent Orders</option>
                        <option value="dispatch" {{ $selectedReportType === 'dispatch' ? 'selected' : '' }}>🚚 Dispatch</option>
                        <option value="inward" {{ $selectedReportType === 'inward' ? 'selected' : '' }}>📥 Stock Inward</option>
                        <option value="order-processing-time" {{ $selectedReportType === 'order-processing-time' ? 'selected' : '' }}>⏱️ Order Processing</option>
                        <option value="stock-inward-sales" {{ $selectedReportType === 'stock-inward-sales' ? 'selected' : '' }}>📊 Stock Inward & Sales</option>
                        <option value="brandwise-completion" {{ $selectedReportType === 'brandwise-completion' ? 'selected' : '' }}>📈 Brandwise Completion</option>
                        <option value="job-card-tracking" {{ $selectedReportType === 'job-card-tracking' ? 'selected' : '' }}>📋 Job Card Tracking</option>
                    </select>
                </div>
                <div class="col-12 col-md-4 col-xl-3">
                    <label class="form-label small fw-bold text-muted">Date Range</label>
                    <input type="text" class="form-control report_date_range" id="warehouse_date_range" placeholder="DD-MM-YYYY to DD-MM-YYYY" value="{{ (request('from_date') && request('to_date')) ? (request('from_date') == request('to_date') ? request('from_date') : request('from_date') . ' to ' . request('to_date')) : (request('from_date') ?? '') }}">
                    <input type="hidden" class="start_date" name="from_date" value="{{ request('from_date') }}">
                    <input type="hidden" class="end_date" name="to_date" value="{{ request('to_date') }}">
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small fw-bold text-muted">Brand</label>
                    <select class="form-select select2" name="brand_id" data-placeholder="Select Brand">
                        <option value=""></option>
                        @foreach($brands as $brand)
                            <option value="{{ $brand->id }}" {{ request('brand_id') == $brand->id ? 'selected' : '' }}>{{ $brand->brand_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl-2" id="customer_filter_col" style="{{ in_array(request('report_type'), ['brand-stock', 'brandwise-stock', 'brandwise-finalized-stock', 'job-card-tracking']) ? 'display: none;' : '' }}">
                    <label class="form-label small fw-bold text-muted">Customer</label>
                    <select class="form-select select2" name="customer_id" id="customer_id_select" data-placeholder="Select Customer">
                        <option value=""></option>
                        @foreach($customers ?? [] as $customer)
                            <option value="{{ $customer->id }}" {{ request('customer_id') == $customer->id ? 'selected' : '' }}>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl-2" id="warehouse_filter_col" style="{{ in_array(request('report_type'), ['stock-inward-sales', 'inward', 'stock-inward', 'job-card-tracking', 'brandwise-finalized-stock']) ? '' : 'display: none;' }}">
                    <label class="form-label small fw-bold text-muted">Warehouse</label>
                    <select class="form-select select2" name="warehouse_id" id="filter_warehouse_id">
                        <option value="all" {{ (request('warehouse_id') == 'all' || empty(request('warehouse_id'))) ? 'selected' : '' }}>All</option>
                        @foreach($warehouses ?? [] as $wh)
                            <option value="{{ $wh->id }}" {{ request('warehouse_id') == $wh->id ? 'selected' : '' }}>{{ $wh->warehouse_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl-2" id="store_type_filter_col" style="{{ request('report_type') === 'stock-inward-sales' ? '' : 'display: none;' }}">
                    <label class="form-label small fw-bold text-muted">Store Type</label>
                    <select class="form-select select2" name="store_type_id" id="filter_store_type_id">
                        <option value="all" {{ (request('store_type_id') == 'all' || empty(request('store_type_id'))) ? 'selected' : '' }}>All Store Types</option>
                        @foreach($stores ?? [] as $st)
                            <option value="{{ $st->id }}" {{ request('store_type_id') == $st->id ? 'selected' : '' }}>{{ $st->store_type_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl-2" id="store_location_filter_col" style="{{ in_array(request('report_type'), ['stock-inward-sales', 'brandwise-finalized-stock']) ? '' : 'display: none;' }}">
                    <label class="form-label small fw-bold text-muted">Store Location</label>
                    <select class="form-select select2" name="store_id" id="filter_store_location_id" data-placeholder="All Store Locations">
                        <option value="" {{ empty(request('store_id')) ? 'selected' : '' }}>All Store Locations</option>
                        @foreach($storeLocations ?? [] as $loc)
                            <option value="{{ $loc->id }}" {{ request('store_id') == $loc->id ? 'selected' : '' }}>{{ $loc->store_location }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl-2" id="aging_filter_col" style="{{ in_array(request('report_type'), ['brand-stock', 'brandwise-stock']) ? '' : 'display: none;' }}">
                    <label class="form-label small fw-bold text-muted">Stock Aging</label>
                    <select class="form-select select2" name="aging_filter" id="aging_filter" data-placeholder="Select Stock Aging">
                        <option value="">All Stock</option>
                        <option value="0-30" {{ request('aging_filter') == '0-30' ? 'selected' : '' }}>0 - 30 Days (Fresh)</option>
                        <option value="31-60" {{ request('aging_filter') == '31-60' ? 'selected' : '' }}>31 - 60 Days</option>
                        <option value="61-90" {{ request('aging_filter') == '61-90' ? 'selected' : '' }}>61 - 90 Days</option>
                        <option value="91+" {{ request('aging_filter') == '91+' ? 'selected' : '' }}>91+ Days (Old / Aged)</option>
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl-2" id="order_status_filter_col" style="{{ in_array(request('report_type'), ['order-processing-time', 'order-dispatch', 'order-vs-dispatch']) ? '' : 'display: none;' }}">
                    <label class="form-label small fw-bold text-muted">Status</label>
                    <select class="form-select select2" name="order_status" id="order_status_filter" data-placeholder="Select Status">
                        <option value="">All Status</option>
                        <option value="pending" {{ request('order_status') == 'pending' ? 'selected' : '' }}>Pending</option>
                        <option value="partially_delivery" {{ (request('order_status') == 'partially_delivery' || request('order_status') == 'partial') ? 'selected' : '' }}>Partially Delivery</option>
                        <option value="dispatched" {{ (request('order_status') == 'dispatched' || request('order_status') == 'completed') ? 'selected' : '' }}>Dispatched</option>
                        <option value="cancelled" {{ request('order_status') == 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl-2" id="unit_filter_col" style="{{ request('report_type') == 'job-card-tracking' ? '' : 'display: none;' }}">
                    <label class="form-label small fw-bold text-muted">Unit (Plant)</label>
                    <select class="form-select select2" name="unit_id" id="filter_unit_id" data-placeholder="Select Unit">
                        <option value="">All Units</option>
                        @foreach($serviceProviders ?? [] as $sp)
                            <option value="{{ $sp->id }}" {{ request('unit_id') == $sp->id ? 'selected' : '' }}>{{ $sp->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl-2" id="tracking_status_filter_col" style="{{ request('report_type') == 'job-card-tracking' ? '' : 'display: none;' }}">
                    <label class="form-label small fw-bold text-muted">Tracking Status</label>
                    <select class="form-select select2" name="tracking_status" id="filter_tracking_status" data-placeholder="All Status">
                        <option value="">All Status</option>
                        <option value="fully_received" {{ request('tracking_status') == 'fully_received' ? 'selected' : '' }}>Fully Received</option>
                        <option value="partially_received" {{ request('tracking_status') == 'partially_received' ? 'selected' : '' }}>Partially Received</option>
                        <option value="pending" {{ request('tracking_status') == 'pending' ? 'selected' : '' }}>Pending</option>
                    </select>
                </div>
                <div class="col-12 col-md-1 col-xl-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary w-100 rounded-pill p-2">
                        <i class="ri ri-search-line me-1"></i>
                    </button>
                    <button type="button" id="btn-reset-report" class="btn btn-light rounded-pill border p-2">
                        <i class="ri ri-refresh-line"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Content Card -->
    <div class="card shadow-sm border-0 premium-content-card">
        <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
            <h5 class="mb-0 fw-bold text-primary" id="active_report_title">
                🏬 Warehouse Summary Report
            </h5>
            <div class="d-flex align-items-center gap-2">
                <div id="top_warehouse_wrapper">
                    <select id="top_warehouse_select" class="form-select form-select-sm border-primary text-primary fw-bold" style="width: 240px;">
                        <option value="all" {{ (request('warehouse_id') == 'all' || !request('warehouse_id')) ? 'selected' : '' }}>All Warehouses</option>
                        @foreach($warehouses ?? [] as $wh)
                            <option value="{{ $wh->id }}" {{ request('warehouse_id') == $wh->id ? 'selected' : '' }}>{{ $wh->warehouse_name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <div class="card-body py-4">
            <style>
                .card-datatable, div.dataTables_wrapper {
                    position: relative !important;
                    min-height: 200px !important;
                }
            </style>
            <div class="tab-content">
                <!-- 0. Warehouse Summary Report -->
                <div class="tab-pane fade {{ $selectedReportType === 'warehouse-summary' ? 'show active' : '' }}" id="warehouse-summary" role="tabpanel">
                    @include('reports.warehouse_report.warehouse_summary', ['reportData' => [], 'totals' => []])
                </div>

                <!-- 1. Brandwise Sales Report -->
                <div class="tab-pane fade" id="brand-sales" role="tabpanel">
                    @include('reports.warehouse_report.brandwise_sales')
                </div>

                <!-- 2. Brandwise Stock Report (Setwise only) -->
                <div class="tab-pane fade" id="brand-stock" role="tabpanel">
                    @include('reports.warehouse_report.brandwise_stock')
                </div>

                <!-- 2b. Brandwise Finalized Stock Report (Stock Taking) -->
                <div class="tab-pane fade" id="brandwise-finalized-stock" role="tabpanel">
                    @include('reports.warehouse_report.brandwise_finalized_stock')
                </div>

                <!-- 3. Assorted Stock Report (Single Store) -->
                <div class="tab-pane fade" id="assorted-stock" role="tabpanel">
                    @include('reports.warehouse_report.assorted_stock')
                </div>

                <!-- 4. Order (vs) Dispatch Report -->
                <div class="tab-pane fade" id="order-dispatch" role="tabpanel">
                    @include('reports.warehouse_report.order_vs_dispatch')
                </div>

                <!-- Urgent Orders Monitor -->
                <div class="tab-pane fade" id="urgent-orders" role="tabpanel">
                    @include('reports.warehouse_report.urgent_orders')
                </div>

                <!-- 5. Sales Return Report -->
                <div class="tab-pane fade" id="sales-return" role="tabpanel">
                    @include('reports.warehouse_report.sales_return')
                </div>

                <!-- 6. White & Dhoti Itemwise Sales Report -->
                <div class="tab-pane fade" id="white-dhoti" role="tabpanel">
                    @include('reports.warehouse_report.white_dhoti')
                </div>

                <!-- 7. Dispatch Report -->
                <div class="tab-pane fade" id="dispatch" role="tabpanel">
                    @include('reports.warehouse_report.dispatch_report')
                </div>

                <!-- 8. Stock Inward Report -->
                <div class="tab-pane fade" id="inward" role="tabpanel">
                    @include('reports.warehouse_report.stock_inward')
                </div>

                <!-- 13. Order Processing Report -->
                <div class="tab-pane fade" id="order-processing-time" role="tabpanel">
                    @include('reports.warehouse_report.order_processing_time')
                </div>

                <!-- Stock Inward & Sales Report -->
                <div class="tab-pane fade {{ $selectedReportType === 'stock-inward-sales' ? 'show active' : '' }}" id="stock-inward-sales" role="tabpanel">
                    @include('reports.warehouse_report.stock_inward_sales')
                </div>

                <!-- Brandwise Completion Report -->
                <div class="tab-pane fade" id="brandwise-completion" role="tabpanel">
                    @include('reports.warehouse_report.brandwise_completion')
                </div>

                <!-- 10. Priority Stock Report (Above 90 Days) -->
                <div class="tab-pane fade" id="priority" role="tabpanel">
                    @include('reports.warehouse_report.priority_stock')
                </div>

                <!-- 11. Damage Sales Report -->
                <div class="tab-pane fade" id="damage" role="tabpanel">
                    @include('reports.warehouse_report.damage_sales_split')
                </div>

                <!-- 12. Job Card Tracking Report -->
                <div class="tab-pane fade" id="job-card-tracking" role="tabpanel">
                    @include('reports.warehouse_report.job_card_tracking')
                </div>
            </div>
        </div>
    </div>  
</div>

<style>

    .premium-filter-card {
        border-radius: 12px;
        background: #fff;
    }

    .premium-content-card {
        border-radius: 12px;
        overflow: hidden;
    }

    .premium-nav-tabs {
        border: none;
        background: #f8fafc;
    }

    .premium-nav-tabs .nav-link {
        border: none;
        border-bottom: 3px solid transparent;
        padding: 1.25rem 0.5rem;
        color: #64748b;
        font-weight: 600;
        font-size: 0.82rem;
        border-radius: 0;
        transition: all 0.3s ease;
    }

    .premium-nav-tabs .nav-link:hover {
        background: #f1f5f9;
        color: #1e293b;
    }

    .premium-nav-tabs .nav-link.active {
        color: var(--bs-primary);
        background: #fff;
        border-bottom-color: var(--bs-primary);
    }

    .table thead th {
        border-top: none;
        border-bottom: 2px solid #e2e8f0;
        text-transform: uppercase;
        font-size: 0.72rem;
        letter-spacing: 0.05em;
        font-weight: 700;
        color: #475569;
        padding: 1.2rem 0.75rem;
    }

    .table tbody td {
        padding: 1.1rem 0.75rem;
        vertical-align: middle;
        font-size: 0.88rem;
        border-bottom: 1px solid #f1f5f9;
    }

    .badge.bg-label-success { background: #dcfce7; color: #166534; }
    .badge.bg-label-warning { background: #fef9c3; color: #854d0e; }
    .badge.bg-label-danger { background: #fee2e2; color: #991b1b; }
    .badge.bg-label-info { background: #e0f2fe; color: #0369a1; }

    /* Processing Indicator Styling (3 Blue Dots Card) */
    div.dataTables_processing {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        z-index: 1050;
        background: rgba(255, 255, 255, 0.95);
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.12);
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 12px 24px;
        min-width: 200px;
    }

</style>
@endsection

@section('scripts')
<script>
var commonExportFormat = {
    body: function (data, row, column, node) {
        if (node) {
            var exportAttr = $(node).attr('data-export') || $(node).find('[data-export]').attr('data-export');
            if (exportAttr !== undefined && exportAttr !== '') {
                return exportAttr;
            }
        }
        if (typeof data === 'string') {
            var temp = $('<div>').html(data);
            var exportAttrInside = temp.find('[data-export]').attr('data-export');
            if (exportAttrInside !== undefined && exportAttrInside !== '') {
                return exportAttrInside;
            }
            temp.find('.no-export, .d-none, button, i, script').remove();

            var badges = temp.find('.badge, a');
            if (badges.length > 1) {
                var items = [];
                badges.each(function() {
                    var t = $(this).text().trim();
                    if (t) items.push(t);
                });
                return items.join(', ');
            }

            var blockDivs = temp.find('div').filter(function() {
                return $(this).find('div').length === 0;
            });
            if (blockDivs.length > 1) {
                var lines = [];
                blockDivs.each(function() {
                    var t = $(this).text().trim();
                    if (t) lines.push(t);
                });
                if (lines.length) {
                    return lines.join('\n');
                }
            }

            return temp.text().trim();
        }
        return data;
    },
    footer: function (data, row, column, node) {
        var exportVal = node ? $(node).attr('data-export') : undefined;
        if (exportVal !== undefined) {
            return exportVal.indexOf('%') !== -1 ? '\u200B' + exportVal : exportVal;
        }
        if (typeof data === 'string') {
            var temp = $('<div>').html(data);
            temp.find('.no-export, .d-none, button, i, script').remove();
            var txt = temp.text().trim();
            return txt.indexOf('%') !== -1 ? '\u200B' + txt : txt;
        }
        return data;
    }
};

$.extend(true, $.fn.dataTable.defaults, {
    processing: true,
    buttons: [
        {
            extend: 'excel',
            className: 'buttons-excel d-none',
            footer: true,
            title: function () {
                var title = $('#active_report_title').text().trim() || 'Warehouse Report';
                var $breadcrumbEl = $('#warehouseSummaryBreadcrumbText span.text-primary');
                if ($breadcrumbEl.length && $('#warehouseSummaryBreadcrumbs').is(':visible')) {
                    title += ' - ' + $breadcrumbEl.text().trim();
                }
                return title.replace(/[^\w\s\-_]/gi, '').trim();
            },
            exportOptions: {
                columns: ':not(.no-export)',
                format: commonExportFormat
            },
            customize: function (xlsx) {
                var sheet   = xlsx.xl.worksheets['sheet1.xml'];
                var styles  = xlsx.xl['styles.xml'];
                var ZWS     = '\u200B'; 

                var pctFmtIds = [9, 10]; 
                $('numFmt', styles).each(function () {
                    var code = $(this).attr('formatCode') || '';
                    if (code.indexOf('%') !== -1) {
                        pctFmtIds.push(parseInt($(this).attr('numFmtId'), 10));
                    }
                });

                var xfs = [];
                $('cellXfs xf', styles).each(function () {
                    xfs.push(parseInt($(this).attr('numFmtId') || 0, 10));
                });

                $('row c', sheet).each(function () {
                    var s     = parseInt($(this).attr('s') || 0, 10);
                    var fmtId = xfs[s] || 0;

                    if (pctFmtIds.indexOf(fmtId) !== -1) {
                        var raw = parseFloat($('v', this).text());
                        if (!isNaN(raw)) {
                            var pctStr = parseFloat((raw * 100).toFixed(2)) + '%';
                            $(this).attr('t', 'str').removeAttr('s');
                            $(this).find('v').remove();
                            $(this).append('<v>' + pctStr + '</v>');
                        }
                    } else if ($(this).attr('t') === 'str') {
                        var vEl = $(this).find('v');
                        if (vEl.length && vEl.text().charAt(0) === ZWS) {
                            vEl.text(vEl.text().substring(1));
                        }
                    }
                });
            }
        },
        {
            extend: 'pdf',
            className: 'buttons-pdf d-none',
            footer: true,
            title: function () {
                var title = $('#active_report_title').text().trim() || 'Warehouse Report';
                var $breadcrumbEl = $('#warehouseSummaryBreadcrumbText span.text-primary');
                if ($breadcrumbEl.length && $('#warehouseSummaryBreadcrumbs').is(':visible')) {
                    title += ' - ' + $breadcrumbEl.text().trim();
                }
                return title.replace(/[^\w\s\-_]/gi, '').trim();
            },
            orientation: 'landscape',
            pageSize: 'A4',
            exportOptions: {
                columns: ':not(.no-export)',
                format: commonExportFormat
            }
        },
        {
            extend: 'print',
            className: 'buttons-print d-none',
            footer: true,
            title: function () {
                var title = $('#active_report_title').text().trim() || 'Warehouse Report';
                var $breadcrumbEl = $('#warehouseSummaryBreadcrumbText span.text-primary');
                if ($breadcrumbEl.length && $('#warehouseSummaryBreadcrumbs').is(':visible')) {
                    title += ' - ' + $breadcrumbEl.text().trim();
                }
                return title.replace(/[^\w\s\-_]/gi, '').trim();
            },
            exportOptions: {
                columns: ':not(.no-export)',
                format: commonExportFormat
            },
            customize: function (win) {
                var style = win.document.createElement('style');
                style.innerHTML = ''
                    + '@page { size: landscape; margin: 8mm; }'
                    + 'html, body { height: auto !important; min-height: 0 !important; overflow: visible !important; background: #fff !important; color: #000 !important; margin: 0 !important; padding: 6px !important; }'
                    + 'h1 { font-size: 16px !important; margin: 0 0 8px 0 !important; }'
                    + 'table { width: 100% !important; border-collapse: collapse !important; font-size: 9px !important; table-layout: auto !important; }'
                    + 'th, td { border: 1px solid #cbd5e1 !important; padding: 4px 5px !important; vertical-align: top !important; color: #000 !important; background: transparent !important; }'
                    + 'thead th { background: #e2e8f0 !important; font-weight: 700 !important; text-align: center !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }'
                    + 'tfoot th, tfoot td { background: #f1f5f9 !important; font-weight: 700 !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }'
                    + '.style-split-item { display: block !important; font-size: 7.5px !important; line-height: 1.25 !important; color: #475569 !important; white-space: nowrap !important; }'
                    + 'a { color: #000 !important; text-decoration: none !important; }';
                win.document.head.appendChild(style);

                var activeTabId = $('.tab-pane.active').attr('id') || $('#report_type_select').val();
                if (activeTabId === 'stock-inward-sales' && $('#stockInwardSalesTable').length) {
                    var $clone = $('#stockInwardSalesTable').clone();
                    $clone.find('.no-export, .d-none, button, i, script').remove();
                    $clone.removeAttr('style').addClass('table table-bordered');
                    var $winTable = $(win.document.body).find('table');
                    if ($winTable.length) {
                        $winTable.replaceWith($clone);
                    }
                }
            }
        }
    ]
});

$(document).ready(function() {
    function syncReportUrl(activeTabId) {
        const url = new URL(window.location.href);
        const params = new URLSearchParams();

        $('#warehouseReportForm').serializeArray().forEach(function(field) {
            if (field.name !== 'warehouse_id' && field.name !== 'report_type') {
                params.set(field.name, field.value || '');
            }
        });

        params.set('report_type', activeTabId);
        params.set('active_tab', activeTabId);

        const warehouseId = activeTabId === 'warehouse-summary'
            ? ($('#top_warehouse_select').val() || 'all')
            : ($('#filter_warehouse_id').val() || 'all');
        params.set('warehouse_id', warehouseId);

        window.history.replaceState({}, '', url.pathname + '?' + params.toString());
    }

    function syncReportFilterVisibility() {
        let targetTabId = $('#report_type_select').val();

        if (targetTabId === 'warehouse-summary') {
            $('#top_warehouse_wrapper').show();
        } else {
            $('#top_warehouse_wrapper').hide();
        }

        if (targetTabId === 'job-card-tracking') {
            $('#warehouse_filter_col').show();
            $('#unit_filter_col').show();
            $('#tracking_status_filter_col').show();
            $('#customer_filter_col').hide();
            $('#aging_filter_col').hide();
            $('#order_status_filter_col').hide();
        } else {
            $('#unit_filter_col').hide();
            $('#tracking_status_filter_col').hide();

            if (targetTabId === 'stock-inward-sales' || targetTabId === 'inward' || targetTabId === 'stock-inward' || targetTabId === 'brandwise-finalized-stock') {
                $('#warehouse_filter_col').show();
            } else {
                $('#warehouse_filter_col').hide();
            }
            if (targetTabId === 'stock-inward-sales') {
                $('#store_type_filter_col').show();
                $('#store_location_filter_col').show();
            } else if (targetTabId === 'brandwise-finalized-stock') {
                $('#store_type_filter_col').hide();
                $('#store_location_filter_col').show();
            } else {
                $('#store_type_filter_col').hide();
                $('#store_location_filter_col').hide();
            }

            if (targetTabId === 'brand-stock' || targetTabId === 'brandwise-stock') {
                $('#aging_filter_col').show();
                $('#customer_filter_col').hide();
            } else if (targetTabId === 'brandwise-finalized-stock') {
                $('#aging_filter_col').hide();
                $('#customer_filter_col').hide();
            } else {
                $('#aging_filter_col').hide();
                $('#customer_filter_col').show();
            }

            if (targetTabId === 'order-processing-time' || targetTabId === 'order-dispatch' || targetTabId === 'order-vs-dispatch') {
                $('#order_status_filter_col').show();
            } else {
                $('#order_status_filter_col').hide();
            }
        }
    }

    $('#report_type_select').on('change', function() {
        if (window.warehouseSummaryXhr && window.warehouseSummaryXhr.readyState !== 4) {
            window.warehouseSummaryXhr.abort();
        }
        let targetTabId = $(this).val();
        syncReportUrl(targetTabId);
        let selectedText = $(this).find('option:selected').text();
        
        let reportTitle = selectedText;
        if (!reportTitle.toLowerCase().endsWith('report')) {
            reportTitle += ' Report';
        }
        $('#active_report_title').html(reportTitle);

        syncReportFilterVisibility();

        $('.tab-pane').removeClass('show active');
        $('#' + targetTabId).addClass('show active');

        $('#warehouseReportForm').trigger('submit');
    });

    syncReportFilterVisibility();

    $('#top_warehouse_select').on('change', function() {
        $('#warehouseReportForm').trigger('submit');
    });

    $.fn.dataTable.ext.errMode = 'none';

    window.showWarehouseReportLoading = function(isLoading) {
        let loader = $('#report_loader');
        if (isLoading) {
            if (!loader.length) {
                $('#active_report_title').append(' <div class="spinner-border spinner-border-sm text-primary ms-2" id="report_loader" role="status"></div>');
            }
            $('.tab-content').css({ 'opacity': '0.5', 'transition': 'opacity 0.2s ease-in-out' });
        } else {
            loader.remove();
            $('.tab-content').css({ 'opacity': '1.0' });
        }
    };
    function showWarehouseReportLoading(isLoading) {
        window.showWarehouseReportLoading(isLoading);
    }

    $('#warehouseReportForm').on('submit', function(e) {
        e.preventDefault();
        const form = $(this);
        const submitBtn = form.find('button[type="submit"]');
        if (!submitBtn.data('original-html')) {
            submitBtn.data('original-html', submitBtn.html());
        }
        const originalBtnHtml = submitBtn.data('original-html');

        submitBtn.html('<span class="spinner-border spinner-border-sm me-1"></span>').prop('disabled', true);
        showWarehouseReportLoading(true);

        let activeTabId = $('#report_type_select').val() || $('.tab-pane.active').attr('id') || 'warehouse-summary';
        syncReportUrl(activeTabId);

        if (activeTabId === 'warehouse-summary') {
            if (window.warehouseSummaryXhr && window.warehouseSummaryXhr.readyState !== 4) {
                window.warehouseSummaryXhr.abort();
            }
            let formData = form.serializeArray().filter(function(field) {
                return field.name !== 'warehouse_id';
            });
            formData.push({ name: 'active_tab', value: activeTabId });
            formData.push({ name: 'warehouse_id', value: $('#top_warehouse_select').val() || 'all' });

            window.warehouseSummaryXhr = $.ajax({
                url: form.attr('action'),
                method: 'GET',
                data: $.param(formData),
                dataType: 'json',
                success: function(response) {
                    if (response && response['warehouse-summary']) {
                        $('#warehouse-summary').html(response['warehouse-summary']);
                    }
                    if (typeof initWarehouseSummaryTable === 'function') initWarehouseSummaryTable();
                },
                error: function(xhr, status) {
                    if (status !== 'abort') {
                        alert('An error occurred while fetching the summary.');
                    }
                },
                complete: function() {
                    submitBtn.html(originalBtnHtml).prop('disabled', false);
                    showWarehouseReportLoading(false);
                }
            });
        } else if (activeTabId === 'brandwise-finalized-stock') {
            if (typeof window.initBrandwiseFinalizedStockTable === 'function') {
                window.initBrandwiseFinalizedStockTable();
            } else if (typeof initBrandwiseFinalizedStockTable === 'function') {
                initBrandwiseFinalizedStockTable();
            }
        } else {
            var activeTable = $('#' + activeTabId).find('.datatables-products:visible');
            var isRealAjaxTable = false;

            if (activeTable.length && $.fn.DataTable.isDataTable(activeTable[0])) {
                var dtInstance = activeTable.DataTable();
                if (dtInstance.ajax && typeof dtInstance.ajax.reload === 'function' && dtInstance.ajax.url()) {
                    isRealAjaxTable = true;
                }
            }

            if (isRealAjaxTable) {
                activeTable.DataTable().ajax.reload(function() {
                    submitBtn.html(originalBtnHtml).prop('disabled', false);
                    showWarehouseReportLoading(false);
                }, true);
            } else {
                handleTabActivation('#' + activeTabId);
                setTimeout(function() {
                    submitBtn.html(originalBtnHtml).prop('disabled', false);
                    showWarehouseReportLoading(false);
                }, 400);
            }
        }
    });

    $('#warehouseReportForm').trigger('submit');

    function triggerWarehouseExport(buttonClass) {
        var $activeTab = $('.tab-pane.active');
        if (!$activeTab.length) {
            $activeTab = $('#' + $('#report_type_select').val());
        }

        var targetDt = null;
        var tables = $activeTab.find('table:visible');
        if (!tables.length) {
            tables = $activeTab.find('.card-datatable:not([style*="display: none"]) table, table');
        }
        tables.each(function() {
            if ($.fn.DataTable.isDataTable(this)) {
                var dt = $(this).DataTable();
                if (dt.button && dt.button(buttonClass).length) {
                    targetDt = dt;
                    return false;
                }
            }
        });
        if (!targetDt) {
            $activeTab.find('table').each(function() {
                if ($.fn.DataTable.isDataTable(this)) {
                    var dt = $(this).DataTable();
                    if (dt.button && dt.button(buttonClass).length) {
                        targetDt = dt;
                        return false;
                    }
                }
            });
        }

        if (!targetDt) return;

        var isServerSide = targetDt.settings()[0].oFeatures.bServerSide;

        if (isServerSide) {
            var origLen = targetDt.page.len();
            showWarehouseReportLoading(true);
            targetDt.one('draw', function() {
                showWarehouseReportLoading(false);
                targetDt.button(buttonClass).trigger();
                setTimeout(function() {
                    targetDt.page.len(origLen).draw();
                }, 300);
            });
            targetDt.page.len(-1).draw();
        } else {
            targetDt.button(buttonClass).trigger();
        }
    }

    $('#btn-excel').on('click', function() {
        var activeTabId = $('.tab-pane.active').attr('id') || $('#report_type_select').val();
        if (activeTabId === 'brand-stock' || activeTabId === 'brandwise-stock') {
            var fromDate = $('.start_date').val() || '';
            var toDate = $('.end_date').val() || '';
            var brandId = $('select[name="brand_id"]').val() || '';
            var storeId = $('select[name="store_id"]').val() || '';
            var warehouseId = $('#filter_warehouse_id').val() || $('#top_warehouse_select').val() || 'all';
            var agingFilter = $('#aging_filter').val() || '';

            var exportUrl = "{{ url('warehouse_reports/export/brandwise-fg-stock') }}"
                + "?from_date=" + encodeURIComponent(fromDate)
                + "&to_date=" + encodeURIComponent(toDate)
                + "&brand_id=" + encodeURIComponent(brandId)
                + "&store_id=" + encodeURIComponent(storeId)
                + "&warehouse_id=" + encodeURIComponent(warehouseId)
                + "&aging_filter=" + encodeURIComponent(agingFilter);

            window.location.href = exportUrl;
            return;
        }
        if (activeTabId === 'stock-inward-sales') {
            var fromDate = $('.start_date').val() || '';
            var toDate = $('.end_date').val() || '';
            var brandId = $('select[name="brand_id"]').val() || '';
            var storeId = $('select[name="store_id"]').val() || '';
            var warehouseId = $('select[name="warehouse_id"]').val() || 'all';
            var storeTypeId = $('#filter_store_type_id').val() || 'all';

            var exportUrl = "{{ url('warehouse_reports/export/stock-inward-sales') }}"
                + "?from_date=" + encodeURIComponent(fromDate)
                + "&to_date=" + encodeURIComponent(toDate)
                + "&brand_id=" + encodeURIComponent(brandId)
                + "&store_id=" + encodeURIComponent(storeId)
                + "&warehouse_id=" + encodeURIComponent(warehouseId)
                + "&store_type_id=" + encodeURIComponent(storeTypeId);

            window.location.href = exportUrl;
            return;
        }
        triggerWarehouseExport('.buttons-excel');
    });
    $('#btn-pdf').on('click', function() {
        var activeTabId = $('.tab-pane.active').attr('id') || $('#report_type_select').val();
        if (activeTabId === 'brand-stock' || activeTabId === 'brandwise-stock') {
            var fromDate = $('.start_date').val() || '';
            var toDate = $('.end_date').val() || '';
            var brandId = $('select[name="brand_id"]').val() || '';
            var storeId = $('select[name="store_id"]').val() || '';
            var warehouseId = $('#filter_warehouse_id').val() || $('#top_warehouse_select').val() || 'all';
            var agingFilter = $('#aging_filter').val() || '';

            var pdfUrl = "{{ url('warehouse_reports/export/brandwise-stock-pdf') }}"
                + "?from_date=" + encodeURIComponent(fromDate)
                + "&to_date=" + encodeURIComponent(toDate)
                + "&brand_id=" + encodeURIComponent(brandId)
                + "&store_id=" + encodeURIComponent(storeId)
                + "&warehouse_id=" + encodeURIComponent(warehouseId)
                + "&aging_filter=" + encodeURIComponent(agingFilter);

            window.location.href = pdfUrl;
            return;
        }
        if (activeTabId === 'brandwise-finalized-stock') {
            var fromDate = $('.start_date').val() || '';
            var toDate = $('.end_date').val() || '';
            var brandId = $('select[name="brand_id"]').val() || '';
            var warehouseId = $('#filter_warehouse_id').val() || 'all';
            var storeId = $('#filter_store_location_id').val() || '';
            var sessionMode = $('#finalized_session_mode').val() || 'latest';

            var pdfUrl = "{{ url('warehouse_reports/export/brandwise-finalized-stock-pdf') }}"
                + "?from_date=" + encodeURIComponent(fromDate)
                + "&to_date=" + encodeURIComponent(toDate)
                + "&brand_id=" + encodeURIComponent(brandId)
                + "&warehouse_id=" + encodeURIComponent(warehouseId)
                + "&store_id=" + encodeURIComponent(storeId)
                + "&session_mode=" + encodeURIComponent(sessionMode);

            window.location.href = pdfUrl;
            return;
        }
        if (activeTabId === 'stock-inward-sales') {
            var fromDate = $('.start_date').val() || '';
            var toDate = $('.end_date').val() || '';
            var brandId = $('select[name="brand_id"]').val() || '';
            var storeId = $('select[name="store_id"]').val() || '';
            var warehouseId = $('select[name="warehouse_id"]').val() || 'all';
            var storeTypeId = $('#filter_store_type_id').val() || 'all';

            var pdfUrl = "{{ url('warehouse_reports/export/stock-inward-sales-pdf') }}"
                + "?from_date=" + encodeURIComponent(fromDate)
                + "&to_date=" + encodeURIComponent(toDate)
                + "&brand_id=" + encodeURIComponent(brandId)
                + "&store_id=" + encodeURIComponent(storeId)
                + "&warehouse_id=" + encodeURIComponent(warehouseId)
                + "&store_type_id=" + encodeURIComponent(storeTypeId);

            window.location.href = pdfUrl;
            return;
        }
        triggerWarehouseExport('.buttons-pdf');
    });
    $('#btn-print').on('click', function() {
        var activeTabId = $('.tab-pane.active').attr('id') || $('#report_type_select').val();
        if (activeTabId === 'stock-inward-sales' && typeof window.printStockInwardSalesReport === 'function') {
            window.printStockInwardSalesReport();
            return;
        }
        if (activeTabId === 'brandwise-finalized-stock' && typeof window.printBrandwiseFinalizedReport === 'function') {
            window.printBrandwiseFinalizedReport();
            return;
        }
        triggerWarehouseExport('.buttons-print');
    });

    $(document).on('click', '#btn-reset-report', function(e) {
        e.preventDefault();

        $('#warehouse_date_range').val('');
        if ($('#warehouse_date_range')[0] && $('#warehouse_date_range')[0]._flatpickr) {
            $('#warehouse_date_range')[0]._flatpickr.clear();
        }
        $('.start_date').val('');
        $('.end_date').val('');
        $('select[name="brand_id"]').val('').trigger('change');
        $('select[name="customer_id"]').val('').trigger('change');
        $('select[name="store_id"]').val('').trigger('change');
        $('select[name="warehouse_id"]').val('all').trigger('change');
        $('select[name="store_type_id"]').val('all').trigger('change');
        $('#aging_filter').val('').trigger('change.select2');
        $('#order_status_filter').val('').trigger('change.select2');
        $('#filter_unit_id').val('').trigger('change.select2');
        $('#filter_tracking_status').val('').trigger('change.select2');

        let activeTabId = $('.tab-pane.active').attr('id') || $('#report_type_select').val() || 'brand-sales';

        if (activeTabId === 'stock-inward-sales' && typeof renderStockInwardSalesBrandLevel === 'function') {
            renderStockInwardSalesBrandLevel();
        } else if (activeTabId === 'order-processing-time' && typeof renderOrderProcessingTimeRootLevel === 'function') {
            renderOrderProcessingTimeRootLevel();
        } else if (activeTabId === 'brandwise-completion' && typeof renderCompletionRootLevel === 'function') {
            renderCompletionRootLevel();
        } else if ((activeTabId === 'brand-stock' || activeTabId === 'brandwise-stock') && typeof renderBrandLevel === 'function') {
            renderBrandLevel();
        } else if (activeTabId === 'assorted-stock' && typeof renderAssortedBrandLevel === 'function') {
            renderAssortedBrandLevel();
        }

        $('#warehouseReportForm').trigger('submit');
    });

    function handleTabActivation(targetId) {
        if (!targetId) return;
        var activeTabId = targetId.replace('#', '');
        
        switch (activeTabId) {
            case 'brand-sales':
            case 'brandwise-sales':
                if (typeof window.initBrandwiseSalesTable === 'function') window.initBrandwiseSalesTable();
                else if (typeof initBrandwiseSalesTable === 'function') initBrandwiseSalesTable();
                break;
            case 'brand-stock':
            case 'brandwise-stock':
                if (typeof window.initBrandwiseStockTable === 'function') window.initBrandwiseStockTable();
                else if (typeof initBrandwiseStockTable === 'function') initBrandwiseStockTable();
                break;
            case 'brandwise-finalized-stock':
                if (typeof window.initBrandwiseFinalizedStockTable === 'function') window.initBrandwiseFinalizedStockTable();
                else if (typeof initBrandwiseFinalizedStockTable === 'function') initBrandwiseFinalizedStockTable();
                break;
            case 'assorted-stock':
                if (typeof window.initAssortedStockTable === 'function') window.initAssortedStockTable();
                else if (typeof initAssortedStockTable === 'function') initAssortedStockTable();
                break;
            case 'order-dispatch':
            case 'order-vs-dispatch':
                if (typeof window.initOrderVsDispatchTable === 'function') window.initOrderVsDispatchTable();
                else if (typeof initOrderVsDispatchTable === 'function') initOrderVsDispatchTable();
                break;
            case 'urgent-orders':
                if (typeof window.initUrgentOrdersTable === 'function') window.initUrgentOrdersTable();
                else if (typeof initUrgentOrdersTable === 'function') initUrgentOrdersTable();
                break;
            case 'dispatch':
            case 'dispatch-report':
                if (typeof window.initDispatchReportTable === 'function') window.initDispatchReportTable();
                else if (typeof initDispatchReportTable === 'function') initDispatchReportTable();
                break;
            case 'inward':
            case 'stock-inward':
                if (typeof window.initStockInwardTable === 'function') window.initStockInwardTable();
                else if (typeof initStockInwardTable === 'function') initStockInwardTable();
                break;
            case 'order-processing-time':
                if (typeof window.initOrderProcessingTime === 'function') window.initOrderProcessingTime();
                else if (typeof initOrderProcessingTime === 'function') initOrderProcessingTime();
                break;
            case 'stock-inward-sales':
                if (typeof window.initStockInwardSalesTable === 'function') window.initStockInwardSalesTable();
                else if (typeof initStockInwardSalesTable === 'function') initStockInwardSalesTable();
                break;
            case 'brandwise-completion':
                if (typeof window.initBrandwiseCompletionTable === 'function') window.initBrandwiseCompletionTable();
                else if (typeof initBrandwiseCompletionTable === 'function') initBrandwiseCompletionTable();
                break;
            case 'job-card-tracking':
                if (typeof window.initJobCardTrackingTable === 'function') window.initJobCardTrackingTable();
                else if (typeof initJobCardTrackingTable === 'function') initJobCardTrackingTable();
                break;
        }

        var $table = $(targetId).find('.datatables-products');
        if ($table.length > 0) {
            $table.each(function() {
                if ($.fn.DataTable.isDataTable(this)) {
                    $(this).DataTable().columns.adjust().responsive.recalc();
                }
            });
        }
    }

    $(document).on('shown.bs.tab', '[data-bs-toggle="tab"]', function (e) {
        var $btn = $(e.target).closest('[data-bs-toggle="tab"]');
        var targetId = $btn.attr('data-bs-target') || $btn.attr('href');
        handleTabActivation(targetId);
    });

    $(document).on('click', '[data-bs-toggle="tab"]', function (e) {
        var $btn = $(this).closest('[data-bs-toggle="tab"]');
        var targetId = $btn.attr('data-bs-target') || $btn.attr('href');
        setTimeout(function() {
            handleTabActivation(targetId);
        }, 50);
    });
});
</script>
@endsection
