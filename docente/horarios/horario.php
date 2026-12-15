<?php
session_start();

// 1. SEGURIDAD
if (!isset($_SESSION['rol']) || strtolower($_SESSION['rol']) !== 'profesor') {
    header("Location: ../../login/login.php");
    exit();
}

$profesor_id     = $_SESSION['id'] ?? 0;
$profesor_nombre = $_SESSION['nombre_completo'] ?? $_SESSION['usuario'] ?? 'Docente';

if ($profesor_id == 0) {
    header("Location: ../../login/login.php");
    exit();
}

// 2. CONEXIÓN DB
$configFile = __DIR__ . '/../../config/db.php';
if (file_exists($configFile)) {
    include $configFile;
} else {
    include "../../config/db.php";
}

// 3. CONSULTA PRINCIPAL DEL HORARIO
$horarios = [];

if (isset($conn)) {
    $sql = "SELECT 
                h.id,
                h.dia,
                h.hora_id,
                h.hora_inicio,
                h.hora_fin,
                h.aula,
                h.materia_id,
                m.nombre AS materia,
                pm.grado,
                pm.paralelo
            FROM horarios h
            INNER JOIN materias m ON h.materia_id = m.id
            LEFT JOIN profesor_materia pm 
                   ON pm.materia_id = h.materia_id 
                  AND pm.profesor_id = h.profesor_id
                  AND pm.activo = 1
            WHERE h.profesor_id = ?
            ORDER BY 
                FIELD(h.dia, 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'),
                h.hora_id";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $profesor_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $horarios[] = $row;
        }
        mysqli_stmt_close($stmt);
    }
}

// 4. BLOQUES FIJOS
$bloques = [
    '1' => ['inicio' => '08:00', 'fin' => '08:55', 'tipo' => 'clase', 'numero' => 1],
    '2' => ['inicio' => '08:55', 'fin' => '09:50', 'tipo' => 'clase', 'numero' => 2],
    '3' => ['inicio' => '09:50', 'fin' => '10:45', 'tipo' => 'clase', 'numero' => 3],
    'recreo' => ['inicio' => '10:45', 'fin' => '11:05', 'tipo' => 'recreo'],
    '4' => ['inicio' => '11:05', 'fin' => '12:00', 'tipo' => 'clase', 'numero' => 4],
    '5' => ['inicio' => '12:00', 'fin' => '12:55', 'tipo' => 'clase', 'numero' => 5],
    'almuerzo' => ['inicio' => '12:55', 'fin' => '13:45', 'tipo' => 'almuerzo'],
    '6' => ['inicio' => '13:45', 'fin' => '14:40', 'tipo' => 'clase', 'numero' => 6],
    '7' => ['inicio' => '14:40', 'fin' => '15:30', 'tipo' => 'clase', 'numero' => 7],
];

$dias_semana = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'];

// 5. ORGANIZAR HORARIOS POR [DÍA][HORA]
$matriz = [];
foreach ($horarios as $h) {
    $matriz[$h['dia']][$h['hora_id']] = $h;
}

// 6. ESTADÍSTICAS
$total_sesiones = count($horarios);
$materias_unicas = [];
$aulas_unicas = [];
foreach ($horarios as $h) {
    $materias_unicas[$h['materia_id']] = $h['materia'];
    if (!empty($h['aula'])) $aulas_unicas[$h['aula']] = true;
}

// Día más cargado
$dias_carga = [];
foreach ($dias_semana as $d) {
    $dias_carga[$d] = isset($matriz[$d]) ? count($matriz[$d]) : 0;
}
$dia_mas_cargado = array_search(max($dias_carga), $dias_carga) ?: '—';
$horas_semana = $total_sesiones;

// 7. COLORES POR MATERIA (nueva paleta rojo/gris/acentos)
$paleta = [
    '#dc2626', '#991b1b', '#7f1d1d', '#ef4444', '#b91c1c',
    '#374151', '#1f2937', '#4b5563', '#6b7280', '#f59e0b'
];
$colores_materia = [];
$idx = 0;
foreach ($materias_unicas as $mid => $mnom) {
    $colores_materia[$mid] = $paleta[$idx % count($paleta)];
    $idx++;
}

