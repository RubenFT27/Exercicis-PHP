<?php
// =======================================================
// ARCHIVO: admin/estadisticas.php
// FUNCIÓN: Panel de estadísticas globales del sistema con
//          consultas de agregación SQL y gráficos de barras
//          en CSS puro (sin JavaScript).
// PERMISOS: Exclusivo administrador (lotus).
// =======================================================

// 1. Control de acceso ANTES de imprimir HTML:
//    auth.php carga conexion.php ($conexion y BASE_URL) y exige rol 'lotus'.
require_once '../config/auth.php';
requerir_rol(['lotus']);

// -------------------------------------------------------
// 2. MÉTRICAS GLOBALES DE RESUMEN (5 TABLAS)
// -------------------------------------------------------
// Son consultas fijas sin entrada de usuario, por lo que mysqli_query() es seguro y directo.
$totales = [
    'usuarios'     => 0,
    'guias'        => 0,
    'categorias'   => 0,
    'arsenal'      => 0,
    'formas'       => 0,
    'valoraciones' => 0,
    'media_global' => 0.0
];

$res = mysqli_query($conexion, "SELECT COUNT(*) AS total FROM usuarios");
if ($res) {
    $totales['usuarios'] = (int) (mysqli_fetch_assoc($res)['total'] ?? 0);
}

$res = mysqli_query($conexion, "SELECT COUNT(*) AS total FROM guias");
if ($res) {
    $totales['guias'] = (int) (mysqli_fetch_assoc($res)['total'] ?? 0);
}

$res = mysqli_query($conexion, "SELECT COUNT(*) AS total FROM categorias");
if ($res) {
    $totales['categorias'] = (int) (mysqli_fetch_assoc($res)['total'] ?? 0);
}

$res = mysqli_query($conexion, "SELECT COUNT(*) AS total, COALESCE(SUM(formas_instaladas), 0) AS total_formas FROM arsenal");
if ($res) {
    $fila_ars = mysqli_fetch_assoc($res);
    $totales['arsenal'] = (int) ($fila_ars['total'] ?? 0);
    $totales['formas']  = (int) ($fila_ars['total_formas'] ?? 0);
}

$res = mysqli_query($conexion, "SELECT COUNT(*) AS total, COALESCE(AVG(estrellas), 0) AS media FROM valoraciones");
if ($res) {
    $fila_val = mysqli_fetch_assoc($res);
    $totales['valoraciones'] = (int) ($fila_val['total'] ?? 0);
    $totales['media_global'] = (float) ($fila_val['media'] ?? 0);
}

// -------------------------------------------------------
// 3. CONSULTA A: DISTRIBUCIÓN DE USUARIOS POR ROL (GROUP BY)
// -------------------------------------------------------
// Inicializamos los 3 roles en 0 para que siempre aparezcan aunque alguno no tenga cuentas
$usuarios_por_rol = [
    'lotus'     => 0,
    'cefalon'   => 0,
    'babytenno' => 0
];

$sql_roles = "SELECT rol, COUNT(*) AS total FROM usuarios GROUP BY rol";
$res_roles = mysqli_query($conexion, $sql_roles);
if ($res_roles) {
    while ($fila = mysqli_fetch_assoc($res_roles)) {
        if (array_key_exists($fila['rol'], $usuarios_por_rol)) {
            $usuarios_por_rol[$fila['rol']] = (int) $fila['total'];
        }
    }
}

// -------------------------------------------------------
// 4. CONSULTA B: GUÍAS POR CATEGORÍA (LEFT JOIN + GROUP BY)
// -------------------------------------------------------
// Usamos LEFT JOIN para incluir también categorías que todavía tengan 0 guías
$guias_por_categoria = [];
$sql_cat = "SELECT c.id, c.nombre, COUNT(g.id) AS total_guias
            FROM categorias c
            LEFT JOIN guias g ON c.id = g.id_categoria
            GROUP BY c.id, c.nombre
            ORDER BY total_guias DESC, c.nombre ASC";
