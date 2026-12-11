@extends('layouts.common')
@section('title', 'Stock Movements - ' . env('WEBSITE_NAME'))
@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            <div class="table-header-box">
                <h4>Stock Movements</h4>
                @if(auth()->id() == 1 || auth()->user()->can('create stock-entry-finished-goods'))
                    <a class="btn btn-primary" href="{{ route('stock_movements.add') }}">
                        <i class="menu-icon icon-base ri ri-add-circle-line"></i> Add
                    </a>
                @endif
            </div>
            <div class="col-lg-12">
                @include('flash_messages')
            </div>
            <div class="card">
                <div class="card-body">
                    <div class="card-datatable">
                        <table class="table datatables-products" id="stockMovementsTable">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Movement No.</th>
                                    <th>Date</th>
                                    <th>From Locations</th>
                                    <th>From → To Store</th>
                                    <th>Remarks</th>
                                    <th>SKUs</th>
                                    <th>Total Qty</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($movements ?? [] as $movement)
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <td class="fw-semibold text-nowrap">{{ $movement->movement_no }}</td>
                                        <td class="text-nowrap">{{ $movement->movement_date ? $movement->movement_date->format('d-m-Y') : '-' }}</td>
                                        <td>
                                            @if(!empty($movement->source_locations))
                                                <div class="d-flex flex-wrap gap-1">
                                                    @foreach($movement->source_locations as $locName)
                                                        <span class="badge bg-label-secondary">{{ $locName }}</span>
                                                    @endforeach
                                                </div>
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border">{{ $movement->fromStoreType->store_type_name ?? '-' }}</span>
                                            <i class="ri ri-arrow-right-line mx-1 text-muted"></i>
                                            <span class="badge bg-label-info">{{ $movement->toStoreType->store_type_name ?? '-' }}</span>
                                            @if($movement->target_location_mode === 'custom' && $movement->toStoreLocation)
                                                <span class="badge bg-label-primary ms-1">{{ $movement->toStoreLocation->store_location }}</span>
                                            @endif
                                        </td>
                                        <td>{{ $movement->remarks ?: '-' }}</td>
                                        <td>
                                            <span class="badge bg-label-primary">{{ $movement->total_skus }}</span>
                                        </td>
                                        <td class="fw-bold">{{ rtrim(rtrim(number_format((float) $movement->total_qty, 2, '.', ''), '0'), '.') }}</td>
                                        <td>
                                            @if($movement->status === 'Cancelled')
                                                <span class="badge bg-label-danger">Cancelled</span>
                                            @else
                                                <span class="badge bg-label-success">{{ $movement->status }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <a href="{{ route('stock_movements.show', $movement->id) }}" class="btn btn-sm btn-icon text-primary" title="View Details">
                                                <i class="ri ri-eye-line fs-5"></i>
                                            </a>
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
