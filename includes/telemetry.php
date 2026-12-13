<?php
/**
 * Opt-in, anonymous telemetry for the Write Rank Build AI-crawler study.
 *
 * Nothing leaves the site unless the admin explicitly opts in. We send only
 * anonymous aggregate signals (a random site token, plugin version, whether
 * WooCommerce is active, a product-count bucket, and AI-bot hit counts incl.
 * whether AI bots fetched llms.txt / markdown). Never the domain, URLs,
 * content, or any customer/product data.
 *
 * @package AI_Search_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AISFW_COLLECT_URL', 'https://writerankbuild.com/wp-json/wrb/v1/aisfw/collect' );
define( 'AISFW_ENDPOINT_OPTION', 'aisfw_endpoint_hits' );

/**
 * Has the admin opted in to the anonymous study?
 *
 * @return bool
 */
function aisfw_sharing() {
	$opts = aisfw_opts();
	return ! empty( $opts['share_stats'] );
}

/**
 * Stable anonymous site token (random; not the domain). Created on first need.
 *
 * @return string
 */
function aisfw_site_token() {
	$id = get_option( 'aisfw_site_token' );
	if ( ! $id ) {
		$id = wp_generate_uuid4();
		add_option( 'aisfw_site_token', $id, '', false );
	}
	return $id;
}

/**
 * Count an AI-bot fetch of one of our endpoints.
 *
 * @param string $which llms | llms_full | md.
 */
function aisfw_count_endpoint_fetch( $which ) {
	$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	$bot = ( '' !== $ua && function_exists( 'aisfw_match_bot' ) ) ? aisfw_match_bot( $ua ) : '';
	if ( '' === $bot ) {
		return;
	}
	// Don't count user-triggered assistant agents (Claude-User, ChatGPT-User,
	// Perplexity-User, etc.) as an llms.txt "read": that is a person asking an
	// AI to fetch one page, not an autonomous crawl, and would skew the study.
	if ( preg_match( '/-user$/i', (string) $bot ) ) {
		return;
	}
	$hits = get_option( AISFW_ENDPOINT_OPTION, array() );
	if ( ! is_array( $hits ) ) {
		$hits = array();
	}
	$hits[ $which ] = isset( $hits[ $which ] ) ? ( (int) $hits[ $which ] + 1 ) : 1;
	update_option( AISFW_ENDPOINT_OPTION, $hits, false );
}

/**
 * Product-count bucket (coarse, so it stays non-identifying).
 *
 * @return string
 */
function aisfw_product_bucket() {
	if ( ! aisfw_has_woo() ) {
		return 'none';
	}
	$n = aisfw_count_products();
	if ( $n <= 0 ) {
		return '0';
	}
	if ( $n <= 50 ) {
		return '1-50';
	}
	if ( $n <= 500 ) {
		return '51-500';
	}
	if ( $n <= 5000 ) {
		return '501-5000';
	}
	return '5000+';
}

/**
 * Build the anonymous payload.
 *
 * @return array
 */
function aisfw_build_report() {
	$totals = aisfw_bot_totals( 30 );
	$hits   = get_option( AISFW_ENDPOINT_OPTION, array() );
	$hits   = is_array( $hits ) ? $hits : array();

	return array(
		'site'          => aisfw_site_token(),
		'plugin'        => AISFW_VER,
		'has_woo'       => aisfw_has_woo() ? 1 : 0,
		'products'      => aisfw_product_bucket(),
		'crawls_30d'    => (int) $totals['total'],
		'verified_30d'  => isset( $totals['verified'] ) ? (int) $totals['verified'] : 0,
		'by_engine'     => $totals['bots'], // token => count (no URLs, no domain).
		'llms_fetches'  => isset( $hits['llms'] ) ? (int) $hits['llms'] : 0,
		'full_fetches'  => isset( $hits['llms_full'] ) ? (int) $hits['llms_full'] : 0,
		'md_fetches'    => isset( $hits['md'] ) ? (int) $hits['md'] : 0,
		'llms_on'       => aisfw_opts()['llms_enabled'] ? 1 : 0,
	);
}

/* -------------------------------------------------------------------------
 * Weekly send (opt-in only)
 * ---------------------------------------------------------------------- */

add_action( 'aisfw_report', 'aisfw_send_report' );
/**
 * Send the anonymous report, only if sharing is on.
 */
function aisfw_send_report() {
	if ( ! aisfw_sharing() ) {
		return;
	}
	wp_remote_post(
		AISFW_COLLECT_URL,
		array(
			'timeout'    => 8,
			'blocking'   => false,
			// Use a neutral user agent. WordPress's default HTTP user agent
			// embeds the site URL, which would identify the site contrary to the
			// study's promise that nothing site-identifying is ever sent.
			'user-agent' => 'WRB-AI-Search-Visibility/' . AISFW_VER,
			'headers'    => array( 'Content-Type' => 'application/json' ),
			'body'       => wp_json_encode( aisfw_build_report() ),
		)
	);
}

/**
 * Schedule / unschedule the weekly report based on the opt-in state.
 *
 * @param bool $on Whether sharing is enabled.
 */
function aisfw_sync_report_schedule( $on ) {
	$scheduled = wp_next_scheduled( 'aisfw_report' );
	if ( $on && ! $scheduled ) {
		// First report ~10 minutes after opt-in, then every 6 hours so the
		// public study stays fresh instead of only updating once a day.
		wp_schedule_event( time() + ( 10 * MINUTE_IN_SECONDS ), 'aisfw_6h', 'aisfw_report' );
	} elseif ( ! $on && $scheduled ) {
		wp_unschedule_event( $scheduled, 'aisfw_report' );
	}
}

/**
 * Force the report onto the current schedule (used on upgrade so existing
 * installs move from the old daily cadence to the new 6-hour one).
 */
function aisfw_reset_report_schedule() {
	wp_clear_scheduled_hook( 'aisfw_report' );
	if ( aisfw_sharing() ) {
		aisfw_sync_report_schedule( true );
	}
}

add_filter( 'cron_schedules', 'aisfw_report_schedules' ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected
/**
 * Register the custom cron intervals the plugin uses.
 *
 * @param array $s Schedules.
 * @return array
 */
function aisfw_report_schedules( $s ) {
	if ( ! isset( $s['aisfw_6h'] ) ) {
		$s['aisfw_6h'] = array(
			'interval' => 6 * HOUR_IN_SECONDS,
			'display'  => __( 'Every 6 hours', 'wrb-ai-search-visibility' ),
		);
	}
	return $s;
}
