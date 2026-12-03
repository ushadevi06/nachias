<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::capture());
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

use App\Models\SalesOrder;

$rawOrderNos = $_GET['order_no'] ?? '100011162,100011160';
$orderNos = array_values(array_filter(array_map('trim', explode(',', $rawOrderNos))));

$orders = SalesOrder::with([
    'customer',
    'brand',
    'store',
    'salesAgent',
    'zone',
    'items.color',
    'items.size',
    'items.stockEntryItem',
])
    ->whereIn('order_no', $orderNos)
    ->orderBy('id', 'asc')
    ->get();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="orderaxe_synced_' . implode('_', $orderNos) . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'SO No', 'Orderaxe Order No', 'Orderaxe ID', 'Customer', 'SO Date', 'Sales Executive',
        'Status', 'Row #', 'Art No', 'Item Name', 'SKU / Barcode', 'Stock Entry Item ID',
        'Color', 'Sleeve', 'Size', 'Qty', 'MRP', 'Rate', 'Amount'
    ]);
    foreach ($orders as $order) {
        foreach ($order->items as $idx => $item) {
            $sleeve = is_array($item->sleeve) ? implode(', ', $item->sleeve) : ($item->sleeve ?? '');
            fputcsv($out, [
                $order->so_no,
                $order->order_no,
                $order->orderaxe_id,
                $order->customer->name ?? '-',
                $order->so_date ? $order->so_date->format('d-m-Y') : '',
                $order->salesAgent->name ?? '-',
                $order->status,
                $idx + 1,
                $item->art_no,
                $item->item_name,
                $item->sku,
                $item->stock_entry_item_id,
                $item->api_color ?: ($item->color->color_name ?? '-'),
                $sleeve,
                $item->size->name ?? $item->size_id ?? '-',
                $item->qty,
                $item->mrp,
                $item->rate,
                $item->amount,
            ]);
        }
    }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orderaxe Synced Data — <?= htmlspecialchars(implode(', ', $orderNos)) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f5f6fa; font-size: 13px; }
        .table-scroll { max-height: 520px; overflow-y: auto; }
        .table-scroll thead th { position: sticky; top: 0; background: #f8f9fa; z-index: 2; }
        .summary-card { border-left: 4px solid #696cff; }
    </style>
</head>
<body class="p-3 p-md-4">
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="mb-0 fw-bold">Orderaxe Synced Orders Data</h4>
            <small class="text-muted">Order No(s): <?= htmlspecialchars(implode(', ', $orderNos)) ?></small>
        </div>
        <div class="d-flex gap-2 align-items-center">
            <form method="get" class="d-flex gap-2">
                <input type="text" name="order_no" class="form-control form-control-sm" style="width: 240px;"
                       value="<?= htmlspecialchars($rawOrderNos) ?>" placeholder="Order No(s), comma separated">
                <button type="submit" class="btn btn-sm btn-primary">Load</button>
            </form>
            <a href="?order_no=<?= urlencode($rawOrderNos) ?>&export=csv" class="btn btn-sm btn-success">Export CSV</a>
        </div>
    </div>

    <?php if ($orders->isEmpty()): ?>
        <div class="alert alert-warning">No synced orders found for Order No(s): <?= htmlspecialchars(implode(', ', $orderNos)) ?></div>
    <?php endif; ?>

    <?php foreach ($orders as $order): ?>
        <div class="card shadow-sm mb-4 summary-card">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <div>
                    <h5 class="mb-1 fw-bold">
                        <?= htmlspecialchars($order->so_no) ?>
                        <span class="badge bg-info text-dark ms-1">Orderaxe #<?= htmlspecialchars($order->order_no) ?></span>
                        <span class="badge bg-secondary ms-1"><?= htmlspecialchars($order->status) ?></span>
                    </h5>
                    <div class="text-muted small">
                        <strong>Customer:</strong> <?= htmlspecialchars($order->customer->name ?? '-') ?>
                        (<?= htmlspecialchars($order->customer->code ?? '-') ?>)
                        &nbsp;|&nbsp; <strong>SO Date:</strong> <?= $order->so_date ? $order->so_date->format('d-m-Y') : '-' ?>
                        &nbsp;|&nbsp; <strong>Sales Exec:</strong> <?= htmlspecialchars($order->salesAgent->name ?? '-') ?>
                        &nbsp;|&nbsp; <strong>Orderaxe ID:</strong> <code><?= htmlspecialchars($order->orderaxe_id ?? '-') ?></code>
                    </div>
                </div>
                <div class="d-flex gap-3 align-items-center">
                    <div class="text-end">
                        <div class="small text-muted">Rows / Total Qty</div>
                        <div class="fw-bold"><?= number_format($order->items->count()) ?> rows / <?= number_format((float)$order->items->sum('qty'), 2) ?> pcs</div>
                    </div>
                    <div class="text-end">
                        <div class="small text-muted">Total Amount</div>
                        <div class="fw-bold text-primary">₹<?= number_format((float)$order->total_amount, 2) ?></div>
                    </div>
                    <input type="text" class="form-control form-control-sm order-search" style="width: 220px;"
                           data-target="table-<?= $order->id ?>" placeholder="Search Art No / SKU / Size...">
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive table-scroll">
                    <table class="table table-sm table-bordered table-hover mb-0" id="table-<?= $order->id ?>">
                        <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Art No</th>
                            <th>Item Name</th>
                            <th>Finished Code</th>
                            <th>SKU / Barcode</th>
                            <th>Stock Entry ID</th>
                            <th>Color</th>
                            <th>Sleeve</th>
                            <th>Size</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">MRP</th>
                            <th class="text-end">Rate</th>
                            <th class="text-end">Amount</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($order->items as $idx => $item): ?>
                            <?php
                            $sleeve = is_array($item->sleeve) ? implode(', ', $item->sleeve) : ($item->sleeve ?? '-');
                            $colorName = $item->api_color ?: ($item->color->color_name ?? '-');
                            $sizeName = $item->size->name ?? $item->size_id ?? '-';
                            $finishedCode = $item->stockEntryItem->finished_item_code ?? '-';
                            ?>
                            <tr>
                                <td><?= $idx + 1 ?></td>
                                <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($item->art_no ?? '-') ?></span></td>
                                <td><?= htmlspecialchars($item->item_name ?? '-') ?></td>
                                <td><?= htmlspecialchars($finishedCode) ?></td>
                                <td><code><?= htmlspecialchars($item->sku ?? '-') ?></code></td>
                                <td><?= $item->stock_entry_item_id ? htmlspecialchars((string)$item->stock_entry_item_id) : '<span class="text-danger">NULL</span>' ?></td>
                                <td><?= htmlspecialchars($colorName) ?></td>
                                <td><?= htmlspecialchars($sleeve ?: '-') ?></td>
                                <td><?= htmlspecialchars((string)$sizeName) ?></td>
                                <td class="text-end fw-semibold"><?= number_format((float)$item->qty, 2) ?></td>
                                <td class="text-end">₹<?= number_format((float)$item->mrp, 2) ?></td>
                                <td class="text-end">₹<?= number_format((float)$item->rate, 2) ?></td>
                                <td class="text-end fw-bold">₹<?= number_format((float)$item->amount, 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<script>
document.querySelectorAll('.order-search').forEach(function (input) {
    input.addEventListener('input', function () {
        const term = this.value.trim().toLowerCase();
        const rows = document.querySelectorAll('#' + this.dataset.target + ' tbody tr');
        rows.forEach(function (row) {
            row.style.display = (!term || row.textContent.toLowerCase().includes(term)) ? '' : 'none';
        });
    });
});
</script>
</body>
</html>
