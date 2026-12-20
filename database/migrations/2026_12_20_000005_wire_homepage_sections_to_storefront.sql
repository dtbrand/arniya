-- Register the existing public homepage templates for safe CMS visibility/order control.
-- INSERT IGNORE preserves any administrator-owned records already using these keys.
INSERT IGNORE INTO `homepage_sections`
    (`section_key`, `title`, `subtitle`, `section_type`, `display_order`, `is_active`, `config_json`)
VALUES
    ('hero_slider', 'Hero Banner', '', 'hero_slider', 1, 1, NULL),
    ('category_grid', 'Shop By Category', '', 'category_grid', 2, 1, NULL),
    ('featured_products', 'Trending Now', '', 'product_carousel', 3, 1, NULL),
    ('deals', 'Current Offers', '', 'product_carousel', 4, 1, NULL),
    ('collections_grid', 'Signature Collections', '', 'collection_grid', 5, 1, NULL),
    ('recommended_products', 'Browse the Collection', '', 'product_carousel', 6, 1, NULL),
    ('customer_reviews', 'Reviews from Our Customers', '', 'review_carousel', 7, 1, NULL),
    ('product_videos', 'Watch Product Videos', '', 'video_reel', 8, 1, NULL);
