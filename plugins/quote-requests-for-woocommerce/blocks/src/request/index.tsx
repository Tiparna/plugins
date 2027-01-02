import {
	InnerBlocks,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import { registerBlockType } from '@wordpress/blocks';

import metadata from './block.json';
import './style.scss';

registerBlockType( metadata.name, {
	edit: function Edit() {
		return (
			<div
				{ ...useInnerBlocksProps(
					useBlockProps( {
						className: 'woocommerce tiparna-quote-requests',
					} )
				) }
			/>
		);
	},
	save: () => <InnerBlocks.Content />,
	// The server shows the same blocks for a request without any of its own.
	template: metadata.example.innerBlocks.map(
		( { name, attributes = {} } ) => [ name, attributes ]
	),
} );
