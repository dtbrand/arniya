<?php

declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../api/_b2b_helpers.php';

final class WalletRequestPaginationTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, business_name TEXT, phone TEXT)');
        $this->pdo->exec('CREATE TABLE wallet_transactions (id INTEGER PRIMARY KEY, customer_id INTEGER, transaction_type TEXT, amount NUMERIC, reference_note TEXT, status TEXT, created_at TEXT)');

        $customer = $this->pdo->prepare('INSERT INTO customers (id, name, business_name, phone) VALUES (?, ?, ?, ?)');
        $request = $this->pdo->prepare('INSERT INTO wallet_transactions (id, customer_id, transaction_type, amount, reference_note, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        for ($id = 1; $id <= 56; $id++) {
            $customer->execute([$id, 'Customer ' . $id, 'Business ' . $id, '900000' . str_pad((string)$id, 4, '0', STR_PAD_LEFT)]);
            $request->execute([$id, $id, $id % 2 === 0 ? 'payout' : 'credit', 100 + $id, 'Pending review', 'pending', '2026-12-19 10:00:00']);
        }
        $request->execute([57, 1, 'debit', 10, 'Not an approval request', 'pending', '2026-12-19 10:00:00']);
        $request->execute([58, 2, 'credit', 10, 'Already settled', 'completed', '2026-12-19 10:00:00']);
        $request->execute([59, 999, 'credit', 10, 'Orphaned customer', 'pending', '2026-12-19 10:00:00']);
    }

    public function testFirstAndLastPagesCoverEveryMatchingRequestInStableIdOrder(): void
    {
        $first = dt_b2b_list_pending_wallet_requests($this->pdo, 1);
        $last = dt_b2b_list_pending_wallet_requests($this->pdo, 2);

        $this->assertSame(['page' => 1, 'page_size' => 50, 'total' => 56, 'total_pages' => 2], $first['pagination']);
        $this->assertCount(50, $first['requests']);
        $this->assertSame(1, (int)$first['requests'][0]['id']);
        $this->assertSame(50, (int)$first['requests'][49]['id']);
        $this->assertSame(['page' => 2, 'page_size' => 50, 'total' => 56, 'total_pages' => 2], $last['pagination']);
        $this->assertCount(6, $last['requests']);
        $this->assertSame(56, (int)$last['requests'][5]['id']);
    }

    public function testOutOfRangePagesClampToTheLastExistingPage(): void
    {
        $result = dt_b2b_list_pending_wallet_requests($this->pdo, 10);

        $this->assertSame(2, $result['pagination']['page']);
        $this->assertCount(6, $result['requests']);
    }

    public function testInvalidRequestedPagesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        dt_b2b_list_pending_wallet_requests($this->pdo, 0);
    }

    public function testEmptyQueueHasOnePageAndAConfirmedZeroCount(): void
    {
        $this->pdo->exec('DELETE FROM wallet_transactions');

        $result = dt_b2b_list_pending_wallet_requests($this->pdo, 1);

        $this->assertSame([], $result['requests']);
        $this->assertSame(['page' => 1, 'page_size' => 50, 'total' => 0, 'total_pages' => 1], $result['pagination']);
    }
}
