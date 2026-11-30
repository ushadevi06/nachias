@extends('layouts.common')
@section('title', 'Barcode Matrix - ' . env('WEBSITE_NAME'))
@section('content')

<div class="container-xxl section-padding">
    <div class="row g-4">
        <div class="col-lg-12">
            <div class="card border-0 shadow-sm overflow-hidden mb-4">
                <div class="card-header bg-primary py-3 d-flex justify-content-between align-items-center">
                    <h4 class="mb-0 text-white"><i class="ri ri-barcode-box-line me-2"></i> Barcode Print Matrix</h4>
                    <a href="{{ route('job_card_entries.view-item', $jobCard->id) }}" class="btn btn-sm btn-light">
                        <i class="ri ri-arrow-left-line me-1"></i> Back to Job Card
                    </a>
                </div>
                <div class="card-body p-4 bg-light-subtle">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="p-3 bg-white rounded-3 border border-primary shadow-sm h-100">
                                <small class="text-muted d-block text-uppercase fw-bold mb-1" style="font-size: 10px;">Job Card No</small>
                                <span class="fw-bold text-primary fs-5">{{ $jobCard->job_card_no }}</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 bg-white rounded-3 border border-primary shadow-sm h-100">
                                <small class="text-muted d-block text-uppercase fw-bold mb-1" style="font-size: 10px;">Brand</small>
                                <span class="fw-bold text-primary fs-5">{{ $jobCard->brand->brand_name ?? '-' }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Batch Print by Size & Sleeve -->
            <div class="card border-0 shadow-sm overflow-hidden mb-4" style="background: linear-gradient(135deg, #f8f9fa 0%, #eef1f5 100%); border-left: 5px solid #696cff !important;">
                <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="mb-1 text-primary fw-bold">
                            <i class="ri ri-printer-cloud-line me-2"></i> Batch Print Barcodes by Size & Sleeve
                        </h5>
                        <p class="text-muted small mb-0">Select Size and Sleeve to continuously print labels for all matching Art Numbers in this Job Card in a single roll / stream.</p>
                    </div>
                    <span class="badge bg-label-primary px-3 py-2 fw-bold" id="batchMatchedBadge">
                        Select options below
                    </span>
                </div>
                <div class="card-body p-4 bg-white">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label fw-bold text-dark small mb-1"><i class="ri ri-t-shirt-line me-1 text-primary"></i> Select Size</label>
                            <select id="batchSizeSelect" class="form-select form-select-md border-primary shadow-none">
                                <option value="All">-- All Sizes --</option>
                                @foreach($availableSizes ?? [] as $sz)
                                    <option value="{{ $sz }}">Size: {{ $sz }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold text-dark small mb-1"><i class="ri ri-shirt-line me-1 text-primary"></i> Select Sleeve</label>
                            <select id="batchSleeveSelect" class="form-select form-select-md border-primary shadow-none">
                                <option value="All">-- All Sleeves --</option>
                                @if(!empty($hasFs))
                                    <option value="F/S" selected>FULL SLEEVE (F/S)</option>
                                @endif
                                @if(!empty($hasHs))
                                    <option value="H/S" {{ empty($hasFs) ? 'selected' : '' }}>HALF SLEEVE (H/S)</option>
                                @endif
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-bold text-dark small mb-1"><i class="ri ri-file-copy-2-line me-1 text-primary"></i> Print Quantity</label>
                            <select id="batchQtyModeSelect" class="form-select form-select-md shadow-none">
                                <option value="matrix_qty" selected>Exact Matrix Qty</option>
                                <option value="single">1 Label Per Art No</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-dark small mb-1 d-block"><i class="ri ri-printer-line me-1 text-primary"></i> Action (Click to Print Continuous Roll)</label>
                            <div class="btn-group w-100 shadow-sm" role="group">
                                <button type="button" class="btn btn-warning fw-bold batch-print-btn" data-format="square" title="Print 45x45 Square Sticker Roll (Image 2 format)">
                                    <i class="ri ri-layout-grid-line me-1"></i> 45x45 STICKER
                                </button>
                                <button type="button" class="btn btn-primary fw-bold batch-print-btn" data-format="tag" title="Print 45x85 Price Tag">
                                    <i class="ri ri-price-tag-3-line me-1"></i> TAG
                                </button>
                                <button type="button" class="btn btn-info fw-bold batch-print-btn" data-format="sticker" title="Print 50x70 Price Sticker">
                                    <i class="ri ri-sticky-note-line me-1"></i> STICKER
                                </button>
                            </div>
                        </div>
                    </div>

                    <div id="batchInfoAlert" class="mt-3 p-2 px-3 rounded-2 bg-light border border-info border-dashed d-flex align-items-center justify-content-between" style="display: none !important;">
                        <div>
                            <i class="ri ri-information-line text-info me-2 fs-5"></i>
                            <span id="batchInfoText" class="fw-semibold text-dark small"></span>
                        </div>
                        <span class="badge bg-success" id="batchTotalLabelsBadge"></span>
                    </div>
                </div>
            </div>

            @foreach($fabrics as $fabric)
            @php 
                $issueItem = $fabric['issueItem'];
                $records = $fabric['records'];
            @endphp
            <div class="card border-0 shadow-sm overflow-hidden mb-4 {{ $fabric['is_current'] ? 'border-start border-4 border-success' : '' }}" id="fabric-{{ $issueItem->id }}">
                <div class="card-header bg-white border-bottom py-3">
                    <div class="row align-items-center">
                        <div class="col-md-6">
                            <h5 class="mb-0 text-dark">
                                <i class="ri ri-scissors-cut-line me-2 text-primary"></i>
                                {{ $issueItem->rawMaterial->name ?? 'Fabric/Accessory' }}
                                @if($fabric['is_current'])
                                    <span class="badge bg-success ms-2" style="font-size: 10px;">SELECTED</span>
                                @endif
                            </h5>
                        </div>
                        <div class="col-md-6 text-md-end">
                            @php
                                $matArt = (!empty($issueItem->fabricDetail?->fg_art_no) && !in_array(strtolower(trim($issueItem->fabricDetail->fg_art_no)), ['null', 'undefined', 'nan', ''])) 
                                    ? $issueItem->fabricDetail->fg_art_no 
                                    : ((!empty($issueItem->fabricDetail?->art_no) && !in_array(strtolower(trim($issueItem->fabricDetail->art_no)), ['null', 'undefined', 'nan', ''])) 
                                        ? $issueItem->fabricDetail->art_no 
                                        : ($issueItem->stockEntryItem?->art_no ?? ($issueItem->rawMaterial?->code ?? '-')));
                            @endphp
                            <span class="badge bg-light text-dark border px-3 py-2 me-2 fw-bold" style="font-size: 15px !important; color: #000000 !important;">ART: {{ $matArt }}</span>
                        </div>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th class="ps-4" style="width: 25%;">Size</th>
                                    <th style="width: 25%;">Sleeve Type</th>
                                    <th class="text-center" style="width: 25%;">Recorded Qty</th>
                                    <th class="text-end pe-4" style="width: 25%;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($records as $record)
                                @if($record['size'] != 'Bulk')
                                <tr>
                                    <td class="ps-4">
                                        <span class="badge bg-label-primary px-3 py-2" style="font-size: 14px;">SIZE: {{ $record['size'] }}</span>
                                    </td>
                                    <td>
                                        @if($record['sleeve'] == 'F/S')
                                            <span class="badge bg-label-success px-3 py-2"><i class="ri ri-shirt-line me-1"></i> FULL SLEEVE</span>
                                        @elseif($record['sleeve'] == 'H/S')
                                            <span class="badge bg-label-warning px-3 py-2"><i class="ri ri-t-shirt-2-line me-1"></i> HALF SLEEVE</span>
                                        @else
                                            <span class="badge bg-label-secondary px-3 py-2">COMMON</span>
                                        @endif
                                    </td>
                                    <td class="text-center fw-bold text-dark">{{ number_format($record['qty'], 0) }}</td>
                                    <td class="text-end pe-4">
                                        <div class="btn-group">
                                            <a href="{{ route('job_card_entries.barcode_preview', $issueItem->id) }}?size={{ urlencode($record['size']) }}&sleeve={{ urlencode($record['sleeve']) }}&format=tag" 
                                               target="_blank" 
                                               class="btn btn-primary btn-sm">
                                                <i class="ri ri-price-tag-3-line me-1"></i> Tag
                                            </a>
                                            <a href="{{ route('job_card_entries.barcode_preview', $issueItem->id) }}?size={{ urlencode($record['size']) }}&sleeve={{ urlencode($record['sleeve']) }}&format=sticker" 
                                               target="_blank" 
                                               class="btn btn-info btn-sm">
                                                <i class="ri ri-sticky-note-line me-1"></i> Sticker
                                            </a>
                                            <a href="{{ route('job_card_entries.print_label_square', $issueItem->id) }}?size={{ urlencode($record['size']) }}&sleeve={{ urlencode($record['sleeve']) }}" 
                                               target="_blank" 
                                               class="btn btn-warning btn-sm">
                                                <i class="ri ri-layout-grid-line me-1"></i> 45x45 STICKER
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @endforeach
            
            <div class="alert alert-info border-info border-dashed">
                <div class="d-flex align-items-center">
                    <i class="ri ri-information-line me-2 fs-4"></i>
                    <div>
                        <strong>Tip:</strong> Each section above represents a different fabric issued to this job card. You can print labels for all of them from this single page.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .print-action-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        transition: all 0.2s ease;
    }
    .bg-light-subtle {
        background-color: #f8f9fa !important;
    }
    .bg-label-primary {
        background-color: #e7e7ff !important;
        color: #696cff !important;
    }
    .bg-label-success {
        background-color: #e8fadf !important;
        color: #71dd37 !important;
    }
    .bg-label-warning {
        background-color: #fff2e2 !important;
        color: #ffab00 !important;
    }
    .bg-label-info {
        background-color: #d7f5fc !important;
        color: #03c3ec !important;
    }
    .bg-label-secondary {
        background-color: #ebeef1 !important;
        color: #8592a3 !important;
    }
    .sortable-ghost { opacity: 0.1; background-color: #696cff !important; border-radius: 4px; }
    .field-item { 
        cursor: move; 
        transition: all 0.2s ease; 
        border: 1px solid #e0e0e0; 
        background: #fff;
        padding: 8px 12px;
        margin-bottom: 4px;
        border-radius: 4px;
        display: flex;
        align-items: center;
        font-family: 'Courier New', Courier, monospace;
        font-weight: bold;
        font-size: 11px;
        text-transform: uppercase;
        color: #333;
    }
    .field-item { 
        cursor: move; 
        transition: all 0.2s ease; 
        border: 1px solid #e0e0e0; 
        background: #fdfdfd;
        padding: 10px 15px;
        margin-bottom: 5px;
        border-radius: 6px;
        display: flex;
        align-items: center;
        font-family: 'Courier New', Courier, monospace;
        font-weight: bold;
        font-size: 13px;
        text-transform: uppercase;
        color: #444;
        box-shadow: 0 1px 2px rgba(0,0,0,0.05);
    }
    .field-item:hover { border-color: #696cff; background-color: #f8f9ff; }
    .field-item i { color: #696cff; margin-right: 15px; font-size: 16px; }
    .field-label { width: 120px; color: #888; font-size: 11px; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const currentFabric = document.querySelector('.border-success');
    if (currentFabric) {
        currentFabric.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    const matrixSummary = @json($matrixSummary ?? []);
    const batchPrintBaseUrl = "{{ route('job_card_entries.batch_print_label', $jobCard->id) }}";

    function updateBatchSummary() {
        const sizeSelect = document.getElementById('batchSizeSelect');
        const sleeveSelect = document.getElementById('batchSleeveSelect');
        const qtyModeSelect = document.getElementById('batchQtyModeSelect');

        if (!sizeSelect || !sleeveSelect) return;

        const size = sizeSelect.value;
        const sleeve = sleeveSelect.value;
        const qtyMode = qtyModeSelect ? qtyModeSelect.value : 'matrix_qty';

        let totalArts = 0;
        let totalPieces = 0;

        for (const [sz, data] of Object.entries(matrixSummary)) {
            if (size !== 'All' && size !== sz) continue;

            if (sleeve === 'F/S' || sleeve === 'All') {
                totalArts += data.FS || 0;
                totalPieces += data.qty_fs || 0;
            }
            if (sleeve === 'H/S' || sleeve === 'All') {
                totalArts += data.HS || 0;
                totalPieces += data.qty_hs || 0;
            }
        }

        const badge = document.getElementById('batchMatchedBadge');
        const infoAlert = document.getElementById('batchInfoAlert');
        const infoText = document.getElementById('batchInfoText');
        const totalBadge = document.getElementById('batchTotalLabelsBadge');

        const totalLabelsToPrint = (qtyMode === 'single') ? totalArts : totalPieces;

        if (totalArts > 0) {
            if (badge) {
                badge.className = 'badge bg-label-success px-3 py-2 fw-bold';
                badge.innerHTML = `<i class="ri-check-line me-1"></i> ${totalArts} Art No(s) Matched`;
            }
            if (infoAlert) infoAlert.style.setProperty('display', 'flex', 'important');
            if (infoText) {
                infoText.innerHTML = `Ready to print <strong>${totalArts} Art Numbers</strong> for Size: <strong>${size}</strong>, Sleeve: <strong>${sleeve}</strong>.`;
            }
            if (totalBadge) totalBadge.innerHTML = `${totalLabelsToPrint} Continuous Labels`;
        } else {
            if (badge) {
                badge.className = 'badge bg-label-warning px-3 py-2 fw-bold';
                badge.innerHTML = `0 Matched`;
            }
            if (infoAlert) infoAlert.style.setProperty('display', 'flex', 'important');
            if (infoText) {
                infoText.innerHTML = `No matching Art Numbers found for Size: <strong>${size}</strong>, Sleeve: <strong>${sleeve}</strong>.`;
            }
            if (totalBadge) totalBadge.innerHTML = `0 Labels`;
        }
    }

    document.querySelectorAll('.batch-print-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const format = this.getAttribute('data-format') || 'square';
            const size = document.getElementById('batchSizeSelect').value;
            const sleeve = document.getElementById('batchSleeveSelect').value;
            const qtyMode = document.getElementById('batchQtyModeSelect').value;

            const url = `${batchPrintBaseUrl}?size=${encodeURIComponent(size)}&sleeve=${encodeURIComponent(sleeve)}&format=${encodeURIComponent(format)}&qty_mode=${encodeURIComponent(qtyMode)}`;
            window.open(url, '_blank');
        });
    });

    const sizeEl = document.getElementById('batchSizeSelect');
    const slvEl = document.getElementById('batchSleeveSelect');
    const qtyEl = document.getElementById('batchQtyModeSelect');

    if (sizeEl) sizeEl.addEventListener('change', updateBatchSummary);
    if (slvEl) slvEl.addEventListener('change', updateBatchSummary);
    if (qtyEl) qtyEl.addEventListener('change', updateBatchSummary);

    updateBatchSummary();
});
</script>

@endsection
