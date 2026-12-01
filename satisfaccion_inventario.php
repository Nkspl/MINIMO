<?php
// satisfaccion_inventario.php
require_once __DIR__ . '/includes/auth.php';
exigir_permiso('satisfaccion');
require_once __DIR__ . '/includes/db.php';

// 1) Campos de filtro
$filters = [
    'ot',
    'activo_solicitado',
    'fecha_solicitud',
    'requerido_por',
    'parte_maestro',
    'cantidad_solicitada',
    'almacen_origen',
    'id_vale',
    'fecha',
    'transaccion',
    'asset_destino',
    'almacen_destino',
    'cantidad_entregada',
    'costo_unitario',
    'costo_total_entregado',
    'despachado_por',
    'diferencia_cant'
];

$enteros = ['ot','activo_solicitado','asset_destino','cantidad_solicitada','cantidad_entregada','diferencia_cant'];
$costos = ['costo_unitario','costo_total_entregado'];
$errorFiltro = '';
$conditions = [];
$params     = [];

if (!isset($_GET['show_all'])) {
    foreach ($filters as $f) {
        $valor = trim($_GET[$f] ?? '');
        if ($valor === '') continue;
        $entero = in_array($f, $enteros, true);
        $costo = in_array($f, $costos, true);
        if ($entero || $costo) {
            $patron = $entero ? '/^[+-]?[0-9]{1,19}$/D' : '/^[+-]?[0-9]{1,18}(?:[.,][0-9]{1,2})?$/D';
            if (!preg_match($patron, $valor)) {
                $errorFiltro = 'Revisa el valor de ' . str_replace('_', ' ', $f) . '.';
                break;
            }
            $conditions[] = $entero ? "$f = CAST(? AS DECIMAL(19,0))" : "$f = CAST(? AS DECIMAL(20,2))";
            $params[] = str_replace(',', '.', $valor);
        } else {
            $conditions[] = "$f LIKE ?";
            $params[] = '%' . $valor . '%';
        }
    }
}

// 3) Montar la consulta
$sql = 'SELECT * FROM satisfaccion_inventario';
if ($conditions) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}
$sql .= ' ORDER BY ot DESC';

$res = null;
if ($errorFiltro === '') {
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $res = $stmt->get_result();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Satisfacción de Inventario – MINIMO</title>
  <link rel="stylesheet" href="css/style.css">
  <link rel="stylesheet" href="css/satisfaccion.css">
  <script src="js/app.js" defer></script>
</head>
<body>
  <?php include __DIR__ . '/includes/header.php'; ?>
  <main class="content">
    <h2>Satisfacción de Inventario</h2>

    <!-- Filtro en una sola línea -->
    <form method="GET" class="sat-filter">
      <?php foreach ($filters as $f): ?>
        <label>
          <?= ucfirst(str_replace('_',' ',$f)) ?>:
          <input
            type="text"
            name="<?= htmlspecialchars($f) ?>"
            value="<?= h(isset($_GET['show_all']) ? '' : ($_GET[$f] ?? '')) ?>"
          >
        </label>
      <?php endforeach; ?>
      <button type="submit">Filtrar</button>
      <a href="satisfaccion_inventario.php">Mostrar todo</a>
    </form>
    <?php if ($errorFiltro !== ''): ?><p role="alert"><?= h($errorFiltro) ?></p><?php endif; ?>

    <!-- Línea separadora -->
    <div class="sat-separator"></div>

    <!-- Contenedor con scroll horizontal -->
    <div class="sat-table-container">
      <table class="sat-table">
        <thead>
          <tr>
            <?php foreach ($filters as $f): ?>
              <th><?= ucfirst(str_replace('_',' ',$f)) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php if (!$res || !$res->num_rows): ?>
            <tr>
              <td colspan="<?= count($filters) ?>">No se encontraron registros.</td>
            </tr>
          <?php else: ?>
            <?php while ($row = $res->fetch_assoc()): ?>
              <tr>
                <?php foreach ($filters as $f): ?>
                  <td>
                    <?php
                      $val = $row[$f];
                      if (in_array($f, ['costo_unitario','costo_total_entregado'])) {
                        echo ($val === null ? '' : number_format($val, 2));
                      } else {
                        echo h($val);
                      }
                    ?>
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endwhile; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

  </main>
</body>
</html>
