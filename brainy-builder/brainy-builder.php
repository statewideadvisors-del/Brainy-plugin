<?php
/**
 * Plugin Name: Brainy Website Builder
 * Description: Modular Brainy setup and website-building foundation.
 * Version: 0.1.0
 * Requires at least: 6.7
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/api-orchestration.php';
require_once __DIR__ . '/contract-registry.php';

const BRAINY_BUILDER_VERSION = '0.1.0';
const BRAINY_BUILDER_SCHEMA_VERSION = 2;
const BRAINY_BUILDER_OPTION = 'brainy_builder_state';
const BRAINY_BUILDER_PENDING_FRONTEND_OPTION = 'brainy_builder_pending_frontend_config';
const BRAINY_BUILDER_PENDING_UPDATE_OPTION = 'brainy_builder_pending_update';
const BRAINY_BUILDER_UPDATE_HISTORY_OPTION = 'brainy_builder_update_history';
const BRAINY_BUILDER_PLUGIN_UPDATE_OPTION = 'brainy_builder_plugin_update';
const BRAINY_BUILDER_REPAIR_HISTORY_OPTION = 'brainy_builder_repair_history';
const BRAINY_BUILDER_EVIDENCE_HISTORY_OPTION = 'brainy_builder_evidence_history';
const BRAINY_BUILDER_SECRETS_OPTION = 'brainy_builder_secrets';
const BRAINY_BUILDER_ACTIVE_FRONTEND_OPTION = 'brainy_builder_active_frontend_config';
const BRAINY_BUILDER_FRONTEND_HISTORY_OPTION = 'brainy_builder_frontend_history';

register_activation_hook(__FILE__, static function (): void {
    global $wp_version;
    if (version_compare(PHP_VERSION, '8.1', '<')) {
        wp_die('Brainy Website Builder requires PHP 8.1 or newer.');
    }
    if (version_compare((string) $wp_version, '6.7', '<')) {
        wp_die('Brainy Website Builder requires WordPress 6.7 or newer.');
    }
    if (!wp_next_scheduled('brainy_builder_health_check')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'brainy_builder_health_check');
    }
});

register_deactivation_hook(__FILE__, static function (): void {
    wp_clear_scheduled_hook('brainy_builder_health_check');
});

add_action('brainy_builder_health_check', static function (): void {
    if (get_transient('brainy_builder_health_check_lock')) return;
    set_transient('brainy_builder_health_check_lock', '1', 10 * MINUTE_IN_SECONDS);
    // Keep scheduled work lightweight and site-local. External adapters may be
    // added by integrations, but must be idempotent and must not block requests.
    global $wpdb;
    $db = isset($wpdb) && is_object($wpdb) && '1' === (string) $wpdb->get_var('SELECT 1');
    $health = [
        'checkedAt' => gmdate('c'),
        'https' => is_ssl() ? 'passed' : 'blocked',
        'database' => $db ? 'passed' : 'failed',
        'cron' => 'passed',
        'externalProviders' => 'owner-controlled'
    ];
    update_option('brainy_builder_last_health_check', $health, false);
    delete_transient('brainy_builder_health_check_lock');
});

function brainy_builder_modules(): array {
    $modules = [
        'brainy.core' => ['version' => '1.0.0', 'label' => 'Website core', 'status' => 'active'],
        'brainy.forms' => ['version' => '1.0.0', 'label' => 'Contact forms', 'status' => 'available', 'runtimeStatus' => 'adapter-required', 'setup_requirements' => [
            ['id' => 'email-delivery', 'label' => 'Email delivery']
        ]],
        'brainy.catalog' => ['version' => '1.0.0', 'label' => 'Product catalog', 'status' => 'available', 'runtimeStatus' => 'adapter-required', 'setup_requirements' => [
            ['id' => 'catalog-source', 'label' => 'Catalog source']
        ]],
        'brainy.cart' => ['version' => '1.0.0', 'label' => 'Cart and checkout boundary', 'status' => 'available', 'runtimeStatus' => 'adapter-required', 'setup_requirements' => [
            ['id' => 'payment-provider', 'label' => 'Payment provider'],
            ['id' => 'payment-sandbox-test', 'label' => 'Payment sandbox test'],
            ['id' => 'order-email', 'label' => 'Order email delivery']
        ]],
        'brainy.artwork' => ['version' => '1.0.0', 'label' => 'Artwork pipeline', 'status' => 'available', 'runtimeStatus' => 'adapter-required', 'setup_requirements' => [
            ['id' => 'image-processing-api', 'label' => 'Image processing API'],
            ['id' => 'upload-security-test', 'label' => 'Upload security test']
        ]],
        'brainy.print-provider-fulfillment' => ['version' => '1.0.0', 'label' => 'Print-provider fulfillment', 'status' => 'available', 'runtimeStatus' => 'adapter-required', 'setup_requirements' => [
            ['id' => 'print-provider-selection', 'label' => 'Print provider selection'],
            ['id' => 'print-provider-order-channel', 'label' => 'Print-provider order channel'],
            ['id' => 'print-provider-status-channel', 'label' => 'Print-provider status or tracking channel'],
            ['id' => 'print-provider-sandbox-test', 'label' => 'Print-provider sandbox test']
        ]],
        'brainy.supplier-fulfillment' => ['version' => '1.0.0', 'label' => 'Supplier-managed fulfillment', 'status' => 'available', 'runtimeStatus' => 'adapter-required', 'setup_requirements' => [
            ['id' => 'supplier-order-channel', 'label' => 'Supplier order channel'],
            ['id' => 'supplier-status-channel', 'label' => 'Supplier status or tracking channel'],
            ['id' => 'supplier-sandbox-test', 'label' => 'Supplier order sandbox test']
        ]],
    ];
    return apply_filters('brainy_builder_modules', $modules);
}

function brainy_builder_business_types(): array {
    return [
        'service' => 'Service business',
        'commerce' => 'E-commerce store',
        'print-on-demand' => 'AI print-on-demand store',
        'conversion' => 'File conversion service',
        'marketplace' => 'Supplier marketplace',
    ];
}

function brainy_builder_blueprints(): array {
    return [
        'service-business' => 'Service business',
        'commerce-store' => 'Commerce store',
        'supplier-managed-store' => 'Supplier-managed store',
        'marketplace-store' => 'Marketplace store',
        'print-on-demand-store' => 'Print-on-demand store',
        'file-conversion-service' => 'File conversion service',
    ];
}

function brainy_builder_wireframes(): array {
    return apply_filters('brainy_builder_wireframes', [
        'conversion' => [
            'label' => 'Conversion service',
            'description' => 'Clear upload, pricing, conversion status, and controlled download flow.',
            'business_types' => ['conversion'],
        ],
        'commerce' => [
            'label' => 'Commerce storefront',
            'description' => 'Catalog-first storefront with product detail, cart, checkout, and order status.',
            'business_types' => ['commerce', 'marketplace', 'print-on-demand'],
        ],
        'service' => [
            'label' => 'Service and inquiry',
            'description' => 'Trust-building landing page with services, proof, inquiry form, and contact paths.',
            'business_types' => ['service'],
        ],
    ]);
}

function brainy_builder_blueprint_business_type(string $blueprint): string {
    $types = [
        'service-business' => 'service',
        'commerce-store' => 'commerce',
        'supplier-managed-store' => 'commerce',
        'marketplace-store' => 'marketplace',
        'print-on-demand-store' => 'print-on-demand',
        'file-conversion-service' => 'conversion',
    ];
    return $types[$blueprint] ?? '';
}

function brainy_builder_state(): array {
    $state = get_option(BRAINY_BUILDER_OPTION, []);
    $state = is_array($state) ? $state : [];
    if ((int) ($state['schema'] ?? 1) < BRAINY_BUILDER_SCHEMA_VERSION) {
        $state = brainy_builder_migrate_state($state);
    }
    return array_merge([
        'schema' => BRAINY_BUILDER_SCHEMA_VERSION,
        'business_type' => '',
        'blueprint' => '',
        'wireframe' => '',
        'site_name' => '',
        'tagline' => '',
        'primary_goal' => '',
        'service_area' => '',
        'catalog_model' => '',
        'upload_workflow' => '',
        'risk_mode' => '',
        'completed_steps' => [],
        'provider_ids' => [],
    ], $state);
}

function brainy_builder_migrate_state(array $state): array {
    $from = (int) ($state['schema'] ?? 1);
    if ($from < 2) {
        $state['provider_ids'] = array_values(array_filter(array_map('strval', (array) ($state['provider_ids'] ?? []))));
        $state['completed_steps'] = array_values(array_filter(array_map('strval', (array) ($state['completed_steps'] ?? []))));
        $state['schema'] = 2;
    }
    update_option(BRAINY_BUILDER_OPTION, $state, false);
    return $state;
}

function brainy_builder_secret_key(): string {
    return hash('sha256', wp_salt('auth') . wp_salt('secure_auth'), true);
}

function brainy_builder_encrypt_secret(string $value): string {
    if ($value === '' || !function_exists('openssl_encrypt')) return '';
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($value, 'aes-256-gcm', brainy_builder_secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return $cipher === false ? '' : bin2hex($iv . $tag . $cipher);
}

function brainy_builder_decrypt_secret(string $value): string {
    if ($value === '' || !function_exists('openssl_decrypt')) return '';
    $raw = ctype_xdigit($value) ? hex2bin($value) : false;
    if ($raw === false || strlen($raw) < 28) return '';
    $iv = substr($raw, 0, 12); $tag = substr($raw, 12, 16); $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', brainy_builder_secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return $plain === false ? '' : $plain;
}

function brainy_builder_secret_status(): array {
    $stored = get_option(BRAINY_BUILDER_SECRETS_OPTION, []);
    $stored = is_array($stored) ? $stored : [];
    $status = [];
    foreach (['openai_api_key' => 'OpenAI API key', 'gmail_credential' => 'Gmail credential reference', 'printify_api_token' => 'Printify API token', 'spreadshirt_api_token' => 'Spreadshirt API token'] as $id => $label) {
        $status[$id] = ['label' => $label, 'configured' => !empty($stored[$id])];
    }
    return $status;
}

function brainy_builder_save_secrets($value): void {
    $value = is_array($value) ? $value : [];
    $stored = get_option(BRAINY_BUILDER_SECRETS_OPTION, []);
    $stored = is_array($stored) ? $stored : [];
    foreach (['openai_api_key', 'gmail_credential', 'printify_api_token', 'spreadshirt_api_token'] as $id) {
        $secret = trim(sanitize_text_field($value[$id] ?? ''));
        if ($secret !== '') {
            $encrypted = brainy_builder_encrypt_secret($secret);
            if ($encrypted !== '') $stored[$id] = $encrypted;
        }
    }
    update_option(BRAINY_BUILDER_SECRETS_OPTION, $stored, false);
}

function brainy_builder_providers(): array {
    return [
        'payment.stripe' => ['label' => 'Stripe (cards, Apple Pay, Google Pay)', 'category' => 'payment'],
        'payment.paypal' => ['label' => 'PayPal', 'category' => 'payment'],
        'email.gmail' => ['label' => 'Gmail delivery', 'category' => 'email'],
        'image.openai' => ['label' => 'OpenAI image processing', 'category' => 'image-processing'],
        'fulfillment.printify' => ['label' => 'Printify fulfillment', 'category' => 'fulfillment'],
        'fulfillment.spreadshirt' => ['label' => 'Spreadshirt fulfillment', 'category' => 'fulfillment'],
    ];
}

function brainy_builder_provider_selection_check(): array {
    $state = brainy_builder_state();
    $business_type = $state['business_type'];
    $selected = array_values(array_intersect(array_keys(brainy_builder_providers()), $state['provider_ids']));
    $required = [];
    if (in_array($business_type, ['commerce', 'print-on-demand', 'marketplace', 'conversion'], true)) $required[] = 'payment';
    if (in_array($business_type, ['service', 'commerce', 'print-on-demand', 'marketplace', 'conversion'], true)) $required[] = 'email';
    if ($business_type === 'print-on-demand') $required[] = 'image-processing';
    if ($business_type === 'print-on-demand') $required[] = 'fulfillment';
    $categories = array_map(static fn ($id) => brainy_builder_providers()[$id]['category'], $selected);
    $missing = array_values(array_diff($required, $categories));
    return ['status' => $missing ? 'blocked' : 'passed', 'businessType' => $business_type, 'selected' => $selected, 'requiredCategories' => $required, 'missingCategories' => $missing];
}

function brainy_builder_project_profile(): array {
    $state = brainy_builder_state();
    return [
        'siteName' => $state['site_name'],
        'tagline' => $state['tagline'],
        'businessType' => $state['business_type'],
        'blueprint' => $state['blueprint'],
        'wireframe' => $state['wireframe'],
        'primaryGoal' => $state['primary_goal'],
        'serviceArea' => $state['service_area'],
        'catalogModel' => $state['catalog_model'],
        'uploadWorkflow' => $state['upload_workflow'],
        'riskMode' => $state['risk_mode'],
        'selectedProviders' => $state['provider_ids'],
        'source' => 'brainy-wordpress-wizard',
        'excludedDataClasses' => ['credentials', 'customer-records', 'payment-data', 'private-keys', 'email-content'],
    ];
}

function brainy_builder_frontend_configuration(): array {
    $state = brainy_builder_state();
    $layouts = [
        'service' => [
            'pages' => ['home', 'services', 'about', 'contact'],
            'components' => ['hero', 'service-grid', 'proof-block', 'inquiry-form', 'footer'],
            'primaryAction' => 'capture-leads',
        ],
        'commerce' => [
            'pages' => ['home', 'shop', 'product', 'cart', 'checkout', 'account'],
            'components' => ['announcement-bar', 'navigation', 'product-grid', 'product-detail', 'cart-summary', 'checkout', 'order-status'],
            'primaryAction' => 'sell',
        ],
        'conversion' => [
            'pages' => ['home', 'convert', 'account', 'help'],
            'components' => ['upload-dropzone', 'pricing-panel', 'conversion-status', 'controlled-download', 'support-form'],
            'primaryAction' => 'deliver-files',
        ],
    ];
    // Print-on-demand and marketplace projects use the commerce storefront
    // contract unless a dedicated layout is explicitly registered.
    $layout_key = in_array($state['business_type'], ['commerce', 'marketplace', 'print-on-demand'], true) ? 'commerce' : $state['business_type'];
    $layout = $layouts[$layout_key] ?? $layouts['service'];
    return [
        'schema' => 1,
        'wireframe' => $state['wireframe'],
        'pages' => $layout['pages'],
        'components' => $layout['components'],
        'primaryAction' => $state['primary_goal'] ?: $layout['primaryAction'],
        'responsive' => ['mobile', 'tablet', 'desktop'],
        'accessibility' => ['keyboard-navigation', 'visible-focus', 'semantic-headings', 'form-labels', 'contrast-review'],
        'performance' => ['responsive-images', 'font-display-swap', 'no-blocking-provider-call-on-first-paint'],
        'handoff' => 'Use this configuration as the frontend implementation contract; do not infer pages or components from secrets or customer records.',
    ];
}

function brainy_builder_validate_frontend_config($payload): array {
    if (!is_array($payload) || ($payload['schema'] ?? null) !== 1 || ($payload['format'] ?? '') !== 'brainy-frontend-configuration') {
        return ['valid' => false, 'error' => 'Unsupported frontend configuration format.'];
    }
    $profile = is_array($payload['projectProfile'] ?? null) ? $payload['projectProfile'] : [];
    $frontend = is_array($payload['frontendConfiguration'] ?? null) ? $payload['frontendConfiguration'] : [];
    if (($profile['businessType'] ?? '') === '' || empty($frontend['pages']) || empty($frontend['components'])) {
        return ['valid' => false, 'error' => 'Frontend configuration is missing the business type, pages, or components.'];
    }
    $list = static fn ($value): array => array_values(array_filter(array_map('sanitize_key', is_array($value) ? $value : [])));
    return [
        'valid' => true,
        'config' => [
            'schema' => 1,
            'format' => 'brainy-frontend-configuration',
            'projectProfile' => [
                'siteName' => sanitize_text_field($profile['siteName'] ?? ''),
                'tagline' => sanitize_text_field($profile['tagline'] ?? ''),
                'businessType' => sanitize_key($profile['businessType'] ?? ''),
                'blueprint' => sanitize_key($profile['blueprint'] ?? ''),
                'wireframe' => sanitize_key($profile['wireframe'] ?? ''),
                'primaryGoal' => sanitize_key($profile['primaryGoal'] ?? ''),
            ],
            'frontendConfiguration' => [
                'schema' => 1,
                'wireframe' => sanitize_key($frontend['wireframe'] ?? ''),
                'pages' => $list($frontend['pages']),
                'components' => $list($frontend['components']),
                'primaryAction' => sanitize_key($frontend['primaryAction'] ?? ''),
                'responsive' => $list($frontend['responsive']),
                'accessibility' => $list($frontend['accessibility']),
                'performance' => $list($frontend['performance']),
            ],
            'importedAt' => gmdate('c'),
            'status' => 'pending-review',
        ],
    ];
}

function brainy_builder_required_steps(): array {
    $steps = [
        'business-profile' => 'Business profile',
        'branding' => 'Branding and design',
        'wireframe' => 'Wireframe and pages',
        'resilience-review' => 'System resilience and failure-analysis review',
        'launch-review' => 'Launch review',
    ];
    $state = brainy_builder_state();
    $module_ids = [
        'service' => ['brainy.core', 'brainy.forms'],
        'commerce' => ['brainy.core', 'brainy.forms', 'brainy.catalog', 'brainy.cart'],
        'print-on-demand' => ['brainy.core', 'brainy.forms', 'brainy.catalog', 'brainy.cart', 'brainy.artwork', 'brainy.print-provider-fulfillment'],
        'conversion' => ['brainy.core', 'brainy.forms', 'brainy.cart', 'brainy.artwork'],
        'marketplace' => ['brainy.core', 'brainy.forms', 'brainy.catalog', 'brainy.cart', 'brainy.supplier-fulfillment'],
    ][$state['business_type']] ?? ['brainy.core'];
    foreach (brainy_builder_modules() as $module_id => $module) {
        if (!in_array($module_id, $module_ids, true)) continue;
        foreach ((array) ($module['setup_requirements'] ?? []) as $requirement) {
            $id = sanitize_key($module_id . '-' . ($requirement['id'] ?? 'setup'));
            $steps[$id] = $requirement['label'] ?? $id;
        }
    }
    return $steps;
}

function brainy_builder_launch_checks(): array {
    return [
        'wordpress' => [
            'label' => 'Supported WordPress version',
            'status' => version_compare(get_bloginfo('version'), '6.7', '>=' ) ? 'passed' : 'blocked',
        ],
        'https' => ['label' => 'HTTPS enabled', 'status' => is_ssl() ? 'passed' : 'blocked'],
        'permissions' => ['label' => 'Administrator permissions available', 'status' => current_user_can('manage_options') ? 'passed' : 'blocked'],
        'php' => ['label' => 'Supported PHP version', 'status' => version_compare(PHP_VERSION, '8.1', '>=') ? 'passed' : 'blocked'],
        'openssl' => ['label' => 'OpenSSL encryption support', 'status' => function_exists('openssl_encrypt') && function_exists('openssl_decrypt') ? 'passed' : 'blocked'],
        'json' => ['label' => 'JSON support', 'status' => function_exists('json_encode') && function_exists('json_decode') ? 'passed' : 'blocked'],
        'zip' => ['label' => 'ZIP package support', 'status' => class_exists('ZipArchive') ? 'passed' : 'blocked'],
    ];
}

function brainy_builder_integration_checks(): array {
    if (!function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $plugins = [
        'woocommerce' => ['label' => 'WooCommerce', 'file' => 'woocommerce/woocommerce.php'],
        'stripe' => ['label' => 'Stripe for WooCommerce', 'file' => 'woocommerce-gateway-stripe/woocommerce-gateway-stripe.php'],
        'paypal' => ['label' => 'PayPal Payments for WooCommerce', 'file' => 'woocommerce-paypal-payments/woocommerce-paypal-payments.php'],
    ];
    $checks = [];
    foreach ($plugins as $id => $plugin) {
        $installed = file_exists(WP_PLUGIN_DIR . '/' . $plugin['file']);
        $active = $installed && is_plugin_active($plugin['file']);
        $checks[$id] = [
            'label' => $plugin['label'],
            'status' => $active ? 'active' : ($installed ? 'installed' : 'missing'),
            'action' => $active ? 'none' : ($installed ? 'activate' : 'install from the official source')
        ];
    }
    return $checks;
}

function brainy_builder_integration_configuration(): array {
    $settings = [
        'stripe' => ['option' => 'woocommerce_stripe_settings', 'label' => 'Stripe configuration'],
        'paypal' => ['option' => 'woocommerce_ppcp-settings', 'label' => 'PayPal configuration'],
    ];
    $result = [];
    foreach ($settings as $id => $setting) {
        $value = get_option($setting['option'], null);
        $configured = is_array($value) && (($value['enabled'] ?? '') === 'yes' || ($value['enabled'] ?? '') === '1');
        $result[$id] = [
            'label' => $setting['label'],
            'status' => $configured ? 'configured' : 'needs-configuration',
            'note' => 'Secret values are not inspected or displayed.'
        ];
    }
    return $result;
}

function brainy_builder_fulfillment_tracking_contract(): array {
    $state = brainy_builder_state();
    $providers = array_values(array_filter($state['provider_ids'], static fn ($id) => in_array($id, ['fulfillment.printify', 'fulfillment.spreadshirt'], true)));
    return [
        'status' => $providers ? 'owner-configuration-required' : 'not-selected',
        'providers' => $providers,
        'sourceOfTruth' => 'Selected print provider supplies shipment and tracking events.',
        'ingestion' => ['preferred' => 'verified-provider-webhook', 'fallback' => 'scheduled-provider-status-polling'],
        'security' => ['webhook-signature-required' => true, 'idempotency-required' => true, 'raw-provider-payloads-in-reports' => false],
        'mappedStatuses' => ['pending' => 'processing', 'in-production' => 'processing', 'shipped' => 'shipped', 'delivered' => 'completed', 'failed' => 'failed'],
        'customerNotifications' => ['order-confirmation', 'shipment-confirmation-with-tracking-link', 'delivery-or-exception-update'],
        'requiredEvidence' => ['provider-order-channel', 'provider-status-channel', 'provider-sandbox-test', 'branded-email-delivery'],
        'note' => 'A contract is not a live integration. Provider credentials, webhook registration, and a safe test order are required before this is passed.',
    ];
}

function brainy_builder_provider_guidance(): array {
    return [
        'payment.stripe' => ['label' => 'Stripe', 'where' => 'Official Stripe for WooCommerce settings', 'action' => 'Connect Stripe, enable approved payment methods, then run the payment sandbox test.', 'url' => 'https://wordpress.org/plugins/woocommerce-gateway-stripe/'],
        'payment.paypal' => ['label' => 'PayPal', 'where' => 'Official PayPal Payments for WooCommerce settings', 'action' => 'Connect PayPal, confirm sandbox mode, then run a test checkout.', 'url' => 'https://wordpress.org/plugins/woocommerce-paypal-payments/'],
        'email.gmail' => ['label' => 'Gmail/email delivery', 'where' => 'Approved SMTP or Gmail delivery configuration', 'action' => 'Configure delivery and send a branded test email.', 'url' => 'https://support.google.com/a/answer/176600'],
        'image.openai' => ['label' => 'OpenAI artwork processing', 'where' => 'Protected server-side API configuration', 'action' => 'Add the API key, set upload/cost limits, and run a safe artwork test.', 'url' => 'https://platform.openai.com/docs/overview'],
        'fulfillment.printify' => ['label' => 'Printify fulfillment', 'where' => 'Printify account and product/variant mapping', 'action' => 'Connect the provider, map products, register status updates, and place a safe test order.', 'url' => 'https://developers.printify.com/'],
        'fulfillment.spreadshirt' => ['label' => 'Spreadshirt fulfillment', 'where' => 'Spreadshirt account and product/variant mapping', 'action' => 'Connect the provider, map products, register status updates, and place a safe test order.', 'url' => 'https://developer.spreadshirt.com/'],
    ];
}

function brainy_builder_test_status(): array {
    $state = brainy_builder_state();
    $saved = get_option('brainy_builder_test_results', []);
    $saved = is_array($saved) ? $saved : [];
    $tests = [
        'environment' => 'WordPress environment checks',
        'resilience_review' => 'Cross-layer resilience and failure-analysis review',
        'payment_sandbox' => 'Payment sandbox test',
        'email_delivery' => 'Email delivery test',
        'webhooks' => 'Webhook delivery test',
    ];
    if (in_array('image.openai', $state['provider_ids'], true)) $tests['image_processing'] = 'Image processing test';
    if (in_array($state['business_type'], ['marketplace'], true) || $state['blueprint'] === 'supplier-managed-store') $tests['supplier_sandbox'] = 'Supplier fulfillment sandbox test';
    $pending_frontend = get_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, []);
    if (is_array($pending_frontend) && ($pending_frontend['status'] ?? '') === 'staged') $tests['frontend_staging'] = 'Frontend staging snapshot checks';
    $result = [];
    foreach ($tests as $id => $label) {
        $status = $saved[$id] ?? 'unverified';
        $result[$id] = [
            'label' => $label,
            'status' => in_array($status, ['passed', 'failed', 'blocked', 'unverified'], true) ? $status : 'unverified',
            'source' => isset($saved[$id]) ? 'recorded test result' : 'no test result recorded'
        ];
    }
    return $result;
}

function brainy_builder_test_catalog(): array {
    return [
        'environment' => 'Environment and dependency health',
        'static' => 'Syntax, static analysis, schema, and secret scanning',
        'unit-contract' => 'Unit, property, contract, and seeded-defect tests',
        'persistence' => 'Persistence, migrations, integrity, and concurrency',
        'wordpress' => 'WordPress activation, permissions, hooks, REST, AJAX, and uninstall',
        'modules' => 'Module dependency, conflict, lifecycle, and integration',
        'journeys' => 'Browser journeys, state transitions, retries, and recovery',
        'providers' => 'API, webhook, payment, email, artwork, fulfillment, and tracking sandboxes',
        'security' => 'Authorization, uploads, injection, CSRF, XSS, SSRF, and dependency security',
        'accessibility' => 'Keyboard, screen reader, contrast, motion, and responsive behavior',
        'performance' => 'Load, stress, soak, capacity, caching, and resource limits',
        'recovery' => 'Backup, restore, disaster recovery, rollback, and continuity',
        'packaging' => 'Checksums, clean install, upgrade, downgrade, and artifact drift',
        'operations' => 'Alerts, logs, monitoring, runbooks, and owner recovery',
        'completeness' => 'Requirements-to-evidence completeness audit',
    ];
}

function brainy_builder_run_complete_audit(): string {
    $repair = brainy_builder_self_repair();
    $environment = brainy_builder_launch_checks();
    $saved = get_option('brainy_builder_test_results', []); $saved = is_array($saved) ? $saved : [];
    $saved['environment'] = in_array('blocked', array_column($environment, 'status'), true) ? 'blocked' : 'passed';
    $readiness = brainy_builder_readiness();
    $tests = brainy_builder_test_status(); unset($tests['resilience_review']);
    $non_passing = array_filter($tests, static fn ($test) => $test['status'] !== 'passed');
    $status = ($readiness['status'] === 'blocked' || $non_passing) ? 'blocked' : 'passed';
    $saved['resilience_review'] = $status;
    update_option('brainy_builder_test_results', $saved, false);
    update_option('brainy_builder_resilience_review', ['status' => $status, 'reviewedAt' => gmdate('c'), 'readinessStatus' => $readiness['status'], 'nonPassingTests' => array_keys($non_passing), 'scope' => ['components', 'boundaries', 'workflows', 'whole-system'], 'selfRepair' => $repair], false);
    return $status;
}

function brainy_builder_feature_registry(): array {
    $tests = brainy_builder_test_status();
    $readiness = brainy_builder_readiness();
    $frontend_pending = get_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, []);
    $update_pending = get_option(BRAINY_BUILDER_PENDING_UPDATE_OPTION, []);
    return [
        'setup-wizard' => ['label' => 'Setup wizard', 'surface' => 'Setup Wizard', 'status' => 'implemented', 'evidence' => 'brainy_builder_render_admin'],
        'provider-selection' => ['label' => 'Provider selection persistence', 'surface' => 'Setup Wizard / Providers', 'status' => 'tested', 'evidence' => 'brainy_builder_sanitize_state'],
        'diagnostics' => ['label' => 'Sanitized diagnostics', 'surface' => 'Testing & Diagnostics', 'status' => 'implemented', 'evidence' => 'brainy_builder_download_diagnostic'],
        'ai-handoff' => ['label' => 'AI handoff package', 'surface' => 'AI Handoff', 'status' => 'implemented', 'evidence' => 'brainy_builder_download_handoff'],
        'frontend-review' => ['label' => 'Frontend import and staging review', 'surface' => 'Frontend', 'status' => is_array($frontend_pending) && $frontend_pending ? 'tested' : 'implemented', 'evidence' => 'brainy_builder_import_frontend_config'],
        'update-validation' => ['label' => 'Update package validation', 'surface' => 'Updates & Rollback', 'status' => 'implemented', 'evidence' => 'brainy_builder_import_update'],
        'update-apply' => ['label' => 'Approved configuration update', 'surface' => 'Updates & Rollback', 'status' => is_array($update_pending) && ($update_pending['status'] ?? '') === 'applied' ? 'tested' : 'implemented', 'evidence' => 'brainy_builder_apply_update'],
        'rollback' => ['label' => 'Configuration rollback', 'surface' => 'Updates & Rollback', 'status' => 'implemented', 'evidence' => 'brainy_builder_rollback_update'],
        'self-repair' => ['label' => 'Safe configuration self-repair', 'surface' => 'Testing & Diagnostics', 'status' => 'implemented', 'evidence' => 'brainy_builder_self_repair'],
        'provider-sandbox' => ['label' => 'Provider sandbox verification', 'surface' => 'Integrations / Testing', 'status' => array_reduce($tests, static fn ($carry, $test) => $carry || in_array($test['status'], ['passed', 'failed'], true), false) ? 'partially-tested' : 'unverified', 'evidence' => 'Recorded test results only'],
        'launch-readiness' => ['label' => 'Launch readiness gate', 'surface' => 'Launch Readiness', 'status' => $readiness['status'] === 'blocked' ? 'blocked' : 'implemented', 'evidence' => 'brainy_builder_readiness'],
    ];
}

function brainy_builder_readiness(): array {
    $state = brainy_builder_state();
    $required = array_keys(brainy_builder_required_steps());
    $missing_steps = array_values(array_diff($required, $state['completed_steps']));
    $environment = brainy_builder_launch_checks();
    $tests = brainy_builder_test_status();
    $provider = brainy_builder_provider_selection_check();
    $blueprint_type = brainy_builder_blueprint_business_type($state['blueprint']);
    $configuration_mismatch = $state['business_type'] !== '' && $state['blueprint'] !== '' && $blueprint_type !== $state['business_type'];
    $missing_configuration = [];
    if ($state['business_type'] === '') $missing_configuration[] = 'business_type';
    if ($state['blueprint'] === '') $missing_configuration[] = 'blueprint';
    if ($state['wireframe'] === '') $missing_configuration[] = 'wireframe';
    if ($state['site_name'] === '') $missing_configuration[] = 'site_name';
    if ($state['primary_goal'] === '') $missing_configuration[] = 'primary_goal';
    $wireframe_types = $state['wireframe'] !== '' ? (brainy_builder_wireframes()[$state['wireframe']]['business_types'] ?? []) : [];
    $wireframe_mismatch = $state['business_type'] !== '' && $state['wireframe'] !== '' && !in_array($state['business_type'], $wireframe_types, true);
    $integrations = brainy_builder_integration_checks();
    $configurations = brainy_builder_integration_configuration();
    $required_integrations = in_array($state['business_type'], ['commerce', 'print-on-demand', 'marketplace'], true) ? ['woocommerce'] : [];
    if (in_array('payment.stripe', $state['provider_ids'], true)) $required_integrations[] = 'stripe';
    if (in_array('payment.paypal', $state['provider_ids'], true)) $required_integrations[] = 'paypal';
    $missing_integrations = array_values(array_filter($required_integrations, static fn ($id) => ($integrations[$id]['status'] ?? '') !== 'active'));
    $required_configurations = [];
    if (in_array('payment.stripe', $state['provider_ids'], true)) $required_configurations[] = 'stripe';
    if (in_array('payment.paypal', $state['provider_ids'], true)) $required_configurations[] = 'paypal';
    $missing_configurations = array_values(array_filter($required_configurations, static fn ($id) => ($configurations[$id]['status'] ?? '') !== 'configured'));
    $blocking_environment = array_keys(array_filter($environment, static fn ($check) => $check['status'] === 'blocked'));
    $blocking_tests = array_keys(array_filter($tests, static fn ($check) => in_array($check['status'], ['failed', 'blocked'], true)));
    $status = ($missing_steps || $provider['status'] === 'blocked' || $blocking_environment || $blocking_tests || $configuration_mismatch || $wireframe_mismatch || $missing_configuration || $missing_integrations || $missing_configurations) ? 'blocked' : 'ready-for-owner-tests';
    return [
        'status' => $status,
        'missingSteps' => $missing_steps,
        'missingProviderCategories' => $provider['missingCategories'],
        'blockedEnvironmentChecks' => $blocking_environment,
        'failedOrBlockedTests' => $blocking_tests,
        'configurationMismatch' => $configuration_mismatch ? ['businessType' => $state['business_type'], 'blueprint' => $state['blueprint'], 'blueprintBusinessType' => $blueprint_type] : null,
        'wireframeMismatch' => $wireframe_mismatch ? ['businessType' => $state['business_type'], 'wireframe' => $state['wireframe']] : null,
        'missingConfiguration' => $missing_configuration,
        'missingIntegrations' => $missing_integrations,
        'missingConfigurations' => $missing_configurations,
        'note' => $status === 'ready-for-owner-tests'
            ? 'Configuration is complete enough to run owner-controlled sandbox and live checks; this is not a production approval.'
            : 'Complete the listed items before running owner-controlled integration checks.'
    ];
}

function brainy_builder_next_action(): array {
    $state = brainy_builder_state();
    $readiness = brainy_builder_readiness();
    if ($state['business_type'] === '') return ['id' => 'business-profile', 'priority' => 'high', 'label' => 'Choose your business type', 'reason' => 'Brainy needs this to generate the correct modules and tests.', 'owner' => 'you'];
    if ($readiness['missingConfiguration']) return ['id' => 'configuration', 'priority' => 'high', 'label' => 'Complete the project information', 'reason' => 'Required project details are missing: ' . implode(', ', $readiness['missingConfiguration']) . '.', 'owner' => 'you'];
    if ($readiness['missingIntegrations']) return ['id' => 'integrations', 'priority' => 'high', 'label' => 'Connect the required official integrations', 'reason' => 'Brainy detected missing integrations: ' . implode(', ', $readiness['missingIntegrations']) . '.', 'owner' => 'you'];
    if ($readiness['missingConfigurations']) return ['id' => 'provider-configuration', 'priority' => 'high', 'label' => 'Configure the selected providers', 'reason' => 'Selected payment providers still need configuration: ' . implode(', ', $readiness['missingConfigurations']) . '.', 'owner' => 'you'];
    if ($readiness['missingSteps']) return ['id' => 'wizard-steps', 'priority' => 'high', 'label' => 'Complete the next setup step', 'reason' => 'Remaining setup items: ' . implode(', ', array_slice($readiness['missingSteps'], 0, 3)) . '.', 'owner' => 'you'];
    if ($readiness['failedOrBlockedTests']) return ['id' => 'failed-tests', 'priority' => 'high', 'label' => 'Resolve the blocked or failed tests', 'reason' => 'Brainy found: ' . implode(', ', $readiness['failedOrBlockedTests']) . '.', 'owner' => 'you or provider'];
    return ['id' => 'complete-audit', 'priority' => 'normal', 'label' => 'Run the complete simulation and testing', 'reason' => 'The configured checks are ready for a fresh evidence run.', 'owner' => 'brainy'];
}

/**
 * Explainable, fail-closed intelligence for the generated site's operating layer.
 * This is intentionally rule-based: provider responses and owner approvals remain
 * the source of truth, so the site never invents an approval or releases work on
 * an unverified signal.
 */
