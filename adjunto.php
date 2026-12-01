<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/adjuntos.php';
require_login();
if (!permitido('maestro') && !permitido('inventario') && !permitido('comparar')) { http_response_code(403); exit; }
$tipo = $_GET['tipo'] ?? '';
if (!isset(MEDIOS[$tipo])) { http_response_code(404); exit; }
[$tabla,$columna,$directorio] = MEDIOS[$tipo];
$st = $conn->prepare("SELECT $columna FROM $tabla WHERE id=?");
$st->execute([(int)($_GET['id'] ?? 0)]);
$nombre = $st->get_result()->fetch_row()[0] ?? '';
$prefijo = 'uploads/'.$directorio.'/';
if (str_starts_with($nombre, $prefijo)) $nombre = substr($nombre, strlen($prefijo));
$ruta = __DIR__.'/uploads/'.$directorio.'/'.$nombre;
if (!$nombre || basename($nombre) !== $nombre || !is_file($ruta)) { http_response_code(404); exit; }
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($ruta);
$inline = in_array($mime,['image/png','image/jpeg','image/webp','image/gif','video/mp4'],true);
session_write_close();
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Type: '.($inline ? $mime : 'application/octet-stream'));
header("Content-Disposition: ".($inline?'inline':'attachment')."; filename*=UTF-8''".rawurlencode(preg_replace('/^[a-f0-9]{32}_/','',$nombre)));
header('Content-Length: '.filesize($ruta));
readfile($ruta);
