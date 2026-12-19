<?php
/**
 * api/reviews.php — Customer Reviews & Rating Moderation API
 * Section 30 (Reviews Admin)
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/ProductCatalog.php';
require_once __DIR__ . '/../src/RateLimiter.php';
require_once __DIR__ . '/../src/ReviewManager.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\Database;
use DTBrand\Auth;
use DTBrand\ProductCatalog;
use DTBrand\ReviewManager;

Auth::initSession();

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $rawAction = $_GET['action'] ?? '';
    if (!is_string($rawAction)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be plain text.']);
        exit;
    }
    $action = trim($rawAction);
    if ($method === 'GET') {
        $integerLimits = ['id' => 10, 'review_id' => 10, 'product_id' => 10, 'rating' => 2, 'limit' => 10, 'offset' => 10];
        $textLimits = ['status' => 30, 'search' => 200];
        $invalidField = null;
        foreach ($integerLimits as $key => $maxDigits) {
            if (!array_key_exists($key, $_GET)) continue;
            $value = $_GET[$key];
            if (!(is_int($value) && $value >= 0) && !(is_string($value) && preg_match('/^[0-9]{1,' . $maxDigits . '}$/D', $value))) {
                $invalidField = $key;
                break;
            }
        }
        if ($invalidField === null) {
            foreach ($textLimits as $key => $maxLength) {
                if (!array_key_exists($key, $_GET)) continue;
                $value = $_GET[$key];
                if (!is_string($value) || strlen($value) > $maxLength) {
                    $invalidField = $key;
                    break;
                }
            }
        }
        if ($invalidField !== null) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $invalidField, 'message' => 'Review filter has an invalid format.']);
            exit;
        }
    }

    // ─────────────────────────────────────────────────────────────
    // 1. GET ENDPOINTS
    // ─────────────────────────────────────────────────────────────
    if ($method === 'GET') {
        // Admin CSV export uses the same filter semantics as the review list,
        // but is separately permission-gated and paginated to bound memory.
        if ($action === 'export') {
            dt_api_require_admin('export reviews');
            require_once __DIR__ . '/../src/AdminSecurityManager.php';
            $filters = ['status' => trim((string)($_GET['status'] ?? 'all'))];
            $productId = (int)($_GET['product_id'] ?? 0);
            $rating = (int)($_GET['rating'] ?? 0);
            if ($productId > 0) $filters['product_id'] = $productId;
            if ($rating >= 1 && $rating <= 5) $filters['rating'] = $rating;
            $search = trim((string)($_GET['search'] ?? ''));
            if ($search !== '') $filters['search'] = mb_substr($search, 0, 200);

            $pdo = Database::getConnection();
            if ($pdo === null || Database::isMockMode()) {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'review_data_unavailable', 'message' => 'Review export requires live review records.']);
                exit;
            }

            $startedTransaction = false;
            $out = false;
            try {
                if (!$pdo->inTransaction()) {
                    $pdo->beginTransaction();
                    $startedTransaction = true;
                }
                $expectedCount = ReviewManager::countReviews($filters);
                if ($expectedCount === null) throw new RuntimeException('The filtered review count is unavailable.');

                $out = fopen('php://temp/maxmemory:5242880', 'w+b');
                if ($out === false) throw new RuntimeException('A temporary export stream could not be created.');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Review ID', 'Product ID', 'Product', 'Customer', 'Rating', 'Title', 'Review', 'Status', 'Verified Buyer', 'City', 'Created At']);
                $exportedCount = 0;
                for ($offset = 0; $offset < $expectedCount; $offset += 500) {
                    $pageFilters = $filters;
                    $pageFilters['limit'] = 500;
                    $pageFilters['offset'] = $offset;
                    $reviews = ReviewManager::getReviews($pageFilters);
                    $status = ReviewManager::getDataStatus()['reviews'] ?? 'unknown';
                    if ($status !== 'database' || count($reviews) !== min(500, $expectedCount - $offset)) {
                        throw new RuntimeException('Review export became unavailable or incomplete while reading pages.');
                    }
                    foreach ($reviews as $review) {
                        $row = [
                            $review['id'] ?? '', $review['product_id'] ?? '', $review['product_title'] ?? '',
                            $review['customer_name'] ?? '', $review['rating'] ?? '', $review['review_title'] ?? '',
                            $review['review_text'] ?? '', $review['status'] ?? '',
                            !empty($review['verified_buyer']) ? 'Yes' : 'No', $review['city'] ?? '', $review['created_at'] ?? ''
                        ];
                        fputcsv($out, array_map(static function ($value): string {
                            return \DTBrand\AdminSecurityManager::sanitizeCsvValue((string)$value);
                        }, $row));
                        $exportedCount++;
                    }
                }
                if ($exportedCount !== $expectedCount) throw new RuntimeException('Review export row count did not match the database count.');
                if ($startedTransaction) $pdo->commit();
            } catch (\Throwable $e) {
                if ($startedTransaction && $pdo->inTransaction()) $pdo->rollBack();
                if (is_resource($out)) fclose($out);
                error_log('Review CSV export failed: ' . $e->getMessage());
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'review_export_incomplete', 'message' => 'Review records could not be verified as a complete export. No CSV was generated.']);
                exit;
            }

            rewind($out);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="dt-reviews-' . date('Ymd-Hi') . '.csv"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-cache, no-store, must-revalidate');
            fpassthru($out);
            fclose($out);
            exit;
        }

        // A. Statistics Endpoint
        if ($action === 'stats') {
            dt_api_require_admin('view reviews');
            $stats = ReviewManager::getReviewStats();
            if ((ReviewManager::getDataStatus()['stats'] ?? '') !== 'database') {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'review_data_unavailable', 'message' => 'Review statistics are temporarily unavailable.']);
                exit;
            }
            echo json_encode(['success' => true, 'stats' => $stats], JSON_PRETTY_PRINT);
            exit;
        }

        // B. Audit Logs Endpoint (Admin Only)
        if ($action === 'audit') {
            dt_api_require_admin('view review audit logs');
            if (Database::getConnection() === null || Database::isMockMode()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'review_data_unavailable', 'message' => 'Review audit records are temporarily unavailable.']);
                exit;
            }
            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
            $revId = isset($_GET['review_id']) ? (int)$_GET['review_id'] : null;
            $logs = ReviewManager::getAuditLogs($limit, $revId);
            echo json_encode(['success' => true, 'count' => count($logs), 'logs' => $logs], JSON_PRETTY_PRINT);
            exit;
        }

        // C. Single Review Inspector
        if ($action === 'inspect') {
            dt_api_require_admin('inspect reviews');
            if (Database::getConnection() === null || Database::isMockMode()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'review_data_unavailable', 'message' => 'Review records are temporarily unavailable.']);
                exit;
            }
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) {
                if (!headers_sent()) http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Valid review ID is required.']);
                exit;
            }
            $review = ReviewManager::getReviewById($id);
            if (!$review) {
                if (!headers_sent()) http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Review not found.']);
                exit;
            }
            echo json_encode(['success' => true, 'review' => $review], JSON_PRETTY_PRINT);
            exit;
        }

        // D. Filtered Review List (Supports Admin All/Pending/Rejected or Public Approved)
        $productId = (int)($_GET['product_id'] ?? 0);
        $rating = (int)($_GET['rating'] ?? 0);
        $statusParam = trim($_GET['status'] ?? '');
        $search = trim($_GET['search'] ?? '');
        $rawLimit = $_GET['limit'] ?? 50;
        $parsedLimit = (is_int($rawLimit) || (is_string($rawLimit) && preg_match('/^\d+$/D', $rawLimit))) ? filter_var($rawLimit, FILTER_VALIDATE_INT) : false;
        $limit = $parsedLimit === false ? 50 : max(1, min(100, $parsedLimit));
        $rawOffset = $_GET['offset'] ?? 0;
        $parsedOffset = (is_int($rawOffset) || (is_string($rawOffset) && preg_match('/^\d+$/D', $rawOffset))) ? filter_var($rawOffset, FILTER_VALIDATE_INT) : false;
        $offset = $parsedOffset === false ? 0 : min(1000000, max(0, $parsedOffset));

        $isAdmin = dt_api_is_admin();
        if ($isAdmin && $statusParam !== '') {
            dt_api_require_admin('view reviews');
        }

        $filters = [
            'limit' => $limit,
            'offset' => $offset
        ];

        if ($productId > 0) {
            $filters['product_id'] = $productId;
        }
        if ($rating > 0) {
            $filters['rating'] = $rating;
        }
        if ($search !== '') {
            $filters['search'] = $search;
        }

        if ($isAdmin && $statusParam !== '') {
            $filters['status'] = $statusParam;
        } else {
            // Public visitors only see approved reviews
            $filters['status'] = 'approved';
            $filters['public_only'] = true;
        }

        if (Database::getConnection() === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'review_data_unavailable', 'message' => 'Review records are temporarily unavailable.']);
            exit;
        }

        $reviews = ReviewManager::getReviews($filters);
        if ((ReviewManager::getDataStatus()['reviews'] ?? '') !== 'database') {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'review_data_unavailable', 'message' => 'Review records are temporarily unavailable.']);
            exit;
        }

        if (!$isAdmin || $statusParam === '') {
            $reviews = array_map(static function(array $review): array {
                return [
                    'id' => (int)($review['id'] ?? 0),
                    'product_id' => (int)($review['product_id'] ?? 0),
                    'product_title' => (string)($review['product_title'] ?? ''),
                    'customer_name' => (string)($review['customer_name'] ?? ''),
                    'rating' => (int)($review['rating'] ?? 0),
                    'review_title' => (string)($review['review_title'] ?? ''),
                    'review_text' => (string)($review['review_text'] ?? ''),
                    'verified_buyer' => ((int)($review['verified_buyer'] ?? 0) === 1),
                    'store_reply' => (string)($review['store_reply'] ?? ''),
                    'store_replied_at' => (string)($review['store_replied_at'] ?? ''),
                    'created_at' => (string)($review['created_at'] ?? ''),
                ];
            }, $reviews);
        }

        echo json_encode([
            'success' => true,
            'count' => count($reviews),
            'reviews' => $reviews
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // ─────────────────────────────────────────────────────────────
    // 2. POST ENDPOINTS (Moderation, Replies & Submissions)
    // ─────────────────────────────────────────────────────────────
    if ($method === 'POST') {
        $rawInput = file_get_contents('php://input');
        $decodedInput = json_decode($rawInput, true);
        $data = is_array($decodedInput) ? $decodedInput : $_POST;

        $postActionRaw = $data['action'] ?? '';
        $allowedPostActions = ['', 'reply', 'batch_approve', 'batch_reject', 'approve', 'reject', 'flag', 'unpublish', 'delete'];
        if (!is_string($postActionRaw) || strlen($postActionRaw) > 40 || !in_array(trim($postActionRaw), $allowedPostActions, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Review action is invalid.']);
            exit;
        }
        $postIdFields = ['id', 'review_id', 'product_id'];
        foreach ($postIdFields as $field) {
            if (!array_key_exists($field, $data)) continue;
            $value = $data[$field];
            if (!(is_int($value) && $value >= 0) && !(is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_id', 'field' => $field, 'message' => 'Review identifier is invalid.']);
                exit;
            }
        }
        $postTextLimits = ['csrf_token' => 512, 'reason' => 500, 'notes' => 500, 'reply' => 3000,
            'customer_name' => 100, 'name' => 100, 'review_title' => 150, 'title' => 150,
            'review_text' => 3000, 'text' => 3000, 'comment' => 3000];
        foreach ($postTextLimits as $field => $maxLength) {
            if (!array_key_exists($field, $data)) continue;
            if (!is_string($data[$field]) || strlen($data[$field]) > $maxLength) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Review field must be bounded plain text.']);
                exit;
            }
        }
        if (in_array(trim($postActionRaw), ['batch_approve', 'batch_reject'], true)) {
            $ids = $data['ids'] ?? null;
            if (!is_array($ids) || !array_is_list($ids) || count($ids) > 100) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_ids', 'message' => 'Review IDs must be a list of at most 100 IDs.']);
                exit;
            }
            foreach ($ids as $id) {
                if (!(is_int($id) && $id > 0) && !(is_string($id) && preg_match('/^[1-9][0-9]{0,9}$/D', $id))) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_ids', 'message' => 'Review IDs must be positive integers.']);
                    exit;
                }
            }
        }

        $postAction = is_string($data['action'] ?? null) ? trim($data['action']) : '';
        $reviewId = (int)($data['id'] ?? ($data['review_id'] ?? 0));
        $reason = trim((string)($data['reason'] ?? ($data['notes'] ?? '')));
        $adminUser = $_SESSION['admin_user']['username'] ?? ($_SESSION['admin_user']['email'] ?? 'admin');

        // A. Store Reply Action
        if ($postAction === 'reply') {
            dt_api_require_admin('approve review replies');
            dt_api_require_csrf($data['csrf_token'] ?? null, $data);

            if ($reviewId <= 0) {
                if (!headers_sent()) http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'A valid review id is required.']);
                exit;
            }

            $reply = trim((string)($data['reply'] ?? ''));
            if ($reply === '') {
                if (!headers_sent()) http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Reply text cannot be empty.']);
                exit;
            }

            $ok = ReviewManager::saveStoreReply($reviewId, $reply, $adminUser);
            if (!$ok) {
                if (!headers_sent()) http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Could not save the store reply.']);
                exit;
            }

            echo json_encode([
                'success' => true,
                'id' => $reviewId,
                'message' => 'Store reply published successfully.'
            ]);
            exit;
        }

        // B. Batch Moderation (Approve or Reject Multiple)
        if (in_array($postAction, ['batch_approve', 'batch_reject'], true)) {
            dt_api_require_admin('moderate reviews');
            dt_api_require_csrf($data['csrf_token'] ?? null, $data);
            $ids = $data['ids'] ?? [];
            if (!is_array($ids) || empty($ids) || count($ids) > 100) {
                if (!headers_sent()) http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_ids', 'message' => 'Select between 1 and 100 valid review IDs.']);
                exit;
            }

            $validatedIds = [];
            foreach ($ids as $rawId) {
                if (is_int($rawId)) {
                    $validatedId = $rawId;
                } elseif (is_string($rawId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawId)) {
                    $validatedId = (int)$rawId;
                } else {
                    if (!headers_sent()) http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_ids', 'message' => 'Every review ID must be a positive integer.']);
                    exit;
                }
                if ($validatedId <= 0) {
                    if (!headers_sent()) http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_ids', 'message' => 'Every review ID must be a positive integer.']);
                    exit;
                }
                $validatedIds[$validatedId] = $validatedId;
            }
            $validatedIds = array_values($validatedIds);

            $targetStatus = $postAction === 'batch_approve' ? 'approved' : 'rejected';
            $batchResult = ReviewManager::batchModerate($validatedIds, $targetStatus, $adminUser, $reason ?: 'Batch action');
            $updatedIds = array_values(array_map('intval', $batchResult['updated_ids'] ?? []));
            $updatedLookup = array_fill_keys($updatedIds, true);
            $failedIds = array_values(array_filter($validatedIds, static fn(int $id): bool => !isset($updatedLookup[$id])));
            $affected = count($updatedIds);
            $complete = $failedIds === [] && $affected === count($validatedIds);
            $message = $complete
                ? "$affected review(s) $targetStatus successfully."
                : ($affected > 0
                    ? "Updated $affected of " . count($validatedIds) . " reviews. Failed rows remain selected and visible."
                    : 'No selected reviews were updated. All selected rows remain in the queue.');

            echo json_encode([
                'success' => $complete,
                'partial' => !$complete && $affected > 0,
                'affected' => $affected,
                'requested_ids' => $validatedIds,
                'updated_ids' => $updatedIds,
                'failed_ids' => $failedIds,
                'message' => $message,
            ]);
            exit;
        }

        // C. Single Moderation Actions
        if (in_array($postAction, ['approve', 'reject', 'flag', 'unpublish', 'delete'], true)) {
            dt_api_require_admin($postAction === 'delete' ? 'delete reviews' : 'moderate reviews');
            dt_api_require_csrf($data['csrf_token'] ?? null, $data);

            if ($reviewId <= 0) {
                if (!headers_sent()) http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'A valid review id is required.']);
                exit;
            }

            if ($postAction === 'delete') {
                $ok = ReviewManager::deleteReview($reviewId, $adminUser, $reason ?: 'Deleted by admin');
                $verb = 'deleted';
            } elseif ($postAction === 'approve') {
                $ok = ReviewManager::moderateReview($reviewId, 'approved', $adminUser, $reason ?: 'Approved by moderator');
                $verb = 'approved';
            } elseif ($postAction === 'unpublish') {
                $ok = ReviewManager::moderateReview($reviewId, 'pending', $adminUser, $reason ?: 'Unpublished from storefront');
                $verb = 'unpublished';
            } elseif ($postAction === 'flag') {
                $ok = ReviewManager::moderateReview($reviewId, 'flagged', $adminUser, $reason ?: 'Flagged for inspection');
                $verb = 'flagged';
            } else {
                $ok = ReviewManager::moderateReview($reviewId, 'rejected', $adminUser, $reason ?: 'Rejected by moderator');
                $verb = 'rejected';
            }

            if (!$ok) {
                if (!headers_sent()) http_response_code(500);
                echo json_encode(['success' => false, 'message' => "Could not update the review."]);
                exit;
            }

            echo json_encode([
                'success' => true,
                'id' => $reviewId,
                'message' => 'Review ' . $verb . ' successfully.'
            ]);
            exit;
        }

        // D. Customer Review Submission (Public or Admin Console)
        $isAdmin = dt_api_is_admin();

        if ($isAdmin) {
            dt_api_require_admin('moderate reviews');
        }
        $csrfToken = is_string($data['csrf_token'] ?? null) ? $data['csrf_token'] : null;
        $csrfPayload = $data;
        if ($csrfToken === null) unset($csrfPayload['csrf_token'], $csrfPayload['_csrf']);
        dt_api_require_csrf($csrfToken, $csrfPayload);

        if (!$isAdmin) {
            $clientIp = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: '127.0.0.1';
            \RateLimiter::enforce('review_submission', $clientIp, 5, 15);
        }

        $rawProductId = $data['product_id'] ?? null;
        $productId = (is_int($rawProductId) || (is_string($rawProductId) && preg_match('/^\d+$/D', $rawProductId)))
            ? filter_var($rawProductId, FILTER_VALIDATE_INT)
            : false;
        $name = $data['customer_name'] ?? ($data['name'] ?? null);
        $title = $data['review_title'] ?? ($data['title'] ?? '');
        $text = $data['review_text'] ?? ($data['text'] ?? ($data['comment'] ?? null));
        $ratingRaw = $data['rating'] ?? null;
        $rating = (is_int($ratingRaw) || (is_string($ratingRaw) && preg_match('/^\d+$/D', $ratingRaw)))
            ? filter_var($ratingRaw, FILTER_VALIDATE_INT)
            : false;
        $measureLength = static fn(string $value): int => function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
        if ($productId === false || $productId <= 0 || !is_string($name) || !is_string($title) || !is_string($text)
            || $measureLength(trim($name)) < 2 || $measureLength(trim($name)) > 100
            || $measureLength(trim($title)) > 150 || $measureLength(trim($text)) < 10 || $measureLength(trim($text)) > 3000
            || $rating === false || $rating < 1 || $rating > 5) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Review fields are invalid or exceed their allowed lengths.']);
            exit;
        }

        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'review_storage_unavailable', 'message' => 'Reviews cannot be saved right now. Please try again later.']);
            exit;
        }
        $product = ProductCatalog::getById($productId);
        if (!$product || !ProductCatalog::isPublicProduct($product)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Product not found.']);
            exit;
        }
        if (!$isAdmin && ($product['selling_type'] ?? 'single_piece') === 'full_set') {
            $customer = Auth::getCurrentUser();
            $customerRole = dt_api_resolve_customer_role($customer);
            if (!in_array($customerRole, ['retailer', 'wholesale'], true)) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Product not found.']);
                exit;
            }
        }

        $reviewData = $isAdmin ? $data : [];
        $reviewData['product_id'] = $productId;
        $reviewData['product_title'] = $product['title'] ?? '';
        $reviewData['name'] = trim($name);
        $reviewData['rating'] = $rating;
        $reviewData['review_title'] = trim($title);
        $reviewData['review_text'] = trim($text);

        $created = ReviewManager::createReview($reviewData, $isAdmin);

        echo json_encode([
            'success' => true,
            'id' => $created['id'],
            'status' => $created['status'],
            'message' => $isAdmin
                ? 'Review published.'
                : 'Thank you! Your review has been submitted and will appear once our team has checked it.'
        ]);
        exit;
    }

    if (!headers_sent()) http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);

} catch (\Throwable $e) {
    error_log('Reviews API failure: ' . $e->getMessage());
    if (!headers_sent()) http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Review request could not be processed. Please try again shortly.']);
}
