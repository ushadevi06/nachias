@extends('layouts.common')
@section('title', 'Location Stock to Assorted Conversion - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row mb-3">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h4 class="mb-1 fw-bold text-dark">
                        <i class="ri-arrow-left-right-line text-primary me-2"></i>
                        Location Stock to Assorted Conversion
                    </h4>
                    <p class="text-muted mb-0 small">
                        Convert Finished Goods stock from selected Store Locations into
                        <strong>{{ $targetStore->store_type_name ?? 'SINGLE STORE (ASSORTED)' }}</strong>.
                    </p>
                </div>
                <div>
                    <a href="{{ url('stock_entries') }}" class="btn btn-outline-secondary btn-sm">
                        <i class="ri-arrow-left-line me-1"></i> Back to Stock Entries
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div id="resultAlertBox" class="mb-3" style="display: none;"></div>

    <!-- Step 1: Filters -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="card-title mb-0 fw-semibold text-primary">
                <i class="ri-filter-3-line me-2"></i> 1. Select Locations &amp; Filters
            </h5>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label fw-semibold">Quick Select Locations by Prefix / Pattern</label>
                    <div class="input-group">
                        <input type="text" id="quickPrefixInput" class="form-control"
                            placeholder="e.g. CB1-A-R, CB5-A, CB5-B (comma-separated prefixes)">
                        <button type="button" id="btnQuickMatch" class="btn btn-outline-primary">
                            <i class="ri-magic-line me-1"></i> Match &amp; Select
                        </button>
                        <button type="button" id="btnClearLocations" class="btn btn-outline-secondary">
                            Clear
                        </button>
                    </div>
                    <small class="text-muted">Type location prefixes separated by commas to auto-select matching racks below.</small>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Brand <span class="text-danger">*</span></label>
                    <select id="brandSelect" class="form-select select2" required>
                        <option value="">Select Brand</option>
                        @foreach($brands as $brand)
                            <option value="{{ $brand->id }}">{{ $brand->brand_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-12">
                    <label class="form-label fw-semibold">
                        Store Locations <span class="text-danger">*</span>
                        <span class="badge bg-primary-subtle text-primary ms-1" id="selectedLocCountBadge">0 selected</span>
                    </label>
                    <select id="storeLocationSelect" class="form-select select2" multiple="multiple" data-placeholder="Select Store Locations...">
                        @foreach($storeLocations as $loc)
                            <option value="{{ $loc->id }}">{{ $loc->store_location }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="d-flex gap-2 mt-4">
                <button type="button" id="btnPreviewStock" class="btn btn-primary px-4">
                    <i class="ri-eye-line me-1"></i> Show Stock Preview
                </button>
            </div>
        </div>
    </div>

    <!-- Step 2: Preview Table -->
    <div id="previewCard" class="card shadow-sm border-0 mb-4" style="display: none;">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="card-title mb-0 fw-semibold text-dark d-flex align-items-center flex-wrap gap-2">
                <span><i class="ri-table-line me-2 text-primary"></i> 2. Stock Preview</span>
            </h5>
            <div class="d-flex gap-2 flex-wrap">
                <span class="badge bg-warning-subtle text-warning border border-warning fs-6 text-wrap text-start" id="badgePendingArtNos">0 Pending Art Nos</span>
                <span class="badge bg-info-subtle text-info fs-6 border border-info" id="badgeLocations">0 Locations</span>
                <span class="badge bg-secondary-subtle text-secondary fs-6 border border-secondary" id="badgeSkus">0 SKUs</span>
                <span class="badge bg-primary-subtle text-primary fs-6 border border-primary" id="badgeSelectedQty">0 Pcs Selected</span>
            </div>
        </div>
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <input type="text" id="previewSearchInput" class="form-control form-control-sm" style="max-width: 320px;"
                    placeholder="Filter preview by Location, Art No, SKU, Size...">
                @if(auth()->id() == 1 || auth()->user()->can('create stock-entry-finished-goods'))
                    <button type="button" id="btnConvertAssorted" class="btn btn-success px-4">
                        <i class="ri-check-double-line me-1"></i> Convert Selected to Assorted
                    </button>
                @endif
            </div>

            <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                <table class="table table-bordered table-hover table-sm align-middle mb-0">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th class="text-center" style="width: 40px;">
                                <input type="checkbox" id="checkAllRows" class="form-check-input" checked>
                            </th>
                            <th>Location</th>
                            <th>Warehouse</th>
                            <th>Current Store</th>
                            <th>Brand</th>
                            <th>Style</th>
                            <th>Art No</th>
                            <th class="text-center">Size</th>
                            <th class="text-center">Sleeve</th>
                            <th>SKU / Barcode</th>
                            <th class="text-end">Available Qty</th>
                        </tr>
                    </thead>
                    <tbody id="previewTbody"></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mt-4">
        <div class="card-header bg-light py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="mb-0 fw-bold">
                <i class="ri-history-line me-1 text-primary"></i> Recent Assorted Conversion Logs
            </h6>
            <div class="d-flex align-items-center gap-2">
                <input type="text" id="logsSearchInput" class="form-control form-control-sm" style="width: 280px;"
                    placeholder="Search Entry No, Date, Ref, Location...">
                <span class="badge bg-label-secondary" id="logsCountBadge">{{ isset($historyEntries) ? $historyEntries->count() : 0 }} Entries</span>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-hover table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Stock Entry No.</th>
                            <th>Date</th>
                            <th>Ref. Document</th>
                            <th>Store Locations</th>
                            <th>Remarks</th>
                            <th class="text-center">Items</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody id="conversionLogsTbody">
                        @forelse($historyEntries ?? [] as $entry)
                            <tr class="log-data-row">
                                <td class="fw-semibold">{{ $entry->stock_entry_no }}</td>
                                <td>{{ $entry->stock_date ? \Carbon\Carbon::parse($entry->stock_date)->format('d-m-Y') : '-' }}</td>
                                <td><span class="badge bg-label-info">{{ $entry->reference_document ?: '-' }}</span></td>
                                <td style="min-width: 260px; max-width: 420px;">
                                    @if(!empty($entry->converted_locations))
                                        <div class="d-flex flex-wrap gap-1">
                                            @foreach($entry->converted_locations as $locName)
                                                <span class="badge bg-label-secondary">{{ $locName }}</span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>{{ $entry->remarks ?: '-' }}</td>
                                <td class="text-center">
                                    <span class="badge bg-label-primary">{{ $entry->stock_entry_items_count ?? 0 }}</span>
                                </td>
                                <td class="text-center">
                                    <a href="{{ url('stock_entries/view/' . $entry->id . '/Finished Goods') }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                        <i class="ri-eye-line me-1"></i> View
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-3">No Location to Assorted conversion logs found.</td>
                            </tr>
                        @endforelse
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
    let previewItems = [];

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
            alert('Please enter at least one location prefix (e.g. CB1-A-R, CB5-A).');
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
        $('#storeLocationSelect').val(null).trigger('change');
    });

    function recalcSelectedSummary() {
        let selectedQty = 0;
        let selectedCount = 0;
        let locSet = new Set();

        $('.preview-row-check:checked').each(function() {
            let qty = parseFloat($(this).data('qty')) || 0;
            let loc = $(this).data('loc');
            selectedQty += qty;
            selectedCount++;
            if (loc) locSet.add(loc);
        });

        let artByLoc = {};
        $('#storeLocationSelect option:selected').each(function() {
            let locName = $(this).text().trim();
            if (locName) {
                artByLoc[locName] = new Set();
            }
        });
        previewItems.forEach(function(item) {
            let locName = item.store_location || '-';
            if (!artByLoc[locName]) {
                artByLoc[locName] = new Set();
            }
            if (item.art_no && item.art_no !== '-') {
                artByLoc[locName].add(item.art_no);
            }
        });
        let pendingArtText = Object.keys(artByLoc).map(function(loc) {
            return loc + ' - ' + artByLoc[loc].size;
        }).join(', ');

        $('#badgePendingArtNos').text(pendingArtText || '0 Pending Art Nos');
        $('#badgeLocations').text(locSet.size + ' Locations');
        $('#badgeSkus').text(selectedCount + ' / ' + previewItems.length + ' SKUs');
        $('#badgeSelectedQty').text(selectedQty.toFixed(2).replace(/\.00$/, '') + ' Pcs Selected');
    }

    function renderPreviewTable(items) {
        let html = '';
        if (!items.length) {
            html = '<tr><td colspan="11" class="text-center text-muted py-4">No convertible Finished Goods stock found in the selected locations.</td></tr>';
            $('#btnConvertAssorted').prop('disabled', true);
        } else {
            $('#btnConvertAssorted').prop('disabled', false);
            items.forEach(function(item) {
                html += `<tr class="preview-data-row">
                    <td class="text-center">
                        <input type="checkbox" class="form-check-input preview-row-check" value="${item.row_key}" data-qty="${item.available_qty}" data-loc="${item.store_location_id}" checked>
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
                </tr>`;
            });
        }
        $('#previewTbody').html(html);
        $('#checkAllRows').prop('checked', items.length > 0);
        recalcSelectedSummary();
    }

    $('#checkAllRows').on('change', function() {
        let checked = $(this).is(':checked');
        $('.preview-row-check:visible').prop('checked', checked);
        recalcSelectedSummary();
    });

    $(document).on('change', '.preview-row-check', recalcSelectedSummary);

    $('#previewSearchInput').on('keyup', function() {
        let term = $(this).val().toLowerCase();
        $('#previewTbody tr.preview-data-row').each(function() {
            $(this).toggle($(this).text().toLowerCase().indexOf(term) > -1);
        });
    });

    $('#btnPreviewStock').on('click', function() {
        let locIds = $('#storeLocationSelect').val() || [];
        let brandId = $('#brandSelect').val();
        if (!brandId) {
            alert('Please select a Brand.');
            return;
        }
        if (!locIds.length) {
            alert('Please select at least one Store Location.');
            return;
        }

        let btn = $(this);
        let origHtml = btn.html();
        btn.html('<i class="ri-loader-4-line ri-spin me-1"></i> Loading...').prop('disabled', true);
        $('#resultAlertBox').hide();

        $.ajax({
            url: "{{ route('stock_entries.location_assorted_preview') }}",
            type: 'POST',
            data: {
                _token: "{{ csrf_token() }}",
                store_location_ids: locIds,
                brand_id: $('#brandSelect').val()
            },
            success: function(resp) {
                btn.html(origHtml).prop('disabled', false);
                if (!resp.success) {
                    alert(resp.message || 'Failed to load stock preview.');
                    return;
                }
                previewItems = resp.items || [];
                renderPreviewTable(previewItems);
                $('#previewCard').slideDown();
            },
            error: function(xhr) {
                btn.html(origHtml).prop('disabled', false);
                alert((xhr.responseJSON && xhr.responseJSON.message) || 'Error loading stock preview.');
            }
        });
    });

    $('#btnConvertAssorted').on('click', function() {
        let selectedKeys = [];
        let selectedQty = 0;
        $('.preview-row-check:checked').each(function() {
            selectedKeys.push($(this).val());
            selectedQty += parseFloat($(this).data('qty')) || 0;
        });

        let brandId = $('#brandSelect').val();
        if (!brandId) {
            alert('Please select a Brand.');
            return;
        }
        if (!selectedKeys.length) {
            alert('Please select at least one item row to convert.');
            return;
        }

        let confirmMsg = `Are you sure you want to convert ${selectedQty} pcs (${selectedKeys.length} SKUs) to SINGLE STORE (ASSORTED)?`;
        if (!confirm(confirmMsg)) {
            return;
        }

        let btn = $(this);
        let origHtml = btn.html();
        btn.html('<i class="ri-loader-4-line ri-spin me-1"></i> Converting...').prop('disabled', true);

        $.ajax({
            url: "{{ route('stock_entries.location_assorted_process') }}",
            type: 'POST',
            data: {
                _token: "{{ csrf_token() }}",
                store_location_ids: $('#storeLocationSelect').val() || [],
                brand_id: $('#brandSelect').val(),
                target_location_mode: 'same',
                selected_keys: selectedKeys
            },
            success: function(resp) {
                btn.html(origHtml).prop('disabled', false);
                if (!resp.success) {
                    alert(resp.message || 'Conversion failed.');
                    return;
                }

                let d = resp.data || {};
                let outUrl = "{{ url('stock_entries/view') }}/" + d.out_entry_id + "/Finished%20Goods";
                let inUrl = "{{ url('stock_entries/view') }}/" + d.in_entry_id + "/Finished%20Goods";

                $('#resultAlertBox').html(`
                    <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                        <i class="ri-checkbox-circle-line me-2 fs-5 align-middle"></i>
                        <strong>Success!</strong> ${resp.message}
                        <div class="mt-2">
                            <a href="${outUrl}" target="_blank" class="btn btn-sm btn-outline-danger me-2">View OUT Entry (${d.out_entry_no})</a>
                            <a href="${inUrl}" target="_blank" class="btn btn-sm btn-outline-success">View IN Entry (${d.in_entry_no})</a>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                `).show();

                // Refresh preview so converted items disappear
                $('#btnPreviewStock').trigger('click');
            },
            error: function(xhr) {
                btn.html(origHtml).prop('disabled', false);
                alert((xhr.responseJSON && xhr.responseJSON.message) || 'Conversion failed.');
            }
        });
    });

    $('#logsSearchInput').on('keyup input', function() {
        let term = $(this).val().toLowerCase().trim();
        let visibleCount = 0;
        $('#conversionLogsTbody tr.log-data-row').each(function() {
            let match = $(this).text().toLowerCase().indexOf(term) > -1;
            $(this).toggle(match);
            if (match) visibleCount++;
        });
        $('#logsCountBadge').text(visibleCount + ' Entries');
    });
});
</script>
@endsection
