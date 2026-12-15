<?php
// Datos extraídos de tu captura de Hostinger
$host = "localhost";
$usuario = "u238692109_software1";  // Tu usuario real
$clave = "GsmKcAJDRRp9NkE";            // La contraseña que aparece en la imagen
$bd = "u238692109_coleciencias"; // El nombre completo de la base de datos

// Crear la conexión
$conn = new mysqli($host, $usuario, $clave, $bd);

// Verificar si hubo error
if ($conn->connect_error) {
    die("Error de conexión: " . $conn->connect_error);
}

// Configurar caracteres para que se vean bien las tildes y ñ
$conn->set_charset("utf8");

?>