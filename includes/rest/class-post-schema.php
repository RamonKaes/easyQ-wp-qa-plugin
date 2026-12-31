<?php
/**
 * JSON schema of posts.
 *
 * @package easyQ
 * @since 1.0.0
 */

namespace EasyQ\REST;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the JSON schema of questions, answers and comments in REST responses.
 *
 * @since 1.0.0
 */
final class Post_Schema {

	/**
	 * Returns the schema of a post type.
	 *
	 * @since 1.0.0
	 *
	 * @param string $type `question`, `answer` or `comment`, or `post` for lists that mix them.
	 * @return array<string, mixed>
	 */
	public static function get( string $type ): array {
		$properties = array(
			'id'           => array(
				'description' => __( 'Unique identifier of the post.', 'easyq' ),
				'type'        => 'integer',
				'readonly'    => true,
			),
			'type'         => array(
				'description' => __( 'Type of the post.', 'easyq' ),
				'type'        => 'string',
				'enum'        => array( 'question', 'answer', 'comment', 'note' ),
				'readonly'    => true,
			),
			'status'       => array(
				'description' => __( 'Visibility of the post; a change sets normal or hidden.', 'easyq' ),
				'type'        => 'string',
				'enum'        => array( 'normal', 'hidden', 'queued' ),
			),
			'reason'       => array(
				'description' => __( 'Reason given for hiding or rejecting the post, empty if there is none; a change sets it together with the status hidden.', 'easyq' ),
				'type'        => 'string',
			),
			'parent'       => array(
				'description' => __( 'Parent post.', 'easyq' ),
				'type'        => array( 'integer', 'null' ),
				'readonly'    => true,
			),
			'question'     => array(
				'description' => __( 'Question the post belongs to.', 'easyq' ),
				'type'        => array( 'integer', 'null' ),
				'readonly'    => true,
			),
			'link'         => array(
				'description' => __( 'Address of the post on its question page.', 'easyq' ),
				'type'        => 'string',
				'format'      => 'uri',
				'readonly'    => true,
			),
			'date_gmt'     => array(
				'description' => __( 'Creation time in UTC.', 'easyq' ),
				'type'        => 'string',
				'format'      => 'date-time',
				'readonly'    => true,
			),
			'modified_gmt' => array(
				'description' => __( 'Time of the last change in UTC.', 'easyq' ),
				'type'        => array( 'string', 'null' ),
				'readonly'    => true,
			),
			'author'       => array(
				'description' => __( 'Author of the post; a change takes the ID of the current user, who takes over a post written without an account.', 'easyq' ),
				'type'        => array( 'object', 'integer' ),
				'properties'  => array(
					'id'     => array( 'type' => array( 'integer', 'null' ) ),
					'name'   => array( 'type' => 'string' ),
					'avatar' => array( 'type' => array( 'string', 'boolean' ) ),
					'points' => array( 'type' => array( 'integer', 'null' ) ),
				),
			),
			'content'      => array(
				'description' => __( 'Content of the post.', 'easyq' ),
				'type'        => 'object',
				'properties'  => array(
					'rendered' => array(
						'type'     => 'string',
						'readonly' => true,
					),
					'raw'      => array(
						'type'    => 'string',
						'context' => array( 'edit' ),
					),
					'format'   => array( 'type' => 'string' ),
				),
			),
			'excerpt'      => array(
				'description' => __( 'Shortened plain text of the content.', 'easyq' ),
				'type'        => 'string',
				'readonly'    => true,
			),
			'votes'        => array(
				'description' => __( 'Votes on the post and the vote of the current user.', 'easyq' ),
				'type'        => 'object',
				'readonly'    => true,
				'properties'  => array(
					'up'     => array( 'type' => 'integer' ),
					'down'   => array( 'type' => 'integer' ),
					'net'    => array( 'type' => 'integer' ),
					'user'   => array( 'type' => 'integer' ),
					'voters' => array(
						'description' => __( 'Who voted, for those who may view voters and flaggers; null for others.', 'easyq' ),
						'type'        => array( 'array', 'null' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'id'   => array( 'type' => 'integer' ),
								'name' => array( 'type' => 'string' ),
								'vote' => array( 'type' => 'integer' ),
							),
						),
					),
				),
			),
			'flags'        => array(
				'description' => __( 'Flags; the count is only shown to moderators.', 'easyq' ),
				'type'        => 'object',
				'readonly'    => true,
				'properties'  => array(
					'count'    => array( 'type' => array( 'integer', 'null' ) ),
					'user'     => array( 'type' => 'boolean' ),
					'flaggers' => array(
						'description' => __( 'Who flagged, for those who may view voters and flaggers; null for others.', 'easyq' ),
						'type'        => array( 'array', 'null' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'id'   => array( 'type' => 'integer' ),
								'name' => array( 'type' => 'string' ),
							),
						),
					),
				),
			),
			'can'          => array(
				'description'          => __( 'Actions the current user can perform on the post.', 'easyq' ),
				'type'                 => 'object',
				'readonly'             => true,
				'additionalProperties' => array( 'type' => 'boolean' ),
			),
		);

		// Lists of any post type include the properties of questions, which only questions have.
		if ( 'question' === $type || 'post' === $type ) {
			$properties += array(
				'title'           => array(
					'description' => __( 'Title of the question.', 'easyq' ),
					'type'        => 'object',
					'properties'  => array(
						'rendered' => array(
							'type'     => 'string',
							'readonly' => true,
						),
						'raw'      => array(
							'type'    => 'string',
							'context' => array( 'edit' ),
						),
					),
				),
				'tags'            => array(
					'description' => __( 'Tags of the question.', 'easyq' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
				),
				'category'        => array(
					'description' => __( 'Category of the question.', 'easyq' ),
					'type'        => array( 'object', 'null' ),
				),
				'answer_count'    => array(
					'description' => __( 'Number of visible answers.', 'easyq' ),
					'type'        => 'integer',
					'readonly'    => true,
				),
				'views'           => array(
					'description' => __( 'Number of views.', 'easyq' ),
					'type'        => 'integer',
					'readonly'    => true,
				),
				'selected_answer' => array(
					'description' => __( 'Selected best answer.', 'easyq' ),
					'type'        => array( 'integer', 'null' ),
				),
				'closed'          => array(
					'description' => __( 'Whether the question is closed.', 'easyq' ),
					'type'        => 'boolean',
				),
				'closed_by'       => array(
					'description' => __( 'Duplicate question or close note.', 'easyq' ),
					'type'        => array( 'integer', 'null' ),
					'readonly'    => true,
				),
				'extra'           => array(
					'description' => __( 'Extra field of the question; only while the field is on. Rendered only if question pages show it.', 'easyq' ),
					'type'        => 'object',
					'properties'  => array(
						'rendered' => array(
							'type'     => 'string',
							'readonly' => true,
						),
						'raw'      => array(
							'type'    => 'string',
							'context' => array( 'edit' ),
						),
					),
				),
			);
		}

		$properties += array(
			'ip'     => array(
				'description' => __( 'IP address of an anonymous author; only for users who may see IP addresses.', 'easyq' ),
				'type'        => 'string',
				'readonly'    => true,
			),
			'queued' => array(
				'description' => __( 'Whether the new post waits for approval; only in the response to creating it.', 'easyq' ),
				'type'        => 'boolean',
				'readonly'    => true,
			),
		);

		// Contexts as for core posts: what identifies a post also when it is embedded, the rest in view and edit.
		$embed = array( 'id', 'type', 'status', 'parent', 'question', 'link', 'date_gmt', 'author', 'excerpt', 'title' );
		foreach ( array_keys( $properties ) as $name ) {
			$properties[ $name ]['context'] = in_array( $name, $embed, true ) ? array( 'view', 'edit', 'embed' ) : array( 'view', 'edit' );
		}

		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'easyq-' . $type,
			'type'       => 'object',
			'properties' => $properties,
		);
	}
}
