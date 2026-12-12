<?php
// =======================================================
// ARCHIVO: arsenal/editar.php
// FUNCIÓN: Edición de un objeto existente del Arsenal personal
//          (CRUD 2 - Update).
// PERMISOS: Todos los roles logueados (solo sobre registros propios).
// =======================================================

// 1. Control de acceso ANTES de imprimir HTML
require_once '../config/auth.php';
requerir_login();

// El ID del propietario sale siempre de la sesión activa en el servidor
$id_usuario = (int) $_SESSION['usuario_id'];

// Lista blanca de tipos permitidos (coincide exactamente con el ENUM de MySQL)
$tipos_validos = [
    'Warframe',
    'Arma Primaria',
    'Arma Secundaria',
    'Cuerpo a Cuerpo',
    'Compañero'
];

// -------------------------------------------------------
// 2. PROCESAMIENTO DEL FORMULARIO DE EDICIÓN (POST)
// -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_objeto         = (int) ($_POST['id'] ?? 0);
    $tipo              = $_POST['tipo'] ?? '';
    $nombre_objeto     = trim($_POST['nombre_objeto'] ?? '');
    $maestria_raw      = trim($_POST['maestria_req'] ?? '');
    $formas_raw        = trim($_POST['formas_instaladas'] ?? '');
    $fecha_adquisicion = trim($_POST['fecha_adquisicion'] ?? '');

    // Validación A: ID de objeto válido
    if ($id_objeto <= 0) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=arsenal/mi_arsenal.php');
        exit;
    }

    // Validación B: Comprobar que el objeto existe Y pertenece al usuario conectado
    $stmt_ex = mysqli_prepare($conexion, "SELECT id FROM arsenal WHERE id = ? AND id_usuario = ?");
    if (!$stmt_ex) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=arsenal/mi_arsenal.php');
        exit;
    }
    mysqli_stmt_bind_param($stmt_ex, 'ii', $id_objeto, $id_usuario);
    mysqli_stmt_execute($stmt_ex);
    mysqli_stmt_store_result($stmt_ex);

    if (mysqli_stmt_num_rows($stmt_ex) === 0) {
        mysqli_stmt_close($stmt_ex);
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=arsenal/mi_arsenal.php');
        exit;
    }
    mysqli_stmt_close($stmt_ex);

    // Validación C: Campos obligatorios vacíos (usamos === '' porque '0' es válido)
    if (
        $tipo === '' ||
        $nombre_objeto === '' ||
        $maestria_raw === '' ||
        $formas_raw === '' ||
        $fecha_adquisicion === ''
    ) {
        header('Location: ' . BASE_URL . 'error.php?codigo=campos_vacios&volver=arsenal/mi_arsenal.php');
        exit;
    }

    // Validación D: Tipo dentro del ENUM y longitud máxima acorde con VARCHAR(100)
    if (!in_array($tipo, $tipos_validos, true) || mb_strlen($nombre_objeto, 'UTF-8') > 100) {
        header('Location: ' . BASE_URL . 'error.php?codigo=campos_vacios&volver=arsenal/mi_arsenal.php');
        exit;
    }

    // Validación E: Enteros válidos en rango (TINYINT UNSIGNED)
    $maestria_req = filter_var(
        $maestria_raw,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0, 'max_range' => 30]]
    );

    $formas_instaladas = filter_var(
        $formas_raw,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0, 'max_range' => 100]]
    );

    if ($maestria_req === false || $formas_instaladas === false) {
        header('Location: ' . BASE_URL . 'error.php?codigo=formato_numero&volver=arsenal/mi_arsenal.php');
        exit;
    }

    // Validación F: Fecha real de calendario en formato YYYY-MM-DD
    $fecha_obj = DateTime::createFromFormat('Y-m-d', $fecha_adquisicion);
    if (!$fecha_obj || $fecha_obj->format('Y-m-d') !== $fecha_adquisicion) {
        header('Location: ' . BASE_URL . 'error.php?codigo=formato_fecha&volver=arsenal/mi_arsenal.php');
        exit;
    }

    // -------------------------------------------------------
    // 3. ACTUALIZACIÓN SEGURA EN MYSQL (SENTENCIA PREPARADA)
    // -------------------------------------------------------
    // Mantenemos AND id_usuario = ? en el WHERE como doble barrera de seguridad
    $sql_upd = "UPDATE arsenal
                SET tipo = ?, nombre_objeto = ?, maestria_req = ?, formas_instaladas = ?, fecha_adquisicion = ?
                WHERE id = ? AND id_usuario = ?";
    $stmt_upd = mysqli_prepare($conexion, $sql_upd);

    if (!$stmt_upd) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=arsenal/mi_arsenal.php');
        exit;
    }

    // Tipos: s (tipo), s (nombre_objeto), i (maestria_req), i (formas_instaladas), s (fecha_adquisicion), i (id), i (id_usuario)
    mysqli_stmt_bind_param(
        $stmt_upd,
        'ssiisii',
        $tipo,
        $nombre_objeto,
        $maestria_req,
        $formas_instaladas,
        $fecha_adquisicion,
        $id_objeto,
        $id_usuario
    );

    if (mysqli_stmt_execute($stmt_upd)) {
        mysqli_stmt_close($stmt_upd);
        // Patrón Post-Redirect-Get: redirigimos al listado con aviso de edición exitosa
        header('Location: ' . BASE_URL . 'arsenal/mi_arsenal.php?msg=editado');
        exit;
    } else {
        mysqli_stmt_close($stmt_upd);
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=arsenal/mi_arsenal.php');
        exit;
    }
}

