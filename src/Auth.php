<?php

namespace DTBrand;

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/PhoneNumber.php';
require_once __DIR__ . '/MailService.php';
require_once __DIR__ . '/../config/session.php';

/**
 * Auth — Enterprise Customer & Admin Authentication Engine
 * DT Brand's & Jai Hanuman Tex — Live Production Standard
 */
class Auth
{
    private const CUSTOMER_SESSION_FINGERPRINT_KEY = 'customer_credential_fingerprint';

    /**
     * Start secure session if not already active
     */
    public static function initSession(): void
    {
        dt_session_start();
        require_once __DIR__ . '/PublicMaintenanceGate.php';
        PublicMaintenanceGate::enforce();
    }

    /** Validate lengths against the UI policy and bcrypt's 72-byte input limit. */
    private static function passwordLengthError(string $password): ?array
    {
        if (function_exists('mb_strlen')) {
            $characters = mb_strlen($password, 'UTF-8');
        } else {
            $characters = preg_match_all('/./us', $password, $unusedMatches);
            if ($characters === false) $characters = strlen($password);
        }
        if ($characters < 6) {
            return ['success' => false, 'error' => 'password_too_short', 'message' => 'Password must be at least 6 characters.'];
        }
        if (strlen($password) > 72) {
            return ['success' => false, 'error' => 'password_too_long', 'message' => 'Password must be no more than 72 UTF-8 bytes for secure hashing.'];
        }
        return null;
    }

    /** Convert scalar form values safely; arrays/objects are never stringified into data. */
    private static function registrationString($value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }

    /** Replace the customer session after authentication and bind it to the current password hash. */
    private static function establishCustomerSession(array $user, string $passwordHash): ?array
    {
        try {
            $rotated = session_status() === PHP_SESSION_ACTIVE && session_regenerate_id(true);
        } catch (\Throwable $error) {
            $rotated = false;
        }
        if (!$rotated) {
            error_log('Customer session ID rotation failed.');
            return ['success' => false, 'message' => 'A secure session could not be started. Please sign in again.'];
        }
        $_SESSION['user'] = $user;
        $_SESSION[self::CUSTOMER_SESSION_FINGERPRINT_KEY] = hash('sha256', $passwordHash);
        $_SESSION['user_type'] = (string)($user['type'] ?? 'retail');
        return null;
    }

