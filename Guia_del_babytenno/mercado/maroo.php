<?php
// =======================================================
// ARCHIVO: mercado/maroo.php
// FUNCIÓN: Cotizador de Platinum en tiempo real ("Mercado de Maroo")
//          conectado en backend puro con cURL a la API pública
//          de Warframe Market (sin JavaScript).
// PERMISOS: Todos los roles logueados (babytenno, cefalon, lotus).
// =======================================================

// 1. Control de acceso ANTES de imprimir HTML
require_once '../config/auth.php';
requerir_login();

// -------------------------------------------------------
// 2. FUNCIONES AUXILIARES PARA LA API Y cURL
// -------------------------------------------------------

/**
 * Convierte el nombre escrito por el usuario al formato "slug"
 * que exige la URL de Warframe Market.
 * Ejemplo: "Wisp Prime Set" -> "wisp_prime_set"
 */
function normalizar_slug_objeto(string $texto): string
{
    $slug = strtolower(trim($texto));
    // Reemplazamos espacios y guiones medios por guiones bajos
    $slug = preg_replace('/[\s\-]+/', '_', $slug);
    // Eliminamos cualquier carácter extraño que no sea letra, número o guion bajo
    $slug = preg_replace('/[^a-z0-9_]/', '', $slug);
    return trim($slug, '_');
}

/**
 * Ejecuta una petición HTTP GET usando cURL en PHP y devuelve
 * el código HTTP, el cuerpo recibido y el posible error de red.
 */
function peticion_curl_json(string $url, string $plataforma): array
{
    // Paso 1: Inicializamos el manejador de cURL apuntando a la URL de la API
    $ch = curl_init($url);

    // Paso 2: Configuramos las opciones de la petición
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,  // Devuelve la respuesta como string en vez de imprimirla
        CURLOPT_FOLLOWLOCATION => true,  // Sigue redirecciones HTTP si el servidor las envía
        CURLOPT_CONNECTTIMEOUT => 5,     // Máximo 5 segundos esperando conexión
        CURLOPT_TIMEOUT        => 10,    // Máximo 10 segundos para completar la descarga
        CURLOPT_SSL_VERIFYPEER => true,  // Valida el certificado HTTPS del servidor remoto
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'Platform: ' . $plataforma,
            'Language: en',
            'User-Agent: GuiaDelBabytenno/1.0 (Proyecto PHP Academico)'
        ]
    ]);

    // Paso 3: Ejecutamos la petición y recogemos metadatos
    $respuesta   = curl_exec($ch);
    $codigo_http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error_num   = curl_errno($ch);
    $error_msg   = curl_error($ch);

    // Paso 4: Cerramos la sesión cURL para liberar memoria
    curl_close($ch);

    return [
        'body'      => $respuesta,
        'http_code' => $codigo_http,
        'errno'     => $error_num,
        'error'     => $error_msg
    ];
}

/**
 * Consulta las órdenes activas de un objeto en Warframe Market.
 * Intenta primero el endpoint oficial v2 y, si no responde 200,
 * usa v1 como respaldo para garantizar compatibilidad.
 */
