<?php
/**
 * Simultaneous changes from separate processes and database connections.
 *
 * @package NaadManager
 */

class ConcurrencyTest extends QueueTestCase {

	private const WORKERS = 6;
	private const ROUNDS  = 15;

	/** @var array[] Process and pipes of each worker. */
	private array $workers = array();

	public function set_up() {
		global $wpdb;
		parent::set_up();
		for ( $i = 0; $i < self::WORKERS; $i++ ) {
			$process         = proc_open( array( PHP_BINARY, __DIR__ . '/concurrency-worker.php', ABSPATH, $wpdb->prefix ), array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), STDERR ), $pipes );
			$this->workers[] = array( $process, $pipes );
		}
		foreach ( $this->workers as $worker ) {
			$this->assertSame( 'ready', $this->answer( $worker ) );
		}
	}

	public function tear_down() {
		foreach ( $this->workers as list( $process, $pipes ) ) {
			fclose( $pipes[0] );
			fclose( $pipes[1] );
			proc_terminate( $process );
			proc_close( $process );
		}
		parent::tear_down();
	}

	public function test_simultaneous_first_registrations_never_overbook() {
		$venue = $this->venue( 2 );
		for ( $round = 0; $round < self::ROUNDS; $round++ ) {
			$concert = $this->concert( $venue );
			$answers = $this->run_at_once( fn( int $i ) => "register {$concert} V{$i}" );

			sort( $answers );
			$this->assertSame( array( 'confirmed', 'confirmed', 'overflow', 'overflow', 'overflow', 'overflow' ), $answers );
			$this->assertSame(
				array( 'confirmed', 'confirmed', 'overflow', 'overflow', 'overflow', 'overflow' ),
				array_values( $this->statuses( $concert ) ),
				'The first in the queue get the seats.'
			);
		}
	}

	public function test_simultaneous_registrations_with_one_email_count_once() {
		$venue = $this->venue( 5 );
		for ( $round = 0; $round < self::ROUNDS; $round++ ) {
			$concert = $this->concert( $venue );
			$answers = $this->run_at_once( fn() => "register {$concert} Same" );

			$this->assertCount( 1, array_keys( $answers, 'confirmed', true ) );
			$this->assertCount( self::WORKERS - 1, preg_grep( '/already uses this email/', $answers ) );
			$this->assertSame( array( 'Same' => 'confirmed' ), $this->statuses( $concert ) );
		}
	}

	public function test_simultaneous_cancellations_and_registrations() {
		$venue = $this->venue( 2 );
		for ( $round = 0; $round < self::ROUNDS; $round++ ) {
			$concert = $this->concert( $venue );
			$first   = $this->register( $concert, 'A', 1 );
			foreach ( array( 'B', 'C', 'D' ) as $name ) {
				$this->register( $concert, $name, 1 );
			}

			// Half of the workers cancel the same registration, the others register.
			$answers = $this->run_at_once( fn( int $i ) => $i % 2 ? "register {$concert} V{$i}" : "cancel {$first->id}" );

			$this->assertSame(
				array( 'cancelled' => 1, 'overflow' => 3, 'unchanged' => 2 ),
				$this->sorted_counts( $answers )
			);
			$statuses = array_values( $this->statuses( $concert ) );
			$this->assertSame( array( 'cancelled', 'confirmed', 'confirmed', 'overflow', 'overflow', 'overflow', 'overflow' ), $statuses );
		}
	}

	public function test_deleting_never_loses_a_simultaneous_registration() {
		global $wpdb;
		$venue = $this->venue( 5 );
		for ( $round = 0; $round < self::ROUNDS; $round++ ) {
			$concert = $this->concert( $venue );
			$answers = $this->run_at_once( fn( int $i ) => 0 === $i ? "delete {$concert}" : "register {$concert} V{$i}" );

			$registered = count( array_keys( $answers, 'confirmed', true ) );
			$this->assertSame( 'deleted' === $answers[0] ? 0 : self::WORKERS - 1, $registered );
			$this->assertCount( $registered, $this->statuses( $concert ) );
			$this->assertSame( 'deleted' === $answers[0], null === NaadManager\Concerts::find( $concert ) );
		}
	}

	private function sorted_counts( array $answers ): array {
		$counts = array_count_values( $answers );
		ksort( $counts );
		return $counts;
	}

	/** @return string[] One answer per worker. */
	private function run_at_once( callable $command ): array {
		global $wpdb;
		$wpdb->query( 'COMMIT' ); // Make the fixtures visible to the workers.
		foreach ( $this->workers as $i => $worker ) {
			fwrite( $worker[1][0], $command( $i ) . "\n" );
		}
		return array_map( array( $this, 'answer' ), $this->workers );
	}

	private function answer( array $worker ): string {
		$read = array( $worker[1][1] );
		$none = null;
		if ( ! stream_select( $read, $none, $none, 20 ) ) {
			$this->fail( 'A worker did not answer within 20 seconds.' );
		}
		return trim( (string) fgets( $worker[1][1] ) );
	}
}
