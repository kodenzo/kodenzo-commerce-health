/**
 * KODENZO Commerce Health — WordPress Admin → Dashboard widget.
 *
 * Only wires the widget's "Run scan" button. It reuses the same REST
 * endpoints (POST /scans, GET /scans/{id}) the existing Overview page
 * already uses (assets/js/dashboard.js) — no new scan mechanism, no
 * scan runs on load, and this file never runs on any page except the
 * WordPress Dashboard screen (see Dashboard_Widget::enqueue_assets()).
 */
( function () {
	'use strict';

	var CFG = window.KodenzoCHDashboardWidgetConfig || {};
	var STR = CFG.strings || {};

	var ACTIVE_SCAN_STATUSES = [ 'CREATED', 'QUEUED', 'INITIALIZING', 'RUNNING', 'FINALIZING' ];

	function api( path, opts ) {
		opts = opts || {};
		var headers = { 'X-WP-Nonce': CFG.nonce };

		var fetchOpts = {
			method: opts.method || 'GET',
			headers: headers,
			credentials: 'same-origin'
		};

		return fetch( CFG.restRoot + path, fetchOpts ).then( function ( res ) {
			return res.json().then( function ( body ) {
				if ( ! res.ok || false === ( body && body.success ) ) {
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

	function showError( widget, message ) {
		var el = widget.querySelector( '#kodenzo-ch-dashboard-widget-error' );

		if ( el ) {
			el.textContent = message || '';
		}
	}

	// Mirrors assets/js/dashboard.js's own formatAbsolute() exactly, so
	// the widget's "Last scan" reads in the visiting admin's browser
	// timezone — the same reference format/timezone the Overview page
	// uses — rather than the site's configured timezone that the PHP
	// template falls back to server-side (see dashboard-widget.php).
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

	function localizeLastScan() {
		var el = document.getElementById( 'kodenzo-ch-dashboard-widget-last-scan' );

		if ( ! el ) {
			return;
		}

		var iso = el.getAttribute( 'data-scanned-at' );
		var formatted = formatAbsolute( iso );

		if ( ! formatted ) {
			return;
		}

		el.textContent = ( STR.lastScanPrefix || 'Last scan: ' ) + formatted;
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		localizeLastScan();

		if ( ! CFG.restRoot ) {
			return;
		}

		var widget = document.getElementById( 'kodenzo-ch-dashboard-widget' );
		var btn    = document.getElementById( 'kodenzo-ch-dashboard-widget-scan-btn' );

		if ( ! widget || ! btn ) {
			return;
		}

		btn.addEventListener( 'click', function () {
			showError( widget, '' );
			btn.disabled = true;
			btn.textContent = STR.scanning || 'Scanning…';

			api( '/scans', { method: 'POST' } )
				.then( function ( created ) {
					poll( created.scan_id );
				} )
				.catch( function ( err ) {
					if ( err.code && 'SCAN_ALREADY_RUNNING' === err.code && err.details && err.details.scan_id ) {
						showError( widget, STR.scanRunning || err.message );
						poll( err.details.scan_id );
						return;
					}

					btn.disabled = false;
					btn.textContent = STR.scanStore || 'Run scan';
					showError( widget, err.message );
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

				if ( 'COMPLETED' === scan.status ) {
					// The widget itself is rendered server-side (PHP), so
					// rather than re-implementing its markup here in JS, a
					// reload re-renders it with the now-latest stored scan —
					// consistent with "the widget must consume one
					// normalized report object", not a second client-side
					// renderer.
					window.location.reload();
					return;
				}

				btn.disabled = false;
				btn.textContent = STR.scanStore || 'Run scan';
				showError( widget, STR.scanFailed || 'The scan did not complete successfully.' );
			} ).catch( function ( err ) {
				btn.disabled = false;
				btn.textContent = STR.scanStore || 'Run scan';
				showError( widget, err.message );
			} );
		}
	} );
}() );
