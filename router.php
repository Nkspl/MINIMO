<?php
// Router para el servidor de desarrollo. Solo las páginas y recursos web son públicos.
$ruta = rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));
if ($ruta === '/') { require __DIR__.'/index.php'; return true; }
if (preg_match('~^/(?:[a-z0-9_]+\.php|css/[a-z_]+\.css|js/app\.js)$~D',$ruta)
    && $ruta !== '/router.php' && is_file(__DIR__.$ruta)) return false;
http_response_code(404);
echo 'Recurso inexistente.';
return true;
