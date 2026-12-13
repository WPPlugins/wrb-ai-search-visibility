/* AI Search for WooCommerce — dashboard animations + live refresh */
( function () {
	'use strict';

	function animateCount( el, to, ms ) {
		to = parseInt( to, 10 ) || 0;
		var from = parseInt( el.getAttribute( 'data-from' ) || '0', 10 );
		if ( from === to ) {
			el.textContent = to.toLocaleString();
			return;
		}
		var start = null;
		ms = ms || 900;
		function step( t ) {
			if ( ! start ) { start = t; }
			var p = Math.min( 1, ( t - start ) / ms );
			var eased = 1 - Math.pow( 1 - p, 3 );
			var val = Math.round( from + ( to - from ) * eased );
			el.textContent = val.toLocaleString();
			if ( p < 1 ) { requestAnimationFrame( step ); }
			else { el.setAttribute( 'data-from', to ); }
		}
		requestAnimationFrame( step );
	}

	function countUpAll() {
		var els = document.querySelectorAll( '.aisfw [data-count]' );
		els.forEach( function ( el ) {
			animateCount( el, el.getAttribute( 'data-count' ) );
		} );
	}

	function growBars() {
		var svg = document.querySelector( '.aisfw-chart' );
		if ( svg ) { svg.classList.add( 'is-grown' ); }
		var donut = document.querySelector( '.aisfw-donut' );
		if ( donut ) { donut.classList.add( 'is-grown' ); }
	}

	function pulse( el ) {
		if ( ! el ) { return; }
		el.classList.remove( 'aisfw-bump' );
		// reflow to restart the animation
		void el.offsetWidth;
		el.classList.add( 'aisfw-bump' );
	}

	function live() {
		if ( typeof aisfwLive === 'undefined' ) { return; }
		var body = new FormData();
		body.append( 'action', 'aisfw_live' );
		body.append( 'nonce', aisfwLive.nonce );
		fetch( aisfwLive.url, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res || ! res.success ) { return; }
				var d = res.data;
				var today = document.getElementById( 'aisfwToday' );
				if ( today ) {
					var prev = parseInt( today.getAttribute( 'data-count' ) || '0', 10 );
					if ( d.today !== prev ) {
						today.setAttribute( 'data-count', d.today );
						animateCount( today, d.today, 600 );
						if ( d.today > prev ) { pulse( today.closest( '.aisfw-stat' ) ); }
					}
				}
			} )
			.catch( function () {} );
	}

	function init() {
		countUpAll();
		setTimeout( growBars, 60 );
		// Refresh the live "today" number periodically.
		if ( typeof aisfwLive !== 'undefined' ) {
			setInterval( live, 15000 );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
