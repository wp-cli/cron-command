<?php
/**
 * Minimal WordPress function stubs for unit-testing Cron_Command without WordPress.
 *
 * @package WP_CLI\Cron\Tests
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test stubs for native WordPress functions.

if ( ! function_exists( 'site_url' ) ) {
	/**
	 * Stub for WordPress site_url().
	 *
	 * @param string $path Optional path relative to the site URL.
	 * @return string
	 */
	function site_url( $path = '' ) {
		return 'https://example.com/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * Stub for WordPress apply_filters() that invokes callbacks registered in $GLOBALS['wpcli_cron_test_filters'].
	 *
	 * @param string $hook_name The name of the filter hook.
	 * @param mixed  $value     The value to filter.
	 * @param mixed  ...$args   Additional parameters to pass to the callback functions.
	 * @return mixed
	 */
	function apply_filters( $hook_name, $value, ...$args ) {
		if ( ! isset( $GLOBALS['wpcli_cron_test_filters'][ $hook_name ] ) ) {
			return $value;
		}

		foreach ( $GLOBALS['wpcli_cron_test_filters'][ $hook_name ] as $callback ) {
			$value = $callback( $value, ...$args );
		}

		return $value;
	}
}

if ( ! function_exists( 'wp_remote_post' ) ) {
	/**
	 * Stub for WordPress wp_remote_post() that records the request in $GLOBALS['wpcli_cron_test_last_post'].
	 *
	 * @param string $url  URL to retrieve.
	 * @param array  $args Request arguments.
	 * @return array
	 */
	function wp_remote_post( $url, $args = array() ) {
		$GLOBALS['wpcli_cron_test_last_post'] = array(
			'url'  => $url,
			'args' => $args,
		);

		return array(
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
		);
	}
}
