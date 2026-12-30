@php
    $supStoreCatId = $storeCategoryId ?? 1;
    $supStoreLabel = $storeLabel ?? 'Fabric Store';
@endphp

<!-- Level 1: Supplier Wise Pending Summary -->
<div id="supOutstandingSummaryWrapper">
    <div class="table-responsive">
        <table class="table premium-table mb-0 datatables-supplier-outstanding" id="supplierOutstandingTable" style="width: 100%;">
            <thead>
                <tr>
                    <th class="text-center" style="width: 55px;">#</th>
                    <th>SUPPLIER NAME</th>
                    <th class="text-center">PENDING BILLS</th>
                    <th class="text-end text-danger">PENDING AMOUNT</th>
                    <th class="text-end text-success">(&lt; 30 DAYS)</th>
                    <th class="text-end">30 TO 60 DAYS</th>
                    <th class="text-end text-warning">60 TO 90 DAYS</th>
                    <th class="text-end text-danger">(&gt; 90 DAYS)</th>
                </tr>
            </thead>
            <tbody></tbody>
            <tfoot>
                <tr class="bg-light fw-bold">
                    <td colspan="2" class="text-end">TOTAL</td>
                    <td id="so_tot_bills" class="text-center text-primary">0</td>
                    <td id="so_tot_pending" class="text-end text-danger">0.00 Cr</td>
                    <td id="so_tot_lt30" class="text-end text-success">0.00 Cr</td>
                    <td id="so_tot_30_60" class="text-end">0.00 Cr</td>
                    <td id="so_tot_60_90" class="text-end text-warning">0.00 Cr</td>
                    <td id="so_tot_gt90" class="text-end text-danger">0.00 Cr</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Level 2: Supplier Pending Bills Drilldown (Tally Format) -->
<div id="supOutstandingBillsWrapper" style="display: none;">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="backToSupplierOutstandingSummary()">
                <i class="ri ri-arrow-left-line me-1"></i> BACK
            </button>
            <span class="fw-bold text-dark">All Suppliers</span>
            <i class="ri ri-arrow-right-s-line text-muted"></i>
            <span class="fw-bold text-primary text-uppercase" id="soDrillSupplierName">SUPPLIER</span>
            <span class="text-muted small ms-2">|&nbsp; Details of: <strong>Pending Bills</strong> &nbsp;|&nbsp; <span id="soDrillPeriod">All Dates</span></span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <label class="small text-muted mb-0">Search:</label>
            <input type="text" id="soDrillSearchInput" class="form-control form-control-sm" placeholder="Invoice No..." style="min-width: 220px;">
        </div>
    </div>

    <div class="table-responsive border rounded bg-white">
        <table class="table table-sm mb-0 align-middle" id="supOutstandingBillsTable" style="font-size: 13px;">
            <thead class="table-light border-bottom border-dark">
                <tr>
                    <th class="fw-bold text-dark" style="min-width: 240px;">Party's Name</th>
                    <th class="fw-bold text-dark text-nowrap">Date</th>
                    <th class="fw-bold text-dark text-nowrap">Invoice No</th>
                    <th class="fw-bold text-dark text-end text-nowrap">Pending Amount</th>
                    <th class="fw-bold text-dark text-end text-nowrap">(&lt; 30 days )</th>
                    <th class="fw-bold text-dark text-end text-nowrap">30 to 60 days</th>
                    <th class="fw-bold text-dark text-end text-nowrap">60 to 90 days</th>
                    <th class="fw-bold text-dark text-end text-nowrap">(&gt; 90 days )</th>
                    <th class="fw-bold text-dark text-end text-nowrap">due by days</th>
                </tr>
            </thead>
            <tbody id="supOutstandingBillsBody"></tbody>
            <tfoot id="supOutstandingBillsFoot" class="table-light fw-bold border-top border-dark"></tfoot>
        </table>
    </div>
    <div id="soLoadMoreSentinel" class="text-center py-3 text-muted small" style="display: none;">
        <span id="soLoadMoreSpinner" style="display: none;">
            <span class="spinner-border spinner-border-sm text-primary me-1" role="status" aria-hidden="true"></span> Loading more...
        </span>
        <span id="soLoadMoreText"></span>
    </div>
