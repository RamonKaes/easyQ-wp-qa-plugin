/**
 * Default inner blocks of the container blocks, matching the server layouts in
 * `includes/blocks/class-layouts.php`.
 *
 * Two differences are deliberate: lists get their ID from the editor instead of the
 * fixed IDs of the templates, and a user block shows the user's name where the profile
 * template shows the page title, as it may stand on any page.
 *
 * @since 1.0.0
 */

const small = { fontSize: 'small' };

// The small gap of the theme between the parts of a list row (spacing preset 20).
const gap = 'var:preset|spacing|20';

const meta = [
	'core/group',
	{
		style: { spacing: { blockGap: { top: gap } } },
		layout: { type: 'flex', flexWrap: 'wrap' },
		...small,
	},
	[
		[ 'easyq/post-tags' ],
		[ 'easyq/post-category' ],
		[ 'easyq/post-activity' ],
	],
];

export const QUESTION_ITEM = [
	[
		'core/columns',
		{},
		[
			[
				'core/column',
				{ width: '8rem' },
				[
					[
						'core/group',
						{
							style: { spacing: { blockGap: gap } },
							layout: { type: 'flex', orientation: 'vertical' },
							...small,
						},
						[
							[ 'easyq/post-votes', { showButtons: false } ],
							[ 'easyq/post-answer-count' ],
						],
					],
				],
			],
			[
				'core/column',
				{ style: { spacing: { blockGap: gap } } },
				[
					[
						'easyq/post-title',
						{ isLink: true, fontSize: 'medium' },
					],
					[ 'easyq/post-excerpt', small ],
					meta,
				],
			],
		],
	],
];

export const QUESTION_LIST = [
	[ 'easyq/question-template', {}, QUESTION_ITEM ],
	[ 'easyq/query-pagination' ],
	[ 'easyq/query-no-results' ],
];

/**
 * Returns a question or answer on the question page, as `Layouts::post_body()` does.
 *
 * @since 1.0.0
 *
 * @param {boolean} isQuestion Whether the blocks are for the question.
 * @return {Array} Blocks.
 */
const postBody = ( isQuestion ) => [
	[
		'core/columns',
		{},
		[
			[
				'core/column',
				{ width: '6rem' },
				[
					[
						'easyq/post-votes',
						{
							layout: {
								type: 'flex',
								orientation: 'vertical',
								justifyContent: 'center',
							},
							...small,
						},
					],
				],
			],
			[
				'core/column',
				{},
				[
					[ 'easyq/post-content' ],
					...( isQuestion ? [ [ 'easyq/post-extra', small ] ] : [] ),
					[
						'core/group',
						{
							layout: {
								type: 'flex',
								flexWrap: 'wrap',
								justifyContent: 'space-between',
							},
						},
						[
							[ 'easyq/post-actions', small ],
							[
								'easyq/post-author',
								isQuestion
									? small
									: { avatarSize: 40, ...small },
							],
						],
					],
					[ 'easyq/comment-list' ],
				],
			],
		],
	],
];

export const COMMENT_LIST = [
	[
		'easyq/comment-template',
		{},
		[
			[ 'easyq/post-content', small ],
			[
				'core/group',
				{ layout: { type: 'flex', flexWrap: 'wrap' }, ...small },
				[
					[ 'easyq/post-author', { showAvatar: false } ],
					[ 'easyq/post-date' ],
					[ 'easyq/post-actions', small ],
				],
			],
		],
	],
	[ 'easyq/comment-form', small ],
];

export const ANSWER_LIST = [
	[ 'easyq/answer-template', {}, postBody( false ) ],
	[ 'easyq/query-pagination' ],
];

export const QUESTION_PAGE = [
	[ 'easyq/breadcrumbs', small ],
	[ 'easyq/post-title', { level: 1 } ],
	[
		'core/columns',
		{},
		[
			[
				'core/column',
				{},
				[
					[
						'core/group',
						{
							layout: { type: 'flex', flexWrap: 'wrap' },
							...small,
						},
						[
							[ 'easyq/post-status' ],
							[ 'easyq/post-tags' ],
							[ 'easyq/post-category' ],
							[ 'easyq/post-view-count' ],
							[ 'easyq/favorite-button', small ],
						],
					],
				],
			],
		],
	],
	...postBody( true ),
	[ 'easyq/answer-list' ],
	[ 'easyq/answer-form' ],
	[
		'core/columns',
		{},
		[ [ 'core/column', {}, [ [ 'easyq/related-questions', small ] ] ] ],
	],
];

export const USER_ITEM = [
	[
		'core/columns',
		{ isStackedOnMobile: false },
		[
			[
				'core/column',
				{ width: '48px' },
				[ [ 'easyq/user-avatar', { avatarSize: 48 } ] ],
			],
			[
				'core/column',
				{},
				[
					[
						'core/group',
						{ layout: { type: 'flex', orientation: 'vertical' } },
						[
							[ 'easyq/user-name' ],
							[ 'easyq/user-points', small ],
							[ 'easyq/user-title', small ],
						],
					],
				],
			],
		],
	],
];

export const USER_LIST = [
	[
		'easyq/user-template',
		{ layout: { type: 'grid', minimumColumnWidth: '14rem' } },
		USER_ITEM,
	],
	[ 'easyq/query-pagination' ],
	[ 'easyq/query-no-results' ],
];

export const USER_PAGE = [
	[
		'core/group',
		{
			layout: {
				type: 'flex',
				flexWrap: 'wrap',
				verticalAlignment: 'center',
			},
		},
		[
			[ 'easyq/user-avatar', { avatarSize: 96 } ],
			[
				'core/group',
				{ layout: { type: 'flex', orientation: 'vertical' } },
				[
					[ 'easyq/user-name', { isLink: false } ],
					[ 'easyq/user-title', small ],
					[ 'easyq/user-points', { showRank: true, ...small } ],
					[ 'easyq/favorite-button', small ],
				],
			],
		],
	],
	[ 'easyq/user-navigation', small ],
	[ 'easyq/user-fields' ],
	[ 'easyq/user-stats', small ],
];
