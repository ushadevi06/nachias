<div class="production-planning-wrapper">
    <!-- Filter Toolbar -->
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-label-primary px-3 py-2 fw-semibold" id="prodPlanningDateBadge">{{ date('d-m-Y') }}</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <label class="small text-muted mb-0 fw-semibold">Stage:</label>
            <select id="prod_planning_stage_select" class="form-select form-select-sm" style="width: 200px;">
                @foreach($operationStages ?? [] as $stg)
                    <option value="{{ $stg->id }}" {{ strtolower($stg->operation_stage_name) === 'cutting' || $stg->id == 1 ? 'selected' : '' }}>
                        {{ $stg->operation_stage_name }}
                    </option>
                @endforeach
            </select>
        </div>
    </div>

    <!-- KPI Summary Cards -->
    <div class="row row-cols-2 row-cols-md-4 row-cols-lg-7 g-2 mb-4">
        <div class="col">
            <div class="p-3 border rounded-3 text-center bg-white h-100">
                <span class="small fw-semibold d-block text-muted text-uppercase" style="font-size: 0.72rem;">Total Employees</span>
                <h5 class="mb-0 fw-bold mt-1 text-primary" id="ppSummaryEmployees">0</h5>
            </div>
        </div>
        <div class="col">
            <div class="p-3 border rounded-3 text-center bg-white h-100">
                <span class="small fw-semibold d-block text-muted text-uppercase" style="font-size: 0.72rem;">Working Hours</span>
                <h5 class="mb-0 fw-bold mt-1 text-info" id="ppSummaryHours">0.0</h5>
            </div>
        </div>
        <div class="col">
            <div class="p-3 border rounded-3 text-center bg-white h-100">
                <span class="small fw-semibold d-block text-muted text-uppercase" style="font-size: 0.72rem;">Plan Qty</span>
                <h5 class="mb-0 fw-bold mt-1 text-dark" id="ppSummaryPlan">0</h5>
            </div>
        </div>
        <div class="col">
            <div class="p-3 border rounded-3 text-center bg-white h-100">
                <span class="small fw-semibold d-block text-muted text-uppercase" style="font-size: 0.72rem;">Issue Qty</span>
                <h5 class="mb-0 fw-bold mt-1 text-secondary" id="ppSummaryIssue">0</h5>
            </div>
        </div>
        <div class="col">
            <div class="p-3 border rounded-3 text-center bg-white h-100">
                <span class="small fw-semibold d-block text-muted text-uppercase" style="font-size: 0.72rem;">Finish Qty</span>
                <h5 class="mb-0 fw-bold mt-1 text-success" id="ppSummaryFinish">0</h5>
            </div>
        </div>
        <div class="col">
            <div class="p-3 border rounded-3 text-center bg-white h-100">
                <span class="small fw-semibold d-block text-muted text-uppercase" style="font-size: 0.72rem;">Pending Qty</span>
                <h5 class="mb-0 fw-bold mt-1 text-danger" id="ppSummaryPending">0</h5>
            </div>
        </div>
        <div class="col">
            <div class="p-3 border rounded-3 text-center bg-white h-100">
                <span class="small fw-semibold d-block text-muted text-uppercase" style="font-size: 0.72rem;">Target Qty</span>
                <h5 class="mb-0 fw-bold mt-1 text-warning" id="ppSummaryTarget">-</h5>
                <small class="d-block mt-1 fw-semibold" id="ppSummaryTargetStatus"></small>
            </div>
        </div>
    </div>

    <!-- View Tabs -->
    <ul class="nav nav-tabs mb-3" id="ppReportTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-semibold" id="pp-detail-tab" data-pp-target="#ppDetailTabPane" type="button" role="tab" aria-controls="ppDetailTabPane" aria-selected="true">
                Cutting Details
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold" id="pp-summary-tab" data-pp-target="#ppServiceSummaryTabPane" type="button" role="tab" aria-controls="ppServiceSummaryTabPane" aria-selected="false">
                Service Summary
            </button>
        </li>
    </ul>

    <div id="ppReportTabContent">
        <!-- Tab 1: Cutting Details -->
        <div class="pp-tab-pane" id="ppDetailTabPane" role="tabpanel" aria-labelledby="pp-detail-tab">
            <!-- Client Register Format View -->
            <div id="ppRegisterViewContainer">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div class="d-flex align-items-center gap-2">
                <label class="small text-muted mb-0">Show</label>
                <select id="ppRegisterPageSize" class="form-select form-select-sm" style="width: 80px;">
                    <option value="10" selected>10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                    <option value="-1">All</option>
                </select>
                <label class="small text-muted mb-0">groups</label>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="input-group input-group-sm" style="max-width: 260px;">
                    <span class="input-group-text"><i class="ri ri-search-line"></i></span>
                    <input type="text" class="form-control" id="ppRegisterSearch" placeholder="Search Employee, Work, Cut No...">
                </div>
            </div>
        </div>

        <div class="table-responsive border rounded-2 bg-white position-relative" id="ppRegisterPrintableArea" style="min-height: 140px;">
            <div id="ppRegisterProcessing" class="dataTables_processing card" style="display: none;">
                <div class="d-flex align-items-center gap-2">
                    <div class="spinner-border spinner-border-sm text-primary" role="status">
                        <span class="visually-hidden">Processing...</span>
                    </div>
                    <span class="fw-semibold text-dark small">Processing...</span>
                </div>
            </div>
            <table class="table table-bordered table-sm align-middle mb-0" id="ppRegisterTable" style="font-size: 0.85rem;">
                <thead class="table-light text-center align-middle">
                    <tr>
                        <th style="width: 13%;">C.NO</th>
                        <th style="width: 15%;">Brand</th>
                        <th style="width: 16%;">Style</th>
                        <th style="width: 9%;">Qty</th>
                        <th style="width: 8%;">Hrs</th>
                        <th style="width: 13%;">Issue</th>
                        <th style="width: 13%;">Finish</th>
                        <th style="width: 13%;">Pending</th>
                    </tr>
                </thead>
                <tbody id="ppRegisterTableBody"></tbody>
            </table>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3" id="ppRegisterPaginationBar">
            <div class="small text-muted" id="ppRegisterPageInfo">Showing 0 to 0 of 0 groups</div>
            <nav aria-label="Register pagination">
                <ul class="pagination pagination-sm mb-0" id="ppRegisterPagination"></ul>
            </nav>
        </div>
            </div>
        </div>

        <!-- Tab 2: Service-Wise Summary -->
        <div class="pp-tab-pane d-none" id="ppServiceSummaryTabPane" role="tabpanel" aria-labelledby="pp-summary-tab">
            <div id="ppServiceSummaryContainer">
                <div class="table-responsive border rounded-2 bg-white">
                    <table class="table table-bordered table-sm align-middle mb-0" id="ppServiceSummaryTable" style="font-size: 0.85rem;">
                        <thead class="table-light text-center align-middle">
                            <tr>
                                <th class="text-start" style="width: 24%;">Service</th>
                                <th style="width: 9%;">Employees</th>
                                <th class="text-end" style="width: 9%;">Hrs</th>
                                <th class="text-end" style="width: 11%;">Issue</th>
                                <th class="text-end" style="width: 11%;">Finish</th>
                                <th class="text-end" style="width: 11%;">Pending</th>
                                <th class="text-end" style="width: 11%;">Target</th>
                                <th class="text-center" style="width: 14%;">Status</th>
                            </tr>
                        </thead>
                        <tbody id="ppServiceSummaryBody">
                            <tr><td colspan="8" class="text-center text-muted py-4">No records found for selected filters.</td></tr>
                        </tbody>
                        <tfoot id="ppServiceSummaryFoot"></tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
