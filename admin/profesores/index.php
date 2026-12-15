<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}
include_once "../../config/db.php";
$activePage = 'profesores';

$busqueda = $_GET['busqueda'] ?? '';

$where = "1";
if (!empty($busqueda)) {
    $busqueda_s = mysqli_real_escape_string($conn, $busqueda);
    $where .= " AND (nombres LIKE '%$busqueda_s%' OR apellidos LIKE '%$busqueda_s%' OR cedula LIKE '%$busqueda_s%')";
}

$sql_count = "SELECT COUNT(*) as total FROM profesores WHERE $where AND LOWER(estado) != 'retirado'";
$res_count = mysqli_query($conn, $sql_count);
$total_activos = $res_count ? (int)mysqli_fetch_assoc($res_count)['total'] : 0;

$pagina = isset($_GET['pagina']) && is_numeric($_GET['pagina']) ? (int)$_GET['pagina'] : 1;
if ($pagina < 1) $pagina = 1;
$limite = 15;
$total_paginas = max(1, ceil($total_activos / $limite));
if ($pagina > $total_paginas) $pagina = $total_paginas;
$offset = ($pagina - 1) * $limite;

$where_activos = "$where AND LOWER(estado) != 'retirado'";
$sql_activos = "SELECT * FROM profesores WHERE $where_activos ORDER BY apellidos ASC, nombres ASC LIMIT $limite OFFSET $offset";
$datos_activos = mysqli_query($conn, $sql_activos);
$num_activos_pagina = $datos_activos ? mysqli_num_rows($datos_activos) : 0;

$where_retirados = "$where AND LOWER(estado) = 'retirado'";
$sql_retirados = "SELECT * FROM profesores WHERE $where_retirados ORDER BY apellidos ASC, nombres ASC";
$datos_retirados = mysqli_query($conn, $sql_retirados);
$total_retirados = $datos_retirados ? mysqli_num_rows($datos_retirados) : 0;

