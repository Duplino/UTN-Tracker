-- Electivas de Civil (O23), Energía Eléctrica (Q23), Electrónica (R23), Mecánica (S23)
-- y las de 5° nivel de Sistemas (K23) que faltaban.
--
-- Fuente: horarios 2026 de cada carrera (nombre, anual/cuatrimestral y horas semanales,
-- contando los módulos de la grilla) y las mesas de examen del plan 23 en Guaraní
-- (código del SIU). Donde el horario trae el código de un plan viejo y Guaraní tiene el
-- del plan 23, va el del plan 23. Las que están en Guaraní pero no en el horario 2026
-- van con la carga horaria típica de las otras electivas de la carrera.
--
-- Cupos (electives_slots): el plan pide horas, no cantidad de electivas. Se cargan en el
-- último nivel con una cantidad estimada a partir de esas horas (a confirmar).
--
-- Además se corrigen ids que no eran el código del SIU del plan vigente (las FK tienen
-- ON UPDATE CASCADE, así que inscripciones, correlativas y fechas siguen a la materia):
--   Mecánica:  PPS 2311699 -> 951699 (así figura en Guaraní para S23)
--   Sistemas:  Seminario Integrador 51 -> 232035, Adm. Estratégica del Capital Humano
--              82122 -> 232073, Criptografía 82071 -> 232074, Tecnologías Avanzadas en
--              la Construcción de Software 82073 -> 232075 (códigos K23 en Guaraní)

SET NAMES utf8mb4;

UPDATE subjects SET id = 951699 WHERE id = 2311699 AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM subjects WHERE id = 951699) x);
UPDATE subjects SET id = 232035 WHERE id = 51 AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM subjects WHERE id = 232035) x);
UPDATE subjects SET id = 232073 WHERE id = 82122 AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM subjects WHERE id = 232073) x);
UPDATE subjects SET id = 232074 WHERE id = 82071 AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM subjects WHERE id = 232074) x);
UPDATE subjects SET id = 232075 WHERE id = 82073 AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM subjects WHERE id = 232075) x);

