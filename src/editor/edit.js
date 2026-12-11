/**
 * Editor components of the easyQ blocks.
 *
 * @since 1.0.0
 */
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AlignmentControl,
	BlockContextProvider,
	BlockControls,
	HeadingLevelDropdown,
	useBlockProps,
	useInnerBlocksProps,
	InspectorControls,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	SelectControl,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
// eslint-disable-next-line @wordpress/no-unsafe-wp-apis -- What the Server Side Render component of core sends.
import { __experimentalSanitizeBlockAttributes as sanitizeBlockAttributes } from '@wordpress/blocks';
import { useDebounce, useDisabled } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import { dateI18n, getSettings as getDateSettings } from '@wordpress/date';
import { RawHTML, useEffect, useState } from '@wordpress/element';
import ServerSideRender from '@wordpress/server-side-render';

import Inspector, { UserPicker, useUnsupportedBlocks } from './inspector';
import { questionsPath, usersPath, useEasyQ } from './data';
import {
	ANSWER_LIST,
	COMMENT_LIST,
	QUESTION_ITEM,
	QUESTION_LIST,
	QUESTION_PAGE,
	USER_ITEM,
	USER_LIST,
	USER_PAGE,
} from './templates';

/**
 * Shows a short text in place of a block that only has content on Q&A pages.
 *
 * A block that renders a heading shows its text as that heading, so the level and the
 * heading styles of the theme are seen in the canvas, as the core Query Title block does:
 * the block itself is the heading (`element` is true), or the heading stands in it.
 *
 * @since 1.0.0
 *
 * @param {Object}  props         Properties.
 * @param {string}  props.label   Text.
 * @param {number}  props.level   Heading level, if the block renders a heading.
 * @param {boolean} props.element Whether the block itself is the heading.
 * @param {string}  props.tagName Element of the block.
 * @return {Element} Placeholder.
 */
function Placeholder( { label, level, element = false, tagName = 'div' } ) {
	const blockProps = useBlockProps();
	const Heading = level >= 1 && level <= 6 ? `h${ level }` : null;
	const Tag = tagName;
	if ( Heading && element ) {
		return <Heading { ...blockProps }>{ label }</Heading>;
	}

	return (
		<Tag { ...blockProps }>
			{ Heading ? <Heading>{ label }</Heading> : <p>{ label }</p> }
		</Tag>
	);
}

/**
 * Formats the time of a post for a preview in the date format of the site, as the
 * preview of the date block; the REST API gives the time in UTC without offset.
 *
 * @since 1.0.2
 *
 * @param {string} dateGmt Time in UTC.
 * @return {string} Date.
 */
function activityDate( dateGmt ) {
	return dateI18n( getDateSettings().formats.date, `${ dateGmt }Z` );
}

/**
 * A link of a preview that goes nowhere in the editor, as the core Author Name block
 * previews its link.
 *
 * @since 1.0.2
 *
 * @param {Object} props          Properties.
 * @param {string} props.children Text.
 * @return {Element} Link.
 */
function PseudoLink( { children } ) {
	return (
		<a
			href="#easyq-pseudo-link"
			onClick={ ( event ) => event.preventDefault() }
		>
			{ children }
		</a>
	);
}

/**
 * Heading level dropdown in the block toolbar, as in the core heading blocks.
 *
 * @since 1.0.0
 *
 * @param {Object}                       props               Properties.
 * @param {Object}                       props.attributes    Attributes.
 * @param {(attributes: Object) => void} props.setAttributes Updates attributes.
 * @return {Element} Toolbar control.
 */
function HeadingLevel( { attributes, setAttributes } ) {
	return (
		<BlockControls group="block">
			<HeadingLevelDropdown
				value={ attributes.level }
				options={ attributes.levelOptions }
				onChange={ ( level ) => setAttributes( { level } ) }
			/>
		</BlockControls>
	);
}

/**
 * Preview of one field of the post from block context.
 *
 * @since 1.0.0
 *
 * @param {Object} props            Properties.
 * @param {string} props.name       Block name.
 * @param {Object} props.attributes Attributes.
 * @param {Object} props.context    Block context.
 * @param {string} props.title      Block title, shown without post.
 * @return {Element} Preview.
 */
