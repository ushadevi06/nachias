@extends('layouts.common')
@section('title', 'Sales & Marketing Report - ' . env('WEBSITE_NAME'))
@section('content')
<div class="container-xxl section-padding">
    <!-- Header Section -->
    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h4 class="fw-bold mb-0 text-primary">Sales & Marketing Report</h4>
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
            <form id="salesMarketingReportForm" class="row g-3 align-items-end" onsubmit="return false;">
                <div class="col-12 col-md-3 col-xl-2">
                    <label class="form-label small fw-bold text-primary"><i class="ri ri-file-chart-line me-1"></i>Select Report Type</label>
                    <select class="form-select select2" id="report_type_select" name="report_type">
                        <option value="order-report" {{ (!request('report_type') && !request('type')) || request('report_type') == 'order-report' || request('type') == 'order-report' ? 'selected' : '' }}>📦 Order Report</option>
                        <option value="dispatch-report" {{ request('report_type') == 'dispatch-report' || request('type') == 'dispatch-report' ? 'selected' : '' }}>🚚 Dispatch Report</option>
                        <option value="pending-report" {{ request('report_type') == 'pending-report' || request('type') == 'pending-report' ? 'selected' : '' }}>⏳ Pending Orders</option>
                        <option value="sales-gst-report" {{ request('report_type') == 'sales-gst-report' || request('type') == 'sales-gst-report' || request('report_type') == 'sales-report' || request('type') == 'sales-report' ? 'selected' : '' }}>📈 Sales GST Report</option>
                        <option value="invoice-report" {{ request('report_type') == 'invoice-report' || request('type') == 'invoice-report' ? 'selected' : '' }}>🧾 Invoice Report</option>
                        <option value="incentive-report" {{ request('report_type') == 'incentive-report' || request('type') == 'incentive-report' ? 'selected' : '' }}>🗺️ Zone Wise Incentive</option>
                        <option value="comparison-report" {{ request('report_type') == 'comparison-report' || request('type') == 'comparison-report' ? 'selected' : '' }}>📊 Sales Comparison</option>
                        <option value="credit-note-comparison-report" {{ request('report_type') == 'credit-note-comparison-report' || request('type') == 'credit-note-comparison-report' ? 'selected' : '' }}>📑 Credit Note Comparison</option>
                        <option value="credit-note-report" {{ request('report_type') == 'credit-note-report' || request('type') == 'credit-note-report' ? 'selected' : '' }}>📝 Credit Note Report</option>
                        <option value="despatch-report" {{ request('report_type') == 'despatch-report' || request('type') == 'despatch-report' ? 'selected' : '' }}>🚚 Despatch Tracking</option>
                        <option value="outstanding-report" {{ request('report_type') == 'outstanding-report' || request('type') == 'outstanding-report' ? 'selected' : '' }}>💰 Zone Wise Outstanding</option>
                        <option value="customer-outstanding" {{ request('report_type') == 'customer-outstanding' || request('type') == 'customer-outstanding' ? 'selected' : '' }}>💳 Customer Outstanding</option>
                        <option value="regular-discount" {{ request('report_type') == 'regular-discount' || request('type') == 'regular-discount' || request('report_type') == 'discount' || request('type') == 'discount' ? 'selected' : '' }}>🏷️ Regular / Discount</option>
                        <option value="brandwise-lost-sales" {{ request('report_type') == 'brandwise-lost-sales' || request('type') == 'brandwise-lost-sales' ? 'selected' : '' }}>❌ Brandwise Lost Sales</option>
                    </select>
                </div>
                <div class="col-12 col-md-3 col-xl-2" id="comparison_year_filter_col" style="display: none;">
                    <label class="form-label small fw-bold text-muted"><i class="ri ri-calendar-event-line me-1"></i>Comparison Year</label>
                    <select class="form-select select2" name="comparison_year" id="comparison_year_filter">
                        @php
                            $currY = (int)date('Y');
                        @endphp
                        @for($y = $currY + 5; $y >= $currY - 5; $y--)
                            <option value="{{ $y }}" {{ $y == $currY ? 'selected' : '' }}>
                                {{ $y }} vs {{ $y - 1 }}
                            </option>
                        @endfor
                    </select>
                </div>
                <div class="col-12 col-md-3 col-xl-2" id="sales_marketing_date_range_col">
                    <label class="form-label small fw-bold text-muted">Date Range</label>
                    <input type="text" class="form-control report_date_range" id="sales_marketing_date_range" placeholder="DD-MM-YYYY to DD-MM-YYYY" value="{{ (request('from_date') && request('to_date')) ? (request('from_date') == request('to_date') ? request('from_date') : request('from_date') . ' to ' . request('to_date')) : (request('from_date') ?? '') }}">
                    <input type="hidden" class="start_date" name="from_date" value="{{ request('from_date') }}">
                    <input type="hidden" class="end_date" name="to_date" value="{{ request('to_date') }}">
                </div>

                <div class="col-12 col-md-3 col-xl-2" id="incentive_fy_filter_col" style="display: none;">
                    <label class="form-label small fw-bold text-muted"><i class="ri ri-calendar-line me-1"></i>Financial Year</label>
                    <select class="form-select select2" name="incentive_fy" id="incentive_fy_filter">
                        @php
                            $currM = (int)date('n');
                            $currY = (int)date('Y');
                            $currentFyStart = ($currM >= 4) ? $currY : $currY - 1;
                        @endphp
                        @for($fy = $currentFyStart + 1; $fy >= $currentFyStart - 4; $fy--)
                            @php
                                $fyVal = $fy . '-' . ($fy + 1);
                            @endphp
                            <option value="{{ $fyVal }}" {{ $fy == $currentFyStart ? 'selected' : '' }}>
                                {{ $fyVal }}
                            </option>
                        @endfor
                    </select>
                </div>
                <div class="col-12 col-md-3 col-xl-2" id="incentive_quarter_filter_col" style="display: none;">
                    <label class="form-label small fw-bold text-muted"><i class="ri ri-pie-chart-line me-1"></i>Quarter</label>
                    <select class="form-select select2" name="incentive_quarter" id="incentive_quarter_filter">
                        <option value="ALL" selected>Full Year (Apr - Mar)</option>
                        <option value="Q1">Q1 (Apr - Jun)</option>
                        <option value="Q2">Q2 (Jul - Sep)</option>
                        <option value="Q3">Q3 (Oct - Dec)</option>
                        <option value="Q4">Q4 (Jan - Mar)</option>
                    </select>
                </div>
                <div class="col-12 col-md-3 col-xl-2" id="zone_filter_col" style="display: none;">
                    <label class="form-label small fw-bold text-muted"><i class="ri ri-map-pin-line me-1"></i>Zone</label>
                    <select class="form-select select2" name="zone_id" id="zone_id_filter" data-placeholder="All Zones">
                        <option value="">All Zones</option>
                        @if(isset($zones))
                        @foreach($zones as $z)
                        <option value="{{ $z->id }}" {{ request('zone_id') == $z->id ? 'selected' : '' }}>
                            {{ $z->zone_name }}
                        </option>
                        @endforeach
                        @endif
                    </select>
                </div>

                <div class="col-12 col-md-2 col-xl-2" id="customer_filter_col">
                    <label class="form-label small fw-bold text-muted">Customer</label>
                    <select class="form-select select2" name="customer_id" data-placeholder="Select Customer">
                        <option value=""></option>
                        @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" {{ request('customer_id') == $customer->id ? 'selected' : '' }}>
                            {{ $customer->name }} ({{ $customer->code }})
                        </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 col-xl-2" id="brand_filter_col" style="display: none;">
                    <label class="form-label small fw-bold text-muted">Brand</label>
                    <select class="form-select select2" name="brand_id" id="brand_id_filter" data-placeholder="Select Brand">
                        <option value="">All Brands</option>
                        @if(isset($brands))
                        @foreach($brands as $brand)
                        <option value="{{ $brand->id }}" {{ request('brand_id') == $brand->id ? 'selected' : '' }}>
                            {{ $brand->brand_name }} ({{ $brand->code }})
                        </option>
                        @endforeach
                        @endif
                    </select>
                </div>
                <div class="col-12 col-md-2 col-xl-2">
                    <label class="form-label small fw-bold text-muted">Sales Executive</label>
                    <select class="form-select select2" name="agent_id" id="agent_id_filter" data-placeholder="Select Executive">
                        <option value=""></option>
                        <option value="unknown" {{ request('agent_id') == 'unknown' ? 'selected' : '' }}>Unknown / Unassigned (-)</option>
                        @foreach($executives as $executive)
                        <option value="{{ $executive->id }}" {{ request('agent_id') == $executive->id ? 'selected' : '' }}>
                            {{ $executive->name }} ({{ $executive->code }})
                        </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 col-xl-1" id="invoice_status_filter_col" style="display: none;">
                    <label class="form-label small fw-bold text-muted">Invoice Status</label>
                    <select class="form-select select2" name="invoice_status" id="invoice_status_filter" data-placeholder="All Status">
                        <option value="">All</option>
                        <option value="Draft" {{ request('invoice_status') == 'Draft' ? 'selected' : '' }}>Draft</option>
                        <option value="Unpaid/Credit" {{ request('invoice_status') == 'Unpaid/Credit' ? 'selected' : '' }}>Unpaid/Credit</option>
                        <option value="Paid" {{ request('invoice_status') == 'Paid' ? 'selected' : '' }}>Paid</option>
                        <option value="Partially Paid" {{ request('invoice_status') == 'Partially Paid' ? 'selected' : '' }}>Partially Paid</option>
                        <option value="Cancelled" {{ request('invoice_status') == 'Cancelled' ? 'selected' : '' }}>Cancelled</option>
                    </select>
                </div>
                <div class="col-12 col-md-2 col-xl-1" id="einvoice_status_filter_col" style="display: none;">
                    <label class="form-label small fw-bold text-muted">E-Invoice</label>
                    <select class="form-select select2" name="einvoice_status" id="einvoice_status_filter" data-placeholder="All Status">
                        <option value="">All</option>
                        <option value="generated" {{ request('einvoice_status') == 'generated' ? 'selected' : '' }}>Generated</option>
                        <option value="not_generated" {{ request('einvoice_status') == 'not_generated' ? 'selected' : '' }}>Not Generated</option>
                    </select>
                </div>
                <div class="col-12 col-md-2 col-xl-1" id="gst_filing_status_filter_col" style="display: none;">
                    <label class="form-label small fw-bold text-muted">GST Filing</label>
                    <select class="form-select select2" name="gst_filing_status" id="gst_filing_status_filter" data-placeholder="All Status">
                        <option value="">All</option>
                        <option value="pending" {{ request('gst_filing_status') == 'pending' ? 'selected' : '' }}>Pending</option>
                        <option value="filed" {{ request('gst_filing_status') == 'filed' ? 'selected' : '' }}>Filed</option>
                    </select>
                </div>
                <div class="col-12 col-md-1 col-xl-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary w-100 rounded-pill p-2" title="Search">
                        <i class="ri ri-search-line"></i>
                    </button>
                    <button type="button" id="btn-reset-report" class="btn btn-light rounded-pill border p-2" title="Reset">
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
                {{ (request('report_type') == 'sales-gst-report' || request('type') == 'sales-gst-report' || request('report_type') == 'sales-report' || request('type') == 'sales-report') ? '📈 Sales GST Report' : '📦 Order Report' }}
            </h5>
        </div>
        <div class="card-body py-4">
            <div class="tab-content" id="reportTabsContent">
                <!-- 1. Order Report -->
                <div class="tab-pane fade show active" id="order-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._order_report')
                </div>

                <!-- Sales GST Report -->
                <div class="tab-pane fade" id="sales-gst-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._sales_gst_report')
                </div>

                <!-- 2. Invoice Report -->
                <div class="tab-pane fade" id="invoice-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._invoice_report')
                </div>

                <!-- 3. Pending Order Report -->
                <div class="tab-pane fade" id="pending-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._pending_report')
                </div>

                <!-- 3.1. Dispatch Report -->
                <div class="tab-pane fade" id="dispatch-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._dispatch_report')
                </div>

                <!-- 4. Zonewise Incentive Report -->
                <div class="tab-pane fade" id="incentive-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._incentive_report')
                </div>

                <!-- 5. Sales Comparison -->
                <div class="tab-pane fade" id="comparison-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._comparison_report')
                </div>

                <!-- Credit Note Comparison -->
                <div class="tab-pane fade" id="credit-note-comparison-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._credit_note_comparison_report')
                </div>

                <!-- 6. Credit Note Report -->
                <div class="tab-pane fade" id="credit-note-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._credit_note_report')
                </div>

                <!-- 7. Despatch Tracking Report -->
                <div class="tab-pane fade" id="despatch-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._despatch_tracking_report')
                </div>

                <!-- 8. Zonewise Outstanding Report -->
                <div class="tab-pane fade" id="outstanding-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._outstanding_report')
                </div>

                <!-- 8b. Customer Outstanding Report -->
                <div class="tab-pane fade" id="customer-outstanding" role="tabpanel">
                    @include('reports.sales_marketing_reports._customer_outstanding')
                </div>

                <!-- 9. Sales Executive Tracker -->
                <div class="tab-pane fade" id="tracker-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._tracker_report')
                </div>

                <!-- 10. Sales Executive Location Tracking -->
                <div class="tab-pane fade" id="location-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._location_report')
                </div>

                <!-- 11. Sales Executive Trip Sheet -->
                <div class="tab-pane fade" id="trip-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._trip_report')
                </div>

                <!-- 12. Sales Executive Expenses Cost Sheet -->
                <div class="tab-pane fade" id="expense-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._expense_report')
                </div>

                <!-- 13. Swatch Card In & Out -->
                <div class="tab-pane fade" id="swatch-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._swatch_report')
                </div>

                <!-- 14. Sales Complaint Report -->
                <div class="tab-pane fade" id="complaint-report" role="tabpanel">
                    @include('reports.sales_marketing_reports._complaint_report')
                </div>

                <!-- 15. Regular / Discount Report -->
                <div class="tab-pane fade" id="regular-discount" role="tabpanel">
                    @include('reports.sales_marketing_reports._regular_discount')
                </div>

                <!-- 16. Brandwise Lost Sales Report -->
                <div class="tab-pane fade" id="brandwise-lost-sales" role="tabpanel">
                    @include('reports.sales_marketing_reports._brandwise_lost_sales')
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Order Items Modal -->
<div class="modal fade" id="orderItemsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px; overflow: hidden;">
            <div class="modal-header bg-primary text-white border-0 py-3">
                <h5 class="modal-title fw-bold text-white mb-0">
                    <i class="ri ri-shopping-bag-line me-2"></i>Order Items: <span id="modalOrderNo" class="text-warning"></span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="ps-4 py-3 text-uppercase small fw-bold">Item Name</th>
                                <th class="text-center py-3 text-uppercase small fw-bold">Size</th>
                                <th class="text-center py-3 text-uppercase small fw-bold">Sleeve</th>
                                <th class="text-center pe-4 py-3 text-uppercase small fw-bold">Qty</th>
                            </tr>
                        </thead>
                        <tbody id="modalItemsBody">
                            <!-- Items will be injected here -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-0 bg-light py-2">
                <button type="button" class="btn btn-label-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const orderItemsModal = document.getElementById('orderItemsModal');
    if (orderItemsModal) {
        orderItemsModal.addEventListener('show.bs.modal', function(event) {
            const button = event.relatedTarget;
            const orderNo = button.getAttribute('data-order-no');
            const items = JSON.parse(button.getAttribute('data-items'));

            const modalOrderNo = document.getElementById('modalOrderNo');
            const modalItemsBody = document.getElementById('modalItemsBody');

            modalOrderNo.textContent = orderNo;
            modalItemsBody.innerHTML = '';

            items.forEach(item => {
                const row = `
                    <tr>
                        <td class="ps-4 py-3 fw-medium text-dark">${item.name}</td>
                        <td class="text-center py-3">
                            <span class="badge bg-label-secondary rounded-pill">${item.size}</span>
                        </td>
                        <td class="text-center py-3">
                            <span class="badge bg-label-info rounded-pill">${item.sleeve}</span>
                        </td>
                        <td class="text-center pe-4 py-3">
                            <span class="badge bg-label-primary rounded-pill px-3">${item.qty}</span>
                        </td>
                    </tr>
                `;
                modalItemsBody.insertAdjacentHTML('beforeend', row);
            });
        });
    }


});
</script>

