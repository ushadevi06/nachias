@extends('layouts.common')
@section('title', 'Production Swatch Validation - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            @include('flash_messages')
        </div>

        <div class="col-lg-12">
            <div class="table-header-box d-flex justify-content-between align-items-center mb-3">
                <h4>Production Barcode Scan Verification</h4>
                <a href="{{ url('swatches') }}" class="btn btn-secondary">
                    <i class="ri ri-arrow-left-line me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="col-lg-12">
            <div class="card mb-4">
                <div class="card-body">
                    <div class="card-header-box mb-4">
                        <h4>Scan Swatch Barcode</h4>
                    </div>

                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="form-floating form-floating-outline">
                                <input type="text" id="scannerInput" class="form-control" placeholder="Scan Barcode" autofocus>
                                <label for="scannerInput">Scan Swatch Barcode / Art No <span class="text-danger">*</span></label>
                            </div>
                        </div>
                        <div class="col-md-6 d-flex align-items-center">
                            <button class="btn btn-primary me-2" type="button" onclick="validateBarcode()">
                                <i class="ri ri-search-line me-1"></i> Verify
                            </button>
                            <button type="button" class="btn btn-outline-success me-2" onclick="testCode('BCSW01045')">
                                Test Valid
                            </button>
                            <button type="button" class="btn btn-outline-danger" onclick="testCode('CF31060-2')">
                                Test Blocked
                            </button>
                        </div>

                        <!-- Result alert -->
                        <div class="col-12">
                            <div id="allowedNotice" class="alert alert-success d-none mb-0">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h5 class="mb-0 text-success"><i class="ri ri-checkbox-circle-fill me-1"></i> VALIDATED – PRODUCTION ALLOWED</h5>
                                    <span class="badge bg-success">Cleared</span>
                                </div>
                                <p class="mb-2">Art: <strong>SUN LIGHT 010</strong> | Brand: <strong>Casino White</strong> | Sales Handover: <strong>Sivaraman (Confirmed)</strong></p>
                                <button class="btn btn-sm btn-success" onclick="alert('Production Order Released!');">
                                    <i class="ri ri-printer-line me-1"></i> Release Job Card
                                </button>
                            </div>

                            <div id="blockedNotice" class="alert alert-danger d-none mb-0">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h5 class="mb-0 text-danger"><i class="ri ri-error-warning-fill me-1"></i> NO SWATCH – PRODUCTION NOT ALLOWED</h5>
                                    <span class="badge bg-danger">BLOCKED</span>
                                </div>
                                <p class="mb-2">Discrepancy: Art Number <strong>CF31060-2</strong> has no registered swatch or has not been issued to Sales. Releasing without swatch is strictly prevented.</p>
                                <a href="{{ url('swatches/add') }}" class="btn btn-sm btn-danger">Register Swatch</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function testCode(c) {
        document.getElementById('scannerInput').value = c;
        validateBarcode();
    }
    function validateBarcode() {
        const val = document.getElementById('scannerInput').value.trim();
        const a = document.getElementById('allowedNotice');
        const b = document.getElementById('blockedNotice');
        a.classList.add('d-none');
        b.classList.add('d-none');

        if (!val) {
            alert('Please enter or scan barcode');
            return;
        }

        if (val === 'BCSW01045' || val.includes('SUN LIGHT') || val.includes('BCSW')) {
            a.classList.remove('d-none');
        } else {
            b.classList.remove('d-none');
        }
    }
</script>
@endsection
