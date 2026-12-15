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

// --- NUEVO: RECIBIR EL AÑO LECTIVO ---
$anio_lectivo = isset($_GET['anio']) ? (int)$_GET['anio'] : (int)date('Y');

$bimestre = $_GET['bimestre'] ?? null;
if (!is_numeric($bimestre) || $bimestre < 0 || $bimestre > 4) {
    die("Bimestre no válido.");
}

$bimestre_textos = [
    0 => 'CONSOLIDADO ANUAL',
    1 => 'I BIMESTRE',
    2 => 'II BIMESTRE',
    3 => 'III BIMESTRE',
    4 => 'IV BIMESTRE'
];
$bimestre_label = $bimestre_textos[$bimestre];

function aplicar_reemplazo_materia($materia_nombre)
{
    $long_name = "DESARROLLO PERSONAL CIUDADANÍA Y CIVICA";
    $short_name = "DPCC";
    if (mb_strtoupper(trim($materia_nombre)) === $long_name) {
        return $short_name;
    }
    return $materia_nombre;
}

function normalizar_materia($nombre)
{
    $nombre = mb_strtolower(trim($nombre), 'UTF-8');
    return strtr($nombre, [
        'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n',
    ]);
}

function es_materia_sin_notas($nombre_materia)
{
    $sin_notas = [
        'tardanzas', 'faltas', 'tardanzas justificadas', 'faltas justificadas',
        'justificacion faltas', 'justificacion tardanzas', 'tutoria',
        'examen semanal', 'conducta/comportamiento', 'conducta', 'comportamiento',
    ];
    return in_array(normalizar_materia($nombre_materia), $sin_notas, true);
}

if ($bimestre == 0) {
    $sql_datos = "
        SELECT
            e.id, e.nombre, e.apellido, 
            COALESCE(h.grado, e.grado) AS grado, 
            COALESCE(h.paralelo, e.paralelo) AS paralelo,
            m.nombre AS materia,
            n.nota_b1, n.nota_b2, n.nota_b3, n.nota_b4
        FROM estudiantes e
        INNER JOIN notas n ON e.id = n.estudiante_id AND n.anio_lectivo = ?
        INNER JOIN materias m ON n.materia_id = m.id
        LEFT JOIN estudiante_historial h ON e.id = h.estudiante_id AND h.anio_lectivo = ?
        WHERE e.estado = 'activo'
            AND COALESCE(h.grado, e.grado) IN ('1','2','3','4','5','Primero','Segundo','Tercero','Cuarto','Quinto')
        ORDER BY
            FIELD(COALESCE(h.grado, e.grado),'1','2','3','4','5','Primero','Segundo','Tercero','Cuarto','Quinto'),
            COALESCE(h.paralelo, e.paralelo), e.apellido, e.nombre, m.nombre
    ";
} else {
    $nota_columna = 'nota_b' . $bimestre;
    $sql_datos = "
        SELECT
            e.id, e.nombre, e.apellido, 
            COALESCE(h.grado, e.grado) AS grado, 
            COALESCE(h.paralelo, e.paralelo) AS paralelo,
            m.nombre AS materia,
            n.`{$nota_columna}` AS nota
        FROM estudiantes e
        INNER JOIN notas n ON e.id = n.estudiante_id
                AND n.anio_lectivo = ?
                AND n.`{$nota_columna}` IS NOT NULL
                AND n.`{$nota_columna}` > 0
        INNER JOIN materias m ON n.materia_id = m.id
        LEFT JOIN estudiante_historial h ON e.id = h.estudiante_id AND h.anio_lectivo = ?
        WHERE e.estado = 'activo'
            AND COALESCE(h.grado, e.grado) IN ('1','2','3','4','5','Primero','Segundo','Tercero','Cuarto','Quinto')
        ORDER BY
            FIELD(COALESCE(h.grado, e.grado),'1','2','3','4','5','Primero','Segundo','Tercero','Cuarto','Quinto'),
            COALESCE(h.paralelo, e.paralelo), e.apellido, e.nombre, m.nombre
    ";
}

$stmt = mysqli_prepare($conn, $sql_datos);
if (!$stmt) die("Error al preparar consulta: " . mysqli_error($conn));
mysqli_stmt_bind_param($stmt, "ii", $anio_lectivo, $anio_lectivo);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$datos_agrupados = [];
$materias_validas_por_salon = [];

