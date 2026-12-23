<?php
/**
 * api/_b2b_helpers.php — Shared Wallet, Role & Order-Auth Helpers for B2B Portal APIs
 * Used by api/retailer.php, api/reseller.php, and api/wholesale.php.
 */

require_once __DIR__ . '/../src/PhoneNumber.php';

if (!function_exists('dt_b2b_is_valid_wallet_amount_input')) {
    /** Accept finite INR decimal values supported by the wallet ledger without numeric coercion. */
    function dt_b2b_is_valid_wallet_amount_input($value): bool
    {
        $maximum = 99999999.99;
        if (is_int($value) || is_float($value)) {
            $amount = (float)$value;
            return is_finite($amount) && $amount > 0 && $amount <= $maximum && round($amount, 2) === $amount;
        }
        if (!is_string($value) || !preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/D', $value)) {
            return false;
        }
        $amount = (float)$value;
        return $amount > 0 && $amount <= $maximum;
    }
}

if (!function_exists('dt_b2b_save_customer_tax_profile')) {
    /** Save a customer tax identity without dropping omitted identifiers or claiming external GST verification. */
    function dt_b2b_save_customer_tax_profile(int $customerId, array $payload): array
    {
        if ($customerId <= 0) {
            return ['success' => false, 'status' => 400, 'error' => 'invalid_customer', 'message' => 'A valid customer account is required.'];
        }

        $companyName = trim((string)($payload['company_name'] ?? ($payload['name'] ?? '')));
        $hasGstin = array_key_exists('gstin', $payload) || array_key_exists('gst_number', $payload);
        $gstin = strtoupper(preg_replace('/\s+/', '', (string)($payload['gstin'] ?? ($payload['gst_number'] ?? ''))));
        $hasPan = array_key_exists('pan', $payload);
        $pan = strtoupper(preg_replace('/\s+/', '', (string)($payload['pan'] ?? '')));

        if ($gstin !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin)) {
            return ['success' => false, 'status' => 400, 'error' => 'invalid_gstin', 'message' => 'Enter a valid 15-character GSTIN.'];
        }
        if ($hasPan && $pan !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) {
            return ['success' => false, 'status' => 400, 'error' => 'invalid_pan', 'message' => 'Enter a valid 10-character PAN.'];
        }
        $companyNameLength = function_exists('mb_strlen') ? mb_strlen($companyName, 'UTF-8') : strlen($companyName);
        if ($companyNameLength > 150 || ($gstin !== '' && $companyName === '')) {
            return ['success' => false, 'status' => 400, 'error' => 'invalid_business_name', 'message' => 'Enter the registered business name for this GSTIN (150 characters or fewer).'];
        }

        $existing = \DTBrand\CustomerManager::getById($customerId);
        if ($existing === null) {
            $lookupStatus = \DTBrand\CustomerManager::getLookupStatus();
            $notFound = in_array($lookupStatus, ['found', 'not_found'], true);
            return [
                'success' => false,
                'status' => $notFound ? 404 : 503,
                'error' => $notFound ? 'customer_not_found' : 'tax_profile_unavailable',
                'message' => $notFound ? 'The customer account was not found.' : 'The saved tax profile could not be confirmed. Please retry shortly.'
            ];
        }

        $tradeTypes = ['wholesale', 'wholesaler', 'retailer', 'reseller'];
        $accountType = strtolower(trim((string)($existing['type'] ?? '')));
        $isRetailerApplication = $accountType === 'retail'
            && strtolower(trim((string)($existing['requested_trade_type'] ?? ''))) === 'retailer';
        $isTradeAccount = in_array($accountType, $tradeTypes, true) || $isRetailerApplication;
        $effectiveGstin = $hasGstin ? $gstin : strtoupper(trim((string)($existing['gstin'] ?? '')));
        $effectivePan = $hasPan ? $pan : strtoupper(trim((string)($existing['pan'] ?? '')));
        if ($effectiveGstin === '' && $isTradeAccount && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $effectivePan)) {
            return ['success' => false, 'status' => 409, 'error' => 'trade_identity_required', 'message' => 'Keep a valid PAN on this trade account before removing its GSTIN.'];
        }

        $updateData = [];
        if ($hasGstin) $updateData['gstin'] = $gstin;
        if ($hasPan) $updateData['pan'] = $pan;
        if ($companyName !== '') $updateData['business_name'] = $companyName;
        if ($updateData === []) {
            return ['success' => false, 'status' => 400, 'error' => 'empty_tax_update', 'message' => 'Provide at least one tax profile field to save.'];
        }

        $save = \DTBrand\Auth::updateProfile($customerId, $updateData);
        if (empty($save['success'])) {
            return ['success' => false, 'status' => 503, 'error' => 'tax_profile_save_failed', 'message' => 'The tax profile could not be saved. Please retry shortly.'];
        }

        $fresh = \DTBrand\CustomerManager::getById($customerId);
        if ($fresh === null) {
            return ['success' => false, 'status' => 503, 'error' => 'tax_profile_saved_unconfirmed', 'message' => 'The tax profile was submitted but its saved state could not be confirmed. Reload the page before retrying.'];
        }

        $kycStatus = strtolower(trim((string)($fresh['kyc_status'] ?? 'unverified')));
        if ($isTradeAccount && $kycStatus === 'pending') {
            $message = $isRetailerApplication
                ? 'Tax profile saved. Retailer application KYC is pending administrator review; retail access remains active.'
                : 'Tax profile saved. Trade account KYC is pending administrator review.';
        } elseif (!empty($fresh['gst_verified'])) {
            $message = 'Tax profile saved. Existing administrator GSTIN verification is retained.';
        } else {
            $message = 'Tax profile saved. GSTIN format was checked; government registration was not verified by this form.';
        }

        return [
            'success' => true,
            'status' => 200,
            'message' => $message,
            'gstin' => (string)($fresh['gstin'] ?? ''),
            'gst_verified' => !empty($fresh['gst_verified']),
            'pan' => (string)($fresh['pan'] ?? ''),
            'company_name' => (string)($fresh['business_name'] ?? ''),
            'kyc_status' => $kycStatus,
            'user' => $fresh
        ];
    }
}

