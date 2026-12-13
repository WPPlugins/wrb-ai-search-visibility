<?php
/**
 * AI crawler analytics with an adaptive, performance-safe logger.
 *
 * Two modes, chosen automatically:
 *  - Big stores (a persistent object cache is present): hits are counted in the
 *    object cache and flushed to the database every few minutes, so traffic
 *    spikes never hammer the database.
 *  - Small stores (no persistent cache): hits write straight to the stored
 *    tally. These sites are low-traffic by nature, so the writes are negligible.
 * A daily hard cap stops runaway growth either way.
 *
 * @package AI_Search_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AISFW_LOG_OPTION', 'aisfw_bot_log' );
define( 'AISFW_LOG_DAYS', 30 );
define( 'AISFW_LOG_GROUP', 'aisfw_bots' );
define( 'AISFW_LOG_DAILY_CAP', 50000 );

add_action( 'init', 'aisfw_log_bot', 1 );
/**
 * Record a front-end request from a known AI crawler.
 */
function aisfw_log_bot() {
	if ( is_admin() ) {
		return;
	}
	if ( ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}

	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	if ( '' === $ua ) {
		return;
	}

	$bot = aisfw_match_bot( $ua );
	if ( ! $bot ) {
		return;
	}

	// Confirm the crawler against the vendor's official IP ranges (fast, cached).
	$verified = function_exists( 'aisfw_verify_hit' ) && aisfw_verify_hit( $bot, aisfw_client_ip() );

	$today = gmdate( 'Y-m-d' );

	if ( wp_using_ext_object_cache() ) {
		// Light path: count in the object cache, flush later via cron.
		$key = aisfw_cache_key( $today, $bot );
		if ( false === wp_cache_incr( $key, 1, AISFW_LOG_GROUP ) ) {
			wp_cache_add( $key, 1, AISFW_LOG_GROUP, 0 );
		}
		if ( $verified ) {
			$vkey = aisfw_cache_key( $today, '__verified__' );
			if ( false === wp_cache_incr( $vkey, 1, AISFW_LOG_GROUP ) ) {
				wp_cache_add( $vkey, 1, AISFW_LOG_GROUP, 0 );
			}
		}
		aisfw_ensure_flush_scheduled();
		return;
	}

	// Small-site path: write straight to the tally.
	$counts = array( $bot => 1 );
	if ( $verified ) {
		$counts['__verified__'] = 1;
	}
	aisfw_record_hits( $counts, $today );
}

/**
 * Match a user-agent string to a known AI bot token.
 *
 * @param string $ua User-agent.
 * @return string Matched bot token, or '' if none.
 */
function aisfw_match_bot( $ua ) {
	foreach ( aisfw_ai_bots() as $bot ) {
		if ( false !== stripos( $ua, $bot ) ) {
			return $bot;
		}
	}
	return '';
}

/**
 * Object-cache key for a day + bot counter.
 *
 * @param string $date YYYY-MM-DD.
 * @param string $bot  Bot token.
 * @return string
 */
function aisfw_cache_key( $date, $bot ) {
	return $date . '|' . $bot;
}

/**
 * Merge a set of per-bot counts into the stored tally for a day.
 *
 * @param array  $counts bot => count.
 * @param string $date   YYYY-MM-DD.
 */
function aisfw_record_hits( $counts, $date ) {
	if ( empty( $counts ) ) {
		return;
	}

	$log = get_option( AISFW_LOG_OPTION, array() );
	if ( ! is_array( $log ) ) {
		$log = array();
	}
	if ( ! isset( $log[ $date ] ) || ! is_array( $log[ $date ] ) ) {
		$log[ $date ] = array();
	}

	// Daily hard cap: once a day is huge, we have enough signal — stop growing.
	$day_total = array_sum( $log[ $date ] );
	if ( $day_total >= AISFW_LOG_DAILY_CAP ) {
		return;
	}

	foreach ( $counts as $bot => $n ) {
		$log[ $date ][ $bot ] = isset( $log[ $date ][ $bot ] ) ? ( (int) $log[ $date ][ $bot ] + (int) $n ) : (int) $n;
	}

	// Prune anything older than the retention window.
	$cutoff = gmdate( 'Y-m-d', time() - ( AISFW_LOG_DAYS * DAY_IN_SECONDS ) );
	foreach ( array_keys( $log ) as $day ) {
		if ( $day < $cutoff ) {
			unset( $log[ $day ] );
		}
	}

	update_option( AISFW_LOG_OPTION, $log, false );
}

/* -------------------------------------------------------------------------
 * Cron flush (light path)
 * ---------------------------------------------------------------------- */

add_action( 'aisfw_flush_log', 'aisfw_flush_log' );
/**
 * Move counts accumulated in the object cache into the stored tally.
 * Reads today + yesterday for each known bot, then resets those counters.
 */
function aisfw_flush_log() {
	if ( ! wp_using_ext_object_cache() ) {
		return;
	}

	$days = array( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), gmdate( 'Y-m-d' ) );
	$keys = array_merge( aisfw_ai_bots(), array( '__verified__' ) );
	foreach ( $days as $date ) {
		$counts = array();
		foreach ( $keys as $bot ) {
			$key = aisfw_cache_key( $date, $bot );
			$n   = (int) wp_cache_get( $key, AISFW_LOG_GROUP );
			if ( $n > 0 ) {
				$counts[ $bot ] = $n;
				wp_cache_delete( $key, AISFW_LOG_GROUP );
			}
		}
		if ( ! empty( $counts ) ) {
			aisfw_record_hits( $counts, $date );
		}
	}
}

