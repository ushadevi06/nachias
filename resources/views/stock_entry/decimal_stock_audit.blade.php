@extends('layouts.common')
@section('title', 'Decimal Stock Audit (Finished Goods) - ' . env('WEBSITE_NAME'))
@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            <div class="table-header-box d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h4 class="mb-0">Decimal Stock Audit — Finished Goods</h4>
                <a href="{{ url('stock_entries?tab=finished_goods') }}" class="btn btn-secondary text-uppercase">
                    <i class="ri ri-arrow-left-line me-1"></i> Back to Stock Entry
                </a>
            </div>

            @include('flash_messages')

            {{-- Brand-wise Active Summary --}}
            <div class="row g-3 mb-4">
                @forelse($brandSummary as $bs)
                    <div class="col-md-4 col-lg-3">
                        <a href="{{ route('stock_entries.decimal_stock_audit', ['brand_id' => $bs->brand_id]) }}" class="text-decoration-none">
                            <div class="card border {{ $brandId == $bs->brand_id ? 'border-primary shadow-sm' : '' }}">
                                <div class="card-body py-3">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="fw-bold text-dark">{{ $bs->brand_name }}</span>
                                        <span class="badge bg-label-danger">{{ $bs->row_count }} rows</span>
                                    </div>
                                    <div class="small text-muted mt-1">
                                        In: <strong>{{ number_format((float)$bs->total_in, 2) }}</strong> · Out: <strong>{{ number_format((float)$bs->total_out, 2) }}</strong>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>
                @empty
                    <div class="col-12">
                        <div class="alert alert-success mb-0">
                            <i class="ri ri-checkbox-circle-line me-1"></i> No active decimal rows found in Finished Goods across any brand.
                        </div>
                    </div>
                @endforelse
            </div>

            {{-- Filter Bar --}}
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" action="{{ route('stock_entries.decimal_stock_audit') }}" class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label small text-uppercase">Brand</label>
                            <select name="brand_id" class="form-select select2" data-placeholder="All Brands">
                                <option value="">All Brands</option>
                                @foreach($brands as $b)
                                    <option value="{{ $b->id }}" {{ $brandId == $b->id ? 'selected' : '' }}>{{ $b->brand_name }} ({{ $b->code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small text-uppercase">Store Type</label>
                            <select name="store_type_id" class="form-select select2" data-placeholder="All Store Types">
                                <option value="">All Store Types</option>
                                @foreach($storeTypes as $st)
                                    <option value="{{ $st->id }}" {{ $storeTypeId == $st->id ? 'selected' : '' }}>{{ $st->store_type_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" name="include_deleted" value="1" id="chk_include_deleted" {{ $includeDeleted ? 'checked' : '' }}>
                                <label class="form-check-label" for="chk_include_deleted">Include Soft-Deleted</label>
                            </div>
                        </div>
                        <div class="col-md-3 d-flex gap-2">
                            <button type="submit" class="btn btn-primary"><i class="ri ri-search-line me-1"></i> Preview</button>
                            <a href="{{ route('stock_entries.decimal_stock_audit') }}" class="btn btn-outline-secondary">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Bulk Auto-Fix Preview --}}
            @if(!empty($bulkPlan['row_count']) && $bulkPlan['row_count'] > 0 && (auth()->id() == 1 || auth()->user()->can('create stock-entry-finished-goods')))
                <div class="card border-warning mb-4">
                    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div>
                            <h6 class="mb-1 fw-bold text-warning">
                                <i class="ri ri-magic-line me-1"></i> Bulk Auto-Fix Preview (Largest-Remainder Whole Numbers)
                            </h6>
                            <div class="small text-muted">
                                Rows to Update: <strong>{{ number_format($bulkPlan['row_count']) }}</strong> &nbsp;|&nbsp;
                                Total In: <strong>{{ number_format($bulkPlan['before_in'], 2) }}</strong> → <strong class="text-success">{{ number_format($bulkPlan['after_in']) }}</strong> &nbsp;|&nbsp;
                                Total Out: <strong>{{ number_format($bulkPlan['before_out'], 2) }}</strong> → <strong class="text-success">{{ number_format($bulkPlan['after_out']) }}</strong>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('stock_entries.decimal_stock_bulk_fix') }}">
                            @csrf
                            <input type="hidden" name="brand_id" value="{{ $brandId }}">
                            <input type="hidden" name="store_type_id" value="{{ $storeTypeId }}">
                            <button type="submit" class="btn btn-warning text-dark fw-bold" onclick="return confirm('Apply Bulk Whole-Number Fix to {{ $bulkPlan['row_count'] }} row(s)?')">
                                <i class="ri ri-check-double-line me-1"></i> Apply Bulk Fix ({{ $bulkPlan['row_count'] }} Rows)
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            {{-- 1. Net Stock Decimal Summary --}}
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">1. Net Stock in Decimal (Location & SKU Wise)</h5>
                    <span class="badge bg-label-warning">{{ $netDecimalRows->count() }} SKU(s)</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr class="text-uppercase small">
                                <th>Brand</th>
                                <th>Store Type</th>
                                <th>Location</th>
                                <th>Item Code</th>
                                <th>Art No</th>
                                <th>Size</th>
                                <th>SKU</th>
                                <th class="text-end">Total In</th>
                                <th class="text-end">Total Out</th>
                                <th class="text-end">Net Qty</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($netDecimalRows as $nr)
                                <tr>
                                    <td>{{ $nr->brand_name }}</td>
                                    <td><span class="badge bg-label-info">{{ $nr->store_type_name }}</span></td>
                                    <td>{{ $nr->store_location }}</td>
                                    <td>{{ $nr->finished_item_code }}</td>
                                    <td>{{ $nr->art_no }}</td>
                                    <td>{{ $nr->size }}</td>
                                    <td><code>{{ $nr->sku }}</code></td>
                                    <td class="text-end">{{ number_format((float)$nr->total_in, 2) }}</td>
                                    <td class="text-end">{{ number_format((float)$nr->total_out, 2) }}</td>
                                    <td class="text-end fw-bold text-danger">{{ number_format((float)$nr->net_qty, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="10" class="text-center text-muted py-4">No decimal net stock found for the selected filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- 2. Individual Decimal Stock Entry Item Rows --}}
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">2. Individual Decimal Rows (`stock_entry_items`)</h5>
                    <span class="badge bg-label-primary">{{ $decimalRows->count() }} Row(s)</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr class="text-uppercase small">
                                <th>Item ID</th>
                                <th>Entry No</th>
                                <th>Date</th>
                                <th>Brand</th>
                                <th>Store Type</th>
                                <th>Location</th>
                                <th>Art No / Size</th>
                                <th>SKU</th>
                                <th class="text-end">Qty In</th>
                                <th class="text-end">Qty Out</th>
                                <th>Status</th>
                                <th style="min-width: 260px;">Fix Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($decimalRows as $r)
                                <tr class="{{ ($r->item_deleted_at || $r->entry_deleted_at) ? 'table-secondary opacity-75' : '' }}">
                                    <td>#{{ $r->item_id }}</td>
                                    <td><a href="{{ url('stock_entries/view/' . $r->entry_id) }}" target="_blank">{{ $r->stock_entry_no }}</a></td>
                                    <td>{{ $r->stock_date }}</td>
                                    <td>{{ $r->brand_name }}</td>
                                    <td><span class="badge bg-label-info">{{ $r->store_type_name }}</span></td>
                                    <td>{{ $r->store_location }}</td>
                                    <td>{{ $r->art_no }} <span class="text-muted">({{ $r->size }})</span></td>
                                    <td><code>{{ $r->sku }}</code></td>
                                    <td class="text-end {{ fmod((float)$r->qty_in, 1.0) != 0.0 ? 'fw-bold text-danger' : '' }}">{{ number_format((float)$r->qty_in, 2) }}</td>
                                    <td class="text-end {{ fmod((float)$r->qty_out, 1.0) != 0.0 ? 'fw-bold text-danger' : '' }}">{{ number_format((float)$r->qty_out, 2) }}</td>
                                    <td>
                                        @if($r->item_deleted_at || $r->entry_deleted_at)
                                            <span class="badge bg-label-secondary">Deleted</span>
                                        @else
                                            <span class="badge bg-label-success">{{ $r->entry_status }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if(!$r->item_deleted_at && !$r->entry_deleted_at && (auth()->id() == 1 || auth()->user()->can('create stock-entry-finished-goods')))
                                            <form method="POST" action="{{ route('stock_entries.decimal_stock_fix') }}" class="d-flex gap-1 align-items-center">
                                                @csrf
                                                <input type="hidden" name="item_id" value="{{ $r->item_id }}">
                                                <input type="hidden" name="action" value="custom">
                                                <input type="number" name="qty_in" class="form-control form-control-sm text-end" style="width: 68px;" min="0" step="1" value="{{ (int) round((float)$r->qty_in) }}" title="New Qty In">
                                                <input type="number" name="qty_out" class="form-control form-control-sm text-end" style="width: 68px;" min="0" step="1" value="{{ (int) round((float)$r->qty_out) }}" title="New Qty Out">
                                                <button type="submit" class="btn btn-sm btn-primary" onclick="return confirm('Update Item #{{ $r->item_id }} to whole numbers?')">Save</button>
                                            </form>
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="12" class="text-center text-muted py-4">No decimal rows found for the selected filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
