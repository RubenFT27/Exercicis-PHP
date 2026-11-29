<?php
// 1. Recuperamos la sesión activa para poder destruirla
session_start();

// 2. Cargamos conexion.php para disponer de la constante BASE_URL
require_once 'config/conexion.php';

// 3. Vaciamos todas las variables guardadas en el array $_SESSION (en memoria)
$_SESSION = [];

// 4. Borramos también la cookie de sesión (PHPSESSID) en el navegador del usuario

// El condicional va a buscar la configuracion de PHP y pregunta si se estan usando cookies. Casi siempre es que si
if (ini_get('session.use_cookies')) {
    //recibe los parametros de la cookie
    $params = session_get_cookie_params();
    //reescribe los valores de la cookie a los valores por defecto y se elimina la PHPSESSID
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// 5. Destruimos el archivo de sesión en el servidor
session_destroy();

// 6. Redirigimos al login mostrando el aviso de cierre correcto
header('Location: ' . BASE_URL . 'login.php?logout=ok');
exit;