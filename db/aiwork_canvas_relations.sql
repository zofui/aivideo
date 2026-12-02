CREATE TABLE IF NOT EXISTS `aiv_aiwork_canvas_edge` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `canvas_id` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '画布ID',
  `uniacid` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '应用ID',
  `adminid` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '管理员ID',
  `edge_key` VARCHAR(160) NOT NULL DEFAULT '' COMMENT '前端连线标识',
  `node_id` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '当前节点ID',
  `parent_node_id` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '上级节点ID',
  `source_handle` VARCHAR(64) NOT NULL DEFAULT '' COMMENT '上级连接点',
  `target_handle` VARCHAR(64) NOT NULL DEFAULT '' COMMENT '当前节点连接点',
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '同级连线顺序',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_canvas_edge_relation` (`canvas_id`,`parent_node_id`,`node_id`),
  KEY `idx_aiwork_canvas_edge_node` (`canvas_id`,`node_id`),
  KEY `idx_aiwork_canvas_edge_parent` (`canvas_id`,`parent_node_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI无限画布节点上级关系';

