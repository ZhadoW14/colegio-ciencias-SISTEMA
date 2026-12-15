<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

include_once "../../config/db.php";
$activePage = 'usuarios';

$pagina = isset($_GET['pagina']) && is_numeric($_GET['pagina']) ? (int)$_GET['pagina'] : 1;
if ($pagina < 1) $pagina = 1;
$por_pagina = 15;
$offset = ($pagina - 1) * $por_pagina;

$sql_count = "
    SELECT COUNT(*) AS total
    FROM usuarios u
    LEFT JOIN estudiantes e ON u.estudiante_id = e.id
    LEFT JOIN profesores  p ON u.profesor_id  = p.id
";
$res_count = mysqli_query($conn, $sql_count);
$total_usuarios = $res_count ? (int)mysqli_fetch_assoc($res_count)['total'] : 0;
$total_paginas = max(1, (int)ceil($total_usuarios / $por_pagina));
if ($pagina > $total_paginas) $pagina = $total_paginas;
$offset = ($pagina - 1) * $por_pagina;

$sql = "
    SELECT 
        u.*,
        e.nombre   AS est_nombre,
        e.apellido AS est_apellido,
        p.nombres  AS prof_nombres,
        p.apellidos AS prof_apellidos
    FROM usuarios u
    LEFT JOIN estudiantes e ON u.estudiante_id = e.id
    LEFT JOIN profesores  p ON u.profesor_id  = p.id
    ORDER BY 
        CASE LOWER(u.rol)
            WHEN 'admin'      THEN 1
            WHEN 'profesor'   THEN 2
            WHEN 'estudiante' THEN 3
            ELSE 4
        END,
        COALESCE(e.apellido, p.apellidos, u.nombre) ASC,
        COALESCE(e.nombre,   p.nombres,   u.nombre) ASC
    LIMIT ? OFFSET ?
";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "ii", $por_pagina, $offset);
mysqli_stmt_execute($stmt);
$usuarios = mysqli_stmt_get_result($stmt);

$admin_count = $profesor_count = $estudiante_count = 0;
$todos_los_usuarios = [];
while ($u = mysqli_fetch_assoc($usuarios)) {
    $rol = strtolower($u['rol']);
    if ($rol === 'admin')                             $admin_count++;
    elseif ($rol === 'profesor' || $rol === 'docente') $profesor_count++;
    elseif ($rol === 'estudiante')                     $estudiante_count++;
    $todos_los_usuarios[] = $u;
}
mysqli_stmt_close($stmt);

$sql_stats = "
    SELECT LOWER(rol) AS rol, COUNT(*) AS total
    FROM usuarios
    GROUP BY LOWER(rol)