$ultima_pagina = ($pagina == $total_paginas);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Profesores | I.E.P. Ciencias - Tacna</title>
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

        .search-box { position: relative; }
        .search-box .form-control { padding-left: 45px; border-radius: 10px; border: 2px solid #e9ecef; transition: 0.3s; }
        .search-box .form-control:focus { border-color: #dc3545; box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25); }
        .search-box i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #6c757d; z-index: 10; }

        .form-label-rojo { color: #dc3545 !important; font-weight: 700 !important; text-transform: uppercase !important; font-size: 0.85rem; letter-spacing: 0.05em; margin-bottom: 0.4rem; }

        .titulo-profesores { color: #dc3545 !important; font-weight: 800 !important; }

        .badge-numero { display: inline-flex; align-items: center; justify-content: center; min-width: 32px; height: 32px; background: #e2e8f0; color: #475569; font-weight: 700; border-radius: 6px; font-size: 0.9rem; }
        .nombre-alumno { font-weight: 700; color: #1e293b; }

        .dato-contacto { font-weight: 600; color: #1f2937; font-size: 0.95rem; }
        .dato-contacto i { color: #dc3545; font-size: 1rem; }

        .btn-boleta-negro { background: #1f2937; border: 1px solid #1f2937; color: #ffffff; font-weight: 600; border-radius: 8px; padding: 6px 14px; font-size: 0.85rem; transition: 0.25s; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; }
        .btn-boleta-negro:hover { background: #111827; border-color: #111827; color: #ffffff; transform: translateY(-1px); box-shadow: 0 4px 10px rgba(31, 41, 55, 0.3); }

        .stats-primary { background: linear-gradient(135deg, #1f2937 0%, #111827 100%); color: white; border-radius: 8px; padding: 0 15px; text-align: center; height: 50px; display: flex; flex-direction: column; justify-content: center; align-items: center; }
        .stats-primary h6 { font-size: 0.8rem; margin: 0; line-height: 1.1; color: #e5e7eb; text-transform: uppercase; font-weight: 600; }
        .stats-primary h4 { font-size: 1.1rem; margin: 0; line-height: 1.1; color: #ffffff; }

        .custom-scroll-x { overflow-x: auto; -webkit-overflow-scrolling: touch; padding-bottom: 5px; }
        .custom-scroll-x::-webkit-scrollbar { height: 8px; }
        .custom-scroll-x::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        .custom-scroll-x::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 4px; }
        .table-min-width { min-width: 800px; }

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
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-person-badge"></i> GESTIÓN DE PROFESORES</h2>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../../login/logout.php" class="btn btn-logout rounded-pill px-3 px-md-4">Cerrar sesión</a>
                    <button class="btn btn-danger d-md-none rounded-circle" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>

            <?php if (!empty($busqueda)): ?>
                <div class="alert alert-info alert-dismissible fade show border-0 shadow-sm rounded-3" role="alert">
                    <i class="bi bi-info-circle-fill me-2"></i>
                    <?= $total_activos + $total_retirados ?> profesor(es) encontrado(s) para "<strong><?= htmlspecialchars($busqueda) ?></strong>".
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card boletas-card mb-4">
                <div class="card-body">
                    <div class="form-section shadow-sm mb-0">
                        <form method="GET" class="row g-3 align-items-end">
                            <div class="col-md-6">
                                <label for="busqueda" class="form-label form-label-rojo">
                                    Buscar por Nombre, Apellido o Cédula
                                </label>
                                <div class="search-box">
                                    <i class="bi bi-search"></i>
                                    <input type="text"
                                           name="busqueda"
                                           id="busqueda"
                                           class="form-control"
                                           placeholder="Escriba el nombre, apellido o cédula..."
                                           value="<?= htmlspecialchars($busqueda) ?>">
                                </div>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary-custom w-100">
                                    <i class="bi bi-search"></i> Buscar
                                </button>
                            </div>
                            <div class="col-md-2">
                                <a href="crear.php" class="btn btn-dark-custom w-100">
                                    <i class="bi bi-plus-circle"></i> Registrar
                                </a>
                            </div>
                            <div class="col-md-2">
                                <a href="exportar_excel.php?busqueda=<?= urlencode($busqueda) ?>"
                                   class="btn btn-dark-custom w-100"
                                   title="Descargar listado en Excel">
                                    <i class="bi bi-file-earmark-excel"></i> Exportar
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="card boletas-card">
                <div class="card-body">
                    <div class="form-section shadow-sm mb-0">
                        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                            <h5 class="mb-0 titulo-profesores"><i class="bi bi-people-fill"></i> PROFESORES REGISTRADOS</h5>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-danger px-3 py-2">Total: <?= $total_activos ?></span>
                            </div>
                        </div>

                        <div class="custom-scroll-x">
                            <table class="table table-hover table-striped align-middle table-min-width mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th class="text-center" style="width: 5%;">N°</th>
                                        <th style="width: 30%;">NOMBRE COMPLETO</th>
                                        <th class="text-center" style="width: 10%;">ESTADO</th>
                                        <th style="width: 12%;">CÉDULA</th>
                                        <th style="width: 13%;">TELÉFONO</th>
                                        <th style="width: 20%;">CORREO</th>
                                        <th class="text-center" style="width: 10%;">ACCIONES</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($num_activos_pagina > 0 || ($ultima_pagina && $total_retirados > 0)): ?>
                                        <?php
                                        $contador = $offset + 1;
                                        if ($datos_activos):
                                            while ($row = mysqli_fetch_assoc($datos_activos)):
                                                $nombreCompleto = ($row['apellidos'] ?? '') . ', ' . ($row['nombres'] ?? '');
                                                $estado = $row['estado'] ?? 'activo';
                                                $badgeEstado = 'bg-success';
                                                if (strtolower($estado) === 'inactivo') $badgeEstado = 'bg-secondary';
                                                elseif (strtolower($estado) === 'retirado') $badgeEstado = 'bg-danger';
                                                elseif (strtolower($estado) === 'licencia') $badgeEstado = 'bg-warning text-dark';
                                        ?>
                                        <tr>
                                            <td class="text-center">
                                                <span class="badge-numero"><?= $contador++ ?></span>
                                            </td>
                                            <td class="nombre-alumno">
                                                <?php if (!empty($busqueda)): ?>
                                                    <?php
                                                    $busquedaHighlight = preg_quote($busqueda, '/');
                                                    echo preg_replace("/($busquedaHighlight)/i", '<mark class="bg-warning">$1</mark>', htmlspecialchars($nombreCompleto));
                                                    ?>
                                                <?php else: ?>
                                                    <?= htmlspecialchars($nombreCompleto) ?>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge <?= $badgeEstado ?> px-3 py-2">
                                                    <?= htmlspecialchars(ucfirst($estado)) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if (!empty($row['cedula'])): ?>
                                                    <span class="badge bg-secondary"><?= htmlspecialchars($row['cedula']) ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted small">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($row['telefono'])): ?>
                                                    <span class="dato-contacto"> <?= htmlspecialchars($row['telefono']) ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted small">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($row['correo'])): ?>
                                                    <a href="mailto:<?= htmlspecialchars($row['correo']) ?>" class="text-decoration-none dato-contacto"><?= htmlspecialchars($row['correo']) ?></a>
                                                <?php else: ?>
                                                    <span class="text-muted small">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <a href="editar.php?id=<?= htmlspecialchars($row['id'] ?? '') ?>"
                                                   class="btn-boleta-negro"
                                                   title="Editar profesor">
                                                    <i class="bi bi-pencil-square"></i> Editar
                                                </a>
                                            </td>
                                        </tr>
                                        <?php
                                            endwhile;
                                        endif;

                                        if ($ultima_pagina && $total_retirados > 0 && $datos_retirados):
                                            while ($row = mysqli_fetch_assoc($datos_retirados)):
                                                $nombreCompleto = ($row['apellidos'] ?? '') . ', ' . ($row['nombres'] ?? '');
                                                $estado = $row['estado'] ?? 'retirado';
                                        ?>
                                        <tr>
                                            <td class="text-center">
                                                <span class="text-muted">—</span>
                                            </td>
                                            <td class="nombre-alumno">
                                                <?php if (!empty($busqueda)): ?>
                                                    <?php
                                                    $busquedaHighlight = preg_quote($busqueda, '/');
                                                    echo preg_replace("/($busquedaHighlight)/i", '<mark class="bg-warning">$1</mark>', htmlspecialchars($nombreCompleto));
                                                    ?>
                                                <?php else: ?>
                                                    <?= htmlspecialchars($nombreCompleto) ?>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-danger px-3 py-2">
                                                    <?= htmlspecialchars(ucfirst($estado)) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if (!empty($row['cedula'])): ?>
                                                    <span class="badge bg-secondary"><?= htmlspecialchars($row['cedula']) ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted small">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($row['telefono'])): ?>
                                                    <span class="dato-contacto"><i class="bi bi-telephone-fill"></i> <?= htmlspecialchars($row['telefono']) ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted small">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($row['correo'])): ?>
                                                    <a href="mailto:<?= htmlspecialchars($row['correo']) ?>" class="text-decoration-none dato-contacto">
                                                        <i class="bi bi-envelope-fill"></i> <?= htmlspecialchars($row['correo']) ?>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted small">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <a href="editar.php?id=<?= htmlspecialchars($row['id'] ?? '') ?>"
                                                   class="btn-boleta-negro"
                                                   title="Editar profesor">
                                                    <i class="bi bi-pencil-square"></i> Editar
                                                </a>
                                            </td>
                                        </tr>
                                        <?php
                                            endwhile;
                                        endif;
                                        ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="text-center py-5">
                                                <div class="text-muted">
                                                    <i class="bi bi-person-x display-4"></i>
                                                    <h5 class="mt-3">No se encontraron profesores</h5>
                                                    <p>
                                                        <?php if (!empty($busqueda)): ?>
                                                            No hay resultados para la búsqueda "<?= htmlspecialchars($busqueda) ?>".
                                                            <a href="index.php" class="btn btn-outline-primary btn-sm mt-2">
                                                                <i class="bi bi-arrow-clockwise"></i> Mostrar todos
                                                            </a>
                                                        <?php else: ?>
                                                            No hay profesores registrados.
                                                            <a href="crear.php" class="btn btn-dark-custom btn-sm mt-2">
                                                                <i class="bi bi-plus-circle"></i> Registrar el primero
                                                            </a>
                                                        <?php endif; ?>
                                                    </p>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($total_paginas > 1): ?>
                        <div class="mt-4 custom-scroll-x">
                            <nav aria-label="Paginación de profesores">
                                <ul class="pagination justify-content-center mb-0 pagination-min-width">
                                    <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                                        <a class="page-link" href="?busqueda=<?= urlencode($busqueda) ?>&pagina=<?= $pagina - 1 ?>"><i class="bi bi-chevron-left"></i></a>
                                    </li>
                                    <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                                        <li class="page-item <?= ($pagina == $i) ? 'active' : '' ?>">
                                            <a class="page-link" href="?busqueda=<?= urlencode($busqueda) ?>&pagina=<?= $i ?>"><?= $i ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    <li class="page-item <?= ($pagina >= $total_paginas) ? 'disabled' : '' ?>">
                                        <a class="page-link" href="?busqueda=<?= urlencode($busqueda) ?>&pagina=<?= $pagina + 1 ?>"><i class="bi bi-chevron-right"></i></a>
                                    </li>
                                </ul>
                            </nav>
                        </div>
                        <?php endif; ?>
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
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const busquedaInput = document.getElementById('busqueda');
            if (busquedaInput && busquedaInput.value === '') {
                busquedaInput.focus();
            }
        });
    </script>
</body>
</html>