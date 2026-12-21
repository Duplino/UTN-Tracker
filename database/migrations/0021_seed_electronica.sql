-- UTN-Tracker: seed de Ingeniería Electrónica - 2023, generado a partir del plan de estudios
-- 2023 de Franja Morada (ELECTRONICA.pdf). Mismo esquema que 0006_seed_mecanica.sql:
-- re-ejecutable, borra y vuelve a cargar el curriculum de esta carrera; las materias
-- nuevas se upsertean en el catálogo global con su código del SIU como id.
--
-- Materias compartidas con otras carreras (mismo código SIU = misma materia global,
-- se reusan por code): AGA, AM1, AM2, ECO, F1, F2, InglesI, InglesII, IyS, Leg, PPS-SI, PyE, QG.
-- Su carga horaria en esta carrera va como override en career_subjects.
-- Códigos con sufijo -ELN: la abreviatura del plan ya la usa otra materia del catálogo.
-- Solo hay correlativas para cursar (lo que trae el plan); el final del Proyecto Final
-- ("todas las materias") lo resuelve el frontend por kind.

SET NAMES utf8mb4;

DELETE sr FROM subject_requirements sr
  JOIN career_subjects cs ON cs.id = sr.career_subject_id
  JOIN careers c ON c.id = cs.career_id WHERE c.code = 'electronica';
DELETE cs FROM career_subjects cs JOIN careers c ON c.id = cs.career_id WHERE c.code = 'electronica';
DELETE cm FROM career_modules cm JOIN careers c ON c.id = cm.career_id WHERE c.code = 'electronica';

INSERT INTO careers (code, name, has_intermediate_title, intermediate_title_name, base_layout_name)
VALUES ('electronica', 'Ingeniería Electrónica - 2023', 1, 'Técnico Universitario en Electrónica', 'Franja Morada')
AS new_career
ON DUPLICATE KEY UPDATE
  name = new_career.name,
  has_intermediate_title = new_career.has_intermediate_title,
  intermediate_title_name = new_career.intermediate_title_name,
  base_layout_name = new_career.base_layout_name;

-- Electivas: el plan no trae la oferta ("según electiva"), así que por ahora sin cupos.
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g1', 'Primer Nivel', 1, 0 FROM careers WHERE code = 'electronica';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g2', 'Segundo Nivel', 2, 0 FROM careers WHERE code = 'electronica';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g3', 'Tercer Nivel', 3, 0 FROM careers WHERE code = 'electronica';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g4', 'Cuarto Nivel', 4, 0 FROM careers WHERE code = 'electronica';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g5', 'Quinto Nivel', 5, 0 FROM careers WHERE code = 'electronica';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g6', 'Sexto Nivel', 6, 0 FROM careers WHERE code = 'electronica';

