<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/AdminSecurityManager.php';

use DTBrand\AdminSecurityManager;
use DTBrand\Database;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, password_hash TEXT, role TEXT, status TEXT, last_login TEXT, reset_token TEXT, reset_expires TEXT, created_at TEXT)");
$pdo->exec("INSERT INTO users (id, name, email, phone, password_hash, role, status) VALUES (1, 'Owner', 'owner@example.test', NULL, '', 'super_admin', 'active'), (2, 'Second Owner', 'second@example.test', NULL, '', 'super_admin', 'active')");
$pdo->exec("CREATE TABLE admin_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id TEXT UNIQUE, user_id INTEGER, user_name TEXT, role TEXT, ip_address TEXT, user_agent TEXT, device_type TEXT, location TEXT, status TEXT, last_activity TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE admin_login_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, attempted_identity TEXT, ip_address TEXT, user_agent TEXT, status TEXT, failure_reason TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE security_events (id INTEGER PRIMARY KEY AUTOINCREMENT, category TEXT, severity TEXT, actor_id INTEGER, actor_name TEXT, description TEXT, metadata_json TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT)");

Database::setPdo($pdo, false);
if (session_status() === PHP_SESSION_NONE) {
    session_id('session-revocation-test');
    session_start();
}
$_SESSION = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Owner', 'role' => 'super_admin']];

$manager = AdminSecurityManager::getInstance();
$recorded = $manager->recordSession(1, 'Owner', 'super_admin', session_id(), '127.0.0.1', 'Test Agent');
$checks = [
    'login creates a persistent session record' => $recorded,
    'active session validates' => AdminSecurityManager::validateCurrentAdminSession(),
];
require_once __DIR__ . '/../config/session.php';
$previousSessionId = session_id();
$_SESSION['_created'] = time() - 1801;
dt_session_start();
$rotatedSessionId = session_id();
$checks['scheduled PHP session rotation changes the session ID and records its predecessor'] = $rotatedSessionId !== $previousSessionId
    && ($_SESSION['_dt_admin_rotated_from_session_id'] ?? null) === $previousSessionId;
