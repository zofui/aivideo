CREATE TABLE IF NOT EXISTS `aiv_aiwork_canvas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uniacid` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '应用ID',
  `adminid` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '管理员ID',
  `workspace_id` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '工作空间ID',
  `name` VARCHAR(100) NOT NULL DEFAULT '' COMMENT '画布名称',
  `version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT '画布版本',
  `viewport_x` DOUBLE NOT NULL DEFAULT 0 COMMENT '画布水平位置',
  `viewport_y` DOUBLE NOT NULL DEFAULT 0 COMMENT '画布垂直位置',
  `zoom` DOUBLE NOT NULL DEFAULT 1 COMMENT '画布缩放比例',
  `screen_width` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '保存时屏幕宽度',
  `screen_height` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '保存时屏幕高度',
  `viewport_json` TEXT NULL COMMENT '画布视口JSON',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_canvas_latest` (`uniacid`,`adminid`,`workspace_id`,`updated_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI无限画布';

CREATE TABLE IF NOT EXISTS `aiv_aiwork_canvas_node` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `canvas_id` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '画布ID',
  `uniacid` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '应用ID',
  `adminid` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '管理员ID',
  `node_key` VARCHAR(128) NOT NULL DEFAULT '' COMMENT '前端节点唯一标识',
  `node_type` VARCHAR(32) NOT NULL DEFAULT '' COMMENT '节点类型',
  `title` VARCHAR(255) NOT NULL DEFAULT '' COMMENT '节点名称',
  `node_data` MEDIUMTEXT NOT NULL COMMENT '节点完整数据JSON',
  `position_x` DOUBLE NOT NULL DEFAULT 0 COMMENT '画布X坐标',
  `position_y` DOUBLE NOT NULL DEFAULT 0 COMMENT '画布Y坐标',
  `status` VARCHAR(16) NOT NULL DEFAULT 'idle' COMMENT '节点状态',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_canvas_node_key` (`canvas_id`,`node_key`),
  KEY `idx_aiwork_canvas_node_list` (`uniacid`,`adminid`,`canvas_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI无限画布节点';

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
