<!-- Level 1: Main Despatch Tracking Table -->
<div id="despatchMainTableWrapper">
    <div class="card-datatable table-responsive">
        <table class="datatables-products table premium-table table-hover text-nowrap" id="despatchReportTable">
            <thead class="bg-light">
                <tr>
                    <th class="text-center">S.No</th>
                    <th>Sales Order No</th>
                    <th>OrderAxe Order No</th>
                    <th>Order Type</th>
                    <th>Sale Order Date</th>
                    <th>Sales Executive</th>
                    <th>Customer Name</th>
                    <th>Place</th>
                    <th>Zone</th>
                    <th class="text-center">Dhoti Shirts</th>
                    <th class="text-center">Dhoti Set</th>
                    <th class="text-center">White</th>
                    <th class="text-center">Bravo</th>
                    <th class="text-center">Deal</th>
                    <th class="text-center">Formal</th>
                    <th class="text-center fw-bold text-dark">Total Qty</th>
                    <th>Requested Delivery Date</th>
                    <th>Status</th>
                    <th class="text-center text-success fw-bold">Ordered Invoiced Qty</th>
                    <th class="text-center text-info fw-bold">Open Qty</th>
                    <th class="text-center text-primary fw-bold">Despatch Qty</th>
                    <th class="text-center text-danger fw-bold">Pending Qty</th>
                    <th class="text-center text-primary fw-bold">Pending Arts Nos</th>
                    <th>Partial D.Date</th>
                    <th>Despatch Complete Date</th>
                    <th>Reason for Delayed Delivery</th>
                </tr>
            </thead>
            <tbody></tbody>
            <tfoot class="bg-light fw-bold">
                <tr>
                    <th colspan="9" class="text-end text-uppercase">Total:</th>
                    <th class="text-center text-primary fw-bold" id="despatch_report_dhoti_qty">0</th>
                    <th class="text-center text-primary fw-bold" id="despatch_report_dhoti_set_qty">0</th>
                    <th class="text-center text-primary fw-bold" id="despatch_report_white_qty">0</th>
                    <th class="text-center text-primary fw-bold" id="despatch_report_bravo_qty">0</th>
                    <th class="text-center text-primary fw-bold" id="despatch_report_deal_qty">0</th>
                    <th class="text-center text-primary fw-bold" id="despatch_report_formal_qty">0</th>
                    <th class="text-center fw-bold text-dark" id="despatch_report_total_qty">0</th>
                    <th colspan="2"></th>
                    <th class="text-center text-success fw-bold" id="despatch_report_ordered_invoiced_qty">0</th>
                    <th class="text-center text-info fw-bold" id="despatch_report_open_order_qty">0</th>
                    <th class="text-center text-primary fw-bold" id="despatch_report_delivered_qty">0</th>
                    <th class="text-center text-danger fw-bold" id="despatch_report_pending_qty">0</th>
                    <th class="text-center text-primary fw-bold" id="despatch_report_pending_arts_qty">-</th>
                    <th colspan="3"></th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Level 2: In-Page Drilldown Container -->