INSERT INTO subjects (id, code, name, week_hours, duration, kind, clock_hours) VALUES
  (950452, 'Info1', 'Informática I', 5, 'anual', 'materia', NULL),
  (230410, 'DAC', 'Diseño Asistido por Computadora', 3, 'anual', 'materia', NULL),
  (950453, 'Info2', 'Informática II', 5, 'anual', 'materia', NULL),
  (950447, 'FE', 'Física Electrónica', 10, 'cuatrimestral', 'materia', NULL),
  (950454, 'ASyS', 'Análisis de Señales y Sistemas', 6, 'anual', 'materia', NULL),
  (950424, 'TdC1', 'Teoría de los Circuitos I', 6, 'anual', 'materia', NULL),
  (950455, 'TD1', 'Técnicas Digitales I', 4, 'anual', 'materia', NULL),
  (950456, 'MdE', 'Medios de Enlace', 4, 'anual', 'materia', NULL),
  (950426, 'DE', 'Dispositivos Electrónicos', 10, 'cuatrimestral', 'materia', NULL),
  (950427, 'EA1', 'Electrónica Aplicada I', 10, 'cuatrimestral', 'materia', NULL),
  (940434, 'EA2', 'Electrónica Aplicada II', 5, 'anual', 'materia', NULL),
  (950431, 'TdC2', 'Teoría de los Circuitos II', 5, 'anual', 'materia', NULL),
  (950432, 'MIE', 'Máquinas e Instalaciones Eléctricas', 4, 'anual', 'materia', NULL),
  (950429, 'TD2', 'Técnicas Digitales II', 5, 'anual', 'materia', NULL),
  (950457, 'ME1-ELN', 'Medidas Electrónicas I', 5, 'anual', 'materia', NULL),
  (950433, 'SdC', 'Sistemas de Comunicaciones', 4, 'anual', 'materia', NULL),
  (950448, 'SHMA', 'Seguridad, Higiene y Medio Ambiente', 2, 'anual', 'materia', NULL),
  (950458, 'ME2-ELN', 'Medidas Electrónicas II', 5, 'anual', 'materia', NULL),
  (950438, 'EA3', 'Electrónica Aplicada III', 5, 'anual', 'materia', NULL),
  (950435, 'TD3', 'Técnicas Digitales III', 5, 'anual', 'materia', NULL),
  (950496, 'SC', 'Sistemas de Control', 4, 'anual', 'materia', NULL),
  (950440, 'EdP', 'Electrónica de Potencia', 4, 'anual', 'materia', NULL),
  (950439, 'TE', 'Tecnología Electrónica', 5, 'anual', 'materia', NULL),
  (950459, 'PF-ELN', 'Proyecto Final', 4, 'cuatrimestral', 'proyecto_final', NULL),
  (950449, 'OI-ELN', 'Organización Industrial', 4, 'cuatrimestral', 'materia', NULL)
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
  SELECT 'Info1' AS code, 'g1' AS module, 1 AS ord, 1 AS inter, CAST(NULL AS UNSIGNED) AS wh, CAST(NULL AS CHAR(13)) AS dur, CAST(NULL AS UNSIGNED) AS clock
  UNION ALL SELECT 'AGA', 'g1', 2, 1, 5, 'anual', NULL
  UNION ALL SELECT 'AM1', 'g1', 3, 1, 5, 'anual', NULL
  UNION ALL SELECT 'IyS', 'g1', 4, 1, 8, 'cuatrimestral', NULL
  UNION ALL SELECT 'F1', 'g1', 5, 1, 5, 'anual', NULL
  UNION ALL SELECT 'QG', 'g1', 6, 1, 5, 'anual', NULL
  UNION ALL SELECT 'DAC', 'g1', 7, 1, NULL, NULL, NULL
  UNION ALL SELECT 'Info2', 'g2', 1, 1, NULL, NULL, NULL
  UNION ALL SELECT 'F2', 'g2', 2, 1, 10, 'cuatrimestral', NULL
  UNION ALL SELECT 'AM2', 'g2', 3, 1, 10, 'cuatrimestral', NULL
  UNION ALL SELECT 'InglesI', 'g2', 4, 1, 4, 'cuatrimestral', NULL
  UNION ALL SELECT 'PyE', 'g2', 5, 1, 6, 'cuatrimestral', NULL
  UNION ALL SELECT 'FE', 'g2', 6, 1, NULL, NULL, NULL
  UNION ALL SELECT 'ASyS', 'g2', 7, 1, NULL, NULL, NULL
  UNION ALL SELECT 'TdC1', 'g3', 1, 1, NULL, NULL, NULL
  UNION ALL SELECT 'TD1', 'g3', 2, 1, NULL, NULL, NULL
  UNION ALL SELECT 'MdE', 'g3', 3, 1, NULL, NULL, NULL
  UNION ALL SELECT 'DE', 'g3', 4, 1, NULL, NULL, NULL
  UNION ALL SELECT 'EA1', 'g3', 5, 1, NULL, NULL, NULL
  UNION ALL SELECT 'InglesII', 'g3', 6, 1, 4, 'cuatrimestral', NULL
  UNION ALL SELECT 'Leg', 'g3', 7, 1, 4, 'cuatrimestral', NULL
  UNION ALL SELECT 'EA2', 'g4', 1, 0, NULL, NULL, NULL
  UNION ALL SELECT 'TdC2', 'g4', 2, 0, NULL, NULL, NULL
  UNION ALL SELECT 'MIE', 'g4', 3, 0, NULL, NULL, NULL
  UNION ALL SELECT 'TD2', 'g4', 4, 0, NULL, NULL, NULL
  UNION ALL SELECT 'ME1-ELN', 'g4', 5, 0, NULL, NULL, NULL
  UNION ALL SELECT 'SdC', 'g4', 6, 0, NULL, NULL, NULL
  UNION ALL SELECT 'SHMA', 'g4', 7, 0, NULL, NULL, NULL
  UNION ALL SELECT 'ME2-ELN', 'g5', 1, 0, NULL, NULL, NULL
  UNION ALL SELECT 'EA3', 'g5', 2, 0, NULL, NULL, NULL
  UNION ALL SELECT 'TD3', 'g5', 3, 0, NULL, NULL, NULL
  UNION ALL SELECT 'SC', 'g5', 4, 0, NULL, NULL, NULL
  UNION ALL SELECT 'EdP', 'g5', 5, 0, NULL, NULL, NULL
  UNION ALL SELECT 'TE', 'g5', 6, 0, NULL, NULL, NULL
  UNION ALL SELECT 'PPS-SI', 'g5', 7, 0, NULL, NULL, 200
  UNION ALL SELECT 'PF-ELN', 'g6', 1, 0, NULL, NULL, NULL
  UNION ALL SELECT 'OI-ELN', 'g6', 2, 0, NULL, NULL, NULL
  UNION ALL SELECT 'ECO', 'g6', 3, 0, 6, 'cuatrimestral', NULL
) p
JOIN careers c ON c.code = 'electronica'
JOIN career_modules m ON m.career_id = c.id AND m.code = p.module
JOIN subjects s ON s.code = p.code;

