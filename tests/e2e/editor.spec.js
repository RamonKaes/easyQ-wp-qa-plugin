/**
 * The easyQ blocks in the block editor: every block renders without errors,
 * and the lists preview real questions and users.
 */
const { test, expect } = require( './plugin' );
const { activatePlugin, evalPhp } = require( './plugin' );

test.describe( 'Block editor', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		// The PHP integration tests reinstall the test site, which deactivates the plugin.
		await activatePlugin( requestUtils );
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/questions',
			data: {
				title: `Question for the editor preview ${ Date.now() }`,
				content: 'Shown in the block editor.',
			},
		} );
	} );

	test( 'renders every easyQ block with a preview and without errors', async ( {
		admin,
		editor,
		page,
	} ) => {
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'console', ( message ) => {
			if ( message.type() === 'error' ) {
				errors.push( message.text() );
			}
		} );

		await admin.createNewPost();
		const names = await page.evaluate( () => {
			const types = window.wp.blocks
				.getBlockTypes()
				.filter(
					( type ) =>
						type.name.startsWith( 'easyq/' ) &&
						! type.parent &&
						! type.ancestor
				);
			window.wp.data
				.dispatch( 'core/block-editor' )
				.insertBlocks(
					types.map( ( type ) =>
						window.wp.blocks.createBlock( type.name )
					)
				);
			return types.map( ( type ) => type.name );
		} );
		expect( names.length ).toBeGreaterThan( 30 );

		// The lists load real content from the REST API.
		await expect(
			editor.canvas
				.locator( '[data-type="easyq/question-template"]' )
				.getByText( /Question for the editor preview/ )
		).toBeVisible();
		await expect(
			editor.canvas
				.locator( '[data-type="easyq/user-template"]' )
				.getByText( 'admin', { exact: true } )
		).toBeVisible();

		// No block shows the "This block has encountered an error" message.
		await expect(
			editor.canvas.locator(
				'.block-editor-block-list__block-crash-warning, .block-editor-warning'
			)
		).toHaveCount( 0 );
		expect( errors ).toEqual( [] );
	} );

	test( 'shows no picture without an address while the site shows no avatars', async ( {
		admin,
		editor,
		page,
	} ) => {
		const warnings = [];
		page.on( 'console', ( message ) => {
			if ( /non-boolean attribute/.test( message.text() ) ) {
				warnings.push( message.text() );
			}
		} );
		evalPhp( "update_option( 'show_avatars', '0' );" );
		try {
			await admin.createNewPost();
			await page.evaluate( () => {
				const { createBlock } = window.wp.blocks;
				window.wp.data.dispatch( 'core/block-editor' ).insertBlocks( [
					createBlock( 'easyq/question-query', {}, [
						createBlock( 'easyq/question-template', {}, [
							createBlock( 'easyq/post-author', {
								showAvatar: true,
							} ),
						] ),
					] ),
					createBlock( 'easyq/user-query', {}, [
						createBlock( 'easyq/user-template', {}, [
							createBlock( 'easyq/user-avatar' ),
						] ),
					] ),
				] );
			} );
			// The previews have loaded: the author's name and the user's block are there.
			await expect(
				editor.canvas
					.locator( '[data-type="easyq/post-author"]' )
					.getByText( 'admin', { exact: true } )
					.first()
			).toBeVisible();
			await expect(
				editor.canvas
					.locator( '[data-type="easyq/user-avatar"]' )
					.first()
			).toBeAttached();

			// Core leaves the avatar out of the page; an <img> without `src` is a broken picture.
			await expect(
				editor.canvas.locator( 'img:not([src])' )
			).toHaveCount( 0 );
			expect( warnings ).toEqual( [] );
		} finally {
			evalPhp( "update_option( 'show_avatars', '1' );" );
		}
	} );

	test( 'asks the server once for a preview that several blocks show', async ( {
		admin,
		editor,
		page,
	} ) => {
		// The blocks of a list item once each loaded the same question and author (F-373: a list
		// asked for one question 17 times at once, and its title waited behind the others). They
		// now show what the server renders, and the same block of the same question is asked
		// for once, however many lists show it.
		const paths = [];
		const previews = [];
		page.on( 'request', ( request ) => {
			const url = new URL( request.url() );
			const route =
				url.searchParams.get( 'rest_route' ) ??
				url.pathname.replace( /^.*\/wp-json/, '' );
			if ( route.startsWith( '/easyq/v1/' ) ) {
				url.searchParams.delete( 'rest_route' );
				url.searchParams.delete( '_locale' );
				paths.push( `${ route }?${ url.searchParams }` );
			}
			if ( route.startsWith( '/wp/v2/block-renderer/easyq/' ) ) {
				previews.push( `${ route } ${ request.postData() }` );
			}
		} );
		await admin.createNewPost();
		await page.evaluate( () => {
			const { createBlock } = window.wp.blocks;
			window.wp.data
				.dispatch( 'core/block-editor' )
				.insertBlocks( [
					createBlock( 'easyq/question-query' ),
					createBlock( 'easyq/question-query' ),
					createBlock( 'easyq/question' ),
				] );
		} );
		await expect(
			editor.canvas
				.locator(
					'[data-type="easyq/question-template"] [data-type="easyq/post-activity"]'
				)
				.getByText( 'admin' )
				.first()
		).toBeVisible();
		// The request names the question of the block context.
		await expect
			.poll( () =>
				previews.filter( ( preview ) =>
					/post-activity .*"easyq_context":\{"easyq\/postId":\d+\}/.test(
						preview
					)
				)
			)
			.toHaveLength( 1 );

		// A list inserted later takes what the editor has already loaded.
		await page.evaluate( () =>
			window.wp.data
				.dispatch( 'core/block-editor' )
				.insertBlocks(
					window.wp.blocks.createBlock( 'easyq/question-query' )
				)
		);
		await expect(
			editor.canvas
				.locator(
					'[data-type="easyq/question-template"] [data-type="easyq/post-activity"]'
				)
				.getByText( 'admin' )
		).toHaveCount( 3 );

		const repeated = [ ...paths, ...previews ].filter(
			( path, index, all ) => all.indexOf( path ) !== index
		);
		expect( repeated ).toEqual( [] );
	} );

	test( 'gives every easyQ block an icon of its own', async ( {
		admin,
		page,
	} ) => {
		await admin.createNewPost();

		const withoutIcon = await page.evaluate( () =>
			window.wp.blocks
				.getBlockTypes()
				.filter( ( type ) => type.name.startsWith( 'easyq/' ) )
				.filter(
					( type ) =>
						! type.icon?.src || type.icon.src === 'block-default'
				)
				.map( ( type ) => type.name )
		);

		expect( withoutIcon ).toEqual( [] );
	} );

	test( 'searches questions in the picker', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const title = `Needle in the haystack ${ Date.now() }`;
		await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/questions',
			data: { title, content: 'Found by the picker.' },
		} );
		await admin.createNewPost();
		await editor.insertBlock( { name: 'easyq/question' } );
		await editor.openDocumentSettingsSidebar();

		// The picker asks the REST API with the typed text, not only the first page.
		const searched = page.waitForRequest(
			( request ) =>
				/easyq(%2F|\/)v1(%2F|\/)questions/.test( request.url() ) &&
				request.url().includes( 'search=Needle' )
		);
		const picker = page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'combobox', { name: 'Question' } );
		await picker.fill( 'Needle' );
		await searched;
		await page.getByRole( 'option', { name: title } ).click();

		await expect
			.poll( () =>
				page.evaluate(
					() =>
						window.wp.data
							.select( 'core/block-editor' )
							.getSelectedBlock()?.attributes.questionId
				)
			)
			.toBeGreaterThan( 0 );
	} );

	test( 'changes block settings in the sidebar', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		await editor.insertBlock( { name: 'easyq/answer-list' } );
		await editor.openDocumentSettingsSidebar();

		const order = page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'combobox', { name: 'Order' } );
		await expect( order ).toHaveValue( '' );
		await order.selectOption( { label: 'Most votes first' } );

		await expect
			.poll( () =>
				page.evaluate(
					() =>
						window.wp.data
							.select( 'core/block-editor' )
							.getSelectedBlock()?.attributes.order
				)
			)
			.toBe( 'votes' );
	} );

	test( 'offers the options of the core counterparts', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		await editor.openDocumentSettingsSidebar();
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		// The toggles are checkboxes. One is not on every WordPress: "Default format" comes from the
		// date format picker of core, a checkbox up to WordPress 7.1 and a switch from 7.2 on
		// (F-376; measured on 7.2: the other five are checkboxes there too).
		const toggle = ( name ) =>
			'Default format' === name
				? sidebar
						.getByRole( 'checkbox', { name } )
						.or( sidebar.getByRole( 'switch', { name } ) )
				: sidebar.getByRole( 'checkbox', { name } );
		const selected = ( name ) =>
			page.evaluate(
				( attribute ) =>
					window.wp.data
						.select( 'core/block-editor' )
						.getSelectedBlock()?.attributes[ attribute ],
				name
			);

		// The date format picker of the core Date block.
		await editor.insertBlock( { name: 'easyq/post-date' } );
		await toggle( 'Default format' ).uncheck();
		await expect.poll( () => selected( 'format' ) ).not.toBe( '' );
		await toggle( 'Default format' ).check();
		await expect.poll( () => selected( 'format' ) ).toBe( '' );

		// Link options appear once the title is a link.
		await editor.insertBlock( { name: 'easyq/post-title' } );
		await expect( toggle( 'Open in new tab' ) ).toHaveCount( 0 );
		await toggle( 'Link to the question' ).check();
		await toggle( 'Open in new tab' ).check();
		await expect.poll( () => selected( 'linkTarget' ) ).toBe( '_blank' );
		await sidebar
			.getByRole( 'textbox', { name: 'Link relation' } )
			.fill( 'nofollow' );
		await expect.poll( () => selected( 'rel' ) ).toBe( 'nofollow' );

		// Fixed headings can be hidden and take another level from the toolbar.
		await editor.insertBlock( { name: 'easyq/related-questions' } );
		await toggle( 'Show heading' ).uncheck();
		await expect.poll( () => selected( 'showTitle' ) ).toBe( false );
		await editor.clickBlockToolbarButton( 'Change level' );
		await page.getByRole( 'menuitemradio', { name: 'Heading 3' } ).click();
		await expect.poll( () => selected( 'level' ) ).toBe( 3 );

		// The search field takes the options of the core Search block, and the preview follows.
		await editor.insertBlock( { name: 'easyq/search' } );
		const search = editor.canvas.locator( '[data-type="easyq/search"]' );
		await expect(
			search.getByRole( 'button', { name: 'Search' } )
		).toBeVisible();
		await sidebar
			.getByRole( 'combobox', { name: 'Button position' } )
			.selectOption( { label: 'No button' } );
		await sidebar.getByRole( 'textbox', { name: 'Label' } ).fill( 'Find' );
		await toggle( 'Show label' ).uncheck();
		await expect( search ).toHaveClass( /wp-block-search__no-button/ );
		await expect( search.getByRole( 'button' ) ).toHaveCount( 0 );
		await expect( search.locator( 'label' ) ).toHaveClass(
			/screen-reader-text/
		);
		await expect( search.locator( 'label' ) ).toHaveText( 'Find' );

		// Rows are chosen with toggles.
		await editor.insertBlock( { name: 'easyq/activity-count' } );
		await toggle( 'Users' ).uncheck();
		await expect
			.poll( () => selected( 'rows' ) )
			.toEqual( [ 'questions', 'answers', 'comments' ] );
	} );

	test( 'starts a new question list as compact as the lists of the templates', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		await editor.insertBlock( { name: 'easyq/question-query' } );

		// The default inner blocks follow `Layouts::question_list()`: the count of votes without
		// buttons and an excerpt under the title (F-325).
		const inner = () =>
			page.evaluate( () => {
				const names = [];
				const walk = ( blocks ) =>
					blocks.forEach( ( block ) => {
						names.push(
							block.name +
								( block.attributes.showButtons === false
									? ':count'
									: '' )
						);
						walk( block.innerBlocks );
					} );
				walk(
					window.wp.data.select( 'core/block-editor' ).getBlocks()
				);
				return names;
			} );
		await expect
			.poll( inner )
			.toEqual(
				expect.arrayContaining( [
					'easyq/post-votes:count',
					'easyq/post-excerpt',
				] )
			);

		// The count alone is a setting of the Votes block (F-324).
		await editor.insertBlock( { name: 'easyq/post-votes' } );
		await editor.openDocumentSettingsSidebar();
		await page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'checkbox', { name: 'Show vote buttons' } )
			.uncheck();
		await expect
			.poll( () =>
				page.evaluate(
					() =>
						window.wp.data
							.select( 'core/block-editor' )
							.getSelectedBlock()?.attributes.showButtons
				)
			)
			.toBe( false );
	} );

	test( 'offers button colors for the blocks that render buttons', async ( {
		admin,
		page,
	} ) => {
		await admin.createNewPost();

		// Colors → Button, as core's Group block offers it for the buttons inside (F-328). Core
		// renders the colors on the server either way; the support is what the editor offers.
		// Its panels differ from one version to the next, so the editor's own check is asked.
		const offered = await page.evaluate( () =>
			[
				'easyq/post-votes',
				'easyq/post-actions',
				'easyq/favorite-button',
				'core/group',
			].filter( ( name ) =>
				window.wp.blocks.hasBlockSupport( name, [ 'color', 'button' ] )
			)
		);
		expect( offered ).toEqual( [
			'easyq/post-votes',
			'easyq/post-actions',
			'easyq/favorite-button',
			'core/group',
		] );
	} );

	test( 'labels the arrows of the pagination as core does', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		await page.evaluate( () => {
			const { createBlock } = window.wp.blocks;
			const pagination = createBlock( 'easyq/query-pagination' );
			window.wp.data
				.dispatch( 'core/block-editor' )
				.insertBlocks(
					createBlock( 'easyq/question-query', {}, [
						createBlock( 'easyq/question-template' ),
						pagination,
					] )
				);
			window.wp.data
				.dispatch( 'core/block-editor' )
				.selectBlock( pagination.clientId );
		} );
		await editor.openDocumentSettingsSidebar();

		// Words as in core's Query Pagination block, translatable with its context, not glyphs
		// whose order a right-to-left language would read the other way (F-329).
		const arrow = page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'combobox', { name: 'Arrow' } );
		await expect( arrow.locator( 'option' ) ).toHaveText( [
			'None',
			'Arrow',
			'Chevron',
		] );
		await expect(
			page.getByText(
				'A decorative arrow for the next and previous link.'
			)
		).toBeVisible();
	} );

	test( 'edits the search field and the ask box as the Search block of core', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		for ( const name of [ 'easyq/search', 'easyq/ask-box' ] ) {
			await editor.insertBlock( { name } );
			await editor.openDocumentSettingsSidebar();
			const settings = page.getByRole( 'region', {
				name: 'Editor settings',
			} );
			const block = editor.canvas.locator( `[data-type="${ name }"]` );
			const selected = () =>
				page.evaluate(
					() =>
						window.wp.data
							.select( 'core/block-editor' )
							.getSelectedBlock().attributes
				);

			// The block is the element of core's block, with its classes.
			await expect( block ).toHaveClass( /wp-block-search / );
			await expect( block ).toHaveClass(
				/wp-block-search__button-outside/
			);
			const button = block.locator( '.wp-block-search__button' );
			await expect( button ).toBeVisible();

			// Width with its unit.
			await settings
				.getByRole( 'spinbutton', { name: 'Width' } )
				.fill( '60' );
			await expect
				.poll( async () => {
					const { width, widthUnit } = await selected();
					return `${ width }${ widthUnit }`;
				} )
				.toBe( '60%' );
			await expect(
				block.locator( '.wp-block-search__inside-wrapper' )
			).toHaveAttribute( 'style', /width:\s?60%/ );

			// The icon button.
			await settings
				.getByRole( 'checkbox', { name: 'Use button with icon' } )
				.check();
			await expect( block ).toHaveClass( /wp-block-search__icon-button/ );
			await expect( button.locator( 'svg.search-icon' ) ).toBeVisible();

			// A background color paints the button, not the block.
			await page.evaluate( () => {
				const { getSelectedBlockClientId } =
					window.wp.data.select( 'core/block-editor' );
				window.wp.data
					.dispatch( 'core/block-editor' )
					.updateBlockAttributes( getSelectedBlockClientId(), {
						style: { color: { background: '#123456' } },
					} );
			} );
			await expect( button ).toHaveCSS(
				'background-color',
				'rgb(18, 52, 86)'
			);
			await expect( block ).not.toHaveCSS(
				'background-color',
				'rgb(18, 52, 86)'
			);

			// The button alone, and no icon option without a button.
			const position = settings.getByRole( 'combobox', {
				name: 'Button position',
			} );
			await position.selectOption( { label: 'Button only' } );
			await expect( block ).toHaveClass( /wp-block-search__button-only/ );
			await position.selectOption( { label: 'No button' } );
			await expect(
				settings.getByRole( 'checkbox', {
					name: 'Use button with icon',
				} )
			).toHaveCount( 0 );
		}

		// The element of the search stands under Advanced, as in core.
		await editor.selectBlocks(
			editor.canvas.locator( '[data-type="easyq/search"]' )
		);
		const advanced = page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'button', { name: 'Advanced' } );
		if ( ( await advanced.getAttribute( 'aria-expanded' ) ) !== 'true' ) {
			await advanced.click();
		}
		await page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'combobox', { name: 'HTML element' } )
			.selectOption( 'search' );
		await expect
			.poll( () =>
				page.evaluate(
					() =>
						window.wp.data
							.select( 'core/block-editor' )
							.getSelectedBlock().attributes.tagName
				)
			)
			.toBe( 'search' );
	} );

	test( 'edits the categories as the Categories block of core', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const title = `Editor category ${ Date.now() }`;
		const parent = await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/categories',
			data: { title },
		} );
		const child = await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/categories',
			data: { title: `${ title } child`, parent: parent.id },
		} );
		await admin.createNewPost();
		await editor.insertBlock( { name: 'easyq/categories' } );
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', {
			name: 'Editor settings',
		} );

		// The block is the list of core's block.
		const block = editor.canvas.locator(
			'ul[data-type="easyq/categories"]'
		);
		await expect( block ).toHaveClass( /wp-block-categories / );
		await expect( block ).toHaveClass( /wp-block-categories-list/ );
		await expect(
			block.locator( `li.cat-item-${ child.id }` )
		).toBeVisible();
		await expect(
			settings.getByRole( 'textbox', { name: 'Label' } )
		).toHaveCount( 0 );

		await settings
			.getByRole( 'checkbox', { name: 'Show only top level categories' } )
			.check();
		await expect(
			block.locator( `li.cat-item-${ child.id }` )
		).toHaveCount( 0 );
		await settings
			.getByRole( 'checkbox', { name: 'Show "All categories"' } )
			.check();
		await expect( block.locator( 'li.cat-item-all' ) ).toBeVisible();

		// The dropdown, with the label of core's block.
		await settings
			.getByRole( 'checkbox', { name: 'Display as dropdown' } )
			.check();
		const dropdown = editor.canvas.locator(
			'div[data-type="easyq/categories"]'
		);
		await expect( dropdown ).toHaveClass( /wp-block-categories-dropdown/ );
		await settings
			.getByRole( 'textbox', { name: 'Label' } )
			.fill( 'Topics' );
		await expect(
			dropdown.locator( 'label.wp-block-categories__label' )
		).toHaveText( 'Topics' );
		await settings
			.getByRole( 'checkbox', { name: 'Show label' } )
			.uncheck();
		await expect(
			dropdown.locator( 'label.wp-block-categories__label' )
		).toHaveClass( /screen-reader-text/ );

		for ( const id of [ child.id, parent.id ] ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/easyq/v1/categories/${ id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'edits the related questions as the Latest Posts block of core', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const question = await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/questions',
			data: {
				title: `Editor related ${ Date.now() }`,
				content:
					'One two three four five six seven eight nine ten eleven twelve.',
			},
		} );
		await admin.createNewPost();
		await editor.insertBlock( { name: 'easyq/related-questions' } );
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', {
			name: 'Editor settings',
		} );

		// Without a question of the page the newest questions stand in.
		const block = editor.canvas.locator(
			'section[data-type="easyq/related-questions"]'
		);
		const list = block.locator( 'ul.wp-block-latest-posts__list' );
		await expect( list.locator( 'li' ).first() ).toContainText(
			question.title.rendered
		);
		await expect(
			settings.getByRole( 'spinbutton', { name: 'Max number of words' } )
		).toHaveCount( 0 );

		await settings
			.getByRole( 'checkbox', { name: 'Display author name' } )
			.check();
		await settings
			.getByRole( 'checkbox', { name: 'Display post date' } )
			.check();
		await settings
			.getByRole( 'checkbox', { name: 'Display post content' } )
			.check();
		// Core's Latest Posts offers the length of the content once the content is shown (F-467).
		await expect(
			settings.getByRole( 'radio', { name: 'Excerpt' } )
		).toBeChecked();
		await expect( list ).toHaveClass( /has-dates/ );
		await expect( list ).toHaveClass( /has-author/ );
		await expect(
			list.locator( '.wp-block-latest-posts__post-author' ).first()
		).toBeVisible();
		await expect(
			list.locator( 'time.wp-block-latest-posts__post-date' ).first()
		).toBeVisible();
		await expect(
			list.locator( '.wp-block-latest-posts__post-excerpt' ).first()
		).toContainText( 'twelve' );
		await settings
			.getByRole( 'spinbutton', { name: 'Max number of words' } )
			.fill( '10' );
		await expect(
			list.locator( '.wp-block-latest-posts__post-excerpt' ).first()
		).not.toContainText( 'twelve' );

		// The related questions are a source of the question list.
		await editor.insertBlock( {
			name: 'easyq/question-query',
			attributes: { query: { source: 'related' } },
		} );
		await expect(
			settings.getByRole( 'combobox', { name: 'Questions' } )
		).toHaveValue( 'related' );

		// A question is hidden before it can be deleted.
		await requestUtils.rest( {
			method: 'POST',
			path: `/easyq/v1/questions/${ question.id }`,
			data: { status: 'hidden' },
		} );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/easyq/v1/questions/${ question.id }`,
			params: { force: true },
		} );
	} );

	test( 'edits the tag cloud as the Tag Cloud block of core', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: '/easyq/v1/questions',
			data: {
				title: `Question for the tag cloud ${ Date.now() }`,
				content: 'Tagged for the cloud in the editor.',
				tags: [ 'cloud-one', 'cloud-two' ],
			},
		} );
		await admin.createNewPost();
		await editor.insertBlock( { name: 'easyq/tag-cloud' } );

		// The block is the element of the server, with the class of core's block.
		const block = editor.canvas.locator( 'p[data-type="easyq/tag-cloud"]' );
		await expect( block ).toHaveClass( /wp-block-tag-cloud/ );
		await expect( block ).toHaveClass( /wp-block-easyq-tag-cloud/ );
		await expect(
			block.locator( 'a.tag-cloud-link', { hasText: 'cloud-one' } )
		).toBeVisible();
		await expect( block.locator( '.tag-link-count' ) ).toHaveCount( 0 );
		await expect( block.locator( 'p' ) ).toHaveCount( 0 );

		// The settings of core's block.
		await editor.openDocumentSettingsSidebar();
		const settings = page.getByRole( 'region', {
			name: 'Editor settings',
		} );
		await expect(
			settings.getByRole( 'slider', { name: 'Number of tags' } )
		).toHaveValue( '45' );
		await settings
			.getByRole( 'checkbox', { name: 'Show tag counts' } )
			.check();
		await expect(
			block.locator( '.tag-link-count' ).first()
		).toBeVisible();

		// The sizes share their unit, as `wp_generate_tag_cloud()` takes one.
		const smallest = settings.getByRole( 'spinbutton', {
			name: 'Smallest size',
		} );
		await expect( smallest ).toHaveValue( '8' );
		await settings
			.getByRole( 'combobox', { name: 'Select unit' } )
			.first()
			.selectOption( 'px' );
		await expect
			.poll( () =>
				page.evaluate( () => {
					const { smallestFontSize, largestFontSize } = window.wp.data
						.select( 'core/block-editor' )
						.getSelectedBlock().attributes;
					return `${ smallestFontSize } ${ largestFontSize }`;
				} )
			)
			.toBe( '8px 22px' );

		// The block style of core applies through the style sheet of core.
		const names = await page.evaluate( () =>
			window.wp.data
				.select( 'core/blocks' )
				.getBlockStyles( 'easyq/tag-cloud' )
				.map( ( style ) => style.name )
		);
		expect( names ).toEqual( [ 'default', 'outline' ] );
		await page.evaluate( () => {
			const { getSelectedBlockClientId } =
				window.wp.data.select( 'core/block-editor' );
			window.wp.data
				.dispatch( 'core/block-editor' )
				.updateBlockAttributes( getSelectedBlockClientId(), {
					className: 'is-style-outline',
				} );
		} );
		await expect( block ).toHaveClass( /is-style-outline/ );
		await expect( block ).toHaveCSS( 'display', 'flex' );
		await expect( block.locator( 'a.tag-cloud-link' ).first() ).toHaveCSS(
			'border-top-style',
			'solid'
		);

		// It turns into the list of tags and back, with its counts.
		const transforms = await page.evaluate( () => {
			const { getSelectedBlock } =
				window.wp.data.select( 'core/block-editor' );
			const list = window.wp.blocks.switchToBlockType(
				getSelectedBlock(),
				'easyq/tags'
			);
			const cloud = window.wp.blocks.switchToBlockType(
				list[ 0 ],
				'easyq/tag-cloud'
			);
			return [
				list[ 0 ].name,
				list[ 0 ].attributes.showCounts,
				cloud[ 0 ].name,
				cloud[ 0 ].attributes.showTagCounts,
			];
		} );
		expect( transforms ).toEqual( [
			'easyq/tags',
			true,
			'easyq/tag-cloud',
			true,
		] );
	} );

	test( 'applies block supports once to a server-rendered preview', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/block-editor' ).insertBlocks(
				window.wp.blocks.createBlock( 'easyq/activity-count', {
					backgroundColor: 'accent-1',
					style: { spacing: { padding: { top: '2rem' } } },
				} )
			)
		);

		// As in the core Archives block: the editor wrapper carries the supports, the server
		// output inside it renders without them.
		const block = editor.canvas.locator(
			'[data-type="easyq/activity-count"]'
		);
		await expect( block ).toHaveClass( /has-background/ );
		const preview = block.locator( '.wp-block-easyq-activity-count' );
		await expect( preview ).toBeVisible();
		await expect( preview ).not.toHaveClass( /has-background/ );
		await expect( preview ).not.toHaveAttribute( 'style', /padding/ );
	} );

	test( 'previews the date as the page shows it', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/block-editor' ).insertBlocks(
				window.wp.blocks.createBlock( 'easyq/question', {}, [
					window.wp.blocks.createBlock( 'easyq/post-date', {
						display: 'absolute',
						format: '\\Y\\e\\a\\r Y',
					} ),
					window.wp.blocks.createBlock( 'easyq/post-date', {
						format: '\\Y\\e\\a\\r Y',
					} ),
				] )
			)
		);

		const times = editor.canvas.locator(
			'[data-type="easyq/post-date"] time'
		);
		await expect( times.first() ).toHaveText( /^Year \d{4}$/ );
		// A recent date is told as a span of time on the page, whatever the format: the
		// preview built in the editor showed the format here, the server shows the page.
		await expect( times.nth( 1 ) ).toHaveText( / ago$/ );
	} );
	test( 'previews a heading as the heading and links that go nowhere', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost();
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/block-editor' ).insertBlocks( [
				window.wp.blocks.createBlock( 'easyq/page-title', {
					level: 3,
				} ),
				window.wp.blocks.createBlock( 'easyq/related-questions' ),
				window.wp.blocks.createBlock( 'easyq/related-questions', {
					showTitle: false,
				} ),
				window.wp.blocks.createBlock( 'easyq/user', {}, [
					window.wp.blocks.createBlock( 'easyq/user-navigation' ),
				] ),
			] )
		);

		// As core's Query Title block: the level and the heading styles show in the canvas (F-386).
		await expect(
			editor.canvas.locator( 'h3[data-type="easyq/page-title"]' )
		).toBeVisible();
		const related = editor.canvas.locator(
			'[data-type="easyq/related-questions"]'
		);
		await expect( related.first().locator( 'h2' ) ).toBeVisible();
		await expect( related.nth( 1 ).locator( 'h1,h2,h3' ) ).toHaveCount( 0 );

		// A link of a preview does not leave the editor: the preview is disabled, as the
		// server-rendered blocks of core are (`useDisabled()` makes it inert).
		const navigation = editor.canvas.locator(
			'[data-type="easyq/user-navigation"]'
		);
		await expect( navigation.locator( 'a' ).first() ).toBeVisible();
		for ( const inert of await navigation
			.locator( 'a' )
			.evaluateAll( ( all ) => all.map( ( link ) => link.inert ) ) ) {
			expect( inert ).toBe( true );
		}
		const address = page.url();
		await navigation
			.locator( 'a' )
			.first()
			.click( { force: true, timeout: 2000 } )
			.catch( () => {} );
		expect( page.url() ).toBe( address );
	} );
} );
