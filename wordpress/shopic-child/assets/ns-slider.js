/**
 * Homepage promo slider.
 *
 * The markup and the styling stay in the Elementor template ("HeaderBuilder 1"),
 * so slides are still edited there. Only the behaviour lives here, where it can
 * be read, reviewed and rolled back.
 *
 * Written against the original inline version, keeping its approach - clone the
 * first and last slide so the loop has no seam - and fixing what it got wrong:
 *
 *   - transitionend was unguarded. 16 elements inside the track have their own
 *     transitions (the .ns-btn links, the images), and every one of those
 *     bubbles a transitionend up to the track. Hovering a button therefore
 *     cleared the "mid-animation" flag early and ran the clone check. Now the
 *     handler ignores anything that is not the track's own transform.
 *   - no touch. The arrows were the only way to move it, on a site whose
 *     traffic is mostly phones.
 *   - cloning copied the ids inside a slide, so the page held duplicates.
 *   - the clones were reachable by keyboard and read out by screen readers.
 *   - nothing was labelled: the arrows announce as the glyphs they contain.
 *   - it auto-advanced regardless of prefers-reduced-motion, kept running in a
 *     hidden tab, and paused for the mouse but never for the keyboard.
 *   - it threw if the markup was absent, instead of doing nothing.
 */
