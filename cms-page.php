<?php
/** Public renderer for published CMS pages. Page bodies are stored as plain text. */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/src/Database.php';

use DTBrand\Database;

$slug = isset($_GET['slug']) && is_string($_GET['slug']) ? trim($_GET['slug']) : '';
$responseStatus = 200;
$pageFound = false;
http_response_code($responseStatus);
if ($slug === '' || strlen($slug) > 100
    || !preg_match('~^/?[A-Za-z0-9][A-Za-z0-9/_-]*$~D', $slug)
    || str_contains($slug, '..') || str_contains($slug, '//')) {
    $responseStatus = 404;
    http_response_code($responseStatus);
    $pageTitle = 'Page not found';
    $pageContent = '';
} else {
    if (strtolower(trim($slug, '/')) === 'about-us') {
        // The pretty route is the single canonical Brand Story URL.
        header('Location: /about-us', true, 301);
        exit;
    }
    $pageTitle = '';
    $pageContent = '';
    $pdo = Database::getConnection();
    if ($pdo === null || Database::isMockMode()) {
        $responseStatus = 503;
        http_response_code($responseStatus);
        header('Retry-After: 60');
        $pageTitle = 'Page temporarily unavailable';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT title, content, updated_at FROM cms_pages WHERE slug = ? AND status = 'published' LIMIT 1");
            if (!$stmt || !$stmt->execute([$slug])) {
                throw new RuntimeException('Published CMS page query failed.');
            }
            $page = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$page) {
                $responseStatus = 404;
                http_response_code($responseStatus);
                $pageTitle = 'Page not found';
            } else {
                $pageFound = true;
                $pageTitle = trim((string)($page['title'] ?? ''));
                if ($pageTitle === '') $pageTitle = 'Information';
                $pageContent = (string)($page['content'] ?? '');
            }
        } catch (Throwable $e) {
            error_log('Public CMS page could not be loaded: ' . $e->getMessage());
            $responseStatus = 503;
            http_response_code($responseStatus);
            header('Retry-After: 60');
            $pageTitle = 'Page temporarily unavailable';
        }
    }
}

$pageTitleEscaped = htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8');
$canonicalUrl = 'https://jaihanumantex.in/cms-page.php?' . http_build_query(['slug' => $slug], '', '&', PHP_QUERY_RFC3986);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="<?= $responseStatus === 200 ? 'index,follow' : 'noindex,nofollow' ?>">
    <title><?= $pageTitleEscaped ?> — DT Brand's &amp; Jai Hanuman Tex</title>
    <?php if ($responseStatus === 200): ?><link rel="canonical" href="<?= htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
    <link rel="stylesheet" href="/assets/css/home.css?v=<?= @filemtime(__DIR__ . '/assets/css/home.css') ?: '3.3.0' ?>">
    <link rel="stylesheet" href="/assets/css/policies.css?v=<?= @filemtime(__DIR__ . '/assets/css/policies.css') ?: '3.3.0' ?>">
    <style>
        .dt-cms-page-content { white-space: normal; overflow-wrap: anywhere; line-height: 1.8; }
        .dt-cms-page-content p { margin: 0 0 1.1em; }
        .dt-cms-page-content p:last-child { margin-bottom: 0; }
        .dt-cms-layout { grid-template-columns: minmax(0, 1fr); max-width: 900px; margin: 0 auto; }
        .dt-cms-page-message { max-width: 760px; margin: 48px auto; padding: 24px; color: #1F2937; background: #fff; border: 1px solid #E2E8F0; border-radius: 12px; }
    </style>
</head>
<body>
<?php include_once __DIR__ . '/includes/shophader.php'; ?>
<main class="dt-policy-wrapper">
    <?php if ($responseStatus === 200 && $pageFound): ?>
        <section class="dt-policy-hero">
            <div class="dt-policy-hero-inner">
                <div class="dt-policy-breadcrumb"><a href="/">Home</a><span class="sep" aria-hidden="true">/</span><span style="color:#FAF5E8;">Published page</span></div>
                <div class="dt-policy-badge"><span>Store information</span></div>
                <h1 class="dt-policy-title"><?= $pageTitleEscaped ?></h1>
            </div>
        </section>
        <div class="dt-policy-main-wrap">
            <div class="dt-policy-layout dt-cms-layout">
                <article class="dt-policy-content">
                    <div class="dt-policy-card dt-cms-page-content">
                        <?php foreach (preg_split("/\R{2,}/u", $pageContent) ?: [] as $paragraph): ?>
                            <?php if (trim($paragraph) !== ''): ?><p><?= nl2br(htmlspecialchars(trim($paragraph), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) ?></p><?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </article>
            </div>
        </div>
    <?php else: ?>
        <section class="dt-cms-page-message" role="status">
            <h1><?= $pageTitleEscaped ?></h1>
            <p><?= $responseStatus === 404 ? 'This page is unavailable or has not been published.' : 'Please try again later.' ?></p>
            <a class="dt-btn-pale" href="/">Return to the home page</a>
        </section>
    <?php endif; ?>
</main>
<?php include_once __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
