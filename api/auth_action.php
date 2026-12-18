<?php
/**
 * Resolve the action selector shared by the legacy and REST auth endpoints.
 * Conflicting selectors are rejected so URL and body intent cannot diverge.
 */

if (!function_exists('dt_auth_resolve_action')) {
    /**
     * @return array{action:string,error:?string}
     */
    function dt_auth_resolve_action(array $query, array $form, array $json, string $default = 'session'): array
    {
        $selectors = [];
        foreach ([$query, $form, $json] as $source) {
            if (array_key_exists('action', $source)) {
                if (!is_string($source['action']) || strlen($source['action']) > 64) {
                    return ['action' => '', 'error' => 'invalid_action'];
                }
                $value = trim($source['action']);
                if ($value === '') {
                    return ['action' => '', 'error' => 'invalid_action'];
                }
                $selectors[] = $value;
            }
        }

        if ($selectors === []) {
            return ['action' => $default, 'error' => null];
        }

        if (count(array_unique($selectors)) !== 1) {
            return ['action' => '', 'error' => 'conflicting_action'];
        }

        return ['action' => $selectors[0], 'error' => null];
    }
}