function FieldPreview( { name, attributes, context, title } ) {
	// `textAlign` of the Post Author block is an attribute, as in core.
	const blockProps = useBlockProps( {
		className: attributes.textAlign
			? `has-text-align-${ attributes.textAlign }`
			: undefined,
	} );
	const postId = context[ 'easyq/postId' ];
	const post = useEasyQ( postId ? `posts/${ postId }` : null );
	// The bio comes with the profile of the author, as core's Post Author reads it.
	const author = useEasyQ(
		name === 'easyq/post-author' && attributes.showBio && post?.author?.id
			? `users/${ post.author.id }`
			: null
	);

	if ( ! post ) {
		return (
			<div { ...blockProps }>
				<p>{ title }</p>
			</div>
		);
	}

	switch ( name ) {
		case 'easyq/post-title': {
			const Tag = `h${ attributes.level || 2 }`;
			return post.title ? (
				<Tag { ...blockProps }>
					<RawHTML>{ post.title.rendered }</RawHTML>
				</Tag>
			) : null;
		}
		case 'easyq/post-content': {
			const Tag = attributes.tagName || 'div';
			return (
				<Tag { ...blockProps }>
					<RawHTML>{ post.content.rendered }</RawHTML>
				</Tag>
			);
		}
		case 'easyq/post-excerpt':
			if ( ! attributes.moreText ) {
				return <p { ...blockProps }>{ post.excerpt }</p>;
			}
			// As the server renders `moreText`: on its own line or after the excerpt.
			return attributes.showMoreOnNewLine === false ? (
				<div { ...blockProps }>
					<p className="wp-block-post-excerpt__excerpt">
						{ post.excerpt }{ ' ' }
						<PseudoLink>{ attributes.moreText }</PseudoLink>
					</p>
				</div>
			) : (
				<div { ...blockProps }>
					<p className="wp-block-post-excerpt__excerpt">
						{ post.excerpt }
					</p>
					<p className="wp-block-post-excerpt__more-text">
						<PseudoLink>{ attributes.moreText }</PseudoLink>
					</p>
				</div>
			);
		case 'easyq/post-votes':
			// The count alone, as the server renders it without buttons.
			if ( attributes.showButtons === false ) {
				return (
					<div { ...blockProps }>
						{ attributes.display === 'separated'
							? sprintf(
									/* translators: 1: number of upvotes, 2: number of downvotes. */
									__( '%1$s up, %2$s down', 'easyq' ),
									post.votes.up,
									post.votes.down
								)
							: sprintf(
									/* translators: %s: number of votes. */
									_n(
										'%s vote',
										'%s votes',
										Math.abs( post.votes.net ),
										'easyq'
									),
									post.votes.net
								) }
					</div>
				);
			}
			return attributes.display === 'separated' ? (
				<div { ...blockProps }>
					<span aria-hidden="true">▲</span>
					<span>{ post.votes.up }</span>
					<span aria-hidden="true">▼</span>
					<span>{ post.votes.down }</span>
				</div>
			) : (
				<div { ...blockProps }>
					<span aria-hidden="true">▲</span>
					<span>{ post.votes.net }</span>
					<span aria-hidden="true">▼</span>
				</div>
			);
		case 'easyq/post-answer-count':
			return (
				<div { ...blockProps }>
					{ sprintf(
						/* translators: %s: number of answers. */
						_n(
							'%s answer',
							'%s answers',
							post.answer_count ?? 0,
							'easyq'
						),
						post.answer_count ?? 0
					) }
				</div>
			);
		case 'easyq/post-extra':
			// Empty while the field is off or the question has no value: the block title shows
			// where the value would appear.
			return (
				<div { ...blockProps }>
					{ post.extra?.rendered || <p>{ title }</p> }
				</div>
			);
		case 'easyq/post-view-count':
			return (
				<div { ...blockProps }>
					{ sprintf(
						/* translators: %s: number of views. */
						_n( '%s view', '%s views', post.views ?? 0, 'easyq' ),
						post.views ?? 0
					) }
				</div>
			);
		case 'easyq/post-date':
			// The REST API gives the time in UTC without offset.
			const time = (
				<time dateTime={ post.date_gmt }>
					{ dateI18n(
						attributes.format || getDateSettings().formats.date,
						`${ post.date_gmt }Z`
					) }
				</time>
			);
			return (
				<div { ...blockProps }>
					{ attributes.isLink ? (
						<PseudoLink>{ time }</PseudoLink>
					) : (
						time
					) }
				</div>
			);
		case 'easyq/post-author':
			return (
				<div { ...blockProps }>
					{ attributes.showAvatar && post.author.avatar && (
						<img
							src={ post.author.avatar }
							alt=""
							width={ attributes.avatarSize }
							height={ attributes.avatarSize }
						/>
					) }
					{ attributes.byline && (
						<p className="wp-block-post-author__byline">
							{ attributes.byline }
						</p>
					) }
					{ attributes.isLink === false || ! post.author.id ? (
						<span>{ post.author.name }</span>
					) : (
						// As the core Author Name block, a link that goes nowhere in the editor.
						<a
							href="#post-author-pseudo-link"
							onClick={ ( event ) => event.preventDefault() }
						>
							{ post.author.name }
						</a>
					) }
					{ attributes.showBio && author?.description && (
						<p className="wp-block-post-author__bio">
							{ author.description }
						</p>
					) }
				</div>
			);
		case 'easyq/post-tags':
			return post.tags?.length ? (
				<div { ...blockProps }>
					{ attributes.prefix }
					{ post.tags.join( attributes.separator ?? ', ' ) }
					{ attributes.suffix }
				</div>
			) : null;
		case 'easyq/post-category':
			return post.category ? (
				<div { ...blockProps }>
					{ attributes.prefix }
					{ post.category.title }
					{ attributes.suffix }
				</div>
			) : null;
		case 'easyq/post-activity':
			return (
				<div { ...blockProps }>
					{ attributes.showAuthor
						? sprintf(
								/* translators: 1: when it happened, e.g. "5 minutes ago", 2: who did it. */
								__( 'asked %1$s by %2$s', 'easyq' ),
								activityDate( post.date_gmt ),
								post.author.name
							)
						: sprintf(
								/* translators: %s: when it happened, e.g. "5 minutes ago". */
								__( 'asked %s', 'easyq' ),
								activityDate( post.date_gmt )
							) }
				</div>
			);
		default:
			return (
				<div { ...blockProps }>
					<p>{ title }</p>
				</div>
			);
	}
}

