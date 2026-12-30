@extends('layouts.common')
@section('title', 'Return Swatch - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            @include('flash_messages')
        </div>

        <div class="col-lg-12">
            <form action="{{ url('swatches/return' . (isset($swatch) && $swatch ? '/' . $swatch->id : '')) }}" method="POST" enctype="multipart/form-data" class="common-form" id="returnSwatchForm" autocomplete="off">
                @csrf

                {{-- 1. SWATCH & RETURN DETAILS --}}
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box mb-3">
                            <h4>Return Swatch {{ isset($swatch) && $swatch ? '(' . $swatch->swatch_no . ')' : '' }}</h4>
                        </div>

                        <div class="row g-4">
                            {{-- Swatch No --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="swatch_no" value="{{ $swatch->swatch_no ?? 'N/A' }}" readonly style="background-color: #f8f9fa; font-weight: 600;">
                                    <label for="swatch_no">Swatch No.</label>
                                </div>
                            </div>

                            {{-- Brand --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="brand_name" value="{{ $swatch->brand->brand_name ?? ($swatch->brand->code ?? 'N/A') }}" readonly style="background-color: #f8f9fa; font-weight: 600;">
                                    <label for="brand_name">Brand</label>
                                </div>
                            </div>

                            {{-- Surrendered By (Sales Executive) --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    @if(isset($swatch) && $swatch && $swatch->receiver)
                                        <input type="hidden" name="sales_person" value="{{ $swatch->received_by }}">
                                        <input type="text" class="form-control" id="surrendered_by" value="{{ $swatch->receiver->name }}{{ !empty($swatch->receiver->code) ? ' (' . $swatch->receiver->code . ')' : '' }}" readonly style="background-color: #f8f9fa; font-weight: 600;">
                                        <label for="surrendered_by">Surrendered By (Sales Exec)</label>
                                    @else
                                        <select id="sales_person" name="sales_person" class="select2 form-select" data-placeholder="Select Sales Executive">
                                            <option value="">Select Sales Executive</option>
                                            @if(isset($salesAgents))
                                                @foreach($salesAgents as $agent)
                                                    <option value="{{ $agent->id }}" {{ (old('sales_person', $swatch->received_by ?? '')) == $agent->id ? 'selected' : '' }}>
                                                        {{ $agent->name }}{{ !empty($agent->code) ? ' (' . $agent->code . ')' : '' }}
                                                    </option>
                                                @endforeach
                                            @endif
                                        </select>
                                        <label for="sales_person">Surrendered By (Sales Exec)</label>
                                    @endif
                                </div>
                            </div>

                            {{-- Return Date --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control flatpickr-date @error('return_date') is-invalid @enderror" id="return_date" name="return_date" value="{{ old('return_date', date('d-m-Y')) }}" required placeholder="DD-MM-YYYY">
                                    <label for="return_date">Return Date <span class="text-danger">*</span></label>
                                </div>
                                @error('return_date')
                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                @enderror
                            </div>

                            {{-- Swatch Condition --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <select id="condition" name="condition" class="select2 form-select @error('condition') is-invalid @enderror" required>
                                        <option value="Good" {{ old('condition', 'Good') == 'Good' ? 'selected' : '' }}>Good Condition (Reusable in Archive)</option>
                                        <option value="Damaged" {{ old('condition') == 'Damaged' ? 'selected' : '' }}>Damaged / Torn</option>
                                        <option value="Faded" {{ old('condition') == 'Faded' ? 'selected' : '' }}>Color Faded / Stained</option>
                                    </select>
                                    <label for="condition">Swatch Condition <span class="text-danger">*</span></label>
                                </div>
                                @error('condition')
                                    <div class="text-danger small mt-0">{{ $message }}</div>
                                @enderror
                            </div>

                            {{-- Received By --}}
                            <div class="col-md-6 col-xl-3">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="received_by_user" value="{{ auth()->user()->name ?? 'Admin' }}" readonly style="background-color: #f8f9fa;">
                                    <label for="received_by_user">Received By</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 2. ITEM DETAILS TO RETURN --}}
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="card-header-box d-flex justify-content-between align-items-center mb-3">
                            <h4 class="mb-0">Item Details to Return</h4>
                            <span class="text-muted small">Select the items being returned by the sales executive</span>
                        </div>

                        @error('item_ids')
                            <div class="alert alert-danger py-2 mb-3">{{ $message }}</div>
                        @enderror

                        <div class="table-responsive text-nowrap">
                            <table class="table align-middle">
                                <thead class="table-primary">
                                    <tr>
                                        <th style="width: 40px;" class="text-center">
                                            <input type="checkbox" id="selectAllItems" class="form-check-input" checked title="Select All">
                                        </th>
                                        <th style="width: 50px;">#</th>
                                        <th style="min-width: 150px;">Art No.</th>
                                        <th style="min-width: 130px;">Style</th>
                                        <th style="min-width: 120px;">MRP (₹)</th>
                                        <th style="min-width: 180px;">Material Name</th>
                                        <th style="min-width: 130px;">No. of Swatches</th>
                                        <th style="min-width: 120px;">Return Pcs</th>
                                        <th style="min-width: 130px;">Current Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @if(isset($swatch) && $swatch && $swatch->items->count() > 0)
                                        @foreach($swatch->items as $idx => $item)
                                            <tr>
                                                <td class="text-center">
                                                    <input type="checkbox" name="item_ids[]" value="{{ $item->id }}" class="form-check-input item-check" checked>
                                                </td>
                                                <td>{{ $idx + 1 }}</td>
                                                <td><strong>{{ $item->art_no }}</strong></td>
                                                <td><span class="badge bg-label-info">{{ $item->style->style_name ?? ($item->style_id ?? '-') }}</span></td>
                                                <td>₹{{ number_format((float)$item->mrp, 2) }}</td>
                                                <td>{{ $item->material_name ?? '-' }}</td>
                                                <td>{{ $item->no_of_swatches }} pcs</td>
                                                <td>
                                                    <input type="number" name="return_pcs[{{ $item->id }}]" min="1" max="{{ $item->no_of_swatches }}" value="{{ $item->no_of_swatches }}" class="form-control form-control-sm text-center fw-semibold return-pcs-input" style="width: 100px;">
                                                </td>
                                                <td>
                                                    @if($item->status === 'Returned')
                                                        <span class="badge bg-primary">Returned</span>
                                                    @elseif($item->status === 'Assigned to Sales')
                                                        <span class="badge bg-success">Assigned to Sales</span>
                                                    @else
                                                        <span class="badge bg-secondary">{{ $item->status }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    @else
                                        <tr>
                                            <td colspan="9" class="text-center text-muted py-4">No items found for this swatch.</td>
                                        </tr>
                                    @endif
                                </tbody>
                            </table>
                        </div>

                        {{-- Action Buttons --}}
                        <div class="col-12 text-end mt-4 pt-3 border-top d-flex justify-content-end gap-2">
                            <a href="{{ url('swatches') }}" class="btn btn-secondary px-4">Cancel</a>
                            <button type="submit" class="btn btn-primary px-4" id="submitReturnBtn">
                                <i class="ri ri-arrow-go-back-line me-1"></i> Confirm Return
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    $(function () {
        if ($.fn.select2) {
            $('.select2').select2({ width: '100%' });
        }

        if ($.fn.flatpickr) {
            $('.flatpickr-date').flatpickr({
                dateFormat: 'd-m-Y',
                allowInput: true
            });
        }

        $('#selectAllItems').on('change', function () {
            let isChecked = $(this).is(':checked');
            $('.item-check').prop('checked', isChecked);
            $('.return-pcs-input').prop('disabled', !isChecked);
        });

        $(document).on('change', '.item-check', function () {
            let total = $('.item-check').length;
            let checked = $('.item-check:checked').length;
            $('#selectAllItems').prop('checked', total === checked);
            $(this).closest('tr').find('.return-pcs-input').prop('disabled', !$(this).is(':checked'));
        });
    });
</script>

<style>
    .table-primary {
        background-color: #f1f3f9 !important;
    }
    .badge.bg-label-info {
        background-color: #e7f4fe;
        color: #038edc;
    }
</style>
@endsection
