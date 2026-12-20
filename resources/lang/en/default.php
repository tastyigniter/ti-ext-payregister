<?php

return [
    'text_title' => 'Payments',
    'text_side_menu' => 'Payment Gateways',
    'text_form_name' => 'Payment',
    'text_filter_search' => 'Search by name or description.',
    'text_empty' => 'There are no payments available.',
    'text_this_payment' => 'this payment method',
    'text_save_card_profile' => 'Save card details for later.',
    'text_refund_title' => 'Refund: %s',
    'text_refund_full' => 'Full Refund',
    'text_refund_partial' => 'Partial Refund',
    'text_payment_logs' => 'Payment Attempts',
    'text_permission_group' => 'Payment',

    'label_payments' => 'Payment Gateways',
    'label_code' => 'Unique Code',
    'label_default' => 'Is Default',
    'label_priority' => 'Priority',
    'label_order_fee_type' => 'Additional Fee Type',
    'label_order_fee' => 'Additional Fee',
    'label_order_total' => 'Minimum Order Total Amount',
    'label_order_status' => 'Order Status',
    'label_capture_status' => 'Capture Payment Order Status',
    'label_refund_type' => 'Refund Type',
    'label_refund_amount' => 'Refund Partial Amount',
    'label_refund_reason' => 'Refund Reason',

    'onboarding_payments' => 'Set up how you get paid',
    'help_onboarding_payments' => 'Enable and configure at least one payment method so you can start accepting orders right away — online or offline.',

    'button_delete_card' => 'Delete and use a different card.',
    'button_refund' => 'Refund',

    'alert_min_order_total' => 'You need to spend %s or more to pay with %s.',
    'alert_order_fee' => 'There\'s an additional fee of %s when you pay with %s.',
    'alert_missing_applicable_fee' => 'Missing additional fee for %s payment.',
    'alert_set_default' => 'Payment set as default',
    'alert_setting_missing_id' => 'Extension setting code has not been specified.',
    'alert_invalid_code' => 'Invalid payment gateway code selected.',
    'alert_refund_success' => 'Payment refunded successfully',
    'alert_connect_success' => 'Account connected successfully',
    'alert_connect_failed' => 'Unable to connect your account.',
    'alert_connect_invalid_state' => 'Access denied, invalid state',
    'alert_connect_missing_code' => 'Missing authorization code',
    'alert_connect_not_supported' => 'This payment gateway does not support connecting an account.',
    'alert_disconnect_success' => 'Account disconnected successfully',
    'alert_disconnect_not_revoked' => 'Account disconnected here, but access could not be revoked with the provider. Remove access from your provider dashboard.',

    'label_connection' => 'Connected Account',
    'help_connection' => 'Connect your account to use it in live mode instead of entering live API keys. Test mode keeps using the keys entered below.',
    'text_connected' => 'Connected',
    'text_connected_account' => 'Connected account: %s',
    'text_not_connected' => 'Not connected',
    'button_connect' => 'Connect with %s',
    'button_disconnect' => 'Disconnect',
    'text_disconnect_confirm' => 'Disconnect this account? Live payments will use the live API keys entered below, if any.',
    'label_live_profile_id' => 'Website Profile',
    'help_live_profile_id' => 'The Mollie website profile live payments are created for.',
    'alert_missing_profile_id' => 'Select the Mollie website profile in the payment gateway settings.',

    'help_order_total' => 'The total amount the order must reach before this payment gateway becomes active',
    'help_order_fee' => 'Extra charge to the order total when this payment gateway becomes active',
    'help_order_status' => 'Default order status when this payment method is used. Leave blank to use the default order status set in the order settings (Manage > Settings > Order).',
    'help_capture_status' => 'The order status that captures an authorized payment.',

    'help_permission' => 'Manage payment gateways',
    'help_payments' => 'Select the payment(s) available at this location. Leave blank to use all enabled payments',
    'help_no_payments' => 'No enabled payment was found.',

    'cod' => [
        'text_payment_title' => 'Cash On Delivery',
        'text_payment_desc' => 'Pay with cash when you pick up your order or when is delivered',

    ],

    'paypal' => [
        'text_payment_title' => 'PayPal Express',
        'text_payment_desc' => 'Securely pay using your PayPal account',

        'text_sandbox' => 'Sandbox',
        'text_go_live' => 'Go Live',
        'text_sale' => 'SALE',
        'text_authorization' => 'AUTHORIZATION',

        'label_api_user' => 'Client ID',
        'label_api_pass' => 'Client Secret',
        'label_api_sandbox_user' => 'Sandbox Client ID',
        'label_api_sandbox_pass' => 'Sandbox Client Secret',
        'label_api_mode' => 'Mode',
        'label_api_action' => 'Payment Action',

    ],

    'authorize_net_aim' => [
        'text_payment_title' => 'Authorize.Net (AIM)',
        'text_payment_desc' => 'Pay with your credit card via Authorize.Net',
        'text_go_live' => 'Go Live',
        'text_test' => 'Test',
        'text_test_live' => 'Test Live',
        'text_auth_only' => 'Authorization Only',
        'text_auth_capture' => 'Authorization & Capture',
        'text_visa' => 'Visa',
        'text_mastercard' => 'MasterCard',
        'text_american_express' => 'American Express',
        'text_jcb' => 'JCB',
        'text_diners_club' => 'Diners Club',

        'label_api_login_id' => 'API Login ID',
        'label_client_key' => 'Client Key',
        'label_transaction_key' => 'Transaction Key',
        'label_transaction_mode' => 'Transaction Mode',
        'label_transaction_type' => 'Transaction Type',

    ],

    'stripe' => [
        'text_payment_title' => 'Stripe Payment',
        'text_payment_desc' => 'Pay with your credit card using Stripe',

        'text_auth_only' => 'Authorization Only',
        'text_auth_capture' => 'Authorization & Capture',
        'text_live' => 'Live',
        'text_test' => 'Test',

        'label_transaction_mode' => 'Transaction Mode',
        'label_transaction_type' => 'Transaction Type',
        'label_test_secret_key' => 'Test Secret Key',
        'label_test_publishable_key' => 'Test Publishable Key',
        'label_live_secret_key' => 'Live Secret Key',
        'label_live_publishable_key' => 'Live Publishable Key',
        'label_test_webhook_secret' => 'Test Webhook Secret',
        'label_live_webhook_secret' => 'Live Webhook Secret',
        'label_locale_code' => 'Locale Code',
        'label_offsite_enabled' => 'Offsite Mode (Stripe Checkout)',
        'help_offsite_enabled' => 'Enabling offsite mode will redirect customers to a Stripe hosted payment page to complete the payment.',

    ],

    'mollie' => [
        'text_payment_title' => 'Mollie Payment',
        'text_payment_desc' => 'Pay with your credit card through Mollie',

        'text_live' => 'Live',
        'text_test' => 'Test',

        'label_transaction_mode' => 'Transaction Mode',
        'label_test_api_key' => 'Test API Key',
        'label_live_api_key' => 'Live API Key',
    ],

    'square' => [
        'text_payment_title' => 'Square Payment',
        'text_payment_desc' => 'Pay with your credit card using Square',

        'text_live' => 'Live',
        'text_test' => 'Test',

        'label_transaction_mode' => 'Transaction Mode',
        'label_test_app_id' => 'Test Application ID',
        'label_test_access_token' => 'Test Access Token',
        'label_test_location_id' => 'Test Location ID',
        'label_live_app_id' => 'Live Application ID',
        'label_live_access_token' => 'Live Access Token',
        'label_live_location_id' => 'Live Location ID',

    ],
];
