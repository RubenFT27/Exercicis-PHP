<?php
// =======================================================
// ARCHIVO: guias/listar.php
// FUNCIÓN: Catálogo paginado de guías en PHP puro.
// PERMISOS: Todos los roles logueados (acciones extra para lotus/cefalon).
// =======================================================

// 1. Control de acceso ANTES de enviar cualquier HTML
require_once '../config/auth.php';
requerir_login();

// Comprobamos si el usuario conectado puede gestionar contenido
$es_moderador = tiene_rol(['lotus', 'cefalon']);

// -------------------------------------------------------
// 2. CONFIGURACIÓN DE LA PAGINACIÓN EN PHP PURO
// -------------------------------------------------------
// Número de guías que se muestran por página (fácil de ajustar para pruebas)
$por_pagina = 10;

// Contamos el total de guías registradas para calcular cuántas páginas existen
$total_guias = 0;
$res_total = mysqli_query($conexion, "SELECT COUNT(*) AS total FROM guias");
if ($res_total) {
    $fila_total  = mysqli_fetch_assoc($res_total);
    $total_guias = (int) ($fila_total['total'] ?? 0);
}

// Al menos siempre habrá 1 página aunque la tabla esté vacía
$total_paginas = max(1, (int) ceil($total_guias / $por_pagina));

