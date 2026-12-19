<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class CustomerApiPhoneValidationTest extends TestCase
{
    public function testInvalidScalarPhoneIsRejectedByCustomerApi(): void
    {
        $apiPath = dirname(__DIR__, 2) . '/api/customers.php';
        $script = "<?php\n"
            . "register_shutdown_function(static function (): void {\n"
            . "    \$body = ob_get_level() > 0 ? ob_get_clean() : '';\n"
            . "    echo json_encode(['status' => http_response_code(), 'body' => \$body]);\n"
            . "});\n"
            . "ob_start();\n"
            . "\$_SERVER = ['REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost', 'SCRIPT_NAME' => '/api/customers.php'];\n"
            . "\$_POST = ['action' => 'update', 'phone' => '123'];\n"
            . "\$_GET = [];\n"
            . "\$_REQUEST = \$_POST;\n"
            . 'require ' . var_export($apiPath, true) . ";\n";

        $pipes = [];
        $process = proc_open(PHP_BINARY, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);

        $this->assertIsResource($process, 'Could not start the PHP endpoint test process.');
        fwrite($pipes[0], $script);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        $this->assertSame(0, $exitCode, 'Customer API subprocess failed: ' . $stderr);
        $response = json_decode((string)$stdout, true);
        $this->assertIsArray($response, 'Customer API subprocess did not return its captured response.');
        $this->assertSame(400, $response['status'] ?? null);

        $body = json_decode((string)($response['body'] ?? ''), true);
        $this->assertIsArray($body);
        $this->assertSame('invalid_phone', $body['error'] ?? null);
        $this->assertSame('phone', $body['field'] ?? null);
    }
}
