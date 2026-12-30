<!-- Level 1: Zone Wise Customer Outstanding Summary -->
<div id="custOutstandingZoneWrapper">
    <div class="card-datatable table-responsive">
        <table class="datatables-products table table-hover align-middle" id="customerOutstandingZoneTable" style="width: 100%;">
            <thead class="table-light">
                <tr>
                    <th class="text-center" style="width: 60px;">S.No</th>
                    <th class="fw-bold">Zone Name</th>
                    <th class="text-center fw-bold">Pending Customers</th>
                    <th class="text-center fw-bold">Pending Bills</th>
                    <th class="text-end fw-bold text-danger">Pending Amount</th>
                    <th class="text-end fw-bold text-success">(&lt; 30 days)</th>
                    <th class="text-end fw-bold">30 to 60 days</th>
                    <th class="text-end fw-bold text-warning">60 to 90 days</th>
                    <th class="text-end fw-bold text-danger">(&gt; 90 days)</th>
                </tr>
            </thead>
            <tbody></tbody>
            <tfoot class="table-light fw-bold border-top">
                <tr>
                    <th colspan="2" class="text-end text-uppercase">Total:</th>
                    <th class="text-center text-primary" id="co_zone_tot_customers">0</th>
                    <th class="text-center text-info" id="co_zone_tot_bills">0</th>
                    <th class="text-end text-danger" id="co_zone_tot_pending">0.00 Dr</th>
                    <th class="text-end text-success" id="co_zone_tot_lt30">0.00 Dr</th>
                    <th class="text-end" id="co_zone_tot_30_60">0.00 Dr</th>
                    <th class="text-end text-warning" id="co_zone_tot_60_90">0.00 Dr</th>
                    <th class="text-end text-danger" id="co_zone_tot_gt90">0.00 Dr</th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Level 2: Zone Pending Bills Drilldown (Tally Format) -->
<div id="custOutstandingBillsWrapper" style="display: none;">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 p-3 bg-light rounded-3 border">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" onclick="backToCustomerOutstandingZones()">
                <i class="ri ri-arrow-left-line me-1"></i> Back to Zones
            </button>
            <span class="text-muted fw-semibold">
                <span class="text-primary fw-bold" id="coDrillZoneName">Zone</span>
                &nbsp;<i class="ri ri-arrow-right-s-line"></i>&nbsp;
                <span class="text-dark fw-bold">Outstanding Report</span>
            </span>
            <span class="text-muted small ms-2">|&nbsp; Details of: <strong>Pending Bills</strong> &nbsp;|&nbsp; <span id="coDrillPeriod">All Dates</span></span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <input type="text" id="coDrillSearchInput" class="form-control form-control-sm" placeholder="Search Party or Invoice No..." style="min-width: 240px;">
        </div>
    </div>

    <div class="table-responsive border rounded bg-white">
        <table class="table table-sm mb-0 align-middle" id="custOutstandingBillsTable" style="font-size: 13px;">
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
            <tbody id="custOutstandingBillsBody"></tbody>
            <tfoot id="custOutstandingBillsFoot" class="table-light fw-bold border-top border-dark"></tfoot>
        </table>
    </div>
    <div id="coLoadMoreSentinel" class="text-center py-3 text-muted small" style="display: none;">
        <span id="coLoadMoreSpinner" style="display: none;">
            <span class="spinner-border spinner-border-sm text-primary me-1" role="status" aria-hidden="true"></span> Loading more parties...
        </span>
        <span id="coLoadMoreText"></span>
    </div>
</div>

<style>
    #customerOutstandingZoneTable tbody tr {
        cursor: pointer;
        transition: background-color 0.15s ease-in-out;
    }
    #customerOutstandingZoneTable tbody tr:hover td {
        background-color: rgba(105, 108, 255, 0.08) !important;
    }
    #custOutstandingBillsTable td, #custOutstandingBillsTable th {
        border-color: #e2e8f0;
        padding: 5px 10px;
    }
    .co-subtotal-row td {
        border-top: 1px solid #334155 !important;
        border-bottom: 1px solid #334155 !important;
        background-color: #f8fafc;
        font-weight: 700;
        color: #0f172a;
    }
    .co-spacer-row td {
        height: 10px;
        border: none !important;
        background: transparent !important;
        padding: 4px 0 !important;
    }