";
$res_stats = mysqli_query($conn, $sql_stats);
$admin_count = $profesor_count = $estudiante_count = 0;
if ($res_stats) {
    while ($s = mysqli_fetch_assoc($res_stats)) {
        if ($s['rol'] === 'admin') $admin_count = (int)$s['total'];
        elseif ($s['rol'] === 'profesor' || $s['rol'] === 'docente') $profesor_count = (int)$s['total'];
        elseif ($s['rol'] === 'estudiante') $estudiante_count = (int)$s['total'];
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Usuarios | I.E.P. Ciencias - Tacna</title>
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

        .boletas-card { border: none; border-radius: 15px; box-shadow: 0 5px 25px rgba(0, 0, 0, 0.05); }
        .form-section { background: #ffffff; border: 1px solid #eaeaea; border-radius: 10px; padding: 20px; margin-bottom: 20px; }

        .btn-primary-custom { background: #1f2937; border: none; color: white; padding: 10px 20px; border-radius: 8px; font-weight: 600; transition: 0.3s; }
        .btn-primary-custom:hover { background: #111827; color: white; }
        .btn-dark-custom { background: #1f2937; border: none; color: white; border-radius: 8px; font-weight: 600; transition: 0.3s; padding: 10px 20px; }
        .btn-dark-custom:hover { background: #111827; color: white; }
        .btn-logout { background:#dc3545; border:none; color:#fff; border-radius:50rem; padding:10px 24px; font-weight:600; box-shadow:0 4px 12px rgba(220,53,69,.3); transition:all .25s ease; }
        .btn-logout:hover { background:#c82333; color:#fff; transform:translateY(-2px); box-shadow:0 6px 16px rgba(220,53,69,.45); }

        .stats-primary { background: linear-gradient(135deg, #1f2937 0%, #111827 100%); color: white; border-radius: 8px; padding: 12px 15px; text-align: center; height: 100%; display: flex; flex-direction: column; justify-content: center; align-items: center; }
        .stats-primary h6 { font-size: 0.8rem; margin: 0; line-height: 1.1; color: #e5e7eb; text-transform: uppercase; font-weight: 600; }
        .stats-primary h4 { font-size: 1.4rem; margin: 4px 0 0; line-height: 1.1; color: #ffffff; }

        .badge-numero { display: inline-flex; align-items: center; justify-content: center; min-width: 32px; height: 32px; background: #e2e8f0; color: #475569; font-weight: 700; border-radius: 6px; font-size: 0.9rem; }
        .nombre-alumno { font-weight: 700; color: #1e293b; }

        .btn-accion-edit { background: #1f2937; border: 1px solid #1f2937; color: #ffffff; font-weight: 600; border-radius: 8px; padding: 6px 12px; font-size: 0.85rem; transition: 0.25s; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
        .btn-accion-edit:hover { background: #111827; border-color: #111827; color: #ffffff; transform: translateY(-1px); box-shadow: 0 4px 10px rgba(31, 41, 55, 0.3); }

        .custom-scroll-x { overflow-x: auto; -webkit-overflow-scrolling: touch; padding-bottom: 5px; }
        .custom-scroll-x::-webkit-scrollbar { height: 8px; }
        .custom-scroll-x::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        .custom-scroll-x::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 4px; }
        .table-min-width { min-width: 700px; }

        .pagination .page-link { color: #1f2937; border: 1px solid #d1d5db; padding: 8px 16px; font-weight: 600; border-radius: 8px; margin: 0 4px; transition: 0.2s; background: #ffffff; }
        .pagination .page-link:hover { background: #1f2937; color: white; border-color: #1f2937; }
        .pagination .page-item.active .page-link { background: #1f2937; border-color: #1f2937; color: white; box-shadow: 0 4px 10px rgba(31, 41, 55, 0.35); }
        .pagination .page-item.disabled .page-link { color: #c0c4cc; background: #f8fafc; border-color: #e5e7eb; }
        .pagination-min-width { min-width: max-content; }
    </style>
</head>
<body>
    <div class="app-container">
        <aside class="sidebar d-none d-md-block">
            <div class="sidebar-header">
                <div class="header-brand">
                    <img src="../../principal_colegio.png" alt="Logo Colegio" class="logo-colegio">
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
                <div class="collapse" id="asistencias-submenu">
                    <a href="../asistencia_qr/index.php" class="nav-link ms-3"><i class="bi bi-person-vcard"></i> Carnets</a>
                    <a href="../asistencia_qr/escanear.php" class="nav-link ms-3"><i class="bi bi-upc-scan"></i> Escanear</a>
                    <a href="../asistencia_qr/ver.php" class="nav-link ms-3"><i class="bi bi-card-list"></i> Registros</a>
                </div>
                <a class="nav-link <?= $activePage == 'notas' ? 'active' : '' ?>" href="../notas/"><i class="bi bi-pencil-square"></i> Notas</a>
                <a class="nav-link <?= $activePage == 'boletas' ? 'active' : '' ?>" href="../boletas/"><i class="bi bi-file-earmark-text"></i> Libretas</a>
            </nav>
        </aside>

        <main class="content">
            <header class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-person-lock"></i> GESTIÓN DE USUARIOS</h2>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../../login/logout.php" class="btn btn-logout rounded-pill px-3 px-md-4">Cerrar sesión</a>
                    <button class="btn btn-danger d-md-none rounded-circle" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>

            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3">
                    <div class="stats-primary">
                        <h6><i class="bi bi-people"></i> Total Usuarios</h6>
                        <h4><?= $total_usuarios ?></h4>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="stats-primary">
                        <h6><i class="bi bi-person-gear"></i> Administradores</h6>
                        <h4><?= $admin_count ?></h4>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="stats-primary">
                        <h6><i class="bi bi-person-badge"></i> Profesores</h6>
                        <h4><?= $profesor_count ?></h4>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="stats-primary">
                        <h6><i class="bi bi-person"></i> Estudiantes</h6>
                        <h4><?= $estudiante_count ?></h4>
                    </div>
                </div>
            </div>

            <div class="card boletas-card">
                <div class="card-body">
                    <div class="form-section shadow-sm">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                            <div>
                                <h5 class="section-title mb-1"><i class="bi bi-list-check"></i> Usuarios Registrados</h5>
                                <small class="text-muted">
                                    Mostrando <?= count($todos_los_usuarios) ?> de <?= $total_usuarios ?> usuarios
                                    — Página <?= $pagina ?> de <?= $total_paginas ?>
                                </small>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-dark px-3 py-2">Total: <?= $total_usuarios ?></span>
                                <a href="crear.php" class="btn btn-primary-custom">
                                    <i class="bi bi-plus-circle"></i> Nuevo Usuario
                                </a>
                            </div>
                        </div>
                    </div>

                    <div class="custom-scroll-x">
                        <table class="table table-hover table-striped align-middle table-min-width mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th class="text-center" style="width: 5%;">N°</th>
                                    <th style="width: 38%;">NOMBRE</th>
                                    <th style="width: 25%;">USUARIO</th>
                                    <th class="text-center" style="width: 14%;">ROL</th>
                                    <th class="text-center" style="width: 14%;">ESTADO</th>
                                    <th class="text-center" style="width: 14%;">ACCIONES</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($todos_los_usuarios) > 0): ?>
                                    <?php 
                                    $contador = $offset + 1;
                                    foreach ($todos_los_usuarios as $u): 
                                        $nombre_mostrar = $u['nombre'] ?? '';
                                        if (empty($nombre_mostrar)) {
                                            if (!empty($u['est_apellido']) || !empty($u['est_nombre'])) {
                                                $nombre_mostrar = trim($u['est_apellido'] . ', ' . $u['est_nombre']);
                                            } elseif (!empty($u['prof_apellidos']) || !empty($u['prof_nombres'])) {
                                                $nombre_mostrar = trim($u['prof_apellidos'] . ', ' . $u['prof_nombres']);
                                            } else {
                                                $nombre_mostrar = $u['usuario'];
                                            }
                                        }
                                        
                                        $rol_norm = strtolower($u['rol']);
                                        if ($rol_norm === 'docente') $rol_norm = 'profesor';
                                        
                                        switch ($rol_norm) {
                                            case 'admin':
                                                $rol_badge = 'bg-danger';
                                                $rol_icon  = 'bi-person-gear';
                                                $rol_texto = 'Administrador';
                                                break;
                                            case 'profesor':
                                                $rol_badge = 'bg-warning text-dark';
                                                $rol_icon  = 'bi-person-badge';
                                                $rol_texto = 'Profesor';
                                                break;
                                            case 'estudiante':
                                                $rol_badge = 'bg-info text-dark';
                                                $rol_icon  = 'bi-person';
                                                $rol_texto = 'Estudiante';
                                                break;
                                            default:
                                                $rol_badge = 'bg-secondary';
                                                $rol_icon  = 'bi-person';
                                                $rol_texto = ucfirst($u['rol']);
                                        }
                                        
                                        $estado = strtolower($u['estado'] ?? 'activo');
                                        switch ($estado) {
                                            case 'activo':
                                                $estado_badge = 'bg-success';
                                                $estado_icon  = 'bi-check-circle';
                                                $estado_texto = 'Activo';
                                                break;
                                            case 'inactivo':
                                                $estado_badge = 'bg-secondary';
                                                $estado_icon  = 'bi-dash-circle';
                                                $estado_texto = 'Inactivo';
                                                break;
                                            case 'suspendido':
                                                $estado_badge = 'bg-warning text-dark';
                                                $estado_icon  = 'bi-exclamation-circle';
                                                $estado_texto = 'Suspendido';
                                                break;
                                            default:
                                                $estado_badge = 'bg-light text-dark';
                                                $estado_icon  = 'bi-circle';
                                                $estado_texto = ucfirst($estado);
                                        }
                                    ?>
                                    <tr>
                                        <td class="text-center">
                                            <span class="badge-numero"><?= $contador++ ?></span>
                                        </td>
                                        <td>
                                            <span class="nombre-alumno"><?= htmlspecialchars($nombre_mostrar) ?></span>
                                        </td>
                                        <td>
                                            <code class="text-dark small"><?= htmlspecialchars($u['usuario']) ?></code>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge <?= $rol_badge ?> px-3 py-2">
                                                <i class="bi <?= $rol_icon ?>"></i> <?= $rol_texto ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge <?= $estado_badge ?> px-3 py-2">
                                                <i class="bi <?= $estado_icon ?>"></i> <?= $estado_texto ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <a href="editar.php?id=<?= intval($u['id']) ?>" 
                                               class="btn-accion-edit" 
                                               title="Editar usuario">
                                                <i class="bi bi-pencil-square"></i> Editar
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-5">
                                            <div class="text-muted">
                                                <i class="bi bi-people display-4"></i>
                                                <h5 class="mt-3">No hay usuarios registrados</h5>
                                                <p>No se han encontrado usuarios en el sistema.</p>
                                                <a href="crear.php" class="btn btn-primary-custom btn-sm">
                                                    <i class="bi bi-plus-circle"></i> Crear el primer usuario
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($total_paginas > 1): ?>
                    <div class="mt-4 custom-scroll-x">
                        <nav aria-label="Paginación de usuarios">
                            <ul class="pagination justify-content-center mb-0 pagination-min-width">
                                <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?pagina=<?= $pagina - 1 ?>"><i class="bi bi-chevron-left"></i></a>
                                </li>
                                
                                <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                                    <li class="page-item <?= ($pagina == $i) ? 'active' : '' ?>">
                                        <a class="page-link" href="?pagina=<?= $i ?>"><?= $i ?></a>
                                    </li>
                                <?php endfor; ?>
                                
                                <li class="page-item <?= ($pagina >= $total_paginas) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?pagina=<?= $pagina + 1 ?>"><i class="bi bi-chevron-right"></i></a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                    <?php endif; ?>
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
                <div class="collapse" id="asistencias-submenu-mobile">
                    <a href="../asistencia_qr/index.php" class="nav-link ms-3"><i class="bi bi-person-vcard"></i> Carnets</a>
                    <a href="../asistencia_qr/escanear.php" class="nav-link ms-3"><i class="bi bi-upc-scan"></i> Escanear</a>
                    <a href="../asistencia_qr/ver.php" class="nav-link ms-3"><i class="bi bi-card-list"></i> Registros</a>
                </div>
                <a class="nav-link <?= $activePage == 'notas' ? 'active' : '' ?>" href="../notas/"><i class="bi bi-pencil-square"></i> Notas</a>
                <a class="nav-link <?= $activePage == 'boletas' ? 'active' : '' ?>" href="../boletas/"><i class="bi bi-file-earmark-text"></i> Libretas</a>
            </nav>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>