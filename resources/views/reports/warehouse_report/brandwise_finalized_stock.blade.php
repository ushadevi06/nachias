<div id="brandwiseFinalizedPrintArea">
    <!-- Top Controls & Snapshot Mode -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-label-primary px-3 py-2">
                <i class="ri ri-checkbox-circle-line me-1"></i> Finalized FG Stock Taking Summary
            </span>
            <select id="finalized_session_mode" class="form-select form-select-sm" style="width: auto;">
                <option value="latest" selected>Latest Snapshot (Per Brand & Location)</option>
                <option value="all">All Finalized Sessions in Range</option>
            </select>
        </div>
    </div>

    <!-- Print-only Header -->
    <div class="d-none d-print-block mb-3 border-bottom pb-2">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-0 fw-bold">NACHIAS | BRAND-WISE FINALIZED STOCK ANALYSIS</h4>
                <small class="text-muted">System Stock vs Physical Scanned, Excess, Shortage, Difference & Final Stock</small>
            </div>
            <div class="text-end small text-muted" id="finalizedPrintDate"></div>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4" id="finalizedKpiRow">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border shadow-none h-100">
                <div class="card-body p-3">
                    <small class="text-muted d-block">System Stock</small>
                    <h5 class="mb-0 fw-bold text-dark" id="kpi_fin_system">0</h5>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border shadow-none h-100">
                <div class="card-body p-3">
                    <small class="text-muted d-block">Scanned (Final)</small>
                    <h5 class="mb-0 fw-bold text-primary" id="kpi_fin_scanned">0</h5>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border shadow-none h-100">
                <div class="card-body p-3">
                    <small class="text-muted d-block">Excess (+)</small>
                    <h5 class="mb-0 fw-bold text-success" id="kpi_fin_excess">0</h5>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border shadow-none h-100">
                <div class="card-body p-3">
                    <small class="text-muted d-block">Shortage (-)</small>
                    <h5 class="mb-0 fw-bold text-danger" id="kpi_fin_shortage">0</h5>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border shadow-none h-100">
                <div class="card-body p-3">
                    <small class="text-muted d-block">Net Difference</small>
                    <h5 class="mb-0 fw-bold" id="kpi_fin_diff">0</h5>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border shadow-none h-100">
                <div class="card-body p-3">
                    <small class="text-muted d-block">Accuracy %</small>
                    <h5 class="mb-0 fw-bold text-info" id="kpi_fin_accuracy">0%</h5>
                </div>
            </div>
        </div>
    </div>

    <!-- Brand-wise Table -->
    <div class="card-datatable table-responsive mb-4">
        <table id="brandwiseFinalizedStockTable" class="datatables-products table table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th class="fw-bold">BRAND</th>
                    <th class="text-end fw-bold">SYSTEM STOCK</th>
                    <th class="text-end fw-bold">SCANNED</th>
                    <th class="text-end fw-bold text-success">EXCESS</th>
                    <th class="text-end fw-bold text-danger">SHORTAGE</th>
                    <th class="text-end fw-bold">DIFFERENCE</th>
                    <th class="text-end fw-bold text-primary">FINAL</th>
                    <th class="text-center fw-bold">ACCURACY %</th>
                    <th class="text-end fw-bold">FINAL VALUE</th>
                </tr>
            </thead>
            <tbody></tbody>
            <tfoot class="table-light border-top">
                <tr class="bg-light fw-bold">
                    <th class="fw-bold text-start">TOTAL</th>
                    <th class="text-end fw-bold" id="finFootSystem">-</th>
                    <th class="text-end fw-bold" id="finFootScanned">-</th>
                    <th class="text-end fw-bold text-success" id="finFootExcess">-</th>
                    <th class="text-end fw-bold text-danger" id="finFootShortage">-</th>
                    <th class="text-end fw-bold" id="finFootDiff">-</th>
                    <th class="text-end fw-bold text-primary" id="finFootFinal">-</th>
                    <th class="text-center fw-bold" id="finFootAcc">-</th>
                    <th class="text-end fw-bold" id="finFootVal">-</th>
                </tr>
            </tfoot>
        </table>
    </div>

    <!-- Horizontal Bar Chart + Management Interpretation -->
    <div class="row g-4">
        <div class="col-12 col-lg-7">
            <div class="card border shadow-none h-100">
                <div class="card-header py-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold">Finalized Stock by Brand</h6>
                    <small class="text-muted">Final (Physical) vs System Stock</small>
                </div>
                <div class="card-body pt-3" id="finalizedBrandBarChart">
                    <div class="text-muted text-center py-4">Loading chart...</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-5">
            <div class="card border shadow-none h-100">
                <div class="card-header py-3 border-bottom">
                    <h6 class="mb-0 fw-bold">Key findings – management attention required</h6>
                </div>
                <div class="card-body pt-3 d-flex flex-column justify-content-between">
                    <ul class="mb-0 ps-3 d-flex flex-column gap-2" id="finalizedInsightsList">
                        <li class="text-muted">Loading key findings...</li>
                    </ul>
                    <div id="finalizedManagementDecision" class="mt-3 pt-2 border-top small text-dark" style="display: none;"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    #brandwiseFinalizedStockTable thead th {
        position: relative;
    }
    .fin-bar-row {
        margin-bottom: 12px;
    }
    .fin-bar-track {
        height: 20px;
        background-color: #f1f3f5;
        border-radius: 4px;
        overflow: hidden;
        position: relative;
    }
    .fin-bar-fill {
        height: 100%;
        background: linear-gradient(90deg, #5a5fe0 0%, #696cff 100%);
        border-radius: 4px;
        transition: width 0.4s ease;
    }
    @media print {
        body * {
            visibility: hidden;
        }
        #brandwiseFinalizedPrintArea, #brandwiseFinalizedPrintArea * {
            visibility: visible;
        }
        #brandwiseFinalizedPrintArea {
            position: absolute;
            left: 0;
            top: 0;
            width: 100%;
        }
        .no-print, .dataTables_length, .dataTables_filter, .dataTables_info, .dataTables_paginate {
            display: none !important;
        }
    }