/**
 * Preview of one part of the user from block context.
 *
 * @since 1.0.0
 *
 * @param {Object} props            Properties.
 * @param {string} props.name       Block name.
 * @param {Object} props.attributes Attributes.
 * @param {Object} props.context    Block context.
 * @param {string} props.title      Block title, shown without user.
 * @return {Element} Preview.
 */
function UserFieldPreview( { name, attributes, context, title } ) {
	const blockProps = useBlockProps();
	const userId = context[ 'easyq/userId' ];
	const user = useEasyQ( userId ? `users/${ userId }` : null );

	if ( ! user ) {
		return (
			<div { ...blockProps }>
				<p>{ title }</p>
			</div>
		);
	}

	const term = ( label, value ) => [
		<dt key={ `${ label }-term` }>{ label }</dt>,
		<dd key={ `${ label }-value` }>{ value }</dd>,
	];

	switch ( name ) {
		case 'easyq/user-name':
			return <div { ...blockProps }>{ user.name }</div>;
		case 'easyq/user-avatar':
			return (
				<div { ...blockProps }>
					{ /* No picture while the site shows no avatars: the page shows none either. */ }
					{ user.avatar && (
						<img
							src={ user.avatar }
							alt=""
							width={ attributes.avatarSize }
							height={ attributes.avatarSize }
						/>
					) }
				</div>
			);
		case 'easyq/user-points':
			return (
				<div { ...blockProps }>
					{ sprintf(
						/* translators: %s: number of points. */
						_n( '%s point', '%s points', user.points, 'easyq' ),
						user.points
					) }
					{ attributes.showRank &&
						user.rank &&
						' ' +
							sprintf(
								/* translators: %s: rank of the user by points. */
								__( '(ranked #%s)', 'easyq' ),
								user.rank
							) }
				</div>
			);
		case 'easyq/user-title':
			return user.title ? (
				<div { ...blockProps }>{ user.title }</div>
			) : null;
		case 'easyq/user-fields': {
			const fields = ( user.fields ?? [] ).filter(
				( field ) =>
					! Array.isArray( attributes.rows ) ||
					attributes.rows.includes( field.name )
			);
			return fields.length ? (
				<dl { ...blockProps }>
					{ fields.flatMap( ( field ) =>
						term( field.label, field.value )
					) }
				</dl>
			) : (
				<div { ...blockProps }>
					<p>{ title }</p>
				</div>
			);
		}
		case 'easyq/user-stats': {
			const shown = ( row ) =>
				! Array.isArray( attributes.rows ) ||
				attributes.rows.includes( row );
			return (
				<dl { ...blockProps }>
					{ shown( 'level' ) &&
						term( __( 'Level', 'easyq' ), user.level ) }
					{ shown( 'points' ) &&
						term( __( 'Points', 'easyq' ), user.points ) }
					{ shown( 'questions' ) &&
						term(
							__( 'Questions', 'easyq' ),
							user.counts.questions
						) }
					{ shown( 'answers' ) &&
						term( __( 'Answers', 'easyq' ), user.counts.answers ) }
					{ shown( 'comments' ) &&
						term(
							__( 'Comments', 'easyq' ),
							user.counts.comments
						) }
				</dl>
			);
		}
		case 'easyq/user-navigation':
			return (
				<nav { ...blockProps }>
					<PseudoLink>{ __( 'Profile', 'easyq' ) }</PseudoLink>{ ' ' }
					<PseudoLink>{ __( 'Questions', 'easyq' ) }</PseudoLink>{ ' ' }
					<PseudoLink>{ __( 'Answers', 'easyq' ) }</PseudoLink>{ ' ' }
					<PseudoLink>
						{ __( 'Recent activity', 'easyq' ) }
					</PseudoLink>
				</nav>
			);
		default:
			return (
				<div { ...blockProps }>
					<p>{ title }</p>
				</div>
			);
	}
}