window.ppViewMode = 'register';
window.ppRegisterGroups = [];
window.ppRegisterPage = 1;

window.updatePpSummaryMeta = function(m) {
    if (!m) return;
    $('#ppSummaryEmployees').text(m.total_employees || 0);
    $('#ppSummaryHours').text(m.total_hours || '0.0');
    $('#ppSummaryPlan').text(m.total_plan || 0);
    $('#ppSummaryIssue').text(m.total_issue || 0);
    $('#ppSummaryFinish').text(m.total_finish || 0);
    $('#ppSummaryPending').text(m.total_pending || 0);
    $('#ppSummaryTarget').text(m.total_target || '-');

    var $statusEl = $('#ppSummaryTargetStatus');
    if (m.target_status_key === 'achieved') {
        $statusEl.attr('class', 'd-block mt-1 fw-semibold text-success').text(m.target_status + ' (' + m.target_pct + '%)');
    } else if (m.target_status_key === 'below') {
        $statusEl.attr('class', 'd-block mt-1 fw-semibold text-danger').text(m.target_status + ' (' + m.target_pct + '%)');
    } else {
        $statusEl.attr('class', 'd-block mt-1 fw-semibold text-muted').text('');
    }

    if (m.from_date && m.to_date) {
        $('#prodPlanningDateBadge').text(m.from_date === m.to_date ? m.from_date : (m.from_date + ' to ' + m.to_date));
    }
};