( function () {
	'use strict';

	var AUTOPLAY_MS = 3500;
	var SLIDE_MS = 500;
	var SWIPE_MIN = 40;        // px of travel before a flick counts at all
	var AXIS_LOCK = 8;         // px before deciding a drag is horizontal
	var COMMIT_FRACTION = 0.15; // of the container's width, to change slide
	var FLICK_SPEED = 0.5;     // px per ms that counts as a flick

	function init() {
		var container = document.querySelector( '.ns-slider-container' );
		var track = document.getElementById( 'nsSliderTrack' );
		if ( ! container || ! track ) {
			return;
		}

		// The template used to carry its own copy of this script. If that copy
		// is still in the page it has already cloned the slides, so stand down
		// rather than cloning them again - this makes the order of the swap
		// harmless either way round.
		if ( document.getElementById( 'first-clone' ) || track.getAttribute( 'data-ns-ready' ) ) {
			return;
		}
		track.setAttribute( 'data-ns-ready', '1' );

		var slides = Array.prototype.slice.call( track.querySelectorAll( '.ns-slide' ) );
		var total = slides.length;
		if ( total < 2 ) {
			return;
		}

		var prevBtn = document.getElementById( 'nsPrevBtn' );
		var nextBtn = document.getElementById( 'nsNextBtn' );
		var motionOK = ! ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
		var stepMs = motionOK ? SLIDE_MS : 0;

		// A clone is decoration: it must not duplicate ids, take focus, or be
		// announced, or the page reads every promotion twice.
		function hideFromAssistiveTech( node ) {
			node.removeAttribute( 'id' );
			var ids = node.querySelectorAll( '[id]' );
			var i;
			for ( i = 0; i < ids.length; i++ ) {
				ids[ i ].removeAttribute( 'id' );
			}
			var focusable = node.querySelectorAll( 'a, button, input, select, textarea, [tabindex]' );
			for ( i = 0; i < focusable.length; i++ ) {
				focusable[ i ].setAttribute( 'tabindex', '-1' );
			}
			node.setAttribute( 'aria-hidden', 'true' );
		}

		var firstClone = slides[ 0 ].cloneNode( true );
		var lastClone = slides[ total - 1 ].cloneNode( true );
		hideFromAssistiveTech( firstClone );
		hideFromAssistiveTech( lastClone );
		track.appendChild( firstClone );
		track.insertBefore( lastClone, track.firstChild );

		// Children are now [lastClone, 1..total, firstClone]; the real slides
		// are 1..total. Position is tracked by index rather than by reading ids
		// off the DOM, so a clone cannot be confused with the slide it copies.
		var index = 1;
		var busy = false;
		var settleTimer = null;

		function place() {
			track.style.transform = 'translateX(-' + ( index * 100 ) + '%)';
		}

		function jump() {
			track.style.transition = 'none';
			place();
			void track.offsetHeight; // force a reflow so the next move animates
		}

		function settle() {
			if ( settleTimer ) {
				window.clearTimeout( settleTimer );
				settleTimer = null;
			}
			if ( ! busy ) {
				return;
			}
			busy = false;
			if ( index > total ) {
				index = 1;
				jump();
			} else if ( index < 1 ) {
				index = total;
				jump();
			}
		}

		function go( delta ) {
			if ( busy ) {
				return;
			}
			busy = true;
			index += delta;
			updateDots();
			track.style.transition = stepMs ? ( 'transform ' + stepMs + 'ms ease-in-out' ) : 'none';
			place();
			// transitionend is the normal path; this is the backstop for when it
			// cannot fire at all, which is every move under reduced motion.
			settleTimer = window.setTimeout( settle, stepMs + 80 );
		}

		track.addEventListener( 'transitionend', function ( e ) {
			if ( e.target !== track || e.propertyName !== 'transform' ) {
				return;
			}
			settle();
		} );

		var timer = null;
		var held = false;     // pointer or keyboard focus is on the slider
		var dragging = false; // a finger or button is down on the track

		function stop() {
			if ( timer ) {
				window.clearInterval( timer );
				timer = null;
			}
		}

		function start() {
			stop();
			if ( ! motionOK || held || dragging || document.hidden ) {
				return;
			}
			timer = window.setInterval( function () {
				go( 1 );
			}, AUTOPLAY_MS );
		}

		function hold() {
			held = true;
			stop();
		}

		function release() {
			held = false;
			start();
		}

		// Restarts the clock so a manual move is not cut short - but start()
		// honours `held`, so using the arrows while hovering no longer sets the
		// thing rotating again under the pointer that paused it.
		function step( delta ) {
			go( delta );
			start();
		}

		// Dots: one per real slide, the current one stretched. They sit in the DOM
		// for every visitor but are only shown where the stylesheet asks for them
		// (ns-slider.css hides them by default), so adding them changes nothing
		// until a design opts in.
		var dots = [];
		var dotBar = document.createElement( 'div' );
		dotBar.className = 'ns-dots';
		dotBar.setAttribute( 'role', 'group' );
		dotBar.setAttribute( 'aria-label', 'Choose a slide' );
		function makeDot( n ) {
			var b = document.createElement( 'button' );
			b.className = 'ns-dot';
			b.setAttribute( 'type', 'button' );
			b.setAttribute( 'aria-label', 'Go to slide ' + ( n + 1 ) );
			b.addEventListener( 'click', function () {
				// A deliberate click should not be lost because a slide happens to
				// be mid-move: finish that move first, then go where asked.
				settle();
				step( ( n + 1 ) - index );
			} );
			dotBar.appendChild( b );
			dots.push( b );
		}
		for ( var n = 0; n < total; n++ ) {
			makeDot( n );
		}
		container.appendChild( dotBar );

		// Index runs 0 or total+1 while a clone is on show, so wrap it.
		function updateDots() {
			var current = ( ( ( index - 1 ) % total ) + total ) % total;
			for ( var i = 0; i < dots.length; i++ ) {
				if ( i === current ) {
					dots[ i ].classList.add( 'is-active' );
					dots[ i ].setAttribute( 'aria-current', 'true' );
				} else {
					dots[ i ].classList.remove( 'is-active' );
					dots[ i ].removeAttribute( 'aria-current' );
				}
			}
		}
		updateDots();

		if ( prevBtn ) {
			prevBtn.setAttribute( 'type', 'button' );
			prevBtn.setAttribute( 'aria-label', 'Previous slide' );
			prevBtn.addEventListener( 'click', function () {
				step( -1 );
			} );
		}
		if ( nextBtn ) {
			nextBtn.setAttribute( 'type', 'button' );
			nextBtn.setAttribute( 'aria-label', 'Next slide' );
			nextBtn.addEventListener( 'click', function () {
				step( 1 );
			} );
		}

		container.setAttribute( 'role', 'region' );
		container.setAttribute( 'aria-roledescription', 'carousel' );
		if ( ! container.getAttribute( 'aria-label' ) ) {
			container.setAttribute( 'aria-label', 'Promotions' );
		}
		// Announcing every automatic change would talk over the reader; it is
		// only worth announcing once rotation has stopped for them.
		track.setAttribute( 'aria-live', motionOK ? 'off' : 'polite' );

		container.addEventListener( 'mouseenter', hold );
		container.addEventListener( 'mouseleave', release );
		container.addEventListener( 'focusin', hold );
		container.addEventListener( 'focusout', release );
		document.addEventListener( 'visibilitychange', function () {
			if ( document.hidden ) {
				stop();
			} else {
				start();
			}
		} );

		container.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'ArrowRight' ) {
				step( 1 );
			} else if ( e.key === 'ArrowLeft' ) {
				step( -1 );
			}
		} );

		// Drag and swipe. The track follows the pointer during the gesture and
		// settles on release, which is what makes it read as a carousel rather
		// than two arrows with a shortcut.
		//
		// touch-action: pan-y keeps vertical scrolling with the browser and
		// hands horizontal gestures to us, so preventDefault below can stop
		// text selection and the browser's own image dragging without ever
		// blocking a scroll that happens to start on a slide.
		track.style.touchAction = 'pan-y';

		// Images and links are natively draggable, and a drag that starts on
		// one hands the gesture to the browser - you get a drag ghost instead
		// of a moving slide.
		var draggables = track.querySelectorAll( 'img, a' );
		for ( var d = 0; d < draggables.length; d++ ) {
			draggables[ d ].setAttribute( 'draggable', 'false' );
		}

		var startX = 0;
		var startY = 0;
		var startAt = 0;
		var dx = 0;
		var axis = '';
		var swiped = false;

		function endDrag() {
			dragging = false;
			axis = '';
			track.style.userSelect = '';
		}

		track.addEventListener( 'pointerdown', function ( e ) {
			if ( busy || ( e.pointerType === 'mouse' && e.button !== 0 ) ) {
				return;
			}
			dragging = true;
			axis = '';
			swiped = false;
			dx = 0;
			startX = e.clientX;
			startY = e.clientY;
			startAt = e.timeStamp;
			stop(); // hold the rotation while a finger is down
		} );

		window.addEventListener( 'pointermove', function ( e ) {
			if ( ! dragging ) {
				return;
			}
			var mx = e.clientX - startX;
			var my = e.clientY - startY;
			if ( ! axis ) {
				if ( Math.abs( mx ) < AXIS_LOCK && Math.abs( my ) < AXIS_LOCK ) {
					return;
				}
				// Decide once, and stay decided: a drifting thumb must not flip
				// a page scroll into a slide change halfway through.
				axis = Math.abs( mx ) > Math.abs( my ) ? 'x' : 'y';
				if ( axis === 'x' ) {
					track.style.transition = 'none';
					track.style.userSelect = 'none';
				}
			}
			if ( axis !== 'x' ) {
				return;
			}
			swiped = true;
			dx = mx;
			if ( e.cancelable ) {
				e.preventDefault();
			}
			// Percentage and pixels together: the slide position stays in the
			// same units as everywhere else, and the finger offset rides on top.
			track.style.transform = 'translateX(calc(-' + ( index * 100 ) + '% + ' + dx + 'px))';
		} );

		window.addEventListener( 'pointerup', function ( e ) {
			if ( ! dragging ) {
				return;
			}
			var wasHorizontal = ( axis === 'x' );
			endDrag();
			if ( ! wasHorizontal ) {
				start();
				return;
			}
			var width = container.clientWidth || 1;
			var elapsed = Math.max( 1, e.timeStamp - startAt );
			// Commit on distance OR on speed, so a quick flick counts even
			// though it never travels far.
			var far = Math.abs( dx ) > width * COMMIT_FRACTION;
			var flick = ( Math.abs( dx ) / elapsed ) > FLICK_SPEED && Math.abs( dx ) > SWIPE_MIN;
			if ( far || flick ) {
				step( dx < 0 ? 1 : -1 );
			} else {
				// Not far enough: animate back to where it started.
				track.style.transition = stepMs ? ( 'transform ' + stepMs + 'ms ease-in-out' ) : 'none';
				place();
				start();
			}
		} );

		window.addEventListener( 'pointercancel', function () {
			if ( ! dragging ) {
				return;
			}
			endDrag();
			track.style.transition = stepMs ? ( 'transform ' + stepMs + 'ms ease-in-out' ) : 'none';
			place();
			start();
		} );

		// Without this, a drag across a slide also follows the link under the
		// finger, so every swipe would open a product page.
		track.addEventListener( 'click', function ( e ) {
			if ( swiped ) {
				e.preventDefault();
				e.stopPropagation();
				swiped = false;
			}
		}, true );

		jump();
		start();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
