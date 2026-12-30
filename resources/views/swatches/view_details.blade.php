@extends('layouts.common')
@section('title', 'View Swatch - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            @php
                $firstItem = $swatch->items->first();
                $firstArtNo = $firstItem->art_no ?? '';
                $swatchCount = max(1, (int) ($firstItem->no_of_swatches ?? 1));
            @endphp
            <div class="table-header-box mb-4">
                <h4>Swatch Details ({{ $swatch->swatch_no }})</h4>
                <div class="d-flex gap-2 flex-wrap">
                    @if(!empty($firstArtNo))
                    <button type="button" class="btn btn-primary" id="generateBarcodeBtn" data-art-no="{{ $firstArtNo }}" data-swatch-no="{{ $swatch->swatch_no }}">
                        <i class="ri ri-barcode-line me-1"></i> Generate Barcode
                    </button>
                    @endif
                    <a href="{{ url('swatches/add/' . $swatch->id) }}" class="btn btn-outline-primary">
                        <i class="ri ri-edit-box-line me-1"></i> Edit
                    </a>
                    <a href="{{ url('swatches/issue/' . $swatch->id) }}" class="btn btn-outline-info">
                        <i class="ri ri-list-check-2 me-1"></i> Issue
                    </a>
                    <a href="{{ url('swatches/return/' . $swatch->id) }}" class="btn btn-outline-warning">
                        <i class="ri ri-arrow-go-back-line me-1"></i> Return
                    </a>
                    <a href="{{ url('swatches') }}" class="btn btn-secondary">
                        <i class="ri ri-arrow-left-line me-1"></i> Back
                    </a>
                </div>
            </div>

            {{-- 1. COMMON HEADER DETAILS --}}
            <div class="card mb-4">
                <div class="card-body">
                    <div class="card-header-box mb-3">
                        <h5 class="mb-0">Swatch Information</h5>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <small class="text-muted d-block">Swatch No.</small>
                            <strong>{{ $swatch->swatch_no }}</strong>
                        </div>
                        <div class="col-md-3">
                            <small class="text-muted d-block">Season / Swatch Name</small>
                            <strong>
                                @if($swatch->season)
                                    {{ $swatch->season->swatch_name }}{{ !empty($swatch->season->season_code) ? ' - ' . $swatch->season->season_code : '' }}{{ !empty($swatch->season->name) ? ' (' . $swatch->season->name . ')' : '' }}
                                @else
                                    {{ $swatch->season_code ?? '-' }}
                                @endif
                            </strong>
                        </div>
                        <div class="col-md-3">
                            <small class="text-muted d-block">Brand</small>
                            <strong>{{ $swatch->brand->brand_name ?? '-' }}</strong>
                        </div>
                        <div class="col-md-3">
                            <small class="text-muted d-block">Status</small>
                            <span class="badge bg-label-primary">{{ $swatch->status ?? 'Registered' }}</span>
                        </div>
                        <div class="col-md-3">
                            <small class="text-muted d-block">Issued By</small>
                            <strong>{{ $swatch->issuer->name ?? '-' }}</strong>
                        </div>
                        <div class="col-md-3">
                            <small class="text-muted d-block">Assigned Sales Executive</small>
                            <strong>{{ $swatch->receiver ? ($swatch->receiver->name . (!empty($swatch->receiver->code) ? ' (' . $swatch->receiver->code . ')' : '')) : '-' }}</strong>
                        </div>
                        <div class="col-md-3">
                            <small class="text-muted d-block">Issue Date</small>
                            <strong>{{ $swatch->issue_date ? $swatch->issue_date->format('d-m-Y') : '-' }}</strong>
                        </div>
                        <div class="col-md-3">
                            <small class="text-muted d-block">Expected Return Date</small>
                            <strong>{{ $swatch->expected_return_date ? $swatch->expected_return_date->format('d-m-Y') : '-' }}</strong>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 2. ITEM DETAILS --}}
            <div class="card mb-4">
                <div class="card-body">
                    <div class="card-header-box mb-3">
                        <h5 class="mb-0">Item Details</h5>
                    </div>
                    <div class="table-responsive text-nowrap">
                        <table class="table table-bordered align-middle">
                            <thead class="table-primary">
                                <tr>
                                    <th>#</th>
                                    <th>Art No</th>
                                    <th>Style</th>
                                    <th>MRP (₹)</th>
                                    <th>Sizes</th>
                                    <th>Sleeve</th>
                                    <th>Material Name</th>
                                    <th>No. of Swatches</th>
                                    <th>Sample Shirts</th>
                                    <th>Fabric Stock (Mtrs)</th>
                                    <th>Consumption / Shirt</th>
                                    <th>Est. Shirt Qty</th>
                                    <th>Size &amp; Sleeve Breakdown</th>
                                    <th>Files</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($swatch->items as $idx => $item)
                                    <tr>
                                        <td>{{ $idx + 1 }}</td>
                                        <td><strong>{{ $item->art_no }}</strong></td>
                                        <td>{{ $item->style->style_name ?? '-' }}</td>
                                        <td>₹{{ number_format((float)$item->mrp, 2) }}</td>
                                        <td>{{ $item->sizeRatio->size ?? '-' }}</td>
                                        <td>{{ $item->sleeve ?? '-' }}</td>
                                        <td>{{ $item->material_name ?? '-' }}</td>
                                        <td>{{ $item->no_of_swatches }}</td>
                                        <td>{{ $item->no_of_sample_shirts }}</td>
                                        <td>{{ number_format((float)$item->fabric_stock, 2) }}</td>
                                        <td>{{ number_format((float)$item->fabric_consumption, 3) }}</td>
                                        <td><strong>{{ $item->est_shirts }} pcs</strong></td>
                                        <td>
                                            @if(!empty($item->variant_qtys) && is_array($item->variant_qtys))
                                                <div class="d-flex flex-wrap gap-1" style="max-width: 260px; white-space: normal;">
                                                    @foreach($item->variant_qtys as $key => $qty)
                                                        @if((int)$qty > 0)
                                                            <span class="badge bg-label-info">{{ str_replace('_', ' ', $key) }}: {{ $qty }}</span>
                                                        @endif
                                                    @endforeach
                                                </div>
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td>
                                            @if(!empty($item->files) && is_array($item->files))
                                                @foreach($item->files as $fIdx => $filePath)
                                                    @php
                                                        $itemFileUrl = \Illuminate\Support\Str::startsWith($filePath, 'uploads/')
                                                            ? asset($filePath)
                                                            : url('swatches/file/' . ltrim($filePath, '/'));
                                                    @endphp
                                                    <a href="{{ $itemFileUrl }}" target="_blank" class="badge bg-label-primary text-decoration-none me-1">
                                                        <i class="ri ri-file-line"></i> File {{ $fIdx + 1 }}
                                                    </a>
                                                @endforeach
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td><span class="badge bg-label-secondary">{{ $item->status }}</span></td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="15" class="text-center text-muted py-4">No items found.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- 3. ACKNOWLEDGEMENT & RETURN SUMMARY --}}
            @php
                $meta = json_decode($swatch->remarks ?? '{}', true);
                if (!is_array($meta)) $meta = [];
                $returnInfo = $meta['return'] ?? null;
            @endphp
            @if(!empty($swatch->signature_file) || !empty($returnInfo))
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box mb-3">
                            <h5 class="mb-0">Acknowledgement &amp; Return Summary</h5>
                        </div>
                        <div class="row g-4">
                            @if(!empty($swatch->signature_file))
                                @php
                                    $sigViewUrl = \Illuminate\Support\Str::startsWith($swatch->signature_file, 'uploads/')
                                        ? asset($swatch->signature_file)
                                        : url('swatches/file/' . ltrim($swatch->signature_file, '/'));
                                @endphp
                                <div class="col-md-6">
                                    <small class="text-muted d-block mb-2">Sales Handover Signature / File</small>
                                    @if(\Illuminate\Support\Str::endsWith(strtolower($swatch->signature_file), '.pdf'))
                                        <a href="{{ $sigViewUrl }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                            <i class="ri ri-file-pdf-line me-1"></i> Open Signed PDF
                                        </a>
                                    @else
                                        <a href="{{ $sigViewUrl }}" target="_blank">
                                            <img src="{{ $sigViewUrl }}" alt="Handover Signature" style="max-height: 90px; border: 1px solid #e4e1ee; border-radius: 6px; padding: 4px; background: #fff;">
                                        </a>
                                    @endif
                                </div>
                            @endif

                            @if(!empty($returnInfo))
                                <div class="col-md-6">
                                    <small class="text-muted d-block mb-2">Return Details</small>
                                    <div class="p-3 border rounded bg-light">
                                        <div><strong>Return Date:</strong> {{ !empty($returnInfo['return_date']) ? date('d-m-Y', strtotime($returnInfo['return_date'])) : '-' }}</div>
                                        <div><strong>Condition:</strong> {{ $returnInfo['condition'] ?? '-' }}</div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- Barcode / QR Modal --}}
