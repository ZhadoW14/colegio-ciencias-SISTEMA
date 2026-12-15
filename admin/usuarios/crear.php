<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

include_once "../../config/db.php";
$activePage = 'usuarios';

$usuario_actual = $_SESSION['id'] ?? $_SESSION['usuario_id'] ?? $_SESSION['user_id'] ?? null;

function previsualizarUsuario($conn, $nombre, $apellido, $check_duplicado = true) {
    $nombre   = iconv('UTF-8', 'ASCII//TRANSLIT', $nombre);
    $apellido = iconv('UTF-8', 'ASCII//TRANSLIT', $apellido);
    $nombre   = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $nombre));
    $apellido = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $apellido));

    if (empty($nombre))   $nombre   = 'x';
    if (empty($apellido)) $apellido = 'usuario';

    $primera = substr($nombre, 0, 1);
    $ultima  = substr($nombre, -1);
    $base    = $primera . $apellido . $ultima;
    $dominio = '@ciencias.pe';

    if (!$check_duplicado) {
        return $base . $dominio;
    }

    $usuario = $base . $dominio;
    $counter = 1;
    while (true) {
        $stmt = mysqli_prepare($conn, "SELECT id FROM usuarios WHERE usuario = ?");
        mysqli_stmt_bind_param($stmt, "s", $usuario);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        $existe = mysqli_stmt_num_rows($stmt) > 0;
        mysqli_stmt_close($stmt);

        if (!$existe) break;
        $usuario = $base . $counter . $dominio;
        $counter++;
        if ($counter > 9999) {
            $usuario = $base . '_' . time() . $dominio;
            break;
        }
    }
    return $usuario;
}

