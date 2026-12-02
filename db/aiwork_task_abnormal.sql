-- 可重复执行：字段不存在时才新增
SET @ddl := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `aiv_aiwork_task`
         ADD COLUMN `is_abnormal` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''是否超时异常任务:0正常 1异常'' AFTER `finished_at`',
        'DO 0'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'aiv_aiwork_task'
      AND COLUMN_NAME = 'is_abnormal'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 可重复执行：索引不存在时才新增
SET @ddl := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `aiv_aiwork_task`
         ADD INDEX `idx_running_timeout` (`status`, `started_at`)',
        'DO 0'
    )
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'aiv_aiwork_task'
      AND INDEX_NAME = 'idx_running_timeout'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
