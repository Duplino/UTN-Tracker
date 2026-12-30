# UTN-Tracker

Aplicación para planificar y seguir el avance de la cursada en carreras de la UTN: tablero tipo kanban por módulos/años, carga de parciales y finales, cálculo automático de estado de cada materia (Aprobada, Promocionada, Regularizada, etc.), correlativas, electivas y estadísticas de progreso.

## Acceso

La aplicación está disponible en **[utntracker.com.ar](https://utntracker.com.ar)**. Se ingresa con cuenta de Google; no hace falta instalar nada. El uso del servicio se rige por los [términos y condiciones](TERMINOS.md) (también publicados en [utntracker.com.ar/terminos](https://utntracker.com.ar/terminos/)).

## Funcionalidades

- Bienvenida para quien entra por primera vez: elige sus carreras (una o más) y su año de ingreso, y ve qué gana con una cuenta y que al crearla acepta los términos. Nadie arranca en una carrera que no eligió; lo elegido como invitado pasa a la cuenta nueva al iniciar sesión.
- Tablero por módulos/años con las materias de la carrera y sus correlativas.
- Carga de parciales (con recuperatorios), finales y checklist de TPs/labs, según el esquema de evaluación de cada materia. El alumno arma el esquema con la estructura de su cursada (0 a 3 parciales, cuántos TP y si se piden para regularizar o solo para promocionar, y cuántos laboratorios, que se piden siempre solo para promocionar); las notas son fijas para todas las materias:
  - Cada parcial tiene hasta 3 instancias: el original y 2 recuperatorios.
  - Regulariza con 6 o más en todos los parciales (en cualquier instancia) y los TP que se piden para regularizar.
  - Promociona con 8 o más en todos los parciales y los TP/labs que se piden para promocionar. Como mucho uno de esos 8 puede venir del primer recuperatorio; un 8 en el segundo recuperatorio no cuenta.
  - Desaprueba la cursada si algún parcial tiene las 3 instancias desaprobadas, y aprueba con un final de 6 o más.
- Cálculo automático del estado de cada materia, con opción de forzarlo manualmente.
- Soporte para electivas y para carreras con título intermedio.
- Importación de la historia académica del SIU Guaraní (PDF): carga de una vez las materias aprobadas, promocionadas, regularizadas y en curso, con sus notas y recursadas. El PDF se lee en el navegador, no se sube al servidor (se descarga de [Historia académica](https://guarani.frba.utn.edu.ar/autogestion/grado/historia_academica) con el filtro en «Todos»).
- Sugerencia de fechas de final: al cargar un final se ofrecen las mesas publicadas en las [Fechas de examen](https://guarani.frba.utn.edu.ar/autogestion/grado/fecha_examen) del SIU Guaraní (se actualizan los lunes).
- Aviso de mesas de final nuevas (categoría "Mesas de final", mail y push): cuando el scrape de Guaraní trae una mesa de una materia regularizada, sin final ya cargado, se avisa con las fechas de inscripción. Lo revisa el `mailer` cada hora entre las 9 y las 21.
- Mis datos (Configuración > Cuenta): descargar en JSON todo lo que la app guarda de la persona y borrar la cuenta escribiendo su mail para confirmar (derechos de acceso y supresión de la Ley 25.326).
- Recordatorios de parciales y finales por mail y notificaciones push (una semana antes y el día anterior), y un resumen los lunes con lo que se rinde esa semana y las notas que faltan cargar. Se eligen por concepto y canal en Configuración > Notificaciones. Push es Web Push estándar, sin Firebase: hace falta generar las claves una vez con `php bin/vapid-keys.php` (ver `.env.example`).
- Estadísticas de progreso (materias aprobadas, promedio, horas semanales en curso).
- Horario semanal: días y horas de cada materia en una grilla por bloques (lunes a sábado), cargado a mano o importando el comprobante de inscripción a cursada del SIU (PDF, se lee en el navegador).
- Cursar con un compañero: pegá el link de su perfil público y te muestra qué materias pueden cursar juntos el próximo cuatrimestre, cuáles solo vos y cuáles solo él o ella.
- Planificador de cuatrimestres: qué podés cursar el próximo cuatrimestre según tus correlativas, simulación de los cuatrimestres siguientes (qué destraba cada materia) y fecha estimada de egreso, al ritmo actual y con el plan armado.
- Mejoras y requests: desde el menú de usuario se puede mandar una idea o reportar un error (con sesión iniciada). Se revisan en el panel de admin, que puede pasarlos a un issue de GitHub.
- Perfil público opcional, para compartir el progreso propio (ver [API.md](API.md) para consumirlo programáticamente).

## Stack

- Backend: PHP + MySQL (`src/`, esquema en `database/migrations/`).
- Frontend: JS vanilla + Bootstrap, sin build step (`public_html/`).

## Desarrollo local (Docker)

Requiere Docker y Docker Compose.

```
docker compose -f docker-compose.dev.yml up -d --build
```

(Para no escribir el `-f`, poné `COMPOSE_FILE=docker-compose.dev.yml` en tu `.env` local.)

Esto levanta:
- `db`: MySQL 8, vacío la primera vez.
- `app`: Apache + PHP 8.2, sirviendo `public_html/` como document root, con el código montado como bind mount (los cambios se reflejan al instante, sin rebuild). Al arrancar aplica las migraciones pendientes (ver [Base de datos](#base-de-datos-migraciones)), así que la primera vez crea el esquema y carga las carreras.

La app queda en [http://localhost:8080](http://localhost:8080), con `MOCK_AUTH_ENABLED=true` por defecto (login de prueba sin pasar por Google, vía `POST /api/auth/mock-login`).

Variables opcionales (ver `docker-compose.dev.yml`): `DB`, `DB_USER`, `DB_PASSWORD`, `MYSQL_ROOT_PASSWORD`, `GOOGLE_CLIENT_ID`, `HOST_APP_PORT`, `HOST_MYSQL_PORT`. Se pueden sobreescribir con un `.env` en la raíz: [`.env.example`](.env.example) tiene todas las variables documentadas, agrupadas por entorno.

Para desarrollar sin Docker (PHP + MySQL locales), copiar `.env.example` a `.env`, correr `composer install` y `php bin/migrate.php`, y después `php -S localhost:8000 -t public_html dev-router.php`.

## Producción

`docker-compose.yml` (el default de `docker compose`) es el de servidor, distinto del de desarrollo:

- No monta el código como bind mount: la imagen se buildea con `COPY . .`, así que **cada deploy requiere `--build`**.
- No publica ningún puerto al host: la app se suma a una red de Docker externa (`CADDY_NETWORK`) donde corre el reverse proxy, que la alcanza por nombre de contenedor (`APP_CONTAINER_NAME`, default `utntracker-app`, puerto 80).
- `MOCK_AUTH_ENABLED` está apagado salvo que el `.env` diga `true`. Nunca prenderlo en producción.
- La cookie de sesión sale siempre con `Secure` (`SESSION_COOKIE_SECURE=true` por default): Apache recibe HTTP plano desde Caddy, así que no puede deducirlo solo. Si algún entorno se sirve por HTTP sin TLS, poner `SESSION_COOKIE_SECURE=false` en su `.env`.
- Las variables del `.env` son obligatorias (`DB`, `DB_USER`, `DB_PASSWORD`, `GOOGLE_CLIENT_ID`, `CADDY_NETWORK`): si falta alguna, `docker compose` corta con un error en vez de arrancar con un default inseguro. [`.env.example`](.env.example) las documenta.

Deploy y redeploy:

```
cp .env.example .env   # la primera vez, y completarlo
git pull
docker compose up -d --build
```

Las migraciones nuevas se aplican solas al arrancar el contenedor (ver [Base de datos](#base-de-datos-migraciones)). Si una falla, el contenedor `app` no levanta y `docker compose logs app` muestra cuál y por qué.

No corras `docker-compose.dev.yml` y `docker-compose.yml` a la vez en la misma carpeta: Compose deriva el nombre del proyecto de la carpeta, así que terminarían compartiendo red y volumen de DB.

Scripts para el servidor (cada uno explica su uso en el comentario del principio):

- `bin/deploy.sh`: pull, backup, build y chequeo de que la app responda. Lo usa `.github/workflows/deploy.yml` para deployar solo cuando el CI de `main` pasa.
- `bin/backup-db.sh`: `mysqldump` comprimido en `backups/`, con retención de 14 días.
- `bin/check-version.sh`: dice si la app desplegada está en el último commit de `main` (ver abajo).
- `bin/fetch-exam-dates.php`: trae las mesas de final publicadas en el SIU Guaraní (ver [Fechas de final de Guaraní](#fechas-de-final-de-guaraní)). Corre dentro del contenedor; el servicio `scheduler` lo corre solo los lunes.

### Fechas de final de Guaraní

Al cargar la fecha de un final (en la agenda o en el modal de la materia) la app sugiere las mesas que publica Guaraní en [Fechas de examen](https://guarani.frba.utn.edu.ar/autogestion/grado/fecha_examen). Son solo sugerencias: la fecha se puede escribir a mano igual.

La página es pública (no necesita sesión). `bin/fetch-exam-dates.php` la pide una vez por carrera y plan (`App\Guarani\ExamDateScraper::CAREERS`), toma el código de cada materia del encabezado (`Administración Estratégica del Capital Humano (232073)`, que es `subjects.id`) y reemplaza la tabla `guarani_exam_dates`. Si Guaraní no responde o la página cambió, sale con error sin tocar lo que había. La app las lee de `GET /api/guarani-exam-dates`.

Se actualizan solas: el servicio `scheduler` de `docker-compose.yml` (misma imagen que la app, corriendo `bin/exam-dates-scheduler.php`) las trae los lunes a las 9 (hora de Buenos Aires) y también al arrancar si hace más de una semana que no se traen; si Guaraní no responde, reintenta a las 6 horas. Sus logs: `docker compose logs scheduler`. No hace falta cron en el host.

Para traerlas a mano, el botón «Traer mesas ahora» del [panel de superadmin](#panel-de-superadmin) (con un mínimo de 5 minutos entre corridas), o en el servidor:

```
docker compose exec -T app php bin/fetch-exam-dates.php --dry-run   # muestra lo que encuentra, sin guardar
docker compose exec -T app php bin/fetch-exam-dates.php             # guarda
```

Para sumar una carrera, agregar sus ids de propuesta y plan (los `value` de los desplegables de la página) a `ExamDateScraper::CAREERS`.

Cada corrida (automática, desde el panel o a mano) queda en `guarani_fetch_runs`, también las que fallan, y el panel muestra las últimas. Un lock de MySQL impide dos corridas a la vez. Ojo: `/api/guarani-exam-dates` se cachea una hora, así que las mesas nuevas pueden tardar eso en verse en la app.

### Panel de superadmin

`/admin.html` (con un acceso en el menú de usuario, visible solo para admins) muestra usuarios registrados y métricas de uso: altas y activos por semana, retención por mes de alta, usuarios por carrera, uso de cada función, eventos (importaciones del SIU, Wrapped, pasar de invitado a cuenta), materias más cursadas y más recursadas, dispositivos, el estado del scraper de Guaraní y la lista de usuarios con búsqueda. No muestra notas ni el detalle académico de nadie.

- **Acceso**: solo los `sub` de Google listados en `SUPERADMIN_GOOGLE_SUBS` (ver [`.env.example`](.env.example)). La lista no está en la base, así que no hay forma de volverse admin desde la app. Para cualquier otro, `/api/admin/*` responde 404. El usuario del login de prueba nunca es admin, salvo en `docker-compose.dev.yml`.
- **Qué se registra** (migración `0017_admin_metrics.sql`): `users.last_seen_at` y `user_activity_days` (un día de uso por fila, como mucho una escritura cada 10 minutos por sesión), `app_events` (nombre del evento y fecha, de una lista cerrada en `EventRepository`; sin usuario si es un invitado) y `admin_audit_log` (qué consultó cada admin y cuándo).
- Los invitados (datos solo en el navegador) no aparecen en la lista ni en los activos: solo se cuentan, sin identificar, en los eventos.

### Mails

Salen por SMTP (Amazon SES en producción) desde `notificaciones@utntracker.com.ar`, con las variables `MAIL_*` de [`.env.example`](.env.example). Con `MAIL_ENABLED=false` (el valor por defecto, y lo que conviene en staging) no sale ningún mail: solo se anotan en el log.

- **Desde el panel de superadmin**, sección «Mails»: vista previa, mail de prueba a una dirección (sale en el momento) y envío, ahora o programado. Hay plantillas (Wrapped, «cargá tus materias desde el SIU», aviso de mantenimiento) que se cargan y se editan antes de mandar.
- **Formato**: el mensaje es texto plano con negrita (`**así**`), links, listas (`- `), separadores (`---`) e imágenes (`![descripción](https://…)`), ver `EmailTemplate`.
- **Variables** (`MailVariables`): `{nombre}`, `{apellido}`, `{carrera}`, `{materias_aprobadas}`, `{porcentaje_carrera}`, etc., con los datos de cada destinatario. `{carrera|tu carrera}` pone "tu carrera" si alguien no tiene el dato. Nombre y apellido salen de lo que manda Google en el login (`users.given_name` y `family_name`); para quien no volvió a entrar desde la migración 0025, se corta el nombre completo en el primer espacio. La vista previa y la prueba usan los datos del usuario de «Ver como».
- **A quién le llega**: a todos los suscriptos, o filtrado por materias cargadas (ninguna o al menos una) y por la última vez que entró.
- **El envío** lo manda el servicio `mailer` de `docker-compose.yml` (`bin/mail-worker.php`), que cada 30 segundos busca envíos que ya tocan y los manda de a `MAIL_RATE_PER_SECOND` por segundo. Cada destinatario queda en `email_deliveries`, así que si el servicio se reinicia a mitad de camino sigue donde quedó sin repetir. Se puede cancelar desde el panel mientras no terminó. Logs: `docker compose logs mailer`.
- **Entregas** (`SesEvents`): SES avisa por SNS qué pasó con cada mail (entregado, rebotó, spam, rechazado, demorado) a `POST /api/mail/ses-events`, que verifica la firma de SNS y que el tema sea `MAIL_SNS_TOPIC_ARN`. Cada mail lleva el header `X-UTN-Campaign` para saber de qué envío es. Queda en `email_deliveries.outcome`. Un rebote permanente o una queja de spam meten la dirección en `email_suppressions` y no se le manda más (la queja, además, da de baja al usuario). El panel muestra el resumen de 30 días y el detalle por envío. Para activarlo en AWS (us-east-2):
  1. SNS: tema estándar (por ejemplo `utntracker-ses-events`). Poner su ARN en `MAIL_SNS_TOPIC_ARN` del `.env` y redesplegar.
  2. SES: configuration set con un event destination a ese tema (Delivery, Bounce, Complaint, Reject, Delivery delay), y ponerlo como configuration set por defecto del dominio. Mail Manager lo usa al mandar; el rol de la regla tiene que poder usarlo, así que después mandar una prueba desde el panel.
  3. SNS: suscripción HTTPS a `https://app.utntracker.com.ar/api/mail/ses-events`. La app la confirma sola.
- **Bajas**: estos mails son opcionales (novedades, Wrapped) y todos arrancan suscriptos. Cada mail lleva un link «Dejar de recibir estos mails» (y los headers `List-Unsubscribe` para el botón de Gmail), y en la app está el switch «Recibir mails de novedades» en Configuración. Las dos cosas escriben en `email_unsubscribes`, y el envío a todos saltea a quien está ahí. Los avisos críticos de la cuenta, si algún día se agregan, no deben pasar por este filtro.

### Versión

La versión de la app es el **número del último PR mergeado a `main`** (más el commit exacto). `bin/deploy.sh` la saca de git y la pasa al build como `APP_VERSION`/`APP_COMMIT`; `docker/version-assets.php` la escribe en `/version.json` y en `index.html`. Un `docker compose up -d --build` a mano no la calcula y queda `dev`, así que para redeployar usá `bin/deploy.sh prod`.

Dónde verla y cómo saber si está al día:

- **En la app**: al pie de Configuración ("Versión 82 (abc1234)"). Si el servidor ya tiene una más nueva que la que cargó la pestaña o la PWA instalada, aparece "Hay una versión nueva: recargar".
- **Consola del navegador**: `APP_VERSION` es la versión con la que cargó la página, y `await utnVersion()` compara pestaña, servidor y el último commit de `main` en GitHub, y dice si hay que recargar o si el deploy está pendiente.
- **Terminal**: `bin/check-version.sh` (o `curl -s https://app.utntracker.com.ar/version.json`). Sale con 0 si el servidor sirve el último commit de `main` y con 1 si no.

Después de mergear, el CI y el deploy tardan unos minutos: hasta entonces es normal que diga desactualizada.

### Caché

- **HTML**: `Cache-Control: no-cache` (siempre revalida, un deploy se ve al instante).
- **Assets** (`/assets/*`): en el build de la imagen, `docker/version-assets.php` agrega `?v=<hash>` a cada CSS/JS/imagen referenciado desde los HTML y genera un import map para los módulos JS. Apache sirve esas URLs con `max-age=31536000, immutable` (ver `docker/apache-vhost.conf`). En desarrollo no se versiona nada.
- **API**: todo `/api/*` sale con `no-store`, salvo el catálogo que es igual para todos (`/api/careers`, `/api/careers/{code}/curriculum`, `/api/evaluation-schemes`), que sale con `public, max-age=300, s-maxage=86400`, y `/api/guarani-exam-dates`, con `public, max-age=3600, s-maxage=3600` (cambia cuando corre el scheduler de los lunes).

## Landing (`site/`)

`site/` es la landing pública, un sitio estático (HTML + Bootstrap, sin build) que se despliega aparte de la app. `site/_redirects` y `site/_headers` son la configuración de redirecciones y caché del hosting. Está en `.dockerignore`, así que no entra a la imagen de la app.

Para verla en local: `python3 -m http.server -d site 8081`.

## Base de datos (migraciones)

El esquema y los datos de carreras viven en `database/migrations/`, en archivos numerados (`0001_initial_schema.sql`, `0002_...`). `php bin/migrate.php` aplica los que todavía no corrieron, en orden, y los anota en la tabla `schema_migrations`. El contenedor lo corre solo al arrancar; `php bin/migrate.php --status` muestra qué está aplicado.

Para cambiar el esquema o los datos de una carrera:

1. Crear el archivo siguiente, por ejemplo `0008_agrega_columna_x.sql`. Nunca editar uno ya aplicado: no se vuelve a correr.
2. Probarlo localmente (`php bin/migrate.php`) y commitearlo.
3. Al redeployar se aplica sola.

MySQL no permite deshacer un `ALTER TABLE` dentro de una transacción, así que si una migración falla a la mitad hay que revisar la base a mano antes de reintentar. Escribirlas idempotentes cuando se pueda (ver `0007_semester_plans.sql`).

## Tests

```
composer install
vendor/bin/phpunit --testsuite unit   # cálculo de estado y separador de SQL
npm test                              # cálculo de estado del front (Node 20+)
```

El cálculo de estado de una materia existe dos veces (PHP en `src/Domain/StatusCalculator.php` y JS en `public_html/assets/js/statusEngine.js`). Los dos se prueban contra los mismos casos de `tests/fixtures/status-cases.json`: si se cambia una regla, agregar el caso ahí y los dos tests tienen que seguir pasando.

Los tests de API (`tests/Api/`) pegan contra un servidor real con una base migrada y `MOCK_AUTH_ENABLED=true`. Escriben datos del usuario de prueba, así que no van contra producción:

```
MOCK_AUTH_ENABLED=true php -S 127.0.0.1:8001 -t public_html dev-router.php &
API_TEST_URL=http://127.0.0.1:8001 vendor/bin/phpunit --testsuite api
```

GitHub Actions (`.github/workflows/ci.yml`) corre todo esto en cada push a `main`/`dev` y en cada PR, incluidas las migraciones sobre un MySQL vacío.

## Uso de inteligencia artificial

Este proyecto usó fuertemente inteligencia artificial en su desarrollo, con intervención humana también.

## Licencia

UTN-Tracker es software libre bajo la [GNU Affero General Public License v3.0](LICENSE) (AGPL-3.0). Podés usarlo, estudiarlo, modificarlo y redistribuirlo, pero si publicás una versión modificada, incluso como servicio web, tenés que compartir su código fuente bajo la misma licencia.

Copyright © 2025-2026 Federico Scalise Giussani. Como término adicional de la licencia (sección 7b), toda versión derivada tiene que conservar en su interfaz un crédito visible al proyecto original con enlace a este repositorio. El detalle está en [NOTICE](NOTICE).
