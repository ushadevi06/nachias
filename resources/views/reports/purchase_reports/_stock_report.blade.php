@php
    $storeCategoryId = $storeCategoryId ?? ($isFabric ? 1 : 2);
    $storeLabel = $storeLabel ?? ($isFabric ? 'Fabric Store' : ((int) $storeCategoryId === 7 ? 'Dhoties Store' : 'Accessories Store'));
@endphp
<style>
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
        text-align: center;
    }

    #stockLevel1Container,
    #stockLevel2Container .table-responsive {
        overflow-x: auto;
    }

    .acc-drill-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 10;
        background-color: #f1f5f9;
    }

    .acc-drill-scroll {
        max-height: 60vh;
        overflow: auto;
    }

    /* Responsive polish for Stock Report tables */
    .datatables-stock td.dtr-control,
    #accBrandItemsTable td.dtr-control,
    #stockDrilldownTable td.dtr-control,
    #accDrilldownTable td.dtr-control {
        cursor: pointer;
    }

    #stockDrilldownTable tfoot td {
        white-space: nowrap;
    }

    #stockDrilldownTable,
    #accDrilldownTable {
        width: 100% !important;
    }

    table.dataTable > tbody > tr.child > td.child {
        padding: 0.6rem 1rem !important;
        white-space: normal !important;
        background-color: #fafbfc;
    }

    table.dataTable > tbody > tr.child ul.dtr-details {
        display: block;
        width: 100%;
        max-width: 100%;
        box-sizing: border-box;
        padding: 0;
        margin: 0;
    }

    table.dataTable > tbody > tr.child ul.dtr-details > li {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        padding: 0.4rem 0;
        border-bottom: 1px dashed #e2e8f0;
        font-size: 0.8rem;
        white-space: normal;
        word-break: break-word;
    }

    table.dataTable > tbody > tr.child ul.dtr-details > li .dtr-title {
        flex: 0 0 auto;
        font-weight: 700;
        color: #475569;
    }

    table.dataTable > tbody > tr.child ul.dtr-details > li .dtr-data {
        flex: 1 1 auto;
        text-align: right;
        white-space: normal;
        word-break: break-word;
        overflow-wrap: anywhere;
    }

    table.dataTable > tbody > tr.child ul.dtr-details > li:last-child {
        border-bottom: none;
    }

    @media (max-width: 991.98px) {
        .datatables-stock th,
        .datatables-stock td,
        #accBrandItemsTable th,
        #accBrandItemsTable td {
            font-size: 0.78rem !important;
            padding: 0.45rem 0.5rem !important;
        }

        .datatables-stock th:nth-child(2),
        .datatables-stock td:nth-child(2),
        #accBrandItemsTable th:nth-child(2),
        #accBrandItemsTable td:nth-child(2) {
            white-space: normal;
            word-break: break-word;
            min-width: 140px;
        }
    }

    @media (max-width: 767.98px) {
        .datatables-stock_wrapper .dataTables_filter,
        #accBrandItemsTable_wrapper .dataTables_filter,
        .datatables-stock_wrapper .dataTables_length,
        #accBrandItemsTable_wrapper .dataTables_length {
            text-align: left !important;
            justify-content: flex-start !important;
            margin-bottom: 0.5rem;
        }

        .datatables-stock_wrapper .dataTables_filter input,
        #accBrandItemsTable_wrapper .dataTables_filter input {
            width: 100% !important;
            margin-left: 0 !important;
            margin-top: 0.25rem;
        }
    }
</style>

<!-- Breadcrumb Bar for Drilldown -->
<div class="mb-3 d-flex align-items-center" id="stockDrilldownBreadcrumbs" style="display: none !important;">
    <button class="btn btn-sm btn-outline-secondary me-2" onclick="renderStockLevel1()" id="btnBackToStockReport">
        <i class="ri ri-arrow-left-line me-1"></i> Back
    </button>
    <span class="text-dark fw-bold" id="stockBreadcrumbText">Stock Report</span>
</div>

<!-- Level 1: Stock Summary Table -->
<div id="stockLevel1Container" class="table-responsive">
    <table class="table premium-table mb-0 datatables-stock">
        @if($isFabric)
        <thead>
            <tr>
                <th>#</th>
                <th class="text-start ps-3">PRODUCT GROUP</th>
                <th>WIDTH</th>
                <th>OPENING METERS</th>
                <th>INWARD METERS</th>
                <th>OUTWARD METERS</th>
                <th>CLOSING METERS</th>
                <th>CLOSING VALUE (₹)</th>
                <th>AVERAGE</th>
                <th>AVERAGE SHIRTS</th>
            </tr>
        </thead>
        <tbody></tbody>
        <tfoot>
            <tr class="fw-bold" style="background: #f1f5f9;">
                <td colspan="3" class="text-end">TOTAL</td>
                <td id="footer-stock-opening">0.00</td>
                <td id="footer-stock-inward" class="text-success">0.00</td>
                <td id="footer-stock-outward" class="text-danger">0.00</td>
                <td id="footer-stock-closing">0.00</td>
                <td id="footer-stock-closing-value" class="text-primary">₹ 0.00</td>
                <td id="footer-stock-average" class="text-center">-</td>
                <td id="footer-stock-avg-shirts">0.00</td>
            </tr>
        </tfoot>
        @else
        <thead>
            <tr>
                <th>#</th>
                <th class="text-start ps-3">BRAND NAME</th>
                <th>OPENING QTY</th>
                <th>INWARD QTY</th>
                <th>OUTWARD QTY</th>
                <th>CLOSING QTY</th>
                <th>CLOSING VALUE (₹)</th>
            </tr>
        </thead>
        <tbody></tbody>
        <tfoot>
            <tr class="fw-bold" style="background: #f1f5f9;">
                <td colspan="2" class="text-end">TOTAL</td>
                <td id="footer-acc-opening">0.00</td>
                <td id="footer-acc-inward" class="text-success">0.00</td>
                <td id="footer-acc-outward" class="text-danger">0.00</td>
                <td id="footer-acc-closing">0.00</td>
                <td id="footer-acc-cost" class="text-primary">₹ 0.00</td>
            </tr>
        </tfoot>
        @endif
    </table>
