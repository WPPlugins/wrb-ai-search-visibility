<?php
/**
 * Plugin Name: WRB AI Search Visibility
 * Plugin URI: https://writerankbuild.com/
 * Description: Get seen and cited by AI — auto llms.txt, clean markdown for crawlers, and a live dashboard of which AI engines crawl your site.
 * Version: 1.6.14
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Write Rank Build
 * Author URI: https://writerankbuild.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wrb-ai-search-visibility
 *
 * @package AI_Search_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AISFW_VER', '1.6.14' );
define( 'AISFW_FILE', __FILE__ );
define( 'AISFW_DIR', plugin_dir_path( __FILE__ ) );
define( 'AISFW_URL', plugin_dir_url( __FILE__ ) );
define( 'AISFW_OPTION', 'aisfw_opts' );

/**
 * Default options.
 *
 * @return array
 */
function aisfw_defaults() {
	return array(
		'llms_enabled'    => 1,
		'md_enabled'      => 1,
		// Leave robots.txt alone until the admin chooses. Defaulting to a value
		// that writes crawler rules would override a site's existing robots.txt
		// (e.g. a wildcard "Disallow: /") on activation without consent. The
		// admin turns welcoming (or blocking) AI crawlers on in the settings.
		'bots_enabled'    => 0,
		'include_pages'   => 1,
		'include_posts'   => 1,
		'product_limit'   => 500,
		'site_description' => '',
		// The anonymous study is strictly opt-in and off by default. It only ever
		// runs after the admin turns it on in the plugin's settings.
		'share_stats'     => 0,
	);
}

/**
 * Is this a brand-less (white-label) build?
 *
 * @return bool
 */
function aisfw_whitelabel() {
	return defined( 'AISFW_WHITELABEL' ) && AISFW_WHITELABEL;
}

/**
 * Get merged options.
 *
 * @return array
 */
function aisfw_opts() {
	$saved = get_option( AISFW_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, aisfw_defaults() );
}

/**
 * Is WooCommerce active?
 *
 * @return bool
 */
function aisfw_has_woo() {
	return class_exists( 'WooCommerce' );
}

/* -------------------------------------------------------------------------
 * Rewrite + query vars
 * ---------------------------------------------------------------------- */

add_action( 'init', 'aisfw_add_rewrite' );
/**
 * Register the /llms.txt rewrite rule.
 */
function aisfw_add_rewrite() {
	add_rewrite_rule( '^llms\.txt$', 'index.php?aisfw_llms=1', 'top' );
	add_rewrite_rule( '^llms-full\.txt$', 'index.php?aisfw_llms=full', 'top' );
}

add_action( 'init', 'aisfw_maybe_upgrade', 20 );
/**
 * Flush rewrite rules once after a version change (e.g. new /llms-full.txt route).
 */
function aisfw_maybe_upgrade() {
	if ( get_option( 'aisfw_ver' ) === AISFW_VER ) {
		return;
	}
	aisfw_add_rewrite();
	flush_rewrite_rules();
	update_option( 'aisfw_ver', AISFW_VER, false );
	// Move existing installs onto the current report cadence (and send a fresh
	// report soon) when telemetry is on.
	if ( function_exists( 'aisfw_reset_report_schedule' ) ) {
		aisfw_reset_report_schedule();
	}
}

add_filter( 'query_vars', 'aisfw_query_vars' );
/**
 * Register custom query vars.
 *
 * @param array $vars Query vars.
 * @return array
 */
function aisfw_query_vars( $vars ) {
	$vars[] = 'aisfw_llms';
	$vars[] = 'aisfw';
	return $vars;
}

/* -------------------------------------------------------------------------
 * Activation / deactivation
 * ---------------------------------------------------------------------- */

register_activation_hook( __FILE__, 'aisfw_activate' );
/**
 * On activation: register rewrite rule and flush.
 */
function aisfw_activate() {
	aisfw_add_rewrite();
	flush_rewrite_rules();
	if ( false === get_option( AISFW_OPTION, false ) ) {
		add_option( AISFW_OPTION, aisfw_defaults() );
	}
	// No telemetry is scheduled on activation. The anonymous study is opt-in and
	// only begins reporting after the admin enables it in the plugin's settings.
}

