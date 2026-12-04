(function () {
	'use strict';

	function initSetupWizard() {
		var root = document.getElementById('bp-setup-wizard');
		if (!root || typeof window.bookingPackageSetupWizardConfig === 'undefined') {
			return;
		}

		var cfg = window.bookingPackageSetupWizardConfig;
		var i18n = cfg.i18n || {};
		var initialData = cfg.initialData || {};
		var calendarCount = parseInt(initialData.calendarCount, 10) || 0;
		var savedCurrency = (typeof initialData.savedCurrency === 'string')
			? initialData.savedCurrency.toLowerCase()
			: String(initialData.currency || 'usd').toLowerCase();
		var countryMeta = initialData.countryMeta || {};
		var allCurrenciesMap = initialData.currencies || {};
		var allTimezonesList = Array.isArray(initialData.timezones) ? initialData.timezones : [];
		var state = {
			step: 1,
			accountKey: 0,
			calendarType: 'day',
			savedCalendarType: '',
			calendarName: '',
			currency: (initialData.currency ? String(initialData.currency) : 'usd').toUpperCase(),
			selfCheckRan: false
		};

		var errorBox = document.getElementById('bp-wizard-error');

		function showError(msg) {
			if (!errorBox) {
				return;
			}
			errorBox.textContent = msg || i18n.errorGeneric || 'An error occurred.';
			errorBox.style.display = 'block';
			errorBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
		}

		function clearError() {
			if (!errorBox) {
				return;
			}
			errorBox.textContent = '';
			errorBox.style.display = 'none';
		}

		function setLoading(btn, isLoading, loadingText) {
			if (!btn) {
				return;
			}
			if (isLoading) {
				btn.dataset.origText = btn.textContent;
				btn.textContent = loadingText || i18n.saving || 'Saving...';
				btn.disabled = true;
			} else {
				if (btn.dataset.origText) {
					btn.textContent = btn.dataset.origText;
				}
				btn.disabled = false;
			}
		}

		function postAjax(mode, data) {
			var params = new URLSearchParams();
			params.append('action', cfg.action);
			params.append('nonce', cfg.nonce);
			params.append('mode', mode);
			Object.keys(data || {}).forEach(function (key) {
				params.append(key, String(data[key]));
			});

			return fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
				},
				body: params.toString()
			}).then(function (res) {
				if (!res.ok) {
					throw new Error('HTTP ' + res.status);
				}
				return res.json();
			});
		}

		function updateStepIndicatorForType() {
			var isHotel = state.calendarType === 'hotel';
			var indicators = root.querySelectorAll('.bp-step-item');
			var visibleIndex = 0;
			for (var j = 0; j < indicators.length; j++) {
				var iStep = parseInt(indicators[j].getAttribute('data-step'), 10);
				if (iStep === 5) {
					indicators[j].style.display = isHotel ? 'none' : 'flex';
				} else if (iStep === 6) {
					indicators[j].style.display = isHotel ? 'flex' : 'none';
				}
				if (indicators[j].style.display !== 'none') {
					visibleIndex += 1;
					var numEl = indicators[j].querySelector('.bp-step-num');
					if (numEl) {
						numEl.textContent = String(visibleIndex);
					}
				}
			}

			var backPublish = document.getElementById('bp-wiz-back-publish');
			if (backPublish) {
				backPublish.setAttribute('data-prev', isHotel ? '6' : '5');
			}
		}

		function updateCurrencyLabels() {
			var svcPriceLabels = root.querySelectorAll('.bp-svc-price-label');
			for (var i = 0; i < svcPriceLabels.length; i++) {
				svcPriceLabels[i].textContent = (i18n.priceLabel || 'Price') + ' (' + state.currency + ')';
			}
			var guestPriceLabels = root.querySelectorAll('.bp-guest-price-label');
			for (var j = 0; j < guestPriceLabels.length; j++) {
				guestPriceLabels[j].textContent = (i18n.extraChargeLabel || 'Extra Charge / Guest') + ' (' + state.currency + ')';
			}
		}

		function goToStep(stepNum) {
			clearError();
			state.step = stepNum;
			updateStepIndicatorForType();

			var panels = root.querySelectorAll('.bp-wizard-panel');
			for (var i = 0; i < panels.length; i++) {
				var pStep = parseInt(panels[i].getAttribute('data-panel'), 10);
				panels[i].classList.toggle('is-active', pStep === stepNum);
			}

			var indicators = root.querySelectorAll('.bp-step-item');
			for (var j = 0; j < indicators.length; j++) {
				var iStep = parseInt(indicators[j].getAttribute('data-step'), 10);
				indicators[j].classList.toggle('is-active', iStep === stepNum);
				indicators[j].classList.toggle('is-done', iStep < stepNum);
			}

			if (stepNum === 3) {
				var dayBlock = document.getElementById('bp-wiz-schedule-day');
				var hotelBlock = document.getElementById('bp-wiz-schedule-hotel');
				if (dayBlock && hotelBlock) {
					dayBlock.style.display = state.calendarType === 'day' ? 'block' : 'none';
					hotelBlock.style.display = state.calendarType === 'hotel' ? 'block' : 'none';
				}
			}

			if (stepNum === 5) {
				updateCurrencyLabels();
			}

			if (stepNum === 6) {
				var guestHotelNote = document.getElementById('bp-wiz-guests-hotel-note');
				if (guestHotelNote) {
					guestHotelNote.style.display = state.calendarType === 'hotel' ? 'block' : 'none';
				}
				updateCurrencyLabels();
			}

			if (stepNum === 7) {
				var scInput = document.getElementById('bp-wiz-shortcode-input');
				if (scInput && state.accountKey > 0) {
					scInput.value = '[booking_package id=' + state.accountKey + ']';
				}
				if (!state.selfCheckRan) {
					runSelfCheck();
				}
			}
		}

		updateStepIndicatorForType();

		// Type card selection
		var typeCards = root.querySelectorAll('.bp-type-card');
		function syncTypeCards(selectedType) {
			var normalizedType = selectedType === 'hotel' ? 'hotel' : 'day';
			state.calendarType = normalizedType;
			for (var k = 0; k < typeCards.length; k++) {
				var isMatch = typeCards[k].getAttribute('data-type') === normalizedType;
				typeCards[k].classList.toggle('is-selected', isMatch);
				var radio = typeCards[k].querySelector('input[type="radio"]');
				if (radio) {
					radio.checked = isMatch;
				}
			}
			updateStepIndicatorForType();
		}

		for (var c = 0; c < typeCards.length; c++) {
			typeCards[c].addEventListener('click', function () {
				syncTypeCards(this.getAttribute('data-type'));
			});
		}

		// Back buttons
		var prevButtons = root.querySelectorAll('[data-prev]');
		for (var b = 0; b < prevButtons.length; b++) {
			prevButtons[b].addEventListener('click', function () {
				var prevStep = parseInt(this.getAttribute('data-prev'), 10);
				if (prevStep >= 1 && prevStep <= 7) {
					goToStep(prevStep);
				}
			});
		}

		// Skip button
		var skipBtn = document.getElementById('bp-wizard-skip-btn');
		if (skipBtn) {
			skipBtn.addEventListener('click', function () {
				skipBtn.disabled = true;
				postAjax('setupWizardSkip', {}).then(function (res) {
					if (res && res.redirect) {
						window.location.href = res.redirect;
					} else if (cfg.initialData && cfg.initialData.urls && cfg.initialData.urls.dashboard) {
						window.location.href = cfg.initialData.urls.dashboard;
					}
				}).catch(function () {
					skipBtn.disabled = false;
					if (cfg.initialData && cfg.initialData.urls && cfg.initialData.urls.dashboard) {
						window.location.href = cfg.initialData.urls.dashboard;
					}
				});
			});
		}

		// Step 1: Country / Region linkage & Currency change warning
		var countrySel = document.getElementById('bp-wiz-country');
		var timezoneSel = document.getElementById('bp-wiz-timezone');
		var currencySel = document.getElementById('bp-wiz-currency');
		var currencyWarnEl = document.getElementById('bp-wiz-currency-warning');

		function updateCurrencyChangeWarning() {
			if (!currencyWarnEl || !currencySel) {
				return;
			}
			var currentVal = String(currencySel.value || '').toLowerCase();
			if (calendarCount > 0 && savedCurrency !== '' && currentVal !== savedCurrency) {
				currencyWarnEl.textContent = i18n.currencyChangeWarn || 'Currency is a site-wide setting. Changing it will affect how prices are displayed on existing calendars without converting stored amounts.';
				currencyWarnEl.style.display = 'block';
			} else {
				currencyWarnEl.textContent = '';
				currencyWarnEl.style.display = 'none';
			}
		}

		function rebuildSelectWithRecommended(selectEl, recValues, allEntries, recGroupLabel, allGroupLabel, targetValue) {
			if (!selectEl) {
				return;
			}
			var entryMap = {};
			for (var i = 0; i < allEntries.length; i++) {
				entryMap[allEntries[i].value] = allEntries[i].label;
			}

			var cleanRec = [];
			for (var r = 0; r < recValues.length; r++) {
				var val = String(recValues[r]);
				if (Object.prototype.hasOwnProperty.call(entryMap, val) && cleanRec.indexOf(val) === -1) {
					cleanRec.push(val);
				}
			}

			var targetStr = String(targetValue || '');
			var targetInRec = cleanRec.indexOf(targetStr) !== -1;

			selectEl.textContent = '';

			if (cleanRec.length > 0) {
				var recGroup = document.createElement('optgroup');
				recGroup.label = recGroupLabel;
				for (var j = 0; j < cleanRec.length; j++) {
					var recOpt = document.createElement('option');
					recOpt.value = cleanRec[j];
					recOpt.textContent = entryMap[cleanRec[j]];
					if (targetInRec && cleanRec[j] === targetStr) {
						recOpt.selected = true;
					}
					recGroup.appendChild(recOpt);
				}
				selectEl.appendChild(recGroup);
			}

			var allGroup = document.createElement('optgroup');
			allGroup.label = allGroupLabel;
			for (var k = 0; k < allEntries.length; k++) {
				var allOpt = document.createElement('option');
				allOpt.value = allEntries[k].value;
				allOpt.textContent = allEntries[k].label;
				if (!targetInRec && allEntries[k].value === targetStr) {
					allOpt.selected = true;
				}
				allGroup.appendChild(allOpt);
			}
			selectEl.appendChild(allGroup);

			if (targetStr !== '' && Object.prototype.hasOwnProperty.call(entryMap, targetStr)) {
				selectEl.value = targetStr;
			}
		}

		if (currencySel) {
			currencySel.addEventListener('change', function () {
				state.currency = String(currencySel.value || 'usd').toUpperCase();
				updateCurrencyLabels();
				updateCurrencyChangeWarning();
			});
			updateCurrencyChangeWarning();
		}

		if (countrySel) {
			var allCurrencyEntries = Object.keys(allCurrenciesMap).map(function (code) {
				return { value: String(code), label: String(allCurrenciesMap[code]) };
			});
			var allTimezoneEntries = allTimezonesList.map(function (tz) {
				return { value: String(tz), label: String(tz) };
			});

			countrySel.addEventListener('change', function () {
				var cc = String(countrySel.value || '').toUpperCase();
				var meta = countryMeta[cc] || {};

				if (currencySel && allCurrencyEntries.length > 0) {
					var recCurrencies = Array.isArray(meta.currencies) ? meta.currencies : [];
					var filteredRecCur = [];
					for (var i = 0; i < recCurrencies.length; i++) {
						var cCode = String(recCurrencies[i]).toLowerCase();
						if (Object.prototype.hasOwnProperty.call(allCurrenciesMap, cCode) && filteredRecCur.indexOf(cCode) === -1) {
							filteredRecCur.push(cCode);
						}
					}
					var prevCurrency = String(currencySel.value || '').toLowerCase();
					var nextCurrency = (calendarCount === 0 && filteredRecCur.length > 0) ? filteredRecCur[0] : prevCurrency;

					rebuildSelectWithRecommended(
						currencySel,
						filteredRecCur,
						allCurrencyEntries,
						i18n.recommendedForRegion || 'Recommended for your region',
						i18n.allCurrencies || 'All Currencies',
						nextCurrency
					);

					state.currency = String(currencySel.value || 'usd').toUpperCase();
					updateCurrencyLabels();
					updateCurrencyChangeWarning();
				}

				if (timezoneSel && allTimezoneEntries.length > 0) {
					var recTimezones = Array.isArray(meta.timezones) ? meta.timezones : [];
					var prevTimezone = String(timezoneSel.value || '');
					var nextTimezone = (calendarCount === 0 && recTimezones.length > 0) ? recTimezones[0] : prevTimezone;

					rebuildSelectWithRecommended(
						timezoneSel,
						recTimezones,
						allTimezoneEntries,
						i18n.recommended || 'Recommended',
						i18n.allTimezones || 'All Timezones',
						nextTimezone
					);
				}
			});
		}

		// Step 1 -> Step 2
		var next1 = document.getElementById('bp-wiz-next-1');
		if (next1) {
			next1.addEventListener('click', function () {
				clearError();
				setLoading(next1, true, i18n.saving);
				postAjax('setupWizardSaveStep1', {
					country: countrySel ? countrySel.value : '',
					timezone: document.getElementById('bp-wiz-timezone').value,
					currency: document.getElementById('bp-wiz-currency').value,
					dateFormat: document.getElementById('bp-wiz-date-format').value,
					clock: document.getElementById('bp-wiz-clock').value,
					positionTimeDate: document.getElementById('bp-wiz-position-time-date').value,
					positionOfWeek: document.getElementById('bp-wiz-position-of-week').value,
					startOfWeek: document.getElementById('bp-wiz-start-week').value
				}).then(function (res) {
					setLoading(next1, false);
					if (res && res.status === 'success') {
						if (res.currency) {
							savedCurrency = String(res.currency).toLowerCase();
							state.currency = String(res.currency).toUpperCase();
							updateCurrencyLabels();
							updateCurrencyChangeWarning();
						}
						goToStep(2);
					} else {
						showError(res && res.message ? res.message : i18n.errorGeneric);
					}
				}).catch(function () {
					setLoading(next1, false);
					showError(i18n.errorGeneric);
				});
			});
		}

		// Step 2 -> Step 3
		var next2 = document.getElementById('bp-wiz-next-2');
		if (next2) {
			next2.addEventListener('click', function () {
				clearError();
				var nameInput = document.getElementById('bp-wiz-calendar-name');
				var calendarName = nameInput ? nameInput.value.trim() : '';
				if (!calendarName) {
					showError(i18n.errorCalendarName);
					return;
				}
				var checkedType = root.querySelector('input[name="bp_wiz_type"]:checked');
				var selectedType = checkedType ? checkedType.value : 'day';

				setLoading(next2, true, i18n.saving);
				postAjax('setupWizardSaveStep2', {
					type: selectedType,
					calendarName: calendarName,
					accountKey: state.accountKey
				}).then(function (res) {
					setLoading(next2, false);
					if (res && res.status === 'success' && res.accountKey) {
						var prevAccountKey = state.accountKey;
						var prevSavedType = state.savedCalendarType;
						state.accountKey = parseInt(res.accountKey, 10);
						state.calendarType = res.type || selectedType;
						state.savedCalendarType = state.calendarType;
						state.calendarName = res.name || calendarName;
						if (prevAccountKey !== state.accountKey || (prevSavedType !== '' && prevSavedType !== state.calendarType)) {
							if (servicesListEl) {
								servicesListEl.textContent = '';
							}
							if (guestsListEl) {
								guestsListEl.textContent = '';
							}
							savedServiceRows = [];
						}
						var pageTitleInput = document.getElementById('bp-wiz-page-title');
						if (pageTitleInput && state.calendarName) {
							pageTitleInput.value = state.calendarName;
						}
						goToStep(3);
					} else {
						showError(res && res.message ? res.message : i18n.errorGeneric);
					}
				}).catch(function () {
					setLoading(next2, false);
					showError(i18n.errorGeneric);
				});
			});
		}

		// Step 3 -> Step 4
		var next3 = document.getElementById('bp-wiz-next-3');
		if (next3) {
			next3.addEventListener('click', function () {
				clearError();
				var payload = {
					accountKey: state.accountKey,
					scheduleDays: document.getElementById('bp-wiz-schedule-days').value
				};

				if (state.calendarType === 'day') {
					var checkedDays = root.querySelectorAll('input[name="bp_wiz_days[]"]:checked');
					var days = [];
					for (var d = 0; d < checkedDays.length; d++) {
						days.push(checkedDays[d].value);
					}
					if (days.length === 0) {
						showError(i18n.errorBusinessDays);
						return;
					}
					var startVal = document.getElementById('bp-wiz-start-time').value;
					var endVal = document.getElementById('bp-wiz-end-time').value;
					if (endVal <= startVal) {
						showError(i18n.errorBusinessHours);
						return;
					}
					payload.businessDays = days.join(',');
					payload.startTime = startVal;
					payload.endTime = endVal;
					payload.interval = document.getElementById('bp-wiz-interval').value;
					payload.capacity = document.getElementById('bp-wiz-capacity').value;
				} else {
					payload.rooms = document.getElementById('bp-wiz-rooms').value;
					payload.basePrice = document.getElementById('bp-wiz-hotel-price').value;
					payload.maxAdults = document.getElementById('bp-wiz-max-adults').value;
					payload.maxChildren = document.getElementById('bp-wiz-max-children').value;
				}

				setLoading(next3, true, i18n.generating);
				postAjax('setupWizardSaveStep3', payload).then(function (res) {
					setLoading(next3, false);
					if (res && res.status === 'success') {
						goToStep(4);
					} else {
						showError(res && res.message ? res.message : i18n.errorGeneric);
					}
				}).catch(function () {
					setLoading(next3, false);
					showError(i18n.errorGeneric);
				});
			});
		}

		// Step 4 -> Step 5 (Services for day) or Step 6 (Guests for hotel)
		var next4 = document.getElementById('bp-wiz-next-4');
		if (next4) {
			next4.addEventListener('click', function () {
				clearError();
				var approveRadio = root.querySelector('input[name="bp_wiz_approve"]:checked');
				setLoading(next4, true, i18n.saving);
				postAjax('setupWizardSaveStep4', {
					accountKey: state.accountKey,
					automaticApprove: approveRadio ? approveRadio.value : '0',
					enablePhone: document.getElementById('bp-wiz-field-phone').checked ? 1 : 0,
					enableAddress: document.getElementById('bp-wiz-field-address').checked ? 1 : 0,
					enableNotes: document.getElementById('bp-wiz-field-notes').checked ? 1 : 0,
					enableTerms: document.getElementById('bp-wiz-field-terms').checked ? 1 : 0
				}).then(function (res) {
					setLoading(next4, false);
					if (res && res.status === 'success') {
						goToStep(state.calendarType === 'hotel' ? 6 : 5);
					} else {
						showError(res && res.message ? res.message : i18n.errorGeneric);
					}
				}).catch(function () {
					setLoading(next4, false);
					showError(i18n.errorGeneric);
				});
			});
		}

		// Step 5: Services (Optional - day type only)
		var servicesListEl = document.getElementById('bp-wiz-services-list');
		var savedServiceRows = [];
		var addServiceBtn = document.getElementById('bp-wiz-add-service-btn');

		function getDefaultServiceDuration() {
			var intervalEl = document.getElementById('bp-wiz-interval');
			if (intervalEl && intervalEl.value !== '') {
				return intervalEl.value;
			}
			return '60';
		}

		function createServiceRow(initialValues) {
			var init = (initialValues && typeof initialValues === 'object') ? initialValues : null;
			var row = document.createElement('div');
			row.className = 'bp-dynamic-row bp-service-row';

			var nameWrap = document.createElement('div');
			nameWrap.className = 'bp-dynamic-field bp-dynamic-field-grow';
			var nameLabel = document.createElement('label');
			nameLabel.textContent = i18n.serviceNameLabel || 'Service Name';
			var nameInput = document.createElement('input');
			nameInput.type = 'text';
			nameInput.className = 'bp-svc-name';
			nameInput.value = (init && typeof init.name === 'string') ? init.name : '';
			nameInput.placeholder = i18n.serviceNamePh || 'e.g. Standard Course';
			nameWrap.appendChild(nameLabel);
			nameWrap.appendChild(nameInput);

			var priceWrap = document.createElement('div');
			priceWrap.className = 'bp-dynamic-field bp-dynamic-field-sm';
			var priceLabel = document.createElement('label');
			priceLabel.className = 'bp-svc-price-label';
			priceLabel.textContent = (i18n.priceLabel || 'Price') + ' (' + state.currency + ')';
			var priceInput = document.createElement('input');
			priceInput.type = 'number';
			priceInput.className = 'bp-svc-price';
			priceInput.min = '0';
			priceInput.step = 'any';
			priceInput.value = (init && init.price !== undefined && init.price !== null) ? String(init.price) : '';
			priceInput.placeholder = '0';
			priceWrap.appendChild(priceLabel);
			priceWrap.appendChild(priceInput);

			var durWrap = document.createElement('div');
			durWrap.className = 'bp-dynamic-field bp-dynamic-field-sm bp-svc-duration-wrap';
			var durLabel = document.createElement('label');
			durLabel.textContent = i18n.durationLabel || 'Duration (min)';
			var durInput = document.createElement('input');
			durInput.type = 'number';
			durInput.className = 'bp-svc-time';
			durInput.min = '0';
			durInput.step = '5';
			durInput.value = (init && init.time !== undefined && init.time !== null && String(init.time) !== '') ? String(init.time) : getDefaultServiceDuration();
			durInput.placeholder = '0';
			durWrap.appendChild(durLabel);
			durWrap.appendChild(durInput);

			var removeBtn = document.createElement('button');
			removeBtn.type = 'button';
			removeBtn.className = 'button button-link-delete bp-dynamic-remove';
			removeBtn.textContent = i18n.removeLabel || 'Remove';
			removeBtn.addEventListener('click', function () {
				row.dataset.removedByUser = '1';
				row.remove();
			});

			row.appendChild(nameWrap);
			row.appendChild(priceWrap);
			row.appendChild(durWrap);
			row.appendChild(removeBtn);
			return row;
		}

		if (addServiceBtn && servicesListEl) {
			addServiceBtn.addEventListener('click', function () {
				servicesListEl.appendChild(createServiceRow());
			});
		}

		function submitStep5Services(btn, isSkip) {
			clearError();
			var services = [];
			var submittedRows = [];
			if (!isSkip && servicesListEl) {
				var rows = servicesListEl.querySelectorAll('.bp-service-row');
				for (var i = 0; i < rows.length; i++) {
					var nameEl = rows[i].querySelector('.bp-svc-name');
					var priceEl = rows[i].querySelector('.bp-svc-price');
					var timeEl = rows[i].querySelector('.bp-svc-time');
					var svcName = nameEl ? nameEl.value.trim() : '';
					if (!svcName) {
						continue;
					}
					var rawPrice = priceEl ? priceEl.value.trim() : '';
					if (rawPrice !== '' && (isNaN(Number(rawPrice)) || Number(rawPrice) < 0)) {
						showError(i18n.errorInvalidPrice || 'Price must be a valid non-negative number.');
						return;
					}
					var rawTime = timeEl ? timeEl.value.trim() : '';
					if (rawTime !== '') {
						var numTime = Number(rawTime);
						if (isNaN(numTime) || numTime < 0 || Math.floor(numTime) !== numTime) {
							showError(i18n.errorInvalidDuration || 'Duration must be a non-negative integer.');
							return;
						}
					}
					submittedRows.push(rows[i]);
					services.push({
						name: svcName,
						price: rawPrice === '' ? '0' : rawPrice,
						time: rawTime === '' ? '0' : rawTime
					});
				}
			}

			setLoading(btn, true, i18n.saving);
			postAjax('setupWizardSaveStep5Services', {
				accountKey: state.accountKey,
				skip: isSkip ? 1 : 0,
				confirmEmpty: (!isSkip && services.length === 0 && savedServiceRows.length > 0 && savedServiceRows.every(function (row) {
					return row.dataset.removedByUser === '1';
				})) ? 1 : 0,
				services: JSON.stringify(services)
			}).then(function (res) {
				setLoading(btn, false);
				if (res && res.status === 'success') {
					if (!isSkip && !res.preserved) {
						savedServiceRows = submittedRows;
					}
					goToStep(7);
				} else {
					showError(res && res.message ? res.message : i18n.errorGeneric);
				}
			}).catch(function () {
				setLoading(btn, false);
				showError(i18n.errorGeneric);
			});
		}

		var skip5 = document.getElementById('bp-wiz-skip-5');
		if (skip5) {
			skip5.addEventListener('click', function () {
				submitStep5Services(skip5, true);
			});
		}

		var next5 = document.getElementById('bp-wiz-next-5');
		if (next5) {
			next5.addEventListener('click', function () {
				submitStep5Services(next5, false);
			});
		}

		// Step 6: Guests (Optional - hotel type only)
		var guestsListEl = document.getElementById('bp-wiz-guests-list');
		var addGuestBtn = document.getElementById('bp-wiz-add-guest-btn');

		function createGuestRow(initialValues) {
			var init = (initialValues && typeof initialValues === 'object') ? initialValues : null;
			var row = document.createElement('div');
			row.className = 'bp-dynamic-row bp-guest-row';

			var nameWrap = document.createElement('div');
			nameWrap.className = 'bp-dynamic-field bp-dynamic-field-grow';
			var nameLabel = document.createElement('label');
			nameLabel.textContent = i18n.guestNameLabel || 'Guest Name';
			var nameInput = document.createElement('input');
			nameInput.type = 'text';
			nameInput.className = 'bp-guest-name';
			nameInput.value = (init && typeof init.name === 'string') ? init.name : '';
			nameInput.placeholder = i18n.guestNamePh || 'e.g. Adult, Child';
			nameWrap.appendChild(nameLabel);
			nameWrap.appendChild(nameInput);

			var targetWrap = document.createElement('div');
			targetWrap.className = 'bp-dynamic-field bp-dynamic-field-sm';
			var targetLabel = document.createElement('label');
			targetLabel.textContent = i18n.guestTypeLabel || 'Type';
			var targetSel = document.createElement('select');
			targetSel.className = 'bp-guest-target';
			var optAdult = document.createElement('option');
			optAdult.value = 'adult';
			optAdult.textContent = i18n.guestTargetAdult || 'Adult';
			var optChild = document.createElement('option');
			optChild.value = 'children';
			optChild.textContent = i18n.guestTargetChild || 'Child';
			targetSel.appendChild(optAdult);
			targetSel.appendChild(optChild);
			if (init && (init.target === 'children' || init.target === 'child')) {
				targetSel.value = 'children';
			} else {
				targetSel.value = 'adult';
			}
			targetWrap.appendChild(targetLabel);
			targetWrap.appendChild(targetSel);

			var maxWrap = document.createElement('div');
			maxWrap.className = 'bp-dynamic-field bp-dynamic-field-xs';
			var maxLabel = document.createElement('label');
			maxLabel.textContent = i18n.maxGuestsLabel || 'Max Guests';
			var maxInput = document.createElement('input');
			maxInput.type = 'number';
			maxInput.className = 'bp-guest-max';
			maxInput.min = '1';
			maxInput.max = '20';
			maxInput.value = (init && init.maxGuests !== undefined && init.maxGuests !== null && String(init.maxGuests) !== '') ? String(init.maxGuests) : '2';
			maxWrap.appendChild(maxLabel);
			maxWrap.appendChild(maxInput);

			var priceWrap = document.createElement('div');
			priceWrap.className = 'bp-dynamic-field bp-dynamic-field-md';
			var priceLabel = document.createElement('label');
			priceLabel.className = 'bp-guest-price-label';
			priceLabel.textContent = (i18n.extraChargeLabel || 'Extra Charge / Guest') + ' (' + state.currency + ')';
			var priceInput = document.createElement('input');
			priceInput.type = 'number';
			priceInput.className = 'bp-guest-price';
			priceInput.min = '0';
			priceInput.step = 'any';
			priceInput.value = (init && init.price !== undefined && init.price !== null) ? String(init.price) : '';
			priceInput.placeholder = '0';
			priceWrap.appendChild(priceLabel);
			priceWrap.appendChild(priceInput);

			var reqWrap = document.createElement('div');
			reqWrap.className = 'bp-dynamic-field bp-dynamic-field-check';
			var reqTitle = document.createElement('label');
			reqTitle.textContent = i18n.requiredLabel || 'Required';
			var reqLabel = document.createElement('label');
			reqLabel.className = 'bp-dynamic-check';
			var reqCheck = document.createElement('input');
			reqCheck.type = 'checkbox';
			reqCheck.className = 'bp-guest-required';
			reqCheck.checked = !!(init && (init.required === true || init.required === 1 || init.required === '1'));
			reqLabel.appendChild(reqCheck);
			reqWrap.appendChild(reqTitle);
			reqWrap.appendChild(reqLabel);

			var removeBtn = document.createElement('button');
			removeBtn.type = 'button';
			removeBtn.className = 'button button-link-delete bp-dynamic-remove';
			removeBtn.textContent = i18n.removeLabel || 'Remove';
			removeBtn.addEventListener('click', function () {
				row.remove();
			});

			row.appendChild(nameWrap);
			row.appendChild(targetWrap);
			row.appendChild(maxWrap);
			row.appendChild(priceWrap);
			row.appendChild(reqWrap);
			row.appendChild(removeBtn);
			return row;
		}

		if (addGuestBtn && guestsListEl) {
			addGuestBtn.addEventListener('click', function () {
				guestsListEl.appendChild(createGuestRow());
			});
		}

		function submitStep6Guests(btn, isSkip) {
			clearError();
			var guests = [];
			if (!isSkip && guestsListEl) {
				var rows = guestsListEl.querySelectorAll('.bp-guest-row');
				for (var i = 0; i < rows.length; i++) {
					var nameEl = rows[i].querySelector('.bp-guest-name');
					var targetEl = rows[i].querySelector('.bp-guest-target');
					var maxEl = rows[i].querySelector('.bp-guest-max');
					var priceEl = rows[i].querySelector('.bp-guest-price');
					var reqEl = rows[i].querySelector('.bp-guest-required');
					var gName = nameEl ? nameEl.value.trim() : '';
					if (!gName) {
						continue;
					}
					var rawMax = maxEl ? parseInt(maxEl.value, 10) : 2;
					if (isNaN(rawMax) || rawMax < 1 || rawMax > 20) {
						showError(i18n.errorInvalidMaxGuests || 'Max Guests must be between 1 and 20.');
						return;
					}
					var rawPrice = priceEl ? priceEl.value.trim() : '';
					if (rawPrice !== '' && (isNaN(Number(rawPrice)) || Number(rawPrice) < 0)) {
						showError(i18n.errorInvalidPrice || 'Price must be a valid non-negative number.');
						return;
					}
					guests.push({
						name: gName,
						target: targetEl ? targetEl.value : 'adult',
						maxGuests: String(rawMax),
						price: rawPrice === '' ? '0' : rawPrice,
						required: (reqEl && reqEl.checked) ? 1 : 0
					});
				}
			}

			setLoading(btn, true, i18n.saving);
			postAjax('setupWizardSaveStep6Guests', {
				accountKey: state.accountKey,
				skip: isSkip ? 1 : 0,
				guests: JSON.stringify(guests)
			}).then(function (res) {
				setLoading(btn, false);
				if (res && res.status === 'success') {
					goToStep(7);
				} else {
					showError(res && res.message ? res.message : i18n.errorGeneric);
				}
			}).catch(function () {
				setLoading(btn, false);
				showError(i18n.errorGeneric);
			});
		}

		var skip6 = document.getElementById('bp-wiz-skip-6');
		if (skip6) {
			skip6.addEventListener('click', function () {
				submitStep6Guests(skip6, true);
			});
		}

		var next6 = document.getElementById('bp-wiz-next-6');
		if (next6) {
			next6.addEventListener('click', function () {
				submitStep6Guests(next6, false);
			});
		}

		// Step 5: Create Page
		function renderPageResult(res) {
			var resultBox = document.getElementById('bp-wiz-page-result');
			if (!resultBox || !res) {
				return;
			}
			resultBox.textContent = '';
			var msg = document.createElement('strong');
			msg.textContent = res.pageStatus === 'publish' ? i18n.pageCreatedPublish : i18n.pageCreatedDraft;
			resultBox.appendChild(msg);

			var linksWrap = document.createElement('div');
			linksWrap.className = 'bp-page-result-links';
			if (res.previewUrl) {
				var previewLink = document.createElement('a');
				previewLink.href = res.previewUrl;
				previewLink.target = '_blank';
				previewLink.rel = 'noopener noreferrer';
				previewLink.className = 'button button-secondary';
				previewLink.textContent = res.pageStatus === 'publish' ? i18n.viewPage : i18n.previewPage;
				linksWrap.appendChild(previewLink);
			}
			if (res.editUrl) {
				var editLink = document.createElement('a');
				editLink.href = res.editUrl;
				editLink.target = '_blank';
				editLink.rel = 'noopener noreferrer';
				editLink.className = 'button button-link';
				editLink.textContent = i18n.editPage;
				linksWrap.appendChild(editLink);
			}
			resultBox.appendChild(linksWrap);
			resultBox.style.display = 'block';
		}

		var createPageBtn = document.getElementById('bp-wiz-create-page-btn');
		if (createPageBtn) {
			createPageBtn.addEventListener('click', function () {
				clearError();
				setLoading(createPageBtn, true, i18n.creatingPage);
				postAjax('setupWizardCreatePage', {
					accountKey: state.accountKey,
					pageTitle: document.getElementById('bp-wiz-page-title').value,
					pageStatus: document.getElementById('bp-wiz-page-status').value
				}).then(function (res) {
					setLoading(createPageBtn, false);
					if (res && res.status === 'success') {
						renderPageResult(res);
					} else {
						showError(res && res.message ? res.message : i18n.errorGeneric);
					}
				}).catch(function () {
					setLoading(createPageBtn, false);
					showError(i18n.errorGeneric);
				});
			});
		}

		// Step 5: Copy Shortcode
		var copyBtn = document.getElementById('bp-wiz-copy-shortcode');
		if (copyBtn) {
			copyBtn.addEventListener('click', function () {
				var scInput = document.getElementById('bp-wiz-shortcode-input');
				if (!scInput) {
					return;
				}
				var text = scInput.value;
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(text).then(function () {
						copyBtn.textContent = i18n.copied || 'Copied!';
						setTimeout(function () {
							copyBtn.textContent = i18n.copyShortcode || 'Copy Shortcode';
						}, 2000);
					});
				} else {
					scInput.select();
					document.execCommand('copy');
					copyBtn.textContent = i18n.copied || 'Copied!';
					setTimeout(function () {
						copyBtn.textContent = i18n.copyShortcode || 'Copy Shortcode';
					}, 2000);
				}
			});
		}

		// Step 5: Self-Check
		function appendCheckItem(listEl, statusClass, statusLabel, message) {
			var li = document.createElement('li');
			li.className = 'bp-selfcheck-item is-' + statusClass;
			var badge = document.createElement('span');
			badge.className = 'bp-selfcheck-badge';
			badge.textContent = statusLabel;
			var text = document.createElement('span');
			text.textContent = message;
			li.appendChild(badge);
			li.appendChild(text);
			listEl.appendChild(li);
		}

		function evaluateRestSelfCheck(status, jsonBody) {
			var code = (jsonBody && typeof jsonBody === 'object' && typeof jsonBody.code === 'string') ? jsonBody.code : '';
			if (code === 'rest_no_route') {
				return 'warn';
			}
			if ((status >= 200 && status <= 299) || status === 400 || status === 401 || status === 403) {
				return 'ok';
			}
			return 'warn';
		}

		function runSelfCheck() {
			state.selfCheckRan = true;
			var listEl = document.getElementById('bp-wiz-selfcheck-list');
			if (!listEl) {
				return;
			}
			listEl.textContent = '';

			postAjax('setupWizardSelfCheck', {}).then(function (res) {
				appendCheckItem(listEl, 'ok', i18n.checkOk, i18n.ajaxOk);

				if (res && Array.isArray(res.cachePlugins) && res.cachePlugins.length > 0) {
					appendCheckItem(
						listEl,
						'warn',
						i18n.checkWarning,
						i18n.cacheDetected + ' ' + res.cachePlugins.join(', ') + '. ' + i18n.cacheAdvice
					);
				} else {
					appendCheckItem(listEl, 'ok', i18n.checkOk, i18n.noCacheDetected);
				}

				if (res && res.restUrl) {
					fetch(res.restUrl, {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
						body: 'mode=ping'
					}).then(function (restRes) {
						var status = restRes.status;
						return restRes.text().then(function (bodyText) {
							var jsonBody = null;
							if (bodyText) {
								try {
									jsonBody = JSON.parse(bodyText);
								} catch (e) {
									jsonBody = null;
								}
							}
							var verdict = evaluateRestSelfCheck(status, jsonBody);
							if (verdict === 'ok') {
								appendCheckItem(listEl, 'ok', i18n.checkOk, i18n.restOk);
							} else {
								appendCheckItem(listEl, 'warn', i18n.checkWarning, i18n.restWarn);
							}
						});
					}).catch(function () {
						appendCheckItem(listEl, 'warn', i18n.checkWarning, i18n.restWarn);
					});
				}
			}).catch(function () {
				appendCheckItem(listEl, 'fail', i18n.checkFail, i18n.ajaxFail);
			});
		}

		// Step 7: Complete wizard & clear draft before navigating away
		function bindCompleteLink(linkEl) {
			if (!linkEl) {
				return;
			}
			linkEl.addEventListener('click', function (event) {
				if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
					return;
				}
				var targetUrl = linkEl.getAttribute('href');
				if (!targetUrl) {
					return;
				}
				event.preventDefault();
				if (linkEl.dataset.completing === '1') {
					return;
				}
				linkEl.dataset.completing = '1';
				postAjax('setupWizardComplete', {}).then(function () {
					window.location.href = targetUrl;
				}).catch(function () {
					window.location.href = targetUrl;
				});
			});
		}

		bindCompleteLink(document.getElementById('bp-wiz-finish-btn'));
		var nextStepLinks = root.querySelectorAll('.bp-nextstep-card');
		for (var ns = 0; ns < nextStepLinks.length; ns++) {
			bindCompleteLink(nextStepLinks[ns]);
		}

		// Restore in-progress wizard draft on reload
		if (initialData.draft && parseInt(initialData.draft.accountKey, 10) > 0) {
			var draft = initialData.draft;
			state.accountKey = parseInt(draft.accountKey, 10);
			state.calendarType = draft.calendarType === 'hotel' ? 'hotel' : 'day';
			state.savedCalendarType = state.calendarType;
			state.calendarName = typeof draft.calendarName === 'string' ? draft.calendarName : '';

			syncTypeCards(state.calendarType);

			var draftNameInput = document.getElementById('bp-wiz-calendar-name');
			if (draftNameInput && state.calendarName !== '') {
				draftNameInput.value = state.calendarName;
			}

			var draftPageTitleInput = document.getElementById('bp-wiz-page-title');
			if (draftPageTitleInput) {
				if (typeof draft.pageTitle === 'string' && draft.pageTitle !== '') {
					draftPageTitleInput.value = draft.pageTitle;
				} else if (state.calendarName !== '') {
					draftPageTitleInput.value = state.calendarName;
				}
			}

			var draftPageStatusSel = document.getElementById('bp-wiz-page-status');
			if (draftPageStatusSel && (draft.pageStatus === 'publish' || draft.pageStatus === 'draft')) {
				draftPageStatusSel.value = draft.pageStatus;
			}

			var draftPageId = parseInt(draft.createdPageId, 10) || 0;
			if (draftPageId > 0 && (draft.previewUrl || draft.editUrl)) {
				renderPageResult({
					postId: draftPageId,
					pageStatus: draft.pageStatus || 'draft',
					previewUrl: draft.previewUrl || '',
					editUrl: draft.editUrl || ''
				});
			}

			if (servicesListEl) {
				servicesListEl.textContent = '';
			}
			if (guestsListEl) {
				guestsListEl.textContent = '';
			}
			if (state.calendarType === 'day' && servicesListEl && Array.isArray(draft.services)) {
				draft.services.forEach(function (service) {
					var row = createServiceRow(service);
					servicesListEl.appendChild(row);
					savedServiceRows.push(row);
				});
			} else if (state.calendarType === 'hotel' && guestsListEl && Array.isArray(draft.guests)) {
				draft.guests.forEach(function (guest) {
					guestsListEl.appendChild(createGuestRow(guest));
				});
			}

			var resumeStep = parseInt(draft.currentStep, 10) || 3;
			if (resumeStep < 2 || resumeStep > 7) {
				resumeStep = 3;
			}
			if (state.calendarType === 'hotel' && resumeStep === 5) {
				resumeStep = 6;
			} else if (state.calendarType === 'day' && resumeStep === 6) {
				resumeStep = 5;
			}
			goToStep(resumeStep);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initSetupWizard);
	} else {
		initSetupWizard();
	}
})();
