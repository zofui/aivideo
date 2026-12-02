-- 可重复执行：字段不存在时才新增
SET @ddl := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `aiv_aiwork_chat`
         ADD COLUMN `batch_data` MEDIUMTEXT NULL COMMENT ''批量任务画布数据JSON'' AFTER `title`',
        'DO 0'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'aiv_aiwork_chat'
      AND COLUMN_NAME = 'batch_data'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
