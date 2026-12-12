<?php
// =======================================================
// ARCHIVO: guias/crear.php
// FUNCIÓN: Alta de nuevas guías con subida validada de portada
//          y galería de múltiples imágenes (tabla guias_imagenes).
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
 * Devuelve ['ok' => true, 'ext' => 'jpg'|'png'|'webp']
 * o ['ok' => false, 'codigo' => 'codigo_error_php'].
 */
function validar_imagen_subida(array $archivo): array
{
    // A) Errores nativos de PHP durante la subida
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        if ($archivo['error'] === UPLOAD_ERR_INI_SIZE || $archivo['error'] === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'codigo' => 'imagen_tamano'];
        }
        return ['ok' => false, 'codigo' => 'imagen_subida'];
    }

    // B) Límite de 2 MB por imagen
    $tamano_maximo = 2 * 1024 * 1024;
    if ($archivo['size'] > $tamano_maximo) {
        return ['ok' => false, 'codigo' => 'imagen_tamano'];
    }

    // C) Comprobar extensión del nombre original
    $extension_original     = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
    $extensiones_permitidas = ['jpg', 'jpeg', 'png', 'webp'];

    if (!in_array($extension_original, $extensiones_permitidas, true)) {
        return ['ok' => false, 'codigo' => 'imagen_formato'];
    }

    // D) Comprobar el contenido binario real (evita archivos renombrados)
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
    // 3. VALIDACIÓN PREVIA DE PORTADA Y GALERÍA (ANTES DE GUARDAR NADA)
    // -------------------------------------------------------
    // Validamos todas las imágenes antes de insertar en BD para no dejar
    // guías a medias si alguna foto de la galería tiene formato o tamaño inválido.
    $portada_validada = null;

    if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] !== UPLOAD_ERR_NO_FILE) {
        $check_portada = validar_imagen_subida($_FILES['imagen']);
        if (!$check_portada['ok']) {
            header('Location: ' . BASE_URL . 'error.php?codigo=' . $check_portada['codigo'] . '&volver=guias/crear.php');
            exit;
        }
        $portada_validada = [
            'tmp_name' => $_FILES['imagen']['tmp_name'],
            'ext'      => $check_portada['ext']
        ];
    }

    // En un <input type="file" name="galeria[]" multiple>, PHP agrupa los datos por propiedad:
    // $_FILES['galeria']['name'][0], $_FILES['galeria']['tmp_name'][0], etc.
    $galeria_validada = [];

    if (isset($_FILES['galeria']) && is_array($_FILES['galeria']['name'])) {
        $total_archivos = count($_FILES['galeria']['name']);

        for ($i = 0; $i < $total_archivos; $i++) {
            // Si no se seleccionó ningún archivo en la galería, saltamos esta iteración
            if ($_FILES['galeria']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            // Reconstruimos el archivo individual con la misma forma que un input normal
            $archivo_actual = [
                'name'     => $_FILES['galeria']['name'][$i],
                'tmp_name' => $_FILES['galeria']['tmp_name'][$i],
                'error'    => $_FILES['galeria']['error'][$i],
                'size'     => $_FILES['galeria']['size'][$i]
            ];

            $check_gal = validar_imagen_subida($archivo_actual);
            if (!$check_gal['ok']) {
                header('Location: ' . BASE_URL . 'error.php?codigo=' . $check_gal['codigo'] . '&volver=guias/crear.php');
                exit;
            }

            $galeria_validada[] = [
                'tmp_name' => $archivo_actual['tmp_name'],
                'ext'      => $check_gal['ext']
            ];
        }
    }

    // -------------------------------------------------------
    // 4. SUBIDA DE PORTADA AL DISCO (SI SE ADJUNTÓ)
    // -------------------------------------------------------
    $carpeta_uploads    = dirname(__DIR__) . '/uploads/';
    $imagen_url         = 'assets/img/default_guide.jpg';
    $ruta_fisica_subida = null;

    if ($portada_validada !== null || !empty($galeria_validada)) {
        if (!is_dir($carpeta_uploads)) {
            mkdir($carpeta_uploads, 0755, true);
        }
    }

    if ($portada_validada !== null) {
        $nombre_archivo     = 'guia_' . time() . '_' . uniqid() . '.' . $portada_validada['ext'];
        $ruta_fisica_subida = $carpeta_uploads . $nombre_archivo;

        if (!move_uploaded_file($portada_validada['tmp_name'], $ruta_fisica_subida)) {
            header('Location: ' . BASE_URL . 'error.php?codigo=imagen_subida&volver=guias/crear.php');
            exit;
        }

        $imagen_url = 'uploads/' . $nombre_archivo;
    }

    // -------------------------------------------------------
    // 5. INSERCIÓN DE LA GUÍA EN MYSQL (SENTENCIA PREPARADA)
    // -------------------------------------------------------
    $sql_insert = "INSERT INTO guias (id_autor, id_categoria, titulo, resumen, contenido, imagen_url, dificultad)
                   VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt_ins = mysqli_prepare($conexion, $sql_insert);

    if (!$stmt_ins) {
        if ($ruta_fisica_subida && file_exists($ruta_fisica_subida)) {
            unlink($ruta_fisica_subida);
        }
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/crear.php');
        exit;
    }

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

    if (!mysqli_stmt_execute($stmt_ins)) {
        mysqli_stmt_close($stmt_ins);
        if ($ruta_fisica_subida && file_exists($ruta_fisica_subida)) {
            unlink($ruta_fisica_subida);
        }
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=guias/crear.php');
        exit;
    }

    // Recuperamos el ID recién creado de la guía para vincular la galería (relación 1:N)
    $nuevo_id = mysqli_insert_id($conexion);
    mysqli_stmt_close($stmt_ins);

    // -------------------------------------------------------
    // 6. GUARDADO DE LAS IMÁGENES DE GALERÍA EN guias_imagenes
    // -------------------------------------------------------
    if (!empty($galeria_validada)) {
        $sql_gal  = "INSERT INTO guias_imagenes (id_guia, ruta_imagen, orden) VALUES (?, ?, ?)";
        $stmt_gal = mysqli_prepare($conexion, $sql_gal);

        if ($stmt_gal) {
            foreach ($galeria_validada as $indice => $foto) {
                $nombre_gal      = 'galeria_' . $nuevo_id . '_' . time() . '_' . uniqid() . '.' . $foto['ext'];
                $ruta_fisica_gal = $carpeta_uploads . $nombre_gal;

                if (move_uploaded_file($foto['tmp_name'], $ruta_fisica_gal)) {
                    $ruta_relativa = 'uploads/' . $nombre_gal;
                    $orden         = $indice + 1;

                    mysqli_stmt_bind_param($stmt_gal, 'isi', $nuevo_id, $ruta_relativa, $orden);
                    mysqli_stmt_execute($stmt_gal);
                }
            }
            mysqli_stmt_close($stmt_gal);
        }
    }

    // Redirigimos al detalle de la nueva guía (patrón Post-Redirect-Get)
    header('Location: ' . BASE_URL . 'guias/ver.php?id=' . $nuevo_id . '&msg=creada');
    exit;
}

