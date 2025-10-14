-- MariaDB dump 10.19  Distrib 10.4.28-MariaDB, for osx10.10 (x86_64)
--
-- Host: localhost    Database: hr3_maindbhr3
-- ------------------------------------------------------
-- Server version	10.4.28-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Current Database: `hr3_maindbhr3`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `hr3_maindbhr3` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci */;

USE `hr3_maindbhr3`;

--
-- Table structure for table `anomaly_explanations`
--

DROP TABLE IF EXISTS `anomaly_explanations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `anomaly_explanations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `anomaly_signature` varchar(255) DEFAULT NULL,
  `explanation` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `anomaly_signature` (`anomaly_signature`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `anomaly_explanations`
--

LOCK TABLES `anomaly_explanations` WRITE;
/*!40000 ALTER TABLE `anomaly_explanations` DISABLE KEYS */;
INSERT INTO `anomaly_explanations` VALUES (1,'c1c0d9e03361eed524605dae1a85579e','Juan Dela Cruz, a chef, clocked in at 3:31 PM and out at 10:31 PM on September 23rd, 2025.  The system shows he didn\'t take a break, which is flagged as an anomaly.\n','2025-09-23 12:06:49'),(2,'c7fe06db3628b8fc8a3891732f11bbce','Maria Reyes, a chef, only worked for 2 minutes on September 19th, 2025.  Additionally, she didn\'t take a break.\n','2025-09-23 12:06:50'),(3,'6cd632054b9ce1d5f4f9a401926e39a1','The employee jose ramos only worked for 6 minutes on September 24, 2025, which is unusually short.  Also, they didn\'t take a break.\n','2025-09-24 10:44:13'),(4,'870dec64299b5bf8b95f72c9da9c8d0c','Juan Dela Cruz, an HR admin, clocked in at midnight and out at 5 AM on September 25th, 2025.  The system notes that he didn\'t take a break, which is flagged as an anomaly.\n','2025-09-24 16:35:55'),(5,'061341a96de8ee91f3705f1b21d4ccc5','Maria Reyes, a chef, had a very short shift (only 18 minutes) on September 25th, 2025, and didn\'t take a break.  The record shows this was a manual entry, suggesting there might be additional context needed.\n','2025-09-24 16:35:57');
/*!40000 ALTER TABLE `anomaly_explanations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `attendance`
--

DROP TABLE IF EXISTS `attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance` (
  `attendance_id` char(36) NOT NULL,
  `schedule_id` char(36) NOT NULL,
  `user_id` char(36) NOT NULL,
  `clock_in` datetime DEFAULT NULL,
  `clock_in_image` varchar(255) DEFAULT NULL,
  `clock_out` datetime DEFAULT NULL,
  `break_in` datetime DEFAULT NULL,
  `break_out` datetime DEFAULT NULL,
  `clock_out_image` varchar(255) DEFAULT NULL,
  `hours_worked` decimal(5,2) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `break_violation` tinyint(1) DEFAULT 0 COMMENT '1 if break exceeded allowed minutes',
  `break_over_minutes` decimal(5,2) DEFAULT 0.00 COMMENT 'Minutes exceeded over allowed break',
  PRIMARY KEY (`attendance_id`),
  KEY `schedule_id` (`schedule_id`),
  KEY `fk_attendance_user` (`user_id`),
  CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`schedule_id`) REFERENCES `employee_schedules` (`schedule_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_attendance_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `attendance`
--

LOCK TABLES `attendance` WRITE;
/*!40000 ALTER TABLE `attendance` DISABLE KEYS */;
INSERT INTO `attendance` VALUES ('4684da10-9964-11f0-b0bf-d63e92cd2848','3b64baec-9964-11f0-b0bf-d63e92cd2848','68b291ad33a3d','2025-09-25 00:33:00',NULL,'2025-09-25 05:33:00',NULL,NULL,NULL,5.00,'Manual Entry','2025-09-25 00:34:00','2025-09-25 00:34:00',0,0.00),('79262b2c-9964-11f0-b0bf-d63e92cd2848','695ada6c-9964-11f0-b0bf-d63e92cd2848','68bff33203cca','2025-09-25 00:35:00',NULL,'2025-09-25 00:53:00',NULL,NULL,NULL,0.30,'Manual Entry','2025-09-25 00:35:25','2025-09-25 00:35:25',0,0.00),('7efdcc02-9528-11f0-b0bf-d63e92cd2848','6152ae16-9528-11f0-b0bf-d63e92cd2848','68bff33203cca','2025-09-19 15:16:01','/Applications/XAMPP/xamppfiles/htdocs/public_html/timeCheck/../uploads/attenance/clock_in/68bff33203cca_1758266161.jpg','2025-09-19 15:18:32',NULL,NULL,'/Applications/XAMPP/xamppfiles/htdocs/public_html/timeCheck/../uploads/attenance/clock_out/68bff33203cca_1758266312.jpg',0.03,NULL,'2025-09-19 15:16:01','2025-09-19 15:18:32',0,0.00);
/*!40000 ALTER TABLE `attendance` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `attendance_anomalies`
--

DROP TABLE IF EXISTS `attendance_anomalies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_anomalies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `employee_id` varchar(50) NOT NULL,
  `work_date` date NOT NULL,
  `anomalies` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`anomalies`)),
  `explanation` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `attendance_anomalies`
--

LOCK TABLES `attendance_anomalies` WRITE;
/*!40000 ALTER TABLE `attendance_anomalies` DISABLE KEYS */;
INSERT INTO `attendance_anomalies` VALUES (10,'68a877cec2226','2025-09-19','[\"Short Shift\",\"Missing Break\"]','Maria Reyes, a chef, only worked for 2 minutes on September 19th, 2025.  Additionally, she didn\'t take a break.\n','2025-09-24 10:42:01'),(13,'68b8078622457','2025-09-24','[\"Short Shift\",\"Missing Break\"]','The employee jose ramos only worked for 6 minutes on September 24, 2025, which is unusually short.  Also, they didn\'t take a break.\n','2025-09-24 10:48:14'),(14,'68a01f412773c','2025-09-25','[\"Missing Break\"]','Juan Dela Cruz, an HR admin, clocked in at midnight and out at 5 AM on September 25th, 2025.  The system notes that he didn\'t take a break, which is flagged as an anomaly.\n','2025-09-24 16:35:55'),(15,'68a877cec2226','2025-09-25','[\"Short Shift\",\"Missing Break\"]','Maria Reyes, a chef, had a very short shift (only 18 minutes) on September 25th, 2025, and didn\'t take a break.  The record shows this was a manual entry, suggesting there might be additional context needed.\n','2025-09-24 16:35:57');
/*!40000 ALTER TABLE `attendance_anomalies` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chat_history`
--

DROP TABLE IF EXISTS `chat_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chat_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `employee_id` varchar(50) DEFAULT NULL COMMENT 'Optional, links to employees.employee_id',
  `sender` enum('user','bot') NOT NULL COMMENT 'Who sent the message',
  `message` text NOT NULL COMMENT 'The actual chat message',
  `intent` varchar(50) DEFAULT NULL COMMENT 'Detected intent from chatbot',
  `date_used` date DEFAULT NULL COMMENT 'Optional date associated with message (e.g., schedule date)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `employee_id` (`employee_id`),
  KEY `intent` (`intent`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=185 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Stores chat history between employees and HR chatbot';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chat_history`
--

LOCK TABLES `chat_history` WRITE;
/*!40000 ALTER TABLE `chat_history` DISABLE KEYS */;
INSERT INTO `chat_history` VALUES (25,'68a01f412773c','user','get_schedule_today','get_schedule_today','2024-05-08','2025-09-23 11:16:47','2025-09-23 11:16:47'),(26,'68a01f412773c','bot','No schedule found for Juan Dela Cruz today.','get_schedule_today','2024-05-08','2025-09-23 11:16:47','2025-09-23 11:16:47'),(27,'68a01f412773c','user','get_attendance on 2025-09-23','get_attendance','2025-09-23','2025-09-23 11:19:12','2025-09-23 11:19:12'),(28,'68a01f412773c','bot','No attendance record found for 68a01f412773c on 2025-09-23.','get_attendance','2025-09-23','2025-09-23 11:19:12','2025-09-23 11:19:12'),(29,'68a01f412773c','user','get_schedule_today','get_schedule_today','2024-07-25','2025-09-24 08:09:58','2025-09-24 08:09:58'),(30,'68a01f412773c','bot','No schedule found for Juan Dela Cruz today.','get_schedule_today','2024-07-25','2025-09-24 08:09:58','2025-09-24 08:09:58'),(31,'68a01f412773c','user','get_schedule_today','get_schedule_today','2024-07-28','2025-09-24 14:40:23','2025-09-24 14:40:23'),(32,'68a01f412773c','bot','No schedule found for Juan Dela Cruz today.','get_schedule_today','2024-07-28','2025-09-24 14:40:23','2025-09-24 14:40:23'),(33,'68a01f412773c','user','my leave balance','get_leave_balance','2024-07-29','2025-09-24 14:40:29','2025-09-24 14:40:29'),(34,'68a01f412773c','bot','Juan Dela Cruz\'s Leave Balances:\n\nBereavement Leave - Remaining: 20, Total: 20, Used: 0\nService Incentive Leave - Remaining: 5, Total: 5, Used: 0\nSick Leave - Remaining: 5, Total: 5, Used: 0\nVacation Leave - Remaining: 5, Total: 5, Used: 0\n','get_leave_balance','2024-07-29','2025-09-24 14:40:29','2025-09-24 14:40:29'),(35,'68a01f412773c','user','my anomalies','get_attendance','2024-01-01','2025-09-26 15:26:39','2025-09-26 15:26:39'),(36,'68a01f412773c','bot','No attendance record found for Juan Dela Cruz on 2024-01-01.','get_attendance','2024-01-01','2025-09-26 15:26:39','2025-09-26 15:26:39'),(37,'68a01f412773c','user','What is my anomaly now?','small_talk','2024-07-25','2025-09-26 15:27:05','2025-09-26 15:27:05'),(38,'68a01f412773c','bot','Hello 👋 How can I help you today?','small_talk','2024-07-25','2025-09-26 15:27:05','2025-09-26 15:27:05'),(39,'68a01f412773c','user','What is my anomaly now?','get_leave_balance','2024-07-25','2025-09-26 15:31:16','2025-09-26 15:31:16'),(40,'68a01f412773c','bot','Juan Dela Cruz\'s Leave Balances:\n\nBereavement Leave - Remaining: 20, Total: 20, Used: 0\nService Incentive Leave - Remaining: 5, Total: 5, Used: 0\nSick Leave - Remaining: 5, Total: 5, Used: 0\nVacation Leave - Remaining: 5, Total: 5, Used: 0\n','get_leave_balance','2024-07-25','2025-09-26 15:31:16','2025-09-26 15:31:16'),(41,'68a01f412773c','user','What is my anomaly now?','get_attendance','2024-02-29','2025-09-26 15:36:49','2025-09-26 15:36:49'),(42,'68a01f412773c','bot','No attendance record found for Juan Dela Cruz on 2024-02-29.','get_attendance','2024-02-29','2025-09-26 15:36:49','2025-09-26 15:36:49'),(43,'68a01f412773c','user','my leave balance','get_leave_balance','2025-09-26','2025-09-26 15:39:23','2025-09-26 15:39:23'),(44,'68a01f412773c','bot','Juan Dela Cruz\'s Leave Balances:\n\nBereavement Leave - Remaining: 20, Total: 20, Used: 0\nService Incentive Leave - Remaining: 5, Total: 5, Used: 0\nSick Leave - Remaining: 5, Total: 5, Used: 0\nVacation Leave - Remaining: 5, Total: 5, Used: 0\n','get_leave_balance','2025-09-26','2025-09-26 15:39:23','2025-09-26 15:39:23'),(45,'68a01f412773c','user','anomaly','attendance_anomalies','2024-02-29','2025-09-26 15:52:30','2025-09-26 15:52:30'),(46,'68a01f412773c','user','my leave balance','employee_leave_balance','2025-09-26','2025-09-26 15:53:58','2025-09-26 15:53:58'),(47,'68a01f412773c','user','anomaly','attendance_anomalies','2024-02-29','2025-09-26 15:58:06','2025-09-26 15:58:06'),(48,'68a01f412773c','user','my leave balance','employee_leave_balance','2025-09-26','2025-09-26 15:58:20','2025-09-26 15:58:20'),(49,'68a01f412773c','user','my leave balance','employee_leave_balance','2025-09-26','2025-09-26 16:02:54','2025-09-26 16:02:54'),(50,'68a01f412773c','bot','68a01f412773c\'s Leave Balances:\n','employee_leave_balance','2025-09-26','2025-09-26 16:02:54','2025-09-26 16:02:54'),(51,'68a01f412773c','user','anomaly','attendance_anomalies','2024-02-29','2025-09-26 16:03:18','2025-09-26 16:03:18'),(52,'68a01f412773c','user','anomaly_explanations','anomaly_explanations','2024-07-17','2025-09-26 16:09:15','2025-09-26 16:09:15'),(53,'68a01f412773c','user','leave_requests','leave_requests','2024-07-17','2025-09-26 16:09:30','2025-09-26 16:09:30'),(54,'68a01f412773c','user','my leave balance','employee_leave_balance','2023-10-26','2025-09-26 16:09:38','2025-09-26 16:09:38'),(55,'68a01f412773c','user','leave request','leave_requests','2024-07-19','2025-09-26 16:09:44','2025-09-26 16:09:44'),(56,'68a01f412773c','user','my leave balance','employee_leave_balance','2024-01-26','2025-09-26 16:10:47','2025-09-26 16:10:47'),(57,'68a01f412773c','user','my leave balance','employee_leave_balance','2024-07-18','2025-09-26 16:12:37','2025-09-26 16:12:37'),(58,'68a01f412773c','bot','=== Table: employee_leave_balance ===\n\'s leave balances: \n\'s leave balances: \n\'s leave balances: \n\'s leave balances: \n\n','employee_leave_balance','2024-07-18','2025-09-26 16:12:37','2025-09-26 16:12:37'),(59,'68a01f412773c','user','anomaly','attendance_anomalies','2024-07-17','2025-09-26 16:12:47','2025-09-26 16:12:47'),(60,'68a01f412773c','bot','=== Table: attendance_anomalies ===\nAnomaly #14 for  on 2025-09-25: [\"Missing Break\"] (Status: ), Explanation: Juan Dela Cruz, an HR admin, clocked in at midnight and out at 5 AM on September 25th, 2025.  The system notes that he didn\'t take a break, which is flagged as an anomaly.\n\n\n','attendance_anomalies','2024-07-17','2025-09-26 16:12:47','2025-09-26 16:12:47'),(61,'68a01f412773c','user','shift today','shifts,employee_schedules,users','2024-09-18','2025-09-26 16:15:29','2025-09-26 16:15:29'),(62,'68a01f412773c','bot','=== Table: shifts ===\nShift B (N/A): 15:00:00 - 23:00:00\nShift A (N/A): 08:00:00 - 15:00:00\nShift C (N/A): 23:00:00 - 07:00:00\n\n=== Table: employee_schedules ===\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-09 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-11 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-13 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-15 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-18 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-19 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-20 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-23 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-25 (Status: scheduled)\n\n=== Table: users ===\nNo records found for 68a01f412773c in users on 2024-09-18.\n\n','shifts,employee_schedules,users','2024-09-18','2025-09-26 16:15:29','2025-09-26 16:15:29'),(63,'68a01f412773c','user','my leave balance','employee_leave_balance','2024-08-22','2025-09-26 16:15:46','2025-09-26 16:15:46'),(64,'68a01f412773c','bot','=== Table: employee_leave_balance ===\n68a01f412773c\'s leave balances: \n68a01f412773c\'s leave balances: \n68a01f412773c\'s leave balances: \n68a01f412773c\'s leave balances: \n\n','employee_leave_balance','2024-08-22','2025-09-26 16:15:46','2025-09-26 16:15:46'),(65,'68a01f412773c','user','shift today','employee_schedules,shifts,users','2024-01-26','2025-09-26 16:19:10','2025-09-26 16:19:10'),(66,'68a01f412773c','bot','=== Table: employee_schedules ===\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-09 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-11 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-13 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-15 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-18 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-19 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-20 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-23 (Status: scheduled)\n68a01f412773c has shift N/A (N/A - N/A) on 2025-09-25 (Status: scheduled)\n\n=== Table: shifts ===\nNo records found for you in shifts on 2024-01-26.\n\n=== Table: users ===\nNo records found for you in users on 2024-01-26.\n\n','employee_schedules,shifts,users','2024-01-26','2025-09-26 16:19:10','2025-09-26 16:19:10'),(67,'68a01f412773c','user','my anomalies','attendance_anomalies','2024-07-29','2025-09-26 16:19:25','2025-09-26 16:19:25'),(68,'68a01f412773c','bot','=== Table: attendance_anomalies ===\nAnomaly #14 for Unknown on 2025-09-25: [\"Missing Break\"] (Status: Unknown), Explanation: Juan Dela Cruz, an HR admin, clocked in at midnight and out at 5 AM on September 25th, 2025.  The system notes that he didn\'t take a break, which is flagged as an anomaly.\n\n\n','attendance_anomalies','2024-07-29','2025-09-26 16:19:25','2025-09-26 16:19:25'),(69,'68a01f412773c','user','my timesheet','timesheet','2024-07-30','2025-09-26 16:19:43','2025-09-26 16:19:43'),(70,'68a01f412773c','bot','=== Table: timesheet ===\nNo records found for you in timesheet on 2024-07-30.\n\n','timesheet','2024-07-30','2025-09-26 16:19:43','2025-09-26 16:19:43'),(71,'68a01f412773c','user','my leave balance','employee_leave_balance','2024-01-22','2025-09-26 16:20:25','2025-09-26 16:20:25'),(72,'68a01f412773c','bot','=== Table: employee_leave_balance ===\n68a01f412773c\'s leave balances: \n68a01f412773c\'s leave balances: \n68a01f412773c\'s leave balances: \n68a01f412773c\'s leave balances: \n\n','employee_leave_balance','2024-01-22','2025-09-26 16:20:25','2025-09-26 16:20:25'),(73,'68a01f412773c','user','my shift today','shifts,employee_schedules,users','2025-09-26','2025-09-26 16:22:06','2025-09-26 16:22:06'),(74,'68a01f412773c','bot','=== Table: shifts ===\nNo records found for you in shifts on 2025-09-26.\n\n=== Table: employee_schedules ===\nYou has shift N/A (N/A - N/A) on 2025-09-09 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-11 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-13 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-15 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-18 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-19 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-20 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-23 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-25 (Status: scheduled)\n\n=== Table: users ===\nNo records found for you in users on 2025-09-26.\n\n','shifts,employee_schedules,users','2025-09-26','2025-09-26 16:22:06','2025-09-26 16:22:06'),(75,'68a01f412773c','user','shift today','shifts,employee_schedules','2025-09-26','2025-09-26 16:22:42','2025-09-26 16:22:42'),(76,'68a01f412773c','bot','=== Table: shifts ===\nNo records found for you in shifts on 2025-09-26.\n\n=== Table: employee_schedules ===\nYou has shift N/A (N/A - N/A) on 2025-09-09 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-11 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-13 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-15 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-18 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-19 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-20 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-23 (Status: scheduled)\nYou has shift N/A (N/A - N/A) on 2025-09-25 (Status: scheduled)\n\n','shifts,employee_schedules','2025-09-26','2025-09-26 16:22:42','2025-09-26 16:22:42'),(77,'68a01f412773c','user','get_schedule_today','get_schedule_today','2024-02-29','2025-09-26 16:23:16','2025-09-26 16:23:16'),(78,'68a01f412773c','bot','No schedule found for Juan Dela Cruz today.','get_schedule_today','2024-02-29','2025-09-26 16:23:16','2025-09-26 16:23:16'),(79,'68a01f412773c','user','my leave balance','get_leave_balance','2024-07-24','2025-09-26 16:23:57','2025-09-26 16:23:57'),(80,'68a01f412773c','bot','Juan Dela Cruz\'s Leave Balances:\n\nBereavement Leave - Remaining: 20, Total: 20, Used: 0\nService Incentive Leave - Remaining: 5, Total: 5, Used: 0\nSick Leave - Remaining: 5, Total: 5, Used: 0\nVacation Leave - Remaining: 5, Total: 5, Used: 0\n','get_leave_balance','2024-07-24','2025-09-26 16:23:57','2025-09-26 16:23:57'),(81,'68a01f412773c','user','users','users','2024-07-21','2025-09-26 16:26:22','2025-09-26 16:26:22'),(82,'68a01f412773c','bot','=== Table: users ===\nNo records found for you in users on 2024-07-21.\n\n','users','2024-07-21','2025-09-26 16:26:22','2025-09-26 16:26:22'),(83,'68a01f412773c','user','my shift',NULL,NULL,'2025-09-26 16:29:58','2025-09-26 16:29:58'),(84,'68a01f412773c','bot','I couldn\'t detect which table you want. You can ask about: anomaly_explanations, attendance, attendance_anomalies, chat_history, employee_discord, employee_leave_balance, employee_schedules, employee_shift_requests, leave_requests, leave_types, permissions, request_statuses, request_types, shifts, timesheet, users','table_query',NULL,'2025-09-26 16:29:58','2025-09-26 16:29:58'),(85,'68a01f412773c','user','anomaly_explanations\'',NULL,NULL,'2025-09-26 16:30:07','2025-09-26 16:30:07'),(86,'68a01f412773c','bot','Here is the data from table \'anomaly_explanations\':\n[\n    {\n        \"id\": \"1\",\n        \"anomaly_signature\": \"c1c0d9e03361eed524605dae1a85579e\",\n        \"explanation\": \"Juan Dela Cruz, a chef, clocked in at 3:31 PM and out at 10:31 PM on September 23rd, 2025.  The system shows he didn\'t take a break, which is flagged as an anomaly.\\n\",\n        \"created_at\": \"2025-09-23 20:06:49\"\n    },\n    {\n        \"id\": \"2\",\n        \"anomaly_signature\": \"c7fe06db3628b8fc8a3891732f11bbce\",\n        \"explanation\": \"Maria Reyes, a chef, only worked for 2 minutes on September 19th, 2025.  Additionally, she didn\'t take a break.\\n\",\n        \"created_at\": \"2025-09-23 20:06:50\"\n    },\n    {\n        \"id\": \"3\",\n        \"anomaly_signature\": \"6cd632054b9ce1d5f4f9a401926e39a1\",\n        \"explanation\": \"The employee jose ramos only worked for 6 minutes on September 24, 2025, which is unusually short.  Also, they didn\'t take a break.\\n\",\n        \"created_at\": \"2025-09-24 18:44:13\"\n    },\n    {\n        \"id\": \"4\",\n        \"anomaly_signature\": \"870dec64299b5bf8b95f72c9da9c8d0c\",\n        \"explanation\": \"Juan Dela Cruz, an HR admin, clocked in at midnight and out at 5 AM on September 25th, 2025.  The system notes that he didn\'t take a break, which is flagged as an anomaly.\\n\",\n        \"created_at\": \"2025-09-25 00:35:55\"\n    },\n    {\n        \"id\": \"5\",\n        \"anomaly_signature\": \"061341a96de8ee91f3705f1b21d4ccc5\",\n        \"explanation\": \"Maria Reyes, a chef, had a very short shift (only 18 minutes) on September 25th, 2025, and didn\'t take a break.  The record shows this was a manual entry, suggesting there might be additional context needed.\\n\",\n        \"created_at\": \"2025-09-25 00:35:57\"\n    }\n]','table_query',NULL,'2025-09-26 16:30:07','2025-09-26 16:30:07'),(87,'68a01f412773c','user','get_schedule_today',NULL,NULL,'2025-09-26 16:31:31','2025-09-26 16:31:31'),(88,'68a01f412773c','bot','I couldn\'t detect which table you want. You can ask about: anomaly_explanations, attendance, attendance_anomalies, chat_history, employee_discord, employee_leave_balance, employee_schedules, employee_shift_requests, leave_requests, leave_types, permissions, request_statuses, request_types, shifts, timesheet, users','table_query',NULL,'2025-09-26 16:31:31','2025-09-26 16:31:31'),(89,'68a01f412773c','user','anomaly_explanations',NULL,NULL,'2025-09-26 16:31:37','2025-09-26 16:31:37'),(90,'68a01f412773c','bot','Here is your data from table \'anomaly_explanations\':\n[\n    {\n        \"id\": \"1\",\n        \"anomaly_signature\": \"c1c0d9e03361eed524605dae1a85579e\",\n        \"explanation\": \"Juan Dela Cruz, a chef, clocked in at 3:31 PM and out at 10:31 PM on September 23rd, 2025.  The system shows he didn\'t take a break, which is flagged as an anomaly.\\n\",\n        \"created_at\": \"2025-09-23 20:06:49\"\n    },\n    {\n        \"id\": \"2\",\n        \"anomaly_signature\": \"c7fe06db3628b8fc8a3891732f11bbce\",\n        \"explanation\": \"Maria Reyes, a chef, only worked for 2 minutes on September 19th, 2025.  Additionally, she didn\'t take a break.\\n\",\n        \"created_at\": \"2025-09-23 20:06:50\"\n    },\n    {\n        \"id\": \"3\",\n        \"anomaly_signature\": \"6cd632054b9ce1d5f4f9a401926e39a1\",\n        \"explanation\": \"The employee jose ramos only worked for 6 minutes on September 24, 2025, which is unusually short.  Also, they didn\'t take a break.\\n\",\n        \"created_at\": \"2025-09-24 18:44:13\"\n    },\n    {\n        \"id\": \"4\",\n        \"anomaly_signature\": \"870dec64299b5bf8b95f72c9da9c8d0c\",\n        \"explanation\": \"Juan Dela Cruz, an HR admin, clocked in at midnight and out at 5 AM on September 25th, 2025.  The system notes that he didn\'t take a break, which is flagged as an anomaly.\\n\",\n        \"created_at\": \"2025-09-25 00:35:55\"\n    },\n    {\n        \"id\": \"5\",\n        \"anomaly_signature\": \"061341a96de8ee91f3705f1b21d4ccc5\",\n        \"explanation\": \"Maria Reyes, a chef, had a very short shift (only 18 minutes) on September 25th, 2025, and didn\'t take a break.  The record shows this was a manual entry, suggesting there might be additional context needed.\\n\",\n        \"created_at\": \"2025-09-25 00:35:57\"\n    }\n]','table_query',NULL,'2025-09-26 16:31:37','2025-09-26 16:31:37'),(91,'68a01f412773c','user','get_schedule_today','get_schedule_today','2024-10-27','2025-09-26 16:37:59','2025-09-26 16:37:59'),(92,'68a01f412773c','bot','No schedule found for 68a01f412773c today.','get_schedule_today','2024-10-27','2025-09-26 16:37:59','2025-09-26 16:37:59'),(93,'68a01f412773c','user','my anomalies','get_attendance','2024-07-30','2025-09-26 16:38:59','2025-09-26 16:38:59'),(94,'68a01f412773c','bot','No attendance record found for 68a01f412773c on 2024-07-30.','get_attendance','2024-07-30','2025-09-26 16:38:59','2025-09-26 16:38:59'),(95,'68a01f412773c','user','my shift today','get_schedule_today','2024-07-11','2025-09-26 16:40:07','2025-09-26 16:40:07'),(96,'68a01f412773c','bot','No schedule found for 68a01f412773c today.','get_schedule_today','2024-07-11','2025-09-26 16:40:07','2025-09-26 16:40:07'),(97,'68a01f412773c','user','get_attendance on 2025-09-02','get_attendance','2025-09-02','2025-09-26 16:40:14','2025-09-26 16:40:14'),(98,'68a01f412773c','bot','No attendance record found for 68a01f412773c on 2025-09-02.','get_attendance','2025-09-02','2025-09-26 16:40:14','2025-09-26 16:40:14'),(99,'68a01f412773c','user','my leave balance','get_leave_balance','2024-11-02','2025-09-26 16:40:19','2025-09-26 16:40:19'),(100,'68a01f412773c','bot','\'s leave balances:\n\n\'s leave balances:\n\n\'s leave balances:\n\n\'s leave balances:\n','get_leave_balance','2024-11-02','2025-09-26 16:40:19','2025-09-26 16:40:19'),(101,'68a01f412773c','user','my anomalies','get_attendance','2024-07-30','2025-09-26 16:41:15','2025-09-26 16:41:15'),(102,'68a01f412773c','bot','No attendance record found for 68a01f412773c on 2024-07-30.','get_attendance','2024-07-30','2025-09-26 16:41:15','2025-09-26 16:41:15'),(103,'68a01f412773c','user','get_schedule_today','get_schedule_today','2023-10-20','2025-09-26 16:50:21','2025-09-26 16:50:21'),(104,'68a01f412773c','bot','No records found for 68a01f412773c.','get_schedule_today','2023-10-20','2025-09-26 16:50:21','2025-09-26 16:50:21'),(105,'68a01f412773c','user','my anomalies','get_anomalies','2025-09-26','2025-09-26 16:50:26','2025-09-26 16:50:26'),(106,'68a01f412773c','bot','No records found for 68a01f412773c.','get_anomalies','2025-09-26','2025-09-26 16:50:26','2025-09-26 16:50:26'),(107,'68a01f412773c','user','my username','small_talk','2025-09-26','2025-09-26 16:51:20','2025-09-26 16:51:20'),(108,'68a01f412773c','bot','Hello 👋 How can I help you today?','small_talk','2025-09-26','2025-09-26 16:51:20','2025-09-26 16:51:20'),(109,'68a01f412773c','user','my anomalies','get_anomalies','2025-09-26','2025-09-26 16:54:13','2025-09-26 16:54:13'),(110,'68a01f412773c','bot','No records found for 68a01f412773c.','get_anomalies','2025-09-26','2025-09-26 16:54:13','2025-09-26 16:54:13'),(111,'68a01f412773c','user','date today','small_talk','2024-07-25','2025-09-26 16:54:45','2025-09-26 16:54:45'),(112,'68a01f412773c','bot','Hello 👋 How can I help you today?','small_talk','2024-07-25','2025-09-26 16:54:45','2025-09-26 16:54:45'),(113,'68a01f412773c','user','get_schedule_today','get_schedule_today','2024-07-30','2025-09-26 16:56:19','2025-09-26 16:56:19'),(114,'68a01f412773c','bot','No records found for 68a01f412773c.','get_schedule_today','2024-07-30','2025-09-26 16:56:19','2025-09-26 16:56:19'),(115,'68a01f412773c','user','my leave balance','get_leave_balance','2025-09-26','2025-09-26 16:56:25','2025-09-26 16:56:25'),(116,'68a01f412773c','bot','68a01f412773c: {\"id\":\"19\",\"leave_type_id\":\"9\",\"total_days\":\"5.00\",\"used_days\":\"0.00\",\"created_at\":\"2025-09-06 20:50:15\",\"updated_at\":\"2025-09-06 20:50:15\"}\n68a01f412773c: {\"id\":\"20\",\"leave_type_id\":\"1\",\"total_days\":\"5.00\",\"used_days\":\"0.00\",\"created_at\":\"2025-09-06 20:50:15\",\"updated_at\":\"2025-09-06 20:50:15\"}\n68a01f412773c: {\"id\":\"23\",\"leave_type_id\":\"2\",\"total_days\":\"5.00\",\"used_days\":\"0.00\",\"created_at\":\"2025-09-06 20:50:15\",\"updated_at\":\"2025-09-06 20:50:15\"}\n68a01f412773c: {\"id\":\"34\",\"leave_type_id\":\"6\",\"total_days\":\"20.00\",\"used_days\":\"0.00\",\"created_at\":\"2025-09-12 18:21:02\",\"updated_at\":\"2025-09-24 16:49:05\"}','get_leave_balance','2025-09-26','2025-09-26 16:56:25','2025-09-26 16:56:25'),(117,'68a01f412773c','user','anomalies','get_anomalies','2024-01-23','2025-09-26 16:56:45','2025-09-26 16:56:45'),(118,'68a01f412773c','bot','No records found for 68a01f412773c.','get_anomalies','2024-01-23','2025-09-26 16:56:45','2025-09-26 16:56:45'),(119,'68a01f412773c','user','my shift tommorow','get_schedule_today','2024-07-26','2025-09-26 16:56:54','2025-09-26 16:56:54'),(120,'68a01f412773c','bot','No records found for 68a01f412773c.','get_schedule_today','2024-07-26','2025-09-26 16:56:54','2025-09-26 16:56:54'),(121,'68a01f412773c','user','get_attendance on 2025-09-25','get_attendance','2025-09-25','2025-09-26 16:57:07','2025-09-26 16:57:07'),(122,'68a01f412773c','bot','No records found for 68a01f412773c.','get_attendance','2025-09-25','2025-09-26 16:57:07','2025-09-26 16:57:07'),(123,'68a01f412773c','user','suggest movie','small_talk','2024-01-29','2025-09-26 17:00:52','2025-09-26 17:00:52'),(124,'68a01f412773c','bot','Okay! To suggest a movie, I need a little more information. What are you in the mood for? Tell me:\n\n*   **What genre are you interested in?** (Comedy, Action, Drama, Sci-Fi, Horror, Romance, Documentary, Animated, etc.)\n*   **Do you have any specific actors or directors you like?**\n*   **Is there a particular theme or subject you\'re interested in?**\n*   **Do you prefer something new or an older classic?**\n\nOnce I have a better idea of what you\'re looking for, I can give you a tailored recommendation!\n','small_talk','2024-01-29','2025-09-26 17:00:55','2025-09-26 17:00:55'),(125,'68a01f412773c','user','get_schedule_today','get_schedule_today','2024-05-17','2025-09-26 17:01:15','2025-09-26 17:01:15'),(126,'68a01f412773c','bot','No schedule found for Juan Dela Cruz today.','get_schedule_today','2024-05-17','2025-09-26 17:01:15','2025-09-26 17:01:15'),(127,'68a01f412773c','user','get_attendance on 2025-09-25','get_attendance','2025-09-25','2025-09-26 17:01:24','2025-09-26 17:01:24'),(128,'68a01f412773c','bot','Juan Dela Cruz worked 5 hrs  on 2025-09-25. (Clock-in: 2025-09-25 00:33:00, Clock-out: 2025-09-25 05:33:00)','get_attendance','2025-09-25','2025-09-26 17:01:24','2025-09-26 17:01:24'),(129,'68a01f412773c','user','get_schedule_today','get_schedule_today','2024-01-24','2025-09-26 17:28:19','2025-09-26 17:28:19'),(130,'68a01f412773c','bot','No schedule found for Juan Dela Cruz today.','get_schedule_today','2024-01-24','2025-09-26 17:28:19','2025-09-26 17:28:19'),(131,'68a01f412773c','user','get_attendance on 2025-09-25','get_attendance','2025-09-25','2025-09-26 17:28:32','2025-09-26 17:28:32'),(132,'68a01f412773c','bot','Juan Dela Cruz worked 5 hrs  on 2025-09-25. (Clock-in: 2025-09-25 00:33:00, Clock-out: 2025-09-25 05:33:00)','get_attendance','2025-09-25','2025-09-26 17:28:33','2025-09-26 17:28:33'),(133,'68a01f412773c','user','leave balance','get_leave_balance','2024-01-24','2025-09-26 17:28:39','2025-09-26 17:28:39'),(134,'68a01f412773c','bot','Juan Dela Cruz\'s Leave Balances:\n\nBereavement Leave - Remaining: 20, Total: 20, Used: 0\nService Incentive Leave - Remaining: 5, Total: 5, Used: 0\nSick Leave - Remaining: 5, Total: 5, Used: 0\nVacation Leave - Remaining: 5, Total: 5, Used: 0\n','get_leave_balance','2024-01-24','2025-09-26 17:28:39','2025-09-26 17:28:39'),(135,'68a01f412773c','user','my anomalies','get_anomalies','2024-01-01','2025-09-26 17:30:34','2025-09-26 17:30:34'),(136,'68a01f412773c','bot','No anomalies found for 68a01f412773c on 2024-01-01.','get_anomalies','2024-01-01','2025-09-26 17:30:34','2025-09-26 17:30:34'),(137,'68a01f412773c','user','my anomalies','get_anomalies','2024-07-30','2025-09-26 17:31:36','2025-09-26 17:31:36'),(138,'68a01f412773c','bot','Anomaly #14 on 2025-09-25: Missing Break - Juan Dela Cruz, an HR admin, clocked in at midnight and out at 5 AM on September 25th, 2025.  The system notes that he didn\'t take a break, which is flagged as an anomaly.\n','get_anomalies','2024-07-30','2025-09-26 17:31:36','2025-09-26 17:31:36'),(139,'68a01f412773c','user','my timesheets','get_timesheet','2024-10-26','2025-09-26 17:35:11','2025-09-26 17:35:11'),(140,'68a01f412773c','bot','No timesheet records found for 68a01f412773c.','get_timesheet','2024-10-26','2025-09-26 17:35:11','2025-09-26 17:35:11'),(141,'68a01f412773c','user','Display my timesheet history','get_timesheet','2024-07-17','2025-09-26 17:35:49','2025-09-26 17:35:49'),(142,'68a01f412773c','bot','No timesheet records found for 68a01f412773c.','get_timesheet','2024-07-17','2025-09-26 17:35:49','2025-09-26 17:35:49'),(143,'68a01f412773c','user','Display my timesheet history','get_timesheet','2024-02-28','2025-09-26 17:37:06','2025-09-26 17:37:06'),(144,'68a01f412773c','bot','No timesheet records found for 68a01f412773c.','get_timesheet','2024-02-28','2025-09-26 17:37:06','2025-09-26 17:37:06'),(145,'68a01f412773c','user','Display my timesheet history','get_timesheet','2024-01-24','2025-09-26 17:38:35','2025-09-26 17:38:35'),(146,'68a01f412773c','bot','No timesheet records found for 68a01f412773c.','get_timesheet','2024-01-24','2025-09-26 17:38:35','2025-09-26 17:38:35'),(147,'68a01f412773c','user','Display my timesheet history','get_timesheet','2024-02-29','2025-09-26 17:40:47','2025-09-26 17:40:47'),(148,'68a01f412773c','bot','No timesheet records found for 68a01f412773c.','get_timesheet','2024-02-29','2025-09-26 17:40:47','2025-09-26 17:40:47'),(149,'68a01f412773c','user','Display my timesheet history','get_timesheet','2024-01-30','2025-09-26 17:41:26','2025-09-26 17:41:26'),(150,'68a01f412773c','bot','No timesheet records found for 68a01f412773c.','get_timesheet','2024-01-30','2025-09-26 17:41:26','2025-09-26 17:41:26'),(151,'68a01f412773c','user','my timesheet','get_timesheet','2024-07-29','2025-09-26 17:41:33','2025-09-26 17:41:33'),(152,'68a01f412773c','bot','No timesheet records found for 68a01f412773c.','get_timesheet','2024-07-29','2025-09-26 17:41:33','2025-09-26 17:41:33'),(153,'68a01f412773c','user','Display all timesheets','get_timesheet','2024-01-26','2025-09-26 17:42:25','2025-09-26 17:42:25'),(154,'68a01f412773c','bot','No timesheet records found for 68a01f412773c.','get_timesheet','2024-01-26','2025-09-26 17:42:25','2025-09-26 17:42:25'),(155,'68a01f412773c','user','my timesheets','get_timesheet','2024-07-26','2025-09-26 17:45:35','2025-09-26 17:45:35'),(156,'68a01f412773c','bot','Timesheet #1db33a38-9a26-11f0-b0bf-d63e92cd2848 (2025-09-25 to 2025-09-25): Total Hours: 5.00, Break Hours: 0.00, Overtime: 0.00, Undertime: 0.00, Late Minutes: 0, Break Violations: 0, Status: Pending\nTimesheet #530350a0-9874-11f0-b0bf-d63e92cd2848 (2025-09-23 to 2025-09-23): Total Hours: 7.00, Break Hours: 0.00, Overtime: 0.00, Undertime: 0.00, Late Minutes: 0, Break Violations: 0, Status: Approved\nTimesheet #c5dee888-991d-11f0-b0bf-d63e92cd2848 (2025-09-24 to 2025-09-24): Total Hours: 0.02, Break Hours: 0.00, Overtime: 0.00, Undertime: 0.00, Late Minutes: 0, Break Violations: 0, Status: Pending','get_timesheet','2024-07-26','2025-09-26 17:45:35','2025-09-26 17:45:35'),(157,'68a01f412773c','user','Display my timesheet history','get_timesheet','2025-09-26','2025-09-26 17:52:11','2025-09-26 17:52:11'),(158,'68a01f412773c','bot','Timesheet #1db33a38-9a26-11f0-b0bf-d63e92cd2848 (2025-09-25 to 2025-09-25): Total Hours: 5.00, Break Hours: 0.00, Overtime: 0.00, Undertime: 0.00, Late Minutes: 0, Break Violations: 0, Status: Pending\nTimesheet #530350a0-9874-11f0-b0bf-d63e92cd2848 (2025-09-23 to 2025-09-23): Total Hours: 7.00, Break Hours: 0.00, Overtime: 0.00, Undertime: 0.00, Late Minutes: 0, Break Violations: 0, Status: Approved\nTimesheet #c5dee888-991d-11f0-b0bf-d63e92cd2848 (2025-09-24 to 2025-09-24): Total Hours: 0.02, Break Hours: 0.00, Overtime: 0.00, Undertime: 0.00, Late Minutes: 0, Break Violations: 0, Status: Pending','get_timesheet','2025-09-26','2025-09-26 17:52:11','2025-09-26 17:52:11'),(159,'68a01f412773c','user','Display my timesheet history','get_timesheet','2024-07-30','2025-09-26 17:53:22','2025-09-26 17:53:22'),(160,'68a01f412773c','bot','Hello Juan Dela Cruz! Here is your timesheet history:\n\n🗓️ Period: 2025-09-25 to 2025-09-25\n⏱️ Total Hours: 5.00 | Break: 0.00 | Overtime: 0.00\n⚠️ Undertime: 0.00 | Late Minutes: 0 | Break Violations: 0\n📄 Status: Pending\n\n🗓️ Period: 2025-09-23 to 2025-09-23\n⏱️ Total Hours: 7.00 | Break: 0.00 | Overtime: 0.00\n⚠️ Undertime: 0.00 | Late Minutes: 0 | Break Violations: 0\n📄 Status: Approved\n\n🗓️ Period: 2025-09-24 to 2025-09-24\n⏱️ Total Hours: 0.02 | Break: 0.00 | Overtime: 0.00\n⚠️ Undertime: 0.00 | Late Minutes: 0 | Break Violations: 0\n📄 Status: Pending','get_timesheet','2024-07-30','2025-09-26 17:53:22','2025-09-26 17:53:22'),(161,'68a01f412773c','user','my leave balance','get_leave_balance','2025-09-26','2025-09-26 17:55:23','2025-09-26 17:55:23'),(162,'68a01f412773c','bot','Juan Dela Cruz\'s Leave Balances:\n\nBereavement Leave - Remaining: 20, Total: 20, Used: 0\nService Incentive Leave - Remaining: 5, Total: 5, Used: 0\nSick Leave - Remaining: 5, Total: 5, Used: 0\nVacation Leave - Remaining: 5, Total: 5, Used: 0\n','get_leave_balance','2025-09-26','2025-09-26 17:55:23','2025-09-26 17:55:23'),(163,'68a01f412773c','user','get_schedule_today','get_schedule_today','2024-01-29','2025-09-26 17:55:49','2025-09-26 17:55:49'),(164,'68a01f412773c','bot','No schedule found for 68a01f412773c today.','get_schedule_today','2024-01-29','2025-09-26 17:55:49','2025-09-26 17:55:49'),(165,'68a01f412773c','user','get_attendance on 2025-09-25','get_attendance','2025-09-25','2025-09-26 17:55:56','2025-09-26 17:55:56'),(166,'68a01f412773c','bot','Juan Dela Cruz worked 5 hrs  on 2025-09-25. (Clock-in: 2025-09-25 00:33:00, Clock-out: 2025-09-25 05:33:00)','get_attendance','2025-09-25','2025-09-26 17:55:56','2025-09-26 17:55:56'),(167,'68a01f412773c','user','my leave balance','get_leave_balance','2024-07-28','2025-09-26 17:55:59','2025-09-26 17:55:59'),(168,'68a01f412773c','bot','Juan Dela Cruz\'s Leave Balances:\n\nBereavement Leave - Remaining: 20, Total: 20, Used: 0\nService Incentive Leave - Remaining: 5, Total: 5, Used: 0\nSick Leave - Remaining: 5, Total: 5, Used: 0\nVacation Leave - Remaining: 5, Total: 5, Used: 0\n','get_leave_balance','2024-07-28','2025-09-26 17:55:59','2025-09-26 17:55:59'),(169,'68a01f412773c','user','my timesheets','get_timesheet','2024-01-26','2025-09-26 17:56:25','2025-09-26 17:56:25'),(170,'68a01f412773c','bot','Timesheet #1db33a38-9a26-11f0-b0bf-d63e92cd2848 (2025-09-25 to 2025-09-25): Total Hours: 5.00, Break Hours: 0.00, Overtime: 0.00, Undertime: 0.00, Late Minutes: 0, Break Violations: 0, Status: Pending\nTimesheet #530350a0-9874-11f0-b0bf-d63e92cd2848 (2025-09-23 to 2025-09-23): Total Hours: 7.00, Break Hours: 0.00, Overtime: 0.00, Undertime: 0.00, Late Minutes: 0, Break Violations: 0, Status: Approved\nTimesheet #c5dee888-991d-11f0-b0bf-d63e92cd2848 (2025-09-24 to 2025-09-24): Total Hours: 0.02, Break Hours: 0.00, Overtime: 0.00, Undertime: 0.00, Late Minutes: 0, Break Violations: 0, Status: Pending','get_timesheet','2024-01-26','2025-09-26 17:56:25','2025-09-26 17:56:25'),(171,'68a877cec2226','user','get_schedule_today','get_schedule_today','2024-01-22','2025-09-28 09:55:18','2025-09-28 09:55:18'),(172,'68a877cec2226','bot','No schedule found for 68a877cec2226 today.','get_schedule_today','2024-01-22','2025-09-28 09:55:18','2025-09-28 09:55:18'),(173,'68a020d1553ff','user','get_schedule_today','get_schedule_today','2024-07-24','2025-10-06 11:54:01','2025-10-06 11:54:01'),(174,'68a020d1553ff','bot','No schedule found for 68a020d1553ff today.','get_schedule_today','2024-07-24','2025-10-06 11:54:01','2025-10-06 11:54:01'),(175,'68a020d1553ff','user','my leave balance in Leave Without Pay','get_leave_balance','2024-01-24','2025-10-06 11:54:16','2025-10-06 11:54:16'),(176,'68a020d1553ff','bot','Pedro Santos\'s Leave Balances:\n\nNo leave balance records available.\n','get_leave_balance','2024-01-24','2025-10-06 11:54:16','2025-10-06 11:54:16'),(177,'68a020d1553ff','user','get_attendance on 2025-10-06','get_attendance','2025-10-06','2025-10-06 11:54:31','2025-10-06 11:54:31'),(178,'68a020d1553ff','bot','No attendance record found for 68a020d1553ff on 2025-10-06.','get_attendance','2025-10-06','2025-10-06 11:54:31','2025-10-06 11:54:31'),(179,'68a01f412773c','user','how many leave balance i have','get_leave_balance','2024-01-01','2025-10-06 12:05:21','2025-10-06 12:05:21'),(180,'68a01f412773c','bot','Juan Dela Cruz\'s Leave Balances:\n\nBereavement Leave - Remaining: 20, Total: 20, Used: 0\nService Incentive Leave - Remaining: 5, Total: 5, Used: 0\nSick Leave - Remaining: 5, Total: 5, Used: 0\nVacation Leave - Remaining: 5, Total: 5, Used: 0\n','get_leave_balance','2024-01-01','2025-10-06 12:05:21','2025-10-06 12:05:21'),(181,'68a01f412773c','user','get_schedule_today','get_schedule_today','2024-01-24','2025-10-06 12:28:34','2025-10-06 12:28:34'),(182,'68a01f412773c','bot','Juan Dela Cruz has shift B - AFTERNOON (15:00:00 - 23:00:00) today. Status: scheduled. Notes: No notes','get_schedule_today','2024-01-24','2025-10-06 12:28:34','2025-10-06 12:28:34'),(183,'68a01f412773c','user','get_schedule_today','get_schedule_today','2024-02-29','2025-10-12 14:47:20','2025-10-12 14:47:20'),(184,'68a01f412773c','bot','No schedule found for 68a01f412773c today.','get_schedule_today','2024-02-29','2025-10-12 14:47:20','2025-10-12 14:47:20');
/*!40000 ALTER TABLE `chat_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `claim_attachments`
--

DROP TABLE IF EXISTS `claim_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `claim_attachments` (
  `attachment_id` varchar(64) NOT NULL,
  `claim_id` varchar(64) NOT NULL,
  `file_name` varchar(255) DEFAULT NULL,
  `file_type` varchar(50) DEFAULT NULL,
  `file_size` bigint(20) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `date_added` datetime DEFAULT NULL,
  `added_by` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`attachment_id`),
  KEY `claim_id` (`claim_id`),
  CONSTRAINT `claim_attachments_ibfk_1` FOREIGN KEY (`claim_id`) REFERENCES `claims` (`claim_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `claim_attachments`
--

LOCK TABLES `claim_attachments` WRITE;
/*!40000 ALTER TABLE `claim_attachments` DISABLE KEYS */;
INSERT INTO `claim_attachments` VALUES ('592f2cf8-a664-11f0-b0bf-d63e92cd2848','claim_68e9eca913bd2','samplereciept.png','image/png',36079,'','claims/uploads/1760161037_samplereciept.png','2025-10-11 13:37:17','68a01f412773c'),('84096758-a51b-11f0-b0bf-d63e92cd2848','claim_68e7660c98ee0','Screenshot 2025-10-09 at 8.54.27 PM.png','image/png',375388,'','claims/uploads/1760019804_Screenshot_2025-10-09_at_8.54.27___PM.png','2025-10-09 22:23:24','68a01f412773c'),('9ae96644-a51b-11f0-b0bf-d63e92cd2848','claim_68e7660c98ee0','Screenshot 2025-10-09 at 8.54.27 PM.png','image/png',375388,'','claims/uploads/1760019843_Screenshot_2025-10-09_at_8.54.27___PM.png','2025-10-09 22:24:03','68a01f412773c'),('a3c57fda-a4e6-11f0-b0bf-d63e92cd2848','claim_68e76c9d4fbe2','Screenshot 2025-10-07 at 8.33.45 PM.png','image/png',1042134,'4 04','claims/uploads/1759997094_Screenshot_2025-10-07_at_8.33.45___PM.png','2025-10-09 16:04:54','68a01f412773c'),('att_68e76636daedf','claim_68e7660c98ee0','Screenshot 2025-10-02 at 4.18.56 PM.png','image/png',555582,'hi',NULL,NULL,'68a01f412773c'),('att_68e76aafeb0cb','claim_68e76a6287109','Screenshot 2025-10-02 at 7.24.55 PM.png','image/png',892364,'good',NULL,NULL,'68a01f412773c'),('d235d5cc-a4e6-11f0-b0bf-d63e92cd2848','claim_68e76c9d4fbe2','Screenshot 2025-10-07 at 8.33.45 PM.png','image/png',1042134,'4 04','claims/uploads/1759997172_Screenshot_2025-10-07_at_8.33.45___PM.png','2025-10-09 16:06:12','68a01f412773c'),('ecc61c12-a662-11f0-b0bf-d63e92cd2848','claim_68e9ea07c68c0','samplereciept.png','image/png',36079,'','claims/uploads/1760160425_samplereciept.png','2025-10-11 13:27:05','68a01f412773c');
/*!40000 ALTER TABLE `claim_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `claim_comments`
--

DROP TABLE IF EXISTS `claim_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `claim_comments` (
  `comment_id` char(36) NOT NULL,
  `claim_id` char(36) NOT NULL,
  `employee_id` char(36) DEFAULT NULL,
  `comment_text` text NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`comment_id`),
  KEY `fk_comment_claim` (`claim_id`),
  CONSTRAINT `fk_comment_claim` FOREIGN KEY (`claim_id`) REFERENCES `claims` (`claim_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `claim_comments`
--

LOCK TABLES `claim_comments` WRITE;
/*!40000 ALTER TABLE `claim_comments` DISABLE KEYS */;
/*!40000 ALTER TABLE `claim_comments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `claim_event_types`
--

DROP TABLE IF EXISTS `claim_event_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `claim_event_types` (
  `event_type_id` char(36) NOT NULL,
  `event_name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`event_type_id`),
  UNIQUE KEY `event_name` (`event_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `claim_event_types`
--

LOCK TABLES `claim_event_types` WRITE;
/*!40000 ALTER TABLE `claim_event_types` DISABLE KEYS */;
INSERT INTO `claim_event_types` VALUES ('cc74251e-a4df-11f0-b0bf-d63e92cd2848','Medical Reimbursement','Medical-related claims',1,'2025-10-09 15:15:56'),('cc742d16-a4df-11f0-b0bf-d63e92cd2848','Travel Allowance','Transportation, lodging, etc.',1,'2025-10-09 15:15:56'),('cc742d84-a4df-11f0-b0bf-d63e92cd2848','Meal Reimbursement','Meal expenses during work activities',1,'2025-10-09 15:15:56'),('cc742dc0-a4df-11f0-b0bf-d63e92cd2848','Training Expense','Training or seminar expenses',1,'2025-10-09 15:15:56'),('cc742de8-a4df-11f0-b0bf-d63e92cd2848','Colts Hand Meeting','Internal meeting claim',1,'2025-10-09 15:15:56');
/*!40000 ALTER TABLE `claim_event_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `claim_expense_types`
--

DROP TABLE IF EXISTS `claim_expense_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `claim_expense_types` (
  `expense_type_id` char(36) NOT NULL,
  `expense_name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`expense_type_id`),
  UNIQUE KEY `expense_name` (`expense_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `claim_expense_types`
--

LOCK TABLES `claim_expense_types` WRITE;
/*!40000 ALTER TABLE `claim_expense_types` DISABLE KEYS */;
INSERT INTO `claim_expense_types` VALUES ('cc753652-a4df-11f0-b0bf-d63e92cd2848','Accommodation','Hotel or lodging',1,'2025-10-09 15:15:56'),('cc753dd2-a4df-11f0-b0bf-d63e92cd2848','Fuel Allowance','Fuel or transportation',1,'2025-10-09 15:15:56'),('cc753e22-a4df-11f0-b0bf-d63e92cd2848','Planned Surgery','Medical operation reimbursement',1,'2025-10-09 15:15:56'),('cc753e54-a4df-11f0-b0bf-d63e92cd2848','Transport','Public transport fare',1,'2025-10-09 15:15:56');
/*!40000 ALTER TABLE `claim_expense_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `claim_expenses`
--

DROP TABLE IF EXISTS `claim_expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `claim_expenses` (
  `expense_id` char(36) NOT NULL,
  `claim_id` char(36) NOT NULL,
  `expense_type_id` char(36) DEFAULT NULL,
  `expense_date` date NOT NULL,
  `note` text DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`expense_id`),
  KEY `fk_expense_claim` (`claim_id`),
  KEY `fk_expense_type` (`expense_type_id`),
  CONSTRAINT `fk_expense_claim` FOREIGN KEY (`claim_id`) REFERENCES `claims` (`claim_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_expense_type` FOREIGN KEY (`expense_type_id`) REFERENCES `claim_expense_types` (`expense_type_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `claim_expenses`
--

LOCK TABLES `claim_expenses` WRITE;
/*!40000 ALTER TABLE `claim_expenses` DISABLE KEYS */;
INSERT INTO `claim_expenses` VALUES ('exp_68e7661cf0de3','claim_68e7660c98ee0','cc753652-a4df-11f0-b0bf-d63e92cd2848','2025-10-08','ok',5000.00,'2025-10-09 15:37:00','2025-10-09 15:37:00'),('exp_68e7681706f3a','claim_68e7680e9e1b0','cc753dd2-a4df-11f0-b0bf-d63e92cd2848','2025-10-14','ok',500.00,'2025-10-09 15:45:27','2025-10-09 15:45:27'),('exp_68e7682eaac89','claim_68e7680e9e1b0','cc753dd2-a4df-11f0-b0bf-d63e92cd2848','2025-10-14','ok',500.00,'2025-10-09 15:45:50','2025-10-09 15:45:50'),('exp_68e768341a389','claim_68e7680e9e1b0','cc753dd2-a4df-11f0-b0bf-d63e92cd2848','2025-10-14','ok',500.00,'2025-10-09 15:45:56','2025-10-09 15:45:56'),('exp_68e7684ad9320','claim_68e7684026d41','cc753e22-a4df-11f0-b0bf-d63e92cd2848','2025-10-29','ok',500.00,'2025-10-09 15:46:18','2025-10-09 15:46:18'),('exp_68e7685b7273b','claim_68e7684026d41','cc753dd2-a4df-11f0-b0bf-d63e92cd2848','2025-10-20','ok',500.00,'2025-10-09 15:46:35','2025-10-09 15:46:35'),('exp_68e7c94b6fc88','claim_68e7c938181a8','cc753652-a4df-11f0-b0bf-d63e92cd2848','2025-10-09','ok',590.00,'2025-10-09 22:40:11','2025-10-09 22:40:11'),('exp_68e9ea6cce7bc','claim_68e9ea07c68c0','cc753652-a4df-11f0-b0bf-d63e92cd2848','2025-08-18','',65.00,'2025-10-11 13:26:04','2025-10-11 13:26:04'),('exp_68e9ed0440109','claim_68e9eca913bd2','cc753dd2-a4df-11f0-b0bf-d63e92cd2848','2025-10-17','fuel',566.00,'2025-10-11 13:37:08','2025-10-11 13:37:08'),('exp_68e9ed1e4fba7','claim_68e9eca913bd2','cc753e54-a4df-11f0-b0bf-d63e92cd2848','2025-10-21','ok',56.00,'2025-10-11 13:37:34','2025-10-11 13:37:34');
/*!40000 ALTER TABLE `claim_expenses` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_claim_expense_insert
AFTER INSERT ON claim_expenses
FOR EACH ROW
BEGIN
    UPDATE claims
    SET total_amount = (
        SELECT IFNULL(SUM(amount), 0)
        FROM claim_expenses
        WHERE claim_id = NEW.claim_id
    )
    WHERE claim_id = NEW.claim_id;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_claim_expense_update
AFTER UPDATE ON claim_expenses
FOR EACH ROW
BEGIN
    UPDATE claims
    SET total_amount = (
        SELECT IFNULL(SUM(amount), 0)
        FROM claim_expenses
        WHERE claim_id = NEW.claim_id
    )
    WHERE claim_id = NEW.claim_id;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_claim_expense_delete
AFTER DELETE ON claim_expenses
FOR EACH ROW
BEGIN
    UPDATE claims
    SET total_amount = (
        SELECT IFNULL(SUM(amount), 0)
        FROM claim_expenses
        WHERE claim_id = OLD.claim_id
    )
    WHERE claim_id = OLD.claim_id;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `claims`
--

DROP TABLE IF EXISTS `claims`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `claims` (
  `claim_id` char(36) NOT NULL,
  `employee_id` char(36) NOT NULL,
  `reference_id` varchar(32) NOT NULL,
  `event_type_id` char(36) DEFAULT NULL,
  `status` enum('Initiated','Submitted','Approved','Rejected','Paid','Cancelled') DEFAULT 'Initiated',
  `currency_code` char(3) DEFAULT 'PHP',
  `remarks` text DEFAULT NULL,
  `total_amount` decimal(12,2) DEFAULT 0.00,
  `cancelled_by` char(36) DEFAULT NULL,
  `cancelled_reason` text DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`claim_id`),
  UNIQUE KEY `reference_id` (`reference_id`),
  KEY `fk_claim_event_type` (`event_type_id`),
  KEY `fk_claim_currency` (`currency_code`),
  KEY `fk_claim_employee` (`employee_id`),
  KEY `fk_claim_cancelled_by` (`cancelled_by`),
  CONSTRAINT `fk_claim_cancelled_by` FOREIGN KEY (`cancelled_by`) REFERENCES `hr3_employeedbhr3`.`employees` (`employee_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_claim_currency` FOREIGN KEY (`currency_code`) REFERENCES `currencies` (`currency_code`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_claim_employee` FOREIGN KEY (`employee_id`) REFERENCES `hr3_employeedbhr3`.`employees` (`employee_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_claim_event_type` FOREIGN KEY (`event_type_id`) REFERENCES `claim_event_types` (`event_type_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `claims`
--

LOCK TABLES `claims` WRITE;
/*!40000 ALTER TABLE `claims` DISABLE KEYS */;
INSERT INTO `claims` VALUES ('claim_68e7660c98ee0','68a01f412773c','20251009093644','cc742d84-a4df-11f0-b0bf-d63e92cd2848','Cancelled','EUR','wow',5000.00,'68a01f412773c','','2025-10-09 17:56:53','2025-10-09 15:36:44','2025-10-09 18:00:27'),('claim_68e7670d75a6e','68a01f412773c','20251009094101','cc742de8-a4df-11f0-b0bf-d63e92cd2848','Cancelled','PHP','ok',0.00,'68a01f412773c','ok not ','2025-10-09 17:43:20','2025-10-09 15:41:01','2025-10-09 17:43:20'),('claim_68e7672738a46','68a01f412773c','20251009094127','cc742de8-a4df-11f0-b0bf-d63e92cd2848','Approved','PHP','ok',0.00,NULL,NULL,NULL,'2025-10-09 15:41:27','2025-10-09 18:02:23'),('claim_68e7673eb524c','68a01f412773c','20251009094150','cc742de8-a4df-11f0-b0bf-d63e92cd2848','Rejected','PHP','ok',0.00,'68a01f412773c','Declined by admin','2025-10-09 18:03:08','2025-10-09 15:41:50','2025-10-09 18:05:09'),('claim_68e7680e9e1b0','68a01f412773c','20251009094518','cc742d16-a4df-11f0-b0bf-d63e92cd2848','Cancelled','EUR','ok',1500.00,'68a01f412773c','wala lng','2025-10-11 16:23:45','2025-10-09 15:45:18','2025-10-11 16:23:45'),('claim_68e7684026d41','68a01f412773c','20251009094608','cc742d16-a4df-11f0-b0bf-d63e92cd2848','Cancelled','AFN','ok',1000.00,'68a01f412773c','try lng po\r\n','2025-10-09 17:59:58','2025-10-09 15:46:08','2025-10-09 17:59:58'),('claim_68e769c35fe82','68a01f412773c','20251009095235','cc742d16-a4df-11f0-b0bf-d63e92cd2848','Rejected','CAD','hi',0.00,'68a01f412773c','Declined by admin',NULL,'2025-10-09 15:52:35','2025-10-11 17:37:37'),('claim_68e76a6287109','68a01f412773c','20251009095514','cc742d16-a4df-11f0-b0bf-d63e92cd2848','Initiated','CAD','hi',0.00,NULL,NULL,NULL,'2025-10-09 15:55:14','2025-10-09 15:55:14'),('claim_68e76befba9ba','68a01f412773c','20251009100151','cc742d16-a4df-11f0-b0bf-d63e92cd2848','Initiated','EUR','ok',0.00,NULL,NULL,NULL,'2025-10-09 16:01:51','2025-10-09 16:01:51'),('claim_68e76c5f1acac','68a01f412773c','20251009100343','cc742dc0-a4df-11f0-b0bf-d63e92cd2848','Initiated','EUR','ok',0.00,NULL,NULL,NULL,'2025-10-09 16:03:43','2025-10-09 16:03:43'),('claim_68e76c7c9eced','68a01f412773c','20251009100412','cc742dc0-a4df-11f0-b0bf-d63e92cd2848','Initiated','EUR','ok',0.00,NULL,NULL,NULL,'2025-10-09 16:04:12','2025-10-09 16:04:12'),('claim_68e76c9d4fbe2','68a01f412773c','20251009100445','cc742dc0-a4df-11f0-b0bf-d63e92cd2848','Initiated','EUR','ok',0.00,NULL,NULL,NULL,'2025-10-09 16:04:45','2025-10-09 16:04:45'),('claim_68e7717f4806f','68a01f412773c','20251009102535','cc742d84-a4df-11f0-b0bf-d63e92cd2848','Initiated','PHP','ok',0.00,NULL,NULL,NULL,'2025-10-09 16:25:35','2025-10-09 16:25:35'),('claim_68e7718e501c5','68a01f412773c','20251009102550','cc742de8-a4df-11f0-b0bf-d63e92cd2848','Initiated','PHP','ok',0.00,NULL,NULL,NULL,'2025-10-09 16:25:50','2025-10-09 16:25:50'),('claim_68e7724486de1','68a01f412773c','20251009102852','cc742d16-a4df-11f0-b0bf-d63e92cd2848','Initiated','EUR','ok',0.00,NULL,NULL,NULL,'2025-10-09 16:28:52','2025-10-09 16:28:52'),('claim_68e77375d518e','68b8078622457','20251009103357','cc742d16-a4df-11f0-b0bf-d63e92cd2848','Initiated','EUR','ok',0.00,NULL,NULL,NULL,'2025-10-09 16:33:57','2025-10-09 16:33:57'),('claim_68e77388c6d89','68b8078622457','20251009103416','cc742d84-a4df-11f0-b0bf-d63e92cd2848','Initiated','EUR','ok',0.00,NULL,NULL,NULL,'2025-10-09 16:34:16','2025-10-09 16:34:16'),('claim_68e7743c1de8e','68b8078622457','20251009103716','cc742d84-a4df-11f0-b0bf-d63e92cd2848','Initiated','EUR','ok',0.00,NULL,NULL,NULL,'2025-10-09 16:37:16','2025-10-09 16:37:16'),('claim_68e774597839d','68a020d1553ff','20251009103745','cc742d84-a4df-11f0-b0bf-d63e92cd2848','Initiated','CAD','4 37\r\n',0.00,NULL,NULL,NULL,'2025-10-09 16:37:45','2025-10-09 16:37:45'),('claim_68e7c938181a8','68a877cec2226','20251009163952','cc74251e-a4df-11f0-b0bf-d63e92cd2848','Initiated','CAD','ok\r\n',590.00,NULL,NULL,NULL,'2025-10-09 22:39:52','2025-10-09 22:40:11'),('claim_68e9ea07c68c0','68a01f412773c','20251011072423','cc742dc0-a4df-11f0-b0bf-d63e92cd2848','Initiated','USD','ok\r\n',65.00,NULL,NULL,NULL,'2025-10-11 13:24:23','2025-10-11 13:26:04'),('claim_68e9eb439eb98','68a01f412773c','20251011072939','cc742d16-a4df-11f0-b0bf-d63e92cd2848','Initiated','PHP','o',0.00,NULL,NULL,NULL,'2025-10-11 13:29:39','2025-10-11 13:29:39'),('claim_68e9eca913bd2','68a01f412773c','20251011073537','cc74251e-a4df-11f0-b0bf-d63e92cd2848','Initiated','CAD','ok',622.00,NULL,NULL,NULL,'2025-10-11 13:35:37','2025-10-11 13:37:34'),('claim_68ea048ca1a47','68b8078622457','20251011091732','cc742dc0-a4df-11f0-b0bf-d63e92cd2848','Initiated','EUR','j',0.00,NULL,NULL,NULL,'2025-10-11 15:17:32','2025-10-11 15:17:32'),('claim_68ea051d9e6da','68a01f412773c','20251011091957','cc742de8-a4df-11f0-b0bf-d63e92cd2848','Initiated','USD','uu\r\n',0.00,NULL,NULL,NULL,'2025-10-11 15:19:57','2025-10-11 15:19:57'),('claim_68ea26121d55f','68aa92346fc12','20251011114034','cc742de8-a4df-11f0-b0bf-d63e92cd2848','Initiated','PHP','ok',0.00,NULL,NULL,NULL,'2025-10-11 17:40:34','2025-10-11 17:40:34'),('claim_68ebc1e1d4735','68a01f412773c','20251012165737','cc742d84-a4df-11f0-b0bf-d63e92cd2848','Initiated','PHP','ok',0.00,NULL,NULL,NULL,'2025-10-12 22:57:37','2025-10-12 22:57:37');
/*!40000 ALTER TABLE `claims` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `currencies`
--

DROP TABLE IF EXISTS `currencies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `currencies` (
  `currency_code` char(3) NOT NULL,
  `currency_name` varchar(100) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`currency_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `currencies`
--

LOCK TABLES `currencies` WRITE;
/*!40000 ALTER TABLE `currencies` DISABLE KEYS */;
INSERT INTO `currencies` VALUES ('AFN','Afghanistan Afghani',1),('CAD','Canadian Dollar',1),('EUR','Euro',1),('JPY','Japanese Yen',1),('PHP','Philippine Peso',1),('USD','United States Dollar',1);
/*!40000 ALTER TABLE `currencies` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `employee_discord`
--

DROP TABLE IF EXISTS `employee_discord`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employee_discord` (
  `employee_discord_id` char(36) NOT NULL DEFAULT uuid(),
  `employee_id` varchar(100) NOT NULL,
  `discord_id` bigint(20) NOT NULL,
  `username` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`employee_discord_id`),
  UNIQUE KEY `employee_id` (`employee_id`),
  UNIQUE KEY `discord_id` (`discord_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `employee_discord`
--

LOCK TABLES `employee_discord` WRITE;
/*!40000 ALTER TABLE `employee_discord` DISABLE KEYS */;
INSERT INTO `employee_discord` VALUES ('babb80be-962b-11f0-b0bf-d63e92cd2848','68a01f412773c',100000000000000001,'demo.user#0','2025-09-20 22:11:40','2025-09-20 22:11:40');
/*!40000 ALTER TABLE `employee_discord` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `employee_leave_balance`
--

DROP TABLE IF EXISTS `employee_leave_balance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employee_leave_balance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `employee_id` char(36) NOT NULL,
  `leave_type_id` int(11) NOT NULL,
  `total_days` decimal(5,2) NOT NULL DEFAULT 0.00,
  `used_days` decimal(5,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_emp` (`employee_id`),
  KEY `fk_leave_type` (`leave_type_id`),
  CONSTRAINT `fk_emp` FOREIGN KEY (`employee_id`) REFERENCES `hr3_employeedbhr3`.`employees` (`employee_id`),
  CONSTRAINT `fk_leave_type` FOREIGN KEY (`leave_type_id`) REFERENCES `leave_types` (`leave_type_id`)
) ENGINE=InnoDB AUTO_INCREMENT=36 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `employee_leave_balance`
--

LOCK TABLES `employee_leave_balance` WRITE;
/*!40000 ALTER TABLE `employee_leave_balance` DISABLE KEYS */;
INSERT INTO `employee_leave_balance` VALUES (19,'68a01f412773c',9,5.00,0.00,'2025-09-06 12:50:15','2025-09-06 12:50:15'),(20,'68a01f412773c',1,5.00,0.00,'2025-09-06 12:50:15','2025-09-06 12:50:15'),(23,'68a01f412773c',2,5.00,0.00,'2025-09-06 12:50:15','2025-09-06 12:50:15'),(24,'68a877cec2226',10,10.00,4.00,'2025-09-08 08:10:48','2025-09-24 08:16:46'),(25,'68a877cec2226',1,10.00,0.00,'2025-09-08 08:10:48','2025-09-08 08:10:48'),(33,'68a877cec2226',3,10.00,0.00,'2025-09-10 16:19:42','2025-09-10 16:19:42'),(34,'68a01f412773c',6,20.00,0.00,'2025-09-12 10:21:02','2025-09-24 08:49:05'),(35,'68b8078622457',6,30.00,0.00,'2025-10-06 11:54:10','2025-10-06 11:54:10');
/*!40000 ALTER TABLE `employee_leave_balance` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `employee_schedules`
--

DROP TABLE IF EXISTS `employee_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employee_schedules` (
  `schedule_id` char(36) NOT NULL DEFAULT uuid(),
  `employee_id` char(36) NOT NULL,
  `shift_id` char(36) DEFAULT NULL,
  `work_date` date NOT NULL,
  `status` varchar(32) DEFAULT 'scheduled',
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`schedule_id`),
  UNIQUE KEY `unique_schedule` (`employee_id`,`work_date`),
  KEY `shift_id` (`shift_id`),
  CONSTRAINT `employee_schedules_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `hr3_employeedbhr3`.`employees` (`employee_id`) ON DELETE CASCADE,
  CONSTRAINT `employee_schedules_ibfk_2` FOREIGN KEY (`shift_id`) REFERENCES `shifts` (`shift_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `employee_schedules`
--

LOCK TABLES `employee_schedules` WRITE;
/*!40000 ALTER TABLE `employee_schedules` DISABLE KEYS */;
INSERT INTO `employee_schedules` VALUES ('00217838-9709-11f0-b0bf-d63e92cd2848','68a01f412773c','0be72448b1b6611f4a4e02c0fdc19781','2025-09-18','scheduled',NULL,'2025-09-22 00:35:36','2025-09-22 00:35:36'),('20b91e78-962f-11f0-b0bf-d63e92cd2848','68a01f412773c','0be72448b1b6611f4a4e02c0fdc19781','2025-09-19','scheduled',NULL,'2025-09-20 22:36:00','2025-09-20 22:36:32'),('2f7b93ae-90bd-11f0-b0bf-d63e92cd2848','68a01f412773c',NULL,'2025-09-11','scheduled',NULL,'2025-09-14 00:17:46','2025-09-14 00:18:12'),('3b64baec-9964-11f0-b0bf-d63e92cd2848','68a01f412773c','2a24e721acbeaa045c21a652ad9fabfe','2025-09-25','scheduled',NULL,'2025-09-25 00:33:42','2025-09-25 00:33:42'),('4fe24672-a2a8-11f0-b0bf-d63e92cd2848','68a01f412773c','09f318ef09161548754dc8a848a027a7','2025-10-06','scheduled',NULL,'2025-10-06 19:33:42','2025-10-06 19:33:42'),('5518f920-9933-11f0-b0bf-d63e92cd2848','68b8078622457','09f318ef09161548754dc8a848a027a7','2025-09-24','scheduled',NULL,'2025-09-24 18:43:39','2025-09-24 18:43:39'),('5c59560e-986f-11f0-b0bf-d63e92cd2848','68a020d1553ff','09f318ef09161548754dc8a848a027a7','2025-09-23','scheduled',NULL,'2025-09-23 19:20:50','2025-09-23 19:20:50'),('5ef34d42-9528-11f0-b0bf-d63e92cd2848','68a020d1553ff','09f318ef09161548754dc8a848a027a7','2025-09-19','scheduled',NULL,'2025-09-19 15:15:07','2025-09-19 15:15:07'),('600f68d2-9528-11f0-b0bf-d63e92cd2848','68b8078622457','09f318ef09161548754dc8a848a027a7','2025-09-19','scheduled',NULL,'2025-09-19 15:15:09','2025-09-19 15:15:09'),('6152ae16-9528-11f0-b0bf-d63e92cd2848','68a877cec2226','09f318ef09161548754dc8a848a027a7','2025-09-19','scheduled',NULL,'2025-09-19 15:15:11','2025-09-19 15:15:11'),('66695d92-96f3-11f0-b0bf-d63e92cd2848','68a020d1553ff','09f318ef09161548754dc8a848a027a7','2025-09-21','scheduled',NULL,'2025-09-21 22:00:58','2025-09-21 22:00:58'),('695ada6c-9964-11f0-b0bf-d63e92cd2848','68a877cec2226','2a24e721acbeaa045c21a652ad9fabfe','2025-09-25','scheduled',NULL,'2025-09-25 00:34:59','2025-09-25 00:34:59'),('7a243a2c-963b-11f0-b0bf-d63e92cd2848','68a877cec2226','0be72448b1b6611f4a4e02c0fdc19781','2025-09-18','scheduled',NULL,'2025-09-21 00:04:24','2025-09-21 00:04:24'),('7b466c40-963b-11f0-b0bf-d63e92cd2848','68a877cec2226','0be72448b1b6611f4a4e02c0fdc19781','2025-09-21','scheduled',NULL,'2025-09-21 00:04:26','2025-09-21 00:04:26'),('7b90a038-9895-11f0-b0bf-d63e92cd2848','68a877cec2226','2a24e721acbeaa045c21a652ad9fabfe','2025-09-23','scheduled',NULL,'2025-09-23 23:53:43','2025-09-23 23:53:43'),('7eb96694-917b-11f0-b0bf-d63e92cd2848','68a01f412773c','0be72448b1b6611f4a4e02c0fdc19781','2025-09-09','scheduled',NULL,'2025-09-14 23:00:04','2025-09-14 23:00:04'),('8a9cbac4-917b-11f0-b0bf-d63e92cd2848','68a877cec2226','0be72448b1b6611f4a4e02c0fdc19781','2025-09-14','scheduled',NULL,'2025-09-14 23:00:24','2025-09-14 23:08:02'),('8af7edd0-9870-11f0-b0bf-d63e92cd2848','68a01f412773c','2a24e721acbeaa045c21a652ad9fabfe','2025-09-23','scheduled',NULL,'2025-09-23 19:29:18','2025-09-23 23:50:28'),('abda95f4-921a-11f0-b0bf-d63e92cd2848','68b8078622457','09f318ef09161548754dc8a848a027a7','2025-09-15','scheduled',NULL,'2025-09-15 17:59:29','2025-09-15 17:59:29'),('ba737722-96f0-11f0-b0bf-d63e92cd2848','68aa92346fc12','09f318ef09161548754dc8a848a027a7','2025-09-21','scheduled',NULL,'2025-09-21 21:41:51','2025-09-21 21:41:51'),('cee42488-9630-11f0-b0bf-d63e92cd2848','68a020d1553ff','0be72448b1b6611f4a4e02c0fdc19781','2025-09-18','scheduled',NULL,'2025-09-20 22:48:02','2025-09-20 22:48:02'),('d6405ff0-962e-11f0-b0bf-d63e92cd2848','68a01f412773c','0be72448b1b6611f4a4e02c0fdc19781','2025-09-15','scheduled',NULL,'2025-09-20 22:33:55','2025-09-20 22:33:55'),('d9ed1238-90bb-11f0-b0bf-d63e92cd2848','68aa92346fc12','0be72448b1b6611f4a4e02c0fdc19781','2025-09-14','scheduled',NULL,'2025-09-14 00:08:13','2025-09-14 00:16:01'),('e022f122-962e-11f0-b0bf-d63e92cd2848','68a01f412773c','09f318ef09161548754dc8a848a027a7','2025-09-20','scheduled',NULL,'2025-09-20 22:34:12','2025-10-12 22:47:28'),('e2904b20-9c4c-11f0-b0bf-d63e92cd2848','68aa92346fc12',NULL,'2025-09-27','scheduled',NULL,'2025-09-28 17:24:08','2025-10-12 22:47:28'),('e9c7ba90-921a-11f0-b0bf-d63e92cd2848','68a877cec2226','0be72448b1b6611f4a4e02c0fdc19781','2025-09-17','scheduled',NULL,'2025-09-15 18:01:13','2025-10-12 22:47:28'),('f59178c8-90b9-11f0-b0bf-d63e92cd2848','68a01f412773c',NULL,'2025-09-13','scheduled',NULL,'2025-09-13 23:54:41','2025-09-14 00:06:45');
/*!40000 ALTER TABLE `employee_schedules` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `employee_shift_requests`
--

DROP TABLE IF EXISTS `employee_shift_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employee_shift_requests` (
  `request_id` char(36) NOT NULL,
  `employee_id` char(36) NOT NULL,
  `shift_id` char(36) DEFAULT NULL,
  `request_date` date NOT NULL,
  `request_type_id` char(36) NOT NULL,
  `status_id` char(36) NOT NULL,
  `notes` text DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` datetime DEFAULT current_timestamp(),
  `approver_id` char(36) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`request_id`),
  KEY `employee_id` (`employee_id`),
  KEY `shift_id` (`shift_id`),
  KEY `request_type_id` (`request_type_id`),
  KEY `status_id` (`status_id`),
  KEY `approver_id` (`approver_id`),
  CONSTRAINT `employee_shift_requests_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `hr3_employeedbhr3`.`employees` (`employee_id`) ON DELETE CASCADE,
  CONSTRAINT `employee_shift_requests_ibfk_2` FOREIGN KEY (`shift_id`) REFERENCES `shifts` (`shift_id`) ON DELETE SET NULL,
  CONSTRAINT `employee_shift_requests_ibfk_3` FOREIGN KEY (`request_type_id`) REFERENCES `request_types` (`type_id`),
  CONSTRAINT `employee_shift_requests_ibfk_4` FOREIGN KEY (`status_id`) REFERENCES `request_statuses` (`status_id`),
  CONSTRAINT `employee_shift_requests_ibfk_5` FOREIGN KEY (`approver_id`) REFERENCES `hr3_employeedbhr3`.`employees` (`employee_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `employee_shift_requests`
--

LOCK TABLES `employee_shift_requests` WRITE;
/*!40000 ALTER TABLE `employee_shift_requests` DISABLE KEYS */;
INSERT INTO `employee_shift_requests` VALUES ('7599bd83c531c981de7b79dd969e37d7','68a01f412773c','09f318ef09161548754dc8a848a027a7','2025-09-20','a548ebe2-7fe0-11f0-8e44-d63e92cd2847','1771b05a-7fe1-11f0-8e44-d63e92cd2847','','2025-09-19 15:17:31','2025-09-19 15:17:31','68a01f412773c','2025-09-19 09:17:31'),('776db25d2e363cb86807fb425842e9f1','68aa92346fc12',NULL,'2025-09-27','a548d6a2-7fe0-11f0-8e44-d63e92cd2847','1771b05a-7fe1-11f0-8e44-d63e92cd2847','ok','2025-09-26 21:19:27','2025-09-26 21:19:27','68a01f412773c','2025-09-26 15:19:27'),('7ac43cd9606619eb215107c71517b514','68a877cec2226','0be72448b1b6611f4a4e02c0fdc19781','2025-09-17','a548ebe2-7fe0-11f0-8e44-d63e92cd2847','1771b05a-7fe1-11f0-8e44-d63e92cd2847','','2025-09-15 18:01:13','2025-09-15 18:01:13','68a01f412773c','2025-09-15 12:01:13');
/*!40000 ALTER TABLE `employee_shift_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `leave_requests`
--

DROP TABLE IF EXISTS `leave_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `leave_requests` (
  `leave_request_id` int(11) NOT NULL AUTO_INCREMENT,
  `employee_id` char(36) NOT NULL,
  `leave_type_id` int(11) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `total_days` int(11) DEFAULT NULL,
  `status` enum('Pending','Approved','Rejected','Cancelled') DEFAULT 'Pending',
  `reason` text DEFAULT NULL,
  `approved_by` char(36) DEFAULT NULL,
  `approved_date` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`leave_request_id`),
  KEY `employee_id` (`employee_id`),
  KEY `approved_by` (`approved_by`),
  KEY `leave_type_id` (`leave_type_id`),
  CONSTRAINT `leave_requests_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `hr3_employeedbhr3`.`employees` (`employee_id`),
  CONSTRAINT `leave_requests_ibfk_2` FOREIGN KEY (`approved_by`) REFERENCES `hr3_employeedbhr3`.`employees` (`employee_id`),
  CONSTRAINT `leave_requests_ibfk_3` FOREIGN KEY (`leave_type_id`) REFERENCES `leave_types` (`leave_type_id`)
) ENGINE=InnoDB AUTO_INCREMENT=51 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `leave_requests`
--

LOCK TABLES `leave_requests` WRITE;
/*!40000 ALTER TABLE `leave_requests` DISABLE KEYS */;
INSERT INTO `leave_requests` VALUES (48,'68b8078622457',4,'2025-10-06','2025-10-07',2,'Approved','hihi','68a01f412773c','2025-10-11 14:19:44','2025-10-06 11:58:04'),(49,'68b8078622457',1,'2025-10-06','2025-10-08',3,'Rejected','123','68a01f412773c','2025-10-11 17:36:56','2025-10-06 11:59:19'),(50,'68b8078622457',1,'2025-10-06','2025-10-08',3,'Pending','123',NULL,NULL,'2025-10-06 12:01:29');
/*!40000 ALTER TABLE `leave_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `leave_types`
--

DROP TABLE IF EXISTS `leave_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `leave_types` (
  `leave_type_id` int(11) NOT NULL AUTO_INCREMENT,
  `leave_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `max_days_per_year` int(11) DEFAULT 0,
  `gender` enum('Male','Female','Both') NOT NULL DEFAULT 'Both',
  PRIMARY KEY (`leave_type_id`),
  UNIQUE KEY `leave_name` (`leave_name`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `leave_types`
--

LOCK TABLES `leave_types` WRITE;
/*!40000 ALTER TABLE `leave_types` DISABLE KEYS */;
INSERT INTO `leave_types` VALUES (1,'Sick Leave','Leave granted to employees who are unable to work due to illness or medical reasons.',15,'Both'),(2,'Vacation Leave','Leave granted for rest, recreation, or personal time.',15,'Both'),(3,'Maternity Leave','Leave granted to female employees for childbirth and recovery.',105,'Female'),(4,'Paternity Leave','Leave granted to male employees whose spouse has given birth.',7,'Male'),(5,'Solo Parent Leave','Leave granted to employees who qualify as solo parents under the law.',7,'Both'),(6,'Bereavement Leave','Leave granted to employees to grieve and attend to matters related to the death of an immediate family member.',5,'Both'),(7,'Special Leave for Women','Special leave benefits for women with gynecological disorders or surgeries.',60,'Female'),(9,'Service Incentive Leave','Mandatory leave provided by law for employees with at least one year of service.',5,'Both'),(10,'Leave Without Pay','Unpaid leave for personal or emergency reasons beyond allocated leave credits.',5,'Both');
/*!40000 ALTER TABLE `leave_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_resets`
--

DROP TABLE IF EXISTS `password_resets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` char(36) NOT NULL,
  `token` varchar(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_resets`
--

LOCK TABLES `password_resets` WRITE;
/*!40000 ALTER TABLE `password_resets` DISABLE KEYS */;
INSERT INTO `password_resets` VALUES (1,'68b98146c61ac','b09376a94543af3304dd77d84f1b13edfabbd02b6b7592c11a0ca59255ccde4c','2025-09-04 15:09:07');
/*!40000 ALTER TABLE `password_resets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `permissions`
--

DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permissions` (
  `permission_id` char(36) NOT NULL,
  `name` varchar(128) NOT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`permission_id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `permissions`
--

LOCK TABLES `permissions` WRITE;
/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES ('c80b4f16-80b8-11f0-8e44-d63e92cd2847','view_employee','Can view employee information'),('c80b5326-80b8-11f0-8e44-d63e92cd2847','edit_employee','Can edit employee information'),('c80b53a8-80b8-11f0-8e44-d63e92cd2847','manage_users','Can create or manage user accounts'),('c80b53da-80b8-11f0-8e44-d63e92cd2847','assign_roles','Can assign roles to users'),('c80b543e-80b8-11f0-8e44-d63e92cd2847','view_reports','Can view reports');
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `quick_login_codes`
--

DROP TABLE IF EXISTS `quick_login_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `quick_login_codes` (
  `id` char(36) NOT NULL,
  `user_id` char(36) DEFAULT NULL,
  `code_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `used` tinyint(1) NOT NULL DEFAULT 0,
  `quick_login_token` char(64) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_quicklogin_user` (`user_id`),
  KEY `idx_quicklogin_expires` (`expires_at`),
  CONSTRAINT `fk_quicklogin_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `quick_login_codes`
--

LOCK TABLES `quick_login_codes` WRITE;
/*!40000 ALTER TABLE `quick_login_codes` DISABLE KEYS */;
INSERT INTO `quick_login_codes` VALUES ('5bcdd047ec99a9cb9be11f67dddbae17',NULL,'e145032d7ae85109327dccb1c6c99846a25fd1d460d4a20e03843b99d8a973ae','2025-10-06 19:44:27','2025-10-06 19:42:27',0,'68ca7b822e7c3a22c0c0efc2dccd8319'),('dc79a6d2306a4daed5dd8a2876677665',NULL,'63a38660048a64ba2586ef8f2dc610c31d4ff3cd492f3535c97cad5c8516d73f','2025-10-06 19:43:20','2025-10-06 19:41:20',0,'68628f4935fb6e6e9ee5485f47a80213');
/*!40000 ALTER TABLE `quick_login_codes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `request_statuses`
--

DROP TABLE IF EXISTS `request_statuses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `request_statuses` (
  `status_id` char(36) NOT NULL,
  `status_name` varchar(32) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`status_id`),
  UNIQUE KEY `status_name` (`status_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `request_statuses`
--

LOCK TABLES `request_statuses` WRITE;
/*!40000 ALTER TABLE `request_statuses` DISABLE KEYS */;
INSERT INTO `request_statuses` VALUES ('17719dc2-7fe1-11f0-8e44-d63e92cd2847','pending','Request is pending approval',1,'2025-08-23 13:21:58','2025-08-23 13:21:58'),('1771b05a-7fe1-11f0-8e44-d63e92cd2847','approved','Request has been approved',1,'2025-08-23 13:21:58','2025-08-23 13:21:58'),('1771b122-7fe1-11f0-8e44-d63e92cd2847','rejected','Request has been rejected',1,'2025-08-23 13:21:58','2025-08-23 13:21:58'),('c32a6aee-881b-11f0-8e44-d63e92cd2847','cancelled','Request has been cancelled',1,'2025-09-03 00:42:06','2025-09-03 00:42:06');
/*!40000 ALTER TABLE `request_statuses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `request_types`
--

DROP TABLE IF EXISTS `request_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `request_types` (
  `type_id` char(36) NOT NULL,
  `type_name` varchar(32) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`type_id`),
  UNIQUE KEY `type_name` (`type_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `request_types`
--

LOCK TABLES `request_types` WRITE;
/*!40000 ALTER TABLE `request_types` DISABLE KEYS */;
INSERT INTO `request_types` VALUES ('a548d6a2-7fe0-11f0-8e44-d63e92cd2847','day_off','Day off request',1,'2025-08-23 13:18:47','2025-09-05 11:53:14'),('a548eb10-7fe0-11f0-8e44-d63e92cd2847','swap','Shift swap request',1,'2025-08-23 13:18:47','2025-08-23 13:18:47'),('a548ebe2-7fe0-11f0-8e44-d63e92cd2847','extra_shift','Extra shift request',1,'2025-08-23 13:18:47','2025-08-23 13:18:47'),('d144574c-80fb-11f0-8e44-d63e92cd2847','half day','Half day request',1,'2025-08-24 23:05:48','2025-09-05 11:50:54');
/*!40000 ALTER TABLE `request_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_permissions`
--

DROP TABLE IF EXISTS `role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `role_permissions` (
  `role_id` char(36) NOT NULL,
  `permission_id` char(36) NOT NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  KEY `permission_id` (`permission_id`),
  CONSTRAINT `role_permissions_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`) ON DELETE CASCADE,
  CONSTRAINT `role_permissions_ibfk_2` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`permission_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_permissions`
--

LOCK TABLES `role_permissions` WRITE;
/*!40000 ALTER TABLE `role_permissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `role_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `role_id` char(36) NOT NULL,
  `name` varchar(64) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`role_id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES ('c8096390-80b8-11f0-8e44-d63e92cd2847','Admin','Full access to the system','2025-08-24 15:05:56'),('c809805a-80b8-11f0-8e44-d63e92cd2847','Manager','Can manage team and view reports','2025-08-24 15:05:56'),('c8098154-80b8-11f0-8e44-d63e92cd2847','Employee','Can view own profile and requests','2025-08-24 15:05:56');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `shifts`
--

DROP TABLE IF EXISTS `shifts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `shifts` (
  `shift_id` char(36) NOT NULL,
  `shift_code` varchar(32) NOT NULL,
  `name` varchar(64) NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `break_minutes` int(11) DEFAULT 0,
  `is_overnight` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`shift_id`),
  UNIQUE KEY `shift_code` (`shift_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `shifts`
--

LOCK TABLES `shifts` WRITE;
/*!40000 ALTER TABLE `shifts` DISABLE KEYS */;
INSERT INTO `shifts` VALUES ('09f318ef09161548754dc8a848a027a7','B','AFTERNOON','15:00:00','23:00:00',20,0,'2025-08-27 12:35:38','2025-08-27 12:35:38'),('0be72448b1b6611f4a4e02c0fdc19781','A','MORNING','08:00:00','15:00:00',20,0,'2025-08-27 12:32:16','2025-08-27 12:32:16'),('2a24e721acbeaa045c21a652ad9fabfe','C','Overnight Shift','23:00:00','07:00:00',60,1,'2025-09-23 23:50:08','2025-09-23 23:50:08');
/*!40000 ALTER TABLE `shifts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `timesheet`
--

DROP TABLE IF EXISTS `timesheet`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `timesheet` (
  `timesheet_id` char(36) NOT NULL,
  `user_id` char(36) NOT NULL,
  `schedule_id` char(36) DEFAULT NULL,
  `period_start` date NOT NULL,
  `period_end` date NOT NULL,
  `total_hours` decimal(7,2) DEFAULT 0.00,
  `break_hours` decimal(7,2) DEFAULT 0.00,
  `overtime_hours` decimal(7,2) DEFAULT 0.00,
  `undertime_hours` decimal(7,2) DEFAULT 0.00,
  `late_minutes` int(11) DEFAULT 0,
  `break_violation` tinyint(1) DEFAULT 0,
  `status` enum('Pending','Approved','Rejected') DEFAULT 'Pending',
  `remarks` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`timesheet_id`),
  UNIQUE KEY `uniq_timesheet` (`user_id`,`period_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `timesheet`
--

LOCK TABLES `timesheet` WRITE;
/*!40000 ALTER TABLE `timesheet` DISABLE KEYS */;
INSERT INTO `timesheet` VALUES ('1db33a38-9a26-11f0-b0bf-d63e92cd2848','68b291ad33a3d','3b64baec-9964-11f0-b0bf-d63e92cd2848','2025-09-25','2025-09-25',5.00,0.00,0.00,0.00,0,0,'Pending',NULL,'2025-09-25 23:41:34','2025-10-12 23:13:10'),('1db33c04-9a26-11f0-b0bf-d63e92cd2848','68bff33203cca','695ada6c-9964-11f0-b0bf-d63e92cd2848','2025-09-25','2025-09-25',0.30,0.00,0.00,0.00,0,0,'Pending',NULL,'2025-09-25 23:41:34','2025-10-12 23:13:10'),('530350a0-9874-11f0-b0bf-d63e92cd2848','68b291ad33a3d','8af7edd0-9870-11f0-b0bf-d63e92cd2848','2025-09-23','2025-09-23',7.00,0.00,0.00,0.00,0,0,'Approved',NULL,'2025-09-23 19:56:22','2025-09-23 22:40:24'),('c30dde6e-9528-11f0-b0bf-d63e92cd2848','68bff33203cca','6152ae16-9528-11f0-b0bf-d63e92cd2848','2025-09-19','2025-09-19',0.03,0.00,0.00,0.00,0,0,'Approved',NULL,'2025-09-19 15:17:55','2025-10-12 23:13:10'),('c5dee888-991d-11f0-b0bf-d63e92cd2848','68b291ad33a3d','8af7edd0-9870-11f0-b0bf-d63e92cd2848','2025-09-24','2025-09-24',0.02,0.00,0.00,0.00,0,0,'Pending',NULL,'2025-09-24 16:09:20','2025-09-24 18:37:38');
/*!40000 ALTER TABLE `timesheet` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_audit_logs`
--

DROP TABLE IF EXISTS `user_audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_audit_logs` (
  `audit_id` char(36) NOT NULL,
  `actor_user_id` char(36) DEFAULT NULL,
  `target_user_id` char(36) DEFAULT NULL,
  `action` varchar(128) NOT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details`)),
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`audit_id`),
  KEY `actor_user_id` (`actor_user_id`),
  KEY `target_user_id` (`target_user_id`),
  CONSTRAINT `user_audit_logs_ibfk_1` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `user_audit_logs_ibfk_2` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_audit_logs`
--

LOCK TABLES `user_audit_logs` WRITE;
/*!40000 ALTER TABLE `user_audit_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_profiles`
--

DROP TABLE IF EXISTS `user_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_profiles` (
  `user_id` char(36) NOT NULL,
  `first_name` varchar(64) DEFAULT NULL,
  `last_name` varchar(64) DEFAULT NULL,
  `phone` varchar(32) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `timezone` varchar(64) DEFAULT 'Asia/Manila',
  `locale` varchar(16) DEFAULT 'fil_PH',
  PRIMARY KEY (`user_id`),
  CONSTRAINT `user_profiles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_profiles`
--

LOCK TABLES `user_profiles` WRITE;
/*!40000 ALTER TABLE `user_profiles` DISABLE KEYS */;
INSERT INTO `user_profiles` VALUES ('68b291ad33a3d','Juan','Dela Cruz','09170000002','','Asia/Manila','fil_PH'),('68bff33203cca','Maria','Reyes','09170000005','','Asia/Manila','fil_PH'),('68e3a4efb7dd7','jose','ramos',NULL,NULL,'Asia/Manila','fil_PH'),('68e3a698e2778','Pedro','Santos',NULL,NULL,'Asia/Manila','fil_PH'),('68e3a87abeba2','Ana','Garcia',NULL,NULL,'Asia/Manila','fil_PH');
/*!40000 ALTER TABLE `user_profiles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_recovery_codes`
--

DROP TABLE IF EXISTS `user_recovery_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_recovery_codes` (
  `id` char(36) NOT NULL,
  `user_id` char(36) NOT NULL,
  `code_hash` varchar(255) NOT NULL,
  `used` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `user_recovery_codes_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_recovery_codes`
--

LOCK TABLES `user_recovery_codes` WRITE;
/*!40000 ALTER TABLE `user_recovery_codes` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_recovery_codes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_roles`
--

DROP TABLE IF EXISTS `user_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_roles` (
  `user_id` char(36) NOT NULL,
  `role_id` char(36) NOT NULL,
  `assigned_by` char(36) DEFAULT NULL,
  `assigned_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`role_id`),
  KEY `role_id` (`role_id`),
  KEY `assigned_by` (`assigned_by`),
  CONSTRAINT `user_roles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `user_roles_ibfk_2` FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`) ON DELETE CASCADE,
  CONSTRAINT `user_roles_ibfk_3` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_roles`
--

LOCK TABLES `user_roles` WRITE;
/*!40000 ALTER TABLE `user_roles` DISABLE KEYS */;
INSERT INTO `user_roles` VALUES ('68b291ad33a3d','c8096390-80b8-11f0-8e44-d63e92cd2847',NULL,'2025-08-30 13:52:45'),('68bff33203cca','c8098154-80b8-11f0-8e44-d63e92cd2847',NULL,'2025-09-09 17:28:20'),('68e3a4efb7dd7','c8098154-80b8-11f0-8e44-d63e92cd2847',NULL,'2025-10-06 19:16:11'),('68e3a698e2778','c8098154-80b8-11f0-8e44-d63e92cd2847',NULL,'2025-10-06 19:23:08'),('68e3a87abeba2','c8096390-80b8-11f0-8e44-d63e92cd2847',NULL,'2025-10-06 19:31:11');
/*!40000 ALTER TABLE `user_roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `user_id` char(36) NOT NULL,
  `username` varchar(64) NOT NULL,
  `email` varchar(254) NOT NULL,
  `reference_image` varchar(255) DEFAULT NULL,
  `face_token` varchar(64) DEFAULT NULL,
  `password_hash` text NOT NULL,
  `firebase_uid` varchar(128) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `is_system` tinyint(1) DEFAULT 0,
  `last_login` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `created_by` char(36) DEFAULT NULL,
  `is_verified` tinyint(1) DEFAULT 0,
  `consent_accepted_at` datetime DEFAULT NULL,
  `remember_token` varchar(255) DEFAULT NULL,
  `two_factor_enabled` tinyint(1) DEFAULT 0,
  `two_factor_secret` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `users_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES ('68b291ad33a3d','admin','user1@demo.atiera.test','uploads/reference_image/68b291ad33a3d.png',NULL,'$2y$10$ZIRJUByJlWPLjkkfabXocOL7sIl.H29f2EmKo6a/XbXXCDePucNVi','UrnIhS1uFBVJsrqdfJj199LQhpM2',1,0,'2025-10-13 19:16:43','2025-08-30 13:52:45',NULL,1,'2025-10-12 22:29:12',NULL,0,NULL),('68bff33203cca','employee19','user5@demo.atiera.test','uploads/reference_image/68bff33203cca.jpg','66185f1fad8615f929868f5bfd2f7fd6','$2y$10$eo98C2YUAFm/8XqRLnumwOOVQgoVmWvghlioSoc/LMTXona9y61me','caIQRxFj0fOD8JYhzNPVI4CMEmz1',1,0,'2025-10-09 22:39:27','2025-09-09 17:28:20',NULL,NULL,'2025-10-09 22:39:27',NULL,1,'XLIKK5XR24AGBZYV'),('68e3a4efb7dd7','pogi123','user4@demo.atiera.test','uploads/reference_image/68e3a4efb7dd7.jpg','ec7998ba57e2264e9396395a28adcb02','$2y$10$6cD.SflXtEmIt9OV8eRc0uKUB5KU7n6kPudecbUOZ/bBlrAezuEru','w7J5u2PFXMaDOUsCqSyx31ICIiJ2',1,0,'2025-10-06 19:57:09','2025-10-06 19:16:11',NULL,0,'2025-10-06 19:57:09','0192d57136618464524eeaf9eaf7519815edc2f5fa910630f498c3bd639caed7',0,'NY62AY27X2ZQ3NGO'),('68e3a698e2778','pedro123','user3@demo.atiera.test','uploads/reference_image/68e3a698e2778.jpg','776418c6ad5a2de9407bdd2e8b3ebe4c','$2y$10$C7fJ/nkOpTHeEYR1ZLYRI./B6YtJwjiA2AO0MwDZxcQzlJ4umjmyS','3xjpIR9uFZhFAJ9o6zxBFC8JzAk2',1,0,'2025-10-06 19:48:18','2025-10-06 19:23:08',NULL,1,'2025-10-06 19:48:18','3ca1809695a1cb77d2c90df8a4156b1d452f68074c397771cceb2f9c2a5090d0',0,NULL),('68e3a87abeba2','ana123','user2@demo.atiera.test','uploads/reference_image/68e3a87abeba2.jpg','b769160253040cc6c0f72b628287ab64','$2y$10$eD7/mnkn/.FRbhOg02RJcuZhLOt5dj.4mYMBXX.m4fKUCiTuLewK2','205LmknqM8TwCcJ98a9HATxymw13',1,0,'2025-10-06 19:31:32','2025-10-06 19:31:11',NULL,0,'2025-10-06 19:31:32','1d0d24a4d469a4a12806d6db135ad3a63cab315ce4da789d15f86ea5182a3263',0,NULL);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `vw_claims_with_employee`
--

DROP TABLE IF EXISTS `vw_claims_with_employee`;
/*!50001 DROP VIEW IF EXISTS `vw_claims_with_employee`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `vw_claims_with_employee` AS SELECT
 1 AS `claim_id`,
  1 AS `reference_id`,
  1 AS `event_type`,
  1 AS `status`,
  1 AS `currency_code`,
  1 AS `remarks`,
  1 AS `total_amount`,
  1 AS `employee_code`,
  1 AS `employee_name`,
  1 AS `department_id`,
  1 AS `cancelled_by`,
  1 AS `cancelled_reason`,
  1 AS `cancelled_at`,
  1 AS `created_at`,
  1 AS `updated_at` */;
SET character_set_client = @saved_cs_client;

--
-- Current Database: `hr3_employeedbhr3`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `hr3_employeedbhr3` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci */;

USE `hr3_employeedbhr3`;

--
-- Table structure for table `contract_types`
--

DROP TABLE IF EXISTS `contract_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contract_types` (
  `contract_type_id` char(36) NOT NULL,
  `name` varchar(64) NOT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`contract_type_id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `contract_types`
--

LOCK TABLES `contract_types` WRITE;
/*!40000 ALTER TABLE `contract_types` DISABLE KEYS */;
INSERT INTO `contract_types` VALUES ('baf088ee-74f8-11f0-8e44-d63e92cd2847','Permanent','Permanent full-time employee'),('baf09b4a-74f8-11f0-8e44-d63e92cd2847','Part-time','Part-time employee'),('baf09e38-74f8-11f0-8e44-d63e92cd2847','Contract','Fixed-term contract');
/*!40000 ALTER TABLE `contract_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `departments`
--

DROP TABLE IF EXISTS `departments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `departments` (
  `department_id` char(36) NOT NULL,
  `code` varchar(32) NOT NULL,
  `name` varchar(128) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`department_id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `departments`
--

LOCK TABLES `departments` WRITE;
/*!40000 ALTER TABLE `departments` DISABLE KEYS */;
INSERT INTO `departments` VALUES ('baf11cbe-74f8-11f0-8e44-d63e92cd2847','FNB','Food & Beverage',NULL,'2025-08-09 16:13:28'),('baf134b0-74f8-11f0-8e44-d63e92cd2847','HOUSE','Housekeeping',NULL,'2025-08-09 16:13:28'),('baf13514-74f8-11f0-8e44-d63e92cd2847','FRONT','Front Office',NULL,'2025-08-09 16:13:28'),('baf13578-74f8-11f0-8e44-d63e92cd2847','HR3','HR3 ','  department for HR3.','2025-09-25 12:27:52');
/*!40000 ALTER TABLE `departments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `employee_documents`
--

DROP TABLE IF EXISTS `employee_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employee_documents` (
  `doc_id` char(36) NOT NULL,
  `employee_id` char(36) DEFAULT NULL,
  `doc_type` varchar(64) DEFAULT NULL,
  `doc_name` varchar(256) DEFAULT NULL,
  `file_reference` text DEFAULT NULL,
  `uploaded_by` char(36) DEFAULT NULL,
  `uploaded_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`doc_id`),
  KEY `employee_id` (`employee_id`),
  KEY `uploaded_by` (`uploaded_by`),
  CONSTRAINT `employee_documents_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE CASCADE,
  CONSTRAINT `employee_documents_ibfk_2` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `employee_documents`
--

LOCK TABLES `employee_documents` WRITE;
/*!40000 ALTER TABLE `employee_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `employee_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `employee_status_history`
--

DROP TABLE IF EXISTS `employee_status_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employee_status_history` (
  `id` char(36) NOT NULL,
  `employee_id` char(36) DEFAULT NULL,
  `old_status` smallint(6) DEFAULT NULL,
  `new_status` smallint(6) DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `changed_by` char(36) DEFAULT NULL,
  `changed_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `employee_id` (`employee_id`),
  KEY `changed_by` (`changed_by`),
  CONSTRAINT `employee_status_history_ibfk_1` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE CASCADE,
  CONSTRAINT `employee_status_history_ibfk_2` FOREIGN KEY (`changed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `employee_status_history`
--

LOCK TABLES `employee_status_history` WRITE;
/*!40000 ALTER TABLE `employee_status_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `employee_status_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `employee_statuses`
--

DROP TABLE IF EXISTS `employee_statuses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employee_statuses` (
  `status_id` smallint(6) NOT NULL,
  `name` varchar(32) NOT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`status_id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `employee_statuses`
--

LOCK TABLES `employee_statuses` WRITE;
/*!40000 ALTER TABLE `employee_statuses` DISABLE KEYS */;
INSERT INTO `employee_statuses` VALUES (1,'Active','Currently employed'),(2,'On Leave','Temporarily on leave'),(3,'Suspended','Suspended'),(4,'Terminated','Employment ended');
/*!40000 ALTER TABLE `employee_statuses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `employees`
--

DROP TABLE IF EXISTS `employees`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employees` (
  `employee_id` char(36) NOT NULL,
  `employee_code` varchar(32) NOT NULL,
  `first_name` varchar(64) NOT NULL,
  `middle_name` varchar(64) DEFAULT NULL,
  `last_name` varchar(64) NOT NULL,
  `preferred_name` varchar(64) DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `gender` varchar(16) DEFAULT NULL,
  `personal_email` varchar(254) DEFAULT NULL,
  `phone` varchar(32) DEFAULT NULL,
  `hire_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `department_id` char(36) DEFAULT NULL,
  `position_id` char(36) DEFAULT NULL,
  `contract_type_id` char(36) DEFAULT NULL,
  `status` smallint(6) DEFAULT 1,
  `salary_currency` char(3) DEFAULT 'PHP',
  `salary_amount` decimal(12,2) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `user_id` char(36) DEFAULT NULL,
  PRIMARY KEY (`employee_id`),
  UNIQUE KEY `employee_code` (`employee_code`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `department_id` (`department_id`),
  KEY `position_id` (`position_id`),
  KEY `contract_type_id` (`contract_type_id`),
  KEY `status` (`status`),
  CONSTRAINT `employees_ibfk_2` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`) ON DELETE SET NULL,
  CONSTRAINT `employees_ibfk_3` FOREIGN KEY (`position_id`) REFERENCES `positions` (`position_id`) ON DELETE SET NULL,
  CONSTRAINT `employees_ibfk_4` FOREIGN KEY (`contract_type_id`) REFERENCES `contract_types` (`contract_type_id`) ON DELETE SET NULL,
  CONSTRAINT `employees_ibfk_5` FOREIGN KEY (`status`) REFERENCES `employee_statuses` (`status_id`),
  CONSTRAINT `fk_employee_user` FOREIGN KEY (`user_id`) REFERENCES `hr3_maindbhr3`.`users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `employees`
--

LOCK TABLES `employees` WRITE;
/*!40000 ALTER TABLE `employees` DISABLE KEYS */;
INSERT INTO `employees` VALUES ('68a01f412773c','4343','Juan','','Dela Cruz','sd','2025-08-26','Male','user1@demo.atiera.test','09170000001','2025-08-30','2025-08-20','baf13578-74f8-11f0-8e44-d63e92cd2847','baf1c000-74f8-11f0-8e44-d63e92cd2847','baf09e38-74f8-11f0-8e44-d63e92cd2847',1,'PHP',35000.00,'2025-08-16 14:03:45','2025-09-25 00:32:22','68b291ad33a3d'),('68a020d1553ff','022343','Pedro','','Santos','sd4','2025-08-18','Male','user3@demo.atiera.test','09170000003','2025-08-22','2025-08-19','baf11cbe-74f8-11f0-8e44-d63e92cd2847','baf1b336-74f8-11f0-8e44-d63e92cd2847','baf09e38-74f8-11f0-8e44-d63e92cd2847',1,'PHP',30000.00,'2025-08-16 14:10:25','2025-10-06 19:23:08','68e3a698e2778'),('68a877cec2226','emp12','Maria','','Reyes','maria','2025-08-28','Female','user5@demo.atiera.test','09170000004','2025-08-12','2025-08-22','baf11cbe-74f8-11f0-8e44-d63e92cd2847','baf1b336-74f8-11f0-8e44-d63e92cd2847','baf09e38-74f8-11f0-8e44-d63e92cd2847',1,'PHP',30000.00,'2025-08-22 21:59:42','2025-09-25 00:20:32','68bff33203cca'),('68aa92346fc12','002556','Ana','','Garcia','','2025-08-24','Female','user2@demo.atiera.test','09170000006','2025-08-11','2025-09-09','baf13514-74f8-11f0-8e44-d63e92cd2847','baf1ba5c-74f8-11f0-8e44-d63e92cd2847','baf088ee-74f8-11f0-8e44-d63e92cd2847',1,'PHP',25000.00,'2025-08-24 12:16:52','2025-10-06 19:31:11','68e3a87abeba2'),('68b8078622457','12345','jose','','ramos','jose','2025-09-10','Male','user4@demo.atiera.test','09170000007','2025-09-03','2025-09-17','baf11cbe-74f8-11f0-8e44-d63e92cd2847','baf1b336-74f8-11f0-8e44-d63e92cd2847','baf088ee-74f8-11f0-8e44-d63e92cd2847',1,'PHP',5000.00,'2025-09-03 17:16:54','2025-10-06 19:16:11','68e3a4efb7dd7');
/*!40000 ALTER TABLE `employees` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `permissions`
--

DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permissions` (
  `permission_id` char(36) NOT NULL,
  `name` varchar(128) NOT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`permission_id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `permissions`
--

LOCK TABLES `permissions` WRITE;
/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES ('baf2c49c-74f8-11f0-8e44-d63e92cd2847','employees:view','View employee records'),('baf2cbae-74f8-11f0-8e44-d63e92cd2847','employees:edit','Edit employee records'),('baf2cbf4-74f8-11f0-8e44-d63e92cd2847','users:manage','Create/disable user accounts'),('baf2cc26-74f8-11f0-8e44-d63e92cd2847','roles:assign','Assign roles to users');
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `positions`
--

DROP TABLE IF EXISTS `positions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `positions` (
  `position_id` char(36) NOT NULL,
  `code` varchar(32) NOT NULL,
  `title` varchar(128) NOT NULL,
  `grade` varchar(32) DEFAULT NULL,
  `default_hours_per_week` decimal(5,2) DEFAULT 40.00,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`position_id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `positions`
--

LOCK TABLES `positions` WRITE;
/*!40000 ALTER TABLE `positions` DISABLE KEYS */;
INSERT INTO `positions` VALUES ('baf1b336-74f8-11f0-8e44-d63e92cd2847','CHEF','Chef',NULL,40.00,'2025-08-09 16:13:28'),('baf1ba5c-74f8-11f0-8e44-d63e92cd2847','WAITER','Waiter/Waitress',NULL,40.00,'2025-08-09 16:13:28'),('baf1baac-74f8-11f0-8e44-d63e92cd2847','RECPT','Receptionist',NULL,40.00,'2025-08-09 16:13:28'),('baf1c000-74f8-11f0-8e44-d63e92cd2847','Admin',' Hr3 Admin','',45.00,'2025-09-25 12:30:02');
/*!40000 ALTER TABLE `positions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `user_id` char(36) NOT NULL,
  `username` varchar(64) NOT NULL,
  `email` varchar(254) NOT NULL,
  `password_hash` text NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `is_system` tinyint(1) DEFAULT 0,
  `last_login` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `created_by` char(36) DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `users_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Current Database: `hr3_maindbhr3`
--

USE `hr3_maindbhr3`;

--
-- Final view structure for view `vw_claims_with_employee`
--

/*!50001 DROP VIEW IF EXISTS `vw_claims_with_employee`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `vw_claims_with_employee` AS select `c`.`claim_id` AS `claim_id`,`c`.`reference_id` AS `reference_id`,`et`.`event_name` AS `event_type`,`c`.`status` AS `status`,`c`.`currency_code` AS `currency_code`,`c`.`remarks` AS `remarks`,`c`.`total_amount` AS `total_amount`,`e`.`employee_code` AS `employee_code`,concat(`e`.`first_name`,' ',`e`.`last_name`) AS `employee_name`,`e`.`department_id` AS `department_id`,`c`.`cancelled_by` AS `cancelled_by`,`c`.`cancelled_reason` AS `cancelled_reason`,`c`.`cancelled_at` AS `cancelled_at`,`c`.`created_at` AS `created_at`,`c`.`updated_at` AS `updated_at` from ((`hr3_maindbhr3`.`claims` `c` join `hr3_employeedbhr3`.`employees` `e` on(`e`.`employee_id` = `c`.`employee_id`)) left join `hr3_maindbhr3`.`claim_event_types` `et` on(`et`.`event_type_id` = `c`.`event_type_id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Current Database: `hr3_employeedbhr3`
--

USE `hr3_employeedbhr3`;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2025-10-15  0:03:12
