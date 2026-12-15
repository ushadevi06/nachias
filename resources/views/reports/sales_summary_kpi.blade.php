<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-transparent d-flex flex-wrap align-items-center justify-content-between py-3 border-bottom">
        <div>
            <h5 class="fw-bold mb-0 text-dark">
                <i class="ri ri-bar-chart-box-line text-primary me-2"></i>Sales, Returns & Net Sales Summary
            </h5>
        </div>
        
        <!-- Interactive Period Selector Pills + MIS PDF Export -->
        <div class="d-flex flex-wrap align-items-center gap-2 mt-2 mt-sm-0">
            <div class="btn-group kpi-period-group" role="group" aria-label="Sales Period Filter">
                <button type="button" class="btn btn-sm sales-period-btn active" data-target="period-all">
                    <i class="ri ri-layout-grid-line me-1"></i> ALL CARDS
                </button>
                <button type="button" class="btn btn-sm sales-period-btn" data-target="period-today">
                    <i class="ri ri-sun-line me-1"></i> TODAY
                </button>
                <button type="button" class="btn btn-sm sales-period-btn" data-target="period-monthly">
                    <i class="ri ri-calendar-line me-1"></i> MONTHLY
                </button>
                <button type="button" class="btn btn-sm sales-period-btn" data-target="period-yearly">
                    <i class="ri ri-calendar-2-line me-1"></i> YEARLY
                </button>
            </div>
            <div class="d-flex align-items-center gap-1">
                <input type="date" id="dailySalesMisDate" class="form-control form-control-sm" value="{{ date('Y-m-d') }}" title="As On Date for MIS Report" style="width: 132px;">
                <button type="button" id="btnExportDailySalesMisPdf" class="btn btn-sm btn-danger text-nowrap" title="Preview Daily Sales MIS PDF">
                    <i class="ri ri-file-pdf-2-line me-1"></i> Preview MIS PDF
                </button>
            </div>
        </div>
    </div>
    
    <div class="card-body py-4">
        <div class="row g-3 g-lg-4 align-items-stretch">
            <!-- 1. TODAY SALES CARD -->
            <div class="col-lg-4 col-md-6 period-card" id="period-today">
                <div class="card h-100 border-0 shadow-sm rounded-3 overflow-hidden kpi-hover-card kpi-card-today">
                    <div class="card-body p-3 p-xl-4 d-flex flex-column">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <span class="badge bg-success text-white px-3 py-2 fw-bold kpi-period-badge">
                                <i class="ri ri-sun-line me-1"></i> TODAY SALES
                            </span>
                            <span class="text-muted small fw-semibold">{{ date('d M Y') }}</span>
                        </div>

                        <!-- Net Sales Highlight -->
                        <div class="bg-white p-3 rounded-3 mb-3 kpi-inner-box flex-grow-1 d-flex flex-column">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-muted fw-bold text-uppercase kpi-label">Net Sales <span class="fw-normal text-lowercase">(sales - returns)</span></span>
                                <span class="badge border fw-semibold kpi-wot-tag">WOT</span>
                            </div>
                            <div class="my-auto py-1">
                                <div class="kpi-hero-qty text-success mb-1">{{ number_format($today_net_qty) }} Items</div>
                                <div class="fw-bold text-success kpi-hero-amount">₹{{ formatIndianCurrency($today_net_wot) }}</div>
                            </div>
                        </div>

                        <!-- Breakdown Grid -->
                        <div class="row g-2 mt-auto">
                            <div class="col-6">
                                <div class="p-2 px-3 bg-white rounded-3 kpi-sub-box h-100">
                                    <span class="text-muted d-block fw-semibold kpi-sub-label">Gross Sales</span>
                                    <small class="text-muted d-block fw-medium kpi-sub-qty">{{ number_format($today_sales_qty) }} Items</small>
                                    <strong class="text-dark d-block kpi-sub-val">₹{{ formatIndianCurrency($today_sales_wot) }}</strong>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-2 px-3 bg-white rounded-3 kpi-sub-box h-100">
                                    <span class="text-muted d-block fw-semibold kpi-sub-label">Sales Return</span>
                                    <small class="text-danger d-block fw-medium kpi-sub-qty">{{ number_format($today_return_qty) }} Items</small>
                                    <strong class="text-danger d-block kpi-sub-val">₹{{ formatIndianCurrency($today_return_wot) }}</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. MONTHLY SALES CARD -->
            <div class="col-lg-4 col-md-6 period-card" id="period-monthly">
                <div class="card h-100 border-0 shadow-sm rounded-3 overflow-hidden kpi-hover-card kpi-card-monthly">
                    <div class="card-body p-3 p-xl-4 d-flex flex-column">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <span class="badge bg-primary text-white px-3 py-2 fw-bold kpi-period-badge">
                                <i class="ri ri-calendar-line me-1"></i> MONTHLY SALES
                            </span>
                            <span class="text-muted small fw-semibold">{{ date('M Y') }}</span>
                        </div>

                        <!-- Net Sales Highlight -->
                        <div class="bg-white p-3 rounded-3 mb-3 kpi-inner-box flex-grow-1 d-flex flex-column">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-muted fw-bold text-uppercase kpi-label">Net Sales <span class="fw-normal text-lowercase">(sales - returns)</span></span>
                                <span class="badge border fw-semibold kpi-wot-tag">WOT</span>
                            </div>
                            <div class="my-auto py-1">
                                <div class="kpi-hero-qty text-primary mb-1">{{ number_format($month_net_qty) }} Items</div>
                                <div class="fw-bold text-primary kpi-hero-amount">₹{{ formatIndianCurrency($month_net_wot) }}</div>
                            </div>
                        </div>

                        <!-- Breakdown Grid -->
                        <div class="row g-2 mt-auto">
                            <div class="col-6">
                                <div class="p-2 px-3 bg-white rounded-3 kpi-sub-box h-100">
                                    <span class="text-muted d-block fw-semibold kpi-sub-label">Gross Sales</span>
                                    <small class="text-muted d-block fw-medium kpi-sub-qty">{{ number_format($month_sales_qty) }} Items</small>
                                    <strong class="text-dark d-block kpi-sub-val">₹{{ formatIndianCurrency($month_sales_wot) }}</strong>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-2 px-3 bg-white rounded-3 kpi-sub-box h-100">
                                    <span class="text-muted d-block fw-semibold kpi-sub-label">Sales Return</span>
                                    <small class="text-danger d-block fw-medium kpi-sub-qty">{{ number_format($month_return_qty) }} Items</small>
                                    <strong class="text-danger d-block kpi-sub-val">₹{{ formatIndianCurrency($month_return_wot) }}</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. YEARLY SALES CARD -->
            @php
                $is2026 = (int) date('Y') === 2026;
                $chrixQty2026 = $is2026 ? 139885 : 0;
                $chrixVal2026 = $is2026 ? 64298279 : 0;
                $displayYearNetWot = $year_net_wot + $chrixVal2026;
                $displayYearNetQty = $year_net_qty + $chrixQty2026;
                $displayYearSalesWot = $year_sales_wot + $chrixVal2026;
                $displayYearSalesQty = $year_sales_qty + $chrixQty2026;
            @endphp
            <div class="col-lg-4 col-md-12 period-card" id="period-yearly">
                <div class="card h-100 border-0 shadow-sm rounded-3 overflow-hidden kpi-hover-card kpi-card-yearly">
                    <div class="card-body p-3 p-xl-4 d-flex flex-column">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <span class="badge bg-warning text-dark px-3 py-2 fw-bold kpi-period-badge">
                                <i class="ri ri-calendar-2-line me-1"></i> YEARLY SALES
                            </span>
                            <span class="text-muted small fw-semibold">{{ date('Y') }}</span>
                        </div>

                        <!-- Net Sales Highlight -->
                        <div class="bg-white p-3 rounded-3 mb-3 kpi-inner-box flex-grow-1 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="text-muted fw-bold text-uppercase kpi-label">Net Sales <span class="fw-normal text-lowercase">(sales - returns)</span></span>
                                    <span class="badge border fw-semibold kpi-wot-tag">WOT</span>
                                </div>
                                <div class="kpi-hero-qty mb-1" style="color: #b45309;">{{ number_format($displayYearNetQty) }} Items</div>
                                <div class="fw-bold kpi-hero-amount" style="color: #b45309;">₹{{ formatIndianCurrency($displayYearNetWot) }}</div>
                            </div>
                            @if($is2026)
                                <div class="mt-2 pt-2 border-top kpi-chrix-note">
                                    Incl. Chrix: <strong>+{{ number_format($chrixQty2026) }} Items</strong> | <strong>+₹{{ formatIndianCurrency($chrixVal2026) }}</strong>
                                </div>
                            @endif
                        </div>

                        <!-- Breakdown Grid -->
                        <div class="row g-2 mt-auto">
                            <div class="col-6">
                                <div class="p-2 px-3 bg-white rounded-3 kpi-sub-box h-100">
                                    <span class="text-muted d-block fw-semibold kpi-sub-label">Gross Sales</span>
                                    <small class="text-muted d-block fw-medium kpi-sub-qty">{{ number_format($displayYearSalesQty) }} Items</small>
                                    <strong class="text-dark d-block kpi-sub-val">₹{{ formatIndianCurrency($displayYearSalesWot) }}</strong>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-2 px-3 bg-white rounded-3 kpi-sub-box h-100">
                                    <span class="text-muted d-block fw-semibold kpi-sub-label">Sales Return</span>
                                    <small class="text-danger d-block fw-medium kpi-sub-qty">{{ number_format($year_return_qty) }} Items</small>
                                    <strong class="text-danger d-block kpi-sub-val">₹{{ formatIndianCurrency($year_return_wot) }}</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .kpi-hover-card {
        transition: transform 0.22s ease, box-shadow 0.22s ease;
    }
    .kpi-hover-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08) !important;
    }
    .kpi-card-today {
        background: linear-gradient(155deg, #f3fdf6 0%, #e6f6ea 100%);
        border-left: 4px solid #28a745 !important;
    }
    .kpi-card-monthly {
        background: linear-gradient(155deg, #f4f5ff 0%, #e7e9ff 100%);
        border-left: 4px solid var(--bs-primary, #696cff) !important;
    }
    .kpi-card-yearly {
        background: linear-gradient(155deg, #fffdf2 0%, #fef3c7 100%);
        border-left: 4px solid #f59e0b !important;
    }
    .kpi-period-badge {
        font-size: 0.85rem;
        letter-spacing: 0.04em;
    }
    .kpi-inner-box {
        border: 1px solid rgba(15, 23, 42, 0.07);
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03);
    }
    .kpi-label {
        font-size: 0.78rem;
        letter-spacing: 0.03em;
        color: #334155 !important;
    }
    .kpi-period-group .sales-period-btn {
        color: #475569;
        background-color: #ffffff;
        border: 1px solid #cbd5e1;
        font-weight: 600;
        transition: all 0.15s ease;
    }
    .kpi-period-group .sales-period-btn:hover {
        background-color: #f8fafc;
        color: #0f172a;
    }
    .kpi-period-group .sales-period-btn.active[data-target="period-all"] {
        background-color: #334155;
        border-color: #334155;
        color: #ffffff;
    }
    .kpi-period-group .sales-period-btn.active[data-target="period-today"] {
        background-color: #16a34a;
        border-color: #16a34a;
        color: #ffffff;
    }
    .kpi-period-group .sales-period-btn.active[data-target="period-monthly"] {
        background-color: var(--bs-primary, #696cff);
        border-color: var(--bs-primary, #696cff);
        color: #ffffff;
    }
    .kpi-period-group .sales-period-btn.active[data-target="period-yearly"] {
        background-color: #f59e0b;
        border-color: #f59e0b;
        color: #0f172a;
    }
    .kpi-wot-tag {
        font-size: 0.7rem;
        padding: 0.22rem 0.5rem;
        background-color: #f1f5f9;
        color: #475569;
        border-color: #cbd5e1 !important;
    }
    .kpi-chrix-note {
        font-size: 0.75rem;
        color: #475569;
    }
    .kpi-hero-qty {
        font-size: clamp(1.2rem, 1.65vw, 1.5rem);
        font-weight: 700;
        line-height: 1.25;
        font-variant-numeric: tabular-nums;
    }
    .kpi-hero-amount {
        font-size: clamp(1.35rem, 2vw, 1.75rem);
        line-height: 1.2;
        font-variant-numeric: tabular-nums;
    }
    .kpi-sub-box {
        border: 1px solid rgba(15, 23, 42, 0.07);
    }
    .kpi-sub-label {
        font-size: 0.82rem;
        color: #334155 !important;
    }
    .kpi-sub-val {
        font-size: 1rem;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .kpi-sub-qty {
        font-size: 0.98rem;
        font-weight: 600;
    }
</style>

<script>
$(document).ready(function() {
    $('.sales-period-btn').on('click', function() {
        $('.sales-period-btn').removeClass('active');
        $(this).addClass('active');

        let target = $(this).data('target');
        if (target === 'period-all') {
            $('.period-card').fadeIn(200);
        } else {
            $('.period-card').hide();
            $('#' + target).fadeIn(300);
        }
    });

    $('#btnExportDailySalesMisPdf').on('click', function() {
        let dt = $('#dailySalesMisDate').val() || '';
        let url = "{{ route('dashboard.export-sales-mis-pdf') }}?stream=1" + (dt ? ('&date=' + encodeURIComponent(dt)) : '');
        window.open(url, '_blank');
    });
});
</script>
