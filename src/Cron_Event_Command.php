<?php

use WP_CLI\Utils;

/**
 * Schedules, runs, and deletes WP-Cron events.
 *
 * ## EXAMPLES
 *
 *     # Schedule a new cron event
 *     $ wp cron event schedule cron_test
 *     Success: Scheduled event with hook 'cron_test' for 2016-05-31 10:19:16 GMT.
 *
 *     # Run all cron events due right now
 *     $ wp cron event run --due-now
 *     Executed the cron event 'cron_test_1' in 0.01s.
 *     Executed the cron event 'cron_test_2' in 0.006s.
 *     Success: Executed a total of 2 cron events.
 *
 *     # Delete all scheduled cron events for the given hook
 *     $ wp cron event delete cron_test
 *     Success: Deleted a total of 2 cron events.
 *
 *     # List scheduled cron events in JSON
 *     $ wp cron event list --fields=hook,next_run --format=json
 *     [{"hook":"wp_version_check","next_run":"2016-05-31 10:15:13"},{"hook":"wp_update_plugins","next_run":"2016-05-31 10:15:13"},{"hook":"wp_update_themes","next_run":"2016-05-31 10:15:14"}]
 *
 * @package wp-cli
 */
class Cron_Event_Command extends WP_CLI_Command {
	/**
	 * @var string[]
	 */
	private $fields = array(
		'hook',
		'next_run_gmt',
		'next_run_relative',
		'recurrence',
	);

