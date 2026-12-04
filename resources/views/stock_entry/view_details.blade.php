@extends('layouts.common')
@section('title', 'View Stock Entry - ' . env('WEBSITE_NAME'))
@section('content')
    <div class="container-xxl section-padding">
        <div class="row">
            <div class="col-lg-12">
                <div class="table-header-box">
                    <h4>View Stock Entry - {{ $stockEntry->stock_entry_no }}</h4>
                    <a href="{{ url('stock_entries') }}" class="btn btn-outline-secondary"><i class="ri ri-arrow-left-line back-arrow"></i>Back</a>
                </div>
                <div class="card detail-card">
                    <div class="card-body">
                        <div class="row g-4">
                            @php
                                $itemId = request('item_id');
                                $firstItem = null;
                                if ($itemId) {
                                    $firstItem = $stockEntry->stockEntryItems->where('id', $itemId)->first();
                                }
                                if (!$firstItem) {
                                    $firstItem = $stockEntry->stockEntryItems->first();
                                }

                                $totalQtyIn = $stockEntry->stockEntryItems->sum('qty_in');
                                $totalQtyOut = $stockEntry->stockEntryItems->sum('qty_out');
                                $entryTypeNorm = strtolower(trim((string)$stockEntry->entry_type));
                                $isRawMaterial = in_array($entryTypeNorm, ['raw material', 'raw_material']);
                                $isFinishedGoods = in_array($entryTypeNorm, ['finished goods', 'finished_goods'])
                                    || ($entryTypeNorm === 'stock conversion' && $stockEntry->stockEntryItems->contains('stock_type', 'finished_goods'));
                                $isFgOutConversion = ($entryTypeNorm === 'stock conversion' && (float)$totalQtyOut > 0 && (float)$totalQtyIn <= 0);
                            @endphp

                            @if($isRawMaterial)
                            <div class="col-md-4">
                                <label class="detail-title">Stock Entry No: </label>
                                <div class="text-muted">{{ $stockEntry->stock_entry_no }}</div>
                            </div>
                            @endif

                            <div class="col-md-4">
                                <label class="detail-title">Stock Date:</label>
                                <div class="text-muted">{{ $stockEntry->stock_date->format('d-m-Y') }}</div>
                            </div>

                            @if($isRawMaterial && $stockEntry->grnEntry)
                            <div class="col-md-4">
                                <label class="detail-title">GRN Number:</label>
                                <div class="text-muted">{{ $stockEntry->grnEntry->grn_number }}</div>
                            </div>
                            @elseif($isRawMaterial && ($stockEntry->productionReceipt || $stockEntry->reference_document))
                            <div class="col-md-4">
                                <label class="detail-title">Reference / Job Card:</label>
                                <div class="text-muted">{{ ($stockEntry->productionReceipt && $stockEntry->productionReceipt->jobCard) ? $stockEntry->productionReceipt->jobCard->job_card_no : ($stockEntry->reference_document ?? '-') }}</div>
                            </div>
                            @elseif($isFinishedGoods)
                            <div class="col-md-4">
                                <label class="detail-title">Job Card Number:</label>
                                <div class="text-muted">
                                    {{ ($stockEntry->productionReceipt && $stockEntry->productionReceipt->jobCard) ? $stockEntry->productionReceipt->jobCard->job_card_no : '-' }}
                                </div>
                            </div>
                            @endif

                            <div class="col-md-4">
                                <label class="detail-title">Entry Type:</label>
                                <div class="text-muted">{{ $stockEntry->entry_type ?? '-' }}</div>
                            </div>

                            @if($isFinishedGoods && !$itemId)
                            <div class="col-md-12 mt-4">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h5 class="mb-0">Stock Entry Items ({{ $stockEntry->stockEntryItems->count() }} Items)</h5>
                                    <input type="text" id="fg_details_search" class="form-control form-control-sm" style="width: 260px;" placeholder="Search Art No / SKU / Size / Item...">
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-hover" id="fg_details_table">
                                        <thead class="bg-light">
                                            <tr>
                                                <th>#</th>
                                                <th>Item Code</th>
                                                <th>Art No</th>
                                                <th>Fabric Type</th>
                                                <th>Sleeve</th>
                                                <th>Size</th>
                                                <th>SKU / Barcode</th>
                                                <th>Location</th>
                                                <th>UOM</th>
                                                <th>{{ $isFgOutConversion ? 'Qty Out' : 'Qty In' }}</th>
                                                <th>Unit Price</th>
                                                <th>Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @php $fgGrandTotal = 0; @endphp
                                            @foreach($stockEntry->stockEntryItems as $idx => $item)
                                                @php
                                                    $fType = $item->fabricType->fabric_type ?? ($stockEntry->productionReceipt?->jobCard?->fabricType?->fabric_type ?? '-');
                                                    $rowQty = $isFgOutConversion ? (float)$item->qty_out : (float)$item->qty_in;
                                                    $rowVal = ($item->price > 0 && $rowQty > 0) ? ($item->price * $rowQty) : 0;
                                                    $fgGrandTotal += $rowVal;
                                                @endphp
                                                <tr>
                                                    <td>{{ $idx + 1 }}</td>
                                                    <td>{{ $item->finished_item_code ?: '-' }}</td>
                                                    <td><span class="badge bg-label-primary">{{ $item->art_no ?: '-' }}</span></td>
                                                    <td>{{ $fType ?: '-' }}</td>
                                                    <td>{{ $item->sleeve_type ?: '-' }}</td>
                                                    <td>{{ $item->size ?: '-' }}</td>
                                                    <td>{{ $item->sku ?: ($item->barcode ?: '-') }}</td>
                                                    <td>{{ $item->storeLocation->store_location ?? '-' }}</td>
                                                    <td>{{ $item->uom->uom_code ?? 'PCS' }}</td>
                                                    <td class="{{ $isFgOutConversion ? 'text-danger' : 'text-success' }} fw-bold">{{ $isFgOutConversion ? '-' : '+' }}{{ number_format($rowQty, 2) }}</td>
                                                    <td>{{ $item->price > 0 ? '₹' . number_format($item->price, 2) : '-' }}</td>
                                                    <td>{{ $rowVal > 0 ? '₹' . number_format($rowVal, 2) : '-' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                        <tfoot class="bg-light">
                                            <tr>
                                                <th colspan="9" class="text-end">Total:</th>
                                                <th class="{{ $isFgOutConversion ? 'text-danger' : 'text-success' }} fw-bold">{{ $isFgOutConversion ? '-' : '+' }}{{ number_format((float)($isFgOutConversion ? $totalQtyOut : $totalQtyIn), 2) }}</th>
                                                <th></th>
                                                <th class="fw-bold">{{ $fgGrandTotal > 0 ? '₹' . number_format($fgGrandTotal, 2) : '-' }}</th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                            <script>
                                document.addEventListener('DOMContentLoaded', function() {
                                    var searchEl = document.getElementById('fg_details_search');
                                    if (searchEl) {
                                        searchEl.addEventListener('input', function() {
                                            var term = this.value.toLowerCase();
                                            var rows = document.querySelectorAll('#fg_details_table tbody tr');
                                            rows.forEach(function(row) {
                                                row.style.display = row.textContent.toLowerCase().indexOf(term) !== -1 ? '' : 'none';
                                            });
                                        });
                                    }
                                });
                            </script>
                            @elseif($isRawMaterial)
                            @php
                                $hasStoreLocation = $stockEntry->stockEntryItems->contains(function ($item) {
                                    return !empty($item->store_location_id) || (!empty($item->grnEntryItem) && !empty($item->grnEntryItem->store_location_id));
                                });
                            @endphp
                            <div class="col-md-12 mt-4">
                                <h5>Stock Entry Items</h5>
                                <div class="table-responsive">
                                    <table class="table table-bordered">
                                        <thead class="bg-light">
                                            <tr>
                                                <th>Material Name</th>
                                                <th>Art No</th>
                                                <th>Store Category</th>
                                                <th>Style</th>
                                                @if($hasStoreLocation)
                                                <th>Store Location</th>
                                                @endif
                                                <th>UOM</th>
                                                <th>{{ $isFgOutConversion ? 'Qty Out' : 'Qty In' }}</th>
                                                <th>Unit Price</th>
                                                <th>Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($stockEntry->stockEntryItems as $item)
                                            <tr>
                                                <td>{{ $item->rawMaterial->name ?? ($item->finished_item_code ?: '-') }}</td>
                                                <td><span class="badge bg-label-primary">{{ $item->art_no ?: ($item->grnEntryItem->art_no ?? '-') }}</span></td>
                                                <td>{{ $item->storeCategory->category_name ?? ($item->rawMaterial->storeCategory->category_name ?? '-') }}{{ ($item->storeCategory && $item->storeCategory->code) ? ' (' . $item->storeCategory->code . ')' : '' }}</td>
                                                <td>{{ $item->style->style_name ?? $item->grnEntryItem->purchaseInvoiceItem->style->style_name ?? $item->grnEntryItem->purchaseInvoiceItem->purchaseOrderItem->style->style_name ?? '-' }}</td>
                                                @if($hasStoreLocation)
                                                <td>{{ $item->storeLocation->store_location ?? ($item->grnEntryItem->storeLocation->store_location ?? '-') }}</td>
                                                @endif
                                                <td>{{ $item->uom->uom_code ?? '-' }}</td>
                                                <td class="text-success fw-bold">+{{ floatval($item->qty_in) }}</td>
                                                <td>{{ $item->price > 0 ? '₹' . number_format($item->price, 2) : '-' }}</td>
                                                <td>{{ $item->price > 0 && $item->qty_in > 0 ? '₹' . number_format($item->price * $item->qty_in, 2) : '-' }}</td>
                                            </tr>
                                            @endforeach
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                 <th colspan="{{ $hasStoreLocation ? 6 : 5 }}" class="text-end">Total:</th>
                                                <th class="text-success fw-bold">+{{ floatval($totalQtyIn) }}</th>
                                                <th></th>
                                                <th></th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                            @else
                                @if($firstItem)
                                    @php
                                        $fabricType = $firstItem->fabricType ? $firstItem->fabricType->fabric_type : null;
                                        if (!$fabricType && $stockEntry->productionReceipt && $stockEntry->productionReceipt->jobCard) {
                                            $fabricType = $stockEntry->productionReceipt->jobCard->fabricType->fabric_type ?? null;
                                        }
                                        $fabricType = $fabricType ?? '-';
                                        $colorName = $firstItem->color ? $firstItem->color->color_name : '-';
                                        $qrString = ($firstItem->sku ?? '-') . " | " .
                                            ($firstItem->item->name ?? '-') . " | " .
                                            $fabricType . " | " .
                                            ($firstItem->size ?? '-') . " | " .
                                            $colorName . " | " .
                                            ($firstItem->sleeve_type ?? '-') . " | Qty: " .
                                            floatval($firstItem->qty_in);
                                    @endphp
                                        <div class="col-md-12 mt-4">
                                            <div class="card shadow-none border bg-light bg-opacity-25 rounded-3">
                                                <div class="card-body p-4">
                                                    <div class="row align-items-center">
                                                        <div class="col-md-3 text-center border-end pe-md-5">
                                                            @if($firstItem->sku)
                                                                <div class="p-3 border rounded bg-white shadow-sm d-inline-block mb-2">
                                                                    {!! \QrCode::size(120)->generate($qrString) !!}
                                                                </div>
                                                                <div class="fw-bold text-primary fs-5">{{ $firstItem->sku }}</div>
                                                                <div class="text-muted small mb-3">Sequential SKU</div>
                                                                {{-- @if($firstItem->sku)
                                                                <a href="{{ url('labels/print/' . $firstItem->id) }}" target="_blank"
                                                                    class="btn btn-primary btn-sm px-3 py-1 shadow-sm d-inline-flex align-items-center gap-1">
                                                                    <i class="ri ri-printer-line"></i> Print Label
                                                                </a>
                                                                @endif --}}
                                                            @else
                                                                <div class="text-muted italic">No SKU Assigned</div>
                                                            @endif
                                                        </div>
                                                        <div class="col-md-9 ps-md-4 py-3">
                                                            <h4 class="text-primary fw-bold mb-1">
                                                                @if($isFinishedGoods)
                                                                    {{ $firstItem->finished_item_code ?? '-' }}
                                                                @else
                                                                    {{ $firstItem->item->name ?? ($firstItem->rawMaterial->name ?? '-') }}
                                                                @endif
                                                            </h4>
                                                            @if(!$isFinishedGoods)
                                                                <div class="text-muted small mb-3">{{ $firstItem->item->code ?? ($firstItem->rawMaterial->code ?? '-') }}</div>
                                                            @endif
                                                            <div class="row g-3">
                                                                <div class="col-sm-4">
                                                                    <label class="detail-title d-block mb-1 text-uppercase ls-1 small fw-bold">Product SKU</label>
                                                                    <span class="text-dark fw-medium fs-6">{{ $firstItem->sku ?? '-' }}</span>
                                                                </div>
                                                                <div class="col-sm-4">
                                                                    <label class="detail-title d-block mb-1 text-uppercase ls-1 small fw-bold">Art No</label>
                                                                    <span class="text-dark fw-medium fs-6">{{ $firstItem->art_no ?? '-' }}</span>
                                                                </div>
                                                                <div class="col-sm-4">
                                                                    <label class="detail-title d-block mb-1 text-uppercase ls-1 small fw-bold">Style</label>
                                                                    <span class="text-dark fw-medium fs-6">{{ $firstItem->style->style_name ?? '-' }}</span>
                                                                </div>
                                                                <div class="col-sm-4">
                                                                    <label class="detail-title d-block mb-1 text-uppercase ls-1 small fw-bold">Fabric / Sleeve</label>
                                                                    <span class="text-dark fw-medium fs-6">
                                                                        {{ $fabricType }} / 
                                                                        {{ $firstItem->sleeve_type ?? '-' }}
                                                                    </span>
                                                                </div>
                                                                <div class="col-sm-4">
                                                                    <label class="detail-title d-block mb-1 text-uppercase ls-1 small fw-bold">Size / Color</label>
                                                                    <span class="text-dark fw-bold fs-6">{{ $firstItem->size ?? '-' }}</span>
                                                                    <span class="text-muted ms-1">({{ $firstItem->color->color_name ?? '-' }})</span>
                                                                </div>
                                                                <div class="col-sm-4">
                                                                    <label class="detail-title d-block mb-1 text-uppercase ls-1 small fw-bold">Store Type</label>
                                                                    <span class="text-primary fw-bold fs-6">{{ $firstItem->storeType->store_type_name ?? ($stockEntry->storeType->store_type_name ?? ($stockEntry->productionReceipt->storeType->store_type_name ?? '-')) }}</span>
                                                                </div>
                                                                <div class="col-sm-4">
                                                                    <label class="detail-title d-block mb-1 text-uppercase ls-1 small fw-bold">Store Location</label>
                                                                    <span class="text-dark fw-medium fs-6">{{ $firstItem->storeLocation->store_location ?? ($firstItem->grnEntryItem->storeLocation->store_location ?? '-') }}</span>
                                                                </div>
                                                                @if($stockEntry->warehouse || ($firstItem && $firstItem->warehouse))
                                                                <div class="col-sm-4">
                                                                    <label class="detail-title d-block mb-1 text-uppercase ls-1 small fw-bold">Warehouse</label>
                                                                    <span class="text-dark fw-medium fs-6">{{ $firstItem->warehouse->warehouse_name ?? ($stockEntry->warehouse->warehouse_name ?? '-') }}</span>
                                                                </div>
                                                                @endif
                                                                <div class="col-sm-4">
                                                                    <label class="detail-title d-block mb-1 text-uppercase ls-1 small fw-bold">Quantity</label>
                                                                    <span class="text-success fw-bold fs-5">+{{ floatval($firstItem->qty_in) }} <small class="text-muted fs-6 fw-normal">{{ $firstItem->uom->uom_code ?? 'PCS' }}</small></span>
                                                                </div>
                                                                <div class="col-sm-4">
                                                                    <label class="detail-title d-block mb-1 text-uppercase ls-1 small fw-bold">Unit Price</label>
                                                                    <span class="text-dark fw-bold fs-5">{{ $firstItem->price > 0 ? '₹' . number_format($firstItem->price, 2) : '-' }}</span>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        {{-- <div class="col-md-3 text-md-end pt-3 pt-md-0">
                                                            @if($firstItem->sku)
                                                                <a href="{{ url('labels/print/' . $firstItem->id) }}" target="_blank" class="btn btn-primary px-4 py-2 shadow-sm d-flex align-items-center justify-content-center gap-2">
                                                                    <i class="ri-printer-line fs-5"></i> Print Label
                                                                </a>
                                                            @endif
                                                        </div> --}}
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                @else
                                <div class="col-md-12 text-center py-5">
                                    <div class="text-muted">No finished goods items found in this entry.</div>
                                </div>
                                @endif
                            @endif

                            <div class="col-md-4">
                                <label class="detail-title">Remarks:</label>
                                <div class="text-muted">{{ $stockEntry->remarks ?? '-' }}</div>
                            </div>

                            @if($isRawMaterial)
                            <div class="col-md-4">
                                <label class="detail-title">Reference Document:</label>
                                <div class="text-muted">
                                    @if($stockEntry->reference_document)
                                        @php
                                            $refDoc = $stockEntry->reference_document;
                                            $filePath = public_path('uploads/stock_entries/' . $refDoc);
                                            $hasPhysicalFile = file_exists($filePath) && !is_dir($filePath);
                                            $ext = pathinfo($refDoc, PATHINFO_EXTENSION);
                                            $isImage = in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                                            $fileUrl = url('uploads/stock_entries/' . $refDoc);
                                            $pr = $stockEntry->productionReceipt ?: \App\Models\ProductionReceipt::where('receipt_no', $refDoc)->first();
                                            $isCanvasAccessories = false;
                                            if ($pr && $pr->jobCard && $pr->jobCard->brand && in_array(strtoupper(trim($pr->jobCard->brand->brand_name)), ['CANVAS ACCESSORIES', 'CANVAS ACCESSORIES (CAS)'])) {
                                                $isCanvasAccessories = true;
                                            }
                                            if (!$isCanvasAccessories && (str_contains(strtoupper($refDoc), 'CAS') || str_contains(strtoupper($refDoc), 'CANVAS'))) {
                                                $isCanvasAccessories = true;
                                            }
                                        @endphp
                                        @if($hasPhysicalFile)
                                            <div class="d-inline-flex align-items-center border rounded shadow-sm p-1 bg-white">
                                                @if($isImage)
                                                    <img src="{{ $fileUrl }}" class="rounded cursor-pointer shadow-sm view-image border" data-image="{{ $fileUrl }}" width="50" height="50" style="object-fit: cover;" alt="Reference">
                                                @else
                                                    <a href="{{ $fileUrl }}" target="_blank" class="text-decoration-none d-flex align-items-center px-2 py-1">
                                                        @if(strtolower($ext) == 'pdf')
                                                            <i class="ri ri-file-pdf-fill text-danger fs-3"></i>
                                                        @else
                                                            <i class="ri ri-file-text-fill text-primary fs-3"></i>
                                                        @endif
                                                        <div class="ms-2">
                                                            <div class="fw-bold text-dark small text-uppercase">{{ $ext ?: 'File' }} Document</div>
                                                            <div class="text-muted small" style="font-size: 10px;">Click to view file</div>
                                                        </div>
                                                    </a>
                                                @endif
                                            </div>
                                        @elseif($isCanvasAccessories)
                                            <span class="text-muted">{{ $refDoc }}</span>
                                        @elseif($pr)
                                            <a href="{{ url('production_receipts/view/' . $pr->id) }}" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1 d-inline-flex align-items-center" title="View Production Receipt">
                                                <i class="ri ri-receipt-line me-1"></i> {{ $pr->receipt_no }} (View Receipt)
                                            </a>
                                        @else
                                            <span class="text-muted">{{ $refDoc }}</span>
                                        @endif
                                    @else
                                        <span class="text-muted small">No document attached</span>
                                    @endif
                                </div>
                            </div>
                            @endif

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection