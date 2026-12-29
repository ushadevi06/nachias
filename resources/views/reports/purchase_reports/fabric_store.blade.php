@extends('layouts.common')
@section('title', 'Fabric Store Report - ' . env('WEBSITE_NAME'))
@section('content')
<div class="container-xxl section-padding">
    <!-- Header Section -->
    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h4 class="fw-bold mb-0 text-primary">Fabric Store Report</h4>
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

    <!-- Global Filter Card -->
    <div class="card shadow-sm border-0 mb-4 premium-filter-card">
        <div class="card-body py-4">
            <form id="fabricReportForm" class="row g-3 align-items-end" method="GET" action="{{ url('purchase_reports/fabric') }}">
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-primary"><i class="ri-file-chart-line me-1"></i>Select Report Type</label>
                    <select class="form-select select2" id="report_type_select" name="report_type">
                        <option value="po-report" selected>📋 PO Supplier Wise</option>
                        <option value="stock-report">📦 Stock Report</option>
                        <option value="ageing-report">⏳ Stock Ageing</option>
                        <option value="consumption-report">📊 Average Consumption</option>
                        <option value="minstock-report">⚠️ Fabric Minimum Stock</option>
                        <option value="brandwise-minstock-report">🏷️ Brandwise Minimum Stock</option>
                        <option value="return-report">🔄 Return Goods</option>
                        <option value="performance-report">⭐ Supplier Performance</option>
                        <option value="casino-po-report">🏷️ Casino Purchase Order Report</option>
                        <option value="supplier-outstanding">💳 Supplier Outstanding</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted">Brand</label>
                    <select class="form-select select2" name="brand_id" id="brand_id" data-placeholder="Select Brand">
                        <option value=""></option>
                        @if(isset($brands))
                            @foreach($brands as $brand)
                                @php
                                    $isSelected = false;
                                    if (request()->has('brand_id') && request('brand_id') == $brand->id) {
                                        $isSelected = true;
                                    } elseif (request('report_type') === 'brandwise-minstock-report' && !request()->has('brand_id')) {
                                        if (stripos($brand->brand_name, 'CASINO DHOTI') !== false || stripos($brand->brand_name, 'CASINO') !== false) {
                                            $isSelected = true;
                                        }
                                    }
                                @endphp
                                <option value="{{ $brand->id }}" {{ $isSelected ? 'selected' : '' }}>{{ $brand->brand_name }}</option>
                            @endforeach
                        @endif
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-muted">Date Range</label>
                    <input type="text" class="form-control report_date_range" id="fabric_store_date_range" placeholder="DD-MM-YYYY to DD-MM-YYYY" value="{{ (request('from_date') && request('to_date')) ? (request('from_date') == request('to_date') ? request('from_date') : request('from_date') . ' to ' . request('to_date')) : (request('from_date') ?? '') }}">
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
                <div class="col-md-2" id="ageing_style_filter_wrapper" style="{{ request('report_type') === 'ageing-report' ? '' : 'display: none;' }}">
                    <label class="form-label small fw-bold text-muted">Style</label>
                    <select class="form-select select2" name="style_id" id="style_id" data-placeholder="Select Style">
                        <option value=""></option>
                        @if(isset($styles))
                            @foreach($styles as $style)
                                <option value="{{ $style->id }}" {{ request('style_id') == $style->id ? 'selected' : '' }}>{{ $style->style_name }}</option>
                            @endforeach
                        @endif
                    </select>
                </div>
                <div class="col-12 col-md-1 col-xl-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm rounded-pill w-50 px-2" style="min-height: 38px;">
                        <i class="ri ri-search-line me-1"></i>
                    </button>
                    <button type="button" id="btn-reset-filters" class="btn btn-light btn-sm rounded-pill w-50 px-2" style="min-height: 38px;">
                        <i class="ri ri-refresh-line me-1"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Content Card -->
    <div class="card shadow-sm border-0 premium-content-card">
        <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
            <h5 class="fw-bold mb-0 text-dark" id="active_report_title">📋 PO Supplier Wise</h5>
        </div>
        <div class="card-body py-4">
            @php
                $fabricTabs = [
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
                $initialTab = array_key_exists(request('report_type'), $fabricTabs) ? request('report_type') : 'po-report';
            @endphp
            <div class="tab-content" id="reportTabsContent">
                @foreach($fabricTabs as $tabKey => [$tabView, $tabData])
                    <div class="tab-pane fade {{ $tabKey === $initialTab ? 'show active' : '' }}" id="{{ $tabKey }}" role="tabpanel" data-loaded="{{ $tabKey === $initialTab ? '1' : '0' }}">
                        @if($tabKey === $initialTab)
                            @include($tabView, $tabData)
                        @endif
                    </div>
                @endforeach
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
        background-color: #f8fafc;
        border-top: none;
        border-bottom: 2px solid #e2e8f0;
        text-transform: uppercase;
        font-size: 0.7rem;
        letter-spacing: 0.05em;
        font-weight: 700;
        color: #475569;
        padding: 1rem 0.75rem;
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

    .badge.bg-label-primary { background: #dbeafe; color: #1e40af; }
    .badge.bg-label-success { background: #dcfce7; color: #166534; }
    .badge.bg-label-info { background: #e0f2fe; color: #0369a1; }
    .badge.bg-label-warning { background: #fef9c3; color: #854d0e; }
    .badge.bg-label-danger { background: #fee2e2; color: #991b1b; }
</style>
@endsection

@section('scripts')
<script>
var seenFooterNodes = [];
var footerColspans = [];

function getExcelColumnLetter(colIdx) {
    var str = '';
    while (colIdx >= 0) {
        str = String.fromCharCode((colIdx % 26) + 65) + str;
        colIdx = Math.floor(colIdx / 26) - 1;
    }
    return str;
}

function customizeStockReportPdf(doc) {
    var currentTabId = $('#report_type_select').val() || $('.tab-pane.active').attr('id');
    if (currentTabId === 'consumption-report') {
        doc.pageMargins = [14, 14, 14, 14];
        doc.defaultStyle = doc.defaultStyle || {};
        doc.defaultStyle.fontSize = 7;

        if (doc.styles && doc.styles.tableHeader) {
            doc.styles.tableHeader.fontSize = 7;
            doc.styles.tableHeader.fillColor = '#1e3a5f';
            doc.styles.tableHeader.color = '#ffffff';
        }
        if (doc.styles && doc.styles.tableFooter) {
            doc.styles.tableFooter.fontSize = 7;
            doc.styles.tableFooter.fillColor = '#1e3a5f';
            doc.styles.tableFooter.color = '#ffffff';
        }

        var fromDate = $('.start_date').val() || '';
        var toDate = $('.end_date').val() || '';
        var periodLabel = (fromDate && toDate) ? (fromDate + ' to ' + toDate) : (fromDate ? ('From ' + fromDate) : (toDate ? ('Up to ' + toDate) : 'All Dates'));
        var brandText = $('select[name="brand_id"] option:selected').text().trim() || 'All Brands';
        var supplierText = $('select[name="supplier_id"] option:selected').text().trim() || 'All Suppliers';

        doc.content.splice(1, 0, {
            text: 'Period: ' + periodLabel + '  |  Brand: ' + brandText + '  |  Supplier: ' + supplierText,
            fontSize: 7.5,
            color: '#475569',
            alignment: 'center',
            margin: [0, 0, 0, 6]
        });

        for (var i = 0; i < doc.content.length; i++) {
            if (doc.content[i] && doc.content[i].table && doc.content[i].table.body && doc.content[i].table.body.length > 0) {
                var colCount = doc.content[i].table.body[0].length;
                if (colCount === 14) {
                    doc.content[i].table.widths = ['3%', '7%', '8%', '9%', '6%', '8%', '6%', '6%', '8%', '9%', '7%', '8%', '7%', '8%'];
                    doc.content[i].layout = {
                        hLineWidth: function() { return 0.5; },
                        vLineWidth: function() { return 0.5; },
                        hLineColor: function() { return '#cbd5e1'; },
                        vLineColor: function() { return '#cbd5e1'; },
                        paddingLeft: function() { return 3; },
                        paddingRight: function() { return 3; },
                        paddingTop: function() { return 3; },
                        paddingBottom: function() { return 3; }
                    };
                }
                break;
            }
        }
        return;
    }
    if (currentTabId === 'stock-report' && window.lastStockHighlights) {
        var h = window.lastStockHighlights;
        var hasMover = (h.top_mover.inward_label !== 'No inward' || h.top_mover.outward_label !== 'No outward');
        var moverLine = hasMover
            ? [
                { text: '• Top Movers (Period): ', bold: true },
                'Inward: ', { text: h.top_mover.inward_label, bold: true }, ' (' + h.top_mover.inward_value + ') | ',
                'Outward: ', { text: h.top_mover.outward_label, bold: true }, ' (' + h.top_mover.outward_value + ').'
              ]
            : [
                { text: '• Width Share: ', bold: true },
                h.width_split
              ];

        doc.content.push({
            margin: [0, 12, 0, 0],
            table: {
                widths: ['*'],
                body: [[{
                    margin: [8, 6, 8, 6],
                    stack: [
                        { text: 'Executive Key Highlights', bold: true, fontSize: 10, color: '#0f172a', margin: [0, 0, 0, 5] },
                        { text: [{ text: '• Top Stock Brand: ', bold: true }, { text: h.top_stock.label, bold: true }, ' is #1 with ', { text: h.top_stock.value, bold: true }, ' (' + h.top_stock.sub + ').'], fontSize: 8.5, color: '#334155', margin: [0, 0, 0, 3] },
                        { text: [{ text: '• Highest Stock Value: ', bold: true }, { text: h.top_value.label, bold: true }, ' leads at ', { text: h.top_value.value, bold: true }, ' (' + h.top_value.sub + ').'], fontSize: 8.5, color: '#334155', margin: [0, 0, 0, 3] },
                        { text: [{ text: '• Shirt Capacity (Average Shirts): ', bold: true }, { text: h.top_shirts.label, bold: true }, ' can yield ', { text: h.top_shirts.value, bold: true }, ' (' + h.top_shirts.sub + ').'], fontSize: 8.5, color: '#334155', margin: [0, 0, 0, 3] },
                        { text: moverLine, fontSize: 8.5, color: '#334155' }
                    ]
                }]]
            },
            layout: {
                hLineWidth: function() { return 0.75; },
                vLineWidth: function() { return 0.75; },
                hLineColor: function() { return '#94a3b8'; },
                vLineColor: function() { return '#94a3b8'; }
            }
        });
    }
}

function formatReportBodyCell(data, row, column, node) {
    if (node) {
        var $node = $(node);
        var splitItems = $node.find('.style-split-item');
        if (splitItems.length) {
            var totalText = $node.children().first().text().trim();
            var lines = [];
            splitItems.each(function() {
                lines.push($(this).text().trim());
            });
            return totalText + '\n' + lines.join('\n');
        }
    }
    if (typeof data === 'string') {
        var temp = $('<div>').html(data);
        temp.find('.no-export, .d-none, button, i, script').remove();
        var splitItems = temp.find('.style-split-item');
        if (splitItems.length) {
            var totalText = temp.children().first().text().trim();
            var lines = [];
            splitItems.each(function() {
                lines.push($(this).text().trim());
            });
            return totalText + '\n' + lines.join('\n');
        }
        return temp.text().trim();
    }
    return data;
}

function formatReportFooterCell(data, columnIdx, node) {
    if (columnIdx === 0) {
        seenFooterNodes = [];
        footerColspans = [];
    }
    if (node) {
        var colspan = parseInt($(node).attr('colspan') || 1, 10);
        if (seenFooterNodes.indexOf(node) !== -1) {
            return '';
        }
        seenFooterNodes.push(node);
        if (colspan > 1) {
            footerColspans.push({
                startCol: columnIdx,
                endCol: columnIdx + colspan - 1
            });
        }
    }
    if (typeof data === 'string') {
        var temp = $('<div>').html(data);
        temp.find('.no-export, .d-none, button, i, script').remove();
        return temp.text().trim();
    }
    return data;
}

function customizeReportExcel(xlsx) {
    var sheet = xlsx.xl.worksheets['sheet1.xml'];
    var $lastRow = $('row:last', sheet);
    var rowNum = $lastRow.attr('r');

    if (rowNum && footerColspans && footerColspans.length > 0) {
        var $mergeCells = $('mergeCells', sheet);
        if (!$mergeCells.length) {
            $('sheetData', sheet).after('<mergeCells count="0"/>');
            $mergeCells = $('mergeCells', sheet);
        }
        footerColspans.forEach(function (span) {
            var startRef = getExcelColumnLetter(span.startCol) + rowNum;
            var endRef = getExcelColumnLetter(span.endCol) + rowNum;
            var mergeEl = xlsx.xl.worksheets['sheet1.xml'].createElement('mergeCell');
            mergeEl.setAttribute('ref', startRef + ':' + endRef);
            $mergeCells[0].appendChild(mergeEl);
        });
        $mergeCells.attr('count', $mergeCells.find('mergeCell').length);
    }
}

$.extend(true, $.fn.dataTable.defaults, {
    processing: true,
    buttons: [
        {
            extend: 'excel',
            className: 'buttons-excel d-none',
            footer: true,
            title: function () {
                var title = $('#active_report_title').text().trim() || 'Fabric Store Report';
                return title.replace(/[^\w\s\-_]/gi, '').trim();
            },
            exportOptions: {
                columns: ':visible:not(.no-export)',
                format: {
                    body: formatReportBodyCell,
                    footer: formatReportFooterCell
                }
            },
            customize: customizeReportExcel
        },
        {
            extend: 'pdf',
            className: 'buttons-pdf d-none',
            footer: true,
            title: function () {
                var title = $('#active_report_title').text().trim() || 'Fabric Store Report';
                return title.replace(/[^\w\s\-_]/gi, '').trim();
            },
            orientation: 'landscape',
            pageSize: 'A4',
            exportOptions: {
                columns: ':visible:not(.no-export)',
                format: {
                    body: formatReportBodyCell,
                    footer: formatReportFooterCell
                }
            },
            customize: customizeStockReportPdf
        },
        {
            extend: 'print',
            className: 'buttons-print d-none',
            footer: true,
            title: function () {
                var title = $('#active_report_title').text().trim() || 'Fabric Store Report';
                return title.replace(/[^\w\s\-_]/gi, '').trim();
            },
            exportOptions: {
                columns: ':visible:not(.no-export)',
                format: {
                    body: formatReportBodyCell,
                    footer: formatReportFooterCell
                }
            }
        }
    ]
});

$(document).ready(function() {
    function fetchReport() {
        const form = $('#fabricReportForm');
        const submitBtn = form.find('button[type="submit"]');
        const originalBtnHtml = submitBtn.html();

        // submitBtn.html('<span class="spinner-border spinner-border-sm me-1"></span> Searching...').prop('disabled', true);
        $('.tab-content').css('opacity', '0.6');

        $.ajax({
            url: form.attr('action'),
            method: 'GET',
            data: form.serialize() + '&fetch_report=1',
            dataType: 'json',
            success: function(response) {
                $.each(response, function(tabId, html) {
                    const targetTab = $('#' + tabId);
                    if (targetTab.length) {
                        targetTab.html(html);
                    }
                });
            },
            error: function() {
                alert('An error occurred while fetching the report data. Please try again.');
            },
            complete: function() {
                submitBtn.html(originalBtnHtml).prop('disabled', false);
                $('.tab-content').css('opacity', '1');
            }
        });
    }

    function loadTabReport(targetTabId) {
        const $targetTab = $('#' + targetTabId);
        if (!$targetTab.length) return;

        $.ajax({
            url: $('#fabricReportForm').attr('action'),
            method: 'GET',
            data: $('#fabricReportForm').serialize() + '&fetch_report=1&tab=' + encodeURIComponent(targetTabId),
            dataType: 'json',
            success: function(response) {
                if (response && response[targetTabId] !== undefined) {
                    $targetTab.html(response[targetTabId]).attr('data-loaded', '1');
                }
            },
            error: function() {
                $targetTab.html('<div class="alert alert-danger m-3">Failed to load report. Please try again.</div>');
            }
        });
    }

    $('#report_type_select').on('change', function() {
        let targetTabId = $(this).val();
        let selectedText = $(this).find('option:selected').text();
        $('#active_report_title').html(selectedText);

        if (targetTabId === 'ageing-report') {
            $('#ageing_style_filter_wrapper').show();
        } else {
            $('#ageing_style_filter_wrapper').hide();
            $('#style_id').val('').trigger('change.select2');
        }

        $('.tab-pane').removeClass('show active');
        $('#' + targetTabId).addClass('show active');

        if ($('#' + targetTabId).attr('data-loaded') !== '1') {
            loadTabReport(targetTabId);
            return;
        }

        if (typeof window.backToBrandwiseReport === 'function') {
            window.backToBrandwiseReport();
        }

        if (targetTabId === 'supplier-outstanding' && typeof window.backToSupplierOutstandingSummary === 'function') {
            window.backToSupplierOutstandingSummary();
        }

        if (targetTabId === 'brandwise-minstock-report') {
            if (typeof window.loadBrandwiseMinStockTable === 'function') {
                window.loadBrandwiseMinStockTable();
            }
            return;
        }

        if (typeof renderStockLevel1 === 'function') {
            renderStockLevel1();
        }

        let activeTable = $('#' + targetTabId).find('table').first();
        if (activeTable.length && $.fn.DataTable.isDataTable(activeTable[0])) {
            let dt = activeTable.DataTable();
            if (dt && dt.ajax && typeof dt.ajax.reload === 'function' && dt.ajax.url()) {
                dt.ajax.reload();
            }
        }
    });

    $('#fabricReportForm').on('submit', function(e) {
        e.preventDefault();
        let currentTabId = $('#report_type_select').val() || $('.tab-pane.active').attr('id');

        const submitBtn = $(this).find('button[type="submit"]');
        const origHtml = submitBtn.html();
        submitBtn.html('<span class="spinner-border spinner-border-sm"></span>').prop('disabled', true);

        if (typeof window.backToBrandwiseReport === 'function') {
            window.backToBrandwiseReport();
        }

        if (currentTabId === 'brandwise-minstock-report') {
            if (typeof window.loadBrandwiseMinStockTable === 'function') {
                window.loadBrandwiseMinStockTable();
            }
            submitBtn.html(origHtml).prop('disabled', false);
            return;
        }

        if (typeof renderPoSupplierLevel === 'function') {
            renderPoSupplierLevel();
        }

        if (typeof renderStockLevel1 === 'function') {
            renderStockLevel1();
        }

        if (currentTabId === 'supplier-outstanding' && $('#supOutstandingBillsWrapper').is(':visible') && typeof window.loadSupplierOutstandingBills === 'function') {
            window.loadSupplierOutstandingBills(true);
            submitBtn.html(origHtml).prop('disabled', false);
            return;
        }

        if (currentTabId === 'casino-po-report' && $('#casinoDrilldownContainer').is(':visible') && $.fn.DataTable.isDataTable('#casinoDrilldownTable')) {
            $('#casinoDrilldownTable').DataTable().ajax.reload(function() {
                submitBtn.html(origHtml).prop('disabled', false);
            }, false);
            return;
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
        if (typeof window.backToBrandwiseReport === 'function') {
            window.backToBrandwiseReport();
        }
        if (typeof window.backToSupplierOutstandingSummary === 'function') {
            window.backToSupplierOutstandingSummary();
        }
        $('#fabric_store_date_range').val('');
        if ($('#fabric_store_date_range')[0] && $('#fabric_store_date_range')[0]._flatpickr) {
            $('#fabric_store_date_range')[0]._flatpickr.clear();
        }
        $('.start_date, .end_date').val('');
        $('#supplier_id, #brand_id, #style_id').val('').trigger('change.select2');
        $('#brandwise_search_input').val('');

        let currentTabId = $('#report_type_select').val() || $('.tab-pane.active').attr('id');
        let activeTab = $('#' + currentTabId);
        activeTab.find('.dataTables_filter input').val('');

        let activeTable = activeTab.find('table').first();
        if (activeTable.length && $.fn.DataTable.isDataTable(activeTable[0])) {
            let dt = activeTable.DataTable();
            dt.search('');
        }

        $('#fabricReportForm').trigger('submit');
    });

    function printBrandwiseReportWindow() {
        let printContents = document.querySelector('.brandwise-table-container');
        if (!printContents) {
            window.print();
            return;
        }
        let brandText = $('select[name="brand_id"] option:selected').text().trim() || 'Brandwise';
        let printWin = window.open('', '_blank', 'width=1200,height=800');
        if (!printWin) {
            window.print();
            return;
        }
        printWin.document.write('<!DOCTYPE html><htm' + 'l><he' + 'ad><title>Brandwise Minimum Stock Report - ' + brandText + '</ti' + 'tle>');
        printWin.document.write('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">');
        printWin.document.write('<style>@page { size: landscape; margin: 8mm; } body { font-family: sans-serif; font-size: 9px; padding: 10px; color: #1e293b; } table { width: 100%; border-collapse: collapse; font-size: 8.5px; } th, td { border: 1px solid #999 !important; padding: 3px 4px !important; text-align: center; vertical-align: middle; } th { background-color: #f1f5f9 !important; font-weight: bold; } .bg-fs-header { background-color: #cbd5e1 !important; } .bg-hs-header { background-color: #e2e8f0 !important; } .bg-gross-header { background-color: #94a3b8 !important; color: #fff !important; } .bg-tl-header { background-color: #cbd5e1 !important; } .text-start { text-align: left !important; } .text-end { text-align: right !important; } .badge.bg-danger { background: #dc3545 !important; color: #fff !important; padding: 1px 3px; border-radius: 3px; font-weight: bold; }</style>');
        printWin.document.write('</he' + 'ad><bo' + 'dy>');
        printWin.document.write('<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">');
        printWin.document.write('<div><h4 style="margin:0;font-weight:bold;">Brandwise Minimum Stock Report</h4><div style="font-weight:600;color:#0d6efd;">Brand: ' + brandText + '</div></div>');
        printWin.document.write('<div style="font-size:10px;color:#666;">Generated on: ' + (new Date()).toLocaleString() + '</div>');
        printWin.document.write('</div>');
        printWin.document.write(printContents.innerHTML);
        printWin.document.write('</bo' + 'dy></htm' + 'l>');
        printWin.document.close();
        printWin.focus();
        setTimeout(function() {
            printWin.print();
        }, 500);
    }

    // Unified Export Handler for Excel, PDF and Print
    function triggerFabricExport(buttonClass, $triggerBtn) {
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
            var $anyTbl = $activeTab.find('table').first();
            if ($anyTbl.length && $.fn.DataTable.isDataTable($anyTbl[0])) {
                targetDt = $anyTbl.DataTable();
            }
        }

        if (!targetDt) return;

        // Ensure buttons exist on the target instance (fallback)
        if (!targetDt.button || !targetDt.button(buttonClass).length) {
            new $.fn.dataTable.Buttons(targetDt, {
                buttons: [
                    {
                        extend: 'excel',
                        className: 'buttons-excel d-none',
                        footer: true,
                        title: function () {
                            var title = $('#active_report_title').text().trim() || 'Fabric Store Report';
                            return title.replace(/[^\w\s\-_]/gi, '').trim();
                        },
                        exportOptions: {
                            columns: ':visible:not(.no-export)',
                            format: {
                                body: formatReportBodyCell,
                                footer: formatReportFooterCell
                            }
                        },
                        customize: customizeReportExcel
                    },
                    {
                        extend: 'pdf',
                        className: 'buttons-pdf d-none',
                        footer: true,
                        title: function () {
                            var title = $('#active_report_title').text().trim() || 'Fabric Store Report';
                            return title.replace(/[^\w\s\-_]/gi, '').trim();
                        },
                        orientation: 'landscape',
                        pageSize: 'A4',
                        exportOptions: {
                            columns: ':visible:not(.no-export)',
                            format: {
                                body: formatReportBodyCell,
                                footer: formatReportFooterCell
                            }
                        },
                        customize: customizeStockReportPdf
                    },
                    {
                        extend: 'print',
                        className: 'buttons-print d-none',
                        footer: true,
                        title: function () {
                            var title = $('#active_report_title').text().trim() || 'Fabric Store Report';
                            return title.replace(/[^\w\s\-_]/gi, '').trim();
                        },
                        exportOptions: {
                            columns: ':visible:not(.no-export)',
                            format: {
                                body: formatReportBodyCell,
                                footer: formatReportFooterCell
                            }
                        }
                    }
                ]
            });
        }

        var isServerSide = (targetDt.settings()[0] && targetDt.settings()[0].oFeatures && targetDt.settings()[0].oFeatures.bServerSide);

        if (isServerSide) {
            var origLen = targetDt.page.len();
            var origBtnHtml = $triggerBtn ? $triggerBtn.html() : '';
            if ($triggerBtn) {
                $triggerBtn.html('<span class="spinner-border spinner-border-sm me-1"></span> Exporting...').prop('disabled', true);
            }

            targetDt.one('draw', function() {
                if ($triggerBtn) {
                    $triggerBtn.html(origBtnHtml).prop('disabled', false);
                }
                if (targetDt.button && targetDt.button(buttonClass).length) {
                    targetDt.button(buttonClass).trigger();
                }
                setTimeout(function() {
                    targetDt.page.len(origLen).draw();
                }, 300);
            });
            targetDt.page.len(-1).draw();
        } else {
            if (targetDt.button && targetDt.button(buttonClass).length) {
                targetDt.button(buttonClass).trigger();
            }
        }
    }

    // Export Handlers
    $('#btn-excel').on('click', function(e) {
        e.preventDefault();
        let currentTabId = $('#report_type_select').val() || $('.tab-pane.active').attr('id');
        if (currentTabId === 'stock-report') {
            let brandId = $('select[name="brand_id"]').val() || '';
            let fromDate = $('.start_date').val() || '';
            let toDate = $('.end_date').val() || '';
            let supplierId = $('select[name="supplier_id"]').val() || '';
            let search = $('.datatables-stock_filter input').val() || '';

            let exportUrl = "{{ url('purchase_reports/fabric') }}?export=fabric-stock-excel"
                + "&brand_id=" + encodeURIComponent(brandId)
                + "&from_date=" + encodeURIComponent(fromDate)
                + "&to_date=" + encodeURIComponent(toDate)
                + "&supplier_id=" + encodeURIComponent(supplierId)
                + "&search=" + encodeURIComponent(search);

            window.location.href = exportUrl;
            return;
        }

        if (currentTabId === 'brandwise-minstock-report') {
            if ($('#brandwisePoDrilldownContainer').is(':visible')) {
                triggerFabricExport('.buttons-excel', $(this));
                return;
            }

            let brandId = $('select[name="brand_id"]').val() || '';
            let fromDate = $('.start_date').val() || '';
            let toDate = $('.end_date').val() || '';
            let supplierId = $('select[name="supplier_id"]').val() || '';
            let search = $('#brandwise_search_input').val() || '';

            let exportUrl = "{{ url('purchase_reports/fabric') }}?export=brandwise-minstock-excel"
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

        if (currentTabId === 'casino-po-report') {
            let brandId = $('select[name="brand_id"]').val() || '';
            let fromDate = $('.start_date').val() || '';
            let toDate = $('.end_date').val() || '';
            let supplierId = $('select[name="supplier_id"]').val() || '';
            let search = $('.datatables-casino-po_filter input').val() || '';

            let exportUrl = "{{ url('purchase_reports/fabric') }}?export=casino-po-excel"
                + "&brand_id=" + encodeURIComponent(brandId)
                + "&from_date=" + encodeURIComponent(fromDate)
                + "&to_date=" + encodeURIComponent(toDate)
                + "&supplier_id=" + encodeURIComponent(supplierId)
                + "&search=" + encodeURIComponent(search);

            window.location.href = exportUrl;
            return;
        }

        triggerFabricExport('.buttons-excel', $(this));
    });

    function downloadReportWithLoader($btn, exportUrl, fallbackFilename) {
        if ($btn.prop('disabled')) return;
        const origHtml = $btn.html();
        $btn.html('<span class="spinner-border spinner-border-sm me-1"></span> Exporting...').prop('disabled', true);

        fetch(exportUrl, { credentials: 'same-origin' })
            .then(function(response) {
                if (!response.ok) {
                    throw new Error('Export failed (' + response.status + ')');
                }
                const disposition = response.headers.get('Content-Disposition') || '';
                const match = disposition.match(/filename\*?=(?:UTF-8'')?["']?([^"';]+)["']?/i);
                const filename = match ? decodeURIComponent(match[1]) : fallbackFilename;
                return response.blob().then(function(blob) {
                    return { blob: blob, filename: filename };
                });
            })
            .then(function(result) {
                const url = window.URL.createObjectURL(result.blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = result.filename;
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(function() { window.URL.revokeObjectURL(url); }, 1000);
            })
            .catch(function() {
                window.location.href = exportUrl;
            })
            .finally(function() {
                $btn.html(origHtml).prop('disabled', false);
            });
    }

    $('#btn-pdf').on('click', function(e) {
        e.preventDefault();
        const $btn = $(this);
        let currentTabId = $('#report_type_select').val() || $('.tab-pane.active').attr('id');
        if (currentTabId === 'stock-report') {
            let brandId = $('select[name="brand_id"]').val() || '';
            let fromDate = $('.start_date').val() || '';
            let toDate = $('.end_date').val() || '';
            let supplierId = $('select[name="supplier_id"]').val() || '';
            let search = $('.datatables-stock_filter input').val() || '';

            let exportUrl = "{{ url('purchase_reports/fabric') }}?export=fabric-stock-pdf"
                + "&brand_id=" + encodeURIComponent(brandId)
                + "&from_date=" + encodeURIComponent(fromDate)
                + "&to_date=" + encodeURIComponent(toDate)
                + "&supplier_id=" + encodeURIComponent(supplierId)
                + "&search=" + encodeURIComponent(search);

            downloadReportWithLoader($btn, exportUrl, 'Fabric_Stock_Report.pdf');
            return;
        }
        if (currentTabId === 'supplier-outstanding' && $('#supOutstandingBillsWrapper').is(':visible')) {
            window.exportSupplierOutstandingPdf();
            return;
        }
        if (currentTabId === 'brandwise-minstock-report') {
            if ($('#brandwisePoDrilldownContainer').is(':visible')) {
                triggerFabricExport('.buttons-pdf', $(this));
                return;
            }
            printBrandwiseReportWindow();
            return;
        }
        triggerFabricExport('.buttons-pdf', $(this));
    });

    $('#btn-print').on('click', function(e) {
        e.preventDefault();
        let currentTabId = $('#report_type_select').val() || $('.tab-pane.active').attr('id');
        if (currentTabId === 'supplier-outstanding' && $('#supOutstandingBillsWrapper').is(':visible')) {
            window.printSupplierOutstandingBills();
            return;
        }
        if (currentTabId === 'brandwise-minstock-report') {
            if ($('#brandwisePoDrilldownContainer').is(':visible')) {
                triggerFabricExport('.buttons-print', $(this));
                return;
            }
            printBrandwiseReportWindow();
            return;
        }
        triggerFabricExport('.buttons-print', $(this));
    });
});
</script>
@endsection
