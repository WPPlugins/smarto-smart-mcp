<?php
/**
 * Elementor widget settings normalizer.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

/**
 * Converts legacy Elementor widget settings into the modern Elementor 4.x
 * control schema before a widget is written to `_elementor_data`.
 *
 * Pure value transformation — no WordPress or Elementor calls — so it can be
 * unit-tested in isolation.
 */
class Elementor_Widget_Normalizer {

	/**
	 * Font Awesome prefix → Elementor icon library mapping.
	 */
	private const ICON_LIBRARIES = array(
		'fas' => 'fa-solid',
		'far' => 'fa-regular',
		'fab' => 'fa-brands',
		'fal' => 'fa-light',
		'fad' => 'fa-duotone',
	);

	/**
	 * Normalize settings for a specific widget type.
	 *
	 * @param string               $widget_type Elementor widget type.
	 * @param array<string, mixed> $settings    Incoming settings.
	 * @return array<string, mixed>
	 */
	public static function normalize( string $widget_type, array $settings ): array {
		switch ( $widget_type ) {
			case 'icon':
			case 'icon-box':
				self::normalize_selected_icon( $settings );
				break;

			case 'icon-list':
				$settings = self::normalize_icon_list( $settings );
				break;

			case 'button':
				$settings = self::normalize_button( $settings );
				break;

			case 'counter':
				$settings = self::normalize_counter( $settings );
				break;
		}

		return $settings;
	}

	/**
	 * Map a Font Awesome class prefix to its Elementor icon library.
	 *
	 * @param string $icon Full icon class, e.g. "fab fa-wordpress".
	 * @return string
	 */
	public static function icon_library_from_class( string $icon ): string {
		$prefix = strtolower( (string) strtok( trim( $icon ), ' ' ) );

		return self::ICON_LIBRARIES[ $prefix ] ?? 'fa-solid';
	}

	/**
	 * Build a modern `selected_icon` object from a legacy icon class.
	 *
	 * @param string $icon Full icon class, e.g. "fas fa-clock".
	 * @return array{value: string, library: string}
	 */
	public static function build_selected_icon( string $icon ): array {
		return array(
			'value'   => $icon,
			'library' => self::icon_library_from_class( $icon ),
		);
	}

	/**
	 * Whether a `selected_icon` value is present and usable.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return bool
	 */
	private static function has_valid_selected_icon( array $settings ): bool {
		return isset( $settings['selected_icon'] )
			&& is_array( $settings['selected_icon'] )
			&& isset( $settings['selected_icon']['value'] )
			&& is_string( $settings['selected_icon']['value'] )
			&& '' !== $settings['selected_icon']['value'];
	}

	/**
	 * Convert a legacy `icon` string into `selected_icon` when needed.
	 *
	 * @param array<string, mixed> $settings Settings (modified in place).
	 */
	private static function normalize_selected_icon( array &$settings ): void {
		if ( self::has_valid_selected_icon( $settings ) ) {
			return;
		}

		if ( ! empty( $settings['icon'] ) && is_string( $settings['icon'] ) ) {
			$settings['selected_icon'] = self::build_selected_icon( $settings['icon'] );

			// Elementor renders the modern icon only when the legacy key is
			// absent, so drop it after migrating.
			unset( $settings['icon'] );
		}
	}

	/**
	 * Normalize an icon-list widget's repeater items.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function normalize_icon_list( array $settings ): array {
		if ( isset( $settings['icon_list'] ) && is_array( $settings['icon_list'] ) ) {
			foreach ( $settings['icon_list'] as &$item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				if ( ! isset( $item['text'] ) ) {
					$item['text'] = '';
				}

				if ( self::has_valid_selected_icon( $item ) ) {
					continue;
				}

				$icon = ! empty( $item['icon'] ) && is_string( $item['icon'] )
					? $item['icon']
					: 'fas fa-check';

				$item['selected_icon'] = self::build_selected_icon( $icon );
				unset( $item['icon'] );
			}
			unset( $item );
		}

		// Modern icon-list has no widget-level default icon control.
		unset( $settings['icon_list_icon'] );

		return $settings;
	}

	/**
	 * Normalize a button widget's background color controls.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function normalize_button( array $settings ): array {
		if ( ! empty( $settings['button_background_color'] ) ) {
			if ( empty( $settings['background_background'] ) && empty( $settings['background_color'] ) ) {
				$settings['background_background'] = 'classic';
				$settings['background_color']       = $settings['button_background_color'];
			}

			unset( $settings['button_background_color'] );
		}

		self::normalize_selected_icon( $settings );

		return $settings;
	}

	/**
	 * Normalize a counter widget's number controls.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function normalize_counter( array $settings ): array {
		if ( array_key_exists( 'counter', $settings ) && ! array_key_exists( 'ending_number', $settings ) ) {
			$settings['ending_number'] = $settings['counter'];
			unset( $settings['counter'] );
		}

		if ( ! array_key_exists( 'starting_number', $settings ) ) {
			$settings['starting_number'] = 0;
		}

		return $settings;
	}
}
