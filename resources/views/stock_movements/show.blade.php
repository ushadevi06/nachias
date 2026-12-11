@extends('layouts.common')
@section('title', 'Stock Movement Details - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h4 class="mb-1 fw-bold text-dark">
                <i class="ri ri-arrow-left-right-line text-primary me-2"></i>
                Stock Movement: {{ $movement->movement_no }}
            </h4>
            <p class="text-muted mb-0 small">
                Date: {{ $movement->movement_date ? $movement->movement_date->format('d-m-Y') : '-' }}
                | Status:
                @if($movement->status === 'Cancelled')
                    <span class="badge bg-label-danger">Cancelled</span>
                @else
                    <span class="badge bg-label-success">{{ $movement->status }}</span>
                @endif
            </p>
        </div>
        <div class="d-flex gap-2">
            @if($movement->outStockEntry)
                <a href="{{ url('stock_entries/view/' . $movement->outStockEntry->id . '/Finished Goods') }}" target="_blank" class="btn btn-outline-danger btn-sm">
                    OUT Entry ({{ $movement->outStockEntry->stock_entry_no }})
                </a>
            @endif
            @if($movement->inStockEntry)
                <a href="{{ url('stock_entries/view/' . $movement->inStockEntry->id . '/Finished Goods') }}" target="_blank" class="btn btn-outline-success btn-sm">
                    IN Entry ({{ $movement->inStockEntry->stock_entry_no }})
                </a>
            @endif
            <a href="{{ route('stock_movements.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="ri ri-arrow-left-line me-1"></i> Back
            </a>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <small class="text-muted d-block">From → To Store Type</small>
                    <strong>{{ $movement->fromStoreType->store_type_name ?? '-' }} → {{ $movement->toStoreType->store_type_name ?? '-' }}</strong>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block">Warehouse</small>
                    <strong>{{ $movement->warehouse->warehouse_name ?? 'All / Multiple' }}</strong>
                </div>
                <div class="col-md-2">
                    <small class="text-muted d-block">Total SKUs</small>
                    <strong>{{ $movement->total_skus }}</strong>
                </div>
                <div class="col-md-2">
                    <small class="text-muted d-block">Total Moved Qty</small>
                    <strong class="text-primary">{{ rtrim(rtrim(number_format((float) $movement->total_qty, 2, '.', ''), '0'), '.') }} Pcs</strong>
                </div>
                <div class="col-md-2">
                    <small class="text-muted d-block">Created By</small>
                    <strong>{{ $movement->createdBy->name ?? '-' }}</strong>
                </div>
                @if($movement->remarks)
                    <div class="col-12">
                        <small class="text-muted d-block">Remarks</small>
                        <span>{{ $movement->remarks }}</span>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-light py-3">
            <h6 class="mb-0 fw-bold">Moved Items</h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-hover table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>From Location</th>
                            <th>To Location</th>
                            <th>Brand</th>
                            <th>Style</th>
                            <th>Art No</th>
                            <th class="text-center">Size</th>
                            <th class="text-center">Sleeve</th>
                            <th>SKU</th>
                            <th class="text-end">Available Qty</th>
                            <th class="text-end">Moved Qty</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($movement->items as $idx => $item)
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td class="fw-semibold">{{ $item->fromStoreLocation->store_location ?? '-' }}</td>
                                <td class="fw-semibold text-success">{{ $item->toStoreLocation->store_location ?? '-' }}</td>
                                <td>{{ $item->brand->brand_name ?? '-' }}</td>
                                <td>{{ $item->style->style_name ?? '-' }}</td>
                                <td>{{ $item->art_no ?: '-' }}</td>
                                <td class="text-center fw-bold">{{ $item->size ?: '-' }}</td>
                                <td class="text-center">{{ $item->sleeve_type ?: '-' }}</td>
                                <td><code>{{ $item->sku ?: '-' }}</code></td>
                                <td class="text-end">{{ rtrim(rtrim(number_format((float) $item->available_qty, 2, '.', ''), '0'), '.') }}</td>
                                <td class="text-end fw-bold text-primary">{{ rtrim(rtrim(number_format((float) $item->move_qty, 2, '.', ''), '0'), '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
