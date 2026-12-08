<?php

namespace WP_CLI\Cron\Tests;

use Cron_Event_Command;
use ReflectionMethod;
use stdClass;
use WP_CLI\Tests\TestCase;
use WP_Error;

require_once __DIR__ . '/class-wp-error-stub.php';
require_once __DIR__ . '/cron-event-wp-stubs.php';

class CronEventCommandTest extends TestCase {

	protected function set_up() {
		parent::set_up();
		$GLOBALS['wpcli_cron_test_schedules']         = array(
			'hourly' => array(
				'interval' => 3600,
				'display'  => 'Once Hourly',
			),
			'daily'  => array(
				'interval' => 86400,
				'display'  => 'Once Daily',
			),
		);
		$GLOBALS['wpcli_cron_test_schedules_calls']   = 0;
		$GLOBALS['wpcli_cron_test_last_gmt_input']    = null;
		$GLOBALS['wpcli_cron_test_crons']             = array();
		$GLOBALS['wpcli_cron_test_unschedule_result'] = true;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Setting up isolated hook table for unit tests.
		$GLOBALS['wp_filter'] = array();
	}

	protected function tear_down() {
		unset(
			$GLOBALS['wpcli_cron_test_schedules'],
			$GLOBALS['wpcli_cron_test_schedules_calls'],
			$GLOBALS['wpcli_cron_test_last_gmt_input'],
			$GLOBALS['wpcli_cron_test_crons'],
			$GLOBALS['wpcli_cron_test_unschedule_result'],
			$GLOBALS['wp_filter']
		);
		parent::tear_down();
	}

	private function invoke_static( string $method_name, array $args = array() ) {
		$method = new ReflectionMethod( Cron_Event_Command::class, $method_name );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		return $method->invokeArgs( null, $args );
	}

	public function test_parse_match_args_supports_json_arrays_objects_and_scalars(): void {
		$this->assertSame( array( 'banana' ), $this->invoke_static( 'parse_match_args', array( '["banana"]' ) ) );
		$this->assertSame( array( 123, '456' ), $this->invoke_static( 'parse_match_args', array( '[123,"456"]' ) ) );
		$this->assertSame( array(), $this->invoke_static( 'parse_match_args', array( '[]' ) ) );

		// Associative arrays encoded as JSON objects.
		$this->assertSame(
			array(
				'foo' => 'banana',
				'bar' => 'apple',
			),
			$this->invoke_static( 'parse_match_args', array( '{"foo":"banana","bar":"apple"}' ) )
		);
		$this->assertSame( array(), $this->invoke_static( 'parse_match_args', array( '{}' ) ) );
		$this->assertSame( array( 'a' => 1 ), $this->invoke_static( 'parse_match_args', array( '  {"a":1}' ) ) );

		// Quoted and unquoted scalars.
		$this->assertSame( array( 'banana' ), $this->invoke_static( 'parse_match_args', array( '"banana"' ) ) );
		$this->assertSame( array( 'banana' ), $this->invoke_static( 'parse_match_args', array( 'banana' ) ) );
		$this->assertSame( array( '123' ), $this->invoke_static( 'parse_match_args', array( '123' ) ) );

		// Invalid JSON falls back to literal single-element array.
		$this->assertSame( array( '{not-json' ), $this->invoke_static( 'parse_match_args', array( '{not-json' ) ) );
		$this->assertSame( array( '[not-json' ), $this->invoke_static( 'parse_match_args', array( '[not-json' ) ) );
	}

