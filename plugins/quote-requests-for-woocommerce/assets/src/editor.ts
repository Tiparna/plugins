import { store as blockEditorStore } from '@wordpress/block-editor';
import { createBlock } from '@wordpress/blocks';
import { store as commandsStore } from '@wordpress/commands';
import { dispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';

dispatch( commandsStore ).registerCommand( {
	name: 'quote-requests-for-woocommerce/insert-example-notice',
	label: __( 'Insert an example notice', 'quote-requests-for-woocommerce' ),
	callback: ( { close } ) => {
		dispatch( blockEditorStore ).insertBlocks( [
			createBlock( 'quote-requests-for-woocommerce/example-notice' ),
		] );
		close();
	},
} );