</div>

<!-- Executive Key Highlights + Horizontal Bar Chart (Fabric Stock Report) -->
@if($isFabric)
<div id="stockKeyHighlights" class="row g-3 mt-3" style="display: none;">
    <div class="col-lg-6">
        <div class="card border shadow-none h-100" style="border-radius: 8px; border-color: #cbd5e1 !important;">
            <div class="card-body py-2 px-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div>
                        <div class="fw-bold text-dark" style="font-size: 0.92rem;">Closing Stock by Brand</div>
                        <div class="text-muted" style="font-size: 0.72rem;">Top Brands by Closing Meters &amp; Share</div>
                    </div>
                    <div class="d-flex align-items-center gap-2" style="font-size: 0.72rem;">
                        <span><span class="d-inline-block rounded-1 me-1" style="width:9px;height:9px;background:#6366f1;"></span>58" Width</span>
                        <span><span class="d-inline-block rounded-1 me-1" style="width:9px;height:9px;background:#f59e0b;"></span>36" / Other</span>
                    </div>
                </div>
                <div id="kh-bar-chart" class="d-flex flex-column gap-2"></div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card border shadow-none h-100" style="border-radius: 8px; border-color: #cbd5e1 !important;">
            <div class="card-body py-2 px-3">
                <div class="fw-bold text-dark mb-2" style="font-size: 0.92rem;">Executive Key Highlights</div>
                <ul class="mb-0 ps-3" id="kh-bullets" style="font-size: 0.80rem; line-height: 1.65; color: #334155;"></ul>
            </div>
        </div>
    </div>
</div>
@endif

<!-- Level 2: Style-wise Stock Report Table (Clean UI matching Image 2) -->
<div id="stockLevel2Container" style="display: none;">
    <div class="card shadow-sm border mb-3">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table id="stockStylesTable" class="table table-hover mb-0" style="font-size: 0.88rem; width: 100%;">
                    <thead class="table-light">
                        <tr style="background-color: #f1f5f9;">
                            <th class="fw-bold ps-4" style="width: 70%;">STYLE</th>
                            <th class="text-center fw-bold pe-4" style="width: 30%;">STOCK</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                    <tfoot class="table-light border-top">
                        <tr class="bg-light fw-bold" style="background-color: #f8fafc;">
                            <td class="fw-bold ps-4 text-start">TOTAL</td>
                            <td class="text-center fw-bold text-primary pe-4" id="footer-styles-qty">-</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Level 3: Item Stock Transactions Drilldown Table -->
<div id="stockLevel3Container" style="display: none;">
    <div class="card shadow-sm border mb-3">
        <div class="card-body p-3">
            <div class="table-responsive">
                <table id="stockDrilldownTable" class="table premium-table table-hover mb-0" style="font-size: 0.82rem; width: 100%;">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width: 45px;">#</th>
                            <th style="width: 70px;">WIDTH</th>
                            <th style="width: 100px;">LOCATION</th>
                            <th>ART</th>
                            <th>MATERIAL NAME</th>
                            <th style="width: 70px;">UOM</th>
                            <th style="width: 110px;">INWARD DATE</th>
                            <th>DOC TYPE</th>
                            <th>DOC NO</th>
                            <th class="text-end">OPENING</th>
                            <th class="text-end">OPENING VALUE</th>
                            <th class="text-end">INWARD</th>
                            <th class="text-end">INWARD VALUE</th>
                            <th>OUTWARD DOC TYPE</th>
                            <th>OUTWARD DOC NO</th>
                            <th style="width: 110px;">OUTWARD DATE</th>
                            <th class="text-end">OUTWARD</th>
                            <th class="text-end">OUTWARD VALUE</th>
                            <th class="text-end">CLOSING BAL</th>
                            <th class="text-end">CLOSING VALUE</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <!-- Responsive Totals Summary Bar (never misaligns when columns collapse) -->
            <div class="row g-2 mt-2 p-2 rounded border" style="background: #f1f5f9;">
                <div class="col-6 col-md-3">
                    <div class="text-muted small fw-semibold">OPENING TOTAL</div>
                    <div class="fw-bold text-dark"><span id="footer-drill-opening-qty">0.00</span></div>
                    <div class="small text-secondary text-nowrap" id="footer-drill-opening-val">₹ 0.00</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted small fw-semibold">INWARD TOTAL</div>
                    <div class="fw-bold text-success"><span id="footer-drill-inward-qty">0.00</span></div>
                    <div class="small text-success text-nowrap" id="footer-drill-inward-val">₹ 0.00</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted small fw-semibold">OUTWARD TOTAL</div>
                    <div class="fw-bold text-danger"><span id="footer-drill-outward-qty">0.00</span></div>
                    <div class="small text-danger text-nowrap" id="footer-drill-outward-val">₹ 0.00</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted small fw-semibold">CLOSING TOTAL</div>
                    <div class="fw-bold text-dark"><span id="footer-drill-closing-qty">0.00</span></div>
                    <div class="small fw-bold text-primary text-nowrap" id="footer-drill-closing-val">₹ 0.00</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Level 2 (Accessories): Brand-wise Items Table -->