	/**
	 * All available fields for cron events (default and optional).
	 *
	 * @var string[]
	 */
	private $all_fields = array(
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

	/**
	 * @var string
	 */
	private static $time_format = 'Y-m-d H:i:s';

	/**
	 * Lists scheduled cron events.
	 *
	 * ## OPTIONS
	 *
	 * [--fields=<fields>]
	 * : Limit the output to specific object fields.
	 *
	 * [--<field>=<value>]
	 * : Filter by one or more fields.
	 *
	 * [--field=<field>]
	 * : Prints the value of a single field for each event.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - ids
	 *   - json
	 *   - count
	 *   - yaml
	 * ---
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * These fields will be displayed by default for each cron event:
	 * * hook
	 * * next_run_gmt
	 * * next_run_relative
	 * * recurrence
	 *
	 * These fields are optionally available:
	 * * time
	 * * sig
	 * * args
	 * * schedule
	 * * interval
	 * * next_run
	 * * actions
	 *
	 * ## EXAMPLES
	 *
	 *     # List scheduled cron events
	 *     $ wp cron event list
	 *     +-------------------+---------------------+---------------------+------------+
	 *     | hook              | next_run_gmt        | next_run_relative   | recurrence |
	 *     +-------------------+---------------------+---------------------+------------+
	 *     | wp_version_check  | 2016-05-31 22:15:13 | 11 hours 57 minutes | 12 hours   |
	 *     | wp_update_plugins | 2016-05-31 22:15:13 | 11 hours 57 minutes | 12 hours   |
	 *     | wp_update_themes  | 2016-05-31 22:15:14 | 11 hours 57 minutes | 12 hours   |
	 *     +-------------------+---------------------+---------------------+------------+
	 *
	 *     # List scheduled cron events in JSON
	 *     $ wp cron event list --fields=hook,next_run --format=json
	 *     [{"hook":"wp_version_check","next_run":"2016-05-31 10:15:13"},{"hook":"wp_update_plugins","next_run":"2016-05-31 10:15:13"},{"hook":"wp_update_themes","next_run":"2016-05-31 10:15:14"}]
	 *
	 * @subcommand list
	 */
	public function list_( $args, $assoc_args ) {
		$formatter = $this->get_formatter( $assoc_args );

		$events = self::get_cron_events();

		if ( is_wp_error( $events ) ) {
			$events = array();
		}

		// Populate actions field only if requested for display or filtering.
		$requested_fields = $formatter->fields;
		$needs_actions    = ( ! empty( $requested_fields ) && in_array( 'actions', $requested_fields, true ) )
			|| 'actions' === $formatter->field
			|| isset( $assoc_args['actions'] );

		if ( $needs_actions ) {
			$actions_cache = array();
			foreach ( $events as $event ) {
				if ( ! isset( $actions_cache[ $event->hook ] ) ) {
					$actions_cache[ $event->hook ] = self::get_hook_actions( $event->hook );
				}
				$event->actions = $actions_cache[ $event->hook ];
			}
		}

		$events = self::filter_events( $events, $assoc_args, $this->all_fields );

		if ( 'ids' === $formatter->format ) {
			echo implode( ' ', wp_list_pluck( $events, 'hook' ) );
		} else {
			$formatter->display_items( $events );
		}
	}

	/**
	 * Schedules a new cron event.
	 *
	 * ## OPTIONS
	 *
	 * <hook>
	 * : The hook name.
	 *
	 * [<next-run>]
	 * : A positive Unix timestamp or an English textual datetime description compatible with `strtotime()`. Defaults to now.
	 *
	 * [<recurrence>]
	 * : How often the event should recur. See `wp cron schedule list` for available schedule names. Defaults to no recurrence.
	 *
	 * [--<field>=<value>]
	 * : Arguments to pass to the hook for the event. <field> should be a numeric key, not a string.
	 *
	 * ## EXAMPLES
	 *
	 *     # Schedule a new cron event
	 *     $ wp cron event schedule cron_test
	 *     Success: Scheduled event with hook 'cron_test' for 2016-05-31 10:19:16 GMT.
	 *
	 *     # Schedule new cron event with hourly recurrence
	 *     $ wp cron event schedule cron_test now hourly
	 *     Success: Scheduled event with hook 'cron_test' for 2016-05-31 10:20:32 GMT.
	 *
	 *     # Schedule new cron event and pass arguments
	 *     $ wp cron event schedule cron_test '+1 hour' --0=first-argument --1=second-argument
	 *     Success: Scheduled event with hook 'cron_test' for 2016-05-31 11:21:35 GMT.
	 *
	 * @param array{0: string, 1?: string, 2?: string} $args Positional arguments.
	 * @param array<int, string> $assoc_args Associative arguments.
	 */
	public function schedule( $args, $assoc_args ) {
		if ( count( $assoc_args ) && count( array_filter( array_keys( $assoc_args ), 'is_string' ) ) ) {
			WP_CLI::warning( 'Numeric keys should be used for the hook arguments.' );
		}

		$hook = $args[0];

		$next_run   = Utils\get_flag_value( $args, 1, 'now' );
		$recurrence = Utils\get_flag_value( $args, 2, false );

		if ( '' === $next_run ) {
			$timestamp = time();
		} elseif ( is_numeric( $next_run ) ) {
			$timestamp = (int) $next_run;
		} else {
			$timestamp = strtotime( $next_run );
		}

		if ( false === $timestamp || $timestamp <= 0 ) {
			WP_CLI::error( sprintf( "'%s' is not a valid datetime.", $next_run ) );
		}

		if ( ! empty( $recurrence ) ) {
			$schedules = wp_get_schedules();

			if ( ! isset( $schedules[ $recurrence ] ) ) {
				WP_CLI::error( sprintf( "'%s' is not a valid schedule name for recurrence.", $recurrence ) );
			}

			// WordPress expects a list bug we knowingly pass an associative array.
			// @phpstan-ignore argument.type
			$event = wp_schedule_event( $timestamp, $recurrence, $hook, $assoc_args );
		} else {
			// Ditto.
			// @phpstan-ignore argument.type
			$event = wp_schedule_single_event( $timestamp, $hook, $assoc_args );
		}

		if ( false !== $event ) {
			WP_CLI::success( sprintf( "Scheduled event with hook '%s' for %s GMT.", $hook, gmdate( self::$time_format, $timestamp ) ) );
		} else {
			WP_CLI::error( 'Event not scheduled.' );
		}
	}

	/**
	 * Runs the next scheduled cron event for the given hook.
	 *
	 * ## OPTIONS
	 *
	 * [<hook>...]
	 * : One or more hooks to run.
	 *
	 * [--due-now]
	 * : Run all hooks due right now. Respects the doing_cron transient to
	 * prevent overlapping runs, and stops early if another run takes over.
	 *
	 * [--exclude=<hooks>]
	 * : Comma-separated list of hooks to exclude.
	 *
	 * [--all]
	 * : Run all hooks.
	 *
	 * [--network]
	 * : Run hooks across all sites in a multisite installation.
	 *
	 * ## EXAMPLES
	 *
	 *     # Run all cron events due right now
	 *     $ wp cron event run --due-now
	 *     Executed the cron event 'cron_test_1' in 0.01s.
	 *     Executed the cron event 'cron_test_2' in 0.006s.
	 *     Success: Executed a total of 2 cron events.
	 *
	 *     # Run all cron events due right now across all sites in a multisite
	 *     $ wp cron event run --due-now --network
	 *     Executed the cron event 'cron_test_1' in 0.01s.
	 *     Executed the cron event 'cron_test_2' in 0.006s.
	 *     Success: Executed a total of 2 cron events across 3 sites.
	 */
	public function run( $args, $assoc_args ) {
		$due_now = Utils\get_flag_value( $assoc_args, 'due-now' );
		$network = Utils\get_flag_value( $assoc_args, 'network' );

		if ( $network ) {
			if ( ! is_multisite() ) {
				WP_CLI::error( 'This is not a multisite installation.' );
			}

			$valid = self::validate_selection_args( $args, $assoc_args );
			if ( is_wp_error( $valid ) ) {
				WP_CLI::error( $valid );
			}

			$sites = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);

			if ( empty( $sites ) ) {
				WP_CLI::error( 'No sites found in the network.' );
			}

			// Remove network flag before passing to get_selected_cron_events.
			$network_assoc_args = $assoc_args;
			unset( $network_assoc_args['network'] );

			$total_executed  = 0;
			$site_count      = count( $sites );
			$requested_hooks = array_values( array_unique( $args ) );

			if ( ! empty( $requested_hooks ) ) {
				$found_hooks = array();
				foreach ( $sites as $site_id ) {
					switch_to_blog( $site_id );
					try {
						$site_hooks = self::get_all_scheduled_hooks();
						foreach ( $requested_hooks as $hook ) {
							if ( in_array( $hook, $site_hooks, true ) ) {
								$found_hooks[ $hook ] = true;
							}
						}
					} finally {
						restore_current_blog();
					}

					if ( count( $found_hooks ) === count( $requested_hooks ) ) {
						break;
					}
				}

				foreach ( $requested_hooks as $hook ) {
					if ( ! isset( $found_hooks[ $hook ] ) ) {
						WP_CLI::error( sprintf( "Invalid cron event '%s'", $hook ) );
					}
				}
			}

			foreach ( $sites as $site_id ) {
				switch_to_blog( $site_id );

				$doing_cron_value = null;

				try {
					if ( $due_now ) {
						$doing_cron_value = self::take_cron_lock();
						if ( false === $doing_cron_value ) {
							WP_CLI::warning( sprintf( 'A cron event run is already in progress for site %d; skipping.', $site_id ) );
							continue;
						}
					}

					$events = self::get_selected_cron_events( $args, $network_assoc_args, true );

					if ( ! is_wp_error( $events ) ) {
						$total_executed += self::run_events( $events, $doing_cron_value, $site_id );
					} else {
						WP_CLI::debug( sprintf( 'No events found for site %d: %s', $site_id, $events->get_error_message() ), 'cron' );
					}
				} finally {
					if ( is_string( $doing_cron_value ) && self::get_cron_lock() === $doing_cron_value ) {
						delete_transient( 'doing_cron' );
					}
					restore_current_blog();
				}
			}

			$message = sprintf(
				'Executed a total of %d %s across %d %s.',
				$total_executed,
				Utils\pluralize( 'cron event', $total_executed ),
				$site_count,
				Utils\pluralize( 'site', $site_count )
			);
			WP_CLI::success( $message );
			return;
		}

		$valid = self::validate_selection_args( $args, $assoc_args );
		if ( is_wp_error( $valid ) ) {
			WP_CLI::error( $valid );
		}

		$doing_cron_value = null;

		if ( $due_now ) {
			$doing_cron_value = self::take_cron_lock();
			if ( false === $doing_cron_value ) {
				WP_CLI::warning( 'A cron event run is already in progress; skipping.' );
				return;
			}
		}

		$error    = null;
		$executed = 0;

		try {
			$events = self::get_selected_cron_events( $args, $assoc_args );

			if ( is_wp_error( $events ) ) {
				$error = $events;
			} else {
				$executed = self::run_events( $events, $doing_cron_value );
			}
		} finally {
			if ( is_string( $doing_cron_value ) && self::get_cron_lock() === $doing_cron_value ) {
				delete_transient( 'doing_cron' );
			}
		}

		if ( is_wp_error( $error ) ) {
			WP_CLI::error( $error );
		}

		$message = ( 1 === $executed ) ? 'Executed a total of %d cron event.' : 'Executed a total of %d cron events.';
		WP_CLI::success( sprintf( $message, $executed ) );
	}

