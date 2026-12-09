@extends('layouts.common')
@section('title', 'Fix Over-Converted Assorted Stock - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row mb-3">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h4 class="mb-1 fw-bold text-dark">
                        <i class="ri-tools-line text-primary me-2"></i>
                        Fix Over-Converted Assorted Stock
                    </h4>
                    <p class="text-muted mb-0 small">
                        Preview and correct Location-to-Assorted Stock Conversion items where negative source balance remained due to price grouping.
                    </p>
                </div>
                <a href="{{ route('stock_entries.location_assorted_view') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="ri-arrow-left-line me-1"></i> Back to Assorted Convert
                </a>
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

    @if(!empty($deletedSplits) && $deletedSplits->isNotEmpty())
        <div class="card border-danger mb-3 shadow-sm">
            <div class="card-header bg-danger-subtle d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="fw-semibold text-danger">
                    <i class="ri-delete-bin-line me-1"></i>
                    Deleted Store Location Split Entries Found ({{ $deletedSplits->count() }})
                </span>
                <form method="POST" action="{{ route('stock_entries.restore_location_splits') }}"
                      onsubmit="return confirm('Restore {{ $deletedSplits->count() }} deleted Store Location Split entry(ies)?');">
                    @csrf
                    <button type="submit" class="btn btn-warning btn-sm fw-semibold">
                        <i class="ri-history-line me-1"></i> Restore Deleted Location Splits
                    </button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Stock Entry No</th>
                            <th>Date</th>
                            <th>Reference</th>
                            <th>Remarks</th>
                            <th>Deleted At</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($deletedSplits as $ds)
                            <tr>
                                <td><code>{{ $ds->stock_entry_no }}</code></td>
                                <td>{{ $ds->stock_date }}</td>
                                <td>{{ $ds->reference_document }}</td>
                                <td>{{ $ds->remarks }}</td>
                                <td>{{ $ds->deleted_at }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Affected Item Rows</div>
                    <div class="fs-4 fw-bold text-primary">{{ count($plan) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Total Over-Converted Qty</div>
                    <div class="fs-4 fw-bold text-danger">{{ number_format($totalDeduct, 2) }} pcs</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Skipped (Needs Manual Check)</div>
                    <div class="fs-4 fw-bold text-warning">{{ count($skipped) }}</div>
                </div>
            </div>
        </div>
    </div>

    @if(!empty($skipped))
        <div class="card border-warning mb-3">
            <div class="card-header bg-warning-subtle fw-semibold">
                Skipped Items (Existing Assorted Outward Exceeds New IN Qty)
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>OUT Entry</th>
                            <th>Location</th>
                            <th>SKU</th>
                            <th class="text-end">Old IN</th>
                            <th class="text-end">IN Outward</th>
                            <th class="text-end">New IN</th>
                            <th>Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($skipped as $s)
                            <tr>
                                <td>{{ $s[0] }}</td>
                                <td>{{ $s[1] }}</td>
                                <td>{{ $s[2] }}</td>
                                <td class="text-end">{{ number_format($s[3], 2) }}</td>
                                <td class="text-end">{{ number_format($s[4], 2) }}</td>
                                <td class="text-end">{{ number_format($s[5], 2) }}</td>
                                <td>{{ $s[6] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="fw-semibold">Preview Changes ({{ count($plan) }} Items)</span>
            @if(!empty($plan))
                <form method="POST" action="{{ route('stock_entries.fix_over_converted_apply') }}"
                      onsubmit="return confirm('Apply fix for {{ count($plan) }} item(s) ({{ number_format($totalDeduct, 2) }} pcs)?');">
                    @csrf
                    <button type="submit" class="btn btn-danger btn-sm">
                        <i class="ri-check-double-line me-1"></i> Apply Fix ({{ count($plan) }} Items)
                    </button>
                </form>
            @endif
        </div>
        <div class="table-responsive">
            @if(empty($plan))
                <div class="p-4 text-center text-muted">
                    <i class="ri-checkbox-circle-line fs-2 text-success d-block mb-2"></i>
                    No over-converted Location-to-Assorted stock items found. Everything is clean.
                </div>
            @else
                <table class="table table-sm table-hover table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>OUT Entry</th>
                            <th>IN Entry</th>
                            <th>Location</th>
                            <th>SKU</th>
                            <th>Art No</th>
                            <th>Size</th>
                            <th class="text-end">Old Qty</th>
                            <th class="text-end">Deduct</th>
                            <th class="text-end">New Qty</th>
                            <th class="text-end">IN Outward</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($plan as $idx => $p)
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td><code>{{ $p['out_entry_no'] }}</code></td>
                                <td><code>{{ $p['in_entry_no'] }}</code></td>
                                <td>{{ $p['location'] }}</td>
                                <td>{{ $p['sku'] }}</td>
                                <td>{{ $p['art_no'] }}</td>
                                <td>{{ $p['size'] }}</td>
                                <td class="text-end">{{ number_format($p['old_qty'], 2) }}</td>
                                <td class="text-end text-danger">-{{ number_format($p['deduct_qty'], 2) }}</td>
                                <td class="text-end fw-bold text-success">{{ number_format($p['new_qty'], 2) }}</td>
                                <td class="text-end">{{ number_format($p['in_qty_out'], 2) }}</td>
                                <td>
                                    <span class="badge {{ $p['action'] === 'SOFT_DELETE' ? 'bg-secondary' : 'bg-primary' }}">
                                        {{ $p['action'] }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</div>
@endsection