register_deactivation_hook( __FILE__, 'aisfw_deactivate' );
/**
 * On deactivation: flush rewrite rules so /llms.txt stops resolving.
 */
function aisfw_deactivate() {
	flush_rewrite_rules();
	wp_clear_scheduled_hook( 'aisfw_flush_log' );
	wp_clear_scheduled_hook( 'aisfw_report' );
	wp_clear_scheduled_hook( 'aisfw_verify_refresh' );
}

/* -------------------------------------------------------------------------
 * Front-end output: llms.txt and markdown
 * ---------------------------------------------------------------------- */

add_action( 'template_redirect', 'aisfw_maybe_serve', 0 );
/**
 * Serve llms.txt or a markdown view when requested.
 */
function aisfw_maybe_serve() {
	$opts = aisfw_opts();

	$llms = get_query_var( 'aisfw_llms' );
	if ( $llms && $opts['llms_enabled'] ) {
		aisfw_serve_llms_txt( $opts, ( 'full' === $llms ) );
	}

	if ( 'md' === get_query_var( 'aisfw' ) && $opts['md_enabled'] && is_singular() ) {
		aisfw_serve_markdown( $opts );
	}
}

/**
 * Output the llms.txt file.
 *
 * @param array $opts Options.
 */
function aisfw_serve_llms_txt( $opts, $full = false ) {
	aisfw_count_endpoint_fetch( $full ? 'llms_full' : 'llms' );
	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo aisfw_build_llms_txt( $opts, $full ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text file.
	exit;
}

/**
 * Output a clean markdown view of the current singular item.
 *
 * @param array $opts Options.
 */
function aisfw_serve_markdown( $opts ) {
	$post = get_queried_object();
	if ( ! $post instanceof WP_Post ) {
		return;
	}
	// Never expose a password-protected post's content, or anything that is not
	// publicly published, through the markdown view. Fall back to normal
	// WordPress handling (which shows the password form) instead of serving it.
	if ( 'publish' !== get_post_status( $post ) || post_password_required( $post ) ) {
		return;
	}
	aisfw_count_endpoint_fetch( 'md' );
	nocache_headers();
	header( 'Content-Type: text/markdown; charset=utf-8' );
	echo aisfw_build_markdown( $post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markdown file.
	exit;
}

/* -------------------------------------------------------------------------
 * llms.txt builder
 * ---------------------------------------------------------------------- */

/**
 * Build the llms.txt markdown content.
 *
 * @param array $opts Options.
 * @return string
 */
function aisfw_build_llms_txt( $opts, $full = false ) {
	$name = get_bloginfo( 'name' );
	$desc = trim( (string) $opts['site_description'] );
	if ( '' === $desc ) {
		$desc = get_bloginfo( 'description' );
	}

	$out  = '# ' . aisfw_clean( $name ) . "\n\n";
	if ( '' !== $desc ) {
		$out .= '> ' . aisfw_clean( $desc ) . "\n\n";
	}
	$out .= 'Home: ' . home_url( '/' ) . "\n";
	if ( ! $full ) {
		$out .= 'Full catalog: ' . home_url( '/llms-full.txt' ) . "\n";
	}
	$out .= "\n";

	// Products.
	if ( aisfw_has_woo() ) {
		$products = aisfw_get_products( (int) $opts['product_limit'] );
		if ( ! empty( $products ) ) {
			$out .= "## Products\n\n";
			foreach ( $products as $p ) {
				$line = '- [' . aisfw_clean( $p['name'] ) . '](' . $p['url'] . ')';
				$bits = array();
				if ( '' !== $p['price'] ) {
					$bits[] = $p['price'];
				}
				$bits[] = $p['stock'];
				if ( '' !== $p['sku'] ) {
					$bits[] = 'SKU ' . $p['sku'];
				}
				if ( '' !== $p['rating'] ) {
					$bits[] = $p['rating'] . '/5 (' . $p['reviews'] . ' reviews)';
				}
				if ( ! empty( $bits ) ) {
					$line .= ': ' . implode( ' — ', $bits );
				}
				if ( '' !== $p['excerpt'] ) {
					$line .= '. ' . aisfw_clean( $p['excerpt'] );
				}
				$out .= $line . "\n";

				// Full catalog adds variation options indented under each product.
				if ( $full && '' !== $p['variations'] ) {
					$out .= '  - Options: ' . aisfw_clean( $p['variations'] ) . "\n";
				}
			}
			$out .= "\n";
		}
	}

	// Pages — included automatically (public, non-noindex; cart/checkout/account auto-skipped).
	$pages = aisfw_get_items( 'page', 100 );
	if ( ! empty( $pages ) ) {
		$out .= "## Pages\n\n";
		foreach ( $pages as $item ) {
			$out .= '- [' . aisfw_clean( $item['name'] ) . '](' . $item['url'] . ')';
			if ( '' !== $item['excerpt'] ) {
				$out .= ': ' . aisfw_clean( $item['excerpt'] );
			}
			$out .= "\n";
		}
		$out .= "\n";
	}

	// Posts / articles — included automatically.
	$posts = aisfw_get_items( 'post', 200 );
	if ( ! empty( $posts ) ) {
		$out .= "## Articles\n\n";
		foreach ( $posts as $item ) {
			$out .= '- [' . aisfw_clean( $item['name'] ) . '](' . $item['url'] . ')';
			if ( '' !== $item['excerpt'] ) {
				$out .= ': ' . aisfw_clean( $item['excerpt'] );
			}
			$out .= "\n";
		}
		$out .= "\n";
	}

	$out .= '---' . "\n";
	$out .= 'Generated by AI Search Visibility. Last updated ' . gmdate( 'Y-m-d' ) . ".\n";

	/**
	 * Filter the final llms.txt output.
	 *
	 * @param string $out  The generated content.
	 * @param array  $opts Options.
	 */
	return apply_filters( 'aisfw_llms_txt', $out, $opts );
}

/**
 * Collect product data for the catalog.
 *
 * @param int $limit Max products.
 * @return array
 */
function aisfw_get_products( $limit ) {
	$limit = $limit > 0 ? $limit : 500;
	$out   = array();

	if ( ! function_exists( 'wc_get_products' ) ) {
		return $out;
	}

	$products = wc_get_products(
		array(
			'status'  => 'publish',
			'limit'   => $limit,
			'orderby' => 'date',
			'order'   => 'DESC',
			'return'  => 'objects',
		)
	);

	$symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '';

	foreach ( $products as $product ) {
		if ( ! is_object( $product ) ) {
			continue;
		}
		if ( method_exists( $product, 'is_visible' ) && ! $product->is_visible() ) {
			continue;
		}
		if ( aisfw_is_noindex( $product->get_id() ) ) {
			continue;
		}

		$price = aisfw_product_price( $product, $symbol );
		$stock = ( method_exists( $product, 'is_in_stock' ) && $product->is_in_stock() ) ? 'In stock' : 'Out of stock';

		$excerpt = '';
		if ( method_exists( $product, 'get_short_description' ) ) {
			$excerpt = $product->get_short_description();
		}
		if ( '' === $excerpt && method_exists( $product, 'get_description' ) ) {
			$excerpt = $product->get_description();
		}

		// Rating / reviews.
		$rating  = '';
		$reviews = 0;
		if ( function_exists( 'wc_review_ratings_enabled' ) && wc_review_ratings_enabled() ) {
			$count = (int) $product->get_review_count();
			if ( $count > 0 ) {
				$avg = (float) $product->get_average_rating();
				if ( $avg > 0 ) {
					$rating  = number_format( $avg, 1 );
					$reviews = $count;
				}
			}
		}

		$out[] = array(
			'name'       => $product->get_name(),
			'url'        => get_permalink( $product->get_id() ),
			'price'      => $price,
			'stock'      => $stock,
			'sku'        => method_exists( $product, 'get_sku' ) ? (string) $product->get_sku() : '',
			'rating'     => $rating,
			'reviews'    => $reviews,
			'variations' => aisfw_variation_summary( $product ),
			'excerpt'    => aisfw_excerpt( $excerpt, 160 ),
		);
	}

	return $out;
}

/**
 * Formatted price, handling variable products as a min–max range.
 *
 * @param object $product WC product.
 * @param string $symbol  Currency symbol.
 * @return string
 */
function aisfw_product_price( $product, $symbol ) {
	if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) && method_exists( $product, 'get_variation_prices' ) ) {
		$prices = $product->get_variation_prices( true );
		if ( ! empty( $prices['price'] ) ) {
			$vals = array_map( 'floatval', $prices['price'] );
			$min  = min( $vals );
			$max  = max( $vals );
			if ( $min === $max ) {
				return $symbol . number_format( $min, 2 );
			}
			return $symbol . number_format( $min, 2 ) . '–' . $symbol . number_format( $max, 2 );
		}
	}

	if ( method_exists( $product, 'get_price' ) ) {
		$raw = $product->get_price();
		if ( '' !== $raw && null !== $raw ) {
			return $symbol . number_format( (float) $raw, 2 );
		}
	}
	return '';
}

