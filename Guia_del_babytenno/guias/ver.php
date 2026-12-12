<?php
// =======================================================
// ARCHIVO: guias/ver.php
// FUNCIÓN: Vista detallada de una guía + galería de múltiples
//          imágenes (guias_imagenes) + sistema de valoraciones.
// PERMISOS: Todos los roles logueados (acciones extra para lotus/cefalon).
// =======================================================

// 1. Control de acceso ANTES de enviar cualquier HTML
require_once '../config/auth.php';
requerir_login();

$usuario_id   = (int) $_SESSION['usuario_id'];
$es_moderador = tiene_rol(['lotus', 'cefalon']);

// -------------------------------------------------------
// 2. PROCESAMIENTO DE NUEVA VALORACIÓN (POST)
// -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_guia_post = (int) ($_POST['id_guia'] ?? 0);
    $estrellas    = (int) ($_POST['estrellas'] ?? 0);
    $comentario   = trim($_POST['comentario'] ?? '');

    // Validación A: ID de guía válido
    if ($id_guia_post <= 0) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
        exit;
    }

    $ruta_volver = 'guias/ver.php?id=' . $id_guia_post;

    // Validación B: Puntuación obligatoria entre 1 y 5 estrellas
    if ($estrellas < 1 || $estrellas > 5) {
        header('Location: ' . BASE_URL . 'error.php?codigo=estrellas_invalidas&volver=' . $ruta_volver);
        exit;
    }

    // Validación C: Longitud máxima del comentario (500 caracteres)
    $longitud_comentario = function_exists('mb_strlen') ? mb_strlen($comentario, 'UTF-8') : strlen($comentario);
    if ($longitud_comentario > 500) {
        header('Location: ' . BASE_URL . 'error.php?codigo=comentario_largo&volver=' . $ruta_volver);
        exit;
    }

    // Validación D: Comprobar que la guía existe realmente en MySQL
    $stmt_ex = mysqli_prepare($conexion, "SELECT id FROM guias WHERE id = ?");
    if (!$stmt_ex) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=' . $ruta_volver);
        exit;
    }
    mysqli_stmt_bind_param($stmt_ex, 'i', $id_guia_post);
    mysqli_stmt_execute($stmt_ex);
    mysqli_stmt_store_result($stmt_ex);

    if (mysqli_stmt_num_rows($stmt_ex) === 0) {
        mysqli_stmt_close($stmt_ex);
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
        exit;
    }
    mysqli_stmt_close($stmt_ex);

    // Validación E: Comprobar que el usuario no haya valorado ya esta guía (respaldo de UNIQUE)
    $stmt_dup = mysqli_prepare($conexion, "SELECT id FROM valoraciones WHERE id_usuario = ? AND id_guia = ?");
    if (!$stmt_dup) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=' . $ruta_volver);
        exit;
    }
    mysqli_stmt_bind_param($stmt_dup, 'ii', $usuario_id, $id_guia_post);
    mysqli_stmt_execute($stmt_dup);
    mysqli_stmt_store_result($stmt_dup);

    if (mysqli_stmt_num_rows($stmt_dup) > 0) {
        mysqli_stmt_close($stmt_dup);
        header('Location: ' . BASE_URL . 'error.php?codigo=valoracion_duplicada&volver=' . $ruta_volver);
        exit;
    }
    mysqli_stmt_close($stmt_dup);

    // Inserción segura en la tabla valoraciones (si el comentario está vacío guardamos NULL)
    $comentario_bd = ($comentario === '') ? null : $comentario;
    $sql_ins = "INSERT INTO valoraciones (id_usuario, id_guia, estrellas, comentario)
                VALUES (?, ?, ?, ?)";
    $stmt_ins = mysqli_prepare($conexion, $sql_ins);

    if (!$stmt_ins) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=' . $ruta_volver);
        exit;
    }

    mysqli_stmt_bind_param($stmt_ins, 'iiis', $usuario_id, $id_guia_post, $estrellas, $comentario_bd);

    if (mysqli_stmt_execute($stmt_ins)) {
        mysqli_stmt_close($stmt_ins);
        // Patrón Post-Redirect-Get para evitar reenvíos al refrescar con F5
        header('Location: ' . BASE_URL . 'guias/ver.php?id=' . $id_guia_post . '&msg=valorada#valoraciones');
        exit;
    } else {
        mysqli_stmt_close($stmt_ins);
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=' . $ruta_volver);
        exit;
    }
}

