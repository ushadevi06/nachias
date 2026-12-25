<div class="mb-3 align-items-center" id="stockInwardSalesBreadcrumb" style="display: none !important;">
    <button class="btn btn-sm btn-outline-secondary me-2 rounded-pill" onclick="renderStockInwardSalesBrandLevel()">
        <i class="ri ri-arrow-left-line"></i> Back to Brands
    </button>
    <span class="text-muted fw-bold" id="stockInwardSalesBreadcrumbText">All Brands</span>
</div>

<div class="card-datatable table-responsive">
    <table class="datatables-products table table-hover" id="stockInwardSalesTable">
        <thead class="table-light" id="stockInwardSalesThead">
            <tr>
                <th>Brand</th>
                <th class="text-center">Op.Stock</th>
                <th class="text-center">Inward</th>
                <th class="text-center">Sales</th>
                <th class="text-center">Closing</th>
                <th class="text-center">Sales Return</th>
                <th class="text-center">Net Closing</th>
                <th class="text-end">Net Total</th>
            </tr>
        </thead>
        <tbody id="stockInwardSalesTbody">
        </tbody>
        <tfoot class="table-light fw-bold" id="stockInwardSalesTfoot">
            <tr>
                <th>Total</th>
                <th class="text-center" id="total_op_stock">0</th>
                <th class="text-center" id="total_inward">0</th>
                <th class="text-center" id="total_sales">0</th>
                <th class="text-center" id="total_closing">0</th>
                <th class="text-center" id="total_sales_return">0</th>
                <th class="text-center" id="total_net_closing">0</th>
                <th class="text-end" id="total_net_total">0</th>
            </tr>
        </tfoot>
    </table>
</div>

<style>
    #stockInwardSalesTable tbody tr:hover td {
        background-color: rgba(105, 108, 255, 0.08) !important;
        transition: all 0.2s ease-in-out;
    }
</style>

<script>
var isStockInwardSalesRoot = true;
var stockInwardSalesXhr = null;

function destroyStockInwardSalesDataTable() {
    if ($.fn.DataTable.isDataTable('#stockInwardSalesTable')) {
        $('#stockInwardSalesTable').DataTable().clear().destroy();
    }
}

