<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/rut_validator.php';

$accion = $argv[1] ?? '';
try {
    if ($accion === 'grupo') {
        [$codigo, $nombre] = array_pad(array_slice($argv, 2), 2, '');
        if (!ctype_digit($codigo) || (int)$codigo < 1 || (int)$codigo > 2147483647
            || trim($nombre) === '' || mb_strlen($nombre) > 100) {
            throw new DomainException('Uso: php bin/inicializar.php grupo CODIGO "Nombre del grupo"');
        }
        $st = $conn->prepare('INSERT INTO grupo_articulos(codigo,descripcion) VALUES(?,?)');
        $st->execute([$codigo, trim($nombre)]);
        echo "Grupo creado.\n";
    } elseif ($accion === 'admin') {
        [$rut, $nombre, $apellido] = array_pad(array_slice($argv, 2), 3, '');
        $clave = getenv('MINIMO_ADMIN_PASSWORD');
        if (!validar_rut($rut) || !trim($nombre) || !trim($apellido)
            || mb_strlen($nombre) > 100 || mb_strlen($apellido) > 100 || strlen((string)$clave) < 12) {
            throw new DomainException('Indica un RUT válido, nombre, apellido y MINIMO_ADMIN_PASSWORD (mínimo 12 caracteres).');
        }
        $conn->begin_transaction();
        $st = $conn->prepare('SELECT id,clave,rol FROM users WHERE rut=? FOR UPDATE');
        $st->execute([limpiar_rut($rut)]);
        $existente = $st->get_result()->fetch_assoc();
        if ($existente) {
            if (!password_verify($clave, $existente['clave'])) {
                throw new DomainException('El RUT ya existe. Para habilitarlo usa su clave actual.');
            }
            $conn->prepare("UPDATE users SET rol='ADMIN' WHERE id=?")->execute([$existente['id']]);
        } else {
            $conn->prepare("INSERT INTO users(rut,nombre,apellido,clave,rol) VALUES(?,?,?,?,'ADMIN')")
                ->execute([limpiar_rut($rut), trim($nombre), trim($apellido), password_hash($clave, PASSWORD_DEFAULT)]);
        }
        $conn->commit();
        echo "Administrador habilitado.\n";
    } else {
        throw new DomainException('Uso: php bin/inicializar.php admin RUT Nombre Apellido | grupo CODIGO Descripción');
    }
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, ($e instanceof DomainException ? $e->getMessage() :
        ($e->getCode() === 1062 ? 'El registro ya existe.' : 'No se pudo inicializar. Revisa el esquema y los permisos.')) . PHP_EOL);
    exit(1);
}