	public function test_filter_events_filters_default_and_optional_fields(): void {
		$event1 = (object) array(
			'hook'              => 'hook_hourly',
			'time'              => 1700000000,
			'sig'               => 'sig_a',
			'args'              => array( 'banana' ),
			'schedule'          => 'hourly',
			'interval'          => 3600,
			'recurrence'        => '1 hour',
			'next_run'          => '2023-11-14 22:13:20',
			'next_run_gmt'      => '2023-11-14 22:13:20',
			'next_run_relative' => 'now',
			'actions'           => 'my_callback',
		);
		$event2 = (object) array(
			'hook'              => 'hook_single',
			'time'              => 1700003600,
			'sig'               => 'sig_b',
			'args'              => array(),
			'schedule'          => false,
			'interval'          => null,
			'recurrence'        => 'Non-repeating',
			'next_run'          => '2023-11-14 23:13:20',
			'next_run_gmt'      => '2023-11-14 23:13:20',
			'next_run_relative' => '1 hour',
			'actions'           => 'None',
		);

		$all_fields = array(
			'hook',
			'next_run_gmt',
			'next_run_relative',
			'recurrence',
			'time',
			'sig',
			'args',
			'schedule',
			'interval',
			'next_run',
			'actions',
		);

		$events = array( $event1, $event2 );

		// Filter by optional string field: schedule.
		$by_schedule = array_values( $this->invoke_static( 'filter_events', array( $events, array( 'schedule' => 'hourly' ), $all_fields ) ) );
		$this->assertCount( 1, $by_schedule );
		$this->assertSame( 'hook_hourly', $by_schedule[0]->hook );

		// Filter by optional integer field passed as CLI string: interval and time.
		$by_interval = array_values( $this->invoke_static( 'filter_events', array( $events, array( 'interval' => '3600' ), $all_fields ) ) );
		$this->assertCount( 1, $by_interval );
		$this->assertSame( 'hook_hourly', $by_interval[0]->hook );

		$by_time = array_values( $this->invoke_static( 'filter_events', array( $events, array( 'time' => '1700003600' ), $all_fields ) ) );
		$this->assertCount( 1, $by_time );
		$this->assertSame( 'hook_single', $by_time[0]->hook );

		// Filtering for interval=0 must not match null interval on non-repeating event.
		$by_zero_interval = $this->invoke_static( 'filter_events', array( $events, array( 'interval' => '0' ), $all_fields ) );
		$this->assertCount( 0, $by_zero_interval );

		// Filter by actions field.
		$by_actions = array_values( $this->invoke_static( 'filter_events', array( $events, array( 'actions' => 'my_callback' ), $all_fields ) ) );
		$this->assertCount( 1, $by_actions );
		$this->assertSame( 'hook_hourly', $by_actions[0]->hook );

		// Filter by JSON-encoded args field.
		$by_args = array_values( $this->invoke_static( 'filter_events', array( $events, array( 'args' => '["banana"]' ), $all_fields ) ) );
		$this->assertCount( 1, $by_args );
		$this->assertSame( 'hook_hourly', $by_args[0]->hook );
	}

	public function test_validate_selection_args_rejects_invalid_combinations(): void {
		$missing = $this->invoke_static( 'validate_selection_args', array( array(), array() ) );
		$this->assertInstanceOf( WP_Error::class, $missing );
		$this->assertSame( 'Please specify one or more cron events, or use --due-now/--all.', $missing->get_error_message() );

		$args_and_all = $this->invoke_static( 'validate_selection_args', array( array( 'my_hook' ), array( 'all' => true ) ) );
		$this->assertInstanceOf( WP_Error::class, $args_and_all );
		$this->assertSame( 'Please either specify cron events, or use --all.', $args_and_all->get_error_message() );

		$due_and_all = $this->invoke_static(
			'validate_selection_args',
			array(
				array(),
				array(
					'due-now' => true,
					'all'     => true,
				),
			)
		);
		$this->assertInstanceOf( WP_Error::class, $due_and_all );
		$this->assertSame( 'Please use either --due-now or --all.', $due_and_all->get_error_message() );

		$this->assertTrue( $this->invoke_static( 'validate_selection_args', array( array( 'my_hook' ), array( 'due-now' => true ) ) ) );
		$this->assertTrue( $this->invoke_static( 'validate_selection_args', array( array(), array( 'due-now' => true ) ) ) );
		$this->assertTrue( $this->invoke_static( 'validate_selection_args', array( array(), array( 'all' => true ) ) ) );
	}

