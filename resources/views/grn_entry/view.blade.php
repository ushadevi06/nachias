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

<!-- Delete Reason Modal -->
<div class="modal fade" id="deleteGrnModal" tabindex="-1" aria-labelledby="deleteGrnModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteGrnModalLabel">Delete GRN Entry</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Please enter a reason for deleting this GRN entry:</p>
                <textarea id="grn_delete_reason" class="form-control" rows="3" maxlength="500" placeholder="e.g., Wrong brand entered in PO Invoice"></textarea>
                <div id="grn_delete_reason_error" class="text-danger small mt-1 d-none">Delete reason is required.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmGrnDeleteBtn">Delete</button>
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

    let pendingDeleteGrnUrl = null;

    function openDeleteGrnModal(url) {
        pendingDeleteGrnUrl = url;
        $('#grn_delete_reason').val('').removeClass('is-invalid');
        $('#grn_delete_reason_error').addClass('d-none');
        $('#deleteGrnModal').modal('show');
    }

    $('#confirmGrnDeleteBtn').on('click', function() {
        let reason = ($('#grn_delete_reason').val() || '').trim();
        if (!reason) {
            $('#grn_delete_reason').addClass('is-invalid');
            $('#grn_delete_reason_error').removeClass('d-none');
            return;
        }
        let $btn = $(this).prop('disabled', true);
        $.ajax({
            url: pendingDeleteGrnUrl,
            type: 'POST',
            data: {
                _token: "{{ csrf_token() }}",
                _method: 'DELETE',
                delete_reason: reason
            },
            success: function(res) {
                $('#deleteGrnModal').modal('hide');
                if (res.success) {
                    $('#grn-table').DataTable().ajax.reload(null, false);
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        text: res.message || 'GRN Entry deleted successfully',
                        timer: 2000,
                        showConfirmButton: false
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: res.message || 'Unable to delete GRN entry.'
                    });
                }
            },
            error: function(xhr) {
                let msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Unable to delete GRN entry.';
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: msg
                });
            },
            complete: function() {
                $btn.prop('disabled', false);
            }
        });
    });
</script>
@endsection
