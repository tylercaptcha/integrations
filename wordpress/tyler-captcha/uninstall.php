<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'tyler_captcha' );
delete_option( 'tyler_captcha_enforced' );
delete_transient( 'tyler_captcha_quota' );
