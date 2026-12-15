<?php
header('Content-Type: application/json; charset=utf-8');

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => true,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido', 'icon' => 'bi-x-circle']);
    exit;
}

if (!isset($_SESSION['rol'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'No autenticado', 'icon' => 'bi-shield-lock']);
    exit;
}

if ($_SESSION['rol'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Sin permisos', 'icon' => 'bi-shield-lock']);
    exit;
}

$csrf = trim($_POST['csrf'] ?? '');
if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Token CSRF inválido o expirado. Recarga la página.',
        'icon'    => 'bi-shield-lock'
    ]);
    exit;
}

include_once "../../config/db.php";
date_default_timezone_set('America/Lima');

$response = ['success' => false, 'message' => ''];

$accion = $_POST['accion'] ?? null;

if ($accion === null) {
    if (isset($_POST['tipo_hora'])) {
        $accion = 'hora';
    } elseif (isset($_POST['status'])) {
        $accion = 'estado';
    }
}

if (!in_array($accion, ['estado', 'hora'], true)) {
    echo json_encode(['success' => false, 'message' => 'Acción inválida o no especificada']);
    exit;
}

foreach (['id', 'type', 'fecha'] as $campo) {
    if (!isset($_POST[$campo]) || $_POST[$campo] === '') {
        echo json_encode(['success' => false, 'message' => "Falta: $campo"]);
        exit;
    }
}

$persona_id = intval($_POST['id']);
$tipo       = trim($_POST['type']);
$fecha      = trim($_POST['fecha']);

if ($persona_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID inválido']);
    exit;
}

if (!in_array($tipo, ['estudiante', 'profesor'], true)) {
    echo json_encode(['success' => false, 'message' => 'Tipo inválido']);
    exit;
}

$fecha_obj = DateTime::createFromFormat('Y-m-d', $fecha);
if (!$fecha_obj || $fecha_obj->format('Y-m-d') !== $fecha) {
    echo json_encode(['success' => false, 'message' => 'Fecha inválida']);
    exit;
}

$campo_id = ($tipo === 'estudiante') ? 'estudiante_id' : 'profesor_id';

$nuevo_estado = null;
$hora_ingreso = null;
$hora_base    = null;

if ($accion === 'estado') {

    if (!isset($_POST['status']) || $_POST['status'] === '') {
        echo json_encode(['success' => false, 'message' => 'Falta: status']);
        exit;
    }

    $nuevo_estado = trim($_POST['status']);

    if ($nuevo_estado === 'Falta') {
        $nuevo_estado = 'Falto';
    }

    $estados_aceptados = ['Presente', 'Tarde', 'Justificado', 'Falto', 'No Registro QR'];
    if (!in_array($nuevo_estado, $estados_aceptados, true)) {
        echo json_encode(['success' => false, 'message' => 'Estado inválido']);
        exit;
    }

    if (isset($_POST['hora']) && $_POST['hora'] !== '') {
        $h = trim($_POST['hora']);
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $h)) {
            echo json_encode(['success' => false, 'message' => 'Hora inválida']);
            exit;
        }
        if (strlen($h) === 5) $h .= ':00';
        $hora_ingreso = $fecha . ' ' . $h;
    }

} else {

    foreach (['tipo_hora', 'hora'] as $campo) {
        if (!isset($_POST[$campo]) || $_POST[$campo] === '') {
            echo json_encode(['success' => false, 'message' => "Falta: $campo"]);
            exit;
        }
    }

    $tipo_hora = trim($_POST['tipo_hora']);
    // Solo se permite 'ingreso' ya que 'salida' fue eliminado
    if ($tipo_hora !== 'ingreso') {
        echo json_encode(['success' => false, 'message' => 'Tipo de hora inválido']);
        exit;
    }

    $h = trim($_POST['hora']);
    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $h)) {
        echo json_encode(['success' => false, 'message' => 'Formato de hora inválido']);
        exit;
    }
    if (strlen($h) === 5) $h .= ':00';

    $hora_sql = $fecha . ' ' . $h;
    $hora_ingreso = $hora_sql;

    if (isset($_POST['hora_base']) && $_POST['hora_base'] !== '') {
        $hb = trim($_POST['hora_base']);
        if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $hb)) {
            if (strlen($hb) === 5) $hb .= ':00';
            $hora_base = $fecha . ' ' . $hb;
        }
    }

    if (isset($_POST['status']) && $_POST['status'] !== '') {
        $nuevo_estado = trim($_POST['status']);
        if ($nuevo_estado === 'Falta') $nuevo_estado = 'Falto';
    }
}

