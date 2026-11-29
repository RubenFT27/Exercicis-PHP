<?php
// 1. Iniciamos sesión y cargamos la conexión ANTES de imprimir cualquier HTML
session_start();
require_once 'config/conexion.php';

// 2. Si el usuario ya tiene sesión activa, lo enviamos directo a su panel
if (isset($_SESSION['usuario_id'])) {
    header('Location: ' . BASE_URL . 'acces.php');
    exit;
}

// 3. Procesamos el formulario solo cuando llega una petición POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Validación A: Campos obligatorios vacíos
    if ($email === '' || $password === '') {
        header('Location: ' . BASE_URL . 'error.php?codigo=campos_vacios&volver=login.php');
        exit;
    }

    // Validación B: Formato de correo electrónico válido
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        header('Location: ' . BASE_URL . 'error.php?codigo=email_invalido&volver=login.php');
        exit;
    }

    // 4. Buscamos al usuario SOLO por su email mediante sentencia preparada
    $sql = "SELECT id, nombre, email, password, rol FROM usuarios WHERE email = ?";
    $stmt = mysqli_prepare($conexion, $sql);

    if (!$stmt) {
        header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=login.php');
        exit;
    }

    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);

    // Obtenemos el resultado y extraemos la fila como array asociativo
    // la variable $resultado recibe una query SQL en crudo, y eso es algo que PHP dificilmente puede procesar
    // para ello se usa mysqli_fetch_assoc() que convierte una fila de la respuesta sql en un array JSON en el que el nombre de la columna es la key
    $resultado = mysqli_stmt_get_result($stmt);
    $usuario   = mysqli_fetch_assoc($resultado);
    mysqli_stmt_close($stmt);

    // Validación C: Comprobamos si existe una cuenta con ese correo
    if (!$usuario) {
        header('Location: ' . BASE_URL . 'error.php?codigo=usuario_no_existe&volver=login.php');
        exit;
    }

    // Validación D: Verificamos la contraseña escrita contra el hash de la BD
    if (!password_verify($password, $usuario['password'])) {
        header('Location: ' . BASE_URL . 'error.php?codigo=password_incorrecta&volver=login.php');
        exit;
    }

    // 5. Credenciales válidas: regeneramos el ID de sesión por seguridad
    // esta funcion regenera la SESSION_ID del usuario y elimina la ID antigua (usando el parametro "true"), 
    // de forma que si un atacante secuestra la SESSION_ID de un usuario podria acceder a su usuario sin usar la contraseña,
    // pero de esta forma cada vez que el usuario hace login, la sesion cambia y la ID secuestrada pasaría a ser inutil
    session_regenerate_id(true);

    // Guardamos las 4 claves exactas que lee header.php y el resto de la web
    $_SESSION['usuario_id']     = $usuario['id'];
    $_SESSION['usuario_nombre'] = $usuario['nombre'];
    $_SESSION['usuario_email']  = $usuario['email'];
    $_SESSION['usuario_rol']    = $usuario['rol'];

    // Redirigimos al panel principal
    header('Location: ' . BASE_URL . 'acces.php');
    exit;
}

// 6. Si no es POST, mostramos la vista HTML con el formulario
$titulo_pagina = 'Iniciar Sesión';
require_once 'header.php';
?>

<section class="caja-formulario">
    <h2>Iniciar sesión</h2>
    <p class="subtitulo-form">Accede con tu cuenta de Tenno para continuar tu progreso.</p>

    <?php if (isset($_GET['registro']) && $_GET['registro'] === 'ok'): ?>
        <div class="aviso-exito">
            ¡Cuenta creada correctamente! Ya puedes iniciar sesión con tu correo y contraseña.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['logout']) && $_GET['logout'] === 'ok'): ?>
        <div class="aviso-exito">
            Has cerrado sesión correctamente. ¡Hasta la próxima misión, Tenno!
        </div>
    <?php endif; ?>

    <form action="login.php" method="POST" class="formulario-auth">
        <div class="campo-form">
            <label for="email">Correo electrónico:</label>
            <input type="email" id="email" name="email" maxlength="100" required placeholder="tenno@ejemplo.com">
        </div>

        <div class="campo-form">
            <label for="password">Contraseña:</label>
            <input type="password" id="password" name="password" required>
        </div>

        <button type="submit" class="btn-primario btn-bloque">Entrar</button>
    </form>

    <p class="enlace-pie-form">
        ¿Todavía no tienes cuenta? <a href="<?php echo BASE_URL; ?>registro.php">Regístrate aquí</a>.
    </p>
</section>

</main>

<footer class="pie-pagina">
    <p>Guía del Babytenno &copy; 2026 - Proyecto Final PHP</p>
</footer>

</body>
</html>