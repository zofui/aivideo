-- 可重复执行：字段不存在时才新增
SET @ddl := (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE `aiv_aiwork_case`
         ADD COLUMN `mode` VARCHAR(32) NOT NULL DEFAULT '' COMMENT '生成模式' AFTER `product_type`",
        'DO 0'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'aiv_aiwork_case'
      AND COLUMN_NAME = 'mode'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
