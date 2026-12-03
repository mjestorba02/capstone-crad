-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: student_management
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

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
-- Current Database: `student_management`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `student_management` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci */;

USE `student_management`;

--
-- Table structure for table `academic_programs`
--

DROP TABLE IF EXISTS `academic_programs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academic_programs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `name` varchar(200) NOT NULL,
  `department_id` int(10) unsigned DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_program_code` (`code`),
  UNIQUE KEY `uq_program_name` (`name`),
  KEY `idx_program_department` (`department_id`),
  CONSTRAINT `fk_program_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `academic_programs`
--

LOCK TABLES `academic_programs` WRITE;
/*!40000 ALTER TABLE `academic_programs` DISABLE KEYS */;
INSERT INTO `academic_programs` VALUES (1,'BSIT','Bachelor of Science in Information Technology',1,'Active','2026-11-11 10:55:15'),(2,'BSCS','Bachelor of Science in Computer Science',2,'Active','2026-11-11 10:55:15'),(3,'BSIS','Bachelor of Science in Information Systems',3,'Active','2026-11-11 10:55:15');
/*!40000 ALTER TABLE `academic_programs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `academic_terms`
--

DROP TABLE IF EXISTS `academic_terms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academic_terms` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year` varchar(30) NOT NULL,
  `semester` enum('First Semester','Second Semester','Summer') NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('Upcoming','Active','Completed') DEFAULT 'Upcoming',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_term` (`academic_year`,`semester`),
  KEY `idx_term_status` (`status`),
  CONSTRAINT `chk_term_dates` CHECK (`end_date` is null or `start_date` is null or `end_date` >= `start_date`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `academic_terms`
--

LOCK TABLES `academic_terms` WRITE;
/*!40000 ALTER TABLE `academic_terms` DISABLE KEYS */;
INSERT INTO `academic_terms` VALUES (1,'2025-2026','First Semester','2025-08-01','2025-12-20','Completed','2026-11-08 02:25:34','2026-11-08 02:25:34'),(2,'2025-2026','Second Semester','2026-01-05','2026-05-30','Completed','2026-11-08 02:25:34','2026-11-08 02:25:34'),(3,'2026-2027','First Semester','2026-08-01','2026-12-20','Active','2026-11-08 02:25:34','2026-11-08 02:25:34'),(4,'2026-2027','Second Semester','2027-01-05','2027-05-30','Upcoming','2026-11-08 02:25:34','2026-11-08 02:25:34');
/*!40000 ALTER TABLE `academic_terms` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `account_statements`
--

DROP TABLE IF EXISTS `account_statements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `account_statements` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `description` varchar(200) DEFAULT NULL,
  `transaction_type` enum('Charge','Payment','Refund','Adjustment','Scholarship') DEFAULT 'Charge',
  `amount` decimal(12,2) DEFAULT 0.00,
  `transaction_date` date DEFAULT NULL,
  `reference_number` varchar(100) DEFAULT NULL,
  `status` enum('Pending','Posted','Paid','Cancelled') DEFAULT 'Posted',
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_account_user` (`user_id`),
  CONSTRAINT `fk_account_statement_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `account_statements`
--

LOCK TABLES `account_statements` WRITE;
/*!40000 ALTER TABLE `account_statements` DISABLE KEYS */;
INSERT INTO `account_statements` VALUES (1,2,'Tuition and Miscellaneous Fees','Charge',25000.00,'2026-11-08','CHG-2026-001','Posted',NULL,'2026-11-08 02:25:34'),(2,2,'Enrollment Payment','Payment',10000.00,'2026-11-08','PAY-2026-001','Posted',NULL,'2026-11-08 02:25:34');
/*!40000 ALTER TABLE `account_statements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `adviser_unavailability`
--

DROP TABLE IF EXISTS `adviser_unavailability`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `adviser_unavailability` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `adviser_id` int(10) unsigned NOT NULL,
  `date_from` date NOT NULL,
  `date_to` date NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_unavail_adviser` (`adviser_id`,`date_from`,`date_to`),
  KEY `fk_unavail_user` (`created_by`),
  CONSTRAINT `fk_unavail_adviser` FOREIGN KEY (`adviser_id`) REFERENCES `advisers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_unavail_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `adviser_unavailability`
--

LOCK TABLES `adviser_unavailability` WRITE;
/*!40000 ALTER TABLE `adviser_unavailability` DISABLE KEYS */;
/*!40000 ALTER TABLE `adviser_unavailability` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `advisers`
--

DROP TABLE IF EXISTS `advisers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `advisers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `faculty_code` varchar(20) DEFAULT NULL,
  `first_name` varchar(80) DEFAULT NULL,
  `middle_name` varchar(80) DEFAULT NULL,
  `last_name` varchar(80) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `contact_number` varchar(50) DEFAULT NULL,
  `department` varchar(150) DEFAULT NULL,
  `department_id` int(10) unsigned DEFAULT NULL,
  `position` varchar(100) DEFAULT NULL,
  `section_name` varchar(100) DEFAULT NULL,
  `academic_program` varchar(150) DEFAULT NULL,
  `program_id` int(10) unsigned DEFAULT NULL,
  `expertise` varchar(500) DEFAULT NULL,
  `specialization` varchar(200) DEFAULT NULL,
  `years_experience` tinyint(3) unsigned DEFAULT NULL,
  `research_experience` text DEFAULT NULL,
  `availability_status` enum('Available','Limited','On Leave','Unavailable') NOT NULL DEFAULT 'Available',
  `availability_notes` varchar(255) DEFAULT NULL,
  `max_advisees` tinyint(3) unsigned NOT NULL DEFAULT 5,
  `max_panels` tinyint(3) unsigned NOT NULL DEFAULT 8,
  `employment_type` varchar(50) DEFAULT NULL,
  `hire_date` date DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `status` enum('Active','Inactive') DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_adviser_faculty_code` (`faculty_code`),
  KEY `idx_adviser_user` (`user_id`),
  KEY `idx_adviser_status` (`status`),
  KEY `idx_adviser_department` (`department_id`),
  KEY `idx_adviser_program` (`program_id`),
  CONSTRAINT `fk_adviser_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_adviser_program` FOREIGN KEY (`program_id`) REFERENCES `academic_programs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_adviser_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `advisers`
--

LOCK TABLES `advisers` WRITE;
/*!40000 ALTER TABLE `advisers` DISABLE KEYS */;
INSERT INTO `advisers` VALUES (1,4,'Dr. Maria Santos','FAC-001','Maria',NULL,'Santos','maria.santos@example.com','09170000001','Information Technology',1,'Research Adviser','BSIT-4A','Bachelor of Science in Information Technology',1,'Information systems, artificial intelligence, mobile applications','Information Systems and Research',12,NULL,'Available',NULL,5,8,'Full-time',NULL,NULL,'Active','2026-11-08 02:25:34','2026-11-11 02:55:15'),(2,5,'Prof. Carlo Ramirez','FAC-002','Carlo',NULL,'Ramirez','carlo.ramirez@example.com',NULL,'Information Technology',1,'Research Panelist',NULL,'Bachelor of Science in Information Technology',1,'Library systems, database design, web development','Database Systems',15,NULL,'Available',NULL,5,8,'Full-time',NULL,NULL,'Active','2026-11-08 02:25:34','2026-11-11 02:55:15'),(3,6,'Dr. Ana Reyes','FAC-003','Ana',NULL,'Reyes','ana.reyes@example.com',NULL,'Computer Science',2,'Research Adviser',NULL,'Bachelor of Science in Computer Science',2,'Artificial intelligence, student support, machine learning','Artificial Intelligence',10,NULL,'Available',NULL,5,8,'Full-time',NULL,NULL,'Active','2026-11-08 02:25:34','2026-11-11 02:55:15'),(4,NULL,'Dr. John Villanueva','FAC-004','John',NULL,'Villanueva','john.villanueva@example.test',NULL,'Information Technology',1,'Research Panelist',NULL,'Bachelor of Science in Information Technology',1,'E-commerce, business systems, user experience','Information Systems',8,NULL,'Available',NULL,5,8,'Full-time',NULL,NULL,'Active','2026-11-08 02:25:34','2026-11-11 02:55:15'),(5,NULL,'Dr. Lena Cruz','FAC-005','Lena',NULL,'Cruz','lena.cruz@example.test',NULL,'Computer Science',2,'Research Adviser',NULL,'Bachelor of Science in Computer Science',2,'Cybersecurity, network security, phishing detection, secure web applications','Cybersecurity',9,NULL,'Available',NULL,5,8,'Full-time',NULL,NULL,'Active','2026-11-08 02:25:34','2026-11-11 02:55:15'),(6,NULL,'Prof. Rafael Mendoza','FAC-006','Rafael',NULL,'Mendoza','rafael.mendoza@example.test',NULL,'Information Technology',1,'Research Adviser',NULL,'Bachelor of Science in Information Technology',1,'Data analytics, predictive modeling, machine learning, statistics','Data Analytics',11,NULL,'Available',NULL,5,8,'Full-time',NULL,NULL,'Active','2026-11-08 02:25:34','2026-11-11 02:55:15');
/*!40000 ALTER TABLE `advisers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `announcements`
--

DROP TABLE IF EXISTS `announcements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `announcements` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(200) NOT NULL,
  `body` text NOT NULL,
  `category` varchar(100) DEFAULT 'General',
  `priority` enum('Normal','Important','Urgent') DEFAULT 'Normal',
  `published_by` varchar(150) DEFAULT NULL,
  `publish_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `status` enum('Draft','Published','Archived') DEFAULT 'Published',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `announcements`
--

LOCK TABLES `announcements` WRITE;
/*!40000 ALTER TABLE `announcements` DISABLE KEYS */;
INSERT INTO `announcements` VALUES (1,'Welcome to the Student Management System','Welcome to your student portal. Check this page regularly for important announcements.','General','Normal','CRAD Administrator','2026-11-08',NULL,'Published','2026-11-08 02:25:34','2026-11-08 02:25:34'),(2,'Research Defense Scheduling','Students may now view their research defense schedule, assigned panel, date, time, and room through the CRAD Research Defense Scheduling System.','Research','Important','CRAD Administrator','2026-11-08',NULL,'Published','2026-11-08 02:25:34','2026-11-08 02:25:34'),(3,'Defense Documents','Students are required to upload their required research defense documents before the scheduled defense date.','Research','Important','CRAD Administrator','2026-11-08',NULL,'Published','2026-11-08 02:25:34','2026-11-08 02:25:34');
/*!40000 ALTER TABLE `announcements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assignment_history`
--

DROP TABLE IF EXISTS `assignment_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assignment_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `proposal_id` int(10) unsigned NOT NULL,
  `adviser_id` int(10) unsigned DEFAULT NULL,
  `adviser_name` varchar(150) NOT NULL,
  `assignment_role` enum('Adviser','Panel Chairperson','Panel Member') NOT NULL,
  `action` enum('Assigned','Removed','Role Changed') NOT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `performed_by` int(10) unsigned DEFAULT NULL,
  `performed_by_name` varchar(150) DEFAULT NULL,
  `performed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_assign_hist_proposal` (`proposal_id`,`performed_at`),
  KEY `idx_assign_hist_adviser` (`adviser_id`),
  KEY `fk_assign_hist_user` (`performed_by`),
  CONSTRAINT `fk_assign_hist_adviser` FOREIGN KEY (`adviser_id`) REFERENCES `advisers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_assign_hist_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_assign_hist_user` FOREIGN KEY (`performed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assignment_history`
--

LOCK TABLES `assignment_history` WRITE;
/*!40000 ALTER TABLE `assignment_history` DISABLE KEYS */;
INSERT INTO `assignment_history` VALUES (1,3,5,'Dr. Lena Cruz','Adviser','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(2,4,1,'Dr. Maria Santos','Adviser','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(3,5,6,'Prof. Rafael Mendoza','Adviser','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(4,6,2,'Prof. Carlo Ramirez','Adviser','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(5,8,3,'Dr. Ana Reyes','Adviser','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(8,3,1,'Dr. Maria Santos','Panel Member','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(9,3,2,'Prof. Carlo Ramirez','Panel Member','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(10,5,3,'Dr. Ana Reyes','Panel Member','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(11,5,4,'Dr. John Villanueva','Panel Member','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(12,6,1,'Dr. Maria Santos','Panel Member','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(13,6,3,'Dr. Ana Reyes','Panel Member','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(14,6,4,'Dr. John Villanueva','Panel Member','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(15,8,1,'Dr. Maria Santos','Panel Member','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(16,8,2,'Prof. Carlo Ramirez','Panel Member','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34'),(17,8,4,'Dr. John Villanueva','Panel Member','Assigned','Recorded before the revised workflow',NULL,NULL,'2026-11-08 10:25:34');
/*!40000 ALTER TABLE `assignment_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `attendance`
--

DROP TABLE IF EXISTS `attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `subject_id` int(10) unsigned NOT NULL,
  `attendance_date` date NOT NULL,
  `status` enum('Present','Absent','Late','Excused') NOT NULL DEFAULT 'Present',
  `remarks` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_attendance_user` (`user_id`),
  KEY `idx_attendance_subject` (`subject_id`),
  KEY `idx_attendance_date` (`attendance_date`),
  CONSTRAINT `fk_attendance_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_attendance_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `attendance`
--

LOCK TABLES `attendance` WRITE;
/*!40000 ALTER TABLE `attendance` DISABLE KEYS */;
/*!40000 ALTER TABLE `attendance` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `username` varchar(150) DEFAULT NULL,
  `role` varchar(50) DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `module` varchar(80) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_module` (`module`),
  KEY `idx_audit_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=358 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_logs`
--

LOCK TABLES `audit_logs` WRITE;
/*!40000 ALTER TABLE `audit_logs` DISABLE KEYS */;
INSERT INTO `audit_logs` VALUES (353,NULL,'nobody_here',NULL,'password.reset_unknown','auth','Reset requested for an unknown or inactive account: nobody_here','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/156.0.0.0 Safari/537.36','2026-11-12 09:39:15'),(357,33,'smtp_check','Student','otp.sent','auth','Code sent to em••••••••••••••@gmail.com','::1','curl/8.14.1','2026-11-13 10:27:39');
/*!40000 ALTER TABLE `audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `class_schedules`
--

DROP TABLE IF EXISTS `class_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `class_schedules` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `subject_id` int(10) unsigned NOT NULL,
  `academic_term_id` int(10) unsigned NOT NULL,
  `instructor` varchar(150) DEFAULT NULL,
  `room` varchar(100) DEFAULT NULL,
  `day` varchar(30) DEFAULT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `section_name` varchar(100) DEFAULT NULL,
  `status` enum('Active','Inactive') DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_schedule_subject` (`subject_id`),
  KEY `fk_schedule_term` (`academic_term_id`),
  CONSTRAINT `fk_schedule_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_schedule_term` FOREIGN KEY (`academic_term_id`) REFERENCES `academic_terms` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `class_schedules`
--

LOCK TABLES `class_schedules` WRITE;
/*!40000 ALTER TABLE `class_schedules` DISABLE KEYS */;
INSERT INTO `class_schedules` VALUES (1,7,3,'Juan Dela Cruz','IT-101','MWF','08:00:00','10:00:00','IT-1A','Active','2026-11-08 02:25:34'),(2,8,3,'Juan Dela Cruz','IT-102','TTh','13:00:00','15:00:00','IT-1B','Active','2026-11-08 02:25:34');
/*!40000 ALTER TABLE `class_schedules` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `defense_notifications`
--

DROP TABLE IF EXISTS `defense_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `defense_notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `defense_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `notification_type` enum('Schedule Created','Schedule Updated','Confirmed','Rescheduled','Cancelled','Reminder','Panel Confirmation','Document Uploaded','Defense Completed') NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `notification_date` datetime DEFAULT current_timestamp(),
  `is_read` tinyint(1) DEFAULT 0,
  `sent_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_defense_notification_defense` (`defense_id`),
  KEY `idx_defense_notification_user` (`user_id`),
  KEY `idx_defense_notification_read` (`is_read`),
  KEY `idx_defense_notification_date` (`notification_date`),
  CONSTRAINT `fk_defense_notification_defense` FOREIGN KEY (`defense_id`) REFERENCES `defense_schedules` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_defense_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `defense_notifications`
--

LOCK TABLES `defense_notifications` WRITE;
/*!40000 ALTER TABLE `defense_notifications` DISABLE KEYS */;
INSERT INTO `defense_notifications` VALUES (1,1,1,'Schedule Created','Defense Scheduled','Your proposal defense has been scheduled for September 15, 2026 at 9:00 AM in Research Room 101.','2026-11-08 10:25:34',0,'2026-11-08 10:25:34','2026-11-08 02:25:34'),(2,1,1,'Reminder','Upcoming Proposal Defense','Reminder: Your proposal defense is scheduled on September 15, 2026.','2026-09-14 09:00:00',0,NULL,'2026-11-08 02:25:34'),(3,2,NULL,'Schedule Created','Final Defense Scheduled','The final defense for AI-Based Student Support System is scheduled on September 18, 2026.','2026-11-08 10:25:34',0,'2026-11-08 10:25:34','2026-11-08 02:25:34'),(4,3,NULL,'Panel Confirmation','Panel Confirmation Required','Please confirm your availability for the Online Research Document Management System proposal defense.','2026-11-08 10:25:34',0,NULL,'2026-11-08 02:25:34');
/*!40000 ALTER TABLE `defense_notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `defense_panel_comments`
--

DROP TABLE IF EXISTS `defense_panel_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `defense_panel_comments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `defense_id` int(10) unsigned NOT NULL,
  `author_id` int(10) unsigned DEFAULT NULL,
  `author_name` varchar(150) NOT NULL,
  `author_role` varchar(50) DEFAULT NULL,
  `comment` text NOT NULL,
  `recommendation` enum('Approve','Approve with Revisions','Re-defense','No Recommendation') NOT NULL DEFAULT 'No Recommendation',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_panel_comment_defense` (`defense_id`),
  KEY `fk_panel_comment_user` (`author_id`),
  CONSTRAINT `fk_panel_comment_defense` FOREIGN KEY (`defense_id`) REFERENCES `defense_schedules` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_panel_comment_user` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `defense_panel_comments`
--

LOCK TABLES `defense_panel_comments` WRITE;
/*!40000 ALTER TABLE `defense_panel_comments` DISABLE KEYS */;
/*!40000 ALTER TABLE `defense_panel_comments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `defense_panelists`
--

DROP TABLE IF EXISTS `defense_panelists`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `defense_panelists` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `defense_id` int(10) unsigned NOT NULL,
  `adviser_id` int(10) unsigned DEFAULT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `panelist_name` varchar(150) NOT NULL,
  `panelist_role` enum('Panel Chair','Panel Member','Adviser','External Panelist') DEFAULT 'Panel Member',
  `email` varchar(150) DEFAULT NULL,
  `contact_number` varchar(30) DEFAULT NULL,
  `availability_status` enum('Available','Busy','Checking','Confirmed','Declined') DEFAULT 'Checking',
  `response_date` datetime DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_panelist_defense` (`defense_id`),
  KEY `idx_panelist_status` (`availability_status`),
  KEY `idx_panelist_name` (`panelist_name`),
  KEY `idx_panelist_adviser` (`adviser_id`),
  KEY `idx_panelist_user` (`user_id`),
  CONSTRAINT `fk_panelist_adviser` FOREIGN KEY (`adviser_id`) REFERENCES `advisers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_panelist_defense` FOREIGN KEY (`defense_id`) REFERENCES `defense_schedules` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_panelist_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `defense_panelists`
--

LOCK TABLES `defense_panelists` WRITE;
/*!40000 ALTER TABLE `defense_panelists` DISABLE KEYS */;
INSERT INTO `defense_panelists` VALUES (1,1,1,4,'Dr. Maria Santos','Panel Chair','maria.santos@example.com','09170000001','Confirmed','2026-11-08 10:25:34','Confirmed for proposal defense.','2026-11-08 02:25:34','2026-11-11 02:55:15'),(2,1,2,5,'Prof. Carlo Ramirez','Panel Member','carlo.ramirez@example.com','09170000002','Confirmed','2026-11-08 10:25:34','Available.','2026-11-08 02:25:34','2026-11-11 02:55:15'),(3,1,3,6,'Dr. Ana Reyes','Panel Member','ana.reyes@example.com','09170000003','Available',NULL,NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15'),(4,2,2,5,'Prof. Carlo Ramirez','Panel Chair','carlo.ramirez@example.com','09170000002','Confirmed','2026-11-08 10:25:34','Confirmed for final defense.','2026-11-08 02:25:34','2026-11-11 02:55:15'),(5,2,1,4,'Dr. Maria Santos','Panel Member','maria.santos@example.com','09170000001','Available',NULL,NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15'),(6,2,3,6,'Dr. Ana Reyes','Panel Member','ana.reyes@example.com','09170000003','Checking',NULL,'Waiting for confirmation.','2026-11-08 02:25:34','2026-11-11 02:55:15'),(7,3,3,6,'Dr. Ana Reyes','Panel Chair','ana.reyes@example.com','09170000003','Checking',NULL,NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15'),(8,3,1,4,'Dr. Maria Santos','Panel Member','maria.santos@example.com','09170000001','Available',NULL,NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15'),(9,3,2,5,'Prof. Carlo Ramirez','Panel Member','carlo.ramirez@example.com','09170000002','Busy',NULL,'Has another activity at this time.','2026-11-08 02:25:34','2026-11-11 02:55:15'),(10,4,1,4,'Dr. Maria Santos','Panel Chair','maria.santos@example.com','09170000001','Available',NULL,NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15'),(11,4,2,5,'Prof. Carlo Ramirez','Panel Member','carlo.ramirez@example.com','09170000002','Available',NULL,NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15'),(12,4,3,6,'Dr. Ana Reyes','Panel Member','ana.reyes@example.com','09170000003','Confirmed','2026-11-08 10:25:34',NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15');
/*!40000 ALTER TABLE `defense_panelists` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `defense_panels`
--

DROP TABLE IF EXISTS `defense_panels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `defense_panels` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `panel_name` varchar(150) NOT NULL,
  `chairperson` varchar(150) NOT NULL,
  `department` varchar(150) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `status` enum('Active','Inactive') DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_panel_name` (`panel_name`),
  KEY `idx_panel_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `defense_panels`
--

LOCK TABLES `defense_panels` WRITE;
/*!40000 ALTER TABLE `defense_panels` DISABLE KEYS */;
INSERT INTO `defense_panels` VALUES (1,'Panel A','Dr. Maria Santos','Information Technology','Research defense panel for Information Technology students.','Active','2026-11-08 02:25:34','2026-11-08 02:25:34'),(2,'Panel B','Prof. Carlo Ramirez','Information Technology','Research defense panel specializing in software and systems.','Active','2026-11-08 02:25:34','2026-11-08 02:25:34'),(3,'Panel C','Dr. Ana Reyes','Information Technology','Research defense panel specializing in AI and emerging technologies.','Active','2026-11-08 02:25:34','2026-11-08 02:25:34');
/*!40000 ALTER TABLE `defense_panels` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `defense_requests`
--

DROP TABLE IF EXISTS `defense_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `defense_requests` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reference_no` varchar(30) NOT NULL,
  `proposal_id` int(10) unsigned NOT NULL,
  `defense_type` enum('Proposal','Final') NOT NULL,
  `requested_by` int(10) unsigned DEFAULT NULL,
  `preferred_date` date DEFAULT NULL,
  `alternate_date` date DEFAULT NULL,
  `preferred_time` varchar(30) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `eligibility_json` text DEFAULT NULL,
  `status` enum('Submitted','Under Evaluation','Approved','Returned','Scheduled','Cancelled') NOT NULL DEFAULT 'Submitted',
  `decision_remarks` text DEFAULT NULL,
  `decided_by` int(10) unsigned DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_defense_request_ref` (`reference_no`),
  KEY `idx_defense_request_status` (`status`),
  KEY `idx_defense_request_proposal` (`proposal_id`),
  KEY `fk_defense_request_user` (`requested_by`),
  KEY `fk_defense_request_decider` (`decided_by`),
  CONSTRAINT `fk_defense_request_decider` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_defense_request_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_defense_request_user` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `defense_requests`
--

LOCK TABLES `defense_requests` WRITE;
/*!40000 ALTER TABLE `defense_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `defense_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `defense_results`
--

DROP TABLE IF EXISTS `defense_results`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `defense_results` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `defense_id` int(10) unsigned NOT NULL,
  `outcome` enum('Passed','Passed with Minor Revisions','Passed with Major Revisions','Re-defense Required','Deferred') NOT NULL,
  `score` decimal(5,2) DEFAULT NULL,
  `summary` text DEFAULT NULL,
  `revision_deadline` date DEFAULT NULL,
  `recorded_by` int(10) unsigned DEFAULT NULL,
  `recorded_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_defense_result` (`defense_id`),
  KEY `fk_defense_result_user` (`recorded_by`),
  CONSTRAINT `fk_defense_result_defense` FOREIGN KEY (`defense_id`) REFERENCES `defense_schedules` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_defense_result_user` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `defense_results`
--

LOCK TABLES `defense_results` WRITE;
/*!40000 ALTER TABLE `defense_results` DISABLE KEYS */;
/*!40000 ALTER TABLE `defense_results` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `defense_schedule_history`
--

DROP TABLE IF EXISTS `defense_schedule_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `defense_schedule_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `defense_id` int(10) unsigned NOT NULL,
  `change_type` varchar(40) NOT NULL,
  `details` text DEFAULT NULL,
  `reason` varchar(500) DEFAULT NULL,
  `changed_by` int(10) unsigned DEFAULT NULL,
  `changed_by_name` varchar(150) DEFAULT NULL,
  `changed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_defense_hist` (`defense_id`,`changed_at`),
  KEY `fk_defense_hist_user` (`changed_by`),
  CONSTRAINT `fk_defense_hist_defense` FOREIGN KEY (`defense_id`) REFERENCES `defense_schedules` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_defense_hist_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `defense_schedule_history`
--

LOCK TABLES `defense_schedule_history` WRITE;
/*!40000 ALTER TABLE `defense_schedule_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `defense_schedule_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `defense_schedules`
--

DROP TABLE IF EXISTS `defense_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `defense_schedules` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `proposal_id` int(10) unsigned DEFAULT NULL,
  `request_id` int(10) unsigned DEFAULT NULL,
  `academic_term_id` int(10) unsigned DEFAULT NULL,
  `panel_id` int(10) unsigned DEFAULT NULL,
  `panel` text DEFAULT NULL,
  `research_title` varchar(500) NOT NULL,
  `researcher_name` varchar(200) NOT NULL,
  `research_proposal` varchar(500) DEFAULT NULL,
  `researcher` varchar(200) DEFAULT NULL,
  `course` varchar(150) DEFAULT NULL,
  `year_level` varchar(50) DEFAULT NULL,
  `section_name` varchar(100) DEFAULT NULL,
  `defense_type` enum('Proposal','Final','Proposal Defense','Final Defense') NOT NULL DEFAULT 'Proposal',
  `defense_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `defense_room` varchar(150) NOT NULL,
  `venue_id` int(10) unsigned DEFAULT NULL,
  `meeting_link` varchar(500) DEFAULT NULL,
  `defense_description` text DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `status` enum('Pending','Scheduled','Confirmed','Completed','Cancelled','Rescheduled') NOT NULL DEFAULT 'Pending',
  `defense_document` varchar(500) DEFAULT NULL,
  `defense_document_name` varchar(255) DEFAULT NULL,
  `defense_document_type` varchar(100) DEFAULT NULL,
  `defense_document_size` int(10) unsigned DEFAULT NULL,
  `document_uploaded_at` datetime DEFAULT NULL,
  `scheduled_by` int(10) unsigned DEFAULT NULL,
  `scheduled_at` datetime DEFAULT current_timestamp(),
  `confirmed_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancellation_reason` text DEFAULT NULL,
  `previous_defense_date` date DEFAULT NULL,
  `previous_start_time` time DEFAULT NULL,
  `previous_end_time` time DEFAULT NULL,
  `reschedule_reason` text DEFAULT NULL,
  `reminder_sent` tinyint(1) NOT NULL DEFAULT 0,
  `reminder_date` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `adviser_name` varchar(200) DEFAULT NULL,
  `semester` varchar(50) DEFAULT NULL,
  `defense_mode` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_defense_user` (`user_id`),
  KEY `idx_defense_term` (`academic_term_id`),
  KEY `idx_defense_panel` (`panel_id`),
  KEY `idx_defense_date` (`defense_date`),
  KEY `idx_defense_datetime` (`defense_date`,`start_time`,`end_time`),
  KEY `idx_defense_type` (`defense_type`),
  KEY `idx_defense_status` (`status`),
  KEY `idx_defense_room` (`defense_room`),
  KEY `idx_defense_researcher` (`researcher_name`),
  KEY `idx_defense_researcher_compat` (`researcher`),
  KEY `idx_defense_research_proposal` (`research_proposal`),
  KEY `idx_defense_reminder` (`reminder_date`,`reminder_sent`),
  KEY `fk_defense_scheduler` (`scheduled_by`),
  KEY `idx_defense_proposal` (`proposal_id`),
  KEY `idx_defense_request` (`request_id`),
  KEY `idx_defense_venue` (`venue_id`),
  CONSTRAINT `fk_defense_panel` FOREIGN KEY (`panel_id`) REFERENCES `defense_panels` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_defense_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_defense_request` FOREIGN KEY (`request_id`) REFERENCES `defense_requests` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_defense_scheduler` FOREIGN KEY (`scheduled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_defense_term` FOREIGN KEY (`academic_term_id`) REFERENCES `academic_terms` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_defense_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_defense_venue` FOREIGN KEY (`venue_id`) REFERENCES `defense_venues` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_defense_time` CHECK (`end_time` > `start_time`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `defense_schedules`
--

LOCK TABLES `defense_schedules` WRITE;
/*!40000 ALTER TABLE `defense_schedules` DISABLE KEYS */;
INSERT INTO `defense_schedules` VALUES (1,1,NULL,NULL,3,1,'Dr. Maria Santos, Prof. Carlo Ramirez, Dr. Ana Reyes','Smart Campus Attendance System','Juan Dela Cruz','Smart Campus Attendance System','Juan Dela Cruz','Bachelor of Science in Information Technology','4th Year','BSIT-4A','Proposal','2026-09-15','09:00:00','10:00:00','Research Room 101',2,NULL,'Proposal defense for the Smart Campus Attendance System.','Bring three printed copies of the proposal.','Confirmed',NULL,NULL,NULL,NULL,NULL,2,'2026-11-08 10:25:34',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15',NULL,NULL,NULL),(2,NULL,NULL,NULL,3,2,'Prof. Carlo Ramirez, Dr. Maria Santos, Dr. Ana Reyes','AI-Based Student Support System','Patricia Gomez','AI-Based Student Support System','Patricia Gomez','Bachelor of Science in Computer Science','4th Year','BSCS-4A','Final','2026-09-18','13:00:00','14:30:00','AVR 1',1,NULL,'Final defense for the AI-Based Student Support System.','Final manuscript required.','Scheduled',NULL,NULL,NULL,NULL,NULL,2,'2026-11-08 10:25:34',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15',NULL,NULL,NULL),(3,NULL,NULL,NULL,3,3,'Dr. Ana Reyes, Dr. Maria Santos, Prof. Carlo Ramirez','Online Research Document Management System','Mark Villanueva','Online Research Document Management System','Mark Villanueva','Bachelor of Science in Information Technology','4th Year','BSIT-4B','Proposal','2026-09-22','10:00:00','11:00:00','Research Room 102',3,NULL,'Proposal defense for a research document management platform.',NULL,'Pending',NULL,NULL,NULL,NULL,NULL,2,'2026-11-08 10:25:34',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15',NULL,NULL,NULL),(4,NULL,NULL,NULL,3,1,'Dr. Maria Santos, Prof. Carlo Ramirez, Dr. Ana Reyes','Smart Learning Analytics Platform','Angela Cruz','Smart Learning Analytics Platform','Angela Cruz','Bachelor of Science in Information Technology','4th Year','BSIT-4A','Final','2026-09-25','14:00:00','15:30:00','Research Room 101',2,NULL,'Final defense for the Smart Learning Analytics Platform.',NULL,'Scheduled',NULL,NULL,NULL,NULL,NULL,2,'2026-11-08 10:25:34',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15',NULL,NULL,NULL),(5,2,6,NULL,NULL,NULL,'','Library Management System with QR Tracking','Kyle Tan',NULL,NULL,'Bachelor of Science in Information Technology','4th Year','BSIT-4A','Proposal','2026-11-23','09:00:00','10:00:00','Research Room 102',3,NULL,'Scheduled sample proposal defense.',NULL,'Scheduled',NULL,NULL,NULL,NULL,NULL,NULL,'2026-11-08 10:25:34',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15',NULL,NULL,NULL),(6,2,8,NULL,NULL,NULL,'','AI-Powered Chatbot for Student Support','Patricia Gomez',NULL,NULL,'Bachelor of Science in Computer Science','4th Year','BSCS-4A','Final','2026-10-29','13:00:00','14:30:00','Research Room 101',2,NULL,'Completed sample final defense.',NULL,'Completed',NULL,NULL,NULL,NULL,NULL,NULL,'2026-11-08 10:25:34',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,'2026-11-08 02:25:34','2026-11-11 02:55:15',NULL,NULL,NULL);
/*!40000 ALTER TABLE `defense_schedules` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `defense_venues`
--

DROP TABLE IF EXISTS `defense_venues`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `defense_venues` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `building` varchar(150) DEFAULT NULL,
  `capacity` smallint(5) unsigned DEFAULT NULL,
  `venue_type` enum('Room','Online','Hybrid') NOT NULL DEFAULT 'Room',
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `notes` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_venue_name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `defense_venues`
--

LOCK TABLES `defense_venues` WRITE;
/*!40000 ALTER TABLE `defense_venues` DISABLE KEYS */;
INSERT INTO `defense_venues` VALUES (1,'AVR 1',NULL,30,'Room','Active',NULL,'2026-11-11 10:55:15'),(2,'Research Room 101',NULL,30,'Room','Active',NULL,'2026-11-11 10:55:15'),(3,'Research Room 102',NULL,30,'Room','Active',NULL,'2026-11-11 10:55:15'),(4,'Online (Video Conference)',NULL,NULL,'Online','Active','Meeting link is recorded on each schedule.','2026-11-11 10:55:15');
/*!40000 ALTER TABLE `defense_venues` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `departments`
--

DROP TABLE IF EXISTS `departments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `departments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `name` varchar(150) NOT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_department_code` (`code`),
  UNIQUE KEY `uq_department_name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `departments`
--

LOCK TABLES `departments` WRITE;
/*!40000 ALTER TABLE `departments` DISABLE KEYS */;
INSERT INTO `departments` VALUES (1,'IT','Information Technology','Active','2026-11-11 10:55:15'),(2,'CS','Computer Science','Active','2026-11-11 10:55:15'),(3,'IS','Information Systems','Active','2026-11-11 10:55:15');
/*!40000 ALTER TABLE `departments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `document_activity`
--

DROP TABLE IF EXISTS `document_activity`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `document_activity` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `document_id` int(10) unsigned NOT NULL,
  `action` varchar(60) NOT NULL,
  `details` varchar(500) DEFAULT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `user_name` varchar(150) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_doc_activity` (`document_id`,`created_at`),
  KEY `fk_doc_activity_user` (`user_id`),
  CONSTRAINT `fk_doc_activity_doc` FOREIGN KEY (`document_id`) REFERENCES `repository_documents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_doc_activity_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `document_activity`
--

LOCK TABLES `document_activity` WRITE;
/*!40000 ALTER TABLE `document_activity` DISABLE KEYS */;
/*!40000 ALTER TABLE `document_activity` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `enrollment_subjects`
--

DROP TABLE IF EXISTS `enrollment_subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `enrollment_subjects` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `enrollment_id` int(10) unsigned NOT NULL,
  `subject_id` int(10) unsigned NOT NULL,
  `schedule_id` int(10) unsigned DEFAULT NULL,
  `status` enum('Enrolled','Dropped','Completed') DEFAULT 'Enrolled',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_enrollment_subject` (`enrollment_id`,`subject_id`),
  KEY `fk_es_subject` (`subject_id`),
  KEY `fk_es_schedule` (`schedule_id`),
  CONSTRAINT `fk_es_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_es_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `class_schedules` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_es_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `enrollment_subjects`
--

LOCK TABLES `enrollment_subjects` WRITE;
/*!40000 ALTER TABLE `enrollment_subjects` DISABLE KEYS */;
/*!40000 ALTER TABLE `enrollment_subjects` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `enrollments`
--

DROP TABLE IF EXISTS `enrollments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `enrollments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `academic_term_id` int(10) unsigned DEFAULT NULL,
  `academic_year` varchar(30) DEFAULT NULL,
  `semester` varchar(50) DEFAULT NULL,
  `year_level` varchar(50) DEFAULT NULL,
  `section_name` varchar(100) DEFAULT NULL,
  `status` enum('Pending','Enrolled','Approved','Dropped','Completed','Cancelled') DEFAULT 'Pending',
  `enrolled_at` date DEFAULT NULL,
  `approved_at` date DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_enrollment_user` (`user_id`),
  KEY `idx_enrollment_term` (`academic_term_id`),
  CONSTRAINT `fk_enrollment_term` FOREIGN KEY (`academic_term_id`) REFERENCES `academic_terms` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_enrollment_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `enrollments`
--

LOCK TABLES `enrollments` WRITE;
/*!40000 ALTER TABLE `enrollments` DISABLE KEYS */;
INSERT INTO `enrollments` VALUES (1,2,3,'2026-2027','First Semester','4th Year','BSIT-4A','Enrolled','2026-11-08',NULL,NULL,'2026-11-08 02:25:34','2026-11-08 02:25:34');
/*!40000 ALTER TABLE `enrollments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `faculty`
--

DROP TABLE IF EXISTS `faculty`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `faculty` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `faculty_id` varchar(50) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `contact_number` varchar(50) DEFAULT NULL,
  `department` varchar(150) DEFAULT NULL,
  `position` varchar(100) DEFAULT NULL,
  `specialization` varchar(200) DEFAULT NULL,
  `employment_type` varchar(50) DEFAULT NULL,
  `date_hired` date DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `faculty_id` (`faculty_id`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_faculty_department` (`department`),
  KEY `idx_faculty_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `faculty`
--

LOCK TABLES `faculty` WRITE;
/*!40000 ALTER TABLE `faculty` DISABLE KEYS */;
INSERT INTO `faculty` VALUES (1,'FAC-001','Juan','Dela','Cruz','juan.delacruz@example.test','09XX XXX 0001','IT','Professor','Computer Science, Web Development','Full-time','2018-06-01','Active','2026-11-08 02:25:33','2026-11-08 02:25:33'),(2,'FAC-002','Maria',NULL,'Santos','maria.santos@example.test','09XX XXX 0002','Business','Instructor','Business Administration','Full-time','2020-08-15','Active','2026-11-08 02:25:33','2026-11-08 02:25:33'),(3,'FAC-003','Pedro',NULL,'Reyes','pedro.reyes@example.test','09XX XXX 0003','Education','Assistant Professor','Curriculum Development','Full-time','2017-06-01','Inactive','2026-11-08 02:25:33','2026-11-08 02:25:33'),(4,'FAC-004','Liza',NULL,'Moreno','liza.moreno@example.test','09XX XXX 0004','Nursing','Instructor','Clinical Nursing','Full-time','2021-01-10','Active','2026-11-08 02:25:33','2026-11-08 02:25:33'),(5,'FAC-005','Carlos',NULL,'Ramirez','carlos.ramirez@example.test','09XX XXX 0005','Engineering','Professor','Civil Engineering','Full-time','2016-06-01','Active','2026-11-08 02:25:33','2026-11-08 02:25:33'),(6,'FAC-006','Angela',NULL,'Garcia','angela.garcia@example.test','09XX XXX 0006','IT','Instructor','Database Systems','Full-time','2022-08-01','Active','2026-11-08 02:25:33','2026-11-08 02:25:33'),(7,'FAC-007','Daniel',NULL,'Cruz','daniel.cruz@example.test','09XX XXX 0007','Business','Assistant Professor','Finance','Full-time','2019-06-01','Active','2026-11-08 02:25:33','2026-11-08 02:25:33'),(8,'FAC-008','Theresa',NULL,'Lopez','theresa.lopez@example.test','09XX XXX 0008','Arts & Design','Instructor','Graphic Design','Part-time','2020-08-15','Inactive','2026-11-08 02:25:33','2026-11-08 02:25:33'),(9,'FAC-009','Rafael',NULL,'Santos','rafael.santos@example.test','09XX XXX 0009','Engineering','Professor','Electrical Engineering','Full-time','2015-06-01','Active','2026-11-08 02:25:33','2026-11-08 02:25:33'),(10,'FAC-010','Patricia',NULL,'Villanueva','patricia.villanueva@example.test','09XX XXX 0010','Education','Instructor','Early Childhood Education','Full-time','2023-01-10','Active','2026-11-08 02:25:33','2026-11-08 02:25:33'),(11,'FAC-011','Miguel',NULL,'Bautista','miguel.bautista@example.test','09XX XXX 0011','Nursing','Associate Professor','Community Health','Full-time','2018-08-01','Active','2026-11-08 02:25:33','2026-11-08 02:25:33'),(12,'FAC-012','Sofia',NULL,'Mendoza','sofia.mendoza@example.test','09XX XXX 0012','Arts & Design','Instructor','Multimedia Arts','Part-time','2024-01-10','Active','2026-11-08 02:25:33','2026-11-08 02:25:33');
/*!40000 ALTER TABLE `faculty` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `funding_application_documents`
--

DROP TABLE IF EXISTS `funding_application_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `funding_application_documents` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `application_id` int(10) unsigned NOT NULL,
  `requirement_type_id` int(10) unsigned DEFAULT NULL,
  `title` varchar(200) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `stored_filename` varchar(64) NOT NULL,
  `file_size` int(10) unsigned DEFAULT NULL,
  `mime_type` varchar(100) DEFAULT NULL,
  `uploaded_by` int(10) unsigned DEFAULT NULL,
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_funding_doc_app` (`application_id`),
  KEY `fk_funding_doc_req` (`requirement_type_id`),
  KEY `fk_funding_doc_user` (`uploaded_by`),
  CONSTRAINT `fk_funding_doc_app` FOREIGN KEY (`application_id`) REFERENCES `funding_applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_funding_doc_req` FOREIGN KEY (`requirement_type_id`) REFERENCES `requirement_types` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_funding_doc_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `funding_application_documents`
--

LOCK TABLES `funding_application_documents` WRITE;
/*!40000 ALTER TABLE `funding_application_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `funding_application_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `funding_applications`
--

DROP TABLE IF EXISTS `funding_applications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `funding_applications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reference_no` varchar(30) NOT NULL,
  `opportunity_id` int(10) unsigned NOT NULL,
  `proposal_id` int(10) unsigned NOT NULL,
  `applicant_id` int(10) unsigned DEFAULT NULL,
  `requested_amount` decimal(12,2) NOT NULL,
  `justification` text NOT NULL,
  `status` enum('Draft','Submitted','Under Review','For Compliance','Approved','Not Approved','Withdrawn') NOT NULL DEFAULT 'Draft',
  `approved_amount` decimal(12,2) DEFAULT NULL,
  `decision_remarks` text DEFAULT NULL,
  `decided_by` int(10) unsigned DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_funding_reference` (`reference_no`),
  KEY `idx_funding_status` (`status`),
  KEY `idx_funding_proposal` (`proposal_id`),
  KEY `fk_funding_opportunity` (`opportunity_id`),
  KEY `fk_funding_applicant` (`applicant_id`),
  KEY `fk_funding_decider` (`decided_by`),
  CONSTRAINT `fk_funding_applicant` FOREIGN KEY (`applicant_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_funding_decider` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_funding_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `funding_opportunities` (`id`),
  CONSTRAINT `fk_funding_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `funding_applications`
--

LOCK TABLES `funding_applications` WRITE;
/*!40000 ALTER TABLE `funding_applications` DISABLE KEYS */;
/*!40000 ALTER TABLE `funding_applications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `funding_opportunities`
--

DROP TABLE IF EXISTS `funding_opportunities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `funding_opportunities` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(200) NOT NULL,
  `sponsor` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `guidelines` text DEFAULT NULL,
  `eligibility` text DEFAULT NULL,
  `max_amount` decimal(12,2) DEFAULT NULL,
  `total_budget` decimal(14,2) DEFAULT NULL,
  `open_date` date DEFAULT NULL,
  `deadline` date DEFAULT NULL,
  `status` enum('Upcoming','Open','Closed','Archived') NOT NULL DEFAULT 'Open',
  `is_sample` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_opportunity_status` (`status`,`deadline`),
  KEY `fk_opportunity_user` (`created_by`),
  CONSTRAINT `fk_opportunity_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `funding_opportunities`
--

LOCK TABLES `funding_opportunities` WRITE;
/*!40000 ALTER TABLE `funding_opportunities` DISABLE KEYS */;
INSERT INTO `funding_opportunities` VALUES (1,'Undergraduate Research Grant','DOST-SEI (sample)','Support for undergraduate thesis and capstone projects in science and technology.','Submit the request letter, budget proposal and approved proposal.\nFunds are released by the funding agency, not by CRAD.','Approved research proposal; enrolled student group with an assigned adviser.',150000.00,1500000.00,'2026-08-01','2026-12-15','Open',1,NULL,'2026-11-11 10:55:16','2026-11-11 10:55:16'),(2,'Institutional Research Grant','CHED (sample)','Grant for faculty-led and student research with institutional impact.','Proposals must align with the institutional research agenda.','Faculty adviser endorsement required.',200000.00,2000000.00,'2026-09-01','2027-01-31','Open',1,NULL,'2026-11-11 10:55:16','2026-11-11 10:55:16'),(3,'Research Council Grant','NRCP (sample)','Support for research with national development relevance.','Follow the council\'s proposal format.','Approved proposal and ethics clearance when applicable.',100000.00,800000.00,'2027-01-15','2027-03-31','Upcoming',1,NULL,'2026-11-11 10:55:16','2026-11-11 10:55:16'),(4,'BCP Research Development Fund','Bestlink College of the Philippines (sample)','Internal fund for student and faculty research.','Requests are evaluated by the CRAD Office and the research committee.','Open to registered research projects of BCP.',75000.00,600000.00,'2026-06-01','2026-10-31','Closed',1,NULL,'2026-11-11 10:55:16','2026-11-11 10:55:16'),(5,'Industry-Academe Collaboration Grant','DOST-PCIEERD (sample)','Research done in partnership with an industry partner.','Include a memorandum of agreement with the partner.','Industry partner letter of support required.',250000.00,2500000.00,'2026-10-01','2027-02-28','Open',1,NULL,'2026-11-11 10:55:16','2026-11-11 10:55:16');
/*!40000 ALTER TABLE `funding_opportunities` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `funding_status_history`
--

DROP TABLE IF EXISTS `funding_status_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `funding_status_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `application_id` int(10) unsigned NOT NULL,
  `from_status` varchar(30) DEFAULT NULL,
  `to_status` varchar(30) NOT NULL,
  `remarks` text DEFAULT NULL,
  `changed_by` int(10) unsigned DEFAULT NULL,
  `changed_by_name` varchar(150) DEFAULT NULL,
  `changed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_funding_hist_app` (`application_id`,`changed_at`),
  KEY `fk_funding_hist_user` (`changed_by`),
  CONSTRAINT `fk_funding_hist_app` FOREIGN KEY (`application_id`) REFERENCES `funding_applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_funding_hist_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `funding_status_history`
--

LOCK TABLES `funding_status_history` WRITE;
/*!40000 ALTER TABLE `funding_status_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `funding_status_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `grades`
--

DROP TABLE IF EXISTS `grades`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `grades` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `subject_id` int(10) unsigned NOT NULL,
  `academic_term_id` int(10) unsigned DEFAULT NULL,
  `academic_year` varchar(30) DEFAULT NULL,
  `semester` varchar(50) DEFAULT NULL,
  `prelim` decimal(5,2) DEFAULT NULL,
  `midterm` decimal(5,2) DEFAULT NULL,
  `prefinal` decimal(5,2) DEFAULT NULL,
  `final` decimal(5,2) DEFAULT NULL,
  `final_grade` decimal(5,2) DEFAULT NULL,
  `equivalent` varchar(20) DEFAULT NULL,
  `remarks` varchar(100) DEFAULT NULL,
  `instructor` varchar(150) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_grade_user` (`user_id`),
  KEY `idx_grade_subject` (`subject_id`),
  KEY `idx_grade_term` (`academic_term_id`),
  CONSTRAINT `fk_grade_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_grade_term` FOREIGN KEY (`academic_term_id`) REFERENCES `academic_terms` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_grade_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `grades`
--

LOCK TABLES `grades` WRITE;
/*!40000 ALTER TABLE `grades` DISABLE KEYS */;
/*!40000 ALTER TABLE `grades` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `notification_type` varchar(50) DEFAULT 'General',
  `module` varchar(40) DEFAULT NULL,
  `reference_id` int(10) unsigned DEFAULT NULL,
  `link` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `notification_date` datetime DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `dedupe_key` varchar(150) DEFAULT NULL,
  `email_status` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notification_dedupe` (`dedupe_key`),
  KEY `idx_notification_user` (`user_id`),
  KEY `idx_notification_read` (`is_read`),
  KEY `idx_notification_user_read` (`user_id`,`is_read`),
  CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=97 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (1,1,'Defense Schedule','Your research proposal defense has been scheduled.','Defense',NULL,1,NULL,0,NULL,'2026-11-08 10:25:34','2026-11-08 02:25:34',NULL,NULL),(2,7,'Milestone overdue: Proposal review and approval','\"Smart Farming Soil Monitoring Dashboard\" – Proposal review and approval was due Oct 10, 2026.','Overdue','proposals',NULL,'research_project.php?id=1&tab=milestones',0,NULL,'2026-11-11 11:06:51','2026-11-11 03:06:51','ms-overdue:1:proposal_approval:2026-10-10:7',NULL),(3,7,'Milestone overdue: Proposal review and approval','\"IoT-Based Smart Attendance System\" – Proposal review and approval was due Oct 10, 2026.','Overdue','proposals',NULL,'research_project.php?id=2&tab=milestones',0,NULL,'2026-11-11 11:06:51','2026-11-11 03:06:51','ms-overdue:2:proposal_approval:2026-10-10:7',NULL),(4,8,'Milestone overdue: Proposal review and approval','\"Cybersecurity Awareness and Phishing Simulation Portal\" – Proposal review and approval was due Oct 10, 2026.','Overdue','proposals',NULL,'research_project.php?id=3&tab=milestones',0,NULL,'2026-11-11 11:06:51','2026-11-11 03:06:51','ms-overdue:3:proposal_approval:2026-10-10:8',NULL),(5,4,'Milestone overdue: Proposal review and approval','\"E-Commerce Website for Local Products\" – Proposal review and approval was due Oct 10, 2026.','Overdue','proposals',NULL,'research_project.php?id=4&tab=milestones',0,NULL,'2026-11-11 11:06:51','2026-11-11 03:06:51','ms-overdue:4:proposal_approval:2026-10-10:4',NULL),(6,8,'Milestone overdue: Proposal review and approval','\"E-Commerce Website for Local Products\" – Proposal review and approval was due Oct 10, 2026.','Overdue','proposals',NULL,'research_project.php?id=4&tab=milestones',0,NULL,'2026-11-11 11:06:51','2026-11-11 03:06:51','ms-overdue:4:proposal_approval:2026-10-10:8',NULL),(7,9,'Milestone overdue: Proposal review and approval','\"E-Commerce Website for Local Products\" – Proposal review and approval was due Oct 10, 2026.','Overdue','proposals',NULL,'research_project.php?id=4&tab=milestones',0,NULL,'2026-11-11 11:06:51','2026-11-11 03:06:51','ms-overdue:4:proposal_approval:2026-10-10:9',NULL),(8,7,'Milestone overdue: Proposal review and approval','\"Accessible Learning Resource Recommendation Portal\" – Proposal review and approval was due Oct 10, 2026.','Overdue','proposals',NULL,'research_project.php?id=7&tab=milestones',0,NULL,'2026-11-11 11:06:51','2026-11-11 03:06:51','ms-overdue:7:proposal_approval:2026-10-10:7',NULL),(9,10,'Milestone overdue: Proposal review and approval','\"Accessible Learning Resource Recommendation Portal\" – Proposal review and approval was due Oct 10, 2026.','Overdue','proposals',NULL,'research_project.php?id=7&tab=milestones',0,NULL,'2026-11-11 11:06:51','2026-11-11 03:06:51','ms-overdue:7:proposal_approval:2026-10-10:10',NULL),(10,2,'Milestone overdue: Proposal review and approval','\"Mobile Application for Campus Event Management System\" – Proposal review and approval was due Oct 10, 2026.','Overdue','proposals',NULL,'research_project.php?id=9&tab=milestones',0,NULL,'2026-11-11 11:06:51','2026-11-11 03:06:51','ms-overdue:9:proposal_approval:2026-10-10:2',NULL),(11,9,'Milestone overdue: Proposal review and approval','\"Mobile Application for Campus Event Management System\" – Proposal review and approval was due Oct 10, 2026.','Overdue','proposals',NULL,'research_project.php?id=9&tab=milestones',0,NULL,'2026-11-11 11:06:51','2026-11-11 03:06:51','ms-overdue:9:proposal_approval:2026-10-10:9',NULL);
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_resets`
--

DROP TABLE IF EXISTS `password_resets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_resets` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `code_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `used_at` datetime DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_reset_user` (`user_id`),
  CONSTRAINT `fk_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_resets`
--

LOCK TABLES `password_resets` WRITE;
/*!40000 ALTER TABLE `password_resets` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_resets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `payment_date` date NOT NULL,
  `student_name` varchar(150) NOT NULL,
  `student_id` varchar(50) NOT NULL,
  `payment_type` varchar(100) NOT NULL DEFAULT 'Other',
  `amount` decimal(12,2) NOT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'Paid',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `reference_no` (`reference_no`),
  KEY `idx_payments_student_id` (`student_id`),
  KEY `idx_payments_payment_date` (`payment_date`),
  KEY `idx_payments_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments`
--

LOCK TABLES `payments` WRITE;
/*!40000 ALTER TABLE `payments` DISABLE KEYS */;
INSERT INTO `payments` VALUES (1,'2026-10-24','Juan Dela Cruz','2024-00001','Tuition Fee',5000.00,'REF-20261001','Paid','2026-11-08 02:25:34','2026-11-08 02:25:34'),(2,'2026-10-22','Maria Santos','2024-00145','Miscellaneous',1000.00,'REF-20261002','Paid','2026-11-08 02:25:34','2026-11-08 02:25:34'),(3,'2026-10-19','Carlos Reyes','2024-00217','Laboratory Fee',2500.00,'REF-20261003','Paid','2026-11-08 02:25:34','2026-11-08 02:25:34'),(4,'2026-10-14','Ana Lopez','2024-00234','Tuition Fee',5000.00,'REF-20261004','Paid','2026-11-08 02:25:34','2026-11-08 02:25:34'),(5,'2026-10-09','Renz Antonio','2024-00312','Registration Fee',500.00,'REF-20261005','Paid','2026-11-08 02:25:34','2026-11-08 02:25:34'),(6,'2026-10-04','Jessa Villanueva','2024-00345','Tuition Fee',2500.00,'REF-20261006','Pending','2026-11-08 02:25:34','2026-11-08 02:25:34'),(7,'2026-09-29','Mark Dela Torre','2024-00401','Miscellaneous',800.00,'REF-20261007','Paid','2026-11-08 02:25:34','2026-11-08 02:25:34'),(8,'2026-09-04','Juan Dela Cruz','2024-00001','Tuition Fee',5000.00,'REF-20260901','Paid','2026-11-08 02:25:34','2026-11-08 02:25:34'),(9,'2026-08-05','Maria Santos','2024-00145','Laboratory Fee',2500.00,'REF-20260801','Paid','2026-11-08 02:25:34','2026-11-08 02:25:34'),(10,'2026-07-06','Pedro Reyes','2024-00512','Tuition Fee',5000.00,'REF-20260701','Paid','2026-11-08 02:25:34','2026-11-08 02:25:34'),(11,'2026-06-06','Ana Lopez','2024-00234','Registration Fee',500.00,'REF-20260601','Failed','2026-11-08 02:25:34','2026-11-08 02:25:34'),(12,'2026-05-17','Carlos Reyes','2024-00217','Miscellaneous',1200.00,'REF-20260501','Paid','2026-11-08 02:25:34','2026-11-08 02:25:34');
/*!40000 ALTER TABLE `payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `proposal_comments`
--

DROP TABLE IF EXISTS `proposal_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `proposal_comments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `proposal_id` int(10) unsigned NOT NULL,
  `review_id` int(10) unsigned DEFAULT NULL,
  `author_id` int(10) unsigned DEFAULT NULL,
  `author_name` varchar(150) NOT NULL,
  `author_role` varchar(50) DEFAULT NULL,
  `comment_type` enum('Comment','Recommendation','Clarification Request','Response') NOT NULL DEFAULT 'Comment',
  `visibility` enum('Group','Internal') NOT NULL DEFAULT 'Group',
  `body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_comment_proposal` (`proposal_id`,`created_at`),
  KEY `fk_comment_review` (`review_id`),
  KEY `fk_comment_author` (`author_id`),
  CONSTRAINT `fk_comment_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_comment_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_comment_review` FOREIGN KEY (`review_id`) REFERENCES `proposal_reviews` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `proposal_comments`
--

LOCK TABLES `proposal_comments` WRITE;
/*!40000 ALTER TABLE `proposal_comments` DISABLE KEYS */;
/*!40000 ALTER TABLE `proposal_comments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `proposal_documents`
--

DROP TABLE IF EXISTS `proposal_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `proposal_documents` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `proposal_id` int(10) unsigned NOT NULL,
  `requirement_type_id` int(10) unsigned DEFAULT NULL,
  `title` varchar(200) NOT NULL,
  `version_no` smallint(5) unsigned NOT NULL DEFAULT 1,
  `original_filename` varchar(255) NOT NULL,
  `stored_filename` varchar(64) NOT NULL,
  `file_size` int(10) unsigned DEFAULT NULL,
  `mime_type` varchar(100) DEFAULT NULL,
  `change_notes` varchar(500) DEFAULT NULL,
  `revision_id` int(10) unsigned DEFAULT NULL,
  `uploaded_by` int(10) unsigned DEFAULT NULL,
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_doc_proposal` (`proposal_id`,`requirement_type_id`),
  KEY `fk_doc_requirement` (`requirement_type_id`),
  KEY `fk_doc_uploader` (`uploaded_by`),
  CONSTRAINT `fk_doc_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_doc_requirement` FOREIGN KEY (`requirement_type_id`) REFERENCES `requirement_types` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_doc_uploader` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `proposal_documents`
--

LOCK TABLES `proposal_documents` WRITE;
/*!40000 ALTER TABLE `proposal_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `proposal_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `proposal_requirements`
--

DROP TABLE IF EXISTS `proposal_requirements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `proposal_requirements` (
  `proposal_id` int(10) unsigned NOT NULL,
  `requirement_type_id` int(10) unsigned NOT NULL,
  `status` enum('Missing','Submitted','Verified','Needs Revision','Waived') NOT NULL DEFAULT 'Missing',
  `remarks` varchar(500) DEFAULT NULL,
  `verified_by` int(10) unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`proposal_id`,`requirement_type_id`),
  KEY `fk_req_type` (`requirement_type_id`),
  KEY `fk_req_verifier` (`verified_by`),
  CONSTRAINT `fk_req_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_req_type` FOREIGN KEY (`requirement_type_id`) REFERENCES `requirement_types` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_req_verifier` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `proposal_requirements`
--

LOCK TABLES `proposal_requirements` WRITE;
/*!40000 ALTER TABLE `proposal_requirements` DISABLE KEYS */;
/*!40000 ALTER TABLE `proposal_requirements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `proposal_reviews`
--

DROP TABLE IF EXISTS `proposal_reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `proposal_reviews` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `proposal_id` int(10) unsigned NOT NULL,
  `reviewer_id` int(10) unsigned NOT NULL,
  `assigned_by` int(10) unsigned DEFAULT NULL,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  `due_date` date DEFAULT NULL,
  `status` enum('Pending','In Progress','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
  `recommendation` enum('Approve','Revise','Clarify') DEFAULT NULL,
  `summary` text DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_review` (`proposal_id`,`reviewer_id`),
  KEY `idx_review_reviewer` (`reviewer_id`,`status`),
  KEY `fk_review_assigner` (`assigned_by`),
  CONSTRAINT `fk_review_assigner` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_review_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_review_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `proposal_reviews`
--

LOCK TABLES `proposal_reviews` WRITE;
/*!40000 ALTER TABLE `proposal_reviews` DISABLE KEYS */;
/*!40000 ALTER TABLE `proposal_reviews` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `proposal_revisions`
--

DROP TABLE IF EXISTS `proposal_revisions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `proposal_revisions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `proposal_id` int(10) unsigned NOT NULL,
  `source` enum('Review','Defense','Requirement') NOT NULL DEFAULT 'Review',
  `source_id` int(10) unsigned DEFAULT NULL,
  `title` varchar(200) NOT NULL,
  `instructions` text NOT NULL,
  `deadline` date DEFAULT NULL,
  `status` enum('Open','Submitted','Accepted','Cancelled') NOT NULL DEFAULT 'Open',
  `requested_by` int(10) unsigned DEFAULT NULL,
  `requested_at` datetime NOT NULL DEFAULT current_timestamp(),
  `response_notes` text DEFAULT NULL,
  `submitted_by` int(10) unsigned DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `reviewed_by` int(10) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_remarks` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_revision_proposal` (`proposal_id`,`status`),
  KEY `idx_revision_deadline` (`status`,`deadline`),
  KEY `fk_revision_requester` (`requested_by`),
  KEY `fk_revision_submitter` (`submitted_by`),
  KEY `fk_revision_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_revision_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_revision_requester` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_revision_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_revision_submitter` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `proposal_revisions`
--

LOCK TABLES `proposal_revisions` WRITE;
/*!40000 ALTER TABLE `proposal_revisions` DISABLE KEYS */;
INSERT INTO `proposal_revisions` VALUES (1,7,'Review',NULL,'Revise and resubmit the proposal','Address the reviewers\' comments, upload the revised manuscript and resubmit.','2026-11-25','Open',NULL,'2026-11-11 10:55:16',NULL,NULL,NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `proposal_revisions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `proposal_status_history`
--

DROP TABLE IF EXISTS `proposal_status_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `proposal_status_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `proposal_id` int(10) unsigned NOT NULL,
  `from_status` varchar(30) DEFAULT NULL,
  `to_status` varchar(30) NOT NULL,
  `action` varchar(60) NOT NULL,
  `remarks` text DEFAULT NULL,
  `changed_by` int(10) unsigned DEFAULT NULL,
  `changed_by_name` varchar(150) DEFAULT NULL,
  `changed_by_role` varchar(50) DEFAULT NULL,
  `changed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_history_proposal` (`proposal_id`,`changed_at`),
  KEY `fk_history_user` (`changed_by`),
  CONSTRAINT `fk_history_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_history_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=38 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `proposal_status_history`
--

LOCK TABLES `proposal_status_history` WRITE;
/*!40000 ALTER TABLE `proposal_status_history` DISABLE KEYS */;
INSERT INTO `proposal_status_history` VALUES (1,1,'Draft','Submitted','Proposal submitted',NULL,7,'Anna Reyes','Student','2026-11-08 10:25:34'),(2,2,'Draft','Submitted','Proposal submitted',NULL,7,'Anna Reyes','Student','2026-11-08 10:25:34'),(3,3,'Draft','Submitted','Proposal submitted',NULL,8,'John Villanueva','Student','2026-11-08 10:25:34'),(4,3,'Submitted','Under Review','Status recorded before the revised workflow',NULL,NULL,'CRAD Office',NULL,'2026-11-08 10:25:34'),(5,4,'Draft','Submitted','Proposal submitted',NULL,8,'John Villanueva','Student','2026-11-08 10:25:34'),(6,4,'Submitted','Under Review','Status recorded before the revised workflow',NULL,NULL,'CRAD Office',NULL,'2026-11-08 10:25:34'),(7,5,'Draft','Submitted','Proposal submitted',NULL,9,'Kyle Tan','Student','2026-11-08 10:25:34'),(8,5,'Submitted','Approved','Status recorded before the revised workflow',NULL,NULL,'CRAD Office',NULL,'2026-11-08 10:25:34'),(9,6,'Draft','Submitted','Proposal submitted',NULL,9,'Kyle Tan','Student','2026-11-08 10:25:34'),(10,6,'Submitted','Approved','Status recorded before the revised workflow',NULL,NULL,'CRAD Office',NULL,'2026-11-08 10:25:34'),(11,7,'Draft','Submitted','Proposal submitted',NULL,10,'Patricia Gomez','Student','2026-11-08 10:25:34'),(12,7,'Submitted','For Revision','Status recorded before the revised workflow',NULL,NULL,'CRAD Office',NULL,'2026-11-08 10:25:34'),(13,8,'Draft','Submitted','Proposal submitted',NULL,10,'Patricia Gomez','Student','2026-11-08 10:25:34'),(14,8,'Submitted','Approved','Status recorded before the revised workflow',NULL,NULL,'CRAD Office',NULL,'2026-11-08 10:25:34'),(15,9,'Draft','Submitted','Proposal submitted',NULL,2,'Juan Dela Cruz','Student','2026-11-08 10:25:34');
/*!40000 ALTER TABLE `proposal_status_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `publication_documents`
--

DROP TABLE IF EXISTS `publication_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `publication_documents` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `author` varchar(180) NOT NULL,
  `abstract` text NOT NULL,
  `doi` varchar(255) DEFAULT NULL,
  `tags` text DEFAULT NULL,
  `embargo_date` date DEFAULT NULL,
  `status` enum('draft','published','archived') NOT NULL DEFAULT 'draft',
  `original_filename` varchar(255) NOT NULL,
  `stored_filename` char(36) NOT NULL,
  `uploaded_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_publication_status` (`status`),
  KEY `idx_publication_created` (`created_at`),
  KEY `fk_publication_document_user` (`uploaded_by`),
  CONSTRAINT `fk_publication_document_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `publication_documents`
--

LOCK TABLES `publication_documents` WRITE;
/*!40000 ALTER TABLE `publication_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `publication_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `publications`
--

DROP TABLE IF EXISTS `publications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `publications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `proposal_id` int(10) unsigned DEFAULT NULL,
  `document_id` int(10) unsigned DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `authors` varchar(500) NOT NULL,
  `venue_type` enum('Journal','Conference','Book / Chapter','Other') NOT NULL DEFAULT 'Journal',
  `venue_name` varchar(255) NOT NULL,
  `publication_date` date DEFAULT NULL,
  `status` enum('In Preparation','Submitted','Accepted','Published') NOT NULL DEFAULT 'In Preparation',
  `doi_or_link` varchar(500) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_publication_status` (`status`),
  KEY `fk_pub_proposal` (`proposal_id`),
  KEY `fk_pub_document` (`document_id`),
  KEY `fk_pub_user` (`created_by`),
  CONSTRAINT `fk_pub_document` FOREIGN KEY (`document_id`) REFERENCES `repository_documents` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pub_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pub_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `publications`
--

LOCK TABLES `publications` WRITE;
/*!40000 ALTER TABLE `publications` DISABLE KEYS */;
/*!40000 ALTER TABLE `publications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `repository_document_versions`
--

DROP TABLE IF EXISTS `repository_document_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `repository_document_versions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `document_id` int(10) unsigned NOT NULL,
  `version_no` smallint(5) unsigned NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `stored_filename` varchar(64) NOT NULL,
  `file_size` int(10) unsigned DEFAULT NULL,
  `mime_type` varchar(100) DEFAULT NULL,
  `change_notes` varchar(500) DEFAULT NULL,
  `uploaded_by` int(10) unsigned DEFAULT NULL,
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_repo_version` (`document_id`,`version_no`),
  KEY `fk_repo_version_user` (`uploaded_by`),
  CONSTRAINT `fk_repo_version_doc` FOREIGN KEY (`document_id`) REFERENCES `repository_documents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_repo_version_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `repository_document_versions`
--

LOCK TABLES `repository_document_versions` WRITE;
/*!40000 ALTER TABLE `repository_document_versions` DISABLE KEYS */;
/*!40000 ALTER TABLE `repository_document_versions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `repository_documents`
--

DROP TABLE IF EXISTS `repository_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `repository_documents` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `category` enum('Research Proposal','Final Manuscript','Journal Article','Conference Paper','Poster / Presentation','Dataset','Form / Template','Other') NOT NULL DEFAULT 'Other',
  `proposal_id` int(10) unsigned DEFAULT NULL,
  `authors` varchar(500) DEFAULT NULL,
  `abstract` text DEFAULT NULL,
  `keywords` varchar(500) DEFAULT NULL,
  `access_level` enum('Public','Internal','Restricted') NOT NULL DEFAULT 'Internal',
  `department_id` int(10) unsigned DEFAULT NULL,
  `program_id` int(10) unsigned DEFAULT NULL,
  `academic_term_id` int(10) unsigned DEFAULT NULL,
  `status` enum('Active','Archived') NOT NULL DEFAULT 'Active',
  `archived_at` datetime DEFAULT NULL,
  `archived_by` int(10) unsigned DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_repo_status` (`status`,`category`),
  KEY `idx_repo_proposal` (`proposal_id`),
  KEY `fk_repo_department` (`department_id`),
  KEY `fk_repo_program` (`program_id`),
  KEY `fk_repo_term` (`academic_term_id`),
  KEY `fk_repo_creator` (`created_by`),
  KEY `fk_repo_archiver` (`archived_by`),
  FULLTEXT KEY `ft_repo_search` (`title`,`authors`,`abstract`,`keywords`),
  CONSTRAINT `fk_repo_archiver` FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_repo_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_repo_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_repo_program` FOREIGN KEY (`program_id`) REFERENCES `academic_programs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_repo_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_repo_term` FOREIGN KEY (`academic_term_id`) REFERENCES `academic_terms` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `repository_documents`
--

LOCK TABLES `repository_documents` WRITE;
/*!40000 ALTER TABLE `repository_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `repository_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `requirement_types`
--

DROP TABLE IF EXISTS `requirement_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `requirement_types` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `description` varchar(500) DEFAULT NULL,
  `applies_to` enum('Proposal','Final','Funding') NOT NULL DEFAULT 'Proposal',
  `is_required` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` smallint(6) NOT NULL DEFAULT 0,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_requirement` (`applies_to`,`name`)
) ENGINE=InnoDB AUTO_INCREMENT=53 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `requirement_types`
--

LOCK TABLES `requirement_types` WRITE;
/*!40000 ALTER TABLE `requirement_types` DISABLE KEYS */;
INSERT INTO `requirement_types` VALUES (1,'Research Proposal Manuscript','Complete proposal manuscript (Chapters 1-3) in PDF.','Proposal',1,1,'Active','2026-11-11 10:55:15'),(2,'Adviser Endorsement Form','Signed endorsement from the research adviser.','Proposal',1,2,'Active','2026-11-11 10:55:15'),(3,'Similarity / Plagiarism Report','Similarity check result of the proposal manuscript.','Proposal',1,3,'Active','2026-11-11 10:55:15'),(4,'Ethics Review Clearance','Required when the study involves human participants.','Proposal',0,4,'Active','2026-11-11 10:55:15'),(5,'Data Collection Instruments','Survey questionnaires, interview guides or test instruments.','Proposal',0,5,'Active','2026-11-11 10:55:15'),(6,'Final Manuscript','Complete final research manuscript in PDF.','Final',1,1,'Active','2026-11-11 10:55:15'),(7,'Approval Sheet','Signed approval sheet of the panel and adviser.','Final',1,2,'Active','2026-11-11 10:55:15'),(8,'Similarity Report (Final)','Similarity check result of the final manuscript.','Final',1,3,'Active','2026-11-11 10:55:15'),(9,'Certificate of Editing','Certificate from the language editor / grammarian.','Final',0,4,'Active','2026-11-11 10:55:15'),(10,'Funding Request Letter','Formal request letter addressed to the funding office.','Funding',1,1,'Active','2026-11-11 10:55:15'),(11,'Detailed Budget Proposal','Itemized budget with justification.','Funding',1,2,'Active','2026-11-11 10:55:15'),(12,'Approved Research Proposal','Copy of the approved research proposal.','Funding',1,3,'Active','2026-11-11 10:55:15'),(13,'Adviser Endorsement for Funding','Endorsement from the research adviser.','Funding',0,4,'Active','2026-11-11 10:55:15');
/*!40000 ALTER TABLE `requirement_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `research_categories`
--

DROP TABLE IF EXISTS `research_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `research_categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `sort_order` smallint(6) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_category_name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=53 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `research_categories`
--

LOCK TABLES `research_categories` WRITE;
/*!40000 ALTER TABLE `research_categories` DISABLE KEYS */;
INSERT INTO `research_categories` VALUES (1,'Information Technology','Active',1),(2,'Information Systems','Active',2),(3,'Artificial Intelligence','Active',3),(4,'Data Analytics','Active',4),(5,'Internet of Things','Active',5),(6,'Cybersecurity','Active',6),(7,'Education Technology','Active',7),(8,'Education','Active',8),(9,'Health','Active',9),(10,'Environment','Active',10),(11,'Business','Active',11),(12,'Social Sciences','Active',12);
/*!40000 ALTER TABLE `research_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `research_group_members`
--

DROP TABLE IF EXISTS `research_group_members`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `research_group_members` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `proposal_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `member_name` varchar(150) NOT NULL,
  `student_no` varchar(50) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `member_role` enum('Leader','Member') NOT NULL DEFAULT 'Member',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_group_member` (`proposal_id`,`member_name`),
  KEY `idx_group_member_user` (`user_id`),
  CONSTRAINT `fk_group_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_group_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `research_group_members`
--

LOCK TABLES `research_group_members` WRITE;
/*!40000 ALTER TABLE `research_group_members` DISABLE KEYS */;
INSERT INTO `research_group_members` VALUES (1,1,7,'Anna Reyes',NULL,NULL,'Leader','2026-11-11 10:55:16'),(2,1,NULL,'Mark Dizon',NULL,NULL,'Member','2026-11-11 10:55:16'),(3,1,NULL,'Sofia Ramos',NULL,NULL,'Member','2026-11-11 10:55:16'),(4,2,7,'Anna Reyes',NULL,NULL,'Leader','2026-11-11 10:55:16'),(5,2,NULL,'Mark Dizon',NULL,NULL,'Member','2026-11-11 10:55:16'),(6,2,NULL,'Rhea Garcia',NULL,NULL,'Member','2026-11-11 10:55:16'),(7,3,8,'John Villanueva',NULL,NULL,'Leader','2026-11-11 10:55:16'),(8,3,NULL,'Rhea Garcia',NULL,NULL,'Member','2026-11-11 10:55:16'),(9,3,NULL,'Miguel Lim',NULL,NULL,'Member','2026-11-11 10:55:16'),(10,4,8,'John Villanueva',NULL,NULL,'Leader','2026-11-11 10:55:16'),(11,4,NULL,'Rhea Garcia',NULL,NULL,'Member','2026-11-11 10:55:16'),(12,4,9,'Kyle Tan',NULL,NULL,'Member','2026-11-11 10:55:16'),(13,5,9,'Kyle Tan',NULL,NULL,'Leader','2026-11-11 10:55:16'),(14,5,NULL,'Lorraine Pobre',NULL,NULL,'Member','2026-11-11 10:55:16'),(15,5,10,'Patricia Gomez',NULL,NULL,'Member','2026-11-11 10:55:16'),(16,6,9,'Kyle Tan',NULL,NULL,'Leader','2026-11-11 10:55:16'),(17,6,NULL,'Lorraine Pobre',NULL,NULL,'Member','2026-11-11 10:55:16'),(18,7,10,'Patricia Gomez',NULL,NULL,'Leader','2026-11-11 10:55:16'),(19,7,NULL,'Miguel Lim',NULL,NULL,'Member','2026-11-11 10:55:16'),(20,7,7,'Anna Reyes',NULL,NULL,'Member','2026-11-11 10:55:16'),(21,8,10,'Patricia Gomez',NULL,NULL,'Leader','2026-11-11 10:55:16'),(22,8,NULL,'Miguel Lim',NULL,NULL,'Member','2026-11-11 10:55:16'),(23,8,2,'Juan Dela Cruz',NULL,NULL,'Member','2026-11-11 10:55:16'),(24,9,2,'Juan Dela Cruz',NULL,NULL,'Leader','2026-11-11 10:55:16'),(25,9,NULL,'Maria Santos',NULL,NULL,'Member','2026-11-11 10:55:16'),(26,9,9,'Kyle Tan',NULL,NULL,'Member','2026-11-11 10:55:16'),(27,9,NULL,'Lorraine Pobre',NULL,NULL,'Member','2026-11-11 10:55:16');
/*!40000 ALTER TABLE `research_group_members` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `research_milestones`
--

DROP TABLE IF EXISTS `research_milestones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `research_milestones` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `proposal_id` int(10) unsigned NOT NULL,
  `milestone_key` varchar(40) NOT NULL,
  `label` varchar(150) NOT NULL,
  `sort_order` smallint(6) NOT NULL DEFAULT 0,
  `due_date` date DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `completed_by` int(10) unsigned DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_milestone` (`proposal_id`,`milestone_key`),
  KEY `fk_milestone_user` (`completed_by`),
  CONSTRAINT `fk_milestone_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_milestone_user` FOREIGN KEY (`completed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=619 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `research_milestones`
--

LOCK TABLES `research_milestones` WRITE;
/*!40000 ALTER TABLE `research_milestones` DISABLE KEYS */;
INSERT INTO `research_milestones` VALUES (1,1,'proposal_submission','Proposal submission',1,'2026-09-12','2026-11-08 10:25:34',NULL,NULL),(2,1,'proposal_approval','Proposal review and approval',2,'2026-10-10',NULL,NULL,NULL),(3,1,'proposal_defense','Proposal defense',3,'2026-11-28',NULL,NULL,NULL),(4,1,'final_manuscript','Final manuscript submission',4,'2027-04-10',NULL,NULL,NULL),(5,1,'final_defense','Final defense',5,'2027-05-08',NULL,NULL,NULL),(6,1,'completion','Research completion',6,'2027-05-29',NULL,NULL,NULL),(7,2,'proposal_submission','Proposal submission',1,'2026-09-12','2026-11-08 10:25:34',NULL,NULL),(8,2,'proposal_approval','Proposal review and approval',2,'2026-10-10',NULL,NULL,NULL),(9,2,'proposal_defense','Proposal defense',3,'2026-11-28',NULL,NULL,NULL),(10,2,'final_manuscript','Final manuscript submission',4,'2027-04-10',NULL,NULL,NULL),(11,2,'final_defense','Final defense',5,'2027-05-08',NULL,NULL,NULL),(12,2,'completion','Research completion',6,'2027-05-29',NULL,NULL,NULL),(13,3,'proposal_submission','Proposal submission',1,'2026-09-12','2026-11-08 10:25:34',NULL,NULL),(14,3,'proposal_approval','Proposal review and approval',2,'2026-10-10',NULL,NULL,NULL),(15,3,'proposal_defense','Proposal defense',3,'2026-11-28',NULL,NULL,NULL),(16,3,'final_manuscript','Final manuscript submission',4,'2027-04-10',NULL,NULL,NULL),(17,3,'final_defense','Final defense',5,'2027-05-08',NULL,NULL,NULL),(18,3,'completion','Research completion',6,'2027-05-29',NULL,NULL,NULL),(19,4,'proposal_submission','Proposal submission',1,'2026-09-12','2026-11-08 10:25:34',NULL,NULL),(20,4,'proposal_approval','Proposal review and approval',2,'2026-10-10',NULL,NULL,NULL),(21,4,'proposal_defense','Proposal defense',3,'2026-11-28',NULL,NULL,NULL),(22,4,'final_manuscript','Final manuscript submission',4,'2027-04-10',NULL,NULL,NULL),(23,4,'final_defense','Final defense',5,'2027-05-08',NULL,NULL,NULL),(24,4,'completion','Research completion',6,'2027-05-29',NULL,NULL,NULL),(25,5,'proposal_submission','Proposal submission',1,'2026-09-12','2026-11-08 10:25:34',NULL,NULL),(26,5,'proposal_approval','Proposal review and approval',2,'2026-10-10','2026-11-08 10:25:34',NULL,NULL),(27,5,'proposal_defense','Proposal defense',3,'2026-11-28',NULL,NULL,NULL),(28,5,'final_manuscript','Final manuscript submission',4,'2027-04-10',NULL,NULL,NULL),(29,5,'final_defense','Final defense',5,'2027-05-08',NULL,NULL,NULL),(30,5,'completion','Research completion',6,'2027-05-29',NULL,NULL,NULL),(31,6,'proposal_submission','Proposal submission',1,'2026-09-12','2026-11-08 10:25:34',NULL,NULL),(32,6,'proposal_approval','Proposal review and approval',2,'2026-10-10','2026-11-08 10:25:34',NULL,NULL),(33,6,'proposal_defense','Proposal defense',3,'2026-11-28',NULL,NULL,NULL),(34,6,'final_manuscript','Final manuscript submission',4,'2027-04-10',NULL,NULL,NULL),(35,6,'final_defense','Final defense',5,'2027-05-08',NULL,NULL,NULL),(36,6,'completion','Research completion',6,'2027-05-29',NULL,NULL,NULL),(37,7,'proposal_submission','Proposal submission',1,'2026-09-12','2026-11-08 10:25:34',NULL,NULL),(38,7,'proposal_approval','Proposal review and approval',2,'2026-10-10',NULL,NULL,NULL),(39,7,'proposal_defense','Proposal defense',3,'2026-11-28',NULL,NULL,NULL),(40,7,'final_manuscript','Final manuscript submission',4,'2027-04-10',NULL,NULL,NULL),(41,7,'final_defense','Final defense',5,'2027-05-08',NULL,NULL,NULL),(42,7,'completion','Research completion',6,'2027-05-29',NULL,NULL,NULL),(43,8,'proposal_submission','Proposal submission',1,'2026-09-12','2026-11-08 10:25:34',NULL,NULL),(44,8,'proposal_approval','Proposal review and approval',2,'2026-10-10','2026-11-08 10:25:34',NULL,NULL),(45,8,'proposal_defense','Proposal defense',3,'2026-11-28',NULL,NULL,NULL),(46,8,'final_manuscript','Final manuscript submission',4,'2027-04-10',NULL,NULL,NULL),(47,8,'final_defense','Final defense',5,'2027-05-08',NULL,NULL,NULL),(48,8,'completion','Research completion',6,'2027-05-29',NULL,NULL,NULL),(49,9,'proposal_submission','Proposal submission',1,'2026-09-12','2026-11-08 10:25:34',NULL,NULL),(50,9,'proposal_approval','Proposal review and approval',2,'2026-10-10',NULL,NULL,NULL),(51,9,'proposal_defense','Proposal defense',3,'2026-11-28',NULL,NULL,NULL),(52,9,'final_manuscript','Final manuscript submission',4,'2027-04-10',NULL,NULL,NULL),(53,9,'final_defense','Final defense',5,'2027-05-08',NULL,NULL,NULL),(54,9,'completion','Research completion',6,'2027-05-29',NULL,NULL,NULL);
/*!40000 ALTER TABLE `research_milestones` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `research_proposal_advisers`
--

DROP TABLE IF EXISTS `research_proposal_advisers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `research_proposal_advisers` (
  `proposal_id` int(10) unsigned NOT NULL,
  `adviser_id` int(10) unsigned NOT NULL,
  `assigned_by` int(10) unsigned DEFAULT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`proposal_id`),
  KEY `idx_proposal_adviser` (`adviser_id`),
  KEY `fk_proposal_adviser_assigner` (`assigned_by`),
  CONSTRAINT `fk_proposal_adviser_adviser` FOREIGN KEY (`adviser_id`) REFERENCES `advisers` (`id`),
  CONSTRAINT `fk_proposal_adviser_assigner` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_proposal_adviser_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `research_proposal_advisers`
--

LOCK TABLES `research_proposal_advisers` WRITE;
/*!40000 ALTER TABLE `research_proposal_advisers` DISABLE KEYS */;
INSERT INTO `research_proposal_advisers` VALUES (3,5,NULL,'2026-11-08 02:25:34'),(4,1,NULL,'2026-11-08 02:25:34'),(5,6,NULL,'2026-11-08 02:25:34'),(6,2,NULL,'2026-11-08 02:25:34'),(8,3,NULL,'2026-11-08 02:25:34');
/*!40000 ALTER TABLE `research_proposal_advisers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `research_proposal_panelists`
--

DROP TABLE IF EXISTS `research_proposal_panelists`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `research_proposal_panelists` (
  `proposal_id` int(10) unsigned NOT NULL,
  `adviser_id` int(10) unsigned NOT NULL,
  `panel_role` enum('Chairperson','Member') NOT NULL DEFAULT 'Member',
  `assigned_by` int(10) unsigned DEFAULT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`proposal_id`,`adviser_id`),
  KEY `idx_research_proposal_panelist_adviser` (`adviser_id`),
  KEY `fk_research_proposal_panelist_assigner` (`assigned_by`),
  CONSTRAINT `fk_research_proposal_panelist_adviser` FOREIGN KEY (`adviser_id`) REFERENCES `advisers` (`id`),
  CONSTRAINT `fk_research_proposal_panelist_assigner` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_research_proposal_panelist_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `research_proposal_submissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `research_proposal_panelists`
--

LOCK TABLES `research_proposal_panelists` WRITE;
/*!40000 ALTER TABLE `research_proposal_panelists` DISABLE KEYS */;
INSERT INTO `research_proposal_panelists` VALUES (3,1,'Member',NULL,'2026-11-08 02:25:34'),(3,2,'Member',NULL,'2026-11-08 02:25:34'),(5,3,'Member',NULL,'2026-11-08 02:25:34'),(5,4,'Member',NULL,'2026-11-08 02:25:34'),(6,1,'Member',NULL,'2026-11-08 02:25:34'),(6,3,'Member',NULL,'2026-11-08 02:25:34'),(6,4,'Member',NULL,'2026-11-08 02:25:34'),(8,1,'Member',NULL,'2026-11-08 02:25:34'),(8,2,'Member',NULL,'2026-11-08 02:25:34'),(8,4,'Member',NULL,'2026-11-08 02:25:34');
/*!40000 ALTER TABLE `research_proposal_panelists` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `research_proposal_submissions`
--

DROP TABLE IF EXISTS `research_proposal_submissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `research_proposal_submissions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reference_no` varchar(30) DEFAULT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `project_title` varchar(255) NOT NULL,
  `principal_investigator` varchar(150) NOT NULL,
  `category` varchar(100) NOT NULL,
  `department_id` int(10) unsigned DEFAULT NULL,
  `program_id` int(10) unsigned DEFAULT NULL,
  `academic_term_id` int(10) unsigned DEFAULT NULL,
  `research_team` varchar(1000) DEFAULT NULL,
  `abstract` text NOT NULL,
  `objectives` text DEFAULT NULL,
  `keywords` varchar(500) DEFAULT NULL,
  `original_filename` varchar(255) DEFAULT NULL,
  `stored_filename` varchar(64) DEFAULT NULL,
  `status` enum('Draft','Submitted','Under Review','For Revision','Resubmitted','Approved','Completed') NOT NULL DEFAULT 'Draft',
  `review_notes` text DEFAULT NULL,
  `reviewed_by` int(10) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `approved_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `completion_date` date DEFAULT NULL,
  `final_document_id` int(10) unsigned DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  `archived_by` int(10) unsigned DEFAULT NULL,
  `last_activity_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_proposal_reference` (`reference_no`),
  KEY `idx_research_proposals_user` (`user_id`),
  KEY `idx_research_proposals_status` (`status`),
  KEY `idx_proposal_department` (`department_id`),
  KEY `idx_proposal_program` (`program_id`),
  KEY `idx_proposal_term` (`academic_term_id`),
  CONSTRAINT `fk_proposal_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_proposal_program` FOREIGN KEY (`program_id`) REFERENCES `academic_programs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_proposal_term` FOREIGN KEY (`academic_term_id`) REFERENCES `academic_terms` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_research_proposal_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `research_proposal_submissions`
--

LOCK TABLES `research_proposal_submissions` WRITE;
/*!40000 ALTER TABLE `research_proposal_submissions` DISABLE KEYS */;
INSERT INTO `research_proposal_submissions` VALUES (1,'RP-2026-0001',7,'Smart Farming Soil Monitoring Dashboard','Anna Reyes','Internet of Things',1,1,3,'Anna Reyes, Mark Dizon, Sofia Ramos','A sensor-based dashboard that tracks soil moisture and environmental conditions to support data-informed crop irrigation.',NULL,NULL,'smart-farming-soil-monitoring-proposal.pdf','a1000000000000000000000000000006.pdf','Submitted',NULL,NULL,NULL,'2026-11-08 10:25:34','2026-11-08 10:25:34','2026-11-11 10:55:15',NULL,NULL,NULL,NULL,NULL,NULL,'2026-11-08 10:25:34'),(2,'RP-2026-0002',7,'IoT-Based Smart Attendance System','Anna Reyes','Internet of Things',1,1,3,'Anna Reyes, Mark Dizon, Rhea Garcia','An IoT-enabled attendance system that records classroom attendance and provides reports for instructors.',NULL,NULL,'iot-smart-attendance-proposal.pdf','a1000000000000000000000000000002.pdf','Submitted',NULL,NULL,NULL,'2026-11-08 10:25:34','2026-11-08 10:25:34','2026-11-11 10:55:15',NULL,NULL,NULL,NULL,NULL,NULL,'2026-11-08 10:25:34'),(3,'RP-2026-0003',8,'Cybersecurity Awareness and Phishing Simulation Portal','John Villanueva','Cybersecurity',1,1,3,'John Villanueva, Rhea Garcia, Miguel Lim','A learning portal that teaches safe online practices through guided lessons and controlled phishing-awareness simulations.',NULL,NULL,'cybersecurity-awareness-portal-proposal.pdf','a1000000000000000000000000000007.pdf','Under Review',NULL,NULL,NULL,'2026-11-08 10:25:34','2026-11-08 10:25:34','2026-11-11 10:55:15',NULL,NULL,NULL,NULL,NULL,NULL,'2026-11-08 10:25:34'),(4,'RP-2026-0004',8,'E-Commerce Website for Local Products','John Villanueva','Information Systems',1,1,3,'John Villanueva, Rhea Garcia, Kyle Tan','A secure online marketplace that helps local producers publish products and manage customer orders.',NULL,NULL,'local-products-ecommerce-proposal.pdf','a1000000000000000000000000000003.pdf','Under Review',NULL,NULL,NULL,'2026-11-08 10:25:34','2026-11-08 10:25:34','2026-11-11 10:55:15',NULL,NULL,NULL,NULL,NULL,NULL,'2026-11-08 10:25:34'),(5,'RP-2026-0005',9,'Predictive Analytics for Student Enrollment','Kyle Tan','Data Analytics',3,3,3,'Kyle Tan, Lorraine Pobre, Patricia Gomez','A predictive analytics tool that studies historical enrollment patterns to help academic offices plan course offerings.',NULL,NULL,'student-enrollment-analytics-proposal.pdf','a1000000000000000000000000000008.pdf','Approved',NULL,NULL,NULL,'2026-11-08 10:25:34','2026-11-08 10:25:34','2026-11-11 10:55:42','2026-11-08 10:25:34',NULL,NULL,NULL,NULL,NULL,'2026-11-08 10:25:34'),(6,'RP-2026-0006',9,'Library Management System with QR Tracking','Kyle Tan','Information Systems',3,3,3,'Kyle Tan, Lorraine Pobre','A library circulation system using QR codes to simplify catalog lookup, borrowing, and return monitoring.',NULL,NULL,'library-qr-tracking-proposal.pdf','a1000000000000000000000000000004.pdf','Approved',NULL,NULL,NULL,'2026-11-08 10:25:34','2026-11-08 10:25:34','2026-11-11 10:55:42','2026-11-08 10:25:34',NULL,NULL,NULL,NULL,NULL,'2026-11-08 10:25:34'),(7,'RP-2026-0007',10,'Accessible Learning Resource Recommendation Portal','Patricia Gomez','Education Technology',2,2,3,'Patricia Gomez, Miguel Lim, Anna Reyes','A web portal that recommends accessible learning resources based on course needs and learner preferences.',NULL,NULL,'accessible-learning-resources-proposal.pdf','a1000000000000000000000000000009.pdf','For Revision',NULL,NULL,NULL,'2026-11-08 10:25:34','2026-11-08 10:25:34','2026-11-11 10:55:15',NULL,NULL,NULL,NULL,NULL,NULL,'2026-11-08 10:25:34'),(8,'RP-2026-0008',10,'AI-Powered Chatbot for Student Support','Patricia Gomez','Artificial Intelligence',2,2,3,'Patricia Gomez, Miguel Lim, Juan Dela Cruz','A conversational student-support assistant that answers common academic service questions.',NULL,NULL,'student-support-chatbot-proposal.pdf','a1000000000000000000000000000005.pdf','Approved',NULL,NULL,NULL,'2026-11-08 10:25:34','2026-11-08 10:25:34','2026-11-11 10:55:42','2026-11-08 10:25:34',NULL,NULL,NULL,NULL,NULL,'2026-11-08 10:25:34'),(9,'RP-2026-0009',2,'Mobile Application for Campus Event Management System','Juan Dela Cruz','Information Technology',1,1,3,'Juan Dela Cruz, Maria Santos, Kyle Tan, Lorraine Pobre','A mobile-first platform for coordinating campus events, registration, announcements, and attendance.',NULL,NULL,'campus-event-management-proposal.pdf','a1000000000000000000000000000001.pdf','Submitted',NULL,NULL,NULL,'2026-11-08 10:25:34','2026-11-08 10:25:34','2026-11-11 10:55:15',NULL,NULL,NULL,NULL,NULL,NULL,'2026-11-08 10:25:34');
/*!40000 ALTER TABLE `research_proposal_submissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `scholarships`
--

DROP TABLE IF EXISTS `scholarships`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `scholarships` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `provider` varchar(150) DEFAULT NULL,
  `amount` decimal(12,2) DEFAULT NULL,
  `deadline` date DEFAULT NULL,
  `requirements` text DEFAULT NULL,
  `status` enum('Open','Closed','Upcoming') DEFAULT 'Open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `scholarships`
--

LOCK TABLES `scholarships` WRITE;
/*!40000 ALTER TABLE `scholarships` DISABLE KEYS */;
INSERT INTO `scholarships` VALUES (1,'Academic Excellence Scholarship','Scholarship for qualified students with excellent academic performance.','CRAD Scholarship Office',15000.00,'2026-10-30','Must maintain the required academic standing.','Open','2026-11-08 02:25:34'),(2,'Student Assistance Scholarship','Financial assistance program for qualified students.','Student Affairs Office',10000.00,'2026-11-15','Submit the required supporting documents.','Open','2026-11-08 02:25:34');
/*!40000 ALTER TABLE `scholarships` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_documents`
--

DROP TABLE IF EXISTS `student_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `student_documents` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `document_type` varchar(100) NOT NULL,
  `document_name` varchar(200) DEFAULT NULL,
  `file_path` varchar(500) DEFAULT NULL,
  `original_file_name` varchar(255) DEFAULT NULL,
  `file_type` varchar(100) DEFAULT NULL,
  `file_size` int(10) unsigned DEFAULT NULL,
  `status` enum('Pending','Submitted','Verified','Rejected','Archived') DEFAULT 'Pending',
  `remarks` text DEFAULT NULL,
  `uploaded_at` datetime DEFAULT current_timestamp(),
  `verified_by` int(10) unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_document_user` (`user_id`),
  KEY `idx_document_type` (`document_type`),
  KEY `idx_document_status` (`status`),
  KEY `fk_document_verifier` (`verified_by`),
  CONSTRAINT `fk_document_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_document_verifier` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_documents`
--

LOCK TABLES `student_documents` WRITE;
/*!40000 ALTER TABLE `student_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `student_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_profiles`
--

DROP TABLE IF EXISTS `student_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `student_profiles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `student_id` varchar(50) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) NOT NULL,
  `suffix` varchar(20) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `place_of_birth` varchar(150) DEFAULT NULL,
  `sex` varchar(30) DEFAULT NULL,
  `civil_status` varchar(30) DEFAULT NULL,
  `nationality` varchar(80) DEFAULT 'Filipino',
  `religion` varchar(80) DEFAULT NULL,
  `student_type` varchar(40) DEFAULT 'Regular',
  `student_status` varchar(40) DEFAULT 'Active',
  `photo_path` varchar(255) DEFAULT NULL,
  `mobile_number` varchar(40) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `current_address` text DEFAULT NULL,
  `permanent_address` text DEFAULT NULL,
  `city_municipality` varchar(100) DEFAULT NULL,
  `province` varchar(100) DEFAULT NULL,
  `academic_program` varchar(150) DEFAULT NULL,
  `year_level` varchar(50) DEFAULT NULL,
  `section_name` varchar(100) DEFAULT NULL,
  `emergency_contact_name` varchar(150) DEFAULT NULL,
  `emergency_contact_number` varchar(50) DEFAULT NULL,
  `emergency_contact_relationship` varchar(80) DEFAULT NULL,
  `guardian_name` varchar(150) DEFAULT NULL,
  `guardian_contact` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_id` (`student_id`),
  KEY `idx_profile_user` (`user_id`),
  CONSTRAINT `fk_student_profile_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_profiles`
--

LOCK TABLES `student_profiles` WRITE;
/*!40000 ALTER TABLE `student_profiles` DISABLE KEYS */;
INSERT INTO `student_profiles` VALUES (1,2,'2024-00001','Juan','Santos','Dela Cruz','','2003-05-15','Manila','Male','Single','Filipino',NULL,'Regular','Active',NULL,'09171234567','student@example.com','Manila, Philippines','Manila, Philippines','Manila','Metro Manila','Bachelor of Science in Information Technology','4th Year','BSIT-4A',NULL,NULL,NULL,NULL,NULL,'2026-11-08 02:25:34','2026-11-08 02:25:34');
/*!40000 ALTER TABLE `student_profiles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_scholarships`
--

DROP TABLE IF EXISTS `student_scholarships`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `student_scholarships` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `scholarship_id` int(10) unsigned NOT NULL,
  `application_date` date DEFAULT NULL,
  `approval_date` date DEFAULT NULL,
  `status` enum('Pending','Approved','Rejected','Active','Completed') DEFAULT 'Pending',
  `amount_awarded` decimal(12,2) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_student_scholarship_user` (`user_id`),
  KEY `fk_student_scholarship` (`scholarship_id`),
  CONSTRAINT `fk_student_scholarship` FOREIGN KEY (`scholarship_id`) REFERENCES `scholarships` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_student_scholarship_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_scholarships`
--

LOCK TABLES `student_scholarships` WRITE;
/*!40000 ALTER TABLE `student_scholarships` DISABLE KEYS */;
/*!40000 ALTER TABLE `student_scholarships` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `subject_enrollments`
--

DROP TABLE IF EXISTS `subject_enrollments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `subject_enrollments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `subject_id` int(10) unsigned NOT NULL,
  `academic_year` varchar(30) DEFAULT NULL,
  `semester` varchar(50) DEFAULT NULL,
  `section_name` varchar(100) DEFAULT NULL,
  `status` enum('Enrolled','Dropped','Completed') DEFAULT 'Enrolled',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_se_user` (`user_id`),
  KEY `fk_se_subject` (`subject_id`),
  CONSTRAINT `fk_se_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_se_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `subject_enrollments`
--

LOCK TABLES `subject_enrollments` WRITE;
/*!40000 ALTER TABLE `subject_enrollments` DISABLE KEYS */;
/*!40000 ALTER TABLE `subject_enrollments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `subjects`
--

DROP TABLE IF EXISTS `subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `subjects` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(30) NOT NULL,
  `name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `units` decimal(3,1) DEFAULT 3.0,
  `lecture_hours` decimal(5,2) DEFAULT NULL,
  `laboratory_hours` decimal(5,2) DEFAULT NULL,
  `instructor` varchar(150) DEFAULT NULL,
  `department` varchar(150) DEFAULT NULL,
  `year_level` varchar(50) DEFAULT NULL,
  `semester` varchar(50) DEFAULT NULL,
  `prerequisite` varchar(200) DEFAULT NULL,
  `status` enum('Active','Inactive') DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_subject_year` (`year_level`),
  KEY `idx_subject_semester` (`semester`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `subjects`
--

LOCK TABLES `subjects` WRITE;
/*!40000 ALTER TABLE `subjects` DISABLE KEYS */;
INSERT INTO `subjects` VALUES (1,'IT401','Web Security','Fundamentals of web application security and secure development.',3.0,2.00,2.00,'Faculty Instructor','Information Technology','4th Year','First Semester',NULL,'Active','2026-11-08 02:25:34','2026-11-08 02:25:34'),(2,'IT402','System Administration and Maintenance','System administration, maintenance, monitoring, and troubleshooting.',3.0,2.00,2.00,'Faculty Instructor','Information Technology','4th Year','First Semester',NULL,'Active','2026-11-08 02:25:34','2026-11-08 02:25:34'),(3,'IAS402','Information Assurance and Security 2','Advanced concepts in information assurance and security.',3.0,3.00,0.00,'Faculty Instructor','Information Technology','4th Year','First Semester',NULL,'Active','2026-11-08 02:25:34','2026-11-08 02:25:34'),(4,'BPM401','Business Process Management in IT','Business process analysis and management using information technology.',3.0,3.00,0.00,'Faculty Instructor','Information Technology','4th Year','First Semester',NULL,'Active','2026-11-08 02:25:34','2026-11-08 02:25:34'),(5,'TE401','Technopreneurship','Technology entrepreneurship and business development.',3.0,3.00,0.00,'Faculty Instructor','Information Technology','4th Year','First Semester',NULL,'Active','2026-11-08 02:25:34','2026-11-08 02:25:34'),(6,'SPI401','Social and Professional Issues','Social, ethical, legal, and professional issues in computing.',3.0,3.00,0.00,'Faculty Instructor','Information Technology','4th Year','First Semester',NULL,'Active','2026-11-08 02:25:34','2026-11-08 02:25:34'),(7,'IT101','Web Development','Introduction to modern web development and application design.',3.0,2.00,2.00,'Juan Dela Cruz','IT','1st Year','First Semester',NULL,'Active','2026-11-08 02:25:34','2026-11-08 02:25:34'),(8,'IT102','Database Systems','Relational database design, SQL, and database application development.',3.0,2.00,2.00,'Juan Dela Cruz','IT','1st Year','First Semester',NULL,'Active','2026-11-08 02:25:34','2026-11-08 02:25:34');
/*!40000 ALTER TABLE `subjects` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `submission_periods`
--

DROP TABLE IF EXISTS `submission_periods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `submission_periods` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `academic_term_id` int(10) unsigned NOT NULL,
  `milestone_key` varchar(40) NOT NULL,
  `label` varchar(150) NOT NULL,
  `start_date` date DEFAULT NULL,
  `deadline` date NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_period_term_milestone` (`academic_term_id`,`milestone_key`),
  CONSTRAINT `fk_period_term` FOREIGN KEY (`academic_term_id`) REFERENCES `academic_terms` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `submission_periods`
--

LOCK TABLES `submission_periods` WRITE;
/*!40000 ALTER TABLE `submission_periods` DISABLE KEYS */;
INSERT INTO `submission_periods` VALUES (1,3,'proposal_submission','Proposal submission','2026-08-15','2026-09-12','2026-11-11 10:55:15'),(2,3,'proposal_approval','Proposal review and approval','2026-09-13','2026-10-10','2026-11-11 10:55:15'),(3,3,'proposal_defense','Proposal defense','2026-10-12','2026-11-28','2026-11-11 10:55:15'),(4,4,'final_manuscript','Final manuscript submission','2027-03-01','2027-04-10','2026-11-11 10:55:15'),(5,4,'final_defense','Final defense','2027-04-12','2027-05-08','2026-11-11 10:55:15'),(6,4,'completion','Research completion and archiving','2027-05-10','2027-05-29','2026-11-11 10:55:15');
/*!40000 ALTER TABLE `submission_periods` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `system_settings`
--

DROP TABLE IF EXISTS `system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `system_settings` (
  `setting_key` varchar(80) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_by` int(10) unsigned DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_settings`
--

LOCK TABLES `system_settings` WRITE;
/*!40000 ALTER TABLE `system_settings` DISABLE KEYS */;
INSERT INTO `system_settings` VALUES ('allow_student_registration_edit','1',NULL,'2026-11-11 10:55:15'),('app_secret','5578f7112efd7438fcc38696368186974763ff8f6dfaeac7feb73fa5ee83baf7',NULL,'2026-11-12 09:39:16'),('default_max_advisees','5',NULL,'2026-11-11 10:55:15'),('default_max_panels','8',NULL,'2026-11-11 10:55:15'),('delay_grace_days','0',NULL,'2026-11-11 10:55:15'),('email_notifications','1',NULL,'2026-11-11 10:55:15'),('last_reminder_sweep','1794446852',26,'2026-11-12 09:27:32'),('reminder_days_before','3',NULL,'2026-11-11 10:55:15'),('review_days','14',NULL,'2026-11-11 10:55:15'),('revision_days','14',NULL,'2026-11-11 10:55:15');
/*!40000 ALTER TABLE `system_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `course` varchar(150) DEFAULT NULL,
  `admission_type` varchar(100) DEFAULT NULL,
  `student_id` varchar(50) DEFAULT NULL,
  `year_level` varchar(100) DEFAULT NULL,
  `department_id` int(10) unsigned DEFAULT NULL,
  `program_id` int(10) unsigned DEFAULT NULL,
  `avatar_initials` varchar(10) DEFAULT NULL,
  `role` enum('Super Admin','Admin','Staff','Coordinator','Academic Staff','Student','Panelist') NOT NULL DEFAULT 'Student',
  `status` enum('Active','Inactive','Suspended') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `last_login_at` datetime DEFAULT NULL,
  `last_login_ip` varchar(45) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `student_id` (`student_id`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_status` (`status`),
  KEY `idx_users_course` (`course`),
  KEY `idx_users_department` (`department_id`),
  KEY `idx_users_program` (`program_id`),
  CONSTRAINT `fk_users_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_users_program` FOREIGN KEY (`program_id`) REFERENCES `academic_programs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'s2212364','$2y$10$QAXKWxeugXGv3yXSSj1IRufodFTrNEljbPyreYAAlQc663SF3Iexi','CRAD Student',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'CS','Student','Active','2026-11-08 02:25:34','2026-11-08 02:25:34',NULL,NULL),(2,'student','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W','Juan Dela Cruz','student@example.com','Bachelor of Science in Information Technology','Regular','2024-00001','4th Year',1,1,'JD','Student','Active','2026-11-08 02:25:34','2026-11-11 02:55:15',NULL,NULL),(3,'admin','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W','CRAD Admin','crad@example.com',NULL,NULL,'CRAD-ADMIN',NULL,NULL,NULL,'CA','Super Admin','Active','2026-11-08 02:25:34','2026-11-08 04:19:09',NULL,NULL),(4,'panelist1','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W','Dr. Maria Santos','maria.santos@example.com',NULL,NULL,NULL,NULL,NULL,NULL,'MS','Panelist','Active','2026-11-08 02:25:34','2026-11-08 02:25:34',NULL,NULL),(5,'panelist2','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W','Prof. Carlo Ramirez','carlo.ramirez@example.com',NULL,NULL,NULL,NULL,NULL,NULL,'CR','Panelist','Active','2026-11-08 02:25:34','2026-11-08 02:25:34',NULL,NULL),(6,'panelist3','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W','Dr. Ana Reyes','ana.reyes@example.com',NULL,NULL,NULL,NULL,NULL,NULL,'AR','Panelist','Active','2026-11-08 02:25:34','2026-11-08 02:25:34',NULL,NULL),(7,'sample_anna','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W','Anna Reyes','anna.reyes@example.com','Bachelor of Science in Information Technology','Regular',NULL,'4th Year',1,1,'AR','Student','Active','2026-11-08 02:25:34','2026-11-11 02:55:15',NULL,NULL),(8,'sample_john','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W','John Villanueva','john.villanueva@example.com','Bachelor of Science in Information Technology','Regular',NULL,'4th Year',1,1,'JV','Student','Active','2026-11-08 02:25:34','2026-11-11 02:55:15',NULL,NULL),(9,'sample_kyle','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W','Kyle Tan','kyle.tan@example.com','Bachelor of Science in Information Systems','Regular',NULL,'4th Year',3,3,'KT','Student','Active','2026-11-08 02:25:34','2026-11-11 02:55:15',NULL,NULL),(10,'sample_patricia','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W','Patricia Gomez','patricia.gomez@example.com','Bachelor of Science in Computer Science','Regular',NULL,'4th Year',2,2,'PG','Student','Active','2026-11-08 02:25:34','2026-11-11 02:55:15',NULL,NULL),(11,'emjey.estorba.02@gmail.com','$2y$10$LNP3vvzUKVS5VIxkIGo1BOtTBQyWE12tL.a6cV9OhZCpnOhKaMSP.','Emjey Estorba','emjey.estorba.02@gmail.com',NULL,NULL,NULL,NULL,NULL,NULL,'EE','Admin','Active','2026-11-08 02:27:24','2026-11-08 02:27:24',NULL,NULL);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `vw_defense_calendar`
--

DROP TABLE IF EXISTS `vw_defense_calendar`;
/*!50001 DROP VIEW IF EXISTS `vw_defense_calendar`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `vw_defense_calendar` AS SELECT
 1 AS `id`,
  1 AS `research_title`,
  1 AS `researcher_name`,
  1 AS `defense_type`,
  1 AS `defense_date`,
  1 AS `start_time`,
  1 AS `end_time`,
  1 AS `defense_room`,
  1 AS `status`,
  1 AS `defense_document`,
  1 AS `defense_document_name`,
  1 AS `panel_name`,
  1 AS `chairperson` */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `vw_defense_panelists`
--

DROP TABLE IF EXISTS `vw_defense_panelists`;
/*!50001 DROP VIEW IF EXISTS `vw_defense_panelists`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `vw_defense_panelists` AS SELECT
 1 AS `id`,
  1 AS `defense_id`,
  1 AS `panelist_name`,
  1 AS `panelist_role`,
  1 AS `email`,
  1 AS `contact_number`,
  1 AS `availability_status`,
  1 AS `response_date`,
  1 AS `remarks`,
  1 AS `research_title`,
  1 AS `researcher_name`,
  1 AS `defense_type`,
  1 AS `defense_date`,
  1 AS `start_time`,
  1 AS `end_time`,
  1 AS `defense_room`,
  1 AS `defense_status` */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `vw_defense_schedules`
--

DROP TABLE IF EXISTS `vw_defense_schedules`;
/*!50001 DROP VIEW IF EXISTS `vw_defense_schedules`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `vw_defense_schedules` AS SELECT
 1 AS `id`,
  1 AS `user_id`,
  1 AS `academic_term_id`,
  1 AS `panel_id`,
  1 AS `research_title`,
  1 AS `researcher_name`,
  1 AS `research_proposal`,
  1 AS `researcher`,
  1 AS `panel`,
  1 AS `course`,
  1 AS `year_level`,
  1 AS `section_name`,
  1 AS `defense_type`,
  1 AS `defense_date`,
  1 AS `start_time`,
  1 AS `end_time`,
  1 AS `defense_room`,
  1 AS `meeting_link`,
  1 AS `defense_description`,
  1 AS `remarks`,
  1 AS `status`,
  1 AS `defense_document`,
  1 AS `defense_document_name`,
  1 AS `defense_document_type`,
  1 AS `defense_document_size`,
  1 AS `document_uploaded_at`,
  1 AS `scheduled_by`,
  1 AS `scheduled_at`,
  1 AS `confirmed_at`,
  1 AS `completed_at`,
  1 AS `cancelled_at`,
  1 AS `cancellation_reason`,
  1 AS `previous_defense_date`,
  1 AS `previous_start_time`,
  1 AS `previous_end_time`,
  1 AS `reschedule_reason`,
  1 AS `reminder_sent`,
  1 AS `reminder_date`,
  1 AS `panel_name`,
  1 AS `chairperson`,
  1 AS `department`,
  1 AS `student_id`,
  1 AS `student_email`,
  1 AS `academic_year`,
  1 AS `semester` */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `vw_defense_statistics`
--

DROP TABLE IF EXISTS `vw_defense_statistics`;
/*!50001 DROP VIEW IF EXISTS `vw_defense_statistics`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `vw_defense_statistics` AS SELECT
 1 AS `scheduled_defenses`,
  1 AS `upcoming_defenses`,
  1 AS `completed_defenses`,
  1 AS `pending_confirmation` */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `vw_upcoming_defenses`
--

DROP TABLE IF EXISTS `vw_upcoming_defenses`;
/*!50001 DROP VIEW IF EXISTS `vw_upcoming_defenses`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `vw_upcoming_defenses` AS SELECT
 1 AS `id`,
  1 AS `research_title`,
  1 AS `researcher_name`,
  1 AS `course`,
  1 AS `year_level`,
  1 AS `section_name`,
  1 AS `defense_type`,
  1 AS `defense_date`,
  1 AS `start_time`,
  1 AS `end_time`,
  1 AS `defense_room`,
  1 AS `status`,
  1 AS `panel_name`,
  1 AS `chairperson` */;
SET character_set_client = @saved_cs_client;

--
-- Dumping routines for database 'student_management'
--

--
-- Current Database: `student_management`
--

USE `student_management`;

--
-- Final view structure for view `vw_defense_calendar`
--

/*!50001 DROP VIEW IF EXISTS `vw_defense_calendar`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `vw_defense_calendar` AS select `d`.`id` AS `id`,`d`.`research_title` AS `research_title`,`d`.`researcher_name` AS `researcher_name`,`d`.`defense_type` AS `defense_type`,`d`.`defense_date` AS `defense_date`,`d`.`start_time` AS `start_time`,`d`.`end_time` AS `end_time`,`d`.`defense_room` AS `defense_room`,`d`.`status` AS `status`,`d`.`defense_document` AS `defense_document`,`d`.`defense_document_name` AS `defense_document_name`,`p`.`panel_name` AS `panel_name`,`p`.`chairperson` AS `chairperson` from (`defense_schedules` `d` left join `defense_panels` `p` on(`p`.`id` = `d`.`panel_id`)) where `d`.`status` <> 'Cancelled' */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `vw_defense_panelists`
--

/*!50001 DROP VIEW IF EXISTS `vw_defense_panelists`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `vw_defense_panelists` AS select `dp`.`id` AS `id`,`dp`.`defense_id` AS `defense_id`,`dp`.`panelist_name` AS `panelist_name`,`dp`.`panelist_role` AS `panelist_role`,`dp`.`email` AS `email`,`dp`.`contact_number` AS `contact_number`,`dp`.`availability_status` AS `availability_status`,`dp`.`response_date` AS `response_date`,`dp`.`remarks` AS `remarks`,`d`.`research_title` AS `research_title`,`d`.`researcher_name` AS `researcher_name`,`d`.`defense_type` AS `defense_type`,`d`.`defense_date` AS `defense_date`,`d`.`start_time` AS `start_time`,`d`.`end_time` AS `end_time`,`d`.`defense_room` AS `defense_room`,`d`.`status` AS `defense_status` from (`defense_panelists` `dp` join `defense_schedules` `d` on(`d`.`id` = `dp`.`defense_id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `vw_defense_schedules`
--

/*!50001 DROP VIEW IF EXISTS `vw_defense_schedules`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `vw_defense_schedules` AS select `d`.`id` AS `id`,`d`.`user_id` AS `user_id`,`d`.`academic_term_id` AS `academic_term_id`,`d`.`panel_id` AS `panel_id`,`d`.`research_title` AS `research_title`,`d`.`researcher_name` AS `researcher_name`,`d`.`research_proposal` AS `research_proposal`,`d`.`researcher` AS `researcher`,`d`.`panel` AS `panel`,`d`.`course` AS `course`,`d`.`year_level` AS `year_level`,`d`.`section_name` AS `section_name`,`d`.`defense_type` AS `defense_type`,`d`.`defense_date` AS `defense_date`,`d`.`start_time` AS `start_time`,`d`.`end_time` AS `end_time`,`d`.`defense_room` AS `defense_room`,`d`.`meeting_link` AS `meeting_link`,`d`.`defense_description` AS `defense_description`,`d`.`remarks` AS `remarks`,`d`.`status` AS `status`,`d`.`defense_document` AS `defense_document`,`d`.`defense_document_name` AS `defense_document_name`,`d`.`defense_document_type` AS `defense_document_type`,`d`.`defense_document_size` AS `defense_document_size`,`d`.`document_uploaded_at` AS `document_uploaded_at`,`d`.`scheduled_by` AS `scheduled_by`,`d`.`scheduled_at` AS `scheduled_at`,`d`.`confirmed_at` AS `confirmed_at`,`d`.`completed_at` AS `completed_at`,`d`.`cancelled_at` AS `cancelled_at`,`d`.`cancellation_reason` AS `cancellation_reason`,`d`.`previous_defense_date` AS `previous_defense_date`,`d`.`previous_start_time` AS `previous_start_time`,`d`.`previous_end_time` AS `previous_end_time`,`d`.`reschedule_reason` AS `reschedule_reason`,`d`.`reminder_sent` AS `reminder_sent`,`d`.`reminder_date` AS `reminder_date`,`p`.`panel_name` AS `panel_name`,`p`.`chairperson` AS `chairperson`,`p`.`department` AS `department`,`u`.`student_id` AS `student_id`,`u`.`email` AS `student_email`,`t`.`academic_year` AS `academic_year`,`t`.`semester` AS `semester` from (((`defense_schedules` `d` left join `defense_panels` `p` on(`p`.`id` = `d`.`panel_id`)) left join `users` `u` on(`u`.`id` = `d`.`user_id`)) left join `academic_terms` `t` on(`t`.`id` = `d`.`academic_term_id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `vw_defense_statistics`
--

/*!50001 DROP VIEW IF EXISTS `vw_defense_statistics`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `vw_defense_statistics` AS select (select count(0) from `defense_schedules` where `defense_schedules`.`status` in ('Pending','Scheduled','Confirmed','Rescheduled')) AS `scheduled_defenses`,(select count(0) from `defense_schedules` where `defense_schedules`.`defense_date` >= curdate() and `defense_schedules`.`defense_date` <= curdate() + interval 7 day and `defense_schedules`.`status` in ('Pending','Scheduled','Confirmed','Rescheduled')) AS `upcoming_defenses`,(select count(0) from `defense_schedules` where `defense_schedules`.`status` = 'Completed') AS `completed_defenses`,(select count(0) from `defense_schedules` where `defense_schedules`.`status` = 'Pending') AS `pending_confirmation` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `vw_upcoming_defenses`
--

/*!50001 DROP VIEW IF EXISTS `vw_upcoming_defenses`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `vw_upcoming_defenses` AS select `d`.`id` AS `id`,`d`.`research_title` AS `research_title`,`d`.`researcher_name` AS `researcher_name`,`d`.`course` AS `course`,`d`.`year_level` AS `year_level`,`d`.`section_name` AS `section_name`,`d`.`defense_type` AS `defense_type`,`d`.`defense_date` AS `defense_date`,`d`.`start_time` AS `start_time`,`d`.`end_time` AS `end_time`,`d`.`defense_room` AS `defense_room`,`d`.`status` AS `status`,`p`.`panel_name` AS `panel_name`,`p`.`chairperson` AS `chairperson` from (`defense_schedules` `d` left join `defense_panels` `p` on(`p`.`id` = `d`.`panel_id`)) where `d`.`defense_date` >= curdate() and `d`.`status` in ('Pending','Scheduled','Confirmed','Rescheduled') order by `d`.`defense_date`,`d`.`start_time` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-14 15:44:30