/**
 * One-line summary of a variable product's options (e.g. "Size: S, M, L; Color: Red, Blue").
 *
 * @param object $product WC product.
 * @return string
 */
function aisfw_variation_summary( $product ) {
	if ( ! method_exists( $product, 'is_type' ) || ! $product->is_type( 'variable' ) ) {
		return '';
	}
	if ( ! method_exists( $product, 'get_variation_attributes' ) ) {
		return '';
	}

	$attrs = $product->get_variation_attributes();
	if ( empty( $attrs ) ) {
		return '';
	}

	$parts = array();
	foreach ( $attrs as $name => $values ) {
		$label  = wc_attribute_label( $name, $product );
		$values = array_filter( array_map( 'trim', (array) $values ) );
		if ( empty( $values ) ) {
			continue;
		}
		$parts[] = $label . ': ' . implode( ', ', $values );
	}
	return implode( '; ', $parts );
}

/**
 * Collect generic post/page data.
 *
 * @param string $type Post type.
 * @param int    $limit Max items.
 * @return array
 */
function aisfw_get_items( $type, $limit ) {
	$items = get_posts(
		array(
			'post_type'           => $type,
			'post_status'         => 'publish',
			'numberposts'         => $limit,
			'orderby'             => 'menu_order title',
			'order'               => 'ASC',
			'ignore_sticky_posts' => true,
			'suppress_filters'    => false,
			'has_password'        => false, // Never list password-protected posts/pages in the public AI catalog.
		)
	);

	$out = array();
	foreach ( $items as $item ) {
		// Skip the standard non-content pages.
		if ( 'page' === $type && aisfw_is_utility_page( $item->ID ) ) {
			continue;
		}
		// Skip anything the owner has hidden from search (noindex).
		if ( aisfw_is_noindex( $item->ID ) ) {
			continue;
		}
		// Defence in depth: never expose a password-protected item's content.
		if ( post_password_required( $item ) ) {
			continue;
		}
		$excerpt = aisfw_best_description( $item );
		$out[]   = array(
			'name'    => get_the_title( $item ),
			'url'     => get_permalink( $item ),
			'excerpt' => aisfw_excerpt( $excerpt, 160 ),
		);
	}
	return $out;
}

