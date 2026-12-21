-- Mails desde el panel de superadmin (ver src/Controllers/AdminMailController.php y
-- bin/mail-worker.php).
--
-- email_campaigns: cada envío. «test» es un mail de prueba a una sola persona (se
-- manda en el momento); «broadcast» es a todos los usuarios y lo manda el worker
-- cuando llega scheduled_at (UTC, como todas las fechas de la base).
CREATE TABLE IF NOT EXISTS email_campaigns (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('test','broadcast') NOT NULL,
  subject VARCHAR(200) NOT NULL,
  body TEXT NOT NULL,
  cta_label VARCHAR(60) NULL,
  cta_url VARCHAR(500) NULL,
  status ENUM('scheduled','sending','sent','cancelled','failed') NOT NULL DEFAULT 'scheduled',
  scheduled_at DATETIME NOT NULL,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  recipients_total INT UNSIGNED NOT NULL DEFAULT 0,
  sent_count INT UNSIGNED NOT NULL DEFAULT 0,
  failed_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_email_campaigns_status_scheduled (status, scheduled_at),
  CONSTRAINT fk_email_campaigns_admin FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Un renglón por persona y envío. La clave única es lo que evita mandarle dos veces el
-- mismo mail a alguien si el worker se corta a la mitad y retoma.
CREATE TABLE IF NOT EXISTS email_deliveries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  email VARCHAR(255) NOT NULL,
  status ENUM('sent','failed') NOT NULL,
  error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_email_deliveries_campaign_email (campaign_id, email),
  KEY idx_email_deliveries_user (user_id),
  CONSTRAINT fk_email_deliveries_campaign FOREIGN KEY (campaign_id) REFERENCES email_campaigns(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_email_deliveries_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Quién se dio de baja de los mails (link al pie de cada mail, o el botón de Gmail).
-- Una tabla aparte y no una columna en users para no tocar esa tabla.
CREATE TABLE IF NOT EXISTS email_unsubscribes (
  user_id INT UNSIGNED PRIMARY KEY,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_email_unsubscribes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
