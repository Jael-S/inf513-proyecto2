# Plan de Correcciones y Decisiones Tecnicas para Pase a Produccion
## CRM Educativo UNEXO - FICCT UAGRM

Documento de analisis tecnico, arquitectura de integracion con Grupo 06, diseno de nuevas vistas/filtros y auditoria de seguridad previa al despliegue en el servidor universitario.

---

## 1. Sincronizacion Bidireccional con Grupo 06 y Vista de Alumnos Convertidos

### 1.1 Contexto del Problema
Actualmente la comunicacion funciona en una sola direccion:
- Nuestro CRM (`grupo05sc`) consulta `GET /api/v1/catalogo` de Grupo 06.
- Nuestro CRM envia matriculas a `POST /api/v1/matriculas` de Grupo 06 cuando un Administrador aprueba un pago.

El nuevo requerimiento de la Ing. Miriam indica que Grupo 06 tambien podra matricular estudiantes directamente desde su propia plataforma academica, y la lista de alumnos matriculados/convertidos de nuestro CRM debe mantenerse actualizada con esos registros.

### 1.2 Respuesta Tecnica: Como Resolverlo
**Si, nuestro CRM debe exponer un endpoint POST** (patron Webhook / Notificacion de Eventos) para que Grupo 06 nos envie la informacion en el instante en que matriculen a un estudiante desde su plataforma.

Adicionalmente, si Grupo 06 expone un endpoint `GET` de sus matriculas, podemos agregar un boton de sincronizacion manual en nuestra vista como respaldo.

#### Mecanismo Principal: Endpoint Receptor en nuestro CRM (`POST /api/v1/matriculas-externas`)
- **Ubicacion**: `routes/api.php` (actualmente solo tiene rutas de `lookups` y una ruta `/user` con `auth:sanctum`).
- **Seguridad del endpoint**: Protegido obligatoriamente mediante un token secreto compartido en cabecera HTTP (`Authorization: Bearer <token>` o `X-CRM-Webhook-Token`), validado con `hash_equals`, mas control de `throttle` (rate limiting). Nunca dejar un POST de matricula abierto sin autenticacion en produccion.
- **Nota sobre atributos faltantes**: Cuando Grupo 06 matricula en su plataforma, ellos ya requieren `documento` (CI), nombre, apellidos, correo, telefono y el curso/cohorte/grupo (segun su contrato en `API_CRM.md`). En nuestra tabla `leads` ([2026_09_28_190000_create_leads_table.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/database/migrations/2026_09_28_190000_create_leads_table.php)), `ci`, `correo`, `fecha_nacimiento` y `ciudad` son `nullable`, por lo que nuestro receptor puede aceptar cualquier dato disponible sin fallar si falta fecha de nacimiento o ciudad.

#### Logica de Conciliacion al Recibir el POST de Grupo 06
1. **Evitar bucle infinito**: Si el `crm_lead_id` enviado ya pertenece a una matricula que salio originalmente de nuestro CRM (`LEAD-<id>-<interes>`), actualizar estado si corresponde (ej. anulada/retirada) o responder `200 OK` sin duplicar.
2. **Buscar Lead existente**: Buscar en `leads` por `ci` (limpiando caracteres no numericos), o por `correo`, o por `telefono`.
3. **Si el Lead YA existe en el CRM**:
   - Completar unicamente los campos que esten vacios en el CRM (`ci`, `nombre_completo`, `correo`, `telefono`, `ciudad`, `fecha_nacimiento`).
   - Buscar o crear el registro en `lead_interes` segun `tipo` (`PROGRAMA` con `id_version_externo = cohorte_id`, o `MODULO` con `id_modulo_externo = grupo_id`) y marcar su estado como `MATRICULADO`.
   - Mover el `lead` a la etapa **5 (`Convertido`)** si estaba en una etapa previa (1 a 4).
   - Registrar el evento en `bitacora` indicando que fue matriculado directamente desde la plataforma de Grupo 06.
4. **Si el Lead NO existe en el CRM** (se matriculo directo alla sin pasar por nuestra Landing):
   - Crear un nuevo `Lead` con:
     - `id_origen`: un canal especifico `"Sistema Academico (Grupo 06)"` (o `"Matricula Directa Grupo 06"`).
     - `id_etapa`: `5` (`Convertido`).
     - `id_vendedor`: `null` (o asignado a usuario de sistema).
     - `created_by`: usuario de sistema/admin.
   - Crear su `LeadInteres` con estado `MATRICULADO` y `nombre_snapshot`.
   - Registrar metadata de la matricula externa (para idempotencia mediante `external_matricula_id` y trazabilidad de origen `CRM` vs `EXTERNO_GRUPO06`).
   - Registrar el evento en `bitacora`.

