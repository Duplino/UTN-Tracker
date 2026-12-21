-- UTN-Tracker: seed de Ingeniería en Energía Eléctrica - Q23, generado a partir del plan de estudios
-- 2023 de Franja Morada (ELECTRICA.pdf). Mismo esquema que 0006_seed_mecanica.sql:
-- re-ejecutable, borra y vuelve a cargar el curriculum de esta carrera; las materias
-- nuevas se upsertean en el catálogo global con su código del SIU como id.
-- Los códigos se cotejaron con las mesas de examen del plan en Guaraní (FRBA).
--
-- Materias compartidas con otras carreras (mismo código SIU = misma materia global,
-- se reusan por code): AGA, AM1, AM2, ECO, F1, F2, InglesI, InglesII, IyS, Leg, PPS-SI, PyE, QG, SSRR.
-- Su carga horaria en esta carrera va como override en career_subjects.
-- Códigos con sufijo -EE: la abreviatura del plan ya la usa otra materia del catálogo.
-- Solo hay correlativas para cursar (lo que trae el plan); el final del Proyecto Final
-- ("todas las materias") lo resuelve el frontend por kind.

SET NAMES utf8mb4;

DELETE sr FROM subject_requirements sr
  JOIN career_subjects cs ON cs.id = sr.career_subject_id
  JOIN careers c ON c.id = cs.career_id WHERE c.code = 'Q23';
DELETE cs FROM career_subjects cs JOIN careers c ON c.id = cs.career_id WHERE c.code = 'Q23';
DELETE cm FROM career_modules cm JOIN careers c ON c.id = cm.career_id WHERE c.code = 'Q23';

INSERT INTO careers (code, name, has_intermediate_title, intermediate_title_name, base_layout_name)
VALUES ('Q23', 'Ingeniería en Energía Eléctrica - Q23', 0, NULL, 'Franja Morada')
AS new_career
ON DUPLICATE KEY UPDATE
  name = new_career.name,
  has_intermediate_title = new_career.has_intermediate_title,
  intermediate_title_name = new_career.intermediate_title_name,
  base_layout_name = new_career.base_layout_name;

-- Electivas: el plan no trae la oferta ("según electiva"), así que por ahora sin cupos.
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g1', 'Primer Nivel', 1, 0 FROM careers WHERE code = 'Q23';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g2', 'Segundo Nivel', 2, 0 FROM careers WHERE code = 'Q23';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g3', 'Tercer Nivel', 3, 0 FROM careers WHERE code = 'Q23';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g4', 'Cuarto Nivel', 4, 0 FROM careers WHERE code = 'Q23';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g5', 'Quinto Nivel', 5, 0 FROM careers WHERE code = 'Q23';

