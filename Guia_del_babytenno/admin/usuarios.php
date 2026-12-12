<?php
// =======================================================
// ARCHIVO: admin/usuarios.php
// FUNCIÓN: Listado con filtros (nombre y rango), cambio de roles
//          y eliminación de cuentas en PHP puro (sin JS).
// PERMISOS: Exclusivo administrador (lotus).
// =======================================================

// 1. Control de acceso ANTES de imprimir HTML:
//    auth.php carga conexion.php ($conexion y BASE_URL) y exige rol 'lotus'.
require_once '../config/auth.php';
requerir_rol(['lotus']);

// ID del administrador conectado (protegido contra auto-cambio y auto-borrado)
$admin_actual_id = (int) $_SESSION['usuario_id'];

// Lista blanca de roles permitidos (coincide con el ENUM de la tabla usuarios)
$roles_validos = ['babytenno', 'cefalon', 'lotus'];

// -------------------------------------------------------
// 2. PROCESAMIENTO DE ACCIONES ADMINISTRATIVAS (POST)
// -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion      = $_POST['accion'] ?? '';
    $id_objetivo = (int) ($_POST['id_usuario'] ?? 0);

    // ---------------------------------------------------
    // ACCIÓN A: CAMBIAR ROL DE UN USUARIO
    // ---------------------------------------------------
    if ($accion === 'cambiar_rol') {
        $nuevo_rol = $_POST['nuevo_rol'] ?? '';

        if ($id_objetivo <= 0) {
            header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=admin/usuarios.php');
            exit;
        }

        // Impedir que el admin conectado se cambie su propio rol
        if ($id_objetivo === $admin_actual_id) {
            header('Location: ' . BASE_URL . 'error.php?codigo=auto_cambio_rol&volver=admin/usuarios.php');
            exit;
        }

        // Validar contra la lista blanca de roles
        if (!in_array($nuevo_rol, $roles_validos, true)) {
            header('Location: ' . BASE_URL . 'error.php?codigo=rol_invalido&volver=admin/usuarios.php');
            exit;
        }

        // Comprobar que la cuenta objetivo existe
        $stmt_ex = mysqli_prepare($conexion, "SELECT id, rol FROM usuarios WHERE id = ?");
        if (!$stmt_ex) {
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=admin/usuarios.php');
            exit;
        }

        mysqli_stmt_bind_param($stmt_ex, 'i', $id_objetivo);
        mysqli_stmt_execute($stmt_ex);
        $res_ex = mysqli_stmt_get_result($stmt_ex);
        $usuario_objetivo = mysqli_fetch_assoc($res_ex);
        mysqli_stmt_close($stmt_ex);

        if (!$usuario_objetivo) {
            header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=admin/usuarios.php');
            exit;
        }

        if ($usuario_objetivo['rol'] === $nuevo_rol) {
            header('Location: ' . BASE_URL . 'admin/usuarios.php?msg=sin_cambios');
            exit;
        }

        $stmt_upd = mysqli_prepare($conexion, "UPDATE usuarios SET rol = ? WHERE id = ?");
        if (!$stmt_upd) {
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=admin/usuarios.php');
            exit;
        }

        mysqli_stmt_bind_param($stmt_upd, 'si', $nuevo_rol, $id_objetivo);

        if (mysqli_stmt_execute($stmt_upd)) {
            mysqli_stmt_close($stmt_upd);
            header('Location: ' . BASE_URL . 'admin/usuarios.php?msg=rol_actualizado');
            exit;
        } else {
            mysqli_stmt_close($stmt_upd);
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=admin/usuarios.php');
            exit;
        }

    // ---------------------------------------------------
    // ACCIÓN B: ELIMINAR UNA CUENTA DEFINITIVAMENTE
    // ---------------------------------------------------
    } elseif ($accion === 'eliminar_usuario') {
        if ($id_objetivo <= 0) {
            header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=admin/usuarios.php');
            exit;
        }

        // Impedir que el admin se elimine a sí mismo
        if ($id_objetivo === $admin_actual_id) {
            header('Location: ' . BASE_URL . 'error.php?codigo=auto_eliminacion&volver=admin/usuarios.php');
            exit;
        }

        // 1. Verificar que el usuario existe
        $stmt_ex = mysqli_prepare($conexion, "SELECT id FROM usuarios WHERE id = ?");
        if (!$stmt_ex) {
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=admin/usuarios.php');
            exit;
        }

        mysqli_stmt_bind_param($stmt_ex, 'i', $id_objetivo);
        mysqli_stmt_execute($stmt_ex);
        mysqli_stmt_store_result($stmt_ex);

        if (mysqli_stmt_num_rows($stmt_ex) === 0) {
            mysqli_stmt_close($stmt_ex);
            header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=admin/usuarios.php');
            exit;
        }
        mysqli_stmt_close($stmt_ex);

        // 2. Localizar guías creadas por este usuario para limpiar sus valoraciones
        //    recibidas, sus portadas y las imágenes de su galería en uploads/.
        $guias_autor             = [];
        $imagenes_galeria_autor  = [];

        $stmt_g = mysqli_prepare($conexion, "SELECT id, imagen_url FROM guias WHERE id_autor = ?");
        if ($stmt_g) {
            mysqli_stmt_bind_param($stmt_g, 'i', $id_objetivo);
            mysqli_stmt_execute($stmt_g);
            $res_g = mysqli_stmt_get_result($stmt_g);
            while ($fila_g = mysqli_fetch_assoc($res_g)) {
                $guias_autor[] = $fila_g;
            }
            mysqli_stmt_close($stmt_g);
        }

        // Recogemos las imágenes de galería y limpiamos valoraciones de cada guía del autor
        if (!empty($guias_autor)) {
            $stmt_gal = mysqli_prepare($conexion, "SELECT ruta_imagen FROM guias_imagenes WHERE id_guia = ?");
            $stmt_val = mysqli_prepare($conexion, "DELETE FROM valoraciones WHERE id_guia = ?");

            foreach ($guias_autor as $guia_autor) {
                $id_guia_tmp = (int) $guia_autor['id'];

                if ($stmt_gal) {
                    mysqli_stmt_bind_param($stmt_gal, 'i', $id_guia_tmp);
                    mysqli_stmt_execute($stmt_gal);
                    $res_gal = mysqli_stmt_get_result($stmt_gal);
                    while ($fila_gal = mysqli_fetch_assoc($res_gal)) {
                        if (!empty($fila_gal['ruta_imagen'])) {
                            $imagenes_galeria_autor[] = $fila_gal['ruta_imagen'];
                        }
                    }
                }

                if ($stmt_val) {
                    mysqli_stmt_bind_param($stmt_val, 'i', $id_guia_tmp);
                    mysqli_stmt_execute($stmt_val);
                }
            }

            if ($stmt_gal) {
                mysqli_stmt_close($stmt_gal);
            }
            if ($stmt_val) {
                mysqli_stmt_close($stmt_val);
            }
        }

        // 3. Eliminar el usuario (ON DELETE CASCADE borra automáticamente
        //    su arsenal, sus valoraciones, sus guías y sus filas de guias_imagenes).
        $stmt_del = mysqli_prepare($conexion, "DELETE FROM usuarios WHERE id = ?");
        if (!$stmt_del) {
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=admin/usuarios.php');
            exit;
        }

        mysqli_stmt_bind_param($stmt_del, 'i', $id_objetivo);

        if (mysqli_stmt_execute($stmt_del)) {
            mysqli_stmt_close($stmt_del);

            // 4. Si el borrado en BD tuvo éxito, borramos del disco las portadas subidas
            foreach ($guias_autor as $guia_autor) {
                $img_url = $guia_autor['imagen_url'] ?? '';
                if (
                    strpos($img_url, 'uploads/') === 0 &&
                    $img_url !== 'uploads/default_guide.jpg'
                ) {
                    $ruta_fisica = dirname(__DIR__) . '/' . $img_url;
                    if (file_exists($ruta_fisica)) {
                        unlink($ruta_fisica);
                    }
                }
            }

            // 5. Borramos también del disco todas las capturas de galería de sus guías
            foreach ($imagenes_galeria_autor as $ruta_gal) {
                if (strpos($ruta_gal, 'uploads/') === 0) {
                    $ruta_fisica_gal = dirname(__DIR__) . '/' . $ruta_gal;
                    if (file_exists($ruta_fisica_gal)) {
                        unlink($ruta_fisica_gal);
                    }
                }
            }

            // Patrón PRG: redirigimos tras el borrado
            header('Location: ' . BASE_URL . 'admin/usuarios.php?msg=usuario_eliminado');
            exit;
        } else {
            mysqli_stmt_close($stmt_del);
            header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=admin/usuarios.php');
            exit;
        }

    } else {
        header('Location: ' . BASE_URL . 'error.php?codigo=metodo_invalido&volver=admin/usuarios.php');
        exit;
    }
}

