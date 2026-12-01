/** Add and remove rows on the settings screen. */
(function () {
	'use strict';

	var table = document.getElementById('nswa-agents');
	var add = document.getElementById('nswa-add');
	if (!table || !add) {
		return;
	}

	var body = table.querySelector('tbody');
	if (!body) {
		return;
	}

	/**
	 * Row indexes only have to be unique within the submitted form — PHP
	 * reindexes on save — so a counter that starts past the last existing row
	 * is enough, and avoids renumbering anything the user is mid-way through
	 * typing into.
	 */
	var next = body.rows.length;

	function blankRow() {
		var last = body.rows[body.rows.length - 1];
		if (!last) {
			return null;
		}

		var row = last.cloneNode(true);
		var i = next++;

		var fields = row.querySelectorAll('input[name]');
		for (var f = 0; f < fields.length; f++) {
			var field = fields[f];
			field.name = field.name.replace(/\[agents\]\[\d+\]/, '[agents][' + i + ']');

			if (field.type === 'checkbox') {
				field.checked = true;
			} else if (field.type === 'number') {
				field.value = '1';
			} else {
				field.value = '';
			}
		}

		// The "Sends to" and "Clicks" cells belong to the row that was copied.
		var cells = row.cells;
		if (cells.length >= 6) {
			cells[4].innerHTML = '<span class="description">&mdash;</span>';
			cells[5].innerHTML = '<span class="description">&mdash;</span>';
		}

		return row;
	}

	add.addEventListener('click', function () {
		var row = blankRow();
		if (!row) {
			return;
		}
		body.appendChild(row);
		var first = row.querySelector('input[type="text"]');
		if (first) {
			first.focus();
		}
	});

	// Removing is only taking the row off the form; nothing is deleted until
	// Save is pressed, so there is no confirmation to sit through.
	body.addEventListener('click', function (e) {
		var button = e.target;
		if (!button || !button.classList || !button.classList.contains('nswa-remove')) {
			return;
		}
		e.preventDefault();

		var row = button.closest ? button.closest('tr') : null;
		if (!row) {
			return;
		}

		if (body.rows.length > 1) {
			row.parentNode.removeChild(row);
			return;
		}

		// Never leave the table with no rows at all — there would be nothing to
		// clone from, and no way to add the first number back.
		var fields = row.querySelectorAll('input[name]');
		for (var f = 0; f < fields.length; f++) {
			if (fields[f].type !== 'checkbox' && fields[f].type !== 'number') {
				fields[f].value = '';
			}
		}
	});
})();
