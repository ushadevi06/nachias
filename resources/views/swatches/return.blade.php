@extends('layouts.common')
@section('title', 'Return Swatch - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            @include('flash_messages')
        </div>
        <div class="col-lg-12">
            <form action="{{ url('swatches/return') }}" method="POST" class="common-form" onsubmit="event.preventDefault(); verifyReturn();">
                @csrf
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box">
                            <h4>Return Swatch</h4>
                        </div>

                        <div class="row g-4">
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="ret_barcode" value="BCSW01044" placeholder="Scan Barcode" required>
                                    <label for="ret_barcode">Scan Returned Swatch <span class="text-danger">*</span></label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" value="Sivaraman" readonly>
                                    <label>Surrendered By (Sales Exec)</label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="date" class="form-control" value="{{ date('Y-m-d') }}" readonly>
                                    <label>Return Date</label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <select class="form-select select2">
                                        <option value="Good" selected>Good Condition (Reusable in Archive)</option>
                                        <option value="Damaged">Damaged / Torn</option>
                                        <option value="Faded">Color Faded / Stained</option>
                                    </select>
                                    <label>Swatch Condition</label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control text-primary fw-bold" value="CF31050-1" readonly>
                                    <label>Art Number</label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" id="fgStockDisplay" class="form-control text-success fw-bold" value="0 Pcs (Fully Cleared)" readonly>
                                    <label>Warehouse FG Stock</label>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded border">
                                    <div>
                                        <strong class="text-dark">Warehouse Stock Verification:</strong>
                                        <span class="text-muted small d-block">If stock &gt; 0, swatch cannot be closed until inventory is cleared.</span>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="simulateStock45()">
                                        Test: If 45 Pcs Remain
                                    </button>
                                </div>
                            </div>

                            <!-- Alert when closure is blocked due to stock -->
                            <div id="stockBlockNotice" class="col-12 d-none">
                                <div class="alert alert-danger mb-0">
                                    <i class="ri ri-error-warning-fill me-1 fs-5"></i>
                                    <strong>Closure Blocked!</strong> 45 pcs of finished goods are still lying in warehouse.
                                    System prevents closing swatches while stock is actively in warehouse.
                                </div>
                            </div>

                            <div class="col-lg-12 text-end mt-4">
                                <button type="submit" id="closeBtn" class="btn btn-primary">Submit</button>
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
    function simulateStock45() {
        document.getElementById('fgStockDisplay').value = '45 Pcs (Remaining)';
        document.getElementById('fgStockDisplay').className = 'form-control text-danger fw-bold';
        document.getElementById('closeBtn').disabled = true;
        document.getElementById('stockBlockNotice').classList.remove('d-none');
    }

    function verifyReturn() {
        alert('Swatch return recorded and marked as Closed (Zero stock verified)!');
        window.location.href = "{{ url('swatches') }}";
    }
</script>
@endsection
