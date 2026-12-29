@extends('layouts.common')
@section('title', (isset($payment) ? 'Edit Payment' : 'Add Payment') . ' - ' . env('WEBSITE_NAME'))
@section('content')
@php
    $isEdit = isset($payment) && $payment;
    $curPaymentType = old('payment_type', $isEdit ? $payment->payment_type : 'Customer Collection');
    $curCustomerId = old('customer_id', $isEdit ? $payment->customer_id : '');
    $curSupplierId = old('supplier_id', $isEdit ? $payment->supplier_id : '');
    $curPaymentMode = old('payment_mode', $isEdit ? $payment->payment_mode : '');
    $curStatus = old('status', $isEdit ? ($payment->status ?: 'Pending') : 'Pending');
    $curRefDoc = old('reference_document');
    if (!$curRefDoc && $isEdit) {
        $docMap = [
            'Purchase Invoice' => 'po-invoice',
            'Sales Invoice' => 'so-invoice',
            'Debit Note' => 'debit-note',
            'Credit Note' => 'credit-note',
            'On Account' => 'on-account',
        ];
        $curRefDoc = $docMap[$payment->reference_type] ?? '';
    }
    $curRefs = old('reference_no');
    if ($curRefs === null && $isEdit) {
        if ($payment->references && $payment->references->isNotEmpty()) {
            $curRefs = $payment->references->pluck('reference_id')->filter()->map(fn($v) => (string) $v)->values()->all();
        } elseif ($payment->reference_id) {
            $curRefs = [(string) $payment->reference_id];
        } else {
            $curRefs = [];
        }
    }
    $curRefs = array_map('strval', (array) ($curRefs ?? []));