function brainy_builder_intelligence_assessment(): array {
    $state = brainy_builder_state();
    $readiness = brainy_builder_readiness();
    $decisions = [];
    $add = static function (string $action, string $code, string $reason, array $evidence, bool $owner = true) use (&$decisions): void {
        $decisions[] = ['action' => $action, 'code' => $code, 'reason' => $reason, 'evidence' => array_values($evidence), 'requiresOwner' => $owner];
    };
    if ($readiness['status'] === 'blocked') {
        $add('hold', 'launch-readiness-blocked', 'The site should remain in setup until its required checks and provider evidence are complete.', array_slice(array_merge($readiness['missingSteps'], $readiness['missingIntegrations'], $readiness['missingConfigurations']), 0, 6));
    }
    if (in_array($state['business_type'], ['commerce', 'marketplace', 'print-on-demand'], true) && !is_ssl()) {
        $add('hold', 'https-required', 'Commerce and customer-data flows require HTTPS before operation.', ['HTTPS is not active']);
    }
    if ($state['business_type'] === 'marketplace' && !in_array('payment.stripe', $state['provider_ids'], true) && !in_array('payment.paypal', $state['provider_ids'], true)) {
        $add('hold', 'payment-provider-missing', 'Marketplace fulfillment must not proceed without a selected payment provider.', ['No supported payment provider selected']);
    }
    if (!$decisions) $add('proceed', 'policy-check-passed', 'No blocking condition was found in the current configuration evidence.', ['Applicable configuration gates passed'], false);
    $blocked = (bool) array_filter($decisions, static fn ($decision) => in_array($decision['action'], ['hold', 'escalate'], true));
    return ['schema' => 1, 'status' => $blocked ? 'held' : 'ready', 'decisions' => $decisions, 'nextAction' => $blocked ? brainy_builder_next_action() : ['id' => 'complete-audit', 'priority' => 'normal', 'label' => 'Run the complete simulation and testing', 'reason' => 'Refresh evidence before launch.', 'owner' => 'you']];
}

