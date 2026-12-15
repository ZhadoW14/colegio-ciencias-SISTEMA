<?php
session_start();

if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

include_once "../../config/db.php";

$activePage = 'notas';

function calcular_clasificacion($nota_numerica)
{
    if ($nota_numerica === null || $nota_numerica === '') return null;
    $nota = (float)$nota_numerica;
    if ($nota >= 18)      return 'AD';
    elseif ($nota >= 14)  return 'A';
    elseif ($nota >= 11)  return 'B';
    else                  return 'C';
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['accion'] ?? '') === 'guardar_en_linea') {
    
    $id                = (int)($_POST['id'] ?? 0);
    $bimestre          = $_POST['bimestre'] ?? null;
    $nueva_nota        = trim($_POST['nueva_nota'] ?? '');
    $nueva_observacion = trim($_POST['nueva_observacion'] ?? '');

    if ($id > 0 && is_numeric($bimestre) && $bimestre >= 1 && $bimestre <= 4) {
        $bimestre_int         = (int)$bimestre;
        $nota_columna         = "nota_b{$bimestre_int}";
        $nl_columna           = "nl_b{$bimestre_int}";
        $observacion_columna  = "conclusion_descriptiva_b{$bimestre_int}";

        $nota_valor = null;
        if ($nueva_nota !== '') {
            $nota_valor = round((float)$nueva_nota);
            if ($nota_valor < 0)  $nota_valor = 0;
            if ($nota_valor > 20) $nota_valor = 20;
            $nota_valor = (int)$nota_valor;
        }

        $nueva_clasificacion = calcular_clasificacion($nota_valor);
        $observacion_valor  = ($nueva_observacion === '') ? null : $nueva_observacion;

        $sql_update = "
            UPDATE notas 
            SET 
                `{$nota_columna}` = ?, 
                `{$nl_columna}` = ?, 
                `{$observacion_columna}` = ?
            WHERE id = ?
        ";

        $stmt = mysqli_prepare($conn, $sql_update);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "issi", $nota_valor, $nueva_clasificacion, $observacion_valor, $id);
            if (mysqli_stmt_execute($stmt)) {
                $_SESSION['success'] = "Registro actualizado correctamente.";
            } else {
                $_SESSION['error'] = "Error al actualizar: " . mysqli_error($conn);
            }
            mysqli_stmt_close($stmt);
        }
    }
    $pagina_actual = $_POST['pagina_actual'] ?? 1;
    $anio_actual = $_POST['anio_actual'] ?? date('Y');
    header("Location: index.php?grado=$grado&paralelo=$paralelo&materia_id=$materia_id&bimestre=$bimestre&anio=$anio_actual&pagina=$pagina_actual");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['accion'] ?? '') === 'eliminar_nota') {
    $id = (int)($_POST['id'] ?? 0);
    $bimestre = (int)($_POST['bimestre'] ?? 0);
    
    if ($id > 0 && $bimestre >= 1 && $bimestre <= 4) {
        $nota_columna         = "nota_b{$bimestre}";
        $nl_columna           = "nl_b{$bimestre}";
        $observacion_columna  = "conclusion_descriptiva_b{$bimestre}";

        $sql_delete = "UPDATE notas SET `{$nota_columna}` = NULL, `{$nl_columna}` = NULL, `{$observacion_columna}` = NULL WHERE id = ?";
        $stmt = mysqli_prepare($conn, $sql_delete);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $_SESSION['success'] = "Nota y comentarios eliminados.";
        }
    }
    $pagina_actual = $_POST['pagina_actual'] ?? 1;
    $anio_actual = $_POST['anio_actual'] ?? date('Y');
    header("Location: index.php?grado=$grado&paralelo=$paralelo&materia_id=$materia_id&bimestre=$bimestre&anio=$anio_actual&pagina=$pagina_actual");
    exit();
}

