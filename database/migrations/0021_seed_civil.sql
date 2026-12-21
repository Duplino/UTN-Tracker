-- UTN-Tracker: seed de Ingeniería Civil - O23, generado a partir del plan de estudios
-- 2023 de Franja Morada (CIVIL.pdf). Mismo esquema que 0006_seed_mecanica.sql:
-- re-ejecutable, borra y vuelve a cargar el curriculum de esta carrera; las materias
-- nuevas se upsertean en el catálogo global con su código del SIU como id.
-- Los códigos se cotejaron con las mesas de examen del plan en Guaraní (FRBA).
--
-- Materias compartidas con otras carreras (mismo código SIU = misma materia global,
-- se reusan por code): AGA, AM1, AM2, ECO, F1, F2, InglesI, InglesII, IyS, PPS-SI, PyE, QG, SSRR.
-- Su carga horaria en esta carrera va como override en career_subjects.
-- Códigos con sufijo -CIV: la abreviatura del plan ya la usa otra materia del catálogo.
-- Solo hay correlativas para cursar (lo que trae el plan); el final del Proyecto Final
-- ("todas las materias") lo resuelve el frontend por kind.

SET NAMES utf8mb4;

DELETE sr FROM subject_requirements sr
  JOIN career_subjects cs ON cs.id = sr.career_subject_id
  JOIN careers c ON c.id = cs.career_id WHERE c.code = 'O23';
DELETE cs FROM career_subjects cs JOIN careers c ON c.id = cs.career_id WHERE c.code = 'O23';
DELETE cm FROM career_modules cm JOIN careers c ON c.id = cm.career_id WHERE c.code = 'O23';

INSERT INTO careers (code, name, has_intermediate_title, intermediate_title_name, base_layout_name)
VALUES ('O23', 'Ingeniería Civil - O23', 0, NULL, 'Franja Morada')
AS new_career
ON DUPLICATE KEY UPDATE
  name = new_career.name,
  has_intermediate_title = new_career.has_intermediate_title,
  intermediate_title_name = new_career.intermediate_title_name,
  base_layout_name = new_career.base_layout_name;

-- Electivas: el plan no trae la oferta ("según electiva"), así que por ahora sin cupos.
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g1', 'Primer Nivel', 1, 0 FROM careers WHERE code = 'O23';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g2', 'Segundo Nivel', 2, 0 FROM careers WHERE code = 'O23';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g3', 'Tercer Nivel', 3, 0 FROM careers WHERE code = 'O23';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g4', 'Cuarto Nivel', 4, 0 FROM careers WHERE code = 'O23';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g5', 'Quinto Nivel', 5, 0 FROM careers WHERE code = 'O23';
INSERT INTO career_modules (career_id, code, name, display_order, electives_slots)
SELECT id, 'g6', 'Sexto Nivel', 6, 0 FROM careers WHERE code = 'O23';

