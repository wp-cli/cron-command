<?php

namespace WP_CLI\Cron\Tests;

use Cron_Schedule_Command;
use ReflectionMethod;
use WP_CLI\Tests\TestCase;

class CronScheduleCommandTest extends TestCase {

	private function invoke_sort( array $a, array $b ): int {
		$method = new ReflectionMethod( Cron_Schedule_Command::class, 'sort' );
		$method->setAccessible( true );
		return $method->invoke( null, $a, $b );
	}

	public function test_sort_orders_integer_intervals(): void {
		$this->assertSame( -1, $this->invoke_sort( array( 'interval' => 60 ), array( 'interval' => 3600 ) ) );
		$this->assertSame( 1, $this->invoke_sort( array( 'interval' => 3600 ), array( 'interval' => 60 ) ) );
		$this->assertSame( 0, $this->invoke_sort( array( 'interval' => 3600 ), array( 'interval' => 3600 ) ) );
	}

	public function test_sort_preserves_fractional_interval_ordering_without_float_truncation(): void {
		$this->assertSame( -1, $this->invoke_sort( array( 'interval' => 0.5 ), array( 'interval' => 1.0 ) ) );
		$this->assertSame( 1, $this->invoke_sort( array( 'interval' => 1.5 ), array( 'interval' => 1 ) ) );
		$this->assertSame( -1, $this->invoke_sort( array( 'interval' => 1.1 ), array( 'interval' => 1.2 ) ) );

		$schedules = array(
			'one_point_five' => array( 'interval' => 1.5 ),
			'half'           => array( 'interval' => 0.5 ),
			'one'            => array( 'interval' => 1 ),
		);

		$method = new ReflectionMethod( Cron_Schedule_Command::class, 'sort' );
		$method->setAccessible( true );
		uasort(
			$schedules,
			static function ( array $a, array $b ) use ( $method ) {
				return $method->invoke( null, $a, $b );
			}
		);

		$this->assertSame( array( 'half', 'one', 'one_point_five' ), array_keys( $schedules ) );
	}

	public function test_sort_handles_large_integer_intervals_without_overflow(): void {
		$this->assertSame( 1, $this->invoke_sort( array( 'interval' => PHP_INT_MAX ), array( 'interval' => -1 ) ) );
		$this->assertSame( -1, $this->invoke_sort( array( 'interval' => PHP_INT_MAX - 1 ), array( 'interval' => PHP_INT_MAX ) ) );
	}

	public function test_sort_handles_missing_and_non_numeric_intervals(): void {
		$this->assertSame( -1, $this->invoke_sort( array( 'display' => 'Broken' ), array( 'interval' => 60 ) ) );
		$this->assertSame( 1, $this->invoke_sort( array( 'interval' => 60 ), array( 'interval' => 'invalid' ) ) );
		$this->assertSame( 0, $this->invoke_sort( array(), array( 'interval' => 'invalid' ) ) );
		$this->assertSame( 0, $this->invoke_sort( array( 'interval' => '3600' ), array( 'interval' => 3600 ) ) );
	}

	public function test_format_schedule_adds_name_key(): void {
		$method = new ReflectionMethod( Cron_Schedule_Command::class, 'format_schedule' );
		$method->setAccessible( true );

		$result = $method->invoke(
			null,
			array(
				'interval' => 3600,
				'display'  => 'Once Hourly',
			),
			'hourly'
		);

		$this->assertSame(
			array(
				'interval' => 3600,
				'display'  => 'Once Hourly',
				'name'     => 'hourly',
			),
			$result
		);
	}
}