/**
 * Has this item been set to "noindex" by the active SEO plugin? If so we keep
 * it out of the AI catalog, matching what the owner already hid from search.
 * Covers Yoast, Rank Math and SEOPress (the common cases).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function aisfw_is_noindex( $post_id ) {
	// Yoast.
	if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
		return true;
	}
	// Rank Math (stored as an array of robots directives).
	$rm = get_post_meta( $post_id, 'rank_math_robots', true );
	if ( is_array( $rm ) && in_array( 'noindex', $rm, true ) ) {
		return true;
	}
	// SEOPress.
	if ( 'yes' === (string) get_post_meta( $post_id, '_seopress_robots_index', true ) ) {
		return true;
	}

	/**
	 * Allow other SEO setups to flag an item as noindex.
	 *
	 * @param bool $noindex Current value.
	 * @param int  $post_id Post ID.
	 */
	return (bool) apply_filters( 'aisfw_is_noindex', false, $post_id );
}

/**
 * Skip cart/checkout/account/privacy style pages from the catalog.
 *
 * @param int $page_id Page ID.
 * @return bool
 */
function aisfw_is_utility_page( $page_id ) {
	$skip = array();
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $key ) {
			$id = wc_get_page_id( $key );
			if ( $id > 0 ) {
				$skip[] = $id;
			}
		}
	}
	$privacy = (int) get_option( 'wp_page_for_privacy_policy', 0 );
	if ( $privacy > 0 ) {
		$skip[] = $privacy;
	}
	// The static front page and the blog posts page are navigation shells, not
	// content — their "body" is often just a builder placeholder. Skip them.
	if ( 'page' === get_option( 'show_on_front' ) ) {
		$front = (int) get_option( 'page_on_front', 0 );
		$blog  = (int) get_option( 'page_for_posts', 0 );
		if ( $front > 0 ) {
			$skip[] = $front;
		}
		if ( $blog > 0 ) {
			$skip[] = $blog;
		}
	}
	return in_array( (int) $page_id, $skip, true );
}