INSERT INTO subjects (id, code, name, week_hours, duration, kind, clock_hours) VALUES
  (950220, 'IC1', 'Ingeniería Civil I', 3, 'anual', 'materia', NULL),
  (950299, 'FI-CIV', 'Fundamentos de Informática', 2, 'anual', 'materia', NULL),
  (950222, 'IC2', 'Ingeniería Civil II', 3, 'anual', 'materia', NULL),
  (950221, 'Est-CIV', 'Estabilidad', 5, 'anual', 'materia', NULL),
  (950297, 'TM', 'Tecnología de los Materiales', 4, 'anual', 'materia', NULL),
  (950227, 'TC-CIV', 'Tecnología de la Construcción', 6, 'anual', 'materia', NULL),
  (950224, 'RM', 'Resistencia de Materiales', 4, 'anual', 'materia', NULL),
  (950244, 'TH', 'Tecnología del Hormigón', 2, 'anual', 'materia', NULL),
  (950228, 'Ggrafia', 'Geotopografía', 4, 'anual', 'materia', NULL),
  (950225, 'HGA', 'Hidráulica General y Aplicada', 5, 'anual', 'materia', NULL),
  (950294, 'ITme', 'Instalaciones Termomecánicas', 2, 'anual', 'materia', NULL),
  (950296, 'IEA', 'Instalaciones Eléctricas y Acústicas', 2, 'anual', 'materia', NULL),
  (950298, 'IL', 'Ingeniería Legal', 3, 'anual', 'materia', NULL),
  (950293, 'DAPU', 'Diseño Arquitectónico, Planeamiento y Urbanismo', 5, 'anual', 'materia', NULL),
  (950295, 'CA-CIV', 'Cálculo Avanzado', 2, 'anual', 'materia', NULL),
  (950230, 'Gtecnia', 'Geotecnia', 5, 'anual', 'materia', NULL),
  (950247, 'ISG', 'Instalaciones Sanitarias y de Gas', 3, 'anual', 'materia', NULL),
  (950226, 'AE1', 'Análisis Estructural I', 5, 'anual', 'materia', NULL),
  (950229, 'EH', 'Estructuras de Hormigón', 5, 'anual', 'materia', NULL),
  (950287, 'HOH', 'Hidrología y Obras Hidráulicas', 4, 'anual', 'materia', NULL),
  (950290, 'VC1', 'Vías de Comunicación I', 4, 'anual', 'materia', NULL),
  (950234, 'OCO', 'Organización y Conducción de Obras', 5, 'anual', 'materia', NULL),
  (950235, 'CMM', 'Construcciones Metálicas y de Madera', 4, 'anual', 'materia', NULL),
  (950292, 'Cim', 'Cimentaciones', 3, 'anual', 'materia', NULL),
  (950291, 'IS', 'Ingeniería Sanitaria', 3, 'anual', 'materia', NULL),
  (950231, 'AE2', 'Análisis Estructural II', 5, 'anual', 'materia', NULL),
  (950288, 'VC2', 'Vías de Comunicación II', 4, 'anual', 'materia', NULL),
  (230250, 'GADS', 'Gestión Ambiental y Desarrollo Sustentable', 3, 'anual', 'materia', NULL),
  (950289, 'PF-CIV', 'Proyecto Final', 2, 'anual', 'proyecto_final', NULL)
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
  SELECT 'IC1' AS code, 'g1' AS module, 1 AS ord, 0 AS inter, CAST(NULL AS UNSIGNED) AS wh, CAST(NULL AS CHAR(13)) AS dur, CAST(NULL AS UNSIGNED) AS clock
  UNION ALL SELECT 'AGA', 'g1', 2, 0, 5, 'anual', NULL
  UNION ALL SELECT 'AM1', 'g1', 3, 0, 5, 'anual', NULL
  UNION ALL SELECT 'IyS', 'g1', 4, 0, 2, 'anual', NULL
  UNION ALL SELECT 'F1', 'g1', 5, 0, 5, 'anual', NULL
  UNION ALL SELECT 'SSRR', 'g1', 6, 0, 3, 'anual', NULL
  UNION ALL SELECT 'QG', 'g1', 7, 0, 5, 'anual', NULL
  UNION ALL SELECT 'FI-CIV', 'g1', 8, 0, NULL, NULL, NULL
  UNION ALL SELECT 'IC2', 'g2', 1, 0, NULL, NULL, NULL
  UNION ALL SELECT 'AM2', 'g2', 2, 0, 5, 'anual', NULL
  UNION ALL SELECT 'Est-CIV', 'g2', 3, 0, NULL, NULL, NULL
  UNION ALL SELECT 'TM', 'g2', 4, 0, NULL, NULL, NULL
  UNION ALL SELECT 'F2', 'g2', 5, 0, 5, 'anual', NULL
  UNION ALL SELECT 'PyE', 'g2', 6, 0, 3, 'anual', NULL
  UNION ALL SELECT 'InglesI', 'g2', 7, 0, 4, 'cuatrimestral', NULL
  UNION ALL SELECT 'InglesII', 'g2', 8, 0, 4, 'cuatrimestral', NULL
  UNION ALL SELECT 'TC-CIV', 'g3', 1, 0, NULL, NULL, NULL
  UNION ALL SELECT 'RM', 'g3', 2, 0, NULL, NULL, NULL
  UNION ALL SELECT 'TH', 'g3', 3, 0, NULL, NULL, NULL
  UNION ALL SELECT 'Ggrafia', 'g3', 4, 0, NULL, NULL, NULL
  UNION ALL SELECT 'HGA', 'g3', 5, 0, NULL, NULL, NULL
  UNION ALL SELECT 'ITme', 'g3', 6, 0, NULL, NULL, NULL
  UNION ALL SELECT 'IEA', 'g3', 7, 0, NULL, NULL, NULL
  UNION ALL SELECT 'IL', 'g3', 8, 0, NULL, NULL, NULL
  UNION ALL SELECT 'ECO', 'g3', 9, 0, 3, 'anual', NULL
  UNION ALL SELECT 'DAPU', 'g4', 1, 0, NULL, NULL, NULL
  UNION ALL SELECT 'CA-CIV', 'g4', 2, 0, NULL, NULL, NULL
  UNION ALL SELECT 'Gtecnia', 'g4', 3, 0, NULL, NULL, NULL
  UNION ALL SELECT 'ISG', 'g4', 4, 0, NULL, NULL, NULL
  UNION ALL SELECT 'AE1', 'g4', 5, 0, NULL, NULL, NULL
  UNION ALL SELECT 'EH', 'g4', 6, 0, NULL, NULL, NULL
  UNION ALL SELECT 'HOH', 'g4', 7, 0, NULL, NULL, NULL
  UNION ALL SELECT 'VC1', 'g4', 8, 0, NULL, NULL, NULL
  UNION ALL SELECT 'OCO', 'g5', 1, 0, NULL, NULL, NULL
  UNION ALL SELECT 'CMM', 'g5', 2, 0, NULL, NULL, NULL
  UNION ALL SELECT 'Cim', 'g5', 3, 0, NULL, NULL, NULL
  UNION ALL SELECT 'IS', 'g5', 4, 0, NULL, NULL, NULL
  UNION ALL SELECT 'AE2', 'g5', 5, 0, NULL, NULL, NULL
  UNION ALL SELECT 'VC2', 'g5', 6, 0, NULL, NULL, NULL
  UNION ALL SELECT 'GADS', 'g5', 7, 0, NULL, NULL, NULL
  UNION ALL SELECT 'PF-CIV', 'g5', 8, 0, NULL, NULL, NULL
  UNION ALL SELECT 'PPS-SI', 'g6', 1, 0, NULL, NULL, 150
) p
JOIN careers c ON c.code = 'O23'
JOIN career_modules m ON m.career_id = c.id AND m.code = p.module
JOIN subjects s ON s.code = p.code;