	public function test_format_event_uses_gmdate_regardless_of_default_timezone(): void {
		$original_tz = date_default_timezone_get();

		try {
			// phpcs:ignore WordPress.DateTime.RestrictedFunctions.timezone_change_date_default_timezone_set -- Verifies gmdate() behavior when a plugin changes PHP timezone.
			date_default_timezone_set( 'America/New_York' );

			// Corresponds to 2023-11-14 22:13:20 GMT.
			$timestamp = 1700000000;
			$event     = (object) array(
				'hook'     => 'tz_test_hook',
				'time'     => $timestamp,
				'sig'      => 'sig1',
				'args'     => array(),
				'schedule' => 'hourly',
				'interval' => 3600,
			);

			$formatted = $this->invoke_static( 'format_event', array( $event ) );

			$this->assertSame( '2023-11-14 22:13:20', $formatted->next_run_gmt );
			$this->assertSame( '2023-11-14 22:13:20', $GLOBALS['wpcli_cron_test_last_gmt_input'] );
			$this->assertSame( '1 hour', $formatted->recurrence );
		} finally {
			// phpcs:ignore WordPress.DateTime.RestrictedFunctions.timezone_change_date_default_timezone_set -- Restoring original timezone after test.
			date_default_timezone_set( $original_tz );
		}
	}

	public function test_format_event_handles_false_schedule_and_missing_interval(): void {
		$schedules = array(
			0        => array(
				'interval' => 60,
				'display'  => 'Zero Key',
			),
			'hourly' => array(
				'interval' => 3600,
				'display'  => 'Once Hourly',
			),
		);

		$single_event = (object) array(
			'hook'     => 'single_hook',
			'time'     => time() + 60,
			'sig'      => 'sig1',
			'args'     => array(),
			'schedule' => false,
			'interval' => null,
		);
		$formatted    = $this->invoke_static( 'format_event', array( $single_event, $schedules ) );
		$this->assertSame( 'Non-repeating', $formatted->recurrence );

		$missing_interval = (object) array(
			'hook'     => 'hourly_hook',
			'time'     => time() + 60,
			'sig'      => 'sig2',
			'args'     => array(),
			'schedule' => 'hourly',
			'interval' => null,
		);
		$formatted2       = $this->invoke_static( 'format_event', array( $missing_interval, $schedules ) );
		$this->assertSame( '1 hour', $formatted2->recurrence );
	}

	public function test_get_cron_events_fetches_schedules_once_and_skips_malformed_entries(): void {
		$future = time() + 3600;

		$GLOBALS['wpcli_cron_test_crons'] = array(
			$future      => array(
				'hook_one'  => array(
					'sig1' => array(
						'schedule' => 'hourly',
						'args'     => array(),
						'interval' => 3600,
					),
					'sig2' => 'not_an_array',
				),
				'hook_two'  => array(
					'sig3' => array(
						'schedule' => 'daily',
						'args'     => array( 'a' ),
						'interval' => 86400,
					),
				),
				'bad_hooks' => 'not_an_array',
			),
			$future + 60 => 'not_an_array',
		);

		$events = $this->invoke_static( 'get_cron_events', array( false ) );

		$this->assertIsArray( $events );
		$this->assertCount( 2, $events );
		$this->assertSame( 1, $GLOBALS['wpcli_cron_test_schedules_calls'] );
	}

