<?php
// =======================================================
// ARCHIVO: arsenal/inspeccionar.php
// FUNCIÓN: Ficha de inspección y configurador de builds estilo
//          Overframe (huecos reales, polaridades, costes y
//          Reactor/Catalizador Orokin) en PHP puro sin JS.
// PERMISOS: Todos los roles logueados (solo sobre su propio equipo).
// =======================================================

// 1. Control de acceso ANTES de enviar cualquier HTML
require_once '../config/auth.php';
requerir_login();

$usuario_id = (int) $_SESSION['usuario_id'];

// -------------------------------------------------------
// 2. REGLAS FIELES AL JUEGO (HUECOS, POLARIDADES Y CÁLCULO)
// -------------------------------------------------------

// Diccionario de huecos permitidos según el tipo de objeto del ENUM de arsenal
$esquemas_por_tipo = [
    'Warframe' => [
        'aura'   => 1,
        'exilus' => 1,
        'mod'    => 8,
        'arcano' => 2
    ],
    'Arma Primaria' => [
        'exilus' => 1,
        'mod'    => 8,
        'arcano' => 1
    ],
    'Arma Secundaria' => [
        'exilus' => 1,
        'mod'    => 8,
        'arcano' => 1
    ],
    'Cuerpo a Cuerpo' => [
        'guardia' => 1,
        'exilus'  => 1,
        'mod'     => 8,
        'arcano'  => 1
    ],
    'Compañero' => [
        'mod' => 10
    ]
];

// Etiquetas legibles de cada tipo de hueco
$etiquetas_hueco = [
    'aura'    => 'Aura',
    'guardia' => 'Guardia',
    'exilus'  => 'Exilus',
    'mod'     => 'Mod',
    'arcano'  => 'Arcano'
];

// Listas blancas de polaridades (coinciden con los ENUM de arsenal_builds)
$polaridades_hueco = [
    'Ninguna'   => 'Sin polaridad',
    'Madurai'   => 'Madurai (V)',
    'Vazarin'   => 'Vazarin (D)',
    'Naramon'   => 'Naramon (-)',
    'Zenurik'   => 'Zenurik (=)',
    'Unairu'    => 'Unairu (R)',
    'Penjaga'   => 'Penjaga (Y)',
    'Umbra'     => 'Umbra (U)',
    'Universal' => 'Universal (✦)'
];

$polaridades_mod = [
    'Ninguna' => 'Sin polaridad',
    'Madurai' => 'Madurai (V)',
    'Vazarin' => 'Vazarin (D)',
    'Naramon' => 'Naramon (-)',
    'Zenurik' => 'Zenurik (=)',
    'Unairu'  => 'Unairu (R)',
    'Penjaga' => 'Penjaga (Y)',
    'Umbra'   => 'Umbra (U)'
];

// Símbolos cortos para mostrar dentro de las tarjetas del tablero
$simbolos_polaridad = [
    'Ninguna'   => '',
    'Madurai'   => 'V',
    'Vazarin'   => 'D',
    'Naramon'   => '-',
    'Zenurik'   => '=',
    'Unairu'    => 'R',
    'Penjaga'   => 'Y',
    'Umbra'     => 'U',
    'Universal' => '✦'
];

/**
 * Comprueba si un hueco y su posición son válidos para el esquema del objeto.
 */
function es_hueco_valido(array $esquema, string $tipo_hueco, int $posicion): bool
{
    if (!isset($esquema[$tipo_hueco])) {
        return false;
    }
    return ($posicion >= 1 && $posicion <= $esquema[$tipo_hueco]);
}

/**
 * Calcula el coste efectivo (o bonificación en Aura/Guardia) aplicando
 * las reglas reales de coincidencia y penalización de polaridades.
 * Devuelve ['valor' => int, 'estado' => 'neutro'|'coincide'|'penaliza'].
 */
function calcular_coste_efectivo(string $tipo_hueco, int $coste_base, string $pol_hueco, string $pol_mod): array
{
    if ($tipo_hueco === 'arcano') {
        return ['valor' => 0, 'estado' => 'neutro'];
    }

    // Aura y Guardia SUMAN capacidad máxima al objeto
    if ($tipo_hueco === 'aura' || $tipo_hueco === 'guardia') {
        if ($pol_hueco === 'Ninguna' || $pol_mod === 'Ninguna') {
            return ['valor' => $coste_base, 'estado' => 'neutro'];
        }
        if ($pol_hueco === 'Universal' || $pol_hueco === $pol_mod) {
            return ['valor' => $coste_base * 2, 'estado' => 'coincide'];
        }
        // Polaridad distinta en Aura/Guardia: reduce la bonificación un 25 % redondeado
        $penalizado = max(0, $coste_base - (int) round($coste_base * 0.25));
        return ['valor' => $penalizado, 'estado' => 'penaliza'];
    }

    // Mods y Exilus CONSUMEN capacidad
    if ($pol_hueco === 'Ninguna' || $pol_mod === 'Ninguna') {
        return ['valor' => $coste_base, 'estado' => 'neutro'];
    }
    if ($pol_hueco === 'Universal' || $pol_hueco === $pol_mod) {
        // Coincidencia o hueco Universal: mitad de coste redondeado hacia arriba
        return ['valor' => (int) ceil($coste_base / 2), 'estado' => 'coincide'];
    }
    // Polaridad distinta: +25 % redondeado
    return ['valor' => (int) round($coste_base * 1.25), 'estado' => 'penaliza'];
}

