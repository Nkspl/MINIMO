<?php
const MEDIOS = [
    'imagen' => ['imagenes','ruta_imagen','images'],
    'video' => ['videos','ruta_video','videos'],
    'documento' => ['documentos','ruta_documento','documents']
];

function archivos_cargados(string $campo): array {
    $grupo = $_FILES[$campo] ?? null;
    if (!$grupo) return [];
    $salida = [];
    foreach ((array)$grupo['error'] as $i => $error) {
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        if ($error !== UPLOAD_ERR_OK) throw new DomainException('Un adjunto excede el límite de PHP o llegó incompleto.');
        $archivo = [];
        foreach (['name','tmp_name','size'] as $k) {
            $archivo[$k] = is_array($grupo[$k]) ? $grupo[$k][$i] : $grupo[$k];
        }
        $salida[] = $archivo;
    }
    return $salida;
}

// Lee duración y escala del encabezado de película (ISO BMFF mvhd v0/v1).
function duracion_mp4(string $ruta): float {
    $fp = fopen($ruta, 'rb');
    $limite = filesize($ruta);
    $enMoov = false;
    try {
        while (ftell($fp) + 8 <= $limite) {
            $inicio = ftell($fp);
            $box = unpack('Nlargo/a4tipo', fread($fp,8));
            $largo = $box['largo'];
            if ($largo === 1) {
                $extendido = fread($fp,8);
                if (strlen($extendido) !== 8) break;
                $tam = unpack('Nalto/Nbajo',$extendido);
                if ($tam['alto'] !== 0) break;
                $largo = $tam['bajo'];
            }
            if ($largo === 0) $largo = $limite-$inicio;
            $fin = $inicio+$largo;
            if ($fin > $limite || $fin < ftell($fp)) break;
            if (!$enMoov && $box['tipo'] === 'moov') {
                $limite = $fin;
                $enMoov = true;
                continue;
            }
            if ($enMoov && $box['tipo'] === 'mvhd') {
                $datos = fread($fp, min(32, max(1,$fin-ftell($fp))));
                if (strlen($datos) < 20) break;
                if (ord($datos[0]) === 0) {
                    $t = unpack('Nescala/Nduracion',substr($datos,12,8));
                } elseif (ord($datos[0]) === 1 && strlen($datos) >= 32) {
                    $t = unpack('Nescala/Nalto/Nduracion',substr($datos,20,12));
                    if ($t['alto'] !== 0) break;
                } else break;
                if ($t['escala'] > 0 && $t['duracion'] > 0) return $t['duracion'] / $t['escala'];
                break;
            }
            fseek($fp,$fin);
        }
        throw new DomainException('No se pudo verificar la duración del MP4.');
    } finally {
        fclose($fp);
    }
}