-- Correlativas para cursar.
INSERT INTO subject_requirements (career_subject_id, required_subject_id, requirement_kind, status_type)
SELECT cs.id, rs.id, 'cursar', r.status_type
FROM (
  SELECT 'IC2' AS code, 'IyS' AS required_code, 'regularizada' AS status_type
  UNION ALL SELECT 'IC2', 'IC1', 'regularizada'
  UNION ALL SELECT 'IC2', 'SSRR', 'regularizada'
  UNION ALL SELECT 'IC2', 'FI-CIV', 'regularizada'
  UNION ALL SELECT 'AM2', 'AM1', 'regularizada'
  UNION ALL SELECT 'AM2', 'AGA', 'regularizada'
  UNION ALL SELECT 'Est-CIV', 'AGA', 'regularizada'
  UNION ALL SELECT 'Est-CIV', 'SSRR', 'regularizada'
  UNION ALL SELECT 'Est-CIV', 'FI-CIV', 'regularizada'
  UNION ALL SELECT 'Est-CIV', 'F1', 'regularizada'
  UNION ALL SELECT 'Est-CIV', 'AM1', 'regularizada'
  UNION ALL SELECT 'TM', 'SSRR', 'regularizada'
  UNION ALL SELECT 'TM', 'QG', 'regularizada'
  UNION ALL SELECT 'TM', 'F1', 'regularizada'
  UNION ALL SELECT 'TM', 'AM1', 'regularizada'
  UNION ALL SELECT 'F2', 'AM1', 'regularizada'
  UNION ALL SELECT 'F2', 'F1', 'regularizada'
  UNION ALL SELECT 'PyE', 'AM1', 'regularizada'
  UNION ALL SELECT 'PyE', 'AGA', 'regularizada'
  UNION ALL SELECT 'InglesI', 'IyS', 'regularizada'
  UNION ALL SELECT 'InglesII', 'InglesI', 'regularizada'
  UNION ALL SELECT 'InglesII', 'IyS', 'aprobada'
  UNION ALL SELECT 'InglesII', 'IC1', 'aprobada'
  UNION ALL SELECT 'TC-CIV', 'Est-CIV', 'regularizada'
  UNION ALL SELECT 'TC-CIV', 'IC2', 'regularizada'
  UNION ALL SELECT 'TC-CIV', 'TM', 'regularizada'
  UNION ALL SELECT 'TC-CIV', 'InglesI', 'regularizada'
  UNION ALL SELECT 'TC-CIV', 'IC1', 'aprobada'
  UNION ALL SELECT 'TC-CIV', 'SSRR', 'aprobada'
  UNION ALL SELECT 'TC-CIV', 'AM1', 'aprobada'
  UNION ALL SELECT 'TC-CIV', 'AGA', 'aprobada'
  UNION ALL SELECT 'TC-CIV', 'F1', 'aprobada'
  UNION ALL SELECT 'TC-CIV', 'QG', 'aprobada'
  UNION ALL SELECT 'TC-CIV', 'FI-CIV', 'aprobada'
  UNION ALL SELECT 'RM', 'Est-CIV', 'regularizada'
  UNION ALL SELECT 'RM', 'AM1', 'aprobada'
  UNION ALL SELECT 'RM', 'AGA', 'aprobada'
  UNION ALL SELECT 'RM', 'F1', 'aprobada'
  UNION ALL SELECT 'RM', 'FI-CIV', 'aprobada'
  UNION ALL SELECT 'TH', 'TM', 'regularizada'
  UNION ALL SELECT 'TH', 'PyE', 'regularizada'
  UNION ALL SELECT 'TH', 'InglesI', 'regularizada'
  UNION ALL SELECT 'TH', 'AM1', 'aprobada'
  UNION ALL SELECT 'TH', 'AGA', 'aprobada'
  UNION ALL SELECT 'TH', 'QG', 'aprobada'
  UNION ALL SELECT 'TH', 'F1', 'aprobada'
  UNION ALL SELECT 'Ggrafia', 'AM2', 'regularizada'
  UNION ALL SELECT 'Ggrafia', 'IC2', 'regularizada'
  UNION ALL SELECT 'Ggrafia', 'PyE', 'regularizada'
  UNION ALL SELECT 'Ggrafia', 'F2', 'regularizada'
  UNION ALL SELECT 'Ggrafia', 'IC1', 'aprobada'
  UNION ALL SELECT 'Ggrafia', 'QG', 'aprobada'
  UNION ALL SELECT 'Ggrafia', 'SSRR', 'aprobada'
  UNION ALL SELECT 'Ggrafia', 'AM1', 'aprobada'
  UNION ALL SELECT 'Ggrafia', 'AGA', 'aprobada'
  UNION ALL SELECT 'Ggrafia', 'F1', 'aprobada'
  UNION ALL SELECT 'HGA', 'AM2', 'regularizada'
  UNION ALL SELECT 'HGA', 'Est-CIV', 'regularizada'
  UNION ALL SELECT 'HGA', 'IC2', 'regularizada'
  UNION ALL SELECT 'HGA', 'PyE', 'regularizada'
  UNION ALL SELECT 'HGA', 'F2', 'regularizada'
  UNION ALL SELECT 'HGA', 'AM1', 'aprobada'
  UNION ALL SELECT 'HGA', 'F1', 'aprobada'
  UNION ALL SELECT 'HGA', 'SSRR', 'aprobada'
  UNION ALL SELECT 'HGA', 'FI-CIV', 'aprobada'
  UNION ALL SELECT 'HGA', 'AGA', 'aprobada'
  UNION ALL SELECT 'ITme', 'IC2', 'regularizada'
  UNION ALL SELECT 'ITme', 'TM', 'regularizada'
  UNION ALL SELECT 'ITme', 'F2', 'regularizada'
  UNION ALL SELECT 'ITme', 'AGA', 'aprobada'
  UNION ALL SELECT 'ITme', 'SSRR', 'aprobada'
  UNION ALL SELECT 'ITme', 'IC1', 'aprobada'
  UNION ALL SELECT 'ITme', 'QG', 'aprobada'
  UNION ALL SELECT 'ITme', 'AM1', 'aprobada'
  UNION ALL SELECT 'ITme', 'F1', 'aprobada'
  UNION ALL SELECT 'IEA', 'IC2', 'regularizada'
  UNION ALL SELECT 'IEA', 'TM', 'regularizada'
  UNION ALL SELECT 'IEA', 'F2', 'regularizada'
  UNION ALL SELECT 'IEA', 'AGA', 'aprobada'
  UNION ALL SELECT 'IEA', 'SSRR', 'aprobada'
  UNION ALL SELECT 'IEA', 'IC1', 'aprobada'
  UNION ALL SELECT 'IEA', 'QG', 'aprobada'
  UNION ALL SELECT 'IEA', 'AM1', 'aprobada'
  UNION ALL SELECT 'IEA', 'F1', 'aprobada'
  UNION ALL SELECT 'IL', 'AM2', 'regularizada'
  UNION ALL SELECT 'IL', 'IC2', 'regularizada'
  UNION ALL SELECT 'IL', 'PyE', 'regularizada'
  UNION ALL SELECT 'IL', 'InglesI', 'regularizada'
  UNION ALL SELECT 'IL', 'AGA', 'aprobada'
  UNION ALL SELECT 'IL', 'IyS', 'aprobada'
  UNION ALL SELECT 'IL', 'IC1', 'aprobada'
  UNION ALL SELECT 'IL', 'FI-CIV', 'aprobada'
  UNION ALL SELECT 'IL', 'AM1', 'aprobada'
  UNION ALL SELECT 'ECO', 'IC2', 'regularizada'
  UNION ALL SELECT 'ECO', 'PyE', 'regularizada'
  UNION ALL SELECT 'ECO', 'InglesI', 'regularizada'
  UNION ALL SELECT 'ECO', 'AM1', 'aprobada'
  UNION ALL SELECT 'ECO', 'AGA', 'aprobada'
  UNION ALL SELECT 'ECO', 'IyS', 'aprobada'
  UNION ALL SELECT 'ECO', 'IC1', 'aprobada'
  UNION ALL SELECT 'ECO', 'FI-CIV', 'aprobada'
  UNION ALL SELECT 'DAPU', 'TC-CIV', 'regularizada'
  UNION ALL SELECT 'DAPU', 'Ggrafia', 'regularizada'
  UNION ALL SELECT 'DAPU', 'IEA', 'regularizada'
  UNION ALL SELECT 'DAPU', 'ITme', 'regularizada'
  UNION ALL SELECT 'DAPU', 'ECO', 'regularizada'
  UNION ALL SELECT 'DAPU', 'InglesII', 'regularizada'
  UNION ALL SELECT 'DAPU', 'Est-CIV', 'aprobada'
  UNION ALL SELECT 'DAPU', 'IC2', 'aprobada'
  UNION ALL SELECT 'DAPU', 'InglesI', 'aprobada'
  UNION ALL SELECT 'DAPU', 'TM', 'aprobada'
  UNION ALL SELECT 'CA-CIV', 'AM2', 'regularizada'
  UNION ALL SELECT 'CA-CIV', 'Est-CIV', 'regularizada'
  UNION ALL SELECT 'CA-CIV', 'TM', 'regularizada'
  UNION ALL SELECT 'CA-CIV', 'PyE', 'regularizada'
  UNION ALL SELECT 'CA-CIV', 'AM1', 'aprobada'
  UNION ALL SELECT 'CA-CIV', 'AGA', 'aprobada'
  UNION ALL SELECT 'CA-CIV', 'SSRR', 'aprobada'
  UNION ALL SELECT 'CA-CIV', 'F1', 'aprobada'
  UNION ALL SELECT 'CA-CIV', 'FI-CIV', 'aprobada'
  UNION ALL SELECT 'Gtecnia', 'RM', 'regularizada'
  UNION ALL SELECT 'Gtecnia', 'TH', 'regularizada'
  UNION ALL SELECT 'Gtecnia', 'TC-CIV', 'regularizada'
  UNION ALL SELECT 'Gtecnia', 'Ggrafia', 'regularizada'
  UNION ALL SELECT 'Gtecnia', 'HGA', 'regularizada'
  UNION ALL SELECT 'Gtecnia', 'AM2', 'aprobada'
  UNION ALL SELECT 'Gtecnia', 'Est-CIV', 'aprobada'
  UNION ALL SELECT 'Gtecnia', 'IC2', 'aprobada'
  UNION ALL SELECT 'Gtecnia', 'TM', 'aprobada'
  UNION ALL SELECT 'Gtecnia', 'F2', 'aprobada'
  UNION ALL SELECT 'Gtecnia', 'PyE', 'aprobada'
  UNION ALL SELECT 'ISG', 'TC-CIV', 'regularizada'
  UNION ALL SELECT 'ISG', 'Ggrafia', 'regularizada'
  UNION ALL SELECT 'ISG', 'HGA', 'regularizada'
  UNION ALL SELECT 'ISG', 'ECO', 'regularizada'
  UNION ALL SELECT 'ISG', 'SSRR', 'aprobada'
  UNION ALL SELECT 'ISG', 'QG', 'aprobada'
  UNION ALL SELECT 'ISG', 'F1', 'aprobada'
  UNION ALL SELECT 'ISG', 'FI-CIV', 'aprobada'
  UNION ALL SELECT 'ISG', 'TM', 'aprobada'
  UNION ALL SELECT 'AE1', 'RM', 'regularizada'
  UNION ALL SELECT 'AE1', 'TH', 'regularizada'
  UNION ALL SELECT 'AE1', 'AM2', 'aprobada'
  UNION ALL SELECT 'AE1', 'Est-CIV', 'aprobada'
  UNION ALL SELECT 'AE1', 'IC2', 'aprobada'
  UNION ALL SELECT 'AE1', 'PyE', 'aprobada'
  UNION ALL SELECT 'EH', 'RM', 'regularizada'
  UNION ALL SELECT 'EH', 'TH', 'regularizada'
  UNION ALL SELECT 'EH', 'TC-CIV', 'regularizada'
  UNION ALL SELECT 'EH', 'Ggrafia', 'regularizada'
  UNION ALL SELECT 'EH', 'InglesII', 'regularizada'
  UNION ALL SELECT 'EH', 'AM2', 'aprobada'
  UNION ALL SELECT 'EH', 'Est-CIV', 'aprobada'
  UNION ALL SELECT 'EH', 'IC2', 'aprobada'
  UNION ALL SELECT 'EH', 'TM', 'aprobada'
  UNION ALL SELECT 'EH', 'F2', 'aprobada'
  UNION ALL SELECT 'EH', 'PyE', 'aprobada'
  UNION ALL SELECT 'HOH', 'RM', 'regularizada'
  UNION ALL SELECT 'HOH', 'TC-CIV', 'regularizada'
  UNION ALL SELECT 'HOH', 'Ggrafia', 'regularizada'
  UNION ALL SELECT 'HOH', 'HGA', 'regularizada'
  UNION ALL SELECT 'HOH', 'ECO', 'regularizada'
  UNION ALL SELECT 'HOH', 'InglesII', 'regularizada'
  UNION ALL SELECT 'HOH', 'AM2', 'aprobada'
  UNION ALL SELECT 'HOH', 'Est-CIV', 'aprobada'
  UNION ALL SELECT 'HOH', 'IC2', 'aprobada'
  UNION ALL SELECT 'HOH', 'TM', 'aprobada'
  UNION ALL SELECT 'HOH', 'F2', 'aprobada'
  UNION ALL SELECT 'HOH', 'PyE', 'aprobada'
  UNION ALL SELECT 'VC1', 'TH', 'regularizada'
  UNION ALL SELECT 'VC1', 'TC-CIV', 'regularizada'
  UNION ALL SELECT 'VC1', 'Ggrafia', 'regularizada'
  UNION ALL SELECT 'VC1', 'AM2', 'aprobada'
  UNION ALL SELECT 'VC1', 'Est-CIV', 'aprobada'
  UNION ALL SELECT 'VC1', 'IC2', 'aprobada'
  UNION ALL SELECT 'VC1', 'TM', 'aprobada'
  UNION ALL SELECT 'VC1', 'PyE', 'aprobada'
  UNION ALL SELECT 'VC1', 'InglesI', 'aprobada'
  UNION ALL SELECT 'OCO', 'Gtecnia', 'regularizada'
  UNION ALL SELECT 'OCO', 'ISG', 'regularizada'
  UNION ALL SELECT 'OCO', 'DAPU', 'regularizada'
  UNION ALL SELECT 'OCO', 'EH', 'regularizada'
  UNION ALL SELECT 'OCO', 'HOH', 'regularizada'
  UNION ALL SELECT 'OCO', 'TH', 'aprobada'
  UNION ALL SELECT 'OCO', 'TC-CIV', 'aprobada'
  UNION ALL SELECT 'OCO', 'Ggrafia', 'aprobada'
  UNION ALL SELECT 'OCO', 'HGA', 'aprobada'
  UNION ALL SELECT 'OCO', 'IEA', 'aprobada'
  UNION ALL SELECT 'OCO', 'ITme', 'aprobada'
  UNION ALL SELECT 'OCO', 'ECO', 'aprobada'
  UNION ALL SELECT 'OCO', 'InglesII', 'aprobada'
  UNION ALL SELECT 'CMM', 'CA-CIV', 'regularizada'
  UNION ALL SELECT 'CMM', 'AE1', 'regularizada'
  UNION ALL SELECT 'CMM', 'RM', 'aprobada'
  UNION ALL SELECT 'CMM', 'TH', 'aprobada'
  UNION ALL SELECT 'CMM', 'TC-CIV', 'aprobada'
  UNION ALL SELECT 'CMM', 'Ggrafia', 'aprobada'
  UNION ALL SELECT 'Cim', 'CA-CIV', 'regularizada'
  UNION ALL SELECT 'Cim', 'Gtecnia', 'regularizada'
  UNION ALL SELECT 'Cim', 'AE1', 'regularizada'
  UNION ALL SELECT 'Cim', 'EH', 'regularizada'
  UNION ALL SELECT 'Cim', 'HOH', 'regularizada'
  UNION ALL SELECT 'Cim', 'RM', 'aprobada'
  UNION ALL SELECT 'Cim', 'TH', 'aprobada'
  UNION ALL SELECT 'Cim', 'TC-CIV', 'aprobada'
  UNION ALL SELECT 'Cim', 'Ggrafia', 'aprobada'
  UNION ALL SELECT 'Cim', 'HGA', 'aprobada'
  UNION ALL SELECT 'IS', 'Gtecnia', 'regularizada'
  UNION ALL SELECT 'IS', 'ISG', 'regularizada'
  UNION ALL SELECT 'IS', 'HOH', 'regularizada'
  UNION ALL SELECT 'IS', 'TH', 'aprobada'
  UNION ALL SELECT 'IS', 'TC-CIV', 'aprobada'
  UNION ALL SELECT 'IS', 'Ggrafia', 'aprobada'
  UNION ALL SELECT 'IS', 'HGA', 'aprobada'
  UNION ALL SELECT 'IS', 'InglesII', 'aprobada'
  UNION ALL SELECT 'AE2', 'CA-CIV', 'regularizada'
  UNION ALL SELECT 'AE2', 'Gtecnia', 'regularizada'
  UNION ALL SELECT 'AE2', 'AE1', 'regularizada'
  UNION ALL SELECT 'AE2', 'EH', 'regularizada'
  UNION ALL SELECT 'AE2', 'HOH', 'regularizada'
  UNION ALL SELECT 'AE2', 'RM', 'aprobada'
  UNION ALL SELECT 'AE2', 'TH', 'aprobada'
  UNION ALL SELECT 'AE2', 'TC-CIV', 'aprobada'
  UNION ALL SELECT 'AE2', 'Ggrafia', 'aprobada'
  UNION ALL SELECT 'AE2', 'InglesII', 'aprobada'
  UNION ALL SELECT 'VC2', 'Gtecnia', 'regularizada'
  UNION ALL SELECT 'VC2', 'EH', 'regularizada'
  UNION ALL SELECT 'VC2', 'HOH', 'regularizada'
  UNION ALL SELECT 'VC2', 'IL', 'regularizada'
  UNION ALL SELECT 'VC2', 'VC1', 'regularizada'
  UNION ALL SELECT 'VC2', 'RM', 'aprobada'
  UNION ALL SELECT 'VC2', 'TH', 'aprobada'
  UNION ALL SELECT 'VC2', 'TC-CIV', 'aprobada'
  UNION ALL SELECT 'VC2', 'Ggrafia', 'aprobada'
  UNION ALL SELECT 'VC2', 'HGA', 'aprobada'
  UNION ALL SELECT 'VC2', 'ECO', 'aprobada'
  UNION ALL SELECT 'GADS', 'Gtecnia', 'regularizada'
  UNION ALL SELECT 'GADS', 'DAPU', 'regularizada'
  UNION ALL SELECT 'GADS', 'HOH', 'regularizada'
  UNION ALL SELECT 'GADS', 'IL', 'regularizada'
  UNION ALL SELECT 'GADS', 'HGA', 'aprobada'
  UNION ALL SELECT 'GADS', 'ECO', 'aprobada'
  UNION ALL SELECT 'GADS', 'InglesII', 'aprobada'
  UNION ALL SELECT 'PF-CIV', 'Gtecnia', 'regularizada'
  UNION ALL SELECT 'PF-CIV', 'ISG', 'regularizada'
  UNION ALL SELECT 'PF-CIV', 'DAPU', 'regularizada'
  UNION ALL SELECT 'PF-CIV', 'AE1', 'regularizada'
  UNION ALL SELECT 'PF-CIV', 'EH', 'regularizada'
  UNION ALL SELECT 'PF-CIV', 'HOH', 'regularizada'
  UNION ALL SELECT 'PF-CIV', 'IL', 'regularizada'
  UNION ALL SELECT 'PF-CIV', 'InglesI', 'aprobada'
  UNION ALL SELECT 'PF-CIV', 'RM', 'aprobada'
  UNION ALL SELECT 'PF-CIV', 'TH', 'aprobada'
  UNION ALL SELECT 'PF-CIV', 'TC-CIV', 'aprobada'
  UNION ALL SELECT 'PF-CIV', 'Ggrafia', 'aprobada'
  UNION ALL SELECT 'PF-CIV', 'HGA', 'aprobada'
  UNION ALL SELECT 'PF-CIV', 'IEA', 'aprobada'
  UNION ALL SELECT 'PF-CIV', 'ITme', 'aprobada'
  UNION ALL SELECT 'PF-CIV', 'ECO', 'aprobada'
  UNION ALL SELECT 'PF-CIV', 'InglesII', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'Gtecnia', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'ISG', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'DAPU', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'AE1', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'EH', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'HOH', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'IL', 'regularizada'
  UNION ALL SELECT 'PPS-SI', 'InglesI', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'RM', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'TH', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'TC-CIV', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'Ggrafia', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'HGA', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'IEA', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'ITme', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'ECO', 'aprobada'
  UNION ALL SELECT 'PPS-SI', 'InglesII', 'aprobada'
) r
JOIN careers c ON c.code = 'O23'
JOIN subjects s ON s.code = r.code
JOIN career_subjects cs ON cs.career_id = c.id AND cs.subject_id = s.id
JOIN subjects rs ON rs.code = r.required_code;
