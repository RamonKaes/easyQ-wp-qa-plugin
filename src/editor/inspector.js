/**
 * Settings sidebar generated from the block attributes.
 *
 * @since 1.0.0
 */
import { __, _x, sprintf } from '@wordpress/i18n';
import {
	InspectorControls,
	store as blockEditorStore,
	useSettings,
	// The core Date block uses the same picker; it has no stable export yet (WordPress 6.7 to 7.1).
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalDateFormatPicker as DateFormatPicker,
} from '@wordpress/block-editor';
import {
	BaseControl,
	ComboboxControl,
	PanelBody,
	RadioControl,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
	// The core Tag Cloud block offers its font sizes with the same control and units; neither has a stable export yet.
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalUnitControl as UnitControl,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalUseCustomUnits as useCustomUnits,
} from '@wordpress/components';

import { store as blocksStore } from '@wordpress/blocks';
import { useDebounce } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import { getSettings as getDateSettings } from '@wordpress/date';
import { useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { addQueryArgs } from '@wordpress/url';

import { useEasyQ } from './data';

/**
 * Labels of the attributes shown in the sidebar.
 *
 * @since 1.0.0
 *
 * @type {Object<string, string>}
 */
const LABELS = {
	isLink: __( 'Link to the question', 'easyq' ),
	length: __( 'Maximum length', 'easyq' ),
	showModified: __( 'Show when the post was edited', 'easyq' ),
	showAvatar: __( 'Show avatar', 'easyq' ),
	avatarSize: __( 'Avatar size', 'easyq' ),
	showTitle: __( 'Show title', 'easyq' ),
	showPoints: __( 'Show points', 'easyq' ),
	separator: __( 'Separator', 'easyq' ),
	prefix: __( 'Prefix', 'easyq' ),
	suffix: __( 'Suffix', 'easyq' ),
	placeholder: __( 'Placeholder', 'easyq' ),
	perPage: __( 'Number of items', 'easyq' ),
	showCounts: __( 'Show counts', 'easyq' ),
	showChildrenOfCurrent: __(
		'Only subcategories of the current category',
		'easyq'
	),
	count: __( 'Number of questions', 'easyq' ),
	message: __( 'Message', 'easyq' ),
	questionId: __( 'Question', 'easyq' ),
	userId: __( 'User', 'easyq' ),
	showRank: __( 'Show rank', 'easyq' ),
	showAuthor: __( 'Show who did it', 'easyq' ),
	order: __( 'Order', 'easyq' ),
	selectedFirst: __( 'Best answer first', 'easyq' ),
	showFewerFrom: __( 'Collapse comments from', 'easyq' ),
	showFewerCount: __( 'Comments shown when collapsed', 'easyq' ),
	display: __( 'Display', 'easyq' ),
	showNumbers: __( 'Show page numbers', 'easyq' ),
	arrow: __( 'Arrow', 'easyq' ),
	showLabel: __( 'Show labels', 'easyq' ),
	format: __( 'Date format', 'easyq' ),
	linkTarget: __( 'Open in new tab', 'easyq' ),
	rel: __( 'Link relation', 'easyq' ),
	label: __( 'Label', 'easyq' ),
	buttonText: __( 'Button text', 'easyq' ),
	buttonPosition: __( 'Button position', 'easyq' ),
	buttonUseIcon: __( 'Use button with icon', 'easyq' ),
	width: __( 'Width', 'easyq' ),
	tagName: __( 'HTML element', 'easyq' ),
	midSize: __( 'Number of links', 'easyq' ),
	showHierarchy: __( 'Show hierarchy', 'easyq' ),
	showEmpty: __( 'Show empty categories', 'easyq' ),
	displayAsDropdown: __( 'Display as dropdown', 'easyq' ),
	showOnlyTopLevel: __( 'Show only top level categories', 'easyq' ),
	showAll: __( 'Show "All categories"', 'easyq' ),
	favorites: __( 'Only favorites of the visitor', 'easyq' ),
	numberOfTags: __( 'Number of tags', 'easyq' ),
	displayPostContent: __( 'Display post content', 'easyq' ),
	displayPostContentRadio: __( 'Content length', 'easyq' ),
	enhancedPagination: __( 'Reload full page', 'easyq' ),
	excerptLength: __( 'Max number of words', 'easyq' ),
	displayAuthor: __( 'Display author name', 'easyq' ),
	displayPostDate: __( 'Display post date', 'easyq' ),
	showTagCounts: __( 'Show tag counts', 'easyq' ),
	smallestFontSize: __( 'Smallest size', 'easyq' ),
	largestFontSize: __( 'Largest size', 'easyq' ),
	rows: __( 'Shown rows', 'easyq' ),
	showButtons: __( 'Show vote buttons', 'easyq' ),
	// The options of core's Breadcrumbs, Post Author, Post Excerpt and Query Title blocks.
	showHomeItem: __( 'Show home breadcrumb', 'easyq' ),
	showCurrentItem: __( 'Show current breadcrumb', 'easyq' ),
	showOnHomePage: __( 'Show on home page', 'easyq' ),
	byline: __( 'Byline', 'easyq' ),
	showBio: __( 'Show bio', 'easyq' ),
	moreText: __( 'Read more text', 'easyq' ),
	showMoreOnNewLine: __( 'Show link on new line', 'easyq' ),
	showPrefix: __( 'Show archive type in title', 'easyq' ),
	showSearchTerm: __( 'Show search term in title', 'easyq' ),
};

/**
 * Labels of the blocks with a heading, which have `showTitle` and `level` as the core Comments Title block.
 *
 * @since 1.0.0
 *
 * @type {Object<string, string>}
 */
const HEADING_LABELS = {
	showTitle: __( 'Show heading', 'easyq' ),
};

/**
 * Labels of the search fields, as in the core Search block.
 *
 * @since 1.0.0
 *
 * @type {Object<string, string>}
 */
const SEARCH_LABELS = {
	showLabel: __( 'Show label', 'easyq' ),
};

/**
 * Labels that differ for some blocks.
 *
 * @since 1.0.0
 *
 * @type {Object<string, Object<string, string>>}
 */
const BLOCK_LABELS = {
	'easyq/post-date': {
		display: __( 'Date', 'easyq' ),
		isLink: __( 'Link to the post', 'easyq' ),
	},
	'easyq/post-votes': {
		display: __( 'Votes', 'easyq' ),
	},
	'easyq/answer-list': {
		perPage: __( 'Answers per page', 'easyq' ),
		...HEADING_LABELS,
	},
	'easyq/answer-form': HEADING_LABELS,
	'easyq/related-questions': HEADING_LABELS,
	'easyq/user-wall': HEADING_LABELS,
	'easyq/messages': HEADING_LABELS,
	'easyq/search': SEARCH_LABELS,
	'easyq/ask-box': SEARCH_LABELS,
	'easyq/post-author': {
		isLink: __( 'Link to the profile', 'easyq' ),
	},
};

/**
 * Help texts of the attributes.
 *
 * @since 1.0.0
 *
 * @type {Object<string, string>}
 */
const HELP = {
	perPage: __( '0 uses the site setting.', 'easyq' ),
	showFewerFrom: __(
		'Number of comments from which only the latest are shown. 0 uses the site setting.',
		'easyq'
	),
	showFewerCount: __( '0 uses the site setting.', 'easyq' ),
	questionId: __( 'Empty shows the question of the page.', 'easyq' ),
	userId: __( 'Empty shows the user of the page.', 'easyq' ),
	showLabel: __(
		'Without labels the arrows are shown; screen readers still read the labels.',
		'easyq'
	),
	midSize: __(
		'Specify how many links can appear before and after the current page number. Links to the first, current and last page are always visible.',
		'easyq'
	),
	favorites: __(
		'Shows what the visitor follows instead of all; visitors who are not signed in see a hint.',
		'easyq'
	),
	label: __( 'Empty uses the default label.', 'easyq' ),
	buttonText: __( 'Empty uses the default text.', 'easyq' ),
	displayAsDropdown: __(
		'A select with a button that opens the chosen category; works without JavaScript.',
		'easyq'
	),
	arrow: __( 'A decorative arrow for the next and previous link.', 'easyq' ),
	showButtons: __(
		'Without buttons only the count is shown, e.g. in question lists.',
		'easyq'
	),
};

/**
 * Help texts that differ for some blocks.
 *
 * @since 1.0.0
 *
 * @type {Object<string, Object<string, string|undefined>>}
 */
const BLOCK_HELP = {
	'easyq/search': { showLabel: undefined },
	'easyq/ask-box': { showLabel: undefined },
	'easyq/messages': {
		showTitle: __(
			'The heading of the conversation with a user.',
			'easyq'
		),
	},
};

/**
 * Conditions under which an attribute is shown, as core hides link options of unlinked blocks.
 *
 * @since 1.0.0
 *
 * @type {Object<string, (attributes: Object) => boolean>}
 */
const SHOWN_IF = {
	linkTarget: ( attributes ) => attributes.isLink !== false,
	rel: ( attributes ) => attributes.isLink !== false,
	midSize: ( attributes ) => attributes.showNumbers !== false,
	format: ( attributes ) => attributes.display !== 'relative',
	showHierarchy: ( attributes ) => ! attributes.favorites,
	showEmpty: ( attributes ) => ! attributes.favorites,
	displayAsDropdown: ( attributes ) => ! attributes.favorites,
	buttonUseIcon: ( attributes ) => attributes.buttonPosition !== 'no-button',
	showOnlyTopLevel: ( attributes ) => ! attributes.favorites,
	// As core's Latest Posts: the length of the content, and the words of an excerpt.
	displayPostContentRadio: ( attributes ) => !! attributes.displayPostContent,
	excerptLength: ( attributes ) =>
		!! attributes.displayPostContent &&
		attributes.displayPostContentRadio !== 'full_post',
	showMoreOnNewLine: ( attributes ) => !! attributes.moreText,
	showAll: ( attributes ) =>
		! attributes.favorites && ! attributes.displayAsDropdown,
	// The label of the categories belongs to their dropdown, as in core's Categories block.
	label: ( attributes ) =>
		attributes.displayAsDropdown !== false && ! attributes.favorites,
	showLabel: ( attributes ) =>
		attributes.displayAsDropdown !== false && ! attributes.favorites,
};

/**
 * Rows of the blocks with the attribute `rows`, in the order of the block.
 *
 * The rows of the profile fields block also include the fields of the site, see RowsControl.
 *
 * @since 1.0.0
 *
 * @type {Object<string, Array<{value: string, label: string}>>}
 */
const ROWS = {
	'easyq/activity-count': [
		{ value: 'questions', label: __( 'Questions', 'easyq' ) },
		{ value: 'answers', label: __( 'Answers', 'easyq' ) },
		{ value: 'comments', label: __( 'Comments', 'easyq' ) },
		{ value: 'users', label: __( 'Users', 'easyq' ) },
	],
	'easyq/user-stats': [
		{ value: 'member', label: __( 'Member for', 'easyq' ) },
		{ value: 'level', label: __( 'Level', 'easyq' ) },
		{ value: 'points', label: __( 'Points', 'easyq' ) },
		{ value: 'questions', label: __( 'Questions', 'easyq' ) },
		{ value: 'answers', label: __( 'Answers', 'easyq' ) },
		{ value: 'comments', label: __( 'Comments', 'easyq' ) },
		{ value: 'votes_given', label: __( 'Votes given', 'easyq' ) },
		{ value: 'votes_received', label: __( 'Votes received', 'easyq' ) },
	],
	'easyq/user-fields': [
		{ value: 'website', label: __( 'Website', 'easyq' ) },
		{ value: 'about', label: __( 'About', 'easyq' ) },
	],
};

const SITE_DEFAULT = { value: '', label: __( 'Site default', 'easyq' ) };

/**
 * Returns the options of an HTML element control, as core's blocks list them: the default
 * element first, then the others.
 *
 * @since 1.1.0
 *
 * @param {string}   fallback The element of the block without a choice.
 * @param {string[]} others   The other elements offered.
 * @return {Array<{value: string, label: string}>} Options.
 */
function elements( fallback, others ) {
	return [
		{
			value: fallback,
			label: sprintf(
				/* translators: %s: HTML element, e.g. <div>. */
				__( 'Default (%s)', 'easyq' ),
				`<${ fallback }>`
			),
		},
		...others.map( ( tag ) => ( { value: tag, label: `<${ tag }>` } ) ),
	];
}

/**
 * Attributes that stand under Advanced, as in core's blocks.
 *
 * @since 1.1.0
 *
 * @type {string[]}
 */
const ADVANCED = [ 'tagName', 'enhancedPagination' ];

/**
 * Readable options of the attributes with a fixed set of values.
 *
 * @since 1.0.0
 *
 * @type {Object<string, Array<{value: string, label: string}>>}
 */

/**
 * Attributes core offers as radio buttons rather than a dropdown.
 */
const RADIOS = [ 'displayPostContentRadio' ];
const OPTIONS = {
	order: [
		SITE_DEFAULT,
		{ value: 'votes', label: __( 'Most votes first', 'easyq' ) },
		{ value: 'created', label: __( 'Oldest first', 'easyq' ) },
	],
	selectedFirst: [
		SITE_DEFAULT,
		{ value: 'yes', label: __( 'Yes', 'easyq' ) },
		{ value: 'no', label: __( 'No', 'easyq' ) },
	],
	'easyq/post-date:display': [
		SITE_DEFAULT,
		{
			value: 'relative',
			label: __( 'Relative, e.g. “5 minutes ago”', 'easyq' ),
		},
		{ value: 'absolute', label: __( 'Date', 'easyq' ) },
	],
	'easyq/post-votes:display': [
		SITE_DEFAULT,
		{
			value: 'net',
			label: __( 'Difference of up and down votes', 'easyq' ),
		},
		{
			value: 'separated',
			label: __( 'Up and down votes separately', 'easyq' ),
		},
	],
	buttonPosition: [
		{
			value: 'button-outside',
			label: __( 'Button outside', 'easyq' ),
		},
		{ value: 'button-inside', label: __( 'Button inside', 'easyq' ) },
		{ value: 'no-button', label: __( 'No button', 'easyq' ) },
		{ value: 'button-only', label: __( 'Button only', 'easyq' ) },
	],
	// The elements of core's Search block.
	tagName: [
		{ value: '', label: __( 'Default (as the theme asks)', 'easyq' ) },
		{ value: 'search', label: '<search>' },
		{ value: 'form', label: '<form>' },
	],
	// The elements core's blocks offer: Post Content, Query Loop, Comments and Group.
	'easyq/post-content:tagName': elements( 'div', [
		'main',
		'section',
		'article',
	] ),
	'easyq/question-query:tagName': elements( 'div', [
		'main',
		'section',
		'aside',
	] ),
	'easyq/user-query:tagName': elements( 'div', [
		'main',
		'section',
		'aside',
	] ),
	'easyq/answer-list:tagName': elements( 'section', [ 'div', 'aside' ] ),
	'easyq/comment-list:tagName': elements( 'div', [ 'section', 'aside' ] ),
	'easyq/messages:tagName': elements( 'div', [ 'section', 'aside' ] ),
	'easyq/user-wall:tagName': elements( 'section', [ 'div', 'aside' ] ),
	'easyq/question:tagName': elements( 'article', [
		'div',
		'header',
		'main',
		'section',
		'aside',
		'footer',
	] ),
	'easyq/user:tagName': elements( 'div', [
		'header',
		'main',
		'section',
		'article',
		'aside',
		'footer',
	] ),
	displayPostContentRadio: [
		{ value: 'excerpt', label: __( 'Excerpt', 'easyq' ) },
		{ value: 'full_post', label: __( 'Full post', 'easyq' ) },
	],
	// The options of core's Query Pagination block, with its strings and context.
	arrow: [
		{
			value: 'none',
			label: _x( 'None', 'Arrow option for Next/Previous link', 'easyq' ),
		},
		{
			value: 'arrow',
			label: _x(
				'Arrow',
				'Arrow option for Next/Previous link',
				'easyq'
			),
		},
		{
			value: 'chevron',
			label: _x(
				'Chevron',
				'Arrow option for Next/Previous link',
				'easyq'
			),
		},
	],
};

/**
 * Lets editors pick a question by its title.
 *
 * @since 1.0.0
 *
 * @param {Object}                  props          Properties.
 * @param {string}                  props.label    Label.
 * @param {string}                  props.help     Help text.
 * @param {number}                  props.value    Question ID, 0 for none.
 * @param {(value: number) => void} props.onChange Updates the value.
 * @return {Element} Control.
 */
function QuestionPicker( { label, help, value, onChange } ) {
	// Searches as the user types, as core's pickers do; without input the latest questions.
	const [ search, setSearch ] = useState( '' );
	const onFilter = useDebounce( setSearch, 300 );
	const questions = useEasyQ(
		addQueryArgs( 'questions', {
			per_page: 20,
			...( search ? { search } : {} ),
		} )
	);
	const chosen = useEasyQ( value ? `questions/${ value }` : null );
	const options = ( Array.isArray( questions ) ? questions : [] ).map(
		( question ) => ( {
			value: String( question.id ),
			label:
				question.title.raw ?? decodeEntities( question.title.rendered ),
		} )
	);
	if (
		chosen &&
		! options.some( ( option ) => option.value === String( value ) )
	) {
		options.unshift( {
			value: String( value ),
			label: decodeEntities( chosen.title.rendered ),
		} );
	}

	return (
		<ComboboxControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			label={ label }
			help={ help }
			value={ value ? String( value ) : null }
			options={ options }
			onFilterValueChange={ onFilter }
			onChange={ ( next ) => onChange( next ? Number( next ) : 0 ) }
		/>
	);
}

/**
 * Lets editors pick a user by name.
 *
 * @since 1.0.0
 *
 * @param {Object}                  props          Properties.
 * @param {string}                  props.label    Label.
 * @param {string}                  props.help     Help text.
 * @param {number}                  props.value    User ID, 0 for none.
 * @param {(value: number) => void} props.onChange Updates the value.
 * @return {Element} Control.
 */
export function UserPicker( { label, help, value, onChange } ) {
	const [ search, setSearch ] = useState( '' );
	const onFilter = useDebounce( setSearch, 300 );
	const users = useEasyQ(
		addQueryArgs( 'users', {
			per_page: 20,
			...( search ? { search } : {} ),
		} )
	);
	const chosen = useEasyQ( value ? `users/${ value }` : null );
	const options = ( Array.isArray( users ) ? users : [] ).map( ( user ) => ( {
		value: String( user.id ),
		// Core stores display names with entities (`pre_user_display_name`) and decodes them in its pickers.
		label: decodeEntities( user.name ),
	} ) );
	if (
		chosen &&
		! options.some( ( option ) => option.value === String( value ) )
	) {
		options.unshift( {
			value: String( value ),
			label: decodeEntities( chosen.name ),
		} );
	}

	return (
		<ComboboxControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			label={ label }
			help={ help }
			value={ value ? String( value ) : null }
			options={ options }
			onFilterValueChange={ onFilter }
			onChange={ ( next ) => onChange( next ? Number( next ) : 0 ) }
		/>
	);
}

/**
 * Toggles that choose the rows a block shows; without the attribute every row is shown.
 *
 * @since 1.0.0
 *
 * @param {Object}                              props           Properties.
 * @param {string}                              props.blockName Block name.
 * @param {string}                              props.label     Label.
 * @param {string[]|undefined}                  props.value     Keys of the shown rows.
 * @param {(value: string[]|undefined) => void} props.onChange  Updates the value.
 * @return {Element} Control.
 */
function RowsControl( { blockName, label, value, onChange } ) {
	// The profile fields of the site come with the profile of the editor, which includes all fields.
	const me = useEasyQ(
		blockName === 'easyq/user-fields' ? 'users/me' : null
	);
	const rows = [
		...( ROWS[ blockName ] ?? [] ),
		...( me?.fields ?? [] ).map( ( field ) => ( {
			value: field.name,
			label: field.label,
		} ) ),
	];
	const all = rows.map( ( row ) => row.value );
	const shown = Array.isArray( value ) ? value : all;

	return (
		<fieldset>
			<legend>{ label }</legend>
			{ rows.map( ( row ) => (
				<ToggleControl
					key={ row.value }
					__nextHasNoMarginBottom
					label={ row.label }
					checked={ shown.includes( row.value ) }
					onChange={ ( checked ) => {
						const next = all.filter( ( key ) =>
							key === row.value ? checked : shown.includes( key )
						);
						// All rows again: the attribute is removed, so that new profile fields show up too.
						onChange(
							next.length === all.length &&
								blockName === 'easyq/user-fields'
								? undefined
								: next
						);
					} }
				/>
			) ) }
		</fieldset>
	);
}

/**
 * Returns the control of one attribute.
 *
 * @since 1.0.0
 *
 * @param {Object}                       props               Properties.
 * @param {string}                       props.blockName     Block name.
 * @param {string}                       props.clientId      Client ID of the block.
 * @param {string}                       props.name          Attribute name.
 * @param {Object}                       props.definition    Attribute definition from block.json.
 * @param {string|number|boolean}        props.value         Current value.
 * @param {Object}                       props.attributes    All attributes of the block.
 * @param {(attributes: Object) => void} props.setAttributes Updates attributes.
 * @return {Element|null} Control.
 */
function AttributeControl( {
	clientId,
	blockName,
	name,
	definition,
	value,
	attributes,
	setAttributes,
} ) {
	const label =
		BLOCK_LABELS[ blockName ]?.[ name ] ??
		( blockName.startsWith( 'easyq/user-' ) && name === 'isLink'
			? __( 'Link to the profile', 'easyq' )
			: LABELS[ name ] );
	if ( ! label ) {
		return null;
	}

	const blockHelp = BLOCK_HELP[ blockName ] ?? {};
	const help = name in blockHelp ? blockHelp[ name ] : HELP[ name ];
	const onChange = ( next ) => setAttributes( { [ name ]: next } );

	if ( name === 'format' ) {
		// As the core Date block: the picker offers the site format, common formats and a custom one.
		return (
			<BaseControl __nextHasNoMarginBottom>
				<DateFormatPicker
					format={ value || undefined }
					defaultFormat={ getDateSettings().formats.date }
					onChange={ ( next ) => onChange( next ?? '' ) }
				/>
			</BaseControl>
		);
	}

	if ( name === 'enhancedPagination' ) {
		return (
			<EnhancedPaginationControl
				clientId={ clientId }
				label={ label }
				value={ value }
				onChange={ onChange }
			/>
		);
	}

	if ( name === 'linkTarget' ) {
		return (
			<ToggleControl
				__nextHasNoMarginBottom
				label={ label }
				checked={ value === '_blank' }
				onChange={ ( blank ) => onChange( blank ? '_blank' : '_self' ) }
			/>
		);
	}

	if ( name === 'rows' ) {
		return (
			<RowsControl
				blockName={ blockName }
				label={ label }
				value={ value }
				onChange={ onChange }
			/>
		);
	}

	if ( name === 'questionId' ) {
		return (
			<QuestionPicker
				label={ label }
				help={ help }
				value={ value }
				onChange={ onChange }
			/>
		);
	}

	if ( name === 'userId' ) {
		return (
			<UserPicker
				label={ label }
				help={ help }
				value={ value }
				onChange={ onChange }
			/>
		);
	}

	if ( name === 'width' ) {
		// As core's Search block: one control for the width and its unit, percent or pixels.
		return (
			<UnitControl
				__next40pxDefaultSize
				label={ label }
				value={
					attributes.width
						? `${ attributes.width }${ attributes.widthUnit ?? '%' }`
						: ''
				}
				units={ [
					{ value: '%', label: '%', default: 50 },
					{ value: 'px', label: 'px', default: 350 },
				] }
				min={ 1 }
				onChange={ ( next ) => {
					const number = parseInt( next, 10 );
					setAttributes(
						Number.isFinite( number ) && number > 0
							? {
									width: number,
									widthUnit: String( next ).endsWith( 'px' )
										? 'px'
										: '%',
								}
							: { width: undefined, widthUnit: undefined }
					);
				} }
			/>
		);
	}

	if ( name === 'smallestFontSize' || name === 'largestFontSize' ) {
		return (
			<FontSizeControl
				label={ label }
				value={ value }
				onChange={ ( next ) =>
					// As core's Tag Cloud: the sizes share a unit, which `wp_generate_tag_cloud()` takes once.
					setAttributes( {
						smallestFontSize: next.replace(
							/^[0-9.]+/,
							parseFloat(
								name === 'smallestFontSize'
									? next
									: attributes.smallestFontSize
							)
						),
						largestFontSize: next.replace(
							/^[0-9.]+/,
							parseFloat(
								name === 'largestFontSize'
									? next
									: attributes.largestFontSize
							)
						),
					} )
				}
			/>
		);
	}

	if ( definition.type === 'boolean' ) {
		return (
			<ToggleControl
				__nextHasNoMarginBottom
				label={ label }
				help={ help }
				checked={ !! value }
				onChange={ onChange }
			/>
		);
	}

	if ( definition.type === 'number' ) {
		const min = definition.minimum ?? 0;
		// Without a maximum in block.json a slider would cap the value, so a number field is shown.
		if ( definition.maximum === undefined ) {
			return (
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="number"
					label={ label }
					help={ help }
					value={ value ?? '' }
					min={ min }
					onChange={ ( next ) =>
						// The render raises values below the minimum; an empty field restores the default.
						onChange( next === '' ? undefined : Number( next ) )
					}
				/>
			);
		}

		return (
			<RangeControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ label }
				help={ help }
				value={ value }
				min={ min }
				max={ definition.maximum }
				onChange={ onChange }
			/>
		);
	}

	const options = OPTIONS[ `${ blockName }:${ name }` ] ?? OPTIONS[ name ];
	// Core's Latest Posts offers the length of the content as radio buttons.
	if ( definition.enum && RADIOS.includes( name ) ) {
		return (
			<RadioControl
				label={ label }
				help={ help }
				selected={ value }
				options={ options }
				onChange={ onChange }
			/>
		);
	}
	if ( definition.enum ) {
		return (
			<SelectControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ label }
				help={ help }
				value={ value }
				options={
					options ??
					definition.enum.map( ( option ) => ( {
						label: option,
						value: option,
					} ) )
				}
				onChange={ onChange }
			/>
		);
	}

	return (
		<TextControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			label={ label }
			help={ help }
			value={ value ?? '' }
			onChange={ onChange }
		/>
	);
}

