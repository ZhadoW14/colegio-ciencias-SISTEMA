<?php
session_start();

if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

include_once "../../config/db.php";

$activePage = 'boletas';

$query_grados = "SELECT DISTINCT grado FROM estudiantes WHERE estado = 'activo' ORDER BY grado";
$result_grados = mysqli_query($conn, $query_grados) ?: die("Error al obtener grados: " . mysqli_error($conn));

$query_paralelos = "SELECT DISTINCT paralelo FROM estudiantes WHERE estado = 'activo' ORDER BY paralelo";
$result_paralelos = mysqli_query($conn, $query_paralelos) ?: die("Error al obtener paralelos: " . mysqli_error($conn));

$query_materias = "SELECT DISTINCT nombre FROM materias ORDER BY nombre";
$result_materias = mysqli_query($conn, $query_materias) ?: die("Error al obtener materias: " . mysqli_error($conn));

$buscar_grado  = $_GET['buscar_grado'] ?? '';
$buscar_nombre = $_GET['buscar_nombre'] ?? '';
$bimestre_sel  = $_GET['bimestre'] ?? '';
$anio_sel      = $_GET['anio'] ?? date('Y'); // Variable para el Año Lectivo
$pagina        = isset($_GET['pagina']) && is_numeric($_GET['pagina']) ? (int)$_GET['pagina'] : 1;
if ($pagina < 1) $pagina = 1;
$limite = 15;
$offset = ($pagina - 1) * $limite;

// Generar años disponibles para el selector
$anios_disponibles = range(date('Y') - 2, date('Y') + 3);

$condiciones = ["estado = 'activo'"];
$parametros = [];
$tipos = '';

if (!empty($buscar_grado)) {
    $condiciones[] = "grado LIKE ?";
    $tipos .= 's';
    $parametros[] = "%$buscar_grado%";
}
if (!empty($buscar_nombre)) {
    $condiciones[] = "(nombre LIKE ? OR apellido LIKE ?)";
    $tipos .= 'ss';
    $parametros[] = "%$buscar_nombre%";
    $parametros[] = "%$buscar_nombre%";
}

$where_sql = "WHERE " . implode(" AND ", $condiciones);

$sql_count = "SELECT COUNT(*) as total FROM estudiantes $where_sql";
$stmt_count = mysqli_prepare($conn, $sql_count);
if (!empty($parametros)) {
    mysqli_stmt_bind_param($stmt_count, $tipos, ...$parametros);
}
mysqli_stmt_execute($stmt_count);
$res_count = mysqli_stmt_get_result($stmt_count);
$total_registros = mysqli_fetch_assoc($res_count)['total'];
$total_paginas = ceil($total_registros / $limite);

$sql_estudiantes = "SELECT * FROM estudiantes $where_sql ORDER BY apellido, nombre LIMIT ? OFFSET ?";
$tipos .= 'ii';
$parametros[] = $limite;
$parametros[] = $offset;

$stmt_est = mysqli_prepare($conn, $sql_estudiantes);
mysqli_stmt_bind_param($stmt_est, $tipos, ...$parametros);
mysqli_stmt_execute($stmt_est);
$res_estudiantes = mysqli_stmt_get_result($stmt_est);

