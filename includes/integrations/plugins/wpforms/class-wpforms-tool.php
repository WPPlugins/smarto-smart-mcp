<?php
/**
 * WPForms forms, fields, notifications, confirmations and entries.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Integrations;

use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works through WPForms' own form handler (add, update, duplicate, trash) and
 * its registered field types, so its capability checks, sanitizing and hooks
 * run as in the form builder. WPForms' global settings are never changed.
 */
class Wpforms_Tool extends Form_Tool_Base {

	/**
	 * Form settings the AI may set. Other keys only when the form already has them.
	 */
	private const SETTINGS = array( 'form_title', 'form_desc', 'form_class', 'submit_text', 'submit_text_processing', 'submit_class', 'ajax_submit', 'notification_enable', 'antispam', 'antispam_v3', 'akismet', 'store_spam_entries', 'anti_spam', 'recaptcha', 'form_tags', 'disable_entries' );

	/**
	 * Most fields in one form.
	 */
	private const MAX_FIELDS = 100;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission   = 'edit_posts';
		$this->risk         = self::RISK_MEDIUM;
		$this->read_actions = array( 'status', 'list_forms', 'get_form', 'field_types', 'templates', 'list_entries', 'get_entry' );
		$this->high_actions = array( 'delete_form' );
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'wpforms';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'WPForms forms. status, list_forms, get_form (fields, settings, notifications, confirmations, shortcode, block, where it is placed), field_types (types on this site; with field_type its settings and defaults), templates. create_form (title, optional template, fields, settings, notifications, confirmations). update_form changes settings (submit_text, ajax_submit, antispam_v3, form_desc and others) and replaces notifications or confirmations when sent. Fields: add_field (field, optional position), update_field (field_id, field with only the keys to change), remove_field, move_field (field_id, position). A field is {type, label, required, description, placeholder, size, choices: ["A","B"] or [{label, value, default}], ...}. Smart tags in emails and messages: {admin_email}, {all_fields}, {field_id="2"}, {form_name}. WPForms Lite allows one notification and one confirmation. duplicate_form, trash_form, restore_form, delete_form (permanent, ask first). Entries are stored only by WPForms Pro: list_entries, get_entry. Place a form with the shortcode or block from get_form using the post or block tools.', 'smarto-smart-mcp' );
	}

	/**
	 * Parameter schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_parameters(): array {
		$list = array(
			'type'  => 'array',
			'items' => array(
				'type'                 => 'object',
				'additionalProperties' => true,
			),
		);
		return array(
			'type'       => 'object',
			'properties' => array(
				'action'        => array(
					'type' => 'string',
					'enum' => array( 'status', 'list_forms', 'get_form', 'field_types', 'templates', 'create_form', 'update_form', 'add_field', 'update_field', 'remove_field', 'move_field', 'duplicate_form', 'trash_form', 'restore_form', 'delete_form', 'list_entries', 'get_entry' ),
				),
				'form_id'       => array( 'type' => 'integer' ),
				'title'         => array( 'type' => 'string' ),
				'template'      => array(
					'type'        => 'string',
					'description' => __( 'create_form: a template slug from templates, default blank.', 'smarto-smart-mcp' ),
				),
				'fields'        => $list + array( 'description' => __( 'create_form: the form fields in order.', 'smarto-smart-mcp' ) ),
				'field'         => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
				'field_id'      => array( 'type' => 'integer' ),
				'field_type'    => array(
					'type'        => 'string',
					'description' => __( 'field_types: one type to show its settings.', 'smarto-smart-mcp' ),
				),
				'position'      => array(
					'type'        => 'integer',
					'description' => __( 'add_field, move_field: 0-based place in the form; default the end.', 'smarto-smart-mcp' ),
				),
				'settings'      => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
				'notifications' => $list + array( 'description' => __( 'Email notifications: {name, email, subject, sender_name, sender_address, replyto, message}. Replaces the current ones.', 'smarto-smart-mcp' ) ),
				'confirmations' => $list + array( 'description' => __( 'After submit: {type: message|page|redirect, message, page (page id), redirect (URL)}. Replaces the current ones.', 'smarto-smart-mcp' ) ),
				'include_trash' => array( 'type' => 'boolean' ),
				'entry_id'      => array( 'type' => 'integer' ),
				'limit'         => array( 'type' => 'integer' ),
				'offset'        => array( 'type' => 'integer' ),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		if ( ! function_exists( 'wpforms' ) || ! function_exists( 'wpforms_current_user_can' ) || ! $this->handler() ) {
			return $this->error( __( 'WPForms is not active.', 'smarto-smart-mcp' ) );
		}
		$action = (string) ( $arguments['action'] ?? '' );
		try {
			return $this->as_user( $user, fn() => $this->run( $action, $arguments ) );
		} catch ( \Throwable $e ) {
			return $this->error( $e->getMessage() );
		}
	}

	/**
	 * Dispatch an action.
	 *
	 * @param string               $action Action.
	 * @param array<string, mixed> $args   Arguments.
	 * @return array<string, mixed>
	 */
	private function run( string $action, array $args ): array {
		$id = $this->int_arg( $args, 'form_id' );
		switch ( $action ) {
			case 'status':
				return $this->status();
			case 'list_forms':
				return $this->list_forms( ! empty( $args['include_trash'] ) );
			case 'get_form':
				return $this->get_form( $id );
			case 'field_types':
				return $this->field_types( sanitize_key( (string) ( $args['field_type'] ?? '' ) ) );
			case 'templates':
				return $this->templates();
			case 'create_form':
				return $this->create( $args );
			case 'update_form':
				return $this->update_form( $id, $args );
			case 'add_field':
			case 'update_field':
			case 'remove_field':
			case 'move_field':
				return $this->field_action( $action, $id, $args );
			case 'duplicate_form':
				return $this->duplicate( $id );
			case 'trash_form':
			case 'restore_form':
				return $this->set_status( $id, 'trash_form' === $action ? 'trash' : 'publish' );
			case 'delete_form':
				return $this->delete( $id );
			case 'list_entries':
				return $this->list_entries( $id, $args );
			case 'get_entry':
				return $this->get_entry( $this->int_arg( $args, 'entry_id' ) );
		}
		return $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) );
	}

	/**
	 * WPForms' form handler.
	 *
	 * @return object|null
	 */
	private function handler(): ?object {
		$wpforms = wpforms();
		$handler = method_exists( $wpforms, 'obj' ) ? $wpforms->obj( 'form' ) : ( $wpforms->form ?? null );
		return is_object( $handler ) && method_exists( $handler, 'update' ) ? $handler : null;
	}

	/**
	 * Whether this is WPForms Pro.
	 */
	private function is_pro(): bool {
		return function_exists( 'wpforms_is_pro' ) ? (bool) wpforms_is_pro() : ( method_exists( wpforms(), 'is_pro' ) && wpforms()->is_pro() );
	}

	/**
	 * Refuse when the user lacks a WPForms capability.
	 *
	 * @param string $cap WPForms capability.
	 * @param int    $id  Form id.
	 * @throws \RuntimeException When not allowed.
	 */
	private function can( string $cap, int $id = 0 ): void {
		if ( ! wpforms_current_user_can( $cap, $id ) ) {
			throw new \RuntimeException( esc_html__( 'You are not allowed to do this in WPForms.', 'smarto-smart-mcp' ) );
		}
	}

	/**
	 * Form data of a form the user may view.
	 *
	 * @param int $id Form id.
	 * @return array<string, mixed>
	 * @throws \RuntimeException When missing.
	 */
	private function data( int $id ): array {
		$this->can( 'view_form_single', $id );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'wpforms' !== $post->post_type ) {
			throw new \RuntimeException( esc_html__( 'Form not found. Use list_forms for the ids.', 'smarto-smart-mcp' ) );
		}
		$data = wpforms_decode( $post->post_content );
		if ( ! is_array( $data ) ) {
			throw new \RuntimeException( esc_html__( 'The form data could not be read.', 'smarto-smart-mcp' ) );
		}
		$data['id']       = $id;
		$data['fields']   = isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array();
		$data['settings'] = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();
		return $data;
	}

	/**
	 * Save form data through WPForms' handler.
	 *
	 * @param int                  $id   Form id.
	 * @param array<string, mixed> $data Form data.
	 * @throws \RuntimeException When WPForms refuses.
	 */
	private function store( int $id, array $data ): void {
		$this->can( 'edit_form_single', $id );
		$data['id'] = $id;
		if ( count( $data['fields'] ) > self::MAX_FIELDS ) {
			/* translators: %d: number of fields. */
			throw new \RuntimeException( esc_html( sprintf( __( 'A form can have at most %d fields here.', 'smarto-smart-mcp' ), self::MAX_FIELDS ) ) );
		}
		// The handler unslashes its input, the way it receives the builder's request.
		if ( ! $this->handler()->update( $id, wp_slash( $data ) ) ) {
			throw new \RuntimeException( esc_html__( 'WPForms could not save the form.', 'smarto-smart-mcp' ) );
		}
	}

	/**
	 * Plugin status.
	 *
	 * @return array<string, mixed>
	 */
	private function status(): array {
		$this->can( 'view_forms' );
		$counts = wp_count_posts( 'wpforms' );
		return $this->success(
			array(
				'version'        => (string) WPFORMS_VERSION,
				'edition'        => $this->is_pro() ? 'Pro' : 'Lite',
				'forms'          => (int) ( $counts->publish ?? 0 ),
				'in_trash'       => (int) ( $counts->trash ?? 0 ),
				'entries_stored' => null !== $this->entry_handler(),
				'entries_note'   => $this->entry_handler() ? '' : __( 'WPForms Lite only emails submissions; entries are stored by WPForms Pro.', 'smarto-smart-mcp' ),
				'field_types'    => array_keys( $this->types() ),
			)
		);
	}

	/**
	 * All forms.
	 *
	 * @param bool $trash Include trashed forms.
	 * @return array<string, mixed>
	 */
	private function list_forms( bool $trash ): array {
		$this->can( 'view_forms' );
		$posts = get_posts(
			array(
				'post_type'      => 'wpforms',
				'post_status'    => $trash ? array( 'publish', 'trash' ) : 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		$out   = array();
		foreach ( $posts as $post ) {
			if ( ! wpforms_current_user_can( 'view_form_single', $post->ID ) ) {
				continue;
			}
			$data  = wpforms_decode( $post->post_content );
			$out[] = array(
				'id'        => (int) $post->ID,
				'title'     => (string) $post->post_title,
				'status'    => (string) $post->post_status,
				'fields'    => is_array( $data ) && ! empty( $data['fields'] ) ? count( (array) $data['fields'] ) : 0,
				'shortcode' => '[wpforms id="' . (int) $post->ID . '"]',
			);
		}
		return $this->success( array( 'forms' => $out ) );
	}

	/**
	 * One form.
	 *
	 * @param int $id Form id.
	 * @return array<string, mixed>
	 */
	private function get_form( int $id ): array {
		$data     = $this->data( $id );
		$settings = $data['settings'];
		$extra    = array(
			'notifications' => array_values( (array) ( $settings['notifications'] ?? array() ) ),
			'confirmations' => array_values( (array) ( $settings['confirmations'] ?? array() ) ),
		);
		unset( $settings['notifications'], $settings['confirmations'] );
		return $this->success(
			array(
				'id'           => $id,
				'title'        => (string) get_the_title( $id ),
				'status'       => (string) get_post_status( $id ),
				'shortcode'    => '[wpforms id="' . $id . '"]',
				'block'        => '<!-- wp:wpforms/form-selector {"formId":"' . $id . '"} /-->',
				'fields'       => array_values( $data['fields'] ),
				'settings'     => $settings,
				'template'     => (string) ( $data['meta']['template'] ?? '' ),
				'problems'     => $this->problems( $data ),
				'used_in'      => $this->used_in( array( 'wpforms id="' . $id . '"', "wpforms id='" . $id . "'", '"formId":"' . $id . '"' ) ),
				'used_in_note' => __( 'Searched in post content only; page builders that keep their layout elsewhere are not listed.', 'smarto-smart-mcp' ),
			) + $extra
		);
	}

	/**
	 * Field types this site can use, by type.
	 *
	 * @return array<string, object>
	 */
	private function types(): array {
		$types = array();
		foreach ( (array) wpforms_get_builder_fields() as $group ) {
			foreach ( (array) ( $group['fields'] ?? array() ) as $button ) {
				$type = sanitize_key( (string) ( $button['type'] ?? '' ) );
				$obj  = '' !== $type ? apply_filters( "wpforms_fields_get_field_object_{$type}", null ) : null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WPForms' own filter.
				if ( is_object( $obj ) && empty( $button['class'] ) ) {
					$types[ $type ] = $obj;
				}
			}
		}
		return $types;
	}

	/**
	 * Field types, or the settings of one type.
	 *
	 * @param string $type Field type.
	 * @return array<string, mixed>
	 */
	private function field_types( string $type ): array {
		$this->can( 'view_forms' );
		$types = $this->types();
		if ( '' !== $type ) {
			if ( ! isset( $types[ $type ] ) ) {
				/* translators: %s: field types. */
				return $this->error( sprintf( __( 'Unknown field type. Types on this site: %s.', 'smarto-smart-mcp' ), implode( ', ', array_keys( $types ) ) ) );
			}
			$defaults = (array) apply_filters( 'wpforms_field_new_default', array( 'type' => $type ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPForms' own filter.
			unset( $defaults['id'] );
			return $this->success(
				array(
					'type'     => $type,
					'name'     => (string) ( $types[ $type ]->name ?? $type ),
					'defaults' => $defaults,
					'common'   => 'label, description, required, size (small, medium, large), placeholder, default_value, css, label_hide. Choice fields: choices. name: format (simple, first-last, first-middle-last). email: confirmation. text and textarea: limit_enabled, limit_count, limit_mode (characters, words). number-slider: min, max, step, default_value.',
				)
			);
		}
		$out = array();
		foreach ( (array) wpforms_get_builder_fields() as $group_key => $group ) {
			foreach ( (array) ( $group['fields'] ?? array() ) as $button ) {
				$key = (string) ( $button['type'] ?? '' );
				if ( isset( $types[ $key ] ) ) {
					$out[] = array(
						'type'  => $key,
						'name'  => wp_strip_all_tags( (string) ( $button['name'] ?? $key ) ),
						'group' => (string) $group_key,
					);
				}
			}
		}
		return $this->success(
			array(
				'types' => $out,
				'note'  => $this->is_pro() ? '' : __( 'Payment fields need a payment account connected in WPForms. More field types come with WPForms Pro.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Templates installed on this site (none are downloaded).
	 *
	 * @return array<string, mixed>
	 */
	private function templates(): array {
		$this->can( 'view_forms' );
		$list = array_merge( (array) apply_filters( 'wpforms_form_templates_core', array() ), (array) apply_filters( 'wpforms_form_templates', array() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPForms' own filters.
		$out  = array();
		foreach ( $list as $template ) {
			if ( ! empty( $template['slug'] ) ) {
				$out[ (string) $template['slug'] ] = array(
					'slug'        => (string) $template['slug'],
					'name'        => wp_strip_all_tags( (string) ( $template['name'] ?? '' ) ),
					'description' => wp_strip_all_tags( (string) ( $template['description'] ?? '' ) ),
				);
			}
		}
		return $this->success( array( 'templates' => array_values( $out ) ) );
	}

	/**
	 * A WPForms value from an AI value: true becomes '1', false '0', text is cleaned.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private function value( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$out[ is_int( $key ) ? $key : sanitize_key( (string) $key ) ] = $this->value( $item );
			}
			return $out;
		}
		return null === $value ? '' : $this->clean_html( $value );
	}

	/**
	 * WPForms choices (keyed from 1) from a list of labels or choice objects.
	 *
	 * @param mixed $choices Choices.
	 * @return array<int, array<string, string>>
	 */
	private function choices( $choices ): array {
		$out = array();
		$i   = 1;
		foreach ( (array) $choices as $choice ) {
			if ( is_array( $choice ) ) {
				$row = array(
					'label'   => $this->clean_html( $choice['label'] ?? '' ),
					'value'   => $this->clean_html( $choice['value'] ?? '' ),
					'default' => ! empty( $choice['default'] ) ? '1' : '',
				);
				foreach ( array( 'image', 'icon', 'icon_style' ) as $key ) {
					if ( isset( $choice[ $key ] ) ) {
						$row[ $key ] = 'image' === $key ? esc_url_raw( (string) $choice[ $key ] ) : sanitize_text_field( (string) $choice[ $key ] );
					}
				}
			} else {
				$row = array(
					'label'   => $this->clean_html( $choice ),
					'value'   => '',
					'default' => '',
				);
			}
			$out[ $i++ ] = $row;
		}
		return $out;
	}

	/**
	 * Apply AI field settings to a field.
	 *
	 * @param array<string, mixed> $field   Current field.
	 * @param array<string, mixed> $changes Settings to set.
	 * @return array<string, mixed>
	 */
	private function apply_field( array $field, array $changes ): array {
		foreach ( $changes as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( in_array( $key, array( 'id', 'type' ), true ) || '' === $key ) {
				continue;
			}
			if ( 'choices' === $key ) {
				$field['choices'] = $this->choices( $value );
			} elseif ( false === $value && in_array( $key, array( 'required', 'label_hide', 'confirmation', 'limit_enabled' ), true ) ) {
				unset( $field[ $key ] );
			} else {
				$field[ $key ] = $this->value( $value );
			}
		}
		return $field;
	}

	/**
	 * A new field with WPForms' defaults for its type.
	 *
	 * @param mixed $input AI field.
	 * @param int   $id    Field id.
	 * @return array<string, mixed>
	 * @throws \RuntimeException When the type is unknown.
	 */
	private function new_field( $input, int $id ): array {
		$input = (array) $input;
		$type  = sanitize_key( (string) ( $input['type'] ?? '' ) );
		$types = $this->types();
		if ( ! isset( $types[ $type ] ) ) {
			/* translators: 1: field type, 2: field types. */
			throw new \RuntimeException( esc_html( sprintf( __( 'Unknown field type "%1$s". Types on this site: %2$s.', 'smarto-smart-mcp' ), $type, implode( ', ', array_keys( $types ) ) ) ) );
		}
		$new   = array(
			'id'   => (string) $id,
			'type' => $type,
		);
		$field = (array) apply_filters( 'wpforms_field_new_default', $new ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPForms' own filter.
		if ( 'name' === $type && ! isset( $input['format'] ) ) {
			$field['format'] = 'first-last';
		}
		$field = $this->apply_field( $field, $input );
		if ( '' === (string) ( $field['label'] ?? '' ) ) {
			$field['label'] = (string) ( $types[ $type ]->name ?? $type );
		}
		return $field;
	}

	/**
	 * Next free field id.
	 *
	 * @param array<string, mixed> $data Form data.
	 */
	private function next_id( array $data ): int {
		$ids = array_map( 'intval', array_keys( $data['fields'] ) );
		return max( (int) ( $data['field_id'] ?? 0 ), $ids ? max( $ids ) + 1 : 1, 1 );
	}

	/**
	 * Notifications or confirmations from the AI, keyed from 1.
	 *
	 * @param string $kind  notifications or confirmations.
	 * @param mixed  $items Items.
	 * @return array<int, array<string, string>>
	 * @throws \RuntimeException When Lite gets more than one.
	 */
	private function messages( string $kind, $items ): array {
		$items = array_values( (array) $items );
		if ( count( $items ) > 1 && ! $this->is_pro() ) {
			/* translators: %s: notifications or confirmations. */
			throw new \RuntimeException( esc_html( sprintf( __( 'WPForms Lite allows one item in %s. More are part of WPForms Pro.', 'smarto-smart-mcp' ), $kind ) ) );
		}
		$out = array();
		foreach ( $items as $i => $item ) {
			$item = (array) $item;
			if ( 'notifications' === $kind ) {
				$row = array(
					'notification_name' => sanitize_text_field( (string) ( $item['name'] ?? $item['notification_name'] ?? __( 'Default Notification', 'smarto-smart-mcp' ) ) ),
					'email'             => $this->one_line( $item['email'] ?? '{admin_email}' ),
					'subject'           => $this->one_line( $item['subject'] ?? '' ),
					'sender_name'       => $this->one_line( $item['sender_name'] ?? get_bloginfo( 'name' ) ),
					'sender_address'    => $this->one_line( $item['sender_address'] ?? '{admin_email}' ),
					'replyto'           => $this->one_line( $item['replyto'] ?? '' ),
					'message'           => $this->clean_html( $item['message'] ?? '{all_fields}' ),
				);
				if ( isset( $item['carboncopy'] ) ) {
					$row['carboncopy'] = $this->one_line( $item['carboncopy'] );
				}
			} else {
				$type = in_array( $item['type'] ?? 'message', array( 'message', 'page', 'redirect' ), true ) ? (string) ( $item['type'] ?? 'message' ) : 'message';
				$row  = array(
					'name'           => sanitize_text_field( (string) ( $item['name'] ?? __( 'Default Confirmation', 'smarto-smart-mcp' ) ) ),
					'type'           => $type,
					'message'        => $this->clean_html( $item['message'] ?? '' ),
					'message_scroll' => ! isset( $item['message_scroll'] ) || ! empty( $item['message_scroll'] ) ? '1' : '0',
					'page'           => (string) absint( $item['page'] ?? 0 ),
					'redirect'       => esc_url_raw( (string) ( $item['redirect'] ?? '' ) ),
				);
				if ( 'page' === $type && ! get_post( (int) $row['page'] ) ) {
					throw new \RuntimeException( esc_html__( 'Confirmation type page needs the id of an existing page.', 'smarto-smart-mcp' ) );
				}
				if ( 'redirect' === $type && '' === $row['redirect'] ) {
					throw new \RuntimeException( esc_html__( 'Confirmation type redirect needs a URL.', 'smarto-smart-mcp' ) );
				}
			}
			$out[ $i + 1 ] = $row;
		}
		return $out;
	}

	/**
	 * Apply settings, notifications and confirmations from the arguments.
	 *
	 * @param array<string, mixed> $data Form data.
	 * @param array<string, mixed> $args Arguments.
	 * @param string[]             $changed Changed parts, filled in.
	 * @return array<string, mixed>
	 * @throws \RuntimeException On an unknown setting.
	 */
	private function apply_settings( array $data, array $args, array &$changed ): array {
		if ( isset( $args['title'] ) ) {
			$data['settings']['form_title'] = sanitize_text_field( (string) $args['title'] );
			$changed[]                      = 'title';
		}
		if ( isset( $args['settings'] ) && is_array( $args['settings'] ) ) {
			$unknown = array();
			foreach ( $args['settings'] as $key => $value ) {
				$key = sanitize_key( (string) $key );
				if ( in_array( $key, array( 'notifications', 'confirmations' ), true ) ) {
					$args[ $key ] = $value;
					continue;
				}
				if ( ! in_array( $key, self::SETTINGS, true ) && ! array_key_exists( $key, $data['settings'] ) ) {
					$unknown[] = $key;
					continue;
				}
				$data['settings'][ $key ] = 'form_tags' === $key ? array_map( 'sanitize_text_field', (array) $value ) : $this->value( $value );
				$changed[]                = 'settings.' . $key;
			}
			if ( $unknown ) {
				/* translators: 1: setting keys, 2: allowed keys. */
				throw new \RuntimeException( esc_html( sprintf( __( 'Unknown settings: %1$s. Allowed: %2$s, or keys the form already has (get_form).', 'smarto-smart-mcp' ), implode( ', ', $unknown ), implode( ', ', self::SETTINGS ) ) ) );
			}
		}
		foreach ( array( 'notifications', 'confirmations' ) as $kind ) {
			if ( isset( $args[ $kind ] ) && is_array( $args[ $kind ] ) ) {
				$data['settings'][ $kind ] = $this->messages( $kind, $args[ $kind ] );
				if ( 'notifications' === $kind && $data['settings'][ $kind ] ) {
					$data['settings']['notification_enable'] = '1';
				}
				$changed[] = $kind;
			}
		}
		return $data;
	}

	/**
	 * Problems in a form: smart tags that point to missing fields, no way to reply.
	 *
	 * @param array<string, mixed> $data Form data.
	 * @return string[]
	 */
	private function problems( array $data ): array {
		$out  = array();
		$ids  = array_map( 'strval', array_keys( (array) $data['fields'] ) );
		$text = wp_json_encode( array( $data['settings']['notifications'] ?? array(), $data['settings']['confirmations'] ?? array() ) );
		if ( preg_match_all( '/field_id=\\\\?"(\d+)/', (string) $text, $m ) ) {
			foreach ( array_unique( $m[1] ) as $id ) {
				if ( ! in_array( (string) $id, $ids, true ) ) {
					/* translators: %s: field id. */
					$out[] = sprintf( __( 'A notification or confirmation uses {field_id="%s"}, but the form has no field with that id.', 'smarto-smart-mcp' ), $id );
				}
			}
		}
		if ( ! $data['fields'] ) {
			$out[] = __( 'The form has no fields.', 'smarto-smart-mcp' );
		}
		if ( ! empty( $data['settings']['notification_enable'] ) && empty( $data['settings']['notifications'] ) ) {
			$out[] = __( 'Notifications are on, but none is set up.', 'smarto-smart-mcp' );
		}
		return $out;
	}

	/**
	 * Result after a save, read back from the saved form.
	 *
	 * @param int      $id      Form id.
	 * @param string[] $changed Changed parts.
	 * @return array<string, mixed>
	 */
	private function saved( int $id, array $changed ): array {
		$data   = $this->data( $id );
		$fields = array();
		foreach ( $data['fields'] as $field ) {
			$fields[] = array_filter(
				array(
					'id'       => (int) ( $field['id'] ?? 0 ),
					'type'     => (string) ( $field['type'] ?? '' ),
					'label'    => (string) ( $field['label'] ?? '' ),
					'required' => ! empty( $field['required'] ),
				)
			);
		}
		$problems = $this->problems( $data );
		return $this->success(
			array(
				'id'        => $id,
				'title'     => (string) get_the_title( $id ),
				'changed'   => array_values( array_unique( $changed ) ),
				'fields'    => $fields,
				'shortcode' => '[wpforms id="' . $id . '"]',
				'problems'  => $problems,
			)
		);
	}

	/**
	 * Create a form, from a template or blank, then apply fields and settings.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create( array $args ): array {
		$this->can( 'create_forms' );
		$title = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
		if ( '' === $title ) {
			return $this->error( __( 'title is required.', 'smarto-smart-mcp' ) );
		}
		$template = sanitize_text_field( (string) ( $args['template'] ?? 'blank' ) );
		$slugs    = array_column( (array) ( $this->templates()['templates'] ?? array() ), 'slug' );
		if ( ! in_array( $template, $slugs, true ) ) {
			/* translators: %s: template slugs. */
			return $this->error( sprintf( __( 'Unknown template. Installed templates: %s.', 'smarto-smart-mcp' ), implode( ', ', $slugs ) ) );
		}
		// Check fields before anything is created.
		$fields = array();
		if ( isset( $args['fields'] ) && is_array( $args['fields'] ) ) {
			foreach ( array_values( $args['fields'] ) as $i => $input ) {
				$fields[ $i + 1 ] = $this->new_field( $input, $i + 1 );
			}
		}

		$id = (int) $this->handler()->add(
			$title,
			array(),
			array(
				'template' => $template,
				'builder'  => false,
			)
		);
		if ( ! $id ) {
			return $this->error( __( 'WPForms could not create the form.', 'smarto-smart-mcp' ) );
		}
		$changed = array( 'created from template ' . $template );
		$data    = $this->data( $id );
		if ( $fields ) {
			$data['fields']   = $fields;
			$data['field_id'] = count( $fields ) + 1;
			$changed[]        = 'fields';
		}
		$data = $this->apply_settings( $data, array_diff_key( $args, array( 'title' => 1 ) ), $changed );
		if ( count( $changed ) > 1 ) {
			$this->store( $id, $data );
		}
		return $this->saved( $id, $changed );
	}

	/**
	 * Change settings, notifications or confirmations.
	 *
	 * @param int                  $id   Form id.
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_form( int $id, array $args ): array {
		$data    = $this->data( $id );
		$changed = array();
		$data    = $this->apply_settings( $data, $args, $changed );
		if ( ! $changed ) {
			return $this->error( __( 'Nothing to change. Send title, settings, notifications or confirmations. Fields have their own actions.', 'smarto-smart-mcp' ) );
		}
		$this->store( $id, $data );
		return $this->saved( $id, $changed );
	}

	/**
	 * Add, change, remove or move one field.
	 *
	 * @param string               $action Action.
	 * @param int                  $id     Form id.
	 * @param array<string, mixed> $args   Arguments.
	 * @return array<string, mixed>
	 */
	private function field_action( string $action, int $id, array $args ): array {
		$data     = $this->data( $id );
		$field_id = $this->int_arg( $args, 'field_id' );
		if ( 'add_field' !== $action && ! isset( $data['fields'][ $field_id ] ) ) {
			/* translators: %s: field ids. */
			return $this->error( sprintf( __( 'Field not found. Field ids in this form: %s.', 'smarto-smart-mcp' ), implode( ', ', array_keys( $data['fields'] ) ) ) );
		}
		$fields = $data['fields'];
		switch ( $action ) {
			case 'add_field':
				if ( empty( $args['field'] ) || ! is_array( $args['field'] ) ) {
					return $this->error( __( 'field is required, for example {"type":"text","label":"Phone"}.', 'smarto-smart-mcp' ) );
				}
				$field_id         = $this->next_id( $data );
				$fields           = $this->place( $fields, $field_id, $this->new_field( $args['field'], $field_id ), $args['position'] ?? null );
				$data['field_id'] = $field_id + 1;
				$changed          = array( 'added field ' . $field_id );
				break;
			case 'update_field':
				if ( empty( $args['field'] ) || ! is_array( $args['field'] ) ) {
					return $this->error( __( 'field is required: only the settings to change.', 'smarto-smart-mcp' ) );
				}
				if ( isset( $args['field']['type'] ) && (string) $args['field']['type'] !== (string) $fields[ $field_id ]['type'] ) {
					return $this->error( __( 'The field type cannot be changed. Remove the field and add a new one.', 'smarto-smart-mcp' ) );
				}
				$fields[ $field_id ] = $this->apply_field( (array) $fields[ $field_id ], $args['field'] );
				$changed             = array( 'changed field ' . $field_id );
				break;
			case 'remove_field':
				unset( $fields[ $field_id ] );
				$changed = array( 'removed field ' . $field_id );
				break;
			default:
				$field = $fields[ $field_id ];
				unset( $fields[ $field_id ] );
				$fields  = $this->place( $fields, $field_id, $field, $args['position'] ?? null );
				$changed = array( 'moved field ' . $field_id );
		}
		$data['fields'] = $fields;
		$this->store( $id, $data );
		return $this->saved( $id, $changed );
	}

	/**
	 * Insert a field at a position, keeping the fields keyed by id.
	 *
	 * @param array<int|string, mixed> $fields   Fields.
	 * @param int                      $field_id Field id.
	 * @param array<string, mixed>     $field    Field.
	 * @param mixed                    $position 0-based position, null for the end.
	 * @return array<int|string, mixed>
	 */
	private function place( array $fields, int $field_id, array $field, $position ): array {
		$keys = array_keys( $fields );
		$at   = null === $position ? count( $keys ) : max( 0, min( count( $keys ), (int) $position ) );
		$out  = array();
		foreach ( $keys as $i => $key ) {
			if ( $i === $at ) {
				$out[ $field_id ] = $field;
			}
			$out[ $key ] = $fields[ $key ];
		}
		if ( ! isset( $out[ $field_id ] ) ) {
			$out[ $field_id ] = $field;
		}
		return $out;
	}

	/**
	 * Copy a form.
	 *
	 * @param int $id Form id.
	 * @return array<string, mixed>
	 */
	private function duplicate( int $id ): array {
		$this->data( $id );
		$this->can( 'create_forms' );
		$ids = $this->handler()->duplicate( $id );
		if ( ! $ids ) {
			return $this->error( __( 'WPForms could not copy the form.', 'smarto-smart-mcp' ) );
		}
		$new = (int) reset( $ids );
		return $this->saved( $new, array( 'copy of form ' . $id ) );
	}

	/**
	 * Move a form to the trash or back.
	 *
	 * @param int    $id     Form id.
	 * @param string $status trash or publish.
	 * @return array<string, mixed>
	 */
	private function set_status( int $id, string $status ): array {
		$this->data( $id );
		if ( ! $this->handler()->update_status( $id, $status ) ) {
			return $this->error( __( 'WPForms could not change the form status.', 'smarto-smart-mcp' ) );
		}
		return $this->success(
			array(
				'id'     => $id,
				'status' => (string) get_post_status( $id ),
				'note'   => 'trash' === $status ? __( 'Pages that show this form show nothing until it is restored.', 'smarto-smart-mcp' ) : '',
			)
		);
	}

	/**
	 * Delete a form for good, with its stored entries.
	 *
	 * @param int $id Form id.
	 * @return array<string, mixed>
	 */
	private function delete( int $id ): array {
		$data = $this->data( $id );
		$this->can( 'delete_form_single', $id );
		if ( ! $this->handler()->delete( array( $id ) ) ) {
			return $this->error( __( 'WPForms could not delete the form.', 'smarto-smart-mcp' ) );
		}
		return $this->success(
			array(
				'deleted' => $id,
				'backup'  => array(
					'title'    => (string) ( $data['settings']['form_title'] ?? '' ),
					'fields'   => array_values( $data['fields'] ),
					'settings' => $data['settings'],
				),
				'note'    => __( 'Deleted for good with its stored entries; undo cannot bring it back. The backup holds its fields and settings if the user wants it again. trash_form is the safe choice next time.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * WPForms Pro's entry handler, or null on Lite.
	 *
	 * @return object|null
	 */
	private function entry_handler(): ?object {
		$wpforms = wpforms();
		$handler = method_exists( $wpforms, 'obj' ) ? $wpforms->obj( 'entry' ) : null;
		return is_object( $handler ) && method_exists( $handler, 'get_entries' ) ? $handler : null;
	}

	/**
	 * Entries of a form, newest first.
	 *
	 * @param int                  $id   Form id.
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_entries( int $id, array $args ): array {
		$handler = $this->entry_handler();
		if ( ! $handler ) {
			return $this->error( __( 'WPForms Lite does not store entries; submissions are only emailed. Entries are stored by WPForms Pro.', 'smarto-smart-mcp' ) );
		}
		$this->data( $id );
		$this->can( 'view_entries_form_single', $id );
		list( $limit, $offset ) = $this->paging( $args );
		$rows                   = (array) $handler->get_entries(
			array(
				'form_id' => $id,
				'number'  => $limit,
				'offset'  => $offset,
				'order'   => 'DESC',
			)
		);
		return $this->success(
			array(
				'entries' => array_map( array( $this, 'entry' ), $rows ),
				'note'    => __( 'Entries hold personal data. Show only what the user asked for and never copy it into public content.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * One entry.
	 *
	 * @param int $entry_id Entry id.
	 * @return array<string, mixed>
	 */
	private function get_entry( int $entry_id ): array {
		$handler = $this->entry_handler();
		if ( ! $handler ) {
			return $this->error( __( 'WPForms Lite does not store entries; submissions are only emailed. Entries are stored by WPForms Pro.', 'smarto-smart-mcp' ) );
		}
		$row = $entry_id ? $handler->get( $entry_id ) : null;
		if ( ! $row ) {
			return $this->error( __( 'Entry not found.', 'smarto-smart-mcp' ) );
		}
		$this->can( 'view_entries_form_single', (int) $row->form_id );
		return $this->success( array( 'entry' => $this->entry( $row ) ) );
	}

	/**
	 * An entry row for the AI.
	 *
	 * @param object $row Entry row.
	 * @return array<string, mixed>
	 */
	private function entry( $row ): array {
		$fields = array();
		foreach ( (array) json_decode( (string) ( $row->fields ?? '' ), true ) as $field ) {
			$fields[ (string) ( $field['name'] ?? $field['id'] ?? '' ) ] = $field['value'] ?? '';
		}
		return array(
			'id'      => (int) ( $row->entry_id ?? 0 ),
			'form_id' => (int) ( $row->form_id ?? 0 ),
			'date'    => (string) ( $row->date ?? '' ),
			'status'  => (string) ( $row->status ?? '' ),
			'viewed'  => ! empty( $row->viewed ),
			'starred' => ! empty( $row->starred ),
			'fields'  => $fields,
		);
	}
}
