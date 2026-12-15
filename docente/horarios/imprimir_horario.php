<?php
session_start();

if (!isset($_SESSION['rol']) || strtolower($_SESSION['rol']) !== 'profesor') {
    header("Location: ../../login/login.php");
    exit();
}

$profesor_id     = $_SESSION['id'] ?? 0;
$profesor_nombre = $_SESSION['nombre_completo'] ?? $_SESSION['usuario'] ?? 'Docente';

if ($profesor_id == 0) {
    header("Location: ../../login/login.php");
    exit();
}

$configFile = __DIR__ . '/../../config/db.php';
if (file_exists($configFile)) {
    include $configFile;
} else {
    include "../../config/db.php";
}

require '../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// CONSULTAR HORARIOS DEL DOCENTE
$horarios = [];
$sql = "SELECT h.dia, h.hora_id, h.aula, h.materia_id, m.nombre AS materia,
               pm.grado, pm.paralelo
        FROM horarios h
        INNER JOIN materias m ON h.materia_id = m.id
        LEFT JOIN profesor_materia pm ON pm.materia_id = h.materia_id 
             AND pm.profesor_id = h.profesor_id AND pm.activo = 1
        WHERE h.profesor_id = ?
        ORDER BY FIELD(h.dia, 'Lunes','Martes','Miércoles','Jueves','Viernes'), h.hora_id";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $profesor_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($res)) $horarios[] = $row;
mysqli_stmt_close($stmt);

// ============================================================
// BLOQUES DEL DÍA
// ============================================================
$bloques = [
    '1' => ['inicio' => '08:00', 'fin' => '08:55', 'tipo' => 'clase', 'num' => 1],
    '2' => ['inicio' => '08:55', 'fin' => '09:50', 'tipo' => 'clase', 'num' => 2],
    '3' => ['inicio' => '09:50', 'fin' => '10:45', 'tipo' => 'clase', 'num' => 3],
    'recreo' => ['inicio' => '10:45', 'fin' => '11:05', 'tipo' => 'receso'],
    '4' => ['inicio' => '11:05', 'fin' => '12:00', 'tipo' => 'clase', 'num' => 4],
    '5' => ['inicio' => '12:00', 'fin' => '12:55', 'tipo' => 'clase', 'num' => 5],
    'almuerzo' => ['inicio' => '12:55', 'fin' => '13:45', 'tipo' => 'receso'],
    '6' => ['inicio' => '13:45', 'fin' => '14:40', 'tipo' => 'clase', 'num' => 6],
    '7' => ['inicio' => '14:40', 'fin' => '15:30', 'tipo' => 'clase', 'num' => 7],
];

$dias = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'];

// Matriz [día][hora] => datos
$matriz = [];
foreach ($horarios as $h) $matriz[$h['dia']][$h['hora_id']] = $h;

// Materias únicas para colores
$materias = [];
foreach ($horarios as $h) $materias[$h['materia_id']] = $h['materia'];

$colores = ['#4361ee','#7209b7','#f72585','#06d6a0','#f77f00','#118ab2','#ef476f','#8338ec','#3a86ff','#fb5607'];

// ============================================================
// HTML DEL PDF
// ============================================================
$html = '<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
@page {
    size: A4 landscape;
    margin: 2mm 5mm 2mm 5mm;
}

body {
    font-family: DejaVu Sans, Arial;
    font-size: 9px;
    margin: 0;
    padding: 0;
}

table { width: 100%; border-collapse: collapse; }

h1 {
    text-align: center;
    color: #c1121f;
    font-size: 15px;
    margin: 0 0 1px 0;
    padding: 0;
}

h2 {
    text-align: center;
    color: #333;
    font-size: 11px;
    margin: 0 0 4px 0;
    padding: 0;
}

th {
    background-color: #c1121f;
    color: white;
    padding: 8px 4px;
    font-size: 10px;
    text-align: center;
    border: 1px solid #c1121f;
}

td {
    border: 1px solid #dee2e6;
    padding: 6px 6px;
    font-size: 9px;
    vertical-align: top;
    height: 62px;
}

.hora {
    background-color: #f8f9fa;
    text-align: center;
    vertical-align: middle;
    font-weight: bold;
}
.hora .r { font-size: 9px; }
.hora .n { font-size: 7px; color: #666; }

.receso {
    background-color: #fffbf0;
    text-align: center;
    vertical-align: middle;
    color: #92400e;
    font-weight: bold;
    font-size: 10px;
}

.materia {
    font-weight: bold;
    font-size: 10px;
    margin-bottom: 2px;
}

.prof {
    font-size: 6.5px;
    color: #666;
}

.grado {
    display: inline-block;
    color: white;
    padding: 1px 6px;
    border-radius: 6px;
    font-size: 7px;
    margin-top: 3px;
}

.vacio {
    text-align: center;
    color: #ddd;
}
</style>
</head>
<body>';

// Encabezado
$html .= '<h1>I.E.P. CIENCIAS - TACNA</h1>';
$html .= '<h2>HORARIO SEMANAL DEL DOCENTE - ' . htmlspecialchars($profesor_nombre) . '</h2>';

// Tabla
$html .= '<table><thead><tr><th style="width: 65px;">Hora</th>';
foreach ($dias as $d) $html .= '<th>' . $d . '</th>';
$html .= '</tr></thead><tbody>';

foreach ($bloques as $bid => $b) {
    $html .= '<tr>';

    // Columna hora
    $html .= '<td class="hora">';
    $html .= '<div class="r">' . $b['inicio'] . '-' . $b['fin'] . '</div>';
    $html .= '<div class="n">';
    $html .= $b['tipo'] === 'clase' ? 'Hora ' . $b['num'] : ucfirst($bid);
    $html .= '</div></td>';

    // Columnas por día
    foreach ($dias as $dia) {
        $c = $matriz[$dia][$bid] ?? null;

        if ($b['tipo'] === 'receso') {
            $html .= '<td class="receso">' . ucfirst($bid) . '</td>';
        } elseif ($c) {
            $idx = array_search($c['materia_id'], array_keys($materias));
            $color = $colores[$idx % count($colores)];
            $grado = trim(($c['grado'] ?? '') . ' ' . ($c['paralelo'] ?? ''));

            $html .= '<td>';
            $html .= '<div class="materia" style="color:' . $color . '">' . htmlspecialchars($c['materia']) . '</div>';
            $html .= '<div class="prof">' . htmlspecialchars($profesor_nombre) . '</div>';
            if ($grado) {
                $html .= '<span class="grado" style="background:' . $color . '">' . htmlspecialchars($grado) . '</span>';
            }
            $html .= '</td>';
        } else {
            $html .= '<td class="vacio">-</td>';
        }
    }

    $html .= '</tr>';
}

$html .= '</tbody></table></body></html>';

// ============================================================
// CONFIGURAR DOMPDF
// ============================================================
$options = new Options();
$options->set('isRemoteEnabled', true);
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();

// ============================================================
// ENVIAR PDF AL NAVEGADOR
// ============================================================
$pdf = $dompdf->output();
if (ob_get_level()) ob_end_clean();

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="Horario.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;