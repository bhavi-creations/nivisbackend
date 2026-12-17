-- Keep the effective discount in products.discount_percent for existing pricing callers.
SET @nivis_discount_override_ddl = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'products' AND COLUMN_NAME = 'discount_is_override'),
    'SELECT 1 WHERE 1 = 0',
    'ALTER TABLE products ADD COLUMN discount_is_override TINYINT(1) NOT NULL DEFAULT 0 AFTER discount_percent'
);
PREPARE nivis_discount_override FROM @nivis_discount_override_ddl;
EXECUTE nivis_discount_override;
DEALLOCATE PREPARE nivis_discount_override;

SET @nivis_catalog_discount_ddl = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'store_settings' AND COLUMN_NAME = 'catalog_discount_percent'),
    'SELECT 1 WHERE 1 = 0',
    'ALTER TABLE store_settings ADD COLUMN catalog_discount_percent DECIMAL(5,2) DEFAULT NULL'
);
PREPARE nivis_catalog_discount FROM @nivis_catalog_discount_ddl;
EXECUTE nivis_catalog_discount;
DEALLOCATE PREPARE nivis_catalog_discount;

-- A uniform existing catalog has a common rate that can be shown without changing prices.
UPDATE store_settings s
JOIN (
    SELECT MIN(discount_percent) AS common_discount
    FROM products WHERE deleted_at IS NULL
    HAVING COUNT(DISTINCT discount_percent) = 1 AND MAX(discount_is_override) = 0
) p ON s.id = 1
SET s.catalog_discount_percent = p.common_discount
WHERE s.catalog_discount_percent IS NULL;
