<?php
/**
 * Plugin Name:       DK Table of Contents Preview Toggle
 * Description:       Works with Rank Math's Table of Contents block: collapses it to a short preview with an accessible toggle button, with no layout shift. Not affiliated with, endorsed by, or sponsored by Rank Math.
 * Version:           1.0.3
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            DK New Media
 * Author URI:        https://dknewmedia.com/?utm_source=wordpress.org&utm_medium=plugin&utm_campaign=dk-table-of-contents-preview-toggle&utm_content=author
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dk-table-of-contents-preview-toggle
 *
 * @package DK_Table_Of_Contents_Preview_Toggle
 */

defined( 'ABSPATH' ) || exit;

define( 'DKNM_CTOC_VERSION', '1.0.3' );
define( 'DKNM_CTOC_FILE', __FILE__ );
define( 'DKNM_CTOC_DIR', plugin_dir_path( __FILE__ ) );
define( 'DKNM_CTOC_URL', plugin_dir_url( __FILE__ ) );
define( 'DKNM_CTOC_BLOCK', 'rank-math/toc-block' );

require_once DKNM_CTOC_DIR . 'includes/class-dknm-ctoc-frontend.php';
require_once DKNM_CTOC_DIR . 'includes/class-dknm-ctoc-admin.php';

add_action( 'init', array( 'DKNM_CTOC_Frontend', 'init' ), 99 );
add_action( 'init', array( 'DKNM_CTOC_Admin', 'init' ), 99 );
