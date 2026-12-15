<?php
session_start();

header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('America/Lima');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

define('HORA_INGRESO_ESTUDIANTES', '07:51:00');
define('MAX_QR_LENGTH', 2048);

function responder(array $r): void {
    echo json_encode($r);
    exit;
}

if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    http_response_code(401);
    responder([
        'success' => false,
        'message' => 'No autorizado. Inicia sesión como administrador.',
        'icon'    => 'bi-shield-lock'
    ]);
}

include_once "../../config/db.php";

if ($_SERVER['REQUEST_METHOD'] === 'GET'
    && !isset($_GET['data'])
    && !isset($_GET['ping'])) {
    responder(['success' => true, 'message' => 'ping ok']);
}

$contenido = '';
$csrf      = '';

if (isset($_GET['data'])) {
    $contenido = trim($_GET['data']);
    $csrf      = trim($_GET['csrf'] ?? '');
} elseif (isset($_POST['data'])) {
    $contenido = trim($_POST['data']);
    $csrf      = trim($_POST['csrf'] ?? '');
} else {
    $raw = file_get_contents('php://input');
    if ($raw !== '') {
        $json      = json_decode($raw, true);
        $contenido = (is_array($json) && isset($json['data'])) ? trim($json['data']) : trim($raw);
        $csrf      = (is_array($json) && isset($json['csrf'])) ? trim($json['csrf']) : '';
    }
}

if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf)) {
    http_response_code(403);
    responder([
        'success' => false,
        'message' => 'Token CSRF inválido o expirado. Recarga la página.',
        'icon'    => 'bi-shield-lock'
    ]);
}

if ($contenido === '') {
    responder([
        'success' => false,
        'message' => 'No se recibió ningún dato del QR',
        'icon'    => 'bi-qr-code'
    ]);
}

if (strlen($contenido) > MAX_QR_LENGTH) {
    responder([
        'success' => false,
        'message' => 'QR demasiado largo',
        'icon'    => 'bi-qr-code'
    ]);
}

$datosQR       = json_decode($contenido, true);
$esFormatoJSON = (json_last_error() === JSON_ERROR_NONE && is_array($datosQR));

$identificador = '';
$grado         = '';
$esEstudiante  = false;

if ($esFormatoJSON) {
    $tipo_qr       = $datosQR['tipo']  ?? '';
    $identificador = $datosQR['id']    ?? '';
    $grado         = $datosQR['grado'] ?? '';
    $esEstudiante  = ($tipo_qr === 'estudiante');
} else {
    $esEstudiante = (stripos($contenido, 'Nombre:') !== false && stripos($contenido, 'Grado:') !== false);

    if ($esEstudiante) {
        $lineas = preg_split('/\r\n|\r|\n/', $contenido);
        foreach ($lineas as $linea) {
            $linea = trim($linea);
            if (stripos($linea, 'Nombre:') === 0) {
                $identificador = trim(substr($linea, 7));
            } elseif (stripos($linea, 'Grado:') === 0) {
                $grado = trim(substr($linea, 6));
            }
        }
    } else {
        if (preg_match('/Nombre:\s*(.+)/i', $contenido, $m)) {
            $identificador = trim($m[1]);
        } else {
            $identificador = trim($contenido);
        }
    }
}

if ($identificador === '') {
    responder([
        'success' => false,
        'message' => 'QR no contiene un identificador válido',
        'icon'    => 'bi-qr-code'
    ]);
}

$fecha       = date('Y-m-d');
$hora_actual = date('H:i:s');
$campo_id    = $esEstudiante ? 'estudiante_id' : 'profesor_id';
$tipo        = $esEstudiante ? 'estudiante' : 'profesor';

$transaccion_activa = false;

