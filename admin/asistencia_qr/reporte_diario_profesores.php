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

$fecha_raw = $_POST['fecha'] ?? ($_POST['fecha_inicio'] ?? ($_GET['fecha'] ?? date('Y-m-d')));
$ts_fecha  = strtotime($fecha_raw);
if (!$ts_fecha) {
    $ts_fecha = strtotime(date('Y-m-d'));
}
$fecha = date('Y-m-d', $ts_fecha); // Normalizado YYYY-MM-DD

$hora_entrada_default = "07:50:00"; // Hora por si el profesor no tiene un horario registrado

$dias_espanol = [
    1 => 'lunes', 2 => 'martes', 3 => 'miercoles', 4 => 'jueves', 
    5 => 'viernes', 6 => 'sabado', 7 => 'domingo'
];
$nombre_dia = $dias_espanol[date('N', $ts_fecha)];

$query_profesores = "SELECT id, nombres, apellidos FROM profesores WHERE LOWER(estado) != 'retirado' ORDER BY apellidos, nombres";
$stmt = mysqli_prepare($conn, $query_profesores);
mysqli_stmt_execute($stmt);
$result_profesores = mysqli_stmt_get_result($stmt);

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
    .txt-no-lab { color: #6c757d; font-style: italic; }
</style></head><body>';

$html .= '<div class="header">
    <h1>REPORTE DIARIO DE ASISTENCIA - PROFESORES</h1>
    <p>Fecha: ' . date('d/m/Y', strtotime($fecha)) . ' (' . ucfirst($nombre_dia) . ')</p>
</div>';

$html .= '<table><thead><tr>
    <th width="5%">N°</th>
    <th width="30%" class="col-nombre">Profesor</th>
    <th width="15%">Horario (Entrada)</th>
    <th width="15%">Estado</th>
    <th width="15%">Hora Ingreso</th>
    <th width="15%">Min. Tardanza</th>
</tr></thead><tbody>';

$contador = 1;
while ($prof = mysqli_fetch_assoc($result_profesores)) {
    $pid = $prof['id'];
    
    $q_horario = "SELECT hora_inicio FROM horarios_historial 
                  WHERE profesor_id = ? AND dia = ? 
                    AND fecha_inicio_vigencia <= ? 
                    AND (fecha_fin_vigencia IS NULL OR fecha_fin_vigencia >= ?)
                  ORDER BY hora_inicio ASC LIMIT 1";
    $stmt_h = mysqli_prepare($conn, $q_horario);
    mysqli_stmt_bind_param($stmt_h, "isss", $pid, $nombre_dia, $fecha, $fecha);
    mysqli_stmt_execute($stmt_h);
    $res_h = mysqli_stmt_get_result($stmt_h);
    $horario_normal = mysqli_fetch_assoc($res_h);
    mysqli_stmt_close($stmt_h);

    $q_libre = "SELECT hora_inicio FROM horarios 
                WHERE profesor_id = ? AND dia = ? AND aula = 'ENTRADA_LIBRE'
                ORDER BY hora_inicio ASC LIMIT 1";
    $stmt_l = mysqli_prepare($conn, $q_libre);
    $dia_capitalizado = ucfirst($nombre_dia); // Ej: 'Lunes'
    mysqli_stmt_bind_param($stmt_l, "is", $pid, $dia_capitalizado);
    mysqli_stmt_execute($stmt_l);
    $res_l = mysqli_stmt_get_result($stmt_l);
    $horario_libre = mysqli_fetch_assoc($res_l);
    mysqli_stmt_close($stmt_l);

    $hora_entrada_oficial = null;
    if ($horario_normal && $horario_libre) {
        $hora_entrada_oficial = (strtotime($horario_normal['hora_inicio']) < strtotime($horario_libre['hora_inicio'])) 
                                ? $horario_normal['hora_inicio'] 
                                : $horario_libre['hora_inicio'];
    } elseif ($horario_normal) {
        $hora_entrada_oficial = $horario_normal['hora_inicio'];
    } elseif ($horario_libre) {
        $hora_entrada_oficial = $horario_libre['hora_inicio'];
    }

    $tiene_clases = ($hora_entrada_oficial !== null);

    $q_asist = "SELECT hora_ingreso, estado FROM asistencias 
                WHERE profesor_id = ? AND tipo = 'profesor' AND fecha = ?";
    $stmt_a = mysqli_prepare($conn, $q_asist);
    mysqli_stmt_bind_param($stmt_a, "is", $pid, $fecha);
    mysqli_stmt_execute($stmt_a);
    $res_a = mysqli_stmt_get_result($stmt_a);
    $asist = mysqli_fetch_assoc($res_a);
    mysqli_stmt_close($stmt_a);

    $estado_mostrar = 'Sin registro';
    $clase = 'txt-sin';
    $minutos_tarde = 0;
    $hora_qr = '--:--';
    $hora_horario_mostrar = '--:--';

    if (!$tiene_clases) {
        $estado_mostrar = 'No tiene clases';
        $clase = 'txt-no-lab';
        $hora_horario_mostrar = 'Libre';
        if ($asist) {
            $hora_qr = !empty($asist['hora_ingreso']) && $asist['hora_ingreso'] != '00:00:00'
                        ? date('H:i', strtotime($asist['hora_ingreso']))
                        : '--:--';
        }
    } else {
        $hora_horario_mostrar = date('H:i', strtotime($hora_entrada_oficial));
        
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
                $timestamp_entrada = strtotime($hora_entrada_oficial);
                
                if ($timestamp_ingreso > $timestamp_entrada) {
                    $minutos_tarde = (int)round(($timestamp_ingreso - $timestamp_entrada) / 60);
                    $estado_mostrar = 'Tarde';
                    $clase = 'txt-tarde';
                } else {
                    $estado_mostrar = 'Presente';
                    $clase = 'txt-presente';
                }
            }
        } else {
            $estado_mostrar = 'No registro QR';
            $clase = 'txt-falta';
        }
    }

    $html .= '<tr>
        <td>' . $contador++ . '</td>
        <td class="col-nombre">' . htmlspecialchars($prof['apellidos'] . ' ' . $prof['nombres']) . '</td>
        <td>' . $hora_horario_mostrar . '</td>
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

$nombre_archivo = 'Reporte Diario Profesores.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $nombre_archivo . '"; filename*=UTF-8\'\'' . rawurlencode($nombre_archivo));
header('Content-Length: ' . strlen($pdf_output));
header('Cache-Control: private, must-revalidate');
header('Pragma: public');

echo $pdf_output;
exit;