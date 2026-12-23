document.addEventListener('DOMContentLoaded', function() {
	var form = document.querySelector('.bracket-po-form');
	var postTypes = form.querySelectorAll('input[name="bracket_po_settings[post_types][]"]');
	var perTermCells = form.querySelectorAll('[data-post-types]');

	// Ordering posts within a term needs one of its post types turned on
	function updatePerTermCells() {
		var enabled = Array.from(postTypes)
			.filter(function(input) { return input.checked; })
			.map(function(input) { return input.value; });

		perTermCells.forEach(function(cell) {
			var isAvailable = cell.dataset.postTypes.split(',').some(function(postType) {
				return enabled.indexOf(postType) !== -1;
			});
			cell.classList.toggle('is-unavailable', !isAvailable);
		});
	}

	form.addEventListener('change', function() {
		updatePerTermCells();
		form.classList.add('has-changes');
	});

	// The browser can restore changed checkboxes after a reload
	updatePerTermCells();
});
