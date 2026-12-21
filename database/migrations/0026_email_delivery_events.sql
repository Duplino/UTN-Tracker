-- Qué pasó con cada mail después de salir, según los avisos de Amazon SES (eventos
-- Delivery, Bounce, Complaint, Reject y DeliveryDelay, que llegan por SNS a
-- POST /api/mail/ses-events, ver src/Mail/SesEvents.php).
--
-- email_deliveries.status sigue diciendo si el servidor de mail lo aceptó ('sent') o
-- no ('failed'). Las columnas nuevas dicen qué pasó después:
--   delivered   lo recibió el servidor del destinatario
--   bounced     rebotó (dirección inexistente, casilla llena...)
--   complained  lo marcaron como spam
--   rejected    SES no lo mandó (por ejemplo, contenido con virus)
--   delayed     se está demorando; SES sigue intentando
-- NULL: todavía no llegó ningún aviso (o los avisos no están configurados).
-- Idempotente como 0017.
SET @has_col := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_deliveries' AND COLUMN_NAME = 'outcome'
);
SET @ddl := IF(@has_col = 0,
  "ALTER TABLE email_deliveries
     ADD COLUMN outcome ENUM('delivered','bounced','complained','rejected','delayed') NULL AFTER error,
     ADD COLUMN outcome_detail VARCHAR(255) NULL AFTER outcome,
     ADD COLUMN outcome_at DATETIME NULL AFTER outcome_detail",
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Direcciones a las que no se les vuelve a mandar: rebote permanente (no existe) o
-- marcada como spam. SES también tiene su propia lista de supresión a nivel cuenta;
-- esta es para que el panel no las cuente ni lo intente.
CREATE TABLE IF NOT EXISTS email_suppressions (
  email VARCHAR(255) NOT NULL PRIMARY KEY,
  reason ENUM('bounce','complaint') NOT NULL,
  detail VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
