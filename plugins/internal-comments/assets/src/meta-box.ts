import { speak } from '@wordpress/a11y';
import apiFetch, { type APIFetchOptions } from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

import './meta-box.scss';

interface ListResponse {
	html: string;
}

interface CommentResponse {
	id: number;
	content: string;
}

const root = document.querySelector< HTMLElement >(
	'.tiparna-internal-comments[data-post-id]'
);

if ( root ) {
	const postId = root.dataset.postId ?? '';
	const list = root.querySelector< HTMLElement >(
		'.tiparna-internal-comments__comments'
	);
	const status = root.querySelector< HTMLElement >(
		'.tiparna-internal-comments__status'
	);

	// The status line shows the outcome, and wp.a11y speaks it, which a live region repeating the same text may not.
	const announce = ( message: string, isError = false ): void => {
		if ( status ) {
			status.textContent = message;
			status.classList.toggle( 'is-error', isError );
		}
		if ( message !== '' ) {
			speak( message, isError ? 'assertive' : 'polite' );
		}
	};

	// A reply's or an edit's error shows inside its form, tied to its field; any other shows on the status line.
	let errors = 0;
	const fail = ( group: HTMLElement, message: string ): void => {
		const field = group.querySelector< HTMLTextAreaElement >( 'textarea' );
		if (
			! field ||
			! [ 'reply', 'edit' ].includes( group.dataset.form ?? '' )
		) {
			announce( message, true );
			return;
		}
		let error = group.querySelector< HTMLElement >(
			'.tiparna-internal-comments-form__error'
		);
		if ( ! error ) {
			error = document.createElement( 'p' );
			error.className = 'tiparna-internal-comments-form__error';
			error.id = `tiparna-internal-comments-form-error-${ ++errors }`;
			field.closest( 'p' )?.after( error );
		}
		error.textContent = message;
		field.setAttribute( 'aria-invalid', 'true' );
		field.setAttribute( 'aria-describedby', error.id );
		announce( '' );
		speak( message, 'assertive' );
	};

	const clearError = ( group: HTMLElement ): void => {
		group
			.querySelector( '.tiparna-internal-comments-form__error' )
			?.remove();
		const field = group.querySelector< HTMLTextAreaElement >( 'textarea' );
		field?.removeAttribute( 'aria-invalid' );
		field?.removeAttribute( 'aria-describedby' );
	};

	const errorMessage = ( error: unknown ): string =>
		error instanceof Object &&
		'message' in error &&
		typeof error.message === 'string'
			? error.message
			: __(
					'The request failed. Please try again.',
					'internal-comments'
				);

	// A form's place in its comment's item: before the list of the comment's replies.
	const place = ( item: Element, form: HTMLElement ): void => {
		const replies = item.querySelector(
			':scope > .tiparna-internal-comment-replies'
		);
		if ( replies ) {
			replies.before( form );
		} else {
			item.append( form );
		}
	};

	// Every request answers with the post's comments rendered by the server, which replace the list, so one runs at a time.
	const send = async (
		group: HTMLElement,
		options: APIFetchOptions< true >,
		done: string
	): Promise< boolean > => {
		if ( root.hasAttribute( 'aria-busy' ) ) {
			announce(
				__(
					'Wait for the previous change to finish, then try again.',
					'internal-comments'
				)
			);
			return false;
		}
		// The fields stay as sent until the answer clears or replaces them; read-only keeps the focus that disabling would drop.
		const controls = group.querySelectorAll<
			HTMLButtonElement | HTMLInputElement
		>( 'button, input' );
		const fields =
			group.querySelectorAll< HTMLTextAreaElement >( 'textarea' );
		controls.forEach( ( control ) => ( control.disabled = true ) );
		fields.forEach( ( field ) => ( field.readOnly = true ) );
		root.setAttribute( 'aria-busy', 'true' );
		try {
			const response = await apiFetch< ListResponse >( options );
			if ( list ) {
				// The edit and reply forms open on other comments carry their drafts over to the new list.
				const drafts = Array.from(
					list.querySelectorAll< HTMLElement >(
						'li[data-comment-id] > [data-form]'
					)
				)
					.filter( ( form ) => form !== group )
					.map( ( form ) => ( {
						form,
						id: form.parentElement?.dataset.commentId ?? '',
					} ) );
				list.innerHTML = response.html;
				drafts.forEach( ( { form, id } ) => {
					const item = list.querySelector(
						`li[data-comment-id="${ id }"]`
					);
					if ( item ) {
						place( item, form );
					}
				} );
			}
			clearError( group );
			announce( done );
			return true;
		} catch ( error ) {
			fail( group, errorMessage( error ) );
			return false;
		} finally {
			controls.forEach( ( control ) => ( control.disabled = false ) );
			fields.forEach( ( field ) => ( field.readOnly = false ) );
			root.removeAttribute( 'aria-busy' );
		}
	};

	const readContent = ( group: HTMLElement ): string | null => {
		const content =
			group.querySelector< HTMLTextAreaElement >( 'textarea' )?.value ??
			'';
		if ( content.trim() === '' ) {
			fail(
				group,
				__(
					'An internal comment cannot be empty.',
					'internal-comments'
				)
			);
			group.querySelector< HTMLTextAreaElement >( 'textarea' )?.focus();
			return null;
		}
		return content;
	};

	const focusAction = ( commentId: string, action: string ): void => {
		(
			list?.querySelector< HTMLButtonElement >(
				`button[data-action="${ action }"][data-comment-id="${ commentId }"]`
			) ?? root
		).focus();
	};

	// The edit and reply forms are cloned from templates the meta box prints, one open at a time per comment.
	const openForm = (
		item: HTMLElement,
		template: string,
		commentId: string,
		action: string,
		save: ( group: HTMLElement, content: string ) => Promise< boolean >
	): HTMLTextAreaElement | null => {
		item.querySelector( ':scope > [data-form]' )?.remove();
		const fragment = document
			.querySelector< HTMLTemplateElement >( template )
			?.content.cloneNode( true );
		if ( ! ( fragment instanceof DocumentFragment ) ) {
			return null;
		}
		const group = fragment.querySelector< HTMLElement >( '[data-form]' );
		const textarea =
			fragment.querySelector< HTMLTextAreaElement >( 'textarea' );
		if ( ! group || ! textarea ) {
			return null;
		}

		const close = (): void => {
			group.remove();
			announce( '' );
			focusAction( commentId, action );
		};
		const submit = async (): Promise< void > => {
			const content = readContent( group );
			if ( content !== null && ( await save( group, content ) ) ) {
				focusAction( commentId, action );
			}
		};
		group
			.querySelector( '[data-action="cancel"]' )
			?.addEventListener( 'click', close );
		group
			.querySelector( '[data-action="save"]' )
			?.addEventListener( 'click', () => void submit() );
		group.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				// A pending request answers into this form, so it stays until then.
				if ( ! root.hasAttribute( 'aria-busy' ) ) {
					close();
				}
			} else if (
				event.key === 'Enter' &&
				( event.ctrlKey || event.metaKey )
			) {
				event.preventDefault();
				void submit();
			}
		} );

		place( item, group );
		textarea.focus();
		return textarea;
	};

	const newForm = root.querySelector< HTMLElement >( '[data-form="new"]' );
	const postComment = async (): Promise< void > => {
		if ( ! newForm ) {
			return;
		}
		const content = readContent( newForm );
		const isPrivate =
			newForm.querySelector< HTMLInputElement >(
				'input[type="checkbox"]'
			)?.checked ?? false;
		if (
			content !== null &&
			( await send(
				newForm,
				{
					path: `/internal-comments/v1/posts/${ postId }/comments`,
					method: 'POST',
					data: { content, private: isPrivate },
				},
				__( 'Internal comment posted.', 'internal-comments' )
			) )
		) {
			newForm
				.querySelectorAll< HTMLTextAreaElement | HTMLInputElement >(
					'textarea, input[type="checkbox"]'
				)
				.forEach( ( field ) => {
					if ( field instanceof HTMLInputElement ) {
						field.checked = false;
					} else {
						field.value = '';
					}
				} );
			newForm.querySelector< HTMLTextAreaElement >( 'textarea' )?.focus();
		}
	};
	newForm
		?.querySelector( '[data-action="post"]' )
		?.addEventListener( 'click', () => void postComment() );
	newForm?.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Enter' && ( event.ctrlKey || event.metaKey ) ) {
			event.preventDefault();
			void postComment();
		}
	} );

	list?.addEventListener( 'click', ( event ) => {
		const button =
			event.target instanceof Element
				? event.target.closest< HTMLButtonElement >(
						'button[data-action][data-comment-id]'
					)
				: null;
		const item = button?.closest< HTMLElement >( 'li[data-comment-id]' );
		if ( ! button || ! item ) {
			return;
		}
		const commentId = button.dataset.commentId ?? '';
		const action = button.dataset.action ?? '';
		const path = `/internal-comments/v1/comments/${ commentId }`;

		if ( action === 'edit' ) {
			button.disabled = true;
			apiFetch< CommentResponse >( { path } )
				.then( ( comment ) => {
					const textarea = openForm(
						item,
						'#tiparna-internal-comments-edit-form',
						commentId,
						action,
						( group, content ) =>
							send(
								group,
								{
									path,
									method: 'PUT',
									data: { content },
								},
								__(
									'Internal comment saved.',
									'internal-comments'
								)
							)
					);
					if ( textarea ) {
						textarea.value = comment.content;
					}
				} )
				.catch( ( error: unknown ) =>
					announce( errorMessage( error ), true )
				)
				.finally( () => ( button.disabled = false ) );
		} else if ( action === 'reply' ) {
			openForm(
				item,
				'#tiparna-internal-comments-reply-form',
				commentId,
				action,
				( group, content ) =>
					send(
						group,
						{
							path: `/internal-comments/v1/posts/${ postId }/comments`,
							method: 'POST',
							data: { content, parent: Number( commentId ) },
						},
						__( 'Reply posted.', 'internal-comments' )
					)
			);
		} else if ( action === 'trash' ) {
			const confirmation = button.dataset.confirm;
			// eslint-disable-next-line no-alert -- A permanent deletion asks before it runs, as WordPress's own screens do.
			if ( confirmation && ! window.confirm( confirmation ) ) {
				return;
			}
			void send(
				item,
				{ path, method: 'DELETE' },
				confirmation
					? __(
							'Internal comment deleted permanently.',
							'internal-comments'
						)
					: __(
							'Internal comment moved to the Trash.',
							'internal-comments'
						)
			).then( ( done ) => done && root.focus() );
		}
	} );
}
