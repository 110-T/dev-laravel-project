-- テスト専用データベースを作成する。
--
-- 開発用DB(kakeibo-db)とテスト用DB(kakeibo-test-db)を分離する目的で用意している。
-- RefreshDatabaseは各テストの前後でテーブルを空にするため、
-- 開発用DBを共用すると手元の開発データが消える。
--
-- このファイルは /docker-entrypoint-initdb.d へマウントされ、
-- MySQLのdata directoryが空の初回起動時にのみ実行される。
-- volumeが既に存在する環境へ後から適用する場合は、次を手動で実行する。
--   docker compose exec -T mysql mysql -uroot -proot < docker/mysql-data/init/01-create-test-database.sql

CREATE DATABASE IF NOT EXISTS `kakeibo-test-db`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

GRANT ALL PRIVILEGES ON `kakeibo-test-db`.* TO 'kakeibo-user'@'%';

FLUSH PRIVILEGES;