// -------------------------------------------------------
// 3. OBTENER EL OBJETO Y VERIFICAR PROPIEDAD DEL USUARIO
// -------------------------------------------------------
$id_arsenal = ($_SERVER['REQUEST_METHOD'] === 'POST')
    ? (int) ($_POST['id_arsenal'] ?? 0)
    : (int) ($_GET['id'] ?? 0);

if ($id_arsenal <= 0) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=arsenal/mi_arsenal.php');
    exit;
}

$sql_obj = "SELECT id, tipo, nombre_objeto, maestria_req, formas_instaladas,
                   tiene_catalizador, fecha_adquisicion
            FROM arsenal
            WHERE id = ? AND id_usuario = ?";
$stmt_obj = mysqli_prepare($conexion, $sql_obj);

if (!$stmt_obj) {
    header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=arsenal/mi_arsenal.php');
    exit;
}

mysqli_stmt_bind_param($stmt_obj, 'ii', $id_arsenal, $usuario_id);
mysqli_stmt_execute($stmt_obj);
$res_obj = mysqli_stmt_get_result($stmt_obj);
$objeto  = mysqli_fetch_assoc($res_obj);
mysqli_stmt_close($stmt_obj);

// Si el objeto no existe o pertenece a otro jugador, bloqueamos el acceso
if (!$objeto) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=arsenal/mi_arsenal.php');
    exit;
}

$esquema_actual = $esquemas_por_tipo[$objeto['tipo']] ?? ['mod' => 8];
$ruta_volver    = 'arsenal/inspeccionar.php?id=' . $id_arsenal;