function crearUsuarioEstudiante($conn, $estudiante_id, $clave_raw, $usuario_actual) {
    $stmt = mysqli_prepare($conn, "SELECT id FROM usuarios WHERE estudiante_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $estudiante_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    if (mysqli_stmt_num_rows($stmt) > 0) { mysqli_stmt_close($stmt); return 'ya_existe'; }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, "SELECT nombre, apellido, estado FROM estudiantes WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $estudiante_id);
    mysqli_stmt_execute($stmt);
    $datos = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$datos) return 'no_existe';
    if (strtolower($datos['estado'] ?? 'activo') !== 'activo') return 'no_activo';

    $usuario         = previsualizarUsuario($conn, $datos['nombre'], $datos['apellido']);
    $clave_hash      = password_hash($clave_raw, PASSWORD_DEFAULT);
    $nombre_completo = trim($datos['apellido'] . ', ' . $datos['nombre']);

    $stmt = mysqli_prepare($conn, "
        INSERT INTO usuarios 
        (usuario, nombre, clave, rol, estudiante_id, usuario_creacion, estado, debe_cambiar_clave) 
        VALUES (?, ?, ?, 'estudiante', ?, ?, 'activo', 1)
    ");
    mysqli_stmt_bind_param($stmt, "sssii", 
        $usuario, 
        $nombre_completo, 
        $clave_hash, 
        $estudiante_id, 
        $usuario_actual
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok ? 'creado' : 'error';
}

function crearUsuarioProfesor($conn, $profesor_id, $clave_raw, $usuario_actual) {
    $stmt = mysqli_prepare($conn, "SELECT id FROM usuarios WHERE profesor_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $profesor_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    if (mysqli_stmt_num_rows($stmt) > 0) { mysqli_stmt_close($stmt); return 'ya_existe'; }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, "SELECT nombres, apellidos, estado FROM profesores WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $profesor_id);
    mysqli_stmt_execute($stmt);
    $prof = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$prof) return 'no_existe';
    if (strtolower($prof['estado'] ?? 'activo') !== 'activo') return 'no_activo';

    $usuario         = previsualizarUsuario($conn, $prof['nombres'], $prof['apellidos']);
    $clave_hash      = password_hash($clave_raw, PASSWORD_DEFAULT);
    $nombre_completo = trim($prof['apellidos'] . ', ' . $prof['nombres']);

    $stmt = mysqli_prepare($conn, "
        INSERT INTO usuarios 
        (usuario, nombre, clave, rol, profesor_id, usuario_creacion, estado, debe_cambiar_clave) 
        VALUES (?, ?, ?, 'profesor', ?, ?, 'activo', 1)
    ");
    mysqli_stmt_bind_param($stmt, "sssii", 
        $usuario, 
        $nombre_completo, 
        $clave_hash, 
        $profesor_id, 
        $usuario_actual
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok ? 'creado' : 'error';
}

$alertas = [];

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['tipo_creacion'])) {
    $tipo = $_POST['tipo_creacion'];

    if ($tipo === 'manual') {
        $nombre_completo = trim($_POST['nombre_completo'] ?? '');
        $clave           = $_POST['clave'] ?? '';
        $rol             = $_POST['rol'] ?? '';

        if (empty($nombre_completo) || empty($clave) || empty($rol)) {
            $alertas[] = ['danger', 'Todos los campos son obligatorios.'];
        } else {
            $partes = preg_split('/\s+/', trim($nombre_completo));

            if (count($partes) < 2) {
                $limpio = iconv('UTF-8', 'ASCII//TRANSLIT', $partes[0] ?? '');
                $limpio = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $limpio));
                $base = $limpio ?: 'usuario';
            } else {
                $primer_nombre   = iconv('UTF-8', 'ASCII//TRANSLIT', $partes[0]);
                $primer_apellido = iconv('UTF-8', 'ASCII//TRANSLIT', $partes[1]);
                $primer_nombre   = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $primer_nombre));
                $primer_apellido = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $primer_apellido));

                if (empty($primer_nombre))   $primer_nombre = 'x';
                if (empty($primer_apellido)) $primer_apellido = 'usuario';

                $primera = substr($primer_nombre, 0, 1);
                $ultima  = substr($primer_nombre, -1);
                $base    = $primera . $primer_apellido . $ultima;
            }

            $dominio = '@ciencias.pe';
            $usuario = $base . $dominio;
            $counter = 1;

            $stmt = mysqli_prepare($conn, "SELECT id FROM usuarios WHERE usuario = ?");
            mysqli_stmt_bind_param($stmt, "s", $usuario);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);
            $existe = mysqli_stmt_num_rows($stmt) > 0;
            mysqli_stmt_close($stmt);

            while ($existe) {
                $usuario = $base . $counter . $dominio;
                $stmt = mysqli_prepare($conn, "SELECT id FROM usuarios WHERE usuario = ?");
                mysqli_stmt_bind_param($stmt, "s", $usuario);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_store_result($stmt);
                $existe = mysqli_stmt_num_rows($stmt) > 0;
                mysqli_stmt_close($stmt);
                $counter++;
                if ($counter > 9999) break;
            }

            $clave_hash = password_hash($clave, PASSWORD_DEFAULT);

            $stmt = mysqli_prepare($conn, "
                INSERT INTO usuarios 
                (usuario, nombre, clave, rol, usuario_creacion, estado, debe_cambiar_clave) 
                VALUES (?, ?, ?, ?, ?, 'activo', 0)
            ");
            mysqli_stmt_bind_param($stmt, "ssssi", 
                $usuario, 
                $nombre_completo, 
                $clave_hash, 
                $rol, 
                $usuario_actual
            );

            if (mysqli_stmt_execute($stmt)) {
                $alertas[] = ['success', 
                    "Usuario <b>" . htmlspecialchars($usuario) . "</b> creado como <b>{$rol}</b>.<br>" .
                    "<small class='text-muted'>Nombre: " . htmlspecialchars($nombre_completo) . "</small>"
                ];
            } else {
                $alertas[] = ['danger', "Error al crear: " . mysqli_error($conn)];
            }
            mysqli_stmt_close($stmt);
        }
    }

    elseif ($tipo === 'estudiantes_multi') {
        $estudiantes_ids = $_POST['estudiantes_ids'] ?? [];
        $clave_raw       = $_POST['clave_multi_est'] ?? '123456';

        if (empty($estudiantes_ids) || !is_array($estudiantes_ids)) {
            $alertas[] = ['warning', 'Debes seleccionar al menos un estudiante.'];
        } else {
            $creados = 0;
            $saltados = 0;
            $errores = 0;

            foreach ($estudiantes_ids as $eid) {
                $r = crearUsuarioEstudiante($conn, intval($eid), $clave_raw, $usuario_actual);
                if ($r === 'creado')    $creados++;
                if ($r === 'ya_existe') $saltados++;
                if (!in_array($r, ['creado', 'ya_existe'])) $errores++;
            }

            $msg = "Se crearon <b>{$creados}</b> usuario(s) de estudiante.";
            if ($saltados > 0) $msg .= " Se saltaron <b>{$saltados}</b> que ya tenían cuenta.";
            if ($errores > 0)  $msg .= " <b>{$errores}</b> fallaron.";
            $alertas[] = ['success', $msg];
        }
    }

    elseif ($tipo === 'profesores_multi') {
        $profesores_ids = $_POST['profesores_ids'] ?? [];
        $clave_raw      = $_POST['clave_multi_prof'] ?? '123456';

        if (empty($profesores_ids) || !is_array($profesores_ids)) {
            $alertas[] = ['warning', 'Debes seleccionar al menos un profesor.'];
        } else {
            $creados = 0;
            $saltados = 0;
            $errores = 0;

            foreach ($profesores_ids as $pid) {
                $r = crearUsuarioProfesor($conn, intval($pid), $clave_raw, $usuario_actual);
                if ($r === 'creado')    $creados++;
                if ($r === 'ya_existe') $saltados++;
                if (!in_array($r, ['creado', 'ya_existe'])) $errores++;
            }

            $msg = "Se crearon <b>{$creados}</b> usuario(s) de profesor.";
            if ($saltados > 0) $msg .= " Se saltaron <b>{$saltados}</b> que ya tenían cuenta.";
            if ($errores > 0)  $msg .= " <b>{$errores}</b> fallaron.";
            $alertas[] = ['success', $msg];
        }
    }
}

