<?php

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\WhatsAppInboxManager;
use PHPUnit\Framework\TestCase;
use PDO;

final class WhatsAppInboxManagerTest extends TestCase
{
    protected function setUp(): void
    {
        Database::setPdo(null, true);
    }

    protected function tearDown(): void
    {
        Database::reset();
    }

    public function testExtractsTextAndMediaMessagesFromMetaWebhookShape(): void
    {
        $payload = [
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'contacts' => [[
                            'wa_id' => '919100000001',
                            'profile' => ['name' => '  Customer One  '],
                        ]],
                        'messages' => [
                            [
                                'id' => 'wamid.text-1',
                                'from' => '919100000001',
                                'timestamp' => '1735689600',
                                'type' => 'text',
                                'text' => ['body' => "  Hello\nteam  "],
                            ],
                            [
                                'id' => 'wamid.image-1',
                                'from' => '919100000001',
                                'timestamp' => '1735689601',
                                'type' => 'image',
                                'image' => ['id' => 'media-1', 'caption' => 'Fabric sample'],
                            ],
                        ],
                    ],
                ]],
            ]],
        ];

        $messages = WhatsAppInboxManager::extractInboundMessages($payload);

        $this->assertCount(2, $messages);
        $this->assertSame('wamid.text-1', $messages[0]['message_id']);
        $this->assertSame('919100000001', $messages[0]['sender_wa_id']);
        $this->assertSame('Customer One', $messages[0]['sender_name']);
        $this->assertSame("Hello\nteam", $messages[0]['message_text']);
        $this->assertSame('2025-01-01 00:00:00', $messages[0]['provider_timestamp']);
        $this->assertSame('Fabric sample', $messages[1]['message_text']);
    }

    public function testIgnoresMalformedAndDuplicateProviderMessages(): void
    {
        $payload = ['entry' => [[
            'changes' => [[
                'value' => ['messages' => [
                    ['id' => 'wamid.same', 'from' => '919100000001', 'type' => 'text', 'text' => ['body' => 'first']],
                    ['id' => 'wamid.same', 'from' => '919100000001', 'type' => 'text', 'text' => ['body' => 'duplicate']],
                    ['id' => ['bad'], 'from' => '919100000001', 'type' => 'text', 'text' => ['body' => 'bad id']],
                    ['id' => 'wamid.bad-phone', 'from' => 'no-phone', 'type' => 'text', 'text' => ['body' => 'bad phone']],
                ]],
            ]],
        ]]];

        $messages = WhatsAppInboxManager::extractInboundMessages($payload);

        $this->assertCount(1, $messages);
        $this->assertSame('first', $messages[0]['message_text']);
        $this->assertSame([], WhatsAppInboxManager::extractInboundMessages(['entry' => 'malformed']));
        $this->assertSame([], WhatsAppInboxManager::extractInboundMessages(['entry' => [['changes' => 'malformed']]]));
    }

    public function testPersistsEachProviderMessageOnlyOnce(): void
    {
        $pdo = dt_test_sqlite_pdo();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE TABLE whatsapp_inbound_messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            message_id TEXT NOT NULL UNIQUE,
            sender_wa_id TEXT NOT NULL,
            sender_name TEXT NULL,
            message_type TEXT NOT NULL,
            message_text TEXT NOT NULL,
            provider_timestamp TEXT NULL,
            received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )");
        Database::setPdo($pdo, false);
        $payload = ['entry' => [[
            'changes' => [[
                'value' => ['messages' => [
                    [
                        'id' => 'wamid.CaseKey',
                        'from' => '919100000001',
                        'type' => 'text',
                        'text' => ['body' => 'First case-sensitive message'],
                    ],
                    [
                        'id' => 'wamid.casekey',
                        'from' => '919100000001',
                        'type' => 'text',
                        'text' => ['body' => 'Second case-sensitive message'],
                    ],
                ]],
            ]],
        ]]];

        $this->assertSame(2, WhatsAppInboxManager::persistInboundPayload($payload));
        $this->assertSame(0, WhatsAppInboxManager::persistInboundPayload($payload));
        $this->assertSame(2, (int)$pdo->query('SELECT COUNT(*) FROM whatsapp_inbound_messages')->fetchColumn());
    }

    public function testPersistenceFailureCanBeReportedToWebhookForRetry(): void
    {
        $pdo = dt_test_sqlite_pdo();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        Database::setPdo($pdo, false);
        $payload = ['entry' => [[
            'changes' => [[
                'value' => ['messages' => [[
                    'id' => 'wamid.storage-error',
                    'from' => '919100000001',
                    'type' => 'text',
                    'text' => ['body' => 'Retry this message'],
                ]]],
            ]],
        ]]];

        $this->assertNull(WhatsAppInboxManager::persistInboundPayload($payload));
        $this->assertFalse($pdo->inTransaction());
    }

    public function testMessageProjectionParticipatesInWebhookTransaction(): void
    {
        $pdo = dt_test_sqlite_pdo();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE TABLE webhook_events (event_id TEXT PRIMARY KEY, payload TEXT NOT NULL)");
        $pdo->exec("CREATE TABLE whatsapp_inbound_messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            message_id TEXT NOT NULL UNIQUE,
            sender_wa_id TEXT NOT NULL,
            sender_name TEXT NULL,
            message_type TEXT NOT NULL,
            message_text TEXT NOT NULL,
            provider_timestamp TEXT NULL,
            received_at TEXT NOT NULL
        )");
        Database::setPdo($pdo, false);
        $payload = ['entry' => [[
            'changes' => [[
                'value' => ['messages' => [[
                    'id' => 'wamid.transaction-1',
                    'from' => '919100000001',
                    'type' => 'text',
                    'text' => ['body' => 'Keep ledger and inbox atomic'],
                ]]],
            ]],
        ]]];

        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO webhook_events (event_id, payload) VALUES (?, ?)')->execute(['event-ok', 'signed payload']);
        $this->assertSame(1, WhatsAppInboxManager::persistInboundPayload($payload));
        $this->assertTrue($pdo->inTransaction());
        $pdo->commit();
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM webhook_events')->fetchColumn());
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM whatsapp_inbound_messages')->fetchColumn());

        $pdo->exec("CREATE TRIGGER reject_whatsapp_inbox BEFORE INSERT ON whatsapp_inbound_messages
            BEGIN SELECT RAISE(ABORT, 'test projection failure'); END");
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO webhook_events (event_id, payload) VALUES (?, ?)')->execute(['event-fail', 'retry payload']);
        $this->assertNull(WhatsAppInboxManager::persistInboundPayload([
            'entry' => [[
                'changes' => [[
                    'value' => ['messages' => [[
                        'id' => 'wamid.transaction-2',
                        'from' => '919100000001',
                        'type' => 'text',
                        'text' => ['body' => 'This callback should retry'],
                    ]]],
                ]],
            ]],
        ]));
        $this->assertTrue($pdo->inTransaction());
        $pdo->rollBack();
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM webhook_events')->fetchColumn());
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM whatsapp_inbound_messages')->fetchColumn());
    }

    public function testAdminInboxUsesTextRenderingAndMakesNoCloudApiSendClaim(): void
    {
        $script = (string)file_get_contents(__DIR__ . '/../../admin/whatsapp/inbox.js');
        $page = (string)file_get_contents(__DIR__ . '/../../admin/whatsapp/inbox.php');

        $this->assertStringContainsString('textContent', $script);
        $this->assertStringNotContainsString('innerHTML', $script);
        $this->assertStringContainsString('Cloud API message sending is not configured here.', $page);
        $this->assertStringContainsString('view: \'messages\'', $script);
        $this->assertStringNotContainsString('/api/whatsapp/send', $script);
        $migration = (string)file_get_contents(__DIR__ . '/../../database/migrations/2026_12_19_000005_create_whatsapp_inbound_messages.sql');
        $this->assertStringContainsString('COLLATE ascii_bin', $migration);
    }
}