	/**
	 * Unschedules all cron events for a given hook.
	 *
	 * ## OPTIONS
	 *
	 * <hook>
	 * : Name of the hook for which all events should be unscheduled.
	 *
	 * ## EXAMPLES
	 *
	 *     # Unschedule a cron event on given hook.
	 *     $ wp cron event unschedule cron_test
	 *     Success: Unscheduled 2 events for hook 'cron_test'.
	 */
	public function unschedule( $args, $assoc_args ) {

		list( $hook ) = $args;

		// Count events before unscheduling for WP < 5.1 compatibility where
		// wp_unschedule_hook() returns null instead of the event count.
		$crons       = _get_cron_array();
		$event_count = 0;
		if ( is_array( $crons ) ) {
			foreach ( $crons as $cron ) {
				if ( ! is_array( $cron ) ) {
					continue;
				}
				if ( isset( $cron[ $hook ] ) && is_array( $cron[ $hook ] ) ) {
					$event_count += count( $cron[ $hook ] );
				}
			}
		}

		if ( 0 === $event_count ) {
			WP_CLI::error( sprintf( "No events found for hook '%s'.", $hook ) );
		}

		$unscheduled = wp_unschedule_hook( $hook );

		if ( false === $unscheduled ) {
			WP_CLI::error( sprintf( "Failed to unschedule events for hook '%s'.", $hook ) );
		}

		if ( 0 === $unscheduled ) {
			WP_CLI::error( sprintf( "No events found for hook '%s'.", $hook ) );
		}

		$count = is_int( $unscheduled ) ? $unscheduled : $event_count;

		WP_CLI::success(
			sprintf(
				'Unscheduled %1$d %2$s for hook \'%3$s\'.',
				$count,
				Utils\pluralize( 'event', $count ),
				$hook
			)
		);
	}

