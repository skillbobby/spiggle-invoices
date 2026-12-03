<div class="container-xl">
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body">
                    @if(!$invoice)
                        <h2 class="page-title">Invoice not found</h2>
                        <p class="text-secondary mb-0">This pay link does not match an invoice.</p>
                    @elseif((float) ($invoice['owing'] ?? 0) <= 0)
                        <h2 class="page-title">This invoice is paid</h2>
                        <p class="text-secondary mb-0">{{ $invoice['index_name'] ?? 'Invoice' }} has nothing left to pay. Thank you.</p>
                    @else
                        <p class="text-secondary mb-1">{{ $invoice['biller'] ?? $invoice['denorm_biller_name'] ?? '' }}</p>
                        <h2 class="page-title mb-1">{{ $invoice['index_name'] ?? 'Invoice' }}</h2>
                        <p class="mb-1">Amount due <strong>{{ $invoice['currency_sign'] ?? '' }}{{ number_format((float) $invoice['owing'], 2) }}</strong></p>
                        @if(!empty($invoice['due_date']))
                            <p class="text-secondary">Due {{ $invoice['due_date'] }}</p>
                        @endif
                        @if($paymentError === 'config')
                            <div class="alert alert-warning">This payment method is not ready yet. Choose another way to pay, or reply to the invoice email.</div>
                        @endif
                        @if($payLinks !== '')
                            {!! $payLinks !!}
                        @else
                            <p class="mb-0">Online payment is not turned on for this invoice yet. Use the bank details on the invoice, or reply to the email that brought you here.</p>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