### 1.3 Nueva Vista Separada: Alumnos Convertidos / Matriculados
El tablero Kanban (`/pipeline`) esta pensado para gestionar oportunidades activas. Mezclar ahi historicos externos o decenas de matriculados satura la columna 5.

**Propuesta de nueva pagina dedicada**: `/alumnos` (o `/leads/convertidos`) - **"Alumnos Convertidos"**, ubicada en el menu lateral.
- **Columnas sugeridas**:
  - Alumno (Nombre completo, CI, correo, telefono)
  - Programa / Modulo matriculado (`lead_interes` con estado `MATRICULADO`)
  - Origen de Matricula (etiqueta diferenciadora: `CRM UNEXO` vs `Directo Grupo 06`)
  - Asesor responsable (o `Matricula Directa Externa` si vino directo de Grupo 06)
  - Estado de matricula / Fecha de conversion
  - Acciones: Ver ficha del lead, y si la API de Grupo 06 ofrece `GET`, boton `"Sincronizar con Grupo 06"`.
- **Filtros**: Buscador por nombre/CI/correo, filtro por Programa/Modulo, filtro por Origen de Matricula (`Todos`, `CRM`, `Grupo 06`), filtro por rango de fechas.

### 1.4 Mensaje Sugerido para Responder a Grupo 06
Texto listo para enviar por WhatsApp:

> Hola chicos, ya analizamos lo que pidio la Ing. Miriam. Tienen razon: nuestro formulario web solo capta prospectos (leads) en etapa inicial, no matricula directo.
>
> Para que nuestra lista de alumnos convertidos/matriculados se actualice automaticamente cuando ustedes matriculen un estudiante directo en su plataforma, vamos a habilitar un endpoint **POST** en nuestro CRM:
> `POST https://www.tecnoweb.org.bo/inf513/grupo05sc/proyecto2/api/v1/matriculas-externas`
> (con un header `Authorization: Bearer <TOKEN_COMPARTIDO>` por seguridad).
>
> Cuando ustedes hagan una matricula nueva (o cambien su estado a anulada/retirada) en su sistema y no venga de un `crm_lead_id` nuestro, solo tendrian que disparar ese POST enviando un JSON con:
> - `matricula_id` (su ID interno)
> - `estado` (`activa`, `anulada`, `retirada`)
> - `documento` (CI)
> - `name`, `apellidos`, `email`, `telefono`
> - `tipo` (`"cohorte"` o `"grupo"`)
> - `cohorte_id` o `grupo_id`
> - `nombre_oferta` (nombre del programa o modulo)
> - `fecha_matricula`
>
> Asi nosotros buscamos al estudiante por CI/correo/telefono: si ya era un lead nuestro lo pasamos a Convertido y completamos sus datos faltantes, y si no existia lo registramos como alumno matriculado desde Grupo 06.
>
> Ademas, si ustedes pudieran habilitarnos un `GET /api/v1/matriculas` (con el mismo token) nos serviria mucho para tener un boton de "Refrescar lista" por si alguna peticion falla por red en Tecnoweb. Avisennos si les parece bien este formato para implementarlo ambos lados.

### 1.5 Decisiones Confirmadas (Seccion 1)
1. **Esquema de sincronizacion**: Confirmado envio de propuesta al Grupo 06 para Webhook `POST /api/v1/matriculas-externas` con Bearer Token (`GET` opcional de respaldo si lo habilitan).
2. **Token de autenticacion entre ambos grupos**:
   - Actualmente **no** hay token configurado en `EnrollmentService.php` ni en `config/services.php` porque, segun `API_CRM.md`, Grupo 06 tenia la API abierta (`CRM_API_REQUIERE_TOKEN=false`).
   - **Para produccion**:
     - Nuestro CRM generara su propio token secreto (`CRM_WEBHOOK_TOKEN` en `.env`) para entregarselo a Grupo 06 y proteger `POST /api/v1/matriculas-externas`.
     - Nuestro cliente saliente (`EnrollmentService` y `CatalogService`) agregara soporte para enviar `Authorization: Bearer <ENROLLMENT_API_TOKEN>` en caso de que Grupo 06 active `CRM_API_REQUIERE_TOKEN=true` en el servidor universitario.
