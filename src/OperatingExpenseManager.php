<?php
declare(strict_types=1);

namespace DTBrand;

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/AuditManager.php';

/** Immutable, audited INR expense entries with linked full reversals. */
final class OperatingExpenseManager
{
    public const CATEGORIES = [
        'rent' => 'Rent & premises',
        'utilities' => 'Utilities',
        'freight' => 'Freight & delivery',
        'packaging' => 'Packaging',
        'wages' => 'Administrative wages & contract work',
        'marketing' => 'Marketing',
        'office' => 'Office & administration',
        'repairs' => 'Repairs & maintenance',
        'fees' => 'Banking & service fees',
        'tax' => 'Tax & statutory charges',
        'other' => 'Other',
    ];

    private static function connection(): ?\PDO
    {
        $pdo = Database::getConnection();
        return $pdo !== null && !Database::isMockMode() ? $pdo : null;
    }

    private static function validDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        return $date !== false && $date->format('Y-m-d') === $value
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
    }

    private static function canonicalAmount(string $value): ?string
    {
        $value = trim($value);
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value)) return null;
        $parts = explode('.', $value, 2);
        $canonical = $parts[0] . '.' . str_pad($parts[1] ?? '', 2, '0');
        return $canonical === '0.00' ? null : $canonical;
    }

    private static function keyHash(string $key): ?string
    {
        return preg_match('/^[a-f0-9]{32}$/iD', $key) === 1 ? hash('sha256', strtolower($key)) : null;
    }

    private static function rowForKey(\PDO $pdo, string $hash): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM operating_expense_ledger WHERE idempotency_hash = ? LIMIT 1');
        $stmt->execute([$hash]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private static function auditWriter(): AuditManager
    {
        $audit = AuditManager::getInstance();
        if (!$audit->isAvailable()) throw new \RuntimeException('Persistent audit storage is unavailable. No expense change was saved.');
        return $audit;
    }

    private static function writeAudit(AuditManager $audit, int $entryId, string $action, array $values, int $actorId): void
    {
        $audit->log([
            'action' => $action,
            'entity_type' => 'operating_expense',
            'entity_id' => (string)$entryId,
            'new_values' => $values,
            'details' => 'An immutable INR operating-expense ledger entry was recorded.',
            'user_id' => $actorId > 0 ? $actorId : null,
            'require_persistent' => true,
        ]);
    }

    private static function finishTransaction(\PDO $pdo, bool $ownsTransaction, string $savepoint, bool $commit): void
    {
        if ($ownsTransaction) {
            if ($pdo->inTransaction()) $commit ? $pdo->commit() : $pdo->rollBack();
        } elseif ($pdo->inTransaction()) {
            if ($commit) $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            else {
                $pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
        }
    }

    /** Record an expense. The key makes a repeated identical request safe. */
    public static function recordExpense(
        string $amount,
        string $category,
        string $description,
        string $incurredOn,
        string $vendor,
        string $reference,
        string $idempotencyKey,
        int $actorId
    ): array {
        $amount = self::canonicalAmount($amount);
        $category = strtolower(trim($category));
        $description = trim($description);
        $vendor = trim($vendor);
        $reference = trim($reference);
        $keyHash = self::keyHash($idempotencyKey);
        if ($amount === null || !isset(self::CATEGORIES[$category]) || $description === '' || strlen($description) > 500
            || strlen($vendor) > 120 || strlen($reference) > 100 || !self::validDate($incurredOn) || $keyHash === null) {
            return ['success' => false, 'error' => 'invalid_expense', 'message' => 'Check the INR amount, category, description, date, reference, and request key.'];
        }
        $pdo = self::connection();
        if ($pdo === null) return ['success' => false, 'error' => 'storage_unavailable', 'message' => 'Expense storage is unavailable. No expense was saved.'];

        $fingerprint = hash('sha256', json_encode([$amount, $category, $description, $incurredOn, $vendor, $reference], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        $ownsTransaction = !$pdo->inTransaction();
        $savepoint = 'dt_operating_expense_record';
        try {
            // Prepare the audit writer before beginning: its first-call schema
            // repair may execute DDL, which commits implicitly on MySQL.
            $audit = self::auditWriter();
            if ($ownsTransaction) $pdo->beginTransaction();
            else $pdo->exec('SAVEPOINT ' . $savepoint);

            try { $existing = self::rowForKey($pdo, $keyHash); } catch (\Throwable $lookupError) { $existing = null; }
            if ($existing !== null) {
                self::finishTransaction($pdo, $ownsTransaction, $savepoint, false);
                if (hash_equals((string)$existing['request_fingerprint'], $fingerprint)) {
                    return ['success' => true, 'id' => (int)$existing['id'], 'duplicate' => true, 'message' => 'This expense was already recorded.'];
                }
                return ['success' => false, 'error' => 'idempotency_conflict', 'message' => 'This request key was already used for different expense details.'];
            }

            $stmt = $pdo->prepare("INSERT INTO operating_expense_ledger
                (entry_type, amount_signed, category, description, incurred_on, vendor, reference_text, reverses_entry_id, idempotency_hash, request_fingerprint, recorded_by)
                VALUES ('expense', ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?)");
            $stmt->execute([$amount, $category, $description, $incurredOn, $vendor !== '' ? $vendor : null, $reference !== '' ? $reference : null, $keyHash, $fingerprint, $actorId > 0 ? $actorId : null]);
            $entryId = (int)$pdo->lastInsertId();
            if ($entryId <= 0) throw new \RuntimeException('Expense ledger insert did not return a record ID.');
            self::writeAudit($audit, $entryId, 'operating_expense_recorded', [
                'amount_inr' => $amount, 'category' => $category, 'incurred_on' => $incurredOn,
                'vendor' => $vendor, 'reference' => $reference,
            ], $actorId);
            self::finishTransaction($pdo, $ownsTransaction, $savepoint, true);
            return ['success' => true, 'id' => $entryId, 'duplicate' => false, 'message' => 'Expense recorded in the append-only ledger.'];
        } catch (\Throwable $e) {
            try { self::finishTransaction($pdo, $ownsTransaction, $savepoint, false); } catch (\Throwable $rollbackError) {}
            try { $existing = self::rowForKey($pdo, $keyHash); } catch (\Throwable $lookupError) { $existing = null; }
            if ($existing !== null && hash_equals((string)$existing['request_fingerprint'], $fingerprint)) {
                return ['success' => true, 'id' => (int)$existing['id'], 'duplicate' => true, 'message' => 'This expense was already recorded.'];
            }
            error_log('[OperatingExpenseManager::recordExpense] ' . $e->getMessage());
            return ['success' => false, 'error' => 'write_failed', 'message' => 'Expense and audit entry could not both be saved. No expense was recorded.'];
        }
    }

    /** Append a full reversal; source rows are never edited or deleted. */
    public static function reverseExpense(int $expenseId, string $reason, string $idempotencyKey, int $actorId): array
    {
        $reason = trim($reason);
        $keyHash = self::keyHash($idempotencyKey);
        if ($expenseId <= 0 || $reason === '' || strlen($reason) > 500 || $keyHash === null) {
            return ['success' => false, 'error' => 'invalid_reversal', 'message' => 'Choose an expense, enter a reason, and send a valid request key.'];
        }
        $pdo = self::connection();
        if ($pdo === null) return ['success' => false, 'error' => 'storage_unavailable', 'message' => 'Expense storage is unavailable. No reversal was saved.'];
        $fingerprint = hash('sha256', json_encode([$expenseId, $reason], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        $ownsTransaction = !$pdo->inTransaction();
        $savepoint = 'dt_operating_expense_reverse';
        try {
            $audit = self::auditWriter();
            if ($ownsTransaction) $pdo->beginTransaction();
            else $pdo->exec('SAVEPOINT ' . $savepoint);
            try { $existing = self::rowForKey($pdo, $keyHash); } catch (\Throwable $lookupError) { $existing = null; }
            if ($existing !== null) {
                self::finishTransaction($pdo, $ownsTransaction, $savepoint, false);
                if (hash_equals((string)$existing['request_fingerprint'], $fingerprint)) {
                    return ['success' => true, 'id' => (int)$existing['id'], 'duplicate' => true, 'message' => 'This reversal was already recorded.'];
                }
                return ['success' => false, 'error' => 'idempotency_conflict', 'message' => 'This request key was already used for different expense details.'];
            }

            $lock = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
            $stmt = $pdo->prepare("SELECT * FROM operating_expense_ledger WHERE id = ? AND entry_type = 'expense' LIMIT 1{$lock}");
            $stmt->execute([$expenseId]);
            $original = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($original)) {
                self::finishTransaction($pdo, $ownsTransaction, $savepoint, false);
                return ['success' => false, 'error' => 'not_found', 'message' => 'The original expense was not found.'];
            }
            $check = $pdo->prepare('SELECT 1 FROM operating_expense_ledger WHERE reverses_entry_id = ? LIMIT 1');
            $check->execute([$expenseId]);
            if ($check->fetchColumn() !== false) {
                self::finishTransaction($pdo, $ownsTransaction, $savepoint, false);
                return ['success' => false, 'error' => 'already_reversed', 'message' => 'This expense already has a full reversal. Record a new expense if a corrected amount is required.'];
            }

            $negativeAmount = '-' . self::canonicalAmount(ltrim((string)$original['amount_signed'], '+'));
            $reversalDate = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
            $insert = $pdo->prepare("INSERT INTO operating_expense_ledger
                (entry_type, amount_signed, category, description, incurred_on, vendor, reference_text, reverses_entry_id, idempotency_hash, request_fingerprint, recorded_by)
                VALUES ('reversal', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $insert->execute([$negativeAmount, (string)$original['category'], 'Reversal: ' . $reason, $reversalDate, $original['vendor'], $original['reference_text'], $expenseId, $keyHash, $fingerprint, $actorId > 0 ? $actorId : null]);
            $entryId = (int)$pdo->lastInsertId();
            if ($entryId <= 0) throw new \RuntimeException('Expense reversal insert did not return a record ID.');
            self::writeAudit($audit, $entryId, 'operating_expense_reversed', [
                'original_entry_id' => $expenseId, 'amount_inr' => $negativeAmount, 'reason' => $reason,
            ], $actorId);
            self::finishTransaction($pdo, $ownsTransaction, $savepoint, true);
            return ['success' => true, 'id' => $entryId, 'duplicate' => false, 'message' => 'A linked full reversal was appended to the expense ledger.'];
        } catch (\Throwable $e) {
            try { self::finishTransaction($pdo, $ownsTransaction, $savepoint, false); } catch (\Throwable $rollbackError) {}
            try { $existing = self::rowForKey($pdo, $keyHash); } catch (\Throwable $lookupError) { $existing = null; }
            if ($existing !== null && hash_equals((string)$existing['request_fingerprint'], $fingerprint)) {
                return ['success' => true, 'id' => (int)$existing['id'], 'duplicate' => true, 'message' => 'This reversal was already recorded.'];
            }
            error_log('[OperatingExpenseManager::reverseExpense] ' . $e->getMessage());
            return ['success' => false, 'error' => 'write_failed', 'message' => 'The reversal and audit entry could not both be saved. No reversal was recorded.'];
        }
    }

    /** @return array{success:bool,entries?:array,total?:int,amount_total?:float,message?:string} */
    public static function getEntries(array $filters = [], int $limit = 30, int $offset = 0): array
    {
        $pdo = self::connection();
        if ($pdo === null) return ['success' => false, 'message' => 'Expense storage is unavailable.'];
        $limit = max(1, min(1000, $limit));
        $offset = max(0, min(1000000, $offset));
        $where = ['1=1'];
        $params = [];
        $category = $filters['category'] ?? '';
        if ($category !== '' && (!is_string($category) || !isset(self::CATEGORIES[$category]))) {
            return ['success' => false, 'message' => 'Expense category filter is invalid.'];
        }
        if ($category !== '') {
            $where[] = 'e.category = :category';
            $params[':category'] = $category;
        }
        foreach (['from_date' => '>=', 'to_date' => '<='] as $key => $operator) {
            if (is_string($filters[$key] ?? null) && self::validDate($filters[$key])) {
                $where[] = 'e.incurred_on ' . $operator . ' :' . $key;
                $params[':' . $key] = $filters[$key];
            }
        }
        foreach (['from_date', 'to_date'] as $dateKey) {
            if (($filters[$dateKey] ?? '') !== '' && (!is_string($filters[$dateKey]) || !self::validDate($filters[$dateKey]))) {
                return ['success' => false, 'message' => 'Expense date filter is invalid.'];
            }
        }
        if (($filters['from_date'] ?? '') !== '' && ($filters['to_date'] ?? '') !== '' && $filters['from_date'] > $filters['to_date']) {
            return ['success' => false, 'message' => 'Expense start date must not be after the end date.'];
        }
        $search = trim((string)($filters['search'] ?? ''));
        if (strlen($search) > 120) return ['success' => false, 'message' => 'Expense search filter is too long.'];
        if ($search !== '') {
            $where[] = '(e.description LIKE :search_description OR e.vendor LIKE :search_vendor OR e.reference_text LIKE :search_reference)';
            $like = '%' . $search . '%';
            $params[':search_description'] = $like;
            $params[':search_vendor'] = $like;
            $params[':search_reference'] = $like;
        }
        $whereSql = implode(' AND ', $where);
        try {
            $summary = $pdo->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(e.amount_signed), 0) AS amount_total
                FROM operating_expense_ledger e WHERE {$whereSql}");
            foreach ($params as $key => $value) $summary->bindValue($key, $value);
            $summary->execute();
            $totals = $summary->fetch(\PDO::FETCH_ASSOC) ?: [];

            $rows = $pdo->prepare("SELECT e.*,
                    EXISTS(SELECT 1 FROM operating_expense_ledger r WHERE r.reverses_entry_id = e.id) AS is_reversed
                FROM operating_expense_ledger e WHERE {$whereSql}
                ORDER BY e.id DESC LIMIT :limit OFFSET :offset");
            foreach ($params as $key => $value) $rows->bindValue($key, $value);
            $rows->bindValue(':limit', $limit, \PDO::PARAM_INT);
            $rows->bindValue(':offset', $offset, \PDO::PARAM_INT);
            $rows->execute();
            return ['success' => true, 'entries' => $rows->fetchAll(\PDO::FETCH_ASSOC) ?: [], 'total' => (int)($totals['total'] ?? 0), 'amount_total' => (float)($totals['amount_total'] ?? 0)];
        } catch (\Throwable $e) {
            error_log('[OperatingExpenseManager::getEntries] ' . $e->getMessage());
            return ['success' => false, 'message' => 'Expense ledger could not be read.'];
        }
    }

    /** Actual ledger total for a report interval. Null means the source is unavailable. */
    public static function getReportSummary(string $fromDate, string $toDate): array
    {
        $pdo = self::connection();
        if ($pdo === null) return ['success' => false, 'data_status' => 'unavailable', 'total' => null, 'count' => null];
        if (!self::validDate($fromDate) || !self::validDate($toDate) || $fromDate > $toDate) {
            return ['success' => false, 'data_status' => 'invalid_range', 'total' => null, 'count' => null];
        }
        try {
            $stmt = $pdo->prepare('SELECT COUNT(*) AS row_count, COALESCE(SUM(amount_signed), 0) AS amount_total FROM operating_expense_ledger WHERE incurred_on BETWEEN ? AND ?');
            $stmt->execute([$fromDate, $toDate]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
            $count = (int)($row['row_count'] ?? 0);
            return ['success' => true, 'data_status' => $count === 0 ? 'empty' : 'available', 'total' => (float)($row['amount_total'] ?? 0), 'count' => $count];
        } catch (\Throwable $e) {
            error_log('[OperatingExpenseManager::getReportSummary] ' . $e->getMessage());
            return ['success' => false, 'data_status' => 'query_error', 'total' => null, 'count' => null];
        }
    }
}
