<?php

namespace DTBrand;

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/PhoneNumber.php';

/**
 * CustomerManager — B2B Partner, Wholesale & Retail Identity Engine
 * DT Brand's & Jai Hanuman Tex — Live Production Standard
 */
class CustomerManager
{
    // Deliberately no sample/fallback customer roster here. Every read method
    // returns real rows or nothing at all. A hardcoded roster used to be served
    // whenever the table was empty or unreachable, which put invented names and
    // real-format phone numbers into the admin directory, the WhatsApp
    // broadcast list and the CRM stat cards.
    private static string $customerReadStatus = 'unknown';
    private static string $customerLookupStatus = 'unknown';
    private static string $customerAddressLookupStatus = 'unknown';

    /** Report whether the most recent customer directory read was persisted or unavailable. */
    public static function getReadStatus(): string
    {
        return self::$customerReadStatus;
    }

    /** Report whether the latest targeted customer lookup found a row or failed. */
    public static function getLookupStatus(): string
    {
        return self::$customerLookupStatus;
    }

    /** Report whether the most recent nested address read was confirmed or unavailable. */
    public static function getAddressLookupStatus(): string
    {
        return self::$customerAddressLookupStatus;
    }

    /** Normalize application-facing role aliases to the customers.type ENUM. */
    private static function normalizeAccountType(string $type): ?string
    {
        $type = strtolower(trim($type));
        if ($type === 'customer') {
            return 'retail';
        }
        return in_array($type, ['retail', 'wholesale', 'reseller', 'retailer'], true)
            ? $type
            : null;
    }

