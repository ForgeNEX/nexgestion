<?php

declare(strict_types=1);

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/CustomFields/CustomFieldService.php';
require_once __DIR__ . '/../../src/CustomFields/CustomFieldSurfaceRegistry.php';

use App\CustomFields\CustomFieldService;
use App\CustomFields\CustomFieldSurfaceRegistry;

$action = strtolower(trim((string) ($_GET['action'] ?? '')));
if ($action === '' || !in_array($action, ['save', 'delete', 'reorder', 'section_save', 'section_delete'], true)) {
    return ['ok' => false, 'error' => 'Acción de campos personalizada no válida.'];
}

try {
    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        return CustomFieldService::deleteDefinition($pdo, $id);
    }

    /*
     * LA SUPERFICIE TIENE QUE ESTAR DECLARADA. Es la ultima puerta antes de la
     * escritura, y esta aqui y no solo en el router porque este fichero es
     * alcanzable tambien por peticion directa (`actions/_http_gate.php`), donde
     * solo se comprueba el permiso de la zona. Sin esto, un POST fabricado a
     * mano podria dar de alta un `entity_type` que nadie eligio: exactamente el
     * descubrimiento que este registro viene a cerrar.
     */
    $entityType = (string) ($_POST['entity_type'] ?? 'client');
    $moduleSurfaces = [];
    if (isset($GLOBALS['gestor_modulos'])
        && is_object($GLOBALS['gestor_modulos'])
        && method_exists($GLOBALS['gestor_modulos'], 'obtenerSuperficiesCamposPersonalizados')) {
        $moduleSurfaces = $GLOBALS['gestor_modulos']->obtenerSuperficiesCamposPersonalizados(
            isset($GLOBALS['current_group_id']) ? (int) $GLOBALS['current_group_id'] : null
        );
    }
    $surface = CustomFieldSurfaceRegistry::surface($pdo, $entityType, $moduleSurfaces);
    if ($surface === null) {
        return ['ok' => false, 'error' => 'Esa superficie no está declarada en el registro de campos.'];
    }
    if (($surface['storage'] ?? '') !== CustomFieldSurfaceRegistry::STORAGE_CUSTOM_FIELDS) {
        return ['ok' => false, 'error' => 'Los campos de esa superficie no viven en el almacén de campos de entidad.'];
    }

    /*
     * LAS SECCIONES PASAN POR LA MISMA PUERTA QUE LOS CAMPOS, y por eso se
     * despachan DESPUES del guardia de superficie de arriba: una seccion es
     * estructura de esa misma superficie y no puede tener un criterio de acceso
     * mas flojo que el campo que agrupa.
     *
     * Retirar una seccion retira SOLO su etiqueta y su orden. Las definiciones que
     * la nombran conservan su `section_key` y se siguen pintando, con la etiqueta
     * derivada de la clave: borrar metadato no puede perder un campo.
     */
    if ($action === 'section_save') {
        return CustomFieldService::upsertSection($pdo, [
            'entity_type' => $entityType,
            'section_key' => (string) ($_POST['section_key'] ?? ''),
            'label' => (string) ($_POST['section_label'] ?? ''),
            'sort_order' => (int) ($_POST['section_sort_order'] ?? 100),
        ]);
    }

    if ($action === 'section_delete') {
        return CustomFieldService::deleteSection($pdo, $entityType, (string) ($_POST['section_key'] ?? ''));
    }

    /*
     * REORDENAR ES ESCRIBIR, y por eso entra DESPUES del guardia de superficie
     * y no antes: mueve `sort_order` de varias filas de la misma seccion. El
     * servicio vuelve a comprobar que la fila pertenece a `entity_type`, para
     * que un POST fabricado no pueda mover filas de una superficie ajena
     * declarando la propia.
     */
    if ($action === 'reorder') {
        return CustomFieldService::moveDefinition(
            $pdo,
            (int) ($_POST['id'] ?? 0),
            (string) ($_POST['direction'] ?? ''),
            $entityType
        );
    }

    $payload = [
        'id' => (int) ($_POST['id'] ?? 0),
        'owner_module_slug' => (string) ($_POST['owner_module_slug'] ?? 'crm_core'),
        'entity_type' => $entityType,
        'field_key' => (string) ($_POST['field_key'] ?? ''),
        'label' => (string) ($_POST['label'] ?? ''),
        'field_type' => (string) ($_POST['field_type'] ?? 'text'),
        'is_required' => isset($_POST['is_required']) ? 1 : 0,
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
        'sort_order' => (int) ($_POST['sort_order'] ?? 100),
        'options_json' => (string) ($_POST['options_json'] ?? ''),
        'settings_json' => (string) ($_POST['settings_json'] ?? ''),
        'section_key' => (string) ($_POST['section_key'] ?? ''),
        'validation_json' => (string) ($_POST['validation_json'] ?? ''),
    ];

    return CustomFieldService::upsertDefinition($pdo, $payload);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudieron guardar los campos personalizados.'];
}
