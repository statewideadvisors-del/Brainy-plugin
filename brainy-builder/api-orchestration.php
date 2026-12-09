<?php
defined('ABSPATH') || exit;

/**
 * Shared, site-scoped API safety primitives. Provider adapters should call
 * these helpers instead of exposing secrets or trusting browser state.
 */
function brainy_builder_api_connection(string $project_id, string $provider_id, string $environment = 'sandbox', array $capabilities = []): array {
    return [
        'projectId' => sanitize_key($project_id),
        'connectionId' => sanitize_key($project_id) . ':' . sanitize_key($provider_id),
        'providerId' => sanitize_key($provider_id),
        'environment' => in_array($environment, ['sandbox', 'production'], true) ? $environment : 'sandbox',
        'status' => 'selected',
        'capabilities' => array_values(array_unique(array_map('sanitize_key', $capabilities))),
        'updatedAt' => gmdate('c'),
    ];
}

function brainy_builder_api_idempotency_key(string $project_id, string $workflow_id, string $operation_id): string {
    return hash('sha256', sanitize_key($project_id) . '|' . sanitize_key($workflow_id) . '|' . sanitize_key($operation_id));
}

function brainy_builder_api_normalize_response(array $response): array {
    $blocked = static function ($value) use (&$blocked) {
        if (!is_array($value)) return $value;
        $clean = [];
        foreach ($value as $key => $item) {
            if (preg_match('/secret|token|password|api[-_]?key|private[-_]?key|authorization/i', (string) $key)) continue;
            $clean[sanitize_key((string) $key)] = is_array($item) ? $blocked($item) : $item;
        }
        return $clean;
    };
    return $blocked($response);
}

function brainy_builder_api_verify_webhook(string $project_id, string $expected_project_id, bool $signature_valid, int $age_seconds, array $seen_event_ids, string $event_id): array {
    if ($project_id !== $expected_project_id) return ['status' => 'held', 'reason' => 'project-mismatch'];
    if (!$signature_valid) return ['status' => 'held', 'reason' => 'invalid-signature'];
    if ($age_seconds > 300) return ['status' => 'held', 'reason' => 'stale-event'];
    if (in_array($event_id, $seen_event_ids, true)) return ['status' => 'passed', 'duplicate' => true, 'reason' => 'duplicate-event'];
    return ['status' => 'passed', 'duplicate' => false, 'eventId' => sanitize_text_field($event_id)];
}
