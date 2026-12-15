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

$mes  = isset($_REQUEST['mes'])  ? (int)$_REQUEST['mes']  : (int)date('m');
$anio = isset($_REQUEST['anio']) ? (int)$_REQUEST['anio'] : (int)date('Y');

if ($mes < 1 || $mes > 12) { $mes = (int)date('m'); }
if ($anio < 2000 || $anio > 2100) { $anio = (int)date('Y'); }

$dias_del_mes = cal_days_in_month(CAL_GREGORIAN, $mes, $anio);
$dias_laborables = [];

for ($d = 1; $d <= $dias_del_mes; $d++) {
    $fecha_str = sprintf("%04d-%02d-%02d", $anio, $mes, $d);
    $dia_semana_num = date('N', strtotime($fecha_str)); 
    if ($dia_semana_num <= 5) {
        $dias_laborables[] = [
            'num' => $d,
            'fecha' => $fecha_str,
            'letra' => ['L', 'M', 'X', 'J', 'V'][$dia_semana_num - 1],
            'nombre_esp' => ['lunes', 'martes', 'miercoles', 'jueves', 'viernes'][$dia_semana_num - 1]
        ];
    }
}
$total_dias_lab = count($dias_laborables);

$query_profesores = "SELECT id, nombres, apellidos FROM profesores WHERE LOWER(estado) != 'retirado' ORDER BY apellidos, nombres";
$res_profesores = $conn->query($query_profesores);

$asistencias_por_profesor = [];
$registros_cronologicos = [];

$q_all = "SELECT profesor_id, DATE(fecha) AS fecha, DAY(fecha) AS dia, hora_ingreso, estado
          FROM asistencias
          WHERE tipo = 'profesor' AND MONTH(fecha) = ? AND YEAR(fecha) = ?
          ORDER BY fecha ASC, hora_ingreso ASC";
$stmt_all = $conn->prepare($q_all);
$stmt_all->bind_param("ii", $mes, $anio);
$stmt_all->execute();
$res_all = $stmt_all->get_result();

while ($a = $res_all->fetch_assoc()) {
    $asistencias_por_profesor[$a['profesor_id']][(int)$a['dia']] = $a;
    $registros_cronologicos[] = $a;
}

