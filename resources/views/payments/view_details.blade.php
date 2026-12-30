@extends('layouts.common')
@section('title', 'Payment Detail - ' . $payment->payment_no . ' - ' . env('WEBSITE_NAME'))
@section('content')
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            <!-- Header Section -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="mb-1">Payment Details</h4>
                    <p class="text-muted mb-0">Record of transaction #{{ $payment->payment_no }}</p>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ url('payments/print/' . $payment->id) }}" target="_blank" class="btn btn-primary">
                        <i class="ri ri-printer-line me-1"></i> Print
                    </a>
                    <a href="{{ url('payments/download/' . $payment->id) }}" class="btn btn-primary" target="_blank">
                        <i class="ri ri-download-line me-1"></i> Download
                    </a>
                    <a href="{{ url('payments') }}" class="btn btn-outline-secondary">
                        <i class="ri ri-arrow-left-line me-1"></i> Back
                    </a>
                </div>
            </div>

            <div class="row g-4">
                <!-- Main Info Card -->
                <div class="col-xl-8">
                    <div class="card border-0 shadow-sm mb-4">
                        <div class="card-body p-4">
                            <h6 class="text-uppercase text-primary small font-bold tracking-wider mb-4">Core Information</h6>
                            <div class="row g-4">
                                <div class="col-md-6">
                                    <div class="p-3 bg-light rounded-3">
                                        <label class="text-muted small d-block mb-1">Payment Type</label>
                                        <h5 class="mb-0 text-dark">{{ $payment->payment_type }}</h5>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="p-3 bg-light rounded-3">
                                        <label class="text-muted small d-block mb-1">Payment Date</label>
                                        <h5 class="mb-0 text-dark">{{ date('d-m-Y', strtotime($payment->payment_date)) }}</h5>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="text-muted small d-block mb-1">Reference Document</label>
                                    <p class="font-medium text-dark h6 mb-0">{{ $payment->reference_type }}</p>
                                </div>
                                <div class="col-md-6">
                                    <label class="text-muted small d-block mb-1">Reference No</label>
                                    @php
                                        $refList = array_values(array_filter(array_map('trim', explode(',', (string) ($payment->reference_no ?? ''))), fn ($v) => $v !== ''));
                                    @endphp
                                    @if(count($refList) > 1)
                                        <div class="d-flex flex-wrap gap-1 mt-1">
                                            @foreach($refList as $refItem)
                                                <span class="badge bg-label-primary">{{ $refItem }}</span>
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="font-medium text-dark h6 mb-0 text-primary">{{ $payment->reference_no ?: 'N/A' }}</p>
                                    @endif
                                </div>
                                @if(!empty($referenceBalances) && count($referenceBalances) > 0)
                                <div class="col-12">
                                    <label class="text-muted small d-block mb-2">Reference Balance Pending</label>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>#</th>
                                                    <th>Reference No</th>
                                                    <th class="text-end">Total Amount</th>
                                                    <th class="text-end">Paid Till Date</th>
                                                    <th class="text-end">Balance Pending</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($referenceBalances as $idx => $rb)
                                                <tr>
                                                    <td>{{ $idx + 1 }}</td>
                                                    <td class="fw-semibold text-primary">{{ $rb['reference_no'] }}</td>
                                                    <td class="text-end">₹{{ number_format($rb['total'], 2) }}</td>
                                                    <td class="text-end">₹{{ number_format($rb['paid'], 2) }}</td>
                                                    <td class="text-end fw-bold {{ $rb['pending'] > 0 ? 'text-danger' : 'text-success' }}">₹{{ number_format($rb['pending'], 2) }}</td>
                                                </tr>
                                                @endforeach
                                            </tbody>
                                            @if(count($referenceBalances) > 1)
                                            <tfoot class="table-light fw-bold">
                                                <tr>
                                                    <td colspan="2" class="text-end">Total</td>
                                                    <td class="text-end">₹{{ number_format(collect($referenceBalances)->sum('total'), 2) }}</td>
                                                    <td class="text-end">₹{{ number_format(collect($referenceBalances)->sum('paid'), 2) }}</td>
                                                    <td class="text-end text-danger">₹{{ number_format(collect($referenceBalances)->sum('pending'), 2) }}</td>
                                                </tr>
                                            </tfoot>
                                            @endif
                                        </table>
                                    </div>
                                </div>
                                @endif
                                @if($payment->customer || $payment->supplier)
                                <div class="col-md-6">
                                    <label class="text-muted small d-block mb-1">{{ $payment->customer ? 'Customer' : 'Supplier' }}</label>
                                    <p class="font-medium text-dark h6 mb-0">{{ $payment->customer?->name ?? $payment->supplier?->name ?? '-' }}</p>
                                </div>
                                @endif
                                @if(($payment->discount ?? 0) > 0 || ($payment->other_deduction ?? 0) > 0 || ($payment->credit_note_amount ?? 0) > 0)
                                <div class="col-md-3">
                                    <label class="text-muted small d-block mb-1">Discount</label>
                                    <p class="font-medium text-dark h6 mb-0">₹{{ number_format($payment->discount ?? 0, 2) }}</p>
                                </div>
                                <div class="col-md-3">
                                    <label class="text-muted small d-block mb-1">Other Deduction by Customer</label>
                                    <p class="font-medium text-dark h6 mb-0">₹{{ number_format($payment->other_deduction ?? 0, 2) }}</p>
                                </div>
                                @if(($payment->credit_note_amount ?? 0) > 0)
                                <div class="col-md-6">
                                    <label class="text-muted small d-block mb-1">Credit Note Adjusted</label>
                                    <p class="font-medium text-dark h6 mb-0">
                                        ₹{{ number_format($payment->credit_note_amount, 2) }}
                                        @if($payment->creditNotes && $payment->creditNotes->isNotEmpty())
                                            <small class="text-primary">({{ $payment->creditNotes->pluck('credit_note_no')->implode(', ') }})</small>
                                        @endif
                                    </p>
                                </div>
                                @endif
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Payment Method & Tracking -->
                    @if($payment->payment_mode != 'Cash')
                    <div class="card border-0 shadow-sm mb-4">
                        <div class="card-body p-4">
                            <h6 class="text-uppercase text-primary small font-bold tracking-wider mb-4">Billing & Tracking Details</h6>
                            <div class="row g-4">
                                <div class="col-md-3">
                                    <label class="text-muted small d-block mb-1">Payment Mode</label>
                                    <p class="font-medium text-dark mb-0">{{ $payment->payment_mode }}</p>
                                </div>
                                @if($payment->bank_name)
                                <div class="col-md-3">
                                    <label class="text-muted small d-block mb-1">Bank Name</label>
                                    <p class="font-medium text-dark mb-0">{{ $payment->bank_name }}</p>
                                </div>
                                @endif
                                
                                @if($payment->transaction_no)
                                <div class="col-md-3">
                                    <label class="text-muted small d-block mb-1">Transaction / UTR No</label>
                                    <code class="text-primary font-bold fs-6">{{ $payment->transaction_no }}</code>
                                </div>
                                @endif

                                @if($payment->cheque_no)
                                <div class="col-md-3">
                                    <label class="text-muted small d-block mb-1">Cheque No</label>
                                    <p class="font-medium text-dark mb-0">{{ $payment->cheque_no }}</p>
                                </div>
                                <div class="col-md-3">
                                    <label class="text-muted small d-block mb-1">Cheque Date</label>
                                    <p class="font-medium text-dark mb-0">{{ $payment->cheque_date ? date('d-m-Y', strtotime($payment->cheque_date)) : 'N/A' }}</p>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif

                    <!-- Remarks & Attachments Section -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body p-4">
                            <div class="row g-4">
                                <div class="col-md-{{ $payment->attachment ? '8' : '12' }}">
                                    <h6 class="text-uppercase text-primary small font-bold tracking-wider mb-3">Notes & Remarks</h6>
                                    <div class="p-3 border rounded border-dashed text-muted italic">
                                        {{ $payment->remarks ?: 'No additional notes provided for this transaction.' }}
                                    </div>
                                </div>
                                @if($payment->attachment)
                                <div class="col-md-4">
                                    <h6 class="text-uppercase text-primary small font-bold tracking-wider mb-3">Attachment</h6>
                                    @php
                                        $attachment = $payment->attachment;
                                        $extension = pathinfo($attachment, PATHINFO_EXTENSION);
                                        $isImage = in_array(strtolower($extension), ['jpg', 'jpeg', 'png', 'webp', 'gif']);
                                        $url = asset($attachment);
                                    @endphp

                                    <div class="attachment-thumb border rounded p-1 bg-white shadow-sm position-relative" style="width: 100px; height: 100px;" title="{{ basename($attachment) }}">
                                        @if($isImage)
                                            <img src="{{ $url }}" class="w-100 h-100 object-fit-cover rounded cursor-pointer view-image" data-image="{{ $url }}" alt="Attachment">
                                        @else
                                            <a href="{{ $url }}" target="_blank" class="w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-light rounded text-decoration-none shadow-none text-primary">
                                                <i class="ri ri-file-text-line fs-2"></i>
                                                <span class="badge bg-primary text-white mt-1" style="font-size: 10px;">{{ strtoupper($extension) }}</span>
                                            </a>
                                        @endif
                                    </div>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Snapshot Widget -->
                <div class="col-xl-4">
                    <div class="card border-0 bg-primary text-white shadow-lg sticky-top" style="top: 2rem; z-index: 10;">
                        <div class="card-body p-4 text-center">
                            @php
                                $totalSettledSnapshot = (float) $payment->amount + (float) ($payment->discount ?? 0) + (float) ($payment->other_deduction ?? 0) + (float) ($payment->credit_note_amount ?? 0);
                                $hasAdjustments = (($payment->discount ?? 0) > 0 || ($payment->other_deduction ?? 0) > 0 || ($payment->credit_note_amount ?? 0) > 0);
                            @endphp
                            <div class="mb-4">
                                <div class="bg-opacity-10 d-inline-flex p-3 rounded-circle mb-3">
                                    <i class="ri ri-wallet-3-line ri-2x text-white"></i>
                                </div>
                                <h6 class="text-white text-uppercase small tracking-widest">{{ $hasAdjustments ? 'Total Settled' : 'Total Amount' }}</h6>
                                <h2 class="text-white font-bold mb-0">₹{{ number_format($hasAdjustments ? $totalSettledSnapshot : $payment->amount, 2) }}</h2>
                                @if($hasAdjustments)
                                    <small class="text-white-50 d-block mt-1">Amount Paid: ₹{{ number_format($payment->amount, 2) }}</small>
                                @endif
                            </div>
                            <hr class="border-white opacity-10">
                            <div class="text-start">
                                <div class="d-flex justify-content-between mb-2">
                                    <span class="text-white-50 small">Voucher ID</span>
                                    <span class="font-medium">{{ $payment->payment_no }}</span>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <span class="text-white-50 small">Status</span>
                                    @php
                                        $st = $payment->status ?: 'Pending';
                                        $stBadge = match($st) {
                                            'Approved' => 'bg-success',
                                            'Cancelled' => 'bg-danger',
                                            'Draft' => 'bg-secondary',
                                            default => 'bg-warning text-dark',
                                        };
                                    @endphp
                                    <span class="badge {{ $stBadge }} rounded-pill">{{ $st }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    @if($payment->created_at)
                    <div class="mt-4 p-4 text-center">
                        <p class="small text-muted mb-0">Recorded on {{ $payment->created_at->format('M d, Y') }} at {{ $payment->created_at->format('h:i A') }}</p>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .font-bold { font-weight: 700; }
    .font-medium { font-weight: 500; }
    .border-dashed { border-style: dashed !important; }
    .bg-light { background-color: #f8f9fa !important; }
    .tracking-wider { letter-spacing: 0.05em; }
    .tracking-widest { letter-spacing: 0.1em; }
</style>
@endsection