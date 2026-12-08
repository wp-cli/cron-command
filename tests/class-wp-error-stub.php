<?php
/**
 * Minimal WP_Error stub for unit-testing Cron_Event_Command without WordPress.
 *
 * @package WP_CLI\Cron\Tests
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Test stub for native WordPress WP_Error class.

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal stub for WordPress WP_Error.
	 */
	class WP_Error {
		/**
		 * @var string
		 */
		private $code;

		/**
		 * @var string
		 */
		private $message;

		/**
		 * @param string $code    Error code.
		 * @param string $message Error message.
		 */
		public function __construct( $code = '', $message = '' ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
		}

		/**
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * @return string
		 */
		public function get_error_message() {
			return $this->message;
		}
	}
}
