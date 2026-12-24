/*
 * Square payment form (storefront checkout, plain JS — no jQuery or window.ti)
 *
 * Mounts the Square card element into #square-card-element and tokenizes the card
 * when the theme's checkout form is submitted with Square selected.
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict"

    // Already loaded
    if (window.ProcessSquare !== undefined)
        return

    let current = null

    class ProcessSquare {
        constructor(element, options) {
            this.el = element
            this.options = options || {}
            this.checkoutContainer = this.el.closest('[data-control="checkout"]')
            this.checkoutForm = this.checkoutContainer ? this.checkoutContainer.querySelector('form') : null
            this.card = null
            this.payments = null
            this.submitHandler = (event) => this.submitFormHandler(event)

            this.init()
        }

        dispose() {
            if (this.checkoutForm) this.checkoutForm.removeEventListener('ti:checkout.submit', this.submitHandler)
            this.card = null
            this.payments = null
        }

        init() {
            if (!this.checkoutForm || selectedPaymentCode(this.checkoutContainer) !== 'square') return

            const cardElement = document.querySelector(this.options.cardSelector)
            if (!cardElement || cardElement.querySelector('iframe'))
                return

            if (this.options.applicationId === undefined)
                throw new Error('Missing square application id')

            this.payments = window.Square.payments(this.options.applicationId, this.options.locationId)

            this.initializeCard(this.payments).catch((e) => {
                throw new Error('Initializing Card failed', {cause: e})
            })

            this.checkoutForm.addEventListener('ti:checkout.submit', this.submitHandler)

            if (current) current.dispose()
            current = this
        }

        async initializeCard(payments) {
            this.card = await payments.card({
                style: this.options.cardFormStyle,
            })
            await this.card.attach(this.options.cardSelector)
        }

        async submitFormHandler(event) {
            if (selectedPaymentCode(this.checkoutContainer) !== 'square') return

            // Prevent the form from submitting with the default action
            event.preventDefault()

            this.showErrors([])

            try {
                const tokenResult = await this.card.tokenize()
                await this.onResponseReceived(tokenResult)
            } catch (error) {
                this.showErrors([error])
            }
        }

        showErrors(errors) {
            const errorElement = this.checkoutForm.querySelector(this.options.errorSelector)
            if (!errorElement) return

            errorElement.replaceChildren()
            if (!errors.length) return

            const title = document.createElement('b')
            title.textContent = 'Encountered errors:'
            errorElement.append(title)
            errors.forEach((error) => {
                const line = document.createElement('div')
                line.textContent = error.message
                errorElement.append(line)
            })
        }

        async onResponseReceived(tokenResult) {
            const form = this.checkoutForm,
                verificationDetails = {
                    intent: 'CHARGE',
                    amount: String(this.options.orderTotal),
                    currencyCode: this.options.currencyCode,
                    billingContact: {
                        givenName: fieldValue(this.checkoutContainer, 'first_name'),
                        familyName: fieldValue(this.checkoutContainer, 'last_name'),
                    },
                }

            if (tokenResult.errors) {
                this.showErrors(tokenResult.errors)
                return
            }

            const verificationToken = await this.verifyBuyerHelper(tokenResult, verificationDetails)

            setInputValue(form, 'square_card_nonce', tokenResult.token)
            setInputValue(form, 'square_card_token', verificationToken)

            // Stop intercepting and resubmit so the theme completes the checkout
            this.checkoutForm.removeEventListener('ti:checkout.submit', this.submitHandler)
            form.requestSubmit()
        }

        async verifyBuyerHelper(paymentToken, verificationDetails) {
            const verificationResults = await this.payments.verifyBuyer(
                paymentToken.token,
                verificationDetails,
            )
            return verificationResults.token
        }
    }

    ProcessSquare.DEFAULTS = {
        applicationId: undefined,
        locationId: undefined,
        orderTotal: undefined,
        currencyCode: undefined,
        cardSelector: '#square-card-element',
        errorSelector: '#square-card-errors',
        cardFormStyle: {
            input: {
                backgroundColor: '#FFF',
                color: '#000000',
                fontSize: '16px',
            },
            'input::placeholder': {
                color: '#A5A5A5',
            },
            '.message-icon': {
                color: '#A5A5A5',
            },
        },
    }

    // HELPERS
    // ============================

    function selectedPaymentCode(container) {
        if (!container) return null
        const name = container.dataset.paymentInputName || 'payment'
        const input = container.querySelector('input[name="'+name+'"]:checked')
        return input ? input.value : null
    }

    // Checkout field value by name, or by Livewire binding (wire:model[.modifiers]="fields.<name>")
    function fieldValue(container, name) {
        const byName = container.querySelector('input[name="'+name+'"], input[name="fields.'+name+'"]')
        if (byName) return byName.value

        const bound = Array.from(container.querySelectorAll('input')).find((input) => {
            return Array.from(input.attributes).some((attr) => {
                return attr.name.startsWith('wire:model') && (attr.value === 'fields.'+name || attr.value === name)
            })
        })

        return bound ? bound.value : ''
    }

    function setInputValue(form, name, value) {
        const input = form.querySelector('input[name="'+name+'"]')
        if (input) input.value = value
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

    window.ProcessSquare = ProcessSquare

    function render() {
        const element = document.getElementById('squarePaymentForm')
        if (!element) return

        new ProcessSquare(element, Object.assign({}, ProcessSquare.DEFAULTS, dataOptions(element)))
    }

    document.addEventListener('render', render)
})();
