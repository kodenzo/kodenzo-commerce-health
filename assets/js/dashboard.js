/**
 * KODENZO Commerce Health — Admin Dashboard.
 *
 * No build step, no framework — vanilla JS talking to the REST API. Each
 * admin page (overview.php, diagnostics.php, etc.) is a normal WP page
 * load; this file only fetches that page's data and renders it into the
 * markup the template already output.
 */
( function () {
	'use strict';

	var CFG = window.KodenzoCHConfig || {};
	var STR = CFG.strings || {};

	var ACTIVE_SCAN_STATUSES = [ 'CREATED', 'QUEUED', 'INITIALIZING', 'RUNNING', 'FINALIZING' ];
	var SEVERITY_RANK = { CRITICAL: 0, HIGH: 1, MEDIUM: 2, LOW: 3 };
	var STATUS_DOT = {
		PASS: { cls: 'pass', label: STR.statusPass || 'Pass' },
		WARNING: { cls: 'warn', label: STR.statusWarning || 'Warning' },
		FAIL: { cls: 'fail', label: STR.statusFail || 'Fail' },
		NOT_APPLICABLE: { cls: 'na', label: STR.statusNotApplicable || 'Not applicable' },
		ERROR: { cls: 'error', label: STR.statusError || 'Error' }
	};
	var DASHBOARD_STATUS = {
		HEALTHY: { cls: 'healthy', label: STR.dashboardHealthy || 'Healthy' },
		ATTENTION: { cls: 'attention', label: STR.dashboardAttention || 'Attention' },
		UNHEALTHY: { cls: 'unhealthy', label: STR.dashboardUnhealthy || 'Unhealthy' },
		CRITICAL: { cls: 'critical', label: STR.dashboardCritical || 'Critical' }
	};
	var CATEGORY_DOT_VAR = {
		HEALTHY: '--status-green',
		ATTENTION: '--status-amber',
		UNHEALTHY: '--status-orange',
		CRITICAL: '--status-red'
	};

	// ---------------------------------------------------------------------
	// REST helper
	// ---------------------------------------------------------------------

	function api( path, opts ) {
		opts = opts || {};
		var headers = { 'X-WP-Nonce': CFG.nonce };

		if ( opts.body ) {
			headers[ 'Content-Type' ] = 'application/json';
		}

		var fetchOpts = {
			method: opts.method || 'GET',
			headers: headers,
			credentials: 'same-origin'
		};

		if ( opts.body ) {
			fetchOpts.body = JSON.stringify( opts.body );
		}

		return fetch( CFG.restRoot + path, fetchOpts ).then( function ( res ) {
			return res.json().then( function ( body ) {
				if ( ! res.ok || false === body.success ) {
					var msg = ( body && body.error && body.error.message ) || STR.requestFailed || 'Request failed.';
					var err = new Error( msg );
					err.code = body && body.error && body.error.code;
					err.details = body && body.error && body.error.details;
					throw err;
				}

				return body.data;
			} );
		} );
	}

	// ---------------------------------------------------------------------
	// Shared helpers
	// ---------------------------------------------------------------------

	function $( sel, ctx ) {
		return ( ctx || document ).querySelector( sel );
	}

	function $all( sel, ctx ) {
		return Array.prototype.slice.call( ( ctx || document ).querySelectorAll( sel ) );
	}

	function esc( str ) {
		var div = document.createElement( 'div' );
		div.textContent = null === str || undefined === str ? '' : String( str );
		return div.innerHTML;
	}

	function showError( message ) {
		var el = $( '#ch-scan-error' );

		if ( ! el ) {
			return;
		}

		if ( ! message ) {
			el.innerHTML = '';
			return;
		}

		el.innerHTML = '<div class="ch-error">' + esc( message ) + '</div>';
	}

	function exportUrl( scanId, format ) {
		var params = new URLSearchParams();
		params.set( 'action', 'csv' === format ? 'kodenzo_ch_export_csv' : 'kodenzo_ch_export_pdf' );
		params.set( 'scan_id', scanId );
		params.set( '_wpnonce', 'csv' === format ? ( CFG.exportCsvNonce || '' ) : ( CFG.exportPdfNonce || '' ) );

		return ( CFG.adminPost || 'admin-post.php' ) + '?' + params.toString();
	}

	function exportLinksHtml( scanId ) {
		if ( ! scanId ) {
			return '';
		}

		return '<a class="ch-btn-secondary ch-export-link" href="' + esc( exportUrl( scanId, 'csv' ) ) + '">' + esc( STR.exportCsv || 'Export CSV' ) + '</a>' +
			'<a class="ch-btn-secondary ch-export-link" href="' + esc( exportUrl( scanId, 'pdf' ) ) + '">' + esc( STR.exportPdf || 'Export PDF' ) + '</a>';
	}

	var CATEGORY_LABEL = {
		commerce: STR.categoryCommerce || 'Commerce',
		configuration: STR.categoryConfiguration || 'Configuration',
		database: STR.categoryDatabase || 'Database',
		integrations: STR.categoryIntegrations || 'Integrations',
		performance: STR.categoryPerformance || 'Performance',
		reliability: STR.categoryReliability || 'Reliability',
		security: STR.categorySecurity || 'Security'
	};

	function categoryLabel( slug ) {
		if ( ! slug ) {
			return STR.uncategorized || 'Uncategorized';
		}

		// Falls back to capitalizing the raw slug for any category not yet
		// in CATEGORY_LABEL (e.g. a future Pro-only category) — better an
		// untranslated but readable label than a blank one.
		return CATEGORY_LABEL[ slug ] || ( slug.charAt( 0 ).toUpperCase() + slug.slice( 1 ) );
	}

	// CH-CANON-003 Rule 63 — absolute, timezone-aware "Last scanned"
	// display (site visitor's local timezone, via the browser). This is
	// the reference format/timezone: the dashboard widget (dashboard-
	// widget.js) and the Site Health tab (inline script in site-health-
	// tab.php) each replicate this same function client-side so all three
	// "Last scan" displays agree, since none of them can rely on the
	// server knowing the admin's browser timezone.
	function formatAbsolute( isoString ) {
		if ( ! isoString ) {
			return '';
		}

		var date = new Date( isoString );

		if ( isNaN( date.getTime() ) ) {
			return '';
		}

		var datePart = date.toLocaleDateString( undefined, { month: 'short', day: 'numeric', year: 'numeric' } );
		var timePart = date.toLocaleTimeString( undefined, { hour: 'numeric', minute: '2-digit' } );

		return datePart + ( STR.dateTimeJoiner || ' at ' ) + timePart;
	}

	// Fills a "%d" placeholder with the given number. Deliberately minimal —
	// this is not a general sprintf(), just enough to support the relative-
	// time and issue-count strings below.
	function fmtCount( template, count ) {
		return template.replace( '%d', count );
	}

	function formatRelative( isoString ) {
		if ( ! isoString ) {
			return '';
		}

		var then = new Date( isoString ).getTime();

		if ( isNaN( then ) ) {
			return '';
		}

		var diffSeconds = Math.round( ( Date.now() - then ) / 1000 );

		if ( diffSeconds < 60 ) {
			return STR.relativeJustNow || 'just now';
		}

		var diffMinutes = Math.round( diffSeconds / 60 );

		if ( diffMinutes < 60 ) {
			return fmtCount( ( 1 === diffMinutes ? STR.minuteAgoOne : STR.minuteAgoOther ) || ( 1 === diffMinutes ? '%d minute ago' : '%d minutes ago' ), diffMinutes );
		}

		var diffHours = Math.round( diffMinutes / 60 );

		if ( diffHours < 24 ) {
			return fmtCount( ( 1 === diffHours ? STR.hourAgoOne : STR.hourAgoOther ) || ( 1 === diffHours ? '%d hour ago' : '%d hours ago' ), diffHours );
		}

		var diffDays = Math.round( diffHours / 24 );

		return fmtCount( ( 1 === diffDays ? STR.dayAgoOne : STR.dayAgoOther ) || ( 1 === diffDays ? '%d day ago' : '%d days ago' ), diffDays );
	}

	function formatDuration( ms ) {
		if ( ! ms && 0 !== ms ) {
			return '—';
		}

		// Whole-second rounding alone made every sub-second scan display as
		// "0s" — technically not wrong (that really is how long the check
		// loop took), but it reads exactly like a broken/unset value. Most
		// scans on a small store finish in well under a second once Action
		// Scheduler's worker actually starts them, so this needs its own
		// unit rather than always rounding down to zero.
		if ( ms < 1000 ) {
			return ms + 'ms';
		}

		return Math.round( ms / 1000 ) + 's';
	}

	/**
	 * Finds the most recently completed scan, and reports whether a scan
	 * is currently in progress. A single, shared lookup every page uses —
	 * each page then does its own /results fetch only if it needs full
	 * detail (Diagnostics/Issues/Overview do; History doesn't).
	 */
	function findLatestScans() {
		return api( '/scans?per_page=1' ).then( function ( latestAny ) {
			var mostRecent = latestAny.items[ 0 ] || null;
			var isActive = !! mostRecent && ACTIVE_SCAN_STATUSES.indexOf( mostRecent.status ) !== -1;

			if ( mostRecent && 'COMPLETED' === mostRecent.status ) {
				return { active: null, completed: mostRecent };
			}

			return api( '/scans?status=COMPLETED&per_page=1' ).then( function ( latestCompleted ) {
				return {
					active: isActive ? mostRecent : null,
					completed: latestCompleted.items[ 0 ] || null
				};
			} );
		} );
	}

	/**
	 * Wires the "Scan store" button present on Overview/Diagnostics/History.
	 * Creates a scan, polls until it finishes, then calls onDone().
	 */
	function wireScanButton( onDone ) {
		var btn = $( '#ch-scan-btn' );

		if ( ! btn ) {
			return;
		}

		btn.addEventListener( 'click', function () {
			showError( '' );
			btn.disabled = true;
			btn.textContent = STR.scanning || 'Scanning…';

			api( '/scans', { method: 'POST' } )
				.then( function ( created ) {
					poll( created.scan_id );
				} )
				.catch( function ( err ) {
					if ( err.code && 'SCAN_ALREADY_RUNNING' === err.code && err.details && err.details.scan_id ) {
						// A scan is already running (e.g. started from
						// another page, or a page reload raced this click)
						// — rather than dropping back to an idle "Scan
						// store" button while a scan is, in fact, still in
						// progress, adopt polling of that existing scan so
						// the button accurately reflects reality and still
						// resets itself the moment it actually finishes.
						showError( STR.scanRunning || err.message );
						poll( err.details.scan_id );
						return;
					}

					btn.disabled = false;
					btn.textContent = STR.scanStore || 'Scan store';
					showError( err.message );
				} );
		} );

		function poll( scanId ) {
			api( '/scans/' + scanId ).then( function ( scan ) {
				if ( ACTIVE_SCAN_STATUSES.indexOf( scan.status ) !== -1 ) {
					setTimeout( function () {
						poll( scanId );
					}, 2000 );
					return;
				}

				btn.disabled = false;
				btn.textContent = STR.scanStore || 'Scan store';

				// Clears the "A scan is already running" notice set at the
				// top of this poll's adopted-scan branch (see the catch()
				// above) — without this, that notice stayed on screen
				// indefinitely even after the adopted scan finished and
				// real results had already rendered underneath it.
				showError( '' );

				if ( 'COMPLETED' === scan.status ) {
					onDone();
				} else {
					showError( STR.scanFailed || 'The scan did not complete successfully.' );
				}
			} );
		}
	}

	// ---------------------------------------------------------------------
	// Overview
	// ---------------------------------------------------------------------

	var SEVERITY_DOT_STYLE = {
		CRITICAL: 'var(--status-red)',
		HIGH: 'var(--status-amber)',
		MEDIUM: '#92660a',
		LOW: 'var(--status-gray)'
	};

	function initOverview() {
		wireScanButton( loadOverview );
		initUpsellNote();

		// Static for the life of the page — set once rather than on every
		// render. CFG.issuesUrl is already set at boot (see the dispatch
		// block at the bottom of this file) before initOverview() runs.
		var criticalLink = $( '#ch-critical-issues-link' );
		if ( criticalLink ) {
			criticalLink.href = ( CFG.issuesUrl || '#' ) + '&severity=CRITICAL';
		}

		var totalLink = $( '#ch-total-issues-link' );
		if ( totalLink ) {
			totalLink.href = CFG.issuesUrl || '#';
		}

		loadOverview();
		loadScoreTrend();

		function loadOverview() {
			findLatestScans().then( function ( latest ) {
				if ( latest.active ) {
					renderScanningState( latest.active );
					pollUntilDone();
					return;
				}

				if ( ! latest.completed ) {
					renderEmptyOverview();
					return;
				}

				$( '#ch-last-scan-text' ).textContent = ( STR.lastScanPrefix || 'Last scan: ' ) + formatAbsolute( latest.completed.completed_at );

				api( '/scans/' + latest.completed.scan_id + '/results' ).then( renderOverview ).catch( function ( err ) {
					showError( err.message );
				} );
			} ).catch( function ( err ) {
				showError( err.message );
			} );
		}

		function pollUntilDone() {
			setTimeout( loadOverview, 2500 );
		}

		function renderScanningState( scan ) {
			var exportActions = $( '#ch-overview-export-actions' );
			if ( exportActions ) {
				exportActions.innerHTML = '';
				exportActions.style.display = 'none';
			}
			$( '#ch-last-scan-text' ).textContent = ( STR.scanningPrefix || 'Scanning… ' ) + ( scan.progress ? scan.progress.percent + '%' : '' );
			$( '#ch-score-num' ).textContent = '…';
			$( '#ch-status-pill' ).className = 'ch-status-pill';
			$( '#ch-status-pill' ).textContent = STR.scanning || 'Scanning…';
			$( '#ch-category-grid' ).innerHTML = '<div class="ch-loading">' + esc( STR.scanInProgress || 'Scan in progress…' ) + '</div>';
			$( '#ch-priority-issues' ).innerHTML = '';

			var btn = $( '#ch-scan-btn' );
			if ( btn ) {
				btn.disabled = true;
				btn.textContent = STR.scanning || 'Scanning…';
			}
		}

		// Both render paths below are only ever reached once loadOverview()
		// has confirmed no scan is currently active (see the `if (latest.active)`
		// branch above, which returns early into renderScanningState()
		// instead). renderScanningState() is the only place that disables
		// #ch-scan-btn — previously nothing on the "no active scan" side
		// ever reset it back, so a button left disabled by a polling cycle
		// (e.g. after a page reload racing a second click while the first
		// scan was still running) could stay stuck on "Scanning…"
		// indefinitely even after the real scan finished. Resetting it here,
		// at both places a non-active state is rendered, closes that gap
		// regardless of which code path (this polling loop, or
		// wireScanButton's own poll()) last touched the button.
		function resetScanButton() {
			var btn = $( '#ch-scan-btn' );
			if ( btn ) {
				btn.disabled = false;
				btn.textContent = STR.scanStore || 'Scan store';
			}
		}

		function renderEmptyOverview() {
			resetScanButton();
			var exportActions = $( '#ch-overview-export-actions' );
			if ( exportActions ) {
				exportActions.innerHTML = '';
				exportActions.style.display = 'none';
			}
			$( '#ch-last-scan-text' ).textContent = STR.lastScanNever || 'No scans yet — run your first scan below.';
			$( '#ch-score-num' ).textContent = '—';
			$( '#ch-status-pill' ).className = 'ch-status-pill';
			$( '#ch-status-pill' ).textContent = '—';
			$( '#ch-category-grid' ).innerHTML = '<div class="ch-empty">' + esc( STR.runFirstScanCategory || 'Run your first scan to see category health here.' ) + '</div>';
			$( '#ch-priority-issues' ).innerHTML = '<div class="ch-empty">' + esc( STR.noIssues || 'No scans yet.' ) + '</div>';
			$( '#ch-meta-row' ).innerHTML = '';
		}

		function renderOverview( results ) {
			resetScanButton();
			showUpsellNote();

			var scan = results.scan;
			var exportActions = $( '#ch-overview-export-actions' );
			if ( exportActions ) {
				exportActions.innerHTML = exportLinksHtml( scan.scan_id );
				exportActions.style.display = '';
			}
			var status = DASHBOARD_STATUS[ scan.overall_status ] || { cls: '', label: scan.overall_status || '—' };
			var score = null === scan.score ? '—' : Math.round( scan.score );

			$( '#ch-score-num' ).textContent = score;
			$( '#ch-status-pill' ).className = 'ch-status-pill ' + status.cls;
			$( '#ch-status-pill' ).textContent = status.label;

			var arc = $( '#ch-score-arc' );
			var circumference = 264;
			var pct = null === scan.score ? 0 : Math.max( 0, Math.min( 100, scan.score ) );
			arc.setAttribute( 'stroke-dashoffset', String( circumference * ( 1 - pct / 100 ) ) );

			$( '#ch-meta-row' ).innerHTML =
				'<div><b>' + esc( results.categories.length ) + '</b>' + esc( STR.metaCategoriesScanned || 'categories scanned' ) + '</div>' +
				'<div><b>' + esc( results.summary.critical_issues ) + '</b>' + esc( STR.metaCriticalIssues || 'critical issues' ) + '</div>' +
				'<div><b>' + esc( results.summary.active_issues ) + '</b>' + esc( STR.metaTotalIssues || 'total issues' ) + '</div>';

			renderStatCards( results.summary );
			renderCategoryGrid( results.categories );
			renderPriorityIssues( results.issues );
		}

		function renderStatCards( summary ) {
			$( '#ch-critical-num' ).textContent = summary.critical_issues;
			$( '#ch-total-issues-num' ).textContent = summary.active_issues;

			var order = [ 'CRITICAL', 'HIGH', 'MEDIUM', 'LOW' ];
			var countKey = { CRITICAL: 'critical_issues', HIGH: 'high_issues', MEDIUM: 'medium_issues', LOW: 'low_issues' };
			var label = { CRITICAL: STR.severityCritical || 'Critical', HIGH: STR.severityHigh || 'High', MEDIUM: STR.severityMedium || 'Medium', LOW: STR.severityLow || 'Low' };

			$( '#ch-severity-dots' ).innerHTML = order.map( function ( sev ) {
				return '<div class="ch-severity-dot-row">' +
					'<span class="ch-dot" style="background:' + SEVERITY_DOT_STYLE[ sev ] + '"></span>' +
					esc( label[ sev ] ) + ' <b>' + esc( summary[ countKey[ sev ] ] ) + '</b>' +
					'</div>';
			} ).join( '' );
		}

		function renderCategoryGrid( categories ) {
			var grid = $( '#ch-category-grid' );

			if ( ! categories.length ) {
				grid.innerHTML = '<div class="ch-empty">' + esc( STR.noCategoryData || 'No category data yet.' ) + '</div>';
				return;
			}

			grid.innerHTML = categories.map( function ( cat ) {
				var colorVar = CATEGORY_DOT_VAR[ cat.status ] || '--status-gray';

				return '<div class="ch-cat-card">' +
					'<div class="ch-cat-name"><span class="ch-dot" style="background:var(' + colorVar + ')"></span>' + esc( categoryLabel( cat.category ) ) + '</div>' +
					'<div class="ch-cat-val">' + esc( Math.round( cat.score ) ) + '</div>' +
					'<div class="ch-cat-bar"><i style="width:' + esc( Math.round( cat.score ) ) + '%;background:var(' + colorVar + ')"></i></div>' +
					'</div>';
			} ).join( '' );
		}

		function renderPriorityIssues( issues ) {
			var container = $( '#ch-priority-issues' );

			if ( ! issues.length ) {
				container.innerHTML = '<div class="ch-empty">' + esc( STR.noIssues || 'No issues found.' ) + '</div>';
				return;
			}

			var sorted = issues.slice().sort( sortIssues ).slice( 0, 4 );

			var rowsHtml = sorted.map( function ( issue ) {
				return issueRowHtml( issue );
			} ).join( '' );

			container.innerHTML = rowsHtml + '<a href="' + ( CFG.issuesUrl || '#' ) + '" class="ch-view-all-link">' + esc( STR.viewAllIssues || 'View all issues' ) + ' <span class="ch-arrow">→</span></a>';

			wireIssueRowLinks( container );
		}

		// -------------------------------------------------------------
		// Score trend — last 14 completed scans, oldest to newest. Reuses
		// the existing GET /scans list endpoint (it already returns score
		// + completed_at per scan for the Scan History screen) rather
		// than adding a dedicated trend endpoint.
		// -------------------------------------------------------------
		function loadScoreTrend() {
			api( '/scans?per_page=14&status=COMPLETED' ).then( function ( result ) {
				var points = result.items
					.filter( function ( item ) {
						return null !== item.score;
					} )
					.map( function ( item ) {
						return { date: item.completed_at, score: item.score };
					} )
					.reverse(); // API returns newest first; chart reads left-to-right.

				renderScoreTrend( points );
			} ).catch( function () {
				// Non-critical — the rest of the Overview page still works
				// without a trend chart, so fail quietly rather than
				// showing an error banner for a secondary widget.
				$( '#ch-score-trend' ).innerHTML = '<div class="ch-empty">' + esc( STR.trendUnavailable || 'Score trend is unavailable right now.' ) + '</div>';
			} );
		}

		function renderScoreTrend( points ) {
			var container = $( '#ch-score-trend' );

			if ( points.length < 2 ) {
				container.innerHTML = '<div class="ch-empty">' + esc( STR.trendNotEnoughData || 'Run a few more scans to see a trend here.' ) + '</div>';
				return;
			}

			var width = 640;
			var height = 160;
			var padTop = 10;
			var padBottom = 24;
			var plotHeight = height - padTop - padBottom;

			var stepX = points.length > 1 ? width / ( points.length - 1 ) : 0;

			function xAt( i ) {
				return Math.round( i * stepX * 100 ) / 100;
			}

			function yAt( score ) {
				var clamped = Math.max( 0, Math.min( 100, score ) );
				return Math.round( ( padTop + plotHeight * ( 1 - clamped / 100 ) ) * 100 ) / 100;
			}

			var linePoints = points.map( function ( p, i ) {
				return xAt( i ) + ',' + yAt( p.score );
			} ).join( ' ' );

			var dots = points.map( function ( p, i ) {
				return '<circle cx="' + xAt( i ) + '" cy="' + yAt( p.score ) + '" r="3.5" fill="var(--ch-blue)"><title>' + esc( Math.round( p.score ) ) + '</title></circle>';
			} ).join( '' );

			var gridlines = [ 0, 50, 100 ].map( function ( v ) {
				var y = yAt( v );
				return '<line x1="0" y1="' + y + '" x2="' + width + '" y2="' + y + '" stroke="#eef0f3" stroke-width="1"/>' +
					'<text x="0" y="' + ( y - 4 ) + '" font-size="10" fill="#9aa1ac">' + v + '</text>';
			} ).join( '' );

			var firstLabel = formatAbsolute( points[ 0 ].date );
			var lastLabel = formatAbsolute( points[ points.length - 1 ].date );

			container.innerHTML =
				'<svg viewBox="0 0 ' + width + ' ' + height + '" preserveAspectRatio="none" style="width:100%;height:160px;display:block">' +
					gridlines +
					'<polyline points="' + linePoints + '" fill="none" stroke="var(--ch-blue)" stroke-width="2"/>' +
					dots +
				'</svg>' +
				'<div class="ch-trend-axis"><span>' + esc( firstLabel ) + '</span><span>' + esc( lastLabel ) + '</span></div>';
		}
	}

	function sortIssues( a, b ) {
		var rankA = SEVERITY_RANK.hasOwnProperty( a.severity ) ? SEVERITY_RANK[ a.severity ] : 9;
		var rankB = SEVERITY_RANK.hasOwnProperty( b.severity ) ? SEVERITY_RANK[ b.severity ] : 9;

		if ( rankA !== rankB ) {
			return rankA - rankB;
		}

		// Same severity: longest-standing first (age, per the intended
		// "severity → impact → age" ordering — we don't have a distinct
		// "impact" metric, so severity + age is the closest honest proxy).
		return new Date( a.first_detected_at ) - new Date( b.first_detected_at );
	}

	function issueRowHtml( issue ) {
		var sevCls = ( issue.severity || 'low' ).toLowerCase();
		var sevLabel = ( issue.severity || '' ).charAt( 0 ) + ( issue.severity || '' ).slice( 1 ).toLowerCase();
		var age = formatRelative( issue.first_detected_at );

		return '<div class="ch-issue-row ch-issue-row--' + esc( sevCls ) + '" data-issue-id="' + esc( issue.issue_id ) + '">' +
			'<div class="ch-issue-left"><span class="ch-sev-badge ' + esc( sevCls ) + '">' + esc( sevLabel ) + '</span>' +
			'<div>' +
				'<div class="ch-issue-title">' + esc( issue.title ) + '</div>' +
				( issue.summary ? '<div class="ch-issue-summary">' + esc( issue.summary ) + '</div>' : '' ) +
				'<div class="ch-issue-cat">' + esc( categoryLabel( issue.category ) ) + ( age ? esc( STR.detectedSeparator || ' · detected ' ) + esc( age ) : '' ) + '</div>' +
			'</div></div>' +
			'<span class="ch-chev">&#8250;</span></div>';
	}

	function wireIssueRowLinks( container ) {
		$all( '.ch-issue-row', container ).forEach( function ( row ) {
			row.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				window.location.href = ( CFG.issuesUrl || '' ) + '&issue=' + encodeURIComponent( row.getAttribute( 'data-issue-id' ) );
			} );
		} );
	}

	// ---------------------------------------------------------------------
	// Diagnostics
	// ---------------------------------------------------------------------

	function initDiagnostics() {
		wireScanButton( load );
		load();

		var allDiagnostics = [];
		var activeCategory = '';
		var scanCompletedAt = null;

		function load() {
			findLatestScans().then( function ( latest ) {
				if ( latest.active ) {
					$( '#ch-last-scan-text' ).textContent = STR.scanInProgress || 'Scan in progress…';
					$( '#ch-diagnostics-tbody' ).innerHTML = '<tr><td colspan="4" class="ch-loading">' + esc( STR.scanInProgress || 'Scan in progress…' ) + '</td></tr>';
					setTimeout( load, 2500 );
					return;
				}

				if ( ! latest.completed ) {
					$( '#ch-last-scan-text' ).textContent = STR.lastScanNever || 'No scans yet.';
					$( '#ch-diagnostics-tbody' ).innerHTML = '<tr><td colspan="4" class="ch-empty">' + esc( STR.runFirstScanDiagnostics || 'Run your first scan to see diagnostics here.' ) + '</td></tr>';
					return;
				}

				scanCompletedAt = latest.completed.completed_at;
				$( '#ch-last-scan-text' ).textContent = ( STR.lastScanPrefix || 'Last scan: ' ) + formatAbsolute( scanCompletedAt );

				api( '/scans/' + latest.completed.scan_id + '/results' ).then( function ( results ) {
					allDiagnostics = results.diagnostics;
					renderFilterbar();
					renderTable();
				} ).catch( function ( err ) {
					showError( err.message );
				} );
			} ).catch( function ( err ) {
				showError( err.message );
			} );
		}

		function renderFilterbar() {
			var bar = $( '#ch-diagnostics-filterbar' );
			var categories = [];

			allDiagnostics.forEach( function ( d ) {
				if ( categories.indexOf( d.category ) === -1 ) {
					categories.push( d.category );
				}
			} );

			var chipsHtml = '<span class="ch-chip active" data-category="">' + esc( STR.allChip || 'All' ) + '</span>' +
				categories.map( function ( cat ) {
					return '<span class="ch-chip" data-category="' + esc( cat ) + '">' + esc( categoryLabel( cat ) ) + '</span>';
				} ).join( '' );

			bar.innerHTML = chipsHtml;

			$all( '.ch-chip', bar ).forEach( function ( chip ) {
				chip.addEventListener( 'click', function () {
					$all( '.ch-chip', bar ).forEach( function ( c ) {
						c.classList.remove( 'active' );
					} );
					chip.classList.add( 'active' );
					activeCategory = chip.getAttribute( 'data-category' );
					renderTable();
				} );
			} );
		}

		function renderTable() {
			var tbody = $( '#ch-diagnostics-tbody' );
			var rows = activeCategory ? allDiagnostics.filter( function ( d ) {
				return d.category === activeCategory;
			} ) : allDiagnostics;

			if ( ! rows.length ) {
				tbody.innerHTML = '<tr><td colspan="4" class="ch-empty">' + esc( STR.noChecksInCategory || 'No checks in this category.' ) + '</td></tr>';
				return;
			}

			tbody.innerHTML = rows.map( function ( d ) {
				var dot = STATUS_DOT[ d.status ] || { cls: 'na', label: d.status };

				return '<tr>' +
					'<td>' + esc( d.name || d.diagnostic_id ) + '</td>' +
					'<td>' + esc( categoryLabel( d.category ) ) + '</td>' +
					'<td><span class="ch-status-dot ' + esc( dot.cls ) + '">' + esc( dot.label ) + '</span></td>' +
					'<td>' + esc( formatRelative( scanCompletedAt ) || '—' ) + '</td>' +
					'</tr>';
			} ).join( '' );
		}
	}

	// ---------------------------------------------------------------------
	// Issues
	// ---------------------------------------------------------------------

	function initIssues() {
		var allIssues = [];
		var activeSeverity = '';

		load();

		function load() {
			findLatestScans().then( function ( latest ) {
				if ( latest.active ) {
					$( '#ch-issues-sub' ).textContent = STR.scanInProgress || 'Scan in progress…';
					$( '#ch-issues-rows' ).innerHTML = '<div class="ch-loading">' + esc( STR.scanInProgress || 'Scan in progress…' ) + '</div>';
					setTimeout( load, 2500 );
					return;
				}

				if ( ! latest.completed ) {
					$( '#ch-issues-sub' ).textContent = STR.lastScanNever || 'No scans yet.';
					$( '#ch-issues-rows' ).innerHTML = '<div class="ch-empty">' + esc( STR.runFirstScanIssues || 'Run your first scan from the Overview page to see issues here.' ) + '</div>';
					return;
				}

				api( '/scans/' + latest.completed.scan_id + '/results' ).then( function ( results ) {
					allIssues = results.issues.slice().sort( sortIssues );
					var issueCountTemplate = ( 1 === allIssues.length ? STR.activeIssueOne : STR.activeIssueOther ) || ( 1 === allIssues.length ? '%d active issue' : '%d active issues' );
					$( '#ch-issues-sub' ).textContent = fmtCount( issueCountTemplate, allIssues.length ) + ( STR.sortedBySeverity || ', sorted by severity' );

					renderFilterbar();
					renderRows();
					maybeOpenFromUrl();
				} ).catch( function ( err ) {
					showError( err.message );
				} );
			} ).catch( function ( err ) {
				showError( err.message );
			} );
		}

		function renderFilterbar() {
			var bar = $( '#ch-issues-filterbar' );

			$all( '.ch-chip', bar ).forEach( function ( chip ) {
				chip.addEventListener( 'click', function () {
					$all( '.ch-chip', bar ).forEach( function ( c ) {
						c.classList.remove( 'active' );
					} );
					chip.classList.add( 'active' );
					activeSeverity = chip.getAttribute( 'data-severity' );
					renderRows();
				} );
			} );
		}

		function renderRows() {
			var container = $( '#ch-issues-rows' );
			var rows = activeSeverity ? allIssues.filter( function ( i ) {
				return i.severity === activeSeverity;
			} ) : allIssues;

			if ( ! rows.length ) {
				container.innerHTML = '<div class="ch-empty">' + esc( STR.noIssues || 'No issues found.' ) + '</div>';
				return;
			}

			container.innerHTML = rows.map( function ( issue ) {
				return issueRowWithAgeHtml( issue );
			} ).join( '' );

			$all( '.ch-issue-row', container ).forEach( function ( row ) {
				row.addEventListener( 'click', function () {
					openDetail( row.getAttribute( 'data-issue-id' ) );
				} );
			} );
		}

		function issueRowWithAgeHtml( issue ) {
			var sevCls = ( issue.severity || 'low' ).toLowerCase();
			var sevLabel = ( issue.severity || '' ).charAt( 0 ) + ( issue.severity || '' ).slice( 1 ).toLowerCase();
			var age = formatRelative( issue.first_detected_at );

			return '<div class="ch-issue-row ch-issue-row--' + esc( sevCls ) + '" data-issue-id="' + esc( issue.issue_id ) + '">' +
				'<div class="ch-issue-left"><span class="ch-sev-badge ' + esc( sevCls ) + '">' + esc( sevLabel ) + '</span>' +
				'<div>' +
					'<div class="ch-issue-title">' + esc( issue.title ) + '</div>' +
					( issue.summary ? '<div class="ch-issue-summary">' + esc( issue.summary ) + '</div>' : '' ) +
					'<div class="ch-issue-cat">' + esc( categoryLabel( issue.category ) ) + ( age ? esc( STR.detectedSeparator || ' · detected ' ) + esc( age ) : '' ) + '</div>' +
				'</div></div>' +
				'<span class="ch-chev">&#8250;</span></div>';
		}

		function openDetail( issueId ) {
			var issue = allIssues.filter( function ( i ) {
				return i.issue_id === issueId;
			} )[ 0 ];

			if ( ! issue ) {
				return;
			}

			var sevCls = ( issue.severity || 'low' ).toLowerCase();
			var sevLabel = ( issue.severity || '' ).charAt( 0 ) + ( issue.severity || '' ).slice( 1 ).toLowerCase();

			$( '#ch-detail-sev' ).className = 'ch-sev-badge ' + sevCls;
			$( '#ch-detail-sev' ).textContent = sevLabel;
			$( '#ch-detail-title' ).textContent = issue.title;

			var age = formatRelative( issue.first_detected_at );
			$( '#ch-detail-meta' ).textContent = categoryLabel( issue.category ) + ' · ' + issue.issue_id + ( age ? ( STR.firstDetectedSeparator || ' · first detected ' ) + age : '' );

			var recommendation = issue.recommendation || {};
			$( '#ch-detail-why' ).textContent = recommendation.summary || issue.summary || '';

			var evidenceLines = Object.keys( issue.evidence || {} ).map( function ( key ) {
				return key + ': ' + JSON.stringify( issue.evidence[ key ] );
			} );
			$( '#ch-detail-evidence' ).textContent = evidenceLines.length ? evidenceLines.join( '\n' ) : ( STR.noEvidence || 'No structured evidence recorded for this finding.' );

			var actions = recommendation.actions && recommendation.actions.length
				? recommendation.actions
				: [ STR.defaultRecommendedAction || 'Re-run a scan after making changes to confirm this is resolved.' ];

			$( '#ch-detail-steps' ).innerHTML = actions.map( function ( step ) {
				return '<li>' + esc( step ) + '</li>';
			} ).join( '' );

			$( '#ch-issues-list-view' ).style.display = 'none';
			$( '#ch-issue-detail-view' ).style.display = '';
			window.scrollTo( 0, 0 );

			if ( window.history && window.history.replaceState ) {
				var url = new URL( window.location.href );
				url.searchParams.set( 'issue', issueId );
				window.history.replaceState( {}, '', url.toString() );
			}
		}

		function closeDetail() {
			$( '#ch-issue-detail-view' ).style.display = 'none';
			$( '#ch-issues-list-view' ).style.display = '';

			if ( window.history && window.history.replaceState ) {
				var url = new URL( window.location.href );
				url.searchParams.delete( 'issue' );
				window.history.replaceState( {}, '', url.toString() );
			}
		}

		function maybeOpenFromUrl() {
			var params = new URLSearchParams( window.location.search );
			var issueId = params.get( 'issue' );
			var severity = params.get( 'severity' );

			// From the Overview page's "View critical issues" link — selects
			// the matching filter chip so the deep link actually filters,
			// rather than landing on the unfiltered list.
			if ( severity ) {
				var bar = $( '#ch-issues-filterbar' );
				var chip = bar ? bar.querySelector( '.ch-chip[data-severity="' + severity + '"]' ) : null;

				if ( chip ) {
					$all( '.ch-chip', bar ).forEach( function ( c ) {
						c.classList.remove( 'active' );
					} );
					chip.classList.add( 'active' );
					activeSeverity = severity;
					renderRows();
				}
			}

			if ( issueId ) {
				openDetail( issueId );
			}
		}

		var backLink = $( '#ch-issue-back-link' );
		if ( backLink ) {
			backLink.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				closeDetail();
			} );
		}
	}

	// ---------------------------------------------------------------------
	// Scan history
	// ---------------------------------------------------------------------

	function initHistory() {
		wireScanButton( load );
		load();

		function load() {
			api( '/scans?status=COMPLETED&per_page=20' ).then( function ( result ) {
				var tbody = $( '#ch-history-tbody' );

				if ( ! result.items.length ) {
					tbody.innerHTML = '<tr><td colspan="6" class="ch-empty">' + esc( STR.noCompletedScans || 'No completed scans yet.' ) + '</td></tr>';
					return;
				}

				tbody.innerHTML = result.items.map( function ( scan ) {
					var status = DASHBOARD_STATUS[ scan.overall_status ] || { cls: '', label: scan.overall_status || '—' };
					var score = null === scan.score ? '—' : Math.round( scan.score ) + ' / 100';

					return '<tr>' +
						'<td>' + esc( formatAbsolute( scan.completed_at ) ) + '</td>' +
						'<td>' + esc( score ) + '</td>' +
						'<td><span class="ch-status-pill ' + esc( status.cls ) + '" style="margin:0">' + esc( status.label ) + '</span></td>' +
						'<td>' + esc( scan.issue_count ) + '</td>' +
						'<td>' + esc( formatDuration( scan.duration_ms ) ) + '</td>' +
						'<td><div class="ch-export-actions ch-export-actions--table">' + exportLinksHtml( scan.scan_id ) + '</div></td>' +
						'</tr>';
				} ).join( '' );
			} ).catch( function ( err ) {
				showError( err.message );
			} );
		}
	}

	// ---------------------------------------------------------------------
	// Settings
	// ---------------------------------------------------------------------

	function initSettings() {
		var retentionInput = $( '#ch-setting-retention' );
		var emailToggle = $( '#ch-setting-email-toggle' );
		var deleteToggle = $( '#ch-setting-delete-toggle' );
		var alertTo = $( '#ch-setting-alert-to' );
		var alertCc = $( '#ch-setting-alert-cc' );
		var digestSelect = $( '#ch-setting-digest' );
		var quietToggle = $( '#ch-setting-quiet-toggle' );
		var recipientNote = $( '#ch-recipient-note' );
		var saveBtn = $( '#ch-settings-save' );
		var savedMsg = $( '#ch-settings-saved-msg' );

		api( '/settings' ).then( function ( settings ) {
			retentionInput.value = settings.retention_days;
			emailToggle.classList.toggle( 'on', !! settings.email_on_critical_issue );
			deleteToggle.classList.toggle( 'on', !! settings.delete_data_on_uninstall );
			alertTo.value = settings.alert_to || '';
			alertCc.value = settings.alert_cc || '';
			if ( digestSelect && settings.digest_frequency ) {
				digestSelect.value = settings.digest_frequency;
			}
			if ( quietToggle ) {
				quietToggle.classList.toggle( 'on', !! settings.quiet_alert );
			}
		} ).catch( function ( err ) {
			showError( err.message );
		} );

		[ emailToggle, deleteToggle, quietToggle ].forEach( function ( toggle ) {
			if ( ! toggle ) {
				return;
			}
			toggle.addEventListener( 'click', function () {
				toggle.classList.toggle( 'on' );
			} );
		} );

		saveBtn.addEventListener( 'click', function () {
			showError( '' );
			savedMsg.style.display = 'none';
			saveBtn.disabled = true;

			api( '/settings', {
				method: 'PUT',
				body: {
					retention_days: parseInt( retentionInput.value, 10 ) || 90,
					email_on_critical_issue: emailToggle.classList.contains( 'on' ),
					delete_data_on_uninstall: deleteToggle.classList.contains( 'on' ),
					alert_to: alertTo.value,
					alert_cc: alertCc.value,
					digest_frequency: digestSelect ? digestSelect.value : 'weekly',
					quiet_alert: quietToggle ? quietToggle.classList.contains( 'on' ) : true
				}
			} ).then( function ( settings ) {
				retentionInput.value = settings.retention_days;
				alertTo.value = settings.alert_to || '';
				alertCc.value = settings.alert_cc || '';
				if ( settings.rejected && settings.rejected.length ) {
					recipientNote.textContent = ( STR.recipientsRemoved || 'These entries were not saved (invalid, or over the limit of 5): ' ) + settings.rejected.join( ', ' );
					recipientNote.style.display = '';
				} else {
					recipientNote.style.display = 'none';
				}
				saveBtn.disabled = false;
				savedMsg.style.display = '';
			} ).catch( function ( err ) {
				saveBtn.disabled = false;
				showError( err.message );
			} );
		} );

		var reportBtn = $( '#ch-send-report-btn' );
		var reportResult = $( '#ch-send-report-result' );

		if ( reportBtn ) {
			reportBtn.addEventListener( 'click', function () {
				reportResult.style.display = 'none';
				reportBtn.disabled = true;
				reportBtn.textContent = STR.sendingTestEmail || 'Sending…';

				api( '/settings/send-report', { method: 'POST' } ).then( function ( result ) {
					reportBtn.disabled = false;
					reportBtn.textContent = STR.sendReportNow || 'Send me this report now';
					reportResult.className = 'ch-test-email-result ' + ( result.sent ? 'success' : 'failure' );
					reportResult.textContent = result.message;
					reportResult.style.display = '';
				} ).catch( function ( err ) {
					reportBtn.disabled = false;
					reportBtn.textContent = STR.sendReportNow || 'Send me this report now';
					reportResult.className = 'ch-test-email-result failure';
					reportResult.textContent = err.message;
					reportResult.style.display = '';
				} );
			} );
		}

		var testEmailBtn = $( '#ch-test-email-btn' );
		var testEmailResult = $( '#ch-test-email-result' );

		if ( testEmailBtn ) {
			testEmailBtn.addEventListener( 'click', function () {
				testEmailResult.style.display = 'none';
				testEmailBtn.disabled = true;
				testEmailBtn.textContent = STR.sendingTestEmail || 'Sending…';

				api( '/settings/test-email', { method: 'POST' } ).then( function ( result ) {
					testEmailBtn.disabled = false;
					testEmailBtn.textContent = STR.sendTestEmail || 'Send test email';

					// The message itself is already a full, translated
					// sentence from the server (it needs to describe the
					// specific mail-transport failure when there is one,
					// which isn't something a client-side string table can
					// usefully pre-write) — this just decides the color.
					testEmailResult.className = 'ch-test-email-result ' + ( result.sent ? 'success' : 'failure' );
					testEmailResult.textContent = result.message;
					testEmailResult.style.display = '';
				} ).catch( function ( err ) {
					testEmailBtn.disabled = false;
					testEmailBtn.textContent = STR.sendTestEmail || 'Send test email';
					testEmailResult.className = 'ch-test-email-result failure';
					testEmailResult.textContent = err.message;
					testEmailResult.style.display = '';
				} );
			} );
		}
	}

	// ---------------------------------------------------------------------
	// Post-scan "monitor continuously" note (Overview only). The server only
	// renders it for users who may see it; it stays hidden until a completed
	// scan's results are on the page, and Dismiss is remembered per user.
	// ---------------------------------------------------------------------

	function showUpsellNote() {
		var note = $( '#ch-upsell-note' );

		if ( note ) {
			note.hidden = false;
		}
	}

	function initUpsellNote() {
		var form = $( '#ch-upsell-dismiss-form' );

		if ( ! form ) {
			return;
		}

		// Without JavaScript the form posts normally, saves the choice and reloads the Overview.
		// With JavaScript the same POST is sent quietly and the note just disappears.
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();

			var note = $( '#ch-upsell-note' );

			if ( note ) {
				note.hidden = true;
			}

			if ( window.fetch && window.FormData ) {
				window.fetch( form.action, { method: 'POST', body: new window.FormData( form ), credentials: 'same-origin' } ).catch( function () {} );
			}
		} );
	}

	// ---------------------------------------------------------------------
	// Boot — dispatch based on which page's markup is present.
	// ---------------------------------------------------------------------

	document.addEventListener( 'DOMContentLoaded', function () {
		if ( ! CFG.restRoot ) {
			return;
		}

		// Overview's "View all issues" / priority-issue links need the
		// Issues page URL. Every WP admin page (including this one) is
		// served from admin.php?page=..., so swapping just the page param
		// is enough — no need to hardcode the full admin path.
		CFG.issuesUrl = window.location.pathname + '?page=kodenzo-ch-issues';

		if ( $( '#ch-page-overview' ) ) {
			initOverview();
		} else if ( $( '#ch-page-diagnostics' ) ) {
			initDiagnostics();
		} else if ( $( '#ch-page-issues' ) ) {
			initIssues();
		} else if ( $( '#ch-page-history' ) ) {
			initHistory();
		} else if ( $( '#ch-page-settings' ) ) {
			initSettings();
		}
	} );
} )();
