import { createElement, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	useBlockProps,
	InspectorControls,
	Warning,
} from '@wordpress/block-editor';
import {
	Button,
	ComboboxControl,
	ExternalLink,
	Notice,
	PanelBody,
	Placeholder,
	Spinner,
	TextControl,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { SVG, Path } from '@wordpress/primitives';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as coreStore, useEntityRecord } from '@wordpress/core-data';
import { store as noticesStore } from '@wordpress/notices';
import ServerSideRender from '@wordpress/server-side-render';
import { addQueryArgs } from '@wordpress/url';

// An SVG, because the editor canvas does not load the Dashicons font.
const icon = (
	<SVG viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
		<Path
			fillRule="evenodd"
			d="M12 5C7 5 3.2 8.4 2 12c1.2 3.6 5 7 10 7s8.8-3.4 10-7c-1.2-3.6-5-7-10-7zm0 11.5a4.5 4.5 0 110-9 4.5 4.5 0 010 9zm0-2.5a2 2 0 100-4 2 2 0 000 4z"
		/>
	</SVG>
);

const QUERY = {
	per_page: -1,
	status: 'publish',
	orderby: 'title',
	order: 'asc',
};

/**
 * Published content blocks for the picker, and whether listing them failed.
 *
 * @return {{records: ?Array, failed: boolean}} The records, null until loaded or on failure.
 */
