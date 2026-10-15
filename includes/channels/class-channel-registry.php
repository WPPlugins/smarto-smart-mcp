<?php
/**
 * Channel registry.
 *
 * Central registry of all messaging channels. Third-party plugins can
 * register new channels via the `smartmcp_channels_register` hook.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Channels;

/**
 * Singleton registry of channel implementations.
 */
class Channel_Registry {

	/**
	 * Registered channels keyed by id.
	 *
	 * @var array<string, Channel_Interface>
	 */
	private array $channels = array();

	/**
	 * Singleton instance.
	 *
	 * @var Channel_Registry|null
	 */
	private static ?Channel_Registry $instance = null;

	/**
	 * Get the singleton instance.
	 */
	public static function get_instance(): Channel_Registry {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register a channel.
	 *
	 * @param Channel_Interface $channel Channel instance.
	 */
	public function register( Channel_Interface $channel ): void {
		$this->channels[ $channel->get_id() ] = $channel;
	}

	/**
	 * Get a channel by id.
	 *
	 * @param string $id Channel id.
	 * @return Channel_Interface|null
	 */
	public function get( string $id ): ?Channel_Interface {
		return $this->channels[ $id ] ?? null;
	}

	/**
	 * All registered channels.
	 *
	 * @return array<string, Channel_Interface>
	 */
	public function all(): array {
		return $this->channels;
	}

	/**
	 * All enabled channels.
	 *
	 * @return array<string, Channel_Interface>
	 */
	public function enabled(): array {
		return array_filter(
			$this->channels,
			fn( Channel_Interface $channel ): bool => $channel->is_enabled()
		);
	}
}