// -------------------------------------------------------
// 4. CARGA DEL OBJETO PARA MOSTRAR EL FORMULARIO (GET)
// -------------------------------------------------------
$id_objeto = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id_objeto <= 0) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=arsenal/mi_arsenal.php');
    exit;
}

// Filtramos por id Y por id_usuario para impedir que alguien abra un ?id= ajeno
$sql_item = "SELECT id, tipo, nombre_objeto, maestria_req, formas_instaladas, fecha_adquisicion
             FROM arsenal
             WHERE id = ? AND id_usuario = ?";
$stmt_item = mysqli_prepare($conexion, $sql_item);

if (!$stmt_item) {
    header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=arsenal/mi_arsenal.php');
    exit;
}

mysqli_stmt_bind_param($stmt_item, 'ii', $id_objeto, $id_usuario);
mysqli_stmt_execute($stmt_item);
$res_item = mysqli_stmt_get_result($stmt_item);
$objeto   = mysqli_fetch_assoc($res_item);
mysqli_stmt_close($stmt_item);

// Si el registro no existe o pertenece a otro jugador, redirigimos a error.php
if (!$objeto) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=arsenal/mi_arsenal.php');
    exit;
}

// 5. Cargamos la cabecera dinámica
$titulo_pagina = 'Editar Equipamiento';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Editar Equipamiento</h2>
        <p class="subtitulo-modulo">
            Actualiza las Formas instaladas, el rango de maestría o los datos de
            <strong><?php echo htmlspecialchars($objeto['nombre_objeto']); ?></strong>.
        </p>
    </div>
    <div class="acciones-modulo">
        <a href="<?php echo BASE_URL; ?>arsenal/mi_arsenal.php" class="btn-secundario">Volver a Mi Arsenal</a>
    </div>
</section>

<section class="caja-formulario-amplia">
    <h3>Modificar datos del objeto</h3>

    <form action="<?php echo BASE_URL; ?>arsenal/editar.php" method="POST">
        <!-- ID oculto del registro que vamos a actualizar -->
        <input type="hidden" name="id" value="<?php echo (int) $objeto['id']; ?>">

        <div class="fila-dos-columnas">
            <div class="campo-form">
                <label for="tipo">Tipo de equipamiento:</label>
                <select id="tipo" name="tipo" required>
                    <?php foreach ($tipos_validos as $opcion): ?>
                        <option
                            value="<?php echo htmlspecialchars($opcion); ?>"
                            <?php echo ($opcion === $objeto['tipo']) ? 'selected' : ''; ?>
                        >
                            <?php echo htmlspecialchars($opcion); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="campo-form">
                <label for="nombre_objeto">Nombre del objeto (máx. 100 caracteres):</label>
                <input
                    type="text"
                    id="nombre_objeto"
                    name="nombre_objeto"
                    maxlength="100"
                    required
                    value="<?php echo htmlspecialchars($objeto['nombre_objeto']); ?>"
                >
            </div>
        </div>

        <div class="fila-dos-columnas">
            <div class="campo-form">
                <label for="maestria_req">Rango de Maestría requerido (0 - 30):</label>
                <input
                    type="number"
                    id="maestria_req"
                    name="maestria_req"
                    min="0"
                    max="30"
                    required
                    value="<?php echo (int) $objeto['maestria_req']; ?>"
                >
                <small class="ayuda-campo">Indica 0 si no exige Rango de Maestría mínimo.</small>
            </div>

            <div class="campo-form">
                <label for="formas_instaladas">Formas instaladas (0 - 100):</label>
                <input
                    type="number"
                    id="formas_instaladas"
                    name="formas_instaladas"
                    min="0"
                    max="100"
                    required
                    value="<?php echo (int) $objeto['formas_instaladas']; ?>"
                >
                <small class="ayuda-campo">Número de Formas aplicadas actualmente a este objeto.</small>
            </div>
        </div>

        <div class="campo-form">
            <label for="fecha_adquisicion">Fecha de adquisición:</label>
            <input
                type="date"
                id="fecha_adquisicion"
                name="fecha_adquisicion"
                required
                value="<?php echo htmlspecialchars($objeto['fecha_adquisicion']); ?>"
            >
        </div>

        <div class="acciones-form">
            <button type="submit" class="btn-primario">Guardar cambios</button>
            <a href="<?php echo BASE_URL; ?>arsenal/mi_arsenal.php" class="btn-secundario">Cancelar</a>
        </div>
    </form>
</section>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>