INSERT INTO subjects (id, code, name, week_hours, duration) VALUES
  (950280, '950280', 'Planificación Urbana Sustentable', 3, 'anual'),
  (950272, '950272', 'Energías Renovables', 4, 'anual'),
  (950249, '950249', 'Prefabricación', 2, 'anual'),
  (950276, '950276', 'Geología Aplicada', 3, 'anual'),
  (950258, '950258', 'Puertos y Vías Navegables', 3, 'anual'),
  (950270, '950270', 'Ferrocarriles', 2, 'anual'),
  (950277, '950277', 'Presas y Centrales Hidroeléctricas', 2, 'anual'),
  (230260, '230260', 'Contaminación y Saneamiento Ambiental', 4, 'cuatrimestral'),
  (230261, '230261', 'Gestión y Calidad del Agua', 4, 'cuatrimestral'),
  (950271, '950271', 'Estructuras Antisísmicas', 6, 'cuatrimestral'),
  (950284, '950284', 'Estructuras Especiales', 6, 'cuatrimestral'),
  (950281, '950281', 'Túneles y Grandes Puentes', 6, 'cuatrimestral'),
  (950241, '950241', 'Construcción de Carreteras', 4, 'cuatrimestral'),
  (950266, '950266', 'Aeropuertos', 4, 'cuatrimestral'),
  (950283, '950283', 'Gestión de Cuencas', 8, 'cuatrimestral'),
  (230560, '230560', 'Instrumentación', 3, 'cuatrimestral'),
  (230562, '230562', 'Energías Renovables I', 3, 'cuatrimestral'),
  (230564, '230564', 'Mercado Eléctrico y Planificación Energética', 3, 'cuatrimestral'),
  (230565, '230565', 'Calidad Aplicada a la Gestión Energética en Ingeniería Eléctrica I', 3, 'cuatrimestral'),
  (230567, '230567', 'Redes Inteligentes', 3, 'cuatrimestral'),
  (950568, '950568', 'Protección y Control de Sistemas Eléctricos', 3, 'anual'),
  (950401, '950401', 'Aprendizaje Automático', 4, 'cuatrimestral'),
  (950403, '950403', 'Aviónica Digital para la Navegación Aérea', 4, 'cuatrimestral'),
  (950405, '950405', 'Desarrollo de Aplicaciones para Dispositivos Móviles', 4, 'cuatrimestral'),
  (950406, '950406', 'Electrónica Aplicada al Automotor', 4, 'cuatrimestral'),
  (950415, '950415', 'Introducción al Diseño de VLSI', 4, 'cuatrimestral'),
  (950416, '950416', 'Procesamiento Digital de Señales', 4, 'cuatrimestral'),
  (950460, '950460', 'Protocolo de Redes WAN', 4, 'cuatrimestral'),
  (950471, '950471', 'Redes LAN', 4, 'cuatrimestral'),
  (950482, '950482', 'Robótica', 4, 'cuatrimestral'),
  (950486, '950486', 'Introducción al Diseño de Circuitos Impresos', 4, 'cuatrimestral'),
  (950488, '950488', 'Introducción a la Inteligencia Artificial', 4, 'cuatrimestral'),
  (950497, '950497', 'Sistemas Avanzados de TV y Técnicas Audiovisuales', 4, 'cuatrimestral'),
  (960403, '960403', 'Redes Convergentes', 4, 'cuatrimestral'),
  (960404, '960404', 'Automatización Industrial', 4, 'cuatrimestral'),
  (960405, '960405', 'Software-Defined Radio', 4, 'cuatrimestral'),
  (960406, '960406', 'Diseño y Simulación de Antenas', 4, 'cuatrimestral'),
  (230866, '230866', 'Diseño en 3D', 2, 'anual'),
  (940869, '940869', 'Energías Renovables', 4, 'anual'),
  (940884, '940884', 'Automatización Industrial', 4, 'anual'),
  (940865, '940865', 'Cálculo por Elementos Finitos', 5, 'cuatrimestral'),
  (940872, '940872', 'Evaluación y Gestión de Proyectos de Ingeniería Sustentable', 4, 'anual'),
  (940871, '940871', 'Introducción a Tecnologías Ferroviarias', 4, 'anual'),
  (230861, '230861', 'Ciencia y Tecnología de la Soldadura', 4, 'anual'),
  (230862, '230862', 'Automotores', 4, 'anual'),
  (940853, '940853', 'Transporte de Fluidos por Tuberías', 4, 'anual'),
  (952571, '952571', 'Robótica Industrial', 5, 'cuatrimestral'),
  (230865, '230865', 'Proyecto de Instalaciones de Aire Acondicionado y Refrigeración', 4, 'anual'),
  (940885, '940885', 'Industria 4.0', 4, 'anual'),
  (232076, '232076', 'Neurociencia Aplicada', 6, 'cuatrimestral'),
  (232077, '232077', 'Desarrollo de Aplicaciones para Dispositivos Móviles', 6, 'cuatrimestral'),
  (232078, '232078', 'Gestión Comercial de Soluciones de Tecnologías de la Información', 6, 'cuatrimestral'),
  (232079, '232079', 'Gestión de Empresas Digitales', 6, 'cuatrimestral'),
  (232080, '232080', 'Gestión de la Transformación Organizacional', 6, 'cuatrimestral'),
  (232081, '232081', 'Arquitecturas de Software Concurrente', 6, 'cuatrimestral'),
  (232082, '232082', 'Inteligencia Artificial Avanzada', 6, 'cuatrimestral'),
  (232083, '232083', 'Inteligencia de Negocios', 6, 'cuatrimestral'),
  (232084, '232084', 'Pericias Informáticas', 6, 'cuatrimestral'),
  (232085, '232085', 'Seguridad en Aplicaciones Web', 6, 'cuatrimestral'),
  (232086, '232086', 'Tecnologías Aplicadas a Soluciones de Datos', 6, 'cuatrimestral'),
  (232087, '232087', 'Tecnologías Avanzadas en Redes', 6, 'cuatrimestral'),
  (232088, '232088', 'Desarrollo de Modelos Analíticos', 6, 'cuatrimestral')