/**
 * Renders inner blocks with a user as context.
 *
 * @since 1.0.0
 *
 * @param {Object}           props              Properties.
 * @param {number|undefined} props.userId       User ID for the context.
 * @param {Array}            props.template     Default inner blocks.
 * @param {string}           props.tagName      Element of the wrapper.
 * @param {string|boolean}   props.templateLock Lock of the inner blocks, as core's Group block passes it.
 * @return {Element} Inner blocks.
 */
function UserContextBlocks( {
	userId,
	template,
	tagName = 'div',
	templateLock,
} ) {
	const innerBlocksProps = useInnerBlocksProps( useBlockProps(), {
		template,
		templateLock,
	} );
	const Tag = tagName;

	return (
		<BlockContextProvider value={ { 'easyq/userId': userId } }>
			<Tag { ...innerBlocksProps } />
		</BlockContextProvider>
	);
}

/**
 * Renders inner blocks with a post as context.
 *
 * @since 1.0.0
 *
 * @param {Object}           props              Properties.
 * @param {number|undefined} props.postId       Post ID for the context.
 * @param {Array}            props.template     Default inner blocks.
 * @param {string}           props.tagName      Element of the wrapper.
 * @param {string|boolean}   props.templateLock Lock of the inner blocks, as core's Group block passes it.
 * @return {Element} Inner blocks.
 */
function PostContextBlocks( {
	postId,
	template,
	tagName = 'div',
	templateLock,
} ) {
	const innerBlocksProps = useInnerBlocksProps( useBlockProps(), {
		template,
		templateLock,
	} );
	const Tag = tagName;

	return (
		<BlockContextProvider value={ { 'easyq/postId': postId } }>
			<Tag { ...innerBlocksProps } />
		</BlockContextProvider>
	);
}

/**
 * Block types whose lists page on their own and need an ID, unique on the page.
 *
 * @since 1.0.0
 */
const LIST_TYPES = [
	'easyq/question-query',
	'easyq/answer-list',
	'easyq/user-query',
];

/**
 * Container that gives its block a query ID, unique on the page.
 *
 * Like the core Query Loop, a new list gets an ID in the editor; unlike it, the ID skips those
 * of the other lists, so a list inserted twice from a pattern, or next to one from an earlier
 * session, still pages on its own. Lists inserted together take the free IDs in their order.
 * IDs start at 100, above those of the templates.
 *
 * @since 1.0.0
 *
 * @param {Object}                       props               Properties.
 * @param {string}                       props.clientId      Client ID of the block.
 * @param {Object}                       props.attributes    Attributes.
 * @param {(attributes: Object) => void} props.setAttributes Updates attributes.
 * @param {Array}                        props.template      Default inner blocks.
 * @return {Element} Container.
 */
function ListContainer( { clientId, attributes, setAttributes, template } ) {
	const unsupported = useUnsupportedBlocks( clientId );
	// The store by its name: the editor always loads it, and the plugin does not bundle the package.
	const { createNotice } = useDispatch( 'core/notices' );
	const { __unstableMarkNextChangeAsNotPersistent: markNotPersistent } =
		useDispatch( blockEditorStore );

	// As core's Query Loop: a block inside without client navigation switches the reload back on.
	useEffect( () => {
		if ( ! attributes.enhancedPagination || ! unsupported.length ) {
			return;
		}
		markNotPersistent();
		setAttributes( { enhancedPagination: false } );
		createNotice(
			'info',
			sprintf(
				/* translators: %s: A list of block titles. */
				__(
					'"Reload full page" was enabled because some blocks inside the list aren\'t supported: %s.',
					'easyq'
				),
				/* translators: Used between list items, there is a space after the comma. */
				unsupported.join( __( ', ', 'easyq' ) ) // eslint-disable-line @wordpress/i18n-no-flanking-whitespace
			),
			{ type: 'snackbar', id: 'easyq-enhanced-pagination-disabled' }
		);
	}, [
		attributes.enhancedPagination,
		unsupported,
		markNotPersistent,
		setAttributes,
		createNotice,
	] );

	// One string, so the selector returns an equal value while the lists stay the same:
	// the IDs in use, and the lists still without one.
	const lists = useSelect( ( select ) => {
		const {
			getClientIdsWithDescendants,
			getBlockName,
			getBlockAttributes,
		} = select( blockEditorStore );
		const ids = getClientIdsWithDescendants().filter( ( id ) =>
			LIST_TYPES.includes( getBlockName( id ) )
		);
		const queryId = ( id ) => getBlockAttributes( id )?.queryId;
		return [
			ids.map( queryId ).filter( Number.isFinite ).join( ',' ),
			ids
				.filter( ( id ) => ! Number.isFinite( queryId( id ) ) )
				.join( ',' ),
		].join( '|' );
	}, [] );

	useEffect( () => {
		if ( Number.isFinite( attributes.queryId ) ) {
			return;
		}
		const [ usedIds, waiting ] = lists.split( '|' );
		const used = new Set( usedIds.split( ',' ).map( Number ) );
		const position = Math.max(
			0,
			waiting.split( ',' ).indexOf( clientId )
		);
		// The free ID at the position of this list among those without one.
		let queryId = 99;
		for ( let free = -1; free < position; ) {
			queryId++;
			if ( ! used.has( queryId ) ) {
				free++;
			}
		}
		setAttributes( { queryId } );
	}, [ attributes.queryId, clientId, lists, setAttributes ] );

	const Tag = attributes.tagName || 'div';

	return <Tag { ...useInnerBlocksProps( useBlockProps(), { template } ) } />;
}

