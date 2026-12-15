<?php
session_start();
include_once "../../config/db.php";

header('Content-Type: text/html; charset=utf-8');

if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    http_response_code(401);
    echo '<tr><td colspan="5" class="text-center py-4 text-danger">No autorizado</td></tr>';
    exit;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

define('FILAS_POR_HOJA', 15);

$tipo            = $_GET['tipo']     ?? 'estudiante';
$buscar          = trim($_GET['buscar']   ?? '');
$filtro_grado    = trim($_GET['grado']    ?? '');
$filtro_paralelo = trim($_GET['paralelo'] ?? '');
$pagina          = max(1, (int)($_GET['pagina'] ?? 1));

if (!in_array($tipo, ['estudiante', 'profesor'], true)) {
    $tipo = 'estudiante';
}

if (strlen($buscar) > 100) {
    $buscar = substr($buscar, 0, 100);
}

$offset = ($pagina - 1) * FILAS_POR_HOJA;

try {
    if ($tipo === 'estudiante') {
        $where  = " WHERE estado = 'activo'";
        $types  = '';
        $params = [];

        if ($buscar !== '') {
            $where .= " AND (nombre LIKE ? OR apellido LIKE ?
                          OR CONCAT(apellido, ', ', nombre) LIKE ?
                          OR CONCAT(apellido, ' ', nombre) LIKE ?
                          OR CONCAT(nombre, ' ', apellido) LIKE ?)";
            $like = '%' . $buscar . '%';
            $types .= 'sssss';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($filtro_grado !== '') {
            $where .= " AND grado = ?";
            $types .= 's';
            $params[] = $filtro_grado;
        }
        if ($filtro_paralelo !== '') {
            $where .= " AND paralelo = ?";
            $types .= 's';
            $params[] = $filtro_paralelo;
        }

        $sql_count = "SELECT COUNT(*) AS total FROM estudiantes" . $where;
        $sql_data  = "SELECT id, nombre, apellido, grado, paralelo AS seccion
                      FROM estudiantes" . $where . "
                      ORDER BY apellido, nombre
                      LIMIT " . FILAS_POR_HOJA . " OFFSET ?";

    } else {
        $where  = " WHERE estado = 'activo'";
        $types  = '';
        $params = [];

        if ($buscar !== '') {
            $where .= " AND (nombres LIKE ? OR apellidos LIKE ?
                          OR CONCAT(apellidos, ', ', nombres) LIKE ?
                          OR CONCAT(apellidos, ' ', nombres) LIKE ?
                          OR CONCAT(nombres, ' ', apellidos) LIKE ?)";
            $like = '%' . $buscar . '%';
            $types .= 'sssss';
            array_push($params, $like, $like, $like, $like, $like);
        }

        $sql_count = "SELECT COUNT(*) AS total FROM profesores" . $where;
        $sql_data  = "SELECT id, nombres AS nombre, apellidos AS apellido,
                             'Docente' AS grado, '' AS seccion
                      FROM profesores" . $where . "
                      ORDER BY apellidos, nombres
                      LIMIT " . FILAS_POR_HOJA . " OFFSET ?";
    }

    $stmt = mysqli_prepare($conn, $sql_count);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $total = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['total'];
    mysqli_stmt_close($stmt);

    $typesData    = $types . 'i';
    $paramsData   = $params;
    $paramsData[] = $offset;

    $stmt = mysqli_prepare($conn, $sql_data);
    mysqli_stmt_bind_param($stmt, $typesData, ...$paramsData);
    mysqli_stmt_execute($stmt);
    $resultado = mysqli_stmt_get_result($stmt);

    $prefix     = ($tipo === 'estudiante') ? 'est' : 'prof';
    $totalHojas = max(1, (int)ceil($total / FILAS_POR_HOJA));
    $pagina     = min($pagina, $totalHojas);
    $offset     = ($pagina - 1) * FILAS_POR_HOJA;

} catch (Throwable $e) {
    error_log('[index_tabla_carnets] ' . $e->getMessage());
    http_response_code(500);
    echo '<tr><td colspan="5" class="text-center py-4 text-danger">Error al cargar los datos</td></tr>';
    exit;
}

