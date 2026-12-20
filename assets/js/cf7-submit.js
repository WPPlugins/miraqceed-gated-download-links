(function () {
	'use strict';

	/**
	 * The document name and thank-you URL for the form that was sent, or null.
	 */
	function documentFor(event) {
		if (!event) {
			return null;
		}
		var target = event.target;
		var form = null;
		if (target && typeof target.getAttribute === 'function') {
			form = target.tagName === 'FORM' ? target : target.querySelector('form');
		}
		if (form && form.hasAttribute('data-gdlinks-document')) {
			return {
				name: form.getAttribute('data-gdlinks-document'),
				thanks: form.getAttribute('data-gdlinks-thanks') || ''
			};
		}
		return null;
	}

	document.addEventListener('wpcf7mailsent', function (event) {
		var doc = documentFor(event);
		if (!doc) {
			return;
		}
		var thanksUrl = doc.thanks;

		var done = false;
		var go = function () {
			if (done) {
				return;
			}
			done = true;
			if (thanksUrl) {
				window.location.href = thanksUrl;
			}
		};

		window.dataLayer = window.dataLayer || [];
		var payload = {
			event: 'material_request',
			material_name: doc.name
		};
		if (thanksUrl) {
			// Let GTM finish its tags first; the timeout covers a missing or slow GTM.
			payload.eventCallback = go;
			payload.eventTimeout = 2000;
		}
		window.dataLayer.push(payload);

		if (thanksUrl) {
			window.setTimeout(go, 2000);
		}
	});
})();
