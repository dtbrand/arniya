-- Carrier metadata was previously seeded with demo "connected" flags and
-- success timestamps, although no outbound carrier clients are implemented.
-- Clear those claims while preserving provider names and endpoint references.

SET @dt_shipping_carriers_exists = (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'shipping_carriers'
);

SET @dt_clear_carrier_health_sql = IF(
    @dt_shipping_carriers_exists > 0,
    'UPDATE `shipping_carriers` SET `is_active` = 0, `is_configured` = 0, `last_successful_call` = NULL, `last_error` = ''Outbound carrier connector is not implemented'' WHERE `last_error` IS NULL AND ((`carrier_code` = ''delhivery'' AND `api_endpoint` = ''https://track.delhivery.com/api/v1/'' AND `sla_description` = ''19,000+ Pincodes | SLA: 2–4 Business Days | Full COD & Prepaid'') OR (`carrier_code` = ''bluedart'' AND `api_endpoint` = ''https://api.bluedart.com/servlet/RoutingServlet'' AND `sla_description` = ''Overnight Metro Air SLA: 24–48 Hours | High Security Bridal Ware'') OR (`carrier_code` = ''tci'' AND `api_endpoint` = ''https://tcil.com/tcil/tracking.html'' AND `sla_description` = ''Surface Transport for Master Bales >20kg | SLA: 3–6 Days Regional'') OR (`carrier_code` = ''dtdc'' AND `api_endpoint` = ''https://tracking.dtdc.com/ct/track'' AND `sla_description` = ''Extensive Tier-2/3 Reach | SLA: 2–5 Days Domestic Pincodes''))',
    'SELECT 1'
);

PREPARE dt_clear_carrier_health_stmt FROM @dt_clear_carrier_health_sql;
EXECUTE dt_clear_carrier_health_stmt;
DEALLOCATE PREPARE dt_clear_carrier_health_stmt;