/**
 * Returns the options of a category select, with subcategories indented below their parent.
 *
 * @since 1.0.0
 *
 * @param {Array|undefined} categories Categories from the REST API.
 * @param {number|null}     parent     Parent category.
 * @param {number}          depth      Depth of the parent.
 * @return {Array<{value: string, label: string}>} Options.
 */
function categoryOptions( categories, parent = null, depth = 0 ) {
	if ( ! Array.isArray( categories ) ) {
		return [];
	}

	return categories
		.filter( ( category ) => ( category.parent ?? null ) === parent )
		.flatMap( ( category ) => [
			{
				value: String( category.id ),
				label: '— '.repeat( depth ) + category.title,
			},
			...categoryOptions( categories, category.id, depth + 1 ),
		] );
}

/**
 * Settings of a question list.
 *
 * @since 1.0.0
 *
 * @param {Object}                       props               Properties.
 * @param {Object}                       props.attributes    Attributes.
 * @param {(attributes: Object) => void} props.setAttributes Updates attributes.
 * @return {Element} Sidebar.
 */
function QueryInspector( { attributes, setAttributes } ) {
	const query = attributes.query ?? {};
	// Every category, page by page, as core's selector of hierarchical terms loads them.
	const categories = useEasyQ( 'categories?per_page=-1' );
	const update = ( change ) =>
		setAttributes( { query: { ...query, ...change } } );

	return (
		<InspectorControls>
			<PanelBody title={ __( 'Questions', 'easyq' ) }>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Questions of the current page', 'easyq' ) }
					help={ __(
						'Shows the questions of the Q&A page, e.g. of the tag or category.',
						'easyq'
					) }
					checked={ !! query.inherit }
					onChange={ ( inherit ) => update( { inherit } ) }
				/>
				{ ! query.inherit && (
					<>
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Questions', 'easyq' ) }
							value={ query.source }
							options={ [
								{
									label: __( 'Recent', 'easyq' ),
									value: 'recent',
								},
								{ label: __( 'Hot', 'easyq' ), value: 'hot' },
								{
									label: __( 'Most votes', 'easyq' ),
									value: 'votes',
								},
								{
									label: __( 'Most answers', 'easyq' ),
									value: 'answers',
								},
								{
									label: __( 'Most views', 'easyq' ),
									value: 'views',
								},
								{
									label: __( 'Without answers', 'easyq' ),
									value: 'unanswered',
								},
								{
									label: __(
										'Without selected answer',
										'easyq'
									),
									value: 'unselected',
								},
								{
									label: __(
										'Without upvoted answers',
										'easyq'
									),
									value: 'unupvoted',
								},
								{
									label: __(
										'Recent questions and answers',
										'easyq'
									),
									value: 'recent_qa',
								},
								{
									label: __( 'Recent activity', 'easyq' ),
									value: 'activity',
								},
								{
									label: __( 'Recently answered', 'easyq' ),
									value: 'recent_answers',
								},
								{
									label: __( 'Recently commented', 'easyq' ),
									value: 'recent_comments',
								},
								{
									label: __(
										'Favorites of the visitor',
										'easyq'
									),
									value: 'favorites',
								},
								{
									label: __(
										'Related to the question of the page',
										'easyq'
									),
									value: 'related',
								},
							] }
							onChange={ ( source ) => update( { source } ) }
						/>
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Category', 'easyq' ) }
							value={ String( query.category ?? 0 ) }
							options={ [
								{
									value: '0',
									label: __( 'All categories', 'easyq' ),
								},
								...categoryOptions( categories ),
							] }
							onChange={ ( category ) =>
								update( { category: Number( category ) } )
							}
						/>
						<UserPicker
							label={ __( 'Author', 'easyq' ) }
							help={ __(
								'Empty shows the questions of everyone.',
								'easyq'
							) }
							value={ query.author ?? 0 }
							onChange={ ( author ) => update( { author } ) }
						/>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Tag', 'easyq' ) }
							value={ query.tag ?? '' }
							onChange={ ( tag ) => update( { tag } ) }
						/>
					</>
				) }
				<RangeControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'Questions per page (0 for the default)',
						'easyq'
					) }
					value={ query.perPage ?? 0 }
					min={ 0 }
					max={ 100 }
					onChange={ ( perPage ) => update( { perPage } ) }
				/>
			</PanelBody>
		</InspectorControls>
	);
}

