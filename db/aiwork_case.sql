CREATE TABLE IF NOT EXISTS `aiv_aiwork_case_category` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_type` VARCHAR(16) NOT NULL DEFAULT '' COMMENT '产品类型 image/audio/speech/video',
  `name` VARCHAR(30) NOT NULL DEFAULT '' COMMENT '分类名称',
  `sort` INT NOT NULL DEFAULT 0 COMMENT '排序，越大越靠前',
  `status` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0启用 1停用',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_case_category_name` (`product_type`, `name`),
  KEY `idx_aiwork_case_category_list` (`product_type`, `status`, `sort`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台案例分类';

CREATE TABLE IF NOT EXISTS `aiv_aiwork_case` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '案例分类ID',
  `product_type` VARCHAR(16) NOT NULL DEFAULT '' COMMENT '产品类型 image/audio/speech/video',
  `mode` VARCHAR(32) NOT NULL DEFAULT '' COMMENT '生成模式',
  `title` VARCHAR(100) NOT NULL DEFAULT '' COMMENT '案例标题',
  `description` VARCHAR(500) NOT NULL DEFAULT '' COMMENT '案例说明',
  `prompt` TEXT NULL COMMENT '案例提示词',
  `cover_path` VARCHAR(1000) NOT NULL DEFAULT '' COMMENT '封面存储路径',
  `cover_url` VARCHAR(1000) NOT NULL DEFAULT '' COMMENT '封面访问地址',
  `media_path` VARCHAR(1000) NOT NULL DEFAULT '' COMMENT '案例媒体存储路径',
  `media_url` VARCHAR(1000) NOT NULL DEFAULT '' COMMENT '案例媒体访问地址',
  `media_type` VARCHAR(16) NOT NULL DEFAULT '' COMMENT 'image/video/audio',
  `ratio` VARCHAR(16) NOT NULL DEFAULT '' COMMENT '展示比例',
  `spec` VARCHAR(100) NOT NULL DEFAULT '' COMMENT '媒体规格说明',
  `sort` INT NOT NULL DEFAULT 0 COMMENT '排序，越大越靠前',
  `status` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0启用 1停用',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_case_list` (`product_type`, `status`, `category_id`, `sort`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台产品案例';

CREATE TABLE IF NOT EXISTS `aiv_aiwork_case_favorite` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uniacid` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '应用ID',
  `adminid` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '管理员ID',
  `case_id` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '案例ID',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_case_favorite` (`uniacid`, `adminid`, `case_id`),
  KEY `idx_aiwork_case_favorite_admin` (`uniacid`, `adminid`, `case_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台案例收藏';
