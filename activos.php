<?php
// activos.php
require_once __DIR__ . '/includes/auth.php';
exigir_permiso('activos');
require_once __DIR__ . '/includes/db.php';

// Defino los campos por los que se puede filtrar
$afields = ['activo','descripcion','alias','ano','fabricante','modelo','planta'];

$conditions = [];
$params     = [];
$types      = '';

// 1) Construyo dinámicamente el WHERE
foreach (isset($_GET['show_all']) ? [] : $afields as $field) {
    if (trim($_GET[$field] ?? '') !== '') {
        $conditions[] = "$field LIKE ?";
        $params[]     = '%' . trim($_GET[$field]) . '%';
        $types       .= 's';
    }
}

// 2) Preparo la consulta
$sql = 'SELECT * FROM activos';
if ($conditions) {
    // concateno con AND para que todos los filtros apliquen juntos
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}

$stmt = $conn->prepare($sql);
if ($conditions) {
    // uso unpacking para bindear todos los parámetros
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Activos - MINIMO</title>
  <link rel="stylesheet" href="css/style.css">
  <script src="js/app.js" defer></script>
</head>
<body>
  <?php include __DIR__ . '/includes/header.php'; ?>
  <main class="content">
    <h2>Activos</h2>

    <form method="GET">
      <?php foreach ($afields as $field): ?>
        <label>
          <?= ucfirst($field) ?>:
          <input
            type="text"
            name="<?= htmlspecialchars($field)?>"
            value="<?= h(isset($_GET['show_all']) ? '' : ($_GET[$field] ?? '')) ?>"
          >
        </label>
      <?php endforeach; ?>

      <button type="submit">Buscar</button>
      <a href="activos.php">Mostrar todo</a>
    </form>

    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Activo</th>
            <th>Descripción</th>
            <th>Alias</th>
            <th>Año</th>
            <th>Fabricante</th>
            <th>Modelo</th>
            <th>Planta</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$result->num_rows): ?><tr><td colspan="7">No se encontraron activos.</td></tr><?php endif; ?>
          <?php while ($row = $result->fetch_assoc()): ?>
            <tr>
              <td><?= h($row['activo']) ?></td>
              <td><?= h($row['descripcion']) ?></td>
              <td><?= h($row['alias']) ?></td>
              <td><?= h($row['ano']) ?></td>
              <td><?= h($row['fabricante']) ?></td>
              <td><?= h($row['modelo']) ?></td>
              <td><?= h($row['planta']) ?></td>
            </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </main>
</body>
</html>
