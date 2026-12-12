<?php
// =======================================================
// ARCHIVO: guias/editar.php
// FUNCIÓN: Edición de guías existentes, reemplazo opcional de portada
//          y gestión de la galería múltiple (añadir / borrar fotos).
// PERMISOS: Solo 'lotus' y 'cefalon'.
// =======================================================

// 1. Control de acceso ANTES de enviar cualquier HTML
require_once '../config/auth.php';
requerir_rol(['lotus', 'cefalon']);

// Lista blanca de dificultades permitidas (coincide con el ENUM de MySQL)
$dificultades_validas = ['Principiante', 'Intermedio', 'Avanzado'];

/**
 * Valida un archivo de imagen subido por formulario:
 * errores PHP, tamaño máx. 2 MB, extensión y contenido binario real (MIME).
 */
function validar_imagen_subida(array $archivo): array
{
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        if ($archivo['error'] === UPLOAD_ERR_INI_SIZE || $archivo['error'] === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'codigo' => 'imagen_tamano'];
        }
        return ['ok' => false, 'codigo' => 'imagen_subida'];
    }

    $tamano_maximo = 2 * 1024 * 1024;
    if ($archivo['size'] > $tamano_maximo) {
        return ['ok' => false, 'codigo' => 'imagen_tamano'];
    }

    $extension_original     = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
    $extensiones_permitidas = ['jpg', 'jpeg', 'png', 'webp'];

    if (!in_array($extension_original, $extensiones_permitidas, true)) {
        return ['ok' => false, 'codigo' => 'imagen_formato'];
    }

    $info_imagen = @getimagesize($archivo['tmp_name']);
    $mimes_permitidos = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if ($info_imagen === false || !isset($mimes_permitidos[$info_imagen['mime']])) {
        return ['ok' => false, 'codigo' => 'imagen_formato'];
    }

    return [
        'ok'  => true,
        'ext' => $mimes_permitidos[$info_imagen['mime']]
    ];
}

