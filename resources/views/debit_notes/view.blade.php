@extends('layouts.common')
@section('title', 'Debit Notes - ' . env('WEBSITE_NAME'))
@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            <div class="table-header-box">
                <h4>Debit Notes</h4>
                @if(auth()->id() == 1 || auth()->user()->can('create debit-notes'))
                <a class="btn btn-primary" href="{{ url('debit_notes/add') }}">
                    <i class="menu-icon icon-base ri ri-add-circle-line"></i> Add
                </a>
                @endif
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
                            <div class="col-md-4 col-lg-3 status">
                                <select name="supplier_id" id="supplier_id" class="form-select select2" data-placeholder="Select Supplier">
                                    <option value="">Select Supplier</option>
                                    @foreach($suppliers as $supplier)
                                        <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 col-lg-3">
                                <input type="text" id="debit_note_date_range" class="form-control" placeholder="Select Date Range">
                            </div>
                            <div class="col-md-3">
                                <button type="button" class="btn btn-primary" id="filter_btn">Filter</button>
                                <button type="button" class="btn btn-secondary" id="reset_btn">Reset</button>
                            </div>
                        </div>
                    </div>

                    <div class="card-datatable table-responsive">
                        <table class="datatables-debit-notes table nowrap w-100" id="debit_notes_table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Debit Note No.</th>
                                    <th>Date</th>
                                    <th>Invoice / Stock No.</th>
                                    <th>Supplier Name</th>
                                    <th>Total Qty</th>
                                    <th>Subtotal</th>
                                    <th>Discount Amount</th>
                                    <th>Taxable Value</th>
                                    <th>Total Amount</th>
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
    $(document).ready(function() {
        if ($('#debit_note_date_range').length) {
            $('#debit_note_date_range').flatpickr({
                mode: 'range',
                dateFormat: 'd-m-Y',
                allowInput: true
            });
        }

        let table = $('#debit_notes_table').DataTable({
            responsive: true,
            paging: true,
            autoWidth: false,
            searching: true,
            ordering: true,
            info: true,
            lengthChange: true,
            processing: true,
            serverSide: true,
            ajax: {
                url: "{{ url('debit_notes') }}",
                data: function(d) {
                    d.supplier_id = $('#supplier_id').val();
                    d.date_range = $('#debit_note_date_range').val();
                }
            },
            columns: [
                { data: 'DT_RowIndex', name: 'DT_RowIndex' },
                { data: 'debit_note_no', name: 'debit_note_no' },
                { data: 'debit_note_date', name: 'debit_note_date' },
                { data: 'purchase_invoice_no', name: 'purchase_invoice_no' },
                { data: 'supplier_name', name: 'supplier_name' },
                { data: 'total_qty', name: 'total_qty' },
                { data: 'sub_total', name: 'sub_total' },
                { data: 'discount_amount', name: 'discount_amount' },
                { data: 'taxable_value', name: 'taxable_value' },
                { data: 'grand_total', name: 'grand_total' },
                { data: 'status', name: 'status' },
                { data: 'action', name: 'action', orderable: false, searchable: false }
            ]
        });

        $('#filter_btn').click(function() {
            table.ajax.reload();
        });

        $('#reset_btn').click(function() {
            $('#supplier_id').val('').trigger('change');
            $('#debit_note_date_range').val('');
            if ($('#debit_note_date_range')[0] && $('#debit_note_date_range')[0]._flatpickr) {
                $('#debit_note_date_range')[0]._flatpickr.clear();
            }
            table.ajax.reload();
        });

        $(document).on('change', '.status-dropdown', function() {
            let debitNoteId = $(this).data('id');
            let status = $(this).val();
            let $select = $(this);
            let statusMsg = $('.status_msg_' + debitNoteId);
            
            $.ajax({
                url: "{{ url('debit_notes/status') }}/" + debitNoteId,
                type: 'POST',
                data: {
                    _token: "{{ csrf_token() }}",
                    status: status
                },
                success: function(response) {
                    if (response.success) {
                        let msg = '<span class="text-success">Status Changed</span>';
                        $('.status_msg_' + debitNoteId).html(msg).fadeIn().delay(1200).fadeOut();
                        if (status === 'Approved') {
                            $select.find('option[value="Draft"], option[value="Cancelled"]').prop('disabled', true);
                        } else if (status !== 'Draft') {
                            $select.find('option[value="Draft"]').prop('disabled', true);
                        }
                        table.ajax.reload(null, false);
                    } else {
                        alert('Status update failed');
                    }
                }.bind(this),
            });
        });
    });
</script>
@endsection
