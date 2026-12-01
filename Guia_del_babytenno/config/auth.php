<?php
// =======================================================
// ARCHIVO: config/auth.php
// FUNCIÓN: Control de acceso por sesión y permisos por rol
//          (lotus, cefalon y babytenno).
// =======================================================

// Cargamos conexion.php usando __DIR__ para garantizar BASE_URL
// sin importar si auth.php se incluye desde la raíz o una subcarpeta.
require_once __DIR__ . '/conexion.php';

/**
 * Comprueba si el usuario tiene una sesión activa.
 * Si no está logueado, bloquea el paso y lo envía a error.php con vuelta a login.php.
 */
function requerir_login(): void
{
    // Inicia la sesión solo si todavía no estaba abierta en esta carga
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // Si no existe usuario_id en $_SESSION, impedimos ver la página
    if (!isset($_SESSION['usuario_id'])) {
        header('Location: ' . BASE_URL . 'error.php?codigo=no_logueado&volver=login.php');
        exit;
    }
}

/**
 * Devuelve true si el rol del usuario conectado está dentro del array permitido.
 * Sirve tanto para validar accesos como para mostrar u ocultar bloques en el HTML.
 */
function tiene_rol(array $roles_permitidos): bool
{
    $rol_actual = $_SESSION['usuario_rol'] ?? '';
    return in_array($rol_actual, $roles_permitidos, true);
}

/**
 * Exige que el usuario esté logueado Y pertenezca a alguno de los roles indicados.
 * Si no cumple el rango, lo redirige a error.php con retorno a acces.php.
 */
function requerir_rol(array $roles_permitidos): void
{
    // 1. Primero garantizamos que haya iniciado sesión
    requerir_login();

    // 2. Comprobamos si su rol figura en la lista autorizada
    if (!tiene_rol($roles_permitidos)) {
        header('Location: ' . BASE_URL . 'error.php?codigo=sin_permisos&volver=acces.php');
        exit;
    }
}