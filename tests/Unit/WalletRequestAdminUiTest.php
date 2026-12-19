<?php

declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class WalletRequestAdminUiTest extends TestCase
{
    private function source(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../admin/payments/wallet-requests.php');
    }

    private function apiSource(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../api/reseller.php');
    }

    private function helperSource(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../api/_b2b_helpers.php');
    }

    public function testUnavailableStorageAndFailedReadsAreNotPresentedAsAnEmptyQueue(): void
    {
        $source = $this->source();

        $this->assertStringContainsString('$walletDataStatus = \'unavailable\'', $source);
        $this->assertStringContainsString('$walletDataStatus = \'database\'', $source);
        $this->assertStringContainsString('$walletDataStatus = \'query_error\'', $source);
        $this->assertStringContainsString('$walletDataStatus !== \'database\'', $source);
        $this->assertStringContainsString('The queue is not confirmed empty.', $source);
        $this->assertStringContainsString('if(!Array.isArray(data.requests)) throw new Error(', $source);
        $this->assertStringContainsString('A wallet request has invalid review data.', $source);
    }

    public function testSettlementRequiresAReviewedImpactSummaryAndDoesNotUseNativeConfirm(): void
    {
        $source = $this->source();

        $this->assertStringContainsString('<dialog id="walletConfirmDialog"', $source);
        $this->assertStringContainsString('walletDialog.showModal()', $source);
        $this->assertStringContainsString('Secure confirmation is unavailable in this browser. No wallet change was made.', $source);
        $this->assertStringNotContainsString('window.confirm', $source);
        $this->assertStringContainsString('Approving this top-up immediately credits the wallet.', $source);
        $this->assertStringContainsString('Approving this payout immediately debits the wallet', $source);
        $this->assertStringContainsString('Rejecting this payout releases its pending reservation.', $source);
        $this->assertStringContainsString('Rejecting this top-up leaves the wallet balance unchanged', $source);
    }

    public function testSettlementRemainsCsrfProtectedAndPreventsDuplicateSubmissions(): void
    {
        $source = $this->source();

        $this->assertStringContainsString("action:'admin_settle_wallet_request'", $source);
        $this->assertStringContainsString('csrf_token:walletCsrfToken', $source);
        $this->assertStringContainsString('if(!walletCanApprove||!request||walletSettlementBusy)return;', $source);
        $this->assertStringContainsString('submitButton.disabled=true', $source);
        $this->assertStringContainsString("checkCurrentPermission('payments', 'approve')", $source);
    }

    public function testWalletSettlementRequiresPersistentAuditInsideItsBalanceTransaction(): void
    {
        $api = $this->apiSource();
        $helpers = $this->helperSource();
        $routeStart = strpos($api, "if (\$action === 'admin_settle_wallet_request')");
        $routeEnd = strpos($api, "// ── 1. GET RESELLER DASHBOARD", $routeStart ?: 0);
        $route = $routeStart === false || $routeEnd === false ? '' : substr($api, $routeStart, $routeEnd - $routeStart);
        $helperStart = strpos($helpers, 'function dt_b2b_settle_wallet_request');
        $helperEnd = strpos($helpers, "if (!function_exists('dt_b2b_authorize_order_view'))", $helperStart ?: 0);
        $helper = $helperStart === false || $helperEnd === false ? '' : substr($helpers, $helperStart, $helperEnd - $helperStart);

        $this->assertNotSame('', $route, 'Wallet settlement API route exists.');
        $this->assertStringContainsString("'require_persistent' => true", $route);
        $this->assertStringContainsString('dt_b2b_settle_wallet_request($pdo, $transactionId, $decision, $auditWriter)', $route);
        $this->assertStringNotContainsString('AuditManager::logQuick', $route);
        $this->assertStringContainsString("if (\$auditWriter(\$auditEvent) !== true)", $helper);
        $this->assertLessThan(strpos($helper, '$pdo->commit();'), strpos($helper, '$auditWriter($auditEvent)'));
        $this->assertStringContainsString("'error_code' => \$e->getCode() === 5601 ? 'audit_unavailable'", $helper);
    }

    public function testPendingQueueCanPageThroughEveryRequestAndShowsAccurateCounts(): void
    {
        $source = $this->source();
        $api = $this->apiSource();
        $helpers = $this->helperSource();
        $routeStart = strpos($api, "if (\$action === 'admin_wallet_requests')");
        $routeEnd = strpos($api, "if (\$action === 'admin_settle_wallet_request')", $routeStart ?: 0);
        $route = $routeStart === false || $routeEnd === false ? '' : substr($api, $routeStart, $routeEnd - $routeStart);

        $this->assertNotSame('', $route, 'Wallet request listing API route exists.');
        $this->assertStringContainsString("dt_api_require_module_permission('payments', 'view'", $route);
        $this->assertStringContainsString("preg_match('/^[1-9][0-9]{0,8}$/D'", $route);
        $this->assertStringContainsString('dt_b2b_list_pending_wallet_requests($pdo, $requestedPage)', $route);
        $this->assertStringContainsString("SELECT COUNT(*) FROM wallet_transactions wt INNER JOIN customers c", $helpers);
        $this->assertStringContainsString("LIMIT :page_size OFFSET :page_offset", $helpers);
        $this->assertStringContainsString("'pagination' => ['page' => \$page, 'page_size' => \$pageSize, 'total' => \$totalRequests, 'total_pages' => \$totalPages]", $helpers);
        $this->assertStringNotContainsString('LIMIT 200', $route);
        $this->assertStringContainsString('<nav id="walletPagination"', $source);
        $this->assertStringContainsString('aria-label="Wallet request pages"', $source);
        $this->assertStringContainsString('.wallet-pagination[hidden]{display:none}', $source);
        $this->assertStringContainsString('Showing ${first}–${last} of ${total} pending requests', $source);
        $this->assertStringContainsString('loadWalletRequests({page:walletCurrentPage+1})', $source);
        $this->assertStringContainsString('loadWalletRequests({page:walletCurrentPage-1})', $source);
        $this->assertStringContainsString('$walletPageSize = 50;', $source);
    }
}
