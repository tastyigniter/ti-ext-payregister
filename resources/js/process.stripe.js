/*
 * Stripe payment form (storefront checkout, plain JS — no jQuery or window.ti)
 *
 * Mounts the Stripe Payment Element into #stripe-card-element and confirms the payment
 * when the theme's checkout form is submitted with Stripe selected (onsite mode only).
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict"

    // Already loaded
    if (window.ProcessStripe !== undefined)
        return

    let current = null

    class ProcessStripe {
        constructor(element, options) {
            this.el = element
            this.options = options || {}
            this.checkoutContainer = this.el.closest('[data-control="checkout"]')
            this.checkoutForm = this.checkoutContainer ? this.checkoutContainer.querySelector('form') : null
            this.stripe = null
            this.elements = null
            this.paymentElement = null

            this.submitHandler = (event) => this.submitFormHandler(event)
            this.nativeSubmitHandler = () => this.onNativeSubmit()
            this.failHandler = () => this.onRequestFail()

            this.init()
        }

        dispose() {
            if (this.checkoutForm) {
                this.checkoutForm.removeEventListener('ti:checkout.submit', this.submitHandler)
                this.checkoutForm.removeEventListener('submit', this.nativeSubmitHandler)
            }
            window.removeEventListener('ajaxFail', this.failHandler)
            this.stripe = null
            this.elements = null
            this.paymentElement = null
        }

        init() {
            if (!this.checkoutForm || selectedPaymentCode(this.checkoutContainer) !== 'stripe') return

            const cardElement = document.querySelector(this.options.cardSelector)
            if (!cardElement || cardElement.querySelector('iframe'))
                return

            if (this.options.publishableKey === undefined || !this.options.publishableKey)
                throw new Error('Missing stripe publishable key, configure publishableKey in the payment method settings.')

            this.initStripe()

            this.checkoutForm.addEventListener('ti:checkout.submit', this.submitHandler)
            this.checkoutForm.addEventListener('submit', this.nativeSubmitHandler)
            window.addEventListener('ajaxFail', this.failHandler)

            if (current) current.dispose()
            current = this
        }

        initStripe() {
            if (!this.options.paymentIntentSecret) return

            // Create a Stripe client.
            this.stripe = Stripe(this.options.publishableKey, this.options.stripeOptions)

            // Used by Stripe to identify this integration
            this.stripe.registerAppInfo({
                name: "TastyIgniter Stripe",
                partner_id: this.options.partnerId,
                url: 'https://tastyigniter.com/marketplace/item/igniter-payregister',
            })

            this.elements = this.stripe.elements({
                clientSecret: this.options.paymentIntentSecret,
            })

            this.paymentElement = this.elements.create('payment', {
                layout: {
                    type: 'tabs',
                },
            })

            // Add an instance of the Payment Element into the `card-element` <div>.
            this.paymentElement.mount(this.options.cardSelector)

            // Handle real-time validation errors from the Payment Element.
            this.paymentElement.on('change', (event) => this.validationErrorHandler(event))
        }

        validationErrorHandler(event) {
            this.setCheckoutButtonDisabled(false)
            this.paymentElement?.update({readOnly: false})
            this.showError(event && event.error ? event.error : null)
        }

        // The Payment Element shows card and validation errors inline itself; show anything else here
        showError(error) {
            const errorElement = this.checkoutContainer.querySelector(this.options.errorSelector)
            if (!errorElement) return

            errorElement.textContent = (error && error.type !== 'card_error' && error.type !== 'validation_error')
                ? (error.message || '') : ''
        }

        setCheckoutButtonDisabled(disabled) {
            document.querySelectorAll('[data-checkout-control="submit"]').forEach((button) => {
                button.disabled = disabled
            })
        }

        onNativeSubmit() {
            if (selectedPaymentCode(this.checkoutContainer) !== 'stripe')
                return

            this.paymentElement?.update({readOnly: true})
        }

        onRequestFail() {
            this.paymentElement?.update({readOnly: false})
        }

        submitFormHandler(event) {
            if (selectedPaymentCode(this.checkoutContainer) !== 'stripe') return

            // Prevent the form from submitting with the default action
            event.preventDefault()

            this.setCheckoutButtonDisabled(true)

            this.stripe.confirmPayment({
                elements: this.elements,
                redirect: 'if_required',
            }).then((result) => {
                const paymentIntentStatus = (result.error && result.error.payment_intent)
                    ? result.error.payment_intent.status : null

                if (result.error && !(paymentIntentStatus === 'requires_capture' || paymentIntentStatus === 'succeeded')) {
                    // Inform the user if there was an error.
                    this.setCheckoutButtonDisabled(false)
                    this.validationErrorHandler(result)
                } else {
                    // Stop intercepting and resubmit so the theme completes the checkout
                    this.checkoutForm.removeEventListener('ti:checkout.submit', this.submitHandler)
                    this.checkoutForm.requestSubmit()
                }
            })
        }
    }

    ProcessStripe.DEFAULTS = {
        publishableKey: undefined,
        paymentIntentSecret: undefined,
        stripeOptions: undefined,
        partnerId: 'pp_partner_JZyCCGR3cOwj9S',
        cardSelector: '#stripe-card-element',
        errorSelector: '#stripe-card-errors',
    }

    // HELPERS
    // ============================

    function selectedPaymentCode(container) {
        if (!container) return null
        const name = container.dataset.paymentInputName || 'payment'
        const input = container.querySelector('input[name="'+name+'"]:checked')
        return input ? input.value : null
    }

    function dataOptions(element) {
        const options = {}
        Object.keys(element.dataset).forEach((key) => {
            const value = element.dataset[key]
            try {
                options[key] = JSON.parse(value)
            } catch (e) {
                options[key] = value
            }
        })
        return options
    }

    // INIT
    // ============================

    window.ProcessStripe = ProcessStripe

    function render() {
        const element = document.getElementById('stripePaymentForm')
        if (!element) return

        new ProcessStripe(element, Object.assign({}, ProcessStripe.DEFAULTS, dataOptions(element)))
    }

    document.addEventListener('render', render)
})();
