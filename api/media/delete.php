<?php
/**
 * api/media/delete.php — Delete an uploaded media file
 * DT Brand's & Jai Hanuman Tex
 *
 * The media library's Delete button used to only remove the DOM card — the
 * file stayed on disk forever. This endpoint unlinks the real file, but only
 * for filenames that actually live inside assets/images/uploads/ and only
 * for a logged-in admin. The basename() + realpath() containment check is
 * what stops "../.env" or "src/Database.php" style traversal.
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/MediaReferenceGuard.php';
require_once __DIR__ . '/../_guard.php';

use DTBrand\Database;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

dt_api_require_admin('delete media files');
dt_api_require_csrf();

$rawFilename = $_POST['filename'] ?? null;
$filename = is_string($rawFilename) ? trim($rawFilename) : '';
$allowedExtensions = ['avif', 'gif', 'jpg', 'jpeg', 'mp4', 'png', 'svg', 'webp'];
$extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
if ($filename === '' || strlen($filename) > 255 || basename($filename) !== $filename
    || str_contains($filename, '/') || str_contains($filename, '\\')
    || $filename === '.htaccess' || !in_array($extension, $allowedExtensions, true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid filename is required.']);
    exit;
}

$uploadDir = realpath(__DIR__ . '/../../assets/images/uploads');
if ($uploadDir === false) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'The uploads directory does not exist.']);
    exit;
}

$target = realpath($uploadDir . DIRECTORY_SEPARATOR . $filename);
if ($target === false || strpos($target, $uploadDir . DIRECTORY_SEPARATOR) !== 0 || basename($target) !== $filename) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'File not found inside the uploads directory.']);
    exit;
}

// Never delete the PHP engine guard itself.
if (basename($target) === '.htaccess') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Refusing to delete the uploads .htaccess guard.']);
    exit;
}

if (!is_file($target)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'No such file: ' . $filename]);
    exit;
}

$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'database_unavailable', 'message' => 'Media references could not be checked. Try again when the database is available.']);
    exit;
}

try {
    $references = \DTBrand\MediaReferenceGuard::findReferences($pdo, $filename);
} catch (\Throwable $e) {
    error_log('Media reference check failed: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'media_reference_check_failed', 'message' => 'Media references could not be checked. The file was not deleted.']);
    exit;
}
if ($references !== []) {
    http_response_code(409);
    echo json_encode([
        'success' => false,
        'error' => 'media_in_use',
        'references' => count($references),
        'message' => 'This file is still used by catalog or site content. Remove those references first.'
    ]);
    exit;
}

if (!@unlink($target)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'The server refused to delete the file (permissions?).']);
    exit;
}

echo json_encode(['success' => true, 'filename' => $filename, 'message' => 'File deleted.']);