// -------------------------------------------------------
// 4. PROCESAMIENTO DE ACCIONES DE BUILD (POST)
// -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    // ---------------------------------------------------
    // ACCIÓN A: ACTIVAR / DESACTIVAR REACTOR O CATALIZADOR OROKIN
    // ---------------------------------------------------
    if ($accion === 'toggle_catalizador') {
        $nuevo_estado = ((int) $objeto['tiene_catalizador'] === 1) ? 0 : 1;

        $stmt_cat = mysqli_prepare(
            $conexion,
            "UPDATE arsenal SET tiene_catalizador = ? WHERE id = ? AND id_usuario = ?"
        );
        if (!$stmt_cat) {
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=' . $ruta_volver);
            exit;
        }

        mysqli_stmt_bind_param($stmt_cat, 'iii', $nuevo_estado, $id_arsenal, $usuario_id);

        if (mysqli_stmt_execute($stmt_cat)) {
            mysqli_stmt_close($stmt_cat);
            header('Location: ' . BASE_URL . $ruta_volver . '&msg=catalizador');
            exit;
        } else {
            mysqli_stmt_close($stmt_cat);
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=' . $ruta_volver);
            exit;
        }

    // ---------------------------------------------------
    // ACCIÓN B: GUARDAR (INSERTAR O ACTUALIZAR) UN HUECO DE LA BUILD
    // ---------------------------------------------------
    } elseif ($accion === 'guardar_hueco') {
        $tipo_hueco      = $_POST['tipo_hueco'] ?? '';
        $posicion        = (int) ($_POST['posicion'] ?? 0);
        $nombre_mod      = trim($_POST['nombre_mod'] ?? '');
        $rango_raw       = $_POST['rango'] ?? '';
        $coste_raw       = $_POST['coste_base'] ?? '0';
        $pol_hueco       = $_POST['polaridad_hueco'] ?? 'Ninguna';
        $pol_mod         = $_POST['polaridad_mod'] ?? 'Ninguna';

        // Validación 1: Hueco y posición dentro de los límites reales del tipo de equipo
        if (!es_hueco_valido($esquema_actual, $tipo_hueco, $posicion)) {
            header('Location: ' . BASE_URL . 'error.php?codigo=hueco_invalido&volver=' . $ruta_volver);
            exit;
        }

        // Validación 2: Nombre obligatorio y longitud máxima
        if ($nombre_mod === '' || strlen($nombre_mod) > 100) {
            header('Location: ' . BASE_URL . 'error.php?codigo=campos_vacios&volver=' . $ruta_volver);
            exit;
        }

        // Validación 3: Rango numérico (Arcanos: 0-5, Mods/Aura/Guardia/Exilus: 0-10)
        $rango_max = ($tipo_hueco === 'arcano') ? 5 : 10;
        $rango     = filter_var($rango_raw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => $rango_max]
        ]);

        if ($rango === false) {
            header('Location: ' . BASE_URL . 'error.php?codigo=formato_numero&volver=' . $ruta_volver);
            exit;
        }

        // Validación 4: Coste y polaridades (los Arcanos nunca consumen capacidad ni tienen polaridad)
        if ($tipo_hueco === 'arcano') {
            $coste_base = 0;
            $pol_hueco  = 'Ninguna';
            $pol_mod    = 'Ninguna';
        } else {
            $coste_base = filter_var($coste_raw, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => 20]
            ]);

            if ($coste_base === false) {
                header('Location: ' . BASE_URL . 'error.php?codigo=formato_numero&volver=' . $ruta_volver);
                exit;
            }

            if (
                !array_key_exists($pol_hueco, $polaridades_hueco) ||
                !array_key_exists($pol_mod, $polaridades_mod)
            ) {
                header('Location: ' . BASE_URL . 'error.php?codigo=polaridad_invalida&volver=' . $ruta_volver);
                exit;
            }
        }

        // Comprobamos si ya existe un registro en ese hueco exacto (UNIQUE id_arsenal + tipo_hueco + posicion)
        $stmt_ex = mysqli_prepare(
            $conexion,
            "SELECT id FROM arsenal_builds WHERE id_arsenal = ? AND tipo_hueco = ? AND posicion = ?"
        );
        if (!$stmt_ex) {
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=' . $ruta_volver);
            exit;
        }

        mysqli_stmt_bind_param($stmt_ex, 'isi', $id_arsenal, $tipo_hueco, $posicion);
        mysqli_stmt_execute($stmt_ex);
        $res_ex   = mysqli_stmt_get_result($stmt_ex);
        $fila_ex  = mysqli_fetch_assoc($res_ex);
        mysqli_stmt_close($stmt_ex);

        if ($fila_ex) {
            // El hueco ya estaba ocupado -> actualizamos su Mod/Arcano y polaridades
            $id_build = (int) $fila_ex['id'];
            $sql_upd  = "UPDATE arsenal_builds
                         SET polaridad_hueco = ?, nombre_mod = ?, rango = ?, coste_base = ?, polaridad_mod = ?
                         WHERE id = ? AND id_arsenal = ?";
            $stmt_save = mysqli_prepare($conexion, $sql_upd);

            if (!$stmt_save) {
                header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=' . $ruta_volver);
                exit;
            }

            mysqli_stmt_bind_param(
                $stmt_save,
                'ssiisii',
                $pol_hueco,
                $nombre_mod,
                $rango,
                $coste_base,
                $pol_mod,
                $id_build,
                $id_arsenal
            );
        } else {
            // El hueco estaba vacío -> insertamos un nuevo registro en arsenal_builds
            $sql_ins  = "INSERT INTO arsenal_builds
                         (id_arsenal, tipo_hueco, posicion, polaridad_hueco, nombre_mod, rango, coste_base, polaridad_mod)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt_save = mysqli_prepare($conexion, $sql_ins);

            if (!$stmt_save) {
                header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=' . $ruta_volver);
                exit;
            }

            mysqli_stmt_bind_param(
                $stmt_save,
                'isissiis',
                $id_arsenal,
                $tipo_hueco,
                $posicion,
                $pol_hueco,
                $nombre_mod,
                $rango,
                $coste_base,
                $pol_mod
            );
        }

        if (mysqli_stmt_execute($stmt_save)) {
            mysqli_stmt_close($stmt_save);
            // Patrón Post-Redirect-Get para evitar reenvíos al pulsar F5
            header('Location: ' . BASE_URL . $ruta_volver . '&msg=hueco_guardado');
            exit;
        } else {
            mysqli_stmt_close($stmt_save);
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=' . $ruta_volver);
            exit;
        }

    // ---------------------------------------------------
    // ACCIÓN C: QUITAR UN MOD / ARCANO DE UN HUECO CONCRETO
    // ---------------------------------------------------
    } elseif ($accion === 'quitar_hueco') {
        $tipo_hueco = $_POST['tipo_hueco'] ?? '';
        $posicion   = (int) ($_POST['posicion'] ?? 0);

        if (!es_hueco_valido($esquema_actual, $tipo_hueco, $posicion)) {
            header('Location: ' . BASE_URL . 'error.php?codigo=hueco_invalido&volver=' . $ruta_volver);
            exit;
        }

        $stmt_del = mysqli_prepare(
            $conexion,
            "DELETE FROM arsenal_builds WHERE id_arsenal = ? AND tipo_hueco = ? AND posicion = ?"
        );
        if (!$stmt_del) {
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=' . $ruta_volver);
            exit;
        }

        mysqli_stmt_bind_param($stmt_del, 'isi', $id_arsenal, $tipo_hueco, $posicion);

        if (mysqli_stmt_execute($stmt_del)) {
            mysqli_stmt_close($stmt_del);
            header('Location: ' . BASE_URL . $ruta_volver . '&msg=hueco_quitado');
            exit;
        } else {
            mysqli_stmt_close($stmt_del);
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=' . $ruta_volver);
            exit;
        }

    } else {
        header('Location: ' . BASE_URL . 'error.php?codigo=metodo_invalido&volver=' . $ruta_volver);
        exit;
    }
}

