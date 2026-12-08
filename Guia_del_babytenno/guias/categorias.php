<?php
// =======================================================
// ARCHIVO: guias/categorias.php
// FUNCIÓN: CRUD completo de categorías del catálogo.
// PERMISOS: Solo 'lotus' y 'cefalon'.
// =======================================================

// 1. Control de acceso ANTES de enviar cualquier HTML
require_once '../config/auth.php';
requerir_rol(['lotus', 'cefalon']);

// -------------------------------------------------------
// 2. PROCESAMIENTO DE FORMULARIOS (POST: crear, editar, eliminar)
// -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    // --- ACCIÓN A: CREAR NUEVA CATEGORÍA ---
    if ($accion === 'crear') {
        $nombre      = trim($_POST['nombre'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');

        // Validación de campos vacíos
        if ($nombre === '' || $descripcion === '') {
            header('Location: ' . BASE_URL . 'error.php?codigo=campos_vacios&volver=guias/categorias.php');
            exit;
        }

        // Comprobar que no exista otra categoría con el mismo nombre (UNIQUE)
        $stmt_dup = mysqli_prepare($conexion, "SELECT id FROM categorias WHERE nombre = ?");
        if (!$stmt_dup) {
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/categorias.php');
            exit;
        }
        mysqli_stmt_bind_param($stmt_dup, 's', $nombre);
        mysqli_stmt_execute($stmt_dup);
        mysqli_stmt_store_result($stmt_dup);

        if (mysqli_stmt_num_rows($stmt_dup) > 0) {
            mysqli_stmt_close($stmt_dup);
            header('Location: ' . BASE_URL . 'error.php?codigo=categoria_duplicada&volver=guias/categorias.php');
            exit;
        }
        mysqli_stmt_close($stmt_dup);

        // Insertar la nueva categoría
        $stmt_ins = mysqli_prepare($conexion, "INSERT INTO categorias (nombre, descripcion) VALUES (?, ?)");
        if (!$stmt_ins) {
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/categorias.php');
            exit;
        }
        mysqli_stmt_bind_param($stmt_ins, 'ss', $nombre, $descripcion);

        if (mysqli_stmt_execute($stmt_ins)) {
            mysqli_stmt_close($stmt_ins);
            header('Location: ' . BASE_URL . 'guias/categorias.php?msg=creada');
            exit;
        } else {
            mysqli_stmt_close($stmt_ins);
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/categorias.php');
            exit;
        }
    }

    // --- ACCIÓN B: EDITAR CATEGORÍA EXISTENTE ---
    elseif ($accion === 'editar') {
        $id          = (int) ($_POST['id'] ?? 0);
        $nombre      = trim($_POST['nombre'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');

        if ($id <= 0) {
            header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/categorias.php');
            exit;
        }

        if ($nombre === '' || $descripcion === '') {
            header('Location: ' . BASE_URL . 'error.php?codigo=campos_vacios&volver=guias/categorias.php');
            exit;
        }

        // Verificar que la categoría que se intenta editar existe
        $stmt_ex = mysqli_prepare($conexion, "SELECT id FROM categorias WHERE id = ?");
        mysqli_stmt_bind_param($stmt_ex, 'i', $id);
        mysqli_stmt_execute($stmt_ex);
        mysqli_stmt_store_result($stmt_ex);

        if (mysqli_stmt_num_rows($stmt_ex) === 0) {
            mysqli_stmt_close($stmt_ex);
            header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/categorias.php');
            exit;
        }
        mysqli_stmt_close($stmt_ex);

        // Comprobar duplicado excluyendo la propia categoría (id != ?)
        $stmt_dup = mysqli_prepare($conexion, "SELECT id FROM categorias WHERE nombre = ? AND id != ?");
        mysqli_stmt_bind_param($stmt_dup, 'si', $nombre, $id);
        mysqli_stmt_execute($stmt_dup);
        mysqli_stmt_store_result($stmt_dup);

        if (mysqli_stmt_num_rows($stmt_dup) > 0) {
            mysqli_stmt_close($stmt_dup);
            header('Location: ' . BASE_URL . 'error.php?codigo=categoria_duplicada&volver=guias/categorias.php');
            exit;
        }
        mysqli_stmt_close($stmt_dup);

        // Actualizar el registro
        $stmt_upd = mysqli_prepare($conexion, "UPDATE categorias SET nombre = ?, descripcion = ? WHERE id = ?");
        if (!$stmt_upd) {
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/categorias.php');
            exit;
        }
        mysqli_stmt_bind_param($stmt_upd, 'ssi', $nombre, $descripcion, $id);

        if (mysqli_stmt_execute($stmt_upd)) {
            mysqli_stmt_close($stmt_upd);
            header('Location: ' . BASE_URL . 'guias/categorias.php?msg=editada');
            exit;
        } else {
            mysqli_stmt_close($stmt_upd);
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/categorias.php');
            exit;
        }
    }

    // --- ACCIÓN C: ELIMINAR CATEGORÍA (PROTEGIENDO INTEGRIDAD RELACIONAL) ---
    elseif ($accion === 'eliminar') {
        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/categorias.php');
            exit;
        }

        // 1. Verificar que la categoría existe
        $stmt_ex = mysqli_prepare($conexion, "SELECT id FROM categorias WHERE id = ?");
        mysqli_stmt_bind_param($stmt_ex, 'i', $id);
        mysqli_stmt_execute($stmt_ex);
        mysqli_stmt_store_result($stmt_ex);

        if (mysqli_stmt_num_rows($stmt_ex) === 0) {
            mysqli_stmt_close($stmt_ex);
            header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/categorias.php');
            exit;
        }
        mysqli_stmt_close($stmt_ex);

        // 2. Comprobar si todavía tiene guías asociadas (respaldo de ON DELETE RESTRICT)
        $stmt_cnt = mysqli_prepare($conexion, "SELECT COUNT(*) AS total FROM guias WHERE id_categoria = ?");
        mysqli_stmt_bind_param($stmt_cnt, 'i', $id);
        mysqli_stmt_execute($stmt_cnt);
        $res_cnt = mysqli_stmt_get_result($stmt_cnt);
        $fila_cnt = mysqli_fetch_assoc($res_cnt);
        mysqli_stmt_close($stmt_cnt);

        if ((int) ($fila_cnt['total'] ?? 0) > 0) {
            header('Location: ' . BASE_URL . 'error.php?codigo=categoria_con_guias&volver=guias/categorias.php');
            exit;
        }

        // 3. Sin guías vinculadas: procedemos al borrado seguro
        $stmt_del = mysqli_prepare($conexion, "DELETE FROM categorias WHERE id = ?");
        if (!$stmt_del) {
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/categorias.php');
            exit;
        }
        mysqli_stmt_bind_param($stmt_del, 'i', $id);

        if (mysqli_stmt_execute($stmt_del)) {
            mysqli_stmt_close($stmt_del);
            header('Location: ' . BASE_URL . 'guias/categorias.php?msg=eliminada');
            exit;
        } else {
            mysqli_stmt_close($stmt_del);
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/categorias.php');
            exit;
        }
    }

    // Si llega una acción desconocida por POST
    else {
        header('Location: ' . BASE_URL . 'error.php?codigo=metodo_invalido&volver=guias/categorias.php');
        exit;
    }
}

// -------------------------------------------------------
// 3. PREPARACIÓN DE ESTADOS POR GET (editar / confirmar borrado)
// -------------------------------------------------------

// A) Modo edición: cargamos los datos de la categoría solicitada
$categoria_editar = null;
if (isset($_GET['editar'])) {
    $id_editar = (int) $_GET['editar'];
    if ($id_editar <= 0) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/categorias.php');
        exit;
    }

    $stmt_ed = mysqli_prepare($conexion, "SELECT id, nombre, descripcion FROM categorias WHERE id = ?");
    mysqli_stmt_bind_param($stmt_ed, 'i', $id_editar);
    mysqli_stmt_execute($stmt_ed);
    $res_ed = mysqli_stmt_get_result($stmt_ed);
    $categotcria_editar = mysqli_fetch_assoc($res_ed);
    mysqli_stmt_close($stmt_ed);

    if (!$categoria_editar) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/categorias.php');
        exit;
    }
}

