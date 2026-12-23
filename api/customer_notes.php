<?php
/**
 * api/customer_notes.php — Internal staff notes attached to a customer.
 * DT Brand's & Jai Hanuman Tex
 *
 * The dossier's "Staff Notes" tab had no backend at all: the save button raised
 * a "Note Saved!" toast and the text was gone on reload. This endpoint gives it
 * real storage in the customer_notes table.
 *
 * Admin-only in full. These notes are internal commercial remarks about named
 * people, so the read side is privileged too.
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST', 'DELETE'], true)) {
    http_response_code(405);
    header('Allow: GET, POST, DELETE, OPTIONS');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET, POST, or DELETE for customer notes.']);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/AuditManager.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\Database;
use DTBrand\AuditManager;

$notePermissionIntent = match ($method) {
    'GET' => 'view customer notes',
    'DELETE' => 'delete customer notes',
    default => 'edit customer notes',
};
dt_api_require_admin($notePermissionIntent);
if ($method !== 'GET') {
    dt_api_require_csrf();
}

/** Distinguish "table not created yet" from a genuine query failure. */
function dt_notes_missing_table(\Exception $e): bool
{
    return strpos($e->getMessage(), '42S02') !== false
        || stripos($e->getMessage(), "doesn't exist") !== false
        || stripos($e->getMessage(), 'Base table or view not found') !== false;
}

function dt_notes_fail(int $code, string $message, array $extra = []): void
{
    http_response_code($code);
    echo json_encode(array_merge(['success' => false, 'message' => $message], $extra), JSON_PRETTY_PRINT);
    exit;
}

/** Write and verify non-content metadata for a customer note mutation. */
function dt_notes_record_audit(\PDO $pdo, AuditManager $audit, int $customerId, string $action, ?array $oldValues, ?array $newValues): bool
{
    $logId = $audit->log([
        'action' => $action,
        'entity_type' => 'customer',
        'entity_id' => (string)$customerId,
        'old_values' => $oldValues,
        'new_values' => $newValues,
        'details' => 'Internal customer note metadata changed. Note content was excluded from the audit record.',
    ]);
    if ($logId <= 0) return false;
    $check = $pdo->prepare("SELECT `id` FROM `audit_logs` WHERE `id` = ? AND `action` = ? AND `entity_type` = 'customer' AND `entity_id` = ? LIMIT 1");
    $check->execute([$logId, $action, (string)$customerId]);
    return $check->fetchColumn() !== false;
}

$readPositiveId = static function ($value): ?int {
    if (is_int($value) && $value > 0 && $value <= 2147483647) return $value;
    if (is_string($value) && preg_match('/^[1-9][0-9]{0,9}$/D', $value) && (int)$value <= 2147483647) return (int)$value;
    return null;
};

$requestData = $_POST;
if (in_array($method, ['POST', 'DELETE'], true)
    && str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
    $decodedBody = json_decode((string)file_get_contents('php://input'));
    if (!is_object($decodedBody)) dt_notes_fail(400, 'Request body must be a JSON object.', ['error' => 'invalid_json']);
    $requestData = array_merge($requestData, (array)$decodedBody);
}

$customerId = null;
$noteId = null;
$noteText = null;
$noteLength = 0;
$important = 0;
if ($method === 'GET') {
    $customerId = $readPositiveId($_GET['customer_id'] ?? null);
    if ($customerId === null) dt_notes_fail(400, 'A valid customer_id is required.', ['error' => 'invalid_customer_id']);
} elseif ($method === 'POST') {
    $customerId = $readPositiveId($requestData['customer_id'] ?? null);
    if ($customerId === null) dt_notes_fail(400, 'A valid customer_id is required.', ['error' => 'invalid_customer_id']);

    $rawNoteText = $requestData['note_text'] ?? null;
    if (!is_string($rawNoteText)) dt_notes_fail(400, 'Note text must be plain text.', ['error' => 'invalid_note_text']);
    $noteText = trim($rawNoteText);
    if ($noteText === '') dt_notes_fail(400, 'The note is empty, so there was nothing to save.');
    $noteLength = function_exists('mb_strlen') ? mb_strlen($noteText, 'UTF-8') : strlen($noteText);
    if ($noteLength > 5000) dt_notes_fail(400, 'That note is too long. Please keep it under 5,000 characters.');

    $rawImportant = $requestData['is_important'] ?? false;
    if (is_bool($rawImportant)) {
        $important = $rawImportant ? 1 : 0;
    } elseif (is_int($rawImportant) && ($rawImportant === 0 || $rawImportant === 1)) {
        $important = $rawImportant;
    } elseif (is_string($rawImportant)) {
        $important = match (strtolower(trim($rawImportant))) {
            '1', 'true' => 1,
            '0', 'false' => 0,
            default => null,
        };
    } else {
        $important = null;
    }
    if ($important === null) dt_notes_fail(400, 'Important flag must be true, false, 1, or 0.', ['error' => 'invalid_important_flag']);
} elseif ($method === 'DELETE') {
    $noteId = $readPositiveId($requestData['id'] ?? ($_GET['id'] ?? null));
    if ($noteId === null) dt_notes_fail(400, 'A valid note id is required.', ['error' => 'invalid_note_id']);
}

$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    dt_notes_fail(503, 'The database is unavailable, so notes cannot be read or saved.');
}