<div id="accBrandItemsContainer" style="display: none;">
    <div class="table-responsive">
        <table id="accBrandItemsTable" class="table premium-table table-hover mb-0" style="width: 100%;">
            <thead>
                <tr>
                    <th>#</th>
                    <th class="text-start ps-3">MATERIAL NAME</th>
                    <th>OPENING QTY</th>
                    <th>INWARD QTY</th>
                    <th>OUTWARD QTY</th>
                    <th>CLOSING QTY</th>
                    <th>CLOSING VALUE (₹)</th>
                </tr>
            </thead>
            <tbody></tbody>
            <tfoot>
                <tr class="fw-bold" style="background: #f1f5f9;">
                    <td colspan="2" class="text-end">TOTAL</td>
                    <td id="footer-acc-brand-opening">0.00</td>
                    <td id="footer-acc-brand-inward" class="text-success">0.00</td>
                    <td id="footer-acc-brand-outward" class="text-danger">0.00</td>
                    <td id="footer-acc-brand-closing">0.00</td>
                    <td id="footer-acc-brand-cost" class="text-primary">₹ 0.00</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Level 4: Accessories Store Stock Details Drilldown Table (Matching Images 2 & 3 Excel Layout) -->
<div id="accDrilldownContainer" style="display: none;">
    <div class="card shadow-sm border mb-3">
        <div class="card-body p-3">
            <div>
                <table id="accDrilldownTable" class="table premium-table table-hover mb-0" style="font-size: 0.80rem; width: 100%;">
                    <thead class="table-light">
                        <tr style="background-color: #f1f5f9;">
                            <th class="text-center" style="width: 40px;">#</th>
                            <th style="width: 220px;">DESCRIPTION</th>
                            <th class="text-center" style="width: 60px;">UOM</th>
                            <th class="text-end" style="width: 100px;">PER PCS RATE</th>
                            <th class="text-end" style="width: 100px;">OPENING QTY</th>
                            <th class="text-end" style="width: 110px;">OPENING VALUE</th>
                            <th class="text-center" style="width: 110px;">DOC NO</th>
                            <th class="text-center" style="width: 100px;">INWARD DATE</th>
                            <th class="text-end" style="width: 100px;">INWARD QTY</th>
                            <th class="text-end" style="width: 110px;">INWARD VALUE</th>
                            <th class="text-center" style="width: 100px;">DOC TYPE</th>
                            <th class="text-center" style="width: 110px;">DOC NO</th>
                            <th class="text-center" style="width: 100px;">OUTWARD DATE</th>
                            <th class="text-end" style="width: 100px;">OUTWARD QTY</th>
                            <th class="text-end" style="width: 110px;">OUTWARD VALUE</th>
                            <th class="text-end" style="width: 110px;">CLOSING STOCK</th>
                            <th class="text-end" style="width: 120px;">TOTAL VALUE</th>
                            <th class="text-center" style="width: 100px;">DELIVERY DAYS</th>
                            <th class="text-end" style="width: 100px;">MIN STOCK</th>
                            <th class="text-center" style="width: 90px;">DIFF</th>
                            <th class="text-end" style="width: 100px;">REORDER</th>
                            <th style="width: 150px;">SUPPLIER NAME</th>
                            <th style="width: 160px;">ORDER NO & DATE</th>
                            <th class="text-center" style="width: 110px;">DELIVERY DATE</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <!-- Responsive Totals Summary Bar (never misaligns when columns collapse) -->
            <div class="row g-2 mt-2 p-2 rounded border" style="background: #f1f5f9;">
                <div class="col-6 col-md-3">
                    <div class="text-muted small fw-semibold">OPENING TOTAL</div>
                    <div class="fw-bold text-dark"><span id="acc-drill-opening-qty">0.00</span></div>
                    <div class="small text-secondary text-nowrap" id="acc-drill-opening-val">₹ 0.00</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted small fw-semibold">INWARD TOTAL</div>
                    <div class="fw-bold text-success"><span id="acc-drill-inward-qty">0.00</span></div>
                    <div class="small text-success text-nowrap" id="acc-drill-inward-val">₹ 0.00</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted small fw-semibold">OUTWARD TOTAL</div>
                    <div class="fw-bold text-danger"><span id="acc-drill-outward-qty">0.00</span></div>
                    <div class="small text-danger text-nowrap" id="acc-drill-outward-val">₹ 0.00</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted small fw-semibold">CLOSING TOTAL</div>
                    <div class="fw-bold text-dark"><span id="acc-drill-closing-stock">0.00</span></div>
                    <div class="small fw-bold text-primary text-nowrap" id="acc-drill-total-val">₹ 0.00</div>
                </div>
            </div>
        </div>
    </div>
</div>

@php
    $storeCategoryId = $storeCategoryId ?? ($isFabric ? 1 : 2);
    $storeLabel = $storeLabel ?? ($isFabric ? 'Fabric Store' : ((int) $storeCategoryId === 7 ? 'Dhoties Store' : 'Accessories Store'));
@endphp
<style>
    #stockLevel1Container tbody tr,
    #stockStylesTable tbody tr,
    #accBrandItemsTable tbody tr {
        cursor: pointer;
        transition: background-color 0.15s ease-in-out;
    }
    #stockLevel1Container tbody tr:hover,
    #stockStylesTable tbody tr:hover,
    #accBrandItemsTable tbody tr:hover {
        background-color: rgba(105, 108, 255, 0.08) !important;
    }

    #stockLevel2Container,
    #stockLevel3Container,
    #stockLevel2Container table,
    #stockLevel3Container table,
    #stockLevel2Container .dataTables_wrapper *,
    #stockLevel3Container .dataTables_wrapper * {
        font-family: inherit !important;
    }

    #stockDrilldownTable_wrapper .dataTables_scrollBody {
        border-bottom: 1px solid #e2e8f0;
    }