$html = '
<html><head><meta charset="UTF-8"><style>
    @page { margin: 12px; }
    body { font-family: "Helvetica", "Arial", sans-serif; font-size: 7.5pt; }
    .header { text-align: center; margin-bottom: 10px; }
    .header h1 { color: #dc3545; font-size: 14pt; margin: 0; }
    .header p { margin: 2px 0; font-size: 9pt; color: #555; }
    
    /* Estilos Tabla 1 */
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { border: 1px solid #999; padding: 3px 1px; text-align: center; }
    th { background-color: #dc3545; color: white; font-size: 7pt; }
    .col-nombre { text-align: left; padding-left: 5px; width: 16%; }
    .celda { font-weight: bold; }
    .p { color: #2e7d32; }
    .t { color: #f57f17; }
    .f { color: #c62828; }
    .j { color: #1565c0; }
    .n { color: #9e9e9e; }
    .nq { color: #d32f2f; background-color: #ffebee; }
    .tot { background-color: #fafafa; font-weight: bold; }
    .total-min { background-color: #fff3cd; color: #856404; }
    .total-faltas { background-color: #f8d7da; color: #721c24; }
    .leyenda { margin-top: 10px; font-size: 7.5pt; color: #444; }
    .leyenda span { margin-right: 15px; }
    
    /* Estilos Tabla 2 */
    .page-break { page-break-before: always; }
    .tabla-crono { font-size: 8pt; width: 100%; margin-top: 10px; }
    .tabla-crono th { background-color: #dc3545; color: white; padding: 6px; }
    .tabla-crono td { padding: 4px 2px; text-align: center; border: 1px solid #ced4da; }
    .crono-nombre { text-align: left; padding-left: 5px; font-weight: bold; width: 20%; }
</style></head><body>';

$html .= '<div class="header">
    <h1>REPORTE MENSUAL DE ASISTENCIA (LUNES A VIERNES) - PROFESORES</h1>
    <p>Mes: ' . str_pad($mes, 2, '0', STR_PAD_LEFT) . ' / ' . $anio . ' &nbsp;|&nbsp; Total Días Laborables: ' . $total_dias_lab . '</p>
</div>';

$html .= '<table><thead><tr>';
$html .= '<th width="3%">N°</th>';
$html .= '<th class="col-nombre">Profesor</th>';

foreach ($dias_laborables as $dia) {
    $html .= '<th class="dia">' . $dia['num'] . '<br>' . $dia['letra'] . '</th>';
}

$html .= '<th width="7%" class="total-min">Min.<br>Tarde</th>';
$html .= '<th width="7%" class="total-faltas">No<br>QR</th>';
$html .= '</tr></thead><tbody>';

$contador = 1;
$res_profesores->data_seek(0); 
while ($prof = $res_profesores->fetch_assoc()) {
    $pid = $prof['id'];
    $fila_asist = $asistencias_por_profesor[$pid] ?? [];
    $total_minutos_tarde = 0;
    $veces_no_registro = 0;

    $html .= '<tr>';
    $html .= '<td>' . $contador++ . '</td>';
    $html .= '<td class="col-nombre">' . htmlspecialchars($prof['apellidos'] . ' ' . $prof['nombres']) . '</td>';

    foreach ($dias_laborables as $dia) {
        $d = $dia['num'];
        $fecha_actual_str = $dia['fecha'];
        $nombre_dia_esp = $dia['nombre_esp'];

        $stmt_horario = $conn->prepare("
            SELECT hora_inicio FROM horarios_historial 
            WHERE profesor_id = ? AND dia = ? 
              AND fecha_inicio_vigencia <= ? 
              AND (fecha_fin_vigencia IS NULL OR fecha_fin_vigencia >= ?)
            ORDER BY hora_inicio ASC LIMIT 1
        ");
        $stmt_horario->bind_param("isss", $pid, $nombre_dia_esp, $fecha_actual_str, $fecha_actual_str);
        $stmt_horario->execute();
        $res_horario = $stmt_horario->get_result();
        $horario_normal = $res_horario->fetch_assoc();
        
        $stmt_libre = $conn->prepare("
            SELECT hora_inicio FROM horarios 
            WHERE profesor_id = ? AND dia = ? AND aula = 'ENTRADA_LIBRE'
            ORDER BY hora_inicio ASC LIMIT 1
        ");
        $stmt_libre->bind_param("is", $pid, ucfirst($nombre_dia_esp));
        $stmt_libre->execute();
        $res_libre = $stmt_libre->get_result();
        $horario_libre = $res_libre->fetch_assoc();

        $tiene_clases_hoy = false;
        $hora_entrada_hoy = '07:50:00';

        if ($horario_normal && $horario_libre) {
            $tiene_clases_hoy = true;
            $hora_entrada_hoy = (strtotime($horario_normal['hora_inicio']) < strtotime($horario_libre['hora_inicio'])) 
                                ? $horario_normal['hora_inicio'] 
                                : $horario_libre['hora_inicio'];
        } elseif ($horario_normal) {
            $tiene_clases_hoy = true;
            $hora_entrada_hoy = $horario_normal['hora_inicio'];
        } elseif ($horario_libre) {
            $tiene_clases_hoy = true;
            $hora_entrada_hoy = $horario_libre['hora_inicio'];
        }

        if (isset($fila_asist[$d])) {
            $asist = $fila_asist[$d];
            $estado_db = trim($asist['estado']);
            $letra = 'P'; $clase = 'p';

            if ($estado_db === 'Justificado') { $letra = 'J'; $clase = 'j'; } 
            elseif ($estado_db === 'Falto') { $letra = 'F'; $clase = 'f'; } 
            elseif (!empty($asist['hora_ingreso']) && $asist['hora_ingreso'] != '00:00:00') {
                $t_ing = strtotime($asist['hora_ingreso']);
                $t_ent = strtotime($hora_entrada_hoy);
                if ($t_ing > $t_ent) {
                    $minutos = floor(($t_ing - $t_ent) / 60);
                    $total_minutos_tarde += $minutos;
                    $letra = ($minutos >= 60) ? floor($minutos / 60) . 'h' . str_pad($minutos % 60, 2, '0', STR_PAD_LEFT) : $minutos . 'm';
                    $clase = 't';
                }
            }
            $html .= '<td class="celda ' . $clase . '">' . $letra . '</td>';
        } else {
            if ($tiene_clases_hoy) {
                $veces_no_registro++;
                $html .= '<td class="celda nq">NQ</td>';
            } else {
                $html .= '<td class="celda n">N</td>';
            }
        }
    }
    $html .= '<td class="tot total-min">' . ($total_minutos_tarde > 0 ? $total_minutos_tarde . 'm' : '0') . '</td>';
    $html .= '<td class="tot total-faltas">' . $veces_no_registro . '</td>';
    $html .= '</tr>';
}
$html .= '</tbody></table>';

$html .= '<div class="leyenda">
    <span><b class="p">P</b> = Presente</span>
    <span><b class="t">15m</b> = Tarde (Minutos)</span>
    <span><b class="f">F</b> = Falto (BD)</span>
    <span><b class="j">J</b> = Justificado (BD)</span>
    <span><b class="n">N</b> = No aplica (Sin horario)</span>
    <span><b class="nq">NQ</b> = No registró QR</span>
</div>';

$html .= '<div class="page-break"></div>';
$html .= '<div class="header">
    <h1>REGISTRO DE HORAS DE LLEGADA (MENSUAL) - LUNES A VIERNES</h1>
    <p>Mes: ' . str_pad($mes, 2, '0', STR_PAD_LEFT) . ' / ' . $anio . '</p>
</div>';

$color1 = '#ffffff'; 
$color2 = '#eef2f5';

$html .= '<table class="tabla-crono"><thead><tr>';
$html .= '<th class="crono-nombre">Profesor</th>';
foreach ($dias_laborables as $dia) {
    $html .= '<th>' . $dia['num'] . '<br>' . $dia['letra'] . '</th>';
}
$html .= '</tr></thead><tbody>';

$contador_filas = 0;
$res_profesores->data_seek(0); 
while ($prof = $res_profesores->fetch_assoc()) {
    $pid = $prof['id'];
    $fila_asist = $asistencias_por_profesor[$pid] ?? [];
    $color_fondo = ($contador_filas % 2 == 0) ? $color1 : $color2; 
    $contador_filas++;

    $html .= '<tr style="background-color: ' . $color_fondo . ';">';
    $html .= '<td class="crono-nombre">' . htmlspecialchars($prof['apellidos'] . ' ' . $prof['nombres']) . '</td>';
    
    foreach ($dias_laborables as $dia) {
        $d = $dia['num'];
        $hora = isset($fila_asist[$d]) && $fila_asist[$d]['hora_ingreso'] != '00:00:00' 
                ? substr($fila_asist[$d]['hora_ingreso'], 0, 5) 
                : '-';
        $html .= '<td>' . $hora . '</td>';
    }
    $html .= '</tr>';
}
$html .= '</tbody></table>';

$html .= '</body></html>';

$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', true);
$options->set('dpi', 96);

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();

$pdf_output = $dompdf->output();

while (ob_get_level() > 0) {
    ob_end_clean();
}

$nombre_archivo = 'Reporte Mensual Profesores.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $nombre_archivo . '"; filename*=UTF-8\'\'' . rawurlencode($nombre_archivo));
header('Content-Length: ' . strlen($pdf_output));
header('Cache-Control: private, must-revalidate');
header('Pragma: public');

echo $pdf_output;
exit;