window.escapePpHtml = function(str) {
    return String(str === null || str === undefined ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
};

window.ppServiceSummaryDt = null;

window.formatPpTargetBadge = function(statusKey, statusText, pct, diffFmt) {
    var detail = (diffFmt && diffFmt !== '-') ? (diffFmt + ' | ' + pct + '%') : (pct + '%');
    if (statusKey === 'achieved') {
        return '<span class="badge bg-label-success">' + window.escapePpHtml(statusText) + ' (' + window.escapePpHtml(detail) + ')</span>';
    }
    if (statusKey === 'below') {
        return '<span class="badge bg-label-danger">' + window.escapePpHtml(statusText) + ' (' + window.escapePpHtml(detail) + ')</span>';
    }
    return '<span class="text-muted small">No Target</span>';
};

window.renderPpServiceSummary = function(groups) {
    if ($.fn.DataTable && $.fn.DataTable.isDataTable('#ppServiceSummaryTable')) {
        $('#ppServiceSummaryTable').DataTable().destroy();
    }

    if (!groups || !groups.length) {
        $('#ppServiceSummaryBody').html('<tr><td colspan="8" class="text-center text-muted py-4">No records found for selected filters.</td></tr>');
        $('#ppServiceSummaryFoot').html('');
        return;
    }

    var sumHrs = 0;
    var sumIssue = 0;
    var sumFinish = 0;
    var sumFinishTargeted = 0;
    var sumPending = 0;
    var sumTarget = 0;
    var html = '';

    groups.forEach(function(g) {
        var empCount = (g.employees && g.employees.length) ? g.employees.length : 1;
        var hrsVal = Number(g.service_hours || 0);
        var issueVal = Number(g.total_issue || 0);
        var finishVal = Number(g.total_finish || 0);
        var pendingVal = Number(g.total_pending || 0);
        var targetVal = Number(g.target || 0);

        sumHrs += hrsVal;
        sumIssue += issueVal;
        sumFinish += finishVal;
        if (targetVal > 0) sumFinishTargeted += finishVal;
        sumPending += pendingVal;
        sumTarget += targetVal;

        var statusHtml = window.formatPpTargetBadge(g.target_status_key, g.target_status, g.target_pct, g.target_diff_fmt);
        var workLabel = window.escapePpHtml(g.work)
            + (g.work_target_label ? ' <span class="text-muted fw-normal small">' + window.escapePpHtml(g.work_target_label) + '</span>' : '');

        html += '<tr>'
            + '<td class="fw-semibold text-start">' + workLabel + '</td>'
            + '<td class="text-center">' + empCount + '</td>'
            + '<td class="text-end" data-order="' + hrsVal + '">' + window.escapePpHtml(g.service_hours_fmt || hrsVal.toFixed(1)) + '</td>'
            + '<td class="text-end" data-order="' + issueVal + '">' + window.escapePpHtml(g.total_issue_fmt || issueVal.toLocaleString('en-IN')) + '</td>'
            + '<td class="text-end text-success fw-semibold" data-order="' + finishVal + '">' + window.escapePpHtml(g.total_finish_fmt || finishVal.toLocaleString('en-IN')) + '</td>'
            + '<td class="text-end text-danger" data-order="' + pendingVal + '">' + window.escapePpHtml(g.total_pending_fmt || pendingVal.toLocaleString('en-IN')) + '</td>'
            + '<td class="text-end fw-semibold" data-order="' + targetVal + '">' + window.escapePpHtml(g.target_fmt || (targetVal > 0 ? targetVal.toLocaleString('en-IN') : '-')) + '</td>'
            + '<td class="text-center">' + statusHtml + '</td>'
            + '</tr>';
    });

    var overallStatusHtml = '<span class="text-muted small">No Target</span>';
    if (sumTarget > 0) {
        var overallPct = Math.round((sumFinishTargeted / sumTarget) * 1000) / 10;
        var overallDiff = sumFinishTargeted - sumTarget;
        var overallDiffFmt = (overallDiff > 0 ? '+' : '') + overallDiff.toLocaleString('en-IN');
        var overallAchieved = sumFinishTargeted >= sumTarget;
        overallStatusHtml = window.formatPpTargetBadge(overallAchieved ? 'achieved' : 'below', overallAchieved ? 'Achieved' : 'Below Target', overallPct, overallDiffFmt);
    }

    var footHtml = '<tr class="table-secondary fw-bold">'
        + '<td class="text-start">TOTAL</td>'
        + '<td class="text-center">-</td>'
        + '<td class="text-end">' + sumHrs.toFixed(1) + '</td>'
        + '<td class="text-end">' + sumIssue.toLocaleString('en-IN') + '</td>'
        + '<td class="text-end text-success">' + sumFinish.toLocaleString('en-IN') + '</td>'
        + '<td class="text-end text-danger">' + sumPending.toLocaleString('en-IN') + '</td>'
        + '<td class="text-end">' + (sumTarget > 0 ? sumTarget.toLocaleString('en-IN') : '-') + '</td>'
        + '<td class="text-center">' + overallStatusHtml + '</td>'
        + '</tr>';

    $('#ppServiceSummaryBody').html(html);
    $('#ppServiceSummaryFoot').html(footHtml);

    if ($.fn.DataTable) {
        window.ppServiceSummaryDt = $('#ppServiceSummaryTable').DataTable({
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

window.buildRegisterRowsHtml = function(groups) {
    var html = '';
    groups.forEach(function(g) {
        var empGroups = (g.employees && g.employees.length)
            ? g.employees
            : [{ employee: g.employee, items: g.items || [], total_finish_fmt: g.total_finish_fmt }];

        var groupWorkTitle = window.escapePpHtml(g.work)
            + (g.work_target_label ? ' <span class="text-muted fw-normal small">' + window.escapePpHtml(g.work_target_label) + '</span>' : '');

        html += '<tr class="table-secondary fw-bold">'
            + '<td colspan="2"></td>'
            + '<td colspan="2" class="text-start text-dark">' + groupWorkTitle + '</td>'
            + '<td colspan="4" class="text-start text-primary">' + (empGroups.length === 1 ? window.escapePpHtml(g.employee) : '') + '</td>'
            + '</tr>';

        empGroups.forEach(function(eg) {
            if (empGroups.length > 1) {
                html += '<tr class="table-light fw-semibold">'
                    + '<td colspan="4"></td>'
                    + '<td colspan="4" class="text-start text-primary">' + window.escapePpHtml(eg.employee) + '</td>'
                    + '</tr>';
            }

            (eg.items || []).forEach(function(item) {
                html += '<tr>'
                    + '<td class="text-center fw-semibold">' + window.escapePpHtml(item.cut_no) + '</td>'
                    + '<td class="text-center">' + window.escapePpHtml(item.brand) + '</td>'
                    + '<td class="text-center">' + window.escapePpHtml(item.style) + '</td>'
                    + '<td class="text-center">' + window.escapePpHtml(item.qty) + '</td>'
                    + '<td class="text-end">' + window.escapePpHtml(item.hrs || '0.0') + '</td>'
                    + '<td class="text-end">' + window.escapePpHtml(item.issue) + '</td>'
                    + '<td class="text-end text-success fw-semibold">' + window.escapePpHtml(item.finish) + '</td>'
                    + '<td class="text-end text-danger">' + window.escapePpHtml(item.pending) + '</td>'
                    + '</tr>';
            });

            var egTargetText = (eg.target > 0)
                ? ('Target: ' + window.escapePpHtml(eg.target_fmt) + ' | ' + window.formatPpTargetBadge(eg.target_status_key, eg.target_status, eg.target_pct))
                : '';

            html += '<tr class="bg-light">'
                + '<td colspan="4" class="text-end text-muted small">' + egTargetText + '</td>'
                + '<td class="text-end fw-bold text-dark">' + window.escapePpHtml(eg.total_hours_fmt || '') + '</td>'
                + '<td></td>'
                + '<td class="text-end fw-bold text-dark border-top border-dark">' + window.escapePpHtml(eg.total_finish_fmt) + '</td>'
                + '<td></td>'
                + '</tr>';
        });

        if (empGroups.length > 1) {
            var gTargetText = (g.target > 0)
                ? ('Target: ' + window.escapePpHtml(g.target_fmt) + ' | ' + window.formatPpTargetBadge(g.target_status_key, g.target_status, g.target_pct))
                : '';
            html += '<tr class="table-secondary">'
                + '<td colspan="5" class="text-end small">' + gTargetText + '</td>'
                + '<td class="text-end fw-bold text-dark">' + window.escapePpHtml(g.work) + ' TOTAL</td>'
                + '<td class="text-end fw-bold text-dark border-top border-dark">' + window.escapePpHtml(g.total_finish_fmt) + '</td>'
                + '<td></td>'
                + '</tr>';
        }
    });
    return html;
};

window.renderProductionPlanningRegisterPage = function() {
    var totalGroups = window.ppRegisterGroups.length;
    if (!totalGroups) {
        $('#ppRegisterTableBody').html('<tr><td colspan="8" class="text-center text-muted py-4">No records found for selected filters.</td></tr>');
        $('#ppRegisterPageInfo').text('Showing 0 to 0 of 0 groups');
        $('#ppRegisterPagination').html('');
        return;
    }

    var pageSize = parseInt($('#ppRegisterPageSize').val(), 10) || 10;
    var totalPages = (pageSize < 0) ? 1 : Math.ceil(totalGroups / pageSize);
    if (window.ppRegisterPage > totalPages) window.ppRegisterPage = totalPages;
    if (window.ppRegisterPage < 1) window.ppRegisterPage = 1;

    var startIdx = (pageSize < 0) ? 0 : (window.ppRegisterPage - 1) * pageSize;
    var endIdx = (pageSize < 0) ? totalGroups : Math.min(startIdx + pageSize, totalGroups);
    var pageGroups = window.ppRegisterGroups.slice(startIdx, endIdx);

    $('#ppRegisterTableBody').html(window.buildRegisterRowsHtml(pageGroups));
    $('#ppRegisterPageInfo').text('Showing ' + (startIdx + 1) + ' to ' + endIdx + ' of ' + totalGroups + ' groups');

    var pagHtml = '';
    if (totalPages > 1) {
        pagHtml += '<li class="page-item ' + (window.ppRegisterPage === 1 ? 'disabled' : '') + '">'
            + '<a class="page-link pp-reg-page-btn" href="javascript:void(0);" data-page="' + (window.ppRegisterPage - 1) + '">Previous</a></li>';

        var startPage = Math.max(1, window.ppRegisterPage - 2);
        var endPage = Math.min(totalPages, startPage + 4);
        if (endPage - startPage < 4) {
            startPage = Math.max(1, endPage - 4);
        }

        for (var p = startPage; p <= endPage; p++) {
            pagHtml += '<li class="page-item ' + (p === window.ppRegisterPage ? 'active' : '') + '">'
                + '<a class="page-link pp-reg-page-btn" href="javascript:void(0);" data-page="' + p + '">' + p + '</a></li>';
        }

        pagHtml += '<li class="page-item ' + (window.ppRegisterPage === totalPages ? 'disabled' : '') + '">'
            + '<a class="page-link pp-reg-page-btn" href="javascript:void(0);" data-page="' + (window.ppRegisterPage + 1) + '">Next</a></li>';
    }
    $('#ppRegisterPagination').html(pagHtml);
};

window.loadProductionPlanningRegister = function() {
    var stageId = $('#prod_planning_stage_select').val() || 1;
    $('#active_report_title').text('📋 PRODUCTION PLANNING REPORT');

    var fromDateVal = $('.start_date').val();
    var toDateVal = $('.end_date').val();
    if (!fromDateVal && !toDateVal) {
        var todayFormatted = moment().format('DD-MM-YYYY');
        $('.start_date').val(todayFormatted);
        $('.end_date').val(todayFormatted);
        fromDateVal = todayFormatted;
        toDateVal = todayFormatted;
    }
    $('#prodPlanningDateBadge').text(fromDateVal === toDateVal ? fromDateVal : (fromDateVal + ' to ' + toDateVal));

    $('#ppRegisterProcessing').show();

    $.ajax({
        url: "{{ url('production_reports/ajax/production-planning') }}",
        type: 'GET',
        data: {
            view_mode: 'register',
            stage_id: stageId,
            from_date: fromDateVal,
            to_date: toDateVal,
            brand_id: $('select[name="brand_id"]').val(),
            unit_id: $('select[name="unit_id"]').val(),
            search: $('#ppRegisterSearch').val() || ''
        },
        success: function(res) {
            if (res && res.meta) {
                window.updatePpSummaryMeta(res.meta);
            }
            window.ppRegisterGroups = (res && res.register_groups) ? res.register_groups : [];
            window.renderPpServiceSummary(window.ppRegisterGroups);
            window.ppRegisterPage = 1;
            window.renderProductionPlanningRegisterPage();
        },
        error: function() {
            window.ppRegisterGroups = [];
            window.renderPpServiceSummary([]);
            $('#ppRegisterTableBody').html('<tr><td colspan="8" class="text-center text-danger py-4">Failed to load register data.</td></tr>');
            $('#ppRegisterPageInfo').text('Showing 0 to 0 of 0 groups');
            $('#ppRegisterPagination').html('');
        },
        complete: function() {
            $('#ppRegisterProcessing').hide();
            if (typeof showReportLoading === 'function') {
                showReportLoading(false);
            }
        }
    });
};

window.printProductionPlanningRegister = function() {
    var title = $('#active_report_title').text().replace('📋', '').trim();
    var dateText = $('#prodPlanningDateBadge').text();
    var allRowsHtml = window.ppRegisterGroups.length
        ? window.buildRegisterRowsHtml(window.ppRegisterGroups)
        : $('#ppRegisterTableBody').html();
    var theadHtml = $('#ppRegisterTable thead').prop('outerHTML');
    var summaryHtml = '';
    if (window.ppRegisterGroups.length) {
        var sumHrs = 0;
        var sumIssue = 0;
        var sumFinish = 0;
        var sumFinishTargeted = 0;
        var sumPending = 0;
        var sumTarget = 0;
        var sumRowsHtml = '';
        window.ppRegisterGroups.forEach(function(g) {
            var empCount = (g.employees && g.employees.length) ? g.employees.length : 1;
            var hrsVal = Number(g.service_hours || 0);
            var issueVal = Number(g.total_issue || 0);
            var finishVal = Number(g.total_finish || 0);
            var pendingVal = Number(g.total_pending || 0);
            var targetVal = Number(g.target || 0);
            sumHrs += hrsVal;
            sumIssue += issueVal;
            sumFinish += finishVal;
            if (targetVal > 0) sumFinishTargeted += finishVal;
            sumPending += pendingVal;
            sumTarget += targetVal;
            var statusLabel = (g.target > 0) ? (g.target_status + ' (' + (g.target_diff_fmt && g.target_diff_fmt !== '-' ? g.target_diff_fmt + ' | ' : '') + g.target_pct + '%)') : 'No Target';
            var statusColor = g.target_status_key === 'achieved' ? '#15803d' : (g.target_status_key === 'below' ? '#b91c1c' : '#64748b');
            var workPrintLabel = window.escapePpHtml(g.work)
                + (g.work_target_label ? ' <span style="font-weight:normal; color:#475569;">' + window.escapePpHtml(g.work_target_label) + '</span>' : '');
            sumRowsHtml += '<tr>'
                + '<td class="text-start fw-bold">' + workPrintLabel + '</td>'
                + '<td class="text-center">' + empCount + '</td>'
                + '<td class="text-end">' + window.escapePpHtml(g.service_hours_fmt || hrsVal.toFixed(1)) + '</td>'
                + '<td class="text-end">' + window.escapePpHtml(g.total_issue_fmt || issueVal.toLocaleString('en-IN')) + '</td>'
                + '<td class="text-end text-success fw-bold">' + window.escapePpHtml(g.total_finish_fmt || finishVal.toLocaleString('en-IN')) + '</td>'
                + '<td class="text-end text-danger">' + window.escapePpHtml(g.total_pending_fmt || pendingVal.toLocaleString('en-IN')) + '</td>'
                + '<td class="text-end fw-bold">' + window.escapePpHtml(g.target_fmt || '-') + '</td>'
                + '<td class="text-center fw-bold" style="color:' + statusColor + ';">' + window.escapePpHtml(statusLabel) + '</td>'
                + '</tr>';
        });
        var ovStatusLabel = 'No Target';
        var ovStatusColor = '#64748b';
        if (sumTarget > 0) {
            var ovPct = Math.round((sumFinishTargeted / sumTarget) * 1000) / 10;
            var ovDiff = sumFinishTargeted - sumTarget;
            var ovDiffFmt = (ovDiff > 0 ? '+' : '') + ovDiff.toLocaleString('en-IN');
            ovStatusLabel = (sumFinishTargeted >= sumTarget ? 'Achieved' : 'Below Target') + ' (' + ovDiffFmt + ' | ' + ovPct + '%)';
            ovStatusColor = sumFinishTargeted >= sumTarget ? '#15803d' : '#b91c1c';
        }
        summaryHtml = '<h4 style="margin: 14px 0 6px 0; font-size: 13px;">SERVICE SUMMARY</h4>'
            + '<table>'
            + '<thead><tr><th class="text-start">Service</th><th class="text-center">Employees</th><th class="text-end">Hrs</th><th class="text-end">Issue</th><th class="text-end">Finish</th><th class="text-end">Pending</th><th class="text-end">Target</th><th class="text-center">Status</th></tr></thead>'
            + '<tbody>' + sumRowsHtml + '</tbody>'
            + '<tfoot><tr class="table-secondary"><td class="text-start">TOTAL</td><td class="text-center">-</td><td class="text-end">' + sumHrs.toFixed(1) + '</td><td class="text-end">' + sumIssue.toLocaleString('en-IN') + '</td><td class="text-end">' + sumFinish.toLocaleString('en-IN') + '</td><td class="text-end">' + sumPending.toLocaleString('en-IN') + '</td><td class="text-end">' + (sumTarget > 0 ? sumTarget.toLocaleString('en-IN') : '-') + '</td><td class="text-center" style="color:' + ovStatusColor + ';">' + window.escapePpHtml(ovStatusLabel) + '</td></tr></tfoot>'
            + '</table>';
    }
    var tableHtml = '<table>' + theadHtml + '<tbody>' + allRowsHtml + '</tbody></table>' + summaryHtml;

    var printWin = window.open('', '_blank', 'width=1000,height=700');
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
        + '.table-secondary td { background: #e9ecef; font-weight: bold; }'
        + '.bg-light td { background: #fafafa; font-weight: bold; }'
        + '.text-center { text-align: center; } .text-end { text-align: right; } .text-start { text-align: left; }'
        + '@media print { @page { size: A4 portrait; margin: 10mm; } }'
        + '<' + '/style><' + '/head><body>'
        + '<h3>' + title + '<' + '/h3>'
        + '<div class="date-sub">Date: ' + dateText + '<' + '/div>'
        + tableHtml
        + '<' + '/body><' + '/html>');
    printWin.document.close();
    printWin.focus();
    setTimeout(function() { printWin.print(); }, 300);
};

window.initProductionPlanningTable = function() {
    window.loadProductionPlanningRegister();
};

var ppRegSearchTimer = null;
$(document).on('input', '#ppRegisterSearch', function() {
    clearTimeout(ppRegSearchTimer);
    ppRegSearchTimer = setTimeout(function() {
        window.loadProductionPlanningRegister();
    }, 300);
});

$(document).on('change', '#ppRegisterPageSize', function() {
    window.ppRegisterPage = 1;
    window.renderProductionPlanningRegisterPage();
});

$(document).on('click', '.pp-reg-page-btn', function() {
    var targetPage = parseInt($(this).data('page'), 10);
    if (!isNaN(targetPage) && !$(this).closest('.page-item').hasClass('disabled')) {
        window.ppRegisterPage = targetPage;
        window.renderProductionPlanningRegisterPage();
    }
});

$(document).on('click', '#ppReportTabs .nav-link', function() {
    var target = $(this).data('pp-target');
    if (!target) return;
    $('#ppReportTabs .nav-link').removeClass('active').attr('aria-selected', 'false');
    $(this).addClass('active').attr('aria-selected', 'true');
    $('#ppReportTabContent .pp-tab-pane').addClass('d-none');
    $(target).removeClass('d-none');
    if (target === '#ppServiceSummaryTabPane' && $.fn.DataTable && $.fn.DataTable.isDataTable('#ppServiceSummaryTable')) {
        $('#ppServiceSummaryTable').DataTable().columns.adjust();
    }
});

$(document).on('change', '#prod_planning_stage_select', function() {
    if (typeof window.initProductionPlanningTable === 'function') {
        window.initProductionPlanningTable();
    }
});
</script>