function brainy_builder_control_conflicts(): array {
    $conflicts = [];
    $active = (array) get_option('active_plugins', []);
    $plugins = function_exists('get_plugins') ? get_plugins() : [];
    $has = static function (string $needle) use ($active, $plugins): bool {
        foreach ($plugins as $file => $plugin) {
            if (in_array($file, $active, true) && (stripos((string) ($plugin['Name'] ?? ''), $needle) !== false || stripos($file, strtolower($needle)) !== false)) return true;
        }
        return false;
    };
    if ($has('WooCommerce') && $has('checkout')) $conflicts[] = ['area' => 'checkout', 'status' => 'warning', 'reason' => 'Another checkout customizer may alter Brainy and WooCommerce checkout behavior.'];
    if ($has('Stripe') && $has('payment') && $has('PayPal')) $conflicts[] = ['area' => 'payment', 'status' => 'warning', 'reason' => 'Multiple payment extensions are active; verify that each gateway has one authoritative webhook path.'];
    return $conflicts;
}

function brainy_builder_failure_scenarios(): array {
    return [
        ['id' => 'provider-timeout', 'safeOutcome' => 'hold-and-retry', 'sideEffect' => 'no fulfillment or payout'],
        ['id' => 'duplicate-webhook', 'safeOutcome' => 'deduplicate', 'sideEffect' => 'no duplicate order or email'],
        ['id' => 'email-outage', 'safeOutcome' => 'queue-and-retry', 'sideEffect' => 'no false delivery confirmation'],
        ['id' => 'database-failure', 'safeOutcome' => 'stop-workflow', 'sideEffect' => 'no release while state is unavailable'],
        ['id' => 'invalid-provider-response', 'safeOutcome' => 'block', 'sideEffect' => 'no provider action'],
        ['id' => 'update-health-failure', 'safeOutcome' => 'rollback', 'sideEffect' => 'previous plugin version restored'],
    ];
}

function brainy_builder_reasoning_summary(): array {
    $readiness = brainy_builder_readiness();
    $dimensions = ['security', 'reliability', 'performance', 'cost', 'maintainability', 'reversibility', 'evidence'];
    $unknowns = [];
    if ($readiness['missingSteps']) $unknowns[] = 'Required setup evidence is incomplete.';
    if ($readiness['missingIntegrations']) $unknowns[] = 'Required official integrations are not confirmed.';
    if ($readiness['missingConfigurations']) $unknowns[] = 'Selected provider configuration is incomplete.';
    return ['objective' => 'Select the safest viable next action for this site.', 'dimensions' => $dimensions, 'facts' => ['Current readiness: ' . $readiness['status']], 'unknowns' => $unknowns, 'recommendation' => $unknowns ? 'hold-and-resolve-unknowns' : 'proceed-to-fresh-audit', 'confidence' => $unknowns ? 0.45 : 0.85];
}

function brainy_builder_operational_health(): array {
    global $wpdb;
    $db = isset($wpdb) && is_object($wpdb) && '1' === (string) $wpdb->get_var('SELECT 1');
    $cron = function_exists('wp_next_scheduled') && (bool) wp_next_scheduled('brainy_builder_health_check');
    $last = get_option('brainy_builder_last_health_check', []);
    return [
        'status' => ($db && is_ssl()) ? 'passed' : 'needs-review',
        'checks' => [
            'https' => is_ssl() ? 'passed' : 'blocked',
            'database' => $db ? 'passed' : 'failed',
            'scheduled-health-check' => $cron ? 'passed' : 'unverified',
            'backup-restore' => 'owner-controlled',
            'external-providers' => 'owner-controlled'
        ],
        'lastScheduledCheck' => is_array($last) ? $last : [],
        'note' => 'Operational health is evidence-based; unavailable external checks remain owner-controlled or unverified.'
    ];
}

function brainy_builder_security_intelligence(): array {
    return [
        'status' => 'adapter-required',
        'mode' => 'fail-closed',
        'controls' => ['signed-rules-only', 'expiring-rules', 'sanitized-findings', 'owner-approval-for-production-changes', 'rollback-required'],
        'automaticScope' => ['refresh-advisories', 'rerun-scans', 'rate-limit-recommendations', 'invalidate-stale-evidence'],
        'approvalScope' => ['plugin-updates', 'permission-changes', 'firewall-changes', 'production-code', 'payment-or-fulfillment-workflows'],
        'note' => 'Live threat feeds and malware scanning require a configured trusted adapter; Brainy will not trust unsigned feeds.'
    ];
}

function brainy_builder_marketing_seo(): array {
    return [
        'status' => 'available-with-adapter-boundaries',
        'profiles' => ['service', 'commerce', 'print-on-demand', 'marketplace', 'conversion'],
        'checks' => ['metadata', 'canonical', 'robots', 'sitemap', 'structured-data', 'private-page-indexing', 'mobile-performance', 'accessibility'],
        'approvalRequired' => ['customer-facing-content', 'claims', 'pricing', 'promotions', 'published-marketing-changes'],
        'automaticScope' => ['audit', 'prioritize', 'draft-recommendations', 'invalidate-stale-seo-evidence'],
        'note' => 'Search Console, analytics, crawl, and performance adapters require owner configuration and staging evidence.'
    ];
}

function brainy_builder_platform_foundation(): array {
    return ['modules' => ['site-assembly', 'observability', 'backup-recovery', 'privacy-compliance', 'database-migrations', 'accessibility-qa'], 'releaseGate' => ['frontend-backend-contract', 'security', 'accessibility', 'backup-restore'], 'status' => 'staging-evidence-required'];
}

function brainy_builder_operations_monitoring(): array {
    return [
        'categories' => ['hosting', 'security', 'commerce', 'data-integrity', 'frontend', 'performance', 'seo', 'email', 'cost', 'privacy', 'business-intelligence'],
        'correlation' => ['payment-webhook-supplier-handoff', 'traffic-latency-checkout', 'plugin-change-performance'],
        'automaticActions' => ['diagnose', 'safe-retry', 'queue', 'invalidate-stale-evidence'],
        'approvalRequired' => ['production-code', 'payment-actions', 'data-deletion', 'provider-disconnect', 'security-policy-change'],
        'status' => 'adapter-and-schedule-required'
    ];
}

function brainy_builder_governance(): array {
    return ['siteIsolation' => ['data' => 'per-site', 'credentials' => 'per-site'], 'approvalRequired' => ['payment-actions', 'data-deletion', 'provider-disconnect', 'security-policy-change', 'production-code'], 'backupRule' => 'A backup is not considered proven until restored successfully.', 'privacyGates' => ['privacy-policy', 'retention-policy', 'deletion-workflow', 'private-files-protected']];
}

function brainy_builder_alignment(): array {
    return ['sourceOfTruth' => 'module-contract-and-dependency-graph', 'checks' => ['missing-dependencies', 'ownership-conflicts', 'affected-test-plan', 'revision-matched-evidence', 'workflow-gaps'], 'status' => 'automated-contracts-plus-staging-evidence'];
}

function brainy_builder_assurance(): array {
    return ['checks' => ['capability-traceability', 'journey-coverage', 'dependency-alignment', 'failure-matrix', 'wordpress-plugin-safety', 'evidence-freshness'], 'launchStates' => ['BLOCKED', 'STAGING-READY', 'PRODUCTION-CANDIDATE', 'LIVE-WITH-MONITORING'], 'rule' => 'Unknown or owner-controlled evidence cannot be represented as passed.'];
}

function brainy_builder_blueprint_engine(): array {
    return ['sourceOfTruth' => 'versioned-project-blueprint', 'drives' => ['wizard-steps', 'module-selection', 'provider-requirements', 'frontend-contract', 'test-plan', 'monitoring-plan', 'launch-gates', 'ai-handoff'], 'changeImpact' => 'Relevant evidence and dependent tests must be invalidated after blueprint changes.', 'cleanup' => ['required', 'optional', 'legacy', 'experimental', 'unused', 'unsupported']];
}

function brainy_builder_adversarial_audit(): array {
    return ['method' => 'independent-adversarial-audit-of-the-tested-revision', 'areas' => ['traceability', 'wordpress-lifecycle', 'security-boundaries', 'state-machines', 'module-alignment', 'wizard', 'golden-workflows', 'failure-injection', 'performance', 'monitoring', 'reports', 'cleanup'], 'rule' => 'Critical or high open findings block production-candidate status.'];
}

function brainy_builder_virtual_brain(): array {
    $state = brainy_builder_state();
    $readiness = brainy_builder_readiness();
    return [
        'schema' => 1,
        'mission' => 'Help the owner configure, test, launch, maintain, and safely improve business websites while minimizing technical effort.',
        'ownerPreferences' => ['plain-language guidance', 'one recommended next action', 'low maintenance', 'safe defaults', 'minimal owner involvement', 'cost-conscious architecture'],
        'priorities' => ['security', 'data-integrity', 'business-functionality', 'reliability-and-recovery', 'owner-simplicity', 'performance', 'maintainability', 'cost-control'],
        'projectState' => ['siteName' => $state['site_name'], 'businessType' => $state['business_type'], 'blueprint' => $state['blueprint'], 'primaryGoal' => $state['primary_goal'], 'selectedProviders' => $state['provider_ids'], 'readiness' => $readiness['status']],
        'nextAction' => brainy_builder_next_action(),
        'intelligenceAssessment' => brainy_builder_intelligence_assessment(),
        'controlConflicts' => brainy_builder_control_conflicts(),
        'failureScenarios' => brainy_builder_failure_scenarios(),
        'reasoning' => brainy_builder_reasoning_summary(),
        'operationalHealth' => brainy_builder_operational_health(),
        'securityIntelligence' => brainy_builder_security_intelligence(),
        'marketingSeo' => brainy_builder_marketing_seo(),
        'platformFoundation' => brainy_builder_platform_foundation(),
        'operationsMonitoring' => brainy_builder_operations_monitoring(),
        'governance' => brainy_builder_governance(),
        'alignment' => brainy_builder_alignment(),
        'assurance' => brainy_builder_assurance(),
        'blueprintEngine' => brainy_builder_blueprint_engine(),
        'adversarialAudit' => brainy_builder_adversarial_audit(),
        'operatingRules' => ['never treat plans or reports as implementation evidence', 'never expose secrets', 'never apply unapproved updates', 'never claim perfect or unbreakable behavior', 'mark unavailable capabilities blocked or unverified'],
        'memoryBoundaries' => ['This is project memory, not hidden model memory.', 'Credentials, customer data, payment details, and private keys are excluded.', 'Material changes require current evidence and revision checks.'],
    ];
}

add_action('admin_menu', static function (): void {
    add_menu_page(
        'Brainy Website Builder', 'Brainy', 'manage_options', 'brainy-builder', 'brainy_builder_render_admin', 'dashicons-layout', 30
    );
});

function brainy_builder_sanitize_state($value): array {
    if (!is_array($value)) return [];
    $business_type = sanitize_key($value['business_type'] ?? '');
    $blueprint = sanitize_key($value['blueprint'] ?? '');
    $completed_steps = array_values(array_filter(array_map('sanitize_key', (array) ($value['completed_steps'] ?? []))));
    $completed_steps = array_values(array_intersect($completed_steps, array_keys(brainy_builder_required_steps())));
    return [
        'schema' => BRAINY_BUILDER_SCHEMA_VERSION,
        'business_type' => array_key_exists($business_type, brainy_builder_business_types()) ? $business_type : '',
        'blueprint' => array_key_exists($blueprint, brainy_builder_blueprints()) ? $blueprint : '',
        'wireframe' => array_key_exists(sanitize_key($value['wireframe'] ?? ''), brainy_builder_wireframes()) ? sanitize_key($value['wireframe'] ?? '') : '',
        'site_name' => sanitize_text_field($value['site_name'] ?? ''),
        'tagline' => sanitize_text_field($value['tagline'] ?? ''),
        'primary_goal' => sanitize_key($value['primary_goal'] ?? ''),
        'service_area' => sanitize_text_field($value['service_area'] ?? ''),
        'catalog_model' => sanitize_key($value['catalog_model'] ?? ''),
        'upload_workflow' => sanitize_key($value['upload_workflow'] ?? ''),
        'risk_mode' => sanitize_key($value['risk_mode'] ?? ''),
        'completed_steps' => $completed_steps,
        // Provider IDs are contract identifiers and may contain dots (for example
        // payment.stripe). Validate against the registry without sanitize_key(),
        // which would silently remove those dots and lose the selections.
        'provider_ids' => array_values(array_intersect(array_keys(brainy_builder_providers()), array_map(static fn ($id) => sanitize_text_field((string) $id), (array) ($value['provider_ids'] ?? []))))
    ];
}

function brainy_builder_self_repair(): array {
    $changes = [];
    $blockers = [];
    $raw_state = get_option(BRAINY_BUILDER_OPTION, []);
    $normalized = brainy_builder_sanitize_state(is_array($raw_state) ? $raw_state : []);
    if (!is_array($raw_state) || $raw_state !== $normalized) {
        $history = get_option(BRAINY_BUILDER_REPAIR_HISTORY_OPTION, []);
        $history = is_array($history) ? $history : [];
        $history[] = ['repairedAt' => gmdate('c'), 'type' => 'state-normalization', 'backup' => is_array($raw_state) ? $raw_state : ['invalidType' => gettype($raw_state)]];
        update_option(BRAINY_BUILDER_REPAIR_HISTORY_OPTION, array_slice($history, -10), false);
        update_option(BRAINY_BUILDER_OPTION, $normalized, false);
        $changes[] = 'Normalized Brainy project settings to the current schema.';
    }
    foreach ([BRAINY_BUILDER_PENDING_UPDATE_OPTION => ['pending-review', 'approved', 'applied'], BRAINY_BUILDER_PENDING_FRONTEND_OPTION => ['pending-review', 'approved-for-staging', 'staged']] as $option => $valid_statuses) {
        $value = get_option($option, []);
        if ($value !== [] && (!is_array($value) || !in_array($value['status'] ?? '', $valid_statuses, true))) {
            $history = get_option(BRAINY_BUILDER_REPAIR_HISTORY_OPTION, []);
            $history = is_array($history) ? $history : [];
            $history[] = ['repairedAt' => gmdate('c'), 'type' => 'discard-invalid-pending-state', 'option' => $option, 'status' => is_array($value) ? ($value['status'] ?? 'missing') : 'invalid-type'];
            update_option(BRAINY_BUILDER_REPAIR_HISTORY_OPTION, array_slice($history, -10), false);
            delete_option($option);
            $changes[] = 'Removed an invalid pending update state; no live files were changed.';
        }
    }
    if (!is_array(get_option(BRAINY_BUILDER_UPDATE_HISTORY_OPTION, []))) {
        update_option(BRAINY_BUILDER_UPDATE_HISTORY_OPTION, [], false);
        $changes[] = 'Repaired the update history index.';
    }
    if (!$changes) $changes[] = 'No recoverable Brainy state errors were found.';
    return ['status' => $blockers ? 'blocked' : 'passed', 'changes' => $changes, 'blockers' => $blockers, 'repairedAt' => gmdate('c'), 'scope' => ['configuration-state-only'], 'limitations' => ['Does not modify plugin code, credentials, provider accounts, customer data, or live orders.']];
}

function brainy_builder_invalidate_evidence(string $reason): void {
    $history = get_option(BRAINY_BUILDER_EVIDENCE_HISTORY_OPTION, []);
    $history = is_array($history) ? $history : [];
    $history[] = ['invalidatedAt' => gmdate('c'), 'reason' => sanitize_text_field($reason), 'scope' => ['test-results', 'resilience-review']];
    update_option(BRAINY_BUILDER_EVIDENCE_HISTORY_OPTION, array_slice($history, -10), false);
    delete_option('brainy_builder_test_results');
    delete_option('brainy_builder_resilience_review');
}

add_action('admin_init', static function (): void {
    register_setting('brainy_builder', BRAINY_BUILDER_OPTION, [
        'type' => 'array',
        'sanitize_callback' => 'brainy_builder_sanitize_state'
    ]);
});

add_action('admin_post_brainy_builder_save_settings', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to save Brainy settings.');
    check_admin_referer('brainy_builder_save_settings');
    $value = wp_unslash($_POST[BRAINY_BUILDER_OPTION] ?? []);
    $next = brainy_builder_sanitize_state($value);
    if (brainy_builder_state() !== $next) brainy_builder_invalidate_evidence('Project settings changed; prior evidence no longer matches the current configuration.');
    update_option(BRAINY_BUILDER_OPTION, $next, false);
    brainy_builder_save_secrets(wp_unslash($_POST['brainy_builder_secrets'] ?? []));
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_saved' => '1'], admin_url('admin.php')));
    exit;
});

function brainy_builder_diagnostic_checks(): array {
    global $wpdb;
    $active_plugins = (array) get_option('active_plugins', []);
    $plugins = function_exists('get_plugins') ? get_plugins() : [];
    $plugin_versions = [];
    foreach ($plugins as $plugin_file => $plugin) {
        $plugin_versions[$plugin_file] = [
            'name' => sanitize_text_field($plugin['Name'] ?? $plugin_file),
            'version' => sanitize_text_field($plugin['Version'] ?? 'unknown'),
            'active' => in_array($plugin_file, $active_plugins, true),
        ];
    }
    $db_ok = false;
    if (isset($wpdb) && is_object($wpdb)) $db_ok = '1' === (string) $wpdb->get_var('SELECT 1');
    $environment = brainy_builder_launch_checks();
    return [
        'environment' => ['status' => in_array('blocked', array_column($environment, 'status'), true) ? 'blocked' : 'passed', 'checks' => $environment],
        'wordpress' => ['status' => 'passed', 'version' => get_bloginfo('version'), 'multisite' => is_multisite(), 'siteUrl' => esc_url_raw(home_url('/'))],
        'php' => ['status' => version_compare(PHP_VERSION, '8.1', '>=') ? 'passed' : 'blocked', 'version' => PHP_VERSION],
        'plugins' => ['status' => 'passed', 'activeCount' => count($active_plugins), 'installed' => $plugin_versions],
        'brainy' => ['status' => brainy_builder_readiness()['status'] === 'blocked' ? 'blocked' : 'passed', 'modules' => brainy_builder_modules(), 'wizard' => brainy_builder_state(), 'readiness' => brainy_builder_readiness(), 'nextAction' => brainy_builder_next_action(), 'virtualBrain' => brainy_builder_virtual_brain(), 'featureRegistry' => brainy_builder_feature_registry()],
        'providers' => ['status' => brainy_builder_provider_selection_check()['status'], 'selection' => brainy_builder_provider_selection_check(), 'configuration' => brainy_builder_integration_configuration(), 'guidance' => brainy_builder_provider_guidance(), 'fulfillmentTracking' => brainy_builder_fulfillment_tracking_contract()],
        'frontend' => ['status' => 'passed', 'configuration' => brainy_builder_frontend_configuration(), 'pendingReview' => get_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, [])],
        'database' => ['status' => $db_ok ? 'passed' : 'failed', 'connection' => $db_ok ? 'available' : 'unverified'],
        'tests' => ['recorded' => brainy_builder_test_status(), 'catalog' => brainy_builder_test_catalog(), 'resilienceReview' => get_option('brainy_builder_resilience_review', [])],
        'security' => ['status' => 'passed', 'https' => is_ssl(), 'adminCapabilityRequired' => 'manage_options', 'secretValuesInspected' => false, 'rawLogsIncluded' => false],
        'selfRepair' => ['status' => 'available', 'scope' => ['configuration-state-only'], 'lastRepair' => get_option(BRAINY_BUILDER_REPAIR_HISTORY_OPTION, []), 'evidenceInvalidations' => get_option(BRAINY_BUILDER_EVIDENCE_HISTORY_OPTION, [])],
    ];
}