// -------------------------------------------------------
// 2. PROCESAMIENTO DEL FORMULARIO DE EDICIÓN (POST)
// -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_guia      = (int) ($_POST['id'] ?? 0);
    $id_categoria = (int) ($_POST['id_categoria'] ?? 0);
    $titulo       = trim($_POST['titulo'] ?? '');
    $resumen      = trim($_POST['resumen'] ?? '');
    $contenido    = trim($_POST['contenido'] ?? '');
    $dificultad   = $_POST['dificultad'] ?? '';

    // Validación A: ID válido
    if ($id_guia <= 0) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
        exit;
    }

    // Validación B: Comprobar que la guía existe y recuperar su imagen actual
    $stmt_actual = mysqli_prepare($conexion, "SELECT id, imagen_url FROM guias WHERE id = ?");
    if (!$stmt_actual) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/listar.php');
        exit;
    }
    mysqli_stmt_bind_param($stmt_actual, 'i', $id_guia);
    mysqli_stmt_execute($stmt_actual);
    $res_actual  = mysqli_stmt_get_result($stmt_actual);
    $guia_actual = mysqli_fetch_assoc($res_actual);
    mysqli_stmt_close($stmt_actual);

    if (!$guia_actual) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
        exit;
    }

    // Validación C: Campos obligatorios vacíos o dificultad fuera del ENUM
    if (
        $titulo === '' ||
        $resumen === '' ||
        $contenido === '' ||
        $id_categoria <= 0 ||
        !in_array($dificultad, $dificultades_validas, true)
    ) {
        header('Location: ' . BASE_URL . 'error.php?codigo=campos_vacios&volver=guias/listar.php');
        exit;
    }

    // Validación D: Comprobar que la categoría elegida existe en la BD
    $stmt_cat = mysqli_prepare($conexion, "SELECT id FROM categorias WHERE id = ?");
    if (!$stmt_cat) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/listar.php');
        exit;
    }
    mysqli_stmt_bind_param($stmt_cat, 'i', $id_categoria);
    mysqli_stmt_execute($stmt_cat);
    mysqli_stmt_store_result($stmt_cat);

    if (mysqli_stmt_num_rows($stmt_cat) === 0) {
        mysqli_stmt_close($stmt_cat);
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
        exit;
    }
    mysqli_stmt_close($stmt_cat);

    // -------------------------------------------------------
    // 3. VALIDACIÓN PREVIA DE PORTADA Y NUEVAS FOTOS DE GALERÍA
    // -------------------------------------------------------
    $portada_validada = null;

    if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] !== UPLOAD_ERR_NO_FILE) {
        $check_portada = validar_imagen_subida($_FILES['imagen']);
        if (!$check_portada['ok']) {
            header('Location: ' . BASE_URL . 'error.php?codigo=' . $check_portada['codigo'] . '&volver=guias/listar.php');
            exit;
        }
        $portada_validada = [
            'tmp_name' => $_FILES['imagen']['tmp_name'],
            'ext'      => $check_portada['ext']
        ];
    }

    $galeria_nueva = [];

    if (isset($_FILES['galeria']) && is_array($_FILES['galeria']['name'])) {
        $total_nuevas = count($_FILES['galeria']['name']);

        for ($i = 0; $i < $total_nuevas; $i++) {
            if ($_FILES['galeria']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $archivo_actual = [
                'name'     => $_FILES['galeria']['name'][$i],
                'tmp_name' => $_FILES['galeria']['tmp_name'][$i],
                'error'    => $_FILES['galeria']['error'][$i],
                'size'     => $_FILES['galeria']['size'][$i]
            ];

            $check_gal = validar_imagen_subida($archivo_actual);
            if (!$check_gal['ok']) {
                header('Location: ' . BASE_URL . 'error.php?codigo=' . $check_gal['codigo'] . '&volver=guias/listar.php');
                exit;
            }

            $galeria_nueva[] = [
                'tmp_name' => $archivo_actual['tmp_name'],
                'ext'      => $check_gal['ext']
            ];
        }
    }

    // -------------------------------------------------------
    // 4. SUBIDA OPCIONAL DE NUEVA PORTADA
    // -------------------------------------------------------
    $carpeta_uploads   = dirname(__DIR__) . '/uploads/';
    $imagen_anterior   = $guia_actual['imagen_url'] ?? '';
    $imagen_url_final  = ($imagen_anterior !== '') ? $imagen_anterior : 'assets/img/default_guide.jpg';
    $ruta_fisica_nueva = null;
    $se_subio_imagen   = false;

    if ($portada_validada !== null || !empty($galeria_nueva)) {
        if (!is_dir($carpeta_uploads)) {
            mkdir($carpeta_uploads, 0755, true);
        }
    }

    if ($portada_validada !== null) {
        $nombre_archivo    = 'guia_' . time() . '_' . uniqid() . '.' . $portada_validada['ext'];
        $ruta_fisica_nueva = $carpeta_uploads . $nombre_archivo;

        if (!move_uploaded_file($portada_validada['tmp_name'], $ruta_fisica_nueva)) {
            header('Location: ' . BASE_URL . 'error.php?codigo=imagen_subida&volver=guias/listar.php');
            exit;
        }

        $imagen_url_final = 'uploads/' . $nombre_archivo;
        $se_subio_imagen  = true;
    }

    // -------------------------------------------------------
    // 5. ACTUALIZACIÓN DE LA GUÍA EN MYSQL (SENTENCIA PREPARADA)
    // -------------------------------------------------------
    $sql_upd = "UPDATE guias
                SET id_categoria = ?, titulo = ?, resumen = ?, contenido = ?, imagen_url = ?, dificultad = ?
                WHERE id = ?";
    $stmt_upd = mysqli_prepare($conexion, $sql_upd);

    if (!$stmt_upd) {
        if ($ruta_fisica_nueva && file_exists($ruta_fisica_nueva)) {
            unlink($ruta_fisica_nueva);
        }
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/listar.php');
        exit;
    }

    mysqli_stmt_bind_param(
        $stmt_upd,
        'isssssi',
        $id_categoria,
        $titulo,
        $resumen,
        $contenido,
        $imagen_url_final,
        $dificultad,
        $id_guia
    );

    if (!mysqli_stmt_execute($stmt_upd)) {
        mysqli_stmt_close($stmt_upd);
        if ($ruta_fisica_nueva && file_exists($ruta_fisica_nueva)) {
            unlink($ruta_fisica_nueva);
        }
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/listar.php');
        exit;
    }
    mysqli_stmt_close($stmt_upd);

    // Si se reemplazó la portada, borramos la antigua del disco (solo si era de uploads/)
    if (
        $se_subio_imagen &&
        strpos($imagen_anterior, 'uploads/') === 0 &&
        $imagen_anterior !== 'uploads/default_guide.jpg'
    ) {
        $ruta_fisica_anterior = dirname(__DIR__) . '/' . $imagen_anterior;
        if (file_exists($ruta_fisica_anterior)) {
            unlink($ruta_fisica_anterior);
        }
    }

    // -------------------------------------------------------
    // 6. ELIMINACIÓN SELECTIVA DE FOTOS MARCADAS EN LA GALERÍA
    // -------------------------------------------------------
    if (isset($_POST['eliminar_fotos']) && is_array($_POST['eliminar_fotos'])) {
        $stmt_sel_foto = mysqli_prepare(
            $conexion,
            "SELECT id, ruta_imagen FROM guias_imagenes WHERE id = ? AND id_guia = ?"
        );
        $stmt_del_foto = mysqli_prepare(
            $conexion,
            "DELETE FROM guias_imagenes WHERE id = ? AND id_guia = ?"
        );

        if ($stmt_sel_foto && $stmt_del_foto) {
            foreach ($_POST['eliminar_fotos'] as $id_foto_raw) {
                $id_foto = (int) $id_foto_raw;
                if ($id_foto <= 0) {
                    continue;
                }

                // Verificamos que la foto pertenezca exactamente a esta guía
                mysqli_stmt_bind_param($stmt_sel_foto, 'ii', $id_foto, $id_guia);
                mysqli_stmt_execute($stmt_sel_foto);
                $res_foto  = mysqli_stmt_get_result($stmt_sel_foto);
                $fila_foto = mysqli_fetch_assoc($res_foto);

                if ($fila_foto) {
                    mysqli_stmt_bind_param($stmt_del_foto, 'ii', $id_foto, $id_guia);
                    if (mysqli_stmt_execute($stmt_del_foto)) {
                        $ruta_borrar = $fila_foto['ruta_imagen'] ?? '';
                        if (strpos($ruta_borrar, 'uploads/') === 0) {
                            $ruta_fisica_borrar = dirname(__DIR__) . '/' . $ruta_borrar;
                            if (file_exists($ruta_fisica_borrar)) {
                                unlink($ruta_fisica_borrar);
                            }
                        }
                    }
                }
            }
        }

        if ($stmt_sel_foto) {
            mysqli_stmt_close($stmt_sel_foto);
        }
        if ($stmt_del_foto) {
            mysqli_stmt_close($stmt_del_foto);
        }
    }

    // -------------------------------------------------------
    // 7. AÑADIR NUEVAS IMÁGENES A LA GALERÍA (SI SE ADJUNTARON)
    // -------------------------------------------------------
    if (!empty($galeria_nueva)) {
        // Calculamos el último orden actual para añadir las nuevas a continuación
        $orden_actual = 0;
        $stmt_max = mysqli_prepare($conexion, "SELECT COALESCE(MAX(orden), 0) AS max_orden FROM guias_imagenes WHERE id_guia = ?");
        if ($stmt_max) {
            mysqli_stmt_bind_param($stmt_max, 'i', $id_guia);
            mysqli_stmt_execute($stmt_max);
            $res_max      = mysqli_stmt_get_result($stmt_max);
            $fila_max     = mysqli_fetch_assoc($res_max);
            $orden_actual = (int) ($fila_max['max_orden'] ?? 0);
            mysqli_stmt_close($stmt_max);
        }

        $stmt_ins_gal = mysqli_prepare(
            $conexion,
            "INSERT INTO guias_imagenes (id_guia, ruta_imagen, orden) VALUES (?, ?, ?)"
        );

        if ($stmt_ins_gal) {
            foreach ($galeria_nueva as $foto) {
                $nombre_gal      = 'galeria_' . $id_guia . '_' . time() . '_' . uniqid() . '.' . $foto['ext'];
                $ruta_fisica_gal = $carpeta_uploads . $nombre_gal;

                if (move_uploaded_file($foto['tmp_name'], $ruta_fisica_gal)) {
                    $ruta_relativa = 'uploads/' . $nombre_gal;
                    $orden_actual++;

                    mysqli_stmt_bind_param($stmt_ins_gal, 'isi', $id_guia, $ruta_relativa, $orden_actual);
                    mysqli_stmt_execute($stmt_ins_gal);
                }
            }
            mysqli_stmt_close($stmt_ins_gal);
        }
    }

    // Patrón Post-Redirect-Get
    header('Location: ' . BASE_URL . 'guias/ver.php?id=' . $id_guia . '&msg=editada');
    exit;
}

