// Avisa al backend que se usó una función, para las métricas del panel de superadmin
// (POST /api/events, ver src/Controllers/EventController.php). Solo el nombre del
// evento: nunca datos de la cursada. Va por fuera de apiClient a propósito, para que no
// cuente como una escritura pendiente (ver writeState) y para no bloquear nada: si
// falla, no pasa nada.
//
// Nombres válidos: siu_import, schedule_import, wrapped_view, wrapped_share.
export function track(name) {
  try {
    fetch('/api/events', {
      method: 'POST',
      credentials: 'include',
      keepalive: true,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ name }),
    }).catch(() => {});
  } catch (e) { /* sin red o sin fetch: se ignora */ }
}
