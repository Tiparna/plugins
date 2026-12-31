import { InnerBlocks } from '@wordpress/block-editor';
import { type BlockConfiguration, registerBlockType } from '@wordpress/blocks';

import metadata from './block.json';
import Edit from './edit';

registerBlockType( metadata as BlockConfiguration, {
	edit: Edit,
	save: () => <InnerBlocks.Content />,
} );