try {
    if ($esEstudiante) {
        if ($esFormatoJSON) {
            $stmt = mysqli_prepare($conn, "SELECT id, nombre, apellido, grado, paralelo FROM estudiantes WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, "i", $identificador);
        } else {
            $stmt = mysqli_prepare($conn,
                "SELECT id, nombre, apellido, grado, paralelo
                 FROM estudiantes
                 WHERE CONCAT(nombre, ' ', apellido) = ? AND grado = ?
                 LIMIT 1");
            mysqli_stmt_bind_param($stmt, "ss", $identificador, $grado);
        }
        mysqli_stmt_execute($stmt);
        $persona = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$persona) {
            responder([
                'success' => false,
                'message' => "Estudiante no encontrado. Buscando: '$identificador' en grado '$grado'",
                'icon'    => 'bi-person-x'
            ]);
        }

        $nombre_completo = $persona['nombre'] . ' ' . $persona['apellido'];

    } else {
        if ($esFormatoJSON) {
            $stmt = mysqli_prepare($conn, "SELECT id, nombres, apellidos FROM profesores WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, "i", $identificador);
        } else {
            $stmt = mysqli_prepare($conn,
                "SELECT id, nombres, apellidos FROM profesores
                 WHERE CONCAT(nombres, ' ', apellidos) = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, "s", $identificador);
        }
        mysqli_stmt_execute($stmt);
        $persona = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$persona) {
            responder([
                'success' => false,
                'message' => 'Profesor no encontrado',
                'icon'    => 'bi-person-x'
            ]);
        }

        $nombre_completo = $persona['nombres'] . ' ' . $persona['apellidos'];
    }

    $hora_base = null;

    if ($esEstudiante) {
        $hora_base = $fecha . ' ' . HORA_INGRESO_ESTUDIANTES;
    } else {
        $dias_semana = ['Domingo','Lunes','Martes','Miércoles','Jueves','Viernes','Sábado'];
        $nombre_dia  = $dias_semana[(int)date('w')];

        $sql_h = "SELECT MIN(hora_base) AS hb FROM (
                    SELECT h.hora_inicio AS hora_base
                    FROM horarios_historial h
                    WHERE h.profesor_id = ?
                      AND h.dia = ?
                      AND ? >= h.fecha_inicio_vigencia
                      AND (h.fecha_fin_vigencia IS NULL OR ? <= h.fecha_fin_vigencia)
                    UNION
                    SELECT hl.hora_inicio AS hora_base
                    FROM horarios hl
                    WHERE hl.profesor_id = ?
                      AND hl.dia = ?
                      AND hl.aula = 'ENTRADA_LIBRE'
                 ) AS t";
        $stmt_h = mysqli_prepare($conn, $sql_h);
        mysqli_stmt_bind_param($stmt_h, "isssis",
            $persona['id'], $nombre_dia, $fecha, $fecha, $persona['id'], $nombre_dia);
        mysqli_stmt_execute($stmt_h);
        $r_h = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_h));
        mysqli_stmt_close($stmt_h);

        if (!empty($r_h['hb'])) {
            $hora_base = $fecha . ' ' . $r_h['hb'];
        }
    }

    // Consulta de verificación
    $check_sql = "SELECT id, estado, hora_ingreso
                  FROM asistencias
                  WHERE $campo_id = ? AND tipo = ? AND DATE(fecha) = ?
                  LIMIT 1";
    $stmt = mysqli_prepare($conn, $check_sql);
    mysqli_stmt_bind_param($stmt, "iss", $persona['id'], $tipo, $fecha);
    mysqli_stmt_execute($stmt);
    $registro = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    mysqli_begin_transaction($conn);
    $transaccion_activa = true;

    if (!$registro) {
        $estado = 'Presente';

        if ($hora_base) {
            if (strtotime($fecha . ' ' . $hora_actual) > strtotime($hora_base)) {
                $estado = 'Tarde';
            }
        }

        // CORRECCIÓN: Se eliminó la columna 'status' del INSERT porque no existe en tu tabla
        $sql = "INSERT INTO asistencias
                ($campo_id, tipo, fecha, hora_ingreso, estado, materia, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, 'QR', NOW(), NOW())";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "issss",
            $persona['id'], $tipo, $fecha, $hora_actual, $estado);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        mysqli_commit($conn);
        $transaccion_activa = false;

        responder([
            'success'   => true,
            'message'   => "INGRESO: $nombre_completo ($estado)",
            'estado'    => $estado,
            'icon'      => ($estado === 'Tarde') ? 'bi-clock-fill' : 'bi-check-circle-fill'
        ]);

    } else {
        mysqli_rollback($conn);
        $transaccion_activa = false;
        responder([
            'success' => false,
            'message' => "La asistencia de $nombre_completo ya fue registrada hoy.",
            'icon'    => 'bi-info-circle-fill'
        ]);
    }

} catch (Throwable $e) {
    if ($transaccion_activa) {
        @mysqli_rollback($conn);
    }
    error_log('[scanner_asistencia] ' . $e->getMessage() . ' | MySQL: ' . mysqli_error($conn));

    responder([
        'success' => false,
        'message' => 'Error interno al procesar el QR. Revisa los logs.',
        'icon'    => 'bi-x-circle-fill'
    ]);
}
?>