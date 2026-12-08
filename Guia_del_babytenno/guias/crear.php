<?php
// =======================================================
// ARCHIVO: guias/crear.php
// FUNCIÓN: Alta de nuevas guías con subida validada de imagen.
// PERMISOS: Solo 'lotus' y 'cefalon'.
// =======================================================

// 1. Control de acceso ANTES de enviar cualquier HTML
require_once '../config/auth.php';
requerir_rol(['lotus', 'cefalon']);

// Lista blanca de dificultades permitidas (coincide con el ENUM de MySQL)
$dificultades_validas = ['Principiante', 'Intermedio', 'Avanzado'];

// -------------------------------------------------------
// 2. PROCESAMIENTO DEL FORMULARIO (POST)
// -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_autor     = (int) $_SESSION['usuario_id'];
    $id_categoria = (int) ($_POST['id_categoria'] ?? 0);
    $titulo       = trim($_POST['titulo'] ?? '');
    $resumen      = trim($_POST['resumen'] ?? '');
    $contenido    = trim($_POST['contenido'] ?? '');
    $dificultad   = $_POST['dificultad'] ?? '';

    // Validación A: Campos obligatorios vacíos
    if ($titulo === '' || $resumen === '' || $contenido === '' || $id_categoria <= 0) {
        header('Location: ' . BASE_URL . 'error.php?codigo=campos_vacios&volver=guias/crear.php');
        exit;
    }

    // Validación B: Dificultad dentro de los valores del ENUM
    if (!in_array($dificultad, $dificultades_validas, true)) {
        header('Location: ' . BASE_URL . 'error.php?codigo=campos_vacios&volver=guias/crear.php');
        exit;
    }

    // Validación C: Comprobar que la categoría elegida existe en la BD
    $stmt_cat = mysqli_prepare($conexion, "SELECT id FROM categorias WHERE id = ?");
    if (!$stmt_cat) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/crear.php');
        exit;
    }
    mysqli_stmt_bind_param($stmt_cat, 'i', $id_categoria);
    mysqli_stmt_execute($stmt_cat);
    mysqli_stmt_store_result($stmt_cat);

    if (mysqli_stmt_num_rows($stmt_cat) === 0) {
        mysqli_stmt_close($stmt_cat);
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=guias/crear.php');
        exit;
    }
    mysqli_stmt_close($stmt_cat);

    // -------------------------------------------------------
    // 3. GESTIÓN Y VALIDACIÓN DE LA IMAGEN (OPCIONAL)
    // -------------------------------------------------------
    // Ruta por defecto si el usuario no adjunta ninguna fotografía
    $imagen_url         = 'assets/img/default_guide.jpg';
    $ruta_fisica_subida = null;

    if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] !== UPLOAD_ERR_NO_FILE) {
        $archivo = $_FILES['imagen'];

        // A) Comprobar si PHP devolvió algún error durante la subida
        if ($archivo['error'] !== UPLOAD_ERR_OK) {
            if ($archivo['error'] === UPLOAD_ERR_INI_SIZE || $archivo['error'] === UPLOAD_ERR_FORM_SIZE) {
                header('Location: ' . BASE_URL . 'error.php?codigo=imagen_tamano&volver=guias/crear.php');
                exit;
            }
            header('Location: ' . BASE_URL . 'error.php?codigo=imagen_subida&volver=guias/crear.php');
            exit;
        }

        // B) Validar tamaño máximo permitido (2 MB)
        $tamano_maximo = 2 * 1024 * 1024;
        if ($archivo['size'] > $tamano_maximo) {
            header('Location: ' . BASE_URL . 'error.php?codigo=imagen_tamano&volver=guias/crear.php');
            exit;
        }

        // C) Validar extensión del nombre original
        $extension_original     = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
        $extensiones_permitidas = ['jpg', 'jpeg', 'png', 'webp'];

        if (!in_array($extension_original, $extensiones_permitidas, true)) {
            header('Location: ' . BASE_URL . 'error.php?codigo=imagen_formato&volver=guias/crear.php');
            exit;
        }

        // D) Validar que el contenido binario real corresponde a una imagen válida
        $info_imagen = @getimagesize($archivo['tmp_name']);
        $mimes_permitidos = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp'
        ];

        if ($info_imagen === false || !isset($mimes_permitidos[$info_imagen['mime']])) {
            header('Location: ' . BASE_URL . 'error.php?codigo=imagen_formato&volver=guias/crear.php');
            exit;
        }

        // E) Asegurar que existe la carpeta uploads/ en la raíz del proyecto
        $carpeta_uploads = dirname(__DIR__) . '/uploads/';
        if (!is_dir($carpeta_uploads)) {
            mkdir($carpeta_uploads, 0755, true);
        }

        // F) Generar un nombre único para evitar sobrescribir archivos existentes
        $extension_final    = $mimes_permitidos[$info_imagen['mime']];
        $nombre_archivo     = 'guia_' . time() . '_' . uniqid() . '.' . $extension_final;
        $ruta_fisica_subida = $carpeta_uploads . $nombre_archivo;

        // G) Mover el archivo temporal a la carpeta definitiva
        if (!move_uploaded_file($archivo['tmp_name'], $ruta_fisica_subida)) {
            header('Location: ' . BASE_URL . 'error.php?codigo=imagen_subida&volver=guias/crear.php');
            exit;
        }

        // Guardamos en la BD únicamente la ruta relativa desde la raíz del proyecto
        $imagen_url = 'uploads/' . $nombre_archivo;
    }

    // -------------------------------------------------------
    // 4. INSERCIÓN DE LA GUÍA EN MYSQL (SENTENCIA PREPARADA)
    // -------------------------------------------------------
    $sql_insert = "INSERT INTO guias (id_autor, id_categoria, titulo, resumen, contenido, imagen_url, dificultad)
                   VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt_ins = mysqli_prepare($conexion, $sql_insert);

    if (!$stmt_ins) {
        // Si falló la consulta tras subir archivo, borramos el archivo para no dejar basura
        if ($ruta_fisica_subida && file_exists($ruta_fisica_subida)) {
            unlink($ruta_fisica_subida);
        }
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/crear.php');
        exit;
    }

    // Tipos: i (id_autor), i (id_categoria), s (titulo), s (resumen), s (contenido), s (imagen_url), s (dificultad)
    mysqli_stmt_bind_param(
        $stmt_ins,
        'iisssss',
        $id_autor,
        $id_categoria,
        $titulo,
        $resumen,
        $contenido,
        $imagen_url,
        $dificultad
    );

    if (mysqli_stmt_execute($stmt_ins)) {
        // Recuperamos el ID de la guía recién insertada para abrir su vista detallada
        $nuevo_id = mysqli_insert_id($conexion);
        mysqli_stmt_close($stmt_ins);
        header('Location: ' . BASE_URL . 'guias/ver.php?id=' . $nuevo_id . '&msg=creada');
        exit;
    } else {
        mysqli_stmt_close($stmt_ins);
        if ($ruta_fisica_subida && file_exists($ruta_fisica_subida)) {
            unlink($ruta_fisica_subida);
        }
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/crear.php');
        exit;
    }
}

