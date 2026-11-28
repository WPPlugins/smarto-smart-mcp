<?php
/**
 * Contact Form 7 forms, mail settings and Flamingo entries.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Integrations;

use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works through Contact Form 7's own functions (wpcf7_save_contact_form, the
 * config validator) so its sanitizing and hooks run as in its editor. The plugin's
 * integration settings (reCAPTCHA, Stripe and others) are never changed.
 */
class Contact_Form_7_Tool extends Form_Tool_Base {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission   = defined( 'WPCF7_ADMIN_READ_CAPABILITY' ) ? (string) WPCF7_ADMIN_READ_CAPABILITY : 'edit_posts';
		$this->risk         = self::RISK_MEDIUM;
		$this->read_actions = array( 'status', 'list_forms', 'get_form', 'form_tags', 'list_entries', 'get_entry' );
		$this->high_actions = array( 'delete_form' );
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'contact_form_7';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Contact Form 7 forms. status, list_forms, get_form (form template, fields, mail, mail_2, messages, additional settings, problems, where it is placed), form_tags (form-tag syntax). create_form / update_form: form (template with form-tags like [text* your-name] [email* your-email] [textarea your-message] [submit "Send"]), mail and mail_2 (subject, sender, recipient, body, additional_headers, attachments, use_html, exclude_blank; mail_2 also active), messages (key: text, keys from get_form), additional_settings (lines like "demo_mode: on"). Only the parts you send change. Mail tags like [your-name] must match field names. dry_run checks without saving. duplicate_form, delete_form (permanent, ask first). Entries are stored only with the Flamingo plugin: list_entries, get_entry, entry_action (spam, not_spam, trash, restore). Place a form with the shortcode or block from get_form using the post or block tools.', 'smarto-smart-mcp' );
	}

	/**
	 * Mail object schema.
	 *
	 * @param bool $second Mail (2).
	 * @return array<string, mixed>
	 */
	private function mail_schema( bool $second ): array {
		$props = array(
			'subject'            => array( 'type' => 'string' ),
			'sender'             => array(
				'type'        => 'string',
				'description' => __( 'From, for example: [_site_title] <wordpress@example.com>. Use an address on the site domain.', 'smarto-smart-mcp' ),
			),
			'recipient'          => array( 'type' => 'string' ),
			'body'               => array( 'type' => 'string' ),
			'additional_headers' => array(
				'type'        => 'string',
				'description' => __( 'One header per line, for example Reply-To: [your-email]', 'smarto-smart-mcp' ),
			),
			'attachments'        => array( 'type' => 'string' ),
			'use_html'           => array( 'type' => 'boolean' ),
			'exclude_blank'      => array( 'type' => 'boolean' ),
		);
		if ( $second ) {
			$props['active'] = array( 'type' => 'boolean' );
		}
		return array(
			'type'       => 'object',
			'properties' => $props,
		);
	}

	/**
	 * Parameter schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'action'              => array(
					'type' => 'string',
					'enum' => array( 'status', 'list_forms', 'get_form', 'form_tags', 'create_form', 'update_form', 'duplicate_form', 'delete_form', 'list_entries', 'get_entry', 'entry_action' ),
				),
				'form_id'             => array( 'type' => 'integer' ),
				'title'               => array( 'type' => 'string' ),
				'locale'              => array(
					'type'        => 'string',
					'description' => __( 'Form language, for example en_US (create_form, update_form).', 'smarto-smart-mcp' ),
				),
				'form'                => array( 'type' => 'string' ),
				'mail'                => $this->mail_schema( false ),
				'mail_2'              => $this->mail_schema( true ),
				'messages'            => array(
					'type'                 => 'object',
					'additionalProperties' => array( 'type' => 'string' ),
				),
				'additional_settings' => array( 'type' => 'string' ),
				'dry_run'             => array(
					'type'        => 'boolean',
					'description' => __( 'create_form, update_form: check and report problems without saving.', 'smarto-smart-mcp' ),
				),
				'entry_id'            => array( 'type' => 'integer' ),
				'entry_status'        => array(
					'type' => 'string',
					'enum' => array( 'spam', 'not_spam', 'trash', 'restore' ),
				),
				'filter'              => array(
					'type'        => 'string',
					'enum'        => array( 'inbox', 'spam', 'trash' ),
					'description' => __( 'list_entries: which entries, default inbox.', 'smarto-smart-mcp' ),
				),
				'search'              => array( 'type' => 'string' ),
				'limit'               => array( 'type' => 'integer' ),
				'offset'              => array( 'type' => 'integer' ),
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
		if ( ! class_exists( 'WPCF7_ContactForm' ) || ! function_exists( 'wpcf7_save_contact_form' ) ) {
			return $this->error( __( 'Contact Form 7 is not active.', 'smarto-smart-mcp' ) );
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
		switch ( $action ) {
			case 'status':
				return $this->status();
			case 'list_forms':
				return $this->list_forms();
			case 'get_form':
				return $this->get_form( $this->int_arg( $args, 'form_id' ) );
			case 'form_tags':
				return $this->form_tags();
			case 'create_form':
				return $this->save( 0, $args );
			case 'update_form':
				$id = $this->int_arg( $args, 'form_id' );
				return $id ? $this->save( $id, $args ) : $this->error( __( 'form_id is required.', 'smarto-smart-mcp' ) );
			case 'duplicate_form':
				return $this->duplicate( $this->int_arg( $args, 'form_id' ), (string) ( $args['title'] ?? '' ) );
			case 'delete_form':
				return $this->delete( $this->int_arg( $args, 'form_id' ) );
			case 'list_entries':
				return $this->list_entries( $args );
			case 'get_entry':
				return $this->get_entry( $this->int_arg( $args, 'entry_id' ) );
			case 'entry_action':
				return $this->entry_action( $this->int_arg( $args, 'entry_id' ), (string) ( $args['entry_status'] ?? '' ) );
		}
		return $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) );
	}

	/**
	 * Contact Form 7's own capability check (its meta capabilities map to roles).
	 *
	 * @param string $cap Contact Form 7 capability.
	 * @param int    $id  Form id, for single-form capabilities.
	 */
	private function cf7_can( string $cap, int $id = 0 ): bool {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Contact Form 7 maps its capabilities in map_meta_cap.
		return $id ? current_user_can( $cap, $id ) : current_user_can( $cap );
	}

	/**
	 * Refuse when the user may not read forms.
	 *
	 * @throws \RuntimeException When not allowed.
	 */
	private function can_read(): void {
		if ( ! $this->cf7_can( 'wpcf7_read_contact_forms' ) ) {
			throw new \RuntimeException( esc_html__( 'You are not allowed to view Contact Form 7 forms.', 'smarto-smart-mcp' ) );
		}
	}

	/**
	 * A form the user may read.
	 *
	 * @param int $id Form id.
	 * @throws \RuntimeException When missing or not allowed.
	 */
	private function form( int $id ): \WPCF7_ContactForm {
		$this->can_read();
		$form = $id ? wpcf7_contact_form( $id ) : null;
		if ( ! $form ) {
			throw new \RuntimeException( esc_html__( 'Form not found. Use list_forms for the ids.', 'smarto-smart-mcp' ) );
		}
		return $form;
	}

	/**
	 * Plugin status.
	 *
	 * @return array<string, mixed>
	 */
	private function status(): array {
		$this->can_read();
		$services = array();
		if ( class_exists( 'WPCF7_Integration' ) ) {
			foreach ( array( 'recaptcha', 'turnstile', 'stripe', 'constant_contact', 'sendinblue' ) as $name ) {
				$service = \WPCF7_Integration::get_instance()->get_service( $name );
				if ( is_object( $service ) && method_exists( $service, 'is_active' ) && $service->is_active() ) {
					$services[] = $name;
				}
			}
		}
		return $this->success(
			array(
				'version'              => (string) WPCF7_VERSION,
				'forms'                => (int) ( wp_count_posts( \WPCF7_ContactForm::post_type )->publish ?? 0 ),
				'entries_stored'       => class_exists( 'Flamingo_Inbound_Message' ),
				'entries_note'         => class_exists( 'Flamingo_Inbound_Message' ) ? '' : __( 'Contact Form 7 only sends emails. Submissions are kept only when the Flamingo plugin is active.', 'smarto-smart-mcp' ),
				'connected_services'   => $services,
				'config_check_enabled' => function_exists( 'wpcf7_validate_configuration' ) ? (bool) wpcf7_validate_configuration() : true,
			)
		);
	}

	/**
	 * All forms.
	 *
	 * @return array<string, mixed>
	 */
	private function list_forms(): array {
		$this->can_read();
		$out = array();
		foreach ( \WPCF7_ContactForm::find( array( 'posts_per_page' => 100 ) ) as $form ) {
			$out[] = array(
				'id'        => (int) $form->id(),
				'title'     => (string) $form->title(),
				'shortcode' => (string) $form->shortcode(),
				'locale'    => (string) $form->locale(),
				'fields'    => count( array_filter( $form->scan_form_tags(), static fn( $t ) => '' !== (string) $t->name ) ),
				'problems'  => count( $this->problems( $form ) ),
			);
		}
		return $this->success( array( 'forms' => $out ) );
	}

	/**
	 * Configuration problems of a form, as Contact Form 7 reports them.
	 *
	 * @param \WPCF7_ContactForm $form Form.
	 * @return string[]
	 */
	private function problems( \WPCF7_ContactForm $form ): array {
		if ( ! class_exists( 'WPCF7_ConfigValidator' ) ) {
			return array();
		}
		$validator = new \WPCF7_ConfigValidator( $form );
		$validator->validate();
		$out = array();
		foreach ( (array) $validator->collect_error_messages( array( 'decodes_html_entities' => true ) ) as $section => $errors ) {
			foreach ( (array) $errors as $error ) {
				$out[] = $section . ': ' . wp_strip_all_tags( (string) ( is_array( $error ) ? ( $error['message'] ?? '' ) : $error ) );
			}
		}
		return array_merge( $out, $this->unknown_mail_tags( $form ) );
	}

	/**
	 * Mail tags in active mails that match no field of the form.
	 *
	 * @param \WPCF7_ContactForm $form Form.
	 * @return string[]
	 */
	private function unknown_mail_tags( \WPCF7_ContactForm $form ): array {
		$known = array_map( 'strval', (array) $form->collect_mail_tags() );
		$out   = array();
		foreach ( array( 'mail', 'mail_2' ) as $key ) {
			$mail = (array) $form->prop( $key );
			if ( 'mail_2' === $key && empty( $mail['active'] ) ) {
				continue;
			}
			$text = implode( "\n", array_map( 'strval', array_intersect_key( $mail, array_flip( array( 'subject', 'sender', 'recipient', 'body', 'additional_headers' ) ) ) ) );
			if ( ! preg_match_all( '/\[\s*([a-zA-Z][0-9a-zA-Z:._-]*)\s*\]/', $text, $m ) ) {
				continue;
			}
			foreach ( array_unique( $m[1] ) as $tag ) {
				if ( ! in_array( $tag, $known, true ) ) {
					/* translators: 1: mail name, 2: mail tag. */
					$out[] = sprintf( __( '%1$s: [%2$s] matches no field in the form, so it stays empty or shows as text.', 'smarto-smart-mcp' ), $key, $tag );
				}
			}
		}
		return $out;
	}

	/**
	 * One form with everything the editor shows.
	 *
	 * @param int $id Form id.
	 * @return array<string, mixed>
	 */
	private function get_form( int $id ): array {
		$form   = $this->form( $id );
		$props  = $form->get_properties();
		$fields = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			$fields[] = array_filter(
				array(
					'name'     => (string) $tag->name,
					'type'     => (string) $tag->type,
					'required' => $tag->is_required(),
					'options'  => array_values( (array) $tag->options ),
					'values'   => array_values( (array) $tag->raw_values ),
				),
				static fn( $v ) => array() !== $v && '' !== $v
			);
		}
		$messages = array();
		foreach ( wpcf7_messages() as $key => $message ) {
			$messages[ $key ] = array(
				'description' => (string) ( $message['description'] ?? '' ),
				'text'        => (string) ( $props['messages'][ $key ] ?? '' ),
			);
		}
		$hash = (string) $form->hash();
		return $this->success(
			array(
				'id'                  => (int) $form->id(),
				'title'               => (string) $form->title(),
				'locale'              => (string) $form->locale(),
				'shortcode'           => (string) $form->shortcode(),
				'block'               => '<!-- wp:contact-form-7/contact-form-selector {"id":' . (int) $form->id() . ',"hash":"' . esc_attr( $hash ) . '","title":"' . esc_attr( $form->title() ) . '"} /-->',
				'form'                => (string) ( $props['form'] ?? '' ),
				'fields'              => $fields,
				'mail_tags'           => array_values( (array) $form->collect_mail_tags() ),
				'mail'                => $props['mail'] ?? array(),
				'mail_2'              => $props['mail_2'] ?? array(),
				'messages'            => $messages,
				'additional_settings' => (string) ( $props['additional_settings'] ?? '' ),
				'problems'            => $this->problems( $form ),
				'used_in'             => $this->used_in( array( 'contact-form-7 id="' . $hash, 'contact-form-7 id="' . $form->id() . '"', '"id":' . $form->id() . ',"hash"' ) ),
				'used_in_note'        => __( 'Searched in post content only; page builders that keep their layout elsewhere are not listed.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Form-tag types on this site with their syntax.
	 *
	 * @return array<string, mixed>
	 */
	private function form_tags(): array {
		$this->can_read();
		$types = class_exists( 'WPCF7_FormTagsManager' ) ? array_values( \WPCF7_FormTagsManager::get_instance()->collect_tag_types() ) : array();
		return $this->success(
			array(
				'types'  => $types,
				'syntax' => array(
					'general'    => '[type name option option "value"]. A * after the type (text*, email*) makes it required. Names: letters, numbers, - and _.',
					'text'       => '[text* your-name placeholder "Your name" autocomplete:name] (also email, url, tel)',
					'textarea'   => '[textarea your-message 40x5 maxlength:2000 placeholder "Message"]',
					'number'     => '[number* qty min:1 max:10 step:1] (also range)',
					'date'       => '[date event-date min:2026-01-01]',
					'select'     => '[select* topic include_blank "Sales" "Support"] (multiple allows more than one)',
					'checkbox'   => '[checkbox interests use_label_element "News" "Offers"] (radio for one choice; exclusive limits checkbox to one)',
					'acceptance' => '[acceptance terms] I agree to the terms. [/acceptance] (optional makes it not required)',
					'file'       => '[file upload limit:2mb filetypes:pdf|jpg]',
					'quiz'       => '[quiz check "2+2=?|4"]',
					'hidden'     => '[hidden source "website"]',
					'submit'     => '[submit "Send"]',
					'common'     => 'id:my-id class:my-class default:user_email (prefill), akismet:author|author_email|author_url',
					'mail'       => 'In mail fields use [field-name] and special tags such as [_site_title], [_site_url], [_site_admin_email], [_date], [_time], [_remote_ip], [_url], [_post_title], [_serial_number] (Flamingo).',
				),
			)
		);
	}

	/**
	 * Mail data from the arguments, merged over the current mail.
	 *
	 * @param mixed                $input   Arguments mail.
	 * @param array<string, mixed> $current Current mail.
	 * @return array<string, mixed>
	 */
	private function mail( $input, array $current ): array {
		$mail = $current;
		foreach ( (array) $input as $key => $value ) {
			switch ( $key ) {
				case 'subject':
				case 'sender':
				case 'recipient':
				case 'attachments':
					$mail[ $key ] = $this->one_line( $value );
					break;
				case 'body':
					$mail[ $key ] = $this->clean_html( $value );
					break;
				case 'additional_headers':
					$lines        = array_map( array( $this, 'one_line' ), preg_split( '/\r\n|\r|\n/', (string) $value ) );
					$mail[ $key ] = implode( "\n", array_filter( $lines, static fn( $l ) => '' !== $l ) );
					break;
				case 'active':
				case 'use_html':
				case 'exclude_blank':
					$mail[ $key ] = rest_sanitize_boolean( $value );
					break;
			}
		}
		return $mail;
	}

	/**
	 * Create or update a form through Contact Form 7's own save function.
	 *
	 * @param int                  $id   Form id, 0 to create.
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 * @throws \RuntimeException When not allowed.
	 */
	private function save( int $id, array $args ): array {
		$dry = ! empty( $args['dry_run'] );
		if ( $id ) {
			$current = $this->form( $id );
			if ( ! $this->cf7_can( 'wpcf7_edit_contact_form', $id ) ) {
				throw new \RuntimeException( esc_html__( 'You are not allowed to edit this form.', 'smarto-smart-mcp' ) );
			}
			$props = $current->get_properties();
		} else {
			$this->can_read();
			if ( ! $this->cf7_can( 'wpcf7_edit_contact_forms' ) ) {
				throw new \RuntimeException( esc_html__( 'You are not allowed to create forms.', 'smarto-smart-mcp' ) );
			}
			$props = \WPCF7_ContactForm::get_template()->get_properties();
		}

		$data    = array( 'id' => $id ? $id : -1 );
		$changed = array();
		if ( isset( $args['title'] ) ) {
			$data['title'] = sanitize_text_field( (string) $args['title'] );
			$changed[]     = 'title';
		}
		if ( isset( $args['locale'] ) ) {
			$locale = sanitize_text_field( (string) $args['locale'] );
			if ( function_exists( 'wpcf7_is_valid_locale' ) && ! wpcf7_is_valid_locale( $locale ) ) {
				return $this->error( __( 'Unknown locale. Use a code such as en_US.', 'smarto-smart-mcp' ) );
			}
			$data['locale'] = $locale;
			$changed[]      = 'locale';
		}
		if ( isset( $args['form'] ) ) {
			$data['form'] = $this->clean_html( $args['form'] );
			$changed[]    = 'form';
		}
		foreach ( array( 'mail', 'mail_2' ) as $key ) {
			if ( isset( $args[ $key ] ) && is_array( $args[ $key ] ) ) {
				$data[ $key ] = $this->mail( $args[ $key ], (array) ( $props[ $key ] ?? array() ) );
				$changed[]    = $key;
			}
		}
		if ( isset( $args['messages'] ) && is_array( $args['messages'] ) ) {
			$messages = (array) ( $props['messages'] ?? array() );
			$unknown  = array();
			foreach ( $args['messages'] as $key => $text ) {
				if ( ! array_key_exists( (string) $key, wpcf7_messages() ) ) {
					$unknown[] = (string) $key;
					continue;
				}
				$messages[ (string) $key ] = sanitize_text_field( (string) $text );
			}
			if ( $unknown ) {
				/* translators: %s: message keys. */
				return $this->error( sprintf( __( 'Unknown message keys: %s. get_form lists the keys.', 'smarto-smart-mcp' ), implode( ', ', $unknown ) ) );
			}
			$data['messages'] = $messages;
			$changed[]        = 'messages';
		}
		if ( isset( $args['additional_settings'] ) ) {
			$data['additional_settings'] = sanitize_textarea_field( (string) $args['additional_settings'] );
			$changed[]                   = 'additional_settings';
		}
		if ( $id && ! $changed ) {
			return $this->error( __( 'Nothing to change. Send title, form, mail, mail_2, messages, additional_settings or locale.', 'smarto-smart-mcp' ) );
		}
		if ( ! $id && empty( $data['title'] ) ) {
			return $this->error( __( 'title is required.', 'smarto-smart-mcp' ) );
		}

		$form = wpcf7_save_contact_form( $data, $dry ? 'smartmcp_dry_run' : 'save' );
		if ( ! $form ) {
			return $this->error( __( 'Contact Form 7 could not save the form.', 'smarto-smart-mcp' ) );
		}
		$problems = $this->problems( $form );
		if ( ! $dry && class_exists( 'WPCF7_ConfigValidator' ) && function_exists( 'wpcf7_validate_configuration' ) && wpcf7_validate_configuration() ) {
			$validator = new \WPCF7_ConfigValidator( $form );
			$validator->validate();
			$validator->save();
		}

		$result = array(
			'id'       => (int) $form->id(),
			'title'    => (string) $form->title(),
			'changed'  => $changed ? $changed : array( 'created from the default template' ),
			'problems' => $problems,
		);
		if ( $dry ) {
			$result['dry_run'] = __( 'Nothing was saved.', 'smarto-smart-mcp' );
		} else {
			// Reload: the short id in the shortcode is created during the save.
			$saved               = wpcf7_contact_form( (int) $form->id() );
			$result['shortcode'] = (string) ( $saved ? $saved : $form )->shortcode();
		}
		if ( $problems ) {
			$result['problems_note'] = __( 'Contact Form 7 reports these problems. Fix them, for example mail tags that match no field or a sender address outside the site domain.', 'smarto-smart-mcp' );
		}
		return $this->success( $result );
	}

	/**
	 * Copy a form.
	 *
	 * @param int    $id    Form id.
	 * @param string $title New title.
	 * @return array<string, mixed>
	 * @throws \RuntimeException When not allowed.
	 */
	private function duplicate( int $id, string $title ): array {
		$form = $this->form( $id );
		if ( ! $this->cf7_can( 'wpcf7_edit_contact_forms' ) ) {
			throw new \RuntimeException( esc_html__( 'You are not allowed to create forms.', 'smarto-smart-mcp' ) );
		}
		$copy = $form->copy();
		if ( '' !== trim( $title ) ) {
			$copy->set_title( sanitize_text_field( $title ) );
		}
		$new_id = (int) $copy->save();
		if ( ! $new_id ) {
			return $this->error( __( 'Contact Form 7 could not copy the form.', 'smarto-smart-mcp' ) );
		}
		$saved = wpcf7_contact_form( $new_id );
		return $this->success(
			array(
				'id'        => $new_id,
				'title'     => (string) $copy->title(),
				'shortcode' => (string) ( $saved ? $saved : $copy )->shortcode(),
			)
		);
	}

	/**
	 * Delete a form for good. Its settings are returned so it can be created again.
	 *
	 * @param int $id Form id.
	 * @return array<string, mixed>
	 * @throws \RuntimeException When not allowed.
	 */
	private function delete( int $id ): array {
		$form = $this->form( $id );
		if ( ! $this->cf7_can( 'wpcf7_delete_contact_form', $id ) ) {
			throw new \RuntimeException( esc_html__( 'You are not allowed to delete this form.', 'smarto-smart-mcp' ) );
		}
		$backup = array(
			'title'  => (string) $form->title(),
			'locale' => (string) $form->locale(),
		) + $form->get_properties();
		if ( ! $form->delete() ) {
			return $this->error( __( 'Contact Form 7 could not delete the form.', 'smarto-smart-mcp' ) );
		}
		return $this->success(
			array(
				'deleted' => $id,
				'backup'  => $backup,
				'note'    => __( 'Deleted for good; undo cannot bring it back. Pages that show its shortcode now show nothing. The backup holds its settings if the user wants it again (create_form).', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Refuse when Flamingo is missing or the user may not see entries.
	 *
	 * @param string $cap Flamingo capability.
	 * @throws \RuntimeException When entries are not available.
	 */
	private function entries_ready( string $cap = 'flamingo_edit_inbound_messages' ): void {
		if ( ! class_exists( 'Flamingo_Inbound_Message' ) ) {
			throw new \RuntimeException( esc_html__( 'Contact Form 7 does not store entries. They are kept only when the Flamingo plugin is active; submissions sent before that were only emailed.', 'smarto-smart-mcp' ) );
		}
		if ( ! current_user_can( $cap ) ) {
			throw new \RuntimeException( esc_html__( 'You are not allowed to view or change form entries.', 'smarto-smart-mcp' ) );
		}
	}

	/**
	 * Entries, newest first. A form_id limits them to that form.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_entries( array $args ): array {
		$this->entries_ready();
		list( $limit, $offset ) = $this->paging( $args );
		$query                  = array(
			'posts_per_page' => $limit,
			'offset'         => $offset,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		$filter                 = (string) ( $args['filter'] ?? 'inbox' );
		$query['post_status']   = 'spam' === $filter ? \Flamingo_Inbound_Message::spam_status : ( 'trash' === $filter ? 'trash' : 'publish' );
		$form_id                = $this->int_arg( $args, 'form_id' );
		if ( $form_id ) {
			$link = get_post_meta( $form_id, '_flamingo', true );
			if ( empty( $link['channel'] ) ) {
				return $this->success(
					array(
						'entries' => array(),
						'total'   => 0,
						'note'    => __( 'No stored entries for this form yet.', 'smarto-smart-mcp' ),
					)
				);
			}
			$query['channel_id'] = (int) $link['channel'];
		} else {
			$query['channel'] = 'contact-form-7';
		}
		if ( ! empty( $args['search'] ) ) {
			$query['s'] = sanitize_text_field( (string) $args['search'] );
		}
		$entries = array_map( fn( $m ) => $this->entry( $m, false ), \Flamingo_Inbound_Message::find( $query ) );
		return $this->success(
			array(
				'entries' => $entries,
				'total'   => (int) \Flamingo_Inbound_Message::count(),
				'note'    => __( 'Entries hold personal data. Show only what the user asked for and never copy it into public content.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * One entry.
	 *
	 * @param int $id Entry id.
	 * @return array<string, mixed>
	 */
	private function get_entry( int $id ): array {
		$this->entries_ready();
		return $this->success( array( 'entry' => $this->entry( $this->message( $id ), true ) ) );
	}

	/**
	 * A Flamingo message by id.
	 *
	 * @param int $id Entry id.
	 * @throws \RuntimeException When not found.
	 */
	private function message( int $id ): \Flamingo_Inbound_Message {
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || \Flamingo_Inbound_Message::post_type !== $post->post_type ) {
			throw new \RuntimeException( esc_html__( 'Entry not found. Use list_entries for the ids.', 'smarto-smart-mcp' ) );
		}
		return new \Flamingo_Inbound_Message( $post );
	}

	/**
	 * An entry for the AI.
	 *
	 * @param \Flamingo_Inbound_Message $message Message.
	 * @param bool                      $full    With all fields and details.
	 * @return array<string, mixed>
	 */
	private function entry( \Flamingo_Inbound_Message $message, bool $full ): array {
		$id  = (int) $message->id();
		$out = array(
			'id'      => $id,
			'date'    => (string) get_post_field( 'post_date', $id ),
			'status'  => (string) get_post_status( $id ),
			'form'    => (string) $message->channel,
			'subject' => (string) $message->subject,
			'from'    => (string) $message->from,
		);
		if ( $full ) {
			$meta           = (array) $message->meta;
			$out['fields']  = (array) $message->fields;
			$out['consent'] = (array) $message->consent;
			$out['details'] = array_intersect_key( $meta, array_flip( array( 'url', 'post_id', 'post_title', 'date', 'time', 'serial_number' ) ) );
			$out['spam']    = (bool) $message->spam;
		}
		return $out;
	}

	/**
	 * Mark an entry as spam or not, trash or restore it, through Flamingo.
	 *
	 * @param int    $id     Entry id.
	 * @param string $status spam, not_spam, trash or restore.
	 * @return array<string, mixed>
	 */
	private function entry_action( int $id, string $status ): array {
		$caps = array(
			'spam'     => 'flamingo_spam_inbound_message',
			'not_spam' => 'flamingo_unspam_inbound_message',
			'trash'    => 'flamingo_delete_inbound_message',
			'restore'  => 'flamingo_delete_inbound_message',
		);
		if ( ! isset( $caps[ $status ] ) ) {
			return $this->error( __( 'entry_status must be spam, not_spam, trash or restore.', 'smarto-smart-mcp' ) );
		}
		$this->entries_ready( $caps[ $status ] );
		$message = $this->message( $id );
		switch ( $status ) {
			case 'spam':
				$message->spam();
				break;
			case 'not_spam':
				$message->unspam();
				break;
			case 'trash':
				$message->trash();
				break;
			default:
				$message->untrash();
		}
		return $this->success(
			array(
				'entry_id' => $id,
				'status'   => (string) get_post_status( $id ),
			)
		);
	}
}