// Recogemos y saneamos el número de página desde la URL (?pagina=X)
$pagina_actual = isset($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
if ($pagina_actual < 1) {
    $pagina_actual = 1;
} elseif ($pagina_actual > $total_paginas) {
    $pagina_actual = $total_paginas;
}

// Calculamos cuántos registros saltar en MySQL según la página activa
$offset = ($pagina_actual - 1) * $por_pagina;

// -------------------------------------------------------
// 3. CONSULTA PRINCIPAL DEL CATÁLOGO (JOIN + LIMIT/OFFSET)
// -------------------------------------------------------
// Unimos guias con categorias y usuarios para mostrar el nombre de categoría y autor
$guias = [];
$sql_guias = "SELECT g.id, g.titulo, g.resumen, g.imagen_url, g.dificultad, g.fecha_publicacion,
                     c.nombre AS nombre_categoria,
                     u.nombre AS nombre_autor
              FROM guias g
              INNER JOIN categorias c ON g.id_categoria = c.id
              INNER JOIN usuarios u ON g.id_autor = u.id
              ORDER BY g.fecha_publicacion DESC, g.id DESC
              LIMIT ? OFFSET ?";

$stmt_guias = mysqli_prepare($conexion, $sql_guias);
if ($stmt_guias) {
    mysqli_stmt_bind_param($stmt_guias, 'ii', $por_pagina, $offset);
    mysqli_stmt_execute($stmt_guias);
    $res_guias = mysqli_stmt_get_result($stmt_guias);

    while ($fila = mysqli_fetch_assoc($res_guias)) {
        $guias[] = $fila;
    }
    mysqli_stmt_close($stmt_guias);
}

// Mensajes de confirmación tras redirecciones (eliminar, etc.)
$mensajes_ok = [
    'eliminada' => 'La guía se ha eliminado correctamente del catálogo.'
];
$aviso_exito = $mensajes_ok[$_GET['msg'] ?? ''] ?? '';

// 4. Cargamos la cabecera dinámica
$titulo_pagina = 'Catálogo de Guías';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Catálogo de Guías</h2>
        <p class="subtitulo-modulo">
            Mostrando <?php echo count($guias); ?> de <?php echo $total_guias; ?> guías disponibles
            (página <?php echo $pagina_actual; ?> de <?php echo $total_paginas; ?>).
        </p>
    </div>
    <div class="acciones-modulo">
        <?php if ($es_moderador): ?>
            <a href="<?php echo BASE_URL; ?>guias/crear.php" class="btn-primario">Publicar Guía</a>
            <a href="<?php echo BASE_URL; ?>guias/categorias.php" class="btn-secundario">Categorías</a>
        <?php endif; ?>
        <a href="<?php echo BASE_URL; ?>acces.php" class="btn-secundario">Volver al Panel</a>
    </div>
</section>

<?php if ($aviso_exito !== ''): ?>
    <div class="aviso-exito">
        <?php echo htmlspecialchars($aviso_exito); ?>
    </div>
<?php endif; ?>

<!-- ESPACIO RESERVADO FASE 7: Barra de búsqueda, filtros múltiples y selector de ordenación -->

<?php if (empty($guias)): ?>
    <section class="estado-vacio">
        <p>Todavía no hay guías publicadas en el catálogo.</p>
        <?php if ($es_moderador): ?>
            <a href="<?php echo BASE_URL; ?>guias/crear.php" class="btn-primario">Crear la primera guía</a>
        <?php endif; ?>
    </section>
<?php else: ?>
    <!-- LISTADO DE GUÍAS EN TARJETAS -->
    <section class="grid-guias">
        <?php foreach ($guias as $guia): ?>
            <?php
            // Comprobamos si la imagen existe físicamente en el disco para evitar iconos rotos
            $ruta_img = !empty($guia['imagen_url']) ? $guia['imagen_url'] : 'assets/img/default_guide.jpg';
            $ruta_fisica = dirname(__DIR__) . '/' . $ruta_img;

            if (!file_exists($ruta_fisica)) {
                $ruta_img = 'assets/img/default_guide.jpg';
                $ruta_fisica = dirname(__DIR__) . '/' . $ruta_img;
            }
            $tiene_imagen_real = file_exists($ruta_fisica);

            // Clase CSS según dificultad (principiante, intermedio, avanzado)
            $clase_dif = 'dif-' . strtolower($guia['dificultad']);
            $fecha_fmt = date('d/m/Y', strtotime($guia['fecha_publicacion']));
            ?>

            <article class="tarjeta-guia">
                <div class="tarjeta-guia-portada">
                    <?php if ($tiene_imagen_real): ?>
                        <img
                            src="<?php echo BASE_URL . htmlspecialchars($ruta_img); ?>"
                            alt="Portada de <?php echo htmlspecialchars($guia['titulo']); ?>"
                            class="tarjeta-guia-img"
                        >
                    <?php else: ?>
                        <div class="tarjeta-guia-placeholder">
                            <span><?php echo htmlspecialchars($guia['nombre_categoria']); ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="tarjeta-guia-cuerpo">
                    <div class="tarjeta-guia-meta">
                        <span class="badge-categoria">
                            <?php echo htmlspecialchars($guia['nombre_categoria']); ?>
                        </span>
                        <span class="badge-dificultad <?php echo htmlspecialchars($clase_dif); ?>">
                            <?php echo htmlspecialchars($guia['dificultad']); ?>
                        </span>
                    </div>

                    <h3 class="tarjeta-guia-titulo">
                        <a href="<?php echo BASE_URL; ?>guias/ver.php?id=<?php echo (int) $guia['id']; ?>">
                            <?php echo htmlspecialchars($guia['titulo']); ?>
                        </a>
                    </h3>

                    <p class="tarjeta-guia-resumen">
                        <?php echo htmlspecialchars($guia['resumen']); ?>
                    </p>

                    <p class="tarjeta-guia-autor">
                        Por <strong><?php echo htmlspecialchars($guia['nombre_autor']); ?></strong>
                        &middot; <?php echo $fecha_fmt; ?>
                    </p>

                    <div class="tarjeta-guia-acciones">
                        <a href="<?php echo BASE_URL; ?>guias/ver.php?id=<?php echo (int) $guia['id']; ?>" class="btn-primario">
                            Leer guía
                        </a>

                        <?php if ($es_moderador): ?>
                            <a href="<?php echo BASE_URL; ?>guias/editar.php?id=<?php echo (int) $guia['id']; ?>" class="btn-tabla">
                                Editar
                            </a>
                            <a href="<?php echo BASE_URL; ?>guias/eliminar.php?id=<?php echo (int) $guia['id']; ?>" class="btn-tabla btn-tabla-peligro">
                                Eliminar
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </section>

    <!-- NAVEGACIÓN DE PAGINACIÓN EN PHP PURO -->
    <?php if ($total_paginas > 1): ?>
        <nav class="paginacion" aria-label="Paginación de guías">
            <?php if ($pagina_actual > 1): ?>
                <a href="<?php echo BASE_URL; ?>guias/listar.php?pagina=<?php echo $pagina_actual - 1; ?>" class="btn-pagina">
                    &laquo; Anterior
                </a>
            <?php else: ?>
                <span class="btn-pagina pagina-deshabilitada">&laquo; Anterior</span>
            <?php endif; ?>

            <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                <?php if ($i === $pagina_actual): ?>
                    <span class="btn-pagina pagina-activa"><?php echo $i; ?></span>
                <?php else: ?>
                    <a href="<?php echo BASE_URL; ?>guias/listar.php?pagina=<?php echo $i; ?>" class="btn-pagina">
                        <?php echo $i; ?>
                    </a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($pagina_actual < $total_paginas): ?>
                <a href="<?php echo BASE_URL; ?>guias/listar.php?pagina=<?php echo $pagina_actual + 1; ?>" class="btn-pagina">
                    Siguiente &raquo;
                </a>
            <?php else: ?>
                <span class="btn-pagina pagina-deshabilitada">Siguiente &raquo;</span>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>