$grado      = $_GET['grado'] ?? '';
$paralelo   = $_GET['paralelo'] ?? '';
$materia_id = $_GET['materia_id'] ?? '';
$bimestre   = $_GET['bimestre'] ?? '';
$anioActual = $_GET['anio'] ?? date('Y'); // Ahora toma el año del selector o el actual

// Generar lista de años para el selector (ej. de 2023 a 2030)
$anios_disponibles = range(date('Y') - 2, date('Y') + 3);

$pagina = isset($_GET['pagina']) && is_numeric($_GET['pagina']) ? (int)$_GET['pagina'] : 1;
if ($pagina < 1) $pagina = 1;
$limite = 15; 
$offset = ($pagina - 1) * $limite;

$nota_columna = $nl_columna = $observacion_columna = '';
if (!empty($bimestre) && is_numeric($bimestre) && $bimestre >= 1 && $bimestre <= 4) {
    $nota_columna        = 'nota_b' . $bimestre;
    $nl_columna          = 'nl_b' . $bimestre;
    $observacion_columna = 'conclusion_descriptiva_b' . $bimestre;
}

$materias = [];
$res = mysqli_query($conn, "SELECT id, nombre FROM materias ORDER BY nombre");
while ($m = mysqli_fetch_assoc($res)) { $materias[] = $m; }

$grados = [];
$res = mysqli_query($conn, "SELECT DISTINCT grado FROM estudiantes WHERE estado = 'activo' ORDER BY grado");
while ($g = mysqli_fetch_assoc($res)) { $grados[] = $g['grado']; }

$paralelos = [];
$res = mysqli_query($conn, "SELECT DISTINCT paralelo FROM estudiantes WHERE estado = 'activo' ORDER BY paralelo");
while ($p = mysqli_fetch_assoc($res)) { $paralelos[] = $p['paralelo']; }

$where_sql = "";
$tipos = '';
$parametros = [];
$total_registros = 0;

if (!empty($grado) && !empty($paralelo) && !empty($materia_id)) {
    $where_sql = " WHERE n.anio_lectivo = ? AND e.grado = ? AND e.paralelo = ? AND n.materia_id = ? AND e.estado = 'activo' ";
    $tipos = 'sssi';
    $parametros = [$anioActual, $grado, $paralelo, $materia_id];

    $sql_count = "SELECT COUNT(*) as total FROM notas n JOIN estudiantes e ON n.estudiante_id = e.id " . $where_sql;
    $stmt_count = mysqli_prepare($conn, $sql_count);
    if ($stmt_count) {
        mysqli_stmt_bind_param($stmt_count, $tipos, ...$parametros);
        mysqli_stmt_execute($stmt_count);
        $res_count = mysqli_stmt_get_result($stmt_count);
        if ($row_count = mysqli_fetch_assoc($res_count)) {
            $total_registros = $row_count['total'];
        }
        mysqli_stmt_close($stmt_count);
    }
}

$total_paginas = ceil($total_registros / $limite);

$sql = "
    SELECT 
        n.id, n.estudiante_id, n.materia_id, n.anio_lectivo,
        n.nota_b1, n.nl_b1, n.conclusion_descriptiva_b1,
        n.nota_b2, n.nl_b2, n.conclusion_descriptiva_b2,
        n.nota_b3, n.nl_b3, n.conclusion_descriptiva_b3,
        n.nota_b4, n.nl_b4, n.conclusion_descriptiva_b4,
        e.nombre   AS estudiante_nombre,
        e.apellido AS estudiante_apellido,
        e.grado, e.paralelo,
        p.nombres   AS profesor_nombres,
        p.apellidos AS profesor_apellidos,
        m.nombre    AS materia_nombre,
        pm.profesor_id AS profesor_actual_id
    FROM notas n
    JOIN estudiantes e ON n.estudiante_id = e.id
    JOIN materias m    ON n.materia_id = m.id
    LEFT JOIN profesor_materia pm 
           ON m.id = pm.materia_id 
          AND pm.activo = 1
          AND pm.grado = e.grado
          AND pm.paralelo = e.paralelo
    LEFT JOIN profesores p ON pm.profesor_id = p.id
