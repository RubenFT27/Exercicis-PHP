<?php
// =======================================================
// ARCHIVO: arsenal/agregar.php
// FUNCIÓN: Alta de nuevo equipamiento en el Arsenal personal
//          (CRUD 2 - Create).
// PERMISOS: Todos los roles logueados (babytenno, cefalon, lotus).
// =======================================================

// 1. Control de acceso ANTES de imprimir HTML
require_once '../config/auth.php';
requerir_login();

// Lista blanca de tipos permitidos (coincide exactamente con el ENUM de MySQL)
$tipos_validos = [
    'Warframe',
    'Arma Primaria',
    'Arma Secundaria',
    'Cuerpo a Cuerpo',
    'Compañero'
];

// -------------------------------------------------------
// 2. PROCESAMIENTO DEL FORMULARIO (POST)
// -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // El propietario se toma siempre de la sesión, nunca de un campo del formulario
    $id_usuario        = (int) $_SESSION['usuario_id'];
    $tipo              = $_POST['tipo'] ?? '';
    $nombre_objeto     = trim($_POST['nombre_objeto'] ?? '');
    $maestria_raw      = trim($_POST['maestria_req'] ?? '');
    $formas_raw        = trim($_POST['formas_instaladas'] ?? '');
    $fecha_adquisicion = trim($_POST['fecha_adquisicion'] ?? '');

    // Validación A: Campos obligatorios vacíos
    // Comparamos con '' en lugar de empty() porque '0' es un valor válido
    if (
        $tipo === '' ||
        $nombre_objeto === '' ||
        $maestria_raw === '' ||
        $formas_raw === '' ||
        $fecha_adquisicion === ''
    ) {
        header('Location: ' . BASE_URL . 'error.php?codigo=campos_vacios&volver=arsenal/agregar.php');
        exit;
    }

    // Validación B: El tipo debe pertenecer exactamente a los valores del ENUM
    if (!in_array($tipo, $tipos_validos, true)) {
        header('Location: ' . BASE_URL . 'error.php?codigo=campos_vacios&volver=arsenal/agregar.php');
        exit;
    }

    // Validación C: Longitud máxima acorde con VARCHAR(100) en MySQL
    if (mb_strlen($nombre_objeto, 'UTF-8') > 100) {
        header('Location: ' . BASE_URL . 'error.php?codigo=campos_vacios&volver=arsenal/agregar.php');
        exit;
    }

    // Validación D: Enteros válidos dentro de rango (TINYINT UNSIGNED)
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
        header('Location: ' . BASE_URL . 'error.php?codigo=formato_numero&volver=arsenal/agregar.php');
        exit;
    }

    // Validación E: Fecha real en formato YYYY-MM-DD (descarta fechas como 2026-02-31)
    $fecha_obj = DateTime::createFromFormat('Y-m-d', $fecha_adquisicion);
    if (!$fecha_obj || $fecha_obj->format('Y-m-d') !== $fecha_adquisicion) {
        header('Location: ' . BASE_URL . 'error.php?codigo=formato_fecha&volver=arsenal/agregar.php');
        exit;
    }

    // -------------------------------------------------------
    // 3. INSERCIÓN SEGURA EN MYSQL (SENTENCIA PREPARADA)
    // -------------------------------------------------------
    $sql_insert = "INSERT INTO arsenal (id_usuario, tipo, nombre_objeto, maestria_req, formas_instaladas, fecha_adquisicion)
                   VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conexion, $sql_insert);

    if (!$stmt) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=arsenal/agregar.php');
        exit;
    }

    // Tipos: i (id_usuario), s (tipo), s (nombre_objeto), i (maestria_req), i (formas_instaladas), s (fecha_adquisicion)
    mysqli_stmt_bind_param(
        $stmt,
        'issiis',
        $id_usuario,
        $tipo,
        $nombre_objeto,
        $maestria_req,
        $formas_instaladas,
        $fecha_adquisicion
    );

    if (mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        // Patrón Post-Redirect-Get: redirigimos al listado con aviso de éxito
        header('Location: ' . BASE_URL . 'arsenal/mi_arsenal.php?msg=agregado');
        exit;
    } else {
        mysqli_stmt_close($stmt);
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=arsenal/agregar.php');
        exit;
    }
}

// Fecha actual por defecto para agilizar el alta en el formulario
$fecha_hoy = date('Y-m-d');

// 4. Cargamos la cabecera dinámica
$titulo_pagina = 'Añadir al Arsenal';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Añadir Equipamiento al Arsenal</h2>
        <p class="subtitulo-modulo">
            Registra un nuevo Warframe, arma o compañero en tu inventario personal.
        </p>
    </div>
    <div class="acciones-modulo">
        <a href="<?php echo BASE_URL; ?>arsenal/mi_arsenal.php" class="btn-secundario">Volver a Mi Arsenal</a>
    </div>
</section>

<section class="caja-formulario-amplia">
    <h3>Datos del equipamiento</h3>

    <form action="<?php echo BASE_URL; ?>arsenal/agregar.php" method="POST">
        <div class="fila-dos-columnas">
            <div class="campo-form">
                <label for="tipo">Tipo de equipamiento:</label>
                <select id="tipo" name="tipo" required>
                    <option value="">-- Selecciona un tipo --</option>
                    <?php foreach ($tipos_validos as $opcion): ?>
                        <option value="<?php echo htmlspecialchars($opcion); ?>">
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
                    placeholder="Ej: Rhino Prime, Ignis Wraith, Carrier..."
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
                    value="0"
                    required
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
                    value="0"
                    required
                >
                <small class="ayuda-campo">Número de Formas aplicadas a la configuración del objeto.</small>
            </div>
        </div>

        <div class="campo-form">
            <label for="fecha_adquisicion">Fecha de adquisición:</label>
            <input
                type="date"
                id="fecha_adquisicion"
                name="fecha_adquisicion"
                value="<?php echo htmlspecialchars($fecha_hoy); ?>"
                required
            >
        </div>

        <div class="acciones-form">
            <button type="submit" class="btn-primario">Guardar en mi Arsenal</button>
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