if (!function_exists('dt_b2b_list_pending_wallet_requests')) {
    /** Return one stable ID-ordered page of pending admin-review wallet requests with an exact count. */
    function dt_b2b_list_pending_wallet_requests(\PDO $pdo, int $requestedPage): array
    {
        if ($requestedPage < 1 || $requestedPage > 1000000) {
            throw new \InvalidArgumentException('Wallet request page is outside the supported range.');
        }

        $pageSize = 50;
        $countStmt = $pdo->query("SELECT COUNT(*) FROM wallet_transactions wt INNER JOIN customers c ON c.id = wt.customer_id WHERE wt.status = 'pending' AND wt.transaction_type IN ('credit', 'payout')");
        $totalRequests = (int)$countStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRequests / $pageSize));
        $page = min($requestedPage, $totalPages);
        $offset = ($page - 1) * $pageSize;

        $stmt = $pdo->prepare("SELECT wt.id, wt.customer_id, wt.transaction_type, wt.amount, wt.reference_note, wt.status, wt.created_at, c.name AS customer_name, c.business_name, c.phone FROM wallet_transactions wt INNER JOIN customers c ON c.id = wt.customer_id WHERE wt.status = 'pending' AND wt.transaction_type IN ('credit', 'payout') ORDER BY wt.id ASC LIMIT :page_size OFFSET :page_offset");
        $stmt->bindValue(':page_size', $pageSize, \PDO::PARAM_INT);
        $stmt->bindValue(':page_offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();

        return [
            'requests' => $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [],
            'pagination' => ['page' => $page, 'page_size' => $pageSize, 'total' => $totalRequests, 'total_pages' => $totalPages],
        ];
    }
}