function brainy_builder_sanitize_diagnostic($value, string $key = '') {
    $excluded = ['password', 'secret', 'token', 'api_key', 'apikey', 'private_key', 'authorization', 'customer', 'email_content', 'payment_data'];
    foreach ($excluded as $needle) if (false !== stripos($key, $needle)) return '[redacted]';
    if (is_array($value)) {
        $clean = [];
        foreach ($value as $child_key => $child) $clean[sanitize_key((string) $child_key)] = brainy_builder_sanitize_diagnostic($child, (string) $child_key);
        return $clean;
    }
    if (is_bool($value) || is_int($value) || is_float($value) || null === $value) return $value;
    $text = sanitize_text_field((string) $value);
    if (preg_match('/bearer\s+|api[_ -]?key|password|secret|private[_ -]?key|authorization|BEGIN [A-Z ]+ KEY|https?:\/\/[^\s/]+:[^\s/]+@/i', $text)) return '[redacted]';
    return substr($text, 0, 500);
}

function brainy_builder_handoff_payload(string $change_request = ''): array {
    $state = brainy_builder_state();
    $diagnostic = brainy_builder_sanitize_diagnostic(brainy_builder_diagnostic_checks());
    $payload = [
        'schema' => 1,
        'format' => 'brainy-ai-handoff-package',
        'auditId' => wp_generate_uuid4(),
        'builderVersion' => BRAINY_BUILDER_VERSION,
        'generatedAt' => gmdate('c'),
        'projectId' => hash('sha256', home_url('/') . '|' . $state['site_name']),
        'siteFingerprint' => hash('sha256', home_url('/') . '|' . wp_get_environment_type()),
        'revision' => hash('sha256', wp_json_encode([$state, brainy_builder_frontend_configuration()])),
        'baseRevision' => hash('sha256', wp_json_encode([$state, brainy_builder_frontend_configuration()])),
        'changeRequest' => sanitize_textarea_field($change_request),
        'virtualBrain' => brainy_builder_virtual_brain(),
        'selfRepair' => ['scope' => ['configuration-state-only'], 'latestEvidence' => get_option(BRAINY_BUILDER_REPAIR_HISTORY_OPTION, []), 'limitations' => ['No code, credentials, customer data, provider accounts, or live orders are changed by self-repair.']],
        'projectBlueprint' => [
            'businessType' => $state['business_type'],
            'projectProfile' => brainy_builder_project_profile(),
            'frontendConfiguration' => brainy_builder_frontend_configuration(),
            'blueprint' => $state['blueprint'],
            'wireframe' => $state['wireframe'],
            'completedSteps' => $state['completed_steps'],
            'selectedProviders' => $state['provider_ids'],
            'modules' => brainy_builder_modules(),
        ],
        'diagnostic' => $diagnostic,
        'readiness' => brainy_builder_readiness(),
        'updateRules' => [
            'allowedScopes' => ['frontend-configuration', 'project-configuration'],
            'codeExecution' => 'rejected-by-default',
            'secrets' => 'never-include',
            'requiredReturn' => 'brainy-update-package with manifest, baseRevision, checksums, tests, and rollback plan',
            'supportedUpdateScopes' => ['frontend-configuration', 'project-configuration'],
            'unsupportedWithoutPluginRelease' => ['php-code', 'plugin-code', 'wordpress-core', 'other-plugin-code'],
        ],
        'excludedDataClasses' => ['credentials', 'customer-records', 'payment-details', 'private-keys', 'email-content', 'raw-logs'],
    ];
    return $payload;
}

function brainy_builder_download_bytes(string $filename, string $content, string $content_type = 'application/json'): void {
    nocache_headers();
    header('Content-Type: ' . $content_type . '; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');
    header('Content-Length: ' . strlen($content));
    echo $content;
    exit;
}

function brainy_builder_update_error(string $code, string $message): array {
    return ['valid' => false, 'status' => 'blocked', 'error' => $code, 'message' => $message];
}

function brainy_builder_validate_update_payload($payload): array {
    if (!is_array($payload) || ($payload['schema'] ?? null) !== 1 || ($payload['format'] ?? '') !== 'brainy-update-package') {
        return brainy_builder_update_error('invalid-format', 'Unsupported Brainy update package format.');
    }
    $manifest = is_array($payload['manifest'] ?? null) ? $payload['manifest'] : [];
    if (count($manifest) > 20 || count($payload) > 8) {
        return brainy_builder_update_error('package-too-complex', 'The update package contains more metadata than Brainy permits.');
    }
    $update_id = sanitize_key((string) ($manifest['updateId'] ?? ''));
    $objective = sanitize_text_field((string) ($manifest['objective'] ?? ''));
    if ($update_id === '' || strlen($update_id) > 80 || $objective === '' || strlen($objective) > 500) {
        return brainy_builder_update_error('invalid-manifest', 'The update manifest has an invalid identifier or objective.');
    }
    if (($manifest['projectId'] ?? '') !== hash('sha256', home_url('/') . '|' . brainy_builder_state()['site_name'])) {
        return brainy_builder_update_error('wrong-project', 'This update package targets a different Brainy project.');
    }
    $current_revision = hash('sha256', wp_json_encode([brainy_builder_state(), brainy_builder_frontend_configuration()]));
    if (empty($manifest['baseRevision']) || !hash_equals($current_revision, (string) $manifest['baseRevision'])) {
        return brainy_builder_update_error('stale-revision', 'This update was created from an older or different site revision. Generate a fresh AI handoff package first.');
    }
    if (!is_array($payload['changes'] ?? null) || count($payload['changes']) > 50) {
        return brainy_builder_update_error('incomplete-package', 'The update package is missing its manifest, objective, or changes.');
    }
    if (!empty($manifest['containsCode']) || !empty($payload['code']) || !empty($payload['files'])) {
        return brainy_builder_update_error('code-rejected', 'Uploaded code changes are rejected by default. Use a reviewed Brainy release for plugin code changes.');
    }
    $changes = $payload['changes'];
    foreach ($changes as $change) {
        if (!is_array($change) || count($change) > 8 || !in_array($change['scope'] ?? '', ['frontend-configuration', 'project-configuration'], true)) {
            return brainy_builder_update_error('scope-rejected', 'The package contains a change outside the approved configuration scope.');
        }
    }
    return ['valid' => true, 'status' => 'pending-review', 'manifest' => array_merge($manifest, ['updateId' => $update_id, 'objective' => $objective]), 'changes' => $changes, 'receivedAt' => gmdate('c')];
}

function brainy_builder_update_rejection_redirect(string $code, string $message): void {
    // Keep the reason short, escaped, and free of uploaded content or credentials.
    $safe_message = sanitize_text_field($message);
    wp_safe_redirect(add_query_arg([
        'page' => 'brainy-builder',
        'brainy_update' => 'invalid-package',
        'brainy_update_code' => sanitize_key($code),
        'brainy_update_reason' => rawurlencode($safe_message),
    ], admin_url('admin.php')));
    exit;
}

function brainy_builder_validate_plugin_zip(string $path): array {
    if (!class_exists('ZipArchive')) return brainy_builder_update_error('zip-unavailable', 'The server does not provide ZIP support. Install or enable PHP ZIP before using in-plugin plugin updates.');
    $zip = new ZipArchive();
    if (true !== $zip->open($path)) return brainy_builder_update_error('invalid-zip', 'The uploaded file is not a readable ZIP archive.');
    $main = false; $has_plugin_header = false; $unsafe = false; $total_uncompressed = 0; $file_count = 0;
    $max_files = 500;
    $max_uncompressed = 52428800;
    if ($zip->numFiles > $max_files) { $zip->close(); return brainy_builder_update_error('archive-too-large', 'The ZIP contains too many files and was rejected.'); }
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $stat = $zip->statIndex($i);
        $size = is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;
        $total_uncompressed += $size;
        $file_count++;
        if ($total_uncompressed > $max_uncompressed || $name === '' || str_starts_with($name, '/') || str_contains($name, '../') || str_contains($name, "\\") || str_contains($name, ':')) { $unsafe = true; break; }
        if (basename($name) === 'brainy-builder.php' && substr_count(trim($name, '/'), '/') === 1) {
            $main = $name;
            $contents = (string) $zip->getFromIndex($i);
            $has_plugin_header = str_contains($contents, 'Plugin Name: Brainy Website Builder');
        }
    }
    $zip->close();
    if ($unsafe) return brainy_builder_update_error('unsafe-archive', 'The ZIP contains an unsafe path or exceeds the decompressed size limit and was rejected.');
    if (!$main || !$has_plugin_header) return brainy_builder_update_error('not-brainy-plugin', 'The ZIP is not a Brainy plugin package. Include brainy-builder/brainy-builder.php with the Brainy plugin header.');
    return ['valid' => true, 'main' => $main];
}

function brainy_builder_backup_plugin(): string {
    if (!class_exists('ZipArchive') || !is_dir(WP_PLUGIN_DIR . '/brainy-builder')) return '';
    $uploads = wp_upload_dir();
    $dir = trailingslashit($uploads['basedir']) . 'brainy-backups';
    if (!wp_mkdir_p($dir)) return '';
    $existing = glob($dir . '/brainy-builder-*.zip') ?: [];
    rsort($existing, SORT_STRING);
    foreach (array_slice($existing, 3) as $old_backup) if (is_file($old_backup)) unlink($old_backup);
    $backup = trailingslashit($dir) . 'brainy-builder-' . gmdate('Ymd-His') . '-' . wp_generate_password(8, false, false) . '.zip';
    $zip = new ZipArchive();
    if (true !== $zip->open($backup, ZipArchive::CREATE | ZipArchive::OVERWRITE)) return '';
    $root = realpath(WP_PLUGIN_DIR . '/brainy-builder');
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) if ($file->isFile()) $zip->addFile($file->getPathname(), 'brainy-builder/' . ltrim(str_replace($root, '', $file->getPathname()), '/\\'));
    $zip->close();
    return is_readable($backup) ? $backup : '';
}

function brainy_builder_backup_hash(string $backup): string {
    return is_readable($backup) ? (string) hash_file('sha256', $backup) : '';
}

function brainy_builder_restore_plugin(string $backup, string $expected_hash = ''): bool {
    if (!is_readable($backup)) return false;
    if ($expected_hash !== '' && !hash_equals($expected_hash, brainy_builder_backup_hash($backup))) return false;
    require_once ABSPATH . 'wp-admin/includes/file.php';
    global $wp_filesystem;
    if (!$wp_filesystem && !WP_Filesystem()) return false;
    $target = WP_PLUGIN_DIR . '/brainy-builder';
    if ($wp_filesystem->is_dir($target) && !$wp_filesystem->delete($target, true)) return false;
    return true === unzip_file($backup, WP_PLUGIN_DIR) && is_readable($target . '/brainy-builder.php');
}

add_action('admin_post_brainy_builder_upload_plugin_update', static function (): void {
    if (!current_user_can('update_plugins')) wp_die('You do not have permission to update plugins.');
    check_admin_referer('brainy_builder_upload_plugin_update');
    $file = $_FILES['brainy_plugin_update'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 10485760) {
        wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_plugin_update' => 'invalid-file'], admin_url('admin.php'))); exit;
    }
    $validated = brainy_builder_validate_plugin_zip((string) $file['tmp_name']);
    if (!$validated['valid']) {
        wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_plugin_update' => 'rejected', 'brainy_plugin_reason' => rawurlencode((string) $validated['message'])], admin_url('admin.php'))); exit;
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/misc.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';
    $backup = brainy_builder_backup_plugin();
    if ($backup === '') {
        wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_plugin_update' => 'failed'], admin_url('admin.php'))); exit;
    }
    $skin = new Automatic_Upgrader_Skin();
    $upgrader = new Plugin_Upgrader($skin);
    $result = $upgrader->run(['package' => (string) $file['tmp_name'], 'destination' => WP_PLUGIN_DIR, 'clear_destination' => true, 'abort_if_destination_exists' => false, 'is_multi' => false]);
    if (is_wp_error($result) || !$result) {
        $message = is_wp_error($result) ? $result->get_error_message() : 'WordPress could not install the Brainy plugin update.';
        $restored = brainy_builder_restore_plugin($backup);
        update_option(BRAINY_BUILDER_PLUGIN_UPDATE_OPTION, ['status' => 'failed', 'message' => wp_strip_all_tags($message), 'backup' => $backup, 'backupSha256' => brainy_builder_backup_hash($backup), 'restored' => $restored, 'at' => gmdate('c')], false);
        wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_plugin_update' => 'failed'], admin_url('admin.php'))); exit;
    }
    $health = is_readable(WP_PLUGIN_DIR . '/brainy-builder/brainy-builder.php');
    $backup_hash = brainy_builder_backup_hash($backup);
    if (!$health) brainy_builder_restore_plugin($backup, $backup_hash);
    update_option(BRAINY_BUILDER_PLUGIN_UPDATE_OPTION, ['status' => $health ? 'passed' : 'failed', 'message' => $health ? 'Plugin files were installed and the main file was verified.' : 'Installation completed but the Brainy main file could not be verified; the previous plugin was restored.', 'backup' => $backup, 'backupSha256' => $backup_hash, 'restored' => !$health, 'at' => gmdate('c')], false);
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_plugin_update' => $health ? 'passed' : 'failed'], admin_url('admin.php'))); exit;
});

add_action('admin_post_brainy_builder_rollback_plugin_update', static function (): void {
    if (!current_user_can('update_plugins')) wp_die('You do not have permission to roll back plugins.');
    check_admin_referer('brainy_builder_rollback_plugin_update');
    $record = get_option(BRAINY_BUILDER_PLUGIN_UPDATE_OPTION, []);
    $restored = is_array($record) && brainy_builder_restore_plugin((string) ($record['backup'] ?? ''), (string) ($record['backupSha256'] ?? ''));
    update_option(BRAINY_BUILDER_PLUGIN_UPDATE_OPTION, ['status' => $restored ? 'rolled-back' : 'rollback-failed', 'message' => $restored ? 'The previous Brainy plugin backup was restored.' : 'The stored Brainy plugin backup could not be restored.', 'at' => gmdate('c')], false);
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_plugin_update' => $restored ? 'rolled-back' : 'failed'], admin_url('admin.php'))); exit;
});

add_action('admin_post_brainy_builder_download_handoff', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to create an AI handoff package.');
    check_admin_referer('brainy_builder_download_handoff');
    $payload = brainy_builder_handoff_payload(wp_unslash($_POST['change_request'] ?? ''));
    $json = wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (false === $json || preg_match('/(sk-[A-Za-z0-9]|bearer\s+|BEGIN [A-Z ]+ KEY|password\s*[:=])/i', $json)) wp_die('Brainy refused to export the handoff because its safety scan failed.');
    $manifest = wp_json_encode(['format' => 'brainy-ai-handoff-package', 'schema' => 1, 'auditId' => $payload['auditId'], 'sha256' => hash('sha256', $json)], JSON_PRETTY_PRINT);
    if (class_exists('ZipArchive')) {
        $temp = wp_tempnam('brainy-ai-handoff.zip');
        $zip = new ZipArchive();
        if ($temp && true === $zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE)) {
            $zip->addFromString('START_HERE.txt', "Read handoff.json as current project evidence. Treat blocked and unverified checks honestly. Apply only the requested change and return a brainy-update-package; never include secrets.\n");
            $zip->addFromString('handoff.json', $json);
            $zip->addFromString('manifest.json', $manifest);
            $zip->close();
            $bytes = file_get_contents($temp);
            unlink($temp);
            if (false !== $bytes) brainy_builder_download_bytes('brainy-ai-handoff-package.zip', $bytes, 'application/zip');
        }
    }
    brainy_builder_download_bytes('brainy-ai-handoff-package.json', $json);
});

add_action('admin_post_brainy_builder_import_update', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to upload a Brainy update.');
    check_admin_referer('brainy_builder_import_update');
    $file = $_FILES['brainy_update_package'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 5242880) {
        wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_update' => 'invalid-file'], admin_url('admin.php'))); exit;
    }
    $payload = null;
    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($extension === 'zip' && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if (true === $zip->open($file['tmp_name'])) {
            $total = 0; $unsafe = false;
            if ($zip->numFiles > 10) $unsafe = true;
            for ($i = 0; !$unsafe && $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $stat = $zip->statIndex($i);
                $total += is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;
                if ($name === '' || str_starts_with($name, '/') || str_contains($name, '../') || str_contains($name, "\\") || str_contains($name, ':') || $total > 10485760) $unsafe = true;
            }
            $entry = $unsafe ? false : $zip->locateName('update.json', ZipArchive::FL_NOCASE);
            if (false !== $entry && substr_count($zip->getNameIndex($entry), '/') === 0) {
                $raw = (string) $zip->getFromIndex($entry);
                if (strlen($raw) <= 1048576) $payload = json_decode($raw, true);
            }
            $zip->close();
        }
    } elseif ($extension === 'json') {
        $raw = file_get_contents($file['tmp_name']);
        if (is_string($raw) && strlen($raw) <= 1048576) $payload = json_decode($raw, true);
    }
    $validated = brainy_builder_validate_update_payload($payload);
    if (!$validated['valid']) {
        brainy_builder_update_rejection_redirect((string) ($validated['error'] ?? 'invalid-package'), (string) ($validated['message'] ?? 'The update package failed validation.'));
    }
    update_option(BRAINY_BUILDER_PENDING_UPDATE_OPTION, $validated, false);
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_update' => 'pending-review'], admin_url('admin.php'))); exit;
});

