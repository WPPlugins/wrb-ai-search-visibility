<?php
/**
 * Verify that a claimed AI crawler is genuine, using each vendor's OFFICIAL
 * published IP ranges. A spoofed "GPTBot" from a non-OpenAI IP is flagged
 * unverified. This runs as a fast in-memory CIDR check on the request.
 *
 * The IP ranges are BUNDLED WITH THE PLUGIN (see includes/data/ip-ranges.php)
 * and refreshed when a plugin update is released. The plugin makes NO outbound
 * network request to verify crawlers: nothing about the site, its pages, its
 * server, or its visitors is ever sent to any third party.
 *
 * Crawlers without a bundled list are counted but left "unconfirmed" (never
 * marked fake).
 *
 * @package AI_Search_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Legacy option name (pre-1.6.12 cached fetched ranges). Kept so uninstall and
// the upgrade cleanup below can remove any leftover value from older installs.
define( 'AISFW_IP_OPTION', 'aisfw_ip_ranges' );

/**
 * Official source lists the bundled ranges are built from, grouped by company.
 * The company key must match aisfw_bot_company() output. This is documentation
 * / attribution only — the plugin does NOT fetch these at runtime; the ranges
 * ship in includes/data/ip-ranges.php and are refreshed at release time.
 *
 * @return array company => array of source URLs
 */
function aisfw_ip_sources() {
	return apply_filters(
		'aisfw_ip_sources',
		array(
			'OpenAI (ChatGPT)'   => array(
				'https://openai.com/gptbot.json',
				'https://openai.com/searchbot.json',
				'https://openai.com/chatgpt-user.json',
			),
			'Anthropic (Claude)' => array(
				'https://claude.com/crawling/bots.json',
			),
		)
	);
}

/**
 * Load the bundled CIDR ranges that ship with the plugin.
 *
 * @return array company => array of CIDR strings
 */
function aisfw_ip_ranges_data() {
	static $ranges = null;
	if ( null !== $ranges ) {
		return $ranges;
	}
	$file   = AISFW_DIR . 'includes/data/ip-ranges.php';
	$loaded = is_readable( $file ) ? include $file : array();
	$ranges = is_array( $loaded ) ? $loaded : array();

	// Allow site owners to extend/override the bundled ranges without any
	// network calls (e.g. to add another vendor's published CIDRs).
	$ranges = apply_filters( 'aisfw_ip_ranges', $ranges );
	return is_array( $ranges ) ? $ranges : array();
}

/**
 * Remove any scheduled jobs left behind by pre-1.6.12 installs, which used to
 * fetch the IP lists daily. On current installs there is nothing to clear.
 */
function aisfw_cleanup_legacy_verify_cron() {
	foreach ( array( 'aisfw_verify_refresh', 'aisfw_verify_refresh_once' ) as $hook ) {
		if ( wp_next_scheduled( $hook ) ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
	if ( false !== get_option( AISFW_IP_OPTION, false ) ) {
		delete_option( AISFW_IP_OPTION );
	}
}
add_action( 'init', 'aisfw_cleanup_legacy_verify_cron', 99 );

/**
 * The real client IP for crawler verification.
 *
 * Only REMOTE_ADDR is used. Forwarded headers such as X-Forwarded-For or
 * CF-Connecting-IP are set by the client and can be spoofed, which would let a
 * visitor claim an official crawler's IP and be cached as "verified". Since we
 * cannot know here whether the site actually sits behind a trusted proxy, we
 * rely on the real TCP connection IP, which cannot be forged.
 *
 * @return string
 */
function aisfw_client_ip() {
	if ( empty( $_SERVER['REMOTE_ADDR'] ) ) {
		return '';
	}
	$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
}

/**
 * Is this hit a genuine crawler for its claimed engine? Cached per IP+company.
 *
 * @param string $bot Matched bot token.
 * @param string $ip  Client IP.
 * @return bool True only when confirmed against the vendor's official ranges.
 */
function aisfw_verify_hit( $bot, $ip ) {
	if ( '' === $ip ) {
		return false;
	}
	$company = function_exists( 'aisfw_bot_company' ) ? aisfw_bot_company( $bot ) : '';
	$ranges  = aisfw_ip_ranges_data();
	if ( ! is_array( $ranges ) || empty( $ranges[ $company ] ) ) {
		return false; // No official list for this engine (yet) — cannot confirm.
	}

	$cache_key = 'aisfw_vrf_' . md5( $company . '|' . $ip );
	$cached    = get_transient( $cache_key );
	if ( '1' === $cached ) {
		return true;
	}
	if ( '0' === $cached ) {
		return false;
	}

	$ok = false;
	foreach ( $ranges[ $company ] as $cidr ) {
		if ( aisfw_ip_in_cidr( $ip, $cidr ) ) {
			$ok = true;
			break;
		}
	}
	set_transient( $cache_key, $ok ? '1' : '0', 7 * DAY_IN_SECONDS );
	return $ok;
}

/**
 * CIDR membership test for IPv4 and IPv6.
 *
 * @param string $ip   IP address.
 * @param string $cidr CIDR, e.g. 1.2.3.0/24 or 2600:abc::/32.
 * @return bool
 */
function aisfw_ip_in_cidr( $ip, $cidr ) {
	if ( false === strpos( $cidr, '/' ) ) {
		return $ip === $cidr;
	}
	list( $subnet, $bits ) = explode( '/', $cidr, 2 );
	$bits = (int) $bits;

	$ip_bin  = @inet_pton( $ip );
	$net_bin = @inet_pton( $subnet );
	if ( false === $ip_bin || false === $net_bin || strlen( $ip_bin ) !== strlen( $net_bin ) ) {
		return false; // family mismatch or invalid.
	}

	$bytes = (int) floor( $bits / 8 );
	$rem   = $bits % 8;

	if ( $bytes > 0 && 0 !== substr_compare( $ip_bin, $net_bin, 0, $bytes ) ) {
		return false;
	}
	if ( $rem > 0 ) {
		$mask    = chr( 0xff << ( 8 - $rem ) & 0xff );
		$ip_byte = ord( $ip_bin[ $bytes ] ) & ord( $mask );
		$nt_byte = ord( $net_bin[ $bytes ] ) & ord( $mask );
		if ( $ip_byte !== $nt_byte ) {
			return false;
		}
	}
	return true;
}
