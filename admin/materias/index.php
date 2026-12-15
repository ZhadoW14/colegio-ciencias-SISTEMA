<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}
include_once "../../config/db.php";
$activePage = 'materias';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_materia'])) {
    $nombre = trim($_POST['nombre'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    
    if (!empty($nombre)) {
        $stmt = $conn->prepare("INSERT INTO materias (nombre, descripcion) VALUES (?, ?)");
        $stmt->bind_param("ss", $nombre, $descripcion);
        if ($stmt->execute()) {
            header("Location: index.php?success=1");
            exit();
        }
    }
}

$sql = "
    SELECT 
        m.id, 
        m.nombre AS materia_nombre, 
        m.descripcion,
        COUNT(DISTINCT CASE WHEN pm.activo = 1 AND LOWER(p.estado) = 'activo' THEN pm.id END) AS total_asignaciones
    FROM materias m
    LEFT JOIN profesor_materia pm ON m.id = pm.materia_id AND pm.activo = 1
    LEFT JOIN profesores p ON pm.profesor_id = p.id AND LOWER(p.estado) = 'activo'
    GROUP BY m.id
    ORDER BY 
        CAST(REGEXP_REPLACE(m.nombre, '[^0-9]', '') AS UNSIGNED) ASC,
        m.nombre ASC
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$materias = [];
while ($row = mysqli_fetch_assoc($result)) {
    $materias[] = $row;
}
$total_materias = count($materias);

$asignadas = 0;
foreach ($materias as $m) {
    if ($m['total_asignaciones'] > 0) $asignadas++;
}

$asignaciones_por_materia = [];
if ($total_materias > 0) {
    $ids = array_column($materias, 'id');
    $ids_str = implode(',', array_map('intval', $ids));

    $sql_asig = "
        SELECT 
            pm.materia_id,
            pm.grado,
            pm.paralelo,
            pm.anio_escolar,
            pm.fecha_inicio,
            CONCAT(p.apellidos, ', ', p.nombres) AS profesor,
            p.estado AS profesor_estado
        FROM profesor_materia pm
        INNER JOIN profesores p ON pm.profesor_id = p.id
        WHERE pm.materia_id IN ($ids_str)
          AND pm.activo = 1
          AND LOWER(p.estado) = 'activo'
        ORDER BY pm.grado, pm.paralelo, p.apellidos, p.nombres
    ";
    $res_asig = mysqli_query($conn, $sql_asig);
    while ($a = mysqli_fetch_assoc($res_asig)) {
        $asignaciones_por_materia[$a['materia_id']][] = $a;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Materias | I.E.P. Ciencias - Tacna</title>
    <link rel="icon" href="../../principal_colegio.png">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../../assets/css/estilos.css">
    <style>
        html, body { margin: 0 !important; padding: 0 !important; background: #f4f6f9 !important; height: 100% !important; overflow: hidden !important; font-family: 'Inter', system-ui, -apple-system, sans-serif; }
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

        .stat-card { background: #f8fafc; border: 1px solid #eaeaea; border-radius: 14px; padding: 1.25rem 1.4rem; display: flex; align-items: center; gap: 1rem; transition: transform .18s ease, box-shadow .18s ease; }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 12px 30px rgba(15,23,42,.07); }
        .stat-icon { width: 48px; height: 48px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; flex-shrink: 0; }
        .stat-icon.red { background: #ffe9eb; color: #c1121f; }
        .stat-icon.green { background: #e6f9ef; color: #12a150; }
        .stat-icon.gray { background: #eef2f7; color: #64748b; }
        .stat-card .stat-value { font-size: 1.9rem; font-weight: 800; line-height: 1; letter-spacing: -.03em; color: #1e293b; }
        .stat-card .stat-label { font-size: .78rem; color: #6c757d; font-weight: 500; text-transform: uppercase; letter-spacing: .5px; margin-top: .2rem; }

        .section-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.2rem; padding-bottom: 1rem; border-bottom: 1px solid #eaeaea; }
        .section-head .count-pill { background: #f8fafc; border: 1px solid #eaeaea; color: #6c757d; font-size: .78rem; font-weight: 600; padding: .3rem .8rem; border-radius: 999px; }

        .materia-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 18px; overflow: hidden; display: flex; flex-direction: column; height: 100%; transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease; }
        .materia-card:hover { transform: translateY(-4px); box-shadow: 0 18px 40px rgba(15,23,42,.08); border-color: #cbd5e1; }
        
        .materia-head { display: flex; align-items: center; gap: .85rem; padding: 1.15rem 1.2rem 1rem; background: #111827; border-bottom: 1px solid #000; }
        .materia-avatar { width: 44px; height: 44px; border-radius: 12px; background: rgba(220, 53, 69, 0.1); color: #dc3545; display: flex; align-items: center; justify-content: center; font-size: 1.15rem; flex-shrink: 0; box-shadow: 0 6px 14px rgba(0,0,0,.3); border: 1px solid rgba(220, 53, 69, 0.3); }
        .materia-title { font-weight: 800; font-size: 1rem; color: #dc3545; line-height: 1.25; letter-spacing: -.01em; }
        .materia-desc { font-size: .8rem; color: #cbd5e1; margin-top: 2px; display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden; }

        .materia-body { padding: 1rem 1.2rem; flex-grow: 1; }

        .doc-count-pill { display: inline-flex; align-items: center; gap: .35rem; font-size: .74rem; font-weight: 700; padding: .3rem .75rem; border-radius: 999px; background: #fff; border: 1px solid #e2e8f0; color: #b3001b; margin-bottom: .9rem; }
        
        .grado-group { margin-bottom: .75rem; background: #fff; padding: .5rem; border-radius: 10px; border: 1px solid #e2e8f0; }
        .grado-group:last-child { margin-bottom: 0; }
        .grado-chip { display: inline-flex; align-items: center; gap: .3rem; font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: #8b0015; background: #fdf2f3; padding: .22rem .6rem; border-radius: 6px; margin-bottom: .4rem; }
        .docente-line { display: flex; align-items: center; gap: .5rem; padding: .3rem .2rem; font-size: .85rem; color: #334155; border-radius: 6px; font-weight: 500; }
        .docente-line i { color: #64748b; font-size: .85rem; }

        .empty-docs { display: flex; align-items: center; gap: .5rem; padding: .85rem 1rem; border-radius: 12px; background: #fff; border: 1px dashed #cbd5e1; color: #94a3b8; font-size: .82rem; font-weight: 500; }

        .materia-actions { display: flex; gap: .5rem; padding: .85rem 1.2rem; border-top: 1px solid #e2e8f0; background: #f1f5f9; }
        .btn-soft { flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: .35rem; font-size: .8rem; font-weight: 600; padding: .5rem .75rem; border-radius: 10px; border: 1px solid transparent; text-decoration: none; transition: all .16s ease; }
        .btn-soft.warn { background: #fff8e6; color: #b45309; border-color: #fde8b5; }
        .btn-soft.warn:hover { background: #fef3c7; transform: translateY(-1px); }

        .empty-state { background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 18px; padding: 3.5rem 1rem; text-align: center; }
        .empty-state .empty-icon { width: 72px; height: 72px; margin: 0 auto 1rem; border-radius: 20px; background: #fff; display: flex; align-items: center; justify-content: center; font-size: 2rem; color: #cbd5e1; }
        .empty-state h5 { font-weight: 800; color: #1e293b; }
        .empty-state p { color: #6c757d; font-size: .9rem; }

        .modal-content { border-radius: 16px; border: none; box-shadow: 0 15px 40px rgba(0,0,0,0.1); overflow: hidden; }
        .modal-header { background-color: #d92332; color: white; border-bottom: none; padding: 20px 25px; }
        .modal-title { font-weight: 700; font-size: 1.1rem; }
        .modal-body { padding: 25px; background: #fff; }
        .modal-footer { border-top: 1px solid #eaeaea; padding: 15px 25px; background-color: #fcfcfc; }
        .form-control { border-radius: 8px; border: 1px solid #ced4da; padding: 10px 15px; font-size: 0.95rem; transition: all 0.2s; }
        .form-control:focus { border-color: #d92332; box-shadow: 0 0 0 0.25rem rgba(217, 35, 50, 0.15); }
        .form-label { font-size: 0.75rem; font-weight: 700; color: #6c757d; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 0.5rem; }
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
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-journal-bookmark"></i> GESTIÓN DE MATERIAS</h2>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../../login/logout.php" class="btn btn-logout rounded-pill px-3 px-md-4">Cerrar sesión</a>
                    <button class="btn btn-danger d-md-none rounded-circle" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>

            <div class="card boletas-card mb-4">
                <div class="card-body">
                    <div class="form-section shadow-sm">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 pb-3 border-bottom">
                            <h5 class="mb-0 fw-bold titulo-asignaciones"><i class="bi bi-bar-chart me-2"></i> RESUMEN DE MATERIAS</h5>
                            <button type="button" class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#crearMateriaModal">
                                <i class="bi bi-plus-lg"></i> Nueva Materia
                            </button>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="stat-card">
                                    <div class="stat-icon red"><i class="bi bi-journal-bookmark"></i></div>
                                    <div>
                                        <div class="stat-value"><?= $total_materias ?></div>
                                        <div class="stat-label">Total materias</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="stat-card">
                                    <div class="stat-icon green"><i class="bi bi-person-check"></i></div>
                                    <div>
                                        <div class="stat-value"><?= $asignadas ?></div>
                                        <div class="stat-label">Con docentes</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="stat-card">
                                    <div class="stat-icon gray"><i class="bi bi-person-x"></i></div>
                                    <div>
                                        <div class="stat-value"><?= $total_materias - $asignadas ?></div>
                                        <div class="stat-label">Sin asignar</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card boletas-card">
                <div class="card-body">
                    <div class="section-head">
                        <h5 class="mb-0 fw-bold titulo-asignaciones"><i class="bi bi-list-ul me-2"></i> LISTADO GENERAL</h5>
                        <span class="count-pill"><?= $total_materias ?> registradas</span>
                    </div>

                    <?php if ($total_materias > 0): ?>
                        <div class="row g-3">
                            <?php foreach($materias as $row): 
                                $id_mat = intval($row['id']);
                                $docs = $asignaciones_por_materia[$id_mat] ?? [];

                                $grupos = [];
                                foreach ($docs as $d) {
                                    $key = $d['grado'] . ' ' . $d['paralelo'];
                                    $grupos[$key][] = $d;
                                }
                            ?>
                            <div class="col-md-6 col-xl-4">
                                <div class="materia-card">
                                    <div class="materia-head">
                                        <div class="materia-avatar">
                                            <i class="bi bi-journal-bookmark"></i>
                                        </div>
                                        <div class="flex-grow-1 min-w-0">
                                            <div class="materia-title"><?= htmlspecialchars($row['materia_nombre']) ?></div>
                                            <div class="materia-desc">
                                                <?= !empty($row['descripcion']) ? htmlspecialchars($row['descripcion']) : 'Sin descripción' ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="materia-body">
                                        <?php if (!empty($docs)): ?>
                                            <div class="doc-count-pill">
                                                <i class="bi bi-people-fill"></i>
                                                <?= count($docs) ?> docente<?= count($docs) > 1 ? 's' : '' ?>
                                            </div>
                                            <?php foreach ($grupos as $gradoLabel => $lista): ?>
                                                <div class="grado-group">
                                                    <span class="grado-chip"><?= htmlspecialchars($gradoLabel) ?></span>
                                                    <?php foreach ($lista as $d): ?>
                                                        <div class="docente-line">
                                                            <i class="bi bi-person-badge"></i>
                                                            <?= htmlspecialchars($d['profesor']) ?>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <div class="empty-docs">
                                                <i class="bi bi-person-x"></i>
                                                Sin docentes asignados
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="materia-actions">
                                        <a href="editar.php?id=<?= $id_mat ?>" class="btn-boleta-negro w-100 justify-content-center">
                                            <i class="bi bi-pencil"></i> Editar
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-icon"><i class="bi bi-journal-x"></i></div>
                            <h5>No hay materias registradas</h5>
                            <p class="mb-3">Aún no se han creado materias en el sistema.</p>
                            <button type="button" class="btn btn-primary-custom d-inline-flex" data-bs-toggle="modal" data-bs-target="#crearMateriaModal">
                                <i class="bi bi-plus-lg"></i> Crear la primera materia
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <div class="modal fade" id="crearMateriaModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i> Nueva Materia</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="" method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Nombre de la materia *</label>
                            <input type="text" name="nombre" class="form-control" placeholder="Ej. Matemáticas, Física..." required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Descripción</label>
                            <input type="text" name="descripcion" class="form-control" placeholder="Ej. Álgebra y trigonometría">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light rounded-pill px-3 fw-medium" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" name="crear_materia" class="btn btn-danger rounded-pill px-4 fw-medium" style="background-color: #d92332; border-color: #d92332;">Guardar Materia</button>
                    </div>
                </form>
            </div>
        </div>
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
        const modalMateria = document.getElementById('crearMateriaModal');
        if(modalMateria) {
            modalMateria.addEventListener('hidden.bs.modal', function () {
                this.querySelector('form').reset();
            });
        }
    </script>
</body>
</html>