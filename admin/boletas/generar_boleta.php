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

function format_note_integer($raw_note)
{
    if (is_numeric($raw_note)) {
        return number_format((float)$raw_note, 0, '', '');
    }
    return '';
}

function convertir_nota_a_letra($nota)
{
    if (!is_numeric($nota)) return '';
    $nota = (int)$nota;
    if ($nota >= 18) return 'AD';
    if ($nota >= 14) return 'A';
    if ($nota >= 11) return 'B';
    return 'C';
}

function aplicar_reemplazo_materia($materia_nombre)
{
    $long_name  = "DESARROLLO PERSONAL CIUDADANÍA Y CIVICA";
    $short_name = "DPCC";
    if (mb_strtoupper(trim($materia_nombre)) === $long_name) {
        return $short_name;
    }
    return $materia_nombre;
}

function normalizar_materia($nombre)
{
    $nombre = mb_strtolower(trim($nombre), 'UTF-8');
    $reemplazos = [
        'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n',
    ];
    return strtr($nombre, $reemplazos);
}

function es_materia_sin_notas($nombre_materia)
{
    $sin_notas = [
        'tardanzas', 'faltas', 'tardanzas justificadas', 'faltas justificadas',
        'justificacion faltas', 'justificacion tardanzas', 'tutoria', 'examen semanal',
    ];
    return in_array(normalizar_materia($nombre_materia), $sin_notas);
}

if (!$conn) {
    ob_end_clean();
    die("Error de conexion a la base de datos.");
}

$id_estudiante = isset($_REQUEST['id_estudiante']) ? (int)$_REQUEST['id_estudiante'] : 0;
$bimestre = isset($_REQUEST['bimestre']) ? (int)$_REQUEST['bimestre'] : 0;

// --- NUEVO: RECIBIR EL AÑO LECTIVO ---
$anio_lectivo = isset($_REQUEST['anio']) ? (int)$_REQUEST['anio'] : (int)date("Y");

if ($id_estudiante <= 0) {
    ob_end_clean();
    die("ID de estudiante no válido.");
}

if ($bimestre < 1 || $bimestre > 4) {
    $bimestre = 0; // Consolidado
}

// 1. Obtener datos actuales del estudiante
$sql_estudiante = "SELECT id, nombre, apellido, grado, paralelo FROM estudiantes WHERE id = ? AND estado = 'activo'";
$stmt_est = mysqli_prepare($conn, $sql_estudiante);
mysqli_stmt_bind_param($stmt_est, "i", $id_estudiante);
mysqli_stmt_execute($stmt_est);
$res_est = mysqli_stmt_get_result($stmt_est);
$estudiante = mysqli_fetch_assoc($res_est);
mysqli_stmt_close($stmt_est);

if (!$estudiante) {
    ob_end_clean();
    die("Estudiante no encontrado o inactivo.");
}

// 2. Lógica para mostrar el grado correcto (Historial vs Actual)
$grado = $estudiante['grado'];
$paralelo = $estudiante['paralelo'];