/**
 * A font size of the tag cloud with its unit, as the core Tag Cloud block offers its
 * smallest and largest size.
 *
 * @since 1.0.2
 *
 * @param {Object}                  props          Properties.
 * @param {string}                  props.label    Label.
 * @param {string}                  props.value    Size with unit, e.g. `8pt`.
 * @param {(value: string) => void} props.onChange Called with the new size.
 * @return {Element} Control.
 */
function FontSizeControl( { label, value, onChange } ) {
	const [ availableUnits ] = useSettings( 'spacing.units' );
	const units = useCustomUnits( {
		availableUnits: availableUnits
			? [ ...availableUnits, 'pt' ]
			: [ '%', 'px', 'em', 'rem', 'pt' ],
	} );

	return (
		<UnitControl
			__next40pxDefaultSize
			label={ label }
			value={ value }
			units={ units }
			min={ 0.1 }
			max={ 100 }
			onChange={ ( next ) => {
				// As core: a size without a number is not stored.
				if ( Number.isFinite( parseFloat( next ) ) ) {
					onChange( next );
				}
			} }
		/>
	);
}

/**
 * Returns the titles of the blocks inside a block that do not support client navigation, as
 * core's Query Loop finds them (`useUnsupportedBlocks()` in
 * `packages/block-library/src/query/utils.js`).
 *
 * @since 1.1.0
 *
 * @param {string} clientId Client ID of the list.
 * @return {string[]} Block titles.
 */
