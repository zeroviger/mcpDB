/*
 Example DB 
*/

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------
-- Table structure for course_status_history
-- ----------------------------
DROP TABLE IF EXISTS `course_status_history`;
CREATE TABLE `course_status_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `course_id` int(11) NOT NULL,
  `old_status` tinyint(1) DEFAULT NULL,
  `new_status` tinyint(1) DEFAULT NULL,
  `changed_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `changed_by` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_course_id` (`course_id`),
  KEY `idx_changed_at` (`changed_at`),
  CONSTRAINT `course_status_history_ibfk_1` FOREIGN KEY (`course_id`) REFERENCES `mcp_courses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8;

-- ----------------------------
-- Records of course_status_history
-- ----------------------------
BEGIN;
INSERT INTO `course_status_history` (`id`, `course_id`, `old_status`, `new_status`, `changed_at`, `changed_by`) VALUES (1, 1, 0, 1, '2026-01-05 11:59:02', NULL);
INSERT INTO `course_status_history` (`id`, `course_id`, `old_status`, `new_status`, `changed_at`, `changed_by`) VALUES (2, 1, 1, 0, '2026-01-05 11:59:27', NULL);
INSERT INTO `course_status_history` (`id`, `course_id`, `old_status`, `new_status`, `changed_at`, `changed_by`) VALUES (3, 2, 0, 1, '2026-01-05 11:59:28', NULL);
INSERT INTO `course_status_history` (`id`, `course_id`, `old_status`, `new_status`, `changed_at`, `changed_by`) VALUES (4, 1, 0, 1, '2026-01-05 12:00:16', NULL);
INSERT INTO `course_status_history` (`id`, `course_id`, `old_status`, `new_status`, `changed_at`, `changed_by`) VALUES (5, 2, 1, 0, '2026-01-05 12:00:18', NULL);
INSERT INTO `course_status_history` (`id`, `course_id`, `old_status`, `new_status`, `changed_at`, `changed_by`) VALUES (6, 2, 1, 0, '2026-01-05 12:01:21', NULL);
INSERT INTO `course_status_history` (`id`, `course_id`, `old_status`, `new_status`, `changed_at`, `changed_by`) VALUES (7, 2, 0, 1, '2026-01-05 12:01:39', NULL);
INSERT INTO `course_status_history` (`id`, `course_id`, `old_status`, `new_status`, `changed_at`, `changed_by`) VALUES (8, 2, 1, 0, '2026-01-05 12:15:07', NULL);
COMMIT;

-- ----------------------------
-- Table structure for mcp_courses
-- ----------------------------
DROP TABLE IF EXISTS `mcp_courses`;
CREATE TABLE `mcp_courses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `course_name` varchar(255) NOT NULL,
  `course_status` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8;

-- ----------------------------
-- Records of mcp_courses
-- ----------------------------
BEGIN;
INSERT INTO `mcp_courses` (`id`, `course_name`, `course_status`, `created_at`, `updated_at`) VALUES (1, 'ciorso uno', 1, '2025-11-01 11:57:33', '2026-01-05 12:00:16');
INSERT INTO `mcp_courses` (`id`, `course_name`, `course_status`, `created_at`, `updated_at`) VALUES (2, 'corso dueeee', 0, '2025-11-02 11:58:02', '2026-01-05 12:15:07');
COMMIT;

-- ----------------------------
-- Triggers structure for table mcp_courses
-- ----------------------------
DROP TRIGGER IF EXISTS `trg_course_status_change`;
delimiter ;;
CREATE TRIGGER `html`.`trg_course_status_change` AFTER UPDATE ON `mcp_courses` FOR EACH ROW BEGIN
    IF OLD.course_status != NEW.course_status THEN
        INSERT INTO course_status_history (
            course_id, 
            old_status, 
            new_status, 
            changed_at
        ) VALUES (
            NEW.id,
            OLD.course_status,
            NEW.course_status,
            NOW()
        );
    END IF;
END
;;
delimiter ;

SET FOREIGN_KEY_CHECKS = 1;
