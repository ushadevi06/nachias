<div class="employee-service-matrix-wrapper">
    <!-- Filter Toolbar -->
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-label-primary px-3 py-2 fw-semibold" id="esmDateBadge">{{ date('d-m-Y') }}</span>
        </div>
        <div class="d-flex align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <label class="small text-muted mb-0 fw-semibold">Stage:</label>
                <select id="esm_stage_select" class="form-select form-select-sm" style="width: 190px;">
                    <option value="">All Stages</option>
                    @foreach($operationStages ?? [] as $stg)
                        <option value="{{ $stg->id }}" {{ strtolower($stg->operation_stage_name) === 'cutting' ? 'selected' : '' }}>
                            {{ $stg->operation_stage_name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex align-items-center gap-2">
                <label class="small text-muted mb-0 fw-semibold">Department:</label>
                <select id="esm_department_select" class="form-select form-select-sm" style="width: 190px;">
                    <option value="">All Departments</option>
                    @foreach($departments ?? [] as $dept)
                        <option value="{{ $dept->id }}" {{ strtolower($dept->department) === 'cutting' ? 'selected' : '' }}>
                            {{ $dept->department }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    <!-- KPI Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-4 col-6">
            <div class="p-3 border rounded-3 text-center bg-white">
                <span class="small fw-semibold d-block text-muted text-uppercase" style="font-size: 0.72rem;">Total Employees</span>
                <h5 class="mb-0 fw-bold mt-1 text-primary" id="esmSummaryEmployees">0</h5>
            </div>
        </div>
        <div class="col-md-4 col-6">
            <div class="p-3 border rounded-3 text-center bg-white">
                <span class="small fw-semibold d-block text-muted text-uppercase" style="font-size: 0.72rem;">Active Services</span>
                <h5 class="mb-0 fw-bold mt-1 text-info" id="esmSummaryServices">0</h5>
            </div>
        </div>
        <div class="col-md-4 col-12">
            <div class="p-3 border rounded-3 text-center bg-white">
                <span class="small fw-semibold d-block text-muted text-uppercase" style="font-size: 0.72rem;">Total Completed Qty</span>
                <h5 class="mb-0 fw-bold mt-1 text-success" id="esmSummaryGrandTotal">0</h5>
            </div>
        </div>
    </div>

    <!-- Matrix Table -->
    <div class="border rounded-2 bg-white p-3 position-relative" style="min-height: 160px;">
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle mb-0 w-100" id="esmMatrixTable" style="font-size: 0.85rem;">
                <thead class="table-light text-center align-middle" id="esmTableHead">
                    <tr>
                        <th style="width: 55px;">S.No</th>
                        <th class="text-start" style="min-width: 180px;">Employee</th>
                        <th style="width: 100px;">Total</th>
                    </tr>
                </thead>
                <tbody id="esmTableBody">
                    <tr><td colspan="3" class="text-center text-muted py-4">Loading...</td></tr>
                </tbody>
                <tfoot id="esmTableFoot"></tfoot>
            </table>
        </div>
    </div>
</div>

<script>
window.esmLastPayload = { columns: [], rows: [], totals: {}, meta: {} };
window.esmDt = null;

window.escapeEsmHtml = function(str) {
    return String(str === null || str === undefined ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
};

window.renderEsmMatrix = function(res) {
    if ($.fn.DataTable && $.fn.DataTable.isDataTable('#esmMatrixTable')) {
        $('#esmMatrixTable').DataTable().clear().destroy();
        window.esmDt = null;
    }

    var columns = (res && res.columns) ? res.columns : [];
    var rows = (res && res.rows) ? res.rows : [];
    var totals = (res && res.totals) ? res.totals : {};
    var meta = (res && res.meta) ? res.meta : {};

    window.esmLastPayload = { columns: columns, rows: rows, totals: totals, meta: meta };

    $('#esmSummaryEmployees').text(meta.total_employees || 0);
    $('#esmSummaryServices').text(meta.total_services || 0);
    $('#esmSummaryGrandTotal').text(meta.grand_total || '0');
    if (meta.from_date && meta.to_date) {
        $('#esmDateBadge').text(meta.from_date === meta.to_date ? meta.from_date : (meta.from_date + ' to ' + meta.to_date));
    }

    var headHtml = '<tr>'
        + '<th style="width: 55px;">S.No</th>'
        + '<th class="text-start" style="min-width: 180px;">Employee</th>';
    columns.forEach(function(col) {
        headHtml += '<th title="' + window.escapeEsmHtml(col.full_name || col.name) + '" style="min-width: 90px;">'
            + window.escapeEsmHtml(col.name) + '</th>';
    });
    headHtml += '<th style="min-width: 95px;">Total</th></tr>';
    $('#esmTableHead').html(headHtml);

    var totalCols = columns.length + 3;
    if (!rows.length) {
        $('#esmTableBody').html('<tr><td colspan="' + totalCols + '" class="text-center text-muted py-4">No records found for selected filters.</td></tr>');
        $('#esmTableFoot').html('');
        return;
    }

    var bodyHtml = '';
    rows.forEach(function(r) {
        bodyHtml += '<tr>'
            + '<td class="text-center text-muted">' + window.escapeEsmHtml(r.s_no) + '</td>'
            + '<td class="text-start fw-semibold">' + window.escapeEsmHtml(r.name) + '</td>';
        columns.forEach(function(col) {
            var val = (r.services && r.services[col.id]) ? r.services[col.id] : '';
            var rawVal = (r.services_raw && r.services_raw[col.id]) ? Number(r.services_raw[col.id]) : 0;
            bodyHtml += '<td class="text-center fw-semibold" data-order="' + rawVal + '">' + window.escapeEsmHtml(val) + '</td>';
        });
        var rowTotalRaw = Number(r.row_total || 0);
        bodyHtml += '<td class="text-end fw-bold text-primary" data-order="' + rowTotalRaw + '">' + window.escapeEsmHtml(r.row_total_fmt || '') + '</td></tr>';
    });
    $('#esmTableBody').html(bodyHtml);

    var svcTotals = totals.services || {};
    var footHtml = '<tr class="table-secondary fw-bold">'
        + '<td colspan="2" class="text-start">TOTAL</td>';
    columns.forEach(function(col) {
        var tVal = svcTotals[col.id] !== undefined ? svcTotals[col.id] : '0';
        footHtml += '<td class="text-center">' + window.escapeEsmHtml(tVal) + '</td>';
    });
    footHtml += '<td class="text-end text-primary">' + window.escapeEsmHtml(totals.grand_total_fmt || '0') + '</td></tr>';
    $('#esmTableFoot').html(footHtml);

    if ($.fn.DataTable) {
        window.esmDt = $('#esmMatrixTable').DataTable({
            processing: true,
            pageLength: 10,
            lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'All']],
            ordering: true,
            searching: true,
            paging: true,
            info: true,
            autoWidth: false,
            destroy: true
        });
    }
};

window.loadEmployeeServiceMatrix = function() {
    $('#active_report_title').text('📊 EMPLOYEE SERVICE REPORT');

    var fromDateVal = $('.start_date').val();
    var toDateVal = $('.end_date').val();
    if (!fromDateVal && !toDateVal) {
        var todayFormatted = moment().format('DD-MM-YYYY');
        $('.start_date').val(todayFormatted);
        $('.end_date').val(todayFormatted);
        fromDateVal = todayFormatted;
        toDateVal = todayFormatted;
    }
    $('#esmDateBadge').text(fromDateVal === toDateVal ? fromDateVal : (fromDateVal + ' to ' + toDateVal));

    $.ajax({
        url: "{{ url('production_reports/ajax/employee-service-matrix') }}",
        type: 'GET',
        data: {
            stage_id: $('#esm_stage_select').val() || '',
            department_id: $('#esm_department_select').val() || '',
            from_date: fromDateVal,
            to_date: toDateVal,
            brand_id: $('select[name="brand_id"]').val(),
            unit_id: $('select[name="unit_id"]').val(),
            search: $('#esmSearch').val() || ''
        },
        success: function(res) {
            window.renderEsmMatrix(res || {});
        },
        error: function() {
            window.renderEsmMatrix({ columns: [], rows: [], totals: {}, meta: {} });
            $('#esmTableBody').html('<tr><td colspan="3" class="text-center text-danger py-4">Failed to load matrix data.</td></tr>');
        },
        complete: function() {
            if (typeof showReportLoading === 'function') {
                showReportLoading(false);
            }
        }
    });
};

window.printEmployeeServiceMatrix = function() {
    var title = 'EMPLOYEE SERVICE REPORT';
    var dateText = $('#esmDateBadge').text();
    var payload = window.esmLastPayload || { columns: [], rows: [], totals: {}, meta: {} };
    var meta = payload.meta || {};
    var columns = payload.columns || [];
    var rows = payload.rows || [];
    var totals = payload.totals || {};

    var subText = 'Date: ' + dateText
        + (meta.stage_name ? ' | Stage: ' + meta.stage_name : '')
        + (meta.department_name ? ' | Department: ' + meta.department_name : '');

    var theadHtml = '<thead><tr><th>S.No</th><th class="text-start">Employee</th>';
    columns.forEach(function(col) {
        theadHtml += '<th>' + window.escapeEsmHtml(col.name) + '</th>';
    });
    theadHtml += '<th class="text-end">Total</th></tr></thead>';

    var tbodyHtml = '<tbody>';
    rows.forEach(function(r) {
        tbodyHtml += '<tr><td class="text-center">' + window.escapeEsmHtml(r.s_no) + '</td>'
            + '<td class="text-start">' + window.escapeEsmHtml(r.name) + '</td>';
        columns.forEach(function(col) {
            var val = (r.services && r.services[col.id]) ? r.services[col.id] : '';
            tbodyHtml += '<td class="text-center">' + window.escapeEsmHtml(val) + '</td>';
        });
        tbodyHtml += '<td class="text-end">' + window.escapeEsmHtml(r.row_total_fmt || '') + '</td></tr>';
    });
    tbodyHtml += '</tbody>';

    var svcTotals = totals.services || {};
    var tfootHtml = '<tfoot><tr><td colspan="2" class="text-start">TOTAL</td>';
    columns.forEach(function(col) {
        var tVal = svcTotals[col.id] !== undefined ? svcTotals[col.id] : '0';
        tfootHtml += '<td class="text-center">' + window.escapeEsmHtml(tVal) + '</td>';
    });
    tfootHtml += '<td class="text-end">' + window.escapeEsmHtml(totals.grand_total_fmt || '0') + '</td></tr></tfoot>';

    var tableHtml = '<table>' + theadHtml + tbodyHtml + tfootHtml + '</table>';

    var printWin = window.open('', '_blank', 'width=1100,height=750');
    if (!printWin) {
        window.print();
        return;
    }
    printWin.document.write('<!DOCTYPE html><html><head><title>' + title + '<' + '/title>'
        + '<style>'
        + 'body { font-family: Arial, sans-serif; margin: 16px; color: #111; }'
        + 'h3 { text-align: center; margin: 0 0 4px 0; font-size: 16px; }'
        + '.date-sub { text-align: center; font-size: 12px; color: #555; margin-bottom: 12px; }'
        + 'table { width: 100%; border-collapse: collapse; font-size: 11px; }'
        + 'th, td { border: 1px solid #333; padding: 4px 6px; }'
        + 'th { background: #f2f2f2; text-align: center; }'
        + 'tfoot td { background: #e9ecef; font-weight: bold; }'
        + '.text-center { text-align: center; } .text-end { text-align: right; } .text-start { text-align: left; }'
        + '@media print { @page { size: A4 landscape; margin: 10mm; } }'
        + '<' + '/style><' + '/head><body>'
        + '<h3>' + title + '<' + '/h3>'
        + '<div class="date-sub">' + subText + '<' + '/div>'
        + tableHtml
        + '<' + '/body><' + '/html>');
    printWin.document.close();
    printWin.focus();
    setTimeout(function() { printWin.print(); }, 300);
};

window.initEmployeeServiceMatrixTable = function() {
    window.loadEmployeeServiceMatrix();
};

$(document).on('change', '#esm_stage_select, #esm_department_select', function() {
    if (typeof window.initEmployeeServiceMatrixTable === 'function') {
        window.initEmployeeServiceMatrixTable();
    }
});
</script>