</div>

<style>
    #supplierOutstandingTable tbody tr {
        cursor: pointer;
        transition: background-color 0.15s ease-in-out;
    }
    #supplierOutstandingTable tbody tr:hover td {
        background-color: rgba(105, 108, 255, 0.08) !important;
    }
    #supOutstandingBillsTable td, #supOutstandingBillsTable th {
        border-color: #e2e8f0;
        padding: 5px 10px;
    }
    .so-subtotal-row td {
        border-top: 1px solid #334155 !important;
        border-bottom: 1px solid #334155 !important;
        background-color: #f8fafc;
        font-weight: 700;
        color: #0f172a;
    }
    .so-spacer-row td {
        height: 10px;
        border: none !important;
        background: transparent !important;
        padding: 4px 0 !important;
    }
</style>

<script>
window.supStoreCategoryId = {{ (int) $supStoreCatId }};
window.currentSupOutstandingId = null;
window.currentSupOutstandingName = null;
window.soCurrentPage = 1;
window.soHasMore = false;
window.soIsLoading = false;
window.soLoadedPartiesCount = 0;

function formatCr(val) {
    var num = parseFloat(val) || 0;
    if (num <= 0) return '';
    return num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' Cr';
}

function formatCrZero(val) {
    var num = parseFloat(val) || 0;
    return num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' Cr';
}

function soEscHtml(str) {
    return $('<div>').text(str == null ? '' : String(str)).html();
}

function getSupOutstandingParams(extra) {
    return Object.assign({
        report_type: 'supplier-outstanding-bills',
        store_category_id: window.supStoreCategoryId,
        supplier_id: window.currentSupOutstandingId || $('select[name="supplier_id"]').val() || '',
        from_date: $('.start_date').val() || '',
        to_date: $('.end_date').val() || '',
        search: $('#soDrillSearchInput').val() || ''
    }, extra || {});
}

window.backToSupplierOutstandingSummary = function() {
    window.currentSupOutstandingId = null;
    window.currentSupOutstandingName = null;
    window.soCurrentPage = 1;
    window.soHasMore = false;
    window.soIsLoading = false;
    $('#soLoadMoreSentinel').hide();
    $('#supOutstandingBillsWrapper').hide();
    $('#supOutstandingSummaryWrapper').fadeIn(150);
};

function renderSupPartyRowsHtml(parties, hasMoreAfter) {
    var html = '';
    parties.forEach(function(party, pIdx) {
        var bills = party.bills || [];
        bills.forEach(function(bill, bIdx) {
            html += '<tr>';
            html += '<td class="fw-bold text-dark">' + (bIdx === 0 ? soEscHtml(party.supplier_name) : '') + '</td>';
            html += '<td class="text-nowrap fw-semibold">' + soEscHtml(bill.date) + '</td>';
            html += '<td class="text-nowrap">' + soEscHtml(bill.invoice_no) + '</td>';
            html += '<td class="text-end fw-bold text-nowrap">' + formatCr(bill.pending_amount) + '</td>';
            html += '<td class="text-end fw-semibold text-nowrap">' + formatCr(bill.b_lt_30) + '</td>';
            html += '<td class="text-end fw-semibold text-nowrap">' + formatCr(bill.b_30_60) + '</td>';
            html += '<td class="text-end fw-semibold text-nowrap">' + formatCr(bill.b_60_90) + '</td>';
            html += '<td class="text-end fw-semibold text-nowrap">' + formatCr(bill.b_gt_90) + '</td>';
            html += '<td class="text-end fw-semibold">' + bill.due_by_days + '</td>';
            html += '</tr>';
        });

        var sub = party.subtotal || {};
        html += '<tr class="so-subtotal-row">';
        html += '<td colspan="3"></td>';
        html += '<td class="text-end text-nowrap">' + formatCrZero(sub.pending_amount) + '</td>';
        html += '<td class="text-end text-nowrap">' + formatCr(sub.b_lt_30) + '</td>';
        html += '<td class="text-end text-nowrap">' + formatCr(sub.b_30_60) + '</td>';
        html += '<td class="text-end text-nowrap">' + formatCr(sub.b_60_90) + '</td>';
        html += '<td class="text-end text-nowrap">' + formatCr(sub.b_gt_90) + '</td>';
        html += '<td></td>';
        html += '</tr>';

        if (pIdx < parties.length - 1 || hasMoreAfter) {
            html += '<tr class="so-spacer-row"><td colspan="9"></td></tr>';
        }
    });
    return html;
}

