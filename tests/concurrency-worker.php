<?php
/**
 * Separate process with its own database connection, used by ConcurrencyTest.
 * Reads commands from standard input: "register <concert> <name>" "cancel <registration>" or "delete <concert>".
 *
 * @package NaadManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'DISABLE_WP_CRON', true );
$_SERVER['HTTP_HOST'] = 'localhost';

require $argv[1] . 'wp-load.php';
require_once dirname( __DIR__ ) . '/naad-manager.php';

$wpdb->set_prefix( $argv[2] );

$naad_service = new NaadManager\RegistrationService(
	new class() implements NaadManager\Notifier {
		public function registered( NaadManager\Registration $registration ): void {}
		public function already_registered( NaadManager\Registration $registration ): void {}
		public function promoted( NaadManager\Registration $registration ): void {}
		public function cancelled( NaadManager\Registration $registration ): void {}
	}
);

echo "ready\n";

while ( $naad_line = fgets( STDIN ) ) {
	$naad_command = explode( ' ', trim( $naad_line ) );
	try {
		if ( 'register' === $naad_command[0] ) {
			echo $naad_service->register( (int) $naad_command[1], $naad_command[2], $naad_command[2] . '@example.test', null, 1 )->status;
		} elseif ( 'delete' === $naad_command[0] ) {
			$naad_service->delete_concert( (int) $naad_command[1], 0 );
			echo 'deleted';
		} else {
			echo $naad_service->cancel( (int) $naad_command[1] ) ? 'cancelled' : 'unchanged';
		}
		echo "\n";
	} catch ( Throwable $error ) {
		echo 'error: ' . str_replace( "\n", ' ', $error->getMessage() ) . "\n";
	}
}