function renderStockInwardSalesBrandLevel() {
    isStockInwardSalesRoot = true;
    var breadcrumbHtml = `<button class="btn btn-sm btn-outline-secondary me-2 rounded-pill" onclick="renderStockInwardSalesBrandLevel()">
        <i class="ri ri-arrow-left-line"></i> Back to Brands
    </button>
    <span class="text-muted fw-bold" id="stockInwardSalesBreadcrumbText">All Brands</span>`;
    $('#stockInwardSalesBreadcrumb').html(breadcrumbHtml).attr('style', 'display: none !important;');

    if (stockInwardSalesXhr && stockInwardSalesXhr.readyState !== 4) {
        stockInwardSalesXhr.abort();
    }

    destroyStockInwardSalesDataTable();
    $('#stockInwardSalesTbody').html('<tr><td colspan="8" class="text-center py-4 text-muted">Loading...</td></tr>');

    stockInwardSalesXhr = $.ajax({
        url: "{{ url('warehouse_reports/ajax/stock-inward-sales') }}",
        type: "GET",
        data: {
            from_date: $('.start_date').val(),
            to_date: $('.end_date').val(),
            brand_id: $('select[name="brand_id"]').val(),
            store_id: $('select[name="store_id"]').val(),
            warehouse_id: $('select[name="warehouse_id"]').val(),
            store_type_id: $('#filter_store_type_id').val() || 'all',
            length: -1
        },
        success: function (json) {
            destroyStockInwardSalesDataTable();
            var warehouses = (json && Array.isArray(json.warehouses)) ? json.warehouses : [];
            var whCount = Math.max(1, warehouses.length);

            var headerRow1 = `<tr>
                <th rowspan="2" class="align-middle">Brand</th>
                <th rowspan="2" class="text-center align-middle">Op.Stock</th>
                <th colspan="${whCount}" class="text-center border-bottom">Inward</th>
                <th colspan="${whCount}" class="text-center border-bottom">Sales</th>
                <th rowspan="2" class="text-center align-middle">Closing</th>
                <th rowspan="2" class="text-center align-middle">Sales Return</th>
                <th rowspan="2" class="text-center align-middle">Net Closing</th>
                <th rowspan="2" class="text-end align-middle">Net Total</th>
            </tr>`;

            var headerRow2 = '<tr>';
            if (warehouses.length > 0) {
                warehouses.forEach(function (wh) {
                    headerRow2 += `<th class="text-center">${$('<div>').text(wh.label).html()}</th>`;
                });
                warehouses.forEach(function (wh) {
                    headerRow2 += `<th class="text-center">${$('<div>').text(wh.label).html()}</th>`;
                });
            } else {
                headerRow2 += '<th class="text-center">-</th><th class="text-center">-</th>';
            }
            headerRow2 += '</tr>';
            $('#stockInwardSalesThead').html(headerRow1 + headerRow2);

            var totals = (json && json.totals) ? json.totals : {};
            var footHtml = `<tr class="fw-bold bg-light">
                <th class="fw-bold">Total</th>
                <th class="text-center fw-bold text-primary">${totals.op_stock || 0}</th>`;
            if (warehouses.length > 0) {
                warehouses.forEach(function (wh) {
                    footHtml += `<th class="text-center fw-bold text-primary">${totals['inward_wh_' + wh.id] || 0}</th>`;
                });
                warehouses.forEach(function (wh) {
                    footHtml += `<th class="text-center fw-bold text-primary">${totals['sales_wh_' + wh.id] || 0}</th>`;
                });
            } else {
                footHtml += `<th class="text-center fw-bold text-primary">${totals.inward || 0}</th>`;
                footHtml += `<th class="text-center fw-bold text-primary">${totals.sales || 0}</th>`;
            }
            footHtml += `
                <th class="text-center fw-bold text-primary">${totals.closing || 0}</th>
                <th class="text-center fw-bold text-primary">${totals.sales_return || 0}</th>
                <th class="text-center fw-bold text-primary">${totals.net_closing || 0}</th>
                <th class="text-end fw-bold text-primary text-nowrap">${totals.net_total || '&#8377; 0.00'}</th>
            </tr>`;
            $('#stockInwardSalesTfoot').html(footHtml).show();

            var cols = [
                { data: 'brand', name: 'brand' },
                { data: 'op_stock', name: 'op_stock', className: 'text-center' }
            ];
            if (warehouses.length > 0) {
                warehouses.forEach(function (wh) {
                    cols.push({ data: 'inward_wh_' + wh.id, name: 'inward_wh_' + wh.id, className: 'text-center' });
                });
                warehouses.forEach(function (wh) {
                    cols.push({ data: 'sales_wh_' + wh.id, name: 'sales_wh_' + wh.id, className: 'text-center' });
                });
            } else {
                cols.push({ data: 'inward', name: 'inward', className: 'text-center' });
                cols.push({ data: 'sales', name: 'sales', className: 'text-center' });
            }
            cols.push(
                { data: 'closing', name: 'closing', className: 'text-center' },
                { data: 'sales_return', name: 'sales_return', className: 'text-center' },
                { data: 'net_closing', name: 'net_closing', className: 'text-center' },
                { data: 'net_total', name: 'net_total', className: 'text-end' }
            );

            $('#stockInwardSalesTbody').empty();
            $('#stockInwardSalesTable').DataTable({
                data: (json && Array.isArray(json.data)) ? json.data : [],
                columns: cols,
                order: [],
                autoWidth: false,
                dom: '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6 d-flex justify-content-center justify-content-md-end"f>>rt<"row"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>',
                lengthMenu: [10, 25, 50, 100],
                pageLength: 10
            });
        },
        error: function (xhr, status) {
            if (status !== 'abort') {
                $('#stockInwardSalesTbody').html('<tr><td colspan="7" class="text-center py-4 text-danger">Failed to load report data.</td></tr>');
            }
        }
    });
}

