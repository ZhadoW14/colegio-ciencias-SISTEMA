<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}
include_once "../../config/db.php";
$activePage = 'estudiantes';

$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['subir_grado'])) {
    $ids            = $_POST['estudiantes'] ?? [];
    $nuevo_grado    = trim($_POST['nuevo_grado'] ?? '');
    $nuevo_paralelo = trim($_POST['nuevo_paralelo'] ?? '');
    $nuevo_anio     = trim($_POST['nuevo_anio'] ?? '');

    if (empty($ids) || empty($nuevo_grado) || empty($nuevo_paralelo) || empty($nuevo_anio)) {
        $mensaje = "Debes seleccionar estudiantes, y definir el nuevo grado, paralelo y año lectivo.";
        $tipo_mensaje = "warning";
    } else {
        $ids = array_map('intval', $ids);
        mysqli_begin_transaction($conn);
        
        try {
            $actualizados = 0;
            foreach ($ids as $id_est) {
                $stmt = mysqli_prepare($conn, "SELECT grado, paralelo, anio_lectivo FROM estudiantes WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "i", $id_est);
                mysqli_stmt_execute($stmt);
                $est = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                
                if (!$est) continue;

                $stmt = mysqli_prepare($conn, "
                    INSERT INTO estudiante_historial (estudiante_id, anio_lectivo, grado, paralelo)
                    VALUES (?, ?, ?, ?)
                ");
                mysqli_stmt_bind_param($stmt, "isss", $id_est, $est['anio_lectivo'], $est['grado'], $est['paralelo']);
                mysqli_stmt_execute($stmt);

                $stmt = mysqli_prepare($conn, "
                    UPDATE estudiantes SET grado = ?, paralelo = ?, anio_lectivo = ? WHERE id = ?
                ");
                mysqli_stmt_bind_param($stmt, "sssi", $nuevo_grado, $nuevo_paralelo, $nuevo_anio, $id_est);
                mysqli_stmt_execute($stmt);
                
                $actualizados++;
            }
            mysqli_commit($conn);
            $mensaje = "Se promovieron <b>$actualizados</b> estudiante(s) a <b>$nuevo_grado $nuevo_paralelo</b> para el año lectivo <b>$nuevo_anio</b>.<br><small>Las notas del año anterior han quedado guardadas en el historial de cada alumno.</small>";
            $tipo_mensaje = "success";
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $mensaje = "Error: " . $e->getMessage();
            $tipo_mensaje = "danger";
        }
    }
}

$filtro_grado    = $_GET['filtro_grado'] ?? '';
$filtro_paralelo = $_GET['filtro_paralelo'] ?? '';
$pagina          = isset($_GET['pagina']) && is_numeric($_GET['pagina']) ? (int)$_GET['pagina'] : 1;
if ($pagina < 1) $pagina = 1;
$limite = 15;
$offset = ($pagina - 1) * $limite;

$condiciones = ["estado = 'activo'"];
$parametros  = [];
$tipos_filtro = '';

if (!empty($filtro_grado)) {
    $condiciones[] = "grado = ?";
    $tipos_filtro .= 's';
    $parametros[] = $filtro_grado;
}
if (!empty($filtro_paralelo)) {
    $condiciones[] = "paralelo = ?";
    $tipos_filtro .= 's';
    $parametros[] = $filtro_paralelo;
}

$where_sql = "WHERE " . implode(" AND ", $condiciones);

$sql_count = "SELECT COUNT(*) as total FROM estudiantes $where_sql";
$stmt_count = mysqli_prepare($conn, $sql_count);
if (!empty($parametros)) {
    mysqli_stmt_bind_param($stmt_count, $tipos_filtro, ...$parametros);
}
mysqli_stmt_execute($stmt_count);
$res_count = mysqli_stmt_get_result($stmt_count);
$total_registros = mysqli_fetch_assoc($res_count)['total'];
$total_paginas = ceil($total_registros / $limite);

$sql_est = "SELECT * FROM estudiantes $where_sql ORDER BY apellido, nombre LIMIT ? OFFSET ?";
$tipos_filtro .= 'ii';
$parametros[] = $limite;
$parametros[] = $offset;

$stmt = mysqli_prepare($conn, $sql_est);
mysqli_stmt_bind_param($stmt, $tipos_filtro, ...$parametros);
mysqli_stmt_execute($stmt);
$res_estudiantes = mysqli_stmt_get_result($stmt);

$grados = [];
$res = mysqli_query($conn, "SELECT DISTINCT grado FROM estudiantes WHERE estado='activo' ORDER BY grado");
while ($g = mysqli_fetch_assoc($res)) { $grados[] = $g['grado']; }

$paralelos = [];
$res = mysqli_query($conn, "SELECT DISTINCT paralelo FROM estudiantes WHERE estado='activo' ORDER BY paralelo");
while ($p = mysqli_fetch_assoc($res)) { $paralelos[] = $p['paralelo']; }
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Subir de Grado | I.E.P. Ciencias - Tacna</title>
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

        @media (max-width: 768px) { 
            .content { margin-left: 0 !important; width: 100vw !important; padding: 15px !important; } 
        }

        .boletas-card { border: none; border-radius: 15px; box-shadow: 0 5px 25px rgba(0, 0, 0, 0.05); }
        
        .btn-primary-custom { background: #1f2937; border: none; color: white; padding: 10px 20px; border-radius: 8px; font-weight: 600; transition: 0.3s; }
        .btn-primary-custom:hover { background: #111827; color: white; }
        .btn-primary-custom:disabled { background: #9ca3af; cursor: not-allowed; }
        .btn-dark-custom { background: #1f2937; border: none; color: white; border-radius: 8px; font-weight: 600; transition: 0.3s; padding: 10px 20px; }
        .btn-dark-custom:hover { background: #111827; color: white; }

        .form-section { background: #ffffff; border: 1px solid #eaeaea; border-radius: 10px; padding: 20px; margin-bottom: 20px; }
        
        .form-label-rojo { color: #dc3545 !important; font-weight: 700 !important; text-transform: uppercase !important; font-size: 0.85rem; letter-spacing: 0.05em; margin-bottom: 0.4rem; }

        .badge-numero { display: inline-flex; align-items: center; justify-content: center; min-width: 32px; height: 32px; background: #e2e8f0; color: #475569; font-weight: 700; border-radius: 6px; font-size: 0.9rem; }
        .nombre-alumno { font-weight: 700; color: #1e293b; }

        .btn-boleta-negro { background: #1f2937; border: 1px solid #1f2937; color: #ffffff; font-weight: 600; border-radius: 8px; padding: 6px 14px; font-size: 0.85rem; transition: 0.25s; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; }
        .btn-boleta-negro:hover { background: #111827; border-color: #111827; color: #ffffff; transform: translateY(-1px); box-shadow: 0 4px 10px rgba(31, 41, 55, 0.3); }

        .btn-logout { background:#dc3545; border:none; color:#fff; border-radius:50rem; padding:10px 24px; font-weight:600; box-shadow:0 4px 12px rgba(220,53,69,.3); transition:all .25s ease; }
        .btn-logout:hover { background:#c82333; color:#fff; transform:translateY(-2px); box-shadow:0 6px 16px rgba(220,53,69,.45); }

        .table-min-width { min-width: 700px; }
        .custom-scroll-x { overflow-x: auto; -webkit-overflow-scrolling: touch; padding-bottom: 5px; }
        .custom-scroll-x::-webkit-scrollbar { height: 8px; }
        .custom-scroll-x::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        
        .pagination .page-link { color: #1f2937; border: 1px solid #d1d5db; padding: 8px 16px; font-weight: 600; border-radius: 8px; margin: 0 4px; transition: 0.2s; background: #ffffff; }
        .pagination .page-link:hover { background: #1f2937; color: white; border-color: #1f2937; }
        .pagination .page-item.active .page-link { background: #1f2937; border-color: #1f2937; color: white; box-shadow: 0 4px 10px rgba(31, 41, 55, 0.35); }
        .pagination .page-item.disabled .page-link { color: #c0c4cc; background: #f8fafc; border-color: #e5e7eb; }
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
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-arrow-up-circle"></i> SUBIR DE GRADO</h2>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../../login/logout.php" class="btn btn-logout rounded-pill px-3 px-md-4">Cerrar sesión</a>
                    <button class="btn btn-danger d-md-none rounded-circle" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>

            <?php if (!empty($mensaje)): ?>
                <div class="alert alert-<?= $tipo_mensaje ?> alert-dismissible fade show border-0 shadow-sm rounded-3" role="alert">
                    <?= $mensaje ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card boletas-card">
                <div class="card-body">
                    
                    <div class="form-section shadow-sm mb-4">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label form-label-rojo">Nuevo Grado</label>
                                <select name="nuevo_grado" form="formSubirGrado" class="form-select" required>
                                    <option value="">Seleccionar...</option>
                                    <option value="Primero">Primero</option>
                                    <option value="Segundo">Segundo</option>
                                    <option value="Tercero">Tercero</option>
                                    <option value="Cuarto">Cuarto</option>
                                    <option value="Quinto">Quinto</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label form-label-rojo">Nuevo Paralelo</label>
                                <select name="nuevo_paralelo" form="formSubirGrado" class="form-select" required>
                                    <option value="">Seleccionar...</option>
                                    <option value="A">A</option>
                                    <option value="B">B</option>
                                    <option value="C">C</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label form-label-rojo">Año Lectivo</label>
                                <input type="text" name="nuevo_anio" form="formSubirGrado" class="form-control" value="<?= date('Y') + 1 ?>" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label form-label-rojo d-none d-md-block">&nbsp;</label>
                                <a href="index.php" class="btn btn-dark-custom w-100"><i class="bi bi-arrow-left"></i> Volver</a>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label form-label-rojo d-none d-md-block">&nbsp;</label>
                                <button type="submit" name="subir_grado" form="formSubirGrado" class="btn btn-primary-custom w-100">
                                    <i class="bi bi-check-lg"></i> Promover Alumnos
                                </button>
                            </div>
                        </div>
                        
                        <div class="mt-4 pt-3 border-top text-muted small">
                            <i class="bi bi-info-circle me-1"></i> El <b>Año Lectivo</b> es el sello que separa los años escolares. Al cambiar el año (ej. 2024 a 2025), el sistema guarda las notas viejas en el historial y abre un espacio limpio para las nuevas notas del siguiente grado.
                        </div>
                    </div>

                    <div class="form-section shadow-sm mb-4">
                        <form method="GET" class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label form-label-rojo">Grado Actual</label>
                                <select name="filtro_grado" class="form-select">
                                    <option value="">Todos los grados</option>
                                    <?php foreach ($grados as $g): ?>
                                        <option value="<?= htmlspecialchars($g) ?>" <?= $filtro_grado === $g ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($g) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label form-label-rojo">Paralelo Actual</label>
                                <select name="filtro_paralelo" class="form-select">
                                    <option value="">Todos los paralelos</option>
                                    <?php foreach ($paralelos as $p): ?>
                                        <option value="<?= htmlspecialchars($p) ?>" <?= $filtro_paralelo === $p ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($p) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <div class="d-grid">
                                    <button type="submit" class="btn btn-primary-custom"><i class="bi bi-search"></i> Filtrar Lista</button>
                                </div>
                            </div>
                        </form>
                    </div>

                    <form method="POST" id="formSubirGrado">
                        <div class="form-section shadow-sm mb-0">
                            
                            <!-- ENCABEZADO RESPONSIVO CORREGIDO -->
                            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
                                <h5 class="text-danger fw-bold mb-0"><i class="bi bi-people me-1"></i> SELECCIONAR ESTUDIANTES</h5>
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn-boleta-negro" id="btnSeleccionarTodos">
                                        <i class="bi bi-check-all"></i> Seleccionar todos
                                    </button>
                                    <button type="button" class="btn-boleta-negro" id="btnDeseleccionarTodos">
                                        <i class="bi bi-x-circle"></i> Deseleccionar
                                    </button>
                                </div>
                            </div>

                            <!-- TABLA RESPONSIVA -->
                            <div class="custom-scroll-x">
                                <table class="table table-hover table-striped align-middle table-min-width mb-0">
                                    <thead class="table-dark">
                                        <tr>
                                            <th class="text-center" style="width: 5%;">
                                                <input type="checkbox" id="checkTodos" class="form-check-input" style="background-color: #fff; border-color: #fff;">
                                            </th>
                                            <th class="text-center" style="width: 5%;">N°</th>
                                            <th style="width: 40%;">ALUMNO</th>
                                            <th class="text-center" style="width: 15%;">GRADO</th>
                                            <th class="text-center" style="width: 15%;">PARALELO</th>
                                            <th class="text-center" style="width: 20%;">AÑO ACTUAL</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        if ($res_estudiantes && mysqli_num_rows($res_estudiantes) > 0) {
                                            $contador = $offset + 1;
                                            while ($est = mysqli_fetch_assoc($res_estudiantes)) {
                                        ?>
                                            <tr>
                                                <td class="text-center">
                                                    <input type="checkbox" name="estudiantes[]" value="<?= $est['id'] ?>" class="form-check-input check-estudiante">
                                                </td>
                                                <td class="text-center"><span class="badge-numero"><?= $contador++ ?></span></td>
                                                <td class="nombre-alumno"><?= htmlspecialchars($est['apellido'] . ', ' . $est['nombre']) ?></td>
                                                <td class="text-center"><span class="badge bg-primary px-3 py-2"><?= htmlspecialchars($est['grado']) ?></span></td>
                                                <td class="text-center"><span class="badge bg-primary px-3 py-2"><?= htmlspecialchars($est['paralelo'] ?? 'N/A') ?></span></td>
                                                <td class="text-center"><span class="badge bg-dark px-3 py-2"><?= htmlspecialchars($est['anio_lectivo'] ?? date('Y')) ?></span></td>
                                            </tr>
                                        <?php 
                                            }
                                        } else { 
                                        ?>
                                            <tr>
                                                <td colspan="6" class="text-center py-5 text-muted">
                                                    <i class="bi bi-people display-4"></i>
                                                    <h5 class="mt-3">No se encontraron estudiantes</h5>
                                                    <p>Prueba cambiando los filtros de arriba.</p>
                                                </td>
                                            </tr>
                                        <?php 
                                        } 
                                        ?>
                                    </tbody>
                                </table>
                            </div>

                            <?php if ($total_paginas > 1): ?>
                            <div class="mt-4 custom-scroll-x">
                                <nav aria-label="Paginación de estudiantes">
                                    <ul class="pagination justify-content-center mb-0 pagination-min-width flex-nowrap">
                                        <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                                            <a class="page-link" href="?filtro_grado=<?= urlencode($filtro_grado) ?>&filtro_paralelo=<?= urlencode($filtro_paralelo) ?>&pagina=<?= $pagina - 1 ?>"><i class="bi bi-chevron-left"></i></a>
                                        </li>
                                        
                                        <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                                            <li class="page-item <?= ($pagina == $i) ? 'active' : '' ?>">
                                                <a class="page-link" href="?filtro_grado=<?= urlencode($filtro_grado) ?>&filtro_paralelo=<?= urlencode($filtro_paralelo) ?>&pagina=<?= $i ?>"><?= $i ?></a>
                                            </li>
                                        <?php endfor; ?>
                                        
                                        <li class="page-item <?= ($pagina >= $total_paginas) ? 'disabled' : '' ?>">
                                            <a class="page-link" href="?filtro_grado=<?= urlencode($filtro_grado) ?>&filtro_paralelo=<?= urlencode($filtro_paralelo) ?>&pagina=<?= $pagina + 1 ?>"><i class="bi bi-chevron-right"></i></a>
                                        </li>
                                    </ul>
                                </nav>
                            </div>
                            <?php endif; ?>
                        </div>
                    </form>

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
        const checkTodos = document.getElementById('checkTodos');
        const checksEstudiante = document.querySelectorAll('.check-estudiante');

        checkTodos.addEventListener('change', function () {
            checksEstudiante.forEach(c => c.checked = this.checked);
        });

        document.getElementById('btnSeleccionarTodos').addEventListener('click', function () {
            checksEstudiante.forEach(c => c.checked = true);
            checkTodos.checked = true;
        });

        document.getElementById('btnDeseleccionarTodos').addEventListener('click', function () {
            checksEstudiante.forEach(c => c.checked = false);
            checkTodos.checked = false;
        });

        document.getElementById('formSubirGrado').addEventListener('submit', function (e) {
            const seleccionados = document.querySelectorAll('.check-estudiante:checked').length;
            if (seleccionados === 0) {
                e.preventDefault();
                alert('Debes seleccionar al menos un estudiante.');
            }
        });
    </script>
</body>
</html>