// -------------------------------------------------------
// 7. CARGA DE CATEGORÍAS PARA EL DESPLEGABLE DEL FORMULARIO
// -------------------------------------------------------
$categorias = [];
$res_cat = mysqli_query($conexion, "SELECT id, nombre FROM categorias ORDER BY nombre ASC");
if ($res_cat) {
    while ($fila = mysqli_fetch_assoc($res_cat)) {
        $categorias[] = $fila;
    }
}

// 8. Cargamos la cabecera dinámica
$titulo_pagina = 'Publicar Nueva Guía';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Publicar Nueva Guía</h2>
        <p class="subtitulo-modulo">Redacta una guía para el catálogo del Sistema Origen y adjunta una portada y capturas adicionales opcionales.</p>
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
                <small class="ayuda-campo">Se mostrará en las tarjetas del catálogo y en la cabecera de la guía.</small>
            </div>

            <div class="campo-form">
                <label for="galeria">Galería de imágenes adicionales (opcional - puedes seleccionar varias):</label>
                <input
                    type="file"
                    id="galeria"
                    name="galeria[]"
                    multiple
                    accept=".jpg,.jpeg,.png,.webp"
                >
                <small class="ayuda-campo">
                    Mantén pulsada la tecla Ctrl al seleccionar para subir varias capturas a la vez (JPG, PNG o WEBP, máx. 2 MB cada una).
                </small>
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