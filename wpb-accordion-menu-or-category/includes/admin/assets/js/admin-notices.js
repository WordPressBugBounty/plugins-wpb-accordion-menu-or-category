/**
 * Dismiss/snooze interactions for the Pro-discount and WordPress.org review
 * admin notices. Vanilla JS, no dependencies.
 */
(function () {
	'use strict';

	function post(action, extra) {
		var params = Object.assign(
			{
				action: action,
				nonce: window.WPBeanMENotices ? window.WPBeanMENotices.nonce : '',
			},
			extra || {}
		);

		var body = Object.keys(params)
			.map(function (key) {
				return encodeURIComponent(key) + '=' + encodeURIComponent(params[key]);
			})
			.join('&');

		var ajaxUrl = (window.WPBeanMENotices && window.WPBeanMENotices.ajaxUrl) || window.ajaxurl;

		fetch(ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body,
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		var discountNotice = document.querySelector('[data-notice="discount"]');
		if (discountNotice) {
			discountNotice.addEventListener('click', function (event) {
				if (event.target.closest('.notice-dismiss')) {
					post('wpbean_me_dismiss_discount_notice');
				}
			});
		}

		var reviewNotice = document.querySelector('[data-notice="review"]');
		if (reviewNotice) {
			reviewNotice.addEventListener('click', function (event) {
				var actionLink = event.target.closest('[data-wpbean-me-review-action]');
				if (actionLink) {
					event.preventDefault();
					post('wpbean_me_review_notice_action', {
						type: actionLink.getAttribute('data-wpbean-me-review-action'),
					});
					reviewNotice.style.display = 'none';
					return;
				}

				if (event.target.closest('.notice-dismiss')) {
					post('wpbean_me_review_notice_action', { type: 'later' });
				}
			});
		}
	});
})();
