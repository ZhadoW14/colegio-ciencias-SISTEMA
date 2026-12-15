<?php
session_start();

// ================================================================
// CONFIGURACIÓN DE LA BASE DE DATOS
// ================================================================
$configFile = __DIR__ . '/../config/db.php';

if (file_exists($configFile)) {
    include $configFile;
} else {
    $configFile = __DIR__ . '/../../config/db.php';
    if (file_exists($configFile)) {
        include $configFile;
    } else {
        die("Error: No se pudo encontrar el archivo de configuración de la base de datos.");
    }
}

$error = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $usuario = trim($_POST['usuario'] ?? '');
    $clave   = $_POST['clave'] ?? '';

    if (!empty($usuario) && !empty($clave)) {
        $sql = "SELECT u.id, u.usuario, u.clave, u.rol, 
                       u.estudiante_id, u.profesor_id, 
                       u.estado AS usuario_estado,
                       u.debe_cambiar_clave,
                       e.nombre AS estudiante_nombre, 
                       e.apellido AS estudiante_apellido,
                       e.estado AS estudiante_estado,
                       p.nombres AS profesor_nombres, 
                       p.apellidos AS profesor_apellidos,
                       p.estado AS profesor_estado
                FROM usuarios u 
                LEFT JOIN estudiantes e ON u.estudiante_id = e.id 
                LEFT JOIN profesores  p ON u.profesor_id = p.id 
                WHERE u.usuario = ?";

        $stmt = mysqli_prepare($conn, $sql);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $usuario);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);

            if ($user = mysqli_fetch_assoc($result)) {

                // ================================================================
                // 🔒 VALIDACIONES DE ESTADO
                // ================================================================
                $estado_usuario = strtolower($user['usuario_estado'] ?? 'activo');
                if ($estado_usuario !== 'activo') {
                    $error = "Tu cuenta está desactivada. Contacta al administrador.";
                }
                elseif (!empty($user['estudiante_id'])) {
                    $est_estado = strtolower($user['estudiante_estado'] ?? 'activo');
                    if ($est_estado !== 'activo') {
                        $error = "Tu cuenta de estudiante está " . htmlspecialchars($est_estado) . 
                                 ". Contacta al administrador.";
                    }
                }
                elseif (!empty($user['profesor_id'])) {
                    $prof_estado = strtolower($user['profesor_estado'] ?? 'activo');
                    if ($prof_estado !== 'activo') {
                        $error = "Tu cuenta de docente está " . htmlspecialchars($prof_estado) . 
                                 ". Contacta al administrador.";
                    }
                }

                // ================================================================
                // 🔑 VALIDAR CONTRASEÑA
                // ================================================================
                if (empty($error)) {
                    if (password_verify($clave, $user['clave'])) {

                        $_SESSION['usuario_id_tabla'] = $user['id'];
                        $_SESSION['usuario']          = $user['usuario'];
                        $_SESSION['rol']              = strtolower($user['rol']);

                        if (!empty($user['estudiante_id'])) {
                            $_SESSION['estudiante_id']   = $user['estudiante_id'];
                            $_SESSION['id']              = $user['estudiante_id'];
                            $_SESSION['nombre_completo'] = $user['estudiante_nombre'] . ' ' . $user['estudiante_apellido'];
                        } elseif (!empty($user['profesor_id'])) {
                            $_SESSION['profesor_id']     = $user['profesor_id'];
                            $_SESSION['id']              = $user['profesor_id'];
                            $_SESSION['nombre_completo'] = $user['profesor_nombres'] . ' ' . $user['profesor_apellidos'];
                        } else {
                            $_SESSION['id']              = $user['id'];
                            $_SESSION['nombre_completo'] = $user['usuario'];
                        }

                        $_SESSION['debe_cambiar_clave'] = intval($user['debe_cambiar_clave'] ?? 0);

                        if ($_SESSION['debe_cambiar_clave'] === 1 && $_SESSION['rol'] !== 'admin') {
                            header("Location: cambiar_clave.php");
                            exit();
                        }

                        switch ($_SESSION['rol']) {
                            case 'estudiante':
                                header("Location: ../estudiante/dashboard.php");
                                exit();
                            case 'profesor':
                                header("Location: ../docente/dashboard.php");
                                exit();
                            case 'admin':
                                header("Location: ../admin/dashboard.php");
                                exit();
                            default:
                                session_destroy();
                                header("Location: login.php");
                                exit();
                        }

                    } else {
                        $error = "Contraseña incorrecta";
                    }
                }

            } else {
                $error = "Usuario no encontrado";
            }

            mysqli_stmt_close($stmt);
        } else {
            $error = "Error en la consulta";
        }
    } else {
        $error = "Por favor, complete todos los campos";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Login - I.E.P. CIENCIAS - TACNA</title>
    <link rel="icon" href="../principal_colegio.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary-red: #d32f2f;
            --dark-red: #b71c1c;
            --light-red: #ffcdd2;
            --accent: #ffeb3b;
            --text-dark: #2c3e50;
            --white: #ffffff;
        }

        * {
            box-sizing: border-box;
        }

        html, body {
            width: 100%;
            overflow-x: hidden;
        }

        body {
            background: linear-gradient(rgba(0, 0, 0, 0.6), rgba(138, 20, 20, 0.6)), 
                        url('login.jpg'); 
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            background-attachment: fixed;
            min-height: 100vh;
            min-height: 100dvh; /* Para móviles con barra de navegación */
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Poppins', sans-serif;
            margin: 0;
            padding: 15px;
        }
        
        .login-wrapper {
            width: 100%;
            max-width: 900px;
            display: flex;
            background: rgba(255, 255, 255, 0.97); 
            border-radius: 20px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.5); 
            overflow: hidden;
            min-height: 550px;
            animation: slideUp 0.8s ease-out;
            backdrop-filter: blur(5px);
        }

        .login-info {
            flex: 1;
            background: linear-gradient(to bottom right, var(--dark-red), var(--primary-red));
            color: var(--white);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 40px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .login-info::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background-image: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.05'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }

        .school-logo-img {
            width: 150px;
            height: 150px;
            object-fit: contain;
            background: white;
            border-radius: 50%;
            padding: 10px;
            margin-bottom: 20px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.2);
            border: 4px solid var(--accent);
            z-index: 1;
        }

        .school-name {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 10px;
            text-transform: uppercase;
            letter-spacing: 1px;
            z-index: 1;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
            line-height: 1.2;
        }

        .welcome-text {
            font-size: 1rem;
            opacity: 0.9;
            z-index: 1;
            margin: 0;
        }

        .login-form-container {
            flex: 1;
            padding: 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: transparent;
            min-width: 0;
        }

        .form-title {
            color: var(--dark-red);
            font-weight: 700;
            font-size: 1.8rem;
            margin-bottom: 25px;
            text-align: center;
            border-bottom: 3px solid var(--light-red);
            padding-bottom: 10px;
            display: inline-block;
            align-self: center;
        }

        .form-label {
            font-size: 0.85rem;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
        }

        .form-control {
            border: 2px solid #e5e5e5;
            border-radius: 0 10px 10px 0;
            padding: 12px 16px;
            height: 52px;
            font-size: 1.05rem;
            color: var(--text-dark);
            transition: all 0.3s;
        }

        .form-control::placeholder {
            color: #aaa;
            font-size: 0.95rem;
        }

        .form-control:focus {
            border-color: var(--primary-red);
            box-shadow: 0 0 0 0.2rem rgba(211, 47, 47, 0.15);
        }

        .input-group-text {
            background: #f8f9fa;
            border: 2px solid #e5e5e5;
            border-right: none;
            border-radius: 10px 0 0 10px;
            color: var(--primary-red);
            height: 52px;
            min-width: 52px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 14px;
            font-size: 1.1rem;
        }

        .input-group .form-control {
            border-left: none;
            height: 52px;
        }

        .input-group .form-control:focus {
            border-left: none;
        }

        .input-group .toggle-password {
            height: 52px;
            min-width: 52px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 14px;
            cursor: pointer;
            background: #f8f9fa;
            border: 2px solid #e5e5e5;
            border-left: none;
            border-radius: 0 10px 10px 0;
            color: var(--primary-red);
            font-size: 1.1rem;
            transition: background 0.2s;
        }

        .input-group .toggle-password:hover {
            background: #ffeaea;
        }

        .btn-login {
            background: linear-gradient(to right, var(--dark-red), var(--primary-red));
            border: none;
            height: 52px;
            border-radius: 10px;
            color: white;
            font-weight: 600;
            font-size: 1.1rem;
            letter-spacing: 1px;
            margin-top: 15px;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(211, 47, 47, 0.4);
            color: white;
        }

        .alert-custom {
            border-radius: 10px;
            font-size: 0.9rem;
        }

        .footer-copy {
            text-align: center;
            margin-top: 20px;
            font-size: 0.8rem;
            color: #666;
            font-weight: 500;
            line-height: 1.4;
        }

        /* ============================================
           RESPONSIVE - TABLET
           ============================================ */
        @media (max-width: 992px) {
            .login-wrapper {
                max-width: 750px;
            }
            .login-info {
                padding: 30px 20px;
            }
            .school-logo-img {
                width: 120px;
                height: 120px;
            }
            .school-name {
                font-size: 1.5rem;
            }
            .login-form-container {
                padding: 30px;
            }
        }

        /* ============================================
           RESPONSIVE - MÓVIL
           ============================================ */
        @media (max-width: 768px) {
            body {
                padding: 10px;
                align-items: flex-start;
                padding-top: 20px;
                padding-bottom: 20px;
            }

            .login-wrapper {
                flex-direction: column;
                min-height: auto;
                border-radius: 16px;
            }

            .login-info {
                padding: 25px 20px 20px;
                flex: none;
            }

            .school-logo-img {
                width: 80px;
                height: 80px;
                margin-bottom: 12px;
                padding: 6px;
                border-width: 3px;
            }

            .school-name {
                font-size: 1.2rem;
                margin-bottom: 6px;
                letter-spacing: 0.5px;
            }

            .welcome-text {
                font-size: 0.8rem;
            }

            .login-form-container {
                padding: 25px 20px 25px;
                flex: none;
            }

            .form-title {
                font-size: 1.4rem;
                margin-bottom: 20px;
                padding-bottom: 8px;
            }

            .form-label {
                font-size: 0.78rem;
            }

            .form-control,
            .input-group .form-control {
                height: 46px;
                font-size: 0.95rem;
                padding: 10px 12px;
            }

            .form-control::placeholder {
                font-size: 0.85rem;
            }

            .input-group-text,
            .input-group .toggle-password {
                height: 46px;
                min-width: 46px;
                padding: 0 10px;
                font-size: 1rem;
            }

            .btn-login {
                height: 46px;
                font-size: 1rem;
            }

            .footer-copy {
                margin-top: 15px;
                font-size: 0.72rem;
            }

            .alert-custom {
                font-size: 0.8rem;
                padding: 10px 12px;
            }

            .mb-4 {
                margin-bottom: 1rem !important;
            }
        }

        /* ============================================
           RESPONSIVE - MÓVIL PEQUEÑO
           ============================================ */
        @media (max-width: 400px) {
            body {
                padding: 8px;
                padding-top: 12px;
            }

            .login-info {
                padding: 20px 15px 15px;
            }

            .school-logo-img {
                width: 65px;
                height: 65px;
                margin-bottom: 10px;
            }

            .school-name {
                font-size: 1.05rem;
            }

            .welcome-text {
                font-size: 0.72rem;
            }

            .login-form-container {
                padding: 20px 15px;
            }

            .form-title {
                font-size: 1.2rem;
                margin-bottom: 16px;
            }

            .form-control,
            .input-group .form-control {
                height: 44px;
                font-size: 0.9rem;
            }

            .input-group-text,
            .input-group .toggle-password {
                height: 44px;
                min-width: 44px;
                padding: 0 8px;
                font-size: 0.9rem;
            }

            .btn-login {
                height: 44px;
                font-size: 0.95rem;
            }
        }

        /* ============================================
           MÓVIL EN HORIZONTAL (poco alto)
           ============================================ */
        @media (max-height: 600px) and (orientation: landscape) {
            body {
                align-items: flex-start;
                padding-top: 10px;
                padding-bottom: 10px;
            }

            .login-wrapper {
                flex-direction: row;
                min-height: auto;
            }

            .login-info {
                padding: 20px 15px;
                flex: 0.8;
            }

            .school-logo-img {
                width: 70px;
                height: 70px;
                margin-bottom: 10px;
            }

            .school-name {
                font-size: 1.1rem;
            }

            .welcome-text {
                font-size: 0.75rem;
            }

            .login-form-container {
                padding: 20px;
                flex: 1.2;
            }

            .form-title {
                font-size: 1.3rem;
                margin-bottom: 15px;
            }

            .form-control,
            .input-group .form-control,
            .input-group-text,
            .input-group .toggle-password,
            .btn-login {
                height: 44px;
            }

            .footer-copy {
                margin-top: 10px;
                font-size: 0.7rem;
            }
        }

        @keyframes slideUp {
            from { transform: translateY(50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
    </style>
</head>
<body>

    <div class="login-wrapper">
        <div class="login-info">
            <img src="logo_colegio.jpg" 
                 alt="Insignia I.E.P. Ciencias" 
                 class="school-logo-img"
                 onerror="this.src='https://cdn-icons-png.flaticon.com/512/2997/2997322.png'"> 
            
            <h1 class="school-name">I.E.P. CIENCIAS<br>TACNA</h1>
            <p class="welcome-text">Bienvenido al Sistema de Gestión Académica (SGA)</p>
        </div>

        <div class="login-form-container">
            <h2 class="form-title">Iniciar Sesión</h2>
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-custom alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="mb-4">
                    <label for="usuario" class="form-label text-muted fw-bold">USUARIO</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-user"></i></span>
                        <input type="text" class="form-control" id="usuario" name="usuario" 
                               placeholder="Ingrese su usuario"
                               autocomplete="username"
                               value="<?php echo isset($_POST['usuario']) ? htmlspecialchars($_POST['usuario']) : ''; ?>" required>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="clave" class="form-label text-muted fw-bold">CONTRASEÑA</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" class="form-control" id="clave" name="clave" 
                               placeholder="Ingrese su contraseña"
                               autocomplete="current-password" required>
                        <span class="toggle-password">
                            <i class="fas fa-eye"></i>
                        </span>
                    </div>
                </div>

                <button type="submit" class="btn btn-login w-100">
                    INGRESAR <i class="fas fa-arrow-right ms-2"></i>
                </button>
            </form>

            <div class="footer-copy">
                &copy; <?php echo date('Y'); ?> I.E.P. Ciencias - Tacna<br>
                <small>Plataforma Educativa Segura</small>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const togglePassword = document.querySelector('.toggle-password');
            const passwordInput = document.getElementById('clave');
            const icon = togglePassword.querySelector('i');

            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                icon.classList.toggle('fa-eye');
                icon.classList.toggle('fa-eye-slash');
            });
        });
    </script>
</body>
</html>