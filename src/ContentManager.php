<?php
namespace DTBrand;

use PDO;
use Exception;

require_once __DIR__ . '/HomepageSectionLayout.php';

/**
 * ContentManager — Central Marketing, Homepage Curation & Content Engine
 * Section 29 (Marketing / Content Admin)
 * DT Brand's & Jai Hanuman Tex
 */
class ContentManager
{
    private static array $mockBanners = [];
    private static array $mockSections = [];
    private static array $mockCollections = [];
    private static array $mockCuratedLists = [];
    private static array $mockAnnouncements = [];
    private static array $mockSeo = [];
    private static array $mockTemplates = [];
    private static array $mockSocial = [];
    private static array $readStatuses = [];

    private static function recordReadStatus(string $resource, string $status): void
    {
        self::$readStatuses[$resource] = $status;
    }

    /** Return the state of the most recent read for a content resource. */
    public static function getReadStatus(string $resource): string
    {
        return self::$readStatuses[$resource] ?? 'not_read';
    }

    private static function demoContentAllowed(): bool
    {
        $environment = strtolower(trim((string)(getenv('APP_ENV') ?: 'production')));
        return in_array($environment, ['local', 'development', 'testing'], true);
    }

    // ─────────────────────────────────────────────────────────────
    // 1. BANNERS & HERO SLIDERS
    // ─────────────────────────────────────────────────────────────