AS new_subject
ON DUPLICATE KEY UPDATE
  name = new_subject.name,
  week_hours = new_subject.week_hours,
  duration = new_subject.duration;

-- O23: Civil: 11 hs anuales (22 cuatrimestrales) de electivas en 6° nivel
INSERT IGNORE INTO career_subjects (career_id, module_id, subject_id, is_elective, only_for_intermediate, required_for_intermediate_title, display_order)
SELECT c.id, NULL, s.id, 1, 0, 0, 0 FROM careers c JOIN subjects s ON s.id IN (950280, 950272, 950249, 950276, 950258, 950270, 950277, 230260, 230261, 950271, 950284, 950281, 950241, 950266, 950283)
WHERE c.code = 'O23';
UPDATE career_modules cm JOIN careers c ON c.id = cm.career_id AND c.code = 'O23'
SET cm.electives_slots = 4 WHERE cm.code = 'g6';

-- Q23: Energía Eléctrica: 10 hs de electivas para el título de grado
INSERT IGNORE INTO career_subjects (career_id, module_id, subject_id, is_elective, only_for_intermediate, required_for_intermediate_title, display_order)
SELECT c.id, NULL, s.id, 1, 0, 0, 0 FROM careers c JOIN subjects s ON s.id IN (230560, 230562, 230564, 230565, 230567, 950568)
WHERE c.code = 'Q23';
UPDATE career_modules cm JOIN careers c ON c.id = cm.career_id AND c.code = 'Q23'
SET cm.electives_slots = 3 WHERE cm.code = 'g5';

-- R23: Electrónica: 16 hs cuatrimestrales de electivas (4 de 4 hs)
INSERT IGNORE INTO career_subjects (career_id, module_id, subject_id, is_elective, only_for_intermediate, required_for_intermediate_title, display_order)
SELECT c.id, NULL, s.id, 1, 0, 0, 0 FROM careers c JOIN subjects s ON s.id IN (950401, 950403, 950405, 950406, 950415, 950416, 950460, 950471, 950482, 950486, 950488, 950497, 960403, 960404, 960405, 960406)
WHERE c.code = 'R23';
UPDATE career_modules cm JOIN careers c ON c.id = cm.career_id AND c.code = 'R23'
SET cm.electives_slots = 4 WHERE cm.code = 'g6';

-- S23: Mecánica: mínimo 10 hs anuales de electivas (entre 2°, 4° y 5° nivel)
INSERT IGNORE INTO career_subjects (career_id, module_id, subject_id, is_elective, only_for_intermediate, required_for_intermediate_title, display_order)
SELECT c.id, NULL, s.id, 1, 0, 0, 0 FROM careers c JOIN subjects s ON s.id IN (230866, 940869, 940884, 940865, 940872, 940871, 230861, 230862, 940853, 952571, 230865, 940885)
WHERE c.code = 'S23';
UPDATE career_modules cm JOIN careers c ON c.id = cm.career_id AND c.code = 'S23'
SET cm.electives_slots = 3 WHERE cm.code = 'g5';

-- sistemas
INSERT IGNORE INTO career_subjects (career_id, module_id, subject_id, is_elective, only_for_intermediate, required_for_intermediate_title, display_order)
SELECT c.id, NULL, s.id, 1, 0, 0, 0 FROM careers c JOIN subjects s ON s.id IN (232076, 232077, 232078, 232079, 232080, 232081, 232082, 232083, 232084, 232085, 232086, 232087, 232088)
WHERE c.code = 'sistemas';
