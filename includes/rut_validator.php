<?php
function limpiar_rut(string $rut): string {
    return strtoupper(str_replace(['.', '-'], '', trim($rut)));
}

function formatear_rut(string $rut): string {
    $rut = limpiar_rut($rut);
    if (strlen($rut) < 2) return $rut;
    return number_format((int)substr($rut, 0, -1), 0, '', '.') . '-' . substr($rut, -1);
}

function validar_rut(string $rut): bool {
    if (!preg_match('/^(?:[0-9]{1,8}|[0-9]{1,2}(?:\.[0-9]{3}){1,2})-?[0-9kK]$/D', trim($rut))) return false;
    $rut = limpiar_rut($rut);
    $numero = substr($rut, 0, -1);
    if ((int)$numero === 0) return false;
    $suma = 0;
    foreach (str_split(strrev($numero)) as $i => $digito) {
        $suma += (int)$digito * (2 + $i % 6);
    }
    $dv = (11 - $suma % 11) % 11;
    return substr($rut, -1) === ($dv === 10 ? 'K' : (string)$dv);
}
