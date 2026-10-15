<?php
/**
 * Elementor page settings tool: page template, diagnostics and repair.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Elementor_Data;
use SmartMCP\Services\Elementor_Page_Settings;
use SmartMCP\Services\Elementor_Tree;
use WP_User;

/**
 * Reads and sets the page template, checks a page's Elementor data for
 * problems, and repairs broken page settings. The template is stored where
 * WordPress reads it (`_wp_page_template`) and kept in sync with Elementor's
 * page settings. Every write is read back before success is reported.
 */
class Elementor_Page_Settings_Tool extends Abstract_Tool {

	/**
	 * Meta key that keeps a backup of page settings before a repair.
	 */
	private const BACKUP_META = '_smartmcp_page_settings_backup';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_pages';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'elementor_page_settings';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Elementor page settings. get = current page template and the templates available; set = change the page template (default, elementor_canvas, elementor_header_footer or a theme template), confirmed by reading it back; diagnose = check a page\'s Elementor data and settings for problems (read-only); repair = fix broken page settings after saving a backup, without touching the page layout. Only available when Elementor is active.', 'smarto-smart-mcp' );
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
				'page_id'  => array(
					'type'        => 'integer',
					'description' => __( 'The WordPress page/post ID.', 'smarto-smart-mcp' ),
				),
				'action'   => array(
					'type'        => 'string',
					'enum'        => array( 'get', 'set', 'diagnose', 'repair' ),
					'description' => __( 'get, set, diagnose or repair.', 'smarto-smart-mcp' ),
				),
				'template' => array(
					'type'        => 'string',
					'description' => __( 'Page template for set: default, elementor_canvas, elementor_header_footer, or a theme template from the "available_templates" list of get. An empty string means default.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'page_id', 'action' ),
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
		if ( ! did_action( 'elementor/loaded' ) ) {
			return $this->error( __( 'Elementor is not active on this site. Install and activate Elementor first.', 'smarto-smart-mcp' ) );
		}

		$page_id = (int) ( $arguments['page_id'] ?? 0 );
		$action  = isset( $arguments['action'] ) ? sanitize_key( (string) $arguments['action'] ) : '';

		if ( $page_id <= 0 ) {
			return $this->error( __( 'A valid page_id is required.', 'smarto-smart-mcp' ) );
		}

		if ( ! in_array( $action, array( 'get', 'set', 'diagnose', 'repair' ), true ) ) {
			return $this->error( __( 'action must be "get", "set", "diagnose" or "repair".', 'smarto-smart-mcp' ) );
		}

		$post = get_post( $page_id );

		if ( ! $post ) {
			return $this->error( __( 'Page not found.', 'smarto-smart-mcp' ) );
		}

		if ( ! $user->has_cap( 'edit_post', $page_id ) ) {
			return $this->error( __( 'You are not allowed to edit this page.', 'smarto-smart-mcp' ) );
		}

		return match ( $action ) {
			'get'      => $this->get_settings( $post ),
			'set'      => $this->set_template( $post, $arguments ),
			'diagnose' => $this->success( $this->diagnose( $post ) ),
			default    => $this->repair( $post ),
		};
	}

	/**
	 * Templates this page can use: template file => name.
	 *
	 * @param \WP_Post $post Page.
	 * @return array<string, string>
	 */
	private function available_templates( \WP_Post $post ): array {
		$templates = array( 'default' => __( 'Default template', 'smarto-smart-mcp' ) );
		foreach ( wp_get_theme()->get_page_templates( $post, $post->post_type ) as $file => $name ) {
			$templates[ (string) $file ] = (string) $name;
		}
		// Elementor adds these through theme_page_templates; listed in case a theme filters them out.
		$templates += array(
			'elementor_canvas'        => 'Elementor Canvas',
			'elementor_header_footer' => 'Elementor Full Width',
		);
		return $templates;
	}

	/**
	 * The page template WordPress uses.
	 *
	 * @param int $page_id Page ID.
	 */
	private function current_template( int $page_id ): string {
		$template = (string) get_post_meta( $page_id, '_wp_page_template', true );
		return '' === $template ? 'default' : $template;
	}

	/**
	 * Read the current template.
	 *
	 * @param \WP_Post $post Page.
	 * @return array<string, mixed>
	 */
	private function get_settings( \WP_Post $post ): array {
		return $this->success(
			array(
				'page_id'             => $post->ID,
				'template'            => $this->current_template( $post->ID ),
				'available_templates' => $this->available_templates( $post ),
			)
		);
	}

	/**
	 * Set the page template and confirm it by reading it back.
	 *
	 * @param \WP_Post             $post      Page.
	 * @param array<string, mixed> $arguments Arguments.
	 * @return array<string, mixed>
	 */
	private function set_template( \WP_Post $post, array $arguments ): array {
		if ( ! isset( $arguments['template'] ) ) {
			return $this->error( __( 'Provide a template to update.', 'smarto-smart-mcp' ) );
		}

		$template  = trim( sanitize_text_field( (string) $arguments['template'] ) );
		$template  = '' === $template ? 'default' : $template;
		$available = $this->available_templates( $post );

		if ( ! isset( $available[ $template ] ) ) {
			/* translators: %s: list of template values. */
			return $this->error( sprintf( __( 'Unknown template. Use one of: %s.', 'smarto-smart-mcp' ), implode( ', ', array_keys( $available ) ) ) );
		}

		update_post_meta( $post->ID, '_wp_page_template', $template );

		// Keep Elementor's own copy in sync, stored as an array.
		$settings             = Elementor_Page_Settings::get( $post->ID );
		$settings['template'] = $template;
		Elementor_Page_Settings::update( $post->ID, $settings );

		clean_post_cache( $post->ID );
		Elementor_Tree::clear_cache();

		$saved = $this->current_template( $post->ID );
		if ( $saved !== $template ) {
			/* translators: 1: requested template, 2: stored template. */
			return $this->error( sprintf( __( 'The template was not saved: requested "%1$s" but the page still uses "%2$s".', 'smarto-smart-mcp' ), $template, $saved ) );
		}

		return $this->success(
			array(
				'page_id'  => $post->ID,
				'template' => $saved,
				'verified' => true,
				'message'  => __( 'Page template saved and confirmed.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Check the page's Elementor data and settings.
	 *
	 * @param \WP_Post $post Page.
	 * @return array<string, mixed>
	 */
	private function diagnose( \WP_Post $post ): array {
		$issues   = array();
		$settings = Elementor_Page_Settings::inspect( $post->ID );

		if ( 'json_string' === $settings['status'] ) {
			$issues[] = __( 'Page settings were saved as text instead of an array (written by an older Smart MCP version). They are repaired automatically when the page loads, or run action "repair".', 'smarto-smart-mcp' );
		} elseif ( 'malformed' === $settings['status'] ) {
			$issues[] = __( 'Page settings are not readable and make Elementor fail with "sanitize_settings() must be of type array". Run action "repair".', 'smarto-smart-mcp' );
		}

		$edit_mode = (string) get_post_meta( $post->ID, '_elementor_edit_mode', true );
		$raw_data  = get_post_meta( $post->ID, '_elementor_data', true );
		$data      = array(
			'present'       => '' !== $raw_data && null !== $raw_data,
			'valid'         => false,
			'element_count' => 0,
		);

		if ( $data['present'] ) {
			$decoded = Elementor_Data::decode( $raw_data );
			if ( is_wp_error( $decoded ) ) {
				$data['error'] = $decoded->get_error_message();
				$issues[]      = __( 'The Elementor layout data cannot be read.', 'smarto-smart-mcp' );
			} else {
				$valid                 = Elementor_Data::validate( $decoded );
				$data['valid']         = ! is_wp_error( $valid );
				$data['element_count'] = Elementor_Tree::count_elements( $decoded );
				$data['layout_mode']   = Elementor_Data::detect_layout_mode( $decoded );
				if ( is_wp_error( $valid ) ) {
					$data['error'] = $valid->get_error_message();
					$issues[]      = $valid->get_error_message();
				}
			}
		}

		if ( 'builder' === $edit_mode && ! $data['present'] ) {
			$issues[] = __( 'The page is set to the Elementor builder but has no layout data.', 'smarto-smart-mcp' );
		}

		$template = $this->current_template( $post->ID );
		if ( ! isset( $this->available_templates( $post )[ $template ] ) ) {
			/* translators: %s: template file. */
			$issues[] = sprintf( __( 'The page template "%s" does not exist in the active theme.', 'smarto-smart-mcp' ), $template );
		}

		$render = $this->render_check( $post->ID );
		if ( true !== $render ) {
			$issues[] = $render;
		}

		return array(
			'page_id'        => $post->ID,
			'status'         => $post->post_status,
			'edit_mode'      => '' === $edit_mode ? 'not set' : $edit_mode,
			'template'       => $template,
			'page_settings'  => array(
				'status'   => $settings['status'],
				'raw_type' => $settings['raw_type'],
				'keys'     => array_keys( $settings['settings'] ),
			),
			'elementor_data' => $data,
			'renders'        => true === $render,
			'healthy'        => ! $issues,
			'issues'         => $issues,
			'has_backup'     => '' !== get_post_meta( $post->ID, self::BACKUP_META, true ),
			'edit_url'       => add_query_arg(
				array(
					'post'   => $post->ID,
					'action' => 'elementor',
				),
				admin_url( 'post.php' )
			),
		);
	}

	/**
	 * Ask Elementor to load the page's settings, as it does when rendering.
	 *
	 * @param int $page_id Page ID.
	 * @return true|string True when it loads, otherwise the error.
	 */
	private function render_check( int $page_id ) {
		try {
			$document = \Elementor\Plugin::$instance->documents->get( $page_id, false );
			if ( $document ) {
				$document->get_settings();
			}
			return true;
		} catch ( \Throwable $e ) {
			return sprintf(
				/* translators: %s: error message. */
				__( 'Elementor fails to load this page: %s', 'smarto-smart-mcp' ),
				$e->getMessage()
			);
		}
	}

	/**
	 * Repair broken page settings. A backup is saved first; the layout data
	 * (_elementor_data) is never changed.
	 *
	 * @param \WP_Post $post Page.
	 * @return array<string, mixed>
	 */
	private function repair( \WP_Post $post ): array {
		$before = Elementor_Page_Settings::inspect( $post->ID );

		if ( in_array( $before['status'], array( 'ok', 'empty' ), true ) ) {
			return $this->success(
				array(
					'page_id'  => $post->ID,
					'repaired' => false,
					'message'  => __( 'The page settings are fine. Nothing to repair.', 'smarto-smart-mcp' ),
					'diagnose' => $this->diagnose( $post ),
				)
			);
		}

		// Raw stored value, kept so the repair can be undone by hand.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the exact stored text for the backup; get_post_meta() would return the repaired array.
		$raw = (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s LIMIT 1", $post->ID, Elementor_Page_Settings::META ) );
		update_post_meta(
			$post->ID,
			self::BACKUP_META,
			wp_slash(
				array(
					'time'  => gmdate( 'c' ),
					'value' => $raw,
				)
			)
		);

		$settings = $before['settings'];
		$template = (string) get_post_meta( $post->ID, '_wp_page_template', true );
		if ( '' !== $template ) {
			$settings['template'] = $template;
		}

		if ( ! Elementor_Page_Settings::update( $post->ID, $settings ) ) {
			return $this->error( __( 'The page settings could not be saved.', 'smarto-smart-mcp' ) );
		}

		clean_post_cache( $post->ID );
		Elementor_Tree::clear_cache();

		return $this->success(
			array(
				'page_id'     => $post->ID,
				'repaired'    => true,
				'was'         => $before['status'],
				'kept_keys'   => array_keys( $settings ),
				'backup_meta' => self::BACKUP_META,
				'diagnose'    => $this->diagnose( $post ),
				'message'     => __( 'Page settings repaired. The layout was not changed, and the previous value is saved as a backup.', 'smarto-smart-mcp' ),
			)
		);
	}
}
