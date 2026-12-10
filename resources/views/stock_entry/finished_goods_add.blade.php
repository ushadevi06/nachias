@extends('layouts.common')
@section('title', 'Add Return / Single / Damage Stock Entry - ' . env('WEBSITE_NAME'))
@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            <div class="table-header-box d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h4 class="mb-0">Add Return / Single / Damage Stock Entry</h4>
                <a href="{{ url('stock_entries?tab=finished_goods') }}" class="btn btn-secondary text-uppercase">
                    <i class="ri ri-arrow-left-line me-1"></i> Back to Stock Entry
                </a>
            </div>

            <div class="col-lg-12">
                @include('flash_messages')
            </div>

            <form id="form_fg_stock_entry" action="{{ route('stock_entries.finished_goods_store') }}" method="POST">
                @csrf

                <div class="card mb-4">
                    <div class="card-body">
                        <div class="row g-4 mb-4">
                            <div class="col-md-4">
                                <div class="form-floating form-floating-outline">
                                    <select name="warehouse_id" id="fg_warehouse_id" class="select2 form-select @error('warehouse_id') is-invalid @enderror" data-placeholder="Select Warehouse">
                                        <option value=""></option>
                                        @foreach($warehouses as $wh)
                                            <option value="{{ $wh->id }}" {{ old('warehouse_id') == $wh->id ? 'selected' : '' }}>{{ trim($wh->warehouse_name) }}</option>
                                        @endforeach
                                    </select>
                                    <label for="fg_warehouse_id">Warehouse <span class="text-danger">*</span></label>
                                </div>
                                @error('warehouse_id')
                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-4">
                                <div class="form-floating form-floating-outline">
                                    <select name="store_type_id" id="fg_store_type_id" class="select2 form-select @error('store_type_id') is-invalid @enderror" data-placeholder="Select Store Type">
                                        <option value=""></option>
                                        @foreach($storeTypes as $st)
                                            <option value="{{ $st->id }}" {{ old('store_type_id') == $st->id ? 'selected' : '' }}>{{ trim($st->store_type_name) }}</option>
                                        @endforeach
                                    </select>
                                    <label for="fg_store_type_id">Store Type <span class="text-danger">*</span></label>
                                </div>
                                @error('store_type_id')
                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" name="entry_date" id="fg_entry_date" class="form-control flatpickr @error('entry_date') is-invalid @enderror" value="{{ old('entry_date', $entryDate ?? date('d-m-Y')) }}" placeholder="DD-MM-YYYY">
                                    <label for="fg_entry_date">Stock Date <span class="text-danger">*</span></label>
                                </div>
                                @error('entry_date')
                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" name="remarks" id="fg_remarks" class="form-control @error('remarks') is-invalid @enderror" value="{{ old('remarks', '') }}" placeholder="Enter Remarks">
                                    <label for="fg_remarks">Remarks</label>
                                </div>
                                @error('remarks')
                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="card-header-box border-bottom pb-2 mb-3 mt-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <h5 class="mb-0">Stock Items</h5>
                                <span class="badge bg-primary text-white" id="fg_items_count_badge">1 item</span>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-secondary text-uppercase" id="btn_fg_duplicate_last">
                                    <i class="ri ri-file-copy-line me-1"></i> Duplicate Last Row
                                </button>
                                <button type="button" class="btn btn-primary text-uppercase" id="btn_fg_add_row">
                                    <i class="ri ri-add-line me-1"></i> Add More <span class="badge bg-white text-primary ms-1">Alt+A</span>
                                </button>
                            </div>
                        </div>

                        <div class="table-responsive mb-3">
                            <table class="table align-middle" id="fg_items_table">
                                <thead>
                                    <tr class="text-uppercase small">
                                        <th style="width: 50px;" class="text-center">S.No</th>
                                        <th style="min-width: 190px;">Item Name <span class="text-danger">*</span></th>
                                        <th style="min-width: 160px;">Art No <span class="text-danger">*</span></th>
                                        <th style="min-width: 180px;">Brand</th>
                                        <th style="min-width: 180px;">Style <span class="text-danger">*</span></th>
                                        <th style="min-width: 120px;">Size <span class="text-danger">*</span></th>
                                        <th style="min-width: 130px;">Sleeve</th>
                                        <th style="width: 110px; min-width: 110px;">Qty In <span class="text-danger">*</span></th>
                                        <th style="width: 140px; min-width: 140px;">MRP (₹)</th>
                                        <th style="width: 140px; min-width: 140px;">WSP (₹)</th>
                                        <th style="min-width: 200px;">Store Location</th>
                                        <th style="min-width: 170px;">SKU <span class="text-danger">*</span></th>
                                        <th style="min-width: 130px;">UOM</th>
                                        <th style="min-width: 160px;">Remarks</th>
                                        <th style="width: 70px;" class="text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody id="fg_items_tbody"></tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-end align-items-center p-3 rounded mb-4 flex-wrap gap-4">
                            <div>Total Qty: <strong class="text-primary fs-5" id="fg_total_qty_display">0</strong> pcs</div>
                            <div>Total Amount: <strong class="text-success fs-5">₹<span id="fg_total_amount_display">0.00</span></strong></div>
                        </div>

                        <div class="button-box mt-4 d-flex justify-content-end gap-2">
                            <button type="submit" class="btn btn-primary text-uppercase px-4" id="btn_fg_submit">Submit</button>
                            <a href="{{ url('stock_entries?tab=finished_goods') }}" class="btn btn-secondary text-uppercase">Cancel</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.fg-autocomplete-dropdown {
    position: fixed;
    background: #fff;
    border: 1px solid #d9dee3;
    border-radius: 6px;
    box-shadow: 0 6px 20px rgba(0,0,0,0.12);
    max-height: 240px;
    overflow-y: auto;
    z-index: 99999;
    display: none;
}
.fg-autocomplete-item {
    padding: 8px 14px;
    cursor: pointer;
    font-size: 0.875rem;
    font-weight: 500;
    color: #384551;
    border-bottom: 1px solid #f0f2f5;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.fg-autocomplete-item:hover, .fg-autocomplete-item.active {
    background-color: rgba(105, 108, 255, 0.08);
    color: #696cff;
}
</style>
<div id="fg_autocomplete_dropdown" class="fg-autocomplete-dropdown"></div>