$check_sql = "SELECT id, estado, hora_ingreso
              FROM asistencias
              WHERE $campo_id = ? AND tipo = ? AND fecha = ?";
$stmt = mysqli_prepare($conn, $check_sql);
mysqli_stmt_bind_param($stmt, "iss", $persona_id, $tipo, $fecha);
mysqli_stmt_execute($stmt);
$result   = mysqli_stmt_get_result($stmt);
$registro = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);
mysqli_begin_transaction($conn);

try {
    $sets   = [];
    $params = [];
    $types  = '';

    if ($nuevo_estado !== null) {
        $sets[]   = "estado = ?";
        $params[] = $nuevo_estado;
        $types   .= 's';
    }

    if ($hora_ingreso !== null) {
        $sets[]   = "hora_ingreso = ?";
        $params[] = $hora_ingreso;
        $types   .= 's';
    }

    if ($accion === 'estado') {
        if (in_array($nuevo_estado, ['Falto', 'No Registro QR'], true)) {
            $sets = array_values(array_filter($sets, fn($s) => !str_starts_with($s, 'hora_ingreso')));
            if (!in_array('hora_ingreso = NULL', $sets, true)) {
                $sets[] = "hora_ingreso = NULL";
            }
        }
    }

    if ($registro) {
        if (empty($sets)) {
            throw new Exception('Nada que actualizar');
        }

        $sets[] = "updated_at = NOW()";
        $sql = "UPDATE asistencias SET " . implode(', ', $sets) . " WHERE id = ?";

        $params[] = (int)$registro['id'];
        $types   .= 'i';

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, $types, ...$params);

        $msg = "Asistencia actualizada correctamente";

    } else {
        if ($nuevo_estado === null) {
            if ($hora_ingreso !== null) {
                if ($hora_base !== null &&
                    strtotime($hora_ingreso) > strtotime($hora_base)) {
                    $nuevo_estado = 'Tarde';
                } else {
                    $nuevo_estado = 'Presente';
                }
            } else {
                $nuevo_estado = 'No Registro QR';
            }
        }

        $cols   = ["$campo_id", "tipo", "fecha", "estado", "created_at", "updated_at"];
        $vals   = ["?", "?", "?", "?", "NOW()", "NOW()"];
        $params = [$persona_id, $tipo, $fecha, $nuevo_estado];
        $types  = 'isss';

        if ($hora_ingreso !== null) {
            $cols[]   = 'hora_ingreso';
            $vals[]   = '?';
            $params[] = $hora_ingreso;
            $types   .= 's';
        }

        $sql = "INSERT INTO asistencias (" . implode(', ', $cols) . ")
                VALUES (" . implode(', ', $vals) . ")";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, $types, ...$params);

        $msg = "Asistencia registrada correctamente";
    }

    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    mysqli_commit($conn);

    $response['success'] = true;
    $response['message'] = $msg;
    $response['accion']  = $accion;

} catch (Throwable $e) {

    mysqli_rollback($conn);
    error_log('[update_asistencia] ' . $e->getMessage() . ' | MySQL: ' . mysqli_error($conn));

    $response['success'] = false;
    $response['message'] = 'Error interno al guardar la asistencia';
}

mysqli_close($conn);
echo json_encode($response);
exit;
?>