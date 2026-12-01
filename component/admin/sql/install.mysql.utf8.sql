CREATE TABLE IF NOT EXISTS `#__rateworkimport_jobs` (
 `id` char(32) NOT NULL, `user_id` bigint unsigned NOT NULL, `filename` varchar(255) NOT NULL,
 `format` varchar(8) NOT NULL, `status` varchar(24) NOT NULL DEFAULT 'uploaded',
 `revision` bigint unsigned NOT NULL DEFAULT 0, `headers` longtext NOT NULL,
 `settings` longtext NOT NULL, `meta` longtext NOT NULL, `total` bigint unsigned NOT NULL DEFAULT 0,
 `validation_cursor` bigint unsigned NOT NULL DEFAULT 0, `import_cursor` bigint unsigned NOT NULL DEFAULT 0,
 `created` datetime NOT NULL, `modified` datetime NOT NULL, PRIMARY KEY (`id`), KEY `owner_created` (`user_id`,`created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `#__rateworkimport_rows` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT, `job_id` char(32) NOT NULL, `row_number` bigint unsigned NOT NULL,
 `raw_data` longtext NOT NULL, `status` varchar(24) NOT NULL DEFAULT 'staged',
 `fingerprint` char(64) NOT NULL DEFAULT '', `source_fingerprint` char(64) NOT NULL DEFAULT '', `payload` longtext NOT NULL,
 `article_id` int unsigned NOT NULL DEFAULT 0, `message` text NOT NULL,
 PRIMARY KEY (`id`), UNIQUE KEY `job_source_row` (`job_id`,`row_number`),
 KEY `article_state_id` (`article_id`,`status`,`id`), KEY `job_state_id` (`job_id`,`status`,`id`), KEY `job_fingerprint` (`job_id`,`fingerprint`), KEY `job_source_fingerprint` (`job_id`,`source_fingerprint`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `#__rateworkimport_keys` (
 `fingerprint` char(64) NOT NULL, `job_id` char(32) NOT NULL, `row_id` bigint unsigned NOT NULL,
 `article_id` int unsigned NOT NULL DEFAULT 0, `status` varchar(20) NOT NULL,
 `marker` varchar(90) NOT NULL, `created` datetime NOT NULL,
 PRIMARY KEY (`fingerprint`), KEY `row_id` (`row_id`), KEY `article_id` (`article_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `#__rateworkimport_profiles` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT, `user_id` bigint unsigned NOT NULL,
 `title` varchar(150) NOT NULL, `settings` longtext NOT NULL, `headers` longtext NOT NULL, `created` datetime NOT NULL,
 PRIMARY KEY (`id`), KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
