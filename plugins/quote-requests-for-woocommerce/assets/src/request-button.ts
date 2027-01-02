import './request-button.scss';

// One after the other, because a visitor's first product starts the session that holds the next one.
let queue: Promise< void > = Promise.resolve();

const showMessages = ( button: HTMLButtonElement, html: string ): void => {
	const messages = document.createElement( 'div' );
	messages.className = 'tiparna-quote-requests-button__messages';
	messages.innerHTML = html;
	button.parentElement
		?.querySelector( '.tiparna-quote-requests-button__messages' )
		?.remove();
	button.after( messages );
};

const send = async (
	button: HTMLButtonElement,
	form: HTMLFormElement | null
): Promise< void > => {
	const body = new FormData( form ?? undefined );
	body.set( button.name, button.value );

	try {
		const response = await fetch( window.location.href, {
			method: 'POST',
			headers: { Accept: 'application/json' },
			body,
		} );
		if ( ! response.ok ) {
			throw new Error( response.statusText );
		}

		const answer = ( await response.json() ) as { notices: string };
		showMessages( button, answer.notices );
	} catch {
		const failed = document.createElement( 'p' );
		failed.role = 'alert';
		failed.textContent = button.form?.dataset.failed ?? '';
		showMessages( button, failed.outerHTML );
	} finally {
		button.ariaBusy = null;
	}
};

// Enter in a field sends a form by its own button, and the form of WooCommerce's newer block has none left where the product can only be requested.
document.addEventListener(
	'submit',
	( event ) => {
		const form = event.target as HTMLFormElement;
		const button = form.querySelector< HTMLButtonElement >(
			'button[name="tiparna_qrwc_request_product"]'
		);
		if (
			button &&
			button.form !== form &&
			! form.querySelector( '.single_add_to_cart_button' )
		) {
			event.preventDefault();
			event.stopPropagation(); // Before the block puts the product into the cart.
			button.click();
		}
	},
	true
);

// Lists can come later without a new page, so the document listens for all buttons.
document.addEventListener( 'click', ( event ) => {
	const button =
		event.target instanceof Element
			? event.target.closest< HTMLButtonElement >(
					'button[name="tiparna_qrwc_request_product"]'
				)
			: null;
	if ( ! button || event.defaultPrevented ) {
		return;
	}

	event.preventDefault();
	// The form around the button holds the product's choices, while the button itself can belong to the plugin's empty form.
	const form = button.closest( 'form' );
	if ( button.ariaBusy || ( form && ! form.reportValidity() ) ) {
		return;
	}

	if ( form?.method !== 'post' ) {
		button.ariaBusy = 'true';
		queue = queue.then( () => send( button, form ) );
		return;
	}

	// The scripts of some themes wait for the form's submit event and put its product into the cart. This call fires none.
	const field = document.createElement( 'input' );
	field.type = 'hidden';
	field.name = button.name;
	field.value = button.value;
	form.append( field );
	HTMLFormElement.prototype.submit.call( form );
	field.remove(); // A browser can bring the page back as it was, and the button for the cart would send the field too.
} );
