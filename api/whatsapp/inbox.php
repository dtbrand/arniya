<?php
/**
 * Read-only administrator API for inbound WhatsApp Cloud API conversations.
 */

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../cors.php';
require_once __DIR__ . '/../_guard.php';

use DTBrand\Database;

cors_json();
dt_api_require_admin('view customer contacts in the WhatsApp inbox', 'customers');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed']);
    exit;
}

$view = $_GET['view'] ?? 'conversations';
$rawLimit = $_GET['limit'] ?? '100';
if (!is_string($view) || !in_array($view, ['conversations', 'messages'], true)
    || (!is_string($rawLimit) && !is_int($rawLimit))
    || !preg_match('/^[0-9]{1,4}$/D', (string)$rawLimit)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_request']);
    exit;
}
$limit = max(1, min(200, (int)$rawLimit));

$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'inbox_unavailable', 'message' => 'WhatsApp inbox storage is unavailable.']);
    exit;
}

try {
    if ($view === 'conversations') {
        $rawOffset = $_GET['offset'] ?? '0';
        if ((!is_string($rawOffset) && !is_int($rawOffset)) || !preg_match('/^[0-9]{1,6}$/D', (string)$rawOffset)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_offset']);
            exit;
        }
        $offset = min(100000, (int)$rawOffset);
        $rawBeforeAt = $_GET['before_at'] ?? '';
        $rawBeforeId = $_GET['before_id'] ?? '';
        $hasCursor = $rawBeforeAt !== '' || $rawBeforeId !== '';
        $beforeId = false;
        if ($hasCursor) {
            $cursorDate = is_string($rawBeforeAt) ? \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $rawBeforeAt) : false;
            $dateErrors = \DateTimeImmutable::getLastErrors();
            $validDate = $cursorDate instanceof \DateTimeImmutable
                && ($dateErrors === false || ((int)$dateErrors['warning_count'] === 0 && (int)$dateErrors['error_count'] === 0));
            $beforeId = (is_string($rawBeforeId) || is_int($rawBeforeId)) && preg_match('/^[1-9][0-9]{0,18}$/D', (string)$rawBeforeId)
                ? filter_var((string)$rawBeforeId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            if (!$validDate || $beforeId === false) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_conversation_cursor']);
                exit;
            }
        }
        $total = (int)$pdo->query('SELECT COUNT(DISTINCT sender_wa_id) FROM whatsapp_inbound_messages')->fetchColumn();
        $cursorWhere = $hasCursor ? 'WHERE (counts.latest_at < ? OR (counts.latest_at = ? AND latest.id < ?))' : '';
        $fetchLimit = $hasCursor ? $limit + 1 : $limit;
        $sqlOffset = $hasCursor ? 0 : $offset;
        $stmt = $pdo->prepare("SELECT latest.id, latest.sender_wa_id, latest.sender_name,
                    latest.message_type, latest.message_text, latest.provider_timestamp, latest.received_at,
                    counts.message_count
                FROM whatsapp_inbound_messages AS latest
                INNER JOIN (
                    SELECT sender_wa_id, MAX(COALESCE(provider_timestamp, received_at)) AS latest_at, COUNT(*) AS message_count
                    FROM whatsapp_inbound_messages GROUP BY sender_wa_id
                ) AS counts ON counts.sender_wa_id = latest.sender_wa_id
                    AND COALESCE(latest.provider_timestamp, latest.received_at) = counts.latest_at
                    AND latest.id = (
                        SELECT MAX(tie_break.id) FROM whatsapp_inbound_messages AS tie_break
                        WHERE tie_break.sender_wa_id = latest.sender_wa_id
                          AND COALESCE(tie_break.provider_timestamp, tie_break.received_at) = counts.latest_at
                    )
                {$cursorWhere}
                ORDER BY counts.latest_at DESC, latest.id DESC LIMIT {$fetchLimit} OFFSET {$sqlOffset}");
        if ($hasCursor) $stmt->execute([$rawBeforeAt, $rawBeforeAt, $beforeId]);
        else $stmt->execute();
        $conversations = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $hasMore = $hasCursor
            ? count($conversations) > $limit
            : $offset + count($conversations) < $total;
        if ($hasCursor && $hasMore) $conversations = array_slice($conversations, 0, $limit);
        $lastConversation = $conversations === [] ? null : $conversations[count($conversations) - 1];
        echo json_encode([
            'success' => true,
            'view' => 'conversations',
            'total' => $total,
            'offset' => $offset,
            'limit' => $limit,
            'has_more' => $hasMore,
            'cursor' => $lastConversation === null ? null : [
                'before_at' => (string)($lastConversation['provider_timestamp'] ?? $lastConversation['received_at']),
                'before_id' => (string)$lastConversation['id'],
            ],
            'conversations' => $conversations,
        ]);
        exit;
    }

    $sender = $_GET['sender'] ?? '';
    if (!is_string($sender) || !preg_match('/^[0-9]{8,16}$/D', $sender)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_sender']);
        exit;
    }
    $rawBeforeId = $_GET['before_id'] ?? '';
    if ($rawBeforeId !== '' && ((!is_string($rawBeforeId) && !is_int($rawBeforeId)) || !preg_match('/^[1-9][0-9]{0,18}$/D', (string)$rawBeforeId))) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_before_id']);
        exit;
    }

    if ($rawBeforeId === '') {
        $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM whatsapp_inbound_messages WHERE sender_wa_id = ?');
        $totalStmt->execute([$sender]);
        $total = (int)$totalStmt->fetchColumn();
        $stmt = $pdo->prepare("SELECT id, message_id, sender_wa_id, sender_name, message_type, message_text, provider_timestamp, received_at
            FROM whatsapp_inbound_messages WHERE sender_wa_id = ?
            ORDER BY COALESCE(provider_timestamp, received_at) DESC, id DESC LIMIT {$limit}");
        $stmt->execute([$sender]);
    } else {
        $beforeId = (int)$rawBeforeId;
        $cursorStmt = $pdo->prepare('SELECT COALESCE(provider_timestamp, received_at) FROM whatsapp_inbound_messages WHERE sender_wa_id = ? AND id = ? LIMIT 1');
        $cursorStmt->execute([$sender, $beforeId]);
        $cursorTimestamp = $cursorStmt->fetchColumn();
        if (!is_string($cursorTimestamp)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_before_id']);
            exit;
        }
        $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM whatsapp_inbound_messages
            WHERE sender_wa_id = ? AND (COALESCE(provider_timestamp, received_at) < ?
                OR (COALESCE(provider_timestamp, received_at) = ? AND id < ?))');
        $totalStmt->execute([$sender, $cursorTimestamp, $cursorTimestamp, $beforeId]);
        $total = (int)$totalStmt->fetchColumn();
        $stmt = $pdo->prepare("SELECT id, message_id, sender_wa_id, sender_name, message_type, message_text, provider_timestamp, received_at
            FROM whatsapp_inbound_messages
            WHERE sender_wa_id = ? AND (COALESCE(provider_timestamp, received_at) < ?
                OR (COALESCE(provider_timestamp, received_at) = ? AND id < ?))
            ORDER BY COALESCE(provider_timestamp, received_at) DESC, id DESC LIMIT {$limit}");
        $stmt->execute([$sender, $cursorTimestamp, $cursorTimestamp, $beforeId]);
    }
    $messages = array_reverse($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: []);
    echo json_encode([
        'success' => true,
        'view' => 'messages',
        'sender' => $sender,
        'total' => $total,
        'limit' => $limit,
        'has_more' => $total > count($messages),
        'messages' => $messages,
    ]);
} catch (\Throwable $e) {
    error_log('WhatsApp inbox query failed: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'inbox_unavailable', 'message' => 'WhatsApp inbox data could not be loaded.']);
}
