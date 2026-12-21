-- Mails personalizados (ver src/Mail/MailVariables.php).
--
-- users.given_name / family_name: nombre y apellido por separado, como los manda
-- Google en cada login. Para quien todavía no volvió a entrar quedan en NULL y
-- MailVariables los saca de display_name (primer espacio). Idempotente como 0017.
SET @has_col := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'given_name'
);
SET @ddl := IF(@has_col = 0,
  'ALTER TABLE users ADD COLUMN given_name VARCHAR(255) NULL AFTER display_name, ADD COLUMN family_name VARCHAR(255) NULL AFTER given_name',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- email_campaigns.audience: a quién le llega un envío a todos (filtros del panel,
-- ver EmailRepository::AUDIENCE_FILTERS). JSON chico, por ejemplo
-- {"subjects":"none","activity":"inactive_30"}. NULL = a todos los suscriptos.
SET @has_col := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_campaigns' AND COLUMN_NAME = 'audience'
);
SET @ddl := IF(@has_col = 0,
  'ALTER TABLE email_campaigns ADD COLUMN audience JSON NULL AFTER cta_url',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
