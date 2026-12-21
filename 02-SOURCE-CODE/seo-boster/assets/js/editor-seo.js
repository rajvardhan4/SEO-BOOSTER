/**
 * SEO Boster: Areas We Serve pages keep their text in ACF fields, which Yoast SEO and
 * Rank Math do not read. This gives both of them the same text, headings, links and image
 * alt text that the page shows, so their content checks (word count, keyphrase, links) are right.
 * Reads the ACF boxes live, so the score follows edits before saving.
 */
( function () {
	'use strict';
	var cfg = window.seobEditorSeo;
	if ( ! cfg || ! cfg.fields ) {
		return;
	}

	function esc( s ) {
		return String( s || '' ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /"/g, '&quot;' );
	}

	// Current value of one ACF field: the box on the screen, else the saved value.
	function val( name ) {
		var box = document.querySelector( '.acf-field[data-name="' + name + '"]' );
		if ( box ) {
			var ta = box.querySelector( 'textarea.wp-editor-area' );
			if ( ta && window.tinymce && window.tinymce.get( ta.id ) && ! window.tinymce.get( ta.id ).isHidden() ) {
				return window.tinymce.get( ta.id ).getContent();
			}
			var input = box.querySelector( 'textarea, input[type="text"], input[type="url"]' );
			if ( input ) {
				return input.value;
			}
		}
		return cfg.saved[ name ] || '';
	}

	function html() {
		var out = '';
		cfg.fields.forEach( function ( f ) {
			var v = f.type === 'image' ? ( cfg.images[ f.name ] || '' ) : val( f.name );
			if ( ! v ) {
				return;
			}
			if ( f.type === 'heading' ) {
				out += '<h2>' + esc( v ) + '</h2>';
			} else if ( f.type === 'sub' ) {
				out += '<h3>' + esc( v ) + '</h3>';
			} else if ( f.type === 'text' ) {
				out += /<\w/.test( v ) ? v : '<p>' + esc( v ) + '</p>';
			} else if ( f.type === 'link' ) {
				out += '<p><a href="' + esc( v ) + '">' + esc( f.label ) + '</a></p>';
			} else if ( f.type === 'image' ) {
				var alt = f.alt ? val( f.alt ) : '';
				out += '<img src="' + esc( v ) + '" alt="' + esc( alt ) + '">';
			}
		} );
		return out;
	}

	// Yoast SEO.
	function yoast() {
		if ( ! window.YoastSEO || ! window.YoastSEO.app || ! window.YoastSEO.app.registerPlugin ) {
			return false;
		}
		window.YoastSEO.app.registerPlugin( 'seoBoster', { status: 'ready' } );
		window.YoastSEO.app.registerModification( 'content', function ( content ) {
			return ( content || '' ) + html();
		}, 'seoBoster', 5 );
		return true;
	}

	// Rank Math.
	function rankMath() {
		if ( ! window.wp || ! window.wp.hooks || ! window.rankMathEditor ) {
			return false;
		}
		window.wp.hooks.addFilter( 'rank_math_content', 'seo-boster', function ( content ) {
			return ( content || '' ) + html();
		} );
		window.rankMathEditor.refresh( 'content' );
		return true;
	}

	var refresh = function () {
		if ( window.YoastSEO && window.YoastSEO.app && window.YoastSEO.app.pluginReloaded ) {
			window.YoastSEO.app.pluginReloaded( 'seoBoster' );
		}
		if ( window.rankMathEditor ) {
			window.rankMathEditor.refresh( 'content' );
		}
	};
	var timer;
	document.addEventListener( 'input', function ( e ) {
		if ( e.target.closest && e.target.closest( '.acf-field' ) ) {
			clearTimeout( timer );
			timer = setTimeout( refresh, 800 );
		}
	} );

	// Start only after the page and the SEO plugin have fully loaded their own data.
	var tries = 0, done = { y: false, r: false };
	function start() {
		done.y = done.y || yoast();
		done.r = done.r || rankMath();
		if ( done.y || done.r ) {
			refresh();
		} else if ( ++tries < 60 ) {
			setTimeout( start, 500 );
		}
	}
	if ( document.readyState === 'complete' ) {
		setTimeout( start, 1500 );
	} else {
		window.addEventListener( 'load', function () {
			setTimeout( start, 1500 );
		} );
	}
}() );
