((window, document) => {
    'use strict';

    /**
     * Click handler that tests shared Gemini API credentials from the ACP options form.
     */
    XF.cv6GeminiTest = XF.Event.newHandler({
        eventType: 'click',
        eventNameSpace: 'cv6GeminiTest',
        options: {
            url: null,
            result: null,
            testingText: 'Testing connection...',
            replyLabel: 'Reply:',
            errorText: 'Request failed.',
        },

        loading: false,

        init() {
            // Initialization handled on click to read current form values.
        },

        async click(e) {
            e.preventDefault();

            if (this.loading || !this.options.url) {
                return;
            }

            const target = this.target;
            const form = target.closest('form');
            const wrapper = target.closest('.cv6-gemini-test');
            const resultEl = this.options.result
                ? XF.findRelativeIf(this.options.result, target)
                : (wrapper ? wrapper.querySelector('.js-cv6GeminiTestResult') : null);

            const apiKeyInput = form ? form.querySelector('input[name="options[cv6GeminiApiKey]"]') : null;
            const modelInput = form ? form.querySelector('select[name="options[cv6GeminiDefaultModel]"], input[name="options[cv6GeminiDefaultModel]"]') : null;
            const versionInput = form ? form.querySelector('select[name="options[cv6GeminiApiVersion]"], input[name="options[cv6GeminiApiVersion]"]') : null;

            const payload = {
                api_key: apiKeyInput ? apiKeyInput.value.trim() : '',
                model: modelInput ? modelInput.value.trim() : '',
                api_version: versionInput ? versionInput.value.trim() : '',
            };

            this.loading = true;
            target.disabled = true;
            target.classList.add('is-disabled');

            if (resultEl) {
                this.renderMessage(resultEl, 'is-loading', this.options.testingText, '');
            }

            try {
                const res = await XF.ajax('POST', this.options.url, payload, null, {
                    skipDefault: true,
                    skipError: true,
                });
                const data = (res && res.data && typeof res.data === 'object') ? res.data : null;

                if (!resultEl) {
                    return;
                }

                if (data && data.ok) {
                    this.renderMessage(resultEl, 'is-success', data.message || '', data.reply || '');
                } else if (data && data.message) {
                    this.renderMessage(resultEl, 'is-error', data.message, '');
                } else if (data && Array.isArray(data.errors) && data.errors.length > 0) {
                    this.renderMessage(resultEl, 'is-error', String(data.errors[0]), '');
                } else {
                    this.renderMessage(resultEl, 'is-error', this.options.errorText, '');
                }
            } catch (err) {
                if (resultEl) {
                    this.renderMessage(resultEl, 'is-error', this.options.errorText, '');
                }
            } finally {
                this.loading = false;
                target.disabled = false;
                target.classList.remove('is-disabled');
            }
        },

        renderMessage(container, stateClass, message, reply) {
            container.classList.remove('is-hidden', 'is-loading', 'is-success', 'is-error');
            container.classList.add(stateClass);
            container.textContent = '';

            const msgSpan = document.createElement('span');
            msgSpan.className = 'cv6-gemini-test-message';
            msgSpan.textContent = message;
            container.appendChild(msgSpan);

            if (reply) {
                const replyWrap = document.createElement('div');
                replyWrap.className = 'cv6-gemini-test-reply';

                const labelSpan = document.createElement('strong');
                labelSpan.textContent = this.options.replyLabel + ' ';
                replyWrap.appendChild(labelSpan);

                const codeEl = document.createElement('code');
                codeEl.textContent = reply;
                replyWrap.appendChild(codeEl);

                container.appendChild(replyWrap);
            }
        },
    });

    XF.Event.register('click', 'cv6-gemini-test', 'XF.cv6GeminiTest');
})(window, document);
