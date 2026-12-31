import { useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';

import metadata from './block.json';

// The server shows the same blocks for a quote without any of its own. The locked ones hold what a customer accepts.
const DEFAULT_BLOCKS = metadata.example.innerBlocks.map(
	( { name, attributes = {} } ): [ string, Record< string, unknown > ] => [
		name,
		attributes,
	]
);

export default function Edit() {
	const blockProps = useBlockProps( {
		className: 'woocommerce tiparna-quote-requests',
	} );

	return (
		<div
			{ ...useInnerBlocksProps( blockProps, {
				template: DEFAULT_BLOCKS,
			} ) }
		/>
	);
}
