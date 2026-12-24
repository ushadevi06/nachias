<div class="table-responsive">
    <table class="table premium-table mb-0 datatables-performance" style="width:100%">
        <thead>
            <tr>
                <th>#</th>
                <th>SUPPLIER NAME</th>
                <th>ORDER SUMMARY</th>
                <th>RECEIVED SUMMARY</th>
                <th class="text-center">DELIVERY PERF (%)</th>
                <th class="text-center">DELAY DAYS</th>
                <th class="text-center">QUALITY ISSUES</th>
                <th>CORRECTIVE ACTION</th>
                <th class="text-center">KPI RATING</th>
            </tr>
        </thead>
        <tbody></tbody>
        <tfoot>
            <tr class="fw-bold" style="background: #f1f5f9;">
                <td colspan="2" class="text-end">TOTAL / OVERALL</td>
                <td id="footer-perf-order-summary" class="text-start text-primary">-</td>
                <td id="footer-perf-received-summary" class="text-start">-</td>
                <td id="footer-perf-delivery" class="text-center">-</td>
                <td id="footer-perf-delay" class="text-center">-</td>
                <td id="footer-perf-quality" class="text-center text-danger">-</td>
                <td>-</td>
                <td id="footer-perf-kpi" class="text-center text-primary">-</td>
            </tr>
        </tfoot>
    </table>
</div>

<script>
    $(document).ready(function() {
        const $table = $('.datatables-performance');
        if (!$table.length || !$.fn.DataTable) return;

        if ($.fn.DataTable.isDataTable($table)) {
            $table.DataTable().clear().destroy();
        }

        $table.DataTable({
            destroy: true,
            processing: true,
            serverSide: true,
            pageLength: 10,
            bLengthChange: true,
            bFilter: true,
            bInfo: true,
            bAutoWidth: false,
            ajax: {
                url: window.location.pathname,
                data: function(d) {
                    d.report_type = 'performance-report';
                    d.from_date = $('.start_date').val();
                    d.to_date = $('.end_date').val();
                    d.supplier_id = $('select[name="supplier_id"]').val();
                }
            },
            columns: [
                { data: 'DT_RowIndex', orderable: false, searchable: false },
                { data: 'supplier_name' },
                { data: 'order_summary', orderable: false },
                { data: 'received_summary', orderable: false },
                { data: 'delivery_perf', className: 'text-center', orderable: false },
                { data: 'delay_days', className: 'text-center', orderable: false },
                { data: 'quality_issues', className: 'text-center', orderable: false },
                { data: 'corrective_action', orderable: false },
                { data: 'kpi_rating', className: 'text-center', orderable: false }
            ],
            drawCallback: function(settings) {
                var json = settings.json;
                if (json && json.totals) {
                    $('#footer-perf-order-summary').text(json.totals.order_summary || '-');
                    $('#footer-perf-received-summary').text(json.totals.received_summary || '-');
                    $('#footer-perf-delivery').text(json.totals.delivery_perf || 'N/A');
                    $('#footer-perf-delay').text(json.totals.delay_days || '0 days');
                    $('#footer-perf-quality').text(json.totals.quality_issues || '-');
                    $('#footer-perf-kpi').text(json.totals.kpi_rating || '-');
                }
            },
            language: {
                emptyTable: 'No supplier performance data found.'
            }
        });
    });
</script>