// -------------------------------------------------------
// 3. CONFIRMACIÓN PREVIA DE BORRADO EN PHP PURO (GET)
// -------------------------------------------------------
$usuario_a_eliminar = null;
if (isset($_GET['eliminar_id'])) {
    $id_eliminar = (int) $_GET['eliminar_id'];

    if ($id_eliminar <= 0) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=admin/usuarios.php');
        exit;
    }

    if ($id_eliminar === $admin_actual_id) {
        header('Location: ' . BASE_URL . 'error.php?codigo=auto_eliminacion&volver=admin/usuarios.php');
        exit;
    }

    $sql_conf = "SELECT u.id, u.nombre, u.email, u.rol, u.fecha_registro,
                        (SELECT COUNT(*) FROM guias g WHERE g.id_autor = u.id) AS total_guias,
                        (SELECT COUNT(*) FROM arsenal a WHERE a.id_usuario = u.id) AS total_arsenal,
                        (SELECT COUNT(*) FROM valoraciones v WHERE v.id_usuario = u.id) AS total_valoraciones
                 FROM usuarios u
                 WHERE u.id = ?";

    $stmt_conf = mysqli_prepare($conexion, $sql_conf);
    if (!$stmt_conf) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=admin/usuarios.php');
        exit;
    }

    mysqli_stmt_bind_param($stmt_conf, 'i', $id_eliminar);
    mysqli_stmt_execute($stmt_conf);
    $res_conf = mysqli_stmt_get_result($stmt_conf);
    $usuario_a_eliminar = mysqli_fetch_assoc($res_conf);
    mysqli_stmt_close($stmt_conf);

    if (!$usuario_a_eliminar) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_encontrado&volver=admin/usuarios.php');
        exit;
    }
}