    public static function getAll(): array
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            // No database means we know nothing about the customer base. Returning
            // sample people here would put invented names, cities and — worst of
            // all — real-format phone numbers in front of an admin who can click
            // "WhatsApp Connect" and message a stranger.
            self::$customerReadStatus = 'unavailable';
            return [];
        }

        try {
            $stmt = $db->query("
                SELECT `id`, `name`, `business_name`, `phone`, `email`, `type`, `requested_trade_type`, `kyc_status`, `city`, `state`, `tier`,
                       `credit_limit`, `outstanding_balance`, `total_orders`,
                       `lifetime_spend`, `commission_rate`, `gstin`, `pan`,
                       `status`, `created_at`
                FROM `customers`
                ORDER BY `id` ASC
            ");
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            self::$customerReadStatus = 'database';
        } catch (\Throwable $e) {
            error_log('CustomerManager::getAll failed to read customer records: ' . $e->getMessage());
            self::$customerReadStatus = 'query_error';
            return [];
        }

        $result = [];
        foreach (($rows ?: []) as $r) {
            // Blank stays blank. A missing city is not "Surat" and a missing
            // email is not "customer@example.com" — the admin needs to be able
            // to see that a field is empty so they can go and fill it in.
            $result[] = [
                'id'                  => (int)$r['id'],
                'name'                => (string)($r['name'] ?? ''),
                'business_name'       => (string)($r['business_name'] ?? ''),
                'phone'               => (string)($r['phone'] ?? ''),
                'email'               => (string)($r['email'] ?? ''),
                'type'                => (string)($r['type'] ?? 'retail'),
                'requested_trade_type' => (string)($r['requested_trade_type'] ?? ''),
                'kyc_status'          => (string)($r['kyc_status'] ?? 'unverified'),
                'city'                => (string)($r['city'] ?? ''),
                'state'               => (string)($r['state'] ?? ''),
                'tier'                => (string)($r['tier'] ?? ''),
                'gstin'               => (string)($r['gstin'] ?? ''),
                'pan'                 => (string)($r['pan'] ?? ''),
                'credit_limit'        => (float)($r['credit_limit'] ?? 0),
                'outstanding_balance' => (float)($r['outstanding_balance'] ?? 0),
                'total_orders'        => (int)($r['total_orders'] ?? 0),
                'lifetime_spend'      => (float)($r['lifetime_spend'] ?? 0),
                'commission_rate'     => (float)($r['commission_rate'] ?? 0),
                'created_at'          => (string)($r['created_at'] ?? ''),
                'status'              => (string)($r['status'] ?? 'active')
            ];
        }
        return $result;
    }

    public static function getById(int $id): ?array
    {
        self::$customerAddressLookupStatus = 'not_checked';
        if ($id <= 0) {
            self::$customerLookupStatus = 'not_found';
            self::$customerAddressLookupStatus = 'not_applicable';
            return null;
        }

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            self::$customerLookupStatus = 'unavailable';
            self::$customerAddressLookupStatus = 'unavailable';
            return null;
        }

        try {
            // Targeted lookup. This used to filter getAll(), which read every
            // row in the customers table to find one.
            $stmt = $pdo->prepare("
                SELECT `id`, `name`, `business_name`, `phone`, `email`, `type`, `requested_trade_type`, `city`, `state`, `tier`,
                       `credit_limit`, `outstanding_balance`, `total_orders`,
                       `lifetime_spend`, `commission_rate`, `gstin`, `gst_verified`, `pan`, `kyc_status`,
                       `status`, `created_at`
                FROM `customers`
                WHERE `id` = ?
                LIMIT 1
            ");
            $stmt->execute([$id]);
            $r = $stmt->fetch(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('CustomerManager::getById failed to read customer record: ' . $e->getMessage());
            self::$customerLookupStatus = 'query_error';
            return null;
        }

        if (!$r) {
            self::$customerLookupStatus = 'not_found';
            return null;
        }
        self::$customerLookupStatus = 'found';

        $address = null;
        self::$customerAddressLookupStatus = 'unknown';
        try {
            $aStmt = $pdo->prepare("SELECT * FROM addresses WHERE customer_id = ? ORDER BY is_default DESC, id ASC LIMIT 1");
            $aStmt->execute([$id]);
            $address = $aStmt->fetch(\PDO::FETCH_ASSOC);
            self::$customerAddressLookupStatus = 'database';
        } catch (\Throwable $e) {
            error_log('CustomerManager::getById failed to read customer address: ' . $e->getMessage());
            self::$customerAddressLookupStatus = 'query_error';
        }

        return [
            'id'                  => (int)$r['id'],
            'name'                => (string)($r['name'] ?? ''),
            'company_name'        => (string)($r['business_name'] ?: ($r['name'] ?? '')),
            'business_name'       => (string)($r['business_name'] ?: ($r['name'] ?? '')),
            'phone'               => (string)($r['phone'] ?? ''),
            'email'               => (string)($r['email'] ?? ''),
            'type'                => (string)($r['type'] ?? 'retail'),
            'requested_trade_type' => (string)($r['requested_trade_type'] ?? ''),
            'city'                => (string)($address['city'] ?? ($r['city'] ?? '')),
            'state'               => (string)($address['state'] ?? ($r['state'] ?? '')),
            'pincode'             => (string)($address['pincode'] ?? ''),
            'address'             => (string)($address['address_line1'] ?? ''),
            'address_line1'       => (string)($address['address_line1'] ?? ''),
            'address_line2'       => (string)($address['address_line2'] ?? ''),
            'address_type'        => (string)($address['address_type'] ?? ''),
            'address_status'      => self::$customerAddressLookupStatus,
            'tier'                => (string)($r['tier'] ?? ''),
            'gstin'               => (string)($r['gstin'] ?? ''),
            'gst_verified'        => (bool)($r['gst_verified'] ?? false),
            'pan'                 => (string)($r['pan'] ?? ''),
            'kyc_status'          => (string)($r['kyc_status'] ?? 'unverified'),
            'credit_limit'        => (float)($r['credit_limit'] ?? 0),
            'outstanding_balance' => (float)($r['outstanding_balance'] ?? 0),
            'total_orders'        => (int)($r['total_orders'] ?? 0),
            'lifetime_spend'      => (float)($r['lifetime_spend'] ?? 0),
            'commission_rate'     => (float)($r['commission_rate'] ?? 0),
            'created_at'          => (string)($r['created_at'] ?? ''),
            'status'              => (string)($r['status'] ?? 'active')
        ];
    }

    /**
     * Alias for getById for clean API ergonomics
     */
    public static function get(int $id): ?array
    {
        return self::getById($id);
    }

    /**
     * Look up customer by phone number
     */
    public static function getByPhone(string $phone): ?array
    {
        self::$customerAddressLookupStatus = 'not_applicable';
        self::$customerLookupStatus = 'not_found';
        $phoneKey = PhoneNumber::normalizeIndianMobile($phone);
        if ($phoneKey === null) return null;

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            self::$customerLookupStatus = 'unavailable';
            self::$customerAddressLookupStatus = 'unavailable';
            return null;
        }

        try {
            $stmt = $pdo->prepare("
                SELECT `id`, `name`, `phone`, `email`, `type`, `city`, `state`, `tier`,
                       `credit_limit`, `outstanding_balance`, `total_orders`,
                       `lifetime_spend`, `commission_rate`, `gstin`, `pan`,
                       `status`, `created_at`
                FROM `customers`
                WHERE " . PhoneNumber::sqlDigitsExpression('phone') . " LIKE ? OR `phone` = ?
                ORDER BY (CASE WHEN `type` != 'retail' THEN 1 ELSE 0 END) DESC, (CASE WHEN `gstin` IS NOT NULL AND `gstin` != '' THEN 1 ELSE 0 END) DESC, `id` DESC
            ");
            $stmt->execute(['%' . $phoneKey, $phoneKey]);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $r) {
                $storedPhoneKey = PhoneNumber::normalizeIndianMobile((string)($r['phone'] ?? ''));
                if ($storedPhoneKey !== null && hash_equals($phoneKey, $storedPhoneKey) && !empty($r['id'])) {
                    return self::getById((int)$r['id']);
                }
            }
        } catch (\Throwable $e) {
            error_log('CustomerManager::getByPhone failed to read customer record: ' . $e->getMessage());
            self::$customerLookupStatus = 'query_error';
            return null;
        }
        return null;
    }

    public static function getByType(string $type): array
    {
        $all = self::getAll();
        return array_values(array_filter($all, fn($c) => strcasecmp($c['type'], $type) === 0));
    }

    public static function create(array $data): array
    {
        $pdo = Database::getConnection();
        $name = trim($data['name'] ?? '');
        $phone = trim($data['phone'] ?? '');
        $email = trim($data['email'] ?? '');
        $type = self::normalizeAccountType((string)($data['type'] ?? 'retail')) ?? 'retail';
        $tier = trim($data['tier'] ?? ($type === 'wholesale' ? 'Diamond Elite' : ($type === 'reseller' ? 'Gold VIP' : 'Silver Consumer')));
        $city = trim($data['city'] ?? '');
        $state = trim($data['state'] ?? '');
        $businessName = trim((string)($data['business_name'] ?? $data['company_name'] ?? ''));
        $businessNameLength = function_exists('mb_strlen') ? mb_strlen($businessName, 'UTF-8') : strlen($businessName);
        if ($businessNameLength > 150) return ['success' => false, 'message' => 'Business name must be 150 characters or fewer.'];
        $gst = trim($data['gstin'] ?? $data['gst_number'] ?? '');
        $pan = strtoupper(trim((string)($data['pan'] ?? '')));
        $creditLimit = (float)($data['credit_limit'] ?? 0.0);
        $status = trim($data['status'] ?? 'active');
        $status = in_array($status, ['active', 'pending', 'suspended'], true) ? $status : 'active';
        // Retailer is a business pricing role too; all business accounts wait
        // for the same identity review before gaining trade access.
        $requiresTradeReview = in_array($type, ['wholesale', 'retailer', 'reseller'], true);
        if ($requiresTradeReview) $status = 'pending';
        $kycStatus = $requiresTradeReview ? 'pending' : 'unverified';

        // customers.phone is NOT NULL UNIQUE and is the login identity, so a
        // blank one cannot be stored and a blank name leaves an unidentifiable
        // row. Reject before touching the database.
        if ($name === '') {
            return ['success' => false, 'message' => 'A customer name is required.'];
        }
        if ($phone === '') {
            return ['success' => false, 'message' => 'A phone number is required — it is the login identity.'];
        }
        $phoneKey = PhoneNumber::normalizeIndianMobile($phone);
        if ($phoneKey === null) {
            return ['success' => false, 'message' => 'Enter a valid 10-digit Indian mobile number.'];
        }
        $phone = $phoneKey;

        $line1 = trim((string)($data['address'] ?? $data['address_line1'] ?? ''));
        $line2 = trim((string)($data['landmark'] ?? $data['address_line2'] ?? ''));
        $pin = trim((string)($data['postal_code'] ?? $data['pincode'] ?? ''));
        $hasAddressInput = $line1 !== '' || $pin !== '';
        if ($hasAddressInput && ($line1 === '' || $city === '' || $state === '' || !preg_match('/^\d{6}$/', $pin))) {
            return ['success' => false, 'message' => 'Provide address line 1, city, state, and a valid 6-digit PIN code, or leave the address blank.'];
        }

        // Never fall back to a shared literal password. Every account created
        // without one would otherwise be sign-in-able by anyone who has read
        // this file. A random secret means the customer must use the password
        // reset flow, which is the correct path anyway.
        $suppliedPassword = (string)($data['password'] ?? '');
        if ($suppliedPassword === '') {
            $suppliedPassword = bin2hex(random_bytes(18));
        }
        $passwordHash = password_hash($suppliedPassword, PASSWORD_BCRYPT);

        if ($pdo === null || Database::isMockMode()) {
            // Appending to a static array would vanish at the end of the request.
            // Reporting success would tell an admin a customer exists when it does not.
            return ['success' => false, 'message' => 'The customer database is unavailable, so this customer was not created.'];
        }

        try {
            $chk = $pdo->prepare("SELECT phone FROM customers WHERE phone = ? OR " . PhoneNumber::sqlDigitsExpression('phone') . " LIKE ?");
            $chk->execute([$phone, '%' . $phone]);
            foreach ($chk->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $existingPhone) {
                $existingPhoneKey = PhoneNumber::normalizeIndianMobile((string)($existingPhone['phone'] ?? ''));
                if ($existingPhoneKey !== null && hash_equals($phone, $existingPhoneKey)) {
                    return ['success' => false, 'message' => 'Customer with this phone number already exists.'];
                }
            }

            $ownsTransaction = !$pdo->inTransaction();
            if ($ownsTransaction) $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO customers
                (name, business_name, phone, email, password_hash, gstin, pan, type, tier, city, state, credit_limit, status, kyc_status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$name, ($businessName !== '' ? $businessName : null), $phone, $email, $passwordHash, ($gst !== '' ? strtoupper($gst) : null), ($pan !== '' ? $pan : null), $type, $tier, $city, $state, $creditLimit, $status, $kycStatus]);
            $newId = (int)$pdo->lastInsertId();
            if ($newId <= 0) {
                throw new \RuntimeException('Customer insert returned no ID.');
            }

            // The admin create form collects a street address, but customers has
            // no address columns -- an address is a row in `addresses`. Without
            // this the address an admin typed was accepted and dropped. Optional:
            // a customer created from a phone call may not have given one yet.
            if ($hasAddressInput) {
                $addrType = $type === 'retail' ? 'home' : 'warehouse';
                $addr = $pdo->prepare("
                    INSERT INTO addresses
                    (customer_id, recipient_name, phone, address_line1, address_line2,
                     city, state, pincode, address_type, is_default, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
                ");
                $addr->execute([$newId, $name, $phone, $line1, $line2, $city, $state, $pin, $addrType]);
            }

            if ($ownsTransaction) $pdo->commit();
            return ['success' => true, 'id' => $newId, 'message' => 'Customer created successfully!'];
        } catch (\Throwable $e) {
            if (isset($ownsTransaction) && $ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            error_log('CustomerManager::create failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'The customer could not be created. Verify the details and try again.'];
        }
    }

    public static function update(int $id, array $data): array
    {
        if ($id <= 0) return ['success' => false, 'message' => 'Invalid ID'];
        if (array_key_exists('outstanding_balance', $data)) {
            return [
                'success' => false,
                'message' => 'Outstanding balance is ledger-controlled and cannot be edited as a profile field. Record customer payments through the credit receipt action.',
            ];
        }

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            // admin/customers/edit.php only navigates away when this reports
            // success, so reporting success with no database would tell the
            // admin their edits were saved while discarding them.
            return ['success' => false, 'message' => 'The customer database is unavailable, so nothing was saved.'];
        }

        try {
            // Accept the legacy gst_number alias but write to the real gstin column
            if (isset($data['gst_number']) && !isset($data['gstin'])) {
                $data['gstin'] = $data['gst_number'];
            }
            // status and type are ENUMs. Outside strict mode MySQL silently
            // coerces an unknown value to '' while execute() still returns true,
            // which would quietly strip a customer's account type.
            if (isset($data['status']) && !in_array($data['status'], ['active', 'pending', 'suspended'], true)) {
                return ['success' => false, 'message' => 'Status must be active, pending or suspended.'];
            }
            if (isset($data['type'])) {
                $normalizedType = self::normalizeAccountType((string)$data['type']);
                if ($normalizedType === null) {
                    return ['success' => false, 'message' => 'Account type must be retail, wholesale, retailer, or reseller.'];
                }
                $data['type'] = $normalizedType;
            }
            if (isset($data['business_name'])) {
                $businessNameLength = function_exists('mb_strlen') ? mb_strlen(trim((string)$data['business_name']), 'UTF-8') : strlen(trim((string)$data['business_name']));
                if ($businessNameLength > 150) return ['success' => false, 'message' => 'Business name must be 150 characters or fewer.'];
                $data['business_name'] = trim((string)$data['business_name']);
            }
            if (isset($data['gstin'])) {
                if (!is_string($data['gstin'])) return ['success' => false, 'message' => 'Enter a valid 15-character GSTIN.'];
                $data['gstin'] = strtoupper(preg_replace('/\s+/', '', $data['gstin']));
                if ($data['gstin'] !== '' && preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $data['gstin']) !== 1) {
                    return ['success' => false, 'message' => 'Enter a valid 15-character GSTIN.'];
                }
            }
            if (isset($data['pan'])) {
                if (!is_string($data['pan'])) return ['success' => false, 'message' => 'Enter a valid 10-character PAN.'];
                $data['pan'] = strtoupper(preg_replace('/\s+/', '', $data['pan']));
                if ($data['pan'] !== '' && preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $data['pan']) !== 1) {
                    return ['success' => false, 'message' => 'Enter a valid 10-character PAN.'];
                }
            }
            // Phone is the customer's login identity. Keep admin profile edits
            // consistent with create(): accept supported Indian display formats,
            // but persist only the normalized 10-digit mobile number.
            if (array_key_exists('phone', $data)) {
                if (!is_string($data['phone'])) {
                    return ['success' => false, 'message' => 'Enter a valid 10-digit Indian mobile number.'];
                }
                $phoneKey = PhoneNumber::normalizeIndianMobile($data['phone']);
                if ($phoneKey === null) {
                    return ['success' => false, 'message' => 'Enter a valid 10-digit Indian mobile number.'];
                }
                $data['phone'] = $phoneKey;
            }

            $currentStmt = $pdo->prepare("SELECT type, requested_trade_type, status, kyc_status, business_name, gstin, pan FROM customers WHERE id = ? LIMIT 1");
            $currentStmt->execute([$id]);
            $current = $currentStmt->fetch(\PDO::FETCH_ASSOC);
            if (!$current) return ['success' => false, 'message' => 'That customer no longer exists.'];

            $nextType = (string)($data['type'] ?? $current['type'] ?? 'retail');
            $nextStatus = (string)($data['status'] ?? $current['status'] ?? 'active');
            $isRetailerApplication = strtolower((string)($current['type'] ?? '')) === 'retail'
                && strtolower((string)($current['requested_trade_type'] ?? '')) === 'retailer'
                && strtolower($nextType) === 'retail';
            $isTrade = in_array(strtolower($nextType), ['wholesale', 'wholesaler', 'retailer', 'reseller'], true) || $isRetailerApplication;
            $typeChanged = isset($data['type']) && $nextType !== (string)($current['type'] ?? '');
            $activating = $nextStatus === 'active' && strtolower((string)($current['status'] ?? '')) !== 'active';
            if ($isTrade && ($typeChanged || $activating) && strtolower((string)($current['kyc_status'] ?? 'unverified')) !== 'verified') {
                return ['success' => false, 'message' => 'Verify trade KYC before changing this account to an active wholesale or reseller account.'];
            }

            $currentBusinessName = trim((string)($current['business_name'] ?? ''));
            $currentGstin = strtoupper(preg_replace('/\s+/', '', (string)($current['gstin'] ?? '')));
            $currentPan = strtoupper(preg_replace('/\s+/', '', (string)($current['pan'] ?? '')));
            $nextGstin = isset($data['gstin']) ? (string)$data['gstin'] : $currentGstin;
            $nextPan = isset($data['pan']) ? (string)$data['pan'] : $currentPan;
            $businessNameChanged = isset($data['business_name']) && $currentBusinessName !== (string)$data['business_name'];
            $gstinChanged = isset($data['gstin']) && $currentGstin !== $nextGstin;
            $panChanged = isset($data['pan']) && $currentPan !== $nextPan;
            $tradeIdentityChanged = $businessNameChanged || $gstinChanged || $panChanged;
            if ($isTrade && ($gstinChanged || $panChanged) && $nextGstin === '' && $nextPan === '') {
                return ['success' => false, 'message' => 'A trade account must keep a valid GSTIN or PAN.'];
            }
            if ($isTrade && !$isRetailerApplication && $tradeIdentityChanged && strtolower($nextStatus) !== 'suspended') {
                // A changed legal identity requires a new review. Force pending
                // even if an admin form submitted the prior active status too.
                $data['status'] = 'pending';
            }

            $fields = [];
            $params = [];
            if (isset($data['type']) && strtolower((string)$data['type']) !== 'retail') {
                $fields[] = "`requested_trade_type` = NULL";
            }
            if ($isTrade && $tradeIdentityChanged) {
                $fields[] = "`kyc_status` = 'pending'";
                if ($gstinChanged) $fields[] = "`gst_verified` = 0";
            }
            foreach (['name', 'business_name', 'phone', 'email', 'gstin', 'pan', 'type', 'tier', 'city', 'state', 'credit_limit', 'commission_rate', 'status'] as $f) {
                if (isset($data[$f])) {
                    $fields[] = "`{$f}` = ?";
                    $params[] = $data[$f];
                }
            }
            if (empty($fields)) {
                return ['success' => false, 'message' => 'There was nothing to update.'];
            }

            $params[] = $id;
            $stmt = $pdo->prepare("UPDATE customers SET " . implode(', ', $fields) . " WHERE id = ?");
            $stmt->execute($params);

            // rowCount() is 0 both when no such customer exists and when the
            // submitted values already matched. Only the second is a success.
            if ($stmt->rowCount() === 0) {
                $chk = $pdo->prepare("SELECT id FROM customers WHERE id = ? LIMIT 1");
                $chk->execute([$id]);
                if (!$chk->fetch()) {
                    return ['success' => false, 'message' => 'That customer no longer exists.'];
                }
            }
            $message = 'Customer updated successfully!';
            if ($isTrade && $tradeIdentityChanged) {
                $message = $isRetailerApplication
                    ? 'Retailer application identity changed. KYC review is pending; existing retail access remains active.'
                    : 'Trade identity changed. KYC review is pending and trade access is paused until approval.';
                if ($gstinChanged) $message .= ' GSTIN administrator verification was cleared.';
            }
            return ['success' => true, 'id' => $id, 'message' => $message];
        } catch (\Throwable $e) {
            error_log('CustomerManager::update failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'The customer could not be updated. Verify the details and try again.'];
        }
    }

    public static function delete(int $id, ?string &$failureReason = null): bool
    {
        $failureReason = null;
        if ($id <= 0) {
            $failureReason = 'invalid_customer';
            return false;
        }

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            $failureReason = 'storage_unavailable';
            return false;
        }

        $ownsTransaction = !$pdo->inTransaction();
        try {
            if ($ownsTransaction) $pdo->beginTransaction();
            $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
            $customerLock = $driver === 'mysql' ? ' FOR UPDATE' : '';
            $customerCheck = $pdo->prepare('SELECT id FROM customers WHERE id = ? LIMIT 1' . $customerLock);
            $customerCheck->execute([$id]);
            if (!$customerCheck->fetchColumn()) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                $failureReason = 'not_found';
                return false;
            }

            // Keep historical commerce and financial records tied to a stable
            // customer identity. Orders have no customer foreign key, so a
            // delete must not orphan them or cascade away wallet ledgers.
            $protectedHistoryChecks = [
                ['SELECT 1 FROM orders WHERE customer_id = ? LIMIT 1', [$id]],
                ['SELECT 1 FROM order_returns WHERE customer_id = ? LIMIT 1', [$id]],
                ['SELECT 1 FROM wallet_transactions WHERE customer_id = ? LIMIT 1', [$id]],
                ['SELECT 1 FROM wallets WHERE customer_id = ? AND (COALESCE(balance, 0) <> 0 OR COALESCE(pending_payout, 0) <> 0 OR COALESCE(lifetime_earned, 0) <> 0) LIMIT 1', [$id]],
            ];
            if ($driver === 'sqlite') {
                $receiptTableCheck = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
                $receiptTableCheck->execute(['customer_credit_receipts']);
            } else {
                $receiptTableCheck = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
                $receiptTableCheck->execute(['customer_credit_receipts']);
            }
            if ($receiptTableCheck->fetchColumn()) {
                $protectedHistoryChecks[] = ['SELECT 1 FROM customer_credit_receipts WHERE customer_id = ? LIMIT 1', [$id]];
            }
            foreach ($protectedHistoryChecks as [$sql, $params]) {
                $history = $pdo->prepare($sql);
                $history->execute($params);
                if ($history->fetchColumn()) {
                    if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                    $failureReason = 'protected_history';
                    return false;
                }
            }

            // Delete associated addresses first to keep the foreign keys clean
            // even if CASCADE is not configured on the schema.
            $delAddr = $pdo->prepare("DELETE FROM addresses WHERE customer_id = ?");
            $delAddr->execute([$id]);

            $stmt = $pdo->prepare("DELETE FROM customers WHERE id = ?");
            $stmt->execute([$id]);
            // execute() is true for a statement that matched nothing, so a
            // delete of a non-existent id would otherwise look like it worked.
            if ($stmt->rowCount() <= 0) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                $failureReason = 'not_found';
                return false;
            }
            if ($ownsTransaction) $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            $failureReason = 'storage_error';
            error_log('CustomerManager::delete failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Flip a customer account between active / pending / suspended.
     *
     * This is the switch that grants trade pricing: a wholesale, retailer or reseller
     * signup is parked at 'pending' by Auth::register, and only becomes able to
     * sign in and buy at mill rates once it is 'active'. So it must not report
     * success unless a row really changed.
     *
     * customers.status is an ENUM, and MySQL outside strict mode silently
     * coerces an unknown value to '' while execute() still returns true — which
     * would blank the status and read back as a successful approval. Hence the
     * whitelist.
     */
    public static function updateStatus(int $id, string $status): bool
    {
        if ($id <= 0) return false;

        $status = strtolower(trim($status));
        if (!in_array($status, ['active', 'pending', 'suspended'], true)) {
            return false;
        }

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            // No database means nothing was stored. Saying otherwise would let
            // an admin believe a trade account had been approved.
            return false;
        }

        try {
            if ($status === 'active') {
                $review = $pdo->prepare("SELECT type, requested_trade_type, kyc_status FROM customers WHERE id = ? LIMIT 1");
                $review->execute([$id]);
                $row = $review->fetch(\PDO::FETCH_ASSOC);
                if (!$row) return false;
                $isRetailerApplication = strtolower((string)($row['type'] ?? '')) === 'retail'
                    && strtolower((string)($row['requested_trade_type'] ?? '')) === 'retailer';
                if ($isRetailerApplication) return false; // Only the audited application approval may promote this account.
                if (in_array(strtolower((string)($row['type'] ?? '')), ['wholesale', 'retailer', 'reseller'], true)
                    && strtolower((string)($row['kyc_status'] ?? 'unverified')) !== 'verified') {
                    return false;
                }
            }
            $stmt = $pdo->prepare("UPDATE customers SET status = ? WHERE id = ?");
            $stmt->execute([$status, $id]);
            if ($stmt->rowCount() > 0) {
                return true;
            }
            // rowCount() is 0 both for "no such customer" and for "already had
            // this status". Only the second is a success.
            $check = $pdo->prepare("SELECT status FROM customers WHERE id = ? LIMIT 1");
            $check->execute([$id]);
            $current = $check->fetchColumn();
            return $current !== false && strtolower((string)$current) === $status;
        } catch (\Exception $e) {
            return false;
        }
    }

    public static function updateType(int $id, string $type): bool
    {
        if ($id <= 0) return false;

        $type = self::normalizeAccountType($type) ?? '';
        if ($type === '') {
            return false;
        }

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            return false;
        }

        try {
            if (in_array($type, ['wholesale', 'retailer', 'reseller'], true)) {
                $review = $pdo->prepare("SELECT type, kyc_status FROM customers WHERE id = ? LIMIT 1");
                $review->execute([$id]);
                $row = $review->fetch(\PDO::FETCH_ASSOC);
                if (!$row) return false;
                if (strtolower((string)($row['type'] ?? '')) !== $type
                    && strtolower((string)($row['kyc_status'] ?? 'unverified')) !== 'verified') {
                    return false;
                }
            }
            $typeSql = $type === 'retail'
                ? "UPDATE customers SET type = ? WHERE id = ?"
                : "UPDATE customers SET type = ?, requested_trade_type = NULL WHERE id = ?";
            $stmt = $pdo->prepare($typeSql);
            $stmt->execute([$type, $id]);
            if ($stmt->rowCount() > 0) return true;

            $chk = $pdo->prepare("SELECT type FROM customers WHERE id = ? LIMIT 1");
            $chk->execute([$id]);
            $current = $chk->fetchColumn();
            return $current !== false && strtolower((string)$current) === $type;
        } catch (\Exception $e) {
            return false;
        }
    }

    /** Approve a retail customer's explicitly requested retailer role after KYC review. */
    public static function approveRetailerApplication(int $id): bool
    {
        if ($id <= 0) return false;
        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) return false;

        try {
            $stmt = $pdo->prepare("UPDATE customers
                SET type = 'retailer', requested_trade_type = NULL, status = 'active'
                WHERE id = ? AND type = 'retail' AND requested_trade_type = 'retailer' AND kyc_status = 'verified'");
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 1) return true;

            $check = $pdo->prepare("SELECT type, requested_trade_type, status, kyc_status FROM customers WHERE id = ? LIMIT 1");
            $check->execute([$id]);
            $row = $check->fetch(\PDO::FETCH_ASSOC);
            return $row && strtolower((string)$row['type']) === 'retailer'
                && ($row['requested_trade_type'] ?? null) === null
                && strtolower((string)$row['status']) === 'active'
                && strtolower((string)$row['kyc_status']) === 'verified';
        } catch (\Throwable $e) {
            error_log('Retailer application approval failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function updateKycStatus(int $id, string $status): bool
    {
        if ($id <= 0) return false;
        $status = strtolower(trim($status));
        if (!in_array($status, ['unverified', 'pending', 'verified', 'rejected'], true)) return false;

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) return false;
        try {
            if ($status === 'verified' && self::getKycVerificationBlockReason($id) !== null) return false;
            $lookup = $pdo->prepare("SELECT type, requested_trade_type, status, gstin FROM customers WHERE id = ? LIMIT 1");
            $lookup->execute([$id]);
            $customer = $lookup->fetch(\PDO::FETCH_ASSOC);
            if (!$customer) return false;
            $isTrade = in_array(strtolower((string)($customer['type'] ?? '')), ['wholesale', 'retailer', 'reseller'], true);
            $isRetailerApplication = strtolower((string)($customer['type'] ?? '')) === 'retail'
                && strtolower((string)($customer['requested_trade_type'] ?? '')) === 'retailer';
            // A previously active trade account must not keep trade access after
            // an administrator withdraws or rejects its KYC verification.
            $nextAccountStatus = (string)$customer['status'];
            if ($isTrade && $status !== 'verified' && $nextAccountStatus === 'active') {
                $nextAccountStatus = $status === 'rejected' ? 'suspended' : 'pending';
            }
            $gstin = strtoupper(preg_replace('/\\s+/', '', (string)($customer['gstin'] ?? '')));
            $gstVerified = $status === 'verified' && ($isTrade || $isRetailerApplication)
                && preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin) === 1 ? 1 : 0;
            $clearRejectedRetailerRequest = $isRetailerApplication && $status === 'rejected';
            $updateSql = $clearRejectedRetailerRequest
                ? "UPDATE customers SET kyc_status = ?, status = ?, gst_verified = ?, requested_trade_type = NULL WHERE id = ?"
                : "UPDATE customers SET kyc_status = ?, status = ?, gst_verified = ? WHERE id = ?";
            $stmt = $pdo->prepare($updateSql);
            $stmt->execute([$status, $nextAccountStatus, $gstVerified, $id]);
            if ($stmt->rowCount() > 0) return true;
            $check = $pdo->prepare("SELECT kyc_status, status, gst_verified FROM customers WHERE id = ? LIMIT 1");
            $check->execute([$id]);
            $saved = $check->fetch(\PDO::FETCH_ASSOC);
            return $saved && strtolower((string)$saved['kyc_status']) === $status
                && strtolower((string)$saved['status']) === $nextAccountStatus
                && (int)($saved['gst_verified'] ?? 0) === $gstVerified;
        } catch (\Throwable $e) {
            error_log('Customer KYC status update failed: ' . $e->getMessage());
            return false;
        }
    }

    /** Return why a business account cannot yet be marked KYC-verified. */
    public static function getKycVerificationBlockReason(int $id): ?string
    {
        if ($id <= 0) return 'Invalid customer ID.';
        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) return 'Customer database is unavailable.';
        try {
            $stmt = $pdo->prepare("SELECT type, requested_trade_type, gstin, pan FROM customers WHERE id = ? LIMIT 1");
            $stmt->execute([$id]);
            $customer = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$customer) return 'Customer not found.';
            $isTrade = in_array(strtolower((string)($customer['type'] ?? '')), ['wholesale', 'retailer', 'reseller'], true);
            $isRetailerApplication = strtolower((string)($customer['type'] ?? '')) === 'retail'
                && strtolower((string)($customer['requested_trade_type'] ?? '')) === 'retailer';
            if (!$isTrade && !$isRetailerApplication) return null;
            $gstin = strtoupper(preg_replace('/\s+/', '', (string)($customer['gstin'] ?? '')));
            $pan = strtoupper(preg_replace('/\s+/', '', (string)($customer['pan'] ?? '')));
            if ($gstin === '' && $pan === '') return 'Add a GSTIN or PAN before marking trade KYC verified.';
            if ($gstin !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin)) {
                return 'Correct the invalid GSTIN before marking trade KYC verified.';
            }
            if ($pan !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) {
                return 'Correct the invalid PAN before marking trade KYC verified.';
            }
            return null;
        } catch (\Throwable $e) {
            error_log('Trade KYC identifier check failed: ' . $e->getMessage());
            return 'Business identity could not be checked. Please try again.';
        }
    }

    public static function updateCreditLimit(int $id, float $creditLimit): bool
    {
        if ($id <= 0) return false;

        // A credit limit is how much stock a wholesale buyer may take before
        // paying. Silently failing to store it, then reporting success, would
        // let an admin believe they had extended credit that no order check
        // will ever see.
        if (!is_finite($creditLimit) || $creditLimit < 0 || $creditLimit > 9999999999.99) return false;

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            return false;
        }

        try {
            $stmt = $pdo->prepare("UPDATE customers SET credit_limit = ? WHERE id = ?");
            $stmt->execute([$creditLimit, $id]);
            if ($stmt->rowCount() > 0) return true;

            // Unchanged value on an existing customer is still a success;
            // a missing customer is not.
            $chk = $pdo->prepare("SELECT id FROM customers WHERE id = ? LIMIT 1");
            $chk->execute([$id]);
            return (bool)$chk->fetch();
        } catch (\Exception $e) {
            return false;
        }
    }

    public static function getStats(?array $customers = null): array
    {
        $all = $customers ?? self::getAll();
        $totalWholesale = 0;
        $totalResellers = 0;
        $totalRetail = 0;
        $totalCreditExtended = 0;
        $totalOutstanding = 0;

        foreach ($all as $c) {
            if ($c['type'] === 'wholesale') $totalWholesale++;
            elseif ($c['type'] === 'reseller') $totalResellers++;
            else $totalRetail++;

            $totalCreditExtended += (float)($c['credit_limit'] ?? 0);
            $totalOutstanding += (float)($c['outstanding_balance'] ?? 0);
        }

        return [
            'total_customers' => count($all),
            'wholesale_count' => $totalWholesale,
            'reseller_count' => $totalResellers,
            'retail_count' => $totalRetail,
            'credit_extended' => $totalCreditExtended,
            'outstanding_balance' => $totalOutstanding
        ];
    }
}