function consultar_warframe_market(string $slug, string $plataforma): array
{
    // Comprobamos que la extensión cURL esté habilitada en PHP
    if (!function_exists('curl_init')) {
        return [
            'ok'    => false,
            'error' => 'La extensión cURL de PHP no está activada en este servidor local.'
        ];
    }

    // Intento 1: API v2 de Warframe Market
    $url_v2 = 'https://api.warframe.market/v2/orders/item/' . rawurlencode($slug);
    $res_v2 = peticion_curl_json($url_v2, $plataforma);

    // Si hay un fallo de red o SSL (código HTTP 0), informamos de inmediato
    if ($res_v2['body'] === false || $res_v2['errno'] !== 0) {
        $detalle = ($res_v2['errno'] === 60)
            ? 'Error de certificado SSL en PHP local (cURL #60). Revisa curl.cainfo en tu php.ini.'
            : 'No se pudo conectar con Warframe Market (' . $res_v2['error'] . ').';

        return ['ok' => false, 'error' => $detalle];
    }

    // Procesamos respuesta válida de API v2
    if ($res_v2['http_code'] === 200) {
        $json = json_decode($res_v2['body'], true);

        if (is_array($json) && isset($json['data']) && is_array($json['data'])) {
            $ordenes = [];
            foreach ($json['data'] as $orden) {
                $ordenes[] = [
                    'tipo'       => $orden['type'] ?? '',
                    'platinum'   => (int) ($orden['platinum'] ?? 0),
                    'cantidad'   => (int) ($orden['quantity'] ?? 1),
                    'visible'    => (bool) ($orden['visible'] ?? true),
                    'rango'      => isset($orden['rank']) ? (int) $orden['rank'] : null,
                    'vendedor'   => $orden['user']['ingameName'] ?? 'Desconocido',
                    'estado'     => $orden['user']['status'] ?? 'offline',
                    'reputacion' => (int) ($orden['user']['reputation'] ?? 0)
                ];
            }
            return ['ok' => true, 'ordenes' => $ordenes, 'version_api' => 'v2'];
        }
    }

    // Intento 2 (respaldo): API v1 de Warframe Market
    $url_v1 = 'https://api.warframe.market/v1/items/' . rawurlencode($slug) . '/orders';
    $res_v1 = peticion_curl_json($url_v1, $plataforma);

    if ($res_v1['http_code'] === 200 && $res_v1['body'] !== false) {
        $json = json_decode($res_v1['body'], true);

        if (is_array($json) && isset($json['payload']['orders']) && is_array($json['payload']['orders'])) {
            $ordenes = [];
            foreach ($json['payload']['orders'] as $orden) {
                $ordenes[] = [
                    'tipo'       => $orden['order_type'] ?? '',
                    'platinum'   => (int) ($orden['platinum'] ?? 0),
                    'cantidad'   => (int) ($orden['quantity'] ?? 1),
                    'visible'    => (bool) ($orden['visible'] ?? true),
                    'rango'      => isset($orden['mod_rank']) ? (int) $orden['mod_rank'] : null,
                    'vendedor'   => $orden['user']['ingame_name'] ?? 'Desconocido',
                    'estado'     => $orden['user']['status'] ?? 'offline',
                    'reputacion' => (int) ($orden['user']['reputation'] ?? 0)
                ];
            }
            return ['ok' => true, 'ordenes' => $ordenes, 'version_api' => 'v1'];
        }
    }

    // Si ambos endpoints devolvieron 404, el objeto no existe con ese nombre
    if ($res_v2['http_code'] === 404 || $res_v1['http_code'] === 404) {
        return [
            'ok'    => false,
            'error' => 'Objeto no encontrado en Warframe Market. Recuerda escribir el nombre exacto en inglés (ej: Wisp Prime Set, Serration o Adaptation).'
        ];
    }

    return [
        'ok'    => false,
        'error' => 'Warframe Market no ha respondido correctamente en este momento (HTTP ' . $res_v2['http_code'] . '). Inténtalo de nuevo en unos segundos.'
    ];
}

// -------------------------------------------------------
// 3. LECTURA DE PARÁMETROS GET Y PROCESAMIENTO DE RESULTADOS
// -------------------------------------------------------
$plataformas_validas = [
    'pc'     => 'PC (Crossplay)',
    'ps4'    => 'PlayStation',
    'xbox'   => 'Xbox',
    'switch' => 'Nintendo Switch'
];

// Accesos rápidos sin JavaScript para probar objetos populares al instante
$ejemplos_populares = [
    'Wisp Prime Set',
    'Volt Prime Set',
    'Gauss Prime Set',
    'Rhino Prime Set',
    'Serration',
    'Adaptation'
];

$busqueda_texto = trim($_GET['item'] ?? '');
$plataforma     = $_GET['plataforma'] ?? 'pc';

// Lista blanca estricta para la plataforma
if (!array_key_exists($plataforma, $plataformas_validas)) {
    $plataforma = 'pc';
}

$slug_buscado    = '';
$error_api       = '';
$consulta_hecha  = false;
$version_usada   = '';
$ordenes_activas = [];
$mejores_ofertas = [];
$precio_minimo   = 0;
$precio_medio    = 0.0;
$precio_max_top  = 0;