</style>

<script>
window.currentCustOutstandingZoneId = null;
window.currentCustOutstandingZoneName = null;
window.currentCustOutstandingData = null;
window.coCurrentPage = 1;
window.coHasMore = false;
window.coIsLoading = false;
window.coLoadedPartiesCount = 0;

function formatDr(val) {
    var num = parseFloat(val) || 0;
    if (num <= 0) return '';
    return num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' Dr';
}

function formatDrZero(val) {
    var num = parseFloat(val) || 0;
    return num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' Dr';
}

function escHtml(str) {
    return $('<div>').text(str == null ? '' : String(str)).html();
}

window.backToCustomerOutstandingZones = function() {
    window.currentCustOutstandingZoneId = null;
    window.currentCustOutstandingZoneName = null;
    window.coCurrentPage = 1;
    window.coHasMore = false;
    window.coIsLoading = false;
    $('#coLoadMoreSentinel').hide();
    $('#custOutstandingBillsWrapper').hide();
    $('#custOutstandingZoneWrapper').fadeIn(150);
};

function getCustOutstandingParams(extra) {
    var fromVal = $('.start_date').val();
    var toVal = $('.end_date').val();
    if (!fromVal && !toVal) {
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
    return Object.assign({
        zone_id: window.currentCustOutstandingZoneId,
        from_date: fromVal,
        to_date: toVal,
        customer_id: $('select[name="customer_id"]').val(),
        agent_id: $('select[name="agent_id"]').val(),
        search: $('#coDrillSearchInput').val() || ''
    }, extra || {});
}

function renderPartyRowsHtml(parties, hasMoreAfter) {
    var html = '';
    parties.forEach(function(party, pIdx) {
        var bills = party.bills || [];
        bills.forEach(function(bill, bIdx) {
            html += '<tr>';
            html += '<td class="fw-bold text-dark">' + (bIdx === 0 ? escHtml(party.customer_name) : '') + '</td>';
            html += '<td class="text-nowrap fw-semibold">' + escHtml(bill.date) + '</td>';
            html += '<td class="text-nowrap">' + escHtml(bill.invoice_no) + '</td>';
            html += '<td class="text-end fw-bold text-nowrap">' + formatDr(bill.pending_amount) + '</td>';
            html += '<td class="text-end fw-semibold text-nowrap">' + formatDr(bill.b_lt_30) + '</td>';
            html += '<td class="text-end fw-semibold text-nowrap">' + formatDr(bill.b_30_60) + '</td>';
            html += '<td class="text-end fw-semibold text-nowrap">' + formatDr(bill.b_60_90) + '</td>';
            html += '<td class="text-end fw-semibold text-nowrap">' + formatDr(bill.b_gt_90) + '</td>';
            html += '<td class="text-end fw-semibold">' + bill.due_by_days + '</td>';
            html += '</tr>';
        });

        var sub = party.subtotal || {};
        html += '<tr class="co-subtotal-row">';
        html += '<td colspan="3"></td>';
        html += '<td class="text-end text-nowrap">' + formatDrZero(sub.pending_amount) + '</td>';
        html += '<td class="text-end text-nowrap">' + formatDr(sub.b_lt_30) + '</td>';
        html += '<td class="text-end text-nowrap">' + formatDr(sub.b_30_60) + '</td>';
        html += '<td class="text-end text-nowrap">' + formatDr(sub.b_60_90) + '</td>';
        html += '<td class="text-end text-nowrap">' + formatDr(sub.b_gt_90) + '</td>';
        html += '<td></td>';
        html += '</tr>';

        if (pIdx < parties.length - 1 || hasMoreAfter) {
            html += '<tr class="co-spacer-row"><td colspan="9"></td></tr>';
        }
    });
    return html;
}

window.loadCustomerOutstandingBills = function(reset) {
    if (reset === undefined) reset = true;
    if (!window.currentCustOutstandingZoneId || window.coIsLoading) return;
    if (!reset && !window.coHasMore) return;

    window.coIsLoading = true;
    if (reset) {
        window.coCurrentPage = 1;
        window.coHasMore = false;
        window.coLoadedPartiesCount = 0;
        $('#custOutstandingBillsBody').html('<tr><td colspan="9" class="text-center py-4 text-muted">Loading pending bills...</td></tr>');
        $('#custOutstandingBillsFoot').empty();
        $('#coLoadMoreSentinel').hide();
    } else {
        $('#coLoadMoreSentinel').show();
        $('#coLoadMoreSpinner').show();
        $('#coLoadMoreText').text('');
    }

    $.ajax({
        url: "{{ url('sales_marketing_reports/ajax/customer-outstanding-zone-bills') }}",
        type: 'GET',
        data: getCustOutstandingParams({ page: window.coCurrentPage, per_page: 10 }),
        success: function(res) {
            window.currentCustOutstandingData = res;
            $('#coDrillZoneName').text(res.zone_name || window.currentCustOutstandingZoneName || '-');
            $('#coDrillPeriod').text(res.period || 'All Dates');

            var parties = res.parties || [];
            window.coHasMore = !!res.has_more;

            if (reset && parties.length === 0) {
                $('#custOutstandingBillsBody').html('<tr><td colspan="9" class="text-center py-4 text-muted">No pending bills found in this zone.</td></tr>');
                $('#custOutstandingBillsFoot').empty();
                $('#coLoadMoreSentinel').hide();
                return;
            }

            var html = renderPartyRowsHtml(parties, window.coHasMore);
            if (reset) {
                $('#custOutstandingBillsBody').html(html);
            } else {
                $('#custOutstandingBillsBody').append(html);
            }

            window.coLoadedPartiesCount += parties.length;
            window.coCurrentPage++;

            if (reset) {
                var gt = res.grand_total || {};
                var footHtml = '<tr>';
                footHtml += '<td colspan="3" class="text-end text-uppercase fw-bold">Grand Total :</td>';
                footHtml += '<td class="text-end text-danger fw-bold text-nowrap">' + formatDrZero(gt.pending_amount) + '</td>';
                footHtml += '<td class="text-end fw-bold text-nowrap">' + formatDr(gt.b_lt_30) + '</td>';
                footHtml += '<td class="text-end fw-bold text-nowrap">' + formatDr(gt.b_30_60) + '</td>';
                footHtml += '<td class="text-end fw-bold text-nowrap">' + formatDr(gt.b_60_90) + '</td>';
                footHtml += '<td class="text-end fw-bold text-nowrap">' + formatDr(gt.b_gt_90) + '</td>';
                footHtml += '<td></td>';
                footHtml += '</tr>';
                $('#custOutstandingBillsFoot').html(footHtml);
            }

            $('#coLoadMoreSpinner').hide();
            if (window.coHasMore) {
                $('#coLoadMoreSentinel').show();
                $('#coLoadMoreText').text('Showing ' + window.coLoadedPartiesCount + ' of ' + (res.total_parties || 0) + ' parties — scroll for more');
            } else {
                $('#coLoadMoreSentinel').show();
                $('#coLoadMoreText').text('All ' + (res.total_parties || window.coLoadedPartiesCount) + ' parties loaded');
            }
        },
        error: function() {
            $('#coLoadMoreSpinner').hide();
            if (reset) {
                $('#custOutstandingBillsBody').html('<tr><td colspan="9" class="text-center py-4 text-danger">Failed to load pending bills.</td></tr>');
            }
        },
        complete: function() {
            window.coIsLoading = false;
        }
    });
};

window.drillDownCustomerOutstandingZone = function(zoneId, zoneName) {
    window.currentCustOutstandingZoneId = zoneId;
    window.currentCustOutstandingZoneName = zoneName;
    $('#coDrillSearchInput').val('');
    $('#custOutstandingZoneWrapper').hide();
    $('#custOutstandingBillsWrapper').fadeIn(150);
    window.loadCustomerOutstandingBills(true);
};

window.exportCustOutstandingBillsExcel = function() {
    if (!window.currentCustOutstandingZoneId) return;
    var params = $.param(getCustOutstandingParams({}));
    window.location.href = "{{ url('sales_marketing_reports/export/customer-outstanding-excel') }}?" + params;
};

window.exportCustOutstandingBillsPdf = function() {
    if (!window.currentCustOutstandingZoneId) return;
    var params = $.param(getCustOutstandingParams({}));
    window.location.href = "{{ url('sales_marketing_reports/export/customer-outstanding-pdf') }}?" + params;
};

window.printCustOutstandingBills = function() {
    if (!window.currentCustOutstandingZoneId) return;
    $.ajax({
        url: "{{ url('sales_marketing_reports/ajax/customer-outstanding-zone-bills') }}",
        type: 'GET',
        data: getCustOutstandingParams({ all: 1 }),
        success: function(data) {
            if (!data || !data.parties) return;
            var bodyHtml = renderPartyRowsHtml(data.parties, false);
            var gt = data.grand_total || {};
            var footHtml = '<tfoot><tr><td colspan="3" class="text-end"><b>Grand Total :</b></td><td class="text-end"><b>' + formatDrZero(gt.pending_amount) + '</b></td><td class="text-end"><b>' + formatDr(gt.b_lt_30) + '</b></td><td class="text-end"><b>' + formatDr(gt.b_30_60) + '</b></td><td class="text-end"><b>' + formatDr(gt.b_60_90) + '</b></td><td class="text-end"><b>' + formatDr(gt.b_gt_90) + '</b></td><td></td></tr></tfoot>';

            var win = window.open('', '_blank');
            win.document.write('<html><head><title>Customer Outstanding - ' + escHtml(data.zone_name) + '<' + '/title>');
            win.document.write('<style>body{font-family:Arial,sans-serif;font-size:11px;margin:15px;} table{width:100%;border-collapse:collapse;} th,td{border:1px solid #cbd5e1;padding:4px 6px;} th{background:#f1f5f9;text-align:left;} .text-end{text-align:right;} .co-subtotal-row td{border-top:1px solid #000;border-bottom:1px solid #000;font-weight:bold;background:#f8fafc;} .co-spacer-row td{border:none;height:8px;}<' + '/style>');
            win.document.write('<' + '/head><body>');
            win.document.write('<div style="display:flex;justify-content:space-between;margin-bottom:8px;font-weight:bold;"><div>Group : ' + escHtml(data.zone_name) + '<br>Details of: Pending Bills<' + '/div><div>' + escHtml(data.period) + '<' + '/div><' + '/div>');
            win.document.write('<table><thead><tr><th>Party\'s Name<' + '/th><th>Date<' + '/th><th>Invoice No<' + '/th><th class="text-end">Pending Amount<' + '/th><th class="text-end">(&lt; 30 days )<' + '/th><th class="text-end">30 to 60 days<' + '/th><th class="text-end">60 to 90 days<' + '/th><th class="text-end">(&gt; 90 days )<' + '/th><th class="text-end">due by days<' + '/th><' + '/tr><' + '/thead><tbody>' + bodyHtml + '<' + '/tbody>' + footHtml + '<' + '/table>');
            win.document.write('<' + '/body><' + '/html>');
            win.document.close();
            win.focus();
            win.print();
        }
    });
};

$(document).ready(function() {
    var coSearchTimer = null;
    $(document).on('input', '#coDrillSearchInput', function() {
        clearTimeout(coSearchTimer);
        coSearchTimer = setTimeout(function() {
            window.loadCustomerOutstandingBills(true);
        }, 350);
    });

    var sentinelEl = document.getElementById('coLoadMoreSentinel');
    if (sentinelEl && 'IntersectionObserver' in window) {
        var coObserver = new IntersectionObserver(function(entries) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting && $('#custOutstandingBillsWrapper').is(':visible') && window.coHasMore && !window.coIsLoading) {
                    window.loadCustomerOutstandingBills(false);
                }
            });
        }, { rootMargin: '200px' });
        coObserver.observe(sentinelEl);
    }

    $(window).on('scroll', function() {
        if (!$('#custOutstandingBillsWrapper').is(':visible') || !window.coHasMore || window.coIsLoading) return;
        if ($(window).scrollTop() + $(window).height() >= $(document).height() - 250) {
            window.loadCustomerOutstandingBills(false);
        }
    });

    $(document).on('click', '#customerOutstandingZoneTable tbody tr', function(e) {
        if ($(e.target).closest('a').length) return;
        var dt = $.fn.DataTable.isDataTable('#customerOutstandingZoneTable') ? $('#customerOutstandingZoneTable').DataTable() : null;
        if (!dt) return;
        var rowData = dt.row(this).data();
        if (rowData && rowData.zone_id) {
            window.drillDownCustomerOutstandingZone(rowData.zone_id, rowData.zone_name);
        }
    });
});
</script>