	/**
	 * Deletes all scheduled cron events for the given hook.
	 *
	 * ## OPTIONS
	 *
	 * [<hook>...]
	 * : One or more hooks to delete.
	 *
	 * [--due-now]
	 * : Delete all hooks due right now.
	 *
	 * [--exclude=<hooks>]
	 * : Comma-separated list of hooks to exclude.
	 *
	 * [--all]
	 * : Delete all hooks.
	 *
	 * [--match-args=<args>]
	 * : Only delete events whose arguments match the given JSON-encoded array or scalar value. Argument types must match exactly (for example, `["123"]` vs `[123]`). Requires exactly one hook name.
	 *
	 * ## EXAMPLES
	 *
	 *     # Delete all scheduled cron events for the given hook
	 *     $ wp cron event delete cron_test
	 *     Success: Deleted a total of 2 cron events.
	 *
	 *     # Delete a specific cron event by hook and arguments
	 *     $ wp cron event delete cron_test --match-args='["123"]'
	 *     Success: Deleted a total of 1 cron event.
	 */
	public function delete( $args, $assoc_args ) {
		$match_args   = Utils\get_flag_value( $assoc_args, 'match-args' );
		$decoded_args = array();

		if ( null !== $match_args ) {
			if ( 1 !== count( $args ) ) {
				WP_CLI::error( 'The --match-args parameter requires exactly one hook name.' );
			}

			if ( Utils\get_flag_value( $assoc_args, 'all' ) || Utils\get_flag_value( $assoc_args, 'due-now' ) ) {
				WP_CLI::error( 'The --match-args parameter cannot be combined with --all or --due-now.' );
			}

			if ( ! is_string( $match_args ) ) {
				WP_CLI::error( 'The --match-args parameter requires a value.' );
			}

			$decoded_args = self::parse_match_args( $match_args );
		}

		$events = self::get_selected_cron_events( $args, $assoc_args );

		if ( is_wp_error( $events ) ) {
			WP_CLI::error( $events );
		}

		if ( null !== $match_args ) {
			$normalized_decoded = self::normalize_args( $decoded_args );
			$events             = array_filter(
				$events,
				static function ( $event ) use ( $normalized_decoded ) {
					return self::normalize_args( $event->args ) === $normalized_decoded;
				}
			);
		}

		$deleted = 0;
		foreach ( $events as $event ) {
			$result = self::delete_event( $event );
			if ( $result ) {
				++$deleted;
			} else {
				WP_CLI::warning( sprintf( "Failed to the delete the cron event '%s'.", $event->hook ) );
			}
		}

		$message = sprintf( 'Deleted a total of %d %s.', $deleted, Utils\pluralize( 'cron event', $deleted ) );
		WP_CLI::success( $message );
	}

