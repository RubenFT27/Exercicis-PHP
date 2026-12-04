<?php
// =======================================================
// ARCHIVO: acces.php
// FUNCIÓN: Panel principal dinámico según el rol conectado
//          (lotus, cefalon y babytenno).
// =======================================================

// 1. Control de acceso ANTES de imprimir HTML:
//    auth.php carga conexion.php ($conexion y BASE_URL) y exige sesión activa.
require_once 'config/auth.php';
requerir_login();

// Recuperamos los datos básicos de la sesión activa
$usuario_id     = (int) $_SESSION['usuario_id'];
$usuario_nombre = $_SESSION['usuario_nombre'];
$usuario_rol    = $_SESSION['usuario_rol'];

// 2. Consultas de métricas rápidas a la base de datos (mysqli)

// A) Objetos en el Arsenal del usuario actual (sentencia preparada por llevar parámetro)
$total_mi_arsenal = 0;
$sql_arsenal = "SELECT COUNT(*) AS total FROM arsenal WHERE id_usuario = ?";
$stmt_arsenal = mysqli_prepare($conexion, $sql_arsenal);

if ($stmt_arsenal) {
    mysqli_stmt_bind_param($stmt_arsenal, 'i', $usuario_id);
    mysqli_stmt_execute($stmt_arsenal);
    $res_arsenal = mysqli_stmt_get_result($stmt_arsenal);
    $fila_arsenal = mysqli_fetch_assoc($res_arsenal);
    $total_mi_arsenal = (int) ($fila_arsenal['total'] ?? 0);
    mysqli_stmt_close($stmt_arsenal);
}

// B) Total de guías publicadas en la plataforma (consulta fija sin entrada de usuario)
$total_guias = 0;
$res_guias = mysqli_query($conexion, "SELECT COUNT(*) AS total FROM guias");
if ($res_guias) {
    $fila_guias = mysqli_fetch_assoc($res_guias);
    $total_guias = (int) ($fila_guias['total'] ?? 0);
}

// C) Métricas extra para Moderadores (cefalon) y Administrador (lotus)
$total_categorias = 0;
if (tiene_rol(['lotus', 'cefalon'])) {
    $res_cat = mysqli_query($conexion, "SELECT COUNT(*) AS total FROM categorias");
    if ($res_cat) {
        $fila_cat = mysqli_fetch_assoc($res_cat);
        $total_categorias = (int) ($fila_cat['total'] ?? 0);
    }
}

// D) Métricas globales exclusivas para Administrador (lotus)
$total_usuarios     = 0;
$total_valoraciones = 0;
if (tiene_rol(['lotus'])) {
    $res_usr = mysqli_query($conexion, "SELECT COUNT(*) AS total FROM usuarios");
    if ($res_usr) {
        $fila_usr = mysqli_fetch_assoc($res_usr);
        $total_usuarios = (int) ($fila_usr['total'] ?? 0);
    }

    $res_val = mysqli_query($conexion, "SELECT COUNT(*) AS total FROM valoraciones");
    if ($res_val) {
        $fila_val = mysqli_fetch_assoc($res_val);
        $total_valoraciones = (int) ($fila_val['total'] ?? 0);
    }
}

// 3. Mensajes descriptivos de bienvenida personalizados según el rol
$mensajes_rol = [
    'lotus'     => 'Tienes control total del Sistema Origen: administra usuarios, revisa estadísticas globales y gestiona todo el catálogo.',
    'cefalon'   => 'Tienes permisos de moderación: puedes publicar, editar o eliminar guías y organizar las categorías del catálogo.',
    'babytenno' => 'Explora las guías de supervivencia, organiza tu Arsenal personal y consulta los precios del Mercado de Maroo.'
];
$descripcion_rol = $mensajes_rol[$usuario_rol] ?? $mensajes_rol['babytenno'];

// 4. Cargamos la cabecera dinámica
$titulo_pagina = 'Panel Principal';
require_once 'header.php';
?>

<!-- BANNER DE BIENVENIDA -->
<section class="banner-panel">
    <div class="banner-texto">
        <h2>Bienvenido al Orbitador, <?php echo htmlspecialchars($usuario_nombre); ?></h2>
        <p><?php echo htmlspecialchars($descripcion_rol); ?></p>
    </div>
    <div class="banner-rango">
        <span class="etiqueta-rango">Rango activo:</span>
        <span class="badge-rol rol-<?php echo htmlspecialchars($usuario_rol); ?>">
            <?php echo strtoupper(htmlspecialchars($usuario_rol)); ?>
        </span>
    </div>
</section>

