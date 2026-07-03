(function () {
	'use strict';

	var data = window.wcbsdAdmin || {};
	var activeInput = null;
	var currentPath = '';
	var modal = null;
	var list = null;
	var status = null;
	var pathLabel = null;
	var upButton = null;

	function post(action, values) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', data.nonce || '');
		Object.keys(values || {}).forEach(function (key) {
			body.append(key, values[key]);
		});

		return fetch(data.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		}).then(function (response) {
			return response.json().catch(function () {
				throw new Error((data.i18n && data.i18n.networkError) || 'Network error.');
			});
		}).then(function (response) {
			if (!response || !response.success) {
				throw new Error(response && response.data && response.data.message ? response.data.message : 'Request failed.');
			}
			return response.data;
		});
	}

	function setResult(element, message, error) {
		if (!element) {
			return;
		}
		element.textContent = message || '';
		element.classList.toggle('is-error', Boolean(error));
		element.classList.toggle('is-success', Boolean(message) && !error);
	}

	function initSettingsTests() {
		var storageButton = document.getElementById('wcbsd-test-storage');
		var storageResult = document.getElementById('wcbsd-storage-test-result');
		var signedButton = document.getElementById('wcbsd-test-signed-url');
		var signedResult = document.getElementById('wcbsd-signed-test-result');
		var pathInput = document.getElementById('wcbsd-test-path');

		if (storageButton) {
			storageButton.addEventListener('click', function () {
				storageButton.disabled = true;
				setResult(storageResult, (data.i18n && data.i18n.loading) || 'Loading…', false);
				post('wcbsd_test_storage', {}).then(function (response) {
					setResult(storageResult, response.message, false);
				}).catch(function (error) {
					setResult(storageResult, error.message, true);
				}).finally(function () {
					storageButton.disabled = false;
				});
			});
		}

		if (signedButton && pathInput) {
			signedButton.addEventListener('click', function () {
				signedButton.disabled = true;
				setResult(signedResult, (data.i18n && data.i18n.loading) || 'Loading…', false);
				post('wcbsd_test_signed_url', { path: pathInput.value }).then(function (response) {
					signedResult.textContent = '';
					var prefix = document.createTextNode(((data.i18n && data.i18n.signedUrlReady) || 'Signed URL:') + ' ');
					var link = document.createElement('a');
					link.href = response.url;
					link.target = '_blank';
					link.rel = 'noopener noreferrer';
					link.textContent = response.url;
					signedResult.appendChild(prefix);
					signedResult.appendChild(link);
					signedResult.classList.remove('is-error');
					signedResult.classList.add('is-success');
				}).catch(function (error) {
					setResult(signedResult, error.message, true);
				}).finally(function () {
					signedButton.disabled = false;
				});
			});
		}
	}

	function initPicker() {
		modal = document.getElementById('wcbsd-storage-modal');
		if (!modal) {
			return;
		}

		list = document.getElementById('wcbsd-browser-list');
		status = document.getElementById('wcbsd-browser-status');
		pathLabel = document.getElementById('wcbsd-current-path');
		upButton = document.getElementById('wcbsd-folder-up');

		injectButtons();
		var productData = document.getElementById('woocommerce-product-data');
		if (productData && window.MutationObserver) {
			new MutationObserver(injectButtons).observe(productData, { childList: true, subtree: true });
		}

		modal.querySelector('.wcbsd-modal-close').addEventListener('click', closeModal);
		modal.addEventListener('click', function (event) {
			if (event.target === modal) {
				closeModal();
			}
		});
		upButton.addEventListener('click', function () {
			var parts = currentPath.split('/').filter(Boolean);
			parts.pop();
			loadFolder(parts.join('/'));
		});
		document.addEventListener('keydown', function (event) {
			if ('Escape' === event.key && !modal.hidden) {
				closeModal();
			}
		});
	}

	function injectButtons() {
		var inputs = document.querySelectorAll('.downloadable_files td.file_url input[type="text"], .downloadable_files input[name*="_wc_file_urls"], .downloadable_files input[name*="_wc_variation_file_urls"]');
		inputs.forEach(function (input) {
			if (input.dataset.wcbsdPickerAttached) {
				return;
			}
			input.dataset.wcbsdPickerAttached = '1';
			var button = document.createElement('button');
			button.type = 'button';
			button.className = 'button wcbsd-open-picker';
			button.textContent = (data.i18n && data.i18n.browse) || 'Browse Bunny Storage';
			button.addEventListener('click', function () {
				activeInput = input;
				openModal();
			});
			input.insertAdjacentElement('afterend', button);
		});
	}

	function openModal() {
		currentPath = '';
		modal.hidden = false;
		document.body.classList.add('wcbsd-modal-open');
		loadFolder('');
		modal.querySelector('.wcbsd-modal-close').focus();
	}

	function closeModal() {
		modal.hidden = true;
		document.body.classList.remove('wcbsd-modal-open');
		if (activeInput) {
			activeInput.focus();
		}
	}

	function loadFolder(path) {
		currentPath = path || '';
		pathLabel.textContent = '/' + currentPath;
		upButton.disabled = !currentPath;
		setResult(status, (data.i18n && data.i18n.loading) || 'Loading…', false);
		list.textContent = '';

		post('wcbsd_list_storage', { path: currentPath }).then(function (response) {
			currentPath = response.path || '';
			pathLabel.textContent = '/' + currentPath;
			upButton.disabled = !currentPath;
			setResult(status, '', false);
			renderItems(response.items || []);
		}).catch(function (error) {
			setResult(status, error.message, true);
		});
	}

	function renderItems(items) {
		list.textContent = '';
		if (!items.length) {
			setResult(status, (data.i18n && data.i18n.emptyFolder) || 'Empty folder.', false);
			return;
		}

		var table = document.createElement('table');
		table.className = 'widefat striped';
		var body = document.createElement('tbody');
		items.forEach(function (item) {
			var row = document.createElement('tr');
			var nameCell = document.createElement('td');
			var metaCell = document.createElement('td');
			var button = document.createElement('button');
			button.type = 'button';
			button.className = 'button-link wcbsd-browser-item';
			button.textContent = (item.is_directory ? '📁 ' : '📄 ') + item.name;
			button.addEventListener('click', function () {
				if (item.is_directory) {
					loadFolder(item.path);
					return;
				}
				if (activeInput) {
					activeInput.value = 'bunny://' + item.path;
					activeInput.dispatchEvent(new Event('change', { bubbles: true }));
				}
				closeModal();
			});
			nameCell.appendChild(button);
			metaCell.className = 'wcbsd-browser-meta';
			metaCell.textContent = item.is_directory ? '' : formatBytes(item.size) + (item.last_modified ? ' · ' + item.last_modified : '');
			row.appendChild(nameCell);
			row.appendChild(metaCell);
			body.appendChild(row);
		});
		table.appendChild(body);
		list.appendChild(table);
	}

	function formatBytes(bytes) {
		bytes = Number(bytes) || 0;
		if (bytes < 1024) {
			return bytes + ' B';
		}
		if (bytes < 1024 * 1024) {
			return (bytes / 1024).toFixed(1) + ' KB';
		}
		if (bytes < 1024 * 1024 * 1024) {
			return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
		}
		return (bytes / (1024 * 1024 * 1024)).toFixed(1) + ' GB';
	}

	initSettingsTests();
	if (data.productScreen) {
		initPicker();
	}
})();
