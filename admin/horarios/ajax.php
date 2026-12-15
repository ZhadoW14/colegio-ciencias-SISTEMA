<?php
error_reporting(E_ALL);
ini_set('display_errors', 0); 

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'No autorizado']);
    exit();
}

$csrf = $_POST['csrf'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'Token CSRF inválido o expirado. Recarga la página.']);
    exit();
}

include_once "../../config/db.php";
header('Content-Type: application/json');

function resolverProfesor($conn, $materia_id, $grado, $paralelo) {
    $sql = "SELECT profesor_id FROM profesor_materia 
            WHERE materia_id = ? AND grado = ? AND paralelo = ? AND activo = 1
            ORDER BY profesor_id ASC LIMIT 1";
    $st = $conn->prepare($sql);
    if (!$st) return 0;
    $st->bind_param("iss", $materia_id, $grado, $paralelo);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ? (int)$row['profesor_id'] : 0;
}

function obtenerHorario($conn, $id) {
    $sql = "SELECT h.*, m.nombre AS materia_nombre, p.nombres AS profesor_nombre, p.apellidos AS profesor_apellido
            FROM horarios h
            LEFT JOIN materias m ON h.materia_id = m.id
            LEFT JOIN profesores p ON h.profesor_id = p.id
            WHERE h.id = ?";
    $st = $conn->prepare($sql);
    $st->bind_param("i", $id);
    $st->execute();
    return $st->get_result()->fetch_assoc();
}

if (isset($_POST['eliminar_horario'])) {
    $id = (int)$_POST['id'];
    $stmt = $conn->prepare("DELETE FROM horarios WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        echo json_encode(['ok' => true, 'accion' => 'eliminar', 'id' => $id]);
    } else {
        echo json_encode(['ok' => false, 'msg' => $conn->error]);
    }
    exit();
}

if (isset($_GET['listar_libres'])) {
    $dia = $_GET['dia'] ?? '';
    $entradas = [];
    $q = "SELECT h.*, m.nombre AS materia_nombre, p.nombres AS profesor_nombre, p.apellidos AS profesor_apellido
          FROM horarios h
          LEFT JOIN materias m ON h.materia_id = m.id
          LEFT JOIN profesores p ON h.profesor_id = p.id
          WHERE h.aula = 'ENTRADA_LIBRE' AND h.dia = ?
          ORDER BY h.hora_inicio";
    $st = $conn->prepare($q);
    $st->bind_param("s", $dia);
    $st->execute();
    $rs = $st->get_result();
    while ($r = $rs->fetch_assoc()) { $entradas[] = $r; }
    echo json_encode(['ok' => true, 'entradas' => $entradas]);
    exit();
}

if (isset($_POST['guardar_horario'])) {
    $dia        = $_POST['dia'];
    $hora_id    = $_POST['hora_id'];
    $materia_id = (int)$_POST['materia_id'];
    $aula       = $_POST['aula'];
    $id_horario = isset($_POST['id_horario']) ? (int)$_POST['id_horario'] : 0;

    if ($aula === 'ENTRADA_LIBRE') {
        $hora_inicio = $_POST['hora_inicio'] ?? '08:00:00';
        $hora_fin    = $_POST['hora_fin']    ?? '08:55:00';
        $grado       = trim($_POST['grado_libre'] ?? '');
        $paralelo    = trim($_POST['paralelo_libre'] ?? '');
        $hora_id     = 'libre';

        if ($grado === '' || $paralelo === '') {
            echo json_encode(['ok' => false, 'msg' => 'Debes seleccionar grado y sección']);
            exit();
        }

        $profesor_id = resolverProfesor($conn, $materia_id, $grado, $paralelo);
        if ($profesor_id === 0) {
            echo json_encode(['ok' => false, 'msg' => 'No hay docente asignado para esa materia en ese grado/sección.']);
            exit();
        }

        if ($id_horario > 0) {
            $sql = "UPDATE horarios SET materia_id = ?, profesor_id = ?, grado = ?, paralelo = ?, hora_inicio = ?, hora_fin = ? WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iissssi", $materia_id, $profesor_id, $grado, $paralelo, $hora_inicio, $hora_fin, $id_horario);
            $id_final = $id_horario;
        } else {
            $sql = "INSERT INTO horarios (dia, hora_id, materia_id, grado, paralelo, hora_inicio, hora_fin, profesor_id, aula) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'ENTRADA_LIBRE')";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssissssi", $dia, $hora_id, $materia_id, $grado, $paralelo, $hora_inicio, $hora_fin, $profesor_id);
            $id_final = null;
        }

        if ($stmt->execute()) {
            if (!$id_final) $id_final = $conn->insert_id;
            echo json_encode(['ok' => true, 'accion' => 'guardar', 'data' => obtenerHorario($conn, $id_final)]);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'Error SQL (Libre): ' . $conn->error]);
        }
        exit();
    }

    $partes = explode(' ', trim($aula));
    if (count($partes) >= 2) {
        $paralelo = array_pop($partes);
        $grado    = implode(' ', $partes);
    } else {
        $grado    = $aula;
        $paralelo = '';
    }

    $profesor_id = resolverProfesor($conn, $materia_id, $grado, $paralelo);
    if ($profesor_id === 0) {
        echo json_encode(['ok' => false, 'msg' => 'No hay docente asignado para esta materia en ese grado/sección.']);
        exit();
    }

    $bloques = [
        '1' => ['08:00:00','08:55:00'], '2' => ['08:55:00','09:50:00'],
        '3' => ['09:50:00','10:45:00'], '4' => ['11:05:00','12:00:00'],
        '5' => ['12:00:00','12:55:00'], '6' => ['13:45:00','14:40:00'],
        '7' => ['14:40:00','15:30:00'],
    ];
    $hora_inicio = $bloques[$hora_id][0] ?? null;
    $hora_fin    = $bloques[$hora_id][1] ?? null;

    if ($id_horario > 0) {
        $sql = "UPDATE horarios SET materia_id = ?, profesor_id = ?, grado = ?, paralelo = ?, hora_inicio = ?, hora_fin = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iissssi", $materia_id, $profesor_id, $grado, $paralelo, $hora_inicio, $hora_fin, $id_horario);
        $id_final = $id_horario;
    } else {
        $sql = "INSERT INTO horarios (dia, hora_id, materia_id, grado, paralelo, hora_inicio, hora_fin, profesor_id, aula) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssissssis", $dia, $hora_id, $materia_id, $grado, $paralelo, $hora_inicio, $hora_fin, $profesor_id, $aula);
        $id_final = null;
    }

    if ($stmt->execute()) {
        if (!$id_final) $id_final = $conn->insert_id;
        echo json_encode(['ok' => true, 'accion' => 'guardar', 'data' => obtenerHorario($conn, $id_final)]);
    } else {
        echo json_encode(['ok' => false, 'msg' => 'Error SQL: ' . $conn->error]);
    }
    exit();
}

echo json_encode(['ok' => false, 'msg' => 'Acción no válida']);
exit();