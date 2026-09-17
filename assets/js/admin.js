/**
 * WooCommerce Quick Order Editor — Admin JavaScript
 *
 * Handles the Quick Edit button, modal lifecycle, AJAX load/save,
 * dynamic country/state selects, custom checkout fields, and in-table
 * order row updates.
 *
 * @package WooQuickOrderEditor
 */

/* global oclxoewData */

(function () {
	'use strict';

	// =========================================================================
	// State
	// =========================================================================

	var isSaving = false;
	var formDirty = false;

	// =========================================================================
	// DOM references
	// =========================================================================

	var overlay, modal, form, loadingEl, noticeEl;
	var orderNumberEl, orderIdInput, statusSelect, orderNoteInput;
	var saveBtn, cancelBtn, closeBtn, copyBillingBtn;

	// =========================================================================
	// Init
	// =========================================================================

	function init() {
		overlay = document.getElementById('oclxoew-modal-overlay');
		modal = overlay ? overlay.querySelector('.oclxoew-modal') : null;
		form = document.getElementById('oclxoew-form');
		loadingEl = document.getElementById('oclxoew-loading');
		noticeEl = document.getElementById('oclxoew-notice');
		orderNumberEl = document.getElementById('oclxoew-order-number');
		orderIdInput = document.getElementById('oclxoew-order-id');
		statusSelect = document.getElementById('oclxoew-status');
		orderNoteInput = document.getElementById('oclxoew-order-note');
		saveBtn = document.getElementById('oclxoew-save-btn');
		cancelBtn = document.getElementById('oclxoew-cancel-btn');
		closeBtn = document.getElementById('oclxoew-modal-close');
		copyBillingBtn = document.getElementById('oclxoew-copy-billing');

		if (!overlay) {
			return;
		}

		populateStatusDropdown();
		populateCountryDropdowns();

		// Event listeners.
		document.addEventListener('click', onQuickEditClick);
		closeBtn.addEventListener('click', handleClose);
		cancelBtn.addEventListener('click', handleClose);

		overlay.addEventListener('click', function (e) {
			if (e.target === overlay) {
				handleClose();
			}
		});

		modal.addEventListener('click', function (e) {
			e.stopPropagation();
		});

		form.addEventListener('submit', handleSave);

		form.addEventListener('input', function () { formDirty = true; });
		form.addEventListener('change', function () { formDirty = true; });

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && overlay.style.display !== 'none') {
				handleClose();
			}
		});

		// Country change → update state field.
		document.getElementById('oclxoew-billing-country').addEventListener('change', function () {
			updateStateField('billing', this.value, '');
		});
		document.getElementById('oclxoew-shipping-country').addEventListener('change', function () {
			updateStateField('shipping', this.value, '');
		});

		// Copy billing → shipping.
		if (copyBillingBtn) {
			copyBillingBtn.addEventListener('click', copyBillingToShipping);
		}
	}

	// =========================================================================
	// Dropdowns
	// =========================================================================

	function populateStatusDropdown() {
		if (!statusSelect) return;
		var statuses = oclxoewData.statuses || {};
		Object.keys(statuses).forEach(function (key) {
			var opt = document.createElement('option');
			opt.value = key.replace(/^wc-/, '');
			opt.textContent = statuses[key];
			statusSelect.appendChild(opt);
		});
	}

	/**
	 * Populate both country <select> elements with all WC countries.
	 */
	function populateCountryDropdowns() {
		var countries = oclxoewData.countries || {};
		var types = ['billing', 'shipping'];

		types.forEach(function (type) {
			var sel = document.getElementById('oclxoew-' + type + '-country');
			if (!sel) return;

			// Empty option.
			var empty = document.createElement('option');
			empty.value = '';
			empty.textContent = oclxoewData.i18n.selectCountry;
			sel.appendChild(empty);

			Object.keys(countries).forEach(function (code) {
				var opt = document.createElement('option');
				opt.value = code;
				opt.textContent = countries[code];
				sel.appendChild(opt);
			});
		});
	}

	/**
	 * Update the state field for a given type based on the selected country.
	 * Shows a <select> if the country has defined states, otherwise a text <input>.
	 *
	 * @param {string} type        'billing' or 'shipping'
	 * @param {string} countryCode ISO country code
	 * @param {string} stateValue  Current state value to pre-select/fill
	 */
	function updateStateField(type, countryCode, stateValue) {
		var wrapper = document.getElementById('oclxoew-' + type + '-state-wrapper');
		if (!wrapper) return;

		var allStates = oclxoewData.states || {};
		var states = countryCode ? (allStates[countryCode] || {}) : {};
		var hasStates = Object.keys(states).length > 0;

		wrapper.innerHTML = '';

		if (hasStates) {
			var sel = document.createElement('select');
			sel.id = 'oclxoew-' + type + '-state';
			sel.name = type + '_state';
			sel.className = 'oclxoew-select';

			var emptyOpt = document.createElement('option');
			emptyOpt.value = '';
			emptyOpt.textContent = oclxoewData.i18n.selectState;
			sel.appendChild(emptyOpt);

			Object.keys(states).forEach(function (code) {
				var opt = document.createElement('option');
				opt.value = code;
				opt.textContent = states[code];
				sel.appendChild(opt);
			});

			wrapper.appendChild(sel);
			setSelectValue(sel, stateValue);
		} else {
			var inp = document.createElement('input');
			inp.type = 'text';
			inp.id = 'oclxoew-' + type + '-state';
			inp.name = type + '_state';
			inp.className = 'oclxoew-input';
			inp.value = stateValue;
			wrapper.appendChild(inp);
		}
	}

	// =========================================================================
	// Custom checkout fields
	// =========================================================================

	/**
	 * Render custom (non-standard) checkout fields into their container divs.
	 *
	 * @param {Object} values key => value pairs from the order meta.
	 */
	function renderCustomFields(values) {
		renderFieldGroup(
			document.getElementById('oclxoew-billing-custom-fields'),
			oclxoewData.billingFields || {},
			values
		);
		renderFieldGroup(
			document.getElementById('oclxoew-shipping-custom-fields'),
			oclxoewData.shippingFields || {},
			values
		);
	}

	/**
	 * Build form elements for a set of custom field definitions.
	 *
	 * @param {HTMLElement} container  Container element to append fields into.
	 * @param {Object}      fieldDefs  Field definitions from oclxoewData.
	 * @param {Object}      values     Value map from the order.
	 */
	function renderFieldGroup(container, fieldDefs, values) {
		if (!container) return;
		container.innerHTML = '';

		var keys = Object.keys(fieldDefs);
		if (!keys.length) return;

		var separator = document.createElement('hr');
		separator.className = 'oclxoew-custom-separator';
		container.appendChild(separator);

		keys.forEach(function (key) {
			var def = fieldDefs[key];
			var value = values && values[key] !== undefined ? values[key] : '';
			var label = def.label || key;
			var type = def.type || 'text';

			var group = document.createElement('div');
			group.className = 'oclxoew-field-group';

			var lbl = document.createElement('label');
			lbl.setAttribute('for', 'oclxoew-cf-' + key);
			lbl.textContent = label;
			if (def.required) {
				var req = document.createElement('span');
				req.className = 'oclxoew-required';
				req.textContent = ' *';
				lbl.appendChild(req);
			}
			group.appendChild(lbl);

			var input;

			if ('select' === type && def.options && Object.keys(def.options).length) {
				input = document.createElement('select');
				input.className = 'oclxoew-select';
				var emptyOpt = document.createElement('option');
				emptyOpt.value = '';
				emptyOpt.textContent = '—';
				input.appendChild(emptyOpt);
				Object.keys(def.options).forEach(function (optVal) {
					var opt = document.createElement('option');
					opt.value = optVal;
					opt.textContent = def.options[optVal];
					input.appendChild(opt);
				});
				setSelectValue(input, value);

			} else if ('textarea' === type) {
				input = document.createElement('textarea');
				input.className = 'oclxoew-textarea';
				input.rows = 3;
				input.value = value;

			} else if ('checkbox' === type) {
				input = document.createElement('input');
				input.type = 'checkbox';
				input.checked = !!value;

			} else {
				input = document.createElement('input');
				input.type = 'text';
				input.className = 'oclxoew-input';
				input.value = value;
			}

			input.id = 'oclxoew-cf-' + key;
			input.name = key;
			input.setAttribute('data-oclxoew-custom', '1');
			group.appendChild(input);
			container.appendChild(group);
		});
	}

	// =========================================================================
	// Quick Edit click
	// =========================================================================

	function onQuickEditClick(e) {
		var btn = e.target.closest('.oclxoew-quick-edit');
		if (!btn) return;

		e.preventDefault();

		var href = btn.getAttribute('href') || '';
		var match = href.match(/#oclxoew-order-(\d+)$/);
		var orderId = match ? parseInt(match[1], 10) : 0;

		if (!orderId) {
			orderId = parseInt(btn.getAttribute('data-order-id') || '0', 10);
		}

		if (!orderId) return;

		openModal(orderId);
	}

	// =========================================================================
	// Modal lifecycle
	// =========================================================================

	function openModal(orderId) {
		resetModal();
		showOverlay();
		showLoading(true);
		loadOrder(orderId);
	}

	function handleClose() {
		if (formDirty && form.style.display !== 'none') {
			// eslint-disable-next-line no-alert
			if (!window.confirm(oclxoewData.i18n.confirmClose)) {
				return;
			}
		}
		closeModal();
	}

	function closeModal() {
		overlay.style.display = 'none';
		document.body.style.overflow = '';
		resetModal();
	}

	function showOverlay() {
		overlay.style.display = 'flex';
		document.body.style.overflow = 'hidden';
	}

	function resetModal() {
		form.style.display = 'none';
		loadingEl.style.display = 'none';
		hideNotice();
		form.reset();

		// Clear and re-populate status select.
		statusSelect.innerHTML = '';
		populateStatusDropdown();

		// Reset country selects (clear and re-populate).
		['billing', 'shipping'].forEach(function (type) {
			var sel = document.getElementById('oclxoew-' + type + '-country');
			if (sel) {
				sel.innerHTML = '';
			}
			var wrapper = document.getElementById('oclxoew-' + type + '-state-wrapper');
			if (wrapper) {
				wrapper.innerHTML = '<input type="text" id="oclxoew-' + type + '-state" name="' + type + '_state" class="oclxoew-input">';
			}
			var customEl = document.getElementById('oclxoew-' + type + '-custom-fields');
			if (customEl) {
				customEl.innerHTML = '';
			}
		});

		populateCountryDropdowns();

		orderNumberEl.textContent = '';
		orderIdInput.value = '';
		setSaveState(false);
		isSaving = false;
		formDirty = false;
	}

	// =========================================================================
	// Notice helpers
	// =========================================================================

	function showLoading(visible) {
		loadingEl.style.display = visible ? 'flex' : 'none';
	}

	function showNotice(message, type) {
		noticeEl.className = 'oclxoew-notice is-' + type;
		noticeEl.textContent = message;
		noticeEl.style.display = 'flex';
		noticeEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
	}

	function hideNotice() {
		noticeEl.style.display = 'none';
		noticeEl.textContent = '';
		noticeEl.className = 'oclxoew-notice';
	}

	function setSaveState(saving) {
		saveBtn.disabled = saving;
		if (saving) {
			saveBtn.innerHTML = '<span class="oclxoew-spinner"></span>' + escHtml(oclxoewData.i18n.saving);
		} else {
			saveBtn.textContent = oclxoewData.i18n.saveChanges;
		}
	}

	// =========================================================================
	// AJAX: Load Order
	// =========================================================================

	function loadOrder(orderId) {
		var data = new FormData();
		data.append('action', 'oclxoew_load_order');
		data.append('nonce', oclxoewData.nonce);
		data.append('order_id', orderId);

		fetch(oclxoewData.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: data,
		})
			.then(function (r) { return r.json(); })
			.then(function (json) {
				showLoading(false);

				if (!json.success) {
					showNotice(
						(json.data && json.data.message) ? json.data.message : oclxoewData.i18n.errorLoad,
						'error'
					);
					return;
				}

				populateForm(json.data);
				form.style.display = 'flex';
				formDirty = false;
			})
			.catch(function () {
				showLoading(false);
				showNotice(oclxoewData.i18n.errorLoad, 'error');
			});
	}

	/**
	 * Populate all form fields from the AJAX response.
	 *
	 * @param {Object} d Order data object.
	 */
	function populateForm(d) {
		orderNumberEl.textContent = '#' + d.id;
		orderIdInput.value = d.id;

		// Status.
		setSelectValue(statusSelect, (d.status || '').replace(/^wc-/, ''));

		// Billing.
		var b = d.billing || {};
		setVal('oclxoew-billing-first-name', b.first_name);
		setVal('oclxoew-billing-last-name', b.last_name);
		setVal('oclxoew-billing-company', b.company);
		setVal('oclxoew-billing-address-1', b.address_1);
		setVal('oclxoew-billing-address-2', b.address_2);
		setVal('oclxoew-billing-city', b.city);
		setVal('oclxoew-billing-postcode', b.postcode);
		setVal('oclxoew-billing-phone', b.phone);
		setVal('oclxoew-billing-email', b.email);
		setCountryAndState('billing', b.country, b.state);

		// Shipping.
		var s = d.shipping || {};
		setVal('oclxoew-shipping-first-name', s.first_name);
		setVal('oclxoew-shipping-last-name', s.last_name);
		setVal('oclxoew-shipping-company', s.company);
		setVal('oclxoew-shipping-address-1', s.address_1);
		setVal('oclxoew-shipping-address-2', s.address_2);
		setVal('oclxoew-shipping-city', s.city);
		setVal('oclxoew-shipping-postcode', s.postcode);
		setCountryAndState('shipping', s.country, s.state);

		// Note.
		setVal('oclxoew-order-note', d.note);

		// Custom fields.
		renderCustomFields(d.custom_fields || {});

		formDirty = false;
	}

	/**
	 * Set a field's value by element ID.
	 *
	 * @param {string} id    Element ID.
	 * @param {string} value Value to set.
	 */
	function setVal(id, value) {
		var el = document.getElementById(id);
		if (el) {
			el.value = value || '';
		}
	}

	/**
	 * Set country select then update the state field.
	 *
	 * @param {string} type    'billing' or 'shipping'
	 * @param {string} country Country code.
	 * @param {string} state   State code or name.
	 */
	function setCountryAndState(type, country, state) {
		var countrySel = document.getElementById('oclxoew-' + type + '-country');
		if (countrySel) {
			setSelectValue(countrySel, country || '');
		}
		updateStateField(type, country || '', state || '');
	}

	// =========================================================================
	// AJAX: Save Order
	// =========================================================================

	function handleSave(e) {
		e.preventDefault();
		if (isSaving) return;

		hideNotice();

		// Client-side email validation.
		var email = getVal('oclxoew-billing-email');
		if (email && !isValidEmail(email)) {
			showNotice('Please enter a valid billing email address.', 'error');
			document.getElementById('oclxoew-billing-email').focus();
			return;
		}

		isSaving = true;
		setSaveState(true);

		var data = new FormData();
		data.append('action', 'oclxoew_update_order');
		data.append('nonce', oclxoewData.nonce);
		data.append('order_id', orderIdInput.value);
		data.append('status', getVal('oclxoew-status'));

		// Billing.
		data.append('billing_first_name', getVal('oclxoew-billing-first-name'));
		data.append('billing_last_name', getVal('oclxoew-billing-last-name'));
		data.append('billing_company', getVal('oclxoew-billing-company'));
		data.append('billing_address_1', getVal('oclxoew-billing-address-1'));
		data.append('billing_address_2', getVal('oclxoew-billing-address-2'));
		data.append('billing_city', getVal('oclxoew-billing-city'));
		data.append('billing_state', getVal('oclxoew-billing-state'));
		data.append('billing_postcode', getVal('oclxoew-billing-postcode'));
		data.append('billing_country', getVal('oclxoew-billing-country'));
		data.append('billing_phone', getVal('oclxoew-billing-phone'));
		data.append('billing_email', getVal('oclxoew-billing-email'));

		// Shipping.
		data.append('shipping_first_name', getVal('oclxoew-shipping-first-name'));
		data.append('shipping_last_name', getVal('oclxoew-shipping-last-name'));
		data.append('shipping_company', getVal('oclxoew-shipping-company'));
		data.append('shipping_address_1', getVal('oclxoew-shipping-address-1'));
		data.append('shipping_address_2', getVal('oclxoew-shipping-address-2'));
		data.append('shipping_city', getVal('oclxoew-shipping-city'));
		data.append('shipping_state', getVal('oclxoew-shipping-state'));
		data.append('shipping_postcode', getVal('oclxoew-shipping-postcode'));
		data.append('shipping_country', getVal('oclxoew-shipping-country'));

		// Note.
		data.append('note', getVal('oclxoew-order-note'));

		// Custom fields.
		document.querySelectorAll('[data-oclxoew-custom="1"]').forEach(function (el) {
			if (el.type === 'checkbox') {
				data.append(el.name, el.checked ? '1' : '0');
			} else {
				data.append(el.name, el.value);
			}
		});

		fetch(oclxoewData.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: data,
		})
			.then(function (r) { return r.json(); })
			.then(function (json) {
				isSaving = false;
				setSaveState(false);

				if (!json.success) {
					showNotice(
						(json.data && json.data.message) ? json.data.message : oclxoewData.i18n.errorSave,
						'error'
					);
					return;
				}

				formDirty = false;
				showNotice(json.data.message || oclxoewData.i18n.successSave, 'success');
				updateOrderRow(json.data);

				setTimeout(function () {
					closeModal();
				}, 1400);
			})
			.catch(function () {
				isSaving = false;
				setSaveState(false);
				showNotice(oclxoewData.i18n.errorSave, 'error');
			});
	}

	// =========================================================================
	// Copy billing → shipping
	// =========================================================================

	function copyBillingToShipping() {
		var map = {
			'oclxoew-billing-first-name': 'oclxoew-shipping-first-name',
			'oclxoew-billing-last-name': 'oclxoew-shipping-last-name',
			'oclxoew-billing-company': 'oclxoew-shipping-company',
			'oclxoew-billing-address-1': 'oclxoew-shipping-address-1',
			'oclxoew-billing-address-2': 'oclxoew-shipping-address-2',
			'oclxoew-billing-city': 'oclxoew-shipping-city',
			'oclxoew-billing-postcode': 'oclxoew-shipping-postcode',
		};

		Object.keys(map).forEach(function (src) {
			var dst = map[src];
			var srcEl = document.getElementById(src);
			var dstEl = document.getElementById(dst);
			if (srcEl && dstEl) {
				dstEl.value = srcEl.value;
			}
		});

		// Copy country and update shipping state.
		var billingCountry = getVal('oclxoew-billing-country');
		var billingState = getVal('oclxoew-billing-state');
		var shippingCountry = document.getElementById('oclxoew-shipping-country');

		if (shippingCountry) {
			setSelectValue(shippingCountry, billingCountry);
			updateStateField('shipping', billingCountry, billingState);
		}

		formDirty = true;
	}

	// =========================================================================
	// In-table row update
	// =========================================================================

	function updateOrderRow(responseData) {
		var orderId = responseData.order_id;
		if (!orderId) return;

		var row = document.querySelector('tr[data-order-id="' + orderId + '"]')
			|| document.getElementById('post-' + orderId)
			|| document.querySelector('tr#order-' + orderId);

		if (!row) return;

		// Update status badge.
		if (responseData.status) {
			var statusMark = row.querySelector(
				'.order-status mark, .order-status span, .column-order_status mark, .column-order_status span, td.order_status mark'
			);
			if (statusMark) {
				statusMark.className = statusMark.className
					.split(' ')
					.filter(function (c) { return ! /^wc-/.test(c); })
					.concat('wc-' + responseData.status)
					.join(' ');
				if (responseData.status_label) {
					statusMark.textContent = responseData.status_label;
				}
			}
		}
	}

	// =========================================================================
	// Utilities
	// =========================================================================

	function getVal(id) {
		var el = document.getElementById(id);
		return el ? el.value : '';
	}

	function setSelectValue(sel, value) {
		for (var i = 0; i < sel.options.length; i++) {
			if (sel.options[i].value === value) {
				sel.selectedIndex = i;
				return;
			}
		}
	}

	function isValidEmail(email) {
		return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
	}

	function escHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	// =========================================================================
	// Boot
	// =========================================================================

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}

})();
