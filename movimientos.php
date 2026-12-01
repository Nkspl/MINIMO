<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stock.php';
exigir_permiso('movimientos');
$mensaje = $_SESSION['movimiento_mensaje'] ?? '';
unset($_SESSION['movimiento_mensaje']);
$codigo = trim($_GET['codigo'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_post();
    try {
        registrar_movimiento($conn, $_POST, (int)$_SESSION['user']['id']);
        $_SESSION['movimiento_mensaje'] = 'Movimiento registrado.';
        header('Location: movimientos.php?codigo=' . rawurlencode($codigo), true, 303);
        exit;
    } catch (DomainException $e) {
        $mensaje = $e->getMessage();
    } catch (mysqli_sql_exception $e) {
        error_log('MINIMO: movimiento rechazado (' . $e->getCode() . ')');
        $mensaje = 'No se pudo registrar el movimiento. Revisa los saldos y los costos.';
    }
}
$st = $conn->prepare('SELECT id,parte,descripcion FROM maestro_inventario WHERE parte=?');
$st->execute([$codigo]);
$item = $st->get_result()->fetch_assoc();
if ($item) {
    $st = $conn->prepare('SELECT id,bodega,estante,condicion,cantidad FROM inventario WHERE maestro_id=? ORDER BY bodega,estante,id');
    $st->execute([$item['id']]);
    $ubicaciones = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st = $conn->prepare("SELECT m.*,u.nombre,u.apellido,o.bodega origen,d.bodega destino FROM movimientos_stock m
        JOIN users u ON m.usuario_id=u.id LEFT JOIN inventario o ON o.id=m.origen_id
        LEFT JOIN inventario d ON d.id=m.destino_id WHERE m.maestro_id=? ORDER BY m.id DESC");
    $st->execute([$item['id']]);
    $historia = $st->get_result();
}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Movimientos de stock - MINIMO</title><link rel="stylesheet" href="css/style.css"><script src="js/app.js" defer></script></head>
<body><?php require __DIR__ . '/includes/header.php'; ?><main class="content"><h1>Movimientos de stock</h1>
<form method="get"><label>Código del repuesto <input name="codigo" value="<?= h($codigo) ?>" required></label><button>Buscar</button></form>
<?php if ($mensaje): ?><p role="status"><?= h($mensaje) ?></p><?php endif; ?>
<?php if ($codigo !== '' && !$item): ?><p>No se encontró el repuesto.</p><?php endif; ?>
<?php if ($item): ?><h2><?= h($item['parte']) ?> · <?= h($item['descripcion']) ?></h2>
<form method="post" class="movement-form">
<?= csrf_campo() ?><input type="hidden" name="solicitud" value="<?= bin2hex(random_bytes(16)) ?>"><input type="hidden" name="articulo" value="<?= h($item['id']) ?>">
<label>Operación <select name="tipo"><option value="ENTRADA">Entrada</option><option value="SALIDA">Salida</option><option value="TRASLADO">Traslado</option><option value="AJUSTE">Ajuste de cantidad (+/−)</option></select></label>
<?php foreach (['origen'=>'Origen para salida, traslado o ajuste','destino'=>'Destino para entrada o traslado'] as $campo=>$etiqueta): ?>
<label><?= h($etiqueta) ?><select name="<?= $campo ?>"><option value="">Seleccionar</option><?php foreach ($ubicaciones as $u): ?>
<option value="<?= h($u['id']) ?>"><?= h("#{$u['id']} · {$u['bodega']} · {$u['estante']} · {$u['condicion']} · saldo {$u['cantidad']}") ?></option>
<?php endforeach; ?></select></label><?php endforeach; ?>
<fieldset><legend>Destino nuevo</legend><label>Bodega <input name="bodega" maxlength="20"></label>
<label>Estante <input name="estante" maxlength="50"></label><label>Condición <input name="condicion" maxlength="50"></label></fieldset>
<label>Cantidad <input type="number" name="cantidad" step="1" required></label>
<label>Costo unitario de entrada <input type="number" min="0" step="0.01" name="costo"></label>
<label>Motivo o referencia <input name="motivo" maxlength="255" required></label><button>Registrar movimiento</button></form>
<h2>Historial del repuesto</h2><?php if (!$historia->num_rows): ?><p>Sin movimientos registrados.</p><?php else: ?><div class="table-responsive"><table><thead><tr>
<th>Fecha</th><th>Operación</th><th>Origen</th><th>Destino</th><th>Cantidad</th><th>Costo unitario</th><th>Responsable</th><th>Motivo</th>
</tr></thead><tbody><?php while ($m=$historia->fetch_assoc()): ?><tr><td><?= h($m['registrado']) ?></td><td><?= h($m['tipo']) ?></td>
<td><?= h($m['origen_id'] ? $m['origen'].' #'.$m['origen_id'] : '—') ?></td><td><?= h($m['destino_id'] ? $m['destino'].' #'.$m['destino_id'] : '—') ?></td>
<td><?= h($m['cantidad']) ?></td><td><?= h($m['costo_unitario']) ?></td><td><?= h($m['nombre'].' '.$m['apellido']) ?></td><td><?= h($m['motivo']) ?></td></tr>
<?php endwhile; ?></tbody></table></div><?php endif; endif; ?></main></body></html>