$res_cat = mysqli_query($conexion, $sql_cat);
if ($res_cat) {
    while ($fila = mysqli_fetch_assoc($res_cat)) {
        $guias_por_categoria[] = $fila;
    }
}

// -------------------------------------------------------
// 5. CONSULTA C: RANKING DE GUÍAS MEJOR VALORADAS (AVG + COUNT)
// -------------------------------------------------------
// Incluimos todas las columnas no agregadas en GROUP BY para compatibilidad con ONLY_FULL_GROUP_BY
$ranking_guias = [];
$sql_ranking = "SELECT g.id, g.titulo, g.fecha_publicacion,
                       c.nombre AS nombre_categoria,
                       u.nombre AS nombre_autor,
                       COALESCE(AVG(v.estrellas), 0) AS media_estrellas,
                       COUNT(v.id) AS total_votos
                FROM guias g
                INNER JOIN categorias c ON g.id_categoria = c.id
                INNER JOIN usuarios u ON g.id_autor = u.id
                LEFT JOIN valoraciones v ON g.id = v.id_guia
                GROUP BY g.id, g.titulo, g.fecha_publicacion, c.nombre, u.nombre
                ORDER BY media_estrellas DESC, total_votos DESC, g.fecha_publicacion DESC
                LIMIT 10";
$res_ranking = mysqli_query($conexion, $sql_ranking);
if ($res_ranking) {
    while ($fila = mysqli_fetch_assoc($res_ranking)) {
        $ranking_guias[] = $fila;
    }
}

// -------------------------------------------------------
// 6. CONSULTA D: EQUIPAMIENTO MÁS POPULAR EN ARSENALES
// -------------------------------------------------------
// Agrupamos por nombre y tipo para conocer los Warframes/armas más repetidos entre jugadores
$equipo_popular = [];
$max_registros_equipo = 1; // Evita división por cero al calcular el ancho relativo de las barras
$sql_equipo = "SELECT nombre_objeto, tipo,
                      COUNT(*) AS total_registros,
                      COUNT(DISTINCT id_usuario) AS total_jugadores,
                      COALESCE(AVG(formas_instaladas), 0) AS media_formas
               FROM arsenal
               GROUP BY nombre_objeto, tipo
               ORDER BY total_registros DESC, media_formas DESC, nombre_objeto ASC
               LIMIT 8";
$res_equipo = mysqli_query($conexion, $sql_equipo);
if ($res_equipo) {
    while ($fila = mysqli_fetch_assoc($res_equipo)) {
        $equipo_popular[] = $fila;
        if ((int) $fila['total_registros'] > $max_registros_equipo) {
            $max_registros_equipo = (int) $fila['total_registros'];
        }
    }
}

// -------------------------------------------------------
// 7. FUNCIONES AUXILIARES DE PRESENTACIÓN (PHP PURO)
// -------------------------------------------------------
function renderizar_estrellas(float $puntuacion): string
{
    $llenas = (int) round($puntuacion);
    $llenas = max(0, min(5, $llenas));
    return str_repeat('★', $llenas) . str_repeat('☆', 5 - $llenas);
}

// Diccionario de clases CSS para los tipos del ENUM de arsenal
$clases_tipo = [
    'Warframe'        => 'tipo-warframe',
    'Arma Primaria'   => 'tipo-primaria',
    'Arma Secundaria' => 'tipo-secundaria',
    'Cuerpo a Cuerpo' => 'tipo-melee',
    'Compañero'       => 'tipo-companero'
];

