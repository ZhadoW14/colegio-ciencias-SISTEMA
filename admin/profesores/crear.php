<?php
session_start();

if (!isset($_SESSION['rol']) || strtolower(trim($_SESSION['rol'])) !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

require_once "../../config/db.php";

$error = '';
$success = '';
$profesor_creado = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombres   = trim($_POST['nombres'] ?? '');
    $apellidos = trim($_POST['apellidos'] ?? '');
    $dni       = trim($_POST['dni'] ?? '');
    $telefono  = trim($_POST['telefono'] ?? '');

    if (empty($nombres) || empty($apellidos)) {
        $error = "Los campos Nombres y Apellidos son obligatorios.";
    } elseif (!empty($dni) && !preg_match('/^[0-9]{8}$/', $dni)) {
        $error = "El DNI debe tener exactamente 8 dígitos numéricos.";
    } else {
        if (!empty($dni)) {
            $stmt = mysqli_prepare($conn, "SELECT id FROM profesores WHERE cedula = ?");
            mysqli_stmt_bind_param($stmt, "s", $dni);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);
            if (mysqli_stmt_num_rows($stmt) > 0) {
                $error = "Ya existe un profesor con ese DNI.";
            }
            mysqli_stmt_close($stmt);
        }
    }

    if (empty($error)) {
        try {
            $sql = "INSERT INTO profesores 
                        (nombres, apellidos, cedula, telefono, 
                         fecha_creacion, usuario_creacion, estado) 
                    VALUES (?, ?, ?, ?, NOW(), ?, 'activo')";
            
            $stmt = mysqli_prepare($conn, $sql);
            if (!$stmt) throw new Exception("Error preparando INSERT profesores: " . mysqli_error($conn));

            $admin_id  = $_SESSION['id'] ?? null;
            $dni_param = !empty($dni) ? $dni : null;
            $tel_param = !empty($telefono) ? $telefono : null;

            mysqli_stmt_bind_param($stmt, "ssssi", 
                $nombres, $apellidos, $dni_param, $tel_param, $admin_id
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Error insertando profesor: " . mysqli_stmt_error($stmt));
            }

            $profesor_id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            $profesor_creado  = [
                'id' => $profesor_id,
                'nombres' => $nombres,
                'apellidos' => $apellidos,
                'dni' => $dni,
                'telefono' => $telefono
            ];
            $success = "¡Profesor registrado correctamente!";

        } catch (Exception $e) {
            $error = "Error al registrar: " . $e->getMessage();
        }
    }
}