INSERT INTO subjects (id, code, name, week_hours, duration, kind, clock_hours) VALUES
  (950520, 'Int1', 'Integración Eléctrica I', 3, 'anual', 'materia', NULL),
  (950599, 'FI-EE', 'Fundamentos de Informática', 2, 'anual', 'materia', NULL),
  (950523, 'Int2', 'Integración Eléctrica II', 3, 'anual', 'materia', NULL),
  (950524, 'Est-EE', 'Estabilidad', 4, 'anual', 'materia', NULL),
  (950527, 'MT', 'Mecánica Técnica', 2, 'anual', 'materia', NULL),
  (950521, 'Etecnia1', 'Electrotecnia I', 6, 'anual', 'materia', NULL),
  (950598, 'CN', 'Cálculo Numérico', 2, 'anual', 'materia', NULL),
  (950528, 'ME1-EE', 'Máquinas Eléctricas I', 6, 'anual', 'materia', NULL),
  (950531, 'F3', 'Física III', 2, 'anual', 'materia', NULL),
  (950530, 'Termo-EE', 'Termodinámica', 3, 'anual', 'materia', NULL),
  (950538, 'TEME', 'Tecnología y Ensayos de Materiales Eléctricos', 3, 'anual', 'materia', NULL),
  (950529, 'Etecnia2', 'Electrotecnia II', 4, 'anual', 'materia', NULL),
  (950525, 'IME', 'Instrumentos y Mediciones Eléctricas', 3, 'anual', 'materia', NULL),
  (230530, 'FAS', 'Fundamentos para Análisis de Señales', 3, 'anual', 'materia', NULL),
  (950526, 'TC-EE', 'Teoría de los Campos', 3, 'anual', 'materia', NULL),
  (230531, 'TI', 'Taller Interdisciplinario', 0, 'anual', 'materia', NULL),
  (950535, 'IEL', 'Instalaciones Eléctricas y Luminotecnia', 6, 'anual', 'materia', NULL),
  (950533, 'ME2-EE', 'Máquinas Eléctricas II', 6, 'anual', 'materia', NULL),
  (950534, 'SREMA', 'Seguridad, Riesgo Eléctrico y Medio Ambiente', 2, 'anual', 'materia', NULL),
  (950597, 'E1-EE', 'Electrónica I', 4, 'anual', 'materia', NULL),
  (950536, 'CA-EE', 'Control Automático', 5, 'anual', 'materia', NULL),
  (950537, 'MTHF', 'Máquinas Térmicas, Hidráulicas y de Fluidos', 3, 'anual', 'materia', NULL),
  (950594, 'PF-EE', 'Proyecto Final', 3, 'anual', 'proyecto_final', NULL),
  (950596, 'GTDEE', 'Generación, Transmisión y Distribución de la Energía Eléctrica', 6, 'anual', 'materia', NULL),
  (950541, 'SP', 'Sistemas de Potencia', 4, 'anual', 'materia', NULL),
  (950561, 'ACE', 'Accionamiento y Controles Eléctricos', 4, 'anual', 'materia', NULL),
  (950595, 'OAE', 'Organización y Administración de las Empresas', 2, 'anual', 'materia', NULL),
  (950539, 'E2-EE', 'Electrónica II', 3, 'anual', 'materia', NULL)
AS new_subject
ON DUPLICATE KEY UPDATE
  code = new_subject.code,
  name = new_subject.name,
  week_hours = new_subject.week_hours,
  duration = new_subject.duration,
  kind = new_subject.kind;

-- Ubicación en la carrera. week_hours/duration/clock_hours: override por carrera
-- (NULL = lo del catálogo), se usa en las materias compartidas.
INSERT INTO career_subjects (career_id, module_id, subject_id, is_elective, only_for_intermediate,
  required_for_intermediate_title, display_order, week_hours, duration, clock_hours)
