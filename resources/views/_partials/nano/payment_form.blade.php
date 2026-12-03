<div
    id="nanoPaymentForm"
    class="payment-form ms-2 mt-3"
>
    <p class="mb-2">
        {{ sprintf(lang('igniter.payregister::default.nano.text_send_amount'), $paymentMethod->getFormattedPaymentAmount($order)) }}
    </p>
    <div class="form-group">
        <input
            type="text"
            class="form-control font-monospace"
            value="{{ $paymentMethod->getReceiveAddress() }}"
            readonly
        >
    </div>
    <a
        class="btn btn-light mt-2"
        href="{{ $paymentMethod->getPaymentUri($order) }}"
    >@lang('igniter.payregister::default.nano.text_open_wallet')</a>
    <p class="text-muted small mt-2 mb-0">@lang('igniter.payregister::default.nano.text_amount_note')</p>
</div>
