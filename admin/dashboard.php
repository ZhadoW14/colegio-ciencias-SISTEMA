<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../login/login.php");
    exit();
}
require_once "../config/db.php";

function contar($conn, $tabla, $cond = "")
{
    if (!$conn instanceof mysqli) {
        return 0;
    }
    $sql = "SELECT COUNT(*) FROM `$tabla` $cond";
    $res = $conn->query($sql);
    if (!$res) {
        error_log("contar() falló para tabla $tabla: " . $conn->error);
        return 0;
    }
    $fila = $res->fetch_row();
    $res->free();
    return $fila[0] ?? 0;
}

$total_estudiantes = contar($conn, "estudiantes");
$total_profesores = contar($conn, "profesores");
$total_materias = contar($conn, "materias");
$total_usuarios = contar($conn, "usuarios");
$total_archivos = contar($conn, "archivos");

$asistencias_hoy = 0;
$check_asistencias = $conn->query("SHOW TABLES LIKE 'asistencias'");
if ($check_asistencias && $check_asistencias->num_rows > 0) {
    $asistencias_hoy = contar($conn, "asistencias", "WHERE DATE(fecha) = CURDATE()");
}

$activePage = 'dashboard';
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Panel | I.E.P. Ciencias - Tacna</title>
    <link rel="icon" type="image/png" href="../principal_colegio.png">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/estilos.css">
    <style>
    html,
    body {
        margin: 0 !important;
        padding: 0 !important;
        background: #f4f6f9 !important;
        height: 100% !important;
        overflow: hidden !important;
    }

    .app-container {
        display: block !important;
        height: 100vh !important;
        width: 100vw !important;
        margin: 0 !important;
        padding: 0 !important;
        position: relative !important;
    }

    .sidebar {
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        width: 260px !important;
        height: 100vh !important;
        background: linear-gradient(180deg, #1f2937 0%, #111827 100%) !important;
        color: #e5e7eb !important;
        display: flex !important;
        flex-direction: column !important;
        overflow-y: auto !important;
        border-right: 1px solid #1f2937 !important;
        z-index: 1050 !important;
    }

    .sidebar::-webkit-scrollbar {
        width: 6px;
    }

    .sidebar::-webkit-scrollbar-thumb {
        background: rgba(220, 53, 69, 0.5);
        border-radius: 3px;
    }

    .sidebar-header,
    .offcanvas-header.sidebar-header {
        padding: 24px 20px 20px;
        text-align: center;
        border-bottom: 1px solid rgba(255, 255, 255, 0.06);
        background: rgba(0, 0, 0, 0.15);
    }

    .sidebar-header .logo-colegio,
    .offcanvas-header .logo-colegio {
        width: 70px;
        height: 70px;
        object-fit: contain;
        background: #ffffff;
        border-radius: 50%;
        padding: 6px;
        box-shadow: 0 4px 12px rgba(220, 53, 69, 0.35);
    }

    .sidebar-header h5,
    .offcanvas-header h5 {
        color: #ffffff;
        font-size: 0.9rem;
        font-weight: 700;
        letter-spacing: 0.05em;
        margin: 0;
    }

    .sidebar-header p,
    .offcanvas-header p {
        color: #dc3545;
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.15em;
        margin: 6px 0 0;
        text-transform: uppercase;
    }

    .sidebar .nav,
    .offcanvas .nav {
        padding: 16px 10px;
        flex: 1;
    }

    .sidebar .nav-link,
    .offcanvas .nav-link {
        display: flex;
        align-items: center;
        gap: 14px;
        color: #cbd5e1;
        font-size: 1rem;
        font-weight: 500;
        padding: 12px 16px;
        border-radius: 10px;
        margin-bottom: 4px;
        position: relative;
        transition: all 0.25s ease;
        text-decoration: none;
    }

    .sidebar .nav-link i,
    .offcanvas .nav-link i {
        font-size: 1.25rem;
        width: 24px;
        text-align: center;
        color: #9ca3af;
        transition: all 0.25s ease;
    }

    .sidebar .nav-link:hover,
    .offcanvas .nav-link:hover {
        background: rgba(255, 255, 255, 0.06);
        color: #ffffff;
        transform: translateX(3px);
    }

    .sidebar .nav-link:hover i,
    .offcanvas .nav-link:hover i {
        color: #dc3545;
    }

    .sidebar .nav-link.active,
    .offcanvas .nav-link.active {
        background: linear-gradient(90deg, rgba(220, 53, 69, 0.18), rgba(220, 53, 69, 0.04));
        color: #ffffff;
        font-weight: 600;
    }

    .sidebar .nav-link.active i,
    .offcanvas .nav-link.active i {
        color: #dc3545;
    }

    .sidebar .nav-link.active::before {
        content: '';
        position: absolute;
        left: -10px;
        top: 8px;
        bottom: 8px;
        width: 4px;
        background: #dc3545;
        border-radius: 0 4px 4px 0;
    }

    .sidebar .nav-link.ms-3,
    .offcanvas .nav-link.ms-3 {
        font-size: 0.9rem;
        padding: 10px 14px;
        margin-left: 24px !important;
        margin-bottom: 2px;
        color: #94a3b8;
    }

    .sidebar .nav-link.ms-3 i,
    .offcanvas .nav-link.ms-3 i {
        font-size: 1rem;
        width: 20px;
    }

    .sidebar .nav-link.ms-3.active,
    .offcanvas .nav-link.ms-3.active {
        background: rgba(220, 53, 69, 0.12);
        color: #ffffff;
    }

    .sidebar .nav-link.ms-3.active::before {
        display: none;
    }

    .content {
        margin-left: 260px !important;
        padding: 24px !important;
        width: calc(100vw - 260px) !important;
        height: 100vh !important;
        overflow-y: auto !important;
        overflow-x: hidden !important;
        background: #f4f6f9 !important;
    }

    .offcanvas {
        background: linear-gradient(180deg, #1f2937 0%, #111827 100%);
        border-right: none;
        width: 280px;
    }

    .offcanvas-header {
        background: rgba(0, 0, 0, 0.15);
        border-bottom: 1px solid rgba(255, 255, 255, 0.06);
        padding: 24px 20px;
    }

    .offcanvas .btn-close-white {
        position: absolute;
        top: 14px;
        right: 14px;
    }

    @media (max-width: 768px) {
        .content {
            margin-left: 0 !important;
            width: 100vw !important;
            padding: 15px !important;
        }
    }

    .boletas-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 5px 25px rgba(0, 0, 0, 0.05);
    }

    .form-section {
        background: #ffffff;
        border: 1px solid #eaeaea;
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 20px;
    }

    .btn-logout {
        background: #dc3545;
        border: none;
        color: #fff;
        border-radius: 50rem;
        padding: 10px 24px;
        font-weight: 600;
        box-shadow: 0 4px 12px rgba(220, 53, 69, .3);
        transition: all .25s ease;
    }

    .btn-logout:hover {
        background: #c82333;
        color: #fff;
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(220, 53, 69, .45);
    }

    .section-title {
        color: #1f2937;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 0;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .section-title i {
        color: #dc3545;
    }

    .section-title-rojo {
        color: #dc3545 !important;
        font-weight: 800 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.05em;
    }

    .section-title-rojo i {
        color: #dc3545 !important;
    }

    .welcome-banner {
        background: linear-gradient(135deg, #1f2937 0%, #111827 100%);
        color: #fff;
        border-radius: 15px;
        padding: 24px 28px;
        margin-bottom: 22px;
        box-shadow: 0 5px 25px rgba(0, 0, 0, 0.08);
        position: relative;
        overflow: hidden;
    }

    .welcome-banner::after {
        content: '';
        position: absolute;
        right: -40px;
        top: -40px;
        width: 180px;
        height: 180px;
        background: radial-gradient(circle, rgba(220, 53, 69, 0.25) 0%, transparent 70%);
        border-radius: 50%;
    }

    .welcome-banner h2 {
        font-weight: 700;
        font-size: 1.4rem;
        margin-bottom: 4px;
        color: #ffffff;
    }

    .welcome-banner p {
        margin: 0;
        color: #cbd5e1;
        font-size: 0.9rem;
    }

    .welcome-banner .banner-logo {
        width: 55px;
        height: 55px;
        object-fit: contain;
        background: #ffffff;
        border-radius: 50%;
        padding: 6px;
        box-shadow: 0 4px 12px rgba(220, 53, 69, 0.35);
    }

    .dash-box {
        background: #ffffff;
        border: 1px solid #eaeaea;
        border-radius: 10px;
        padding: 16px;
        display: flex;
        align-items: center;
        gap: 14px;
        transition: 0.25s;
        height: 100%;
        text-decoration: none;
        color: inherit;
    }

    .dash-box:hover {
        border-color: #1f2937;
        color: inherit;
    }

    .dash-box .icon-box {
        width: 48px;
        height: 48px;
        border-radius: 10px;
        background: linear-gradient(135deg, #1f2937 0%, #111827 100%);
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.3rem;
        flex-shrink: 0;
    }

    .dash-box .icon-box.rojo {
        background: linear-gradient(135deg, #1f2937 0%, #111827 100%);
    }

    .dash-box .meta {
        flex: 1;
    }

    .dash-box .meta .value {
        font-size: 1.5rem;
        font-weight: 800;
        color: #1f2937;
        line-height: 1;
    }

    .dash-box .meta .label {
        font-size: 0.78rem;
        color: #6c757d;
        text-transform: uppercase;
        font-weight: 600;
        letter-spacing: 0.04em;
        margin-top: 2px;
    }

    .btn-quick-action {
        background: #ffffff;
        border: 1px solid #eaeaea;
        border-radius: 10px;
        padding: 16px;
        text-align: center;
        color: #1e293b;
        text-decoration: none;
        display: block;
        transition: 0.25s ease;
        height: 100%;
    }

    .btn-quick-action i {
        color: #dc3545;
        transition: 0.25s;
    }

    .btn-quick-action:hover {
        border-color: #1f2937;
        color: #1f2937;
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(31, 41, 55, 0.12);
    }

    .btn-quick-action:hover i {
        color: #1f2937;
    }

    .progress-card {
        background: #ffffff;
        border-radius: 10px;
        padding: 14px;
        border: 1px solid #eaeaea;
    }

    .progress {
        height: 8px;
        border-radius: 10px;
        background: #eef2f7;
    }

    .progress-bar {
        background-color: #1f2937 !important;
        border-radius: 10px;
    }

    .progress-bar.progress-rojo {
        background-color: #dc3545 !important;
    }

    .alert-sistema {
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        color: #166534;
        border-radius: 10px;
        padding: 10px 14px;
        font-size: 0.88rem;
    }

    .alert-sistema i {
        color: #16a34a;
    }
    </style>
</head>

<body>
    <div class="app-container">
        <aside class="sidebar d-none d-md-block">
            <div class="sidebar-header">
                <div class="header-brand">
                    <img src="../principal_colegio.png" alt="Logo Colegio" class="logo-colegio">
                    <h5>I.E.P. CIENCIAS - TACNA</h5>
                </div>
                <p class="mb-0 mt-1">Administrador</p>
            </div>

            <nav class="nav flex-column">
                <a class="nav-link <?= $activePage == 'dashboard' ? 'active' : '' ?>" href="dashboard.php"><i
                        class="bi bi-house-door"></i> Panel</a>
                <a class="nav-link <?= $activePage == 'usuarios' ? 'active' : '' ?>" href="usuarios/"><i
                        class="bi bi-person-lock"></i> Usuarios</a>
                <a class="nav-link <?= $activePage == 'profesores' ? 'active' : '' ?>" href="profesores/"><i
                        class="bi bi-person-badge"></i> Profesores</a>
                <a class="nav-link <?= $activePage == 'estudiantes' ? 'active' : '' ?>" href="estudiantes/"><i
                        class="bi bi-people"></i> Estudiantes</a>
                <a class="nav-link <?= $activePage == 'materias' ? 'active' : '' ?>" href="materias/"><i
                        class="bi bi-journal-bookmark"></i> Materias</a>
                <a class="nav-link <?= $activePage == 'horarios' ? 'active' : '' ?>" href="horarios/"><i
                        class="bi bi-clock-history"></i> Horarios</a>
                <a class="nav-link" href="#asistencias-submenu" data-bs-toggle="collapse"><i
                        class="bi bi-calendar-check"></i> Asistencias</a>
                <div class="collapse" id="asistencias-submenu">
                    <a href="asistencia_qr/index.php" class="nav-link ms-3"><i class="bi bi-person-vcard"></i>
                        Carnets</a>
                    <a href="asistencia_qr/escanear.php" class="nav-link ms-3"><i class="bi bi-upc-scan"></i>
                        Escanear</a>
                    <a href="asistencia_qr/ver.php" class="nav-link ms-3"><i class="bi bi-card-list"></i> Registros</a>
                </div>
                <a class="nav-link <?= $activePage == 'notas' ? 'active' : '' ?>" href="notas/"><i
                        class="bi bi-pencil-square"></i> Notas</a>
                <a class="nav-link <?= $activePage == 'boletas' ? 'active' : '' ?>" href="boletas/"><i
                        class="bi bi-file-earmark-text"></i> Libretas</a>
            </nav>
        </aside>

        <main class="content">
            <header class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-house-door"></i> PANEL DE CONTROL</h2>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../login/logout.php" class="btn btn-logout rounded-pill px-3 px-md-4">Cerrar sesión</a>
                    <button class="btn btn-danger d-md-none rounded-circle" data-bs-toggle="offcanvas"
                        data-bs-target="#sidebarMenu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>
            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="card boletas-card h-100">
                        <div class="card-body">
                            <div class="form-section shadow-sm mb-0">
                                <h5 class="section-title section-title-rojo mb-3"><i class="bi bi-lightning-charge"></i>
                                    ACCIONES RÁPIDAS</h5>
                                <div class="row g-3">
                                    <div class="col-md-3 col-6">
                                        <a href="usuarios/" class="btn-quick-action">
                                            <i class="bi bi-person-lock display-6 mb-2 d-block"></i>
                                            <div class="fw-semibold small">Usuarios</div>
                                        </a>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <a href="profesores/" class="btn-quick-action">
                                            <i class="bi bi-person-badge display-6 mb-2 d-block"></i>
                                            <div class="fw-semibold small">Profesores</div>
                                        </a>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <a href="estudiantes/" class="btn-quick-action">
                                            <i class="bi bi-people display-6 mb-2 d-block"></i>
                                            <div class="fw-semibold small">Estudiantes</div>
                                        </a>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <a href="materias/" class="btn-quick-action">
                                            <i class="bi bi-journal-bookmark display-6 mb-2 d-block"></i>
                                            <div class="fw-semibold small">Materias</div>
                                        </a>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <a href="horarios/" class="btn-quick-action">
                                            <i class="bi bi-clock-history display-6 mb-2 d-block"></i>
                                            <div class="fw-semibold small">Horarios</div>
                                        </a>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <a href="asistencia_qr/index.php" class="btn-quick-action">
                                            <i class="bi bi-person-vcard display-6 mb-2 d-block"></i>
                                            <div class="fw-semibold small">Carnets</div>
                                        </a>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <a href="asistencia_qr/escanear.php" class="btn-quick-action">
                                            <i class="bi bi-upc-scan display-6 mb-2 d-block"></i>
                                            <div class="fw-semibold small">Escanear</div>
                                        </a>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <a href="asistencia_qr/ver.php" class="btn-quick-action">
                                            <i class="bi bi-card-list display-6 mb-2 d-block"></i>
                                            <div class="fw-semibold small">Registros</div>
                                        </a>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <a href="notas/" class="btn-quick-action">
                                            <i class="bi bi-pencil-square display-6 mb-2 d-block"></i>
                                            <div class="fw-semibold small">Notas</div>
                                        </a>
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <a href="boletas/" class="btn-quick-action">
                                            <i class="bi bi-file-earmark-text display-6 mb-2 d-block"></i>
                                            <div class="fw-semibold small">Libretas</div>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="card boletas-card h-100">
                        <div class="card-body">
                            <div class="form-section shadow-sm mb-0">
                                <h5 class="section-title section-title-rojo mb-3"><i class="bi bi-check-circle"></i>
                                    ESTADO DEL SISTEMA</h5>

                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <a href="usuarios/" class="dash-box">
                                            <div class="icon-box"><i class="bi bi-person-lock"></i></div>
                                            <div class="meta">
                                                <div class="value"><?= $total_usuarios ?></div>
                                                <div class="label">Usuarios</div>
                                            </div>
                                        </a>
                                    </div>
                                    <div class="col-6">
                                        <a href="profesores/" class="dash-box">
                                            <div class="icon-box"><i class="bi bi-person-badge-fill"></i></div>
                                            <div class="meta">
                                                <div class="value"><?= $total_profesores ?></div>
                                                <div class="label">Profesores</div>
                                            </div>
                                        </a>
                                    </div>
                                    <div class="col-6">
                                        <a href="estudiantes/" class="dash-box">
                                            <div class="icon-box"><i class="bi bi-people-fill"></i></div>
                                            <div class="meta">
                                                <div class="value"><?= $total_estudiantes ?></div>
                                                <div class="label">Estudiantes</div>
                                            </div>
                                        </a>
                                    </div>
                                    <div class="col-6">
                                        <a href="asistencia_qr/ver.php" class="dash-box">
                                            <div class="icon-box"><i class="bi bi-calendar-check-fill"></i></div>
                                            <div class="meta">
                                                <div class="value"><?= $asistencias_hoy ?></div>
                                                <div class="label">Asistencias Hoy</div>
                                            </div>
                                        </a>
                                    </div>
                                </div>
                                <div class="alert-sistema mb-0">
                                    <i class="bi bi-check-circle-fill me-1"></i> Sistema funcionando correctamente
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
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"
                aria-label="Cerrar"></button>
            <div class="header-brand">
                <img src="../principal_colegio.png" alt="Logo Colegio" class="logo-colegio">
                <h5>I.E.P. CIENCIAS - TACNA</h5>
            </div>
            <p class="mb-0 mt-1">Administrador</p>
        </div>
        <div class="offcanvas-body p-0">
            <nav class="nav flex-column">
                <a class="nav-link <?= $activePage == 'dashboard' ? 'active' : '' ?>" href="dashboard.php"><i
                        class="bi bi-house-door"></i> Panel</a>
                <a class="nav-link <?= $activePage == 'usuarios' ? 'active' : '' ?>" href="usuarios/"><i
                        class="bi bi-person-lock"></i> Usuarios</a>
                <a class="nav-link <?= $activePage == 'profesores' ? 'active' : '' ?>" href="profesores/"><i
                        class="bi bi-person-badge"></i> Profesores</a>
                <a class="nav-link <?= $activePage == 'estudiantes' ? 'active' : '' ?>" href="estudiantes/"><i
                        class="bi bi-people"></i> Estudiantes</a>
                <a class="nav-link <?= $activePage == 'materias' ? 'active' : '' ?>" href="materias/"><i
                        class="bi bi-journal-bookmark"></i> Materias</a>
                <a class="nav-link <?= $activePage == 'horarios' ? 'active' : '' ?>" href="horarios/"><i
                        class="bi bi-clock-history"></i> Horarios</a>
                <a class="nav-link" href="#asistencias-submenu-mobile" data-bs-toggle="collapse"><i
                        class="bi bi-calendar-check"></i> Asistencias</a>
                <div class="collapse" id="asistencias-submenu-mobile">
                    <a href="asistencia_qr/index.php" class="nav-link ms-3"><i class="bi bi-person-vcard"></i>
                        Carnets</a>
                    <a href="asistencia_qr/escanear.php" class="nav-link ms-3"><i class="bi bi-upc-scan"></i>
                        Escanear</a>
                    <a href="asistencia_qr/ver.php" class="nav-link ms-3"><i class="bi bi-card-list"></i> Registros</a>
                </div>
                <a class="nav-link <?= $activePage == 'notas' ? 'active' : '' ?>" href="notas/"><i
                        class="bi bi-pencil-square"></i> Notas</a>
                <a class="nav-link <?= $activePage == 'boletas' ? 'active' : '' ?>" href="boletas/"><i
                        class="bi bi-file-earmark-text"></i> Libretas</a>
            </nav>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>