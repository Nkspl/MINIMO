<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/adjuntos.php';
exigir_permiso('comparar');

function buscar_partes(mysqli $conn, string $termino): array {
    if ($termino === '') return [];
    $st = $conn->prepare('SELECT * FROM maestro_inventario WHERE parte=?');
    $st->execute([$termino]);
    $exacta = $st->get_result()->fetch_assoc();
    if ($exacta) return [$exacta];
    $patron = '%'.strtr($termino,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
    $st = $conn->prepare("SELECT * FROM maestro_inventario WHERE parte LIKE ? ESCAPE '!' OR descripcion LIKE ? ESCAPE '!' OR codigo_oem LIKE ? ESCAPE '!' ORDER BY (codigo_oem=?) DESC,parte LIMIT 101");
    $st->execute([$patron,$patron,$patron,$termino]);
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}
$terminos = ['a1'=>trim($_GET['a1'] ?? ''),'a2'=>trim($_GET['a2'] ?? '')];
$campos = ['parte'=>'Código','descripcion'=>'Descripción','codigo_oem'=>'OEM','grupo_codigo'=>'Grupo','rotativo'=>'Rotativo','kit'=>'Kit','condicion_habil'=>'Condición habilitada','estado'=>'Estado'];
?>
<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Comparar repuestos - MINIMO</title><link rel="stylesheet" href="css/style.css"><link rel="stylesheet" href="css/comparar.css">
<script src="js/app.js" defer></script></head><body><?php require __DIR__.'/includes/header.php'; ?>
<main class="content"><h1>Comparar repuestos</h1><form class="comp-search" method="get">
<?php foreach ($terminos as $k=>$valor): ?><label>Repuesto <?= substr($k,1) ?> <input name="<?= $k ?>" value="<?= h($valor) ?>" placeholder="Código, descripción u OEM"></label><?php endforeach; ?>
<button>Comparar</button></form>
<?php if (isset($_GET['a1']) || isset($_GET['a2'])): ?><div class="comp-container">
<?php foreach ($terminos as $k=>$valor): $items=buscar_partes($conn,$valor); ?><section class="comp-column"><h2>Repuesto <?= substr($k,1) ?></h2>
<?php if (!$items): ?><p><?= $valor === '' ? 'Introduce un término de búsqueda.' : 'Sin coincidencias.' ?></p>
<?php elseif (count($items)>1): ?><p>Selecciona el repuesto que deseas comparar.</p>
<?php if (count($items)>100): ?><p>Primeras 100 coincidencias. Precisa el término para ver otras.</p><?php endif; ?>
<ul><?php foreach (array_slice($items,0,100) as $c): ?><li><a href="?<?= h(http_build_query(array_merge($terminos,[$k=>$c['parte']]))) ?>"><?= h($c['parte'].' · '.$c['descripcion'].' · '.$c['codigo_oem']) ?></a></li><?php endforeach; ?></ul>
<?php else: $item=$items[0]; galeria(medios_de($conn,'imagen',$item['id'])); ?>
<dl class="inv-details"><?php foreach ($campos as $col=>$etiqueta): ?><dt class="label"><?= $etiqueta ?></dt><dd class="value"><?= h($item[$col]) ?></dd><?php endforeach; ?></dl>
<?php foreach (medios_de($conn,'documento',$item['id']) as $doc): ?><p><a href="adjunto.php?tipo=documento&amp;id=<?= (int)$doc['id'] ?>"><?= h(preg_replace('/^[a-f0-9]{32}_/','',$doc['nombre'])) ?></a></p><?php endforeach; ?>
<?php endif; ?></section><?php endforeach; ?></div><?php endif; ?></main></body></html>