3. **Comportamiento del Kanban (`/pipeline`)**: Se mantiene la estructura actual del Kanban, aplicando un **limite de 20 tarjetas (las mas recientes)** en la columna **Convertido (Etapa 5)**, con acceso directo a la nueva pestana/vista completa de Convertidos (`/alumnos`) para el historial restante.
4. **Advertencia de red**: Tener presente el manejo de NAT Loopback si ambos sistemas conviven en el mismo servidor, y definir reglas claras si el servidor universitario de la Ing. Miriam los aloja en subdominios/puertos distintos.

---

## 2. Filtro por Programa o Modulo Interesado en Bolsa Comun y Listado General

### 2.1 Situacion Actual Verificada en Codigo
- En [LeadController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/LeadController.php) (`index` y `pool`) y [LeadService.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Services/LeadService.php) (`listar` y `listarBolsaComun`):
  - `/leads/bolsa-comun` ([Pool.jsx](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/resources/js/Pages/Leads/Pool.jsx)) solo permite filtrar por `search` e `id_origen`. No carga ni muestra `intereses` en la tabla.
  - `/leads` ([Index.jsx](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/resources/js/Pages/Leads/Index.jsx)) solo permite filtrar por `search`, `id_etapa`, `id_origen` e `id_vendedor`. Tampoco carga ni muestra `intereses` en la tabla.
  - `/pipeline` ([PipelineService.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Services/PipelineService.php)) si carga `intereses`, pero no tiene filtro por programa o modulo.

### 2.2 Solucion Recomendada (Mismas Vistas, Sin Duplicar Paginas)
**No es necesario crear una vista nueva separada** para esto. El filtro y la visibilidad deben integrarse directamente en las vistas existentes:
1. **Bolsa Comun (`/leads/bolsa-comun`)**:
   - Agregar filtro `<select>` de **Programa / Modulo de interes** (incluyendo opcion `"Sin programa asignado"` si existieran leads antiguos sin interes).
   - Agregar columna en la tabla mostrando el programa o modulo de interes del prospecto (chips si tiene mas de uno).
   - Mostrar un resumen o insignia dinamica con la cantidad exacta de prospectos resultantes (ej. `"14 prospectos interesados en este programa"`).
2. **Listado General / Mis Prospectos (`/leads`)**:
   - Agregar el mismo filtro de **Programa / Modulo de interes** para Administrador, Coordinador y Vendedor.
   - Agregar la columna **Programa / Modulo de interes** en la tabla y mostrar el conteo total filtrado (`leads.total`) de manera destacada.
3. **Opcional en Tablero Pipeline (`/pipeline`)**:
   - Agregar el mismo filtro por programa/modulo en la barra superior del Kanban para filtrar las tarjetas por oferta academica.

### 2.3 Decisiones Confirmadas (Seccion 2)
1. **Implementacion prioritaria**: Agregar primero el filtro por programa/modulo + columna de interes + conteo en **Bolsa Comun** (`/leads/bolsa-comun`) y **Mis Prospectos** (`/leads`).
2. **Fuente de opciones del filtro**: Se usara el esquema hibrido (`lead_interes` agrupado con conteos + catalogo vigente) para incluir ofertas en vivo e historicas sin depender de latencia externa.
3. **Kanban en espera**: Agregar el filtro de programa en `/pipeline` queda pendiente hasta revisar primero como funciona en Bolsa Comun y Mis Prospectos.

---

## 3. Vista Separada para Leads Perdidos (Bajas)

### 3.1 Situacion Actual Verificada en Codigo
- En [MotivoPerdidaController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/MotivoPerdidaController.php) y [MotivosPerdida/Index.jsx](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/resources/js/Pages/MotivosPerdida/Index.jsx), `/motivos-perdida` solo administra el catalogo de motivos (CRUD) y muestra un numero con el conteo de leads (`leads_count`), pero no permite ver que prospectos son ni leer los comentarios de perdida.
- Ademas, en `LeadController::globalSearch` ([LeadController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/LeadController.php) linea 322), existe un enlace `"Catalogo de Bajas (Motivos de Perdida)"` apuntando a `/pipeline?etapa=6`, pero `PipelineController::board` ignora el parametro `etapa`.