SELECT c.id, m.id, s.id, 0, 0, p.inter, p.ord, p.wh, p.dur, p.clock
FROM (
  SELECT 'Int1' AS code, 'g1' AS module, 1 AS ord, 0 AS inter, CAST(NULL AS UNSIGNED) AS wh, CAST(NULL AS CHAR(13)) AS dur, CAST(NULL AS UNSIGNED) AS clock
  UNION ALL SELECT 'AGA', 'g1', 2, 0, 5, 'anual', NULL
  UNION ALL SELECT 'AM1', 'g1', 3, 0, 5, 'anual', NULL
  UNION ALL SELECT 'F1', 'g1', 4, 0, 5, 'anual', NULL
  UNION ALL SELECT 'SSRR', 'g1', 5, 0, 3, 'anual', NULL
  UNION ALL SELECT 'QG', 'g1', 6, 0, 5, 'anual', NULL
  UNION ALL SELECT 'FI-EE', 'g1', 7, 0, NULL, NULL, NULL
  UNION ALL SELECT 'IyS', 'g1', 8, 0, 4, 'cuatrimestral', NULL
  UNION ALL SELECT 'Int2', 'g2', 1, 0, NULL, NULL, NULL
  UNION ALL SELECT 'AM2', 'g2', 2, 0, 5, 'anual', NULL
  UNION ALL SELECT 'PyE', 'g2', 3, 0, 3, 'anual', NULL
  UNION ALL SELECT 'Est-EE', 'g2', 4, 0, NULL, NULL, NULL
  UNION ALL SELECT 'MT', 'g2', 5, 0, NULL, NULL, NULL
  UNION ALL SELECT 'F2', 'g2', 6, 0, 5, 'anual', NULL
  UNION ALL SELECT 'Etecnia1', 'g2', 7, 0, NULL, NULL, NULL
  UNION ALL SELECT 'CN', 'g2', 8, 0, NULL, NULL, NULL
  UNION ALL SELECT 'InglesI', 'g2', 9, 0, 2, 'anual', NULL
  UNION ALL SELECT 'ME1-EE', 'g3', 1, 0, NULL, NULL, NULL
  UNION ALL SELECT 'F3', 'g3', 2, 0, NULL, NULL, NULL
  UNION ALL SELECT 'Termo-EE', 'g3', 3, 0, NULL, NULL, NULL
  UNION ALL SELECT 'TEME', 'g3', 4, 0, NULL, NULL, NULL
  UNION ALL SELECT 'Etecnia2', 'g3', 5, 0, NULL, NULL, NULL
  UNION ALL SELECT 'IME', 'g3', 6, 0, NULL, NULL, NULL
  UNION ALL SELECT 'FAS', 'g3', 7, 0, NULL, NULL, NULL
  UNION ALL SELECT 'TC-EE', 'g3', 8, 0, NULL, NULL, NULL
  UNION ALL SELECT 'TI', 'g3', 9, 0, NULL, NULL, NULL
  UNION ALL SELECT 'IEL', 'g4', 1, 0, NULL, NULL, NULL
  UNION ALL SELECT 'ME2-EE', 'g4', 2, 0, NULL, NULL, NULL
  UNION ALL SELECT 'InglesII', 'g4', 3, 0, 2, 'anual', NULL
  UNION ALL SELECT 'SREMA', 'g4', 4, 0, NULL, NULL, NULL
  UNION ALL SELECT 'E1-EE', 'g4', 5, 0, NULL, NULL, NULL
  UNION ALL SELECT 'ECO', 'g4', 6, 0, 6, 'cuatrimestral', NULL
  UNION ALL SELECT 'CA-EE', 'g4', 7, 0, NULL, NULL, NULL
  UNION ALL SELECT 'MTHF', 'g4', 8, 0, NULL, NULL, NULL
  UNION ALL SELECT 'Leg', 'g4', 9, 0, 4, 'cuatrimestral', NULL
  UNION ALL SELECT 'PF-EE', 'g5', 1, 0, NULL, NULL, NULL
  UNION ALL SELECT 'GTDEE', 'g5', 2, 0, NULL, NULL, NULL
  UNION ALL SELECT 'SP', 'g5', 3, 0, NULL, NULL, NULL
  UNION ALL SELECT 'ACE', 'g5', 4, 0, NULL, NULL, NULL
  UNION ALL SELECT 'OAE', 'g5', 5, 0, NULL, NULL, NULL
  UNION ALL SELECT 'E2-EE', 'g5', 6, 0, NULL, NULL, NULL
  UNION ALL SELECT 'PPS-SI', 'g5', 7, 0, NULL, NULL, 150
) p
JOIN careers c ON c.code = 'Q23'
JOIN career_modules m ON m.career_id = c.id AND m.code = p.module
JOIN subjects s ON s.code = p.code;

