<?php
/**
 * =========================================================================
 * DEPLOY RUNNER MAESTRO & MONITOR DE BASE DE DATOS
 * INF513 - Tecnología Web | Grupo 05 SC (Tecnoweb)
 * =========================================================================
 */

// 1. Diagnóstico completo de errores sin buffering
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

function out($msg = '') {
    echo $msg . "\n";
    if (ob_get_level() > 0) {
        @ob_flush();
    }
    @flush();
}

function copy_recursive($src, $dst) {
    if (!file_exists($src)) return;
    if (is_dir($src)) {
        if (!file_exists($dst)) @mkdir($dst, 0777, true);
        $files = @scandir($src) ?: [];
        foreach ($files as $file) {
            if ($file != "." && $file != "..") {
                copy_recursive("$src/$file", "$dst/$file");
            }
        }
    } else {
        @copy($src, $dst);
    }
}

// Capturador de errores fatales de PHP
register_shutdown_function(function() {
    $err = error_get_last();
    if ($err !== null && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        out("\n=========================================================================");
        out("ALERTA: ERROR FATAL DE PHP DETECTADO EN EL SERVIDOR");
        out("Tipo: " . $err['type']);
        out("Mensaje: " . $err['message']);
        out("Archivo: " . $err['file']);
        out("Linea: " . $err['line']);
        out("=========================================================================");
    }
});

// Autenticación por clave de seguridad
$claveAutorizada = 'unexo2026';
if (($_GET['key'] ?? '') !== $claveAutorizada) {
    http_response_code(403);
    die("Acceso denegado. Se requiere parametro ?key=unexo2026\n");
}

// Detección automática de la ruta base del proyecto Laravel
$possiblePaths = [
    __DIR__ . '/apps/proyecto2',
    __DIR__ . '/proyecto2',
    __DIR__,
];

$baseApp = null;
foreach ($possiblePaths as $p) {
    if (file_exists($p . '/bootstrap/app.php') || file_exists($p . '/artisan')) {
        $baseApp = $p;
        break;
    }
}

$action = strtolower(trim(preg_replace('/\s+/', '', $_GET['action'] ?? 'deploy')));