<div id="despatchDrilldownWrapper" style="display: none;">
    <!-- Breadcrumb & Back Navigation -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 p-3 bg-light rounded-3 border">
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" onclick="backToDespatchMain()">
                <i class="ri ri-arrow-left-line me-1"></i> Back to Despatch Tracking
            </button>
            <span class="text-muted fw-semibold">
                Despatch Tracking &nbsp;<i class="ri ri-arrow-right-s-line"></i>&nbsp;
                <span class="text-dark fw-bold" id="despatchDrilldownBreadcrumb">Pending Items</span>
            </span>
        </div>
        <div>
            <span class="badge bg-danger rounded-pill px-3 py-2 fs-7" id="despatchDrilldownTotalBadge">Total Pending: 0</span>
        </div>
    </div>

    <!-- Order Info Header Card -->
    <div class="row g-3 mb-3 p-3 bg-white rounded-3 border shadow-xs" id="despatchDrilldownInfoCard">
        <div class="col-12 col-md-2">
            <span class="text-muted small d-block">Sales Order No:</span>
            <strong class="text-primary fs-6" id="drilldownSoNo">-</strong>
        </div>
        <div class="col-12 col-md-3">
            <span class="text-muted small d-block">Customer:</span>
            <strong class="text-dark" id="drilldownCustomer">-</strong>
        </div>
        <div class="col-12 col-md-2">
            <span class="text-muted small d-block">SO Date:</span>
            <strong class="text-dark" id="drilldownSoDate">-</strong>
        </div>
        <div class="col-12 col-md-2">
            <span class="text-muted small d-block">Order / Despatch Qty:</span>
            <strong class="text-dark fs-6"><span id="drilldownOrderQty">0</span> <span class="text-muted fw-normal">/</span> <span id="drilldownBilledQty" class="text-success">0</span></strong>
        </div>
        <div class="col-12 col-md-3">
            <span class="text-muted small d-block">Total Pending Qty:</span>
            <strong class="text-danger fs-5" id="drilldownPendingQty">0</strong>
        </div>
    </div>

    <!-- Tabs: 1. Pending Items | 2. Fabric Stocks -->
    <div class="row mb-3" id="despatchDrilldownTabsWrapper">
        <div class="col-12">
            <ul class="nav nav-pills p-1 bg-lighter rounded-3 d-inline-flex border" id="despatchDrilldownTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link active px-4 py-2 fw-semibold" id="tab-pending-items-btn" data-bs-toggle="pill" data-bs-target="#tab-pending-items-pane" role="tab" aria-controls="tab-pending-items-pane" aria-selected="true">
                        <i class="ri ri-list-check-2 me-1"></i> Pending Items
                        <span class="badge rounded-pill ms-2 drilldown-badge" id="badgePendingItemsCount">0</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link px-4 py-2 fw-semibold" id="tab-fabric-stock-btn" data-bs-toggle="pill" data-bs-target="#tab-fabric-stock-pane" role="tab" aria-controls="tab-fabric-stock-pane" aria-selected="false">
                        <i class="ri ri-t-shirt-2-line me-1"></i> Fabric Stocks
                        <span class="badge rounded-pill ms-2 drilldown-badge" id="badgeFabricStockCount">0</span>
                    </button>
                </li>
            </ul>
        </div>
    </div>

    <div id="despatchDrilldownLoader" class="text-center py-5" style="display: none;">
        <div class="spinner-border text-primary" role="status"></div>
        <p class="text-muted small mt-2">Loading data...</p>
    </div>

    <div class="tab-content" id="despatchDrilldownTabContent">
        <!-- Tab 1: Pending Items -->
        <div class="tab-pane fade show active" id="tab-pending-items-pane" role="tabpanel" aria-labelledby="tab-pending-items-btn">
            <div class="card-datatable table-responsive position-relative" style="min-height: 220px;">
                <table class="table table-bordered table-hover align-middle text-nowrap mb-0" id="despatchDrilldownTable" style="width: 100%;">
                    <thead class="bg-light">
                        <tr>
                            <th class="text-center" style="width: 50px;">S.No</th>
                            <th>Art No</th>
                            <th>Item Name</th>
                            <th class="text-center">Size</th>
                            <th class="text-center">Sleeve</th>
                            <th class="text-center text-danger fw-bold">Pending Qty</th>
                            <th class="text-center text-success fw-bold">FG Stocks</th>
                            <th>Cutting No</th>
                            <th>Unit</th>
                            <th>Stage Status</th>
                        </tr>
                    </thead>
                    <tbody id="despatchDrilldownTbody">
                    </tbody>
                    <tfoot class="bg-light fw-bold border-top">
                        <tr>
                            <th colspan="5" class="text-end text-uppercase">Total Pending Qty:</th>
                            <th class="text-center text-danger fs-6" id="despatchDrilldownTfootTotal">0</th>
                            <th colspan="4"></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Tab 2: Fabric Stocks -->
        <div class="tab-pane fade" id="tab-fabric-stock-pane" role="tabpanel" aria-labelledby="tab-fabric-stock-btn">
            <div class="card-datatable table-responsive position-relative" style="min-height: 220px;">
                <table class="table table-bordered table-hover align-middle text-nowrap mb-0" id="despatchFabricStockTable" style="width: 100%;">
                    <thead class="bg-light">
                        <tr>
                            <th class="text-center" style="width: 50px;">S.No</th>
                            <th>Art No</th>
                            <th class="text-center text-danger fw-bold">Order Pending Qty</th>
                            <th class="text-center text-info fw-bold">Fabric Stock</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody id="despatchFabricStockTbody">
                    </tbody>
                    <tfoot class="bg-light fw-bold border-top">
                        <tr>
                            <th colspan="2" class="text-end text-uppercase">Total Pending:</th>
                            <th class="text-center text-danger fs-6" id="despatchFabricTfootPending">0</th>
                            <th colspan="2"></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
    /* Sticky Columns specific styles */
    #despatch-report .table-responsive {
        overflow-x: auto;
    }
    
    .sticky-col-sno {
        position: sticky !important;
        left: 0;
        min-width: 60px;
        max-width: 60px;
        background-color: #fff !important;
        z-index: 1;
        box-shadow: inset -1px 0 0 #e2e8f0;
    }
    
    .sticky-col-so {
        position: sticky !important;
        left: 60px;
        min-width: 140px;
        max-width: 140px;
        background-color: #fff !important;
        z-index: 1;
        box-shadow: inset -1px 0 0 #e2e8f0;
    }
    
    .sticky-col-axe {
        position: sticky !important;
        left: 200px;
        min-width: 160px;
        max-width: 160px;
        background-color: #fff !important;
        z-index: 1;
        box-shadow: inset -1px 0 0 #e2e8f0;
    }

    #despatch-report thead .sticky-col-sno,
    #despatch-report thead .sticky-col-so,
    #despatch-report thead .sticky-col-axe {
        background-color: #f8f9fa !important;
        z-index: 3 !important;
    }

    #despatch-report tbody tr:hover .sticky-col-sno,
    #despatch-report tbody tr:hover .sticky-col-so,
    #despatch-report tbody tr:hover .sticky-col-axe {
        background-color: #f8faff !important;
    }
    
    /* Ensure DataTables doesn't hide sticky columns */
    #despatch-report .datatables-products th.sticky-col-sno,
    #despatch-report .datatables-products td.sticky-col-sno,
    #despatch-report .datatables-products th.sticky-col-so,
    #despatch-report .datatables-products td.sticky-col-so,
    #despatch-report .datatables-products th.sticky-col-axe,
    #despatch-report .datatables-products td.sticky-col-axe {
        display: table-cell !important;
    }

    /* Drilldown Segmented Capsule Tabs (matches Order Report Tab UI) */
    #despatchDrilldownTabs .nav-link {
        color: #566a7f;
        transition: all 0.2s ease-in-out;
    }
    #despatchDrilldownTabs .nav-link.active {
        background-color: #6a1b9a !important;
        color: #fff !important;
        box-shadow: 0 2px 4px 0 rgba(105, 108, 255, 0.4);
    }
    #despatchDrilldownTabs .nav-link.active .drilldown-badge {
        background-color: rgba(255, 255, 255, 0.25) !important;
        color: #ffffff !important;
    }
    #despatchDrilldownTabs .nav-link:not(.active) .drilldown-badge {
        background-color: #e2e8f0 !important;
        color: #4b5563 !important;
    }