// Si el año solicitado es diferente al actual, buscamos en el historial
if ($anio_lectivo != date('Y')) {
    $stmt_hist = mysqli_prepare($conn, "SELECT grado, paralelo FROM estudiante_historial WHERE estudiante_id = ? AND anio_lectivo = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_hist, "is", $id_estudiante, $anio_lectivo);
    mysqli_stmt_execute($stmt_hist);
    $res_hist = mysqli_stmt_get_result($stmt_hist);
    if ($hist = mysqli_fetch_assoc($res_hist)) {
        $grado = $hist['grado'];
        $paralelo = $hist['paralelo'];
    }
    mysqli_stmt_close($stmt_hist);
}

// 3. Buscar las notas EXCLUSIVAMENTE del año solicitado
$sql_all_notes = "
    SELECT
        n.nota_b1, n.nota_b2, n.nota_b3, n.nota_b4,
        n.conclusion_descriptiva_b1, n.conclusion_descriptiva_b2,
        n.conclusion_descriptiva_b3, n.conclusion_descriptiva_b4,
        m.nombre AS materia_nombre
    FROM notas n
    JOIN materias m ON n.materia_id = m.id
    WHERE 
        n.anio_lectivo = ?
        AND n.estudiante_id = ?
    ORDER BY m.nombre
";
$stmt_notes = mysqli_prepare($conn, $sql_all_notes);
mysqli_stmt_bind_param($stmt_notes, "si", $anio_lectivo, $id_estudiante);
mysqli_stmt_execute($stmt_notes);
$res_notes = mysqli_stmt_get_result($stmt_notes);
$notas_data = mysqli_fetch_all($res_notes, MYSQLI_ASSOC);
mysqli_stmt_close($stmt_notes);

// 4. Calcular Ranking (solo para el año solicitado y el grado correspondiente)
$sql_ranking = "
    SELECT e.id, m.nombre AS materia_nombre, n.nota_b1, n.nota_b2, n.nota_b3, n.nota_b4
    FROM estudiantes e
    LEFT JOIN notas n ON e.id = n.estudiante_id AND n.anio_lectivo = ?
    LEFT JOIN materias m ON n.materia_id = m.id
    WHERE e.grado = ? AND e.paralelo = ? AND e.estado = 'activo'
";
$stmt_ranking = mysqli_prepare($conn, $sql_ranking);
mysqli_stmt_bind_param($stmt_ranking, "sss", $anio_lectivo, $grado, $paralelo);
mysqli_stmt_execute($stmt_ranking);
$res_ranking = mysqli_stmt_get_result($stmt_ranking);

$promedios_alumnos = [];
$temp_notas = [];

while ($row = mysqli_fetch_assoc($res_ranking)) {
    $id_alumno = $row['id'];
    if (!isset($temp_notas[$id_alumno])) $temp_notas[$id_alumno] = [];
    if ($row['materia_nombre']) $temp_notas[$id_alumno][] = $row;
}
mysqli_stmt_close($stmt_ranking);

foreach ($temp_notas as $id_alumno => $materias) {
    $suma_notas = 0;
    $cant_materias = 0;
    foreach ($materias as $mat) {
        if (es_materia_sin_notas($mat['materia_nombre'])) continue;

        if ($bimestre > 0) {
            $nota = $mat['nota_b' . $bimestre] ?? null;
            if (is_numeric($nota) && (float)$nota > 0) {
                $suma_notas += (float)$nota;
                $cant_materias++;
            }
        } else {
            $suma_bim = 0; $cant_bim = 0;
            for ($i = 1; $i <= 4; $i++) {
                $nota = $mat['nota_b' . $i] ?? null;
                if (is_numeric($nota) && (float)$nota > 0) {
                    $suma_bim += (float)$nota; $cant_bim++;
                }
            }
            if ($cant_bim > 0) {
                $suma_notas += ($suma_bim / $cant_bim);
                $cant_materias++;
            }
        }
    }
    $promedios_alumnos[$id_alumno] = $cant_materias > 0 ? round($suma_notas / $cant_materias, 2) : 0;
}

arsort($promedios_alumnos);
$rank_map = [];
$puesto = 1;
foreach ($promedios_alumnos as $id_alumno => $prom) {
    $rank_map[$id_alumno] = $puesto++;
}

$puesto_salon = $rank_map[$id_estudiante] ?? 'N/D';
$promedio_general_estudiante = $promedios_alumnos[$id_estudiante] ?? 0;
$promedio_general_mostrado = ($promedio_general_estudiante > 0) ? number_format($promedio_general_estudiante, 2) : '-';

// ... EL RESTO DEL CÓDIGO HTML Y GENERACIÓN DE PDF SE MANTIENE IGUAL ...
// (Solo cambia la variable $anio_actual por $anio_lectivo en el HTML de abajo)

$logo_peru_src = '';
$logo_ciencias_src = '';
if (file_exists(__DIR__ . '/logo_izquierdo.png')) {
    $logo_peru_src = 'data:image/png;base64,' . base64_encode(file_get_contents(__DIR__ . '/logo_izquierdo.png'));
}
if (file_exists(__DIR__ . '/logo_derecho.png')) {
    $logo_ciencias_src = 'data:image/png;base64,' . base64_encode(file_get_contents(__DIR__ . '/logo_derecho.png'));
}

$nombre_tutor = "_________________________";

// IMPORTANTE: El tutor se busca usando el grado y paralelo de ESE AÑO ($grado, $paralelo)
$sql_tutor = "
    SELECT p.nombres, p.apellidos
    FROM profesor_materia pm
    INNER JOIN profesores p ON pm.profesor_id = p.id
    LEFT JOIN materias m ON pm.materia_id = m.id
    WHERE pm.grado = ? AND pm.paralelo = ? AND pm.activo = 1 
    ORDER BY (m.nombre LIKE '%tutor%') DESC, pm.id ASC 
    LIMIT 1
";

$stmt_tutor = mysqli_prepare($conn, $sql_tutor);
if ($stmt_tutor) {
    mysqli_stmt_bind_param($stmt_tutor, "ss", $grado, $paralelo);
    mysqli_stmt_execute($stmt_tutor);
    $res_tutor = mysqli_stmt_get_result($stmt_tutor);
    if ($fila_tutor = mysqli_fetch_assoc($res_tutor)) {
        $nombre_tutor = trim(trim($fila_tutor['apellidos'] ?? '') . ', ' . trim($fila_tutor['nombres'] ?? ''), ', ');
        if ($nombre_tutor === '') $nombre_tutor = "_________________________";
    }
    mysqli_stmt_close($stmt_tutor);
}

$html = '
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
<style>
    @page { margin: 5mm 8mm; }
    body { font-family: "Arial", sans-serif; font-size: 9px; margin: 0; padding: 0; }
    .page-break { page-break-after: always; }
    .titulo-boleta { page-break-after: avoid; }
    .tabla-notas { page-break-inside: auto; }
    .tabla-notas thead { display: table-header-group; }
    .footer-section { page-break-inside: avoid; margin-top: 15px; }
    .title-header-table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 5px; }
    .title-header-table td { vertical-align: middle; text-align: center; height: 70px; }
    .title-header-table .logo-col { width: 120px; }
    .title-header-table .logo-col img { max-width: 100px; max-height: 80px; height: auto; width: auto; }
    .title-header-table .title-col { font-size: 13px; font-weight: bold; }
    table { margin-top: 8px !important; margin-bottom: 8px !important; }
    .minedu-table { border-collapse: collapse; font-size: 9px; width: 100%; height: auto; }
    .minedu-table td { border: 1px solid #000; padding: 3px 4px; vertical-align: middle; }
    .minedu-table .label { font-weight: bold; width: 15%; }
    .minedu-table .value { width: 35%; }
    .student-table { border-collapse: collapse; font-size: 8px; width: 100%; }
    .student-table td { border: 1px solid #000; padding: 3px; }
    .student-table .label { font-weight: bold; width: 50%; }
    .tabla-notas { width: 100%; border-collapse: collapse; font-size: 7px; }
    .tabla-notas th, .tabla-notas td { border: 1px solid #000; padding: 3px; text-align: center; vertical-align: middle; }
    .tabla-notas th { background-color: #D4E3FF; font-weight: bold; font-size: 7px; padding: 3px; }
    .tabla-notas .col-area { width: 28%; text-align: left; font-size: 7px;}
    .tabla-notas .col-nl-num { width: 4%; }
    .tabla-notas .col-nl-letra { width: 4%; }
    .tabla-notas .col-cd { width: 10%; text-align: left; font-size: 6px !important; vertical-align: top; padding: 2px !important; }
    .footer-table { width: 100%; border-collapse: collapse; margin-bottom: 5px;}
    .footer-table .label { font-weight: bold; border: 1px solid #000; padding: 3px; background-color: #F0F0F0; }
    .footer-table .value { border: 1px solid #000; padding: 3px; text-align: center; }
    .legend-section { width: 100%; }
    .legend-table { width: 100%; border-collapse: collapse; font-size: 6px; }
    .legend-table td { border: 1px solid #000; padding: 3px; width: 50%; vertical-align: top; text-align: left; }
    .recommendations { border: 1px solid #000; padding: 4px; min-height: 25px; font-size: 7px; margin-top: 5px; }
    .signatures { margin-top: 50px; width: 100%; font-size: 8px; text-align: center; page-break-inside: avoid; }
    .signatures table { width: 100%; border-collapse: collapse; }
    .signatures td { width: 45%; text-align: center; padding-top: 5px; vertical-align: top; }
    .signatures .spacer { width: 10%; display: table-cell !important; }
    .signatures .line { border-top: 1px solid #000; width: 60%; margin: 0 auto 3px auto; }
</style>
</head>
<body>';

$puntaje_total = 0;

$html .= '<div class="titulo-boleta">';
$html .= '
    <table class="title-header-table">
        <tr>
            <td class="logo-col">' . ($logo_peru_src ? '<img src="' . $logo_peru_src . '">' : '') . '</td>
            <td class="title-col">INFORME DE PROGRESO DEL ESTUDIANTE - ' . ($bimestre > 0 ? $bimestre . '° BIMESTRE ' : '') . $anio_lectivo . '</td>
            <td class="logo-col">' . ($logo_ciencias_src ? '<img src="' . $logo_ciencias_src . '">' : '') . '</td>
        </tr>
    </table>';

$html .= '
    <table class="minedu-table">
        <tr>
            <td class="label">DRE:</td> <td class="value">TACNA</td>
            <td class="label">UGEL:</td> <td class="value">TACNA</td>
        </tr>
        <tr>
            <td class="label">Nivel:</td> <td class="value">SECUNDARIA</td>
            <td class="label">Cod. Modular:</td> <td class="value">3042173-0</td>
        </tr>
        <tr>
            <td class="label">Institucion Educativa:</td> <td class="value">CIENCIAS-TACNA</td>
            <td class="label">Grado / Seccion:</td> <td class="value">' . htmlspecialchars($grado) . ' / ' . htmlspecialchars($paralelo) . '</td>
        </tr>
    </table>';

$html .= '<table class="student-table"><tr> <td class="label">Apellidos y nombres del estudiante:</td> <td class="value">' . htmlspecialchars($estudiante['apellido']) . ', ' . htmlspecialchars($estudiante['nombre']) . '</td> </tr></table>';
$html .= '</div>';

$html .= '<table class="tabla-notas"><thead>';
$html .= '<tr> <th rowspan="3" class="col-area">ÁREA CURRICULAR</th> <th colspan="12">BIMESTRE</th> </tr>';
$html .= '<tr> <th colspan="3">PRIMER BIMESTRE</th> <th colspan="3">SEGUNDO BIMESTRE</th> <th colspan="3">TERCER BIMESTRE</th> <th colspan="3">CUARTO BIMESTRE</th> </tr>';
$html .= '<tr> <th class="col-nl-num">NL</th> <th class="col-nl-letra">NL</th> <th class="col-cd">OBSERVACION</th> <th class="col-nl-num">NL</th> <th class="col-nl-letra">NL</th> <th class="col-cd">OBSERVACION</th> <th class="col-nl-num">NL</th> <th class="col-nl-letra">NL</th> <th class="col-cd">OBSERVACION</th> <th class="col-nl-num">NL</th> <th class="col-nl-letra">NL</th> <th class="col-cd">OBSERVACION</th> </tr>';
$html .= '</thead><tbody>';

$conteo_niveles = ['AD' => 0, 'A' => 0, 'B' => 0, 'C' => 0];

if (!empty($notas_data)) {
    $cursos_normales = [];
    $curso_conducta = null;

    foreach ($notas_data as $fila_nota) {
        $nombre_materia = mb_strtoupper(trim($fila_nota['materia_nombre']));

        if (es_materia_sin_notas($fila_nota['materia_nombre'])) {
            continue;
        }

        if ($bimestre > 0) {
            $nota_calc = $fila_nota['nota_b' . $bimestre] ?? null;
            if (is_numeric($nota_calc) && (float)$nota_calc > 0) {
                $puntaje_total += (float)$nota_calc;
            }
        } else {
            for ($i = 1; $i <= 4; $i++) {
                $nota_calc = $fila_nota['nota_b' . $i] ?? null;
                if (is_numeric($nota_calc) && (float)$nota_calc > 0) {
                    $puntaje_total += (float)$nota_calc;
                }
            }
        }

        if ($nombre_materia === 'CONDUCTA/COMPORTAMIENTO') {
            $curso_conducta = $fila_nota;
        } else {
            $cursos_normales[] = $fila_nota;
        }
        
        if ($bimestre > 0) {
            $nota_raw = $fila_nota['nota_b' . $bimestre] ?? '';
            if (is_numeric($nota_raw)) {
                $letra = convertir_nota_a_letra($nota_raw);
                if ($letra !== '') $conteo_niveles[$letra]++;
            }
        } else {
            for ($j = 1; $j <= 4; $j++) {
                $nota_raw = $fila_nota['nota_b' . $j] ?? '';
                if (is_numeric($nota_raw)) {
                    $letra = convertir_nota_a_letra($nota_raw);
                    if ($letra !== '') $conteo_niveles[$letra]++;
                }
            }
        }
    }

    foreach ($cursos_normales as $fila_nota) {
        $materia_nombre = htmlspecialchars(mb_strtoupper(aplicar_reemplazo_materia($fila_nota['materia_nombre'])));
        $html .= '<tr><td class="col-area">' . $materia_nombre . '</td>';
        for ($j = 1; $j <= 4; $j++) {
            $nota_key = 'nota_b' . $j;
            $cd_key   = 'conclusion_descriptiva_b' . $j;
            $nota_raw = $fila_nota[$nota_key] ?? '';
            $nota_val = htmlspecialchars(format_note_integer($nota_raw));
            $letra_val = htmlspecialchars(convertir_nota_a_letra($nota_raw));
            $cd_val = htmlspecialchars($fila_nota[$cd_key] ?? '');
            if ($cd_val === '0' || strcasecmp($cd_val, 'NULL') == 0 || $cd_val === '\'NULL\'') {
                $cd_val = '';
            }
            $html .= '<td class="col-nl-num">' . $nota_val . '</td><td class="col-nl-letra">' . $letra_val . '</td><td class="col-cd">' . $cd_val . '</td>';
        }
        $html .= '</tr>';
    }

    if ($curso_conducta !== null) {
        $html .= '<tr><td colspan="13" style="height:15px; background:#fff;"></td></tr>';
        $materia_nombre = htmlspecialchars(mb_strtoupper($curso_conducta['materia_nombre']));
        $html .= '<tr><td class="col-area"><strong>' . $materia_nombre . '</strong></td>';
        for ($j = 1; $j <= 4; $j++) {
            $nota_key = 'nota_b' . $j;
            $cd_key   = 'conclusion_descriptiva_b' . $j;
            $nota_raw = $curso_conducta[$nota_key] ?? '';
            $nota_val = htmlspecialchars(format_note_integer($nota_raw));
            $letra_val = htmlspecialchars(convertir_nota_a_letra($nota_raw));
            $cd_val = htmlspecialchars($curso_conducta[$cd_key] ?? '');
            if ($cd_val === '0' || strcasecmp($cd_val, 'NULL') == 0 || $cd_val === '\'NULL\'') {
                $cd_val = '';
            }
            $html .= '<td class="col-nl-num">' . $nota_val . '</td><td class="col-nl-letra">' . $letra_val . '</td><td class="col-cd">' . $cd_val . '</td>';
        }
        $html .= '</tr>';
    }
}
$html .= '</tbody></table>';

$total_notas = array_sum($conteo_niveles); 

if ($conteo_niveles['C'] > 0) {
    $porcentaje_c = $conteo_niveles['C'] / $total_notas;
    if ($porcentaje_c > 0.5) {
        $rec_text = 'El/La estudiante presenta dificultades significativas para alcanzar los aprendizajes esperados en la mayoría de las áreas. Se requiere acompañamiento urgente y un plan de refuerzo prioritario.';
    } elseif ($porcentaje_c == 0.5 || $conteo_niveles['C'] >= max($conteo_niveles['B'], $conteo_niveles['A'], $conteo_niveles['AD'])) {
        $rec_text = 'Muestra avances parciales en algunas competencias, pero mantiene un nivel de inicio en la mitad de las asignaturas. Es necesario reforzar hábitos de estudio y compromiso académico.';
    } else {
        $rec_text = 'Buen desempeño general en la mayoría de áreas, aunque se observan dificultades puntuales en asignaturas específicas que requieren atención.';
    }
} elseif ($conteo_niveles['B'] > 0) {
    $porcentaje_b = $conteo_niveles['B'] / $total_notas;
    if ($porcentaje_b > 0.5) {
        $rec_text = 'El/La estudiante se encuentra en proceso de desarrollo de las competencias. Muestra interés, pero requiere mayor autonomía y consolidar aprendizajes.';
    } elseif ($porcentaje_b == 0.5 || $conteo_niveles['B'] >= max($conteo_niveles['A'], $conteo_niveles['AD'])) {
        $rec_text = 'Desempeño aceptable y en constante avance. Se observa potencial para alcanzar niveles superiores si se incrementa la exigencia personal.';
    } else {
        $rec_text = 'Excelente desempeño en general, con pequeños aspectos por pulir para alcanzar el logro destacado en la totalidad de las áreas.';
    }
} elseif ($conteo_niveles['A'] > 0) {
    $porcentaje_a = $conteo_niveles['A'] / $total_notas;
    if ($porcentaje_a > 0.5) {
        $rec_text = 'Demuestra un nivel satisfactorio de logro en las competencias del grado. Cumple de manera responsable con las actividades propuestas.';
    } elseif ($porcentaje_a == 0.5 || $conteo_niveles['A'] >= $conteo_niveles['AD']) {
        $rec_text = 'Logro adecuado de los aprendizajes esperados en gran parte de las asignaturas, mostrando equilibrio y buen ritmo académico.';
    } else {
        $rec_text = 'Consigue el logro esperado en áreas puntuales. Se requiere mayor constancia para trasladar esos resultados al resto de asignaturas.';
    }
} elseif ($conteo_niveles['AD'] > 0) {
    $porcentaje_ad = $conteo_niveles['AD'] / $total_notas;
    if ($porcentaje_ad > 0.5) {
        $rec_text = 'Desempeño sobresaliente. Demuestra autonomía, liderazgo y capacidad para ir más allá de los aprendizajes esperados en el grado.';
    } elseif ($porcentaje_ad == 0.5) {
        $rec_text = 'Destacado rendimiento en múltiples áreas del currículo, evidenciando un alto compromiso con su proceso formativo.';
    } else {
        $rec_text = 'Muestra capacidades sobresalientes en áreas específicas, alcanzando el logro destacado con creatividad e iniciativa.';
    }
} else {
    $rec_text = 'No se registran suficientes calificaciones para generar un comentario descriptivo en este periodo.';
}

$nombre_director = "LIC. AMALIA VANESSA DELGADO GUTIERREZ";

$notas_tardanzas      = ['b1'=>'','b2'=>'','b3'=>'','b4'=>''];
$notas_faltas         = ['b1'=>'','b2'=>'','b3'=>'','b4'=>''];
$notas_tardanzas_just = ['b1'=>'','b2'=>'','b3'=>'','b4'=>''];
$notas_faltas_just    = ['b1'=>'','b2'=>'','b3'=>'','b4'=>''];

foreach ($notas_data as $fila_extra) {
    $nombre_extra = normalizar_materia($fila_extra['materia_nombre']);
    if ($nombre_extra === 'tardanzas') {
        $notas_tardanzas['b1'] = format_note_integer($fila_extra['nota_b1'] ?? '');
        $notas_tardanzas['b2'] = format_note_integer($fila_extra['nota_b2'] ?? '');
        $notas_tardanzas['b3'] = format_note_integer($fila_extra['nota_b3'] ?? '');
        $notas_tardanzas['b4'] = format_note_integer($fila_extra['nota_b4'] ?? '');
    }
    if ($nombre_extra === 'faltas') {
        $notas_faltas['b1'] = format_note_integer($fila_extra['nota_b1'] ?? '');
        $notas_faltas['b2'] = format_note_integer($fila_extra['nota_b2'] ?? '');
        $notas_faltas['b3'] = format_note_integer($fila_extra['nota_b3'] ?? '');
        $notas_faltas['b4'] = format_note_integer($fila_extra['nota_b4'] ?? '');
    }
    if ($nombre_extra === 'tardanzas justificadas' || $nombre_extra === 'justificacion tardanzas') {
        $notas_tardanzas_just['b1'] = format_note_integer($fila_extra['nota_b1'] ?? '');
        $notas_tardanzas_just['b2'] = format_note_integer($fila_extra['nota_b2'] ?? '');
        $notas_tardanzas_just['b3'] = format_note_integer($fila_extra['nota_b3'] ?? '');
        $notas_tardanzas_just['b4'] = format_note_integer($fila_extra['nota_b4'] ?? '');
    }
    if ($nombre_extra === 'faltas justificadas' || $nombre_extra === 'justificacion faltas') {
        $notas_faltas_just['b1'] = format_note_integer($fila_extra['nota_b1'] ?? '');
        $notas_faltas_just['b2'] = format_note_integer($fila_extra['nota_b2'] ?? '');
        $notas_faltas_just['b3'] = format_note_integer($fila_extra['nota_b3'] ?? '');
        $notas_faltas_just['b4'] = format_note_integer($fila_extra['nota_b4'] ?? '');
    }
}

$html .= '<div class="footer-section">';
$html .= '
    <table class="footer-table" style="width:100%; font-size:7px;">
        <tr>
            <td class="label" style="width:30%;">NIVEL O PUESTO DE RANKING EN EL SALON:</td>
            <td class="value" style="width:8%;">' . htmlspecialchars($puesto_salon) . '</td>
            <td class="label" style="width:12%;">TARDANZAS</td>
            <td class="value">' . $notas_tardanzas['b1'] . '</td>
            <td class="value">' . $notas_tardanzas['b2'] . '</td>
            <td class="value">' . $notas_tardanzas['b3'] . '</td>
            <td class="value">' . $notas_tardanzas['b4'] . '</td>
        </tr>
        <tr>
            <td class="label">PROMEDIO GENERAL:</td>
            <td class="value">' . $promedio_general_mostrado . '</td>
            <td class="label">FALTAS</td>
            <td class="value">' . $notas_faltas['b1'] . '</td>
            <td class="value">' . $notas_faltas['b2'] . '</td>
            <td class="value">' . $notas_faltas['b3'] . '</td>
            <td class="value">' . $notas_faltas['b4'] . '</td>
        </tr>
        <tr>
            <td class="label">PUNTAJE:</td>
            <td class="value">' . htmlspecialchars(number_format($puntaje_total, 0)) . '</td>
            <td class="label">TARD. JUST.</td>
            <td class="value">' . $notas_tardanzas_just['b1'] . '</td>
            <td class="value">' . $notas_tardanzas_just['b2'] . '</td>
            <td class="value">' . $notas_tardanzas_just['b3'] . '</td>
            <td class="value">' . $notas_tardanzas_just['b4'] . '</td>
        </tr>
        <tr>
            <td class="label">&nbsp;</td>
            <td class="value">&nbsp;</td>
            <td class="label">FALTAS JUST.</td>
            <td class="value">' . $notas_faltas_just['b1'] . '</td>
            <td class="value">' . $notas_faltas_just['b2'] . '</td>
            <td class="value">' . $notas_faltas_just['b3'] . '</td>
            <td class="value">' . $notas_faltas_just['b4'] . '</td>
        </tr>
    </table>
    ';

$html .= '<div class="legend-section"><table class="legend-table">';
$html .= '<tr> <td><strong>AD: LOGRO DESTACADO</strong><br>Cuando el estudiante evidencia un nivel superior a lo esperado respecto a la competencia.</td> <td><strong>A: LOGRO ESPERADO</strong><br>Cuando el estudiante evidencia el nivel esperado respecto a la competencia.</td> </tr>';
$html .= '<tr> <td><strong>B: EN PROCESO</strong><br>Cuando el estudiante está proximo o cerca al nivel esperado respecto a la competencia.</td> <td><strong>C: EN INICIO</strong><br>Cuando el estudiante muestra progreso mínimo en una competencia de acuerdo al nivel esperado.</td> </tr>';
$html .= '</table></div>';

$html .= '<div class="recommendations"> <strong>RECOMENDACIONES:</strong><br>' . htmlspecialchars($rec_text) . ' </div>';

$html .= '<div class="signatures"> <table><tr>';
$html .= '<td> <div class="line"></div>' . htmlspecialchars($nombre_tutor) . '<br>Tutor</td>';
$html .= '<td class="spacer"></td>';
$html .= '<td> <div class="line"></div>' . htmlspecialchars($nombre_director) . '<br>Directora</td>';
$html .= '</tr></table> </div>';
$html .= '</div>'; // Cierre footer-section

$html .= '</body></html>';

try {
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

    $nombre_archivo = 'Libreta ' . preg_replace('/[^A-Za-z0-9_-]/', ' ', $estudiante['apellido'] . ' ' . $estudiante['nombre']. ' - ' . $bimestre) . ' Bimestre (' . $anio_lectivo . ').pdf';

    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $nombre_archivo . '"; filename*=UTF-8\'\'' . rawurlencode($nombre_archivo));
    header('Content-Length: ' . strlen($pdf_output));
    header('Cache-Control: private, must-revalidate');
    header('Pragma: public');

    echo $pdf_output;
    exit;
    
} catch (\Exception $e) {
    if (ob_get_length()) {
        ob_end_clean();
    }
    echo "Error al generar el PDF con Dompdf: <pre>" . $e->getMessage() . "\n" . $e->getTraceAsString() . "</pre>";
}

mysqli_close($conn);
exit;