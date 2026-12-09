<?php
/**
 * Brainy Website Builder uninstall policy.
 *
 * Settings are preserved by default so an accidental uninstall does not erase
 * project configuration, evidence history, or rollback metadata. Owners may
 * explicitly opt in to removal by defining BRAINY_BUILDER_DELETE_DATA in
 * wp-config.php before uninstalling.
 */
defined('ABSPATH') || exit;
defined('WP_UNINSTALL_PLUGIN') || exit;

if (!defined('BRAINY_BUILDER_DELETE_DATA') || !BRAINY_BUILDER_DELETE_DATA) {
    return;
}

$options = [
    'brainy_builder_state',
    'brainy_builder_pending_frontend_config',
    'brainy_builder_pending_update',
    'brainy_builder_update_history',
    'brainy_builder_plugin_update',
    'brainy_builder_repair_history',
    'brainy_builder_evidence_history',
    'brainy_builder_secrets',
    'brainy_builder_active_frontend_config',
    'brainy_builder_frontend_history',
    'brainy_builder_test_results',
    'brainy_builder_resilience_review',
    'brainy_builder_last_health_check',
];
foreach ($options as $option) {
    delete_option($option);
}
wp_clear_scheduled_hook('brainy_builder_health_check');
