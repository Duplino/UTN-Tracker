-- Recordatorios por mail y push (ver src/Notifications/ y bin/mail-worker.php).
--
-- notification_settings: qué quiere recibir cada persona y por dónde. Una fila por
-- (concepto, canal) que la persona cambió; si no hay fila vale el default de
-- App\Notifications\Concepts. Los mails de novedades no van acá: siguen en
-- email_unsubscribes, que es lo que usa el link de baja de esos mails.
CREATE TABLE IF NOT EXISTS notification_settings (
  user_id INT UNSIGNED NOT NULL,
  concept VARCHAR(40) NOT NULL,
  channel ENUM('mail','push') NOT NULL,
  enabled TINYINT(1) NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, concept, channel),
  CONSTRAINT fk_notification_settings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Quien ya se había dado de baja de los mails opcionales (cuando la baja era una sola
-- para todos) tampoco recibe por mail las categorías nuevas hasta que las prenda.
INSERT IGNORE INTO notification_settings (user_id, concept, channel, enabled)
SELECT user_id, c.concept, 'mail', 0
FROM email_unsubscribes
CROSS JOIN (
  SELECT 'exam_reminders' AS concept UNION ALL SELECT 'weekly_digest'
  UNION ALL SELECT 'academic_dates' UNION ALL SELECT 'suggestions'
) c;

-- Un navegador o celular donde la persona activó las notificaciones push. El endpoint
-- es la URL del servicio de push del navegador (Google, Mozilla, Apple); p256dh y auth
-- son las claves para cifrar el mensaje. endpoint_hash es para el índice único, porque
-- el endpoint puede ser largo.
CREATE TABLE IF NOT EXISTS push_subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  endpoint VARCHAR(1000) NOT NULL,
  endpoint_hash CHAR(64) NOT NULL,
  p256dh VARCHAR(255) NOT NULL,
  auth VARCHAR(255) NOT NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_success_at DATETIME NULL,
  UNIQUE KEY uq_push_subscriptions_endpoint (endpoint_hash),
  KEY idx_push_subscriptions_user (user_id),
  CONSTRAINT fk_push_subscriptions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Qué recordatorio ya se mandó, para no repetirlo si el worker se reinicia o corre
-- dos veces el mismo día. ref identifica el aviso: por ejemplo
-- "parcial:AM2:1:1:2027-04-20:d7" o "digest:2027-04-19".
CREATE TABLE IF NOT EXISTS notification_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  concept VARCHAR(40) NOT NULL,
  ref VARCHAR(150) NOT NULL,
  channel ENUM('mail','push') NOT NULL,
  ok TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_notification_log (user_id, concept, ref, channel),
  KEY idx_notification_log_created (created_at),
  CONSTRAINT fk_notification_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
