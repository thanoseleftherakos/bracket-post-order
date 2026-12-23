/**
 * Drag-and-drop and keyboard ordering for the post and term list tables.
 */
(function($) {
	'use strict';

	if (typeof bracket_po_vars === 'undefined') {
		return;
	}

	var vars = bracket_po_vars;
	var i18n = vars.i18n;

	// Wait before saving, so quick successive drags are sent once
	var SAVE_DELAY = 800;

	// Rows with an item, not the Quick Edit form or "No items found"
	var ROWS = '> tr[id]:not(.inline-edit-row)';

	$(function() {
		var $table = $('table.wp-list-table').first();
		var $list = $table.find('#the-list');

		if (!$list.length) {
			return;
		}

		var previousOrder = null;
		var saveTimer = null;
		var keyboardRow = null;
		var keyboardNextSibling = null;

		// Show a brief notification with optional undo
		function showNotice(type, message, undoCallback) {
			var $p = $('<p></p>').text(message);
			var $notice = $('<div class="notice bracket-po-ajax-notice"></div>').addClass('notice-' + type).append($p);

			if (undoCallback) {
				$('<button type="button" class="button-link bracket-po-undo-link"></button>')
					.text(i18n.undo)
					.on('click', function() {
						$notice.remove();
						undoCallback();
					})
					.appendTo($p);
			}

			$('.bracket-po-ajax-notice').remove();
			// WordPress marks the place for notices, below the title and its buttons
			var $headerEnd = $('.wrap > .wp-header-end');
			($headerEnd.length ? $headerEnd : $('.wrap > h1')).first().after($notice);
			setTimeout(function() {
				$notice.fadeOut(300, function() { $(this).remove(); });
			}, undoCallback ? 8000 : 2000);
		}

		// ARIA live region for screen reader announcements
		var $liveRegion = $('<div class="screen-reader-text" aria-live="assertive"></div>').appendTo('body');

		function announce(message) {
			$liveRegion.text(message);
		}

		function getOrder() {
			return $list.sortable('serialize');
		}

		function getSaveData(order) {
			return $.extend({ action: vars.save_action, nonce: vars.nonce, order: order }, vars.save_data);
		}

		function post(data, onSuccess, errorMessage) {
			$.post(vars.ajax_url, data).done(function(response) {
				if (response && response.success) {
					onSuccess();
				} else {
					showNotice('error', errorMessage);
				}
			}).fail(function() {
				showNotice('error', errorMessage);
			});
		}

		function save(undoOrder) {
			post(getSaveData(getOrder()), function() {
				var $rows = $list.find(ROWS).addClass('bracket-po-highlight');
				setTimeout(function() {
					$rows.removeClass('bracket-po-highlight');
				}, 1000);

				showNotice('success', i18n.order_saved, function() {
					post(getSaveData(undoOrder), function() {
						showNotice('success', i18n.order_reverted);
						location.reload();
					}, i18n.save_failed);
				});
			}, i18n.save_failed);
		}

		// Leaving the page while a drag waits to be saved: send it now
		$(window).on('pagehide', function() {
			if (saveTimer) {
				clearTimeout(saveTimer);
				saveTimer = null;
				navigator.sendBeacon(vars.ajax_url, new URLSearchParams(getSaveData(getOrder())));
			}
		});

		// --- Reset order ---
		if (vars.reset_data) {
			var $sortSelect = $('<select></select>').attr('aria-label', i18n.reset_order);
			$.each(vars.reset_options, function(value, label) {
				$('<option></option>').val(value).text(label).appendTo($sortSelect);
			});

			var $resetButton = $('<button type="button" class="button"></button>')
				.text(i18n.reset_order)
				.on('click', function() {
					if (!window.confirm(i18n.reset_confirm)) {
						return;
					}

					// A drag still waiting would bring the old order back
					clearTimeout(saveTimer);
					saveTimer = null;

					post($.extend({
						action: 'bracket_po_reset_order',
						nonce: vars.nonce,
						sort_by: $sortSelect.val()
					}, vars.reset_data), function() {
						showNotice('success', i18n.reset_success);
						setTimeout(function() { location.reload(); }, 800);
					}, i18n.reset_failed);
				});

			$('<div class="bracket-po-reset-wrap alignleft actions"></div>')
				.append($sortSelect, $resetButton)
				.insertAfter('.tablenav.top .actions:last');
		}

		// --- Drag and drop ---
		$list.sortable({
			items: ROWS,
			axis: 'y',
			placeholder: 'bracket-po-sortable-placeholder',
			cursor: 'grabbing',
			opacity: 0.8,
			tolerance: 'pointer',
			// Touch: a longer distance prevents accidental drags
			distance: ('ontouchstart' in window || navigator.maxTouchPoints > 0) ? 10 : 1,
			helper: function(e, $row) {
				// Fix column widths during drag to prevent table collapse
				$row.children().each(function() {
					var $cell = $(this);
					if ($cell.is(':hidden')) {
						// Hidden cells lose the table context that hides them
						$cell.css('display', 'none');
					} else {
						$cell.width($cell.width());
					}
				});
				return $row;
			},
			start: function(e, ui) {
				// Undo goes back to this order, unless an earlier drag is still
				// waiting to be saved: they are reverted together
				if (!saveTimer) {
					previousOrder = getOrder();
				}

				// Lock table layout to prevent column reflow during drag
				$table.css({ 'width': $table.outerWidth() + 'px', 'table-layout': 'fixed' });
				$table.find('thead th:visible, thead td:visible').each(function() {
					$(this).css('width', $(this).outerWidth() + 'px');
				});
				ui.placeholder.height(ui.helper.outerHeight());
			},
			stop: function() {
				$table.css({ 'width': '', 'table-layout': '' });
				$table.find('thead th:visible, thead td:visible').css('width', '');
			},
			update: function() {
				var undoOrder = previousOrder;

				clearTimeout(saveTimer);
				saveTimer = setTimeout(function() {
					saveTimer = null;
					save(undoOrder);
				}, SAVE_DELAY);
			}
		});

		// --- Keyboard ---
		$('<div id="bracket-po-keyboard-hint" hidden></div>').text(i18n.keyboard_hint).appendTo('body');

		function prepareRows() {
			$list.find(ROWS).not('.bracket-po-draggable')
				.addClass('bracket-po-draggable')
				.attr({ 'tabindex': '0', 'aria-describedby': 'bracket-po-keyboard-hint' });
		}

		prepareRows();
		// Quick Edit and "Add term" put new rows in the table
		new MutationObserver(prepareRows).observe($list[0], { childList: true });

		function endKeyboardMode() {
			keyboardRow.removeClass('bracket-po-keyboard-active');
			keyboardRow = null;
		}

		function cancelKeyboardMode() {
			$list[0].insertBefore(keyboardRow[0], keyboardNextSibling);
			endKeyboardMode();
		}

		$list.on('keydown', 'tr', function(e) {
			// Only when the row itself has focus: keys typed in its links,
			// checkboxes and Quick Edit fields are not for reordering
			if (e.target !== this) {
				return;
			}

			var $row = $(this);
			var isActive = keyboardRow && keyboardRow.is($row);

			if (!isActive) {
				if (e.key === 'Enter' || e.key === ' ') {
					e.preventDefault();
					// Another row was left without saving
					if (keyboardRow) {
						cancelKeyboardMode();
					}
					keyboardRow = $row.addClass('bracket-po-keyboard-active');
					keyboardNextSibling = this.nextSibling;
					if (!saveTimer) {
						previousOrder = getOrder();
					}
					announce(i18n.keyboard_activated);
				}
				return;
			}

			switch (e.key) {
				case 'ArrowUp':
					e.preventDefault();
					if ($row.prevAll('tr[id]').length) {
						$row.insertBefore($row.prevAll('tr[id]').first()).trigger('focus');
						announce(i18n.keyboard_moved_up);
					}
					break;

				case 'ArrowDown':
					e.preventDefault();
					if ($row.nextAll('tr[id]').length) {
						$row.insertAfter($row.nextAll('tr[id]').first()).trigger('focus');
						announce(i18n.keyboard_moved_down);
					}
					break;

				case 'Enter':
				case ' ':
					e.preventDefault();
					endKeyboardMode();
					clearTimeout(saveTimer);
					saveTimer = null;
					save(previousOrder);
					announce(i18n.keyboard_saved);
					break;

				case 'Escape':
					e.preventDefault();
					cancelKeyboardMode();
					$row.trigger('focus');
					announce(i18n.keyboard_cancelled);
					break;
			}
		});
	});
})(jQuery);
