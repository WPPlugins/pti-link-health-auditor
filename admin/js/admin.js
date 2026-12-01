/**
 * PTI Link Health Auditor - Admin JavaScript
 *
 * Handles AJAX URL discovery, HTTP link verification, batch continuation,
 * client-side filtering, status filtering, and pagination.
 *
 * @package PTI_Link_Health_Auditor
 */

(function ($) {
	'use strict';

	var adminData = window.ptiwebtech2025LhaAdminData || { ajaxUrl: '', nonce: '', i18n: {} };

	// State
	var state = {
		activeTab: 'references',
		references: [],
		uniqueUrls: [],
		filteredReferences: [],
		filteredUnique: [],
		verificationResults: {}, // Map of comparison_key => verification result object
		refPage: 1,
		uniquePage: 1,
		pageSize: 20,
		isLoading: false,
		isVerifying: false,
		nextPage: null,
		hasMore: false,
		totalPosts: 0,
		processedPosts: 0,
		isBgScanning: false,
		isBgPaused: false
	};

	// DOM Elements
	var $btnDiscover,
		$btnVerify,
		$btnNextBatch,
		$batchIndicator,
		$batchMessage,
		$statusMessage,
		$resultsArea,
		$statPosts,
		$statReferences,
		$statUnique,
		$statUnnormalized,
		$statWorking,
		$statBroken,
		$statRedirect,
		$statWarning,
		$statUnchecked,
		$tabReferencesCount,
		$tabUniqueCount,
		$refTbody,
		$uniqueTbody,
		$searchInput,
		$typeFilter,
		$statusFilter,
		$tableInfo,
		$paginationInfo,
		$btnPrev,
		$btnNext,
		$pageNum,
		$batchSelect,
		$verifyBatchSelect,
		$verifyProgressArea,
		$verifyProgressFill,
		$verifyCurrent,
		$verifyTotal,
		$verifyPercent,
		$progressStatusText,
		$globalStatusPill,
		$globalStatusText,
		// Modal Elements
		$repairModal,
		$repairModalTitle,
		$modalNotice,
		$modalTargetDesc,
		$modalOldUrlDisplay,
		$modalRedirectWrap,
		$modalRedirectTargetUrl,
		$btnUseRedirectTarget,
		$repairForm,
		$repairPostId,
		$repairOldUrl,
		$repairScope,
		$repairPostIds,
		$repairNewUrl,
		$modalUnlinkBtn,
		$modalCancelBtn,
		$modalSubmitBtn,
		$modalCloseBtn,
		// Background / Settings Elements
		$btnBgScan,
		$btnSettings,
		$btnClearDb,
		$settingsModal,
		$settingsModalClose,
		$settingsCancelBtn,
		$btnSaveSettings,
		$bgControlsBar,
		$bgStatusLabel,
		$btnPauseScan,
		$btnResumeScan,
		$btnCancelScan,
		$lastScanDisplay,
		$scheduleDisplay,
		$settingFrequency,
		$settingDiscoveryBatch,
		$settingVerifyBatch,
		$settingTimeout,
		$settingAutoVerify;

	/**
	 * Safe HTML escaping helper.
	 */
	function escapeHtml(text) {
		if (text === null || text === undefined) {
			return '';
		}
		return String(text)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	/**
	 * Sanitize URL for safe use in href attributes (allows http, https, or relative paths starting with /).
	 */
	function sanitizeUrl(url) {
		if (!url || typeof url !== 'string') {
			return '';
		}
		var trimmed = $.trim(url);
		if (/^https?:\/\//i.test(trimmed) || trimmed.indexOf('/') === 0) {
			return trimmed;
		}
		return '';
	}

	/**
	 * Initialize event bindings and load initial state.
	 */
	function init() {
		$btnDiscover        = $('#lha-btn-discover');
		$btnVerify          = $('#lha-btn-verify');
		$btnNextBatch       = $('#lha-btn-next-batch');
		$batchIndicator     = $('#lha-batch-indicator');
		$batchMessage       = $('#lha-batch-message');
		$statusMessage      = $('#lha-status-message');
		$resultsArea        = $('#lha-results-area');
		$statPosts          = $('#lha-stat-posts');
		$statReferences     = $('#lha-stat-references');
		$statUnique         = $('#lha-stat-unique');
		$statUnnormalized   = $('#lha-stat-unnormalized');
		$statWorking        = $('#lha-stat-working');
		$statBroken         = $('#lha-stat-broken');
		$statRedirect       = $('#lha-stat-redirect');
		$statWarning        = $('#lha-stat-warning');
		$statUnchecked      = $('#lha-stat-unchecked');
		$tabReferencesCount = $('#lha-tab-references-count');
		$tabUniqueCount     = $('#lha-tab-unique-count');
		$refTbody           = $('#lha-references-tbody');
		$uniqueTbody        = $('#lha-unique-tbody');
		$searchInput        = $('#lha-filter-search-input');
		$typeFilter         = $('#lha-type-filter');
		$statusFilter       = $('#lha-status-filter');
		$tableInfo          = $('#lha-table-info');
		$paginationInfo     = $('#lha-pagination-info');
		$btnPrev            = $('#lha-page-prev');
		$btnNext            = $('#lha-page-next');
		$pageNum            = $('#lha-current-page-num');
		$batchSelect        = $('#lha_batch_size');
		$verifyBatchSelect  = $('#lha_verify_batch_size');
		$verifyProgressArea = $('#lha-verify-progress-area');
		$verifyProgressFill = $('#lha-progress-fill');
		$verifyCurrent      = $('#lha-verify-current');
		$verifyTotal        = $('#lha-verify-total');
		$verifyPercent      = $('#lha-verify-percent');
		$progressStatusText = $('#lha-progress-status-text');
		$globalStatusPill   = $('#lha-global-status-pill');
		$globalStatusText   = $('#lha-global-status-text');

		// Modal DOM Elements
		$repairModal            = $('#lha-repair-modal');
		$repairModalTitle       = $('#lha-repair-modal-title');
		$modalNotice            = $('#lha-modal-notice');
		$modalTargetDesc        = $('#lha-modal-target-desc');
		$modalOldUrlDisplay     = $('#lha-modal-old-url-display');
		$modalRedirectWrap      = $('#lha-modal-redirect-suggestion-wrap');
		$modalRedirectTargetUrl = $('#lha-modal-redirect-target-url');
		$btnUseRedirectTarget   = $('#lha-btn-use-redirect-target');
		$repairForm             = $('#lha-repair-form');
		$repairPostId           = $('#lha-repair-post-id');
		$repairOldUrl           = $('#lha-repair-old-url');
		$repairScope            = $('#lha-repair-scope');
		$repairPostIds          = $('#lha-repair-post-ids');
		$repairNewUrl           = $('#lha-repair-new-url');
		$modalUnlinkBtn         = $('#lha-modal-unlink-btn');
		$modalCancelBtn         = $('#lha-modal-cancel-btn');
		$modalSubmitBtn         = $('#lha-modal-submit-btn');
		$modalCloseBtn          = $('#lha-modal-close-btn');

		// Background / Settings DOM Elements
		$btnBgScan             = $('#lha-btn-bg-scan');
		$btnSettings           = $('#lha-btn-settings');
		$btnClearDb            = $('#lha-btn-clear-db');
		$settingsModal         = $('#lha-settings-modal');
		$settingsModalClose    = $('#lha-settings-modal-close-btn');
		$settingsCancelBtn     = $('#lha-settings-cancel-btn');
		$btnSaveSettings       = $('#lha-btn-save-settings');
		$bgControlsBar         = $('#lha-bg-scan-controls-bar');
		$bgStatusLabel         = $('#lha-bg-status-label');
		$btnPauseScan          = $('#lha-btn-pause-scan');
		$btnResumeScan         = $('#lha-btn-resume-scan');
		$btnCancelScan         = $('#lha-btn-cancel-scan');
		$lastScanDisplay       = $('#lha-last-scan-display');
		$scheduleDisplay       = $('#lha-schedule-display');
		$settingFrequency      = $('#lha_setting_frequency');
		$settingDiscoveryBatch = $('#lha_setting_discovery_batch');
		$settingVerifyBatch    = $('#lha_setting_verify_batch');
		$settingTimeout        = $('#lha_setting_timeout');
		$settingAutoVerify     = $('#lha_setting_auto_verify');

		// Discover button click
		$btnDiscover.on('click', function (e) {
			e.preventDefault();
			triggerDiscovery(1, false);
		});

		// Discover next batch click
		$btnNextBatch.on('click', function (e) {
			e.preventDefault();
			if (state.nextPage) {
				triggerDiscovery(state.nextPage, true);
			}
		});

		// Background Scan buttons
		$btnBgScan.on('click', function (e) {
			e.preventDefault();
			startBackgroundScan();
		});

		$btnPauseScan.on('click', function (e) {
			e.preventDefault();
			pauseBackgroundScan();
		});

		$btnResumeScan.on('click', function (e) {
			e.preventDefault();
			resumeBackgroundScan();
		});

		$btnCancelScan.on('click', function (e) {
			e.preventDefault();
			cancelBackgroundScan();
		});

		// Settings Modal
		$btnSettings.on('click', function (e) {
			e.preventDefault();
			$settingsModal.fadeIn(150);
		});

		$settingsModalClose.add($settingsCancelBtn).on('click', function (e) {
			e.preventDefault();
			$settingsModal.fadeOut(150);
		});

		$settingsModal.on('click', function (e) {
			if ($(e.target).is($settingsModal)) {
				$settingsModal.fadeOut(150);
			}
		});

		$btnSaveSettings.on('click', function (e) {
			e.preventDefault();
			saveScannerSettings();
		});

		// Clear Database
		$btnClearDb.on('click', function (e) {
			e.preventDefault();
			confirmAndClearDatabase();
		});

		// Verify URLs button click
		$btnVerify.on('click', function (e) {
			e.preventDefault();
			triggerBatchVerification();
		});

		// Single link check button click
		$(document).on('click', '.lha-btn-check-single', function (e) {
			e.preventDefault();
			var $btn = $(this);
			var targetUrl = $btn.data('url');
			var comparisonKey = $btn.data('key');
			if (targetUrl) {
				verifySingleLink(targetUrl, comparisonKey, $btn);
			}
		});

		// Single Link Repair button click
		$(document).on('click', '.lha-btn-repair', function (e) {
			e.preventDefault();
			var $btn = $(this);
			openRepairModal('single', {
				postId: $btn.data('post-id'),
				postTitle: $btn.data('post-title'),
				oldUrl: $btn.data('old-url'),
				compKey: $btn.data('comp-key')
			});
		});

		// Bulk URL Repair All click
		$(document).on('click', '.lha-btn-repair-all', function (e) {
			e.preventDefault();
			var $btn = $(this);
			openRepairModal('bulk', {
				oldUrl: $btn.data('old-url'),
				compKey: $btn.data('old-url'),
				postIds: $btn.data('post-ids'),
				postCount: $btn.data('post-count')
			});
		});

		// Quick 1-Click Redirect button click
		$(document).on('click', '.lha-btn-quick-redirect', function (e) {
			e.preventDefault();
			var $btn = $(this);
			var isBulk = ($btn.data('scope') === 'bulk');
			executeQuickRedirect({
				isBulk: isBulk,
				postId: $btn.data('post-id'),
				oldUrl: $btn.data('old-url'),
				targetUrl: $btn.data('target-url'),
				compKey: $btn.data('comp-key'),
				postIds: $btn.data('post-ids')
			}, $btn);
		});

		// Single Unlink button click
		$(document).on('click', '.lha-btn-unlink', function (e) {
			e.preventDefault();
			var $btn = $(this);
			confirmAndUnlink($btn.data('post-id'), $btn.data('url'), $btn.data('comp-key'));
		});

		// Bulk Unlink All click
		$(document).on('click', '.lha-btn-unlink-all', function (e) {
			e.preventDefault();
			var $btn = $(this);
			confirmAndBulkUnlink($btn.data('old-url'), $btn.data('post-ids'));
		});

		// Modal UI Event Listeners
		$modalCloseBtn.on('click', closeRepairModal);
		$modalCancelBtn.on('click', closeRepairModal);
		$repairModal.on('click', function (e) {
			if ($(e.target).is($repairModal)) {
				closeRepairModal();
			}
		});

		$btnUseRedirectTarget.on('click', function () {
			var target = $modalRedirectTargetUrl.text();
			if (target) {
				$repairNewUrl.val(target).focus();
			}
		});

		$repairForm.on('submit', function (e) {
			e.preventDefault();
			submitRepairForm();
		});

		$modalSubmitBtn.on('click', function (e) {
			e.preventDefault();
			submitRepairForm();
		});

		$modalUnlinkBtn.on('click', function (e) {
			e.preventDefault();
			var scope = $repairScope.val();
			if (scope === 'single') {
				var postId = $repairPostId.val();
				var oldUrl = $repairOldUrl.val();
				var compKey = $modalOldUrlDisplay.text();
				confirmAndUnlink(postId, oldUrl, compKey, true);
			} else {
				var bulkOldUrl = $repairOldUrl.val();
				var postIds = $repairPostIds.val();
				confirmAndBulkUnlink(bulkOldUrl, postIds, true);
			}
		});

		// Status metric cards click-to-filter
		$('.lha-metric-card-status').on('click', function () {
			var filterVal = $(this).data('filter-status');
			$statusFilter.val(filterVal);
			applyFilters();
		});

		// Tab switching
		$('.lha-tab-btn').on('click', function () {
			var targetTab = $(this).data('tab');
			switchTab(targetTab);
		});

		// Search and filters
		$searchInput.on('input', debounce(function () {
			applyFilters();
		}, 200));

		$typeFilter.on('change', function () {
			applyFilters();
		});

		$statusFilter.on('change', function () {
			applyFilters();
		});

		// Pagination Prev / Next
		$btnPrev.on('click', function () {
			if (state.activeTab === 'references' && state.refPage > 1) {
				state.refPage--;
				renderReferencesTable();
			} else if (state.activeTab === 'unique' && state.uniquePage > 1) {
				state.uniquePage--;
				renderUniqueTable();
			}
		});

		$btnNext.on('click', function () {
			if (state.activeTab === 'references') {
				var maxPages = Math.ceil(state.filteredReferences.length / state.pageSize) || 1;
				if (state.refPage < maxPages) {
					state.refPage++;
					renderReferencesTable();
				}
			} else if (state.activeTab === 'unique') {
				var maxUniquePages = Math.ceil(state.filteredUnique.length / state.pageSize) || 1;
				if (state.uniquePage < maxUniquePages) {
					state.uniquePage++;
					renderUniqueTable();
				}
			}
		});

		// Check if preloaded results exist (from persisted DB or non-AJAX fallback)
		if (window.ptiwebtech2025LhaInitialResults) {
			processDiscoveryResponse(window.ptiwebtech2025LhaInitialResults, false);
		}

		// Ensure WordPress notices stay upside above the plugin header
		ensureNoticesUpside();
		setTimeout(ensureNoticesUpside, 100);
		setTimeout(ensureNoticesUpside, 500);
	}

	/**
	 * Keep all WordPress notices and messages upside (above the plugin layout)
	 * so they never break the header layout.
	 */
	function ensureNoticesUpside() {
		var $notices = $('.lha-header').find('div.updated, div.error, div.notice, .elementor-message');
		if ($notices.length) {
			var $headerEnd = $('.wp-header-end');
			if ($headerEnd.length) {
				$notices.insertAfter($headerEnd);
			} else {
				$('.lha-header').before($notices);
			}
		}
	}

	/**
	 * Trigger AJAX content discovery.
	 */
	function triggerDiscovery(pageNumber, isContinuation) {
		if (state.isLoading || state.isVerifying) {
			return;
		}

		state.isLoading = true;
		setButtonLoading($btnDiscover, true, adminData.i18n.discovering);
		showStatus('info', adminData.i18n.discovering);

		var postData = {
			action: 'ptiwebtech2025_lha_discover_urls',
			nonce: adminData.nonce,
			batch_size: parseInt($batchSelect.val(), 10) || 50,
			page: pageNumber || 1
		};

		$.ajax({
			url: adminData.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: postData
		})
		.done(function (response) {
			if (response.success && response.data) {
				processDiscoveryResponse(response.data, isContinuation);
				var completeMsg = (adminData.i18n.discoveryCompleteMsg || 'Discovery complete. Discovered %d URL references.')
					.replace('%d', response.data.references.length);
				showStatus('success', completeMsg);
			} else {
				var msg = (response.data && response.data.message) ? response.data.message : adminData.i18n.errorOccurred;
				showStatus('error', msg);
			}
		})
		.fail(function () {
			showStatus('error', adminData.i18n.errorOccurred);
		})
		.always(function () {
			state.isLoading = false;
			setButtonLoading($btnDiscover, false, adminData.i18n.discoverBtn);
		});
	}

	/**
	 * Process and merge discovery response data.
	 */
	function processDiscoveryResponse(data, isContinuation) {
		$resultsArea.show();

		if (isContinuation) {
			state.references = state.references.concat(data.references || []);
			state.uniqueUrls = mergeUniqueInventories(state.uniqueUrls, data.unique_urls || []);
			state.processedPosts += (data.posts_processed || 0);
		} else {
			state.references = data.references || [];
			state.uniqueUrls = data.unique_urls || [];
			state.processedPosts = (data.posts_processed || 0);
			state.verificationResults = {};
		}

		// Hydrate verification results from database persistence using canonical field names.
		if (state.uniqueUrls && state.uniqueUrls.length > 0) {
			state.uniqueUrls.forEach(function (u) {
				if (u.http_status && u.http_status !== 'unchecked') {
					state.verificationResults[u.comparison_key] = {
						status_group: u.http_status,
						status_code: u.http_code,
						status_text: u.status_message || (u.http_code ? String(u.http_code) : u.http_status),
						redirect_url: u.redirect_url || '',
						redirect_count: u.redirect_hops || 0,
						response_time_ms: u.response_time || 0,
						is_broken: !!u.is_broken,
						is_redirect: !!u.is_redirect
					};
				}
			});
		}

		if (data.summary && data.summary.last_scan_time) {
			$lastScanDisplay.text(data.summary.last_scan_time);
		}

		state.hasMore    = data.pagination ? data.pagination.has_more : false;
		state.nextPage   = data.pagination ? data.pagination.next_page : null;
		state.totalPosts = data.pagination ? data.pagination.total_posts : state.processedPosts;

		// Update metrics
		$statPosts.text(state.processedPosts);
		$statReferences.text(state.references.length);
		$statUnique.text(state.uniqueUrls.length);
		$statUnnormalized.text(data.summary ? data.summary.total_unnormalized_urls : 0);

		$tabReferencesCount.text(state.references.length);
		$tabUniqueCount.text(state.uniqueUrls.length);

		// Enable verify button if we have unique web URLs
		if (state.uniqueUrls.length > 0) {
			$btnVerify.prop('disabled', false);
		} else {
			$btnVerify.prop('disabled', true);
		}

		// Update global verification status pill if all web URLs are verified
		var webUrlsCount = state.uniqueUrls.filter(function (item) { return !!item.is_web_url; }).length;
		var verifiedCount = Object.keys(state.verificationResults).length;
		if (webUrlsCount > 0 && verifiedCount >= webUrlsCount) {
			$globalStatusPill.removeClass('lha-status-unverified').addClass('lha-status-verified');
			$globalStatusPill.attr('title', adminData.i18n.statusVerifiedTitle || 'All discovered URLs have been verified.');
			$globalStatusText.text(adminData.i18n.statusVerified || 'Status: Verified');
		} else {
			$globalStatusPill.removeClass('lha-status-verified').addClass('lha-status-unverified');
			$globalStatusPill.attr('title', adminData.i18n.statusUncheckedTitle || 'Click Verify Discovered URLs to check live HTTP status.');
			$globalStatusText.text(adminData.i18n.statusUncheckedPill || 'Status: Unchecked');
		}

		// Batch indicator
		if (state.hasMore) {
			$batchIndicator.show();
			$batchMessage.text('Processed batch ' + (data.pagination.current_page) + ' of ' + data.pagination.total_pages + ' (' + state.processedPosts + ' of ' + state.totalPosts + ' records). Click to continue discovery.');
		} else {
			$batchIndicator.hide();
		}

		updateVerificationCounters();
		applyFilters();
	}

	/**
	 * Merge unique URL inventories when running continuation batches.
	 */
	function mergeUniqueInventories(currentList, incomingList) {
		var map = {};
		currentList.forEach(function (item) {
			map[item.comparison_key] = item;
		});

		incomingList.forEach(function (inc) {
			if (map[inc.comparison_key]) {
				var existing = map[inc.comparison_key];
				existing.occurrences_count += inc.occurrences_count;
				existing.references = existing.references.concat(inc.references || []);
				inc.source_posts.forEach(function (sp) {
					var found = false;
					for (var i = 0; i < existing.source_posts.length; i++) {
						if (existing.source_posts[i].post_id === sp.post_id) {
							found = true;
							break;
						}
					}
					if (!found) {
						existing.source_posts.push(sp);
					}
				});
				existing.distinct_posts_count = existing.source_posts.length;
			} else {
				map[inc.comparison_key] = inc;
			}
		});

		var merged = [];
		for (var k in map) {
			if (Object.prototype.hasOwnProperty.call(map, k)) {
				merged.push(map[k]);
			}
		}
		return merged;
	}

	/**
	 * Trigger batch HTTP link verification.
	 */
	function triggerBatchVerification() {
		if (state.isVerifying || state.uniqueUrls.length === 0) {
			return;
		}

		// Filter eligible web URLs to verify
		var urlsToVerify = state.uniqueUrls.filter(function (item) {
			return item.is_valid && item.is_web_url && item.normalized_url;
		});

		if (urlsToVerify.length === 0) {
			showStatus('info', adminData.i18n.noValidWebUrls || 'No valid web URLs available for verification.');
			return;
		}

		state.isVerifying = true;
		setButtonLoading($btnVerify, true, adminData.i18n.verifying);
		$btnDiscover.prop('disabled', true);

		$verifyProgressArea.show();
		$progressStatusText.text(adminData.i18n.verifying);

		var batchSize = parseInt($verifyBatchSelect.val(), 10) || 5;
		var totalUrls = urlsToVerify.length;
		var batches = [];

		for (var i = 0; i < totalUrls; i += batchSize) {
			batches.push(urlsToVerify.slice(i, i + batchSize));
		}

		var currentBatchIndex = 0;
		var verifiedCount = 0;

		function processNextVerifyBatch() {
			if (currentBatchIndex >= batches.length) {
				state.isVerifying = false;
				setButtonLoading($btnVerify, false, adminData.i18n.reverifyBtn);
				$btnDiscover.prop('disabled', false);

				$verifyProgressFill.css('width', '100%');
				$verifyCurrent.text(totalUrls);
				$verifyTotal.text(totalUrls);
				$verifyPercent.text('100%');
				$progressStatusText.text(adminData.i18n.verifyComplete);

				$globalStatusPill.removeClass('lha-status-unverified').addClass('lha-status-verified');
				$globalStatusPill.attr('title', adminData.i18n.statusVerifiedTitle || 'All discovered URLs have been verified.');
				$globalStatusText.text(adminData.i18n.statusVerified || 'Status: Verified');

				var brokenCount = getStatusCount('broken');
				var redirectCount = getStatusCount('redirect');
				var workingCount = getStatusCount('working');

				var summaryMsg = (adminData.i18n.verifySummaryMsg || 'Verification complete: %1$d working, %2$d redirects, %3$d broken.')
					.replace('%1$d', workingCount)
					.replace('%2$d', redirectCount)
					.replace('%3$d', brokenCount);
				showStatus('success', summaryMsg);

				setTimeout(function () {
					$verifyProgressArea.fadeOut(600);
				}, 5000);

				applyFilters();
				return;
			}

			var currentBatch = batches[currentBatchIndex];
			var batchPayload = currentBatch.map(function (item) {
				return {
					normalized_url: item.normalized_url,
					comparison_key: item.comparison_key
				};
			});

			$verifyCurrent.text(verifiedCount);
			$verifyTotal.text(totalUrls);
			var percent = Math.round((verifiedCount / totalUrls) * 100);
			$verifyPercent.text(percent + '%');
			$verifyProgressFill.css('width', percent + '%');

			$.ajax({
				url: adminData.ajaxUrl,
				type: 'POST',
				dataType: 'json',
				data: {
					action: 'ptiwebtech2025_lha_verify_urls',
					nonce: adminData.nonce,
					urls: batchPayload
				}
			})
			.done(function (response) {
				if (response.success && response.data && response.data.results) {
					for (var key in response.data.results) {
						if (Object.prototype.hasOwnProperty.call(response.data.results, key)) {
							state.verificationResults[key] = response.data.results[key];
						}
					}
					verifiedCount += currentBatch.length;
					updateVerificationCounters();
					renderCurrentActiveTable();
				}
			})
			.fail(function () {
				verifiedCount += currentBatch.length;
			})
			.always(function () {
				currentBatchIndex++;
				processNextVerifyBatch();
			});
		}

		processNextVerifyBatch();
	}

	/**
	 * Verify a single link on demand.
	 */
	function verifySingleLink(targetUrl, comparisonKey, $button) {
		$button.prop('disabled', true).text(adminData.i18n.checkingLink);

		var $row = $button.closest('tr');
		var $statusCell = $row.find('.lha-col-http-status');
		$statusCell.html('<span class="lha-status-badge lha-status-checking"><span class="lha-spinner" style="display:inline-block;"></span> ' + escapeHtml(adminData.i18n.checkingLink) + '</span>');

		$.ajax({
			url: adminData.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'ptiwebtech2025_lha_verify_single_url',
				nonce: adminData.nonce,
				url: targetUrl
			}
		})
		.done(function (response) {
			if (response.success && response.data && response.data.result) {
				var res = response.data.result;
				var lookupKey = comparisonKey || res.url;
				state.verificationResults[lookupKey] = res;
				updateVerificationCounters();
				$statusCell.html(renderStatusBadgeHtml(res));
			} else {
				$statusCell.html('<span class="lha-status-badge lha-status-broken">Error</span>');
			}
		})
		.fail(function () {
			$statusCell.html('<span class="lha-status-badge lha-status-broken">Failed</span>');
		})
		.always(function () {
			$button.prop('disabled', false).text(adminData.i18n.recheck);
		});
	}

	/**
	 * Calculate verification counters for metric cards.
	 */
	function updateVerificationCounters() {
		var working = 0;
		var broken = 0;
		var redirect = 0;
		var warning = 0;
		var unchecked = 0;

		state.uniqueUrls.forEach(function (item) {
			if (!item.is_web_url) {
				return;
			}

			var key = item.comparison_key;
			if (state.verificationResults[key]) {
				var group = state.verificationResults[key].status_group;
				if (group === 'working') {
					working++;
				} else if (group === 'broken') {
					broken++;
				} else if (group === 'redirect') {
					redirect++;
				} else if (group === 'warning') {
					warning++;
				} else {
					unchecked++;
				}
			} else {
				unchecked++;
			}
		});

		$statWorking.text(working);
		$statBroken.text(broken);
		$statRedirect.text(redirect);
		$statWarning.text(warning);
		$statUnchecked.text(unchecked);
	}

	/**
	 * Get count by status group.
	 */
	function getStatusCount(group) {
		var count = 0;
		for (var k in state.verificationResults) {
			if (Object.prototype.hasOwnProperty.call(state.verificationResults, k) && state.verificationResults[k].status_group === group) {
				count++;
			}
		}
		return count;
	}

	/**
	 * Apply search query, URL type, and HTTP status filter to dataset.
	 */
	function applyFilters() {
		var query        = ($searchInput.val() || '').toLowerCase().trim();
		var type         = ($typeFilter.val() || '').toLowerCase().trim();
		var statusFilter = ($statusFilter.val() || '').toLowerCase().trim();

		// Filter References
		state.filteredReferences = state.references.filter(function (ref) {
			if (type && ref.url_type !== type) {
				return false;
			}

			if (statusFilter) {
				if (!ref.is_web_url) {
					return false;
				}
				var key = ref.comparison_key;
				var vRes = state.verificationResults[key];
				var refStatus = vRes ? vRes.status_group : 'unchecked';

				if (statusFilter === 'unchecked') {
					if (vRes) {
						return false;
					}
				} else if (refStatus !== statusFilter) {
					return false;
				}
			}

			if (query) {
				var inUrl    = (ref.original_url || '').toLowerCase().indexOf(query) !== -1;
				var inTitle  = (ref.source_title || '').toLowerCase().indexOf(query) !== -1;
				var inAnchor = (ref.anchor_text || '').toLowerCase().indexOf(query) !== -1;
				var inKey    = (ref.comparison_key || '').toLowerCase().indexOf(query) !== -1;

				var inStatusText = false;
				if (state.verificationResults[ref.comparison_key]) {
					var st = (state.verificationResults[ref.comparison_key].status_text || '').toLowerCase();
					inStatusText = st.indexOf(query) !== -1;
				}

				return inUrl || inTitle || inAnchor || inKey || inStatusText;
			}
			return true;
		});

		// Filter Unique URLs
		state.filteredUnique = state.uniqueUrls.filter(function (item) {
			if (type && item.url_types && item.url_types.indexOf(type) === -1) {
				return false;
			}

			if (statusFilter) {
				if (!item.is_web_url) {
					return false;
				}
				var key = item.comparison_key;
				var vRes = state.verificationResults[key];
				var itemStatus = vRes ? vRes.status_group : 'unchecked';

				if (statusFilter === 'unchecked') {
					if (vRes) {
						return false;
					}
				} else if (itemStatus !== statusFilter) {
					return false;
				}
			}

			if (query) {
				var inKey = (item.comparison_key || '').toLowerCase().indexOf(query) !== -1;
				var inNormalized = (item.normalized_url || '').toLowerCase().indexOf(query) !== -1;
				var inPosts = false;
				if (item.source_posts) {
					for (var i = 0; i < item.source_posts.length; i++) {
						if ((item.source_posts[i].title || '').toLowerCase().indexOf(query) !== -1) {
							inPosts = true;
							break;
						}
					}
				}

				var inStatus = false;
				if (state.verificationResults[item.comparison_key]) {
					var stVal = (state.verificationResults[item.comparison_key].status_text || '').toLowerCase();
					inStatus = stVal.indexOf(query) !== -1;
				}

				return inKey || inNormalized || inPosts || inStatus;
			}
			return true;
		});

		state.refPage = 1;
		state.uniquePage = 1;

		renderCurrentActiveTable();
	}

	/**
	 * Re-render currently active table.
	 */
	function renderCurrentActiveTable() {
		if (state.activeTab === 'references') {
			renderReferencesTable();
		} else {
			renderUniqueTable();
		}
	}

	/**
	 * Render Status Badge HTML.
	 */
	function renderStatusBadgeHtml(verifyData) {
		if (!verifyData) {
			return '<span class="lha-status-badge lha-status-unchecked"><span class="dashicons dashicons-clock"></span> ' + escapeHtml(adminData.i18n.statusUnchecked || 'Unchecked') + '</span>';
		}

		var group = verifyData.status_group || 'unknown';
		var badgeClass = 'lha-status-unchecked';
		var iconClass = 'dashicons-clock';

		if (group === 'working') {
			badgeClass = 'lha-status-working';
			iconClass = 'dashicons-yes-alt';
		} else if (group === 'broken') {
			badgeClass = 'lha-status-broken';
			iconClass = 'dashicons-dismiss';
		} else if (group === 'redirect') {
			badgeClass = 'lha-status-redirect';
			iconClass = 'dashicons-redo';
		} else if (group === 'warning') {
			badgeClass = 'lha-status-warning';
			iconClass = 'dashicons-warning';
		}

		var latencyHtml = verifyData.response_time_ms ? '<span class="lha-latency-label">' + escapeHtml(verifyData.response_time_ms) + 'ms</span>' : '';
		var statusTextHtml = escapeHtml(verifyData.status_text || verifyData.status_code || 'Unknown');

		var html = '<span class="lha-status-badge ' + badgeClass + '">' +
			'<span class="dashicons ' + iconClass + '" aria-hidden="true"></span> ' +
			statusTextHtml +
			latencyHtml +
		'</span>';

		var safeRedirectUrl = sanitizeUrl(verifyData.redirect_url);
		if (verifyData.is_redirect && safeRedirectUrl) {
			html += '<span class="lha-redirect-target">&rarr; <a href="' + escapeHtml(safeRedirectUrl) + '" target="_blank" rel="noopener noreferrer" title="' + escapeHtml(safeRedirectUrl) + '">' + escapeHtml(safeRedirectUrl) + '</a></span>';
		}

		return html;
	}

	/**
	 * Render References Table with pagination.
	 */
	function renderReferencesTable() {
		var total = state.filteredReferences.length;
		var maxPages = Math.ceil(total / state.pageSize) || 1;
		if (state.refPage > maxPages) {
			state.refPage = maxPages;
		}

		var startIdx = (state.refPage - 1) * state.pageSize;
		var pageItems = state.filteredReferences.slice(startIdx, startIdx + state.pageSize);

		$refTbody.empty();

		if (pageItems.length === 0) {
			var emptyMsg = state.references.length === 0 ? adminData.i18n.noUrlsFound : adminData.i18n.noMatchingFilter;
			$refTbody.append('<tr><td colspan="6" class="lha-empty-row">' + escapeHtml(emptyMsg) + '</td></tr>');
		} else {
			pageItems.forEach(function (item) {
				var uType = item.url_type || item.type || item.element_type || 'anchor';
				var oUrl  = item.original_url || item.raw_url || item.url || '';
				var isWeb = (item.is_web_url !== undefined) ? !!item.is_web_url : (oUrl.indexOf('http://') === 0 || oUrl.indexOf('https://') === 0 || oUrl.indexOf('//') === 0);

				var badgeClass = 'lha-type-other';
				if (uType === 'anchor') {
					badgeClass = 'lha-type-anchor';
				} else if (uType === 'image') {
					badgeClass = 'lha-type-image';
				} else if (uType === 'srcset') {
					badgeClass = 'lha-type-srcset';
				}

				var vRes = state.verificationResults[item.comparison_key] || state.verificationResults[item.normalized_url];
				var statusHtml = '';

				if (item.is_unlinked) {
					statusHtml = '<span class="lha-status-badge lha-status-unlinked"><span class="dashicons dashicons-editor-unlink"></span> ' + escapeHtml(adminData.i18n.unlinkedBadge || 'Unlinked') + '</span>';
				} else if (item.is_repaired) {
					statusHtml = '<span class="lha-status-badge lha-status-repaired"><span class="dashicons dashicons-saved"></span> ' + escapeHtml(adminData.i18n.repairedBadge || 'Repaired') + '</span> ';
					statusHtml += renderStatusBadgeHtml(vRes);
				} else if (!isWeb) {
					var isPlaceholder = (item.status === 'empty' || oUrl === '#' || item.comparison_key === '#');
					var badgeLabel = isPlaceholder ? (adminData.i18n.statusPlaceholder || 'Placeholder (#)') : (adminData.i18n.statusNonWeb || 'Non-Web / Ignored');
					statusHtml = '<span class="lha-status-badge lha-status-warning"><span class="dashicons dashicons-minus"></span> ' + escapeHtml(badgeLabel) + '</span>';
				} else {
					statusHtml = renderStatusBadgeHtml(vRes);
				}

				var actionsHtml = '<div class="lha-action-links">';
				var safeEditUrl = sanitizeUrl(item.edit_url);

				if (item.is_unlinked) {
					if (safeEditUrl) {
						actionsHtml += '<a href="' + escapeHtml(safeEditUrl) + '" class="lha-edit-link" target="_blank" rel="noopener noreferrer" title="Edit source post in WordPress"><span class="dashicons dashicons-edit" aria-hidden="true"></span> ' + escapeHtml(adminData.i18n.editBtn || 'Edit') + '</a>';
					}
				} else {
					// Check / Recheck button
					if (isWeb && item.normalized_url) {
						var checkBtnText = vRes ? (adminData.i18n.recheck || 'Recheck') : (adminData.i18n.checkNow || 'Check');
						actionsHtml += '<button type="button" class="button button-small lha-btn-check-single" data-url="' + escapeHtml(item.normalized_url) + '" data-key="' + escapeHtml(item.comparison_key) + '" title="Verify link status">' + escapeHtml(checkBtnText) + '</button>';
					}

					// Quick 1-Click Redirect button if safe destination detected
					var safeRedirectTarget = vRes ? sanitizeUrl(vRes.redirect_url) : '';
					if (item.source_post_id && vRes && vRes.is_redirect && safeRedirectTarget) {
						actionsHtml += '<button type="button" class="button button-small lha-btn-quick-redirect" data-scope="single" data-post-id="' + escapeHtml(item.source_post_id) + '" data-old-url="' + escapeHtml(oUrl) + '" data-target-url="' + escapeHtml(safeRedirectTarget) + '" data-comp-key="' + escapeHtml(item.comparison_key) + '" title="Instantly update this link to: ' + escapeHtml(safeRedirectTarget) + '"><span class="dashicons dashicons-redo"></span> Apply ' + escapeHtml(vRes.status_code || '301') + '</button>';
					}

					// Repair button
					if (item.source_post_id) {
						actionsHtml += '<button type="button" class="button button-small lha-btn-repair" data-post-id="' + escapeHtml(item.source_post_id) + '" data-post-title="' + escapeHtml(item.source_title || '') + '" data-old-url="' + escapeHtml(oUrl) + '" data-comp-key="' + escapeHtml(item.comparison_key) + '" title="Edit link URL in this post"><span class="dashicons dashicons-admin-links"></span> ' + escapeHtml(adminData.i18n.repairBtn || 'Repair') + '</button>';
					}

					// Unlink button (for anchor links)
					if (uType === 'anchor' && item.source_post_id) {
						actionsHtml += '<button type="button" class="button button-small lha-btn-unlink" data-post-id="' + escapeHtml(item.source_post_id) + '" data-url="' + escapeHtml(oUrl) + '" data-comp-key="' + escapeHtml(item.comparison_key) + '" title="Remove link while keeping text"><span class="dashicons dashicons-editor-unlink"></span> ' + escapeHtml(adminData.i18n.unlinkBtn || 'Unlink') + '</button>';
					}

					// Edit source post link
					if (safeEditUrl) {
						actionsHtml += '<a href="' + escapeHtml(safeEditUrl) + '" class="lha-edit-link" target="_blank" rel="noopener noreferrer" title="Edit source post in WordPress"><span class="dashicons dashicons-edit" aria-hidden="true"></span> ' + escapeHtml(adminData.i18n.editBtn || 'Edit') + '</a>';
					}
				}

				actionsHtml += '</div>';

				var postTitleHtml = escapeHtml(item.source_title || 'Untitled');
				var safePermalink = sanitizeUrl(item.source_permalink);
				if (safePermalink) {
					postTitleHtml = '<a href="' + escapeHtml(safePermalink) + '" target="_blank" rel="noopener noreferrer" class="lha-post-title">' + postTitleHtml + '</a>';
				}
				var postMetaHtml = '<span class="lha-post-meta">ID: ' + escapeHtml(item.source_post_id) + ' &bull; ' + escapeHtml(item.source_post_type) + '</span>';

				var safeDisplayUrl = sanitizeUrl(oUrl);
				var urlCellHtml = safeDisplayUrl
					? '<a href="' + escapeHtml(safeDisplayUrl) + '" target="_blank" rel="noopener noreferrer" class="lha-url-link">' + escapeHtml(oUrl) + '</a>'
					: '<code class="lha-key-code">' + escapeHtml(oUrl) + '</code>';

				var anchorDisplay = item.anchor_text ? escapeHtml(item.anchor_text) : '<span class="description">—</span>';

				var rowHtml = '<tr>' +
					'<td class="lha-col-source">' + postTitleHtml + postMetaHtml + '</td>' +
					'<td class="lha-col-type"><span class="lha-type-badge ' + badgeClass + '">' + escapeHtml(uType) + '</span></td>' +
					'<td class="lha-col-url">' + urlCellHtml + '</td>' +
					'<td class="lha-col-anchor">' + anchorDisplay + '</td>' +
					'<td class="lha-col-http-status">' + statusHtml + '</td>' +
					'<td class="lha-col-actions">' + actionsHtml + '</td>' +
				'</tr>';

				$refTbody.append(rowHtml);
			});
		}

		updatePaginationControls(state.refPage, maxPages, total);
		$refTbody.closest('.lha-table-responsive').scrollLeft(0);
	}

	/**
	 * Render Unique URL Inventory Table with pagination.
	 */
	function renderUniqueTable() {
		var total = state.filteredUnique.length;
		var maxPages = Math.ceil(total / state.pageSize) || 1;
		if (state.uniquePage > maxPages) {
			state.uniquePage = maxPages;
		}

		var startIdx = (state.uniquePage - 1) * state.pageSize;
		var pageItems = state.filteredUnique.slice(startIdx, startIdx + state.pageSize);

		$uniqueTbody.empty();

		if (pageItems.length === 0) {
			var emptyMsg = state.uniqueUrls.length === 0 ? adminData.i18n.noUrlsFound : adminData.i18n.noMatchingFilter;
			$uniqueTbody.append('<tr><td colspan="6" class="lha-empty-row">' + escapeHtml(emptyMsg) + '</td></tr>');
		} else {
			pageItems.forEach(function (item) {
				var uTypes = item.url_types || item.types || [];
				var uUrl   = item.normalized_url || item.url || item.comparison_key || '';
				var isWeb  = (item.is_web_url !== undefined) ? !!item.is_web_url : (uUrl.indexOf('http://') === 0 || uUrl.indexOf('https://') === 0 || uUrl.indexOf('//') === 0);
				var dCount = (item.distinct_posts_count !== undefined) ? item.distinct_posts_count : (item.posts_count || (item.source_posts ? item.source_posts.length : 0));

				var typesHtml = '';
				if (uTypes && uTypes.length) {
					typesHtml = uTypes.map(function (t) {
						var cls = 'lha-type-' + (t === 'anchor' ? 'anchor' : (t === 'image' ? 'image' : 'srcset'));
						return '<span class="lha-type-badge ' + cls + '">' + escapeHtml(t) + '</span>';
					}).join(' ');
				}

				var vRes = state.verificationResults[item.comparison_key] || state.verificationResults[item.normalized_url];
				var statusHtml = '';

				if (item.is_unlinked) {
					statusHtml = '<span class="lha-status-badge lha-status-unlinked"><span class="dashicons dashicons-editor-unlink"></span> ' + escapeHtml(adminData.i18n.unlinkedBadge || 'Unlinked') + '</span>';
				} else if (item.is_repaired) {
					statusHtml = '<span class="lha-status-badge lha-status-repaired"><span class="dashicons dashicons-saved"></span> ' + escapeHtml(adminData.i18n.repairedBadge || 'Repaired') + '</span> ';
					statusHtml += renderStatusBadgeHtml(vRes);
				} else if (!isWeb) {
					var isPlaceholder = (item.comparison_key === '#');
					var badgeLabel = isPlaceholder ? (adminData.i18n.statusPlaceholder || 'Placeholder (#)') : (adminData.i18n.statusNonWeb || 'Non-Web / Ignored');
					statusHtml = '<span class="lha-status-badge lha-status-warning"><span class="dashicons dashicons-minus"></span> ' + escapeHtml(badgeLabel) + '</span>';
				} else {
					statusHtml = renderStatusBadgeHtml(vRes);
				}

				var postIds = (item.source_posts || []).map(function (sp) { return sp.post_id || sp.id; }).filter(Boolean).join(',');

				var bulkActionsHtml = '<div class="lha-action-links" style="margin-bottom: 6px;">';

				if (!item.is_unlinked) {
					if (isWeb && item.normalized_url) {
						var checkBtnText = vRes ? (adminData.i18n.recheck || 'Recheck') : (adminData.i18n.checkNow || 'Check');
						bulkActionsHtml += '<button type="button" class="button button-small lha-btn-check-single" data-url="' + escapeHtml(item.normalized_url) + '" data-key="' + escapeHtml(item.comparison_key) + '" title="Verify link status">' + escapeHtml(checkBtnText) + '</button> ';
					}

					var safeBulkRedirect = vRes ? sanitizeUrl(vRes.redirect_url) : '';
					if (vRes && vRes.is_redirect && safeBulkRedirect) {
						bulkActionsHtml += '<button type="button" class="button button-small lha-btn-quick-redirect" data-scope="bulk" data-post-ids="' + escapeHtml(postIds) + '" data-old-url="' + escapeHtml(item.comparison_key) + '" data-target-url="' + escapeHtml(safeBulkRedirect) + '" data-comp-key="' + escapeHtml(item.comparison_key) + '" title="Apply destination to all posts"><span class="dashicons dashicons-redo"></span> Apply ' + escapeHtml(vRes.status_code || '301') + ' to All</button> ';
					}

					bulkActionsHtml += '<button type="button" class="button button-small lha-btn-repair-all" data-old-url="' + escapeHtml(item.comparison_key) + '" data-post-ids="' + escapeHtml(postIds) + '" data-post-count="' + escapeHtml(dCount) + '" title="Replace this URL across all ' + escapeHtml(dCount) + ' post(s)"><span class="dashicons dashicons-admin-links"></span> ' + escapeHtml(adminData.i18n.repairAll || 'Repair All') + '</button> ';

					if (uTypes && uTypes.indexOf('anchor') !== -1) {
						bulkActionsHtml += '<button type="button" class="button button-small lha-btn-unlink-all" data-old-url="' + escapeHtml(item.comparison_key) + '" data-post-ids="' + escapeHtml(postIds) + '" title="Unlink across all ' + escapeHtml(dCount) + ' post(s)"><span class="dashicons dashicons-editor-unlink"></span> ' + escapeHtml(adminData.i18n.unlinkAll || 'Unlink All') + '</button>';
					}
				}

				bulkActionsHtml += '</div>';

				var sourcesListHtml = '<ul class="lha-sources-list">';
				var displayedPosts = (item.source_posts || []).slice(0, 3);
				displayedPosts.forEach(function (sp) {
					var spId = sp.post_id || sp.id || 0;
					var safeSpEdit = sanitizeUrl(sp.edit_url);
					sourcesListHtml += '<li>';
					if (safeSpEdit) {
						sourcesListHtml += '<a href="' + escapeHtml(safeSpEdit) + '" target="_blank" rel="noopener noreferrer" class="lha-edit-link"><span class="dashicons dashicons-edit"></span> ' + escapeHtml(sp.title || ('Post #' + spId)) + '</a>';
					} else {
						sourcesListHtml += escapeHtml(sp.title || ('Post #' + spId));
					}
					sourcesListHtml += '</li>';
				});
				if ((item.source_posts || []).length > 3) {
					sourcesListHtml += '<li><span class="description">+' + (item.source_posts.length - 3) + ' more post(s)</span></li>';
				}
				sourcesListHtml += '</ul>';

				var keyDisplay = '<code class="lha-key-code">' + escapeHtml(item.comparison_key) + '</code>';

				var rowHtml = '<tr>' +
					'<td class="lha-col-unique-key">' + keyDisplay + '</td>' +
					'<td class="lha-col-types">' + typesHtml + '</td>' +
					'<td class="lha-col-http-status">' + statusHtml + '</td>' +
					'<td class="lha-col-count"><strong>' + escapeHtml(item.occurrences_count) + '</strong></td>' +
					'<td class="lha-col-posts-count">' + escapeHtml(item.distinct_posts_count) + '</td>' +
					'<td class="lha-col-details">' + bulkActionsHtml + sourcesListHtml + '</td>' +
				'</tr>';

				$uniqueTbody.append(rowHtml);
			});
		}

		updatePaginationControls(state.uniquePage, maxPages, total);
		$uniqueTbody.closest('.lha-table-responsive').scrollLeft(0);
	}

	/*
	|--------------------------------------------------------------------------
	| Link Repair & Unlink Action Functions
	|--------------------------------------------------------------------------
	*/

	/**
	 * Open the Link Repair Modal dialog.
	 */
	function openRepairModal(scope, data) {
		$repairScope.val(scope);
		$repairOldUrl.val(data.oldUrl);
		$modalOldUrlDisplay.text(data.oldUrl);
		$modalNotice.hide().empty();

		var vRes = state.verificationResults[data.compKey] || state.verificationResults[data.oldUrl];
		var hasRedirect = (vRes && vRes.is_redirect && vRes.redirect_url);

		if (hasRedirect) {
			$modalRedirectWrap.show();
			$modalRedirectTargetUrl.text(vRes.redirect_url);
			$repairNewUrl.val(vRes.redirect_url);
		} else {
			$modalRedirectWrap.hide();
			$modalRedirectTargetUrl.text('');
			$repairNewUrl.val(data.oldUrl);
		}

		if (scope === 'single') {
			$repairPostId.val(data.postId);
			$repairPostIds.val('');
			var desc = data.postTitle ? (data.postTitle + ' (ID: ' + data.postId + ')') : ('Post #' + data.postId);
			$modalTargetDesc.text(desc);
			$repairModalTitle.text(adminData.i18n.repairModalTitle || 'Repair Link URL');
			$modalUnlinkBtn.show();
		} else {
			$repairPostId.val('');
			$repairPostIds.val(data.postIds || '');
			var countDesc = data.postCount ? ('All ' + data.postCount + ' post(s) containing this URL') : 'All matching posts';
			$modalTargetDesc.text(countDesc);
			$repairModalTitle.text(adminData.i18n.repairAll || 'Bulk Replace URL');
			$modalUnlinkBtn.show();
		}

		$repairModal.fadeIn(150);
		setTimeout(function () {
			$repairNewUrl.focus().select();
		}, 160);
	}

	/**
	 * Close the Link Repair Modal dialog.
	 */
	function closeRepairModal() {
		$repairModal.fadeOut(150);
	}

	/**
	 * Submit the repair modal form.
	 */
	function submitRepairForm() {
		var newUrl = $.trim($repairNewUrl.val());
		if (!newUrl) {
			$modalNotice
				.removeClass('notice-success')
				.addClass('notice-error')
				.text(adminData.i18n.invalidReplacementUrl || 'Please enter a valid replacement URL.')
				.show();
			$repairNewUrl.focus();
			return;
		}

		var scope   = $repairScope.val();
		var oldUrl  = $repairOldUrl.val();
		var postId  = $repairPostId.val();
		var postIds = $repairPostIds.val();

		$modalSubmitBtn.prop('disabled', true);
		$modalSubmitBtn.find('.lha-spinner').show();
		$modalSubmitBtn.find('.lha-submit-text').text(adminData.i18n.saving || 'Saving...');

		var ajaxAction = (scope === 'bulk') ? 'ptiwebtech2025_lha_bulk_repair_url' : 'ptiwebtech2025_lha_repair_link';
		var postData = {
			action: ajaxAction,
			nonce: adminData.nonce,
			old_url: oldUrl,
			new_url: newUrl
		};

		if (scope === 'bulk') {
			if (postIds) {
				postData.post_ids = String(postIds).split(',').map(Number).filter(Boolean);
			}
		} else {
			postData.post_id = postId;
		}

		$.ajax({
			url: adminData.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: postData,
			success: function (response) {
				$modalSubmitBtn.prop('disabled', false);
				$modalSubmitBtn.find('.lha-spinner').hide();
				$modalSubmitBtn.find('.lha-submit-text').text(adminData.i18n.updateLinkBtn || 'Update Link');

				if (response.success) {
					if (scope === 'bulk') {
						applyBulkRepairState(oldUrl, newUrl, response.data.verification);
					} else {
						applySingleRepairState(postId, oldUrl, newUrl, response.data.verification);
					}
					closeRepairModal();
					showStatus('success', response.data.message || (adminData.i18n.repairSuccess || 'Link repaired successfully.'));
				} else {
					var err = (response.data && response.data.message) ? response.data.message : adminData.i18n.errorOccurred;
					$modalNotice.removeClass('notice-success').addClass('notice-error').text(err).show();
				}
			},
			error: function () {
				$modalSubmitBtn.prop('disabled', false);
				$modalSubmitBtn.find('.lha-spinner').hide();
				$modalSubmitBtn.find('.lha-submit-text').text(adminData.i18n.updateLinkBtn || 'Update Link');
				$modalNotice.removeClass('notice-success').addClass('notice-error').text(adminData.i18n.errorOccurred).show();
			}
		});
	}

	/**
	 * Confirm and execute unlinking for a single post link.
	 */
	function confirmAndUnlink(postId, targetUrl, compKey, fromModal) {
		var confirmMsg = adminData.i18n.unlinkConfirm || 'Are you sure you want to unlink this link? The anchor text will remain in the post content.';
		if (!window.confirm(confirmMsg)) {
			return;
		}

		if (fromModal) {
			$modalUnlinkBtn.prop('disabled', true).text(adminData.i18n.saving || 'Unlinking...');
		}

		$.ajax({
			url: adminData.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'ptiwebtech2025_lha_unlink_url',
				nonce: adminData.nonce,
				post_id: postId,
				target_url: targetUrl
			},
			success: function (response) {
				if (fromModal) {
					$modalUnlinkBtn.prop('disabled', false).html('<span class="dashicons dashicons-editor-unlink"></span> ' + escapeHtml(adminData.i18n.unlinkBtn || 'Unlink'));
					closeRepairModal();
				}

				if (response.success) {
					applySingleUnlinkState(postId, targetUrl, compKey);
					showStatus('success', response.data.message || (adminData.i18n.unlinkSuccess || 'Link removed successfully.'));
				} else {
					var err = (response.data && response.data.message) ? response.data.message : adminData.i18n.errorOccurred;
					showStatus('error', err);
				}
			},
			error: function () {
				if (fromModal) {
					$modalUnlinkBtn.prop('disabled', false).html('<span class="dashicons dashicons-editor-unlink"></span> ' + escapeHtml(adminData.i18n.unlinkBtn || 'Unlink'));
				}
				showStatus('error', adminData.i18n.errorOccurred);
			}
		});
	}

	/**
	 * Confirm and execute bulk unlinking across all posts.
	 */
	function confirmAndBulkUnlink(targetUrl, postIds, fromModal) {
		var confirmMsg = adminData.i18n.bulkUnlinkConfirm || 'Are you sure you want to unlink this URL across all posts? The anchor text will remain intact.';
		if (!window.confirm(confirmMsg)) {
			return;
		}

		if (fromModal) {
			$modalUnlinkBtn.prop('disabled', true).text(adminData.i18n.saving || 'Unlinking...');
		}

		var pIds = postIds ? String(postIds).split(',').map(Number).filter(Boolean) : [];

		$.ajax({
			url: adminData.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'ptiwebtech2025_lha_bulk_unlink_url',
				nonce: adminData.nonce,
				target_url: targetUrl,
				post_ids: pIds
			},
			success: function (response) {
				if (fromModal) {
					$modalUnlinkBtn.prop('disabled', false).html('<span class="dashicons dashicons-editor-unlink"></span> ' + escapeHtml(adminData.i18n.unlinkBtn || 'Unlink'));
					closeRepairModal();
				}

				if (response.success) {
					applyBulkUnlinkState(targetUrl);
					showStatus('success', response.data.message || (adminData.i18n.unlinkSuccess || 'Links removed successfully.'));
				} else {
					var err = (response.data && response.data.message) ? response.data.message : adminData.i18n.errorOccurred;
					showStatus('error', err);
				}
			},
			error: function () {
				if (fromModal) {
					$modalUnlinkBtn.prop('disabled', false).html('<span class="dashicons dashicons-editor-unlink"></span> ' + escapeHtml(adminData.i18n.unlinkBtn || 'Unlink'));
				}
				showStatus('error', adminData.i18n.errorOccurred);
			}
		});
	}

	/**
	 * Execute Quick 1-Click Redirect Application.
	 */
	function executeQuickRedirect(data, $btn) {
		var origHtml = $btn.html();
		$btn.prop('disabled', true).html('<span class="dashicons dashicons-update spin"></span>');

		var ajaxAction = data.isBulk ? 'ptiwebtech2025_lha_bulk_repair_url' : 'ptiwebtech2025_lha_repair_link';
		var postData = {
			action: ajaxAction,
			nonce: adminData.nonce,
			old_url: data.oldUrl,
			new_url: data.targetUrl
		};

		if (data.isBulk) {
			if (data.postIds) {
				postData.post_ids = String(data.postIds).split(',').map(Number).filter(Boolean);
			}
		} else {
			postData.post_id = data.postId;
		}

		$.ajax({
			url: adminData.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: postData,
			success: function (response) {
				if (response.success) {
					if (data.isBulk) {
						applyBulkRepairState(data.oldUrl, data.targetUrl, response.data.verification);
					} else {
						applySingleRepairState(data.postId, data.oldUrl, data.targetUrl, response.data.verification);
					}
					showStatus('success', response.data.message || (adminData.i18n.repairSuccess || 'Link repaired successfully.'));
				} else {
					$btn.prop('disabled', false).html(origHtml);
					var err = (response.data && response.data.message) ? response.data.message : adminData.i18n.errorOccurred;
					showStatus('error', err);
				}
			},
			error: function () {
				$btn.prop('disabled', false).html(origHtml);
				showStatus('error', adminData.i18n.errorOccurred);
			}
		});
	}

	/**
	 * Apply Single Link Repair in memory and refresh UI.
	 */
	function applySingleRepairState(postId, oldUrl, newUrl, verificationData) {
		var pId = parseInt(postId, 10);

		state.references.forEach(function (ref) {
			if (parseInt(ref.source_post_id, 10) === pId && (ref.original_url === oldUrl || ref.comparison_key === oldUrl)) {
				ref.original_url   = newUrl;
				ref.normalized_url = newUrl;
				ref.comparison_key = newUrl;
				ref.is_repaired    = true;
			}
		});

		if (verificationData) {
			state.verificationResults[newUrl] = verificationData;
			if (verificationData.comparison_key) {
				state.verificationResults[verificationData.comparison_key] = verificationData;
			}
		}

		updateVerificationCounters();
		applyFilters();
	}

	/**
	 * Apply Bulk Link Repair in memory and refresh UI.
	 */
	function applyBulkRepairState(oldUrl, newUrl, verificationData) {
		state.references.forEach(function (ref) {
			if (ref.original_url === oldUrl || ref.comparison_key === oldUrl) {
				ref.original_url   = newUrl;
				ref.normalized_url = newUrl;
				ref.comparison_key = newUrl;
				ref.is_repaired    = true;
			}
		});

		state.uniqueUrls.forEach(function (u) {
			if (u.comparison_key === oldUrl || u.normalized_url === oldUrl) {
				u.comparison_key = newUrl;
				u.normalized_url = newUrl;
				u.is_repaired    = true;
			}
		});

		if (verificationData) {
			state.verificationResults[newUrl] = verificationData;
			if (verificationData.comparison_key) {
				state.verificationResults[verificationData.comparison_key] = verificationData;
			}
		}

		updateVerificationCounters();
		applyFilters();
	}

	/**
	 * Apply Single Link Unlink in memory and refresh UI.
	 */
	function applySingleUnlinkState(postId, targetUrl, compKey) {
		var pId = parseInt(postId, 10);

		state.references.forEach(function (ref) {
			if (parseInt(ref.source_post_id, 10) === pId && (ref.original_url === targetUrl || ref.comparison_key === targetUrl || (compKey && ref.comparison_key === compKey))) {
				ref.is_unlinked = true;
			}
		});

		updateVerificationCounters();
		applyFilters();
	}

	/**
	 * Apply Bulk Link Unlink in memory and refresh UI.
	 */
	function applyBulkUnlinkState(targetUrl) {
		state.references.forEach(function (ref) {
			if (ref.original_url === targetUrl || ref.comparison_key === targetUrl) {
				ref.is_unlinked = true;
			}
		});

		state.uniqueUrls.forEach(function (u) {
			if (u.comparison_key === targetUrl || u.normalized_url === targetUrl) {
				u.is_unlinked = true;
			}
		});

		updateVerificationCounters();
		applyFilters();
	}

	/**
	 * Update Pagination Controls.
	 */
	function updatePaginationControls(currentPage, maxPages, totalItems) {
		$pageNum.text(currentPage + ' / ' + maxPages);
		$btnPrev.prop('disabled', currentPage <= 1);
		$btnNext.prop('disabled', currentPage >= maxPages);

		var start = totalItems === 0 ? 0 : (currentPage - 1) * state.pageSize + 1;
		var end = Math.min(currentPage * state.pageSize, totalItems);

		$paginationInfo.text(adminData.i18n.showing + ' ' + start + '–' + end + ' ' + adminData.i18n.of + ' ' + totalItems + ' ' + adminData.i18n.items);
		$tableInfo.text(totalItems + ' ' + adminData.i18n.items);
	}

	/**
	 * Switch between tabs.
	 */
	function switchTab(tab) {
		state.activeTab = tab;

		$('.lha-tab-btn').removeClass('lha-tab-active').attr('aria-selected', 'false');
		$('.lha-tab-btn[data-tab="' + tab + '"]').addClass('lha-tab-active').attr('aria-selected', 'true');

		if (tab === 'references') {
			$('#lha-tab-content-references').show();
			$('#lha-tab-content-unique').hide();
			renderReferencesTable();
		} else {
			$('#lha-tab-content-references').hide();
			$('#lha-tab-content-unique').show();
			renderUniqueTable();
		}
	}

	/**
	 * Set loading state on button.
	 */
	function setButtonLoading($btn, loading, text) {
		if (loading) {
			$btn.addClass('lha-loading').prop('disabled', true);
			$btn.find('.lha-btn-text').text(text);
		} else {
			$btn.removeClass('lha-loading').prop('disabled', false);
			$btn.find('.lha-btn-text').text(text);
		}
	}

	/**
	 * Display live status message.
	 */
	function showStatus(type, message) {
		$statusMessage
			.removeClass('lha-status-info lha-status-success lha-status-error')
			.addClass('lha-status-' + type)
			.text(message)
			.show();

		if (type === 'success') {
			setTimeout(function () {
				$statusMessage.fadeOut(400);
			}, 6000);
		}
	}

	/**
	 * Debounce helper.
	 */
	function debounce(func, wait) {
		var timeout;
		return function () {
			var context = this, args = arguments;
			clearTimeout(timeout);
			timeout = setTimeout(function () {
				func.apply(context, args);
			}, wait);
		};
	}

	/*
	|--------------------------------------------------------------------------
	| Automated Background Scanning & Database Sync
	|--------------------------------------------------------------------------
	*/

	/**
	 * Start automated background scan.
	 */
	function startBackgroundScan() {
		if (state.isLoading || state.isVerifying || state.isBgScanning) {
			return;
		}

		state.isBgScanning = true;
		state.isBgPaused   = false;

		setButtonLoading($btnBgScan, true, adminData.i18n.scanningBg);
		$bgControlsBar.fadeIn(200);
		$btnPauseScan.show();
		$btnResumeScan.hide();
		$bgStatusLabel.text(adminData.i18n.initializingBgScan || 'Initializing background scan...');

		$verifyProgressArea.show();
		$verifyProgressFill.css('width', '0%');
		$progressStatusText.text(adminData.i18n.startingBgScan || 'Starting automated scan...');

		$.ajax({
			url: adminData.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'ptiwebtech2025_lha_start_background_scan',
				nonce: adminData.nonce,
				auto_verify: 1
			}
		})
		.done(function (response) {
			if (response.success && response.data) {
				updateBackgroundScanUI(response.data.state);
				runBackgroundStep();
			} else {
				state.isBgScanning = false;
				setButtonLoading($btnBgScan, false, adminData.i18n.startScanBtn);
				$bgControlsBar.hide();
				showStatus('error', adminData.i18n.errorOccurred);
			}
		})
		.fail(function () {
			state.isBgScanning = false;
			setButtonLoading($btnBgScan, false, adminData.i18n.startScanBtn);
			$bgControlsBar.hide();
			showStatus('error', adminData.i18n.errorOccurred);
		});
	}

	/**
	 * Run consecutive steps of background discovery and verification.
	 */
	function runBackgroundStep() {
		if (!state.isBgScanning || state.isBgPaused) {
			return;
		}

		$.ajax({
			url: adminData.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'ptiwebtech2025_lha_process_background_step',
				nonce: adminData.nonce
			}
		})
		.done(function (response) {
			if (response.success && response.data) {
				var scanState = response.data.state;
				updateBackgroundScanUI(scanState);

				if (scanState.status === 'completed') {
					state.isBgScanning = false;
					setButtonLoading($btnBgScan, false, adminData.i18n.startScanBtn);
					$bgControlsBar.fadeOut(300);
					showStatus('success', scanState.message || adminData.i18n.verifyComplete);
					fetchPersistedData();
				} else if (scanState.status === 'error' || scanState.status === 'cancelled') {
					state.isBgScanning = false;
					setButtonLoading($btnBgScan, false, adminData.i18n.startScanBtn);
					$bgControlsBar.fadeOut(300);
					showStatus('error', scanState.message || adminData.i18n.errorOccurred);
				} else if (state.isBgScanning && !state.isBgPaused) {
					setTimeout(runBackgroundStep, 350);
				}
			} else {
				state.isBgScanning = false;
				setButtonLoading($btnBgScan, false, adminData.i18n.startScanBtn);
				$bgControlsBar.fadeOut(300);
				showStatus('error', adminData.i18n.errorOccurred);
			}
		})
		.fail(function () {
			state.isBgScanning = false;
			setButtonLoading($btnBgScan, false, adminData.i18n.startScanBtn);
			$bgControlsBar.fadeOut(300);
			showStatus('error', adminData.i18n.errorOccurred);
		});
	}

	/**
	 * Update UI progress display during background scan.
	 */
	function updateBackgroundScanUI(scanState) {
		$bgStatusLabel.text(scanState.message || 'Processing...');
		$progressStatusText.text(scanState.message || 'Processing...');

		var percent = 0;
		if (scanState.status === 'scanning') {
			var totalPosts = Math.max(scanState.total_posts || 1, 1);
			var scanned    = Math.min(scanState.posts_scanned || 0, totalPosts);
			percent        = Math.round((scanned / totalPosts) * 50);
			$verifyCurrent.text(scanned);
			$verifyTotal.text(totalPosts);
		} else if (scanState.status === 'verifying') {
			var totalUrls = Math.max(scanState.total_urls_to_verify || 1, 1);
			var verified  = Math.min(scanState.urls_verified || 0, totalUrls);
			percent       = 50 + Math.round((verified / totalUrls) * 50);
			$verifyCurrent.text(verified);
			$verifyTotal.text(totalUrls);
		} else if (scanState.status === 'completed') {
			percent = 100;
			var finalCount = scanState.total_urls_to_verify || scanState.urls_verified || state.uniqueUrls.length || 0;
			$verifyCurrent.text(finalCount);
			$verifyTotal.text(finalCount);
		}

		percent = Math.min(Math.max(percent, 0), 100);
		$verifyPercent.text(percent + '%');
		$verifyProgressFill.css('width', percent + '%');
	}

	/**
	 * Pause background scan.
	 */
	function pauseBackgroundScan() {
		state.isBgPaused = true;
		$btnPauseScan.hide();
		$btnResumeScan.show();
		$bgStatusLabel.text(adminData.i18n.scanPausedByUser || 'Scan paused by user.');

		$.post(adminData.ajaxUrl, {
			action: 'ptiwebtech2025_lha_pause_scan',
			nonce: adminData.nonce
		});
	}

	/**
	 * Resume background scan.
	 */
	function resumeBackgroundScan() {
		state.isBgPaused = false;
		$btnResumeScan.hide();
		$btnPauseScan.show();
		$bgStatusLabel.text(adminData.i18n.resumingScan || 'Resuming scan...');

		$.post(adminData.ajaxUrl, {
			action: 'ptiwebtech2025_lha_resume_scan',
			nonce: adminData.nonce
		}).done(function () {
			runBackgroundStep();
		});
	}

	/**
	 * Cancel background scan.
	 */
	function cancelBackgroundScan() {
		state.isBgScanning = false;
		state.isBgPaused   = false;

		setButtonLoading($btnBgScan, false, adminData.i18n.startScanBtn);
		$bgControlsBar.fadeOut(200);
		$verifyProgressArea.fadeOut(200);

		$.post(adminData.ajaxUrl, {
			action: 'ptiwebtech2025_lha_cancel_scan',
			nonce: adminData.nonce
		});

		showStatus('info', adminData.i18n.bgScanCancelled || 'Background scan cancelled.');
	}

	/**
	 * Fetch fresh persistent data from the database.
	 */
	function fetchPersistedData() {
		$.ajax({
			url: adminData.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'ptiwebtech2025_lha_get_persisted_data',
				nonce: adminData.nonce
			}
		})
		.done(function (response) {
			if (response.success && response.data) {
				processDiscoveryResponse(response.data, false);
			}
		});
	}

	/**
	 * Save Scanner & WP-Cron Settings.
	 */
	function saveScannerSettings() {
		var $submitBtn = $('#lha-btn-save-settings');
		$submitBtn.prop('disabled', true).find('.lha-spinner').show();

		var settingsData = {
			frequency: $settingFrequency.val(),
			discovery_batch_size: parseInt($settingDiscoveryBatch.val(), 10) || 50,
			verify_batch_size: parseInt($settingVerifyBatch.val(), 10) || 10,
			request_timeout: parseInt($settingTimeout.val(), 10) || 10,
			auto_verify: $settingAutoVerify.is(':checked') ? 1 : 0
		};

		$.ajax({
			url: adminData.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'ptiwebtech2025_lha_save_settings',
				nonce: adminData.nonce,
				settings: settingsData
			}
		})
		.done(function (response) {
			if (response.success) {
				$settingsModal.fadeOut(150);
				var freq = (response.data && response.data.settings && response.data.settings.frequency)
					? response.data.settings.frequency
					: settingsData.frequency;
				$scheduleDisplay.text(freq.charAt(0).toUpperCase() + freq.slice(1));
				$batchSelect.val(settingsData.discovery_batch_size);
				$verifyBatchSelect.val(settingsData.verify_batch_size);
				showStatus('success', adminData.i18n.settingsSaved);
			} else {
				showStatus('error', adminData.i18n.errorOccurred);
			}
		})
		.fail(function () {
			showStatus('error', adminData.i18n.errorOccurred);
		})
		.always(function () {
			$submitBtn.prop('disabled', false).find('.lha-spinner').hide();
		});
	}

	/**
	 * Confirm and Clear Database Data.
	 */
	function confirmAndClearDatabase() {
		if (!window.confirm(adminData.i18n.clearDataConfirm)) {
			return;
		}

		$.ajax({
			url: adminData.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'ptiwebtech2025_lha_clear_database',
				nonce: adminData.nonce
			}
		})
		.done(function (response) {
			if (response.success) {
				state.references = [];
				state.uniqueUrls = [];
				state.filteredReferences = [];
				state.filteredUnique = [];
				state.verificationResults = {};
				state.processedPosts = 0;
				state.totalPosts = 0;

				$statPosts.text('0');
				$statReferences.text('0');
				$statUnique.text('0');
				$statUnnormalized.text('0');
				$statWorking.text('0');
				$statBroken.text('0');
				$statRedirect.text('0');
				$statWarning.text('0');
				$statUnchecked.text('0');

				$tabReferencesCount.text('0');
				$tabUniqueCount.text('0');

				$lastScanDisplay.text(adminData.i18n.never || 'Never');
				$btnVerify.prop('disabled', true);
				$batchIndicator.hide();
				$globalStatusPill.removeClass('lha-status-verified').addClass('lha-status-unverified');
				$globalStatusText.text(adminData.i18n.statusUncheckedPill || 'Status: Unchecked');

				renderReferencesTable();
				renderUniqueTable();
				updateVerificationCounters();

				showStatus('success', adminData.i18n.dataCleared);
			} else {
				showStatus('error', adminData.i18n.errorOccurred);
			}
		})
		.fail(function () {
			showStatus('error', adminData.i18n.errorOccurred);
		});
	}

	// Initialize on DOM ready
	$(document).ready(init);

})(jQuery);