$checks['valid periodic rotation moves the existing registry row and remains authenticated'] = AdminSecurityManager::validateCurrentAdminSession();
$rotatedRecord = $pdo->prepare('SELECT status FROM admin_sessions WHERE session_id = ? AND user_id = ?');
$rotatedRecord->execute([$rotatedSessionId, 1]);
$checks['rotated registry row follows the new PHP session ID'] = $rotatedRecord->fetchColumn() === 'active';
$checks['periodic rotation marker is cleared after registry validation'] = !isset($_SESSION['_dt_admin_rotated_from_session_id']);
$pdo->prepare('DELETE FROM admin_sessions WHERE session_id = ? AND user_id = ?')->execute([session_id(), 1]);
$checks['admin session without a registry row is denied'] = !AdminSecurityManager::validateCurrentAdminSession();
$missingRegistryCount = $pdo->prepare('SELECT COUNT(*) FROM admin_sessions WHERE session_id = ? AND user_id = ?');
$missingRegistryCount->execute([session_id(), 1]);
$checks['validation does not recreate a missing admin session row'] = (int)$missingRegistryCount->fetchColumn() === 0;
$recorded = $manager->recordSession(1, 'Owner', 'super_admin', session_id(), '127.0.0.1', 'Test Agent');
$checks['fresh login can register a new active admin session'] = $recorded;
$checks['freshly registered session validates'] = AdminSecurityManager::validateCurrentAdminSession();
$checks['explicit revocation succeeds'] = $manager->revokeSession(session_id(), 'Owner');
$checks += [
    'revoked session is denied' => !AdminSecurityManager::validateCurrentAdminSession(),
    'revoking a nonexistent or already revoked session reports false' => !$manager->revokeSession(session_id(), 'Owner'),
    'bulk revocation preserves zero as a valid count' => $manager->revokeAllOtherSessions(1, session_id(), 'Owner') === 0,
    'global session revocation refuses a missing keep-session identifier' => $manager->revokeAllOtherAdminSessions('', 'Owner', 1) === null,
];
$firstRevokeAudit = $pdo->query("SELECT description, metadata_json FROM security_events WHERE category = 'session_revoked' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$firstRevokeMetadata = json_decode((string)($firstRevokeAudit['metadata_json'] ?? ''), true);
$checks['session revocation audit stores a one-way fingerprint instead of the raw session token'] = is_array($firstRevokeMetadata)
    && hash_equals(hash('sha256', session_id()), (string)($firstRevokeMetadata['session_fingerprint'] ?? ''))
    && !str_contains((string)($firstRevokeAudit['description'] ?? ''), session_id())
    && !str_contains((string)($firstRevokeAudit['metadata_json'] ?? ''), session_id());

$pdo->prepare("UPDATE admin_sessions SET status = 'active' WHERE session_id = ?")->execute([session_id()]);
$roleUpdate = $manager->updateAdminUser(1, ['name' => 'Owner', 'email' => 'owner@example.test', 'role' => 'manager'], 'Second Owner');
$checks['role change succeeds with another active Super Admin present'] = !empty($roleUpdate['success']);
$checks['role change revokes the old admin session'] = $manager->isSessionRevoked(session_id());
$checks['revoked role-change session is denied'] = !AdminSecurityManager::validateCurrentAdminSession();
$pdo->prepare("UPDATE admin_sessions SET status = 'active', role = 'super_admin' WHERE session_id = ?")->execute([session_id()]);
$checks['role change invalidates the old signed-in role'] = !AdminSecurityManager::validateCurrentAdminSession();
$pdo->exec("UPDATE users SET role = 'super_admin', status = 'inactive' WHERE id = 1");
$checks['inactive admin account is denied'] = !AdminSecurityManager::validateCurrentAdminSession();

$pdo->exec("UPDATE users SET status = 'active' WHERE id = 1");
$pdo->prepare("UPDATE admin_sessions SET role = 'super_admin', status = 'active' WHERE session_id = ?")->execute([session_id()]);
$_SESSION = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Owner', 'role' => 'super_admin']];
$manager->recordSession(2, 'Second Owner', 'super_admin', 'other-admin-session', '127.0.0.2', 'Test Agent');
$globalRevokedCount = $manager->revokeAllOtherAdminSessions(session_id(), 'Owner', 1);
$otherSessionStatus = $pdo->query("SELECT status FROM admin_sessions WHERE session_id = 'other-admin-session'")->fetchColumn();
$currentSessionStatus = $pdo->prepare('SELECT status FROM admin_sessions WHERE session_id = ?');
$currentSessionStatus->execute([session_id()]);
$checks['global bulk revocation includes other admins sessions'] = $globalRevokedCount === 1 && $otherSessionStatus === 'revoked';
$checks['global bulk revocation preserves the current session'] = $currentSessionStatus->fetchColumn() === 'active';
$pdo->prepare("INSERT INTO admin_sessions (session_id, user_id, user_name, role, ip_address, user_agent, device_type, location, status, last_activity, created_at) VALUES (?, 1, 'Owner', 'super_admin', '127.0.0.4', 'Test Agent', 'desktop', 'Test', 'active', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)")->execute(['manual-reset-revocation']);
$pdo->prepare('UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = 1')->execute(['pending-admin-reset-digest', date('Y-m-d H:i:s', time() + 300)]);
$manualReset = $manager->resetUserPassword(1, 'ManualAdminPassword!123', 'Owner');
$manualSessionStatus = $pdo->query("SELECT status FROM admin_sessions WHERE session_id = 'manual-reset-revocation'")->fetchColumn();
$manualResetToken = $pdo->query('SELECT reset_token FROM users WHERE id = 1')->fetchColumn();
$manualResetHash = $pdo->query('SELECT password_hash FROM users WHERE id = 1')->fetchColumn();
$checks['manual admin password reset clears recovery tokens and revokes active sessions'] = !empty($manualReset['success']) && $manualSessionStatus === 'revoked' && $manualResetToken === null && password_verify('ManualAdminPassword!123', (string)$manualResetHash);
$manager->recordSession(2, 'Second Owner', 'super_admin', 'record-id-revocation', '127.0.0.2', 'Test Agent');
$recordIdQuery = $pdo->prepare("SELECT id FROM admin_sessions WHERE session_id = 'record-id-revocation'");
$recordIdQuery->execute();
$revocationRecordId = (int)$recordIdQuery->fetchColumn();
$recordIdRevoked = $manager->revokeSessionByRecordId($revocationRecordId, 'Owner');
$recordIdStatus = $pdo->prepare('SELECT status FROM admin_sessions WHERE id = ?');
$recordIdStatus->execute([$revocationRecordId]);
$checks['session can be revoked by saved row id without returning its token'] = $revocationRecordId > 0 && $recordIdRevoked && $recordIdStatus->fetchColumn() === 'revoked';
$pdo->exec("INSERT INTO admin_sessions (session_id, user_id, user_name, role, ip_address, user_agent, device_type, location, status, last_activity, created_at) VALUES ('stale-idle-session', 2, 'Second Owner', 'super_admin', '127.0.0.3', 'Test Agent', 'desktop', 'Test', 'active', datetime('now', '-3 hours'), datetime('now', '-4 hours'))");
$manager->recordSession(2, 'Second Owner', 'super_admin', 'active-redacted-session', '127.0.0.4', 'Test Agent');
$activeSessionRows = $manager->getActiveSessions();
$staleRowStatus = $pdo->query("SELECT status FROM admin_sessions WHERE session_id = 'stale-idle-session'")->fetchColumn();
$checks['session list marks records beyond the 2-hour idle timeout expired'] = $staleRowStatus === 'expired' && !in_array('stale-idle-session', array_column($activeSessionRows, 'session_id'), true);
$checks['active session data omits raw session token values'] = $activeSessionRows !== [] && !array_key_exists('session_id', $activeSessionRows[0]);
$manager->recordSession(2, 'Second Owner', 'super_admin', 'explicit-status-session', '127.0.0.2', 'Test Agent');
$explicitDeactivate = $manager->setUserStatus(2, 'inactive', 'Owner');
$explicitSessionStatus = $pdo->query("SELECT status FROM admin_sessions WHERE session_id = 'explicit-status-session'")->fetchColumn();
$checks['explicit status update deactivates account and revokes active sessions'] = !empty($explicitDeactivate['success']) && ($explicitDeactivate['status'] ?? '') === 'inactive' && $explicitSessionStatus === 'revoked';
$alreadyInactive = $manager->setUserStatus(2, 'inactive', 'Owner');
$checks['explicit status update is idempotent when target already matches'] = !empty($alreadyInactive['success']) && ($alreadyInactive['status'] ?? '') === 'inactive';
$reactivate = $manager->setUserStatus(2, 'active', 'Owner');
$checks['explicit status update can reactivate an account'] = !empty($reactivate['success']) && ($reactivate['status'] ?? '') === 'active';
$pdo->exec("UPDATE users SET role = 'admin' WHERE id = 2");
$lastRoleChange = $manager->updateAdminUser(1, ['name' => 'Owner', 'email' => 'owner@example.test', 'role' => 'manager'], 'Owner');
$checks['last active Super Admin cannot be demoted'] = empty($lastRoleChange['success']) && !$pdo->inTransaction();
$lastDeactivation = $manager->toggleUserStatus(1, 'Owner');
$checks['last active Super Admin cannot be deactivated'] = empty($lastDeactivation['success']) && !$pdo->inTransaction();
$lastDelete = $manager->deleteAdminUser(1, 'Owner');
$checks['last active Super Admin cannot be deleted'] = empty($lastDelete['success']) && !$pdo->inTransaction();
$pdo->exec("UPDATE users SET role = 'super_admin' WHERE id = 2");
require_once __DIR__ . '/../src/Auth.php';
\DTBrand\Auth::adminLogout();
$logoutStatus = $pdo->prepare('SELECT status FROM admin_sessions WHERE session_id = ?');
$logoutStatus->execute([session_id()]);
$checks['logout revokes the persistent session record'] = $logoutStatus->fetchColumn() === 'revoked';

require_once __DIR__ . '/../src/Auth.php';
$loginPassword = '  StrongTestPassword!42  ';
$pdo->prepare('UPDATE users SET password_hash = ?, status = ? WHERE id = 2')->execute([password_hash($loginPassword, PASSWORD_BCRYPT), 'active']);
$_SESSION['csrf_token'] = 'pre-auth-csrf-token';
$previousSessionId = session_id();
$loginResult = \DTBrand\Auth::adminLogin('second@example.test', $loginPassword);
$authenticatedSessionId = session_id();
$authenticatedSessionStatus = $pdo->prepare('SELECT status FROM admin_sessions WHERE session_id = ? AND user_id = 2');
$authenticatedSessionStatus->execute([$authenticatedSessionId]);
$successAudit = $pdo->prepare("SELECT COUNT(*) FROM admin_login_audit WHERE user_id = 2 AND status = 'success'");
$successAudit->execute();
$checks['admin login rotates the PHP session identifier'] = !empty($loginResult['success']) && $authenticatedSessionId !== $previousSessionId;
$checks['admin login verifies the exact password including surrounding spaces'] = !empty($loginResult['success']);
$checks['admin login persists session before reporting success'] = $authenticatedSessionStatus->fetchColumn() === 'active';
$checks['successful admin login writes an audit record'] = (int)$successAudit->fetchColumn() === 1;
$checks['admin login rotates the CSRF token'] = !hash_equals('pre-auth-csrf-token', (string)($_SESSION['csrf_token'] ?? ''));
\DTBrand\Auth::adminLogout();
$loginLogoutStatus = $pdo->prepare('SELECT status FROM admin_sessions WHERE session_id = ? AND user_id = 2');
$loginLogoutStatus->execute([$authenticatedSessionId]);
$checks['successful login session is revoked on logout'] = $loginLogoutStatus->fetchColumn() === 'revoked';

$pdo->exec('CREATE TABLE admins (id INTEGER PRIMARY KEY, name TEXT, email TEXT, password TEXT, role TEXT)');
$legacyPassword = 'LegacyOldPassword!24';
$pdo->prepare('INSERT INTO admins (id, name, email, password, role) VALUES (1, ?, ?, ?, ?)')->execute([
    'Second Owner', 'second@example.test', password_hash($legacyPassword, PASSWORD_BCRYPT), 'super_admin'
]);
$authoritativeHash = (string)$pdo->query('SELECT password_hash FROM users WHERE id = 2')->fetchColumn();
$legacyPasswordLogin = \DTBrand\Auth::adminLogin('second@example.test', $legacyPassword);
$hashAfterLegacyAttempt = (string)$pdo->query('SELECT password_hash FROM users WHERE id = 2')->fetchColumn();
$failedAudit = $pdo->prepare("SELECT COUNT(*) FROM admin_login_audit WHERE user_id = 2 AND status = 'failed_password'");
$failedAudit->execute();
$checks['stale legacy password cannot bypass the current users password hash'] = empty($legacyPasswordLogin['success'])
    && hash_equals($authoritativeHash, $hashAfterLegacyAttempt)
    && !\DTBrand\Auth::isAdminLoggedIn();
$checks['rejected stale password attempt is written to the login audit'] = (int)$failedAudit->fetchColumn() === 1;

$pdo->exec("CREATE TRIGGER reject_admin_session_insert BEFORE INSERT ON admin_sessions BEGIN SELECT RAISE(FAIL, 'session storage write rejected'); END");
$_SESSION = ['csrf_token' => 'pre-auth-csrf-token'];
$failedLogin = \DTBrand\Auth::adminLogin('second@example.test', $loginPassword);
$checks['admin login does not claim success when session persistence fails'] = empty($failedLogin['success']) && !\DTBrand\Auth::isAdminLoggedIn();

Database::setPdo(null, true);
$_SESSION = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Owner', 'role' => 'super_admin']];
$checks['admin authentication fails closed when persistent database is unavailable'] = !AdminSecurityManager::validateCurrentAdminSession();

$failed = array_keys(array_filter($checks, static fn($passed) => !$passed));
foreach ($checks as $label => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . "\n";
}
if ($failed !== []) exit(1);
echo 'Admin session revocation tests passed: ' . count($checks) . " assertions.\n";
