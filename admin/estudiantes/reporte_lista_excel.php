<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

include_once "../../config/db.php";
require '../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

$grado     = $_GET['grado']     ?? '';
$paralelo  = $_GET['paralelo']  ?? '';
$busqueda  = $_GET['busqueda']  ?? '';

$where = "estado = 'activo'";
if (!empty($grado)) {
    $grado = mysqli_real_escape_string($conn, $grado);
    $where .= " AND grado = '$grado'";
}
if (!empty($paralelo)) {
    $paralelo = mysqli_real_escape_string($conn, $paralelo);
    $where .= " AND paralelo = '$paralelo'";
}
if (!empty($busqueda)) {
    $busqueda = mysqli_real_escape_string($conn, $busqueda);
    $where .= " AND (nombre LIKE '%$busqueda%' OR apellido LIKE '%$busqueda%')";
}

$sql = "SELECT id, apellido, nombre, grado, paralelo 
        FROM estudiantes 
        WHERE $where 
        ORDER BY grado, paralelo, apellido, nombre";

$result = mysqli_query($conn, $sql);

$grupos = [];
while ($row = mysqli_fetch_assoc($result)) {
    $clave = $row['grado'] . '|' . $row['paralelo'];
    $grupos[$clave][] = $row;
}

if (empty($grupos)) {
    die("No hay estudiantes activos para generar el reporte.");
}

$spreadsheet = new Spreadsheet();
$spreadsheet->removeSheetByIndex(0);

$primeraHoja = true;

foreach ($grupos as $clave => $estudiantes) {
    [$gradoActual, $paraleloActual] = explode('|', $clave);

    $nombreHoja = trim($gradoActual . ' ' . $paraleloActual);
    $nombreHoja = preg_replace('/[\\\\\/\?\*\[\]:]/', '', $nombreHoja);
    $nombreHoja = substr($nombreHoja, 0, 31);

    $sheet = $spreadsheet->createSheet();
    $sheet->setTitle($nombreHoja);

    $sheet->mergeCells('A1:E1');
    $sheet->setCellValue('A1', 'REPORTE DE ASISTENCIA - ' . strtoupper($gradoActual . ' ' . $paraleloActual));
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)
          ->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A1')->getFill()->setFillType(Fill::FILL_SOLID)
          ->getStartColor()->setARGB('FFC1121F');
    $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getRowDimension(1)->setRowHeight(28);

    $sheet->mergeCells('A2:E2');
    $sheet->setCellValue('A2', 'I.E.P. CIENCIAS - TACNA | Generado: ' . date('d/m/Y H:i'));
    $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)
          ->getColor()->setARGB('FF666666');
    $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $headers = ['N°', 'APELLIDOS Y NOMBRES', 'GRADO', 'SECCIÓN', 'ANOTACIONES'];
    $col = 'A';
    foreach ($headers as $h) {
        $sheet->setCellValue($col . '4', $h);
        $col++;
    }

    $sheet->getStyle('A4:E4')->getFont()->setBold(true)
          ->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A4:E4')->getFill()->setFillType(Fill::FILL_SOLID)
          ->getStartColor()->setARGB('FF0D0D0D');
    $sheet->getStyle('A4:E4')->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_CENTER)
          ->setVertical(Alignment::VERTICAL_CENTER);
    $sheet->getRowDimension(4)->setRowHeight(22);

    $fila = 5;
    $contador = 1;
    foreach ($estudiantes as $est) {
        $sheet->setCellValue('A' . $fila, $contador++);
        $sheet->setCellValue('B' . $fila, $est['apellido'] . ', ' . $est['nombre']);
        $sheet->setCellValue('C' . $fila, $est['grado']);
        $sheet->setCellValue('D' . $fila, $est['paralelo']);
        $sheet->setCellValue('E' . $fila, '');

        if ($fila % 2 === 0) {
            $sheet->getStyle("A{$fila}:E{$fila}")->getFill()
                  ->setFillType(Fill::FILL_SOLID)
                  ->getStartColor()->setARGB('FFF5F5F5');
        }
        $fila++;
    }

    $ultimaFila = $fila - 1;

    $sheet->getStyle("A4:E{$ultimaFila}")->getBorders()->getAllBorders()
          ->setBorderStyle(Border::BORDER_THIN)
          ->getColor()->setARGB('FFCCCCCC');

    $sheet->getStyle("A5:A{$ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("C5:D{$ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("E5:E{$ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

    $sheet->getColumnDimension('A')->setWidth(6);
    $sheet->getColumnDimension('B')->setWidth(38);
    $sheet->getColumnDimension('C')->setWidth(10);
    $sheet->getColumnDimension('D')->setWidth(10);
    $sheet->getColumnDimension('E')->setWidth(50);

    $sheet->freezePane('A5');

    if ($primeraHoja) {
        $spreadsheet->setActiveSheetIndex(0);
        $primeraHoja = false;
    }
}

$nombreArchivo = 'Reporte Asistencia ' . date('Ymd His') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;