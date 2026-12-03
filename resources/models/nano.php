<?php

use Igniter\Admin\Models\Status;
use Igniter\PayRegister\Classes\NanoAddress;

return [
    'fields' => [
        'receive_address' => [
            'label' => 'lang:igniter.payregister::default.nano.label_receive_address',
            'type' => 'text',
            'comment' => 'lang:igniter.payregister::default.nano.help_receive_address',
        ],
        'rpc_url' => [
            'label' => 'lang:igniter.payregister::default.nano.label_rpc_url',
            'type' => 'text',
            'comment' => 'lang:igniter.payregister::default.nano.help_rpc_url',
        ],
        'xno_price' => [
            'label' => 'lang:igniter.payregister::default.nano.label_xno_price',
            'type' => 'text',
            'comment' => 'lang:igniter.payregister::default.nano.help_xno_price',
        ],
        'order_fee_type' => [
            'label' => 'lang:igniter.payregister::default.label_order_fee_type',
            'type' => 'radiotoggle',
            'span' => 'left',
            'default' => 1,
            'options' => [
                1 => 'lang:igniter.cart::default.menus.text_fixed_amount',
                2 => 'lang:igniter.cart::default.menus.text_percentage',
            ],
        ],
        'order_fee' => [
            'label' => 'lang:igniter.payregister::default.label_order_fee',
            'type' => 'currency',
            'span' => 'right',
            'default' => 0,
            'comment' => 'lang:igniter.payregister::default.help_order_fee',
        ],
        'order_total' => [
            'label' => 'lang:igniter.payregister::default.label_order_total',
            'type' => 'currency',
            'comment' => 'lang:igniter.payregister::default.help_order_total',
        ],
        'order_status' => [
            'label' => 'lang:igniter.payregister::default.label_order_status',
            'type' => 'select',
            'options' => [Status::class, 'getDropdownOptionsForOrder'],
            'comment' => 'lang:igniter.payregister::default.help_order_status',
        ],
    ],
    'rules' => [
        ['receive_address', 'lang:igniter.payregister::default.nano.label_receive_address', [
            'required',
            'string',
            function(string $attribute, mixed $value, Closure $fail): void {
                if (!NanoAddress::isValid($value)) {
                    $fail(lang('igniter.payregister::default.nano.alert_invalid_address'));
                }
            },
        ]],
        ['rpc_url', 'lang:igniter.payregister::default.nano.label_rpc_url', 'required|url'],
        ['xno_price', 'lang:igniter.payregister::default.nano.label_xno_price', 'required|numeric|gt:0|regex:/^\d{1,9}(\.\d{1,8})?$/'],
        ['order_fee_type', 'lang:igniter.payregister::default.label_order_fee_type', 'integer'],
        ['order_fee', 'lang:igniter.payregister::default.label_order_fee', 'nullable|currency'],
        ['order_total', 'lang:igniter.payregister::default.label_order_total', 'nullable|currency'],
        ['order_status', 'lang:igniter.payregister::default.label_order_status', 'nullable|integer'],
    ],
];