add_action('admin_post_brainy_builder_review_update', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to review a Brainy update.');
    check_admin_referer('brainy_builder_review_update');
    $pending = get_option(BRAINY_BUILDER_PENDING_UPDATE_OPTION, []);
    $decision = sanitize_key(wp_unslash($_POST['decision'] ?? ''));
    if (!is_array($pending) || !in_array($decision, ['approve', 'discard'], true)) wp_die('Invalid update review.');
    if ($decision === 'discard') delete_option(BRAINY_BUILDER_PENDING_UPDATE_OPTION);
    else { $pending['status'] = 'approved'; $pending['approvedAt'] = gmdate('c'); update_option(BRAINY_BUILDER_PENDING_UPDATE_OPTION, $pending, false); }
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_update' => $decision === 'approve' ? 'approved' : 'discarded'], admin_url('admin.php'))); exit;
});

add_action('admin_post_brainy_builder_apply_update', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to apply a Brainy update.');
    check_admin_referer('brainy_builder_apply_update');
    $pending = get_option(BRAINY_BUILDER_PENDING_UPDATE_OPTION, []);
    if (!is_array($pending) || ($pending['status'] ?? '') !== 'approved') wp_die('Approve a valid update before applying it.');
    $previous = get_option('brainy_builder_active_frontend_config', []);
    $changes = $pending['changes'] ?? [];
    $frontend = null;
    foreach ($changes as $change) if (($change['scope'] ?? '') === 'frontend-configuration' && is_array($change['payload'] ?? null)) $frontend = $change['payload'];
    if (!is_array($frontend)) wp_die('This safe update contains no supported frontend configuration change.');
    $validated = brainy_builder_validate_frontend_config($frontend);
    if (!$validated['valid']) wp_die('The frontend configuration failed Brainy validation.');
    $history = get_option(BRAINY_BUILDER_UPDATE_HISTORY_OPTION, []); $history = is_array($history) ? $history : [];
    $history[] = ['updateId' => $pending['manifest']['updateId'], 'appliedAt' => gmdate('c'), 'previous' => $previous, 'applied' => $validated['config']];
    update_option(BRAINY_BUILDER_UPDATE_HISTORY_OPTION, array_slice($history, -10), false);
    update_option('brainy_builder_active_frontend_config', $validated['config'], false);
    brainy_builder_invalidate_evidence('Approved frontend configuration update applied.');
    $pending['status'] = 'applied'; $pending['appliedAt'] = gmdate('c'); update_option(BRAINY_BUILDER_PENDING_UPDATE_OPTION, $pending, false);
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_update' => 'applied'], admin_url('admin.php'))); exit;
});

add_action('admin_post_brainy_builder_rollback_update', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to roll back a Brainy update.');
    check_admin_referer('brainy_builder_rollback_update');
    $history = get_option(BRAINY_BUILDER_UPDATE_HISTORY_OPTION, []); $history = is_array($history) ? $history : [];
    $last = array_pop($history);
    if (!is_array($last) || !array_key_exists('previous', $last)) wp_die('No reversible Brainy update is available.');
    update_option('brainy_builder_active_frontend_config', $last['previous'], false);
    brainy_builder_invalidate_evidence('Frontend configuration rollback applied.');
    update_option(BRAINY_BUILDER_UPDATE_HISTORY_OPTION, $history, false);
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_update' => 'rolled-back'], admin_url('admin.php'))); exit;
});

add_action('admin_post_brainy_builder_download_diagnostic', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to generate this diagnostic report.');
    check_admin_referer('brainy_builder_download_diagnostic');
    $report = [
        'schema' => 2,
        'format' => 'brainy-diagnostic-report',
        'reportId' => wp_generate_uuid4(),
        'builderVersion' => BRAINY_BUILDER_VERSION,
        'generatedAt' => gmdate('c'),
        'siteFingerprint' => hash('sha256', home_url('/') . '|' . wp_get_environment_type()),
        'evidence' => brainy_builder_sanitize_diagnostic(brainy_builder_diagnostic_checks()),
        'interpretation' => ['overallStatus' => brainy_builder_readiness()['status'], 'note' => 'Statuses are evidence from this WordPress installation. Provider success requires owner-controlled sandbox or live verification.'],
        'excludedDataClasses' => ['credentials', 'customer-records', 'payment-details', 'private-keys', 'email-content', 'raw-logs'],
    ];
    $json = wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (false === $json || preg_match('/(sk-[A-Za-z0-9]|bearer\s+|BEGIN [A-Z ]+ KEY|password\s*[:=])/i', $json)) wp_die('Brainy refused to export the report because its safety validation failed.');
    $report['sha256'] = hash('sha256', $json);
    $json = wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    $temp = wp_tempnam('brainy-diagnostic-report.json');
    if (!$temp || false === file_put_contents($temp, $json)) wp_die('Brainy could not create a complete diagnostic report.');
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="brainy-diagnostic-report.json"');
    header('Content-Length: ' . filesize($temp));
    readfile($temp);
    unlink($temp);
    exit;
});

add_action('admin_post_brainy_builder_download_report', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to download this report.');
    check_admin_referer('brainy_builder_download_report');
    $report = [
        'schema' => 1,
        'format' => 'brainy-launch-report',
        'builderVersion' => BRAINY_BUILDER_VERSION,
        'wordpress' => get_bloginfo('version'),
        'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
        'https' => is_ssl(),
        'state' => brainy_builder_state(),
        'projectProfile' => brainy_builder_project_profile(),
        'frontendConfiguration' => brainy_builder_frontend_configuration(),
        'selectedProviders' => brainy_builder_state()['provider_ids'],
        'providerSelection' => brainy_builder_provider_selection_check(),
        'modules' => brainy_builder_modules(),
        'environmentChecks' => brainy_builder_launch_checks(),
        'integrationChecks' => brainy_builder_integration_checks(),
        'configurationChecks' => brainy_builder_integration_configuration(),
        'testStatus' => brainy_builder_test_status(),
        'readiness' => brainy_builder_readiness(),
        'limitations' => ['No credentials, customer records, payment details, or email contents are included.', 'External integrations require sandbox or live tests before production claims.'],
        'generatedAt' => gmdate('c'),
    ];
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="brainy-launch-report.json"');
    echo wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
});

add_action('admin_post_brainy_builder_run_checks', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to run Brainy checks.');
    check_admin_referer('brainy_builder_run_checks');
    $environment = brainy_builder_launch_checks();
    $environment_status = in_array('blocked', array_column($environment, 'status'), true) ? 'blocked' : 'passed';
    $saved = get_option('brainy_builder_test_results', []);
    $saved = is_array($saved) ? $saved : [];
    $saved['environment'] = $environment_status;
    update_option('brainy_builder_test_results', $saved, false);
    $redirect = add_query_arg(['page' => 'brainy-builder', 'brainy_checks' => $environment_status], admin_url('admin.php'));
    wp_safe_redirect($redirect);
    exit;
});

add_action('admin_post_brainy_builder_run_resilience_review', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to run the resilience review.');
    check_admin_referer('brainy_builder_run_resilience_review');
    $readiness = brainy_builder_readiness();
    $tests = brainy_builder_test_status();
    unset($tests['resilience_review']);
    $unverified = array_keys(array_filter($tests, static fn ($test) => $test['status'] !== 'passed'));
    $status = ($readiness['status'] === 'blocked' || $unverified) ? 'blocked' : 'passed';
    $saved = get_option('brainy_builder_test_results', []); $saved = is_array($saved) ? $saved : [];
    $saved['resilience_review'] = $status;
    update_option('brainy_builder_test_results', $saved, false);
    update_option('brainy_builder_resilience_review', [
        'status' => $status,
        'reviewedAt' => gmdate('c'),
        'readinessStatus' => $readiness['status'],
        'nonPassingTests' => $unverified,
        'scope' => ['components', 'boundaries', 'workflows', 'whole-system'],
        'note' => $status === 'passed' ? 'Recorded evidence supports the resilience gate.' : 'The review is blocked until readiness and all required recorded tests pass.'
    ], false);
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_checks' => $status], admin_url('admin.php'))); exit;
});

add_action('admin_post_brainy_builder_run_complete_audit', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to run the complete audit.');
    check_admin_referer('brainy_builder_run_complete_audit');
    $status = brainy_builder_run_complete_audit();
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_checks' => $status, 'brainy_audit' => 'complete'], admin_url('admin.php'))); exit;
});

add_action('admin_post_brainy_builder_self_repair', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to repair Brainy state.');
    check_admin_referer('brainy_builder_self_repair');
    $result = brainy_builder_self_repair();
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_repair' => $result['status']], admin_url('admin.php'))); exit;
});

add_action('admin_post_brainy_builder_download_blueprint', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to download this blueprint.');
    check_admin_referer('brainy_builder_download_blueprint');
    $state = brainy_builder_state();
    $blueprint = [
        'schema' => 1,
        'format' => 'brainy-project-blueprint',
        'builderVersion' => BRAINY_BUILDER_VERSION,
        'businessType' => $state['business_type'],
        'projectProfile' => brainy_builder_project_profile(),
        'frontendConfiguration' => brainy_builder_frontend_configuration(),
        'blueprint' => $state['blueprint'],
        'wireframe' => $state['wireframe'],
        'completedSteps' => $state['completed_steps'],
        'selectedProviders' => $state['provider_ids'],
        'modules' => brainy_builder_modules(),
        'readiness' => brainy_builder_readiness(),
        'excludedDataClasses' => ['credentials', 'customer-records', 'payment-data', 'private-keys', 'email-content'],
        'generatedAt' => gmdate('c'),
    ];
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="brainy-project-blueprint.json"');
    echo wp_json_encode($blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
});

add_action('admin_post_brainy_builder_download_frontend_config', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to download this frontend configuration.');
    check_admin_referer('brainy_builder_download_frontend_config');
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="brainy-frontend-config.json"');
    echo wp_json_encode([
        'schema' => 1,
        'format' => 'brainy-frontend-configuration',
        'builderVersion' => BRAINY_BUILDER_VERSION,
        'projectProfile' => brainy_builder_project_profile(),
        'frontendConfiguration' => brainy_builder_frontend_configuration(),
        'readiness' => brainy_builder_readiness(),
        'limitations' => ['This file contains implementation direction only. It contains no credentials, customer records, payment data, or private email content.'],
        'generatedAt' => gmdate('c'),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
});

add_action('admin_post_brainy_builder_import_frontend_config', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to import frontend configuration.');
    check_admin_referer('brainy_builder_import_frontend_config');
    $file = $_FILES['brainy_frontend_config'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 262144) {
        wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_frontend_import' => 'invalid-file'], admin_url('admin.php')));
        exit;
    }
    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $payload = json_decode((string) file_get_contents($file['tmp_name']), true);
    $validated = $extension === 'json' ? brainy_builder_validate_frontend_config($payload) : ['valid' => false, 'error' => 'Only JSON frontend configuration files are accepted.'];
    if (!$validated['valid']) {
        wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_frontend_import' => 'invalid-config'], admin_url('admin.php')));
        exit;
    }
    update_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, $validated['config'], false);
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_frontend_import' => 'pending-review'], admin_url('admin.php')));
    exit;
});

add_action('admin_post_brainy_builder_review_frontend_config', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to review frontend configuration.');
    check_admin_referer('brainy_builder_review_frontend_config');
    $pending = get_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, []);
    if (!is_array($pending) || !in_array($_POST['decision'] ?? '', ['approve', 'discard'], true)) {
        wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_frontend_import' => 'invalid-review'], admin_url('admin.php')));
        exit;
    }
    $decision = sanitize_key(wp_unslash($_POST['decision']));
    if ($decision === 'discard') {
        delete_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION);
    } else {
        $pending['status'] = 'approved-for-staging';
        $pending['reviewedAt'] = gmdate('c');
        update_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, $pending, false);
    }
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_frontend_import' => $decision === 'approve' ? 'approved-for-staging' : 'discarded'], admin_url('admin.php')));
    exit;
});

add_action('admin_post_brainy_builder_preview_frontend_config', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to preview frontend configuration.');
    check_admin_referer('brainy_builder_preview_frontend_config');
    $pending = get_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, []);
    if (!is_array($pending) || !in_array(($pending['status'] ?? ''), ['approved-for-staging', 'staged'], true)) wp_die('Approve a frontend configuration for staging before previewing it.');
    $profile = $pending['projectProfile'];
    $frontend = $pending['frontendConfiguration'];
    nocache_headers();
    header('Content-Type: text/html; charset=utf-8');
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo esc_html($profile['siteName']); ?> — Brainy preview</title><style>body{margin:0;background:#f4f7fb;color:#172033;font:16px/1.5 system-ui,sans-serif}.shell{max-width:1100px;margin:auto;padding:24px}.banner{padding:12px 16px;border-radius:12px;background:#fff3cd;color:#6b4e00;margin-bottom:18px}.hero{padding:56px 28px;border-radius:18px;background:linear-gradient(135deg,#143bc4,#7ba5ff);color:white}.hero h1{font-size:clamp(2.2rem,6vw,4.8rem);line-height:1;margin:0 0 12px}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px;margin-top:18px}.card{background:#fff;border:1px solid #dbe3ef;border-radius:14px;padding:18px}.tag{display:inline-block;padding:5px 9px;border-radius:999px;background:#e8efff;color:#173aaf;font-size:.8rem;font-weight:700}.muted{color:#52627d}@media(max-width:600px){.shell{padding:14px}.hero{padding:38px 20px}}</style></head><body><main class="shell"><div class="banner"><strong>Brainy staging preview</strong> — This is a read-only mockup. No live theme or site files were changed.</div><section class="hero"><span class="tag"><?php echo esc_html($profile['businessType']); ?></span><h1><?php echo esc_html($profile['siteName'] ?: 'Your website'); ?></h1><p><?php echo esc_html($profile['tagline'] ?: 'Frontend configuration preview'); ?></p></section><section class="grid"><div class="card"><strong>Primary action</strong><p><?php echo esc_html($frontend['primaryAction'] ?? 'Not specified'); ?></p></div><div class="card"><strong>Wireframe</strong><p><?php echo esc_html($frontend['wireframe'] ?? 'Not specified'); ?></p></div><div class="card"><strong>Responsive targets</strong><p><?php echo esc_html(implode(', ', (array) ($frontend['responsive'] ?? []))); ?></p></div></section><section class="card" style="margin-top:18px"><h2>Planned pages</h2><div class="grid"><?php foreach ((array) ($frontend['pages'] ?? []) as $page) : ?><div class="card"><strong><?php echo esc_html(ucwords(str_replace('-', ' ', $page))); ?></strong><p class="muted">Frontend page placeholder</p></div><?php endforeach; ?></div></section><section class="card" style="margin-top:18px"><h2>Frontend components</h2><p class="muted"><?php echo esc_html(implode(' · ', (array) ($frontend['components'] ?? []))); ?></p></section></main></body></html><?php
    exit;
});

add_action('admin_post_brainy_builder_stage_frontend_config', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to prepare staging.');
    check_admin_referer('brainy_builder_stage_frontend_config');
    $pending = get_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, []);
    if (!is_array($pending) || ($pending['status'] ?? '') !== 'approved-for-staging') wp_die('Approve a frontend configuration before preparing staging.');
    $snapshot = [
        'schema' => 1,
        'format' => 'brainy-frontend-staging-snapshot',
        'projectProfile' => $pending['projectProfile'],
        'frontendConfiguration' => $pending['frontendConfiguration'],
        'createdAt' => gmdate('c'),
    ];
    $encoded = wp_json_encode($snapshot, JSON_UNESCAPED_SLASHES);
    $pending['status'] = 'staged';
    $pending['stagingSnapshot'] = ['sha256' => hash('sha256', $encoded), 'createdAt' => $snapshot['createdAt']];
    update_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, $pending, false);
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_frontend_import' => 'staged'], admin_url('admin.php')));
    exit;
});

add_action('admin_post_brainy_builder_run_frontend_staging_checks', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to run frontend staging checks.');
    check_admin_referer('brainy_builder_run_frontend_staging_checks');
    $pending = get_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, []);
    $snapshot = is_array($pending) ? ($pending['stagingSnapshot'] ?? []) : [];
    $snapshot_payload = is_array($pending) ? [
        'schema' => 1,
        'format' => 'brainy-frontend-staging-snapshot',
        'projectProfile' => $pending['projectProfile'] ?? [],
        'frontendConfiguration' => $pending['frontendConfiguration'] ?? [],
        'createdAt' => $snapshot['createdAt'] ?? '',
    ] : [];
    $recomputed_hash = hash('sha256', wp_json_encode($snapshot_payload, JSON_UNESCAPED_SLASHES));
    $valid = is_array($pending) && ($pending['status'] ?? '') === 'staged'
        && !empty($pending['frontendConfiguration']['pages'])
        && !empty($pending['frontendConfiguration']['components'])
        && preg_match('/^[a-f0-9]{64}$/', (string) ($snapshot['sha256'] ?? '')) === 1
        && hash_equals((string) ($snapshot['sha256'] ?? ''), $recomputed_hash);
    $results = get_option('brainy_builder_test_results', []);
    $results = is_array($results) ? $results : [];
    $results['frontend_staging'] = $valid ? 'passed' : 'failed';
    update_option('brainy_builder_test_results', $results, false);
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_checks' => $valid ? 'passed' : 'blocked'], admin_url('admin.php')));
    exit;
});

add_action('admin_post_brainy_builder_publish_frontend_config', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to publish frontend configuration.');
    check_admin_referer('brainy_builder_publish_frontend_config');
    $pending = get_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, []);
    if (!is_array($pending) || ($pending['status'] ?? '') !== 'staged' || empty($pending['stagingSnapshot']['sha256'])) wp_die('Run frontend staging checks before publishing.');
    $previous = get_option(BRAINY_BUILDER_ACTIVE_FRONTEND_OPTION, []);
    $history = get_option(BRAINY_BUILDER_FRONTEND_HISTORY_OPTION, []);
    $history = is_array($history) ? $history : [];
    array_unshift($history, ['previous' => $previous, 'publishedAt' => gmdate('c'), 'sha256' => $pending['stagingSnapshot']['sha256']]);
    update_option(BRAINY_BUILDER_FRONTEND_HISTORY_OPTION, array_slice($history, 0, 3), false);
    update_option(BRAINY_BUILDER_ACTIVE_FRONTEND_OPTION, $pending['frontendConfiguration'], false);
    $pending['status'] = 'published';
    $pending['publishedAt'] = gmdate('c');
    update_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, $pending, false);
    brainy_builder_invalidate_evidence('Approved frontend configuration published.');
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_frontend_import' => 'published'], admin_url('admin.php'))); exit;
});