@php
    $brandsData = ($allBrands ?? collect())->map(fn($b) => [
        'id' => $b->id,
        'name' => trim($b->brand_name ?? ''),
        'code' => trim($b->code ?? ''),
    ])->values();
    $locationsData = ($storeLocations ?? collect())->map(fn($l) => [
        'id' => $l->id,
        'name' => trim($l->store_location ?? ''),
    ])->values();
@endphp

<script>
$(document).ready(function() {
    if (typeof flatpickr !== 'undefined') {
        flatpickr('#fg_entry_date', { dateFormat: 'd-m-Y', allowInput: true });
    }

    const FG_BRANDS = @json($brandsData).sort((a, b) => (b.code || '').length - (a.code || '').length);
    const FG_STYLES = @json($styles ?? []);
    const FG_UOMS = @json($uoms ?? []);
    const FG_LOCATIONS = @json($locationsData);
    const FG_SUGGESTIONS = @json($productSuggestions ?? []);
    const FG_SIZES = ['36', '38', '40', '42', '44', '46', '48', 'S', 'M', 'L', 'XL', 'XXL', '3XL'];
    const SERVER_ERRORS = @json($errors->getMessages());
    const OLD_ITEMS = @json(old('items', []));

    const FG_ART_NO_RULES = {
        'CDW-PLN': { pattern: /^CDW4\d{4}(?:-\d+)?$/, label: 'CDW40001–CDW49999' },
        'CDW-PRT': { pattern: /^CDW5\d{4}(?:-\d+)?$/, label: 'CDW50001–CDW59999' },
        'CDW-CKD': { pattern: /^CDW6\d{4}(?:-\d+)?$/, label: 'CDW60001–CDW69999' },
        'CF-PLN':  { pattern: /^CF1\d{4}(?:-\d+)?$/,  label: 'CF10001–CF19999' },
        'CF-PRT':  { pattern: /^CF2\d{4}(?:-\d+)?$/,  label: 'CF20001–CF29999' },
        'CF-CKD':  { pattern: /^CF3\d{4}(?:-\d+)?$/,  label: 'CF30001–CF39999' },
        'CFC-PLN': { pattern: /^CFC7\d{3}(?:-\d+)?$/, label: 'CFC7001–CFC7999' },
        'CB-PLN':  { pattern: /^(?:CB1\d{3}|CBC8\d{3})(?:-\d+)?$/, label: 'CB1001–CB1999 or CBC8001–CBC8999' },
        'CB-PRT':  { pattern: /^CB2\d{3}(?:-\d+)?$/,  label: 'CB2001–CB2999' },
        'CB-CKD':  { pattern: /^CB3\d{3}(?:-\d+)?$/,  label: 'CB3001–CB3999' },
        'CC-PLN':  { pattern: /^CC[56]\d{3}(?:-\d+)?$/, label: 'CC5001–CC6999' },
        'CDC-PLN': { pattern: /^CDC6\d{3}(?:-\d+)?$/, label: 'CDC6001–CDC6999' }
    };

    let rowCounter = 0;
    let priceTimers = {};
    let $activeInput = null;
    let activeIdx = -1;

    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function setSelectReadonly($select, locked) {
        const $c = $select.next('.select2-container');
        $c.css({ 'pointer-events': locked ? 'none' : '', 'background-color': locked ? '#f8f9fa' : '' });
        $c.find('.select2-selection').css('background-color', locked ? '#f8f9fa' : '');
    }

    function computeBarcode(rawArt, sizeVal, sleeveVal) {
        if (!rawArt) return '';
        const art = String(rawArt).trim().toUpperCase();
        if (!art) return '';
        let cleanArt = art.replace(/^[A-Za-z]+[-_]?(?=\d)/, '').replace(/-/g, '0').replace(/[^A-Za-z0-9]/g, '');
        const sizeCode = String(sizeVal || '').trim().replace(/[^A-Za-z0-9]/g, '');
        const slv = String(sleeveVal || '').trim().toUpperCase();
        const sleeveCode = (slv === 'HALF' || slv === 'HS' || slv === '02') ? '02' : '01';
        return (cleanArt && sizeCode) ? ('BC' + cleanArt + sizeCode + sleeveCode) : '';
    }

    function validateArtNoForItemCode(prodVal, artVal) {
        const prod = String(prodVal || '').trim().toUpperCase();
        const art = String(artVal || '').trim().toUpperCase();
        if (!prod || !art) return null;
        const itemCode = prod.replace(/-(FS|HS)$/i, '');
        if (FG_ART_NO_RULES[itemCode]) {
            if (!FG_ART_NO_RULES[itemCode].pattern.test(art)) {
                return `Art No '${art}' does not match Item Code '${itemCode}' (Expected: ${FG_ART_NO_RULES[itemCode].label}).`;
            }
        } else if (itemCode === 'CW-WHT' || itemCode === 'CDS-PLN') {
            if (/^(CDW|CF|CFC|CB|CBC|CC|CDC)\d/.test(art)) {
                return `Art No '${art}' is a numeric code belonging to another brand, not valid for '${itemCode}'.`;
            }
        }
        return null;
    }

    function applyArtRangeValidation($row) {
        const prod = $row.find('.fg-product-name').val();
        const $art = $row.find('.fg-art-no');
        const $err = $row.find('.fg-err-art-no');
        const msg = validateArtNoForItemCode(prod, $art.val());
        if (msg) {
            $art.addClass('is-invalid');
            $err.text(msg);
            return false;
        }
        if ($err.text().includes('does not match Item Code') || $err.text().includes('numeric code belonging to another brand')) {
            $art.removeClass('is-invalid');
            $err.text('');
        }
        return true;
    }

    function initRowSelect2($row) {
        $row.find('.select2').each(function() {
            if (!$(this).data('select2')) {
                $(this).select2({ width: '100%', placeholder: $(this).data('placeholder') || 'Select' });
            }
        });
    }

    function renumberRows() {
        $('#fg_items_tbody tr').each(function(i) { $(this).find('.fg-row-num').text(i + 1); });
        const cnt = $('#fg_items_tbody tr').length;
        $('#fg_items_count_badge').text(cnt + (cnt === 1 ? ' item' : ' items'));
    }

    function calcSummary() {
        let totalQty = 0, totalAmt = 0;
        $('#fg_items_tbody tr').each(function() {
            const q = parseInt($(this).find('.fg-qty').val(), 10) || 0;
            const p = parseFloat($(this).find('.fg-price').val()) || 0;
            totalQty += q;
            totalAmt += (q * p);
        });
        $('#fg_total_qty_display').text(totalQty);
        $('#fg_total_amount_display').text(totalAmt.toFixed(2));
    }

    function addRow(prefill = null, forcedIdx = null) {
        const idx = (forcedIdx !== null && forcedIdx !== undefined) ? forcedIdx : rowCounter++;
        if (idx >= rowCounter) rowCounter = idx + 1;

        const productName = prefill?.product_name || '';
        const artNo = prefill?.art_no || '';
        const brandId = prefill?.brand_id || '';
        const brandName = prefill?.brand_name || '';
        const styleId = prefill?.style_id || (FG_STYLES[0]?.id || '');
        const size = prefill?.size || '38';
        const sleeveRaw = String(prefill?.sleeve_type || 'FULL').trim().toUpperCase();
        const sleeve = (sleeveRaw === 'HALF' || sleeveRaw === 'HS' || sleeveRaw === '02') ? 'HALF' : 'FULL';
        const qtyIn = prefill?.qty_in ? parseInt(prefill.qty_in, 10) || 1 : 1;
        const mrp = prefill?.mrp ?? '0.00';
        const price = prefill?.price ?? '0.00';
        const locId = prefill?.store_location_id || '';
        const sku = prefill?.sku || '';
        const uomId = prefill?.uom_id || '';
        const remarks = prefill?.remarks || '';

        const errProd = SERVER_ERRORS[`items.${idx}.product_name`]?.[0] || '';
        const errArt = SERVER_ERRORS[`items.${idx}.art_no`]?.[0] || '';
        const errStyle = SERVER_ERRORS[`items.${idx}.style_id`]?.[0] || '';
        const errSize = SERVER_ERRORS[`items.${idx}.size`]?.[0] || '';
        const errSleeve = SERVER_ERRORS[`items.${idx}.sleeve_type`]?.[0] || '';
        const errQty = SERVER_ERRORS[`items.${idx}.qty_in`]?.[0] || '';
        const errSku = SERVER_ERRORS[`items.${idx}.sku`]?.[0] || '';

        const styleOpts = '<option value="">Select Style</option>' + FG_STYLES.map(s => `<option value="${s.id}" ${styleId == s.id ? 'selected' : ''}>${escapeHtml(s.style_name)}</option>`).join('');
        const sizes = FG_SIZES.includes(String(size)) ? FG_SIZES : [...FG_SIZES, String(size)];
        const sizeOpts = sizes.map(s => `<option value="${s}" ${String(size) === String(s) ? 'selected' : ''}>${s}</option>`).join('');
        const locOpts = '<option value="">Select Location</option>' + FG_LOCATIONS.map(l => `<option value="${l.id}" ${locId == l.id ? 'selected' : ''}>${escapeHtml(l.name)}</option>`).join('');
        const uomOpts = FG_UOMS.map(u => {
            const isSel = uomId ? (uomId == u.id) : (u.uom_code === 'PCS' || u.uom_name === 'PIECES');
            return `<option value="${u.id}" ${isSel ? 'selected' : ''}>${escapeHtml(u.uom_code || u.uom_name)}</option>`;
        }).join('');

        const $row = $(`
            <tr class="fg-item-row" data-index="${idx}">
                <td class="text-center small text-muted fw-bold fg-row-num">1</td>
                <td>
                    <input type="text" name="items[${idx}][product_name]" class="form-control fg-product-name text-uppercase ${errProd ? 'is-invalid' : ''}" value="${escapeHtml(productName)}" placeholder="e.g. CF-PRT-FS" autocomplete="off">
                    <div class="text-danger small fg-err-product-name">${escapeHtml(errProd)}</div>
                </td>
                <td>
                    <input type="text" name="items[${idx}][art_no]" class="form-control fg-art-no text-uppercase ${errArt ? 'is-invalid' : ''}" value="${escapeHtml(artNo)}" placeholder="e.g. CF21277-1">
                    <div class="text-danger small fg-err-art-no">${escapeHtml(errArt)}</div>
                </td>
                <td>
                    <input type="hidden" name="items[${idx}][brand_id]" class="fg-brand-id" value="${escapeHtml(brandId)}">
                    <input type="text" class="form-control fg-brand-name bg-light" value="${escapeHtml(brandName)}" placeholder="Auto Brand" readonly>
                </td>
                <td>
                    <select name="items[${idx}][style_id]" class="form-select select2 fg-style ${errStyle ? 'is-invalid' : ''}">${styleOpts}</select>
                    <div class="text-danger small fg-err-style">${escapeHtml(errStyle)}</div>
                </td>
                <td>
                    <select name="items[${idx}][size]" class="form-select select2 fg-size ${errSize ? 'is-invalid' : ''}">${sizeOpts}</select>
                    <div class="text-danger small fg-err-size">${escapeHtml(errSize)}</div>
                </td>
                <td>
                    <select name="items[${idx}][sleeve_type]" class="form-select select2 fg-sleeve-type ${errSleeve ? 'is-invalid' : ''}">
                        <option value="FULL" ${sleeve === 'FULL' ? 'selected' : ''}>Full</option>
                        <option value="HALF" ${sleeve === 'HALF' ? 'selected' : ''}>Half</option>
                    </select>
                    <div class="text-danger small fg-err-sleeve-type">${escapeHtml(errSleeve)}</div>
                </td>
                <td>
                    <input type="text" inputmode="numeric" name="items[${idx}][qty_in]" class="form-control fg-qty text-end ${errQty ? 'is-invalid' : ''}" value="${qtyIn}">
                    <div class="text-danger small fg-err-qty">${escapeHtml(errQty)}</div>
                </td>
                <td><input type="number" name="items[${idx}][mrp]" class="form-control fg-mrp text-end" min="0" step="0.01" value="${mrp}"></td>
                <td><input type="number" name="items[${idx}][price]" class="form-control fg-price text-end" min="0" step="0.01" value="${price}"></td>
                <td><select name="items[${idx}][store_location_id]" class="form-select select2 fg-location">${locOpts}</select></td>
                <td>
                    <input type="text" name="items[${idx}][sku]" class="form-control fg-sku bg-light ${errSku ? 'is-invalid' : ''}" value="${escapeHtml(sku)}" placeholder="Auto SKU" readonly>
                    <div class="text-danger small fg-err-sku">${escapeHtml(errSku)}</div>
                </td>
                <td><select name="items[${idx}][uom_id]" class="form-select select2 fg-uom">${uomOpts}</select></td>
                <td><input type="text" name="items[${idx}][remarks]" class="form-control fg-remarks" value="${escapeHtml(remarks)}" placeholder="Remarks"></td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger btn-remove-fg-row p-1"><i class="ri ri-delete-bin-line"></i></button>
                </td>
            </tr>
        `);

        $('#fg_items_tbody').append($row);
        initRowSelect2($row);
        renumberRows();
        calcSummary();
        if (productName) $row.find('.fg-product-name').trigger('blur');
    }

    function autoGenerateSku($row) {
        const sku = computeBarcode($row.find('.fg-art-no').val(), $row.find('.fg-size').val(), $row.find('.fg-sleeve-type').val());
        if (sku) $row.find('.fg-sku').val(sku);
    }

    function fetchPriceAndSku($row) {
        const art = $.trim($row.find('.fg-art-no').val());
        if (!art) return;
        const key = $row.attr('data-index');
        clearTimeout(priceTimers[key]);
        priceTimers[key] = setTimeout(function() {
            $.get("{{ url('fg_stock_taking/get-item-price') }}", {
                art_no: art,
                product_name: $.trim($row.find('.fg-product-name').val()),
                size: $.trim($row.find('.fg-size').val()),
                sleeve: $.trim($row.find('.fg-sleeve-type').val()),
                stock_date: $.trim($('#fg_entry_date').val())
            }, function(res) {
                const $mrp = $row.find('.fg-mrp');
                const $wsp = $row.find('.fg-price');
                if (res?.sku) $row.find('.fg-sku').val(res.sku);
                if (res?.success && res?.found) {
                    if (res.mrp !== undefined) $mrp.val(res.mrp);
                    if (res.wsp || res.unit_price) $wsp.val(res.wsp || res.unit_price);
                    $mrp.prop('readonly', true).addClass('bg-light');
                    $wsp.prop('readonly', true).addClass('bg-light');
                } else {
                    $mrp.prop('readonly', false).removeClass('bg-light');
                    $wsp.prop('readonly', false).removeClass('bg-light');
                }
                calcSummary();
            });
        }, 150);
    }

    function showAutocomplete($input) {
        $activeInput = $input;
        const q = ($input.val() || '').trim().toUpperCase();
        const matches = (!q ? FG_SUGGESTIONS : FG_SUGGESTIONS.filter(c => c.toUpperCase().includes(q))).slice(0, 20);
        const rect = $input[0].getBoundingClientRect();
        if (!matches.length) {
            $('#fg_autocomplete_dropdown')
                .html('<div class="px-3 py-2 text-danger small">No matching item code found</div>')
                .css({ top: rect.bottom + 2 + 'px', left: rect.left + 'px', width: Math.max(rect.width, 220) + 'px' })
                .show();
            return;
        }
        let html = matches.map((c, i) => `<div class="fg-autocomplete-item ${i === 0 ? 'active' : ''}" data-code="${escapeHtml(c)}"><span>${escapeHtml(c)}</span></div>`).join('');
        activeIdx = 0;
        $('#fg_autocomplete_dropdown').html(html).css({ top: rect.bottom + 2 + 'px', left: rect.left + 'px', width: Math.max(rect.width, 220) + 'px' }).show();
    }

    $(document).on('focus input', '.fg-product-name', function() { showAutocomplete($(this)); });
    $(document).on('mousedown', '.fg-autocomplete-item', function(e) {
        e.preventDefault();
        if ($activeInput) {
            $activeInput.val($(this).data('code')).trigger('blur');
        }
        $('#fg_autocomplete_dropdown').hide();
    });
    $(document).on('blur', '.fg-product-name', function() { setTimeout(() => $('#fg_autocomplete_dropdown').hide(), 150); });

    $(document).on('input blur change', '.fg-product-name', function() {
        const $row = $(this).closest('tr');
        const prod = $(this).val().trim().toUpperCase();
        const $err = $row.find('.fg-err-product-name');
        const $style = $row.find('.fg-style');
        const $sleeve = $row.find('.fg-sleeve-type');

        if (prod.includes('/')) {
            $(this).addClass('is-invalid');
            $err.text("Cannot contain '/'. Use 'FS' or 'HS'.");
            return;
        }

        const parts = prod.split('-');
        if (parts.length >= 2) {
            const brandObj = FG_BRANDS.find(b => b.code.toUpperCase() === parts[0].trim() || b.name.toUpperCase() === parts[0].trim());
            if (brandObj) {
                $row.find('.fg-brand-id').val(brandObj.id);
                $row.find('.fg-brand-name').val(brandObj.name);
                $(this).removeClass('is-invalid');
                $err.text('');
            } else {
                $row.find('.fg-brand-id').val('');
                $row.find('.fg-brand-name').val('');
                $(this).addClass('is-invalid');
                $err.text(`Brand code '${parts[0].trim()}' not found in Brands master.`);
            }

            const styleObj = FG_STYLES.find(s => s.code.toUpperCase() === parts[1].trim() || s.style_name.toUpperCase() === parts[1].trim());
            if (styleObj) {
                $style.val(styleObj.id).trigger('change');
                setSelectReadonly($style, true);
                $row.find('.fg-err-style').text('');
            } else {
                setSelectReadonly($style, false);
                if (parts[1].trim()) {
                    $(this).addClass('is-invalid');
                    $err.text(`Style code '${parts[1].trim()}' not found in Styles master.`);
                }
            }
        } else {
            $row.find('.fg-brand-id').val('');
            $row.find('.fg-brand-name').val('');
            setSelectReadonly($style, false);
            if (prod) {
                $(this).addClass('is-invalid');
                $err.text(`Invalid Item Name '${prod}'. Select from dropdown (e.g. CF-PRT-FS).`);
            } else {
                $(this).removeClass('is-invalid');
                $err.text('');
            }
        }

        if (prod.endsWith('-FS') || prod.endsWith(' FS')) {
            $sleeve.val('FULL').trigger('change');
            setSelectReadonly($sleeve, true);
        } else if (prod.endsWith('-HS') || prod.endsWith(' HS')) {
            $sleeve.val('HALF').trigger('change');
            setSelectReadonly($sleeve, true);
        } else {
            setSelectReadonly($sleeve, false);
            if (prod && parts.length >= 2 && !$err.text()) {
                $(this).addClass('is-invalid');
                $err.text(`Item Name '${prod}' must end with '-FS' or '-HS' (e.g. CF-PRT-FS).`);
            }
        }

        applyArtRangeValidation($row);
        autoGenerateSku($row);
        fetchPriceAndSku($row);
    });

    $(document).on('input blur', '.fg-art-no', function() {
        const $row = $(this).closest('tr');
        applyArtRangeValidation($row);
        autoGenerateSku($row);
        fetchPriceAndSku($row);
    });

    $(document).on('change', '.fg-size, .fg-sleeve-type', function() {
        const $row = $(this).closest('tr');
        autoGenerateSku($row);
        fetchPriceAndSku($row);
    });

    $(document).on('input', '.fg-qty', function() {
        const cleaned = this.value.replace(/[^0-9]/g, '');
        if (this.value !== cleaned) this.value = cleaned;
        calcSummary();
    });
    $(document).on('input change', '.fg-price, .fg-mrp', calcSummary);

    $('#btn_fg_add_row').on('click', () => addRow());
    $('#btn_fg_duplicate_last').on('click', function() {
        const $last = $('#fg_items_tbody tr').last();
        if (!$last.length) { addRow(); return; }
        addRow({
            product_name: $last.find('.fg-product-name').val(),
            art_no: $last.find('.fg-art-no').val(),
            brand_id: $last.find('.fg-brand-id').val(),
            brand_name: $last.find('.fg-brand-name').val(),
            style_id: $last.find('.fg-style').val(),
            size: $last.find('.fg-size').val(),
            sleeve_type: $last.find('.fg-sleeve-type').val(),
            qty_in: $last.find('.fg-qty').val(),
            mrp: $last.find('.fg-mrp').val(),
            price: $last.find('.fg-price').val(),
            store_location_id: $last.find('.fg-location').val(),
            uom_id: $last.find('.fg-uom').val(),
            sku: $last.find('.fg-sku').val(),
            remarks: $last.find('.fg-remarks').val()
        });
    });

    $(document).on('click', '.btn-remove-fg-row', function() {
        const $tbody = $('#fg_items_tbody');
        if ($tbody.find('tr').length <= 1) {
            $tbody.find('input').val('');
            $tbody.find('.fg-qty').val('1');
            $tbody.find('.fg-mrp, .fg-price').val('0.00').prop('readonly', false).removeClass('bg-light');
        } else {
            $(this).closest('tr').remove();
            renumberRows();
        }
        calcSummary();
    });

    $('#form_fg_stock_entry').on('submit', function(e) {
        let hasError = false;
        if (!$('#fg_warehouse_id').val() || !$('#fg_store_type_id').val() || !$.trim($('#fg_entry_date').val())) {
            hasError = true;
        }
        $('#fg_items_tbody tr').each(function() {
            const $r = $(this);
            const prod = $.trim($r.find('.fg-product-name').val());
            const art = $.trim($r.find('.fg-art-no').val());
            const qty = parseInt($r.find('.fg-qty').val(), 10);
            const sku = $.trim($r.find('.fg-sku').val());
            if (!prod) { $r.find('.fg-product-name').addClass('is-invalid'); $r.find('.fg-err-product-name').text('Item Name is required.'); hasError = true; }
            if (!art) { $r.find('.fg-art-no').addClass('is-invalid'); $r.find('.fg-err-art-no').text('Art No is required.'); hasError = true; }
            else if (!applyArtRangeValidation($r)) { hasError = true; }
            if (!qty || qty < 1) { $r.find('.fg-qty').addClass('is-invalid'); $r.find('.fg-err-qty').text('Qty In must be >= 1.'); hasError = true; }
            if (!sku) { $r.find('.fg-sku').addClass('is-invalid'); $r.find('.fg-err-sku').text('SKU is required.'); hasError = true; }
            if ($r.find('.is-invalid').length) hasError = true;
        });
        if (hasError) {
            e.preventDefault();
            const $first = $('.is-invalid').first();
            if ($first.length) $first[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });

    $(document).on('keydown', function(e) {
        if (e.altKey && !e.ctrlKey && !e.shiftKey && (e.key === 'a' || e.key === 'A')) {
            e.preventDefault();
            addRow();
            $('#fg_items_tbody tr').last().find('.fg-product-name').focus();
        }
    });

    if (OLD_ITEMS && Object.keys(OLD_ITEMS).length) {
        Object.keys(OLD_ITEMS).forEach(k => addRow(OLD_ITEMS[k], parseInt(k, 10)));
    } else {
        addRow();
    }
});
</script>
@endsection