// -------------------------------------------------------
// 5. CARGA DE LA BUILD ACTUAL Y CÁLCULO REAL DE CAPACIDAD
// -------------------------------------------------------
// Indexamos los huecos ocupados por clave "tipo_hueco:posicion" (ej. "mod:3")
$build_por_hueco = [];
$stmt_build = mysqli_prepare(
    $conexion,
    "SELECT id, tipo_hueco, posicion, polaridad_hueco, nombre_mod, rango, coste_base, polaridad_mod
     FROM arsenal_builds
     WHERE id_arsenal = ?
     ORDER BY tipo_hueco ASC, posicion ASC"
);

if ($stmt_build) {
    mysqli_stmt_bind_param($stmt_build, 'i', $id_arsenal);
    mysqli_stmt_execute($stmt_build);
    $res_build = mysqli_stmt_get_result($stmt_build);

    while ($fila_b = mysqli_fetch_assoc($res_build)) {
        $clave = $fila_b['tipo_hueco'] . ':' . (int) $fila_b['posicion'];
        $build_por_hueco[$clave] = $fila_b;
    }
    mysqli_stmt_close($stmt_build);
}

// Capacidad base: 30 sin mejora, 60 con Reactor/Catalizador Orokin
$tiene_catalizador = ((int) $objeto['tiene_catalizador'] === 1);
$nombre_mejora     = ($objeto['tipo'] === 'Warframe' || $objeto['tipo'] === 'Compañero')
    ? 'Reactor Orokin'
    : 'Catalizador Orokin';

$capacidad_base   = $tiene_catalizador ? 60 : 30;
$bonus_aura       = 0;
$capacidad_usada  = 0;

foreach ($build_por_hueco as $clave => $datos_mod) {
    $calc = calcular_coste_efectivo(
        $datos_mod['tipo_hueco'],
        (int) $datos_mod['coste_base'],
        $datos_mod['polaridad_hueco'],
        $datos_mod['polaridad_mod']
    );

    // Guardamos el coste calculado para pintarlo directamente en cada tarjeta
    $build_por_hueco[$clave]['coste_efectivo'] = $calc['valor'];
    $build_por_hueco[$clave]['estado_coste']   = $calc['estado'];

    if ($datos_mod['tipo_hueco'] === 'aura' || $datos_mod['tipo_hueco'] === 'guardia') {
        $bonus_aura += $calc['valor'];
    } elseif ($datos_mod['tipo_hueco'] === 'mod' || $datos_mod['tipo_hueco'] === 'exilus') {
        $capacidad_usada += $calc['valor'];
    }
}

$capacidad_maxima    = $capacidad_base + $bonus_aura;
$capacidad_restante  = $capacidad_maxima - $capacidad_usada;
$excede_capacidad    = ($capacidad_restante < 0);
$porcentaje_barra    = ($capacidad_maxima > 0)
    ? min(100, round(($capacidad_usada / $capacidad_maxima) * 100, 1))
    : 0;

// -------------------------------------------------------
// 6. HUECO SELECCIONADO PARA EDITAR / EQUIPAR (GET)
// -------------------------------------------------------
$hueco_sel = $_GET['hueco'] ?? '';
$pos_sel   = (int) ($_GET['pos'] ?? 0);
$datos_sel = null;

if (!es_hueco_valido($esquema_actual, $hueco_sel, $pos_sel)) {
    $hueco_sel = '';
    $pos_sel   = 0;
} else {
    $clave_sel = $hueco_sel . ':' . $pos_sel;
    $datos_sel = $build_por_hueco[$clave_sel] ?? null;
}

