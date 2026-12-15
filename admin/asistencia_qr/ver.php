<?php
session_start();

if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

include_once "../../config/db.php";

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$activePage = 'asistencias';
$salones = [
    ['grado' => 'Primero', 'paralelo' => 'A'],
    ['grado' => 'Segundo', 'paralelo' => 'A'],
    ['grado' => 'Tercero', 'paralelo' => 'A'],
    ['grado' => 'Cuarto', 'paralelo' => 'A'],
    ['grado' => 'Cuarto', 'paralelo' => 'B'],
    ['grado' => 'Quinto', 'paralelo' => 'A'],
    ['grado' => 'Quinto', 'paralelo' => 'B'],
    ['grado' => 'Quinto', 'paralelo' => 'C']
];

$tipo_seleccionado = isset($_GET['tipo']) ? mysqli_real_escape_string($conn, $_GET['tipo']) : 'estudiantes';
$grado_seleccionado = isset($_GET['grado']) ? mysqli_real_escape_string($conn, $_GET['grado']) : null;
$paralelo_seleccionado = isset($_GET['paralelo']) ? mysqli_real_escape_string($conn, $_GET['paralelo']) : null;

$fecha_raw = $_GET['fecha'] ?? '';
$fecha_valida = false;
if (!empty($fecha_raw)) {
    $f_obj = DateTime::createFromFormat('Y-m-d', $fecha_raw);
    if ($f_obj && $f_obj->format('Y-m-d') === $fecha_raw) {
        $fecha_seleccionada = $fecha_raw;
        $fecha_valida = true;
    }
}
if (!$fecha_valida) {
    $fecha_seleccionada = date("Y-m-d");
}
$fecha_seleccionada = mysqli_real_escape_string($conn, $fecha_seleccionada);

$fetch_only = isset($_GET['fetch_only']) && $_GET['fetch_only'] === 'true';

$mes_seleccionado  = (int)date('n', strtotime($fecha_seleccionada));
$anio_seleccionado = (int)date('Y', strtotime($fecha_seleccionada));

if ($fetch_only) { ob_start(); }

$dias_semana = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
$numero_dia = date('w', strtotime($fecha_seleccionada));
$nombre_dia = $dias_semana[$numero_dia];
?>

