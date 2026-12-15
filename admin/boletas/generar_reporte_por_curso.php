<?php
session_start();

if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

include_once "../../config/db.php";
require_once '../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

if (!$conn) {
    die("Error de conexión a la base de datos.");
}

if (!isset($_POST['materia']) || !isset($_POST['grado']) || !isset($_POST['paralelo']) || !isset($_POST['bimestre'])) {
    die("Faltan datos para generar el PDF.");
}

$materia_seleccionada = mysqli_real_escape_string($conn, $_POST['materia']);
$grado_seleccionado = mysqli_real_escape_string($conn, $_POST['grado']);
$paralelo_seleccionado = mysqli_real_escape_string($conn, $_POST['paralelo']);
$bimestre_seleccionado = (int) $_POST['bimestre'];

// --- NUEVO: RECIBIR EL AÑO LECTIVO ---
$anio_lectivo = isset($_POST['anio']) ? (int)$_POST['anio'] : (int)date("Y");

if ($bimestre_seleccionado < 1 || $bimestre_seleccionado > 4) {
    die("El bimestre seleccionado no es válido.");
}

$nota_columna = "nota_b{$bimestre_seleccionado}";
$nl_columna = "nl_b{$bimestre_seleccionado}";
$conclusion_columna = "conclusion_descriptiva_b{$bimestre_seleccionado}";
$bimestre_display = "{$bimestre_seleccionado}º BIMESTRE";

// --- CONSULTA ACTUALIZADA CON HISTORIAL Y AÑO LECTIVO ---
$sql_datos = "
    SELECT
        e.nombre,
        e.apellido,
        n.`{$nota_columna}` AS nota,
        n.`{$nl_columna}` AS clasificacion,
        n.`{$conclusion_columna}` AS observacion
    FROM estudiantes e
    LEFT JOIN notas n 
        ON e.id = n.estudiante_id 
        AND n.anio_lectivo = ?
    LEFT JOIN materias m 
        ON n.materia_id = m.id
    LEFT JOIN estudiante_historial h 
        ON e.id = h.estudiante_id AND h.anio_lectivo = ?
    WHERE 
        COALESCE(h.grado, e.grado) = ? 
        AND COALESCE(h.paralelo, e.paralelo) = ? 
        AND m.nombre = ?
        AND e.estado = 'activo'
    ORDER BY e.apellido, e.nombre
";

$stmt_datos = mysqli_prepare($conn, $sql_datos);
// Se envían los años dos veces (para notas y para historial)
mysqli_stmt_bind_param($stmt_datos, "iisss", $anio_lectivo, $anio_lectivo, $grado_seleccionado, $paralelo_seleccionado, $materia_seleccionada);
mysqli_stmt_execute($stmt_datos);
$res_datos = mysqli_stmt_get_result($stmt_datos);
$estudiantes_con_notas = mysqli_fetch_all($res_datos, MYSQLI_ASSOC);
mysqli_stmt_close($stmt_datos);

if (empty($estudiantes_con_notas)) {
    die("No se encontraron estudiantes o notas para el año seleccionado.");
}

$html = '
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: "Helvetica", Arial, sans-serif; font-size: 12px; color: #333; }
        .header { text-align: center; margin-bottom: 20px; border-bottom: 3px solid #C00000; padding-bottom: 10px; }
        .header h1 { margin: 0; color: #C00000; font-size: 22px; text-transform: uppercase; }
        .header p { margin: 5px 0 0 0; font-size: 12px; color: #666; }
        
        .info-box { width: 100%; margin-bottom: 20px; background-color: #f9f9f9; border: 1px solid #ddd; border-radius: 5px; padding: 10px; }
        .info-table { width: 100%; border-collapse: collapse; }
        .info-table td { padding: 5px; font-size: 12px; }
        .info-table .label { font-weight: bold; color: #C00000; width: 15%; }
        .info-table .value { font-weight: bold; color: #000; width: 35%; }

        .data-table { width: 100%; border-collapse: collapse; margin-top: 10px; margin-bottom: 20px; }
        .data-table th { background-color: #222; color: #fff; padding: 10px; text-align: center; font-size: 11px; text-transform: uppercase; border: 1px solid #444; }
        .data-table td { padding: 8px; border: 1px solid #ccc; font-size: 11px; text-align: center; }
        .data-table td.nombre { text-align: left; }
        .data-table tr:nth-child(even) { background-color: #f2f2f2; }
        
        .nota-baja { color: #C00000; font-weight: bold; }
        .nota-alta { font-weight: bold; }
    </style>
</head>
<body>

    <div class="header">
        <h1>Reporte de Calificaciones</h1>
        <p>' . htmlspecialchars($bimestre_display) . ' ' . $anio_lectivo . '</p>
    </div>

    <div class="info-box">
        <table class="info-table">
            <tr>
                <td class="label">MATERIA:</td>
                <td class="value">' . htmlspecialchars($materia_seleccionada) . '</td>
                <td class="label">CURSO:</td>
                <td class="value">' . htmlspecialchars($grado_seleccionado . " " . $paralelo_seleccionado) . '</td>
            </tr>
            <tr>
                <td class="label">TOTAL ALUMNOS:</td>
                <td class="value">' . count($estudiantes_con_notas) . '</td>
                <td class="label">FECHA GENERACIÓN:</td>
                <td class="value">' . date('d/m/Y H:i') . '</td>
            </tr>
        </table>
    </div>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 40%;">Apellidos y Nombres</th>
                <th style="width: 15%;">Nota</th>
                <th style="width: 15%;">NL</th>
                <th style="width: 30%;">Observación</th>
            </tr>
        </thead>
        <tbody>';

foreach ($estudiantes_con_notas as $estudiante) {
    $nombre_completo = htmlspecialchars($estudiante['apellido'] . ' ' . $estudiante['nombre']);
    $nota_num = is_numeric($estudiante['nota']) ? number_format((float)$estudiante['nota'], 0, '', '') : '';
    $clasificacion = htmlspecialchars($estudiante['clasificacion'] ?? '');
    $observacion = htmlspecialchars($estudiante['observacion'] ?? '');

    $clase_nota = 'nota-alta';
    if (is_numeric($nota_num) && (int)$nota_num < 11) {
        $clase_nota = 'nota-baja';
    }

    $html .= '
            <tr>
                <td class="nombre">' . $nombre_completo . '</td>
                <td class="' . $clase_nota . '">' . $nota_num . '</td>
                <td>' . $clasificacion . '</td>
                <td>' . $observacion . '</td>
            </tr>';
}

$html .= '
        </tbody>
    </table>

</body>
</html>';

$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', true);
// Forzar UTF-8 para las tildes y la ñ
$options->set('defaultFont', 'Helvetica'); 
$dompdf = new Dompdf($options);

$dompdf->loadHtml($html, 'UTF-8');

$dompdf->setPaper('A4', 'portrait');

$dompdf->render();

$filename_base = str_replace(' ', ' ', $materia_seleccionada . ' ' . $grado_seleccionado . ' ' . $paralelo_seleccionado . ' - ' . $bimestre_seleccionado . ' Bimestre (' . $anio_lectivo . ')');
$dompdf->stream('Reporte ' . $filename_base . '.pdf', array("Attachment" => false));

mysqli_close($conn);