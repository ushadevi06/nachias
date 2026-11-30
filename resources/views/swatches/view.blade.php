@extends('layouts.common')
@section('title', 'Swatch Management - ' . env('WEBSITE_NAME'))

@section('content')
    <div class="container-xxl section-padding">
        <div class="row">
            <div class="col-lg-12">
                <div class="table-header-box">
                    <h4>Swatch Management</h4>
                    <a class="btn btn-primary" href="{{ url('swatches/add') }}">
                        <i class="menu-icon icon-base ri ri-add-circle-line"></i> Add
                    </a>
                </div>

                <div class="col-lg-12">
                    @include('flash_messages')
                </div>

                <div class="card">
                    <div class="card-body">
                        <div class="filter-box">
                            <div class="row g-3">
                                <div class="col-lg-12">
                                    <h5>Filter</h5>
                                </div>
                                <div class="col-md-4 col-lg-3 season">
                                    <select name="season_code" id="season_code" class="form-select select2"
                                        data-placeholder="Select Season">
                                        <option value="">Select Season</option>
                                        <option value="B10">B10 – Delivery before Feb 10</option>
                                        <option value="C20">C20 – Delivery before Mar 20</option>
                                        <option value="D10">D10 – Delivery before Apr 10</option>
                                    </select>
                                </div>
                                <div class="col-md-4 col-lg-3 brand">
                                    <select name="brand" id="brand" class="form-select select2"
                                        data-placeholder="Select Brand">
                                        <option value="">Select Brand</option>
                                        <option value="Casino White">Casino White (CW)</option>
                                        <option value="Deal">Deal</option>
                                        <option value="Formal">Formal</option>
                                        <option value="Bravo">Bravo</option>
                                        <option value="Dhoti Core">Dhoti Core</option>
                                    </select>
                                </div>
                                <div class="col-md-4 col-lg-3 status">
                                    <select name="status" id="status" class="form-select select2"
                                        data-placeholder="Select Status">
                                        <option value="">Select Status</option>
                                        <option value="Registered">Registered</option>
                                        <option value="Assigned to Sales">Assigned to Sales</option>
                                        <option value="In Production">In Production</option>
                                        <option value="Returned">Returned</option>
                                        <option value="Closed">Closed</option>
                                    </select>
                                </div>
                                <div class="col-md-4 col-lg-3">
                                    <input type="text" id="search_art" class="form-control"
                                        placeholder="Search Art No / Barcode">
                                </div>
                                <div class="col-md-3">
                                    <button type="button" id="filterBtn" class="btn btn-primary">Filter</button>
                                    <button type="button" id="resetBtn" class="btn btn-secondary">Reset</button>
                                </div>
                            </div>
                        </div>

                        <div class="card-datatable">
                            <table id="swatchTable" class="table nowrap w-100">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Season</th>
                                        <th>Brand</th>
                                        <th>Art No.</th>
                                        <th>MRP (₹)</th>
                                        <th>Material</th>
                                        <th>Fabric Stock (Mtr)</th>
                                        <th>Est. Shirts</th>
                                        <th>Status</th>
                                        <th>Assigned Sales Exec</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($swatchList as $item)
                                    <tr>
                                        <td>{{ $item['s_no'] }}</td>
                                        <td><span class="badge bg-secondary">{{ $item['season_code'] }}</span></td>
                                        <td>{{ $item['brand'] }}</td>
                                        <td><strong>{{ $item['art_no'] }}</strong></td>
                                        <td>₹{{ number_format($item['mrp'], 2) }}</td>
                                        <td>{{ $item['material_name'] }}</td>
                                        <td>{{ $item['stock_meters'] }}</td>
                                        <td>{{ $item['est_shirts'] }} pcs</td>
                                        <td>
                                            @if($item['swatch_status'] == 'Assigned to Sales')
                                                <span class="badge bg-success">{{ $item['swatch_status'] }}</span>
                                            @elseif($item['swatch_status'] == 'In Production (No Swatch)')
                                                <span class="badge bg-danger">{{ $item['swatch_status'] }}</span>
                                            @else
                                                <span class="badge bg-primary">{{ $item['swatch_status'] }}</span>
                                            @endif
                                        </td>
                                        <td>{{ $item['sales_person'] }}</td>
                                        <td>
                                            <div class="dropdown">
                                                <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown">
                                                    <i class="ri ri-more-2-fill"></i>
                                                </button>
                                                <div class="dropdown-menu">
                                                    <a class="dropdown-item" href="{{ url('swatches/add/' . $item['id']) }}">
                                                        <i class="ri ri-pencil-line me-1"></i> Edit
                                                    </a>
                                                    <a class="dropdown-item" href="{{ url('swatches/issue/' . $item['id']) }}">
                                                        <i class="ri ri-user-received-2-line me-1"></i> Issue to Sales
                                                    </a>
                                                    <a class="dropdown-item" href="{{ url('swatches/return/' . $item['id']) }}">
                                                        <i class="ri ri-arrow-go-back-line me-1"></i> Return Swatch
                                                    </a>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