if (!function_exists('dt_b2b_get_wallet')) {
    /**
     * Fetch live wallet summary and recent ledger entries for a customer from DB.
     */
    function dt_b2b_get_wallet(?\PDO $pdo, int $customerId): array
    {
        $summary = [
            'available'       => false,
            'balance'         => 0.0,
            'pending_payout'  => 0.0,
            'lifetime_earned' => 0.0,
            'transactions'    => []
        ];

        if ($pdo === null || $customerId <= 0) {
            return $summary;
        }

        try {
            $wStmt = $pdo->prepare("SELECT id, balance, pending_payout, lifetime_earned FROM `wallets` WHERE customer_id = ? LIMIT 1");
            $wStmt->execute([$customerId]);
            $w = $wStmt->fetch(\PDO::FETCH_ASSOC);
            if ($w) {
                $summary['balance']         = (float)($w['balance'] ?? 0);
                $summary['pending_payout']  = (float)($w['pending_payout'] ?? 0);
                $summary['lifetime_earned'] = (float)($w['lifetime_earned'] ?? 0);
            }

            $tStmt = $pdo->prepare("
                SELECT id, order_id, transaction_type, amount, balance_after, reference_note, status, created_at
                FROM `wallet_transactions`
                WHERE customer_id = ?
                ORDER BY id DESC
                LIMIT 25
            ");
            $tStmt->execute([$customerId]);
            $rows = $tStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as &$r) {
                $r['id'] = (int)$r['id'];
                $r['amount'] = (float)$r['amount'];
                $r['balance_after'] = (float)$r['balance_after'];
            }
            unset($r);
            $summary['transactions'] = $rows;
            $summary['available'] = true;
        } catch (\Throwable $e) {
            error_log('dt_b2b_get_wallet error: ' . $e->getMessage());
        }

        return $summary;
    }
}

if (!function_exists('dt_b2b_read_customer_addresses')) {
    /** Return saved addresses with an explicit database read state. */
    function dt_b2b_read_customer_addresses(int $customerId): array
    {
        $status = 'unknown';
        $addresses = \DTBrand\Auth::getCustomerAddresses($customerId, $status);
        return [
            'status' => $status,
            'addresses' => $status === 'database' ? $addresses : null,
        ];
    }
}

if (!function_exists('dt_b2b_set_default_shipping')) {
    /** Change a customer's default shipping destination atomically. */
    function dt_b2b_set_default_shipping(\PDO $pdo, int $customerId, int $addressId): array
    {
        if ($customerId <= 0 || $addressId <= 0) return ['success' => false, 'status' => 400, 'message' => 'Valid customer and address IDs are required.'];
        $ownsTransaction = !$pdo->inTransaction();
        try {
            \DTBrand\Auth::ensureAddressTable($pdo);
            if ($ownsTransaction) $pdo->beginTransaction();
            $lock = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
            $owner = $pdo->prepare('SELECT `id` FROM `customers` WHERE `id` = ? LIMIT 1' . $lock);
            $owner->execute([$customerId]);
            if (!$owner->fetchColumn()) {
                if ($ownsTransaction) $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'message' => 'Customer account not found.'];
            }
            $target = $pdo->prepare("SELECT `id` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? AND `address_type` != 'billing' LIMIT 1" . $lock);
            $target->execute([$addressId, $customerId]);
            if (!$target->fetchColumn()) {
                if ($ownsTransaction) $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'message' => 'Shipping address not found for this account.'];
            }
            $pdo->prepare("UPDATE `addresses` SET `is_default` = 0 WHERE `customer_id` = ? AND `address_type` != 'billing'")->execute([$customerId]);
            $pdo->prepare("UPDATE `addresses` SET `is_default` = 1 WHERE `id` = ? AND `customer_id` = ? AND `address_type` != 'billing'")->execute([$addressId, $customerId]);
            $verify = $pdo->prepare("SELECT `id` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? AND `address_type` != 'billing' AND `is_default` = 1 LIMIT 1");
            $verify->execute([$addressId, $customerId]);
            if (!$verify->fetchColumn()) throw new \RuntimeException('Default shipping address update could not be confirmed.');
            if ($ownsTransaction) $pdo->commit();
            return ['success' => true, 'status' => 200, 'message' => 'Default shipping address updated successfully.'];
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            error_log('B2B default shipping update failed: ' . $e->getMessage());
            return ['success' => false, 'status' => 503, 'message' => 'Default shipping address could not be updated. Try again shortly.'];
        }
    }
}

