@extends('layouts.common')
@section('title', 'Adjustment Log Details - ' . env('WEBSITE_NAME'))
@section('content')
    @php
        $item = $log->stockEntryItem;
        $brandName = $item && $item->brand ? $item->brand->brand_name : '-';
        $styleName = $item && $item->style ? $item->style->style_name : '-';
        $isFabric = ((int) ($storeCategoryId ?? 1)) === 1;
    @endphp

    <div class="container-xxl section-padding">
        <div class="row">
            <div class="col-lg-12">
                <div class="table-header-box d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <h4 class="mb-0">Adjustment Log Details</h4>
                        <span class="badge bg-label-primary">{{ $baseAdjNo }}</span>
                    </div>
                    <a href="{{ route('stock_entries.adjustment_logs') }}" class="btn btn-outline-secondary">
                        <i class="menu-icon icon-base ri ri-arrow-left-line"></i> Back to Adjustment Logs
                    </a>
                </div>
            </div>

            <div class="col-lg-12">
                <div class="card shadow-sm">
                    <div class="card-body">
                        <div class="row g-3 mb-4">
                            <div class="{{ $isFabric ? 'col-md-4' : 'col-md-6' }}">
                                <label class="form-label fw-semibold">Store Category</label>
                                <input type="text" class="form-control bg-light" value="{{ $storeCategoryName ?? 'FABRIC' }}" readonly>
                            </div>
                            <div class="{{ $isFabric ? 'col-md-4' : 'col-md-6' }}">
                                <label class="form-label fw-semibold">Brand</label>
                                <input type="text" class="form-control bg-light" value="{{ $brandName }}" readonly>
                            </div>
                            @if($isFabric)
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Style</label>
                                    <input type="text" class="form-control bg-light" value="{{ $styleName }}" readonly>
                                </div>
                            @endif
                        </div>

                        <div class="table-responsive mb-4">
                            <table class="table table-bordered table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 50px;">#</th>
                                        @if($isFabric)
                                            <th>Art No</th>
                                            <th style="width: 120px;">Width</th>
                                        @else
                                            <th>Material Name</th>
                                        @endif
                                        <th class="text-end" style="width: 190px;">Current System Closing</th>
                                        <th class="text-end" style="width: 200px;">Target Physical Closing <span class="text-danger">*</span></th>
                                        <th class="text-end" style="width: 180px;">Adjustment Difference</th>
                                        <th class="text-center" style="width: 110px;">Lots</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($groupedItems as $index => $gItem)
                                        @php
                                            $isPos = $gItem['diff'] >= 0;
                                        @endphp
                                        <tr>
                                            <td>{{ $index + 1 }}</td>
                                            @if($isFabric)
                                                <td class="fw-semibold">{{ $gItem['art_no'] }}</td>
                                                <td>{{ $gItem['width'] }}</td>
                                            @else
                                                <td class="fw-semibold">
                                                    {{ $gItem['material_name'] ?? $gItem['art_no'] }}
                                                    @if(!empty($gItem['material_code']))
                                                        <div class="small text-muted">{{ $gItem['material_code'] }}</div>
                                                    @endif
                                                </td>
                                            @endif
                                            <td class="text-end fw-semibold">{{ number_format($gItem['prev_stock'], 2) }}</td>
                                            <td class="text-end fw-bold text-primary">{{ number_format($gItem['new_stock'], 2) }}</td>
                                            <td class="text-end fw-bold {{ $isPos ? 'text-success' : 'text-danger' }}">
                                                {{ $isPos ? '+' : '' }}{{ number_format($gItem['diff'], 2) }}
                                            </td>
                                            <td class="text-center">
                                                @if(count($gItem['lots']) > 0)
                                                    <button type="button" class="btn btn-sm btn-outline-info btn-view-log-lots" data-item-idx="{{ $index }}">
                                                        {{ count($gItem['lots']) }} Lot(s)
                                                    </button>
                                                @else
                                                    <span class="text-muted small">0</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="p-3 rounded bg-light border">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Reason</label>
                                    <input type="text" class="form-control bg-white" value="{{ $log->reason ?? '-' }}" readonly>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-semibold">Approved By</label>
                                    <input type="text" class="form-control bg-white" value="{{ $log->approved_by ?? '-' }}" readonly>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-semibold">Created By</label>
                                    <input type="text" class="form-control bg-white" value="{{ $log->creator->name ?? '-' }}" readonly>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label fw-semibold">Date &amp; Time</label>
                                    <input type="text" class="form-control bg-white" value="{{ $log->created_at->format('d-m-Y h:i A') }}" readonly>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Adjusted FIFO Lots Modal -->
    <div class="modal fade" id="adjLogLotsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="adjLogLotsModalTitle">Adjusted FIFO Lots</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Stock Entry</th>
                                    <th>Date</th>
                                    <th>Material</th>
                                    <th class="text-end">Inward</th>
                                    <th class="text-end">Prev. Outward</th>
                                    <th class="text-end">Prev. Balance</th>
                                    <th class="text-end">Adjusted Qty</th>
                                    <th class="text-end">New Balance</th>
                                </tr>
                            </thead>
                            <tbody id="adjLogLotsModalBody"></tbody>
                            <tfoot id="adjLogLotsModalFoot" class="table-light fw-bold"></tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const groupedItems = @json($groupedItems);

            function escapeHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            $(document).on('click', '.btn-view-log-lots', function() {
                const idx = parseInt($(this).data('item-idx'), 10);
                const gItem = groupedItems[idx];
                if (!gItem) return;

                $('#adjLogLotsModalTitle').text(`Adjusted FIFO Lots — ${gItem.art_no} (Width: ${gItem.width})`);
                const $body = $('#adjLogLotsModalBody').empty();
                const $foot = $('#adjLogLotsModalFoot').empty();

                const parseNum = (val) => {
                    const n = parseFloat(String(val ?? '0').replace(/,/g, ''));
                    return isNaN(n) ? 0 : n;
                };
                const fmtNum = (n) => n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

                let totalInward = 0;
                let totalPrevOutward = 0;
                let totalPrevBalance = 0;
                let totalAdjustedQty = 0;
                let totalNewBalance = 0;

                (gItem.lots || []).forEach(function(lot) {
                    const entryHtml = lot.stock_entry_id
                        ? `<a href="{{ url('stock_entries/view') }}/${lot.stock_entry_id}" class="fw-medium">${escapeHtml(lot.stock_entry_no)}</a>`
                        : '-';
                    const qtyClass = lot.is_positive ? 'text-success' : 'text-danger';

                    totalInward += parseNum(lot.inward);
                    totalPrevOutward += parseNum(lot.prev_outward);
                    totalPrevBalance += parseNum(lot.prev_balance);
                    totalAdjustedQty += parseNum(lot.adjusted_qty);
                    totalNewBalance += parseNum(lot.new_balance);

                    $body.append(`
                        <tr>
                            <td>${entryHtml}</td>
                            <td>${escapeHtml(lot.stock_date)}</td>
                            <td>${escapeHtml(lot.material)}</td>
                            <td class="text-end">${escapeHtml(lot.inward)}</td>
                            <td class="text-end">${escapeHtml(lot.prev_outward)}</td>
                            <td class="text-end fw-semibold">${escapeHtml(lot.prev_balance)}</td>
                            <td class="text-end fw-bold ${qtyClass}">${escapeHtml(lot.adjusted_qty)}</td>
                            <td class="text-end fw-semibold">${escapeHtml(lot.new_balance)}</td>
                        </tr>
                    `);
                });

                if ((gItem.lots || []).length > 0) {
                    const totalQtyClass = totalAdjustedQty >= 0 ? 'text-success' : 'text-danger';
                    const totalQtyPrefix = totalAdjustedQty > 0 ? '+' : '';
                    const artPrevStock = parseNum(gItem.prev_stock);
                    const artNewStock = parseNum(gItem.new_stock);
                    const untouchedBalance = artPrevStock - totalPrevBalance;

                    let footHtml = `
                        <tr>
                            <td colspan="3" class="text-end">Total (Adjusted Lots)</td>
                            <td class="text-end">${fmtNum(totalInward)}</td>
                            <td class="text-end">${fmtNum(totalPrevOutward)}</td>
                            <td class="text-end">${fmtNum(totalPrevBalance)}</td>
                            <td class="text-end ${totalQtyClass}">${totalQtyPrefix}${fmtNum(totalAdjustedQty)}</td>
                            <td class="text-end">${fmtNum(totalNewBalance)}</td>
                        </tr>
                    `;

                    if (Math.abs(untouchedBalance) >= 0.01) {
                        footHtml += `
                            <tr class="table-secondary fw-normal">
                                <td colspan="5" class="text-end">Untouched Lots Balance</td>
                                <td class="text-end">${fmtNum(untouchedBalance)}</td>
                                <td class="text-end text-muted">0.00</td>
                                <td class="text-end">${fmtNum(untouchedBalance)}</td>
                            </tr>
                            <tr class="table-primary">
                                <td colspan="5" class="text-end">Total Art No Closing</td>
                                <td class="text-end">${fmtNum(artPrevStock)}</td>
                                <td class="text-end ${totalQtyClass}">${totalQtyPrefix}${fmtNum(totalAdjustedQty)}</td>
                                <td class="text-end">${fmtNum(artNewStock)}</td>
                            </tr>
                        `;
                    }

                    $foot.html(footHtml);
                }

                const modalEl = document.getElementById('adjLogLotsModal');
                if (window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                } else {
                    $('#adjLogLotsModal').modal('show');
                }
            });
        });
    </script>
@endsection