### 3.2 Solucion Recomendada: Vista Separada `/leads/perdidos`
Crear una pagina dedicada **"Leads Perdidos"** en `/leads/perdidos` (similar en estructura tabular a la nueva vista de Alumnos Convertidos):
- **Ubicacion en navegacion**: En [AppLayout.jsx](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/resources/js/Layouts/AppLayout.jsx), dentro del grupo `MOTIVOS DE PERDIDA`, debajo de `Gestion de Motivos`, y corregir la URL del buscador global para que apunte a `/leads/perdidos`.
- **Vinculacion directa**: En la tabla de `/motivos-perdida`, convertir el badge `"X prospectos"` en un enlace directo a `/leads/perdidos?id_motivo_perdida={id}` para navegar de inmediato a los leads de ese motivo.
- **Columnas y filtros de `/leads/perdidos`**:
  - Filtros: Motivo de perdida, Programa/Modulo de interes, Vendedor, Canal de origen, Buscador (nombre/telefono/correo) y Rango de fechas.
  - Columnas: Prospecto y contacto, Programa de interes, Motivo de perdida (badge), Comentario de descarte (`comentario_perdida`), Vendedor que gestiono, Fecha de actualizacion/baja, Acciones (`Ver ficha` y opcionalmente `Reactivar`).
  - Indicadores resumen arriba de la tabla (ej. Total perdidos + distribucion rapida por motivo principal).

### 3.3 Decisiones Confirmadas (Seccion 3)
1. **Kanban vs Vista Dedicada**: En `/pipeline`, la columna **Perdido (Etapa 6)** mostrara un **limite de 20 leads (los mas recientes)**; el historico completo estara en la vista dedicada `/leads/perdidos`.
2. **Reactivacion de Leads Perdidos**: El boton/accion para reactivar un lead perdido queda **exclusivo para el rol `Administrador`** (ni `Coordinador` ni `Vendedor` podran reactivar leads perdidos por el momento).
3. **Visibilidad del listado**: El Administrador ve todos los leads perdidos; el Coordinador los de sus programas asignados y el Vendedor (si accede en solo lectura) unicamente los suyos propios.

---

## 4. Auditoria de Seguridad para Despliegue en Servidor Universitario

Esta seccion detalla tanto las defensas ya implementadas como las vulnerabilidades reales encontradas tras revisar los archivos actuales del proyecto. **Todos los puntos criticos y altos deben corregirse antes de subir al servidor final de la universidad.**

### 4.1 Mecanismos de Seguridad Ya Existentes (Para Explicar a la Ing. Miriam)
1. **Proteccion contra SQL Injection**: Consultas mediante ORM Eloquent y Query Builder con parametros enlazados (incluso el `whereRaw` en `PublicRegistrationController` usa binding `?`).
2. **Proteccion contra CSRF**: Middleware de sesiones y tokens CSRF de Laravel activos en todas las rutas `web` (`POST`, `PUT`, `PATCH`, `DELETE`).
3. **Almacenamiento seguro de credenciales**: Hash Bcrypt mediante `Hash::make` y `Hash::check` en `AuthService`.
4. **Control de Acceso Basado en Roles (RBAC)**: Middleware `CheckRole` ([CheckRole.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Middleware/CheckRole.php)) que ademas invalida la sesion inmediatamente si una cuenta es desactivada (`activo = false`).
5. **Recuperacion de contrasena con URLs firmadas**: `URL::temporarySignedRoute` con expiracion de 30 minutos en [PasswordResetController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/PasswordResetController.php).
6. **Tokens de seguimiento publico no secuenciales**: En `/estado/{token}` se utiliza `Str::random(48)` en lugar de exponer IDs incrementales de leads.
7. **Regeneracion e invalidacion de sesion**: En login y logout (`AuthController` y `AuthService`) previniendo Session Fixation.
8. **Auditoria de acciones**: Registro en tabla `bitacora` y monitoreo HTTP con usuario e IP en [TelemetriaAccionesMiddleware.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Middleware/TelemetriaAccionesMiddleware.php).

### 4.2 Vulnerabilidades y Riesgos Detectados en la Revision (A Corregir)

