<?php
session_start();

if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

include_once "../../config/db.php";

$activePage = 'asistencias';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];
?>

<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Escanear | I.E.P. Ciencias - Tacna</title>
    <link rel="icon" type="image/png" href="../../principal_colegio.png">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../../assets/css/estilos.css">
    <style>
        html, body { margin: 0 !important; padding: 0 !important; background: #f4f6f9 !important; height: 100% !important; overflow: hidden !important; }
        .app-container { display: block !important; height: 100vh !important; width: 100vw !important; margin: 0 !important; padding: 0 !important; position: relative !important; }

        .sidebar { position: fixed !important; top: 0 !important; left: 0 !important; width: 260px !important; height: 100vh !important; background: linear-gradient(180deg, #1f2937 0%, #111827 100%) !important; color: #e5e7eb !important; display: flex !important; flex-direction: column !important; overflow-y: auto !important; border-right: 1px solid #1f2937 !important; z-index: 1050 !important; }
        .sidebar::-webkit-scrollbar { width: 6px; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(220, 53, 69, 0.5); border-radius: 3px; }

        .sidebar-header, .offcanvas-header.sidebar-header { padding: 24px 20px 20px; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.06); background: rgba(0, 0, 0, 0.15); }
        .sidebar-header .logo-colegio, .offcanvas-header .logo-colegio { width: 70px; height: 70px; object-fit: contain; background: #ffffff; border-radius: 50%; padding: 6px; box-shadow: 0 4px 12px rgba(220, 53, 69, 0.35); }
        .sidebar-header h5, .offcanvas-header h5 { color: #ffffff; font-size: 0.9rem; font-weight: 700; letter-spacing: 0.05em; margin: 0; }
        .sidebar-header p, .offcanvas-header p { color: #dc3545; font-size: 0.75rem; font-weight: 700; letter-spacing: 0.15em; margin: 6px 0 0; text-transform: uppercase; }

        .sidebar .nav, .offcanvas .nav { padding: 16px 10px; flex: 1; }
        .sidebar .nav-link, .offcanvas .nav-link { display: flex; align-items: center; gap: 14px; color: #cbd5e1; font-size: 1rem; font-weight: 500; padding: 12px 16px; border-radius: 10px; margin-bottom: 4px; position: relative; transition: all 0.25s ease; text-decoration: none; }
        .sidebar .nav-link i, .offcanvas .nav-link i { font-size: 1.25rem; width: 24px; text-align: center; color: #9ca3af; transition: all 0.25s ease; }
        .sidebar .nav-link:hover, .offcanvas .nav-link:hover { background: rgba(255, 255, 255, 0.06); color: #ffffff; transform: translateX(3px); }
        .sidebar .nav-link:hover i, .offcanvas .nav-link:hover i { color: #dc3545; }
        .sidebar .nav-link.active, .offcanvas .nav-link.active { background: linear-gradient(90deg, rgba(220, 53, 69, 0.18), rgba(220, 53, 69, 0.04)); color: #ffffff; font-weight: 600; }
        .sidebar .nav-link.active i, .offcanvas .nav-link.active i { color: #dc3545; }
        .sidebar .nav-link.active::before { content: ''; position: absolute; left: -10px; top: 8px; bottom: 8px; width: 4px; background: #dc3545; border-radius: 0 4px 4px 0; }

        .sidebar .nav-link.ms-3, .offcanvas .nav-link.ms-3 { font-size: 0.9rem; padding: 10px 14px; margin-left: 24px !important; margin-bottom: 2px; color: #94a3b8; }
        .sidebar .nav-link.ms-3 i, .offcanvas .nav-link.ms-3 i { font-size: 1rem; width: 20px; }
        .sidebar .nav-link.ms-3.active, .offcanvas .nav-link.ms-3.active { background: rgba(220, 53, 69, 0.12); color: #ffffff; }
        .sidebar .nav-link.ms-3.active::before { display: none; }

        .content { margin-left: 260px !important; padding: 24px !important; width: calc(100vw - 260px) !important; height: 100vh !important; overflow-y: auto !important; overflow-x: hidden !important; background: #f4f6f9 !important; }

        .offcanvas { background: linear-gradient(180deg, #1f2937 0%, #111827 100%); border-right: none; width: 280px; }
        .offcanvas-header { background: rgba(0, 0, 0, 0.15); border-bottom: 1px solid rgba(255, 255, 255, 0.06); padding: 24px 20px; }
        .offcanvas .btn-close-white { position: absolute; top: 14px; right: 14px; }

        @media (max-width: 768px) { .content { margin-left: 0 !important; width: 100vw !important; padding: 15px !important; } }

        .qr-card { border: none; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.08); background: #ffffff; }
        #reader { width: 100%; max-width: 500px; margin: 0 auto; border-radius: 15px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.1); border: 2px solid #f1f1f1; background: #000; }
        #reader__dashboard_section_csr button { background-color: #dc3545 !important; color: white !important; border: none !important; border-radius: 8px !important; padding: 10px 20px !important; font-weight: 600 !important; transition: 0.3s; }
        #reader__dashboard_section_csr button:hover { background-color: #c82333 !important; transform: translateY(-2px); box-shadow: 0 4px 10px rgba(220, 53, 69, 0.3); }
        #result { transition: all 0.4s ease-in-out; border-radius: 10px; padding: 15px; font-size: 1.1rem; font-weight: 600; margin-top: 20px; display: flex; align-items: center; justify-content: center; gap: 8px; }
        .status-presente { background: #e8f5e9; color: #2e7d32; border: 2px solid #a5d6a7; }
        .status-tarde { background: #fff9c4; color: #f57f17; border: 2px solid #fff59d; }
        .status-error { background: #ffebee; color: #c62828; border: 2px solid #ef9a9a; }
        .status-processing { background: #e3f2fd; color: #1565c0; border: 2px solid #90caf9; }
        .scanner-status { padding: 10px 20px; margin: 0 auto 20px auto; border-radius: 30px; display: inline-flex; align-items: center; gap: 8px; font-weight: 600; font-size: 0.9rem; transition: 0.3s; }
        .scanner-ready { background: #f8f9fa; color: #495057; border: 1px solid #dee2e6; }
        .scanner-error { background: #ffebee; color: #c62828; border: 1px solid #ef9a9a; }
        .feature-card { background: #f8f9fa; border-radius: 10px; padding: 15px 20px; height: 100%; display: flex; align-items: center; gap: 15px; transition: all 0.3s ease; border: 1px solid #eaeaea; }
        .feature-card:hover { background: #ffffff; box-shadow: 0 5px 15px rgba(0,0,0,0.05); border-color: #dee2e6; transform: translateY(-2px); }
        .feature-icon { font-size: 1.6rem; color: #dc3545; display: flex; align-items: center; justify-content: center; width: 45px; height: 45px; background: #fff; border-radius: 50%; box-shadow: 0 2px 5px rgba(0,0,0,0.05); flex-shrink: 0; }
        .feature-text h6 { margin: 0 0 2px 0; font-weight: 700; color: #333; font-size: 0.95rem; }
        .feature-text p { margin: 0; font-size: 0.8rem; color: #6c757d; }
        .debug-info { background: #1e1e1e; color: #4caf50; font-family: 'Courier New', monospace; border-radius: 10px; padding: 15px; margin-top: 15px; font-size: 12px; display: none; text-align: left; max-height: 200px; overflow-y: auto; }

        .btn-logout { background:#dc3545; border:none; color:#fff; border-radius:50rem; padding:10px 24px; font-weight:600; box-shadow:0 4px 12px rgba(220,53,69,.3); transition:all .25s ease; }
        .btn-logout:hover { background:#c82333; color:#fff; transform:translateY(-2px); box-shadow:0 6px 16px rgba(220,53,69,.45); }
    </style>
</head>
<body>
    <div class="app-container">
        <aside class="sidebar d-none d-md-block">
            <div class="sidebar-header">
                <div class="header-brand">
                    <img src="../../principal_colegio.png" alt="Logo Colegio Ciencias" class="logo-colegio">
                    <h5>I.E.P. CIENCIAS - TACNA</h5>
                </div>
                <p class="mb-0 mt-1">Administrador</p>
            </div>
            <nav class="nav flex-column">
                <a class="nav-link <?= $activePage == 'dashboard' ? 'active' : '' ?>" href="../dashboard.php"><i class="bi bi-house-door"></i> Panel</a>
                <a class="nav-link <?= $activePage == 'usuarios' ? 'active' : '' ?>" href="../usuarios/"><i class="bi bi-person-lock"></i> Usuarios</a>
                <a class="nav-link <?= $activePage == 'profesores' ? 'active' : '' ?>" href="../profesores/"><i class="bi bi-person-badge"></i> Profesores</a>
                <a class="nav-link <?= $activePage == 'estudiantes' ? 'active' : '' ?>" href="../estudiantes/"><i class="bi bi-people"></i> Estudiantes</a>
                <a class="nav-link <?= $activePage == 'materias' ? 'active' : '' ?>" href="../materias/"><i class="bi bi-journal-bookmark"></i> Materias</a>
                <a class="nav-link <?= $activePage == 'horarios' ? 'active' : '' ?>" href="../horarios/"><i class="bi bi-clock-history"></i> Horarios</a>
                <a class="nav-link" href="#asistencias-submenu" data-bs-toggle="collapse"><i class="bi bi-calendar-check"></i> Asistencias</a>
                <div class="collapse show" id="asistencias-submenu">
                    <a href="../asistencia_qr/index.php" class="nav-link ms-3"><i class="bi bi-person-vcard"></i> Carnets</a>
                    <a href="../asistencia_qr/escanear.php" class="nav-link ms-3 active"><i class="bi bi-upc-scan"></i> Escanear</a>
                    <a href="../asistencia_qr/ver.php" class="nav-link ms-3"><i class="bi bi-card-list"></i> Registros</a>
                </div>
                <a class="nav-link <?= $activePage == 'notas' ? 'active' : '' ?>" href="../notas/"><i class="bi bi-pencil-square"></i> Notas</a>
                <a class="nav-link <?= $activePage == 'boletas' ? 'active' : '' ?>" href="../boletas/"><i class="bi bi-file-earmark-text"></i> Libretas</a>
            </nav>
        </aside>

        <main class="content">
            <header class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-upc-scan"></i> ESCANEO DE QRS</h2>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../../login/logout.php" class="btn btn-logout rounded-pill px-3 px-md-4">Cerrar sesión</a>
                    <button class="btn btn-danger d-md-none rounded-circle" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu" aria-controls="sidebarMenu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>

            <div class="card qr-card">
                <div class="card-body p-4 p-md-5">
                    <div class="row justify-content-center">
                        <div class="col-md-10 col-lg-8">
                            <div class="text-center mb-4">
                                <h4 class="card-title fw-bold text-danger mb-2"><i class="bi bi-upc-scan"></i> Lector QR</h4>
                                <p class="text-muted mb-0">Apunta la cámara al código QR de un estudiante o profesor para registrar asistencia.</p>
                            </div>
                            <div class="text-center">
                                <div id="scannerStatus" class="scanner-status scanner-ready">
                                    <i class="bi bi-camera-video"></i> Iniciando cámara...
                                </div>
                            </div>
                            <div id="reader" class="mb-4"></div>
                            <div id="result" class="d-none text-center"></div>
                            <div class="debug-info" id="debugInfo">
                                <strong><i class="bi bi-terminal"></i> Consola:</strong>
                                <div id="debugContent" class="mt-2"></div>
                            </div>
                            <div class="text-center mb-4">
                                <button class="btn btn-sm btn-link text-muted text-decoration-none" onclick="toggleDebug()">
                                    <i class="bi bi-terminal"></i> Ver consola de eventos
                                </button>
                            </div>
                            <div class="row g-3 mt-2">
                                <div class="col-md-4">
                                    <div class="feature-card">
                                        <div class="feature-icon"><i class="bi bi-lightning-charge"></i></div>
                                        <div class="feature-text"><h6>Rápido</h6><p>Escaneo instantáneo</p></div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="feature-card">
                                        <div class="feature-icon"><i class="bi bi-shield-lock"></i></div>
                                        <div class="feature-text"><h6>Seguro</h6><p>Datos protegidos</p></div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="feature-card">
                                        <div class="feature-icon"><i class="bi bi-arrow-repeat"></i></div>
                                        <div class="feature-text"><h6>Automático</h6><p>Reinicio continuo</p></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div class="offcanvas offcanvas-start d-md-none" tabindex="-1" id="sidebarMenu">
        <div class="offcanvas-header sidebar-header flex-column">
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
            <div class="header-brand">
                <img src="../../principal_colegio.png" alt="Logo Colegio" class="logo-colegio">
                <h5>I.E.P. CIENCIAS - TACNA</h5>
            </div>
            <p class="mb-0 mt-1">Administrador</p>
        </div>
        <div class="offcanvas-body p-0">
            <nav class="nav flex-column">
                <a class="nav-link <?= $activePage == 'dashboard' ? 'active' : '' ?>" href="../dashboard.php"><i class="bi bi-house-door"></i> Panel</a>
                <a class="nav-link <?= $activePage == 'usuarios' ? 'active' : '' ?>" href="../usuarios/"><i class="bi bi-person-lock"></i> Usuarios</a>
                <a class="nav-link <?= $activePage == 'profesores' ? 'active' : '' ?>" href="../profesores/"><i class="bi bi-person-badge"></i> Profesores</a>
                <a class="nav-link <?= $activePage == 'estudiantes' ? 'active' : '' ?>" href="../estudiantes/"><i class="bi bi-people"></i> Estudiantes</a>
                <a class="nav-link <?= $activePage == 'materias' ? 'active' : '' ?>" href="../materias/"><i class="bi bi-journal-bookmark"></i> Materias</a>
                <a class="nav-link <?= $activePage == 'horarios' ? 'active' : '' ?>" href="../horarios/"><i class="bi bi-clock-history"></i> Horarios</a>

                <a class="nav-link" href="#asistencias-submenu-mobile" data-bs-toggle="collapse"><i class="bi bi-calendar-check"></i> Asistencias</a>
                <div class="collapse show" id="asistencias-submenu-mobile">
                    <a href="../asistencia_qr/index.php" class="nav-link ms-3"><i class="bi bi-person-vcard"></i> Carnets</a>
                    <a href="../asistencia_qr/escanear.php" class="nav-link ms-3 active"><i class="bi bi-upc-scan"></i> Escanear</a>
                    <a href="../asistencia_qr/ver.php" class="nav-link ms-3"><i class="bi bi-card-list"></i> Registros</a>
                </div>

                <a class="nav-link <?= $activePage == 'notas' ? 'active' : '' ?>" href="../notas/"><i class="bi bi-pencil-square"></i> Notas</a>
                <a class="nav-link <?= $activePage == 'boletas' ? 'active' : '' ?>" href="../boletas/"><i class="bi bi-file-earmark-text"></i> Libretas</a>
            </nav>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
    <script>
        const PHP_SCANNER_URL = 'escanear_procesar_datos.php';
        const CSRF_TOKEN      = <?= json_encode($csrf_token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const resultDiv       = document.getElementById('result');
        const scannerStatus   = document.getElementById('scannerStatus');
        const debugInfo       = document.getElementById('debugInfo');
        const debugContent    = document.getElementById('debugContent');
        let html5QrcodeScanner;
        let isDebugVisible = false;

        function toggleDebug() {
            isDebugVisible = !isDebugVisible;
            debugInfo.style.display = isDebugVisible ? 'block' : 'none';
            updateDebugInfo('Consola ' + (isDebugVisible ? 'activada' : 'desactivada'));
        }

        function updateDebugInfo(message) {
            if (isDebugVisible) {
                const timestamp = new Date().toLocaleTimeString();
                const linea = document.createElement('div');
                linea.textContent = `[${timestamp}] ${message}`;
                debugContent.appendChild(linea);
                debugInfo.scrollTop = debugInfo.scrollHeight;
            }
        }

        function updateScannerStatus(message, isError = false) {
            scannerStatus.className = `scanner-status ${isError ? 'scanner-error' : 'scanner-ready'}`;
            scannerStatus.innerHTML = '';

            const icon = document.createElement('i');
            icon.className = isError
                ? 'bi bi-exclamation-triangle-fill'
                : 'bi bi-camera-video-fill';
            scannerStatus.appendChild(icon);

            const span = document.createElement('span');
            span.textContent = ' ' + message;
            scannerStatus.appendChild(span);
        }

        function mostrarMensaje(mensaje, tipo, iconName = null) {
            let icono = 'bi-x-circle-fill';

            if (tipo === 'ok') {
                resultDiv.className = 'status-presente';
                icono = iconName || 'bi-check-circle-fill';
            } else if (tipo === 'tarde') {
                resultDiv.className = 'status-tarde';
                icono = iconName || 'bi-clock-fill';
            } else if (tipo === 'processing') {
                resultDiv.className = 'status-processing';
                icono = 'bi-hourglass-split';
            } else {
                resultDiv.className = 'status-error';
                icono = iconName || 'bi-x-circle-fill';
            }

            resultDiv.innerHTML = '';

            const icon = document.createElement('i');
            icon.className = 'bi ' + icono;
            resultDiv.appendChild(icon);

            const span = document.createElement('span');
            span.textContent = mensaje;
            resultDiv.appendChild(span);

            resultDiv.classList.remove('d-none');

            if (tipo !== 'processing') {
                setTimeout(() => {
                    resultDiv.classList.add('d-none');
                    resultDiv.innerHTML = '';
                    if (html5QrcodeScanner) {
                        try { html5QrcodeScanner.resume(); } catch (e) { /* noop */ }
                    }
                }, 3500);
            }
        }

        function onScanSuccess(decodedText) {
            if (html5QrcodeScanner) {
                try { html5QrcodeScanner.pause(true); } catch (e) { /* noop */ }
            }

            console.log('QR escaneado:', decodedText);
            updateDebugInfo('QR escaneado: ' + decodedText);
            mostrarMensaje('Procesando QR...', 'processing');

            const url = `${PHP_SCANNER_URL}?data=${encodeURIComponent(decodedText)}&csrf=${encodeURIComponent(CSRF_TOKEN)}&t=${Date.now()}`;
            updateDebugInfo('Enviando petición a: ' + url);

            fetch(url)
                .then(res => {
                    updateDebugInfo(`Respuesta HTTP: ${res.status} ${res.statusText}`);
                    if (!res.ok) {
                        throw new Error(`HTTP ${res.status} - ${res.statusText}`);
                    }
                    return res.json();
                })
                .then(result => {
                    console.log('Respuesta del servidor:', result);
                    updateDebugInfo('Respuesta JSON: ' + JSON.stringify(result));

                    if (result.success) {
                        const tipo = result.estado === 'Tarde' ? 'tarde' : 'ok';
                        mostrarMensaje(result.message || 'Asistencia registrada', tipo, result.icon);
                    } else {
                        mostrarMensaje(result.message || 'Error al registrar asistencia', 'error', result.icon);
                    }
                })
                .catch(error => {
                    console.error('Error en fetch:', error);
                    updateDebugInfo('Error en fetch: ' + error.message);

                    let errorMessage = 'Error de conexión con el servidor';
                    let iconName = 'bi-wifi-off';

                    if (error.message.includes('Failed to fetch')) {
                        errorMessage = 'No se pudo conectar al servidor. Verifica escanear_procesar_datos.php.';
                        iconName = 'bi-plug';
                    } else if (error.message.includes('HTTP')) {
                        errorMessage = 'Error del servidor: ' + error.message;
                        iconName = 'bi-server';
                    } else if (error.message.includes('JSON')) {
                        errorMessage = 'Respuesta inválida del servidor';
                        iconName = 'bi-file-earmark-x';
                    }
                    mostrarMensaje(errorMessage, 'error', iconName);
                });
        }

        function onScanError(error) {
            if (!error.includes('No MultiFormat Readers configured')) {
                console.warn('Error de escaneo:', error);
                updateDebugInfo('Error de escaneo: ' + error);
            }
        }

        function initScanner() {
            try {
                if (typeof Html5QrcodeScanner === 'undefined') {
                    throw new Error('La librería HTML5 QR Code no se cargó correctamente');
                }

                updateScannerStatus('Inicializando cámara...', false);

                html5QrcodeScanner = new Html5QrcodeScanner(
                    'reader',
                    { fps: 10, qrbox: { width: 250, height: 250 } },
                    false
                );

                html5QrcodeScanner.render(onScanSuccess, onScanError);
                console.log('Scanner inicializado correctamente');
                updateDebugInfo('Scanner inicializado correctamente');
                updateScannerStatus('Cámara lista - Apunta al código QR', false);
            } catch (error) {
                console.error('Error al inicializar scanner:', error);
                updateDebugInfo('Error al inicializar scanner: ' + error.message);
                updateScannerStatus('Error: ' + error.message, true);
                mostrarMensaje('Error al inicializar el escáner QR', 'error', 'bi-camera-video-off');
            }
        }

        function checkScannerFile() {
            fetch(`${PHP_SCANNER_URL}?ping=1&csrf=${encodeURIComponent(CSRF_TOKEN)}`)
                .then(response => {
                    if (!response.ok) throw new Error(`Archivo no encontrado: ${PHP_SCANNER_URL}`);
                    return response.text();
                })
                .then(() => updateDebugInfo('Archivo scanner verificado correctamente'))
                .catch(error => {
                    console.error('Error verificando archivo scanner:', error);
                    updateDebugInfo('ERROR: ' + error.message);
                    updateScannerStatus('Error: Archivo no encontrado', true);
                    mostrarMensaje('El archivo escanear_procesar_datos.php no está accesible', 'error', 'bi-file-earmark-x');
                });
        }

        window.addEventListener('DOMContentLoaded', () => {
            console.log('Página cargada, inicializando scanner...');
            updateDebugInfo('Página cargada, inicializando componentes...');
            checkScannerFile();
            setTimeout(initScanner, 1000);
        });

        window.addEventListener('error', function (e) {
            console.error('Error global:', e.error);
            updateDebugInfo('Error global: ' + e.message);
        });
    </script>
</body>
</html>