// -------------------------------------------------------
// 3. VALIDACIÓN DEL PARÁMETRO ID RECIBIDO POR GET
// -------------------------------------------------------
$id_guia = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id_guia <= 0) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
    exit;
}

// -------------------------------------------------------
// 4. CONSULTA DE LA GUÍA COMPLETA (SENTENCIA PREPARADA)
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
$guia      = mysqli_fetch_assoc($resultado);
mysqli_stmt_close($stmt);

// Si el ID no corresponde a ninguna guía existente, redirigimos a error.php
if (!$guia) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
    exit;
}

// -------------------------------------------------------
// 5. CONSULTA DE LA GALERÍA DE IMÁGENES ADICIONALES (1:N)
// -------------------------------------------------------
// Recuperamos las capturas ordenadas y verificamos con file_exists() que existan en disco
$imagenes_galeria = [];
$sql_gal = "SELECT id, ruta_imagen, pie_foto
            FROM guias_imagenes
            WHERE id_guia = ?
            ORDER BY orden ASC, id ASC";
$stmt_gal = mysqli_prepare($conexion, $sql_gal);
if ($stmt_gal) {
    mysqli_stmt_bind_param($stmt_gal, 'i', $id_guia);
    mysqli_stmt_execute($stmt_gal);
    $res_gal = mysqli_stmt_get_result($stmt_gal);

    while ($fila_img = mysqli_fetch_assoc($res_gal)) {
        $ruta_fisica_gal = dirname(__DIR__) . '/' . $fila_img['ruta_imagen'];
        if (!empty($fila_img['ruta_imagen']) && file_exists($ruta_fisica_gal)) {
            $imagenes_galeria[] = $fila_img;
        }
    }
    mysqli_stmt_close($stmt_gal);
}

// -------------------------------------------------------
// 6. CONSULTAS DE VALORACIONES (MEDIA, ESTADO DEL USUARIO Y RESEÑAS)
// -------------------------------------------------------

// A) Media de estrellas y total de valoraciones de esta guía
$media_estrellas    = 0.0;
$total_valoraciones = 0;

$sql_resumen = "SELECT COUNT(*) AS total, COALESCE(AVG(estrellas), 0) AS media
                FROM valoraciones
                WHERE id_guia = ?";
$stmt_res = mysqli_prepare($conexion, $sql_resumen);
if ($stmt_res) {
    mysqli_stmt_bind_param($stmt_res, 'i', $id_guia);
    mysqli_stmt_execute($stmt_res);
    $res_resumen        = mysqli_stmt_get_result($stmt_res);
    $fila_res           = mysqli_fetch_assoc($res_resumen);
    $total_valoraciones = (int) ($fila_res['total'] ?? 0);
    $media_estrellas    = (float) ($fila_res['media'] ?? 0);
    mysqli_stmt_close($stmt_res);
}

// B) Comprobar si el usuario conectado ya valoró esta guía
$mi_valoracion = null;
$sql_mia = "SELECT estrellas, comentario, fecha
            FROM valoraciones
            WHERE id_usuario = ? AND id_guia = ?";
$stmt_mia = mysqli_prepare($conexion, $sql_mia);
if ($stmt_mia) {
    mysqli_stmt_bind_param($stmt_mia, 'ii', $usuario_id, $id_guia);
    mysqli_stmt_execute($stmt_mia);
    $res_mia       = mysqli_stmt_get_result($stmt_mia);
    $mi_valoracion = mysqli_fetch_assoc($res_mia);
    mysqli_stmt_close($stmt_mia);
}

// C) Listado completo de valoraciones de la comunidad (más recientes primero)
$valoraciones = [];
$sql_lista = "SELECT v.estrellas, v.comentario, v.fecha,
                     u.nombre AS nombre_usuario,
                     u.rol AS rol_usuario
              FROM valoraciones v
              INNER JOIN usuarios u ON v.id_usuario = u.id
              WHERE v.id_guia = ?
              ORDER BY v.fecha DESC, v.id DESC";
