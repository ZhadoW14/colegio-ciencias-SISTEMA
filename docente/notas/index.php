<?php
session_start();

// --- 1. SEGURIDAD ---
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

// --- 2. CONEXIÓN DB ---
$configFile = __DIR__ . '/../../config/db.php';
if (file_exists($configFile)) {
    include $configFile;
} else {
    include "../../config/db.php";
}

// ================================================================
// CONFIGURACIÓN DE FECHAS Y BIMESTRES
// ================================================================
$ANIO_LECTIVO = date('Y');
$ANIO_STR     = (string)$ANIO_LECTIVO;
$fecha_actual = date('Y-m-d');

$bimestres = [
    1 => ['inicio' => "$ANIO_LECTIVO-03-01", 'fin' => "$ANIO_LECTIVO-05-31"],
    2 => ['inicio' => "$ANIO_LECTIVO-06-01", 'fin' => "$ANIO_LECTIVO-07-31"],
    3 => ['inicio' => "$ANIO_LECTIVO-08-01", 'fin' => "$ANIO_LECTIVO-10-31"],
    4 => ['inicio' => "$ANIO_LECTIVO-11-01", 'fin' => "$ANIO_LECTIVO-12-31"],
];

$BIMESTRE_ACTUAL = 0;
foreach ($bimestres as $num => $rango) {
    if ($fecha_actual >= $rango['inicio'] && $fecha_actual <= $rango['fin']) {
        $BIMESTRE_ACTUAL = $num;
        break;
    }
}

// Variables dinámicas según el bimestre
$col_nota = "nota_b" . $BIMESTRE_ACTUAL;
$col_nl   = "nl_b" . $BIMESTRE_ACTUAL;
$col_conclu = "conclusion_descriptiva_b" . $BIMESTRE_ACTUAL;

// ================================================================
// CONSTANTES
// ================================================================
define('NOTA_MAX_CON_CONCLUSION', 11);
define('NOTA_MINIMA', 0);
define('NOTA_MAXIMA', 20);

// ================================================================
// MATERIAS ESPECIALES
// ================================================================
$MATERIAS_ESPECIALES = ['Tardanzas', 'Faltas', 'Justificación Faltas', 'Justificación Tardanzas'];
$MATERIAS_SIN_NOTAS = ['Tutoría', 'Tutoria', 'Orientación', 'Orientacion', 'Consejería', 'Consejeria'];

function normalizarMateria($nombre) {
    $nombre = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nombre);
    return strtolower(trim($nombre));
}
$MATERIAS_ESPECIALES_NORM = array_map('normalizarMateria', $MATERIAS_ESPECIALES);
$MATERIAS_SIN_NOTAS_NORM  = array_map('normalizarMateria', $MATERIAS_SIN_NOTAS);

// ================================================================
// FUNCIONES AUXILIARES
// ================================================================
function redondearNota($nota) {
    if ($nota === null || $nota === '') return null;
    $n = round(floatval($nota));
    if ($n < NOTA_MINIMA) $n = NOTA_MINIMA;
    if ($n > NOTA_MAXIMA) $n = NOTA_MAXIMA;
    return intval($n);
}

function calcularNL($nota) {
    if ($nota === null || $nota === '') return null;
    $n = intval($nota);
    if ($n >= 18) return 'AD';
    if ($n >= 14) return 'A';
    if ($n >= 11) return 'B';
    return 'C';
}

