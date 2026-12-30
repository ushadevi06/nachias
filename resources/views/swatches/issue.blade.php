@extends('layouts.common')
@section('title', 'Issue Swatch to Sales - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            @include('flash_messages')
        </div>

        <div class="col-lg-12">
            <form action="{{ url('swatches/issue' . (isset($swatch) && $swatch ? '/' . $swatch->id : '')) }}" method="POST" enctype="multipart/form-data" class="common-form" id="issueSwatchForm" autocomplete="off">
                @csrf

                {{-- 1. SWATCH & HANDOVER DETAILS --}}
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box mb-3">
                            <h4>Issue Swatch to Sales {{ isset($swatch) && $swatch ? '(' . $swatch->swatch_no . ')' : '' }}</h4>
                        </div>

                        <div class="row g-4">
                            {{-- Swatch No --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="swatch_no" value="{{ $swatch->swatch_no ?? 'N/A' }}" readonly style="background-color: #f8f9fa; font-weight: 600;">
                                    <label for="swatch_no">Swatch No.</label>
                                </div>
                            </div>

                            {{-- Brand --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="brand_name" value="{{ $swatch->brand->brand_name ?? ($swatch->brand->code ?? 'N/A') }}" readonly style="background-color: #f8f9fa; font-weight: 600;">
                                    <label for="brand_name">Brand</label>
                                </div>
                            </div>

                            {{-- Sales Executive Dropdown --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <select id="sales_person" name="sales_person" class="select2 form-select @error('sales_person') is-invalid @enderror" required data-placeholder="Select Sales Executive">
                                        <option value="">Select Sales Executive</option>
                                        @if(isset($salesAgents))
                                            @foreach($salesAgents as $agent)
                                                <option value="{{ $agent->id }}" {{ (old('sales_person', $swatch->received_by ?? '')) == $agent->id ? 'selected' : '' }}>
                                                    {{ $agent->name }}{{ !empty($agent->code) ? ' (' . $agent->code . ')' : '' }}
                                                </option>
                                            @endforeach
                                        @endif
                                    </select>
                                    <label for="sales_person">Sales Executive <span class="text-danger">*</span></label>
                                </div>
                                @error('sales_person')
                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                @enderror
                            </div>

                            {{-- Handover Date --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control flatpickr-date @error('issue_date') is-invalid @enderror" id="issue_date" name="issue_date" value="{{ old('issue_date', $swatch->issue_date ? $swatch->issue_date->format('d-m-Y') : date('d-m-Y')) }}" required placeholder="DD-MM-YYYY">
                                    <label for="issue_date">Handover Date <span class="text-danger">*</span></label>
                                </div>
                                @error('issue_date')
                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                @enderror
                            </div>

                            {{-- Expected Return Date --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control flatpickr-date @error('return_expected_by') is-invalid @enderror" id="return_expected_by" name="return_expected_by" value="{{ old('return_expected_by', date('d-m-Y', strtotime('+15 days'))) }}" placeholder="DD-MM-YYYY">
                                    <label for="return_expected_by">Expected Return Date</label>
                                </div>
                                @error('return_expected_by')
                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                @enderror
                            </div>

                            {{-- Issued By --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="issued_by" value="{{ $swatch->issuer->name ?? (auth()->user()->name ?? 'Admin') }}" readonly style="background-color: #f8f9fa;">
                                    <label for="issued_by">Issued By</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 2. ITEM DETAILS TABLE (WITH CHECKBOX & KEY COLUMNS) --}}
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box d-flex justify-content-between align-items-center mb-3">
                            <h4 class="mb-0">Item Details to Issue</h4>
                            <span class="text-muted small">Select the items being handed over to the sales executive</span>
                        </div>

                        @error('item_ids')
                            <div class="alert alert-danger py-2 mb-3">{{ $message }}</div>
                        @enderror

                        <div class="table-responsive text-nowrap">
                            <table class="table align-middle">
                                <thead class="table-primary">
                                    <tr>
                                        <th style="width: 40px;" class="text-center">
                                            <input type="checkbox" id="selectAllItems" class="form-check-input" checked title="Select All">
                                        </th>
                                        <th style="width: 50px;">#</th>
                                        <th style="min-width: 150px;">Art No.</th>
                                        <th style="min-width: 130px;">Style</th>
                                        <th style="min-width: 120px;">MRP (₹)</th>
                                        <th style="min-width: 180px;">Material Name</th>
                                        <th style="min-width: 130px;">No. of Swatches</th>
                                        <th style="min-width: 120px;">Issue Pcs</th>
                                        <th style="min-width: 130px;">Current Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @if(isset($swatch) && $swatch && $swatch->items->count() > 0)
                                        @foreach($swatch->items as $idx => $item)
                                            <tr>
                                                <td class="text-center">
                                                    <input type="checkbox" name="item_ids[]" value="{{ $item->id }}" class="form-check-input item-check" checked>
                                                </td>
                                                <td>{{ $idx + 1 }}</td>
                                                <td><strong>{{ $item->art_no }}</strong></td>
                                                <td><span class="badge bg-label-info">{{ $item->style->style_name ?? ($item->style_id ?? '-') }}</span></td>
                                                <td>₹{{ number_format((float)$item->mrp, 2) }}</td>
                                                <td>{{ $item->material_name ?? '-' }}</td>
                                                <td>{{ $item->no_of_swatches }} pcs</td>
                                                <td>
                                                    <input type="number" name="issue_pcs[{{ $item->id }}]" min="1" max="{{ $item->no_of_swatches }}" value="{{ $item->no_of_swatches }}" class="form-control form-control-sm text-center fw-semibold issue-pcs-input" style="width: 100px;">
                                                </td>
                                                <td>
                                                    @if($item->status === 'Assigned to Sales')
                                                        <span class="badge bg-success">Assigned to Sales</span>
                                                    @else
                                                        <span class="badge bg-secondary">{{ $item->status }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    @else
                                        <tr>
                                            <td colspan="9" class="text-center text-muted py-4">No items found for this swatch.</td>
                                        </tr>
                                    @endif
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- 3. DIGITAL SIGNATURE & SIGNATURE FILE UPLOAD --}}
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box mb-3">
                            <h4 class="mb-0">Digital Signature & Handover Acknowledgement</h4>
                            <span class="text-muted small">Capture a digital signature on the pad or upload a signed document</span>
                        </div>

                        <div class="row g-4 align-items-start">
                            {{-- Digital Signature Pad --}}
                            <div class="col-lg-6">
                                <label class="form-label fw-semibold">
                                    <i class="ri ri-quill-pen-line me-1"></i> Digital Signature Pad
                                </label>
                                <div class="border rounded p-2 text-center bg-light shadow-sm" style="position: relative;">
                                    <canvas id="signatureCanvas" width="550" height="150" style="border: 1px dashed #cbd5e1; max-width: 100%; cursor: crosshair; background: #ffffff; border-radius: 6px;"></canvas>
                                    <input type="hidden" name="signature_data" id="signature_data">
                                </div>
                                <div class="d-flex justify-content-between align-items-center mt-2">
                                    <small class="text-muted"><i class="ri ri-pencil-line"></i> Sign inside the box above using mouse or touch</small>
                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="clearSignature()">
                                        <i class="ri ri-eraser-line me-1"></i> Clear Pad
                                    </button>
                                </div>
                                @if(isset($swatch) && !empty($swatch->signature_file))
                                    @php
                                        $sigUrl = \Illuminate\Support\Str::startsWith($swatch->signature_file, 'uploads/')
                                            ? asset($swatch->signature_file)
                                            : url('swatches/file/' . ltrim($swatch->signature_file, '/'));
                                    @endphp
                                    <div class="mt-3 p-2 border rounded bg-white d-flex align-items-center justify-content-between">
                                        <div>
                                            <span class="small fw-semibold text-success d-block"><i class="ri ri-check-double-line me-1"></i> Saved Signature</span>
                                            <a href="{{ $sigUrl }}" target="_blank" class="small text-primary">View Full</a>
                                        </div>
                                        @if(\Illuminate\Support\Str::endsWith(strtolower($swatch->signature_file), '.pdf'))
                                            <a href="{{ $sigUrl }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                                <i class="ri ri-file-pdf-line me-1"></i> Open PDF
                                            </a>
                                        @else
                                            <img src="{{ $sigUrl }}" alt="Saved Signature" style="max-height: 55px; border: 1px solid #e4e1ee; border-radius: 4px; background: #fff;">
                                        @endif
                                    </div>
                                @endif
                            </div>

                            {{-- Signature File Upload --}}
                            <div class="col-lg-6">
                                <label class="form-label fw-semibold">
                                    <i class="ri ri-upload-cloud-line me-1"></i> Or Upload Signed Acknowledgement File
                                </label>
                                <div class="border rounded p-3 bg-light shadow-sm" style="min-height: 150px; display: flex; flex-direction: column; justify-content: center;">
                                    <input type="file" class="form-control form-control-lg @error('signature_file') is-invalid @enderror" id="signature_file" name="signature_file" accept="image/*,.pdf">
                                    @error('signature_file')
                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                    @enderror
                                    <small class="text-muted mt-2 d-block">
                                        <i class="ri ri-information-line"></i> Upload a scanned copy or photo of the signed physical handover slip (.jpg, .png, .pdf up to 5MB).
                                    </small>
                                    <div id="uploadedFilePreview" class="mt-2 d-none p-2 border rounded bg-white align-items-center justify-content-between gap-2">
                                        <div class="d-flex align-items-center gap-2 overflow-hidden">
                                            <img id="uploadedFileThumb" src="" alt="Preview" class="d-none" style="max-height: 48px; border-radius: 4px; border: 1px solid #e4e1ee;">
                                            <i id="uploadedFilePdfIcon" class="ri ri-file-pdf-2-line text-danger fs-3 d-none"></i>
                                            <div class="text-truncate">
                                                <div id="uploadedFileName" class="small fw-semibold text-truncate"></div>
                                                <div id="uploadedFileSize" class="text-muted" style="font-size: 11px;"></div>
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-outline-danger flex-shrink-0" onclick="clearUploadedFile()" title="Remove File">
                                            <i class="ri ri-close-line"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Action Buttons --}}
                        <div class="col-12 text-end mt-4 pt-3 border-top d-flex justify-content-end gap-2">
                            <a href="{{ url('swatches') }}" class="btn btn-secondary px-4">Cancel</a>
                            <button type="submit" class="btn btn-primary px-4" id="submitBtn">
                                <i class="ri ri-send-plane-line me-1"></i> Issue to Sales
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    $(function () {
        // Initialize Select2
        if ($.fn.select2) {
            $('.select2').select2({ width: '100%' });
        }

        // Initialize Flatpickr for Handover Date & Expected Return Date
        if ($.fn.flatpickr) {
            $('.flatpickr-date').flatpickr({
                dateFormat: 'd-m-Y',
                allowInput: true
            });
        }

        // Select All / Deselect All Items Checkbox
        $('#selectAllItems').on('change', function () {
            let isChecked = $(this).is(':checked');
            $('.item-check').prop('checked', isChecked);
            $('.issue-pcs-input').prop('disabled', !isChecked);
        });

        $(document).on('change', '.item-check', function () {
            let total = $('.item-check').length;
            let checked = $('.item-check:checked').length;
            $('#selectAllItems').prop('checked', total === checked);
            $(this).closest('tr').find('.issue-pcs-input').prop('disabled', !$(this).is(':checked'));
        });

        // Digital Signature Canvas
        const canvas = document.getElementById('signatureCanvas');
        let isDrawing = false;
        let hasDrawn = false;
        let ctx = null;

        if (canvas) {
            ctx = canvas.getContext('2d');
            ctx.strokeStyle = "#1e3a8a";
            ctx.lineWidth = 2.5;
            ctx.lineCap = "round";
            ctx.lineJoin = "round";

            function getCoords(e) {
                let rect = canvas.getBoundingClientRect();
                let clientX = e.clientX || (e.touches && e.touches[0].clientX);
                let clientY = e.clientY || (e.touches && e.touches[0].clientY);
                return {
                    x: (clientX - rect.left) * (canvas.width / rect.width),
                    y: (clientY - rect.top) * (canvas.height / rect.height)
                };
            }

            function startDraw(e) {
                isDrawing = true;
                hasDrawn = true;
                let pos = getCoords(e);
                ctx.beginPath();
                ctx.moveTo(pos.x, pos.y);
                if (e.type.startsWith('touch')) e.preventDefault();
            }

            function moveDraw(e) {
                if (!isDrawing) return;
                let pos = getCoords(e);
                ctx.lineTo(pos.x, pos.y);
                ctx.stroke();
                if (e.type.startsWith('touch')) e.preventDefault();
            }

            function endDraw() {
                isDrawing = false;
                if (canvas && hasDrawn) {
                    $('#signature_data').val(canvas.toDataURL('image/png'));
                }
            }

            canvas.addEventListener('mousedown', startDraw);
            canvas.addEventListener('mousemove', moveDraw);
            canvas.addEventListener('mouseup', endDraw);
            canvas.addEventListener('mouseleave', endDraw);

            canvas.addEventListener('touchstart', startDraw, { passive: false });
            canvas.addEventListener('touchmove', moveDraw, { passive: false });
            canvas.addEventListener('touchend', endDraw);
        }

        window.clearSignature = function () {
            if (canvas && ctx) {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                hasDrawn = false;
                $('#signature_data').val('');
            }
        };

        window.clearUploadedFile = function () {
            $('#signature_file').val('');
            $('#uploadedFilePreview').removeClass('d-flex').addClass('d-none');
            $('#uploadedFileThumb').addClass('d-none').attr('src', '');
            $('#uploadedFilePdfIcon').addClass('d-none');
        };

        $('#signature_file').on('change', function () {
            const file = this.files && this.files[0];
            if (!file) {
                clearUploadedFile();
                return;
            }
            const sizeKB = (file.size / 1024).toFixed(1) + ' KB';
            $('#uploadedFileName').text(file.name);
            $('#uploadedFileSize').text(sizeKB);

            if (file.type && file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function (ev) {
                    $('#uploadedFileThumb').attr('src', ev.target.result).removeClass('d-none');
                    $('#uploadedFilePdfIcon').addClass('d-none');
                };
                reader.readAsDataURL(file);
            } else {
                $('#uploadedFileThumb').addClass('d-none').attr('src', '');
                $('#uploadedFilePdfIcon').removeClass('d-none');
            }
            $('#uploadedFilePreview').removeClass('d-none').addClass('d-flex');
        });

        // Form Submit: capture canvas dataURL if drawn
        $('#issueSwatchForm').on('submit', function (e) {
            if (canvas && hasDrawn) {
                let dataUrl = canvas.toDataURL('image/png');
                $('#signature_data').val(dataUrl);
            }
        });
    });
</script>

<style>
    .table-primary {
        background-color: #f1f3f9 !important;
    }
    .badge.bg-label-info {
        background-color: #e7f4fe;
        color: #038edc;
    }
</style>
@endsection