// -------------------------------------------------------
// 8. CARGA DE DATOS PARA MOSTRAR EL FORMULARIO (GET)
// -------------------------------------------------------
$id_guia = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id_guia <= 0) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
    exit;
}

$sql_guia = "SELECT id, id_categoria, titulo, resumen, contenido, imagen_url, dificultad
             FROM guias
             WHERE id = ?";
$stmt_guia = mysqli_prepare($conexion, $sql_guia);
if (!$stmt_guia) {
    header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/listar.php');
    exit;
}

mysqli_stmt_bind_param($stmt_guia, 'i', $id_guia);
mysqli_stmt_execute($stmt_guia);
$res_guia = mysqli_stmt_get_result($stmt_guia);
$guia     = mysqli_fetch_assoc($res_guia);
mysqli_stmt_close($stmt_guia);

if (!$guia) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/listar.php');
    exit;
}

// Cargamos todas las categorías para rellenar el desplegable
$categorias = [];
$res_cat = mysqli_query($conexion, "SELECT id, nombre FROM categorias ORDER BY nombre ASC");
if ($res_cat) {
    while ($fila = mysqli_fetch_assoc($res_cat)) {
        $categorias[] = $fila;
    }
}

// Cargamos las imágenes actuales de la galería para mostrarlas con casilla de borrado
$galeria_actual = [];
$stmt_gal = mysqli_prepare(
    $conexion,
    "SELECT id, ruta_imagen, pie_foto FROM guias_imagenes WHERE id_guia = ? ORDER BY orden ASC, id ASC"
);
if ($stmt_gal) {
    mysqli_stmt_bind_param($stmt_gal, 'i', $id_guia);
    mysqli_stmt_execute($stmt_gal);
    $res_gal = mysqli_stmt_get_result($stmt_gal);

    while ($fila_img = mysqli_fetch_assoc($res_gal)) {
        $ruta_fisica_gal = dirname(__DIR__) . '/' . $fila_img['ruta_imagen'];
        if (!empty($fila_img['ruta_imagen']) && file_exists($ruta_fisica_gal)) {
            $galeria_actual[] = $fila_img;
        }
    }
    mysqli_stmt_close($stmt_gal);
}

