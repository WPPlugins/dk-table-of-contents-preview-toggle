<?php
/**
 * Admin: a dismissible notice when Rank Math or its Table of Contents block
 * is not available. The plugin does nothing else in wp-admin.
 *
 * @package DK_Table_Of_Contents_Preview_Toggle
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin notice and dependency check.
 */
class DKNM_CTOC_Admin {

	const DISMISS_META   = 'dknm_ctoc_notice_dismissed';
	const DISMISS_ACTION = 'dknm_ctoc_dismiss_notice';

	/**
	 * Hook the notice and its dismiss handler.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'dismiss' ) );
	}

	/**
	 * Whether Rank Math is active.
	 *
	 * @return bool
	 */
	public static function rank_math_active() {
		return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
	}

	/**
	 * Whether the Rank Math Table of Contents block is registered.
	 *
	 * @return bool
	 */
	public static function block_available() {
		return self::rank_math_active() && WP_Block_Type_Registry::get_instance()->is_registered( DKNM_CTOC_BLOCK );
	}

	/**
	 * Show the notice on the Dashboard and Plugins screens to users who can
	 * manage plugins, until they dismiss it.
	 */
	public static function notice() {
		if ( self::block_available() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::DISMISS_META, true ) ) {
			return;
		}

		$message = self::rank_math_active()
			? __( 'DK Table of Contents Preview Toggle is idle: the Table of Contents block from the Rank Math SEO plugin is not available. Finish the Rank Math setup wizard and keep its Schema (Structured Data) module on.', 'dk-table-of-contents-preview-toggle' )
			: __( 'DK Table of Contents Preview Toggle is idle: it works with the Table of Contents block from the Rank Math SEO plugin, which is not active.', 'dk-table-of-contents-preview-toggle' );

		$url = wp_nonce_url(
			add_query_arg( 'action', self::DISMISS_ACTION, admin_url( 'admin-post.php' ) ),
			self::DISMISS_ACTION
		);

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%1$s</p><p><a href="%2$s">%3$s</a></p></div>',
			esc_html( $message ),
			esc_url( $url ),
			esc_html__( 'Dismiss this notice', 'dk-table-of-contents-preview-toggle' )
		);
	}

	/**
	 * Remember the dismissal for this user and go back.
	 */
	public static function dismiss() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'dk-table-of-contents-preview-toggle' ), 403 );
		}
		check_admin_referer( self::DISMISS_ACTION );
		update_user_meta( get_current_user_id(), self::DISMISS_META, 1 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' ) );
		exit;
	}
}
