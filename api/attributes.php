<?php
/**
 * Product attribute taxonomy API.
 * Reads are public for storefront filters; every mutation is admin/CSRF guarded.
 */

declare(strict_types=1);

require_once __DIR__ . '/cors.php';
cors_json();
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\Database;

function attributes_respond(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function attributes_type_value(string $value): ?string
{
    $type = strtolower(trim($value));
    $aliases = [
        'text badge / pill' => 'text',
        'text pill / button' => 'text',
        'dropdown menu' => 'select',
        'size specification' => 'size',
        'color swatch / hex' => 'swatch',
        'text' => 'text',
        'select' => 'select',
        'color' => 'color',
        'size' => 'size',
        'swatch' => 'swatch',
    ];
    return $aliases[$type] ?? null;
}

function attributes_normalize_terms(array $terms): ?array
{
    if (count($terms) > 500) return null;
    $normalized = [];
    foreach ($terms as $term) {
        if (is_string($term)) {
            $name = trim($term);
            $hex = null;
        } elseif (is_array($term)) {
            $name = isset($term['name']) && is_string($term['name']) ? trim($term['name']) : '';
            $rawHex = $term['hex'] ?? null;
            $hex = is_string($rawHex) ? trim($rawHex) : '';
            $hex = $hex === '' ? null : $hex;
        } else {
            return null;
        }
        if ($name === '' || strlen($name) > 150) return null;
        if ($hex !== null && !preg_match('/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/D', $hex)) return null;
        $normalized[] = ['name' => $name, 'hex' => $hex];
    }
    return $normalized;
}

$rawInput = file_get_contents('php://input');
$jsonBody = json_decode(is_string($rawInput) ? $rawInput : '', true);
$data = is_array($jsonBody) ? array_merge($_POST, $jsonBody) : $_POST;
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$rawAction = $data['action'] ?? ($_GET['action'] ?? 'list');
if (!is_string($rawAction) || strlen($rawAction) > 30) {
    attributes_respond(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be bounded plain text.'], 400);
}
$action = trim($rawAction);
$allowedActions = $method === 'GET' ? ['list'] : ($method === 'POST' ? ['create', 'update', 'delete', 'add_term', 'remove_term'] : []);
if (!in_array($action, $allowedActions, true)) {
    attributes_respond(['success' => false, 'error' => $allowedActions === [] ? 'method_not_allowed' : 'invalid_action', 'message' => 'Attribute action is not supported for this method.'], $allowedActions === [] ? 405 : 400);
}

if (array_key_exists('id', $data)) {
    $idValue = $data['id'];
    if (!(is_int($idValue) && $idValue > 0 && $idValue <= 9999999999)
        && !(is_string($idValue) && preg_match('/^[1-9][0-9]{0,9}$/D', $idValue))) {
        attributes_respond(['success' => false, 'error' => 'invalid_id', 'message' => 'Attribute ID must be a positive integer.'], 400);
    }
}
$attributeTextLimits = ['name' => 150, 'slug' => 150, 'type' => 100, 'term_name' => 150, 'hex' => 16];
foreach ($attributeTextLimits as $field => $maxLength) {
    if (array_key_exists($field, $data) && (!is_string($data[$field]) || strlen($data[$field]) > $maxLength)) {
        attributes_respond(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Attribute field must be bounded plain text.'], 400);
    }
}

$values = null;
if (array_key_exists('values', $data)) {
    if (!is_string($data['values']) || strlen($data['values']) > 20000) {
        attributes_respond(['success' => false, 'error' => 'invalid_field', 'field' => 'values', 'message' => 'Attribute values must be a bounded JSON list.'], 400);
    }
    $decodedValues = json_decode($data['values'], true);
    $values = is_array($decodedValues) && array_is_list($decodedValues) ? attributes_normalize_terms($decodedValues) : null;
    if ($values === null) {
        attributes_respond(['success' => false, 'error' => 'invalid_field', 'field' => 'values', 'message' => 'Attribute values must contain valid named terms.'], 400);
    }
}

if ($method !== 'GET') {
    $attributePermissionIntent = match ($action) {
        'create' => 'create product attributes',
        'delete', 'remove_term' => 'delete product attributes',
        'update', 'add_term' => 'edit product attributes',
        default => 'view product attributes',
    };
    dt_api_require_admin($attributePermissionIntent);
    dt_api_require_csrf();
} elseif (dt_api_is_admin()) {
    // Admin reads include inactive taxonomy rows for catalog maintenance, so
    // use the same products.view grant as product catalog reads.
    dt_api_require_admin('view product attributes', 'products');
}

$db = Database::getConnection();
if ($db === null || Database::isMockMode()) {
    attributes_respond(['success' => false, 'error' => 'database_unavailable', 'message' => 'The database is unreachable, so attributes were not changed.'], 503);
}

if ($action === 'create') {
    $name = trim((string)($data['name'] ?? ''));
    if ($name === '') attributes_respond(['success' => false, 'message' => 'Attribute name is required.'], 400);
    $rawSlug = trim((string)($data['slug'] ?? ''));
    $rawSlug = $rawSlug !== '' ? $rawSlug : $name;
    $slug = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9_-]+/', '-', $rawSlug), '-_'));
    if ($slug === '' || strlen($slug) > 150) attributes_respond(['success' => false, 'error' => 'invalid_slug', 'message' => 'Enter a valid attribute slug.'], 400);
    $typeInput = (string)($data['type'] ?? 'text');
    $type = attributes_type_value($typeInput);
    if ($type === null) attributes_respond(['success' => false, 'error' => 'invalid_type', 'message' => 'Choose a supported attribute display type.'], 400);
    $encodedValues = json_encode($values ?? [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (strlen($encodedValues) > 20000) attributes_respond(['success' => false, 'error' => 'values_too_large', 'message' => 'Attribute terms exceed the storage limit.'], 413);
    try {
        $stmt = $db->prepare('INSERT INTO product_attributes (name, slug, type, values_json) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $slug, $type, $encodedValues]);
        attributes_respond(['success' => true, 'message' => 'Attribute created successfully.', 'id' => (int)$db->lastInsertId()]);
    } catch (\PDOException $e) {
        $driverError = (int)($e->errorInfo[1] ?? 0);
        if ((string)$e->getCode() === '23000' || in_array($driverError, [19, 1062], true)) {
            attributes_respond(['success' => false, 'error' => 'duplicate_attribute_slug', 'message' => 'An attribute with this slug already exists. Choose another slug.'], 409);
        }
        error_log('[ATTRIBUTES] Create failed: ' . $e->getMessage());
        attributes_respond(['success' => false, 'message' => 'Attribute request could not be completed. Please try again shortly.'], 500);
    } catch (\Throwable $e) {
        error_log('[ATTRIBUTES] Create failed: ' . $e->getMessage());
        attributes_respond(['success' => false, 'message' => 'Attribute request could not be completed. Please try again shortly.'], 500);
    }
}

if ($action === 'update') {
    $id = (int)($data['id'] ?? 0);
    if ($id <= 0) attributes_respond(['success' => false, 'message' => 'Attribute ID is required.'], 400);
    $namePresent = array_key_exists('name', $data);
    $slugPresent = array_key_exists('slug', $data);
    $typePresent = array_key_exists('type', $data);
    if (!$namePresent && !$slugPresent && !$typePresent && $values === null) {
        attributes_respond(['success' => false, 'error' => 'empty_update', 'message' => 'Provide at least one attribute field to update.'], 400);
    }
    $fields = [];
    $params = [];
    if ($namePresent) {
        $name = trim((string)$data['name']);
        if ($name === '') attributes_respond(['success' => false, 'message' => 'Attribute name cannot be empty.'], 400);
        $fields[] = 'name = ?'; $params[] = $name;
    }
    if ($slugPresent) {
        $slug = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim((string)$data['slug'])), '-_'));
        if ($slug === '' || strlen($slug) > 150) attributes_respond(['success' => false, 'error' => 'invalid_slug', 'message' => 'Enter a valid attribute slug.'], 400);
        $fields[] = 'slug = ?'; $params[] = $slug;
    }
    if ($typePresent) {
        $type = attributes_type_value((string)$data['type']);
        if ($type === null) attributes_respond(['success' => false, 'error' => 'invalid_type', 'message' => 'Choose a supported attribute display type.'], 400);
        $fields[] = 'type = ?'; $params[] = $type;
    }
    if ($values !== null) {
        $encodedValues = json_encode($values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($encodedValues) > 20000) attributes_respond(['success' => false, 'error' => 'values_too_large', 'message' => 'Attribute terms exceed the storage limit.'], 413);
        $fields[] = 'values_json = ?'; $params[] = $encodedValues;
    }
    try {
        $exists = $db->prepare('SELECT id FROM product_attributes WHERE id = ? LIMIT 1');
        $exists->execute([$id]);
        if (!$exists->fetchColumn()) attributes_respond(['success' => false, 'error' => 'attribute_not_found', 'message' => 'Attribute was not found.'], 404);
        $params[] = $id;
        $stmt = $db->prepare('UPDATE product_attributes SET ' . implode(', ', $fields) . ' WHERE id = ?');
        $stmt->execute($params);
        attributes_respond(['success' => true, 'message' => 'Attribute updated successfully.', 'id' => $id]);
    } catch (\PDOException $e) {
        $driverError = (int)($e->errorInfo[1] ?? 0);
        if ((string)$e->getCode() === '23000' || in_array($driverError, [19, 1062], true)) {
            attributes_respond(['success' => false, 'error' => 'duplicate_attribute_slug', 'message' => 'An attribute with this slug already exists. Choose another slug.'], 409);
        }
        error_log('[ATTRIBUTES] Update failed: ' . $e->getMessage());
        attributes_respond(['success' => false, 'message' => 'Attribute request could not be completed. Please try again shortly.'], 500);
    } catch (\Throwable $e) {
        error_log('[ATTRIBUTES] Update failed: ' . $e->getMessage());
        attributes_respond(['success' => false, 'message' => 'Attribute request could not be completed. Please try again shortly.'], 500);
    }
}

if ($action === 'delete') {
    $id = (int)($data['id'] ?? 0);
    if ($id <= 0) attributes_respond(['success' => false, 'message' => 'Attribute ID is required.'], 400);
    try {
        $stmt = $db->prepare('DELETE FROM product_attributes WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) attributes_respond(['success' => false, 'error' => 'attribute_not_found', 'message' => 'Attribute was not found.'], 404);
        attributes_respond(['success' => true, 'message' => 'Attribute deleted successfully.', 'id' => $id]);
    } catch (\Throwable $e) {
        error_log('[ATTRIBUTES] Delete failed: ' . $e->getMessage());
        attributes_respond(['success' => false, 'message' => 'Attribute request could not be completed. Please try again shortly.'], 500);
    }
}

if ($action === 'add_term' || $action === 'remove_term') {
    $id = (int)($data['id'] ?? 0);
    if ($id <= 0) attributes_respond(['success' => false, 'message' => 'Attribute ID is required.'], 400);
    $termName = trim((string)($data['term_name'] ?? ''));
    if ($termName === '') attributes_respond(['success' => false, 'message' => 'Term name is required.'], 400);
    $hex = trim((string)($data['hex'] ?? ''));
    if ($hex !== '' && !preg_match('/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/D', $hex)) {
        attributes_respond(['success' => false, 'error' => 'invalid_hex', 'message' => 'Enter a valid three or six digit hex color.'], 400);
    }
    $driver = (string)$db->getAttribute(\PDO::ATTR_DRIVER_NAME);
    try {
        $db->beginTransaction();
        $selectSql = 'SELECT values_json FROM product_attributes WHERE id = ? LIMIT 1' . ($driver === 'mysql' ? ' FOR UPDATE' : '');
        $select = $db->prepare($selectSql);
        $select->execute([$id]);
        $row = $select->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            $db->rollBack();
            attributes_respond(['success' => false, 'error' => 'attribute_not_found', 'message' => 'Attribute was not found.'], 404);
        }
        $stored = json_decode((string)($row['values_json'] ?? '[]'), true);
        if (!is_array($stored) || !array_is_list($stored)) $stored = [];
        $terms = attributes_normalize_terms($stored);
        if ($terms === null) {
            $db->rollBack();
            attributes_respond(['success' => false, 'error' => 'invalid_stored_terms', 'message' => 'Saved terms contain invalid data; correct the taxonomy before editing it.'], 409);
        }
        $match = static fn(array $term): bool => strcasecmp($term['name'], $termName) === 0
            && ($hex === '' || strcasecmp((string)($term['hex'] ?? ''), $hex) === 0);
        if ($action === 'add_term') {
            foreach ($terms as $term) {
                if ($match($term)) {
                    $db->rollBack();
                    attributes_respond(['success' => false, 'error' => 'duplicate_attribute_term', 'message' => 'This term already exists for the attribute.'], 409);
                }
            }
            if (count($terms) >= 500) {
                $db->rollBack();
                attributes_respond(['success' => false, 'error' => 'term_limit_reached', 'message' => 'An attribute can contain up to 500 terms.'], 409);
            }
            $terms[] = ['name' => $termName, 'hex' => $hex !== '' ? $hex : null];
            $message = 'Term added successfully.';
        } else {
            $before = count($terms);
            $terms = array_values(array_filter($terms, static fn(array $term): bool => !$match($term)));
            if (count($terms) === $before) {
                $db->rollBack();
                attributes_respond(['success' => false, 'error' => 'term_not_found', 'message' => 'No matching term was found.'], 404);
            }
            $message = 'Term removed successfully.';
        }
        $encodedTerms = json_encode($terms, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($encodedTerms) > 20000) {
            $db->rollBack();
            attributes_respond(['success' => false, 'error' => 'values_too_large', 'message' => 'Attribute terms exceed the storage limit.'], 413);
        }
        $update = $db->prepare('UPDATE product_attributes SET values_json = ? WHERE id = ?');
        $update->execute([$encodedTerms, $id]);
        $db->commit();
        attributes_respond(['success' => true, 'id' => $id, 'terms' => $terms, 'message' => $message]);
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('[ATTRIBUTES] Term update failed: ' . $e->getMessage());
        attributes_respond(['success' => false, 'message' => 'Attribute request could not be completed. Please try again shortly.'], 500);
    }
}

try {
    $attributeVisibility = dt_api_is_admin() ? '' : " WHERE status = 'active'";
    $stmt = $db->query('SELECT id, name, slug, type, values_json, status, created_at, updated_at FROM product_attributes' . $attributeVisibility . ' ORDER BY id ASC');
    $list = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    attributes_respond(['success' => true, 'count' => count($list), 'data' => $list]);
} catch (\Throwable $e) {
    error_log('[ATTRIBUTES] List failed: ' . $e->getMessage());
    attributes_respond(['success' => false, 'error' => 'attribute_list_unavailable', 'message' => 'Attribute data could not be loaded.'], 500);
}
