<?php
// =======================================================
// ARCHIVO: guias/listar.php
// FUNCIÓN: Catálogo de guías con búsqueda por palabras clave,
//          filtros múltiples, ordenación dinámica, media de
//          valoraciones y paginación persistente en PHP puro.
// PERMISOS: Todos los roles logueados (acciones extra para lotus/cefalon).
// =======================================================

// 1. Control de acceso ANTES de enviar cualquier HTML
require_once '../config/auth.php';
requerir_login();

// Comprobamos si el usuario conectado puede gestionar contenido
$es_moderador = tiene_rol(['lotus', 'cefalon']);

// -------------------------------------------------------
// 2. CARGA DE CATÁLOGOS AUXILIARES Y LISTAS BLANCAS
// -------------------------------------------------------
// Categorías desde MySQL para rellenar el desplegable de filtro
$categorias = [];
$res_cat = mysqli_query($conexion, "SELECT id, nombre FROM categorias ORDER BY nombre ASC");
if ($res_cat) {
    while ($fila_cat = mysqli_fetch_assoc($res_cat)) {
        $categorias[] = $fila_cat;
    }
}

// Lista blanca de dificultades (coincide con el ENUM de la tabla guias)
$dificultades_validas = ['Principiante', 'Intermedio', 'Avanzado'];

// Lista blanca de criterios de ordenación (evita inyección SQL en ORDER BY)
$ordenes_permitidos = [
    'recientes'  => 'g.fecha_publicacion DESC, g.id DESC',
    'valoradas'  => 'media_estrellas DESC, total_valoraciones DESC, g.fecha_publicacion DESC, g.id DESC',
    'antiguas'   => 'g.fecha_publicacion ASC, g.id ASC',
    'titulo_asc' => 'g.titulo ASC, g.id DESC'
];

// -------------------------------------------------------
// 3. RECOGIDA Y VALIDACIÓN DE FILTROS Y ORDENACIÓN (GET)
// -------------------------------------------------------
$q            = trim($_GET['q'] ?? '');
$categoria_id = isset($_GET['categoria']) ? (int) $_GET['categoria'] : 0;
$dificultad   = $_GET['dificultad'] ?? '';
$fecha_desde  = trim($_GET['fecha_desde'] ?? '');
$orden        = $_GET['orden'] ?? 'recientes';

// Saneamos categoría negativa
if ($categoria_id < 0) {
    $categoria_id = 0;
}

// Si la dificultad no pertenece a la lista blanca, la ignoramos
if ($dificultad !== '' && !in_array($dificultad, $dificultades_validas, true)) {
    $dificultad = '';
}

// Validación estricta de fecha real en formato YYYY-MM-DD
if ($fecha_desde !== '') {
    $dt = DateTime::createFromFormat('Y-m-d', $fecha_desde);
    if (!$dt || $dt->format('Y-m-d') !== $fecha_desde) {
        header('Location: ' . BASE_URL . 'error.php?codigo=formato_fecha&volver=guias/listar.php');
        exit;
    }
}

// Si el criterio de orden no está en la lista blanca, volvemos al valor por defecto
if (!array_key_exists($orden, $ordenes_permitidos)) {
    $orden = 'recientes';
}
$sql_order = $ordenes_permitidos[$orden];

// -------------------------------------------------------
// 4. CONSTRUCCIÓN DINÁMICA DEL WHERE (SENTENCIA PREPARADA)
// -------------------------------------------------------
$where  = [];
$tipos  = '';
$params = [];

// Filtro A: Palabra clave en título, resumen o contenido
if ($q !== '') {
    $where[]  = "(g.titulo LIKE ? OR g.resumen LIKE ? OR g.contenido LIKE ?)";
    $tipos   .= 'sss';
    $patron_q = '%' . $q . '%';
    $params[] = $patron_q;
    $params[] = $patron_q;
    $params[] = $patron_q;
}

// Filtro B: Categoría concreta
if ($categoria_id > 0) {
    $where[]  = "g.id_categoria = ?";
    $tipos   .= 'i';
    $params[] = $categoria_id;
}