/**
 * Settings of a user list.
 *
 * @since 1.0.0
 *
 * @param {Object}                       props               Properties.
 * @param {Object}                       props.attributes    Attributes.
 * @param {(attributes: Object) => void} props.setAttributes Updates attributes.
 * @return {Element} Sidebar.
 */
function UserQueryInspector( { attributes, setAttributes } ) {
	const query = attributes.query ?? {};
	const update = ( change ) =>
		setAttributes( { query: { ...query, ...change } } );

	return (
		<InspectorControls>
			<PanelBody title={ __( 'Users', 'easyq' ) }>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Sort order of the current page', 'easyq' ) }
					help={ __(
						'Lets visitors switch between top, newest and special users on the users page.',
						'easyq'
					) }
					checked={ !! query.inherit }
					onChange={ ( inherit ) => update( { inherit } ) }
				/>
				{ ! query.inherit && (
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Users', 'easyq' ) }
						value={ query.sort ?? 'points' }
						options={ [
							{
								label: __( 'Top users by points', 'easyq' ),
								value: 'points',
							},
							{
								label: __( 'Newest users', 'easyq' ),
								value: 'newest',
							},
							{
								label: __( 'Special users', 'easyq' ),
								value: 'special',
							},
							{
								label: __(
									'Favorites of the visitor',
									'easyq'
								),
								value: 'favorites',
							},
						] }
						onChange={ ( sort ) => update( { sort } ) }
					/>
				) }
				<RangeControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'Users per page (0 for the default)',
						'easyq'
					) }
					value={ query.perPage ?? 0 }
					min={ 0 }
					max={ 100 }
					onChange={ ( perPage ) => update( { perPage } ) }
				/>
			</PanelBody>
		</InspectorControls>
	);
}

/**
 * Returns the editor component of a block.
 *
 * @since 1.0.0
 *
 * @param {Object} metadata Block metadata.
 * @return {(props: Object) => Element} Edit component.
 */
export default function editFor( metadata ) {
	const name = metadata.name;

	return function Edit( props ) {
		const { attributes, setAttributes, context } = props;
		const inspector = (
			<>
				{ metadata.attributes?.level && (
					<HeadingLevel
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				) }
				{ metadata.attributes?.textAlign && (
					// As core's Post Author, whose alignment is still an attribute.
					<BlockControls group="block">
						<AlignmentControl
							value={ attributes.textAlign }
							onChange={ ( textAlign ) =>
								setAttributes( { textAlign } )
							}
						/>
					</BlockControls>
				) }
				<Inspector
					metadata={ metadata }
					attributes={ attributes }
					setAttributes={ setAttributes }
					clientId={ props.clientId }
				/>
			</>
		);

		switch ( name ) {
			case 'easyq/question-query':
				return (
					<>
						{ inspector }
						<QueryInspector { ...props } />
						<ListContainer
							{ ...props }
							template={ QUESTION_LIST }
						/>
					</>
				);
			case 'easyq/question-template':
				return <QuestionTemplateEdit context={ context } />;
			case 'easyq/question':
				return (
					<>
						{ inspector }
						<QuestionEdit
							questionId={ attributes.questionId }
							tagName={ attributes.tagName }
							templateLock={ attributes.templateLock }
						/>
					</>
				);
			case 'easyq/answer-list':
				return (
					<>
						{ inspector }
						<ListContainer { ...props } template={ ANSWER_LIST } />
					</>
				);
			case 'easyq/answer-template':
				return <ChildTemplateEdit context={ context } type="answers" />;
			case 'easyq/comment-list':
				return (
					<>
						{ inspector }
						<CommentListEdit tagName={ attributes.tagName } />
					</>
				);
			case 'easyq/comment-template':
				return (
					<ChildTemplateEdit context={ context } type="comments" />
				);
			case 'easyq/user-query':
				return (
					<>
						{ inspector }
						<UserQueryInspector { ...props } />
						<ListContainer { ...props } template={ USER_LIST } />
					</>
				);
			case 'easyq/user-template':
				return <UserTemplateEdit context={ context } />;
			case 'easyq/user':
				return (
					<>
						{ inspector }
						<UserEdit
							userId={ attributes.userId }
							tagName={ attributes.tagName }
							templateLock={ attributes.templateLock }
						/>
					</>
				);
			// These blocks need the visitor, a question or a signed link, so the server renders nothing in the editor.
			case 'easyq/favorite-button':
			case 'easyq/messages':
			case 'easyq/user-wall':
			case 'easyq/unsubscribe':
				return (
					<>
						{ inspector }
						<Placeholder
							label={ metadata.title }
							tagName={ attributes.tagName }
						/>
					</>
				);
			case 'easyq/account':
			case 'easyq/tag-cloud':
				return (
					<>
						{ inspector }
						<ServerElement
							name={ name }
							attributes={ attributes }
							title={ metadata.title }
							tagName="p"
						/>
					</>
				);
			case 'easyq/search':
			case 'easyq/ask-box':
			case 'easyq/categories':
			case 'easyq/related-questions':
				return (
					<>
						{ inspector }
						<ServerElement
							name={ name }
							attributes={ attributes }
							title={ metadata.title }
						/>
					</>
				);
			case 'easyq/tags':
			case 'easyq/activity-count':
			case 'easyq/sort-navigation':
			case 'easyq/ask-form':
				return (
					<>
						{ inspector }
						<ServerRendered
							name={ name }
							attributes={ attributes }
						/>
					</>
				);
			default:
				if ( name.startsWith( 'easyq/user-' ) ) {
					return (
						<>
							{ inspector }
							<UserFieldPreview
								name={ name }
								attributes={ attributes }
								context={ context }
								title={ metadata.title }
							/>
						</>
					);
				}

				if ( name.startsWith( 'easyq/post-' ) ) {
					return (
						<>
							{ inspector }
							<FieldPreview
								name={ name }
								attributes={ attributes }
								context={ context }
								title={ metadata.title }
							/>
						</>
					);
				}

				return (
					<>
						{ inspector }
						<Placeholder
							label={ metadata.title }
							level={
								attributes.showTitle === false
									? undefined
									: attributes.level
							}
							element={ name === 'easyq/page-title' }
						/>
					</>
				);
		}
	};
}

