#!/usr/bin/env bash

(
    set -euo pipefail

    DUMP_ZIP="/docker-entrypoint-initdb.d/dump/onmk_backup.zip"
    TARGET_DB="${MYSQL_DATABASE:-onmk}"
    MYSQL_SOCKET="${SOCKET:-/var/run/mysqld/mysqld.sock}"

    if [ ! -f "$DUMP_ZIP" ]; then
        echo "[onmk-db] WARNING: Dump archive not found at $DUMP_ZIP, skipping import." >&2
        exit 0
    fi

    EXISTING_USERS_COUNT="$(
        MYSQL_PWD="${MYSQL_ROOT_PASSWORD:-}" mysql \
            --protocol=socket \
            -u root \
            -h localhost \
            --socket="$MYSQL_SOCKET" \
            -N -s -e "SELECT IFNULL((SELECT COUNT(*) FROM \`${TARGET_DB}\`.\`users\`), 0)" 2>/dev/null || echo 0
    )"
    if [ "${EXISTING_USERS_COUNT:-0}" -gt 0 ]; then
        echo "[onmk-db] Table '${TARGET_DB}.users' already contains ${EXISTING_USERS_COUNT} row(s); skipping dump import to prevent overwriting accounts."
        exit 0
    fi

    echo "[onmk-db] Importing SQL dump from $DUMP_ZIP into database '$TARGET_DB'..."

    MYSQL_PWD="${MYSQL_ROOT_PASSWORD:-}" unzip -p "$DUMP_ZIP" '*.sql' | \
        MYSQL_PWD="${MYSQL_ROOT_PASSWORD:-}" mysql \
            --protocol=socket \
            -u root \
            -h localhost \
            --socket="$MYSQL_SOCKET" \
            --max-allowed-packet=256M \
            "$TARGET_DB"

    echo "[onmk-db] Ensuring schema updates beyond dump (patient_assignments)..."
    MYSQL_PWD="${MYSQL_ROOT_PASSWORD:-}" mysql \
        --protocol=socket \
        -u root \
        -h localhost \
        --socket="$MYSQL_SOCKET" \
        "$TARGET_DB" <<'EOSQL'
CREATE TABLE IF NOT EXISTS `patient_assignments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `patient_id` bigint unsigned NOT NULL,
  `doctor_id` bigint unsigned DEFAULT NULL,
  `test_group_id` bigint unsigned NOT NULL,
  `repetitions_total` int unsigned NOT NULL DEFAULT '1',
  `status` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `doctor_comment` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `patient_assignments_patient_id_status_index` (`patient_id`,`status`),
  KEY `patient_assignments_doctor_id_status_index` (`doctor_id`,`status`),
  CONSTRAINT `patient_assignments_patient_id_foreign` FOREIGN KEY (`patient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `patient_assignments_doctor_id_foreign` FOREIGN KEY (`doctor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `patient_assignments_test_group_id_foreign` FOREIGN KEY (`test_group_id`) REFERENCES `test_groups` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_06_231716_create_patient_assignments_table', COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_06_231716_create_patient_assignments_table'
);
EOSQL

    echo "[onmk-db] Database initialization completed."
)
