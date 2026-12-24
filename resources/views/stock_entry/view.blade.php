@extends('layouts.common')
@section('title', 'Stock Entry - ' . env('WEBSITE_NAME'))
@section('content')
    <div class="container-xxl section-padding">
        <div class="row">
            <div class="col-lg-12">
                <div class="table-header-box d-flex justify-content-between align-items-center mb-3">
                    <h4 class="mb-0">Stock Entry</h4>
                    <div class="d-flex gap-2">
                        @if(auth()->id() == 1 || auth()->user()->can('create stock-entry-raw-materials') || auth()->user()->can('create stock-entry-finished-goods'))
                            <div class="btn-group" id="import-dropdown-group" style="display: none;">
                                <button type="button" class="btn btn-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" id="import-stock-btn">
                                    <i class="menu-icon icon-base ri ri-upload-2-line"></i> Import
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow border">
                                    <li>
                                        <a class="dropdown-item d-flex align-items-center py-2" href="javascript:void(0)" data-bs-toggle="modal" data-bs-target="#importModal">
                                            <i class="ri-file-list-3-line me-2 text-primary fs-5"></i>
                                            <div>
                                                <div class="fw-bold">Raw Materials</div>
                                                <small class="text-muted">Fabric / Accessories</small>
                                            </div>
                                        </a>
                                    </li>
                                    <li><hr class="dropdown-divider my-1"></li>
                                    <li>
                                        <a class="dropdown-item d-flex align-items-center py-2" href="javascript:void(0)" data-bs-toggle="modal" data-bs-target="#scrapImportModal">
                                            <i class="ri-recycle-line me-2 text-warning fs-5"></i>
                                            <div>
                                                <div class="fw-bold">Scrap Materials</div>
                                                <small class="text-muted">Scrap Store Stocks (KGS)</small>
                                            </div>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                            {{-- <button type="button" class="btn btn-secondary" id="import-fg-direct-btn" data-bs-toggle="modal" data-bs-target="#importModal" style="display: none;"><i class="menu-icon icon-base ri ri-upload-2-line"></i> Import </button> --}}
                        @endif
                        @if(auth()->id() == 1 || auth()->user()->can('view stock-entry-finished-goods') || auth()->user()->can('view stock-entry-raw-materials'))
                            <div id="stock-export-filter-box" class="d-flex align-items-center gap-1">
                                <input type="text" id="stock_export_date" class="form-control form-control-sm" style="width: 190px;" placeholder="DD-MM-YYYY to DD-MM-YYYY" title="Select Date Range (From Date to To Date)">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="stock_export_reset_btn" title="Reset Date Filter"><i class="ri ri-refresh-line"></i></button>
                            </div>
                        @endif
                        @if(auth()->id() == 1 || auth()->user()->can('view stock-entry-finished-goods'))
                            <div class="btn-group" id="fg-export-dropdown-group" style="display: none;">
                                <button type="button" class="btn btn-outline-success dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="menu-icon icon-base ri ri-file-excel-line"></i> Export
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow border">
                                    <li>
                                        <a href="{{ url('stock_entries/export-finished-goods') }}" class="dropdown-item d-flex align-items-center py-2 disabled" id="export-finished-goods-btn" style="pointer-events: none; opacity: 0.5;" tabindex="-1" aria-disabled="true">
                                            <i class="ri-file-excel-line me-2 text-success"></i> Export Finished Goods
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ url('stock_entries/export-barcode') }}" class="dropdown-item d-flex align-items-center py-2 disabled" id="export-barcode-btn" style="pointer-events: none; opacity: 0.5;" tabindex="-1" aria-disabled="true">
                                            <i class="ri-barcode-line me-2 text-primary"></i> Export Barcode
                                        </a>
                                    </li>
                                </ul>
                            </div>

                            <div class="btn-group" id="fg-actions-dropdown-group" style="display: none;">
                                <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="menu-icon icon-base ri ri-tools-line"></i> Actions
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow border">
                                    <li>
                                        <a href="{{ url('fg_stock_taking') }}" class="dropdown-item d-flex align-items-center py-2" id="stock-taking-btn">
                                            <i class="ri-qr-scan-2-line me-2 text-primary"></i> Stock Taking
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ route('stock_movements.index') }}" class="dropdown-item d-flex align-items-center py-2" id="stock-movement-btn">
                                            <i class="ri-arrow-left-right-line me-2 text-info"></i> Stock Movement
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        @endif
                        @if(auth()->id() == 1 || auth()->user()->can('create stock-entry-finished-goods'))
                            <a href="{{ route('stock_entries.finished_goods_add') }}" class="btn btn-primary" id="add-fg-stock-entry-btn" style="display: none;">
                                <i class="menu-icon icon-base ri ri-add-circle-line"></i> Add
                            </a>
                        @endif
                        @if(auth()->id() == 1 || auth()->user()->can('view stock-entry-raw-materials'))
                            <a href="{{ url('stock_entries/export-raw-materials') }}" class="btn btn-outline-success disabled" id="export-raw-materials-btn" style="display: none; pointer-events: none; opacity: 0.5;" tabindex="-1" aria-disabled="true">
                                <i class="menu-icon icon-base ri ri-file-excel-line"></i> Export
                            </a>
                        @endif
                        @if(auth()->id() == 1 || auth()->user()->can('create stock-entry-raw-materials'))
                            <a href="{{ route('stock_entries.adjustment_logs') }}" class="btn btn-outline-primary" id="adjust-fabric-closing-btn" style="display: none;">
                                <i class="menu-icon icon-base ri ri-equalizer-line"></i> Adjust Closing
                            </a>
                            <a class="btn btn-primary" id="add-stock-entry-btn" href="{{ url('stock_entries/add') }}"
                                style="display: none;">
                                <i class="menu-icon icon-base ri ri-add-circle-line"></i> Add
                            </a>
                        @endif
                    </div>
                </div>
                <div class="col-lg-12">
                    @include('flash_messages')
                </div>
                <div class="card">
                    <div class="card-body">
                        <!-- Tabs Section -->
                        <div class="d-flex justify-content-center mb-4">
                            <div class="nav nav-pills custom-segment-tabs p-1 rounded-pill bg-light" id="stockEntryTabs" role="tablist">
                                @if(auth()->id() == 1 || auth()->user()->can('view stock-entry-raw-materials'))
                                    <button class="nav-link rounded-pill px-4 fw-bold" id="raw-material-tab" type="button" data-entry-type="Raw Material">Raw Materials</button>
                                @endif
                                @if(auth()->id() == 1 || auth()->user()->can('view stock-entry-finished-goods'))
                                    <button class="nav-link rounded-pill px-4 fw-bold" id="finished-goods-tab" type="button" data-entry-type="Finished Goods">Finished Goods</button>
                                @endif
                            </div>
                        </div>

                        <style>
                            .custom-segment-tabs {
                                background-color: #f1f3f6 !important;
                                border: 1px solid #e0e0e0;
                                display: inline-flex;
                                min-width: 300px;
                            }

                            .custom-segment-tabs .nav-link {
                                color: #6c757d;
                                transition: all 0.3s ease;
                                flex: 1;
                                text-align: center;
                            }

                            .custom-segment-tabs .nav-link:hover {
                                color: #5d596c;
                            }

                            .custom-segment-tabs .nav-link.active {
                                background-color: #ffffff !important;
                                color: #696cff !important;
                                box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
                            }

                            #import-stock-btn.dropdown-toggle,
                            #import-stock-btn.dropdown-toggle:hover,
                            #import-stock-btn.dropdown-toggle:focus,
                            #import-stock-btn.dropdown-toggle:active,
                            #import-stock-btn.dropdown-toggle.show,
                            .show > #import-stock-btn.btn-secondary,
                            .show > #import-stock-btn.dropdown-toggle {
                                background-color: #8592a3 !important;
                                border-color: #8592a3 !important;
                                color: #ffffff !important;
                                box-shadow: none !important;
                            }
                        </style>

                        <!-- Raw Materials Filter Options -->
                        <div class="filter-box mb-4" id="rm-filter-box" style="display: none;">
                            <div class="row g-3 align-items-center">
                                <div class="col-lg-12">
                                    <h5 class="mb-0">Filter</h5>
                                </div>
                                <div class="col-md-4 col-lg-3">
                                    <select name="rm_store_category_id" id="rm_store_category_id" class="form-select select2" data-placeholder="Select Store Category">
                                        <option value="">Select Store Category</option>
                                        @foreach($storeCategories ?? [] as $cat)
                                            <option value="{{ $cat->id }}">{{ $cat->category_name }}{{ $cat->code ? ' (' . $cat->code . ')' : '' }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4 col-lg-3 d-flex gap-2">
                                    <button type="button" id="rm_reset_btn" class="btn btn-secondary text-uppercase">Reset</button>
                                </div>
                            </div>
                        </div>

                        <!-- Finished Goods Filter Options -->
                        <div class="filter-box mb-4" id="fg-filter-box" style="display: none;">
                            <div class="row g-3 align-items-center">
                                <div class="col-lg-12">
                                    <h5 class="mb-0">Filter</h5>
                                </div>
                                <div class="col-md-4 col-lg-3">
                                    <select name="fg_warehouse_id" id="fg_warehouse_id" class="form-select select2" data-placeholder="Select Warehouse">
                                        <option value="">Select Warehouse</option>
                                        @foreach($warehouses ?? [] as $wh)
                                            <option value="{{ $wh->id }}">{{ $wh->warehouse_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4 col-lg-3">
                                    <select name="fg_store_type_id" id="fg_store_type_id" class="form-select select2" data-placeholder="Select Store Type">
                                        <option value="">Select Store Type</option>
                                        @foreach($storeTypes ?? [] as $st)
                                            <option value="{{ $st->id }}">{{ $st->store_type_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4 col-lg-3 d-flex gap-2">
                                    <!-- <button type="button" id="fg_filter_btn" class="btn btn-primary text-uppercase">Filter</button> -->
                                    <button type="button" id="fg_reset_btn" class="btn btn-secondary text-uppercase">Reset</button>
                                </div>
                            </div>
                        </div>

                        <!-- Data Table -->
                        <div class="card-datatable">
                            <table class="stock-entry-table table">
                                <thead class="table">
                                    <tr>
                                        <th>#</th>
                                        <th>Stock Entry No.</th>
                                        <th>Stock Date</th>
                                        <th>GRN No.</th>
                                        <th>PO Invoice No.</th>
                                        <th>Ref. / Job Card No.</th>
                                        <th>Warehouse</th>
                                        <th>Store Category</th>
                                        <th>Supplier Name</th>
                                        <th>Store Type</th>
                                        <th>Total Items</th>
                                        <th>Art No.</th>
                                        <th>Fabric Type</th>
                                        <th>Sleeve Type</th>
                                        <th>Size</th>
                                        <th>SKU</th>
                                        <th>Total Qty</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Stock Adjustment -->
    <div class="modal fade" id="modalAdjustment" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Quick Stock Adjustment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formAdjustment" autocomplete="off">
                    @csrf
                    <div class="modal-body">
                        <div id="adjustment-alert-container"></div>
                        <div class="mb-3">
                            <div class="input-group input-group-merge">
                                <span class="input-group-text" id="basic-addon-search31"><i class="ri ri-search-line"></i></span>
                                <input type="text" id="adjustment-search" class="form-control" placeholder="Search by Category, Material or Art No..." aria-label="Search..." aria-describedby="basic-addon-search31">
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm" id="adjustment-table">
                                <thead class="bg-light">
                                    <tr>
                                        <th style="width: 40px;"><input type="checkbox" class="form-check-input" id="check-all"></th>
                                        <th>Category</th>
                                        <th>Material</th>
                                        <th>Art No</th>
                                        <th>Current Qty</th>
                                        <th style="width: 120px;">Add Qty *</th>
                                        <th>Approved By *</th>
                                        <th>Reason *</th>
                                    </tr>
                                </thead>
                                <tbody id="adjustment-items-body">
                                    <tr>
                                        <td colspan="8" class="text-center">Loading items...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary" id="btn-save-adjustment">Adjust Stock</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Import Modal -->
    <div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="importModalLabel">Import Raw Materials Stock</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="{{ url('stock_entries/import-raw-materials') }}" method="POST" enctype="multipart/form-data"
                    id="import-stock-form">
                    @csrf
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="import_file" class="form-label">Upload File (CSV, Excel)</label>
                            <input class="form-control" type="file" id="import_file" name="import_file" accept=".csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel" required>
                        </div>
                        <div class="mb-3">
                            <a href="{{ url('stock_entries/download-raw-material-sample') }}" class="btn btn-sm btn-outline-info" id="import-sample-link">
                                <i class="ri ri-download-2-line"></i> Download Sample Format
                            </a>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Import</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Scrap Import Modal -->
    <div class="modal fade" id="scrapImportModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title d-flex align-items-center">
                        <i class="ri ri-recycle-line text-warning me-2 fs-4"></i> Import Scrap Materials Stock
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="{{ url('stock_entries/import-scrap-materials') }}" method="POST" enctype="multipart/form-data"
                    id="scrap-import-stock-form">
                    @csrf
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="scrap_import_file" class="form-label">Upload Scrap File (CSV, Excel)</label>
                            <input class="form-control" type="file" id="scrap_import_file" name="import_file" accept=".csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel" required>
                        </div>
                        <div class="mb-3">
                            <a href="{{ url('stock_entries/download-scrap-material-sample') }}" class="btn btn-sm btn-outline-info">
                                <i class="ri ri-download-2-line"></i> Download Scrap Sample Format
                            </a>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Import Scrap Stock</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <script>
        let table;
        const importConfigs = {
            'Raw Material': {
                title: 'Import Raw Materials Stock',
                action: "{{ url('stock_entries/import-raw-materials') }}",
                sample: "{{ url('stock_entries/download-raw-material-sample') }}"
            },
            'Finished Goods': {
                title: 'Import Finished Goods Stock',
                action: "{{ url('stock_entries/import-finished-goods') }}",
                sample: "{{ url('stock_entries/download-finished-goods-sample') }}"
            }
        };

        function updateImportModal(entryType) {
            const config = importConfigs[entryType] || importConfigs['Raw Material'];
            $('#importModalLabel').text(config.title);
            $('#import-stock-form').attr('action', config.action);
            $('#import-sample-link').attr('href', config.sample);
        }

        function parseStockDateRange() {
            const raw = ($('#stock_export_date').val() || '').trim();
            if (!raw) {
                return { from_date: '', to_date: '' };
            }
            if (raw.indexOf(' to ') !== -1) {
                const parts = raw.split(' to ');
                return {
                    from_date: (parts[0] || '').trim(),
                    to_date: (parts[1] || parts[0] || '').trim()
                };
            }
            return { from_date: raw, to_date: raw };
        }

        $(function () {
            table = $('.stock-entry-table').DataTable({
                responsive: true,
                paging: true,
                autoWidth: false,
                searching: true,
                ordering: true,
                info: true,
                lengthChange: true,
                processing: true,
                serverSide: true,
                ajax: {
                    url: "{{ url('stock_entries') }}",
                    data: function (d) {
                        d.art_no = new URLSearchParams(window.location.search).get('art_no');
                        d.grn_no = new URLSearchParams(window.location.search).get('grn_no');
                        d.entry_type = $('#stockEntryTabs .nav-link.active').data('entry-type');
                        const range = parseStockDateRange();
                        d.from_date = range.from_date;
                        d.to_date = range.to_date;
                        if (d.entry_type === 'Finished Goods') {
                            d.warehouse_id = $('#fg_warehouse_id').val();
                            d.store_type_id = $('#fg_store_type_id').val();
                        } else {
                            d.material_category = $('#rm_store_category_id').val();
                        }
                    }
                },
                columns: [{
                    data: 'DT_RowIndex',
                    name: 'DT_RowIndex',
                    orderable: false,
                    searchable: false
                },
                {
                    data: 'stock_entry_no',
                    name: 'stock_entry_no'
                },
                {
                    data: 'stock_date',
                    name: 'stock_date'
                },
                {
                    data: 'grn_no',
                    name: 'grn_no'
                },
                {
                    data: 'po_invoice_no',
                    name: 'po_invoice_no',
                    visible: false
                },
                {
                    data: 'job_card_no',
                    name: 'job_card_no'
                },
                {
                    data: 'warehouse',
                    name: 'warehouse',
                    visible: false
                },
                {
                    data: 'store_category',
                    name: 'store_category'
                },
                {
                    data: 'supplier_name',
                    name: 'supplier_name',
                    visible: false
                },
                {
                    data: 'store_type',
                    name: 'store_type',
                    visible: false
                },
                {
                    data: 'item_name',
                    name: 'item_name',
                    visible: false
                },
                {
                    data: 'art_no',
                    name: 'art_no',
                    visible: false
                },
                {
                    data: 'fabric_type',
                    name: 'fabric_type',
                    visible: false
                },
                {
                    data: 'sleeve_type',
                    name: 'sleeve_type',
                    visible: false
                },
                {
                    data: 'size',
                    name: 'size',
                    visible: false
                },
                {
                    data: 'sku',
                    name: 'sku',
                    visible: false
                },
                {
                    data: 'total_qty',
                    name: 'total_qty'
                },
                {
                    data: 'action',
                    name: 'action',
                    orderable: false,
                    searchable: false
                }
                ]
            });

            function updateExportButtonsState() {
                const range = parseStockDateRange();
                let exportBtns = $('#export-finished-goods-btn, #export-barcode-btn, #export-raw-materials-btn');
                if (range.from_date !== '' || range.to_date !== '') {
                    exportBtns.removeClass('disabled').removeAttr('tabindex').removeAttr('aria-disabled').css({ 'pointer-events': 'auto', 'opacity': '1' });
                } else {
                    exportBtns.addClass('disabled').attr('tabindex', '-1').attr('aria-disabled', 'true').css({ 'pointer-events': 'none', 'opacity': '0.5' });
                }
            }

            let stockDatePicker;
            if (typeof $.fn.flatpickr !== 'undefined') {
                stockDatePicker = $('#stock_export_date').flatpickr({
                    mode: 'range',
                    dateFormat: 'd-m-Y',
                    allowInput: true,
                    onChange: function (selectedDates) {
                        updateExportButtonsState();
                        if (selectedDates.length === 0 || selectedDates.length === 2) {
                            table.ajax.reload();
                        }
                    },
                    onClose: function (selectedDates) {
                        updateExportButtonsState();
                        if (selectedDates.length === 1) {
                            table.ajax.reload();
                        }
                    }
                });
            } else {
                $('#stock_export_date').on('change keyup input', function () {
                    updateExportButtonsState();
                    table.ajax.reload();
                });
            }

            $('#stockEntryTabs .nav-link').on('click', function () {
                $('#stockEntryTabs .nav-link').removeClass('active');
                $(this).addClass('active');
                $('#stock_export_date').val('');
                if (stockDatePicker && typeof stockDatePicker.clear === 'function') {
                    stockDatePicker.clear();
                }
                $('#fg_warehouse_id').val('');
                $('#fg_store_type_id').val('');
                $('#rm_store_category_id').val('');
                if ($.fn.select2) {
                    $('#fg_warehouse_id, #fg_store_type_id, #rm_store_category_id').trigger('change.select2');
                }
                updateExportButtonsState();
                applyTabLogic();
            });

            $('#stock_export_reset_btn').on('click', function () {
                $('#stock_export_date').val('');
                if (stockDatePicker && typeof stockDatePicker.clear === 'function') {
                    stockDatePicker.clear();
                }
                updateExportButtonsState();
                table.ajax.reload();
            });

            function applyTabLogic() {
                const activeTab = $('#stockEntryTabs .nav-link.active');
                if (activeTab.length === 0) return;

                if (activeTab.data('entry-type') === 'Finished Goods') {
                    $('#rm-filter-box').hide();
                    $('#fg-filter-box').show();
                    $('#add-stock-entry-btn, #adjust-fabric-closing-btn').hide();
                    updateImportModal('Finished Goods');
                    $('#import-dropdown-group').hide();
                    @if(auth()->id() == 1 || auth()->user()->can('create stock-entry-finished-goods'))
                        $('#import-fg-direct-btn').show();
                    @else
                        $('#import-fg-direct-btn').hide();
                    @endif
                    $('#fg-export-dropdown-group').show();
                    $('#fg-actions-dropdown-group').show();
                    $('#add-fg-stock-entry-btn').show();
                    $('#export-raw-materials-btn').hide();
                    table.column(1).visible(true);  // Stock Entry No
                    table.column(2).visible(true);  // Stock Date
                    table.column(3).visible(false); // GRN No
                    table.column(4).visible(false); // PO Invoice No
                    table.column(5).visible(true);  // Job Card No
                    table.column(6).visible(true);  // Warehouse
                    table.column(7).visible(false); // Store Category
                    table.column(8).visible(false); // Supplier Name
                    table.column(9).visible(true);  // Store Type
                    table.column(10).visible(true); // Item Name (Total Items)
                    table.column(11).visible(false);// Art No
                    table.column(12).visible(false);// Fabric Type
                    table.column(13).visible(false);// Sleeve Type
                    table.column(14).visible(false);// Size
                    table.column(15).visible(false);// SKU
                    table.column(16).visible(true); // Total Qty
                    table.column(17).visible(true); // Action
                } else {
                    $('#fg-filter-box').hide();
                    $('#rm-filter-box').show();
                    $('#import-fg-direct-btn').hide();

                    @if(auth()->id() == 1 || auth()->user()->can('create stock-entry-raw-materials'))
                        $('#import-dropdown-group').show();
                        $('#add-stock-entry-btn, #adjust-fabric-closing-btn').show();
                    @else
                        $('#import-dropdown-group').hide();
                        $('#add-stock-entry-btn, #adjust-fabric-closing-btn').hide();
                    @endif

                    updateImportModal('Raw Material');
                    $('#fg-export-dropdown-group').hide();
                    $('#fg-actions-dropdown-group').hide();
                    $('#add-fg-stock-entry-btn').hide();
                    $('#export-raw-materials-btn').show();
                    table.column(1).visible(true);  // Stock Entry No
                    table.column(2).visible(true);  // Stock Date
                    table.column(3).visible(true);  // GRN No
                    table.column(4).visible(true);  // PO Invoice No
                    table.column(5).visible(false); // Job Card No
                    table.column(6).visible(false); // Warehouse
                    table.column(7).visible(true);  // Store Category
                    table.column(8).visible(true);  // Supplier Name
                    table.column(9).visible(false); // Store Type
                    table.column(10).visible(false);// Item Name
                    table.column(11).visible(false);// Art No
                    table.column(12).visible(false);// Fabric Type
                    table.column(13).visible(false);// Sleeve Type
                    table.column(14).visible(false);// Size
                    table.column(15).visible(false);// SKU
                    table.column(16).visible(true); // Total Qty
                    table.column(17).visible(true); // Action
                }

                updateExportButtonsState();
                table.ajax.reload();
            }

            const urlParams = new URLSearchParams(window.location.search);
            const tabParam = urlParams.get('tab');
            let targetTab;
            if (tabParam === 'finished_goods') {
                targetTab = $('#finished-goods-tab');
            } else if (tabParam === 'raw_materials') {
                targetTab = $('#raw-material-tab');
            }

            if (targetTab && targetTab.length) {
                $('#stockEntryTabs .nav-link').removeClass('active');
                targetTab.addClass('active');
                applyTabLogic();
            } else {
                let firstTab = $('#stockEntryTabs .nav-link').first();
                if (firstTab.length) {
                    firstTab.addClass('active');
                    applyTabLogic();
                }
            }

            updateExportButtonsState();

            function getStockExportParams() {
                let params = new URLSearchParams();
                const range = parseStockDateRange();

                if (range.from_date) params.append('from_date', range.from_date);
                if (range.to_date) params.append('to_date', range.to_date);

                return params.toString();
            }

            $('#export-finished-goods-btn').on('click', function (e) {
                e.preventDefault();
                if ($(this).hasClass('disabled')) return false;
                let query = getStockExportParams();
                let url = "{{ url('stock_entries/export-finished-goods') }}";
                if (query) url += '?' + query;
                window.location.href = url;
            });

            $('#export-barcode-btn').on('click', function (e) {
                e.preventDefault();
                if ($(this).hasClass('disabled')) return false;
                let query = getStockExportParams();
                let url = "{{ url('stock_entries/export-barcode') }}";
                if (query) url += '?' + query;
                window.location.href = url;
            });

            $('#export-raw-materials-btn').on('click', function (e) {
                e.preventDefault();
                if ($(this).hasClass('disabled')) return false;
                let query = getStockExportParams();
                let url = "{{ url('stock_entries/export-raw-materials') }}";
                if (query) url += '?' + query;
                window.location.href = url;
            });

            $('#btn-filter').click(function () {
                table.ajax.reload();
            });

            $('#btn-reset').click(function () {
                window.history.replaceState({}, document.title, window.location.pathname);
                table.ajax.reload();
            });

            if ($.fn.select2) {
                $('#fg_warehouse_id, #fg_store_type_id, #rm_store_category_id').select2({
                    allowClear: true
                });
            }

            $('#rm_store_category_id').on('change', function () {
                table.ajax.reload();
            });

            $('#rm_reset_btn').on('click', function () {
                $('#rm_store_category_id').val('');
                if ($.fn.select2) {
                    $('#rm_store_category_id').trigger('change.select2');
                }
                table.ajax.reload();
            });

            $('#fg_warehouse_id, #fg_store_type_id').on('change', function () {
                table.ajax.reload();
            });

            $('#fg_filter_btn').on('click', function () {
                table.ajax.reload();
            });

            $('#fg_reset_btn').on('click', function () {
                $('#fg_warehouse_id').val('');
                $('#fg_store_type_id').val('');
                $('#rm_store_category_id').val('');
                if ($.fn.select2) {
                    $('#fg_warehouse_id, #fg_store_type_id, #rm_store_category_id').trigger('change.select2');
                }
                table.ajax.reload();
            });

            const searchParam = urlParams.get('search');
            if (searchParam) {
                table.search(searchParam).draw();
            }

            updateImportModal($('#stockEntryTabs .nav-link.active').data('entry-type'));
        });

        $(document).on('click', '.btn-adjust', function () {
            let btn = $(this);
            let entryId = btn.data('entry-id');
            let $body = $('#adjustment-items-body');
            $('#adjustment-search').val('');
            $('#adjustment-alert-container').html('');
            $body.html('<tr><td colspan="8" class="text-center"><span class="spinner-border spinner-border-sm" role="status"></span> Loading items...</td></tr>');
            $('#check-all').prop('checked', false);
            $('#modalAdjustment').modal('show');

            $.get("{{ url('stock_entries/get-items') }}/" + entryId, function (res) {
                if (res.success) {
                    let html = '';
                    res.items.forEach((item, index) => {
                        html += `
                                <tr>
                                    <td><input type="checkbox" class="form-check-input item-check" data-index="${index}"></td>
                                    <td>${item.category}</td>
                                    <td>${item.material}</td>
                                    <td><span class="badge bg-label-primary px-2">${item.art_no}</span></td>
                                    <td>${item.current_qty}</td>
                                    <td>
                                        <input type="hidden" name="adjustments[${index}][item_id]" value="${item.id}" disabled>
                                        <input type="number" step="0.01" class="form-control form-control-sm" name="adjustments[${index}][qty_to_add]" placeholder="0.00" disabled required>
                                    </td>
                                    <td><input type="text" class="form-control form-control-sm" name="adjustments[${index}][approved_by]" value="{{ auth()->user()->name }}" readonly disabled required></td>
                                    <td><input type="text" class="form-control form-control-sm" name="adjustments[${index}][reason]" placeholder="Reason" disabled required></td>
                                </tr>
                            `;
                    });
                    $body.html(html);
                } else {
                    $body.html('<tr><td colspan="8" class="text-center text-danger">Error loading items</td></tr>');
                }
            });
        });

        $(document).on('change', '#check-all', function () {
            $('.item-check:visible').prop('checked', $(this).prop('checked')).trigger('change');
        });

        $(document).on('change', '.item-check', function () {
            let row = $(this).closest('tr');
            let checked = $(this).prop('checked');
            row.find('input:not(.item-check)').prop('disabled', !checked);
        });

        $('#formAdjustment').on('submit', function (e) {
            e.preventDefault();
            $('#adjustment-alert-container').html('');

            if ($('.item-check:checked').length === 0) {
                $('#adjustment-alert-container').html(`
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="ri-error-warning-line me-2"></i> Please select at least one item to adjust.
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    `);
                $('#modalAdjustment').animate({ scrollTop: 0 }, 'slow');
                return;
            }

            let btn = $('#btn-save-adjustment');
            btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Adjusting...');

            $.ajax({
                url: "{{ route('stock_entries.quick_adjustment') }}",
                type: "POST",
                data: $(this).serialize(),
                success: function (res) {
                    if (res.success) {
                        $('#modalAdjustment').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: 'Success!',
                            text: res.message,
                            confirmButtonText: 'OK',
                            timer: 2000,
                            timerProgressBar: true
                        }).then(() => {
                            if (table && typeof table.ajax !== 'undefined') {
                                table.ajax.reload(null, false);
                            } else {
                                location.reload();
                            }
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Failed',
                            text: res.message,
                            confirmButtonText: 'OK'
                        });
                    }
                },
                error: function (xhr) {
                    let msg = 'Error adjusting stock. Please check the console.';
                    if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: msg,
                        confirmButtonText: 'OK'
                    });
                },
                complete: function () {
                    btn.prop('disabled', false).html('Adjust Stock');
                }
            });
        });

        $(document).on('keyup', '#adjustment-search', function () {
            let value = $(this).val().toLowerCase();
            let $rows = $('#adjustment-items-body tr:not(.no-result-row)');
            let matchCount = 0;

            $rows.each(function () {
                let category = $(this).find('td:nth-child(2)').text().toLowerCase();
                let material = $(this).find('td:nth-child(3)').text().toLowerCase();
                let artNo = $(this).find('td:nth-child(4)').text().toLowerCase();

                if (category.indexOf(value) > -1 || material.indexOf(value) > -1 || artNo.indexOf(value) > -1) {
                    $(this).show();
                    matchCount++;
                } else {
                    $(this).hide();
                }
            });

            $('#adjustment-items-body .no-result-row').remove();
            if (matchCount === 0 && $rows.length > 0) {
                $('#adjustment-items-body').append('<tr class="no-result-row"><td colspan="8" class="text-center fw-bold py-3 text-danger">Raw Material Not Found</td></tr>');
            }
        });
    </script>
    <style>
        .bg-label-primary {
            background-color: rgba(78, 103, 235, 0.1) !important;
            color: #4e67eb !important;
            padding: 5px 12px;
            border-radius: 6px;
            display: inline-block;
        }

        .stock-entry-table td {
            vertical-align: middle;
        }

        .mini-title {
            display: block;
            font-size: 11px;
            color: #888;
            font-weight: 500;
            margin-top: 2px;
        }
    </style>
@endsection