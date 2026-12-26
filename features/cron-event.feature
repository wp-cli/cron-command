Feature: Manage WP Cron events

  Background:
    Given a WP install

  # Fails on WordPress 4.9 because `wp cron event run --due-now`
  # executes the "wp_privacy_delete_old_export_files" event there.
  @require-wp-5.0
  Scenario: --due-now with supplied events should only run those
    # WP throws a notice here for older versions of core.
    When I try `wp cron event run --all`
    Then STDOUT should contain:
      """
      Success: Executed a total of
      """

    # Running --all in WP >= 6.3 dynamically schedules 'wp_delete_temp_updater_backups' for now.
    When I try `wp cron event run --due-now`
    Then STDOUT should contain:
      """
      Success: Executed a total of
      """

    When I run `wp cron event run --due-now`
    Then STDOUT should contain:
      """
      Executed a total of 0 cron events
      """

    When I run `wp cron event schedule wp_cli_test_event_1 now hourly`
    Then STDOUT should contain:
      """
      Success: Scheduled event with hook 'wp_cli_test_event_1'
      """

    When I run `wp cron event schedule wp_cli_test_event_2 now hourly`
    Then STDOUT should contain:
      """
      Success: Scheduled event with hook 'wp_cli_test_event_2'
      """

    When I run `wp cron event run wp_cli_test_event_1 --due-now`
    Then STDOUT should contain:
      """
      Executed the cron event 'wp_cli_test_event_1'
      """
    And STDOUT should contain:
      """
      Executed a total of 1 cron event
      """

    When I run `wp cron event run --due-now --exclude=wp_cli_test_event_2`
    Then STDOUT should contain:
      """
      Executed a total of 0 cron events
      """

    When I run `wp cron event run wp_cli_test_event_2 --due-now`
    Then STDOUT should contain:
      """
      Executed the cron event 'wp_cli_test_event_2'
      """
    And STDOUT should contain:
      """
      Executed a total of 1 cron event
      """

  Scenario: Unschedule cron event
    When I run `wp cron event schedule wp_cli_test_event_1 now hourly`
    And I try `wp cron event unschedule wp_cli_test_event_1`
    Then STDOUT should contain:
      """
      Success: Unscheduled 1 event for hook 'wp_cli_test_event_1'.
      """

    Given these setup commands:
      | command                                                     |
      | wp cron event schedule wp_cli_test_event_2 now hourly       |
      | wp cron event schedule wp_cli_test_event_2 '+1 hour' hourly |
    When I try `wp cron event unschedule wp_cli_test_event_2`
    Then STDOUT should contain:
      """
      Success: Unscheduled 2 events for hook 'wp_cli_test_event_2'.
      """

    When I try `wp cron event unschedule wp_cli_test_event`
    Then STDERR should be:
      """
      Error: No events found for hook 'wp_cli_test_event'.
      """

  Scenario: Run cron event with a registered shutdown function
    Given a wp-content/mu-plugins/setup_shutdown_function.php file:
      """
      add_action(
          'mycron',
          function () {
              breakthings();
          }
      );

      register_shutdown_function(
          function () {
              $error = error_get_last();
              if ( $error['type'] === E_ERROR ) {
                  WP_CLI::line( 'MY SHUTDOWN FUNCTION' );
              }
          }
      );
      """

    When I run `wp cron event schedule mycron now`
    And I try `wp cron event run --due-now`
    Then STDOUT should contain:
      """
      MY SHUTDOWN FUNCTION
      """

  Scenario: Run cron event with a registered shutdown function that logs to a file
    Given a wp-content/mu-plugins/setup_shutdown_function_log.php file:
      """
      <?php
      add_action(
          'mycronlog',
          function () {
              breakthings();
          }
      );

      register_shutdown_function(
          function () {
              error_log( 'LOG A SHUTDOWN FROM ERROR' );
          }
      );
      """

    And I run `wp config set WP_DEBUG true --raw`
    And I run `wp config set WP_DEBUG_LOG '{RUN_DIR}/server.log'`

    When I try `wp cron event schedule mycronlog now`
    And I try `wp cron event run --due-now`
    Then STDERR should contain:
      """
      Call to undefined function breakthings()
      """
    And the {RUN_DIR}/server.log file should exist
    And the {RUN_DIR}/server.log file should contain:
      """
      LOG A SHUTDOWN FROM ERROR
      """

  Scenario: Run cron event with arguments and debug output
    When I run `wp cron event schedule wp_cli_test_event_with_args now --0=123 --1=test-value`
    Then STDOUT should contain:
      """
      Success: Scheduled event with hook 'wp_cli_test_event_with_args'
      """

    When I try `wp cron event run wp_cli_test_event_with_args --due-now --debug=cron`
    Then STDOUT should contain:
      """
      Executed the cron event 'wp_cli_test_event_with_args'
      """
    And STDERR should contain:
      """
      Debug: Arguments: ["123","test-value"]
      """

    When I run `wp cron event schedule wp_cli_test_event_no_args now`
    And I try `wp cron event run wp_cli_test_event_no_args --due-now --debug=cron`
    Then STDOUT should contain:
      """
      Executed the cron event 'wp_cli_test_event_no_args'
      """
    And STDERR should not contain:
      """
      Debug: Arguments:
      """

  Scenario: Run cron events with --network flag on non-multisite
    When I try `wp cron event run --due-now --network`
    Then STDERR should be:
      """
      Error: This is not a multisite installation.
      """
    And the return code should be 1

  Scenario: Run cron events with --network flag on multisite
    Given a WP multisite subdirectory install
    And I run `wp site create --slug=site2`
    And I run `wp site create --slug=site3`

    When I run `wp cron event schedule wp_cli_network_test now`
    Then STDOUT should contain:
      """
      Success: Scheduled event with hook 'wp_cli_network_test'
      """

    When I run `wp --url=example.com/site2 cron event schedule wp_cli_network_test_site2 now`
    Then STDOUT should contain:
      """
      Success: Scheduled event with hook 'wp_cli_network_test_site2'
      """

    When I run `wp cron event run --due-now --network --exclude=wp_privacy_delete_old_export_files,wp_privacy_personal_data_cleanup_requests,wp_version_check,wp_update_plugins,wp_update_themes,wp_site_health_scheduled_check,wp_update_user_counts,wp_scheduled_delete,wp_scheduled_auto_draft_delete`
    Then STDOUT should contain:
      """
      Executed the cron event 'wp_cli_network_test'
      """
    And STDOUT should contain:
      """
      Executed the cron event 'wp_cli_network_test_site2'
      """
    And STDOUT should contain:
      """
      Success: Executed a total of 2 cron events across 3 sites.
      """

  Scenario: List cron events with actions field
    Given a wp-content/mu-plugins/test-cron-actions.php file:
      """
      <?php
      add_action( 'wp_cli_test_hook', 'wp_cli_test_function' );
      add_action( 'wp_cli_test_hook', array( 'MyTestClass', 'my_method' ) );
      add_action(
          'wp_cli_test_hook_closure',
          function () {
              // Test closure
          }
      );

      function wp_cli_test_function() {
          // Test function
      }

      class MyTestClass {
          public static function my_method() {
              // Test method
          }
      }
      """

    When I run `wp cron event schedule wp_cli_test_hook now`
    Then STDOUT should contain:
      """
      Success: Scheduled event with hook 'wp_cli_test_hook'
      """

    When I run `wp cron event list --fields=hook,actions --format=csv`
    Then STDOUT should contain:
      """
      wp_cli_test_function
      """
    And STDOUT should contain:
      """
      MyTestClass::my_method
      """

    When I run `wp cron event list --hook=wp_cli_test_hook --fields=hook,actions --format=json`
    Then STDOUT should be JSON containing:
      """
      [{"hook":"wp_cli_test_hook"}]
      """
    And STDOUT should contain:
      """
      wp_cli_test_function
      """

    When I run `wp cron event schedule wp_cli_test_hook_closure now`
    Then STDOUT should contain:
      """
      Success: Scheduled event with hook 'wp_cli_test_hook_closure'
      """

    When I run `wp cron event list --hook=wp_cli_test_hook_closure --fields=hook,actions --format=csv`
    Then STDOUT should contain:
      """
      Closure
      """

    When I run `wp cron event schedule wp_cli_test_hook_no_actions now`
    Then STDOUT should contain:
      """
      Success: Scheduled event with hook 'wp_cli_test_hook_no_actions'
      """

    When I run `wp cron event list --hook=wp_cli_test_hook_no_actions --fields=hook,actions --format=csv`
    Then STDOUT should contain:
      """
      None
      """

  Scenario: Confirm that cron event run in debug mode shows the start of events
    When I try `wp cron event run wp_version_check --debug=cron`
    Then STDOUT should contain:
      """
      Executed the cron event 'wp_version_check'
      """
    And STDOUT should contain:
      """
      Executed a total of 1 cron event
      """
    And STDERR should match /Debug: Beginning execution of cron event 'wp_version_check' at \d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} UTC\./

  Scenario: --due-now respects the doing_cron transient and skips when another run is in progress
    When I run `wp cron event schedule wp_cli_test_event_lock now hourly`
    Then STDOUT should contain:
      """
      Success: Scheduled event with hook 'wp_cli_test_event_lock'
      """

    # Simulate an in-progress cron run by setting the doing_cron transient.
    When I run `wp eval 'set_transient( "doing_cron", sprintf( "%.22F", microtime( true ) ) );'`

    And I try `wp cron event run --due-now`
    Then STDERR should contain:
      """
      Warning: A cron event run is already in progress; skipping.
      """
    And STDOUT should not contain:
      """
      wp_cli_test_event_lock
      """

    # After the transient is cleared, the run should proceed normally.
    When I run `wp eval 'delete_transient( "doing_cron" );'`
    And I try `wp cron event run --due-now`
    Then STDOUT should contain:
      """
      Executed the cron event 'wp_cli_test_event_lock'
      """

  Scenario: --due-now stops when another cron process takes the lock during an event
    Given a wp-content/mu-plugins/test-cron-lock.php file:
      """
      <?php
      // Write to the database directly, like another process would, to leave the caches of this one untouched.
      function wp_cli_take_lock() {
          global $wpdb;
          if ( wp_using_ext_object_cache() ) {
              wp_cache_set( 'doing_cron', '9999999999.5', 'transient' );
          } else {
              $wpdb->update( $wpdb->options, array( 'option_value' => '9999999999.5' ), array( 'option_name' => '_transient_doing_cron' ) );
          }
      }
      function wp_cli_release_lock() {
          global $wpdb;
          if ( wp_using_ext_object_cache() ) {
              wp_cache_delete( 'doing_cron', 'transient' );
          } else {
              $wpdb->delete( $wpdb->options, array( 'option_name' => '_transient_doing_cron' ) );
          }
      }
      add_action( 'wp_cli_lock_taken', 'wp_cli_take_lock' );
      add_action( 'wp_cli_lock_released', 'wp_cli_release_lock' );
      """
    And I run `wp eval 'wp_schedule_single_event( time() - 7200, "wp_cli_lock_taken" );'`
    And I run `wp eval 'wp_schedule_single_event( time() - 3600, "wp_cli_after_lock" );'`

    When I try `wp cron event run --due-now`
    Then STDOUT should contain:
      """
      Executed the cron event 'wp_cli_lock_taken'
      """
    And STDOUT should contain:
      """
      Success: Executed a total of 1 cron event.
      """
    And STDERR should contain:
      """
      Warning: This run no longer holds the cron lock; skipping the remaining events.
      """
    And the return code should be 0

    # The lock of the other process is kept.
    When I run `wp eval 'echo get_transient( "doing_cron" );'`
    Then STDOUT should be:
      """
      9999999999.5
      """

    # The other process may also have finished already.
    When I run `wp eval 'delete_transient( "doing_cron" );'`
    And I run `wp eval 'wp_schedule_single_event( time() - 7200, "wp_cli_lock_released" );'`
    And I try `wp cron event run --due-now`
    Then STDOUT should contain:
      """
      Success: Executed a total of 1 cron event.
      """
    And STDERR should contain:
      """
      Warning: This run no longer holds the cron lock; skipping the remaining events.
      """

    # The skipped event is still scheduled, and runs next time.
    When I try `wp cron event run --due-now`
    Then STDOUT should contain:
      """
      Executed the cron event 'wp_cli_after_lock'
      """

  Scenario: --due-now --network only stops the site whose lock was taken
    Given a WP multisite subdirectory install
    And a wp-content/mu-plugins/test-cron-lock.php file:
      """
      <?php
      function wp_cli_take_lock() {
          global $wpdb;
          if ( wp_using_ext_object_cache() ) {
              wp_cache_set( 'doing_cron', '9999999999.5', 'transient' );
          } else {
              $wpdb->update( $wpdb->options, array( 'option_value' => '9999999999.5' ), array( 'option_name' => '_transient_doing_cron' ) );
          }
      }
      add_action( 'wp_cli_lock_taken', 'wp_cli_take_lock' );
      """
    And I run `wp site create --slug=site2`
    And I run `wp eval 'wp_schedule_single_event( time() - 7200, "wp_cli_lock_taken" );'`
    And I run `wp eval 'wp_schedule_single_event( time() - 3600, "wp_cli_after_lock" );'`
    And I run `wp --url=example.com/site2 eval 'wp_schedule_single_event( time() - 3600, "wp_cli_other_site" );'`

    When I try `wp cron event run --due-now --network`
    Then STDERR should contain:
      """
      Warning: This run no longer holds the cron lock for site 1; skipping the remaining events.
      """
    And STDOUT should not contain:
      """
      wp_cli_after_lock
      """
    And STDOUT should contain:
      """
      Executed the cron event 'wp_cli_other_site'
      """

  # An object cache doesn't keep the lock in the cached options.
  @skip-object-cache
  Scenario: --due-now skips when another process took an outdated lock while WordPress was loading
    Given a wp-content/mu-plugins/test-cron-lock.php file:
      """
      <?php
      // Options are cached by now, so this process still has the outdated lock in its cache.
      function wp_cli_take_lock() {
          global $wpdb;
          if ( defined( 'DOING_CRON' ) ) {
              $wpdb->update( $wpdb->options, array( 'option_value' => sprintf( '%.22F', microtime( true ) ) ), array( 'option_name' => '_transient_doing_cron' ) );
          }
      }
      add_action( 'init', 'wp_cli_take_lock' );
      """
    And I run `wp eval 'wp_schedule_single_event( time() - 3600, "wp_cli_test_event" );'`
    And I run `wp eval 'set_transient( "doing_cron", "1000000000.5" );'`

    When I try `wp cron event run --due-now`
    Then STDERR should contain:
      """
      Warning: A cron event run is already in progress; skipping.
      """
    And STDOUT should be empty

  @skip-object-cache
  Scenario: --due-now takes the lock when another process released an outdated one while WordPress was loading
    Given a wp-content/mu-plugins/test-cron-lock.php file:
      """
      <?php
      function wp_cli_release_lock() {
          global $wpdb;
          if ( defined( 'DOING_CRON' ) ) {
              $wpdb->delete( $wpdb->options, array( 'option_name' => '_transient_doing_cron' ) );
          }
      }
      function wp_cli_print_lock() {
          global $wpdb;
          echo 'Locks: ' . $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->options WHERE option_name = '_transient_doing_cron'" );
      }
      add_action( 'init', 'wp_cli_release_lock' );
      add_action( 'wp_cli_test_event', 'wp_cli_print_lock' );
      """
    And I run `wp eval 'wp_schedule_single_event( time() - 3600, "wp_cli_test_event" );'`
    And I run `wp eval 'set_transient( "doing_cron", "1000000000.5" );'`

    When I try `wp cron event run --due-now`
    Then STDOUT should contain:
      """
      Locks: 1
      """

  Scenario: --due-now skips when another process takes the lock at the same time
    Given a wp-content/mu-plugins/test-cron-lock.php file:
      """
      <?php
      // Runs right after this process stored its lock.
      function wp_cli_take_lock() {
          global $wpdb;
          if ( wp_using_ext_object_cache() ) {
              wp_cache_set( 'doing_cron', '9999999999.5', 'transient' );
          } else {
              $wpdb->update( $wpdb->options, array( 'option_value' => '9999999999.5' ), array( 'option_name' => '_transient_doing_cron' ) );
          }
      }
      add_action( 'set_transient_doing_cron', 'wp_cli_take_lock' );
      """
    And I run `wp eval 'wp_schedule_single_event( time() - 3600, "wp_cli_test_event" );'`

    When I try `wp cron event run --due-now`
    Then STDERR should contain:
      """
      Warning: A cron event run is already in progress; skipping.
      """
    And STDOUT should be empty

  # An object cache doesn't store the timeout in an option.
  @skip-object-cache
  Scenario: --due-now doesn't keep the timeout of an outdated lock
    Given a wp-content/mu-plugins/test-cron-lock.php file:
      """
      <?php
      function wp_cli_print_timeouts() {
          global $wpdb;
          echo 'Timeouts: ' . $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->options WHERE option_name = '_transient_timeout_doing_cron'" );
      }
      add_action( 'wp_cli_test_event', 'wp_cli_print_timeouts' );
      """
    And I run `wp eval 'wp_schedule_single_event( time() - 3600, "wp_cli_test_event" );'`
    And I run `wp eval 'set_transient( "doing_cron", "1000000000.5", 3600 );'`

    When I try `wp cron event run --due-now`
    Then STDOUT should contain:
      """
      Timeouts: 0
      """

  Scenario: List cron events with --field=actions and filter by optional fields
    Given a wp-content/mu-plugins/test-cron-field-filters.php file:
      """
      <?php
      add_action( 'wp_cli_filter_hook', 'wp_cli_filter_callback' );

      function wp_cli_filter_callback() {
          // Test callback.
      }
      """

    When I run `wp cron event schedule wp_cli_filter_hook '+1 hour' hourly`
    And I run `wp cron event schedule wp_cli_filter_single '+1 hour'`
    Then STDOUT should not be empty

    When I run `wp cron event list --hook=wp_cli_filter_hook --field=actions`
    Then STDOUT should be:
      """
      wp_cli_filter_callback
      """

    When I run `wp cron event list --schedule=hourly --fields=hook --format=csv`
    Then STDOUT should contain:
      """
      wp_cli_filter_hook
      """
    And STDOUT should not contain:
      """
      wp_cli_filter_single
      """

    When I run `wp cron event list --schedule=false --fields=hook --format=csv`
    Then STDOUT should contain:
      """
      wp_cli_filter_single
      """
    And STDOUT should not contain:
      """
      wp_cli_filter_hook
      """

    When I run `wp cron event list --interval=3600 --fields=hook --format=csv`
    Then STDOUT should contain:
      """
      wp_cli_filter_hook
      """
    And STDOUT should not contain:
      """
      wp_cli_filter_single
      """

    When I run `wp cron event list --actions=wp_cli_filter_callback --fields=hook --format=csv`
    Then STDOUT should contain:
      """
      wp_cli_filter_hook
      """
    And STDOUT should not contain:
      """
      wp_cli_filter_single
      """

  Scenario: Delete a cron event with associative arguments using --match-args
    When I try `wp cron event schedule wp_cli_assoc_hook '+20 minutes' --foo=banana --bar=apple`
    And I try `wp cron event schedule wp_cli_assoc_hook '+20 minutes' --foo=orange`
    Then STDOUT should not be empty

    When I run `wp cron event delete wp_cli_assoc_hook --match-args='{"bar":"apple","foo":"banana"}'`
    Then STDOUT should be:
      """
      Success: Deleted a total of 1 cron event.
      """

    When I run `wp cron event list --hook=wp_cli_assoc_hook --args='{"foo": "orange"}' --format=csv --fields=hook,args`
    Then STDOUT should be CSV containing:
      | hook              | args             |
      | wp_cli_assoc_hook | {"foo":"orange"} |
    And STDOUT should not contain:
      """
      banana
      """

    # Avoid "=>" here: cmd.exe on Windows would treat ">" as an output redirection.
    When I run `wp eval 'wp_schedule_single_event( time() + 1200, "wp_cli_obj_hook", array( (object) array_combine( array( "b", "a" ), array( 2, 1 ) ) ) );'`
    And I run `wp cron event list --hook=wp_cli_obj_hook --args='[{"a": 1, "b": 2}]' --format=csv --fields=hook,args`
    Then STDOUT should be CSV containing:
      | hook            | args            |
      | wp_cli_obj_hook | [{"b":2,"a":1}] |

    When I run `wp eval 'wp_schedule_single_event( time() + 1200, "wp_cli_float_hook", array( 1.0 ) );'`
    And I run `wp cron event list --hook=wp_cli_float_hook --args='[1.0]' --format=csv --fields=hook,args`
    Then STDOUT should be CSV containing:
      | hook              | args |
      | wp_cli_float_hook | [1]  |

    When I run `wp cron event list --hook=wp_cli_float_hook --args='[1]' --format=csv --fields=hook,args`
    Then STDOUT should be CSV containing:
      | hook              | args |
      | wp_cli_float_hook | [1]  |

  @require-wp-5.1
  Scenario: --due-now with future-scheduled hook succeeds and invalid hook does not leak doing_cron
    When I run `wp cron event schedule wp_cli_future_hook '+1 hour' hourly`
    Then STDOUT should contain:
      """
      Success: Scheduled event with hook 'wp_cli_future_hook'
      """

    When I run `wp cron event run wp_cli_future_hook --due-now`
    Then STDOUT should be:
      """
      Success: Executed a total of 0 cron events.
      """

    When I run `wp eval 'var_export( get_transient( "doing_cron" ) );'`
    Then STDOUT should be:
      """
      false
      """

    When I try `wp cron event run wp_cli_nonexistent_hook --due-now`
    Then STDERR should be:
      """
      Error: Invalid cron event 'wp_cli_nonexistent_hook'
      """
    And the return code should be 1

    When I run `wp eval 'var_export( get_transient( "doing_cron" ) );'`
    Then STDOUT should be:
      """
      false
      """

  Scenario: --network --due-now skips a locked site and continues running remaining sites
    Given a WP multisite subdirectory install
    And I run `wp site create --slug=site2`
    And I run `wp site create --slug=site3`

    When I run `wp cron event schedule wp_cli_locked_site1 now`
    And I run `wp --url=example.com/site2 cron event schedule wp_cli_unlocked_site2 now`
    And I run `wp --url=example.com/site2 cron event schedule 123 now`
    And I run `wp eval 'set_transient( "doing_cron", sprintf( "%.22F", microtime( true ) ) );'`
    Then the return code should be 0

    When I try `wp cron event run --due-now --network --exclude=123,wp_privacy_delete_old_export_files,wp_privacy_personal_data_cleanup_requests,wp_version_check,wp_update_plugins,wp_update_themes,wp_site_health_scheduled_check,wp_update_user_counts,wp_scheduled_delete,wp_scheduled_auto_draft_delete`
    Then STDERR should contain:
      """
      Warning: A cron event run is already in progress for site 1; skipping.
      """
    And STDOUT should not contain:
      """
      wp_cli_locked_site1
      """
    And STDOUT should not contain:
      """
      Executed the cron event '123'
      """
    And STDOUT should contain:
      """
      Executed the cron event 'wp_cli_unlocked_site2'
      """
    And STDOUT should contain:
      """
      Success: Executed a total of 1 cron event across 3 sites.
      """

    When I run `wp eval 'delete_transient( "doing_cron" );'`
    And I try `wp cron event run wp_cli_locked_site1 wp_cli_nonexistent_network_hook --due-now --network`
    Then STDERR should be:
      """
      Error: Invalid cron event 'wp_cli_nonexistent_network_hook'
      """
    And STDOUT should be empty
    And the return code should be 1

  Scenario: Ignore malformed cron event entries without affecting valid sibling events
    Given a malformed-cron.php file:
      """
      <?php
      $timestamp = time() + 3600;
      $val       = array(
          $timestamp => array(
              'wp_cli_malformed_hook' => array(
                  'malformed_sig'                    => array(
                      'schedule' => false,
                      'args'     => 'not-an-array',
                  ),
                  '40cd750bba9870f18aada2478b24840a' => array(
                      'schedule' => false,
                      'args'     => array(),
                  ),
              ),
          ),
          'version'  => 2,
      );
      update_option( 'cron', $val );
      """
    And I run `wp eval-file malformed-cron.php`

    When I try `wp cron event list --hook=wp_cli_malformed_hook --format=csv --fields=hook,sig,args`
    Then STDERR should contain:
      """
      Warning: Ignoring malformed cron event "wp_cli_malformed_hook".
      """
    And STDOUT should be CSV containing:
      | hook                  | sig                              | args |
      | wp_cli_malformed_hook | 40cd750bba9870f18aada2478b24840a | []   |
    And STDOUT should not contain:
      """
      malformed_sig
      """

    When I try `wp cron event delete wp_cli_malformed_hook --match-args='["other"]'`
    Then STDERR should contain:
      """
      Warning: Ignoring malformed cron event "wp_cli_malformed_hook".
      """
    And STDOUT should be:
      """
      Success: Deleted a total of 0 cron events.
      """

    When I try `wp cron event list --hook=wp_cli_malformed_hook --format=csv --fields=hook,sig,args`
    Then STDOUT should be CSV containing:
      | hook                  | sig                              | args |
      | wp_cli_malformed_hook | 40cd750bba9870f18aada2478b24840a | []   |

    When I try `wp cron event delete wp_cli_malformed_hook`
    Then STDERR should contain:
      """
      Warning: Ignoring malformed cron event "wp_cli_malformed_hook".
      """
    And STDOUT should be:
      """
      Success: Deleted a total of 1 cron event.
      """

  Scenario Outline: Reject non-positive event timestamps without scheduling a job
    When I try `wp cron event schedule wp_cli_invalid_time <timestamp>`
    Then STDERR should contain:
      """
      Error: '<timestamp>' is not a valid datetime.
      """
    And the return code should be 1

    When I run `wp cron event list --field=hook`
    Then STDOUT should not contain:
      """
      wp_cli_invalid_time
      """

    Examples:
      | timestamp   |
      | 0           |
      | -2000000000 |