// B) Modo confirmación de borrado en PHP puro (sin confirm() de JavaScript)
$categoria_eliminar = null;
if (isset($_GET['confirmar_eliminar'])) {
    $id_eliminar = (int) $_GET['confirmar_eliminar'];
    if ($id_eliminar <= 0) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/categorias.php');
        exit;
    }

    $sql_elim = "SELECT c.id, c.nombre, c.descripcion, COUNT(g.id) AS total_guias
                 FROM categorias c
                 LEFT JOIN guias g ON c.id = g.id_categoria
                 WHERE c.id = ?
                 GROUP BY c.id, c.nombre, c.descripcion";
    $stmt_el = mysqli_prepare($conexion, $sql_elim);
    mysqli_stmt_bind_param($stmt_el, 'i', $id_eliminar);
    mysqli_stmt_execute($stmt_el);
    $res_el = mysqli_stmt_get_result($stmt_el);
    $categoria_eliminar = mysqli_fetch_assoc($res_el);
    mysqli_stmt_close($stmt_el);

    if (!$categoria_eliminar) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/categorias.php');
        exit;
    }

    // Si tiene guías asociadas, bloqueamos ya desde el primer paso
    if ((int) $categoria_eliminar['total_guias'] > 0) {
        header('Location: ' . BASE_URL . 'error.php?codigo=categoria_con_guias&volver=guias/categorias.php');
        exit;
    }
}