export function useUnsupportedBlocks( clientId ) {
	// One string, so the selector returns an equal value while the blocks stay the same.
	const titles = useSelect(
		( select ) => {
			const { getClientIdsOfDescendants, getBlockName } =
				select( blockEditorStore );
			const { getBlockSupport, getBlockType } = select( blocksStore );
			const found = new Set();
			getClientIdsOfDescendants( clientId ).forEach( ( id ) => {
				const name = getBlockName( id );
				if (
					! Object.is(
						getBlockSupport( name, 'interactivity' ),
						true
					) &&
					! getBlockSupport( name, 'interactivity.clientNavigation' )
				) {
					found.add( getBlockType( name )?.title || name );
				}
			} );
			return [ ...found ].join( '\n' );
		},
		[ clientId ]
	);

	return titles ? titles.split( '\n' ) : [];
}

/**
 * The switch of `enhancedPagination`, as core's Query Loop shows it: "Reload full page", off
 * when the list pages without a reload, and locked while a block inside does not support it.
 *
 * @since 1.1.0
 *
 * @param {Object}                   props          Properties.
 * @param {string}                   props.clientId Client ID of the list.
 * @param {string}                   props.label    Label.
 * @param {boolean}                  props.value    Whether the list pages without a reload.
 * @param {(value: boolean) => void} props.onChange Called with the new value.
 * @return {Element} Control.
 */