/**
 * Editor of the comment list.
 *
 * @since 1.0.0
 *
 * @param {Object} props         Properties.
 * @param {string} props.tagName Element of the list.
 * @return {Element} Comment list.
 */
function CommentListEdit( { tagName = 'div' } ) {
	const Tag = tagName;

	return (
		<Tag
			{ ...useInnerBlocksProps( useBlockProps(), {
				template: COMMENT_LIST,
			} ) }
		/>
	);
}

/**
 * Preview rendered by the server, for blocks that do not depend on a post.
 *
 * As in the core Archives block, the wrapper of the editor carries the block supports and the
 * server renders without them, so colors, spacing and typography apply once; the preview is
 * disabled, so its links and forms do not leave the editor.
 *
 * @since 1.0.0
 *
 * @param {Object} props            Properties.
 * @param {string} props.name       Block name.
 * @param {Object} props.attributes Attributes.
 * @return {Element} Preview.
 */
function ServerRendered( { name, attributes } ) {
	const blockProps = useBlockProps( { ref: useDisabled() } );

	return (
		<div { ...blockProps }>
			<ServerSideRender
				block={ name }
				attributes={ attributes }
				skipBlockSupportAttributes
			/>
		</div>
	);
}

/**
 * Preview in which the element the server renders is the block itself, as in the Tag Cloud
 * block of core (`packages/block-library/src/tag-cloud/edit.js`, its `HtmlRenderer`): the
 * classes of the server, of a block style and of the design tools stand on one element, the
 * one the style sheet of core and the rules of a theme are written for. A block that sets its
 * design tools on inner elements, as core's Search block, shows them where the server puts them.
 *
 * @since 1.0.2
 *
 * @param {Object} props            Properties.
 * @param {string} props.name       Block name.
 * @param {Object} props.attributes Block attributes.
 * @param {string} props.title      Block title, shown while the server renders nothing.
 * @param {string} props.tagName    Element of the block in the editor; without it the element of
 *                                  the server, a form as `div`.
 * @return {Element} Preview.
 */