// C) Mensajes de confirmación tras redirección (patrón Post-Redirect-Get)
$mensajes_ok = [
    'creada'    => 'Categoría creada correctamente.',
    'editada'   => 'Categoría actualizada correctamente.',
    'eliminada' => 'Categoría eliminada del catálogo.'
];
$aviso_exito = $mensajes_ok[$_GET['msg'] ?? ''] ?? '';

// -------------------------------------------------------
// 4. LISTADO GENERAL DE CATEGORÍAS CON CONTEO DE GUÍAS
// -------------------------------------------------------
$categorias = [];
$sql_lista = "SELECT c.id, c.nombre, c.descripcion, COUNT(g.id) AS total_guias
              FROM categorias c
              LEFT JOIN guias g ON c.id = g.id_categoria
              GROUP BY c.id, c.nombre, c.descripcion
              ORDER BY c.nombre ASC";
$res_lista = mysqli_query($conexion, $sql_lista);

if ($res_lista) {
    while ($fila = mysqli_fetch_assoc($res_lista)) {
        $categorias[] = $fila;
    }
}

// 5. Cargamos la cabecera dinámica
$titulo_pagina = 'Gestión de Categorías';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Gestión de Categorías</h2>
        <p class="subtitulo-modulo">Organiza las temáticas del catálogo de guías. Las categorías con guías activas están protegidas contra borrado.</p>
    </div>
    <div class="acciones-modulo">
        <a href="<?php echo BASE_URL; ?>guias/listar.php" class="btn-secundario">Ver Guías</a>
        <a href="<?php echo BASE_URL; ?>acces.php" class="btn-secundario">Volver al Panel</a>
    </div>
</section>

<?php if ($aviso_exito !== ''): ?>
    <div class="aviso-exito">
        <?php echo htmlspecialchars($aviso_exito); ?>
    </div>
<?php endif; ?>