if ($result && mysqli_num_rows($result) > 0) {
    while ($row = mysqli_fetch_assoc($result)) {
        $grado = $row['grado'];
        $paralelo = $row['paralelo'];
        $estudiante_id = $row['id'];
        $materia_raw = $row['materia'];

        if (is_null($materia_raw)) continue;
        if (es_materia_sin_notas($materia_raw)) continue;

        $materia_display = aplicar_reemplazo_materia($materia_raw);
        
        if ($bimestre == 0) {
            $suma_notas = 0;
            $cant_notas = 0;
            for ($i = 1; $i <= 4; $i++) {
                $n_val = $row['nota_b' . $i];
                if (is_numeric($n_val) && (float)$n_val > 0) {
                    $suma_notas += (float)$n_val;
                    $cant_notas++;
                }
            }
            if ($cant_notas == 0) continue;
            $nota = round($suma_notas / $cant_notas, 2);
        } else {
            $nota = $row['nota'];
        }

        if (!isset($datos_agrupados[$grado])) $datos_agrupados[$grado] = [];
        if (!isset($datos_agrupados[$grado][$paralelo])) $datos_agrupados[$grado][$paralelo] = [];
        if (!isset($datos_agrupados[$grado][$paralelo][$estudiante_id])) {
            $datos_agrupados[$grado][$paralelo][$estudiante_id] = [
                'nombre_completo' => $row['apellido'] . ' ' . $row['nombre'],
                'notas' => []
            ];
        }
        $datos_agrupados[$grado][$paralelo][$estudiante_id]['notas'][$materia_display] = $nota;
        $materias_validas_por_salon[$grado][$paralelo][$materia_display] = true;
    }
}

if (empty($datos_agrupados)) {
    die("No se encontraron datos de notas para el periodo y año seleccionado.");
}

$ranking_por_aula = [];
$ranking_aulas = [];
$ranking_general_total = [];
$ranking_quintos = [];

foreach ($datos_agrupados as $grado => $paralelos) {
    foreach ($paralelos as $paralelo => $estudiantes) {
        $materias_salon = array_keys($materias_validas_por_salon[$grado][$paralelo] ?? []);
        if (empty($materias_salon)) continue;

        $lista_estudiantes = [];
        $promedios_aula = [];

        foreach ($estudiantes as $estudiante) {
            $promedios_por_curso = [];
            foreach ($estudiante['notas'] as $materia => $nota) {
                if (es_materia_sin_notas($materia)) continue;
                if (!in_array($materia, $materias_salon, true)) continue;
                if (is_numeric($nota) && (float)$nota > 0) {
                    $promedios_por_curso[] = (float)$nota;
                }
            }
            if (count($promedios_por_curso) === 0) continue;

            $promedio = round(array_sum($promedios_por_curso) / count($promedios_por_curso), 2);
            $puntaje = array_sum($promedios_por_curso);

            $item = [
                'nombre' => $estudiante['nombre_completo'],
                'puntaje' => $puntaje,
                'promedio' => $promedio
            ];
            
            $lista_estudiantes[] = $item;
            $promedios_aula[] = $promedio;

            $ranking_general_total[] = array_merge($item, [
                'grado' => $grado,
                'paralelo' => $paralelo
            ]);

            if ($grado == '5' || strcasecmp($grado, 'Quinto') == 0) {
                $ranking_quintos[] = [
                    'nombre' => $estudiante['nombre_completo'],
                    'paralelo' => $paralelo,
                    'puntaje' => $puntaje,
                    'promedio' => $promedio
                ];
            }
        }

        if (!empty($lista_estudiantes)) {
            usort($lista_estudiantes, function ($a, $b) {
                return $b['promedio'] <=> $a['promedio'] ?: strcasecmp($a['nombre'], $b['nombre']);
            });
            $ranking_por_aula[] = [
                'grado' => $grado,
                'paralelo' => $paralelo,
                'estudiantes' => $lista_estudiantes
            ];

            $ranking_aulas[] = [
                'grado' => $grado,
                'paralelo' => $paralelo,
                'promedio' => round(array_sum($promedios_aula) / count($promedios_aula), 2),
                'materias' => count($materias_salon)
            ];
        }
    }
}

usort($ranking_quintos, function ($a, $b) {
    return $b['promedio'] <=> $a['promedio'] ?: strcasecmp($a['nombre'], $b['nombre']);
});

