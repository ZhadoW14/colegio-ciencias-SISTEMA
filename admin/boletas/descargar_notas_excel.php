<?php
ob_start();

require '../../vendor/autoload.php';
include_once "../../config/db.php";

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

function aplicar_reemplazo_materia($materia_nombre)
{
    $long_name  = "DESARROLLO PERSONAL CIUDADANÍA Y CIVICA";
    $short_name = "DPCC";
    if (mb_strtoupper(trim($materia_nombre)) === $long_name) {
        return $short_name;
    }
    return $materia_nombre;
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
        'tardanzas','faltas','tardanzas justificadas','faltas justificadas',
        'justificacion faltas','justificacion tardanzas','tutoria',
        'examen semanal','conducta/comportamiento','conducta','comportamiento',
    ];
    return in_array(normalizar_materia($nombre_materia), $excluidas, true);
}

function nombre_bimestre($b)
{
    $map = [1 => '1er Bimestre', 2 => '2do Bimestre', 3 => '3er Bimestre', 4 => '4to Bimestre'];
    return $map[$b] ?? 'Bimestre';
}

$bimestre = isset($_POST['bimestre']) && is_numeric($_POST['bimestre']) ? (int)$_POST['bimestre'] : 1;
if ($bimestre < 1 || $bimestre > 4) $bimestre = 1;
$nota_columna   = 'nota_b' . $bimestre;
$bimestre_texto = nombre_bimestre($bimestre);

// --- NUEVO: RECIBIR EL AÑO LECTIVO ---
$anio_lectivo = isset($_POST['anio']) ? (int)$_POST['anio'] : (int)date('Y');

$sql = "
    SELECT
        e.id,
        CONCAT(e.apellido, ' ', e.nombre) AS estudiante,
        COALESCE(h.grado, e.grado) AS grado,
        COALESCE(h.paralelo, e.paralelo) AS paralelo,
        m.nombre AS materia_raw,
        n.`{$nota_columna}` AS nota
    FROM estudiantes e
    LEFT JOIN notas n
        ON e.id = n.estudiante_id
        AND n.anio_lectivo = ?
    LEFT JOIN materias m
        ON n.materia_id = m.id
    LEFT JOIN estudiante_historial h
        ON e.id = h.estudiante_id AND h.anio_lectivo = ?
    WHERE e.estado = 'activo'
      AND COALESCE(h.grado, e.grado) IN (
        '1','2','3','4','5','Primero','Segundo','Tercero','Cuarto','Quinto'
      )
    ORDER BY
        FIELD(COALESCE(h.grado, e.grado),'1','2','3','4','5','Primero','Segundo','Tercero','Cuarto','Quinto'),
        COALESCE(h.paralelo, e.paralelo),
        e.apellido,
        e.nombre,
        m.nombre
";

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    ob_end_clean();
    die("Error al preparar consulta: " . mysqli_error($conn));
}
// Se envían dos parámetros: el año para las notas y el año para el historial
mysqli_stmt_bind_param($stmt, "ii", $anio_lectivo, $anio_lectivo);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$datos_por_salon    = [];
$materias_por_salon = [];

while ($row = mysqli_fetch_assoc($result)) {
    if (empty($row['materia_raw'])) continue;
    if (es_materia_excluida($row['materia_raw'])) continue;

    $materia_display = aplicar_reemplazo_materia($row['materia_raw']);
    $grado    = $row['grado'];
    $paralelo = $row['paralelo'];
    $key_salon = $grado . '-' . $paralelo;
    $estudiante_nombre = $row['estudiante'];
    $nota = $row['nota'];

    if (!isset($datos_por_salon[$key_salon])) {
        $datos_por_salon[$key_salon] = [
            'info' => ['grado' => $grado, 'paralelo' => $paralelo],
            'estudiantes' => [],
        ];
    }
    if (!isset($datos_por_salon[$key_salon]['estudiantes'][$estudiante_nombre])) {
        $datos_por_salon[$key_salon]['estudiantes'][$estudiante_nombre] = [];
    }
    $datos_por_salon[$key_salon]['estudiantes'][$estudiante_nombre][$materia_display] = $nota;

    if (is_numeric($nota) && (float)$nota > 0) {
        $materias_por_salon[$key_salon][$materia_display] = true;
    }
}

