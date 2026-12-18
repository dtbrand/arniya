-- Disable only unchanged sample marketing content from the original content seed.
-- Merchant-edited rows are preserved; newly created content stays under admin control.

UPDATE `announcements`
SET `is_active` = 0, `is_marquee` = 0
WHERE `message` = 'Surat Mill Direct Wholesale & Reseller HUB • 100% Cash On Delivery Available • Instant Dispatch'
  AND `link_url` = '/shop.php';

UPDATE `social_channels`
SET `is_active` = 0
WHERE (`platform` = 'instagram' AND `account_url` = 'https://instagram.com/dtbrands')
   OR (`platform` = 'youtube' AND `account_url` = 'https://youtube.com/@dtbrands')
   OR (`platform` = 'facebook' AND `account_url` = 'https://facebook.com/dtbrands')
   OR (`platform` = 'telegram' AND `account_url` = 'https://t.me/dtbrands');

UPDATE `share_templates`
SET `is_active` = 0
WHERE (`channel` = 'whatsapp'
       AND `title` = 'Reseller 1-Click WhatsApp Lot'
       AND `template_body` LIKE '%100% Quality Assured from Surat Mill Depot.%')
   OR (`channel` = 'reseller'
       AND `title` = 'Reseller Margin Share'
       AND `template_body` LIKE '%Order with Cash On Delivery:%');

DELETE FROM `seo_metadata`
WHERE (`page_route` = 'home'
       AND `meta_title` = 'DT Brand''s & Jai Hanuman Tex — Premier Surat Sarees Wholesale & Reseller HUB'
       AND `meta_description` = 'Direct from Surat weaving mill. Premium designer sarees, wedding silks, georgette, and cotton at direct wholesale mill prices. 100% COD & fast delivery.'
       AND `canonical_url` = 'https://jaihanumantex.in/')
   OR (`page_route` = 'wholesale'
       AND `meta_title` = 'Wholesale Saree Catalogue & Bulk Lot Inquiry — DT Brand''s'
       AND `meta_description` = 'Wholesale saree catalogues, MOQ lots, GST invoicing, and factory direct pricing for textile showrooms and bulk retailers.'
       AND `canonical_url` = 'https://jaihanumantex.in/wholesale.php');