<?php if (!$fetch_only): ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Asistencia | I.E.P. Ciencias - Tacna</title>
    <link rel="icon" type="image/png" href="../../principal_colegio.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../../assets/css/estilos.css">
    <style>
        html, body { 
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
        .sidebar::-webkit-scrollbar { width: 6px; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(220, 53, 69, 0.5); border-radius: 3px; }

        .sidebar-header, .offcanvas-header.sidebar-header { padding: 24px 20px 20px; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.06); background: rgba(0, 0, 0, 0.15); }
        .sidebar-header .logo-colegio, .offcanvas-header .logo-colegio { width: 70px; height: 70px; object-fit: contain; background: #ffffff; border-radius: 50%; padding: 6px; box-shadow: 0 4px 12px rgba(220, 53, 69, 0.35); }
        .sidebar-header h5, .offcanvas-header h5 { color: #ffffff; font-size: 0.9rem; font-weight: 700; letter-spacing: 0.05em; margin: 0; }
        .sidebar-header p, .offcanvas-header p { color: #dc3545; font-size: 0.75rem; font-weight: 700; letter-spacing: 0.15em; margin: 6px 0 0; text-transform: uppercase; }

        .sidebar .nav, .offcanvas .nav { padding: 16px 10px; flex: 1; }
        
        .sidebar .nav-link, .offcanvas .nav-link { 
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
        .sidebar .nav-link i, .offcanvas .nav-link i { 
            font-size: 1.25rem; 
            width: 24px; 
            text-align: center; 
            color: #9ca3af; 
            transition: all 0.25s ease; 
        }
        .sidebar .nav-link:hover, .offcanvas .nav-link:hover { background: rgba(255, 255, 255, 0.06); color: #ffffff; transform: translateX(3px); }
        .sidebar .nav-link:hover i, .offcanvas .nav-link:hover i { color: #dc3545; }
        .sidebar .nav-link.active, .offcanvas .nav-link.active { background: linear-gradient(90deg, rgba(220, 53, 69, 0.18), rgba(220, 53, 69, 0.04)); color: #ffffff; font-weight: 600; }
        .sidebar .nav-link.active i, .offcanvas .nav-link.active i { color: #dc3545; }
        .sidebar .nav-link.active::before { content: ''; position: absolute; left: -10px; top: 8px; bottom: 8px; width: 4px; background: #dc3545; border-radius: 0 4px 4px 0; }

        .sidebar .nav-link.ms-3, .offcanvas .nav-link.ms-3 { 
            font-size: 0.9rem; 
            padding: 10px 14px; 
            margin-left: 24px !important; 
            margin-bottom: 2px; 
            color: #94a3b8; 
        }
        .sidebar .nav-link.ms-3 i, .offcanvas .nav-link.ms-3 i { font-size: 1rem; width: 20px; }
        .sidebar .nav-link.ms-3.active, .offcanvas .nav-link.ms-3.active { background: rgba(220, 53, 69, 0.12); color: #ffffff; }
        .sidebar .nav-link.ms-3.active::before { display: none; }

        .content { 
            margin-left: 260px !important; 
            padding: 24px !important; 
            width: calc(100vw - 260px) !important; 
            height: 100vh !important;
            overflow-y: auto !important; 
            overflow-x: hidden !important;
            background: #f4f6f9 !important;
        }

        .offcanvas { background: linear-gradient(180deg, #1f2937 0%, #111827 100%); border-right: none; width: 280px; }
        .offcanvas-header { background: rgba(0, 0, 0, 0.15); border-bottom: 1px solid rgba(255, 255, 255, 0.06); padding: 24px 20px; }
        .offcanvas .btn-close-white { position: absolute; top: 14px; right: 14px; }
        
        @media (max-width: 768px) { 
            .content { margin-left: 0 !important; width: 100vw !important; padding: 15px !important; } 
        }

        .qr-card { border: none; border-radius: 15px; box-shadow: 0 5px 25px rgba(0,0,0,0.05); }
        .btn-filter { border-radius: 25px; padding: 10px 20px; font-weight: 600; border: 2px solid #dc3545; color: #dc3545; background-color: transparent; transition: 0.3s; }
        .btn-filter:hover, .btn-filter.active { background: #dc3545; color: white; }
        .btn-grade { border-radius: 25px; padding: 6px 15px; margin: 4px; font-weight: 600; border: 2px solid #dc3545; color: #dc3545; background-color: transparent; transition: 0.3s; }
        .btn-grade:hover, .btn-grade.active { background: #dc3545; color: white; }
        
        .attendance-table { border-radius: 12px; overflow: hidden; border: 1px solid #eaeaea; background-color: white; }
        .attendance-table th { background-color: #ffffff; color: #dc3545; border-bottom: 2px solid #dc3545; padding: 12px 8px; font-weight: 700; text-transform: uppercase; font-size: 0.8rem; text-align: center; vertical-align: middle; }
        .attendance-table td { padding: 10px 8px; vertical-align: middle; border-bottom: 1px solid #f0f0f0; text-align: center; }
        .attendance-table tbody tr:hover { background-color: #f5f5f5; }
        
        .status-button { border: none; background: transparent; border-radius: 50%; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center; margin: 0 auto; transition: 0.2s; }
        .status-button:hover { transform: scale(1.15); }
        .status-button:disabled { opacity: 0.6; cursor: wait; }
        .status-indicator { font-size: 1.2rem; }
        
        .bg-presente { background-color: rgba(40, 167, 69, 0.1) !important; }
        .bg-tarde { background-color: rgba(255, 193, 7, 0.15) !important; }
        .bg-noqr { background-color: rgba(108, 117, 125, 0.1) !important; }
        .bg-justificado { background-color: rgba(23, 162, 184, 0.1) !important; }
        .bg-falta { background-color: rgba(220, 53, 69, 0.1) !important; }

        .time-cell { font-family: 'Courier New', monospace; font-weight: bold; font-size: 0.95rem; }

        @media (max-width: 768px) {
            .btn-filter { padding: 8px 15px; font-size: 0.9rem; }
            .attendance-table th { font-size: 0.7rem; padding: 8px 4px; }
            .attendance-table td { font-size: 0.85rem; padding: 8px 4px; }
        }
        
        .logo-colegio { width: 100px; height: 100px; object-fit: contain; }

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
        
        .table-min-width { min-width: 800px; }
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
                    <a href="../asistencia_qr/escanear.php" class="nav-link ms-3"><i class="bi bi-upc-scan"></i> Escanear</a>
                    <a href="../asistencia_qr/ver.php" class="nav-link ms-3 active"><i class="bi bi-card-list"></i> Registros</a>
                </div>
                <a class="nav-link <?= $activePage == 'notas' ? 'active' : '' ?>" href="../notas/"><i class="bi bi-pencil-square"></i> Notas</a>
                <a class="nav-link <?= $activePage == 'boletas' ? 'active' : '' ?>" href="../boletas/"><i class="bi bi-file-earmark-text"></i> Libretas</a>
            </nav>
        </aside>

        <main class="content">
            <header class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-card-list"></i> REGISTRO DE ASISTENCIA</h2>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../../login/logout.php" class="btn btn-logout rounded-pill px-3 px-md-4">Cerrar sesión</a>
                    <button class="btn btn-danger d-md-none rounded-circle" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>

            <div class="card qr-card">
                <div class="card-body">
                    
                    <div class="row mb-4 align-items-center">
                        <div class="col-12 col-md-6 mb-3 mb-md-0 text-center text-md-start">
                            <a href="ver.php?tipo=estudiantes&fecha=<?php echo htmlspecialchars($fecha_seleccionada); ?>" class="btn btn-filter <?= $tipo_seleccionado == 'estudiantes' ? 'active' : '' ?>"><i class="bi bi-people"></i> Estudiantes</a>
                            <a href="ver.php?tipo=profesores&fecha=<?php echo htmlspecialchars($fecha_seleccionada); ?>" class="btn btn-filter <?= $tipo_seleccionado == 'profesores' ? 'active' : '' ?>"><i class="bi bi-person-badge"></i> Profesores</a>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="input-group">
                                <span class="input-group-text bg-danger text-white border-danger"><i class="bi bi-calendar"></i></span>
                                <input type="date" id="date-filter" class="form-control border-danger" value="<?php echo htmlspecialchars($fecha_seleccionada); ?>">
                            </div>
                        </div>
                    </div>

                    <div id="attendance-content-wrapper">
                    <?php endif; ?>

                    <?php if ($tipo_seleccionado == 'estudiantes'): ?>
                        <div class="text-center mb-4">
                            <h3 class="text-danger mb-2"><i class="bi bi-people"></i> Asistencia de Estudiantes</h3>
                        </div>
                        
                        <div class="d-flex flex-wrap justify-content-center gap-2 mb-4">
                            <?php foreach ($salones as $salon): ?>
                                <a href="ver.php?tipo=estudiantes&grado=<?php echo urlencode($salon['grado']); ?>&paralelo=<?php echo urlencode($salon['paralelo']); ?>&fecha=<?php echo htmlspecialchars($fecha_seleccionada); ?>"
                                    class="btn btn-grade <?php if ($grado_seleccionado == $salon['grado'] && $paralelo_seleccionado == $salon['paralelo']): ?>active<?php endif; ?>">
                                    <?php echo htmlspecialchars($salon['grado'] . " \"" . $salon['paralelo'] . "\""); ?>
                                </a>
                            <?php endforeach; ?>
                        </div>

                        <?php if ($grado_seleccionado && $paralelo_seleccionado): ?>
                            <div class="row g-2 mb-4 justify-content-center">
                                <div class="col-12 col-md-4">
                                    <form action="reporte_diario_estudiantes.php" method="POST" target="_blank">
                                        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="grado" value="<?php echo htmlspecialchars($grado_seleccionado); ?>">
                                        <input type="hidden" name="paralelo" value="<?php echo htmlspecialchars($paralelo_seleccionado); ?>">
                                        <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fecha_seleccionada); ?>">
                                        <button type="submit" class="btn btn-dark w-100"><i class="bi bi-file-earmark-pdf me-2"></i> Reporte Diario</button>
                                    </form>
                                </div>
                                <div class="col-12 col-md-4">
                                    <form action="reporte_semanal_estudiantes.php" method="POST" target="_blank">
                                        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="grado" value="<?php echo htmlspecialchars($grado_seleccionado); ?>">
                                        <input type="hidden" name="paralelo" value="<?php echo htmlspecialchars($paralelo_seleccionado); ?>">
                                        <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fecha_seleccionada); ?>">
                                        <button type="submit" class="btn btn-dark w-100"><i class="bi bi-file-earmark-pdf me-2"></i> Reporte Semanal</button>
                                    </form>
                                </div>
                                <div class="col-12 col-md-4">
                                    <form action="reporte_mensual_estudiantes.php" method="POST" target="_blank">
                                        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="grado" value="<?php echo htmlspecialchars($grado_seleccionado); ?>">
                                        <input type="hidden" name="paralelo" value="<?php echo htmlspecialchars($paralelo_seleccionado); ?>">
                                        <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fecha_seleccionada); ?>">
                                        <input type="hidden" name="mes" value="<?php echo $mes_seleccionado; ?>">
                                        <input type="hidden" name="anio" value="<?php echo $anio_seleccionado; ?>">
                                        <button type="submit" class="btn btn-dark w-100"><i class="bi bi-file-earmark-pdf me-2"></i> Reporte Mensual</button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($grado_seleccionado && $paralelo_seleccionado): ?>
                            <div class="custom-scroll-x">
                                <table class="table attendance-table table-min-width mb-0">
                                    <thead>
                                        <tr>
                                            <th class="text-start" style="width: 25%;">Nombre Completo</th>
                                            <th>Presente</th>
                                            <th>Tarde</th>
                                            <th>No Reg. QR</th>
                                            <th>Justificado</th>
                                            <th>Falto</th>
                                            <th>Hora Ingreso</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $query = "SELECT e.id, e.nombre, e.apellido, a.estado, a.hora_ingreso 
                                                  FROM estudiantes e 
                                                  LEFT JOIN asistencias a ON e.id = a.estudiante_id AND a.tipo = 'estudiante' AND DATE(a.fecha) = ?
                                                  WHERE e.grado = ? AND e.paralelo = ?
                                                  ORDER BY e.apellido ASC, e.nombre ASC";
                                        $stmt = mysqli_prepare($conn, $query);
                                        mysqli_stmt_bind_param($stmt, "sss", $fecha_seleccionada, $grado_seleccionado, $paralelo_seleccionado);
                                        mysqli_stmt_execute($stmt);
                                        $result = mysqli_stmt_get_result($stmt);

                                        if (mysqli_num_rows($result) > 0) {
                                            while ($row = mysqli_fetch_assoc($result)) {
                                                $estado = $row['estado'] ?: 'No Registro QR';
                                                $horaIngreso = $row['hora_ingreso'] ? date('H:i', strtotime($row['hora_ingreso'])) : '--:--';
                                        ?>
                                            <tr id="row-estudiante-<?php echo $row['id']; ?>">
                                                <td class="text-start fw-medium"><?php echo htmlspecialchars($row['apellido'] . ' ' . $row['nombre']); ?></td>
                                                <td class="<?php echo $estado == 'Presente' ? 'bg-presente' : ''; ?>">
                                                    <button class="status-button" aria-label="Marcar presente" data-id="<?php echo $row['id']; ?>" data-status="Presente" data-type="estudiante" data-fecha="<?php echo $fecha_seleccionada; ?>">
                                                        <span class="status-indicator <?php echo $estado == 'Presente' ? 'text-success' : 'text-muted'; ?>"><i class="bi <?php echo $estado == 'Presente' ? 'bi-check-circle-fill' : 'bi-circle'; ?>"></i></span>
                                                    </button>
                                                </td>
                                                <td class="<?php echo $estado == 'Tarde' ? 'bg-tarde' : ''; ?>">
                                                    <button class="status-button" aria-label="Marcar tarde" data-id="<?php echo $row['id']; ?>" data-status="Tarde" data-type="estudiante" data-fecha="<?php echo $fecha_seleccionada; ?>">
                                                        <span class="status-indicator <?php echo $estado == 'Tarde' ? 'text-warning' : 'text-muted'; ?>"><i class="bi <?php echo $estado == 'Tarde' ? 'bi-clock-fill' : 'bi-circle'; ?>"></i></span>
                                                    </button>
                                                </td>
                                                <td class="<?php echo $estado == 'No Registro QR' ? 'bg-noqr' : ''; ?>">
                                                    <button class="status-button" aria-label="Marcar no registro QR" data-id="<?php echo $row['id']; ?>" data-status="No Registro QR" data-type="estudiante" data-fecha="<?php echo $fecha_seleccionada; ?>">
                                                        <span class="status-indicator <?php echo $estado == 'No Registro QR' ? 'text-secondary' : 'text-muted'; ?>"><i class="bi <?php echo $estado == 'No Registro QR' ? 'bi-dash-circle' : 'bi-circle'; ?>"></i></span>
                                                    </button>
                                                </td>
                                                <td class="<?php echo $estado == 'Justificado' ? 'bg-justificado' : ''; ?>">
                                                    <button class="status-button" aria-label="Marcar justificado" data-id="<?php echo $row['id']; ?>" data-status="Justificado" data-type="estudiante" data-fecha="<?php echo $fecha_seleccionada; ?>">
                                                        <span class="status-indicator <?php echo $estado == 'Justificado' ? 'text-info' : 'text-muted'; ?>"><i class="bi <?php echo $estado == 'Justificado' ? 'bi-file-earmark-medical-fill' : 'bi-circle'; ?>"></i></span>
                                                    </button>
                                                </td>
                                                <td class="<?php echo $estado == 'Falto' ? 'bg-falta' : ''; ?>">
                                                    <button class="status-button" aria-label="Marcar falta" data-id="<?php echo $row['id']; ?>" data-status="Falto" data-type="estudiante" data-fecha="<?php echo $fecha_seleccionada; ?>">
                                                        <span class="status-indicator <?php echo $estado == 'Falto' ? 'text-danger' : 'text-muted'; ?>"><i class="bi <?php echo $estado == 'Falto' ? 'bi-x-circle-fill' : 'bi-circle'; ?>"></i></span>
                                                    </button>
                                                </td>
                                                <td><span class="time-cell text-success"><?php echo $horaIngreso; ?></span></td>
                                            </tr>
                                        <?php } } else { echo "<tr><td colspan='7' class='text-center py-4 text-muted'>No hay alumnos en este salón.</td></tr>"; } ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>

                    <?php else: ?>
                        <div class="text-center mb-4">
                            <h3 class="text-danger mb-2"><i class="bi bi-person-badge"></i> Asistencia de Profesores</h3>
                        </div>

                        <div class="row g-2 mb-4 justify-content-center">
                            <div class="col-12 col-md-4">
                                <form action="reporte_diario_profesores.php" method="POST" target="_blank">
                                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fecha_seleccionada); ?>">
                                    <button type="submit" class="btn btn-dark w-100"><i class="bi bi-file-earmark-pdf me-2"></i> Reporte Diario</button>
                                </form>
                            </div>
                            <div class="col-12 col-md-4">
                                <form action="reporte_semanal_profesores.php" method="POST" target="_blank">
                                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fecha_seleccionada); ?>">
                                    <button type="submit" class="btn btn-dark w-100"><i class="bi bi-file-earmark-pdf me-2"></i> Reporte Semanal</button>
                                </form>
                            </div>
                            <div class="col-12 col-md-4">
                                <form action="reporte_mensual_profesores.php" method="POST" target="_blank">
                                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fecha_seleccionada); ?>">
                                    <input type="hidden" name="mes" value="<?php echo $mes_seleccionado; ?>">
                                    <input type="hidden" name="anio" value="<?php echo $anio_seleccionado; ?>">
                                    <button type="submit" class="btn btn-dark w-100"><i class="bi bi-file-earmark-pdf me-2"></i> Reporte Mensual</button>
                                </form>
                            </div>
                        </div>

                        <div class="custom-scroll-x">
                            <table class="table attendance-table table-min-width mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-start" style="width: 25%;">Nombre Completo</th>
                                        <th>Presente</th>
                                        <th>Tarde</th>
                                        <th>No Reg. QR</th>
                                        <th>Justificado</th>
                                        <th>Falto</th>
                                        <th>Hora Ingreso</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $query = "SELECT p.id, p.nombres, p.apellidos, a.estado, a.hora_ingreso,
                                              (
                                                  SELECT h.hora_inicio FROM horarios_historial h 
                                                  WHERE h.profesor_id = p.id AND h.dia = ? 
                                                  AND ? >= h.fecha_inicio_vigencia AND (h.fecha_fin_vigencia IS NULL OR ? <= h.fecha_fin_vigencia)
                                                  ORDER BY h.hora_inicio ASC LIMIT 1
                                              ) as hora_horario,
                                              (
                                                  SELECT hl.hora_inicio FROM horarios hl 
                                                  WHERE hl.profesor_id = p.id AND hl.dia = ? AND hl.aula = 'ENTRADA_LIBRE'
                                                  ORDER BY hl.hora_inicio ASC LIMIT 1
                                              ) as hora_libre
                                              FROM profesores p 
                                              LEFT JOIN asistencias a ON p.id = a.profesor_id AND a.tipo = 'profesor' AND DATE(a.fecha) = ?
                                              ORDER BY p.apellidos ASC, p.nombres ASC";
                                    
                                    $stmt = mysqli_prepare($conn, $query);
                                    mysqli_stmt_bind_param($stmt, "sssss", $nombre_dia, $fecha_seleccionada, $fecha_seleccionada, $nombre_dia, $fecha_seleccionada);
                                    mysqli_stmt_execute($stmt);
                                    $result = mysqli_stmt_get_result($stmt);

                                    if (mysqli_num_rows($result) > 0) {
                                        while ($row = mysqli_fetch_assoc($result)) {
                                            $hora_horario = $row['hora_horario'];
                                            $hora_libre = $row['hora_libre'];
                                            
                                            if ($hora_horario && $hora_libre) {
                                                $hora_base = (strtotime($hora_horario) < strtotime($hora_libre)) ? $hora_horario : $hora_libre;
                                            } elseif ($hora_horario) {
                                                $hora_base = $hora_horario;
                                            } elseif ($hora_libre) {
                                                $hora_base = $hora_libre;
                                            } else {
                                                $hora_base = null;
                                            }

                                            $estado = $row['estado'] ?: 'No Registro QR';
                                            
                                            if ($row['hora_ingreso'] && $hora_base && in_array($estado, ['Presente', 'Tarde', 'No Registro QR'], true)) {
                                                $estado = (strtotime($row['hora_ingreso']) > strtotime($hora_base)) ? 'Tarde' : 'Presente';
                                            }
                                            
                                            $horaIngreso = $row['hora_ingreso'] ? date('H:i', strtotime($row['hora_ingreso'])) : '--:--';
                                    ?>
                                        <tr id="row-profesor-<?php echo $row['id']; ?>">
                                            <td class="text-start fw-medium"><?php echo htmlspecialchars($row['apellidos'] . ' ' . $row['nombres']); ?></td>
                                            <td class="<?php echo $estado == 'Presente' ? 'bg-presente' : ''; ?>">
                                                <button class="status-button" aria-label="Marcar presente" data-id="<?php echo $row['id']; ?>" data-status="Presente" data-type="profesor" data-fecha="<?php echo $fecha_seleccionada; ?>">
                                                    <span class="status-indicator <?php echo $estado == 'Presente' ? 'text-success' : 'text-muted'; ?>"><i class="bi <?php echo $estado == 'Presente' ? 'bi-check-circle-fill' : 'bi-circle'; ?>"></i></span>
                                                </button>
                                            </td>
                                            <td class="<?php echo $estado == 'Tarde' ? 'bg-tarde' : ''; ?>">
                                                <button class="status-button" aria-label="Marcar tarde" data-id="<?php echo $row['id']; ?>" data-status="Tarde" data-type="profesor" data-fecha="<?php echo $fecha_seleccionada; ?>">
                                                    <span class="status-indicator <?php echo $estado == 'Tarde' ? 'text-warning' : 'text-muted'; ?>"><i class="bi <?php echo $estado == 'Tarde' ? 'bi-clock-fill' : 'bi-circle'; ?>"></i></span>
                                                </button>
                                            </td>
                                            <td class="<?php echo $estado == 'No Registro QR' ? 'bg-noqr' : ''; ?>">
                                                <button class="status-button" aria-label="Marcar no registro QR" data-id="<?php echo $row['id']; ?>" data-status="No Registro QR" data-type="profesor" data-fecha="<?php echo $fecha_seleccionada; ?>">
                                                    <span class="status-indicator <?php echo $estado == 'No Registro QR' ? 'text-secondary' : 'text-muted'; ?>"><i class="bi <?php echo $estado == 'No Registro QR' ? 'bi-dash-circle' : 'bi-circle'; ?>"></i></span>
                                                </button>
                                            </td>
                                            <td class="<?php echo $estado == 'Justificado' ? 'bg-justificado' : ''; ?>">
                                                <button class="status-button" aria-label="Marcar justificado" data-id="<?php echo $row['id']; ?>" data-status="Justificado" data-type="profesor" data-fecha="<?php echo $fecha_seleccionada; ?>">
                                                    <span class="status-indicator <?php echo $estado == 'Justificado' ? 'text-info' : 'text-muted'; ?>"><i class="bi <?php echo $estado == 'Justificado' ? 'bi-file-earmark-medical-fill' : 'bi-circle'; ?>"></i></span>
                                                </button>
                                            </td>
                                            <td class="<?php echo $estado == 'Falto' ? 'bg-falta' : ''; ?>">
                                                <button class="status-button" aria-label="Marcar falta" data-id="<?php echo $row['id']; ?>" data-status="Falto" data-type="profesor" data-fecha="<?php echo $fecha_seleccionada; ?>">
                                                    <span class="status-indicator <?php echo $estado == 'Falto' ? 'text-danger' : 'text-muted'; ?>"><i class="bi <?php echo $estado == 'Falto' ? 'bi-x-circle-fill' : 'bi-circle'; ?>"></i></span>
                                                </button>
                                            </td>
                                            <td><span class="time-cell text-success"><?php echo $horaIngreso; ?></span></td>
                                        </tr>
                                    <?php } } else { echo "<tr><td colspan='7' class='text-center py-4 text-muted'>No hay profesores registrados.</td></tr>"; } ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                    <?php if (!$fetch_only): ?>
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
                    <a href="../asistencia_qr/escanear.php" class="nav-link ms-3"><i class="bi bi-upc-scan"></i> Escanear</a>
                    <a href="../asistencia_qr/ver.php" class="nav-link ms-3 active"><i class="bi bi-card-list"></i> Registros</a>
                </div>
                
                <a class="nav-link <?= $activePage == 'notas' ? 'active' : '' ?>" href="../notas/"><i class="bi bi-pencil-square"></i> Notas</a>
                <a class="nav-link <?= $activePage == 'boletas' ? 'active' : '' ?>" href="../boletas/"><i class="bi bi-file-earmark-text"></i> Libretas</a>
            </nav>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const CSRF_TOKEN = <?= json_encode($csrf_token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        function updateRowStatus(row, newStatus) {
            const statusButtons = row.querySelectorAll('.status-button');
            statusButtons.forEach(button => {
                const buttonStatus = button.dataset.status;
                const cell = button.closest('td');
                cell.classList.remove('bg-presente', 'bg-tarde', 'bg-falta', 'bg-justificado', 'bg-noqr');
                const iconSpan = button.querySelector('.status-indicator');
                if (!iconSpan) return;

                if (buttonStatus === newStatus) {
                    switch (newStatus) {
                        case 'Presente':
                            iconSpan.innerHTML = '<i class="bi bi-check-circle-fill"></i>';
                            iconSpan.className = 'status-indicator text-success';
                            cell.classList.add('bg-presente');
                            break;
                        case 'Tarde':
                            iconSpan.innerHTML = '<i class="bi bi-clock-fill"></i>';
                            iconSpan.className = 'status-indicator text-warning';
                            cell.classList.add('bg-tarde');
                            break;
                        case 'No Registro QR':
                            iconSpan.innerHTML = '<i class="bi bi-dash-circle"></i>';
                            iconSpan.className = 'status-indicator text-secondary';
                            cell.classList.add('bg-noqr');
                            break;
                        case 'Justificado':
                            iconSpan.innerHTML = '<i class="bi bi-file-earmark-medical-fill"></i>';
                            iconSpan.className = 'status-indicator text-info';
                            cell.classList.add('bg-justificado');
                            break;
                        case 'Falta':
                        case 'Falto':
                            iconSpan.innerHTML = '<i class="bi bi-x-circle-fill"></i>';
                            iconSpan.className = 'status-indicator text-danger';
                            cell.classList.add('bg-falta');
                            break;
                    }
                } else {
                    iconSpan.innerHTML = '<i class="bi bi-circle"></i>';
                    iconSpan.className = 'status-indicator text-muted';
                }
            });
        }

        function getCurrentDate() {
            const dateFilter = document.getElementById('date-filter');
            if (dateFilter && dateFilter.value) return dateFilter.value;
            const urlParams = new URLSearchParams(window.location.search);
            return urlParams.get('fecha') || new Date().toISOString().split('T')[0];
        }

        document.addEventListener('DOMContentLoaded', () => {
            const tableContainer = document.getElementById('attendance-content-wrapper');
            if (tableContainer) {
                tableContainer.addEventListener('click', async (event) => {
                    let button = event.target;
                    while (button && !button.classList.contains('status-button')) {
                        button = button.parentElement;
                    }
                    if (!button) return;

                    const personaId   = button.dataset.id;
                    const newStatus   = button.dataset.status;
                    const personaType = button.dataset.type;
                    const fecha       = getCurrentDate();

                    const originalHTML = button.innerHTML;
                    button.disabled = true;
                    button.innerHTML = '<div class="spinner-border spinner-border-sm" role="status"></div>';

                    try {
                        const formData = new FormData();
                        formData.append('csrf', CSRF_TOKEN);
                        formData.append('accion', 'estado'); 
                        formData.append('id', personaId);
                        formData.append('status', newStatus);
                        formData.append('type', personaType);
                        formData.append('fecha', fecha);

                        if (['Presente', 'Tarde', 'Justificado'].includes(newStatus)) {
                            formData.append('hora', new Date().toTimeString().split(' ')[0]);
                        }
                        
                        const response = await fetch('ver_update_asistencia.php', {
                            method: 'POST',
                            body: formData
                        });

                        if (!response.ok) {
                            throw new Error('HTTP ' + response.status);
                        }

                        const result = await response.json();

                        button.disabled = false;
                        button.innerHTML = originalHTML;

                        if (result.success) {
                            const estadoFinal = result.estado || newStatus;
                            const row = document.getElementById(`row-${personaType}-${personaId}`);
                            if (row) updateRowStatus(row, estadoFinal);
                        } else {
                            alert('Error: ' + result.message);
                        }
                    } catch (error) {
                        button.disabled = false;
                        button.innerHTML = originalHTML;
                        alert('Error de conexión: ' + error.message);
                    }
                });
            }

            const dateFilter = document.getElementById('date-filter');
            if (dateFilter) {
                dateFilter.addEventListener('change', () => {
                    const newDate = dateFilter.value;
                    const urlParams = new URLSearchParams(window.location.search);
                    urlParams.set('fecha', newDate);
                    window.location.search = urlParams.toString();
                });
            }
        });
    </script>
</body>
</html>
<?php endif; ?>

<?php
if ($fetch_only) {
    $output = ob_get_clean();
    echo $output;
}
?>