-- Correlativas para cursar.
INSERT INTO subject_requirements (career_subject_id, required_subject_id, requirement_kind, status_type)
SELECT cs.id, rs.id, 'cursar', r.status_type
FROM (
  SELECT 'Info2' AS code, 'Info1' AS required_code, 'regularizada' AS status_type
  UNION ALL SELECT 'Info2', 'AGA', 'regularizada'
  UNION ALL SELECT 'Info2', 'AM1', 'regularizada'
  UNION ALL SELECT 'F2', 'AM1', 'regularizada'
  UNION ALL SELECT 'F2', 'F1', 'regularizada'
  UNION ALL SELECT 'AM2', 'AM1', 'regularizada'
  UNION ALL SELECT 'AM2', 'AGA', 'regularizada'
  UNION ALL SELECT 'PyE', 'AM1', 'regularizada'
  UNION ALL SELECT 'PyE', 'AGA', 'regularizada'
  UNION ALL SELECT 'FE', 'F2', 'regularizada'
  UNION ALL SELECT 'FE', 'AGA', 'aprobada'
  UNION ALL SELECT 'FE', 'AM1', 'aprobada'
  UNION ALL SELECT 'FE', 'F1', 'aprobada'
  UNION ALL SELECT 'ASyS', 'AM2', 'regularizada'
  UNION ALL SELECT 'ASyS', 'AGA', 'aprobada'
  UNION ALL SELECT 'ASyS', 'AM1', 'aprobada'
  UNION ALL SELECT 'TdC1', 'AM2', 'regularizada'
  UNION ALL SELECT 'TdC1', 'F2', 'regularizada'
  UNION ALL SELECT 'TdC1', 'AM1', 'aprobada'
  UNION ALL SELECT 'TdC1', 'F1', 'aprobada'
  UNION ALL SELECT 'TD1', 'Info1', 'regularizada'
  UNION ALL SELECT 'TD1', 'AGA', 'aprobada'
  UNION ALL SELECT 'MdE', 'AM2', 'regularizada'
  UNION ALL SELECT 'MdE', 'F2', 'regularizada'
  UNION ALL SELECT 'MdE', 'AM1', 'aprobada'
  UNION ALL SELECT 'MdE', 'F1', 'aprobada'
  UNION ALL SELECT 'MdE', 'AGA', 'aprobada'
  UNION ALL SELECT 'DE', 'Info1', 'regularizada'
  UNION ALL SELECT 'DE', 'AM1', 'regularizada'
  UNION ALL SELECT 'DE', 'QG', 'regularizada'
  UNION ALL SELECT 'EA1', 'QG', 'regularizada'
  UNION ALL SELECT 'EA1', 'F2', 'regularizada'
  UNION ALL SELECT 'EA1', 'Info1', 'aprobada'
  UNION ALL SELECT 'EA1', 'AM1', 'aprobada'
  UNION ALL SELECT 'EA1', 'F1', 'aprobada'
  UNION ALL SELECT 'InglesII', 'InglesI', 'regularizada'
  UNION ALL SELECT 'Leg', 'Info2', 'regularizada'
  UNION ALL SELECT 'Leg', 'IyS', 'aprobada'
  UNION ALL SELECT 'EA2', 'ASyS', 'regularizada'
  UNION ALL SELECT 'EA2', 'FE', 'regularizada'
  UNION ALL SELECT 'EA2', 'TdC1', 'regularizada'
  UNION ALL SELECT 'EA2', 'DE', 'regularizada'
  UNION ALL SELECT 'EA2', 'EA1', 'regularizada'
  UNION ALL SELECT 'EA2', 'AM2', 'aprobada'
  UNION ALL SELECT 'EA2', 'F2', 'aprobada'
  UNION ALL SELECT 'EA2', 'InglesI', 'aprobada'
  UNION ALL SELECT 'TdC2', 'ASyS', 'regularizada'
  UNION ALL SELECT 'TdC2', 'TdC1', 'regularizada'
  UNION ALL SELECT 'TdC2', 'AM2', 'aprobada'
  UNION ALL SELECT 'TdC2', 'F2', 'aprobada'
  UNION ALL SELECT 'MIE', 'ASyS', 'regularizada'
  UNION ALL SELECT 'MIE', 'TdC1', 'regularizada'
  UNION ALL SELECT 'MIE', 'AM2', 'aprobada'
  UNION ALL SELECT 'MIE', 'F2', 'aprobada'
  UNION ALL SELECT 'TD2', 'Info2', 'regularizada'
  UNION ALL SELECT 'TD2', 'TD1', 'regularizada'
  UNION ALL SELECT 'TD2', 'EA1', 'regularizada'
  UNION ALL SELECT 'TD2', 'QG', 'aprobada'
  UNION ALL SELECT 'TD2', 'F2', 'aprobada'
  UNION ALL SELECT 'ME1-ELN', 'ASyS', 'regularizada'
  UNION ALL SELECT 'ME1-ELN', 'TdC1', 'regularizada'
  UNION ALL SELECT 'ME1-ELN', 'TD1', 'regularizada'
  UNION ALL SELECT 'ME1-ELN', 'EA1', 'regularizada'
  UNION ALL SELECT 'ME1-ELN', 'QG', 'aprobada'
  UNION ALL SELECT 'ME1-ELN', 'AM2', 'aprobada'
  UNION ALL SELECT 'ME1-ELN', 'F2', 'aprobada'
  UNION ALL SELECT 'SdC', 'ASyS', 'regularizada'
  UNION ALL SELECT 'SdC', 'PyE', 'regularizada'
  UNION ALL SELECT 'SdC', 'EA1', 'regularizada'
  UNION ALL SELECT 'SdC', 'MdE', 'regularizada'
  UNION ALL SELECT 'SdC', 'AM2', 'aprobada'
  UNION ALL SELECT 'SdC', 'F2', 'aprobada'
  UNION ALL SELECT 'SHMA', 'IyS', 'aprobada'
  UNION ALL SELECT 'SHMA', 'QG', 'aprobada'
  UNION ALL SELECT 'ME2-ELN', 'TD2', 'regularizada'
  UNION ALL SELECT 'ME2-ELN', 'ME1-ELN', 'regularizada'
  UNION ALL SELECT 'ME2-ELN', 'SdC', 'regularizada'
  UNION ALL SELECT 'ME2-ELN', 'EA2', 'regularizada'
  UNION ALL SELECT 'ME2-ELN', 'DAC', 'aprobada'
  UNION ALL SELECT 'ME2-ELN', 'FE', 'aprobada'
  UNION ALL SELECT 'ME2-ELN', 'TdC1', 'aprobada'
  UNION ALL SELECT 'ME2-ELN', 'TD1', 'aprobada'
  UNION ALL SELECT 'ME2-ELN', 'EA1', 'aprobada'
  UNION ALL SELECT 'ME2-ELN', 'InglesII', 'aprobada'
  UNION ALL SELECT 'EA3', 'TdC2', 'regularizada'
  UNION ALL SELECT 'EA3', 'SdC', 'regularizada'
  UNION ALL SELECT 'EA3', 'EA2', 'regularizada'
  UNION ALL SELECT 'EA3', 'FE', 'aprobada'
  UNION ALL SELECT 'EA3', 'TdC1', 'aprobada'
  UNION ALL SELECT 'EA3', 'EA1', 'aprobada'
  UNION ALL SELECT 'TD3', 'TD2', 'regularizada'
  UNION ALL SELECT 'TD3', 'Info2', 'aprobada'
  UNION ALL SELECT 'TD3', 'TD1', 'aprobada'
  UNION ALL SELECT 'TD3', 'EA1', 'aprobada'
  UNION ALL SELECT 'SC', 'MIE', 'regularizada'
  UNION ALL SELECT 'SC', 'TdC2', 'regularizada'
  UNION ALL SELECT 'SC', 'TdC1', 'aprobada'
  UNION ALL SELECT 'SC', 'FE', 'aprobada'
  UNION ALL SELECT 'EdP', 'MIE', 'regularizada'
  UNION ALL SELECT 'EdP', 'ME1-ELN', 'regularizada'
  UNION ALL SELECT 'EdP', 'EA2', 'regularizada'
  UNION ALL SELECT 'EdP', 'FE', 'aprobada'
  UNION ALL SELECT 'EdP', 'TD1', 'aprobada'
  UNION ALL SELECT 'EdP', 'EA1', 'aprobada'
  UNION ALL SELECT 'TE', 'ME1-ELN', 'regularizada'
  UNION ALL SELECT 'TE', 'FE', 'aprobada'
  UNION ALL SELECT 'TE', 'TD1', 'aprobada'
  UNION ALL SELECT 'TE', 'EA1', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'TD2', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'ME2-ELN', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'SdC', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'EA2', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'DAC', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'FE', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'TdC1', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'TD1', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'EA1', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'InglesII', 'aprobada'
  UNION ALL SELECT 'PF-ELN', 'TD3', 'regularizada'
  UNION ALL SELECT 'PF-ELN', 'EA3', 'regularizada'
  UNION ALL SELECT 'PF-ELN', 'ME2-ELN', 'regularizada'
  UNION ALL SELECT 'PF-ELN', 'TD2', 'aprobada'
  UNION ALL SELECT 'PF-ELN', 'ME1-ELN', 'aprobada'
  UNION ALL SELECT 'PF-ELN', 'MIE', 'aprobada'
  UNION ALL SELECT 'PF-ELN', 'EA2', 'aprobada'
  UNION ALL SELECT 'OI-ELN', 'Leg', 'regularizada'
  UNION ALL SELECT 'ECO', 'Info2', 'regularizada'
  UNION ALL SELECT 'ECO', 'IyS', 'aprobada'
) r
JOIN careers c ON c.code = 'electronica'
JOIN subjects s ON s.code = r.code
JOIN career_subjects cs ON cs.career_id = c.id AND cs.subject_id = s.id
JOIN subjects rs ON rs.code = r.required_code;
