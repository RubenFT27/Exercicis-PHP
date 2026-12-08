<?php
// =======================================================
// ARCHIVO: guias/ver.php
// FUNCIÓN: Vista detallada de una guía concreta del catálogo.
// PERMISOS: Todos los roles logueados (acciones extra para lotus/cefalon).
// =======================================================

// 1. Control de acceso ANTES de enviar cualquier HTML
require_once '../config/auth.php';
requerir_login();

// Comprobamos si el usuario conectado puede editar o eliminar guías
$es_moderador = tiene_rol(['lotus', 'cefalon']);

// -------------------------------------------------------
// 2. VALIDACIÓN DEL PARÁMETRO ID RECIBIDO POR GET
// -------------------------------------------------------
$id_guia = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id_guia <= 0) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
    exit;
}

// -------------------------------------------------------
// 3. CONSULTA DE LA GUÍA COMPLETA (SENTENCIA PREPARADA)
// -------------------------------------------------------
$sql = "SELECT g.id, g.titulo, g.resumen, g.contenido, g.imagen_url, g.dificultad, g.fecha_publicacion,
               c.nombre AS nombre_categoria,
               u.nombre AS nombre_autor,
               u.rol AS rol_autor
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
$resultado = mysqli_stmt_get_result($stmt);
$guia = mysqli_fetch_assoc($resultado);
mysqli_stmt_close($stmt);

// Si el ID no corresponde a ninguna guía existente, redirigimos a error.php
if (!$guia) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
    exit;
}

// -------------------------------------------------------
// 4. PREPARACIÓN DE DATOS PARA LA VISTA
// -------------------------------------------------------
// Mensajes de éxito tras crear o editar una guía (patrón Post-Redirect-Get)
$mensajes_ok = [
    'creada'  => '¡Guía publicada correctamente en el catálogo!',
    'editada' => 'Los cambios de la guía se han guardado correctamente.'
];
$aviso_exito = $mensajes_ok[$_GET['msg'] ?? ''] ?? '';

// Verificación física de la imagen para evitar iconos rotos en pantalla
$ruta_img    = !empty($guia['imagen_url']) ? $guia['imagen_url'] : 'assets/img/default_guide.jpg';
$ruta_fisica = dirname(__DIR__) . '/' . $ruta_img;

if (!file_exists($ruta_fisica)) {
    $ruta_img    = 'assets/img/default_guide.jpg';
    $ruta_fisica = dirname(__DIR__) . '/' . $ruta_img;
}
$tiene_imagen_real = file_exists($ruta_fisica);

// Formateo de dificultad y fecha de publicación
$clase_dif = 'dif-' . strtolower($guia['dificultad']);
$fecha_fmt = date('d/m/Y H:i', strtotime($guia['fecha_publicacion']));

// 5. Cargamos la cabecera dinámica usando el título de la guía en la pestaña
$titulo_pagina = $guia['titulo'];
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <a href="<?php echo BASE_URL; ?>guias/listar.php" class="enlace-volver">&larr; Volver al Catálogo de Guías</a>
    </div>
    <?php if ($es_moderador): ?>
        <div class="acciones-modulo">
            <a href="<?php echo BASE_URL; ?>guias/editar.php?id=<?php echo (int) $guia['id']; ?>" class="btn-secundario">
                Editar Guía
            </a>
            <a href="<?php echo BASE_URL; ?>guias/eliminar.php?id=<?php echo (int) $guia['id']; ?>" class="btn-peligro">
                Eliminar Guía
            </a>
        </div>
    <?php endif; ?>
</section>

<?php if ($aviso_exito !== ''): ?>
    <div class="aviso-exito">
        <?php echo htmlspecialchars($aviso_exito); ?>
    </div>
<?php endif; ?>

<!-- ARTÍCULO COMPLETO DE LA GUÍA -->
<article class="articulo-guia">
    <header class="articulo-guia-cabecera">
        <div class="tarjeta-guia-meta">
            <span class="badge-categoria">
                <?php echo htmlspecialchars($guia['nombre_categoria']); ?>
            </span>
            <span class="badge-dificultad <?php echo htmlspecialchars($clase_dif); ?>">
                <?php echo htmlspecialchars($guia['dificultad']); ?>
            </span>
        </div>

        <h2 class="articulo-guia-titulo">
            <?php echo htmlspecialchars($guia['titulo']); ?>
        </h2>

        <p class="articulo-guia-resumen">
            <?php echo htmlspecialchars($guia['resumen']); ?>
        </p>

        <div class="articulo-guia-autor">
            <span>
                Escrito por <strong><?php echo htmlspecialchars($guia['nombre_autor']); ?></strong>
            </span>
            <span class="badge-rol rol-<?php echo htmlspecialchars($guia['rol_autor']); ?>">
                <?php echo strtoupper(htmlspecialchars($guia['rol_autor'])); ?>
            </span>
            <span>&middot; Publicado el <?php echo $fecha_fmt; ?></span>
        </div>
    </header>

    <?php if ($tiene_imagen_real): ?>
        <div class="articulo-guia-portada">
            <img
                src="<?php echo BASE_URL . htmlspecialchars($ruta_img); ?>"
                alt="Imagen de portada de <?php echo htmlspecialchars($guia['titulo']); ?>"
                class="articulo-guia-img"
            >
        </div>
    <?php endif; ?>

    <!-- Cuerpo de la guía: primero escapamos HTML (XSS) y después convertimos saltos de línea a <br> -->
    <div class="articulo-guia-contenido">
        <?php echo nl2br(htmlspecialchars($guia['contenido'])); ?>
    </div>
</article>

<!-- ESPACIO RESERVADO FASE 7: Sistema de valoraciones (1-5 estrellas) y comentarios de usuarios -->
<section class="bloque-valoraciones-futuro">
    <h3>Valoraciones de la comunidad</h3>
    <p class="subtitulo-modulo">
        Próximamente (Fase 7): aquí los Tenno podrán puntuar esta guía de 1 a 5 estrellas y dejar sus comentarios.
    </p>
</section>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>