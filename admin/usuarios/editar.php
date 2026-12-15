<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

include_once "../../config/db.php";
$activePage = 'usuarios';

$usuario_actual_id = $_SESSION['usuario_id_tabla'] ?? $_SESSION['id'] ?? null;

$id = $_GET['id'] ?? null;
$usuario = null;

$sql_select = "SELECT * FROM usuarios WHERE id = ?";
$stmt_select = mysqli_prepare($conn, $sql_select);
if ($stmt_select) {
    mysqli_stmt_bind_param($stmt_select, "i", $id);
    mysqli_stmt_execute($stmt_select);
    $result_select = mysqli_stmt_get_result($stmt_select);
    $usuario = mysqli_fetch_assoc($result_select);
    mysqli_stmt_close($stmt_select);

    if (!$usuario) {
        header("Location: index.php");
        exit();
    }
} else {
    header("Location: index.php");
    exit();
}

$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $usuario_new     = trim($_POST['usuario'] ?? '');
    $nombre_new      = trim($_POST['nombre'] ?? '');
    $estado_new      = trim($_POST['estado'] ?? 'activo');
    $nueva_clave     = $_POST['nueva_clave'] ?? '';
    $confirmar_clave = $_POST['confirmar_clave'] ?? '';

    if (empty($usuario_new)) {
        $mensaje = "El nombre de usuario es obligatorio.";
        $tipo_mensaje = "danger";
    } elseif (!empty($nueva_clave) && strlen($nueva_clave) < 6) {
        $mensaje = "La nueva contraseña debe tener al menos 6 caracteres.";
        $tipo_mensaje = "danger";
    } elseif (!empty($nueva_clave) && $nueva_clave !== $confirmar_clave) {
        $mensaje = "Las contraseñas no coinciden.";
        $tipo_mensaje = "danger";
    } else {
        $stmt_check = mysqli_prepare($conn, "SELECT id FROM usuarios WHERE usuario = ? AND id != ?");
        mysqli_stmt_bind_param($stmt_check, "si", $usuario_new, $id);
        mysqli_stmt_execute($stmt_check);
        mysqli_stmt_store_result($stmt_check);
        $duplicado = mysqli_stmt_num_rows($stmt_check) > 0;
        mysqli_stmt_close($stmt_check);

        if ($duplicado) {
            $mensaje = "Ese nombre de usuario ya está en uso por otra cuenta.";
            $tipo_mensaje = "warning";
        } else {
            mysqli_begin_transaction($conn);
            try {
                if (empty($nueva_clave)) {
                    $sql_update = "UPDATE usuarios 
                                   SET usuario = ?, 
                                       nombre = ?, 
                                       estado = ?,
                                       fecha_modificacion = NOW(),
                                       usuario_modificacion = ?
                                   WHERE id = ?";
                    $stmt_update = mysqli_prepare($conn, $sql_update);
                    mysqli_stmt_bind_param($stmt_update, "sssii", 
                        $usuario_new, 
                        $nombre_new, 
                        $estado_new,
                        $usuario_actual_id,
                        $id
                    );
                } else {
                    $clave_hash = password_hash($nueva_clave, PASSWORD_DEFAULT);
                    $sql_update = "UPDATE usuarios 
                                   SET usuario = ?, 
                                       nombre = ?, 
                                       estado = ?,
                                       clave = ?,
                                       debe_cambiar_clave = 0,
                                       fecha_modificacion = NOW(),
                                       usuario_modificacion = ?
                                   WHERE id = ?";
                    $stmt_update = mysqli_prepare($conn, $sql_update);
                    mysqli_stmt_bind_param($stmt_update, "ssssii", 
                        $usuario_new, 
                        $nombre_new, 
                        $estado_new,
                        $clave_hash,
                        $usuario_actual_id,
                        $id
                    );
                }

                if (!mysqli_stmt_execute($stmt_update)) {
                    throw new Exception("Error al actualizar: " . mysqli_error($conn));
                }
                mysqli_stmt_close($stmt_update);

                mysqli_commit($conn);

                $mensaje = "Usuario actualizado correctamente.";
                $tipo_mensaje = "success";

                $stmt_refresh = mysqli_prepare($conn, "SELECT * FROM usuarios WHERE id = ?");
                mysqli_stmt_bind_param($stmt_refresh, "i", $id);
                mysqli_stmt_execute($stmt_refresh);
                $usuario = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_refresh));
                mysqli_stmt_close($stmt_refresh);

            } catch (Exception $e) {
                mysqli_rollback($conn);
                $mensaje = $e->getMessage();
                $tipo_mensaje = "danger";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Editar Usuario | I.E.P. Ciencias - Tacna</title>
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
        .form-section { background: #ffffff; border: 1px solid #eaeaea; border-radius: 10px; padding: 20px; margin-bottom: 20px; }

        .btn-primary-custom { background: #1f2937; border: none; color: white; padding: 10px 20px; border-radius: 8px; font-weight: 600; transition: 0.3s; }
        .btn-primary-custom:hover { background: #111827; color: white; }
        .btn-dark-custom { background: #1f2937; border: none; color: white; border-radius: 8px; font-weight: 600; transition: 0.3s; padding: 10px 20px; }
        .btn-dark-custom:hover { background: #111827; color: white; }
        .btn-logout { background:#dc3545; border:none; color:#fff; border-radius:50rem; padding:10px 24px; font-weight:600; box-shadow:0 4px 12px rgba(220,53,69,.3); transition:all .25s ease; }
        .btn-logout:hover { background:#c82333; color:#fff; transform:translateY(-2px); box-shadow:0 6px 16px rgba(220,53,69,.45); }

        .form-label-rojo { color: #dc3545 !important; font-weight: 700 !important; text-transform: uppercase !important; font-size: 0.85rem; letter-spacing: 0.05em; margin-bottom: 0.4rem; }

        .section-title { color: #1f2937; font-weight: 700; display: flex; align-items: center; gap: 8px; margin-bottom: 0; }
        .section-title i { color: #dc3545; }

        .form-control:focus, .form-select:focus { border-color: #dc3545; box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25); }

        .edit-strip {
            background: #111827 !important;
            color: #dc3545 !important;
            border: 1px solid #1f2937 !important;
            border-radius: 10px;
            padding: 12px 18px;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.25);
        }
        .edit-strip strong,
        .edit-strip .edit-sep,
        .edit-strip i {
            color: #dc3545 !important;
        }

        .info-timestamps {
            background: #ffffff;
            border: 1px solid #eaeaea;
            border-radius: 10px;
            padding: 12px 16px;
            color: #475569;
            font-size: 0.88rem;
        }
        .info-timestamps i { color: #dc3545; }

        .prof-header { display: flex; align-items: center; gap: 16px; padding-bottom: 16px; border-bottom: 1px solid #eaeaea; margin-bottom: 20px; }
        .prof-avatar { width: 60px; height: 60px; border-radius: 50%; background: linear-gradient(135deg, #1f2937 0%, #111827 100%); display: flex; align-items: center; justify-content: center; color: #ffffff; font-size: 1.6rem; flex-shrink: 0; box-shadow: 0 4px 12px rgba(31, 41, 55, 0.25); }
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
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-pencil-square"></i> EDITAR USUARIO</h2>
                    <p class="text-muted mb-0">Modifica los datos de la cuenta</p>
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
                    <i class="bi bi-info-circle-fill me-2"></i> <?= htmlspecialchars($mensaje) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="edit-strip mb-4">
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <i class="bi bi-info-circle-fill me-1"></i>
                    <div>
                        <strong>Editando:</strong> <?= htmlspecialchars($usuario['usuario'] ?? '') ?>
                        <span class="edit-sep mx-2">|</span>
                        <strong>Rol:</strong>
                        <?php
                        $rol_norm = strtolower($usuario['rol'] ?? '');
                        if ($rol_norm === 'docente') $rol_norm = 'profesor';
                        $badge = 'bg-secondary';
                        if ($rol_norm === 'admin')      $badge = 'bg-danger';
                        elseif ($rol_norm === 'profesor')  $badge = 'bg-warning text-dark';
                        elseif ($rol_norm === 'estudiante') $badge = 'bg-info text-dark';
                        ?>
                        <span class="badge <?= $badge ?>"><?= ucfirst($rol_norm) ?></span>
                        <small class="ms-2"><i class="bi bi-lock-fill"></i> El rol no se puede cambiar</small>
                        <span class="edit-sep mx-2">|</span>
                        <strong>ID:</strong> #<?= htmlspecialchars($usuario['id'] ?? '') ?>
                    </div>
                </div>
            </div>

            <div class="card boletas-card">
                <div class="card-body">
                    <div class="form-section shadow-sm mb-0">
                        <div class="prof-header">
                            <div class="prof-avatar"><i class="bi bi-person-gear"></i></div>
                            <div>
                                <h5 class="section-title">Información del Usuario</h5>
                                <small class="text-muted">Complete los campos marcados con <span class="text-danger">*</span></small>
                            </div>
                        </div>

                        <form method="POST" class="needs-validation" novalidate>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="nombre" class="form-label form-label-rojo">
                                        <i class="bi bi-person-badge"></i> Nombre completo <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" class="form-control" id="nombre" name="nombre"
                                           value="<?= htmlspecialchars($usuario['nombre'] ?? '') ?>"
                                           placeholder="Ej: Juan Pérez"
                                           required>
                                    <div class="invalid-feedback">Por favor ingresa el nombre.</div>
                                    <div class="form-text">Nombre que se mostrará en el sistema.</div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="usuario" class="form-label form-label-rojo">
                                        <i class="bi bi-person"></i> Usuario <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" class="form-control" id="usuario" name="usuario"
                                           value="<?= htmlspecialchars($usuario['usuario'] ?? '') ?>"
                                           required>
                                    <div class="invalid-feedback">Por favor ingresa un usuario.</div>
                                    <div class="form-text">Identificador de login. Debe ser único.</div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="rol_display" class="form-label form-label-rojo">
                                        <i class="bi bi-person-badge"></i> Rol (no editable)
                                    </label>
                                    <input type="text" class="form-control bg-light" id="rol_display"
                                           value="<?= htmlspecialchars(ucfirst($rol_norm)) ?>"
                                           readonly disabled>
                                    <div class="form-text">El rol se asigna al crear el usuario y no puede modificarse.</div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="estado" class="form-label form-label-rojo">
                                        <i class="bi bi-flag"></i> Estado <span class="text-danger">*</span>
                                    </label>
                                    <?php $estado_actual = strtolower($usuario['estado'] ?? 'activo'); ?>
                                    <select name="estado" id="estado" class="form-select" required>
                                        <option value="activo"     <?= $estado_actual === 'activo'     ? 'selected' : '' ?>>Activo</option>
                                        <option value="inactivo"   <?= $estado_actual === 'inactivo'   ? 'selected' : '' ?>>Inactivo</option>
                                        <option value="suspendido" <?= $estado_actual === 'suspendido' ? 'selected' : '' ?>>Suspendido</option>
                                    </select>
                                    <div class="form-text">
                                        <i class="bi bi-info-circle"></i>
                                        Un usuario inactivo o suspendido no podrá iniciar sesión.
                                    </div>
                                </div>
                            </div>

                            <div class="row mb-4">
                                <div class="col-12">
                                    <h5 class="section-title border-bottom pb-2">
                                        <i class="bi bi-key"></i> Cambio de Contraseña (Opcional)
                                    </h5>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="nueva_clave" class="form-label form-label-rojo">
                                        <i class="bi bi-key-fill"></i> Nueva Contraseña
                                    </label>
                                    <input type="password" class="form-control" id="nueva_clave" name="nueva_clave"
                                           placeholder="Dejar vacío para mantener la actual"
                                           minlength="6">
                                    <div class="form-text">Mínimo 6 caracteres. Déjalo vacío si no quieres cambiarla.</div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="confirmar_clave" class="form-label form-label-rojo">
                                        <i class="bi bi-key-fill"></i> Confirmar Nueva Contraseña
                                    </label>
                                    <input type="password" class="form-control" id="confirmar_clave" name="confirmar_clave"
                                           placeholder="Repetir nueva contraseña">
                                    <div class="invalid-feedback">Las contraseñas no coinciden.</div>
                                </div>
                            </div>

                            <?php if (!empty($usuario['fecha_creacion']) || !empty($usuario['fecha_modificacion'])): ?>
                            <div class="info-timestamps mb-4">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-clock-history me-2"></i>
                                    <div>
                                        <?php if (!empty($usuario['fecha_creacion'])): ?>
                                            <strong>Creado:</strong> <?= date('d/m/Y H:i', strtotime($usuario['fecha_creacion'])) ?>
                                        <?php endif; ?>
                                        <?php if (!empty($usuario['fecha_modificacion'])): ?>
                                            <span class="mx-2">|</span>
                                            <strong>Última modificación:</strong> <?= date('d/m/Y H:i', strtotime($usuario['fecha_modificacion'])) ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                                <a href="index.php" class="btn btn-primary-custom px-4">
                                    <i class="bi bi-arrow-left"></i> Cancelar
                                </a>
                                <div>
                                    <button type="reset" class="btn btn-primary-custom me-2 px-4">
                                        <i class="bi bi-arrow-clockwise"></i> Restablecer
                                    </button>
                                    <button type="submit" class="btn btn-dark-custom px-4">
                                        <i class="bi bi-check-lg"></i> Guardar Cambios
                                    </button>
                                </div>
                            </div>
                        </form>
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

    <script>
        (function() {
            'use strict'
            var forms = document.querySelectorAll('.needs-validation')
            Array.prototype.slice.call(forms).forEach(function(form) {
                form.addEventListener('submit', function(event) {
                    const nueva = document.getElementById('nueva_clave');
                    const conf  = document.getElementById('confirmar_clave');

                    if (nueva.value !== '' && nueva.value !== conf.value) {
                        conf.setCustomValidity('Las contraseñas no coinciden');
                        conf.classList.add('is-invalid');
                    } else {
                        conf.setCustomValidity('');
                        conf.classList.remove('is-invalid');
                    }

                    if (!form.checkValidity()) {
                        event.preventDefault()
                        event.stopPropagation()
                    }
                    form.classList.add('was-validated')
                }, false)
            })
        })()

        document.addEventListener('DOMContentLoaded', function() {
            const nueva = document.getElementById('nueva_clave');
            const conf  = document.getElementById('confirmar_clave');

            function validar() {
                if (nueva.value !== conf.value) {
                    conf.setCustomValidity('Las contraseñas no coinciden');
                    conf.classList.add('is-invalid');
                } else {
                    conf.setCustomValidity('');
                    conf.classList.remove('is-invalid');
                }
            }

            if (nueva && conf) {
                nueva.addEventListener('input', validar);
                conf.addEventListener('input', validar);
            }

            const resetBtn = document.querySelector('button[type="reset"]');
            if (resetBtn) {
                resetBtn.addEventListener('click', function(e) {
                    if (!confirm('¿Estás seguro de que quieres restablecer todos los campos a sus valores originales?')) {
                        e.preventDefault();
                    }
                });
            }
        });
    </script>
</body>
</html>