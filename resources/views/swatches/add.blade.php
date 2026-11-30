@extends('layouts.common')
@section('title', 'Add Swatch - ' . env('WEBSITE_NAME'))
@section('content')

<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            @include('flash_messages')
        </div>
        <div class="col-lg-12">
            <form action="{{ url('swatches/add') }}" method="POST" enctype="multipart/form-data" class="common-form" autocomplete="off" onsubmit="event.preventDefault(); alert('Swatch registered successfully (Demo)!'); window.location.href='{{ url('swatches') }}';">
                @csrf
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box">
                            <h4>Add Swatch</h4>
                        </div>
                        <div class="row g-4">
                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <select id="season_code" name="season_code" class="select2 form-select" required data-placeholder="Select Season">
                                        <option value="">Select Season</option>
                                        <option value="B10" selected>B10 – Delivery before Feb 10</option>
                                        <option value="C20">C20 – Delivery before Mar 20</option>
                                        <option value="D10">D10 – Delivery before Apr 10</option>
                                    </select>
                                    <label for="season_code">Season Code <span class="text-danger">*</span></label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="art_no" name="art_no" value="SUN LIGHT 010" placeholder="Enter Art No" required>
                                    <label for="art_no">Art Number / SKU <span class="text-danger">*</span></label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <select id="brand" name="brand" class="select2 form-select" required data-placeholder="Select Brand">
                                        <option value="">Select Brand</option>
                                        <option value="Casino White" selected>Casino White (CW)</option>
                                        <option value="Deal">Deal</option>
                                        <option value="Formal">Formal</option>
                                        <option value="Bravo">Bravo</option>
                                        <option value="Dhoti Core">Dhoti Core</option>
                                    </select>
                                    <label for="brand">Brand <span class="text-danger">*</span></label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="number" step="0.01" class="form-control" id="mrp" name="mrp" value="630.00" placeholder="Enter MRP" required>
                                    <label for="mrp">MRP (₹) <span class="text-danger">*</span></label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="material_name" name="material_name" value="Poly Cotton 60s Compact" placeholder="Enter Material Name" required>
                                    <label for="material_name">Material / Fabric Name <span class="text-danger">*</span></label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="design_name" name="design_name" value="Pure White Plain Dobby" placeholder="Enter Design / Shade Name">
                                    <label for="design_name">Design Name / Shade</label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="number" step="0.01" class="form-control" id="fabric_stock" name="fabric_stock" value="1250.00" oninput="calcShirts()">
                                    <label for="fabric_stock">Fabric Stock (Metres)</label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="number" step="0.001" class="form-control" id="fabric_consumption" name="fabric_consumption" value="1.200" oninput="calcShirts()">
                                    <label for="fabric_consumption">Consumption per Shirt (Metres)</label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="est_shirts" name="est_shirts" value="1,042 pcs" readonly>
                                    <label for="est_shirts">Est. Shirt Quantity (Auto)</label>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="swatch_barcode" name="swatch_barcode" value="BCSW01045" readonly>
                                    <label for="swatch_barcode">Swatch Barcode (Generated)</label>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="form-floating form-floating-outline">
                                    <textarea class="form-control" id="remarks" name="remarks" placeholder="Enter remarks" style="height: 80px;"></textarea>
                                    <label for="remarks">Remarks / Fabric Lot Reference</label>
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
    function calcShirts() {
        const stock = parseFloat(document.getElementById('fabric_stock').value) || 0;
        const cons = parseFloat(document.getElementById('fabric_consumption').value) || 1.2;
        if (cons > 0) {
            const count = Math.floor(stock / cons);
            document.getElementById('est_shirts').value = count.toLocaleString() + ' pcs';
        }
    }
</script>
@endsection
