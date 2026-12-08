<?php
// =======================================================
// ARCHIVO: guias/editar.php
// FUNCIÓN: Edición de guías existentes y reemplazo opcional de portada.
// PERMISOS: Solo 'lotus' y 'cefalon'.
// =======================================================

// 1. Control de acceso ANTES de enviar cualquier HTML
require_once '../config/auth.php';
requerir_rol(['lotus', 'cefalon']);

// Lista blanca de dificultades permitidas (coincide con el ENUM de MySQL)
$dificultades_validas = ['Principiante', 'Intermedio', 'Avanzado'];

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
    // 3. GESTIÓN OPCIONAL DE NUEVA IMAGEN DE PORTADA
    // -------------------------------------------------------
    // Por defecto conservamos la ruta que ya tenía guardada la guía
    $imagen_anterior    = $guia_actual['imagen_url'] ?? '';
    $imagen_url_final   = $imagen_anterior !== '' ? $imagen_anterior : 'assets/img/default_guide.jpg';
    $ruta_fisica_nueva  = null;
    $se_subio_imagen    = false;

    if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] !== UPLOAD_ERR_NO_FILE) {
        $archivo = $_FILES['imagen'];

        // A) Errores nativos de PHP al subir archivos
        if ($archivo['error'] !== UPLOAD_ERR_OK) {
            if ($archivo['error'] === UPLOAD_ERR_INI_SIZE || $archivo['error'] === UPLOAD_ERR_FORM_SIZE) {
                header('Location: ' . BASE_URL . 'error.php?codigo=imagen_tamano&volver=guias/listar.php');
                exit;
            }
            header('Location: ' . BASE_URL . 'error.php?codigo=imagen_subida&volver=guias/listar.php');
            exit;
        }

        // B) Tamaño máximo permitido (2 MB)
        $tamano_maximo = 2 * 1024 * 1024;
        if ($archivo['size'] > $tamano_maximo) {
            header('Location: ' . BASE_URL . 'error.php?codigo=imagen_tamano&volver=guias/listar.php');
            exit;
        }

        // C) Extensión permitida
        $extension_original     = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
        $extensiones_permitidas = ['jpg', 'jpeg', 'png', 'webp'];

        if (!in_array($extension_original, $extensiones_permitidas, true)) {
            header('Location: ' . BASE_URL . 'error.php?codigo=imagen_formato&volver=guias/listar.php');
            exit;
        }

        // D) Verificación real del tipo MIME del archivo binario
        $info_imagen = @getimagesize($archivo['tmp_name']);
        $mimes_permitidos = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp'
        ];

        if ($info_imagen === false || !isset($mimes_permitidos[$info_imagen['mime']])) {
            header('Location: ' . BASE_URL . 'error.php?codigo=imagen_formato&volver=guias/listar.php');
            exit;
        }

        // E) Asegurar existencia de uploads/ y generar nombre único
        $carpeta_uploads = dirname(__DIR__) . '/uploads/';
        if (!is_dir($carpeta_uploads)) {
            mkdir($carpeta_uploads, 0755, true);
        }

        $extension_final   = $mimes_permitidos[$info_imagen['mime']];
        $nombre_archivo    = 'guia_' . time() . '_' . uniqid() . '.' . $extension_final;
        $ruta_fisica_nueva = $carpeta_uploads . $nombre_archivo;

        // F) Mover el archivo temporal a uploads/
        if (!move_uploaded_file($archivo['tmp_name'], $ruta_fisica_nueva)) {
            header('Location: ' . BASE_URL . 'error.php?codigo=imagen_subida&volver=guias/listar.php');
            exit;
        }

        $imagen_url_final = 'uploads/' . $nombre_archivo;
        $se_subio_imagen  = true;
    }

    // -------------------------------------------------------
    // 4. ACTUALIZACIÓN EN MYSQL (SENTENCIA PREPARADA)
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

    // Tipos: i (id_categoria), s (titulo), s (resumen), s (contenido), s (imagen_url), s (dificultad), i (id_guia)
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

    if (mysqli_stmt_execute($stmt_upd)) {
        mysqli_stmt_close($stmt_upd);

        // Si se subió una nueva imagen y el UPDATE fue bien, borramos la antigua del disco
        // (solo si estaba dentro de uploads/ y no era la imagen por defecto)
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

        header('Location: ' . BASE_URL . 'guias/ver.php?id=' . $id_guia . '&msg=editada');
        exit;
    } else {
        mysqli_stmt_close($stmt_upd);

        // Si falló el UPDATE, limpiamos la foto nueva para no dejar archivos huérfanos
        if ($ruta_fisica_nueva && file_exists($ruta_fisica_nueva)) {
            unlink($ruta_fisica_nueva);
        }

        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/listar.php');
        exit;
    }
}

// -------------------------------------------------------
// 5. CARGA DE DATOS PARA MOSTRAR EL FORMULARIO (GET)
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

// Comprobamos si la portada actual existe físicamente para mostrar vista previa
$ruta_img_actual   = !empty($guia['imagen_url']) ? $guia['imagen_url'] : 'assets/img/default_guide.jpg';
$ruta_fisica_vista = dirname(__DIR__) . '/' . $ruta_img_actual;
$tiene_portada     = file_exists($ruta_fisica_vista);

// 6. Cargamos la cabecera dinámica
$titulo_pagina = 'Editar Guía';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Editar Guía</h2>
        <p class="subtitulo-modulo">Modifica los datos de la guía o sube una nueva portada para reemplazar la actual.</p>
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

        <!-- Vista previa de la imagen actual y campo de reemplazo opcional -->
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