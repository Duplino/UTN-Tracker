-- Mejoras y requests que mandan los usuarios desde la app (menú de usuario >
-- «Mejoras y requests», ver src/Controllers/FeedbackController.php). Solo con sesión:
-- así se sabe quién lo mandó y se le puede responder por mail. Se revisan en el panel
-- de superadmin, que puede pasarlas a un issue de GitHub (github_issue_url).
CREATE TABLE IF NOT EXISTS feedback (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  kind ENUM('idea','bug','other') NOT NULL,
  message TEXT NOT NULL,
  -- Contexto que agrega el frontend solo (versión de la app, celular o computadora,
  -- carrera que tenía abierta): ayuda a reproducir un error sin preguntarle.
  app_version VARCHAR(40) NULL,
  device ENUM('mobile','desktop') NULL,
  career_code VARCHAR(60) NULL,
  status ENUM('new','planned','done','dismissed') NOT NULL DEFAULT 'new',
  github_issue_url VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_feedback_status_created (status, created_at),
  KEY idx_feedback_user_created (user_id, created_at),
  CONSTRAINT fk_feedback_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