<!-- FILA DE MÉTRICAS REALES (DINÁMICA POR ROL) -->
<section class="bloque-panel">
    <h3>Estado del Sistema</h3>
    <div class="grid-metricas">
        <article class="tarjeta-metrica">
            <span class="numero-metrica"><?php echo $total_guias; ?></span>
            <span class="etiqueta-metrica">Guías disponibles</span>
        </article>

        <article class="tarjeta-metrica">
            <span class="numero-metrica"><?php echo $total_mi_arsenal; ?></span>
            <span class="etiqueta-metrica">Objetos en tu Arsenal</span>
        </article>

        <?php if (tiene_rol(['lotus', 'cefalon'])): ?>
            <article class="tarjeta-metrica metrica-mod">
                <span class="numero-metrica"><?php echo $total_categorias; ?></span>
                <span class="etiqueta-metrica">Categorías activas</span>
            </article>
        <?php endif; ?>

        <?php if (tiene_rol(['lotus'])): ?>
            <article class="tarjeta-metrica metrica-admin">
                <span class="numero-metrica"><?php echo $total_usuarios; ?></span>
                <span class="etiqueta-metrica">Usuarios registrados</span>
            </article>

            <article class="tarjeta-metrica metrica-admin">
                <span class="numero-metrica"><?php echo $total_valoraciones; ?></span>
                <span class="etiqueta-metrica">Valoraciones recibidas</span>
            </article>
        <?php endif; ?>
    </div>
</section>

<!-- BLOQUE 1: OPERACIONES TENNO (VISIBLE PARA TODOS LOS ROLES) -->
<section class="bloque-panel">
    <h3>Operaciones Tenno</h3>
    <div class="grid-tarjetas">
        <article class="tarjeta-panel">
            <h4>Catálogo de Guías</h4>
            <p>Consulta tutoriales por categoría o dificultad y valora las mejores guías con estrellas.</p>
            <a href="<?php echo BASE_URL; ?>guias/listar.php" class="btn-primario">Explorar Guías</a>
        </article>

        <article class="tarjeta-panel">
            <h4>Mi Arsenal Personal</h4>
            <p>Registra tus Warframes, armas y Formas instaladas, o descarga tu inventario en CSV.</p>
            <a href="<?php echo BASE_URL; ?>arsenal/mi_arsenal.php" class="btn-primario">Gestionar Arsenal</a>
        </article>

        <article class="tarjeta-panel">
            <h4>Mercado de Maroo</h4>
            <p>Consulta precios en Platinum en tiempo real conectados a la API de Warframe Market.</p>
            <a href="<?php echo BASE_URL; ?>mercado/maroo.php" class="btn-secundario">Abrir Mercado</a>
        </article>
    </div>
</section>

<?php if (tiene_rol(['lotus', 'cefalon'])): ?>
<!-- BLOQUE 2: MODERACIÓN DE CONTENIDO (SOLO CEFALÓN Y LOTUS) -->
<section class="bloque-panel bloque-moderacion">
    <h3>Moderación de Contenido <span class="badge-rol rol-cefalon">CEFALÓN / LOTUS</span></h3>
    <div class="grid-tarjetas">
        <article class="tarjeta-panel">
            <h4>Publicar Nueva Guía</h4>
            <p>Redacta nuevas guías para ayudar a los Babytennos e ilustra los artículos subiendo imágenes.</p>
            <a href="<?php echo BASE_URL; ?>guias/crear.php" class="btn-primario">Crear Guía</a>
        </article>

        <article class="tarjeta-panel">
            <h4>Gestión de Categorías</h4>
            <p>Crea, renombra o elimina categorías temáticas del catálogo manteniendo la integridad de las guías.</p>
            <a href="<?php echo BASE_URL; ?>guias/categorias.php" class="btn-secundario">Gestionar Categorías</a>
        </article>
    </div>
</section>
<?php endif; ?>

<?php if (tiene_rol(['lotus'])): ?>
<!-- BLOQUE 3: ADMINISTRACIÓN CENTRAL (EXCLUSIVO LOTUS) -->
<section class="bloque-panel bloque-admin">
    <h3>Administración Central <span class="badge-rol rol-lotus">EXCLUSIVO LOTUS</span></h3>
    <div class="grid-tarjetas">
        <article class="tarjeta-panel">
            <h4>Estadísticas Globales</h4>
            <p>Visualiza el resumen del sistema: guías mejor valoradas, actividad y equipamiento más popular.</p>
            <a href="<?php echo BASE_URL; ?>admin/estadisticas.php" class="btn-primario">Ver Estadísticas</a>
        </article>

        <article class="tarjeta-panel">
            <h4>Gestión de Usuarios y Roles</h4>
            <p>Consulta todas las cuentas registradas y asciende o modifica rangos entre Babytenno, Cefalón y Lotus.</p>
            <a href="<?php echo BASE_URL; ?>admin/usuarios.php" class="btn-secundario">Administrar Usuarios</a>
        </article>
    </div>
</section>
<?php endif; ?>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>