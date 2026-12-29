@extends('layouts.common')
@section('title', 'Payments - ' . env('WEBSITE_NAME'))
@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            <div class="table-header-box">
                <h4>Payments</h4>
                @if(auth()->id() == 1 || auth()->user()->can('create manage-payments'))
                <a class="btn btn-primary" href="{{ url('payments/add') }}">
                    <i class="menu-icon icon-base ri ri-add-circle-line"></i> Add
                </a>
                @endif
            </div>
            <div class="col-lg-12">
                @include('flash_messages')
            </div>
            <div class="card">
                <div class="card-body">
                    <div class="filter-box mb-4">
                        <div class="row g-3 align-items-end">
                            <div class="col-lg-12">
                                <h5>Filter</h5>
                            </div>
                            <div class="col-md-4 col-lg-3">
                                <div class="form-floating form-floating-outline">
                                    <select name="payment_type_filter" id="payment_type_filter" class="form-select select2" data-placeholder="Select Payment Type">
                                        <option value="">Select Payment Type</option>
                                        <option value="Customer Collection">Customer Collection</option>
                                        <option value="Supplier Payment">Supplier Payment</option>
                                        <option value="Agent Commission">Agent Commission</option>
                                    </select>
                                    <label for="payment_type_filter">Payment Type</label>
                                </div>
                            </div>
                            <div class="col-md-4 col-lg-3">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="payment_date_range" placeholder="DD-MM-YYYY to DD-MM-YYYY" autocomplete="off">
                                    <label for="payment_date_range">Date Range</label>
                                    <input type="hidden" class="start_date" name="from_date" id="from_date">
                                    <input type="hidden" class="end_date" name="to_date" id="to_date">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-floating form-floating-outline">
                                    <select name="status_filter" id="status_filter" class="form-select select2" data-placeholder="Select Status">
                                        <option value="">All Status</option>
                                        <option value="Draft">Draft</option>
                                        <option value="Pending">Pending</option>
                                        <option value="Approved">Approved</option>
                                        <option value="Cancelled">Cancelled</option>
                                    </select>
                                    <label for="status_filter">Status</label>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <button type="button" id="filter_btn" class="btn btn-primary">Filter</button>
                                <button type="button" id="reset_btn" class="btn btn-secondary">Reset</button>
                            </div>
                        </div>
                    </div>

                    <div class="card-datatable table-responsive">
                        <table class="datatables-payments table" id="payments_table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Payment No</th>
                                    <th>Payment Type</th>
                                    <th>Reference</th>
                                    <th>Mode</th>
                                    <th>Amount</th>
                                    <th>Date</th>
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

@endsection

@section('scripts')
<style>
    #payments_table .status-dropdown {
        min-width: 135px;
        width: 100%;
    }
</style>
<script>
    $(function() {
        var table = $('#payments_table').DataTable({
            responsive: true,
            paging: true,
            autoWidth: false,
            searching: true,
            ordering: true,
            info: true,
            lengthChange: true,
            processing: true,
            serverSide: false, 
            ajax: {
                url: "{{ url('payments') }}",
                data: function(d) {
                    d.payment_type = $('#payment_type_filter').val();
                    d.status = $('#status_filter').val();
                    var fromVal = $('#from_date').val();
                    var toVal = $('#to_date').val();
                    if (!fromVal && !toVal) {
                        var rawRange = ($('#payment_date_range').val() || '').trim();
                        if (rawRange.indexOf(' to ') !== -1) {
                            var parts = rawRange.split(' to ');
                            fromVal = parts[0].trim();
                            toVal = parts[1].trim();
                        } else if (rawRange) {
                            fromVal = rawRange;
                            toVal = rawRange;
                        }
                    }
                    d.from_date = fromVal;
                    d.to_date = toVal;
                }
            },
            columns: [
                { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
                { data: 'payment_no', name: 'payment_no' },
                { data: 'payment_type', name: 'payment_type' },
                { data: 'reference', name: 'reference' },
                { data: 'payment_mode', name: 'payment_mode' },
                { data: 'amount', name: 'amount' },
                { data: 'payment_date', name: 'payment_date' },
                { data: 'status', name: 'status', orderable: false, searchable: false },
                { data: 'action', name: 'action', orderable: false, searchable: false }
            ],
            language: {
                search: "_INPUT_",
            }
        });

        if (typeof flatpickr !== 'undefined' && $('#payment_date_range').length) {
            if ($('#payment_date_range')[0]._flatpickr) {
                $('#payment_date_range')[0]._flatpickr.destroy();
            }
            $('#payment_date_range').flatpickr({
                mode: 'range',
                dateFormat: 'd-m-Y',
                allowInput: true,
                onChange: function(selectedDates, dateStr, instance) {
                    if (selectedDates.length === 2) {
                        $('#from_date').val(instance.formatDate(selectedDates[0], 'd-m-Y'));
                        $('#to_date').val(instance.formatDate(selectedDates[1], 'd-m-Y'));
                    } else if (selectedDates.length === 1) {
                        var d = instance.formatDate(selectedDates[0], 'd-m-Y');
                        $('#from_date').val(d);
                        $('#to_date').val(d);
                    } else {
                        $('#from_date').val('');
                        $('#to_date').val('');
                    }
                }
            });
        }

        $('#filter_btn').click(function() {
            table.ajax.reload();
        });

        $('#reset_btn').click(function() {
            $('#payment_type_filter').val('').trigger('change');
            $('#status_filter').val('').trigger('change');
            $('#payment_date_range').val('');
            if ($('#payment_date_range')[0] && $('#payment_date_range')[0]._flatpickr) {
                $('#payment_date_range')[0]._flatpickr.clear();
            }
            $('#from_date').val('');
            $('#to_date').val('');
            table.ajax.reload();
        });

        $(document).on('change', '.status-dropdown', function() {
            var $select = $(this);
            var id = $select.data('id');
            var newStatus = $select.val();

            $.ajax({
                url: "{{ url('payments/update_status') }}",
                type: "POST",
                data: {
                    _token: "{{ csrf_token() }}",
                    id: id,
                    status: newStatus
                },
                success: function(res) {
                    if (res.success) {
                        $('.status_msg_' + id).html('<span class="text-success">Status Changed</span>').fadeIn().delay(1200).fadeOut();
                        table.ajax.reload(null, false);
                    }
                },
                error: function(xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to update status';
                    $('.status_msg_' + id).html('<span class="text-danger small">' + msg + '</span>');
                    table.ajax.reload(null, false);
                }
            });
        });

        $(document).on('click', '.toggle-refs-btn', function() {
            var $btn = $(this);
            var $td = $btn.closest('td');
            var $extra = $td.find('.extra-refs');
            var moreCount = $btn.data('more');

            if ($extra.hasClass('d-none')) {
                $extra.removeClass('d-none');
                $btn.text('See less');
            } else {
                $extra.addClass('d-none');
                $btn.text('See more (+' + moreCount + ')');
            }
        });
    });

    function delete_data(url) {
        Swal.fire({
            title: 'Are you sure?',
            text: "This will delete the payment and REVERT the invoice balance!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = url;
            }
        });
    }
</script>
@endsection