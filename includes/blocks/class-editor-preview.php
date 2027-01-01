<?php
/**
 * Previews of blocks in the editor.
 *
 * @package easyQ
 * @since 1.1.0
 */

namespace EasyQ\Blocks;

use EasyQ\Util\Number;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Hands the post and the user the editor shows a block with to the server that renders it.
 *
 * The editor asks core's block renderer (`/wp/v2/block-renderer/{name}`) for the HTML of a
 * block, as core's own server-rendered blocks do. That route renders a block on its own,
 * without the blocks around it, so a block that shows a post or a user from block context
 * would render nothing. The editor therefore names the post and the user of its context in
 * the request, and this class gives them to the block as the context it has on the page.
 *
 * @since 1.1.0
 */
final class Editor_Preview {

	/**
	 * Parameter of the request that carries the context.
	 *
	 * @since 1.1.0
	 *
	 * @var string
	 */
	public const PARAM = 'easyq_context';

	/**
	 * Context keys the editor may name, all IDs.
	 *
	 * @since 1.1.0
	 *
	 * @var string[]
	 */
	public const KEYS = array( 'easyq/postId', 'easyq/userId' );

	/**
	 * Context of the preview that is rendered, null outside of one.
	 *
	 * @since 1.1.0
	 *
	 * @var array<string, int>|null
	 */
	private static ?array $context = null;

	/**
	 * Hooks the preview into WordPress.
	 *
	 * @since 1.1.0
	 */
	public function register(): void {
		add_filter( 'rest_request_before_callbacks', array( $this, 'start' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'stop' ) );
		add_filter( 'render_block_context', array( $this, 'add_context' ) );
	}

	/**
	 * Tells whether a block is rendered for the editor.
	 *
	 * @since 1.1.0
	 *
	 * @return bool
	 */
	public static function active(): bool {
		return null !== self::$context;
	}

	/**
	 * Begins a preview when core's block renderer is asked for a block of easyQ.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $response Response so far.
	 * @param mixed $handler  Route handler.
	 * @param mixed $request  Request.
	 * @return mixed The response, unchanged.
	 */
	public function start( mixed $response, mixed $handler, mixed $request ): mixed {
		self::$context = null;
		if ( ! $request instanceof WP_REST_Request || ! str_starts_with( strtolower( $request->get_route() ), '/wp/v2/block-renderer/easyq/' ) ) {
			return $response;
		}

		self::$context = array();
		$sent          = $request->get_param( self::PARAM );
		foreach ( self::KEYS as $key ) {
			// A value that is no ID names no post and no user: the block then shows nothing.
			if ( is_array( $sent ) && isset( $sent[ $key ] ) ) {
				self::$context[ $key ] = Number::id( $sent[ $key ] );
			}
		}

		return $response;
	}

	/**
	 * Ends the preview with the request.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $response Response.
	 * @return mixed The response, unchanged.
	 */
	public function stop( mixed $response ): mixed {
		self::$context = null;

		return $response;
	}

	/**
	 * Gives the block that is previewed the context the editor named.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $context Block context.
	 * @return mixed The context, with the post and the user of the preview; any other value as it came.
	 */
	public function add_context( mixed $context ): mixed {
		if ( null === self::$context || ! is_array( $context ) ) {
			return $context;
		}

		return self::$context + $context;
	}
}