@endphp
<div class="container-xxl section-padding">
    <div class="row">
        <div class="col-lg-12">
            @include('flash_messages')
        </div>
        <div class="col-lg-12">
            <form action="{{ url('payments/add' . ($isEdit ? '/' . $payment->id : '')) }}" method="POST" class="common-form" enctype="multipart/form-data" autocomplete="off">
                @csrf
                <div class="card">
                    <div class="card-body">
                        <div class="card-header-box mb-4">
                            <h4>{{ $isEdit ? 'Edit Payment' : 'Add Payment' }}</h4>
                        </div>

                        <div class="row g-4">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold d-block mb-2">Party Type *</label>
                                <input type="hidden" id="payment_type" name="payment_type" value="{{ $curPaymentType }}">
                                <div class="d-flex gap-4 pt-1">
                                    <div class="form-check">
                                        <input class="form-check-input party-type-radio" type="radio" name="party_type_radio" id="party_customer" value="Customer Collection" {{ $curPaymentType == 'Customer Collection' ? 'checked' : '' }}>
                                        <label class="form-check-label fw-medium" for="party_customer">Customer</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input party-type-radio" type="radio" name="party_type_radio" id="party_supplier" value="Supplier Payment" {{ $curPaymentType == 'Supplier Payment' ? 'checked' : '' }}>
                                        <label class="form-check-label fw-medium" for="party_supplier">Supplier</label>
                                    </div>
                                </div>
                                @error('payment_type')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6 {{ $curPaymentType == 'Customer Collection' ? '' : 'd-none' }}" id="customer_select_div">
                                <div class="form-floating form-floating-outline">
                                    <select name="customer_id" id="customer_id" class="form-select select2 @error('customer_id') is-invalid @enderror" data-placeholder="Select Customer">
                                        <option value="">Select Customer</option>
                                        @foreach($customers ?? [] as $cust)
                                            <option value="{{ $cust->id }}" {{ $curCustomerId == $cust->id ? 'selected' : '' }}>{{ $cust->name }}{{ $cust->code ? ' (' . $cust->code . ')' : '' }}</option>
                                        @endforeach
                                    </select>
                                    <label for="customer_id">Customer *</label>
                                </div>
                                @error('customer_id')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6 {{ $curPaymentType == 'Supplier Payment' ? '' : 'd-none' }}" id="supplier_select_div">
                                <div class="form-floating form-floating-outline">
                                    <select name="supplier_id" id="supplier_id" class="form-select select2 @error('supplier_id') is-invalid @enderror" data-placeholder="Select Supplier">
                                        <option value="">Select Supplier</option>
                                        @foreach($suppliers ?? [] as $sup)
                                            <option value="{{ $sup->id }}" {{ $curSupplierId == $sup->id ? 'selected' : '' }}>{{ $sup->name }}{{ $sup->code ? ' (' . $sup->code . ')' : '' }}</option>
                                        @endforeach
                                    </select>
                                    <label for="supplier_id">Supplier *</label>
                                </div>
                                @error('supplier_id')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6">
                                <div class="form-floating form-floating-outline">
                                    <select name="reference_document" id="reference_document" class="form-select select2 @error('reference_document') is-invalid @enderror" data-placeholder="Select Reference Document">
                                        <option value="">Select Reference Document</option>
                                    </select>
                                    <label for="reference_document">Reference Document *</label>
                                </div>
                                @error('reference_document')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6">
                                <div class="form-floating form-floating-outline">
                                    <select name="reference_no[]" id="reference_no" class="form-select select2 @error('reference_no') is-invalid @enderror" data-placeholder="Select Reference No" multiple>
                                    </select>
                                    <label for="reference_no">Reference No *</label>
                                </div>
                                @error('reference_no')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 d-none" id="agent_info_div">
                                <div class="form-floating form-floating-outline mb-4">
                                    <input type="text" class="form-control" id="agent_name" readonly>
                                    <label for="agent_name">Agent Name</label>
                                </div>
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="commission_percent" readonly>
                                    <label for="commission_percent">Commission (%)</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-floating form-floating-outline">
                                    <select name="payment_mode" id="payment_mode" class="form-select select2 @error('payment_mode') is-invalid @enderror" data-placeholder="Select Payment Mode">
                                        <option value="">Select Payment Mode</option>
                                        <option value="Cash" {{ $curPaymentMode == 'Cash' ? 'selected' : '' }}>Cash</option>
                                        <option value="Bank (Cheque)" {{ $curPaymentMode == 'Bank (Cheque)' ? 'selected' : '' }}>Bank (Cheque)</option>
                                        <option value="Online (UPI)" {{ $curPaymentMode == 'Online (UPI)' ? 'selected' : '' }}>Online (UPI)</option>
                                        <option value="NEFT/RTGS" {{ $curPaymentMode == 'NEFT/RTGS' ? 'selected' : '' }}>NEFT/RTGS</option>
                                    </select>
                                    <label for="payment_mode">Payment Mode *</label>
                                </div>
                                @error('payment_mode')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 {{ $curPaymentMode && in_array($curPaymentMode, ['Bank (Cheque)', 'Online (UPI)', 'NEFT/RTGS']) ? '' : 'd-none' }}" id="bank_div">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control @error('bank_name') is-invalid @enderror" id="bank_name" name="bank_name" placeholder="Enter Bank Name" value="{{ old('bank_name', $isEdit ? $payment->bank_name : '') }}">
                                    <label for="bank_name">Bank Name</label>
                                </div>
                                @error('bank_name')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 {{ $curPaymentMode == 'Bank (Cheque)' ? '' : 'd-none' }}" id="cheque_div">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control @error('cheque_no') is-invalid @enderror" id="cheque_no" name="cheque_no" placeholder="Enter Cheque No" value="{{ old('cheque_no', $isEdit ? $payment->cheque_no : '') }}">
                                    <label for="cheque_no">Cheque No</label>
                                </div>
                                @error('cheque_no')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 {{ $curPaymentMode == 'Bank (Cheque)' ? '' : 'd-none' }}" id="cheque_date_div">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control flatpickr @error('cheque_date') is-invalid @enderror" id="cheque_date" name="cheque_date" placeholder="Select Cheque Date" value="{{ old('cheque_date', ($isEdit && $payment->cheque_date) ? date('d-m-Y', strtotime($payment->cheque_date)) : '') }}">
                                    <label for="cheque_date">Cheque Date</label>
                                </div>
                                @error('cheque_date')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 {{ $curPaymentMode && in_array($curPaymentMode, ['Online (UPI)', 'NEFT/RTGS']) ? '' : 'd-none' }}" id="upi_div">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control @error('transaction_no') is-invalid @enderror" id="transaction_no" name="transaction_no" placeholder="Enter Transaction/UTR No" value="{{ old('transaction_no', $isEdit ? $payment->transaction_no : '') }}">
                                    <label for="transaction_no">Transaction/UTR No</label>
                                </div>
                                @error('transaction_no')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="invoice_amt" value="0.00" readonly>
                                    <label for="invoice_amt">Invoice Total</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control" id="paid_till_date" value="0.00" readonly>
                                    <label for="paid_till_date">Paid Till Date</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control text-danger font-bold" id="balance" value="0.00" readonly>
                                    <label for="balance">Outstanding Balance</label>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" inputmode="decimal" class="form-control @error('discount') is-invalid @enderror" id="discount" name="discount" placeholder="Enter Discount" value="{{ old('discount', $isEdit ? $payment->discount : '0') }}">
                                    <label for="discount">Discount</label>
                                </div>
                                @error('discount')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" inputmode="decimal" class="form-control @error('other_deduction') is-invalid @enderror" id="other_deduction" name="other_deduction" placeholder="Enter Other Deduction by Customer" value="{{ old('other_deduction', $isEdit ? $payment->other_deduction : '0') }}">
                                    <label for="other_deduction">Other Deduction by Customer</label>
                                </div>
                                @error('other_deduction')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control font-bold @error('amount_paid') is-invalid @enderror" id="amount_paid" name="amount_paid" placeholder="Enter Amount Paid" value="{{ old('amount_paid', $isEdit ? $payment->amount : '') }}">
                                    <label for="amount_paid">Amount Paid *</label>
                                </div>
                                @error('amount_paid')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-4">
                                <div class="form-floating form-floating-outline">
                                    <input type="text" class="form-control flatpickr @error('payment_date') is-invalid @enderror" id="payment_date" name="payment_date" value="{{ old('payment_date', ($isEdit && $payment->payment_date) ? date('d-m-Y', strtotime($payment->payment_date)) : date('d-m-Y')) }}">
                                    <label for="payment_date">Payment Date *</label>
                                </div>
                                @error('payment_date')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-4">
                                <div class="form-floating form-floating-outline">
                                    <select name="status" id="status" class="form-select select2 @error('status') is-invalid @enderror">
                                        @foreach(['Draft', 'Pending', 'Approved', 'Cancelled'] as $stOpt)
                                            <option value="{{ $stOpt }}" {{ $curStatus == $stOpt ? 'selected' : '' }}>{{ $stOpt }}</option>
                                        @endforeach
                                    </select>
                                    <label for="status">Status *</label>
                                </div>
                                @error('status')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-12">
                                <div class="form-floating form-floating-outline">
                                    <textarea name="remarks" id="remarks" class="form-control @error('remarks') is-invalid @enderror" style="height: 100px" placeholder="Enter Remarks">{{ old('remarks', $isEdit ? $payment->remarks : '') }}</textarea>
                                    <label for="remarks">Remarks</label>
                                </div>
                                @error('remarks')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-12">
                                <div class="form-floating form-floating-outline">
                                    <input type="file" name="attachment" id="attachment" class="form-control">
                                    <label for="attachment">Attachment</label>
                                    <small class="text-muted d-block mt-2" style="font-size: 0.75rem;">Max file size: 2MB. Supported formats: JPG, PNG, JPEG, WEBP, PDF, DOC, DOCX</small>
                                    @error('attachment') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                    
                                    @if(isset($payment) && !empty($payment->attachment))
                                    <div class="mt-2 preview-container">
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
                                    @else
                                    <div class="mt-2 preview-container"></div>
                                    @endif
                                </div>
                            </div>

                            <div class="col-12 text-end">
                                <button type="submit" class="btn btn-primary">Submit</button>
                                <a href="{{ url('payments') }}" class="btn btn-secondary">Cancel</a>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