function drillDownToStockInwardSalesDetails(brandId, brandName) {
    isStockInwardSalesRoot = false;
    if (stockInwardSalesXhr && stockInwardSalesXhr.readyState !== 4) {
        stockInwardSalesXhr.abort();
    }

    var breadcrumbHtml = `<button class="btn btn-sm btn-outline-secondary me-2 rounded-pill" onclick="renderStockInwardSalesBrandLevel()">
        <i class="ri ri-arrow-left-line"></i> Back to Brands
    </button>
    <span class="text-muted fw-bold">All Brands &nbsp; <i class="ri-arrow-right-s-line"></i> &nbsp; <span class="text-primary">${brandName}</span></span>`;
    $('#stockInwardSalesBreadcrumb').html(breadcrumbHtml).attr('style', 'display: flex !important;');
    
    var subFootHtml = `<tr class="fw-bold bg-light">
        <th colspan="6" class="text-end fw-bold">TOTAL</th>
        <th class="text-center fw-bold text-primary" id="sub_total_op_stock">0</th>
        <th class="text-center fw-bold text-primary" id="sub_total_inward">0</th>
        <th class="text-center fw-bold text-primary" id="sub_total_sales">0</th>
        <th class="text-center fw-bold text-primary" id="sub_total_closing">0</th>
        <th class="text-center fw-bold text-primary" id="sub_total_sales_return">0</th>
        <th class="text-center fw-bold text-primary" id="sub_total_net_closing">0</th>
    </tr>`;
    $('#stockInwardSalesTfoot').html(subFootHtml).show();

    destroyStockInwardSalesDataTable();
    $('#stockInwardSalesTbody').empty();

    var subHeaderHtml = `<tr>
        <th>Art No</th>
        <th class="text-center">Barcode</th>
        <th>Item Name</th>
        <th class="text-center">Sleeve</th>
        <th class="text-center">Size</th>
        <th class="text-center">Store Location</th>
        <th class="text-center">Op.Stock</th>
        <th class="text-center">Inward</th>
        <th class="text-center">Sales</th>
        <th class="text-center">Closing</th>
        <th class="text-center">Sales Return</th>
        <th class="text-center">Net Closing</th>
    </tr>`;
    $('#stockInwardSalesThead').html(subHeaderHtml);

    $('#stockInwardSalesTable').DataTable({
        processing: true,
        serverSide: true,
        autoWidth: false,
        ajax: {
            url: "{{ url('warehouse_reports/stock_inward_sales_details') }}",
            type: "GET",
            data: function (d) {
                d.brand_id = brandId;
                d.brand_name = brandName;
                d.from_date = $('.start_date').val();
                d.to_date = $('.end_date').val();
                d.store_id = $('select[name="store_id"]').val();
                d.warehouse_id = $('select[name="warehouse_id"]').val();
                d.store_type_id = $('#filter_store_type_id').val() || 'all';
            }
        },
        columns: [
            { data: 'art_no', name: 'art_no', width: '11%' },
            { data: 'barcode', name: 'barcode', className: 'text-center', width: '10%' },
            { data: 'item_name', name: 'item_name', width: '14%' },
            { data: 'sleeve_type', name: 'sleeve_type', className: 'text-center', width: '7%' },
            { data: 'size', name: 'size', className: 'text-center', width: '5%' },
            { data: 'store_location', name: 'store_location', className: 'text-center', width: '9%' },
            { data: 'op_stock', name: 'op_stock', className: 'text-center', width: '7%' },
            { data: 'inward', name: 'inward', className: 'text-center', width: '7%' },
            { data: 'sales', name: 'sales', className: 'text-center', width: '7%' },
            { data: 'closing', name: 'closing', className: 'text-center', width: '7%' },
            { data: 'sales_return', name: 'sales_return', className: 'text-center', width: '7%' },
            { data: 'net_closing', name: 'net_closing', className: 'text-center', width: '9%' }
        ],
        dom: '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6 d-flex justify-content-center justify-content-md-end"f>>rt<"row"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>',
        lengthMenu: [10, 25, 50, 100],
        pageLength: 10,
        drawCallback: function (settings) {
            var json = settings.json;
            if (json && json.totals) {
                $('#sub_total_op_stock').html(json.totals.op_stock);
                $('#sub_total_inward').html(json.totals.inward);
                $('#sub_total_sales').html(json.totals.sales);
                $('#sub_total_closing').html(json.totals.closing);
                $('#sub_total_sales_return').html(json.totals.sales_return);
                $('#sub_total_net_closing').html(json.totals.net_closing);
            } else {
                var api = this.api();
                var intVal = function (i) {
                    return typeof i === 'string' ? i.replace(/<[^>]*>/g, '').replace(/[\₹,]/g, '').trim() * 1 : typeof i === 'number' ? i : 0;
                };
                var fmt = function (num) { return parseFloat(num || 0).toLocaleString('en-IN', { maximumFractionDigits: 0 }); };
                $('#sub_total_op_stock').html(fmt(api.column(6, { page: 'current' }).data().reduce(function(a,b){ return intVal(a)+intVal(b); }, 0)));
                $('#sub_total_inward').html(fmt(api.column(7, { page: 'current' }).data().reduce(function(a,b){ return intVal(a)+intVal(b); }, 0)));
                $('#sub_total_sales').html(fmt(api.column(8, { page: 'current' }).data().reduce(function(a,b){ return intVal(a)+intVal(b); }, 0)));
                $('#sub_total_closing').html(fmt(api.column(9, { page: 'current' }).data().reduce(function(a,b){ return intVal(a)+intVal(b); }, 0)));
                $('#sub_total_sales_return').html(fmt(api.column(10, { page: 'current' }).data().reduce(function(a,b){ return intVal(a)+intVal(b); }, 0)));
                $('#sub_total_net_closing').html(fmt(api.column(11, { page: 'current' }).data().reduce(function(a,b){ return intVal(a)+intVal(b); }, 0)));
            }
        }
    });
}