// 8. Cargamos la cabecera dinámica
$titulo_pagina = 'Estadísticas Globales (Panel Lotus)';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Estadísticas Globales <span class="badge-rol rol-lotus">LOTUS</span></h2>
        <p class="subtitulo-modulo">
            Resumen en tiempo real de usuarios, guías, valoraciones y equipamiento del Sistema Origen.
        </p>
    </div>
    <div class="acciones-modulo">
        <a href="<?php echo BASE_URL; ?>admin/usuarios.php" class="btn-primario">Gestionar Usuarios</a>
        <a href="<?php echo BASE_URL; ?>acces.php" class="btn-secundario">Volver al Panel</a>
    </div>
</section>

<!-- BLOQUE 1: TARJETAS DE MÉTRICAS GLOBALES -->
<section class="bloque-panel">
    <h3>Resumen General del Sistema</h3>
    <div class="grid-metricas">
        <article class="tarjeta-metrica metrica-admin">
            <span class="numero-metrica"><?php echo $totales['usuarios']; ?></span>
            <span class="etiqueta-metrica">Usuarios registrados</span>
        </article>

        <article class="tarjeta-metrica metrica-mod">
            <span class="numero-metrica"><?php echo $totales['guias']; ?></span>
            <span class="etiqueta-metrica">Guías en <?php echo $totales['categorias']; ?> categorías</span>
        </article>

        <article class="tarjeta-metrica metrica-admin">
            <span class="numero-metrica">
                <?php echo ($totales['valoraciones'] > 0) ? number_format($totales['media_global'], 1) . ' ★' : '—'; ?>
            </span>
            <span class="etiqueta-metrica">Media global (<?php echo $totales['valoraciones']; ?> votos)</span>
        </article>

        <article class="tarjeta-metrica">
            <span class="numero-metrica"><?php echo $totales['arsenal']; ?></span>
            <span class="etiqueta-metrica">Objetos en Arsenales (<?php echo $totales['formas']; ?> Formas)</span>
        </article>
    </div>
</section>

<!-- BLOQUE 2: GRÁFICOS DE BARRAS EN CSS PURO -->
<section class="bloque-panel">
    <h3>Distribución Visual (CSS Puro)</h3>

    <div class="grid-estadisticas">
        <!-- GRÁFICA 1: USUARIOS POR ROL -->
        <article class="tarjeta-grafica">
            <h4>Reparto de Usuarios por Rol</h4>

            <div class="lista-barras">
                <?php foreach ($usuarios_por_rol as $rol_clave => $cantidad): ?>
                    <?php
                    $porcentaje = ($totales['usuarios'] > 0)
                        ? round(($cantidad / $totales['usuarios']) * 100, 1)
                        : 0;
                    ?>
                    <div class="item-barra">
                        <div class="barra-info">
                            <span class="barra-etiqueta">
                                <span class="badge-rol rol-<?php echo htmlspecialchars($rol_clave); ?>">
                                    <?php echo strtoupper(htmlspecialchars($rol_clave)); ?>
                                </span>
                            </span>
                            <span class="barra-valor">
                                <?php echo $cantidad; ?> (<?php echo $porcentaje; ?>%)
                            </span>
                        </div>
                        <div class="barra-pista">
                            <div
                                class="barra-relleno barra-<?php echo htmlspecialchars($rol_clave); ?>"
                                style="width: <?php echo $porcentaje; ?>%;"
                            ></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </article>

        <!-- GRÁFICA 2: GUÍAS POR CATEGORÍA -->
        <article class="tarjeta-grafica">
            <h4>Guías Publicadas por Categoría</h4>

            <?php if (empty($guias_por_categoria)): ?>
                <p class="subtitulo-modulo">No hay categorías creadas todavía.</p>
            <?php else: ?>
                <div class="lista-barras">
                    <?php foreach ($guias_por_categoria as $cat): ?>
                        <?php
                        $cant_cat = (int) $cat['total_guias'];
                        $porc_cat = ($totales['guias'] > 0)
                            ? round(($cant_cat / $totales['guias']) * 100, 1)
                            : 0;
                        ?>
                        <div class="item-barra">
                            <div class="barra-info">
                                <span class="barra-etiqueta">
                                    <?php echo htmlspecialchars($cat['nombre']); ?>
                                </span>
                                <span class="barra-valor">
                                    <?php echo $cant_cat; ?> (<?php echo $porc_cat; ?>%)
                                </span>
                            </div>
                            <div class="barra-pista">
                                <div
                                    class="barra-relleno barra-azul"
                                    style="width: <?php echo $porc_cat; ?>%;"
                                ></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>
    </div>
