<?php

namespace WP_CLI\Cron\Tests;

use Cron_Command;
use ReflectionMethod;
use WP_CLI\Tests\TestCase;

require_once __DIR__ . '/cron-command-wp-stubs.php';

class CronCommandTest extends TestCase {

	protected function set_up() {
		parent::set_up();
		$GLOBALS['wpcli_cron_test_filters']   = array();
		$GLOBALS['wpcli_cron_test_last_post'] = null;
	}

	protected function tear_down() {
		unset( $GLOBALS['wpcli_cron_test_filters'], $GLOBALS['wpcli_cron_test_last_post'] );
		parent::tear_down();
	}

	public function test_get_cron_spawn_passes_doing_wp_cron_to_cron_request_filter(): void {
		$captured_request = null;
		$captured_key     = null;

		$GLOBALS['wpcli_cron_test_filters']['cron_request'] = array(
			static function ( $cron_request_array, $doing_wp_cron ) use ( &$captured_request, &$captured_key ) {
				$captured_request = $cron_request_array;
				$captured_key     = $doing_wp_cron;
				return $cron_request_array;
			},
		);

		$method = new ReflectionMethod( Cron_Command::class, 'get_cron_spawn' );
		$method->setAccessible( true );
		$method->invoke( null );

		$this->assertIsArray( $captured_request );
		$this->assertIsString( $captured_key );
		$this->assertNotSame( '', $captured_key );
		$this->assertSame( $captured_request['key'], $captured_key );
		$this->assertStringContainsString( 'wp-cron.php?doing_wp_cron=' . $captured_key, $captured_request['url'] );
	}

	public function test_get_cron_spawn_enforces_blocking_and_uses_filtered_request(): void {
		$GLOBALS['wpcli_cron_test_filters']['cron_request'] = array(
			static function ( $cron_request_array, $doing_wp_cron ) {
				$cron_request_array['url']              = 'http://127.0.0.1:8080/wp-cron.php?doing_wp_cron=' . $doing_wp_cron;
				$cron_request_array['args']['blocking'] = false;
				$cron_request_array['args']['timeout']  = 10;
				return $cron_request_array;
			},
		);

		$method = new ReflectionMethod( Cron_Command::class, 'get_cron_spawn' );
		$method->setAccessible( true );
		$result = $method->invoke( null );

		$this->assertIsArray( $result );
		$this->assertIsArray( $GLOBALS['wpcli_cron_test_last_post'] );
		$this->assertStringStartsWith( 'http://127.0.0.1:8080/wp-cron.php?doing_wp_cron=', $GLOBALS['wpcli_cron_test_last_post']['url'] );
		$this->assertTrue( $GLOBALS['wpcli_cron_test_last_post']['args']['blocking'] );
		$this->assertSame( 10, $GLOBALS['wpcli_cron_test_last_post']['args']['timeout'] );
	}
}
