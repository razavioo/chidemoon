(function () {
	'use strict';

	function init(root) {
		if (root.dataset.chidemoonReady === '1') return;
		root.dataset.chidemoonReady = '1';
		root.classList.add('is-enhanced');
		var hotspots = root.querySelectorAll('.chidemoon-shop-the-look__hotspot');
		var tooltips = root.querySelectorAll('.chidemoon-shop-the-look__tooltip');
		var active = null;
		var focusManaged = false;
		var closeTimer;

		function tooltipFor(spot) {
			return document.getElementById(spot.dataset.tooltip);
		}

		function place(spot, tooltip) {
			tooltip.style.left = '';
			tooltip.style.top = '';
			var canvas = root.querySelector('.chidemoon-shop-the-look__canvas');
			if (!canvas) return;
			var canvasRect = canvas.getBoundingClientRect();
			var spotRect = spot.getBoundingClientRect();
			if (window.matchMedia('(max-width: 640px)').matches && tooltip.showPopover) {
				tooltip.setAttribute('popover', 'manual');
				if (!tooltip.matches(':popover-open')) tooltip.showPopover();
				var viewportWidth = document.documentElement.clientWidth;
				var viewportHeight = document.documentElement.clientHeight;
				var x = (spotRect.left + spotRect.right - tooltip.offsetWidth) / 2;
				var y = spotRect.bottom + tooltip.offsetHeight + 20 <= viewportHeight ?
					spotRect.bottom + 8 : spotRect.top - tooltip.offsetHeight - 8;
				tooltip.style.setProperty('--ch-mobile-card-x', Math.max(12, Math.min(x, viewportWidth - tooltip.offsetWidth - 12)) + 'px');
				tooltip.style.setProperty('--ch-mobile-card-y', Math.max(12, Math.min(y, viewportHeight - tooltip.offsetHeight - 12)) + 'px');
				return;
			}
			if (tooltip.hidePopover && tooltip.matches(':popover-open')) tooltip.hidePopover();
			tooltip.removeAttribute('popover');
			var width = tooltip.offsetWidth || 288;
			var height = tooltip.offsetHeight || 240;
			var centerX = spotRect.left - canvasRect.left + spotRect.width / 2;
			var centerY = spotRect.top - canvasRect.top + spotRect.height / 2;
			var left = centerX + 12;
			if (left + width > canvasRect.width - 12) left = centerX - width - 12;
			if (left < 12) left = (canvasRect.width - width) / 2;
			var header = document.querySelector('.elementor-location-header');
			var headerBottom = header ? header.getBoundingClientRect().bottom : 0;
			var minTop = Math.max(12, headerBottom + 12 - canvasRect.top);
			tooltip.style.left = Math.max(12, Math.min(left, canvasRect.width - width - 12)) + 'px';
			tooltip.style.top = Math.max(minTop, Math.min(centerY - height / 2, canvasRect.height - height - 12)) + 'px';
		}

		function closeAll(restore) {
			clearTimeout(closeTimer);
			var previous = active;
			hotspots.forEach(function (spot) { spot.setAttribute('aria-expanded', 'false'); });
			tooltips.forEach(function (tooltip) {
				if (tooltip.hidePopover && tooltip.matches(':popover-open')) tooltip.hidePopover();
				tooltip.hidden = true;
				tooltip.style.left = '';
				tooltip.style.top = '';
			});
			active = null;
			if (restore && previous && focusManaged) previous.focus();
			focusManaged = false;
		}

		function open(spot, tooltip, moveFocus) {
			closeAll(false);
			spot.setAttribute('aria-expanded', 'true');
			tooltip.hidden = false;
			var image = tooltip.querySelector('img');
			if (image) image.loading = 'eager';
			active = spot;
			place(spot, tooltip);
			focusManaged = Boolean(moveFocus);
			if (moveFocus) {
				var focusTarget = tooltip.querySelector('.chidemoon-shop-the-look__close, a');
				if (focusTarget) focusTarget.focus({ preventScroll: true });
			}
		}

		hotspots.forEach(function (spot) {
			var tooltip = tooltipFor(spot);
			if (!tooltip) return;
			var touchActivation = false;
			spot.addEventListener('pointerdown', function (event) {
				touchActivation = event.pointerType === 'touch' || event.pointerType === 'pen';
			});

			spot.addEventListener('pointerenter', function (event) {
				if (event.pointerType === 'mouse' && (active !== spot || !focusManaged)) open(spot, tooltip, false);
			});
			spot.addEventListener('pointerleave', function (event) {
				if (event.pointerType === 'mouse' && active === spot) {
					closeTimer = setTimeout(function () { closeAll(focusManaged); }, 240);
				}
			});
			tooltip.addEventListener('pointerenter', function (event) {
				if (event.pointerType === 'mouse' && active === spot) clearTimeout(closeTimer);
			});
			tooltip.addEventListener('pointerleave', function (event) {
				if (event.pointerType === 'mouse' && active === spot) closeAll(focusManaged);
			});
			spot.addEventListener('click', function (event) {
				event.stopPropagation();
				var timed = event.detail !== 0 && touchActivation;
				touchActivation = false;
				var moveFocus = event.detail === 0 || timed;
				if (active === spot && focusManaged) {
					closeAll(true);
				} else {
					open(spot, tooltip, moveFocus);
					if (timed) {
						closeTimer = setTimeout(function () { closeAll(true); }, 2000);
					}
				}
			});
		});

		tooltips.forEach(function (tooltip) {
			var image = tooltip.querySelector('img');
			if (image) {
				image.addEventListener('load', function () { if (!tooltip.hidden && active) place(active, tooltip); });
				image.addEventListener('error', function () {
					image.hidden = true;
					if (!tooltip.hidden && active) place(active, tooltip);
				});
			}
			var close = tooltip.querySelector('.chidemoon-shop-the-look__close');
			if (close) close.addEventListener('click', function () { closeAll(true); });
		});

		root.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && active) {
				event.preventDefault();
				closeAll(true);
			}
		});
		document.addEventListener('click', function (event) {
			if (!root.contains(event.target)) closeAll(false);
		});
		function reposition() {
			if (active) {
				var tooltip = tooltipFor(active);
				if (tooltip) place(active, tooltip);
			}
		}
		window.addEventListener('resize', reposition);
		window.addEventListener('scroll', reposition, { passive: true, capture: true });
	}

	function boot() {
		document.querySelectorAll('.chidemoon-shop-the-look').forEach(init);
	}

	// Elementor frontend compatibility: Elementor loads widgets via AJAX after DOMContentLoaded.
	function bootElementor() {
		if (window.elementorFrontend && window.elementorFrontend.hooks) {
			window.elementorFrontend.hooks.addAction('frontend/element_ready/chidemoon-shop-the-look.default', function ($scope) {
				$scope[0].querySelectorAll('.chidemoon-shop-the-look').forEach(init);
				// also handle case where widget is inside generic HTML via shortcode
				document.querySelectorAll('.chidemoon-shop-the-look').forEach(init);
			});
			// Fallback for any new nodes added dynamically (Elementor preview, AJAX)
			if (window.MutationObserver) {
				var observer = new MutationObserver(function (mutations) {
					mutations.forEach(function (m) {
						m.addedNodes.forEach(function (node) {
							if (node.nodeType === 1) {
								if (node.classList && node.classList.contains('chidemoon-shop-the-look')) init(node);
								node.querySelectorAll && node.querySelectorAll('.chidemoon-shop-the-look').forEach(init);
							}
						});
					});
				});
				observer.observe(document.body, { childList: true, subtree: true });
			}
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { boot(); bootElementor(); });
	} else {
		boot();
		bootElementor();
	}
	// Also try after a delay for Elementor preview iframe
	window.addEventListener('load', boot);
})();
