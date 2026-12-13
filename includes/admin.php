<?php
/**
 * Admin dashboard (Write Rank Build look) + settings.
 *
 * @package AI_Search_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is the WRB Blog Post Optimizer (and its hub menu) present?
 *
 * @return bool
 */
function aisfw_wrb_hub() {
	return function_exists( 'wrbc_hub_url' );
}

add_action( 'admin_menu', 'aisfw_admin_menu', 99 );
/**
 * Register the admin menu. Nest under the Write Rank Build hub when present.
 */
function aisfw_admin_menu() {
	if ( aisfw_wrb_hub() && ! aisfw_whitelabel() ) {
		add_submenu_page( 'wrb-hub', __( 'AI Search', 'wrb-ai-search-visibility' ), __( 'AI Search', 'wrb-ai-search-visibility' ), 'manage_options', 'aisfw', 'aisfw_admin_page' );
		return;
	}
	add_menu_page( __( 'AI Search', 'wrb-ai-search-visibility' ), __( 'AI Search', 'wrb-ai-search-visibility' ), 'manage_options', 'aisfw', 'aisfw_admin_page', 'dashicons-search', 58 );
}

/* -------------------------------------------------------------------------
 * "Enjoying the plugin? Leave a review" nudge — shown on the dashboard once the
 * plugin has been installed for about a week. Branded (.org) build only.
 * ---------------------------------------------------------------------- */

add_action( 'admin_init', 'aisfw_review_init' );
/**
 * Record the install time and handle the review prompt's dismiss/snooze links.
 */
function aisfw_review_init() {
	if ( ! get_option( 'aisfw_since' ) ) {
		add_option( 'aisfw_since', time(), '', false );
	}
	if ( empty( $_GET['aisfw_review'] ) || ! is_user_logged_in() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below before any change.
		return;
	}
	$nonce = isset( $_GET['_aisfwrev'] ) ? sanitize_text_field( wp_unslash( $_GET['_aisfwrev'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'aisfw_review' ) ) {
		return;
	}
	$act = sanitize_key( wp_unslash( $_GET['aisfw_review'] ) );
	$uid = get_current_user_id();
	if ( 'later' === $act ) {
		update_user_meta( $uid, 'aisfw_review_snooze', time() + 14 * DAY_IN_SECONDS );
	} else {
		update_user_meta( $uid, 'aisfw_review_off', 1 ); // "done" or "dismiss" — stop asking for good.
	}
	wp_safe_redirect( remove_query_arg( array( 'aisfw_review', '_aisfwrev' ) ) );
	exit;
}

/**
 * Should the review prompt show to the current user?
 *
 * @return bool
 */
function aisfw_review_due() {
	if ( aisfw_whitelabel() ) {
		return false; // No public listing for the white-label build.
	}
	$uid = get_current_user_id();
	if ( ! $uid ) {
		return false;
	}
	// Admin preview: append ?aisfwrev_preview=1 to the dashboard URL to see it anytime.
	if ( current_user_can( 'manage_options' ) && isset( $_GET['aisfwrev_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview flag.
		return true;
	}
	if ( get_user_meta( $uid, 'aisfw_review_off', true ) ) {
		return false;
	}
	$snooze = (int) get_user_meta( $uid, 'aisfw_review_snooze', true );
	if ( $snooze && time() < $snooze ) {
		return false;
	}
	// Only after it has been running for about a week.
	return ( time() - (int) get_option( 'aisfw_since', time() ) ) >= 7 * DAY_IN_SECONDS;
}

/**
 * Render the review prompt card (sits below the header on the dashboard).
 */
function aisfw_review_card() {
	if ( ! aisfw_review_due() ) {
		return;
	}
	$nonce  = wp_create_nonce( 'aisfw_review' );
	$later  = esc_url( add_query_arg( array( 'aisfw_review' => 'later', '_aisfwrev' => $nonce ) ) );
	$done   = esc_url( add_query_arg( array( 'aisfw_review' => 'done', '_aisfwrev' => $nonce ) ) );
	$review = 'https://wordpress.org/support/plugin/wrb-ai-search-visibility/reviews/#new-post';
	?>
	<div class="aisfw-review">
		<div class="aisfw-review-ic">&#9733;</div>
		<div class="aisfw-review-body">
			<h3><?php esc_html_e( 'Enjoying AI Search Visibility?', 'wrb-ai-search-visibility' ); ?></h3>
			<p><?php esc_html_e( 'You\'ve had it running for about a week now — thank you! A quick rating helps other site owners find the plugin and keeps us building new features. It takes about thirty seconds, and it means a lot.', 'wrb-ai-search-visibility' ); ?></p>
			<div class="aisfw-review-actions">
				<a class="aisfw-review-btn" href="<?php echo esc_url( $review ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Leave a quick review', 'wrb-ai-search-visibility' ); ?></a>
				<a class="aisfw-review-link" href="<?php echo $later; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url above. ?>"><?php esc_html_e( 'Maybe later', 'wrb-ai-search-visibility' ); ?></a>
				<a class="aisfw-review-link" href="<?php echo $done; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url above. ?>"><?php esc_html_e( 'I already did', 'wrb-ai-search-visibility' ); ?></a>
			</div>
		</div>
		<a class="aisfw-review-x" href="<?php echo $done; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url above. ?>" aria-label="<?php esc_attr_e( 'Dismiss', 'wrb-ai-search-visibility' ); ?>">&times;</a>
	</div>
	<?php
}

add_action( 'admin_init', 'aisfw_register_settings' );
/**
 * Register settings; refresh rewrite rules after a save.
 */
function aisfw_register_settings() {
	register_setting( 'aisfw_group', AISFW_OPTION, 'aisfw_sanitize' );
	if ( isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		aisfw_add_rewrite();
		flush_rewrite_rules();
		delete_transient( 'aisfw_llms_check' );
	}
}

/**
 * Sanitize settings input.
 *
 * @param mixed $input Raw input.
 * @return array
 */
function aisfw_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	$out   = aisfw_defaults();

	$out['llms_enabled']     = empty( $input['llms_enabled'] ) ? 0 : 1;
	$out['md_enabled']       = empty( $input['md_enabled'] ) ? 0 : 1;
	// Pages and posts are now always included automatically (noindex items are skipped).
	$out['include_pages']    = 1;
	$out['include_posts']    = 1;
	$out['product_limit']    = isset( $input['product_limit'] ) ? max( 1, min( 5000, (int) $input['product_limit'] ) ) : 500;
	$out['site_description'] = isset( $input['site_description'] ) ? sanitize_text_field( $input['site_description'] ) : '';

	$bots = isset( $input['bots_enabled'] ) ? (string) $input['bots_enabled'] : '1';
	if ( 'block' === $bots ) {
		$out['bots_enabled'] = 'block';
	} else {
		$out['bots_enabled'] = ( '0' === $bots ) ? 0 : 1;
	}

	$out['share_stats'] = empty( $input['share_stats'] ) ? 0 : 1;
	if ( function_exists( 'aisfw_sync_report_schedule' ) ) {
		aisfw_sync_report_schedule( (bool) $out['share_stats'] );
	}

	return $out;
}

add_action( 'admin_enqueue_scripts', 'aisfw_admin_assets' );
/**
 * Enqueue the admin stylesheet on our page only.
 *
 * @param string $hook Current page hook.
 */
function aisfw_admin_assets( $hook ) {
	if ( false === strpos( (string) $hook, 'aisfw' ) ) {
		return;
	}
	wp_enqueue_style( 'aisfw-admin', AISFW_URL . 'assets/admin.css', array(), AISFW_VER );
	wp_enqueue_script( 'aisfw-admin', AISFW_URL . 'assets/admin.js', array(), AISFW_VER, true );
	wp_localize_script(
		'aisfw-admin',
		'aisfwLive',
		array(
			'url'   => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'aisfw_live' ),
		)
	);
}

add_action( 'wp_ajax_aisfw_live', 'aisfw_ajax_live' );
/**
 * Live data endpoint for the dashboard (today + 30-day totals, by engine).
 */
function aisfw_ajax_live() {
	if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'aisfw_live', 'nonce', false ) ) {
		wp_send_json_error();
	}
	$daily   = aisfw_bot_daily( 14 );
	$today   = (int) end( $daily );
	$totals  = aisfw_bot_totals( 30 );
	$company = aisfw_company_totals( 30 );
	wp_send_json_success(
		array(
			'today'     => $today,
			'total30'   => (int) $totals['total'],
			'daily'     => array_values( $daily ),
			'companies' => $company['companies'],
		)
	);
}

