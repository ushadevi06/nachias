@extends('layouts.common')
@section('title', 'Zero Negative Stock - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row mb-3">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h4 class="mb-1 fw-bold text-dark">
                        <i class="ri-scales-3-line text-primary me-2"></i>
                        Zero Negative Stock (Store + Location Level)
                    </h4>
                    <p class="text-muted mb-0 small">
                        Preview negative finished-goods balances at Store + Location level and create a single traceable Stock Adjustment (IN) entry to bring them to 0.
                    </p>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('stock_entries.zero_negative_csv', $selectedWarehouseId ? ['warehouse_id' => $selectedWarehouseId] : []) }}"
                       class="btn btn-outline-success btn-sm">
                        <i class="ri-file-excel-2-line me-1"></i> Download Full CSV Preview
                    </a>
                    <a href="{{ url('stock_entries') }}" class="btn btn-outline-secondary btn-sm">
                        <i class="ri-arrow-left-line me-1"></i> Back to Stock Entries
                    </a>
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('info'))
        <div class="alert alert-info alert-dismissible fade show" role="alert">
            {{ session('info') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" action="{{ route('stock_entries.zero_negative_view') }}" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small mb-1">Filter by Warehouse (Optional)</label>
                    <select name="warehouse_id" class="form-select form-select-sm">
                        <option value="">All Warehouses</option>
                        @foreach($warehouses as $w)
                            <option value="{{ $w->id }}" {{ (string) $selectedWarehouseId === (string) $w->id ? 'selected' : '' }}>
                                {{ $w->warehouse_name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="ri-filter-3-line me-1"></i> Preview
                    </button>
                    @if($selectedWarehouseId)
                        <a href="{{ route('stock_entries.zero_negative_view') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Negative Store + Location Rows</div>
                    <div class="fs-4 fw-bold text-primary">{{ number_format($totalRows) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Distinct SKUs Affected</div>
                    <div class="fs-4 fw-bold text-dark">{{ number_format($distinctSkus) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Total Adjustment IN Qty</div>
                    <div class="fs-4 fw-bold text-danger">+{{ number_format($totalQty, 2) }} pcs</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="fw-semibold">
                Negative Stock Preview
                @if($totalRows > count($rows))
                    <span class="text-muted fw-normal small">(showing first {{ count($rows) }} of {{ number_format($totalRows) }} rows — use Download CSV for full list)</span>
                @endif
            </span>

            @if($totalRows > 0)
                <form method="POST" action="{{ route('stock_entries.zero_negative_apply') }}"
                      onsubmit="return confirm('Create a single Stock Adjustment (IN) entry for {{ number_format($totalRows) }} row(s) (+{{ number_format($totalQty, 2) }} pcs) to bring all negative balances to 0?');">
                    @csrf
                    @if($selectedWarehouseId)
                        <input type="hidden" name="warehouse_id" value="{{ $selectedWarehouseId }}">
                    @endif
                    <button type="submit" class="btn btn-danger btn-sm fw-semibold">
                        <i class="ri-check-double-line me-1"></i> Zero Negative Stock (Apply)
                    </button>
                </form>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover table-bordered mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Warehouse</th>
                        <th>Store Type</th>
                        <th>Location</th>
                        <th>Brand</th>
                        <th>SKU</th>
                        <th>Art No</th>
                        <th>Size</th>
                        <th class="text-end">Current Net</th>
                        <th class="text-end">Adjust IN</th>
                        <th class="text-end">New Net</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $idx => $r)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td>{{ $r['warehouse_name'] }}</td>
                            <td>{{ $r['store_type_name'] }}</td>
                            <td><code>{{ $r['store_location'] }}</code></td>
                            <td>{{ $r['brand_name'] }}</td>
                            <td>{{ $r['sku'] ?: '-' }}</td>
                            <td>{{ $r['art_no'] ?: '-' }}</td>
                            <td>{{ $r['size'] ?: '-' }}</td>
                            <td class="text-end text-danger fw-semibold">{{ number_format($r['current_net_qty'], 2) }}</td>
                            <td class="text-end text-success fw-semibold">+{{ number_format($r['adjust_qty'], 2) }}</td>
                            <td class="text-end fw-semibold">0.00</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="text-center text-muted py-4">
                                No negative finished-goods stock balances found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($recentAdjustments->isNotEmpty())
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold">
                Recent Zero-Negative Stock Adjustment Entries
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Stock Entry No</th>
                            <th>Date</th>
                            <th>Reference Document</th>
                            <th>Remarks</th>
                            <th>Created At</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentAdjustments as $adj)
                            <tr>
                                <td><code>{{ $adj->stock_entry_no }}</code></td>
                                <td>{{ $adj->stock_date?->format('Y-m-d') ?? $adj->stock_date }}</td>
                                <td><code>{{ $adj->reference_document }}</code></td>
                                <td>{{ $adj->remarks }}</td>
                                <td>{{ $adj->created_at }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