window.loadSupplierOutstandingBills = function(reset) {
    if (reset === undefined) reset = true;
    if (!window.currentSupOutstandingId || window.soIsLoading) return;
    if (!reset && !window.soHasMore) return;

    window.soIsLoading = true;
    if (reset) {
        window.soCurrentPage = 1;
        window.soHasMore = false;
        window.soLoadedPartiesCount = 0;
        $('#supOutstandingBillsBody').html('<tr><td colspan="9" class="text-center py-4 text-muted">Loading pending bills...</td></tr>');
        $('#supOutstandingBillsFoot').empty();
        $('#soLoadMoreSentinel').hide();
    } else {
        $('#soLoadMoreSentinel').show();
        $('#soLoadMoreSpinner').show();
        $('#soLoadMoreText').text('');
    }

    $.ajax({
        url: window.location.pathname,
        type: 'GET',
        data: getSupOutstandingParams({ page: window.soCurrentPage, per_page: 10 }),
        success: function(res) {
            $('#soDrillSupplierName').text(window.currentSupOutstandingName || res.party_title || 'Supplier');
            $('#soDrillPeriod').text(res.period || 'All Dates');

            var parties = res.parties || [];
            window.soHasMore = !!res.has_more;

            if (reset && parties.length === 0) {
                $('#supOutstandingBillsBody').html('<tr><td colspan="9" class="text-center py-4 text-muted">No pending bills found.</td></tr>');
                $('#supOutstandingBillsFoot').empty();
                $('#soLoadMoreSentinel').hide();
                return;
            }

            var html = renderSupPartyRowsHtml(parties, window.soHasMore);
            if (reset) {
                $('#supOutstandingBillsBody').html(html);
            } else {
                $('#supOutstandingBillsBody').append(html);
            }

            window.soLoadedPartiesCount += parties.length;
            window.soCurrentPage++;

            if (reset) {
                var gt = res.grand_total || {};
                var footHtml = '<tr>';
                footHtml += '<td colspan="3" class="text-end text-uppercase fw-bold">Grand Total :</td>';
                footHtml += '<td class="text-end text-danger fw-bold text-nowrap">' + formatCrZero(gt.pending_amount) + '</td>';
                footHtml += '<td class="text-end fw-bold text-nowrap">' + formatCr(gt.b_lt_30) + '</td>';
                footHtml += '<td class="text-end fw-bold text-nowrap">' + formatCr(gt.b_30_60) + '</td>';
                footHtml += '<td class="text-end fw-bold text-nowrap">' + formatCr(gt.b_60_90) + '</td>';
                footHtml += '<td class="text-end fw-bold text-nowrap">' + formatCr(gt.b_gt_90) + '</td>';
                footHtml += '<td></td>';
                footHtml += '</tr>';
                $('#supOutstandingBillsFoot').html(footHtml);
            }

            $('#soLoadMoreSpinner').hide();
            if (window.soHasMore) {
                $('#soLoadMoreSentinel').show();
                $('#soLoadMoreText').text('Scroll down to load more...');
            } else {
                $('#soLoadMoreSentinel').hide();
            }
        },
        error: function() {
            $('#soLoadMoreSpinner').hide();
            if (reset) {
                $('#supOutstandingBillsBody').html('<tr><td colspan="9" class="text-center py-4 text-danger">Failed to load pending bills.</td></tr>');
            }
        },
        complete: function() {
            window.soIsLoading = false;
        }
    });
};

