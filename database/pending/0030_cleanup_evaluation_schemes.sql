-- Esquemas de evaluación más simples, etapa 2: limpieza. NO está en migrations/ a
-- propósito: se mueve ahí (con el número que le toque) en el update siguiente al de
-- 0029_simplify_evaluation_schemes.sql, cuando esa etapa ya anduvo bien en
-- producción. Después de esto ya no se puede volver atrás sin un backup.

-- Por si alguien quedó en Paradigmas entre las dos etapas (no debería: la app ya no
-- lo ofrece). Primero se mueven y después se borra la fila, porque enrollments tiene
-- ON DELETE CASCADE sobre el esquema.
UPDATE enrollments e
  JOIN evaluation_schemes old_scheme ON old_scheme.id = e.evaluation_scheme_id AND old_scheme.code = 'paradigmas'
  JOIN evaluation_schemes new_scheme ON new_scheme.code = '3-partials'
SET e.evaluation_scheme_id = new_scheme.id;

DELETE FROM evaluation_schemes WHERE code = 'paradigmas';

-- Las notas ya no se configuran por esquema (el código las ignora desde 0029).
UPDATE evaluation_schemes
SET config = JSON_REMOVE(config, '$.promotion', '$.regularization', '$.approve');

DROP TABLE IF EXISTS enrollments_scheme_backup_0029;
DROP TABLE IF EXISTS evaluation_schemes_backup_0029;
