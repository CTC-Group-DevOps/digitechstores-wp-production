import { createElement } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	ComboboxControl,
	ExternalLink,
	Notice,
	PanelBody,
	ToggleControl,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { store as coreStore, useEntityRecord } from '@wordpress/core-data';
import { addQueryArgs } from '@wordpress/url';

const POST_TYPE = 'wccc_condition_set';

const QUERY = {
	per_page: -1,
	status: 'publish',
	orderby: 'title',
	order: 'asc',
};

/**
 * Published condition sets for the picker, and whether listing them failed.
 *
 * @return {{records: ?Array, failed: boolean}} The records, null until loaded or on failure.
 */
function useSetRecords() {
	return useSelect( ( select ) => {
		const store = select( coreStore );
		const args = [ 'postType', POST_TYPE, QUERY ];
		const result = store.getEntityRecords( ...args );

		return {
			records: result,
			failed:
				null === result &&
				store.hasFinishedResolution( 'getEntityRecords', args ),
		};
	}, [] );
}

/**
 * The Display conditions panel: choose a condition set, hide or show the
 * block when it matches, and warn when the set cannot be used.
 *
 * @param {Object}   props
 * @param {?Object}  props.conditions    The block's wcccConditions attribute.
 * @param {Function} props.setAttributes The block's setAttributes.
 * @param {string}   props.adminUrl      The admin URL, '' when unknown.
 * @param {boolean}  props.applies       Whether conditions apply to this block type.
 */
export default function ConditionsPanel( {
	conditions,
	setAttributes,
	adminUrl,
	applies,
} ) {
	const setId = parseInt( conditions?.setId, 10 ) || 0;
	const { records, failed } = useSetRecords();
	const { record, hasResolved } = useEntityRecord(
		'postType',
		POST_TYPE,
		setId,
		{ enabled: !! setId }
	);

	const notFound = !! setId && hasResolved && ! record;
	// A set in the trash has no edit screen.
	const trashed = 'trash' === record?.status;

	const setConditions = ( next ) => setAttributes( { wcccConditions: next } );

	const remove = (
		<Button
			variant="link"
			isDestructive
			onClick={ () => setConditions( undefined ) }
		>
			{ __( 'Remove conditions', 'wc_conditional_content' ) }
		</Button>
	);

	if ( ! applies ) {
		return (
			<PanelBody
				title={ __( 'Display conditions', 'wc_conditional_content' ) }
				initialOpen
			>
				<VStack spacing={ 4 }>
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'Conditions do not apply to this block.',
							'wc_conditional_content'
						) }
					</Notice>
					<div>{ remove }</div>
				</VStack>
			</PanelBody>
		);
	}

	if ( failed ) {
		return (
			<PanelBody
				title={ __( 'Display conditions', 'wc_conditional_content' ) }
				initialOpen={ !! conditions }
			>
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'You cannot choose condition sets.',
						'wc_conditional_content'
					) }
				</Notice>
				{ conditions && (
					<p>
						{ sprintf(
							/* translators: %d: condition set ID */
							__( 'Condition set #%d', 'wc_conditional_content' ),
							setId
						) }
					</p>
				) }
				{ conditions && remove }
			</PanelBody>
		);
	}

	const options = ( records || [] ).map( ( item ) => ( {
		value: String( item.id ),
		label: item.title?.raw || `#${ item.id }`,
	} ) );

	// The chosen set may not be published, so it may be missing from the list.
	if ( setId && ! options.some( ( o ) => o.value === String( setId ) ) ) {
		options.push( {
			value: String( setId ),
			label: record?.title?.raw || `#${ setId }`,
		} );
	}

	const choose = ( next ) => {
		if ( ! next ) {
			setConditions( undefined );
			return;
		}

		setConditions( { ...conditions, setId: parseInt( next, 10 ) } );
	};

	const toggleNegate = ( checked ) => {
		const { negate, ...rest } = conditions;
		setConditions( checked ? { ...rest, negate: true } : rest );
	};

	return (
		<PanelBody
			title={ __( 'Display conditions', 'wc_conditional_content' ) }
			initialOpen={ !! conditions }
		>
			<VStack spacing={ 4 }>
				{ notFound && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'Condition set not found. This block never displays.',
							'wc_conditional_content'
						) }
					</Notice>
				) }
				{ record && 'publish' !== record.status && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'Condition set not published. This block never displays.',
							'wc_conditional_content'
						) }
					</Notice>
				) }
				<ComboboxControl
					__nextHasNoMarginBottom
					label={ __( 'Condition set', 'wc_conditional_content' ) }
					value={ setId ? String( setId ) : null }
					options={ options }
					onChange={ choose }
				/>
				{ conditions && (
					// Alone in its wrapper: the inspector gives a control that
					// is not the last child a bottom margin of its own.
					<div>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Hide when matched',
								'wc_conditional_content'
							) }
							checked={ true === conditions.negate }
							onChange={ toggleNegate }
						/>
					</div>
				) }
				{ conditions && adminUrl && !! setId && ! notFound && ! trashed && (
					<ExternalLink
						href={ addQueryArgs( adminUrl + 'post.php', {
							post: setId,
							action: 'edit',
						} ) }
					>
						{ __( 'Edit condition set', 'wc_conditional_content' ) }
					</ExternalLink>
				) }
				{ conditions && <div>{ remove }</div> }
			</VStack>
		</PanelBody>
	);
}