// -------------------------------------------------------
// 4. FILTROS POR NOMBRE Y RANGO (GET) + CONSULTA DINÁMICA
// -------------------------------------------------------
$filtro_nombre = trim($_GET['q'] ?? '');
$filtro_rol    = $_GET['rol'] ?? '';

// Si el rango recibido no está en la lista blanca, lo ignoramos
if ($filtro_rol !== '' && !in_array($filtro_rol, $roles_validos, true)) {
    $filtro_rol = '';
}

$hay_filtros = ($filtro_nombre !== '' || $filtro_rol !== '');

// Construimos dinámicamente las cláusulas WHERE de forma 100 % segura
$where  = [];
$tipos  = '';
$params = [];

if ($filtro_nombre !== '') {
    // Permite buscar tanto por nombre de jugador como por su correo electrónico
    $where[]  = "(u.nombre LIKE ? OR u.email LIKE ?)";
    $tipos   .= 'ss';
    $patron   = '%' . $filtro_nombre . '%';
    $params[] = $patron;
    $params[] = $patron;
}

if ($filtro_rol !== '') {
    $where[]  = "u.rol = ?";
    $tipos   .= 's';
    $params[] = $filtro_rol;
}

$sql_where = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

// Total global de usuarios registrados (para comparar con el total filtrado)
$total_global = 0;
$res_tot = mysqli_query($conexion, "SELECT COUNT(*) AS total FROM usuarios");
if ($res_tot) {
    $total_global = (int) (mysqli_fetch_assoc($res_tot)['total'] ?? 0);
}

// Listado de usuarios aplicando los filtros activos
$usuarios = [];
$sql_lista = "SELECT u.id, u.nombre, u.email, u.rol, u.fecha_registro,
                     (SELECT COUNT(*) FROM guias g WHERE g.id_autor = u.id) AS total_guias,
                     (SELECT COUNT(*) FROM arsenal a WHERE a.id_usuario = u.id) AS total_arsenal
              FROM usuarios u
              $sql_where
              ORDER BY FIELD(u.rol, 'lotus', 'cefalon', 'babytenno'), u.fecha_registro ASC";

$stmt_lista = mysqli_prepare($conexion, $sql_lista);
if ($stmt_lista) {
    if ($tipos !== '') {
        mysqli_stmt_bind_param($stmt_lista, $tipos, ...$params);
    }
    mysqli_stmt_execute($stmt_lista);
    $res_lista = mysqli_stmt_get_result($stmt_lista);

    while ($fila = mysqli_fetch_assoc($res_lista)) {
        $usuarios[] = $fila;
    }
    mysqli_stmt_close($stmt_lista);
}