$suma_promedios_quintos = 0;
foreach($ranking_quintos as $q) { $suma_promedios_quintos += $q['promedio']; }
$promedio_general_quinto = (count($ranking_quintos) > 0) ? round($suma_promedios_quintos / count($ranking_quintos), 2) : 'N/D';

usort($ranking_aulas, function ($a, $b) {
    return $b['promedio'] <=> $a['promedio'] ?: strcasecmp($a['grado'], $b['grado']) ?: strcasecmp($a['paralelo'], $b['paralelo']);
});

usort($ranking_general_total, function ($a, $b) {
    return $b['promedio'] <=> $a['promedio'] ?: strcasecmp($a['nombre'], $b['nombre']);
});

$top10_general = array_slice($ranking_general_total, 0, 10);

$html = '
<html>
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 120px 30px 30px 30px; }
    body { font-family: "Helvetica", Arial, sans-serif; font-size: 11px; color: #333; }
    
    header {
        position: fixed;
        top: -80px;
        left: 0;
        right: 0;
        height: 60px;
        text-align: center;
        border-bottom: 2px solid #C00000;
        padding-bottom: 5px;
    }
    header h1 { margin: 0; font-size: 18px; color: #C00000; text-transform: uppercase; }
    header p { margin: 5px 0 0 0; font-size: 12px; color: #666; }

    .titulo-grado { 
        text-align: center; 
        font-size: 13px; 
        font-weight: bold; 
        color: #000;
        margin-bottom: 10px;
        padding-bottom: 5px;
        border-bottom: 2px solid #222;
        text-transform: uppercase;
    }
    
    table { width: 100%; border-collapse: collapse; font-size: 11px; margin-bottom: 20px; }
    th { background-color: #222; color: #fff; padding: 8px; text-align: center; font-size: 10px; text-transform: uppercase; border: 1px solid #444; }
    td { padding: 6px 8px; border: 1px solid #ccc; text-align: center; }
    .fila-impar { background-color: #f2f2f2; }
    .fila-par { background-color: #FFFFFF; }
    td.text-left { text-align: left; }
    
    .page-break-aula { page-break-after: always; }
    .page-break { page-break-before: always; }
    
    .resumen-quinto { 
        margin-top: 20px; 
        padding: 15px; 
        border: 2px solid #C00000; 
        text-align: center; 
        background-color: #FFF9F9; 
    }
    .resumen-quinto h3 { margin: 0; color: #C00000; font-size: 14px; }
    .resumen-quinto span { font-size: 24px; font-weight: bold; color: #000; }
</style>
</head>
<body>

<header>
    <h1>I.E.P. CIENCIAS - TACNA</h1>
    <p>REPORTE GENERAL DE NOTAS - ' . $bimestre_label . ' (' . $anio_lectivo . ')</p>
</header>
';

foreach ($ranking_por_aula as $aula) {
    $html .= '<div class="page-break-aula">';
    $html .= '<div class="titulo-grado">GRADO: ' . htmlspecialchars($aula['grado']) . ' &nbsp;&nbsp;|&nbsp;&nbsp; SECCIÓN: ' . htmlspecialchars($aula['paralelo']) . '</div>';
    $html .= '<table>
                <thead>
                    <tr>
                        <th width="10%">PUESTO</th>
                        <th width="60%">ESTUDIANTE</th>
                        <th width="15%">PUNTAJE</th>
                        <th width="15%">PROMEDIO</th>
                    </tr>
                </thead>
                <tbody>';
    $puesto = 1;
    $color = false;
    foreach ($aula['estudiantes'] as $est) {
        $clase = $color ? 'fila-impar' : 'fila-par';
        $color = !$color;
        $html .= '<tr class="'.$clase.'">
                    <td>'.$puesto.'</td>
                    <td class="text-left">'.htmlspecialchars($est['nombre']).'</td>
                    <td>'.number_format($est['puntaje'], 2).'</td>
                    <td>'.number_format($est['promedio'], 2).'</td>
                  </tr>';
        $puesto++;
    }
    $html .= '</tbody></table>';
    $html .= '</div>';
}

$html .= '<div class="page-break">';
$html .= '<div class="titulo-grado">RANKING GENERAL POR GRADO Y SECCIÓN</div>';
$html .= '<table>
            <thead>
                <tr>
                    <th width="15%">PUESTO</th>
                    <th width="30%">GRADO</th>
                    <th width="20%">SECCIÓN</th>
                    <th width="20%">PROMEDIO</th>
                    <th width="15%">CURSOS</th>
                </tr>
            </thead>
            <tbody>';
$puesto_general = 1;
$color = false;
foreach ($ranking_aulas as $aula) {
    $clase = $color ? 'fila-impar' : 'fila-par';
    $color = !$color;
    $html .= '<tr class="'.$clase.'">
                <td>'.$puesto_general.'</td>
                <td>'.htmlspecialchars($aula['grado']).'</td>
                <td>'.htmlspecialchars($aula['paralelo']).'</td>
                <td>'.number_format($aula['promedio'], 2).'</td>
                <td>'.$aula['materias'].'</td>
              </tr>';
    $puesto_general++;
}
$html .= '</tbody></table>';
$html .= '</div>';

$html .= '<div class="page-break">';
$html .= '<div class="titulo-grado">TOP 10 GENERAL DE ESTUDIANTES</div>';
$html .= '<table>
            <thead>
                <tr>
                    <th width="10%">PUESTO</th>
                    <th width="45%">ESTUDIANTE</th>
                    <th width="15%">GRADO</th>
                    <th width="15%">PUNTAJE</th>
                    <th width="15%">PROMEDIO</th>
                </tr>
            </thead>
            <tbody>';
$puesto = 1;
$color = false;
foreach ($top10_general as $est) {
    $clase = $color ? 'fila-impar' : 'fila-par';
    $color = !$color;
    $html .= '<tr class="'.$clase.'">
                <td>'.$puesto.'</td>
                <td class="text-left">'.htmlspecialchars($est['nombre']).'</td>
                <td>'.htmlspecialchars($est['grado'].' - '.$est['paralelo']).'</td>
                <td>'.number_format($est['puntaje'], 2).'</td>
                <td>'.number_format($est['promedio'], 2).'</td>
              </tr>';
    $puesto++;
}
$html .= '</tbody></table>';
$html .= '</div>';

if (!empty($ranking_quintos)) {
    $html .= '<div class="page-break">';
    $html .= '<div class="titulo-grado">RANKING GENERAL DE QUINTO AÑO DE SECUNDARIA</div>';
    $html .= '<table>
                <thead>
                    <tr>
                        <th width="10%">PUESTO</th>
                        <th width="50%">ESTUDIANTE</th>
                        <th width="15%">SECCIÓN</th>
                        <th width="12%">PUNTAJE</th>
                        <th width="13%">PROMEDIO</th>
                    </tr>
                </thead>
                <tbody>';
    $puesto_q = 1;
    $color = false;
    foreach ($ranking_quintos as $est) {
        $clase = $color ? 'fila-impar' : 'fila-par';
        $color = !$color;
        $html .= '<tr class="'.$clase.'">
                    <td>'.$puesto_q.'</td>
                    <td class="text-left">'.htmlspecialchars($est['nombre']).'</td>
                    <td>'.htmlspecialchars($est['paralelo']).'</td>
                    <td>'.number_format($est['puntaje'], 2).'</td>
                    <td>'.number_format($est['promedio'], 2).'</td>
                  </tr>';
        $puesto_q++;
    }
    $html .= '</tbody></table>';
}

$html .= '</body></html>';

try {
    $options = new Options();
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', true);
    $options->set('dpi', 96);
    $options->set('defaultFont', 'Helvetica'); // Evita problemas con tildes

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8'); // Se asegura UTF-8
    $dompdf->setPaper('A4', 'landscape'); 
    $dompdf->render();

    $pdf_output = $dompdf->output();

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $nombre_archivo = 'Reporte Ranking por Puestos y Promedios - ' . str_replace(' ', ' ', $bimestre) . ' Bimestre (' . $anio_lectivo . ').pdf';

    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $nombre_archivo . '"');
    header('Content-Length: ' . strlen($pdf_output));
    header('Cache-Control: private, must-revalidate');
    header('Pragma: public');

    echo $pdf_output;
    exit;

} catch (\Exception $e) {
    if (ob_get_length()) ob_end_clean();
    echo "Error al generar el PDF con Dompdf: <pre>" . $e->getMessage() . "</pre>";
}

mysqli_close($conn);
exit;