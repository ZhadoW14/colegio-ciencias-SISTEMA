<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}
require_once "../../config/db.php";
$activePage = 'materias';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php");
    exit();
}
$id_materia = intval($_GET['id']);

$stmt = mysqli_prepare($conn, "SELECT * FROM materias WHERE id = ?");
mysqli_stmt_bind_param($stmt, "i", $id_materia);
mysqli_stmt_execute($stmt);
$materia = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$materia) {
    header("Location: index.php");
    exit();
}

$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['accion'] ?? '') === 'actualizar_materia') {
    $nombre      = trim($_POST['nombre'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');

    if (empty($nombre)) {
        $mensaje = "⚠️ El nombre de la materia es obligatorio.";
        $tipo_mensaje = "warning";
    } else {
        $sql = "UPDATE materias SET nombre = ?, descripcion = ? WHERE id = ?";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "ssi", $nombre, $descripcion, $id_materia);
        if (mysqli_stmt_execute($stmt)) {
            $mensaje = "✅ Materia actualizada correctamente.";
            $tipo_mensaje = "success";
            $stmt = mysqli_prepare($conn, "SELECT * FROM materias WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "i", $id_materia);
            mysqli_stmt_execute($stmt);
            $materia = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        } else {
            $mensaje = "❌ Error al actualizar: " . mysqli_error($conn);
            $tipo_mensaje = "danger";
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['accion'] ?? '') === 'asignar_docente') {
    $profesor_id = intval($_POST['profesor_id'] ?? 0);
    $grado       = trim($_POST['grado'] ?? '');
    $paralelo    = trim($_POST['paralelo'] ?? '');
    $anio        = intval($_POST['anio_escolar'] ?? date('Y'));

    if (!$profesor_id || !$grado || !$paralelo) {
        $mensaje = "⚠️ Completa profesor, grado y sección.";
        $tipo_mensaje = "warning";
    } else {
        $stmt = mysqli_prepare($conn, "SELECT estado, nombres, apellidos FROM profesores WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $profesor_id);
        mysqli_stmt_execute($stmt);
        $prof = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$prof || strtolower($prof['estado']) !== 'activo') {
            $mensaje = "⚠️ Solo puedes asignar profesores activos.";
            $tipo_mensaje = "warning";
        } else {
            $stmt = mysqli_prepare($conn, "
                SELECT pm.id, CONCAT(p.nombres, ' ', p.apellidos) AS profesor_actual
                FROM profesor_materia pm
                INNER JOIN profesores p ON pm.profesor_id = p.id
                WHERE pm.materia_id = ? AND pm.grado = ? AND pm.paralelo = ?
                  AND pm.anio_escolar = ? AND pm.activo = 1
                LIMIT 1
            ");
            mysqli_stmt_bind_param($stmt, "issi", $id_materia, $grado, $paralelo, $anio);
            mysqli_stmt_execute($stmt);
            $existente = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

            mysqli_begin_transaction($conn);
            try {
                $profesor_anterior = null;
                if ($existente) {
                    $stmt = mysqli_prepare($conn, "
                        UPDATE profesor_materia 
                        SET activo = 0, fecha_fin = CURDATE(), 
                            motivo_cambio = 'Reemplazo de docente'
                        WHERE id = ?
                    ");
                    mysqli_stmt_bind_param($stmt, "i", $existente['id']);
                    if (!mysqli_stmt_execute($stmt)) {
                        throw new Exception("Error al cerrar la asignación anterior: " . mysqli_error($conn));
                    }
                    $profesor_anterior = $existente['profesor_actual'];
                }

                $stmt = mysqli_prepare($conn, "
                    INSERT INTO profesor_materia 
                    (profesor_id, materia_id, grado, paralelo, anio_escolar, activo, fecha_inicio)
                    VALUES (?, ?, ?, ?, ?, 1, CURDATE())
                ");
                mysqli_stmt_bind_param($stmt, "iissi", $profesor_id, $id_materia, $grado, $paralelo, $anio);
                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception("Error al insertar la asignación: " . mysqli_error($conn));
                }

                mysqli_commit($conn);

                if ($profesor_anterior) {
                    $mensaje = "🔄 Docente reemplazado. <b>" . htmlspecialchars($profesor_anterior) . "</b> quedó inactivo.";
                } else {
                    $mensaje = "✅ Docente asignado correctamente.";
                }
                $tipo_mensaje = "success";

            } catch (Exception $e) {
                mysqli_rollback($conn);
                $mensaje = "⚠️ " . $e->getMessage();
                $tipo_mensaje = "danger";
            }
        }
    }
}

if (isset($_GET['quitar'])) {
    $id_quitar = intval($_GET['quitar']);
    $stmt = mysqli_prepare($conn, "
        UPDATE profesor_materia 
        SET activo = 0, fecha_fin = CURDATE(), 
            motivo_cambio = 'Eliminado manualmente'
        WHERE id = ? AND materia_id = ?
    ");
    mysqli_stmt_bind_param($stmt, "ii", $id_quitar, $id_materia);
    if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) > 0) {
        $mensaje = "🗑️ Asignación eliminada.";
        $tipo_mensaje = "success";
    } else {
        $mensaje = "⚠️ No se pudo eliminar la asignación.";
        $tipo_mensaje = "warning";
    }
}

$profesores = mysqli_query($conn, "
    SELECT id, nombres, apellidos 
    FROM profesores 
    WHERE LOWER(estado) = 'activo' 
    ORDER BY apellidos, nombres
");

$grados = [];
$res = mysqli_query($conn, "SELECT DISTINCT grado FROM estudiantes ORDER BY grado");
while ($g = mysqli_fetch_assoc($res)) $grados[] = $g['grado'];

$paralelos = [];
$res = mysqli_query($conn, "SELECT DISTINCT paralelo FROM estudiantes ORDER BY paralelo");
while ($p = mysqli_fetch_assoc($res)) $paralelos[] = $p['paralelo'];

$stmt = mysqli_prepare($conn, "
    SELECT pm.id, pm.grado, pm.paralelo, pm.anio_escolar,
           pm.fecha_inicio, pm.activo,
           CONCAT(p.nombres, ' ', p.apellidos) AS profesor,
           p.estado AS profesor_estado
    FROM profesor_materia pm
    INNER JOIN profesores p ON pm.profesor_id = p.id
    WHERE pm.materia_id = ? AND pm.activo = 1
    ORDER BY pm.grado, pm.paralelo, p.apellidos
");
mysqli_stmt_bind_param($stmt, "i", $id_materia);
mysqli_stmt_execute($stmt);
$asignaciones = mysqli_stmt_get_result($stmt);
$total_asignaciones = mysqli_num_rows($asignaciones);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Asignar Profesores | I.E.P. Ciencias - Tacna</title>
    <link rel="icon" href="../../principal_colegio.png">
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

        .anio-destacado {
            font-weight: 700;
            color: #1f2937;
            font-size: 1rem;
            background: #e2e8f0;
            padding: 5px 12px;
            border-radius: 6px;
            display: inline-block;
        }
        .fecha-destacada {
            font-weight: 700;
            color: #1f2937;
            font-size: 0.95rem;
            background: #e2e8f0;
            padding: 5px 12px;
            border-radius: 6px;
            display: inline-block;
        }
        .titulo-asignaciones {
            color: #dc3545 !important;
            text-transform: uppercase !important;
            font-weight: 700 !important;
            letter-spacing: 0.05em;
        }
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
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-pencil-square"></i> EDITAR MATERIA</h2>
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
                    <div class="form-section shadow-sm">
                        <form method="POST" action="editar.php?id=<?= $id_materia ?>">
                            <input type="hidden" name="accion" value="actualizar_materia">
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <label class="form-label form-label-rojo">Nombre de la Materia</label>
                                    <input type="text" name="nombre" class="form-control" 
                                           value="<?= htmlspecialchars($materia['nombre'] ?? '') ?>" 
                                           placeholder="Ej. Matemáticas" required>
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label form-label-rojo">Descripción</label>
                                    <input type="text" name="descripcion" class="form-control" 
                                           value="<?= htmlspecialchars($materia['descripcion'] ?? '') ?>" 
                                           placeholder="Detalles sobre el curso...">
                                </div>
                                <div class="col-12 d-flex justify-content-between align-items-center mt-4">
                                    <a href="index.php" class="btn-boleta-negro"><i class="bi bi-arrow-left"></i> Volver</a>
                                    <button type="submit" class="btn btn-primary-custom">
                                        <i class="bi bi-check-lg"></i> Guardar Datos
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="form-section shadow-sm">
                        <form method="POST" action="editar.php?id=<?= $id_materia ?>" class="row g-3 align-items-end">
                            <input type="hidden" name="accion" value="asignar_docente">

                            <div class="col-md-4">
                                <label class="form-label form-label-rojo">Profesor <span class="text-danger">*</span></label>
                                <select name="profesor_id" class="form-select" required>
                                    <option value="">Selecciona profesor activo...</option>
                                    <?php while ($p = mysqli_fetch_assoc($profesores)): ?>
                                        <option value="<?= $p['id'] ?>">
                                            <?= htmlspecialchars($p['apellidos'] . ', ' . $p['nombres']) ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <div class="col-md-2">
                                <label class="form-label form-label-rojo">Grado <span class="text-danger">*</span></label>
                                <select name="grado" class="form-select" required>
                                    <option value="">Grado...</option>
                                    <?php foreach ($grados as $g): ?>
                                        <option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-2">
                                <label class="form-label form-label-rojo">Sección <span class="text-danger">*</span></label>
                                <select name="paralelo" class="form-select" required>
                                    <option value="">Sección...</option>
                                    <?php foreach ($paralelos as $p): ?>
                                        <option value="<?= htmlspecialchars($p) ?>"><?= htmlspecialchars($p) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-2">
                                <label class="form-label form-label-rojo">Año <span class="text-danger">*</span></label>
                                <input type="number" name="anio_escolar" class="form-control" 
                                       value="<?= date('Y') ?>" min="2020" max="2100" required>
                            </div>

                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary-custom w-100">
                                    <i class="bi bi-save"></i> Asignar
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="form-section shadow-sm mb-0">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="mb-0 fw-bold titulo-asignaciones"><i class="bi bi-list-check me-2"></i> ASIGNACIONES VIGENTES</h5>
                            <span class="badge bg-danger rounded-pill">Total: <?= $total_asignaciones ?></span>
                        </div>
                        
                        <div class="custom-scroll-x">
                            <?php if ($total_asignaciones > 0): ?>
                                <table class="table table-hover table-striped align-middle table-min-width mb-0">
                                    <thead class="table-dark">
                                        <tr>
                                            <th class="text-center" style="width: 5%;">N°</th>
                                            <th style="width: 40%;">PROFESOR</th>
                                            <th class="text-center" style="width: 12%;">GRADO</th>
                                            <th class="text-center" style="width: 12%;">SECCIÓN</th>
                                            <th class="text-center" style="width: 10%;">AÑO</th>
                                            <th class="text-center" style="width: 12%;">DESDE</th>
                                            <th class="text-center" style="width: 9%;">ACCIONES</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $i = 1; while ($a = mysqli_fetch_assoc($asignaciones)): ?>
                                            <tr>
                                                <td class="text-center">
                                                    <span class="badge-numero"><?= $i++ ?></span>
                                                </td>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <i class="bi bi-person-circle text-danger fs-5"></i>
                                                        <span class="nombre-alumno"><?= htmlspecialchars($a['profesor']) ?></span>
                                                    </div>
                                                    <?php if (strtolower($a['profesor_estado']) !== 'activo'): ?>
                                                        <br><small class="text-danger">
                                                            <i class="bi bi-exclamation-triangle"></i> Profesor <?= htmlspecialchars($a['profesor_estado']) ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge bg-primary px-3 py-2"><?= htmlspecialchars($a['grado']) ?></span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge bg-primary px-3 py-2"><?= htmlspecialchars($a['paralelo']) ?></span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="anio-destacado"><?= htmlspecialchars($a['anio_escolar']) ?></span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="fecha-destacada"><?= $a['fecha_inicio'] ? date('d/m/Y', strtotime($a['fecha_inicio'])) : '—' ?></span>
                                                </td>
                                                <td class="text-center">
                                                    <a href="editar.php?id=<?= $id_materia ?>&quitar=<?= $a['id'] ?>" 
                                                       class="btn btn-sm btn-outline-danger rounded-circle"
                                                       style="width: 36px; height: 36px; padding: 0; line-height: 34px;"
                                                       onclick="return confirm('¿Quitar esta asignación? Se guardará como histórico.')"
                                                       title="Quitar asignación">
                                                        <i class="bi bi-x-lg"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="text-center py-5 text-muted">
                                    <i class="bi bi-inbox display-4 text-secondary opacity-50"></i>
                                    <h5 class="mt-3 fw-bold">Esta materia no tiene docentes asignados</h5>
                                    <p class="small">Usa el formulario de arriba para asignar el primero.</p>
                                </div>
                            <?php endif; ?>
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