$bimestre_display_texto = '-';
if ($bimestre_sel !== '') {
    if ($bimestre_sel == '0') {
        $bimestre_display_texto = 'Consolidado Anual';
    } else {
        $bimestre_display_texto = $bimestre_sel . 'º Bimestre';
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Libretas | I.E.P. Ciencias - Tacna</title>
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
        
        .btn-primary-custom { 
            background: #1f2937; 
            border: none; 
            color: white; 
            padding: 10px 20px; 
            border-radius: 8px; 
            font-weight: 600; 
            transition: 0.3s; 
        }
        .btn-primary-custom:hover { background: #111827; color: white; }
        .btn-primary-custom:disabled { background: #9ca3af; cursor: not-allowed; }
        .btn-dark-custom { background: #1f2937; border: none; color: white; border-radius: 8px; font-weight: 600; transition: 0.3s; padding: 10px 20px; }
        .btn-dark-custom:hover { background: #111827; color: white; }
        .btn-dark-custom.disabled { background: #9ca3af; pointer-events: none; }
        .btn-dark-custom:disabled { background: #9ca3af; cursor: not-allowed; }

        .form-section { background: #ffffff; border: 1px solid #eaeaea; border-radius: 10px; padding: 20px; margin-bottom: 20px; }
        
        .stats-primary { 
            background: linear-gradient(135deg, #1f2937 0%, #111827 100%); 
            color: white; 
            border-radius: 8px; 
            padding: 0 15px;
            text-align: center; 
            height: 50px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }
        .stats-primary h6 { font-size: 0.8rem; margin: 0; line-height: 1.1; color: #e5e7eb; text-transform: uppercase; font-weight: 600; }
        .stats-primary h4 { font-size: 1.1rem; margin: 0; line-height: 1.1; color: #ffffff; }

        .search-box { position: relative; }
        .search-box .form-control { padding-left: 45px; border-radius: 10px; border: 2px solid #e9ecef; transition: 0.3s; }
        .search-box .form-control:focus { border-color: #dc3545; box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25); }
        .search-box i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #6c757d; z-index: 10; }

        .form-label-rojo {
            color: #dc3545 !important;
            font-weight: 700 !important;
            text-transform: uppercase !important;
            font-size: 0.85rem;
            letter-spacing: 0.05em;
            margin-bottom: 0.4rem;
        }

        .pagination .page-link { color: #1f2937; border: 1px solid #d1d5db; padding: 8px 16px; font-weight: 600; border-radius: 8px; margin: 0 4px; transition: 0.2s; background: #ffffff; }
        .pagination .page-link:hover { background: #1f2937; color: white; border-color: #1f2937; }
        .pagination .page-item.active .page-link { background: #1f2937; border-color: #1f2937; color: white; box-shadow: 0 4px 10px rgba(31, 41, 55, 0.35); }
        .pagination .page-item.disabled .page-link { color: #c0c4cc; background: #f8fafc; border-color: #e5e7eb; }

        .badge-numero {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 32px;
            height: 32px;
            background: #e2e8f0;
            color: #475569;
            font-weight: 700;
            border-radius: 6px;
            font-size: 0.9rem;
        }
        
        .nombre-alumno { font-weight: 700; color: #1e293b; }

        .btn-boleta-negro {
            background: #1f2937;
            border: 1px solid #1f2937;
            color: #ffffff;
            font-weight: 600;
            border-radius: 8px;
            padding: 6px 14px;
            font-size: 0.85rem;
            transition: 0.25s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }
        .btn-boleta-negro:hover {
            background: #111827;
            border-color: #111827;
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(31, 41, 55, 0.3);
        }
        .btn-logout { background:#dc3545; border:none; color:#fff; border-radius:50rem; padding:10px 24px; font-weight:600; box-shadow:0 4px 12px rgba(220,53,69,.3); transition:all .25s ease; }
        .btn-logout:hover { background:#c82333; color:#fff; transform:translateY(-2px); box-shadow:0 6px 16px rgba(220,53,69,.45); }

        .custom-scroll-x {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            padding-bottom: 5px;
        }
        .custom-scroll-x::-webkit-scrollbar { height: 8px; }
        .custom-scroll-x::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        .custom-scroll-x::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 4px; }
        .table-min-width { min-width: 700px; } 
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
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-file-earmark-text"></i> GENERACIÓN DE LIBRETAS</h2>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../../login/logout.php" class="btn btn-logout rounded-pill px-3 px-md-4">Cerrar sesión</a>
                    <button class="btn btn-danger d-md-none rounded-circle" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>

            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm rounded-3" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i> Tutor guardado correctamente.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> Error al guardar el tutor.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card boletas-card">
                <div class="card-body">
                    <div class="form-section shadow-sm">
                        <div class="row align-items-end">
                            <!-- SELECTOR DE AÑO LECTIVO -->
                            <div class="col-md-3">
                                <label for="anio-selector" class="form-label form-label-rojo">
                                    Año Lectivo
                                </label>
                                <select id="anio-selector" class="form-select border-danger" required>
                                    <?php foreach ($anios_disponibles as $a): ?>
                                        <option value="<?= $a ?>" <?= ($a == $anio_sel) ? 'selected' : '' ?>><?= $a ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <!-- SELECTOR DE BIMESTRE -->
                            <div class="col-md-5">
                                <label for="bimestre-selector" class="form-label form-label-rojo">
                                    Bimestre
                                </label>
                                <select id="bimestre-selector" class="form-select border-danger" required>
                                    <option value="">Seleccione...</option>
                                    <option value="0" <?= ($bimestre_sel === '0') ? 'selected' : '' ?>>Consolidado Anual</option>
                                    <option value="1" <?= ($bimestre_sel === '1') ? 'selected' : '' ?>>1er Bimestre</option>
                                    <option value="2" <?= ($bimestre_sel === '2') ? 'selected' : '' ?>>2do Bimestre</option>
                                    <option value="3" <?= ($bimestre_sel === '3') ? 'selected' : '' ?>>3er Bimestre</option>
                                    <option value="4" <?= ($bimestre_sel === '4') ? 'selected' : '' ?>>4to Bimestre</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <div class="stats-primary">
                                    <h6>Periodo Seleccionado</h6>
                                    <h4 id="bimestre-display" class="fw-bold"><?= htmlspecialchars($bimestre_display_texto) ?></h4>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-section shadow-sm">
                        <form action="generar_boletas_masa.php" method="POST" target="_blank" class="row g-3 align-items-end" id="form-masa">
                            <input type="hidden" name="bimestre" id="hidden-bimestre-masa" value="<?= htmlspecialchars($bimestre_sel) ?>">
                            <input type="hidden" name="anio" id="hidden-anio-masa" value="<?= htmlspecialchars($anio_sel) ?>">
                            <div class="col-md-4">
                                <label for="grado_masa" class="form-label form-label-rojo">Grado</label>
                                <select name="grado" id="grado_masa" class="form-select" required>
                                    <option value="">Seleccione un grado</option>
                                    <?php mysqli_data_seek($result_grados, 0);
                                    while ($row_grado = mysqli_fetch_assoc($result_grados)): ?>
                                        <option value="<?= htmlspecialchars($row_grado['grado']) ?>"><?= htmlspecialchars($row_grado['grado']) ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="paralelo_masa" class="form-label form-label-rojo">Paralelo</label>
                                <select name="paralelo" id="paralelo_masa" class="form-select" required>
                                    <option value="">Seleccione un paralelo</option>
                                    <?php mysqli_data_seek($result_paralelos, 0);
                                    while ($row_paralelo = mysqli_fetch_assoc($result_paralelos)): ?>
                                        <option value="<?= htmlspecialchars($row_paralelo['paralelo']) ?>"><?= htmlspecialchars($row_paralelo['paralelo']) ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-primary-custom w-100">Generar Boletas Masivas</button>
                            </div>
                        </form>
                    </div>
                    
                    <div class="row mt-4">
                        <div class="col-md-6">
                            <div class="form-section h-100 shadow-sm">
                                <form action="generar_reporte_por_curso.php" method="POST" target="_blank" id="form-materia">
                                    <input type="hidden" name="bimestre" id="hidden-bimestre-materia" value="<?= htmlspecialchars($bimestre_sel) ?>">
                                    <input type="hidden" name="anio" id="hidden-anio-materia" value="<?= htmlspecialchars($anio_sel) ?>">
                                    <div class="mb-3">
                                        <label for="materia_boletas" class="form-label form-label-rojo">Materia</label>
                                        <select name="materia" id="materia_boletas" class="form-select" required>
                                            <option value="">Seleccione una materia</option>
                                            <?php mysqli_data_seek($result_materias, 0);
                                            while ($row_materia = mysqli_fetch_assoc($result_materias)): ?>
                                                <option value="<?= htmlspecialchars($row_materia['nombre']) ?>"><?= htmlspecialchars($row_materia['nombre']) ?></option>
                                            <?php endwhile; ?>
                                        </select>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label for="grado_boletas" class="form-label form-label-rojo">Grado</label>
                                                <select name="grado" id="grado_boletas" class="form-select" required>
                                                    <option value="">Seleccione un grado</option>
                                                    <?php mysqli_data_seek($result_grados, 0);
                                                    while ($row_grado = mysqli_fetch_assoc($result_grados)): ?>
                                                        <option value="<?= htmlspecialchars($row_grado['grado']) ?>"><?= htmlspecialchars($row_grado['grado']) ?></option>
                                                    <?php endwhile; ?>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label for="paralelo_boletas" class="form-label form-label-rojo">Paralelo</label>
                                                <select name="paralelo" id="paralelo_boletas" class="form-select" required>
                                                    <option value="">Seleccione un paralelo</option>
                                                    <?php mysqli_data_seek($result_paralelos, 0);
                                                    while ($row_paralelo = mysqli_fetch_assoc($result_paralelos)): ?>
                                                        <option value="<?= htmlspecialchars($row_paralelo['paralelo']) ?>"><?= htmlspecialchars($row_paralelo['paralelo']) ?></option>
                                                    <?php endwhile; ?>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-dark-custom w-100" id="btn-materia-report" <?= $bimestre_sel === '' ? 'disabled' : '' ?>>Generar Reporte</button>
                                </form>
                            </div>
                        </div>

                        <div class="col-md-6 mt-4 mt-md-0">
                            <div class="form-section h-100 shadow-sm">
                                <div class="d-grid gap-3">
                                    <a href="generar_reporte_puestos.php<?= $bimestre_sel !== '' ? '?bimestre='.$bimestre_sel.'&anio='.$anio_sel : '' ?>" id="link-reporte-general" class="btn btn-dark-custom <?= $bimestre_sel === '' ? 'disabled' : '' ?>" target="_blank">Reporte de Promedios y Puestos</a>
                                    <a href="generar_reporte_notas.php<?= $bimestre_sel !== '' ? '?bimestre='.$bimestre_sel.'&anio='.$anio_sel : '' ?>" id="link-reporte-general" class="btn btn-dark-custom <?= $bimestre_sel === '' ? 'disabled' : '' ?>" target="_blank"></i> Reporte de Notas Menores a 12</a>
                                    <form action="descargar_notas_excel.php" method="POST" target="_blank" id="form-excel">
                                        <input type="hidden" name="bimestre" id="hidden-bimestre-excel" value="<?= htmlspecialchars($bimestre_sel) ?>">
                                        <input type="hidden" name="anio" id="hidden-anio-excel" value="<?= htmlspecialchars($anio_sel) ?>">
                                        <button type="submit" class="btn btn-dark-custom w-100" id="btn-excel" <?= $bimestre_sel === '' ? 'disabled' : '' ?>>Reporte de Notas en Excel</button>
                                    </form>
                                </div>
                                <div class="mt-3 p-3 bg-light rounded">
                                    <small class="text-muted">
                                        <i class="bi bi-info-circle me-1"></i> Debe seleccionar un bimestre antes de generar los reportes.
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card boletas-card mt-4">
                <div class="card-body">
                    <form method="GET" class="row g-3 mb-4 align-items-end">
                        <input type="hidden" name="bimestre" value="<?= htmlspecialchars($bimestre_sel) ?>">
                        <input type="hidden" name="anio" value="<?= htmlspecialchars($anio_sel) ?>">
                        
                        <div class="col-md-4">
                            <div class="search-box">
                                <i class="bi bi-search"></i>
                                <input type="text" name="buscar_grado" id="grado-search" class="form-control" placeholder="Buscar por grado" value="<?= htmlspecialchars($buscar_grado) ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="search-box">
                                <i class="bi bi-search"></i>
                                <input type="text" name="buscar_nombre" id="nombre-search" class="form-control" placeholder="Buscar por nombre o apellido" value="<?= htmlspecialchars($buscar_nombre) ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary-custom w-100">Buscar</button>
                                <a href="index.php<?= $bimestre_sel !== '' ? '?bimestre='.$bimestre_sel.'&anio='.$anio_sel : '' ?>" class="btn btn-primary-custom w-100">Restablecer</a>
                            </div>
                        </div>
                    </form>

                    <div class="custom-scroll-x">
                        <table class="table table-hover table-striped align-middle table-min-width mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th class="text-center" style="width: 5%;">N°</th>
                                    <th style="width: 40%;">LISTA DE ALUMNOS</th>
                                    <th class="text-center" style="width: 18%;">GRADO</th>
                                    <th class="text-center" style="width: 18%;">PARALELO</th>
                                    <th class="text-center" style="width: 19%;">ACCIONES</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($res_estudiantes && mysqli_num_rows($res_estudiantes) > 0): 
                                    $contador = $offset + 1;
                                    while ($est = mysqli_fetch_assoc($res_estudiantes)): 
                                ?>
                                    <tr>
                                        <td class="text-center">
                                            <span class="badge-numero"><?= $contador++ ?></span>
                                        </td>
                                        <td class="nombre-alumno">
                                            <?= htmlspecialchars($est['apellido'] . ', ' . $est['nombre']) ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-primary px-3 py-2">
                                                <?= htmlspecialchars($est['grado']) ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-primary px-3 py-2">
                                                <?= htmlspecialchars($est['paralelo'] ?? 'N/A') ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <a href="generar_boleta.php?id_estudiante=<?= $est['id'] ?>&bimestre=<?= htmlspecialchars($bimestre_sel) ?>&anio=<?= htmlspecialchars($anio_sel) ?>" 
                                               class="btn-boleta-negro" 
                                               target="_blank"
                                               title="Generar boleta">
                                                <i class="bi bi-file-earmark-text"></i> Generar Boleta
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; else: ?>
                                    <tr>
                                        <td colspan="5" class="text-center py-5">
                                            <div class="text-muted">
                                                <i class="bi bi-people display-4"></i>
                                                <h5 class="mt-3">No se encontraron estudiantes</h5>
                                                <p>No hay estudiantes que coincidan con tu búsqueda.</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($total_paginas > 1): ?>
                    <div class="mt-4 custom-scroll-x">
                        <nav aria-label="Paginación de estudiantes">
                            <ul class="pagination justify-content-center mb-0 pagination-min-width">
                                <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?bimestre=<?= urlencode($bimestre_sel) ?>&anio=<?= urlencode($anio_sel) ?>&buscar_grado=<?= urlencode($buscar_grado) ?>&buscar_nombre=<?= urlencode($buscar_nombre) ?>&pagina=<?= $pagina - 1 ?>"><i class="bi bi-chevron-left"></i></a>
                                </li>
                                
                                <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                                    <li class="page-item <?= ($pagina == $i) ? 'active' : '' ?>">
                                        <a class="page-link" href="?bimestre=<?= urlencode($bimestre_sel) ?>&anio=<?= urlencode($anio_sel) ?>&buscar_grado=<?= urlencode($buscar_grado) ?>&buscar_nombre=<?= urlencode($buscar_nombre) ?>&pagina=<?= $i ?>"><?= $i ?></a>
                                    </li>
                                <?php endfor; ?>
                                
                                <li class="page-item <?= ($pagina >= $total_paginas) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?bimestre=<?= urlencode($bimestre_sel) ?>&anio=<?= urlencode($anio_sel) ?>&buscar_grado=<?= urlencode($buscar_grado) ?>&buscar_nombre=<?= urlencode($buscar_nombre) ?>&pagina=<?= $pagina + 1 ?>"><i class="bi bi-chevron-right"></i></a>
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
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Actualizar página al cambiar el año
        const anioSelect = document.getElementById('anio-selector');
        anioSelect.addEventListener('change', function() {
            const urlParams = new URLSearchParams(window.location.search);
            urlParams.set('anio', this.value);
            window.location.search = urlParams.toString();
        });

        // Actualizar página al cambiar el bimestre
        const bimestreSelect = document.getElementById('bimestre-selector');
        bimestreSelect.addEventListener('change', function() {
            const selectedValue = this.value;
            const urlParams = new URLSearchParams(window.location.search);
            if (selectedValue !== '') {
                urlParams.set('bimestre', selectedValue);
            } else {
                urlParams.delete('bimestre');
            }
            window.location.search = urlParams.toString();
        });

        const formBusqueda = document.querySelector('form[method="GET"]');
        if (formBusqueda) {
            formBusqueda.addEventListener('submit', function(e) {
                const b = document.getElementById('bimestre-selector').value;
                if (b === '') {
                    e.preventDefault();
                    alert('Por favor, seleccione un Bimestre o el Consolidado antes de buscar o generar boletas.');
                }
            });
        }
    });
    </script>
</body>
</html>