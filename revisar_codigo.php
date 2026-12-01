<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/catalogo.php';
exigir_permiso('maestro');
$message = $_SESSION['catalogo_mensaje'] ?? '';
unset($_SESSION['catalogo_mensaje']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_post();
    try {
        guardar_codigo($conn, (int)($_POST['update_id'] ?? 0));
        $_SESSION['catalogo_mensaje'] = 'Registro actualizado exitosamente.';
        header('Location: revisar_codigo.php?field=parte&search=' . rawurlencode(trim($_POST['parte'])), true, 303);
        exit;
    } catch (DomainException $e) {
        $message = $e->getMessage();
    }
}
$grupos = $conn->query('SELECT codigo,descripcion FROM grupo_articulos ORDER BY codigo')->fetch_all(MYSQLI_ASSOC);

$search  = $_GET['search']  ?? '';
$field = $_GET['field'] ?? 'parte';
if (!in_array($field,['parte','descripcion','codigo_oem'],true)) $field = 'parte';
$showAll = isset($_GET['show_all']);
$doSearch= $showAll || trim($search)!=='' ;
if ($doSearch) {
    if ($showAll) {
        $stmt = $conn->prepare("SELECT * FROM maestro_inventario");
    } else {
        $stmt = $conn->prepare(
          "SELECT * FROM maestro_inventario WHERE $field LIKE ?"
        );
        $like = "%$search%";
        $stmt->bind_param('s',$like);
    }
    $stmt->execute();
    $res = $stmt->get_result();
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Revisar y Editar Códigos - MINIMO</title>
  <link rel="stylesheet" href="css/style.css">
  <script src="js/app.js" defer></script>
</head>
<body>
  <?php include __DIR__ . '/includes/header.php'; ?>
  <main class="content">
    <h2>Revisar y Editar Códigos</h2>
    <?php if ($message): ?>
      <p role="status"><?= h($message) ?></p>
    <?php endif; ?>

    <!-- Search form -->
    <form method="GET">
      <label>Buscar por:
        <select name="field">
          <option value="parte" <?= $field==='parte'?'selected':'' ?>>Parte</option>
          <option value="descripcion" <?= $field==='descripcion'?'selected':'' ?>>Descripción</option>
          <option value="codigo_oem" <?= $field==='codigo_oem'?'selected':'' ?>>Código OEM</option>
        </select>
      </label>
      <label>Término:
        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>">
      </label>
      <button type="submit">Buscar</button>
      <button type="submit" name="show_all">Mostrar Todo</button>
    </form>

    <?php if ($doSearch): ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>ID</th><th>Parte</th><th>Descripción</th><th>OEM</th><th>Acción</th>
          </tr>
        </thead>
        <tbody>
        <?php while($row = $res->fetch_assoc()): ?>
          <tr>
            <td><?= $row['id'] ?></td>
            <td><?= h($row['parte']) ?></td>
            <td><?= h($row['descripcion']) ?></td>
            <td><?= h($row['codigo_oem']) ?></td>
            <td>
              <button 
                onclick="document.getElementById('edit-<?= $row['id'] ?>').style.display='table-row'">
                Editar
              </button>
            </td>
          </tr>
          <!-- Edit panel -->
          <tr id="edit-<?= $row['id'] ?>" style="display:none;">
            <td colspan="5">
              <form method="POST" enctype="multipart/form-data">
        <?= csrf_campo() ?>
                <input type="hidden" name="update_id" value="<?= $row['id'] ?>">

                <!-- Basic fields -->
                <label>Parte:
                  <input type="text" name="parte" 
                         value="<?= h($row['parte']) ?>" required>
                </label>
                <label>Descripción:
                  <input type="text" name="descripcion" 
                         value="<?= h($row['descripcion']) ?>" required>
                </label>
                <label>OEM:
                  <input type="text" name="codigo_oem" 
                         value="<?= h($row['codigo_oem']) ?>">
                </label>
                <label>Grupo Código:
                  <select name="grupo_codigo" required>
                    <?php foreach($grupos as $g): ?>
                      <option value="<?= $g['codigo'] ?>"
                        <?= $g['codigo']==$row['grupo_codigo'] ? 'selected' : '' ?>>
                        <?= $g['codigo'] ?> – <?= htmlspecialchars($g['descripcion']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <label>Rotativo:
                  <select name="rotativo">
                    <option value="S" <?= $row['rotativo']==='S'?'selected':'' ?>>S</option>
                    <option value="N" <?= $row['rotativo']==='N'?'selected':'' ?>>N</option>
                  </select>
                </label>
                <label>Kit:
                  <select name="kit">
                    <option value="S" <?= $row['kit']==='S'?'selected':'' ?>>S</option>
                    <option value="N" <?= $row['kit']==='N'?'selected':'' ?>>N</option>
                  </select>
                </label>
                <label>Condición Habilitada:
                  <select name="condicion_habil">
                    <option value="S" <?= $row['condicion_habil']==='S'?'selected':'' ?>>S</option>
                    <option value="N" <?= $row['condicion_habil']==='N'?'selected':'' ?>>N</option>
                  </select>
                </label>
                <label>Estado:
                  <select name="estado">
                    <option value="ACTIVE" <?= $row['estado']==='ACTIVE'?'selected':'' ?>>ACTIVE</option>
                    <option value="PENDOBS"<?= $row['estado']==='PENDOBS'?'selected':'' ?>>PENDOBS</option>
                    <option value="PENDING"<?= $row['estado']==='PENDING'?'selected':'' ?>>PENDING</option>
                  </select>
                </label>

                <!-- Current images -->
                <?php
                  $imgSt = $conn->prepare("SELECT id,ruta_imagen FROM imagenes WHERE maestro_id=?");
                  $imgSt->bind_param('i',$row['id']);
                  $imgSt->execute();
                  $imgRs = $imgSt->get_result();
                ?>
                <fieldset>
                  <legend>Imágenes actuales (marcar para eliminar)</legend>
                  <?php while($img=$imgRs->fetch_assoc()): ?>
                    <div style="display:inline-block; text-align:center; margin:0.5rem;">
                      <img src="adjunto.php?tipo=imagen&amp;id=<?= (int)$img['id'] ?>"
                           style="max-width:100px; display:block; margin-bottom:0.3rem;">
                      <label>
                        <input type="checkbox" name="delete_image[]" 
                               value="<?= $img['id'] ?>">
                        Eliminar
                      </label>
                    </div>
                  <?php endwhile; ?>
                </fieldset>

                <label>Agregar imágenes (hasta completar 5):
                  <input type="file" name="imagenes[]" accept="image/png,image/jpeg,image/webp,image/gif" multiple>
                </label>

                <!-- Current video -->
                <?php
                  $vidSt = $conn->prepare(
                    "SELECT id,ruta_video FROM videos WHERE maestro_id=? LIMIT 1"
                  );
                  $vidSt->bind_param('i',$row['id']);
                  $vidSt->execute();
                  $vidRes = $vidSt->get_result()->fetch_assoc();
                ?>
                <?php if($vidRes): ?>
                  <fieldset>
                    <legend>Video actual</legend>
                    <video width="200" controls>
                      <source src="adjunto.php?tipo=video&amp;id=<?= (int)$vidRes['id'] ?>"
                              type="video/mp4">
                    </video>
                    <label>
                      <input type="checkbox" name="delete_video" value="1">
                      Eliminar
                    </label>
                  </fieldset>
                <?php endif; ?>

                <label>Subir nuevo video (reemplaza):
                  <input type="file" name="video" accept="video/mp4">
                </label>

                <!-- Current documents -->
                <?php
                  $docSt = $conn->prepare(
                    "SELECT id,ruta_documento,tipo 
                       FROM documentos 
                      WHERE maestro_id=?"
                  );
                  $docSt->bind_param('i',$row['id']);
                  $docSt->execute();
                  $docRs = $docSt->get_result();
                ?>
                <fieldset>
                  <legend>Documentos actuales (marcar para eliminar)</legend>
                  <?php while($doc=$docRs->fetch_assoc()): ?>
                    <div style="margin:0.5rem 0;">
                      <a href="adjunto.php?tipo=documento&amp;id=<?= (int)$doc['id'] ?>"
                         target="_blank">
                        <?= h(preg_replace('/^[a-f0-9]{32}_/', '', $doc['ruta_documento'])) ?>
                      </a>
                      <label style="margin-left:1rem;">
                        <input type="checkbox" name="delete_doc[]" 
                               value="<?= $doc['id'] ?>">
                        Eliminar
                      </label>
                    </div>
                  <?php endwhile; ?>
                </fieldset>

                <label>Agregar documentos (PDF/Word):
                  <input type="file" name="documentos[]" accept=".pdf,.doc,.docx" multiple>
                </label>

                <div style="margin-top:1rem;">
                  <button type="submit">Guardar Cambios</button>
                  <button type="button" 
                          onclick="document.getElementById('edit-<?= $row['id'] ?>').style.display='none'">
                    Cancelar
                  </button>
                </div>
              </form>
            </td>
          </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

  </main>
</body>
</html>
