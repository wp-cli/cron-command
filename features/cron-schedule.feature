Feature: Manage WP-Cron schedules

  Background:
    Given a WP install

  Scenario: Listing cron schedules with fractional and missing intervals
    Given a wp-content/mu-plugins/custom-schedules.php file:
      """
      <?php
      add_filter(
          'cron_schedules',
          static function ( $schedules ) {
              $schedules['one_point_five'] = array(
                  'interval' => 1.5,
                  'display'  => 'Every 1.5 Seconds',
              );
              $schedules['half_second'] = array(
                  'interval' => 0.5,
                  'display'  => 'Every Half Second',
              );
              $schedules['one_second'] = array(
                  'interval' => 1,
                  'display'  => 'Every Second',
              );
              $schedules['missing_interval'] = array(
                  'display' => 'Missing Interval',
              );
              return $schedules;
          }
      );
      """

    When I run `wp cron schedule list --format=ids`
    Then STDOUT should contain:
      """
      missing_interval half_second one_second one_point_five hourly
      """
    And STDERR should be empty