// Mensajes de confirmación tras redirección (PRG)
$mensajes_ok = [
    'hueco_guardado' => 'El hueco de la build se ha guardado y la capacidad se ha recalculado.',
    'hueco_quitado'  => 'Se ha vaciado el hueco de la build correctamente.',
    'catalizador'    => 'Se ha actualizado el estado de ' . $nombre_mejora . '.'
];
$aviso_exito = $mensajes_ok[$_GET['msg'] ?? ''] ?? '';

// Clases CSS para las insignias de tipo
$clases_tipo = [
    'Warframe'        => 'tipo-warframe',
    'Arma Primaria'   => 'tipo-primaria',
    'Arma Secundaria' => 'tipo-secundaria',
    'Cuerpo a Cuerpo' => 'tipo-melee',
    'Compañero'       => 'tipo-companero'
];
$clase_tipo = $clases_tipo[$objeto['tipo']] ?? 'tipo-companero';

/**
 * Helper de presentación: pinta una tarjeta de hueco del tablero estilo Overframe.
 */
function renderizar_tarjeta_hueco(
    int $id_arsenal,
    string $tipo_hueco,
    int $posicion,
    ?array $datos,
    bool $esta_seleccionado,
    array $etiquetas_hueco,
    array $simbolos_polaridad
): void {
    $nombre_tipo = $etiquetas_hueco[$tipo_hueco] ?? ucfirst($tipo_hueco);
    $titulo_slot = ($tipo_hueco === 'mod' || $tipo_hueco === 'arcano')
        ? ($nombre_tipo . ' #' . $posicion)
        : $nombre_tipo;

    $url_editar = BASE_URL . 'arsenal/inspeccionar.php?id=' . $id_arsenal
        . '&hueco=' . urlencode($tipo_hueco)
        . '&pos=' . $posicion
        . '#editor-hueco';

    $clases_card = 'hueco-card hueco-' . $tipo_hueco;
    $clases_card .= $datos ? ' hueco-ocupado' : ' hueco-vacio';
    if ($esta_seleccionado) {
        $clases_card .= ' hueco-activo';
    }
    ?>
    <article class="<?php echo htmlspecialchars($clases_card); ?>">
        <div class="hueco-cabecera">
            <span class="hueco-etiqueta"><?php echo htmlspecialchars($titulo_slot); ?></span>

            <?php if ($datos && $tipo_hueco !== 'arcano'): ?>
                <?php
                $signo        = ($tipo_hueco === 'aura' || $tipo_hueco === 'guardia') ? '+' : '';
                $simbolo_mod  = $simbolos_polaridad[$datos['polaridad_mod']] ?? '';
                $clase_coste  = 'coste-' . $datos['estado_coste'];
                ?>
                <span class="badge-coste <?php echo htmlspecialchars($clase_coste); ?>" title="Coste efectivo según polaridad">
                    <?php echo $signo . (int) $datos['coste_efectivo']; ?>
                    <?php if ($simbolo_mod !== ''): ?>
                        <span class="simbolo-pol"><?php echo htmlspecialchars($simbolo_mod); ?></span>
                    <?php endif; ?>
                </span>
            <?php elseif ($datos && $tipo_hueco === 'arcano'): ?>
                <span class="badge-coste coste-arcano">R<?php echo (int) $datos['rango']; ?></span>
            <?php endif; ?>
        </div>

        <?php if ($datos): ?>
            <div class="hueco-cuerpo">
                <strong class="hueco-nombre"><?php echo htmlspecialchars($datos['nombre_mod']); ?></strong>
                <div class="hueco-meta">
                    <span>Rango <?php echo (int) $datos['rango']; ?></span>
                    <?php if ($tipo_hueco !== 'arcano' && $datos['polaridad_hueco'] !== 'Ninguna'): ?>
                        <span class="badge-polaridad-slot" title="Polaridad del hueco (Forma)">
                            Hueco: <?php echo htmlspecialchars($datos['polaridad_hueco']); ?>
                            (<?php echo htmlspecialchars($simbolos_polaridad[$datos['polaridad_hueco']] ?? ''); ?>)
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="hueco-acciones">
                <a href="<?php echo $url_editar; ?>" class="btn-hueco">Editar</a>
                <form action="<?php echo BASE_URL; ?>arsenal/inspeccionar.php" method="POST" class="form-inline-hueco">
                    <input type="hidden" name="accion" value="quitar_hueco">
                    <input type="hidden" name="id_arsenal" value="<?php echo $id_arsenal; ?>">
                    <input type="hidden" name="tipo_hueco" value="<?php echo htmlspecialchars($tipo_hueco); ?>">
                    <input type="hidden" name="posicion" value="<?php echo $posicion; ?>">
                    <button type="submit" class="btn-hueco btn-hueco-peligro">Quitar</button>
                </form>
            </div>
        <?php else: ?>
            <div class="hueco-cuerpo hueco-cuerpo-vacio">
                <span class="texto-hueco-vacio">Hueco libre</span>
            </div>
            <div class="hueco-acciones">
                <a href="<?php echo $url_editar; ?>" class="btn-hueco btn-hueco-equipar">+ Equipar</a>
            </div>
        <?php endif; ?>
    </article>
    <?php
}