// Filtro C: Nivel de dificultad
if ($dificultad !== '') {
    $where[]  = "g.dificultad = ?";
    $tipos   .= 's';
    $params[] = $dificultad;
}

// Filtro D: Fecha de publicación desde una fecha concreta
if ($fecha_desde !== '') {
    $where[]  = "g.fecha_publicacion >= ?";
    $tipos   .= 's';
    $params[] = $fecha_desde . ' 00:00:00';
}

// Combinamos todas las condiciones activas con AND
$sql_where = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Detectamos si hay algún filtro o criterio distinto al predeterminado
$hay_filtros = ($q !== '' || $categoria_id > 0 || $dificultad !== '' || $fecha_desde !== '' || $orden !== 'recientes');

// -------------------------------------------------------
// 5. PAGINACIÓN EN PHP PURO SOBRE LOS RESULTADOS FILTRADOS
// -------------------------------------------------------
// Número de guías por página (puedes bajarlo temporalmente a 2 para probar varias páginas)
$por_pagina = 10;

// Contamos el total de guías que cumplen los filtros activos usando el mismo WHERE
$total_guias = 0;
$sql_total   = "SELECT COUNT(*) AS total FROM guias g $sql_where";
$stmt_total  = mysqli_prepare($conexion, $sql_total);

if (!$stmt_total) {
    header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=acces.php');
    exit;
}

if ($tipos !== '') {
    mysqli_stmt_bind_param($stmt_total, $tipos, ...$params);
}

mysqli_stmt_execute($stmt_total);
$res_total   = mysqli_stmt_get_result($stmt_total);
$fila_total  = mysqli_fetch_assoc($res_total);
$total_guias = (int) ($fila_total['total'] ?? 0);
mysqli_stmt_close($stmt_total);

// Al menos siempre habrá 1 página aunque no haya coincidencias
$total_paginas = max(1, (int) ceil($total_guias / $por_pagina));