window.drillDownSupplierOutstanding = function(supplierId, supplierName) {
    window.currentSupOutstandingId = supplierId;
    window.currentSupOutstandingName = supplierName;
    $('#soDrillSearchInput').val('');
    $('#supOutstandingSummaryWrapper').hide();
    $('#supOutstandingBillsWrapper').fadeIn(150);
    window.loadSupplierOutstandingBills(true);
};

window.exportSupplierOutstandingExcel = function() {
    var params = $.param(getSupOutstandingParams({}));
    window.location.href = "{{ url('purchase_reports/export/supplier-outstanding-excel') }}?" + params;
};

window.exportSupplierOutstandingPdf = function() {
    var params = $.param(getSupOutstandingParams({}));
    window.location.href = "{{ url('purchase_reports/export/supplier-outstanding-pdf') }}?" + params;
};

window.printSupplierOutstandingBills = function() {
    $.ajax({
        url: window.location.pathname,
        type: 'GET',
        data: getSupOutstandingParams({ all: 1 }),
        success: function(data) {
            if (!data || !data.parties) return;
            var bodyHtml = renderSupPartyRowsHtml(data.parties, false);
            var gt = data.grand_total || {};
            var footHtml = '<tfoot><tr><td colspan="3" class="text-end"><b>Grand Total :</b></td><td class="text-end"><b>' + formatCrZero(gt.pending_amount) + '</b></td><td class="text-end"><b>' + formatCr(gt.b_lt_30) + '</b></td><td class="text-end"><b>' + formatCr(gt.b_30_60) + '</b></td><td class="text-end"><b>' + formatCr(gt.b_60_90) + '</b></td><td class="text-end"><b>' + formatCr(gt.b_gt_90) + '</b></td><td></td></tr></tfoot>';

            var win = window.open('', '_blank');
            win.document.write('<html><head><title>Supplier Outstanding - ' + soEscHtml(data.party_title) + '<' + '/title>');
            win.document.write('<style>body{font-family:Arial,sans-serif;font-size:11px;margin:15px;} table{width:100%;border-collapse:collapse;} th,td{border:1px solid #cbd5e1;padding:4px 6px;} th{background:#f1f5f9;text-align:left;} .text-end{text-align:right;} .so-subtotal-row td{border-top:1px solid #000;border-bottom:1px solid #000;font-weight:bold;background:#f8fafc;} .so-spacer-row td{border:none;height:8px;}<' + '/style>');
            win.document.write('<' + '/head><body>');
            win.document.write('<div style="display:flex;justify-content:space-between;margin-bottom:8px;font-weight:bold;"><div>SUPPLIER OUTSTANDING REPORT<br>Store : ' + soEscHtml(data.store_label) + ' | Party : ' + soEscHtml(data.party_title) + '<' + '/div><div>' + soEscHtml(data.period) + '<' + '/div><' + '/div>');
            win.document.write('<table><thead><tr><th>Party\'s Name<' + '/th><th>Date<' + '/th><th>Invoice No<' + '/th><th class="text-end">Pending Amount<' + '/th><th class="text-end">(&lt; 30 days )<' + '/th><th class="text-end">30 to 60 days<' + '/th><th class="text-end">60 to 90 days<' + '/th><th class="text-end">(&gt; 90 days )<' + '/th><th class="text-end">due by days<' + '/th><' + '/tr><' + '/thead><tbody>' + bodyHtml + '<' + '/tbody>' + footHtml + '<' + '/table>');
            win.document.write('<' + '/body><' + '/html>');
            win.document.close();
            win.focus();
            win.print();
        }
    });
};