#### Severidad CRITICA
1. **`deploy_runner.php` expuesto via HTTP con clave debil (`unexo2026`) y `display_errors=1`**
   - **Archivo**: [deploy_runner.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/deploy_runner.php) (lineas 10-12 y 61-65).
   - **Riesgo**: Cualquier estudiante o atacante que acceda a `deploy_runner.php?key=unexo2026` puede leer logs del sistema (con IPs, correos, payloads), reiniciar la bitacora de log o ejecutar migraciones/scripts de mantenimiento. Ademas la clave esta en el repositorio Git.
   - **Solucion**: Eliminar `deploy_runner.php` de la carpeta publica del servidor universitario en produccion (o mover sus utilidades a comandos `artisan` por consola / protegerlo por IP y deshabilitarlo totalmente tras el despliegue).

2. **Credenciales reales expuestas en `.env.tecnoweb.example`**
   - **Archivo**: [.env.tecnoweb.example](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/.env.tecnoweb.example) (lineas 3, 18 y 46).
   - **Riesgo**: Contiene el `APP_KEY` real, la contrasena de PostgreSQL (`DB_PASSWORD`) y el password SMTP de Brevo (`MAIL_PASSWORD`). Si alguien accede al repositorio en GitHub puede descifrar cookies/firmas o conectarse a los servicios.
   - **Solucion**: Reemplazar esos valores en `.env.tecnoweb.example` por marcadores genericos (`CAMBIAR_EN_PRODUCCION`), **rotar el `APP_KEY`**, cambiar la API key SMTP de Brevo y solicitar/cambiar la clave de BD en produccion.

3. **XSS Almacenado via subida de archivos `.svg` en comprobantes de pago**
   - **Archivo**: [PaymentController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/PaymentController.php) (linea 25: `'comprobante' => 'nullable|file|mimes:jpg,jpeg,png,pdf,webp,svg|max:5120'`).
   - **Riesgo**: Un archivo `.svg` puede contener etiquetas `<script>` ejecutables. Cuando el Administrador abre el comprobante en su navegador bajo el mismo origen del CRM, el script se ejecuta con privilegios de Administrador (secuestro de acciones o sesion).
   - **Solucion**: Quitar `svg` de los tipos MIME permitidos en archivos subidos por usuarios (aceptar unicamente `jpg,jpeg,png,webp,pdf`). Los SVG generados internamente por `PaymentService::generarVoucherDigital` tambien deben sanitizarse completamente (actualmente `$infoVal` en linea 184 de [PaymentService.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Services/PaymentService.php) interpola `$lead->telefono` y `$titularOInfo` sin `htmlspecialchars()`!).

4. **Exposicion publica de comprobantes en `/storage/{path}` y generador de vouchers falsos**
   - **Archivo**: [web.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/routes/web.php) (lineas 186-221).
   - **Riesgo A**: Cualquier archivo en `/storage/comprobantes/...` es accesible sin haber iniciado sesion. Alguien puede enumerar nombres o ver comprobantes con datos personales/bancarios.
   - **Riesgo B**: La ruta captura cualquier 404 de imagen en `/storage/...` y devuelve un SVG que dice *"COMPROBANTE DE PAGO OFICIAL · ESTADO: CONCILIADO EN BANCO UNION"* (lineas 200-217). En produccion esto permite fabricar URLs que aparentan comprobantes aprobados.
   - **Riesgo C**: Verificar explicitamente que la ruta resuelta con `realpath()` quede estrictamente dentro del directorio base permitido (prevencion de Path Traversal).
   - **Solucion**: Requerir autenticacion (`middleware('auth')`) y verificacion de permisos para servir archivos bajo `storage/comprobantes/*` (a traves de controlador dedicado con `X-Content-Type-Options: nosniff`), y desactivar/eliminar en produccion el generador automatico de SVG sobre URLs inexistentes.

#### Severidad ALTA (Control de Acceso Roto / IDOR)
5. **Controladores sin validacion de propiedad del Lead para rol `Vendedor` (IDOR)**
   Un usuario con rol `Vendedor` autenticado podria manipular el `{id}` en la URL/peticion y operar sobre prospectos de otros vendedores en los siguientes puntos verificados:
   - [PaymentController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/PaymentController.php) (`store`, linea 20): No valida que `$lead->id_vendedor === $user->id_usuario`.
   - [LeadInterestController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/LeadInterestController.php) (`index` linea 25, `store` linea 38, `destroy` linea 118): No valida propiedad del lead; un vendedor puede borrar intereses de leads ajenos.
   - [BitacoraController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/BitacoraController.php) (`timeline` linea 19, `addNote` linea 30): Un vendedor puede leer el historial o insertar notas en leads de otro vendedor.
   - [RecordatorioController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/RecordatorioController.php) (`store` linea 28, `completar` linea 42): No valida que el recordatorio o lead pertenezca al vendedor.
   - [LeadEstadoController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/LeadEstadoController.php) (`enviarInstruccionesPago` linea 31): No valida propiedad del lead.
   - [LeadController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/LeadController.php) (`show`, `edit`, `update`): Para el rol `Coordinador`, verificar coherencia con `CoordinadorVersion` igual que en `LeadService::listar`.
   - **Solucion**: Centralizar una **Laravel Policy (`LeadPolicy`)** o metodo de autorizacion estricto aplicado en todos estos endpoints antes de leer o modificar el registro.