$activePage = 'profesores';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Registrar Profesor | I.E.P. Ciencias - Tacna</title>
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

        .titulo-profesores { color: #dc3545 !important; font-weight: 800 !important; }

        .form-control:focus { border-color: #dc3545; box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25); }

        .section-title { color: #1f2937; font-weight: 700; display: flex; align-items: center; gap: 8px; margin-bottom: 0; }
        .section-title i { color: #dc3545; }

        .prof-avatar { width: 60px; height: 60px; border-radius: 50%; background: linear-gradient(135deg, #1f2937 0%, #111827 100%); display: flex; align-items: center; justify-content: center; color: #ffffff; font-size: 1.6rem; flex-shrink: 0; box-shadow: 0 4px 12px rgba(31, 41, 55, 0.25); }
        .prof-header { display: flex; align-items: center; gap: 16px; padding-bottom: 16px; border-bottom: 1px solid #eaeaea; margin-bottom: 20px; }

        .success-icon { width: 70px; height: 70px; border-radius: 50%; background: #198754; display: inline-flex; align-items: center; justify-content: center; color: #ffffff; font-size: 2.5rem; margin-bottom: 16px; }
        .success-info { background: #f1f5f9; border-radius: 10px; padding: 16px 20px; display: inline-block; text-align: left; min-width: 300px; margin-bottom: 20px; }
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
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-person-plus"></i> REGISTRAR PROFESOR</h2>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../../login/logout.php" class="btn btn-logout rounded-pill px-3 px-md-4">Cerrar sesión</a>
                    <button class="btn btn-danger d-md-none rounded-circle" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($success) && $profesor_creado): ?>
                <div class="card boletas-card">
                    <div class="card-body">
                        <div class="form-section shadow-sm mb-0 text-center">
                            <div class="success-icon"><i class="bi bi-check-circle-fill"></i></div>
                            <h4 class="text-success mb-3 fw-bold"><?= htmlspecialchars($success) ?></h4>

                            <div class="success-info">
                                <p class="mb-1"><strong>Docente:</strong> <?= htmlspecialchars($profesor_creado['nombres'] . ' ' . $profesor_creado['apellidos']) ?></p>
                                <?php if (!empty($profesor_creado['dni'])): ?>
                                    <p class="mb-1"><strong>DNI:</strong> <?= htmlspecialchars($profesor_creado['dni']) ?></p>
                                <?php endif; ?>
                                <?php if (!empty($profesor_creado['telefono'])): ?>
                                    <p class="mb-0"><strong>Teléfono:</strong> <?= htmlspecialchars($profesor_creado['telefono']) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="mt-2 d-flex justify-content-center gap-2 flex-wrap">
                                <a href="index.php" class="btn btn-dark-custom px-4">
                                    <i class="bi bi-arrow-left"></i> Volver al listado
                                </a>
                                <a href="crear.php" class="btn btn-primary-custom px-4">
                                    <i class="bi bi-plus-circle"></i> Registrar otro
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="card boletas-card">
                    <div class="card-body">
                        <div class="form-section shadow-sm mb-0">
                            <div class="prof-header">
                                <div class="prof-avatar"><i class="bi bi-person-vcard"></i></div>
                                <div>
                                    <h5 class="section-title">Información Personal</h5>
                                    <small class="text-muted">Complete los campos marcados con <span class="text-danger">*</span></small>
                                </div>
                            </div>

                            <form method="POST" action="" class="row g-3 needs-validation" novalidate>
                                <div class="col-md-6">
                                    <label for="nombres" class="form-label form-label-rojo">Nombres <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="nombres" name="nombres" required
                                           maxlength="100" placeholder="Ej: Leyber">
                                </div>

                                <div class="col-md-6">
                                    <label for="apellidos" class="form-label form-label-rojo">Apellidos <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="apellidos" name="apellidos" required
                                           maxlength="100" placeholder="Ej: Villacorta">
                                </div>

                                <div class="col-md-6">
                                    <label for="dni" class="form-label form-label-rojo">DNI</label>
                                    <input type="text" class="form-control" id="dni" name="dni"
                                           pattern="[0-9]{8}" maxlength="8"
                                           title="Debe tener 8 dígitos numéricos"
                                           placeholder="8 dígitos (opcional)">
                                    <small class="text-muted">Solo números (8 dígitos) — opcional</small>
                                </div>

                                <div class="col-md-6">
                                    <label for="telefono" class="form-label form-label-rojo">Teléfono</label>
                                    <input type="text" class="form-control" id="telefono" name="telefono"
                                           maxlength="20" placeholder="Ej: 987654321 (opcional)">
                                </div>

                                <div class="col-12 mt-4 pt-3 border-top text-end">
                                    <a href="index.php" class="btn btn-primary-custom me-2 px-4">
                                        <i class="bi bi-x-circle"></i> Cancelar
                                    </a>
                                    <button type="submit" class="btn btn-dark-custom px-4">
                                        <i class="bi bi-save"></i> Guardar Profesor
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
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
        (function () {
            'use strict'
            var forms = document.querySelectorAll('.needs-validation')
            Array.prototype.slice.call(forms).forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    if (!form.checkValidity()) {
                        event.preventDefault()
                        event.stopPropagation()
                    }
                    form.classList.add('was-validated')
                }, false)
            })
        })()
    </script>
</body>
</html>