<?php if ($categoria_eliminar): ?>
<!-- CAJA DE CONFIRMACIÓN DE BORRADO EN PHP PURO -->
<section class="caja-confirmacion">
    <h3>Confirmar eliminación de categoría</h3>
    <p>
        ¿Seguro que deseas eliminar permanentemente la categoría
        <strong><?php echo htmlspecialchars($categoria_eliminar['nombre']); ?></strong>?
        Esta acción no se puede deshacer.
    </p>
    <form action="<?php echo BASE_URL; ?>guias/categorias.php" method="POST" class="acciones-confirmacion">
        <input type="hidden" name="accion" value="eliminar">
        <input type="hidden" name="id" value="<?php echo (int) $categoria_eliminar['id']; ?>">
        <button type="submit" class="btn-peligro">Sí, eliminar categoría</button>
        <a href="<?php echo BASE_URL; ?>guias/categorias.php" class="btn-secundario">Cancelar</a>
    </form>
</section>
<?php endif; ?>

<!-- FORMULARIO DINÁMICO: CREAR O EDITAR CATEGORÍA -->
<section class="caja-formulario-amplia">
    <h3><?php echo $categoria_editar ? 'Editar categoría' : 'Nueva categoría'; ?></h3>

    <form action="<?php echo BASE_URL; ?>guias/categorias.php" method="POST">
        <input type="hidden" name="accion" value="<?php echo $categoria_editar ? 'editar' : 'crear'; ?>">

        <?php if ($categoria_editar): ?>
            <input type="hidden" name="id" value="<?php echo (int) $categoria_editar['id']; ?>">
        <?php endif; ?>

        <div class="campo-form">
            <label for="nombre">Nombre de la categoría (máx. 60 caracteres):</label>
            <input
                type="text"
                id="nombre"
                name="nombre"
                maxlength="60"
                required
                placeholder="Ej: Misiones y Reliquias"
                value="<?php echo htmlspecialchars($categoria_editar['nombre'] ?? ''); ?>"
            >
        </div>

        <div class="campo-form">
            <label for="descripcion">Descripción breve (máx. 255 caracteres):</label>
            <textarea
                id="descripcion"
                name="descripcion"
                rows="3"
                maxlength="255"
                required
                placeholder="Explica qué tipo de guías agrupa esta categoría..."
            ><?php echo htmlspecialchars($categoria_editar['descripcion'] ?? ''); ?></textarea>
        </div>

        <div class="acciones-form">
            <button type="submit" class="btn-primario">
                <?php echo $categoria_editar ? 'Guardar cambios' : 'Crear categoría'; ?>
            </button>

            <?php if ($categoria_editar): ?>
                <a href="<?php echo BASE_URL; ?>guias/categorias.php" class="btn-secundario">Cancelar edición</a>
            <?php endif; ?>
        </div>
    </form>
</section>

<!-- TABLA DE CATEGORÍAS EXISTENTES -->
<section class="bloque-tabla">
    <h3>Categorías registradas (<?php echo count($categorias); ?>)</h3>

    <?php if (empty($categorias)): ?>
        <p class="estado-vacio">Todavía no hay categorías registradas en la base de datos.</p>
    <?php else: ?>
        <div class="tabla-responsive">
            <table class="tabla-datos">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Descripción</th>
                        <th>Guías asociadas</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categorias as $cat): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($cat['nombre']); ?></strong></td>
                            <td><?php echo htmlspecialchars($cat['descripcion']); ?></td>
                            <td>
                                <span class="badge-contador">
                                    <?php echo (int) $cat['total_guias']; ?>
                                </span>
                            </td>
                            <td class="celda-acciones">
                                <a href="<?php echo BASE_URL; ?>guias/categorias.php?editar=<?php echo (int) $cat['id']; ?>" class="btn-tabla">
                                    Editar
                                </a>
                                <a href="<?php echo BASE_URL; ?>guias/categorias.php?confirmar_eliminar=<?php echo (int) $cat['id']; ?>" class="btn-tabla btn-tabla-peligro">
                                    Eliminar
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>