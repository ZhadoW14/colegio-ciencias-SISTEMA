<?php
session_start();

// 1. SEGURIDAD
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

// 2. CONEXIÓN DB
$configFile = __DIR__ . '/../../config/db.php';
if (file_exists($configFile)) {
    include $configFile;
} else {
    include "../../config/db.php";
}

// 3. AUTOLOAD DE DOMPDF
$autoload_paths = [
    __DIR__ . '/../../vendor/autoload.php',
    __DIR__ . '/../../vendor/dompdf/autoload.php',
];

$autoload_found = false;
foreach ($autoload_paths as $path) {
    if (file_exists($path)) {
        require_once $path;
        $autoload_found = true;
        break;
    }
}

if (!$autoload_found || !class_exists('Dompdf\Dompdf')) {
    die("Error: No se encontró la librería Dompdf. Verifica la instalación en /vendor/");
}

use Dompdf\Dompdf;
use Dompdf\Options;

// 4. PARÁMETROS
$materia_id = intval($_GET['materia_id'] ?? 0);
$grado      = trim($_GET['grado'] ?? '');
$paralelo   = trim($_GET['paralelo'] ?? '');
$anio       = date('Y');
$anio_str   = (string)$anio;

// Determinar el bimestre actual (igual que en index.php)
$fecha_actual = date('Y-m-d');
$bimestres = [
    1 => ['inicio' => "$anio-03-01", 'fin' => "$anio-05-31"],
    2 => ['inicio' => "$anio-06-01", 'fin' => "$anio-07-31"],
    3 => ['inicio' => "$anio-08-01", 'fin' => "$anio-10-31"],
    4 => ['inicio' => "$anio-11-01", 'fin' => "$anio-12-31"],
];
$BIMESTRE_ACTUAL = 0;
foreach ($bimestres as $num => $rango) {
    if ($fecha_actual >= $rango['inicio'] && $fecha_actual <= $rango['fin']) {
        $BIMESTRE_ACTUAL = $num;
        break;
    }
}

if (!$materia_id || !$grado || !$paralelo) {
    die("Parámetros inválidos");
}

// Variables dinámicas de la BD
$col_nota = "nota_b" . $BIMESTRE_ACTUAL;
$col_nl   = "nl_b" . $BIMESTRE_ACTUAL;
$col_conclu = "conclusion_descriptiva_b" . $BIMESTRE_ACTUAL;

