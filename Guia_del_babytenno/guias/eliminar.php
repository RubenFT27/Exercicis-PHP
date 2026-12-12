<?php
// =======================================================
// ARCHIVO: guias/eliminar.php
// FUNCIÓN: Confirmación en PHP puro y borrado definitivo de una guía
//          (registro en BD + portada + galería física en uploads/).
// PERMISOS: Solo 'lotus' y 'cefalon'.
// =======================================================

// 1. Control de acceso ANTES de enviar cualquier HTML
require_once '../config/auth.php';
requerir_rol(['lotus', 'cefalon']);

// -------------------------------------------------------
// 2. PROCESAMIENTO DEL BORRADO DEFINITIVO (POST)
// -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_guia = (int) ($_POST['id'] ?? 0);

    if ($id_guia <= 0) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
        exit;
    }

    // A) Recuperamos la guía para verificar que existe y conocer su portada
    $stmt_buscar = mysqli_prepare($conexion, "SELECT id, imagen_url FROM guias WHERE id = ?");
    if (!$stmt_buscar) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/listar.php');
        exit;
    }

    mysqli_stmt_bind_param($stmt_buscar, 'i', $id_guia);
    mysqli_stmt_execute($stmt_buscar);
    $res_buscar  = mysqli_stmt_get_result($stmt_buscar);
    $guia_borrar = mysqli_fetch_assoc($res_buscar);
    mysqli_stmt_close($stmt_buscar);

    if (!$guia_borrar) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
        exit;
    }

    // B) Recogemos las rutas de la galería ANTES del DELETE
    //    (al borrar la guía, ON DELETE CASCADE eliminará estas filas en MySQL)
    $rutas_galeria = [];
    $stmt_gal = mysqli_prepare($conexion, "SELECT ruta_imagen FROM guias_imagenes WHERE id_guia = ?");
    if ($stmt_gal) {
        mysqli_stmt_bind_param($stmt_gal, 'i', $id_guia);
        mysqli_stmt_execute($stmt_gal);
        $res_gal = mysqli_stmt_get_result($stmt_gal);
        while ($fila_gal = mysqli_fetch_assoc($res_gal)) {
            if (!empty($fila_gal['ruta_imagen'])) {
                $rutas_galeria[] = $fila_gal['ruta_imagen'];
            }
        }
        mysqli_stmt_close($stmt_gal);
    }

    // C) Limpiamos primero posibles valoraciones vinculadas a esta guía
    $stmt_val = mysqli_prepare($conexion, "DELETE FROM valoraciones WHERE id_guia = ?");
    if ($stmt_val) {
        mysqli_stmt_bind_param($stmt_val, 'i', $id_guia);
        mysqli_stmt_execute($stmt_val);
        mysqli_stmt_close($stmt_val);
    }

    // D) Eliminamos la guía de la tabla principal (borra guias_imagenes en cascada)
    $stmt_del = mysqli_prepare($conexion, "DELETE FROM guias WHERE id = ?");
    if (!$stmt_del) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/listar.php');
        exit;
    }

    mysqli_stmt_bind_param($stmt_del, 'i', $id_guia);

    if (mysqli_stmt_execute($stmt_del)) {
        mysqli_stmt_close($stmt_del);

        // E) Si el DELETE en MySQL tuvo éxito, borramos la portada del disco
        $imagen_url = $guia_borrar['imagen_url'] ?? '';
        if (
            strpos($imagen_url, 'uploads/') === 0 &&
            $imagen_url !== 'uploads/default_guide.jpg'
        ) {
            $ruta_fisica = dirname(__DIR__) . '/' . $imagen_url;
            if (file_exists($ruta_fisica)) {
                unlink($ruta_fisica);
            }
        }

        // F) Borramos del disco todas las capturas adicionales de la galería
        foreach ($rutas_galeria as $ruta_foto) {
            if (strpos($ruta_foto, 'uploads/') === 0) {
                $ruta_fisica_foto = dirname(__DIR__) . '/' . $ruta_foto;
                if (file_exists($ruta_fisica_foto)) {
                    unlink($ruta_fisica_foto);
                }
            }
        }

        // Redirigimos al catálogo con mensaje de confirmación (patrón PRG)
        header('Location: ' . BASE_URL . 'guias/listar.php?msg=eliminada');
        exit;
    } else {
        mysqli_stmt_close($stmt_del);
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/listar.php');
        exit;
    }
}

