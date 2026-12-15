<?php 
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

include_once "../../config/db.php";

$activePage = 'horarios';

$horarios_fijos = [
    1 => ['inicio' => '08:00', 'fin' => '08:55'],
    2 => ['inicio' => '08:55', 'fin' => '09:50'],
    3 => ['inicio' => '09:50', 'fin' => '10:45'],
    'recreo' => ['inicio' => '10:45', 'fin' => '11:05'],
    4 => ['inicio' => '11:05', 'fin' => '12:00'],
    5 => ['inicio' => '12:00', 'fin' => '12:55'],
    'almuerzo' => ['inicio' => '12:55', 'fin' => '13:45'],
    6 => ['inicio' => '13:45', 'fin' => '14:40'],
    7 => ['inicio' => '14:40', 'fin' => '15:30']
];
$dias_semana = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'];

$aulas = [];
$aulas_result = $conn->query("SELECT DISTINCT CONCAT(grado, ' ', paralelo) as aula
                             FROM estudiantes 
                             WHERE grado IS NOT NULL AND paralelo IS NOT NULL 
                             AND grado != '' AND paralelo != ''
                             AND (estado = 'activo' OR estado IS NULL)
                             ORDER BY CASE grado
                                 WHEN 'PRIMERO' THEN 1 WHEN 'SEGUNDO' THEN 2 WHEN 'TERCERO' THEN 3
                                 WHEN 'CUARTO' THEN 4 WHEN 'QUINTO' THEN 5 WHEN 'SEXTO' THEN 6
                                 ELSE 7 END, paralelo");
while ($a = $aulas_result->fetch_assoc()) { $aulas[] = $a['aula']; }
if (empty($aulas)) {
    $aulas = ['PRIMERO A','SEGUNDO A','TERCERO A','CUARTO A','CUARTO B','QUINTO A','QUINTO B','QUINTO C'];
}

$materias = [];
$mr = $conn->query("SELECT id, nombre FROM materias ORDER BY nombre");
while ($m = $mr->fetch_assoc()) { $materias[] = $m; }

$profesores = [];
$pr = $conn->query("SELECT id, nombres, apellidos FROM profesores ORDER BY apellidos, nombres");
while ($p = $pr->fetch_assoc()) { $profesores[] = $p; }

$profesor_materia = [];
$pmr = $conn->query("SELECT profesor_id, materia_id, grado, paralelo FROM profesor_materia WHERE activo = 1");
if ($pmr) {
    while ($pm = $pmr->fetch_assoc()) {
        $key = $pm['materia_id'] . '|' . $pm['grado'] . '|' . $pm['paralelo'];
        if (!isset($profesor_materia[$key])) $profesor_materia[$key] = [];
        $profesor_materia[$key][] = (int)$pm['profesor_id'];
    }
}

$grados_disponibles = [];
$gr = $conn->query("SELECT DISTINCT grado FROM estudiantes 
                    WHERE grado IS NOT NULL AND grado != '' AND (estado = 'activo' OR estado IS NULL)
                    ORDER BY CASE grado
                        WHEN 'PRIMERO' THEN 1 WHEN 'SEGUNDO' THEN 2 WHEN 'TERCERO' THEN 3
                        WHEN 'CUARTO' THEN 4 WHEN 'QUINTO' THEN 5 WHEN 'SEXTO' THEN 6
                        ELSE 7 END");
while ($g = $gr->fetch_assoc()) { $grados_disponibles[] = $g['grado']; }

$paralelos_disponibles = [];
$ppr = $conn->query("SELECT DISTINCT paralelo FROM estudiantes 
                     WHERE paralelo IS NOT NULL AND paralelo != '' AND (estado = 'activo' OR estado IS NULL)
                     ORDER BY paralelo");
while ($p = $ppr->fetch_assoc()) { $paralelos_disponibles[] = $p['paralelo']; }

$horarios_data = [];
$hr = $conn->query("
    SELECT h.*, m.nombre AS materia_nombre, p.nombres AS profesor_nombre, p.apellidos AS profesor_apellido
    FROM horarios h
    LEFT JOIN materias m ON h.materia_id = m.id
    LEFT JOIN profesores p ON h.profesor_id = p.id
    WHERE h.aula <> 'ENTRADA_LIBRE'
    ORDER BY h.aula, FIELD(h.dia, 'Lunes','Martes','Miércoles','Jueves','Viernes'), h.hora_id
");
while ($h = $hr->fetch_assoc()) {
    $horarios_data[$h['aula']][$h['dia']][$h['hora_id']] = $h;
}

$horarios_libres = [];
$lr = $conn->query("
    SELECT h.*, m.nombre AS materia_nombre, p.nombres AS profesor_nombre, p.apellidos AS profesor_apellido
    FROM horarios h
    LEFT JOIN materias m ON h.materia_id = m.id
    LEFT JOIN profesores p ON h.profesor_id = p.id
    WHERE h.aula = 'ENTRADA_LIBRE'
    ORDER BY FIELD(h.dia, 'Lunes','Martes','Miércoles','Jueves','Viernes'), h.hora_inicio
");
if ($lr) {
    while ($h = $lr->fetch_assoc()) {
        $horarios_libres[$h['dia']][] = $h;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Horarios | I.E.P. Ciencias - Tacna</title>
  <link rel="icon" href="../../principal_colegio.png">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
  <link rel="stylesheet" href="../../assets/css/estilos.css">
  <style>
    :root { --rojo:#b3001b; --rojo-oscuro:#8b0015; --rojo-suave:#fdf2f3; --gris-fondo:#f4f6f9; --gris-borde:#eaeaea; --texto:#333; --texto-suave:#6c757d; }
    
    html, body { margin:0!important; padding:0!important; background:var(--gris-fondo)!important; height:100%!important; overflow:hidden!important; }
    .app-container { display:block!important; height:100vh!important; width:100vw!important; margin:0!important; padding:0!important; position:relative!important; }

    .sidebar { position:fixed!important; top:0!important; left:0!important; width:260px!important; height:100vh!important;
        background:linear-gradient(180deg,#1f2937 0%,#111827 100%)!important; color:#e5e7eb!important;
        display:flex!important; flex-direction:column!important; overflow-y:auto!important;
        border-right:1px solid #1f2937!important; z-index:1050!important; }
    .sidebar::-webkit-scrollbar { width:6px; }
    .sidebar::-webkit-scrollbar-thumb { background:rgba(220,53,69,.5); border-radius:3px; }
    
    .sidebar-header { padding:24px 20px 20px; text-align:center; border-bottom:1px solid rgba(255,255,255,.06); background:rgba(0,0,0,.15); }
    .sidebar-header .logo-colegio { width:70px; height:70px; object-fit:contain; background:#fff; border-radius:50%; padding:6px; box-shadow:0 4px 12px rgba(220,53,69,.35); }
    .sidebar-header h5 { color:#fff; font-size:.9rem; font-weight:700; letter-spacing:.05em; margin:0; }
    .sidebar-header p { color:#dc3545; font-size:.75rem; font-weight:700; letter-spacing:.15em; margin:6px 0 0; text-transform:uppercase; }
    
    .sidebar .nav, .offcanvas .nav { padding:16px 10px; flex:1; }
    
    .sidebar .nav-link, .offcanvas .nav-link { 
        display:flex; align-items:center; gap:14px; color:#cbd5e1; font-size:1rem; font-weight:500; 
        padding:12px 16px; border-radius:10px; margin-bottom:4px; position:relative; transition:all .25s ease; text-decoration:none; 
    }
    .sidebar .nav-link i, .offcanvas .nav-link i { font-size:1.25rem; width:24px; text-align:center; color:#9ca3af; transition:all .25s ease; }
    .sidebar .nav-link:hover, .offcanvas .nav-link:hover { background:rgba(255,255,255,.06); color:#fff; transform:translateX(3px); }
    .sidebar .nav-link:hover i, .offcanvas .nav-link:hover i { color:#dc3545; }
    .sidebar .nav-link.active, .offcanvas .nav-link.active { background:linear-gradient(90deg,rgba(220,53,69,.18),rgba(220,53,69,.04)); color:#fff; font-weight:600; }
    .sidebar .nav-link.active i, .offcanvas .nav-link.active i { color:#dc3545; }
    .sidebar .nav-link.active::before { content:''; position:absolute; left:-10px; top:8px; bottom:8px; width:4px; background:#dc3545; border-radius:0 4px 4px 0; }
    
    .sidebar .nav-link.ms-3, .offcanvas .nav-link.ms-3 { font-size:.9rem; padding:10px 14px; margin-left:24px!important; margin-bottom:2px; color:#94a3b8; }
    .sidebar .nav-link.ms-3 i, .offcanvas .nav-link.ms-3 i { font-size:1rem; width:20px; }
    .sidebar .nav-link.ms-3.active, .offcanvas .nav-link.ms-3.active { background:rgba(220,53,69,.12); color:#fff; }
    .sidebar .nav-link.ms-3.active::before { display:none; }

    .content { 
        margin-left:260px!important; padding:24px!important; width:calc(100vw - 260px)!important; 
        height:100vh!important; overflow-y:auto!important; overflow-x:hidden!important; background:var(--gris-fondo)!important; 
    }
    
    .offcanvas { background:linear-gradient(180deg,#1f2937 0%,#111827 100%); border-right:none; width:280px; }
    .offcanvas-header { background:rgba(0,0,0,.15); border-bottom:1px solid rgba(255,255,255,.06); padding:24px 20px; }

    .btn-logout { background:#dc3545; border:none; color:#fff; border-radius:50rem; padding:10px 24px; font-weight:600; box-shadow:0 4px 12px rgba(220,53,69,.3); transition:all .25s ease; }
    .btn-logout:hover { background:#c82333; color:#fff; transform:translateY(-2px); box-shadow:0 6px 16px rgba(220,53,69,.45); }

    .tabla-container { background:#fff; border-radius:16px; box-shadow:0 10px 30px rgba(0,0,0,.06); overflow:hidden; border:1px solid var(--gris-borde); margin-bottom:2rem; }
    .card-header-custom { background-color: #fff; border-bottom: 1px solid var(--gris-borde); padding: 20px 25px; display: flex; justify-content: space-between; align-items: center; }
    .card-header-custom h5 { margin: 0; font-weight: 700; color: var(--texto); font-size: 1.1rem; }

    .horario-grid { display: grid; grid-template-columns: 120px repeat(5, 1fr); border-top: 1px solid var(--gris-borde); min-width: 800px; }
    
    .horario-header { background-color: #fcfcfc; font-weight: 700; color: var(--texto-suave); text-transform: uppercase; font-size: 0.8rem; letter-spacing: 0.5px; padding: 15px; text-align: center; border-bottom: 2px solid var(--gris-borde); border-right: 1px solid var(--gris-borde); }
    .horario-header:last-child { border-right: none; }
    
    .horario-hora-col { background-color: #fcfcfc; font-weight: 600; color: var(--texto); display: flex; flex-direction: column; justify-content: center; align-items: center; padding: 10px; border-bottom: 1px solid var(--gris-borde); border-right: 1px solid var(--gris-borde); font-size: 0.9rem; }
    .horario-hora-col small { color: var(--texto-suave); font-size: 0.75rem; font-weight: 500; margin-top: 4px; }

    .horario-celda { padding: 8px; border-bottom: 1px solid var(--gris-borde); border-right: 1px solid var(--gris-borde); position: relative; min-height: 85px; }
    .horario-celda:last-child { border-right: none; }
    
    .clase-card { background-color: #fff; border: 1px solid var(--gris-borde); border-left: 4px solid var(--rojo); border-radius: 8px; padding: 10px; height: 100%; display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; cursor: pointer; transition: all 0.2s ease; box-shadow: 0 2px 5px rgba(0,0,0,.02); }
    .clase-card:hover { transform: translateY(-2px); box-shadow: 0 5px 15px rgba(179,0,27,.1); border-color: #f5c2c7; }
    .clase-card .materia { font-weight: 700; color: var(--texto); font-size: 0.85rem; margin-bottom: 2px; line-height: 1.2; }
    .clase-card .profesor { font-size: 0.7rem; color: var(--texto-suave); font-weight: 500; }
    .clase-card .badge-aula { position: absolute; bottom: 4px; right: 4px; background: var(--rojo-suave); color: var(--rojo); font-size: 0.6rem; font-weight: 700; padding: 2px 6px; border-radius: 4px; }

    .btn-add-clase { width: 100%; height: 100%; min-height: 85px; border: 2px dashed #d1d5db; background: transparent; border-radius: 8px; color: #9ca3af; display: flex; flex-direction: column; justify-content: center; align-items: center; cursor: pointer; transition: all 0.2s ease; }
    .btn-add-clase:hover { background: var(--rojo-suave); border-color: #f5c2c7; color: var(--rojo); }

    .horario-receso { background-color: #f8f9fa; display: flex; flex-direction: column; justify-content: center; align-items: center; color: var(--texto-suave); font-size: 0.8rem; font-weight: 600; border-bottom: 1px solid var(--gris-borde); border-right: 1px solid var(--gris-borde); }
    .horario-receso i { font-size: 1.2rem; margin-bottom: 4px; color: #adb5bd; }

    .libre-lista { display:flex; flex-direction:column; gap:8px; width:100%; }
    .libre-item { background:#fff; border: 1px solid #eaeaea; border-left:4px solid var(--rojo); border-radius: 8px; padding:10px; cursor:pointer; position:relative; text-align:left; transition:all .2s ease; box-shadow:0 2px 5px rgba(0,0,0,.02); }
    .libre-item:hover { background:var(--rojo-suave); border-color: #f5c2c7; transform: translateY(-2px); box-shadow: 0 5px 15px rgba(179,0,27,.1); }
    .libre-item .libre-hora { position:absolute; top:8px; right:8px; background:var(--rojo-suave); color:var(--rojo); font-size:.6rem; padding:2px 6px; border-radius:6px; font-weight:700; }
    .libre-item .libre-materia { font-weight:700; font-size:.85rem; color:var(--texto); line-height:1.1; padding-right:60px; margin-bottom: 2px; }
    .libre-item .libre-profe { font-size:.7rem; color:var(--texto-suave); font-weight: 500; }
    .btn-add-libre { width:100%; min-height:60px; border:2px dashed #d1d5db; background:#fff; color:#9ca3af; font-weight:600; border-radius:8px; transition:all .2s ease; display:flex; flex-direction:column; align-items:center; justify-content:center; cursor:pointer; }
    .btn-add-libre:hover { background:var(--rojo-suave); border-color: #f5c2c7; color: var(--rojo); }

    .btn-primary-custom { background-color:var(--rojo); border:none; color:#fff; padding:10px 20px; border-radius:8px; font-weight:600; font-size:.9rem; transition:all .3s; box-shadow:0 2px 5px rgba(179,0,27,.2); }
    .btn-primary-custom:hover { background-color:var(--rojo-oscuro); transform:translateY(-2px); box-shadow:0 4px 10px rgba(179,0,27,.3); }
    
    .nav-tabs { border-bottom:none; margin-bottom:20px; gap:10px; }
    .nav-tabs .nav-link { border:1px solid var(--gris-borde); border-radius:25px; color:var(--texto-suave); font-weight:600; font-size:.85rem; padding:8px 20px; background:#fff; transition:all .3s ease; }
    .nav-tabs .nav-link:hover { background:var(--rojo-suave); color:var(--rojo); border-color:#f5c2c7; }
    .nav-tabs .nav-link.active { background:var(--rojo); color:#fff; border-color:var(--rojo); box-shadow:0 4px 10px rgba(179,0,27,.2); }
    
    .leyenda-box { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 4px 15px rgba(0,0,0,.03); border: 1px solid var(--gris-borde); height: 100%; }
    .profesor-readonly { background-color:#e9ecef!important; cursor:not-allowed; border: 1px solid #ced4da; }

    .modal-content { border-radius: 16px; border: none; box-shadow: 0 15px 40px rgba(0,0,0,0.1); overflow: hidden; }
    .modal-header { background-color: var(--rojo); color: white; border-bottom: none; padding: 20px 25px; }
    .modal-title { font-weight: 700; font-size: 1.1rem; }
    .modal-body { padding: 25px; }
    .modal-footer { border-top: 1px solid #eaeaea; padding: 15px 25px; background-color: #fcfcfc; }
    .form-control, .form-select { border-radius: 8px; border: 1px solid #ced4da; padding: 10px 15px; font-size: 0.95rem; transition: all 0.2s; }
    .form-control:focus, .form-select:focus { border-color: var(--rojo); box-shadow: 0 0 0 0.25rem rgba(179, 0, 27, 0.15); }

    .custom-scroll-x {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        padding-bottom: 5px;
    }
    .custom-scroll-x::-webkit-scrollbar { height: 8px; }
    .custom-scroll-x::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
    .custom-scroll-x::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 4px; }

    @media (max-width: 992px) {
        .horario-grid { grid-template-columns: 100px repeat(5, minmax(120px, 1fr)); }
    }
    @media (max-width:768px) { 
        .content { margin-left:0!important; width:100vw!important; padding:15px!important; } 
        header h2 { font-size:1.15rem; }
    }
  </style>
</head>
<body>
<div class="app-container">

    <aside class="sidebar d-none d-md-block">
        <div class="sidebar-header">
            <img src="../../principal_colegio.png" alt="Logo Colegio" class="logo-colegio">
            <h5>I.E.P. CIENCIAS - TACNA</h5>
            <p class="mb-0 mt-1">Administrador</p>
        </div>
        <nav class="nav flex-column">
            <a class="nav-link <?= $activePage=='dashboard'?'active':'' ?>" href="../dashboard.php"><i class="bi bi-house-door"></i> Panel</a>
            <a class="nav-link <?= $activePage=='usuarios'?'active':'' ?>" href="../usuarios/"><i class="bi bi-person-lock"></i> Usuarios</a>
            <a class="nav-link <?= $activePage=='profesores'?'active':'' ?>" href="../profesores/"><i class="bi bi-person-badge"></i> Profesores</a>
            <a class="nav-link <?= $activePage=='estudiantes'?'active':'' ?>" href="../estudiantes/"><i class="bi bi-people"></i> Estudiantes</a>
            <a class="nav-link <?= $activePage=='materias'?'active':'' ?>" href="../materias/"><i class="bi bi-journal-bookmark"></i> Materias</a>
            <a class="nav-link <?= $activePage=='horarios'?'active':'' ?>" href="../horarios/"><i class="bi bi-clock-history"></i> Horarios</a>
            <a class="nav-link" href="#asistencias-submenu" data-bs-toggle="collapse"><i class="bi bi-calendar-check"></i> Asistencias</a>
            <div class="collapse" id="asistencias-submenu">
                <a href="../asistencia_qr/index.php" class="nav-link ms-3"><i class="bi bi-person-vcard"></i> Carnets</a>
                <a href="../asistencia_qr/escanear.php" class="nav-link ms-3"><i class="bi bi-upc-scan"></i> Escanear</a>
                <a href="../asistencia_qr/ver.php" class="nav-link ms-3"><i class="bi bi-card-list"></i> Registros</a>
            </div>
            <a class="nav-link <?= $activePage=='notas'?'active':'' ?>" href="../notas/"><i class="bi bi-pencil-square"></i> Notas</a>
            <a class="nav-link <?= $activePage=='boletas'?'active':'' ?>" href="../boletas/"><i class="bi bi-file-earmark-text"></i> Libretas</a>
        </nav>
    </aside>

    <main class="content">
        <header class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div><h2 class="text-danger mb-1 fw-bold"><i class="bi bi-clock-history"></i> GESTIÓN DE HORARIOS</h2></div>
            <div class="d-flex align-items-center gap-2">
                <!-- Botón de cerrar sesión en PC -->
                <a href="../../login/logout.php" class="btn btn-logout d-none d-md-inline-flex">Cerrar sesión</a>
                
                <!-- Botón de cerrar sesión en móvil (copiado de PC) -->
                <a href="../../login/logout.php" class="btn btn-danger d-md-none rounded-pill px-3 py-2 fw-bold text-white shadow-sm" style="font-size: 0.85rem;">
                    Cerrar sesión
                </a>
                
                <!-- Botón hamburguesa -->
                <button class="btn btn-danger d-md-none rounded-circle shadow-sm" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu" style="width: 42px; height: 42px;">
                    <i class="bi bi-list fs-5"></i>
                </button>
            </div>
        </header>

        <div class="mb-4">
            <button class="btn btn-primary-custom" type="button" data-bs-toggle="collapse" data-bs-target="#collapseAdmin" aria-expanded="false">
                <i class="bi bi-calendar2-week"></i> Horario Libre
            </button>
        </div>

        <div class="collapse mb-4" id="collapseAdmin">
            <div class="tabla-container">
                <div class="card-header-custom">
                    <h5><i class="bi bi-calendar2-week text-danger me-2"></i> Horario Libre</h5>
                    <small class="text-muted"><i class="bi bi-info-circle"></i> Aplica a <strong>todos los grados y paralelos</strong> por igual · múltiples entradas por día</small>
                </div>
                <div class="custom-scroll-x">
                    <table class="table table-horario mb-0" style="min-width: 800px;">
                        <thead>
                            <tr>
                                <th class="hora-col">Día</th>
                                <?php foreach ($dias_semana as $dia): ?>
                                    <th><?= $dia ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="hora-col"><strong>Entradas</strong> <small>Global</small></td>
                                <?php foreach ($dias_semana as $dia): ?>
                                    <?php $entradas = $horarios_libres[$dia] ?? []; ?>
                                    <td>
                                        <div class="p-2 d-flex flex-column gap-2" style="min-height:100px;">
                                            <div class="libre-lista" id="libre-lista-<?= $dia ?>">
                                                <?php foreach ($entradas as $e): ?>
                                                    <div class="libre-item"
                                                         data-dia="<?= $dia ?>"
                                                         data-aula="ENTRADA_LIBRE"
                                                         data-id="<?= $e['id'] ?>"
                                                         data-materia-id="<?= $e['materia_id'] ?>"
                                                         data-grado="<?= htmlspecialchars($e['grado']) ?>"
                                                         data-paralelo="<?= htmlspecialchars($e['paralelo']) ?>"
                                                         data-hora-inicio="<?= $e['hora_inicio'] ?>"
                                                         data-hora-fin="<?= $e['hora_fin'] ?>"
                                                         onclick="editarHorarioLibre(this)">
                                                        <div class="libre-hora"><?= substr($e['hora_inicio'],0,5) ?> - <?= substr($e['hora_fin'],0,5) ?></div>
                                                        <div class="libre-materia"><?= htmlspecialchars($e['materia_nombre'] ?? 'Sin materia') ?></div>
                                                        <div class="libre-profe"><?= htmlspecialchars(($e['profesor_nombre'] ?? '') . ' ' . ($e['profesor_apellido'] ?? '')) ?> · <?= htmlspecialchars($e['grado'] . ' ' . $e['paralelo']) ?></div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                            <button type="button" class="btn-add-libre" onclick="nuevaEntradaLibre('<?= $dia ?>')">
                                                <i class="bi bi-plus-circle fs-5 mb-1"></i>
                                                <small>Agregar</small>
                                            </button>
                                        </div>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php if (!empty($aulas)): ?>
        <ul class="nav nav-tabs" id="aulasTabs" role="tablist">
            <?php foreach ($aulas as $index => $aula): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?= $index === 0 ? 'active' : '' ?>" 
                            data-bs-toggle="tab" 
                            data-bs-target="#aula-<?= str_replace(' ', '-', $aula) ?>" 
                            type="button" role="tab"><?= $aula ?></button>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="tab-content" id="aulasTabContent">
            <?php foreach ($aulas as $index => $aula_actual): 
                $partes_aula = explode(' ', trim($aula_actual));
                if (count($partes_aula) >= 2) {
                    $paralelo_actual = array_pop($partes_aula);
                    $grado_actual    = implode(' ', $partes_aula);
                } else {
                    $grado_actual    = $aula_actual;
                    $paralelo_actual = '';
                }
            ?>
                <div class="tab-pane fade <?= $index === 0 ? 'show active' : '' ?>" 
                     id="aula-<?= str_replace(' ', '-', $aula_actual) ?>" 
                     role="tabpanel"
                     data-grado="<?= htmlspecialchars($grado_actual) ?>"
                     data-paralelo="<?= htmlspecialchars($paralelo_actual) ?>">
                    
                    <div class="tabla-container">
                        <div class="card-header-custom">
                            <h5><i class="bi bi-calendar-week text-danger me-2"></i> Horario Semanal - Aula <?= $aula_actual ?></h5>
                        </div>
                        
                        <div class="custom-scroll-x">
                            <div class="horario-grid">
                                <div class="horario-header" style="background-color: var(--rojo); color: #fff; border-color: #930015;">Hora</div>
                                <?php foreach ($dias_semana as $dia): ?>
                                    <div class="horario-header" style="background-color: var(--rojo); color: #fff; border-color: #930015;"><?= $dia ?></div>
                                <?php endforeach; ?>

                                <?php foreach ($horarios_fijos as $hora_id => $horario): ?>
                                    <div class="horario-hora-col">
                                        <strong><?= $horario['inicio'] ?> - <?= $horario['fin'] ?></strong>
                                        <small><?= in_array($hora_id, ['recreo','almuerzo']) ? ucfirst($hora_id) : 'Hora '.$hora_id ?></small>
                                    </div>

                                    <?php foreach ($dias_semana as $dia): ?>
                                        <?php $hd = $horarios_data[$aula_actual][$dia][$hora_id] ?? null; ?>
                                        
                                        <?php if (in_array($hora_id, ['recreo','almuerzo'])): ?>
                                            <div class="horario-receso">
                                                <i class="bi bi-<?= $hora_id=='recreo'?'cup-straw':'egg-fried' ?>"></i>
                                                <span><?= ucfirst($hora_id) ?></span>
                                            </div>
                                        <?php else: ?>
                                            <div class="horario-celda">
                                                <?php if ($hd): ?>
                                                    <div class="clase-card" 
                                                         data-dia="<?= $dia ?>" data-hora="<?= $hora_id ?>"
                                                         data-aula="<?= htmlspecialchars($aula_actual) ?>"
                                                         data-id="<?= $hd['id'] ?? '' ?>"
                                                         data-materia-id="<?= $hd['materia_id'] ?? '' ?>"
                                                         onclick="editarHorario(this)">
                                                        <div class="materia"><?= htmlspecialchars($hd['materia_nombre'] ?? 'Sin asignar') ?></div>
                                                        <div class="profesor"><?= htmlspecialchars(($hd['profesor_nombre'] ?? '') . ' ' . ($hd['profesor_apellido'] ?? '')) ?></div>
                                                        <div class="badge-aula">Aula <?= htmlspecialchars($hd['aula']) ?></div>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="btn-add-clase" 
                                                         data-dia="<?= $dia ?>" data-hora="<?= $hora_id ?>"
                                                         data-aula="<?= htmlspecialchars($aula_actual) ?>"
                                                         data-id="" data-materia-id=""
                                                         onclick="editarHorario(this)">
                                                        <i class="bi bi-plus-circle fs-4 mb-1"></i>
                                                        <span style="font-size: 0.75rem;">Agregar clase</span>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="alert alert-warning"><h6><i class="bi bi-exclamation-triangle"></i> No hay aulas registradas</h6></div>
        <?php endif; ?>

        <div class="row mt-4">
            <div class="col-md-6 mb-3">
                <div class="leyenda-box">
                    <h6 class="mb-3 fw-bold"><i class="bi bi-info-circle text-danger"></i> Instrucciones:</h6>
                    <ul class="mb-0 small text-muted" style="line-height:1.6;">
                        <li>Los salones se obtienen automáticamente de los estudiantes.</li>
                        <li>Haz clic en cualquier celda para asignar o modificar una clase.</li>
                        <li>El docente se asigna <strong>automáticamente</strong> según materia, grado y sección.</li>
                        <li>El <strong>Horario de Entrada Libre</strong> es único y aplica a <strong>todos los grados y paralelos</strong>.</li>
                        <li>Los cambios se guardan automáticamente sin recargar la página.</li>
                    </ul>
                </div>
            </div>
            <div class="col-md-6 mb-3">
                <div class="leyenda-box">
                    <h6 class="mb-3 fw-bold"><i class="bi bi-palette text-danger"></i> Leyenda:</h6>
                    <div class="d-flex flex-wrap gap-3">
                        <span class="d-inline-flex align-items-center small"><span class="rounded-circle bg-white border border-secondary me-2" style="width:12px;height:12px;"></span> Disponible</span>
                        <span class="d-inline-flex align-items-center small"><span class="rounded-circle bg-danger me-2" style="width:12px;height:12px;"></span> Ocupado</span>
                        <span class="d-inline-flex align-items-center small"><span class="rounded-circle bg-secondary opacity-50 me-2" style="width:12px;height:12px;"></span> Receso</span>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<div class="offcanvas offcanvas-start d-md-none" tabindex="-1" id="sidebarMenu">
    <div class="sidebar-header">
        <button type="button" class="btn-close btn-close-white position-absolute" style="top: 15px; right: 15px;" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
        <img src="../../principal_colegio.png" alt="Logo Colegio" class="logo-colegio">
        <h5>I.E.P. CIENCIAS - TACNA</h5>
        <p class="mb-0 mt-1">Administrador</p>
    </div>
    <div class="offcanvas-body p-0">
        <nav class="nav flex-column">
            <a class="nav-link" href="../dashboard.php"><i class="bi bi-house-door"></i> Panel</a>
            <a class="nav-link" href="../usuarios/"><i class="bi bi-person-lock"></i> Usuarios</a>
            <a class="nav-link" href="../profesores/"><i class="bi bi-person-badge"></i> Profesores</a>
            <a class="nav-link" href="../estudiantes/"><i class="bi bi-people"></i> Estudiantes</a>
            <a class="nav-link" href="../materias/"><i class="bi bi-journal-bookmark"></i> Materias</a>
            <a class="nav-link active" href="../horarios/"><i class="bi bi-clock-history"></i> Horarios</a>
            
            <a class="nav-link" href="#asistencias-submenu-mobile" data-bs-toggle="collapse"><i class="bi bi-calendar-check"></i> Asistencias</a>
            <div class="collapse" id="asistencias-submenu-mobile">
                <a href="../asistencia_qr/index.php" class="nav-link ms-3"><i class="bi bi-person-vcard"></i> Carnets</a>
                <a href="../asistencia_qr/escanear.php" class="nav-link ms-3"><i class="bi bi-upc-scan"></i> Escanear</a>
                <a href="../asistencia_qr/ver.php" class="nav-link ms-3"><i class="bi bi-card-list"></i> Registros</a>
            </div>
            
            <a class="nav-link" href="../notas/"><i class="bi bi-pencil-square"></i> Notas</a>
            <a class="nav-link" href="../boletas/"><i class="bi bi-file-earmark-text"></i> Libretas</a>
        </nav>
    </div>
</div>

<div class="modal fade" id="editarHorarioModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:12px; overflow:hidden;">
            <div class="modal-header bg-danger text-white border-0 py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square"></i> <span id="modalTitulo">Editar Horario</span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="formHorario">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="dia" id="inputDia">
                <input type="hidden" name="hora_id" id="inputHoraId">
                <input type="hidden" name="aula" id="inputAula">
                <input type="hidden" name="id_horario" id="inputIdHorario">
                <div class="modal-body p-4">
                    <div class="row mb-3">
                        <div class="col-12">
                            <label class="form-label text-muted small fw-bold">Horario</label>
                            <div id="infoHorario" class="form-control bg-light border-0 fw-medium"></div>
                        </div>
                    </div>
                    <div class="row mb-3" id="bloqueAulaInfo">
                        <div class="col-12">
                            <label class="form-label text-muted small fw-bold">Aula</label>
                            <div id="infoAula" class="form-control bg-light border-0 fw-medium"></div>
                        </div>
                    </div>
                    <div id="bloqueLibreCampos" style="display:none;">
                        <div class="row mb-3">
                            <div class="col-6">
                                <label class="form-label text-muted small fw-bold">Grado (referencia) *</label>
                                <select name="grado_libre" id="selectGradoLibre" class="form-select border-2">
                                    <option value="">Seleccionar...</option>
                                    <?php foreach ($grados_disponibles as $g): ?>
                                        <option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label text-muted small fw-bold">Sección (referencia) *</label>
                                <select name="paralelo_libre" id="selectParaleloLibre" class="form-select border-2">
                                    <option value="">Seleccionar...</option>
                                    <?php foreach ($paralelos_disponibles as $p): ?>
                                        <option value="<?= htmlspecialchars($p) ?>"><?= htmlspecialchars($p) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-6">
                                <label class="form-label text-muted small fw-bold">Hora inicio *</label>
                                <input type="time" name="hora_inicio" id="inputHoraInicio" class="form-control border-2">
                            </div>
                            <div class="col-6">
                                <label class="form-label text-muted small fw-bold">Hora fin *</label>
                                <input type="time" name="hora_fin" id="inputHoraFin" class="form-control border-2">
                            </div>
                        </div>
                        <div class="alert alert-light border small mb-3">
                            <i class="bi bi-info-circle text-danger"></i>
                            Esta entrada aplica a <strong>todos los grados y paralelos</strong>. El grado/sección solo se usa para resolver el docente automáticamente.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Materia *</label>
                        <select name="materia_id" class="form-select border-2" required id="selectMateria">
                            <option value="">Seleccionar materia...</option>
                            <?php foreach ($materias as $materia): ?>
                                <option value="<?= $materia['id'] ?>"><?= htmlspecialchars($materia['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label text-muted small fw-bold">Docente (automático)</label>
                        <input type="text" class="form-control profesor-readonly" id="inputProfesorAuto" readonly placeholder="Se asigna automáticamente">
                        <small class="text-muted mt-1 d-block" id="avisoProfesor" style="display:none;">
                            <i class="bi bi-info-circle"></i> <span id="avisoProfesorTexto"></span>
                        </small>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="button" class="btn btn-danger me-auto rounded-pill px-3" id="btnEliminar" style="display:none;"><i class="bi bi-trash"></i> Eliminar</button>
                    <button type="button" class="btn btn-light rounded-pill px-3 fw-medium" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger rounded-pill px-4 fw-medium" id="btnGuardar">
                        <span class="spinner-border spinner-border-sm d-none" id="spinnerGuardar"></span> Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const horariosFijos      = <?= json_encode($horarios_fijos) ?>;
    const diasSemana         = <?= json_encode($dias_semana) ?>;
    const profesorMateria    = <?= json_encode($profesor_materia) ?>;
    const todosLosProfesores = <?= json_encode($profesores) ?>;
    const CSRF_TOKEN         = <?= json_encode($csrf_token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    let celdaActual = null;
    let modalHorario = null;
    let modoLibre = false;

    function escapeHTML(str) {
        if (str === null || str === undefined) return '';
        return String(str).replace(/[&<>'"]/g, 
            tag => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                "'": '&#39;',
                '"': '&quot;'
            }[tag])
        );
    }

    function getGradoParaleloActual() {
        const pane = document.querySelector('#aulasTabContent .tab-pane.active');
        if (!pane) return { grado:'', paralelo:'' };
        return { grado: pane.dataset.grado || '', paralelo: pane.dataset.paralelo || '' };
    }

    function resolverProfesor(materiaId, grado, paralelo) {
        if (!materiaId) return null;
        const key = `${materiaId}|${grado}|${paralelo}`;
        let ids = profesorMateria[key] || [];
        if (ids.length === 0) {
            Object.keys(profesorMateria).forEach(k => {
                if (k.startsWith(materiaId + '|')) ids = ids.concat(profesorMateria[k]);
            });
            ids = [...new Set(ids)];
        }
        if (ids.length === 0) return null;
        return todosLosProfesores.find(p => parseInt(p.id) === parseInt(ids[0])) || null;
    }

    function actualizarProfesorAuto() {
        const materiaId = document.getElementById('selectMateria').value;
        const inputProf = document.getElementById('inputProfesorAuto');
        const aviso     = document.getElementById('avisoProfesor');
        const avisoTxt  = document.getElementById('avisoProfesorTexto');

        let grado, paralelo;
        if (modoLibre) {
            grado    = document.getElementById('selectGradoLibre').value;
            paralelo = document.getElementById('selectParaleloLibre').value;
        } else {
            const gp = getGradoParaleloActual();
            grado = gp.grado; paralelo = gp.paralelo;
        }

        aviso.style.display = 'none';
        if (!materiaId || !grado || !paralelo) { inputProf.value = ''; return; }

        const profe = resolverProfesor(materiaId, grado, paralelo);
        if (profe) {
            inputProf.value = `${profe.apellidos}, ${profe.nombres}`;
        } else {
            inputProf.value = '';
            aviso.style.display = 'block';
            avisoTxt.textContent = `No hay docente asignado para esta materia en ${grado} ${paralelo}. Asígnalo en Profesores → Materias.`;
        }
    }

    function mostrarModal() {
        if (!modalHorario) modalHorario = new bootstrap.Modal(document.getElementById('editarHorarioModal'));
        modalHorario.show();
    }

    function editarHorario(celda) {
        celdaActual = celda;
        modoLibre = false;
        const dia    = celda.dataset.dia;
        const horaId = celda.dataset.hora;
        const aula   = celda.dataset.aula;
        const hf     = horariosFijos[horaId];

        document.getElementById('inputDia').value        = dia;
        document.getElementById('inputHoraId').value     = horaId;
        document.getElementById('inputAula').value       = aula;
        document.getElementById('inputIdHorario').value  = celda.dataset.id || '';
        document.getElementById('infoHorario').textContent = `${dia} - ${hf.inicio} a ${hf.fin} (Hora ${horaId})`;
        document.getElementById('infoAula').textContent  = `Aula ${aula}`;
        document.getElementById('bloqueAulaInfo').style.display = 'block';
        document.getElementById('bloqueLibreCampos').style.display = 'none';
        document.getElementById('modalTitulo').textContent = 'Editar Horario';
        document.getElementById('selectMateria').value = celda.dataset.materiaId || '';
        actualizarProfesorAuto();

        const btnEliminar = document.getElementById('btnEliminar');
        btnEliminar.style.display = celda.dataset.id ? 'block' : 'none';
        btnEliminar.onclick = eliminarHorario;
        mostrarModal();
    }

    function editarHorarioLibre(item) {
        celdaActual = item;
        modoLibre = true;
        const dia = item.dataset.dia;

        document.getElementById('inputDia').value        = dia;
        document.getElementById('inputHoraId').value     = 'libre';
        document.getElementById('inputAula').value       = 'ENTRADA_LIBRE';
        document.getElementById('inputIdHorario').value  = item.dataset.id || '';
        document.getElementById('infoHorario').textContent = `${dia} - Entrada libre (global)`;
        document.getElementById('bloqueAulaInfo').style.display = 'none';
        document.getElementById('bloqueLibreCampos').style.display = 'block';
        document.getElementById('modalTitulo').textContent = 'Editar Entrada Libre';

        document.getElementById('selectGradoLibre').value    = item.dataset.grado || '';
        document.getElementById('selectParaleloLibre').value = item.dataset.paralelo || '';
        document.getElementById('inputHoraInicio').value = (item.dataset.horaInicio || '08:00:00').substring(0,5);
        document.getElementById('inputHoraFin').value    = (item.dataset.horaFin    || '08:55:00').substring(0,5);
        document.getElementById('selectMateria').value   = item.dataset.materiaId || '';
        actualizarProfesorAuto();

        const btnEliminar = document.getElementById('btnEliminar');
        btnEliminar.style.display = item.dataset.id ? 'block' : 'none';
        btnEliminar.onclick = eliminarHorario;
        mostrarModal();
    }

    function nuevaEntradaLibre(dia) {
        modoLibre = true;
        celdaActual = null;

        document.getElementById('inputIdHorario').value  = ''; 
        
        document.getElementById('inputDia').value        = dia;
        document.getElementById('inputHoraId').value     = 'libre';
        document.getElementById('inputAula').value       = 'ENTRADA_LIBRE';
        document.getElementById('infoHorario').textContent = `${dia} - Nueva entrada libre (global)`;
        document.getElementById('bloqueAulaInfo').style.display = 'none';
        document.getElementById('bloqueLibreCampos').style.display = 'block';
        document.getElementById('modalTitulo').textContent = 'Nueva Entrada Libre';

        document.getElementById('selectGradoLibre').value    = '';
        document.getElementById('selectParaleloLibre').value = '';
        document.getElementById('inputHoraInicio').value = '08:00';
        document.getElementById('inputHoraFin').value    = '08:55';
        document.getElementById('selectMateria').value   = '';
        document.getElementById('inputProfesorAuto').value = '';
        document.getElementById('avisoProfesor').style.display = 'none';
        document.getElementById('btnEliminar').style.display = 'none';

        mostrarModal();
    }

    document.getElementById('selectMateria').addEventListener('change', actualizarProfesorAuto);
    document.getElementById('selectGradoLibre').addEventListener('change', actualizarProfesorAuto);
    document.getElementById('selectParaleloLibre').addEventListener('change', actualizarProfesorAuto);

    document.querySelectorAll('#aulasTabContent button[data-bs-toggle="tab"]').forEach(btn => {
        btn.addEventListener('shown.bs.tab', () => {
            if (document.getElementById('editarHorarioModal').classList.contains('show') && !modoLibre) {
                actualizarProfesorAuto();
            }
        });
    });

    document.getElementById('formHorario').addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        formData.append('guardar_horario', '1');
        formData.append('csrf', CSRF_TOKEN);
        
        const esLibre = document.getElementById('inputAula').value === 'ENTRADA_LIBRE';

        if (esLibre) {
            const g  = document.getElementById('selectGradoLibre').value;
            const p  = document.getElementById('selectParaleloLibre').value;
            const hi = document.getElementById('inputHoraInicio').value;
            const hf = document.getElementById('inputHoraFin').value;
            
            if (!g || !p) { alert('Selecciona grado y sección de referencia'); return; }
            if (!hi || !hf) { alert('Selecciona hora inicio y fin'); return; }
            if (hi >= hf) { alert('La hora de fin debe ser mayor a la hora de inicio'); return; }
            
            formData.set('grado_libre', g);
            formData.set('paralelo_libre', p);
            formData.set('hora_inicio', hi + ':00');
            formData.set('hora_fin',    hf + ':00');
        }

        const btnGuardar = document.getElementById('btnGuardar');
        const spinner = document.getElementById('spinnerGuardar');
        btnGuardar.disabled = true;
        spinner.classList.remove('d-none');

        fetch('ajax.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(res => {
                btnGuardar.disabled = false;
                spinner.classList.add('d-none');
                if (res.ok) {
                    if (esLibre) {
                        recargarEntradasLibres(res.data.dia);
                    } else {
                        actualizarCelda(res.data);
                    }
                    modalHorario.hide();
                } else {
                    alert('Error: ' + (res.msg || 'No se pudo guardar'));
                }
            })
            .catch(err => {
                btnGuardar.disabled = false;
                spinner.classList.add('d-none');
                alert('Error de conexión');
                console.error(err);
            });
    });

    function eliminarHorario() {
        const id = document.getElementById('inputIdHorario').value;
        if (!id) return;
        if (!confirm('¿Estás seguro de eliminar este horario?')) return;

        const formData = new FormData();
        formData.append('eliminar_horario', '1');
        formData.append('id', id);
        formData.append('csrf', CSRF_TOKEN);

        fetch('ajax.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(res => {
                if (res.ok) {
                    const dia = document.getElementById('inputDia').value;
                    if (document.getElementById('inputAula').value === 'ENTRADA_LIBRE') {
                        recargarEntradasLibres(dia);
                    } else {
                        actualizarCelda(null);
                    }
                    modalHorario.hide();
                } else {
                    alert('Error: ' + (res.msg || 'No se pudo eliminar'));
                }
            })
            .catch(err => { alert('Error de conexión'); console.error(err); });
    }

    function recargarEntradasLibres(dia) {
        if (!dia) return;
        fetch('ajax.php?listar_libres=1&dia=' + encodeURIComponent(dia))
            .then(r => r.json())
            .then(res => { if (res.ok) renderEntradasLibres(dia, res.entradas || []); })
            .catch(() => {});
    }

    function renderEntradasLibres(dia, entradas) {
        const cont = document.getElementById('libre-lista-' + dia);
        if (!cont) return;
        cont.innerHTML = '';
        entradas.forEach(e => {
            const div = document.createElement('div');
            div.className = 'libre-item';
            div.dataset.dia = dia;
            div.dataset.aula = 'ENTRADA_LIBRE';
            div.dataset.id = e.id;
            div.dataset.materiaId = e.materia_id;
            div.dataset.grado = e.grado;
            div.dataset.paralelo = e.paralelo;
            div.dataset.horaInicio = e.hora_inicio;
            div.dataset.horaFin = e.hora_fin;
            div.onclick = function() { editarHorarioLibre(this); };
            div.innerHTML = `
                <div class="libre-hora">${escapeHTML((e.hora_inicio||'').substring(0,5))} - ${escapeHTML((e.hora_fin||'').substring(0,5))}</div>
                <div class="libre-materia">${escapeHTML(e.materia_nombre) || 'Sin materia'}</div>
                <div class="libre-profe">${escapeHTML((e.profesor_nombre||'') + ' ' + (e.profesor_apellido||''))} · ${escapeHTML(e.grado)} ${escapeHTML(e.paralelo)}</div>
            `;
            cont.appendChild(div);
        });
    }

    function actualizarCelda(data) {
        if (!celdaActual) return;
        const celda = celdaActual;

        if (data) {
            celda.classList.remove('btn-add-clase'); 
            celda.classList.add('clase-card');
            celda.dataset.id = data.id;
            celda.dataset.materiaId = data.materia_id || '';
            celda.innerHTML = `
                <div class="materia">${escapeHTML(data.materia_nombre) || 'Sin asignar'}</div>
                <div class="profesor">${escapeHTML((data.profesor_nombre||'') + ' ' + (data.profesor_apellido||''))}</div>
                <div class="badge-aula">Aula ${escapeHTML(data.aula)}</div>
            `;
        } else {
            celda.classList.remove('clase-card'); 
            celda.classList.add('btn-add-clase');
            celda.dataset.id = '';
            celda.dataset.materiaId = '';
            celda.innerHTML = `
                <i class="bi bi-plus-circle fs-4 mb-1"></i>
                <span style="font-size: 0.75rem;">Agregar clase</span>
            `;
        }
    }
</script>
</body>
</html>