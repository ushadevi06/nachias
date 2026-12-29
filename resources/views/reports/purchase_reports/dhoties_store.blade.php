@extends('layouts.common')
@section('title', 'Dhoties Store Report - ' . env('WEBSITE_NAME'))
@section('content')
<div class="container-xxl section-padding">
    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h4 class="fw-bold mb-0 text-primary">Dhoties Store Report</h4>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ url('/') }}">Dashboard</a></li>
                    <li class="breadcrumb-item">Reports</li>
                    <li class="breadcrumb-item active">Purchase Reports</li>
                </ol>
            </nav>
        </div>
        <div class="d-flex gap-2">
            <button id="btn-excel" class="btn btn-outline-primary btn-sm rounded-pill"><i class="ri ri-file-excel-line me-1"></i> Excel</button>
            <button id="btn-pdf" class="btn btn-outline-danger btn-sm rounded-pill"><i class="ri ri-file-pdf-line me-1"></i> PDF</button>
            <button id="btn-print" class="btn btn-primary btn-sm rounded-pill px-3"><i class="ri ri-printer-line me-1"></i> Print</button>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4 premium-filter-card">
        <div class="card-body py-4">
            <form id="dhotiesReportForm" class="row g-3 align-items-end" method="GET" action="{{ url('purchase_reports/dhoties') }}">
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-primary"><i class="ri ri-file-chart-line me-1"></i>Select Report Type</label>
                    <select class="form-select select2" id="report_type_select" name="report_type">
                        <option value="po-report" selected>📋 PO Supplier Wise</option>
                        <option value="stock-report">📦 Stock Report</option>
                        <option value="ageing-report">⏳ Stock Ageing</option>
                        <option value="cost-report">💰 Average Cost</option>
                        <option value="consumption-report">📊 Average Consumption</option>
                        <option value="minstock-report">⚠️ Minimum Stock</option>
                        <option value="return-report">🔄 Return Goods</option>
                        <option value="performance-report">⭐ Supplier Performance</option>
                        <option value="supplier-outstanding">💳 Supplier Outstanding</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted">Brand</label>
                    <select class="form-select select2" name="brand_id" id="brand_id" data-placeholder="Select Brand">
                        <option value=""></option>
                        @if(isset($brands))
                            @foreach($brands as $brand)
                                <option value="{{ $brand->id }}" {{ request('brand_id') == $brand->id ? 'selected' : '' }}>{{ $brand->brand_name }}</option>
                            @endforeach
                        @endif
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-muted">Date Range</label>
                    <input type="text" class="form-control report_date_range" id="dhoties_store_date_range" placeholder="DD-MM-YYYY to DD-MM-YYYY" value="{{ (request('from_date') && request('to_date')) ? (request('from_date') == request('to_date') ? request('from_date') : request('from_date') . ' to ' . request('to_date')) : (request('from_date') ?? '') }}">
                    <input type="hidden" class="start_date" name="from_date" value="{{ request('from_date') }}">
                    <input type="hidden" class="end_date" name="to_date" value="{{ request('to_date') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-muted">Supplier</label>
                    <select class="form-select select2" name="supplier_id" id="supplier_id" data-placeholder="Select Supplier">
                        <option value=""></option>
                        @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" {{ request('supplier_id') == $supplier->id ? 'selected' : '' }}>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-1 col-xl-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm rounded-pill w-50 px-2" style="min-height: 38px;" title="Search">
                        <i class="ri ri-search-line me-1"></i>
                    </button>
                    <button type="button" id="btn-reset-filters" class="btn btn-light btn-sm rounded-pill w-50 px-2 border" style="min-height: 38px;" title="Reset">
                        <i class="ri ri-refresh-line me-1"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0 premium-content-card">
        <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
            <h5 class="fw-bold mb-0 text-dark" id="active_report_title">📋 PO Supplier Wise</h5>
        </div>
        <div class="card-body py-4">
            <div class="tab-content" id="reportTabsContent">
                <div class="tab-pane fade show active" id="po-report" role="tabpanel">
                    @include('reports.purchase_reports._po_supplier_wise', ['qtyLabel' => 'Qty'])
                </div>
                <div class="tab-pane fade" id="stock-report" role="tabpanel">
                    @include('reports.purchase_reports._stock_report', ['isFabric' => false, 'storeCategoryId' => 7, 'storeLabel' => 'Dhoties Store'])
                </div>
                <div class="tab-pane fade" id="ageing-report" role="tabpanel">
                    @include('reports.purchase_reports._ageing_report', ['isFabric' => false])
                </div>
                <div class="tab-pane fade" id="cost-report" role="tabpanel">
                    @include('reports.purchase_reports._cost_report')
                </div>
                <div class="tab-pane fade" id="consumption-report" role="tabpanel">
                    @include('reports.purchase_reports._accessories_consumption_report')
                </div>
                <div class="tab-pane fade" id="minstock-report" role="tabpanel">
                    @include('reports.purchase_reports._minstock_report', ['isFabric' => false])
                </div>
                <div class="tab-pane fade" id="return-report" role="tabpanel">
                    @include('reports.purchase_reports._return_report', ['isFabric' => false])
                </div>
                <div class="tab-pane fade" id="performance-report" role="tabpanel">
                    @include('reports.purchase_reports._supplier_performance')
                </div>
                <div class="tab-pane fade" id="supplier-outstanding" role="tabpanel">
                    @include('reports.purchase_reports._supplier_outstanding', ['storeCategoryId' => 7, 'storeLabel' => 'Dhoties Store'])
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
</style>
@endsection

