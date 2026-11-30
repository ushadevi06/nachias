@extends('layouts.common')
@section('title', 'Swatch Exception Report - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            @include('flash_messages')
        </div>

        <div class="col-lg-12">
            <div class="table-header-box d-flex justify-content-between align-items-center mb-3">
                <h4>Swatch Exception & Discrepancy Report</h4>
                <a href="{{ url('swatches') }}" class="btn btn-secondary">
                    <i class="ri ri-arrow-left-line me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="col-lg-12">
            <div class="card">
                <div class="card-body">
                    <div class="card-datatable">
                        <table id="exceptionsTable" class="table nowrap w-100">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Exception Category</th>
                                    <th>Brand</th>
                                    <th>Art No / Barcode</th>
                                    <th>Concerned Person</th>
                                    <th>Detected Date</th>
                                    <th>FG Stock Balance</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="table-danger">
                                    <td>1</td>
                                    <td><span class="badge bg-danger">In Prod (No Swatch)</span></td>
                                    <td>Formal</td>
                                    <td><strong>CF31060-2</strong></td>
                                    <td>Factory Cutting Team</td>
                                    <td>29-Nov-2026</td>
                                    <td>-</td>
                                    <td>
                                        <a href="{{ url('swatches/add') }}" class="btn btn-sm btn-danger">Register Swatch</a>
                                    </td>
                                </tr>
                                <tr class="table-danger">
                                    <td>2</td>
                                    <td><span class="badge bg-danger">In Prod (No Swatch)</span></td>
                                    <td>Formal</td>
                                    <td><strong>CF31066-2</strong></td>
                                    <td>Factory Cutting Team</td>
                                    <td>29-Nov-2026</td>
                                    <td>-</td>
                                    <td>
                                        <a href="{{ url('swatches/add') }}" class="btn btn-sm btn-danger">Register Swatch</a>
                                    </td>
                                </tr>
                                <tr>
                                    <td>3</td>
                                    <td><span class="badge bg-warning text-dark">Pending Sales Signature</span></td>
                                    <td>Bravo</td>
                                    <td><strong>BCSW01020</strong></td>
                                    <td>Karthik</td>
                                    <td>21-Nov-2026</td>
                                    <td>-</td>
                                    <td>
                                        <a href="{{ url('swatches/issue') }}" class="btn btn-sm btn-primary">Get Signature</a>
                                    </td>
                                </tr>
                                <tr>
                                    <td>4</td>
                                    <td><span class="badge bg-info">Overdue Return</span></td>
                                    <td>Deal</td>
                                    <td><strong>BCSW00980</strong></td>
                                    <td>Senthil</td>
                                    <td>Season A10 Ended</td>
                                    <td>0 Pcs</td>
                                    <td>
                                        <a href="{{ url('swatches/return') }}" class="btn btn-sm btn-secondary">Record Return</a>
                                    </td>
                                </tr>
                                <tr>
                                    <td>5</td>
                                    <td><span class="badge bg-dark">Close Blocked (Stock &gt; 0)</span></td>
                                    <td>Casino White</td>
                                    <td><strong>SUN LIGHT 010</strong></td>
                                    <td>Store Audit</td>
                                    <td>29-Nov-2026</td>
                                    <td><span class="badge bg-danger">45 Pcs Balance</span></td>
                                    <td>
                                        <span class="text-muted small">Cannot close until stock 0</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