// Mensajes de confirmación tras redirección (PRG)
$msg_codigo = $_GET['msg'] ?? '';
$mensajes_ok = [
    'rol_actualizado'   => 'El rol del usuario se ha actualizado correctamente. El cambio surtirá efecto en su próximo inicio de sesión.',
    'usuario_eliminado' => 'La cuenta de usuario y todos sus datos asociados se han eliminado permanentemente.'
];
$aviso_exito = $mensajes_ok[$msg_codigo] ?? '';
$aviso_info  = ($msg_codigo === 'sin_cambios')
    ? 'El usuario ya tenía asignado ese mismo rol; no se han aplicado cambios.'
    : '';

// Etiquetas legibles para los desplegables de rol
$etiquetas_rol = [
    'babytenno' => 'Babytenno (Base)',
    'cefalon'   => 'Cefalón (Moderador)',
    'lotus'     => 'Lotus (Administrador)'
];

// 5. Cargamos la cabecera dinámica
$titulo_pagina = 'Gestión de Usuarios (Panel Lotus)';
require_once '../header.php';
?>

<section class="cabecera-modulo">
    <div>
        <h2>Gestión de Usuarios y Roles <span class="badge-rol rol-lotus">LOTUS</span></h2>
        <p class="subtitulo-modulo">
            Filtra cuentas, ajusta rangos o elimina usuarios conflictivos. Tu propia cuenta está protegida.
        </p>
    </div>
    <div class="acciones-modulo">
        <a href="<?php echo BASE_URL; ?>admin/estadisticas.php" class="btn-secundario">Ver Estadísticas</a>
        <a href="<?php echo BASE_URL; ?>acces.php" class="btn-secundario">Volver al Panel</a>
    </div>
</section>

<?php if ($aviso_exito !== ''): ?>
    <div class="aviso-exito">
        <?php echo htmlspecialchars($aviso_exito); ?>
    </div>
<?php endif; ?>

<?php if ($aviso_info !== ''): ?>
    <div class="aviso-info">
        <?php echo htmlspecialchars($aviso_info); ?>
    </div>
<?php endif; ?>

<?php if ($usuario_a_eliminar): ?>
    <!-- CAJA DE CONFIRMACIÓN DE BORRADO EN PHP PURO (SIN JAVASCRIPT) -->
    <section class="caja-confirmacion">
        <h3>¿Estás seguro de que quieres eliminar esta cuenta?</h3>
        <p>
            Esta acción expulsará definitivamente al usuario y borrará en cascada sus guías publicadas,
            su Arsenal personal y sus valoraciones. <strong>No se puede deshacer.</strong>
        </p>

        <div class="resumen-confirmacion">
            <span class="badge-rol rol-<?php echo htmlspecialchars($usuario_a_eliminar['rol']); ?>">
                <?php echo strtoupper(htmlspecialchars($usuario_a_eliminar['rol'])); ?>
            </span>
            <h4>
                <?php echo htmlspecialchars($usuario_a_eliminar['nombre']); ?>
                (<?php echo htmlspecialchars($usuario_a_eliminar['email']); ?>)
            </h4>
            <p class="tarjeta-guia-autor">
                Registro: <strong><?php echo date('d/m/Y', strtotime($usuario_a_eliminar['fecha_registro'])); ?></strong>
                &middot; Guías publicadas: <strong><?php echo (int) $usuario_a_eliminar['total_guias']; ?></strong>
                &middot; Objetos en Arsenal: <strong><?php echo (int) $usuario_a_eliminar['total_arsenal']; ?></strong>
                &middot; Valoraciones: <strong><?php echo (int) $usuario_a_eliminar['total_valoraciones']; ?></strong>
            </p>
        </div>

        <form action="<?php echo BASE_URL; ?>admin/usuarios.php" method="POST" class="acciones-confirmacion">
            <input type="hidden" name="accion" value="eliminar_usuario">
            <input type="hidden" name="id_usuario" value="<?php echo (int) $usuario_a_eliminar['id']; ?>">
            <button type="submit" class="btn-peligro">Sí, eliminar cuenta definitivamente</button>
            <a href="<?php echo BASE_URL; ?>admin/usuarios.php" class="btn-secundario">Cancelar</a>
        </form>
    </section>
<?php endif; ?>