$hayResultados = ($total > 0);
$contador = 1; // <--- REINICIA EN 1 EN CADA HOJA
?>

<div data-total="<?= $total ?>"
     data-pagina="<?= $pagina ?>"
     data-total-hojas="<?= $totalHojas ?>"
     data-tipo="<?= htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8') ?>"
     id="tabla-meta"
     class="d-none"></div>

<div class="table-responsive">
    <table class="table table-hover table-striped align-middle mb-0">
        <thead class="table-dark">
            <tr>
                <th class="text-center" style="width: 5%;">
                    <input type="checkbox" class="form-check-input" id="select-all" title="Seleccionar todos">
                </th>
                <th class="text-center" style="width: 5%;">N°</th>
                <th style="width: 55%;">LISTA DE <?= $tipo === 'estudiante' ? 'ALUMNOS' : 'DOCENTES' ?></th>
                <th class="text-center" style="width: 20%;">
                    <?= $tipo === 'estudiante' ? 'GRADO/SECCIÓN' : 'ROL' ?>
                </th>
                <th class="text-center" style="width: 15%;">ACCIONES</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($hayResultados): ?>
                <?php while ($row = mysqli_fetch_assoc($resultado)):
                    $nombreCompleto = $row['apellido'] . ', ' . $row['nombre'];
                    $key = $prefix . '-' . (int)$row['id'];
                ?>
                    <tr class="selectable-row"
                        data-key="<?= $key ?>"
                        data-id="<?= (int)$row['id'] ?>"
                        data-tipo="<?= htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8') ?>"
                        data-nombre="<?= htmlspecialchars($nombreCompleto, ENT_QUOTES, 'UTF-8') ?>">

                        <td class="text-center">
                            <input type="checkbox" class="form-check-input check-persona">
                        </td>

                        <td class="text-center">
                            <span class="badge-numero"><?= $contador ?></span>
                        </td>

                        <td>
                            <?php if (!empty($buscar)): ?>
                                <?php
                                $busquedaHighlight = preg_quote($buscar, '/');
                                $highlighted = preg_replace(
                                    "/($busquedaHighlight)/i",
                                    '<mark class="bg-warning">$1</mark>',
                                    htmlspecialchars($nombreCompleto, ENT_QUOTES, 'UTF-8')
                                );
                                echo $highlighted;
                                ?>
                            <?php else: ?>
                                <?= htmlspecialchars($nombreCompleto, ENT_QUOTES, 'UTF-8') ?>
                            <?php endif; ?>
                        </td>

                        <td class="text-center">
                            <?php if ($tipo === 'estudiante'): ?>
                                <span class="badge bg-primary px-3 py-2">
                                    <?= htmlspecialchars($row['grado'] . ' ' . $row['seccion'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-secondary px-3 py-2"> Docente</span>
                            <?php endif; ?>
                        </td>

                        <td class="text-center">
                            <button type="button"
                                    class="btn btn-sm btn-success btn-add-carnet"
                                    title="Añadir a la lista de carnets">
                                <i class="bi bi-plus-circle me-1"></i> Añadir
                            </button>
                        </td>
                    </tr>
                <?php $contador++; endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5" class="text-center py-5">
                        <div class="text-muted">
                            <i class="bi bi-<?= $tipo === 'estudiante' ? 'people' : 'person-badge' ?> display-4"></i>
                            <h5 class="mt-3">
                                No se encontraron <?= $tipo === 'estudiante' ? 'estudiantes' : 'docentes' ?>
                            </h5>
                            <p>
                                <?php if (!empty($buscar) || !empty($filtro_grado) || !empty($filtro_paralelo)): ?>
                                    No hay resultados para los filtros aplicados.
                                <?php else: ?>
                                    No hay <?= $tipo === 'estudiante' ? 'estudiantes' : 'docentes' ?> registrados.
                                <?php endif; ?>
                            </p>
                        </div>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php
if (isset($stmt)) {
    mysqli_stmt_close($stmt);
}