/*
 * Authorize.Net (Accept Hosted UI) payment form (storefront checkout, plain JS — no jQuery or window.ti)
 *
 * Loads Accept.js/AcceptUI.js, shows the hosted card form when the theme's checkout form is
 * submitted with Authorize.Net selected, then resubmits with the returned opaque data.
 *
 * Events:
 * - handleAuthorizeNetAimResponse (window) - detail: {response}; dispatched by the AcceptUI response callback
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict"

    // Already loaded
    if (window.AuthorizeNetAim !== undefined)
        return

    // Callback named in the AcceptUI button's data-responseHandler attribute
    window.authorizeNetAimResponseHandler = function (response) {
        window.dispatchEvent(new CustomEvent('handleAuthorizeNetAimResponse', {detail: {response}}))
    }

    let current = null

    class AuthorizeNetAim {
        constructor(element, options) {
            this.el = element
            this.options = options || {}
            this.checkoutContainer = this.el.closest('[data-control="checkout"]')
            this.checkoutForm = this.checkoutContainer ? this.checkoutContainer.querySelector('form') : null
            this.acceptJsLoaded = false

            this.submitHandler = (event) => this.showForm(event)
            this.responseListener = (event) => this.responseHandler(event, event.detail.response)

            this.init()
        }

        dispose() {
            if (this.checkoutForm) this.checkoutForm.removeEventListener('ti:checkout.submit', this.submitHandler)
            window.removeEventListener('handleAuthorizeNetAimResponse', this.responseListener)
        }

        init() {
            if (!this.checkoutForm || selectedPaymentCode(this.checkoutContainer) !== 'authorizenetaim') return

            this.acceptButton = this.checkoutContainer.querySelector(this.options.buttonSelector)

            if (!this.acceptButton) return

            if (!(this.acceptButton.getAttribute('data-clientKey') || '').length
                || !(this.acceptButton.getAttribute('data-apiLoginID') || '').length
            ) throw new Error('Missing Authorize.Net client key or API Login ID')

            if (current) current.dispose()
            current = this

            this.loadScripts().then(() => {
                if (current !== this) return

                this.checkoutForm.addEventListener('ti:checkout.submit', this.submitHandler)
                window.addEventListener('handleAuthorizeNetAimResponse', this.responseListener)

                this.acceptJsLoaded = true
            })
        }

        loadScripts() {
            return Promise.all([
                loadScript(this.options.acceptJsEndpoint+'/v1/Accept.js'),
                loadScript(this.options.acceptJsEndpoint+'/v3/AcceptUI.js'),
            ])
        }

        showForm(event) {
            if (selectedPaymentCode(this.checkoutContainer) !== 'authorizenetaim') return

            // Prevent the form from submitting with the default action
            event.preventDefault()

            this.checkoutContainer.querySelector(this.options.errorSelector)?.replaceChildren()

            document.getElementById('AcceptUIContainer')?.classList.add('show')
            document.getElementById('AcceptUIBackground')?.classList.add('show')
        }

        hideForm() {
            document.getElementById('AcceptUIContainer')?.classList.remove('show')
            document.getElementById('AcceptUIBackground')?.classList.remove('show')
        }

        responseHandler(event, response) {
            const form = this.checkoutForm,
                errorElement = this.checkoutContainer.querySelector(this.options.errorSelector)

            if (selectedPaymentCode(this.checkoutContainer) !== 'authorizenetaim') return

            if (response.messages.resultCode === "Error") {
                if (errorElement) {
                    errorElement.replaceChildren(...response.messages.message.map((message) => {
                        const line = document.createElement('div')
                        line.textContent = message.code+': '+message.text
                        return line
                    }))
                }

                this.hideForm()
            } else {
                setInputValue(form, 'authorizenetaim_DataDescriptor', response.opaqueData.dataDescriptor)
                setInputValue(form, 'authorizenetaim_DataValue', response.opaqueData.dataValue)

                // Stop intercepting and resubmit so the theme completes the checkout
                form.removeEventListener('ti:checkout.submit', this.submitHandler)
                form.requestSubmit()
            }
        }
    }

    AuthorizeNetAim.DEFAULTS = {
        acceptJsEndpoint: undefined,
        buttonSelector: '.AcceptUI',
        errorSelector: '#authorizenetaim-errors',
    }

    // HELPERS
    // ============================

    function selectedPaymentCode(container) {
        if (!container) return null
        const name = container.dataset.paymentInputName || 'payment'
        const input = container.querySelector('input[name="'+name+'"]:checked')
        return input ? input.value : null
    }

    function setInputValue(form, name, value) {
        const input = form.querySelector('input[name="'+name+'"]')
        if (input) input.value = value
    }

    const loadedScripts = {}

    function loadScript(src) {
        if (!loadedScripts[src]) {
            loadedScripts[src] = new Promise((resolve, reject) => {
                const script = document.createElement('script')
                script.src = src
                script.onload = () => resolve()
                script.onerror = () => {
                    delete loadedScripts[src]
                    reject(new Error('Failed to load '+src))
                }
                document.head.append(script)
            })
        }

        return loadedScripts[src]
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

    window.AuthorizeNetAim = AuthorizeNetAim

    function render() {
        const element = document.getElementById('authorizeNetAimPaymentForm')
        if (!element) return

        new AuthorizeNetAim(element, Object.assign({}, AuthorizeNetAim.DEFAULTS, dataOptions(element)))
    }

    document.addEventListener('render', render)
})();
