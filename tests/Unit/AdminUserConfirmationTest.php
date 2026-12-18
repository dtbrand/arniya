<?php

declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class AdminUserConfirmationTest extends TestCase
{
    private function source(string $path): string
    {
        return (string)file_get_contents(__DIR__ . '/../../' . $path);
    }

    public function testSensitiveStaffActionsUseStyledConfirmationAndFailClosed(): void
    {
        $source = $this->source('admin/users/users.js');

        $this->assertDoesNotMatchRegularExpression('/\bconfirm\s*\(/', $source);
        $this->assertStringContainsString("if (typeof window.dtShowConfirmModal !== 'function')", $source);
        $this->assertStringContainsString('No security action was taken.', $source);
        $this->assertStringContainsString('payload.response.ok && result && result.success === true', $source);
        $this->assertStringContainsString('dtSecurityActionsPending[requestKey]', $source);
        $this->assertStringContainsString('if (!actionSaved) delete dtSecurityActionsPending[requestKey];', $source);

        foreach (['toggle_user_status', 'delete_user', 'revoke_session', 'revoke_all_other_sessions'] as $action) {
            $this->assertStringContainsString("'{$action}'", $source);
        }
    }

    public function testAdminUserPagesLoadTheConfirmationProviderBeforeItsController(): void
    {
        foreach (['admin/users/index.php', 'admin/users/admins.php', 'admin/users/sessions.php'] as $path) {
            $source = $this->source($path);
            $provider = strpos($source, '/admin/assets/js/admin.js');
            $controller = strpos($source, '/admin/users/users.js');

            $this->assertNotFalse($provider, $path . ' loads the shared confirmation provider.');
            $this->assertNotFalse($controller, $path . ' loads the user controller.');
            $this->assertLessThan($controller, $provider, $path . ' loads the provider first.');
        }
    }
}