$spreadsheet = new Spreadsheet();
$spreadsheet->removeSheetByIndex(0);

$styleTitulo = [
    'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FFFFFF'], 'name' => 'Calibri'],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => 'C00000']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
];

$styleSubtitulo = [
    'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '000000']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => 'F2F2F2']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
];

$styleHeaderMateria = [
    'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => '000000']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'FFFFFF']]],
];

$styleHeaderSub = [
    'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => 'FFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => 'C00000']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'FFFFFF']]],
];

$styleDato = [
    'font' => ['size' => 10, 'color' => ['rgb' => '000000']],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BFBFBF']]],
];

$styleDatoCentro = [
    'font' => ['size' => 10, 'color' => ['rgb' => '000000']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BFBFBF']]],
];

$styleZebra = [
    'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => 'F7F7F7']],
];

$styleSinNota = [
    'font' => ['color' => ['rgb' => '999999'], 'size' => 10],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BFBFBF']]],
];

$sheetIndex = 0;

foreach ($datos_por_salon as $key_salon => $salon_data) {
    $materias = array_keys($materias_por_salon[$key_salon] ?? []);
    sort($materias);
    if (empty($materias)) continue;

    $grado       = $salon_data['info']['grado'];
    $paralelo    = $salon_data['info']['paralelo'];
    $salon_title = trim($grado . ' ' . $paralelo);

    $sheet_name = preg_replace('/[:\\\\\\/\\?\\*\\[\\]]/', '', $salon_title . ' - NOTAS');
    $sheet_name = mb_substr($sheet_name, 0, 31, 'UTF-8');

    $sheet = $spreadsheet->createSheet($sheetIndex++);
    $sheet->setTitle($sheet_name);

    $total_cols = 3 + count($materias) * 2;
    $last_col   = Coordinate::stringFromColumnIndex($total_cols);

    $sheet->setCellValue('A1', "REPORTE DE NOTAS - {$salon_title} - {$bimestre_texto} {$anio_lectivo}");
    $sheet->mergeCells("A1:{$last_col}1");
    $sheet->getStyle('A1')->applyFromArray($styleTitulo);
    $sheet->getRowDimension(1)->setRowHeight(28);

    $sheet->setCellValue('A2', "Nivel: SECUNDARIA  |  I.E.P. CIENCIAS - TACNA  |  Año lectivo: {$anio_lectivo}");
    $sheet->mergeCells("A2:{$last_col}2");
    $sheet->getStyle('A2')->applyFromArray($styleSubtitulo);
    $sheet->getRowDimension(2)->setRowHeight(20);

    $sheet->setCellValue('A3', "AD = Logro Destacado (18-20)  |  A = Logro Esperado (14-17)  |  B = En Proceso (11-13)  |  C = En Inicio (0-10)");
    $sheet->mergeCells("A3:{$last_col}3");
    $sheet->getStyle('A3')->getFont()->setSize(9)->setItalic(true)->getColor()->setRGB('444444');
    $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

    $row_h1 = 5;
    $row_h2 = 6;

    $sheet->setCellValue('A5', 'GRADO');
    $sheet->setCellValue('B5', 'PARALELO');
    $sheet->setCellValue('C5', 'APELLIDOS Y NOMBRES');
    $sheet->mergeCells('A5:A6');
    $sheet->mergeCells('B5:B6');
    $sheet->mergeCells('C5:C6');

    $idx_col = 4;
    foreach ($materias as $materia) {
        $col_nl   = Coordinate::stringFromColumnIndex($idx_col);
        $col_let  = Coordinate::stringFromColumnIndex($idx_col + 1);
        $sheet->setCellValue("{$col_nl}{$row_h1}", mb_strtoupper($materia));
        $sheet->mergeCells("{$col_nl}{$row_h1}:{$col_let}{$row_h1}");
        $sheet->setCellValue("{$col_nl}{$row_h2}", 'NL');
        $sheet->setCellValue("{$col_let}{$row_h2}", 'LETRA');
        $idx_col += 2;
    }

    $sheet->getStyle("A{$row_h1}:{$last_col}{$row_h1}")->applyFromArray($styleHeaderMateria);
    $sheet->getStyle("A{$row_h2}:{$last_col}{$row_h2}")->applyFromArray($styleHeaderSub);
    $sheet->getStyle("A{$row_h1}:C{$row_h2}")->applyFromArray($styleHeaderMateria);
    $sheet->getRowDimension($row_h1)->setRowHeight(28);
    $sheet->getRowDimension($row_h2)->setRowHeight(18);

    $row_data = $row_h2 + 1;
    $zebra = false;
    foreach ($salon_data['estudiantes'] as $estudiante_nombre => $notas) {
        $sheet->setCellValue("A{$row_data}", $grado);
        $sheet->setCellValue("B{$row_data}", $paralelo);
        $sheet->setCellValue("C{$row_data}", $estudiante_nombre);

        $rango_base = "A{$row_data}:C{$row_data}";
        $sheet->getStyle($rango_base)->applyFromArray($styleDato);
        if ($zebra) {
            $sheet->getStyle($rango_base)->applyFromArray($styleZebra);
        }

        $idx_col = 4;
        foreach ($materias as $materia) {
            $nota_raw = $notas[$materia] ?? null;
            $col_nl   = Coordinate::stringFromColumnIndex($idx_col);
            $col_let  = Coordinate::stringFromColumnIndex($idx_col + 1);
            $celda_nl  = "{$col_nl}{$row_data}";
            $celda_let = "{$col_let}{$row_data}";

            if (is_numeric($nota_raw) && (float)$nota_raw > 0) {
                $nota_int = (int)$nota_raw;
                $letra    = convertir_nota_a_letra($nota_int);
                $sheet->setCellValue($celda_nl, $nota_int);
                $sheet->setCellValue($celda_let, $letra);
                $sheet->getStyle($celda_nl)->applyFromArray($styleDatoCentro);
                $sheet->getStyle($celda_let)->applyFromArray($styleDatoCentro);
                if ($zebra) {
                    $sheet->getStyle($celda_nl)->applyFromArray($styleZebra);
                    $sheet->getStyle($celda_let)->applyFromArray($styleZebra);
                }
            } else {
                $sheet->setCellValue($celda_nl, '-');
                $sheet->setCellValue($celda_let, '-');
                $sheet->getStyle($celda_nl)->applyFromArray($styleSinNota);
                $sheet->getStyle($celda_let)->applyFromArray($styleSinNota);
                if ($zebra) {
                    $sheet->getStyle($celda_nl)->applyFromArray($styleZebra);
                    $sheet->getStyle($celda_let)->applyFromArray($styleZebra);
                }
            }
            $idx_col += 2;
        }

        $zebra = !$zebra;
        $row_data++;
    }

    $sheet->freezePane('D7');
    $sheet->setAutoFilter("A{$row_h1}:{$last_col}" . ($row_data - 1));

    $sheet->getColumnDimension('A')->setWidth(10);
    $sheet->getColumnDimension('B')->setWidth(10);
    $sheet->getColumnDimension('C')->setWidth(32);
    for ($i = 4; $i <= $total_cols; $i++) {
        $col = Coordinate::stringFromColumnIndex($i);
        $sheet->getColumnDimension($col)->setWidth(($i - 4) % 2 === 0 ? 6 : 8);
    }
}

if ($spreadsheet->getSheetCount() === 0) {
    $spreadsheet->createSheet(0)->setTitle('Sin datos');
}

ob_end_clean();

$nombre_archivo = 'Reporte Notas ' . $bimestre . ' Bimestre ' . $anio_lectivo . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $nombre_archivo . '"; filename*=UTF-8\'\'' . rawurlencode($nombre_archivo));
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;