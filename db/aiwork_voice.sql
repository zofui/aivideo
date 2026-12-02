CREATE TABLE IF NOT EXISTS `aiv_aiwork_voice` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uniacid` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '应用ID',
  `adminid` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '管理员ID',
  `source_type` VARCHAR(16) NOT NULL DEFAULT 'user' COMMENT 'template站点模板 user用户上传',
  `category_id` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '音色分类ID',
  `gender` VARCHAR(16) NOT NULL DEFAULT '' COMMENT 'male男性 female女性',
  `age_group` VARCHAR(16) NOT NULL DEFAULT '' COMMENT 'child童音 teen少年 middle中年 elder老年',
  `name` VARCHAR(40) NOT NULL DEFAULT '' COMMENT '音色名称',
  `description` VARCHAR(255) NOT NULL DEFAULT '' COMMENT '音色描述',
  `source_speaker` VARCHAR(128) NOT NULL DEFAULT '' COMMENT '基础音色ID',
  `audio_path` VARCHAR(500) NOT NULL DEFAULT '' COMMENT '试听或录制音频路径',
  `audio_url` VARCHAR(1000) NOT NULL DEFAULT '' COMMENT '试听或录制音频地址',
  `sort` INT NOT NULL DEFAULT 0 COMMENT '排序',
  `status` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '0禁用 1正常',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_voice_name` (`uniacid`,`adminid`,`name`),
  KEY `idx_aiwork_voice_list` (`uniacid`,`adminid`,`status`,`id`),
  KEY `idx_aiwork_voice_source` (`source_type`,`status`,`sort`,`id`),
  KEY `idx_aiwork_voice_category` (`category_id`,`status`,`sort`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台音色模板与用户上传音色';

CREATE TABLE IF NOT EXISTS `aiv_aiwork_voice_favorite` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uniacid` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '应用ID',
  `adminid` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '管理员ID',
  `voice_id` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '音色ID',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_voice_favorite` (`uniacid`, `adminid`, `voice_id`),
  KEY `idx_aiwork_voice_favorite_admin` (`uniacid`, `adminid`, `voice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台音色收藏';