";

if (!empty($where_sql)) {
    $sql .= $where_sql;
    $sql .= " ORDER BY e.apellido ASC, e.nombre ASC LIMIT ? OFFSET ? ";
    $tipos .= 'ii';
    $parametros[] = $limite;
    $parametros[] = $offset;
} else {
    $sql .= " WHERE 1=0 ";
}

$resultado = null;
$stmt = mysqli_prepare($conn, $sql);
if ($stmt) {
    if (!empty($parametros)) {
        mysqli_stmt_bind_param($stmt, $tipos, ...$parametros);
    }
    mysqli_stmt_execute($stmt);
    $resultado = mysqli_stmt_get_result($stmt);
    mysqli_stmt_close($stmt);
}

mysqli_close($conn);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Notas | I.E.P. Ciencias - Tacna</title>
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

        .notas-card { border: none; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); overflow: hidden; }
        .filter-card { background: #ffffff; border-radius: 12px; border: 1px solid #eaeaea; }
        
        .btn-primary-custom { background: #1f2937; border: none; color: white; padding: 10px 20px; border-radius: 8px; font-weight: 600; transition: 0.3s; }
        .btn-primary-custom:hover { background: #111827; color: white; }
        .btn-logout { background:#dc3545; border:none; color:#fff; border-radius:50rem; padding:10px 24px; font-weight:600; box-shadow:0 4px 12px rgba(220,53,69,.3); transition:all .25s ease; }
        .btn-logout:hover { background:#c82333; color:#fff; transform:translateY(-2px); box-shadow:0 6px 16px rgba(220,53,69,.45); }
        
        .table-info-bar { background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 12px 20px; display: flex; align-items: center; gap: 15px; font-size: 0.85rem; color: #475569; font-weight: 600; }
        .table-info-bar i { color: #dc3545; }

        .filter-card .form-label { color: #dc3545 !important; font-weight: 700 !important; text-transform: uppercase; font-size: 0.95rem; letter-spacing: 0.05em; }

        .table-input { border: 1px solid transparent; border-radius: 6px; padding: 6px; width: 100%; max-width: 80px; transition: 0.2s; background: transparent; text-align: center; font-weight: bold; color: #0f172a; }
        .table-input:focus { border-color: #dc3545; background: #fff; outline: none; box-shadow: 0 0 0 3px rgba(220,53,69,0.1); }
        .table-input.nota-input { font-size: 1.1rem; font-weight: 700; }
        .table-input.nota-input.nota-aprobada { color: #16a34a !important; }
        .table-input.nota-input.nota-desaprobada { color: #dc2626 !important; }
        .table-input.comentario-input { text-align: left; max-width: 100%; font-weight: 500; font-size: 0.88rem; background: #f8fafc; border: 1px solid #e2e8f0; color: #1e293b; padding: 8px 10px; }
        .table-input.comentario-input::placeholder { color: #94a3b8; font-style: italic; }
        .table-input.comentario-input:focus { background: #ffffff; border-color: #dc3545; color: #0f172a; font-weight: 600; }

        .comentario-mostrado { font-size: 0.82rem; color: #1e293b; background: #f1f5f9; border-left: 3px solid #dc3545; padding: 6px 10px; border-radius: 4px; line-height: 1.4; }

        .btn-accion-negro { background: #1f2937; border: 1px solid #1f2937; color: #ffffff; width: 34px; height: 34px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; transition: 0.2s; font-size: 1rem; }
        .btn-accion-negro:hover { background: #111827; border-color: #111827; color: #ffffff; transform: translateY(-1px); }

        .badge-id { background: #f1f5f9; color: #475569; font-weight: 700; padding: 6px 10px; border-radius: 6px; }

        .pagination .page-link { color: #1f2937; border: 1px solid #d1d5db; padding: 8px 16px; font-weight: 600; border-radius: 8px; margin: 0 4px; transition: 0.2s; background: #ffffff; }
        .pagination .page-link:hover { background: #1f2937; color: #ffffff; border-color: #1f2937; }
        .pagination .page-item.active .page-link { background: #1f2937; border-color: #1f2937; color: #ffffff; box-shadow: 0 4px 10px rgba(31, 41, 55, 0.35); }
        .pagination .page-item.disabled .page-link { color: #c0c4cc; background: #f8fafc; border-color: #e5e7eb; }

        .nota-consolidada { font-weight: 800; }
        .nota-consolidada.aprobada { color: #16a34a; }
        .nota-consolidada.desaprobada { color: #dc2626; }
        
        .profesor-nombre {color: #dc3545 !important; font-weight: 700 !important;}

        .custom-scroll-x { overflow-x: auto; -webkit-overflow-scrolling: touch; padding-bottom: 5px; }
        .custom-scroll-x::-webkit-scrollbar { height: 8px; }
        .custom-scroll-x::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        .custom-scroll-x::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 4px; }
        
        .table-min-width { min-width: 800px; }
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
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-pencil-square"></i> GESTIÓN DE NOTAS</h2>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../../login/logout.php" class="btn btn-logout rounded-pill px-3 px-md-4">Cerrar sesión</a>
                    <button class="btn btn-danger d-md-none rounded-circle" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm rounded-3"><i class="bi bi-check-circle-fill me-2"></i> <?= $_SESSION['success'] ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3"><i class="bi bi-exclamation-triangle-fill me-2"></i> <?= $_SESSION['error'] ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>

            <div class="card notas-card">
                <div class="card-body">
                    <div class="card filter-card mb-4 shadow-sm">
                        <div class="card-body">
                            <form method="GET" class="row g-3 align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label">Grado:</label>
                                    <select name="grado" class="form-select" required>
                                        <option value="">Seleccione</option>
                                        <?php foreach ($grados as $g): ?>
                                            <option value="<?= htmlspecialchars($g) ?>" <?= ($g == $grado) ? 'selected' : '' ?>><?= htmlspecialchars($g) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Sección:</label>
                                    <select name="paralelo" class="form-select" required>
                                        <option value="">Seleccione</option>
                                        <?php foreach ($paralelos as $p): ?>
                                            <option value="<?= htmlspecialchars($p) ?>" <?= ($p == $paralelo) ? 'selected' : '' ?>><?= htmlspecialchars($p) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Materia:</label>
                                    <select name="materia_id" class="form-select" required>
                                        <option value="">Seleccione</option>
                                        <?php foreach ($materias as $m): ?>
                                            <option value="<?= htmlspecialchars($m['id']) ?>" <?= ($m['id'] == $materia_id) ? 'selected' : '' ?>><?= htmlspecialchars($m['nombre']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Año Lectivo:</label>
                                    <select name="anio" class="form-select">
                                        <?php foreach ($anios_disponibles as $a): ?>
                                            <option value="<?= $a ?>" <?= ($a == $anioActual) ? 'selected' : '' ?>><?= $a ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3 mt-3">
                                    <label class="form-label">Bimestre:</label>
                                    <select name="bimestre" class="form-select">
                                        <option value="">Consolidado</option>
                                        <option value="1" <?= ($bimestre == "1") ? 'selected' : '' ?>>1er Bimestre</option>
                                        <option value="2" <?= ($bimestre == "2") ? 'selected' : '' ?>>2do Bimestre</option>
                                        <option value="3" <?= ($bimestre == "3") ? 'selected' : '' ?>>3er Bimestre</option>
                                        <option value="4" <?= ($bimestre == "4") ? 'selected' : '' ?>>4to Bimestre</option>
                                    </select>
                                </div>
                                <div class="col-md-9 mt-3">
                                    <button class="btn btn-primary-custom w-100" type="submit"><i class="bi bi-search me-2"></i> Buscar Notas</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <?php if (!empty($grado) && !empty($paralelo) && !empty($materia_id)): ?>
                        <div class="card shadow-sm border-0 rounded-4">
                            
                            <div class="table-info-bar">
                                <div><i class="bi bi-mortarboard-fill"></i> <?= htmlspecialchars($grado) ?> - <?= htmlspecialchars($paralelo) ?></div>
                                <div class="text-muted">|</div>
                                <div><i class="bi bi-calendar-event"></i> Año: <?= htmlspecialchars($anioActual) ?></div>
                                <div class="text-muted">|</div>
                                <div><i class="bi bi-clock"></i> <?= !empty($bimestre) ? $bimestre . 'º Bimestre' : 'Consolidado Anual' ?></div>
                            </div>

                            <div class="card-body p-0">
                                <div class="custom-scroll-x">
                                    <table class="table table-hover table-striped align-middle table-min-width mb-0">
                                        <thead class="table-dark">
                                            <tr>
                                                <th class="text-center" style="width: 5%;">N°</th>
                                                <th style="width: 25%;">ESTUDIANTE</th>
                                                <th style="width: 20%;">PROFESOR</th>
                                                <?php if(empty($bimestre)): ?>
                                                    <th class="text-center" style="width: 8%;">B1</th>
                                                    <th class="text-center" style="width: 8%;">B2</th>
                                                    <th class="text-center" style="width: 8%;">B3</th>
                                                    <th class="text-center" style="width: 8%;">B4</th>
                                                    <th style="width: 18%;">COMENTARIOS</th>
                                                <?php else: ?>
                                                    <th class="text-center" style="width: 10%;">NOTA</th>
                                                    <th style="width: 30%;">COMENTARIO</th>
                                                    <th class="text-center" style="width: 12%;">ACCIONES</th>
                                                <?php endif; ?>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if ($resultado && mysqli_num_rows($resultado) > 0): ?>
                                                <?php 
                                                $contador = $offset + 1;
                                                while ($n = mysqli_fetch_assoc($resultado)): 
                                                ?>
                                                    <tr>
                                                        <td class="text-center"><span class="badge-id"><?= $contador++ ?></span></td>
                                                        <td class="fw-bold text-dark">
                                                            <?= htmlspecialchars($n['estudiante_apellido'] . ' ' . $n['estudiante_nombre']) ?>
                                                        </td>
                                                        <td class="profesor-nombre">
                                                            <?= htmlspecialchars(($n['profesor_apellidos'] ?? '—') . ' ' . ($n['profesor_nombres'] ?? '')) ?>
                                                        </td>
                                                        
                                                        <?php if(empty($bimestre)): ?>
                                                            <?php
                                                            $b1 = $n['nota_b1'];
                                                            $b2 = $n['nota_b2'];
                                                            $b3 = $n['nota_b3'];
                                                            $b4 = $n['nota_b4'];
                                                            ?>
                                                            <td class="text-center nota-consolidada <?= ($b1 !== null && $b1 !== '' && $b1 < 11) ? 'desaprobada' : (($b1 !== null && $b1 !== '') ? 'aprobada' : '') ?>"><?= $b1 ?? '-' ?></td>
                                                            <td class="text-center nota-consolidada <?= ($b2 !== null && $b2 !== '' && $b2 < 11) ? 'desaprobada' : (($b2 !== null && $b2 !== '') ? 'aprobada' : '') ?>"><?= $b2 ?? '-' ?></td>
                                                            <td class="text-center nota-consolidada <?= ($b3 !== null && $b3 !== '' && $b3 < 11) ? 'desaprobada' : (($b3 !== null && $b3 !== '') ? 'aprobada' : '') ?>"><?= $b3 ?? '-' ?></td>
                                                            <td class="text-center nota-consolidada <?= ($b4 !== null && $b4 !== '' && $b4 < 11) ? 'desaprobada' : (($b4 !== null && $b4 !== '') ? 'aprobada' : '') ?>"><?= $b4 ?? '-' ?></td>
                                                            <td>
                                                                <?php
                                                                $comentarios = array_filter([
                                                                    $n['conclusion_descriptiva_b1'],
                                                                    $n['conclusion_descriptiva_b2'],
                                                                    $n['conclusion_descriptiva_b3'],
                                                                    $n['conclusion_descriptiva_b4']
                                                                ]);
                                                                if (!empty($comentarios)) {
                                                                    echo '<div class="comentario-mostrado">' . htmlspecialchars(implode(' | ', $comentarios)) . '</div>';
                                                                } else {
                                                                    echo '<span class="text-muted small fst-italic">Sin comentarios</span>';
                                                                }
                                                                ?>
                                                            </td>
                                                        <?php else: ?>
                                                            <form method="POST" class="d-flex align-items-center">
                                                                <input type="hidden" name="accion" value="guardar_en_linea">
                                                                <input type="hidden" name="id" value="<?= $n['id'] ?>">
                                                                <input type="hidden" name="bimestre" value="<?= $bimestre ?>">
                                                                <input type="hidden" name="pagina_actual" value="<?= $pagina ?>">
                                                                <input type="hidden" name="anio_actual" value="<?= $anioActual ?>">
                                                                
                                                                <?php
                                                                $nota_actual = $n[$nota_columna] ?? null;
                                                                $clase_nota = '';
                                                                if ($nota_actual !== null && $nota_actual !== '') {
                                                                    $clase_nota = ((int)$nota_actual < 11) ? 'nota-desaprobada' : 'nota-aprobada';
                                                                }
                                                                ?>
                                                                <td class="text-center">
                                                                    <input type="number" step="0.1" name="nueva_nota" 
                                                                        class="table-input nota-input <?= $clase_nota ?>" 
                                                                        value="<?= htmlspecialchars($nota_actual ?? '') ?>" 
                                                                        min="0" max="20" placeholder="-"
                                                                        data-nota-input="1">
                                                                </td>
                                                                <td>
                                                                    <input type="text" name="nueva_observacion" class="table-input comentario-input" 
                                                                        value="<?= htmlspecialchars($n[$observacion_columna] ?? '') ?>" 
                                                                        placeholder="Escribir comentario...">
                                                                </td>
                                                                <td class="text-center">
                                                                    <div class="d-flex justify-content-center gap-1">
                                                                        <button type="submit" class="btn-accion-negro" title="Guardar"><i class="bi bi-check-lg"></i></button>
                                                                        <button type="button" class="btn-accion-negro" title="Borrar Nota" onclick="borrarNota(<?= $n['id'] ?>, <?= $bimestre ?>, <?= $pagina ?>, <?= $anioActual ?>)"><i class="bi bi-trash"></i></button>
                                                                    </div>
                                                                </td>
                                                            </form>
                                                        <?php endif; ?>
                                                    </tr>
                                                <?php endwhile; ?>
                                            <?php else: ?>
                                                <tr>
                                                    <td colspan="6" class="text-center py-5">
                                                        <div class="text-muted">
                                                            <i class="bi bi-inbox display-1 text-secondary"></i>
                                                            <h5 class="mt-3">No hay notas registradas</h5>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            
                            <?php if ($total_paginas > 1): ?>
                            <div class="card-footer bg-white border-top pt-4 pb-3 custom-scroll-x">
                                <nav aria-label="Paginación de notas">
                                    <ul class="pagination justify-content-center mb-0 pagination-min-width">
                                        <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                                            <a class="page-link" href="?grado=<?= urlencode($grado) ?>&paralelo=<?= urlencode($paralelo) ?>&materia_id=<?= urlencode($materia_id) ?>&bimestre=<?= urlencode($bimestre) ?>&anio=<?= urlencode($anioActual) ?>&pagina=<?= $pagina - 1 ?>"><i class="bi bi-chevron-left"></i></a>
                                        </li>
                                        
                                        <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                                            <li class="page-item <?= ($pagina == $i) ? 'active' : '' ?>">
                                                <a class="page-link" href="?grado=<?= urlencode($grado) ?>&paralelo=<?= urlencode($paralelo) ?>&materia_id=<?= urlencode($materia_id) ?>&bimestre=<?= urlencode($bimestre) ?>&anio=<?= urlencode($anioActual) ?>&pagina=<?= $i ?>"><?= $i ?></a>
                                            </li>
                                        <?php endfor; ?>
                                        
                                        <li class="page-item <?= ($pagina >= $total_paginas) ? 'disabled' : '' ?>">
                                            <a class="page-link" href="?grado=<?= urlencode($grado) ?>&paralelo=<?= urlencode($paralelo) ?>&materia_id=<?= urlencode($materia_id) ?>&bimestre=<?= urlencode($bimestre) ?>&anio=<?= urlencode($anioActual) ?>&pagina=<?= $pagina + 1 ?>"><i class="bi bi-chevron-right"></i></a>
                                        </li>
                                    </ul>
                                </nav>
                            </div>
                            <?php endif; ?>
                            
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <div class="text-muted">
                                <i class="bi bi-pencil-square display-1 text-danger"></i>
                                <h3 class="mt-4 fw-bold text-dark">Sistema de Gestión de Notas</h3>
                                <p class="lead">Selecciona los filtros para comenzar a consultar las notas</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <form id="formBorrarNota" method="POST" style="display:none;">
        <input type="hidden" name="accion" value="eliminar_nota">
        <input type="hidden" name="id" id="delete-id">
        <input type="hidden" name="bimestre" id="delete-bimestre">
        <input type="hidden" name="pagina_actual" id="delete-pagina">
        <input type="hidden" name="anio_actual" id="delete-anio">
    </form>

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
        function borrarNota(id, bimestre, pagina, anio) {
            if (confirm('¿Estás seguro de eliminar esta nota y comentario?')) {
                document.getElementById('delete-id').value = id;
                document.getElementById('delete-bimestre').value = bimestre;
                document.getElementById('delete-pagina').value = pagina;
                document.getElementById('delete-anio').value = anio;
                document.getElementById('formBorrarNota').submit();
            }
        }

        function aplicarColorNota(input) {
            const val = input.value.trim();
            input.classList.remove('nota-aprobada', 'nota-desaprobada');
            if (val !== '') {
                const num = parseFloat(val);
                if (!isNaN(num)) {
                    if (num < 11) {
                        input.classList.add('nota-desaprobada');
                    } else {
                        input.classList.add('nota-aprobada');
                    }
                }
            }
        }

        document.querySelectorAll('input[data-nota-input="1"]').forEach(function(input) {
            aplicarColorNota(input);
        });

        document.addEventListener('blur', function(e) {
            if (e.target && e.target.classList.contains('nota-input')) {
                let val = e.target.value;
                if (val !== '') {
                    let num = parseFloat(val);
                    if (!isNaN(num)) {
                        if (num < 0) num = 0;
                        if (num > 20) num = 20;
                        e.target.value = Math.round(num);
                    }
                }
                aplicarColorNota(e.target);
            }
        }, true);

        document.addEventListener('input', function(e) {
            if (e.target && e.target.classList.contains('nota-input')) {
                let val = parseFloat(e.target.value);
                if (val > 20) e.target.value = 20;
                if (val < 0) e.target.value = 0;
                aplicarColorNota(e.target);
            }
        });
    </script>
</body>
</html>