	/**
	 * Normalizes associative arrays by sorting keys recursively so key order does not
	 * affect equality comparisons, while preserving element order for list arrays.
	 *
	 * @param mixed $value Value to normalize.
	 * @return mixed Normalized value.
	 */
	private static function normalize_args( $value ) {
		if ( ! is_array( $value ) || empty( $value ) ) {
			return $value;
		}

		$value = array_map( array( __CLASS__, 'normalize_args' ), $value );
		if ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value, SORT_STRING );
		}

		return $value;
	}

	/**
	 * Runs multiple cron events and logs their execution.
	 *
	 * @param array       $events  Array of event objects to run.
	 * @param string|null $lock    Value of the `doing_cron` transient set for this run, or null if the run holds no lock.
	 * @param int|null    $site_id Site to name in the warning on network runs.
	 * @return int The number of events executed.
	 */
	private static function run_events( array $events, $lock = null, $site_id = null ) {
		$executed = 0;

		foreach ( $events as $event ) {
			// If the run took too long and another cron process took the lock, stop like wp-cron.php does.
			if ( null !== $lock && $executed > 0 && self::get_cron_lock() !== $lock ) {
				WP_CLI::warning(
					null === $site_id
						? 'This run no longer holds the cron lock; skipping the remaining events.'
						: sprintf( 'This run no longer holds the cron lock for site %d; skipping the remaining events.', $site_id )
				);
				break;
			}

			WP_CLI::debug( sprintf( "Beginning execution of cron event '%s' at %s UTC.", $event->hook, gmdate( 'Y-m-d H:i:s' ) ), 'cron' );
			$start = microtime( true );
			self::run_event( $event );
			$total = round( microtime( true ) - $start, 3 );
			++$executed;
			WP_CLI::log( sprintf( "Executed the cron event '%s' in %ss.", $event->hook, $total ) );
			if ( ! empty( $event->args ) ) {
				WP_CLI::debug( sprintf( 'Arguments: %s', (string) wp_json_encode( $event->args ) ), 'cron' );
			}
		}

		return $executed;
	}

	/**
	 * Takes the cron lock, unless another process holds it.
	 *
	 * @return string|false|null Value of the lock, false if another process holds it, or null if it could not be stored.
	 */
	private static function take_cron_lock() {
		$lock_timeout = defined( 'WP_CRON_LOCK_TIMEOUT' ) ? WP_CRON_LOCK_TIMEOUT : 60;

		// The options cached at startup may hold an outdated lock.
		if ( ! wp_using_ext_object_cache() ) {
			wp_cache_delete( 'alloptions', 'options' );
		}

		// Clears an expired lock and its timeout.
		get_transient( 'doing_cron' );

		$current = self::get_cron_lock();
		if ( is_numeric( $current ) && (float) $current > microtime( true ) - $lock_timeout ) {
			return false;
		}

		// Setting a transient without an expiration keeps the timeout of an existing one.
		// Leave the lock itself, or another run could find none at this moment.
		if ( ! wp_using_ext_object_cache() ) {
			delete_option( '_transient_timeout_doing_cron' );
		}

		// Like in Core, the lock has no expiration. Otherwise, an expired lock would look like one that was taken over.
		$lock = sprintf( '%.22F', microtime( true ) );
		set_transient( 'doing_cron', $lock );

		$stored = self::get_cron_lock();
		if ( ! $stored ) {
			return null;
		}

		return $stored === $lock ? $lock : false;
	}

	/**
	 * Retrieves the current cron lock, bypassing the caches of this process.
	 *
	 * Equivalent of `_get_cron_lock()`, which is only available in wp-cron.php.
	 *
	 * @return mixed Value of the `doing_cron` transient, or a falsy value if there is no lock.
	 */
	private static function get_cron_lock() {
		global $wpdb;

		if ( wp_using_ext_object_cache() ) {
			return wp_cache_get( 'doing_cron', 'transient', true );
		}

		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", '_transient_doing_cron' ) );
	}

	/**
	 * Executes an event immediately.
	 *
	 * @param stdClass $event The event
	 * @return bool Whether the event was successfully executed or not.
	 */
	protected static function run_event( stdClass $event ) {

		if ( ! defined( 'DOING_CRON' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Using native WordPress constant.
			define( 'DOING_CRON', true );
		}

		if ( false !== $event->schedule && '' !== $event->schedule && null !== $event->schedule ) {
			wp_reschedule_event( $event->time, $event->schedule, $event->hook, $event->args );
		}

		wp_unschedule_event( $event->time, $event->hook, $event->args );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Can't prefix dynamic hooks here, calling registered hooks.
		do_action_ref_array( $event->hook, $event->args );

		return true;
	}

	/**
	 * Deletes a cron event.
	 *
	 * @param stdClass $event The event
	 * @return bool Whether the event was successfully deleted or not.
	 */
	protected static function delete_event( stdClass $event ) {
		$crons = _get_cron_array();

		if ( ! isset( $crons[ $event->time ][ $event->hook ][ $event->sig ] ) ) {
			return false;
		}

		$result = wp_unschedule_event( $event->time, $event->hook, $event->args );
		return false !== $result;
	}

	/**
	 * Callback function to format a cron event.
	 *
	 * @param stdClass   $event     The event.
	 * @param array|null $schedules Optional pre-fetched schedules from `wp_get_schedules()`.
	 * @return stdClass The formatted event object.
	 */
	protected static function format_event( stdClass $event, $schedules = null ) {

		if ( null === $schedules ) {
			$schedules = wp_get_schedules();
		}

		if (
			( is_string( $event->schedule ) || is_int( $event->schedule ) ) &&
			'' !== $event->schedule &&
			isset( $schedules[ $event->schedule ] )
		) {
			$interval          = ! empty( $event->interval ) ? $event->interval : Utils\get_flag_value( $schedules[ $event->schedule ], 'interval', 0 );
			$event->recurrence = ( is_numeric( $interval ) && $interval > 0 ) ? self::interval( (int) $interval ) : 'Non-repeating';
		} else {
			$event->recurrence = 'Non-repeating';
		}

		$event->next_run          = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $event->time ), self::$time_format );
		$event->next_run_gmt      = gmdate( self::$time_format, $event->time );
		$event->next_run_relative = self::interval( $event->time - time() );
		$event->actions           = '';

		return $event;
	}

	/**
	 * Fetches an array of scheduled cron events.
	 *
	 * @param bool $is_due_now Whether to fetch only cron events due right now.
	 * @return array|WP_Error An array of event objects, or a WP_Error object if there are no events scheduled.
	 */
	protected static function get_cron_events( $is_due_now = false ) {

		// wp_get_ready_cron_jobs since 5.1.0
		if ( $is_due_now && function_exists( 'wp_get_ready_cron_jobs' ) ) {
			$crons = wp_get_ready_cron_jobs();
		} else {
			$crons = _get_cron_array();
		}

		$events = array();

		if ( empty( $crons ) && ! $is_due_now ) {
			return new WP_Error(
				'no_events',
				'You currently have no scheduled cron events.'
			);
		}

		if ( ! is_array( $crons ) ) {
			return [];
		}

		foreach ( $crons as $time => $hooks ) {

			// Incorrectly registered cron events can produce a string key.
			if ( is_string( $time ) ) {
				WP_CLI::warning( sprintf( 'Ignoring incorrectly registered cron event "%s".', $time ) );
				continue;
			}

			if ( ! is_array( $hooks ) ) {
				continue;
			}

			foreach ( $hooks as $hook => $hook_events ) {
				if ( ! is_array( $hook_events ) ) {
					continue;
				}

				foreach ( $hook_events as $sig => $data ) {
					if ( ! is_array( $data ) ) {
						continue;
					}

					if ( ! isset( $data['args'] ) || ! is_array( $data['args'] ) ) {
						WP_CLI::warning( sprintf( 'Ignoring malformed cron event "%s".', $hook ) );
						continue;
					}

					$events[] = (object) array(
						'hook'     => (string) $hook,
						'time'     => $time,
						'sig'      => $sig,
						'args'     => $data['args'],
						'schedule' => isset( $data['schedule'] ) ? $data['schedule'] : false,
						'interval' => Utils\get_flag_value( $data, 'interval' ),
					);

				}
			}
		}

		if ( ! empty( $events ) ) {
			$schedules = wp_get_schedules();
			foreach ( $events as $index => $event ) {
				$events[ $index ] = self::format_event( $event, $schedules );
			}
		}

		return $events;
	}

	/**
	 * Validates the selection arguments for cron event commands.
	 *
	 * @param array $args       A list of event hook names.
	 * @param array $assoc_args An associative list of CLI parameters.
	 * @return true|WP_Error True if valid, WP_Error otherwise.
	 */
	protected static function validate_selection_args( $args, $assoc_args ) {
		$due_now = Utils\get_flag_value( $assoc_args, 'due-now' );
		$all     = Utils\get_flag_value( $assoc_args, 'all' );

		if ( empty( $args ) && ! $due_now && ! $all ) {
			return new WP_Error( 'missing_args', 'Please specify one or more cron events, or use --due-now/--all.' );
		}

		if ( ! empty( $args ) && $all ) {
			return new WP_Error( 'invalid_args', 'Please either specify cron events, or use --all.' );
		}

		if ( $due_now && $all ) {
			return new WP_Error( 'invalid_args', 'Please use either --due-now or --all.' );
		}

		return true;
	}

	/**
	 * Fetches all unique hook names currently present in the cron array.
	 *
	 * @return string[] List of scheduled hook names.
	 */
	protected static function get_all_scheduled_hooks() {
		$crons = _get_cron_array();
		if ( ! is_array( $crons ) ) {
			return array();
		}

		$hooks = array();
		foreach ( $crons as $time => $time_hooks ) {
			if ( is_string( $time ) || ! is_array( $time_hooks ) ) {
				continue;
			}
			foreach ( array_keys( $time_hooks ) as $hook ) {
				$hooks[ $hook ] = true;
			}
		}

		return array_map( 'strval', array_keys( $hooks ) );
	}

	/**
	 * Fetches an array of scheduled cron events selected by the user.
	 *
	 * @param array $args                A list of event names.
	 * @param array $assoc_args          An associative list of CLI parameters.
	 * @param bool  $allow_missing_hooks Whether to allow requested hook names that are not scheduled on the current site.
	 *
	 * @return array|WP_Error An array of objects, or a WP_Error object if validation fails or there are no events scheduled.
	 */
	protected static function get_selected_cron_events( $args, $assoc_args, $allow_missing_hooks = false ) {
		$due_now = Utils\get_flag_value( $assoc_args, 'due-now' );
		$all     = Utils\get_flag_value( $assoc_args, 'all' );

		/**
		 * @var string|null $exclude
		 */
		$exclude = Utils\get_flag_value( $assoc_args, 'exclude' );

		$valid = self::validate_selection_args( $args, $assoc_args );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$events = self::get_cron_events( $due_now );

		if ( is_wp_error( $events ) ) {
			return $events;
		}

		if ( ! $allow_missing_hooks && ! empty( $args ) ) {
			$hooks     = wp_list_pluck( $events, 'hook' );
			$all_hooks = null;

			foreach ( $args as $hook ) {
				if ( in_array( $hook, $hooks, true ) ) {
					continue;
				}

				// When --due-now is set, get_cron_events( true ) only returns ready jobs on
				// WordPress >= 5.1. Check all scheduled hooks so a valid hook scheduled in the
				// future is not rejected as invalid.
				if ( $due_now ) {
					if ( null === $all_hooks ) {
						$all_hooks = self::get_all_scheduled_hooks();
					}
					if ( in_array( $hook, $all_hooks, true ) ) {
						continue;
					}
				}

				return new WP_Error( 'invalid_event', sprintf( "Invalid cron event '%s'", $hook ) );
			}
		}

		// Remove all excluded hooks.
		if ( is_string( $exclude ) && '' !== $exclude ) {
			$exclude = explode( ',', $exclude );
			$events  = array_filter(
				$events,
				function ( $event ) use ( $exclude ) {
					return ! in_array( $event->hook, $exclude, true );
				}
			);
		}

		// If --due-now is specified, take only the events that have 'now' as
		// their next_run_relative time.
		if ( $due_now ) {
			$due_events = array();
			foreach ( $events as $event ) {
				if ( ! empty( $args ) && ! in_array( $event->hook, $args, true ) ) {
					continue;
				}
				if ( 'now' === $event->next_run_relative ) {
					$due_events[] = $event;
				}
			}
			$events = $due_events;
		} elseif ( ! $all ) {
			// If --all is not specified, take only the events that have been
			// given as $args.
			$due_events = array();
			foreach ( $events as $event ) {
				if ( in_array( $event->hook, $args, true ) ) {
					$due_events[] = $event;
				}
			}
			$events = $due_events;
		}

		return $events;
	}

	/**
	 * Filters a list of cron event objects against CLI field filter arguments.
	 *
	 * @param array<int|string, stdClass> $events     List of formatted cron event objects.
	 * @param array<string, mixed>        $assoc_args Associative CLI arguments.
	 * @param string[]                    $fields     Allowed filterable field names.
	 * @return array<int|string, stdClass> Filtered cron events.
	 */
	protected static function filter_events( array $events, array $assoc_args, array $fields ) {
		foreach ( $events as $key => $event ) {
			foreach ( $fields as $field ) {
				if ( ! isset( $assoc_args[ $field ] ) || '' === $assoc_args[ $field ] ) {
					continue;
				}

				if ( ! property_exists( $event, $field ) ) {
					unset( $events[ $key ] );
					break;
				}

				$event_value  = $event->{$field};
				$filter_value = $assoc_args[ $field ];

				if ( is_array( $event_value ) ) {
					if ( ! is_string( $filter_value ) ) {
						unset( $events[ $key ] );
						break;
					}
					$decoded_filter = json_decode( $filter_value, true );
					if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded_filter ) ) {
						unset( $events[ $key ] );
						break;
					}
					$encoded_event  = wp_json_encode( $event_value );
					$encoded_filter = wp_json_encode( $decoded_filter );
					if ( ! is_string( $encoded_event ) || ! is_string( $encoded_filter ) ) {
						unset( $events[ $key ] );
						break;
					}
					$normalized_event  = json_decode( $encoded_event, true );
					$event_json_error  = json_last_error();
					$normalized_filter = json_decode( $encoded_filter, true );
					$filter_json_error = json_last_error();
					if (
						JSON_ERROR_NONE !== $event_json_error ||
						JSON_ERROR_NONE !== $filter_json_error ||
						! is_array( $normalized_event ) ||
						! is_array( $normalized_filter )
					) {
						unset( $events[ $key ] );
						break;
					}
					if ( self::normalize_args( $normalized_event ) !== self::normalize_args( $normalized_filter ) ) {
						unset( $events[ $key ] );
						break;
					}
				} elseif ( is_bool( $event_value ) ) {
					if ( ! is_scalar( $filter_value ) || ( $event_value ? 'true' : 'false' ) !== (string) $filter_value ) {
						unset( $events[ $key ] );
						break;
					}
				} elseif ( null === $event_value ) {
					unset( $events[ $key ] );
					break;
				} elseif ( is_scalar( $event_value ) && is_scalar( $filter_value ) ) {
					if ( (string) $event_value !== (string) $filter_value ) {
						unset( $events[ $key ] );
						break;
					}
				} elseif ( $event_value !== $filter_value ) {
					unset( $events[ $key ] );
					break;
				}
			}
		}

		return $events;
	}

	/**
	 * Parses the `--match-args` parameter value into an array of arguments to compare.
	 *
	 * @param string $match_args Raw value passed to `--match-args`.
	 * @return array Parsed argument array for strict comparison against `$event->args`.
	 */
	protected static function parse_match_args( $match_args ) {
		$trimmed_match_args = ltrim( $match_args );

		// Only JSON-decode when the value clearly looks like JSON:
		// - starts with '[' for indexed arrays
		// - starts with '{' for associative arrays (JSON objects)
		// - starts with '"' for explicitly quoted strings
		if (
			'' !== $trimmed_match_args &&
			( '[' === $trimmed_match_args[0] || '{' === $trimmed_match_args[0] || '"' === $trimmed_match_args[0] )
		) {
			$decoded_args = json_decode( $match_args, true );
			if ( null === $decoded_args && JSON_ERROR_NONE !== json_last_error() ) {
				// Not valid JSON — treat as a single string argument wrapped in an array.
				return array( $match_args );
			}
			if ( ! is_array( $decoded_args ) ) {
				return array( $decoded_args );
			}
			return $decoded_args;
		}

		// Treat non-JSON-looking values as a single string argument.
		return array( $match_args );
	}

	/**
	 * Converts a time interval into human-readable format.
	 *
	 * Similar to WordPress' built-in `human_time_diff()` but returns two time period chunks instead of just one.
	 *
	 * @param int $since An interval of time in seconds
	 * @return string The interval in human readable format
	 */
	private static function interval( $since ) {
		if ( $since <= 0 ) {
			return 'now';
		}

		$since = absint( $since );

		// Array of time period chunks.
		$chunks = array(
			array( 60 * 60 * 24 * 365, 'year' ),
			array( 60 * 60 * 24 * 30, 'month' ),
			array( 60 * 60 * 24 * 7, 'week' ),
			array( 60 * 60 * 24, 'day' ),
			array( 60 * 60, 'hour' ),
			array( 60, 'minute' ),
			array( 1, 'second' ),
		);

		$name    = 'second';
		$count   = 0;
		$seconds = 1;

		// we only want to output two chunks of time here, eg:
		// x years, xx months
		// x days, xx hours
		// so there's only two bits of calculation below:

		$i = 0;
		$j = count( $chunks );

		// step one: the first chunk
		for ( ; $i < $j; $i++ ) {
			$seconds = $chunks[ $i ][0];
			$name    = $chunks[ $i ][1];

			// Finding the biggest chunk (if the chunk fits, break).
			$count = floor( $since / $seconds );
			if ( floatval( 0 ) !== $count ) {
				break;
			}
		}

		// Set output var.
		$output = sprintf( '%d %s', (int) $count, Utils\pluralize( $name, absint( $count ) ) );

		// Step two: the second chunk.
		if ( $i + 1 < $j ) {
			$seconds2 = $chunks[ $i + 1 ][0];
			$name2    = $chunks[ $i + 1 ][1];

			$count2 = floor( ( $since - ( $seconds * $count ) ) / $seconds2 );
			if ( floatval( 0 ) !== $count2 ) {
				// Add to output var.
				$output .= ' ' . sprintf( '%d %s', (int) $count2, Utils\pluralize( $name2, absint( $count2 ) ) );
			}
		}

		return $output;
	}

	private function get_formatter( &$assoc_args ) {
		return new \WP_CLI\Formatter( $assoc_args, $this->fields, 'event' );
	}

	/**
	 * Gets the actions (callbacks) registered for a specific hook.
	 *
	 * @param string $hook_name The name of the hook.
	 * @return string A comma-separated list of action callbacks, or 'None' if no actions are registered.
	 */
	protected static function get_hook_actions( $hook_name ) {
		global $wp_filter;

		if ( ! isset( $wp_filter[ $hook_name ] ) ) {
			return 'None';
		}

		$hook = $wp_filter[ $hook_name ];

		// Get callbacks from the WP_Hook object (WordPress 4.7+)
		if ( $hook instanceof \WP_Hook ) {
			$callbacks = $hook->callbacks;
		} else {
			// Fallback for older WordPress versions
			$callbacks = $hook;
		}

		if ( ! is_array( $callbacks ) || empty( $callbacks ) ) {
			return 'None';
		}

		ksort( $callbacks );

		$actions = array();

		// Iterate through all priorities
		foreach ( $callbacks as $priority_callbacks ) {
			if ( ! is_array( $priority_callbacks ) ) {
				continue;
			}
			foreach ( $priority_callbacks as $callback_info ) {
				if ( ! is_array( $callback_info ) || ! isset( $callback_info['function'] ) ) {
					continue;
				}
				$callback  = $callback_info['function'];
				$actions[] = self::format_callback( $callback );
			}
		}

		return empty( $actions ) ? 'None' : implode( ', ', $actions );
	}

	/**
	 * Formats a callback into a readable string.
	 *
	 * @param mixed $callback The callback to format.
	 * @return string A formatted string representing the callback.
	 */
	protected static function format_callback( $callback ) {
		if ( is_string( $callback ) ) {
			return $callback;
		} elseif (
			is_array( $callback ) &&
			count( $callback ) === 2 &&
			isset( $callback[0], $callback[1] ) &&
			( is_object( $callback[0] ) || is_string( $callback[0] ) ) &&
			is_string( $callback[1] )
		) {
			$class  = $callback[0];
			$method = $callback[1];

			if ( is_object( $class ) ) {
				$class_name = get_class( $class );
			} else {
				$class_name = $class;
			}

			return $class_name . '::' . $method;
		} elseif ( $callback instanceof \Closure ) {
			return 'Closure';
		} elseif ( is_object( $callback ) ) {
			return get_class( $callback ) . '::__invoke';
		}

		// Fallback for unknown callback types
		return 'Unknown';
	}
}
