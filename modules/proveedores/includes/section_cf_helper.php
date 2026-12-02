<?php
/**
 * Lee los campos personalizados de una sección (prov_section_cf) tolerando
 * instalaciones donde la columna `visible` todavía no se ha migrado (se
 * añade vía db/migrate.*.sql con ALTER TABLE). Sin este fallback, una
 * instalación sin migrar pierde en silencio TODOS sus campos personalizados
 * en formularios de creación/edición porque el filtro `visible = 1` lanza
 * "Unknown column" y el catch(Throwable) circundante deja el array vacío.
 *
 * @param string $cols Columnas a seleccionar (siempre literal de código propio, nunca input de usuario).
 */
function prov_section_cf_list(PDO $pdo, string $seccion, string $cols = '*'): array
{
    try {
        $st = $pdo->prepare("SELECT {$cols} FROM prov_section_cf WHERE seccion = ? AND (visible IS NULL OR visible = 1) ORDER BY orden ASC");
        $st->execute([$seccion]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        try {
            $st = $pdo->prepare("SELECT {$cols} FROM prov_section_cf WHERE seccion = ? ORDER BY orden ASC");
            $st->execute([$seccion]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e2) {
            return [];
        }
    }
}