// ================================================================
// GUARDAR NOTAS (POST) con VALIDACIÓN DE SEGURIDAD
// ================================================================
$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'guardar_notas') {
    
    if ($BIMESTRE_ACTUAL === 0) {
        $mensaje = "❌ No se pueden subir notas en este momento. Fuera del rango de fechas permitido.";
        $tipo_mensaje = "danger";
    } else {
        $materia_id = intval($_POST['materia_id'] ?? 0);
        $notas      = $_POST['notas'] ?? [];

        // --- VALIDACIÓN DE SEGURIDAD: EVITAR SOBREESCRITURA ---
        $stmt_check = mysqli_prepare($conn, "
            SELECT COUNT(*) as total 
            FROM notas 
            WHERE materia_id = ? AND anio_lectivo = ? AND $col_nota IS NOT NULL
        ");
        if ($stmt_check) {
            mysqli_stmt_bind_param($stmt_check, "is", $materia_id, $ANIO_STR);
            mysqli_stmt_execute($stmt_check);
            $res_check = mysqli_stmt_get_result($stmt_check);
            $notas_ya_existentes = mysqli_fetch_assoc($res_check)['total'];
            mysqli_stmt_close($stmt_check);

            if ($notas_ya_existentes > 0) {
                $mensaje = "❌ Las notas de este bimestre ya fueron registradas previamente. Por seguridad, no se pueden sobreescribir. Contacta al administrador si necesitas hacer una corrección.";
                $tipo_mensaje = "danger";
                // Vaciamos las notas para que no se procese el guardado
                $notas = []; 
            }
        }

        if ($materia_id > 0 && !empty($notas)) {
            $errores_validacion = [];
            $nombre_materia = '';
            $stmt_m = mysqli_prepare($conn, "SELECT nombre FROM materias WHERE id = ?");
            if ($stmt_m) {
                mysqli_stmt_bind_param($stmt_m, "i", $materia_id);
                mysqli_stmt_execute($stmt_m);
                $res_m = mysqli_stmt_get_result($stmt_m);
                if ($row_m = mysqli_fetch_assoc($res_m)) $nombre_materia = $row_m['nombre'];
                mysqli_stmt_close($stmt_m);
            }

            $es_materia_especial = in_array(normalizarMateria($nombre_materia), $MATERIAS_ESPECIALES_NORM);
            $es_materia_sin_notas = in_array(normalizarMateria($nombre_materia), $MATERIAS_SIN_NOTAS_NORM);

            if ($es_materia_sin_notas) {
                $mensaje = "⚠️ Esta materia no requiere registro de notas.";
                $tipo_mensaje = "warning";
            } else {
                if (!$es_materia_especial) {
                    foreach ($notas as $est_id => $data) {
                        $nota_final = redondearNota($data['nota_final_calculada'] ?? null);
                        $conclu     = trim($data['conclusion_descriptiva'] ?? '');
                        if ($nota_final !== null && $nota_final <= NOTA_MAX_CON_CONCLUSION && empty($conclu)) {
                            $errores_validacion[] = $est_id;
                        }
                    }
                }

                if (!empty($errores_validacion)) {
                    $mensaje = "⚠️ Debes llenar la <b>Conclusión Descriptiva</b> para estudiantes con promedio final <b>≤ " . NOTA_MAX_CON_CONCLUSION . "</b>.";
                    $tipo_mensaje = "warning";
                } else {
                    mysqli_begin_transaction($conn);
                    try {
                        foreach ($notas as $estudiante_id => $data) {
                            $estudiante_id = intval($estudiante_id);
                            
                            $nota_final = redondearNota($data['nota_final_calculada'] ?? null);
                            $conclu     = trim($data['conclusion_descriptiva'] ?? '');
                            $nl_final   = calcularNL($nota_final);

                            // Verificar si ya existe el registro principal
                            $stmt = mysqli_prepare($conn, "SELECT id FROM notas WHERE estudiante_id = ? AND materia_id = ? AND anio_lectivo = ?");
                            mysqli_stmt_bind_param($stmt, "iis", $estudiante_id, $materia_id, $ANIO_STR);
                            mysqli_stmt_execute($stmt);
                            $row_existente = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                            mysqli_stmt_close($stmt);

                            // Dinámicamente usamos la columna del bimestre actual (ej. nota_b3)
                            $sql_update = "UPDATE notas SET $col_nota = ?, $col_nl = ?, $col_conclu = ? WHERE id = ?";
                            $sql_insert = "INSERT INTO notas (estudiante_id, materia_id, anio_lectivo, $col_nota, $col_nl, $col_conclu) VALUES (?, ?, ?, ?, ?, ?)";

                            if ($row_existente) {
                                $nota_id = $row_existente['id'];
                                $stmt = mysqli_prepare($conn, $sql_update);
                                mysqli_stmt_bind_param($stmt, "issi", $nota_final, $nl_final, $conclu, $nota_id);
                                mysqli_stmt_execute($stmt);
                                mysqli_stmt_close($stmt);
                            } else {
                                $stmt = mysqli_prepare($conn, $sql_insert);
                                mysqli_stmt_bind_param($stmt, "iiisss", $estudiante_id, $materia_id, $ANIO_STR, $nota_final, $nl_final, $conclu);
                                mysqli_stmt_execute($stmt);
                                $nota_id = mysqli_insert_id($conn);
                                mysqli_stmt_close($stmt);
                            }

                            // GUARDAR DETALLE EN LA NUEVA TABLA
                            if (!$es_materia_especial) {
                                $act = redondearNota($data['actitud'] ?? null);
                                $p1 = redondearNota($data['p1'] ?? null);
                                $p2 = redondearNota($data['p2'] ?? null);
                                $p3 = redondearNota($data['p3'] ?? null);
                                $p4 = redondearNota($data['p4'] ?? null);
                                $p5 = redondearNota($data['p5'] ?? null);
                                $p6 = redondearNota($data['p6'] ?? null);
                                $p7 = redondearNota($data['p7'] ?? null);
                                $sem = redondearNota($data['semanal'] ?? null);
                                $bim = redondearNota($data['bimestral'] ?? null);
                            
                                // Eliminar detalle anterior si existe
                                $stmt_del = mysqli_prepare($conn, "DELETE FROM notas_detalle WHERE nota_id = ? AND anio_lectivo = ? AND bimestre = ?");
                                mysqli_stmt_bind_param($stmt_del, "isi", $nota_id, $ANIO_STR, $BIMESTRE_ACTUAL);
                                mysqli_stmt_execute($stmt_del);
                                mysqli_stmt_close($stmt_del);
                            
                                // INSERT actualizado incluyendo materia_id (que es $materia_id)
                                $stmt_det = mysqli_prepare($conn, "
                                    INSERT INTO notas_detalle 
                                    (nota_id, materia_id, anio_lectivo, bimestre, nota_actitud, p1, p2, p3, p4, p5, p6, p7, nota_semanal, nota_bimestral) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                                ");
                                
                                // Tipos: i (nota_id), i (materia_id), s (anio), i (bimestre), luego 10 i (notas)
                                mysqli_stmt_bind_param($stmt_det, "iisiiiiiiiiiii", 
                                    $nota_id, $materia_id, $ANIO_STR, $BIMESTRE_ACTUAL, 
                                    $act, $p1, $p2, $p3, $p4, $p5, $p6, $p7, $sem, $bim
                                );
                                mysqli_stmt_execute($stmt_det);
                                mysqli_stmt_close($stmt_det);
                            }
                        }
                        mysqli_commit($conn);
                        $mensaje = "✅ Notas del Bimestre $BIMESTRE_ACTUAL guardadas correctamente.";
                        $tipo_mensaje = "success";
                    } catch (Exception $e) {
                        mysqli_rollback($conn);
                        $mensaje = "❌ Error al guardar: " . $e->getMessage();
                        $tipo_mensaje = "danger";
                    }
                }
            }
        }
    }
}

// ================================================================
// CURSOS DEL DOCENTE
// ================================================================
$cursos = [];
if (isset($conn)) {
    $stmt = mysqli_prepare($conn, "
        SELECT m.id AS materia_id, m.nombre AS materia_nombre, pm.grado, pm.paralelo, pm.anio_escolar
        FROM materias m INNER JOIN profesor_materia pm ON m.id = pm.materia_id
        WHERE pm.profesor_id = ? AND pm.activo = 1 ORDER BY pm.grado, pm.paralelo, m.nombre
    ");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $profesor_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) $cursos[] = $row;
        mysqli_stmt_close($stmt);
    }
}

// ================================================================
// CURSO SELECCIONADO
// ================================================================
$materia_id_sel = intval($_GET['materia_id'] ?? 0);
$grado_sel      = trim($_GET['grado'] ?? '');
$paralelo_sel   = trim($_GET['paralelo'] ?? '');

$curso_actual = null;
if ($materia_id_sel > 0) {
    foreach ($cursos as $c) {
        if ($c['materia_id'] == $materia_id_sel && $c['grado'] == $grado_sel && $c['paralelo'] == $paralelo_sel) {
            $curso_actual = $c;
            break;
        }
    }
}

$curso_es_especial = false;
$curso_sin_notas   = false;
if ($curso_actual) {
    $curso_es_especial = in_array(normalizarMateria($curso_actual['materia_nombre']), $MATERIAS_ESPECIALES_NORM);
    $curso_sin_notas = in_array(normalizarMateria($curso_actual['materia_nombre']), $MATERIAS_SIN_NOTAS_NORM);
}

// ================================================================
// ALUMNOS Y NOTAS (CONSULTA ACTUALIZADA)
// ================================================================
$alumnos = [];
$notas_ya_subidas = 0;
$total_alumnos = 0;
$todo_subido = false;

if ($curso_actual && !$curso_sin_notas) {
    $stmt = mysqli_prepare($conn, "
        SELECT 
            e.id, e.nombre, e.apellido, e.cedula,
            n.id AS nota_id, 
            n.$col_nota AS nota_actual, 
            n.$col_nl AS nl_actual, 
            n.$col_conclu AS conclu_actual,
            d.nota_actitud, d.p1, d.p2, d.p3, d.p4, d.p5, d.p6, d.p7, d.nota_semanal, d.nota_bimestral
        FROM estudiantes e
        LEFT JOIN notas n ON e.id = n.estudiante_id AND n.materia_id = ? AND n.anio_lectivo = ?
        LEFT JOIN notas_detalle d ON n.id = d.nota_id AND d.anio_lectivo = ? AND d.bimestre = ?
        WHERE e.grado = ? AND e.paralelo = ? AND (e.estado = 'activo' OR e.estado IS NULL)
        ORDER BY e.apellido, e.nombre
    ");

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "isisss", 
            $curso_actual['materia_id'], 
            $ANIO_STR, 
            $ANIO_STR, 
            $BIMESTRE_ACTUAL, 
            $curso_actual['grado'], 
            $curso_actual['paralelo']
        );
        if (mysqli_stmt_execute($stmt)) {
            $res = mysqli_stmt_get_result($stmt);
            while ($row = mysqli_fetch_assoc($res)) {
                if ($row['nota_actual'] !== null && $row['nota_actual'] !== '') {
                    $notas_ya_subidas++;
                }
                $alumnos[] = $row;
            }
        }
        mysqli_stmt_close($stmt);
    }
    $total_alumnos = count($alumnos);
    $todo_subido   = ($total_alumnos > 0 && $notas_ya_subidas === $total_alumnos);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Registrar Notas Bimestrales - Colegio Ciencias</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary: #dc2626; --secondary: #991b1b; --success: #16a34a; --warning: #f59e0b;
            --danger: #dc2626; --info: #0ea5e9; --dark: #1a1a1a; --darker: #0f0f0f;
            --light: #f5f5f5; --white: #ffffff; --gray: #6b7280;
            --sidebar-width: 280px; --header-height: 70px;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: linear-gradient(135deg, #7f1d1d 0%, #1a1a1a 100%); min-height: 100vh; overflow-x: hidden; }
        
        .sidebar { width: var(--sidebar-width); background: linear-gradient(180deg, var(--dark) 0%, var(--darker) 100%); color: white; position: fixed; top: 0; bottom: 0; left: 0; transition: 0.3s; padding-top: var(--header-height); z-index: 1000; box-shadow: 4px 0 20px rgba(0,0,0,0.5); overflow-y: auto; }
        .sidebar.collapsed { transform: translateX(-100%); }
        .sidebar-header { padding: 30px 25px; text-align: center; border-bottom: 1px solid rgba(255,255,255,0.1); background: rgba(255,255,255,0.03); }
        .teacher-avatar { width: 80px; height: 80px; background: linear-gradient(135deg, var(--primary), var(--secondary)); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px; border: 3px solid rgba(255,255,255,0.15); font-size: 32px; color: white; }
        .teacher-info h5 { font-weight: 600; margin-bottom: 5px; color: white; font-size: 16px; }
        .teacher-info .badge { background: var(--primary); font-size: 12px; padding: 4px 12px; border-radius: 20px; }
        .sidebar-menu { padding: 20px 0; }
        .nav-item { margin: 5px 15px; }
        .nav-link { color: rgba(255,255,255,0.7); padding: 15px 20px; border-radius: 12px; transition: 0.3s; display: flex; align-items: center; gap: 12px; font-weight: 500; position: relative; overflow: hidden; text-decoration: none; }
        .nav-link::before { content: ''; position: absolute; left: 0; top: 0; height: 100%; width: 4px; background: var(--primary); transform: scaleY(0); transition: 0.3s; }
        .nav-link:hover, .nav-link.active { background: rgba(220, 38, 38, 0.15); color: white; transform: translateX(5px); }
        .nav-link:hover::before, .nav-link.active::before { transform: scaleY(1); }
        .nav-link i { font-size: 18px; width: 24px; text-align: center; }
        
        .main-header { background: rgba(245, 245, 245, 0.98); backdrop-filter: blur(20px); height: var(--header-height); position: fixed; top: 0; right: 0; left: var(--sidebar-width); z-index: 999; box-shadow: 0 2px 20px rgba(0,0,0,0.15); transition: 0.3s; }
        .main-header.expanded { left: 0; }
        .header-content { padding: 0 25px; height: 100%; display: flex; align-items: center; justify-content: space-between; gap: 15px; }
        .header-left { display: flex; align-items: center; gap: 15px; flex: 1; min-width: 0; }
        .menu-toggle { background: var(--primary); border: none; width: 45px; height: 45px; border-radius: 12px; color: white; display: flex; align-items: center; justify-content: center; transition: 0.3s; box-shadow: 0 4px 15px rgba(220, 38, 38, 0.4); cursor: pointer; flex-shrink: 0; }
        .menu-toggle:hover { transform: scale(1.05); background: var(--secondary); }
        .page-title-badge { background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%); color: white; padding: 10px 22px; border-radius: 12px; font-size: 1.1rem; font-weight: 700; letter-spacing: 1px; display: flex; align-items: center; gap: 8px; box-shadow: 0 4px 15px rgba(220, 38, 38, 0.4); white-space: nowrap; }
        .page-title-badge i { font-size: 1rem; }
        .header-right { display: flex; align-items: center; gap: 12px; flex-shrink: 0; }
        .logout-btn { background: linear-gradient(135deg, var(--dark), var(--darker)); color: white; border: none; padding: 10px 20px; border-radius: 10px; font-weight: 600; transition: 0.3s; display: flex; align-items: center; gap: 8px; text-decoration: none; white-space: nowrap; box-shadow: 0 4px 15px rgba(26, 26, 26, 0.4); }
        .logout-btn:hover { transform: translateY(-2px); color: white; background: var(--primary); box-shadow: 0 6px 20px rgba(220, 38, 38, 0.5); }
        
        .main-content { margin-left: var(--sidebar-width); padding: 25px; padding-top: calc(var(--header-height) + 25px); min-height: 100vh; transition: 0.3s; }
        .main-content.expanded { margin-left: 0; }
        
        .cursos-pills { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 25px; }
        .curso-pill { background: var(--white); border: 2px solid transparent; padding: 12px 18px; border-radius: 12px; cursor: pointer; transition: 0.25s; text-decoration: none; color: #333; display: flex; flex-direction: column; gap: 3px; min-width: 180px; box-shadow: 0 4px 15px rgba(0,0,0,0.15); }
        .curso-pill:hover { transform: translateY(-3px); box-shadow: 0 8px 20px rgba(0,0,0,0.25); border-color: var(--primary); }
        .curso-pill.active { background: linear-gradient(135deg, var(--primary), var(--secondary)); color: white; border-color: var(--primary); box-shadow: 0 8px 25px rgba(220, 38, 38, 0.5); }
        .curso-pill .nombre-mat { font-weight: 700; font-size: 1rem; }
        .curso-pill .grado-secc { font-size: 0.82rem; opacity: 0.85; }
        .curso-pill.active .grado-secc { opacity: 1; }
        
        .content-card { background: var(--white); backdrop-filter: blur(20px); border-radius: 20px; padding: 25px; box-shadow: 0 10px 40px rgba(0,0,0,0.15); border: 1px solid rgba(0,0,0,0.05); margin-bottom: 30px; }
        
        /* --- ESTILOS DE LA TABLA MEJORADOS --- */
        .tabla-notas { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 0; }
        
        /* Inputs más estilizados */
        .tabla-notas input[type="number"] { 
            width: 100%;
            max-width: 60px;
            text-align: center; 
            border: 2px solid #e2e8f0; 
            border-radius: 10px; 
            padding: 10px 4px; 
            font-weight: 700; 
            font-size: 1rem; 
            transition: all 0.2s ease;
            background-color: #f8fafc;
        }
        
        .tabla-notas input[type="number"]:focus { 
            outline: none; 
            border-color: var(--primary); 
            box-shadow: 0 0 0 3px rgba(220,38,38,0.15);
            background-color: #ffffff;
            transform: translateY(-2px);
        }

        .tabla-notas input[type="text"] { 
            border: 2px solid #e2e8f0; 
            border-radius: 10px; 
            padding: 10px 12px; 
            font-size: 0.95rem; 
            width: 100%; 
            background-color: #f8fafc;
            transition: all 0.2s ease;
        }
        
        .tabla-notas input[type="text"]:focus { 
            outline: none; 
            border-color: var(--primary); 
            box-shadow: 0 0 0 3px rgba(220,38,38,0.15); 
            background-color: #ffffff;
        }

        /* Encabezados modernos con fondo NEGRO */
        .tabla-notas thead th { 
            font-size: 0.85rem; 
            text-transform: uppercase; 
            letter-spacing: 0.5px; 
            color: #ffffff; /* Texto blanco para contrastar con el fondo negro */
            font-weight: 800; 
            padding: 15px 4px; 
            text-align: center; 
            vertical-align: middle; 
            border-bottom: 3px solid #dc2626; /* Línea roja abajo para darle un toque elegante */
            background-color: #1a1a1a; /* Fondo NEGRO */
            border-top: none;
        }
        
        /* Ajuste para el texto pequeño de porcentajes (10%, 65%, etc) */
        .tabla-notas thead th small {
            font-size: 0.7rem;
            color: #fca5a5; /* Un tono rojo claro para que resalte en el fondo negro */
            font-weight: 700;
            display: block;
            margin-top: 2px;
        }
        
        /* Celdas */
        .tabla-notas td { 
            vertical-align: middle; 
            padding: 12px 4px; 
            text-align: center; 
            border-bottom: 1px solid #f1f5f9;
        }
        
        .tabla-notas td:first-child { width: 40px; text-align: left; padding-left: 15px; color: #94a3b8; font-weight: 600;}
        .tabla-notas td:nth-child(2) { text-align: left; white-space: nowrap; }

        /* Reducción de espacio para columnas específicas (Promedios y NL) */
        .col-promedio { width: 70px; }
        .col-nl { width: 50px; }
        
        /* Inputs de Solo Lectura (Calculados) */
        .nl-input { 
            width: 45px !important; 
            height: 40px;
            text-align: center; 
            font-weight: 800; 
            background: #f1f5f9; 
            border: 2px solid #e2e8f0; 
            border-radius: 8px;
            font-size: 1rem;
            color: #475569;
        }
        
        .nota-calculada { 
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            max-width: 60px;
            height: 40px; 
            font-weight: 800; 
            font-size: 1rem; 
            color: #1e40af; 
            background: #dbeafe; 
            border-radius: 8px; 
            border: 2px solid #bfdbfe; 
        }
        
        .promedio-final { 
            background: #f1f5f9; 
            color: #334155; 
            border-color: #cbd5e1; 
            width: 60px !important; 
            height: 45px;
            font-size: 1.2rem;
            transition: all 0.3s ease;
            border-radius: 10px;
        }

        /* Colores del Promedio Final según MINEDU */
        .promedio-final.pf-ad { background-color: #d1fae5 !important; color: #065f46 !important; border-color: #34d399 !important; }
        .promedio-final.pf-a  { background-color: #dbeafe !important; color: #1e40af !important; border-color: #60a5fa !important; }
        .promedio-final.pf-b  { background-color: #fef3c7 !important; color: #92400e !important; border-color: #fbbf24 !important; }
        .promedio-final.pf-c  { background-color: #fee2e2 !important; color: #991b1b !important; border-color: #f87171 !important; }
        
        .nota-bloqueada { 
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            max-width: 60px;
            height: 40px;
            font-weight: 800; 
            font-size: 1rem; 
            color: #334155; 
            background: #f8fafc; 
            border-radius: 8px; 
            border: 2px solid #e2e8f0; 
        }
        
        /* Ampliación de la Conclusión */
        .conclusion-bloqueada { 
            color: #1e293b; 
            font-size: 0.9rem; 
            background: #f8fafc; 
            padding: 12px; 
            border-radius: 10px; 
            border: 2px solid #e2e8f0; 
            display: block; 
            min-height: 45px; 
            text-align: left; 
            width: 100%;
        }
        
        .conclusion-obligatoria { 
            border: 2px solid var(--danger) !important; 
            background: #fff5f5 !important; 
            animation: pulse-border 1.5s infinite; 
        }
        @keyframes pulse-border { 0%, 100% { border-color: var(--danger); box-shadow: 0 0 0 0 rgba(220, 38, 38, 0.4); } 50% { border-color: var(--danger); box-shadow: 0 0 0 4px rgba(220, 38, 38, 0.1); } }
        
        .estado-vacio { padding: 60px 40px; text-align: center; color: #6b7280; }
        .estado-vacio i { font-size: 60px; color: #d1d5db; margin-bottom: 20px; }
        .alert-custom { border-left: 5px solid; border-radius: 10px; }
        .badge-bloqueado { background: linear-gradient(135deg, var(--success), #15803d); color: white; padding: 8px 14px; border-radius: 20px; font-size: 0.85rem; font-weight: 600; }
        
        .leyenda-minedu { background: var(--light); border-radius: 10px; padding: 12px 15px; margin: 15px; display: flex; flex-wrap: wrap; gap: 15px; justify-content: center; font-size: 0.85rem; border: 1px dashed #d1d5db; }
        .leyenda-minedu .item { display: flex; align-items: center; gap: 6px; }
        .badge-nl { font-weight: 800; padding: 6px 10px; border-radius: 8px; min-width: 40px; text-align: center; font-size: 0.9rem;}
        .nl-ad { background: #d1fae5; color: #065f46; } .nl-a { background: #dbeafe; color: #1e40af; } .nl-b { background: #fef3c7; color: #92400e; } .nl-c { background: #fee2e2; color: #991b1b; }
        
        .btn-pdf { background: linear-gradient(135deg, var(--primary), var(--secondary)); color: white; border: none; padding: 10px 20px; border-radius: 10px; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; transition: 0.3s; text-decoration: none; box-shadow: 0 4px 15px rgba(220, 38, 38, 0.4); }
        .btn-pdf:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(220, 38, 38, 0.5); color: white; }
        
        @media (max-width: 768px) { .main-header { left: 0; } .main-content { margin-left: 0; padding: 15px; padding-top: calc(var(--header-height) + 15px); } .header-content { padding: 0 15px; gap: 10px; } .logout-btn span { display: none; } .page-title-badge { padding: 8px 14px; font-size: 0.9rem; letter-spacing: 0.5px; } }
        @media (max-width: 576px) { .header-content { padding: 0 12px; gap: 8px; } .page-title-badge { padding: 6px 12px; font-size: 0.82rem; letter-spacing: 0.3px; } }
        
        .animate-fade-in { animation: fadeInUp 0.6s ease-out; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    </style>
</head>
<body>

    <!-- SIDEBAR -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="teacher-avatar"><i class="fas fa-chalkboard-teacher"></i></div>
            <div class="teacher-info">
                <h5><?php echo htmlspecialchars($profesor_nombre); ?></h5>
                <span class="badge">Profesor</span>
            </div>
        </div>
        <div class="sidebar-menu">
            <div class="nav-item"><a href="../dashboard.php" class="nav-link"><i class="fas fa-home"></i> <span>Panel Principal</span></a></div>
            <div class="nav-item"><a href="../perfil/perfil.php" class="nav-link"><i class="fas fa-user-circle"></i> <span>Mi Perfil</span></a></div>
            <div class="nav-item"><a href="index.php" class="nav-link active"><i class="fas fa-edit"></i> <span>Registrar Notas</span></a></div>
            <div class="nav-item"><a href="../horarios/horario.php" class="nav-link"><i class="fas fa-clock"></i><span>Mi Horario</span></a></div>
        </div>
    </div>

    <!-- HEADER -->
    <header class="main-header" id="mainHeader">
        <div class="header-content">
            <div class="header-left">
                <button class="menu-toggle" id="menuToggle" type="button" onclick="toggleSidebar()" title="Ocultar/Mostrar menú">
                    <i class="fas fa-bars"></i>
                </button>
                <div class="page-title-badge">
                    <i class="fas fa-edit"></i> REGISTRAR NOTAS
                </div>
            </div>
            <div class="header-right">
                <a href="../../login/logout.php" class="logout-btn">
                    <i class="fas fa-sign-out-alt"></i> <span>Salir</span>
                </a>
            </div>
        </div>
    </header>

    <!-- CONTENIDO -->
    <main class="main-content" id="mainContent">
        <?php if (!empty($mensaje)): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show alert-custom">
                <i class="fas fa-<?php echo $tipo_mensaje === 'success' ? 'check-circle' : ($tipo_mensaje === 'danger' ? 'exclamation-triangle' : 'info-circle'); ?> me-2"></i>
                <?php echo $mensaje; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- SELECTOR DE CURSOS -->
        <?php if (count($cursos) > 0): ?>
            <div class="cursos-pills animate-fade-in">
                <?php foreach ($cursos as $c): 
                    $activo = ($curso_actual && 
                               $curso_actual['materia_id'] == $c['materia_id'] && 
                               $curso_actual['grado'] == $c['grado'] && 
                               $curso_actual['paralelo'] == $c['paralelo']);
                    $es_especial_pill = in_array(normalizarMateria($c['materia_nombre']), $MATERIAS_ESPECIALES_NORM);
                    $es_sin_notas_pill = in_array(normalizarMateria($c['materia_nombre']), $MATERIAS_SIN_NOTAS_NORM);
                ?>
                    <a href="?materia_id=<?php echo $c['materia_id']; ?>&grado=<?php echo urlencode($c['grado']); ?>&paralelo=<?php echo urlencode($c['paralelo']); ?>" 
                       class="curso-pill <?php echo $activo ? 'active' : ''; ?> <?php echo $es_especial_pill ? 'especial' : ''; ?> <?php echo $es_sin_notas_pill ? 'sin-notas' : ''; ?>">
                        <span class="nombre-mat">
                            <i class="fas fa-book me-1"></i>
                            <?php echo htmlspecialchars($c['materia_nombre']); ?>
                        </span>
                        <span class="grado-secc">
                            <i class="fas fa-users me-1"></i>
                            <?php echo htmlspecialchars($c['grado'] . ' ' . $c['paralelo']); ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- CONTENIDO PRINCIPAL -->
        <?php if (count($cursos) == 0): ?>
            <div class="content-card animate-fade-in">
                <div class="estado-vacio">
                    <i class="fas fa-info-circle d-block"></i>
                    <h4>No tienes cursos asignados</h4>
                    <p class="text-muted">Contacta al administrador para que te asigne materias.</p>
                </div>
            </div>
        <?php elseif (!$curso_actual): ?>
            <div class="content-card animate-fade-in">
                <div class="estado-vacio">
                    <i class="fas fa-hand-pointer d-block"></i>
                    <h4>Selecciona un curso arriba</h4>
                    <p class="text-muted">Elige la materia y sección para cargar las notas del bimestre actual.</p>
                </div>
            </div>
        <?php elseif ($curso_sin_notas): ?>
            <div class="content-card animate-fade-in" style="padding: 40px; text-align: center;">
                <div class="estado-vacio">
                    <i class="fas fa-info-circle d-block" style="color: #0ea5e9;"></i>
                    <h4><?php echo htmlspecialchars($curso_actual['materia_nombre']); ?></h4>
                    <p class="text-muted mb-0">Esta materia <strong>no requiere registro de notas</strong>.</p>
                </div>
            </div>
        <?php else: ?>
            <!-- FORMULARIO DE NOTAS -->
            <form method="POST" id="formNotas" class="animate-fade-in" data-especial="<?php echo $curso_es_especial ? '1' : '0'; ?>">
                <input type="hidden" name="accion" value="guardar_notas">
                <input type="hidden" name="materia_id" value="<?php echo $curso_actual['materia_id']; ?>">

                <div class="content-card" style="padding: 0; overflow: hidden;">
                    <div class="p-3 border-bottom" style="background: linear-gradient(90deg, #f5f5f5 0%, #ffffff 100%);">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div>
                                <h5 class="mb-0">
                                    <i class="fas fa-book text-primary me-2"></i>
                                    <strong><?php echo htmlspecialchars($curso_actual['materia_nombre']); ?></strong>
                                    <span class="badge bg-primary ms-2"><?php echo htmlspecialchars($curso_actual['grado'] . ' ' . $curso_actual['paralelo']); ?></span>
                                    <?php if ($BIMESTRE_ACTUAL > 0): ?>
                                        <span class="badge bg-secondary ms-2"><?php echo $BIMESTRE_ACTUAL; ?>to Bimestre · <?php echo $ANIO_LECTIVO; ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-danger ms-2">Fuera de Rango</span>
                                    <?php endif; ?>
                                </h5>
                                <small class="text-muted"><i class="fas fa-users"></i> <?php echo $total_alumnos; ?> estudiante(s) · <?php echo $notas_ya_subidas; ?> nota(s) subida(s)</small>
                            </div>
                            <div class="d-flex gap-2 flex-wrap">
                                <?php if ($total_alumnos > 0): ?>
                                    <a href="generar_pdf.php?materia_id=<?php echo $curso_actual['materia_id']; ?>&grado=<?php echo urlencode($curso_actual['grado']); ?>&paralelo=<?php echo urlencode($curso_actual['paralelo']); ?>&ver=1" target="_blank" class="btn-pdf">
                                        <i class="fas fa-file-pdf"></i> PDF
                                    </a>
                                <?php endif; ?>
                                <?php if ($todo_subido): ?>
                                    <span class="badge-bloqueado"><i class="fas fa-lock me-1"></i> Notas registradas</span>
                                <?php elseif ($BIMESTRE_ACTUAL > 0): ?>
                                    <button type="submit" class="btn btn-success" id="btnGuardar"><i class="fas fa-save me-1"></i> Guardar Notas</button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-secondary" disabled><i class="fas fa-lock me-1"></i> No permitido</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 tabla-notas">
                            <thead>
                                <tr>
                                    <th class="ps-4" style="width: 40px;">#</th>
                                    <th style="width: 220px;">ESTUDIANTE</th>
                                    
                                    <?php if ($curso_es_especial): ?>
                                        <th style="width: 70px;">NOTA</th>
                                        <th class="col-nl">N.L.</th>
                                        <th style="width: 250px;">CONCLUSIÓN DESCRIPTIVA</th>
                                    <?php else: ?>
                                        <th style="width: 65px;">ACT.<br><small>10%</small></th>
                                        <th style="width: 65px;">P1</th>
                                        <th style="width: 65px;">P2</th>
                                        <th style="width: 65px;">P3</th>
                                        <th style="width: 65px;">P4</th>
                                        <th style="width: 65px;">P5</th>
                                        <th style="width: 65px;">P6</th>
                                        <th style="width: 65px;">P7</th>
                                        <th class="col-promedio">PROM.<br>PROC.<br><small>65%</small></th>
                                        <th style="width: 65px;">SEM.<br><small>10%</small></th>
                                        <th style="width: 65px;">BIM.<br><small>25%</small></th>
                                        <th class="col-promedio" style="width: 85px;">PROM.<br>FINAL</th>
                                        <th class="col-nl">N.L.</th>
                                        <th style="width: 250px;">CONCLUSIÓN</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($alumnos) > 0): ?>
                                    <?php $i = 1; foreach ($alumnos as $a): 
                                        // Usamos la variable dinámica del bimestre (ej. $a['nota_actual'])
                                        $ya_tiene = ($a['nota_actual'] !== null && $a['nota_actual'] !== '');
                                        $nl_actual = $a['nl_actual'] ?? '';
                                        $nl_class = '';
                                        switch ($nl_actual) {
                                            case 'AD': $nl_class = 'nl-ad'; break;
                                            case 'A':  $nl_class = 'nl-a'; break;
                                            case 'B':  $nl_class = 'nl-b'; break;
                                            case 'C':  $nl_class = 'nl-c'; break;
                                        }
                                    ?>
                                        <tr>
                                            <td class="ps-4 text-muted"><?php echo $i++; ?></td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="text-white rounded-circle d-flex align-items-center justify-content-center me-2 fw-bold" style="width: 35px; height: 35px; font-size: 0.8rem; background: linear-gradient(135deg, #dc2626, #991b1b);">
                                                        <?php echo strtoupper(substr($a['nombre'], 0, 1) . substr($a['apellido'], 0, 1)); ?>
                                                    </div>
                                                    <div>
                                                        <div class="fw-bold" style="font-size: 0.9rem; white-space: normal; line-height: 1.2;"><?php echo htmlspecialchars($a['apellido'] . ', ' . $a['nombre']); ?></div>
                                                    </div>
                                                </div>
                                            </td>

                                            <?php if ($curso_es_especial): ?>
                                                <!-- FILA ESPECIAL -->
                                                <td>
                                                    <?php if ($ya_tiene): ?>
                                                        <span class="nota-bloqueada"><?php echo intval($a['nota_actual']); ?></span>
                                                    <?php else: ?>
                                                        <input type="number" name="notas[<?php echo $a['id']; ?>][nota_final_calculada]" class="nota-especial" min="0" max="20" <?php echo ($BIMESTRE_ACTUAL === 0) ? 'disabled' : ''; ?>>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($ya_tiene): ?>
                                                        <span class="badge-nl <?php echo $nl_class; ?>" style="display: inline-block; padding: 6px 10px; font-size: 1rem;"><?php echo htmlspecialchars($nl_actual ?: '—'); ?></span>
                                                    <?php else: ?>
                                                        <input type="text" id="nl_<?php echo $a['id']; ?>" class="nl-input" readonly>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($ya_tiene): ?>
                                                        <span class="conclusion-bloqueada"><?php echo htmlspecialchars($a['conclu_actual'] ?? '—'); ?></span>
                                                    <?php else: ?>
                                                        <input type="text" name="notas[<?php echo $a['id']; ?>][conclusion_descriptiva]" id="conclu_<?php echo $a['id']; ?>" placeholder="Escribe aquí la conclusión..." <?php echo ($BIMESTRE_ACTUAL === 0) ? 'disabled' : ''; ?>>
                                                    <?php endif; ?>
                                                </td>
                                            <?php else: ?>
                                                <!-- FILA NORMAL (MOSTRANDO DATOS GUARDADOS) -->
                                                <td>
                                                    <?php if ($ya_tiene): ?>
                                                        <span class="nota-calculada" style="background:#f8fafc; color:#334155; border-color:#e2e8f0;"><?php echo intval($a['nota_actitud'] ?? 0); ?></span>
                                                    <?php else: ?>
                                                        <input type="number" name="notas[<?php echo $a['id']; ?>][actitud]" data-est="<?php echo $a['id']; ?>" data-tipo="act" class="nota-in" min="0" max="20" <?php echo ($BIMESTRE_ACTUAL === 0) ? 'disabled' : ''; ?>>
                                                    <?php endif; ?>
                                                </td>
                                                <?php for($p=1; $p<=7; $p++): ?>
                                                <td>
                                                    <?php if ($ya_tiene): ?>
                                                        <span class="nota-calculada" style="background:#f8fafc; color:#334155; border-color:#e2e8f0;"><?php echo intval($a["p$p"] ?? 0); ?></span>
                                                    <?php else: ?>
                                                        <input type="number" name="notas[<?php echo $a['id']; ?>][p<?php echo $p; ?>]" data-est="<?php echo $a['id']; ?>" data-tipo="proc" class="nota-in" min="0" max="20" <?php echo ($BIMESTRE_ACTUAL === 0) ? 'disabled' : ''; ?>>
                                                    <?php endif; ?>
                                                </td>
                                                <?php endfor; ?>
                                                
                                                <td>
                                                    <?php if ($ya_tiene): ?>
                                                        <span class="nota-calculada" style="background:#dbeafe; color:#1e40af; border-color:#bfdbfe;">
                                                            <?php 
                                                                $sumP = (intval($a['p1'] ?? 0) + intval($a['p2'] ?? 0) + intval($a['p3'] ?? 0) + intval($a['p4'] ?? 0) + intval($a['p5'] ?? 0) + intval($a['p6'] ?? 0) + intval($a['p7'] ?? 0));
                                                                echo round($sumP / 7, 1); 
                                                            ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <input type="text" id="prom_proc_<?php echo $a['id']; ?>" class="nota-calculada" readonly style="background:#dbeafe; color:#1e40af; border-color:#bfdbfe;">
                                                    <?php endif; ?>
                                                </td>
                                                
                                                <td>
                                                    <?php if ($ya_tiene): ?>
                                                        <span class="nota-calculada" style="background:#f8fafc; color:#334155; border-color:#e2e8f0;"><?php echo intval($a['nota_semanal'] ?? 0); ?></span>
                                                    <?php else: ?>
                                                        <input type="number" name="notas[<?php echo $a['id']; ?>][semanal]" data-est="<?php echo $a['id']; ?>" data-tipo="sem" class="nota-in" min="0" max="20" <?php echo ($BIMESTRE_ACTUAL === 0) ? 'disabled' : ''; ?>>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($ya_tiene): ?>
                                                        <span class="nota-calculada" style="background:#f8fafc; color:#334155; border-color:#e2e8f0;"><?php echo intval($a['nota_bimestral'] ?? 0); ?></span>
                                                    <?php else: ?>
                                                        <input type="number" name="notas[<?php echo $a['id']; ?>][bimestral]" data-est="<?php echo $a['id']; ?>" data-tipo="bim" class="nota-in" min="0" max="20" <?php echo ($BIMESTRE_ACTUAL === 0) ? 'disabled' : ''; ?>>
                                                    <?php endif; ?>
                                                </td>
                                                
                                                <td>
                                                    <?php if ($ya_tiene): ?>
                                                        <span class="nota-bloqueada promedio-final <?php 
                                                            if ($nl_actual == 'AD') echo 'pf-ad'; 
                                                            elseif ($nl_actual == 'A') echo 'pf-a'; 
                                                            elseif ($nl_actual == 'B') echo 'pf-b'; 
                                                            elseif ($nl_actual == 'C') echo 'pf-c'; 
                                                        ?>"><?php echo intval($a['nota_actual']); ?></span>
                                                    <?php else: ?>
                                                        <input type="number" name="notas[<?php echo $a['id']; ?>][nota_final_calculada]" id="prom_final_<?php echo $a['id']; ?>" class="promedio-final" readonly>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($ya_tiene): ?>
                                                        <span class="badge-nl <?php echo $nl_class; ?>" style="display: inline-block; padding: 6px 10px; font-size: 1rem;"><?php echo htmlspecialchars($nl_actual ?: '—'); ?></span>
                                                    <?php else: ?>
                                                        <input type="text" id="nl_<?php echo $a['id']; ?>" class="nl-input" readonly>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($ya_tiene): ?>
                                                        <span class="conclusion-bloqueada"><?php echo htmlspecialchars($a['conclu_actual'] ?? '—'); ?></span>
                                                    <?php else: ?>
                                                        <input type="text" name="notas[<?php echo $a['id']; ?>][conclusion_descriptiva]" id="conclu_<?php echo $a['id']; ?>" placeholder="Escribe aquí la conclusión..." <?php echo ($BIMESTRE_ACTUAL === 0) ? 'disabled' : ''; ?>>
                                                    <?php endif; ?>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="<?php echo $curso_es_especial ? '5' : '15'; ?>" class="text-center py-5 text-muted">
                                            <i class="fas fa-users-slash fa-2x mb-3 d-block"></i>
                                            No hay estudiantes activos en este curso.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (count($alumnos) > 0 && !$todo_subido && $BIMESTRE_ACTUAL > 0): ?>
                        <div class="p-3 border-top text-end bg-light">
                            <button type="submit" class="btn btn-success px-4"><i class="fas fa-save me-1"></i> Guardar Todas las Notas</button>
                        </div>
                    <?php endif; ?>

                </div>
            </form>

        <?php endif; ?>

    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    const NOTA_MAX_CON_CONCLUSION = <?php echo NOTA_MAX_CON_CONCLUSION; ?>;
    const NOTA_MINIMA = <?php echo NOTA_MINIMA; ?>;
    const NOTA_MAXIMA = <?php echo NOTA_MAXIMA; ?>;
    const CURSO_ES_ESPECIAL = <?php echo $curso_es_especial ? 'true' : 'false'; ?>;
    const BIMESTRE_ACTUAL = <?php echo $BIMESTRE_ACTUAL; ?>;

    function redondearNota(valor) {
        if (valor === '' || valor === null || isNaN(valor)) return '';
        let num = parseFloat(valor);
        if (isNaN(num)) return '';
        num = Math.round(num);
        if (num < NOTA_MINIMA) num = NOTA_MINIMA;
        if (num > NOTA_MAXIMA) num = NOTA_MAXIMA;
        return num;
    }

    function toggleSidebar() {
        var sidebar = document.getElementById('sidebar');
        var mainHeader = document.getElementById('mainHeader');
        var mainContent = document.getElementById('mainContent');
        if (!sidebar) return;
        sidebar.classList.toggle('collapsed');
        var isCollapsed = sidebar.classList.contains('collapsed');
        if (isCollapsed) {
            if (mainHeader) mainHeader.classList.add('expanded');
            if (mainContent) mainContent.classList.add('expanded');
        } else {
            if (mainHeader) mainHeader.classList.remove('expanded');
            if (mainContent) mainContent.classList.remove('expanded');
        }
    }

    (function() {
        var sidebar = document.getElementById('sidebar');
        var mainHeader = document.getElementById('mainHeader');
        var mainContent = document.getElementById('mainContent');
        if (window.innerWidth < 768) {
            sidebar.classList.add('collapsed');
            mainHeader.classList.add('expanded');
            mainContent.classList.add('expanded');
        }
        window.addEventListener('resize', function() {
            if (window.innerWidth < 768) {
                sidebar.classList.add('collapsed');
                mainHeader.classList.add('expanded');
                mainContent.classList.add('expanded');
            } else {
                sidebar.classList.remove('collapsed');
                mainHeader.classList.remove('expanded');
                mainContent.classList.remove('expanded');
            }
        });
    })();

    function calcularNL(nota) {
        if (nota === '' || nota === null || isNaN(nota)) return '';
        const n = Math.round(parseFloat(nota));
        if (n >= 18) return 'AD';
        if (n >= 14) return 'A';
        if (n >= 11) return 'B';
        return 'C';
    }

    function colorPorNL(nivel) {
        switch (nivel) {
            case 'AD': return { bg: '#d1fae5', color: '#065f46', border: '#065f46' };
            case 'A':  return { bg: '#dbeafe', color: '#1e40af', border: '#1e40af' };
            case 'B':  return { bg: '#fef3c7', color: '#92400e', border: '#92400e' };
            case 'C':  return { bg: '#fee2e2', color: '#991b1b', border: '#991b1b' };
            default:   return { bg: '#f5f5f5', color: '#6b7280', border: '#e5e5e5' };
        }
    }

    function actualizarValidacionConclusion(estId, notaFinal) {
        const conclusionInput = document.getElementById('conclu_' + estId);
        if (!conclusionInput) return;

        if (notaFinal !== '' && !isNaN(parseInt(notaFinal, 10))) {
            const nota = parseInt(notaFinal, 10);
            if (nota <= NOTA_MAX_CON_CONCLUSION) {
                conclusionInput.classList.add('conclusion-obligatoria');
                conclusionInput.setAttribute('required', 'required');
            } else {
                conclusionInput.classList.remove('conclusion-obligatoria');
                conclusionInput.removeAttribute('required');
            }
        } else {
            conclusionInput.classList.remove('conclusion-obligatoria');
            conclusionInput.removeAttribute('required');
        }
    }

    // Lógica para especiales
    document.querySelectorAll('.nota-especial').forEach(input => {
        input.addEventListener('input', function() {
            if (this.value > NOTA_MAXIMA) this.value = NOTA_MAXIMA;
            const match = this.name.match(/notas\[(\d+)\]/);
            if(match) {
                const id = match[1];
                const nivel = calcularNL(this.value);
                const colores = colorPorNL(nivel);
                const nlInput = document.getElementById('nl_' + id);
                if (nlInput) {
                    nlInput.value = nivel;
                    nlInput.style.background = colores.bg;
                    nlInput.style.color = colores.color;
                }
                actualizarValidacionConclusion(id, this.value);
            }
        });
    });

    // Lógica para normales (Cálculo automático)
    function calcularPromediosFila(estId) {
        const inputs = document.querySelectorAll(`.nota-in[data-est="${estId}"]`);
        let act = 0, sem = 0, bim = 0;
        let sumProc = 0;
        let hasData = false;

        inputs.forEach(inp => {
            const val = inp.value !== '' ? parseFloat(inp.value) : 0;
            const tipo = inp.getAttribute('data-tipo');
            if (inp.value !== '') hasData = true;
            
            if (tipo === 'act') act = val;
            if (tipo === 'proc') sumProc += val;
            if (tipo === 'sem') sem = val;
            if (tipo === 'bim') bim = val;
        });

        const promProcInput = document.getElementById('prom_proc_' + estId);
        const promFinalInput = document.getElementById('prom_final_' + estId);
        const nlInput = document.getElementById('nl_' + estId);

        // Limpiar clases de color previas del promedio final
        if (promFinalInput) {
            promFinalInput.classList.remove('pf-ad', 'pf-a', 'pf-b', 'pf-c');
        }

        if (!hasData) {
            if (promProcInput) promProcInput.value = '';
            if (promFinalInput) promFinalInput.value = '';
            if (nlInput) { nlInput.value = ''; nlInput.style.background = '#f5f5f5'; }
            actualizarValidacionConclusion(estId, '');
            return;
        }

        // Calcular Promedio de Proceso (suma / 7)
        let promProc = sumProc / 7;
        if (promProcInput) promProcInput.value = promProc.toFixed(1);

        // Calcular Promedio Final
        // (Actitud * 0.10) + (PromedioProceso * 0.65) + (Semanal * 0.10) + (Bimestral * 0.25)
        let promFinal = (act * 0.10) + (promProc * 0.65) + (sem * 0.10) + (bim * 0.25);
        
        // Redondear al entero más cercano
        promFinal = Math.round(promFinal);

        if (promFinalInput) promFinalInput.value = promFinal;

        const nivel = calcularNL(promFinal);
        const colores = colorPorNL(nivel);
        if (nlInput) {
            nlInput.value = nivel;
            nlInput.style.background = colores.bg;
            nlInput.style.color = colores.color;
            nlInput.style.borderColor = colores.border;
        }

        // Aplicar color al Promedio Final (Input) según el N.L.
        if (promFinalInput) {
            if (nivel === 'AD') promFinalInput.classList.add('pf-ad');
            else if (nivel === 'A') promFinalInput.classList.add('pf-a');
            else if (nivel === 'B') promFinalInput.classList.add('pf-b');
            else if (nivel === 'C') promFinalInput.classList.add('pf-c');
        }

        actualizarValidacionConclusion(estId, promFinal);
    }

    document.querySelectorAll('.nota-in').forEach(input => {
        input.addEventListener('input', function() {
            if (this.value > NOTA_MAXIMA) this.value = NOTA_MAXIMA;
            calcularPromediosFila(this.getAttribute('data-est'));
        });
        input.addEventListener('blur', function() {
            const redondeado = redondearNota(this.value);
            if (redondeado !== '') this.value = redondeado;
            calcularPromediosFila(this.getAttribute('data-est'));
        });
    });

    // Validación al enviar
    const formNotas = document.getElementById('formNotas');
    if (formNotas) {
        formNotas.addEventListener('submit', function(e) {
            if (BIMESTRE_ACTUAL === 0) {
                e.preventDefault();
                alert('No se pueden guardar notas fuera del periodo permitido.');
                return;
            }

            let errores = [];
            
            // Re-calcular promedios finales para asegurar que se envíen bien
            document.querySelectorAll('input[name^="notas["][name$="[nota_final_calculada]"]').forEach(inp => {
                const match = inp.name.match(/notas\[(\d+)\]/);
                if(match) {
                    const estId = match[1];
                    if (!CURSO_ES_ESPECIAL && !inp.hasAttribute('readonly')) {
                        calcularPromediosFila(estId);
                    }
                    
                    const valorFinal = inp.value;
                    const conclusionInput = document.getElementById('conclu_' + estId);
                    const conclusion = conclusionInput ? conclusionInput.value.trim() : '';

                    if (valorFinal !== '' && !isNaN(parseInt(valorFinal, 10))) {
                        const nota = parseInt(valorFinal, 10);
                        if (nota <= NOTA_MAX_CON_CONCLUSION && conclusion === '') {
                            errores.push(estId);
                            if (conclusionInput) conclusionInput.classList.add('conclusion-obligatoria');
                        }
                    }
                }
            });

            if (errores.length > 0) {
                e.preventDefault();
                alert(`⚠️ Debes llenar la Conclusión Descriptiva para todos los estudiantes con promedio de ${NOTA_MAX_CON_CONCLUSION} o menos.\n\nFaltan ${errores.length} conclusión(es).`);
                return;
            }

            const ok = confirm('⚠️ ¿Confirmas que deseas guardar las notas?\n\nUna vez guardadas, NO PODRÁS MODIFICARLAS.');
            if (!ok) {
                e.preventDefault();
            }
        });
    }
    </script>
</body>
</html>
<?php if (isset($conn)) mysqli_close($conn); ?>