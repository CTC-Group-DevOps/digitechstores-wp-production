/**
 * Conditions on any block: the wcccConditions attribute, the Display
 * conditions panel and the canvas marker. The server decides whether a block
 * renders; the editor shows every block.
 */
import { addFilter } from '@wordpress/hooks';
import { createHigherOrderComponent } from '@wordpress/compose';
import { InspectorControls } from '@wordpress/block-editor';
import { getBlockType } from '@wordpress/blocks';
import { createElement, Fragment } from '@wordpress/element';
import ConditionsPanel from './panel';

const settings = window.wcccBlockConditions || {};
const adminUrl = settings.adminUrl || '';
const unsupported = Array.isArray( settings.unsupported )
	? settings.unsupported
	: [];

addFilter(
	'blocks.registerBlockType',
	'wccc/conditions-attribute',
	( blockSettings ) => {
		if ( blockSettings.attributes?.wcccConditions ) {
			return blockSettings;
		}

		return {
			...blockSettings,
			attributes: {
				...blockSettings.attributes,
				wcccConditions: { type: 'object' },
			},
		};
	}
);

addFilter(
	'editor.BlockEdit',
	'wccc/conditions-panel',
	createHigherOrderComponent(
		( BlockEdit ) => ( props ) => {
			const hasAttribute = !! getBlockType( props.name )?.attributes
				?.wcccConditions;
			// Opted-out blocks show the panel only to remove stored conditions.
			const applies = ! unsupported.includes( props.name );
			const showPanel =
				hasAttribute &&
				( applies || !! props.attributes.wcccConditions );

			return (
				<>
					<BlockEdit { ...props } />
					{ props.isSelected && showPanel && (
						<InspectorControls>
							<ConditionsPanel
								conditions={ props.attributes.wcccConditions }
								setAttributes={ props.setAttributes }
								adminUrl={ adminUrl }
								applies={ applies }
							/>
						</InspectorControls>
					) }
				</>
			);
		},
		'withConditionsPanel'
	)
);

// Mark a conditioned block in the canvas: a class on its wrapper, which the
// editor stylesheet outlines while the block is not selected.
addFilter(
	'editor.BlockListBlock',
	'wccc/conditions-marker',
	createHigherOrderComponent(
		( BlockListBlock ) => ( props ) => {
			if ( ! props.attributes?.wcccConditions?.setId ) {
				return <BlockListBlock { ...props } />;
			}

			const marked = {
				...props,
				className: [ props.className, 'wccc-has-conditions' ]
					.filter( Boolean )
					.join( ' ' ),
			};

			return <BlockListBlock { ...marked } />;
		},
		'withConditionsMarker'
	)
);
