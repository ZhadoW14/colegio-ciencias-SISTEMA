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
if (!is_numeric($bimestre) || $bimestre < 1 || $bimestre > 4) {
    die("Bimestre no válido.");
}
$bimestre_textos = [
    1 => 'I BIMESTRE',
    2 => 'II BIMESTRE',
    3 => 'III BIMESTRE',
    4 => 'IV BIMESTRE'
];
$bimestre_label = $bimestre_textos[$bimestre];
$nota_columna = 'nota_b' . $bimestre;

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

function es_materia_excluida($nombre_materia)
{
    $excluidas = [
        'tardanzas', 'faltas', 'tardanzas justificadas', 'faltas justificadas',
        'justificacion faltas', 'justificacion tardanzas', 'tutoria',
        'examen semanal', 'conducta/comportamiento', 'conducta', 'comportamiento',
    ];
    return in_array(normalizar_materia($nombre_materia), $excluidas, true);
}

// --- CONSULTA ACTUALIZADA CON HISTORIAL Y AÑO LECTIVO ---
$sql_datos = "
    SELECT 
        m.nombre AS materia,
        e.nombre AS estudiante_nombre,
        e.apellido AS estudiante_apellido,
        COALESCE(h.grado, e.grado) AS grado,
        COALESCE(h.paralelo, e.paralelo) AS paralelo,
        n.`{$nota_columna}` AS nota
    FROM 
        notas n
    INNER JOIN 
        estudiantes e ON e.id = n.estudiante_id
    INNER JOIN 
        materias m ON m.id = n.materia_id
    LEFT JOIN 
        estudiante_historial h ON e.id = h.estudiante_id AND h.anio_lectivo = ?
    WHERE 
        n.anio_lectivo = ?
        AND e.estado = 'activo'
        AND COALESCE(h.grado, e.grado) IN ('1', '2', '3', '4', '5', 'Primero', 'Segundo', 'Tercero', 'Cuarto', 'Quinto')
        AND n.`{$nota_columna}` IS NOT NULL
        AND n.`{$nota_columna}` != ''
        AND CAST(n.`{$nota_columna}` AS DECIMAL(5,2)) <= 12
    ORDER BY 
        m.nombre,
        FIELD(COALESCE(h.grado, e.grado), '1','2','3','4','5', 'Primero', 'Segundo', 'Tercero', 'Cuarto', 'Quinto'),
        COALESCE(h.paralelo, e.paralelo),
        e.apellido,
        e.nombre
";

$stmt = mysqli_prepare($conn, $sql_datos);
if (!$stmt) die("Error al preparar consulta: " . mysqli_error($conn));
mysqli_stmt_bind_param($stmt, "ii", $anio_lectivo, $anio_lectivo);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$cursos_datos = [];

if ($result && mysqli_num_rows($result) > 0) {
    while ($row = mysqli_fetch_assoc($result)) {
        $materia_raw = $row['materia'];
        
        if (es_materia_excluida($materia_raw)) continue;

        $materia_nombre = aplicar_reemplazo_materia($materia_raw);

        $cursos_datos[$materia_nombre][] = [
            'nombre_completo' => $row['estudiante_apellido'] . ', ' . $row['estudiante_nombre'],
            'grado' => $row['grado'],
            'paralelo' => $row['paralelo'],
            'nota' => $row['nota']
        ];
    }
}

if (empty($cursos_datos)) {
    die("No se encontraron estudiantes activos con notas menores o iguales a 12 en el bimestre seleccionado para el año " . $anio_lectivo . ".");
}

$html = '
<html>
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 110px 40px 30px 40px; }
    body { font-family: "Helvetica", Arial, sans-serif; font-size: 11px; color: #333; }
    
    header {
        position: fixed;
        top: -70px; 
        left: 0;
        right: 0;
        height: 60px;
        text-align: center;
        border-bottom: 3px solid #C00000;
        padding-bottom: 5px;
    }
    header h1 { margin: 0; font-size: 18px; color: #C00000; text-transform: uppercase; }
    header p { margin: 5px 0 0 0; font-size: 12px; color: #666; }

    .titulo-materia { 
        text-align: center; 
        font-size: 14px; 
        font-weight: bold; 
        color: #000;
        margin-bottom: 15px;
        padding-bottom: 5px;
        border-bottom: 2px solid #222; 
        text-transform: uppercase;
    }

    table { width: 100%; border-collapse: collapse; font-size: 11px; margin-bottom: 20px; }
    
    th { 
        background-color: #222; 
        color: #fff; 
        padding: 8px; 
        text-align: center; 
        font-size: 10px;
        text-transform: uppercase; 
        border: 1px solid #444; 
    }
    
    td { padding: 6px 8px; border: 1px solid #ccc; text-align: center; }
    
    .fila-impar { background-color: #f2f2f2; }
    .fila-par { background-color: #FFFFFF; }

    td.text-left { text-align: left; }
    
    td.nota-baja { color: #C00000; font-weight: bold; }
    
    .materia-container { margin-bottom: 10px; }
    
    .page-break { page-break-before: always; }
</style>
</head>
<body>

<header>
    <h1>I.E.P. CIENCIAS - TACNA</h1>
    <p>REPORTE DE NOTAS MENORES A 12 - ' . $bimestre_label . ' (' . $anio_lectivo . ')</p>
</header>
';

$primera_materia = true;

foreach ($cursos_datos as $materia => $estudiantes) {
    
    $clase_salto = $primera_materia ? '' : 'page-break';
    
    $html .= '<div class="materia-container ' . $clase_salto . '">';
              
    $html .= '<div class="titulo-materia">CURSO: ' . mb_strtoupper(htmlspecialchars($materia), 'UTF-8') . '</div>';
    
    $html .= '<table>
                <thead>
                    <tr>
                        <th width="8%">N°</th>
                        <th width="15%">GRADO/SEC</th>
                        <th width="62%">ESTUDIANTE (APELLIDOS Y NOMBRES)</th>
                        <th width="15%">NOTA</th>
                    </tr>
                </thead>
                <tbody>';
    
    $contador = 1;
    $color = false;
    
    foreach ($estudiantes as $est) {
        $clase = $color ? 'fila-impar' : 'fila-par';
        $color = !$color;
        
        $grado_sec = $est['grado'] . ' - ' . $est['paralelo'];
        
        $html .= '<tr class="'.$clase.'">
                    <td>'.$contador.'</td>
                    <td>'.htmlspecialchars($grado_sec).'</td>
                    <td class="text-left">'.htmlspecialchars($est['nombre_completo']).'</td>
                    <td class="nota-baja">'.number_format((float)$est['nota'], 2).'</td>
                  </tr>';
        $contador++;
    }
    
    $html .= '</tbody></table>';
    $html .= '</div>';
    
    $primera_materia = false;
}

$html .= '</body></html>';

try {
    $options = new Options();
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', true);
    $options->set('dpi', 96);
    
    // Forzar fuente para evitar problemas de caracteres extraños (tildes, ñ)
    $options->set('defaultFont', 'Helvetica');

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8'); // Asegurar UTF-8
    $dompdf->setPaper('A4', 'portrait'); // Vertical
    $dompdf->render();

    $pdf_output = $dompdf->output();

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $nombre_archivo = 'Reporte Notas Menores a 13 - ' . str_replace(' ', ' ', $bimestre) . ' Bimestre (' . $anio_lectivo . ').pdf';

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