</style>

<script>
    var currentBrandName = '';
    var currentBrandId = '';
    var currentWidthName = '';
    var currentFabricWidthId = '';
    var stockStoreCategoryId = {{ (int) $storeCategoryId }};
    var stockStoreLabel = @json($storeLabel);

    function renderStockLevel1() {
        $('#stockDrilldownBreadcrumbs').attr('style', 'display: none !important;');
        $('#stockLevel2Container, #stockLevel3Container, #accBrandItemsContainer, #accDrilldownContainer').hide();
        $('#stockLevel1Container, #stockKeyHighlights').show();

        if ($.fn.DataTable.isDataTable('.datatables-stock')) {
            $('.datatables-stock').DataTable().columns.adjust();
        }
    }

    function renderAccBrandItemsLevel() {
        $('#stockDrilldownBreadcrumbs').attr('style', 'display: flex !important;');
        $('#btnBackToStockReport').attr('onclick', 'renderStockLevel1()');
        $('#stockBreadcrumbText').html(`${stockStoreLabel} &nbsp; <i class="ri ri-arrow-right-s-line"></i> &nbsp; <span class="text-primary fw-bold">${currentBrandName}</span>`);

        $('#stockLevel1Container, #stockLevel2Container, #stockLevel3Container, #accDrilldownContainer').hide();
        $('#accBrandItemsContainer').show();

        if ($.fn.DataTable.isDataTable('#accBrandItemsTable')) {
            $('#accBrandItemsTable').DataTable().columns.adjust();
        }
    }

    function drilldownToAccessoriesBrandItems(brandName, brandId) {
        currentBrandName = brandName || 'N/A';
        currentBrandId = brandId || 0;

        $('#stockDrilldownBreadcrumbs').attr('style', 'display: flex !important;');
        $('#btnBackToStockReport').attr('onclick', 'renderStockLevel1()');
        $('#stockBreadcrumbText').html(`${stockStoreLabel} &nbsp; <i class="ri ri-arrow-right-s-line"></i> &nbsp; <span class="text-primary fw-bold">${currentBrandName}</span>`);

        $('#stockLevel1Container, #stockLevel2Container, #stockLevel3Container, #accDrilldownContainer').hide();
        $('#accBrandItemsContainer').show();

        if ($.fn.DataTable.isDataTable('#accBrandItemsTable')) {
            $('#accBrandItemsTable').DataTable().clear().destroy();
        }
        $('#accBrandItemsTable tbody').html('<tr><td colspan="7" class="text-center py-4 text-primary fw-semibold"><span class="spinner-border spinner-border-sm me-2"></span>Loading items...</td></tr>');

        $.ajax({
            url: window.location.pathname,
            type: 'GET',
            data: {
                report_type: 'stock-report-brand-items',
                brand_id: currentBrandId,
                from_date: $('.start_date').val(),
                to_date: $('.end_date').val(),
                supplier_id: $('select[name="supplier_id"]').val()
            },
            dataType: 'json',
            success: function(response) {
                let items = response.data || [];
                if (response.totals) {
                    $('#footer-acc-brand-opening').html(response.totals.opening);
                    $('#footer-acc-brand-inward').html(response.totals.inward);
                    $('#footer-acc-brand-outward').html(response.totals.outward);
                    $('#footer-acc-brand-closing').html(response.totals.closing);
                    $('#footer-acc-brand-cost').html(response.totals.closing_cost);
                }

                const dtBrandItems = $('#accBrandItemsTable').DataTable({
                    data: items,
                    autoWidth: false,
                    responsive: true,
                    search: { smart: false },
                    columns: [
                        { data: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center', responsivePriority: 4 },
                        { data: 'item_name', className: 'text-start ps-3 fw-semibold', responsivePriority: 1 },
                        { data: 'opening', className: 'text-end' },
                        { data: 'inward', className: 'text-end text-success fw-semibold' },
                        { data: 'outward', className: 'text-end text-danger fw-semibold' },
                        { data: 'closing', className: 'text-end fw-bold', responsivePriority: 2 },
                        { data: 'closing_cost', className: 'text-end fw-bold text-primary', responsivePriority: 3 }
                    ],
                    dom: '<"row p-3 align-items-center"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6 d-flex justify-content-end"f>>t<"row p-3 align-items-center"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6 d-flex justify-content-end"p>>',
                    pageLength: 10,
                    bLengthChange: true,
                    bFilter: true,
                    bInfo: true,
                    language: {
                        emptyTable: 'No items found for this brand.'
                    }
                });

                $('#accBrandItemsTable tbody').off('click', 'tr').on('click', 'tr', function(e) {
                    if ($(e.target).is('a, button, input') || $(e.target).closest('td.dtr-control, tr.child').length) return;
                    var row = dtBrandItems.row($(this));
                    if (!row || !row.data()) return;
                    var data = row.data();
                    drilldownToAccessoriesStock(data.item_name, data.raw_material_id, data.item_id);
                });
            },
            error: function() {
                $('#accBrandItemsTable tbody').html('<tr><td colspan="7" class="text-center py-4 text-danger">Failed to load items.</td></tr>');
            }
        });
    }

    function renderStockLevel2() {
        $('#stockDrilldownBreadcrumbs').attr('style', 'display: flex !important;');
        $('#btnBackToStockReport').attr('onclick', 'renderStockLevel1()');
        $('#stockBreadcrumbText').html(`All Brands &nbsp; <i class="ri ri-arrow-right-s-line"></i> &nbsp; <span class="text-primary fw-bold">${currentBrandName}</span>`);
        
        $('#stockLevel1Container, #stockLevel3Container, #stockKeyHighlights').hide();
        $('#stockLevel2Container').show();

        if ($.fn.DataTable.isDataTable('#stockStylesTable')) {
            $('#stockStylesTable').DataTable().columns.adjust();
        }
    }

    // Level 2: Style Breakdown view matching Image 2
    function drilldownToStockStyles(brandName, width, brandId, fabricWidthId) {
        currentBrandName = brandName || 'All Brands';
        currentBrandId = brandId || '';
        currentWidthName = width || '-';
        currentFabricWidthId = fabricWidthId || '';

        $('#stockDrilldownBreadcrumbs').attr('style', 'display: flex !important;');
        $('#btnBackToStockReport').attr('onclick', 'renderStockLevel1()');
        $('#stockBreadcrumbText').html(`All Brands &nbsp; <i class="ri ri-arrow-right-s-line"></i> &nbsp; <span class="text-primary fw-bold">${currentBrandName}</span>`);

        $('#stockLevel1Container, #stockLevel3Container, #stockKeyHighlights').hide();
        $('#stockLevel2Container').show();

        if ($.fn.DataTable.isDataTable('#stockStylesTable')) {
            $('#stockStylesTable').DataTable().clear().destroy();
        }
        $('#stockStylesTable tbody').html('<tr><td colspan="2" class="text-center py-4 text-primary fw-semibold"><span class="spinner-border spinner-border-sm me-2"></span>Loading styles...</td></tr>');

        $.ajax({
            url: window.location.pathname,
            method: 'GET',
            data: {
                report_type: 'stock-report-styles',
                brand_id: currentBrandId,
                brand: currentBrandName,
                fabric_width_id: currentFabricWidthId,
                width: currentWidthName,
                from_date: $('.start_date').val(),
                to_date: $('.end_date').val(),
                supplier_id: $('select[name="supplier_id"]').val()
            },
            dataType: 'json',
            success: function(response) {
                let items = response.data || [];
                if (response.totals) {
                    $('#footer-styles-qty').text(response.totals.total_qty);
                }

                const dtStyles = $('#stockStylesTable').DataTable({
                    data: items,
                    autoWidth: false,
                    search: { smart: false },
                    columns: [
                        { data: 'style', className: 'fw-bold ps-4 text-dark', width: '70%' },
                        { data: 'total_qty', className: 'text-center fw-semibold pe-4', width: '30%' }
                    ],
                    dom: '<"row p-3 align-items-center"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6 d-flex justify-content-end"f>>t<"row p-3 align-items-center"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6 d-flex justify-content-end"p>>',
                    pageLength: 10,
                    bLengthChange: true,
                    bFilter: true,
                    bInfo: true,
                    language: {
                        emptyTable: 'No style data found for this brand.'
                    }
                });

                $('#stockStylesTable tbody').off('click', 'tr').on('click', 'tr', function(e) {
                    if ($(e.target).is('a, button, input')) return;
                    var tr = $(this);
                    var row = dtStyles.row(tr);
                    if (!row || !row.data()) return;

                    var data = row.data();
                    drilldownToStockItemDetails(data.style_id, data.style);
                });
            }
        });
    }

    // Level 3: Item Transaction Details view
    function drilldownToStockItemDetails(styleId, styleName) {
        styleName = styleName || 'All Styles';

        $('#stockDrilldownBreadcrumbs').attr('style', 'display: flex !important;');
        $('#btnBackToStockReport').attr('onclick', 'renderStockLevel2()');
        $('#stockBreadcrumbText').html(`All Brands &nbsp; <i class="ri ri-arrow-right-s-line"></i> &nbsp; <span class="text-secondary cursor-pointer" onclick="renderStockLevel2()">${currentBrandName}</span> &nbsp; <i class="ri ri-arrow-right-s-line"></i> &nbsp; <span class="text-primary fw-bold">${styleName}</span>`);

        $('#stockLevel1Container, #stockLevel2Container').hide();
        $('#stockLevel3Container').show();

        if ($.fn.DataTable.isDataTable('#stockDrilldownTable')) {
            $('#stockDrilldownTable').DataTable().clear().destroy();
        }
        $('#stockDrilldownTable tbody').empty();

        const dt3 = $('#stockDrilldownTable').DataTable({
            destroy: true,
            processing: true,
            autoWidth: false,
            responsive: true,
            search: { smart: false },
            ajax: {
                url: window.location.pathname,
                type: 'GET',
                data: function(d) {
                    d.report_type = 'stock-report-drilldown';
                    d.brand_id = currentBrandId;
                    d.brand = currentBrandName;
                    d.fabric_width_id = currentFabricWidthId;
                    d.width = currentWidthName;
                    d.style_id = styleId || '';
                    d.style_name = styleName;
                    d.from_date = $('.start_date').val();
                    d.to_date = $('.end_date').val();
                    d.supplier_id = $('select[name="supplier_id"]').val();
                },
                dataSrc: function(response) {
                    if (response.totals) {
                        $('#footer-drill-opening-qty').text(response.totals.opening_qty);
                        $('#footer-drill-opening-val').text(response.totals.opening_value);
                        $('#footer-drill-inward-qty').text(response.totals.inward_qty);
                        $('#footer-drill-inward-val').text(response.totals.inward_value);
                        $('#footer-drill-outward-qty').text(response.totals.outward_qty);
                        $('#footer-drill-outward-val').text(response.totals.outward_value);
                        $('#footer-drill-closing-qty').text(response.totals.closing_qty);
                        $('#footer-drill-closing-val').text(response.totals.closing_value);
                    }
                    return response.data || [];
                }
            },
            columns: [
                { data: 'sno', className: 'text-center', responsivePriority: 9 },
                { data: 'width', className: 'text-center fw-semibold', responsivePriority: 7 },
                { data: 'location', className: 'text-center fw-bold text-primary', responsivePriority: 8 },
                { data: 'art_no', className: 'fw-bold text-dark', responsivePriority: 1 },
                { data: 'material_name', className: 'fw-semibold text-dark', defaultContent: '-' },
                { data: 'uom', className: 'text-center' },
                { data: 'inward_date', className: 'text-center' },
                { data: 'doc_type' },
                { data: 'doc_number', className: 'fw-semibold' },
                { data: 'opening_qty', className: 'text-end', responsivePriority: 4 },
                { data: 'opening_value', className: 'text-end text-nowrap' },
                { data: 'inward_qty', className: 'text-end text-success fw-semibold', responsivePriority: 5 },
                { data: 'inward_value', className: 'text-end text-success fw-semibold text-nowrap' },
                { data: 'outward_doc_type' },
                { data: 'outward_doc_number', className: 'fw-semibold text-danger text-nowrap' },
                { data: 'outward_date', className: 'text-center' },
                { data: 'outward_qty', className: 'text-end text-danger fw-semibold', responsivePriority: 6 },
                { data: 'outward_value', className: 'text-end text-danger fw-semibold text-nowrap' },
                { data: 'closing_qty', className: 'text-end fw-bold', responsivePriority: 2 },
                { data: 'closing_value', className: 'text-end fw-bold text-primary text-nowrap', responsivePriority: 3 }
            ],
            dom: '<"row mb-3 align-items-center"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6 d-flex justify-content-end"f>>t<"row mt-3 align-items-center"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6 d-flex justify-content-end"p>>',
            pageLength: 10,
            bLengthChange: true,
            bFilter: true,
            bInfo: true,
            language: {
                emptyTable: 'No detailed stock transactions found for this style.',
                processing: '<div class="py-2 text-primary fw-semibold"><span class="spinner-border spinner-border-sm me-2"></span>Loading detailed transactions...</div>'
            },
            initComplete: function() {
                setTimeout(function() {
                    dt3.columns.adjust().draw(false);
                }, 150);
            }
        });
    }

    // Accessories Store Drilldown View matching Excel layout (Images 2 & 3)
    function drilldownToAccessoriesStock(itemName, rawMaterialId, itemId) {
        var displayItemName = itemName || 'All Accessories';

        $('#stockDrilldownBreadcrumbs').attr('style', 'display: flex !important;');
        $('#btnBackToStockReport').attr('onclick', 'renderAccBrandItemsLevel()');
        $('#stockBreadcrumbText').html(`${stockStoreLabel} &nbsp; <i class="ri ri-arrow-right-s-line"></i> &nbsp; <span class="text-secondary cursor-pointer" onclick="renderAccBrandItemsLevel()">${currentBrandName}</span> &nbsp; <i class="ri ri-arrow-right-s-line"></i> &nbsp; <span class="text-primary fw-bold">${displayItemName}</span>`);

        $('#stockLevel1Container, #stockLevel2Container, #stockLevel3Container, #accBrandItemsContainer').hide();
        $('#accDrilldownContainer').show();

        if ($.fn.DataTable.isDataTable('#accDrilldownTable')) {
            $('#accDrilldownTable').DataTable().clear().destroy();
        }
        $('#accDrilldownTable tbody').html('<tr><td colspan="24" class="text-center py-4 text-primary fw-semibold"><span class="spinner-border spinner-border-sm me-2"></span>Loading detailed stock records...</td></tr>');

        $.ajax({
            url: window.location.pathname,
            type: 'GET',
            data: {
                report_type: 'stock-report-drilldown',
                store_category_id: stockStoreCategoryId,
                item_name: itemName,
                raw_material_id: rawMaterialId || '',
                item_id: itemId || '',
                from_date: $('.start_date').val(),
                to_date: $('.end_date').val(),
                supplier_id: $('select[name="supplier_id"]').val()
            },
            dataType: 'json',
            success: function(response) {
                let items = response.data || [];
                if (response.totals) {
                    $('#acc-drill-opening-qty').text(response.totals.opening_qty);
                    $('#acc-drill-opening-val').text(response.totals.opening_value);
                    $('#acc-drill-inward-qty').text(response.totals.inward_qty);
                    $('#acc-drill-inward-val').text(response.totals.inward_value);
                    $('#acc-drill-outward-qty').text(response.totals.outward_qty);
                    $('#acc-drill-outward-val').text(response.totals.outward_value);
                    $('#acc-drill-closing-stock').text(response.totals.closing_stock);
                    $('#acc-drill-total-val').text(response.totals.total_value);
                }

                $('#accDrilldownTable').DataTable({
                    data: items,
                    autoWidth: false,
                    responsive: true,
                    search: { smart: false },
                    columns: [
                        { data: 'sno', className: 'text-center', responsivePriority: 9 },
                        { data: 'description', className: 'fw-bold text-dark', responsivePriority: 1 },
                        { data: 'uom', className: 'text-center', responsivePriority: 7 },
                        { data: 'rate', className: 'text-end text-nowrap', responsivePriority: 8 },
                        { data: 'opening_qty', className: 'text-end', responsivePriority: 4 },
                        { data: 'opening_value', className: 'text-end text-nowrap' },
                        { data: 'doc_number', className: 'text-center fw-semibold' },
                        { data: 'inward_date', className: 'text-center' },
                        { data: 'inward_qty', className: 'text-end text-success fw-semibold', responsivePriority: 5 },
                        { data: 'inward_value', className: 'text-end text-success fw-semibold text-nowrap' },
                        { data: 'outward_doc_type', className: 'text-center' },
                        { data: 'outward_doc_number', className: 'text-center fw-semibold text-danger' },
                        { data: 'outward_date', className: 'text-center' },
                        { data: 'outward_qty', className: 'text-end text-danger fw-semibold', responsivePriority: 6 },
                        { data: 'outward_value', className: 'text-end text-danger fw-semibold text-nowrap' },
                        { data: 'closing_stock', className: 'text-end fw-bold', responsivePriority: 2 },
                        { data: 'total_value', className: 'text-end fw-bold text-primary text-nowrap', responsivePriority: 3 },
                        { data: 'delivery_days', className: 'text-center' },
                        { data: 'min_stock', className: 'text-end' },
                        { data: 'diff', className: 'text-center' },
                        { data: 'reorder', className: 'text-end' },
                        { data: 'supplier_name', className: 'fw-semibold' },
                        { data: 'order_info' },
                        { data: 'delivery_date', className: 'text-center' }
                    ],
                    dom: '<"row mb-3 align-items-center"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6 d-flex justify-content-end"f>>t<"row mt-3 align-items-center"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6 d-flex justify-content-end"p>>',
                    pageLength: 10,
                    bLengthChange: true,
                    bFilter: true,
                    bInfo: true,
                    language: {
                        emptyTable: 'No detailed stock records found for this item.'
                    }
                });
            },
            error: function() {
                alert('Failed to fetch accessories stock details.');
            }
        });
    }

    $(document).ready(function() {
        const $table = $('.datatables-stock');
        if (!$table.length || !$.fn.DataTable) return;

        if ($.fn.DataTable.isDataTable($table)) {
            $table.DataTable().clear().destroy();
        }

        const isFabric = {{ $isFabric ? 'true' : 'false' }};
        const columns = isFabric ? [
            { data: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center', responsivePriority: 5 },
            { data: 'brand', className: 'text-start ps-3 fw-bold', responsivePriority: 1 },
            { data: 'width', className: 'text-center', responsivePriority: 4 },
            {
                data: 'opening',
                className: 'text-end',
                render: function(data, type, row) {
                    if (type !== 'display') return data;
                    if (!row.opening_styles || !row.opening_styles.length) return data;
                    const lines = row.opening_styles.map(function(s) {
                        const safeStyle = $('<div>').text(s.style).html();
                        return '<div class="text-muted style-split-item" style="font-size: 0.72rem; line-height: 1.35; white-space: nowrap;">'
                            + safeStyle + ': ' + s.qty
                            + '</div>';
                    }).join('');
                    return '<div class="fw-semibold text-dark">' + data + '</div>' + lines;
                }
            },
            {
                data: 'inward',
                className: 'text-end',
                render: function(data, type, row) {
                    if (type !== 'display') return data;
                    if (!row.inward_styles || !row.inward_styles.length) return '<div class="text-success fw-semibold">' + data + '</div>';
                    const lines = row.inward_styles.map(function(s) {
                        const safeStyle = $('<div>').text(s.style).html();
                        return '<div class="text-muted style-split-item" style="font-size: 0.72rem; line-height: 1.35; white-space: nowrap;">'
                            + safeStyle + ': ' + s.qty
                            + '</div>';
                    }).join('');
                    return '<div class="text-success fw-semibold">' + data + '</div>' + lines;
                }
            },
            {
                data: 'outward',
                className: 'text-end',
                render: function(data, type, row) {
                    if (type !== 'display') return data;
                    if (!row.outward_styles || !row.outward_styles.length) return '<div class="text-danger fw-semibold">' + data + '</div>';
                    const lines = row.outward_styles.map(function(s) {
                        const safeStyle = $('<div>').text(s.style).html();
                        return '<div class="text-muted style-split-item" style="font-size: 0.72rem; line-height: 1.35; white-space: nowrap;">'
                            + safeStyle + ': ' + s.qty
                            + '</div>';
                    }).join('');
                    return '<div class="text-danger fw-semibold">' + data + '</div>' + lines;
                }
            },
            {
                data: 'closing',
                className: 'text-end',
                responsivePriority: 2,
                render: function(data, type, row) {
                    if (type !== 'display') return data;
                    if (!row.closing_styles || !row.closing_styles.length) return '<div class="fw-bold text-dark">' + data + '</div>';
                    const lines = row.closing_styles.map(function(s) {
                        const safeStyle = $('<div>').text(s.style).html();
                        return '<div class="text-muted style-split-item" style="font-size: 0.72rem; line-height: 1.35; white-space: nowrap;">'
                            + safeStyle + ': ' + s.qty
                            + '</div>';
                    }).join('');
                    return '<div class="fw-bold text-dark">' + data + '</div>' + lines;
                }
            },
            { data: 'closing_value', className: 'text-end fw-bold text-primary', responsivePriority: 3 },
            { data: 'average', className: 'text-center' },
            { data: 'avg_shirts', className: 'text-end fw-semibold' }
        ] : [
            { data: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center', responsivePriority: 4 },
            { data: 'brand', className: 'text-start ps-3 fw-bold', responsivePriority: 1 },
            { data: 'opening', className: 'text-end' },
            { data: 'inward', className: 'text-end text-success fw-semibold' },
            { data: 'outward', className: 'text-end text-danger fw-semibold' },
            { data: 'closing', className: 'text-end fw-bold', responsivePriority: 2 },
            { data: 'closing_cost', className: 'text-end fw-bold text-primary', responsivePriority: 3 }
        ];

        const dt = $table.DataTable({
            destroy: true,
            processing: true,
            serverSide: true,
            responsive: true,
            pageLength: 10,
            bLengthChange: true,
            bFilter: true,
            bInfo: true,
            bAutoWidth: false,
            ajax: {
                url: window.location.pathname,
                data: function(d) {
                    d.report_type = 'stock-report';
                    d.from_date = $('.start_date').val();
                    d.to_date = $('.end_date').val();
                    d.supplier_id = $('select[name="supplier_id"]').val();
                    d.brand_id = $('select[name="brand_id"]').val();
                }
            },
            columns: columns,
            drawCallback: function(settings) {
                var json = settings.json;
                if (json && json.totals) {
                    if (isFabric) {
                        $('#footer-stock-opening').html(json.totals.opening);
                        $('#footer-stock-inward').html(json.totals.inward);
                        $('#footer-stock-outward').html(json.totals.outward);
                        $('#footer-stock-closing').html(json.totals.closing);
                        $('#footer-stock-closing-value').html(json.totals.closing_value);
                        $('#footer-stock-avg-shirts').html(json.totals.avg_shirts);

                        if (json.highlights) {
                            window.lastStockHighlights = json.highlights;
                            var h = json.highlights;
                            var esc = function(t) { return $('<div>').text(t).html(); };
                            var moverHtml = (h.top_mover.inward_label !== 'No inward' || h.top_mover.outward_label !== 'No outward')
                                ? 'Inward: <strong>' + esc(h.top_mover.inward_label) + '</strong> (' + esc(h.top_mover.inward_value) + ') | Outward: <strong>' + esc(h.top_mover.outward_label) + '</strong> (' + esc(h.top_mover.outward_value) + ').'
                                : esc(h.width_split);
                            var moverLabel = (h.top_mover.inward_label !== 'No inward' || h.top_mover.outward_label !== 'No outward')
                                ? 'Top Movers (Period):'
                                : 'Width Share:';

                            var bulletsHtml = ''
                                + '<li><strong>Top Stock Brand:</strong> <strong>' + esc(h.top_stock.label) + '</strong> is #1 with <strong>' + esc(h.top_stock.value) + '</strong> (' + esc(h.top_stock.sub) + ').</li>'
                                + (h.lowest_stock ? '<li><strong>Lowest / Weakest Stock Brand:</strong> <strong>' + esc(h.lowest_stock.label) + '</strong> has the lowest stock at <strong>' + esc(h.lowest_stock.value) + '</strong> (' + esc(h.lowest_stock.value_amt) + '; ' + esc(h.lowest_stock.sub) + ').</li>' : '')
                                + '<li><strong>Highest Stock Value:</strong> <strong>' + esc(h.top_value.label) + '</strong> leads at <strong>' + esc(h.top_value.value) + '</strong> (' + esc(h.top_value.sub) + ').</li>'
                                + '<li><strong>Shirt Capacity (Average Shirts):</strong> <strong>' + esc(h.top_shirts.label) + '</strong> can yield <strong>' + esc(h.top_shirts.value) + '</strong> (' + esc(h.top_shirts.sub) + ').</li>'
                                + '<li><strong>Stock Concentration:</strong> ' + esc(h.concentration) + '</li>'
                                + '<li><strong>' + moverLabel + '</strong> ' + moverHtml + '</li>';

                            $('#kh-bullets').html(bulletsHtml);

                            var chartHtml = '';
                            if (h.chart && h.chart.length) {
                                chartHtml = h.chart.map(function(c) {
                                    var barColor = (c.width === '58') ? '#6366f1' : '#f59e0b';
                                    return ''
                                        + '<div>'
                                        + '  <div class="d-flex justify-content-between align-items-center mb-1" style="font-size: 0.74rem;">'
                                        + '    <span class="fw-semibold text-dark">' + esc(c.label) + ' <span class="badge bg-light text-secondary border ms-1" style="font-size: 0.65rem;">' + c.share_pct + '%</span></span>'
                                        + '    <span class="text-end"><strong class="text-primary">' + esc(c.closing_fmt) + '</strong> <span class="text-muted">(' + esc(c.value_fmt) + ')</span></span>'
                                        + '  </div>'
                                        + '  <div class="progress" style="height: 8px; background-color: #f1f5f9; border-radius: 4px;">'
                                        + '    <div class="progress-bar" role="progressbar" style="width: ' + c.bar_pct + '%; background-color: ' + barColor + '; border-radius: 4px;"></div>'
                                        + '  </div>'
                                        + '</div>';
                                }).join('');
                            }
                            $('#kh-bar-chart').html(chartHtml);
                            $('#stockKeyHighlights').show();
                        } else {
                            $('#stockKeyHighlights').hide();
                        }
                    } else {
                        $('#footer-acc-opening').html(json.totals.opening);
                        $('#footer-acc-inward').html(json.totals.inward);
                        $('#footer-acc-outward').html(json.totals.outward);
                        $('#footer-acc-closing').html(json.totals.closing);
                        $('#footer-acc-cost').html(json.totals.closing_cost);
                    }
                }
            },
            language: {
                emptyTable: 'No stock data found.'
            }
        });

        if (isFabric) {
            $table.find('tbody').off('click', 'tr').on('click', 'tr', function(e) {
                if ($(e.target).is('a, button, input') || $(e.target).closest('td.dtr-control, tr.child').length) return;

                var tr = $(this);
                var row = dt.row(tr);
                if (!row || !row.data()) return;

                var data = row.data();
                drilldownToStockStyles(data.brand, data.width, data.brand_id, data.fabric_width_id);
            });
        } else {
            $table.find('tbody').off('click', 'tr').on('click', 'tr', function(e) {
                if ($(e.target).is('a, button, input') || $(e.target).closest('td.dtr-control, tr.child').length) return;

                var tr = $(this);
                var row = dt.row(tr);
                if (!row || !row.data()) return;

                var data = row.data();
                drilldownToAccessoriesBrandItems(data.brand, data.brand_id);
            });
        }
    });
</script>