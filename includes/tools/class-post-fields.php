<?php
/**
 * Shared post fields for the post tools: status, date, excerpt, slug, categories, tags, featured image.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared by post_create and post_edit so one call can set everything a user usually asks for.
 */
final class Post_Fields {

	public const STATUSES = array( 'draft', 'publish', 'pending', 'private', 'future' );

	/**
	 * Schema properties added to the post tools.
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		return array(
			'status'            => array(
				'type'        => 'string',
				'enum'        => self::STATUSES,
				'description' => __( 'Post status. Use future (or publish) with a future date to schedule the post.', 'smarto-smart-mcp' ),
			),
			'date'              => array(
				'type'        => 'string',
				'description' => __( 'Publish date in the site time zone: YYYY-MM-DD HH:MM, or an English phrase such as "tomorrow 09:00" or "next monday 10:00" (worked out on the server). A future date schedules the post.', 'smarto-smart-mcp' ),
			),
			'excerpt'           => array(
				'type'        => 'string',
				'description' => __( 'Short summary (excerpt).', 'smarto-smart-mcp' ),
			),
			'slug'              => array(
				'type'        => 'string',
				'description' => __( 'URL slug, e.g. my-post-name.', 'smarto-smart-mcp' ),
			),
			'categories'        => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'description' => __( 'Category names or IDs. Missing categories are created. Replaces the post\'s current categories.', 'smarto-smart-mcp' ),
			),
			'tags'              => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'description' => __( 'Tag names. Missing tags are created. Replaces the post\'s current tags.', 'smarto-smart-mcp' ),
			),
			'featured_image_id' => array(
				'type'        => 'integer',
				'description' => __( 'Media library attachment ID to use as the featured image (from media_upload or media_read). Use 0 to remove it.', 'smarto-smart-mcp' ),
			),
			'terms'             => array(
				'type'                 => 'object',
				'additionalProperties' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'description'          => __( 'Terms of any taxonomy, including custom ones: {"taxonomy_slug": ["Term name", ...]}. Missing terms are created. Replaces the current terms of each taxonomy given.', 'smarto-smart-mcp' ),
			),
			'fields'            => array(
				'type'                 => 'object',
				'additionalProperties' => true,
				'description'          => __( 'Custom field values: {"field_name": value}. Uses ACF / Secure Custom Fields when the field belongs to it; protected fields starting with "_" are not changed. See site_structure for field names.', 'smarto-smart-mcp' ),
			),
		);
	}

	/**
	 * Status, date, excerpt and slug as wp_insert_post() fields.
	 *
	 * @param array<string, mixed> $arguments Tool arguments.
	 * @param string               $current   Current status ('' for a new post).
	 * @return array<string, mixed>|string Fields, or an error message.
	 */
	public static function post_data( array $arguments, string $current = '' ) {
		$data   = array();
		$status = isset( $arguments['status'] ) && in_array( $arguments['status'], self::STATUSES, true ) ? (string) $arguments['status'] : '';

		if ( isset( $arguments['excerpt'] ) ) {
			$data['post_excerpt'] = sanitize_textarea_field( (string) $arguments['excerpt'] );
		}
		if ( isset( $arguments['slug'] ) && '' !== trim( (string) $arguments['slug'] ) ) {
			$data['post_name'] = sanitize_title( (string) $arguments['slug'] );
		}

		if ( isset( $arguments['date'] ) && '' !== trim( (string) $arguments['date'] ) ) {
			try {
				$date = new \DateTimeImmutable( (string) $arguments['date'], wp_timezone() );
			} catch ( \Exception $e ) {
				return __( 'The date is not valid. Use YYYY-MM-DD HH:MM in the site time zone.', 'smarto-smart-mcp' );
			}
			$data['post_date']     = $date->format( 'Y-m-d H:i:s' );
			$data['post_date_gmt'] = get_gmt_from_date( $data['post_date'] );
			$data['edit_date']     = true;

			$in_future = $date->getTimestamp() > time();
			$publish   = in_array( '' !== $status ? $status : $current, array( 'publish', 'future' ), true );
			if ( $in_future && $publish ) {
				$status = 'future';
			} elseif ( 'future' === $status ) {
				return __( 'To schedule a post the date must be in the future.', 'smarto-smart-mcp' );
			}
		} elseif ( 'future' === $status ) {
			return __( 'Give a date to schedule the post.', 'smarto-smart-mcp' );
		}

		if ( '' !== $status ) {
			$data['post_status'] = $status;
		}
		return $data;
	}