function ServerElement( { name, attributes, title, tagName } ) {
	const [ result, setResult ] = useState( {} );
	const blockProps = useBlockProps( { ref: useDisabled() } );
	// Changes that follow each other at once, as from a slider, ask the server once.
	const render = useDebounce( ( sent, isCurrent ) => {
		apiFetch( {
			path: `/wp/v2/block-renderer/${ name }?context=edit`,
			method: 'POST',
			data: { attributes: sent },
		} ).then(
			( response ) =>
				isCurrent() && setResult( { html: response?.rendered ?? '' } ),
			( error ) => isCurrent() && setResult( { error: error.message } )
		);
	}, 500 );
	const sent = JSON.stringify(
		sanitizeBlockAttributes( name, attributes ?? {} )
	);

	useEffect( () => {
		let current = true;
		render( JSON.parse( sent ), () => current );

		return () => {
			current = false;
		};
	}, [ render, sent ] );

	// The element of the server: its classes go to the block, its content into it.
	const [ , root = 'div', rootAttributes = '', inner = '' ] =
		( result.html ?? '' )
			.trim()
			.match( /^<([a-z0-9]+)\b([^>]*)>([\s\S]*)<\/\1>$/i ) ?? [];
	const Tag = tagName ?? ( root === 'form' ? 'div' : root );

	if ( result.error ) {
		return (
			<Tag { ...blockProps }>
				{ sprintf(
					/* translators: %s: error message returned when rendering the block. */
					__( 'Error: %s', 'easyq' ),
					result.error
				) }
			</Tag>
		);
	}
	if ( result.html === undefined ) {
		return (
			<Tag { ...blockProps }>
				<Spinner />
			</Tag>
		);
	}

	if ( ! inner ) {
		return (
			<div { ...blockProps }>
				<Placeholder label={ title } />
			</div>
		);
	}
	const classes = new Set( [
		...( rootAttributes.match( /\sclass="([^"]*)"/ )?.[ 1 ] ?? '' ).split(
			/\s+/
		),
		...blockProps.className.split( /\s+/ ),
	] );
	classes.delete( '' );

	return (
		<Tag
			{ ...blockProps }
			className={ [ ...classes ].join( ' ' ) }
			dangerouslySetInnerHTML={ { __html: inner } }
		/>
	);
}

/**
 * Editor of the question template: the first question of the list is shown with editable blocks.
 *
 * @since 1.0.0
 *
 * @param {Object} props         Properties.
 * @param {Object} props.context Block context with the query.
 * @return {Element} Template.
 */
function QuestionTemplateEdit( { context } ) {
	const questions = useEasyQ( questionsPath( context[ 'easyq/query' ], 1 ) );
	const first = Array.isArray( questions ) ? questions[ 0 ] : undefined;

	return (
		<PostContextBlocks
			postId={ first?.id }
			template={ QUESTION_ITEM }
			tagName="div"
		/>
	);
}

/**
 * Editor of the question block: shows the latest question or the chosen one.
 *
 * @since 1.0.0
 *
 * @param {Object}         props              Properties.
 * @param {number}         props.questionId   Chosen question, 0 for the question of the page.
 * @param {string}         props.tagName      Element of the block.
 * @param {string|boolean} props.templateLock Lock of the inner blocks.
 * @return {Element} Question.
 */
function QuestionEdit( { questionId, tagName, templateLock } ) {
	const latest = useEasyQ( questionId ? null : questionsPath( {}, 1 ) );
	const postId =
		questionId || ( Array.isArray( latest ) ? latest[ 0 ]?.id : undefined );

	return (
		<PostContextBlocks
			postId={ postId }
			template={ QUESTION_PAGE }
			tagName={ tagName || 'article' }
			templateLock={ templateLock }
		/>
	);
}

/**
 * Editor of answer and comment templates: shows the first answer or comment.
 *
 * @since 1.0.0
 *
 * @param {Object} props         Properties.
 * @param {Object} props.context Block context with the parent post.
 * @param {string} props.type    `answers` or `comments`.
 * @return {Element} Template.
 */
function ChildTemplateEdit( { context, type } ) {
	const parentId = context[ 'easyq/postId' ];
	const path =
		parentId &&
		( type === 'answers'
			? `questions/${ parentId }/answers?per_page=1`
			: `posts/${ parentId }/comments?per_page=1` );
	const children = useEasyQ( path || null );
	const first = Array.isArray( children ) ? children[ 0 ] : undefined;

	return <PostContextBlocks postId={ first?.id } template={ [] } />;
}

/**
 * Editor of the user template: the first user of the list is shown with editable blocks.
 *
 * @since 1.0.0
 *
 * @param {Object} props         Properties.
 * @param {Object} props.context Block context with the query.
 * @return {Element} Template.
 */
function UserTemplateEdit( { context } ) {
	const users = useEasyQ( usersPath( context[ 'easyq/userQuery' ] ) );
	const first = Array.isArray( users ) ? users[ 0 ] : undefined;

	return <UserContextBlocks userId={ first?.id } template={ USER_ITEM } />;
}

/**
 * Editor of the user block: shows the chosen user, or the current user as an example.
 *
 * @since 1.0.0
 *
 * @param {Object}         props              Properties.
 * @param {number}         props.userId       Chosen user, 0 for the user of the page.
 * @param {string}         props.tagName      Element of the block.
 * @param {string|boolean} props.templateLock Lock of the inner blocks.
 * @return {Element} User.
 */
function UserEdit( { userId, tagName, templateLock } ) {
	const me = useEasyQ( userId ? null : 'users/me' );

	return (
		<UserContextBlocks
			userId={ userId || me?.id }
			template={ USER_PAGE }
			tagName={ tagName || 'div' }
			templateLock={ templateLock }
		/>
	);
}