/**
 * Tooltip helper — a small info dot with a plain-language explainer.
 *
 * @param string $text Explainer text.
 * @return string
 */
function aisfw_tip( $text ) {
	return '<span class="aisfw-info" tabindex="0" aria-label="' . esc_attr( $text ) . '">i<span class="aisfw-tip">' . esc_html( $text ) . '</span></span>';
}

/**
 * Render the dashboard.
 */
function aisfw_admin_page() {
	$opts       = aisfw_opts();
	$has_woo    = aisfw_has_woo();
	$product_ct = $has_woo ? aisfw_count_products() : 0;
	$page_ct    = (int) ( wp_count_posts( 'page' )->publish ?? 0 );
	$post_ct    = (int) ( wp_count_posts( 'post' )->publish ?? 0 );
	$catalog_ct = $product_ct + $page_ct + $post_ct;

	// Plain-language breakdown for the catalog tile tooltip.
	$parts = array();
	if ( $has_woo && $product_ct > 0 ) {
		$parts[] = $product_ct . ' ' . _n( 'product', 'products', $product_ct, 'wrb-ai-search-visibility' );
	}
	$parts[]        = $page_ct . ' ' . _n( 'page', 'pages', $page_ct, 'wrb-ai-search-visibility' );
	$parts[]        = $post_ct . ' ' . _n( 'post', 'posts', $post_ct, 'wrb-ai-search-visibility' );
	$catalog_break  = implode( ', ', $parts );

	// Which other SEO plugins (that can also output llms.txt) are active?
	$rivals = array();
	if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
		$rivals[] = 'Rank Math';
	}
	if ( defined( 'WPSEO_VERSION' ) ) {
		$rivals[] = 'Yoast SEO';
	}
	if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
		$rivals[] = 'All in One SEO';
	}
	if ( defined( 'SEOPRESS_VERSION' ) ) {
		$rivals[] = 'SEOPress';
	}

	$llms_url   = home_url( '/llms.txt' );
	$full_url   = home_url( '/llms-full.txt' );

	$force_check = ( isset( $_GET['aisfw_recheck'], $_GET['_aisfwnonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_aisfwnonce'] ) ), 'aisfw_recheck' ) );
	$llms_state  = $opts['llms_enabled'] ? aisfw_detect_existing_llms( $force_check ) : array( 'state' => 'off', 'detail' => '' );
	$recheck_url = wp_nonce_url( add_query_arg( array( 'page' => 'aisfw', 'aisfw_recheck' => 1 ), admin_url( 'admin.php' ) ), 'aisfw_recheck', '_aisfwnonce' );

	$totals   = aisfw_bot_totals( 30 );
	$daily    = aisfw_bot_daily( 14 );
	$company  = aisfw_company_totals( 30 );
	$welcomed = aisfw_welcomed_summary();
	$topbot   = ! empty( $company['companies'] ) ? (string) key( $company['companies'] ) : '—';
	$today    = (int) end( $daily );
	$verified = isset( $totals['verified'] ) ? (int) $totals['verified'] : 0;
	$avg      = round( $totals['total'] / 30 );
	$topshare = ( $totals['total'] > 0 && ! empty( $company['companies'] ) ) ? round( ( max( $company['companies'] ) / $totals['total'] ) * 100 ) : 0;
	?>
	<div class="wrap aisfw">
		<hr class="wp-header-end" />

		<div class="aisfw-hero">
			<div class="aisfw-logo">
				<svg width="30" height="30" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke="#fff" stroke-width="2"/><path d="M16.5 16.5 21 21" stroke="#fff" stroke-width="2" stroke-linecap="round"/><path d="M11 7.5l.9 2.1 2.1.9-2.1.9-.9 2.1-.9-2.1L8 10.5l2.1-.9z" fill="#fff"/></svg>
			</div>
			<div class="aisfw-hero-text">
				<h1><?php esc_html_e( 'AI Search Visibility', 'wrb-ai-search-visibility' ); ?></h1>
				<p><?php esc_html_e( 'Help ChatGPT, Perplexity, Google AI and Claude find, read and quote your site correctly.', 'wrb-ai-search-visibility' ); ?></p>
			</div>
			<div class="aisfw-hero-right">
				<span class="aisfw-pill aisfw-livepill"><span class="aisfw-live-dot"></span> <?php esc_html_e( 'Live', 'wrb-ai-search-visibility' ); ?></span>
				<span class="aisfw-pill"><strong class="n" data-count="<?php echo (int) $welcomed['engines']; ?>"><?php echo (int) $welcomed['engines']; ?></strong> <?php esc_html_e( 'AI engines welcomed', 'wrb-ai-search-visibility' ); ?></span>
			</div>
		</div>

		<?php
		// Only warn about a competing llms.txt when we actually detect one being
		// served — not merely because another SEO plugin is installed. This keeps
		// the dashboard quiet once the owner has turned theirs off and the live
		// /llms.txt is ours.
		if ( $opts['llms_enabled'] && 'file' === $llms_state['state'] ) :
			?>
			<div class="aisfw-panel aisfw-warn">
				<h3><?php esc_html_e( 'A static llms.txt file exists in your site root', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'llms.txt is a simple file at your site root that tells AI engines what your site is about. Only one can be live at a time.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h3>
				<p class="aisfw-psub" style="margin-bottom:10px"><?php echo esc_html( $llms_state['detail'] ); ?></p>
				<p style="margin:0 0 12px"><?php esc_html_e( 'Rename or delete that file so AI Search can publish a live catalog — kept up to date automatically, with your product price, stock, variations and reviews on WooCommerce — then re-check.', 'wrb-ai-search-visibility' ); ?></p>
				<a href="<?php echo esc_url( $recheck_url ); ?>" class="aisfw-btn ghost"><?php esc_html_e( 'Re-check now', 'wrb-ai-search-visibility' ); ?></a>
			</div>
		<?php elseif ( $opts['llms_enabled'] && 'other' === $llms_state['state'] ) : ?>
			<div class="aisfw-panel aisfw-warn">
				<h3><?php esc_html_e( 'Another llms.txt is being served right now', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'When we request /llms.txt on your own site, we still get a version that was not generated by AI Search Visibility.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h3>
				<?php if ( ! empty( $rivals ) ) : ?>
					<p style="margin:0 0 8px"><?php echo esc_html( sprintf( /* translators: %s plugin name(s) */ __( 'This is usually %s publishing its own llms.txt. Turn llms.txt off there so AI Search Visibility is the single source.', 'wrb-ai-search-visibility' ), implode( ', ', $rivals ) ) ); ?></p>
				<?php else : ?>
					<p style="margin:0 0 8px"><?php esc_html_e( 'Another plugin or a static file is publishing llms.txt. Turn it off there so AI Search Visibility is the single source.', 'wrb-ai-search-visibility' ); ?></p>
				<?php endif; ?>
				<p class="aisfw-psub" style="margin:0 0 12px"><?php esc_html_e( 'Already turned it off? A cached copy can linger. Clear your page/CDN cache (SiteGround, Cloudflare, WP Rocket, etc.), then re-check. Ours stays fresh automatically and adds live WooCommerce data a basic llms.txt leaves out.', 'wrb-ai-search-visibility' ); ?></p>
				<a href="<?php echo esc_url( $recheck_url ); ?>" class="aisfw-btn ghost"><?php esc_html_e( 'Re-check now', 'wrb-ai-search-visibility' ); ?></a>
			</div>
		<?php endif; ?>

		<?php aisfw_review_card(); ?>

		<!-- STAT TILES -->
		<div class="aisfw-stats">
			<div class="aisfw-stat">
				<div class="ic">&#128269;</div>
				<div class="n" data-count="<?php echo (int) $totals['total']; ?>"><?php echo esc_html( number_format_i18n( $totals['total'] ) ); ?></div>
				<?php if ( $verified > 0 ) : ?><div class="aisfw-sub"><span class="aisfw-vdot"></span><?php echo esc_html( sprintf( /* translators: %s count */ __( '%s verified', 'wrb-ai-search-visibility' ), number_format_i18n( $verified ) ) ); ?></div><?php endif; ?>
				<div class="l"><?php esc_html_e( 'AI visits · at your origin', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'AI crawler visits in the last 30 days, measured on your own server. Pages served from a CDN cache are not counted here — Pro adds your CDN\'s numbers. "Verified" means we confirmed the crawler against the AI company\'s official IP list (so spoofed bots do not count).', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			</div>
			<div class="aisfw-stat aisfw-stat-live">
				<div class="ic">&#128308;</div>
				<div class="n" id="aisfwToday" data-count="<?php echo (int) $today; ?>"><?php echo esc_html( number_format_i18n( $today ) ); ?></div>
				<div class="l"><span class="aisfw-live-dot"></span> <?php esc_html_e( 'Visits today (live)', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'AI crawler visits so far today. This updates on its own as new crawls come in while you watch.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			</div>
			<div class="aisfw-stat aisfw-stat-accent">
				<div class="ic">&#129302;</div>
				<div class="n" data-count="<?php echo (int) $welcomed['engines']; ?>"><?php echo (int) $welcomed['engines']; ?></div>
				<div class="l"><?php esc_html_e( 'AI engines welcomed', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'How many distinct AI companies we invite — OpenAI (ChatGPT), Anthropic (Claude), Perplexity, Google (Gemini), Grok, Meta and more. Most plugins cover only a handful.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			</div>
			<div class="aisfw-stat">
				<div class="ic">&#128225;</div>
				<div class="n" data-count="<?php echo (int) $welcomed['crawlers']; ?>"><?php echo (int) $welcomed['crawlers']; ?></div>
				<div class="l"><?php esc_html_e( 'AI crawlers welcomed', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'The individual crawler bots across those engines (one engine often runs several — ChatGPT alone uses three). These are the exact bots we welcome in robots.txt.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			</div>
			<div class="aisfw-stat">
				<div class="ic">&#128200;</div>
				<div class="n"><span data-count="<?php echo (int) $topshare; ?>"><?php echo (int) $topshare; ?></span>%</div>
				<div class="l"><?php echo esc_html( sprintf( /* translators: %s engine */ __( '%s share of crawls', 'wrb-ai-search-visibility' ), $topbot ) ); ?> <?php echo aisfw_tip( __( 'The share of all AI crawling that comes from your most active engine. A healthy mix across engines is ideal.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			</div>
			<div class="aisfw-stat">
				<div class="ic">&#128722;</div>
				<div class="n" data-count="<?php echo (int) $catalog_ct; ?>"><?php echo esc_html( number_format_i18n( $catalog_ct ) ); ?></div>
				<div class="l"><?php esc_html_e( 'Items in your AI catalog', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( sprintf( /* translators: %s breakdown like "12 products, 8 pages, 40 posts" */ __( 'Everything in your llms.txt: %s. Pages and posts are always included; products too on WooCommerce. Anything set to noindex is skipped.', 'wrb-ai-search-visibility' ), $catalog_break ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			</div>
		</div>

		<!-- CRAWLER ACTIVITY -->
		<div class="aisfw-sec"><h2><?php esc_html_e( 'AI crawler activity', 'wrb-ai-search-visibility' ); ?></h2><span class="aisfw-live-badge"><span class="aisfw-live-dot"></span> <?php esc_html_e( 'Live', 'wrb-ai-search-visibility' ); ?></span><span class="aisfw-sline"></span></div>
		<div class="aisfw-cols">
			<div class="aisfw-panel">
				<h3><?php esc_html_e( 'Visits over the last 14 days', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'Each bar is one day. Taller bars mean AI engines crawled your site more that day. A steady or rising trend is what you want.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h3>
				<?php echo aisfw_bar_chart( $daily ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built SVG. ?>
			</div>
			<div class="aisfw-panel">
				<h3><?php esc_html_e( 'Share by AI engine (30 days)', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'Which AI engines crawl you most. If one you care about (say ChatGPT) is missing, welcoming AI crawlers in Settings helps.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h3>
				<?php echo aisfw_donut( $company['companies'], $totals['total'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built SVG + escaped labels. ?>
			</div>
		</div>

		<!-- SETUP + SETTINGS -->
		<div class="aisfw-sec"><h2><?php esc_html_e( 'Setup', 'wrb-ai-search-visibility' ); ?></h2><span class="aisfw-sline"></span></div>
		<div class="aisfw-cols">
			<div class="aisfw-panel">
				<h3><?php esc_html_e( 'Your AI-ready checklist', 'wrb-ai-search-visibility' ); ?></h3>
				<?php
				aisfw_checklist_row( (bool) $opts['llms_enabled'], __( 'Catalog published at /llms.txt', 'wrb-ai-search-visibility' ), __( 'A clean, AI-readable index of your content — pages, posts and (on WooCommerce) products.', 'wrb-ai-search-visibility' ) );
				aisfw_checklist_row( (bool) $opts['md_enabled'], __( 'Clean markdown versions on', 'wrb-ai-search-visibility' ), __( 'AI crawlers get the facts of each product/page without your theme, menus or scripts.', 'wrb-ai-search-visibility' ) );
				aisfw_checklist_row( (bool) $opts['bots_enabled'] && 'block' !== $opts['bots_enabled'], __( 'AI crawlers welcomed', 'wrb-ai-search-visibility' ), __( 'Your robots.txt explicitly invites AI engines so they are allowed to read and cite you.', 'wrb-ai-search-visibility' ) );
				aisfw_checklist_row(
					$catalog_ct > 0,
					__( 'Your content is in the catalog', 'wrb-ai-search-visibility' ),
					$has_woo
						? __( 'Pages, posts and products are flowing in — with live price, stock, variations and reviews on products.', 'wrb-ai-search-visibility' )
						: __( 'Your pages and posts are flowing into the catalog. Add WooCommerce and products join automatically.', 'wrb-ai-search-visibility' )
				);
				?>
				<p style="margin:14px 0 0">
					<a href="<?php echo esc_url( $llms_url ); ?>" target="_blank" rel="noopener" class="aisfw-btn ghost"><?php esc_html_e( 'View llms.txt', 'wrb-ai-search-visibility' ); ?></a>
					<a href="<?php echo esc_url( $full_url ); ?>" target="_blank" rel="noopener" class="aisfw-btn ghost"><?php esc_html_e( 'View full catalog', 'wrb-ai-search-visibility' ); ?></a>
				</p>
			</div>

			<div class="aisfw-panel">
				<h3><?php esc_html_e( 'Settings', 'wrb-ai-search-visibility' ); ?></h3>
				<form method="post" action="options.php">
					<?php settings_fields( 'aisfw_group' ); ?>

					<div class="aisfw-field">
						<div class="aisfw-crow"><input type="checkbox" name="<?php echo esc_attr( AISFW_OPTION ); ?>[llms_enabled]" value="1" <?php checked( $opts['llms_enabled'], 1 ); ?>>
						<span><?php esc_html_e( 'Publish the llms.txt catalog', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'Turns the /llms.txt file on or off. This is the main thing AI engines read.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></div>
						<div class="aisfw-crow"><input type="checkbox" name="<?php echo esc_attr( AISFW_OPTION ); ?>[md_enabled]" value="1" <?php checked( $opts['md_enabled'], 1 ); ?>>
						<span><?php esc_html_e( 'Serve clean markdown versions', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'Lets AI crawlers fetch a plain-text version of any product or page by adding ?aisfw=md to its URL.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></div>
					</div>

					<div class="aisfw-field">
						<label class="aisfw-flabel"><?php esc_html_e( 'AI crawlers', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'Adds rules to robots.txt for GPTBot, ClaudeBot, PerplexityBot, Google-Extended and others. "Welcome" is best if you want to show up in AI answers.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<select name="<?php echo esc_attr( AISFW_OPTION ); ?>[bots_enabled]">
							<option value="1" <?php selected( $opts['bots_enabled'], 1 ); ?>><?php esc_html_e( 'Welcome AI crawlers (recommended)', 'wrb-ai-search-visibility' ); ?></option>
							<option value="block" <?php selected( $opts['bots_enabled'], 'block' ); ?>><?php esc_html_e( 'Block AI crawlers', 'wrb-ai-search-visibility' ); ?></option>
							<option value="0" <?php selected( $opts['bots_enabled'], 0 ); ?>><?php esc_html_e( 'Do nothing (leave robots.txt alone)', 'wrb-ai-search-visibility' ); ?></option>
						</select>
					</div>

					<div class="aisfw-field">
						<p class="aisfw-help" style="margin-top:0"><?php esc_html_e( 'Your products, pages and posts are all included automatically. Anything you have set to "noindex" (hidden from search), plus cart, checkout and account pages, is left out for you — no setup needed.', 'wrb-ai-search-visibility' ); ?></p>
					</div>

					<?php if ( $has_woo ) : ?>
					<div class="aisfw-field">
						<label class="aisfw-flabel"><?php esc_html_e( 'Max products', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'Caps how many products are listed in the catalog. Handy for very large stores.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<input type="number" min="1" max="5000" name="<?php echo esc_attr( AISFW_OPTION ); ?>[product_limit]" value="<?php echo esc_attr( $opts['product_limit'] ); ?>">
					</div>
					<?php endif; ?>

					<div class="aisfw-field">
						<label class="aisfw-flabel"><?php esc_html_e( 'Site description', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'One line telling AI engines what your site is about (what you offer, write about, or sell). Leave blank and we use your site tagline.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<input type="text" name="<?php echo esc_attr( AISFW_OPTION ); ?>[site_description]" value="<?php echo esc_attr( $opts['site_description'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'description' ) ); ?>">
					</div>

					<div class="aisfw-field aisfw-consent">
						<label class="aisfw-flabel"><?php esc_html_e( 'Help the AI-crawler study', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'Optional and off by default. Shares anonymous numbers only — a random ID, your plugin version, whether WooCommerce is active, a rough product-count range, and which AI bots crawled you (including whether they fetched llms.txt). Never your domain, URLs, content or any customer data.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<div class="aisfw-crow"><input type="checkbox" name="<?php echo esc_attr( AISFW_OPTION ); ?>[share_stats]" value="1" <?php checked( $opts['share_stats'], 1 ); ?>>
						<span><?php echo aisfw_whitelabel() ? esc_html__( 'Share anonymous usage statistics to help improve this plugin and contribute to AI-crawler research. No personal or site-identifying data is sent.', 'wrb-ai-search-visibility' ) : esc_html__( 'Share anonymous crawler stats to power the public Write Rank Build study of how AI really uses llms.txt. No personal or site-identifying data is sent.', 'wrb-ai-search-visibility' ); ?><?php if ( ! aisfw_whitelabel() ) : ?> <a href="https://writerankbuild.com/the-ai-crawler-study/" target="_blank" rel="noopener"><?php esc_html_e( 'See the live study', 'wrb-ai-search-visibility' ); ?></a> &middot; <a href="https://writerankbuild.com/privacy-policy/" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy', 'wrb-ai-search-visibility' ); ?></a><?php endif; ?></span></div>
					</div>

					<p style="margin:8px 0 0"><button type="submit" class="aisfw-save"><?php esc_html_e( 'Save changes', 'wrb-ai-search-visibility' ); ?></button></p>
				</form>
			</div>
		</div>

		<!-- PRO + MORE -->
		<div class="aisfw-sec"><h2><?php esc_html_e( 'More', 'wrb-ai-search-visibility' ); ?></h2><span class="aisfw-sline"></span></div>
		<div class="aisfw-cols">
			<div class="aisfw-panel aisfw-pro">
				<h3><?php esc_html_e( 'Coming in Pro', 'wrb-ai-search-visibility' ); ?> <?php echo aisfw_tip( __( 'Paid add-on. The free dashboard above always stays free.', 'wrb-ai-search-visibility' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h3>
				<p style="margin:0" class="aisfw-psub"><?php esc_html_e( 'AI-optimized product and category descriptions, monitoring of what AI engines say about your products, CDN crawler analytics (e.g. Cloudflare) to capture cached hits, and one-click fixes.', 'wrb-ai-search-visibility' ); ?></p>
			</div>
			<?php aisfw_promo_card(); ?>
		</div>

		<div class="aisfw-foot">
			<span><?php echo esc_html( sprintf( /* translators: %s version */ __( 'AI Search Visibility v%s', 'wrb-ai-search-visibility' ), AISFW_VER ) ); ?></span>
<?php if ( ! aisfw_whitelabel() ) : ?><a href="https://writerankbuild.com/" target="_blank" rel="noopener"><?php esc_html_e( 'Write Rank Build', 'wrb-ai-search-visibility' ); ?></a><?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * One checklist row.
 *
 * @param bool   $done  Done state.
 * @param string $title Row title.
 * @param string $desc  Explainer.
 */
function aisfw_checklist_row( $done, $title, $desc ) {
	?>
	<div class="aisfw-step">
		<span class="aisfw-ck <?php echo $done ? 'done' : 'todo'; ?>"><?php echo $done ? '&#10003;' : '&#9679;'; ?></span>
		<div>
			<div class="aisfw-st-t"><?php echo esc_html( $title ); ?></div>
			<div class="aisfw-st-d"><?php echo esc_html( $desc ); ?></div>
		</div>
	</div>
	<?php
}

/**
 * Inline SVG bar chart from a date => value series.
 *
 * @param array $series YYYY-MM-DD => int.
 * @return string SVG markup.
 */
function aisfw_bar_chart( $series ) {
	if ( empty( $series ) || array_sum( $series ) <= 0 ) {
		return '<p class="aisfw-chart-empty">' . esc_html__( 'No visits yet — your chart fills in as AI engines crawl your site.', 'wrb-ai-search-visibility' ) . '</p>';
	}

	$vals = array_values( $series );
	$max  = max( 1, max( $vals ) );
	$n    = count( $series );
	$w    = 680;
	$h    = 180;
	$padb = 24;
	$padt = 8;
	$bw   = $w / $n;
	$i    = 0;

	$svg  = '<svg class="aisfw-chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="xMidYMid meet" role="img" aria-label="' . esc_attr__( 'AI crawler visits per day', 'wrb-ai-search-visibility' ) . '">';
	$svg .= '<defs><linearGradient id="aisfwGrad" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#E11D74"/><stop offset="100%" stop-color="#8E24AA"/></linearGradient></defs>';
	$svg .= '<line x1="0" y1="' . ( $h - $padb ) . '" x2="' . $w . '" y2="' . ( $h - $padb ) . '" stroke="#e6e6ea" stroke-width="1"/>';

	$label_every = (int) max( 1, ceil( $n / 7 ) );
	foreach ( $series as $date => $val ) {
		$bh = (int) round( ( $val / $max ) * ( $h - $padb - $padt ) );
		$x  = $i * $bw;
		$y  = $h - $padb - $bh;
		$rx = $x + ( $bw * 0.18 );
		$rw = $bw * 0.64;
		if ( $bh > 0 ) {
			$svg .= '<rect x="' . round( $rx, 1 ) . '" y="' . $y . '" width="' . round( $rw, 1 ) . '" height="' . $bh . '" rx="3" fill="url(#aisfwGrad)"><title>' . esc_html( $date . ': ' . $val ) . '</title></rect>';
		}
		if ( 0 === $i % $label_every || $i === $n - 1 ) {
			$day  = (int) substr( $date, 8, 2 );
			$svg .= '<text x="' . round( $x + $bw / 2, 1 ) . '" y="' . ( $h - 8 ) . '" font-size="11" fill="#9aa0a6" text-anchor="middle">' . esc_html( $day ) . '</text>';
		}
		$i++;
	}
	$svg .= '<text x="2" y="12" font-size="11" fill="#9aa0a6">' . esc_html__( 'peak ', 'wrb-ai-search-visibility' ) . esc_html( $max ) . '</text>';
	$svg .= '</svg>';
	return $svg;
}

/**
 * Donut chart of crawl share by engine, with a legend.
 *
 * @param array $companies name => count (desc).
 * @param int   $total     Grand total.
 * @return string SVG + legend markup.
 */
function aisfw_donut( $companies, $total ) {
	if ( $total <= 0 || empty( $companies ) ) {
		return '<p class="aisfw-chart-empty">' . esc_html__( 'No visits yet — the engine breakdown fills in as AI crawlers arrive.', 'wrb-ai-search-visibility' ) . '</p>';
	}

	$palette = array( '#E11D74', '#8E24AA', '#B5179E', '#F03AA0', '#6d28d9', '#c026d3', '#db2777' );
	$other   = '#d9c9e8';

	// Top 6 + Other.
	$slices = array();
	$i      = 0;
	$shown  = 0;
	foreach ( $companies as $name => $count ) {
		if ( $i < 6 ) {
			$slices[] = array( $name, $count, $palette[ $i % count( $palette ) ] );
			$shown   += $count;
			$i++;
		}
	}
	if ( $total > $shown ) {
		$slices[] = array( __( 'Other', 'wrb-ai-search-visibility' ), $total - $shown, $other );
	}

	$r   = 54;
	$cx  = 72;
	$cy  = 72;
	$circ = 2 * M_PI * $r;
	$off = 0;

	$svg = '<div class="aisfw-donut-wrap"><svg class="aisfw-donut" viewBox="0 0 144 144" role="img" aria-label="' . esc_attr__( 'Share of AI crawls by engine', 'wrb-ai-search-visibility' ) . '">';
	$svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="none" stroke="#f0eef3" stroke-width="18"/>';
	foreach ( $slices as $s ) {
		$len  = ( $s[1] / $total ) * $circ;
		$dash = round( $len, 2 ) . ' ' . round( $circ - $len, 2 );
		$svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="none" stroke="' . esc_attr( $s[2] ) . '" stroke-width="18" stroke-dasharray="' . $dash . '" stroke-dashoffset="' . round( -$off, 2 ) . '" transform="rotate(-90 ' . $cx . ' ' . $cy . ')"><title>' . esc_html( $s[0] . ': ' . round( ( $s[1] / $total ) * 100 ) . '%' ) . '</title></circle>';
		$off += $len;
	}
	$svg .= '<text x="' . $cx . '" y="' . ( $cy - 2 ) . '" text-anchor="middle" font-size="22" font-weight="800" fill="#1f2328">' . esc_html( number_format_i18n( $total ) ) . '</text>';
	$svg .= '<text x="' . $cx . '" y="' . ( $cy + 16 ) . '" text-anchor="middle" font-size="10" fill="#9aa0a6">' . esc_html__( 'crawls', 'wrb-ai-search-visibility' ) . '</text>';
	$svg .= '</svg><div class="aisfw-legend">';
	foreach ( $slices as $s ) {
		$pct  = round( ( $s[1] / $total ) * 100 );
		$svg .= '<div class="aisfw-leg"><span class="sw" style="background:' . esc_attr( $s[2] ) . '"></span><span class="nm">' . esc_html( $s[0] ) . '</span><span class="pc">' . esc_html( $pct ) . '%</span></div>';
	}
	$svg .= '</div></div>';
	return $svg;
}

/**
 * Context-aware "more from Write Rank Build" card.
 */
function aisfw_promo_card() {
	if ( aisfw_whitelabel() ) {
		return;
	}
	$has_optimizer = defined( 'WRBC_VER' );
	?>
	<div class="aisfw-panel aisfw-more">
		<h3><?php esc_html_e( 'More from Write Rank Build', 'wrb-ai-search-visibility' ); ?></h3>
		<?php if ( $has_optimizer ) : ?>
			<p class="aisfw-have"><span class="aisfw-chk">&#10003;</span> <?php esc_html_e( 'WRB Blog Post Optimizer is installed — find all your tools under the Write Rank Build menu.', 'wrb-ai-search-visibility' ); ?></p>
		<?php else : ?>
			<p style="margin:0 0 10px" class="aisfw-psub"><strong style="color:var(--ink)"><?php esc_html_e( 'WRB Blog Post Optimizer', 'wrb-ai-search-visibility' ); ?></strong><br>
			<?php esc_html_e( 'Automatically rewrite and optimize your existing blog posts for search and AI — with sources it never invents.', 'wrb-ai-search-visibility' ); ?></p>
			<a class="aisfw-btn ghost" href="https://writerankbuild.com/" target="_blank" rel="noopener"><?php esc_html_e( 'Learn more', 'wrb-ai-search-visibility' ); ?></a>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Map a bot user-agent token to the engine/company that operates it.
 *
 * @param string $bot Bot token.
 * @return string Company/engine display name.
 */
function aisfw_bot_company( $bot ) {
	$map = array(
		'GPTBot'                => 'OpenAI (ChatGPT)',
		'OAI-SearchBot'         => 'OpenAI (ChatGPT)',
		'ChatGPT-User'          => 'OpenAI (ChatGPT)',
		'OAI-AdsBot'            => 'OpenAI (ChatGPT)',
		'ClaudeBot'             => 'Anthropic (Claude)',
		'Claude-SearchBot'      => 'Anthropic (Claude)',
		'Claude-User'           => 'Anthropic (Claude)',
		'anthropic-ai'          => 'Anthropic (Claude)',
		'Claude-Web'            => 'Anthropic (Claude)',
		'PerplexityBot'         => 'Perplexity',
		'Perplexity-User'       => 'Perplexity',
		'Google-Extended'       => 'Google (Gemini)',
		'Google-CloudVertexBot' => 'Google (Gemini)',
		'Google-GeminiNotebook' => 'Google (Gemini)',
		'GrokAgent'             => 'xAI (Grok)',
		'GrokBot'               => 'xAI (Grok)',
		'meta-externalagent'    => 'Meta AI',
		'meta-externalfetcher'  => 'Meta AI',
		'muse-'                 => 'Meta AI (Muse)',
		'Applebot-Extended'     => 'Apple Intelligence',
		'Amazonbot'             => 'Amazon',
		'Amzn-SearchBot'        => 'Amazon',
		'Bingbot'               => 'Microsoft Copilot',
		'MistralAI-User'        => 'Mistral',
		'MistralAI-Training'    => 'Mistral',
		'YouBot'                => 'You.com',
		'DuckAssistBot'         => 'DuckDuckGo',
		'Bravebot'              => 'Brave',
		'cohere-ai'             => 'Cohere',
		'KimiBot'               => 'Kimi (Moonshot)',
		'LinerBot'              => 'Liner',
		'Bytespider'            => 'ByteDance (Doubao)',
		'CCBot'                 => 'Common Crawl',
	);
	return isset( $map[ $bot ] ) ? $map[ $bot ] : $bot;
}

/**
 * Friendly label for a bot token (falls back to the company).
 *
 * @param string $bot Bot token.
 * @return string
 */
function aisfw_bot_label( $bot ) {
	return aisfw_bot_company( $bot );
}

/**
 * Totals aggregated by engine/company over the last N days.
 *
 * @param int $days Days.
 * @return array { companies: name=>count desc, total: int }
 */
function aisfw_company_totals( $days = 30 ) {
	$t         = aisfw_bot_totals( $days );
	$companies = array();
	foreach ( $t['bots'] as $bot => $count ) {
		$c               = aisfw_bot_company( $bot );
		$companies[ $c ] = isset( $companies[ $c ] ) ? ( $companies[ $c ] + $count ) : $count;
	}
	arsort( $companies );
	return array(
		'companies' => $companies,
		'total'     => $t['total'],
	);
}

/**
 * How many crawlers / distinct engines the plugin welcomes.
 *
 * @return array { crawlers: int, engines: int }
 */
function aisfw_welcomed_summary() {
	$bots    = aisfw_ai_bots();
	$engines = array();
	foreach ( $bots as $b ) {
		$engines[ aisfw_bot_company( $b ) ] = true;
	}
	return array(
		'crawlers' => count( $bots ),
		'engines'  => count( $engines ),
	);
}

/**
 * Count published products.
 *
 * @return int
 */
function aisfw_count_products() {
	$counts = wp_count_posts( 'product' );
	return isset( $counts->publish ) ? (int) $counts->publish : 0;
}
