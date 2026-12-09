<?php
defined('ABSPATH') || exit;

function brainy_builder_contract_registry(array $contracts, string $revision): array {
    $ids = [];
    $issues = [];
    foreach ($contracts as $contract) {
        $id = sanitize_key((string) ($contract['id'] ?? ''));
        if ($id === '' || isset($ids[$id])) $issues[] = ['type' => 'duplicate-or-missing-contract', 'id' => $id];
        $ids[$id] = true;
    }
    foreach ($contracts as $contract) {
        $id = sanitize_key((string) ($contract['id'] ?? ''));
        foreach ((array) ($contract['dependencies'] ?? []) as $dependency) if (!isset($ids[sanitize_key((string) $dependency)])) $issues[] = ['type' => 'missing-dependency', 'id' => $id, 'dependency' => sanitize_key((string) $dependency)];
        if (($contract['status'] ?? 'active') === 'active' && empty($contract['requiredTests'])) $issues[] = ['type' => 'missing-tests', 'id' => $id];
        if (($contract['securityClass'] ?? 'internal') === 'credential' && sanitize_key((string) ($contract['owner'] ?? '')) === 'frontend') $issues[] = ['type' => 'credential-owned-by-frontend', 'id' => $id];
    }
    return ['schema' => 1, 'revision' => sanitize_text_field($revision), 'status' => $issues ? 'blocked' : 'passed', 'issues' => $issues, 'contractCount' => count($contracts), 'checkedAt' => gmdate('c')];
}
