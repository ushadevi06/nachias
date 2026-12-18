@extends('layouts.common')
@section('title', 'Adjust Closing Stock - ' . env('WEBSITE_NAME'))
@section('content')
    <div class="container-xxl section-padding">
        <div class="row">
            <div class="col-lg-12">
                <div class="table-header-box d-flex justify-content-between align-items-center mb-3">
                    <h4 class="mb-0">Adjust Closing Stock (FIFO)</h4>
                    <a href="{{ route('stock_entries.adjustment_logs') }}" class="btn btn-outline-secondary">
                        <i class="menu-icon icon-base ri ri-arrow-left-line"></i> Back to Adjustment Logs
                    </a>
                </div>
            </div>

            <div class="col-lg-12" id="adjPageAlert"></div>

            <div class="col-lg-12">
                <div class="card shadow-sm">
                    <div class="card-body">
                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Store Category <span class="text-danger">*</span></label>
                                <select class="form-select select2" id="adjStoreCategoryId" data-placeholder="Select Store Category">
                                    @foreach($storeCategories as $sc)
                                        <option value="{{ $sc->id }}" {{ (int)$sc->id === 1 ? 'selected' : '' }}>{{ $sc->category_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Brand <span class="text-danger">*</span></label>
                                <select class="form-select select2" id="adjBrandId" data-placeholder="Select Brand">
                                    <option value="">Select Brand</option>
                                    @foreach($brands as $b)
                                        <option value="{{ $b->id }}">{{ $b->brand_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3" id="adjStyleCol">
                                <label class="form-label fw-semibold">Style <span class="text-danger">*</span></label>
                                <select class="form-select select2" id="adjStyleId" data-placeholder="Select Style">
                                    <option value="">Select Style</option>
                                    @foreach($styles as $st)
                                        <option value="{{ $st->id }}">{{ $st->style_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 d-flex align-items-end gap-2">
                                <button type="button" class="btn btn-primary flex-fill" id="btnFetchClosingSummary">
                                    <i class="ri ri-search-line me-1"></i> Check
                                </button>
                                <button type="button" class="btn btn-secondary flex-fill" id="btnResetAdjustClosing">
                                    <i class="ri ri-refresh-line me-1"></i> Reset
                                </button>
                            </div>
                        </div>

                        <div id="adjFeedback" class="mb-3"></div>

                        <div id="adjSummarySection" style="display: none;">
                            <hr class="my-3">

                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <div class="d-flex align-items-center gap-3">
                                    <span class="fw-semibold text-dark" id="adjRowCountLabel">0 Art Nos</span>
                                </div>
                                <div style="min-width: 220px;">
                                    <input type="text" class="form-control form-control-sm" id="adjTableSearch" placeholder="Filter loaded Art No...">
                                </div>
                            </div>

                            <div class="table-responsive mb-4">
                                <table id="adjBulkTable" class="table table-bordered table-hover align-middle mb-0 w-100" style="width: 100%;">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 50px;">#</th>
                                            <th>Art No</th>
                                            <th style="width: 120px;">Width</th>
                                            <th class="text-end" style="width: 180px;">Current System Closing</th>
                                            <th style="width: 210px;">Target Physical Closing <span class="text-danger">*</span></th>
                                            <th class="text-end" style="width: 170px;">Adjustment Difference</th>
                                            <th class="text-center" style="width: 90px;">Lots</th>
                                        </tr>
                                    </thead>
                                    <tbody id="adjBulkTableBody"></tbody>
                                </table>
                            </div>

                            <div class="p-3 rounded bg-light border">
                                <div class="row g-3 align-items-start">
                                    <div class="col-md-5">
                                        <label class="form-label fw-semibold">Reason <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="adjReason" value="Physical Stock Audit">
                                        <div class="invalid-feedback"></div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Approved By <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control bg-light" id="adjApprovedBy" value="{{ auth()->user()->name ?? 'Admin' }}" readonly>
                                        <div class="invalid-feedback"></div>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label d-none d-md-block">&nbsp;</label>
                                        <button type="button" class="btn btn-success w-100" id="btnSubmitAdjustClosing" disabled>
                                            <i class="ri ri-check-line me-1"></i> Save Adjustments (0)
                                        </button>
                                    </div>
                                </div>
                                <div class="small text-muted mt-2">
                                    <i class="ri ri-information-line me-1"></i> Leave Target Physical Closing blank for Art Nos that do not need adjustment.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- FIFO Lots Modal -->
    <div class="modal fade" id="adjLotsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="adjLotsModalTitle">FIFO Lots</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Stock Entry</th>
                                    <th>Date</th>
                                    <th class="text-end">Inward</th>
                                    <th class="text-end">Outward</th>
                                    <th class="text-end">Balance</th>
                                </tr>
                            </thead>
                            <tbody id="adjLotsModalBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <style>
        #adjBulkTable_wrapper .dataTables_processing {
            top: 62%;
            z-index: 10;
        }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const brandsByCategory = @json($brandsByCategory ?? []);
            let adjDataTable = null;
            let pendingTargets = {};
            let currentPageRowsByKey = {};
            let searchTimer = null;
            let isExplicitCheck = false;

            function getSelectedCategoryId() {
                return parseInt($('#adjStoreCategoryId').val() || '1', 10);
            }

            function isFabricCategory() {
                return getSelectedCategoryId() === 1;
            }

            function destroyAdjDataTable() {
                if ($.fn.DataTable && $.fn.DataTable.isDataTable('#adjBulkTable')) {
                    $('#adjBulkTable').DataTable().destroy();
                }
                adjDataTable = null;
            }

            function renderTableHeader(isFabric) {
                const headerHtml = isFabric
                    ? `<tr>
                            <th style="width: 50px;">#</th>
                            <th>Art No</th>
                            <th style="width: 120px;">Width</th>
                            <th class="text-end" style="width: 180px;">Current System Closing</th>
                            <th style="width: 210px;">Target Physical Closing <span class="text-danger">*</span></th>
                            <th class="text-end" style="width: 170px;">Adjustment Difference</th>
                            <th class="text-center" style="width: 90px;">Lots</th>
                        </tr>`
                    : `<tr>
                            <th style="width: 50px;">#</th>
                            <th>Material Name</th>
                            <th class="text-end" style="width: 180px;">Current System Closing</th>
                            <th style="width: 210px;">Target Physical Closing <span class="text-danger">*</span></th>
                            <th class="text-end" style="width: 170px;">Adjustment Difference</th>
                            <th class="text-center" style="width: 90px;">Lots</th>
                        </tr>`;
                $('#adjBulkTable thead').html(headerHtml);
            }

            function populateBrandsForCategory(catId) {
                const list = brandsByCategory[catId] || [];
                const $brand = $('#adjBrandId');
                $brand.empty().append('<option value="">Select Brand</option>');
                list.forEach(function(b) {
                    $brand.append(`<option value="${b.id}">${escapeHtml(b.brand_name)}</option>`);
                });
                $brand.val('').trigger('change');
            }

            if ($.fn.select2) {
                $('#adjStoreCategoryId').select2({
                    width: '100%',
                    allowClear: false,
                    placeholder: 'Select Store Category'
                });
                $('#adjBrandId, #adjStyleId').each(function() {
                    $(this).select2({
                        width: '100%',
                        allowClear: true,
                        placeholder: $(this).data('placeholder') || 'Select'
                    });
                });
            }

            $('#adjStoreCategoryId').on('change', function() {
                const catId = getSelectedCategoryId();
                const isFabric = catId === 1;

                if (isFabric) {
                    $('#adjStyleCol').show();
                    $('#adjTableSearch').attr('placeholder', 'Filter loaded Art No...');
                } else {
                    $('#adjStyleCol').hide();
                    $('#adjStyleId').val('').trigger('change');
                    $('#adjTableSearch').attr('placeholder', 'Filter loaded Material...');
                }

                populateBrandsForCategory(catId);
                $('#adjFeedback').empty();
                clearAdjustFieldErrors();
                pendingTargets = {};
                currentPageRowsByKey = {};
                isExplicitCheck = false;
                updateSubmitButtonState();
                destroyAdjDataTable();
                $('#adjBulkTableBody').empty();
                $('#adjSummarySection').hide();
            });

            function clearAdjustFieldErrors() {
                $('#adjReason, #adjApprovedBy')
                    .removeClass('is-invalid')
                    .siblings('.invalid-feedback')
                    .text('');
            }

            $('#adjReason, #adjApprovedBy').on('input change', function() {
                $(this).removeClass('is-invalid').siblings('.invalid-feedback').text('');
            });

            function escapeHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function getRowKey(row) {
                return row.row_key || ((row.art_no ?? '') + '::' + (row.fabric_width_id ?? ''));
            }

            function getPendingAdjustmentsCount() {
                let count = 0;
                Object.keys(pendingTargets).forEach(function(key) {
                    const entry = pendingTargets[key];
                    if (entry && entry.target_input !== '' && entry.target_input !== null && !isNaN(parseFloat(entry.target_input))) {
                        const target = parseFloat(entry.target_input);
                        if (target >= 0 && Math.abs(target - parseFloat(entry.current_closing || 0)) >= 0.005) {
                            count++;
                        }
                    }
                });
                return count;
            }

            function updateSubmitButtonState() {
                const count = getPendingAdjustmentsCount();
                const $btn = $('#btnSubmitAdjustClosing');
                $btn.prop('disabled', count === 0);
                $btn.html(`<i class="ri ri-check-line me-1"></i> Save Adjustments (${count})`);
            }

            function formatDiff(currentClosing, targetVal) {
                if (targetVal === '' || targetVal === null || isNaN(parseFloat(targetVal))) {
                    return { text: '0.00', cls: 'text-muted' };
                }
                const diff = parseFloat(targetVal) - parseFloat(currentClosing || 0);
                if (Math.abs(diff) < 0.005) {
                    return { text: '0.00', cls: 'text-muted' };
                }
                return {
                    text: (diff > 0 ? '+' : '') + diff.toFixed(2),
                    cls: diff > 0 ? 'text-success fw-bold' : 'text-danger fw-bold'
                };
            }

            function initAdjDataTable() {
                if (adjDataTable) {
                    adjDataTable.ajax.reload();
                    return;
                }

                const $checkBtn = $('#btnFetchClosingSummary');
                const isFabric = isFabricCategory();
                renderTableHeader(isFabric);
                $('#adjBulkTableBody').empty();

                const columns = [
                    {
                        data: 'DT_RowIndex',
                        name: 'DT_RowIndex',
                        width: '50px',
                        searchable: false
                    }
                ];

                if (isFabric) {
                    columns.push(
                        {
                            data: 'art_no',
                            name: 'art_no',
                            className: 'fw-semibold',
                            render: function(data) {
                                return escapeHtml(data);
                            }
                        },
                        {
                            data: 'width',
                            name: 'width',
                            width: '120px',
                            render: function(data) {
                                return escapeHtml(data);
                            }
                        }
                    );
                } else {
                    columns.push({
                        data: 'material_name',
                        name: 'material_name',
                        className: 'fw-semibold',
                        render: function(data, type, row) {
                            const code = row.material_code ? `<div class="small text-muted">${escapeHtml(row.material_code)}</div>` : '';
                            return `${escapeHtml(data)}${code}`;
                        }
                    });
                }

                columns.push(
                    {
                        data: 'current_closing',
                        name: 'current_closing',
                        width: '180px',
                        className: 'text-end fw-semibold',
                        render: function(data) {
                            return parseFloat(data || 0).toFixed(2);
                        }
                    },
                    {
                        data: null,
                        width: '210px',
                        orderable: false,
                        searchable: false,
                        render: function(data, type, row) {
                            const key = getRowKey(row);
                            const targetVal = pendingTargets[key] ? pendingTargets[key].target_input : '';
                            return `<input type="number" step="0.01" min="0"
                                class="form-control form-control-sm text-end adj-row-target"
                                data-row-key="${escapeHtml(key)}"
                                value="${escapeHtml(targetVal)}"
                                placeholder="Leave blank to skip">`;
                        }
                    },
                    {
                        data: null,
                        width: '170px',
                        orderable: false,
                        searchable: false,
                        className: 'text-end adj-row-diff',
                        render: function(data, type, row) {
                            const key = getRowKey(row);
                            const targetVal = pendingTargets[key] ? pendingTargets[key].target_input : '';
                            const diff = formatDiff(row.current_closing, targetVal);
                            return `<span class="${diff.cls}">${diff.text}</span>`;
                        }
                    },
                    {
                        data: null,
                        width: '90px',
                        orderable: false,
                        searchable: false,
                        className: 'text-center',
                        render: function(data, type, row) {
                            const key = getRowKey(row);
                            return row.total_lots > 0
                                ? `<button type="button" class="btn btn-sm btn-outline-info btn-view-lots" data-row-key="${escapeHtml(key)}">${row.total_lots} Lot(s)</button>`
                                : `<span class="text-muted small">0</span>`;
                        }
                    }
                );

                adjDataTable = $('#adjBulkTable').DataTable({
                    processing: true,
                    serverSide: true,
                    paging: true,
                    pageLength: 10,
                    lengthMenu: [10, 25, 50, 100],
                    lengthChange: true,
                    searching: true,
                    ordering: true,
                    order: [],
                    info: true,
                    autoWidth: false,
                    dom: 'lrtip',
                    ajax: {
                        url: "{{ route('stock_entries.fabric_bulk_closing_summary') }}",
                        type: 'GET',
                        data: function(d) {
                            d.store_category_id = getSelectedCategoryId();
                            d.brand_id = $('#adjBrandId').val();
                            d.style_id = isFabricCategory() ? $('#adjStyleId').val() : '';
                            d.fresh = isExplicitCheck ? 1 : 0;
                        },
                        beforeSend: function() {
                            if (isExplicitCheck) {
                                $checkBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Checking...');
                            }
                        },
                        dataSrc: function(json) {
                            if (isExplicitCheck) {
                                $checkBtn.prop('disabled', false).html('<i class="ri ri-search-line me-1"></i> Check');
                                isExplicitCheck = false;
                            }

                            const totalAll = parseInt(json.total_all ?? 0, 10);
                            if (totalAll === 0) {
                                $('#adjSummarySection').hide();
                                $('#adjFeedback').html('<div class="alert alert-info py-2 mb-0">No stock items found for the selected filters.</div>');
                                return [];
                            }

                            const shownCount = parseInt(json.recordsFiltered ?? 0, 10);
                            const unitLabel = isFabricCategory() ? 'Art No(s)' : 'Material(s)';
                            $('#adjRowCountLabel').text(`${shownCount} ${unitLabel} shown (${totalAll} total)`);
                            $('#adjSummarySection').show();
                            setTimeout(function() {
                                if (adjDataTable) {
                                    adjDataTable.columns.adjust();
                                }
                            }, 0);

                            currentPageRowsByKey = {};
                            const rows = json.data || [];
                            rows.forEach(function(r) {
                                currentPageRowsByKey[getRowKey(r)] = r;
                            });
                            return rows;
                        },
                        error: function(xhr) {
                            if (isExplicitCheck) {
                                $checkBtn.prop('disabled', false).html('<i class="ri ri-search-line me-1"></i> Check');
                                isExplicitCheck = false;
                            }
                            const msg = xhr.responseJSON?.message || 'Failed to fetch closing summary.';
                            $('#adjFeedback').html(`<div class="alert alert-danger py-2 mb-0">${escapeHtml(msg)}</div>`);
                            $('#adjSummarySection').hide();
                        }
                    },
                    columns: columns,
                    language: {
                        processing: 'Loading items...',
                        emptyTable: 'No matching items to display.',
                        zeroRecords: 'No matching items to display.',
                        info: 'Showing _START_ to _END_ of _TOTAL_ entries',
                        infoEmpty: 'Showing 0 to 0 of 0 entries'
                    }
                });
            }

            $(document).on('input', '.adj-row-target', function() {
                const key = String($(this).data('row-key') ?? '');
                const row = currentPageRowsByKey[key];
                if (!row) return;

                const rawVal = $(this).val();
                if (rawVal === '') {
                    delete pendingTargets[key];
                } else {
                    pendingTargets[key] = {
                        art_no: row.art_no,
                        raw_material_id: row.raw_material_id || null,
                        material_name: row.material_name || null,
                        fabric_width_id: row.fabric_width_id,
                        width: row.width,
                        current_closing: parseFloat(row.current_closing || 0),
                        target_input: rawVal
                    };
                }

                const diff = formatDiff(row.current_closing, rawVal);
                $(this).closest('tr').find('.adj-row-diff')
                    .html(`<span class="${diff.cls}">${diff.text}</span>`);

                updateSubmitButtonState();
            });

            $(document).on('click', '.btn-view-lots', function() {
                const key = String($(this).data('row-key') ?? '');
                const row = currentPageRowsByKey[key];
                if (!row) return;

                const lotTitle = isFabricCategory()
                    ? `FIFO Lots — ${row.art_no} (Width: ${row.width})`
                    : `FIFO Lots — ${row.material_name || row.art_no}`;
                $('#adjLotsModalTitle').text(lotTitle);
                const $body = $('#adjLotsModalBody').empty();

                if (row.lots && row.lots.length > 0) {
                    row.lots.forEach(function(l) {
                        $body.append(`
                            <tr>
                                <td>${escapeHtml(l.stock_entry_no)}</td>
                                <td>${escapeHtml(l.stock_date)}</td>
                                <td class="text-end">${parseFloat(l.qty_in).toFixed(2)}</td>
                                <td class="text-end">${parseFloat(l.qty_out).toFixed(2)}</td>
                                <td class="text-end fw-bold">${parseFloat(l.balance).toFixed(2)}</td>
                            </tr>
                        `);
                    });
                } else {
                    $body.append('<tr><td colspan="5" class="text-center text-muted">No positive-balance lots found.</td></tr>');
                }

                const modalEl = document.getElementById('adjLotsModal');
                if (window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                } else {
                    $('#adjLotsModal').modal('show');
                }
            });

            $('#adjTableSearch').on('input', function() {
                if (!adjDataTable) return;
                const val = $(this).val();
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function() {
                    adjDataTable.search(val).draw();
                }, 250);
            });

            $('#btnFetchClosingSummary').on('click', function() {
                const brandId = $('#adjBrandId').val();
                const styleId = $('#adjStyleId').val();
                const isFabric = isFabricCategory();

                $('#adjFeedback').empty();
                clearAdjustFieldErrors();

                if (!brandId || (isFabric && !styleId)) {
                    const msg = isFabric
                        ? 'Please select both Brand and Style before checking.'
                        : 'Please select a Brand before checking.';
                    $('#adjFeedback').html(`<div class="alert alert-warning py-2 mb-0">${msg}</div>`);
                    return;
                }

                pendingTargets = {};
                currentPageRowsByKey = {};
                isExplicitCheck = true;
                $('#adjTableSearch').val('');
                updateSubmitButtonState();

                if (adjDataTable) {
                    adjDataTable.search('');
                }
                initAdjDataTable();
            });

            $('#btnResetAdjustClosing').on('click', function() {
                $('#adjBrandId').val('').trigger('change');
                $('#adjStyleId').val('').trigger('change');
                $('#adjFeedback').empty();
                $('#adjPageAlert').empty();
                clearAdjustFieldErrors();

                pendingTargets = {};
                currentPageRowsByKey = {};
                isExplicitCheck = false;
                $('#adjTableSearch').val('');
                $('#adjReason').val('Physical Stock Audit');
                updateSubmitButtonState();

                destroyAdjDataTable();
                $('#adjBulkTableBody').empty();
                $('#adjSummarySection').hide();
            });

            $('#btnSubmitAdjustClosing').on('click', function() {
                const $btn = $(this);
                const reason = ($('#adjReason').val() || '').trim();
                const approvedBy = ($('#adjApprovedBy').val() || '').trim();

                clearAdjustFieldErrors();
                $('#adjFeedback').empty();

                const itemsToAdjust = [];
                Object.keys(pendingTargets).forEach(function(key) {
                    const row = pendingTargets[key];
                    if (row && row.target_input !== '' && row.target_input !== null && !isNaN(parseFloat(row.target_input))) {
                        const target = parseFloat(row.target_input);
                        if (target >= 0 && Math.abs(target - parseFloat(row.current_closing || 0)) >= 0.005) {
                            itemsToAdjust.push({
                                art_no: row.art_no,
                                raw_material_id: row.raw_material_id || null,
                                material_name: row.material_name || null,
                                fabric_width_id: row.fabric_width_id,
                                width: row.width,
                                target_closing: target.toFixed(2)
                            });
                        }
                    }
                });

                if (itemsToAdjust.length === 0) {
                    $('#adjFeedback').html('<div class="alert alert-warning py-2 mb-0">Please enter a Target Physical Closing different from Current System Closing for at least one item.</div>');
                    return;
                }

                let isRedirecting = false;
                $btn.prop('disabled', true).text('Saving...');

                $.post("{{ route('stock_entries.fabric_adjust_closing_bulk') }}", {
                    _token: "{{ csrf_token() }}",
                    store_category_id: getSelectedCategoryId(),
                    brand_id: $('#adjBrandId').val(),
                    style_id: isFabricCategory() ? $('#adjStyleId').val() : '',
                    reason: reason,
                    approved_by: approvedBy,
                    items: itemsToAdjust
                }).done(function(res) {
                    isRedirecting = true;
                    $btn.prop('disabled', true).text('Redirecting...');
                    window.location.replace(res.redirect_url || "{{ route('stock_entries.adjustment_logs') }}");
                }).fail(function(xhr) {
                    const errors = xhr.responseJSON?.errors;
                    if (xhr.status === 422 && errors) {
                        const fieldMap = {
                            reason: '#adjReason',
                            approved_by: '#adjApprovedBy'
                        };
                        let shownOnField = false;
                        $.each(errors, function(field, messages) {
                            const selector = fieldMap[field];
                            const errMsg = Array.isArray(messages) ? messages[0] : messages;
                            if (selector && $(selector).length) {
                                $(selector).addClass('is-invalid').siblings('.invalid-feedback').text(errMsg);
                                shownOnField = true;
                            }
                        });
                        if (!shownOnField) {
                            const msg = xhr.responseJSON?.message || 'Validation failed.';
                            $('#adjFeedback').html(`<div class="alert alert-danger py-2 mb-0">${escapeHtml(msg)}</div>`);
                        }
                    } else {
                        const msg = xhr.responseJSON?.message || 'Adjustment failed.';
                        $('#adjFeedback').html(`<div class="alert alert-danger py-2 mb-0">${escapeHtml(msg)}</div>`);
                    }
                }).always(function() {
                    if (!isRedirecting) {
                        updateSubmitButtonState();
                    }
                });
            });
        });
    </script>
@endsection
