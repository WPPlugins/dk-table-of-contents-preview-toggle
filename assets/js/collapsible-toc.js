/**
 * DK Table of Contents Preview Toggle: toggle script.
 *
 * The collapsed state comes from inline CSS at first paint, so nothing here
 * runs before the TOC is drawn and nothing here changes layout on load.
 * Built to survive caching and optimization plugins:
 * - plain ES5, no dependencies, no globals except a double-load guard;
 * - safe to defer, delay until interaction, combine, minify or have
 *   Cloudflare Rocket Loader rewrite (works before or after DOMContentLoaded);
 * - delegated listeners on document, so TOCs are found when used rather than
 *   at load (native buttons turn Enter and Space into clicks);
 * - on a touch screen, the first tap on a collapsed list expands it and does
 *   not follow a heading link (the synthetic click is cancelled). The next
 *   tap follows the heading. Mouse clicks still follow headings immediately;
 * - no layout reads on click or tap: the toggle only flips a class,
 *   aria-expanded and the nav's max-height.
 */
;( function ( w, d ) {
	'use strict';

	if ( w.dknmCtocLoaded ) {
		return;
	}
	w.dknmCtocLoaded = true;

	var ROOT = '.dknm-ctoc';
	var TOGGLE = '[data-dknm-ctoc-toggle]';
	var OPEN = 'dknm-ctoc--open';
	var SHORT = 'dknm-ctoc--short';
	var TAP_SLOP = 10;

	function closest( el, selector ) {
		while ( el && el.nodeType === 1 ) {
			if ( ( el.matches || el.msMatchesSelector || el.webkitMatchesSelector ).call( el, selector ) ) {
				return el;
			}
			el = el.parentNode;
		}
		return null;
	}

	function targetElement( event ) {
		var el = event && event.target;
		if ( ! el ) {
			return null;
		}
		return el.nodeType === 1 ? el : el.parentNode;
	}

	function hasClass( el, name ) {
		return ( ' ' + el.className + ' ' ).indexOf( ' ' + name + ' ' ) > -1;
	}

	function setClass( el, name, on ) {
		if ( on ) {
			el.classList.add( name );
		} else {
			el.classList.remove( name );
		}
	}

	// The open and short states are also written as inline styles on the nav,
	// so the toggle keeps working even if a "remove unused CSS" feature strips
	// the state rules (their classes are not in the HTML when it is scanned).
	var OPEN_HEIGHT = w.CSS && w.CSS.supports && w.CSS.supports( 'interpolate-size', 'allow-keywords' ) ? 'max-content' : 'none';

	function uncap( toc, on, height ) {
		var nav = toc.querySelector( 'nav' );
		if ( ! nav ) {
			return;
		}
		var s = nav.style;
		s.maxHeight = on ? height || OPEN_HEIGHT : '';
		s.webkitMaskImage = on ? 'none' : '';
		s.maskImage = on ? 'none' : '';
	}

	function toggleFor( toc ) {
		return toc.querySelector( TOGGLE );
	}

	function setOpen( toc, open ) {
		setClass( toc, OPEN, open );
		uncap( toc, open );
		var btn = toggleFor( toc );
		if ( btn ) {
			btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		}
	}

	// Keyboard focus inside the list already uncaps it in CSS. Treat that as
	// open so a following tap activates the heading instead of swallowing it.
	function focusOpened( toc ) {
		try {
			return !! toc.querySelector( 'nav a:focus-visible' );
		} catch ( err ) {
			return false;
		}
	}

	function isCollapsed( toc ) {
		return !! ( toc && ! hasClass( toc, OPEN ) && ! hasClass( toc, SHORT ) && ! focusOpened( toc ) );
	}

	function insideNav( toc, el ) {
		var nav = toc && el ? toc.querySelector( 'nav' ) : null;
		return !! ( nav && nav.contains( el ) );
	}

	function modified( event ) {
		return event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;
	}

	// A list that already fits the peek height needs no control. Read sizes
	// only inside ResizeObserver callbacks, after layout, so it never forces a
	// synchronous layout. Removing the cap from a list that fits changes no
	// height, so this cannot shift layout either.
	function watch( toc ) {
		if ( toc.getAttribute( 'data-dknm-ctoc-ready' ) ) {
			return;
		}
		toc.setAttribute( 'data-dknm-ctoc-ready', '1' );

		var nav = toc.querySelector( 'nav' );
		var peek = parseFloat( toc.getAttribute( 'data-dknm-ctoc' ) ) || 120;
		if ( ! nav || ! w.ResizeObserver ) {
			return;
		}
		var observer = new w.ResizeObserver( function () {
			if ( hasClass( toc, OPEN ) || hasClass( toc, SHORT ) ) {
				return;
			}
			// Skip while something else uncaps the list (keyboard focus inside).
			if ( w.getComputedStyle( nav ).maxHeight === 'none' ) {
				return;
			}
			var fits = nav.scrollHeight <= peek + 1;
			if ( ! fits ) {
				return;
			}
			setClass( toc, SHORT, true );
			uncap( toc, true, 'none' );
			observer.disconnect();
			var btn = toggleFor( toc );
			if ( btn ) {
				btn.setAttribute( 'aria-expanded', 'true' );
			}
		} );
		observer.observe( nav );
		if ( nav.firstElementChild ) {
			observer.observe( nav.firstElementChild );
		}
	}

	function expand( toc ) {
		watch( toc );
		setOpen( toc, true );
	}

	function init() {
		var tocs = d.querySelectorAll( ROOT );
		for ( var i = 0; i < tocs.length; i++ ) {
			watch( tocs[ i ] );
		}
	}

	// Touch gesture state. Touch listeners are passive except touchend, which
	// has to cancel the synthetic click. A finger scroll (movement past the
	// slop) does not expand the list. blockClickAt suppresses the synthetic
	// click if the browser still emits it. A later tap that does not expand
	// clears it on touchend, before that tap's own click, so the second tap
	// can follow a heading.
	var tracking = false;
	var moved = false;
	var startX = 0;
	var startY = 0;
	var blockClickAt = 0;

	function listen( type, fn, passive ) {
		try {
			d.addEventListener( type, fn, { capture: true, passive: passive } );
		} catch ( err ) {
			d.addEventListener( type, fn, true );
		}
	}

	listen( 'touchstart', function ( event ) {
		tracking = false;
		moved = false;
		if ( ! event.touches || event.touches.length !== 1 || modified( event ) ) {
			return;
		}
		var el = targetElement( event );
		var toc = closest( el, ROOT );
		if ( ! isCollapsed( toc ) || closest( el, TOGGLE ) || ! insideNav( toc, el ) ) {
			return;
		}
		// A link that already has focus was reached from the keyboard or a
		// screen reader. Let this activation follow it.
		var link = closest( el, 'a' );
		if ( link && d.activeElement === link ) {
			return;
		}
		tracking = true;
		startX = event.touches[ 0 ].clientX;
		startY = event.touches[ 0 ].clientY;
	}, true );

	listen( 'touchmove', function ( event ) {
		if ( ! tracking || moved || ! event.touches || ! event.touches[ 0 ] ) {
			return;
		}
		if ( Math.abs( event.touches[ 0 ].clientX - startX ) > TAP_SLOP || Math.abs( event.touches[ 0 ].clientY - startY ) > TAP_SLOP ) {
			moved = true;
		}
	}, true );

	listen( 'touchcancel', function () {
		tracking = false;
		moved = false;
		blockClickAt = 0;
	}, true );

	listen( 'touchend', function ( event ) {
		if ( ! tracking || moved ) {
			var scrolled = moved;
			tracking = false;
			moved = false;
			// A tap that did not expand (the list is already open, or the tap
			// was the title button). Drop a suppress left by a cancelled click
			// before this tap's click so the heading can be followed. A scroll
			// does not do this: its touchend can land before the expand tap's
			// synthetic click, and that click must stay cancelled.
			if ( ! scrolled ) {
				blockClickAt = 0;
			}
			return;
		}
		tracking = false;
		if ( event.touches && event.touches.length !== 0 ) {
			return;
		}
		var el = targetElement( event );
		var toc = closest( el, ROOT );
		if ( ! isCollapsed( toc ) || closest( el, TOGGLE ) || ! insideNav( toc, el ) ) {
			return;
		}
		expand( toc );
		// Cancel the synthetic click. Some phones also delay that click until a
		// second tap when a heading link has a :hover style; swallowing this
		// gesture leaves the next tap free to follow the heading.
		blockClickAt = Date.now();
		event.stopPropagation();
		if ( event.cancelable ) {
			event.preventDefault();
		}
	}, false );

	// True when this click is a finger tap on a phone or tablet, not a mouse
	// click and not a keyboard activation (detail 0). Desktop mice keep
	// following heading links on the first click.
	function isTouchClick( event ) {
		if ( ! event || event.detail === 0 || modified( event ) || ( event.button && event.button !== 0 ) ) {
			return false;
		}
		var caps = event.sourceCapabilities;
		if ( caps && caps.firesTouchEvents ) {
			return true;
		}
		return !! ( w.matchMedia && w.matchMedia( '(hover: none)' ).matches );
	}

	function swallowLinkClick( event, el ) {
		if ( closest( el, 'a' ) && closest( el, ROOT ) && ! closest( el, TOGGLE ) ) {
			event.preventDefault();
			event.stopPropagation();
			return true;
		}
		return false;
	}

	// Capture so a cancelled heading tap never reaches a smooth-scroll handler
	// on the link. The title button is handled separately, on the bubble, so
	// Enter and Space keep the same toggle path as a mouse click.
	d.addEventListener( 'click', function ( event ) {
		var el = targetElement( event );
		if ( blockClickAt ) {
			var pending = Date.now() - blockClickAt < 1000;
			blockClickAt = 0;
			if ( pending && swallowLinkClick( event, el ) ) {
				return;
			}
		}

		var wrap = closest( el, ROOT );
		if ( ! wrap || closest( el, TOGGLE ) || ! isCollapsed( wrap ) || ! insideNav( wrap, el ) || ! isTouchClick( event ) ) {
			return;
		}
		// Click arrived without a touchend (a delayed script, or a phone that
		// only reported the click). Expand, and don't follow the heading.
		event.preventDefault();
		event.stopPropagation();
		expand( wrap );
	}, true );

	d.addEventListener( 'click', function ( event ) {
		var btn = closest( targetElement( event ), TOGGLE );
		if ( ! btn ) {
			return;
		}
		var toc = closest( btn, ROOT );
		if ( ! toc || hasClass( toc, SHORT ) ) {
			return;
		}
		watch( toc );
		setOpen( toc, ! hasClass( toc, OPEN ) );
	} );

	if ( d.readyState === 'loading' ) {
		d.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}( window, document ) );