/**
 * Make sure the 5-minute flush event is scheduled.
 */
function aisfw_ensure_flush_scheduled() {
	if ( ! wp_next_scheduled( 'aisfw_flush_log' ) ) {
		wp_schedule_event( time() + 300, 'aisfw_5min', 'aisfw_flush_log' );
	}
}

add_filter( 'cron_schedules', 'aisfw_cron_schedule' ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected
/**
 * Register a 5-minute cron interval.
 *
 * @param array $s Schedules.
 * @return array
 */
function aisfw_cron_schedule( $s ) {
	$s['aisfw_5min'] = array(
		'interval' => 300,
		'display'  => __( 'Every 5 minutes (AI Search)', 'wrb-ai-search-visibility' ),
	);
	return $s;
}

/* -------------------------------------------------------------------------
 * Reads for the dashboard
 * ---------------------------------------------------------------------- */

/**
 * Totals per bot over the last N days, plus a grand total.
 *
 * @param int $days Days to include.
 * @return array { bots: array(bot=>count) desc, total: int, days: int }
 */
function aisfw_bot_totals( $days = AISFW_LOG_DAYS ) {
	$log    = aisfw_log_data();
	$cutoff   = gmdate( 'Y-m-d', time() - ( (int) $days * DAY_IN_SECONDS ) );
	$bots     = array();
	$total    = 0;
	$verified = 0;

	foreach ( $log as $day => $counts ) {
		if ( $day < $cutoff || ! is_array( $counts ) ) {
			continue;
		}
		foreach ( $counts as $bot => $n ) {
			if ( '__verified__' === $bot ) {
				$verified += (int) $n;
				continue;
			}
			$bots[ $bot ] = isset( $bots[ $bot ] ) ? ( $bots[ $bot ] + (int) $n ) : (int) $n;
			$total       += (int) $n;
		}
	}

	arsort( $bots );
	return array(
		'bots'     => $bots,
		'total'    => $total,
		'verified' => $verified,
		'days'     => (int) $days,
	);
}

/**
 * Daily totals for the last N days, zero-filled and date-ordered.
 *
 * @param int $days Days.
 * @return array date(Y-m-d) => int
 */
function aisfw_bot_daily( $days = 14 ) {
	$log = aisfw_log_data();
	$out = array();
	for ( $i = $days - 1; $i >= 0; $i-- ) {
		$date         = gmdate( 'Y-m-d', time() - ( $i * DAY_IN_SECONDS ) );
		$sum = 0;
		if ( isset( $log[ $date ] ) && is_array( $log[ $date ] ) ) {
			foreach ( $log[ $date ] as $bot => $n ) {
				if ( '__verified__' !== $bot ) {
					$sum += (int) $n;
				}
			}
		}
		$out[ $date ] = $sum;
	}
	return $out;
}

/**
 * Read the stored tally, flushing the object cache first so the view is fresh.
 *
 * @return array
 */
function aisfw_log_data() {
	aisfw_flush_log();
	$log = get_option( AISFW_LOG_OPTION, array() );
	return is_array( $log ) ? $log : array();
}

/* -------------------------------------------------------------------------
 * Cache control — keep the AI endpoints (and AI-bot page hits) out of
 * full-page cache (SiteGround SuperCacher, WP Rocket, W3TC, WP Super Cache,
 * LiteSpeed) so crawls are actually counted instead of served from cache.
 * ---------------------------------------------------------------------- */

add_filter( 'sg_cachepress_exclude_urls', 'aisfw_cache_exclude_urls' );
add_filter( 'rocket_cache_reject_uri', 'aisfw_cache_exclude_urls' );
add_filter( 'w3tc_pgcache_reject_uri', 'aisfw_cache_exclude_urls' );
/**
 * Add our always-dynamic AI endpoints to a cache plugin's URL exclusion list.
 *
 * @param array $urls Existing exclusions.
 * @return array
 */
function aisfw_cache_exclude_urls( $urls ) {
	$urls   = is_array( $urls ) ? $urls : array();
	$urls[] = '/llms.txt';
	$urls[] = '/llms-full.txt';
	return $urls;
}

add_action( 'template_redirect', 'aisfw_cache_bypass', 0 );
/**
 * Mark the response uncacheable for our AI endpoints and for AI-bot requests,
 * so page caches do not hide these hits from the crawler log. Best-effort:
 * a page already sitting in cache is still served from cache until it expires.
 */
function aisfw_cache_bypass() {
	$is_endpoint = get_query_var( 'aisfw_llms' ) || 'md' === get_query_var( 'aisfw' );
	$ua          = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	$is_bot      = ( '' !== $ua && function_exists( 'aisfw_match_bot' ) && aisfw_match_bot( $ua ) );

	if ( ! $is_endpoint && ! $is_bot ) {
		return;
	}
	// DONOTCACHEPAGE / DONOTCACHEOBJECT are the de-facto standard constants that
	// caching plugins (WP Super Cache, W3TC, WP Rocket, Batcache, etc.) honour to
	// skip caching a request. They are defined by convention without a prefix.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard cache-plugin constant.
	}
	if ( ! defined( 'DONOTCACHEOBJECT' ) ) {
		define( 'DONOTCACHEOBJECT', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard cache-plugin constant.
	}
	// LiteSpeed Cache explicit no-cache tag (LiteSpeed's own documented hook name).
	do_action( 'litespeed_control_set_nocache', 'AI Search Visibility: countable crawl' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed integration hook.
	if ( ! headers_sent() ) {
		nocache_headers();
	}
}