// 7. Cargamos la cabecera dinámica
$titulo_pagina = 'Inspeccionar: ' . $objeto['nombre_objeto'];
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <a href="<?php echo BASE_URL; ?>arsenal/mi_arsenal.php" class="enlace-volver">&larr; Volver a Mi Arsenal</a>
        <div class="titulo-inspeccion">
            <h2><?php echo htmlspecialchars($objeto['nombre_objeto']); ?></h2>
            <span class="badge-tipo <?php echo htmlspecialchars($clase_tipo); ?>">
                <?php echo htmlspecialchars($objeto['tipo']); ?>
            </span>
        </div>
        <p class="subtitulo-modulo">
            Maestría req: <strong>RM <?php echo (int) $objeto['maestria_req']; ?></strong>
            &middot; Formas instaladas: <strong><?php echo (int) $objeto['formas_instaladas']; ?></strong>
            &middot; Adquirido el <?php echo date('d/m/Y', strtotime($objeto['fecha_adquisicion'])); ?>
        </p>
    </div>

    <div class="acciones-modulo">
        <a href="<?php echo BASE_URL; ?>arsenal/editar.php?id=<?php echo $id_arsenal; ?>" class="btn-secundario">
            Editar Datos
        </a>
        <a href="<?php echo BASE_URL; ?>arsenal/mi_arsenal.php" class="btn-secundario">
            Mi Arsenal
        </a>
    </div>
</section>

<?php if ($aviso_exito !== ''): ?>
    <div class="aviso-exito">
        <?php echo htmlspecialchars($aviso_exito); ?>
    </div>
<?php endif; ?>

<!-- PANEL SUPERIOR DE CAPACIDAD Y REACTOR/CATALIZADOR OROKIN -->
<section class="panel-capacidad">
    <div class="capacidad-info-superior">
        <div class="capacidad-numeros">
            <h3>
                Capacidad:
                <span class="<?php echo $excede_capacidad ? 'texto-capacidad-excedida' : 'texto-capacidad-ok'; ?>">
                    <?php echo $capacidad_restante; ?>
                </span>
                / <?php echo $capacidad_maxima; ?> disponible
            </h3>
            <p class="subtitulo-modulo">
                Base: <?php echo $capacidad_base; ?>
                <?php if ($bonus_aura > 0): ?>
                    + <?php echo $bonus_aura; ?> (<?php echo isset($esquema_actual['aura']) ? 'Aura' : 'Guardia'; ?>)
                <?php endif; ?>
                &middot; Usada por Mods/Exilus: <strong><?php echo $capacidad_usada; ?></strong>
            </p>
        </div>

        <!-- Botón POST puro para activar/desactivar Reactor o Catalizador Orokin -->
        <form action="<?php echo BASE_URL; ?>arsenal/inspeccionar.php" method="POST">
            <input type="hidden" name="accion" value="toggle_catalizador">
            <input type="hidden" name="id_arsenal" value="<?php echo $id_arsenal; ?>">
            <button
                type="submit"
                class="btn-orokin <?php echo $tiene_catalizador ? 'orokin-activo' : 'orokin-inactivo'; ?>"
            >
                <?php echo htmlspecialchars($nombre_mejora); ?>:
                <?php echo $tiene_catalizador ? 'INSTALADO (60)' : 'NO INSTALADO (30)'; ?>
            </button>
        </form>
    </div>

    <!-- Barra de progreso de capacidad en CSS puro -->
    <div class="barra-pista barra-capacidad">
        <div
            class="barra-relleno <?php echo $excede_capacidad ? 'barra-excedida' : 'barra-capacidad-ok'; ?>"
            style="width: <?php echo $porcentaje_barra; ?>%;"
        ></div>
    </div>

    <?php if ($excede_capacidad): ?>
        <p class="alerta-capacidad">
            ¡Capacidad superada en <?php echo abs($capacidad_restante); ?> puntos!
            Instala un <?php echo htmlspecialchars($nombre_mejora); ?>, añade polaridades coincidentes (Forma) o reduce el coste de algún Mod.
        </p>
    <?php endif; ?>
</section>