if (!function_exists('dt_b2b_delete_shipping_address')) {
    /** Delete a non-billing address without removing the customer's last shipping destination. */
    function dt_b2b_delete_shipping_address(\PDO $pdo, int $customerId, int $addressId): array
    {
        if ($customerId <= 0 || $addressId <= 0) return ['success' => false, 'status' => 400, 'message' => 'Valid customer and address IDs are required.'];
        $ownsTransaction = !$pdo->inTransaction();
        try {
            \DTBrand\Auth::ensureAddressTable($pdo);
            if ($ownsTransaction) $pdo->beginTransaction();
            $lock = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
            $owner = $pdo->prepare('SELECT `id` FROM `customers` WHERE `id` = ? LIMIT 1' . $lock);
            $owner->execute([$customerId]);
            if (!$owner->fetchColumn()) {
                if ($ownsTransaction) $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'message' => 'Customer account not found.'];
            }
            $target = $pdo->prepare("SELECT `id` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? AND `address_type` != 'billing' LIMIT 1" . $lock);
            $target->execute([$addressId, $customerId]);
            if (!$target->fetchColumn()) {
                if ($ownsTransaction) $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'message' => 'Shipping address not found for this account.'];
            }
            $count = $pdo->prepare("SELECT COUNT(*) FROM `addresses` WHERE `customer_id` = ? AND `address_type` != 'billing'");
            $count->execute([$customerId]);
            if ((int)$count->fetchColumn() <= 1) {
                if ($ownsTransaction) $pdo->rollBack();
                return ['success' => false, 'status' => 409, 'message' => 'Keep at least one shipping address on the account.'];
            }
            $delete = $pdo->prepare("DELETE FROM `addresses` WHERE `id` = ? AND `customer_id` = ? AND `address_type` != 'billing'");
            $delete->execute([$addressId, $customerId]);
            if ($delete->rowCount() !== 1) throw new \RuntimeException('Address deletion did not affect exactly one row.');
            $default = $pdo->prepare("SELECT `id` FROM `addresses` WHERE `customer_id` = ? AND `is_default` = 1 AND `address_type` != 'billing' LIMIT 1");
            $default->execute([$customerId]);
            if (!$default->fetchColumn()) {
                $replacement = $pdo->prepare("SELECT `id` FROM `addresses` WHERE `customer_id` = ? AND `address_type` != 'billing' ORDER BY `id` DESC LIMIT 1");
                $replacement->execute([$customerId]);
                $replacementId = (int)$replacement->fetchColumn();
                if ($replacementId > 0) {
                    $pdo->prepare("UPDATE `addresses` SET `is_default` = 1 WHERE `id` = ? AND `customer_id` = ? AND `address_type` != 'billing'")->execute([$replacementId, $customerId]);
                }
            }
            if ($ownsTransaction) $pdo->commit();
            return ['success' => true, 'status' => 200, 'message' => 'Shipping address deleted successfully.'];
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            error_log('B2B shipping address deletion failed: ' . $e->getMessage());
            return ['success' => false, 'status' => 503, 'message' => 'Shipping address could not be deleted. Try again shortly.'];
        }
    }
}

if (!function_exists('dt_b2b_require_post_csrf')) {
    /** Require POST and a valid session CSRF token before any B2B mutation. */
    function dt_b2b_require_post_csrf(array $payload = []): void
    {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            if (!headers_sent()) {
                http_response_code(405);
                header('Allow: POST');
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success' => false,
                'error' => 'method_not_allowed',
                'message' => 'This B2B action requires POST.'
            ]);
            exit;
        }
        dt_api_require_csrf($payload['csrf_token'] ?? null, $payload);
    }
}

