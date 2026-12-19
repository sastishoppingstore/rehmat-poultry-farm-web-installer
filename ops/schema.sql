
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_group` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_group_permissions` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `group_id` int NOT NULL,
  `permission_id` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `auth_group_permissions_group_id_permission_id_0cd325b0_uniq` (`group_id`,`permission_id`),
  KEY `auth_group_permissio_permission_id_84c5c92e_fk_auth_perm` (`permission_id`),
  CONSTRAINT `auth_group_permissio_permission_id_84c5c92e_fk_auth_perm` FOREIGN KEY (`permission_id`) REFERENCES `auth_permission` (`id`),
  CONSTRAINT `auth_group_permissions_group_id_b120cbf9_fk_auth_group_id` FOREIGN KEY (`group_id`) REFERENCES `auth_group` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_permission` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `content_type_id` int NOT NULL,
  `codename` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `auth_permission_content_type_id_codename_01ab375a_uniq` (`content_type_id`,`codename`),
  CONSTRAINT `auth_permission_content_type_id_2f476e4b_fk_django_co` FOREIGN KEY (`content_type_id`) REFERENCES `django_content_type` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_user` (
  `id` int NOT NULL AUTO_INCREMENT,
  `password` varchar(128) NOT NULL,
  `last_login` datetime(6) DEFAULT NULL,
  `is_superuser` tinyint(1) NOT NULL,
  `username` varchar(150) NOT NULL,
  `first_name` varchar(150) NOT NULL,
  `last_name` varchar(150) NOT NULL,
  `is_staff` tinyint(1) NOT NULL,
  `is_active` tinyint(1) NOT NULL,
  `date_joined` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_user_groups` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `group_id` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `auth_user_groups_user_id_group_id_94350c0c_uniq` (`user_id`,`group_id`),
  KEY `auth_user_groups_group_id_97559544_fk_auth_group_id` (`group_id`),
  CONSTRAINT `auth_user_groups_group_id_97559544_fk_auth_group_id` FOREIGN KEY (`group_id`) REFERENCES `auth_group` (`id`),
  CONSTRAINT `auth_user_groups_user_id_6a12ed8b_fk_auth_user_id` FOREIGN KEY (`user_id`) REFERENCES `auth_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_user_user_permissions` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `permission_id` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `auth_user_user_permissions_user_id_permission_id_14a6b632_uniq` (`user_id`,`permission_id`),
  KEY `auth_user_user_permi_permission_id_1fbb5f2c_fk_auth_perm` (`permission_id`),
  CONSTRAINT `auth_user_user_permi_permission_id_1fbb5f2c_fk_auth_perm` FOREIGN KEY (`permission_id`) REFERENCES `auth_permission` (`id`),
  CONSTRAINT `auth_user_user_permissions_user_id_a95ead1b_fk_auth_user_id` FOREIGN KEY (`user_id`) REFERENCES `auth_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `django_content_type` (
  `id` int NOT NULL AUTO_INCREMENT,
  `app_label` varchar(100) NOT NULL,
  `model` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `django_content_type_app_label_model_76bd3d3b_uniq` (`app_label`,`model`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `django_migrations` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `app` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `applied` datetime(6) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `django_session` (
  `session_key` varchar(40) NOT NULL,
  `session_data` longtext NOT NULL,
  `expire_date` datetime(6) NOT NULL,
  PRIMARY KEY (`session_key`),
  KEY `django_session_expire_date_a5c62663` (`expire_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_account` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `egg_balance` bigint unsigned NOT NULL,
  `referrer_id` int DEFAULT NULL,
  `user_id` int NOT NULL,
  `first_fulfilled_at` datetime(6) DEFAULT NULL,
  `points_balance` bigint unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `farm_account_referrer_id_48224dab_fk_auth_user_id` (`referrer_id`),
  CONSTRAINT `farm_account_referrer_id_48224dab_fk_auth_user_id` FOREIGN KEY (`referrer_id`) REFERENCES `auth_user` (`id`),
  CONSTRAINT `farm_account_user_id_8e5a263c_fk_auth_user_id` FOREIGN KEY (`user_id`) REFERENCES `auth_user` (`id`),
  CONSTRAINT `farm_account_chk_1` CHECK ((`egg_balance` >= 0)),
  CONSTRAINT `farm_account_chk_2` CHECK ((`points_balance` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_claim` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `title` varchar(100) NOT NULL,
  `cash_pkr` int unsigned DEFAULT NULL,
  `cost` int unsigned NOT NULL,
  `status` varchar(12) NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `decided_at` datetime(6) DEFAULT NULL,
  `reason` varchar(300) NOT NULL,
  `decided_by_id` int DEFAULT NULL,
  `user_id` int NOT NULL,
  `item_id` bigint NOT NULL,
  `milestone_auto` tinyint(1) NOT NULL DEFAULT 0,
  KEY `rehmat_milestone_lookup` (`user_id`,`item_id`,`milestone_auto`),
  CONSTRAINT farm_claim_cash_amount_chk CHECK (`cash_pkr` IS NULL OR `cash_pkr` BETWEEN 1 AND 10000000),
  PRIMARY KEY (`id`),
  KEY `farm_claim_decided_by_id_62fedfe5_fk_auth_user_id` (`decided_by_id`),
  KEY `farm_claim_user_id_c01dd0f9_fk_auth_user_id` (`user_id`),
  KEY `farm_claim_item_id_f1fda730_fk_farm_prize_id` (`item_id`),
  CONSTRAINT `farm_claim_decided_by_id_62fedfe5_fk_auth_user_id` FOREIGN KEY (`decided_by_id`) REFERENCES `auth_user` (`id`),
  CONSTRAINT `farm_claim_item_id_f1fda730_fk_farm_prize_id` FOREIGN KEY (`item_id`) REFERENCES `farm_prize` (`id`),
  CONSTRAINT `farm_claim_user_id_c01dd0f9_fk_auth_user_id` FOREIGN KEY (`user_id`) REFERENCES `auth_user` (`id`),
  CONSTRAINT `farm_claim_chk_1` CHECK ((`cost` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_collection` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `quantity` int unsigned NOT NULL,
  `reference` varchar(100) NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `actor_id` int NOT NULL,
  `lot_id` bigint NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reference` (`reference`),
  KEY `farm_collection_actor_id_1c6bcbf3_fk_auth_user_id` (`actor_id`),
  KEY `farm_collection_lot_id_9f868528_fk_farm_lot_id` (`lot_id`),
  CONSTRAINT `farm_collection_actor_id_1c6bcbf3_fk_auth_user_id` FOREIGN KEY (`actor_id`) REFERENCES `auth_user` (`id`),
  CONSTRAINT `farm_collection_lot_id_9f868528_fk_farm_lot_id` FOREIGN KEY (`lot_id`) REFERENCES `farm_lot` (`id`),
  CONSTRAINT `farm_collection_chk_1` CHECK ((`quantity` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_config` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `channel_url` varchar(200) NOT NULL,
  `contact_url` varchar(200) NOT NULL,
  `hen_price_paisa` int unsigned NOT NULL,
  `egg_price_paisa` int unsigned NOT NULL,
  `plan_days` smallint unsigned NOT NULL,
  `page_copy` json NOT NULL,
  `referral_points` int unsigned NOT NULL,
  `site_name` varchar(80) NOT NULL,
  `support_note` varchar(220) NOT NULL,
  `tagline` varchar(180) NOT NULL,
  `team_label` varchar(60) NOT NULL,
  `ceo_url` varchar(200) NOT NULL,
  `group_url` varchar(200) NOT NULL,
  `confirmation_enabled` tinyint(1) NOT NULL,
  `confirmation_title` varchar(100) NOT NULL,
  `merchant_enabled` tinyint(1) NOT NULL,
  `merchant_method` varchar(20) NOT NULL,
  `merchant_number` varchar(30) NOT NULL,
  `merchant_title` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `farm_config_chk_1` CHECK ((`hen_price_paisa` >= 0)),
  CONSTRAINT `farm_config_chk_2` CHECK ((`egg_price_paisa` >= 0)),
  CONSTRAINT `farm_config_chk_3` CHECK ((`plan_days` >= 0)),
  CONSTRAINT `farm_config_chk_4` CHECK ((`referral_points` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_entry` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `kind` varchar(30) NOT NULL,
  `delta` bigint NOT NULL,
  `reason` varchar(300) NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `actor_id` int DEFAULT NULL,
  `user_id` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `farm_entry_actor_id_293a098d_fk_auth_user_id` (`actor_id`),
  KEY `farm_entry_user_id_dca76afa_fk_auth_user_id` (`user_id`),
  CONSTRAINT `farm_entry_actor_id_293a098d_fk_auth_user_id` FOREIGN KEY (`actor_id`) REFERENCES `auth_user` (`id`),
  CONSTRAINT `farm_entry_user_id_dca76afa_fk_auth_user_id` FOREIGN KEY (`user_id`) REFERENCES `auth_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_lot` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `quantity` int unsigned NOT NULL,
  `purchased_at` datetime(6) NOT NULL,
  `next_egg_at` datetime(6) NOT NULL,
  `user_id` int NOT NULL,
  `order_id` bigint NOT NULL,
  `verified_available` bigint unsigned NOT NULL,
  `plan_days` smallint unsigned DEFAULT NULL,
  `remaining_daily` smallint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_id` (`order_id`),
  KEY `farm_lot_user_id_f7fe1d69_fk_auth_user_id` (`user_id`),
  KEY `farm_lot_next_egg_at_69de0636` (`next_egg_at`),
  CONSTRAINT `farm_lot_order_id_5ed6bce8_fk_farm_order_id` FOREIGN KEY (`order_id`) REFERENCES `farm_order` (`id`),
  CONSTRAINT `farm_lot_user_id_f7fe1d69_fk_auth_user_id` FOREIGN KEY (`user_id`) REFERENCES `auth_user` (`id`),
  CONSTRAINT `farm_lot_chk_1` CHECK ((`quantity` >= 0)),
  CONSTRAINT `farm_lot_chk_2` CHECK ((`verified_available` >= 0)),
  CONSTRAINT `farm_lot_chk_3` CHECK ((`plan_days` >= 0)),
  CONSTRAINT `farm_lot_chk_4` CHECK ((`remaining_daily` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_manualsettlement` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `reference` varchar(80) NOT NULL,
  `verified_at` datetime(6) NOT NULL,
  `amount_paisa` bigint unsigned NOT NULL,
  `order_id` bigint NOT NULL,
  `verified_by_id` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reference` (`reference`),
  UNIQUE KEY `order_id` (`order_id`),
  KEY `farm_manualsettlement_verified_by_id_e328f763_fk_auth_user_id` (`verified_by_id`),
  CONSTRAINT `farm_manualsettlement_order_id_e0bfeb74_fk_farm_order_id` FOREIGN KEY (`order_id`) REFERENCES `farm_order` (`id`),
  CONSTRAINT `farm_manualsettlement_verified_by_id_e328f763_fk_auth_user_id` FOREIGN KEY (`verified_by_id`) REFERENCES `auth_user` (`id`),
  CONSTRAINT `farm_manualsettlement_chk_1` CHECK ((`amount_paisa` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_notice` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `text` varchar(250) NOT NULL,
  `read` tinyint(1) NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `user_id` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `farm_notice_user_id_d7450dc9_fk_auth_user_id` (`user_id`),
  CONSTRAINT `farm_notice_user_id_d7450dc9_fk_auth_user_id` FOREIGN KEY (`user_id`) REFERENCES `auth_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_order` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `kind` varchar(8) NOT NULL,
  `status` varchar(9) NOT NULL,
  `quantity` int unsigned NOT NULL,
  `amount_paisa` bigint unsigned NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `decided_at` datetime(6) DEFAULT NULL,
  `reason` varchar(300) NOT NULL,
  `decided_by_id` int DEFAULT NULL,
  `user_id` int NOT NULL,
  `plan_days` smallint unsigned DEFAULT NULL,
  `referral_points` int unsigned NOT NULL,
  `checkout_required` tinyint(1) NOT NULL,
  `merchant_method` varchar(20) NOT NULL,
  `merchant_number` varchar(30) NOT NULL,
  `merchant_title` varchar(100) NOT NULL,
  `payout_method` varchar(20) NOT NULL,
  `payout_number` varchar(30) NOT NULL,
  `payout_title` varchar(100) NOT NULL,
  `settlement_reference` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `farm_order_decided_by_id_3c102b8f_fk_auth_user_id` (`decided_by_id`),
  KEY `farm_order_user_id_7c6f7530_fk_auth_user_id` (`user_id`),
  CONSTRAINT `farm_order_decided_by_id_3c102b8f_fk_auth_user_id` FOREIGN KEY (`decided_by_id`) REFERENCES `auth_user` (`id`),
  CONSTRAINT `farm_order_user_id_7c6f7530_fk_auth_user_id` FOREIGN KEY (`user_id`) REFERENCES `auth_user` (`id`),
  CONSTRAINT `farm_order_chk_1` CHECK ((`quantity` >= 0)),
  CONSTRAINT `farm_order_chk_2` CHECK ((`amount_paisa` >= 0)),
  CONSTRAINT `farm_order_chk_3` CHECK ((`plan_days` >= 0)),
  CONSTRAINT `farm_order_chk_4` CHECK ((`referral_points` >= 0)),
  CONSTRAINT `order_positive_quantity` CHECK ((`quantity` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_paymentproof` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `reference` varchar(80) NOT NULL,
  `image` longblob NOT NULL,
  `submitted_at` datetime(6) NOT NULL,
  `order_id` bigint NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reference` (`reference`),
  UNIQUE KEY `order_id` (`order_id`),
  CONSTRAINT `farm_paymentproof_order_id_2daa75ad_fk_farm_order_id` FOREIGN KEY (`order_id`) REFERENCES `farm_order` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_prize` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `category` varchar(60) NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` varchar(500) NOT NULL,
  `cash_pkr` int unsigned DEFAULT NULL,
  `cost` int unsigned NOT NULL,
  `stock` int unsigned NOT NULL,
  `active` tinyint(1) NOT NULL,
  `milestone_metric` enum('points','hens','eggs') NOT NULL DEFAULT 'points',
  `milestone_target` int unsigned NOT NULL DEFAULT 0,
  KEY `rehmat_milestone_scan` (`milestone_metric`,`active`,`milestone_target`),
  CONSTRAINT farm_prize_cash_amount_chk CHECK (`cash_pkr` IS NULL OR `cash_pkr` BETWEEN 1 AND 10000000),
  PRIMARY KEY (`id`),
  CONSTRAINT `farm_prize_chk_1` CHECK ((`cost` >= 0)),
  CONSTRAINT `farm_prize_chk_2` CHECK ((`stock` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_prizeimage` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `data` longblob NOT NULL,
  `revision` char(32) NOT NULL,
  `alt` varchar(140) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `prize_id` bigint NOT NULL,
  `updated_by_id` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `prize_id` (`prize_id`),
  KEY `farm_prizeimage_updated_by_id_35541e99_fk_auth_user_id` (`updated_by_id`),
  CONSTRAINT `farm_prizeimage_prize_id_ca173de8_fk_farm_prize_id` FOREIGN KEY (`prize_id`) REFERENCES `farm_prize` (`id`),
  CONSTRAINT `farm_prizeimage_updated_by_id_35541e99_fk_auth_user_id` FOREIGN KEY (`updated_by_id`) REFERENCES `auth_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_rewardentry` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `delta` bigint NOT NULL,
  `reason` varchar(300) NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `actor_id` int DEFAULT NULL,
  `order_id` bigint DEFAULT NULL,
  `user_id` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_id` (`order_id`),
  KEY `farm_rewardentry_actor_id_5dedface_fk_auth_user_id` (`actor_id`),
  KEY `farm_rewardentry_user_id_cd68aebc_fk_auth_user_id` (`user_id`),
  CONSTRAINT `farm_rewardentry_actor_id_5dedface_fk_auth_user_id` FOREIGN KEY (`actor_id`) REFERENCES `auth_user` (`id`),
  CONSTRAINT `farm_rewardentry_order_id_df2dc707_fk_farm_order_id` FOREIGN KEY (`order_id`) REFERENCES `farm_order` (`id`),
  CONSTRAINT `farm_rewardentry_user_id_cd68aebc_fk_auth_user_id` FOREIGN KEY (`user_id`) REFERENCES `auth_user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farm_throttle` (
  `key` varchar(120) NOT NULL,
  `expires_at` datetime(6) NOT NULL,
  `count` int unsigned NOT NULL,
  PRIMARY KEY (`key`),
  KEY `farm_throttle_expires_at_b027658e` (`expires_at`),
  CONSTRAINT `farm_throttle_chk_1` CHECK ((`count` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;


-- PHP runtime tables. Install this only in a new, empty Rehmat database.
ALTER TABLE auth_user ADD COLUMN rehmat_epoch INT UNSIGNED NOT NULL DEFAULT 0;
CREATE TABLE rehmat_reset (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 expires_at DATETIME(6) NOT NULL,
 created_at DATETIME(6) NOT NULL,
 INDEX reset_user(user_id),
 CONSTRAINT reset_user_fk FOREIGN KEY(user_id) REFERENCES auth_user(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO farm_config
 (id,channel_url,contact_url,hen_price_paisa,egg_price_paisa,plan_days,referral_points,team_label,site_name,tagline,support_note,page_copy,ceo_url,group_url,confirmation_enabled,confirmation_title,merchant_enabled,merchant_method,merchant_number,merchant_title)
 VALUES(1,'','',0,0,0,0,'My Team','Rehmat Poultry Farm','Manage hens and verify egg credits.','','{}','','',0,'Farm purchase confirmation',0,'Easypaisa','','');
-- One-time configuration extension for a pre-0.2 local PHP test database.
ALTER TABLE farm_config
 ADD COLUMN theme VARCHAR(12) NOT NULL DEFAULT 'violet',
 ADD COLUMN hen_label VARCHAR(70) NOT NULL DEFAULT 'Rehmat Hen',
 ADD COLUMN quick_quantities JSON NULL,
 ADD COLUMN min_sale_eggs INT UNSIGNED NOT NULL DEFAULT 1,
 ADD COLUMN max_sale_eggs INT UNSIGNED NOT NULL DEFAULT 10000,
 ADD COLUMN max_purchase_hens INT UNSIGNED NOT NULL DEFAULT 100;
UPDATE farm_config SET quick_quantities='[1,3,5,10]' WHERE id=1 AND quick_quantities IS NULL;
-- Apply once, after ops/schema.sql, to the isolated Rehmat database.
ALTER TABLE farm_config
    ADD COLUMN support_enabled TINYINT(1) NOT NULL DEFAULT 1;

CREATE TABLE rehmat_support_ticket (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    subject VARCHAR(140) NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'open',
    priority VARCHAR(12) NOT NULL DEFAULT 'normal',
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY rehmat_support_customer_updated (user_id, updated_at, id),
    KEY rehmat_support_queue (status, priority, updated_at, id),
    CONSTRAINT rehmat_support_ticket_user_fk FOREIGN KEY (user_id) REFERENCES auth_user (id),
    CONSTRAINT rehmat_support_ticket_status_ck CHECK (status IN ('open', 'resolved')),
    CONSTRAINT rehmat_support_ticket_priority_ck CHECK (priority IN ('normal', 'urgent'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rehmat_support_message (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id BIGINT UNSIGNED NOT NULL,
    author_id INT NOT NULL,
    sender VARCHAR(12) NOT NULL,
    message VARCHAR(4000) NOT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY rehmat_support_message_order (ticket_id, id),
    CONSTRAINT rehmat_support_message_ticket_fk FOREIGN KEY (ticket_id) REFERENCES rehmat_support_ticket (id),
    CONSTRAINT rehmat_support_message_author_fk FOREIGN KEY (author_id) REFERENCES auth_user (id),
    CONSTRAINT rehmat_support_message_sender_ck CHECK (sender IN ('customer', 'staff'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rehmat_admin_event (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 actor_id INT NOT NULL,
 kind VARCHAR(48) NOT NULL,
 summary VARCHAR(240) NOT NULL,
 created_at DATETIME(6) NOT NULL,
 INDEX admin_event_date (created_at,id),
 CONSTRAINT rehmat_admin_actor_fk FOREIGN KEY(actor_id) REFERENCES auth_user(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE rehmat_recovery (
 user_id INT NOT NULL PRIMARY KEY,
 code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME(6) NOT NULL,
 CONSTRAINT rehmat_recovery_user_fk FOREIGN KEY(user_id) REFERENCES auth_user(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE farm_account ADD COLUMN whatsapp VARCHAR(11) NOT NULL DEFAULT '';

CREATE TABLE rehmat_remember (
 selector CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 user_id INT NOT NULL,
 epoch INT UNSIGNED NOT NULL,
 expires_at DATETIME(6) NOT NULL,
 INDEX rehmat_remember_user(user_id,expires_at),
 CONSTRAINT rehmat_remember_user_fk FOREIGN KEY(user_id) REFERENCES auth_user(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE farm_config ADD COLUMN faq_list JSON NULL;
ALTER TABLE auth_user ADD COLUMN rehmat_role VARCHAR(20) NOT NULL DEFAULT 'operations';
ALTER TABLE rehmat_reset ADD COLUMN purpose VARCHAR(16) NOT NULL DEFAULT 'customer';
-- Apply once, after the base Rehmat PHP schema. This migration does not change legacy orders.
CREATE TABLE rehmat_plan (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(100) NOT NULL,
 description VARCHAR(1200) NOT NULL DEFAULT '',
 terms VARCHAR(2500) NOT NULL DEFAULT '',
 price_paisa INT UNSIGNED NOT NULL,
 duration_days SMALLINT UNSIGNED NOT NULL,
 stock INT UNSIGNED NOT NULL DEFAULT 0,
 max_per_order SMALLINT UNSIGNED NOT NULL,
 referral_points INT UNSIGNED NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 1,
 revision CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 image LONGBLOB NULL,
 created_by_id INT NOT NULL,
 updated_by_id INT NOT NULL,
 created_at DATETIME(6) NOT NULL,
 updated_at DATETIME(6) NOT NULL,
 INDEX rehmat_plan_active_order (active,id),
 CONSTRAINT rehmat_plan_creator_fk FOREIGN KEY (created_by_id) REFERENCES auth_user(id),
 CONSTRAINT rehmat_plan_editor_fk FOREIGN KEY (updated_by_id) REFERENCES auth_user(id),
 CONSTRAINT rehmat_plan_duration_chk CHECK (duration_days BETWEEN 1 AND 365),
 CONSTRAINT rehmat_plan_quantity_chk CHECK (max_per_order BETWEEN 1 AND 100),
 CONSTRAINT rehmat_plan_price_chk CHECK (price_paisa BETWEEN 1 AND 100000000),
 CONSTRAINT rehmat_plan_referral_chk CHECK (referral_points <= 10000),
 CONSTRAINT rehmat_plan_image_pair_chk CHECK ((revision IS NULL AND image IS NULL) OR (revision IS NOT NULL AND image IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE farm_order
 ADD COLUMN plan_id BIGINT NULL,
 ADD COLUMN plan_snapshot JSON NULL,
 ADD COLUMN plan_stock_held TINYINT(1) NOT NULL DEFAULT 0,
 ADD INDEX farm_order_plan_held (plan_id,plan_stock_held),
 ADD CONSTRAINT farm_order_catalog_plan_fk FOREIGN KEY(plan_id) REFERENCES rehmat_plan(id);

CREATE TABLE rehmat_plan_stock (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 plan_id BIGINT NOT NULL,
 order_id BIGINT NULL,
 actor_id INT NULL,
 kind VARCHAR(20) NOT NULL,
 quantity_delta INT NOT NULL,
 reason VARCHAR(300) NOT NULL,
 created_at DATETIME(6) NOT NULL,
 UNIQUE KEY rehmat_plan_stock_order_kind (order_id,kind),
 INDEX rehmat_plan_stock_plan_id (plan_id,id),
 CONSTRAINT rehmat_plan_stock_plan_fk FOREIGN KEY (plan_id) REFERENCES rehmat_plan(id),
 CONSTRAINT rehmat_plan_stock_order_fk FOREIGN KEY (order_id) REFERENCES farm_order(id),
 CONSTRAINT rehmat_plan_stock_actor_fk FOREIGN KEY (actor_id) REFERENCES auth_user(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Apply after the Rehmat base schema. This adds empty CMS tables only.
CREATE TABLE rehmat_content (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    kind VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    slug VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NULL,
    details JSON NOT NULL,
    published TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    updated_by INT NOT NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY rehmat_content_unique_slug (kind, slug),
    KEY rehmat_content_listing (kind, published, sort_order, id),
    CONSTRAINT rehmat_content_kind_ck CHECK (kind IN ('gallery', 'reviews', 'policies', 'documents')),
    CONSTRAINT rehmat_content_published_ck CHECK (published IN (0, 1)),
    CONSTRAINT rehmat_content_updated_by_fk FOREIGN KEY (updated_by) REFERENCES auth_user (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rehmat_content_image (
    item_id BIGINT UNSIGNED NOT NULL,
    image MEDIUMBLOB NOT NULL,
    alt VARCHAR(140) NOT NULL,
    revision CHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    updated_by INT NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (item_id),
    CONSTRAINT rehmat_content_image_item_fk FOREIGN KEY (item_id) REFERENCES rehmat_content (id) ON DELETE CASCADE,
    CONSTRAINT rehmat_content_image_actor_fk FOREIGN KEY (updated_by) REFERENCES auth_user (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rehmat_content_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    kind VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    action_taken VARCHAR(18) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor_id INT NOT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY rehmat_content_audit_item (item_id, id),
    CONSTRAINT rehmat_content_audit_actor_fk FOREIGN KEY (actor_id) REFERENCES auth_user (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE farm_config ADD COLUMN show_public_stats TINYINT(1) NOT NULL DEFAULT 0;
CREATE TABLE rehmat_terms_acceptance (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 content_id BIGINT UNSIGNED NOT NULL,
 version CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 title VARCHAR(160) NOT NULL,
 body MEDIUMTEXT NOT NULL,
 accepted_at DATETIME(6) NOT NULL,
 KEY terms_user (user_id,id),
 CONSTRAINT rehmat_terms_acceptance_user FOREIGN KEY(user_id) REFERENCES auth_user(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX rehmat_order_report_date ON farm_order(created_at,id);
-- Apply after the Rehmat base schema. No payment keys or customer data are seeded.
CREATE TABLE rehmat_customer_preference (
    user_id INT NOT NULL,
    city VARCHAR(80) NOT NULL DEFAULT '',
    announcements_opt_in TINYINT(1) NOT NULL DEFAULT 0,
    payout_nonce BINARY(24) NULL,
    payout_cipher VARBINARY(768) NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT rehmat_customer_preference_user_fk FOREIGN KEY (user_id) REFERENCES auth_user (id) ON DELETE CASCADE,
    CONSTRAINT rehmat_customer_preference_opt_ck CHECK (announcements_opt_in IN (0, 1)),
    CONSTRAINT rehmat_customer_preference_payout_ck CHECK ((payout_nonce IS NULL) = (payout_cipher IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rehmat_profile_photo (
    user_id INT NOT NULL,
    image MEDIUMBLOB NOT NULL,
    revision CHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT rehmat_profile_photo_user_fk FOREIGN KEY (user_id) REFERENCES auth_user (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Add after schema-plans.sql on existing Rehmat installs; no historical attribution.
ALTER TABLE farm_config ADD COLUMN sale_by_lot TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE farm_lot ADD COLUMN sellable_eggs BIGINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE farm_order
    ADD COLUMN sale_lot_id BIGINT NULL,
    ADD COLUMN sale_new TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN sale_payout_started_at DATETIME(6) NULL,
    ADD COLUMN sale_payout_started_by_id INT NULL,
    ADD CONSTRAINT rehmat_sale_selected_lot FOREIGN KEY (sale_lot_id) REFERENCES farm_lot(id),
    ADD CONSTRAINT rehmat_sale_payout_owner FOREIGN KEY (sale_payout_started_by_id) REFERENCES auth_user(id);
CREATE TABLE rehmat_sale_allocation (
    order_id BIGINT NOT NULL,
    lot_id BIGINT NOT NULL,
    quantity INT UNSIGNED NOT NULL CHECK (quantity > 0),
    released_at DATETIME(6) NULL,
    PRIMARY KEY (order_id,lot_id),
    CONSTRAINT rehmat_sale_alloc_order FOREIGN KEY (order_id) REFERENCES farm_order(id),
    CONSTRAINT rehmat_sale_alloc_lot FOREIGN KEY (lot_id) REFERENCES farm_lot(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rehmat_announcement (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(90) NOT NULL,
 body VARCHAR(150) NOT NULL,
 author_id INT NOT NULL,
 sent_by INT NULL,
 created_at DATETIME(6) NOT NULL,
 published_at DATETIME(6) NULL,
 delivered INT UNSIGNED NOT NULL DEFAULT 0,
 CONSTRAINT rehmat_announcement_author FOREIGN KEY (author_id) REFERENCES auth_user(id),
 CONSTRAINT rehmat_announcement_sender FOREIGN KEY (sent_by) REFERENCES auth_user(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE farm_config ADD COLUMN withdrawals_enabled TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE rehmat_customer_preference ADD COLUMN staff_payout_opt_in TINYINT(1) NOT NULL DEFAULT 0;
