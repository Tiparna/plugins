const BUTTON = 'tiparna_qrwc_request';

// Lets customers change what they request without a new page, by the same form that works without this script.
const start = ( root: HTMLElement, form: HTMLFormElement ): void => {
	let isLive = true;
	let pending = 0;
	let queue: Promise< boolean > = Promise.resolve( true );

	// Keeps what was typed while the answer was on its way, and the keyboard where it was.
	const showAnswer = ( html: string, sent: FormData ): boolean => {
		const page = new DOMParser().parseFromString( html, 'text/html' );
		const active = root.ownerDocument.activeElement;
		root.querySelectorAll< HTMLElement >( '[data-region]' ).forEach(
			( region ) => {
				const next = page.querySelector(
					`.tiparna-quote-requests [data-region="${ region.dataset.region }"]`
				);
				if ( ! next ) {
					throw new Error( 'The answer does not hold the request.' );
				}

				region.replaceWith( next );
			}
		);

		if ( active && ! active.isConnected ) {
			const field = root.querySelector< HTMLElement >(
				active instanceof HTMLInputElement
					? `input[name="${ active.name }"]`
					: `button[value="${ active.getAttribute( 'value' ) }"]`
			);
			(
				field ??
				root.querySelector< HTMLElement >( '[data-region="items"]' )
			)?.focus();
			if (
				field instanceof HTMLInputElement &&
				active instanceof HTMLInputElement &&
				active.value !== sent.get( active.name )
			) {
				field.value = active.value;
				field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		}

		const problem = root.querySelector(
			'[data-region="notices"] [role="alert"]'
		);
		problem?.scrollIntoView( { block: 'nearest' } );

		return ! problem;
	};

	// Changes go one after the other, and only the last one's answer shows, so that an older one never undoes a newer.
	const change = ( action: string ): void => {
		const body = new FormData( form );
		body.set( BUTTON, action );
		pending++;
		form.ariaBusy = 'true';
		queue = queue.then( async () => {
			if ( ! isLive ) {
				return false;
			}

			try {
				const response = await fetch( window.location.href, {
					method: 'POST',
					headers: { Accept: 'application/json' },
					body,
				} );
				const { html } = ( await response.json() ) as { html: string };
				pending--;
				if ( pending > 0 ) {
					return true;
				}

				form.ariaBusy = null;
				return showAnswer( html, body );
			} catch {
				// The browser sends the form itself, and says what is wrong.
				isLive = false;
				form.ariaBusy = null;
				form.requestSubmit(
					form.querySelector< HTMLButtonElement >(
						`button[value="${ action }"]`
					)
				);
				return false;
			}
		} );
	};

	form.classList.add( 'tiparna-quote-requests__request--live' );
	form.addEventListener( 'change', ( event ) => {
		if (
			isLive &&
			event.target instanceof HTMLInputElement &&
			event.target.name.startsWith( 'cart[' )
		) {
			change( 'update' );
		}
	} );
	form.addEventListener( 'submit', ( event ) => {
		const button = event.submitter;
		if ( ! isLive || ! ( button instanceof HTMLButtonElement ) ) {
			return;
		}

		if ( button.value !== 'send' ) {
			event.preventDefault();
			change( button.value );
		} else if ( pending > 0 ) {
			event.preventDefault();
			void queue.then( ( isFine ) => {
				if ( isFine ) {
					form.requestSubmit( button );
				}
			} );
		}
	} );
};

document
	.querySelectorAll< HTMLFormElement >( '.tiparna-quote-requests__request' )
	.forEach( ( form ) => {
		const root = form.closest< HTMLElement >( '.tiparna-quote-requests' );
		if ( root ) {
			start( root, form );
		}
	} );
