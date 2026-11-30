@extends('layouts.common')
@section('title', 'Issue Swatch to Sales - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            @include('flash_messages')
        </div>
        <div class="col-lg-12">
            <form action="{{ url('swatches/issue') }}" method="POST" class="common-form" onsubmit="event.preventDefault(); alert('Swatch issued to sales executive successfully (Demo)!'); window.location.href='{{ url('swatches') }}';">
                @csrf
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box">
                            <h4>Issue Swatch to Sales</h4>
                        </div>

                        <div class="row g-4">
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="swatch_barcode" name="swatch_barcode" value="BCSW01045" placeholder="Scan Barcode" required>
                                    <label for="swatch_barcode">Swatch Barcode <span class="text-danger">*</span></label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <select id="sales_person" name="sales_person" class="select2 form-select" required data-placeholder="Select Sales Executive">
                                        <option value="">Select Sales Executive</option>
                                        <option value="Sivaraman" selected>Sivaraman</option>
                                        <option value="Ramesh">Ramesh</option>
                                        <option value="Karthik">Karthik</option>
                                        <option value="Senthil">Senthil</option>
                                    </select>
                                    <label for="sales_person">Sales Executive <span class="text-danger">*</span></label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="date" class="form-control" id="issue_date" name="issue_date" value="{{ date('Y-m-d') }}" readonly>
                                    <label for="issue_date">Handover Date</label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="date" class="form-control" id="return_expected_by" name="return_expected_by" value="2026-02-10">
                                    <label for="return_expected_by">Expected Return Date</label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="issued_by" name="issued_by" value="{{ auth()->user()->name ?? 'Purchase Admin' }}" readonly>
                                    <label for="issued_by">Issued By</label>
                                </div>
                            </div>

                            <!-- Digital Signature Pad -->
                            <div class="col-12">
                                <label class="form-label fw-semibold">Digital Signature / Acknowledgement <span class="text-danger">*</span></label>
                                <div class="border rounded p-2 text-center bg-light">
                                    <canvas id="signatureCanvas" width="550" height="130" style="border: 1px dashed #cbd5e1; max-width: 100%; cursor: crosshair; background: #fff;"></canvas>
                                </div>
                                <div class="text-end mt-1">
                                    <button type="button" class="btn btn-sm btn-link text-danger" onclick="clearSignature()">Clear Pad</button>
                                </div>
                            </div>

                            <div class="col-lg-12 text-end mt-4">
                                <button type="submit" class="btn btn-primary">Submit</button>
                                <a href="{{ url('swatches') }}" class="btn btn-secondary">Cancel</a>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const canvas = document.getElementById('signatureCanvas');
    if (canvas) {
        const ctx = canvas.getContext('2d');
        let isDrawing = false;
        ctx.strokeStyle = "#1e3a8a";
        ctx.lineWidth = 2.5;
        ctx.beginPath();
        ctx.moveTo(120, 80);
        ctx.bezierCurveTo(160, 30, 220, 100, 280, 40);
        ctx.stroke();

        canvas.addEventListener('mousedown', (e) => { isDrawing = true; ctx.beginPath(); ctx.moveTo(e.offsetX, e.offsetY); });
        canvas.addEventListener('mousemove', (e) => { if (isDrawing) { ctx.lineTo(e.offsetX, e.offsetY); ctx.stroke(); } });
        canvas.addEventListener('mouseup', () => { isDrawing = false; });
    }

    function clearSignature() {
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
    }
</script>
@endsection
