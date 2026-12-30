((window, document) => {
	'use strict';

	XF.cv6SubmitLoading = XF.Element.newHandler({
		eventNameSpace: 'cv6SubmitLoading',
		options: {
			hideSubmitRow: false,
		},

		init() {
			const form = this.target.tagName === 'FORM'
				? this.target
				: this.target.closest('form');
			if (!form) {
				return;
			}

			if (this.options.hideSubmitRow) {
				form.dataset.cv6HideSubmitRow = '1';
			}

			if (form.dataset.cv6SubmitLoadingBound === '1') {
				return;
			}
			form.dataset.cv6SubmitLoadingBound = '1';

			const setLoading = (loading) => {
				form.classList.toggle('is-cv6Submitting', loading);
				if (form.dataset.cv6HideSubmitRow === '1') {
					form.classList.toggle('is-cv6HideSubmitRow', loading);
				}

				const submitButtons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
				submitButtons.forEach((btn) => {
					btn.disabled = loading;
					btn.classList.toggle('is-disabled', loading);
				});
			};

			XF.on(form, 'ajax-submit:before', () => setLoading(true));
			XF.on(form, 'ajax-submit:always', () => setLoading(false));
		},
	});

	XF.Element.register('cv6-submit-loading', 'XF.cv6SubmitLoading');
})(window, document);