window.initSupplierOutstandingTable = function() {
    var $table = $('.datatables-supplier-outstanding');
    if (!$table.length || !$.fn.DataTable) return;
    if ($.fn.DataTable.isDataTable($table)) {
        $table.DataTable().clear().destroy();
    }
    $table.DataTable({
        destroy: true,
        processing: true,
        serverSide: true,
        pageLength: 10,
        bLengthChange: true,
        bFilter: true,
        bInfo: true,
        bAutoWidth: false,
        ajax: {
            url: window.location.pathname,
            data: function(d) {
                d.report_type = 'supplier-outstanding';
                d.from_date = $('.start_date').val();
                d.to_date = $('.end_date').val();
                d.supplier_id = $('select[name="supplier_id"]').val();
            }
        },
        columns: [
            { data: 'DT_RowIndex', className: 'text-center', orderable: false, searchable: false },
            { data: 'supplier' },
            { data: 'pending_bills', className: 'text-center' },
            { data: 'total_pending', className: 'text-end' },
            { data: 'b_lt_30', className: 'text-end text-success fw-semibold' },
            { data: 'b_30_60', className: 'text-end fw-semibold' },
            { data: 'b_60_90', className: 'text-end text-warning fw-semibold' },
            { data: 'b_gt_90', className: 'text-end text-danger fw-semibold' }
        ],
        drawCallback: function(settings) {
            var json = settings.json;
            if (json && json.totals) {
                $('#so_tot_bills').html(json.totals.pending_bills || '0');
                $('#so_tot_pending').html(json.totals.total_pending || '0.00 Cr');
                $('#so_tot_lt30').html(json.totals.b_lt_30 || '0.00 Cr');
                $('#so_tot_30_60').html(json.totals.b_30_60 || '0.00 Cr');
                $('#so_tot_60_90').html(json.totals.b_60_90 || '0.00 Cr');
                $('#so_tot_gt90').html(json.totals.b_gt_90 || '0.00 Cr');
            }
        },
        language: { emptyTable: 'No pending supplier bills found' }
    });
};

$(document).ready(function() {
    window.initSupplierOutstandingTable();

    var soSearchTimer = null;
    $(document).on('input', '#soDrillSearchInput', function() {
        clearTimeout(soSearchTimer);
        soSearchTimer = setTimeout(function() {
            window.loadSupplierOutstandingBills(true);
        }, 350);
    });

    var sentinelEl = document.getElementById('soLoadMoreSentinel');
    if (sentinelEl && 'IntersectionObserver' in window) {
        var soObserver = new IntersectionObserver(function(entries) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting && $('#supOutstandingBillsWrapper').is(':visible') && window.soHasMore && !window.soIsLoading) {
                    window.loadSupplierOutstandingBills(false);
                }
            });
        }, { rootMargin: '200px' });
        soObserver.observe(sentinelEl);
    }

    $(window).on('scroll', function() {
        if (!$('#supOutstandingBillsWrapper').is(':visible') || !window.soHasMore || window.soIsLoading) return;
        if ($(window).scrollTop() + $(window).height() >= $(document).height() - 250) {
            window.loadSupplierOutstandingBills(false);
        }
    });

    $(document).on('click', '#supplierOutstandingTable tbody tr', function(e) {
        if ($(e.target).closest('a').length) return;
        var dt = $.fn.DataTable.isDataTable('#supplierOutstandingTable') ? $('#supplierOutstandingTable').DataTable() : null;
        if (!dt) return;
        var rowData = dt.row(this).data();
        if (rowData && rowData.supplier_id) {
            window.drillDownSupplierOutstanding(rowData.supplier_id, rowData.supplier_name_raw);
        }
    });
});
</script>
