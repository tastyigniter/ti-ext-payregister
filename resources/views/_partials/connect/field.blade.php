@php
    $gateway = $formModel->getGatewayObject();
    $providerName = $formModel->name ?: ucfirst($gateway->connectProvider());
@endphp
<div class="d-flex align-items-center gap-3">
    @if ($gateway->isConnected())
        <button
            type="button"
            class="btn btn-outline-danger"
            data-request="onDisconnect"
            data-request-confirm="{{ __('igniter.payregister::default.text_disconnect_confirm') }}"
        ><i class="fa fa-unlink"></i>&nbsp;&nbsp;@lang('igniter.payregister::default.button_disconnect')</button>
        <p class="mb-0">
            <span class="badge text-bg-success">@lang('igniter.payregister::default.text_connected')</span>
            @if ($accountId = $gateway->connectedAccountId())
                <span class="text-muted">{{ sprintf(lang('igniter.payregister::default.text_connected_account'), $accountId) }}</span>
            @endif
        </p>
    @else
        <a
            class="btn btn-success"
            href="{{ admin_url('payments/connect/'.$formModel->code) }}"
        ><i class="fa fa-link"></i>&nbsp;&nbsp;{{ sprintf(lang('igniter.payregister::default.button_connect'), $providerName) }}</a>
    @endif
</div>
@if (!$gateway->isConnected())
<p class="help-block">@lang('igniter.payregister::default.help_connection')</p>
@if (!$gateway->showsManualFields())
<input type="hidden" name="connect_manually" value="0" data-connect-manually-input>
<a
    href="#"
    data-connect-manually
    onclick="event.preventDefault();document.querySelectorAll('.connect-manual-field').forEach(el => el.classList.remove('d-none'));document.querySelector('[data-connect-manually-input]').value = '1';this.remove();"
>@lang('igniter.payregister::default.text_connect_manually')</a>
@endif
@endif
