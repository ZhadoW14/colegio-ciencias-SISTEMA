<?php
// 1. GESTIÓN DE SESIÓN
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['rol']) || strtolower($_SESSION['rol']) !== 'profesor') {
    header("Location: ../../login/login.php");
    exit();
}

$profesor_id = $_SESSION['id'] ?? 0;

// 2. CONEXIÓN A BASE DE DATOS
$configFile = __DIR__ . '/../../config/db.php';
if (file_exists($configFile)) {
    include_once $configFile;
} else {
    $conn = mysqli_connect("localhost", "root", "", "colegio_db");
    if (!$conn) { die("Error de conexión: " . mysqli_connect_error()); }
}

// 3. BUSCAR LA LIBRERÍA QR
$libPaths = [
    'phpqrcode/qrlib.php',
    '../archivos/phpqrcode/qrlib.php',
    '../../admin/asistencia_qr/phpqrcode/qrlib.php',
    '../../libs/phpqrcode/qrlib.php'
];

$libFound = false;
foreach ($libPaths as $path) {
    if (file_exists($path)) {
        require_once $path;
        $libFound = true;
        break;
    }
}

// ================================================================
// 4. ACTUALIZAR INFORMACIÓN PERSONAL (POST)
// ================================================================
$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'actualizar_perfil') {
    $nombres   = trim($_POST['nombres'] ?? '');
    $apellidos = trim($_POST['apellidos'] ?? '');
    $correo    = trim($_POST['correo'] ?? '');
    $telefono  = trim($_POST['telefono'] ?? '');
    $cedula    = trim($_POST['cedula'] ?? '');

    if (empty($nombres) || empty($apellidos)) {
        $mensaje = "⚠️ El nombre y los apellidos son obligatorios.";
        $tipo_mensaje = "warning";
    } elseif (!empty($correo) && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $mensaje = "⚠️ El correo no es válido.";
        $tipo_mensaje = "warning";
    } else {
        $cedula_duplicada = false;
        if (!empty($cedula)) {
            $stmt_check = $conn->prepare("SELECT id FROM profesores WHERE cedula = ? AND id != ?");
            $stmt_check->bind_param("si", $cedula, $profesor_id);
            $stmt_check->execute();
            $stmt_check->store_result();
            $cedula_duplicada = $stmt_check->num_rows > 0;
            $stmt_check->close();
        }

        if ($cedula_duplicada) {
            $mensaje = "⚠️ La cédula ya está registrada por otro docente.";
            $tipo_mensaje = "warning";
        } else {
            $stmt = $conn->prepare("
                UPDATE profesores 
                SET nombres = ?, apellidos = ?, cedula = ?, correo = ?, telefono = ?, fecha_modificacion = NOW()
                WHERE id = ?
            ");
            $stmt->bind_param("sssssi", $nombres, $apellidos, $cedula, $correo, $telefono, $profesor_id);

            if ($stmt->execute()) {
                $mensaje = "✅ Información actualizada correctamente.";
                $tipo_mensaje = "success";
                $_SESSION['nombre_completo'] = $nombres . ' ' . $apellidos;
                $stmt->close();

                $stmt_refresh = $conn->prepare("SELECT * FROM profesores WHERE id = ?");
                $stmt_refresh->bind_param("i", $profesor_id);
                $stmt_refresh->execute();
                $profesor = $stmt_refresh->get_result()->fetch_assoc();
                $stmt_refresh->close();
            } else {
                $mensaje = "❌ Error al actualizar: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    }
}

// ================================================================
// 5. OBTENER DATOS DEL PROFESOR
// ================================================================
$stmt = $conn->prepare("SELECT * FROM profesores WHERE id = ?");
$stmt->bind_param("i", $profesor_id);
$stmt->execute();
$profesor = $stmt->get_result()->fetch_assoc();

if (!$profesor) { die("Error: Profesor no encontrado."); }

$profesor_nombre = ($profesor['nombres'] ?? '') . ' ' . ($profesor['apellidos'] ?? '');
if (trim($profesor_nombre) == '') {
    $profesor_nombre = $_SESSION['usuario'] ?? 'Docente';
}

// ================================================================
// 6. ESTADÍSTICAS
// ================================================================
$stmt_materias = $conn->prepare("SELECT COUNT(*) AS total FROM profesor_materia WHERE profesor_id = ? AND activo = 1");
$stmt_materias->bind_param("i", $profesor_id);
$stmt_materias->execute();
$total_materias = $stmt_materias->get_result()->fetch_assoc()['total'];

$stmt_alumnos = $conn->prepare("
    SELECT COUNT(DISTINCT e.id) AS total
    FROM estudiantes e
    INNER JOIN profesor_materia pm ON e.grado = pm.grado AND e.paralelo = pm.paralelo
    WHERE pm.profesor_id = ? AND pm.activo = 1 AND (e.estado = 'activo' OR e.estado IS NULL)
");
$stmt_alumnos->bind_param("i", $profesor_id);
$stmt_alumnos->execute();
$total_estudiantes = $stmt_alumnos->get_result()->fetch_assoc()['total'];

$stmt_files = $conn->prepare("SELECT COUNT(*) AS total FROM archivos WHERE profesor_id = ?");
$stmt_files->bind_param("i", $profesor_id);
$stmt_files->execute();
$total_archivos = $stmt_files->get_result()->fetch_assoc()['total'];

// ================================================================
// 7. GENERACIÓN DE QR
// ================================================================
$qrData = ['id' => $profesor['id'], 'tipo' => 'profesor', 'nombre' => $profesor_nombre];
$qrContent = json_encode($qrData);

$qrDir = 'qr/';
if (!is_dir($qrDir)) mkdir($qrDir, 0777, true);

$sanitizedName = preg_replace('/[^a-zA-Z0-9]/', '_', strtolower($profesor_nombre));
$qrFilename = "docente_" . $sanitizedName . "_" . $profesor_id . ".png";
$qrPath = $qrDir . $qrFilename;

$qrGenerated = false;

if ($libFound) {
    if (!file_exists($qrPath)) {
        QRcode::png($qrContent, $qrPath, QR_ECLEVEL_H, 8, 2);
        $logoPath = "image_b24823.jpg";
        if (!file_exists($logoPath)) $logoPath = "../../assets/images/logo-colegio.png"; 

        if (file_exists($logoPath)) {
            $QR = imagecreatefrompng($qrPath);
            $ext = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
            $logo = null;
            if ($ext == 'png') $logo = imagecreatefrompng($logoPath);
            elseif ($ext == 'jpg' || $ext == 'jpeg') $logo = imagecreatefromjpeg($logoPath);
            
            if ($QR && $logo) {
                $QR_width = imagesx($QR); $QR_height = imagesy($QR);
                $logo_width = imagesx($logo); $logo_height = imagesy($logo);
                $logo_qr_width = $QR_width / 5;
                $scale = $logo_width / $logo_qr_width;
                $logo_qr_height = $logo_height / $scale;
                $from_width = ($QR_width - $logo_qr_width) / 2;
                $from_height = ($QR_height - $logo_qr_height) / 2;
                imagecopyresampled($QR, $logo, $from_width, $from_height, 0, 0, $logo_qr_width, $logo_qr_height, $logo_width, $logo_height);
                imagepng($QR, $qrPath);
                imagedestroy($QR); imagedestroy($logo);
            }
        }
    }
    if (file_exists($qrPath)) $qrGenerated = true;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Mi Perfil Docente - Colegio Ciencias</title>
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
      transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      padding-top: var(--header-height);
      z-index: 1000;
      box-shadow: 4px 0 20px rgba(0, 0, 0, 0.5);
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

    /* ============ HEADER SUPERIOR ============ */
    .main-header {
      background: rgba(245, 245, 245, 0.98);
      backdrop-filter: blur(20px);
      height: var(--header-height);
      position: fixed; top: 0; right: 0; left: var(--sidebar-width);
      z-index: 999;
      box-shadow: 0 2px 20px rgba(0, 0, 0, 0.15);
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
      transition: all 0.3s ease;
      box-shadow: 0 4px 15px rgba(220, 38, 38, 0.4);
      cursor: pointer;
      flex-shrink: 0;
    }
    .menu-toggle:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(220, 38, 38, 0.5); background: var(--secondary); }

    /* ============ TÍTULO "PERFIL" A LADO DEL BOTÓN ============ */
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
      transition: all 0.3s ease;
      display: flex; align-items: center; gap: 8px;
      box-shadow: 0 4px 15px rgba(26, 26, 26, 0.4);
      text-decoration: none; white-space: nowrap;
    }
    .logout-btn:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(26, 26, 26, 0.5); color: white; background: var(--primary); }

    /* ============ CONTENIDO PRINCIPAL ============ */
    .main-content {
      margin-left: var(--sidebar-width);
      padding: 30px;
      min-height: 100vh;
      transition: margin-left 0.3s ease;
      padding-top: calc(var(--header-height) + 30px);
    }
    .main-content.expanded { margin-left: 0; }

    /* ============ STATS ============ */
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
    .stat-label { color: var(--gray); font-size: 0.9rem; font-weight: 500; }

    /* ============ INFO CARDS ============ */
    .content-grid {
      display: grid; grid-template-columns: 2fr 1fr; gap: 25px; margin-bottom: 30px;
    }
    .info-card {
      background: var(--white); backdrop-filter: blur(20px);
      border-radius: 20px; padding: 25px;
      box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
      border: 1px solid rgba(0, 0, 0, 0.05);
    }
    .info-card h4 {
      color: var(--darker); font-weight: 700; font-size: 1.15rem;
      display: flex; align-items: center; gap: 10px;
    }
    .info-card h4 i { color: var(--primary); }

    /* ============ FORM ============ */
    .form-label { font-weight: 600; color: #374151; font-size: 0.88rem; margin-bottom: 6px; }
    .form-control {
      border: 2px solid #e5e5e5; border-radius: 10px;
      padding: 10px 12px; font-size: 0.92rem; transition: 0.3s;
    }
    .form-control:focus {
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.15);
    }
    .input-group-text {
      background: var(--light); border: 2px solid #e5e5e5;
      border-right: none; color: var(--primary);
      border-radius: 10px 0 0 10px;
    }
    .input-group .form-control { border-left: none; border-radius: 0 10px 10px 0; }

    .btn-save {
      background: linear-gradient(135deg, var(--primary), var(--secondary));
      color: white; border: none; padding: 10px 22px;
      border-radius: 10px; font-weight: 600;
      transition: all 0.3s ease;
      display: inline-flex; align-items: center; gap: 8px;
      box-shadow: 0 4px 15px rgba(220, 38, 38, 0.4);
    }
    .btn-save:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(220, 38, 38, 0.5); color: white; }
    .btn-cancel {
      background: var(--light); color: #374151;
      border: 2px solid #e5e5e5; padding: 10px 22px;
      border-radius: 10px; font-weight: 600;
      transition: all 0.3s ease;
      display: inline-flex; align-items: center; gap: 8px;
    }
    .btn-cancel:hover { background: #e5e5e5; color: #374151; }

    /* ============ QR ============ */
    .qr-container {
      background: var(--light); border: 2px dashed #d1d5db;
      border-radius: 15px; padding: 20px;
      text-align: center; margin-top: 20px;
    }
    .qr-image {
      max-width: 180px; border: 5px solid white;
      box-shadow: 0 5px 15px rgba(0, 0, 0, 0.15);
      border-radius: 10px;
    }
    .btn-download {
      background: linear-gradient(135deg, var(--success), #15803d);
      color: white; border: none; padding: 10px 20px;
      border-radius: 10px; font-weight: 600;
      text-decoration: none;
      display: inline-flex; align-items: center; gap: 8px;
      margin-top: 15px; width: 100%;
      justify-content: center; transition: all 0.3s ease;
      box-shadow: 0 4px 15px rgba(22, 163, 74, 0.4);
    }
    .btn-download:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(22, 163, 74, 0.5); color: white; }

    /* ============ RESPONSIVE ============ */
    @media (max-width: 992px) {
      .content-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 768px) {
      .main-header { left: 0; }
      .main-content { margin-left: 0; padding: 20px; padding-top: calc(var(--header-height) + 20px); }
      .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 15px; }
      .stat-card { padding: 20px 15px; }
      .stat-number { font-size: 2rem; }
      .page-title-badge { padding: 8px 16px; font-size: 0.95rem; }
      .logout-btn span { display: none; }
    }
    @media (max-width: 576px) {
      .stats-grid { grid-template-columns: 1fr; }
      .header-content { padding: 0 12px; gap: 8px; }
      .page-title-badge { padding: 6px 12px; font-size: 0.85rem; letter-spacing: 0.5px; }
    }

    /* ============ ANIMACIONES ============ */
    @keyframes fadeInUp {
      from { opacity: 0; transform: translateY(30px); }
      to { opacity: 1; transform: translateY(0); }
    }
    .animate-fade-in { animation: fadeInUp 0.6s ease-out; }
  </style>
</head>
<body>

  <!-- SIDEBAR -->
  <div class="sidebar" id="sidebar">
    <div class="sidebar-header">
      <div class="teacher-avatar"><i class="fas fa-chalkboard-teacher"></i></div>
      <div class="teacher-info">
        <h5><?php echo htmlspecialchars($profesor_nombre ?? 'Profesor'); ?></h5>
        <span class="badge">Profesor</span>
      </div>
    </div>
    <div class="sidebar-menu">
      <div class="nav-item"><a href="../dashboard.php" class="nav-link"><i class="fas fa-home"></i> <span>Panel Principal</span></a></div>
      <div class="nav-item"><a href="perfil.php" class="nav-link active"><i class="fas fa-user-circle"></i> <span>Mi Perfil</span></a></div>
      <div class="nav-item"><a href="../notas/index.php" class="nav-link"><i class="fas fa-edit"></i><span>Registrar Notas</span></a></div>
      <div class="nav-item"><a href="../horarios/horario.php" class="nav-link"><i class="fas fa-clock"></i><span>Mi Horario</span></a></div>
    </div>
  </div>

  <!-- HEADER -->
  <header class="main-header" id="mainHeader">
    <div class="header-content">
      <div class="header-left">
        <button class="menu-toggle" id="menuToggle" type="button" onclick="toggleSidebar()">
          <i class="fas fa-bars"></i>
        </button>
        <div class="page-title-badge">
          <i class="fas fa-user-circle"></i> PERFIL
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

    <?php if (!empty($mensaje)): ?>
      <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show animate-fade-in" role="alert">
        <i class="fas fa-<?php echo $tipo_mensaje === 'success' ? 'check-circle' : ($tipo_mensaje === 'danger' ? 'exclamation-triangle' : 'info-circle'); ?> me-2"></i>
        <?php echo $mensaje; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>

    <!-- ESTADÍSTICAS -->
    <div class="stats-grid animate-fade-in">
      <div class="stat-card">
        <div class="stat-number primary"><?php echo $total_materias; ?></div>
        <div class="stat-label"><i class="fas fa-book me-1"></i>Materias Asignadas</div>
      </div>
      <div class="stat-card">
        <div class="stat-number success"><?php echo $total_estudiantes; ?></div>
        <div class="stat-label"><i class="fas fa-users me-1"></i>Estudiantes a Cargo</div>
      </div>
      <div class="stat-card">
        <div class="stat-number warning"><?php echo $total_archivos; ?></div>
        <div class="stat-label"><i class="fas fa-folder me-1"></i>Materiales Subidos</div>
      </div>
    </div>

    <!-- GRID -->
    <div class="content-grid animate-fade-in">
      
      <!-- FORMULARIO -->
      <div class="info-card">
        <h4 class="mb-4">
          <i class="fas fa-user-edit"></i> Editar Información Personal
        </h4>

        <form method="POST" id="formPerfil">
          <input type="hidden" name="accion" value="actualizar_perfil">

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label"><i class="fas fa-user me-1"></i>Nombres <span class="text-danger">*</span></label>
              <div class="input-group">
                <span class="input-group-text"><i class="fas fa-user"></i></span>
                <input type="text" name="nombres" class="form-control" value="<?php echo htmlspecialchars($profesor['nombres'] ?? ''); ?>" required>
              </div>
            </div>

            <div class="col-md-6">
              <label class="form-label"><i class="fas fa-user me-1"></i>Apellidos <span class="text-danger">*</span></label>
              <div class="input-group">
                <span class="input-group-text"><i class="fas fa-user"></i></span>
                <input type="text" name="apellidos" class="form-control" value="<?php echo htmlspecialchars($profesor['apellidos'] ?? ''); ?>" required>
              </div>
            </div>

            <div class="col-md-6">
              <label class="form-label"><i class="fas fa-id-card me-1"></i>DNI</label>
              <div class="input-group">
                <span class="input-group-text"><i class="fas fa-id-card"></i></span>
                <input type="text" name="cedula" id="cedula" class="form-control" value="<?php echo htmlspecialchars($profesor['cedula'] ?? ''); ?>" placeholder="8 dígitos" pattern="[0-9]{8}" maxlength="8" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
              </div>
              <small class="text-muted">Documento de identidad (8 dígitos).</small>
            </div>

            <div class="col-md-6">
              <label class="form-label"><i class="fas fa-phone me-1"></i>Teléfono</label>
              <div class="input-group">
                <span class="input-group-text"><i class="fas fa-phone"></i></span>
                <input type="text" name="telefono" class="form-control" value="<?php echo htmlspecialchars($profesor['telefono'] ?? ''); ?>" placeholder="9 dígitos" pattern="[0-9]{9}" maxlength="9">
              </div>
            </div>

            <div class="col-md-12">
              <label class="form-label"><i class="fas fa-envelope me-1"></i>Correo Electrónico</label>
              <div class="input-group">
                <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                <input type="email" name="correo" class="form-control" value="<?php echo htmlspecialchars($profesor['correo'] ?? ''); ?>" placeholder="ejemplo@correo.com">
              </div>
            </div>

            <div class="col-md-12">
              <label class="form-label"><i class="fas fa-toggle-on me-1"></i>Estado de la cuenta</label>
              <div>
                <?php 
                  $estado_prof = strtolower($profesor['estado'] ?? 'activo');
                  $badge_estado = 'bg-success';
                  if ($estado_prof === 'inactivo') $badge_estado = 'bg-secondary';
                  elseif ($estado_prof === 'retirado') $badge_estado = 'bg-danger';
                  elseif ($estado_prof === 'licencia') $badge_estado = 'bg-warning text-dark';
                ?>
                <span class="badge <?php echo $badge_estado; ?> px-3 py-2" style="font-size: 0.85rem;">
                  <i class="fas fa-circle me-1" style="font-size: 0.5rem;"></i>
                  <?php echo htmlspecialchars(ucfirst($estado_prof)); ?>
                </span>
                <small class="text-muted ms-2">
                  <i class="fas fa-info-circle"></i> Solo el administrador puede cambiar el estado.
                </small>
              </div>
            </div>
          </div>

          <hr class="my-4">

          <div class="d-flex justify-content-end gap-2">
            <button type="reset" class="btn btn-cancel">
              <i class="fas fa-undo"></i> Restablecer
            </button>
            <button type="submit" class="btn btn-save">
              <i class="fas fa-save"></i> Guardar Cambios
            </button>
          </div>
        </form>
      </div>

      <!-- QR -->
      <div class="info-card text-center">
        <h4 class="mb-3 justify-content-center">
          <i class="fas fa-qrcode"></i> Credencial Digital
        </h4>
        <p class="text-muted small">Escanea este código para registrar tu ingreso.</p>
        
        <div class="qr-container">
          <?php if ($qrGenerated): ?>
            <img src="<?php echo htmlspecialchars($qrPath); ?>" alt="QR Docente" class="qr-image">
          <?php else: ?>
            <div class="alert alert-warning mb-0">
              <i class="fas fa-exclamation-triangle fa-2x mb-2"></i><br>
              <strong>No se pudo generar el QR</strong><br>
              <small>No se encontró la librería <code>phpqrcode</code>.</small>
            </div>
          <?php endif; ?>
        </div>

        <?php if ($qrGenerated): ?>
          <div class="mt-3">
            <a href="<?php echo htmlspecialchars($qrPath); ?>" download="Credencial_<?php echo htmlspecialchars($sanitizedName); ?>.png" class="btn-download">
              <i class="fas fa-download me-2"></i> Descargar Credencial
            </a>
          </div>
        <?php endif; ?>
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

  document.addEventListener('DOMContentLoaded', function () {
    const formPerfil = document.getElementById('formPerfil');
    if (formPerfil) {
      formPerfil.addEventListener('submit', function (e) {
        if (!confirm('¿Guardar los cambios en tu perfil?')) e.preventDefault();
      });
    }

    const resetBtn = document.querySelector('button[type="reset"]');
    if (resetBtn) {
      resetBtn.addEventListener('click', function (e) {
        if (!confirm('¿Restablecer los campos a sus valores actuales?')) e.preventDefault();
      });
    }
  });
  </script>
</body>
</html>
<?php if (isset($conn)) mysqli_close($conn); ?>