</style>

<script>
    var finalizedDtInstance = null;
    var finalizedAjaxXhr = null;

    function finFmtNum(num) {
        return parseFloat(num || 0).toLocaleString('en-IN', { maximumFractionDigits: 0 });
    }

    function finFmtCurr(num) {
        return '₹' + parseFloat(num || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function renderFinalizedVisuals(json) {
        var summary = json.summary || {};
        var chart = json.chart || [];
        var insights = json.insights || [];

        $('#kpi_fin_system').text(finFmtNum(summary.system_qty));
        $('#kpi_fin_scanned').text(finFmtNum(summary.scanned_qty));
        $('#kpi_fin_excess').text('+' + finFmtNum(summary.excess_qty));
        $('#kpi_fin_shortage').text('-' + finFmtNum(summary.shortage_qty));

        var diff = parseFloat(summary.difference_qty || 0);
        var diffSign = diff > 0 ? '+' : '';
        $('#kpi_fin_diff')
            .text(diffSign + finFmtNum(diff))
            .removeClass('text-success text-danger text-dark')
            .addClass(diff > 0 ? 'text-success' : (diff < 0 ? 'text-danger' : 'text-dark'));

        $('#kpi_fin_accuracy').text((summary.accuracy_pct || 0) + '%');

        $('#finFootSystem').text(finFmtNum(summary.system_qty));
        $('#finFootScanned').text(finFmtNum(summary.scanned_qty));
        $('#finFootExcess').text('+' + finFmtNum(summary.excess_qty));
        $('#finFootShortage').text('-' + finFmtNum(summary.shortage_qty));
        $('#finFootDiff')
            .text(diffSign + finFmtNum(diff))
            .removeClass('text-success text-danger')
            .addClass(diff > 0 ? 'text-success' : (diff < 0 ? 'text-danger' : ''));
        $('#finFootFinal').text(finFmtNum(summary.final_qty));
        $('#finFootAcc').text((summary.accuracy_pct || 0) + '%');
        $('#finFootVal').text(finFmtCurr(summary.final_value));

        var $chart = $('#finalizedBrandBarChart');
        if (!chart.length) {
            $chart.html('<div class="text-muted text-center py-4">No finalized brand stock data found.</div>');
        } else {
            var maxVal = Math.max.apply(null, chart.map(function(c) { return Math.max(c.final_qty || 0, c.system_qty || 0); })) || 1;
            var html = '';
            chart.forEach(function(item) {
                var pct = Math.min(100, Math.round(((item.final_qty || 0) / maxVal) * 100));
                html += `
                    <div class="fin-bar-row">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-semibold text-dark">${item.brand}</span>
                            <span class="text-muted">Final: <strong class="text-primary">${finFmtNum(item.final_qty)}</strong> <span class="ms-1">(Sys: ${finFmtNum(item.system_qty)})</span></span>
                        </div>
                        <div class="fin-bar-track">
                            <div class="fin-bar-fill" style="width: ${pct}%;"></div>
                        </div>
                    </div>
                `;
            });
            $chart.html(html);
        }

        var $insights = $('#finalizedInsightsList');
        if (!insights.length) {
            $insights.html('<li class="text-muted">No key findings available for the selected filters.</li>');
        } else {
            $insights.html(insights.map(function(line) {
                return '<li>' + line + '</li>';
            }).join(''));
        }

        var decision = (json && json.management_decision) ? json.management_decision : '';
        var $decision = $('#finalizedManagementDecision');
        if (decision) {
            $decision.html('<strong>Management decision:</strong> ' + decision).show();
        } else {
            $decision.hide().empty();
        }
    }

    function initBrandwiseFinalizedStockTable() {
        if (finalizedAjaxXhr && finalizedAjaxXhr.readyState !== 4) {
            finalizedAjaxXhr.abort();
        }

        if (typeof window.showWarehouseReportLoading === 'function') {
            window.showWarehouseReportLoading(true);
        }

        finalizedAjaxXhr = $.ajax({
            url: "{{ url('warehouse_reports/ajax/brandwise-finalized-stock') }}",
            method: 'GET',
            dataType: 'json',
            data: {
                from_date: $('.start_date').val(),
                to_date: $('.end_date').val(),
                brand_id: $('select[name="brand_id"]').val(),
                warehouse_id: $('#filter_warehouse_id').val(),
                store_id: $('#filter_store_location_id').val(),
                session_mode: $('#finalized_session_mode').val() || 'latest',
                length: -1
            },
            success: function(json) {
                renderFinalizedVisuals(json || {});
                var rows = (json && json.data) ? json.data : [];

                if ($.fn.DataTable.isDataTable('#brandwiseFinalizedStockTable')) {
                    if (finalizedDtInstance) {
                        finalizedDtInstance.clear().rows.add(rows).draw();
                        return;
                    }
                    $('#brandwiseFinalizedStockTable').DataTable().clear().destroy();
                }
                finalizedDtInstance = $('#brandwiseFinalizedStockTable').DataTable({
                        data: rows,
                        autoWidth: false,
                        order: [[6, 'desc']],
                        pageLength: 25,
                        columns: [
                            {
                                data: 'brand',
                                render: function(data, type, row) {
                                    return `<div class="fw-bold text-dark">${data}</div><small class="text-muted">${row.session_count} session(s) • Last: ${row.last_finalized_at}</small>`;
                                }
                            },
                            {
                                data: 'system_qty',
                                className: 'text-end',
                                render: function(data) { return finFmtNum(data); }
                            },
                            {
                                data: 'scanned_qty',
                                className: 'text-end fw-semibold',
                                render: function(data) { return finFmtNum(data); }
                            },
                            {
                                data: 'excess_qty',
                                className: 'text-end text-success',
                                render: function(data) { return parseFloat(data) > 0 ? '+' + finFmtNum(data) : '0'; }
                            },
                            {
                                data: 'shortage_qty',
                                className: 'text-end text-danger',
                                render: function(data) { return parseFloat(data) > 0 ? '-' + finFmtNum(data) : '0'; }
                            },
                            {
                                data: 'difference_qty',
                                className: 'text-end fw-semibold',
                                render: function(data) {
                                    var v = parseFloat(data || 0);
                                    var cls = v > 0 ? 'text-success' : (v < 0 ? 'text-danger' : 'text-muted');
                                    var sign = v > 0 ? '+' : '';
                                    return `<span class="${cls}">${sign}${finFmtNum(v)}</span>`;
                                }
                            },
                            {
                                data: 'final_qty',
                                className: 'text-end fw-bold text-primary',
                                render: function(data) { return finFmtNum(data); }
                            },
                            {
                                data: 'accuracy_pct',
                                className: 'text-center',
                                render: function(data) {
                                    var v = parseFloat(data || 0);
                                    var badge = v >= 95 ? 'bg-label-success' : (v >= 85 ? 'bg-label-warning' : 'bg-label-danger');
                                    return `<span class="badge ${badge}">${v}%</span>`;
                                }
                            },
                            {
                                data: 'final_value',
                                className: 'text-end',
                                render: function(data) { return finFmtCurr(data); }
                            }
                        ]
                    });
            },
            error: function(xhr, status) {
                if (status !== 'abort') {
                    $('#finalizedBrandBarChart').html('<div class="text-danger text-center py-4">Failed to load finalized stock data.</div>');
                }
            },
            complete: function() {
                if (typeof window.showWarehouseReportLoading === 'function') {
                    window.showWarehouseReportLoading(false);
                }
                var $btn = $('#warehouseReportForm').find('button[type="submit"]');
                if ($btn.data('original-html')) {
                    $btn.html($btn.data('original-html')).prop('disabled', false);
                }
            }
        });
    }

    function printBrandwiseFinalizedReport() {
        $('#finalizedPrintDate').text('Generated: ' + new Date().toLocaleDateString('en-GB'));
        window.print();
    }

    $(document).on('change', '#finalized_session_mode', function() {
        initBrandwiseFinalizedStockTable();
    });
</script>
