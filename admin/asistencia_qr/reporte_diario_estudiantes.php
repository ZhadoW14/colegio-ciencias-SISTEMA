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

$grado    = isset($_POST['grado']) ? trim($_POST['grado']) : '';
$paralelo = isset($_POST['paralelo']) ? trim($_POST['paralelo']) : '';

$fecha_raw = $_POST['fecha'] ?? ($_POST['fecha_inicio'] ?? date('Y-m-d'));
$ts_fecha  = strtotime($fecha_raw);
if (!$ts_fecha) {
    $ts_fecha = strtotime(date('Y-m-d'));
}
$fecha = date('Y-m-d', $ts_fecha); 

$hora_entrada_establecida = "07:50:00";

if (empty($grado) || empty($paralelo)) {
    die("Debe seleccionar un grado y paralelo.");
}

$query_estudiantes = "SELECT id, nombre, apellido FROM estudiantes 
                      WHERE grado = ? AND paralelo = ? AND estado = 'activo' 
                      ORDER BY apellido, nombre";
$stmt = mysqli_prepare($conn, $query_estudiantes);
mysqli_stmt_bind_param($stmt, "ss", $grado, $paralelo);
mysqli_stmt_execute($stmt);
$result_estudiantes = mysqli_stmt_get_result($stmt);

$html = '
<html><head><meta charset="UTF-8"><style>
    @page { margin: 15px; }
    body { font-family: "Helvetica", "Arial", sans-serif; font-size: 9pt; }
    .header { text-align: center; margin-bottom: 20px; }
    .header h1 { color: #dc3545; font-size: 16pt; margin: 0; }
    .header p { margin: 2px 0; font-size: 10pt; color: #555; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { border: 1px solid #333; padding: 6px; text-align: center; }
    th { background-color: #dc3545; color: white; font-size: 8.5pt; }
    .col-nombre { text-align: left; }
    .txt-tarde { color: #f57f17; font-weight: bold; }
    .txt-falta { color: #c62828; font-weight: bold; }
    .txt-just { color: #1565c0; font-weight: bold; }
    .txt-presente { color: #2e7d32; font-weight: bold; }
    .txt-sin { color: #9e9e9e; }
</style></head><body>';

$html .= '<div class="header">
    <h1>REPORTE DIARIO DE ASISTENCIA</h1>
    <p>Grado: ' . htmlspecialchars($grado) . ' - Paralelo: ' . htmlspecialchars($paralelo) . '</p>
    <p>Fecha: ' . date('d/m/Y', strtotime($fecha)) . ' | Hora de entrada: ' . $hora_entrada_establecida . '</p>
</div>';

$html .= '<table><thead><tr>
    <th width="5%">N°</th><th width="40%" class="col-nombre">Estudiante</th>
    <th>Estado</th><th>Hora Ingreso</th><th>Min. Tardanza</th>
</tr></thead><tbody>';

$contador = 1;
while ($est = mysqli_fetch_assoc($result_estudiantes)) {
    $q_asist = "SELECT hora_ingreso, estado FROM asistencias 
                WHERE estudiante_id = ? AND tipo = 'estudiante' AND fecha = ?";
    $stmt_a = mysqli_prepare($conn, $q_asist);
    mysqli_stmt_bind_param($stmt_a, "is", $est['id'], $fecha);
    mysqli_stmt_execute($stmt_a);
    $res_a = mysqli_stmt_get_result($stmt_a);
    $asist = mysqli_fetch_assoc($res_a);
    mysqli_stmt_close($stmt_a);

    $estado_mostrar = 'No registro QR';
    $clase = 'txt-sin';
    $minutos_tarde = 0;
    $hora_qr = '--:--';

    if ($asist) {
        $estado_db = trim($asist['estado']);
        $hora_qr = !empty($asist['hora_ingreso']) && $asist['hora_ingreso'] != '00:00:00'
                    ? date('H:i', strtotime($asist['hora_ingreso']))
                    : '--:--';

        if ($estado_db === 'Justificado') {
            $estado_mostrar = 'Justificado';
            $clase = 'txt-just';
        } elseif ($estado_db === 'Falto') {
            $estado_mostrar = 'Faltó';
            $clase = 'txt-falta';
        } elseif ($hora_qr !== '--:--') {
            $timestamp_ingreso = strtotime($asist['hora_ingreso']);
            $timestamp_entrada = strtotime($hora_entrada_establecida);

            if ($timestamp_ingreso > $timestamp_entrada) {
                $minutos_tarde = (int)floor(($timestamp_ingreso - $timestamp_entrada) / 60);
                $estado_mostrar = 'Tarde';
                $clase = 'txt-tarde';
            } else {
                $estado_mostrar = 'Presente';
                $clase = 'txt-presente';
            }
        }
    }

    $html .= '<tr>
        <td>' . $contador++ . '</td>
        <td class="col-nombre">' . htmlspecialchars($est['apellido'] . ' ' . $est['nombre']) . '</td>
        <td class="' . $clase . '">' . $estado_mostrar . '</td>
        <td>' . $hora_qr . '</td>
        <td class="' . ($minutos_tarde > 0 ? 'txt-tarde' : '') . '">' . ($minutos_tarde > 0 ? '+' . $minutos_tarde : '0') . '</td>
    </tr>';
}
$html .= '</tbody></table></body></html>';

mysqli_stmt_close($stmt);
mysqli_close($conn);

$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', true);
$options->set('dpi', 96);

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$pdf_output = $dompdf->output();

while (ob_get_level() > 0) {
    ob_end_clean();
}

$nombre_archivo = 'Reporte Diario ' . preg_replace('/[^A-Za-z0-9_-]/', ' ', $grado . ' ' . $paralelo) . '.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $nombre_archivo . '"; filename*=UTF-8\'\'' . rawurlencode($nombre_archivo));
header('Content-Length: ' . strlen($pdf_output));
header('Cache-Control: private, must-revalidate');
header('Pragma: public');

echo $pdf_output;
exit;