</style>

<script>
window.drillDownToDespatchPending = function(soId, soNo) {
    $('#despatchMainTableWrapper').hide();
    $('#despatchDrilldownWrapper').fadeIn(150);

    $('#despatchDrilldownBreadcrumb').text('Order No: ' + (soNo || ('#' + soId)));
    $('#drilldownSoNo').text(soNo || ('#' + soId));
    $('#drilldownCustomer').text('Loading...');
    $('#drilldownSoDate').text('-');
    $('#drilldownPendingQty').text('-');
    $('#despatchDrilldownTotalBadge').text('Loading...');

    if ($.fn.DataTable.isDataTable('#despatchDrilldownTable')) {
        try {
            $('#despatchDrilldownTable').DataTable().destroy();
        } catch(e) {}
    }
    if ($.fn.DataTable.isDataTable('#despatchFabricStockTable')) {
        try {
            $('#despatchFabricStockTable').DataTable().destroy();
        } catch(e) {}
    }

    $('#despatchDrilldownTbody').empty();
    $('#despatchFabricStockTbody').empty();
    $('#despatchDrilldownLoader').show();
    $('#despatchDrilldownTabsWrapper, #despatchDrilldownTabContent').hide();

    $.ajax({
        url: "{{ url('sales_marketing_reports/lost_items_detail') }}/" + soId,
        type: 'GET',
        dataType: 'json',
        success: function(res) {
            $('#despatchDrilldownLoader').hide();
            $('#despatchDrilldownTabsWrapper, #despatchDrilldownTabContent').show();
            $('#tab-pending-items-btn').tab('show');

            $('#drilldownCustomer').text(res.customer || '-');
            $('#drilldownSoDate').text(res.so_date || '-');
            var totalPending = res.total_lost_qty || '0';

            $('#drilldownOrderQty').text(res.order_qty || '0');
            $('#drilldownBilledQty').text(res.delivered_qty || '0');
            $('#drilldownPendingQty').text(totalPending);

            $('#despatchDrilldownTotalBadge').text('Total Pending: ' + totalPending + ' pcs');
            $('#despatchDrilldownTfootTotal').text(totalPending);

            // 1. Populate Tab 1: Pending Items Table
            var items = res.items || res.data || [];
            var tbody = $('#despatchDrilldownTbody');
            tbody.empty();

            if (!items.length) {
                tbody.html('<tr><td colspan="10" class="text-center py-4 text-muted"><i class="ri-checkbox-circle-line ri-2x text-success d-block mb-1"></i>No pending items for this order. All items delivered!</td></tr>');
            } else {
                items.forEach(function(item, idx) {
                    var artNo = item.art_no_raw || item.art_no || '-';
                    var name = item.description || item.item_name || item.sku || '-';
                    var size = item.size || '-';
                    var sleeve = item.sleeve || '-';
                    var qty = item.qty_raw !== undefined ? item.qty_raw : (parseFloat(item.qty) || 0);
                    var fgStock = item.fg_stock_html || (item.fg_stock > 0 ? ('<span class="badge bg-label-success fw-bold">' + item.fg_stock + ' pcs</span>') : '<span class="text-muted fw-bold">0</span>');
                    var cuttingNo = item.cutting_no_html || '<span class="text-muted">-</span>';
                    var unit = item.unit_html || '<span class="text-muted">-</span>';
                    var stageStatus = item.stage_status_html || '<span class="badge bg-label-secondary">Not in Production</span>';

                    var row = '<tr>' +
                        '<td class="text-center fw-semibold text-muted">' + (idx + 1) + '</td>' +
                        '<td class="fw-bold text-primary">' + artNo + '</td>' +
                        '<td class="fw-medium text-dark">' + name + '</td>' +
                        '<td class="text-center">' + size + '</td>' +
                        '<td class="text-center">' + sleeve + '</td>' +
                        '<td class="text-center text-danger fw-bold">' + Number(qty).toLocaleString('en-IN') + '</td>' +
                        '<td class="text-center">' + fgStock + '</td>' +
                        '<td>' + cuttingNo + '</td>' +
                        '<td>' + unit + '</td>' +
                        '<td>' + stageStatus + '</td>' +
                    '</tr>';
                    tbody.append(row);
                });
            }

            $('#badgePendingItemsCount').text(items.length);

            $('#despatchDrilldownTable').DataTable({
                processing: true,
                paging: true,
                pageLength: 10,
                lengthMenu: [[10, 25, 50, -1], [10, 25, 50, "All"]],
                searching: true,
                ordering: true,
                info: true,
                autoWidth: false,
                dom: '<"row mb-2 align-items-center"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6 d-flex justify-content-center justify-content-md-end"f>>rt<"row mt-2 align-items-center"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6 d-flex justify-content-md-end"p>>',
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search pending items...",
                    lengthMenu: "Show _MENU_ entries"
                },
                drawCallback: function() {
                    $('[data-bs-toggle="tooltip"]').tooltip();
                }
            });

            // 2. Populate Tab 2: Fabric Stocks Table (Art No wise)
            var fabrics = res.fabric_summary || [];
            var fabTbody = $('#despatchFabricStockTbody');
            fabTbody.empty();
            var totalFabPending = 0;

            if (!fabrics.length) {
                fabTbody.html('<tr><td colspan="5" class="text-center py-4 text-muted"><i class="ri-information-line ri-2x text-info d-block mb-1"></i>No fabric stock records found for this order.</td></tr>');
            } else {
                fabrics.forEach(function(fab, fIdx) {
                    totalFabPending += parseFloat(fab.total_pending_qty) || 0;
                    var fRow = '<tr>' +
                        '<td class="text-center fw-semibold text-muted">' + (fIdx + 1) + '</td>' +
                        '<td class="fw-bold text-primary">' + (fab.art_no || '-') + '</td>' +
                        '<td class="text-center text-danger fw-bold">' + Number(fab.total_pending_qty).toLocaleString('en-IN') + ' pcs</td>' +
                        '<td class="text-center">' + (fab.fabric_stock_html || '-') + '</td>' +
                        '<td class="text-center">' + (fab.status_html || '-') + '</td>' +
                    '</tr>';
                    fabTbody.append(fRow);
                });
            }

            $('#despatchFabricTfootPending').text(Number(totalFabPending).toLocaleString('en-IN') + ' pcs');
            $('#badgeFabricStockCount').text(fabrics.length);

            $('#despatchFabricStockTable').DataTable({
                processing: true,
                paging: true,
                pageLength: 10,
                lengthMenu: [[10, 25, 50, -1], [10, 25, 50, "All"]],
                searching: true,
                ordering: true,
                info: true,
                autoWidth: false,
                dom: '<"row mb-2 align-items-center"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6 d-flex justify-content-center justify-content-md-end"f>>rt<"row mt-2 align-items-center"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6 d-flex justify-content-md-end"p>>',
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search fabric stocks...",
                    lengthMenu: "Show _MENU_ entries"
                },
                drawCallback: function() {
                    $('[data-bs-toggle="tooltip"]').tooltip();
                }
            });

            // Adjust columns on tab switch
            $('#despatchDrilldownTabs button[data-bs-toggle="pill"]').off('shown.bs.tab').on('shown.bs.tab', function(e) {
                $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
            });
        },
        error: function(err) {
            $('#despatchDrilldownLoader').hide();
            $('#despatchDrilldownTabsWrapper, #despatchDrilldownTabContent').show();
            $('#despatchDrilldownTbody').html('<tr><td colspan="10" class="text-center py-4 text-danger"><i class="ri-error-warning-line ri-2x d-block mb-1"></i>Failed to load pending items. Please try again.</td></tr>');
        }
    });
};

window.showDespatchPendingItems = window.drillDownToDespatchPending;

window.backToDespatchMain = function() {
    $('#despatchDrilldownWrapper').hide();
    $('#despatchMainTableWrapper').fadeIn(150);
    if ($.fn.DataTable.isDataTable('#despatchReportTable')) {
        $('#despatchReportTable').DataTable().columns.adjust();
    }
};

window.toggleCuttingExpansion = function(uniqueId, btnElem, count) {
    var $extras = $('.extra-cut-' + uniqueId);
    var $btn = $(btnElem);
    if ($extras.is(':visible')) {
        $extras.slideUp(150);
        $btn.html('+ ' + count + ' more <i class="ri-arrow-down-s-line"></i>')
            .removeClass('bg-label-secondary text-secondary')
            .addClass('bg-label-info text-primary');
    } else {
        $extras.slideDown(150);
        $btn.html('Show less <i class="ri-arrow-up-s-line"></i>')
            .removeClass('bg-label-info text-primary')
            .addClass('bg-label-secondary text-secondary');
    }
};
</script>