<!-- BARRA DE FILTROS POR NOMBRE Y RANGO (GET) -->
<section class="barra-filtros-usuarios">
    <form action="<?php echo BASE_URL; ?>admin/usuarios.php" method="GET" class="form-filtros-usuarios">
        <div class="campo-filtro">
            <label for="q">Buscar por nombre o correo</label>
            <input
                type="text"
                id="q"
                name="q"
                placeholder="Ej. BabyExcalibur o usuari@test.com"
                value="<?php echo htmlspecialchars($filtro_nombre); ?>"
            >
        </div>

        <div class="campo-filtro">
            <label for="rol">Filtrar por rango</label>
            <select id="rol" name="rol">
                <option value="">Todos los rangos</option>
                <?php foreach ($etiquetas_rol as $clave_rol => $texto_rol): ?>
                    <option
                        value="<?php echo htmlspecialchars($clave_rol); ?>"
                        <?php echo ($clave_rol === $filtro_rol) ? 'selected' : ''; ?>
                    >
                        <?php echo htmlspecialchars($texto_rol); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="acciones-filtro-usuarios">
            <button type="submit" class="btn-primario">Filtrar</button>
            <?php if ($hay_filtros): ?>
                <a href="<?php echo BASE_URL; ?>admin/usuarios.php" class="btn-secundario">Limpiar</a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section class="bloque-tabla">
    <h3>
        <?php if ($hay_filtros): ?>
            Resultados encontrados: <?php echo count($usuarios); ?> de <?php echo $total_global; ?> cuentas
        <?php else: ?>
            Cuentas registradas (<?php echo count($usuarios); ?>)
        <?php endif; ?>
    </h3>

    <?php if (empty($usuarios)): ?>
        <div class="estado-vacio">
            <?php if ($hay_filtros): ?>
                <p>No se han encontrado usuarios que coincidan con los filtros seleccionados.</p>
                <a href="<?php echo BASE_URL; ?>admin/usuarios.php" class="btn-secundario">Ver todos los usuarios</a>
            <?php else: ?>
                <p>No hay usuarios registrados en la base de datos.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="tabla-responsive">
            <table class="tabla-datos">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nombre</th>
                        <th>Correo electrónico</th>
                        <th>Registro</th>
                        <th>Actividad</th>
                        <th>Rol actual</th>
                        <th>Gestión de cuenta</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usuarios as $usr): ?>
                        <?php
                        $es_mi_cuenta = ((int) $usr['id'] === $admin_actual_id);
                        $fecha_fmt    = date('d/m/Y', strtotime($usr['fecha_registro']));
                        ?>
                        <tr class="<?php echo $es_mi_cuenta ? 'fila-propia' : ''; ?>">
                            <td>#<?php echo (int) $usr['id']; ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($usr['nombre']); ?></strong>
                                <?php if ($es_mi_cuenta): ?>
                                    <span class="etiqueta-propia">Tú</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($usr['email']); ?></td>
                            <td><?php echo $fecha_fmt; ?></td>
                            <td class="celda-actividad">
                                <?php echo (int) $usr['total_guias']; ?> guías ·
                                <?php echo (int) $usr['total_arsenal']; ?> arsenal
                            </td>
                            <td>
                                <span class="badge-rol rol-<?php echo htmlspecialchars($usr['rol']); ?>">
                                    <?php echo strtoupper(htmlspecialchars($usr['rol'])); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($es_mi_cuenta): ?>
                                    <span class="texto-protegido">Cuenta activa (protegida)</span>
                                <?php else: ?>
                                    <div class="celda-gestion-usuario">
                                        <form action="<?php echo BASE_URL; ?>admin/usuarios.php" method="POST" class="form-rol-inline">
                                            <input type="hidden" name="accion" value="cambiar_rol">
                                            <input type="hidden" name="id_usuario" value="<?php echo (int) $usr['id']; ?>">

                                            <select name="nuevo_rol" class="select-rol" aria-label="Seleccionar rol para <?php echo htmlspecialchars($usr['nombre']); ?>">
                                                <?php foreach ($etiquetas_rol as $clave_rol => $texto_rol): ?>
                                                    <option
                                                        value="<?php echo htmlspecialchars($clave_rol); ?>"
                                                        <?php echo ($clave_rol === $usr['rol']) ? 'selected' : ''; ?>
                                                    >
                                                        <?php echo htmlspecialchars($texto_rol); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>

                                            <button type="submit" class="btn-tabla btn-tabla-primario">
                                                Guardar
                                            </button>
                                        </form>

                                        <a
                                            href="<?php echo BASE_URL; ?>admin/usuarios.php?eliminar_id=<?php echo (int) $usr['id']; ?>"
                                            class="btn-tabla btn-tabla-peligro"
                                        >
                                            Eliminar
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>