// 8. HORA ACTUAL
date_default_timezone_set('America/Lima');
$hoy_nombre = ['Monday'=>'Lunes','Tuesday'=>'Martes','Wednesday'=>'Miércoles','Thursday'=>'Jueves','Friday'=>'Viernes','Saturday'=>'Sábado','Sunday'=>'Domingo'][date('l')];
$hora_actual = date('H:i');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Mi Horario - Colegio Ciencias</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  
  <style>
    :root {
      --primary: #dc2626;
      --secondary: #991b1b;
      --success: #16a34a;
      --warning: #f59e0b;
      --info: #0ea5e9;
      --dark: #1a1a1a;
      --darker: #0f0f0f;
      --light: #f5f5f5;
      --white: #ffffff;
      --gray: #6b7280;
      --sidebar-width: 280px;
      --header-height: 70px;
    }

    * { margin: 0; padding: 0; box-sizing: border-box; }

    body {
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      background: linear-gradient(135deg, #7f1d1d 0%, #1a1a1a 100%);
      min-height: 100vh;
      overflow-x: hidden;
    }

    /* ============ SIDEBAR ============ */
    .sidebar {
      width: var(--sidebar-width);
      background: linear-gradient(180deg, var(--dark) 0%, var(--darker) 100%);
      color: white;
      position: fixed;
      top: 0; bottom: 0; left: 0;
      transition: transform 0.3s ease;
      z-index: 1000;
      box-shadow: 4px 0 20px rgba(0,0,0,0.5);
      overflow-y: auto;
      padding-top: var(--header-height);
    }
    .sidebar.collapsed { transform: translateX(-100%); }

    .sidebar-header {
      padding: 30px 25px;
      text-align: center;
      border-bottom: 1px solid rgba(255,255,255,0.1);
      background: rgba(255,255,255,0.03);
    }
    .teacher-avatar {
      width: 80px; height: 80px;
      background: linear-gradient(135deg, var(--primary), var(--secondary));
      border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      margin: 0 auto 15px;
      border: 3px solid rgba(255,255,255,0.15);
      font-size: 32px; color: white;
      box-shadow: 0 8px 25px rgba(220, 38, 38, 0.4);
    }
    .teacher-info h5 { font-weight: 600; margin-bottom: 5px; color: white; font-size: 16px; }
    .teacher-info .badge { background: var(--primary); font-size: 12px; padding: 4px 12px; border-radius: 20px; }

    .sidebar-menu { padding: 20px 0; }
    .nav-item { margin: 5px 15px; }
    .nav-link {
      color: rgba(255,255,255,0.7);
      padding: 15px 20px;
      border-radius: 12px;
      transition: 0.3s;
      display: flex; align-items: center; gap: 12px;
      font-weight: 500; text-decoration: none;
      position: relative; overflow: hidden;
    }
    .nav-link::before {
      content: ''; position: absolute; left: 0; top: 0; height: 100%; width: 4px;
      background: var(--primary); transform: scaleY(0); transition: transform 0.3s ease;
    }
    .nav-link:hover, .nav-link.active {
      background: rgba(220, 38, 38, 0.15);
      color: white;
      transform: translateX(5px);
    }
    .nav-link:hover::before, .nav-link.active::before { transform: scaleY(1); }
    .nav-link i { font-size: 18px; width: 24px; text-align: center; }

    /* ============ HEADER ============ */
    .main-header {
      background: rgba(245, 245, 245, 0.98);
      backdrop-filter: blur(20px);
      height: var(--header-height);
      position: fixed;
      top: 0; right: 0; left: var(--sidebar-width);
      z-index: 999;
      box-shadow: 0 2px 20px rgba(0,0,0,0.15);
      transition: left 0.3s ease;
    }
    .main-header.expanded { left: 0; }

    .header-content {
      padding: 0 25px;
      height: 100%;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 15px;
    }
    .header-left {
      display: flex;
      align-items: center;
      gap: 15px;
      flex: 1;
      min-width: 0;
    }

    .menu-toggle {
      background: var(--primary);
      border: none;
      width: 45px; height: 45px;
      border-radius: 12px;
      color: white;
      display: flex; align-items: center; justify-content: center;
      transition: 0.3s;
      box-shadow: 0 4px 15px rgba(220, 38, 38, 0.4);
      cursor: pointer;
      flex-shrink: 0;
    }
    .menu-toggle:hover { transform: scale(1.05); background: var(--secondary); }

    /* ============ TÍTULO TIPO BADGE (ROJO) ============ */
    .page-title-badge {
      background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
      color: white;
      padding: 10px 22px;
      border-radius: 12px;
      font-size: 1.1rem;
      font-weight: 700;
      letter-spacing: 1px;
      display: flex;
      align-items: center;
      gap: 8px;
      box-shadow: 0 4px 15px rgba(220, 38, 38, 0.4);
      white-space: nowrap;
    }
    .page-title-badge i { font-size: 1rem; }

    .header-right { display: flex; align-items: center; gap: 12px; flex-shrink: 0; }
    .logout-btn {
      background: linear-gradient(135deg, var(--dark), var(--darker));
      color: white; border: none; padding: 10px 20px;
      border-radius: 10px; font-weight: 600;
      transition: 0.3s;
      display: flex; align-items: center; gap: 8px;
      text-decoration: none; white-space: nowrap;
      box-shadow: 0 4px 15px rgba(26, 26, 26, 0.4);
    }
    .logout-btn:hover { transform: translateY(-2px); color: white; background: var(--primary); box-shadow: 0 6px 20px rgba(220, 38, 38, 0.5); }

    /* ============ MAIN CONTENT ============ */
    .main-content {
      margin-left: var(--sidebar-width);
      padding: 25px;
      padding-top: calc(var(--header-height) + 25px);
      min-height: 100vh;
      transition: margin-left 0.3s ease;
    }
    .main-content.expanded { margin-left: 0; }

    /* ============ ESTADÍSTICAS ============ */
    .stats-horario {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
      gap: 15px;
      margin-bottom: 20px;
    }
    .stat-horario {
      background: var(--white);
      border-radius: 12px;
      padding: 15px 20px;
      display: flex; align-items: center; gap: 12px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.15);
      border-left: 4px solid var(--primary);
    }
    .stat-horario .icon {
      width: 45px; height: 45px; border-radius: 10px;
      display: flex; align-items: center; justify-content: center;
      font-size: 20px; color: white; flex-shrink: 0;
    }
    .stat-horario .icon.blue   { background: linear-gradient(135deg, #dc2626, #991b1b); }
    .stat-horario .icon.green  { background: linear-gradient(135deg, #16a34a, #15803d); }
    .stat-horario .icon.orange { background: linear-gradient(135deg, #f59e0b, #d97706); }
    .stat-horario .icon.purple { background: linear-gradient(135deg, #374151, #1f2937); }
    .stat-horario .num { font-size: 1.5rem; font-weight: 800; color: var(--darker); line-height: 1; }
    .stat-horario .lbl { font-size: 0.75rem; color: var(--gray); text-transform: uppercase; font-weight: 600; }

    /* ============ BARRA DE HERRAMIENTAS ============ */
    .toolbar {
      background: var(--white);
      padding: 15px 20px;
      border-radius: 12px;
      margin-bottom: 20px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.15);
      display: flex; flex-wrap: wrap; gap: 12px; align-items: center;
    }
    .toolbar select,
    .toolbar input {
      border: 2px solid #e5e5e5;
      border-radius: 8px;
      padding: 8px 12px;
      font-size: 0.9rem;
      transition: 0.3s;
    }
    .toolbar select:focus,
    .toolbar input:focus {
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.15);
      outline: none;
    }
    .btn-tool {
      border: none; padding: 9px 18px;
      border-radius: 8px; font-weight: 600;
      font-size: 0.88rem; cursor: pointer;
      display: inline-flex; align-items: center; gap: 6px;
      transition: 0.3s;
    }
    .btn-primary-tool { background: var(--primary); color: white; }
    .btn-primary-tool:hover { background: var(--secondary); }
    .btn-print { background: var(--success); color: white; }
    .btn-print:hover { background: #15803d; }

    /* ============ TABLA SEMANAL ============ */
    .tabla-semanal-wrapper {
      background: var(--white);
      border-radius: 15px;
      overflow: hidden;
      box-shadow: 0 8px 30px rgba(0,0,0,0.15);
    }
    .tabla-semanal {
      width: 100%;
      border-collapse: collapse;
      margin: 0;
    }
    .tabla-semanal thead th {
      background: linear-gradient(135deg, var(--darker), var(--dark));
      color: white;
      padding: 14px 12px;
      font-size: 0.85rem;
      font-weight: 700;
      text-transform: uppercase;
      text-align: center;
      border-right: 1px solid rgba(255,255,255,0.08);
      letter-spacing: 0.5px;
    }
    .tabla-semanal thead th:first-child {
      background: var(--darker);
      width: 130px;
    }
    .tabla-semanal thead th:last-child { border-right: none; }

    .tabla-semanal tbody td {
      border: 1px solid #e5e5e5;
      padding: 0;
      vertical-align: top;
      height: 80px;
    }

    /* Columna hora */
    .hora-cell {
      background: #fafafa;
      text-align: center;
      padding: 12px 8px;
      vertical-align: middle;
    }
    .hora-cell .hora-rango {
      font-weight: 800;
      font-size: 0.95rem;
      color: var(--darker);
      margin-bottom: 2px;
    }
    .hora-cell .hora-num {
      font-size: 0.75rem;
      color: var(--gray);
      font-weight: 600;
    }

    /* Recreo / almuerzo */
    .receso-cell {
      background: linear-gradient(135deg, #fffbeb, #fef3c7);
      text-align: center;
      vertical-align: middle;
      color: #92400e;
      font-weight: 700;
    }
    .receso-cell i {
      font-size: 1.8rem;
      display: block;
      margin-bottom: 5px;
      color: var(--warning);
    }
    .receso-cell small {
      font-size: 0.75rem;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    /* Celda de clase */
    .clase-celda {
      padding: 10px 12px;
      background: white;
      height: 100%;
      position: relative;
      transition: 0.2s;
      border-left: 4px solid var(--primary);
      cursor: pointer;
    }
    .clase-celda:hover {
      background: #fafafa;
      transform: scale(1.02);
      z-index: 5;
      box-shadow: 0 4px 15px rgba(0,0,0,0.15);
    }
    .clase-celda .clase-materia {
      font-weight: 700;
      font-size: 0.9rem;
      color: var(--darker);
      margin-bottom: 3px;
      line-height: 1.2;
    }
    .clase-celda .clase-profesor {
      font-size: 0.72rem;
      color: var(--gray);
      text-transform: uppercase;
      margin-bottom: 6px;
      line-height: 1.2;
      letter-spacing: 0.3px;
    }
    .clase-celda .clase-grado {
      display: inline-block;
      background: var(--primary);
      color: white;
      padding: 3px 10px;
      border-radius: 12px;
      font-size: 0.7rem;
      font-weight: 700;
      letter-spacing: 0.3px;
    }

    /* Estado EN VIVO */
    .clase-celda.en-vivo {
      border-left-color: var(--success);
      background: linear-gradient(135deg, #f0fdf4, #dcfce7);
      animation: pulse-envivo 2s infinite;
    }
    .clase-celda.en-vivo::before {
      content: 'EN VIVO';
      position: absolute;
      top: 6px; right: 6px;
      background: var(--success);
      color: white;
      font-size: 0.6rem;
      padding: 2px 8px;
      border-radius: 10px;
      font-weight: 800;
      letter-spacing: 0.5px;
    }
    @keyframes pulse-envivo {
      0%, 100% { box-shadow: 0 0 0 0 rgba(22, 163, 74, 0.4); }
      50% { box-shadow: 0 0 0 6px rgba(22, 163, 74, 0.1); }
    }

    /* Estado SIGUIENTE */
    .clase-celda.siguiente {
      border-left-color: var(--info);
      background: linear-gradient(135deg, #f0f9ff, #e0f2fe);
    }
    .clase-celda.siguiente::before {
      content: 'SIGUIENTE';
      position: absolute;
      top: 6px; right: 6px;
      background: var(--info);
      color: white;
      font-size: 0.6rem;
      padding: 2px 8px;
      border-radius: 10px;
      font-weight: 800;
      letter-spacing: 0.5px;
    }

    /* Estado FINALIZADA */
    .clase-celda.finalizada {
      opacity: 0.55;
      border-left-color: #9ca3af;
    }

    /* Celda vacía */
    .vacio-celda {
      background: #fafafa;
      height: 100%;
      display: flex; align-items: center; justify-content: center;
      color: #d1d5db;
      font-size: 1.2rem;
    }

    /* Alerta próxima clase */
    .alerta-proxima {
      background: linear-gradient(135deg, #fef2f2, #fee2e2);
      border-left: 5px solid var(--primary);
      border-radius: 12px;
      padding: 15px 20px;
      margin-bottom: 20px;
      display: flex; align-items: center; gap: 15px;
      box-shadow: 0 4px 15px rgba(220, 38, 38, 0.2);
    }
    .alerta-proxima i {
      font-size: 2rem; color: var(--primary);
    }
    .alerta-proxima .texto strong {
      display: block; color: var(--secondary);
      font-size: 1.05rem; margin-bottom: 2px;
    }
    .alerta-proxima .texto span {
      color: var(--secondary); font-size: 0.88rem;
    }

    /* Estado vacío */
    .estado-vacio {
      text-align: center;
      padding: 80px 30px;
      background: var(--white);
      border-radius: 15px;
    }
    .estado-vacio i {
      font-size: 80px;
      color: #d1d5db;
      margin-bottom: 20px;
    }

    /* ============ RESPONSIVE ============ */
    @media (max-width: 992px) {
      .tabla-semanal-wrapper { overflow-x: auto; }
      .tabla-semanal { min-width: 900px; }
    }

    @media (max-width: 768px) {
      .main-header { left: 0; }
      .main-content { margin-left: 0; padding: 15px; padding-top: calc(var(--header-height) + 15px); }
      .logout-btn span { display: none; }
      .page-title-badge { padding: 8px 14px; font-size: 0.9rem; letter-spacing: 0.5px; }
      .stats-horario { grid-template-columns: repeat(2, 1fr); }
      .stat-horario { padding: 10px 12px; }
      .stat-horario .num { font-size: 1.2rem; }
      .stat-horario .lbl { font-size: 0.65rem; }
    }
    @media (max-width: 576px) {
      .header-content { padding: 0 12px; gap: 8px; }
      .page-title-badge { padding: 6px 12px; font-size: 0.82rem; letter-spacing: 0.3px; }
    }
  </style>
</head>
<body>

  <!-- SIDEBAR -->
  <div class="sidebar" id="sidebar">
    <div class="sidebar-header">
      <div class="teacher-avatar"><i class="fas fa-chalkboard-teacher"></i></div>
      <div class="teacher-info">
        <h5><?php echo htmlspecialchars($profesor_nombre); ?></h5>
        <span class="badge">Profesor</span>
      </div>
    </div>
    <div class="sidebar-menu">
      <div class="nav-item"><a href="../dashboard.php" class="nav-link"><i class="fas fa-home"></i> <span>Panel Principal</span></a></div>
      <div class="nav-item"><a href="../perfil/perfil.php" class="nav-link"><i class="fas fa-user-circle"></i> <span>Mi Perfil</span></a></div>
      <div class="nav-item"><a href="../notas/index.php" class="nav-link"><i class="fas fa-edit"></i><span>Registrar Notas</span></a></div>
      <div class="nav-item"><a href="horario.php" class="nav-link active"><i class="fas fa-clock"></i><span>Mi Horario</span></a></div>
    </div>
  </div>

  <!-- HEADER -->
  <header class="main-header" id="mainHeader">
    <div class="header-content">
      <div class="header-left">
        <button class="menu-toggle" id="menuToggle" type="button" onclick="toggleSidebar()" title="Ocultar/Mostrar menú">
          <i class="fas fa-bars"></i>
        </button>
        <div class="page-title-badge">
          <i class="fas fa-clock"></i> MI HORARIO
        </div>
      </div>
      <div class="header-right">
        <a href="../../login/logout.php" class="logout-btn">
          <i class="fas fa-sign-out-alt"></i> <span>Salir</span>
        </a>
      </div>
    </div>
  </header>

  <!-- CONTENIDO -->
  <main class="main-content" id="mainContent">

    <?php if (count($horarios) > 0): ?>

      <!-- ESTADÍSTICAS -->
      <div class="stats-horario">
        <div class="stat-horario">
          <div class="icon blue"><i class="fas fa-clock"></i></div>
          <div>
            <div class="num"><?php echo $horas_semana; ?></div>
            <div class="lbl">Sesiones/semana</div>
          </div>
        </div>
        <div class="stat-horario">
          <div class="icon green"><i class="fas fa-book"></i></div>
          <div>
            <div class="num"><?php echo count($materias_unicas); ?></div>
            <div class="lbl">Materias</div>
          </div>
        </div>
        <div class="stat-horario">
          <div class="icon orange"><i class="fas fa-door-open"></i></div>
          <div>
            <div class="num"><?php echo count($aulas_unicas); ?></div>
            <div class="lbl">Aulas</div>
          </div>
        </div>
        <div class="stat-horario">
          <div class="icon purple"><i class="fas fa-fire"></i></div>
          <div>
            <div class="num"><?php echo $dia_mas_cargado; ?></div>
            <div class="lbl">Día más cargado</div>
          </div>
        </div>
      </div>

      <!-- BARRA DE HERRAMIENTAS -->
      <div class="toolbar">
        <div style="flex:1; min-width: 200px;">
          <input type="text" id="filtroBusqueda" placeholder="🔍 Buscar materia o aula..." class="form-control">
        </div>
        <select id="filtroMateria">
          <option value="">Todas las materias</option>
          <?php foreach ($materias_unicas as $mid => $mnom): ?>
            <option value="<?php echo htmlspecialchars($mnom); ?>"><?php echo htmlspecialchars($mnom); ?></option>
          <?php endforeach; ?>
        </select>
        <a href="imprimir_horario.php" target="_blank" class="btn-tool btn-print" style="text-decoration: none;">
          <i class="fas fa-print"></i> Imprimir
        </a>
      </div>

      <!-- ALERTA PRÓXIMA CLASE -->
      <?php
      $prox_clase = null;
      $prox_delta = null;
      if (isset($matriz[$hoy_nombre])) {
          foreach ($bloques as $bid => $b) {
              if ($b['tipo'] !== 'clase') continue;
              if (!isset($matriz[$hoy_nombre][$bid])) continue;
              if ($hora_actual < $b['inicio']) {
                  $prox_clase = $matriz[$hoy_nombre][$bid];
                  $prox_clase['hora_inicio_bloque'] = $b['inicio'];
                  $prox_clase['hora_fin_bloque'] = $b['fin'];
                  $t1 = strtotime($b['inicio']);
                  $t2 = strtotime($hora_actual);
                  $prox_delta = round(($t1 - $t2) / 60);
                  break;
              }
          }
      }
      if ($prox_clase):
      ?>
        <div class="alerta-proxima">
          <i class="fas fa-bell"></i>
          <div class="texto">
            <strong>Próxima clase: <?php echo htmlspecialchars($prox_clase['materia']); ?></strong>
            <span>
              <?php echo htmlspecialchars($prox_clase['hora_inicio_bloque']); ?> - <?php echo htmlspecialchars($prox_clase['hora_fin_bloque']); ?>
              · Aula <?php echo htmlspecialchars($prox_clase['aula'] ?? '—'); ?>
              · Faltan <b><?php echo $prox_delta; ?> min</b>
            </span>
          </div>
        </div>
      <?php endif; ?>

      <!-- TABLA SEMANAL -->
      <div class="tabla-semanal-wrapper">
        <table class="tabla-semanal">
          <thead>
            <tr>
              <th>Hora</th>
              <?php foreach ($dias_semana as $dia): ?>
                <th><?php echo htmlspecialchars($dia); ?></th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($bloques as $bid => $b): ?>
              <tr>
                <!-- Columna hora -->
                <td class="hora-cell">
                  <div class="hora-rango"><?php echo $b['inicio']; ?> - <?php echo $b['fin']; ?></div>
                  <div class="hora-num">
                    <?php if ($b['tipo'] === 'clase'): ?>
                      Hora <?php echo $b['numero']; ?>
                    <?php else: ?>
                      <?php echo ucfirst($bid); ?>
                    <?php endif; ?>
                  </div>
                </td>

                <?php foreach ($dias_semana as $dia): 
                  $celda = $matriz[$dia][$bid] ?? null;
                ?>
                  <?php if ($b['tipo'] === 'recreo' || $b['tipo'] === 'almuerzo'): ?>
                    <td class="receso-cell">
                      <i class="fas fa-<?php echo $b['tipo'] === 'recreo' ? 'mug-hot' : 'utensils'; ?>"></i>
                      <small><?php echo ucfirst($b['tipo']); ?></small>
                    </td>
                  <?php elseif ($celda): 
                    $estado = '';
                    if ($dia === $hoy_nombre) {
                        if ($hora_actual >= $b['inicio'] && $hora_actual <= $b['fin']) {
                            $estado = 'en-vivo';
                        } elseif ($hora_actual > $b['fin']) {
                            $estado = 'finalizada';
                        } elseif ($prox_clase && $prox_clase['id'] === $celda['id']) {
                            $estado = 'siguiente';
                        }
                    }
                    
                    $color = $colores_materia[$celda['materia_id']] ?? '#dc2626';
                  ?>
                    <td>
                      <div class="clase-celda <?php echo $estado; ?>" 
                           style="border-left-color: <?php echo $color; ?>;"
                           data-materia="<?php echo htmlspecialchars($celda['materia']); ?>"
                           data-aula="<?php echo htmlspecialchars($celda['aula'] ?? ''); ?>"
                           title="<?php echo htmlspecialchars($celda['materia'] . ' - ' . $celda['grado'] . ' ' . $celda['paralelo'] . ' - Aula ' . $celda['aula']); ?>">
                        <div class="clase-materia" style="color: <?php echo $color; ?>;">
                          <?php echo htmlspecialchars($celda['materia']); ?>
                        </div>
                        <div class="clase-profesor">
                          <?php echo htmlspecialchars($profesor_nombre); ?>
                        </div>
                        <span class="clase-grado" style="background: <?php echo $color; ?>;">
                          <?php 
                            $gs = trim(($celda['grado'] ?? '') . ' ' . ($celda['paralelo'] ?? ''));
                            echo htmlspecialchars($gs ?: 'Sin asignar');
                          ?>
                        </span>
                      </div>
                    </td>
                  <?php else: ?>
                    <td><div class="vacio-celda"><i class="fas fa-minus"></i></div></td>
                  <?php endif; ?>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

    <?php else: ?>
      <div class="estado-vacio">
        <i class="fas fa-calendar-times d-block"></i>
        <h4 class="text-secondary">Sin Horarios Asignados</h4>
        <p class="text-muted">No se encontraron horarios registrados para tu perfil docente.</p>
      </div>
    <?php endif; ?>

  </main>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  <script>
  function toggleSidebar() {
    var sidebar = document.getElementById('sidebar');
    var mainHeader = document.getElementById('mainHeader');
    var mainContent = document.getElementById('mainContent');
    if (!sidebar) return;

    sidebar.classList.toggle('collapsed');
    var isCollapsed = sidebar.classList.contains('collapsed');

    if (isCollapsed) {
      if (mainHeader) mainHeader.classList.add('expanded');
      if (mainContent) mainContent.classList.add('expanded');
    } else {
      if (mainHeader) mainHeader.classList.remove('expanded');
      if (mainContent) mainContent.classList.remove('expanded');
    }
  }

  (function() {
    var sidebar = document.getElementById('sidebar');
    var mainHeader = document.getElementById('mainHeader');
    var mainContent = document.getElementById('mainContent');

    if (window.innerWidth < 768) {
      sidebar.classList.add('collapsed');
      mainHeader.classList.add('expanded');
      mainContent.classList.add('expanded');
    }

    window.addEventListener('resize', function() {
      if (window.innerWidth < 768) {
        sidebar.classList.add('collapsed');
        mainHeader.classList.add('expanded');
        mainContent.classList.add('expanded');
      } else {
        sidebar.classList.remove('collapsed');
        mainHeader.classList.remove('expanded');
        mainContent.classList.remove('expanded');
      }
    });

    document.querySelectorAll('.sidebar .nav-link').forEach(function(link) {
      link.addEventListener('click', function() {
        if (window.innerWidth < 768) {
          sidebar.classList.add('collapsed');
          mainHeader.classList.add('expanded');
          mainContent.classList.add('expanded');
        }
      });
    });
  })();

  document.addEventListener('DOMContentLoaded', function () {
    const inputBusqueda = document.getElementById('filtroBusqueda');
    const selectMateria = document.getElementById('filtroMateria');
    const celdas = document.querySelectorAll('.clase-celda');

    function filtrar() {
      const texto = (inputBusqueda?.value || '').toLowerCase();
      const mat = selectMateria?.value || '';

      celdas.forEach(celda => {
        const materia = (celda.getAttribute('data-materia') || '').toLowerCase();
        const aula = (celda.getAttribute('data-aula') || '').toLowerCase();
        const coincideTexto = !texto || materia.includes(texto) || aula.includes(texto);
        const coincideMateria = !mat || celda.getAttribute('data-materia') === mat;

        if (coincideTexto && coincideMateria) {
          celda.style.opacity = '1';
          celda.style.pointerEvents = 'auto';
        } else {
          celda.style.opacity = '0.2';
          celda.style.pointerEvents = 'none';
        }
      });
    }

    if (inputBusqueda) inputBusqueda.addEventListener('input', filtrar);
    if (selectMateria) selectMateria.addEventListener('change', filtrar);
  });
  </script>
</body>
</html>
<?php if (isset($conn)) mysqli_close($conn); ?>