-- -------------------------------------------------------------
-- TablePlus 27.2.0(840)
--
-- https://tableplus.com/
--
-- Database: s8_plan
-- Generation Time: 2026-11-25 16:02:28.6490
-- -------------------------------------------------------------


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;


CREATE TABLE `plan_access_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `time` bigint(20) NOT NULL,
  `from_ip` varchar(45) DEFAULT NULL,
  `request_method` varchar(8) NOT NULL,
  `request_uri` text NOT NULL,
  `response_code` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=18344458 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_allowlist_bounce` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `name` varchar(36) NOT NULL,
  `server_id` int(11) NOT NULL,
  `times` int(11) NOT NULL DEFAULT 0,
  `last_bounce` bigint(20) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  KEY `server_id` (`server_id`),
  CONSTRAINT `plan_allowlist_bounce_ibfk_1` FOREIGN KEY (`server_id`) REFERENCES `plan_servers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_cookies` (
  `web_username` varchar(100) NOT NULL,
  `expires` bigint(20) NOT NULL,
  `cookie` varchar(64) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_extension_groups` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `group_name` varchar(50) DEFAULT NULL,
  `provider_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `provider_id` (`provider_id`),
  CONSTRAINT `plan_extension_groups_ibfk_1` FOREIGN KEY (`provider_id`) REFERENCES `plan_extension_providers` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=975293 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_extension_icons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT 'question',
  `family` varchar(15) NOT NULL DEFAULT 'SOLID',
  `color` varchar(25) NOT NULL DEFAULT 'NONE',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=72 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_extension_plugins` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `last_updated` bigint(20) NOT NULL,
  `server_uuid` varchar(36) NOT NULL,
  `icon_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `icon_id` (`icon_id`),
  CONSTRAINT `plan_extension_plugins_ibfk_1` FOREIGN KEY (`icon_id`) REFERENCES `plan_extension_icons` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_extension_providers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `text` varchar(50) NOT NULL,
  `description` varchar(150) DEFAULT NULL,
  `priority` int(11) NOT NULL DEFAULT 0,
  `show_in_players_table` tinyint(1) NOT NULL DEFAULT 0,
  `groupable` tinyint(1) NOT NULL DEFAULT 0,
  `condition_name` varchar(54) DEFAULT NULL,
  `provided_condition` varchar(50) DEFAULT NULL,
  `format_type` varchar(25) DEFAULT NULL,
  `hidden` tinyint(1) NOT NULL DEFAULT 0,
  `player_name` tinyint(1) NOT NULL DEFAULT 0,
  `plugin_id` int(11) NOT NULL,
  `icon_id` int(11) NOT NULL,
  `tab_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `plugin_id` (`plugin_id`),
  KEY `icon_id` (`icon_id`),
  KEY `tab_id` (`tab_id`),
  CONSTRAINT `plan_extension_providers_ibfk_1` FOREIGN KEY (`plugin_id`) REFERENCES `plan_extension_plugins` (`id`),
  CONSTRAINT `plan_extension_providers_ibfk_2` FOREIGN KEY (`icon_id`) REFERENCES `plan_extension_icons` (`id`),
  CONSTRAINT `plan_extension_providers_ibfk_3` FOREIGN KEY (`tab_id`) REFERENCES `plan_extension_tabs` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=91 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_extension_server_table_values` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `table_row` int(11) NOT NULL DEFAULT 0,
  `col_1_value` varchar(250) DEFAULT NULL,
  `col_2_value` varchar(250) DEFAULT NULL,
  `col_3_value` varchar(250) DEFAULT NULL,
  `col_4_value` varchar(250) DEFAULT NULL,
  `col_5_value` varchar(250) DEFAULT NULL,
  `table_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `table_id` (`table_id`),
  CONSTRAINT `plan_extension_server_table_values_ibfk_1` FOREIGN KEY (`table_id`) REFERENCES `plan_extension_tables` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=90 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_extension_server_values` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `boolean_value` tinyint(1) DEFAULT NULL,
  `double_value` double DEFAULT NULL,
  `percentage_value` double DEFAULT NULL,
  `long_value` bigint(20) DEFAULT NULL,
  `string_value` varchar(250) DEFAULT NULL,
  `group_value` varchar(50) DEFAULT NULL,
  `provider_id` int(11) NOT NULL,
  `component_value` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `provider_id` (`provider_id`),
  CONSTRAINT `plan_extension_server_values_ibfk_1` FOREIGN KEY (`provider_id`) REFERENCES `plan_extension_providers` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_extension_tables` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `color` varchar(25) NOT NULL DEFAULT 'NONE',
  `values_for` int(11) DEFAULT 0,
  `condition_name` varchar(54) DEFAULT NULL,
  `col_1_name` varchar(50) DEFAULT NULL,
  `col_2_name` varchar(50) DEFAULT NULL,
  `col_3_name` varchar(50) DEFAULT NULL,
  `col_4_name` varchar(50) DEFAULT NULL,
  `col_5_name` varchar(50) DEFAULT NULL,
  `plugin_id` int(11) NOT NULL,
  `icon_1_id` int(11) DEFAULT NULL,
  `icon_2_id` int(11) DEFAULT NULL,
  `icon_3_id` int(11) DEFAULT NULL,
  `icon_4_id` int(11) DEFAULT NULL,
  `icon_5_id` int(11) DEFAULT NULL,
  `tab_id` int(11) DEFAULT NULL,
  `format_1` varchar(15) DEFAULT NULL,
  `format_2` varchar(15) DEFAULT NULL,
  `format_3` varchar(15) DEFAULT NULL,
  `format_4` varchar(15) DEFAULT NULL,
  `format_5` varchar(15) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `plugin_id` (`plugin_id`),
  KEY `icon_1_id` (`icon_1_id`),
  KEY `icon_2_id` (`icon_2_id`),
  KEY `icon_3_id` (`icon_3_id`),
  KEY `icon_4_id` (`icon_4_id`),
  KEY `icon_5_id` (`icon_5_id`),
  KEY `tab_id` (`tab_id`),
  CONSTRAINT `plan_extension_tables_ibfk_1` FOREIGN KEY (`plugin_id`) REFERENCES `plan_extension_plugins` (`id`),
  CONSTRAINT `plan_extension_tables_ibfk_2` FOREIGN KEY (`icon_1_id`) REFERENCES `plan_extension_icons` (`id`),
  CONSTRAINT `plan_extension_tables_ibfk_3` FOREIGN KEY (`icon_2_id`) REFERENCES `plan_extension_icons` (`id`),
  CONSTRAINT `plan_extension_tables_ibfk_4` FOREIGN KEY (`icon_3_id`) REFERENCES `plan_extension_icons` (`id`),
  CONSTRAINT `plan_extension_tables_ibfk_5` FOREIGN KEY (`icon_4_id`) REFERENCES `plan_extension_icons` (`id`),
  CONSTRAINT `plan_extension_tables_ibfk_6` FOREIGN KEY (`icon_5_id`) REFERENCES `plan_extension_icons` (`id`),
  CONSTRAINT `plan_extension_tables_ibfk_7` FOREIGN KEY (`tab_id`) REFERENCES `plan_extension_tabs` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_extension_tabs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `element_order` varchar(100) NOT NULL DEFAULT 'VALUES,GRAPH,TABLE',
  `tab_priority` int(11) NOT NULL,
  `plugin_id` int(11) NOT NULL,
  `icon_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `plugin_id` (`plugin_id`),
  KEY `icon_id` (`icon_id`),
  CONSTRAINT `plan_extension_tabs_ibfk_1` FOREIGN KEY (`plugin_id`) REFERENCES `plan_extension_plugins` (`id`),
  CONSTRAINT `plan_extension_tabs_ibfk_2` FOREIGN KEY (`icon_id`) REFERENCES `plan_extension_icons` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_extension_user_table_values` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `table_row` int(11) NOT NULL DEFAULT 0,
  `col_1_value` varchar(250) DEFAULT NULL,
  `col_2_value` varchar(250) DEFAULT NULL,
  `col_3_value` varchar(250) DEFAULT NULL,
  `col_4_value` varchar(250) DEFAULT NULL,
  `table_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `table_id` (`table_id`),
  CONSTRAINT `plan_extension_user_table_values_ibfk_1` FOREIGN KEY (`table_id`) REFERENCES `plan_extension_tables` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=98171 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_extension_user_values` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `boolean_value` tinyint(1) DEFAULT NULL,
  `double_value` double DEFAULT NULL,
  `percentage_value` double DEFAULT NULL,
  `long_value` bigint(20) DEFAULT NULL,
  `string_value` varchar(250) DEFAULT NULL,
  `group_value` varchar(50) DEFAULT NULL,
  `uuid` varchar(36) NOT NULL,
  `provider_id` int(11) NOT NULL,
  `component_value` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `provider_id` (`provider_id`),
  CONSTRAINT `plan_extension_user_values_ibfk_1` FOREIGN KEY (`provider_id`) REFERENCES `plan_extension_providers` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=64762 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_geolocations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `geolocation` varchar(50) NOT NULL,
  `last_used` bigint(20) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `plan_geolocations_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `plan_users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4663 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_join_address` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `join_address` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `join_address` (`join_address`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_kills` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `killer_uuid` varchar(36) NOT NULL,
  `victim_uuid` varchar(36) NOT NULL,
  `server_uuid` varchar(36) NOT NULL,
  `weapon` varchar(30) NOT NULL,
  `date` bigint(20) NOT NULL,
  `session_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `session_id` (`session_id`),
  KEY `plan_kills_uuid_index` (`killer_uuid`,`victim_uuid`,`server_uuid`),
  KEY `plan_kills_date_index` (`date`)
) ENGINE=InnoDB AUTO_INCREMENT=1430 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_nicknames` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `nickname` varchar(75) NOT NULL,
  `server_uuid` varchar(36) NOT NULL,
  `last_used` bigint(20) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8545 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_ping` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `server_id` int(11) NOT NULL,
  `date` bigint(20) NOT NULL,
  `max_ping` int(11) NOT NULL,
  `min_ping` int(11) NOT NULL,
  `avg_ping` double NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `server_id` (`server_id`),
  KEY `plan_ping_date_index` (`date`),
  CONSTRAINT `plan_ping_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `plan_users` (`id`),
  CONSTRAINT `plan_ping_ibfk_2` FOREIGN KEY (`server_id`) REFERENCES `plan_servers` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4918875 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_plugin_versions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `server_id` int(11) NOT NULL,
  `plugin_name` varchar(100) NOT NULL,
  `version` varchar(255) DEFAULT NULL,
  `modified` bigint(20) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `server_id` (`server_id`),
  CONSTRAINT `plan_plugin_versions_ibfk_1` FOREIGN KEY (`server_id`) REFERENCES `plan_servers` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=191 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_security` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `linked_to_uuid` varchar(36) DEFAULT '',
  `salted_pass_hash` varchar(100) NOT NULL,
  `group_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `salted_pass_hash` (`salted_pass_hash`),
  KEY `group_id` (`group_id`),
  CONSTRAINT `plan_security_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `plan_web_group` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_servers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `web_address` varchar(100) DEFAULT NULL,
  `is_installed` tinyint(1) NOT NULL DEFAULT 1,
  `is_proxy` tinyint(1) NOT NULL DEFAULT 0,
  `max_players` int(11) NOT NULL DEFAULT -1,
  `plan_version` varchar(18) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `server_id` int(11) NOT NULL,
  `session_start` bigint(20) NOT NULL,
  `session_end` bigint(20) NOT NULL,
  `mob_kills` int(11) NOT NULL,
  `deaths` int(11) NOT NULL,
  `afk_time` bigint(20) NOT NULL,
  `join_address_id` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `server_id` (`server_id`),
  KEY `plan_sessions_date_index` (`session_start`),
  KEY `plan_session_join_address_index` (`join_address_id`),
  CONSTRAINT `plan_sessions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `plan_users` (`id`),
  CONSTRAINT `plan_sessions_ibfk_2` FOREIGN KEY (`server_id`) REFERENCES `plan_servers` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=164020 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `server_uuid` varchar(39) NOT NULL,
  `updated` bigint(20) NOT NULL,
  `content` text CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `server_uuid` (`server_uuid`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_tps` (
  `server_id` int(11) NOT NULL,
  `date` bigint(20) NOT NULL,
  `tps` double NOT NULL,
  `players_online` int(11) NOT NULL,
  `cpu_usage` double NOT NULL,
  `ram_usage` bigint(20) NOT NULL,
  `entities` int(11) NOT NULL,
  `chunks_loaded` int(11) NOT NULL,
  `free_disk_space` bigint(20) NOT NULL,
  KEY `server_id` (`server_id`),
  KEY `plan_tps_date_index` (`date`),
  CONSTRAINT `plan_tps_ibfk_1` FOREIGN KEY (`server_id`) REFERENCES `plan_servers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_user_info` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `server_id` int(11) NOT NULL,
  `join_address` varchar(255) DEFAULT NULL,
  `registered` bigint(20) NOT NULL,
  `opped` tinyint(1) NOT NULL DEFAULT 0,
  `banned` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `server_id` (`server_id`),
  CONSTRAINT `plan_user_info_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `plan_users` (`id`),
  CONSTRAINT `plan_user_info_ibfk_2` FOREIGN KEY (`server_id`) REFERENCES `plan_servers` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5221 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `registered` bigint(20) NOT NULL,
  `name` varchar(36) DEFAULT NULL,
  `times_kicked` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  KEY `plan_users_uuid_index` (`uuid`)
) ENGINE=InnoDB AUTO_INCREMENT=5547 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_version_protocol` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL,
  `protocol_version` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`)
) ENGINE=InnoDB AUTO_INCREMENT=4779 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_votes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_name` varchar(36) NOT NULL,
  `service` varchar(150) NOT NULL,
  `votes` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=877 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_web_group` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group_name` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `group_name` (`group_name`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_web_group_to_permission` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL,
  `permission_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `group_id` (`group_id`),
  KEY `permission_id` (`permission_id`),
  CONSTRAINT `plan_web_group_to_permission_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `plan_web_group` (`id`),
  CONSTRAINT `plan_web_group_to_permission_ibfk_2` FOREIGN KEY (`permission_id`) REFERENCES `plan_web_permission` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=36 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_web_permission` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `permission` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permission` (`permission`)
) ENGINE=InnoDB AUTO_INCREMENT=91 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_web_user_preferences` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `preferences` text NOT NULL,
  `web_user_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `web_user_id` (`web_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_world_times` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `world_id` int(11) NOT NULL,
  `server_id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `survival_time` bigint(20) NOT NULL DEFAULT 0,
  `creative_time` bigint(20) NOT NULL DEFAULT 0,
  `adventure_time` bigint(20) NOT NULL DEFAULT 0,
  `spectator_time` bigint(20) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `world_id` (`world_id`),
  KEY `session_id` (`session_id`),
  KEY `user_id` (`user_id`),
  KEY `server_id` (`server_id`),
  CONSTRAINT `plan_world_times_ibfk_1` FOREIGN KEY (`world_id`) REFERENCES `plan_worlds` (`id`),
  CONSTRAINT `plan_world_times_ibfk_3` FOREIGN KEY (`user_id`) REFERENCES `plan_users` (`id`),
  CONSTRAINT `plan_world_times_ibfk_4` FOREIGN KEY (`server_id`) REFERENCES `plan_servers` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=228188 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `plan_worlds` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `world_name` varchar(100) NOT NULL,
  `server_uuid` varchar(36) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=59 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;