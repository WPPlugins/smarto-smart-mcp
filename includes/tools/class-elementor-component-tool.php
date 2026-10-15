<?php
/**
 * Elementor reusable component operations.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Elementor_Discovery;
use WP_User;

/**
 * Manage Elementor 4 reusable components: list, create, rename, archive, publish.
 */
class Elementor_Component_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_posts';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'elementor_component';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manage Elementor reusable components: list, create, rename, archive, publish.', 'smarto-smart-mcp' );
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
				'action'      => array(
					'type'        => 'string',
					'enum'        => array( 'list_components', 'create_component', 'rename_component', 'archive_component', 'publish_component' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'component_id' => array(
					'type'        => 'integer',
					'description' => __( 'Component post ID (rename/archive/publish).', 'smarto-smart-mcp' ),
				),
				'title'      => array(
					'type'        => 'string',
					'description' => __( 'Component title (create/rename).', 'smarto-smart-mcp' ),
				),
				'elements'   => array(
					'type'        => 'array',
					'description' => __( 'Elementor element tree for the component (create).', 'smarto-smart-mcp' ),
				),
				'status'     => array(
					'type'        => 'string',
					'enum'        => array( 'draft', 'publish' ),
					'description' => __( 'Component status (create).', 'smarto-smart-mcp' ),
				),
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
		if ( ! did_action( 'elementor/loaded' ) ) {
			return $this->error( __( 'Elementor is not active on this site.', 'smarto-smart-mcp' ) );
		}

		$action = $arguments['action'] ?? '';

		return match ( $action ) {
			'list_components'   => $this->list_components(),
			'create_component'  => $this->create_component( $arguments ),
			'rename_component'  => $this->rename_component( $arguments ),
			'archive_component' => $this->archive_component( $arguments ),
			'publish_component' => $this->publish_component( $arguments ),
			default             => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * Resolve the components repository or null.
	 *
	 * @return \Elementor\Modules\Components\Components_Repository|null
	 */
	private function repository() {
		if ( ! class_exists( '\Elementor\Modules\Components\Components_Repository' ) ) {
			return null;
		}

		return \Elementor\Modules\Components\Components_Repository::make();
	}

	/**
	 * List components.
	 *
	 * @return array<string, mixed>
	 */
	private function list_components(): array {
		$components = Elementor_Discovery::components();

		return $this->success( array(
			'components' => $components,
			'count'      => count( $components ),
		) );
	}

	/**
	 * Create a component.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_component( array $args ): array {
		$title    = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '';
		$elements = isset( $args['elements'] ) && is_array( $args['elements'] ) ? $args['elements'] : array();
		$status   = isset( $args['status'] ) && 'publish' === $args['status'] ? 'publish' : 'draft';

		if ( '' === $title ) {
			return $this->error( __( 'title is required.', 'smarto-smart-mcp' ) );
		}

		$repository = $this->repository();
		if ( ! $repository ) {
			return $this->error( __( 'Components are not available in this Elementor version.', 'smarto-smart-mcp' ) );
		}

		$uid = 'component_' . substr( md5( uniqid( '', true ) ), 0, 10 );

		try {
			$component_id = $repository->create( $title, $elements, $status, $uid );
		} catch ( \Throwable $e ) {
			return $this->error( __( 'Failed to create component.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'created'      => true,
			'component_id' => $component_id,
			'uid'          => $uid,
			'title'        => $title,
		) );
	}

	/**
	 * Rename a component.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function rename_component( array $args ): array {
		$component_id = (int) ( $args['component_id'] ?? 0 );
		$title        = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '';

		if ( ! $component_id || '' === $title ) {
			return $this->error( __( 'component_id and title are required.', 'smarto-smart-mcp' ) );
		}

		$repository = $this->repository();
		if ( ! $repository ) {
			return $this->error( __( 'Components are not available in this Elementor version.', 'smarto-smart-mcp' ) );
		}

		try {
			$updated = $repository->update_title( $component_id, $title, 'draft' );
		} catch ( \Throwable $e ) {
			$updated = false;
		}

		if ( ! $updated ) {
			return $this->error( __( 'Failed to rename component.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'updated'      => true,
			'component_id' => $component_id,
			'title'        => $title,
		) );
	}

	/**
	 * Archive a component.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function archive_component( array $args ): array {
		$component_id = (int) ( $args['component_id'] ?? 0 );

		if ( ! $component_id ) {
			return $this->error( __( 'component_id is required.', 'smarto-smart-mcp' ) );
		}

		$repository = $this->repository();
		if ( ! $repository ) {
			return $this->error( __( 'Components are not available in this Elementor version.', 'smarto-smart-mcp' ) );
		}

		try {
			$result = $repository->archive( array( $component_id ), 'draft' );
		} catch ( \Throwable $e ) {
			$result = array( 'successIds' => array(), 'failedIds' => array( $component_id ) );
		}

		if ( ! empty( $result['failedIds'] ) ) {
			return $this->error( __( 'Failed to archive component.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'archived'     => true,
			'component_id' => $component_id,
		) );
	}

	/**
	 * Publish a component.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function publish_component( array $args ): array {
		$component_id = (int) ( $args['component_id'] ?? 0 );

		if ( ! $component_id ) {
			return $this->error( __( 'component_id is required.', 'smarto-smart-mcp' ) );
		}

		$repository = $this->repository();
		if ( ! $repository ) {
			return $this->error( __( 'Components are not available in this Elementor version.', 'smarto-smart-mcp' ) );
		}

		$component = $repository->get( $component_id, false );

		if ( ! $component ) {
			return $this->error( __( 'Component not found.', 'smarto-smart-mcp' ) );
		}

		try {
			$published = $repository->publish_component( $component );
		} catch ( \Throwable $e ) {
			$published = false;
		}

		if ( ! $published ) {
			return $this->error( __( 'Failed to publish component.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'published'    => true,
			'component_id' => $component_id,
		) );
	}
}
