import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

import './quick-view.scss';

// Each popover loads its post's comments the first time it opens. Quick Edit replaces a row together with its popover, so the
// document listens for them all, in the capture phase because the event does not bubble.
document.addEventListener(
	'beforetoggle',
	( event ) => {
		const popover = event.target;
		if (
			! ( popover instanceof HTMLElement ) ||
			! popover.matches( '.tiparna-internal-comments-quick-view' ) ||
			event.newState !== 'open' ||
			popover.dataset.loaded === 'true'
		) {
			return;
		}

		const comments = popover.querySelector< HTMLElement >(
			'.tiparna-internal-comments-quick-view__comments'
		);
		if ( ! comments ) {
			return;
		}

		popover.dataset.loaded = 'true';
		apiFetch< { html: string } >( {
			path: `/internal-comments/v1/posts/${
				popover.dataset.postId ?? ''
			}/comments`,
		} )
			.then( ( response ) => {
				comments.innerHTML = response.html;
			} )
			.catch( () => {
				delete popover.dataset.loaded;
				comments.textContent = __(
					'The internal comments could not be loaded. Please try again.',
					'internal-comments'
				);
			} );
	},
	true
);