// -------------------------------------------------------
// 5. CARGA DE CATEGORÍAS PARA EL DESPLEGABLE DEL FORMULARIO
// -------------------------------------------------------
$categorias = [];
$res_cat = mysqli_query($conexion, "SELECT id, nombre FROM categorias ORDER BY nombre ASC");
if ($res_cat) {
    while ($fila = mysqli_fetch_assoc($res_cat)) {
        $categorias[] = $fila;
    }
}

// 6. Cargamos la cabecera dinámica
$titulo_pagina = 'Publicar Nueva Guía';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Publicar Nueva Guía</h2>
        <p class="subtitulo-modulo">Redacta una guía para el catálogo del Sistema Origen y adjunta una imagen de portada opcional.</p>
    </div>
    <div class="acciones-modulo">
        <a href="<?php echo BASE_URL; ?>guias/listar.php" class="btn-secundario">Volver al Catálogo</a>
        <a href="<?php echo BASE_URL; ?>guias/categorias.php" class="btn-secundario">Gestionar Categorías</a>
    </div>
</section>

<?php if (empty($categorias)): ?>
    <section class="caja-confirmacion">
        <h3>No hay categorías disponibles</h3>
        <p>Debes crear al menos una categoría antes de poder publicar una guía.</p>
        <a href="<?php echo BASE_URL; ?>guias/categorias.php" class="btn-primario">Ir a Categorías</a>
    </section>
<?php else: ?>
    <section class="caja-formulario-amplia">
        <!-- enctype="multipart/form-data" es obligatorio para que PHP reciba archivos en $_FILES -->
        <form action="<?php echo BASE_URL; ?>guias/crear.php" method="POST" enctype="multipart/form-data">

            <div class="campo-form">
                <label for="titulo">Título de la guía (máx. 150 caracteres):</label>
                <input
                    type="text"
                    id="titulo"
                    name="titulo"
                    maxlength="150"
                    required
                    placeholder="Ej: Cómo farmear Endo rápido en tus primeras horas"
                >
            </div>

            <div class="fila-dos-columnas">
                <div class="campo-form">
                    <label for="id_categoria">Categoría:</label>
                    <select id="id_categoria" name="id_categoria" required>
                        <option value="">-- Selecciona una categoría --</option>
                        <?php foreach ($categorias as $cat): ?>
                            <option value="<?php echo (int) $cat['id']; ?>">
                                <?php echo htmlspecialchars($cat['nombre']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="campo-form">
                    <label for="dificultad">Nivel de dificultad:</label>
                    <select id="dificultad" name="dificultad" required>
                        <?php foreach ($dificultades_validas as $dif): ?>
                            <option value="<?php echo htmlspecialchars($dif); ?>">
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
                    placeholder="Descripción corta que aparecerá en la tarjeta del listado..."
                >
            </div>

            <div class="campo-form">
                <label for="contenido">Contenido completo de la guía:</label>
                <textarea
                    id="contenido"
                    name="contenido"
                    rows="10"
                    required
                    placeholder="Escribe aquí los pasos, consejos de mods, trucos o mecánicas..."
                ></textarea>
            </div>

            <div class="campo-form">
                <label for="imagen">Imagen de portada (opcional - JPG, PNG o WEBP, máx. 2 MB):</label>
                <input
                    type="file"
                    id="imagen"
                    name="imagen"
                    accept=".jpg,.jpeg,.png,.webp"
                >
                <small class="ayuda-campo">Si no seleccionas ninguna imagen, se asignará una portada por defecto.</small>
            </div>

            <div class="acciones-form">
                <button type="submit" class="btn-primario">Publicar Guía</button>
                <a href="<?php echo BASE_URL; ?>guias/listar.php" class="btn-secundario">Cancelar</a>
            </div>
        </form>
    </section>
<?php endif; ?>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>