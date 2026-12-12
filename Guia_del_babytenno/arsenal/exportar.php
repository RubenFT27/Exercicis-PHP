<?php
// =======================================================
// ARCHIVO: arsenal/exportar.php
// FUNCIÓN: Exporta el inventario personal del usuario conectado
//          a un archivo CSV descargable en PHP puro (sin JS).
// PERMISOS: Todos los roles logueados (babytenno, cefalon, lotus).
// =======================================================

// 1. Control de acceso ANTES de enviar ninguna cabecera de descarga:
//    si no hay sesión activa, redirige limpiamente a error.php -> login.php.
require_once '../config/auth.php';
requerir_login();

// Recuperamos el ID del jugador conectado desde la sesión del servidor
$usuario_id = (int) $_SESSION['usuario_id'];

// -------------------------------------------------------
// 2. CONSULTA DEL ARSENAL PRIVADO (SENTENCIA PREPARADA)
// -------------------------------------------------------
// Consultamos la BD ANTES de enviar las cabeceras CSV. Así, si ocurriera
// un fallo de MySQL, todavía podemos redirigir a error.php sin romper nada.
$sql = "SELECT tipo, nombre_objeto, maestria_req, formas_instaladas, fecha_adquisicion
        FROM arsenal
        WHERE id_usuario = ?
        ORDER BY fecha_adquisicion DESC, id DESC";

$stmt = mysqli_prepare($conexion, $sql);
if (!$stmt) {
    header('Location: ' . BASE_URL . 'error.php?codigo=error_bd&volver=arsenal/mi_arsenal.php');
    exit;
}

mysqli_stmt_bind_param($stmt, 'i', $usuario_id);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

// -------------------------------------------------------
// 3. CABECERAS HTTP PARA FORZAR LA DESCARGA DEL CSV
// -------------------------------------------------------
// A partir de aquí ya no se puede redirigir: indicamos al navegador que
// la respuesta es un archivo descargable en UTF-8 y que no debe cachearlo.
$nombre_archivo = 'mi_arsenal.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nombre_archivo . '"');
header('Pragma: no-cache');
header('Expires: 0');

// -------------------------------------------------------
// 4. GENERACIÓN DEL ARCHIVO EN EL FLUJO DE SALIDA DE PHP
// -------------------------------------------------------
// 'php://output' escribe directamente hacia el navegador sin crear archivos temporales en disco
$salida = fopen('php://output', 'w');

// Escribimos el BOM UTF-8 (3 bytes invisibles) para que Microsoft Excel
// reconozca automáticamente las tildes (Maestría, Adquisición) y la letra ñ (Compañero).
fwrite($salida, "\xEF\xBB\xBF");

// Fila 1: Encabezados de las columnas
// Usamos ';' como delimitador porque Excel en español/catalán separa columnas con punto y coma.
// Pasar explícitamente los 5 parámetros evita avisos de deprecación en PHP 8.4+.
fputcsv(
    $salida,
    ['Tipo', 'Nombre del objeto', 'Maestría requerida', 'Formas instaladas', 'Fecha de adquisición'],
    ';',
    '"',
    '\\'
);

// Filas siguientes: un registro por cada objeto del Arsenal del usuario
while ($fila = mysqli_fetch_assoc($resultado)) {
    $fecha_fmt = date('d/m/Y', strtotime($fila['fecha_adquisicion']));

    fputcsv(
        $salida,
        [
            $fila['tipo'],
            $fila['nombre_objeto'],
            (int) $fila['maestria_req'],
            (int) $fila['formas_instaladas'],
            $fecha_fmt
        ],
        ';',
        '"',
        '\\'
    );
}

// Cerramos el flujo de salida y liberamos la sentencia preparada
fclose($salida);
mysqli_stmt_close($stmt);
exit;