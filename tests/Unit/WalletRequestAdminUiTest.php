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
}