function EnhancedPaginationControl( { clientId, label, value, onChange } ) {
	const unsupported = useUnsupportedBlocks( clientId );
	const help = unsupported.length
		? sprintf(
				/* translators: %s: A list of block titles. */
				__(
					"Some blocks aren't supported: %s. Remove them to change this setting.",
					'easyq'
				),
				/* translators: Used between list items, there is a space after the comma. */
				unsupported.join( __( ', ', 'easyq' ) ) // eslint-disable-line @wordpress/i18n-no-flanking-whitespace
			)
		: __(
				'Reload the full page—instead of just the list—when visitors navigate between pages.',
				'easyq'
			);

	return (
		<ToggleControl
			__nextHasNoMarginBottom
			label={ label }
			help={ help }
			checked={ ! value }
			disabled={ unsupported.length > 0 }
			onChange={ ( reload ) => onChange( ! reload ) }
		/>
	);
}

/**
 * Sidebar with a control for every simple attribute of a block.
 *
 * @since 1.0.0
 *
 * @param {Object}                       props               Properties.
 * @param {Object}                       props.metadata      Block metadata.
 * @param {Object}                       props.attributes    Block attributes.
 * @param {(attributes: Object) => void} props.setAttributes Updates attributes.
 * @param {string}                       props.clientId      Client ID of the block.
 * @return {Element|null} Sidebar.
 */