$estudiantes = mysqli_query($conn, "
    SELECT id, nombre, apellido, grado, paralelo 
    FROM estudiantes 
    WHERE (estado = 'activo' OR estado IS NULL) 
    ORDER BY grado, paralelo, apellido, nombre
");

$profesores = mysqli_query($conn, "
    SELECT id, nombres, apellidos 
    FROM profesores 
    WHERE LOWER(estado) = 'activo' 
    ORDER BY apellidos, nombres
");

$estudiantes_data = [];
while ($e = mysqli_fetch_assoc($estudiantes)) {
    $e['usuario_preview'] = previsualizarUsuario($conn, $e['nombre'], $e['apellido'], false);
    $e['nombre_completo'] = trim($e['apellido'] . ', ' . $e['nombre']);
    $estudiantes_data[] = $e;
}

$profesores_data = [];
while ($p = mysqli_fetch_assoc($profesores)) {
    $p['usuario_preview'] = previsualizarUsuario($conn, $p['nombres'], $p['apellidos'], false);
    $p['nombre_completo'] = trim($p['apellidos'] . ', ' . $p['nombres']);
    $profesores_data[] = $p;
}

$grados_unicos = [];
$paralelos_unicos = [];
foreach ($estudiantes_data as $e) {
    if (!in_array($e['grado'], $grados_unicos))       $grados_unicos[] = $e['grado'];
    if (!in_array($e['paralelo'], $paralelos_unicos)) $paralelos_unicos[] = $e['paralelo'];
}
sort($grados_unicos);
sort($paralelos_unicos);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Crear Usuarios | I.E.P. Ciencias - Tacna</title>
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
        .btn-primary-custom:disabled { background: #9ca3af; cursor: not-allowed; }
        .btn-dark-custom { background: #1f2937; border: none; color: white; border-radius: 8px; font-weight: 600; transition: 0.3s; padding: 10px 20px; }
        .btn-dark-custom:hover { background: #111827; color: white; }
        .btn-dark-custom:disabled { background: #9ca3af; cursor: not-allowed; }
        .btn-logout { background:#dc3545; border:none; color:#fff; border-radius:50rem; padding:10px 24px; font-weight:600; box-shadow:0 4px 12px rgba(220,53,69,.3); transition:all .25s ease; }
        .btn-logout:hover { background:#c82333; color:#fff; transform:translateY(-2px); box-shadow:0 6px 16px rgba(220,53,69,.45); }

        .form-label-rojo { color: #dc3545 !important; font-weight: 700 !important; text-transform: uppercase !important; font-size: 0.85rem; letter-spacing: 0.05em; margin-bottom: 0.4rem; }

        .section-title { color: #1f2937; font-weight: 700; display: flex; align-items: center; gap: 8px; margin-bottom: 0; }
        .section-title i { color: #dc3545; }

        .nav-tabs .nav-link { color: #475569; font-weight: 600; border: none; border-bottom: 3px solid transparent; padding: 10px 18px; }
        .nav-tabs .nav-link:hover { color: #1f2937; }
        .nav-tabs .nav-link.active { color: #dc3545; background: transparent; border-bottom-color: #dc3545; }
        .nav-tabs { border-bottom: 2px solid #e5e7eb; }

        .form-control:focus, .form-select:focus { border-color: #dc3545; box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25); }

        .user-preview {
            font-family: 'Courier New', monospace;
            font-size: 0.8rem;
            color: #dc3545;
            background: #fef2f2;
            padding: 2px 6px;
            border-radius: 4px;
            border: 1px dashed #dc3545;
            font-weight: 600;
        }
        .estudiante-item {
            display: flex;
            align-items: center;
            padding: 8px 12px;
            border-bottom: 1px solid #eee;
            transition: background 0.15s;
            cursor: pointer;
            margin: 0;
            gap: 10px;
        }
        .estudiante-item:hover { background: #f8fafc; }
        .estudiante-item.selected {
            background: #fef2f2;
            border-left: 4px solid #dc3545;
        }
        .estudiante-item input[type="checkbox"] {
            cursor: pointer;
            width: 18px;
            height: 18px;
        }
        .estudiante-item .info { flex: 1; }
        .estudiante-item .nombre {
            font-weight: 600;
            color: #0d0d0d;
            font-size: 0.92rem;
        }
        .estudiante-item .detalle {
            font-size: 0.78rem;
            color: #777;
        }
        .lista-scroll {
            max-height: 380px;
            overflow-y: auto;
            border: 1px solid #eee;
            border-radius: 8px;
            background: #fff;
        }
        .toolbar-lista {
            background: #f8f9fa;
            padding: 8px 12px;
            border-bottom: 1px solid #eee;
            border-radius: 8px 8px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }
        .preview-resumen {
            background: #fff;
            border: 2px solid #1f2937;
            border-radius: 10px;
            padding: 15px;
            max-height: 400px;
            overflow-y: auto;
        }
        .preview-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 6px 10px;
            border-bottom: 1px dashed #eee;
            font-size: 0.88rem;
        }
        .preview-item:last-child { border-bottom: none; }
        .preview-item .nombre { font-weight: 500; }
        .preview-item .grado-secc {
            font-size: 0.72rem;
            color: #666;
            margin-left: 8px;
        }
        .badge-contador {
            background: #1f2937;
            color: #fff;
            padding: 5px 12px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.85rem;
        }

        .custom-scroll-x { overflow-x: auto; -webkit-overflow-scrolling: touch; padding-bottom: 5px; }
        .custom-scroll-x::-webkit-scrollbar { height: 8px; }
        .custom-scroll-x::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        .custom-scroll-x::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 4px; }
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
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-person-plus"></i> CREAR NUEVOS USUARIOS</h2>
                    <p class="text-muted mb-0">Genera cuentas de acceso para el sistema</p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../../login/logout.php" class="btn btn-logout rounded-pill px-3 px-md-4">Cerrar sesión</a>
                    <button class="btn btn-danger d-md-none rounded-circle" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>

            <?php foreach ($alertas as $a): ?>
                <div class="alert alert-<?= $a[0] ?> alert-dismissible fade show border-0 shadow-sm rounded-3" role="alert">
                    <?= $a[1] ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endforeach; ?>

            <div class="card boletas-card">
                <div class="card-body">
                    <div class="form-section shadow-sm">
                        <h5 class="section-title mb-3"><i class="bi bi-person-plus"></i> Métodos de Creación de Usuarios</h5>

                        <ul class="nav nav-tabs mb-4" role="tablist">
                            <li class="nav-item">
                                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#manual">
                                    <i class="bi bi-pencil"></i> Manual
                                </button>
                            </li>
                            <li class="nav-item">
                                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#estudiantes">
                                    <i class="bi bi-people"></i> Estudiantes
                                </button>
                            </li>
                            <li class="nav-item">
                                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#profesor">
                                    <i class="bi bi-person-badge"></i> Profesores
                                </button>
                            </li>
                        </ul>

                        <div class="tab-content">

                            <div class="tab-pane fade show active" id="manual">
                                <form method="POST">
                                    <input type="hidden" name="tipo_creacion" value="manual">

                                    <div class="row g-3 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label form-label-rojo">
                                                Nombre completo <span class="text-danger">*</span>
                                            </label>
                                            <input type="text" class="form-control" id="manual_nombre" 
                                                   name="nombre_completo" 
                                                   placeholder="Ej: Juan Pérez, Dirección Académica..." required>
                                            <div class="form-text">Nombre que se mostrará en el sistema.</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label form-label-rojo">Usuario generado</label>
                                            <input type="text" class="form-control bg-light" id="manual_preview" 
                                                   value="..." readonly>
                                            <div class="form-text">Se genera del nombre (ej: <code>jperezn@ciencias.pe</code>).</div>
                                        </div>
                                    </div>

                                    <div class="row g-3 mb-4">
                                        <div class="col-md-6">
                                            <label class="form-label form-label-rojo">Contraseña <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="clave" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label form-label-rojo">Rol <span class="text-danger">*</span></label>
                                            <select name="rol" class="form-select" required>
                                                <option value="">Seleccionar...</option>
                                                <option value="admin">Administrador</option>
                                                <option value="profesor">Profesor</option>
                                                <option value="estudiante">Estudiante</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="text-end border-top pt-3">
                                        <button type="submit" class="btn btn-dark-custom">
                                            <i class="bi bi-check-lg"></i> Crear Usuario
                                        </button>
                                    </div>
                                </form>
                            </div>

                            <div class="tab-pane fade" id="estudiantes">
                                <p class="text-muted small">
                                    <i class="bi bi-info-circle"></i>
                                    Selecciona los estudiantes (puedes marcar varios o <b>todos</b>). Abajo verás los usuarios que se generarán.
                                </p>

                                <form method="POST" id="form_estudiantes_multi">
                                    <input type="hidden" name="tipo_creacion" value="estudiantes_multi">

                                    <div class="form-section shadow-sm">
                                        <h6 class="text-muted"><i class="bi bi-funnel"></i> Filtrar</h6>
                                        <div class="row g-2">
                                            <div class="col-md-6">
                                                <input type="text" id="busqueda_nombre" class="form-control" placeholder="Buscar nombre o apellido...">
                                            </div>
                                            <div class="col-md-3">
                                                <select id="filtro_grado" class="form-select">
                                                    <option value="">Todos los grados</option>
                                                    <?php foreach ($grados_unicos as $g): ?>
                                                        <option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <select id="filtro_paralelo" class="form-select">
                                                    <option value="">Todos los paralelos</option>
                                                    <?php foreach ($paralelos_unicos as $p): ?>
                                                        <option value="<?= htmlspecialchars($p) ?>"><?= htmlspecialchars($p) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="toolbar-lista">
                                        <div>
                                            <button type="button" class="btn btn-sm btn-primary-custom" id="btn-sel-todos-est">
                                                <i class="bi bi-check-all"></i> Seleccionar todos (visibles)
                                            </button>
                                            <button type="button" class="btn btn-sm btn-dark-custom" id="btn-desel-todos-est">
                                                <i class="bi bi-x-circle"></i> Quitar todos
                                            </button>
                                        </div>
                                        <span class="badge-contador" id="contador-seleccionados-est">0 seleccionados</span>
                                    </div>

                                    <div class="lista-scroll mb-3" id="lista_estudiantes">
                                        <?php foreach ($estudiantes_data as $est): ?>
                                            <label class="estudiante-item" 
                                                   data-id="<?= $est['id'] ?>"
                                                   data-nombre="<?= htmlspecialchars(strtolower($est['nombre'] . ' ' . $est['apellido'])) ?>"
                                                   data-grado="<?= htmlspecialchars($est['grado']) ?>"
                                                   data-paralelo="<?= htmlspecialchars($est['paralelo']) ?>">
                                                <input type="checkbox" name="estudiantes_ids[]" value="<?= $est['id'] ?>" class="chk-estudiante">
                                                <div class="info">
                                                    <div class="nombre"><?= htmlspecialchars($est['nombre_completo']) ?></div>
                                                    <div class="detalle"><?= htmlspecialchars($est['grado'] . ' ' . $est['paralelo']) ?></div>
                                                </div>
                                                <div>
                                                    <span class="user-preview"><?= htmlspecialchars($est['usuario_preview']) ?></span>
                                                </div>
                                            </label>
                                        <?php endforeach; ?>
                                        <?php if (empty($estudiantes_data)): ?>
                                            <div class="text-center text-muted py-4">No hay estudiantes activos.</div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label form-label-rojo">
                                            Contraseña para todos los seleccionados <span class="text-danger">*</span>
                                        </label>
                                        <input type="text" class="form-control" name="clave_multi_est" value="123456" required>
                                        <div class="form-text">Esta contraseña será la misma para todos los usuarios que se creen.</div>
                                    </div>

                                    <div class="mb-3">
                                        <h6 class="section-title mb-2">
                                            <i class="bi bi-list-check"></i> 
                                            Vista previa de usuarios a crear
                                        </h6>
                                        <div class="preview-resumen" id="preview_estudiantes">
                                            <div class="text-muted text-center py-3">Selecciona al menos un estudiante para ver la vista previa.</div>
                                        </div>
                                    </div>

                                    <div class="text-end border-top pt-3">
                                        <button type="submit" class="btn btn-dark-custom" id="btn_crear_est_multi" disabled>
                                            <i class="bi bi-check-lg"></i> Crear Usuarios Seleccionados
                                        </button>
                                    </div>
                                </form>
                            </div>

                            <div class="tab-pane fade" id="profesor">
                                <p class="text-muted small">
                                    <i class="bi bi-info-circle"></i>
                                    Selecciona los profesores (puedes marcar varios o <b>todos</b>). Abajo verás los usuarios que se generarán.
                                </p>

                                <form method="POST" id="form_profesores_multi">
                                    <input type="hidden" name="tipo_creacion" value="profesores_multi">

                                    <div class="toolbar-lista">
                                        <div>
                                            <button type="button" class="btn btn-sm btn-primary-custom" id="btn-sel-todos-prof">
                                                <i class="bi bi-check-all"></i> Seleccionar todos
                                            </button>
                                            <button type="button" class="btn btn-sm btn-dark-custom" id="btn-desel-todos-prof">
                                                <i class="bi bi-x-circle"></i> Quitar todos
                                            </button>
                                        </div>
                                        <span class="badge-contador" id="contador-seleccionados-prof">0 seleccionados</span>
                                    </div>

                                    <div class="lista-scroll mb-3">
                                        <?php foreach ($profesores_data as $prof): ?>
                                            <label class="estudiante-item prof-item" 
                                                   data-id="<?= $prof['id'] ?>">
                                                <input type="checkbox" name="profesores_ids[]" value="<?= $prof['id'] ?>" class="chk-profesor">
                                                <div class="info">
                                                    <div class="nombre"><?= htmlspecialchars($prof['nombre_completo']) ?></div>
                                                </div>
                                                <div>
                                                    <span class="user-preview"><?= htmlspecialchars($prof['usuario_preview']) ?></span>
                                                </div>
                                            </label>
                                        <?php endforeach; ?>
                                        <?php if (empty($profesores_data)): ?>
                                            <div class="text-center text-muted py-4">No hay profesores activos.</div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label form-label-rojo">
                                            Contraseña para todos los seleccionados <span class="text-danger">*</span>
                                        </label>
                                        <input type="text" class="form-control" name="clave_multi_prof" value="123456" required>
                                        <div class="form-text">Esta contraseña será la misma para todos los usuarios que se creen.</div>
                                    </div>

                                    <div class="mb-3">
                                        <h6 class="section-title mb-2">
                                            <i class="bi bi-list-check"></i> 
                                            Vista previa de usuarios a crear
                                        </h6>
                                        <div class="preview-resumen" id="preview_profesores">
                                            <div class="text-muted text-center py-3">Selecciona al menos un profesor para ver la vista previa.</div>
                                        </div>
                                    </div>

                                    <div class="text-end border-top pt-3">
                                        <button type="submit" class="btn btn-dark-custom" id="btn_crear_prof_multi" disabled>
                                            <i class="bi bi-check-lg"></i> Crear Usuarios Seleccionados
                                        </button>
                                    </div>
                                </form>
                            </div>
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

    <script>
        const estudiantesJSON = <?= json_encode(array_map(function($e) {
            return [
                'id' => (int)$e['id'],
                'nombre_completo' => $e['nombre_completo'],
                'grado' => $e['grado'],
                'paralelo' => $e['paralelo'],
                'usuario' => $e['usuario_preview']
            ];
        }, $estudiantes_data), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    
        const profesoresJSON = <?= json_encode(array_map(function($p) {
            return [
                'id' => (int)$p['id'],
                'nombre_completo' => $p['nombre_completo'],
                'usuario' => $p['usuario_preview']
            ];
        }, $profesores_data), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        (function() {
            'use strict';

            function initManual() {
                const manualNombre  = document.getElementById('manual_nombre');
                const manualPreview = document.getElementById('manual_preview');
                if (!manualNombre || !manualPreview) return;

                function limpiarTexto(txt) {
                    return txt.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]/g, '');
                }

                function generarUsuarioDesdeNombre(nombre) {
                    if (!nombre || !nombre.trim()) return '...';
                    const partes = nombre.trim().split(/\s+/);
                    if (partes.length < 2) {
                        const limpio = limpiarTexto(partes[0]);
                        return (limpio || 'usuario') + '@ciencias.pe';
                    }
                    const n = limpiarTexto(partes[0]);
                    const a = limpiarTexto(partes[1]);
                    if (!n) return '...';
                    if (!a) return (n || 'usuario') + '@ciencias.pe';
                    return n.charAt(0) + a + n.charAt(n.length - 1) + '@ciencias.pe';
                }

                manualNombre.addEventListener('input', function() {
                    manualPreview.value = generarUsuarioDesdeNombre(this.value);
                });
            }

            function initEstudiantesMulti() {
                const formEst = document.getElementById('form_estudiantes_multi');
                if (!formEst) return;

                const chksEst          = document.querySelectorAll('.chk-estudiante');
                const btnSelTodosEst   = document.getElementById('btn-sel-todos-est');
                const btnDeselTodosEst = document.getElementById('btn-desel-todos-est');
                const contadorEst      = document.getElementById('contador-seleccionados-est');
                const previewEst       = document.getElementById('preview_estudiantes');
                const btnCrearEst      = document.getElementById('btn_crear_est_multi');

                function actualizarPreviewEst() {
                    const seleccionados = Array.from(chksEst).filter(c => c.checked).map(c => parseInt(c.value));
                    const items = seleccionados.map(id => estudiantesJSON.find(e => e.id === id)).filter(Boolean);

                    if (contadorEst) contadorEst.textContent = `${items.length} seleccionado(s)`;

                    if (items.length === 0) {
                        if (previewEst) previewEst.innerHTML = '<div class="text-muted text-center py-3">Selecciona al menos un estudiante para ver la vista previa.</div>';
                        if (btnCrearEst) btnCrearEst.disabled = true;
                    } else {
                        if (previewEst) {
                            previewEst.innerHTML = items.map(e => `
                                <div class="preview-item">
                                    <div>
                                        <span class="nombre">${e.nombre_completo}</span>
                                        <span class="grado-secc">${e.grado} ${e.paralelo}</span>
                                    </div>
                                    <span class="user-preview">${e.usuario}</span>
                                </div>
                            `).join('');
                        }
                        if (btnCrearEst) btnCrearEst.disabled = false;
                    }

                    document.querySelectorAll('.estudiante-item').forEach(item => {
                        const chk = item.querySelector('.chk-estudiante');
                        if (chk && chk.checked) item.classList.add('selected');
                        else item.classList.remove('selected');
                    });
                }

                chksEst.forEach(chk => chk.addEventListener('change', actualizarPreviewEst));

                if (btnSelTodosEst) {
                    btnSelTodosEst.addEventListener('click', function() {
                        document.querySelectorAll('.estudiante-item').forEach(item => {
                            if (item.style.display !== 'none') {
                                const chk = item.querySelector('.chk-estudiante');
                                if (chk) chk.checked = true;
                            }
                        });
                        actualizarPreviewEst();
                    });
                }

                if (btnDeselTodosEst) {
                    btnDeselTodosEst.addEventListener('click', function() {
                        chksEst.forEach(c => c.checked = false);
                        actualizarPreviewEst();
                    });
                }

                const inputNombre    = document.getElementById('busqueda_nombre');
                const selectGrado    = document.getElementById('filtro_grado');
                const selectParalelo = document.getElementById('filtro_paralelo');

                function filtrarEst() {
                    const texto    = (inputNombre?.value || '').toLowerCase();
                    const grado    = selectGrado?.value || '';
                    const paralelo = selectParalelo?.value || '';

                    document.querySelectorAll('.estudiante-item').forEach(item => {
                        const n = item.getAttribute('data-nombre') || '';
                        const g = item.getAttribute('data-grado') || '';
                        const p = item.getAttribute('data-paralelo') || '';
                        const coincide = n.includes(texto)
                                      && (grado === ''    || g === grado)
                                      && (paralelo === '' || p === paralelo);
                        item.style.display = coincide ? '' : 'none';
                    });
                }

                if (inputNombre)    inputNombre.addEventListener('input', filtrarEst);
                if (selectGrado)    selectGrado.addEventListener('change', filtrarEst);
                if (selectParalelo) selectParalelo.addEventListener('change', filtrarEst);

                formEst.addEventListener('submit', function(e) {
                    const seleccionados = Array.from(chksEst).filter(c => c.checked);
                    if (seleccionados.length === 0) {
                        e.preventDefault();
                        alert('Debes seleccionar al menos un estudiante.');
                        return;
                    }
                    if (!confirm(`¿Crear usuarios para ${seleccionados.length} estudiante(s)?`)) {
                        e.preventDefault();
                    }
                });

                actualizarPreviewEst();
            }

            function initProfesoresMulti() {
                const formProf = document.getElementById('form_profesores_multi');
                if (!formProf) return;

                const chksProf          = document.querySelectorAll('.chk-profesor');
                const btnSelTodosProf   = document.getElementById('btn-sel-todos-prof');
                const btnDeselTodosProf = document.getElementById('btn-desel-todos-prof');
                const contadorProf      = document.getElementById('contador-seleccionados-prof');
                const previewProf       = document.getElementById('preview_profesores');
                const btnCrearProf      = document.getElementById('btn_crear_prof_multi');

                function actualizarPreviewProf() {
                    const seleccionados = Array.from(chksProf).filter(c => c.checked).map(c => parseInt(c.value));
                    const items = seleccionados.map(id => profesoresJSON.find(p => p.id === id)).filter(Boolean);

                    if (contadorProf) contadorProf.textContent = `${items.length} seleccionado(s)`;

                    if (items.length === 0) {
                        if (previewProf) previewProf.innerHTML = '<div class="text-muted text-center py-3">Selecciona al menos un profesor para ver la vista previa.</div>';
                        if (btnCrearProf) btnCrearProf.disabled = true;
                    } else {
                        if (previewProf) {
                            previewProf.innerHTML = items.map(p => `
                                <div class="preview-item">
                                    <div>
                                        <span class="nombre">${p.nombre_completo}</span>
                                    </div>
                                    <span class="user-preview">${p.usuario}</span>
                                </div>
                            `).join('');
                        }
                        if (btnCrearProf) btnCrearProf.disabled = false;
                    }

                    document.querySelectorAll('.prof-item').forEach(item => {
                        const chk = item.querySelector('.chk-profesor');
                        if (chk && chk.checked) item.classList.add('selected');
                        else item.classList.remove('selected');
                    });
                }

                chksProf.forEach(chk => chk.addEventListener('change', actualizarPreviewProf));

                if (btnSelTodosProf) {
                    btnSelTodosProf.addEventListener('click', function() {
                        chksProf.forEach(c => c.checked = true);
                        actualizarPreviewProf();
                    });
                }

                if (btnDeselTodosProf) {
                    btnDeselTodosProf.addEventListener('click', function() {
                        chksProf.forEach(c => c.checked = false);
                        actualizarPreviewProf();
                    });
                }

                formProf.addEventListener('submit', function(e) {
                    const seleccionados = Array.from(chksProf).filter(c => c.checked);
                    if (seleccionados.length === 0) {
                        e.preventDefault();
                        alert('Debes seleccionar al menos un profesor.');
                        return;
                    }
                    if (!confirm(`¿Crear usuarios para ${seleccionados.length} profesor(es)?`)) {
                        e.preventDefault();
                    }
                });

                actualizarPreviewProf();
            }

            function initTodo() {
                try {
                    initManual();
                    initEstudiantesMulti();
                    initProfesoresMulti();
                } catch (err) {
                    console.error('Error en la inicialización:', err);
                }
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initTodo);
            } else {
                initTodo();
            }
        })();
    </script>
</body>
</html>