    /** Confirm a live customer row still has the credential that created this session. */
    public static function customerSessionCredentialMatches(array $user, string $passwordHash): bool
    {
        $sessionUser = $_SESSION['user'] ?? null;
        $expectedFingerprint = $_SESSION[self::CUSTOMER_SESSION_FINGERPRINT_KEY] ?? '';
        if (!is_array($sessionUser)
            || (int)($sessionUser['id'] ?? 0) <= 0
            || (int)($sessionUser['id'] ?? 0) !== (int)($user['id'] ?? 0)
            || !is_string($expectedFingerprint)
            || !preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint)
            || $passwordHash === '') {
            return false;
        }
        return hash_equals($expectedFingerprint, hash('sha256', $passwordHash));
    }

    /**
     * Register a new customer
     */
    public static function register(array $data): array
    {
        self::initSession();

        foreach (['name', 'phone', 'email', 'password', 'type', 'city', 'state', 'business_name', 'company_name', 'gstin', 'pan'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null && !is_scalar($data[$field])) {
                return ['success' => false, 'error' => 'invalid_field', 'message' => 'Registration fields must contain single text values.'];
            }
        }

        $name = self::registrationString($data['name'] ?? '');
        $phone = self::registrationString($data['phone'] ?? '');
        $email = self::registrationString($data['email'] ?? '');
        $password = is_scalar($data['password'] ?? null) ? (string)$data['password'] : '';
        
        $rawType = strtolower(self::registrationString($data['type'] ?? ''));
        if ($rawType === 'wholesaler') $rawType = 'wholesale';
        if ($rawType === 'customer' || $rawType === '') $rawType = 'retail';
        $requestedType = in_array($rawType, ['retail', 'wholesale', 'reseller', 'retailer'], true) ? $rawType : 'retail';
        $city = self::registrationString($data['city'] ?? '');
        $state = self::registrationString($data['state'] ?? '');
        $businessName = self::registrationString($data['business_name'] ?? $data['company_name'] ?? '');
        $gstin = strtoupper(preg_replace('/\s+/', '', self::registrationString($data['gstin'] ?? '')));
        $pan = strtoupper(preg_replace('/\s+/', '', self::registrationString($data['pan'] ?? '')));
        $isBusinessAccount = in_array($requestedType, ['wholesale', 'retailer', 'reseller'], true);

        if ($isBusinessAccount) {
            if ($businessName === '') {
                return ['success' => false, 'message' => 'Business name is required for a trade account.'];
            }
            $businessNameLength = function_exists('mb_strlen') ? mb_strlen($businessName, 'UTF-8') : strlen($businessName);
            if ($businessNameLength > 150) {
                return ['success' => false, 'message' => 'Business name must be 150 characters or fewer.'];
            }
            if ($gstin === '' && $pan === '') {
                return ['success' => false, 'message' => 'Provide a GSTIN or PAN so the business identity can be reviewed.'];
            }
            if ($gstin !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin)) {
                return ['success' => false, 'message' => 'Enter a valid 15-character GSTIN.'];
            }
            if ($pan !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) {
                return ['success' => false, 'message' => 'Enter a valid 10-character PAN.'];
            }
        }

        if (empty($phone) || empty($password)) {
            return ['success' => false, 'message' => 'Phone number and password are required.'];
        }

        if (empty($name)) {
            return ['success' => false, 'error' => 'name_required', 'message' => 'Full name is required.'];
        }
        $nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
        if ($nameLength > 150) {
            return ['success' => false, 'error' => 'name_too_long', 'message' => 'Full name must be 150 characters or fewer.'];
        }
        $normalizedPhone = PhoneNumber::normalizeIndianMobile($phone);
        if ($normalizedPhone === null) {
            return ['success' => false, 'error' => 'invalid_phone', 'message' => 'Enter a valid 10-digit Indian mobile number.'];
        }
        $phone = $normalizedPhone;
        if ($email !== '') {
            $emailLength = function_exists('mb_strlen') ? mb_strlen($email, 'UTF-8') : strlen($email);
            if ($emailLength > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                return ['success' => false, 'error' => 'invalid_email', 'message' => 'Enter a valid email address of 150 characters or fewer.'];
            }
        }
        if (strlen($city) > 100 || strlen($state) > 100) {
            return ['success' => false, 'error' => 'location_too_long', 'message' => 'City and state must be 100 characters or fewer.'];
        }

        $passwordError = self::passwordLengthError($password);
        if ($passwordError !== null) return $passwordError;

        $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $pdo = Database::getConnection();

        $findExistingRegistration = static function (\PDO $connection, string $phoneKey, string $emailAddress): ?array {
            $phoneDigitsSql = PhoneNumber::sqlDigitsExpression('phone');
            $stmt = $connection->prepare("SELECT id, name, phone, email, password_hash, type, status, city, state, tier, kyc_status, gstin FROM customers WHERE {$phoneDigitsSql} LIKE ? OR (email = ? AND email != '') ORDER BY id DESC");
            $stmt->execute(['%' . $phoneKey, $emailAddress]);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $candidate) {
                $candidatePhone = PhoneNumber::normalizeIndianMobile((string)($candidate['phone'] ?? ''));
                $samePhone = $candidatePhone !== null && hash_equals($phoneKey, $candidatePhone);
                $sameEmail = $emailAddress !== '' && strcasecmp((string)($candidate['email'] ?? ''), $emailAddress) === 0;
                if ($samePhone || $sameEmail) return $candidate;
            }
            return null;
        };

        $grantType = $requestedType;
        $requiresApproval = in_array($grantType, ['wholesale', 'retailer', 'reseller'], true);
        $grantStatus = $requiresApproval ? 'pending' : 'active';

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                // Candidate SQL may find legacy formats by suffix; the PHP
                // comparison confirms their complete normalized phone first.
                $existing = $findExistingRegistration($pdo, $phone, $email);

                if ($existing) {
                    if (!empty($existing['password_hash'])) {
                        // If password matches the existing account, sign in without privilege self-escalation
                        if (password_verify($password, $existing['password_hash'])) {
                            $existingStatus = strtolower((string)($existing['status'] ?? 'active'));
                            $existingIsBusiness = in_array(strtolower((string)($existing['type'] ?? '')), ['wholesale', 'retailer', 'reseller'], true);
                            if ($existingIsBusiness && strtolower((string)($existing['kyc_status'] ?? 'unverified')) !== 'verified') {
                                if ($existingStatus !== 'pending') {
                                    return ['success' => false, 'already_registered' => true, 'message' => 'This trade account is not KYC-approved. Please contact support.'];
                                }
                                return ['success' => true, 'pending_approval' => true, 'already_registered' => true, 'message' => 'Your trade account application is awaiting admin approval.'];
                            }
                            if (!in_array($existingStatus, ['active', ''], true)) {
                                return ['success' => false, 'already_registered' => true, 'message' => 'This account is not active. Please contact support.'];
                            }
                            $customerId = (int)$existing['id'];
                            $effectiveType = !empty($existing['type']) ? $existing['type'] : $grantType;
                            try {
                                $updCity = ($city !== '') ? $city : ($existing['city'] ?? null);
                                $updState = ($state !== '') ? $state : ($existing['state'] ?? null);
                                $upd = $pdo->prepare("UPDATE customers SET city = ?, state = ?, last_login = NOW() WHERE id = ?");
                                $upd->execute([$updCity, $updState, $customerId]);
                            } catch (\Throwable $ex) {}

                            $user = [
                                'id' => $customerId,
                                'name' => !empty($existing['name']) ? $existing['name'] : $name,
                                'phone' => !empty($existing['phone']) ? $existing['phone'] : $phone,
                                'email' => !empty($existing['email']) ? $existing['email'] : $email,
                                'type' => $effectiveType,
                                'tier' => $existing['tier'] ?? 'Standard',
                                'city' => !empty($city) ? $city : ($existing['city'] ?? ''),
                                'state' => !empty($state) ? $state : ($existing['state'] ?? ''),
                                'gstin' => $existing['gstin'] ?? '',
                                'kyc_status' => $existing['kyc_status'] ?? 'unverified',
                                'status' => 'active'
                            ];

                            $failure = self::establishCustomerSession($user, (string)$existing['password_hash']);
                            if ($failure !== null) return $failure;

                            return [
                                'success' => true,
                                'message' => 'Welcome back! You have successfully signed in to your DT Brand\'s account.',
                                'user' => $user,
                                'already_registered' => true
                            ];
                        }

                        return [
                            'success' => false,
                            'already_registered' => true,
                            'message' => 'An account with this phone or email already exists. Please sign in with your password, or use Forgot Password.'
                        ];
                    }

                    // Guest-order records require verified ownership before account activation.
                    return ['success' => false, 'already_registered' => true, 'message' => 'A guest record already exists for these details. Please contact support to verify ownership before creating an account.'];
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO customers (name, business_name, phone, email, password_hash, type, city, state, gstin, pan, status, kyc_status, created_at, last_login)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NULL)
                    ");
                    $stmt->execute([$name, ($businessName !== '' ? $businessName : null), $phone, ($email !== '' ? $email : null), $passwordHash, $grantType, $city, $state, ($gstin !== '' ? $gstin : null), ($pan !== '' ? $pan : null), $grantStatus, $requiresApproval ? 'pending' : 'unverified']);
                    $customerId = (int)$pdo->lastInsertId();
                }

                if ($requiresApproval) {
                    return ['success' => true, 'pending_approval' => true, 'message' => 'Your trade account application was received. Sign-in and trade pricing will be available after admin approval.'];
                }

                $user = [
                    'id' => $customerId,
                    'name' => $name,
                    'phone' => $phone,
                    'email' => $email,
                    'type' => $grantType,
                    'tier' => 'Standard',
                    'city' => $city,
                    'state' => $state,
                    'status' => 'active'
                ];

                $failure = self::establishCustomerSession($user, $passwordHash);
                if ($failure !== null) return $failure;

                return ['success' => true, 'message' => 'Registration successful! Welcome to DT Brand\'s.', 'user' => $user];
            } catch (\Throwable $e) {
                error_log('DT register failed: ' . $e->getMessage());
                // If it was a duplicate key error, try one more time to auto-login if password matches
                if (strpos($e->getMessage(), 'Duplicate entry') !== false || strpos($e->getMessage(), 'UNIQUE constraint failed') !== false) {
                    try {
                        $dupRow = $findExistingRegistration($pdo, $phone, $email);
                        if ($dupRow && !empty($dupRow['password_hash']) && password_verify($password, $dupRow['password_hash']) && strtolower((string)($dupRow['status'] ?? 'active')) === 'pending' && in_array(strtolower((string)($dupRow['type'] ?? '')), ['wholesale', 'retailer', 'reseller'], true)) {
                            return ['success' => true, 'pending_approval' => true, 'already_registered' => true, 'message' => 'Your trade account application is awaiting admin approval.'];
                        }
                        if ($dupRow && !empty($dupRow['password_hash']) && password_verify($password, $dupRow['password_hash']) && in_array(strtolower((string)($dupRow['status'] ?? 'active')), ['active', ''], true)
                            && (!in_array(strtolower((string)($dupRow['type'] ?? 'retail')), ['wholesale', 'retailer', 'reseller'], true) || strtolower((string)($dupRow['kyc_status'] ?? 'unverified')) === 'verified')) {
                            $user = [
                                'id' => (int)$dupRow['id'],
                                'name' => $dupRow['name'] ?? $name,
                                'phone' => $dupRow['phone'] ?? $phone,
                                'email' => $dupRow['email'] ?? $email,
                                'type' => $dupRow['type'] ?? $grantType,
                                'tier' => $dupRow['tier'] ?? 'Standard',
                                'city' => $dupRow['city'] ?? $city,
                                'state' => $dupRow['state'] ?? $state,
                                'status' => 'active'
                            ];
                            $failure = self::establishCustomerSession($user, (string)$dupRow['password_hash']);
                            if ($failure !== null) return $failure;
                            return ['success' => true, 'message' => 'Welcome back! You are logged in.', 'user' => $user, 'already_registered' => true];
                        }
                    } catch (\Throwable $ex) {}
                    return ['success' => false, 'already_registered' => true, 'message' => 'An account with this phone already exists. Please sign in instead.'];
                }
                return ['success' => false, 'message' => 'Your account could not be created right now. Please verify your details or message us on WhatsApp.'];
            }
        }

        // Section 49: Production must fail closed when database/auth services fail.
        // Do NOT create fake/synthetic active users as a production fallback.
        return ['success' => false, 'message' => 'Registration is temporarily unavailable. Please try again shortly.'];
    }

    /**
     * Authenticate Customer or Partner Login
     */
    public static function login(string $identity, string $password): array
    {
        self::initSession();

        $identity = trim($identity);
        if (empty($identity) || empty($password)) {
            return ['success' => false, 'message' => 'Phone/email and password are required.'];
        }

        require_once __DIR__ . '/RateLimiter.php';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $rateKey = $ip . ':' . strtolower($identity);
        $rateCheck = \RateLimiter::check('login', $rateKey, 5, 15);
        if (!$rateCheck['allowed']) {
            if (($rateCheck['error'] ?? '') === 'storage_unavailable') {
                return ['success' => false, 'message' => 'Sign-in is temporarily unavailable because request security checks could not be completed.'];
            }
            return [
                'success' => false,
                'rate_limited' => true,
                'retry_after' => $rateCheck['retry_after'],
                'message' => "Too many failed login attempts. Please try again in {$rateCheck['retry_after']} minute(s)."
            ];
        }

        $pdo = Database::getConnection();
        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $phoneKey = PhoneNumber::normalizeIndianMobile($identity);
                $isEmailIdentity = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
                $identityClauses = [];
                $identityParams = [];
                if ($isEmailIdentity) {
                    $identityClauses[] = 'email = ?';
                    $identityParams[] = $identity;
                }
                if ($phoneKey !== null) {
                    $identityClauses[] = PhoneNumber::sqlDigitsExpression('phone') . ' LIKE ?';
                    $identityParams[] = '%' . $phoneKey;
                }

                $customer = null;
                if ($identityClauses !== []) {
                    $stmt = $pdo->prepare("
                        SELECT * FROM customers
                        WHERE (" . implode(' OR ', $identityClauses) . ")
                          AND (status = 'active' OR status IS NULL OR status = '')
                          AND (COALESCE(type, 'retail') NOT IN ('wholesale', 'retailer', 'reseller') OR kyc_status = 'verified')
                        ORDER BY id DESC
                    ");
                    $stmt->execute($identityParams);
                    foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $candidate) {
                        $emailMatches = $isEmailIdentity && strcasecmp((string)($candidate['email'] ?? ''), $identity) === 0;
                        $candidatePhone = PhoneNumber::normalizeIndianMobile((string)($candidate['phone'] ?? ''));
                        $phoneMatches = $phoneKey !== null && $candidatePhone !== null && hash_equals($phoneKey, $candidatePhone);
                        if ($emailMatches || $phoneMatches) {
                            $customer = $candidate;
                            break;
                        }
                    }
                }

                if ($customer) {
                    $hash = $customer['password_hash'] ?? '';
                    // Section 49: Prevent account enumeration by using uniform error message
                    if (empty($hash)) {
                        return ['success' => false, 'message' => 'Invalid phone/email or password. Please try again.'];
                    }
                    $passwordValid = password_verify($password, $hash);

                    if ($passwordValid) {
                        $user = [
                            'id' => (int)$customer['id'],
                            'name' => $customer['name'],
                            'phone' => $customer['phone'],
                            'email' => $customer['email'] ?? '',
                            'type' => $customer['type'] ?? 'retail',
                            'tier' => $customer['tier'] ?? 'Standard',
                            'city' => $customer['city'] ?? '',
                            'state' => $customer['state'] ?? '',
                            'gstin' => $customer['gstin'] ?? '',
                            'kyc_status' => $customer['kyc_status'] ?? 'unverified',
                            'credit_limit' => (float)($customer['credit_limit'] ?? 0),
                            'outstanding_balance' => (float)($customer['outstanding_balance'] ?? 0),
                            'status' => $customer['status'] ?? 'active'
                        ];

                        $failure = self::establishCustomerSession($user, (string)$hash);
                        if ($failure !== null) return $failure;

                        \RateLimiter::clear('login', $rateKey);

                        try {
                            $pdo->prepare("UPDATE customers SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
                        } catch (\Exception $ex) {
                        }

                        return ['success' => true, 'message' => 'Login successful! Welcome back, ' . htmlspecialchars($user['name']) . '.', 'user' => $user];
                    }
                }

                return ['success' => false, 'message' => 'Invalid phone/email or password. Please try again.'];
            } catch (\Exception $e) {
                error_log('DT login failed: ' . $e->getMessage());
                return ['success' => false, 'message' => 'Sign-in is temporarily unavailable. Please try again shortly.'];
            }
        }

        // Database unreachable — customer accounts cannot be verified offline, so
        // do not fabricate a session. Fail closed rather than granting a privileged
        // demo account to anyone with a 6-character password.
        return ['success' => false, 'message' => 'Login is temporarily unavailable. Please try again shortly.'];
    }

    /**
     * Admin Staff Authentication
     */
    public static function adminLogin(string $email, string $password): array
    {
        self::initSession();

        $email = strtolower(trim($email));
        if ($email === '' || $password === '') {
            self::recordAdminLoginAttempt($email, false, null, 'user_not_found');
            return ['success' => false, 'message' => 'Email and password required.'];
        }

        require_once __DIR__ . '/RateLimiter.php';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $adminRateKey = $ip . ':' . strtolower($email);
        $rateCheck = \RateLimiter::check('admin_login', $adminRateKey, 5, 15);
        if (!$rateCheck['allowed']) {
            if (($rateCheck['error'] ?? '') === 'storage_unavailable') {
                return ['success' => false, 'message' => 'Administrator sign-in is temporarily unavailable because request security checks could not be completed.'];
            }
            self::recordAdminLoginAttempt($email, false, null, 'rate_limited');
            return [
                'success' => false,
                'rate_limited' => true,
                'retry_after' => $rateCheck['retry_after'],
                'message' => "Too many failed login attempts. Please try again in {$rateCheck['retry_after']} minute(s)."
            ];
        }

        // Optional first-admin credential. No account or password is embedded
        // in the application; normal admin accounts authenticate from users.
        $bootstrapEmail = strtolower(trim((string)(getenv('ADMIN_EMAIL') ?: '')));
        $bootstrapPass  = (string)(getenv('ADMIN_PASSWORD') ?: '');
        $bootstrapPhone = PhoneNumber::normalizeIndianMobile((string)(getenv('ADMIN_PHONE') ?: '')) ?? '';
        $adminPhoneKey = PhoneNumber::normalizeIndianMobile($email);
        $bootstrapName  = getenv('ADMIN_NAME') ?: 'DT Brand Admin';

        // Optional environment bootstrap may create/recover only its configured
        // identity in the database. It cannot grant an offline admin session.
        $identityMatchesBootstrap = $bootstrapEmail !== '' && hash_equals($bootstrapEmail, $email);
        if (!$identityMatchesBootstrap && $bootstrapPhone !== '' && $adminPhoneKey !== null) {
            $identityMatchesBootstrap = hash_equals($bootstrapPhone, $adminPhoneKey);
        }
        $isMaster = $bootstrapEmail !== '' && $bootstrapPass !== ''
            && $identityMatchesBootstrap && hash_equals($bootstrapPass, $password);

        // 1. Authenticate against the real admin/staff `users` table
        try {
            $pdo = Database::getConnection();
            if ($pdo !== null && !Database::isMockMode()) {
                self::ensureUsersTable($pdo);

                // Bootstrap matches only an explicitly configured email/phone.
                $identityMatchesBootstrap = $bootstrapEmail !== '' && hash_equals($bootstrapEmail, $email);
                if (!$identityMatchesBootstrap && $bootstrapPhone !== '' && $adminPhoneKey !== null) {
                    $identityMatchesBootstrap = hash_equals($bootstrapPhone, $adminPhoneKey);
                }
                $isMaster = $bootstrapEmail !== '' && $bootstrapPass !== ''
                    && $identityMatchesBootstrap && hash_equals($bootstrapPass, $password);

                // Status is checked below rather than in the WHERE clause, so a
                // deactivated account can be told apart from a wrong password.
                $userIdentityClauses = ['`email` = ?'];
                $userIdentityParams = [$email];
                if ($adminPhoneKey !== null) {
                    $userIdentityClauses[] = PhoneNumber::sqlDigitsExpression('phone') . ' LIKE ?';
                    $userIdentityParams[] = '%' . $adminPhoneKey;
                }
                $stmt = $pdo->prepare('SELECT * FROM `users` WHERE (' . implode(' OR ', $userIdentityClauses) . ') ORDER BY `id` DESC');
                $stmt->execute($userIdentityParams);
                $row = null;
                foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $candidate) {
                    $emailMatches = strcasecmp((string)($candidate['email'] ?? ''), $email) === 0;
                    $candidatePhone = PhoneNumber::normalizeIndianMobile((string)($candidate['phone'] ?? ''));
                    $phoneMatches = $adminPhoneKey !== null && $candidatePhone !== null && hash_equals($adminPhoneKey, $candidatePhone);
                    if ($emailMatches || $phoneMatches) {
                        $row = $candidate;
                        break;
                    }
                }

                if ($isMaster) {
                    // Provision or recover the explicitly configured bootstrap
                    // administrator in the database.
                    $hash = password_hash($bootstrapPass, PASSWORD_BCRYPT);
                    if ($row) {
                        $masterPhone = !empty($row['phone']) ? $row['phone'] : ($bootstrapPhone !== '' ? $bootstrapPhone : null);
                        $fix = $pdo->prepare("UPDATE `users` SET `password_hash` = ?, `role` = 'super_admin', `status` = 'active', `phone` = ? WHERE `id` = ?");
                        $fix->execute([$hash, $masterPhone, (int)$row['id']]);
                        $masterId = (int)$row['id'];
                        $masterName = !empty($row['name']) ? $row['name'] : $bootstrapName;
                    } else {
                        $createdAt = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()';
                        $ins = $pdo->prepare("INSERT INTO `users` (`name`, `email`, `phone`, `password_hash`, `role`, `status`, `created_at`) VALUES (?, ?, ?, ?, 'super_admin', 'active', {$createdAt})");
                        $ins->execute([$bootstrapName, $bootstrapEmail, $bootstrapPhone !== '' ? $bootstrapPhone : null, $hash]);
                        $masterId = (int)$pdo->lastInsertId();
                        $masterName = $bootstrapName;
                    }
                    return self::startAdminSession($pdo, $masterId, $masterName, $bootstrapEmail, 'super_admin');
                }

                if ($row) {
                    if (($row['status'] ?? 'active') !== 'active') {
                        self::recordAdminLoginAttempt($email, false, (int)$row['id'], 'inactive');
                        return ['success' => false, 'message' => 'This administrator account has been deactivated. Ask a super admin to reactivate it.'];
                    }
                    // Existing admin: verify the stored bcrypt hash only.
                    if (!empty($row['password_hash']) && password_verify($password, $row['password_hash'])) {
                        return self::startAdminSession($pdo, (int)$row['id'], $row['name'] ?? 'Administrator', $row['email'], $row['role'] ?? 'admin');
                    }
                    // Never fall back to a stale legacy password when the
                    // authoritative users row already exists. That would let
                    // an old admins-table hash bypass a password reset.
                    self::recordAdminLoginAttempt($email, false, (int)$row['id'], 'failed_password');
                    return ['success' => false, 'message' => 'Invalid administrative credentials.'];
                }

                // Fallback check on legacy `admins` table
                $legacyIdentityFound = false;
                try {
                    $admStmt = $pdo->prepare("SELECT * FROM `admins` WHERE `email` = ? LIMIT 1");
                    $admStmt->execute([$email]);
                    $admRow = $admStmt->fetch(\PDO::FETCH_ASSOC);
                    $legacyIdentityFound = (bool)$admRow;
                    if ($admRow && !empty($admRow['password'])) {
                        if (password_verify($password, $admRow['password'])) {
                            // Sync into users table
                            $syncHash = password_hash($password, PASSWORD_BCRYPT);
                            $syncIns = $pdo->prepare("INSERT INTO `users` (`name`, `email`, `password_hash`, `role`, `status`, `created_at`) VALUES (?, ?, ?, ?, 'active', NOW()) ON DUPLICATE KEY UPDATE `password_hash` = VALUES(`password_hash`), `status` = 'active'");
                            $syncIns->execute([$admRow['name'] ?? 'Administrator', $admRow['email'], $syncHash, $admRow['role'] ?? 'admin']);
                            $newId = (int)$pdo->lastInsertId();
                            return self::startAdminSession($pdo, $newId ?: 1, $admRow['name'] ?? 'Administrator', $admRow['email'], $admRow['role'] ?? 'admin');
                        }
                    }
                } catch (\Throwable $ex) {}

                self::recordAdminLoginAttempt($email, false, null, $legacyIdentityFound ? 'failed_password' : 'user_not_found');
                return ['success' => false, 'message' => 'Invalid administrative credentials.'];
            }
        } catch (\Throwable $e) {
            error_log('DT admin login failed: ' . $e->getMessage());
        }

        if (Database::getConnection() === null || Database::isMockMode()) {
            return ['success' => false, 'message' => 'Administrator sign-in is temporarily unavailable because the account database cannot be reached.'];
        }

        return ['success' => false, 'message' => 'Invalid administrative credentials.'];
    }

    /**
     * Open an admin session for a verified `users` row and report it.
     */
    private static function startAdminSession(\PDO $pdo, int $id, string $name, string $email, string $role): array
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $role = strtolower(trim($role));
        require_once __DIR__ . '/AdminSecurityManager.php';
        if ($id <= 0 || !in_array($role, AdminSecurityManager::ADMIN_ROLES, true)) {
            return ['success' => false, 'message' => 'This administrator account has an unsupported access role.'];
        }

        $admin = [
            'id' => $id,
            'name' => $name !== '' ? $name : 'Administrator',
            'email' => $email,
            'role' => $role
        ];
        if (!session_regenerate_id(true)) {
            return ['success' => false, 'message' => 'A secure administrator session could not be started. Please retry.'];
        }

        try {
            $sessionSaved = AdminSecurityManager::getInstance()->recordSession(
                $id,
                $admin['name'],
                $admin['role'],
                session_id(),
                (string)$ip,
                (string)($_SERVER['HTTP_USER_AGENT'] ?? '')
            );
        } catch (\Throwable $e) {
            error_log('DT admin session registry write failed: ' . $e->getMessage());
            $sessionSaved = false;
        }
        if (!$sessionSaved) {
            unset($_SESSION['admin_logged_in'], $_SESSION['admin_user'], $_SESSION['admin_role'], $_SESSION['admin_user_id'], $_SESSION['admin_id'], $_SESSION['admin']);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            @session_regenerate_id(true);
            return ['success' => false, 'message' => 'Administrator sign-in could not be completed because the secure session record was not saved. Please retry.'];
        }

        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_user'] = $admin;
        $_SESSION['admin_role'] = $admin['role'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        try {
            $updatedAt = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()';
            $up = $pdo->prepare("UPDATE `users` SET `last_login` = {$updatedAt} WHERE `id` = ?");
            $up->execute([$id]);
        } catch (\Throwable $e) {
            // Stamping the login time is not worth failing a valid sign-in over.
            error_log('DT admin last_login stamp failed: ' . $e->getMessage());
        }
        \RateLimiter::clear('admin_login', $ip . ':' . strtolower($email));
        self::recordAdminLoginAttempt($email, true, $id, null);
        return ['success' => true, 'message' => 'Admin authentication successful', 'admin' => $admin];
    }

    private static function recordAdminLoginAttempt(string $identity, bool $success, ?int $userId, ?string $reason): void
    {
        try {
            require_once __DIR__ . '/AdminSecurityManager.php';
            AdminSecurityManager::getInstance()->recordLoginAttempt(
                substr($identity, 0, 150),
                $success,
                $userId,
                $reason,
                (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
                (string)($_SERVER['HTTP_USER_AGENT'] ?? '')
            );
        } catch (\Throwable $e) {
            error_log('DT admin login audit write failed: ' . $e->getMessage());
        }
    }

    /**
     * Make sure the admin/staff `users` table exists before the master credential
     * is checked against it.
     *
     * A database created from the older database/schema.sql has no `users` table at
     * all - that file defines only categories, products, customers, orders,
     * order_items and reviews. Every admin sign-in then threw "Table 'users' doesn't
     * exist", the exception was swallowed, and the login screen said "Invalid
     * administrative credentials", which sent the owner looking for a wrong password
     * that was never wrong. The definition below matches the master schema exactly,
     * and IF NOT EXISTS makes this a no-op on a database that already has it.
     */
    private static function ensureUsersTable(\PDO $pdo): void
    {
        try {
            if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $pdo->exec("CREATE TABLE IF NOT EXISTS users (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name TEXT NOT NULL,
                    email TEXT NOT NULL UNIQUE,
                    phone TEXT DEFAULT NULL,
                    password_hash TEXT NOT NULL,
                    role TEXT DEFAULT 'admin',
                    status TEXT DEFAULT 'active',
                    last_login TEXT DEFAULT NULL,
                    reset_token TEXT DEFAULT NULL,
                    reset_expires TEXT DEFAULT NULL,
                    created_at TEXT DEFAULT CURRENT_TIMESTAMP
                )");
                $columns = [];
                foreach ($pdo->query('PRAGMA table_info(users)')->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $column) {
                    $columns[(string)($column['name'] ?? '')] = true;
                }
                if (!isset($columns['reset_token'])) $pdo->exec('ALTER TABLE users ADD COLUMN reset_token TEXT DEFAULT NULL');
                if (!isset($columns['reset_expires'])) $pdo->exec('ALTER TABLE users ADD COLUMN reset_expires TEXT DEFAULT NULL');
                return;
            }
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `users` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `name` VARCHAR(150) NOT NULL,
                    `email` VARCHAR(150) NOT NULL UNIQUE,
                    `phone` VARCHAR(20) DEFAULT NULL,
                    `password_hash` VARCHAR(255) NOT NULL,
                    `role` ENUM('super_admin', 'admin', 'manager', 'staff') DEFAULT 'admin',
                    `status` ENUM('active', 'inactive') DEFAULT 'active',
                    `last_login` TIMESTAMP NULL DEFAULT NULL,
                    `reset_token` VARCHAR(100) DEFAULT NULL,
                    `reset_expires` TIMESTAMP NULL DEFAULT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            foreach (['reset_token' => 'VARCHAR(100) DEFAULT NULL', 'reset_expires' => 'TIMESTAMP NULL DEFAULT NULL'] as $column => $definition) {
                $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
                $check->execute(['users', $column]);
                if ((int)$check->fetchColumn() === 0) {
                    $pdo->exec('ALTER TABLE `users` ADD COLUMN `' . $column . '` ' . $definition);
                }
            }
        } catch (\Throwable $e) {
            // If this fails the sign-in attempt below fails too and is logged there.
            error_log('DT ensureUsersTable failed: ' . $e->getMessage());
        }
    }

    /**
     * Logout active customer/partner session
     */
    public static function logout(): void
    {
        self::initSession();
        unset($_SESSION['user']);
        unset($_SESSION['user_type']);
        unset($_SESSION[self::CUSTOMER_SESSION_FINGERPRINT_KEY]);
    }

    /**
     * Logout active admin session
     */
    public static function adminLogout(): void
    {
        self::initSession();
        $admin = is_array($_SESSION['admin_user'] ?? null) ? $_SESSION['admin_user'] : [];
        $legacyAdmin = is_array($_SESSION['admin'] ?? null) ? $_SESSION['admin'] : [];
        $adminId = (int)($admin['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? $legacyAdmin['id'] ?? 0);
        $adminName = (string)($admin['name'] ?? 'Administrator');
        if ($adminId > 0 && session_id() !== '') {
            try {
                require_once __DIR__ . '/AdminSecurityManager.php';
                \DTBrand\AdminSecurityManager::getInstance()->revokeSession(session_id(), $adminName);
            } catch (\Throwable $e) {
                error_log('DT admin logout session revocation failed: ' . $e->getMessage());
            }
        }
        unset(
            $_SESSION['admin_logged_in'],
            $_SESSION['admin_user'],
            $_SESSION['admin_role'],
            $_SESSION['admin_user_id'],
            $_SESSION['admin_id'],
            $_SESSION['admin']
        );
        if (in_array($_SESSION['user']['role'] ?? null, ['admin', 'super_admin'], true)) {
            unset($_SESSION['user']);
        }
    }

    /**
     * Get Current Logged In Customer / Partner
     */
    public static function getCurrentUser(): ?array
    {
        self::initSession();
        $user = $_SESSION['user'] ?? null;
        $userId = is_array($user) ? (int)($user['id'] ?? 0) : 0;
        if ($userId <= 0) return null;

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            self::logout();
            return null;
        }
        try {
            $stmt = $pdo->prepare('SELECT password_hash FROM customers WHERE id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $passwordHash = $stmt->fetchColumn();
            if (!is_string($passwordHash) || !self::customerSessionCredentialMatches($user, $passwordHash)) {
                self::logout();
                return null;
            }
            return $user;
        } catch (\Throwable $error) {
            error_log('Customer session credential check failed: ' . $error->getMessage());
            self::logout();
            return null;
        }
    }

    /**
     * Return a customer only while the live account is active and any trade KYC is verified.
     * Public pages must use this instead of trusting stale session role data.
     */
    public static function getVerifiedCurrentUser(): ?array
    {
        $user = self::getCurrentUser();
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) return null;

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            self::logout();
            return null;
        }

        try {
            $stmt = $pdo->prepare("SELECT id, name, business_name, phone, email, type, city, state, tier, gstin, gst_verified, pan, kyc_status, credit_limit, outstanding_balance, commission_rate, status FROM customers WHERE id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            $isBusinessAccount = $row && in_array(strtolower((string)($row['type'] ?? '')), ['wholesale', 'wholesaler', 'retailer', 'reseller'], true);
            $kycNotVerified = $isBusinessAccount && strtolower((string)($row['kyc_status'] ?? 'unverified')) !== 'verified';
            if (!$row || strtolower((string)($row['status'] ?? '')) !== 'active' || $kycNotVerified) {
                self::logout();
                return null;
            }

            $_SESSION['user'] = array_merge($user, [
                'id' => (int)$row['id'],
                'name' => (string)($row['name'] ?? ''),
                'business_name' => (string)($row['business_name'] ?? ''),
                'phone' => (string)($row['phone'] ?? ''),
                'email' => (string)($row['email'] ?? ''),
                'type' => (string)($row['type'] ?? 'retail'),
                'city' => (string)($row['city'] ?? ''),
                'state' => (string)($row['state'] ?? ''),
                'tier' => (string)($row['tier'] ?? 'Standard'),
                'gstin' => (string)($row['gstin'] ?? ''),
                'gst_verified' => (bool)($row['gst_verified'] ?? false),
                'pan' => (string)($row['pan'] ?? ''),
                'kyc_status' => (string)($row['kyc_status'] ?? 'unverified'),
                'credit_limit' => (float)($row['credit_limit'] ?? 0),
                'outstanding_balance' => (float)($row['outstanding_balance'] ?? 0),
                'commission_rate' => (float)($row['commission_rate'] ?? 0),
                'status' => (string)$row['status'],
            ]);
            $_SESSION['user_type'] = $_SESSION['user']['type'];
            return $_SESSION['user'];
        } catch (\Throwable $e) {
            error_log('DT verified customer session lookup failed: ' . $e->getMessage());
            self::logout();
            return null;
        }
    }

    /**
     * Check if customer is authenticated
     */
    public static function isLoggedIn(): bool
    {
        return self::getCurrentUser() !== null;
    }

    /**
     * Check if admin is authenticated
     */
    public static function isAdminLoggedIn(): bool
    {
        self::initSession();
        $admin = is_array($_SESSION['admin_user'] ?? null) ? $_SESSION['admin_user'] : [];
        $hasAdminClaims = !empty($admin['id'])
            || !empty($_SESSION['admin_logged_in'])
            || !empty($_SESSION['admin_user_id'])
            || !empty($_SESSION['admin_id'])
            || !empty($_SESSION['admin']);
        if (!$hasAdminClaims) return false;

        require_once __DIR__ . '/AdminSecurityManager.php';
        $valid = AdminSecurityManager::validateCurrentAdminSession();
        if (!$valid) {
            unset(
                $_SESSION['admin_logged_in'],
                $_SESSION['admin_user'],
                $_SESSION['admin_role'],
                $_SESSION['admin_user_id'],
                $_SESSION['admin_id'],
                $_SESSION['admin']
            );
            if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
                @session_regenerate_id(true);
            }
        }
        return $valid;
    }

    /**
     * Update customer profile
     */
    public static function updateProfile(int $customerId, array $data): array
    {
        if ($customerId <= 0) {
            return ['success' => false, 'message' => 'Invalid customer account ID.'];
        }

        $pdo = Database::getConnection();
        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $name  = trim((string)($data['name'] ?? ($data['company_name'] ?? '')));
                $businessName = trim((string)($data['business_name'] ?? ''));
                $email = trim((string)($data['email'] ?? ''));
                $city  = trim((string)($data['city'] ?? ''));
                $state = trim((string)($data['state'] ?? ''));
                $gstin = strtoupper(trim((string)($data['gstin'] ?? ($data['gst_number'] ?? ''))));
                $pan   = strtoupper(trim((string)($data['pan'] ?? '')));
                $phoneClean = '';
                if (array_key_exists('phone', $data) && $data['phone'] !== '' && $data['phone'] !== null) {
                    if (!is_string($data['phone']) && !is_int($data['phone'])) {
                        return ['success' => false, 'error' => 'invalid_phone', 'message' => 'Enter a valid Indian mobile number.'];
                    }
                    $phoneClean = PhoneNumber::normalizeIndianMobile((string)$data['phone']) ?? '';
                    if ($phoneClean === '') {
                        return ['success' => false, 'error' => 'invalid_phone', 'message' => 'Enter a valid Indian mobile number.'];
                    }
                }

                $fields = [];
                $params = [];
                $kycIdentityConditions = [];
                $kycIdentityParams = [];

                if ((isset($data['name']) || isset($data['company_name']) || isset($data['business_name'])) && $name !== '') {
                    $fields[] = "`name` = ?";
                    $params[] = $name;
                }
                if (array_key_exists('business_name', $data)) {
                    $fields[] = "`business_name` = ?";
                    $params[] = ($businessName !== '' ? $businessName : null);
                    $kycIdentityConditions[] = "COALESCE(`business_name`, '') <> ?";
                    $kycIdentityParams[] = $businessName;
                }
                if (isset($data['phone']) && $phoneClean !== '') {
                    $fields[] = "`phone` = ?";
                    $params[] = $phoneClean;
                }
                if (isset($data['email']) && $email !== '') {
                    $fields[] = "`email` = ?";
                    $params[] = $email;
                }
                if (isset($data['city']) && $city !== '') {
                    $fields[] = "`city` = ?";
                    $params[] = $city;
                }
                if (isset($data['state']) && $state !== '') {
                    $fields[] = "`state` = ?";
                    $params[] = $state;
                }
                if (isset($data['gstin']) || isset($data['gst_number'])) {
                    // Customers may edit their GSTIN, but only the audited
                    // administrator KYC workflow can mark it verified. Clear
                    // a previous verification when the identifier changes.
                    $fields[] = "`gst_verified` = CASE WHEN COALESCE(`gstin`, '') = ? THEN COALESCE(`gst_verified`, 0) ELSE 0 END";
                    $params[] = ($gstin !== '' ? $gstin : '');
                    $fields[] = "`gstin` = ?";
                    $params[] = ($gstin !== '' ? $gstin : null);
                    $kycIdentityConditions[] = "COALESCE(`gstin`, '') <> ?";
                    $kycIdentityParams[] = ($gstin !== '' ? $gstin : '');
                }
                if (isset($data['pan'])) {
                    $fields[] = "`pan` = ?";
                    $params[] = ($pan !== '' ? $pan : null);
                    $kycIdentityConditions[] = "COALESCE(`pan`, '') <> ?";
                    $kycIdentityParams[] = ($pan !== '' ? $pan : '');
                }
                if ($kycIdentityConditions !== []) {
                    $kycStatusAssignment = "`kyc_status` = CASE WHEN (LOWER(COALESCE(`type`, 'retail')) IN ('wholesale', 'wholesaler', 'retailer', 'reseller') OR (LOWER(COALESCE(`type`, 'retail')) = 'retail' AND LOWER(COALESCE(`requested_trade_type`, '')) = 'retailer')) AND (" . implode(' OR ', $kycIdentityConditions) . ") THEN 'pending' ELSE `kyc_status` END";
                    // MySQL evaluates single-table UPDATE assignments left to right, so
                    // check the old identity before assigning its new business/tax values.
                    array_unshift($fields, $kycStatusAssignment);
                    $params = array_merge($kycIdentityParams, $params);
                }

                if (!empty($fields)) {
                    $sql = "UPDATE `customers` SET " . implode(', ', $fields) . " WHERE `id` = ?";
                    $params[] = $customerId;
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                }

                if (isset($_SESSION['user']) && (int)($_SESSION['user']['id'] ?? 0) === $customerId) {
                    if ((isset($data['name']) || isset($data['company_name']) || isset($data['business_name'])) && $name !== '') {
                        $_SESSION['user']['name'] = $name;
                    }
                    if (array_key_exists('business_name', $data)) {
                        $_SESSION['user']['business_name'] = ($businessName !== '' ? $businessName : null);
                    }
                    if (isset($data['phone']) && $phoneClean !== '') {
                        $_SESSION['user']['phone'] = $phoneClean;
                    }
                    if (isset($data['email']) && $email !== '') {
                        $_SESSION['user']['email'] = $email;
                    }
                    if (isset($data['city']) && $city !== '') {
                        $_SESSION['user']['city'] = $city;
                    }
                    if (isset($data['state']) && $state !== '') {
                        $_SESSION['user']['state'] = $state;
                    }
                    if (isset($data['gstin']) || isset($data['gst_number'])) {
                        $currentGstin = strtoupper(trim((string)($_SESSION['user']['gstin'] ?? '')));
                        $_SESSION['user']['gstin'] = $gstin;
                        if ($currentGstin !== $gstin) {
                            $_SESSION['user']['gst_verified'] = false;
                        }
                    }
                    if (isset($data['pan'])) {
                        $_SESSION['user']['pan'] = $pan;
                    }
                }

                return ['success' => true, 'message' => 'Profile updated successfully in live database.'];
            } catch (\Exception $e) {
                error_log('DT profile update failed: ' . $e->getMessage());
                return ['success' => false, 'message' => 'Your profile could not be saved. Check that your phone and email are not already used by another account.'];
            }
        }

        return ['success' => false, 'message' => 'Your profile could not be saved right now because the account database is unavailable. Please try again shortly.'];
    }

    /**
     * Ensure addresses table exists on any MySQL/MariaDB or SQLite database
     */
    public static function ensureAddressTable(\PDO $pdo): void
    {
        static $ensured = false;
        if ($ensured) return;
        try {
            $isSqlite = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
            if ($isSqlite) {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `addresses` (
                    `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                    `customer_id` INT NOT NULL,
                    `recipient_name` VARCHAR(191) NULL,
                    `phone` VARCHAR(32) NULL,
                    `address_line1` VARCHAR(255) NOT NULL,
                    `address_line2` VARCHAR(255) NULL,
                    `city` VARCHAR(100) NOT NULL,
                    `state` VARCHAR(100) NOT NULL,
                    `pincode` VARCHAR(20) NOT NULL,
                    `address_type` VARCHAR(32) NOT NULL DEFAULT 'work',
                    `is_default` TINYINT(1) NOT NULL DEFAULT 0,
                    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP
                )");
            } else {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `addresses` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `customer_id` INT NOT NULL,
                    `recipient_name` VARCHAR(191) NULL,
                    `phone` VARCHAR(32) NULL,
                    `address_line1` VARCHAR(255) NOT NULL,
                    `address_line2` VARCHAR(255) NULL,
                    `city` VARCHAR(100) NOT NULL,
                    `state` VARCHAR(100) NOT NULL,
                    `pincode` VARCHAR(20) NOT NULL,
                    `address_type` VARCHAR(32) NOT NULL DEFAULT 'work',
                    `is_default` TINYINT(1) NOT NULL DEFAULT 0,
                    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX `idx_addresses_cust` (`customer_id`),
                    INDEX `idx_addresses_default` (`customer_id`, `is_default`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

                // Ensure legacy ENUM('home','work','warehouse') is upgraded to VARCHAR(32)
                // so 'billing'/'shipping' are valid, without running DDL on every request.
                try {
                    $columnStmt = $pdo->query("SHOW COLUMNS FROM `addresses` LIKE 'address_type'");
                    $column = $columnStmt ? $columnStmt->fetch(\PDO::FETCH_ASSOC) : false;
                    $columnType = strtolower((string)($column['Type'] ?? ''));
                    $nullable = strtoupper((string)($column['Null'] ?? 'YES'));
                    if ($column === false) throw new \RuntimeException('Address type column is unavailable.');
                    if (!str_starts_with($columnType, 'varchar(32)') || $nullable !== 'NO') {
                        $pdo->exec("ALTER TABLE `addresses` MODIFY `address_type` VARCHAR(32) NOT NULL DEFAULT 'home'");
                    }
                } catch (\Throwable $migrationError) {
                    error_log('Address type schema check failed: ' . $migrationError->getMessage());
                    throw $migrationError;
                }
            }
            $ensured = true;
        } catch (\Throwable $e) {
            error_log('Failed to ensure addresses table: ' . $e->getMessage());
        }
    }

    /** Serialize address-book mutations for one customer inside an active transaction. */
    public static function lockAddressBook(\PDO $pdo, int $customerId): bool
    {
        if ($customerId <= 0 || !$pdo->inTransaction()) return false;
        $lockClause = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
        $stmt = $pdo->prepare('SELECT `id` FROM `customers` WHERE `id` = ? LIMIT 1' . $lockClause);
        $stmt->execute([$customerId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Save Customer Address (Billing & Dispatch) in addresses table
     */
    public static function saveAddress(int $customerId, array $data): array
    {
        if ($customerId <= 0) {
            return ['success' => false, 'message' => 'Invalid customer ID.'];
        }

        $pdo = Database::getConnection();
        if ($pdo !== null && !Database::isMockMode()) {
            try {
                self::ensureAddressTable($pdo);

                $recipientName = trim((string)($data['recipient_name'] ?? ($data['company_name'] ?? ($data['name'] ?? ''))));
                $phone = trim((string)($data['phone'] ?? ''));
                $addr1 = trim((string)($data['address_line1'] ?? ($data['address'] ?? '')));
                $addr2 = trim((string)($data['address_line2'] ?? ''));
                $city  = trim((string)($data['city'] ?? ''));
                $state = trim((string)($data['state'] ?? ''));
                $pincode = trim((string)($data['pincode'] ?? ''));
                $gstin = strtoupper(trim((string)($data['gstin'] ?? ($data['gst_number'] ?? ''))));

                $rawType = strtolower(trim((string)($data['address_type'] ?? '')));
                $isBilling = !empty($data['is_billing']) || $rawType === 'billing';

                if ($isBilling) {
                    $type = 'billing';
                } elseif (in_array($rawType, ['warehouse', 'shipping', 'work', 'home'], true)) {
                    $type = $rawType;
                } else {
                    $type = 'shipping';
                }

                $explicitDefault = isset($data['is_default']) ? ((int)!empty($data['is_default'])) : null;

                // 1. Resolve targeted address row if specific ID provided
                $targetId = (int)($data['id'] ?? ($data['address_id'] ?? 0));
                $existing = null;

                if ($targetId > 0) {
                    $checkStmt = $pdo->prepare("SELECT * FROM addresses WHERE id = ? AND customer_id = ? LIMIT 1");
                    $checkStmt->execute([$targetId, $customerId]);
                    $existing = $checkStmt->fetch(\PDO::FETCH_ASSOC);
                }

                // 2. If no specific ID, find existing row by type (unless explicitly adding new)
                $isAddNew = !empty($data['is_new']) || !empty($data['add_new']) || (array_key_exists('id', $data) && (int)$data['id'] === 0);
                if (!$existing && !$isAddNew) {
                    if ($type === 'billing') {
                        $checkStmt = $pdo->prepare("
                            SELECT * FROM addresses 
                            WHERE customer_id = ? AND (address_type = 'billing' OR address_type = 'work' OR address_type = '' OR address_type IS NULL)
                            ORDER BY (address_type = 'billing') DESC, is_default DESC, id ASC 
                            LIMIT 1
                        ");
                        $checkStmt->execute([$customerId]);
                        $existing = $checkStmt->fetch(\PDO::FETCH_ASSOC);
                    } elseif ($type === 'warehouse') {
                        $checkStmt = $pdo->prepare("SELECT * FROM addresses WHERE customer_id = ? AND address_type = 'warehouse' LIMIT 1");
                        $checkStmt->execute([$customerId]);
                        $existing = $checkStmt->fetch(\PDO::FETCH_ASSOC);
                    } else {
                        $checkStmt = $pdo->prepare("SELECT * FROM addresses WHERE customer_id = ? AND address_type = ? ORDER BY is_default DESC, id ASC LIMIT 1");
                        $checkStmt->execute([$customerId, $type]);
                        $existing = $checkStmt->fetch(\PDO::FETCH_ASSOC);
                    }
                }

                if (empty($addr1)) {
                    if ($existing && !empty($existing['address_line1'])) {
                        $addr1 = $existing['address_line1'];
                        if (empty($city))    $city = (string)($existing['city'] ?? '');
                        if (empty($state))   $state = (string)($existing['state'] ?? '');
                        if (empty($pincode)) $pincode = (string)($existing['pincode'] ?? '');
                    } else {
                        return ['success' => false, 'message' => 'A complete address is required.'];
                    }
                }

                if ($city === '' || $state === '' || !preg_match('/^\d{6}$/', $pincode)) {
                    return ['success' => false, 'message' => 'City, state, and a valid 6-digit PIN code are required.'];
                }

                // Keep the address row, billing customer fields, and optional warehouse
                // row in one unit of work. Admin APIs may already own an audited transaction.
                $ownsTransaction = !$pdo->inTransaction();
                if ($ownsTransaction) $pdo->beginTransaction();
                if (!self::lockAddressBook($pdo, $customerId)) throw new \RuntimeException('Customer address book could not be locked.');

                $isDefault = $explicitDefault !== null ? $explicitDefault : ($type === 'billing' ? 1 : ($existing ? (int)$existing['is_default'] : 0));

                // If setting this address as default shipping, reset other non-billing addresses
                if ($isDefault === 1 && $type !== 'billing') {
                    $resetStmt = $pdo->prepare("UPDATE addresses SET is_default = 0 WHERE customer_id = ? AND address_type != 'billing'");
                    $resetStmt->execute([$customerId]);
                }

                if ($existing && !empty($existing['id'])) {
                    $upStmt = $pdo->prepare("
                        UPDATE addresses 
                        SET recipient_name = ?,
                            phone = ?,
                            address_line1 = ?,
                            address_line2 = ?,
                            city = ?,
                            state = ?,
                            pincode = ?,
                            address_type = ?,
                            is_default = ?
                        WHERE id = ?
                    ");
                    $upStmt->execute([
                        $recipientName,
                        $phone,
                        $addr1,
                        $addr2,
                        $city,
                        $state,
                        $pincode,
                        $type,
                        $isDefault,
                        $existing['id']
                    ]);
                    $addressId = (int)$existing['id'];
                } else {
                    $insStmt = $pdo->prepare("
                        INSERT INTO addresses (customer_id, recipient_name, phone, address_line1, address_line2, city, state, pincode, address_type, is_default)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $insStmt->execute([
                        $customerId,
                        $recipientName,
                        $phone,
                        $addr1,
                        $addr2,
                        $city,
                        $state,
                        $pincode,
                        $type,
                        $isDefault
                    ]);
                    $addressId = (int)$pdo->lastInsertId();
                }

                // Ensure only 1 address is marked as billing for this customer
                if ($type === 'billing' && $addressId > 0) {
                    $cleanupBillingStmt = $pdo->prepare("UPDATE addresses SET address_type = 'shipping' WHERE customer_id = ? AND id != ? AND address_type = 'billing'");
                    $cleanupBillingStmt->execute([$customerId, $addressId]);
                }

                // 3. Synchronize with `customers` table when updating billing address
                $custUpdates = [];
                $custParams = [];
                if ($type === 'billing') {
                    if ($recipientName !== '') {
                        $custUpdates[] = "`name` = ?";
                        $custParams[] = $recipientName;
                    }
                    if ($gstin !== '') {
                        $custUpdates[] = "`gstin` = ?";
                        $custParams[] = $gstin;
                    }
                    if ($phone !== '') {
                        // Check if phone already in use by another customer
                        $phCheck = $pdo->prepare("SELECT id FROM customers WHERE phone = ? AND id != ? LIMIT 1");
                        $phCheck->execute([$phone, $customerId]);
                        if (!$phCheck->fetch()) {
                            $custUpdates[] = "`phone` = ?";
                            $custParams[] = $phone;
                        }
                    }
                    if ($city !== '') {
                        $custUpdates[] = "`city` = ?";
                        $custParams[] = $city;
                    }
                    if ($state !== '') {
                        $custUpdates[] = "`state` = ?";
                        $custParams[] = $state;
                    }
                }

                if (!empty($custUpdates)) {
                    $custParams[] = $customerId;
                    $custStmt = $pdo->prepare("UPDATE `customers` SET " . implode(', ', $custUpdates) . " WHERE `id` = ?");
                    $custStmt->execute($custParams);
                }

                // 4. Save custom shipping/warehouse address if separate payload provided
                if (!empty($data['custom_shipping']) && is_array($data['custom_shipping'])) {
                    $cShip = $data['custom_shipping'];
                    $wName = trim((string)($cShip['warehouse_name'] ?? 'Primary Godown Hub'));
                    $rPhone = trim((string)($cShip['receiver_phone'] ?? $phone));
                    $sAddr = trim((string)($cShip['address'] ?? ''));
                    $sCity = trim((string)($cShip['city'] ?? $city));
                    $sState = trim((string)($cShip['state'] ?? $state));
                    $sPin = trim((string)($cShip['pincode'] ?? $pincode));
                    $sTrans = trim((string)($cShip['transporter'] ?? ''));

                    if (!empty($sAddr)) {
                        $wCheck = $pdo->prepare("SELECT id FROM addresses WHERE customer_id = ? AND address_type = 'warehouse' LIMIT 1");
                        $wCheck->execute([$customerId]);
                        $wExist = $wCheck->fetch(\PDO::FETCH_ASSOC);

                        if ($wExist && !empty($wExist['id'])) {
                            $wUp = $pdo->prepare("UPDATE addresses SET recipient_name = ?, phone = ?, address_line1 = ?, address_line2 = ?, city = ?, state = ?, pincode = ? WHERE id = ?");
                            $wUp->execute([$wName, $rPhone, $sAddr, $sTrans, $sCity, $sState, $sPin, $wExist['id']]);
                        } else {
                            $wIns = $pdo->prepare("INSERT INTO addresses (customer_id, recipient_name, phone, address_line1, address_line2, city, state, pincode, address_type, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'warehouse', 0)");
                            $wIns->execute([$customerId, $wName, $rPhone, $sAddr, $sTrans, $sCity, $sState, $sPin]);
                        }
                    }
                }

                if ($ownsTransaction) $pdo->commit();

                // 5. Update active session if belongs to this customer
                if (isset($_SESSION['user']) && (int)($_SESSION['user']['id'] ?? 0) === $customerId) {
                    if ($recipientName !== '') {
                        $_SESSION['user']['name'] = $recipientName;
                        $_SESSION['user']['company_name'] = $recipientName;
                    }
                    if ($gstin !== '') {
                        $_SESSION['user']['gstin'] = $gstin;
                    }
                    $_SESSION['user']['address'] = $addr1;
                    $_SESSION['user']['city'] = $city;
                    $_SESSION['user']['state'] = $state;
                    $_SESSION['user']['pincode'] = $pincode;
                }

                return [
                    'success' => true,
                    'message' => 'Registered address updated successfully in live database.',
                    'address_id' => $addressId,
                    'address' => [
                        'id' => $addressId,
                        'recipient_name' => $recipientName,
                        'phone' => $phone,
                        'address_line1' => $addr1,
                        'address_line2' => $addr2,
                        'city' => $city,
                        'state' => $state,
                        'pincode' => $pincode,
                        'address_type' => $type,
                        'is_default' => $isDefault,
                        'gstin' => $gstin
                    ]
                ];
            } catch (\Throwable $e) {
                if (isset($ownsTransaction) && $ownsTransaction && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('DT save address failed: ' . $e->getMessage());
                return ['success' => false, 'message' => 'The address could not be saved. Please try again shortly.'];
            }
        }
        return ['success' => false, 'message' => 'Database connection unavailable.'];
    }

    /**
     * Get Customer Addresses from addresses table
     */
    public static function getCustomerAddresses(int $customerId, ?string &$readStatus = null): array
    {
        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode() || $customerId <= 0) {
            $readStatus = $pdo === null || Database::isMockMode() ? 'unavailable' : 'not_found';
            return [];
        }

        try {
            self::ensureAddressTable($pdo);
            $stmt = $pdo->prepare("
                SELECT * FROM addresses 
                WHERE customer_id = ? 
                ORDER BY (address_type = 'billing') DESC, is_default DESC, id ASC
            ");
            $stmt->execute([$customerId]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            // Seed only a complete address explicitly stored on the customer record.
            if (empty($rows)) {
                $cStmt = $pdo->prepare("SELECT * FROM customers WHERE id = ? LIMIT 1");
                $cStmt->execute([$customerId]);
                $cRow = $cStmt->fetch(\PDO::FETCH_ASSOC);

                $legacyAddress = trim((string)($cRow['address_line1'] ?? ($cRow['address'] ?? '')));
                $legacyCity = trim((string)($cRow['city'] ?? ''));
                $legacyState = trim((string)($cRow['state'] ?? ''));
                $legacyPincode = trim((string)($cRow['pincode'] ?? ''));
                if ($cRow && $legacyAddress !== '' && $legacyCity !== '' && $legacyState !== '' && $legacyPincode !== '') {
                    $ins = $pdo->prepare("
                        INSERT INTO addresses (customer_id, recipient_name, phone, address_line1, address_line2, city, state, pincode, address_type, is_default)
                        VALUES (?, ?, ?, ?, '', ?, ?, ?, 'billing', 1)
                    ");
                    $comp = !empty($cRow['name']) ? $cRow['name'] : 'Registered Business';
                    $ph = !empty($cRow['phone']) ? $cRow['phone'] : '';
                    $cty = $legacyCity;
                    $st = $legacyState;
                    $ins->execute([
                        $customerId,
                        $comp,
                        $ph,
                        $legacyAddress,
                        $cty,
                        $st,
                        $legacyPincode
                    ]);
                    $newId = (int)$pdo->lastInsertId();
                    $rows = [[
                        'id' => $newId,
                        'customer_id' => $customerId,
                        'recipient_name' => $comp,
                        'phone' => $ph,
                        'address_line1' => $legacyAddress,
                        'address_line2' => '',
                        'city' => $cty,
                        'state' => $st,
                        'pincode' => $legacyPincode,
                        'address_type' => 'billing',
                        'is_default' => 1
                    ]];
                }
            }

            $readStatus = 'database';
            return $rows;
        } catch (\Throwable $e) {
            error_log('DT get addresses failed: ' . $e->getMessage());
            $readStatus = 'query_error';
            return [];
        }
    }

    /**
     * Change Password
     */
    public static function changePassword(int $customerId, string $currentPassword, string $newPassword): array
    {
        self::initSession();
        $passwordError = self::passwordLengthError($newPassword);
        if ($passwordError !== null) {
            $passwordError['message'] = str_replace('Password', 'New password', $passwordError['message']);
            return $passwordError;
        }

        $pdo = Database::getConnection();
        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $pdo->prepare("SELECT password_hash FROM customers WHERE id = ?");
                $stmt->execute([$customerId]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);

                if (!$row || !is_string($row['password_hash'] ?? null) || $row['password_hash'] === '') {
                    return ['success' => false, 'message' => 'The account password could not be verified. Please contact customer support.'];
                }
                if (!password_verify($currentPassword, $row['password_hash'])) {
                    return ['success' => false, 'message' => 'Current password does not match.'];
                }

                $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
                // Retire outstanding recovery links in the same write. A concurrent
                // credential change must win over this now-stale verification.
                $upStmt = $pdo->prepare("UPDATE customers
                    SET password_hash = ?, reset_token = NULL, reset_expires = NULL
                    WHERE id = ? AND password_hash = ?");
                $upStmt->execute([$newHash, $customerId, $row['password_hash']]);
                if ($upStmt->rowCount() !== 1) {
                    return ['success' => false, 'message' => 'Your password could not be changed right now. Please try again shortly.'];
                }
                if ((int)($_SESSION['user']['id'] ?? 0) === $customerId) self::logout();

                return ['success' => true, 'message' => 'Password updated successfully!'];
            } catch (\Exception $e) {
                error_log('DT change password failed: ' . $e->getMessage());
                return ['success' => false, 'message' => 'Your password could not be changed right now. Please try again shortly.'];
            }
        }

        return ['success' => false, 'message' => 'Your password could not be changed right now because the account database is unavailable. Please try again shortly.'];
    }

    /**
     * Request Password Reset Token
     */
    public static function requestPasswordReset(string $identity): array
    {
        $identity = trim($identity);
        $unavailable = static fn(): array => [
            'success' => false,
            'error' => 'password_reset_delivery_unavailable',
            'message' => 'Email password recovery is temporarily unavailable. Please contact customer support for help signing in.'
        ];
        $acknowledgement = static fn(): array => [
            'success' => true,
            'message' => 'If an active account matches this registered email, reset instructions will be sent when email delivery is available.'
        ];

        if (!MailService::isConfigured()) return $unavailable();
        if ($identity === '' || strlen($identity) > 254 || filter_var($identity, FILTER_VALIDATE_EMAIL) === false) {
            return $acknowledgement();
        }

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) return $unavailable();

        try {
            $stmt = $pdo->prepare("SELECT id, email FROM customers
                WHERE LOWER(email) = LOWER(?)
                  AND (status = 'active' OR status IS NULL OR status = '')
                  AND (COALESCE(type, 'retail') NOT IN ('wholesale', 'retailer', 'reseller') OR kyc_status = 'verified')
                ORDER BY id DESC");
            $stmt->execute([$identity]);
            $customer = null;
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $candidate) {
                if (strcasecmp((string)($candidate['email'] ?? ''), $identity) === 0) {
                    $customer = $candidate;
                    break;
                }
            }
            if (!$customer || filter_var((string)($customer['email'] ?? ''), FILTER_VALIDATE_EMAIL) === false) {
                return $acknowledgement();
            }

            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
                // Calculate expiry in the same database clock/timezone used by
                // resetPassword()'s atomic NOW() comparison.
                $save = $pdo->prepare('UPDATE customers SET reset_token = ?, reset_expires = DATE_ADD(NOW(), INTERVAL 30 MINUTE) WHERE id = ?');
                $save->execute([$tokenHash, (int)$customer['id']]);
            } else {
                $expiresAt = date('Y-m-d H:i:s', time() + 1800);
                $save = $pdo->prepare('UPDATE customers SET reset_token = ?, reset_expires = ? WHERE id = ?');
                $save->execute([$tokenHash, $expiresAt, (int)$customer['id']]);
            }
            if ($save->rowCount() !== 1) return $acknowledgement();

            if (!MailService::sendPasswordResetLink((string)$customer['email'], $token)) {
                $clear = $pdo->prepare('UPDATE customers SET reset_token = NULL, reset_expires = NULL WHERE id = ? AND reset_token = ?');
                $clear->execute([(int)$customer['id'], $tokenHash]);
            }
            return $acknowledgement();
        } catch (\Throwable $error) {
            // Do not disclose whether an account exists or log identity/token values.
            error_log('DT password reset request processing failed.');
            return $acknowledgement();
        }
    }

    /** Request email recovery for an active, recognized admin account without exposing account existence. */
    public static function requestAdminPasswordReset(string $email): array
    {
        $email = trim($email);
        $acknowledgement = static fn(): array => [
            'success' => true,
            'message' => 'If an active administrator account matches this email, recovery instructions will be sent when delivery is available.'
        ];
        $unavailable = static fn(): array => [
            'success' => false,
            'error' => 'admin_password_reset_delivery_unavailable',
            'message' => 'Administrator email recovery is temporarily unavailable. Contact an authorized super administrator or the hosting account owner.'
        ];

        if (!MailService::isConfigured()) return $unavailable();
        if ($email === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) return $acknowledgement();

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) return $unavailable();

        try {
            self::ensureUsersTable($pdo);
            $stmt = $pdo->prepare("SELECT id, name, email, phone, role, status FROM users WHERE LOWER(email) = LOWER(?) ORDER BY id DESC");
            $stmt->execute([$email]);
            $user = null;
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $candidate) {
                if (strcasecmp((string)($candidate['email'] ?? ''), $email) === 0) {
                    $user = $candidate;
                    break;
                }
            }
            if (!$user || ($user['status'] ?? 'active') !== 'active') return $acknowledgement();

            require_once __DIR__ . '/AdminSecurityManager.php';
            if (!in_array(strtolower((string)($user['role'] ?? '')), AdminSecurityManager::ADMIN_ROLES, true)) return $acknowledgement();

            // The environment bootstrap credential is re-applied during sign-in;
            // email recovery must never issue a conflicting password for it.
            $bootstrapEmail = strtolower(trim((string)(getenv('ADMIN_EMAIL') ?: '')));
            $bootstrapPass = (string)(getenv('ADMIN_PASSWORD') ?: '');
            $bootstrapPhone = PhoneNumber::normalizeIndianMobile((string)(getenv('ADMIN_PHONE') ?: '')) ?? '';
            $candidateEmail = strtolower(trim((string)($user['email'] ?? '')));
            $candidatePhone = PhoneNumber::normalizeIndianMobile((string)($user['phone'] ?? '')) ?? '';
            if ($bootstrapPass !== '' && $bootstrapEmail !== '' && hash_equals($bootstrapEmail, $candidateEmail)) return $acknowledgement();
            if ($bootstrapPass !== '' && $bootstrapPhone !== '' && $candidatePhone !== '' && hash_equals($bootstrapPhone, $candidatePhone)) return $acknowledgement();

            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $save = $pdo->prepare('UPDATE users SET reset_token = ?, reset_expires = DATE_ADD(NOW(), INTERVAL 30 MINUTE) WHERE id = ? AND status = \'active\'');
                $save->execute([$tokenHash, (int)$user['id']]);
            } else {
                $save = $pdo->prepare('UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ? AND status = \'active\'');
                $save->execute([$tokenHash, gmdate('Y-m-d H:i:s', time() + 1800), (int)$user['id']]);
            }
            if ($save->rowCount() !== 1) return $acknowledgement();

            if (!MailService::sendAdminPasswordResetLink((string)$user['email'], $token)) {
                $clear = $pdo->prepare('UPDATE users SET reset_token = NULL, reset_expires = NULL WHERE id = ? AND reset_token = ?');
                $clear->execute([(int)$user['id'], $tokenHash]);
            }
            return $acknowledgement();
        } catch (\Throwable $error) {
            error_log('DT administrator password reset request processing failed.');
            return $acknowledgement();
        }
    }

    /** Consume a one-time admin recovery token, update credentials, and revoke every live admin session atomically. */
    public static function resetAdminPassword(string $token, string $newPassword): array
    {
        $token = trim($token);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return ['success' => false, 'error' => 'invalid_or_expired_reset_token', 'message' => 'This administrator reset link is invalid or expired. Request a new link and try again.'];
        }
        if (trim($newPassword) === '' || strlen($newPassword) < 8 || strlen($newPassword) > 72) {
            return ['success' => false, 'error' => 'invalid_password', 'message' => 'Choose a non-blank password of 8 to 72 UTF-8 bytes.'];
        }

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            return ['success' => false, 'error' => 'storage_unavailable', 'message' => 'The administrator password could not be changed because secure account storage is unavailable.'];
        }

        $ownsTransaction = false;
        try {
            self::ensureUsersTable($pdo);
            if (!$pdo->inTransaction()) {
                $pdo->beginTransaction();
                $ownsTransaction = true;
            }
            require_once __DIR__ . '/AdminSecurityManager.php';
            $roles = AdminSecurityManager::ADMIN_ROLES;
            $rolePlaceholders = implode(',', array_fill(0, count($roles), '?'));
            $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
            $expiryCheck = $driver === 'mysql' ? 'NOW()' : 'CURRENT_TIMESTAMP';
            $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
            $lookup = $pdo->prepare("SELECT id FROM users WHERE reset_token = ? AND reset_expires > {$expiryCheck} AND status = 'active' AND role IN ({$rolePlaceholders}) LIMIT 1{$lock}");
            $lookup->execute(array_merge([hash('sha256', $token)], $roles));
            $user = $lookup->fetch(\PDO::FETCH_ASSOC);
            if (!$user) {
                if ($ownsTransaction) $pdo->rollBack();
                return ['success' => false, 'error' => 'invalid_or_expired_reset_token', 'message' => 'This administrator reset link is invalid or expired. Request a new link and try again.'];
            }

            $hash = password_hash($newPassword, PASSWORD_BCRYPT);
            $update = $pdo->prepare("UPDATE users SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ? AND reset_token = ? AND reset_expires > {$expiryCheck} AND status = 'active'");
            $update->execute([$hash, (int)$user['id'], hash('sha256', $token)]);
            if ($update->rowCount() !== 1) throw new \RuntimeException('Recovery token was not consumed exactly once.');

            $security = new AdminSecurityManager($pdo);
            if ($security->revokeAllOtherSessions((int)$user['id'], '', 'Password recovery') === null) {
                throw new \RuntimeException('Administrator sessions could not be revoked.');
            }
            $metadata = json_encode(['user_id' => (int)$user['id'], 'method' => 'email_recovery'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (!is_string($metadata)) throw new \RuntimeException('Administrator reset audit metadata could not be encoded.');
            $createdAt = $driver === 'mysql' ? 'NOW()' : 'CURRENT_TIMESTAMP';
            $audit = $pdo->prepare("INSERT INTO security_events (category, severity, actor_id, actor_name, description, metadata_json, ip_address, user_agent, created_at) VALUES ('password_changed', 'warning', ?, 'Password recovery', 'Administrator password reset completed by email recovery.', ?, ?, ?, {$createdAt})");
            $audit->execute([
                (int)$user['id'],
                $metadata,
                substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45),
                substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Password recovery'), 0, 1000)
            ]);
            if ($ownsTransaction) $pdo->commit();
            return ['success' => true, 'message' => 'Administrator password changed. Sign in using the new password.'];
        } catch (\Throwable $error) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            error_log('DT administrator password reset failed.');
            return ['success' => false, 'error' => 'admin_password_reset_failed', 'message' => 'The administrator password could not be changed. Request a new link or contact an authorized super administrator.'];
        }
    }

    /**
     * Reset Password using Token
     */
    public static function resetPassword(string $token, string $newPassword): array
    {
        $token = trim($token);
        if (empty($token)) {
            return ['success' => false, 'message' => 'Invalid reset token.'];
        }
        
        $passwordError = self::passwordLengthError($newPassword);
        if ($passwordError !== null) {
            $passwordError['message'] = str_replace('Password', 'New password', $passwordError['message']);
            return $passwordError;
        }

        $pdo = Database::getConnection();
        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
                $upd = $pdo->prepare("
                    UPDATE customers 
                    SET password_hash = ?, reset_token = NULL, reset_expires = NULL 
                    WHERE (reset_token = ? OR reset_token = ?) AND reset_expires > NOW()
                ");
                // Consume and apply the token in one statement so concurrent
                // replays cannot reuse it and stale tokens cannot report success.
                // New requests store only SHA-256 digests. The second predicate
                // permits one-time redemption of legacy raw tokens during migration.
                $upd->execute([$newHash, hash('sha256', $token), $token]);
                if ($upd->rowCount() !== 1) {
                    return ['success' => false, 'message' => 'Invalid or expired reset token. Please request a new one.'];
                }

                return ['success' => true, 'message' => 'Password has been reset successfully. You can now sign in with your new password.'];
            } catch (\Exception $e) {
                error_log('DT password reset completion failed: ' . $e->getMessage());
                return ['success' => false, 'message' => 'Password reset failed. Please try again shortly.'];
            }
        }

        return ['success' => false, 'message' => 'Password reset is temporarily unavailable. Please try again shortly.'];
    }

    /**
     * Generate CSRF Token
     */
    public static function generateCsrfToken(): string
    {
        self::initSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Validate CSRF Token
     */
    public static function validateCsrfToken(?string $token): bool
    {
        self::initSession();
        if (empty($token) || empty($_SESSION['csrf_token'])) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }

    /**
     * IDOR Access Control: Check if user has permission to view an order
     */
    public static function canAccessOrder(int $orderId, ?int $userId, string $userRole = 'customer'): bool
    {
        if (in_array($userRole, ['super_admin', 'admin', 'order_manager'])) {
            return true;
        }
        if (empty($userId)) {
            return false;
        }

        $pdo = Database::getConnection();
        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $pdo->prepare("SELECT customer_id FROM orders WHERE id = ? LIMIT 1");
                $stmt->execute([$orderId]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                return $row && (int)$row['customer_id'] === $userId;
            } catch (\Exception $e) {
                return false;
            }
        }
        return true;
    }
}