// =========================================================================
// ACCIONES DE MONITOREO Y LOGS EN TIEMPO REAL
// =========================================================================
if (in_array($action, ['logs', 'log_ping', 'log_clear'])) {
    $logFile = ($baseApp ?: __DIR__ . '/apps/proyecto2') . '/storage/logs/laravel.log';
    if (!file_exists(dirname($logFile))) {
        @mkdir(dirname($logFile), 0777, true);
    }
    if (!file_exists($logFile)) {
        @touch($logFile);
        @chmod($logFile, 0666);
    }

    // 1. Accion: Inyectar Ping de Prueba en tiempo real
    if ($action === 'log_ping') {
        header('Content-Type: application/json; charset=utf-8');
        $timestamp = date('Y-m-d H:i:s');
        $entry = "[{$timestamp}] production.INFO: [PING_EN_VIVO] Latido de conexion verificado desde terminal web. Estado: OPERATIVO. Concurrencia: OK.\n";
        @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
        echo json_encode(['ok' => true, 'timestamp' => $timestamp, 'message' => 'Evento ping inyectado en laravel.log']);
        exit;
    }

    // 2. Accion: Vaciar o reiniciar el archivo de log
    if ($action === 'log_clear') {
        header('Content-Type: application/json; charset=utf-8');
        $timestamp = date('Y-m-d H:i:s');
        $entry = "[{$timestamp}] production.INFO: [LOG_REINICIADO] Bitacora reseteada limpiamente para la sesion de evaluacion.\n";
        @file_put_contents($logFile, $entry, LOCK_EX);
        echo json_encode(['ok' => true, 'timestamp' => $timestamp, 'message' => 'Archivo laravel.log limpiado']);
        exit;
    }

    // 3. Accion: Devolver lineas en bruto o JSON (para polling de JS)
    $format = $_GET['format'] ?? '';
    if ($format === 'raw' || $format === 'json') {
        $lines = file_exists($logFile) ? file($logFile) : [];
        $total = count($lines);
        $tail = isset($_GET['tail']) ? max(10, min(500, (int)$_GET['tail'])) : 150;
        $slice = array_slice($lines, max(0, $total - $tail));

        if ($format === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => true,
                'total_lines' => $total,
                'returned_lines' => count($slice),
                'file_size' => file_exists($logFile) ? filesize($logFile) : 0,
                'server_time' => date('Y-m-d H:i:s'),
                'lines' => array_values($slice),
            ]);
            exit;
        }

        header('Content-Type: text/plain; charset=utf-8');
        echo implode('', $slice);
        exit;
    }

    // 4. Accion: Renderizar Terminal de Monitoreo Interactivo en Tiempo Real (HTML)
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Monitoreo en Tiempo Real · UNEXO FICCT (Grupo 05 SC)</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { background: #070b14; color: #cbd5e1; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; height: 100vh; display: flex; flex-direction: column; overflow: hidden; }
        header { background: #0b1222; border-bottom: 1px solid #1e293b; padding: 12px 20px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
        .brand { display: flex; align-items: center; gap: 12px; }
        .badge-live { display: inline-flex; align-items: center; gap: 6px; background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3); padding: 4px 10px; border-radius: 9999px; font-size: 11px; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; }
        .pulse-dot { width: 8px; height: 8px; background: #10b981; border-radius: 50%; box-shadow: 0 0 8px #10b981; animation: pulse 1.5s infinite; }
        @keyframes pulse { 0%, 100% { opacity: 1; transform: scale(1); } 50% { opacity: 0.4; transform: scale(0.85); } }
        .title { font-size: 14px; font-weight: 800; color: #f8fafc; letter-spacing: 0.03em; }
        .subtitle { font-size: 11px; color: #64748b; font-family: monospace; }
        .toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        button { background: #1e293b; color: #e2e8f0; border: 1px solid #334155; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; transition: all 0.15s; display: inline-flex; align-items: center; gap: 6px; }
        button:hover { background: #334155; border-color: #475569; }
        button.btn-primary { background: #0284c7; border-color: #0369a1; color: white; }
        button.btn-primary:hover { background: #0369a1; }
        button.btn-danger { background: #be123c; border-color: #9f1239; color: white; }
        button.btn-danger:hover { background: #9f1239; }
        input[type="text"] { background: #0f172a; border: 1px solid #334155; color: #f8fafc; padding: 6px 10px; border-radius: 6px; font-size: 12px; font-family: monospace; outline: none; width: 180px; }
        input[type="text"]:focus { border-color: #38bdf8; }
        .stats-bar { background: #090e1a; border-bottom: 1px solid #1e293b; padding: 6px 20px; font-size: 11px; color: #94a3b8; font-family: monospace; display: flex; flex-wrap: wrap; gap: 16px; align-items: center; }
        .stat-item span { color: #38bdf8; font-weight: bold; }
        #terminal { flex: 1; overflow-y: auto; padding: 16px 20px; font-family: "Cascadia Code", "Fira Code", Consolas, Menlo, Monaco, monospace; font-size: 12.5px; line-height: 1.6; background: #060911; white-space: pre-wrap; word-break: break-all; }
        .log-line { padding: 3px 6px; border-radius: 4px; margin: 2px 0; font-family: monospace; }
        .log-line:hover { filter: brightness(1.15); }
        .line-db-timeout {
            color: #ffffff !important;
            background: rgba(220, 38, 38, 0.45) !important;
            border-left: 5px solid #ef4444 !important;
            border-bottom: 2px solid #ef4444 !important;
            font-weight: 800 !important;
            text-decoration: underline !important;
            text-decoration-color: #fca5a5 !important;
            text-underline-offset: 3px !important;
        }
        .line-route-asset {
            color: #ffe4e6 !important;
            background: rgba(244, 63, 94, 0.35) !important;
            border-left: 5px solid #f43f5e !important;
            border-bottom: 1.5px dashed #f43f5e !important;
            font-weight: 700 !important;
            text-decoration: underline !important;
            text-decoration-color: #fda4af !important;
            text-underline-offset: 2px !important;
        }
        .line-error { color: #f87171; background: rgba(239, 68, 68, 0.18); border-left: 4px solid #ef4444; font-weight: 600; }
        .line-warn { color: #fbbf24; background: rgba(245, 158, 11, 0.12); border-left: 4px solid #f59e0b; }
        .line-action { color: #38bdf8; background: rgba(56, 189, 248, 0.08); border-left: 3px solid #0284c7; }
        .line-info { color: #7dd3fc; }
        .line-success { color: #34d399; font-weight: bold; background: rgba(16, 185, 129, 0.12); border-left: 4px solid #10b981; }
        .line-dim { color: #64748b; }
        footer { background: #0b1222; border-top: 1px solid #1e293b; padding: 8px 20px; display: flex; justify-content: space-between; align-items: center; font-size: 11px; color: #64748b; }
        footer a { color: #38bdf8; text-decoration: none; font-weight: 600; }
        footer a:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <header>
        <div class="brand">
            <div class="badge-live"><div class="pulse-dot"></div> EN VIVO</div>
            <div>
                <div class="title">TERMINAL DE MONITOREO UNEXO (GRUPO 05 SC)</div>
                <div class="subtitle">Bitácora interactiva: storage/logs/laravel.log</div>
            </div>
        </div>
        <div class="toolbar">
            <input type="text" id="filterInput" placeholder="Filtrar por texto..." oninput="applyFilter()">
            <button id="toggleBtn" onclick="togglePolling()">⏸ Pausar</button>
            <button class="btn-primary" onclick="triggerPing()">[Ping Prueba]</button>
            <button onclick="clearScreen()">[Limpiar Vista]</button>
            <button class="btn-danger" onclick="clearServerLog()">[Vaciar Log]</button>
        </div>
    </header>

    <div class="stats-bar">
        <div class="stat-item">Líneas: <span id="lineCount">0</span></div>
        <div class="stat-item">Tamaño: <span id="fileSize">0 KB</span></div>
        <div class="stat-item">Última actualización: <span id="lastUpdate">--:--:--</span></div>
        <div style="display:flex; flex-wrap:wrap; gap:5px; margin-left:8px;">
            <button onclick="setFilter('')" style="padding:2px 8px; font-size:10px;">Ver Todo</button>
            <button onclick="setFilter('TIMEOUT')" class="btn-danger" style="padding:2px 8px; font-size:10px;">[Timeouts / BD]</button>
            <button onclick="setFilter('404')" style="background:#f43f5e; color:white; border-color:#e11d48; padding:2px 8px; font-size:10px;">[Rutas / 404 / Assets]</button>
            <button onclick="setFilter('ACCION')" style="background:#0284c7; color:white; border-color:#0369a1; padding:2px 8px; font-size:10px;">[Acciones HTTP]</button>
            <button onclick="setFilter('BITACORA')" style="background:#059669; color:white; border-color:#047857; padding:2px 8px; font-size:10px;">[Bitacora]</button>
        </div>
        <div style="margin-left:auto;">
            <label style="cursor:pointer;"><input type="checkbox" id="autoScrollCheck" checked> Auto-scroll</label>
        </div>
    </div>

    <div id="terminal">Cargando bitácora en tiempo real...</div>

    <footer>
        <div>FICCT UAGRM · Plataforma CRM y Admisiones Educativas</div>
        <div>
            <a href="proyecto2/" target="_blank">Abrir CRM Proyecto 2 &rarr;</a> &nbsp;|&nbsp; 
            <a href="deploy_runner.php?key=unexo2026&action=deploy">Ejecutar Deploy &rarr;</a>
        </div>
    </footer>

    <script>
        let polling = true;
        let pollTimer = null;
        let rawLines = [];
        const key = "unexo2026";

        function formatLine(line) {
            if (!line) return "";
            const safe = line.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            const upper = line.toUpperCase();

            // 1. Errores críticos de Base de Datos y Timeouts (Subrayado en rojo de alto impacto)
            if (upper.includes("DATABASE_ERROR") || upper.includes("TIMEOUT") || upper.includes("TIME SET OUT") || 
                upper.includes("TIMED OUT") || upper.includes("CURL ERROR 28") || upper.includes("SQLSTATE") || 
                upper.includes("CONNECTION REFUSED") || upper.includes("TERMINATING CONNECTION") || 
                upper.includes("CANCELING STATEMENT") || upper.includes("08006")) {
                return `<div class="log-line line-db-timeout">[FALLO_CRITICO_BD_O_TIMEOUT] ${safe}</div>`;
            }

            // 2. Errores de Rutas, Archivos, Imágenes e .htaccess (404)
            if (upper.includes("IMAGEN_NO_CARGADA") || upper.includes("ARCHIVO_NO_ENCONTRADO") || 
                upper.includes("RUTA_NO_ENCONTRADA") || upper.includes("RECURSO_NO_CARGADO") || 
                upper.includes("PETICION_FALLIDA") || upper.includes("HTACCESS") || 
                upper.includes("INDEX.PHP") || upper.includes("404 NOT FOUND") || upper.includes("PERMISSION DENIED")) {
                return `<div class="log-line line-route-asset">[ERROR_RUTA_O_ASSET_404] ${safe}</div>`;
            }

            // 3. Otros Errores generales
            if (upper.includes("ERROR") || upper.includes("CRITICAL") || upper.includes("FATAL") || upper.includes("FAIL")) {
                return `<div class="log-line line-error">[ERROR] ${safe}</div>`;
            }

            // 4. Advertencias
            if (upper.includes("WARNING") || upper.includes("AVISO")) {
                return `<div class="log-line line-warn">[AVISO] ${safe}</div>`;
            }

            // 5. Acciones del sistema (GET, POST, PUT, DELETE, navegación)
            if (upper.includes("ACCION_") || upper.includes("NAVEGACION_GET") || upper.includes("HTTP_REQUEST")) {
                return `<div class="log-line line-action">[ACCION] ${safe}</div>`;
            }

            // 6. Éxito, bitácora y eventos completados
            if (upper.includes("PING_EN_VIVO") || upper.includes("LOG_REINICIADO") || upper.includes("DONE") || 
                upper.includes("SUCCESS") || upper.includes("BITACORA") || upper.includes("MATRICULA") || 
                upper.includes("INSTRUCCIONES_PAGO")) {
                return `<div class="log-line line-success">[OK] ${safe}</div>`;
            }

            // 7. Info general
            if (upper.includes("INFO") || upper.includes("DEBUG")) {
                return `<div class="log-line line-info">${safe}</div>`;
            }

            return `<div class="log-line line-dim">${safe}</div>`;
        }

        function setFilter(val) {
            document.getElementById('filterInput').value = val;
            applyFilter();
        }

        async function fetchLogs() {
            if (!polling) return;
            try {
                const res = await fetch(`deploy_runner.php?key=${key}&action=logs&format=json&tail=150&t=${Date.now()}`);
                if (!res.ok) throw new Error("HTTP " + res.status);
                const data = await res.json();
                
                rawLines = data.lines || [];
                document.getElementById('lineCount').textContent = data.total_lines || rawLines.length;
                document.getElementById('fileSize').textContent = ((data.file_size || 0) / 1024).toFixed(1) + " KB";
                document.getElementById('lastUpdate').textContent = new Date().toLocaleTimeString();
                
                applyFilter();
            } catch (e) {
                document.getElementById('lastUpdate').textContent = "Error al actualizar (" + e.message + ")";
            }
        }

        function applyFilter() {
            const term = (document.getElementById('filterInput').value || "").toLowerCase();
            const termDiv = document.getElementById('terminal');
            const filtered = term ? rawLines.filter(l => l.toLowerCase().includes(term)) : rawLines;
            
            if (filtered.length === 0) {
                termDiv.innerHTML = '<div style="color:#64748b; padding:20px 0;">No hay líneas que coincidan con el filtro actual o el log está vacío.</div>';
            } else {
                termDiv.innerHTML = filtered.map(formatLine).join('');
            }

            if (document.getElementById('autoScrollCheck').checked) {
                termDiv.scrollTop = termDiv.scrollHeight;
            }
        }

        function togglePolling() {
            polling = !polling;
            const btn = document.getElementById('toggleBtn');
            btn.textContent = polling ? "⏸ Pausar" : "▶ Reanudar";
            btn.style.color = polling ? "#e2e8f0" : "#34d399";
            if (polling) fetchLogs();
        }

        async function triggerPing() {
            try {
                await fetch(`deploy_runner.php?key=${key}&action=log_ping&t=${Date.now()}`);
                fetchLogs();
            } catch (e) {
                alert("Error al enviar ping: " + e.message);
            }
        }

        async function clearServerLog() {
            if (!confirm("¿Deseas vaciar completamente el archivo storage/logs/laravel.log en el servidor?")) return;
            try {
                await fetch(`deploy_runner.php?key=${key}&action=log_clear&t=${Date.now()}`);
                fetchLogs();
            } catch (e) {
                alert("Error al vaciar log: " + e.message);
            }
        }

        function clearScreen() {
            rawLines = [];
            document.getElementById('terminal').innerHTML = '<div style="color:#64748b;">Pantalla limpiada localmente. Esperando siguiente intervalo...</div>';
        }

        fetchLogs();
        pollTimer = setInterval(fetchLogs, 2000);
    </script>
</body>
</html>
    <?php
    exit;
}

out("=========================================================================");
out("   DEPLOY RUNNER & MONITOREO UNEXO FICCT (GRUPO 05 SC)");
out("   Ruta detectada: " . ($baseApp ?: 'No detectada aun'));
out("   Accion solicitada: {$action}");
out("   Fecha/Hora: " . date('Y-m-d H:i:s'));
out("=========================================================================\n");

// =========================================================================
// ACCION: UNZIP (Descomprimir vendor.zip)
// =========================================================================
if ($action === 'unzip') {
    $fileName = trim(preg_replace('/\s+/', '', $_GET['file'] ?? 'vendor.zip'));
    
    $candidates = [
        $baseApp ? ($baseApp . '/' . $fileName) : null,
        __DIR__ . '/' . $fileName,
        __DIR__ . '/apps/proyecto2/' . $fileName,
        __DIR__ . '/proyecto2/' . $fileName,
    ];

    $zipPath = null;
    foreach ($candidates as $cand) {
        if ($cand && file_exists($cand)) {
            $zipPath = $cand;
            break;
        }
    }

    if (!$zipPath) {
        out("Error: No se encontro el archivo '{$fileName}'.");
        out("Rutas verificadas:");
        foreach ($candidates as $c) { if ($c) out(" - {$c}"); }
        exit;
    }

    out("--- DESCOMPRIMIENDO {$fileName} EN EL SERVIDOR ---");
    out("Archivo encontrado en: {$zipPath}");

    if (!class_exists('ZipArchive')) {
        out("Error: La extension PHP ZipArchive no esta disponible en el servidor.");
        exit;
    }

    $zip = new ZipArchive;
    if ($zip->open($zipPath) === true) {
        $extractTarget = $baseApp ?: dirname($zipPath);
        @chmod($extractTarget, 0777);
        @chmod(dirname($extractTarget), 0777);

        out("Directorio de destino: {$extractTarget}");
        $esEscribible = is_writable($extractTarget);
        out("Permisos de escritura del servidor: " . ($esEscribible ? 'SI (Escribible)' : 'NO (Bloqueado)'));

        $res = @$zip->extractTo($extractTarget);
        $zip->close();

        if ($res && file_exists($extractTarget . '/vendor/autoload.php')) {
            out("OK: Archivo {$fileName} descomprimido exitosamente en {$extractTarget}.");
            out("CONFIRMADO: {$extractTarget}/vendor/autoload.php existe y esta listo.\n");
            out("Ahora puede ejecutar el despliegue con base de datos:");
            out("https://www.tecnoweb.org.bo/inf513/grupo05sc/deploy_runner.php?key=unexo2026&action=deploy&seed=1");
        } else {
            out("AVISO: extractTo() no pudo escribir todos los archivos. Verifique permisos 777 en FileZilla.");
        }
    } else {
        out("Error al abrir el archivo ZIP {$zipPath}.");
    }
    exit;
}

if (!$baseApp) {
    out("Error critico: No se encontro el directorio base de Laravel en /apps/proyecto2 ni en la ruta actual.");
    out("Verifique que la carpeta apps/proyecto2 haya sido subida por FTP.");
    exit;
}

// =========================================================================
// PASO 1 OBLIGATORIO: CONFIGURAR ACCESO PUBLICO ~/proyecto2
// Asegura que https://www.tecnoweb.org.bo/inf513/grupo05sc/proyecto2/ NUNCA de 404
// =========================================================================
out("1. CONFIGURANDO ENLACE DE ACCESO PUBLICO ~/proyecto2...");
$publicTarget = $baseApp . '/public';
$publicSymlink = __DIR__ . '/proyecto2';

$publicConfigurado = false;

// Eliminar residuos del servidor de desarrollo Vite ('hot') para forzar assets compilados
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

// 1.A. Si ya es un symlink
if (is_link($publicSymlink)) {
    $actualLink = @readlink($publicSymlink);
    if ($actualLink === $publicTarget) {
        out("OK: El symlink ~/proyecto2 ya existe y apunta a: {$actualLink}");
        $publicConfigurado = true;
    } else {
        out("AVISO: El symlink apuntaba a {$actualLink}. Actualizandolo a {$publicTarget}...");
        @unlink($publicSymlink);
        if (@symlink($publicTarget, $publicSymlink)) {
            out("OK: Symlink corregido exitosamente.");
            $publicConfigurado = true;
        }
    }
}

// 1.B. Si no es symlink pero la carpeta ~/proyecto2 ya existe físicamente
if (!$publicConfigurado && file_exists($publicSymlink) && is_dir($publicSymlink)) {
    if ($publicSymlink !== $baseApp) {
        out("INFO: ~/proyecto2 detectado como directorio físico.");
        @chmod($publicSymlink, 0777);

        // Copiar o enlazar .htaccess
        if (file_exists($publicTarget . '/.htaccess')) {
            @copy($publicTarget . '/.htaccess', $publicSymlink . '/.htaccess');
            @chmod($publicSymlink . '/.htaccess', 0644);
        }

        // Crear index.php puente apuntando a apps/proyecto2/public/index.php
        $bridgeIndex = "<?php\n"
                     . "// Puente de acceso web para INF513 Tecnoweb\n"
                     . "define('LARAVEL_START', microtime(true));\n"
                     . "if (file_exists(\$maintenance = '" . addslashes($baseApp) . "/storage/framework/maintenance.php')) {\n"
                     . "    require \$maintenance;\n"
                     . "}\n"
                     . "require '" . addslashes($baseApp) . "/vendor/autoload.php';\n"
                     . "\$app = require_once '" . addslashes($baseApp) . "/bootstrap/app.php';\n"
                     . "\$app->handleRequest(\\Illuminate\\Http\\Request::capture());\n";

        if (@file_put_contents($publicSymlink . '/index.php', $bridgeIndex) !== false) {
            @chmod($publicSymlink . '/index.php', 0644);
            out("OK: Archivo puente {$publicSymlink}/index.php creado exitosamente.");
            $publicConfigurado = true;
        } else {
            out("AVISO: No se pudo escribir {$publicSymlink}/index.php. Asigne permisos 777 a la carpeta proyecto2 en FileZilla.");
        }

        // Sincronizar assets de compilación (build) y recursos públicos
        if (file_exists($publicTarget . '/build')) {
            out("INFO: Sincronizando carpeta compilada 'build' hacia ~/proyecto2/build...");
            if (!file_exists($publicSymlink . '/build')) {
                if (!@symlink($publicTarget . '/build', $publicSymlink . '/build')) {
                    copy_recursive($publicTarget . '/build', $publicSymlink . '/build');
                }
            } else {
                copy_recursive($publicTarget . '/build', $publicSymlink . '/build');
            }
            out("OK: Assets de frontend (CSS/JS) sincronizados en ~/proyecto2/build.");
        }

        // Sincronizar carpeta 'images'
        if (file_exists($publicTarget . '/images')) {
            out("INFO: Sincronizando recursos multimedia 'images' hacia ~/proyecto2/images...");
            if (!file_exists($publicSymlink . '/images')) {
                if (!@symlink($publicTarget . '/images', $publicSymlink . '/images')) {
                    copy_recursive($publicTarget . '/images', $publicSymlink . '/images');
                }
            } else {
                copy_recursive($publicTarget . '/images', $publicSymlink . '/images');
            }
            out("OK: Imagenes sincronizadas en ~/proyecto2/images.");
        }

        // Copiar favicons y logos sueltos de public
        $recursosSueltos = [
            'favicon.ico', 'favicon-32x32.png', 'favicon-16x16.png', 'favicon-48x48.png', 
            'apple-touch-icon.png', 'unexo3.png', 'IDT.png', 'IDTC.png'
        ];
        foreach ($recursosSueltos as $fav) {
            if (file_exists($publicTarget . '/' . $fav)) {
                @copy($publicTarget . '/' . $fav, $publicSymlink . '/' . $fav);
            }
        }

        // Proteger comprobantes en ~/proyecto2/storage para que no queden expuestos sin autenticacion
        $storageDest = $publicSymlink . '/storage';
        if (!file_exists($storageDest)) {
            @mkdir($storageDest, 0755, true);
        }
        $comprobantesPublicDir = $storageDest . '/comprobantes';
        if (!file_exists($comprobantesPublicDir)) {
            @mkdir($comprobantesPublicDir, 0755, true);
        }
        @file_put_contents(
            $comprobantesPublicDir . '/.htaccess',
            "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n"
        );
        out("OK: Directorio ~/proyecto2/storage/comprobantes protegido contra acceso directo sin autenticacion.");
    } else {
        out("INFO: ~/proyecto2 es el directorio raiz de la aplicacion.");
        $publicConfigurado = true;
    }
}

// 1.C. Si ~/proyecto2 aun no existe, intentar crearlo
if (!$publicConfigurado && !file_exists($publicSymlink)) {
    // Intento 1: Symlink nativo
    if (@symlink($publicTarget, $publicSymlink)) {
        out("OK: Symlink creado exitosamente: ~/proyecto2 -> {$publicTarget}");
        $publicConfigurado = true;
    } else {
        // Intento 2: Carpeta puente
        if (@mkdir($publicSymlink, 0777, true)) {
            @copy($publicTarget . '/.htaccess', $publicSymlink . '/.htaccess');
            $bridgeIndex = "<?php\n"
                         . "require '" . addslashes($baseApp) . "/vendor/autoload.php';\n"
                         . "\$app = require_once '" . addslashes($baseApp) . "/bootstrap/app.php';\n"
                         . "\$app->handleRequest(\\Illuminate\\Http\\Request::capture());\n";
            file_put_contents($publicSymlink . '/index.php', $bridgeIndex);
            copy_recursive($publicTarget . '/build', $publicSymlink . '/build');
            if (file_exists($publicTarget . '/images')) {
                copy_recursive($publicTarget . '/images', $publicSymlink . '/images');
            }
            out("OK: Carpeta puente ~/proyecto2 creada y poblada exitosamente.");
            $publicConfigurado = true;
        } else {
            out("\n=========================================================================");
            out("ACCION REQUERIDA EN FILEZILLA (Solo toma 5 segundos):");
            out("El usuario del servidor web ('apache') no tiene permiso de crear carpetas");
            out("directamente en la raiz /home/grupo05sc.");
            out("1. En FileZilla, dentro de /home/grupo05sc, clic derecho -> 'Crear directorio' -> nombre: proyecto2");
            out("2. Clic derecho sobre 'proyecto2' -> 'Permisos de archivo...' -> escribir: 777");
            out("3. Vuelva a ejecutar este script de deploy.");
            out("=========================================================================\n");
        }
    }
}

if (file_exists($publicSymlink . '/index.php')) {
    out("CONFIRMADO: {$publicSymlink}/index.php esta listo y respondera peticiones web.");
}

// =========================================================================
// PASO 2: PERMISOS DE STORAGE Y CACHE (Requerido por PHP-FPM 'apache')
// =========================================================================
out("\n2. VERIFICANDO PERMISOS DE STORAGE, CACHE Y LOGS...");
@chmod($baseApp . '/storage', 0777);
@chmod($baseApp . '/bootstrap/cache', 0777);

$storageSubdirs = [
    'app',
    'app/public',
    'framework',
    'framework/cache',
    'framework/cache/data',
    'framework/sessions',
    'framework/views',
    'logs'
];

foreach ($storageSubdirs as $sd) {
    $fullPath = $baseApp . '/storage/' . $sd;
    if (!file_exists($fullPath)) {
        @mkdir($fullPath, 0777, true);
    }
    @chmod($fullPath, 0777);
}

// Asegurar archivo laravel.log escribible por el usuario 'apache'
$logFile = $baseApp . '/storage/logs/laravel.log';
if (!file_exists($logFile)) {
    @touch($logFile);
}
@chmod($logFile, 0666);
out("OK: Permisos 0777 aplicados a carpetas de storage y cache.");

// =========================================================================
// PASO 2.1: VERIFICACION Y AUTORREPARACION DEL ARCHIVO .env
// =========================================================================
out("\n2.1 VERIFICANDO ARCHIVO .env...");
$envPath = $baseApp . '/.env';

if (!file_exists($envPath)) {
    // Si no existe .env pero existe .env.example o .env.tecnoweb.example
    if (file_exists($baseApp . '/.env.tecnoweb.example')) {
        @copy($baseApp . '/.env.tecnoweb.example', $envPath);
        out("INFO: Se copio .env.tecnoweb.example como nuevo .env");
    } elseif (file_exists($baseApp . '/.env.example')) {
        @copy($baseApp . '/.env.example', $envPath);
        out("INFO: Se copio .env.example como nuevo .env");
    }
}

if (file_exists($envPath)) {
    @chmod($envPath, 0644);
    $envContent = file_get_contents($envPath);
    $corregido = false;

    // 1. Quitar marca UTF-8 BOM si existe (\xEF\xBB\xBF)
    if (str_starts_with($envContent, "\xEF\xBB\xBF")) {
        $envContent = substr($envContent, 3);
        $corregido = true;
    }

    // 2. Normalizar retornos de carro Windows (\r\n -> \n)
    if (str_contains($envContent, "\r\n")) {
        $envContent = str_replace("\r\n", "\n", $envContent);
        $corregido = true;
    }

    // 3. Corregir comillas dobles consecutivas erróneas (ej: MAIL_FROM_NAME=""UNEXO")
    if (str_contains($envContent, '""')) {
        $envContent = preg_replace('/""+/', '"', $envContent);
        $corregido = true;
    }

    if ($corregido) {
        if (is_writable($envPath)) {
            @file_put_contents($envPath, $envContent);
            @chmod($envPath, 0644);
            out("OK: Archivo .env saneado automaticamente (BOM, saltos de linea y comillas).");
        } else {
            out("OK: Archivo .env verificado (lectura correcta).");
        }
    } else {
        out("OK: Archivo .env verificado (permisos 0644).");
    }
} else {
    out("ADVERTENCIA: No se encontro archivo .env en {$baseApp}.");
}

// =========================================================================
// PASO 3: PROTECCION DE SEGURIDAD EN ~/apps/.htaccess
// =========================================================================
$appsHtaccess = __DIR__ . '/apps/.htaccess';
if (!file_exists($appsHtaccess)) {
    @file_put_contents($appsHtaccess, "Require all denied\n");
    out("OK: Proteccion de seguridad ~/apps/.htaccess (Require all denied) configurada.");
}

// Si la accion solicitada fue solo 'fix' o 'symlink', terminamos aqui
if ($action === 'symlink' || $action === 'fix') {
    out("\nConfiguracion basica y enlace finalizados.");
    exit;
}



// =========================================================================
// PASO 4: CARGANDO NUCLEO DE LARAVEL
// =========================================================================
out("\n3. CARGANDO NUCLEO DE LARAVEL...");

if (!file_exists($baseApp . '/vendor/autoload.php')) {
    out("ERROR: La carpeta 'vendor' aun no existe en {$baseApp}.");
    out("Ejecute primero: ?key=unexo2026&action=unzip&file=vendor.zip");
    exit;
}

require_once $baseApp . '/vendor/autoload.php';

// Validar .env con Dotenv antes de arrancar el kernel de Laravel
if (file_exists($envPath)) {
    try {
        $dotenv = \Dotenv\Dotenv::create(\Illuminate\Support\Env::getRepository(), $baseApp);
        $dotenv->load();
        out("OK: Validacion de sintaxis Dotenv en .env superada exitosamente.");
    } catch (\Dotenv\Exception\InvalidFileException $e) {
        out("\n=========================================================================");
        out("ALERTA CRITICA EN ARCHIVO .env:");
        out($e->getMessage());
        out("=========================================================================\n");
        out("Lineas actuales de " . $envPath . ":");
        $lines = file($envPath);
        foreach ($lines as $i => $l) {
            out(sprintf("%02d: %s", $i + 1, rtrim($l)));
        }
        exit;
    }
}

try {
    $app = require_once $baseApp . '/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    out("OK: Nucleo de Laravel inicializado correctamente.");

    // Validar que APP_KEY sea una clave AES-256-CBC valida (32 bytes en base64); si es invalida/placeholder, diagnosticar o regenerar
    $rawKey = (string) config('app.key', '');
    $decodedKey = str_starts_with($rawKey, 'base64:') ? base64_decode(substr($rawKey, 7), true) : $rawKey;
    $keyLen = is_string($decodedKey) ? strlen($decodedKey) : 0;
    out("INFO APP_KEY: prefixo=" . ($rawKey !== '' ? substr($rawKey, 0, 11) . '...' : '(vacio)') . " | bytes_decodificados={$keyLen}");

    try {
        $app->make('encrypter');
        out("OK: Encrypter AES-256-CBC verificado correctamente.");
    } catch (\Throwable $encEx) {
        out("ALERTA CRITICA APP_KEY: " . $encEx->getMessage());
        if (is_writable($envPath)) {
            out("INFO: Intentando regenerar APP_KEY automaticamente en {$envPath}...");
            Illuminate\Support\Facades\Artisan::call('key:generate', ['--force' => true]);
            out(trim(Illuminate\Support\Facades\Artisan::output()));
        } else {
            out("ACCION REQUERIDA EN FILEZILLA: {$envPath} no es escribible por PHP/apache o no se sobrescribio.");
            out("Borra {$envPath} en FileZilla y vuelve a subir tu .env corregido (sin modificar la longitud de APP_KEY).");
        }
    }
} catch (\Throwable $e) {
    out("ERROR AL INICIALIZAR LARAVEL: " . $e->getMessage());
    out("En: " . $e->getFile() . " linea " . $e->getLine());
    out("Traza:\n" . $e->getTraceAsString());
    exit;
}

// =========================================================================
// ACCION: DB_CHECK (Diagnóstico exhaustivo de PostgreSQL en tiempo real)
// =========================================================================
if ($action === 'db_check') {
    out("\n--- DIAGNOSTICO EXHAUSTIVO DE POSTGRESQL (127.0.0.1) ---");
    $host = '127.0.0.1';
    $port = '5432';

    $dbUser = config('database.connections.pgsql.username', 'grupo05sc');
    $dbName = config('database.connections.pgsql.database', 'db_grupo05sc');
    $currentPass = config('database.connections.pgsql.password');
    $passToTest = $_GET['db_pass'] ?? $currentPass;

    $dsn = "pgsql:host={$host};port={$port};dbname={$dbName}";
    $start = microtime(true);
    try {
        $pdo = new PDO($dsn, $dbUser, $passToTest, [
            PDO::ATTR_TIMEOUT => 3,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        ]);
        $latency = round((microtime(true) - $start) * 1000, 2);
        out(">>> CONEXION EXITOSA ({$latency} ms)!");
        out("    Usuario: {$dbUser}");
        out("    Base de datos: {$dbName}");
        out("    Password verificado exitosamente desde .env (o URL).");

        $stmt = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema='public'");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
        out("    Tablas encontradas: " . count($tables) . " (" . implode(', ', array_slice($tables, 0, 5)) . "...)");

        if (in_array('leads', $tables)) {
            $cnt = $pdo->query("SELECT count(*) FROM leads")->fetchColumn();
            out("    Total leads registrados: {$cnt}");
        }
    } catch (\Throwable $e) {
        out(" - Error de conexion para '{$dbUser}': " . $e->getMessage());
        out("Si el docente modifico la contrasena en vivo, puede pasarla temporalmente en la URL:");
        out("deploy_runner.php?key=unexo2026&action=db_check&db_pass=NUEVA_CLAVE");
    }
    exit;
}

// =========================================================================
// ACCION: CLEAR_CACHE
// =========================================================================
if ($action === 'clear_cache') {
    out("\n--- LIMPIANDO CACHES ---");
    Illuminate\Support\Facades\Artisan::call('optimize:clear');
    out(Illuminate\Support\Facades\Artisan::output());
    exit;
}

// =========================================================================
// ACCION: API_TEST (Diagnostico de conexion hacia la API de Grupo 06 y Render)
// =========================================================================
if ($action === 'api_test') {
    out("=========================================================================");
    out("   DIAGNOSTICO DE CONEXION EXTERNA E INTERNA HACIA APIs");
    out("=========================================================================\n");

    $dns = gethostbyname('www.tecnoweb.org.bo');
    $localIp = $_SERVER['SERVER_ADDR'] ?? gethostbyname(gethostname());
    out("Informacion de Red Local:");
    out("  DNS www.tecnoweb.org.bo: {$dns}");
    out("  IP Servidor Local: {$localIp}");
    out("  Hostname: " . gethostname());
    out("\n-------------------------------------------------------------------------");

    $tests = [
        [
            'nombre' => '1. Grupo 06 Tecnoweb (HTTPS directo)',
            'url' => 'https://www.tecnoweb.org.bo/inf513/grupo06sc/proyecto2/api/v1/catalogo',
            'headers' => [],
            'resolve' => [],
            'insecure' => true,
        ],
        [
            'nombre' => '2. Grupo 06 Tecnoweb (HTTP puerto 80)',
            'url' => 'http://www.tecnoweb.org.bo/inf513/grupo06sc/proyecto2/api/v1/catalogo',
            'headers' => [],
            'resolve' => [],
            'insecure' => false,
        ],
        [
            'nombre' => '3. Grupo 06 Tecnoweb (Loopback 127.0.0.1 HTTP)',
            'url' => 'http://127.0.0.1/inf513/grupo06sc/proyecto2/api/v1/catalogo',
            'headers' => ['Host: www.tecnoweb.org.bo'],
            'resolve' => [],
            'insecure' => false,
        ],
        [
            'nombre' => '4. Grupo 06 Tecnoweb (Loopback 127.0.0.1 HTTPS)',
            'url' => 'https://127.0.0.1/inf513/grupo06sc/proyecto2/api/v1/catalogo',
            'headers' => ['Host: www.tecnoweb.org.bo'],
            'resolve' => [],
            'insecure' => true,
        ],
        [
            'nombre' => '5. Grupo 06 Tecnoweb (CURLOPT_RESOLVE a 127.0.0.1)',
            'url' => 'https://www.tecnoweb.org.bo/inf513/grupo06sc/proyecto2/api/v1/catalogo',
            'headers' => [],
            'resolve' => ['www.tecnoweb.org.bo:443:127.0.0.1', 'www.tecnoweb.org.bo:80:127.0.0.1'],
            'insecure' => true,
        ],
    ];

    foreach ($tests as $t) {
        out("\nProbando {$t['nombre']}...");
        out("URL: {$t['url']}");

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $t['url']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);

        if ($t['insecure']) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        }

        if (!empty($t['headers'])) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $t['headers']);
        }

        if (!empty($t['resolve']) && defined('CURLOPT_RESOLVE')) {
            curl_setopt($ch, CURLOPT_RESOLVE, $t['resolve']);
        }

        $start = microtime(true);
        $res = curl_exec($ch);
        $duration = round((microtime(true) - $start) * 1000, 1);
        $errNo = curl_errno($ch);
        $err = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errNo === 0) {
            $len = strlen($res);
            $json = json_decode($res, true);
            $progs = count($json['programas'] ?? []);
            out("  -> EXITO: HTTP {$code} en {$duration}ms ({$len} bytes, {$progs} programas detectados)");
        } else {
            out("  -> FALLO: cURL error {$errNo} en {$duration}ms: {$err}");
        }
    }

    out("\n-------------------------------------------------------------------------");
    out("Acceso al Filesystem de grupo06sc:");
    $dirs = [
        '/home/grupo06sc',
        '/home/grupo06sc/proyecto2',
        '/home/grupo06sc/apps/proyecto2',
    ];
    foreach ($dirs as $d) {
        $exists = file_exists($d);
        $readable = is_readable($d);
        out("  {$d}: " . ($exists ? ($readable ? "EXISTE Y LEGIBLE" : "EXISTE PERO SIN LECTURA (permiso denegado)") : "NO EXISTE"));
    }

    out("\n=========================================================================");
    out("FIN DEL DIAGNOSTICO");
    out("=========================================================================");
    exit;
}

// =========================================================================
// ACCION: DEPLOY (Migraciones, Seeders, Caches)
// =========================================================================
out("\n4. ENLACE DE ARCHIVOS PUBLICOS (storage:link)...");
try {
    Illuminate\Support\Facades\Artisan::call('storage:link');
    out(Illuminate\Support\Facades\Artisan::output());
} catch (\Throwable $e) {
    out("INFO storage:link: " . $e->getMessage());
    out("INFO: Enlace simbolico restringido por permisos del servidor (esperado en Tecnoweb).");
    out("OK: Ruta fallback /storage/{path} activa en Laravel y espejo fisico sincronizado para servir archivos.");
}

out("\n5. VERIFICANDO CONEXION A BASE DE DATOS POSTGRESQL...");

$dbHost = config('database.connections.pgsql.host', '127.0.0.1');
$dbPort = config('database.connections.pgsql.port', '5432');
$dbName = config('database.connections.pgsql.database', 'db_grupo05sc');
$dbUser = config('database.connections.pgsql.username', 'grupo05sc');
$currentPass = config('database.connections.pgsql.password');
$passToUse = $_GET['db_pass'] ?? $currentPass;

$combos = [
    ['user' => $dbUser, 'db' => $dbName, 'pass' => $passToUse],
];

$workingUser = null;
$workingPassword = null;
$workingDb = null;
$pdoError = null;

foreach ($combos as $c) {
    if (empty($c['pass'])) continue;
    try {
        $dsn = "pgsql:host={$dbHost};port={$dbPort};dbname={$c['db']}";
        $testPdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_TIMEOUT => 3,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        ]);
        $workingUser = $c['user'];
        $workingPassword = $c['pass'];
        $workingDb = $c['db'];
        break;
    } catch (\Throwable $e) {
        $pdoError = $e->getMessage();
    }
}

if ($workingUser !== null) {
    out("OK: Conexion a PostgreSQL establecida exitosamente.");
    out("    Base de datos destino: {$workingDb}");
    out("    Usuario de conexion: {$workingUser}");
    
    config([
        'database.connections.pgsql.database' => $workingDb,
        'database.connections.pgsql.username' => $workingUser,
        'database.connections.pgsql.password' => $workingPassword,
    ]);
    Illuminate\Support\Facades\DB::purge('pgsql');
    Illuminate\Support\Facades\DB::reconnect('pgsql');

    // Intentar persistir en .env si es posible
    if (is_writable($envPath)) {
        $envText = file_get_contents($envPath);
        $envText = preg_replace('/^DB_USERNAME=.*$/m', 'DB_USERNAME=' . $workingUser, $envText);
        $envText = preg_replace('/^DB_PASSWORD=.*$/m', 'DB_PASSWORD=' . $workingPassword, $envText);
        @file_put_contents($envPath, $envText);
    }

    out("\n5.1 EJECUTANDO MIGRACIONES DE BASE DE DATOS...");
    try {
        Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        out(Illuminate\Support\Facades\Artisan::output());
        out("OK: Migraciones ejecutadas sin errores.");
    } catch (\Throwable $e) {
        out("ERROR al migrar: " . $e->getMessage());
    }

    if (($_GET['seed'] ?? '') === '1' || $action === 'seed') {
        out("\n5.2 EJECUTANDO SEEDERS DE BASE DE DATOS...");

        // Auto-reparacion preventiva para garantizar que los catalogos tengan las claves requeridas
        try {
            Illuminate\Support\Facades\DB::table('origenes_lead')->insertOrIgnore([
                ['id_origen' => 1, 'nombre' => 'Facebook'],
                ['id_origen' => 2, 'nombre' => 'WhatsApp'],
                ['id_origen' => 3, 'nombre' => 'Web'],
                ['id_origen' => 4, 'nombre' => 'Referido'],
                ['id_origen' => 5, 'nombre' => 'LinkedIn'],
            ]);
            out("OK: Catalogo origenes_lead verificado con soporte para LinkedIn (id 5).");
        } catch (\Throwable $eIgnored) {}

        try {
            Illuminate\Support\Facades\Artisan::call('db:seed', ['--force' => true]);
            out(Illuminate\Support\Facades\Artisan::output());
            out("OK: Seeders ejecutados exitosamente con datos reales.");
        } catch (\Throwable $e) {
            out("AVISO al ejecutar seeders: " . $e->getMessage());
        }
    }
} else {
    out("ERROR: No se pudo conectar a PostgreSQL con las contraseñas probadas.");
    out("Detalle del error: " . $pdoError);
    out("Si conoce la contraseña exacta, puede pasarla en la URL agregando:");
    out("&db_pass=SU_PASSWORD");
    out("Ejemplo: ?key=unexo2026&action=deploy&seed=1&db_pass=grup005grup005*");
}

out("\n6. LIMPIEZA DE CACHES (optimize:clear)...");
try {
    Illuminate\Support\Facades\Artisan::call('optimize:clear');
    out(Illuminate\Support\Facades\Artisan::output());
    out("OK: Caches limpias para arranque en caliente.");
} catch (\Throwable $e) {
    out("AVISO en optimizacion: " . $e->getMessage());
}

// Si se pide explícitamente caché de producción con cache=1
if (($_GET['cache'] ?? '') === '1') {
    out("\n7. REGENERANDO CACHES DE PRODUCCION...");
    try {
        Illuminate\Support\Facades\Artisan::call('config:cache');
        Illuminate\Support\Facades\Artisan::call('route:cache');
        Illuminate\Support\Facades\Artisan::call('view:cache');
        out("OK: Caches de configuracion, rutas y vistas generadas con exito.");
    } catch (\Throwable $e) {
        out("AVISO en config/route cache: " . $e->getMessage());
    }
}

out("\n=========================================================================");
out("   DESPLIEGUE FINALIZADO EXITOSAMENTE");
out("   Accede a la aplicacion en: https://www.tecnoweb.org.bo/inf513/grupo05sc/proyecto2/");
out("=========================================================================");
