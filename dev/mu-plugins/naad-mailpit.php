<?php
/**
 * Plugin Name: NAAD dev mail catcher
 * Description: Local development only. Sends all wp_mail() messages to Mailpit.
 *
 * @package NaadManager
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'phpmailer_init',
	static function ( $phpmailer ) {
		$phpmailer->isSMTP();
		$phpmailer->Host        = 'host.docker.internal';
		$phpmailer->Port        = 1025;
		$phpmailer->SMTPAuth    = false;
		$phpmailer->SMTPAutoTLS = false;
	},
	PHP_INT_MAX
);

// The default sender, wordpress@localhost, is not a valid address for PHPMailer.
add_filter(
	'wp_mail_from',
	static function ( $from ) {
		return 'wordpress@localhost' === $from ? 'wordpress@example.test' : $from;
	}
);
