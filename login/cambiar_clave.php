<?php
session_start();

// Si no hay sesión, fuera
if (!isset($_SESSION['rol'])) {
    header("Location: login.php");
    exit();
}

// ID del usuario en la tabla `usuarios`
if (isset($_SESSION['usuario_id_tabla'])) {
    $usuario_id_tabla = intval($_SESSION['usuario_id_tabla']);
} else {
    include_once "../config/db.php";
    $stmt = mysqli_prepare($conn, "SELECT id FROM usuarios WHERE usuario = ?");
    mysqli_stmt_bind_param($stmt, "s", $_SESSION['usuario']);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    $usuario_id_tabla = $row['id'] ?? 0;
}

// Si no hay ID válido, fuera
if (!$usuario_id_tabla) {
    header("Location: logout.php");
    exit();
}

// Si NO necesita cambiar la clave, va al dashboard
if (empty($_SESSION['debe_cambiar_clave'])) {
    $rol = strtolower($_SESSION['rol']);
    if ($rol === 'admin')           header("Location: ../admin/dashboard.php");
    elseif ($rol === 'profesor')    header("Location: ../docente/dashboard.php");
    elseif ($rol === 'estudiante')  header("Location: ../estudiante/dashboard.php");
    else                            header("Location: login.php");
    exit();
}

include_once "../config/db.php";