#### Severidad ALTA (Abuso, Fuerza Bruta, Spam y Logs)
6. **Ausencia total de Rate Limiting (`throttle`) en endpoints publicos y criticos**
   - `POST /login`: Sin limite de intentos -> vulnerable a fuerza bruta contra cuentas Admin/Vendedor.
   - `POST /recuperar-password`: Sin limite -> pueden abusar del servidor SMTP Brevo y enviar spam masivo.
   - `POST /registro`: Sin limite ni validacion anti-bot (honeypot/rate limit) -> pueden inundar la tabla `leads` con miles de registros basura.
   - `POST /api/telemetria/cliente` ([web.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/routes/web.php) linea 224): Publico, sin auth y sin throttle; escribe directo a `laravel.log` lo que envie el cliente -> permite llenar el disco del servidor o falsificar entradas en el log (**Log Injection**).
   - **Solucion**: Configurar `RateLimiter` en `AppServiceProvider` y aplicar middleware `throttle` en todas estas rutas; restringir o autenticar `/api/telemetria/cliente` y sanitizar saltos de linea antes de loguear.

7. **Sobreescritura de leads existentes desde formulario publico `/registro`**
   - **Archivo**: [PublicRegistrationController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/PublicRegistrationController.php) (lineas 100-140).
   - **Riesgo**: Si alguien envia el formulario publico poniendo el telefono o correo de un cliente ya registrado, el sistema sobreescribe el `nombre`, `ciudad`, `correo` e `id_profesion` del lead real sin ninguna verificacion.
   - **Solucion**: Si el lead ya existe en BD, no sobreescribir datos ya confirmados de un lead existente desde la vista publica (unicamente agregar el nuevo `LeadInteres` si no esta repetido y dejar nota en `bitacora`).

#### Severidad MEDIA (Configuracion y Endurecimiento)
8. **Endurecimiento de Sesiones y Cookies**:
   - En [config/session.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/config/session.php) y `.env` de produccion: fijar `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`.
9. **Politica de Contrasenas**:
   - Subir el minimo de 6 caracteres (`StoreUserRequest`, `UpdateUserRequest`, `PasswordResetController`) a minimo **8 caracteres** combinando letras y numeros (`Password::min(8)->letters()->numbers()`).
10. **Enumeracion de correos y exposicion de excepciones SMTP**:
    - En [PasswordResetController.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/app/Http/Controllers/PasswordResetController.php) (lineas 40-44 y 72): responder un mensaje generico (`"Si el correo esta registrado, recibiras un enlace..."`) y no mostrar `$e->getMessage()` en pantalla si falla el correo.
11. **Cabeceras HTTP de Seguridad (Security Headers)**:
    - Agregar un middleware global de cabeceras defensivas:
      - `X-Frame-Options: SAMEORIGIN` (anti-Clickjacking)
      - `X-Content-Type-Options: nosniff` (anti-MIME sniffing)
      - `Referrer-Policy: strict-origin-when-cross-origin`
      - `Permissions-Policy` restrictiva
      - HSTS (`Strict-Transport-Security`) si esta detras de HTTPS.
