@extends('layouts.common')
@section('title', 'Stock Location Audit - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row mb-3">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h4 class="mb-1 fw-bold text-dark">
                        <i class="ri-map-pin-2-line text-primary me-2"></i>
                        Stock Location Audit (Preview)
                    </h4>
                    <p class="text-muted mb-0 small">
                        Compare Stock Taking (Open + Scanned - Billing) against current Rack Stock &amp; Store Locations.
                    </p>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('stock_movements.index') }}" class="btn btn-outline-primary btn-sm">
                        <i class="ri-arrow-left-right-line me-1"></i> Stock Movement
                    </a>
                    <a href="{{ url('fg_stock_taking') }}" class="btn btn-outline-secondary btn-sm">
                        <i class="ri-barcode-box-line me-1"></i> FG Stock Taking
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div id="auditAlertBox" class="mb-3" style="display: none;"></div>

    <!-- Step 1: Filters -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="card-title mb-0 fw-semibold text-primary">
                <i class="ri-filter-3-line me-2"></i> 1. Select Stock Taking Session &amp; Filters
            </h5>
        </div>
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Stock Taking Session <span class="text-danger">*</span></label>
                    <select id="sessionSelect" class="form-select select2" autocomplete="off">
                        @php $defaultSessId = $sessions->firstWhere('status', 'Completed')?->id ?? $sessions->first()?->id; @endphp
                        @foreach($sessions as $sess)
                            <option value="{{ $sess->id }}" data-brand-id="{{ $sess->brand_id }}" {{ $sess->id == $defaultSessId ? 'selected' : '' }}>
                                {{ $sess->session_no }} — {{ $sess->brand->brand_name ?? 'All Brands' }} ({{ $sess->status }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold">Brand (Optional)</label>
                    <select id="brandSelect" class="form-select select2">
                        <option value="">Use Session Brand</option>
                        @foreach($brands as $brand)
                            <option value="{{ $brand->id }}">{{ $brand->brand_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-semibold">Store Type</label>
                    <select id="storeTypeSelect" class="form-select select2">
                        <option value="0">All Store Types</option>
                        @foreach($storeTypes as $st)
                            <option value="{{ $st->id }}" {{ stripos($st->store_type_name, 'finished') !== false ? 'selected' : '' }}>
                                {{ $st->store_type_name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold">Art No / SKU (Optional)</label>
                    <input type="text" id="artNoInput" class="form-control" placeholder="e.g. CC6008-4 or BC6008044401">
                </div>

                <div class="col-md-4">
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" id="onlyMismatchesToggle">
                        <label class="form-check-label fw-semibold" for="onlyMismatchesToggle">
                            Show Only Mismatches (Qty or Location)
                        </label>
                    </div>
                </div>

                <div class="col-md-8 d-flex justify-content-end flex-wrap gap-2">
                    <button type="button" id="btnAuditPreview" class="btn btn-primary px-4">
                        <i class="ri-eye-line me-1"></i> SHOW AUDIT PREVIEW
                    </button>
                    <button type="button" id="btnSyncLocOnly" class="btn btn-warning" disabled>
                        <i class="ri-refresh-line me-1"></i> Sync Loc Mismatch
                    </button>
                    <button type="button" id="btnSyncAll" class="btn btn-danger" disabled>
                        <i class="ri-check-double-line me-1"></i> Sync All Mismatches
                    </button>
                    <button type="button" id="btnExportCsv" class="btn btn-outline-success" disabled>
                        <i class="ri-file-excel-2-line me-1"></i> Export CSV
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Step 2: Preview Results -->
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="card-title mb-0 fw-semibold text-primary">
                <i class="ri-table-line me-2"></i> 2. Location &amp; Stock Audit Preview
            </h5>
            <div class="d-flex flex-wrap gap-2 align-items-center" id="summaryBadges">
                <span class="badge bg-label-secondary">0 SKUs</span>
                <span class="badge bg-label-success">0 Matched</span>
                <span class="badge bg-label-warning">0 Loc Mismatch</span>
                <span class="badge bg-label-danger">0 Qty Mismatch</span>
                <span class="badge bg-label-info">Expected: 0 | Actual: 0 | Diff: 0</span>
            </div>
        </div>
        <div class="card-body">
            <div class="row mb-3 g-2 align-items-center">
                <div class="col-md-4">
                    <input type="text" id="tableSearchInput" class="form-control form-control-sm" placeholder="Filter preview by Art No, SKU, Size, Location...">
                </div>
                <div class="col-md-3">
                    <select id="statusFilterSelect" class="form-select form-select-sm">
                        <option value="all">All Statuses</option>
                        <option value="matched">Matched Only</option>
                        <option value="location_mismatch">Location Mismatch Only</option>
                        <option value="qty_mismatch">Qty Mismatch Only</option>
                    </select>
                </div>
            </div>

            <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
                <table class="table table-sm table-bordered table-hover align-middle mb-0" id="auditPreviewTable">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th>Art No</th>
                            <th>SKU / Barcode</th>
                            <th>Size</th>
                            <th>Sleeve</th>
                            <th class="text-end">Sys</th>
                            <th class="text-end">Open</th>
                            <th class="text-end">Scan</th>
                            <th class="text-end">Open+Scan</th>
                            <th class="text-end">Billed</th>
                            <th class="text-end">Moved</th>
                            <th class="text-end">Exp Rem</th>
                            <th class="text-end">Actual Rack</th>
                            <th class="text-end">Diff</th>
                            <th>Expected Locations (Open+Scan)</th>
                            <th>Actual Current Locations</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="auditPreviewBody">
                        <tr>
                            <td colspan="16" class="text-center text-muted py-4">
                                Select a Stock Taking session and click <strong>SHOW AUDIT PREVIEW</strong>.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
$(document).ready(function() {
    let allAuditRows = [];

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function formatLocPills(locObj, badgeClass) {
        if (!locObj || Object.keys(locObj).length === 0) {
            return '<span class="text-muted small">-</span>';
        }
        return Object.entries(locObj).map(([loc, qty]) => {
            return `<span class="badge ${badgeClass} me-1 mb-1">${escapeHtml(loc)} (${qty})</span>`;
        }).join('');
    }

    function renderRows() {
        const q = ($('#tableSearchInput').val() || '').trim().toLowerCase();
        const stFilter = $('#statusFilterSelect').val() || 'all';
        const tbody = $('#auditPreviewBody');

        const filtered = allAuditRows.filter(r => {
            if (stFilter !== 'all' && r.status !== stFilter) return false;
            if (!q) return true;
            const expLocStr = Object.keys(r.expected_locations || {}).join(' ').toLowerCase();
            const actLocStr = Object.keys(r.actual_locations || {}).join(' ').toLowerCase();
            return (
                (r.art_no || '').toLowerCase().includes(q) ||
                (r.sku || '').toLowerCase().includes(q) ||
                (r.size || '').toLowerCase().includes(q) ||
                (r.sleeve_type || '').toLowerCase().includes(q) ||
                expLocStr.includes(q) ||
                actLocStr.includes(q)
            );
        });

        if (filtered.length === 0) {
            tbody.html('<tr><td colspan="16" class="text-center text-muted py-4">No matching rows found.</td></tr>');
            return;
        }

        const html = filtered.map(r => {
            let statusBadge = '<span class="badge bg-success">Matched</span>';
            let rowClass = '';
            if (r.status === 'location_mismatch') {
                statusBadge = '<span class="badge bg-warning text-dark">Location Mismatch</span>';
                rowClass = 'table-warning';
            } else if (r.status === 'qty_mismatch') {
                statusBadge = '<span class="badge bg-danger">Qty Mismatch</span>';
                rowClass = 'table-danger';
            }

            const diffClass = r.diff_qty === 0 ? 'text-success fw-bold' : (r.diff_qty > 0 ? 'text-primary fw-bold' : 'text-danger fw-bold');
            const diffStr = r.diff_qty > 0 ? `+${r.diff_qty}` : `${r.diff_qty}`;

            return `<tr class="${rowClass}">
                <td class="fw-semibold">${escapeHtml(r.art_no)}</td>
                <td><code>${escapeHtml(r.sku)}</code></td>
                <td>${escapeHtml(r.size)}</td>
                <td>${escapeHtml(r.sleeve_type)}</td>
                <td class="text-end">${r.system_qty}</td>
                <td class="text-end">${r.open_qty}</td>
                <td class="text-end">${r.scanned_qty}</td>
                <td class="text-end fw-semibold">${r.finalized_expected}</td>
                <td class="text-end">${r.billed_qty}</td>
                <td class="text-end">${r.moved_qty ?? 0}</td>
                <td class="text-end fw-semibold">${r.expected_remaining}</td>
                <td class="text-end fw-bold">${r.actual_rack}</td>
                <td class="text-end ${diffClass}">${diffStr}</td>
                <td>${formatLocPills(r.expected_locations, 'bg-label-primary')}</td>
                <td>${formatLocPills(r.actual_locations, 'bg-label-dark')}</td>
                <td>${statusBadge}</td>
            </tr>`;
        }).join('');

        tbody.html(html);
    }

    function loadAuditPreview() {
        const sessionId = $('#sessionSelect').val();
        if (!sessionId) return;

        $('#auditAlertBox').hide();
        $('#btnAuditPreview').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Loading...');
                $('#auditPreviewBody').html('<tr><td colspan="16" class="text-center py-4 text-muted">Loading audit preview...</td></tr>');

        $.ajax({
            url: "{{ route('stock_movements.location_audit_preview') }}",
            method: 'POST',
            data: {
                _token: "{{ csrf_token() }}",
                session_id: sessionId,
                brand_id: $('#brandSelect').val(),
                store_type_id: $('#storeTypeSelect').val(),
                art_no: $('#artNoInput').val(),
                only_mismatches: $('#onlyMismatchesToggle').is(':checked') ? 1 : 0
            },
            success: function(res) {
                allAuditRows = res.items || [];
                const s = res.summary || {};
                $('#summaryBadges').html(`
                    <span class="badge bg-label-secondary">${s.total_skus ?? 0} SKUs</span>
                    <span class="badge bg-label-success">${s.matched_skus ?? 0} Matched</span>
                    <span class="badge bg-label-warning">${s.location_mismatch_skus ?? 0} Loc Mismatch</span>
                    <span class="badge bg-label-danger">${s.qty_mismatch_skus ?? 0} Qty Mismatch</span>
                    <span class="badge bg-label-info">Exp Rem: ${s.total_expected_remaining ?? 0} | Actual: ${s.total_actual_rack ?? 0} | Diff: ${s.net_diff ?? 0}</span>
                `);
                $('#btnExportCsv').prop('disabled', allAuditRows.length === 0);
                $('#btnSyncLocOnly').prop('disabled', (s.location_mismatch_skus ?? 0) === 0);
                $('#btnSyncAll').prop('disabled', ((s.location_mismatch_skus ?? 0) + (s.qty_mismatch_skus ?? 0)) === 0);
                renderRows();
            },
            error: function(xhr) {
                const msg = xhr.responseJSON?.message || 'Failed to load audit preview.';
                $('#auditAlertBox').html(`<div class="alert alert-danger mb-0">${escapeHtml(msg)}</div>`).show();
                $('#auditPreviewBody').html('<tr><td colspan="16" class="text-center text-danger py-4">Error loading preview.</td></tr>');
            },
            complete: function() {
                $('#btnAuditPreview').prop('disabled', false).html('<i class="ri-eye-line me-1"></i> SHOW AUDIT PREVIEW');
            }
        });
    }

    $('#btnAuditPreview').on('click', loadAuditPreview);
    $('#tableSearchInput').on('input', renderRows);
    $('#statusFilterSelect').on('change', renderRows);

    function runSync(syncMode) {
        const sessionId = $('#sessionSelect').val();
        if (!sessionId) return;
        const label = syncMode === 'location_only' ? 'Location Mismatch SKUs only' : 'ALL Mismatched SKUs (Qty + Location)';
        const filteredSkus = allAuditRows
            .filter(r => r.status !== 'matched')
            .map(r => r.sku);

        if (!confirm(`Sync ${label} to match Expected (Open + Scanned - Billed)?\n\nThis will create a Posted Stock Entry adjusting rack locations.`)) {
            return;
        }

        $('#btnSyncLocOnly, #btnSyncAll').prop('disabled', true);
        $.ajax({
            url: "{{ route('stock_movements.location_audit_sync') }}",
            method: 'POST',
            data: {
                _token: "{{ csrf_token() }}",
                session_id: sessionId,
                brand_id: $('#brandSelect').val(),
                store_type_id: $('#storeTypeSelect').val(),
                sync_mode: syncMode,
                skus: ($('#artNoInput').val() || '').trim() ? filteredSkus : []
            },
            success: function(res) {
                $('#auditAlertBox').html(`<div class="alert alert-success mb-0">${escapeHtml(res.message)}</div>`).show();
                loadAuditPreview();
            },
            error: function(xhr) {
                const msg = xhr.responseJSON?.message || 'Sync failed.';
                $('#auditAlertBox').html(`<div class="alert alert-danger mb-0">${escapeHtml(msg)}</div>`).show();
                loadAuditPreview();
            }
        });
    }

    $('#btnSyncLocOnly').on('click', function() { runSync('location_only'); });
    $('#btnSyncAll').on('click', function() { runSync('all_mismatches'); });

    $('#btnExportCsv').on('click', function() {
        if (!allAuditRows.length) return;
        const headers = ['Art No','SKU','Size','Sleeve','Sys','Open','Scan','Open+Scan','Billed','Moved','Exp Remaining','Actual Rack','Diff','Expected Locations','Actual Locations','Status'];
        const lines = [headers.join(',')];
        allAuditRows.forEach(r => {
            const expLoc = Object.entries(r.expected_locations || {}).map(([k,v]) => `${k} (${v})`).join('; ');
            const actLoc = Object.entries(r.actual_locations || {}).map(([k,v]) => `${k} (${v})`).join('; ');
            const row = [
                r.art_no, r.sku, r.size, r.sleeve_type,
                r.system_qty, r.open_qty, r.scanned_qty, r.finalized_expected,
                r.billed_qty, r.moved_qty ?? 0, r.expected_remaining, r.actual_rack, r.diff_qty,
                `"${expLoc.replace(/"/g, '""')}"`,
                `"${actLoc.replace(/"/g, '""')}"`,
                r.status
            ];
            lines.push(row.join(','));
        });
        const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'stock_location_audit.csv';
        a.click();
        URL.revokeObjectURL(url);
    });
});
</script>
@endsection