// ── READ ──
if ($method === 'GET') {
    try {
        $stmt = $pdo->prepare("
            SELECT `id`, `author_name`, `note_text`, `is_important`, `created_at`
            FROM `customer_notes`
            WHERE `customer_id` = ?
            ORDER BY `is_important` DESC, `created_at` DESC, `id` DESC
        ");
        $stmt->execute([$customerId]);
        echo json_encode([
            'success' => true,
            'notes'   => $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [],
        ], JSON_PRETTY_PRINT);
    } catch (\Throwable $e) {
        if (dt_notes_missing_table($e)) {
            dt_notes_fail(503, 'The customer_notes table has not been created yet. Run database/migrate.php to add it.', ['needs_migration' => true]);
        }
        dt_notes_fail(500, 'Could not read notes for this customer.');
    }
    exit;
}

// ── CREATE ──
if ($method === 'POST') {
    // Refuse to attach a note to a customer who does not exist, rather than
    // leaving an orphan row that no dossier will ever display.
    try {
        $chk = $pdo->prepare("SELECT `id` FROM `customers` WHERE `id` = ? LIMIT 1");
        $chk->execute([$customerId]);
        if ($chk->fetchColumn() === false) {
            dt_notes_fail(404, 'No customer matches that id.');
        }
    } catch (\Throwable $e) {
        dt_notes_fail(500, 'Could not verify the customer record.');
    }

    $audit = AuditManager::getInstance();
    if (!$audit->isAvailable()) dt_notes_fail(503, 'Audit storage is unavailable; the note was not saved.');

    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    $authorId   = isset($_SESSION['admin_user']['id']) ? (int)$_SESSION['admin_user']['id'] : null;
    $authorName = trim((string)($_SESSION['admin_user']['name'] ?? ''));
    if ($authorName === '') $authorName = 'Admin';

    $ownsTransaction = !$pdo->inTransaction();
    try {
        if ($ownsTransaction) $pdo->beginTransaction();
        $stmt = $pdo->prepare("
            INSERT INTO `customer_notes`
                (`customer_id`, `author_id`, `author_name`, `note_text`, `is_important`)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$customerId, $authorId, $authorName, $noteText, $important]);
        $noteId = (int)$pdo->lastInsertId();
        if ($noteId <= 0) throw new \RuntimeException('Note insert returned no ID.');
        $verify = $pdo->prepare("SELECT `id`, `author_name`, `note_text`, `is_important`, `created_at` FROM `customer_notes` WHERE `id` = ? AND `customer_id` = ? LIMIT 1");
        $verify->execute([$noteId, $customerId]);
        $savedNote = $verify->fetch(\PDO::FETCH_ASSOC) ?: null;
        if (!$savedNote) throw new \RuntimeException('Note insert could not be confirmed.');
        if (!dt_notes_record_audit($pdo, $audit, $customerId, 'customer_note_created', null, [
            'note_id' => $noteId,
            'is_important' => $important,
            'note_length' => $noteLength,
        ])) throw new \RuntimeException('Note audit could not be confirmed.');
        if ($ownsTransaction) $pdo->commit();

        http_response_code(201);
        echo json_encode([
            'success' => true,
            'message' => 'Note saved.',
            'note'    => [
                'id'          => (int)$savedNote['id'],
                'author_name' => (string)$savedNote['author_name'],
                'note_text'   => (string)$savedNote['note_text'],
                'is_important' => (int)$savedNote['is_important'],
                'created_at'  => (string)$savedNote['created_at'],
            ],
        ], JSON_PRETTY_PRINT);
    } catch (\Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        error_log('Customer note creation and audit failed: ' . $e->getMessage());
        if (dt_notes_missing_table($e)) {
            dt_notes_fail(503, 'The customer_notes table has not been created yet. Run database/migrate.php to add it, then save this note again.', ['needs_migration' => true]);
        }
        dt_notes_fail(503, 'The note could not be saved with its audit record. No change was committed.');
    }
    exit;
}

// ── DELETE ──
if ($method === 'DELETE') {
    $audit = AuditManager::getInstance();
    if (!$audit->isAvailable()) dt_notes_fail(503, 'Audit storage is unavailable; the note was not deleted.');

    $ownsTransaction = !$pdo->inTransaction();
    try {
        if ($ownsTransaction) $pdo->beginTransaction();
        $find = $pdo->prepare("SELECT `id`, `customer_id`, `is_important` FROM `customer_notes` WHERE `id` = ? LIMIT 1");
        $find->execute([$noteId]);
        $note = $find->fetch(\PDO::FETCH_ASSOC) ?: null;
        if (!$note) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            dt_notes_fail(404, 'That note no longer exists.');
        }
        $customerId = (int)$note['customer_id'];
        $stmt = $pdo->prepare("DELETE FROM `customer_notes` WHERE `id` = ? AND `customer_id` = ?");
        $stmt->execute([$noteId, $customerId]);
        if ($stmt->rowCount() !== 1) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            dt_notes_fail(404, 'That note no longer exists.');
        }
        if (!dt_notes_record_audit($pdo, $audit, $customerId, 'customer_note_deleted', [
            'note_id' => $noteId,
            'is_important' => (int)$note['is_important'],
        ], null)) throw new \RuntimeException('Note deletion audit could not be confirmed.');
        if ($ownsTransaction) $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Note deleted.'], JSON_PRETTY_PRINT);
    } catch (\Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        error_log('Customer note deletion and audit failed: ' . $e->getMessage());
        if (dt_notes_missing_table($e)) {
            dt_notes_fail(503, 'The customer_notes table has not been created yet.', ['needs_migration' => true]);
        }
        dt_notes_fail(503, 'The note could not be deleted with its audit record. No change was committed.');
    }
    exit;
}

dt_notes_fail(405, 'Method not allowed.');
