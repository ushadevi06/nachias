@extends('layouts.common')
@section('title', 'Add Stock Movement - ' . env('WEBSITE_NAME'))

@section('content')

<div class="container-xxl section-padding">
    <div class="row mb-3">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h4 class="mb-1 fw-bold text-dark">
                        <i class="ri ri-arrow-left-right-line text-primary me-2"></i>
                        Add Stock Movement
                    </h4>
                    <p class="text-muted mb-0 small">
                        Move Finished Goods stock between Store Types and Store Locations.
                    </p>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('stock_movements.index') }}" class="btn btn-outline-secondary btn">
                        <i class="ri ri-arrow-left-line me-1"></i> Back
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div id="resultAlertBox" class="mb-3" style="display: none;"></div>

    <!-- Step 1: Source & Destination -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="card-title mb-0 fw-semibold text-primary">
                <i class="ri ri-filter-3-line me-2"></i> 1. Select Source &amp; Destination
            </h5>
        </div>
        <div class="card-body">
            <div class="row g-3 mt-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold">From Store Type</label>
                    <select id="fromStoreTypeSelect" class="form-select select2" data-placeholder="Select From Store Type">
                        <option value="">All Store Types</option>
                        @foreach($storeTypes as $st)
                            <option value="{{ $st->id }}">{{ $st->store_type_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold">To Store Type</label>
                    <select id="toStoreTypeSelect" class="form-select select2" data-placeholder="Select To Store Type">
                        <option value="">Keep Same Store Type</option>
                        @foreach($storeTypes as $st)
                            <option value="{{ $st->id }}">{{ $st->store_type_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold">Brand (Optional)</label>
                    <select id="brandSelect" class="form-select select2" data-placeholder="Select Brand">
                        <option value="">All Brands</option>
                        @foreach($brands as $brand)
                            <option value="{{ $brand->id }}">{{ $brand->brand_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold">Warehouse (Optional)</label>
                    <select id="warehouseSelect" class="form-select select2" data-placeholder="Select Warehouse">
                        <option value="">All Warehouses</option>
                        @foreach($warehouses as $wh)
                            <option value="{{ $wh->id }}">{{ $wh->warehouse_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label fw-semibold">Quick Select Locations by Prefix / Pattern</label>
                    <div class="input-group">
                        <input type="text" id="quickPrefixInput" class="form-control" placeholder="e.g. S1, CB1-A-R, CB5-A (comma-separated)">
                        <button type="button" id="btnQuickMatch" class="btn btn-outline-primary">
                            <i class="ri ri-magic-line me-1"></i> Match &amp; Select
                        </button>
                        <button type="button" id="btnClearLocations" class="btn btn-outline-secondary"> Clear
                        </button>
                    </div>
                    <small class="text-muted">Type location names or prefixes separated by commas to auto-select below.</small>
                </div>

                <div class="col-md-6">
                    <label class="form-label fw-semibold">
                        From Store Locations <span class="text-danger">*</span>
                        <span class="badge bg-primary-subtle text-primary ms-1" id="selectedLocCountBadge">0 selected</span>
                    </label>
                    <select id="storeLocationSelect" class="form-select select2" multiple="multiple" data-placeholder="Select Store Locations (e.g. S1)...">
                        @foreach($storeLocations as $loc)
                            <option value="{{ $loc->id }}">{{ $loc->store_location }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold">Movement Date</label>
                    <input type="date" id="movementDateInput" class="form-control" value="{{ date('Y-m-d') }}">
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold">Target Location</label>
                    <select id="targetLocationMode" class="form-select">
                        <option value="same" selected>Same as Source Location</option>
                        <option value="custom">Custom Target Location</option>
                    </select>
                </div>

                <div class="col-md-3" id="customTargetLocWrap" style="display: none;">
                    <label class="form-label fw-semibold">Target Store Location <span class="text-danger">*</span></label>
                    <select id="targetLocationSelect" class="form-select select2">
                        <option value="">Select Target Location</option>
                        @foreach($storeLocations as $loc)
                            <option value="{{ $loc->id }}">{{ $loc->store_location }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold">Remarks</label>
                    <input type="text" id="remarksInput" class="form-control" placeholder="Optional notes...">
                </div>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button type="button" id="btnPreviewStock" class="btn btn-primary px-4">
                    <i class="ri ri-eye-line me-1"></i> Show Stock Preview
                </button>
            </div>
        </div>
    </div>

    <!-- Step 2: Preview Table -->
    <div id="previewCard" class="card shadow-sm border-0 mb-4" style="display: none;">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="card-title mb-0 fw-semibold text-dark d-flex align-items-center gap-2">
                <i class="ri ri-table-line text-primary"></i> 2. Stock Preview
            </h5>
            @if(auth()->id() == 1 || auth()->user()->can('create stock-entry-finished-goods'))
                <button type="button" id="btnMoveStock" class="btn btn-success px-4">
                    <i class="ri ri-check-double-line me-1"></i> Move Selected Stock
                </button>
            @endif
        </div>
        <div class="card-body">
            <!-- KPI Summary Cards -->
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <div class="card border shadow-none h-100 border-start border-info border-4 mb-0">
                        <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <div class="text-muted small fw-semibold text-uppercase">Locations</div>
                                <h5 class="mb-0 fw-bold text-info mt-1" id="badgeLocations">0</h5>
                            </div>
                            <div class="rounded bg-info-subtle text-info p-2 flex-shrink-0">
                                <i class="ri ri-map-pin-line fs-4"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border shadow-none h-100 border-start border-secondary border-4 mb-0">
                        <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <div class="text-muted small fw-semibold text-uppercase">Selected SKUs</div>
                                <h5 class="mb-0 fw-bold text-secondary mt-1" id="badgeSkus">0 / 0</h5>
                            </div>
                            <div class="rounded bg-secondary-subtle text-secondary p-2 flex-shrink-0">
                                <i class="ri ri-barcode-line fs-4"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border shadow-none h-100 border-start border-primary border-4 mb-0">
                        <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <div class="text-muted small fw-semibold text-uppercase">Selected Qty</div>
                                <h5 class="mb-0 fw-bold text-primary mt-1" id="badgeSelectedQty">0 Pcs</h5>
                            </div>
                            <div class="rounded bg-primary-subtle text-primary p-2 flex-shrink-0">
                                <i class="ri ri-stack-line fs-4"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right-aligned Search -->
            <div class="d-flex justify-content-end align-items-center mb-3">
                <div class="input-group input-group-sm" style="max-width: 340px;">
                    <span class="input-group-text bg-white"><i class="ri ri-search-line text-muted"></i></span>
                    <input type="text" id="previewSearchInput" class="form-control" placeholder="Filter preview by Location, Art No, SKU, Size...">
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-hover table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width: 40px;">
                                <input type="checkbox" id="checkAllRows" class="form-check-input" checked>
                            </th>
                            <th>Location</th>
                            <th>Warehouse</th>
                            <th>From Store</th>
                            <th>Brand</th>
                            <th>Style</th>
                            <th>Art No</th>
                            <th class="text-center">Size</th>
                            <th class="text-center">Sleeve</th>
                            <th>SKU / Barcode</th>
                            <th class="text-end">Available Qty</th>
                            <th class="text-end" style="width: 130px;">Move Qty</th>
                        </tr>
                    </thead>
                    <tbody id="previewTbody"></tbody>
                </table>
            </div>

            <!-- AJAX Pagination -->
            <div id="previewPaginationWrap" class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3" style="display: none !important;">
                <div class="text-muted small" id="previewPaginationInfo">Showing 0 to 0 of 0 entries</div>
                <nav aria-label="Stock preview pagination">
                    <ul class="pagination pagination-sm mb-0" id="previewPaginationLinks"></ul>
                </nav>
            </div>
        </div>
    </div>
</div>
<style>
    .move-qty-input::-webkit-outer-spin-button,
    .move-qty-input::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    .move-qty-input {
        -moz-appearance: textfield;
        appearance: textfield;
    }
</style>
@endsection

@section('scripts')
<script>
$(document).ready(function() {
    let previewItems = [];
    let selectionMap = {};
    let totalAvailableSkus = 0;
    let currentPreviewPage = 1;
    const previewPerPage = 10;
    let previewSearchTimer = null;

    function updateSelectedLocCount() {
        let count = ($('#storeLocationSelect').val() || []).length;
        $('#selectedLocCountBadge').text(count + ' selected');
    }

    $('#storeLocationSelect').on('change', updateSelectedLocCount);

    $('#targetLocationMode').on('change', function() {
        if ($(this).val() === 'custom') {
            $('#customTargetLocWrap').show();
        } else {
            $('#customTargetLocWrap').hide();
        }
    });

    $('#btnQuickMatch').on('click', function() {
        let raw = $('#quickPrefixInput').val().trim();
        if (!raw) {
            Swal.fire({ icon: 'warning', title: 'Prefix Required', text: 'Please enter at least one location prefix (e.g. S1, CB1-A-R).' });
            return;
        }
        let prefixes = raw.split(',').map(s => s.trim().toUpperCase()).filter(Boolean);
        let currentVals = $('#storeLocationSelect').val() || [];
        let matched = new Set(currentVals.map(String));

        $('#storeLocationSelect option').each(function() {
            let text = $(this).text().trim().toUpperCase();
            if (prefixes.some(p => text.startsWith(p) || text.includes(p))) {
                matched.add(String($(this).val()));
            }
        });

        $('#storeLocationSelect').val(Array.from(matched)).trigger('change');
    });

    $('#btnClearLocations').on('click', function() {
        $('#quickPrefixInput').val('');
        $('#storeLocationSelect').val(null).trigger('change');
        $('#previewCard').slideUp();
        selectionMap = {};
        totalAvailableSkus = 0;
    });

    function recalcSelectedSummary() {
        let selectedQty = 0;
        let selectedCount = 0;
        let locSet = new Set();

        Object.values(selectionMap).forEach(function(entry) {
            if (entry.checked) {
                selectedQty += parseFloat(entry.move_qty) || 0;
                selectedCount++;
                if (entry.store_location_id) {
                    locSet.add(entry.store_location_id);
                }
            }
        });

        $('#badgeLocations').text(locSet.size);
        $('#badgeSkus').text(selectedCount + ' / ' + totalAvailableSkus);
        $('#badgeSelectedQty').text(selectedQty.toFixed(2).replace(/\.00$/, '') + ' Pcs');
        $('#btnMoveStock').prop('disabled', selectedCount === 0);
    }

    function syncCheckAllState() {
        let entries = Object.values(selectionMap);
        if (!entries.length) {
            $('#checkAllRows').prop('checked', false);
            return;
        }
        let allChecked = entries.every(function(entry) {
            return entry.checked;
        });
        $('#checkAllRows').prop('checked', allChecked);
    }

    function renderPreviewPagination(pagination) {
        if (!pagination || pagination.total === 0) {
            $('#previewPaginationWrap').attr('style', 'display: none !important;');
            $('#previewPaginationLinks').html('');
            return;
        }

        $('#previewPaginationWrap').removeAttr('style');
        $('#previewPaginationInfo').text(`Showing ${pagination.from} to ${pagination.to} of ${pagination.total} entries`);

        let current = pagination.current_page;
        let last = pagination.last_page;
        let html = '';

        html += `<li class="page-item ${current <= 1 ? 'disabled' : ''}">
            <a class="page-link preview-page-link" href="#" data-page="${current - 1}">Prev</a>
        </li>`;

        let startPage = Math.max(1, current - 2);
        let endPage = Math.min(last, current + 2);

        if (startPage > 1) {
            html += `<li class="page-item"><a class="page-link preview-page-link" href="#" data-page="1">1</a></li>`;
            if (startPage > 2) {
                html += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
            }
        }

        for (let p = startPage; p <= endPage; p++) {
            html += `<li class="page-item ${p === current ? 'active' : ''}">
                <a class="page-link preview-page-link" href="#" data-page="${p}">${p}</a>
            </li>`;
        }

        if (endPage < last) {
            if (endPage < last - 1) {
                html += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
            }
            html += `<li class="page-item"><a class="page-link preview-page-link" href="#" data-page="${last}">${last}</a></li>`;
        }

        html += `<li class="page-item ${current >= last ? 'disabled' : ''}">
            <a class="page-link preview-page-link" href="#" data-page="${current + 1}">Next</a>
        </li>`;

        $('#previewPaginationLinks').html(html);
    }

    function renderPreviewTable(items, pagination) {
        let html = '';
        if (!items.length) {
            html = '<tr><td colspan="12" class="text-center text-muted py-4">No movable Finished Goods stock found in the selected locations.</td></tr>';
        } else {
            items.forEach(function(item) {
                let state = selectionMap[item.row_key] || {
                    checked: true,
                    move_qty: item.available_qty,
                    available_qty: item.available_qty,
                    store_location_id: item.store_location_id
                };
                let isChecked = state.checked ? 'checked' : '';
                html += `<tr class="preview-data-row">
                    <td class="text-center">
                        <input type="checkbox" class="form-check-input preview-row-check" value="${item.row_key}" data-avail="${item.available_qty}" data-loc="${item.store_location_id}" ${isChecked}>
                    </td>
                    <td class="fw-semibold">${item.store_location}</td>
                    <td>${item.warehouse_name}</td>
                    <td><span class="badge bg-light text-dark border">${item.source_store_name}</span></td>
                    <td>${item.brand_name}</td>
                    <td>${item.style_name}</td>
                    <td>${item.art_no}</td>
                    <td class="text-center fw-bold">${item.size}</td>
                    <td class="text-center">${item.sleeve_type}</td>
                    <td><code>${item.sku}</code></td>
                    <td class="text-end fw-bold text-primary">${item.available_qty}</td>
                    <td class="text-end">
                        <input type="number" step="1" min="1" max="${Math.floor(item.available_qty)}" inputmode="numeric"
                            class="form-control form-control-sm text-end move-qty-input"
                            data-row-key="${item.row_key}"
                            value="${Math.floor(state.move_qty)}">
                    </td>
                </tr>`;
            });
        }
        $('#previewTbody').html(html);
        syncCheckAllState();
        renderPreviewPagination(pagination);
        recalcSelectedSummary();
    }

    function loadPreviewPage(page, isFreshPreview) {
        let locIds = $('#storeLocationSelect').val() || [];
        if (!locIds.length) {
            Swal.fire({ icon: 'warning', title: 'Location Required', text: 'Please select at least one Store Location.' });
            return;
        }

        currentPreviewPage = page;
        let btn = $('#btnPreviewStock');
        let origHtml = btn.data('orig-html') || btn.html();
        btn.data('orig-html', origHtml);
        if (isFreshPreview) {
            btn.html('<i class="ri ri-loader-4-line ri-spin me-1"></i> Loading...').prop('disabled', true);
            $('#resultAlertBox').hide();
        } else {
            $('#previewTbody').html('<tr><td colspan="12" class="text-center text-muted py-4"><i class="ri ri-loader-4-line ri-spin me-1"></i> Loading page...</td></tr>');
        }

        $.ajax({
            url: "{{ route('stock_movements.preview') }}",
            type: 'POST',
            data: {
                _token: "{{ csrf_token() }}",
                store_location_ids: locIds,
                from_store_type_id: $('#fromStoreTypeSelect').val(),
                to_store_type_id: $('#toStoreTypeSelect').val(),
                target_location_mode: $('#targetLocationMode').val(),
                brand_id: $('#brandSelect').val(),
                warehouse_id: $('#warehouseSelect').val(),
                search: $('#previewSearchInput').val().trim(),
                page: page,
                per_page: previewPerPage,
                include_meta: isFreshPreview ? 1 : 0
            },
            success: function(resp) {
                btn.html(origHtml).prop('disabled', false);
                if (!resp.success) {
                    Swal.fire({ icon: 'error', title: 'Preview Failed', text: resp.message || 'Failed to load stock preview.' });
                    return;
                }
                if (isFreshPreview && Array.isArray(resp.all_items_meta)) {
                    selectionMap = {};
                    resp.all_items_meta.forEach(function(m) {
                        selectionMap[m.row_key] = {
                            checked: true,
                            move_qty: m.available_qty,
                            available_qty: m.available_qty,
                            store_location_id: m.store_location_id
                        };
                    });
                    totalAvailableSkus = resp.all_items_meta.length;
                }
                previewItems = resp.items || [];
                renderPreviewTable(previewItems, resp.pagination);
                if (isFreshPreview) {
                    $('#previewCard').slideDown();
                }
            },
            error: function(xhr) {
                btn.html(origHtml).prop('disabled', false);
                Swal.fire({ icon: 'error', title: 'Error', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Error loading stock preview.' });
            }
        });
    }

    $('#checkAllRows').on('change', function() {
        let checked = $(this).is(':checked');
        Object.keys(selectionMap).forEach(function(key) {
            selectionMap[key].checked = checked;
        });
        $('.preview-row-check').prop('checked', checked);
        recalcSelectedSummary();
    });

    $(document).on('change', '.preview-row-check', function() {
        let key = $(this).val();
        if (selectionMap[key]) {
            selectionMap[key].checked = $(this).is(':checked');
        }
        syncCheckAllState();
        recalcSelectedSummary();
    });

    $(document).on('wheel', '.move-qty-input', function(e) {
        e.preventDefault();
        $(this).blur();
    });

    $(document).on('keydown', '.move-qty-input', function(e) {
        if (['.', ',', 'e', 'E', '+', '-', 'ArrowUp', 'ArrowDown'].includes(e.key)) {
            e.preventDefault();
        }
    });

    $(document).on('input change', '.move-qty-input', function() {
        let raw = String($(this).val() || '');
        if (raw.includes('.')) {
            raw = raw.split('.')[0];
        }
        raw = raw.replace(/[^0-9]/g, '');

        let max = Math.floor(parseFloat($(this).attr('max')) || 0);
        let val = raw === '' ? 0 : parseInt(raw, 10);

        if (raw !== '' && val > max) {
            val = max;
            raw = String(max);
        }

        if ($(this).val() !== raw) {
            $(this).val(raw);
        }

        let key = $(this).data('row-key');
        if (selectionMap[key]) {
            selectionMap[key].move_qty = isNaN(val) ? 0 : val;
        }
        recalcSelectedSummary();
    });

    $('#previewSearchInput').on('keyup input', function() {
        clearTimeout(previewSearchTimer);
        previewSearchTimer = setTimeout(function() {
            loadPreviewPage(1, false);
        }, 300);
    });

    $(document).on('click', '.preview-page-link', function(e) {
        e.preventDefault();
        let $li = $(this).closest('.page-item');
        if ($li.hasClass('disabled') || $li.hasClass('active')) {
            return;
        }
        let targetPage = parseInt($(this).data('page'), 10);
        if (targetPage >= 1) {
            loadPreviewPage(targetPage, false);
        }
    });

    $('#btnPreviewStock').on('click', function() {
        $('#previewSearchInput').val('');
        loadPreviewPage(1, true);
    });

    $('#btnMoveStock').on('click', function() {
        let toStoreTypeId = $('#toStoreTypeSelect').val();
        let targetMode = $('#targetLocationMode').val();
        let targetLocId = $('#targetLocationSelect').val();

        if (targetMode === 'custom' && !targetLocId) {
            Swal.fire({ icon: 'warning', title: 'Target Location Required', text: 'Please select a Target Store Location.' });
            return;
        }
        if (!toStoreTypeId && targetMode === 'same') {
            Swal.fire({ icon: 'warning', title: 'Destination Required', text: 'Please select a To Store Type or choose a Custom Target Location.' });
            return;
        }

        let selectedItems = [];
        let selectedQty = 0;
        let invalidRow = false;

        Object.keys(selectionMap).forEach(function(rowKey) {
            let entry = selectionMap[rowKey];
            if (!entry.checked) {
                return;
            }
            let avail = parseFloat(entry.available_qty) || 0;
            let moveQty = parseFloat(entry.move_qty) || 0;
            if (moveQty <= 0 || moveQty > avail + 0.0001) {
                invalidRow = true;
                $(`.move-qty-input[data-row-key="${rowKey}"]`).addClass('is-invalid');
            } else {
                $(`.move-qty-input[data-row-key="${rowKey}"]`).removeClass('is-invalid');
                selectedItems.push({
                    row_key: rowKey,
                    move_qty: moveQty
                });
                selectedQty += moveQty;
            }
        });

        if (invalidRow) {
            Swal.fire({ icon: 'warning', title: 'Invalid Quantity', text: 'Please enter a valid Move Qty (> 0 and <= Available Qty) for all checked rows.' });
            return;
        }
        if (!selectedItems.length) {
            Swal.fire({ icon: 'warning', title: 'No Items Selected', text: 'Please select at least one item row to move.' });
            return;
        }

        let targetLabel = toStoreTypeId
            ? $('#toStoreTypeSelect option:selected').text().trim()
            : 'same store type';
        let confirmMsg = `Are you sure you want to move ${selectedQty.toFixed(2).replace(/\.00$/, '')} pcs (${selectedItems.length} SKUs) to ${targetLabel}?`;

        let btn = $(this);
        let origHtml = btn.html();

        Swal.fire({
            title: 'Confirm Stock Movement',
            text: confirmMsg,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#28a745',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Yes, Move Stock',
            cancelButtonText: 'Cancel'
        }).then(function(result) {
            if (!result.isConfirmed) {
                return;
            }

            btn.html('<i class="ri ri-loader-4-line ri-spin me-1"></i> Moving...').prop('disabled', true);

            $.ajax({
                url: "{{ route('stock_movements.store') }}",
                type: 'POST',
                data: {
                    _token: "{{ csrf_token() }}",
                    store_location_ids: $('#storeLocationSelect').val() || [],
                    from_store_type_id: $('#fromStoreTypeSelect').val(),
                    to_store_type_id: toStoreTypeId,
                    brand_id: $('#brandSelect').val(),
                    warehouse_id: $('#warehouseSelect').val(),
                    movement_date: $('#movementDateInput').val(),
                    target_location_mode: targetMode,
                    target_location_id: targetLocId,
                    remarks: $('#remarksInput').val(),
                    selected_items: selectedItems
                },
                success: function(resp) {
                    if (!resp.success) {
                        btn.html(origHtml).prop('disabled', false);
                        Swal.fire({ icon: 'error', title: 'Movement Failed', text: resp.message || 'Stock movement failed.' });
                        return;
                    }

                    Swal.fire({
                        icon: 'success',
                        title: 'Stock Transferred Successfully!',
                        text: resp.message,
                        timer: 1500,
                        showConfirmButton: false
                    }).then(function() {
                        window.location.href = resp.redirect_url || "{{ route('stock_movements.index') }}";
                    });
                },
                error: function(xhr) {
                    btn.html(origHtml).prop('disabled', false);
                    Swal.fire({ icon: 'error', title: 'Error', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Stock movement failed.' });
                }
            });
        });
    });
});
</script>
@endsection
