/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET NAMES utf8 */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;



-- 导出  表 aiv1.aiv_admin 结构
CREATE TABLE IF NOT EXISTS `aiv_admin` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` tinyint NOT NULL DEFAULT '0',
  `joinip` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lastip` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remark` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `starttime` datetime DEFAULT NULL,
  `endtime` datetime DEFAULT NULL,
  `type` tinyint NOT NULL DEFAULT '0' COMMENT '5应用员工 10应用管理员 20代理 30站点管理员',
  `name` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tel` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT (now()),
  `updated_at` datetime DEFAULT (now()),
  `usetype` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0普通的 1站点管理界面',
  `adminid` int NOT NULL DEFAULT '0',
  `email` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `adminid` (`adminid`),
  KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='后端管理员表';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_admin_loginlog 结构
CREATE TABLE IF NOT EXISTS `aiv_admin_loginlog` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `adminid` int NOT NULL DEFAULT '0',
  `ip` varchar(16) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT '0',
  `username` varchar(32) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime DEFAULT (now()),
  PRIMARY KEY (`id`,`adminid`) USING BTREE,
  KEY `username` (`username`) USING BTREE,
  KEY `idx_list` (`username`,`ip`,`status`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='管理员登录记录'
/*!50100 PARTITION BY HASH (`adminid`)
PARTITIONS 20 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_asset 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_asset` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `taskid` bigint unsigned NOT NULL DEFAULT '0' COMMENT '任务ID',
  `path` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '对象存储路径',
  `url` varchar(1000) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '存储访问地址',
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '文件名称',
  `filekey` char(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '转存后的文件路径哈希',
  `storage` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '存储类型标识',
  `usetype` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0站点配置 1应用配置',
  `type` tinyint unsigned NOT NULL DEFAULT '3' COMMENT '0图片 1视频 2音频 3其他',
  `format` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '文件格式',
  `size` bigint unsigned NOT NULL DEFAULT '0' COMMENT '文件字节数',
  `resolution` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '媒体尺寸或分辨率',
  `source_url` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '转换前临时链接',
  `status` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '0禁用 1正常',
  `is_transferred` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '是否已转存云端:0否 1是 2异常',
  `sync_attempts` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '资源转存尝试次数',
  `sync_error` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '最近一次转存错误',
  `next_sync_at` datetime DEFAULT NULL COMMENT '下次允许转存时间',
  `synced_at` datetime DEFAULT NULL COMMENT '转存成功时间',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_asset_filekey` (`filekey`),
  KEY `idx_aiwork_asset_list` (`uniacid`,`type`,`status`,`id`),
  KEY `idx_aiwork_asset_task` (`uniacid`,`taskid`,`type`,`id`),
  KEY `idx_aiwork_asset_sync` (`is_transferred`,`next_sync_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台资源资产';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_asset_archive 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_asset_archive` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `adminid` int unsigned NOT NULL DEFAULT '0' COMMENT '发起管理员ID',
  `status` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued' COMMENT 'queued/processing/ready/failed/expired',
  `items_json` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '所选资产JSON',
  `total_count` smallint unsigned NOT NULL DEFAULT '0' COMMENT '资产总数',
  `success_count` smallint unsigned NOT NULL DEFAULT '0' COMMENT '成功数量',
  `failed_count` smallint unsigned NOT NULL DEFAULT '0' COMMENT '失败数量',
  `archive_path` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '归档对象路径',
  `storage` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '存储类型标识',
  `storage_uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '存储配置所属应用',
  `archive_size` bigint unsigned NOT NULL DEFAULT '0' COMMENT '归档文件字节数',
  `error` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '失败原因',
  `expires_at` datetime DEFAULT NULL COMMENT '下载链接过期时间',
  `finished_at` datetime DEFAULT NULL COMMENT '打包完成时间',
  `cleaned_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_archive_admin` (`uniacid`,`adminid`,`id`),
  KEY `idx_archive_expire` (`status`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI资产ZIP归档任务';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_canvas 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_canvas` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `adminid` int unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
  `workspace_id` int unsigned NOT NULL DEFAULT '0' COMMENT '工作空间ID',
  `chat_id` int unsigned NOT NULL DEFAULT '0' COMMENT '使用的对话id',
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '画布名称',
  `version` int unsigned NOT NULL DEFAULT '1' COMMENT '画布版本',
  `viewport_x` double NOT NULL DEFAULT '0' COMMENT '画布水平位置',
  `viewport_y` double NOT NULL DEFAULT '0' COMMENT '画布垂直位置',
  `zoom` double NOT NULL DEFAULT '1' COMMENT '画布缩放比例',
  `screen_width` int unsigned NOT NULL DEFAULT '0' COMMENT '保存时屏幕宽度',
  `screen_height` int unsigned NOT NULL DEFAULT '0' COMMENT '保存时屏幕高度',
  `viewport_json` text COLLATE utf8mb4_unicode_ci COMMENT '画布视口JSON',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_canvas_latest` (`uniacid`,`adminid`,`workspace_id`,`updated_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI无限画布';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_canvas_edge 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_canvas_edge` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `canvas_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '画布ID',
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `adminid` int unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
  `edge_key` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '前端连线标识',
  `node_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '当前节点ID',
  `parent_node_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '上级节点ID',
  `source_handle` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '上级连接点',
  `target_handle` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '当前节点连接点',
  `sort_order` int unsigned NOT NULL DEFAULT '0' COMMENT '同级连线顺序',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_canvas_edge_relation` (`canvas_id`,`parent_node_id`,`node_id`),
  KEY `idx_aiwork_canvas_edge_node` (`canvas_id`,`node_id`),
  KEY `idx_aiwork_canvas_edge_parent` (`canvas_id`,`parent_node_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI无限画布节点上级关系';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_canvas_node 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_canvas_node` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `canvas_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '画布ID',
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `adminid` int unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
  `node_key` varchar(128) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '前端节点唯一标识',
  `node_type` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '节点类型',
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '节点名称',
  `node_data` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '节点完整数据JSON',
  `position_x` double NOT NULL DEFAULT '0' COMMENT '画布X坐标',
  `position_y` double NOT NULL DEFAULT '0' COMMENT '画布Y坐标',
  `status` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'idle' COMMENT '节点状态',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_canvas_node_key` (`canvas_id`,`node_key`),
  KEY `idx_aiwork_canvas_node_list` (`uniacid`,`adminid`,`canvas_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI无限画布节点';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_case 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_case` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `category_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '案例分类ID',
  `product_type` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '产品类型 image/audio/speech/video',
  `mode` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '生成模式',
  `title` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '案例标题',
  `description` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '案例说明',
  `prompt` text COLLATE utf8mb4_unicode_ci COMMENT '案例提示词',
  `cover_path` varchar(1000) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '封面存储路径',
  `cover_url` varchar(1000) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '封面访问地址',
  `media_path` varchar(1000) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '案例媒体存储路径',
  `media_url` varchar(1000) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '案例媒体访问地址',
  `media_type` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'image/video/audio',
  `asset` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `ratio` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '展示比例',
  `spec` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '媒体规格说明',
  `sort` int NOT NULL DEFAULT '0' COMMENT '排序，越大越靠前',
  `status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0启用 1停用',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_case_list` (`product_type`,`status`,`category_id`,`sort`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台产品案例';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_case_category 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_case_category` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_type` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '产品类型 image/audio/speech/video',
  `name` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '分类名称',
  `sort` int NOT NULL DEFAULT '0' COMMENT '排序，越大越靠前',
  `status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0启用 1停用',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_case_category_list` (`product_type`,`status`,`sort`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台案例分类';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_case_favorite 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_case_favorite` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `adminid` int unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
  `case_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '案例ID',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_case_favorite` (`uniacid`,`adminid`,`case_id`),
  KEY `idx_aiwork_case_favorite_admin` (`uniacid`,`adminid`,`case_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台案例收藏';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_chat 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_chat` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `adminid` int unsigned NOT NULL DEFAULT '0' COMMENT '创建管理员ID',
  `workspace_id` int unsigned NOT NULL DEFAULT '0' COMMENT '工作空间ID',
  `product_type` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `title` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '会话标题',
  `batch_data` mediumtext COLLATE utf8mb4_unicode_ci COMMENT '批量任务画布数据JSON',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_chat_list` (`uniacid`,`workspace_id`,`updated_at`,`product_type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台对话会话';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_chat_result 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_chat_result` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `taskid` bigint unsigned NOT NULL DEFAULT '0' COMMENT '任务ID',
  `chatid` int unsigned NOT NULL DEFAULT '0' COMMENT '对话ID',
  `content` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '回答正文',
  `reasoning_content` mediumtext COLLATE utf8mb4_unicode_ci COMMENT '推理内容',
  `finish_reason` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '结束原因',
  `usage_json` mediumtext COLLATE utf8mb4_unicode_ci COMMENT 'Token用量JSON',
  `result_json` mediumtext COLLATE utf8mb4_unicode_ci COMMENT '供应商完整响应JSON',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_chat_result_task` (`taskid`),
  KEY `idx_aiwork_chat_result_chat` (`uniacid`,`chatid`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台对话结果';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_image_style 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_image_style` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `category_id` int unsigned NOT NULL,
  `code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `prompt` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `image_path` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `image_url` varchar(1000) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `sort` int NOT NULL DEFAULT '0',
  `status` tinyint NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_image_style_code` (`code`),
  KEY `idx_aiwork_image_style_category` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_image_style_category 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_image_style_category` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort` int NOT NULL DEFAULT '0',
  `status` tinyint NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `parent_id` int unsigned NOT NULL DEFAULT '0' COMMENT '父级ID，0表示顶级分类',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_image_style_category_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_preference 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_preference` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `adminid` int unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
  `product_type` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '最近使用的产品类型',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_preference_admin` (`uniacid`,`adminid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台管理员偏好';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_project 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_project` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `schema_version` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '参数契约版本',
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `adminid` int unsigned NOT NULL DEFAULT '0' COMMENT '创建管理员ID',
  `workspace_id` int unsigned NOT NULL DEFAULT '0' COMMENT '保存的工作空间ID',
  `chat_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '项目固定对话ID',
  `project_mode` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'video' COMMENT '项目目的script/image/video',
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '项目组名称',
  `brief` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '项目简报JSON',
  `output_spec` text COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '固定输出参数JSON',
  `run_policy` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '运行策略JSON',
  `approval_config` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '审批配置JSON',
  `generation_models` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '对话图片视频模型JSON',
  `status` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft' COMMENT '项目状态',
  `progress` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '进度百分比',
  `next_role_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '下一条定向回复角色ID',
  `final_review_done` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '项目经理终审是否已进入',
  `current_role_sort` smallint unsigned NOT NULL DEFAULT '0' COMMENT '已调度到的角色排序',
  `requirements_ready` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '项目经理是否已完成资料收集',
  `dynamic_scheduling` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '是否启用动态排班',
  `event_seq` bigint unsigned NOT NULL DEFAULT '0' COMMENT '项目事件序号',
  `total_tokens` bigint unsigned NOT NULL DEFAULT '0' COMMENT '累计Token',
  `spent_yuan` decimal(12,4) NOT NULL DEFAULT '0.0000' COMMENT '累计费用元',
  `error` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '最近错误',
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_project_list` (`uniacid`,`workspace_id`,`id`),
  KEY `idx_aiwork_project_status` (`uniacid`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI项目组';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_project_agent 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_project_agent` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `project_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '项目ID',
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `role_key` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '角色唯一标识',
  `role_type` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'custom' COMMENT '角色类型',
  `name` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '角色名称',
  `modal_id` int unsigned NOT NULL DEFAULT '0' COMMENT '对话模型ID',
  `version_id` int unsigned NOT NULL DEFAULT '0' COMMENT '模型版本ID',
  `sort` smallint unsigned NOT NULL DEFAULT '10' COMMENT '调度顺序',
  `status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0启用 1停用',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_project_agent_role` (`project_id`,`role_key`),
  KEY `idx_aiwork_project_agent_sort` (`project_id`,`status`,`sort`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI项目组角色快照';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_project_agent_log 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_project_agent_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `project_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '项目ID',
  `event_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '项目事件ID',
  `agent_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '项目角色ID',
  `role_key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '角色标识',
  `role_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '角色名称',
  `modal_id` int unsigned NOT NULL DEFAULT '0' COMMENT '模型ID',
  `version_id` int unsigned NOT NULL DEFAULT '0' COMMENT '模型版本ID',
  `provider` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '接口提供方',
  `model` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '上游模型标识',
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'running' COMMENT 'running/success/failed',
  `content` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '模型文本结果',
  `prompt_tokens` int unsigned NOT NULL DEFAULT '0' COMMENT '输入Token',
  `completion_tokens` int unsigned NOT NULL DEFAULT '0' COMMENT '输出Token',
  `total_tokens` int unsigned NOT NULL DEFAULT '0' COMMENT '总Token',
  `estimated_yuan` decimal(12,6) NOT NULL DEFAULT '0.000000' COMMENT '预估消费金额',
  `deduct_status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '扣减标记:0无需 1待扣减 2扣减中 3已扣减 4扣减失败',
  `consume_money` decimal(12,6) NOT NULL DEFAULT '0.000000' COMMENT '实际扣除余额',
  `consume_jifen` decimal(12,6) NOT NULL DEFAULT '0.000000' COMMENT '实际扣除积分',
  `duration_ms` int unsigned NOT NULL DEFAULT '0' COMMENT '请求耗时毫秒',
  `error` varchar(2000) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '失败信息',
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_agent_log_project` (`uniacid`,`project_id`,`id`),
  KEY `idx_agent_log_event` (`event_id`,`id`),
  KEY `idx_agent_log_status` (`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI项目组角色模型调用日志';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_project_artifact 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_project_artifact` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `project_id` bigint unsigned NOT NULL DEFAULT '0',
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `agent_id` bigint unsigned NOT NULL DEFAULT '0',
  `role_key` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `artifact_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `version` smallint unsigned NOT NULL DEFAULT '1',
  `title` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `format` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'markdown',
  `content_md` mediumtext COLLATE utf8mb4_unicode_ci,
  `content_json` mediumtext COLLATE utf8mb4_unicode_ci,
  `asset_ids` mediumtext COLLATE utf8mb4_unicode_ci,
  `source_event_id` bigint unsigned NOT NULL DEFAULT '0',
  `dispatch_task_id` bigint unsigned NOT NULL DEFAULT '0',
  `parent_artifact_id` bigint unsigned NOT NULL DEFAULT '0',
  `status` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_project_artifact_version` (`project_id`,`artifact_type`,`version`),
  KEY `idx_aiwork_project_artifact_latest` (`uniacid`,`project_id`,`artifact_type`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI项目组产物版本';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_project_dispatch_request 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_project_dispatch_request` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `project_id` bigint unsigned NOT NULL DEFAULT '0',
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `source_event_id` bigint unsigned NOT NULL DEFAULT '0',
  `dispatcher_agent_id` bigint unsigned NOT NULL DEFAULT '0',
  `intent` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `summary` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued',
  `event_id` bigint unsigned NOT NULL DEFAULT '0',
  `plan_json` mediumtext COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_dispatch_request_project` (`uniacid`,`project_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI项目组调度请求';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_project_dispatch_task 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_project_dispatch_task` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `project_id` bigint unsigned NOT NULL DEFAULT '0',
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `dispatch_request_id` bigint unsigned NOT NULL DEFAULT '0',
  `agent_id` bigint unsigned NOT NULL DEFAULT '0',
  `event_id` bigint unsigned NOT NULL DEFAULT '0',
  `role_key` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `objective` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `depends_on` text COLLATE utf8mb4_unicode_ci,
  `sort` smallint unsigned NOT NULL DEFAULT '0',
  `status` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued',
  `task_mode` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'plan' COMMENT 'plan/execute',
  `task_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'media.*.generate',
  `source_artifact_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '执行参数来源产物',
  `source_item_index` smallint unsigned NOT NULL DEFAULT '0' COMMENT '执行计划条目索引',
  `product_index` smallint unsigned NOT NULL DEFAULT '0' COMMENT '同一条目拆分后的产品索引',
  `requires_paid_generation` tinyint unsigned NOT NULL DEFAULT '0',
  `estimated_yuan` decimal(12,4) NOT NULL DEFAULT '0.0000',
  `aiwork_task_id` bigint unsigned NOT NULL DEFAULT '0',
  `result_artifact_id` bigint unsigned NOT NULL DEFAULT '0',
  `error` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_dispatch_task_project` (`uniacid`,`project_id`,`status`,`sort`,`id`),
  KEY `idx_aiwork_dispatch_task_aiwork` (`aiwork_task_id`,`status`),
  KEY `idx_aiwork_dispatch_execution` (`source_artifact_id`,`source_item_index`,`product_index`,`task_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI项目组调度任务';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_project_event 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_project_event` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `project_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '项目ID',
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `seq` bigint unsigned NOT NULL DEFAULT '0' COMMENT '项目内事件序号',
  `kind` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'agent_task' COMMENT '事件类型',
  `role_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '执行角色ID',
  `role_key` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '角色标识快照',
  `role_name` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '角色名称快照',
  `role_avatar` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '角色头像快照',
  `role_color` char(7) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '#8db7ff' COMMENT '角色颜色快照',
  `title` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '任务标题',
  `content` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '任务内容',
  `status` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued' COMMENT '任务状态',
  `payload` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '扩展数据JSON',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_project_event_seq` (`project_id`,`seq`),
  KEY `idx_aiwork_project_event_list` (`uniacid`,`project_id`,`id`),
  KEY `idx_aiwork_project_event_role` (`project_id`,`role_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI项目组画布事件';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_project_generation_approval 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_project_generation_approval` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `project_id` bigint unsigned NOT NULL DEFAULT '0',
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `dispatch_request_id` bigint unsigned NOT NULL DEFAULT '0',
  `items_json` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `estimated_yuan` decimal(12,4) NOT NULL DEFAULT '0.0000',
  `status` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `adminid` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `decided_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_generation_approval_project` (`uniacid`,`project_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI项目组付费生成确认';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_project_quality_state 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_project_quality_state` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `project_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '项目ID',
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `creative_type` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '当前创意类型',
  `revision_count` smallint unsigned NOT NULL DEFAULT '0' COMMENT '当前创意类型已修订次数',
  `pending_recheck` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '待复审创意类型',
  `best_score` smallint unsigned NOT NULL DEFAULT '0' COMMENT '最高分质检结果',
  `best_artifact_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '最高分策划产物ID',
  `best_artifact_version` int unsigned NOT NULL DEFAULT '0' COMMENT '最高分策划产物版本',
  `best_qa_event_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '最高分质检事件ID',
  `recovery_artifact_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '资料回收对应的质检报告产物ID',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aiwork_project_quality_project` (`project_id`),
  KEY `idx_aiwork_project_quality_uniacid` (`uniacid`,`project_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI项目组质检运行状态';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_task 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_task` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `adminid` int unsigned NOT NULL DEFAULT '0' COMMENT '发起管理员ID',
  `chatid` int unsigned NOT NULL DEFAULT '0' COMMENT '对话ID，非对话任务为0',
  `workspace_id` int unsigned NOT NULL DEFAULT '0' COMMENT '工作空间ID',
  `canvas_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '画布ID',
  `canvas_node_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '画布节点ID',
  `project_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT 'AI项目组ID',
  `project_dispatch_task_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT 'AI项目组调度任务ID',
  `modal_id` int unsigned NOT NULL DEFAULT '0' COMMENT '模型ID',
  `version_id` int unsigned NOT NULL DEFAULT '0' COMMENT '模型版本ID',
  `product_id` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '产品类型',
  `mode` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '生成模式',
  `params` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '任务参数JSON',
  `status` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued' COMMENT 'queued/running/done/failed',
  `progress` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '进度百分比',
  `deduct_status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '扣减标记:0无需 1待扣减 2扣减中 3已扣减 4扣减失败',
  `consume_money` decimal(12,6) NOT NULL DEFAULT '0.000000' COMMENT '实际扣除余额',
  `consume_jifen` decimal(12,6) NOT NULL DEFAULT '0.000000' COMMENT '实际扣除积分',
  `images_out` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '输出图片数量',
  `images_in` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '输入图片数量',
  `token_in` int unsigned NOT NULL DEFAULT '0' COMMENT '输入token数量',
  `token_out` int unsigned NOT NULL DEFAULT '0' COMMENT '输出token数量',
  `provider_task_id` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '供应商任务ID',
  `poll_attempts` smallint unsigned NOT NULL DEFAULT '0' COMMENT '供应商任务轮询次数',
  `result` mediumtext COLLATE utf8mb4_unicode_ci COMMENT '供应商完整响应JSON',
  `error` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '失败原因',
  `started_at` datetime DEFAULT NULL COMMENT '开始执行时间',
  `finished_at` datetime DEFAULT NULL COMMENT '执行结束时间',
  `is_abnormal` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '是否超时异常任务:0正常 1异常',
  `unset` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '是否在回收站:0正常 1已删除',
  `next_poll_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_chat_list` (`uniacid`,`chatid`,`id`,`product_id`),
  KEY `idx_video_poll` (`product_id`,`status`,`next_poll_at`),
  KEY `idx_running_timeout` (`status`,`started_at`),
  KEY `idx_aiwork_task_canvas_node` (`uniacid`,`canvas_id`,`canvas_node_id`,`id`),
  KEY `idx_aiwork_task_project` (`uniacid`,`project_id`,`id`),
  KEY `idx_aiwork_task_project_dispatch` (`project_dispatch_task_id`,`id`),
  KEY `idx_aiwork_task_recycle` (`uniacid`,`unset`,`updated_at`,`id`),
  KEY `idx_app_list` (`uniacid`,`workspace_id`,`id`,`product_id`,`deduct_status`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台生成任务';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_voice 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_voice` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `adminid` int unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
  `source_type` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'user' COMMENT 'template站点模板 user用户上传',
  `category_id` int unsigned NOT NULL DEFAULT '0' COMMENT '音色分类ID',
  `gender` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'male男性 female女性',
  `age_group` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'child童音 teen少年 middle中年 elder老年',
  `name` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '音色名称',
  `description` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '音色描述',
  `source_speaker` varchar(128) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '基础音色ID',
  `audio_path` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '试听或录制音频路径',
  `audio_url` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '试听或录制音频地址',
  `sort` int NOT NULL DEFAULT '0' COMMENT '排序',
  `status` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '0禁用 1正常',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_voice_list` (`uniacid`,`adminid`,`status`,`id`),
  KEY `idx_aiwork_voice_source` (`source_type`,`status`,`sort`,`id`),
  KEY `idx_aiwork_voice_category` (`category_id`,`status`,`sort`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台音色模板与用户上传音色';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_voice_category 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_voice_category` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '分类名称',
  `description` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '分类描述',
  `sort` int NOT NULL DEFAULT '0' COMMENT '排序',
  `status` tinyint unsigned NOT NULL DEFAULT '1' COMMENT '0禁用 1正常',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_voice_category_list` (`status`,`sort`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台音色分类';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_aiwork_voice_favorite 结构
CREATE TABLE IF NOT EXISTS `aiv_aiwork_voice_favorite` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `adminid` int unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
  `voice_id` bigint unsigned NOT NULL DEFAULT '0' COMMENT '音色ID',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aiwork_voice_favorite_admin` (`uniacid`,`adminid`,`voice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI工作台音色收藏';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_apps 结构
CREATE TABLE IF NOT EXISTS `aiv_apps` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0正常 1下架',
  `money` decimal(16,6) NOT NULL DEFAULT '0.000000',
  `jifen` decimal(16,6) NOT NULL DEFAULT '0.000000',
  `endtime` int unsigned NOT NULL DEFAULT '0',
  `headimg` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `remark` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `tel` varchar(15) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `unset` tinyint(1) NOT NULL DEFAULT '0',
  `adminid` int NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `created_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`),
  KEY `status` (`status`),
  KEY `adminid` (`adminid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_apps_account 结构
CREATE TABLE IF NOT EXISTS `aiv_apps_account` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `adminid` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `isact` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `idx_list` (`uniacid`,`adminid`,`isact`) USING BTREE,
  KEY `uniacid` (`uniacid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_apps_addlog 结构
CREATE TABLE IF NOT EXISTS `aiv_apps_addlog` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `adminid` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `adminid` (`adminid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='管理员添加应用的记录';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_apps_apps_addlog 结构
CREATE TABLE IF NOT EXISTS `aiv_apps_apps_addlog` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` bigint unsigned NOT NULL DEFAULT '0',
  `adminid` bigint unsigned NOT NULL DEFAULT '0',
  `content` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_apps_module 结构
CREATE TABLE IF NOT EXISTS `aiv_apps_module` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` bigint unsigned NOT NULL DEFAULT '0',
  `module` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `endtime` int unsigned NOT NULL DEFAULT '0',
  `isdefault` tinyint unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_apps_module` (`uniacid`,`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_apps_plugin 结构
CREATE TABLE IF NOT EXISTS `aiv_apps_plugin` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `plugin` varchar(32) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `ismenu` tinyint unsigned NOT NULL DEFAULT '0',
  `status` tinyint unsigned NOT NULL DEFAULT '0',
  `endtime` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`),
  KEY `uniacid` (`uniacid`),
  KEY `module` (`plugin`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_file 结构
CREATE TABLE IF NOT EXISTS `aiv_file` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `path` varchar(220) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `name` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `type` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0图片 1视频 2音频',
  `sortid` int unsigned NOT NULL DEFAULT '0',
  `filekey` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `adminid` bigint NOT NULL DEFAULT '0' COMMENT '用户id或管理员id',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `ufrom` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0管理员 1前端用户',
  `size` int NOT NULL DEFAULT '0',
  `usetype` tinyint NOT NULL DEFAULT '0' COMMENT '0使用平台的 1应用自己的',
  `apsort` varchar(16) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL COMMENT '前端上传的分类',
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`),
  KEY `sortid` (`sortid`),
  KEY `filekey` (`filekey`),
  KEY `adminid` (`adminid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`sortid`,`adminid`,`type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_filesize 结构
CREATE TABLE IF NOT EXISTS `aiv_filesize` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `appsize` int unsigned NOT NULL DEFAULT '0',
  `sitesize` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_filesort 结构
CREATE TABLE IF NOT EXISTS `aiv_filesort` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `number` int unsigned NOT NULL DEFAULT '0',
  `name` varchar(32) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `pid` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`),
  KEY `pid` (`pid`),
  KEY `idx_list` (`uniacid`,`pid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_invoiceinfo 结构
CREATE TABLE IF NOT EXISTS `aiv_invoiceinfo` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `adminid` int unsigned NOT NULL DEFAULT '0',
  `uid` bigint unsigned NOT NULL DEFAULT (0),
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tel` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `no` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wx` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bankname` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bankno` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `adminid` (`adminid`) USING BTREE,
  KEY `uid` (`uid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`uid`,`adminid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户和管理员使用的发票模板'
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 20 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_jifen_log 结构
CREATE TABLE IF NOT EXISTS `aiv_jifen_log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `type` tinyint unsigned NOT NULL DEFAULT '0',
  `fee` decimal(16,5) NOT NULL DEFAULT '0.00000',
  `orderid` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tarid` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lastfee` decimal(17,5) DEFAULT '0.00000',
  `mark` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_message_admin 结构
CREATE TABLE IF NOT EXISTS `aiv_message_admin` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `type` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `title` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `path` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `isread` tinyint NOT NULL DEFAULT '0' COMMENT '0未读 1已读',
  `content` varchar(240) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`),
  KEY `idx_list` (`uniacid`,`type`,`isread`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_message_app 结构
CREATE TABLE IF NOT EXISTS `aiv_message_app` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `uid` bigint NOT NULL DEFAULT (0),
  `title` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `path` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `isread` tinyint NOT NULL DEFAULT '0' COMMENT '0未读 1已读',
  `content` varchar(240) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`uid`,`isread`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_message_log 结构
CREATE TABLE IF NOT EXISTS `aiv_message_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `uid` int NOT NULL DEFAULT '0' COMMENT '用户id',
  `username` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0' COMMENT '后台登录账户',
  `ip` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `content` varchar(220) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` tinyint NOT NULL DEFAULT '0' COMMENT '1短信 2邮件',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_list` (`uniacid`,`uid`,`username`,`type`,`created_at`,`ip`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_modal 结构
CREATE TABLE IF NOT EXISTS `aiv_modal` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0' COMMENT '0为平台添加，大于0为应用添加',
  `code` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '模型标识，前端/接口引用用',
  `name` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '模型名称，如 Kling 1.5 HD',
  `subtitle` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '副标题/厂商，如 快手可灵大模型 (Kwai KOLors Foundation)',
  `api` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `desc` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '模型介绍',
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '0启用 1停用',
  `apitype` tinyint NOT NULL DEFAULT '0' COMMENT 'api类型',
  `acctype` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal' COMMENT '接口类型：normal普通接口 plan接口',
  `type` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0' COMMENT '模型的类型video视频，image图片，chat对话',
  `sort` int NOT NULL DEFAULT '0' COMMENT '排序，数字越大越靠前',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `code` (`code`),
  KEY `idx_list` (`uniacid`,`status`,`sort`,`type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI模型';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_modal_api_key 结构
CREATE TABLE IF NOT EXISTS `aiv_modal_api_key` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID，0为平台',
  `mid` int unsigned NOT NULL DEFAULT '0' COMMENT '模型ID',
  `apikey` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'API Key',
  `sort` int unsigned NOT NULL DEFAULT '0' COMMENT '轮询顺序',
  `status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0启用 1禁用，禁用后不参与调用',
  `disabled_at` datetime DEFAULT NULL COMMENT '禁用开始时间',
  `refresh_at` datetime DEFAULT NULL COMMENT '自动恢复时间',
  `last_used_at` datetime DEFAULT NULL COMMENT '最近使用时间',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_modal_status_sort` (`uniacid`,`mid`,`status`,`sort`,`id`),
  KEY `uk_modal_apikey` (`uniacid`,`mid`,`apikey`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI模型API Key';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_modal_price 结构
CREATE TABLE IF NOT EXISTS `aiv_modal_price` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `mid` int NOT NULL DEFAULT '0',
  `vid` int NOT NULL DEFAULT '0',
  `ruleid` varchar(42) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0',
  `price` decimal(11,4) NOT NULL DEFAULT (0),
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`mid`,`ruleid`,`vid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='模型价格';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_modal_use 结构
CREATE TABLE IF NOT EXISTS `aiv_modal_use` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `mid` int NOT NULL DEFAULT '0',
  `vid` int NOT NULL DEFAULT '0' COMMENT '首选版本ID',
  `product_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '产品类型',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`mid`) USING BTREE,
  KEY `idx_preferred_type` (`uniacid`,`product_type`,`mid`,`vid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='首选模型';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_modal_version 结构
CREATE TABLE IF NOT EXISTS `aiv_modal_version` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0' COMMENT '与所属模型一致',
  `mid` int NOT NULL DEFAULT '0' COMMENT '所属模型ID',
  `name` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '版本号，如 1.5.8',
  `modalid` varchar(42) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '模型id',
  `pricetype` tinyint NOT NULL DEFAULT (0) COMMENT '价格类型0按token 1按秒',
  `channel` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '调用通道，如 极速推理通道',
  `successrate` decimal(5,2) NOT NULL DEFAULT '0.00' COMMENT '成功率，如 99.80',
  `iscurrent` tinyint NOT NULL DEFAULT '0' COMMENT '1为首选版本',
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '0稳定版 1测试版 2已弃用',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `mid` (`mid`),
  KEY `idx_list` (`uniacid`,`mid`,`iscurrent`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI模型版本';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_module 结构
CREATE TABLE IF NOT EXISTS `aiv_module` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `desc` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `thumb` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `qrcode` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `tag` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `features` text COLLATE utf8mb4_unicode_ci,
  `status` tinyint unsigned NOT NULL DEFAULT '0',
  `useday` int unsigned NOT NULL DEFAULT '0',
  `ishide` tinyint unsigned NOT NULL DEFAULT '0',
  `price` decimal(12,4) NOT NULL DEFAULT '0.0000',
  `nextprice` decimal(12,4) NOT NULL DEFAULT '0.0000',
  `unit` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `number` int unsigned NOT NULL DEFAULT '0',
  `istop` tinyint unsigned NOT NULL DEFAULT '0',
  `oldprice` decimal(12,4) NOT NULL DEFAULT '0.0000',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_module_key` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_money_log 结构
CREATE TABLE IF NOT EXISTS `aiv_money_log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `type` tinyint unsigned NOT NULL DEFAULT '0',
  `fee` decimal(16,6) NOT NULL DEFAULT '0.000000',
  `orderid` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tarid` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lastfee` decimal(17,6) DEFAULT '0.000000',
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `mark` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_mp_adlog 结构
CREATE TABLE IF NOT EXISTS `aiv_mp_adlog` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `uid` bigint unsigned NOT NULL DEFAULT (0),
  `type` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `adid` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `idx_list` (`uid`,`uniacid`,`type`,`created_at`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_mp_app 结构
CREATE TABLE IF NOT EXISTS `aiv_mp_app` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `appid` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `headimg` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `refreshtoken` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '0未授权 1已授权',
  `qrcode` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` tinyint DEFAULT '0' COMMENT '1公众号 2小程序 5视频号',
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `appid` (`appid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`status`,`type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_mp_autosubmit 结构
CREATE TABLE IF NOT EXISTS `aiv_mp_autosubmit` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `tips` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sortid` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '0代码检测中 1已通过检测 2未通过 3已取消',
  `type` tinyint NOT NULL DEFAULT '0' COMMENT '2微信小程序 8支付宝小程序',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_list` (`uniacid`,`status`,`type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_mp_commit 结构
CREATE TABLE IF NOT EXISTS `aiv_mp_commit` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `appid` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `version` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `desc` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `subtime` datetime NOT NULL DEFAULT (now()),
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '0代码检测中 1已通过检测 2未通过 3已取消',
  `type` tinyint NOT NULL DEFAULT '0' COMMENT '2微信小程序 8支付宝小程序',
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `appid` (`appid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`status`,`type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_mp_message_log 结构
CREATE TABLE IF NOT EXISTS `aiv_mp_message_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `uid` int NOT NULL DEFAULT '0' COMMENT '用户id',
  `shopid` int NOT NULL DEFAULT '0' COMMENT '店铺id',
  `ip` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `content` varchar(220) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` tinyint NOT NULL DEFAULT '0' COMMENT '1短信 2邮件',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_list` (`uniacid`,`uid`,`shopid`,`type`,`created_at`,`ip`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_mp_set 结构
CREATE TABLE IF NOT EXISTS `aiv_mp_set` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `appid` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `params` varchar(2000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '0未设置 1待审核 2未通过 3已设置',
  `keyname` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `appid` (`appid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`status`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_mp_temp 结构
CREATE TABLE IF NOT EXISTS `aiv_mp_temp` (
  `id` int NOT NULL AUTO_INCREMENT,
  `version` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `desc` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tempid` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `createtime` datetime NOT NULL DEFAULT (now()),
  `sortid` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '0正常 1下架',
  `type` tinyint NOT NULL DEFAULT '0' COMMENT '2微信小程序 8支付宝小程序',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`) USING BTREE,
  KEY `type` (`type`) USING BTREE,
  KEY `sortid` (`sortid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_notice 结构
CREATE TABLE IF NOT EXISTS `aiv_notice` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `code` varchar(14) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '用来打开通知的',
  `title` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `path` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint DEFAULT '0',
  `istop` tinyint NOT NULL DEFAULT '0',
  `istip` tinyint NOT NULL DEFAULT '0',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `code` (`code`),
  KEY `idx_list` (`uniacid`,`status`,`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='uniacid0就是站点发给应用的，大于0是应用发布给店铺和用户的';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_notice_readlog 结构
CREATE TABLE IF NOT EXISTS `aiv_notice_readlog` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `nid` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`nid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='通知读取记录';

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_operationlog 结构
CREATE TABLE IF NOT EXISTS `aiv_operationlog` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `adminid` int NOT NULL DEFAULT '0',
  `name` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `path` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tips` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`),
  KEY `adminid` (`adminid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_order 结构
CREATE TABLE IF NOT EXISTS `aiv_order` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `fee` decimal(10,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '订单金额',
  `orderid` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '订单的编号',
  `status` tinyint unsigned NOT NULL DEFAULT '0',
  `unset` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0正常 1已删除',
  `type` tinyint unsigned NOT NULL DEFAULT '0',
  `title` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '标题',
  `name` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '姓名',
  `tel` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '电话',
  `paytype` tinyint unsigned NOT NULL DEFAULT '0',
  `tradeno` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '第三方支付的订单编号',
  `params` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '支付的参数',
  `platform` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '客户端',
  `isback` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0无售后 1售后中',
  `apitype` tinyint unsigned NOT NULL DEFAULT '0',
  `issever` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '是否服务商支付',
  `mchid` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '支付的商户号',
  `ucarddis` decimal(11,2) unsigned DEFAULT '0.00' COMMENT '会员优惠金额',
  `carddis` decimal(11,2) unsigned DEFAULT '0.00' COMMENT '优惠券优惠',
  `expressfee` decimal(11,2) unsigned DEFAULT '0.00' COMMENT '配送费',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`),
  KEY `orderid` (`orderid`),
  KEY `idx_list` (`uniacid`,`type`,`unset`,`status`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_order_after 结构
CREATE TABLE IF NOT EXISTS `aiv_order_after` (
  `id` int unsigned NOT NULL AUTO_INCREMENT COMMENT '主键',
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '多应用标识',
  `afterid` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `oid` bigint unsigned NOT NULL DEFAULT (0) COMMENT '订单ID',
  `status` tinyint unsigned DEFAULT '0' COMMENT '0待商家处理 5已同意待退货 7已提交快递 10已售后完成 15已关闭售后',
  `type` tinyint unsigned DEFAULT '0' COMMENT '1退货退款 2仅退款',
  `expressname` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expressno` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `params` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `closetime` datetime DEFAULT NULL COMMENT '关闭时间',
  `successtime` datetime DEFAULT NULL COMMENT '成功时间',
  `autofail` datetime DEFAULT NULL COMMENT '同意后自动失败时间',
  `autosuccess` datetime DEFAULT NULL COMMENT '退货后自动成功时间',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `afterid` (`afterid`),
  KEY `idx_list` (`uniacid`,`afterid`,`oid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='订单售后信息'
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 20 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_order_invoice 结构
CREATE TABLE IF NOT EXISTS `aiv_order_invoice` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `shopid` int unsigned NOT NULL DEFAULT '0',
  `oid` bigint unsigned NOT NULL DEFAULT (0),
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `no` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `url` varchar(240) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tel` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wx` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bankname` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bankno` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '0待开票 1已开票 2已失败',
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`status`,`shopid`,`oid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 20 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_order_log 结构
CREATE TABLE IF NOT EXISTS `aiv_order_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `oid` bigint NOT NULL DEFAULT (0),
  `msg` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`oid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_order_quetime 结构
CREATE TABLE IF NOT EXISTS `aiv_order_quetime` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `oid` bigint unsigned NOT NULL DEFAULT (0) COMMENT '订单id',
  `needcancel` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '1需要取消 2不需要 3已取消',
  `needcom` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '1需要完成 2不需要 3已完成',
  `needtake` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '1需要收货 2不需要 3已收货',
  `taketime` datetime DEFAULT (now()),
  `canceltime` datetime DEFAULT (now()),
  `comtime` datetime DEFAULT (now()),
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `idx_cancel` (`uniacid`,`needcancel`,`canceltime`),
  KEY `idx_take` (`uniacid`,`needtake`,`taketime`),
  KEY `idx_com` (`uniacid`,`needcom`,`comtime`),
  KEY `oid` (`oid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_order_refundlog 结构
CREATE TABLE IF NOT EXISTS `aiv_order_refundlog` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `oid` bigint NOT NULL DEFAULT (0),
  `refundid` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fee` decimal(10,2) DEFAULT '0.00',
  `status` tinyint DEFAULT '0' COMMENT '0失败 1成功 2处理中',
  `reason` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `created_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `refundid` (`refundid`) USING BTREE,
  KEY `oid` (`oid`) USING BTREE,
  KEY `idx_list` (`uniacid`,`refundid`,`status`,`oid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 20 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_paycert 结构
CREATE TABLE IF NOT EXISTS `aiv_paycert` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `serial` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `public` varchar(2400) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `privary` varchar(2400) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'wxbasic普通微信支付  wxsever站点的服务商  wxseverd小程序的服务商',
  `aeskey` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `created_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`) USING BTREE,
  KEY `uniacid` (`uniacid`) USING BTREE,
  KEY `serial` (`serial`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_plugin 结构
CREATE TABLE IF NOT EXISTS `aiv_plugin` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `key` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `desc` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `price` decimal(10,2) NOT NULL DEFAULT '0.00',
  `useday` int NOT NULL DEFAULT '0',
  `path` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `thumb` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `detail` varchar(2000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `images` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0正常 1下架',
  `ishide` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0不隐藏 1隐藏',
  `isauth` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0免费使用 1需要授权购买使用',
  `adminid` int DEFAULT '0',
  `number` int DEFAULT '0',
  `commonauth` tinyint unsigned DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `key` (`key`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_runlog 结构
CREATE TABLE IF NOT EXISTS `aiv_runlog` (
  `id` int NOT NULL AUTO_INCREMENT,
  `uniacid` int NOT NULL DEFAULT '0',
  `type` tinyint NOT NULL DEFAULT '0' COMMENT '1异步日志 2任务日志 3支付日志',
  `msg` varchar(240) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `name` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `appid` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`),
  KEY `idx_list` (`uniacid`,`type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_settings 结构
CREATE TABLE IF NOT EXISTS `aiv_settings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `params` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  PRIMARY KEY (`id`),
  KEY `uniacid` (`uniacid`),
  KEY `idx_list` (`uniacid`,`type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_user 结构
CREATE TABLE IF NOT EXISTS `aiv_user` (
  `id` bigint unsigned NOT NULL DEFAULT (0),
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `nickname` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `headimg` varchar(245) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `logintime` int unsigned NOT NULL DEFAULT '0',
  `name` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tel` varchar(15) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `account` varchar(32) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL COMMENT '手机账户',
  `status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0正常 1黑',
  `umoney` decimal(11,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '余额',
  `jifen` decimal(11,2) unsigned NOT NULL DEFAULT '0.00' COMMENT '积分',
  `wxopenid` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `gzhopenid` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `unionid` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `birthday` date DEFAULT NULL,
  `shichen` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '时辰',
  `password` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `loginip` varchar(22) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `mark` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `shopid` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`),
  KEY `idx_list` (`uniacid`,`account`,`status`,`shopid`) USING BTREE,
  KEY `gzhopenid` (`uniacid`,`gzhopenid`) USING BTREE,
  KEY `wxopenid` (`uniacid`,`wxopenid`) USING BTREE,
  KEY `unionid` (`unionid`,`uniacid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_user_loginlog 结构
CREATE TABLE IF NOT EXISTS `aiv_user_loginlog` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0',
  `uid` bigint unsigned NOT NULL DEFAULT (0),
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `ip` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` tinyint(1) NOT NULL DEFAULT '0',
  `account` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`,`uniacid`) USING BTREE,
  KEY `uniacid` (`uniacid`),
  KEY `idx_list` (`uniacid`,`uid`,`ip`,`type`,`status`,`account`,`created_at`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
/*!50100 PARTITION BY HASH (`uniacid`)
PARTITIONS 50 */;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_version 结构
CREATE TABLE IF NOT EXISTS `aiv_version` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `version` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `desc` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint NOT NULL DEFAULT '0',
  `mpwx` tinyint NOT NULL DEFAULT '0',
  `mpali` tinyint NOT NULL DEFAULT '0',
  `wxversion` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `aliversion` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `update` datetime NOT NULL DEFAULT (now()),
  `created_at` datetime NOT NULL DEFAULT (now()),
  `updated_at` datetime NOT NULL DEFAULT (now()),
  `adminid` int NOT NULL DEFAULT '0',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `tempid` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `version` (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 数据导出被取消选择。

-- 导出  表 aiv1.aiv_workspace 结构
CREATE TABLE IF NOT EXISTS `aiv_workspace` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `uniacid` int unsigned NOT NULL DEFAULT '0' COMMENT '应用ID',
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '工作空间名称',
  `desc` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '说明文字',
  `modal_id` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '模型ID',
  `version_id` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `modal_version` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `ratio` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '视频比例',
  `duration` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '视频时长（秒）',
  `resolution` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '视频分辨率',
  `voice` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `format` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0启用 1已归档往后显示',
  `is_default` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0否 1是',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_list` (`uniacid`,`status`,`is_default`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI视频工作空间';

-- 数据导出被取消选择。

/*!40103 SET TIME_ZONE=IFNULL(@OLD_TIME_ZONE, 'system') */;
/*!40101 SET SQL_MODE=IFNULL(@OLD_SQL_MODE, '') */;
/*!40014 SET FOREIGN_KEY_CHECKS=IFNULL(@OLD_FOREIGN_KEY_CHECKS, 1) */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40111 SET SQL_NOTES=IFNULL(@OLD_SQL_NOTES, 1) */;