<!-- TABLERO DE BUILD ESTILO OVERFRAME (HTML + CSS GRID PURO) -->
<section class="tablero-overframe">
    <div class="leyenda-tablero">
        <span><strong>Leyenda de costes:</strong></span>
        <span class="badge-coste coste-coincide">Verde = Polaridad coincide</span>
        <span class="badge-coste coste-neutro">Gris = Sin polaridad</span>
        <span class="badge-coste coste-penaliza">Rojo = Polaridad distinta (+25%)</span>
    </div>

    <!-- FILA 1: AURA / GUARDIA + EXILUS (SI EL TIPO DE EQUIPO LOS ADMITE) -->
    <?php if (isset($esquema_actual['aura']) || isset($esquema_actual['guardia']) || isset($esquema_actual['exilus'])): ?>
        <div class="fila-superior-build">
            <?php if (isset($esquema_actual['aura'])): ?>
                <?php
                renderizar_tarjeta_hueco(
                    $id_arsenal,
                    'aura',
                    1,
                    $build_por_hueco['aura:1'] ?? null,
                    ($hueco_sel === 'aura' && $pos_sel === 1),
                    $etiquetas_hueco,
                    $simbolos_polaridad
                );
                ?>
            <?php endif; ?>

            <?php if (isset($esquema_actual['guardia'])): ?>
                <?php
                renderizar_tarjeta_hueco(
                    $id_arsenal,
                    'guardia',
                    1,
                    $build_por_hueco['guardia:1'] ?? null,
                    ($hueco_sel === 'guardia' && $pos_sel === 1),
                    $etiquetas_hueco,
                    $simbolos_polaridad
                );
                ?>
            <?php endif; ?>

            <?php if (isset($esquema_actual['exilus'])): ?>
                <?php
                renderizar_tarjeta_hueco(
                    $id_arsenal,
                    'exilus',
                    1,
                    $build_por_hueco['exilus:1'] ?? null,
                    ($hueco_sel === 'exilus' && $pos_sel === 1),
                    $etiquetas_hueco,
                    $simbolos_polaridad
                );
                ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- FILA 2: REJILLA PRINCIPAL DE MODS (8 EN WARFRAME/ARMAS, 10 EN COMPAÑERO) -->
    <?php
    $total_mods      = $esquema_actual['mod'] ?? 8;
    $clase_grid_mods = ($total_mods === 10) ? 'grid-mods-build grid-mods-companero' : 'grid-mods-build';
    ?>
    <div class="<?php echo $clase_grid_mods; ?>">
        <?php for ($i = 1; $i <= $total_mods; $i++): ?>
            <?php
            renderizar_tarjeta_hueco(
                $id_arsenal,
                'mod',
                $i,
                $build_por_hueco['mod:' . $i] ?? null,
                ($hueco_sel === 'mod' && $pos_sel === $i),
                $etiquetas_hueco,
                $simbolos_polaridad
            );
            ?>
        <?php endfor; ?>
    </div>

    <!-- FILA 3: ARCANOS (2 EN WARFRAME, 1 EN ARMAS, 0 EN COMPAÑERO) -->
    <?php if (isset($esquema_actual['arcano']) && $esquema_actual['arcano'] > 0): ?>
        <div class="fila-arcanos-build">
            <?php for ($a = 1; $a <= $esquema_actual['arcano']; $a++): ?>
                <?php
                renderizar_tarjeta_hueco(
                    $id_arsenal,
                    'arcano',
                    $a,
                    $build_por_hueco['arcano:' . $a] ?? null,
                    ($hueco_sel === 'arcano' && $pos_sel === $a),
                    $etiquetas_hueco,
                    $simbolos_polaridad
                );
                ?>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
</section>

