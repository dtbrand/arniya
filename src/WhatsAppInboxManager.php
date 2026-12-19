<?php
declare(strict_types=1);

namespace DTBrand;

use PDO;

/**
 * Normalizes Meta WhatsApp inbound messages into a small, queryable inbox.
 * The signed webhook_events row remains the source payload/audit record.
 */
final class WhatsAppInboxManager
{
    /** @return array<int, array<string, string|null>> */
    public static function extractInboundMessages(array $payload): array
    {
        $messages = [];
        $seen = [];
        $entries = $payload['entry'] ?? [];
        if (!is_array($entries)) return [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) continue;
            $changes = $entry['changes'] ?? [];
            if (!is_array($changes)) continue;
            foreach ($changes as $change) {
                if (!is_array($change)) continue;
                $value = $change['value'] ?? null;
                if (!is_array($value)) continue;

                $contactNames = [];
                $contacts = $value['contacts'] ?? [];
                if (is_array($contacts)) {
                    foreach ($contacts as $contact) {
                        if (!is_array($contact)) continue;
                        $contactPhone = self::phoneDigits($contact['wa_id'] ?? '');
                        $profile = $contact['profile'] ?? [];
                        $name = is_array($profile) ? self::cleanText($profile['name'] ?? '', 150) : '';
                        if ($contactPhone !== '' && $name !== '') $contactNames[$contactPhone] = $name;
                    }
                }

                $inboundMessages = $value['messages'] ?? [];
                if (!is_array($inboundMessages)) continue;
                foreach ($inboundMessages as $message) {
                    if (!is_array($message)) continue;
                    $rawMessageId = $message['id'] ?? null;
                    $messageId = is_string($rawMessageId) || is_int($rawMessageId) ? trim((string)$rawMessageId) : '';
                    $sender = self::phoneDigits($message['from'] ?? '');
                    if ($sender === '' || !preg_match('/^[A-Za-z0-9._:-]{1,191}$/D', $messageId) || isset($seen[$messageId])) continue;
                    $seen[$messageId] = true;

                    $rawType = $message['type'] ?? 'unknown';
                    $type = is_string($rawType) ? strtolower(trim($rawType)) : 'unknown';
                    if (!preg_match('/^[a-z_]{1,32}$/D', $type)) $type = 'unknown';
                    $messageText = self::messageText($message, $type);
                    $providerTimestamp = self::providerTimestamp($message['timestamp'] ?? null);

                    $messages[] = [
                        'message_id' => $messageId,
                        'sender_wa_id' => $sender,
                        'sender_name' => $contactNames[$sender] ?? null,
                        'message_type' => $type,
                        'message_text' => $messageText,
                        'provider_timestamp' => $providerTimestamp,
                    ];
                }
            }
        }
        return $messages;
    }

    /**
     * Persist each provider message once. Returns null on storage failure so a
     * webhook caller can roll back its signed raw-event write and request retry.
     */
    public static function persistInboundPayload(array $payload): ?int
    {
        $messages = self::extractInboundMessages($payload);
        if ($messages === []) return 0;

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) return null;
        $ownsTransaction = false;
        try {
            if (!$db->inTransaction()) {
                $db->beginTransaction();
                $ownsTransaction = true;
            }
            $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
            $insertPrefix = 'INSERT INTO whatsapp_inbound_messages
                (message_id, sender_wa_id, sender_name, message_type, message_text, provider_timestamp, received_at)
                VALUES (?, ?, ?, ?, ?, ?, ?)';
            $insertSql = $driver === 'sqlite'
                ? $insertPrefix . ' ON CONFLICT(message_id) DO NOTHING'
                : $insertPrefix . ' ON DUPLICATE KEY UPDATE id = id';
            $stmt = $db->prepare($insertSql);
            $nameStmt = $db->prepare("UPDATE whatsapp_inbound_messages SET sender_name = ?
                WHERE sender_wa_id = ? AND (sender_name IS NULL OR sender_name = '')");

            $inserted = 0;
            foreach ($messages as $message) {
                $stmt->execute([
                    $message['message_id'],
                    $message['sender_wa_id'],
                    $message['sender_name'],
                    $message['message_type'],
                    $message['message_text'],
                    $message['provider_timestamp'],
                    gmdate('Y-m-d H:i:s'),
                ]);
                $inserted += $stmt->rowCount() > 0 ? 1 : 0;
                if ($message['sender_name'] !== null) {
                    $nameStmt->execute([$message['sender_name'], $message['sender_wa_id']]);
                }
            }

            if ($ownsTransaction && $db->inTransaction()) $db->commit();
            return $inserted;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $db->inTransaction()) {
                try { $db->rollBack(); } catch (\Throwable $rollbackError) {}
            }
            error_log('WhatsApp inbox message persistence failed: ' . $e->getMessage());
            return null;
        }
    }

    private static function phoneDigits(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) return '';
        $digits = preg_replace('/\D+/', '', (string)$value) ?? '';
        return strlen($digits) >= 8 && strlen($digits) <= 16 ? $digits : '';
    }

    private static function cleanText(mixed $value, int $limit): string
    {
        if (!is_string($value)) return '';
        $value = trim($value);
        if (preg_match('//u', $value) !== 1) {
            if (function_exists('mb_convert_encoding')) {
                $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
            } elseif (function_exists('iconv')) {
                $converted = iconv('UTF-8', 'UTF-8//IGNORE', $value);
                if (is_string($converted)) $value = $converted;
            }
        }
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        if (is_string($clean)) $value = $clean;
        if (function_exists('mb_substr')) return mb_substr($value, 0, $limit, 'UTF-8');
        return substr($value, 0, $limit);
    }

    private static function messageText(array $message, string $type): string
    {
        $content = $message[$type] ?? [];
        if (!is_array($content)) $content = [];
        $text = '';
        if ($type === 'text') {
            $text = (string)($content['body'] ?? '');
        } elseif ($type === 'interactive') {
            $interactive = $content['button_reply'] ?? ($content['list_reply'] ?? []);
            $text = is_array($interactive) ? (string)($interactive['title'] ?? '') : '';
        } elseif ($type === 'button') {
            $text = (string)($content['text'] ?? '');
        } elseif (isset($content['caption']) && is_string($content['caption'])) {
            $text = $content['caption'];
        }

        $text = self::cleanText($text, 4096);
        if ($text !== '') return $text;
        $labels = [
            'image' => 'Image message; view it in WhatsApp.',
            'audio' => 'Audio message; listen in WhatsApp.',
            'video' => 'Video message; view it in WhatsApp.',
            'document' => 'Document message; view it in WhatsApp.',
            'sticker' => 'Sticker message; view it in WhatsApp.',
            'location' => 'Location shared in WhatsApp.',
            'contacts' => 'Contact shared in WhatsApp.',
            'reaction' => 'Reaction received.',
            'order' => 'Order message received.',
        ];
        return $labels[$type] ?? (ucfirst(str_replace('_', ' ', $type)) . ' message.');
    }

    private static function providerTimestamp(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^[0-9]{9,12}$/D', $value)) return null;
        $timestamp = (int)$value;
        if ($timestamp < 946684800 || $timestamp > 4102444800) return null;
        return gmdate('Y-m-d H:i:s', $timestamp);
    }
}
