<div class="table-responsive">
    <table class="table premium-table mb-0 datatables-consumption">
        <thead>
            <tr>
                <th>#</th>
                <th>JOB CARD DATE</th>
                <th>JOB CARD NO</th>
                <th>BRAND</th>
                <th class="text-center">WIDTH</th>
                <th>STYLE</th>
                <th class="text-center">ISSUE MTRS</th>
                <th class="text-center">FABRIC USED (MTR)</th>
                <th class="text-center">WASTAGE (MTR)</th>
                <th class="text-center">TOTAL QTY</th>
                <th>ISSUE PLANT</th>
                <th class="text-center">AVG CONSUMPTION (MTR/PC)</th>
                <th class="text-center">FABRIC COST/PC</th>
                <th class="text-center">ACCESSORIES COST/PC</th>
                <th class="text-center">DHOTI COST/PC</th>
                <th class="text-center">STATUS</th>
            </tr>
        </thead>
        <tbody></tbody>
        <tfoot>
            <tr class="bg-light fw-bold">
                <td colspan="6" class="text-end">TOTAL</td>
                <td id="footer-consumption-issue-mtrs" class="text-center text-primary">0.00</td>
                <td id="footer-consumption-fabric" class="text-center text-primary">0.00</td>
                <td id="footer-consumption-wastage" class="text-center text-primary">0.00</td>
                <td id="footer-consumption-garments" class="text-center text-primary">0.00</td>
                <td></td>
                <td id="footer-consumption-avg" class="text-center text-primary">0.000</td>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
            </tr>
        </tfoot>
    </table>
</div>

<script>
    $(document).ready(function() {
        const $table = $('.datatables-consumption');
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
                { data: 'width', className: 'text-center', defaultContent: '-' },
                { data: 'style' },
                { data: 'issue_mtrs', className: 'text-center' },
                { data: 'total_fabric', className: 'text-center' },
                { data: 'wastage', className: 'text-center' },
                { data: 'total_garments', className: 'text-center' },
                { data: 'issue_plant' },
                { data: 'average', className: 'text-center fw-bold' },
                { data: 'cost_per_pc', className: 'text-center' },
                { data: 'rm_cost_per_pc', className: 'text-center' },
                { data: 'dhoti_cost_per_pc', className: 'text-center' },
                { data: 'status', className: 'text-center', orderable: false, searchable: false }
            ],
            drawCallback: function(settings) {
                var json = settings.json;
                if (json && json.totals) {
                    var garments = parseFloat((json.totals.total_garments || '0').replace(/,/g, ''));
                    var fabric = parseFloat((json.totals.total_fabric || '0').replace(/,/g, ''));
                    var avg = garments > 0 ? (fabric / garments).toFixed(3) : '0.000';

                    $('#footer-consumption-fabric').html(json.totals.total_fabric || '0.00');
                    $('#footer-consumption-wastage').html(json.totals.total_wastage || '0.00');
                    $('#footer-consumption-garments').html(json.totals.total_garments || '0');
                    $('#footer-consumption-issue-mtrs').html(json.totals.total_issue_mtrs || '0.00');
                    $('#footer-consumption-avg').html(avg);
                }
            },
            language: {
                emptyTable: 'No data available in table'
            }
        });
    });
</script>