$stmt_lista = mysqli_prepare($conexion, $sql_lista);
if ($stmt_lista) {
    mysqli_stmt_bind_param($stmt_lista, 'i', $id_guia);
    mysqli_stmt_execute($stmt_lista);
    $res_lista = mysqli_stmt_get_result($stmt_lista);

    while ($fila_val = mysqli_fetch_assoc($res_lista)) {
        $valoraciones[] = $fila_val;
    }
    mysqli_stmt_close($stmt_lista);
}

/**
 * Genera una cadena visual de 5 estrellas (rellenas ★ y vacías ☆) en PHP puro.
 */
function renderizar_estrellas(float $puntuacion): string
{
    $llenas = (int) round($puntuacion);
    $llenas = max(0, min(5, $llenas));
    return str_repeat('★', $llenas) . str_repeat('☆', 5 - $llenas);
}

// -------------------------------------------------------
// 7. PREPARACIÓN DE DATOS PARA LA VISTA
// -------------------------------------------------------
$mensajes_ok = [
    'creada'   => '¡Guía publicada correctamente en el catálogo!',
    'editada'  => 'Los cambios de la guía se han guardado correctamente.',
    'valorada' => '¡Gracias! Tu valoración se ha registrado correctamente.'
];
$aviso_exito = $mensajes_ok[$_GET['msg'] ?? ''] ?? '';

// Verificación física de la portada para evitar iconos rotos en pantalla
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

// 8. Cargamos la cabecera dinámica usando el título de la guía en la pestaña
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
            <?php if ($total_valoraciones > 0): ?>
                <span class="badge-valoracion" title="Valoración media de la comunidad">
                    <span class="estrellas-doradas"><?php echo renderizar_estrellas($media_estrellas); ?></span>
                    <?php echo number_format($media_estrellas, 1); ?> / 5
                    (<?php echo $total_valoraciones; ?>)
                </span>
            <?php else: ?>
                <span class="badge-valoracion sin-votos">Sin valoraciones aún</span>
            <?php endif; ?>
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

    <?php if (!empty($imagenes_galeria)): ?>
        <!-- GALERÍA DE IMÁGENES ADICIONALES (TABLA guias_imagenes - SIN JAVASCRIPT) -->
        <div class="galeria-guia">
            <h3>Galería de capturas (<?php echo count($imagenes_galeria); ?>)</h3>
            <p class="subtitulo-modulo">Pulsa sobre cualquier imagen para verla a tamaño completo en una nueva pestaña.</p>

            <div class="grid-galeria">
                <?php foreach ($imagenes_galeria as $indice => $img): ?>
                    <figure class="item-galeria">
                        <a
                            href="<?php echo BASE_URL . htmlspecialchars($img['ruta_imagen']); ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <img
                                src="<?php echo BASE_URL . htmlspecialchars($img['ruta_imagen']); ?>"
                                alt="<?php echo htmlspecialchars($img['pie_foto'] ?: ('Captura ' . ($indice + 1) . ' de ' . $guia['titulo'])); ?>"
                                class="img-galeria"
                            >
                        </a>
                        <?php if (!empty($img['pie_foto'])): ?>
                            <figcaption class="pie-galeria">
                                <?php echo htmlspecialchars($img['pie_foto']); ?>
                            </figcaption>
                        <?php endif; ?>
                    </figure>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</article>

