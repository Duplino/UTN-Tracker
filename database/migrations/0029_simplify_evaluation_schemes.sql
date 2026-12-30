-- Esquemas de evaluación más simples. Las notas y la regla de promoción son fijas
-- en la UTN (regulariza con 6, promociona con 8 en todos los parciales, como mucho
-- uno levantado en el primer recuperatorio) y viven en el código
-- (src/Domain/StatusCalculator.php y assets/js/statusEngine.js). Lo único que
-- cambia entre materias es la estructura: cuántos parciales, TP y laboratorios.
--
-- 1. "Paradigmas" (8 en dos parciales y el tercero solo aprobado) deja de existir:
--    sus inscripciones pasan a "3 parciales". Primero se mueven y después se borra
--    la fila, porque enrollments tiene ON DELETE CASCADE sobre el esquema.
UPDATE enrollments e
  JOIN evaluation_schemes old_scheme ON old_scheme.id = e.evaluation_scheme_id AND old_scheme.code = 'paradigmas'
  JOIN evaluation_schemes new_scheme ON new_scheme.code = '3-partials'
SET e.evaluation_scheme_id = new_scheme.id;

DELETE FROM evaluation_schemes WHERE code = 'paradigmas';

-- 2. Las notas ya no se configuran por esquema: se sacan del config.
UPDATE evaluation_schemes
SET config = JSON_REMOVE(config, '$.promotion', '$.regularization', '$.approve');

-- 3. Nombres que describen solo la estructura.
UPDATE evaluation_schemes SET name = '2 parciales' WHERE code = '2-partials';
UPDATE evaluation_schemes SET name = '3 parciales' WHERE code = '3-partials';
UPDATE evaluation_schemes SET name = '2 parciales + 1 TP' WHERE code = '2-partials-tp-blocking';
UPDATE evaluation_schemes SET name = '2 parciales + 1 TP (solo para promocionar)' WHERE code = '2-partials-tp-promotion-only';
UPDATE evaluation_schemes SET name = '2 parciales + 4 laboratorios' WHERE code = 'physics-labs';
UPDATE evaluation_schemes SET name = '1 parcial + 1 TP' WHERE code = '1-partial-tp';
UPDATE evaluation_schemes SET name = 'Libre (solo final)' WHERE code = 'libre';
