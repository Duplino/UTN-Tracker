-- Una sola fuente de verdad para las fechas de final: las mesas de la inscripción
-- (enrollment_finals.exam_date), que es lo que se carga en el modal de la materia.
-- Hasta ahora la agenda guardaba sus finales aparte (exam_dates kind 'final'), y
-- una fecha cargada en un lado no aparecía en el otro (ni la nota, que la agenda
-- buscaba por fecha).
--
-- Cada final de la agenda pasa a ser una mesa sin nota de la inscripción de esa
-- materia, en el siguiente número de mesa libre (hasta 4, como en el modal), salvo
-- que la materia ya tenga un final en esa fecha. Después se borran las filas que
-- quedaron representadas en enrollment_finals; las que no tienen inscripción (o
-- no entraron) se dejan, pero la API ya no las muestra.

INSERT INTO enrollment_finals (enrollment_id, attempt_number, grade, exam_date)
SELECT t.enrollment_id, t.base + t.rn, NULL, t.exam_date
FROM (
  SELECT e.id AS enrollment_id,
         d.exam_date,
         COALESCE((SELECT MAX(f.attempt_number) FROM enrollment_finals f WHERE f.enrollment_id = e.id), 0) AS base,
         ROW_NUMBER() OVER (PARTITION BY e.id ORDER BY d.exam_date) AS rn
  FROM (SELECT DISTINCT user_id, subject_id, exam_date FROM exam_dates WHERE kind = 'final') d
  JOIN enrollments e ON e.user_id = d.user_id AND e.subject_id = d.subject_id
  WHERE NOT EXISTS (
    SELECT 1 FROM enrollment_finals f WHERE f.enrollment_id = e.id AND f.exam_date = d.exam_date
  )
) t
WHERE t.base + t.rn <= 4;

DELETE d FROM exam_dates d
JOIN enrollments e ON e.user_id = d.user_id AND e.subject_id = d.subject_id
JOIN enrollment_finals f ON f.enrollment_id = e.id AND f.exam_date = d.exam_date
WHERE d.kind = 'final';
