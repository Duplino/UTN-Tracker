-- Preparación para sumar Civil, Eléctrica y Electrónica (0020-0022).
--
-- 1) Horas reloj de la PPS por carrera. La PPS tiene el mismo código del SIU (231699)
--    en Sistemas, Civil, Eléctrica y Electrónica, así que es una sola materia del
--    catálogo, pero cada plan exige otras horas (200 en Sistemas y Electrónica, 150 en
--    Civil y Eléctrica). Como week_hours/duration en 0011: override opcional en
--    career_subjects (NULL = usar subjects.clock_hours).
--
-- 2) Sistemas de Representación quedó cargada en Mecánica (0006) con id 951610, pero
--    su código del SIU es 951601 (así figura en los planes de Civil y Eléctrica, y es la
--    serie de las materias comunes: 951602 Inglés I, 951603 Inglés II, 951604 IyS). Se
--    corrige el id; las FK a subjects tienen ON UPDATE CASCADE, así que inscripciones,
--    fechas y correlativas siguen apuntando a la misma materia.

ALTER TABLE career_subjects
  ADD COLUMN clock_hours SMALLINT UNSIGNED NULL AFTER duration;

UPDATE subjects SET id = 951601
WHERE id = 951610 AND code = 'SSRR'
  AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM subjects WHERE id = 951601) x);