// Recogemos y acotamos el número de página desde la URL (?pagina=X)
$pagina_actual = isset($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
if ($pagina_actual < 1) {
    $pagina_actual = 1;
} elseif ($pagina_actual > $total_paginas) {
    $pagina_actual = $total_paginas;
}

$offset = ($pagina_actual - 1) * $por_pagina;

// -------------------------------------------------------
// 6. CONSULTA PRINCIPAL (JOIN + VALORACIONES + ORDER BY + LIMIT/OFFSET)
// -------------------------------------------------------
$guias = [];
$sql_guias = "SELECT g.id, g.titulo, g.resumen, g.imagen_url, g.dificultad, g.fecha_publicacion,
                     c.nombre AS nombre_categoria,
                     u.nombre AS nombre_autor,
                     COALESCE(AVG(v.estrellas), 0) AS media_estrellas,
                     COUNT(v.id) AS total_valoraciones
              FROM guias g
              INNER JOIN categorias c ON g.id_categoria = c.id
              INNER JOIN usuarios u ON g.id_autor = u.id
              LEFT JOIN valoraciones v ON g.id = v.id_guia
              $sql_where
              GROUP BY g.id, g.titulo, g.resumen, g.imagen_url, g.dificultad, g.fecha_publicacion, c.nombre, u.nombre
              ORDER BY $sql_order
              LIMIT ? OFFSET ?";

$stmt_guias = mysqli_prepare($conexion, $sql_guias);
if (!$stmt_guias) {
    header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=acces.php');
    exit;
}

// Añadimos los dos parámetros finales de LIMIT y OFFSET al final del bind dinámico
$tipos_main  = $tipos . 'ii';
$params_main = array_merge($params, [$por_pagina, $offset]);
mysqli_stmt_bind_param($stmt_guias, $tipos_main, ...$params_main);

mysqli_stmt_execute($stmt_guias);
$res_guias = mysqli_stmt_get_result($stmt_guias);

while ($fila = mysqli_fetch_assoc($res_guias)) {
    $guias[] = $fila;
}
mysqli_stmt_close($stmt_guias);

// -------------------------------------------------------
// 7. FUNCIONES AUXILIARES PARA ESTRELLAS Y PAGINACIÓN PERSISTENTE
// -------------------------------------------------------
// Parámetros activos que se conservarán al navegar entre páginas
$filtros_activos = [];
if ($q !== '') {
    $filtros_activos['q'] = $q;
}
if ($categoria_id > 0) {
    $filtros_activos['categoria'] = $categoria_id;
}
if ($dificultad !== '') {
    $filtros_activos['dificultad'] = $dificultad;
}
if ($fecha_desde !== '') {
    $filtros_activos['fecha_desde'] = $fecha_desde;
}
if ($orden !== 'recientes') {
    $filtros_activos['orden'] = $orden;
}

/**
 * Construye el enlace a una página concreta conservando todos los filtros y el orden activos.
 */
function url_pagina_guias(int $num_pagina, array $filtros): string
{
    $query = array_merge($filtros, ['pagina' => $num_pagina]);
    return BASE_URL . 'guias/listar.php?' . http_build_query($query);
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

// Mensajes de confirmación tras redirecciones (eliminar, etc.)
$mensajes_ok = [
    'eliminada' => 'La guía se ha eliminado correctamente del catálogo.'
];
$aviso_exito = $mensajes_ok[$_GET['msg'] ?? ''] ?? '';

// 8. Cargamos la cabecera dinámica
$titulo_pagina = 'Catálogo de Guías';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Catálogo de Guías</h2>
        <p class="subtitulo-modulo">
            Mostrando <?php echo count($guias); ?> de <?php echo $total_guias; ?>
            <?php echo ($total_guias === 1) ? 'guía encontrada' : 'guías encontradas'; ?>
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

<!-- BLOQUE FASE 7: BUSCADOR, FILTROS MÚLTIPLES Y ORDENACIÓN (GET) -->
<section class="barra-filtros">
    <form action="<?php echo BASE_URL; ?>guias/listar.php" method="GET" class="form-filtros">
        <div class="grid-filtros">
            <div class="campo-form">
                <label for="q">Buscar palabra clave:</label>
                <input
                    type="text"
                    id="q"
                    name="q"
                    placeholder="Ej. Excalibur, mods, reliquias..."
                    value="<?php echo htmlspecialchars($q); ?>"
                >
            </div>

            <div class="campo-form">
                <label for="categoria">Categoría:</label>
                <select id="categoria" name="categoria">
                    <option value="">Todas las categorías</option>
                    <?php foreach ($categorias as $cat): ?>
                        <option
                            value="<?php echo (int) $cat['id']; ?>"
                            <?php echo ((int) $cat['id'] === $categoria_id) ? 'selected' : ''; ?>
                        >
                            <?php echo htmlspecialchars($cat['nombre']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="campo-form">
                <label for="dificultad">Dificultad:</label>
                <select id="dificultad" name="dificultad">
                    <option value="">Todas las dificultades</option>
                    <?php foreach ($dificultades_validas as $dif): ?>
                        <option
                            value="<?php echo htmlspecialchars($dif); ?>"
                            <?php echo ($dif === $dificultad) ? 'selected' : ''; ?>
                        >
                            <?php echo htmlspecialchars($dif); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="campo-form">
                <label for="fecha_desde">Publicadas desde:</label>
                <input
                    type="date"
                    id="fecha_desde"
                    name="fecha_desde"
                    value="<?php echo htmlspecialchars($fecha_desde); ?>"
                >
            </div>

            <div class="campo-form">
                <label for="orden">Ordenar por:</label>
                <select id="orden" name="orden">
                    <option value="recientes" <?php echo ($orden === 'recientes') ? 'selected' : ''; ?>>
                        Más recientes primero
                    </option>
                    <option value="valoradas" <?php echo ($orden === 'valoradas') ? 'selected' : ''; ?>>
                        Mejor valoradas primero
                    </option>
                    <option value="antiguas" <?php echo ($orden === 'antiguas') ? 'selected' : ''; ?>>
                        Más antiguas primero
                    </option>
                    <option value="titulo_asc" <?php echo ($orden === 'titulo_asc') ? 'selected' : ''; ?>>
                        Título (A - Z)
                    </option>
                </select>
            </div>
        </div>

        <div class="acciones-filtros">
            <button type="submit" class="btn-primario">Aplicar filtros</button>
            <?php if ($hay_filtros): ?>
                <a href="<?php echo BASE_URL; ?>guias/listar.php" class="btn-secundario">Limpiar filtros</a>
                <span class="resumen-filtros-activos">
                    Filtros activos: <?php echo $total_guias; ?>
                    <?php echo ($total_guias === 1) ? 'coincidencia' : 'coincidencias'; ?>
                </span>
            <?php endif; ?>
        </div>
    </form>
</section>

<?php if (empty($guias)): ?>
    <section class="estado-vacio">
        <?php if ($hay_filtros): ?>
            <p>No se ha encontrado ninguna guía que coincida con los criterios de búsqueda o filtros seleccionados.</p>
            <a href="<?php echo BASE_URL; ?>guias/listar.php" class="btn-primario">Ver todas las guías</a>
        <?php else: ?>
            <p>Todavía no hay guías publicadas en el catálogo.</p>
            <?php if ($es_moderador): ?>
                <a href="<?php echo BASE_URL; ?>guias/crear.php" class="btn-primario">Crear la primera guía</a>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php else: ?>
    <!-- LISTADO DE GUÍAS EN TARJETAS -->
    <section class="grid-guias">
        <?php foreach ($guias as $guia): ?>
            <?php
            // Comprobamos si la imagen existe físicamente en el disco para evitar iconos rotos
            $ruta_img    = !empty($guia['imagen_url']) ? $guia['imagen_url'] : 'assets/img/default_guide.jpg';
            $ruta_fisica = dirname(__DIR__) . '/' . $ruta_img;

            if (!file_exists($ruta_fisica)) {
                $ruta_img    = 'assets/img/default_guide.jpg';
                $ruta_fisica = dirname(__DIR__) . '/' . $ruta_img;
            }
            $tiene_imagen_real = file_exists($ruta_fisica);

            // Clase CSS según dificultad (principiante, intermedio, avanzado)
            $clase_dif   = 'dif-' . strtolower($guia['dificultad']);
            $fecha_fmt   = date('d/m/Y', strtotime($guia['fecha_publicacion']));
            $media_guia  = (float) ($guia['media_estrellas'] ?? 0);
            $votos_guia  = (int) ($guia['total_valoraciones'] ?? 0);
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
                        <?php if ($votos_guia > 0): ?>
                            <span class="badge-valoracion" title="Media: <?php echo number_format($media_guia, 1); ?> / 5">
                                <span class="estrellas-doradas"><?php echo renderizar_estrellas($media_guia); ?></span>
                                <?php echo number_format($media_guia, 1); ?> (<?php echo $votos_guia; ?>)
                            </span>
                        <?php else: ?>
                            <span class="badge-valoracion sin-votos">Sin votos</span>
                        <?php endif; ?>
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

    <!-- NAVEGACIÓN DE PAGINACIÓN EN PHP PURO (CONSERVANDO FILTROS Y ORDEN) -->
    <?php if ($total_paginas > 1): ?>
        <nav class="paginacion" aria-label="Paginación de guías">
            <?php if ($pagina_actual > 1): ?>
                <a href="<?php echo htmlspecialchars(url_pagina_guias($pagina_actual - 1, $filtros_activos)); ?>" class="btn-pagina">
                    &laquo; Anterior
                </a>
            <?php else: ?>
                <span class="btn-pagina pagina-deshabilitada">&laquo; Anterior</span>
            <?php endif; ?>

            <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                <?php if ($i === $pagina_actual): ?>
                    <span class="btn-pagina pagina-activa"><?php echo $i; ?></span>
                <?php else: ?>
                    <a href="<?php echo htmlspecialchars(url_pagina_guias($i, $filtros_activos)); ?>" class="btn-pagina">
                        <?php echo $i; ?>
                    </a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($pagina_actual < $total_paginas): ?>
                <a href="<?php echo htmlspecialchars(url_pagina_guias($pagina_actual + 1, $filtros_activos)); ?>" class="btn-pagina">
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