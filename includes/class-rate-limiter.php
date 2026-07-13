<?php
/**
 * Request rate limiter for the ZehnMCP MCP endpoint.
 *
 * Tracks per-user request counts using WordPress transients with a
 * sliding 60-second window. Each authenticated user gets their own
 * counter keyed by user ID and the current minute bucket, which
 * expires automatically after 61 seconds.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-user rate limiter for MCP endpoint requests.
 *
 * @since 1.0.0
 */
class ZehnMCP_Rate_Limiter {

	/**
	 * Transient key prefix for rate limit counters.
	 *
	 * @var string
	 */
	const KEY_PREFIX = 'zehnmcp_rl_';

	/**
	 * Length of the rate limit window in seconds.
	 *
	 * @var int
	 */
	const WINDOW = 60;

	/**
	 * Checks whether rate limiting is enabled in settings.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		static $enabled = null;
		if ( null === $enabled ) {
			$enabled = (bool) get_option( ZehnMCP_Admin::OPTION_RATE_LIMITING_ENABLED, false );
		}
		return $enabled;
	}

	/**
	 * Returns the configured requests-per-minute limit.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public function get_limit(): int {
		static $limit = null;
		if ( null === $limit ) {
			$limit = max( 1, (int) get_option( ZehnMCP_Admin::OPTION_RATE_LIMIT, 100 ) );
		}
		return $limit;
	}

	/**
	 * Returns the configured API timeout in seconds.
	 * Cached in a static variable to avoid repeated get_option() calls.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public static function get_timeout(): int {
		static $timeout = null;
		if ( null === $timeout ) {
			$timeout = max( 5, (int) get_option( ZehnMCP_Admin::OPTION_API_TIMEOUT, 30 ) );
		}
		return $timeout;
	}

	/**
	 * Increments the request counter for the current user and minute bucket.
	 *
	 * Returns true when the request is within the allowed limit, false when
	 * the limit has been exceeded. Uses WordPress object cache for an atomic
	 * increment when a persistent cache (Redis, Memcached) is active; falls
	 * back to transients on plain MySQL installs.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if the request is allowed, false if rate-limited.
	 */
	public function check(): bool {
		$user_id = get_current_user_id();

		// Unauthenticated requests are already blocked by the permission callbacks.
		if ( ! $user_id ) {
			return true;
		}

		$limit  = $this->get_limit();
		$key    = $this->build_key( $user_id );
		$count  = $this->increment( $key );

		return $count <= $limit;
	}

	/**
	 * Returns the number of requests the current user has made this minute.
	 *
	 * Useful for returning rate-limit headers in responses.
	 *
	 * @since 1.0.0
	 *
	 * @return int Current request count for the active minute window.
	 */
	public function current_count(): int {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return 0;
		}
		$key   = $this->build_key( $user_id );
		$count = wp_cache_get( $key, 'zehnmcp_rl' );
		if ( false === $count ) {
			$count = (int) get_transient( $key );
		}
		return (int) $count;
	}

	/**
	 * Builds the transient/cache key for a given user and the current minute.
	 *
	 * Key format: zehnmcp_rl_{user_id}_{minute_bucket}
	 * The minute bucket changes every 60 seconds so the window is self-expiring.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string
	 */
	private function build_key( int $user_id ): string {
		$bucket = (int) floor( time() / self::WINDOW );
		return self::KEY_PREFIX . $user_id . '_' . $bucket;
	}

	/**
	 * Atomically increments the request counter and returns the new value.
	 *
	 * Tries wp_cache_incr first (atomic on Redis/Memcached), then falls back
	 * to a transient-based get→increment→set for plain MySQL installs.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Cache/transient key.
	 * @return int New counter value after increment.
	 */
	private function increment( string $key ): int {
		if ( wp_using_ext_object_cache() ) {
			// Persistent object cache active (Redis, Memcached, Object Cache Pro).
			// wp_cache_incr is atomic: returns false when key doesn't exist.
			$new = wp_cache_incr( $key, 1, 'zehnmcp_rl' );
			if ( false === $new ) {
				// Key expired or first request in this window — initialize to 1.
				wp_cache_set( $key, 1, 'zehnmcp_rl', self::WINDOW + 1 );
				$new = 1;
			}
			return (int) $new;
		}

		// Fallback: transient-based counter for plain MySQL installs.
		// Two DB operations per request on non-Redis sites — acceptable trade-off
		// for correctness without a persistent object cache.
		$current = (int) get_transient( $key );
		$new     = $current + 1;
		set_transient( $key, $new, self::WINDOW + 1 );
		return $new;
	}
}