@if(!empty($firstArtNo))
@php
    $fsQrSvg = QrCode::size(40)->margin(0)->generate($swatch->swatch_no . ' FS-1 ' . $firstArtNo);
    $hsQrSvg = QrCode::size(40)->margin(0)->generate($swatch->swatch_no . ' HS-1 ' . $firstArtNo);
    $fsChunks = array_chunk(range(1, $swatchCount), 4);
    $hsChunks = array_chunk(range(1, $swatchCount), 4);
@endphp
<div class="modal fade" id="barcodeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="ri ri-qr-code-line me-2"></i> Swatch QR Stickers ({{ $firstArtNo }} &times; {{ $swatchCount }})</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center py-4" style="overflow-x: auto;">
                <div id="barcodePrintArea" class="d-inline-block text-start">
                    {{-- FS-1 Rows (3 stickers per 100mm x 40mm row) --}}
                    @foreach($fsChunks as $chunk)
                        <div class="qr-stickers-row">
                            @foreach($chunk as $s)
                                <div class="qr-sticker-card">
                                    <div class="qr-art-top">{{ $swatch->swatch_no }}</div>
                                    <div class="qr-sleeve-lbl">FS-1</div>
                                    <div class="qr-code-box">{!! $fsQrSvg !!}</div>
                                    <div class="qr-art-bottom">{{ $firstArtNo }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach

                    {{-- HS-1 Rows (3 stickers per 100mm x 40mm row) --}}
                    @foreach($hsChunks as $chunk)
                        <div class="qr-stickers-row">
                            @foreach($chunk as $s)
                                <div class="qr-sticker-card">
                                    <div class="qr-art-top">{{ $swatch->swatch_no }}</div>
                                    <div class="qr-sleeve-lbl">HS-1</div>
                                    <div class="qr-code-box">{!! $hsQrSvg !!}</div>
                                    <div class="qr-art-bottom">{{ $firstArtNo }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" id="printBarcodeBtn">
                    <i class="ri ri-printer-line me-1"></i> Print
                </button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@section('scripts')
<style>
    .qr-stickers-row {
        width: 100mm;
        height: 20mm;
        padding: 0 1mm;
        display: flex;
        gap: 1.3mm;
        justify-content: flex-start;
        align-items: center;
        flex-wrap: nowrap;
        margin-bottom: 8px;
        box-sizing: border-box;
    }
    .qr-sticker-card {
        width: 23.5mm;
        height: 20mm;
        border: 1px dashed #cbd5e1;
        border-radius: 2px;
        padding: 1mm;
        background: #ffffff;
        color: #000000;
        text-align: center;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: space-between;
        box-sizing: border-box;
        flex-shrink: 0;
    }
    .qr-art-top {
        font-size: 5.5pt;
        font-weight: 700;
        line-height: 1.05;
        word-break: break-all;
    }
    .qr-sleeve-lbl {
        font-size: 5.5pt;
        font-weight: 700;
        line-height: 1.05;
    }
    .qr-code-box svg {
        width: 10.5mm;
        height: 10.5mm;
        display: block;
    }
    .qr-art-bottom {
        font-size: 5pt;
        font-weight: 600;
        line-height: 1.05;
        word-break: break-all;
    }
</style>
<script>
    $(function () {
        $('#generateBarcodeBtn').on('click', function () {
            const modal = new bootstrap.Modal(document.getElementById('barcodeModal'));
            modal.show();
        });

        $('#printBarcodeBtn').on('click', function () {
            const content = document.getElementById('barcodePrintArea').innerHTML;

            let existingFrame = document.getElementById('swatchQrPrintFrame');
            if (existingFrame) existingFrame.remove();

            const iframe = document.createElement('iframe');
            iframe.id = 'swatchQrPrintFrame';
            iframe.style.position = 'fixed';
            iframe.style.right = '0';
            iframe.style.bottom = '0';
            iframe.style.width = '0';
            iframe.style.height = '0';
            iframe.style.border = '0';
            document.body.appendChild(iframe);

            const doc = iframe.contentWindow.document;
            doc.open();
            doc.write(`
                <html>
                <head>
                    <title>Print Swatch QR Stickers</title>
                    <style>
                        @page { size: 100mm 20mm; margin: 0; }
                        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
                        html, body { width: 100mm; margin: 0; padding: 0; font-family: Arial, Helvetica, sans-serif; background: #fff; color: #000; }
                        .qr-stickers-row {
                            width: 100mm;
                            height: 20mm;
                            padding: 0 1mm;
                            display: flex;
                            gap: 1.3mm;
                            justify-content: flex-start;
                            align-items: center;
                            flex-wrap: nowrap;
                            page-break-after: always;
                            break-after: page;
                        }
                        .qr-stickers-row:last-child {
                            page-break-after: auto;
                            break-after: auto;
                        }
                        .qr-sticker-card {
                            width: 23.5mm;
                            height: 20mm;
                            padding: 1mm;
                            background: #fff;
                            text-align: center;
                            display: flex;
                            flex-direction: column;
                            align-items: center;
                            justify-content: space-between;
                            flex-shrink: 0;
                        }
                        .qr-art-top { font-size: 5.5pt; font-weight: 700; line-height: 1.05; word-break: break-all; }
                        .qr-sleeve-lbl { font-size: 5.5pt; font-weight: 700; line-height: 1.05; }
                        .qr-code-box svg { width: 10.5mm; height: 10.5mm; display: block; }
                        .qr-art-bottom { font-size: 5pt; font-weight: 600; line-height: 1.05; word-break: break-all; }
                    </style>
                </head>
                <body>${content}</body>
                </html>
            `);
            doc.close();

            setTimeout(() => {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            }, 200);
        });
    });
</script>
@endsection
