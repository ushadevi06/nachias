@extends('layouts.common')
@section('title', 'Swatch Management - ' . env('WEBSITE_NAME'))

@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            <div class="table-header-box d-flex align-items-center justify-content-between mb-3">
                <h4 class="mb-0 fw-bold">Swatch Management</h4>
                <a class="btn btn-primary" href="{{ url('swatches/add') }}">
                    <i class="menu-icon icon-base ri ri-add-circle-line me-1"></i> Add
                </a>
            </div>

            <div class="col-lg-12">
                @include('flash_messages')
            </div>

            {{-- Filter Box --}}
            <div class="card mb-3">
                <div class="card-body">
                    <form id="filter-form" autocomplete="off">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-3 col-sm-6">
                                <label class="form-label small text-muted">Season</label>
                                <select id="season_code" class="form-select select2" data-placeholder="Select Season">
                                    <option value="">Select Season</option>
                                    @if(isset($seasons))
                                        @foreach($seasons as $season)
                                            <option value="{{ $season->season_code }}">
                                                {{ $season->swatch_name }}{{ !empty($season->season_code) ? ' - ' . $season->season_code : '' }}{{ !empty($season->name) ? ' (' . $season->name . ')' : '' }}
                                            </option>
                                        @endforeach
                                    @endif
                                </select>
                            </div>

                            <div class="col-md-3 col-sm-6">
                                <label class="form-label small text-muted">Brand</label>
                                <select id="brand_id" class="form-select select2" data-placeholder="Select Brand">
                                    <option value="">Select Brand</option>
                                    @if(isset($brands))
                                        @foreach($brands as $brand)
                                            <option value="{{ $brand->id }}">
                                                {{ $brand->brand_name }} ({{ $brand->code }})
                                            </option>
                                        @endforeach
                                    @endif
                                </select>
                            </div>

                            <div class="col-md-3 col-sm-6">
                                <label class="form-label small text-muted">Status</label>
                                <select id="status" class="form-select select2" data-placeholder="Select Status">
                                    <option value="">Select Status</option>
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                    <option value="Registered">Registered</option>
                                    <option value="Assigned to Sales">Assigned to Sales</option>
                                    <option value="In Production">In Production</option>
                                    <option value="Returned">Returned</option>
                                    <option value="Closed">Closed</option>
                                </select>
                            </div>

                            <div class="col-md-3 col-sm-6 d-flex gap-2 mt-3">
                                <button type="button" id="filterBtn" class="btn btn-primary px-3">
                                    <i class="ri ri-filter-line me-1"></i> Filter
                                </button>
                                <button type="button" id="resetBtn" class="btn btn-secondary px-3">
                                    <i class="ri ri-refresh-line me-1"></i> Reset
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            {{-- DataTable Card --}}
            <div class="card">
                <div class="card-body">
                    <div class="card-datatable table-responsive">
                        <table class="table nowrap w-100" id="swatchTable">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Swatch No.</th>
                                    <th>Brand</th>
                                    <th>Season</th>
                                    <th>Issued By</th>
                                    <th>Status</th>
                                    <th>Assigned Sales Executive</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    $(function() {
        let table = $('#swatchTable').DataTable({
            responsive: true,
            paging: true,
            autoWidth: false,
            searching: true,
            ordering: true,
            info: true,
            lengthChange: true,
            ajax: {
                url: "{{ url('swatches') }}",
                type: "GET",
                data: function(d) {
                    d.season_code = $('#season_code').val();
                    d.brand_id = $('#brand_id').val();
                    d.status = $('#status').val();
                },
                dataSrc: "data"
            },
            columns: [
                { data: 'DT_RowIndex' },
                { data: 'swatch_no' },
                { data: 'brand' },
                { data: 'season_code' },
                { data: 'issued_by' },
                {
                    data: 'status',
                    orderable: false,
                    searchable: false
                },
                { data: 'assigned_sales' },
                {
                    data: 'action',
                    orderable: false,
                    searchable: false
                },
            ]
        });

        // Filter button
        $('#filterBtn').on('click', function() {
            table.ajax.reload();
        });

        // Reset button
        $('#resetBtn').on('click', function() {
            $('#season_code').val('').trigger('change');
            $('#brand_id').val('').trigger('change');
            $('#status').val('').trigger('change');
            table.ajax.reload();
        });

        // Status Toggle (Fits functionality pattern)
        $(document).on('change', '.swatch-status-toggle', function() {
            let id = $(this).data('id');
            let status = $(this).is(':checked') ? 'Active' : 'Inactive';

            $.ajax({
                url: "{{ url('swatches/status') }}/" + id,
                type: "POST",
                data: {
                    _token: "{{ csrf_token() }}",
                    status: status
                },
                success: function() {
                    let msg = status === 'Active' ?
                        '<span class="text-success small">Activated</span>' :
                        '<span class="text-danger small">Deactivated</span>';

                    $('.status_msg_' + id).html(msg).fadeIn().delay(1200).fadeOut();
                }
            });
        });
    });
</script>
@endsection
