<?php
session_start();

if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

$csrf = $_POST['csrf'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf)) {
    http_response_code(403);
    die('Token CSRF inválido o expirado. Recarga la página.');
}

include_once "../../config/db.php";

if (!file_exists('phpqrcode/qrlib.php')) {
    http_response_code(500);
    die('Error interno');
}
require 'phpqrcode/qrlib.php';

$MAX_CARNETS = 60;

$ids_estudiantes = array_values(array_filter(array_map('intval', explode(',', $_POST['ids_estudiantes'] ?? ''))));
$ids_profesores  = array_values(array_filter(array_map('intval', explode(',', $_POST['ids_profesores']  ?? ''))));

$total = count($ids_estudiantes) + count($ids_profesores);

if ($total === 0) {
    http_response_code(400);
    die('No se seleccionaron carnets para generar.');
}

if ($total > $MAX_CARNETS) {
    http_response_code(400);
    die("Máximo $MAX_CARNETS carnets por generación.");
}

$logoFile = 'logo.jpg';
$logo = null;
if (file_exists($logoFile)) {
    $info = @getimagesize($logoFile);
    if ($info && $info[2] === IMAGETYPE_JPEG) {
        $logo = @imagecreatefromjpeg($logoFile);
    }
}

$personas = [];

if (!empty($ids_estudiantes)) {
    $ph    = implode(',', array_fill(0, count($ids_estudiantes), '?'));
    $types = str_repeat('i', count($ids_estudiantes));
    $stmt  = mysqli_prepare($conn, "SELECT id, nombre, apellido, grado, paralelo FROM estudiantes WHERE id IN ($ph)");
    mysqli_stmt_bind_param($stmt, $types, ...$ids_estudiantes);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $row['tipo'] = 'estudiante';
        $row['nombre_completo'] = $row['nombre'] . ' ' . $row['apellido'];
        $personas[] = $row;
    }
    mysqli_stmt_close($stmt);
}

if (!empty($ids_profesores)) {
    $ph    = implode(',', array_fill(0, count($ids_profesores), '?'));
    $types = str_repeat('i', count($ids_profesores));
    $stmt  = mysqli_prepare($conn, "SELECT id, nombres AS nombre, apellidos AS apellido, 'Docente' AS grado, '' AS paralelo FROM profesores WHERE id IN ($ph)");
    mysqli_stmt_bind_param($stmt, $types, ...$ids_profesores);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $row['tipo'] = 'profesor';
        $row['nombre_completo'] = $row['nombre'] . ' ' . $row['apellido'];
        $personas[] = $row;
    }
    mysqli_stmt_close($stmt);
}