<!-- BLOQUE FASE 7: SISTEMA DE VALORACIONES (1-5 ESTRELLAS) Y COMENTARIOS -->
<section id="valoraciones" class="bloque-valoraciones">
    <div class="valoraciones-cabecera">
        <div>
            <h3>Valoraciones de la comunidad</h3>
            <p class="subtitulo-modulo">
                Puntúa la utilidad de esta guía y comparte tu opinión con otros Tenno.
            </p>
        </div>

        <div class="resumen-puntuacion">
            <?php if ($total_valoraciones > 0): ?>
                <span class="nota-media-grande"><?php echo number_format($media_estrellas, 1); ?></span>
                <div>
                    <div class="estrellas-doradas estrellas-grandes">
                        <?php echo renderizar_estrellas($media_estrellas); ?>
                    </div>
                    <small>
                        <?php echo $total_valoraciones; ?>
                        <?php echo ($total_valoraciones === 1) ? 'valoración' : 'valoraciones'; ?>
                    </small>
                </div>
            <?php else: ?>
                <span class="sin-votos-texto">Sé el primero en valorar esta guía</span>
            <?php endif; ?>
        </div>
    </div>

    <!-- FORMULARIO DE VALORACIÓN O AVISO DE VOTO YA EMITIDO -->
    <?php if ($mi_valoracion): ?>
        <div class="aviso-ya-valorada">
            <p>
                <strong>Ya has valorado esta guía</strong> con
                <span class="estrellas-doradas"><?php echo renderizar_estrellas((float) $mi_valoracion['estrellas']); ?></span>
                (<?php echo (int) $mi_valoracion['estrellas']; ?>/5)
                el <?php echo date('d/m/Y H:i', strtotime($mi_valoracion['fecha'])); ?>.
                Solo se permite una valoración por usuario en cada guía.
            </p>
        </div>
    <?php else: ?>
        <form action="<?php echo BASE_URL; ?>guias/ver.php?id=<?php echo (int) $guia['id']; ?>" method="POST" class="form-valoracion">
            <input type="hidden" name="id_guia" value="<?php echo (int) $guia['id']; ?>">

            <div class="campo-form">
                <label for="estrellas">Tu puntuación (1 a 5 estrellas):</label>
                <select id="estrellas" name="estrellas" required>
                    <option value="">-- Selecciona una puntuación --</option>
                    <option value="5">★★★★★ (5 - Excelente)</option>
                    <option value="4">★★★★☆ (4 - Muy útil)</option>
                    <option value="3">★★★☆☆ (3 - Correcta)</option>
                    <option value="2">★★☆☆☆ (2 - Mejorable)</option>
                    <option value="1">★☆☆☆☆ (1 - Poco útil)</option>
                </select>
            </div>

            <div class="campo-form">
                <label for="comentario">Comentario (opcional, máx. 500 caracteres):</label>
                <textarea
                    id="comentario"
                    name="comentario"
                    rows="3"
                    maxlength="500"
                    placeholder="¿Qué te ha parecido la guía? ¿Te ayudó en tu progreso?"
                ></textarea>
            </div>

            <div class="acciones-form">
                <button type="submit" class="btn-primario">Publicar valoración</button>
            </div>
        </form>
    <?php endif; ?>

    <!-- LISTADO DE RESEÑAS DE USUARIOS -->
    <div class="lista-valoraciones">
        <h4>Reseñas recientes (<?php echo count($valoraciones); ?>)</h4>

        <?php if (empty($valoraciones)): ?>
            <p class="estado-vacio">Todavía no hay comentarios para esta guía.</p>
        <?php else: ?>
            <?php foreach ($valoraciones as $val): ?>
                <article class="tarjeta-valoracion">
                    <div class="tarjeta-valoracion-cabecera">
                        <div class="valoracion-autor">
                            <strong><?php echo htmlspecialchars($val['nombre_usuario']); ?></strong>
                            <span class="badge-rol rol-<?php echo htmlspecialchars($val['rol_usuario']); ?>">
                                <?php echo strtoupper(htmlspecialchars($val['rol_usuario'])); ?>
                            </span>
                        </div>
                        <div class="valoracion-meta">
                            <span class="estrellas-doradas" title="<?php echo (int) $val['estrellas']; ?> de 5 estrellas">
                                <?php echo renderizar_estrellas((float) $val['estrellas']); ?>
                            </span>
                            <span class="valoracion-fecha">
                                <?php echo date('d/m/Y H:i', strtotime($val['fecha'])); ?>
                            </span>
                        </div>
                    </div>

                    <?php if (!empty($val['comentario'])): ?>
                        <p class="tarjeta-valoracion-texto">
                            <?php echo nl2br(htmlspecialchars($val['comentario'])); ?>
                        </p>
                    <?php else: ?>
                        <p class="tarjeta-valoracion-sin-texto">
                            <em>El usuario puntuó esta guía sin dejar comentario escrito.</em>
                        </p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>