export default function Inspector( {
	metadata,
	attributes,
	setAttributes,
	clientId,
} ) {
	const names = Object.keys( metadata.attributes ?? {} ).filter(
		( name ) =>
			LABELS[ name ] && ( SHOWN_IF[ name ]?.( attributes ) ?? true )
	);
	if ( ! names.length ) {
		return null;
	}

	const control = ( name ) => (
		<AttributeControl
			key={ name }
			clientId={ clientId }
			blockName={ metadata.name }
			name={ name }
			definition={ metadata.attributes[ name ] }
			value={ attributes[ name ] }
			attributes={ attributes }
			setAttributes={ setAttributes }
		/>
	);
	const settings = names.filter( ( name ) => ! ADVANCED.includes( name ) );
	const advanced = names.filter( ( name ) => ADVANCED.includes( name ) );

	// The element of a block and the reload of a list stand under Advanced, as in core's blocks.
	return (
		<>
			{ settings.length > 0 && (
				<InspectorControls>
					<PanelBody title={ __( 'Settings', 'easyq' ) }>
						{ settings.map( control ) }
					</PanelBody>
				</InspectorControls>
			) }
			{ advanced.length > 0 && (
				<InspectorControls group="advanced">
					{ advanced.map( control ) }
				</InspectorControls>
			) }
		</>
	);
}
