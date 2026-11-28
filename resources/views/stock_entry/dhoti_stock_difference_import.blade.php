@extends('layouts.common')
@section('title', 'Dhoti Stock Difference Import - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row mb-3">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="mb-1 fw-bold text-dark"><i class="ri-file-excel-2-line text-warning me-2"></i> Dhoti Stock Physical Audit Difference Import</h4>
                    <p class="text-muted mb-0 small">Import and apply physical inventory differences (+70 ADD, -322 LESS) safely into a dedicated Stock Entry.</p>
                </div>
                <div>
                    <a href="{{ url('stock_entries') }}" class="btn btn-outline-secondary btn-sm">
                        <i class="ri-arrow-left-line me-1"></i> Back to Stock Entries
                    </a>
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="ri-checkbox-circle-line me-2 fs-5 align-middle"></i>
            <strong>Success:</strong> {!! session('success') !!}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="ri-error-warning-line me-2 fs-5 align-middle"></i>
            <strong>Error:</strong> {!! session('error') !!}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <!-- Import Form Box -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="card-title mb-0 fw-semibold text-warning"><i class="ri-upload-cloud-line me-2"></i> 1. Select Dhoti Audit File & Details</h5>
        </div>
        <div class="card-body">
            <form id="importForm" action="{{ route('stock_entries.dhoti_difference_import') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">Audit Excel File (.xlsx)</label>
                        <input type="file" name="import_file" id="import_file" class="form-control" accept=".xlsx, .xls">
                        <small class="text-muted d-block mt-1">
                            @if($defaultExcelExists)
                                <span class="badge bg-light-success text-success border border-success"><i class="ri-check-line"></i> Default file detected in Downloads</span>: <code>DHOTI STOCK DIFFERENCE.xlsx</code> (If no file is chosen, default file will be used).
                            @else
                                Upload the <code>DHOTI STOCK DIFFERENCE.xlsx</code> file with 'ADD PCS' and 'LESS PCS' sheets.
                            @endif
                        </small>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Audit Stock Date</label>
                        <input type="date" name="stock_date" id="stock_date" class="form-control" value="2026-11-24">
                        <small class="text-muted">Date of physical stock audit.</small>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Remarks</label>
                        <input type="text" name="remarks" id="remarks" class="form-control" value="Dhoti Stock Physical Inventory Audit Difference (24-11-2026)">
                        <small class="text-muted">Reason for stock adjustment.</small>
                    </div>
                </div>

                <div class="d-flex gap-2 mt-4">
                    <button type="button" id="btnPreview" class="btn btn-warning px-4 text-white">
                        <i class="ri-eye-line me-1"></i> Preview & Validate File
                    </button>
                    <button type="submit" id="btnImport" class="btn btn-success px-4" onclick="return confirm('Are you sure you want to create the Stock Entry with these Dhoti differences?');">
                        <i class="ri-check-double-line me-1"></i> Confirm & Create Stock Entry
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Live Preview Container -->
    <div id="previewCard" class="card shadow-sm border-0 mb-4" style="display: none;">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0 fw-semibold text-dark"><i class="ri-table-line me-2 text-warning"></i> 2. Validation & Impact Preview</h5>
            <div class="d-flex gap-2" id="summaryBadges">
                <span class="badge bg-success-subtle text-success fs-6 border border-success" id="badgeAdd">+0 ADD</span>
                <span class="badge bg-danger-subtle text-danger fs-6 border border-danger" id="badgeLess">-0 LESS</span>
                <span class="badge bg-dark-subtle text-dark fs-6 border border-dark" id="badgeNet">Net: 0 pcs</span>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 520px; overflow-y: auto;">
                <table class="table table-hover table-striped align-middle mb-0" id="previewTable">
                    <thead class="table-light sticky-top shadow-sm">
                        <tr>
                            <th class="text-center" style="width: 50px;">#</th>
                            <th style="width: 100px;">Action</th>
                            <th>Art No (Mapped)</th>
                            <th class="text-center" style="width: 80px;">Sleeve</th>
                            <th class="text-center" style="width: 70px;">Size</th>
                            <th class="text-center" style="width: 90px;">Difference</th>
                            <th class="text-center" style="width: 100px;">Current Stock</th>
                            <th class="text-center" style="width: 110px;">Projected Stock</th>
                            <th>Master Barcode / SKU</th>
                            <th class="text-center" style="width: 110px;">Status</th>
                        </tr>
                    </thead>
                    <tbody id="previewTbody">
                        <!-- Populated by JS -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- History of Previous Difference Entries -->
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="card-title mb-0 fw-semibold text-secondary"><i class="ri-history-line me-2"></i> 3. Dhoti Stock Difference Entries History</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Stock Entry No</th>
                            <th>Date</th>
                            <th>Remarks</th>
                            <th class="text-center">Items</th>
                            <th class="text-center text-success">Total ADD (+In)</th>
                            <th class="text-center text-danger">Total LESS (-Out)</th>
                            <th class="text-center">Net Impact</th>
                            <th class="text-center" style="width: 150px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($historyEntries as $entry)
                            @php
                                $entryItems = $entry->stockEntryItems ?? collect();
                                $totalIn = $entryItems->sum('qty_in');
                                $totalOut = $entryItems->sum('qty_out');
                                $net = $totalIn - $totalOut;
                            @endphp
                            <tr>
                                <td>
                                    <span class="fw-bold text-primary">{{ $entry->stock_entry_no }}</span>
                                </td>
                                <td>{{ \Carbon\Carbon::parse($entry->stock_date)->format('d-m-Y') }}</td>
                                <td><small class="text-muted">{{ $entry->remarks }}</small></td>
                                <td class="text-center"><span class="badge bg-secondary">{{ $entryItems->count() }}</span></td>
                                <td class="text-center fw-bold text-success">+{{ number_format($totalIn, 0) }} pcs</td>
                                <td class="text-center fw-bold text-danger">-{{ number_format($totalOut, 0) }} pcs</td>
                                <td class="text-center fw-bold {{ $net >= 0 ? 'text-success' : 'text-danger' }}">
                                    {{ $net > 0 ? '+' : '' }}{{ number_format($net, 0) }} pcs
                                </td>
                                <td class="text-center">
                                    <div class="d-flex justify-content-center gap-1">
                                        <a href="{{ url('stock_entries/view/' . $entry->id . '/Finished Goods') }}" class="btn btn-sm btn-outline-info" title="View Items Details">
                                            <i class="ri-eye-line"></i> View
                                        </a>
                                        <form action="{{ route('stock_entries.dhoti_difference_delete', $entry->id) }}" method="POST" onsubmit="return confirm('Are you sure you want to REVERT and DELETE Stock Entry {{ $entry->stock_entry_no }}? All stock adjustments will be rolled back.');">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Revert Stock Adjustment">
                                                <i class="ri-delete-bin-line"></i> Revert
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    <i class="ri-information-line fs-3 d-block mb-1"></i>
                                    No Dhoti Stock Difference adjustment entries created yet. Use the form above to import.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function() {
    $('#btnPreview').on('click', function(e) {
        e.preventDefault();
        
        let formData = new FormData($('#importForm')[0]);
        let btn = $(this);
        let origHtml = btn.html();
        btn.html('<i class="ri-loader-4-line ri-spin me-1"></i> Parsing Excel...').prop('disabled', true);

        $.ajax({
            url: "{{ route('stock_entries.dhoti_difference_preview') }}",
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(resp) {
                btn.html(origHtml).prop('disabled', false);
                if (!resp.success) {
                    alert('Preview Failed: ' + (resp.message || 'Unknown error'));
                    return;
                }

                // Update badges
                $('#badgeAdd').text('+' + resp.add_qty + ' pcs ADD (' + resp.add_count + ' items)');
                $('#badgeLess').text('-' + resp.less_qty + ' pcs LESS (' + resp.less_count + ' items)');
                let netText = (resp.net_diff > 0 ? '+' : '') + resp.net_diff + ' pcs Net Impact';
                $('#badgeNet').text(netText);

                // Build Table Rows
                let html = '';
                resp.items.forEach(function(item, idx) {
                    let isAdd = item.action === 'ADD';
                    let badgeClass = isAdd ? 'bg-success text-white' : 'bg-danger text-white';
                    let diffBadge = isAdd ? '<span class="text-success fw-bold">+' + item.qty + '</span>' : '<span class="text-danger fw-bold">-' + item.qty + '</span>';
                    let rowBg = isAdd ? 'table-success bg-opacity-25' : '';

                    let statusBadge = item.found
                        ? '<span class="badge bg-light-success text-success border border-success"><i class="ri-check-line"></i> Existing Stock</span>'
                        : '<span class="badge bg-light-primary text-primary border border-primary"><i class="ri-add-line"></i> New Size Entry</span>';

                    html += '<tr class="' + rowBg + '">';
                    html += '<td class="text-center text-muted">' + (idx + 1) + '</td>';
                    html += '<td><span class="badge ' + badgeClass + '">' + item.action + '</span></td>';
                    html += '<td><strong>' + item.art_no + '</strong>' + (item.excel_item !== item.art_no ? '<br><small class="text-muted">Excel: ' + item.excel_item + '</small>' : '') + '</td>';
                    html += '<td class="text-center">' + item.sleeve + '</td>';
                    html += '<td class="text-center fw-bold">' + item.size + '</td>';
                    html += '<td class="text-center fs-6">' + diffBadge + '</td>';
                    html += '<td class="text-center">' + item.current_stock + '</td>';
                    html += '<td class="text-center fw-bold ' + (item.projected_stock < 0 ? 'text-danger' : 'text-primary') + '">' + item.projected_stock + '</td>';
                    html += '<td><code>' + (item.barcode || item.sku || 'Auto-generate') + '</code></td>';
                    html += '<td class="text-center">' + statusBadge + '</td>';
                    html += '</tr>';
                });

                $('#previewTbody').html(html);
                $('#previewCard').slideDown();
                $('html, body').animate({
                    scrollTop: $("#previewCard").offset().top - 80
                }, 400);
            },
            error: function(xhr) {
                btn.html(origHtml).prop('disabled', false);
                let msg = 'Failed to load preview.';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    msg = xhr.responseJSON.message;
                }
                alert(msg);
            }
        });
    });
});
</script>
@endpush
