#!/bin/bash
# Prepares the local dev site: German, Blocksy, MailPoet sending to Mailpit.
# Run with: npm run setup. Safe to repeat.
set -euo pipefail

wp language core install de_DE
wp site switch-language de_DE
wp language plugin install elementor de_DE
wp language plugin install mailpoet de_DE
wp language theme install blocksy de_DE
wp option update timezone_string Europe/Berlin
wp option update date_format 'j. F Y'
wp option update time_format 'H:i'
wp theme activate blocksy

# MailPoet sends newsletters itself, so it needs its own route to Mailpit.
wp eval '
$settings = \MailPoet\Settings\SettingsController::getInstance();
$settings->set( "mta_group", "smtp" );
$settings->set( "mta", array(
	"method"         => "SMTP",
	"host"           => "host.docker.internal",
	"port"           => "1025",
	"authentication" => "-1",
	"login"          => "",
	"password"       => "",
	"encryption"     => "",
	"frequency"      => array( "emails" => "25", "interval" => "5" ),
) );
$settings->set( "sender", array( "name" => "NAAD Project (lokal)", "address" => "naad@example.test" ) );
$settings->set( "send_transactional_emails", "1" );
'

# Create a front page only if none has been chosen yet.
if [ "$(wp option get show_on_front)" != "page" ]; then
	id=$(wp post create --post_type=page --post_status=publish --post_title='Startseite' --porcelain)
	wp option update page_on_front "$id"
	wp option update show_on_front page
fi

# Pages with the plugin's shortcodes.
wp eval-file wp-content/plugins/naad-manager/dev/pages.php
