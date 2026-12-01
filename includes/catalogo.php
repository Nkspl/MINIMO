<?php
require_once __DIR__.'/adjuntos.php';

function guardar_codigo(mysqli $conn, ?int $id): int {
    $parte = trim($_POST['parte'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $oem = trim($_POST['codigo_oem'] ?? '');
    $grupo = (int)($_POST['grupo_codigo'] ?? 0);
    $banderas = [$_POST['rotativo'] ?? '',$_POST['kit'] ?? '',$_POST['condicion_habil'] ?? ''];
    $estado = $_POST['estado'] ?? '';
    if ($parte === '' || mb_strlen($parte)>50 || $descripcion === '' || strlen($descripcion)>65535 || mb_strlen($oem)>255
        || array_diff($banderas,['S','N']) || !in_array($estado,['ACTIVE','PENDING','PENDOBS'],true)) {
        throw new DomainException('Revisa la parte, descripción, estado y opciones del repuesto.');
    }
    $valores = [$parte,$descripcion,$oem,$grupo,...$banderas,$estado];
    $recibidos = 0;
    foreach (['imagenes','documentos','video'] as $campo) {
        $recibidos += count(archivos_cargados($campo));
    }
    $declarados = $_POST['total_adjuntos'] ?? null;
    if (($declarados !== null && (int)$declarados !== $recibidos)
        || ($declarados === null && $recibidos > 0 && $recibidos >= (int)ini_get('max_file_uploads'))) {
        throw new DomainException('La carga está incompleta o alcanzó el límite de archivos por envío. Divide los adjuntos en dos operaciones.');
    }
    $nuevos = $retirados = [];
    $conn->begin_transaction();
    try {
        $st = $conn->prepare('SELECT codigo FROM grupo_articulos WHERE codigo=?');
        $st->execute([$grupo]);
        if (!$st->get_result()->fetch_row()) throw new DomainException('Selecciona un grupo de artículos existente.');
        if ($id === null) {
            $st = $conn->prepare('INSERT INTO maestro_inventario(parte,descripcion,codigo_oem,grupo_codigo,rotativo,kit,condicion_habil,estado) VALUES(?,?,?,?,?,?,?,?)');
            $st->execute($valores);
            $id = $st->insert_id;
        } else {
            $st = $conn->prepare('SELECT id FROM maestro_inventario WHERE id=? FOR UPDATE');
            $st->execute([$id]);
            if (!$st->get_result()->fetch_row()) throw new DomainException('El repuesto ya no existe.');
            $conn->prepare('UPDATE maestro_inventario SET parte=?,descripcion=?,codigo_oem=?,grupo_codigo=?,rotativo=?,kit=?,condicion_habil=?,estado=? WHERE id=?')
                ->execute([...$valores,$id]);
        }
        guardar_adjuntos($conn,$id,$nuevos,$retirados);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        foreach ($nuevos as $archivo) if (is_file($archivo)) unlink($archivo);
        if ($e instanceof DomainException) throw $e;
        if ($e->getCode() === 1062) throw new DomainException('Ese código de parte ya existe.');
        error_log('MINIMO: fallo al guardar el catálogo ('.$e->getCode().')');
        throw new DomainException('No se pudo guardar el repuesto y sus adjuntos.');
    }
    foreach ($retirados as [$tipo,$nombre]) {
        // Los nombres generados son exclusivos. Los archivos históricos pueden estar compartidos.
        if (preg_match('/^[a-f0-9]{32}_/',$nombre) && basename($nombre) === $nombre) {
            $ruta = dirname(__DIR__).'/uploads/'.MEDIOS[$tipo][2].'/'.$nombre;
            if (is_file($ruta) && !unlink($ruta)) error_log('MINIMO: quedó un adjunto retirado en disco.');
        }
    }
    return $id;
}