/**
 * Best human-readable description for a post/page: prefer the SEO plugin's
 * meta description, then the hand-written excerpt, then the body content.
 * This keeps builder scaffolding and shortcode soup out of the AI catalog.
 *
 * @param WP_Post $post Post object.
 * @return string Raw description (still needs aisfw_excerpt()).
 */
function aisfw_best_description( $post ) {
	$id = $post->ID;

	// Rank Math, Yoast and SEOPress store a clean, author-written meta description.
	$meta_keys = array( 'rank_math_description', '_yoast_wpseo_metadesc', '_seopress_titles_desc' );
	foreach ( $meta_keys as $key ) {
		$val = trim( (string) get_post_meta( $id, $key, true ) );
		if ( '' !== $val ) {
			return $val;
		}
	}

	// All in One SEO keeps its description in a dedicated table.
	if ( function_exists( 'aioseo' ) ) {
		$aioseo = aioseo();
		if ( isset( $aioseo->meta, $aioseo->meta->metaData ) && method_exists( $aioseo->meta->metaData, 'getMetaData' ) ) {
			$data = $aioseo->meta->metaData->getMetaData( $post );
			if ( ! empty( $data->description ) ) {
				return (string) $data->description;
			}
		}
	}

	if ( has_excerpt( $post ) ) {
		return $post->post_excerpt;
	}
	return $post->post_content;
}

/* -------------------------------------------------------------------------
 * Markdown builder
 * ---------------------------------------------------------------------- */

/**
 * Build a clean markdown document for a post/product/page.
 *
 * @param WP_Post $post Post object.
 * @return string
 */
function aisfw_build_markdown( $post ) {
	// Defence in depth: never render body content for a password-protected post,
	// whatever calls this. Return the title and canonical link only.
	if ( post_password_required( $post ) ) {
		return '# ' . aisfw_clean( get_the_title( $post ) ) . "\n" . aisfw_md_footer( $post );
	}

	$out = '# ' . aisfw_clean( get_the_title( $post ) ) . "\n\n";

	$is_product = ( 'product' === $post->post_type && aisfw_has_woo() && function_exists( 'wc_get_product' ) );

	if ( $is_product ) {
		$product = wc_get_product( $post->ID );
		if ( $product ) {
			$symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '';
			$facts  = array();

			$price = aisfw_product_price( $product, $symbol );
			if ( '' !== $price ) {
				$facts[] = '**Price:** ' . $price;
			}
			$facts[] = '**Availability:** ' . ( $product->is_in_stock() ? 'In stock' : 'Out of stock' );
			if ( $product->get_sku() ) {
				$facts[] = '**SKU:** ' . aisfw_clean( $product->get_sku() );
			}

			if ( function_exists( 'wc_review_ratings_enabled' ) && wc_review_ratings_enabled() && (int) $product->get_review_count() > 0 && (float) $product->get_average_rating() > 0 ) {
				$facts[] = '**Rating:** ' . number_format( (float) $product->get_average_rating(), 1 ) . '/5 (' . (int) $product->get_review_count() . ' reviews)';
			}

			$cats = wp_get_post_terms( $post->ID, 'product_cat', array( 'fields' => 'names' ) );
			if ( ! is_wp_error( $cats ) && ! empty( $cats ) ) {
				$facts[] = '**Categories:** ' . aisfw_clean( implode( ', ', $cats ) );
			}

			$var = aisfw_variation_summary( $product );
			if ( '' !== $var ) {
				$facts[] = '**Options:** ' . aisfw_clean( $var );
			}

			foreach ( $facts as $f ) {
				$out .= $f . "\n\n";
			}

			$short = $product->get_short_description();
			if ( '' !== $short ) {
				$out .= aisfw_html_to_md( $short ) . "\n\n";
			}
			$desc = $product->get_description();
			if ( '' !== $desc ) {
				$out .= aisfw_html_to_md( $desc ) . "\n";
			}

			$out .= aisfw_review_snippets( $post->ID );
			$out .= aisfw_md_footer( $post );
			return apply_filters( 'aisfw_markdown', $out, $post );
		}
	}

	// Generic post/page. We intentionally run WordPress core's the_content
	// filter so shortcodes and blocks render before we convert to markdown.
	$content = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, applied deliberately.
	$out    .= aisfw_html_to_md( $content ) . "\n";
	$out    .= aisfw_md_footer( $post );

	/**
	 * Filter the markdown output.
	 *
	 * @param string  $out  Markdown.
	 * @param WP_Post $post Post object.
	 */
	return apply_filters( 'aisfw_markdown', $out, $post );
}