error_log(sprintf(
    '[carnets] admin=%s generó %d carnets (%d est, %d prof)',
    $_SESSION['usuario'] ?? $_SESSION['id'] ?? 'desconocido',
    count($personas),
    count($ids_estudiantes),
    count($ids_profesores)
));

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Descargar Carnets | I.E.P. Ciencias - Tacna</title>
    <link rel="icon" href="../../principal_colegio.png">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;900&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background: #e5e7eb; font-family: 'Montserrat', sans-serif; padding: 2rem; display: flex; flex-direction: column; align-items: center; }

        /* Contenedor que simula la hoja A4 en pantalla */
        .hoja-a4 {
            background: white;
            padding: 10mm;
            width: 210mm;
            min-height: 297mm;
            display: grid;
            grid-template-columns: repeat(3, 54mm);
            gap: 4mm;
            justify-content: center;
            align-content: flex-start;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            margin-bottom: 2rem;
        }

        .id-card {
            width: 52mm;
            height: 82mm;
            display: flex;
            flex-direction: column;
            background-color: #dc2626;
            border-radius: 3mm;
            overflow: hidden;
            position: relative;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .card-header {
            background-color: #b91c1c;
            padding: 3mm 3mm 2mm;
            display: flex;
            align-items: center;
            gap: 2mm;
            border-bottom: 0.3mm solid rgba(255, 255, 255, 0.15);
        }

        .card-header img {
            width: 10mm;
            height: 10mm;
            border-radius: 50%;
            border: 0.3mm solid white;
            object-fit: contain;
            background: white;
            flex-shrink: 0;
        }

        .card-header .school-name {
            color: white;
            font-size: 7pt;
            font-weight: 750;
            letter-spacing: 0.06em;
            line-height: 1;
            text-transform: uppercase;
        }

        .card-header .school-city {
            color: white;
            font-size: 7pt;
            font-weight: 700;
            line-height: 1;
            margin-top: 0.5mm;
        }

        .card-body {
            background: white;
            margin: 2mm;
            border-radius: 2mm;
            padding: 2mm 3mm;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            flex: 1;
        }

        .qr-container {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            padding: 0;
        }

        .qr-wrapper {
            width: 38mm;
            height: 38mm;
            border: 1mm solid #dc2626;
            border-radius: 2mm;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background: white;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .qr-wrapper img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .divider {
            width: 90%;
            height: 0.3mm;
            background: linear-gradient(to right, transparent, #dc2626, transparent);
            margin: 1.5mm 0;
        }

        .card-info {
            text-align: center;
            width: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 0.5mm;
            padding-bottom: 0;
        }

        .card-info .name {
            font-size: 7.5pt;
            font-weight: 900;
            color: #111827;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            line-height: 1.1;
        }

        .card-info .role {
            font-size: 6pt;
            font-weight: 700;
            color: #dc2626;
            letter-spacing: 0.12em;
            text-transform: uppercase;
        }

        .card-info .grade {
            font-size: 5.5pt;
            font-weight: 600;
            color: #4b5563;
        }

        .card-info .year {
            font-size: 5.5pt;
            font-weight: 700;
            color: #111827;
            margin-top: 0.5mm;
        }

        .card-footer {
            background-color: #b91c1c;
            padding: 2mm 3mm;
            text-align: center;
            border-top: 0.3mm solid rgba(255, 255, 255, 0.15);
        }

        .card-footer p {
            color: white;
            font-size: 4.5pt;
            font-weight: 600;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .btn-descargar {
            margin-top: 1rem; 
            margin-bottom: 2rem;
            background: #dc2626; 
            color: white; 
            font-size: 1.1rem; 
            font-weight: bold; 
            padding: 15px 40px; 
            border: none; 
            border-radius: 10px; 
            cursor: pointer; 
            box-shadow: 0 4px 15px rgba(220, 38, 38, 0.4); 
            transition: 0.3s;
        }
        .btn-descargar:hover { transform: translateY(-3px); background: #b91c1c; }

        /* --- ESTILOS PARA IMPRESIÓN --- */
        @media print {
            @page {
                size: A4 portrait;
                margin: 0; 
            }
            body { 
                background: white; 
                padding: 0; 
                display: block; 
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .btn-descargar { 
                display: none !important; 
            }
            
            /* Cada bloque simula exactamente una hoja A4 */
            .hoja-a4 {
                box-shadow: none;
                margin: 0;
                width: 210mm;
                height: 297mm; /* Altura fija para forzar la hoja */
                page-break-after: always; /* Salto después de cada hoja */
                page-break-inside: avoid; /* No cortar la hoja por la mitad */
                break-inside: avoid;
            }

            /* Quitar el salto de página al último bloque para no dejar hoja en blanco */
            .hoja-a4:last-child {
                page-break-after: auto;
            }

            .id-card {
                page-break-inside: avoid; 
                break-inside: avoid;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>

    <!-- Botón arriba para mayor comodidad -->
    <button class="btn-descargar" id="btn-descargar" onclick="window.print()">Descargar PDF / Imprimir</button>

    <?php 
    // Dividimos el arreglo de personas en bloques de 9 (3x3)
    $paginas = array_chunk($personas, 9);
    
    foreach ($paginas as $pagina): 
    ?>
        <div class="hoja-a4">
            <?php foreach ($pagina as $p):
                $qrContent = "Nombre: " . $p['nombre_completo'] . "\nRol: " . ucfirst($p['tipo']);
                if ($p['tipo'] == 'estudiante') {
                    $qrContent .= "\nGrado: " . $p['grado'] . "\nParalelo: " . $p['paralelo'];
                }

                ob_start();
                QRcode::png($qrContent, null, QR_ECLEVEL_H, 12);
                $qrPng = ob_get_clean();

                if ($logo) {
                    $qr_img = @imagecreatefromstring($qrPng);
                    if ($qr_img) {
                        $qrW = imagesx($qr_img); $qrH = imagesy($qr_img);
                        $logoW = imagesx($logo); $logoH = imagesy($logo);
                        $newW = (int)($qrW / 5); $newH = (int)($qrH / 5);
                        $x = (int)(($qrW - $newW) / 2); $y = (int)(($qrH - $newH) / 2);
                        imagecopyresampled($qr_img, $logo, $x, $y, 0, 0, $newW, $newH, $logoW, $logoH);
                        ob_start();
                        imagepng($qr_img);
                        $qrPng = ob_get_clean();
                        imagedestroy($qr_img);
                    }
                }

                $qrBase64 = base64_encode($qrPng);
            ?>
                <div class="id-card">
                    <div class="card-header">
                        <img src="<?= htmlspecialchars($logoFile, ENT_QUOTES, 'UTF-8') ?>" alt="Logo">
                        <div>
                            <div class="school-name">I.E.P. Ciencias - Tacna</div>
                            <div class="school-city">R.D. N°002377</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="qr-container">
                            <div class="qr-wrapper">
                                <img src="data:image/png;base64,<?= $qrBase64 ?>" alt="QR">
                            </div>
                        </div>
                        <div class="divider"></div>
                        <div class="card-info">
                            <p class="name"><?= htmlspecialchars($p['nombre_completo'], ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="role"><?= $p['tipo'] == 'estudiante' ? 'Estudiante' : 'Profesor' ?></p>
                            <?php if ($p['tipo'] == 'estudiante'): ?>
                                <p class="grade">Grado: <?= htmlspecialchars($p['grado'], ENT_QUOTES, 'UTF-8') ?> | Sec: <?= htmlspecialchars($p['paralelo'], ENT_QUOTES, 'UTF-8') ?></p>
                            <?php endif; ?>
                            <p class="year">Año: <?= date('Y') ?></p>
                        </div>
                    </div>
                    <div class="card-footer">
                        <p>La Excelencia, Nuestra Prioridad</p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

</body>
</html>