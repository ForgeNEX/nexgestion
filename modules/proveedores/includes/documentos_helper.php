<?php
/**
 * Resuelve el directorio raíz real del CRM desde actions/ de este módulo.
 * En producción modules/<slug>/actions/ está 3 niveles bajo la raíz; en el
 * preview standalone (sin core) /workspace ya hace de raíz de módulos, así
 * que solo hay 2 niveles. Se detecta comprobando dónde vive db.php, igual
 * que hace _guard.php.
 */
function prov_documentos_root(): string
{
    $tresNiveles = dirname(__DIR__, 3);
    if (is_file($tresNiveles . '/db.php')) {
        return $tresNiveles;
    }
    return dirname(__DIR__, 2);
}
