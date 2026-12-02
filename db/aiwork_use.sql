CREATE TABLE IF NOT EXISTS `aiv_modal_use` (
	`id` INT NOT NULL AUTO_INCREMENT,
	`uniacid` INT NOT NULL DEFAULT '0',
	`mid` INT NOT NULL DEFAULT '0',
	`vid` INT NOT NULL DEFAULT '0' COMMENT '首选版本ID',
	`product_type` VARCHAR(20) NOT NULL DEFAULT '' COMMENT '产品类型',
	`created_at` DATETIME NOT NULL DEFAULT (now()),
	`updated_at` DATETIME NOT NULL DEFAULT (now()),
	PRIMARY KEY (`id`, `uniacid`) USING BTREE,
	INDEX `uniacid` (`uniacid`) USING BTREE,
	INDEX `idx_list` (`uniacid`, `mid`) USING BTREE,
	INDEX `idx_preferred_type` (`uniacid`, `product_type`, `mid`, `vid`) USING BTREE
)
COMMENT='首选模型' COLLATE='utf8mb4_unicode_ci' ENGINE=InnoDB;

-- 可重复执行：字段不存在时才新增
SET @ddl := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `aiv_modal_use`
         ADD COLUMN `vid` INT NOT NULL DEFAULT 0 COMMENT ''首选版本ID'' AFTER `mid`',
        'DO 0'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'aiv_modal_use'
      AND COLUMN_NAME = 'vid'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 可重复执行：字段不存在时才新增
SET @ddl := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `aiv_modal_use`
         ADD COLUMN `product_type` VARCHAR(20) NOT NULL DEFAULT '''' COMMENT ''产品类型'' AFTER `vid`',
        'DO 0'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'aiv_modal_use'
      AND COLUMN_NAME = 'product_type'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 可重复执行：索引不存在时才新增
SET @ddl := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `aiv_modal_use`
         ADD INDEX `idx_preferred_type` (`uniacid`, `product_type`, `mid`, `vid`) USING BTREE',
        'DO 0'
    )
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'aiv_modal_use'
      AND INDEX_NAME = 'idx_preferred_type'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
