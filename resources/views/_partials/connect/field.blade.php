@php
    $gateway = $formModel->getGatewayObject();
    $providerName = $formModel->name ?: ucfirst($gateway->connectProvider());
@endphp
<div class="d-flex align-items-center gap-3">
    @if ($gateway->isConnected())
        <span class="badge text-bg-success">@lang('igniter.payregister::default.text_connected')</span>
        @if ($accountId = $gateway->connectedAccountId())
            <span class="text-muted">{{ sprintf(lang('igniter.payregister::default.text_connected_account'), $accountId) }}</span>
        @endif
        <button
            type="button"
            class="btn btn-outline-danger"
            data-request="onDisconnect"
            data-request-confirm="@lang('igniter.payregister::default.text_disconnect_confirm')"
        ><i class="fa fa-unlink"></i>&nbsp;&nbsp;@lang('igniter.payregister::default.button_disconnect')</button>
    @else
        <a
            class="btn btn-success"
            href="{{ admin_url('payments/connect/'.$formModel->code) }}"
        ><i class="fa fa-link"></i>&nbsp;&nbsp;{{ sprintf(lang('igniter.payregister::default.button_connect'), $providerName) }}</a>
    @endif
</div>