<style>
    .premium-filter-card {
        border-radius: 12px;
        background: #fff;
    }

    .premium-content-card {
        border-radius: 12px;
        overflow: visible;
    }

    .kpi-card {
        border-radius: 12px;
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }

    .kpi-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 20px rgba(0,0,0,0.1) !important;
    }

    .premium-nav-tabs {
        border: none;
        background: #f8fafc;
    }

    .premium-nav-tabs .nav-item {
        margin-bottom: 0;
    }

    .premium-nav-tabs .nav-link {
        border: none;
        border-bottom: 3px solid transparent;
        padding: 1.25rem 0.5rem;
        color: #64748b;
        font-weight: 600;
        font-size: 0.85rem;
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
        border-bottom: 2px solid #cbd5e1 !important;
        text-transform: uppercase;
        font-size: 0.72rem;
        letter-spacing: 0.05em;
        font-weight: 700;
        color: #475569;
        padding: 0.85rem 0.75rem;
        background-color: #f1f5f9 !important;
        vertical-align: middle;
    }

    .table tbody td {
        padding: 1rem 0.75rem;
        vertical-align: middle;
        font-size: 0.85rem;
        border-bottom: 1px solid #f1f5f9;
    }

    .premium-table tr:hover {
        background-color: #f8faff;
    }

    /* Progress Bar */
    .progress {
        background-color: #f1f5f9;
        border-radius: 5px;
        overflow: hidden;
    }

    /* Badge Customization */
    .badge.bg-label-primary { background: #dbeafe; color: #1e40af; }
    .badge.bg-label-success { background: #dcfce7; color: #166534; }
    .badge.bg-label-info { background: #e0f2fe; color: #0369a1; }
    .badge.bg-label-warning { background: #fef9c3; color: #854d0e; }
    .badge.bg-label-danger { background: #fee2e2; color: #991b1b; }

    /* Processing Indicator Styling */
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
        min-width: 220px;
    }

</style>
@endsection

@section('scripts')
<script>
function formatReportExportCell(data) {
    if (typeof data === 'string') {
        var temp = $('<div>').html(data);
        var hasCheck = temp.find('.ri ri-check-line, .ri ri-checkbox-circle-line').length > 0 || data.indexOf('ri ri-check-line') !== -1 || data.indexOf('ri ri-checkbox-circle-line') !== -1;
        var hasClose = temp.find('.ri ri-close-line, .ri ri-close-circle-line').length > 0 || data.indexOf('ri ri-close-line') !== -1 || data.indexOf('ri ri-close-circle-line') !== -1;

        temp.find('.no-export, .d-none, .ri, button, i, script').remove();
        var text = temp.text().trim();
        if (!text) {
            if (hasCheck) return '✔';
            if (hasClose) return '✘';
        }
        return text;
    }
    return data;
}

$.extend(true, $.fn.dataTable.defaults, {
    processing: true,
    buttons: [
        {
            extend: 'excel',
            className: 'buttons-excel d-none',
            footer: true,
            title: function () {
                var title = $('#active_report_title').text().trim() || 'Sales & Marketing Report';
                return title.replace(/[^\w\s\-_]/gi, '').trim();
            },
            exportOptions: {
                columns: ':not(.no-export)',
                format: {
                    body: formatReportExportCell,
                    footer: function (data, row, column, node) {
                        if (typeof data === 'string') {
                            var temp = $('<div>').html(data);
                            temp.find('.no-export, .d-none, button, i, script').remove();
                            return temp.text().trim();
                        }
                        return data;
                    }
                }
            },
            customize: function (xlsx) {
                var sheet   = xlsx.xl.worksheets['sheet1.xml'];
                var styles  = xlsx.xl['styles.xml'];

                $('cellXfs xf[numFmtId="9"]', styles).attr('numFmtId', '10');

                var pctFmtIds = [9, 10, 167];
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
                            var pctVal = (raw * 100);
                            var pctStr = (Math.round(pctVal * 100) / 100).toFixed(2) + '%';
                            $(this).attr('t', 'str').removeAttr('s');
                            $(this).find('v').remove();
                            $(this).append('<v>' + pctStr + '</v>');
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
                var title = $('#active_report_title').text().trim() || 'Sales & Marketing Report';
                return title.replace(/[^\w\s\-_]/gi, '').trim();
            },
            orientation: 'landscape',
            pageSize: 'A3',
            customize: function (doc) {
                doc.pageOrientation = 'landscape';
                var colCount = (doc.content && doc.content[1] && doc.content[1].table) ? doc.content[1].table.body[0].length : 12;
                if (colCount > 14) {
                    doc.pageSize = 'A3';
                    doc.defaultStyle.fontSize = 6;
                    doc.styles.tableHeader.fontSize = 6.5;
                    doc.styles.tableHeader.alignment = 'center';
                    doc.pageMargins = [10, 15, 10, 15];
                } else if (colCount > 8) {
                    doc.pageSize = 'A4';
                    doc.defaultStyle.fontSize = 7;
                    doc.styles.tableHeader.fontSize = 7.5;
                    doc.styles.tableHeader.alignment = 'center';
                    doc.pageMargins = [12, 15, 12, 15];
                } else {
                    doc.pageSize = 'A4';
                    doc.defaultStyle.fontSize = 8;
                    doc.styles.tableHeader.fontSize = 8.5;
                    doc.pageMargins = [15, 20, 15, 20];
                }
                if (doc.content && doc.content[1] && doc.content[1].table) {
                    doc.content[1].table.widths = Array(doc.content[1].table.body[0].length).fill('*');
                }
            },
            exportOptions: {
                columns: ':not(.no-export)',
                format: {
                    body: formatReportExportCell
                }
            }
        },
        {
            extend: 'print',
            className: 'buttons-print d-none',
            footer: true,
            title: function () {
                var title = $('#active_report_title').text().trim() || 'Sales & Marketing Report';
                return title.replace(/[^\w\s\-_]/gi, '').trim();
            },
            customize: function (win) {
                $(win.document.head).append('<style>@page { size: landscape; margin: 8mm; } body { font-size: 8pt; } table { width: 100% !important; font-size: 7.5pt; table-layout: fixed; } th, td { word-break: break-word; }</style>');
            },
            exportOptions: {
                columns: ':not(.no-export)',
                format: {
                    body: formatReportExportCell
                }
            }
        }
    ]
});

$(document).ready(function() {
    window.reportsDatatables = window.reportsDatatables || {};
    var currentIncentiveAgentId = null;
    var currentIncentiveAgentName = '';

    function renderIncentiveExecutiveLevel() {
        currentIncentiveAgentId = null;
        currentIncentiveAgentName = '';
        $('#incentiveBrandLevelContainer').hide();
        $('#incentiveBreadcrumbs').hide();
        $('#incentiveMainLevelContainer').show();
    }

    const tableConfigs = {
        'order-report': {
            tableId: '#orderReportTable',
            type: 'order-report',
            columns: [
                { data: 'so_no', name: 'so_no', className: 'fw-bold' },
                { data: 'so_date', name: 'so_date', className: 'text-nowrap' },
                { data: 'customer', name: 'customer' },
                { data: 'qty', name: 'qty', className: 'text-center fw-bold' },
                { data: 'status', name: 'status', className: 'text-center' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#order_report_total_qty').html(json.totals.qty);
                }
            }
        },
        'order-product-wise': {
            tableId: '#orderProductWiseTable',
            type: 'order-product-wise',
            columns: [
                { data: 'sno', name: 'sno', className: 'text-center fw-semibold text-muted' },
                { data: 'product_name', name: 'product_name' },
                { data: 'art_no', name: 'art_no', className: 'text-nowrap' },
                { data: 'color', name: 'color' },
                { data: 'sleeve', name: 'sleeve', className: 'text-center' },
                { data: 'size_36', name: 'size_36', className: 'text-center' },
                { data: 'size_38', name: 'size_38', className: 'text-center' },
                { data: 'size_40', name: 'size_40', className: 'text-center' },
                { data: 'size_42', name: 'size_42', className: 'text-center' },
                { data: 'size_44', name: 'size_44', className: 'text-center' },
                { data: 'size_46', name: 'size_46', className: 'text-center' },
                { data: 'size_48', name: 'size_48', className: 'text-center' },
                { data: 'size_50', name: 'size_50', className: 'text-center' },
                { data: 'total_qty', name: 'total_qty', className: 'text-center' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#order_pw_total_36').html(json.totals.size_36 || 0);
                    $('#order_pw_total_38').html(json.totals.size_38 || 0);
                    $('#order_pw_total_40').html(json.totals.size_40 || 0);
                    $('#order_pw_total_42').html(json.totals.size_42 || 0);
                    $('#order_pw_total_44').html(json.totals.size_44 || 0);
                    $('#order_pw_total_46').html(json.totals.size_46 || 0);
                    $('#order_pw_total_48').html(json.totals.size_48 || 0);
                    $('#order_pw_total_50').html(json.totals.size_50 || 0);
                    $('#order_pw_total_qty').html(json.totals.total_qty || 0);
                }
            }
        },
        'order-party-wise': {
            tableId: '#orderPartyWiseTable',
            type: 'order-party-wise',
            columns: [
                { data: 'sno', name: 'sno', className: 'text-center fw-semibold text-muted' },
                { data: 'order_no', name: 'order_no', className: 'text-nowrap' },
                { data: 'order_date', name: 'order_date', className: 'text-nowrap' },
                { data: 'customer_name', name: 'customer_name' },
                { data: 'place', name: 'place' },
                { data: 'sales_executive', name: 'sales_executive', className: 'text-nowrap' },
                { data: 'zone', name: 'zone' },
                { data: 'product_name', name: 'product_name' },
                { data: 'art_no', name: 'art_no', className: 'text-nowrap' },
                { data: 'color', name: 'color' },
                { data: 'sleeve', name: 'sleeve', className: 'text-center' },
                { data: 'size_36', name: 'size_36', className: 'text-center' },
                { data: 'size_38', name: 'size_38', className: 'text-center' },
                { data: 'size_40', name: 'size_40', className: 'text-center' },
                { data: 'size_42', name: 'size_42', className: 'text-center' },
                { data: 'size_44', name: 'size_44', className: 'text-center' },
                { data: 'size_46', name: 'size_46', className: 'text-center' },
                { data: 'size_48', name: 'size_48', className: 'text-center' },
                { data: 'size_50', name: 'size_50', className: 'text-center' },
                { data: 'total_qty', name: 'total_qty', className: 'text-center' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#order_party_total_36').html(json.totals.size_36 || 0);
                    $('#order_party_total_38').html(json.totals.size_38 || 0);
                    $('#order_party_total_40').html(json.totals.size_40 || 0);
                    $('#order_party_total_42').html(json.totals.size_42 || 0);
                    $('#order_party_total_44').html(json.totals.size_44 || 0);
                    $('#order_party_total_46').html(json.totals.size_46 || 0);
                    $('#order_party_total_48').html(json.totals.size_48 || 0);
                    $('#order_party_total_50').html(json.totals.size_50 || 0);
                    $('#order_party_total_qty').html(json.totals.total_qty || 0);
                }
            }
        },
        'sales-gst-report': {
            tableId: '#salesGstReportTable',
            type: 'sales-gst-report',
            columns: [
                { data: 'checkbox', name: 'checkbox', orderable: false, searchable: false, className: 'text-center' },
                { data: 'sno', name: 'sno', className: 'text-center' },
                { data: 'inv_no', name: 'inv_no', className: 'fw-bold text-primary' },
                { data: 'inv_date', name: 'inv_date', className: 'text-nowrap' },
                { data: 'customer_name', name: 'customer_name', className: 'fw-medium text-dark' },
                { data: 'gst_no', name: 'gst_no', className: 'text-nowrap' },
                { data: 'place', name: 'place' },
                { data: 'qty', name: 'qty', className: 'text-center fw-bold' },
                { data: 'sub_total', name: 'sub_total', className: 'text-end fw-semibold text-dark' },
                { data: 'discount_percent', name: 'discount_percent', className: 'text-center' },
                { data: 'discount', name: 'discount', className: 'text-end fw-semibold text-danger' },
                { data: 'taxable_value', name: 'taxable_value', className: 'text-end fw-semibold text-dark' },
                { data: 'cgst_percent', name: 'cgst_percent', className: 'text-center' },
                { data: 'cgst_amount', name: 'cgst_amount', className: 'text-end fw-semibold text-dark' },
                { data: 'sgst_percent', name: 'sgst_percent', className: 'text-center' },
                { data: 'sgst_amount', name: 'sgst_amount', className: 'text-end fw-semibold text-dark' },
                { data: 'igst_percent', name: 'igst_percent', className: 'text-center' },
                { data: 'igst_amount', name: 'igst_amount', className: 'text-end fw-semibold text-dark' },
                { data: 'round_off', name: 'round_off', className: 'text-end fw-semibold text-secondary' },
                { data: 'total_amount', name: 'total_amount', className: 'text-end fw-bold text-success' },
                { data: 'einvoice_status', name: 'einvoice_status', className: 'text-center' },
                { data: 'gst_filing_status', name: 'gst_filing_status', className: 'text-center' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json) {
                    window.gstPendingCount = (json.pending_gst_count !== undefined) ? json.pending_gst_count : 0;
                    if (json.totals) {
                        $('#sales_gst_report_total_qty').html(json.totals.qty);
                        $('#sales_gst_report_total_subtotal').html(json.totals.sub_total);
                        $('#sales_gst_report_total_discount').html(json.totals.discount);
                        $('#sales_gst_report_total_taxable').html(json.totals.taxable_value);
                        $('#sales_gst_report_total_cgst').html(json.totals.cgst_amount);
                        $('#sales_gst_report_total_sgst').html(json.totals.sgst_amount);
                        $('#sales_gst_report_total_igst').html(json.totals.igst_amount);
                        $('#sales_gst_report_total_round_off').html(json.totals.round_off);
                        $('#sales_gst_report_total_amount').html(json.totals.total_amount);
                    }
                }
            }
        },
        'sales-report': {
            tableId: '#salesGstReportTable',
            type: 'sales-gst-report',
            columns: [
                { data: 'checkbox', name: 'checkbox', orderable: false, searchable: false, className: 'text-center' },
                { data: 'sno', name: 'sno', className: 'text-center' },
                { data: 'inv_no', name: 'inv_no', className: 'fw-bold text-primary' },
                { data: 'inv_date', name: 'inv_date', className: 'text-nowrap' },
                { data: 'customer_name', name: 'customer_name', className: 'fw-medium text-dark' },
                { data: 'gst_no', name: 'gst_no', className: 'text-nowrap' },
                { data: 'place', name: 'place' },
                { data: 'qty', name: 'qty', className: 'text-center fw-bold' },
                { data: 'sub_total', name: 'sub_total', className: 'text-end fw-semibold text-dark' },
                { data: 'discount_percent', name: 'discount_percent', className: 'text-center' },
                { data: 'discount', name: 'discount', className: 'text-end fw-semibold text-danger' },
                { data: 'taxable_value', name: 'taxable_value', className: 'text-end fw-semibold text-dark' },
                { data: 'cgst_percent', name: 'cgst_percent', className: 'text-center' },
                { data: 'cgst_amount', name: 'cgst_amount', className: 'text-end fw-semibold text-dark' },
                { data: 'sgst_percent', name: 'sgst_percent', className: 'text-center' },
                { data: 'sgst_amount', name: 'sgst_amount', className: 'text-end fw-semibold text-dark' },
                { data: 'igst_percent', name: 'igst_percent', className: 'text-center' },
                { data: 'igst_amount', name: 'igst_amount', className: 'text-end fw-semibold text-dark' },
                { data: 'round_off', name: 'round_off', className: 'text-end fw-semibold text-secondary' },
                { data: 'total_amount', name: 'total_amount', className: 'text-end fw-bold text-success' },
                { data: 'einvoice_status', name: 'einvoice_status', className: 'text-center' },
                { data: 'gst_filing_status', name: 'gst_filing_status', className: 'text-center' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json) {
                    window.gstPendingCount = (json.pending_gst_count !== undefined) ? json.pending_gst_count : 0;
                    if (json.totals) {
                        $('#sales_gst_report_total_qty').html(json.totals.qty);
                        $('#sales_gst_report_total_subtotal').html(json.totals.sub_total);
                        $('#sales_gst_report_total_discount').html(json.totals.discount);
                        $('#sales_gst_report_total_taxable').html(json.totals.taxable_value);
                        $('#sales_gst_report_total_cgst').html(json.totals.cgst_amount);
                        $('#sales_gst_report_total_sgst').html(json.totals.sgst_amount);
                        $('#sales_gst_report_total_igst').html(json.totals.igst_amount);
                        $('#sales_gst_report_total_round_off').html(json.totals.round_off);
                        $('#sales_gst_report_total_amount').html(json.totals.total_amount);
                    }
                }
            }
        },
        'invoice-report': {
            tableId: '#invoiceReportTable',
            type: 'invoice-report',
            columns: [
                { data: 'inv_date', name: 'inv_date', className: 'text-nowrap' },
                { data: 'inv_no', name: 'inv_no', className: 'fw-bold text-primary' },
                { data: 'customer', name: 'customer' },
                { data: 'qty', name: 'qty', className: 'text-center fw-bold' },
                { data: 'picking', name: 'picking', className: 'text-center' },
                { data: 'checking', name: 'checking', className: 'text-center' },
                { data: 'einvoice', name: 'einvoice', className: 'text-center' },
                { data: 'ewaybill', name: 'ewaybill', className: 'text-center' },
                { data: 'kachathu', name: 'kachathu', className: 'text-center' },
                { data: 'ready_for_dispatch', name: 'ready_for_dispatch', className: 'text-center' },
                { data: 'lr_updated', name: 'lr_updated', className: 'text-center' },
                { data: 'sent_to_accounts', name: 'sent_to_accounts', className: 'text-center' },
                { data: 'status', name: 'status', className: 'text-center' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.kpi) {
                    $('#kpi_dispatch_total_invoices').text(json.kpi.total_invoices || '0');
                    $('#kpi_dispatch_ready').text(json.kpi.ready_for_dispatch || '0');
                    $('#kpi_dispatch_in_progress').text(json.kpi.in_progress || '0');
                    $('#kpi_dispatch_pending_lr').text(json.kpi.pending_lr || '0');
                }
            }
        },
        'pending-report': {
            tableId: '#pendingProductWiseTable',
            type: 'pending-product-wise',
            columns: [
                { data: 'sno', name: 'sno', className: 'text-center fw-semibold text-muted' },
                { data: 'product_name', name: 'product_name' },
                { data: 'art_no', name: 'art_no', className: 'text-nowrap' },
                { data: 'color', name: 'color' },
                { data: 'sleeve', name: 'sleeve', className: 'text-center' },
                { data: 'size_36', name: 'size_36', className: 'text-center' },
                { data: 'size_38', name: 'size_38', className: 'text-center' },
                { data: 'size_40', name: 'size_40', className: 'text-center' },
                { data: 'size_42', name: 'size_42', className: 'text-center' },
                { data: 'size_44', name: 'size_44', className: 'text-center' },
                { data: 'size_46', name: 'size_46', className: 'text-center' },
                { data: 'size_48', name: 'size_48', className: 'text-center' },
                { data: 'size_50', name: 'size_50', className: 'text-center' },
                { data: 'total_qty', name: 'total_qty', className: 'text-center' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#pending_pw_total_36').html(json.totals.size_36 || 0);
                    $('#pending_pw_total_38').html(json.totals.size_38 || 0);
                    $('#pending_pw_total_40').html(json.totals.size_40 || 0);
                    $('#pending_pw_total_42').html(json.totals.size_42 || 0);
                    $('#pending_pw_total_44').html(json.totals.size_44 || 0);
                    $('#pending_pw_total_46').html(json.totals.size_46 || 0);
                    $('#pending_pw_total_48').html(json.totals.size_48 || 0);
                    $('#pending_pw_total_50').html(json.totals.size_50 || 0);
                    $('#pending_pw_total_qty').html(json.totals.total_qty || 0);
                }
            }
        },
        'pending-product-wise': {
            tableId: '#pendingProductWiseTable',
            type: 'pending-product-wise',
            columns: [
                { data: 'sno', name: 'sno', className: 'text-center fw-semibold text-muted' },
                { data: 'product_name', name: 'product_name' },
                { data: 'art_no', name: 'art_no', className: 'text-nowrap' },
                { data: 'color', name: 'color' },
                { data: 'sleeve', name: 'sleeve', className: 'text-center' },
                { data: 'size_36', name: 'size_36', className: 'text-center' },
                { data: 'size_38', name: 'size_38', className: 'text-center' },
                { data: 'size_40', name: 'size_40', className: 'text-center' },
                { data: 'size_42', name: 'size_42', className: 'text-center' },
                { data: 'size_44', name: 'size_44', className: 'text-center' },
                { data: 'size_46', name: 'size_46', className: 'text-center' },
                { data: 'size_48', name: 'size_48', className: 'text-center' },
                { data: 'size_50', name: 'size_50', className: 'text-center' },
                { data: 'total_qty', name: 'total_qty', className: 'text-center' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#pending_pw_total_36').html(json.totals.size_36 || 0);
                    $('#pending_pw_total_38').html(json.totals.size_38 || 0);
                    $('#pending_pw_total_40').html(json.totals.size_40 || 0);
                    $('#pending_pw_total_42').html(json.totals.size_42 || 0);
                    $('#pending_pw_total_44').html(json.totals.size_44 || 0);
                    $('#pending_pw_total_46').html(json.totals.size_46 || 0);
                    $('#pending_pw_total_48').html(json.totals.size_48 || 0);
                    $('#pending_pw_total_50').html(json.totals.size_50 || 0);
                    $('#pending_pw_total_qty').html(json.totals.total_qty || 0);
                }
            }
        },
        'pending-party-wise': {
            tableId: '#pendingPartyWiseTable',
            type: 'pending-party-wise',
            columns: [
                { data: 'sno', name: 'sno', className: 'text-center fw-semibold text-muted' },
                { data: 'order_no', name: 'order_no', className: 'text-nowrap' },
                { data: 'order_date', name: 'order_date', className: 'text-nowrap' },
                { data: 'customer_name', name: 'customer_name' },
                { data: 'place', name: 'place' },
                { data: 'sales_executive', name: 'sales_executive', className: 'text-nowrap' },
                { data: 'zone', name: 'zone' },
                { data: 'product_name', name: 'product_name' },
                { data: 'art_no', name: 'art_no', className: 'text-nowrap' },
                { data: 'color', name: 'color' },
                { data: 'sleeve', name: 'sleeve', className: 'text-center' },
                { data: 'size_36', name: 'size_36', className: 'text-center' },
                { data: 'size_38', name: 'size_38', className: 'text-center' },
                { data: 'size_40', name: 'size_40', className: 'text-center' },
                { data: 'size_42', name: 'size_42', className: 'text-center' },
                { data: 'size_44', name: 'size_44', className: 'text-center' },
                { data: 'size_46', name: 'size_46', className: 'text-center' },
                { data: 'size_48', name: 'size_48', className: 'text-center' },
                { data: 'size_50', name: 'size_50', className: 'text-center' },
                { data: 'total_qty', name: 'total_qty', className: 'text-center' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#pending_party_total_36').html(json.totals.size_36 || 0);
                    $('#pending_party_total_38').html(json.totals.size_38 || 0);
                    $('#pending_party_total_40').html(json.totals.size_40 || 0);
                    $('#pending_party_total_42').html(json.totals.size_42 || 0);
                    $('#pending_party_total_44').html(json.totals.size_44 || 0);
                    $('#pending_party_total_46').html(json.totals.size_46 || 0);
                    $('#pending_party_total_48').html(json.totals.size_48 || 0);
                    $('#pending_party_total_50').html(json.totals.size_50 || 0);
                    $('#pending_party_total_qty').html(json.totals.total_qty || 0);
                }
            }
        },
        'dispatch-product-wise': {
            tableId: '#dispatchProductWiseTable',
            type: 'dispatch-product-wise',
            columns: [
                { data: 'sno', name: 'sno', className: 'text-center fw-semibold text-muted' },
                { data: 'product_name', name: 'product_name' },
                { data: 'art_no', name: 'art_no', className: 'text-nowrap' },
                { data: 'color', name: 'color' },
                { data: 'sleeve', name: 'sleeve', className: 'text-center' },
                { data: 'size_36', name: 'size_36', className: 'text-center' },
                { data: 'size_38', name: 'size_38', className: 'text-center' },
                { data: 'size_40', name: 'size_40', className: 'text-center' },
                { data: 'size_42', name: 'size_42', className: 'text-center' },
                { data: 'size_44', name: 'size_44', className: 'text-center' },
                { data: 'size_46', name: 'size_46', className: 'text-center' },
                { data: 'size_48', name: 'size_48', className: 'text-center' },
                { data: 'size_50', name: 'size_50', className: 'text-center' },
                { data: 'total_qty', name: 'total_qty', className: 'text-center' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#dispatch_pw_total_36').html(json.totals.size_36 || 0);
                    $('#dispatch_pw_total_38').html(json.totals.size_38 || 0);
                    $('#dispatch_pw_total_40').html(json.totals.size_40 || 0);
                    $('#dispatch_pw_total_42').html(json.totals.size_42 || 0);
                    $('#dispatch_pw_total_44').html(json.totals.size_44 || 0);
                    $('#dispatch_pw_total_46').html(json.totals.size_46 || 0);
                    $('#dispatch_pw_total_48').html(json.totals.size_48 || 0);
                    $('#dispatch_pw_total_50').html(json.totals.size_50 || 0);
                    $('#dispatch_pw_total_qty').html(json.totals.total_qty || 0);
                }
            }
        },
        'dispatch-party-wise': {
            tableId: '#dispatchPartyWiseTable',
            type: 'dispatch-party-wise',
            columns: [
                { data: 'sno', name: 'sno', className: 'text-center fw-semibold text-muted' },
                { data: 'invoice_no', name: 'invoice_no', className: 'text-nowrap' },
                { data: 'invoice_date', name: 'invoice_date', className: 'text-nowrap' },
                { data: 'customer_name', name: 'customer_name' },
                { data: 'place', name: 'place' },
                { data: 'sales_executive', name: 'sales_executive', className: 'text-nowrap' },
                { data: 'zone', name: 'zone' },
                { data: 'product_name', name: 'product_name' },
                { data: 'art_no', name: 'art_no', className: 'text-nowrap' },
                { data: 'color', name: 'color' },
                { data: 'sleeve', name: 'sleeve', className: 'text-center' },
                { data: 'size_36', name: 'size_36', className: 'text-center' },
                { data: 'size_38', name: 'size_38', className: 'text-center' },
                { data: 'size_40', name: 'size_40', className: 'text-center' },
                { data: 'size_42', name: 'size_42', className: 'text-center' },
                { data: 'size_44', name: 'size_44', className: 'text-center' },
                { data: 'size_46', name: 'size_46', className: 'text-center' },
                { data: 'size_48', name: 'size_48', className: 'text-center' },
                { data: 'size_50', name: 'size_50', className: 'text-center' },
                { data: 'total_qty', name: 'total_qty', className: 'text-center' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#dispatch_party_total_36').html(json.totals.size_36 || 0);
                    $('#dispatch_party_total_38').html(json.totals.size_38 || 0);
                    $('#dispatch_party_total_40').html(json.totals.size_40 || 0);
                    $('#dispatch_party_total_42').html(json.totals.size_42 || 0);
                    $('#dispatch_party_total_44').html(json.totals.size_44 || 0);
                    $('#dispatch_party_total_46').html(json.totals.size_46 || 0);
                    $('#dispatch_party_total_48').html(json.totals.size_48 || 0);
                    $('#dispatch_party_total_50').html(json.totals.size_50 || 0);
                    $('#dispatch_party_total_qty').html(json.totals.total_qty || 0);
                }
            }
        },
        'incentive-report': {
            tableId: '#incentiveReportTable',
            type: 'incentive-report',
            columns: [
                { data: 'zone', name: 'zone' },
                { data: 'agent', name: 'agent' },
                { data: 'target', name: 'target', className: 'text-center fw-semibold' },
                { data: 'achieved', name: 'achieved', className: 'text-center fw-bold' },
                { data: 'discount_qty', name: 'discount_qty', className: 'text-center text-muted' },
                { data: 'return_qty', name: 'return_qty', className: 'text-center text-danger fw-semibold' },
                { data: 'incentive_qty', name: 'incentive_qty', className: 'text-center text-info fw-bold' },
                { data: 'rate_per_pcs', name: 'rate_per_pcs', className: 'text-end' },
                { data: 'incentive_amt', name: 'incentive_amt', className: 'text-end fw-semibold text-dark' },
                { data: 'refinishing_amt', name: 'refinishing_amt', className: 'text-end text-danger fw-semibold' },
                { data: 'net_incentive_amt', name: 'net_incentive_amt', className: 'text-end fw-bold text-success' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json) {
                    if (json.period) {
                        $('#incentivePeriodBadge').text(json.period);
                        $('#incentivePeriodWrapper').show();
                    } else {
                        $('#incentivePeriodWrapper').hide();
                    }
                    if (json.totals) {
                        $('#incentive_report_total_target').html(json.totals.total_target || 0);
                        $('#incentive_report_total_achieved').html(json.totals.total_achieved || 0);
                        $('#incentive_report_total_discount').html(json.totals.total_discount || 0);
                        $('#incentive_report_total_return').html(json.totals.total_return || 0);
                        $('#incentive_report_total_incentive_qty').html(json.totals.total_incentive_qty || 0);
                        $('#incentive_report_total_gross_incentive').html(json.totals.gross_incentive_amt || '₹0.00');
                        $('#incentive_report_total_refinishing').html(json.totals.total_refinishing || '₹0.00');
                        $('#incentive_report_total_net_incentive').html(json.totals.net_incentive_amt || '₹0.00');
                    }
                }
            }
        },
        'incentive-brand-drilldown': {
            tableId: '#incentiveBrandReportTable',
            type: 'incentive-brand-drilldown',
            columns: [
                { data: 'brand', name: 'brand' },
                { data: 'achieved', name: 'achieved', className: 'text-center fw-bold' },
                { data: 'discount_qty', name: 'discount_qty', className: 'text-center text-muted' },
                { data: 'return_qty', name: 'return_qty', className: 'text-center text-danger fw-semibold' },
                { data: 'incentive_qty', name: 'incentive_qty', className: 'text-center text-info fw-bold' },
                { data: 'rate_per_pcs', name: 'rate_per_pcs', className: 'text-end' },
                { data: 'incentive_amt', name: 'incentive_amt', className: 'text-end fw-semibold text-dark' },
                { data: 'refinishing_amt', name: 'refinishing_amt', className: 'text-end text-danger fw-semibold' },
                { data: 'net_incentive_amt', name: 'net_incentive_amt', className: 'text-end fw-bold text-success' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#incentive_brand_total_achieved').html(json.totals.total_achieved || 0);
                    $('#incentive_brand_total_discount').html(json.totals.total_discount || 0);
                    $('#incentive_brand_total_return').html(json.totals.total_return || 0);
                    $('#incentive_brand_total_incentive_qty').html(json.totals.total_incentive_qty || 0);
                    $('#incentive_brand_total_gross_incentive').html(json.totals.gross_incentive_amt || '₹0.00');
                    $('#incentive_brand_total_refinishing').html(json.totals.total_refinishing || '₹0.00');
                    $('#incentive_brand_total_net_incentive').html(json.totals.net_incentive_amt || '₹0.00');
                }
            }
        },
        'credit-note-report': {
            tableId: '#creditNoteReportTable',
            type: 'credit-note-report',
            columns: [
                { data: 'note_no', name: 'note_no', className: 'fw-bold' },
                { data: 'note_date', name: 'note_date', className: 'text-nowrap' },
                { data: 'customer', name: 'customer' },
                { data: 'reference_no', name: 'reference_no' },
                { data: 'zone', name: 'zone' },
                { data: 'agent', name: 'agent' },
                { data: 'reason', name: 'reason' },
                { data: 'total_qty', name: 'total_qty', className: 'text-center fw-bold' },
                { data: 'sub_total', name: 'sub_total', className: 'text-end' },
                { data: 'discount', name: 'discount', className: 'text-end text-danger' },
                { data: 'tax_amount', name: 'tax_amount', className: 'text-end' },
                { data: 'other_charges', name: 'other_charges', className: 'text-end' },
                { data: 'grand_total', name: 'grand_total', className: 'text-end fw-bold text-success' },
                { data: 'status', name: 'status', className: 'text-center' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#cn_report_total_qty').html(json.totals.total_qty);
                    $('#cn_report_sub_total').html(json.totals.sub_total);
                    $('#cn_report_discount').html(json.totals.discount);
                    $('#cn_report_tax_amount').html(json.totals.tax_amount);
                    $('#cn_report_other_charges').html(json.totals.other_charges);
                    $('#cn_report_grand_total').html(json.totals.grand_total);
                }
            }
        },
        'despatch-report': {
            tableId: '#despatchReportTable',
            type: 'despatch-report',
            columns: [
                { data: 'sno', name: 'sno', className: 'text-center' },
                { data: 'so_no', name: 'so_no', className: 'fw-bold text-primary' },
                { data: 'order_no', name: 'order_no' },
                { data: 'order_type', name: 'order_type' },
                { data: 'so_date', name: 'so_date', className: 'text-nowrap' },
                { data: 'agent', name: 'agent' },
                { data: 'customer', name: 'customer' },
                { data: 'place', name: 'place' },
                { data: 'zone', name: 'zone' },
                { data: 'dhoti_qty', name: 'dhoti_qty', className: 'text-center' },
                { data: 'dhoti_set_qty', name: 'dhoti_set_qty', className: 'text-center' },
                { data: 'white_qty', name: 'white_qty', className: 'text-center' },
                { data: 'bravo_qty', name: 'bravo_qty', className: 'text-center' },
                { data: 'deal_qty', name: 'deal_qty', className: 'text-center' },
                { data: 'formal_qty', name: 'formal_qty', className: 'text-center' },
                { data: 'total_qty', name: 'total_qty', className: 'text-center fw-bold' },
                { data: 'delivery_date', name: 'delivery_date', className: 'text-nowrap' },
                { data: 'status', name: 'status', className: 'text-center' },
                { data: 'ordered_invoiced_qty', name: 'ordered_invoiced_qty', className: 'text-center' },
                { data: 'open_order_qty', name: 'open_order_qty', className: 'text-center' },
                { data: 'delivered_qty', name: 'delivered_qty', className: 'text-center' },
                { data: 'pending_qty', name: 'pending_qty', className: 'text-center' },
                { data: 'pending_arts_qty', name: 'pending_arts_qty', className: 'text-center' },
                { data: 'partial_d_date', name: 'partial_d_date', className: 'text-nowrap' },
                { data: 'despatch_complete_date', name: 'despatch_complete_date', className: 'text-nowrap' },
                { data: 'reason', name: 'reason' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#despatch_report_dhoti_qty').html(json.totals.dhoti_qty);
                    $('#despatch_report_dhoti_set_qty').html(json.totals.dhoti_set_qty);
                    $('#despatch_report_white_qty').html(json.totals.white_qty);
                    $('#despatch_report_bravo_qty').html(json.totals.bravo_qty);
                    $('#despatch_report_deal_qty').html(json.totals.deal_qty);
                    $('#despatch_report_formal_qty').html(json.totals.formal_qty);
                    $('#despatch_report_total_qty').html(json.totals.total_qty);
                    $('#despatch_report_ordered_invoiced_qty').html(json.totals.ordered_invoiced_qty);
                    $('#despatch_report_open_order_qty').html(json.totals.open_order_qty);
                    $('#despatch_report_delivered_qty').html(json.totals.delivered_qty);
                    $('#despatch_report_pending_qty').html(json.totals.pending_qty);
                }
            }
        },
        'outstanding-report': {
            tableId: '#outstandingReportTable',
            type: 'outstanding-report',
            columns: [
                { data: 'zone', name: 'zone' },
                { data: 'customer', name: 'customer' },
                { data: 'bills_count', name: 'bills_count', className: 'text-center' },
                { data: 'open_outstanding', name: 'open_outstanding', className: 'text-end' },
                { data: 'total_sales', name: 'total_sales', className: 'text-end' },
                { data: 'received', name: 'received', className: 'text-end' },
                { data: 'outstanding', name: 'outstanding', className: 'text-end' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#outstanding_report_bills_count').html(json.totals.bills_count);
                    $('#outstanding_report_open_outstanding').html(json.totals.open_outstanding);
                    $('#outstanding_report_total_sales').html(json.totals.total_sales);
                    $('#outstanding_report_received').html(json.totals.received);
                    $('#outstanding_report_outstanding').html(json.totals.outstanding);
                }
            }
        },
        'outstanding-aging-wise': {
            tableId: '#zoneAgingSummaryTable',
            type: 'outstanding-aging-wise',
            createdRow: function(row, data, dataIndex) {
                $(row).css('cursor', 'pointer');
                if (data && data.zone_id) {
                    $(row).attr('data-zone-id', data.zone_id).attr('data-zone-name', data.zone_name || '');
                }
            },
            columns: [
                { data: 'zone', name: 'zone' },
                { data: 'outstanding', name: 'outstanding', className: 'text-end fw-bold text-dark' },
                { data: 'b0_30', name: 'b0_30', className: 'text-end fw-semibold text-success' },
                { data: 'b31_60', name: 'b31_60', className: 'text-end fw-semibold text-dark' },
                { data: 'b61_90', name: 'b61_90', className: 'text-end fw-semibold text-warning' },
                { data: 'above_90', name: 'above_90', className: 'text-end fw-semibold text-danger' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#aging_report_outstanding').html(json.totals.outstanding);
                    $('#aging_report_b0_30').html(json.totals.b0_30);
                    $('#aging_report_b31_60').html(json.totals.b31_60);
                    $('#aging_report_b61_90').html(json.totals.b61_90);
                    $('#aging_report_above_90').html(json.totals.above_90);
                }
            }
        },
        'customer-outstanding': {
            tableId: '#customerOutstandingZoneTable',
            type: 'customer-outstanding',
            columns: [
                { data: 'sno', name: 'sno', className: 'text-center', orderable: false, searchable: false },
                { data: 'zone', name: 'zone' },
                { data: 'pending_customers', name: 'pending_customers', className: 'text-center' },
                { data: 'pending_bills', name: 'pending_bills', className: 'text-center' },
                { data: 'total_pending', name: 'total_pending', className: 'text-end' },
                { data: 'b_lt_30', name: 'b_lt_30', className: 'text-end text-success fw-semibold' },
                { data: 'b_30_60', name: 'b_30_60', className: 'text-end fw-semibold' },
                { data: 'b_60_90', name: 'b_60_90', className: 'text-end text-warning fw-semibold' },
                { data: 'b_gt_90', name: 'b_gt_90', className: 'text-end text-danger fw-semibold' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#co_zone_tot_customers').html(json.totals.pending_customers);
                    $('#co_zone_tot_bills').html(json.totals.pending_bills);
                    $('#co_zone_tot_pending').html(json.totals.total_pending);
                    $('#co_zone_tot_lt30').html(json.totals.b_lt_30);
                    $('#co_zone_tot_30_60').html(json.totals.b_30_60);
                    $('#co_zone_tot_60_90').html(json.totals.b_60_90);
                    $('#co_zone_tot_gt90').html(json.totals.b_gt_90);
                }
            }
        }
    };

    $.fn.dataTable.ext.errMode = 'none';

    function showReportLoading(isLoading) {
        let loader = $('#report_loader');
        if (isLoading) {
            if (!loader.length) {
                $('#active_report_title').append(' <div class="spinner-border spinner-border-sm text-primary ms-2" id="report_loader" role="status"></div>');
            }
            $('#reportTabsContent').css('opacity', '0.6');
        } else {
            $('#report_loader').remove();
            $('#reportTabsContent').css('opacity', '1');
        }
    }

    function loadActiveTabTable(tabPaneId, resetPaging = true) {
        if (tabPaneId === 'regular-discount' || tabPaneId === 'discount') {
            if (typeof window.initRegularDiscountTable === 'function') {
                window.initRegularDiscountTable();
                return;
            }
        }
        if (tabPaneId === 'brandwise-lost-sales') {
            if (typeof window.initBrandwiseLostSalesTable === 'function') {
                window.initBrandwiseLostSalesTable();
                return;
            }
        }
        if (tabPaneId === 'comparison-report') {
            if (typeof window.initComparisonReportTable === 'function') {
                window.initComparisonReportTable();
                return;
            }
        }
        if (tabPaneId === 'credit-note-comparison-report') {
            if (typeof window.initCreditNoteComparisonReportTable === 'function') {
                window.initCreditNoteComparisonReportTable();
                return;
            }
        }
        if (tabPaneId === 'pending-report') {
            const isParty = $('#pending-party-wise-tab').hasClass('active');
            tabPaneId = isParty ? 'pending-party-wise' : 'pending-product-wise';
            if (isParty) {
                $('#pending-party-wise-pane').addClass('show active');
                $('#pending-product-wise-pane').removeClass('show active');
            } else {
                $('#pending-product-wise-pane').addClass('show active');
                $('#pending-party-wise-pane').removeClass('show active');
            }
        }
        if (tabPaneId === 'dispatch-report') {
            const isParty = $('#dispatch-party-wise-tab').hasClass('active');
            tabPaneId = isParty ? 'dispatch-party-wise' : 'dispatch-product-wise';
            if (isParty) {
                $('#dispatch-party-wise-pane').addClass('show active');
                $('#dispatch-product-wise-pane').removeClass('show active');
            } else {
                $('#dispatch-product-wise-pane').addClass('show active');
                $('#dispatch-party-wise-pane').removeClass('show active');
            }
        }

        const config = tableConfigs[tabPaneId];
        if (!config) return;

        const tableElem = $(config.tableId);
        if (!tableElem.length) return;

        showReportLoading(true);

        if ($.fn.DataTable.isDataTable(config.tableId)) {
            const dt = tableElem.DataTable();
            window.reportsDatatables = window.reportsDatatables || {};
            window.reportsDatatables[tabPaneId] = dt;
            if (dt && dt.ajax && typeof dt.ajax.url === 'function' && dt.ajax.url()) {
                try {
                    dt.ajax.reload(function() { showReportLoading(false); }, resetPaging);
                    return;
                } catch (err) {
                    dt.destroy();
                }
            } else {
                dt.destroy();
            }
        }

        const initializedDt = tableElem.DataTable({
            processing: true,
            serverSide: true,
            autoWidth: false,
            searchDelay: 600,
            destroy: true,
            language: {
                emptyTable: '<div class="text-center py-4 text-muted"><i class="ri ri-inbox-line ri-2x mb-2 d-block text-secondary"></i>No records found</div>'
            },
            ajax: {
                url: "{{ url('sales_marketing_reports/ajax') }}/" + config.type,
                type: "GET",
                data: function(d) {
                    var fromVal = $('.start_date').val();
                    var toVal = $('.end_date').val();
                    if (!fromVal || !toVal) {
                        var rangeText = $('#sales_marketing_date_range').val() || '';
                        if (rangeText.indexOf(' to ') !== -1) {
                            var parts = rangeText.split(' to ');
                            fromVal = parts[0].trim();
                            toVal = parts[1].trim();
                        } else if (rangeText.trim()) {
                            fromVal = rangeText.trim();
                            toVal = rangeText.trim();
                        }
                    }
                    d.from_date = fromVal;
                    d.to_date = toVal;
                    d.customer_id = $('select[name="customer_id"]').val();
                    d.agent_id = (config.type === 'incentive-brand-drilldown' && currentIncentiveAgentId) ? currentIncentiveAgentId : $('select[name="agent_id"]').val();
                    d.drilldown_agent_id = currentIncentiveAgentId;
                    d.brand_id = $('select[name="brand_id"]').val();
                    d.einvoice_status = $('select[name="einvoice_status"]').val();
                    d.invoice_status = $('select[name="invoice_status"]').val();
                    d.gst_filing_status = $('select[name="gst_filing_status"]').val();
                    d.incentive_fy = $('select[name="incentive_fy"]').val();
                    d.incentive_quarter = $('select[name="incentive_quarter"]').val();
                    d.zone_id = $('select[name="zone_id"]').val();
                }
            },
            initComplete: function() {
                var api = this.api();
                var tableId = config.tableId;
                var searchInput = $(tableId + '_filter input');
                if (searchInput.length) {
                    searchInput.unbind();
                    var searchTimer;
                    searchInput.on('input', function() {
                        var val = this.value;
                        clearTimeout(searchTimer);
                        searchTimer = setTimeout(function() {
                            api.search(val).draw();
                        }, 500);
                    });
                }
            },
            drawCallback: function() {
                showReportLoading(false);
            },
            columns: config.columns,
            footerCallback: config.footerCallback || function() {},
            dom: '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6 d-flex justify-content-center justify-content-md-end"f>>rt<"row"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>',
            lengthMenu: [10, 25, 50, 100],
            pageLength: 10
        });
        window.reportsDatatables = window.reportsDatatables || {};
        window.reportsDatatables[tabPaneId] = initializedDt;
    }

    function updateFilterVisibility(reportType) {
        if (reportType === 'incentive-report') {
            $('#sales_marketing_date_range_col').hide();
            $('#comparison_year_filter_col').hide();
            $('#incentive_fy_filter_col').show();
            $('#incentive_quarter_filter_col').show();
            $('#zone_filter_col').show();
            $('#customer_filter_col').hide();
            $('select[name="customer_id"]').val('').trigger('change.select2');
            $('#invoice_status_filter_col').hide();
            $('select[name="invoice_status"]').val('').trigger('change.select2');
            $('#einvoice_status_filter_col').hide();
            $('select[name="einvoice_status"]').val('').trigger('change.select2');
            $('#gst_filing_status_filter_col').hide();
            $('select[name="gst_filing_status"]').val('').trigger('change.select2');
            $('#brand_filter_col').hide();
            $('select[name="brand_id"]').val('').trigger('change.select2');
        } else if (reportType === 'comparison-report' || reportType === 'credit-note-comparison-report') {
            $('#zone_filter_col').hide();
            $('select[name="zone_id"]').val('').trigger('change.select2');
            $('#customer_filter_col').show();
            $('#sales_marketing_date_range_col').show();
            $('#comparison_year_filter_col').show();
            $('#incentive_fy_filter_col').hide();
            $('#incentive_quarter_filter_col').hide();
            $('#zone_filter_col').hide();
            $('select[name="zone_id"]').val('').trigger('change.select2');
            $('#brand_filter_col').show();
            $('#invoice_status_filter_col').hide();
            $('select[name="invoice_status"]').val('').trigger('change.select2');
            $('#einvoice_status_filter_col').hide();
            $('select[name="einvoice_status"]').val('').trigger('change.select2');
            $('#gst_filing_status_filter_col').hide();
            $('select[name="gst_filing_status"]').val('').trigger('change.select2');
        } else if (reportType === 'customer-outstanding' || reportType === 'outstanding-report') {
            $('#customer_filter_col').show();
            $('#sales_marketing_date_range_col').show();
            $('#comparison_year_filter_col').hide();
            $('#incentive_fy_filter_col').hide();
            $('#incentive_quarter_filter_col').hide();
            $('#zone_filter_col').show();
            $('#invoice_status_filter_col').hide();
            $('select[name="invoice_status"]').val('').trigger('change.select2');
            $('#einvoice_status_filter_col').hide();
            $('select[name="einvoice_status"]').val('').trigger('change.select2');
            $('#gst_filing_status_filter_col').hide();
            $('select[name="gst_filing_status"]').val('').trigger('change.select2');
            $('#brand_filter_col').hide();
            $('select[name="brand_id"]').val('').trigger('change.select2');
        } else {
            $('#customer_filter_col').show();
            $('#sales_marketing_date_range_col').show();
            $('#comparison_year_filter_col').hide();
            $('#incentive_fy_filter_col').hide();
            $('#incentive_quarter_filter_col').hide();
            $('#zone_filter_col').hide();
            $('select[name="zone_id"]').val('').trigger('change.select2');
            if (reportType === 'sales-gst-report' || reportType === 'sales-report') {
                $('#invoice_status_filter_col').show();
                $('#einvoice_status_filter_col').show();
                $('#gst_filing_status_filter_col').show();
                $('#brand_filter_col').hide();
                $('select[name="brand_id"]').val('').trigger('change.select2');
            } else if (reportType === 'invoice-report') {
                $('#invoice_status_filter_col').hide();
                $('select[name="invoice_status"]').val('').trigger('change.select2');
                $('#einvoice_status_filter_col').show();
                $('#gst_filing_status_filter_col').hide();
                $('select[name="gst_filing_status"]').val('').trigger('change.select2');
                $('#brand_filter_col').hide();
                $('select[name="brand_id"]').val('').trigger('change.select2');
            } else if (reportType === 'regular-discount' || reportType === 'discount' || reportType === 'brandwise-lost-sales' || reportType === 'dispatch-report') {
                $('#invoice_status_filter_col').hide();
                $('select[name="invoice_status"]').val('').trigger('change.select2');
                $('#einvoice_status_filter_col').hide();
                $('select[name="einvoice_status"]').val('').trigger('change.select2');
                $('#gst_filing_status_filter_col').hide();
                $('select[name="gst_filing_status"]').val('').trigger('change.select2');
                $('#brand_filter_col').show();
            } else {
                $('#invoice_status_filter_col').hide();
                $('select[name="invoice_status"]').val('').trigger('change.select2');
                $('#einvoice_status_filter_col').hide();
                $('select[name="einvoice_status"]').val('').trigger('change.select2');
                $('#gst_filing_status_filter_col').hide();
                $('select[name="gst_filing_status"]').val('').trigger('change.select2');
                $('#brand_filter_col').hide();
                $('select[name="brand_id"]').val('').trigger('change.select2');
            }
        }
    }

    $('#report_type_select').on('change', function() {
        const selectedType = $(this).val();
        const selectedText = $(this).find('option:selected').text();
        $('#active_report_title').html(selectedText);

        $('#reportTabsContent > .tab-pane').removeClass('show active');

        $('#' + selectedType).addClass('show active');

        if (selectedType === 'despatch-report' && typeof backToDespatchMain === 'function') {
            backToDespatchMain();
        }

        if (selectedType === 'order-report') {
            if ($('#order-product-wise-tab').hasClass('active')) {
                $('#order-product-wise-pane').addClass('show active');
                $('#order-list-pane').removeClass('show active');
                $('#order-party-wise-pane').removeClass('show active');
                loadActiveTabTable('order-product-wise', true);
            } else if ($('#order-party-wise-tab').hasClass('active')) {
                $('#order-party-wise-pane').addClass('show active');
                $('#order-list-pane').removeClass('show active');
                $('#order-product-wise-pane').removeClass('show active');
                loadActiveTabTable('order-party-wise', true);
            } else {
                $('#order-list-tab').addClass('active').attr('aria-selected', 'true');
                $('#order-product-wise-tab').removeClass('active').attr('aria-selected', 'false');
                $('#order-party-wise-tab').removeClass('active').attr('aria-selected', 'false');
                $('#order-list-pane').addClass('show active');
                $('#order-product-wise-pane').removeClass('show active');
                $('#order-party-wise-pane').removeClass('show active');
                renderOrderLevel();
            }
        }

        if (selectedType === 'pending-report') {
            if ($('#pending-party-wise-tab').hasClass('active')) {
                $('#pending-party-wise-pane').addClass('show active');
                $('#pending-product-wise-pane').removeClass('show active');
            } else {
                $('#pending-product-wise-tab').addClass('active').attr('aria-selected', 'true');
                $('#pending-party-wise-tab').removeClass('active').attr('aria-selected', 'false');
                $('#pending-product-wise-pane').addClass('show active');
                $('#pending-party-wise-pane').removeClass('show active');
            }
        }

        if (selectedType === 'brandwise-lost-sales' && typeof renderLostSalesBrandLevel === 'function') {
            renderLostSalesBrandLevel();
        }

        if (selectedType === 'incentive-report') {
            renderIncentiveExecutiveLevel();
        }

        if (selectedType === 'customer-outstanding' && typeof backToCustomerOutstandingZones === 'function') {
            backToCustomerOutstandingZones();
        }

        if (selectedType === 'outstanding-report') {
            if ($('#outstanding-aging-wise-tab').hasClass('active')) {
                $('#outstanding-aging-wise-pane').addClass('show active');
                $('#outstanding-party-wise-pane').removeClass('show active');
                if (typeof backToZoneAgingSummary === 'function') {
                    backToZoneAgingSummary();
                }
                updateFilterVisibility(selectedType);
                loadActiveTabTable('outstanding-aging-wise', true);
                return;
            } else {
                $('#outstanding-party-wise-tab').addClass('active').attr('aria-selected', 'true');
                $('#outstanding-aging-wise-tab').removeClass('active').attr('aria-selected', 'false');
                $('#outstanding-party-wise-pane').addClass('show active');
                $('#outstanding-aging-wise-pane').removeClass('show active');
                updateFilterVisibility(selectedType);
                loadActiveTabTable('outstanding-report', true);
                return;
            }
        }

        updateFilterVisibility(selectedType);
        if (selectedType !== 'order-report') {
            loadActiveTabTable(selectedType, true);
        }
    });

    const initialReportType = $('#report_type_select').val() || 'order-report';
    const initialText = $('#report_type_select option:selected').text();
    if (initialText) {
        $('#active_report_title').html(initialText);
    }
    $('#reportTabsContent > .tab-pane').removeClass('show active');
    $('#' + initialReportType).addClass('show active');
    if (initialReportType === 'order-report') {
        $('#order-list-tab').addClass('active').attr('aria-selected', 'true');
        $('#order-list-pane').addClass('show active');
    }
    if (initialReportType === 'pending-report') {
        $('#pending-product-wise-tab').addClass('active').attr('aria-selected', 'true');
        $('#pending-product-wise-pane').addClass('show active');
    }
    if (initialReportType === 'dispatch-report') {
        $('#dispatch-product-wise-tab').addClass('active').attr('aria-selected', 'true');
        $('#dispatch-product-wise-pane').addClass('show active');
    }
    updateFilterVisibility(initialReportType);
    loadActiveTabTable(initialReportType, true);

    $('#salesMarketingReportForm').on('submit', function(e) {
        e.preventDefault();
        const activeTabId = $('#report_type_select').val() || 'order-report';

        if (activeTabId === 'customer-outstanding' && window.currentCustOutstandingZoneId && $('#custOutstandingBillsWrapper').is(':visible')) {
            window.loadCustomerOutstandingBills();
            return;
        }
        if (activeTabId === 'regular-discount' || activeTabId === 'discount') {
            if (typeof window.initRegularDiscountTable === 'function') {
                window.initRegularDiscountTable();
                return;
            }
        }
        if (activeTabId === 'brandwise-lost-sales') {
            if (typeof renderLostSalesBrandLevel === 'function') {
                renderLostSalesBrandLevel();
                return;
            }
        }
        if (activeTabId === 'comparison-report') {
            if (typeof window.initComparisonReportTable === 'function') {
                window.initComparisonReportTable();
                return;
            }
        }
        if (activeTabId === 'credit-note-comparison-report') {
            if (typeof window.initCreditNoteComparisonReportTable === 'function') {
                window.initCreditNoteComparisonReportTable();
                return;
            }
        }
        if (activeTabId === 'incentive-report') {
            if (currentIncentiveAgentId) {
                loadActiveTabTable('incentive-brand-drilldown', true);
                return;
            }
        }
        if (activeTabId === 'order-report') {
            if ($('#order-product-wise-tab').hasClass('active') || $('#order-product-wise-pane').hasClass('active')) {
                if ($.fn.DataTable.isDataTable('#orderProductWiseTable')) {
                    showReportLoading(true);
                    $('#orderProductWiseTable').DataTable().ajax.reload(function() { showReportLoading(false); }, true);
                } else {
                    loadActiveTabTable('order-product-wise', true);
                }
                return;
            } else if ($('#order-party-wise-tab').hasClass('active') || $('#order-party-wise-pane').hasClass('active')) {
                if ($.fn.DataTable.isDataTable('#orderPartyWiseTable')) {
                    showReportLoading(true);
                    $('#orderPartyWiseTable').DataTable().ajax.reload(function() { showReportLoading(false); }, true);
                } else {
                    loadActiveTabTable('order-party-wise', true);
                }
                return;
            } else {
                if ($.fn.DataTable.isDataTable('#orderReportTable')) {
                    showReportLoading(true);
                    $('#orderReportTable').DataTable().ajax.reload(function() { showReportLoading(false); }, true);
                } else {
                    loadActiveTabTable('order-report', true);
                }
                return;
            }
        }
        if (activeTabId === 'pending-report') {
            const isParty = $('#pending-party-wise-tab').hasClass('active') || $('#pending-party-wise-pane').hasClass('active');
            const targetTableId = isParty ? '#pendingPartyWiseTable' : '#pendingProductWiseTable';
            const targetType = isParty ? 'pending-party-wise' : 'pending-product-wise';
            if ($.fn.DataTable.isDataTable(targetTableId)) {
                showReportLoading(true);
                $(targetTableId).DataTable().ajax.reload(function() { showReportLoading(false); }, true);
            } else {
                loadActiveTabTable(targetType, true);
            }
            return;
        }
        if (activeTabId === 'dispatch-report') {
            const isParty = $('#dispatch-party-wise-tab').hasClass('active') || $('#dispatch-party-wise-pane').hasClass('active');
            const targetTableId = isParty ? '#dispatchPartyWiseTable' : '#dispatchProductWiseTable';
            const targetType = isParty ? 'dispatch-party-wise' : 'dispatch-product-wise';
            if ($.fn.DataTable.isDataTable(targetTableId)) {
                showReportLoading(true);
                $(targetTableId).DataTable().ajax.reload(function() { showReportLoading(false); }, true);
            } else {
                loadActiveTabTable(targetType, true);
            }
            return;
        }
        if (activeTabId === 'outstanding-report') {
            const isAging = $('#outstanding-aging-wise-tab').hasClass('active') || $('#outstanding-aging-wise-pane').hasClass('active');
            if (isAging) {
                if (window.currentAgingZoneId && typeof window.drillDownZoneAging === 'function') {
                    window.drillDownZoneAging(window.currentAgingZoneId, $('#drilldownZoneBreadcrumb').text());
                } else {
                    if ($.fn.DataTable.isDataTable('#zoneAgingSummaryTable')) {
                        showReportLoading(true);
                        $('#zoneAgingSummaryTable').DataTable().ajax.reload(function() { showReportLoading(false); }, true);
                    } else {
                        loadActiveTabTable('outstanding-aging-wise', true);
                    }
                }
            } else {
                if ($.fn.DataTable.isDataTable('#outstandingReportTable')) {
                    showReportLoading(true);
                    $('#outstandingReportTable').DataTable().ajax.reload(function() { showReportLoading(false); }, true);
                } else {
                    loadActiveTabTable('outstanding-report', true);
                }
            }
            return;
        }
        if (activeTabId === 'despatch-report' && typeof backToDespatchMain === 'function') {
            backToDespatchMain();
        }
        const config = tableConfigs[activeTabId];
        if (config && $.fn.DataTable.isDataTable(config.tableId)) {
            const dt = $(config.tableId).DataTable();
            if (dt && dt.ajax && typeof dt.ajax.url === 'function' && dt.ajax.url()) {
                try {
                    showReportLoading(true);
                    dt.ajax.reload(function() { showReportLoading(false); }, true);
                    return;
                } catch (err) {
                    dt.destroy();
                }
            }
        }
        loadActiveTabTable(activeTabId, true);
    });


    var isOrderRootLevel = true;

    window.renderOrderLevel = function() {
        isOrderRootLevel = true;
        $('#orderBreadcrumbs').hide();
        $('#selectedOrderInfoHeader').hide();

        if ($.fn.DataTable.isDataTable('#orderReportTable')) {
            $('#orderReportTable').DataTable().clear().destroy();
        }

        $('#orderReportTheadTr').html(`
            <th class="fw-bold">ORDER NO</th>
            <th class="text-nowrap fw-bold">ORDER DATE</th>
            <th class="fw-bold">CUSTOMER</th>
            <th class="text-center fw-bold">QTY</th>
            <th class="text-center fw-bold">STATUS</th>
        `);
        $('#orderReportTable tfoot').remove();
        $('#orderReportTable').append(`
            <tfoot class="table-light fw-bold">
                <tr>
                    <th colspan="3" class="text-end text-uppercase">Total:</th>
                    <th class="text-center text-primary fw-bold" id="order_report_total_qty">0</th>
                    <th></th>
                </tr>
            </tfoot>
        `);
        $('#orderReportTbody').empty();

        loadActiveTabTable('order-report');
    };

    function decodeHtmlEntities(str) {
        if (!str) return '';
        var txt = document.createElement('textarea');
        txt.innerHTML = str;
        return txt.value;
    }

    function renderOrderItemLevel(soNo, customer, soDate, statusHtml, orderId) {
        isOrderRootLevel = false;

        var cleanSoNo = decodeHtmlEntities(soNo);
        var cleanCustomer = decodeHtmlEntities(customer);

        $('#orderBreadcrumbText').text('Orders > ' + cleanSoNo + ' (' + cleanCustomer + ')');
        $('#orderBreadcrumbs').css('display', 'flex');

        $('#level2SoNo').text(cleanSoNo);
        $('#level2Customer').text(cleanCustomer);
        $('#level2SoDate').text(soDate);
        $('#level2Status').html(statusHtml);
        $('#selectedOrderInfoHeader').show();

        if ($.fn.DataTable.isDataTable('#orderReportTable')) {
            $('#orderReportTable').DataTable().clear().destroy();
        }

        $('#orderReportTheadTr').html(`
            <th class="text-center" style="width: 40px;">#</th>
            <th class="fw-bold">ART NO</th>
            <th class="text-center fw-bold">SIZE</th>
            <th class="text-center fw-bold">SLEEVE</th>
            <th class="text-end fw-bold pe-3">QUANTITY</th>
        `);

        $('#orderReportTable tfoot').remove();
        $('#orderReportTable').append(`
            <tfoot class="table-light fw-bold">
                <tr>
                    <th colspan="4" class="text-end text-uppercase">Total:</th>
                    <th class="text-end text-primary fw-bold pe-3" id="order_item_level_total_qty">0</th>
                </tr>
            </tfoot>
        `);

        $('#orderReportTbody').empty();

        $('#orderReportTable').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: "{{ url('sales_marketing_reports/ajax/order-items') }}",
                type: "GET",
                data: function(d) {
                    d.order_id = orderId;
                    d.so_no = soNo;
                }
            },
            columns: [
                {
                    data: null,
                    className: 'text-center text-muted fw-bold',
                    orderable: false,
                    searchable: false,
                    render: function(data, type, row, meta) {
                        return meta.row + meta.settings._iDisplayStart + 1;
                    }
                },
                { data: 'name', name: 'art_no', className: 'fw-medium text-dark' },
                {
                    data: 'size',
                    name: 'size_id',
                    className: 'text-center',
                    render: function(data) {
                        return '<span class="badge bg-label-secondary rounded-pill">' + (data || '-') + '</span>';
                    }
                },
                {
                    data: 'sleeve',
                    name: 'sleeve',
                    className: 'text-center',
                    render: function(data) {
                        return '<span class="badge bg-label-info rounded-pill">' + (data || '-') + '</span>';
                    }
                },
                { data: 'qty', name: 'qty', className: 'text-end fw-bold pe-3' }
            ],
            footerCallback: function (row, data, start, end, display) {
                var api = this.api();
                var json = api.ajax.json();
                if (json && json.totals) {
                    $('#order_item_level_total_qty').html(json.totals.qty);
                }
            },
            responsive: true,
            paging: true,
            autoWidth: false,
            searching: true,
            ordering: true,
            info: true,
            lengthChange: true,
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            language: {
                emptyTable: '<div class="text-center py-4 text-muted"><i class="ri ri-inbox-line ri-2x d-block mb-1"></i>No items recorded for this order.</div>'
            },
            dom: '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6 d-flex justify-content-center justify-content-md-end"f>>rt<"row"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>'
        });
    }

    // Handle Order Row Click to Drilldown to Items Hierarchy
    $(document).on('click', '#orderReportTable tbody tr', function(e) {
        if (!isOrderRootLevel) return;
        if ($(e.target).is('a, button, input, select')) return;

        const dt = $('#orderReportTable').DataTable();
        const rowData = dt.row(this).data();

        if (rowData) {
            renderOrderItemLevel(
                rowData.so_no_raw,
                rowData.customer_raw,
                rowData.so_date_raw,
                rowData.status_html,
                rowData.order_id || rowData.so_no_raw
            );
        }
    });

    // Order Report Sub-tabs (Order List, Product Wise, Party Wise)
    $(document).on('shown.bs.tab', '#order-list-tab', function() {
        renderOrderLevel();
    });

    $(document).on('shown.bs.tab', '#order-product-wise-tab', function() {
        loadActiveTabTable('order-product-wise', true);
    });

    $(document).on('shown.bs.tab', '#order-party-wise-tab', function() {
        loadActiveTabTable('order-party-wise', true);
    });

    // Pending Orders Sub-tabs (Product Wise vs Party Wise)
    $(document).on('shown.bs.tab', '#pending-product-wise-tab', function() {
        loadActiveTabTable('pending-product-wise', true);
    });

    $(document).on('shown.bs.tab', '#pending-party-wise-tab', function() {
        loadActiveTabTable('pending-party-wise', true);
    });

    // Dispatch Orders Sub-tabs (Product Wise vs Party Wise)
    $(document).on('shown.bs.tab', '#dispatch-product-wise-tab', function() {
        loadActiveTabTable('dispatch-product-wise', true);
    });

    $(document).on('shown.bs.tab', '#dispatch-party-wise-tab', function() {
        loadActiveTabTable('dispatch-party-wise', true);
    });

    // Outstanding Report Sub-tabs (Party Wise vs Aging Wise)
    $(document).on('shown.bs.tab', '#outstanding-party-wise-tab', function() {
        loadActiveTabTable('outstanding-report', true);
    });

    $(document).on('shown.bs.tab', '#outstanding-aging-wise-tab', function() {
        if (typeof backToZoneAgingSummary === 'function') {
            backToZoneAgingSummary();
        }
        loadActiveTabTable('outstanding-aging-wise', true);
    });

    // Reset Button Handler (matches Warehouse Report pattern)
    $(document).on('click', '#btn-reset-report', function(e) {
        e.preventDefault();
        $('#sales_marketing_date_range').val('');
        if ($('#sales_marketing_date_range')[0] && $('#sales_marketing_date_range')[0]._flatpickr) {
            $('#sales_marketing_date_range')[0]._flatpickr.clear();
        }
        $('.start_date').val('');
        $('.end_date').val('');
        $('select[name="customer_id"]').val('').trigger('change');
        $('select[name="agent_id"]').val('').trigger('change');
        $('select[name="brand_id"]').val('').trigger('change');
        $('select[name="invoice_status"]').val('').trigger('change');
        $('select[name="einvoice_status"]').val('').trigger('change');
        $('select[name="gst_filing_status"]').val('').trigger('change');
        $('#comparison_year_filter').val(new Date().getFullYear()).trigger('change.select2');
        const defaultFy = $('#incentive_fy_filter option[selected]').val() || '{{ $currentFyStart . "-" . ($currentFyStart + 1) }}';
        $('#incentive_fy_filter').val(defaultFy).trigger('change.select2');
        $('#incentive_quarter_filter').prop('selectedIndex', 0).trigger('change.select2');
        $('#zone_id_filter').val('').trigger('change.select2');
        if (typeof renderLostSalesBrandLevel === 'function') {
            renderLostSalesBrandLevel();
        }
        renderIncentiveExecutiveLevel();
        $('#salesMarketingReportForm').trigger('submit');
    });

    // Handle Zone Wise Incentive Executive Row Click to Drilldown to Brand Level
    $(document).on('click', '#incentiveReportTable tbody tr', function(e) {
        if ($(e.target).is('a, button, input, select')) return;
        if (!$.fn.DataTable.isDataTable('#incentiveReportTable')) return;

        const dt = $('#incentiveReportTable').DataTable();
        const rowData = dt.row(this).data();

        if (rowData && rowData.agent_id) {
            currentIncentiveAgentId = rowData.agent_id;
            currentIncentiveAgentName = rowData.agent_raw_name || 'Sales Executive';

            $('#incentiveMainLevelContainer').hide();
            $('#incentiveBrandLevelContainer').show();
            $('#incentiveDrilldownExecutiveName').text(currentIncentiveAgentName);
            $('#incentiveBreadcrumbs').css('display', 'inline-flex');

            loadActiveTabTable('incentive-brand-drilldown', true);
        }
    });

    // Handle Back Button from Brand Level to All Executives
    $(document).on('click', '#btnBackToIncentiveLevel', function(e) {
        e.preventDefault();
        renderIncentiveExecutiveLevel();
        loadActiveTabTable('incentive-report', false);
    });

    $(document).on('change', '#incentive_fy_filter, #incentive_quarter_filter, #zone_id_filter, #agent_id_filter', function() {
        if ($('#report_type_select').val() === 'incentive-report') {
            if (currentIncentiveAgentId) {
                loadActiveTabTable('incentive-brand-drilldown', true);
            } else {
                loadActiveTabTable('incentive-report', true);
            }
        }
    });

    // Export Handlers
    function triggerSalesMarketingExport(buttonClass) {
        var targetDt = null;
        var activeReport = $('#report_type_select').val() || 'order-report';

        // Check if on Order Report 3 tabs
        if (activeReport === 'order-report') {
            if ($('#order-product-wise-tab').hasClass('active') || $('#order-product-wise-pane').hasClass('active')) {
                if ($('#orderProductWiseTable').length && $.fn.DataTable.isDataTable('#orderProductWiseTable')) {
                    targetDt = $('#orderProductWiseTable').DataTable();
                }
            } else if ($('#order-party-wise-tab').hasClass('active') || $('#order-party-wise-pane').hasClass('active')) {
                if ($('#orderPartyWiseTable').length && $.fn.DataTable.isDataTable('#orderPartyWiseTable')) {
                    targetDt = $('#orderPartyWiseTable').DataTable();
                }
            } else {
                if ($('#orderReportTable').length && $.fn.DataTable.isDataTable('#orderReportTable')) {
                    targetDt = $('#orderReportTable').DataTable();
                }
            }
        }

        // Check if on Pending Orders dual tabs (Product Wise vs Party Wise)
        if (activeReport === 'pending-report') {
            var isParty = $('#pending-party-wise-tab').hasClass('active') || $('#pending-party-wise-pane').hasClass('active');
            var tableSelector = isParty ? '#pendingPartyWiseTable' : '#pendingProductWiseTable';
            if ($(tableSelector).length && $.fn.DataTable.isDataTable(tableSelector)) {
                targetDt = $(tableSelector).DataTable();
            }
        }

        // Check if on Dispatch Orders dual tabs (Product Wise vs Party Wise)
        if (activeReport === 'dispatch-report') {
            var isParty = $('#dispatch-party-wise-tab').hasClass('active') || $('#dispatch-party-wise-pane').hasClass('active');
            var tableSelector = isParty ? '#dispatchPartyWiseTable' : '#dispatchProductWiseTable';
            if ($(tableSelector).length && $.fn.DataTable.isDataTable(tableSelector)) {
                targetDt = $(tableSelector).DataTable();
            }
        }

        // Otherwise find active visible table inside active tab pane
        if (!targetDt) {
            $('#reportTabsContent > .tab-pane.active').find('table:visible').each(function() {
                if ($.fn.DataTable.isDataTable(this)) {
                    var dt = $(this).DataTable();
                    if (dt.button && dt.button(buttonClass).length) {
                        targetDt = dt;
                        return false;
                    }
                }
            });
        }

        if (!targetDt) {
            $('.tab-pane.active').find('.datatables-products').each(function() {
                if ($.fn.DataTable.isDataTable(this)) {
                    var dt = $(this).DataTable();
                    if (dt.button && dt.button(buttonClass).length) {
                        targetDt = dt;
                        return false;
                    }
                }
            });
        }

        if (!targetDt) {
            $('.tab-pane.active').find('table').each(function() {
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

        var isServerSide = targetDt.settings()[0] && targetDt.settings()[0].oFeatures && targetDt.settings()[0].oFeatures.bServerSide;

        if (isServerSide) {
            var origLen = targetDt.page.len();
            showReportLoading(true);
            targetDt.one('draw', function() {
                showReportLoading(false);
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
        if ($('#report_type_select').val() === 'customer-outstanding' && window.currentCustOutstandingZoneId && $('#custOutstandingBillsWrapper').is(':visible')) {
            window.exportCustOutstandingBillsExcel();
            return;
        }
        triggerSalesMarketingExport('.buttons-excel');
    });
    $('#btn-pdf').on('click', function() {
        if ($('#report_type_select').val() === 'customer-outstanding' && window.currentCustOutstandingZoneId && $('#custOutstandingBillsWrapper').is(':visible')) {
            window.exportCustOutstandingBillsPdf();
            return;
        }
        triggerSalesMarketingExport('.buttons-pdf');
    });
    $('#btn-print').on('click', function() {
        if ($('#report_type_select').val() === 'customer-outstanding' && window.currentCustOutstandingZoneId && $('#custOutstandingBillsWrapper').is(':visible')) {
            window.printCustOutstandingBills();
            return;
        }
        triggerSalesMarketingExport('.buttons-print');
    });

    // GST Filing Checkbox selection & actions
    window.gstSelectAllMatching = false;
    window.gstPendingCount = 0;

    function resetGstSelection() {
        window.gstSelectAllMatching = false;
        $('#gstSelectAll').prop('checked', false);
        $('.gst-invoice-cb').prop('checked', false);
        $('#gstSelectAllPagesBanner').addClass('d-none');
        $('#gstBannerContent').removeClass('d-none');
        $('#gstBannerAllSelectedContent').addClass('d-none');
        updateGstActionButtons();
    }

    function updateGstActionButtons() {
        if (window.gstSelectAllMatching) {
            var count = window.gstPendingCount;
            $('#gstSelectedCount').text(count);
            $('#gstSelectionNotice').show();
            $('#gstSelectionBadge').text(count + ' pending invoice(s) selected (All Pages)');
            $('#btnMarkGstFiled').prop('disabled', count === 0);
            return;
        }

        var selectedCbs = $('.gst-invoice-cb:checked');
        var count = selectedCbs.length;
        $('#gstSelectedCount').text(count);
        
        if (count > 0) {
            $('#gstSelectionNotice').show();
            $('#gstSelectionBadge').text(count + ' invoice(s) selected');
            $('#btnMarkGstFiled').prop('disabled', false);
        } else {
            $('#gstSelectionNotice').hide();
            $('#btnMarkGstFiled').prop('disabled', true);
        }
    }

    $(document).on('change', '#gstSelectAll', function() {
        var isChecked = $(this).is(':checked');
        $('.gst-invoice-cb').prop('checked', isChecked);
        window.gstSelectAllMatching = false;

        var pageCbs = $('.gst-invoice-cb').length;
        if (isChecked && pageCbs > 0 && window.gstPendingCount > pageCbs) {
            $('#gstPageCountText').text(pageCbs);
            $('#gstTotalFilteredPendingCount').text(window.gstPendingCount);
            $('#gstBannerContent').removeClass('d-none');
            $('#gstBannerAllSelectedContent').addClass('d-none');
            $('#gstSelectAllPagesBanner').removeClass('d-none');
        } else {
            $('#gstSelectAllPagesBanner').addClass('d-none');
        }

        updateGstActionButtons();
    });

    $(document).on('click', '#btnSelectAllMatching', function(e) {
        e.preventDefault();
        window.gstSelectAllMatching = true;
        $('#gstBannerContent').addClass('d-none');
        $('#gstAllSelectedPendingCount').text(window.gstPendingCount);
        $('#gstBannerAllSelectedContent').removeClass('d-none');
        updateGstActionButtons();
    });

    $(document).on('click', '#btnClearAllSelection', function(e) {
        e.preventDefault();
        resetGstSelection();
    });

    $(document).on('change', '.gst-invoice-cb', function() {
        if (window.gstSelectAllMatching) {
            window.gstSelectAllMatching = false;
            $('#gstSelectAllPagesBanner').addClass('d-none');
        }
        var total = $('.gst-invoice-cb').length;
        var checked = $('.gst-invoice-cb:checked').length;
        $('#gstSelectAll').prop('checked', total > 0 && total === checked);
        if (total === 0 || total !== checked) {
            $('#gstSelectAllPagesBanner').addClass('d-none');
        }
        updateGstActionButtons();
    });

    // Reset checkboxes on datatable draw
    $(document).on('draw.dt', '#salesGstReportTable', function() {
        resetGstSelection();
    });

    // Handle Mark as Filed
    $(document).on('click', '#btnMarkGstFiled', function() {
        var isSelectAllMatching = window.gstSelectAllMatching ? 1 : 0;
        var ids = [];
        if (!isSelectAllMatching) {
            $('.gst-invoice-cb:checked').each(function() {
                ids.push($(this).val());
            });

            if (ids.length === 0) {
                Swal.fire({ icon: 'warning', title: 'No Invoices Selected', text: 'Please select at least one invoice to mark as GST Filed.' });
                return;
            }
        } else {
            if (!window.gstPendingCount || window.gstPendingCount <= 0) {
                Swal.fire({ icon: 'warning', title: 'No Pending Invoices', text: 'There are no pending invoices to mark as GST Filed.' });
                return;
            }
        }

        var confirmCount = isSelectAllMatching ? window.gstPendingCount : ids.length;
        var confirmMsg = isSelectAllMatching 
            ? 'Are you sure you want to mark all ' + confirmCount + ' pending invoice(s) matching current filters across all pages as GST Filed?' 
            : 'Are you sure you want to mark ' + confirmCount + ' selected invoice(s) as GST Filed?';

        Swal.fire({
            title: 'Mark as GST Filed?',
            text: confirmMsg,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#28a745',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Yes, Mark as Filed'
        }).then(function(result) {
            if (result.isConfirmed) {
                var postData = {
                    _token: "{{ csrf_token() }}",
                    select_all_matching: isSelectAllMatching,
                    action: 'file'
                };

                if (isSelectAllMatching) {
                    var fromVal = $('.start_date').val();
                    var toVal = $('.end_date').val();
                    if (!fromVal || !toVal) {
                        var rangeText = $('#sales_marketing_date_range').val() || '';
                        if (rangeText.indexOf(' to ') !== -1) {
                            var parts = rangeText.split(' to ');
                            fromVal = parts[0].trim();
                            toVal = parts[1].trim();
                        } else if (rangeText.trim()) {
                            fromVal = rangeText.trim();
                            toVal = rangeText.trim();
                        }
                    }
                    postData.from_date = fromVal;
                    postData.to_date = toVal;
                    postData.customer_id = $('select[name="customer_id"]').val();
                    postData.agent_id = $('select[name="agent_id"]').val();
                    postData.invoice_status = $('select[name="invoice_status"]').val();
                    postData.einvoice_status = $('select[name="einvoice_status"]').val();
                    
                    var dt = null;
                    if ($.fn.DataTable.isDataTable('#salesGstReportTable')) {
                        dt = $('#salesGstReportTable').DataTable();
                    } else if (typeof window.reportsDatatables !== 'undefined') {
                        dt = window.reportsDatatables['sales-gst-report'] || window.reportsDatatables['sales-report'];
                    }
                    postData.search = dt ? dt.search() : ($('#salesGstReportTable_filter input').val() || '');
                } else {
                    postData.invoice_ids = ids;
                }

                $.ajax({
                    url: "{{ url('sales_marketing_reports/update_gst_filing') }}",
                    type: 'POST',
                    data: postData,
                    beforeSend: function() {
                        $('#btnMarkGstFiled').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Processing...');
                    },
                    success: function(res) {
                        Swal.fire({ icon: 'success', title: 'Success', text: res.message, timer: 2000, showConfirmButton: false });
                        resetGstSelection();
                        if ($.fn.DataTable.isDataTable('#salesGstReportTable')) {
                            $('#salesGstReportTable').DataTable().ajax.reload(null, false);
                        } else if (typeof window.reportsDatatables !== 'undefined' && window.reportsDatatables['sales-gst-report']) {
                            window.reportsDatatables['sales-gst-report'].ajax.reload(null, false);
                        } else if (typeof window.reportsDatatables !== 'undefined' && window.reportsDatatables['sales-report']) {
                            window.reportsDatatables['sales-report'].ajax.reload(null, false);
                        }
                    },
                    error: function(xhr) {
                        var err = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to update GST filing status.';
                        Swal.fire({ icon: 'error', title: 'Error', text: err });
                    },
                    complete: function() {
                        $('#btnMarkGstFiled').html('<i class="ri ri-checkbox-circle-line me-1"></i> Mark as GST Filed (<span id="gstSelectedCount">0</span>)');
                        updateGstActionButtons();
                    }
                });
            }
        });
    });

    // View GST Filing Details Popup on Click
    $(document).on('click', '.view-gst-info-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        var invNo = $(this).data('inv') || '-';
        var userName = $(this).data('user') || 'Staff';
        var filedDate = $(this).data('date') || '-';

        Swal.fire({
            title: '<h5 class="fw-bold mb-0 text-success"><i class="ri ri-checkbox-circle-line me-1"></i> GST Filing Details</h5>',
            html: `
                <div class="card border shadow-none mt-3 text-start bg-light">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between border-bottom pb-2 mb-2">
                            <span class="text-muted fw-semibold">Invoice No:</span>
                            <span class="fw-bold text-primary">${invNo}</span>
                        </div>
                        <div class="d-flex justify-content-between border-bottom pb-2 mb-2">
                            <span class="text-muted fw-semibold">GST Status:</span>
                            <span class="badge bg-success">Filed</span>
                        </div>
                        <div class="d-flex justify-content-between border-bottom pb-2 mb-2">
                            <span class="text-muted fw-semibold">Filed By:</span>
                            <span class="fw-bold text-dark">${userName}</span>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span class="text-muted fw-semibold">Filing Date & Time:</span>
                            <span class="fw-semibold text-dark">${filedDate}</span>
                        </div>
                    </div>
                </div>
            `,
            confirmButtonText: 'Close',
            confirmButtonColor: '#696cff'
        });
    });

});
</script>
@endsection