    /**
     * Polymorphic banner retrieval accepting ($type, $onlyActive) or ($onlyActive, $placement).
     */
    public static function getBanners($param1 = null, $param2 = null): array
    {
        $type = null;
        $onlyActive = true;

        if (is_bool($param1)) {
            $onlyActive = $param1;
            if (is_string($param2) && $param2 !== '') {
                $type = $param2;
            }
        } elseif (is_string($param1) && $param1 !== '') {
            $type = $param1;
            if (is_bool($param2)) {
                $onlyActive = $param2;
            }
        } elseif (is_bool($param2)) {
            $onlyActive = $param2;
        }

        $mappedType = $type === null ? null : self::normalizeBannerType($type);

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) {
                self::recordReadStatus('banners', 'unavailable');
                return [];
            }
            self::recordReadStatus('banners', 'demo');
            $rows = !empty(self::$mockBanners) ? array_values(self::$mockBanners) : self::getFallbackBanners(null, false);
            $rows = array_values(array_filter($rows, static function (array $row) use ($mappedType, $onlyActive): bool {
                $rowType = self::normalizeBannerType((string)($row['placement'] ?? ($row['banner_type'] ?? '')));
                $active = strtolower((string)($row['status'] ?? 'active')) === 'active';
                return ($mappedType === null || $rowType === $mappedType)
                    && (!$onlyActive || $active);
            }));
            foreach ($rows as &$row) {
                $image = $row['image_url'] ?? ($row['image'] ?? '');
                $link = $row['cta_url'] ?? ($row['cta_link'] ?? ($row['link_url'] ?? '/shop'));
                $row['image'] = $row['image'] ?? $image;
                $row['image_url'] = $image;
                $row['cta_url'] = $link;
                $row['cta_link'] = $row['cta_link'] ?? $link;
                $row['link_url'] = $row['link_url'] ?? $link;
                $row['placement'] = self::normalizeBannerType((string)($row['placement'] ?? ($row['banner_type'] ?? 'hero_slider')));
                $row['badge_text'] = $row['badge_text'] ?? ($row['badge'] ?? '');
                $row['button_text'] = $row['button_text'] ?? ($row['cta_text'] ?? 'Explore Now');
            }
            unset($row);
            return $rows;
        }

        try {
            $statusWhere = $onlyActive ? "WHERE `status` = 'active'" : '';
            $stmt = $db->query("SELECT * FROM `banners` {$statusWhere} ORDER BY `display_order` ASC, `id` DESC");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            self::recordReadStatus('banners', 'connected');
            if (!empty($rows)) {
                $filteredRows = [];
                foreach ($rows as &$r) {
                    $rowType = self::normalizeBannerType((string)($r['placement'] ?? ''));
                    if ($rowType === '') $rowType = self::normalizeBannerType((string)($r['banner_type'] ?? ''));
                    if ($mappedType !== null && $rowType !== $mappedType) continue;
                    $imgVal = $r['image_url'] ?? ($r['image'] ?? '');
                    $ctaLinkVal = $r['cta_url'] ?? ($r['cta_link'] ?? '/shop.php');
                    $r['image'] = $r['image'] ?? $imgVal;
                    $r['image_url'] = $imgVal;
                    $r['cta_url'] = $ctaLinkVal;
                    $r['cta_link'] = $r['cta_link'] ?? $ctaLinkVal;
                    $r['link_url'] = $r['link_url'] ?? $ctaLinkVal;
                    $r['placement'] = $r['placement'] ?? ($r['banner_type'] ?? 'hero_slider');
                    $r['badge_text'] = $r['badge_text'] ?? ($r['badge'] ?? '');
                    $r['button_text'] = $r['button_text'] ?? ($r['cta_text'] ?? 'Explore Now');
                    $filteredRows[] = $r;
                }
                unset($r);
                return $filteredRows;
            }
            return [];
        } catch (\Throwable $e) {
            error_log("ContentManager::getBanners error: " . $e->getMessage());
            self::recordReadStatus('banners', 'error');
            return [];
        }
    }

    private static function normalizeBannerType(string $value): string
    {
        $normalized = strtolower(trim($value));
        $normalized = trim((string)preg_replace('/[^a-z0-9]+/', '_', $normalized), '_');
        $aliases = [
            'hero' => 'hero_slider',
            'homepage_main_top_hero_slider' => 'hero_slider',
            'promo_strip' => 'promo_banner',
            'cart_checkout_top_offer_strip' => 'checkout_offer',
            'category_page_header_banner' => 'category_header',
            'collection_spotlight_banner' => 'collection_spotlight',
            'whatsapp_catalog_promo_card' => 'whatsapp_catalog',
            'bottom_footer_promotional_ribbon' => 'footer_ribbon',
        ];
        return $aliases[$normalized] ?? $normalized;
    }

    public static function getHeroSliders(bool $onlyActive = true): array
    {
        return self::getBanners('hero_slider', $onlyActive);
    }

    public static function saveBanner(array $data): int
    {
        $db = Database::getConnection();
        $id = (int)($data['id'] ?? 0);
        if ($id > 0) {
            $existing = [];
            if ($db !== null && !Database::isMockMode()) {
                try {
                    $existingStmt = $db->prepare('SELECT * FROM `banners` WHERE `id` = :id LIMIT 1');
                    $existingStmt->execute([':id' => $id]);
                    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                } catch (\Throwable $e) {
                    return 0;
                }
            } else {
                $existing = self::$mockBanners[$id] ?? [];
            }
            if (!$existing) return 0;
            $data = array_merge($existing, $data);
        }
        $type = $data['placement'] ?? $data['banner_type'] ?? 'hero_slider';
        if ($type === 'hero') $type = 'hero_slider';
        if ($type === 'promo_strip') $type = 'promo_banner';

        $title = trim((string)($data['title'] ?? ''));
        $subtitle = trim((string)($data['subtitle'] ?? ''));
        $tagline = trim((string)($data['tagline'] ?? $subtitle));
        $badge = trim((string)($data['badge_text'] ?? $data['badge'] ?? ''));
        $image = trim((string)($data['image_url'] ?? $data['image'] ?? ''));
        $imageMobile = trim((string)($data['image_mobile_url'] ?? $data['image_mobile'] ?? ''));
        $bgColor = trim((string)($data['bg_color'] ?? '#181512'));
        $ctaText = trim((string)($data['button_text'] ?? $data['cta_text'] ?? 'Explore Now'));
        $ctaUrl = trim((string)($data['link_url'] ?? $data['cta_url'] ?? '/shop.php'));
        $status = in_array($data['status'] ?? '', ['active', 'inactive'], true) ? $data['status'] : 'active';
        $order = (int)($data['display_order'] ?? 1);

        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return 0;
            $newId = $id > 0 ? $id : (count(self::$mockBanners) + 1);
            $normalized = [
                'id' => $newId,
                'banner_type' => $type,
                'placement' => $type,
                'title' => $title,
                'subtitle' => $subtitle,
                'tagline' => $tagline,
                'badge' => $badge,
                'badge_text' => $badge,
                'image' => $image,
                'image_url' => $image,
                'image_mobile' => $imageMobile,
                'image_mobile_url' => $imageMobile,
                'bg_color' => $bgColor,
                'cta_text' => $ctaText,
                'button_text' => $ctaText,
                'cta_url' => $ctaUrl,
                'link_url' => $ctaUrl,
                'status' => $status,
                'display_order' => $order
            ];
            self::$mockBanners[$newId] = $normalized;
            return $newId;
        }

        try {
            if ($id > 0) {
                $stmt = $db->prepare("
                    UPDATE `banners` SET
                        `banner_type` = :type,
                        `placement` = :placement,
                        `title` = :title,
                        `subtitle` = :subtitle,
                        `tagline` = :tagline,
                        `badge` = :badge,
                        `image` = :image,
                        `image_url` = :image_url,
                        `image_mobile` = :image_mobile,
                        `bg_color` = :bg_color,
                        `cta_text` = :cta_text,
                        `cta_link` = :cta_link,
                        `cta_url` = :cta_url,
                        `status` = :status,
                        `display_order` = :order,
                        `updated_at` = NOW()
                    WHERE `id` = :id
                ");
                $stmt->execute([
                    ':type' => $type, ':placement' => $type, ':title' => $title, ':subtitle' => $subtitle,
                    ':tagline' => $tagline, ':badge' => $badge, ':image' => $image, ':image_url' => $image,
                    ':image_mobile' => $imageMobile, ':bg_color' => $bgColor,
                    ':cta_text' => $ctaText, ':cta_link' => $ctaUrl, ':cta_url' => $ctaUrl, ':status' => $status,
                    ':order' => $order, ':id' => $id
                ]);
                return $id;
            } else {
                $stmt = $db->prepare("
                    INSERT INTO `banners` (
                        `banner_type`, `placement`, `title`, `subtitle`, `tagline`, `badge`,
                        `image`, `image_url`, `image_mobile`, `bg_color`, `cta_text`, `cta_link`, `cta_url`,
                        `status`, `display_order`, `created_at`
                    ) VALUES (
                        :type, :placement, :title, :subtitle, :tagline, :badge,
                        :image, :image_url, :image_mobile, :bg_color, :cta_text, :cta_link, :cta_url,
                        :status, :order, NOW()
                    )
                ");
                $stmt->execute([
                    ':type' => $type, ':placement' => $type, ':title' => $title, ':subtitle' => $subtitle,
                    ':tagline' => $tagline, ':badge' => $badge, ':image' => $image, ':image_url' => $image,
                    ':image_mobile' => $imageMobile, ':bg_color' => $bgColor,
                    ':cta_text' => $ctaText, ':cta_link' => $ctaUrl, ':cta_url' => $ctaUrl, ':status' => $status,
                    ':order' => $order
                ]);
                return (int)$db->lastInsertId();
            }
        } catch (\Throwable $e) {
            error_log("ContentManager::saveBanner error: " . $e->getMessage());
            return 0;
        }
    }

    public static function createBanner(array $data): int
    {
        return self::saveBanner($data);
    }

    public static function updateBanner(int $id, array $data): bool
    {
        $data['id'] = $id;
        return self::saveBanner($data) > 0;
    }

    public static function deleteBanner(int $id): bool
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            if (!isset(self::$mockBanners[$id])) return false;
            unset(self::$mockBanners[$id]);
            return true;
        }

        try {
            $stmt = $db->prepare("DELETE FROM `banners` WHERE `id` = :id");
            return $stmt->execute([':id' => $id]) && $stmt->rowCount() === 1;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ─────────────────────────────────────────────────────────────
    // 2. HOMEPAGE SECTIONS
    // ─────────────────────────────────────────────────────────────

    public static function getHomepageSections(bool $onlyActive = true): array
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) {
                self::recordReadStatus('homepage_sections', 'unavailable');
                return [];
            }
            self::recordReadStatus('homepage_sections', 'demo');
            $sections = !empty(self::$mockSections) ? array_values(self::$mockSections) : self::getFallbackHomepageSections($onlyActive);
            if ($onlyActive) {
                $sections = array_filter($sections, fn($s) => (int)($s['is_active'] ?? 1) === 1);
            }
            usort($sections, fn($a, $b) => ((int)($a['display_order'] ?? 0)) <=> ((int)($b['display_order'] ?? 0)));
            return array_values($sections);
        }

        try {
            $sql = "SELECT * FROM `homepage_sections` " . ($onlyActive ? "WHERE `is_active` = 1 " : "") . "ORDER BY `display_order` ASC";
            $stmt = $db->query($sql);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            self::recordReadStatus('homepage_sections', 'connected');
            return $rows;
        } catch (\Throwable $e) {
            error_log("ContentManager::getHomepageSections error: " . $e->getMessage());
            self::recordReadStatus('homepage_sections', 'error');
            return [];
        }
    }

    public static function saveHomepageSection(string $sectionKey, array $data): bool
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            $id = (int)($data['id'] ?? (count(self::$mockSections) + 1));
            self::$mockSections[$sectionKey] = array_merge($data, ['id' => $id, 'section_key' => $sectionKey]);
            return true;
        }

        try {
            $title = $data['title'] ?? 'Section';
            $subtitle = $data['subtitle'] ?? '';
            $type = $data['section_type'] ?? 'product_grid';
            $order = (int)($data['display_order'] ?? 1);
            $active = isset($data['is_active']) ? (int)$data['is_active'] : 1;
            $cfg = json_encode($data['config'] ?? []);

            $stmt = $db->prepare("
                INSERT INTO `homepage_sections` (`section_key`, `title`, `subtitle`, `section_type`, `display_order`, `is_active`, `config_json`, `updated_at`)
                VALUES (:k, :t, :sub, :type, :ord, :act, :cfg, NOW())
                ON DUPLICATE KEY UPDATE
                    `title` = VALUES(`title`),
                    `subtitle` = VALUES(`subtitle`),
                    `section_type` = VALUES(`section_type`),
                    `display_order` = VALUES(`display_order`),
                    `is_active` = VALUES(`is_active`),
                    `config_json` = VALUES(`config_json`),
                    `updated_at` = NOW()
            ");
            return $stmt->execute([
                ':k' => $sectionKey, ':t' => $title, ':sub' => $subtitle,
                ':type' => $type, ':ord' => $order, ':act' => $active, ':cfg' => $cfg
            ]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function createHomepageSection(array $data): int
    {
        if (!is_string($data['section_key'] ?? null)
            || !is_string($data['title'] ?? null)
            || !is_string($data['section_type'] ?? null)
            || (isset($data['subtitle']) && !is_string($data['subtitle']))) return 0;

        $key = trim($data['section_key']);
        $title = trim($data['title']);
        $subtitle = trim((string)($data['subtitle'] ?? ''));
        $type = trim($data['section_type']);
        if (!HomepageSectionLayout::supports($key, $type)) return 0;
        $rawOrder = $data['display_order'] ?? 1;
        $order = filter_var($rawOrder, FILTER_VALIDATE_INT);
        $rawActive = $data['is_active'] ?? 1;
        if ($title === ''
            || (function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title)) > 150
            || (function_exists('mb_strlen') ? mb_strlen($subtitle, 'UTF-8') : strlen($subtitle)) > 255
            || $order === false || $order < 0 || $order > 100000
            || !in_array($rawActive, [true, false, 0, 1, '0', '1'], true)) return 0;
        $active = in_array($rawActive, [true, 1, '1'], true) ? 1 : 0;
        try {
            $config = json_encode($data['config'] ?? [], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            return 0;
        }

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed() || isset(self::$mockSections[$key])) return 0;
            $nextId = 1;
            foreach (self::$mockSections as $section) {
                $nextId = max($nextId, (int)($section['id'] ?? 0) + 1);
            }
            self::$mockSections[$key] = array_merge($data, [
                'id' => $nextId,
                'section_key' => $key,
                'title' => $title,
                'subtitle' => $subtitle,
                'section_type' => $type,
                'display_order' => $order,
                'is_active' => $active,
                'config_json' => $config,
            ]);
            return $nextId;
        }

        try {
            $stmt = $db->prepare("INSERT INTO `homepage_sections`
                (`section_key`, `title`, `subtitle`, `section_type`, `display_order`, `is_active`, `config_json`, `updated_at`)
                VALUES (:k, :t, :sub, :type, :ord, :act, :cfg, CURRENT_TIMESTAMP)");
            if (!$stmt->execute([
                ':k' => $key,
                ':t' => $title,
                ':sub' => $subtitle,
                ':type' => $type,
                ':ord' => $order,
                ':act' => $active,
                ':cfg' => $config,
            ])) return 0;
            return max(0, (int)$db->lastInsertId());
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function updateHomepageSection(int $id, array $data): bool
    {
        if ($id <= 0) return false;
        $normalizedData = [];
        if (array_key_exists('title', $data)) {
            if (!is_string($data['title'])) return false;
            $title = trim($data['title']);
            if ($title === '' || (function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title)) > 150) return false;
            $normalizedData['title'] = $title;
        }
        if (array_key_exists('subtitle', $data)) {
            if (!is_string($data['subtitle'])) return false;
            $subtitle = trim($data['subtitle']);
            if ((function_exists('mb_strlen') ? mb_strlen($subtitle, 'UTF-8') : strlen($subtitle)) > 255) return false;
            $normalizedData['subtitle'] = $subtitle;
        }
        if (array_key_exists('display_order', $data)) {
            $displayOrder = filter_var($data['display_order'], FILTER_VALIDATE_INT);
            if ($displayOrder === false || $displayOrder < 0 || $displayOrder > 100000) return false;
            $normalizedData['display_order'] = $displayOrder;
        }
        if (array_key_exists('is_active', $data)) {
            if (!in_array($data['is_active'], [true, false, 0, 1, '0', '1'], true)) return false;
            $normalizedData['is_active'] = in_array($data['is_active'], [true, 1, '1'], true) ? 1 : 0;
        }
        if ($normalizedData === []) return false;
        $data = $normalizedData;

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            foreach (self::$mockSections as $k => $sec) {
                if ((int)($sec['id'] ?? 0) === $id) {
                    if (!HomepageSectionLayout::supports((string)($sec['section_key'] ?? ''), (string)($sec['section_type'] ?? ''))) return false;
                    self::$mockSections[$k] = array_merge($sec, $data);
                    return true;
                }
            }
            return false;
        }

        try {
            $exists = $db->prepare('SELECT section_key, section_type FROM `homepage_sections` WHERE `id` = :id LIMIT 1');
            $exists->execute([':id' => $id]);
            $section = $exists->fetch(PDO::FETCH_ASSOC);
            if (!is_array($section)
                || !HomepageSectionLayout::supports((string)($section['section_key'] ?? ''), (string)($section['section_type'] ?? ''))) return false;

            $fields = [];
            $params = [':id' => $id];
            if (isset($data['title'])) { $fields[] = "`title` = :t"; $params[':t'] = $data['title']; }
            if (isset($data['subtitle'])) { $fields[] = "`subtitle` = :s"; $params[':s'] = $data['subtitle']; }
            if (isset($data['display_order'])) { $fields[] = "`display_order` = :ord"; $params[':ord'] = (int)$data['display_order']; }
            if (isset($data['is_active'])) { $fields[] = "`is_active` = :act"; $params[':act'] = (int)$data['is_active']; }

            if (empty($fields)) return true;
            $sql = "UPDATE `homepage_sections` SET " . implode(", ", $fields) . ", `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id";
            $stmt = $db->prepare($sql);
            return $stmt->execute($params);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function reorderHomepageSections(array $orderMap): bool
    {
        $normalized = [];
        foreach ($orderMap as $id => $order) {
            $idText = (string)$id;
            $validOrder = is_int($order)
                || (is_string($order) && preg_match('/^(?:0|[1-9][0-9]*)$/D', $order) === 1);
            if (!preg_match('/^[1-9][0-9]*$/D', $idText)
                || !$validOrder
                || (int)$order < 0
                || (int)$order > 2147483647) {
                return false;
            }
            $sectionId = (int)$idText;
            if ($sectionId > 2147483647 || array_key_exists($sectionId, $normalized)) return false;
            $normalized[$sectionId] = (int)$order;
        }
        if ($normalized === []) return true;

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            $updatedSections = self::$mockSections;
            $savedIds = array_map(static fn(array $section): int => (int)($section['id'] ?? 0), array_values($updatedSections));
            $requestedIds = array_keys($normalized);
            sort($savedIds);
            sort($requestedIds);
            if ($savedIds !== $requestedIds) return false;
            foreach ($normalized as $sectionId => $displayOrder) {
                $found = false;
                foreach ($updatedSections as $key => $section) {
                    if ((int)($section['id'] ?? 0) !== $sectionId) continue;
                    $updatedSections[$key]['display_order'] = $displayOrder;
                    $found = true;
                    break;
                }
                if (!$found) return false;
            }
            self::$mockSections = $updatedSections;
            return true;
        }

        $ownsTransaction = !$db->inTransaction();
        $savepoint = 'homepage_section_reorder';
        try {
            if ($ownsTransaction) {
                $db->beginTransaction();
            } else {
                $db->exec('SAVEPOINT ' . $savepoint);
            }

            $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
            $lockClause = $driver === 'mysql' ? ' FOR UPDATE' : '';
            $nowSql = $driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()';
            $savedRows = $db->query('SELECT id, display_order FROM homepage_sections ORDER BY id ASC' . $lockClause)->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $savedOrders = [];
            foreach ($savedRows as $row) {
                $savedOrders[(int)$row['id']] = (int)($row['display_order'] ?? 0);
            }
            $savedIds = array_keys($savedOrders);
            $requestedIds = array_keys($normalized);
            sort($savedIds);
            sort($requestedIds);
            if ($savedIds !== $requestedIds) throw new \RuntimeException('Homepage sections changed while the order form was open.');

            $update = $db->prepare("UPDATE homepage_sections SET display_order = ?, updated_at = {$nowSql} WHERE id = ?");
            foreach ($normalized as $sectionId => $displayOrder) {
                if ($savedOrders[$sectionId] === $displayOrder) continue;
                $update->execute([$displayOrder, $sectionId]);
                if ($update->rowCount() !== 1) {
                    throw new \RuntimeException('A homepage section order could not be confirmed.');
                }
            }

            if ($ownsTransaction) {
                $db->commit();
            } else {
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
            return true;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $db->inTransaction()) {
                $db->rollBack();
            } elseif ($db->inTransaction()) {
                try {
                    $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                    $db->exec('RELEASE SAVEPOINT ' . $savepoint);
                } catch (\Throwable $rollbackError) {
                    error_log('Homepage section reorder savepoint rollback failed: ' . $rollbackError->getMessage());
                }
            }
            error_log('Homepage section reorder failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Saved storefront navigation. Null means no saved menu exists, while an
     * empty array means an administrator intentionally saved an empty menu.
     */
    public static function getStoreNavigationMenu(): ?array
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            return null;
        }
        try {
            $stmt = $db->prepare("SELECT `value` FROM `settings` WHERE `key_name` = ? LIMIT 1");
            $stmt->execute(['store_navigation_menu']);
            $raw = $stmt->fetchColumn();
            if ($raw === false) {
                return null;
            }
            $items = json_decode((string)$raw, true);
            if (!is_array($items)) {
                return [];
            }
            $menu = [];
            foreach ($items as $item) {
                if (!is_array($item) || !is_string($item['label'] ?? null) || !is_string($item['url'] ?? null)) {
                    continue;
                }
                $label = trim($item['label']);
                $url = trim($item['url']);
                $urlParts = parse_url($url);
                $safeLocalPath = str_starts_with($url, '/') && !str_starts_with($url, '//')
                    && is_array($urlParts) && !preg_match('#(?:^|/)\.\.(?:/|$)#', (string)($urlParts['path'] ?? ''));
                $safeExternalUrl = is_array($urlParts)
                    && in_array(strtolower((string)($urlParts['scheme'] ?? '')), ['http', 'https'], true)
                    && !empty($urlParts['host']) && !isset($urlParts['user']) && !isset($urlParts['pass'])
                    && filter_var($url, FILTER_VALIDATE_URL) !== false;
                $safeAnchor = str_starts_with($url, '#') && !preg_match('/[\\x00-\\x20\\x7F\\\\]/', $url);
                if ($label === '' || mb_strlen($label) > 100 || $url === '' || mb_strlen($url) > 500
                    || preg_match('/[\\x00-\\x1F\\x7F]/', $label) || preg_match('/[\\x00-\\x20\\x7F\\\\]/', $url)
                    || (!$safeLocalPath && !$safeExternalUrl && !$safeAnchor)) {
                    continue;
                }
                $menu[] = [
                    'label' => $label,
                    'url' => $url,
                    'is_child' => !empty($item['is_child']),
                ];
            }
            return $menu;
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ─────────────────────────────────────────────────────────────
    // 3. CURATED COLLECTIONS
    // ─────────────────────────────────────────────────────────────

    public static function getCuratedCollections(bool $onlyActive = true): array
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) {
                self::recordReadStatus('collections', 'unavailable');
                return [];
            }
            self::recordReadStatus('collections', 'demo');
            $cols = !empty(self::$mockCollections) ? array_values(self::$mockCollections) : self::getFallbackCollections($onlyActive);
            if ($onlyActive) {
                $cols = array_filter($cols, fn($c) => ($c['status'] ?? 'active') === 'active' || (int)($c['is_active'] ?? 1) === 1);
            }
            return array_values($cols);
        }

        try {
            $sql = "SELECT * FROM `curated_collections` " . ($onlyActive ? "WHERE `is_active` = 1 " : "") . "ORDER BY `display_order` ASC";
            $stmt = $db->query($sql);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            self::recordReadStatus('collections', 'connected');
            // A connected database with no saved rows is authoritative. Showing
            // demo collections here made storefront and API results look real.
            foreach ($rows as &$row) {
                $row['status'] = ((int)($row['is_active'] ?? 0) === 1) ? 'active' : 'inactive';
                $row['description'] = (string)($row['description'] ?? ($row['tagline'] ?? ''));
                $ids = $row['product_ids_json'] ?? ($row['product_ids'] ?? []);
                if (is_string($ids)) {
                    $ids = json_decode($ids, true);
                }
                $row['item_count'] = is_array($ids)
                    ? count(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)))
                    : 0;
            }
            unset($row);
            return $rows;
        } catch (\Throwable $e) {
            // Do not disguise schema or connection failures as live content.
            self::recordReadStatus('collections', 'error');
            return [];
        }
    }

    public static function getCuratedCollectionBySlug(string $slug): ?array
    {
        $all = self::getCuratedCollections(false);
        foreach ($all as $col) {
            if (($col['slug'] ?? '') === $slug) {
                return $col;
            }
        }
        return null;
    }

    public static function saveCuratedCollection(array $data): int
    {
        $db = Database::getConnection();
        $id = (int)($data['id'] ?? 0);
        $providedData = $data;
        $existing = [];
        if ($id > 0) {
            if ($db !== null && !Database::isMockMode()) {
                try {
                    $existingStmt = $db->prepare('SELECT * FROM `curated_collections` WHERE `id` = :id LIMIT 1');
                    $existingStmt->execute([':id' => $id]);
                    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                } catch (\Throwable $e) {
                    return 0;
                }
            } else {
                $existing = self::$mockCollections[$id] ?? [];
            }
            if (!$existing) return 0;
            $data = array_merge($existing, $data);
        }
        $title = trim((string)($data['title'] ?? ''));
        $slug = trim((string)($data['slug'] ?? strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title))));
        $tagline = trim((string)($data['tagline'] ?? $data['description'] ?? ''));
        $image = trim((string)($data['image_url'] ?? ''));
        $badge = trim((string)($data['badge'] ?? ''));
        $order = (int)($data['display_order'] ?? 1);
        if (array_key_exists('is_active', $providedData)) {
            $active = (int)$providedData['is_active'];
        } elseif (array_key_exists('status', $providedData)) {
            $active = (($providedData['status'] ?? 'active') === 'active') ? 1 : 0;
        } else {
            $active = (int)($data['is_active'] ?? 1);
        }
        $itemCount = (int)($data['item_count'] ?? 0);
        $rawProductIds = $data['product_ids'] ?? ($data['product_ids_json'] ?? []);
        if (is_string($rawProductIds)) {
            $rawProductIds = json_decode($rawProductIds, true);
        }
        $productIdsList = is_array($rawProductIds)
            ? array_values(array_unique(array_filter(array_map('intval', $rawProductIds), static fn(int $productId): bool => $productId > 0)))
            : [];
        $productIds = json_encode($productIdsList, JSON_UNESCAPED_SLASHES);

        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return 0;
            $newId = $id > 0 ? $id : (count(self::$mockCollections) + 1);
            $normalized = array_merge($data, [
                'id' => $newId,
                'title' => $title,
                'slug' => $slug,
                'description' => $tagline,
                'tagline' => $tagline,
                'image_url' => $image,
                'display_order' => $order,
                'item_count' => $itemCount,
                'product_ids' => $productIdsList,
                'product_ids_json' => $productIds,
                'status' => $active === 1 ? 'active' : 'inactive',
                'is_active' => $active
            ]);
            self::$mockCollections[$newId] = $normalized;
            return $newId;
        }

        try {
            if ($id > 0) {
                $stmt = $db->prepare("
                    UPDATE `curated_collections` SET
                        `title` = :t, `slug` = :s, `tagline` = :tag, `image_url` = :img,
                        `badge` = :b, `display_order` = :ord, `is_active` = :act,
                        `product_ids_json` = :pids, `updated_at` = NOW()
                    WHERE `id` = :id
                ");
                $stmt->execute([
                    ':t' => $title, ':s' => $slug, ':tag' => $tagline, ':img' => $image,
                    ':b' => $badge, ':ord' => $order, ':act' => $active, ':pids' => $productIds, ':id' => $id
                ]);
                return $id;
            } else {
                $stmt = $db->prepare("
                    INSERT INTO `curated_collections` (
                        `title`, `slug`, `tagline`, `image_url`, `badge`, `display_order`, `is_active`, `product_ids_json`, `created_at`
                    ) VALUES (
                        :t, :s, :tag, :img, :b, :ord, :act, :pids, NOW()
                    )
                ");
                $stmt->execute([
                    ':t' => $title, ':s' => $slug, ':tag' => $tagline, ':img' => $image,
                    ':b' => $badge, ':ord' => $order, ':act' => $active, ':pids' => $productIds
                ]);
                return (int)$db->lastInsertId();
            }
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function createCuratedCollection(array $data): int
    {
        return self::saveCuratedCollection($data);
    }

    public static function updateCuratedCollection(int $id, array $data): bool
    {
        $data['id'] = $id;
        return self::saveCuratedCollection($data) > 0;
    }

    public static function deleteCuratedCollection(int $id): bool
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            if (!isset(self::$mockCollections[$id])) return false;
            unset(self::$mockCollections[$id]);
            return true;
        }

        try {
            $stmt = $db->prepare("DELETE FROM `curated_collections` WHERE `id` = :id");
            return $stmt->execute([':id' => $id]) && $stmt->rowCount() === 1;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ─────────────────────────────────────────────────────────────
    // 4. CURATED PRODUCT LISTS (Featured, Best Sellers, New Arrivals)
    // ─────────────────────────────────────────────────────────────

    public static function getCuratedProductIds(string $listType): array
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) {
                self::recordReadStatus('curated_product_ids:' . $listType, 'unavailable');
                return [];
            }
            self::recordReadStatus('curated_product_ids:' . $listType, 'demo');
            return self::$mockCuratedLists[$listType] ?? [1, 2, 3];
        }

        try {
            $stmt = $db->prepare("SELECT `product_id` FROM `curated_product_lists` WHERE `list_type` = :lt AND `is_active` = 1 ORDER BY `sort_order` ASC");
            $stmt->execute([':lt' => $listType]);
            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            self::recordReadStatus('curated_product_ids:' . $listType, 'connected');
            return array_map('intval', $ids ?: []);
        } catch (\Throwable $e) {
            error_log("ContentManager::getCuratedProductIds error: " . $e->getMessage());
            self::recordReadStatus('curated_product_ids:' . $listType, 'error');
            return [];
        }
    }

    public static function getCuratedProducts(string $listType, bool $onlyActive = true, string $role = 'guest'): array
    {
        $ids = self::getCuratedProductIds($listType);
        $db = Database::getConnection();
        $isMock = $db === null || Database::isMockMode();
        $normalizedRole = strtolower(trim($role));
        $allProducts = $normalizedRole === 'admin' && !$onlyActive
            ? ProductCatalog::getAll(true)
            : ProductCatalog::getForRole($normalizedRole);

        $results = [];
        $catalogMap = [];
        foreach ($allProducts as $p) {
            $catalogMap[(int)$p['id']] = $p;
        }

        foreach ($ids as $pid) {
            if (isset($catalogMap[$pid])) {
                $results[] = $catalogMap[$pid];
            } elseif ($isMock && self::demoContentAllowed()) {
                // Synthetic records keep offline development and tests usable.
                $results[] = [
                    'id' => $pid,
                    'name' => 'Royal Paithani Silk Saree #' . $pid,
                    'title' => 'Royal Paithani Silk Saree #' . $pid,
                    'sku' => 'SILK-' . str_pad((string)$pid, 4, '0', STR_PAD_LEFT),
                    'price' => 2450.00,
                    'wholesale_price' => 2450.00,
                    'featured_image' => '/assets/images/product1.png',
                    'image_url' => '/assets/images/product1.png',
                    'status' => 'in_stock'
                ];
            }
        }
        return $results;
    }

    public static function setCuratedProducts(string $listType, array $productIds): bool
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            self::$mockCuratedLists[$listType] = array_map('intval', $productIds);
            return true;
        }

        try {
            $db->beginTransaction();
            $stmtDel = $db->prepare("DELETE FROM `curated_product_lists` WHERE `list_type` = :lt");
            $stmtDel->execute([':lt' => $listType]);

            $stmtIns = $db->prepare("
                INSERT INTO `curated_product_lists` (`list_type`, `product_id`, `sort_order`, `is_active`, `created_at`)
                VALUES (:lt, :pid, :sort, 1, NOW())
            ");
            $order = 1;
            foreach ($productIds as $pid) {
                $pidInt = (int)$pid;
                if ($pidInt > 0) {
                    $stmtIns->execute([':lt' => $listType, ':pid' => $pidInt, ':sort' => $order++]);
                }
            }
            $db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            return false;
        }
    }

    // ─────────────────────────────────────────────────────────────
    // 5. ANNOUNCEMENTS & STOREWIDE MARQUEE
    // ─────────────────────────────────────────────────────────────

    public static function getAnnouncements($param1 = true, $param2 = null): array
    {
        $onlyActive = true;
        $placement = null;

        if (is_bool($param1)) {
            $onlyActive = $param1;
            if (is_string($param2) && $param2 !== '') {
                $placement = $param2;
            }
        } elseif (is_string($param1) && $param1 !== '') {
            $placement = $param1;
            if (is_bool($param2)) {
                $onlyActive = $param2;
            }
        }

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) {
                self::recordReadStatus('announcements', 'unavailable');
                return [];
            }
            self::recordReadStatus('announcements', 'demo');
            $anns = !empty(self::$mockAnnouncements) ? array_values(self::$mockAnnouncements) : self::getFallbackAnnouncements();
            if ($onlyActive) {
                $anns = array_filter($anns, fn($a) => ($a['status'] ?? 'active') === 'active' || (int)($a['is_active'] ?? 1) === 1);
            }
            if ($placement !== null) {
                $anns = array_filter($anns, fn($a) => ($a['placement'] ?? 'topbar') === $placement);
            }
            return array_values($anns);
        }

        try {
            $where = [];
            $params = [];
            if ($onlyActive) {
                $where[] = "`is_active` = 1";
            }
            if (!empty($placement)) {
                $where[] = "`placement` = :pl";
                $params[':pl'] = $placement;
            }
            $whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";
            $sql = "SELECT * FROM `announcements` {$whereSql} ORDER BY `display_order` ASC, `id` DESC";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            self::recordReadStatus('announcements', 'connected');
            foreach ($rows as &$row) {
                $row['status'] = ((int)($row['is_active'] ?? 1) === 1) ? 'active' : 'inactive';
                $row['is_marquee'] = (int)($row['is_marquee'] ?? 1);
            }
            unset($row);
            return $rows;
        } catch (\Throwable $e) {
            error_log("ContentManager::getAnnouncements error: " . $e->getMessage());
            self::recordReadStatus('announcements', 'error');
            return [];
        }
    }

    public static function saveAnnouncement(array $data): int
    {
        $db = Database::getConnection();
        $id = (int)($data['id'] ?? 0);
        $providedData = $data;
        if ($id > 0) {
            $existing = [];
            if ($db !== null && !Database::isMockMode()) {
                try {
                    $existingStmt = $db->prepare('SELECT * FROM `announcements` WHERE `id` = :id LIMIT 1');
                    $existingStmt->execute([':id' => $id]);
                    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                } catch (\Throwable $e) {
                    return 0;
                }
            } else {
                $existing = self::$mockAnnouncements[$id] ?? [];
            }
            if (!$existing) return 0;
            $data = array_merge($existing, $data);
        }
        $title = trim((string)($data['title'] ?? ''));
        $msg = trim((string)($data['message'] ?? ''));
        $link = trim((string)($data['link_url'] ?? ''));
        $placement = trim((string)($data['placement'] ?? 'topbar'));
        $bgColor = trim((string)($data['bg_color'] ?? '#8A681F'));
        $textColor = trim((string)($data['text_color'] ?? '#FFFFFF'));
        $isMarquee = isset($data['is_marquee']) ? (int)$data['is_marquee'] : 1;
        if (array_key_exists('is_active', $providedData)) {
            $isActive = (int)$providedData['is_active'];
        } elseif (array_key_exists('status', $providedData)) {
            $isActive = (($providedData['status'] ?? 'active') === 'active') ? 1 : 0;
        } else {
            $isActive = (int)($data['is_active'] ?? 1);
        }
        $order = (int)($data['display_order'] ?? 1);

        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return 0;
            $newId = $id > 0 ? $id : (count(self::$mockAnnouncements) + 1);
            $normalized = array_merge($data, [
                'id' => $newId,
                'title' => $title,
                'message' => $msg,
                'link_url' => $link,
                'placement' => $placement,
                'bg_color' => $bgColor,
                'text_color' => $textColor,
                'status' => $isActive === 1 ? 'active' : 'inactive',
                'is_active' => $isActive,
                'display_order' => $order
            ]);
            self::$mockAnnouncements[$newId] = $normalized;
            return $newId;
        }

        try {
            if ($id > 0) {
                $stmt = $db->prepare("
                    UPDATE `announcements` SET
                        `title` = :t, `message` = :m, `link_url` = :link, `placement` = :pl,
                        `bg_color` = :bg, `text_color` = :txt, `is_marquee` = :marq,
                        `is_active` = :act, `display_order` = :ord
                    WHERE `id` = :id
                ");
                $stmt->execute([
                    ':t' => $title, ':m' => $msg, ':link' => $link, ':pl' => $placement,
                    ':bg' => $bgColor, ':txt' => $textColor, ':marq' => $isMarquee,
                    ':act' => $isActive, ':ord' => $order, ':id' => $id
                ]);
                return $id;
            } else {
                $stmt = $db->prepare("
                    INSERT INTO `announcements` (`title`, `message`, `link_url`, `placement`, `bg_color`, `text_color`, `is_marquee`, `is_active`, `display_order`, `created_at`)
                    VALUES (:t, :m, :link, :pl, :bg, :txt, :marq, :act, :ord, NOW())
                ");
                $stmt->execute([
                    ':t' => $title, ':m' => $msg, ':link' => $link, ':pl' => $placement,
                    ':bg' => $bgColor, ':txt' => $textColor, ':marq' => $isMarquee,
                    ':act' => $isActive, ':ord' => $order
                ]);
                return (int)$db->lastInsertId();
            }
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function createAnnouncement(array $data): int
    {
        return self::saveAnnouncement($data);
    }

    public static function updateAnnouncement(int $id, array $data): bool
    {
        $data['id'] = $id;
        return self::saveAnnouncement($data) > 0;
    }

    public static function deleteAnnouncement(int $id): bool
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            if (!isset(self::$mockAnnouncements[$id])) return false;
            unset(self::$mockAnnouncements[$id]);
            return true;
        }

        try {
            $stmt = $db->prepare("DELETE FROM `announcements` WHERE `id` = :id");
            return $stmt->execute([':id' => $id]) && $stmt->rowCount() === 1;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ─────────────────────────────────────────────────────────────
    // 6. SEO METADATA
    // ─────────────────────────────────────────────────────────────

    public static function getSeoMetadata(string $pageRoute = '/'): array
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) {
                self::recordReadStatus('seo', 'unavailable');
                return [];
            }
            self::recordReadStatus('seo', 'demo');
            return self::$mockSeo[$pageRoute] ?? self::getFallbackSeo($pageRoute);
        }

        try {
            $stmt = $db->prepare("SELECT * FROM `seo_metadata` WHERE `page_route` = :route LIMIT 1");
            $stmt->execute([':route' => $pageRoute]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                self::recordReadStatus('seo', 'connected');
                return $row;
            }
            $fallback = self::demoContentAllowed();
            self::recordReadStatus('seo', $fallback ? 'demo' : 'connected');
            return $fallback ? self::getFallbackSeo($pageRoute) : [];
        } catch (\Throwable $e) {
            error_log("ContentManager::getSeoMetadata error: " . $e->getMessage());
            self::recordReadStatus('seo', 'error');
            return self::demoContentAllowed() ? self::getFallbackSeo($pageRoute) : [];
        }
    }

    public static function saveSeoMetadata(string $pageRoute, array $data): bool
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            self::$mockSeo[$pageRoute] = array_merge($data, ['page_route' => $pageRoute]);
            return true;
        }

        try {
            $stmt = $db->prepare("
                INSERT INTO `seo_metadata` (`page_route`, `meta_title`, `meta_description`, `meta_keywords`, `og_title`, `og_description`, `og_image`, `canonical_url`, `updated_at`)
                VALUES (:r, :t, :d, :k, :ogt, :ogd, :og, :c, NOW())
                ON DUPLICATE KEY UPDATE
                    `meta_title` = VALUES(`meta_title`),
                    `meta_description` = VALUES(`meta_description`),
                    `meta_keywords` = VALUES(`meta_keywords`),
                    `og_title` = VALUES(`og_title`),
                    `og_description` = VALUES(`og_description`),
                    `og_image` = VALUES(`og_image`),
                    `canonical_url` = VALUES(`canonical_url`),
                    `updated_at` = NOW()
            ");
            return $stmt->execute([
                ':r' => $pageRoute,
                ':t' => $data['meta_title'] ?? '',
                ':d' => $data['meta_description'] ?? '',
                ':k' => $data['meta_keywords'] ?? '',
                ':ogt' => $data['og_title'] ?? $data['meta_title'] ?? '',
                ':ogd' => $data['og_description'] ?? $data['meta_description'] ?? '',
                ':og' => $data['og_image_url'] ?? $data['og_image'] ?? '',
                ':c' => $data['canonical_url'] ?? ''
            ]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function setSeoMetadata(string $pageRoute, array $data): bool
    {
        return self::saveSeoMetadata($pageRoute, $data);
    }

    // ─────────────────────────────────────────────────────────────
    // 7. SHARE TEMPLATES & SOCIAL CHANNELS
    // ─────────────────────────────────────────────────────────────

    public static function getShareTemplates($channel = ''): array
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) {
                self::recordReadStatus('share_templates', 'unavailable');
                return [];
            }
            self::recordReadStatus('share_templates', 'demo');
            $all = !empty(self::$mockTemplates) ? array_values(self::$mockTemplates) : self::getFallbackTemplates();
            if (!empty($channel)) {
                $all = array_filter($all, fn($t) => ($t['channel'] ?? '') === $channel);
            }
            return array_values($all);
        }

        try {
            if (!empty($channel)) {
                $stmt = $db->prepare("SELECT * FROM `share_templates` WHERE `channel` = :ch AND `is_active` = 1");
                $stmt->execute([':ch' => $channel]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $stmt = $db->query("SELECT * FROM `share_templates` ORDER BY `id` ASC");
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            if (!empty($rows)) {
                foreach ($rows as &$r) {
                    $r['content_body'] = $r['content_body'] ?? ($r['template_body'] ?? '');
                    $r['template_body'] = $r['template_body'] ?? $r['content_body'];
                    $r['status'] = ((int)($r['is_active'] ?? 1) === 1) ? 'active' : 'inactive';
                }
                unset($r);
            }
            self::recordReadStatus('share_templates', 'connected');
            return $rows;
        } catch (\Throwable $e) {
            error_log("ContentManager::getShareTemplates error: " . $e->getMessage());
            self::recordReadStatus('share_templates', 'error');
            return [];
        }
    }

    public static function getShareTemplateByKey(string $templateKey): ?array
    {
        $templateKey = trim($templateKey);
        if ($templateKey === '') return null;
        $all = self::getShareTemplates();
        foreach ($all as $t) {
            $isActive = array_key_exists('is_active', $t)
                ? (int)$t['is_active'] === 1
                : strtolower((string)($t['status'] ?? 'active')) === 'active';
            if ($isActive && (string)($t['template_key'] ?? '') === $templateKey) {
                return $t;
            }
        }
        return null;
    }

    public static function saveShareTemplate(string $channel, string $title, string $templateBody): bool
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            $id = count(self::$mockTemplates) + 1;
            self::$mockTemplates[$channel] = [
                'id' => $id,
                'channel' => $channel,
                'template_key' => $channel . '_template',
                'title' => $title,
                'content_body' => $templateBody,
                'template_body' => $templateBody,
                'is_active' => 1
            ];
            return true;
        }

        try {
            $stmt = $db->prepare("
                INSERT INTO `share_templates` (`channel`, `title`, `template_body`, `is_active`, `updated_at`)
                VALUES (:ch, :t, :b, 1, NOW())
                ON DUPLICATE KEY UPDATE
                    `title` = VALUES(`title`),
                    `template_body` = VALUES(`template_body`),
                    `updated_at` = NOW()
            ");
            return $stmt->execute([':ch' => $channel, ':t' => $title, ':b' => $templateBody]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function createShareTemplate(array $data): int
    {
        $key = trim((string)($data['template_key'] ?? 'tpl_' . time()));
        $title = trim((string)($data['title'] ?? 'Share Template'));
        $channel = trim((string)($data['channel'] ?? 'whatsapp'));
        $body = trim((string)($data['content_body'] ?? $data['template_body'] ?? ''));

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return 0;
            $id = count(self::$mockTemplates) + 1;
            self::$mockTemplates[$id] = [
                'id' => $id,
                'template_key' => $key,
                'title' => $title,
                'channel' => $channel,
                'content_body' => $body,
                'template_body' => $body,
                'status' => 'active',
                'is_active' => 1
            ];
            return $id;
        }

        try {
            $stmt = $db->prepare("
                INSERT INTO `share_templates` (`template_key`, `channel`, `title`, `template_body`, `is_active`, `created_at`)
                VALUES (:k, :ch, :t, :b, 1, NOW())
            ");
            $stmt->execute([':k' => $key, ':ch' => $channel, ':t' => $title, ':b' => $body]);
            return (int)$db->lastInsertId();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function updateShareTemplate(int $id, array $data): bool
    {
        if ($id <= 0) return false;
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            if (isset(self::$mockTemplates[$id])) {
                self::$mockTemplates[$id] = array_merge(self::$mockTemplates[$id], $data);
                return true;
            }
            return false;
        }

        try {
            $exists = $db->prepare('SELECT 1 FROM `share_templates` WHERE `id` = :id LIMIT 1');
            $exists->execute([':id' => $id]);
            if ($exists->fetchColumn() === false) return false;

            $fields = [];
            $params = [':id' => $id];
            if (isset($data['title'])) { $fields[] = "`title` = :t"; $params[':t'] = $data['title']; }
            if (isset($data['channel'])) { $fields[] = "`channel` = :ch"; $params[':ch'] = $data['channel']; }
            if (isset($data['content_body'])) { $fields[] = "`template_body` = :b"; $params[':b'] = $data['content_body']; }

            if (empty($fields)) return true;
            $sql = "UPDATE `share_templates` SET " . implode(", ", $fields) . ", `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id";
            $stmt = $db->prepare($sql);
            return $stmt->execute($params);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function deleteShareTemplate(int $id): bool
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            if (!isset(self::$mockTemplates[$id])) return false;
            unset(self::$mockTemplates[$id]);
            return true;
        }

        try {
            $stmt = $db->prepare("DELETE FROM `share_templates` WHERE `id` = :id");
            return $stmt->execute([':id' => $id]) && $stmt->rowCount() === 1;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function renderShareTemplate(string $body, array $vars): string
    {
        $result = $body;
        foreach ($vars as $key => $val) {
            $result = str_replace('{' . $key . '}', (string)$val, $result);
        }
        return $result;
    }

    public static function getSocialChannels(bool $onlyActive = true): array
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) {
                self::recordReadStatus('social_channels', 'unavailable');
                return [];
            }
            self::recordReadStatus('social_channels', 'demo');
            $channels = !empty(self::$mockSocial) ? array_values(self::$mockSocial) : self::getFallbackSocial();
            if ($onlyActive) {
                $channels = array_filter($channels, static fn($c) => array_key_exists('is_active', $c)
                    ? (int)$c['is_active'] === 1
                    : strtolower((string)($c['status'] ?? 'active')) === 'active');
            }
            return array_values($channels);
        }

        try {
            $sql = "SELECT * FROM `social_channels` " . ($onlyActive ? "WHERE `is_active` = 1 " : "") . "ORDER BY `sort_order` ASC";
            $stmt = $db->query($sql);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$row) {
                $row['channel_key'] = $row['channel_key'] ?? ($row['platform'] ?? '');
                $row['handle'] = $row['handle'] ?? '';
                $row['title'] = $row['title'] ?? ($row['display_name'] ?? '');
                $rawUrl = $row['url'] ?? ($row['account_url'] ?? '');
                $row['url'] = self::isValidSocialChannelUrl($rawUrl) ? trim($rawUrl) : '';
                $row['display_order'] = (int)($row['display_order'] ?? ($row['sort_order'] ?? 0));
                $row['status'] = ((int)($row['is_active'] ?? 1) === 1) ? 'active' : 'inactive';
            }
            unset($row);
            self::recordReadStatus('social_channels', 'connected');
            return $rows;
        } catch (\Throwable $e) {
            error_log("ContentManager::getSocialChannels error: " . $e->getMessage());
            self::recordReadStatus('social_channels', 'error');
            return [];
        }
    }

    /** Allow only bounded public HTTP(S) URLs for saved social channel links. */
    public static function isValidSocialChannelUrl(mixed $value): bool
    {
        if (!is_string($value)) return false;
        $url = trim($value);
        if ($url === '' || strlen($url) > 255 || preg_match('/[\x00-\x20\x7F\\\\]/', $url)) return false;
        $parts = parse_url($url);
        return is_array($parts)
            && in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
            && !empty($parts['host'])
            && !isset($parts['user']) && !isset($parts['pass'])
            && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    public static function createSocialChannel(array $data): int
    {
        $db = Database::getConnection();
        $rawKey = $data['channel_key'] ?? $data['platform'] ?? 'custom';
        $rawTitle = $data['title'] ?? $data['display_name'] ?? 'Social';
        $rawHandle = $data['handle'] ?? '';
        $rawUrl = $data['url'] ?? $data['account_url'] ?? '';
        $rawOrder = $data['display_order'] ?? $data['sort_order'] ?? 1;
        $rawStatus = $data['status'] ?? 'active';
        $rawIcon = $data['icon_key'] ?? $rawKey;
        $validOrder = (is_int($rawOrder) && $rawOrder >= 0 && $rawOrder <= 999)
            || (is_string($rawOrder) && preg_match('/^(?:0|[1-9][0-9]{0,2})$/D', $rawOrder));
        if (!is_string($rawKey) || !preg_match('/^[a-z][a-z0-9_-]{0,49}$/D', trim($rawKey))
            || !is_string($rawTitle) || trim($rawTitle) === '' || strlen(trim($rawTitle)) > 100
            || !is_string($rawHandle) || strlen(trim($rawHandle)) > 100
            || !self::isValidSocialChannelUrl($rawUrl) || !$validOrder
            || !is_string($rawStatus) || !in_array($rawStatus, ['active', 'inactive'], true)
            || !is_string($rawIcon) || !preg_match('/^[a-z][a-z0-9_-]{0,49}$/D', trim($rawIcon))) {
            return 0;
        }
        $key = trim($rawKey);
        $title = trim($rawTitle);
        $handle = trim($rawHandle);
        $url = trim($rawUrl);
        $icon = trim($rawIcon);
        $order = (int)$rawOrder;
        $isActive = $rawStatus === 'active' ? 1 : 0;

        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return 0;
            $id = count(self::$mockSocial) + 1;
            self::$mockSocial[$id] = [
                'id' => $id,
                'channel_key' => $key,
                'platform' => $key,
                'title' => $title,
                'display_name' => $title,
                'handle' => $handle,
                'url' => $url,
                'account_url' => $url,
                'icon_svg' => $icon,
                'icon_key' => $icon,
                'display_order' => $order,
                'sort_order' => $order,
                'status' => $rawStatus,
                'is_active' => $isActive
            ];
            return $id;
        }

        try {
            $stmt = $db->prepare("
                INSERT INTO `social_channels` (`platform`, `display_name`, `handle`, `account_url`, `icon_key`, `is_active`, `sort_order`)
                VALUES (:p, :n, :h, :u, :i, :act, :ord)
            ");
            $stmt->execute([
                ':p' => $key, ':n' => $title, ':h' => $handle,
                ':u' => $url, ':i' => $icon, ':act' => $isActive, ':ord' => $order
            ]);
            return (int)$db->lastInsertId();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function updateSocialChannel(int $id, array $data): bool
    {
        if ($id <= 0 || array_diff(array_keys($data), ['title', 'handle', 'url', 'display_order', 'status'])) return false;
        if (array_key_exists('title', $data) && (!is_string($data['title']) || trim($data['title']) === '' || strlen(trim($data['title'])) > 100)) return false;
        if (array_key_exists('handle', $data) && (!is_string($data['handle']) || strlen(trim($data['handle'])) > 100)) return false;
        if (array_key_exists('url', $data) && !self::isValidSocialChannelUrl($data['url'])) return false;
        if (array_key_exists('status', $data) && (!is_string($data['status']) || !in_array($data['status'], ['active', 'inactive'], true))) return false;
        if (array_key_exists('display_order', $data)) {
            $rawOrder = $data['display_order'];
            if (!(is_int($rawOrder) && $rawOrder >= 0 && $rawOrder <= 999)
                && !(is_string($rawOrder) && preg_match('/^(?:0|[1-9][0-9]{0,2})$/D', $rawOrder))) return false;
        }
        foreach (['title', 'handle', 'url'] as $textField) {
            if (array_key_exists($textField, $data)) $data[$textField] = trim($data[$textField]);
        }
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            if (isset(self::$mockSocial[$id])) {
                $channel = array_merge(self::$mockSocial[$id], $data);
                if (isset($data['title'])) $channel['display_name'] = $data['title'];
                if (isset($data['url'])) $channel['account_url'] = $data['url'];
                if (isset($data['display_order'])) $channel['sort_order'] = (int)$data['display_order'];
                if (isset($data['status'])) $channel['is_active'] = $data['status'] === 'active' ? 1 : 0;
                self::$mockSocial[$id] = $channel;
            }
            return isset(self::$mockSocial[$id]);
        }

        try {
            $exists = $db->prepare('SELECT 1 FROM `social_channels` WHERE `id` = :id LIMIT 1');
            $exists->execute([':id' => $id]);
            if ($exists->fetchColumn() === false) return false;

            $fields = [];
            $params = [':id' => $id];
            if (isset($data['title'])) { $fields[] = "`display_name` = :n"; $params[':n'] = $data['title']; }
            if (isset($data['handle'])) { $fields[] = "`handle` = :h"; $params[':h'] = $data['handle']; }
            if (isset($data['url'])) { $fields[] = "`account_url` = :u"; $params[':u'] = $data['url']; }
            if (isset($data['display_order'])) { $fields[] = "`sort_order` = :ord"; $params[':ord'] = (int)$data['display_order']; }
            if (isset($data['status'])) {
                $fields[] = "`is_active` = :act";
                $params[':act'] = ($data['status'] === 'active' ? 1 : 0);
            }

            if (empty($fields)) return true;
            $sql = "UPDATE `social_channels` SET " . implode(", ", $fields) . ", `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id";
            $stmt = $db->prepare($sql);
            return $stmt->execute($params);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function deleteSocialChannel(int $id): bool
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            if (!self::demoContentAllowed()) return false;
            if (!isset(self::$mockSocial[$id])) return false;
            unset(self::$mockSocial[$id]);
            return true;
        }

        try {
            $stmt = $db->prepare("DELETE FROM `social_channels` WHERE `id` = :id");
            return $stmt->execute([':id' => $id]) && $stmt->rowCount() === 1;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ─────────────────────────────────────────────────────────────
    // FALLBACK DATA GENERATORS (Offline & Zero Config Guarantee)
    // ─────────────────────────────────────────────────────────────

    private static function getFallbackBanners(?string $type, bool $onlyActive): array
    {
        $all = [
            [
                'id'               => 1,
                'banner_type'      => 'hero_slider',
                'placement'        => 'hero',
                'title'            => "Surat's Premier Silk Saree Mill Hub",
                'subtitle'         => "Direct Wholesale Weaving from Surat Textile Market",
                'tagline'          => "Heritage Banarasi, Kanjivaram & Designer Georgette",
                'badge'            => "DIRECT MILL PRICING",
                'badge_text'       => "DIRECT MILL PRICING",
                'image'            => "/assets/images/hero-banner.png",
                'image_url'        => "/assets/images/hero-banner.png",
                'image_mobile'     => "/assets/images/hero-banner.png",
                'image_mobile_url' => "/assets/images/hero-banner.png",
                'bg_color'         => "#181512",
                'cta_text'         => "Browse Wholesale Lot",
                'button_text'      => "Browse Wholesale Lot",
                'cta_url'          => "/shop.php",
                'link_url'         => "/shop.php",
                'status'           => "active",
                'display_order'    => 1
            ],
            [
                'id'               => 2,
                'banner_type'      => 'hero_slider',
                'placement'        => 'hero',
                'title'            => "100% Cash On Delivery Available Across India",
                'subtitle'         => "0% Advance Risk-Free Reseller Purchasing",
                'tagline'          => "Daily Fast Dispatch via Delhivery & Express Cargo",
                'badge'            => "COD AVAILABLE",
                'badge_text'       => "COD AVAILABLE",
                'image'            => "/assets/images/product2.png",
                'image_url'        => "/assets/images/product2.png",
                'image_mobile'     => "/assets/images/product2.png",
                'image_mobile_url' => "/assets/images/product2.png",
                'bg_color'         => "#2A241E",
                'cta_text'         => "Join Reseller Network",
                'button_text'      => "Join Reseller Network",
                'cta_url'          => "/reseller.php",
                'link_url'         => "/reseller.php",
                'status'           => "active",
                'display_order'    => 2
            ],
            [
                'id'               => 3,
                'banner_type'      => 'promo_banner',
                'placement'        => 'promo_strip',
                'title'            => "Festival Wedding Silk Collection",
                'subtitle'         => "Special Wholesale Slab Discounts on Orders Above ₹15,000",
                'tagline'          => "Surat Mill Exclusive Catalogue",
                'badge'            => "FESTIVAL SPECIAL",
                'badge_text'       => "FESTIVAL SPECIAL",
                'image'            => "/assets/images/product3.png",
                'image_url'        => "/assets/images/product3.png",
                'image_mobile'     => "/assets/images/product3.png",
                'image_mobile_url' => "/assets/images/product3.png",
                'bg_color'         => "#5A4210",
                'cta_text'         => "View Wedding Catalogue",
                'button_text'      => "View Wedding Catalogue",
                'cta_url'          => "/shop.php?category=wedding",
                'link_url'         => "/shop.php?category=wedding",
                'status'           => "active",
                'display_order'    => 3
            ]
        ];

        if ($type !== null) {
            $all = array_filter($all, fn($b) => $b['banner_type'] === $type || $b['placement'] === $type);
        }
        if ($onlyActive) {
            $all = array_filter($all, fn($b) => $b['status'] === 'active');
        }
        return array_values($all);
    }

    private static function getFallbackHomepageSections(bool $onlyActive): array
    {
        return [
            ['id' => 1, 'section_key' => 'hero_slider', 'title' => 'Hero Banner', 'subtitle' => '', 'section_type' => 'hero_slider', 'display_order' => 1, 'is_active' => 1],
            ['id' => 2, 'section_key' => 'category_grid', 'title' => 'Shop By Category', 'subtitle' => '', 'section_type' => 'category_grid', 'display_order' => 2, 'is_active' => 1],
            ['id' => 3, 'section_key' => 'featured_products', 'title' => 'Trending Now', 'subtitle' => '', 'section_type' => 'product_carousel', 'display_order' => 3, 'is_active' => 1],
            ['id' => 4, 'section_key' => 'deals', 'title' => 'Current Offers', 'subtitle' => '', 'section_type' => 'product_carousel', 'display_order' => 4, 'is_active' => 1],
            ['id' => 5, 'section_key' => 'collections_grid', 'title' => 'Signature Collections', 'subtitle' => '', 'section_type' => 'collection_grid', 'display_order' => 5, 'is_active' => 1],
            ['id' => 6, 'section_key' => 'recommended_products', 'title' => 'Browse the Collection', 'subtitle' => '', 'section_type' => 'product_carousel', 'display_order' => 6, 'is_active' => 1],
            ['id' => 7, 'section_key' => 'customer_reviews', 'title' => 'Reviews from Our Customers', 'subtitle' => '', 'section_type' => 'review_carousel', 'display_order' => 7, 'is_active' => 1],
            ['id' => 8, 'section_key' => 'product_videos', 'title' => 'Watch Product Videos', 'subtitle' => '', 'section_type' => 'video_reel', 'display_order' => 8, 'is_active' => 1],
        ];
    }

    private static function getFallbackCollections(bool $onlyActive): array
    {
        return [
            ['id' => 1, 'title' => 'Surat Wedding Silks', 'slug' => 'surat-wedding-silks', 'tagline' => 'Zari woven bridal sarees', 'description' => 'Zari woven bridal sarees', 'badge' => 'BRIDAL', 'image_url' => '/assets/images/product1.png', 'display_order' => 1, 'item_count' => 12, 'status' => 'active', 'is_active' => 1, 'product_ids_json' => '[1,2]'],
            ['id' => 2, 'title' => 'Festive Georgette Sarees', 'slug' => 'festive-georgette', 'tagline' => 'Lightweight printed & embroidery work', 'description' => 'Lightweight printed & embroidery work', 'badge' => 'TRENDING', 'image_url' => '/assets/images/product2.png', 'display_order' => 2, 'item_count' => 18, 'status' => 'active', 'is_active' => 1, 'product_ids_json' => '[3,4]'],
            ['id' => 3, 'title' => 'Pure Cotton Daily Wear', 'slug' => 'pure-cotton', 'tagline' => 'Comfortable breathable textile', 'description' => 'Comfortable breathable textile', 'badge' => 'BEST VALUE', 'image_url' => '/assets/images/product3.png', 'display_order' => 3, 'item_count' => 24, 'status' => 'active', 'is_active' => 1, 'product_ids_json' => '[5]']
        ];
    }

    private static function getFallbackAnnouncements(): array
    {
        return [
            [
                'id'            => 1,
                'title'         => 'Free Delivery Alert',
                'message'       => "Surat Mill Direct Wholesale & Reseller HUB • 100% Cash On Delivery Available • Instant Dispatch",
                'link_url'      => "/shop.php",
                'placement'     => "topbar",
                'bg_color'      => "#8A681F",
                'text_color'    => "#FFFFFF",
                'is_marquee'    => 1,
                'status'        => 'active',
                'is_active'     => 1,
                'display_order' => 1
            ]
        ];
    }

    private static function getFallbackSeo(string $pageRoute): array
    {
        return [
            'page_route'       => $pageRoute,
            'meta_title'       => "DT Brand's & Jai Hanuman Tex — Premier Surat Sarees Wholesale & Reseller HUB",
            'meta_description' => "Direct from Surat weaving mill. Premium designer sarees, wedding silks, georgette, and cotton at direct wholesale mill prices. 100% COD & fast delivery.",
            'meta_keywords'    => "surat sarees wholesale, b2b saree manufacturer, jai hanuman tex, dt brands, reseller sarees",
            'og_title'         => "DT Brand's & Jai Hanuman Tex — Premier Surat Sarees Wholesale",
            'og_description'   => "Direct from Surat weaving mill. Premium designer sarees, wedding silks, georgette, and cotton at direct wholesale mill prices.",
            'canonical_url'    => "https://jaihanumantex.in" . ($pageRoute === '/' ? '/' : $pageRoute),
            'og_image_url'     => "/assets/images/hero-banner.png",
            'og_image'         => "/assets/images/hero-banner.png"
        ];
    }

    private static function getFallbackTemplates(string $channel = ''): array
    {
        $all = [
            [
                'id'            => 1,
                'template_key'  => 'reseller_product_card',
                'channel'       => 'whatsapp',
                'title'         => 'WhatsApp Reseller Saree Share',
                'content_body'  => "Namaste! ✨ Check out this premium saree catalogue from DT Brand's & Jai Hanuman Tex:\n\n👗 *{product_title}*\n⭐ MRP: Rs. {mrp}\n💰 Reseller Price: Rs. {reseller_price}\n💎 Your Margin: Rs. {reseller_margin}\n\nDirect Loom Order Link:\n{shop_url}\n\n100% Quality Assured from Surat Mill Depot. Call/WA: {phone}",
                'template_body' => "Namaste! ✨ Check out this premium saree catalogue from DT Brand's & Jai Hanuman Tex:\n\n👗 *{product_title}*\n⭐ MRP: Rs. {mrp}\n💰 Reseller Price: Rs. {reseller_price}\n💎 Your Margin: Rs. {reseller_margin}\n\nDirect Loom Order Link:\n{shop_url}\n\n100% Quality Assured from Surat Mill Depot. Call/WA: {phone}",
                'status'        => 'active',
                'is_active'     => 1
            ],
            [
                'id'            => 2,
                'template_key'  => 'reseller_margin_share',
                'channel'       => 'reseller',
                'title'         => 'Reseller Margin Share',
                'content_body'  => "✨ *Exclusive Saree Collection* ✨\n\n*{product_title}*\nSpecial Price: Rs. {reseller_price}\n\nOrder with Cash On Delivery: {order_link}",
                'template_body' => "✨ *Exclusive Saree Collection* ✨\n\n*{product_title}*\nSpecial Price: Rs. {reseller_price}\n\nOrder with Cash On Delivery: {order_link}",
                'status'        => 'active',
                'is_active'     => 1
            ]
        ];

        if (!empty($channel)) {
            $all = array_filter($all, fn($t) => $t['channel'] === $channel);
        }
        return array_values($all);
    }

    private static function getFallbackSocial(): array
    {
        return [
            ['id' => 1, 'channel_key' => 'whatsapp', 'platform' => 'whatsapp', 'title' => 'Official WhatsApp Concierge', 'display_name' => 'Official WhatsApp Concierge', 'handle' => '+91 70463 63528', 'url' => 'https://wa.me/917046363528', 'account_url' => 'https://wa.me/917046363528', 'icon_svg' => 'whatsapp', 'icon_key' => 'whatsapp', 'status' => 'active', 'is_active' => 1, 'display_order' => 1, 'sort_order' => 1],
            ['id' => 2, 'channel_key' => 'instagram', 'platform' => 'instagram', 'title' => 'Instagram Showcase', 'display_name' => 'Instagram Showcase', 'handle' => '@dtbrands', 'url' => 'https://instagram.com/dtbrands', 'account_url' => 'https://instagram.com/dtbrands', 'icon_svg' => 'instagram', 'icon_key' => 'instagram', 'status' => 'active', 'is_active' => 1, 'display_order' => 2, 'sort_order' => 2],
            ['id' => 3, 'channel_key' => 'youtube', 'platform' => 'youtube', 'title' => 'YouTube Mill Channel', 'display_name' => 'YouTube Mill Channel', 'handle' => '@dtbrands', 'url' => 'https://youtube.com/@dtbrands', 'account_url' => 'https://youtube.com/@dtbrands', 'icon_svg' => 'youtube', 'icon_key' => 'youtube', 'status' => 'active', 'is_active' => 1, 'display_order' => 3, 'sort_order' => 3],
            ['id' => 4, 'channel_key' => 'facebook', 'platform' => 'facebook', 'title' => 'Facebook Official Page', 'display_name' => 'Facebook Official Page', 'handle' => 'dtbrands', 'url' => 'https://facebook.com/dtbrands', 'account_url' => 'https://facebook.com/dtbrands', 'icon_svg' => 'facebook', 'icon_key' => 'facebook', 'status' => 'active', 'is_active' => 1, 'display_order' => 4, 'sort_order' => 4],
            ['id' => 5, 'channel_key' => 'telegram', 'platform' => 'telegram', 'title' => 'Telegram B2B Broadcast', 'display_name' => 'Telegram B2B Broadcast', 'handle' => 'dtbrands', 'url' => 'https://t.me/dtbrands', 'account_url' => 'https://t.me/dtbrands', 'icon_svg' => 'send', 'icon_key' => 'send', 'status' => 'active', 'is_active' => 1, 'display_order' => 5, 'sort_order' => 5]
        ];
    }
}