function validar_archivo(string $tipo, array $a): string {
    if (!$a['size'] || $a['size'] > ($tipo === 'video' ? 32 : 8)*1024*1024) {
        throw new DomainException('Tamaño de archivo inválido. Máximo 8 MiB por imagen o documento y 32 MiB por video.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($a['tmp_name']);
    $ext = strtolower(pathinfo($a['name'],PATHINFO_EXTENSION));
    $formatos = ['imagen'=>['jpg'=>['image/jpeg'],'jpeg'=>['image/jpeg'],'png'=>['image/png'],'gif'=>['image/gif'],'webp'=>['image/webp']],
        'video'=>['mp4'=>['video/mp4','application/mp4']],
        'documento'=>['pdf'=>['application/pdf'],'doc'=>['application/msword','application/x-ole-storage','application/CDFV2'],
        'docx'=>['application/zip','application/vnd.openxmlformats-officedocument.wordprocessingml.document']]];
    if (!in_array($mime,$formatos[$tipo][$ext] ?? [],true)) throw new DomainException('El tipo o contenido de un adjunto no corresponde al formato admitido.');
    if ($tipo === 'imagen' && !@getimagesize($a['tmp_name'])) throw new DomainException('La imagen está dañada.');
    if ($ext === 'docx') {
        if (!class_exists('ZipArchive')) throw new DomainException('Activa la extensión ZIP de PHP para cargar DOCX.');
        $zip = new ZipArchive();
        if ($zip->open($a['tmp_name']) !== true) throw new DomainException('Documento DOCX inválido.');
        $valido = $zip->locateName('word/document.xml') !== false && $zip->locateName('[Content_Types].xml') !== false;
        $zip->close();
        if (!$valido) throw new DomainException('Documento DOCX inválido.');
    }
    if ($tipo === 'video' && duracion_mp4($a['tmp_name']) > 120) throw new DomainException('El video supera los dos minutos.');
    return $ext;
}

function guardar_adjuntos(mysqli $conn, int $id, array &$nuevos, array &$retirados): void {
    foreach (MEDIOS as $tipo => [$tabla,$columna,$directorio]) {
        $subidas = archivos_cargados(['imagen'=>'imagenes','video'=>'video','documento'=>'documentos'][$tipo]);
        $st = $conn->prepare("SELECT id,$columna FROM $tabla WHERE maestro_id=?");
        $st->execute([$id]);
        $actuales = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $bajas = array_map('intval',(array)($_POST[$tipo === 'imagen' ? 'delete_image' : 'delete_doc'] ?? []));
        $restantes = count($actuales);
        foreach ($actuales as $fila) {
            $eliminar = $tipo === 'video' ? ($subidas || !empty($_POST['delete_video'])) : in_array((int)$fila['id'],$bajas,true);
            if ($eliminar) {
                $conn->prepare("DELETE FROM $tabla WHERE id=? AND maestro_id=?")->execute([$fila['id'],$id]);
                $retirados[] = [$tipo,$fila[$columna]];
                $restantes--;
            }
        }
        if ($tipo === 'imagen' && $subidas && $restantes+count($subidas)>5) throw new DomainException('Cada repuesto admite hasta cinco imágenes.');
        if ($tipo === 'video' && count($subidas)>1) throw new DomainException('Selecciona solo un video.');
        foreach ($subidas as $a) {
            $ext = validar_archivo($tipo,$a);
            $nombre = preg_replace('/[^\p{L}\p{N}_ -]/u','_',pathinfo(basename($a['name']),PATHINFO_FILENAME));
            $archivo = bin2hex(random_bytes(16)).'_'.mb_substr($nombre ?: 'archivo',0,48).'.'.$ext;
            $dir = dirname(__DIR__).'/uploads/'.$directorio;
            if (!is_dir($dir) && !mkdir($dir,0750,true) && !is_dir($dir)) throw new RuntimeException('Directorio no disponible');
            $destino = $dir.'/'.$archivo;
            if (!move_uploaded_file($a['tmp_name'],$destino)) throw new RuntimeException('Error guardando el archivo');
            $nuevos[] = $destino;
            if ($tipo === 'documento') {
                $conn->prepare('INSERT INTO documentos(maestro_id,ruta_documento,tipo) VALUES(?,?,?)')->execute([$id,$archivo,$ext]);
            } else {
                $conn->prepare("INSERT INTO $tabla(maestro_id,$columna) VALUES(?,?)")->execute([$id,$archivo]);
            }
        }
    }
}

function medios_de(mysqli $conn, string $tipo, int $id): array {
    [$tabla,$campo] = MEDIOS[$tipo];
    $st = $conn->prepare("SELECT id,$campo AS nombre FROM $tabla WHERE maestro_id=? ORDER BY id");
    $st->execute([$id]);
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}

function galeria(array $imagenes): void {
    if (!$imagenes) { echo '<p>Sin imágenes.</p>'; return; }
    echo '<div class="galeria" data-galeria>';
    foreach ($imagenes as $i=>$img) {
        echo '<img src="adjunto.php?tipo=imagen&amp;id='.(int)$img['id'].'" alt="Imagen '.($i+1).' del repuesto"'.($i?' hidden':'').'>';
    }
    if (count($imagenes)>1) echo '<div><button type="button" data-paso="-1">Anterior</button> <button type="button" data-paso="1">Siguiente</button></div>';
    echo '</div>';
}
