// Datos de ejemplo para ver el wrapped sin cuenta: /wrapped.html?demo
// Un año 2026 inventado sobre una carrera chica.

export const demoCurriculum = {
  modules: [
    {
      id: 'g1', name: 'Primer Nivel', electivas: 0, subjects: [
        { code: 'AM1', name: 'Análisis Matemático I', weekHours: 5, duration: 'anual', kind: 'materia', requirements: { cursar: [] } },
        { code: 'F1', name: 'Física I', weekHours: 5, duration: 'anual', kind: 'materia', requirements: { cursar: [] } },
        { code: 'AyED', name: 'Algoritmos y Estructuras de Datos', weekHours: 5, duration: 'anual', kind: 'materia', requirements: { cursar: [] } },
        { code: 'LyED', name: 'Lógica y Estructuras Discretas', weekHours: 3, duration: 'anual', kind: 'materia', requirements: { cursar: [] } },
      ],
    },
    {
      id: 'g2', name: 'Segundo Nivel', electivas: 0, subjects: [
        { code: 'AM2', name: 'Análisis Matemático II', weekHours: 5, duration: 'anual', kind: 'materia', requirements: { cursar: [{ id: 'AM1', type: 'regularizada' }] } },
        { code: 'F2', name: 'Física II', weekHours: 5, duration: 'anual', kind: 'materia', requirements: { cursar: [{ id: 'F1', type: 'regularizada' }] } },
        { code: 'SSOO', name: 'Sistemas Operativos', weekHours: 8, duration: 'cuatrimestral', kind: 'materia', requirements: { cursar: [{ id: 'AyED', type: 'regularizada' }] } },
        { code: 'PdP', name: 'Paradigmas de Programación', weekHours: 8, duration: 'cuatrimestral', kind: 'materia', requirements: { cursar: [{ id: 'AyED', type: 'regularizada' }, { id: 'LyED', type: 'regularizada' }] } },
        { code: 'SySL', name: 'Sintaxis y Semántica de los Lenguajes', weekHours: 8, duration: 'cuatrimestral', kind: 'materia', requirements: { cursar: [{ id: 'AyED', type: 'regularizada' }] } },
      ],
    },
    {
      id: 'g3', name: 'Tercer Nivel', electivas: 0, subjects: [
        { code: 'BD', name: 'Bases de Datos', weekHours: 8, duration: 'cuatrimestral', kind: 'materia', requirements: { cursar: [{ id: 'SSOO', type: 'regularizada' }, { id: 'AyED', type: 'aprobada' }] } },
        { code: 'DdS', name: 'Diseño de Sistemas', weekHours: 6, duration: 'anual', kind: 'materia', requirements: { cursar: [{ id: 'PdP', type: 'regularizada' }] } },
        { code: 'ECO', name: 'Economía', weekHours: 6, duration: 'cuatrimestral', kind: 'materia', requirements: { cursar: [{ id: 'AM1', type: 'aprobada' }] } },
        { code: 'PyE', name: 'Probabilidad y Estadística', weekHours: 6, duration: 'cuatrimestral', kind: 'materia', requirements: { cursar: [{ id: 'AM1', type: 'aprobada' }] } },
      ],
    },
    { id: 'electives', name: 'Electivas', render: false, subjects: [] },
  ],
};

const scheme = { partials: 2, approve: { min_note: 6 } };

function e(subjectCode, enrollmentYear, status, partials = {}, finals = [], extra = {}) {
  return { subjectCode, enrollmentYear, status, schemeConfig: scheme, partials, finals, checklist: {}, recursedCount: 0, ...extra };
}

export function demoData(year) {
  return {
    userName: 'Fede',
    yearStarted: year - 1,
    enrollments: [
      // Del año anterior: aprobadas con final este año.
      e('AM1', year - 1, 'Aprobada', { 1: { 1: 6 }, 2: { 1: 7 } }, [{ attemptNumber: 1, grade: 4, examDate: `${year}-02-20` }, { attemptNumber: 2, grade: 7, examDate: `${year}-07-15` }]),
      e('AyED', year - 1, 'Aprobada', { 1: { 1: 8 }, 2: { 1: 7 } }, [{ attemptNumber: 1, grade: 9, examDate: `${year}-03-01` }]),
      e('LyED', year - 1, 'Promocionada', { 1: { 1: 8 }, 2: { 1: 9 } }),
      // Del año.
      e('F1', year, 'Regularizada', { 1: { 1: 6 }, 2: { 1: 7 } }, [], { recursedCount: 2 }),
      e('AM2', year, 'Promocionada', { 1: { 1: 9 }, 2: { 1: 8 } }),
      e('SSOO', year, 'Promocionada', { 1: { 1: 10 }, 2: { 1: 8 } }, [], { checklist: { tp: { 1: true, 2: true, 3: true } } }),
      e('PdP', year, 'Regularizada', { 1: { 1: 4, 2: 7 }, 2: { 1: 6 } }, [], { checklist: { tp: { 1: true, 2: true } } }),
      e('SySL', year, 'Aprobada', { 1: { 1: 7 }, 2: { 1: 5, 2: 6 } }, [{ attemptNumber: 1, grade: 8, examDate: `${year}-12-10` }], { checklist: { tp: { 1: true, 2: true, 3: true, 4: true } } }),
      e('F2', year, 'Faltan notas', { 1: { 1: 5, 2: 6 } }),
      e('ECO', year, 'Desaprobada', { 1: { 1: 2, 2: 3, 3: 4 } }),
    ],
    plan: { terms: [{ year: year + 1, half: 1, subjects: ['BD', 'PyE'] }, { year: year + 1, half: 2, subjects: ['DdS', 'ECO'] }] },
  };
}
