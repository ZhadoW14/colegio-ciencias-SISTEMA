<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}
include_once "../../config/db.php";

$usuario_actual = $_SESSION['id'] ?? $_SESSION['usuario_id'] ?? $_SESSION['user_id'] ?? null;

$id = $_GET['id'] ?? 0;
$id = (int)$id;

$result = mysqli_query($conn, "SELECT * FROM estudiantes WHERE id = $id");
$est = mysqli_fetch_assoc($result);

if (!$est) {
    echo "<div class='alert alert-danger'>Estudiante no encontrado.</div>";
    exit();
}

$activePage = 'estudiantes';
$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $estado_anterior = strtolower($est['estado'] ?? 'activo');

    $sql = "UPDATE estudiantes 
            SET nombre = ?, 
                apellido = ?, 
                cedula = ?, 
                correo = ?, 
                telefono = ?, 
                fecha_nacimiento = ?, 
                direccion = ?, 
                estado = ?, 
                grado = ?, 
                paralelo = ? 
            WHERE id = ?";

    $stmt = mysqli_prepare($conn, $sql);

    $fecha_nacimiento = !empty($_POST['fecha_nacimiento']) ? $_POST['fecha_nacimiento'] : null;

    mysqli_stmt_bind_param(
        $stmt,
        "ssssssssssi",
        $_POST['nombre'],
        $_POST['apellido'],
        $_POST['cedula'],
        $_POST['correo'],
        $_POST['telefono'],
        $fecha_nacimiento,
        $_POST['direccion'],
        $_POST['estado'],
        $_POST['grado'],
        $_POST['paralelo'],
        $id
    );

    if (mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);

        $nuevo_nombre   = trim($_POST['nombre']);
        $nuevo_apellido = trim($_POST['apellido']);
        $nuevo_estado   = strtolower(trim($_POST['estado']));

        $nombre_completo = trim($nuevo_apellido . ', ' . $nuevo_nombre);

        $stmt_sync = mysqli_prepare($conn, "
            UPDATE usuarios 
            SET nombre = ?,
                fecha_modificacion = NOW(),
                usuario_modificacion = ?
            WHERE estudiante_id = ?
        ");
        mysqli_stmt_bind_param($stmt_sync, "sii", $nombre_completo, $usuario_actual, $id);
        mysqli_stmt_execute($stmt_sync);
        mysqli_stmt_close($stmt_sync);

        if ($nuevo_estado !== 'activo' && $estado_anterior === 'activo') {
            $stmt_off = mysqli_prepare($conn, "
                UPDATE usuarios 
                SET estado = 'inactivo',
                    fecha_modificacion = NOW(),
                    usuario_modificacion = ?
                WHERE estudiante_id = ? AND estado = 'activo'
            ");
            mysqli_stmt_bind_param($stmt_off, "ii", $usuario_actual, $id);
            mysqli_stmt_execute($stmt_off);
            mysqli_stmt_close($stmt_off);

        } elseif ($nuevo_estado === 'activo' && $estado_anterior !== 'activo') {
            $stmt_on = mysqli_prepare($conn, "
                UPDATE usuarios 
                SET estado = 'activo',
                    fecha_modificacion = NOW(),
                    usuario_modificacion = ?
                WHERE estudiante_id = ? AND estado = 'inactivo'
            ");
            mysqli_stmt_bind_param($stmt_on, "ii", $usuario_actual, $id);
            mysqli_stmt_execute($stmt_on);
            mysqli_stmt_close($stmt_on);
        }

        header("Location: index.php");
        exit();
    } else {
        $mensaje = "Error al actualizar: " . mysqli_error($conn);
        $tipo_mensaje = "danger";
    }
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Editar Estudiante | I.E.P. Ciencias - Tacna</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="../../principal_colegio.png">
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

        .btn-logout { background:#dc3545; border:none; color:#fff; border-radius:50rem; padding:10px 24px; font-weight:600; box-shadow:0 4px 12px rgba(220,53,69,.3); transition:all .25s ease; }
        .btn-logout:hover { background:#c82333; color:#fff; transform:translateY(-2px); box-shadow:0 6px 16px rgba(220,53,69,.45); }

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

        .info-banner {
            background: linear-gradient(135deg, #1f2937 0%, #111827 100%);
            color: white;
            border-radius: 12px;
            padding: 18px 22px;
            border: none;
            box-shadow: 0 4px 15px rgba(31, 41, 55, 0.2);
        }
        .info-banner i { color: #dc3545; }
        .info-banner strong { color: #f8f9fa; }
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
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-person-workspace"></i> EDITAR ESTUDIANTE</h2>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../../login/logout.php" class="btn btn-logout rounded-pill px-3 px-md-4">Cerrar sesión</a>
                    <button class="btn btn-danger d-md-none rounded-circle" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>

            <?php if (!empty($mensaje)): ?>
                <div class="alert alert-<?= $tipo_mensaje ?> alert-dismissible fade show border-0 shadow-sm rounded-3">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= $mensaje ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="info-banner mb-4">
                <div class="d-flex align-items-center">
                    <i class="bi bi-info-circle-fill me-2 fs-5"></i>
                    <div>
                        <strong>Editando:</strong> <?= htmlspecialchars(($est['nombre'] ?? '') . ' ' . ($est['apellido'] ?? '')) ?>
                        | <strong>Grado y Sección:</strong> <?= htmlspecialchars(($est['grado'] ?? '') . ' ' . ($est['paralelo'] ?? '')) ?>
                        | <strong>ID:</strong> #<?= htmlspecialchars($est['id'] ?? '') ?>
                    </div>
                </div>
            </div>

            <div class="card boletas-card">
                <div class="card-body">
                    <h5 class="text-danger fw-bold mb-3">
                        <i class="bi bi-pencil-square me-1"></i> ACTUALIZAR DATOS DEL ALUMNO
                    </h5>

                    <form method="POST" class="needs-validation" novalidate>
                        <div class="form-section shadow-sm">
                            <h6 class="text-danger fw-bold border-bottom pb-2 mb-3">
                                <i class="bi bi-person-vcard"></i> INFORMACIÓN PERSONAL
                            </h6>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="nombre" class="form-label form-label-rojo">
                                        <i class="bi bi-person"></i> Nombres
                                    </label>
                                    <input type="text" class="form-control" id="nombre" name="nombre"
                                        value="<?= htmlspecialchars($est['nombre'] ?? '') ?>" required>
                                    <div class="invalid-feedback">Por favor ingresa los nombres del estudiante.</div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="apellido" class="form-label form-label-rojo">
                                        <i class="bi bi-person-fill"></i> Apellidos
                                    </label>
                                    <input type="text" class="form-control" id="apellido" name="apellido"
                                        value="<?= htmlspecialchars($est['apellido'] ?? '') ?>" required>
                                    <div class="invalid-feedback">Por favor ingresa los apellidos del estudiante.</div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="cedula" class="form-label form-label-rojo">
                                        <i class="bi bi-credit-card"></i> DNI
                                    </label>
                                    <input type="text" class="form-control" id="cedula" name="cedula"
                                        value="<?= htmlspecialchars($est['cedula'] ?? '') ?>"
                                        placeholder="8 dígitos"
                                        pattern="[0-9]{8}"
                                        maxlength="8"
                                        oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                                    <div class="invalid-feedback">El DNI debe tener exactamente 8 números.</div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="correo" class="form-label form-label-rojo">
                                        <i class="bi bi-envelope"></i> Correo Electrónico
                                    </label>
                                    <input type="email" class="form-control" id="correo" name="correo"
                                        value="<?= htmlspecialchars($est['correo'] ?? '') ?>" placeholder="ejemplo@correo.com">
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="telefono" class="form-label form-label-rojo">
                                        <i class="bi bi-telephone"></i> Teléfono
                                    </label>
                                    <input type="tel" class="form-control" id="telefono" name="telefono"
                                        value="<?= htmlspecialchars($est['telefono'] ?? '') ?>"
                                        placeholder="9 dígitos"
                                        pattern="[0-9]{9}"
                                        maxlength="9"
                                        oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                                    <div class="invalid-feedback">El teléfono debe tener exactamente 9 números.</div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="fecha_nacimiento" class="form-label form-label-rojo">
                                        <i class="bi bi-calendar-date"></i> Fecha de Nacimiento
                                    </label>
                                    <input type="date" class="form-control" id="fecha_nacimiento" name="fecha_nacimiento"
                                        value="<?= htmlspecialchars($est['fecha_nacimiento'] ?? '') ?>">
                                </div>

                                <div class="col-12 mb-3">
                                    <label for="direccion" class="form-label form-label-rojo">
                                        <i class="bi bi-geo-alt"></i> Dirección
                                    </label>
                                    <input type="text" class="form-control" id="direccion" name="direccion"
                                        value="<?= htmlspecialchars($est['direccion'] ?? '') ?>" placeholder="Dirección completa">
                                </div>
                            </div>
                        </div>

                        <div class="form-section shadow-sm">
                            <h6 class="text-danger fw-bold border-bottom pb-2 mb-3">
                                <i class="bi bi-book"></i> INFORMACIÓN ACADÉMICA
                            </h6>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="estado" class="form-label form-label-rojo">
                                        <i class="bi bi-person-circle"></i> Estado
                                    </label>
                                    <select class="form-select" id="estado" name="estado" required>
                                        <option value="activo" <?= ($est['estado'] ?? '') == 'activo' ? 'selected' : '' ?>>Activo</option>
                                        <option value="egresado" <?= ($est['estado'] ?? '') == 'egresado' ? 'selected' : '' ?>>Egresado</option>
                                        <option value="retirado" <?= ($est['estado'] ?? '') == 'retirado' ? 'selected' : '' ?>>Retirado</option>
                                        <option value="suspendido" <?= ($est['estado'] ?? '') == 'suspendido' ? 'selected' : '' ?>>Suspendido</option>
                                    </select>
                                    <div class="form-text">
                                        <i class="bi bi-info-circle"></i>
                                        Si cambias a un estado distinto de <b>Activo</b>, su cuenta de usuario será desactivada automáticamente.
                                    </div>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="grado" class="form-label form-label-rojo">
                                        <i class="bi bi-sort-numeric-up"></i> Grado
                                    </label>
                                    <select class="form-select" id="grado" name="grado" required>
                                        <option value="">Seleccionar grado</option>
                                        <option value="Primero" <?= ($est['grado'] ?? '') == 'Primero' ? 'selected' : '' ?>>Primero</option>
                                        <option value="Segundo" <?= ($est['grado'] ?? '') == 'Segundo' ? 'selected' : '' ?>>Segundo</option>
                                        <option value="Tercero" <?= ($est['grado'] ?? '') == 'Tercero' ? 'selected' : '' ?>>Tercero</option>
                                        <option value="Cuarto" <?= ($est['grado'] ?? '') == 'Cuarto' ? 'selected' : '' ?>>Cuarto</option>
                                        <option value="Quinto" <?= ($est['grado'] ?? '') == 'Quinto' ? 'selected' : '' ?>>Quinto</option>
                                    </select>
                                    <div class="invalid-feedback">Por favor selecciona el grado.</div>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="paralelo" class="form-label form-label-rojo">
                                        <i class="bi bi-diagram-3"></i> Paralelo
                                    </label>
                                    <select class="form-select" id="paralelo" name="paralelo" required>
                                        <option value="">Seleccionar paralelo</option>
                                        <option value="A" <?= ($est['paralelo'] ?? '') == 'A' ? 'selected' : '' ?>>A</option>
                                        <option value="B" <?= ($est['paralelo'] ?? '') == 'B' ? 'selected' : '' ?>>B</option>
                                        <option value="C" <?= ($est['paralelo'] ?? '') == 'C' ? 'selected' : '' ?>>C</option>
                                    </select>
                                    <div class="invalid-feedback">Por favor selecciona el paralelo.</div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center pt-3 border-top flex-wrap gap-2">
                            <a href="index.php" class="btn btn-primary-custom">
                                <i class="bi bi-arrow-left"></i> Cancelar y Regresar
                            </a>
                            <div class="d-flex gap-2">
                                <button type="reset" class="btn btn-primary-custom">
                                    <i class="bi bi-arrow-clockwise"></i> Restablecer
                                </button>
                                <button type="submit" class="btn btn-primary-custom">
                                    <i class="bi bi-check-lg"></i> Guardar Cambios
                                </button>
                            </div>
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
        (function() {
            'use strict'
            var forms = document.querySelectorAll('.needs-validation')
            Array.prototype.slice.call(forms).forEach(function(form) {
                form.addEventListener('submit', function(event) {
                    if (!form.checkValidity()) {
                        event.preventDefault()
                        event.stopPropagation()
                    }
                    form.classList.add('was-validated')
                }, false)
            })
        })()

        document.addEventListener('DOMContentLoaded', function() {
            const resetBtn = document.querySelector('button[type="reset"]');
            if (resetBtn) {
                resetBtn.addEventListener('click', function(e) {
                    if (!confirm('¿Estás seguro de que quieres restablecer todos los campos?')) {
                        e.preventDefault();
                    }
                });
            }

            const estadoSelect = document.getElementById('estado');
            const estadoOriginal = '<?= strtolower($est["estado"] ?? "activo") ?>';

            if (estadoSelect) {
                estadoSelect.addEventListener('change', function() {
                    if (this.value !== 'activo' && estadoOriginal === 'activo') {
                        const ok = confirm(
                            'Estás por cambiar el estado del estudiante a "' + this.value + '".\n\n' +
                            'Esto DESACTIVARÁ automáticamente su cuenta de usuario.\n\n' +
                            '¿Deseas continuar?'
                        );
                        if (!ok) {
                            this.value = estadoOriginal;
                        }
                    }
                });
            }
        });
    </script>
</body>

</html>