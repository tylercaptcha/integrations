/* Tyler Captcha administration: switches saved at once, secret shown on demand, key check, copy buttons. */
( function () {
	'use strict';
	var config = window.tylerCaptchaAdmin || {};

	// Forms: a switch saves at once (the Save button stays for browsers without JavaScript)
	document.querySelectorAll( 'form[data-autosubmit]' ).forEach( function ( form ) {
		form.classList.add( 'is-auto' );
		form.addEventListener( 'change', function ( event ) {
			if ( event.target.matches( 'input[type=checkbox]' ) ) {
				event.target.closest( '.tyler-card' ).classList.toggle( 'is-off', ! event.target.checked );
				HTMLFormElement.prototype.submit.call( form );   // form.submit is the Save button, named "submit"
			}
		} );
	} );

	// Secret: show or hide what is typed
	document.querySelectorAll( '.tyler-reveal' ).forEach( function ( button ) {
		var input = document.getElementById( button.getAttribute( 'aria-controls' ) );
		button.addEventListener( 'click', function () {
			var shown = 'text' === input.type;
			input.type = shown ? 'password' : 'text';
			button.setAttribute( 'aria-pressed', String( ! shown ) );
			button.querySelector( '.dashicons' ).className = 'dashicons ' + ( shown ? 'dashicons-visibility' : 'dashicons-hidden' );
			button.querySelector( '.tyler-reveal__text' ).textContent = shown ? config.show : config.hide;
		} );
	} );

	// Check the connection: the keys typed, or the saved ones, without saving
	var test = document.getElementById( 'tyler-test' );
	if ( test ) {
		var result = document.querySelector( '.tyler-test-result' );
		var show = function ( type, message ) {
			result.className = 'tyler-test-result' + ( type ? ' is-' + type : '' );
			result.textContent = message;
		};
		test.addEventListener( 'click', function () {
			var body = new FormData();
			body.append( 'action', 'tyler_captcha_test' );
			body.append( '_ajax_nonce', config.nonce );
			[ 'site_key', 'secret' ].forEach( function ( name ) {
				var input = document.getElementById( 'tyler-' + name.replace( '_', '-' ) );
				if ( input && ! input.disabled ) {
					body.append( name, input.value.trim() );
				}
			} );
			test.disabled = true;
			show( '', config.testing );
			fetch( config.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
				.then( function ( response ) { return response.json(); } )
				.then( function ( answer ) {
					if ( ! answer || ! answer.success ) {
						throw new Error( 'refused' );
					}
					show( answer.data.type, answer.data.message );
				} )
				.catch( function () { show( 'error', config.failed ); } )
				.then( function () { test.disabled = false; } );
		} );
	}

	// Copy buttons
	document.querySelectorAll( '[data-copy]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			if ( ! navigator.clipboard ) {
				return;
			}
			navigator.clipboard.writeText( button.getAttribute( 'data-copy' ) ).then( function () {
				var label = button.textContent;
				button.textContent = config.copied;
				setTimeout( function () { button.textContent = label; }, 1500 );
			} );
		} );
	} );
}() );