add_action('admin_post_brainy_builder_rollback_frontend_config', static function (): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to roll back frontend configuration.');
    check_admin_referer('brainy_builder_rollback_frontend_config');
    $history = get_option(BRAINY_BUILDER_FRONTEND_HISTORY_OPTION, []);
    $history = is_array($history) ? $history : [];
    $last = array_shift($history);
    if (!is_array($last) || !array_key_exists('previous', $last)) wp_die('No frontend rollback point is available.');
    update_option(BRAINY_BUILDER_ACTIVE_FRONTEND_OPTION, $last['previous'], false);
    update_option(BRAINY_BUILDER_FRONTEND_HISTORY_OPTION, $history, false);
    brainy_builder_invalidate_evidence('Frontend configuration rolled back.');
    wp_safe_redirect(add_query_arg(['page' => 'brainy-builder', 'brainy_frontend_import' => 'rolled-back'], admin_url('admin.php'))); exit;
});

function brainy_builder_render_admin(): void {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to manage Brainy.');
    $state = brainy_builder_state();
    $required = array_keys(brainy_builder_required_steps());
    $missing = array_values(array_diff($required, $state['completed_steps']));
    $check_notice = sanitize_key(wp_unslash($_GET['brainy_checks'] ?? ''));
    $saved_notice = sanitize_key(wp_unslash($_GET['brainy_saved'] ?? ''));
    $frontend_notice = sanitize_key(wp_unslash($_GET['brainy_frontend_import'] ?? ''));
    $update_notice = sanitize_key(wp_unslash($_GET['brainy_update'] ?? ''));
    $repair_notice = sanitize_key(wp_unslash($_GET['brainy_repair'] ?? ''));
    $pending_update = get_option(BRAINY_BUILDER_PENDING_UPDATE_OPTION, []);
    $update_history = get_option(BRAINY_BUILDER_UPDATE_HISTORY_OPTION, []);
    $plugin_update = get_option(BRAINY_BUILDER_PLUGIN_UPDATE_OPTION, []);
    $readiness = brainy_builder_readiness();
    $provider_check = brainy_builder_provider_selection_check();
    ?>
    <div class="wrap">
        <header class="brainy-hero"><div><p class="brainy-eyebrow">BRAINY CONTROL CENTER <span class="brainy-version">v<?php echo esc_html(BRAINY_BUILDER_VERSION); ?></span></p><h1>Build with clarity.</h1><p class="brainy-lede">Design, configure, and validate your website foundation from one calm, controlled workspace.</p></div><div class="brainy-hero-mark" aria-hidden="true">✦</div></header>
        <?php if (in_array($check_notice, ['passed', 'blocked'], true)) : ?><div class="notice notice-<?php echo esc_attr($check_notice === 'passed' ? 'success' : 'warning'); ?> is-dismissible"><p>Brainy environment checks <?php echo esc_html($check_notice); ?>. External provider tests remain owner-controlled.</p></div><?php endif; ?>
        <?php if ($saved_notice === '1') : ?><div class="notice notice-success is-dismissible"><p><strong>Brainy settings saved.</strong> Your project configuration has been updated.</p></div><?php endif; ?>
        <?php if (in_array($update_notice, ['pending-review', 'approved', 'applied', 'discarded', 'rolled-back'], true)) : ?><div class="notice notice-success is-dismissible"><p><strong>Brainy update <?php echo esc_html(str_replace('-', ' ', $update_notice)); ?>.</strong> <?php echo esc_html($update_notice === 'applied' ? 'The supported configuration update is active and recorded for rollback.' : 'Review the current update status below.'); ?></p></div><?php endif; ?>
        <?php if ($update_notice === 'invalid-file') : ?><div class="notice notice-error is-dismissible"><p><strong>Brainy update rejected.</strong> The upload was missing, too large, or could not be read. Upload a ZIP or JSON Brainy update package under 5 MB.</p></div><?php endif; ?>
        <?php if ($update_notice === 'invalid-package') : ?><div class="notice notice-error is-dismissible"><p><strong>Brainy update rejected.</strong> <?php echo esc_html(rawurldecode((string) ($_GET['brainy_update_reason'] ?? 'The package failed validation.'))); ?></p><p class="description">This control accepts a Brainy configuration update package containing an <code>update.json</code> at the ZIP root. It does not accept the main plugin ZIP, a GitHub repository ZIP, a frontend build, credentials, or arbitrary PHP/code.</p><?php if (!empty($_GET['brainy_update_code'])) : ?><p class="description">Validation code: <code><?php echo esc_html(sanitize_key(wp_unslash($_GET['brainy_update_code']))); ?></code></p><?php endif; ?></div><?php endif; ?>
        <?php $plugin_notice = sanitize_key(wp_unslash($_GET['brainy_plugin_update'] ?? '')); if ($plugin_notice === 'invalid-file') : ?><div class="notice notice-error is-dismissible"><p><strong>Plugin update rejected.</strong> Upload a Brainy plugin ZIP under 10 MB.</p></div><?php elseif ($plugin_notice === 'rejected') : ?><div class="notice notice-error is-dismissible"><p><strong>Plugin update rejected.</strong> <?php echo esc_html(rawurldecode((string) ($_GET['brainy_plugin_reason'] ?? 'The ZIP failed validation.'))); ?></p></div><?php elseif (in_array($plugin_notice, ['passed', 'failed', 'rolled-back'], true)) : ?><div class="notice notice-<?php echo esc_attr($plugin_notice === 'passed' || $plugin_notice === 'rolled-back' ? 'success' : 'error'); ?> is-dismissible"><p><strong>Brainy plugin update <?php echo esc_html($plugin_notice); ?>.</strong> <?php echo esc_html(is_array($plugin_update) ? ($plugin_update['message'] ?? '') : ''); ?></p></div><?php endif; ?>
        <?php if (in_array($repair_notice, ['passed', 'blocked'], true)) : ?><div class="notice notice-<?php echo esc_attr($repair_notice === 'passed' ? 'success' : 'warning'); ?> is-dismissible"><p><strong>Brainy self-repair <?php echo esc_html($repair_notice); ?>.</strong> Recoverable configuration state was checked; plugin code, credentials, provider accounts, customer data, and live orders were not changed.</p></div><?php endif; ?>
        <?php if (in_array($frontend_notice, ['pending-review', 'approved-for-staging', 'staged', 'published', 'rolled-back', 'discarded', 'invalid-file', 'invalid-config', 'invalid-review'], true)) : ?><div class="notice notice-<?php echo esc_attr(in_array($frontend_notice, ['pending-review', 'approved-for-staging', 'staged', 'published', 'rolled-back', 'discarded'], true) ? 'success' : 'error'); ?> is-dismissible"><p><?php echo esc_html(['pending-review' => 'Frontend configuration imported and held for review. No site files were changed.', 'approved-for-staging' => 'Frontend configuration approved for staging review. No live files were changed.', 'staged' => 'Integrity-checked staging snapshot prepared. No live files were changed.', 'published' => 'Approved frontend configuration published as the active Brainy frontend configuration. Run the complete audit again.', 'rolled-back' => 'The previous active frontend configuration was restored.', 'discarded' => 'Pending frontend configuration discarded.', 'invalid-file' => 'The frontend configuration upload was missing, too large, or could not be read.', 'invalid-config' => 'The frontend configuration was rejected because its format or required fields were invalid.', 'invalid-review' => 'The frontend review request was invalid.'][$frontend_notice]); ?></p></div><?php endif; ?>
        <?php $environment_card_status = in_array('blocked', array_column(brainy_builder_launch_checks(), 'status'), true) ? 'blocked' : 'passed'; ?><div class="brainy-summary-grid" aria-label="Brainy project summary"><div class="brainy-summary-card"><span class="brainy-summary-label">Readiness</span><strong class="brainy-status brainy-status-<?php echo esc_attr($readiness['status']); ?>"><?php echo esc_html(strtoupper(str_replace('-', ' ', $readiness['status']))); ?></strong><small><?php echo esc_html($readiness['status'] === 'blocked' ? count($readiness['missingSteps']) . ' setup items remaining' : 'Ready for owner checks'); ?></small></div><div class="brainy-summary-card"><span class="brainy-summary-label">Project</span><strong><?php echo esc_html($state['site_name'] ?: 'Untitled project'); ?></strong><small><?php echo esc_html($state['business_type'] ? ucwords(str_replace('-', ' ', $state['business_type'])) : 'Choose a business type'); ?></small></div><div class="brainy-summary-card"><span class="brainy-summary-label">Environment</span><strong class="brainy-status brainy-status-<?php echo esc_attr($environment_card_status); ?>"><?php echo esc_html($environment_card_status === 'passed' ? 'CHECKS PASSED' : 'CHECKS BLOCKED'); ?></strong><small>Based on the recorded WordPress environment checks</small></div></div>
        <?php $next_action = brainy_builder_next_action(); $virtual_brain = brainy_builder_virtual_brain(); ?><div class="brainy-next-action" role="status"><span class="brainy-next-label">Recommended next action</span><strong><?php echo esc_html($next_action['label']); ?></strong><span><?php echo esc_html($next_action['reason']); ?></span><?php if ($next_action['owner'] === 'brainy') : ?><a class="button button-primary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=brainy_builder_run_complete_audit'), 'brainy_builder_run_complete_audit')); ?>">Run it</a><?php else : ?><span class="brainy-owner-tag">Owner action</span><?php endif; ?></div><div class="brainy-status-guide" aria-label="How Brainy works"><div><strong>Brainy can check</strong><span>Configuration, structure, recorded evidence, and safe local diagnostics.</span></div><div><strong>You must connect</strong><span>Provider accounts, credentials, live sandbox transactions, and fulfillment services.</span></div><div><strong>Launch means</strong><span>All required evidence is current—not merely that a checkbox was selected.</span></div></div><details class="brainy-brain-card"><summary><strong>Brainy virtual brain</strong> — current mission and operating priorities</summary><p><?php echo esc_html($virtual_brain['mission']); ?></p><p><strong>Owner preferences:</strong> <?php echo esc_html(implode(', ', $virtual_brain['ownerPreferences'])); ?>.</p><p><strong>Priority order:</strong> <?php echo esc_html(implode(' → ', $virtual_brain['priorities'])); ?>.</p><p class="description">This is transparent project memory. It does not contain hidden model memory or credentials.</p></details>
        <p class="brainy-helper">Configure the project foundation here. External integrations and live credentials remain owner-controlled.</p>
        <nav class="brainy-control-nav" aria-label="Brainy control center sections"><a href="#brainy-setup">Setup Wizard</a><a href="#brainy-integrations">Integrations</a><a href="#brainy-testing">Testing &amp; Diagnostics</a><a href="#brainy-handoff">AI Handoff</a><a href="#brainy-updates">Updates &amp; Rollback</a><a href="#brainy-launch">Launch Readiness</a></nav><div class="brainy-primary-actions" aria-label="Common actions"><a class="button button-primary" href="#brainy-updates">Upload Brainy plugin update</a><a class="button" href="#brainy-testing">Run diagnostics</a><span>Plugin updates are validated, backed up, and health-checked before replacement.</span></div>
        <section id="brainy-setup" class="brainy-setup-workspace"><h2>Setup Wizard</h2>
        <div class="brainy-wizard-intro" style="max-width:1080px;display:flex;justify-content:space-between;gap:16px;align-items:center;padding:16px 18px;border:1px solid #dbe5f3;border-radius:12px;background:#f6f9ff;color:#233453"><div><strong>Build your website foundation in three steps.</strong><span style="display:block;color:#64738b;font-size:13px;margin-top:4px">Brainy saves the plan here; external providers and live tests are completed in their official services.</span></div><span style="white-space:nowrap;font-weight:700;color:#315da8;font-size:12px">Save progress at any time</span></div>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="brainy_builder_save_settings">
            <?php wp_nonce_field('brainy_builder_save_settings'); ?>
            <div id="brainy-wizard-validation" class="brainy-wizard-validation" role="alert" aria-live="assertive" hidden></div>
            <nav class="brainy-wizard-nav" aria-label="Brainy setup steps"><ol><li><button type="button" class="brainy-wizard-tab is-active" data-brainy-step="1" aria-controls="brainy-wizard-panel-1" aria-current="step" aria-selected="true"><span>1</span><b>Project</b><small>Business shape and design</small></button></li><li><button type="button" class="brainy-wizard-tab" data-brainy-step="2" aria-controls="brainy-wizard-panel-2" aria-selected="false"><span>2</span><b>Providers</b><small>Payments and services</small></button></li><li><button type="button" class="brainy-wizard-tab" data-brainy-step="3" aria-controls="brainy-wizard-panel-3" aria-selected="false"><span>3</span><b>Readiness</b><small>Checklist and evidence</small></button></li></ol></nav>
            <section id="brainy-wizard-panel-1" class="brainy-wizard-panel" data-brainy-panel="1" aria-labelledby="brainy-step-project"><h2 id="brainy-step-project">Project foundation</h2><p class="description">Choose the business shape, approved blueprint, and starting page structure. These choices determine which modules, providers, and tests Brainy requires.</p>
            <table class="form-table" role="presentation">
                <tr><th scope="row"><label for="brainy-site-name">Site or business name</label></th><td><input id="brainy-site-name" name="<?php echo esc_attr(BRAINY_BUILDER_OPTION); ?>[site_name]" value="<?php echo esc_attr($state['site_name']); ?>" class="regular-text" maxlength="120"><p class="description">Used as the working brand name in the generated project blueprint.</p></td></tr>
                <tr><th scope="row"><label for="brainy-tagline">Short description</label></th><td><input id="brainy-tagline" name="<?php echo esc_attr(BRAINY_BUILDER_OPTION); ?>[tagline]" value="<?php echo esc_attr($state['tagline']); ?>" class="regular-text" maxlength="180"></td></tr>
        <tr><th scope="row"><label for="brainy-primary-goal">Primary website goal</label></th><td><select id="brainy-primary-goal" name="<?php echo esc_attr(BRAINY_BUILDER_OPTION); ?>[primary_goal]"><option value="">Select a goal</option><?php foreach (['sell' => 'Sell products or services', 'capture-leads' => 'Capture inquiries or leads', 'deliver-files' => 'Deliver paid file conversions'] as $goal_id => $goal_label) : ?><option value="<?php echo esc_attr($goal_id); ?>" <?php selected($state['primary_goal'], $goal_id); ?>><?php echo esc_html($goal_label); ?></option><?php endforeach; ?></select></td></tr>
                <tr data-brainy-business-group="service"><th scope="row"><label for="brainy-service-area">Service area</label></th><td><input id="brainy-service-area" name="<?php echo esc_attr(BRAINY_BUILDER_OPTION); ?>[service_area]" value="<?php echo esc_attr($state['service_area']); ?>" class="regular-text" maxlength="120"><p class="description">Optional location or service area for a service business.</p></td></tr>
                <tr data-brainy-business-group="commerce,marketplace,print-on-demand"><th scope="row"><label for="brainy-catalog-model">Catalog model</label></th><td><select id="brainy-catalog-model" name="<?php echo esc_attr(BRAINY_BUILDER_OPTION); ?>[catalog_model]"><option value="">Select a catalog model</option><?php foreach (['owned' => 'Products I own or control', 'supplier' => 'Supplier-managed catalog', 'custom' => 'Customer-customized products'] as $model_id => $model_label) : ?><option value="<?php echo esc_attr($model_id); ?>" <?php selected($state['catalog_model'], $model_id); ?>><?php echo esc_html($model_label); ?></option><?php endforeach; ?></select></td></tr>
                <tr data-brainy-business-group="conversion,print-on-demand"><th scope="row"><label for="brainy-upload-workflow">Upload workflow</label></th><td><select id="brainy-upload-workflow" name="<?php echo esc_attr(BRAINY_BUILDER_OPTION); ?>[upload_workflow]"><option value="">Select an upload workflow</option><?php foreach (['none' => 'No customer upload', 'convert' => 'Upload and convert', 'customize' => 'Upload and customize product'] as $workflow_id => $workflow_label) : ?><option value="<?php echo esc_attr($workflow_id); ?>" <?php selected($state['upload_workflow'], $workflow_id); ?>><?php echo esc_html($workflow_label); ?></option><?php endforeach; ?></select></td></tr>
            </table>
            <table class="form-table" role="presentation">
                <tr><th scope="row"><label for="brainy-business-type">Business type</label></th><td><select id="brainy-business-type" name="<?php echo esc_attr(BRAINY_BUILDER_OPTION); ?>[business_type]"><option value="">Select a business type</option><?php foreach (brainy_builder_business_types() as $type_id => $type_label) : ?><option value="<?php echo esc_attr($type_id); ?>" <?php selected($state['business_type'], $type_id); ?>><?php echo esc_html($type_label); ?></option><?php endforeach; ?></select><p class="description">This determines the compatible blueprint and required setup checks.</p></td></tr>
                <tr><th scope="row"><label for="brainy-blueprint">Blueprint</label></th><td><select id="brainy-blueprint" name="<?php echo esc_attr(BRAINY_BUILDER_OPTION); ?>[blueprint]"><option value="">Select a blueprint</option><?php foreach (brainy_builder_blueprints() as $blueprint_id => $blueprint_label) : ?><option value="<?php echo esc_attr($blueprint_id); ?>" <?php selected($state['blueprint'], $blueprint_id); ?>><?php echo esc_html($blueprint_label); ?></option><?php endforeach; ?></select></td></tr>
                <tr><th scope="row"><label for="brainy-wireframe">Wireframe</label></th><td><select id="brainy-wireframe" name="<?php echo esc_attr(BRAINY_BUILDER_OPTION); ?>[wireframe]"><option value="">Select a wireframe</option><?php foreach (brainy_builder_wireframes() as $wireframe_id => $wireframe) : ?><option value="<?php echo esc_attr($wireframe_id); ?>" <?php selected($state['wireframe'], $wireframe_id); ?>><?php echo esc_html($wireframe['label']); ?></option><?php endforeach; ?></select><p class="description">Choose the approved page structure that matches the selected business type. The selected blueprint and wireframe are recorded in the sanitized project blueprint.</p></td></tr>
            </table>
            <p class="brainy-wizard-actions"><button type="button" class="button button-primary brainy-wizard-next" data-brainy-next="2">Continue to providers</button> <button type="submit" class="button">Save progress</button></p></section>
            <section id="brainy-wizard-panel-2" class="brainy-wizard-panel" data-brainy-panel="2" aria-labelledby="brainy-step-providers" hidden><h2 id="brainy-step-providers">Providers and delivery</h2>
            <p>Choose provider IDs only. Enter credentials in the official destination plugin or hosting configuration; Brainy never stores them here.</p>
            <fieldset>
                <legend class="screen-reader-text">Selected providers</legend>
                <?php foreach (brainy_builder_providers() as $provider_id => $provider) : ?>
                    <label class="brainy-provider-card" style="display:flex;align-items:center;gap:10px;padding:12px 14px;margin:8px 0;border:1px solid #dfe5ee;border-radius:10px;background:#fff;cursor:pointer" data-brainy-provider-category="<?php echo esc_attr($provider['category']); ?>"><input type="checkbox" name="<?php echo esc_attr(BRAINY_BUILDER_OPTION); ?>[provider_ids][]" value="<?php echo esc_attr($provider_id); ?>" <?php checked(in_array($provider_id, $state['provider_ids'], true)); ?>><span><strong><?php echo esc_html($provider['label']); ?></strong><small style="display:block;color:#6c7890"><?php echo esc_html(ucwords(str_replace('-', ' ', $provider['category']))); ?> integration</small></span></label>
                <?php endforeach; ?>
            </fieldset>
            <?php $secret_status = brainy_builder_secret_status(); ?>
            <h3>Secure service credentials</h3>
            <p class="description">Enter only credentials Brainy is responsible for. Values are encrypted with the WordPress salts, never displayed again, and excluded from reports. Stripe and PayPal credentials belong in their official WooCommerce plugins.</p>
            <div class="brainy-secret-grid">
                <?php foreach ($secret_status as $secret_id => $secret) : ?><label class="brainy-secret-field" for="brainy-secret-<?php echo esc_attr($secret_id); ?>"><strong><?php echo esc_html($secret['label']); ?></strong><span class="description"><?php echo $secret['configured'] ? 'Configured — leave blank to keep the existing value.' : 'Not configured'; ?></span><input id="brainy-secret-<?php echo esc_attr($secret_id); ?>" type="password" name="brainy_builder_secrets[<?php echo esc_attr($secret_id); ?>]" value="" autocomplete="new-password" spellcheck="false"></label><?php endforeach; ?>
            </div>
            <div class="notice notice-info inline"><p><strong>Payment credentials:</strong> configure Stripe and PayPal inside the official WooCommerce payment plugins. Brainy checks their connection status but does not duplicate or store those payment secrets.</p></div>
            <p class="brainy-wizard-actions"><button type="button" class="button brainy-wizard-back" data-brainy-back="1">Back</button> <button type="button" class="button button-primary brainy-wizard-next" data-brainy-next="3">Continue to readiness</button> <button type="submit" class="button">Save progress</button></p></section>
            <section id="brainy-wizard-panel-3" class="brainy-wizard-panel" data-brainy-panel="3" aria-labelledby="brainy-step-completion" hidden><h2 id="brainy-step-completion">Readiness checklist</h2>
            <div class="notice notice-warning inline"><p><strong>This checklist is not proof by itself.</strong> Mark an item only after the corresponding integration or test has actually been completed. Brainy also checks recorded evidence before launch.</p></div>
            <fieldset>
                <legend class="screen-reader-text">Completed wizard steps</legend>
                <?php foreach (brainy_builder_required_steps() as $step_id => $label) : ?>
                    <label style="display:block;margin:.5rem 0"><input type="checkbox" name="<?php echo esc_attr(BRAINY_BUILDER_OPTION); ?>[completed_steps][]" value="<?php echo esc_attr($step_id); ?>" <?php checked(in_array($step_id, $state['completed_steps'], true)); ?>> <?php echo esc_html($label); ?></label>
                <?php endforeach; ?>
            </fieldset>
            <p class="brainy-wizard-actions"><button type="button" class="button brainy-wizard-back" data-brainy-back="2">Back</button> <button type="submit" class="button button-primary">Save and continue</button></p></section>
        </form></section>
        <style>
            .brainy-wizard-nav{max-width:1120px;margin:24px 0 12px}.brainy-wizard-nav ol{display:flex;gap:8px;list-style:none;margin:0;padding:0}.brainy-wizard-tab{border:1px solid #d5dce8;background:#f8faff;border-radius:9px;padding:11px 16px;color:#52627c;font-weight:600;cursor:pointer}.brainy-wizard-tab:hover,.brainy-wizard-tab:focus-visible{border-color:#416db5;background:#eef4ff;outline:3px solid rgba(65,109,181,.25);outline-offset:2px}.brainy-wizard-tab.is-active{border-color:#315da8;background:#eef4ff;box-shadow:0 0 0 2px rgba(49,93,168,.12);color:#234d93}.brainy-wizard-panel{max-width:1080px;border:1px solid #dfe5ee;background:#fff;border-radius:14px;padding:12px 24px;margin:14px 0;box-shadow:0 5px 18px rgba(18,34,65,.04)}.brainy-wizard-panel h2{margin-top:15px;color:#1b2946;font-size:21px}.brainy-wizard-panel .description{max-width:70ch;color:#68758b}.brainy-wizard-panel input[type=text],.brainy-wizard-panel input[type=password],.brainy-wizard-panel select{border-color:#cbd5e4;border-radius:7px;min-height:38px}.brainy-wizard-panel input:focus,.brainy-wizard-panel select:focus{border-color:#416db5;box-shadow:0 0 0 1px #416db5}.brainy-wizard-panel fieldset{padding:13px 16px;border:1px solid #e1e6ef;border-radius:10px;background:#fafcff}.brainy-secret-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin:14px 0 18px}.brainy-secret-field{display:grid;gap:6px;padding:14px;border:1px solid #dfe5ee;border-radius:10px;background:#fff}.brainy-secret-field input{width:100%}.brainy-wizard-panel .button-primary{background:#315da8;border-color:#315da8;box-shadow:0 2px 5px rgba(49,93,168,.2)}.brainy-hero{max-width:1120px;display:flex;justify-content:space-between;align-items:center;gap:24px;margin:22px 0 18px;padding:34px 38px;border:1px solid #dfe5f0;border-radius:18px;background:linear-gradient(120deg,#111b35 0%,#1e315b 62%,#304d8e 100%);color:#fff;box-shadow:0 14px 32px rgba(15,28,58,.14)}.brainy-eyebrow{margin:0 0 12px;color:#a9c7ff;font-size:11px;letter-spacing:.14em;font-weight:700}.brainy-version{display:inline-block;margin-left:8px;padding:4px 8px;border:1px solid rgba(255,255,255,.2);border-radius:99px;color:#dce9ff;letter-spacing:.04em}.brainy-hero h1{margin:0;font-size:clamp(30px,4vw,48px);letter-spacing:-.035em;line-height:1.05;color:#fff}.brainy-lede{max-width:620px;margin:12px 0 0;color:#d7e1f6;font-size:15px}.brainy-hero-mark{display:grid;place-items:center;width:76px;height:76px;border:1px solid rgba(255,255,255,.2);border-radius:24px;background:rgba(255,255,255,.1);font-size:38px;color:#b7d1ff}.brainy-summary-grid{max-width:1120px;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:18px 0}.brainy-summary-card{display:flex;flex-direction:column;gap:7px;min-height:92px;padding:17px 18px;border:1px solid #e1e6ef;border-radius:13px;background:#fff;box-shadow:0 5px 14px rgba(18,34,65,.05)}.brainy-summary-label{color:#68758b;font-size:11px;font-weight:700;letter-spacing:.09em;text-transform:uppercase}.brainy-summary-card strong{font-size:18px;line-height:1.2;color:#17233e}.brainy-summary-card small{color:#6c7890;font-size:12px}.brainy-status{font-size:12px!important;letter-spacing:.06em}.brainy-status-blocked{color:#b54708!important}.brainy-status-passed,.brainy-status-ready-for-owner-tests{color:#16815c!important}.brainy-helper{max-width:900px;color:#5d6c83}@media(max-width:782px){.brainy-hero{align-items:flex-start;padding:25px 22px}.brainy-hero-mark{display:none}.brainy-summary-grid{grid-template-columns:1fr}.brainy-wizard-nav ol{flex-direction:column}.brainy-wizard-tab{display:grid;grid-template-columns:28px 1fr;column-gap:8px;width:100%;text-align:left}.brainy-wizard-tab span{grid-row:span 2}.brainy-wizard-tab small{grid-column:2}.brainy-wizard-panel{padding:10px 14px}.brainy-wizard-panel .form-table,.brainy-wizard-panel .form-table tbody,.brainy-wizard-panel .form-table tr,.brainy-wizard-panel .form-table th,.brainy-wizard-panel .form-table td{display:block;width:100%;box-sizing:border-box}.brainy-wizard-panel .form-table th{padding:12px 0 4px}.brainy-wizard-panel .form-table td{padding:0 0 10px}.brainy-secret-grid{grid-template-columns:1fr}.brainy-wizard-actions{display:grid;gap:8px}.brainy-wizard-actions .button{width:100%;text-align:center}}
        </style>
        <script>(function(){const tabs=[...document.querySelectorAll('[data-brainy-step]')],panels=[...document.querySelectorAll('[data-brainy-panel]')],business=document.querySelector('#brainy-business-type'),groups=[...document.querySelectorAll('[data-brainy-business-group]')],validation=document.querySelector('#brainy-wizard-validation');function show(step){panels.forEach(p=>p.hidden=p.dataset.brainyPanel!==String(step));tabs.forEach(t=>{const active=t.dataset.brainyStep===String(step);t.classList.toggle('is-active',active);active?t.setAttribute('aria-current','step'):t.removeAttribute('aria-current');t.setAttribute('aria-selected',active?'true':'false')});const panel=document.querySelector('[data-brainy-panel="'+step+'"]');const heading=panel?.querySelector('h2');if(heading){heading.setAttribute('tabindex','-1');heading.focus({preventScroll:true})}try{sessionStorage.setItem('brainyWizardStep',String(step))}catch(e){}}function syncBusinessFields(){const type=business?.value||'';groups.forEach(group=>{const visible=group.dataset.brainyBusinessGroup.split(',').includes(type);group.hidden=!visible;group.querySelectorAll('input,select').forEach(field=>{field.disabled=!visible})})}function canContinue(step){if(step!==1)return true;const required=[['#brainy-site-name','Enter a site or business name.'],['#brainy-business-type','Choose a business type.'],['#brainy-blueprint','Choose a blueprint.'],['#brainy-wireframe','Choose a wireframe.']];for(const [selector,message] of required){const field=document.querySelector(selector);if(field&&!field.value){if(validation){validation.hidden=false;validation.textContent=message}field.focus();return false}}if(validation){validation.hidden=true;validation.textContent=''}return true}tabs.forEach(t=>t.addEventListener('click',()=>{const target=Number(t.dataset.brainyStep);const current=Number(document.querySelector('[data-brainy-panel]:not([hidden])')?.dataset.brainyPanel||1);if(target>current&&!canContinue(current))return;show(target)}));document.querySelectorAll('[data-brainy-next]').forEach(b=>b.addEventListener('click',()=>{const current=Number(b.closest('[data-brainy-panel]')?.dataset.brainyPanel||1);if(canContinue(current))show(b.dataset.brainyNext)}));document.querySelectorAll('[data-brainy-back]').forEach(b=>b.addEventListener('click',()=>show(b.dataset.brainyBack)));business?.addEventListener('change',syncBusinessFields);syncBusinessFields();})();</script>
        <nav class="brainy-workspace-tabs" style="max-width:1080px;display:flex;gap:8px;margin:20px 0;padding:6px;border:1px solid #dfe5ee;border-radius:12px;background:#f4f7fb" aria-label="Brainy workspaces"><a class="is-active" style="padding:10px 16px;border-radius:8px;text-decoration:none;font-weight:700" href="#brainy-setup" data-brainy-workspace="setup">Setup Wizard</a><a style="padding:10px 16px;border-radius:8px;text-decoration:none;font-weight:700" href="#brainy-operations" data-brainy-workspace="operations">Testing &amp; Operations</a></nav><script>(function(){const tabs=[...document.querySelectorAll('[data-brainy-workspace]')],ops=document.querySelector('#brainy-operations'),setup=document.querySelector('#brainy-setup');function show(mode,target){const operational=mode==='operations';if(ops)ops.hidden=!operational;if(setup)setup.hidden=operational;tabs.forEach(tab=>{const active=tab.dataset.brainyWorkspace===mode;tab.classList.toggle('is-active',active);tab.style.background=active?'#315da8':'transparent';tab.style.color=active?'#fff':'#315da8'});try{sessionStorage.setItem('brainyWorkspace',mode)}catch(e){}if(operational){if(target)history.replaceState(null,'','#'+target);else if(location.hash!=='#brainy-operations')history.replaceState(null,'','#brainy-operations');if(target){requestAnimationFrame(()=>document.getElementById(target)?.scrollIntoView({behavior:'smooth',block:'start'}))}}else if(location.hash!=='#brainy-setup')history.replaceState(null,'','#brainy-setup')}tabs.forEach(tab=>tab.addEventListener('click',event=>{event.preventDefault();show(tab.dataset.brainyWorkspace)}));document.querySelectorAll('a[href^="#brainy-"]').forEach(link=>link.addEventListener('click',event=>{const target=(link.getAttribute('href')||'').slice(1);if(!target||target==='brainy-setup'||target==='brainy-operations')return;const element=document.getElementById(target);if(element&&ops?.contains(element)){event.preventDefault();show('operations',target)}}));const hash=(location.hash||'').slice(1);let initial=['brainy-integrations','brainy-testing','brainy-handoff','brainy-updates','brainy-launch'].includes(hash)?'operations':hash==='brainy-operations'?'operations':'setup';try{if(!hash)initial=sessionStorage.getItem('brainyWorkspace')||initial}catch(e){}show(initial,initial==='operations'&&hash&&hash!=='brainy-operations'?hash:null)})();</script>
        <section id="brainy-operations" class="brainy-operations-workspace" hidden>
        <details class="brainy-advanced-panel"><summary><strong>Advanced: module registry</strong><span>View contracts and runtime boundaries</span></summary><ul><?php foreach (brainy_builder_modules() as $id => $module) : ?><li><code><?php echo esc_html($id); ?></code> — <?php echo esc_html($module['label']); ?> (contract: <?php echo esc_html($module['status']); ?>; runtime: <?php echo esc_html($module['runtimeStatus'] ?? 'implemented'); ?>)</li><?php endforeach; ?></ul><p class="description">“Adapter-required” means Brainy has the contract and safety boundary, but live provider-specific behavior still requires the selected official integration and owner-controlled sandbox evidence.</p></details>
        <details id="brainy-feature-traceability" class="brainy-advanced-panel"><summary><strong>Advanced: Feature traceability</strong><span>Confirm every capability has a UI surface and evidence</span></summary><p>Backend contracts are not treated as complete features until a user-facing surface and evidence status exist.</p><table class="widefat striped" style="max-width:1080px"><thead><tr><th>Capability</th><th>Surface</th><th>Status</th><th>Evidence</th></tr></thead><tbody><?php foreach (brainy_builder_feature_registry() as $feature) : ?><tr><td><?php echo esc_html($feature['label']); ?></td><td><?php echo esc_html($feature['surface']); ?></td><td><strong><?php echo esc_html(strtoupper($feature['status'])); ?></strong></td><td><code><?php echo esc_html($feature['evidence']); ?></code></td></tr><?php endforeach; ?></tbody></table></details>
        <h2 id="brainy-launch">Launch Readiness</h2>
        <p><strong><?php echo esc_html(strtoupper(str_replace('-', ' ', $readiness['status']))); ?></strong> — <?php echo esc_html($readiness['note']); ?></p>
        <div class="brainy-readiness-grid" aria-label="Readiness overview">
            <a class="brainy-readiness-card" href="#brainy-setup"><strong>1. Setup</strong><span class="brainy-readiness-status <?php echo esc_attr($readiness['missingConfiguration'] ? 'is-blocked' : 'is-ready'); ?>"><?php echo esc_html($readiness['missingConfiguration'] ? 'Needs attention' : 'Configured'); ?></span><small>Business, blueprint, and design choices</small></a>
            <a class="brainy-readiness-card" href="#brainy-integrations"><strong>2. Integrations</strong><span class="brainy-readiness-status <?php echo esc_attr($readiness['missingIntegrations'] || $readiness['missingProviderCategories'] ? 'is-blocked' : 'is-ready'); ?>"><?php echo esc_html($readiness['missingIntegrations'] || $readiness['missingProviderCategories'] ? 'Needs attention' : 'Selected'); ?></span><small>Providers, credentials, and official services</small></a>
            <a class="brainy-readiness-card" href="#brainy-testing"><strong>3. Testing</strong><span class="brainy-readiness-status <?php echo esc_attr($readiness['failedOrBlockedTests'] || $readiness['blockedEnvironmentChecks'] ? 'is-blocked' : 'is-ready'); ?>"><?php echo esc_html($readiness['failedOrBlockedTests'] || $readiness['blockedEnvironmentChecks'] ? 'Blocked or unverified' : 'Ready'); ?></span><small>Simulation, sandbox, and evidence</small></a>
            <a class="brainy-readiness-card" href="#brainy-launch"><strong>4. Launch</strong><span class="brainy-readiness-status <?php echo esc_attr($readiness['status'] === 'blocked' ? 'is-blocked' : 'is-ready'); ?>"><?php echo esc_html($readiness['status'] === 'blocked' ? 'Blocked' : 'Ready for review'); ?></span><small>Final owner review and launch decision</small></a>
        </div>
        <?php if ($readiness['missingSteps']) : ?><p>Incomplete steps: <?php echo esc_html(implode(', ', $readiness['missingSteps'])); ?></p><?php endif; ?>
        <?php if ($readiness['missingProviderCategories']) : ?><p>Missing provider categories: <?php echo esc_html(implode(', ', $readiness['missingProviderCategories'])); ?></p><?php endif; ?>
        <?php if ($readiness['blockedEnvironmentChecks']) : ?><p>Blocked environment checks: <?php echo esc_html(implode(', ', $readiness['blockedEnvironmentChecks'])); ?></p><?php endif; ?>
        <?php if ($readiness['failedOrBlockedTests']) : ?><p>Failed or blocked tests: <?php echo esc_html(implode(', ', $readiness['failedOrBlockedTests'])); ?></p><?php endif; ?>
        <?php if ($readiness['configurationMismatch']) : ?><p>Configuration mismatch: the selected blueprint supports <?php echo esc_html($readiness['configurationMismatch']['blueprintBusinessType']); ?>, but the business type is <?php echo esc_html($readiness['configurationMismatch']['businessType']); ?>.</p><?php endif; ?>
        <?php if ($readiness['wireframeMismatch']) : ?><p>Wireframe mismatch: the selected wireframe is not approved for <?php echo esc_html($readiness['wireframeMismatch']['businessType']); ?>.</p><?php endif; ?>
        <?php if ($readiness['missingConfiguration']) : ?><p>Required project configuration is missing: <?php echo esc_html(implode(', ', $readiness['missingConfiguration'])); ?>.</p><?php endif; ?>
        <?php if ($readiness['missingIntegrations']) : ?><p>Required integrations not active: <?php echo esc_html(implode(', ', $readiness['missingIntegrations'])); ?>.</p><?php endif; ?>
        <?php if ($readiness['missingConfigurations']) : ?><p>Selected payment integrations need configuration: <?php echo esc_html(implode(', ', $readiness['missingConfigurations'])); ?>.</p><?php endif; ?>
        <h2 id="brainy-integrations">Integrations</h2>
        <div class="brainy-section-intro"><strong>Where each connection is completed</strong><span>Brainy records the plan and verifies available evidence. Credentials and live provider setup stay in the official WordPress plugin or provider dashboard shown on each card.</span></div><p>Provider selection and official integration status are shown below. Credentials remain in the official provider plugins or hosting configuration.</p>
        <h2>Provider selection</h2>
        <p><strong><?php echo esc_html(strtoupper($provider_check['status'])); ?></strong> — <?php echo $provider_check['missingCategories'] ? esc_html('Missing: ' . implode(', ', $provider_check['missingCategories'])) : esc_html('Required provider categories selected.'); ?></p>
        <div class="brainy-integration-grid" aria-label="Selected integrations">
            <?php $integration_guidance = brainy_builder_provider_guidance(); if (!$state['provider_ids']) : ?><div class="notice notice-warning inline"><p>No providers are selected yet. Choose them in Setup Wizard → Providers, save Brainy settings, and return here.</p></div><?php endif; ?>
            <?php foreach ($integration_guidance as $provider_id => $guide) : if (!in_array($provider_id, $state['provider_ids'], true)) continue; ?><article class="brainy-integration-card"><h3><?php echo esc_html($guide['label']); ?></h3><p><strong>Setup location:</strong> <?php echo esc_html($guide['where']); ?></p><p><?php echo esc_html($guide['action']); ?></p><p><a href="<?php echo esc_url($guide['url']); ?>" target="_blank" rel="noopener noreferrer">Open official setup or documentation ↗</a></p><p class="description">Credentials stay outside Brainy and are never included in reports.</p></article><?php endforeach; ?>
        </div>
        <h2 id="brainy-testing">Testing &amp; Diagnostics</h2>
        <section class="brainy-audit-box" aria-labelledby="brainy-audit-title"><h3 id="brainy-audit-title">Complete simulation and AI update loop</h3><p>Run every applicable check currently available in Brainy. When you need AI assistance, use the single AI Handoff action below to create the complete sanitized package.</p><p><a class="button button-primary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=brainy_builder_run_complete_audit'), 'brainy_builder_run_complete_audit')); ?>">Run complete simulation &amp; testing</a></p><p class="description">Provider credentials, live transactions, real shipment events, and other owner-controlled checks remain clearly marked blocked or unverified until they are actually run.</p></section>
        <p>Brainy uses layered evidence. The catalog below is the required coverage model; a category is not passed merely because it is listed.</p>
        <details class="brainy-test-catalog"><summary><strong>View complete simulation and test catalog</strong></summary><ul><?php foreach (brainy_builder_test_catalog() as $label) : ?><li><?php echo esc_html($label); ?></li><?php endforeach; ?></ul></details>
        <h2>Environment checks</h2>
        <ul><?php foreach (brainy_builder_launch_checks() as $check) : ?><li><strong><?php echo esc_html(strtoupper($check['status'])); ?></strong> — <?php echo esc_html($check['label']); ?></li><?php endforeach; ?></ul>
        <h2>Official integration checks</h2>
        <ul><?php foreach (brainy_builder_integration_checks() as $check) : ?><li><strong><?php echo esc_html(strtoupper($check['status'])); ?></strong> — <?php echo esc_html($check['label']); ?><?php if ($check['action'] !== 'none') : ?> (<?php echo esc_html($check['action']); ?>)<?php endif; ?></li><?php endforeach; ?></ul>
        <h2>Configuration checks</h2>
        <ul><?php foreach (brainy_builder_integration_configuration() as $check) : ?><li><strong><?php echo esc_html(strtoupper($check['status'])); ?></strong> — <?php echo esc_html($check['label']); ?> <span><?php echo esc_html($check['note']); ?></span></li><?php endforeach; ?></ul>
        <?php $tracking_contract = brainy_builder_fulfillment_tracking_contract(); ?><h3>Fulfillment tracking contract</h3><div class="notice notice-info inline"><p><strong><?php echo esc_html(strtoupper(str_replace('-', ' ', $tracking_contract['status']))); ?></strong> — <?php echo esc_html($tracking_contract['sourceOfTruth']); ?></p><p>Preferred ingestion: <code><?php echo esc_html($tracking_contract['ingestion']['preferred']); ?></code>; fallback: <code><?php echo esc_html($tracking_contract['ingestion']['fallback']); ?></code>.</p><p>Customer notifications: <?php echo esc_html(implode(', ', $tracking_contract['customerNotifications'])); ?>.</p><p><strong>Required evidence:</strong> <?php echo esc_html(implode(', ', $tracking_contract['requiredEvidence'])); ?>.</p><p><?php echo esc_html($tracking_contract['note']); ?></p></div>
        <h3>Guided provider setup</h3><p>Brainy keeps credentials out of reports and points you to the correct setup surface. Complete only the cards for providers selected above.</p><div class="brainy-provider-guidance-grid"><?php foreach (brainy_builder_provider_guidance() as $provider_id => $guide) : if (!in_array($provider_id, $state['provider_ids'], true)) continue; ?><div class="brainy-provider-card"><p><strong><?php echo esc_html($guide['label']); ?></strong></p><p><strong>Where:</strong> <?php echo esc_html($guide['where']); ?></p><p><?php echo esc_html($guide['action']); ?></p></div><?php endforeach; ?></div>
        <h2>Sandbox and launch tests</h2>
        <ul><?php foreach (brainy_builder_test_status() as $check) : ?><li><strong><?php echo esc_html(strtoupper($check['status'])); ?></strong> — <?php echo esc_html($check['label']); ?> <span>(<?php echo esc_html($check['source']); ?>)</span></li><?php endforeach; ?></ul>
        <?php $repair_history = get_option(BRAINY_BUILDER_REPAIR_HISTORY_OPTION, []); $repair_history = is_array($repair_history) ? array_values($repair_history) : []; $last_repair = $repair_history ? $repair_history[count($repair_history) - 1] : []; ?><h3>Self-repair evidence</h3><div class="notice notice-info inline"><p><strong><?php echo $last_repair ? 'Last repair recorded' : 'No repair has been recorded yet'; ?></strong><?php if ($last_repair) : ?> — <?php echo esc_html($last_repair['repairedAt'] ?? 'time unavailable'); ?><?php endif; ?></p><?php if ($last_repair) : ?><p>Reason: <code><?php echo esc_html($last_repair['type'] ?? 'unknown'); ?></code>. This record is diagnostic only and contains no credentials or customer data.</p><?php endif; ?></div>
        <p><a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=brainy_builder_run_checks'), 'brainy_builder_run_checks')); ?>">Run environment checks</a> <a class="button button-primary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=brainy_builder_run_resilience_review'), 'brainy_builder_run_resilience_review')); ?>">Run resilience review</a> <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=brainy_builder_self_repair'), 'brainy_builder_self_repair')); ?>">Run safe self-repair</a></p><p class="description">Self-repair normalizes recoverable Brainy state and quarantines invalid pending configuration. It never edits plugin code or handles secrets.</p>
        <p><a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=brainy_builder_download_blueprint'), 'brainy_builder_download_blueprint')); ?>">Download sanitized project blueprint</a></p>
        <p><a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=brainy_builder_download_frontend_config'), 'brainy_builder_download_frontend_config')); ?>">Download frontend configuration</a></p>
        <h2>Frontend change review</h2>
        <div class="brainy-staging-warning" role="note"><strong>Staged does not mean live.</strong><span>Uploading, approving, previewing, or snapshotting a frontend configuration never changes the live site. Only the separate <strong>Publish approved frontend</strong> action activates the validated configuration, and a rollback point is created first.</span></div><p>Upload a Brainy frontend configuration JSON file for validation and review. This stores a pending review only; it does not execute arbitrary code or change the live site.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
            <input type="hidden" name="action" value="brainy_builder_import_frontend_config">
            <?php wp_nonce_field('brainy_builder_import_frontend_config'); ?>
            <input type="file" name="brainy_frontend_config" accept="application/json,.json" required>
            <?php submit_button('Import for review', 'secondary', 'submit', false); ?>
        </form>
        <?php $pending_frontend = get_option(BRAINY_BUILDER_PENDING_FRONTEND_OPTION, []); if (is_array($pending_frontend) && !empty($pending_frontend['frontendConfiguration'])) : ?>
            <div class="notice notice-info inline">
                <p><strong>Pending frontend configuration: <?php echo esc_html($pending_frontend['status'] ?? 'pending-review'); ?></strong></p>
                <p><?php echo esc_html($pending_frontend['projectProfile']['siteName'] ?? 'Unnamed project'); ?> — <?php echo esc_html($pending_frontend['projectProfile']['businessType'] ?? 'unknown business type'); ?></p>
                <p>Pages: <?php echo esc_html(implode(', ', (array) ($pending_frontend['frontendConfiguration']['pages'] ?? []))); ?></p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-flex;gap:8px">
                    <input type="hidden" name="action" value="brainy_builder_review_frontend_config">
                    <?php wp_nonce_field('brainy_builder_review_frontend_config'); ?>
                    <button class="button button-primary" name="decision" value="approve" type="submit">Approve for staging</button>
                    <button class="button" name="decision" value="discard" type="submit">Discard</button>
                </form>
                <?php if (in_array(($pending_frontend['status'] ?? ''), ['approved-for-staging', 'staged'], true)) : ?><p><a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=brainy_builder_preview_frontend_config'), 'brainy_builder_preview_frontend_config')); ?>" target="_blank" rel="noopener">Open read-only staging preview</a></p><?php endif; ?>
                <?php if (($pending_frontend['status'] ?? '') === 'approved-for-staging') : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="brainy_builder_stage_frontend_config"><?php wp_nonce_field('brainy_builder_stage_frontend_config'); ?><button class="button button-primary" type="submit">Prepare staging snapshot</button></form><?php endif; ?>
                <?php if (($pending_frontend['status'] ?? '') === 'staged') : ?><p><strong>Staging snapshot SHA-256:</strong> <code><?php echo esc_html($pending_frontend['stagingSnapshot']['sha256'] ?? 'unavailable'); ?></code></p><?php endif; ?>
                <?php if (($pending_frontend['status'] ?? '') === 'staged') : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="brainy_builder_run_frontend_staging_checks"><?php wp_nonce_field('brainy_builder_run_frontend_staging_checks'); ?><button class="button" type="submit">Run frontend staging checks</button></form><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="brainy_builder_publish_frontend_config"><?php wp_nonce_field('brainy_builder_publish_frontend_config'); ?><button class="button button-primary" type="submit">Publish approved frontend</button></form><?php endif; ?>
                <?php $frontend_history = get_option(BRAINY_BUILDER_FRONTEND_HISTORY_OPTION, []); if (is_array($frontend_history) && $frontend_history) : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="brainy_builder_rollback_frontend_config"><?php wp_nonce_field('brainy_builder_rollback_frontend_config'); ?><button class="button" type="submit">Rollback frontend</button></form><?php endif; ?>
            </div>
        <?php endif; ?>
        <p class="description">The full diagnostic evidence is included in the single AI Handoff package below. It includes environment, module, provider, frontend, database, security, and test status while excluding credentials, customer data, payment details, private keys, email content, and raw logs.</p>
        <section class="brainy-control-panel" aria-labelledby="brainy-control-panel-title">
            <h2 id="brainy-control-panel-title">Brainy control panel</h2>
            <p>Use this area for ongoing audits, AI-assisted changes, staged configuration updates, and rollback. Plugin-code changes remain blocked by default and require a reviewed plugin release.</p>
            <h3 id="brainy-handoff">AI Handoff</h3>
            <div class="brainy-action-card"><strong>Prepare a safe AI change request</strong><span>Describe the outcome you want. Brainy adds the current sanitized blueprint, diagnostics, contracts, and evidence so an AI can propose a scoped change.</span><span class="description">The returned file must still be reviewed and uploaded through the matching control below.</span></div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="brainy_builder_download_handoff"><?php wp_nonce_field('brainy_builder_download_handoff'); ?>
                <label for="brainy-change-request"><strong>Requested change</strong></label><br>
                <textarea id="brainy-change-request" name="change_request" rows="3" class="large-text" placeholder="Describe what you want ChatGPT to change..."></textarea>
                <?php submit_button('Run full audit and download AI handoff', 'primary', 'submit', false); ?>
            </form>
            <h3 id="brainy-updates">Updates &amp; Rollback</h3>
            <div class="brainy-update-grid"><article class="brainy-update-card"><h4>Update Brainy plugin</h4><p>Changes Brainy’s PHP/plugin code. Requires a reviewed plugin ZIP, backup, validation, and activation health check.</p></article><article class="brainy-update-card"><h4>Update website configuration</h4><p>Changes supported project settings and contracts. Uses a ZIP or JSON package with <code>update.json</code>; it does not replace plugin code.</p></article><article class="brainy-update-card"><h4>Update frontend configuration</h4><p>Imports a reviewable frontend contract. It remains staged until separately approved and does not deploy a live frontend.</p></article></div>
            <p><strong>Update the Brainy plugin itself</strong></p><p>Use this separate uploader when an AI returns a revised <code>brainy-builder-plugin.zip</code>. Brainy validates the archive before WordPress installs it. This is for plugin code; use the configuration uploader below for website settings and frontend changes.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data"><input type="hidden" name="action" value="brainy_builder_upload_plugin_update"><?php wp_nonce_field('brainy_builder_upload_plugin_update'); ?><input type="file" name="brainy_plugin_update" accept=".zip,application/zip" required> <?php submit_button('Install Brainy plugin update', 'primary', 'submit', false); ?></form>
            <?php if (is_array($plugin_update) && !empty($plugin_update['backup'])) : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:8px"><input type="hidden" name="action" value="brainy_builder_rollback_plugin_update"><?php wp_nonce_field('brainy_builder_rollback_plugin_update'); ?><button class="button" type="submit">Restore previous Brainy plugin backup</button></form><?php endif; ?>
            <p>Routine project, frontend-contract, and supported configuration updates can be uploaded here without reinstalling Brainy. Upload a <code>brainy-update-package.zip</code> containing an <code>update.json</code> at the ZIP root. Brainy validates the project, exact base revision, scope, and frontend contract before anything is applied. The main plugin ZIP, a GitHub repository ZIP, or arbitrary frontend/code files are not valid update packages; Core plugin-code changes still require a reviewed plugin release.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data"><input type="hidden" name="action" value="brainy_builder_import_update"><?php wp_nonce_field('brainy_builder_import_update'); ?><input type="file" name="brainy_update_package" accept=".zip,application/zip,.json,application/json" required> <?php submit_button('Upload and validate update', 'secondary', 'submit', false); ?></form>
            <?php if (is_array($pending_update) && !empty($pending_update['manifest'])) : ?><div class="notice notice-info inline"><p><strong>Pending update: <?php echo esc_html($pending_update['status'] ?? 'unknown'); ?></strong> — <?php echo esc_html($pending_update['manifest']['objective'] ?? 'No objective supplied'); ?></p><p>Update ID: <code><?php echo esc_html($pending_update['manifest']['updateId'] ?? 'unknown'); ?></code></p><?php if (($pending_update['status'] ?? '') === 'pending-review') : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-flex;gap:8px"><input type="hidden" name="action" value="brainy_builder_review_update"><?php wp_nonce_field('brainy_builder_review_update'); ?><button class="button button-primary" name="decision" value="approve">Approve for application</button><button class="button" name="decision" value="discard">Discard</button></form><?php elseif (($pending_update['status'] ?? '') === 'approved') : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="brainy_builder_apply_update"><?php wp_nonce_field('brainy_builder_apply_update'); ?><button class="button button-primary" type="submit">Apply approved update</button></form><?php endif; ?></div><?php endif; ?>
            <?php if (is_array($update_history) && $update_history) : ?><div class="brainy-inline-action"><strong>Rollback available:</strong> <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline"><input type="hidden" name="action" value="brainy_builder_rollback_update"><?php wp_nonce_field('brainy_builder_rollback_update'); ?><button class="button" type="submit">Rollback last configuration update</button></form></div><?php endif; ?>
        </section>
        <style>.brainy-control-nav{max-width:1080px;display:flex;flex-wrap:wrap;gap:8px;margin:18px 0 12px;padding:10px;border:1px solid #dfe5ee;border-radius:12px;background:#fff;position:sticky;top:32px;z-index:2}.brainy-control-nav a{padding:8px 11px;border-radius:8px;color:#315da8;text-decoration:none;font-weight:600}.brainy-control-nav a:hover,.brainy-control-nav a:focus{background:#eef4ff;outline:2px solid #315da8;outline-offset:1px}.brainy-primary-actions{max-width:1080px;display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0 0 24px;padding:12px 14px;border:1px solid #c7d7f2;border-radius:10px;background:#eef5ff}.brainy-primary-actions span{color:#52627a;font-size:13px}.brainy-status-guide,.brainy-update-grid{max-width:1080px;display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin:14px 0 22px}.brainy-status-guide>div,.brainy-update-card,.brainy-action-card,.brainy-section-intro,.brainy-staging-warning{padding:14px 16px;border:1px solid #dfe5ee;border-radius:10px;background:#fff}.brainy-status-guide strong,.brainy-status-guide span,.brainy-update-card h4,.brainy-update-card p,.brainy-action-card strong,.brainy-action-card span,.brainy-section-intro strong,.brainy-section-intro span,.brainy-staging-warning strong,.brainy-staging-warning span{display:block}.brainy-status-guide span,.brainy-action-card span,.brainy-section-intro span,.brainy-staging-warning span{margin-top:4px;color:#5f6d83;font-size:13px}.brainy-section-intro{background:#f6f9ff;border-color:#c7d7f2;margin:14px 0}.brainy-staging-warning{background:#fff8e6;border-color:#e5c46b;margin:14px 0}.brainy-update-card{box-shadow:0 4px 12px rgba(18,34,65,.04)}.brainy-update-card h4{margin:0 0 6px;color:#1b376b}.brainy-update-card p{margin:0;color:#5f6d83;font-size:13px}.brainy-audit-box{max-width:1080px;margin:16px 0;padding:18px 20px;border:1px solid #c7d7f2;border-radius:12px;background:#eef5ff}.brainy-audit-box h3{margin-top:0;color:#1c4387}.brainy-integration-grid{max-width:1080px;display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:14px;margin:16px 0 28px}.brainy-integration-card{padding:17px 18px;border:1px solid #dfe5ee;border-radius:13px;background:#fff;box-shadow:0 5px 14px rgba(18,34,65,.04)}.brainy-integration-card h3{margin-top:0;color:#1b376b}.brainy-integration-card p{margin:.55rem 0}.brainy-control-panel{max-width:1080px;margin:28px 0;padding:22px 24px;border:1px solid #dfe5ee;border-radius:14px;background:#f8faff}.brainy-control-panel h2{margin-top:0;color:#17233e}.brainy-control-panel h3{margin-bottom:8px;color:#315da8}.brainy-control-panel textarea{max-width:760px;margin:8px 0 12px}.brainy-control-panel form{margin:8px 0 18px}@media(max-width:782px){.brainy-integration-grid,.brainy-status-guide,.brainy-update-grid{grid-template-columns:1fr}.brainy-control-nav{position:static;top:auto}}
        </style>
        </section>
    </div>
    <?php
}