</section>

<!-- BLOQUE 3: RANKING DE GUÍAS MEJOR VALORADAS -->
<section class="bloque-tabla">
    <h3>Ranking de Guías Mejor Valoradas (Top 10)</h3>

    <?php if (empty($ranking_guias)): ?>
        <div class="estado-vacio">
            <p>Todavía no hay guías publicadas para elaborar el ranking.</p>
        </div>
    <?php else: ?>
        <div class="tabla-responsive">
            <table class="tabla-datos">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Título de la guía</th>
                        <th>Categoría</th>
                        <th>Autor</th>
                        <th>Valoración media</th>
                        <th>Votos</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $posicion = 1; ?>
                    <?php foreach ($ranking_guias as $guia): ?>
                        <?php
                        $media = (float) $guia['media_estrellas'];
                        $votos = (int) $guia['total_votos'];
                        ?>
                        <tr>
                            <td><strong><?php echo $posicion++; ?></strong></td>
                            <td>
                                <a href="<?php echo BASE_URL; ?>guias/ver.php?id=<?php echo (int) $guia['id']; ?>">
                                    <strong><?php echo htmlspecialchars($guia['titulo']); ?></strong>
                                </a>
                            </td>
                            <td>
                                <span class="badge-categoria">
                                    <?php echo htmlspecialchars($guia['nombre_categoria']); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($guia['nombre_autor']); ?></td>
                            <td>
                                <?php if ($votos > 0): ?>
                                    <span class="estrellas-doradas"><?php echo renderizar_estrellas($media); ?></span>
                                    <strong><?php echo number_format($media, 1); ?> / 5</strong>
                                <?php else: ?>
                                    <span class="subtitulo-modulo">Sin votos</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge-contador"><?php echo $votos; ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- BLOQUE 4: EQUIPAMIENTO MÁS POPULAR EN LOS ARSENALES -->
<section class="bloque-tabla">
    <h3>Equipamiento Más Popular en los Arsenales</h3>

    <?php if (empty($equipo_popular)): ?>
        <div class="estado-vacio">
            <p>Ningún jugador ha registrado equipamiento en su Arsenal todavía.</p>
        </div>
    <?php else: ?>
        <div class="tabla-responsive">
            <table class="tabla-datos">
                <thead>
                    <tr>
                        <th>Objeto</th>
                        <th>Tipo</th>
                        <th>Jugadores</th>
                        <th>Media de Formas</th>
                        <th>Popularidad relativa</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($equipo_popular as $item): ?>
                        <?php
                        $clase_tipo = $clases_tipo[$item['tipo']] ?? 'tipo-companero';
                        $registros  = (int) $item['total_registros'];
                        $ancho_bar  = round(($registros / $max_registros_equipo) * 100, 1);
                        ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($item['nombre_objeto']); ?></strong></td>
                            <td>
                                <span class="badge-tipo <?php echo htmlspecialchars($clase_tipo); ?>">
                                    <?php echo htmlspecialchars($item['tipo']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge-contador">
                                    <?php echo (int) $item['total_jugadores']; ?>
                                </span>
                            </td>
                            <td><?php echo number_format((float) $item['media_formas'], 1); ?></td>
                            <td class="celda-barra">
                                <div class="barra-pista barra-compacta">
                                    <div
                                        class="barra-relleno barra-dorada"
                                        style="width: <?php echo $ancho_bar; ?>%;"
                                    ></div>
                                </div>
                                <span class="texto-barra-compacta"><?php echo $registros; ?> reg.</span>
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