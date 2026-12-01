<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/adjuntos.php';
exigir_permiso('inventario');
$filtros = ['cod'=>'parte', 'desc'=>'descripcion', 'oem'=>'codigo_oem'];
$buscar = isset($_GET['search']);
$coinciden = [];
$item = null;
if ($buscar) {
    $where = $params = [];
    foreach ($filtros as $key=>$col) {
        $valor = trim($_GET[$key] ?? '');
        if ($valor !== '') {
            $where[] = "$col LIKE ? ESCAPE '!'";
            $params[] = '%'.strtr($valor,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        }
    }
    if (isset($_GET['id'])) {
        $where[] = 'id=?';
        $params[] = (int)$_GET['id'];
    }
    $st = $conn->prepare('SELECT id,parte,descripcion,codigo_oem FROM maestro_inventario'
        .($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY parte LIMIT 101');
    $st->execute($params);
    $coinciden = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    if (count($coinciden)===1) {
        $item = $coinciden[0];
        $st = $conn->prepare('SELECT *, SUM(cantidad) OVER () unidades, SUM(costo_total) OVER () valor_stock
            FROM inventario WHERE maestro_id=? ORDER BY bodega,estante,id');
        $st->execute([$item['id']]);
        $ubicaciones = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}
?>
<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Inventario - MINIMO</title><link rel="stylesheet" href="css/style.css"><script src="js/app.js" defer></script></head>
<body><?php require __DIR__.'/includes/header.php'; ?><main class="content"><h1>Inventario</h1>
<form method="get" class="inv-search">
<?php foreach (['cod'=>'Código','desc'=>'Descripción','oem'=>'OEM'] as $k=>$texto): ?>
<label><?= $texto ?> <input name="<?= $k ?>" value="<?= h($_GET[$k] ?? '') ?>"></label><?php endforeach; ?>
<button type="submit" name="search" value="1">Buscar</button></form>
<?php if ($buscar && !$coinciden): ?><p>No se encontraron repuestos con estos filtros.</p>
<?php elseif ($item): ?><h2><?= h($item['parte']) ?> · <?= h($item['descripcion']) ?></h2>
<p>OEM: <?= h($item['codigo_oem'] ?: '—') ?></p>
<?php galeria(medios_de($conn,'imagen',$item['id'])); ?>
<p><strong>Unidades totales: <?= h($ubicaciones[0]['unidades'] ?? 0) ?></strong> · Costo total del stock: <?= h($ubicaciones[0]['valor_stock'] ?? '0.00') ?></p>
<?php if (!$ubicaciones): ?><p>Sin existencias registradas por ubicación.</p><?php else: ?>
<div class="table-responsive"><table><caption>Existencias por ubicación</caption><thead><tr><th>Bodega</th><th>Estante</th><th>Condición</th><th>Cantidad</th><th>Costo promedio</th><th>Última compra</th><th>Costo total</th></tr></thead><tbody>
<?php foreach ($ubicaciones as $u): ?><tr><?php foreach (['bodega','estante','condicion','cantidad','costo_promedio','costo_ultima_compra','costo_total'] as $k): ?><td><?= h($u[$k]) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<?php if ($docs = medios_de($conn,'documento',$item['id'])): ?><h3>Documentos</h3><ul><?php foreach ($docs as $d): ?>
<li><a href="adjunto.php?tipo=documento&amp;id=<?= (int)$d['id'] ?>"><?= h(preg_replace('/^[a-f0-9]{32}_/','',$d['nombre'])) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
<?php if (permitido('movimientos')): ?><p><a href="movimientos.php?codigo=<?= rawurlencode($item['parte']) ?>">Registrar o consultar movimientos</a></p><?php endif; ?>
<?php elseif ($coinciden): ?><h2>Selecciona un repuesto</h2><?php if (count($coinciden)>100): ?><p>Se muestran las primeras 100 coincidencias. Puedes precisar los filtros.</p><?php endif; ?>
<ul><?php foreach (array_slice($coinciden,0,100) as $c): ?><li><a href="?<?= h(http_build_query(['search'=>1,'id'=>$c['id']]+array_intersect_key($_GET,$filtros))) ?>"><?= h($c['parte'].' · '.$c['descripcion'].' · '.$c['codigo_oem']) ?></a></li><?php endforeach; ?></ul>
<?php endif; ?></main></body></html>