@section('scripts')
<script>
$.extend(true, $.fn.dataTable.defaults, {
    processing: true,
    buttons: [
        {
            extend: 'excel',
            className: 'buttons-excel d-none',
            footer: true,
            title: function() {
                var title = $('#active_report_title').text().trim();
                return title ? 'Dhoties Store - ' + title : 'Dhoties Store Report';
            },
            exportOptions: {
                columns: ':visible:not(.no-export)'
            }
        },
        {
            extend: 'pdf',
            className: 'buttons-pdf d-none',
            footer: true,
            title: function() {
                var title = $('#active_report_title').text().trim();
                return title ? 'Dhoties Store - ' + title : 'Dhoties Store Report';
            },
            orientation: 'landscape',
            pageSize: 'A4',
            exportOptions: {
                columns: ':visible:not(.no-export)'
            }
        },
        {
            extend: 'print',
            className: 'buttons-print d-none',
            footer: true,
            title: function() {
                var title = $('#active_report_title').text().trim();
                return title ? 'Dhoties Store - ' + title : 'Dhoties Store Report';
            },
            exportOptions: {
                columns: ':visible:not(.no-export)'
            }
        }
    ]
});

$(document).ready(function() {
    $('#report_type_select').on('change', function() {
        let targetTabId = $(this).val();
        let selectedText = $(this).find('option:selected').text();
        $('#active_report_title').html(selectedText);

        $('.tab-pane').removeClass('show active');
        $('#' + targetTabId).addClass('show active');

        let activeTable = $('#' + targetTabId).find('table').first();
        if (activeTable.length && $.fn.DataTable.isDataTable(activeTable[0])) {
            let dt = activeTable.DataTable();
            if (dt && dt.ajax && typeof dt.ajax.reload === 'function' && dt.ajax.url()) {
                dt.ajax.reload();
            }
        }
    });

    $('#dhotiesReportForm').on('submit', function(e) {
        e.preventDefault();
        let currentTabId = $('#report_type_select').val() || $('.tab-pane.active').attr('id');

        const submitBtn = $(this).find('button[type="submit"]');
        const origHtml = submitBtn.html();
        submitBtn.html('<span class="spinner-border spinner-border-sm"></span>').prop('disabled', true);

        if (typeof renderPoSupplierLevel === 'function') {
            renderPoSupplierLevel();
        }
        if (typeof renderStockLevel1 === 'function') {
            renderStockLevel1();
        }

        let activeTable = $('#' + currentTabId).find('table').first();
        if (activeTable.length && $.fn.DataTable.isDataTable(activeTable[0])) {
            let dt = activeTable.DataTable();
            if (dt && dt.ajax && typeof dt.ajax.reload === 'function' && dt.ajax.url()) {
                dt.ajax.reload(function() {
                    submitBtn.html(origHtml).prop('disabled', false);
                }, false);
                return;
            }
        }
        submitBtn.html(origHtml).prop('disabled', false);
    });

    $('#btn-reset-filters').on('click', function(e) {
        e.preventDefault();
        $('#dhoties_store_date_range').val('');
        if ($('#dhoties_store_date_range')[0] && $('#dhoties_store_date_range')[0]._flatpickr) {
            $('#dhoties_store_date_range')[0]._flatpickr.clear();
        }
        $('.start_date, .end_date').val('');
        $('#supplier_id, select[name="supplier_id"]').val('').trigger('change.select2');
        $('#brand_id, select[name="brand_id"]').val('').trigger('change.select2');

        let currentTabId = $('#report_type_select').val() || $('.tab-pane.active').attr('id');
        let activeTab = $('#' + currentTabId);
        activeTab.find('.dataTables_filter input').val('');

        let activeTable = activeTab.find('table').first();
        if (activeTable.length && $.fn.DataTable.isDataTable(activeTable[0])) {
            activeTable.DataTable().search('');
        }
        $('#dhotiesReportForm').trigger('submit');
    });

    function triggerDhotiesExport(buttonClass, $triggerBtn) {
        var $activeTab = $('.tab-pane.active');
        if (!$activeTab.length) {
            $activeTab = $('#' + $('#report_type_select').val());
        }

        var targetDt = null;
        var tables = $activeTab.find('table:visible');
        if (!tables.length) {
            tables = $activeTab.find('.table:visible, table');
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
            tables.each(function() {
                if ($.fn.DataTable.isDataTable(this)) {
                    targetDt = $(this).DataTable();
                    return false;
                }
            });
        }

        if (!targetDt) {
            alert('Please wait for the report table to finish loading.');
            return;
        }

        var $btn = $triggerBtn;
        var origHtml = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Exporting...');

        var info = targetDt.page.info();
        if (info && info.recordsDisplay > info.length && info.length !== -1) {
            var origLen = info.length;
            targetDt.one('draw.dt', function() {
                try {
                    if (targetDt.button && targetDt.button(buttonClass).length) {
                        targetDt.button(buttonClass).trigger();
                    }
                } finally {
                    $btn.prop('disabled', false).html(origHtml);
                }
                setTimeout(function() {
                    targetDt.page.len(origLen).draw();
                }, 300);
            });
            targetDt.page.len(-1).draw();
        } else {
            try {
                if (targetDt.button && targetDt.button(buttonClass).length) {
                    targetDt.button(buttonClass).trigger();
                }
            } finally {
                $btn.prop('disabled', false).html(origHtml);
            }
        }
    }

    $('#btn-excel').on('click', function(e) {
        e.preventDefault();
        let currentTabId = $('#report_type_select').val() || $('.tab-pane.active').attr('id');
        if (currentTabId === 'stock-report') {
            let brandId = $('select[name="brand_id"]').val() || '';
            let fromDate = $('.start_date').val() || '';
            let toDate = $('.end_date').val() || '';
            let supplierId = $('select[name="supplier_id"]').val() || '';
            let search = $('.datatables-stock_filter input').val() || '';

            let exportUrl = "{{ url('purchase_reports/dhoties') }}?export=dhoties-stock-excel"
                + "&brand_id=" + encodeURIComponent(brandId)
                + "&from_date=" + encodeURIComponent(fromDate)
                + "&to_date=" + encodeURIComponent(toDate)
                + "&supplier_id=" + encodeURIComponent(supplierId)
                + "&search=" + encodeURIComponent(search);
            window.location.href = exportUrl;
            return;
        }
        if (currentTabId === 'supplier-outstanding' && $('#supOutstandingBillsWrapper').is(':visible')) {
            window.exportSupplierOutstandingExcel();
            return;
        }
        triggerDhotiesExport('.buttons-excel', $(this));
    });

    $('#btn-pdf').on('click', function(e) {
        e.preventDefault();
        let activeTabId = $('#report_type_select').val() || $('.tab-pane.active').attr('id');
        if (activeTabId === 'stock-report' && !$('#accBrandItemsContainer').is(':visible') && !$('#accDrilldownContainer').is(':visible')) {
            let brandId = $('select[name="brand_id"]').val() || '';
            let fromDate = $('.start_date').val() || '';
            let toDate = $('.end_date').val() || '';
            let supplierId = $('select[name="supplier_id"]').val() || '';
            let search = $('.datatables-stock_filter input').val() || '';

            let pdfUrl = "{{ url('purchase_reports/dhoties') }}?export=dhoties-stock-pdf"
                + "&brand_id=" + encodeURIComponent(brandId)
                + "&from_date=" + encodeURIComponent(fromDate)
                + "&to_date=" + encodeURIComponent(toDate)
                + "&supplier_id=" + encodeURIComponent(supplierId)
                + "&search=" + encodeURIComponent(search);
            window.location.href = pdfUrl;
            return;
        }
        if (activeTabId === 'supplier-outstanding' && $('#supOutstandingBillsWrapper').is(':visible')) {
            window.exportSupplierOutstandingPdf();
            return;
        }
        triggerDhotiesExport('.buttons-pdf', $(this));
    });

    $('#btn-print').on('click', function(e) {
        e.preventDefault();
        let activeTabId = $('#report_type_select').val() || $('.tab-pane.active').attr('id');
        if (activeTabId === 'supplier-outstanding' && $('#supOutstandingBillsWrapper').is(':visible')) {
            window.printSupplierOutstandingBills();
            return;
        }
        triggerDhotiesExport('.buttons-print', $(this));
    });
});
</script>
@endsection