if ($busqueda_texto !== '') {
    $consulta_hecha = true;
    $slug_buscado   = normalizar_slug_objeto($busqueda_texto);

    if ($slug_buscado === '') {
        $error_api = 'Introduce un nombre de objeto válido usando letras o números.';
    } else {
        $resultado_api = consultar_warframe_market($slug_buscado, $plataforma);

        if (!$resultado_api['ok']) {
            $error_api = $resultado_api['error'];
        } else {
            $version_usada = $resultado_api['version_api'];

            // Filtramos solo órdenes visibles de VENTA ('sell') con vendedor EN JUEGO ('ingame')
            foreach ($resultado_api['ordenes'] as $orden) {
                if (
                    $orden['tipo'] === 'sell' &&
                    $orden['visible'] === true &&
                    $orden['estado'] === 'ingame' &&
                    $orden['platinum'] > 0
                ) {
                    $ordenes_activas[] = $orden;
                }
            }

            // Ordenamos de menor a mayor precio en Platinum
            usort($ordenes_activas, function (array $a, array $b): int {
                return $a['platinum'] <=> $b['platinum'];
            });

            // Calculamos métricas reales si hay al menos un vendedor en juego
            if (!empty($ordenes_activas)) {
                // Tomamos las 10 ofertas más baratas para la tabla y la media realista
                // (evita que un vendedor que pida 9999 Platinum distorsione la media)
                $mejores_ofertas = array_slice($ordenes_activas, 0, 10);

                $precio_minimo = $mejores_ofertas[0]['platinum'];
                $suma_top      = 0;

                foreach ($mejores_ofertas as $oferta) {
                    $suma_top += $oferta['platinum'];
                    if ($oferta['platinum'] > $precio_max_top) {
                        $precio_max_top = $oferta['platinum'];
                    }
                }

                $precio_medio = $suma_top / count($mejores_ofertas);
            }
        }
    }
}

// Nombre formateado para mostrar en pantalla y en el comando de susurro
$nombre_bonito = ($slug_buscado !== '')
    ? ucwords(str_replace('_', ' ', $slug_buscado))
    : '';

// 4. Cargamos la cabecera dinámica
$titulo_pagina = 'Mercado de Maroo';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Mercado de Maroo (Cotizador de Platinum)</h2>
        <p class="subtitulo-modulo">
            Consulta precios reales en directo desde la API pública de <strong>Warframe Market</strong> mediante cURL en PHP puro.
        </p>
    </div>
    <div class="acciones-modulo">
        <a href="<?php echo BASE_URL; ?>acces.php" class="btn-secundario">Volver al Panel</a>
    </div>
</section>

<!-- BUSCADOR DEL MERCADO (GET - SIN JAVASCRIPT) -->
<section class="buscador-mercado">
    <form action="<?php echo BASE_URL; ?>mercado/maroo.php" method="GET" class="form-mercado">
        <div class="campo-filtro">
            <label for="item">Objeto o pieza Prime (en inglés):</label>
            <input
                type="text"
                id="item"
                name="item"
                required
                placeholder="Ej: Wisp Prime Set, Serration, Adaptation, Rhino Prime Blueprint..."
                value="<?php echo htmlspecialchars($busqueda_texto); ?>"
            >
        </div>

        <div class="campo-filtro">
            <label for="plataforma">Plataforma:</label>
            <select id="plataforma" name="plataforma">
                <?php foreach ($plataformas_validas as $clave_plat => $etiqueta_plat): ?>
                    <option
                        value="<?php echo htmlspecialchars($clave_plat); ?>"
                        <?php echo ($clave_plat === $plataforma) ? 'selected' : ''; ?>
                    >
                        <?php echo htmlspecialchars($etiqueta_plat); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="acciones-filtro-usuarios">
            <button type="submit" class="btn-primario">Consultar Precio</button>
            <?php if ($consulta_hecha): ?>
                <a href="<?php echo BASE_URL; ?>mercado/maroo.php" class="btn-secundario">Limpiar</a>
            <?php endif; ?>
        </div>
    </form>

    <!-- ACCESOS RÁPIDOS DE EJEMPLO (ENLACES GET PUROS) -->
    <div class="chips-ejemplos">
        <span class="etiqueta-chips">Búsquedas rápidas:</span>
        <?php foreach ($ejemplos_populares as $ejemplo): ?>
            <a
                href="<?php echo BASE_URL; ?>mercado/maroo.php?item=<?php echo urlencode($ejemplo); ?>&plataforma=<?php echo urlencode($plataforma); ?>"
                class="chip-objeto"
            >
                <?php echo htmlspecialchars($ejemplo); ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<?php if (!$consulta_hecha): ?>
    <!-- PANTALLA INICIAL ANTES DE BUSCAR -->
    <section class="estado-vacio">
        <p>
            Escribe el nombre en inglés de cualquier Warframe Prime, arma o Mod (o pulsa una búsqueda rápida arriba)
            para consultar las mejores ofertas de jugadores conectados ahora mismo.
        </p>
    </section>