12. **Limpieza de `auth:sanctum` inexistente y `dangerouslySetInnerHTML`**:
    - En [routes/api.php](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/routes/api.php) linea 9 se usa `auth:sanctum`, pero `laravel/sanctum` no esta en [composer.json](file:///home/nataly/Projects/crm-educativo/inf513-proyecto2/composer.json). Eliminar o reemplazar esa ruta de ejemplo.
    - Reemplazar `dangerouslySetInnerHTML` en paginacion (`Leads/Index.jsx`, `Leads/Pool.jsx`, `Users/Index.jsx`) por renderizado limpio en React (`Anterior` / `Siguiente` / numero de pagina) para garantizar cero uso de HTML crudo en el frontend.
13. **Proteccion de archivos sensibles en servidor compartido / Apache**:
    - Verificar que `.htaccess` del directorio raiz bloquee el acceso directo a `.env`, `storage/`, `bootstrap/`, `vendor/`, `.git/` (idealmente que el `DocumentRoot` apunte solo a `public/`).

### 4.3 Decisiones Confirmadas (Seccion 4)
1. **Eliminacion de `deploy_runner.php` en produccion**: Confirmado. `deploy_runner.php` fue temporal para las restricciones FTP de Tecnoweb; en el servidor de produccion de la Ing. Miriam se desplegara por **SSH**, por lo que `deploy_runner.php` no debe subirse ni quedar expuesto en produccion.
2. **Acceso restringido a comprobantes y rotacion de secretos**: Al pasar a produccion por SSH, se limpiaran credenciales reales de `.env.tecnoweb.example`, se rotara `APP_KEY` y claves, y se restringira el acceso a comprobantes solo a usuarios autenticados con control de acceso estricto.

---

## 5. Plan de Implementacion por Fases (Decisiones Confirmadas)

1. **Fase 1 - Endurecimiento de Seguridad y Correccion de IDOR**:
   - Crear `LeadPolicy` y proteger `PaymentController`, `LeadInterestController`, `BitacoraController`, `RecordatorioController`, `LeadEstadoController`, `LeadController`.
   - Configurar `RateLimiter` (`login`, `recuperar-password`, `registro`), quitar `svg` de uploads, sanitizar SVG generados, proteger ruta de comprobantes, corregir `PublicRegistrationController` (no sobreescribir leads existentes), limpiar `PasswordResetController` y agregar middleware de Security Headers.
   - Limpiar secretos de `.env.tecnoweb.example` y documentar despliegue SSH sin `deploy_runner.php`.
2. **Fase 2 - API Receptor de Matriculas Grupo 06**:
   - Migrar soporte de trazabilidad externa (`origen_matricula` / `matricula_externa_id` para idempotencia).
   - Implementar middleware de autenticacion por Token Bearer (`CRM_WEBHOOK_TOKEN`) para el endpoint entrante y agregar soporte opcional de `Authorization: Bearer` en `EnrollmentService`/`CatalogService` por si Grupo 06 activa token (`CRM_API_REQUIERE_TOKEN=true`).
   - Implementar `ExternalEnrollmentController` (`POST /api/v1/matriculas-externas`) con conciliacion automatica por CI/correo/telefono, creacion/actualizacion de Lead + `LeadInteres` + `Bitacora`.
   - Agregar sincronizacion `GET` de respaldo si Grupo 06 lo habilita.
3. **Fase 3 - Nuevas Vistas, Limites Kanban y Filtros Solicitados**:
   - **Limite en Kanban (`/pipeline`)**: mantener el tablero como esta, limitando las columnas **Convertido (5)** y **Perdido (6)** a los **20 leads mas recientes**, con enlace directo a las pestanas completas correspondientes.
   - **Filtro de Programa/Modulo + Columna + Conteo**: actualizar `LeadService`, `LeadController`, `Leads/Pool.jsx` y `Leads/Index.jsx` (Kanban queda pendiente para evaluacion posterior).
   - **Vista Alumnos Convertidos**: controlador/metodo, ruta `/alumnos`, pagina React con filtros, indicador de origen (`CRM UNEXO` vs `Grupo 06`) y opcion de sincronizacion.
   - **Vista Leads Perdidos**: controlador/metodo, ruta `/leads/perdidos`, pagina React con filtros por motivo/programa/vendedor/fechas, boton de reactivacion exclusivo para `Administrador`, y enlaces clicables desde los contadores de `/motivos-perdida`.
   - Actualizar menu lateral en `AppLayout.jsx` y buscador global en `LeadController::globalSearch`.
4. **Fase 4 - Verificacion y Pruebas Integrales**:
   - Pruebas automatizadas PHPUnit/Feature de seguridad (intento de IDOR entre vendedores, subida de SVG rechazada, rate limiting en login/registro, reactivacion bloqueada para roles no-Admin, webhook de Grupo 06 con token valido vs invalido).
   - Compilacion de frontend (`npm run build`) y validacion manual del flujo completo junto a Grupo 06.
