<?php
// =======================================================
// ARCHIVO: arsenal/mi_arsenal.php
// FUNCIÓN: Lectura del inventario personal del usuario conectado
//          (CRUD 2 - Read).
// PERMISOS: Todos los roles logueados (babytenno, cefalon, lotus).
// =======================================================

// 1. Control de acceso ANTES de enviar cualquier HTML:
//    auth.php carga conexion.php ($conexion y BASE_URL) y exige sesión activa.
require_once '../config/auth.php';
requerir_login();

// Recuperamos el ID del usuario conectado desde la sesión
$usuario_id = (int) $_SESSION['usuario_id'];

// -------------------------------------------------------
// 2. CONSULTA DEL ARSENAL PRIVADO (SENTENCIA PREPARADA)
// -------------------------------------------------------
// Filtramos estrictamente por id_usuario = ? para garantizar el aislamiento
// entre cuentas: cada jugador solo ve su propio equipamiento.
$objetos = [];
$sql = "SELECT a.id, a.tipo, a.nombre_objeto, a.maestria_req, a.formas_instaladas, a.tiene_catalizador, a.fecha_adquisicion, 
        (SELECT COUNT(*) FROM arsenal_builds b WHERE b.id_arsenal = a.id) AS total_build
        FROM arsenal a
        WHERE a.id_usuario = ?
        ORDER BY a.fecha_adquisicion DESC, a.id DESC";

$stmt = mysqli_prepare($conexion, $sql);
if (!$stmt) {
    header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=acces.php');
    exit;
}

mysqli_stmt_bind_param($stmt, 'i', $usuario_id);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

// Contadores para el resumen rápido del inventario (calculados al recorrer las filas)
$total_objetos    = 0;
$total_formas     = 0;
$total_warframes  = 0;

while ($fila = mysqli_fetch_assoc($resultado)) {
    $objetos[] = $fila;
    $total_objetos++;
    $total_formas += (int) $fila['formas_instaladas'];

    if ($fila['tipo'] === 'Warframe') {
        $total_warframes++;
    }
}
mysqli_stmt_close($stmt);

// -------------------------------------------------------
// 3. PREPARACIÓN DE AVISOS Y CLASES VISUALES POR TIPO
// -------------------------------------------------------
// Mensajes de confirmación tras redirecciones (patrón Post-Redirect-Get)
$mensajes_ok = [
    'agregado'  => 'Objeto añadido correctamente a tu Arsenal.',
    'editado'   => 'Los datos del objeto se han actualizado correctamente.',
    'eliminado' => 'El objeto se ha eliminado de tu Arsenal.'
];
$aviso_exito = $mensajes_ok[$_GET['msg'] ?? ''] ?? '';

// Diccionario para asignar una clase CSS limpia a cada valor del ENUM 'tipo'
$clases_tipo = [
    'Warframe'        => 'tipo-warframe',
    'Arma Primaria'   => 'tipo-primaria',
    'Arma Secundaria' => 'tipo-secundaria',
    'Cuerpo a Cuerpo' => 'tipo-melee',
    'Compañero'       => 'tipo-companero'
];

// 4. Cargamos la cabecera dinámica
$titulo_pagina = 'Mi Arsenal Personal';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Mi Arsenal Personal</h2>
        <p class="subtitulo-modulo">
            Gestiona tus Warframes, armas y compañeros registrados en tu Orbitador.
        </p>
    </div>
    <div class="acciones-modulo">
        <a href="<?php echo BASE_URL; ?>arsenal/agregar.php" class="btn-primario">Añadir Equipo</a>
        <?php if (!empty($objetos)): ?>
            <a href="<?php echo BASE_URL; ?>arsenal/exportar.php" class="btn-secundario">Exportar a CSV</a>
        <?php endif; ?>
        <a href="<?php echo BASE_URL; ?>acces.php" class="btn-secundario">Volver al Panel</a>
    </div></section>

<?php if ($aviso_exito !== ''): ?>
    <div class="aviso-exito">
        <?php echo htmlspecialchars($aviso_exito); ?>
    </div>
<?php endif; ?>

<!-- RESUMEN RÁPIDO DEL INVENTARIO PERSONAL -->
<section class="bloque-panel">
    <div class="grid-metricas">
        <article class="tarjeta-metrica">
            <span class="numero-metrica"><?php echo $total_objetos; ?></span>
            <span class="etiqueta-metrica">Objetos en tu Arsenal</span>
        </article>

        <article class="tarjeta-metrica">
            <span class="numero-metrica"><?php echo $total_warframes; ?></span>
            <span class="etiqueta-metrica">Warframes registrados</span>
        </article>

        <article class="tarjeta-metrica">
            <span class="numero-metrica"><?php echo $total_formas; ?></span>
            <span class="etiqueta-metrica">Formas totales instaladas</span>
        </article>
    </div>
</section>

<?php if (empty($objetos)): ?>
    <!-- ESTADO VACÍO PARA USUARIOS SIN EQUIPAMIENTO TODAVÍA -->
    <section class="estado-vacio">
        <p>Tu Arsenal está vacío todavía. Registra tu primer Warframe o arma para empezar a llevar tu progreso.</p>
        <a href="<?php echo BASE_URL; ?>arsenal/agregar.php" class="btn-primario">Añadir mi primer objeto</a>
    </section>
<?php else: ?>
    <!-- TABLA DE EQUIPAMIENTO DEL USUARIO -->
    <section class="bloque-tabla">
        <h3>Equipamiento registrado (<?php echo $total_objetos; ?>)</h3>

        <div class="tabla-responsive">
            <table class="tabla-datos">
                <thead>
                    <tr>
                        <th>Tipo</th>
                        <th>Nombre del objeto</th>
                        <th>Maestría req.</th>
                        <th>Formas</th>
                        <th>Build</th>
                        <th>Fecha de adquisición</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($objetos as $item): ?>
                        <?php
                        $clase_tipo = $clases_tipo[$item['tipo']] ?? 'tipo-companero';
                        $fecha_fmt  = date('d/m/Y', strtotime($item['fecha_adquisicion']));
                        ?>
                        <tr>
                            <td>
                                <span class="badge-tipo <?php echo htmlspecialchars($clase_tipo); ?>">
                                    <?php echo htmlspecialchars($item['tipo']); ?>
                                </span>
                            </td>
                            <td>
                                <strong><?php echo htmlspecialchars($item['nombre_objeto']); ?></strong>
                            </td>
                            <td>
                                RM <?php echo (int) $item['maestria_req']; ?>
                            </td>
                            <td>
                                <span class="badge-contador">
                                    <?php echo (int) $item['formas_instaladas']; ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge-contador">
                                    <?php echo (int) $item['total_build']; ?> equip.
                                </span>
                            </td>
                            <td>
                                <?php echo $fecha_fmt; ?>
                            </td>
                            <td class="celda-acciones">
                                <a href="<?php echo BASE_URL; ?>arsenal/inspeccionar.php?id=<?php echo (int) $item['id']; ?>" class="btn-tabla btn-tabla-primario">
                                    Inspeccionar
                                </a>
                                <a href="<?php echo BASE_URL; ?>arsenal/editar.php?id=<?php echo (int) $item['id']; ?>" class="btn-tabla">
                                    Editar
                                </a>
                                <a href="<?php echo BASE_URL; ?>arsenal/eliminar.php?id=<?php echo (int) $item['id']; ?>" class="btn-tabla btn-tabla-peligro">
                                    Eliminar
                                </a>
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