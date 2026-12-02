<?php
/**
 * Uninstall: removes the only data this plugin stores, the per-user flag set
 * when an administrator dismisses the "Rank Math is not active" notice.
 * The plugin has no options, custom tables, transients or scheduled events.
 *
 * @package DK_Table_Of_Contents_Preview_Toggle
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_metadata( 'user', 0, 'dknm_ctoc_notice_dismissed', '', true );