// 5. DATOS DEL CURSO
$materia_nombre = '';
$stmt = mysqli_prepare($conn, "
    SELECT m.nombre 
    FROM materias m
    INNER JOIN profesor_materia pm ON m.id = pm.materia_id
    WHERE m.id = ? AND pm.profesor_id = ? AND pm.activo = 1
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "ii", $materia_id, $profesor_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($res);
if ($row) $materia_nombre = $row['nombre'];
mysqli_stmt_close($stmt);

if (!$materia_nombre) {
    die("No tienes permiso para ver este curso");
}

// 6. ALUMNOS Y NOTAS (Incluyendo la nueva tabla de detalles)
$alumnos = [];
$stmt = mysqli_prepare($conn, "
    SELECT 
        e.nombre, e.apellido,
        n.$col_nota AS nota_actual, 
        n.$col_nl AS nl_actual, 
        n.$col_conclu AS conclu_actual,
        d.nota_actitud, d.p1, d.p2, d.p3, d.p4, d.p5, d.p6, d.p7, d.nota_semanal, d.nota_bimestral
    FROM estudiantes e
    LEFT JOIN notas n ON e.id = n.estudiante_id 
                     AND n.materia_id = ? 
                     AND n.anio_lectivo = ?
    LEFT JOIN notas_detalle d ON n.id = d.nota_id 
                     AND d.anio_lectivo = ? 
                     AND d.bimestre = ?
    WHERE e.grado = ? AND e.paralelo = ?
      AND (e.estado = 'activo' OR e.estado IS NULL)
    ORDER BY e.apellido, e.nombre
");

if ($stmt) {
    mysqli_stmt_bind_param($stmt, "isisss", 
        $materia_id, 
        $anio_str, 
        $anio_str, 
        $BIMESTRE_ACTUAL, 
        $grado, 
        $paralelo
    );
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $alumnos[] = $row;
    }
    mysqli_stmt_close($stmt);
}
mysqli_close($conn);

$total = count($alumnos);

// ================================================================
// 7. HTML DEL PDF
// ================================================================
$html = '
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        @page {
            size: A4 landscape; /* Cambiado a Horizontal para que quepan todas las columnas */
            margin: 10mm 8mm;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 8.5px; /* Fuente más pequeña para la tabla ancha */
            color: #222;
            line-height: 1.2;
        }

        .header {
            text-align: center;
            margin-bottom: 8px;
            padding-bottom: 5px;
            border-bottom: 3px double #c1121f;
        }
        .header h1 { font-size: 14px; color: #c1121f; margin-bottom: 2px; font-weight: bold; }
        .header h2 { font-size: 11px; color: #333; margin-bottom: 2px; font-weight: bold; }
        .header p { font-size: 8px; color: #666; }

        .info-box {
            width: 100%;
            margin-bottom: 8px;
            background: #f8f9fa;
            border-left: 4px solid #c1121f;
            padding: 6px 10px;
            font-size: 9px;
        }
        .info-box table { width: 100%; border-collapse: collapse; }
        .info-box td { padding: 2px 0; }
        .info-box .label { color: #666; font-weight: bold; width: 80px; }
        .info-box .value { color: #222; font-weight: bold; }

        table.data {
            width: 100%;
            border-collapse: collapse;
            font-size: 8px;
        }
        table.data thead {
            background: #1a1a1a;
            color: #ffffff;
        }
        table.data thead th {
            padding: 5px 3px;
            text-align: center;
            text-transform: uppercase;
            border: 1px solid #444;
            font-weight: bold;
        }
        table.data thead th.left { text-align: left; }
        table.data tbody td {
            padding: 4px 3px;
            border: 1px solid #ddd;
            vertical-align: middle;
            text-align: center;
        }
        table.data tbody td.left { text-align: left; }
        table.data tbody tr:nth-child(even) td {
            background: #fafafa;
        }
        table.data tbody td.estudiante {
            font-weight: bold;
            font-size: 8.5px;
        }

        .nota-badge {
            display: inline-block;
            padding: 2px 4px;
            border-radius: 4px;
            font-weight: bold;
            font-size: 8.5px;
            min-width: 20px;
        }
        .nota-alta  { background: #d4edda; color: #155724; }
        .nota-media { background: #fff3cd; color: #856404; }
        .nota-baja  { background: #f8d7da; color: #721c24; }
        .nota-vacia { background: #eeeeee; color: #999999; }

        /* Colores N.L. */
        .nl-ad { background: #d4edda; color: #155724; }
        .nl-a  { background: #cce5ff; color: #004085; }
        .nl-b  { background: #fff3cd; color: #856404; }
        .nl-c  { background: #f8d7da; color: #721c24; }

        .conclusion {
            font-size: 7.5px;
            color: #555;
            font-style: italic;
            text-align: left;
        }

        .footer {
            margin-top: 15px;
            padding-top: 8px;
            border-top: 1px solid #ddd;
            font-size: 8px;
            color: #888;
            text-align: center;
        }
        .firma {
            margin-top: 25px;
            text-align: center;
        }
        .firma-line {
            border-top: 1px solid #333;
            width: 150px;
            margin: 0 auto 4px;
        }
        .firma-name { font-size: 9px; font-weight: bold; color: #333; }
        .firma-role { font-size: 8px; color: #666; }
    </style>
</head>
<body>

    <div class="header">
        <h1>I.E.P. CIENCIAS - TACNA</h1>
        <h2>REPORTE DE NOTAS - ' . $BIMESTRE_ACTUAL . 'TO BIMESTRE</h2>
        <p>Año lectivo ' . $anio . ' · Generado el ' . date('d/m/Y H:i') . '</p>
    </div>

    <div class="info-box">
        <table>
            <tr>
                <td class="label">Curso:</td>
                <td class="value">' . htmlspecialchars($materia_nombre) . '</td>
                <td class="label">Bimestre:</td>
                <td class="value">' . $BIMESTRE_ACTUAL . 'to Bimestre - ' . $anio . '</td>
                <td class="label">Grado y Secc.:</td>
                <td class="value">' . htmlspecialchars($grado . ' ' . $paralelo) . '</td>
            </tr>
            <tr>
                <td class="label">Docente:</td>
                <td class="value" colspan="5">' . htmlspecialchars($profesor_nombre) . '</td>
            </tr>
        </table>
    </div>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 25px;">#</th>
                <th class="left" style="width: 160px;">Apellidos y Nombres</th>
                <th style="width: 30px;">Act.<br>10%</th>
                <th style="width: 25px;">P1</th>
                <th style="width: 25px;">P2</th>
                <th style="width: 25px;">P3</th>
                <th style="width: 25px;">P4</th>
                <th style="width: 25px;">P5</th>
                <th style="width: 25px;">P6</th>
                <th style="width: 25px;">P7</th>
                <th style="width: 35px;">Prom.<br>Proc.<br>65%</th>
                <th style="width: 30px;">Sem.<br>10%</th>
                <th style="width: 30px;">Bim.<br>25%</th>
                <th style="width: 40px;">Prom.<br>Final</th>
                <th style="width: 30px;">N.L.</th>
                <th class="left">Conclusión Descriptiva</th>
            </tr>
        </thead>
        <tbody>';

if ($total > 0) {
    $i = 1;
    foreach ($alumnos as $a) {
        $nota_final = $a['nota_actual'];
        $nl         = $a['nl_actual'] ?? '';
        $conclu     = $a['conclu_actual'] ?? '';

        // Calcular Promedio de Proceso para mostrarlo en el PDF
        $sumP = (intval($a['p1'] ?? 0) + intval($a['p2'] ?? 0) + intval($a['p3'] ?? 0) + intval($a['p4'] ?? 0) + intval($a['p5'] ?? 0) + intval($a['p6'] ?? 0) + intval($a['p7'] ?? 0));
        $prom_proc = $sumP > 0 ? round($sumP / 7, 1) : '—';

        $nota_class = 'nota-vacia';
        if ($nota_final !== null && $nota_final !== '') {
            $n = floatval($nota_final);
            if ($n >= 14) $nota_class = 'nota-alta';
            elseif ($n >= 11) $nota_class = 'nota-media';
            else $nota_class = 'nota-baja';
        }

        $nl_class = '';
        switch ($nl) {
            case 'AD': $nl_class = 'nl-ad'; break;
            case 'A':  $nl_class = 'nl-a'; break;
            case 'B':  $nl_class = 'nl-b'; break;
            case 'C':  $nl_class = 'nl-c'; break;
        }

        $nota_texto = ($nota_final !== null && $nota_final !== '') ? number_format($nota_final, 1) : '—';
        $nl_texto   = $nl ?: '—';
        $conclu_texto = !empty($conclu) ? htmlspecialchars($conclu) : '<span style="color:#aaa;">—</span>';

        $html .= '
            <tr>
                <td>' . $i++ . '</td>
                <td class="left estudiante">' . htmlspecialchars($a['apellido'] . ', ' . $a['nombre']) . '</td>
                <td>' . intval($a['nota_actitud'] ?? 0) . '</td>
                <td>' . intval($a['p1'] ?? 0) . '</td>
                <td>' . intval($a['p2'] ?? 0) . '</td>
                <td>' . intval($a['p3'] ?? 0) . '</td>
                <td>' . intval($a['p4'] ?? 0) . '</td>
                <td>' . intval($a['p5'] ?? 0) . '</td>
                <td>' . intval($a['p6'] ?? 0) . '</td>
                <td>' . intval($a['p7'] ?? 0) . '</td>
                <td>' . $prom_proc . '</td>
                <td>' . intval($a['nota_semanal'] ?? 0) . '</td>
                <td>' . intval($a['nota_bimestral'] ?? 0) . '</td>
                <td><span class="nota-badge ' . $nota_class . '">' . $nota_texto . '</span></td>
                <td><span class="nota-badge ' . $nl_class . '">' . $nl_texto . '</span></td>
                <td class="conclusion">' . $conclu_texto . '</td>
            </tr>';
    }
} else {
    $html .= '
        <tr>
            <td colspan="16" style="text-align:center; padding: 15px; color:#999;">
                No hay estudiantes activos en este curso.
            </td>
        </tr>';
}

$html .= '
        </tbody>
    </table>

    <div class="footer">
        <div class="firma">
            <div class="firma-line"></div>
            <div class="firma-name">' . htmlspecialchars($profesor_nombre) . '</div>
            <div class="firma-role">Docente del Curso</div>
        </div>
    </div>

</body>
</html>';

// 8. CONFIGURAR DOMPDF
$options = new Options();
$options->set('isRemoteEnabled', true);
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');
$options->set('chroot', __DIR__);

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'landscape'); // Hoja Horizontal
$dompdf->render();

// 9. NOMBRE DEL ARCHIVO
$nombre_archivo = 'Reporte_' . preg_replace('/[^A-Za-z0-9]/', '_', $materia_nombre) 
                . '_' . preg_replace('/[^A-Za-z0-9]/', '_', $grado . '_' . $paralelo)
                . '_' . date('Ymd_His') . '.pdf';

// 10. ENVIAR PDF (inline o descarga)
$ver_en_navegador = isset($_GET['ver']) && $_GET['ver'] == '1';
$disposition = $ver_en_navegador ? 'inline' : 'attachment';

$pdf_content = $dompdf->output();

if (ob_get_level()) {
    ob_end_clean();
}

header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disposition . '; filename="' . $nombre_archivo . '"');
header('Content-Length: ' . strlen($pdf_content));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

echo $pdf_content;
exit;
?>