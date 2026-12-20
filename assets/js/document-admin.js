(function () {
	'use strict';

	// The shortcode fields on the document screen: select the whole shortcode when a field gets focus, ready to copy.
	document.addEventListener('focusin', function (event) {
		var field = event.target;
		if (field && field.classList && field.classList.contains('gdlinks-shortcode')) {
			field.select();
		}
	});
}());