	/**
	 * Apply categories, tags and featured image from the tool arguments.
	 *
	 * @param int                  $post_id   Post ID.
	 * @param array<string, mixed> $arguments Tool arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed> Result details, or array with 'error'.
	 */
	public static function apply( int $post_id, array $arguments, WP_User $user ): array {
		$out = array();

		if ( isset( $arguments['categories'] ) && is_array( $arguments['categories'] ) ) {
			$ids = self::term_ids( $arguments['categories'], 'category', $user );
			if ( is_string( $ids ) ) {
				return array( 'error' => $ids );
			}
			$set = wp_set_post_terms( $post_id, $ids, 'category' );
			if ( is_wp_error( $set ) ) {
				return array( 'error' => $set->get_error_message() );
			}
			$out['categories'] = wp_get_post_terms( $post_id, 'category', array( 'fields' => 'names' ) );
		}

		if ( isset( $arguments['tags'] ) && is_array( $arguments['tags'] ) ) {
			$ids = self::term_ids( $arguments['tags'], 'post_tag', $user );
			if ( is_string( $ids ) ) {
				return array( 'error' => $ids );
			}
			$set = wp_set_post_terms( $post_id, $ids, 'post_tag' );
			if ( is_wp_error( $set ) ) {
				return array( 'error' => $set->get_error_message() );
			}
			$out['tags'] = wp_get_post_terms( $post_id, 'post_tag', array( 'fields' => 'names' ) );
		}

		if ( isset( $arguments['featured_image_id'] ) ) {
			$image_id = (int) $arguments['featured_image_id'];
			if ( 0 === $image_id ) {
				delete_post_thumbnail( $post_id );
				$out['featured_image_id'] = 0;
			} else {
				if ( ! wp_attachment_is_image( $image_id ) ) {
					return array( 'error' => __( 'featured_image_id is not an image in the media library.', 'smarto-smart-mcp' ) );
				}
				set_post_thumbnail( $post_id, $image_id );
				if ( (int) get_post_thumbnail_id( $post_id ) !== $image_id ) {
					return array( 'error' => __( 'The featured image could not be set.', 'smarto-smart-mcp' ) );
				}
				$out['featured_image_id'] = $image_id;
			}
		}

		if ( isset( $arguments['terms'] ) && is_array( $arguments['terms'] ) ) {
			$type = (string) get_post_type( $post_id );
			foreach ( $arguments['terms'] as $taxonomy => $names ) {
				$taxonomy = sanitize_key( (string) $taxonomy );
				$tax      = get_taxonomy( $taxonomy );
				if ( ! $tax || ! in_array( $type, (array) $tax->object_type, true ) ) {
					/* translators: 1: Taxonomy, 2: Post type. */
					return array( 'error' => sprintf( __( 'The taxonomy "%1$s" is not used by %2$s. See site_structure for the right taxonomy.', 'smarto-smart-mcp' ), $taxonomy, $type ) );
				}
				if ( ! user_can( $user, $tax->cap->assign_terms ) ) {
					/* translators: %s: Taxonomy. */
					return array( 'error' => sprintf( __( 'You are not allowed to assign %s terms.', 'smarto-smart-mcp' ), $taxonomy ) );
				}
				$ids = self::term_ids( (array) $names, $taxonomy, $user );
				if ( is_string( $ids ) ) {
					return array( 'error' => $ids );
				}
				$set = wp_set_object_terms( $post_id, $ids, $taxonomy );
				if ( is_wp_error( $set ) ) {
					return array( 'error' => $set->get_error_message() );
				}
				$out['terms'][ $taxonomy ] = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'names' ) );
			}
		}

		if ( isset( $arguments['fields'] ) && is_array( $arguments['fields'] ) ) {
			foreach ( $arguments['fields'] as $key => $value ) {
				$key = sanitize_text_field( (string) $key );
				if ( '' === $key || is_protected_meta( $key, 'post' ) ) {
					$out['fields_not_changed'][] = $key;
					continue;
				}
				$value = Content_Access::clean_value( $value );
				$acf   = self::acf_field_key( $key, $post_id );
				if ( '' !== $acf ) {
					update_field( $acf, $value, $post_id );
				} else {
					update_post_meta( $post_id, $key, wp_slash( $value ) );
				}
				$out['fields'][ $key ] = $acf ? 'set (ACF field)' : 'set';
			}
		}
		if ( ! empty( $out['fields_not_changed'] ) ) {
			$out['fields_note'] = __( 'Protected fields (starting with "_") were not changed. Tell the user.', 'smarto-smart-mcp' );
		}

		return $out;
	}

	/**
	 * Key of the ACF / Secure Custom Fields field with this name on this post, or ''.
	 * Looks through the field groups shown for the post, so it also works on a new post.
	 *
	 * @param string $name    Field name.
	 * @param int    $post_id Post ID.
	 */
	public static function acf_field_key( string $name, int $post_id ): string {
		if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) || ! function_exists( 'update_field' ) ) {
			return '';
		}
		$groups = acf_get_field_groups(
			array(
				'post_id'   => $post_id,
				'post_type' => get_post_type( $post_id ),
			)
		);
		foreach ( (array) $groups as $group ) {
			foreach ( (array) acf_get_fields( $group ) as $field ) {
				if ( isset( $field['name'], $field['key'] ) && $field['name'] === $name ) {
					return (string) $field['key'];
				}
			}
		}
		return '';
	}

	/**
	 * Turn names or IDs into term IDs, creating missing terms.
	 *
	 * @param array<int, mixed> $values   Names or IDs.
	 * @param string            $taxonomy Taxonomy.
	 * @param WP_User           $user     Invoking user.
	 * @return array<int, int>|string Term IDs, or an error message.
	 */
	public static function term_ids( array $values, string $taxonomy, WP_User $user ) {
		$ids = array();

		foreach ( $values as $value ) {
			$value = trim( sanitize_text_field( (string) $value ) );
			if ( '' === $value ) {
				continue;
			}

			if ( preg_match( '/^\d+$/', $value ) ) {
				$term = get_term( (int) $value, $taxonomy );
				if ( $term && ! is_wp_error( $term ) ) {
					$ids[] = (int) $term->term_id;
					continue;
				}
			}

			$term = get_term_by( 'name', $value, $taxonomy );
			if ( ! $term ) {
				$term = get_term_by( 'slug', sanitize_title( $value ), $taxonomy );
			}
			if ( $term ) {
				$ids[] = (int) $term->term_id;
				continue;
			}

			$tax = get_taxonomy( $taxonomy );
			if ( ! $tax || ! user_can( $user, $tax->cap->edit_terms ) ) {
				/* translators: %s: Term name. */
				return sprintf( __( 'You are not allowed to create the term "%s".', 'smarto-smart-mcp' ), $value );
			}

			$created = wp_insert_term( $value, $taxonomy );
			if ( is_wp_error( $created ) ) {
				return $created->get_error_message();
			}
			$ids[] = (int) $created['term_id'];
		}

		return array_values( array_unique( $ids ) );
	}
}