/**
 * Canonical-link footer for markdown views.
 *
 * @param WP_Post $post Post.
 * @return string
 */
function aisfw_md_footer( $post ) {
	return "\n---\nSource: " . get_permalink( $post ) . "\n";
}

/* -------------------------------------------------------------------------
 * AI crawler controls (robots.txt)
 * ---------------------------------------------------------------------- */

add_filter( 'robots_txt', 'aisfw_robots_txt', 20, 2 );
/**
 * Add explicit welcome (or block) directives for AI crawlers.
 *
 * @param string $output Existing robots.txt.
 * @param bool   $public Whether the site is public.
 * @return string
 */
function aisfw_robots_txt( $output, $public ) {
	$opts = aisfw_opts();
	if ( empty( $opts['bots_enabled'] ) || ! $public ) {
		return $output;
	}

	$bots = aisfw_ai_bots();
	$rule = ( 'block' === $opts['bots_enabled'] ) ? 'Disallow: /' : 'Allow: /';

	$block  = "\n# AI Search Visibility — AI crawler policy\n";
	foreach ( $bots as $bot ) {
		$block .= "User-agent: {$bot}\n{$rule}\n\n";
	}

	// Point AI tools at the llms.txt catalog.
	if ( ! empty( $opts['llms_enabled'] ) ) {
		$block .= '# LLM catalog: ' . home_url( '/llms.txt' ) . "\n";
	}

	return $output . $block;
}

/**
 * Known AI crawler user-agents.
 *
 * @return array
 */
function aisfw_ai_bots() {
	return apply_filters(
		'aisfw_ai_bots',
		array(
			// OpenAI / ChatGPT.
			'GPTBot',
			'OAI-SearchBot',
			'ChatGPT-User',
			// Anthropic / Claude.
			'ClaudeBot',
			'Claude-SearchBot',
			'Claude-User',
			'anthropic-ai',
			'Claude-Web',
			// Perplexity.
			'PerplexityBot',
			'Perplexity-User',
			// Google / Gemini + AI Overviews.
			'Google-Extended',
			'Google-GeminiNotebook',
			// xAI / Grok.
			'GrokAgent',
			'GrokBot',
			// Meta AI (incl. Muse agents).
			'meta-externalagent',
			'meta-externalfetcher',
			'muse-',
			// Apple Intelligence.
			'Applebot-Extended',
			// Amazon (Rufus / Nova).
			'Amazonbot',
			'Amzn-SearchBot',
			// Microsoft Copilot (via Bing).
			'Bingbot',
			// Mistral (Le Chat).
			'MistralAI-User',
			'MistralAI-Training',
			// You.com.
			'YouBot',
			// DuckDuckGo (DuckAssist).
			'DuckAssistBot',
			// Brave (Leo).
			'Bravebot',
			// Cohere.
			'cohere-ai',
			// Moonshot / Kimi.
			'KimiBot',
			// Liner (AI answer engine that cites sources).
			'LinerBot',
			// ByteDance / Doubao.
			'Bytespider',
			// Common Crawl (trains most major models).
			'CCBot',
		)
	);
}

