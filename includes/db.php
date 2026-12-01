<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$usuarioDb = getenv('MINIMO_DB_USER');
$claveDb = getenv('MINIMO_DB_PASSWORD');
if (!$usuarioDb || $claveDb === false) {
    throw new RuntimeException('Configura MINIMO_DB_USER y MINIMO_DB_PASSWORD para iniciar MINIMO.');
}
try {
    $conn = new mysqli(getenv('MINIMO_DB_HOST') ?: '127.0.0.1', $usuarioDb, $claveDb,
        getenv('MINIMO_DB_NAME') ?: 'minimoo_db', (int)(getenv('MINIMO_DB_PORT') ?: 3306));
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $error) {
    error_log('MINIMO: conexión a la base fallida (' . $error->getCode() . ')');
    http_response_code(503);
    exit('Base de datos no disponible. Revisa la configuración de MINIMO.');
}
