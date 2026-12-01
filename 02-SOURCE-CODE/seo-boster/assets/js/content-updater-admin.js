/* SEO Boster: Existing Pages Content & Image Updater admin JS. */
(function ($) {
	'use strict';

	var cfg = window.seobCU || {};
	var t = cfg.i18n || {};

	/* ---------- Row Selection & Counters ---------- */
	function updateSelectedCount() {
		var n = $('.seob-cu-cb:checked').length;
		$('#seob-cu-selected-count').text(n + ' selected');
	}

	$('#seob-cu-check-all').on('change', function () {
		var checked = this.checked;
		$('#seob-cu-table tbody tr:visible .seob-cu-cb').prop('checked', checked);
		updateSelectedCount();
	});

	$('#seob-cu-sel-all').on('click', function () {
		$('#seob-cu-table tbody tr:visible .seob-cu-cb').prop('checked', true);
		$('#seob-cu-check-all').prop('checked', true);
		updateSelectedCount();
	});

	$('#seob-cu-sel-none').on('click', function () {
		$('.seob-cu-cb, #seob-cu-check-all').prop('checked', false);
		updateSelectedCount();
	});

	$('#seob-cu-sel-dups').on('click', function () {
		$('.seob-cu-cb, #seob-cu-check-all').prop('checked', false);
		$('#seob-cu-table tbody tr:visible').each(function () {
			if ((parseInt($(this).data('sim'), 10) || 0) >= 35) {
				$(this).find('.seob-cu-cb').prop('checked', true);
			}
		});
		updateSelectedCount();
	});

	$('#seob-cu-sel-imgs').on('click', function () {
		$('.seob-cu-cb, #seob-cu-check-all').prop('checked', false);
		$('#seob-cu-table tbody tr:visible').each(function () {
			if (parseInt($(this).data('img-issue'), 10) === 1) {
				$(this).find('.seob-cu-cb').prop('checked', true);
			}
		});
		updateSelectedCount();
	});

	$('#seob-cu-sel-thin').on('click', function () {
		$('.seob-cu-cb, #seob-cu-check-all').prop('checked', false);
		$('#seob-cu-table tbody tr:visible').each(function () {
			if ((parseInt($(this).data('words'), 10) || 0) < 450) {
				$(this).find('.seob-cu-cb').prop('checked', true);
			}
		});
		updateSelectedCount();
	});

	$(document).on('change', '.seob-cu-cb', updateSelectedCount);
	updateSelectedCount();

	/* ---------- Mode Toggles ---------- */
	function toggleModes() {
		var cMode = $('#seob-cu-content-mode').val();
		var iMode = $('#seob-cu-image-mode').val();
		$('#seob-cu-prompt-wrap').toggle(cMode !== 'none');
		$('#seob-cu-pool-wrap').toggle(iMode === 'custom_pool');
		$('#seob-cu-image-opts').toggle(iMode !== 'none');
	}
	$('#seob-cu-content-mode, #seob-cu-image-mode').on('change', toggleModes);
	toggleModes();

	/* ---------- Custom Multi-Photo Pool Picker ---------- */
	var poolIds = [];

	function syncPool() {
		$('#seob-cu-pool-ids').val(poolIds.join(','));
		$('#seob-cu-clear-pool').toggle(poolIds.length > 0);
	}

	$('#seob-cu-pick-pool').on('click', function () {
		if (!window.wp || !wp.media) { return; }
		var frame = wp.media({
			title: t.pickTitle || 'Select Photos for Page Pool',
			library: { type: 'image' },
			multiple: true,
			button: { text: t.pickBtn || 'Add Photos to Pool' }
		});
		frame.on('select', function () {
			var sel = frame.state().get('selection').toJSON();
			var preview = $('#seob-cu-pool-preview');
			sel.forEach(function (a) {
				var id = parseInt(a.id, 10);
				if (!id || poolIds.indexOf(id) !== -1) { return; }
				poolIds.push(id);
				var url = (a.sizes && (a.sizes.thumbnail || a.sizes.medium) ? (a.sizes.thumbnail || a.sizes.medium).url : a.url);
				var chip = $('<div class="seob-cu-pool-item" style="position:relative;display:inline-block;"/>').attr('data-id', id);
				chip.append($('<img alt="" style="width:46px;height:46px;object-fit:cover;border-radius:6px;border:1px solid #cbd5e1;"/>').attr('src', url));
				chip.append($('<button type="button" title="Remove" style="position:absolute;top:-5px;right:-5px;width:18px;height:18px;border-radius:50%;border:0;background:#c92a2a;color:#fff;font-size:11px;line-height:16px;cursor:pointer;padding:0;">&times;</button>'));
				preview.append(chip);
			});
			syncPool();
		});
		frame.open();
	});

	$('#seob-cu-pool-preview').on('click', 'button', function () {
		var chip = $(this).closest('.seob-cu-pool-item');
		var id = parseInt(chip.data('id'), 10);
		poolIds = poolIds.filter(function (x) { return x !== id; });
		chip.remove();
		syncPool();
	});

	$('#seob-cu-clear-pool').on('click', function () {
		poolIds = [];
		$('#seob-cu-pool-preview').empty();
		syncPool();
	});

	/* ---------- Main Form Guard ---------- */
	$('#seob-cu-main-form').on('submit', function (e) {
		if (!$('.seob-cu-cb:checked').length) {
			alert(t.needPages || 'Select at least one page.');
			e.preventDefault();
			return;
		}
		var cMode = $('#seob-cu-content-mode').val();
		var iMode = $('#seob-cu-image-mode').val();
		if (cMode === 'none' && iMode === 'none') {
			alert(t.needAction || 'Choose a content or image change option.');
			e.preventDefault();
			return;
		}
		if (iMode === 'custom_pool' && !$('#seob-cu-pool-ids').val()) {
			alert(t.needPool || 'Pick at least one photo for the Custom Image Pool.');
			e.preventDefault();
			return;
		}
	});

	/* ---------- Bulk Find & Replace Dry-Run Preview ---------- */
	$('#seob-cu-fr-preview-btn').on('click', function () {
		var findVal = $('#fr-find').val();
		if (!findVal) {
			alert('Enter text to find first.');
			return;
		}
		var scopes = [];
		$('#seob-cu-fr-form input[name="fr_scopes[]"]:checked').each(function () {
			scopes.push($(this).val());
		});
		var btn = $(this).prop('disabled', true);
		var box = $('#seob-cu-fr-preview-box').show().html('<p>Scanning pages for matches...</p>');

		$.post(cfg.ajax, {
			action: 'seob_cu_fr_preview',
			nonce: cfg.frNonce,
			post_type: $('#fr-pt').val(),
			find: findVal,
			replace: $('#fr-replace').val(),
			scopes: scopes,
			case_sensitive: $('#fr-case').is(':checked') ? 1 : 0
		}).done(function (res) {
			if (!res || !res.success) {
				box.html('<p style="color:#c92a2a;">' + ((res && res.data && res.data.message) ? res.data.message : 'Preview failed.') + '</p>');
				return;
			}
			var matches = res.data.matches || [];
			if (!matches.length) {
				box.html('<p><strong>Scanned ' + (res.data.scanned || 0) + ' pages:</strong> 0 matches found.</p>');
				return;
			}
			var totalHits = 0;
			var html = '<p style="margin-top:0;"><strong>Found matches on ' + matches.length + ' of ' + res.data.scanned + ' pages (Dry Run - nothing modified yet):</strong></p><ul style="margin:0;padding-left:18px;">';
			matches.forEach(function (m) {
				totalHits += m.hits;
				html += '<li><strong>' + $('<div>').text(m.title).html() + '</strong> - ' + m.hits + ' hit(s) in <small>' + $('<div>').text((m.locations || []).join(', ')).html() + '</small></li>';
			});
			html += '</ul><p style="margin-bottom:0;color:#16a34a;font-weight:600;">Total replacements ready: ' + totalHits + '</p>';
			box.html(html);
		}).fail(function () {
			box.html('<p style="color:#c92a2a;">Network error while scanning.</p>');
		}).always(function () {
			btn.prop('disabled', false);
		});
	});

	/* ---------- Batch Progress Runner ---------- */
	var box = $('#seob-cu-progress');
	if (box.length) {
		var job = box.data('job');
		var running = box.data('status') === 'running';
		var errors = 0;
		var stopped = false;

		var paint = function (r) {
			var c = r.counts || {};
			var pct = c.total ? Math.floor((c.finished / c.total) * 100) : 0;
			$('#seob-cu-bar-fill').css('width', pct + '%');
			$('#seob-cu-pct').text(pct + '%');
			$('#seob-cu-done').text(c.finished || 0);
			$('#seob-cu-c-done').text(c.done || 0);
			$('#seob-cu-c-failed').text(c.failed || 0);
			$('#seob-cu-c-rolled').text(c.rolled_back || 0);
		};

		var tick = function () {
			if (stopped) { return; }
			$.post(cfg.ajax, { action: 'seob_cu_step', nonce: cfg.stepNonce, job: job }).done(function (res) {
				errors = 0;
				if (!res || !res.success) {
					$('#seob-cu-state').text('Error');
					return;
				}
				var r = res.data;
				paint(r);
				if (r.status === 'finished' || r.status === 'paused') {
					if (!stopped) {
						stopped = true;
						$('#seob-cu-state').text(r.status === 'finished' ? (t.done || 'Finished!') : (t.paused || 'Paused.'));
						setTimeout(function () { window.location.reload(); }, 1200);
					}
					return;
				}
				if (r.last && r.last.title) {
					$('#seob-cu-state').text(r.last.title + ' - ' + r.last.status);
				} else if (r.status === 'busy') {
					$('#seob-cu-state').text(t.busy || 'Working...');
				}
				setTimeout(tick, r.status === 'busy' ? 4000 : 250);
			}).fail(function () {
				errors++;
				setTimeout(tick, Math.min(25000, 3000 * errors));
			});
		};

		if (running) {
			var workers = Math.max(1, Math.min(4, parseInt(cfg.parallel, 10) || 2));
			for (var w = 0; w < workers; w++) {
				setTimeout(tick, w * 750);
			}
		}
	}
})(jQuery);
