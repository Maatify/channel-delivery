#!/usr/bin/env bash
# Starts the service for the proxy end-to-end check: dependencies, schema, two API keys,
# then the PHP built-in server on 0.0.0.0:8080 (public/index.php). No worker, no SMTP.
set -euo pipefail
composer install --no-interaction --prefer-dist --no-progress --quiet
export MYSQL_PWD="$DB_PASSWORD"
for m in migrations/001_create_email_queue.sql migrations/002_create_api_keys.sql \
         migrations/003_optimize_worker_poll_index.sql migrations/004_create_email_consumer_bindings.sql \
         vendor/maatify/email-delivery/schema/mysql/002_email_enqueue_receipts.sql \
         vendor/maatify/email-delivery/schema/mysql/003_email_queue_receipt_binding.sql \
         vendor/maatify/email-delivery/schema/mysql/004_email_synthetic_requests.sql; do
  mysql --protocol=tcp -h "$DB_HOST" -u "$DB_USERNAME" "$DB_DATABASE" < "$m"
done
# shellcheck disable=SC2016  # PHP code, not shell expansions
php -r '
require "vendor/autoload.php";
$pdo = new PDO("mysql:host=" . getenv("DB_HOST") . ";dbname=" . getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$keys = new Maatify\ChannelDelivery\ApiKey\ApiKeyRepository($pdo);
$keys->create("e2e-client", "e2e-client-key", ["172.31.250.30"]);
$keys->create("e2e-proxy-address", "e2e-proxy-key", ["172.31.250.10", "172.31.250.11", "172.31.250.12"]);
$keys->create("e2e-local", "e2e-local-key", ["127.0.0.1"]);
$pdo->exec("INSERT INTO cd_email_consumer_bindings (api_key_id, consumer_namespace) VALUES (1, \"e2e\"), (2, \"e2e\"), (3, \"e2e\")");
'
exec php -S 0.0.0.0:8080 -t public public/index.php