<!-- PANEL INFERIOR: EDITOR DEL HUECO SELECCIONADO (SIN JAVASCRIPT) -->
<section id="editor-hueco" class="caja-formulario-amplia editor-hueco">
    <?php if ($hueco_sel === ''): ?>
        <h3>Configurar huecos de la build</h3>
        <p class="subtitulo-modulo">
            Pulsa <strong>+ Equipar</strong> o <strong>Editar</strong> en cualquier hueco del tablero superior para asignar un Mod, Aura, Guardia, Exilus o Arcano, ajustar su coste base y definir su polaridad.
        </p>
    <?php else: ?>
        <?php
        $es_arcano    = ($hueco_sel === 'arcano');
        $es_aura_guar = ($hueco_sel === 'aura' || $hueco_sel === 'guardia');
        $etiqueta_sel = $etiquetas_hueco[$hueco_sel] ?? ucfirst($hueco_sel);
        if ($hueco_sel === 'mod' || $hueco_sel === 'arcano') {
            $etiqueta_sel .= ' #' . $pos_sel;
        }

        // Valores iniciales (precargados si editamos, o por defecto si está libre)
        $val_nombre    = $datos_sel['nombre_mod'] ?? '';
        $val_rango     = isset($datos_sel['rango']) ? (int) $datos_sel['rango'] : ($es_arcano ? 5 : 5);
        $val_coste     = isset($datos_sel['coste_base']) ? (int) $datos_sel['coste_base'] : ($es_aura_guar ? 7 : 9);
        $val_pol_hueco = $datos_sel['polaridad_hueco'] ?? 'Ninguna';
        $val_pol_mod   = $datos_sel['polaridad_mod'] ?? 'Ninguna';
        ?>

        <h3>
            <?php echo $datos_sel ? 'Editando' : 'Equipando'; ?>:
            <span class="texto-dorado"><?php echo htmlspecialchars($etiqueta_sel); ?></span>
        </h3>
        <p class="subtitulo-modulo">
            <?php if ($es_arcano): ?>
                Los Arcanos no consumen capacidad ni usan polaridades. Introduce su nombre y rango (0 a 5).
            <?php elseif ($es_aura_guar): ?>
                Los huecos de <?php echo htmlspecialchars($etiquetas_hueco[$hueco_sel]); ?> <strong>suman</strong> capacidad máxima (el doble si coincide la polaridad).
            <?php else: ?>
                Indica el coste base real del Mod (sin reducir). El sistema aplicará automáticamente la mitad de coste si la polaridad coincide o +25 % si es distinta.
            <?php endif; ?>
        </p>

        <form action="<?php echo BASE_URL; ?>arsenal/inspeccionar.php" method="POST">
            <input type="hidden" name="accion" value="guardar_hueco">
            <input type="hidden" name="id_arsenal" value="<?php echo $id_arsenal; ?>">
            <input type="hidden" name="tipo_hueco" value="<?php echo htmlspecialchars($hueco_sel); ?>">
            <input type="hidden" name="posicion" value="<?php echo $pos_sel; ?>">

            <div class="fila-dos-columnas">
                <div class="campo-form">
                    <label for="nombre_mod">
                        Nombre del <?php echo $es_arcano ? 'Arcano' : 'Mod'; ?>:
                    </label>
                    <input
                        type="text"
                        id="nombre_mod"
                        name="nombre_mod"
                        maxlength="100"
                        required
                        placeholder="<?php echo $es_arcano ? 'Ej: Arcane Energize, Arcane Velocity...' : 'Ej: Primed Flow, Serration, Blind Rage...'; ?>"
                        value="<?php echo htmlspecialchars($val_nombre); ?>"
                    >
                </div>

                <div class="campo-form">
                    <label for="rango">
                        Rango (0 a <?php echo $es_arcano ? '5' : '10'; ?>):
                    </label>
                    <input
                        type="number"
                        id="rango"
                        name="rango"
                        min="0"
                        max="<?php echo $es_arcano ? '5' : '10'; ?>"
                        required
                        value="<?php echo $val_rango; ?>"
                    >
                </div>
            </div>

            <?php if (!$es_arcano): ?>
                <div class="fila-tres-columnas">
                    <div class="campo-form">
                        <label for="coste_base">
                            <?php echo $es_aura_guar ? 'Bonificación base (0 a 20):' : 'Coste base del Mod (0 a 20):'; ?>
                        </label>
                        <input
                            type="number"
                            id="coste_base"
                            name="coste_base"
                            min="0"
                            max="20"
                            required
                            value="<?php echo $val_coste; ?>"
                        >
                    </div>

                    <div class="campo-form">
                        <label for="polaridad_mod">Polaridad del Mod:</label>
                        <select id="polaridad_mod" name="polaridad_mod">
                            <?php foreach ($polaridades_mod as $clave_p => $texto_p): ?>
                                <option
                                    value="<?php echo htmlspecialchars($clave_p); ?>"
                                    <?php echo ($clave_p === $val_pol_mod) ? 'selected' : ''; ?>
                                >
                                    <?php echo htmlspecialchars($texto_p); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="campo-form">
                        <label for="polaridad_hueco">Polaridad del Hueco (Forma):</label>
                        <select id="polaridad_hueco" name="polaridad_hueco">
                            <?php foreach ($polaridades_hueco as $clave_p => $texto_p): ?>
                                <option
                                    value="<?php echo htmlspecialchars($clave_p); ?>"
                                    <?php echo ($clave_p === $val_pol_hueco) ? 'selected' : ''; ?>
                                >
                                    <?php echo htmlspecialchars($texto_p); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            <?php endif; ?>

            <div class="acciones-form">
                <button type="submit" class="btn-primario">
                    <?php echo $datos_sel ? 'Actualizar hueco' : 'Equipar en hueco'; ?>
                </button>
                <a href="<?php echo BASE_URL; ?>arsenal/inspeccionar.php?id=<?php echo $id_arsenal; ?>" class="btn-secundario">
                    Cancelar selección
                </a>
            </div>
        </form>
    <?php endif; ?>
</section>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>