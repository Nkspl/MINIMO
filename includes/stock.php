<?php
function registrar_movimiento(mysqli $conn, array $datos, int $usuario): void {
    $articulo = (int)($datos['articulo'] ?? 0);
    $tipo = $datos['tipo'] ?? '';
    $cantidad = filter_var($datos['cantidad'] ?? '', FILTER_VALIDATE_INT);
    $motivo = trim($datos['motivo'] ?? '');
    $solicitud = $datos['solicitud'] ?? '';
    if (!in_array($tipo, ['ENTRADA','SALIDA','TRASLADO','AJUSTE'], true)
        || !$cantidad || abs($cantidad) > 2147483647 || ($tipo !== 'AJUSTE' && $cantidad < 0)
        || $motivo === '' || mb_strlen($motivo) > 255 || !preg_match('/^[a-f0-9]{32}$/D',$solicitud)) {
        throw new DomainException('Revisa el tipo, la cantidad entera y el motivo del movimiento.');
    }
    $campos = ['articulo','tipo','cantidad','origen','destino','bodega','estante','condicion','costo','motivo'];
    $contenido = array_map(static fn($campo) => trim((string)($datos[$campo] ?? '')), $campos);
    $huella = hash('sha256', serialize($contenido));
    $conn->begin_transaction();
    try {
        // Serializa los movimientos de una parte, incluso al crear su primera ubicación.
        $st = $conn->prepare('SELECT id FROM maestro_inventario WHERE id=? FOR UPDATE');
        $st->execute([$articulo]);
        if (!$st->get_result()->fetch_row()) throw new DomainException('El repuesto ya no existe.');
        $st = $conn->prepare('SELECT maestro_id,usuario_id,huella FROM movimientos_stock WHERE solicitud=?');
        $st->execute([$solicitud]);
        if ($previo = $st->get_result()->fetch_assoc()) {
            if ((int)$previo['usuario_id'] !== $usuario || (int)$previo['maestro_id'] !== $articulo
                || !hash_equals($previo['huella'], $huella)) {
                throw new DomainException('Vuelve a abrir el formulario de movimiento.');
            }
            $conn->commit();
            return;
        }
        $st = $conn->prepare('SELECT * FROM inventario WHERE maestro_id=? ORDER BY id FOR UPDATE');
        $st->execute([$articulo]);
        $ubicaciones = array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), null, 'id');
        $origen = null;
        $destino = null;
        $costo = trim($datos['costo'] ?? '');
        if ($tipo === 'ENTRADA' && !preg_match('/^\d{1,18}(?:\.\d{1,2})?$/D', $costo)) {
            throw new DomainException('Indica el costo unitario de la entrada con hasta dos decimales.');
        }
        if ($tipo !== 'ENTRADA') {
            $origen = (int)($datos['origen'] ?? 0);
            if (!isset($ubicaciones[$origen])) throw new DomainException('Selecciona una ubicación de origen del repuesto.');
            $saldo = (int)$ubicaciones[$origen]['cantidad'];
            $delta = $tipo === 'AJUSTE' ? $cantidad : -$cantidad;
            if ($saldo + $delta < 0 || $saldo + $delta > 2147483647) throw new DomainException('La cantidad deja un saldo fuera del rango permitido.');
            $costo = $ubicaciones[$origen]['costo_promedio'];
            $conn->prepare('UPDATE inventario SET cantidad=cantidad+? WHERE id=?')->execute([$delta,$origen]);
        }
        if ($tipo === 'ENTRADA' || $tipo === 'TRASLADO') {
            $destino = (int)($datos['destino'] ?? 0);
            if (!$destino) {
                $bodega = trim($datos['bodega'] ?? '');
                $estante = trim($datos['estante'] ?? '');
                $condicion = trim($datos['condicion'] ?? '');
                if (!$bodega || mb_strlen($bodega)>20 || mb_strlen($estante)>50 || mb_strlen($condicion)>50) {
                    throw new DomainException('Selecciona un destino o completa una bodega válida.');
                }
                $st = $conn->prepare("SELECT id FROM inventario WHERE maestro_id=? AND bodega=? AND COALESCE(estante,'')=? AND COALESCE(condicion,'')=?");
                $st->execute([$articulo,$bodega,$estante,$condicion]);
                $ids = $st->get_result()->fetch_all();
                if (count($ids)>1) throw new DomainException('Hay varias ubicaciones coincidentes. Elige el destino por ID.');
                if ($ids) {
                    $destino = (int)$ids[0][0];
                } else {
                    $st = $conn->prepare('INSERT INTO inventario(maestro_id,bodega,estante,condicion) VALUES(?,?,?,?)');
                    $st->execute([$articulo,$bodega,$estante,$condicion]);
                    $destino = $st->insert_id;
                    $ubicaciones[$destino] = ['cantidad' => 0];
                }
            }
            if (!isset($ubicaciones[$destino]) || $destino === $origen) throw new DomainException('Selecciona una ubicación de destino válida y distinta del origen.');
            $saldoDestino = (int)$ubicaciones[$destino]['cantidad'];
            if ($saldoDestino < 0 || $saldoDestino + $cantidad > 2147483647) throw new DomainException('Revisa el saldo de la ubicación de destino.');
            $st = $conn->prepare("UPDATE inventario SET
                costo_promedio=ROUND((cantidad*costo_promedio + CAST(? AS DECIMAL(20,2))*?)/(cantidad+?),2),
                costo_ultima_compra=IF(?='ENTRADA',?,costo_ultima_compra), cantidad=cantidad+? WHERE id=?");
            $st->execute([$costo,$cantidad,$cantidad,$tipo,$costo,$cantidad,$destino]);
        }
        $conn->prepare('INSERT INTO movimientos_stock(solicitud,huella,maestro_id,usuario_id,tipo,origen_id,destino_id,cantidad,costo_unitario,motivo) VALUES(?,?,?,?,?,?,?,?,?,?)')
            ->execute([$solicitud,$huella,$articulo,$usuario,$tipo,$origen,$destino,$cantidad,$costo,$motivo]);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}
