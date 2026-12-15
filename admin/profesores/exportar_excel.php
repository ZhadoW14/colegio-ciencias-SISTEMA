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

// Capturar filtro
$busqueda = $_GET['busqueda'] ?? '';

$where = "1";
if (!empty($busqueda)) {
    $busqueda_s = mysqli_real_escape_string($conn, $busqueda);
    $where .= " AND (nombres LIKE '%$busqueda_s%' OR apellidos LIKE '%$busqueda_s%' OR cedula LIKE '%$busqueda_s%')";
}

$where_activos = "$where AND LOWER(estado) != 'retirado'";
$sql = "SELECT * FROM profesores WHERE $where_activos ORDER BY apellidos ASC, nombres ASC";

$result = mysqli_query($conn, $sql);

$profesores = [];
while ($row = mysqli_fetch_assoc($result)) {
    $profesores[] = $row;
}

if (empty($profesores)) {
    die("No hay docentes activos para generar el reporte.");
}

$spreadsheet = new Spreadsheet();
$spreadsheet->removeSheetByIndex(0);

$primeraHoja = true;

// Creamos una sola hoja para el reporte de docentes
$nombreHoja = 'Docentes Activos';
$sheet = $spreadsheet->createSheet();
$sheet->setTitle($nombreHoja);

// Título principal
$sheet->mergeCells('A1:G1');
$sheet->setCellValue('A1', 'REPORTE DE DOCENTES ACTIVOS - I.E.P. CIENCIAS TACNA');
$sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)
      ->getColor()->setARGB('FFFFFFFF');
$sheet->getStyle('A1')->getFill()->setFillType(Fill::FILL_SOLID)
      ->getStartColor()->setARGB('FFC1121F');
$sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getRowDimension(1)->setRowHeight(28);

// Subtítulo
$sheet->mergeCells('A2:G2');
$subtitulo = 'Generado: ' . date('d/m/Y H:i');
if (!empty($busqueda)) {
    $subtitulo .= ' | Filtro: "' . $busqueda . '"';
}
$sheet->setCellValue('A2', $subtitulo);
$sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)
      ->getColor()->setARGB('FF666666');
$sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// Cabeceras
$headers = ['N°', 'APELLIDOS', 'NOMBRES', 'CÉDULA', 'TELÉFONO', 'CORREO', 'ESTADO'];
$col = 'A';
foreach ($headers as $h) {
    $sheet->setCellValue($col . '4', $h);
    $col++;
}

$sheet->getStyle('A4:G4')->getFont()->setBold(true)
      ->getColor()->setARGB('FFFFFFFF');
$sheet->getStyle('A4:G4')->getFill()->setFillType(Fill::FILL_SOLID)
      ->getStartColor()->setARGB('FF0D0D0D');
$sheet->getStyle('A4:G4')->getAlignment()
      ->setHorizontal(Alignment::HORIZONTAL_CENTER)
      ->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getRowDimension(4)->setRowHeight(22);

// Datos
$fila = 5;
$contador = 1;
foreach ($profesores as $prof) {
    $sheet->setCellValue('A' . $fila, $contador++);
    $sheet->setCellValue('B' . $fila, $prof['apellidos'] ?? '');
    $sheet->setCellValue('C' . $fila, $prof['nombres'] ?? '');
    $sheet->setCellValue('D' . $fila, $prof['cedula'] ?? '');
    $sheet->setCellValue('E' . $fila, $prof['telefono'] ?? '');
    $sheet->setCellValue('F' . $fila, $prof['correo'] ?? '');
    $sheet->setCellValue('G' . $fila, ucfirst($prof['estado'] ?? 'activo'));

    if ($fila % 2 === 0) {
        $sheet->getStyle("A{$fila}:G{$fila}")->getFill()
              ->setFillType(Fill::FILL_SOLID)
              ->getStartColor()->setARGB('FFF5F5F5');
    }
    $fila++;
}

$ultimaFila = $fila - 1;

// Bordes
$sheet->getStyle("A4:G{$ultimaFila}")->getBorders()->getAllBorders()
      ->setBorderStyle(Border::BORDER_THIN)
      ->getColor()->setARGB('FFCCCCCC');

// Alineaciones
$sheet->getStyle("A5:A{$ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("D5:E{$ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("G5:G{$ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle("B5:C{$ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
$sheet->getStyle("F5:F{$ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

// Anchos de columna
$sheet->getColumnDimension('A')->setWidth(6);
$sheet->getColumnDimension('B')->setWidth(25);
$sheet->getColumnDimension('C')->setWidth(25);
$sheet->getColumnDimension('D')->setWidth(15);
$sheet->getColumnDimension('E')->setWidth(15);
$sheet->getColumnDimension('F')->setWidth(30);
$sheet->getColumnDimension('G')->setWidth(12);

$sheet->freezePane('A5');

if ($primeraHoja) {
    $spreadsheet->setActiveSheetIndex(0);
    $primeraHoja = false;
}

$nombreArchivo = 'Reporte Docentes Activos ' . date('Ymd His') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;