function drillDownToStockInwardSalesInvoices(event, brandId, brandName, artNo) {
    if (event) {
        event.stopPropagation();
    }
    isStockInwardSalesRoot = false;
    if (stockInwardSalesXhr && stockInwardSalesXhr.readyState !== 4) {
        stockInwardSalesXhr.abort();
    }

    $('#stockInwardSalesBreadcrumb').attr('style', 'display: flex !important;');

    if (artNo) {
        var breadcrumbHtml = `<button class="btn btn-sm btn-outline-secondary me-2 rounded-pill" onclick="drillDownToStockInwardSalesDetails(${brandId}, '${brandName}')">
            <i class="ri ri-arrow-left-line"></i> Back to ${brandName}
        </button>
        <span class="text-muted fw-bold">All Brands &nbsp; <i class="ri-arrow-right-s-line"></i> &nbsp; <a href="javascript:void(0)" onclick="drillDownToStockInwardSalesDetails(${brandId}, '${brandName}')">${brandName}</a> &nbsp; <i class="ri-arrow-right-s-line"></i> &nbsp; <span class="text-primary">${artNo} - Invoices</span></span>`;
        $('#stockInwardSalesBreadcrumb').html(breadcrumbHtml);
    } else {
        var breadcrumbHtml = `<button class="btn btn-sm btn-outline-secondary me-2 rounded-pill" onclick="renderStockInwardSalesBrandLevel()">
            <i class="ri ri-arrow-left-line"></i> Back to Brands
        </button>
        <span class="text-muted fw-bold">All Brands &nbsp; <i class="ri-arrow-right-s-line"></i> &nbsp; <span class="text-primary">${brandName} - Sales Invoices</span></span>`;
        $('#stockInwardSalesBreadcrumb').html(breadcrumbHtml);
    }

    var invFootHtml = `<tr class="fw-bold bg-light">
        <th colspan="6" class="text-end fw-bold">TOTAL</th>
        <th class="text-center fw-bold text-primary" id="inv_total_sold_qty">0</th>
        <th class="text-end fw-bold text-primary" id="inv_total_amount">0</th>
        <th colspan="2"></th>
    </tr>`;
    $('#stockInwardSalesTfoot').html(invFootHtml).show();

    destroyStockInwardSalesDataTable();
    $('#stockInwardSalesTbody').empty();

    var invHeaderHtml = `<tr>
        <th class="text-center">S.No</th>
        <th class="text-center">Invoice No</th>
        <th class="text-center">Invoice Date</th>
        <th class="text-center">SO No</th>
        <th>Customer</th>
        <th>Art No(s)</th>
        <th class="text-center">Sold Qty</th>
        <th class="text-end">Amount</th>
        <th class="text-center">Status</th>
        <th class="text-center">Action</th>
    </tr>`;
    $('#stockInwardSalesThead').html(invHeaderHtml);

    $('#stockInwardSalesTable').DataTable({
        processing: true,
        serverSide: true,
        autoWidth: false,
        ajax: {
            url: "{{ url('warehouse_reports/stock_inward_sales_invoices') }}",
            type: "GET",
            data: function (d) {
                d.brand_id = brandId;
                d.brand_name = brandName;
                d.art_no = artNo;
                d.from_date = $('.start_date').val();
                d.to_date = $('.end_date').val();
                d.store_id = $('select[name="store_id"]').val();
                d.customer_id = $('select[name="customer_id"]').val();
                d.warehouse_id = $('select[name="warehouse_id"]').val();
                d.store_type_id = $('#filter_store_type_id').val() || 'all';
            }
        },
        columns: [
            { data: 'sno', name: 'sno', className: 'text-center', width: '5%' },
            { data: 'inv_no', name: 'inv_no', className: 'text-center text-nowrap', width: '13%' },
            { data: 'inv_date', name: 'inv_date', className: 'text-center text-nowrap', width: '10%' },
            { data: 'so_no', name: 'so_no', className: 'text-center text-nowrap', width: '12%' },
            { data: 'customer', name: 'customer', width: '20%' },
            { data: 'art_nos', name: 'art_nos', width: '14%' },
            { data: 'sold_qty', name: 'sold_qty', className: 'text-center fw-bold', width: '8%' },
            { data: 'amount', name: 'amount', className: 'text-end fw-bold', width: '10%' },
            { data: 'status', name: 'status', className: 'text-center', width: '8%' },
            { data: 'action', name: 'action', className: 'text-center', orderable: false, width: '8%' }
        ],
        dom: '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6 d-flex justify-content-center justify-content-md-end"f>>rt<"row"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>',
        lengthMenu: [10, 25, 50, 100],
        pageLength: 10,
        footerCallback: function (row, data, start, end, display) {
            var api = this.api();
            var json = api.ajax.json();
            if (json && json.totals) {
                $('#inv_total_sold_qty').html(json.totals.sold_qty);
                $('#inv_total_amount').html(json.totals.amount);
            }
        }
    });
}

