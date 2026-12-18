<?php
namespace DTBrand;

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ContentManager.php';

/** Safely renders active marketing banners in their configured storefront slots. */
final class BannerRenderer
{
    public static function render(string $placement, string $class = ''): string
    {
        $banners = ContentManager::getBanners(true, $placement);
        if (!$banners) return '';

        $html = '';
        if (empty($GLOBALS['dt_banner_placement_styles_printed'])) {
            $GLOBALS['dt_banner_placement_styles_printed'] = true;
            $html .= '<style>
.dt-placement-banner{position:relative;display:grid;grid-template-columns:minmax(0,1.25fr) minmax(220px,.75fr);align-items:center;gap:clamp(16px,3vw,36px);max-width:1240px;margin:18px auto;padding:clamp(16px,3vw,28px);overflow:hidden;border:1px solid #d4af37;border-radius:18px;background:#181512;color:#faf5e8;box-shadow:0 8px 24px rgba(24,21,18,.12)}
.dt-placement-banner__media{display:block;min-width:0;overflow:hidden;border-radius:12px}.dt-placement-banner__media img{display:block;width:100%;max-height:360px;aspect-ratio:16/6;object-fit:cover}.dt-placement-banner__copy{padding:8px}.dt-placement-banner__badge{display:inline-block;margin:0 0 8px;color:#e6ca65;font-size:.76rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase}.dt-placement-banner h2{margin:0 0 8px;color:inherit;font-size:clamp(1.2rem,2.2vw,1.8rem);line-height:1.2}.dt-placement-banner p{margin:0 0 16px;color:#e2e8f0;line-height:1.55}.dt-placement-banner__cta{display:inline-flex;min-height:42px;align-items:center;justify-content:center;padding:10px 18px;border:1px solid #8a681f;border-radius:10px;background:linear-gradient(135deg,#b8860b,#d4af37 50%,#e6ca65);color:#111827;font-weight:800;text-decoration:none}.dt-placement-banner--strip{grid-template-columns:minmax(0,1fr) auto;padding:14px 20px}.dt-placement-banner--strip .dt-placement-banner__media{display:none}.dt-placement-banner--strip .dt-placement-banner__copy{padding:0}.dt-placement-banner--strip h2{font-size:1.1rem}.dt-placement-banner--strip p{margin:4px 0 0}.dt-placement-banner--checkout{margin:0 0 16px;grid-template-columns:minmax(0,1fr) auto;padding:12px 16px}.dt-placement-banner--checkout .dt-placement-banner__media{display:none}.dt-placement-banner--checkout .dt-placement-banner__copy{padding:0}.dt-placement-banner--checkout h2{font-size:1rem}.dt-placement-banner--checkout p{margin:4px 0 0;font-size:.9rem}
@media(max-width:640px){.dt-placement-banner{grid-template-columns:1fr;margin:14px 12px;padding:14px;border-radius:14px}.dt-placement-banner__media img{aspect-ratio:16/8}.dt-placement-banner--strip,.dt-placement-banner--checkout{grid-template-columns:1fr;gap:10px}.dt-placement-banner--strip .dt-placement-banner__cta,.dt-placement-banner--checkout .dt-placement-banner__cta{justify-self:start}}
</style>';
        }

        $escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        foreach ($banners as $banner) {
            $image = trim((string)($banner['image_url'] ?? $banner['image'] ?? ''));
            if ($image === '' || !self::isSafeUrl($image, false)) continue;
            $mobileImage = trim((string)($banner['image_mobile'] ?? ''));
            if (!self::isSafeUrl($mobileImage, true)) $mobileImage = $image;
            $title = trim((string)($banner['title'] ?? ''));
            $subtitle = trim((string)($banner['subtitle'] ?? ''));
            $badge = trim((string)($banner['badge_text'] ?? ''));
            $button = trim((string)($banner['button_text'] ?? $banner['cta_text'] ?? 'Explore')) ?: 'Explore';
            $href = trim((string)($banner['cta_url'] ?? $banner['cta_link'] ?? '/shop.php'));
            $safeHref = self::isSafeUrl($href, false) ? $href : '/shop.php';
            $bannerClass = 'dt-placement-banner ' . $class;
            $html .= '<section class="' . $escape(trim($bannerClass)) . '" aria-label="' . $escape($title !== '' ? $title : 'Promotion') . '">';
            $html .= '<a class="dt-placement-banner__media" href="' . $escape($safeHref) . '" tabindex="-1" aria-hidden="true"><picture>';
            if ($mobileImage !== $image) $html .= '<source media="(max-width: 640px)" srcset="' . $escape($mobileImage) . '">';
            $html .= '<img src="' . $escape($image) . '" alt="" loading="lazy"></picture></a>';
            $html .= '<div class="dt-placement-banner__copy">';
            if ($badge !== '') $html .= '<span class="dt-placement-banner__badge">' . $escape($badge) . '</span>';
            if ($title !== '') $html .= '<h2>' . $escape($title) . '</h2>';
            if ($subtitle !== '') $html .= '<p>' . $escape($subtitle) . '</p>';
            $html .= '</div><a class="dt-placement-banner__cta" href="' . $escape($safeHref) . '">' . $escape($button) . '</a></section>';
        }
        return $html;
    }

    private static function isSafeUrl(string $url, bool $allowEmpty): bool
    {
        if ($url === '') return $allowEmpty;
        if (preg_match('/[\x00-\x20]/', $url) || str_contains($url, '\\')) return false;
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) return true;
        return (bool)filter_var($url, FILTER_VALIDATE_URL) && strtolower((string)parse_url($url, PHP_URL_SCHEME)) === 'https';
    }
}
