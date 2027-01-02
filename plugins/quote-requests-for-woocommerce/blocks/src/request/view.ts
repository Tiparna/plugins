const BUTTON = 'tiparna_qrwc_request';

// Keeps the fields for the quantities, since some themes put buttons around them, and gives back those whose quantity the customer has changed while the answer was on its way.
const keepQuantities = (
	root: HTMLElement,
	next: Element,
	sent: FormData
): HTMLInputElement[] =>
	Array.from(
		next.querySelectorAll< HTMLInputElement >( 'input[name^="cart["]' )
	).flatMap( ( answered ) => {
		const field = root.querySelector< HTMLInputElement >(
			`input[name="${ answered.name }"]`
		);
		const cell = field?.closest( 'td' );
		if (
			! field ||
			! cell ||
			field.type !== answered.type ||
			! sent.has( field.name )
		) {
			return [];
		}

		field.ariaLabel =
			answered.ariaLabel ?? answered.labels?.[ 0 ]?.textContent ?? null;
		answered.closest( 'td' )?.replaceWith( cell );
		field.min = answered.min;
		field.max = answered.max;
		field.step = answered.step;
		if ( field.value !== sent.get( field.name ) ) {
			return [ field ];
		}

		field.value = answered.value;
		return [];
	} );

// Shows the answer, gives the focus back, and returns whether the shop has nothing to tell the customer.
const showAnswer = (
	root: HTMLElement,
	page: Document,
	sent: FormData
): boolean => {
	const active = root.ownerDocument.activeElement;
	const changed: HTMLInputElement[] = [];
	root.querySelectorAll< HTMLElement >( '[data-region]' ).forEach(
		( region ) => {
			const next = page.querySelector(
				`.tiparna-quote-requests [data-region="${ region.dataset.region }"]`
			);
			if ( ! next ) {
				throw new Error( 'The answer does not hold the request.' );
			}

			changed.push( ...keepQuantities( root, next, sent ) );
			region.replaceWith( next );
		}
	);

	if (
		active instanceof HTMLElement &&
		active !== root.ownerDocument.activeElement
	) {
		const target = active.isConnected
			? active
			: ( root.querySelector< HTMLElement >(
					`button[value="${ active.getAttribute( 'value' ) }"]`
				) ??
				root.querySelector< HTMLElement >( '[data-region="items"]' ) );
		target?.focus();
	}

	changed.forEach( ( field ) =>
		field.dispatchEvent( new Event( 'change', { bubbles: true } ) )
	);

	const notices = root.querySelector( '[data-region="notices"]' );
	notices?.firstElementChild?.scrollIntoView( { block: 'nearest' } );

	return ! notices?.childElementCount;
};

// Lets customers change what they request without a new page, by the same form that works without this script.
const start = ( root: HTMLElement, form: HTMLFormElement ): void => {
	let isLive = true;
	let pending = 0;
	let queue: Promise< boolean > = Promise.resolve( true );
	const untold: Element[] = [];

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
				if ( ! response.ok ) {
					throw new Error( response.statusText );
				}

				const { html } = ( await response.json() ) as { html: string };
				const page = new DOMParser().parseFromString(
					html,
					'text/html'
				);
				const notices = page.querySelector( '[data-region="notices"]' );
				let isFine = true;
				pending--;
				if ( pending === 0 ) {
					form.ariaBusy = null;
					notices?.append( ...untold.splice( 0 ) ); // Above a refusal, they could push it off a small screen.
					isFine = showAnswer( root, page, body );
				}

				// Showing an answer sends what was typed meanwhile. The next answer repeats a refusal that still holds, but not what has left the request.
				if ( pending > 0 ) {
					untold.push(
						...( notices?.querySelectorAll(
							':scope > :not([role="alert"])'
						) ?? [] )
					);
				}

				return isFine;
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
	const onChange = ( { target }: { target: EventTarget | null } ): void => {
		if (
			isLive &&
			target instanceof HTMLInputElement &&
			target.name.startsWith( 'cart[' )
		) {
			change( 'update' );
		}
	};
	const { jQuery } = window as Window & {
		jQuery?: ( target: Element ) => {
			on: ( name: string, listener: typeof onChange ) => void;
		};
	};
	if ( jQuery ) {
		jQuery( form ).on( 'change', onChange ); // The buttons of some themes tell of their change through jQuery alone.
	} else {
		form.addEventListener( 'change', onChange );
	}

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
				// Without products, the form has no fingerprint to send.
				if ( isFine && form.elements.namedItem( 'request_hash' ) ) {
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
