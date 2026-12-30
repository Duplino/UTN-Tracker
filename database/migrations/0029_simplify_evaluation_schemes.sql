-- Esquemas de evaluación más simples, etapa 1 (no borra nada). Las notas y la regla
-- de promoción son fijas en la UTN (regulariza con 6; promociona con 8 en todos los
-- parciales, como mucho uno levantado en el primer recuperatorio) y viven en el
-- código (src/Domain/StatusCalculator.php y assets/js/statusEngine.js). Lo único que
-- cambia entre materias es la estructura: cuántos parciales, TP y laboratorios.
--
-- Esta etapa guarda primero una copia de lo que toca, así se puede volver atrás:
--   evaluation_schemes_backup_0029        filas de evaluation_schemes tal como estaban
--   enrollments_scheme_backup_0029        esquema original de cada inscripción movida
-- La etapa 2 (database/pending/0030_cleanup_evaluation_schemes.sql) borra Paradigmas,
-- las notas del config y estas copias; se pasa a migrations/ en el update siguiente,
-- cuando esta etapa ya anduvo bien en producción.
--
-- Para volver atrás esta etapa (a mano, antes de la etapa 2):
--   UPDATE enrollments e JOIN enrollments_scheme_backup_0029 b ON b.enrollment_id = e.id
--     SET e.evaluation_scheme_id = b.evaluation_scheme_id;
--   UPDATE evaluation_schemes s JOIN evaluation_schemes_backup_0029 b ON b.id = s.id
--     SET s.name = b.name, s.config = b.config;

CREATE TABLE IF NOT EXISTS evaluation_schemes_backup_0029 (
  id INT UNSIGNED NOT NULL PRIMARY KEY,
  code VARCHAR(50) NOT NULL,
  name VARCHAR(255) NOT NULL,
  config JSON NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO evaluation_schemes_backup_0029 (id, code, name, config)
SELECT id, code, name, config FROM evaluation_schemes;

CREATE TABLE IF NOT EXISTS enrollments_scheme_backup_0029 (
  enrollment_id INT UNSIGNED NOT NULL PRIMARY KEY,
  evaluation_scheme_id INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 1. "Paradigmas" (8 en dos parciales y el tercero solo aprobado) deja de usarse:
--    sus inscripciones pasan a "3 parciales". La fila de Paradigmas queda hasta la
--    etapa 2.
INSERT IGNORE INTO enrollments_scheme_backup_0029 (enrollment_id, evaluation_scheme_id)
SELECT e.id, e.evaluation_scheme_id
FROM enrollments e
JOIN evaluation_schemes s ON s.id = e.evaluation_scheme_id AND s.code = 'paradigmas';

UPDATE enrollments e
  JOIN evaluation_schemes old_scheme ON old_scheme.id = e.evaluation_scheme_id AND old_scheme.code = 'paradigmas'
  JOIN evaluation_schemes new_scheme ON new_scheme.code = '3-partials'
SET e.evaluation_scheme_id = new_scheme.id;

-- 2. Los laboratorios se piden siempre solo para promocionar.
UPDATE evaluation_schemes
SET config = JSON_SET(config, '$.labs_required_for', JSON_ARRAY('promotion'))
WHERE code = 'physics-labs';

-- 3. Nombres que describen solo la estructura.
UPDATE evaluation_schemes SET name = '2 parciales' WHERE code = '2-partials';
UPDATE evaluation_schemes SET name = '3 parciales' WHERE code = '3-partials';
UPDATE evaluation_schemes SET name = '3 parciales (en desuso, ver 0029)' WHERE code = 'paradigmas';
UPDATE evaluation_schemes SET name = '2 parciales + 1 TP' WHERE code = '2-partials-tp-blocking';
UPDATE evaluation_schemes SET name = '2 parciales + 1 TP (solo para promocionar)' WHERE code = '2-partials-tp-promotion-only';
UPDATE evaluation_schemes SET name = '2 parciales + 4 laboratorios' WHERE code = 'physics-labs';
UPDATE evaluation_schemes SET name = '1 parcial + 1 TP' WHERE code = '1-partial-tp';
UPDATE evaluation_schemes SET name = 'Libre (solo final)' WHERE code = 'libre';
