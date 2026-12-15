<?php
session_start();

// Verificar si hay una sesión activa antes de destruirla
if (session_status() === PHP_SESSION_ACTIVE) {
    session_unset();
    session_destroy();
}

// Limpiar cualquier cookie de sesión
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time()-3600, '/');
}

// Redirección principal con fallback
if (!headers_sent()) {
    header("Location: login.php");
    exit();
} else {
    // Fallback con JavaScript si los headers ya fueron enviados
    echo '<script>window.location.href = "login.php";</script>';
    exit();
}
?>