	public function test_get_selected_cron_events_due_now_allows_valid_future_hook(): void {
		$future = time() + 3600;

		$GLOBALS['wpcli_cron_test_crons'] = array(
			$future => array(
				'future_hook' => array(
					'sig1' => array(
						'schedule' => 'hourly',
						'args'     => array(),
						'interval' => 3600,
					),
				),
			),
		);

		// Valid scheduled hook that is not currently due should return empty array, not WP_Error.
		$selected = $this->invoke_static(
			'get_selected_cron_events',
			array(
				array( 'future_hook' ),
				array( 'due-now' => true ),
			)
		);
		$this->assertSame( array(), $selected );

		// Truly nonexistent hook must still return WP_Error.
		$invalid = $this->invoke_static(
			'get_selected_cron_events',
			array(
				array( 'nonexistent_hook' ),
				array( 'due-now' => true ),
			)
		);
		$this->assertInstanceOf( WP_Error::class, $invalid );
		$this->assertSame( "Invalid cron event 'nonexistent_hook'", $invalid->get_error_message() );
	}

	public function test_get_selected_cron_events_allow_missing_hooks_for_network_mode(): void {
		$past = time() - 60;

		$GLOBALS['wpcli_cron_test_crons'] = array(
			$past => array(
				'site_specific_hook' => array(
					'sig1' => array(
						'schedule' => false,
						'args'     => array(),
					),
				),
			),
		);

		$selected = $this->invoke_static(
			'get_selected_cron_events',
			array(
				array( 'site_specific_hook', 'other_site_hook' ),
				array( 'due-now' => true ),
				true,
			)
		);

		$this->assertIsArray( $selected );
		$this->assertCount( 1, $selected );
		$this->assertSame( 'site_specific_hook', $selected[0]->hook );
	}

	public function test_delete_event_returns_false_when_unschedule_fails(): void {
		$time = time() + 600;

		$GLOBALS['wpcli_cron_test_crons'] = array(
			$time => array(
				'my_hook' => array(
					'sig1' => array(
						'schedule' => false,
						'args'     => array(),
					),
				),
			),
		);

		$event = (object) array(
			'hook' => 'my_hook',
			'time' => $time,
			'sig'  => 'sig1',
			'args' => array(),
		);

		$GLOBALS['wpcli_cron_test_unschedule_result'] = false;
		$this->assertFalse( $this->invoke_static( 'delete_event', array( $event ) ) );

		$GLOBALS['wpcli_cron_test_unschedule_result'] = true;
		$this->assertTrue( $this->invoke_static( 'delete_event', array( $event ) ) );

		// WP < 5.1 returns null on success.
		$GLOBALS['wpcli_cron_test_unschedule_result'] = null;
		$this->assertTrue( $this->invoke_static( 'delete_event', array( $event ) ) );
	}

	public function test_get_hook_actions_reflects_updates_and_handles_malformed_callbacks(): void {
		$this->assertSame( 'None', $this->invoke_static( 'get_hook_actions', array( 'dynamic_hook' ) ) );

		// Adding a callback after the first query must not return a stale cached 'None'.
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Testing get_hook_actions() against simulated $wp_filter entries.
		$GLOBALS['wp_filter']['dynamic_hook'] = array(
			20 => array(
				array( 'function' => 'second_cb' ),
			),
			10 => array(
				array( 'function' => 'first_cb' ),
				array( 'function' => array( 'MyClass', 'static_method' ) ),
				array( 'function' => array( new stdClass(), 'instance_method' ) ),
				array(
					'function' => static function () {
					},
				),
				array(
					'function' => array(
						'a' => 'bad',
						'b' => 'assoc',
					),
				),
			),
		);

		$this->assertSame(
			'first_cb, MyClass::static_method, stdClass::instance_method, Closure, Unknown, second_cb',
			$this->invoke_static( 'get_hook_actions', array( 'dynamic_hook' ) )
		);

		// Malformed non-array filter entry should not throw.
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Testing get_hook_actions() resilience to malformed $wp_filter entries.
		$GLOBALS['wp_filter']['corrupt_hook'] = 'invalid';
		$this->assertSame( 'None', $this->invoke_static( 'get_hook_actions', array( 'corrupt_hook' ) ) );
	}
}
