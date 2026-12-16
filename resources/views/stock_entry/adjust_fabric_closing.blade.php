@extends('layouts.common')
@section('title', 'Adjust Fabric Closing Stock - ' . env('WEBSITE_NAME'))
@section('content')
    <div class="container-xxl section-padding">
        <div class="row">
            <div class="col-lg-12">
                <div class="table-header-box d-flex justify-content-between align-items-center mb-3">
                    <h4 class="mb-0">Adjust Fabric Closing Stock (FIFO)</h4>
                    <a href="{{ url('stock_entries') }}" class="btn btn-outline-secondary">
                        <i class="menu-icon icon-base ri ri-arrow-left-line"></i> Back to Stock Entry
                    </a>
                </div>
            </div>

            <div class="col-lg-12" id="adjPageAlert"></div>

            <div class="col-lg-12">
                <div class="card shadow-sm">
                    <div class="card-body">
                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Brand</label>
                                <select class="form-select" id="adjBrandId">
                                    <option value="">All Brands</option>
                                    @foreach($brands as $b)
                                        <option value="{{ $b->id }}">{{ $b->brand_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Style</label>
                                <select class="form-select" id="adjStyleId">
                                    <option value="">All Styles</option>
                                    @foreach($styles as $st)
                                        <option value="{{ $st->id }}">{{ $st->style_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fw-semibold">Width</label>
                                <select class="form-select" id="adjFabricWidthId">
                                    <option value="">All Widths</option>
                                    @foreach($widths as $w)
                                        <option value="{{ $w->id }}">{{ $w->width }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fw-semibold">Art No <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="adjArtNo" autocomplete="off" placeholder="e.g. DHRUV - 03">
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button type="button" class="btn btn-primary w-100" id="btnFetchClosingSummary">
                                    <i class="ri ri-search-line me-1"></i> Check
                                </button>
                            </div>
                        </div>

                        <div id="adjFeedback" class="mb-3"></div>

                        <div id="adjSummarySection" style="display: none;">
                            <hr class="my-3">
                            <div class="row g-3 mb-4">
                                <div class="col-md-4">
                                    <div class="p-3 rounded bg-light border text-center">
                                        <div class="small text-muted">Current System Closing</div>
                                        <div class="fs-4 fw-bold text-dark" id="adjCurrentClosingText">0.00</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold mb-1">Target Physical Closing <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" min="0" class="form-control form-control-lg" id="adjTargetClosing" placeholder="e.g. 288.30">
                                </div>
                                <div class="col-md-4">
                                    <div class="p-3 rounded bg-light border text-center">
                                        <div class="small text-muted">Adjustment Difference</div>
                                        <div class="fs-4 fw-bold" id="adjDiffText">0.00</div>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-4">
                                <div class="small fw-semibold text-muted mb-2">FIFO Lots to be Adjusted (Oldest First)</div>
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
                                        <tbody id="adjLotsTableBody"></tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="row g-3 align-items-end">
                                <div class="col-md-5">
                                    <label class="form-label fw-semibold">Reason <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="adjReason" value="Physical Stock Audit">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Approved By <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="adjApprovedBy" value="{{ auth()->user()->name ?? 'Admin' }}">
                                </div>
                                <div class="col-md-3">
                                    <button type="button" class="btn btn-success w-100" id="btnSubmitAdjustClosing" disabled>
                                        <i class="ri ri-check-line me-1"></i> Save Adjustment
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            let adjCurrentClosing = 0;
            const adjArtNos = @json($artNos->values());

            if ($.fn.autocomplete) {
                $('#adjArtNo').autocomplete({
                    source: function(request, response) {
                        const term = (request.term || '').toLowerCase();
                        const matches = $.grep(adjArtNos, function(item) {
                            return String(item).toLowerCase().indexOf(term) !== -1;
                        });
                        response(matches.slice(0, 30));
                    },
                    minLength: 1,
                    select: function(event, ui) {
                        $('#adjArtNo').val(ui.item.value);
                        $('#btnFetchClosingSummary').trigger('click');
                        return false;
                    }
                });
            }

            function resetAdjustClosingForm() {
                $('#adjBrandId').val('');
                $('#adjStyleId').val('');
                $('#adjFabricWidthId').val('');
                $('#adjArtNo').val('');
                $('#adjTargetClosing').val('');
                $('#adjReason').val('Physical Stock Audit');
                $('#adjCurrentClosingText').text('0.00');
                $('#adjDiffText').text('0.00').removeClass('text-danger text-success');
                $('#adjLotsTableBody').empty();
                $('#adjSummarySection').hide();
                $('#adjFeedback').empty();
                $('#btnSubmitAdjustClosing').prop('disabled', true);
            }

            $('#btnFetchClosingSummary').on('click', function() {
                const artNo = ($('#adjArtNo').val() || '').trim();
                if (!artNo) {
                    $('#adjFeedback').html('<div class="alert alert-warning py-2 mb-0">Please enter an Art No.</div>');
                    return;
                }
                $('#adjFeedback').empty();

                $.get("{{ route('stock_entries.fabric_closing_summary') }}", {
                    brand_id: $('#adjBrandId').val(),
                    style_id: $('#adjStyleId').val(),
                    fabric_width_id: $('#adjFabricWidthId').val(),
                    art_no: artNo
                }).done(function(res) {
                    const d = res.data || {};
                    adjCurrentClosing = parseFloat(d.current_closing || 0);
                    $('#adjCurrentClosingText').text(adjCurrentClosing.toFixed(2));
                    $('#adjDiffText').text('0.00').removeClass('text-danger text-success');

                    const $tbody = $('#adjLotsTableBody').empty();
                    if (d.lots && d.lots.length > 0) {
                        d.lots.forEach(l => {
                            $tbody.append(`<tr>
                                <td>${l.stock_entry_no}</td>
                                <td>${l.stock_date}</td>
                                <td class="text-end">${parseFloat(l.qty_in).toFixed(2)}</td>
                                <td class="text-end">${parseFloat(l.qty_out).toFixed(2)}</td>
                                <td class="text-end fw-bold">${parseFloat(l.balance).toFixed(2)}</td>
                            </tr>`);
                        });
                    } else {
                        $tbody.append('<tr><td colspan="5" class="text-center text-muted">No positive-balance lots found (excess will create a new adjustment entry).</td></tr>');
                    }
                    $('#adjSummarySection').show();
                    $('#btnSubmitAdjustClosing').prop('disabled', false);
                }).fail(function(xhr) {
                    const msg = xhr.responseJSON?.message || 'Failed to fetch closing summary.';
                    $('#adjFeedback').html(`<div class="alert alert-danger py-2 mb-0">${msg}</div>`);
                });
            });

            $('#adjTargetClosing').on('input', function() {
                const val = parseFloat($(this).val());
                if (isNaN(val)) {
                    $('#adjDiffText').text('0.00').removeClass('text-danger text-success');
                    return;
                }
                const diff = val - adjCurrentClosing;
                const sign = diff > 0 ? '+' : '';
                $('#adjDiffText')
                    .text(sign + diff.toFixed(2))
                    .toggleClass('text-danger', diff < 0)
                    .toggleClass('text-success', diff > 0);
            });

            $('#btnSubmitAdjustClosing').on('click', function() {
                const $btn = $(this);
                const target = $('#adjTargetClosing').val();
                const reason = $('#adjReason').val().trim();
                const approvedBy = $('#adjApprovedBy').val().trim();

                if (target === '' || !reason || !approvedBy) {
                    $('#adjFeedback').html('<div class="alert alert-warning py-2 mb-0">Please fill Target Closing, Reason, and Approved By.</div>');
                    return;
                }

                $btn.prop('disabled', true).text('Saving...');
                $.post("{{ route('stock_entries.fabric_adjust_closing') }}", {
                    _token: "{{ csrf_token() }}",
                    brand_id: $('#adjBrandId').val(),
                    style_id: $('#adjStyleId').val(),
                    fabric_width_id: $('#adjFabricWidthId').val(),
                    art_no: ($('#adjArtNo').val() || '').trim(),
                    target_closing: target,
                    reason: reason,
                    approved_by: approvedBy
                }).done(function(res) {
                    resetAdjustClosingForm();
                    $('#adjPageAlert').html(`
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="ri ri-checkbox-circle-line me-1"></i> ${res.message}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    `);
                }).fail(function(xhr) {
                    const msg = xhr.responseJSON?.message || 'Adjustment failed.';
                    $('#adjFeedback').html(`<div class="alert alert-danger py-2 mb-0">${msg}</div>`);
                }).always(function() {
                    $btn.prop('disabled', false).html('<i class="ri ri-check-line me-1"></i> Save Adjustment');
                });
            });
        });
    </script>
@endsection
