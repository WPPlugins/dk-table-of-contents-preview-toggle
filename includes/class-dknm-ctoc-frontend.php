<?php
/**
 * Front end: marks the Rank Math TOC block as collapsible, prints the
 * first-paint CSS and loads the toggle script, only where the block renders.
 *
 * @package DK_Table_Of_Contents_Preview_Toggle
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front-end behavior.
 */
class DKNM_CTOC_Frontend {

	const STYLE_HANDLE  = 'dknm-ctoc';
	const SCRIPT_HANDLE = 'dknm-ctoc';

	/**
	 * Counter for unique nav IDs on a page.
	 *
	 * @var int
	 */
	private static $count = 0;

	/**
	 * Hook in when the Rank Math TOC block is registered. Does nothing otherwise.
	 */
	public static function init() {
		if ( ! DKNM_CTOC_Admin::block_available() ) {
			return;
		}
		// Rank Math adds the block title in its own render_block_rank-math/toc-block
		// filter at priority 10, so run after it to find the heading.
		add_filter( 'render_block_' . DKNM_CTOC_BLOCK, array( __CLASS__, 'render_block' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_style_early' ), 1 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'optimizer_exclusions' ), 100 );
	}

	/**
	 * Whether this request may use the enhancement. AMP, feeds, embeds, admin
	 * and REST renders (editor previews) keep the TOC fully open.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$enabled = true;
		if ( is_admin() || is_feed() || is_embed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			$enabled = false;
		} elseif ( function_exists( 'amp_is_request' ) && did_action( 'wp' ) && amp_is_request() ) {
			$enabled = false;
		} elseif ( function_exists( 'is_amp_endpoint' ) && did_action( 'parse_query' ) && is_amp_endpoint() ) {
			$enabled = false;
		} elseif ( function_exists( 'ampforwp_is_amp_endpoint' ) && ampforwp_is_amp_endpoint() ) {
			$enabled = false;
		}

		/**
		 * Filters whether the collapsible TOC is used on this request.
		 *
		 * @param bool $enabled Default true, false on AMP, feeds, embeds, admin and REST.
		 */
		return (bool) apply_filters( 'dknm_ctoc_enabled', $enabled );
	}

	/**
	 * Collapsed (peek) height in pixels.
	 *
	 * @return int
	 */
	public static function peek_height() {
		/**
		 * Filters the collapsed TOC height in pixels.
		 *
		 * @param int $height Default 120.
		 */
		$height = (int) apply_filters( 'dknm_ctoc_peek_height', 120 );
		return max( 40, min( 2000, $height ) );
	}

	/**
	 * The first-paint CSS. Small enough to inline; no colors, so it works on
	 * any background and in dark mode (the fade is a mask, not an overlay).
	 *
	 * @return string
	 */
	public static function critical_css() {
		$peek = self::peek_height();
		$fade = min( 40, (int) floor( $peek / 3 ) );
		$mask = 'linear-gradient(180deg,#000 calc(100% - ' . $fade . 'px),transparent)';
		$off  = 'max-height:none;-webkit-mask-image:none;mask-image:none';

		$css  = '.dknm-ctoc nav{max-height:' . $peek . 'px;overflow:hidden;touch-action:manipulation;-webkit-mask-image:' . $mask . ';mask-image:' . $mask . '}';
		$css .= '.dknm-ctoc.dknm-ctoc--open nav,.dknm-ctoc.dknm-ctoc--short nav{' . $off . '}';
		// Keyboard users tabbing into a hidden entry see it, with or without JS.
		$css .= '.dknm-ctoc nav:has(a:focus-visible){' . $off . '}';
		$css .= '@supports (interpolate-size:allow-keywords){.dknm-ctoc nav{interpolate-size:allow-keywords;transition:max-height .25s ease}.dknm-ctoc.dknm-ctoc--open nav{max-height:max-content}}';
		$css .= '@media (prefers-reduced-motion:reduce){.dknm-ctoc nav,.dknm-ctoc__toggle:after{transition:none}}';
		$css .= '.dknm-ctoc__toggle{-webkit-appearance:none;appearance:none;display:block;width:100%;margin:0;padding:0;border:0;border-radius:0;background:none;box-shadow:none;color:inherit;font:inherit;letter-spacing:inherit;text-transform:inherit;line-height:inherit;text-align:inherit;cursor:pointer}';
		$css .= '.dknm-ctoc__toggle:focus-visible{outline:2px solid currentColor;outline-offset:2px}';

		/**
		 * Filters whether the toggle shows a chevron after the title.
		 *
		 * @param bool $show Default true.
		 */
		if ( apply_filters( 'dknm_ctoc_show_indicator', true ) ) {
			// Pinned to the right edge so it never moves when the title's web font loads.
			$css .= '.dknm-ctoc__toggle{position:relative;padding-right:1.5em}';
			$css .= '.dknm-ctoc__toggle:after{content:"";position:absolute;right:.25em;top:50%;width:.45em;height:.45em;margin-top:-.35em;border-right:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(45deg);transition:transform .2s ease}';
			$css .= '.dknm-ctoc--open .dknm-ctoc__toggle:after{transform:translateY(.2em) rotate(-135deg)}';
			$css .= '.dknm-ctoc--short .dknm-ctoc__toggle:after{visibility:hidden}';
		}
		$css .= '.dknm-ctoc--short .dknm-ctoc__toggle{cursor:default}';
		// If JavaScript is off entirely, show the whole list. This lives in the enqueued
		// style (no inline noscript block) and uses the scripting media feature.
		$css .= '@media (scripting:none){.dknm-ctoc nav{max-height:none!important;-webkit-mask-image:none!important;mask-image:none!important}.dknm-ctoc__toggle:after{display:none!important}}';

		/**
		 * Filters the inline first-paint CSS for the collapsible TOC.
		 *
		 * @param string $css  CSS.
		 * @param int    $peek Collapsed height in pixels.
		 */
		$css = (string) apply_filters( 'dknm_ctoc_critical_css', $css, $peek );

		// Never allow the CSS to close its own style element.
		return str_replace( array( '</', '<' ), '', $css );
	}

	/**
	 * Register the style (inline only, no file) and the script once.
	 */
	private static function register() {
		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			wp_register_style( self::STYLE_HANDLE, false, array(), DKNM_CTOC_VERSION );
			wp_add_inline_style( self::STYLE_HANDLE, self::critical_css() );
		}
		if ( ! wp_script_is( self::SCRIPT_HANDLE, 'registered' ) ) {
			wp_register_script(
				self::SCRIPT_HANDLE,
				DKNM_CTOC_URL . 'assets/js/collapsible-toc.js',
				array(),
				DKNM_CTOC_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
	}

	/**
	 * Classic themes print the head before the content renders, so on a
	 * singular post whose content has a TOC long enough to collapse, queue the
	 * CSS for the head here. Block themes render the block before wp_head, so
	 * render_block() queues it in time. Either way render_block() falls back to
	 * printing it right before the block.
	 */
	public static function maybe_enqueue_style_early() {
		if ( wp_is_block_theme() || ! is_singular() || ! self::enabled() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || ! has_block( DKNM_CTOC_BLOCK, $post ) ) {
			return;
		}
		$block = self::find_block( parse_blocks( $post->post_content ) );
		if ( ! $block ) {
			return;
		}
		$entries = 0;
		if ( ! empty( $block['attrs']['headings'] ) && is_array( $block['attrs']['headings'] ) ) {
			foreach ( $block['attrs']['headings'] as $heading ) {
				if ( empty( $heading['disable'] ) ) {
					++$entries;
				}
			}
		}
		/** This filter is documented in includes/class-dknm-ctoc-frontend.php */
		if ( $entries >= (int) apply_filters( 'dknm_ctoc_min_items', 4, $block ) ) {
			self::register();
			wp_enqueue_style( self::STYLE_HANDLE );
		}
	}

	/**
	 * Find the first TOC block in a block tree.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array|null
	 */
	private static function find_block( $blocks ) {
		foreach ( $blocks as $block ) {
			if ( isset( $block['blockName'] ) && DKNM_CTOC_BLOCK === $block['blockName'] ) {
				return $block;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$found = self::find_block( $block['innerBlocks'] );
				if ( $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * Mark the block collapsible, give the nav an ID and wrap the title in a
	 * real button. Queues the assets only when this runs.
	 *
	 * @param string $html  Rendered block HTML.
	 * @param array  $block Parsed block.
	 * @return string
	 */
	public static function render_block( $html, $block ) {
		if ( ! is_string( $html ) || '' === trim( $html ) || false !== strpos( $html, 'dknm-ctoc' ) || ! self::enabled() ) {
			return $html;
		}

		$nav_pos = stripos( $html, '<nav' );
		if ( false === $nav_pos ) {
			return $html;
		}

		/**
		 * Filters the minimum number of entries before the TOC is collapsed.
		 * Shorter lists are left fully open and load nothing.
		 *
		 * @param int   $min   Default 4.
		 * @param array $block Parsed block.
		 */
		$min = (int) apply_filters( 'dknm_ctoc_min_items', 4, $block );
		if ( substr_count( strtolower( substr( $html, $nav_pos ) ), '<a ' ) < $min ) {
			return $html;
		}

		// The title (h2-h6, p or div per Rank Math's titleWrapper) sits between
		// the block's opening div and the nav.
		$open_end = strpos( $html, '>' );
		if ( false === $open_end || $open_end > $nav_pos ) {
			return $html;
		}
		$head = substr( $html, $open_end + 1, $nav_pos - $open_end - 1 );
		if ( ! preg_match( '/<(h[2-6]|p|div)\b([^>]*)>(.*?)<\/\1>/is', $head, $m ) || '' === trim( wp_strip_all_tags( $m[3] ) ) ) {
			// No visible title to turn into a control: leave the TOC open.
			return $html;
		}
		if ( preg_match( '/<(a|button|input|select|textarea)\b/i', $m[3] ) ) {
			return $html;
		}

		++self::$count;
		$nav_id = 1 === self::$count ? 'dknm-ctoc-nav' : 'dknm-ctoc-nav-' . self::$count;
		$add_id = true;
		if ( preg_match( '/^<nav\b[^>]*\bid=("|\')([^"\']+)\1/i', substr( $html, $nav_pos ), $id_match ) ) {
			$nav_id = $id_match[2];
			$add_id = false;
		}

		$button = '<button type="button" class="dknm-ctoc__toggle" data-dknm-ctoc-toggle aria-expanded="false" aria-controls="' . esc_attr( $nav_id ) . '">' . $m[3] . '</button>';
		$head   = str_replace( $m[0], '<' . $m[1] . $m[2] . '>' . $button . '</' . $m[1] . '>', $head );
		$html   = substr( $html, 0, $open_end + 1 ) . $head . substr( $html, $nav_pos );

		$tags = new WP_HTML_Tag_Processor( $html );
		if ( ! $tags->next_tag() ) {
			return $html;
		}
		$tags->add_class( 'dknm-ctoc' );
		$tags->set_attribute( 'data-dknm-ctoc', (string) self::peek_height() );
		if ( $add_id && $tags->next_tag( 'nav' ) ) {
			$tags->set_attribute( 'id', $nav_id );
		}
		$html = $tags->get_updated_html();

		self::register();
		wp_enqueue_script( self::SCRIPT_HANDLE );

		if ( did_action( 'wp_head' ) && ! wp_style_is( self::STYLE_HANDLE, 'done' ) ) {
			// Classic theme and the block was not found in the post content (a
			// widget, template part or synced pattern): print the CSS right
			// before the block so it is still collapsed on first paint.
			ob_start();
			wp_print_styles( array( self::STYLE_HANDLE ) );
			$html = ob_get_clean() . $html;
		} else {
			wp_enqueue_style( self::STYLE_HANDLE );
		}

		return $html;
	}

	/**
	 * Attributes for the script tag. By default these ask optimizers to leave
	 * the small toggle script alone, so the first tap always works. The script
	 * still survives defer, delay, combine, minify and Rocket Loader if a site
	 * turns this off.
	 *
	 * @return array<string,string|true>
	 */
	public static function script_attributes() {
		$attrs = array();
		/**
		 * Filters whether to ask caching and optimization plugins to leave the
		 * toggle script alone (no delay, defer, combine, minify or Rocket Loader).
		 *
		 * @param bool $exclude Default true. Return false to let optimizers handle the script.
		 */
		if ( apply_filters( 'dknm_ctoc_exclude_from_optimizers', true ) ) {
			$attrs = array(
				'data-cfasync'            => 'false', // Cloudflare Rocket Loader.
				'data-no-optimize'        => '1',     // LiteSpeed Cache.
				'data-no-defer'           => '1',     // LiteSpeed Cache.
				'data-no-minify'          => '1',     // W3 Total Cache.
				'data-noptimize'          => '1',     // Autoptimize.
				'nowprocket'              => true,    // WP Rocket.
				'data-pagespeed-no-defer' => true,    // PageSpeed module.
			);
		}

		/**
		 * Filters extra attributes on the toggle script tag.
		 *
		 * @param array $attrs Attribute => value (true for a bare attribute).
		 */
		return (array) apply_filters( 'dknm_ctoc_script_attributes', $attrs );
	}

	/**
	 * Add the filtered attributes to the toggle script tag.
	 *
	 * @param string $tag    Script tag HTML.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public static function script_tag( $tag, $handle ) {
		if ( self::SCRIPT_HANDLE !== $handle ) {
			return $tag;
		}
		$attrs = self::script_attributes();
		if ( ! $attrs ) {
			return $tag;
		}
		$out = '';
		foreach ( $attrs as $name => $value ) {
			$name = preg_replace( '/[^a-z0-9_\-]/i', '', (string) $name );
			if ( '' === $name || false === $value || null === $value ) {
				continue;
			}
			$out .= true === $value ? ' ' . $name : ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
		}
		return preg_replace( '/<script\b/i', '<script' . $out, $tag, 1 );
	}

	/**
	 * Keep the first-paint CSS inline and its state selectors safe from
	 * "remove unused CSS" features. Always on: these only protect this
	 * plugin's own rules. When script exclusion is turned on, also add the
	 * script to the exclusion lists some optimizers read from filters.
	 */
	public static function optimizer_exclusions() {
		$selectors = array( '.dknm-ctoc--open', '.dknm-ctoc--short', '.dknm-ctoc__toggle', '.dknm-ctoc' );
		$add       = static function ( $items ) {
			return static function ( $current ) use ( $items ) {
				return array_merge( is_array( $current ) ? $current : array(), $items );
			};
		};

		// Autoptimize: never aggregate the inline style into a deferred file.
		add_filter(
			'autoptimize_filter_css_exclude',
			static function ( $current ) {
				return trim( (string) $current . ', dknm-ctoc-inline-css', ', ' );
			}
		);
		// WP Rocket: keep the inline style and the state selectors when Remove Unused CSS runs.
		add_filter( 'rocket_rucss_inline_content_exclusions', $add( array( '.dknm-ctoc' ) ) );
		add_filter( 'rocket_rucss_safelist', $add( $selectors ) );
		// LiteSpeed Cache: keep the state selectors in Unique CSS.
		add_filter( 'litespeed_ucss_whitelist', $add( $selectors ) );

		/** This filter is documented in includes/class-dknm-ctoc-frontend.php */
		if ( ! apply_filters( 'dknm_ctoc_exclude_from_optimizers', true ) ) {
			return;
		}
		$path = array( 'dk-table-of-contents-preview-toggle/assets/js/collapsible-toc' );
		foreach ( array( 'rocket_delay_js_exclusions', 'rocket_exclude_defer_js', 'rocket_exclude_js', 'litespeed_optm_js_defer_exc', 'litespeed_optimize_js_excludes' ) as $hook ) {
			add_filter( $hook, $add( $path ) );
		}
		foreach ( array( 'sgo_javascript_combine_exclude', 'sgo_js_async_exclude', 'sgo_js_minify_exclude' ) as $hook ) {
			add_filter( $hook, $add( array( self::SCRIPT_HANDLE ) ) );
		}
		add_filter(
			'autoptimize_filter_js_exclude',
			static function ( $current ) {
				return trim( (string) $current . ', dk-table-of-contents-preview-toggle/assets/js/collapsible-toc', ', ' );
			}
		);
	}
}