/* -------------------------------------------------------------------------
 * Discovery hints in <head>
 * ---------------------------------------------------------------------- */

add_action( 'wp_head', 'aisfw_head_hints', 1 );
/**
 * Add a markdown alternate link on singular views and an llms.txt hint sitewide.
 */
function aisfw_head_hints() {
	$opts = aisfw_opts();

	if ( ! empty( $opts['llms_enabled'] ) ) {
		echo '<link rel="llms" href="' . esc_url( home_url( '/llms.txt' ) ) . '" />' . "\n";
	}

	if ( ! empty( $opts['md_enabled'] ) && is_singular() ) {
		$url = add_query_arg( 'aisfw', 'md', get_permalink() );
		echo '<link rel="alternate" type="text/markdown" href="' . esc_url( $url ) . '" />' . "\n";
	}
}

/* -------------------------------------------------------------------------
 * Helpers
 * ---------------------------------------------------------------------- */

/**
 * Collapse whitespace and strip tags for single-line catalog text.
 *
 * @param string $text Text.
 * @return string
 */
function aisfw_clean( $text ) {
	$text = (string) $text;
	// Drop shortcodes and page-builder tokens (e.g. [vc_row], {{ content }}) before stripping tags,
	// so their raw markup never leaks into the AI-facing catalog.
	if ( function_exists( 'strip_shortcodes' ) ) {
		$text = strip_shortcodes( $text );
	}
	$text = preg_replace( '/\{\{.*?\}\}/s', ' ', $text );
	$text = preg_replace( '/\[\/?[^\]]*\]/s', ' ', $text );
	$text = wp_strip_all_tags( $text );
	// Turn HTML entities (&#8211;, &#8217;, &amp;, &nbsp; …) into the real characters AI should read.
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = str_replace( "\xc2\xa0", ' ', $text ); // non-breaking space → normal space.
	$text = preg_replace( '/\s+/', ' ', $text );
	return trim( $text );
}

/**
 * Clean + trim to a length for excerpts.
 *
 * @param string $text Text.
 * @param int    $len  Max chars.
 * @return string
 */
function aisfw_excerpt( $text, $len ) {
	$text = aisfw_clean( $text );
	if ( mb_strlen( $text ) <= $len ) {
		return $text;
	}
	$text = mb_substr( $text, 0, $len );
	$sp   = mb_strrpos( $text, ' ' );
	if ( false !== $sp && $sp > 40 ) {
		$text = mb_substr( $text, 0, $sp );
	}
	return rtrim( $text, " ,.;:" ) . '…';
}

/**
 * Lightweight HTML → markdown-ish conversion for body content.
 *
 * @param string $html HTML.
 * @return string
 */
function aisfw_html_to_md( $html ) {
	$html = (string) $html;

	// Headings.
	$html = preg_replace( '/<h1[^>]*>(.*?)<\/h1>/is', "\n# $1\n", $html );
	$html = preg_replace( '/<h2[^>]*>(.*?)<\/h2>/is', "\n## $1\n", $html );
	$html = preg_replace( '/<h3[^>]*>(.*?)<\/h3>/is', "\n### $1\n", $html );
	$html = preg_replace( '/<h[456][^>]*>(.*?)<\/h[456]>/is', "\n#### $1\n", $html );

	// List items.
	$html = preg_replace( '/<li[^>]*>(.*?)<\/li>/is', "- $1\n", $html );

	// Paragraphs and line breaks.
	$html = preg_replace( '/<\/(p|div)>/i', "\n\n", $html );
	$html = preg_replace( '/<br\s*\/?>/i', "\n", $html );

	// Links: [text](href).
	$html = preg_replace_callback(
		'/<a[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is',
		function ( $m ) {
			$text = trim( wp_strip_all_tags( $m[2] ) );
			return '[' . $text . '](' . $m[1] . ')';
		},
		$html
	);

	// Bold.
	$html = preg_replace( '/<(strong|b)[^>]*>(.*?)<\/\1>/is', '**$2**', $html );

	$text = wp_strip_all_tags( $html );
	$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
	$text = preg_replace( '/[ \t]+/', ' ', $text );
	$text = preg_replace( '/\n{3,}/', "\n\n", $text );

	return trim( $text );
}

