-- Envíos del panel por mail o por push, cada uno de una categoría de
-- Configuración > Notificaciones (ver App\Notifications\Concepts). Le llega solo a
-- quien tiene esa categoría prendida en ese canal. Los envíos de antes eran mails de
-- novedades. Idempotente como 0017.
SET @has_col := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_campaigns' AND COLUMN_NAME = 'channel'
);
SET @ddl := IF(@has_col = 0,
  "ALTER TABLE email_campaigns
     ADD COLUMN channel ENUM('mail','push') NOT NULL DEFAULT 'mail' AFTER kind,
     ADD COLUMN category VARCHAR(40) NOT NULL DEFAULT 'news' AFTER channel",
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
