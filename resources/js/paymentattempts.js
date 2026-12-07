/*
 * Payment attempts form widget
 *
 * Opens the refund record editor modal when a [data-control="refund"] button is clicked.
 *
 * Data API: <div data-control="payment-attempts" data-alias="...">
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    class PaymentAttempts {
        constructor(element, options) {
            this.el = element
            this.options = options

            this.init()
        }

        init() {
            ti.on(this.el, 'click.ti.paymentAttempts', '[data-control="refund"]', (event, target) => this.loadRecordForm(event, target))
        }

        dispose() {
            ti.off(this.el, '.ti.paymentAttempts')
            ti.widget.forget(this.el, 'paymentAttempts')
            this.el = null
        }

        loadRecordForm(event, button) {
            new ti.recordEditor.modal({
                alias: this.options.alias,
                recordId: ti.utils.data(button, 'logId'),
                onSave() {
                    this.hide()
                },
            })
        }
    }

    PaymentAttempts.DEFAULTS = {
        alias: undefined,
    }

    ti.widget('paymentAttempts', PaymentAttempts, {selector: '[data-control="payment-attempts"]'})
})();
