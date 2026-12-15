<?php
session_start();

// 🆕 Configurar zona horaria de Perú
date_default_timezone_set('America/Lima');

// 1. SEGURIDAD
if (!isset($_SESSION['rol']) || strtolower($_SESSION['rol']) !== 'profesor') {
    header("Location: ../login/login.php");
    exit();
}

$profesor_id = $_SESSION['id'] ?? 0;
$profesor_nombre = $_SESSION['nombre_completo'] ?? $_SESSION['usuario'] ?? 'Docente';

if ($profesor_id == 0) {
    header("Location: ../login/login.php");
    exit();
}

$materias_count = 0;
$estudiantes_count = 0;
$asistencias_hoy_count = 0;
$materias_asignadas = [];
$proximas_clases = [];

// 2. CONEXIÓN A BASE DE DATOS
$configFile = __DIR__ . '/../config/db.php';
if (file_exists($configFile)) {
    include $configFile;

    if (isset($conn)) {
        if (!isset($_SESSION['nombre_completo'])) {
            $stmt = mysqli_prepare($conn, "SELECT nombres, apellidos FROM profesores WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "i", $profesor_id);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($row = mysqli_fetch_assoc($res)) {
                $profesor_nombre = $row['nombres'] . ' ' . $row['apellidos'];
                $_SESSION['nombre_completo'] = $profesor_nombre;
            }
            mysqli_stmt_close($stmt);
        }

        $sql_materias = "SELECT COUNT(*) FROM profesor_materia WHERE profesor_id = ?";
        $stmt = mysqli_prepare($conn, $sql_materias);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $profesor_id);
            mysqli_stmt_execute($stmt);
            $materias_count = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
            mysqli_stmt_close($stmt);
        }

        $sql_lista = "
            SELECT m.id, m.nombre, pm.grado, pm.paralelo, pm.anio_escolar
            FROM materias m
            INNER JOIN profesor_materia pm ON m.id = pm.materia_id
            WHERE pm.profesor_id = ? AND pm.activo = 1
            ORDER BY pm.grado, pm.paralelo, m.nombre
        ";
        $stmt = mysqli_prepare($conn, $sql_lista);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $profesor_id);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($row = mysqli_fetch_assoc($res)) {
                $materias_asignadas[] = $row;
            }
            mysqli_stmt_close($stmt);
        }

        $sql_est = "SELECT COUNT(DISTINCT n.estudiante_id) FROM notas n
                    INNER JOIN profesor_materia pm ON n.materia_id = pm.materia_id 
                    WHERE pm.profesor_id = ?";
        $stmt = mysqli_prepare($conn, $sql_est);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $profesor_id);
            mysqli_stmt_execute($stmt);
            $estudiantes_count = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
            mysqli_stmt_close($stmt);
        }

        $sql_asist = "SELECT COUNT(DISTINCT id) FROM asistencias 
                      WHERE profesor_id = ? AND fecha = CURDATE() AND estado = 'Presente'";
        $stmt = mysqli_prepare($conn, $sql_asist);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $profesor_id);
            mysqli_stmt_execute($stmt);
            $asistencias_hoy_count = mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
            mysqli_stmt_close($stmt);
        }

        $dias_esp = [
            'Monday'    => 'Lunes',
            'Tuesday'   => 'Martes',
            'Wednesday' => 'Miércoles',
            'Thursday'  => 'Jueves',
            'Friday'    => 'Viernes',
            'Saturday'  => 'Sábado',
            'Sunday'    => 'Domingo'
        ];
        $dia_actual  = $dias_esp[date('l')];
        
        $sql_horario = "
            SELECT h.hora_id, h.hora_inicio, h.hora_fin, h.aula, m.nombre AS materia
            FROM horarios h
            INNER JOIN materias m ON h.materia_id = m.id
            WHERE h.profesor_id = ? AND h.dia = ?
            ORDER BY h.hora_id ASC
        ";
        $stmt = mysqli_prepare($conn, $sql_horario);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "is", $profesor_id, $dia_actual);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($row = mysqli_fetch_assoc($res)) {
                $proximas_clases[] = $row;
            }
            mysqli_stmt_close($stmt);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Panel del Docente - Colegio Ciencias</title>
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

    /* Sidebar */
    .sidebar {
      width: var(--sidebar-width);
      background: linear-gradient(180deg, var(--dark) 0%, var(--darker) 100%);
      color: white;
      position: fixed;
      top: 0; bottom: 0; left: 0;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      padding-top: var(--header-height);
      z-index: 1000;
      box-shadow: 4px 0 20px rgba(0, 0, 0, 0.5);
      transform: translateX(0);
    }

    .sidebar.collapsed { transform: translateX(-100%); }

    .sidebar-header {
      padding: 30px 25px;
      text-align: center;
      border-bottom: 1px solid rgba(255, 255, 255, 0.1);
      background: rgba(255, 255, 255, 0.03);
    }

    .teacher-avatar {
      width: 80px; height: 80px;
      background: linear-gradient(135deg, var(--primary), var(--secondary));
      border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      margin: 0 auto 15px;
      box-shadow: 0 8px 25px rgba(220, 38, 38, 0.4);
      border: 3px solid rgba(255, 255, 255, 0.15);
    }

    .teacher-avatar i { font-size: 32px; color: white; }
    .teacher-info h5 { font-weight: 600; margin-bottom: 5px; color: white; font-size: 16px; }
    .teacher-info .badge { background: var(--primary); font-size: 12px; padding: 4px 12px; border-radius: 20px; }

    .sidebar-menu { padding: 20px 0; }
    .nav-item { margin: 5px 15px; }

    .nav-link {
      color: rgba(255, 255, 255, 0.7);
      padding: 15px 20px;
      border-radius: 12px;
      transition: all 0.3s ease;
      display: flex; align-items: center; gap: 12px;
      font-weight: 500; position: relative; overflow: hidden;
      text-decoration: none;
    }

    .nav-link::before {
      content: ''; position: absolute; left: 0; top: 0; height: 100%; width: 4px;
      background: var(--primary); transform: scaleY(0); transition: transform 0.3s ease;
    }

    .nav-link:hover, .nav-link.active {
      background: rgba(220, 38, 38, 0.15); color: white; transform: translateX(5px);
    }
    .nav-link:hover::before, .nav-link.active::before { transform: scaleY(1); }
    .nav-link i { font-size: 18px; width: 24px; text-align: center; }

    /* Header */
    .main-header {
      background: rgba(245, 245, 245, 0.98);
      backdrop-filter: blur(20px);
      height: var(--header-height);
      position: fixed; top: 0; right: 0; left: var(--sidebar-width);
      z-index: 999;
      box-shadow: 0 2px 20px rgba(0, 0, 0, 0.15);
      transition: all 0.3s ease;
    }
    .main-header.expanded { left: 0; }

    .header-content {
      padding: 0 25px; height: 100%;
      display: flex; align-items: center; justify-content: space-between;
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
      background: var(--primary); border: none; width: 45px; height: 45px;
      border-radius: 12px; color: white;
      display: flex; align-items: center; justify-content: center;
      transition: all 0.3s ease; box-shadow: 0 4px 15px rgba(220, 38, 38, 0.4);
      cursor: pointer; flex-shrink: 0;
    }
    .menu-toggle:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(220, 38, 38, 0.5); background: var(--secondary); }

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
      overflow: hidden;
      text-overflow: ellipsis;
      max-width: 100%;
    }
    .page-title-badge i { font-size: 1rem; flex-shrink: 0; }

    .header-right { display: flex; align-items: center; gap: 12px; flex-shrink: 0; }
    .logout-btn {
      background: linear-gradient(135deg, var(--dark), var(--darker));
      color: white; border: none; padding: 10px 20px;
      border-radius: 10px; font-weight: 600;
      transition: all 0.3s ease;
      display: flex; align-items: center; gap: 8px;
      box-shadow: 0 4px 15px rgba(26, 26, 26, 0.4); text-decoration: none;
      white-space: nowrap;
    }
    .logout-btn:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(26, 26, 26, 0.5); color: white; background: var(--primary); }

    /* Main content */
    .main-content {
      margin-left: var(--sidebar-width); padding: 30px; min-height: 100vh;
      transition: all 0.3s ease; padding-top: calc(var(--header-height) + 30px);
    }
    .main-content.expanded { margin-left: 0; }

    /* Tarjetas de acceso rápido */
    .quick-access-grid {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
      gap: 25px; margin-bottom: 40px;
    }
    .quick-access-card {
      background: var(--white); backdrop-filter: blur(20px);
      border-radius: 20px; padding: 30px; text-decoration: none; color: inherit;
      transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
      border: 1px solid rgba(0, 0, 0, 0.05); box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
      position: relative; overflow: hidden;
    }
    .quick-access-card::before {
      content: ''; position: absolute; top: 0; left: -100%; width: 100%; height: 100%;
      background: linear-gradient(90deg, transparent, rgba(220, 38, 38, 0.08), transparent);
      transition: left 0.6s ease;
    }
    .quick-access-card:hover { transform: translateY(-10px) scale(1.02); box-shadow: 0 20px 40px rgba(0, 0, 0, 0.25); }
    .quick-access-card:hover::before { left: 100%; }

    .card-icon {
      width: 70px; height: 70px; border-radius: 18px;
      display: flex; align-items: center; justify-content: center;
      margin-bottom: 20px; font-size: 28px; box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
    }
    .card-icon.materias    { background: linear-gradient(135deg, #dc2626, #7f1d1d); color: white; }
    .card-icon.notas       { background: linear-gradient(135deg, #ef4444, #b91c1c); color: white; }
    .card-icon.asistencias { background: linear-gradient(135deg, #f59e0b, #d97706); color: white; }
    .card-icon.archivos    { background: linear-gradient(135deg, #4b5563, #374151); color: white; }
    .card-icon.horarios    { background: linear-gradient(135deg, #374151, #1f2937); color: white; }
    .card-icon.classroom   { background: linear-gradient(135deg, #16a34a, #15803d); color: white; }
    .card-icon.perfil      { background: linear-gradient(135deg, #dc2626, #991b1b); color: white; }

    .card-title { font-size: 1.3rem; font-weight: 600; margin-bottom: 10px; color: var(--darker); }
    .card-description { color: var(--gray); font-size: 0.95rem; line-height: 1.5; }

    /* Stats */
    .stats-grid {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 20px; margin-bottom: 40px;
    }
    .stat-card {
      background: var(--white); border-radius: 15px; padding: 25px;
      text-align: center; box-shadow: 0 5px 15px rgba(0, 0, 0, 0.15);
      border: 1px solid rgba(0, 0, 0, 0.05); transition: all 0.3s ease;
    }
    .stat-card:hover { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2); }
    .stat-number { font-size: 2.5rem; font-weight: 700; margin-bottom: 5px; }
    .stat-number.primary { color: var(--primary); }
    .stat-number.success { color: var(--success); }
    .stat-number.warning { color: var(--warning); }
    .stat-number.info    { color: var(--darker); }
    .stat-label { color: var(--gray); font-size: 0.9rem; font-weight: 500; }

    /* Secciones */
    .materias-section, .clases-section {
      background: var(--white); backdrop-filter: blur(20px);
      border-radius: 20px; padding: 25px; box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
      border: 1px solid rgba(0, 0, 0, 0.05); margin-bottom: 30px;
    }
    .section-title {
      font-size: 1.3rem; font-weight: 600; color: var(--darker);
      margin-bottom: 20px; display: flex; align-items: center; gap: 10px;
    }
    .section-title i { color: var(--primary); }
    .materias-grid {
      display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 15px;
    }
    .materia-card {
      background: var(--light); border-radius: 12px; padding: 20px;
      border-left: 4px solid var(--primary); transition: all 0.3s ease;
    }
    .materia-card:hover { transform: translateY(-3px); box-shadow: 0 5px 15px rgba(0, 0, 0, 0.15); }
    .materia-nombre { font-weight: 600; color: var(--darker); margin-bottom: 5px; }
    .materia-nombre i { color: var(--primary); }
    .materia-grado { color: var(--gray); font-size: 0.9rem; }

    /* Clases */
    .clase-item {
      display: flex; justify-content: space-between; align-items: center; padding: 15px;
      background: var(--light); border-radius: 10px; margin-bottom: 10px;
      border-left: 4px solid var(--primary);
      transition: all 0.3s ease;
    }
    
    .clase-item.clase-pendiente {
      border-left-color: var(--warning);
      background: #fffbeb;
    }
    
    .clase-item.clase-en_curso {
      border-left-color: var(--success);
      background: #f0fdf4;
      box-shadow: 0 0 15px rgba(22, 163, 74, 0.2);
      animation: pulse-glow 2s infinite;
    }
    @keyframes pulse-glow {
      0%, 100% { box-shadow: 0 0 15px rgba(22, 163, 74, 0.2); }
      50% { box-shadow: 0 0 25px rgba(22, 163, 74, 0.4); }
    }
    
    .clase-item.clase-finalizada {
      opacity: 0.5;
      border-left-color: var(--gray);
    }
    
    .clase-hora {
      padding: 5px 12px; border-radius: 20px;
      font-size: 0.8rem; font-weight: 600;
      color: white;
    }
    .clase-hora-pendiente  { background: var(--warning); }
    .clase-hora-en_curso   { background: var(--success); }
    .clase-hora-finalizada { background: var(--gray); }

    /* Responsive */
    @media (max-width: 1200px) {
      .quick-access-grid { grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
    }
    @media (max-width: 768px) {
      .main-header { left: 0; }
      .main-content { margin-left: 0; padding: 20px; padding-top: calc(var(--header-height) + 20px); }
      .quick-access-grid { grid-template-columns: 1fr; gap: 20px; }
      .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 15px; }
      .stat-card { padding: 20px 15px; }
      .stat-number { font-size: 2rem; }
      .materias-grid { grid-template-columns: 1fr; }
      .page-title-badge { padding: 8px 14px; font-size: 0.9rem; letter-spacing: 0.5px; }
      .logout-btn span { display: none; }
    }
    @media (max-width: 576px) {
      .stats-grid { grid-template-columns: 1fr; }
      .header-content { padding: 0 12px; gap: 8px; }
      .page-title-badge { padding: 6px 12px; font-size: 0.8rem; letter-spacing: 0.3px; }
    }

    /* Animaciones */
    @keyframes fadeInUp {
      from { opacity: 0; transform: translateY(30px); }
      to { opacity: 1; transform: translateY(0); }
    }
    .animate-fade-in { animation: fadeInUp 0.6s ease-out; }
    .delay-1 { animation-delay: 0.1s; }
    .delay-2 { animation-delay: 0.2s; }
    .delay-3 { animation-delay: 0.3s; }
    .delay-4 { animation-delay: 0.4s; }
    .delay-5 { animation-delay: 0.5s; }
  </style>
</head>
<body>
  <div class="sidebar" id="sidebar">
    <div class="sidebar-header">
      <div class="teacher-avatar">
        <i class="fas fa-chalkboard-teacher"></i>
      </div>
      <div class="teacher-info">
        <h5><?php echo htmlspecialchars($profesor_nombre); ?></h5>
        <span class="badge">Profesor</span>
      </div>
    </div>
    
    <div class="sidebar-menu">
      <div class="nav-item"><a href="dashboard.php" class="nav-link active"><i class="fas fa-home"></i><span>Panel Principal</span></a></div>
      <div class="nav-item"><a href="perfil/perfil.php" class="nav-link"><i class="fas fa-user-circle"></i><span>Mi Perfil</span></a></div>
      <div class="nav-item"><a href="notas/index.php" class="nav-link"><i class="fas fa-edit"></i><span>Registrar Notas</span></a></div>
      <div class="nav-item"><a href="horarios/horario.php" class="nav-link"><i class="fas fa-clock"></i><span>Mi Horario</span></a></div>
    </div>
  </div>

  <header class="main-header" id="mainHeader">
    <div class="header-content">
      <div class="header-left">
        <button class="menu-toggle" id="menuToggle" type="button" onclick="toggleSidebar()" title="Ocultar/Mostrar menú">
          <i class="fas fa-bars"></i>
        </button>
        <div class="page-title-badge">
          <i class="fas fa-home"></i> ¡BIENVENIDO, <?php echo htmlspecialchars(strtoupper($profesor_nombre)); ?>!
        </div>
      </div>
      <div class="header-right">
        <a href="../login/logout.php" class="logout-btn">
          <i class="fas fa-sign-out-alt"></i> <span>Salir</span>
        </a>
      </div>
    </div>
  </header>

  <main class="main-content" id="mainContent">

    <div class="quick-access-grid">
      <a href="perfil/perfil.php" class="quick-access-card animate-fade-in">
        <div class="card-icon perfil"><i class="fas fa-user-circle"></i></div>
        <h3 class="card-title">Mi Perfil</h3>
        <p class="card-description">Consulta y actualiza tu información personal y credencial digital</p>
      </a>
      
      <a href="notas/index.php" class="quick-access-card animate-fade-in delay-2">
        <div class="card-icon notas"><i class="fas fa-edit"></i></div>
        <h3 class="card-title">Registrar Notas</h3>
        <p class="card-description">Ingresa y actualiza las calificaciones de tus estudiantes</p>
      </a>

      <a href="horarios/horario.php" class="quick-access-card animate-fade-in delay-1">
        <div class="card-icon horarios"><i class="fas fa-clock"></i></div>
        <h3 class="card-title">Mi Horario</h3>
        <p class="card-description">Consulta tu horario de clases y actividades</p>
      </a>
    </div>

    <div class="row">
      <div class="col-lg-8">
        <div class="materias-section">
          <h3 class="section-title"><i class="fas fa-list"></i> Mis Materias Asignadas</h3>
          <?php if (count($materias_asignadas) > 0): ?>
            <div class="materias-grid">
              <?php foreach ($materias_asignadas as $materia): ?>
                <div class="materia-card">
                  <div class="materia-nombre">
                    <i class="fas fa-book me-2"></i>
                    <?php echo htmlspecialchars($materia['nombre']); ?>
                  </div>
                  <div class="materia-grado">
                    <i class="fas fa-users me-1"></i>
                    <?php echo htmlspecialchars($materia['grado'] . ' ' . $materia['paralelo']); ?>
                    · <?php echo htmlspecialchars($materia['anio_escolar']); ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="text-center text-muted py-4">
              <i class="fas fa-book fa-3x mb-3"></i>
              <p>No tienes materias asignadas actualmente.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="clases-section">
          <h3 class="section-title"><i class="fas fa-clock"></i> Próximas Clases Hoy</h3>
          <?php if (count($proximas_clases) > 0): ?>
            <?php 
            $ahora = date('H:i');
            foreach ($proximas_clases as $clase): 
                $hi = $clase['hora_inicio'] ? substr($clase['hora_inicio'], 0, 5) : null;
                $hf = $clase['hora_fin']    ? substr($clase['hora_fin'], 0, 5)    : null;
                
                $estado_clase = 'pendiente';
                if ($hi && $hf) {
                    if ($ahora >= $hi && $ahora <= $hf) {
                        $estado_clase = 'en_curso';
                    } elseif ($ahora > $hf) {
                        $estado_clase = 'finalizada';
                    }
                }
            ?>
              <div class="clase-item clase-<?php echo $estado_clase; ?>">
                <div class="clase-info">
                  <div class="clase-materia">
                    <?php echo htmlspecialchars($clase['materia']); ?>
                    
                    <?php if ($estado_clase === 'en_curso'): ?>
                      <span class="badge bg-success ms-2">
                        <i class="fas fa-circle-play"></i> En curso
                      </span>
                    <?php elseif ($estado_clase === 'finalizada'): ?>
                      <span class="badge bg-secondary ms-2">Finalizada</span>
                    <?php else: ?>
                      <span class="badge bg-warning text-dark ms-2">
                        <i class="fas fa-hourglass-half"></i> Pendiente
                      </span>
                    <?php endif; ?>
                  </div>
                  <div class="clase-detalles">
                    <i class="fas fa-clock me-1"></i>
                    <?php if ($hi && $hf): ?>
                      <?php echo htmlspecialchars($hi); ?> - <?php echo htmlspecialchars($hf); ?>
                    <?php else: ?>
                      Hora <?php echo htmlspecialchars($clase['hora_id']); ?>
                    <?php endif; ?>
                    &nbsp;·&nbsp;
                    <i class="fas fa-door-open me-1"></i>
                    Aula: <?php echo htmlspecialchars($clase['aula'] ?? 'Sin asignar'); ?>
                  </div>
                </div>
                <div class="clase-hora clase-hora-<?php echo $estado_clase; ?>">
                  Hora <?php echo htmlspecialchars($clase['hora_id']); ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="text-center text-muted py-4">
              <i class="fas fa-calendar fa-3x mb-3"></i>
              <p>No hay clases programadas para hoy.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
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

  document.querySelectorAll('.quick-access-card').forEach(function(card) {
    card.addEventListener('mouseenter', function() {
      this.style.transform = 'translateY(-10px) scale(1.02)';
    });
    card.addEventListener('mouseleave', function() {
      this.style.transform = 'translateY(0) scale(1)';
    });
  });
  </script>
</body>
</html>