-- Correlativas para cursar.
INSERT INTO subject_requirements (career_subject_id, required_subject_id, requirement_kind, status_type)
SELECT cs.id, rs.id, 'cursar', r.status_type
FROM (
  SELECT 'Int2' AS code, 'AM1' AS required_code, 'regularizada' AS status_type
  UNION ALL SELECT 'Int2', 'F1', 'regularizada'
  UNION ALL SELECT 'Int2', 'Int1', 'regularizada'
  UNION ALL SELECT 'AM2', 'AM1', 'regularizada'
  UNION ALL SELECT 'AM2', 'AGA', 'regularizada'
  UNION ALL SELECT 'PyE', 'AM1', 'regularizada'
  UNION ALL SELECT 'PyE', 'AGA', 'regularizada'
  UNION ALL SELECT 'Est-EE', 'AM1', 'regularizada'
  UNION ALL SELECT 'Est-EE', 'AGA', 'regularizada'
  UNION ALL SELECT 'Est-EE', 'F1', 'regularizada'
  UNION ALL SELECT 'MT', 'AM1', 'regularizada'
  UNION ALL SELECT 'MT', 'F1', 'regularizada'
  UNION ALL SELECT 'F2', 'AM1', 'regularizada'
  UNION ALL SELECT 'F2', 'F1', 'regularizada'
  UNION ALL SELECT 'Etecnia1', 'AGA', 'regularizada'
  UNION ALL SELECT 'Etecnia1', 'F1', 'regularizada'
  UNION ALL SELECT 'Etecnia1', 'AM1', 'regularizada'
  UNION ALL SELECT 'CN', 'AM1', 'regularizada'
  UNION ALL SELECT 'CN', 'AGA', 'regularizada'
  UNION ALL SELECT 'CN', 'F1', 'regularizada'
  UNION ALL SELECT 'CN', 'FI-EE', 'regularizada'
  UNION ALL SELECT 'ME1-EE', 'F2', 'regularizada'
  UNION ALL SELECT 'ME1-EE', 'Etecnia1', 'regularizada'
  UNION ALL SELECT 'ME1-EE', 'AM2', 'regularizada'
  UNION ALL SELECT 'ME1-EE', 'CN', 'regularizada'
  UNION ALL SELECT 'ME1-EE', 'AM1', 'aprobada'
  UNION ALL SELECT 'ME1-EE', 'F1', 'aprobada'
  UNION ALL SELECT 'F3', 'F2', 'regularizada'
  UNION ALL SELECT 'F3', 'AM2', 'regularizada'
  UNION ALL SELECT 'F3', 'AGA', 'aprobada'
  UNION ALL SELECT 'F3', 'F1', 'aprobada'
  UNION ALL SELECT 'F3', 'AM1', 'aprobada'
  UNION ALL SELECT 'Termo-EE', 'AM2', 'regularizada'
  UNION ALL SELECT 'Termo-EE', 'F2', 'regularizada'
  UNION ALL SELECT 'Termo-EE', 'AM1', 'aprobada'
  UNION ALL SELECT 'Termo-EE', 'F1', 'aprobada'
  UNION ALL SELECT 'Termo-EE', 'AGA', 'aprobada'
  UNION ALL SELECT 'TEME', 'QG', 'regularizada'
  UNION ALL SELECT 'TEME', 'F2', 'regularizada'
  UNION ALL SELECT 'TEME', 'AM1', 'aprobada'
  UNION ALL SELECT 'TEME', 'F1', 'aprobada'
  UNION ALL SELECT 'Etecnia2', 'F2', 'regularizada'
  UNION ALL SELECT 'Etecnia2', 'Etecnia1', 'regularizada'
  UNION ALL SELECT 'Etecnia2', 'AM2', 'regularizada'
  UNION ALL SELECT 'Etecnia2', 'AM1', 'aprobada'
  UNION ALL SELECT 'Etecnia2', 'AGA', 'aprobada'
  UNION ALL SELECT 'Etecnia2', 'F1', 'aprobada'
  UNION ALL SELECT 'IME', 'PyE', 'regularizada'
  UNION ALL SELECT 'IME', 'Etecnia1', 'regularizada'
  UNION ALL SELECT 'IME', 'AM1', 'aprobada'
  UNION ALL SELECT 'IME', 'AGA', 'aprobada'
  UNION ALL SELECT 'IME', 'F1', 'aprobada'
  UNION ALL SELECT 'FAS', 'AM2', 'regularizada'
  UNION ALL SELECT 'FAS', 'CN', 'regularizada'
  UNION ALL SELECT 'FAS', 'AGA', 'aprobada'
  UNION ALL SELECT 'FAS', 'AM1', 'aprobada'
  UNION ALL SELECT 'TC-EE', 'F2', 'regularizada'
  UNION ALL SELECT 'TC-EE', 'AM2', 'regularizada'
  UNION ALL SELECT 'TC-EE', 'AM1', 'aprobada'
  UNION ALL SELECT 'TC-EE', 'AGA', 'aprobada'
  UNION ALL SELECT 'TC-EE', 'F1', 'aprobada'
  UNION ALL SELECT 'TI', 'F2', 'regularizada'
  UNION ALL SELECT 'TI', 'Etecnia1', 'regularizada'
  UNION ALL SELECT 'TI', 'AM2', 'regularizada'
  UNION ALL SELECT 'TI', 'CN', 'regularizada'
  UNION ALL SELECT 'TI', 'AM1', 'aprobada'
  UNION ALL SELECT 'TI', 'F1', 'aprobada'
  UNION ALL SELECT 'IEL', 'TEME', 'regularizada'
  UNION ALL SELECT 'IEL', 'ME1-EE', 'regularizada'
  UNION ALL SELECT 'IEL', 'Etecnia2', 'regularizada'
  UNION ALL SELECT 'IEL', 'QG', 'aprobada'
  UNION ALL SELECT 'IEL', 'F2', 'aprobada'
  UNION ALL SELECT 'IEL', 'Etecnia1', 'aprobada'
  UNION ALL SELECT 'IEL', 'Int2', 'aprobada'
  UNION ALL SELECT 'IEL', 'AM2', 'aprobada'
  UNION ALL SELECT 'IEL', 'InglesI', 'aprobada'
  UNION ALL SELECT 'ME2-EE', 'TEME', 'regularizada'
  UNION ALL SELECT 'ME2-EE', 'IME', 'regularizada'
  UNION ALL SELECT 'ME2-EE', 'TC-EE', 'regularizada'
  UNION ALL SELECT 'ME2-EE', 'ME1-EE', 'regularizada'
  UNION ALL SELECT 'ME2-EE', 'Etecnia2', 'regularizada'
  UNION ALL SELECT 'ME2-EE', 'QG', 'aprobada'
  UNION ALL SELECT 'ME2-EE', 'F2', 'aprobada'
  UNION ALL SELECT 'ME2-EE', 'PyE', 'aprobada'
  UNION ALL SELECT 'ME2-EE', 'Etecnia1', 'aprobada'
  UNION ALL SELECT 'ME2-EE', 'InglesII', 'aprobada'
  UNION ALL SELECT 'ME2-EE', 'AM2', 'aprobada'
  UNION ALL SELECT 'InglesII', 'InglesI', 'regularizada'
  UNION ALL SELECT 'SREMA', 'QG', 'regularizada'
  UNION ALL SELECT 'SREMA', 'Etecnia1', 'regularizada'
  UNION ALL SELECT 'SREMA', 'TEME', 'regularizada'
  UNION ALL SELECT 'SREMA', 'TC-EE', 'regularizada'
  UNION ALL SELECT 'SREMA', 'AM1', 'aprobada'
  UNION ALL SELECT 'SREMA', 'AGA', 'aprobada'
  UNION ALL SELECT 'SREMA', 'F1', 'aprobada'
  UNION ALL SELECT 'SREMA', 'F2', 'aprobada'
  UNION ALL SELECT 'SREMA', 'AM2', 'aprobada'
  UNION ALL SELECT 'E1-EE', 'Etecnia1', 'regularizada'
  UNION ALL SELECT 'E1-EE', 'AM1', 'aprobada'
  UNION ALL SELECT 'E1-EE', 'F1', 'aprobada'
  UNION ALL SELECT 'ECO', 'IyS', 'aprobada'
  UNION ALL SELECT 'CA-EE', 'Etecnia2', 'regularizada'
  UNION ALL SELECT 'CA-EE', 'FAS', 'regularizada'
  UNION ALL SELECT 'CA-EE', 'AM2', 'aprobada'
  UNION ALL SELECT 'CA-EE', 'Etecnia1', 'aprobada'
  UNION ALL SELECT 'MTHF', 'Est-EE', 'regularizada'
  UNION ALL SELECT 'MTHF', 'MT', 'regularizada'
  UNION ALL SELECT 'MTHF', 'Termo-EE', 'regularizada'
  UNION ALL SELECT 'MTHF', 'F2', 'aprobada'
  UNION ALL SELECT 'MTHF', 'AM2', 'aprobada'
  UNION ALL SELECT 'Leg', 'IyS', 'regularizada'
  UNION ALL SELECT 'PF-EE', 'ECO', 'regularizada'
  UNION ALL SELECT 'PF-EE', 'ME2-EE', 'regularizada'
  UNION ALL SELECT 'PF-EE', 'IEL', 'regularizada'
  UNION ALL SELECT 'PF-EE', 'CA-EE', 'regularizada'
  UNION ALL SELECT 'PF-EE', 'TEME', 'aprobada'
  UNION ALL SELECT 'PF-EE', 'IME', 'aprobada'
  UNION ALL SELECT 'PF-EE', 'ME1-EE', 'aprobada'
  UNION ALL SELECT 'PF-EE', 'Etecnia2', 'aprobada'
  UNION ALL SELECT 'PF-EE', 'FAS', 'aprobada'
  UNION ALL SELECT 'PF-EE', 'TI', 'aprobada'
  UNION ALL SELECT 'PF-EE', 'InglesII', 'aprobada'
  UNION ALL SELECT 'GTDEE', 'F3', 'regularizada'
  UNION ALL SELECT 'GTDEE', 'ME2-EE', 'regularizada'
  UNION ALL SELECT 'GTDEE', 'MTHF', 'regularizada'
  UNION ALL SELECT 'GTDEE', 'Est-EE', 'aprobada'
  UNION ALL SELECT 'GTDEE', 'MT', 'aprobada'
  UNION ALL SELECT 'GTDEE', 'ME1-EE', 'aprobada'
  UNION ALL SELECT 'GTDEE', 'TEME', 'aprobada'
  UNION ALL SELECT 'GTDEE', 'Etecnia2', 'aprobada'
  UNION ALL SELECT 'GTDEE', 'Termo-EE', 'aprobada'
  UNION ALL SELECT 'SP', 'ME2-EE', 'regularizada'
  UNION ALL SELECT 'SP', 'CA-EE', 'regularizada'
  UNION ALL SELECT 'SP', 'TEME', 'aprobada'
  UNION ALL SELECT 'SP', 'ME1-EE', 'aprobada'
  UNION ALL SELECT 'SP', 'Etecnia2', 'aprobada'
  UNION ALL SELECT 'SP', 'TI', 'aprobada'
  UNION ALL SELECT 'ACE', 'E1-EE', 'regularizada'
  UNION ALL SELECT 'ACE', 'CA-EE', 'regularizada'
  UNION ALL SELECT 'ACE', 'ME2-EE', 'regularizada'
  UNION ALL SELECT 'ACE', 'Etecnia1', 'aprobada'
  UNION ALL SELECT 'ACE', 'TEME', 'aprobada'
  UNION ALL SELECT 'ACE', 'ME1-EE', 'aprobada'
  UNION ALL SELECT 'ACE', 'Etecnia2', 'aprobada'
  UNION ALL SELECT 'ACE', 'FAS', 'aprobada'
  UNION ALL SELECT 'ACE', 'TI', 'aprobada'
  UNION ALL SELECT 'OAE', 'Leg', 'regularizada'
  UNION ALL SELECT 'OAE', 'ECO', 'regularizada'
  UNION ALL SELECT 'OAE', 'TI', 'aprobada'
  UNION ALL SELECT 'E2-EE', 'Etecnia2', 'regularizada'
  UNION ALL SELECT 'E2-EE', 'E1-EE', 'regularizada'
  UNION ALL SELECT 'E2-EE', 'Etecnia1', 'aprobada'
  UNION ALL SELECT 'E2-EE', 'TI', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'ECO', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'ME2-EE', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'IEL', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'CA-EE', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'TEME', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'IME', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'ME1-EE', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'Etecnia2', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'FAS', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'TI', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'InglesII', 'aprobada'
) r
JOIN careers c ON c.code = 'Q23'
JOIN subjects s ON s.code = r.code
JOIN career_subjects cs ON cs.career_id = c.id AND cs.subject_id = s.id
JOIN subjects rs ON rs.code = r.required_code;
