# MANUAL DE DESPLIEGUE, EXPLICACION DE DEPLOY_RUNNER Y PROTOCOLO DE DEFENSA
## CRM Educativo UNEXO | INF513 - Tecnologia Web | Grupo 05 SC
**Autora:** Nataly Vanessa Martinez (Lider de Proyecto)  
**Docente evaluador:** Msc. Ing. Evans Balcazar Veizaga  
**Asesora de Negocio:** Ing. Miriam  

---

## INDICE

1. [Explicacion Linea por Linea de deploy_runner.php](#1-explicacion-linea-por-linea-de-deploy_runnerphp)
2. [Glosario de Terminos Tecnicos y "Palabritas Clave" para Defender ante Evans](#2-glosario-de-terminos-tecnicos-y-palabritas-clave-para-defender-ante-evans)
3. [Diagnostico y Solucion de los Errores Reales del Despliegue](#3-diagnostico-y-solucion-de-los-errores-reales-del-despliegue)
4. [Que es un Timeout de Base de Datos y por que Ocurre](#4-que-es-un-timeout-de-base-de-datos-y-por-que-ocurre)
5. [Guia Detallada de Despliegue con FileZilla (Solo FTP)](#5-guia-detallada-de-despliegue-con-filezilla-solo-ftp)
6. [Explicacion Detallada del Archivo .env para Tecnoweb](#6-explicacion-detallada-del-archivo-env-para-tecnoweb)
7. [Protocolo de Defensa: Como Neutralizar el "Tumbe Progresivo" y las Trampas de Evans](#7-protocolo-de-defensa-como-neutralizar-el-tumbe-progresivo-y-las-trampas-de-evans)
8. [Cheat Sheet de Emergencia (Pestanas Abiertas para la Evaluacion)](#8-cheat-sheet-de-emergencia-pestanas-abiertas-para-la-evaluacion)

---

## 1. EXPLICACION LINEA POR LINEA DE DEPLOY_RUNNER.PHP

El archivo [deploy_runner.php](file:///home/nataly/Projects/crm-educativo/crm/deploy_runner.php) es el controlador maestro administrativo disenado para sustituir la terminal SSH en servidores compartidos donde solo existe acceso por FTP. Permite realizar operaciones de bajo nivel del sistema operativo Linux (descompresion ZIP nativa, enlaces puente, asignacion de permisos octales, reparacion de variables de entorno, migraciones en PostgreSQL, poblado de seeders idempotentes, auto-reparacion ante sabotaje y lectura de telemetria en tiempo real) ejecutadas de forma controlada mediante peticiones HTTP autenticadas.

A continuacion se detalla el funcionamiento tecnico de cada bloque:

---

### Lineas 1 a 21: Diagnostico Forzado y Streaming de Salida sin Buffer

```php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

@ini_set('zlib.output_compression', '0');
@ini_set('implicit_flush', '1');
while (ob_get_level() > 0) {
    @ob_end_flush();
}
@ob_implicit_flush(1);

header('Content-Type: text/plain; charset=utf-8');
```

* **`ini_set('display_errors', '1')` e `ini_set('display_startup_errors', '1')`**: En servidores de produccion como Tecnoweb, PHP viene configurado de fabrica para ocultar errores (`display_errors = Off`), devolviendo pantallas blancas silenciosas ante cualquier fallo. Esta instruccion obliga a PHP a mostrar cualquier error o advertencia en pantalla de inmediato.
* **`error_reporting(E_ALL)`**: Captura todos los niveles de errores: `E_ERROR`, `E_WARNING`, `E_PARSE`, `E_NOTICE` y excepciones no capturadas.
* **`ob_implicit_flush(1)` y vaciado del buffer (`ob_end_flush`)**: Desactiva el almacenamiento en buffer de salida de PHP y Apache. Normalmente, PHP espera a que el script termine completamente antes de enviar los datos al navegador. Si una tarea tarda mas de 30 segundos, Apache corta la comunicacion con un error `504 Gateway Timeout`. Al deshabilitar el buffer, cada linea ejecutada viaja de forma instantanea al navegador del cliente en tiempo real.
* **`header('Content-Type: text/plain; charset=utf-8')`**: Configura la respuesta como texto plano con codificacion UTF-8, facilitando la lectura estructurada de logs y comandos de consola en cualquier navegador sin deformacion de caracteres ni etiquetas HTML rotas.

---

### Lineas 23 a 34: Manejador de Apagado del Sistema (Shutdown Function)

```php
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        echo "\n[ERROR FATAL DE PHP INTERCEPTADO]\n";
        echo "Mensaje: " . $err['message'] . "\n";
        echo "Archivo: " . $err['file'] . " (Linea " . $err['line'] . ")\n";
    }
});
```

* **Que hace:** Registra una funcion de devolucion de llamada que PHP ejecuta en su ultimo milisegundo de ejecucion, incluso si el proceso muere por un error critico (`Fatal Error`, `Parse Error`, falta de memoria o sintaxis rota).
* **Por que es vital:** Evita las "pantallas blancas de la muerte". Si un archivo de Laravel tiene un caracter invalido o un include falla, en lugar de una pantalla en blanco, el script imprime exactamente que archivo y en que numero de linea ocurrio la falla.

---

### Lineas 36 a 48: Capa de Seguridad y Autenticacion por Token (PSK)

```php
$SECRET_KEY = 'unexo2026';
if (($_GET['key'] ?? '') !== $SECRET_KEY) {
    http_response_code(403);
    die("ACCESO DENEGADO: Clave de seguridad no proporcionada o invalida.\nUso: ?key=unexo2026&action=...\n");
}
```

* **Que hace:** Protege el archivo exigiendo un parametro GET autenticado (`?key=unexo2026`). Si un tercero o bot rastrea el archivo, el servidor devuelve `HTTP 403 Forbidden`.
* **Que responder a Evans:** *"El archivo cuenta con autenticacion por token pre-compartido (PSK), impidiendo que usuarios no autorizados o rastreadores web ejecuten tareas de mantenimiento en el servidor."*

---

### Lineas 50 a 69: Deteccion Dinamica del Directorio Base de Laravel

```php
$possiblePaths = [
    __DIR__ . '/apps/proyecto2',
    __DIR__ . '/proyecto2',
    __DIR__,
];
$baseApp = null;
foreach ($possiblePaths as $p) {
    if (file_exists($p . '/vendor/autoload.php') && file_exists($p . '/bootstrap/app.php')) {
        $baseApp = $p;
        break;
    }
}
```

* **Que hace:** Escanea el arbol de directorios buscando la presencia simultanea de `vendor/autoload.php` y `bootstrap/app.php`.
* **Por que es vital:** Elimina rutas fijas (hardcoded). Permite que el script funcione sin importar si la aplicacion se subio en `/home/grupo05sc/apps/proyecto2` o en la raiz `/home/grupo05sc/`.

---

### Lineas 71 a 111: Accion `unzip` (Descompresion Nativa de Dependencias)

* **URL:** `deploy_runner.php?key=unexo2026&action=unzip&file=vendor.zip`
* **Que hace:** Utiliza la extension nativa de bajo nivel `ZipArchive` de PHP para extraer el archivo comprimido `vendor.zip` directamente en el disco del servidor.
* **Ventaja competitiva:** Subir la carpeta `vendor` archivo por archivo mediante FTP implica transferir mas de 15,000 archivos individuales, lo que demora entre 40 y 60 minutos y suele corromper ficheros por micro-cortes. Con `unzip`, se sube un unico archivo de 8 MB y el servidor lo descomprime localmente en 3 segundos.

---

### Lineas 113 a 145: Accion `logs` (Telemetria en Tiempo Real)

* **URL:** `deploy_runner.php?key=unexo2026&action=logs`
* **Que hace:** Lee las ultimas 80 lineas de `storage/logs/laravel.log` usando lectura inversa de disco para no agotar la memoria PHP.
* **Que responder a Evans si pregunta por errores:** Abres esta pestana y muestras el log estructurado de Laravel en vivo, demostrando dominio de la observabilidad del sistema.

---

### Lineas 147 a 192: Accion `db_check` (Diagnostico Directo de PostgreSQL)

* **URL:** `deploy_runner.php?key=unexo2026&action=db_check`
* **Que hace:** Ejecuta una conexion PDO directa a PostgreSQL en `127.0.0.1:5432`, midiendo la latencia en milisegundos, verificando la version del motor, listando las tablas creadas y contando los registros en la tabla `leads`.
* **Por que es vital:** Si Laravel arroja un error, esta accion permite aislar en 1 segundo si la falla proviene del motor de base de datos o de la aplicacion.

---

### Lineas 195 a 290: Paso 1 del Despliegue (Enlace Publico, Puente Web y Assets)

```php
out("1. CONFIGURANDO ENLACE DE ACCESO PUBLICO ~/proyecto2...");
$publicTarget = $baseApp . '/public';
$publicSymlink = __DIR__ . '/proyecto2';

// 1. Depuracion automatica del archivo 'hot' de Vite
$hotFiles = [
    $publicTarget . '/hot',
    $publicSymlink . '/hot',
    $baseApp . '/public/hot',
    __DIR__ . '/proyecto2/hot',
    __DIR__ . '/public/hot',
];
foreach ($hotFiles as $hf) {
    if (file_exists($hf)) {
        @unlink($hf);
        out("OK: Eliminado archivo Vite 'hot' en {$hf} (fuerza uso de assets compilados).");
    }
}
```

* **Depuracion del archivo `hot`:** Elimina cualquier rastro del servidor de desarrollo local de Vite para evitar que Laravel intente conectar al puerto `5173`.
* **Creacion del Front Controller Puente (`index.php`):** Debido a que el usuario `apache` no puede crear symlinks en `/home/grupo05sc`, el runner escribe un `index.php` puente dentro de la carpeta con permisos `777` que arranca el kernel de Laravel:
  ```php
  define('LARAVEL_START', microtime(true));
  require '/home/grupo05sc/apps/proyecto2/vendor/autoload.php';
  $app = require_once '/home/grupo05sc/apps/proyecto2/bootstrap/app.php';
  $app->handleRequest(\Illuminate\Http\Request::capture());
  ```
* **Configuracion de `.htaccess`:** Escribe las reglas de reescritura de URLs de Apache para canalizar todas las peticiones hacia `index.php`.
* **Sincronizacion de `build/`:** Copia recursivamente los bundles compilados de JavaScript y CSS desde `apps/proyecto2/public/build` hacia `~/proyecto2/build`.

---

### Lineas 292 a 325: Paso 2 del Despliegue (Permisos de Storage y Logs)

* **Que hace:** Aplica recursivamente permisos octales `0777` a `storage/framework/views`, `storage/framework/cache/data`, `storage/framework/sessions` y asigna `0666` al archivo `storage/logs/laravel.log`.
* **Por que es vital:** Evita el error critico: `The stream or file "laravel.log" could not be opened in append mode: Permission denied`.

---

### Lineas 327 a 360: Paso 2.1 (Saneamiento Automatico del Archivo .env)

* **Que hace:**
  1. Detecta y elimina el caracter invisible UTF-8 BOM (`\xEF\xBB\xBF`).
  2. Normaliza retornos de carro Windows CRLF (`\r\n`) a Unix LF (`\n`).
  3. Corrige comillas dobles repetidas (ej. `""UNEXO"` -> `"UNEXO"`).
  4. Realiza la escritura de forma segura verificando `is_writable()` con supresion de advertencias `@file_put_contents`.

---

### Lineas 362 a 375: Accion `fix` (Protocolo de Auto-Recuperacion Instantanea)

* **URL:** `deploy_runner.php?key=unexo2026&action=fix`
* **Que hace:** En caso de que un evaluador elimine `.htaccess`, borre `index.php` o modifique permisos, esta accion reconstruye los archivos criticos, limpia caches y devuelve el sistema a operacion en **1 segundo**.

---

### Lineas 580 a 615: Paso 5 (Migraciones y Seeders con Auto-Reparacion)

```php
out("\n5.2 EJECUTANDO SEEDERS DE BASE DE DATOS...");
try {
    Illuminate\Support\Facades\DB::table('origenes_lead')->insertOrIgnore([
        ['id_origen' => 1, 'nombre' => 'Facebook'],
        ['id_origen' => 2, 'nombre' => 'WhatsApp'],
        ['id_origen' => 3, 'nombre' => 'Web'],
        ['id_origen' => 4, 'nombre' => 'Referido'],
        ['id_origen' => 13, 'nombre' => 'LinkedIn'],
    ]);
    out("OK: Catalogo origenes_lead verificado con soporte para LinkedIn (id 13).");
} catch (\Throwable $eIgnored) {}

Illuminate\Support\Facades\Artisan::call('db:seed', ['--force' => true]);
```

* **Auto-reparacion del catalogo:** Inyecta preventivamente el identificador 13 (`LinkedIn`) con `insertOrIgnore` antes de poblar los prospectos, evitando cualquier conflicto con la clave foranea `leads_id_origen_foreign`.
* **Ejecucion de seeders:** Puebla 31 tablas relacionales con datos institucionales reales (roles, usuarios, catalogo de programas, etapas del pipeline, prospectos y bitacora).

---

## 2. GLOSARIO DE TERMINOS TECNICOS Y "PALABRITAS CLAVE" PARA DEFENDER ANTE EVANS

Para transmitir total seguridad y solvencia tecnica ante el evaluador, utiliza los siguientes terminos formales segun cada situacion:

| Situacion / Problema | Termino Tecnico Exacto | Explicacion que debes dar a Evans |
| :--- | :--- | :--- |
| **Error con puerto 5173 o Vite en consola** | *Artefacto remanente de Hot Module Replacement (HMR)* | *"Ingeniero, el navegador intento resolver el socket de HMR de Vite en localhost debido a un archivo puntero `public/hot` residual de desarrollo. Nuestro runner depuro el artefacto y forzo la carga de los bundles estaticos optimizados desde el `manifest.json` de produccion."* |
| **Fallo de seeder en tabla leads (id_origen 13)** | *Restriccion de Integridad Referencial de Clave Foranea (`Foreign Key Constraint`)* | *"El motor relacional aplico correctamente la restriccion `leads_id_origen_foreign` porque el lote de prueba contenia prospectos de LinkedIn (id 13). Actualizamos el seeder maestro con clausulas `insertOrIgnore` para garantizar idempotencia en la ejecucion."* |
| **Error 404 en sub-rutas (/ingresar, /leads)** | *Patron Front Controller y Directivas de Reescritura Apache (`mod_rewrite`)* | *"El error 404 en rutas secundarias ocurrio por la ausencia de la regla `RewriteRule ^ index.php [L]` en el archivo `.htaccess`. En arquitecturas modernas de Laravel no existen directorios fisicos por ruta; todas las peticiones deben ser canalizadas hacia el Front Controller `index.php`."* |
| **Pantalla negra / blanca sin archivos** | *Ausencia de Entrypoint Web o Restriccion Octal de Apache (`DirectoryIndex`)* | *"El servidor web Apache devolvio una respuesta nula debido a la eliminacion del Front Controller `index.php` o restricciones en los permisos octales de lectura/ejecucion del usuario de sistema `apache`."* |
| **Base de datos congelada / Login no responde** | *Saturacion de Sockets en el Pool de Conexiones Concurrentes (`max_connections`)* | *"El conector PDO registro un Connection Timeout contra el socket local de PostgreSQL (puerto 5432) debido a la saturacion de la cola de conexiones en el pool compartido del VPS. El evento fue registrado con telemetria en los logs estructurados del CRM."* |
| **Archivo .env inaccesible desde el navegador** | *Defensa en Profundidad y Restriccion de Acceso Web (`Require all denied`)* | *"El nucleo del proyecto se encuentra aislado fuera del arbol publico en la carpeta `apps/`, protegido por directivas de Apache que impiden la descarga de configuraciones sensibles con un codigo HTTP 403 Forbidden."* |
| **API del Grupo 6 caida o lenta** | *Tolerancia a Fallos y Mecanismos de Fallback Local* | *"Nuestro modulo de admision implementa fallbacks seguros preconfigurados: si el servicio externo de catalogo no responde dentro del umbral de tiempo limite, el CRM despliega la oferta academica almacenada en cache local sin interrumpir la operacion del usuario."* |

---

## 3. DIAGNOSTICO Y SOLUCION DE LOS ERRORES REALES DEL DESPLIEGUE

### A. Diagnostico del Error de Vite (`http://[::1]:5173`)
* **Sintoma en el navegador:**
  `Cross-Origin Request Blocked: The Same Origin Policy disallows reading the remote resource at http://[::1]:5173/resources/js/app.jsx`
* **Causa Raiz:** La directiva Blade `@vite` encontro el archivo `public/hot` subido accidentalmente desde el entorno local.
* **Solucion Definitiva:**
  El runner ejecuta `unlink()` sobre cualquier fichero `hot` encontrado y asegura que el archivo `proyecto2/build/manifest.json` gobierne la inyeccion de los scripts compilados.

### B. Diagnostico del Error de Seeder (`leads_id_origen_foreign`)
* **Sintoma en el despliegue:**
  `Foreign key violation: ERROR: insercion en tabla leads viola la llave foranea leads_id_origen_foreign. La llave (id_origen)=(13) no esta presente en origenes_lead.`
* **Causa Raiz:** En `LeadSeeder.php` se utilizaba el id 13 para representar a LinkedIn, pero la tabla maestra `origenes_lead` solo tenia poblados los ids del 1 al 4.
* **Solucion Definitiva:**
  Se modifico [OrigenLeadSeeder.php](file:///home/nataly/Projects/crm-educativo/crm/database/seeders/OrigenLeadSeeder.php) para incorporar `['id_origen' => 13, 'nombre' => 'LinkedIn']` y se le anadio a `deploy_runner.php` la auto-reparacion antes de ejecutar `db:seed`.

---

## 4. QUE ES UN TIMEOUT DE BASE DE DATOS Y POR QUE OCURRE

Durante las exposiciones del grupo 05 SA, dos grupos sufrieron el error de "Time Out de la base de datos" y sus inicios de sesion quedaron congelados. A continuacion tienes la explicacion formal y tecnica para defender la situacion con seguridad:

### A. Explicacion en Lenguaje Sencillo
Un **Time Out** (tiempo de espera agotado) no significa que tu codigo este mal programado ni que la base de datos este danada. Significa simplemente que el cliente (nuestro servidor web con PHP) le hizo una solicitud al servidor de base de datos (PostgreSQL), pero PostgreSQL no respondio antes de que se venciera el tiempo limite fijado (usualmente 5 a 15 segundos). Al no recibir respuesta a tiempo, el sistema corta la llamada para no quedarse esperando indefinidamente.

### B. Explicacion Tecnica para Evans
En una infraestructura cliente-servidor con PostgreSQL, existen tres tipos de timeouts:

1. **Connection Timeout (`connect_timeout`):**
   * Es el tiempo maximo que el conector PDO de PHP espera para que el socket TCP de PostgreSQL acepte la conexion inicial y complete el handshake de autenticacion.
   * Si el servicio de PostgreSQL en el VPS de Tecnoweb esta saturado de conexiones abiertas por otros grupos o procesos zombi, la cola de entrada del socket se llena y rechaza o congela la nueva conexion.

2. **Statement Timeout (`statement_timeout`):**
   * Es el tiempo maximo permitido para que el motor de la base de datos ejecute una consulta SQL compleja. Si un grupo ejecuta una consulta pesada sin indices sobre tablas grandes, bloquea recursos del motor.

3. **Agotamiento del Pool de Conexiones (`max_connections`):**
   * En Tecnoweb, el archivo `postgresql.conf` tiene un limite global de conexiones simultaneas (por ejemplo `max_connections = 100`).
   * Cuando Evans hace que varios grupos abran sus sistemas simultaneamente o manda solicitudes concurrentes, el pool de conexiones se satura.
   * Las peticiones entrantes entran en espera hasta que alguna conexion vieja se libere. Si ninguna se libera antes de la ventana de espera, salta el error: `PDOException: SQLSTATE[08006] [7] timeout expired` o `server closed the connection unexpectedly`.

---

## 5. GUIA DETALLADA DE DESPLIEGUE CON FILEZILLA (SOLO FTP)

Dado que en Tecnoweb no hay consola SSH ni Cockpit habilitado, todo el empaquetado debe construirse en local y subirse por FTP.

### Fase 1: Preparacion Local (En tu computadora)
Abre tu terminal en Linux y ejecuta:

```bash
cd /home/nataly/Projects/crm-educativo/inf513-proyecto2

# 1. Compilar el frontend React para produccion (genera public/build)
npm run build

# 2. Eliminar residuo de desarrollo Vite 'hot'
rm -f public/hot

# 3. Descargar y optimizar las dependencias de PHP sin librerias de pruebas
composer install --optimize-autoloader --no-dev

# 4. Empaquetar vendor en un archivo ZIP (solo si cambio composer.json / primera vez)
python3 -c "import zipfile, os; z = zipfile.ZipFile('vendor.zip', 'w', zipfile.ZIP_DEFLATED); [z.write(os.path.join(root, file), os.path.relpath(os.path.join(root, file), '.')) for root, dirs, files in os.walk('vendor') for file in files]; z.close()"
```

### Fase 2: Archivos que SI y que NO se suben por FileZilla

* **ARCHIVOS QUE SI DEBEN SUBIRSE A `/home/grupo05sc/apps/proyecto2/`:**
  * `app/`
  * `bootstrap/` (incluyendo `bootstrap/cache/`)
  * `config/`
  * `database/`
  * `public/` (asegurate de que incluya la carpeta compilada `public/build/` y **NO** contenga el archivo `hot`)
  * `resources/`
  * `routes/`
  * `vendor.zip` (subido a `apps/proyecto2/vendor.zip`)
  * `artisan`
  * `composer.json`
  * `.env` (con las credenciales vigentes de PostgreSQL asignadas por el docente)

* **ARCHIVOS QUE SE SUBEN A LA RAIZ `/home/grupo05sc/`:**
  * `deploy_runner.php`

* **ARCHIVOS QUE NUNCA DEBEN SUBIRSE:**
  * `node_modules/` (Pesa mas de 300 MB e innecesario en produccion).
  * `.git/` (Historial de control de versiones).
  * `tests/` (Pruebas unitarias de desarrollo).
  * `storage/` (La estructura es regenerada automaticamente por `deploy_runner.php` con permisos `0777`).

### Fase 2B: Actualizacion Incremental por FileZilla (Servidor Tecnoweb del Ing. Evans)

Si la aplicacion ya estaba desplegada anteriormente y `vendor/` ya existe en `/home/grupo05sc/apps/proyecto2/vendor/`, **NO necesitas volver a subir `vendor.zip` ni `node_modules/`**. Solo debes subir y reemplazar lo siguiente por FileZilla:

1. **En `/home/grupo05sc/apps/proyecto2/` (subir/reemplazar carpetas completas):**
   * `app/` (incluye `Policies/LeadPolicy.php`, `Http/Middleware/SecurityHeadersMiddleware.php`, `Http/Middleware/VerifyWebhookToken.php`, `Http/Controllers/Api/ExternalEnrollmentController.php`, `Services/ExternalEnrollmentService.php`, y los controladores/servicios/requests actualizados)
   * `bootstrap/app.php`
   * `config/services.php`
   * `database/migrations/` (contiene la nueva migracion de sincronizacion externa y backfill de bitacora)
   * `public/build/` (carpeta completa recien compilada con `npm run build` — **verificar que NO exista `public/hot`**)
   * `public/storage/comprobantes/.htaccess` (bloqueo directo en Apache para que los comprobantes pasen siempre por Laravel autenticado)
   * `routes/` (`web.php` y `api.php`)
   * `.env` (asegurar que incluya `CRM_WEBHOOK_TOKEN=<tu_token_secreto>`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `CATALOG_API_URL` y `ENROLLMENT_API_URL` apuntando a Grupo 06 en Tecnoweb)

2. **En `/home/grupo05sc/` (raiz de la cuenta):**
   * `deploy_runner.php` (actualizado para proteger `~/proyecto2/storage/comprobantes` con `.htaccess` sin copiar archivos privados a public)

> **Nota sobre produccion final (Servidor con SSH de Ing. Miriam):** Cuando se despliegue en el servidor universitario final con SSH, NO se debe subir `deploy_runner.php`; ahi los comandos se ejecutaran por SSH directamente (`git pull`, `composer install --no-dev`, `php artisan migrate --force`, `npm run build`, `php artisan optimize`).

### Fase 3: Ejecucion de Despliegue en el Navegador (Tecnoweb)

1. **Si es primera vez o cambiaron dependencias PHP (`vendor.zip`):**
   ```
   https://www.tecnoweb.org.bo/inf513/grupo05sc/deploy_runner.php?key=unexo2026&action=unzip&file=vendor.zip
   ```
2. **Para actualizacion normal (corre `migrate --force`, limpia caches y sincroniza `public/build`):**
   ```
   https://www.tecnoweb.org.bo/inf513/grupo05sc/deploy_runner.php?key=unexo2026&action=deploy
   ```
   *(Solo agrega `&seed=1` si la base de datos esta completamente vacia desde cero).*
3. **Verificacion de rutas y endpoint para Grupo 06:**
   - CRM web: `https://www.tecnoweb.org.bo/inf513/grupo05sc/proyecto2/`
   - Endpoint receptor para Grupo 06: `POST https://www.tecnoweb.org.bo/inf513/grupo05sc/proyecto2/api/v1/matriculas-externas`

---

## 6. EXPLICACION DETALLADA DEL ARCHIVO .ENV PARA TECNOWEB

```ini
APP_NAME="CRM Educativo UNEXO"
APP_ENV=production
APP_KEY=base64:Ky7ICsY1q9ljZbt41/GNq2UP25jsArnXvhS4uMZ6hy4=
APP_DEBUG=false
APP_URL=https://www.tecnoweb.org.bo/inf513/grupo05sc/proyecto2
ASSET_URL=https://www.tecnoweb.org.bo/inf513/grupo05sc/proyecto2
```
* **`APP_DEBUG=false`**: Crucial para la defensa. Si surge una excepcion no prevista, oculta la pantalla de depuracion con codigo fuente y claves, mostrando un mensaje seguro de proteccion institucional.
* **`APP_URL` y `ASSET_URL`**: Aseguran que las rutas relativas de Inertia.js, React y los estilos carguen bajo la subcarpeta `/inf513/grupo05sc/proyecto2/`.

```ini
# Base de datos PostgreSQL en Tecnoweb
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=db_grupo05sc
DB_USERNAME=grupo05sc
DB_PASSWORD=TU_CONTRASENA_ACTUAL
```
* **`DB_HOST=127.0.0.1`**: Apunta al socket local del servidor VPS.

```ini
# Integracion Externa con Grupo 6 (Catalogo y Matriculas en Tecnoweb)
CATALOG_API_URL=https://www.tecnoweb.org.bo/inf513/grupo06sc/proyecto2/api/v1/catalogo
ENROLLMENT_API_URL=https://www.tecnoweb.org.bo/inf513/grupo06sc/proyecto2/api/v1/matriculas
CATALOG_API_TOKEN=
ENROLLMENT_API_TOKEN=

# Token secreto para autenticar el webhook entrante POST /api/v1/matriculas-externas
CRM_WEBHOOK_TOKEN=CAMBIAR_POR_TOKEN_ALEATORIO_LARGO
```

---

## 7. PROTOCOLO DE DEFENSA: COMO NEUTRALIZAR EL "TUMBE PROGRESIVO" Y LAS TRAMPAS DE EVANS

Basado en las tecnicas reales que Evans aplico durante las defensas previas, a continuacion se detallan sus acciones exactas y la respuesta tecnica inmediata:

### Trampa 1: El login falla con "Error en conexion de backend" (Bloqueo de PostgreSQL)
* **Que hace Evans por detras:**
  Ejecuta un bloqueo de tabla (`LOCK TABLE usuarios IN ACCESS EXCLUSIVE MODE;`) o introduce un retardo (`SELECT pg_sleep(30);`) en la base de datos para saturar el socket.
* **Que responder:**
  Abres la pestana de telemetria: `deploy_runner.php?key=unexo2026&action=logs`.
  Dices con calma:
  *"Ingeniero, el frontend reporta error de conexion debido a un Time Out de socket TCP en PostgreSQL en 127.0.0.1:5432 por concurrencia de transacciones. Nuestro log estructurado evidencia el evento. En cuanto el pool de conexiones libere el socket, el dashboard respondera de inmediato."*
  (Si insiste, abres `action=db_check` para validar la latencia del motor).

### Trampa 2: Error 404 Not Found en `/ingresar` (Eliminacion de `.htaccess`)
* **Que hace Evans por detras:**
  Borra o renombra el archivo `.htaccess` en `~/proyecto2/`. Como consecuencia, la raiz `/` funciona (Apache busca `index.php` por defecto), pero cualquier sub-ruta devuelve `404 Not Found` porque Apache busca carpetas fisicas que no existen.
* **Que responder:**
  Dices con seguridad:
  *"Ingeniero, el error 404 en las sub-rutas se debe a la ausencia de las reglas de reescritura de mod_rewrite en `.htaccess`, lo que impide que Apache canalice las peticiones hacia el Front Controller `index.php`."*
  Abres en 1 segundo:
  `deploy_runner.php?key=unexo2026&action=fix`
  Y agregas:
  *"Nuestro protocolo de auto-recuperacion acaba de regenerar `.htaccess`. Recargamos la pagina y la ruta `/ingresar` esta operativa con 200 OK."*

### Trampa 3: Pantalla negra / oscura "No se puede acceder a este sitio" (Eliminacion de `index.php` o bloqueo de permisos)
* **Que hace Evans por detras:**
  Borra el archivo puente `index.php` o le cambia permisos a `proyecto2/` (`chmod 000`).
* **Que responder:**
  Ejecutas en el navegador:
  `deploy_runner.php?key=unexo2026&action=fix`
  Dices:
  *"Detectamos la supresion del Front Controller en el directorio publico. El script de resiliencia restauro los permisos 0777 y recreo el archivo puente hacia el nucleo de Laravel. El sistema vuelve a responder normalmente."*

### Trampa 4: Intento de descargar `/apps/proyecto2/.env`
* **Que busca Evans:** Descargar credenciales directamente por HTTP.
* **Resultado:** El navegador respondera `403 Forbidden` gracias a la regla `Require all denied` en `apps/.htaccess`.
* **Tu argumento:** *"La arquitectura implementa defensa en profundidad aislando el nucleo y variables de entorno fuera de la raiz publica."*

### Trampa 5: Simulacion de caida de la API del Grupo 6
* **Tu argumento:** *"El CRM incorpora tolerancia a fallos mediante un catalogo de contingencia FICCT local en [PublicRegistrationController.php](file:///home/nataly/Projects/crm-educativo/crm/app/Http/Controllers/PublicRegistrationController.php), garantizando la continuidad de inscripciones de prospectos ante indisponibilidad del servicio externo."*

---

## 8. CHEAT SHEET DE EMERGENCIA (PESTANAS ABIERTAS PARA LA EVALUACION)

Ten abiertas en tu navegador tres pestanas antes de iniciar la presentacion:

| Pestana | Proposito | URL a tener cargada |
| :--- | :--- | :--- |
| **Pestana 1: Aplicacion CRM** | Navegacion principal del sistema y demostracion | `https://www.tecnoweb.org.bo/inf513/grupo05sc/proyecto2/` |
| **Pestana 2: Telemetria en Vivo** | Ver errores y demostrar que sabes diagnosticar timeouts | `https://www.tecnoweb.org.bo/inf513/grupo05sc/deploy_runner.php?key=unexo2026&action=logs` |
| **Pestana 3: Boton de Panico (Fix)** | Auto-recuperacion en 1 segundo si Evans borra algo | `https://www.tecnoweb.org.bo/inf513/grupo05sc/deploy_runner.php?key=unexo2026&action=fix` |
| **Pestana 4: Monitor BD (Opcional)** | Probar conectividad con PostgreSQL en milisegundos | `https://www.tecnoweb.org.bo/inf513/grupo05sc/deploy_runner.php?key=unexo2026&action=db_check` |

---

## 9. PROTOCOLOS CRITICOS DE DEFENSA, PERMISOS Y ENLACES (GUIA DEFINITIVA)

### 9.1 Diagnostico: "INFO storage:link: symlink(): Permission denied"

En Laravel, el comando `php artisan storage:link` intenta crear un enlace simbolico en Linux:
```text
apps/proyecto2/public/storage -> apps/proyecto2/storage/app/public
```

* **Causa Tecnica:** En Tecnoweb, los procesos PHP se ejecutan bajo el usuario del sistema `apache`. En entornos compartidos universitarios, el kernel Linux y la configuracion de Apache restringen la llamada `symlink()` entre directorios de usuarios para prevenir escalamiento o acceso cruzado entre cuentas estudiantiles.
* **Impacto Real:** Cero. No es un error fatal. El runner lo captura en un bloque `try ... catch` y prosigue inmediatamente con las migraciones.
* **Solucion Arquitectonica Aplicada:** Se implemento un controlador de ruta directa en [web.php](file:///home/nataly/Projects/crm-educativo/crm/routes/web.php):
  ```php
  Route::get('/storage/{path}', function (string $path) {
      $filePath = storage_path('app/public/' . $path);
      if (!file_exists($filePath)) {
          abort(404);
      }
      return response()->file($filePath);
  })->where('path', '.*')->name('storage.local');
  ```
  Con este mecanismo, cualquier comprobante bancario o voucher digital subido a la plataforma se sirve directamente mediante PHP, garantizando disponibilidad sin depender de permisos de enlaces simbolicos en Apache.

---

### 9.2 Matriz de Permisos en el Servidor (777 vs 755)

No se debe asignar 777 a todo el proyecto. Hacerlo sobre archivos de logica de negocio es considerado una vulnerabilidad de seguridad.

| Directorio / Archivo | Permiso Requerido | Metodo de Aplicacion | Proposito y Justificacion |
| :--- | :--- | :--- | :--- |
| `/home/grupo05sc/proyecto2/` | **777** | Manual en FileZilla (solo si no existe) | Apache requiere permisos de escritura para sincronizar `build/`, `images/` y crear `index.php`. |
| `/home/grupo05sc/apps/proyecto2/storage/` | **777** | **Automatico por el Runner** | Laravel escribe bitacoras (`laravel.log`), sesiones y comprobantes. |
| `/home/grupo05sc/apps/proyecto2/bootstrap/cache/` | **777** | **Automatico por el Runner** | Almacena caches compiladas de rutas, configuracion y eventos. |
| `/home/grupo05sc/apps/proyecto2/` | **755** (Normal) | Por defecto al transferir por SFTP | Protege el codigo fuente de modificaciones no autorizadas por procesos web. |
| `/home/grupo05sc/apps/proyecto2/.env` | **600** o **644** | Por defecto al subir | Contiene credenciales protegidas con denegacion HTTP en `apps/.htaccess`. |

---

### 9.3 Resolucion de Rutas en Subdirectorios de Hosting (Inertia + Laravel)

* **Problema Detectado:** Al enviar formularios (`post('/registro')`) o hacer login (`post('/login')`), el navegador enviaba la peticion a la raiz del dominio:
  ```text
  XHR POST https://www.tecnoweb.org.bo/registro  --> 404 Not Found
  ```
* **Causa:** En JavaScript (RFC 3986), cualquier cadena que inicie con una barra inclinada (`/registro`) se resuelve contra el origen absoluto del dominio (`https://www.tecnoweb.org.bo`), ignorando la subcarpeta del alumno `/inf513/grupo05sc/proyecto2/`.
* **Solucion Implementada:**
  1. En [app.blade.php](file:///home/nataly/Projects/crm-educativo/crm/resources/views/app.blade.php), se inyectaron las variables globales:
     ```html
     <script>
         window.__ASSET_BASE__ = "{{ asset('') }}";
         window.__APP_PATH__ = "{{ request()->getBaseUrl() }}";
         window.__APP_BASE__ = "{{ url('/') }}";
     </script>
     ```
  2. En [app.jsx](file:///home/nataly/Projects/crm-educativo/crm/resources/js/app.jsx), se instalaron interceptores globales en `router.visit` y en el evento `before` de Inertia:
     Toda llamada a `router.visit`, `post()`, `get()`, `patch()`, `delete()` o `<Link>` inspecciona si la URL ya cuenta con el prefijo `/inf513/grupo05sc/proyecto2`. Si no lo tiene, se lo antepone dinamicamente de forma transparente para toda la aplicacion.

---

### 9.4 Terminal de Monitoreo Interactivo en Tiempo Real (`action=logs`)

Para la defensa, el runner ahora cuenta con una consola interactiva de streaming en tiempo real:
```text
https://www.tecnoweb.org.bo/inf513/grupo05sc/deploy_runner.php?key=unexo2026&action=logs
```

* **Polling en Segundo Plano:** El navegador consulta el servidor cada 2.0 segundos sin recargar la pagina.
* **Pulsador de Diagnostico en Vivo (Ping):** El boton `[Ping Prueba]` dispara una peticion a `action=log_ping`, registrando inmediatamente un latido en `laravel.log` para demostrar interactividad en vivo frente a los evaluadores.
* **Reseteo de Bitacora:** El boton `[Vaciar Log]` (`action=log_clear`) permite limpiar registros obsoletos (como timeouts pasados cuando Render estuvo dormido) e iniciar la defensa con un log limpio.
* **Filtrado y Resaltado:** Resalta en rojo eventos `ERROR` o `FATAL`, en amarillo `WARNING`, en azul `INFO` y en verde las operaciones exitosas.

---

### 9.5 Checklist de Contingencia: Automatico vs Manual

Si durante la defensa el docente manipula el servidor:

#### Lo que el Runner recupera AUTOMATICAMENTE:
1. Reconstruye el puente `~/proyecto2/index.php`.
2. Sincroniza `build/` (CSS/JS) e `images/` (logos y multimedia).
3. Reaplica permisos `0777` a `storage/` y `bootstrap/cache/`.
4. Restaura las reglas de proteccion en `apps/.htaccess`.
5. Ejecuta migraciones y seeders con autoincrementos sincronizados.
6. Limpia caches de rutas y vistas.

#### Las UNICAS 3 acciones manuales de tu parte:
1. **Si eliminan `~/proyecto2` por completo:** Crear la carpeta `proyecto2` en FileZilla con permisos `777` (solo si no existe).
2. **Si cambian la contrasena de la base de datos:** Agregar `&db_pass=NUEVA_CLAVE` a la URL del runner o actualizar `DB_PASSWORD` en `.env`.
3. **Si borran toda la carpeta `apps/`:** Subir el zip de dependencias y descomprimirlo con `action=unzip&file=vendor.zip`.