$error = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $clave_actual    = $_POST['clave_actual'] ?? '';
    $clave_nueva     = $_POST['clave_nueva'] ?? '';
    $clave_confirmar = $_POST['clave_confirmar'] ?? '';

    if (empty($clave_actual) || empty($clave_nueva) || empty($clave_confirmar)) {
        $error = "Todos los campos son obligatorios.";
    } elseif ($clave_nueva !== $clave_confirmar) {
        $error = "Las nuevas contraseñas no coinciden.";
    } elseif (strlen($clave_nueva) < 6) {
        $error = "La nueva contraseña debe tener al menos 6 caracteres.";
    } elseif ($clave_actual === $clave_nueva) {
        $error = "La nueva contraseña debe ser diferente a la actual.";
    } else {
        // Buscar el usuario por su ID real de la tabla usuarios
        $stmt = mysqli_prepare($conn, "SELECT clave FROM usuarios WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $usuario_id_tabla);
        mysqli_stmt_execute($stmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$user) {
            $error = "Usuario no encontrado (ID: $usuario_id_tabla). Contacta al administrador.";
        } elseif (!password_verify($clave_actual, $user['clave'])) {
            $error = "La contraseña actual es incorrecta.";
        } else {
            $nueva_hash = password_hash($clave_nueva, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "
                UPDATE usuarios 
                SET clave = ?, 
                    debe_cambiar_clave = 0,
                    fecha_modificacion = NOW(),
                    usuario_modificacion = ?
                WHERE id = ?
            ");
            mysqli_stmt_bind_param($stmt, "sii", $nueva_hash, $usuario_id_tabla, $usuario_id_tabla);

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                $_SESSION['debe_cambiar_clave'] = 0;

                $rol = strtolower($_SESSION['rol']);
                if ($rol === 'admin')           header("Location: ../admin/dashboard.php");
                elseif ($rol === 'profesor')    header("Location: ../docente/dashboard.php");
                elseif ($rol === 'estudiante')  header("Location: ../estudiante/dashboard.php");
                exit();
            } else {
                $error = "Error al actualizar: " . mysqli_error($conn);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Cambiar Contraseña - Colegio Ciencias</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        /* 🆕 Fondo blanco */
        body {
            min-height: 100vh;
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', sans-serif;
            padding: 20px;
        }

        .card-clave {
            background: #fff;
            border-radius: 15px;
            box-shadow: 0 15px 40px rgba(0,0,0,0.12);
            border: 1px solid #f0f0f0;
            max-width: 480px;
            width: 100%;
            border-top: 5px solid #c1121f;
        }

        .card-clave .card-header {
            background: transparent;
            border-bottom: 1px solid #eee;
            padding: 25px 30px 15px;
        }

        .card-clave h3 {
            color: #0d0d0d;
            font-weight: 700;
            margin: 0;
        }

        .card-clave .subtitle {
            color: #666;
            font-size: 0.9rem;
            margin-top: 5px;
        }

        .card-clave .card-body {
            padding: 25px 30px 30px;
        }

        .icon-shield {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #c1121f 0%, #780000 100%);
            color: #fff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 15px;
            flex-shrink: 0;
        }

        .alert-info-custom {
            background-color: #fff5f5;
            border-left: 4px solid #c1121f;
            color: #0d0d0d;
            padding: 12px 15px;
            border-radius: 6px;
            font-size: 0.88rem;
        }

        .form-control:focus {
            border-color: #c1121f;
            box-shadow: 0 0 0 0.2rem rgba(193, 18, 31, 0.2);
        }

        /* 🆕 Contenedor con ícono del ojito */
        .input-password-wrapper {
            position: relative;
        }
        .input-password-wrapper .form-control {
            padding-right: 45px;
        }
        .toggle-password-btn {
            position: absolute;
            right: 0;
            top: 0;
            height: 100%;
            width: 45px;
            border: none;
            background: transparent;
            color: #999;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            transition: color 0.2s;
            z-index: 10;
        }
        .toggle-password-btn:hover {
            color: #c1121f;
        }
        .toggle-password-btn:focus {
            outline: none;
        }

        .btn-danger-custom {
            background: linear-gradient(135deg, #c1121f 0%, #780000 100%);
            border: none;
            color: #fff;
            font-weight: 600;
            padding: 10px 20px;
            transition: all 0.25s;
        }
        .btn-danger-custom:hover {
            background: linear-gradient(135deg, #780000 0%, #0d0d0d 100%);
            color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 5px 15px rgba(193,18,31,0.3);
        }

        .logout-link {
            color: #999;
            font-size: 0.85rem;
            text-decoration: none;
        }
        .logout-link:hover {
            color: #c1121f;
        }
    </style>
</head>
<body>
    <div class="card card-clave">
        <div class="card-header">
            <div class="d-flex align-items-center gap-3">
                <div class="icon-shield">
                    <i class="bi bi-shield-lock-fill"></i>
                </div>
                <div>
                    <h3>Cambio de Contraseña</h3>
                    <div class="subtitle">Por seguridad, debes cambiar tu contraseña antes de continuar.</div>
                </div>
            </div>
        </div>
        <div class="card-body">
            <div class="alert-info-custom mb-4">
                <i class="bi bi-info-circle-fill me-1" style="color: #c1121f;"></i>
                <strong>Importante:</strong> Esta es tu primera vez ingresando. Elige una contraseña segura de al menos 6 caracteres.
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger py-2">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <!-- Contraseña Actual -->
                <div class="mb-3">
                    <label class="form-label fw-semibold">
                        <i class="bi bi-key-fill"></i> Contraseña Actual
                    </label>
                    <div class="input-password-wrapper">
                        <input type="password" 
                               name="clave_actual" 
                               id="clave_actual"
                               class="form-control" 
                               required 
                               autofocus>
                        <button type="button" 
                                class="toggle-password-btn" 
                                data-target="clave_actual"
                                title="Mostrar/Ocultar contraseña">
                            <i class="bi bi-eye-slash"></i>
                        </button>
                    </div>
                </div>

                <!-- Nueva Contraseña -->
                <div class="mb-3">
                    <label class="form-label fw-semibold">
                        <i class="bi bi-shield-lock-fill"></i> Nueva Contraseña
                    </label>
                    <div class="input-password-wrapper">
                        <input type="password" 
                               name="clave_nueva" 
                               id="clave_nueva"
                               class="form-control" 
                               required 
                               minlength="6">
                        <button type="button" 
                                class="toggle-password-btn" 
                                data-target="clave_nueva"
                                title="Mostrar/Ocultar contraseña">
                            <i class="bi bi-eye-slash"></i>
                        </button>
                    </div>
                    <div class="form-text">Mínimo 6 caracteres.</div>
                </div>

                <!-- Confirmar Contraseña -->
                <div class="mb-4">
                    <label class="form-label fw-semibold">
                        <i class="bi bi-shield-check"></i> Confirmar Nueva Contraseña
                    </label>
                    <div class="input-password-wrapper">
                        <input type="password" 
                               name="clave_confirmar" 
                               id="clave_confirmar"
                               class="form-control" 
                               required 
                               minlength="6">
                        <button type="button" 
                                class="toggle-password-btn" 
                                data-target="clave_confirmar"
                                title="Mostrar/Ocultar contraseña">
                            <i class="bi bi-eye-slash"></i>
                        </button>
                    </div>
                </div>

                <div class="d-grid mb-3">
                    <button type="submit" class="btn btn-danger-custom">
                        <i class="bi bi-check-circle me-1"></i> Cambiar Contraseña
                    </button>
                </div>

                <div class="text-center">
                    <a href="logout.php" class="logout-link">
                        <i class="bi bi-box-arrow-right"></i> Cerrar sesión
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- 🆕 Script para mostrar/ocultar contraseñas -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const toggleButtons = document.querySelectorAll('.toggle-password-btn');

            toggleButtons.forEach(btn => {
                btn.addEventListener('click', function() {
                    const targetId = this.getAttribute('data-target');
                    const input = document.getElementById(targetId);
                    const icon = this.querySelector('i');

                    if (!input) return;

                    if (input.type === 'password') {
                        input.type = 'text';
                        icon.classList.remove('bi-eye-slash');
                        icon.classList.add('bi-eye');
                        this.style.color = '#c1121f';
                    } else {
                        input.type = 'password';
                        icon.classList.remove('bi-eye');
                        icon.classList.add('bi-eye-slash');
                        this.style.color = '#999';
                    }
                });
            });
        });
    </script>
</body>
</html>