<?php
session_start();

if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header("Location: ../../login/login.php");
    exit();
}

include_once "../../config/db.php";
$activePage = 'asistencias';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$query_grados = "SELECT DISTINCT grado FROM estudiantes WHERE estado = 'activo' ORDER BY grado";
$res_grados = mysqli_query($conn, $query_grados);

$query_paralelos = "SELECT DISTINCT paralelo FROM estudiantes WHERE estado = 'activo' ORDER BY paralelo";
$res_paralelos = mysqli_query($conn, $query_paralelos);

$tipo = $_GET['tipo'] ?? 'estudiante';
if (!in_array($tipo, ['estudiante', 'profesor'], true)) {
    $tipo = 'estudiante';
}
$buscar          = $_GET['buscar']   ?? '';
$filtro_grado    = $_GET['grado']    ?? '';
$filtro_paralelo = $_GET['paralelo'] ?? '';
$pagina_inicial  = max(1, (int)($_GET['pagina'] ?? 1));
?>

<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Carnets | I.E.P. Ciencias - Tacna</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="../../principal_colegio.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../../assets/css/estilos.css">
    <style>
        html, body { 
            margin: 0 !important; 
            padding: 0 !important; 
            background: #f4f6f9 !important; 
            height: 100% !important;
        }
        
        .app-container { 
            display: block !important; 
            height: 100vh !important; 
            width: 100vw !important; 
            margin: 0 !important; 
            padding: 0 !important; 
            position: relative !important;
        }
        
        .sidebar { 
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            width: 260px !important; 
            height: 100vh !important;
            background: linear-gradient(180deg, #1f2937 0%, #111827 100%) !important; 
            color: #e5e7eb !important; 
            display: flex !important; 
            flex-direction: column !important; 
            overflow-y: auto !important; 
            border-right: 1px solid #1f2937 !important; 
            z-index: 1050 !important;
        }
        .sidebar::-webkit-scrollbar { width: 6px; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(220, 53, 69, 0.5); border-radius: 3px; }

        .sidebar-header { padding: 24px 20px 20px; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.06); background: rgba(0, 0, 0, 0.15); }
        .sidebar-header .logo-colegio { width: 70px; height: 70px; object-fit: contain; background: #ffffff; border-radius: 50%; padding: 6px; box-shadow: 0 4px 12px rgba(220, 53, 69, 0.35); }
        .sidebar-header h5 { color: #ffffff; font-size: 0.9rem; font-weight: 700; letter-spacing: 0.05em; margin: 0; }
        .sidebar-header p { color: #dc3545; font-size: 0.75rem; font-weight: 700; letter-spacing: 0.15em; margin: 6px 0 0; text-transform: uppercase; }

        .sidebar .nav { padding: 16px 10px; flex: 1; }
        .sidebar .nav-link { display: flex; align-items: center; gap: 14px; color: #cbd5e1; font-size: 1rem; font-weight: 500; padding: 12px 16px; border-radius: 10px; margin-bottom: 4px; position: relative; transition: all 0.25s ease; text-decoration: none; }
        .sidebar .nav-link i { font-size: 1.25rem; width: 24px; text-align: center; color: #9ca3af; transition: all 0.25s ease; }
        .sidebar .nav-link:hover { background: rgba(255, 255, 255, 0.06); color: #ffffff; transform: translateX(3px); }
        .sidebar .nav-link:hover i { color: #dc3545; }
        .sidebar .nav-link.active { background: linear-gradient(90deg, rgba(220, 53, 69, 0.18), rgba(220, 53, 69, 0.04)); color: #ffffff; font-weight: 600; }
        .sidebar .nav-link.active i { color: #dc3545; }
        .sidebar .nav-link.active::before { content: ''; position: absolute; left: -10px; top: 8px; bottom: 8px; width: 4px; background: #dc3545; border-radius: 0 4px 4px 0; }

        .sidebar .nav-link.ms-3 { font-size: 0.9rem; padding: 10px 14px; margin-left: 24px !important; margin-bottom: 2px; color: #94a3b8; }
        .sidebar .nav-link.ms-3 i { font-size: 1rem; width: 20px; }
        .sidebar .nav-link.ms-3.active { background: rgba(220, 53, 69, 0.12); color: #ffffff; }
        .sidebar .nav-link.ms-3.active::before { display: none; }

        .content { 
            margin-left: 260px !important; 
            padding: 24px !important; 
            width: calc(100vw - 260px) !important; 
            height: 100vh !important;
            background: #f4f6f9 !important;
            display: flex;
            flex-direction: column;
            overflow: hidden !important;
        }

        @media (max-width: 991px) { 
            .sidebar { display: none !important; }
            
            body { overflow-y: auto !important; }
            
            .content { 
                margin-left: 0 !important; 
                width: 100vw !important; 
                padding: 15px !important; 
                height: auto !important;
                min-height: 100vh;
                overflow: visible !important;
            } 

            .offcanvas { 
                background: linear-gradient(180deg, #1f2937 0%, #111827 100%) !important; 
                border-right: none; 
                width: 280px; 
                color: #e5e7eb;
            }
            .offcanvas-header { 
                background: rgba(0, 0, 0, 0.15); 
                border-bottom: 1px solid rgba(255, 255, 255, 0.06); 
                padding: 24px 20px; 
            }
            .offcanvas .nav-link { 
                display: flex; align-items: center; gap: 14px; color: #cbd5e1; font-size: 1rem; font-weight: 500; padding: 12px 16px; border-radius: 10px; margin-bottom: 4px; text-decoration: none; 
            }
            .offcanvas .nav-link i { font-size: 1.25rem; width: 24px; text-align: center; color: #9ca3af; }
            .offcanvas .nav-link.active { background: linear-gradient(90deg, rgba(220, 53, 69, 0.18), rgba(220, 53, 69, 0.04)); color: #ffffff; font-weight: 600; }
            .offcanvas .nav-link.active i { color: #dc3545; }
            .offcanvas .nav-link.ms-3 { font-size: 0.9rem; padding: 10px 14px; margin-left: 24px !important; color: #94a3b8; }
            
            .row-fill { flex-direction: column; gap: 16px; flex: none; }
            .col-fill-left, .col-fill-right { flex: 0 0 100% !important; max-width: 100% !important; width: 100% !important; }
            
            #contenedor-tabla { max-height: 400px; width: 100%; }
        }

        .row-fill { flex: 1 1 auto; min-height: 0; display: flex; margin: 0 !important; gap: 16px; }
        .col-fill { display: flex; flex-direction: column; min-height: 0; padding: 0 !important; }
        
        .col-fill-left { flex: 0 0 66.666667%; max-width: 66.666667%; }
        .col-fill-left > .card { flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; border: none; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .col-fill-left .card-body { flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; padding: 20px; }
        
        #contenedor-tabla {
            flex: 1 1 auto;
            min-height: 0;
            overflow: auto;
            transition: opacity 0.2s;
            border-radius: 8px;
            border: 1px solid #eaeaea;
            background: #fff;
            width: 100%;
        }
        #contenedor-tabla::-webkit-scrollbar { width: 8px; height: 8px; }
        #contenedor-tabla::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }

        #contenedor-tabla .table { min-width: 650px; margin-bottom: 0; }
        #contenedor-tabla thead th { position: sticky; top: 0; z-index: 2; background-color: #212529; }

        .col-fill-right { flex: 0 0 calc(33.333333% - 16px); max-width: calc(33.333333% - 16px); }
        .cart-panel { flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; }
        .cart-panel > .card { flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; border: none; border-radius: 10px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .cart-header { background-color: #dc3545; color: #ffffff; padding: 15px 20px; flex-shrink: 0; }
        .cart-body { background-color: #ffffff; padding: 20px; flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; }
        #lista-seleccionados { flex: 1 1 auto; min-height: 0; overflow-y: auto; margin-bottom: 15px; }
        #lista-seleccionados::-webkit-scrollbar { width: 6px; }
        #lista-seleccionados::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }

        .selectable-row { cursor: pointer; transition: background 0.2s; }
        .selectable-row:hover { background-color: #f8f9fa !important; }
        .selectable-row.selected { background-color: #ffe6e6 !important; }
        .selectable-row.selected:hover { background-color: #ffd6d6 !important; }

        .badge-numero { display: inline-flex; align-items: center; justify-content: center; min-width: 32px; height: 32px; background: #e2e8f0; color: #475569; font-weight: 700; border-radius: 6px; font-size: 0.9rem; }
        .btn-add-carnet { white-space: nowrap; font-size: 0.8rem; padding: 4px 10px; }
        .table .badge { font-weight: 600; letter-spacing: 0.02em; }
        mark.bg-warning { padding: 1px 3px; border-radius: 3px; }

        .cart-item-badge { text-transform: uppercase; font-weight: 700; font-size: 0.7rem; letter-spacing: 0.05em; }
        .form-label-rojo { color: #dc3545; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; font-size: 0.8rem; margin-bottom: 4px; }

        #btn-generar { background-color: #111827; border-color: #111827; color: #ffffff; transition: all 0.2s ease; }
        #btn-generar:hover:not(:disabled) { background-color: #000000; border-color: #000000; transform: translateY(-1px); box-shadow: 0 6px 14px rgba(0, 0, 0, 0.25); }
        #btn-generar:disabled { background-color: #6c757d; border-color: #6c757d; color: #e5e7eb; opacity: 0.75; cursor: not-allowed; }

        .pagination-wrapper { width: 100%; overflow-x: auto; padding-bottom: 5px; flex-shrink: 0; }
        .pagination-wrapper::-webkit-scrollbar { height: 6px; }
        .pagination-wrapper::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
        .pagination { margin-bottom: 0; flex-wrap: nowrap; min-width: max-content; }
        .pagination .page-link { color: #1f2937; border: 1px solid #d1d5db; padding: 8px 16px; font-weight: 600; border-radius: 8px !important; margin: 0 4px; transition: 0.2s; background: #ffffff; cursor: pointer; }
        .pagination .page-link:hover { background: #1f2937; color: white; border-color: #1f2937; }
        .pagination .page-item.active .page-link { background: #1f2937; border-color: #1f2937; color: white; box-shadow: 0 4px 10px rgba(31, 41, 55, 0.35); }
        .pagination .page-item.disabled .page-link { color: #c0c4cc; background: #f8fafc; border-color: #e5e7eb; pointer-events: none; }
    </style>
</head>
<body>
    <div class="app-container">
        
        <aside class="sidebar d-none d-lg-block">
            <div class="sidebar-header">
                <div class="header-brand">
                    <img src="../../principal_colegio.png" alt="Logo Colegio Ciencias" class="logo-colegio">
                    <h5>I.E.P. CIENCIAS - TACNA</h5>
                </div>
                <p class="mb-0 mt-1">Administrador</p>
            </div>
            <nav class="nav flex-column">
                <a class="nav-link <?= $activePage == 'dashboard' ? 'active' : '' ?>" href="../dashboard.php"><i class="bi bi-house-door"></i> Panel</a>
                <a class="nav-link <?= $activePage == 'usuarios' ? 'active' : '' ?>" href="../usuarios/"><i class="bi bi-person-lock"></i> Usuarios</a>
                <a class="nav-link <?= $activePage == 'profesores' ? 'active' : '' ?>" href="../profesores/"><i class="bi bi-person-badge"></i> Profesores</a>
                <a class="nav-link <?= $activePage == 'estudiantes' ? 'active' : '' ?>" href="../estudiantes/"><i class="bi bi-people"></i> Estudiantes</a>
                <a class="nav-link <?= $activePage == 'materias' ? 'active' : '' ?>" href="../materias/"><i class="bi bi-journal-bookmark"></i> Materias</a>
                <a class="nav-link <?= $activePage == 'horarios' ? 'active' : '' ?>" href="../horarios/"><i class="bi bi-clock-history"></i> Horarios</a>
                <a class="nav-link" href="#asistencias-submenu" data-bs-toggle="collapse"><i class="bi bi-calendar-check"></i> Asistencias</a>
                <div class="collapse show" id="asistencias-submenu">
                    <a href="../asistencia_qr/index.php" class="nav-link ms-3 active"><i class="bi bi-person-vcard"></i> Carnets</a>
                    <a href="../asistencia_qr/escanear.php" class="nav-link ms-3"><i class="bi bi-upc-scan"></i> Escanear</a>
                    <a href="../asistencia_qr/ver.php" class="nav-link ms-3"><i class="bi bi-card-list"></i> Registros</a>
                </div>
                <a class="nav-link <?= $activePage == 'notas' ? 'active' : '' ?>" href="../notas/"><i class="bi bi-pencil-square"></i> Notas</a>
                <a class="nav-link <?= $activePage == 'boletas' ? 'active' : '' ?>" href="../boletas/"><i class="bi bi-file-earmark-text"></i> Libretas</a>
            </nav>
        </aside>

        <main class="content">
            
            <header class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <div>
                    <h2 class="text-danger mb-1 fw-bold"><i class="bi bi-person-vcard"></i> GENERADOR DE CARNETS</h2>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="../../login/logout.php" class="btn btn-danger d-none d-lg-inline-flex rounded-pill px-4">Cerrar sesión</a>
                    <a href="../../login/logout.php" class="btn btn-danger d-lg-none rounded-pill px-3 py-2 fw-bold text-white shadow-sm" style="font-size: 0.85rem;">
                        Cerrar sesión
                    </a>
                    <button class="btn btn-danger d-lg-none rounded-circle shadow-sm" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu" style="width: 42px; height: 42px;">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                </div>
            </header>

            <ul class="nav nav-tabs mb-3 flex-shrink-0">
                <li class="nav-item">
                    <a class="nav-link <?= $tipo == 'estudiante' ? 'active fw-bold text-danger' : 'text-secondary' ?>" href="?tipo=estudiante">
                        <i class="bi bi-people-fill me-1"></i> ESTUDIANTES
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tipo == 'profesor' ? 'active fw-bold text-danger' : 'text-secondary' ?>" href="?tipo=profesor">
                        <i class="bi bi-person-badge-fill me-1"></i> PROFESORES
                    </a>
                </li>
            </ul>

            <div class="row-fill">
                
                <div class="col-fill col-fill-left">
                    <div class="card">
                        <div class="card-body">
                            
                            <form id="form-filtros" class="row g-2 mb-3 align-items-end flex-shrink-0">
                                <input type="hidden" name="tipo" id="filtro-tipo" value="<?= htmlspecialchars($tipo) ?>">
                                <input type="hidden" name="pagina" id="filtro-pagina" value="<?= $pagina_inicial ?>">
                                
                                <div class="col-12 <?= $tipo == 'estudiante' ? 'col-md-3' : 'col-md-9' ?>">
                                    <label class="form-label form-label-rojo">Buscar</label>
                                    <input type="text" name="buscar" id="filtro-buscar" class="form-control" placeholder="Nombre o apellido..." value="<?= htmlspecialchars($buscar) ?>">
                                </div>
                                
                                <?php if ($tipo == 'estudiante'): ?>
                                <div class="col-6 col-md-3" id="div-grado">
                                    <label class="form-label form-label-rojo">Grado</label>
                                    <select name="grado" id="filtro-grado" class="form-select">
                                        <option value="">Todos</option>
                                        <?php mysqli_data_seek($res_grados, 0); while($g = mysqli_fetch_assoc($res_grados)): ?>
                                            <option value="<?= htmlspecialchars($g['grado']) ?>" <?= $filtro_grado == $g['grado'] ? 'selected' : '' ?>><?= htmlspecialchars($g['grado']) ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-6 col-md-3" id="div-paralelo">
                                    <label class="form-label form-label-rojo">Sección</label>
                                    <select name="paralelo" id="filtro-paralelo" class="form-select">
                                        <option value="">Todas</option>
                                        <?php mysqli_data_seek($res_paralelos, 0); while($p = mysqli_fetch_assoc($res_paralelos)): ?>
                                            <option value="<?= htmlspecialchars($p['paralelo']) ?>" <?= $filtro_paralelo == $p['paralelo'] ? 'selected' : '' ?>><?= htmlspecialchars($p['paralelo']) ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <?php endif; ?>
                                
                                <div class="col-12 col-md-3 mt-3 mt-md-0">
                                    <button type="submit" class="btn w-100 fw-bold" style="background-color: #111827; color: white; border-color: #111827;">
                                        <i class="bi bi-search"></i>
                                    </button>
                                </div>
                            </form>

                            <div id="contenedor-tabla">
                                <?php include 'index_tabla_carnets.php'; ?>
                            </div>

                            <div class="mt-3 flex-shrink-0 pagination-wrapper" id="paginacion-carnets" style="display: none;">
                                <nav aria-label="Paginación de carnets">
                                    <ul class="pagination justify-content-center mb-0" id="pagination-list">
                                    </ul>
                                </nav>
                            </div>

                        </div>
                    </div>
                </div>

                <div class="col-fill col-fill-right">
                    <div class="cart-panel">
                        <div class="card">
                            <div class="cart-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0 fw-bold"><i class="bi bi-ui-checks me-1"></i> CARNETS</h5>
                                <span class="badge bg-white text-danger fs-6 rounded-pill px-3 py-2" id="contador-seleccionados">0</span>
                            </div>
                            <div class="cart-body">
                                <ul class="list-group list-group-flush" id="lista-seleccionados">
                                    <li class="list-group-item text-muted text-center py-4 border-0" id="lista-vacia">No has seleccionado a nadie aún.</li>
                                </ul>
                                
                                <form action="imprimir_carnets.php" method="POST" target="_blank" id="form-generar-pdf" class="flex-shrink-0">
                                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="ids_estudiantes" id="input-ids-estudiantes" value="">
                                    <input type="hidden" name="ids_profesores"  id="input-ids-profesores"  value="">
                                    
                                    <button type="submit" class="btn w-100 py-2 fw-bold" id="btn-generar" disabled>
                                        <i class="bi bi-file-earmark-pdf me-2"></i> Generar PDF
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div class="offcanvas offcanvas-start d-lg-none" tabindex="-1" id="sidebarMenu">
        <div class="sidebar-header">
            <button type="button" class="btn-close btn-close-white position-absolute" style="top: 15px; right: 15px;" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
            <div class="header-brand">
                <img src="../../principal_colegio.png" alt="Logo Colegio Ciencias" class="logo-colegio">
                <h5>I.E.P. CIENCIAS - TACNA</h5>
            </div>
            <p class="mb-0 mt-1">Administrador</p>
        </div>
        <div class="offcanvas-body p-0">
            <nav class="nav flex-column">
                <a class="nav-link <?= $activePage == 'dashboard' ? 'active' : '' ?>" href="../dashboard.php"><i class="bi bi-house-door"></i> Panel</a>
                <a class="nav-link <?= $activePage == 'usuarios' ? 'active' : '' ?>" href="../usuarios/"><i class="bi bi-person-lock"></i> Usuarios</a>
                <a class="nav-link <?= $activePage == 'profesores' ? 'active' : '' ?>" href="../profesores/"><i class="bi bi-person-badge"></i> Profesores</a>
                <a class="nav-link <?= $activePage == 'estudiantes' ? 'active' : '' ?>" href="../estudiantes/"><i class="bi bi-people"></i> Estudiantes</a>
                <a class="nav-link <?= $activePage == 'materias' ? 'active' : '' ?>" href="../materias/"><i class="bi bi-journal-bookmark"></i> Materias</a>
                <a class="nav-link <?= $activePage == 'horarios' ? 'active' : '' ?>" href="../horarios/"><i class="bi bi-clock-history"></i> Horarios</a>
                
                <a class="nav-link" href="#asistencias-submenu-mobile" data-bs-toggle="collapse"><i class="bi bi-calendar-check"></i> Asistencias</a>
                <div class="collapse show" id="asistencias-submenu-mobile">
                    <a href="index.php" class="nav-link ms-3 active"><i class="bi bi-person-vcard"></i> Carnets</a>
                    <a href="escanear.php" class="nav-link ms-3"><i class="bi bi-upc-scan"></i> Escanear</a>
                    <a href="ver.php" class="nav-link ms-3"><i class="bi bi-card-list"></i> Asistencia</a>
                </div>
                
                <a class="nav-link <?= $activePage == 'notas' ? 'active' : '' ?>" href="../notas/"><i class="bi bi-pencil-square"></i> Notas</a>
                <a class="nav-link <?= $activePage == 'boletas' ? 'active' : '' ?>" href="../boletas/"><i class="bi bi-file-earmark-text"></i> Libretas</a>
            </nav>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const CSRF_TOKEN = <?= json_encode($csrf_token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        const seleccionados = new Map();

        const listaUI          = document.getElementById('lista-seleccionados');
        const contadorUI       = document.getElementById('contador-seleccionados');
        const btnGenerar       = document.getElementById('btn-generar');
        const inputEstudiantes = document.getElementById('input-ids-estudiantes');
        const inputProfesores  = document.getElementById('input-ids-profesores');
        const contenedorTabla  = document.getElementById('contenedor-tabla');
        const formFiltros      = document.getElementById('form-filtros');
        const inputPagina      = document.getElementById('filtro-pagina');
        const paginadorWrap    = document.getElementById('paginacion-carnets');
        const paginadorList    = document.getElementById('pagination-list');

        let paginaActual = <?= (int)$pagina_inicial ?>;

        function toggleSeleccion(key, id, nombre, tipo) {
            if (seleccionados.has(key)) {
                seleccionados.delete(key);
            } else {
                seleccionados.set(key, {
                    id: parseInt(id, 10),
                    nombre: nombre,
                    tipo: tipo
                });
            }
            actualizarUI();
        }

        window.removerSeleccion = function (key) {
            if (seleccionados.has(key)) {
                seleccionados.delete(key);
                actualizarUI();
            }
        };

        function actualizarUI() {
            document.querySelectorAll('.selectable-row').forEach(row => {
                const key = row.dataset.key;
                const check = row.querySelector('.check-persona');
                if (seleccionados.has(key)) {
                    row.classList.add('selected');
                    if (check) check.checked = true;
                } else {
                    row.classList.remove('selected');
                    if (check) check.checked = false;
                }
            });

            listaUI.innerHTML = '';
            if (seleccionados.size === 0) {
                listaUI.innerHTML = '<li class="list-group-item text-muted text-center py-4 border-0">No has seleccionado a nadie aún.</li>';
            } else {
                seleccionados.forEach((data, key) => {
                    const li = document.createElement('li');
                    li.className = 'list-group-item d-flex justify-content-between align-items-center border-0 px-0';

                    const colorBadge = data.tipo === 'estudiante' ? 'bg-danger' : 'bg-dark';

                    li.innerHTML = `
                        <div>
                            <span class="badge ${colorBadge} cart-item-badge mb-1">${data.tipo}</span><br>
                            <span class="fw-medium">${data.nombre}</span>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-danger border-0" onclick="removerSeleccion('${key}')">
                            <i class="bi bi-trash-fill"></i>
                        </button>
                    `;
                    listaUI.appendChild(li);
                });
            }

            contadorUI.innerText = seleccionados.size;
            btnGenerar.disabled = seleccionados.size === 0;

            const arrEst = [];
            const arrProf = [];
            seleccionados.forEach(data => {
                if (data.tipo === 'estudiante') arrEst.push(data.id);
                else arrProf.push(data.id);
            });
            inputEstudiantes.value = arrEst.join(',');
            inputProfesores.value  = arrProf.join(',');
        }

        function cargarPagina(pagina) {
            const formData = new FormData(formFiltros);
            formData.set('pagina', pagina);

            const params = new URLSearchParams(formData).toString();
            contenedorTabla.style.opacity = '0.5';

            fetch('index_tabla_carnets.php?' + params)
                .then(res => {
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    return res.text();
                })
                .then(html => {
                    contenedorTabla.innerHTML = html;
                    contenedorTabla.style.opacity = '1';

                    const meta = contenedorTabla.querySelector('#tabla-meta');
                    
                    if (meta) {
                        const total = parseInt(meta.dataset.total, 10);
                        const pagActual = parseInt(meta.dataset.pagina, 10);
                        const totalHojas = parseInt(meta.dataset.totalHojas, 10);
                        
                        inputPagina.value = pagActual;
                        paginaActual = pagActual;

                        if (total > 0) {
                            renderPaginacion(pagActual, totalHojas);
                        } else {
                            paginadorWrap.style.display = 'none';
                        }
                    }

                    actualizarUI();
                })
                .catch(err => {
                    console.error(err);
                    contenedorTabla.style.opacity = '1';
                    contenedorTabla.innerHTML = '<div class="alert alert-danger mb-0">Error al cargar la tabla. Intenta de nuevo.</div>';
                });
        }

        function renderPaginacion(pagActual, totalHojas) {
            if (totalHojas <= 1) {
                paginadorWrap.style.display = 'none';
                return;
            }
            
            paginadorWrap.style.display = 'block';
            paginadorList.innerHTML = '';

            const liPrev = document.createElement('li');
            liPrev.className = `page-item ${pagActual <= 1 ? 'disabled' : ''}`;
            liPrev.innerHTML = `<a class="page-link" href="javascript:void(0)" onclick="if(${pagActual} > 1) cargarPagina(${pagActual - 1})"><i class="bi bi-chevron-left"></i></a>`;
            paginadorList.appendChild(liPrev);

            for (let i = 1; i <= totalHojas; i++) {
                const li = document.createElement('li');
                li.className = `page-item ${pagActual === i ? 'active' : ''}`;
                li.innerHTML = `<a class="page-link" href="javascript:void(0)" onclick="cargarPagina(${i})">${i}</a>`;
                paginadorList.appendChild(li);
            }

            const liNext = document.createElement('li');
            liNext.className = `page-item ${pagActual >= totalHojas ? 'disabled' : ''}`;
            liNext.innerHTML = `<a class="page-link" href="javascript:void(0)" onclick="if(${pagActual} < ${totalHojas}) cargarPagina(${pagActual + 1})"><i class="bi bi-chevron-right"></i></a>`;
            paginadorList.appendChild(liNext);
        }

        contenedorTabla.addEventListener('click', function (e) {
            const row = e.target.closest('.selectable-row');
            if (!row) return;
            if (e.target.type === 'checkbox') return;

            toggleSeleccion(
                row.dataset.key,
                row.dataset.id,
                row.dataset.nombre,
                row.dataset.tipo
            );
        });

        contenedorTabla.addEventListener('change', function (e) {
            if (e.target.id === 'select-all') {
                const isChecked = e.target.checked;
                document.querySelectorAll('.selectable-row').forEach(row => {
                    const key = row.dataset.key;
                    if (isChecked && !seleccionados.has(key)) {
                        seleccionados.set(key, {
                            id: parseInt(row.dataset.id, 10),
                            nombre: row.dataset.nombre,
                            tipo: row.dataset.tipo
                        });
                    } else if (!isChecked && seleccionados.has(key)) {
                        seleccionados.delete(key);
                    }
                });
                actualizarUI();
                return;
            }

            if (e.target.classList.contains('check-persona')) {
                const row = e.target.closest('.selectable-row');
                if (!row) return;
                toggleSeleccion(
                    row.dataset.key,
                    row.dataset.id,
                    row.dataset.nombre,
                    row.dataset.tipo
                );
            }
        });

        formFiltros.addEventListener('submit', function (e) {
            e.preventDefault();
            inputPagina.value = 1;
            cargarPagina(1);
        });

        document.addEventListener('DOMContentLoaded', () => {
            const meta = contenedorTabla.querySelector('#tabla-meta');
            if (meta) {
                const pagActual = parseInt(meta.dataset.pagina, 10) || 1;
                const totalHojas = parseInt(meta.dataset.totalHojas, 10) || 1;
                paginaActual = pagActual;
                if (totalHojas > 1) {
                    renderPaginacion(pagActual, totalHojas);
                }
            }
            actualizarUI();
        });
    </script>
</body>
</html>