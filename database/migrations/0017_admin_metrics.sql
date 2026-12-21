-- Panel de superadmin (/admin.html, ver src/Controllers/AdminController.php):
-- lo que hace falta registrar para las métricas que no salen de los datos que ya hay.
-- Nada de esto guarda contenido académico: solo cuándo y qué función se usó.

-- Última actividad de cada usuario. La actualiza Session::currentUser con el mismo
-- límite de una escritura cada 10 minutos que user_sessions.last_used_at (que no
-- sirve sola: la fila se borra al cerrar sesión). Idempotente como 0007.
SET @has_col := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'last_seen_at'
);
SET @ddl := IF(@has_col = 0,
  'ALTER TABLE users ADD COLUMN last_seen_at DATETIME NULL AFTER updated_at, ADD KEY idx_users_last_seen_at (last_seen_at)',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- (updated_at = updated_at en cada escritura, para que no cuente como un cambio de perfil.)
-- Arranque: la última actividad que quedó en las sesiones (o la fecha de alta).
UPDATE users u
LEFT JOIN (SELECT user_id, MAX(last_used_at) AS last_used FROM user_sessions GROUP BY user_id) s ON s.user_id = u.id
SET u.last_seen_at = COALESCE(s.last_used, u.created_at), u.updated_at = u.updated_at
WHERE u.last_seen_at IS NULL;

-- Días en que cada usuario usó la app (una fila por usuario y día, sin nada más):
-- activos por semana, retención por cohorte de alta.
CREATE TABLE IF NOT EXISTS user_activity_days (
  user_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  PRIMARY KEY (user_id, day),
  KEY idx_user_activity_days_day (day),
  CONSTRAINT fk_user_activity_days_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Arranque aproximado con lo que hay: el día de alta y los días de inicio y último
-- uso de cada sesión.
INSERT IGNORE INTO user_activity_days (user_id, day)
SELECT id, DATE(created_at) FROM users;
INSERT IGNORE INTO user_activity_days (user_id, day)
SELECT user_id, DATE(created_at) FROM user_sessions;
INSERT IGNORE INTO user_activity_days (user_id, day)
SELECT user_id, DATE(last_used_at) FROM user_sessions;

-- Uso de funciones puntuales (importar del SIU, Wrapped, pasar de invitado a cuenta).
-- name sale de una lista cerrada (ver App\Repositories\EventRepository). user_id en
-- NULL = alguien en modo invitado: se cuenta, pero no se sabe quién es.
CREATE TABLE IF NOT EXISTS app_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  name VARCHAR(40) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_app_events_name_created (name, created_at),
  KEY idx_app_events_user (user_id),
  CONSTRAINT fk_app_events_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Corridas del scraper de mesas de Guaraní (scheduler, botón del panel o a mano),
-- incluidas las que fallan: guarani_exam_dates.fetched_at solo cambia cuando sale bien.
CREATE TABLE IF NOT EXISTS guarani_fetch_runs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  triggered_by ENUM('scheduler','admin','cli') NOT NULL,
  admin_user_id INT UNSIGNED NULL,
  started_at DATETIME NOT NULL,
  finished_at DATETIME NULL,
  ok TINYINT(1) NULL,
  saved_count INT UNSIGNED NULL,
  message VARCHAR(500) NULL,
  KEY idx_guarani_fetch_runs_started (started_at),
  CONSTRAINT fk_guarani_fetch_runs_admin FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Qué consultó cada superadmin y cuándo (cada request a /api/admin/*).
CREATE TABLE IF NOT EXISTS admin_audit_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_user_id INT UNSIGNED NOT NULL,
  action VARCHAR(60) NOT NULL,
  detail VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_admin_audit_log_created (created_at),
  CONSTRAINT fk_admin_audit_log_admin FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