function usePickerRecords() {
	return useSelect( ( select ) => {
		const store = select( coreStore );
		const args = [ 'postType', 'wccc', QUERY ];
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
 * The content block picker: a combobox of published content blocks, or a
 * notice when the current user cannot list them.
 *
 * @param {Object}   props
 * @param {number}   props.value    Selected content block ID, 0 for none.
 * @param {Function} props.onChange Receives the new ID, 0 when cleared.
 */
export function ContentBlockPicker( { value, onChange } ) {
	const { records, failed } = usePickerRecords();

	if ( failed ) {
		return (
			<Notice status="warning" isDismissible={ false }>
				{ __(
					'You cannot choose content blocks.',
					'wc_conditional_content'
				) }
			</Notice>
		);
	}

	const options = ( records || [] ).map( ( record ) => ( {
		value: String( record.id ),
		label: record.title?.raw || `#${ record.id }`,
	} ) );

	return (
		<ComboboxControl
			__nextHasNoMarginBottom
			label={ __( 'Content block', 'wc_conditional_content' ) }
			value={ value ? String( value ) : null }
			options={ options }
			onChange={ ( next ) => onChange( next ? parseInt( next, 10 ) : 0 ) }
		/>
	);
}

/**
 * Create a published content block and hand back its ID.
 *
 * @param {Object}   props
 * @param {Function} props.onCreate Receives the new content block's ID.
 */
function CreateContentBlock( { onCreate } ) {
	const [ title, setTitle ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const { saveEntityRecord } = useDispatch( coreStore );

	const create = async () => {
		setBusy( true );
		setError( '' );
		try {
			const record = await saveEntityRecord(
				'postType',
				'wccc',
				{ title, status: 'publish' },
				{ throwOnError: true }
			);
			onCreate( record.id );
		} catch ( e ) {
			setError( e?.message || String( e ) );
			setBusy( false );
		}
	};

	return (
		<VStack spacing={ 3 }>
			<TextControl
				__nextHasNoMarginBottom
				label={ __(
					'New content block title',
					'wc_conditional_content'
				) }
				value={ title }
				onChange={ setTitle }
			/>
			<div>
				<Button
					variant="secondary"
					onClick={ create }
					isBusy={ busy }
					disabled={ busy || ! title.trim() }
				>
					{ __( 'Create', 'wc_conditional_content' ) }
				</Button>
			</div>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
		</VStack>
	);
}

/**
 * The canvas for a selected content block: a spinner while it loads, a
 * warning when it cannot render, a placeholder naming it while it has no
 * content, or the server-rendered preview.
 *
 * @param {Object}  props
 * @param {Object}  props.attributes  Block attributes.
 * @param {?Object} props.record      The content block record.
 * @param {boolean} props.hasResolved Whether the record has loaded.
 * @param {boolean} props.denied      Whether loading the record failed.
 */
function Canvas( { attributes, record, hasResolved, denied } ) {
	if ( ! hasResolved ) {
		return <Spinner />;
	}

	if ( denied ) {
		return (
			<Warning>
				{ __(
					'You cannot view this content block.',
					'wc_conditional_content'
				) }
			</Warning>
		);
	}

	if ( ! record ) {
		return (
			<Warning>
				{ __( 'Content block not found.', 'wc_conditional_content' ) }
			</Warning>
		);
	}

	if ( 'publish' !== record.status ) {
		return (
			<Warning>
				{ __(
					'Content block not published.',
					'wc_conditional_content'
				) }
			</Warning>
		);
	}

	if ( ! record.content?.raw?.trim() ) {
		return (
			<Placeholder
				icon={ icon }
				label={
					record.title?.raw ||
					__( 'Conditional Content', 'wc_conditional_content' )
				}
				instructions={ __(
					'Empty content block.',
					'wc_conditional_content'
				) }
			/>
		);
	}

	return (
		<ServerSideRender
			block="wccc/content-block"
			attributes={ attributes }
		/>
	);
}

export default function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps();
	const { contentId } = attributes;
	const setContentId = ( next ) => setAttributes( { contentId: next } );
	const { record, hasResolved } = useEntityRecord(
		'postType',
		'wccc',
		contentId,
		{ enabled: !! contentId }
	);
	const denied = useSelect(
		( select ) =>
			!! contentId &&
			!! select( coreStore ).getResolutionError( 'getEntityRecord', [
				'postType',
				'wccc',
				contentId,
			] ),
		[ contentId ]
	);
	const { failed: pickerFailed } = usePickerRecords();
	const { saveEntityRecord } = useDispatch( coreStore );
	const { createSuccessNotice, createErrorNotice } =
		useDispatch( noticesStore );
	const adminUrl = window.wcccContentBlock?.adminUrl;

	if ( ! contentId ) {
		return (
			<div { ...blockProps }>
				<Placeholder
					label={ __(
						'Conditional Content',
						'wc_conditional_content'
					) }
					icon={ icon }
				>
					<ContentBlockPicker
						value={ contentId }
						onChange={ setContentId }
					/>
					{ ! pickerFailed && (
						<CreateContentBlock onCreate={ setContentId } />
					) }
				</Placeholder>
			</div>
		);
	}

	const hooked =
		record &&
		'publish' === record.status &&
		false === record.wccc_placement?.manual;

	const switchToManual = async () => {
		try {
			await saveEntityRecord(
				'postType',
				'wccc',
				{ id: contentId, wccc_placement: { manual: true } },
				{ throwOnError: true }
			);
			createSuccessNotice(
				__( 'Placement updated.', 'wc_conditional_content' ),
				{ type: 'snackbar' }
			);
		} catch ( e ) {
			createErrorNotice( e?.message || String( e ), {
				type: 'snackbar',
			} );
		}
	};

	return (
		<div { ...blockProps }>
			<InspectorControls>
				<PanelBody
					title={ __( 'Content block', 'wc_conditional_content' ) }
				>
					<VStack spacing={ 4 }>
						{ hooked && (
							<Notice status="warning" isDismissible={ false }>
								<p>
									{ sprintf(
										/* translators: %s: where the content block is also shown */
										__(
											'Also shown at: %s',
											'wc_conditional_content'
										),
										record.wccc_placement.label
									) }
								</p>
								<Button
									variant="primary"
									onClick={ switchToManual }
								>
									{ __(
										'Use manual placement only',
										'wc_conditional_content'
									) }
								</Button>
							</Notice>
						) }
						<ContentBlockPicker
							value={ contentId }
							onChange={ setContentId }
						/>
						{ adminUrl && (
							<ExternalLink
								href={ addQueryArgs( adminUrl + 'post.php', {
									post: contentId,
									action: 'edit',
								} ) }
							>
								{ __(
									'Edit content block',
									'wc_conditional_content'
								) }
							</ExternalLink>
						) }
					</VStack>
				</PanelBody>
			</InspectorControls>
			<Canvas
				attributes={ attributes }
				record={ record }
				hasResolved={ hasResolved }
				denied={ denied }
			/>
		</div>
	);
}