<?php elseif ($error_api !== ''): ?>
    <!-- GESTIÓN AMIGABLE DE ERRORES DE API / 404 / RED -->
    <section class="aviso-error-mercado">
        <h3>No se han podido obtener cotizaciones</h3>
        <p><?php echo htmlspecialchars($error_api); ?></p>
        <?php if ($slug_buscado !== ''): ?>
            <p class="subtitulo-modulo">
                Slug consultado en la API: <code><?php echo htmlspecialchars($slug_buscado); ?></code>
            </p>
        <?php endif; ?>
    </section>

<?php elseif (empty($ordenes_activas)): ?>
    <!-- EL OBJETO EXISTE PERO NO HAY VENDEDORES CONECTADOS EN JUEGO -->
    <section class="estado-vacio">
        <h3><?php echo htmlspecialchars($nombre_bonito); ?></h3>
        <p>
            El objeto existe en Warframe Market (<code><?php echo htmlspecialchars($slug_buscado); ?></code>),
            pero ahora mismo no hay ningún vendedor conectado dentro del juego en
            <strong><?php echo htmlspecialchars($plataformas_validas[$plataforma]); ?></strong>.
        </p>
    </section>

<?php else: ?>
    <!-- RESUMEN DE COTIZACIÓN EN PLATINUM -->
    <section class="bloque-panel">
        <div class="cabecera-cotizacion">
            <h3>Cotización en directo: <?php echo htmlspecialchars($nombre_bonito); ?></h3>
            <span class="meta-api">
                Plataforma: <strong><?php echo htmlspecialchars($plataformas_validas[$plataforma]); ?></strong>
                &middot; Slug: <code><?php echo htmlspecialchars($slug_buscado); ?></code>
                &middot; API <?php echo htmlspecialchars($version_usada); ?>
            </span>
        </div>

        <div class="grid-metricas">
            <article class="tarjeta-metrica metrica-admin">
                <span class="numero-metrica"><?php echo $precio_minimo; ?> PL</span>
                <span class="etiqueta-metrica">Precio mínimo ahora</span>
            </article>

            <article class="tarjeta-metrica metrica-mod">
                <span class="numero-metrica"><?php echo number_format($precio_medio, 1); ?> PL</span>
                <span class="etiqueta-metrica">Precio medio (Top <?php echo count($mejores_ofertas); ?>)</span>
            </article>

            <article class="tarjeta-metrica">
                <span class="numero-metrica"><?php echo count($ordenes_activas); ?></span>
                <span class="etiqueta-metrica">Vendedores en juego</span>
            </article>

            <article class="tarjeta-metrica">
                <span class="numero-metrica"><?php echo $precio_minimo; ?> - <?php echo $precio_max_top; ?> PL</span>
                <span class="etiqueta-metrica">Rango Top <?php echo count($mejores_ofertas); ?></span>
            </article>
        </div>
    </section>

    <!-- TABLA DE LAS 10 MEJORES OFERTAS EN JUEGO -->
    <section class="bloque-tabla">
        <h3>Top <?php echo count($mejores_ofertas); ?> ofertas más baratas (vendedores en juego)</h3>

        <div class="tabla-responsive">
            <table class="tabla-datos">
                <thead>
                    <tr>
                        <th>Vendedor</th>
                        <th>Precio</th>
                        <th>Cantidad</th>
                        <th>Rango</th>
                        <th>Reputación</th>
                        <th>Mensaje para el chat del juego</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mejores_ofertas as $oferta): ?>
                        <?php
                        $susurro = '/w ' . $oferta['vendedor']
                            . ' Hi! I want to buy: "' . $nombre_bonito
                            . '" for ' . $oferta['platinum'] . ' platinum. (warframe.market)';
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($oferta['vendedor']); ?></strong>
                                <span class="badge-ingame">EN JUEGO</span>
                            </td>
                            <td>
                                <span class="badge-platinum"><?php echo $oferta['platinum']; ?> PL</span>
                            </td>
                            <td><?php echo $oferta['cantidad']; ?></td>
                            <td>
                                <?php echo ($oferta['rango'] !== null) ? ('Rango ' . $oferta['rango']) : '—'; ?>
                            </td>
                            <td>
                                <span class="badge-contador"><?php echo $oferta['reputacion']; ?></span>
                            </td>
                            <td>
                                <code class="codigo-susurro"><?php echo htmlspecialchars($susurro); ?></code>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>