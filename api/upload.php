<?php
/**
 * api/upload.php — Secure Media & Image Upload API
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();

require_once __DIR__ . '/_guard.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
    exit;
}

// Admin-only. The single caller is the admin product gallery
// (admin/products/assets/js/product-gallery.js). This endpoint writes files into
// a web-served directory, so leaving it open to anonymous POSTs let any visitor
// fill the disk — and, combined with the extension bug fixed below, drop a
// executable file onto the site.
dt_api_require_admin('upload media');
dt_api_require_csrf();

try {
    $uploadedFile = $_FILES['file'] ?? ($_FILES['image'] ?? ($_FILES['media'] ?? null));
    if (!is_array($uploadedFile)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'No file uploaded.']);
        exit;
    }

    $uploadError = $uploadedFile['error'] ?? null;
    $tmpName = $uploadedFile['tmp_name'] ?? null;
    $reportedSize = $uploadedFile['size'] ?? null;
    if (!is_int($uploadError) || $uploadError !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'The file could not be uploaded. Please try again.']);
        exit;
    }
    if (!is_string($tmpName) || $tmpName === '' || !is_uploaded_file($tmpName)
        || !is_int($reportedSize) || $reportedSize < 1) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'The uploaded file is invalid or empty.']);
        exit;
    }

    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
        'video/mp4'  => 'mp4',
    ];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo === false) {
        throw new RuntimeException('File type detection is unavailable.');
    }
    $mimeType = finfo_file($finfo, $tmpName);
    finfo_close($finfo);

    if (!is_string($mimeType) || !isset($allowedMimes[$mimeType])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unsupported file type. Upload a JPG, PNG, WebP, GIF, or MP4 file.']);
        exit;
    }

    // Limit file size (max 25MB for videos, 10MB for images)
    $maxBytes = strpos($mimeType, 'video') !== false ? 26214400 : 10485760;
    if ($reportedSize > $maxBytes) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'File size exceeds maximum allowed limit.']);
        exit;
    }

    // The extension is derived from the VERIFIED content type, never from the
    // uploaded filename. It used to be taken straight from the client:
    //     $ext = pathinfo($uploadedFile['name'], PATHINFO_EXTENSION);
    // A file can be a valid PNG (so finfo reports image/png and the type check
    // passes) while also containing PHP code in a metadata chunk. Named
    // "x.php", it was written as dt_<date>_<rand>.php into a web-served
    // directory — a remote code execution path.
    $ext = $allowedMimes[$mimeType];
    $safeName = 'dt_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;

    $uploadDir = __DIR__ . '/../assets/images/uploads';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        throw new RuntimeException('Upload directory could not be created.');
    }

    // Defence in depth: even if a bad name ever reaches this directory, refuse
    // to let the web server treat anything in it as a script.
    $htaccess = $uploadDir . '/.htaccess';
    if (!is_file($htaccess)) {
        $guardContents = implode("\n", [
            '# Uploads are data, never code.',
            'php_flag engine off',
            '<FilesMatch "\.(php|php[0-9]|phtml|phar|pl|py|cgi|asp|aspx|sh)$">',
            '    Require all denied',
            '</FilesMatch>',
            ''
        ]);
        if (@file_put_contents($htaccess, $guardContents, LOCK_EX) === false) {
            throw new RuntimeException('Upload directory protection could not be installed.');
        }
    }

    $destination = $uploadDir . '/' . $safeName;
    if (move_uploaded_file($tmpName, $destination)) {
        $publicUrl = '/assets/images/uploads/' . $safeName;
        echo json_encode([
            'success' => true,
            'url' => $publicUrl,
            'filename' => $safeName,
            'mime' => $mimeType,
            'size' => $reportedSize,
            'message' => 'File uploaded successfully!'
        ], JSON_PRETTY_PRINT);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to save uploaded file.']);
    }

} catch (\Throwable $e) {
    dt_api_error_response($e, 500, 'upload_api');
}