// Comprobamos si la portada actual existe físicamente para mostrar vista previa
$ruta_img_actual   = !empty($guia['imagen_url']) ? $guia['imagen_url'] : 'assets/img/default_guide.jpg';
$ruta_fisica_vista = dirname(__DIR__) . '/' . $ruta_img_actual;
$tiene_portada     = file_exists($ruta_fisica_vista);

// 9. Cargamos la cabecera dinámica
$titulo_pagina = 'Editar Guía';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Editar Guía</h2>
        <p class="subtitulo-modulo">Modifica los datos de la guía, sustituye la portada o gestiona su galería de imágenes.</p>
    </div>
    <div class="acciones-modulo">
        <a href="<?php echo BASE_URL; ?>guias/ver.php?id=<?php echo (int) $guia['id']; ?>" class="btn-secundario">Ver Guía</a>
        <a href="<?php echo BASE_URL; ?>guias/listar.php" class="btn-secundario">Volver al Catálogo</a>
    </div>
</section>

<section class="caja-formulario-amplia">
    <form action="<?php echo BASE_URL; ?>guias/editar.php" method="POST" enctype="multipart/form-data">
        <!-- ID oculto para saber qué registro actualizar en el UPDATE -->
        <input type="hidden" name="id" value="<?php echo (int) $guia['id']; ?>">

        <div class="campo-form">
            <label for="titulo">Título de la guía (máx. 150 caracteres):</label>
            <input
                type="text"
                id="titulo"
                name="titulo"
                maxlength="150"
                required
                value="<?php echo htmlspecialchars($guia['titulo']); ?>"
            >
        </div>

        <div class="fila-dos-columnas">
            <div class="campo-form">
                <label for="id_categoria">Categoría:</label>
                <select id="id_categoria" name="id_categoria" required>
                    <?php foreach ($categorias as $cat): ?>
                        <option
                            value="<?php echo (int) $cat['id']; ?>"
                            <?php echo ((int) $cat['id'] === (int) $guia['id_categoria']) ? 'selected' : ''; ?>
                        >
                            <?php echo htmlspecialchars($cat['nombre']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="campo-form">
                <label for="dificultad">Nivel de dificultad:</label>
                <select id="dificultad" name="dificultad" required>
                    <?php foreach ($dificultades_validas as $dif): ?>
                        <option
                            value="<?php echo htmlspecialchars($dif); ?>"
                            <?php echo ($dif === $guia['dificultad']) ? 'selected' : ''; ?>
                        >
                            <?php echo htmlspecialchars($dif); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="campo-form">
            <label for="resumen">Resumen breve para el catálogo (máx. 255 caracteres):</label>
            <input
                type="text"
                id="resumen"
                name="resumen"
                maxlength="255"
                required
                value="<?php echo htmlspecialchars($guia['resumen']); ?>"
            >
        </div>

        <div class="campo-form">
            <label for="contenido">Contenido completo de la guía:</label>
            <textarea
                id="contenido"
                name="contenido"
                rows="10"
                required
            ><?php echo htmlspecialchars($guia['contenido']); ?></textarea>
        </div>

        <!-- Vista previa de la portada actual y reemplazo opcional -->
        <div class="campo-form">
            <label>Portada actual:</label>
            <?php if ($tiene_portada): ?>
                <div class="vista-previa-imagen">
                    <img
                        src="<?php echo BASE_URL . htmlspecialchars($ruta_img_actual); ?>"
                        alt="Portada actual de <?php echo htmlspecialchars($guia['titulo']); ?>"
                    >
                </div>
            <?php else: ?>
                <p class="ayuda-campo">Esta guía no tiene todavía una imagen física en el servidor.</p>
            <?php endif; ?>
        </div>

        <div class="campo-form">
            <label for="imagen">Sustituir portada (opcional - JPG, PNG o WEBP, máx. 2 MB):</label>
            <input
                type="file"
                id="imagen"
                name="imagen"
                accept=".jpg,.jpeg,.png,.webp"
            >
            <small class="ayuda-campo">Déjalo vacío si quieres conservar la portada actual sin cambios.</small>
        </div>

        <!-- Gestión de la galería existente (borrado selectivo con checkboxes) -->
        <div class="campo-form">
            <label>Galería actual de la guía (<?php echo count($galeria_actual); ?> imágenes):</label>
            <?php if (empty($galeria_actual)): ?>
                <p class="ayuda-campo">Esta guía no tiene capturas adicionales todavía.</p>
            <?php else: ?>
                <div class="grid-galeria-editar">
                    <?php foreach ($galeria_actual as $foto): ?>
                        <div class="item-galeria-editar">
                            <img
                                src="<?php echo BASE_URL . htmlspecialchars($foto['ruta_imagen']); ?>"
                                alt="Captura de galería"
                            >
                            <label class="check-eliminar-foto">
                                <input
                                    type="checkbox"
                                    name="eliminar_fotos[]"
                                    value="<?php echo (int) $foto['id']; ?>"
                                >
                                Marcar para eliminar
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Añadir nuevas fotos a la galería -->
        <div class="campo-form">
            <label for="galeria">Añadir nuevas imágenes a la galería (opcional - selección múltiple):</label>
            <input
                type="file"
                id="galeria"
                name="galeria[]"
                multiple
                accept=".jpg,.jpeg,.png,.webp"
            >
            <small class="ayuda-campo">
                Las fotos nuevas se añadirán a las que ya existen (mantén Ctrl para seleccionar varias; máx. 2 MB cada una).
            </small>
        </div>

        <div class="acciones-form">
            <button type="submit" class="btn-primario">Guardar cambios</button>
            <a href="<?php echo BASE_URL; ?>guias/ver.php?id=<?php echo (int) $guia['id']; ?>" class="btn-secundario">Cancelar</a>
        </div>
    </form>
</section>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>