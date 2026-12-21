<div class="table-responsive">
    <table class="table premium-table mb-0 datatables-accessories-consumption">
        <thead>
            <tr>
                <th>#</th>
                <th>JOB CARD DATE</th>
                <th>JOB CARD NO</th>
                <th>BRAND</th>
                <th class="text-center">AVG CONSUMPTION</th>
                <th class="text-center">COST/PC</th>
                <th class="text-center">STATUS</th>
            </tr>
        </thead>
        <tbody></tbody>
        <tfoot>
            <tr class="bg-light fw-bold">
                <td colspan="4" class="text-end">TOTAL</td>
                <td class="text-center text-primary" id="footer-acc-consumption-avg">-</td>
                <td class="text-center text-primary" id="footer-acc-consumption-cost">-</td>
                <td></td>
            </tr>
        </tfoot>
    </table>
</div>

<script>
    $(document).ready(function() {
        const $table = $('.datatables-accessories-consumption');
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
                    d.report_type = 'consumption-report';
                    d.from_date = $('.start_date').val();
                    d.to_date = $('.end_date').val();
                    d.supplier_id = $('select[name="supplier_id"]').val();
                    d.brand_id = $('select[name="brand_id"]').val();
                }
            },
            columns: [
                { data: 'DT_RowIndex', orderable: false, searchable: false },
                { data: 'date' },
                { data: 'job_card_no', className: 'fw-bold text-primary' },
                { data: 'brand' },
                { data: 'average', className: 'text-center fw-bold' },
                { data: 'cost_per_pc', className: 'text-center' },
                { data: 'status', className: 'text-center', orderable: false, searchable: false }
            ],
            drawCallback: function(settings) {
                var json = settings.json;
                if (json && json.totals) {
                    $('#footer-acc-consumption-avg').html(json.totals.avg_consumption || '-');
                    $('#footer-acc-consumption-cost').html(json.totals.avg_cost_per_pc || '-');
                }
            },
            language: {
                emptyTable: 'No data available in table'
            }
        });
    });
</script>
