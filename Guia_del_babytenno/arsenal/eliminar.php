<?php
// =======================================================
// ARCHIVO: arsenal/eliminar.php
// FUNCIÓN: Confirmación en PHP puro y borrado definitivo de un objeto
//          del Arsenal personal (CRUD 2 - Delete).
// PERMISOS: Todos los roles logueados (solo sobre registros propios).
// =======================================================

// 1. Control de acceso ANTES de enviar cualquier HTML
require_once '../config/auth.php';
requerir_login();

// El ID del propietario sale siempre de la sesión activa en el servidor
$id_usuario = (int) $_SESSION['usuario_id'];

// -------------------------------------------------------
// 2. PROCESAMIENTO DEL BORRADO DEFINITIVO (POST)
// -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_objeto = (int) ($_POST['id'] ?? 0);

    if ($id_objeto <= 0) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=arsenal/mi_arsenal.php');
        exit;
    }

    // A) Comprobamos que el objeto existe Y pertenece al usuario conectado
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

    // B) Eliminamos el registro manteniendo AND id_usuario = ? como doble barrera
    $stmt_del = mysqli_prepare($conexion, "DELETE FROM arsenal WHERE id = ? AND id_usuario = ?");
    if (!$stmt_del) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=arsenal/mi_arsenal.php');
        exit;
    }

    mysqli_stmt_bind_param($stmt_del, 'ii', $id_objeto, $id_usuario);

    if (mysqli_stmt_execute($stmt_del)) {
        mysqli_stmt_close($stmt_del);
        // Patrón Post-Redirect-Get: redirigimos al listado con aviso de borrado
        header('Location: ' . BASE_URL . 'arsenal/mi_arsenal.php?msg=eliminado');
        exit;
    } else {
        mysqli_stmt_close($stmt_del);
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=arsenal/mi_arsenal.php');
        exit;
    }
}

// -------------------------------------------------------
// 3. PANTALLA DE CONFIRMACIÓN PREVIA (GET)
// -------------------------------------------------------
$id_objeto = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id_objeto <= 0) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=arsenal/mi_arsenal.php');
    exit;
}

// Cargamos los datos del objeto filtrando estrictamente por id y por id_usuario
$sql = "SELECT id, tipo, nombre_objeto, maestria_req, formas_instaladas, fecha_adquisicion
        FROM arsenal
        WHERE id = ? AND id_usuario = ?";
$stmt = mysqli_prepare($conexion, $sql);

if (!$stmt) {
    header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=arsenal/mi_arsenal.php');
    exit;
}

mysqli_stmt_bind_param($stmt, 'ii', $id_objeto, $id_usuario);
mysqli_stmt_execute($stmt);
$res    = mysqli_stmt_get_result($stmt);
$objeto = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

// Si el objeto no existe o pertenece a otro jugador, redirigimos a error.php
if (!$objeto) {
    header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=arsenal/mi_arsenal.php');
    exit;
}

// Mapeo de clases CSS para la insignia del tipo de equipamiento
$clases_tipo = [
    'Warframe'        => 'tipo-warframe',
    'Arma Primaria'   => 'tipo-primaria',
    'Arma Secundaria' => 'tipo-secundaria',
    'Cuerpo a Cuerpo' => 'tipo-melee',
    'Compañero'       => 'tipo-companero'
];
$clase_tipo = $clases_tipo[$objeto['tipo']] ?? 'tipo-companero';
$fecha_fmt  = date('d/m/Y', strtotime($objeto['fecha_adquisicion']));

// 4. Cargamos la cabecera dinámica
$titulo_pagina = 'Eliminar Equipamiento';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Eliminar Equipamiento</h2>
        <p class="subtitulo-modulo">Revisa los datos del objeto antes de confirmar su borrado definitivo.</p>
    </div>
    <div class="acciones-modulo">
        <a href="<?php echo BASE_URL; ?>arsenal/mi_arsenal.php" class="btn-secundario">Volver a Mi Arsenal</a>
    </div>
</section>

<!-- CAJA DE CONFIRMACIÓN EN PHP PURO (SIN JAVASCRIPT) -->
<section class="caja-confirmacion">
    <h3>¿Estás seguro de que quieres eliminar este objeto de tu Arsenal?</h3>
    <p>
        Esta acción retirará permanentemente el equipamiento de tu inventario personal.
        <strong>No se puede deshacer.</strong>
    </p>

    <div class="resumen-confirmacion">
        <span class="badge-tipo <?php echo htmlspecialchars($clase_tipo); ?>">
            <?php echo htmlspecialchars($objeto['tipo']); ?>
        </span>

        <h4><?php echo htmlspecialchars($objeto['nombre_objeto']); ?></h4>

        <p class="tarjeta-guia-autor">
            Maestría requerida: <strong>RM <?php echo (int) $objeto['maestria_req']; ?></strong>
            &middot; Formas instaladas: <strong><?php echo (int) $objeto['formas_instaladas']; ?></strong>
            &middot; Adquirido el <?php echo $fecha_fmt; ?>
        </p>
    </div>

    <form action="<?php echo BASE_URL; ?>arsenal/eliminar.php" method="POST" class="acciones-confirmacion">
        <input type="hidden" name="id" value="<?php echo (int) $objeto['id']; ?>">
        <button type="submit" class="btn-peligro">Sí, eliminar definitivamente</button>
        <a href="<?php echo BASE_URL; ?>arsenal/mi_arsenal.php" class="btn-secundario">Cancelar</a>
    </form>
</section>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>