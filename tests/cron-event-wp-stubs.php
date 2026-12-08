<?php
/**
 * Minimal WordPress function stubs for unit-testing Cron_Event_Command without WordPress.
 *
 * @package WP_CLI\Cron\Tests
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,Generic.CodeAnalysis.UnusedFunctionParameter -- Test stubs for native WordPress functions.

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Stub for WordPress is_wp_error().
	 *
	 * @param mixed $thing Check if variable is a WP_Error.
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * Stub for WordPress absint().
	 *
	 * @param mixed $maybeint Data to convert to a non-negative integer.
	 * @return int
	 */
	function absint( $maybeint ) {
		return abs( (int) $maybeint );
	}
}

if ( ! function_exists( 'wp_list_pluck' ) ) {
	/**
	 * Stub for WordPress wp_list_pluck().
	 *
	 * @param array      $input_list List of objects or arrays.
	 * @param int|string $field      Field from the object to place instead of the entire object.
	 * @return array
	 */
	function wp_list_pluck( $input_list, $field ) {
		$result = array();
		foreach ( $input_list as $key => $value ) {
			if ( is_object( $value ) ) {
				$result[ $key ] = $value->$field;
			} else {
				$result[ $key ] = $value[ $field ];
			}
		}
		return $result;
	}
}

if ( ! function_exists( 'wp_get_schedules' ) ) {
	/**
	 * Stub for WordPress wp_get_schedules() backed by $GLOBALS['wpcli_cron_test_schedules'].
	 *
	 * @return array
	 */
	function wp_get_schedules() {
		if ( ! isset( $GLOBALS['wpcli_cron_test_schedules_calls'] ) ) {
			$GLOBALS['wpcli_cron_test_schedules_calls'] = 0;
		}
		++$GLOBALS['wpcli_cron_test_schedules_calls'];

		return isset( $GLOBALS['wpcli_cron_test_schedules'] )
			? $GLOBALS['wpcli_cron_test_schedules']
			: array(
				'hourly' => array(
					'interval' => 3600,
					'display'  => 'Once Hourly',
				),
				'daily'  => array(
					'interval' => 86400,
					'display'  => 'Once Daily',
				),
			);
	}
}

if ( ! function_exists( 'get_date_from_gmt' ) ) {
	/**
	 * Stub for WordPress get_date_from_gmt() that records the received GMT string.
	 *
	 * @param string $gmt_date The date to be formatted, in GMT.
	 * @param string $format   The format string for the returned date.
	 * @return string
	 */
	function get_date_from_gmt( $gmt_date, $format = 'Y-m-d H:i:s' ) {
		$GLOBALS['wpcli_cron_test_last_gmt_input'] = $gmt_date;
		return $gmt_date;
	}
}

if ( ! function_exists( '_get_cron_array' ) ) {
	/**
	 * Stub for WordPress _get_cron_array() backed by $GLOBALS['wpcli_cron_test_crons'].
	 *
	 * @return array|false
	 */
	function _get_cron_array() {
		return isset( $GLOBALS['wpcli_cron_test_crons'] ) ? $GLOBALS['wpcli_cron_test_crons'] : array();
	}
}

if ( ! function_exists( 'wp_get_ready_cron_jobs' ) ) {
	/**
	 * Stub for WordPress wp_get_ready_cron_jobs() matching WordPress core behavior.
	 *
	 * @return array
	 */
	function wp_get_ready_cron_jobs() {
		$crons = _get_cron_array();
		if ( ! is_array( $crons ) || empty( $crons ) ) {
			return array();
		}

		$gmt_time = microtime( true );
		$results  = array();
		foreach ( $crons as $time => $hooks ) {
			if ( is_numeric( $time ) && $time <= $gmt_time ) {
				$results[ $time ] = $hooks;
			}
		}

		return $results;
	}
}

if ( ! function_exists( 'wp_unschedule_event' ) ) {
	/**
	 * Stub for WordPress wp_unschedule_event() returning $GLOBALS['wpcli_cron_test_unschedule_result'].
	 *
	 * @param int    $timestamp Timestamp for when to next run the event.
	 * @param string $hook      Action hook of the event.
	 * @param array  $args      Arguments to pass to the hook's callback function.
	 * @return bool|null
	 */
	function wp_unschedule_event( $timestamp, $hook, $args = array() ) {
		return array_key_exists( 'wpcli_cron_test_unschedule_result', $GLOBALS )
			? $GLOBALS['wpcli_cron_test_unschedule_result']
			: true;
	}
}