window.printStockInwardSalesReport = function() {
    var $table = $('#stockInwardSalesTable');
    if (!$table.length) {
        window.print();
        return;
    }

    var title = ($('#active_report_title').clone().children('i, svg, .ri, .bx').remove().end().text() || 'Stock Inward Sales Report')
        .replace(/[^\w\s\-_]/gi, '')
        .replace(/\s+/g, ' ')
        .trim() || 'Stock Inward Sales Report';
    var dateRange = $('#warehouse_date_range').val() || (($('.start_date').val() || '') + ' to ' + ($('.end_date').val() || ''));

    var $theadClone = $table.find('thead').clone();
    $theadClone.find('.no-export, .d-none, button, i, script').remove();

    var $tfootClone = $table.find('tfoot').clone();
    $tfootClone.find('.no-export, .d-none, button, i, script').remove();

    var rowChunks = [];
    if ($.fn.DataTable.isDataTable($table[0])) {
        var dt = $table.DataTable();
        dt.rows({ search: 'applied' }).nodes().each(function(tr) {
            var $trClone = $(tr).clone();
            $trClone.find('.no-export, .d-none, button, i, script').remove();
            $trClone.removeAttr('onclick style');
            rowChunks.push($trClone[0].outerHTML);
        });
    } else {
        var $tbodyClone = $table.find('tbody').clone();
        $tbodyClone.find('.no-export, .d-none, button, i, script').remove();
        rowChunks.push($tbodyClone.html());
    }
    var tbodyHtml = rowChunks.join('');

    var html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + title + '</title>'
        + '<style>'
        + '@page { size: A4 landscape; margin: 10mm; }'
        + '* { box-sizing: border-box; }'
        + 'html, body { margin: 0; padding: 14px 18px; background: #fff; color: #384551; font-family: "Public Sans", "Segoe UI", -apple-system, BlinkMacSystemFont, Arial, sans-serif; }'
        + '.print-title { font-size: 28px; font-weight: 500; color: #384551; margin: 0 0 18px 0; line-height: 1.2; }'
        + 'table { width: 100%; border-collapse: collapse; font-size: 11px; }'
        + 'thead { display: table-header-group; }'
        + 'tfoot { display: table-row-group; }'
        + 'th, td { border: none !important; padding: 10px 8px; vertical-align: middle; text-align: center; color: #384551; }'
        + 'thead th { background: transparent; font-weight: 700; text-transform: uppercase; font-size: 10.5px; color: #22303e; letter-spacing: 0.4px; border: none !important; padding: 10px 8px; }'
        + 'thead tr:first-child th[colspan] { border: none !important; padding-bottom: 6px; }'
        + 'tbody tr:nth-child(odd) td { background: #ffffff; }'
        + 'tbody tr:nth-child(even) td { background: #f8f9fa; -webkit-print-color-adjust: exact; print-color-adjust: exact; }'
        + 'tbody td { border: none !important; }'
        + 'tbody td:first-child { text-align: left; font-weight: 500; color: #22303e; text-transform: uppercase; }'
        + 'tbody td:last-child, tfoot th:last-child, tfoot td:last-child { text-align: right; white-space: nowrap; }'
        + 'tfoot th, tfoot td { background: #f5f5f9; font-weight: 600; font-size: 11px; color: #22303e; border: none !important; padding: 10px 8px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }'
        + '.fw-bold { font-weight: 500; color: #22303e; }'
        + '.text-dark { color: #22303e; }'
        + '.text-muted { color: #566a7f; }'
        + '.text-primary { color: #22303e; }'
        + '.text-nowrap { white-space: nowrap; }'
        + '.style-split-item { display: block; font-size: 9px; line-height: 1.3; color: #566a7f; font-weight: 400; white-space: nowrap; }'
        + '.mt-1 { margin-top: 2px; }'
        + 'a { color: #22303e; text-decoration: none; font-weight: 500; }'
        + 'tr { page-break-inside: avoid; }'
        + '</style></head><body>'
        + '<h1 class="print-title">' + $('<div>').text(title).html() + '</h1>'
        + '<table><thead>' + $theadClone.html() + '</thead><tbody>' + tbodyHtml + '</tbody><tfoot>' + $tfootClone.html() + '</tfoot></table>'
        + '</body></html>';

    var printWin = window.open('', '_blank');
    if (!printWin) {
        window.print();
        return;
    }
    printWin.document.open();
    printWin.document.write(html);
    printWin.document.close();

    var triggerPrint = function() {
        printWin.focus();
        if (printWin.requestAnimationFrame) {
            printWin.requestAnimationFrame(function() {
                printWin.requestAnimationFrame(function() {
                    printWin.print();
                });
            });
        } else {
            printWin.print();
        }
    };

    var waitForReady = function() {
        if (printWin.closed) return;
        if (printWin.document.readyState === 'complete') {
            if (printWin.document.fonts && printWin.document.fonts.ready) {
                printWin.document.fonts.ready.then(triggerPrint).catch(triggerPrint);
            } else {
                triggerPrint();
            }
        } else {
            setTimeout(waitForReady, 100);
        }
    };
    waitForReady();
};

window.initStockInwardSalesTable = function() {
    renderStockInwardSalesBrandLevel();
};
function initStockInwardSalesTable() {
    window.initStockInwardSalesTable();
}

if ($('#stock-inward-sales').hasClass('active')) {
    window.initStockInwardSalesTable();
}
</script>