@endsection

@section('scripts')
<script>
    $(document).ready(function() {
        $(".flatpickr").flatpickr({
            dateFormat: "d-m-Y"
        });

        var baseOutstanding = 0;

        function updateNetBalanceDisplay() {
            var disc = parseFloat($('#discount').val()) || 0;
            var ded = parseFloat($('#other_deduction').val()) || 0;
            var netBal = Math.max(0, baseOutstanding - disc - ded);
            $('#balance').val(netBal.toFixed(2));
        }

        function syncPartyType(paymentType) {
            $('#payment_type').val(paymentType);
            var docSelect = $('#reference_document');
            var oldDoc = "{{ $curRefDoc }}";

            if (paymentType === 'Customer Collection') {
                $('#customer_select_div').removeClass('d-none');
                $('#supplier_select_div').addClass('d-none');
                docSelect.html('<option value="">Select Reference Document</option>');
                docSelect.append('<option value="so-invoice" ' + ((!oldDoc || oldDoc == "so-invoice") ? "selected" : "") + '>SO Invoice</option><option value="credit-note" ' + (oldDoc == "credit-note" ? "selected" : "") + '>Credit Note</option><option value="on-account" ' + (oldDoc == "on-account" ? "selected" : "") + '>On Account</option>');
            } else {
                $('#supplier_select_div').removeClass('d-none');
                $('#customer_select_div').addClass('d-none');
                docSelect.html('<option value="">Select Reference Document</option>');
                docSelect.append('<option value="po-invoice" ' + ((!oldDoc || oldDoc == "po-invoice") ? "selected" : "") + '>PO Invoice</option><option value="debit-note" ' + (oldDoc == "debit-note" ? "selected" : "") + '>Debit Note</option><option value="on-account" ' + (oldDoc == "on-account" ? "selected" : "") + '>On Account</option>');
            }
            docSelect.trigger('change');
        }

        function loadFilteredReferences() {
            var docType = $('#reference_document').val();
            var paymentType = $('#payment_type').val();
            var customerId = paymentType === 'Customer Collection' ? $('#customer_id').val() : '';
            var supplierId = paymentType === 'Supplier Payment' ? $('#supplier_id').val() : '';
            var refSelect = $('#reference_no');
            var oldRefs = @json($curRefs);

            refSelect.empty();
            baseOutstanding = 0;
            $('#invoice_amt, #paid_till_date, #balance').val('0.00');

            if (docType === 'on-account') {
                refSelect.val([]).prop('disabled', true).trigger('change');
                $('label[for="reference_no"]').text('Reference No');
                $('label[for="remarks"]').text('Remarks *');
                return;
            }

            refSelect.prop('disabled', false);
            $('label[for="reference_no"]').text('Reference No *');
            $('label[for="remarks"]').text('Remarks');

            if (docType && paymentType && ((paymentType === 'Customer Collection' && customerId) || (paymentType === 'Supplier Payment' && supplierId))) {
                $.ajax({
                    url: "{{ url('get_references') }}",
                    method: 'GET',
                    data: {
                        payment_type: paymentType,
                        doc_type: docType,
                        customer_id: customerId,
                        supplier_id: supplierId
                    },
                    success: function(data) {
                        data.forEach(function(item) {
                            var isSel = oldRefs.includes(String(item.id));
                            var opt = new Option(item.text, item.id, isSel, isSel);
                            refSelect.append(opt);
                        });
                        refSelect.trigger('change');
                    }
                });
            } else {
                refSelect.trigger('change');
            }
        }

        $(document).on('change', '.party-type-radio', function() {
            syncPartyType($(this).val());
        });

        $('#customer_id, #supplier_id').on('change', function() {
            loadFilteredReferences();
        });

        $('#reference_document').on('change', function() {
            loadFilteredReferences();
        });

        $('#reference_no').on('change', function() {
            var ids = $(this).val() || [];
            if (!Array.isArray(ids)) {
                ids = ids ? [ids] : [];
            }
            var docType = $('#reference_document').val();
            var paymentType = $('#payment_type').val();

            if (ids.length > 0 && docType) {
                $.ajax({
                    url: "{{ url('get_reference_details') }}",
                    method: 'GET',
                    data: { ids: ids, doc_type: docType, payment_type: paymentType, exclude_payment_id: "{{ $isEdit ? $payment->id : '' }}" },
                    success: function(data) {
                        $('#invoice_amt').val(parseFloat(data.total || 0).toFixed(2));
                        $('#paid_till_date').val(parseFloat(data.paid || 0).toFixed(2));
                        baseOutstanding = parseFloat(data.outstanding || 0);
                        updateNetBalanceDisplay();
                    }
                });
            } else {
                baseOutstanding = 0;
                $('#invoice_amt, #paid_till_date, #balance').val('0.00');
            }
        });

        $('#discount, #other_deduction').on('input', function() {
            var val = $(this).val().replace(/[^0-9.]/g, '');
            var parts = val.split('.');
            if (parts.length > 2) {
                val = parts[0] + '.' + parts.slice(1).join('');
            }
            if ($(this).val() !== val) {
                $(this).val(val);
            }
            updateNetBalanceDisplay();
        });

        $('#payment_mode').on('change', function() {
            let mode = $(this).val();
            $('#cheque_div, #cheque_date_div, #bank_div, #upi_div').addClass('d-none');
            
            // Remove existing dynamic mandatory indicators
            $('#cheque_div label, #cheque_date_div label, #bank_div label, #upi_div label').find('.required-indicator').remove();
            
            if (mode === 'Bank (Cheque)') {
                $('#cheque_div, #cheque_date_div, #bank_div').removeClass('d-none');
                $('#cheque_div label, #cheque_date_div label, #bank_div label').append('<span class="text-danger required-indicator"> *</span>');
            } else if (mode === 'Online (UPI)' || mode === 'NEFT/RTGS') {
                $('#upi_div, #bank_div').removeClass('d-none');
                $('#upi_div label, #bank_div label').append('<span class="text-danger required-indicator"> *</span>');
            }
        });

        syncPartyType($('.party-type-radio:checked').val() || 'Customer Collection');
        if ($('#payment_mode').val()) {
            $('#payment_mode').trigger('change');
        }
    });
</script>
@endsection