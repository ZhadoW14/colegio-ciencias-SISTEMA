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

$grado    = isset($_REQUEST['grado']) ? trim($_REQUEST['grado']) : '';
$paralelo = isset($_REQUEST['paralelo']) ? trim($_REQUEST['paralelo']) : '';
$mes      = isset($_REQUEST['mes']) ? (int)$_REQUEST['mes'] : (int)date('m');
$anio     = isset($_REQUEST['anio']) ? (int)$_REQUEST['anio'] : (int)date('Y');
$hora_entrada_default = "07:50:00";

if ($mes < 1 || $mes > 12) { $mes = (int)date('m'); }
if ($anio < 2000 || $anio > 2100) { $anio = (int)date('Y'); }

if (empty($grado) || empty($paralelo)) {
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <title>Seleccionar Curso</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    </head>
    <body class="bg-light d-flex align-items-center justify-content-center" style="height: 100vh;">
        <div class="card shadow p-4" style="width: 400px;">
            <h4 class="text-center text-danger mb-4">Reporte Mensual Estudiantes</h4>
            <form method="GET" target="_blank">
                <div class="mb-3">
                    <label class="form-label">Grado</label>
                    <select name="grado" class="form-select" required>
                        <option value="">Seleccione...</option>
                        <option value="Primero">Primero</option>
                        <option value="Segundo">Segundo</option>
                        <option value="Tercero">Tercero</option>
                        <option value="Cuarto">Cuarto</option>
                        <option value="Quinto">Quinto</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Paralelo / Sección</label>
                    <select name="paralelo" class="form-select" required>
                        <option value="">Seleccione...</option>
                        <option value="A">A</option>
                        <option value="B">B</option>
                        <option value="C">C</option>
                        <option value="D">D</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Mes</label>
                    <select name="mes" class="form-select">
                        <?php for($i=1; $i<=12; $i++): ?>
                            <option value="<?= $i ?>" <?= $i==$mes?'selected':'' ?>><?= date('F', mktime(0,0,0,$i,1,2000)) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="mb-4">
                    <label class="form-label">Año</label>
                    <select name="anio" class="form-select">
                        <?php for($i=date('Y'); $i>=date('Y')-5; $i--): ?>
                            <option value="<?= $i ?>" <?= $i==$anio?'selected':'' ?>><?= $i ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-danger w-100">Generar PDF</button>
            </form>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$dias_del_mes = cal_days_in_month(CAL_GREGORIAN, $mes, $anio);
$dias_laborables = [];

for ($d = 1; $d <= $dias_del_mes; $d++) {
    $fecha_str = sprintf("%04d-%02d-%02d", $anio, $mes, $d);
    $dia_semana_num = date('N', strtotime($fecha_str));
    if ($dia_semana_num <= 5) {
        $dias_laborables[] = [
            'num' => $d,
            'fecha' => $fecha_str,
            'letra' => ['L', 'M', 'X', 'J', 'V'][$dia_semana_num - 1]
        ];
    }
}
$total_dias_lab = count($dias_laborables);

$query_estudiantes = "SELECT id, nombre, apellido FROM estudiantes 
                      WHERE grado = ? AND paralelo = ? 
                      ORDER BY apellido, nombre";
$stmt_est = $conn->prepare($query_estudiantes);
$stmt_est->bind_param("ss", $grado, $paralelo);
$stmt_est->execute();
$res_estudiantes = $stmt_est->get_result();

$asistencias_por_estudiante = [];
$q_all = "SELECT estudiante_id, DAY(fecha) AS dia, hora_ingreso, estado
          FROM asistencias
          WHERE tipo = 'estudiante' AND MONTH(fecha) = ? AND YEAR(fecha) = ?
          ORDER BY fecha ASC, hora_ingreso ASC";
$stmt_all = $conn->prepare($q_all);
$stmt_all->bind_param("ii", $mes, $anio);
$stmt_all->execute();
$res_all = $stmt_all->get_result();

while ($a = $res_all->fetch_assoc()) {
    $asistencias_por_estudiante[$a['estudiante_id']][(int)$a['dia']] = $a;
}

$html = '
<html><head><meta charset="UTF-8"><style>
    @page { margin: 12px; }
    body { font-family: "Helvetica", "Arial", sans-serif; font-size: 7.5pt; }
    .header { text-align: center; margin-bottom: 10px; }
    .header h1 { color: #dc3545; font-size: 14pt; margin: 0; }
    .header p { margin: 2px 0; font-size: 9pt; color: #555; }
    
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { border: 1px solid #999; padding: 3px 1px; text-align: center; }
    th { background-color: #dc3545; color: white; font-size: 7pt; }
    .col-nombre { text-align: left; padding-left: 5px; width: 20%; }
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
    
    .page-break { page-break-before: always; }
    .tabla-crono { font-size: 8pt; width: 100%; margin-top: 10px; }
    .tabla-crono th { background-color: #dc3545; color: white; padding: 6px; }
    .tabla-crono td { padding: 4px 2px; text-align: center; border: 1px solid #ced4da; }
    .crono-nombre { text-align: left; padding-left: 5px; font-weight: bold; width: 20%; }
</style></head><body>';

$html .= '<div class="header">
    <h1>REPORTE MENSUAL DE ASISTENCIA - ' . strtoupper($grado) . ' "' . strtoupper($paralelo) . '"</h1>
    <p>Mes: ' . str_pad($mes, 2, '0', STR_PAD_LEFT) . ' / ' . $anio . ' &nbsp;|&nbsp; Total Días Laborables: ' . $total_dias_lab . '</p>
</div>';

$html .= '<table><thead><tr>';
$html .= '<th width="3%">N°</th>';
$html .= '<th class="col-nombre">Estudiante</th>';

foreach ($dias_laborables as $dia) {
    $html .= '<th class="dia">' . $dia['num'] . '<br>' . $dia['letra'] . '</th>';
}

$html .= '<th width="7%" class="total-min">Min.<br>Tarde</th>';
$html .= '<th width="7%" class="total-faltas">No<br>QR</th>';
$html .= '</tr></thead><tbody>';

$contador = 1;
$res_estudiantes->data_seek(0); 
while ($est = $res_estudiantes->fetch_assoc()) {
    $eid = $est['id'];
    $fila_asist = $asistencias_por_estudiante[$eid] ?? [];
    $total_minutos_tarde = 0;
    $veces_no_registro = 0;

    $html .= '<tr>';
    $html .= '<td>' . $contador++ . '</td>';
    $html .= '<td class="col-nombre">' . htmlspecialchars($est['apellido'] . ' ' . $est['nombre']) . '</td>';

    foreach ($dias_laborables as $dia) {
        $d = $dia['num'];

        if (isset($fila_asist[$d])) {
            $asist = $fila_asist[$d];
            $estado_db = trim($asist['estado']);
            $letra = 'P'; $clase = 'p';

            if ($estado_db === 'Justificado') { $letra = 'J'; $clase = 'j'; } 
            elseif ($estado_db === 'Falto') { $letra = 'F'; $clase = 'f'; } 
            elseif (!empty($asist['hora_ingreso']) && $asist['hora_ingreso'] != '00:00:00') {
                $t_ing = strtotime($asist['hora_ingreso']);
                $t_ent = strtotime($hora_entrada_default);
                if ($t_ing > $t_ent) {
                    $minutos = floor(($t_ing - $t_ent) / 60);
                    $total_minutos_tarde += $minutos;
                    $letra = ($minutos >= 60) ? floor($minutos / 60) . 'h' . str_pad($minutos % 60, 2, '0', STR_PAD_LEFT) : $minutos . 'm';
                    $clase = 't';
                }
            }
            $html .= '<td class="celda ' . $clase . '">' . $letra . '</td>';
        } else {
            $veces_no_registro++;
            $html .= '<td class="celda nq">NQ</td>';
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
    <span><b class="nq">NQ</b> = No registró QR</span>
</div>';

$html .= '<div class="page-break"></div>';
$html .= '<div class="header">
    <h1>REGISTRO DE HORAS DE LLEGADA - ' . strtoupper($grado) . ' "' . strtoupper($paralelo) . '"</h1>
    <p>Mes: ' . str_pad($mes, 2, '0', STR_PAD_LEFT) . ' / ' . $anio . '</p>
</div>';

$color1 = '#ffffff'; 
$color2 = '#eef2f5';

$html .= '<table class="tabla-crono"><thead><tr>';
$html .= '<th class="crono-nombre">Estudiante</th>';
foreach ($dias_laborables as $dia) {
    $html .= '<th>' . $dia['num'] . '<br>' . $dia['letra'] . '</th>';
}
$html .= '</tr></thead><tbody>';

$contador_filas = 0;
$res_estudiantes->data_seek(0); 
while ($est = $res_estudiantes->fetch_assoc()) {
    $eid = $est['id'];
    $fila_asist = $asistencias_por_estudiante[$eid] ?? [];
    $color_fondo = ($contador_filas % 2 == 0) ? $color1 : $color2; 
    $contador_filas++;

    $html .= '<tr style="background-color: ' . $color_fondo . ';">';
    $html .= '<td class="crono-nombre">' . htmlspecialchars($est['apellido'] . ' ' . $est['nombre']) . '</td>';
    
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

$nombre_archivo = 'Reporte Mensual ' . preg_replace('/[^A-Za-z0-9_-]/', ' ', $grado . ' ' . $paralelo) . '.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $nombre_archivo . '"; filename*=UTF-8\'\'' . rawurlencode($nombre_archivo));
header('Content-Length: ' . strlen($pdf_output));
header('Cache-Control: private, must-revalidate');
header('Pragma: public');

echo $pdf_output;
exit;