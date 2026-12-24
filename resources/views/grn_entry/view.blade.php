@extends('layouts.common')
@section('title', 'GRN Entry - ' . env('WEBSITE_NAME'))
@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            <div class="table-header-box">
                <h4>GRN Entry</h4>
                <a class="btn btn-primary" href="{{ url('grn_entries/add') }}">
                    <i class="menu-icon icon-base ri ri-add-circle-line"></i> Add
                </a>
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
                            <div class="col-md-4 col-lg-3 state">
                                <select name="supplier_id" id="supplier_id" class="form-select select2" data-placeholder="Select Supplier">
                                    <option value="">Select Supplier</option>
                                    @foreach($suppliers as $supplier)
                                        <option value="{{ $supplier->id }}">{{ $supplier->name }}({{ $supplier->code }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 col-lg-3 status">
                                <select name="status" id="status" class="form-select select2" data-placeholder="Select Status">
                                    <option value="">Select Status</option>
                                    <option value="Draft">Draft</option>
                                    <option value="Received">Received</option>
                                    <option value="Partially Received">Partially Received</option>
                                    <option value="Invoiced">Invoiced</option>
                                    <option value="Cancelled">Cancelled</option>
                                </select>
                            </div>
                            <div class="col-md-4 col-lg-3">
                                <input type="text" id="date_range" class="form-control" placeholder="Select GRN Date Range">
                            </div>
                            <div class="col-md-3">
                                <button type="button" class="btn btn-primary" id="btn-filter">Filter</button>
                                <button type="button" class="btn btn-secondary" id="btn-reset">Reset</button>
                            </div>
                        </div>
                    </div>
                    <div class="card-datatable">
                        <table class="table nowrap w-100" id="grn-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>GRN No.</th>
                                    <th>GRN Date</th>
                                    <th>PO Invoice No.</th>
                                    <th>Supplier Name</th>
                                    <th>Total Items / Qty</th>
                                    <th>Amount (₹)</th>
                                    <th>Created By</th>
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
<script>
    $(function() {
        let table = $('#grn-table').DataTable({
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
                url: "{{ url('grn_entries') }}",
                data: function(d) {
                    d.supplier_id = $('#supplier_id').val();
                    d.status = $('#status').val();
                    d.date_range = $('#date_range').val();
                }
            },
            columns: [
                {data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false},
                {data: 'grn_number', name: 'grn_number'},
                {data: 'grn_date', name: 'grn_date'},
                {data: 'po_invoice_no', name: 'po_invoice_no'},
                {data: 'supplier_name', name: 'supplier_name'},
                {data: 'total_qty', name: 'total_qty'},
                {data: 'amount', name: 'amount'},
                {data: 'created_by', name: 'created_by', orderable: false},
                {data: 'status', name: 'status', orderable: false, searchable: false},
                {data: 'action', name: 'action', orderable: false, searchable: false}
            ]
        });

        $('#date_range').flatpickr({
            mode: "range",
            dateFormat: "d-m-Y"
        });

        $('#btn-filter').click(function() {
            table.ajax.reload();
        });

        $('#btn-reset').click(function() {
            $('#supplier_id').val('').trigger('change');
            $('#status').val('').trigger('change');
            if ($('#date_range')[0]._flatpickr) {
                $('#date_range')[0]._flatpickr.clear();
            } else {
                $('#date_range').val('');
            }
            table.ajax.reload();
        });
    });

    function delete_data(url) {
        if (confirm('Are you sure you want to delete this GRN entry?')) {
            $.post(url, {
                _token: "{{ csrf_token() }}",
            }, function(res) {
                if (res.success) {
                    $('#grn-table').DataTable().ajax.reload();
                }
            });
        }
    }
</script>
@endsection