// -------------------------------------------------------
// 3. PANTALLA DE CONFIRMACIÓN PREVIA (GET)
// -------------------------------------------------------
$id_guia = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id_guia <= 0) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
    exit;
}

// Cargamos los datos visibles de la guía y cuántas imágenes tiene en su galería
$sql = "SELECT g.id, g.titulo, g.resumen, g.imagen_url, g.dificultad, g.fecha_publicacion,
               c.nombre AS nombre_categoria,
               u.nombre AS nombre_autor,
               (SELECT COUNT(*) FROM guias_imagenes gi WHERE gi.id_guia = g.id) AS total_galeria
        FROM guias g
        INNER JOIN categorias c ON g.id_categoria = c.id
        INNER JOIN usuarios u ON g.id_autor = u.id
        WHERE g.id = ?";

$stmt = mysqli_prepare($conexion, $sql);
if (!$stmt) {
    header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/listar.php');
    exit;
}

mysqli_stmt_bind_param($stmt, 'i', $id_guia);
mysqli_stmt_execute($stmt);
$res  = mysqli_stmt_get_result($stmt);
$guia = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (!$guia) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
    exit;
}

// Comprobamos si existe la imagen física para mostrarla en el resumen
$ruta_img    = !empty($guia['imagen_url']) ? $guia['imagen_url'] : 'assets/img/default_guide.jpg';
$ruta_fisica = dirname(__DIR__) . '/' . $ruta_img;
$tiene_img   = file_exists($ruta_fisica);

$clase_dif = 'dif-' . strtolower($guia['dificultad']);
$fecha_fmt = date('d/m/Y', strtotime($guia['fecha_publicacion']));

// 4. Cargamos la cabecera dinámica
$titulo_pagina = 'Eliminar Guía';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Eliminar Guía</h2>
        <p class="subtitulo-modulo">Revisa los datos antes de confirmar el borrado definitivo.</p>
    </div>
    <div class="acciones-modulo">
        <a href="<?php echo BASE_URL; ?>guias/ver.php?id=<?php echo (int) $guia['id']; ?>" class="btn-secundario">Ver Guía</a>
        <a href="<?php echo BASE_URL; ?>guias/listar.php" class="btn-secundario">Volver al Catálogo</a>
    </div>
</section>

<!-- CAJA DE CONFIRMACIÓN EN PHP PURO (SIN JAVASCRIPT) -->
<section class="caja-confirmacion">
    <h3>¿Estás seguro de que quieres eliminar esta guía?</h3>
    <p>
        Esta acción eliminará permanentemente la guía del catálogo, sus valoraciones asociadas,
        su portada y todas las imágenes de su galería del servidor. <strong>No se puede deshacer.</strong>
    </p>

    <div class="resumen-confirmacion">
        <div class="tarjeta-guia-meta">
            <span class="badge-categoria">
                <?php echo htmlspecialchars($guia['nombre_categoria']); ?>
            </span>
            <span class="badge-dificultad <?php echo htmlspecialchars($clase_dif); ?>">
                <?php echo htmlspecialchars($guia['dificultad']); ?>
            </span>
        </div>

        <h4><?php echo htmlspecialchars($guia['titulo']); ?></h4>
        <p><?php echo htmlspecialchars($guia['resumen']); ?></p>
        <p class="tarjeta-guia-autor">
            Autor: <strong><?php echo htmlspecialchars($guia['nombre_autor']); ?></strong>
            &middot; Publicada el <?php echo $fecha_fmt; ?>
            &middot; Fotos en galería: <strong><?php echo (int) $guia['total_galeria']; ?></strong>
        </p>

        <?php if ($tiene_img): ?>
            <div class="vista-previa-imagen">
                <img
                    src="<?php echo BASE_URL . htmlspecialchars($ruta_img); ?>"
                    alt="Portada de <?php echo htmlspecialchars($guia['titulo']); ?>"
                >
            </div>
        <?php endif; ?>
    </div>

    <form action="<?php echo BASE_URL; ?>guias/eliminar.php" method="POST" class="acciones-confirmacion">
        <input type="hidden" name="id" value="<?php echo (int) $guia['id']; ?>">
        <button type="submit" class="btn-peligro">Sí, eliminar guía definitivamente</button>
        <a href="<?php echo BASE_URL; ?>guias/ver.php?id=<?php echo (int) $guia['id']; ?>" class="btn-secundario">
            Cancelar
        </a>
    </form>
</section>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>