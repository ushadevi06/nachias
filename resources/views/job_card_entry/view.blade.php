@extends('layouts.common')
@section('title', 'Job Card Entry - ' . env('WEBSITE_NAME'))
@section('content')
    <div class="container-xxl section-padding">
        <div class="row">
            <div class="col-lg-12">
                <div class="table-header-box">
                    <h4>Job Card Entry</h4>
                    <div class="d-flex align-items-center gap-2">
                        <div class="dropdown d-none" id="bulkActionDropdown">
                            <button class="btn btn-warning dropdown-toggle" type="button" id="bulkActionDropdownBtn" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="icon-base ri ri-checkbox-multiple-line me-1"></i> Bulk Action (<span id="selectedCountBadge">0</span>)
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="bulkActionDropdownBtn">
                                <li>
                                    <a class="dropdown-item text-danger fw-semibold" href="javascript:void(0);" id="bulkCloseBtn">
                                        <i class="icon-base ri ri-close-circle-line me-2"></i> Closed
                                    </a>
                                </li>
                            </ul>
                        </div>
                        @if(auth()->id() == 1 || auth()->user()->can('create job-card'))
                        <a class="btn btn-primary" href="{{ url('job_card_entries/add') }}">
                            <i class="menu-icon icon-base ri ri-add-circle-line"></i> Add
                        </a>
                        @endif
                    </div>
                </div>
                <div class="col-lg-12">
                    @include('flash_messages')
                </div>
                <div class="card">
                    <div class="card-body">
                        <div class="filter-box mb-4">
                            <div class="row g-3">
                                <div class="col-lg-12">
                                    <h5>Filter</h5>
                                </div>
                                <div class="col-md-3">
                                    <select id="filter_brand" class="form-select select2" data-placeholder="Select Brand">
                                        <option value=""></option>
                                        @foreach($brands as $brand)
                                            <option value="{{ $brand->id }}">{{ $brand->brand_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <select id="filter_season" class="form-select select2" data-placeholder="Select Season">
                                        <option value=""></option>
                                        @foreach($seasons as $season)
                                            <option value="{{ $season->id }}">{{ $season->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <select id="filter_job_card_type" class="form-select select2" data-placeholder="Select Job Card Type">
                                        <option value=""></option>
                                        <option value="Regular">Regular</option>
                                        <option value="Urgent">Urgent</option>
                                        <option value="Sample">Sample</option>
                                        <option value="Special Order">Special Order</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <select id="filter_status" class="form-select select2" data-placeholder="Select Status">
                                        <option value=""></option>
                                        <option value="Hold">Hold</option>
                                        <option value="In Progress">In Progress</option>
                                        <option value="Completed">Completed</option>
                                        <option value="Closed">Closed</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <input type="text" id="filter_date_range" class="form-control" placeholder="Select Date Range">
                                </div>
                                <div class="col-md-3">
                                    <button type="button" class="btn btn-primary" id="filter_btn">Filter</button>
                                    <button type="button" class="btn btn-secondary" id="reset_btn">Reset</button>
                                </div>
                            </div>
                        </div>
                        <div id="selectAllMatchingBanner" class="alert alert-primary py-2 px-3 mx-3 mt-2 mb-0 d-none justify-content-between align-items-center" style="font-size: 13px;">
                            <span id="selectAllBannerText"></span>
                            <div>
                                <a href="javascript:void(0)" id="btnSelectAllAcrossPages" class="fw-bold text-decoration-underline ms-2"></a>
                                <a href="javascript:void(0)" id="btnClearAllSelection" class="fw-bold text-danger text-decoration-underline ms-3 d-none">Clear selection</a>
                            </div>
                        </div>
                        <div class="card-datatable table-responsive">
                            <table class="table datatables-jc nowrap w-100">
                                <thead>
                                    <tr>
                                        <th class="text-center" style="width: 35px;">
                                            <input type="checkbox" class="form-check-input" id="checkAllJC" title="Select All">
                                        </th>
                                        <th>#</th>
                                        <th>Job Card No</th>
                                        <th>Date</th>
                                        <th>Plant</th>
                                        <th>Brand</th>
                                        <th>Season</th>
                                        <th>Process Group</th>
                                        <th>Width</th>
                                        <th>Style</th>
                                        <th>Total Meter</th>
                                        <th>Total QTY</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function () {
            let selectedJcIds = new Set();
            let isAllMatchingSelected = false;

            let table = $('.datatables-jc').DataTable({
                responsive: true,
                paging: true,
                autoWidth: false,
                searching: true,
                ordering: true,
                info: true,
                lengthChange: true,
                processing: true,
                serverSide: true,
                order: [],
                ajax: {
                    url: "{{ url('job_card_entries') }}",
                    data: function(d) {
                        d.brand_id = $('#filter_brand').val();
                        d.season_id = $('#filter_season').val();
                        d.job_card_type = $('#filter_job_card_type').val();
                        d.status = $('#filter_status').val();
                        d.date_range = $('#filter_date_range').val();
                    }
                },
                columns: [
                    { data: 'checkbox', orderable: false, searchable: false, className: 'text-center' },
                    { data: 'DT_RowIndex' },
                    { data: 'job_card_no' },
                    { data: 'job_card_date' },
                    { data: 'plant' },
                    { data: 'brand' },
                    { data: 'season' },
                    { data: 'process_group' },
                    { data: 'width', orderable: false, searchable: false },
                    { data: 'style', orderable: false, searchable: false },
                    { data: 'total_meter' },
                    { data: 'total_qty' },
                    {
                        data: 'status',
                        orderable: false,
                        searchable: false
                    },
                    {
                        data: 'action',
                        orderable: false,
                        searchable: false
                    }
                ],
                drawCallback: function() {
                    $('.jc-row-checkbox').each(function() {
                        const id = String($(this).val());
                        $(this).prop('checked', isAllMatchingSelected || selectedJcIds.has(id));
                    });
                    const totalOnPage = $('.jc-row-checkbox').length;
                    const checkedOnPage = $('.jc-row-checkbox:checked').length;
                    $('#checkAllJC').prop('checked', totalOnPage > 0 && checkedOnPage === totalOnPage);
                    updateBulkActionBar();
                }
            });

            function updateBulkActionBar() {
                const info = table.page.info();
                const totalMatching = info ? info.recordsDisplay : 0;
                const count = isAllMatchingSelected ? totalMatching : selectedJcIds.size;

                if (count > 0) {
                    $('#selectedCountBadge').text(count);
                    $('#bulkActionDropdown').removeClass('d-none');
                } else {
                    $('#bulkActionDropdown').addClass('d-none');
                }

                const totalOnPage = $('.jc-row-checkbox').length;
                const checkedOnPage = $('.jc-row-checkbox:checked').length;
                if (isAllMatchingSelected && totalMatching > 0) {
                    $('#selectAllBannerText').text(`All ${totalMatching} matching Job Card(s) are selected.`);
                    $('#btnSelectAllAcrossPages').addClass('d-none');
                    $('#btnClearAllSelection').removeClass('d-none');
                    $('#selectAllMatchingBanner').removeClass('d-none').addClass('d-flex');
                } else if (totalOnPage > 0 && checkedOnPage === totalOnPage && totalMatching > totalOnPage) {
                    $('#selectAllBannerText').text(`All ${totalOnPage} Job Card(s) on this page are selected.`);
                    $('#btnSelectAllAcrossPages').text(`Select all ${totalMatching} matching Job Card(s)`).removeClass('d-none');
                    $('#btnClearAllSelection').removeClass('d-none');
                    $('#selectAllMatchingBanner').removeClass('d-none').addClass('d-flex');
                } else {
                    $('#selectAllMatchingBanner').removeClass('d-flex').addClass('d-none');
                }
            }

            $(document).on('change', '#checkAllJC', function() {
                const isChecked = $(this).is(':checked');
                if (!isChecked) {
                    isAllMatchingSelected = false;
                    selectedJcIds.clear();
                }
                $('.jc-row-checkbox').each(function() {
                    $(this).prop('checked', isChecked);
                    const id = String($(this).val());
                    if (isChecked) {
                        selectedJcIds.add(id);
                    } else {
                        selectedJcIds.delete(id);
                    }
                });
                updateBulkActionBar();
            });

            $(document).on('change', '.jc-row-checkbox', function() {
                const id = String($(this).val());
                if ($(this).is(':checked')) {
                    selectedJcIds.add(id);
                } else {
                    isAllMatchingSelected = false;
                    selectedJcIds.delete(id);
                }
                const totalOnPage = $('.jc-row-checkbox').length;
                const checkedOnPage = $('.jc-row-checkbox:checked').length;
                $('#checkAllJC').prop('checked', totalOnPage > 0 && checkedOnPage === totalOnPage);
                updateBulkActionBar();
            });

            $(document).on('click', '#btnSelectAllAcrossPages', function() {
                isAllMatchingSelected = true;
                $('.jc-row-checkbox').prop('checked', true);
                $('#checkAllJC').prop('checked', true);
                updateBulkActionBar();
            });

            $(document).on('click', '#btnClearAllSelection', function() {
                isAllMatchingSelected = false;
                selectedJcIds.clear();
                $('.jc-row-checkbox').prop('checked', false);
                $('#checkAllJC').prop('checked', false);
                updateBulkActionBar();
            });

            $('#bulkCloseBtn').on('click', function() {
                const info = table.page.info();
                const totalMatching = info ? info.recordsDisplay : 0;
                const count = isAllMatchingSelected ? totalMatching : selectedJcIds.size;

                if (count === 0) {
                    Swal.fire('Warning', 'Please select at least one Job Card.', 'warning');
                    return;
                }

                Swal.fire({
                    title: 'Close Selected Job Cards?',
                    text: `Are you sure you want to mark ${count} Job Card(s) as Closed? Closed Job Cards will become view-only and cannot be edited or deleted.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Yes, Close them',
                    showLoaderOnConfirm: true,
                    preConfirm: () => {
                        const payload = {
                            _token: "{{ csrf_token() }}",
                            status: 'Closed',
                            select_all_matching: isAllMatchingSelected ? 1 : 0,
                        };
                        if (isAllMatchingSelected) {
                            payload.brand_id = $('#filter_brand').val();
                            payload.season_id = $('#filter_season').val();
                            payload.job_card_type = $('#filter_job_card_type').val();
                            payload.status_filter = $('#filter_status').val();
                            payload.date_range = $('#filter_date_range').val();
                            payload.search = table.search();
                        } else {
                            payload.jc_ids = Array.from(selectedJcIds);
                        }

                        return $.ajax({
                            url: "{{ url('job_card_entries/bulk-update-status') }}",
                            type: "POST",
                            data: payload
                        }).catch(xhr => {
                            const msg = xhr.responseJSON?.message || 'Failed to update Job Card status.';
                            Swal.showValidationMessage(msg);
                        });
                    },
                    allowOutsideClick: () => !Swal.isLoading()
                }).then((result) => {
                    if (result.isConfirmed && result.value && result.value.success) {
                        Swal.fire('Updated!', result.value.message, 'success');
                        isAllMatchingSelected = false;
                        selectedJcIds.clear();
                        $('#checkAllJC').prop('checked', false);
                        updateBulkActionBar();
                        table.ajax.reload(null, false);
                    }
                });
            });

            $('#filter_date_range').flatpickr({
                mode: "range",
                dateFormat: "d-m-Y"
            });

            $('#filter_btn').on('click', function() {
                isAllMatchingSelected = false;
                selectedJcIds.clear();
                updateBulkActionBar();
                table.ajax.reload();
            });

            $('#reset_btn').on('click', function() {
                $('#filter_brand').val('').trigger('change');
                $('#filter_season').val('').trigger('change');
                $('#filter_job_card_type').val('').trigger('change');
                $('#filter_status').val('').trigger('change');
                if ($('#filter_date_range')[0]._flatpickr) {
                    $('#filter_date_range')[0]._flatpickr.clear();
                } else {
                    $('#filter_date_range').val('');
                }
                isAllMatchingSelected = false;
                selectedJcIds.clear();
                updateBulkActionBar();
                table.ajax.reload();
            });
        });
    </script>
@endsection