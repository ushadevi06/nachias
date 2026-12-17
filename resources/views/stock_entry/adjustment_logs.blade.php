@extends('layouts.common')
@section('title', 'Stock Adjustment Logs - ' . env('WEBSITE_NAME'))
@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-12 d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0">Stock Adjustment Logs</h4>
            <div class="d-flex gap-2">
                <a href="{{ url('/stock_entries') }}" class="btn btn-outline-secondary">
                    <i class="ri ri-arrow-left-line back-arrow"></i> Back
                </a>
                @if(auth()->id() == 1 || auth()->user()->can('create stock-entry-raw-materials'))
                    <a href="{{ route('stock_entries.fabric_adjust_closing_page') }}" class="btn btn-primary">
                        <i class="menu-icon icon-base ri ri-add-circle-line"></i> Add Adjustment
                    </a>
                @endif
            </div>
        </div>
    </div>

    @include('flash_messages')

    <div class="row">
        <div class="col-lg-12">
            <div class="card">
                <div class="card-body">
                    <div class="card-datatable table-responsive">
                        <table class="table table-hover datatables-logs w-100">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Adjustment No</th>
                                    <th>Date & Time</th>
                                    <th>Brand</th>
                                    <th>Style</th>
                                    <th>Created By</th>
                                    <th>Approved By</th>
                                    <th>Reason</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @if($logs->count() > 0)
                                @foreach($logs as $index => $log)
                                <tr>
                                    <td>{{ $index + 1 }}</td>
                                    <td><span class="badge bg-label-primary">{{ preg_replace('/(-A\d+)?(-L\d+)?$/', '', $log->adjustment_no) }}</span></td>
                                    <td data-order="{{ $log->created_at->timestamp }}">
                                        <span class="fw-medium">{{ $log->created_at->format('d-m-Y') }}</span><br>
                                        <small class="text-muted">{{ $log->created_at->format('h:i A') }}</small>
                                    </td>
                                    <td>{{ $log->stockEntryItem->brand->brand_name ?? '-' }}</td>
                                    <td>{{ $log->stockEntryItem->style->style_name ?? '-' }}</td>
                                    <td>{{ $log->creator->name ?? '-' }}</td>
                                    <td>{{ $log->approved_by }}</td>
                                    <td>
                                        <span class="text-wrap d-inline-block" style="max-width: 240px;">{{ $log->reason }}</span>
                                    </td>
                                    <td>
                                        <div class="button-box">
                                            <a href="{{ route('stock_entries.adjustment_log_view', $log->id) }}" class="btn btn-view" title="View Details">
                                                <i class="icon-base ri ri-eye-line"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                @endforeach
                                @else
                                <tr>
                                    <td colspan="9" class="text-center py-4">
                                        <div class="empty-state">
                                            <i class="ri-history-line ri-48px text-muted mb-3 d-block"></i>
                                            <p class="mb-0">No adjustment logs found.</p>
                                        </div>
                                    </td>
                                </tr>
                                @endif
                            </tbody>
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
        const $table = $('.datatables-logs');
        const hasData = $table.find('tbody tr').length > 0 && !$table.find('tbody tr td[colspan]').length;

        if (hasData) {
            const dt = $table.DataTable({
                responsive: false,
                scrollX: false,
                autoWidth: false,
                serverSide: false,
                ajax: null,
                paging: true,
                searching: true,
                order: [[2, 'desc']],
                pageLength: 25,
                columnDefs: [
                    { targets: 0, orderable: false, searchable: false },
                    { targets: -1, orderable: false, searchable: false }
                ],
                buttons: [
                    {
                        extend: 'collection',
                        className: 'btn btn-label-secondary dropdown-toggle mx-3',
                        text: '<i class="ri ri-external-link-line me-sm-1"></i> <span class="d-none d-sm-inline-block">Export</span>',
                        buttons: [
                            {
                                extend: 'print',
                                text: '<i class="ri ri-printer-line me-1"></i>Print',
                                className: 'dropdown-item'
                            },
                            {
                                extend: 'csv',
                                text: '<i class="ri ri-file-text-line me-1"></i>Csv',
                                className: 'dropdown-item'
                            },
                            {
                                extend: 'excel',
                                text: '<i class="ri ri-file-excel-line me-1"></i>Excel',
                                className: 'dropdown-item'
                            }
                        ]
                    }
                ]
            });

            const updateRowNumbers = function() {
                let i = 1;
                dt.cells(null, 0, { search: 'applied', order: 'applied' }).every(function() {
                    this.data(i++);
                });
            };
            dt.on('order.dt search.dt', updateRowNumbers);
            updateRowNumbers();

            $('div.head-label').html('<h6 class="mb-0">History of Adjustments</h6>');
        } else {
            console.log('No adjustment logs found - DataTable not initialized');
        }
    });
</script>
<style>
    .text-wrap {
        white-space: normal !important;
    }
    .badge {
        text-transform: none;
    }
    .card-datatable.table-responsive {
        overflow-x: visible;
    }
    table.datatables-logs {
        width: 100% !important;
    }
</style>
@endsection