/**
 * Up to two recent approved review snippets for a product, as markdown.
 *
 * @param int $product_id Product ID.
 * @return string
 */
function aisfw_review_snippets( $product_id ) {
	if ( ! function_exists( 'wc_review_ratings_enabled' ) || ! wc_review_ratings_enabled() ) {
		return '';
	}

	$reviews = get_comments(
		array(
			'post_id' => $product_id,
			'status'  => 'approve',
			'type'    => 'review',
			'number'  => 2,
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
		)
	);
	if ( empty( $reviews ) ) {
		return '';
	}

	$out = "\n## What customers say\n\n";
	foreach ( $reviews as $r ) {
		$stars = (int) get_comment_meta( $r->comment_ID, 'rating', true );
		$text  = aisfw_excerpt( $r->comment_content, 240 );
		$line  = '> ' . $text;
		$meta  = array();
		$meta[] = aisfw_clean( $r->comment_author );
		if ( $stars > 0 ) {
			$meta[] = $stars . '/5';
		}
		$out .= $line . ' — ' . implode( ', ', $meta ) . "\n\n";
	}
	return $out;
}

/**
 * Detect whether something other than this plugin is already serving /llms.txt.
 * Cached for 12 hours.
 *
 * @param bool $force Bypass the cache.
 * @return array { state: ours|file|other|empty|unknown, detail: string }
 */
function aisfw_detect_existing_llms( $force = false ) {
	if ( ! $force ) {
		$cached = get_transient( 'aisfw_llms_check' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
	}

	$res = array(
		'state'  => 'ours',
		'detail' => '',
	);

	if ( file_exists( ABSPATH . 'llms.txt' ) ) {
		$res = array(
			'state'  => 'file',
			'detail' => __( 'A physical llms.txt file exists in your site root, so WordPress cannot replace it.', 'wrb-ai-search-visibility' ),
		);
	} else {
		// Add a unique query arg so page/CDN caches (SiteGround, Cloudflare, WP
		// Rocket, etc.) serve a fresh response instead of a stale cached copy of
		// an old llms.txt. Our rewrite matches the path regardless of query args,
		// and any real plugin that hooks the request answers it too.
		$check_url = add_query_arg( 'aisfw_cc', (string) time(), home_url( '/llms.txt' ) );
		$resp      = wp_remote_get(
			$check_url,
			array(
				'timeout'     => 5,
				'redirection' => 2,
				'sslverify'   => false,
				'headers'     => array(
					'Accept'        => 'text/plain',
					'Cache-Control' => 'no-cache',
					'Pragma'        => 'no-cache',
				),
			)
		);
		if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
			$body = (string) wp_remote_retrieve_body( $resp );
			if ( false !== strpos( $body, 'AI Search Visibility' ) ) {
				$res = array(
					'state'  => 'ours',
					'detail' => '',
				);
			} elseif ( '' !== trim( $body ) ) {
				$res = array(
					'state'  => 'other',
					'detail' => __( 'Another source is already publishing llms.txt on this site.', 'wrb-ai-search-visibility' ),
				);
			} else {
				$res = array(
					'state'  => 'empty',
					'detail' => '',
				);
			}
		} else {
			$res = array(
				'state'  => 'unknown',
				'detail' => '',
			);
		}
	}

	set_transient( 'aisfw_llms_check', $res, 12 * HOUR_IN_SECONDS );
	return $res;
}

/* -------------------------------------------------------------------------
 * Includes
 * ---------------------------------------------------------------------- */

require_once AISFW_DIR . 'includes/verify.php';
require_once AISFW_DIR . 'includes/crawl-log.php';
require_once AISFW_DIR . 'includes/telemetry.php';
require_once AISFW_DIR . 'includes/admin.php';