if (!function_exists('dt_b2b_submit_wallet_request')) {
    /**
     * Record a pending wallet top-up verification or payout withdrawal request in DB.
     * Actual balance credits occur only after payment gateway/admin settlement.
     */
    function dt_b2b_submit_wallet_request(\PDO $pdo, int $customerId, string $kind, float $amount, string $note = ''): array
    {
        if ($customerId <= 0 || !is_finite($amount) || $amount <= 0 || !in_array($kind, ['topup', 'withdraw'], true)) {
            return ['success' => false, 'error' => 'A valid customer, request type, and positive amount are required.'];
        }
        $amount = round($amount, 2);
        if ($amount > 99999999.99) {
            return ['success' => false, 'error' => 'Request amount exceeds the supported wallet limit of ₹99,999,999.99.'];
        }
        if (dt_b2b_text_length($note) > 255) {
            return ['success' => false, 'error' => 'Request note must be 255 characters or fewer.'];
        }
        if ($kind === 'topup' && $amount < 5000) {
            return ['success' => false, 'error' => 'Top-up requests must be at least ₹5,000.'];
        }

        try {
            $pdo->beginTransaction();

            $lockClause = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
            $wStmt = $pdo->prepare("SELECT id, balance, pending_payout FROM `wallets` WHERE customer_id = ?" . $lockClause);
            $wStmt->execute([$customerId]);
            $wallet = $wStmt->fetch(\PDO::FETCH_ASSOC);

            if (!$wallet) {
                $insW = $pdo->prepare("INSERT INTO `wallets` (customer_id, balance, pending_payout, lifetime_earned) VALUES (?, 0.00, 0.00, 0.00)");
                $insW->execute([$customerId]);
                $walletId = (int)$pdo->lastInsertId();
                $balance = 0.0;
            } else {
                $walletId = (int)$wallet['id'];
                $balance = (float)$wallet['balance'];
            }

            if ($kind === 'withdraw') {
                $pendingPayout = (float)($wallet['pending_payout'] ?? 0);
                $withdrawable = max(0, $balance - $pendingPayout);
                if ($amount > $withdrawable) {
                    $pdo->rollBack();
                    return ['success' => false, 'error' => 'Requested payout exceeds withdrawable wallet balance (₹' . number_format($withdrawable, 2) . ').'];
                }
                $reserveStmt = $pdo->prepare("UPDATE `wallets` SET pending_payout = pending_payout + ? WHERE id = ?");
                $reserveStmt->execute([$amount, $walletId]);
                if ($reserveStmt->rowCount() !== 1) {
                    throw new \RuntimeException('Wallet payout reservation could not be confirmed.');
                }
                $txType = 'payout';
                $refNote = $note !== '' ? $note : 'Bank payout withdrawal request';
            } else {
                $txType = 'credit';
                $refNote = $note !== '' ? $note : 'Prepaid wallet recharge request (awaiting payment verification)';
            }

            $txStmt = $pdo->prepare("
                INSERT INTO `wallet_transactions` (wallet_id, customer_id, transaction_type, amount, balance_after, reference_note, status)
                VALUES (?, ?, ?, ?, ?, ?, 'pending')
            ");
            $txStmt->execute([$walletId, $customerId, $txType, round($amount, 2), $balance, $refNote]);

            $pdo->commit();
            return [
                'success' => true,
                'wallet'  => dt_b2b_get_wallet($pdo, $customerId),
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('B2B wallet ledger update failed: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Wallet request could not be saved. Please try again shortly.'];
        }
    }
}

if (!function_exists('dt_b2b_settle_wallet_request')) {
    /** Approve or reject one pending top-up/payout request atomically. */
    function dt_b2b_settle_wallet_request(\PDO $pdo, int $transactionId, string $decision, callable $auditWriter): array
    {
        if ($transactionId <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
            return ['success' => false, 'error' => 'A valid wallet request and decision are required.'];
        }
        $lockClause = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
        try {
            $pdo->beginTransaction();
            $txStmt = $pdo->prepare("SELECT id, wallet_id, customer_id, transaction_type, amount, status FROM wallet_transactions WHERE id = ? LIMIT 1" . $lockClause);
            $txStmt->execute([$transactionId]);
            $tx = $txStmt->fetch(\PDO::FETCH_ASSOC);
            if (!$tx || strtolower((string)$tx['status']) !== 'pending' || !in_array((string)$tx['transaction_type'], ['credit', 'payout'], true)) {
                $pdo->rollBack();
                return ['success' => false, 'error' => 'Wallet request is missing or has already been settled.'];
            }

            $walletStmt = $pdo->prepare("SELECT id, balance, pending_payout FROM wallets WHERE id = ? AND customer_id = ? LIMIT 1" . $lockClause);
            $walletStmt->execute([(int)$tx['wallet_id'], (int)$tx['customer_id']]);
            $wallet = $walletStmt->fetch(\PDO::FETCH_ASSOC);
            if (!$wallet) {
                throw new \RuntimeException('Wallet for the pending request was not found.');
            }
            $amount = round((float)$tx['amount'], 2);
            $balance = round((float)$wallet['balance'], 2);
            $pendingPayout = round((float)$wallet['pending_payout'], 2);
            $type = (string)$tx['transaction_type'];

            if ($type === 'payout' && ($pendingPayout < $amount || ($decision === 'approve' && $balance < $amount))) {
                throw new \RuntimeException('Wallet balances no longer cover this payout request.');
            }
            $newBalance = $balance;
            $newPendingPayout = $pendingPayout;
            if ($type === 'credit' && $decision === 'approve') {
                $newBalance = round($balance + $amount, 2);
            } elseif ($type === 'payout') {
                $newPendingPayout = round($pendingPayout - $amount, 2);
                if ($decision === 'approve') $newBalance = round($balance - $amount, 2);
            }

            if ($newBalance !== $balance || $newPendingPayout !== $pendingPayout) {
                $walletUpdate = $pdo->prepare('UPDATE wallets SET balance = ?, pending_payout = ? WHERE id = ? AND customer_id = ?');
                $walletUpdate->execute([$newBalance, $newPendingPayout, (int)$wallet['id'], (int)$tx['customer_id']]);
                if ($walletUpdate->rowCount() !== 1) {
                    throw new \RuntimeException('Wallet balance update was not applied.');
                }
            }
            $status = $decision === 'approve' ? 'completed' : 'cancelled';
            $txUpdate = $pdo->prepare('UPDATE wallet_transactions SET status = ?, balance_after = ? WHERE id = ? AND status = \'pending\'');
            $txUpdate->execute([$status, $newBalance, $transactionId]);
            if ($txUpdate->rowCount() !== 1) {
                throw new \RuntimeException('Wallet request was changed by another settlement.');
            }

            $auditEvent = [
                'transaction_id' => $transactionId,
                'decision' => $decision,
                'status' => $status,
                'transaction_type' => $type,
                'customer_id' => (int)$tx['customer_id'],
                'amount' => $amount,
                'old_balance' => $balance,
                'balance' => $newBalance,
                'old_pending_payout' => $pendingPayout,
                'pending_payout' => $newPendingPayout,
            ];
            try {
                if ($auditWriter($auditEvent) !== true) {
                    throw new \RuntimeException('Required wallet audit writer did not confirm a saved record.');
                }
            } catch (\Throwable $auditError) {
                throw new \RuntimeException('Required wallet audit could not be saved.', 5601, $auditError);
            }

            $pdo->commit();
            return [
                'success' => true,
                'status' => $status,
                'transaction_type' => $type,
                'customer_id' => (int)$tx['customer_id'],
                'amount' => $amount,
                'balance' => $newBalance,
                'pending_payout' => $newPendingPayout
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('B2B wallet request settlement failed: ' . $e->getMessage());
            return [
                'success' => false,
                'error_code' => $e->getCode() === 5601 ? 'audit_unavailable' : 'wallet_settlement_failed',
                'error' => 'Wallet request could not be settled. Refresh the ledger and try again.'
            ];
        }
    }
}

if (!function_exists('dt_b2b_authorize_order_view')) {
    /**
     * Authorize viewing a single order across get_order_details and track_order.
     * - get_order_details: requires admin OR logged-in order owner (never unauthenticated phone)
     * - track_order: allows admin OR logged-in owner OR matching 10-digit phone ONLY with non-numeric order_number
     */
    function dt_b2b_authorize_order_view(string $action, string $rawOrderKey, array $order, ?array $currentUser, bool $isAdmin, string $inputPhone): bool
    {
        if ($isAdmin) {
            return true;
        }

        $authUserId = (int)($currentUser['id'] ?? 0);
        $orderCustId = (int)($order['customer_id'] ?? 0);
        if ($authUserId > 0 && $orderCustId === $authUserId) {
            return true;
        }

        $orderPhone = \DTBrand\PhoneNumber::normalizeIndianMobile((string)($order['customer_phone'] ?? ''));

        // Logged-in customer with verified session phone matching order phone
        $authPhone = \DTBrand\PhoneNumber::normalizeIndianMobile((string)($currentUser['phone'] ?? ''));
        if ($authUserId > 0 && $authPhone !== null && $orderPhone !== null && hash_equals($orderPhone, $authPhone)) {
            return true;
        }

        // Public tracking requires non-sequential order_number + exact 10-digit phone match
        if ($action === 'track_order' && $rawOrderKey !== '' && !ctype_digit($rawOrderKey)) {
            $inputPhoneKey = \DTBrand\PhoneNumber::normalizeIndianMobile($inputPhone);
            if ($inputPhoneKey !== null && $orderPhone !== null && hash_equals($orderPhone, $inputPhoneKey)) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('dt_b2b_hydrate_reseller_crm_row')) {
    /** Convert legacy plain-text CRM fields and metadata JSON into a safe, stable UI shape. */
    function dt_b2b_hydrate_reseller_crm_row(array $row): array
    {
        $clip = static function ($value, int $limit): string {
            $text = (string)$value;
            return function_exists('mb_substr') ? mb_substr($text, 0, $limit) : substr($text, 0, $limit);
        };
        $decoded = json_decode((string)($row['notes'] ?? ''), true);
        $meta = is_array($decoded) && array_keys($decoded) !== range(0, count($decoded) - 1) ? $decoded : [];
        $mobile = (string)($row['mobile'] ?? $row['phone'] ?? '');

        $notes = $meta['notes'] ?? null;
        if (!is_array($notes)) {
            $legacyText = (string)($row['notes'] ?? '');
            $notes = $legacyText !== '' && $meta === []
                ? [['id' => 1, 'text' => $legacyText, 'date' => (string)($row['created_at'] ?? ''), 'creator' => 'Reseller']]
                : [];
        }
        $notes = array_values(array_filter(array_map(static function ($note) use ($clip): ?array {
            if (is_scalar($note)) {
                $note = ['text' => (string)$note];
            }
            if (!is_array($note) || !is_scalar($note['text'] ?? null)) return null;
            return [
                'id' => is_scalar($note['id'] ?? null) ? $note['id'] : 0,
                'text' => $clip($note['text'], 5000),
                'date' => $clip($note['date'] ?? '', 100),
                'creator' => $clip($note['creator'] ?? 'Reseller', 150),
            ];
        }, array_slice($notes, 0, 100))));

        $followups = $meta['followups'] ?? [];
        if (!is_array($followups)) $followups = [];
        if (!$followups && !empty($row['next_followup_at'])) {
            $next = (string)$row['next_followup_at'];
            $followups = [[
                'id' => 1,
                'date' => substr($next, 0, 10),
                'time' => substr($next, 11, 5) ?: '11:00',
                'note' => 'Scheduled Follow-Up',
                'status' => 'Pending',
            ]];
        }
        $followups = array_values(array_filter(array_map(static function ($followup) use ($clip): ?array {
            if (!is_array($followup)) return null;
            $status = ucfirst(strtolower((string)($followup['status'] ?? 'Pending')));
            if (!in_array($status, ['Pending', 'Completed', 'Rescheduled', 'Cancelled'], true)) $status = 'Pending';
            return [
                'id' => is_scalar($followup['id'] ?? null) ? $followup['id'] : 0,
                'date' => $clip($followup['date'] ?? '', 10),
                'time' => $clip($followup['time'] ?? '11:00', 5),
                'note' => $clip($followup['note'] ?? '', 5000),
                'status' => $status,
            ];
        }, array_slice($followups, 0, 100))));

        $tags = $meta['tags'] ?? ['Regular'];
        if (!is_array($tags)) $tags = ['Regular'];
        $tags = array_slice(array_values(array_unique(array_filter(array_map(static function ($tag): string {
            if (!is_scalar($tag)) return '';
            $tag = trim((string)$tag);
            return function_exists('mb_substr') ? mb_substr($tag, 0, 50) : substr($tag, 0, 50);
        }, $tags), static function (string $tag): bool { return $tag !== ''; }))), 0, 20);

        $row['id'] = (int)($row['id'] ?? 0);
        $row['whatsapp'] = (string)($meta['whatsapp'] ?? $row['whatsapp'] ?? $mobile);
        $row['notes'] = $notes;
        $row['followups'] = $followups;
        $row['tags'] = $tags ?: ['Regular'];
        return $row;
    }
}

if (!function_exists('dt_b2b_text_length')) {
    function dt_b2b_text_length(string $text): int
    {
        return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    }
}
