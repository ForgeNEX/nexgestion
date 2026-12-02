<?php

declare(strict_types=1);

namespace App\CustomFields;

use PDO;

final class CustomFieldService
{
    private const SUPPORTED_TYPES = [
        'text', 'textarea', 'email', 'tel', 'url', 'number', 'integer', 'date', 'datetime', 'bool', 'select', 'multiselect', 'json', 'file',
    ];

    /**
     * LA SECCION POR DEFECTO.
     *
     * `section_key` es NOT NULL en las dos migraciones a proposito: en un indice
     * unico, MySQL y SQLite tratan cada NULL como distinto, asi que una columna
     * nulable dentro de una clave unica ANULA la unicidad en vez de refinarla.
     * Con un valor constante, toda definicion que ya existia queda en `general`
     * -que es el comportamiento de hoy, una sola seccion, dicho con un nombre- y
     * el relleno es evidente y reversible: basta volver a poner `general` en
     * todas para deshacerlo.
     */
    public const DEFAULT_SECTION_KEY = 'general';

    /** Etiqueta de `general` cuando `custom_field_sections` no tiene su fila. */
    public const DEFAULT_SECTION_LABEL = 'General';

    /**
     * VALIDACION DECLARATIVA: DE DONDE SALE ESTE ESQUEMA, Y DE DONDE NO.
     *
     * NO sale de `prov_custom_fields.validacion_json`. Esa columna existe en el
     * esquema de proveedores y NO LA LEE NADIE: barrido el repositorio entero,
     * `validacion_json` aparece unicamente en las dos lineas `CREATE TABLE` que
     * la declaran -proveedores y gestor_rrss- y en cero ficheros PHP o JS. Copiar
     * su forma habria sido copiar una columna muerta.
     *
     * Sale de lo que el almacen YA SABE HACER, que es la unica fuente que no
     * puede contradecirse con `normalizeForStorage()`: esa funcion elige columna
     * por tipo -texto a `value_text`, numero a `value_number`- y la validacion se
     * aplica sobre ESE valor ya normalizado, no sobre lo que llego del navegador.
     * Por eso las reglas van por familia de tipo y no hay una lista suelta:
     *
     *   texto     text textarea email tel url   ->  min_length max_length pattern
     *   numero    number integer               ->  min max
     *   el resto  date datetime bool select
     *             multiselect json file        ->  ninguna
     *
     * Una regla declarada sobre un tipo que no la admite SE RECHAZA al guardar la
     * definicion con su motivo, en vez de aceptarse y no hacer nada: una clave
     * que falla en silencio es exactamente el defecto que esta serie persigue.
     */
    private const VALIDATION_RULES_BY_FAMILY = [
        'text' => ['min_length', 'max_length', 'pattern'],
        'number' => ['min', 'max'],
    ];

    /** Tipos cuyo valor almacenado es texto y admiten reglas de longitud y patron. */
    private const TEXT_FAMILY_TYPES = ['text', 'textarea', 'email', 'tel', 'url'];

    /** Tipos cuyo valor almacenado es numerico y admiten cotas. */
    private const NUMBER_FAMILY_TYPES = ['number', 'integer'];

    /**
     * TIPOS QUE OFRECEN UNA LISTA CERRADA DE OPCIONES.
     *
     * Estaba escrito TRES veces y ninguna era la fuente: el literal
     * `['select', 'multiselect']` de `normalizeManifestDefinition()`, la ayuda
     * de `views/configuracion_campos.php` y el `elseif` de
     * `views/partials/custom_field_control.php`, que es quien de verdad pinta
     * el desplegable. Con el disenador nuevo aparecia una cuarta -la que decide
     * si se ensena el editor de opciones-, y una lista paralela mas es como
     * empiezan los seis vocabularios que esta serie deshace. Vive aqui porque
     * aqui vive ya la tabla hermana, `VALIDATION_RULES_BY_FAMILY`.
     */
    private const OPTION_TYPES = ['select', 'multiselect'];

    /**
     * Los tipos que admiten `options_json`, para quien tenga que decidirlo
     * fuera del servicio -la pantalla de diseno, por ejemplo-.
     *
     * @return array<int,string>
     */
    public static function optionTypes(): array
    {
        return self::OPTION_TYPES;
    }

    /** Un tipo concreto admite lista de opciones. Normaliza antes de mirar. */
    public static function typeUsesOptions(string $fieldType): bool
    {
        return in_array(self::normalizeFieldType($fieldType), self::OPTION_TYPES, true);
    }

    public static function getDefinitions(PDO $pdo, string $entityType, bool $onlyActive = true): array
    {
        $entityType = self::normalizeEntityType($entityType);
        if ($entityType === '') {
            return [];
        }

        $sql = 'SELECT * FROM custom_field_definitions WHERE entity_type = :entity_type';
        if ($onlyActive) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':entity_type' => $entityType]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($rows as &$row) {
            $row['id'] = (int) ($row['id'] ?? 0);
            $row['is_required'] = (int) ($row['is_required'] ?? 0) === 1;
            $row['is_active'] = (int) ($row['is_active'] ?? 0) === 1;
            $row['field_key'] = strtolower(trim((string) ($row['field_key'] ?? '')));
            $row['field_type'] = self::normalizeFieldType((string) ($row['field_type'] ?? 'text'));
            $row['options'] = self::decodeJsonArray((string) ($row['options_json'] ?? ''));
            $row['settings'] = self::decodeJsonArray((string) ($row['settings_json'] ?? ''));
            // `SELECT *` sobre una base sin la migracion 20260817_000204 no trae
            // estas dos claves: el valor por defecto reproduce exactamente el
            // comportamiento anterior -una sola seccion, sin reglas-.
            $row['section_key'] = self::normalizeSectionKey((string) ($row['section_key'] ?? ''));
            $row['validation'] = self::decodeJsonArray((string) ($row['validation_json'] ?? ''));
        }

        return $rows;
    }

    public static function getDefinitionsForEntity(PDO $pdo, string $entityType, bool $onlyActive = true): array
    {
        return self::getDefinitions($pdo, $entityType, $onlyActive);
    }

    public static function identityKind(array $definition): string
    {
        $key = strtolower(trim((string) ($definition['field_key'] ?? '')));
        $label = strtolower(trim((string) ($definition['label'] ?? '')));
        $haystack = strtr($key . ' ' . $label, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);
        $haystack = trim((string) preg_replace('/[^a-z0-9]+/', ' ', $haystack));
        if (in_array($key, ['tipo_documento', 'tipo_documento_identidad', 'document_type', 'identity_document_type'], true)
            || str_contains($haystack, 'tipo de documento')
            || str_contains($haystack, 'document type')) {
            return 'document-type';
        }
        if (in_array($key, ['nacionalidad', 'nationality'], true)
            || str_contains($haystack, 'nacionalidad')
            || str_contains($haystack, 'nationality')) {
            return 'nationality';
        }
        if (in_array($key, ['iban', 'iban_cliente', 'client_iban'], true)
            || preg_match('/(^| )iban( |$)/', $haystack) === 1) {
            return 'iban';
        }

        return '';
    }

    /**
     * Nombre legible de cada identidad que el core gestiona en columna nativa.
     *
     * Existe para que el rechazo de `upsertDefinition()` pueda decir CUAL de las
     * tres se ha pisado. Sin esto el mensaje seria generico y el usuario tendria
     * que adivinar por que su campo no vale.
     */
    private const IDENTITY_KIND_LABELS = [
        'document-type' => 'tipo de documento',
        'nationality' => 'nacionalidad',
        'iban' => 'IBAN',
    ];

    /**
     * Mensaje unico del rechazo por identidad. Un solo texto, un solo dueño.
     */
    public static function identityRejectionMessage(string $identityKind, string $fieldKey, string $label): string
    {
        $kindLabel = self::IDENTITY_KIND_LABELS[$identityKind] ?? 'identidad';
        $shown = trim($label) !== '' ? trim($label) : $fieldKey;

        return 'No se puede crear «' . $shown . '»: su clave o su etiqueta se leen como ' . $kindLabel
            . ', y ese dato lo gestiona el perfil de identidad del core en una columna propia de la ficha, '
            . 'no un campo personalizado. Un campo asi se pintaria en el formulario y su valor NO se guardaria. '
            . 'Renombra la clave y la etiqueta, o edita ese dato desde la ficha de la entidad.';
    }

    /**
     * Identidad que YA tenia la definicion almacenada, antes de esta edicion.
     *
     * Distingue el caso que hay que cerrar -una definicion nueva, o una vigente
     * que se RENOMBRA hacia la trampa- del caso que no se puede romper: una fila
     * heredada que ya cayo en `identityKind()` antes de existir esta guarda y
     * que su administrador todavia tiene que poder desactivar o renombrar.
     */
    private static function storedIdentityKind(PDO $pdo, int $id): string
    {
        if ($id <= 0) {
            return '';
        }
        try {
            $stmt = $pdo->prepare('SELECT field_key, label FROM custom_field_definitions WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return '';
        }
        if (!is_array($row)) {
            return '';
        }

        return self::identityKind([
            'field_key' => (string) ($row['field_key'] ?? ''),
            'label' => (string) ($row['label'] ?? ''),
        ]);
    }

    public static function getEntityValues(PDO $pdo, string $entityType, int $entityId): array
    {
        $entityType = self::normalizeEntityType($entityType);
        if ($entityType === '' || $entityId <= 0) {
            return [];
        }

        $stmt = $pdo->prepare(
            'SELECT d.field_key, d.field_type, v.value_text, v.value_number, v.value_date, v.value_datetime, v.value_json
             FROM custom_field_values v
             INNER JOIN custom_field_definitions d ON d.id = v.field_id
             WHERE v.entity_type = :entity_type AND v.entity_id = :entity_id'
        );
        $stmt->execute([
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
        ]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $result = [];
        foreach ($rows as $row) {
            $key = strtolower(trim((string) ($row['field_key'] ?? '')));
            if ($key === '') {
                continue;
            }
            $type = self::normalizeFieldType((string) ($row['field_type'] ?? 'text'));
            $value = self::extractStoredValue($row, $type);
            if ($value === null) {
                continue;
            }
            $result[$key] = $value;
        }

        return $result;
    }

    /** Copies only values whose definition explicitly opts into profile conversion. */
    public static function transferEntityValues(PDO $pdo, string $fromEntityType, int $fromEntityId, string $toEntityType, int $toEntityId): array
    {
        $fromEntityType = self::normalizeEntityType($fromEntityType);
        $toEntityType = self::normalizeEntityType($toEntityType);
        if ($fromEntityType === '' || $toEntityType === '' || $fromEntityId <= 0 || $toEntityId <= 0) {
            return ['ok' => false, 'error' => 'Entidad inválida para transferir campos personalizados.'];
        }
        $values = self::getEntityValues($pdo, $fromEntityType, $fromEntityId);
        $transferable = [];
        foreach (self::getDefinitionsForEntity($pdo, $fromEntityType, true) as $definition) {
            $key = (string) ($definition['field_key'] ?? '');
            $settings = is_array($definition['settings'] ?? null) ? $definition['settings'] : [];
            if ($key !== '' && !empty($settings['transfer_on_conversion']) && array_key_exists($key, $values)) {
                $transferable[$key] = $values[$key];
            }
        }
        if ($transferable === []) {
            return ['ok' => true, 'transferred' => 0];
        }
        $result = self::saveEntityValues($pdo, $toEntityType, $toEntityId, $transferable);
        return ($result['ok'] ?? false) ? ['ok' => true, 'transferred' => count($transferable)] : $result;
    }

    public static function deleteEntityValues(PDO $pdo, string $entityType, int $entityId): void
    {
        $entityType = self::normalizeEntityType($entityType);
        if ($entityType === '' || $entityId <= 0) {
            return;
        }
        $stmt = $pdo->prepare('DELETE FROM custom_field_values WHERE entity_type = :entity_type AND entity_id = :entity_id');
        $stmt->execute([':entity_type' => $entityType, ':entity_id' => $entityId]);
    }

    public static function saveEntityValues(PDO $pdo, string $entityType, int $entityId, array $submitted): array
    {
        $entityType = self::normalizeEntityType($entityType);
        if ($entityType === '' || $entityId <= 0) {
            return ['ok' => false, 'error' => 'Entidad inválida para campos personalizados.'];
        }

        $definitions = self::getDefinitionsForEntity($pdo, $entityType, true);
        if ($definitions === []) {
            return ['ok' => true];
        }

        $defsByKey = [];
        foreach ($definitions as $def) {
            $key = (string) ($def['field_key'] ?? '');
            if ($key === '' || self::identityKind($def) !== '') {
                continue;
            }
            $defsByKey[$key] = $def;
        }

        $normalizedSubmitted = [];
        foreach ($submitted as $key => $value) {
            $key = strtolower(trim((string) $key));
            if ($key === '' || !isset($defsByKey[$key])) {
                continue;
            }
            $normalizedSubmitted[$key] = $value;
        }

        $existingValues = self::getEntityValues($pdo, $entityType, $entityId);

        foreach ($defsByKey as $key => $def) {
            if (!($def['is_required'] ?? false)) {
                continue;
            }

            $candidate = array_key_exists($key, $normalizedSubmitted) ? $normalizedSubmitted[$key] : ($existingValues[$key] ?? null);
            if (self::isEmptyValue($candidate)) {
                $label = trim((string) ($def['label'] ?? $key));
                return ['ok' => false, 'error' => 'El campo personalizado obligatorio "' . $label . '" está vacío.'];
            }
        }

        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $deleteStmt = $pdo->prepare('DELETE FROM custom_field_values WHERE field_id = :field_id AND entity_type = :entity_type AND entity_id = :entity_id');

        $upsertSql = 'INSERT INTO custom_field_values (field_id, entity_type, entity_id, value_text, value_number, value_date, value_datetime, value_json, created_at, updated_at)
            VALUES (:field_id, :entity_type, :entity_id, :value_text, :value_number, :value_date, :value_datetime, :value_json, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)';

        if ($driver === 'sqlite') {
            $upsertSql .= ' ON CONFLICT(field_id, entity_type, entity_id) DO UPDATE SET
                value_text = excluded.value_text,
                value_number = excluded.value_number,
                value_date = excluded.value_date,
                value_datetime = excluded.value_datetime,
                value_json = excluded.value_json,
                updated_at = CURRENT_TIMESTAMP';
        } else {
            $upsertSql .= ' ON DUPLICATE KEY UPDATE
                value_text = VALUES(value_text),
                value_number = VALUES(value_number),
                value_date = VALUES(value_date),
                value_datetime = VALUES(value_datetime),
                value_json = VALUES(value_json),
                updated_at = CURRENT_TIMESTAMP';
        }

        $upsertStmt = $pdo->prepare($upsertSql);

        /*
         * DOS PASADAS: SE VALIDA TODO ANTES DE ESCRIBIR NADA.
         *
         * Antes el bucle normalizaba y escribia en el mismo paso. Con reglas
         * declarativas eso dejaria escrituras a medias: los tres primeros campos
         * guardados y el cuarto rechazado, con el aviso de error delante de una
         * ficha ya modificada. La comprobacion de obligatoriedad de arriba ya
         * seguia este criterio -sale antes de tocar la tabla-; aqui se extiende
         * al resto.
         */
        $pending = [];
        foreach ($defsByKey as $key => $def) {
            if (!array_key_exists($key, $normalizedSubmitted)) {
                continue;
            }

            $normalized = self::normalizeForStorage($normalizedSubmitted[$key], (string) ($def['field_type'] ?? 'text'));
            if (($normalized['empty'] ?? true) !== true) {
                /*
                 * La validacion NO gobierna el vacio: eso es `is_required`. Un
                 * valor vacio borra su fila, como siempre, sin pasar por aqui;
                 * si no, una regla de longitud minima impediria BORRAR un dato.
                 */
                $ruleError = self::validateNormalizedValue($def, $normalized);
                if ($ruleError !== null) {
                    return ['ok' => false, 'error' => $ruleError];
                }
                if ((string) ($def['field_type'] ?? '') === 'file') {
                    $mediaId = (int) round((float) ($normalized['value_number'] ?? 0));
                    if (!self::mediaReferenceExists($pdo, $mediaId)) {
                        $label = trim((string) ($def['label'] ?? $key));
                        return [
                            'ok' => false,
                            'error' => 'El campo personalizado "' . $label . '" apunta a un archivo que no existe en Medios (referencia ' . $mediaId . ').',
                        ];
                    }
                }
            }

            $pending[$key] = ['def' => $def, 'normalized' => $normalized];
        }

        foreach ($pending as $entry) {
            $def = $entry['def'];
            $normalized = $entry['normalized'];

            if (($normalized['empty'] ?? true) === true) {
                $deleteStmt->execute([
                    ':field_id' => (int) ($def['id'] ?? 0),
                    ':entity_type' => $entityType,
                    ':entity_id' => $entityId,
                ]);
                continue;
            }

            $upsertStmt->execute([
                ':field_id' => (int) ($def['id'] ?? 0),
                ':entity_type' => $entityType,
                ':entity_id' => $entityId,
                ':value_text' => $normalized['value_text'],
                ':value_number' => $normalized['value_number'],
                ':value_date' => $normalized['value_date'],
                ':value_datetime' => $normalized['value_datetime'],
                ':value_json' => $normalized['value_json'],
            ]);
        }

        return ['ok' => true];
    }

    public static function getValuesMapForEntityIds(PDO $pdo, string $entityType, array $entityIds): array
    {
        $entityType = self::normalizeEntityType($entityType);
        if ($entityType === '') {
            return [];
        }

        $ids = array_values(array_unique(array_filter(array_map(static fn ($v): int => (int) $v, $entityIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = 'SELECT v.entity_id, d.field_key, d.field_type, v.value_text, v.value_number, v.value_date, v.value_datetime, v.value_json
                FROM custom_field_values v
                INNER JOIN custom_field_definitions d ON d.id = v.field_id
                WHERE v.entity_type = ? AND v.entity_id IN (' . $placeholders . ')';

        $stmt = $pdo->prepare($sql);
        $params = array_merge([$entityType], $ids);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $result = [];
        foreach ($rows as $row) {
            $entityId = (int) ($row['entity_id'] ?? 0);
            if ($entityId <= 0) {
                continue;
            }
            $key = strtolower(trim((string) ($row['field_key'] ?? '')));
            if ($key === '') {
                continue;
            }
            $type = self::normalizeFieldType((string) ($row['field_type'] ?? 'text'));
            $value = self::extractStoredValue($row, $type);
            if (!isset($result[$entityId])) {
                $result[$entityId] = [];
            }
            $result[$entityId][$key] = $value;
        }

        return $result;
    }

    /**
     * Acota un mapa de valores a lo que la superficie que lo recibe puede consumir.
     *
     * POR QUE EXISTE. `getValuesMapForEntityIds()` hace JOIN contra
     * `custom_field_definitions` SIN filtrar `is_active` y sin mirar
     * `identityKind()`: devuelve TODO valor que alguna vez se escribio. El listado
     * de clientes volcaba ese mapa entero en el HTML de cada fila
     * (`data-custom-fields`), y ahi habia dos clases de dato que ningun consumidor
     * pide:
     *
     *   1. Valores de definiciones DESACTIVADAS. El modal no tiene control que los
     *      lea -`applyCustomFields()` solo recorre los `custom_fields[...]` que
     *      existen en el formulario-, pero el panel de perfil SI los pintaba:
     *      `renderProfileCustomFields()` recorre `Object.entries()` del JSON y, al
     *      no encontrar la etiqueta, imprimia la clave cruda. Un campo retirado
     *      seguia a la vista.
     *   2. Valores de definiciones de IDENTIDAD heredadas -IBAN, nacionalidad, tipo
     *      de documento-. Son exactamente el dato que `modules/CORE_CAPABILITIES.md`
     *      promete por escrito mantener fuera de listados: *"datos financieros o
     *      identificativos sensibles deben permanecer ocultos de listados, busquedas
     *      y contexto IA salvo contrato de permisos especifico"*.
     *
     * ESTO NO ES UN PERMISO POR CAMPO, y no pretende serlo: ese contrato no existe
     * todavia y es otra fase. Es la regla mas simple que cierra el agujero sin
     * inventar nada: se vuelca lo que la superficie RINDE, y nada mas.
     *
     * @param array<int,array<string,mixed>> $valuesMap  entity_id => [field_key => valor]
     * @param array<int,array<string,mixed>> $definitions definiciones que la superficie rinde
     * @return array<int,array<string,mixed>>
     */
    public static function restrictValuesMapToRenderedDefinitions(array $valuesMap, array $definitions): array
    {
        $allowed = [];
        foreach ($definitions as $definition) {
            if (!is_array($definition)) {
                continue;
            }
            $key = strtolower(trim((string) ($definition['field_key'] ?? '')));
            if ($key === '' || empty($definition['is_active']) || self::identityKind($definition) !== '') {
                continue;
            }
            $allowed[$key] = true;
        }

        if ($allowed === []) {
            return [];
        }

        $restricted = [];
        foreach ($valuesMap as $entityId => $values) {
            if (!is_array($values)) {
                continue;
            }
            $kept = array_intersect_key($values, $allowed);
            if ($kept !== []) {
                $restricted[$entityId] = $kept;
            }
        }

        return $restricted;
    }

    public static function upsertDefinition(PDO $pdo, array $payload): array
    {
        $id = (int) ($payload['id'] ?? 0);
        $owner = strtolower(trim((string) ($payload['owner_module_slug'] ?? 'crm_core')));
        $entityType = self::normalizeEntityType((string) ($payload['entity_type'] ?? ''));
        $fieldKey = strtolower(trim((string) ($payload['field_key'] ?? '')));
        $label = trim((string) ($payload['label'] ?? ''));
        $fieldType = self::normalizeFieldType((string) ($payload['field_type'] ?? 'text'));
        $isRequired = (int) ($payload['is_required'] ?? 0) === 1 ? 1 : 0;
        $isActive = (int) ($payload['is_active'] ?? 1) === 1 ? 1 : 0;
        $sortOrder = (int) ($payload['sort_order'] ?? 100);
        $optionsRaw = trim((string) ($payload['options_json'] ?? ''));
        $settingsRaw = trim((string) ($payload['settings_json'] ?? ''));
        $sectionKeyRaw = trim((string) ($payload['section_key'] ?? ''));
        $validationRaw = trim((string) ($payload['validation_json'] ?? ''));

        if ($owner === '' || !preg_match('/^[a-z0-9_]+$/', $owner)) {
            return ['ok' => false, 'error' => 'owner_module_slug inválido.'];
        }
        if ($entityType === '') {
            return ['ok' => false, 'error' => 'entity_type inválido.'];
        }
        if ($fieldKey === '' || !preg_match('/^[a-z0-9_]+$/', $fieldKey)) {
            return ['ok' => false, 'error' => 'field_key inválido.'];
        }
        if ($label === '') {
            return ['ok' => false, 'error' => 'label obligatorio.'];
        }

        /*
         * EL DESCARTE DEJA DE SER SILENCIOSO.
         *
         * `saveEntityValues()` salta toda definicion cuya `identityKind()` no sea
         * vacia, y `identityKind()` clasifica POR SUBCADENA sobre clave Y etiqueta.
         * Consecuencia medida: un campo etiquetado "IBAN de la empresa" se pinta, se
         * rellena, sale el aviso de exito y el valor NO se escribe. Sin error y sin
         * log.
         *
         * El arreglo NO es levantar el descarte: tipo de documento, nacionalidad e
         * IBAN viven en columnas nativas de `clients`/`prospects` desde la migracion
         * 20260810_000142, y duplicarlos en EAV seria peor que perderlos. El arreglo
         * es que el sistema lo diga A TIEMPO -al crear o editar la definicion- en vez
         * de aceptarla y perder el dato al guardar.
         *
         * LA REGLA ES DIRECCIONAL, y por eso compara contra la fila almacenada: se
         * rechaza que una definicion PASE A SER identidad -alta nueva, o renombrado
         * de una vigente hacia la trampa-. Una fila que YA era identidad antes de
         * existir esta guarda se sigue pudiendo editar, desactivar, renombrar hacia
         * fuera y borrar; bloquearla dejaria a su administrador sin forma de sacarla.
         * Ese es tambien el motivo de que `saveEntityValues()` no cambie: su
         * tolerancia con las filas heredadas es el contrato que fija
         * `tests/custom_field_identity_contract_test.php`.
         */
        $identityKind = self::identityKind(['field_key' => $fieldKey, 'label' => $label]);
        if ($identityKind !== '' && self::storedIdentityKind($pdo, $id) === '') {
            return ['ok' => false, 'error' => self::identityRejectionMessage($identityKind, $fieldKey, $label)];
        }

        $optionsJson = self::normalizeJsonForStorage($optionsRaw);
        if ($optionsJson === '__INVALID__') {
            return ['ok' => false, 'error' => 'options_json no es JSON válido.'];
        }
        $settingsJson = self::normalizeJsonForStorage($settingsRaw);
        if ($settingsJson === '__INVALID__') {
            return ['ok' => false, 'error' => 'settings_json no es JSON válido.'];
        }

        /*
         * LA SECCION SE VALIDA COMO LA CLAVE, y por el mismo motivo: acaba en un
         * indice unico y en un identificador de DOM. Vacia significa `general`,
         * que es donde quedaron todas las definiciones que ya existian.
         */
        if ($sectionKeyRaw !== '' && !preg_match('/^[a-z0-9_]+$/', strtolower($sectionKeyRaw))) {
            return ['ok' => false, 'error' => 'section_key inválido: sólo minúsculas, dígitos y guion bajo.'];
        }
        $sectionKey = self::normalizeSectionKey($sectionKeyRaw);

        $validation = self::normalizeValidationForStorage($validationRaw, $fieldType);
        if (($validation['ok'] ?? false) !== true) {
            return ['ok' => false, 'error' => (string) ($validation['error'] ?? 'validation_json inválido.')];
        }
        $validationJson = $validation['json'];

        /*
         * LAS DOS COLUMNAS SE ESCRIBEN SI EXISTEN. En una base sin la migracion
         * 20260817_000204 -y en las pruebas que arman el esquema minimo a mano-
         * nombrarlas romperia el guardado entero; asi el alta sigue funcionando
         * exactamente como antes y lo unico que falta es lo que la migracion
         * todavia no ha traido.
         */
        /*
         * LA CLAVE REPETIDA SE DICE, NO SE ESTRELLA.
         *
         * `uq_custom_field_entity_key` ya impedia la segunda fila, pero lo hacia
         * lanzando una PDOException que la accion recoge con su `catch` general:
         * el usuario que reutiliza sin querer una clave existente leia
         * "No se pudieron guardar los campos personalizados", que no dice ni cual
         * es el problema ni como salir. Con el disenador delante el caso deja de
         * ser raro, porque invita a nombrar campos en lenguaje natural.
         *
         * Se comprueba tambien al EDITAR (`id > 0`): renombrar un campo hacia una
         * clave ocupada es el mismo choque por otro camino. El indice unico sigue
         * siendo la autoridad; esto solo le pone palabras.
         */
        $claveOcupada = $pdo->prepare(
            'SELECT id FROM custom_field_definitions WHERE entity_type = :entity_type AND field_key = :field_key LIMIT 1'
        );
        $claveOcupada->execute([':entity_type' => $entityType, ':field_key' => $fieldKey]);
        $claveOcupadaId = (int) ($claveOcupada->fetchColumn() ?: 0);
        if ($claveOcupadaId > 0 && $claveOcupadaId !== $id) {
            return [
                'ok' => false,
                'error' => 'Ya existe un campo con la clave `' . $fieldKey . '` en esta superficie. '
                    . 'La clave es única por entidad: renómbrala, o edita el campo que ya está.',
            ];
        }

        $definitionColumns = self::definitionColumns($pdo);
        $hasSectionColumn = isset($definitionColumns['section_key']);
        $hasValidationColumn = isset($definitionColumns['validation_json']);
        $hasUninstallMarkColumn = isset($definitionColumns['deactivated_by_uninstall']);

        $params = [
            ':owner_module_slug' => $owner,
            ':entity_type' => $entityType,
            ':field_key' => $fieldKey,
            ':label' => $label,
            ':field_type' => $fieldType,
            ':is_required' => $isRequired,
            ':options_json' => $optionsJson,
            ':settings_json' => $settingsJson,
            ':is_active' => $isActive,
            ':sort_order' => $sortOrder,
        ];
        if ($hasSectionColumn) {
            $params[':section_key'] = $sectionKey;
        }
        if ($hasValidationColumn) {
            $params[':validation_json'] = $validationJson;
        }
        if ($hasUninstallMarkColumn) {
            /*
             * CUALQUIER ESCRITURA MANUAL BORRA LA MARCA DE LA BAJA.
             *
             * La marca solo significa «esto lo apago una desinstalacion, y una
             * reinstalacion puede volver a encenderlo». En cuanto una persona
             * guarda el campo desde el disenador -lo encienda o lo apague-, la
             * decision pasa a ser suya y la reinstalacion ya no debe pisarla.
             * Un alta tambien entra aqui con 0, que es el valor de fabrica.
             */
            $params[':deactivated_by_uninstall'] = 0;
        }

        if ($id > 0) {
            $assignments = [];
            foreach (array_keys($params) as $placeholder) {
                $assignments[] = substr($placeholder, 1) . ' = ' . $placeholder;
            }
            $assignments[] = 'updated_at = CURRENT_TIMESTAMP';
            $stmt = $pdo->prepare('UPDATE custom_field_definitions SET ' . implode(', ', $assignments) . ' WHERE id = :id');
            $stmt->execute($params + [':id' => $id]);
            return ['ok' => true, 'id' => $id];
        }

        $columns = array_map(static fn (string $placeholder): string => substr($placeholder, 1), array_keys($params));
        $stmt = $pdo->prepare('INSERT INTO custom_field_definitions ('
            . implode(', ', $columns) . ', created_at, updated_at) VALUES ('
            . implode(', ', array_keys($params)) . ', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
        $stmt->execute($params);

        return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
    }

    public static function deleteDefinition(PDO $pdo, int $id): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'error' => 'ID inválido.'];
        }
        $stmt = $pdo->prepare('DELETE FROM custom_field_definitions WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return ['ok' => true];
    }

    /**
     * MUEVE UNA DEFINICION UN SITIO DENTRO DE SU SECCION.
     *
     * ---------------------------------------------------------------------
     * POR QUE ESTO NO SE PUEDE HACER ESCRIBIENDO UNA SOLA FILA
     * ---------------------------------------------------------------------
     * El orden de lectura es `ORDER BY sort_order ASC, id ASC`, y `sort_order`
     * vale 100 en TODA definicion creada con el formulario anterior -era el
     * valor por defecto del campo numerico-. Con empates, el desempate lo pone
     * el `id`, que no se puede elegir: no existe ningun numero que se pueda
     * escribir en la fila que se mueve y que la coloque entre sus dos vecinas.
     * Un boton de subir que solo escribiese su propia fila saltaria dos sitios
     * -o ninguno- en cuanto dos campos compartieran orden, que es el caso
     * NORMAL y no el raro.
     *
     * Asi que el movimiento RENUMERA la seccion entera a 10, 20, 30... en una
     * transaccion. Ademas de mover, deshace el empate para siempre: la segunda
     * vez que se pulsa ya no hay dos filas con el mismo numero.
     *
     * SOLO SE TOCA `sort_order`. Ni `is_active`, ni la marca de baja por
     * desinstalacion, ni la clave: reordenar no es una decision sobre el campo,
     * y `upsertDefinition()` ya limpia esa marca cuando la decision SI es del
     * usuario.
     *
     * @param string $direction `up` o `down`.
     * @return array{ok:bool,error?:string,id?:int}
     */
    public static function moveDefinition(PDO $pdo, int $id, string $direction, string $entityType): array
    {
        $direction = strtolower(trim($direction));
        if (!in_array($direction, ['up', 'down'], true)) {
            return ['ok' => false, 'error' => 'Dirección de reordenación no válida.'];
        }
        $entityType = self::normalizeEntityType($entityType);
        if ($id <= 0 || $entityType === '') {
            return ['ok' => false, 'error' => 'ID o entidad no válidos para reordenar.'];
        }

        $stmt = $pdo->prepare('SELECT * FROM custom_field_definitions WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || $row === []) {
            return ['ok' => false, 'error' => 'Ese campo ya no existe.'];
        }
        /*
         * LA ENTIDAD DEL POST TIENE QUE SER LA DE LA FILA. El guardia de
         * superficie del router y de la accion se aplica sobre `entity_type`
         * del POST; sin esta comprobacion, un POST fabricado podria reordenar
         * -y por tanto reescribir- filas de una superficie que el usuario no
         * gestiona, pasando el guardia con el `entity_type` que si gestiona.
         */
        if (self::normalizeEntityType((string) ($row['entity_type'] ?? '')) !== $entityType) {
            return ['ok' => false, 'error' => 'Ese campo no pertenece a la superficie indicada.'];
        }

        /*
         * EL GRUPO ES LA SECCION, porque la seccion es lo que la pantalla
         * pinta como lista. En una base sin la migracion 20260817_000204 no hay
         * columna de seccion y el grupo es la superficie entera, que es
         * exactamente lo que se veia antes de que existieran las secciones.
         */
        $hasSectionColumn = isset(self::definitionColumns($pdo)['section_key']);
        $sectionKey = $hasSectionColumn ? self::normalizeSectionKey((string) ($row['section_key'] ?? '')) : '';

        if ($hasSectionColumn) {
            $group = $pdo->prepare(
                'SELECT id FROM custom_field_definitions WHERE entity_type = :entity_type AND section_key = :section_key'
                . ' ORDER BY sort_order ASC, id ASC'
            );
            $group->execute([':entity_type' => $entityType, ':section_key' => $sectionKey]);
        } else {
            $group = $pdo->prepare(
                'SELECT id FROM custom_field_definitions WHERE entity_type = :entity_type ORDER BY sort_order ASC, id ASC'
            );
            $group->execute([':entity_type' => $entityType]);
        }
        $ids = array_map('intval', array_column($group->fetchAll(PDO::FETCH_ASSOC) ?: [], 'id'));

        $position = array_search($id, $ids, true);
        if ($position === false) {
            return ['ok' => false, 'error' => 'Ese campo ya no está en la lista.'];
        }
        $target = $direction === 'up' ? $position - 1 : $position + 1;
        if ($target < 0 || $target >= count($ids)) {
            // Ya estaba en el extremo: no es un error, no hay nada que mover.
            return ['ok' => true, 'id' => $id];
        }
        [$ids[$position], $ids[$target]] = [$ids[$target], $ids[$position]];

        $update = $pdo->prepare('UPDATE custom_field_definitions SET sort_order = :sort_order, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $inTransaction = $pdo->inTransaction();
        if (!$inTransaction) {
            $pdo->beginTransaction();
        }
        try {
            foreach ($ids as $index => $definitionId) {
                $update->execute([':sort_order' => ($index + 1) * 10, ':id' => $definitionId]);
            }
            if (!$inTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if (!$inTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return ['ok' => false, 'error' => 'No se pudo reordenar el campo.'];
        }

        return ['ok' => true, 'id' => $id];
    }

    /**
     * Removes all definitions and stored values that belong to one external module.
     *
     * The ownership boundary is deliberate: uninstalling one module must never
     * remove a field created by the CRM core or by another installed module.
     *
     * ES EL MODO DESTRUCTIVO, Y AHORA SOLO SE USA CUANDO SE PIDE. La baja que
     * conserva datos pasa por `deactivateDefinitionsOwnedByModule()`.
     */
    public static function deleteDefinitionsOwnedByModule(PDO $pdo, string $moduleSlug): array
    {
        $moduleSlug = strtolower(trim($moduleSlug));
        if ($moduleSlug === '' || !preg_match('/^[a-z0-9_]+$/', $moduleSlug)) {
            return ['ok' => false, 'error' => 'Slug de módulo inválido.'];
        }

        if (!self::customFieldsTableExists($pdo, 'custom_field_definitions')) {
            return ['ok' => true, 'definitions_deleted' => 0, 'values_deleted' => 0, 'sections_deleted' => 0];
        }

        $transactionStarted = false;
        try {
            $transactionStarted = !$pdo->inTransaction() && $pdo->beginTransaction();

            $columns = self::definitionColumns($pdo);
            $definitionsStmt = $pdo->prepare(
                'SELECT id' . (isset($columns['section_key']) ? ', entity_type, section_key' : '')
                . ' FROM custom_field_definitions WHERE owner_module_slug = :module_slug'
            );
            $definitionsStmt->execute([':module_slug' => $moduleSlug]);
            $definitionRows = $definitionsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $definitionIds = [];
            $seccionesAfectadas = [];
            foreach ($definitionRows as $row) {
                $id = (int) ($row['id'] ?? 0);
                if ($id > 0) {
                    $definitionIds[] = $id;
                }
                $entityType = strtolower(trim((string) ($row['entity_type'] ?? '')));
                $sectionKey = strtolower(trim((string) ($row['section_key'] ?? '')));
                if ($entityType !== '' && $sectionKey !== '') {
                    $seccionesAfectadas[$entityType . '::' . $sectionKey] = [$entityType, $sectionKey];
                }
            }

            /*
             * EL SONDEO DE VALORES, ESTRICTO.
             *
             * `customFieldsTableExists()` se traga cualquier error y devuelve
             * `false`, asi que un fallo transitorio de la conexion se leia como
             * «no hay tabla de valores» -y el borrado de DEFINICIONES, que iba
             * incondicional, se llevaba por delante las filas de las que colgaban
             * valores que nadie habia borrado: huerfanos irrecuperables, porque
             * `custom_field_values.field_id` apunta a un `id` que ya no existe.
             *
             * Aqui el sondeo NO se traga nada: si falla, la excepcion sube al
             * `catch` de abajo, la transaccion se revierte y no se borra ni una
             * definicion. El `false` legitimo -una instalacion sin la tabla de
             * valores- sigue funcionando igual que antes, porque entonces el
             * sondeo devuelve `false` SIN excepcion y no hay valores que perder.
             */
            $valuesDeleted = 0;
            if ($definitionIds !== [] && self::customFieldsTableExistsOrFail($pdo, 'custom_field_values')) {
                $placeholders = implode(',', array_fill(0, count($definitionIds), '?'));
                $deleteValues = $pdo->prepare(
                    'DELETE FROM custom_field_values WHERE field_id IN (' . $placeholders . ')'
                );
                $deleteValues->execute($definitionIds);
                $valuesDeleted = $deleteValues->rowCount();
            }

            $deleteDefinitions = $pdo->prepare(
                'DELETE FROM custom_field_definitions WHERE owner_module_slug = :module_slug'
            );
            $deleteDefinitions->execute([':module_slug' => $moduleSlug]);
            $definitionsDeleted = $deleteDefinitions->rowCount();

            $sectionsDeleted = self::purgarSeccionesSinCampos($pdo, $seccionesAfectadas);

            if ($transactionStarted && $pdo->inTransaction()) {
                $pdo->commit();
            }

            return [
                'ok' => true,
                'definitions_deleted' => $definitionsDeleted,
                'values_deleted' => $valuesDeleted,
                'sections_deleted' => $sectionsDeleted,
            ];
        } catch (\Throwable $e) {
            if ($transactionStarted && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[CustomFields] No se pudieron purgar los campos de `' . $moduleSlug . '`: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudieron limpiar los campos extensibles: ' . $e->getMessage()];
        }
    }

    /**
     * LA BAJA QUE CONSERVA DATOS: APAGA, NO BORRA.
     *
     * -----------------------------------------------------------------------
     * POR QUE APAGAR Y NO «DEJAR LOS CAMPOS COMO ESTAN»
     * -----------------------------------------------------------------------
     * Mover la llamada de borrado dentro del `if ($purgeData)` habria dejado los
     * campos ACTIVOS y sin modulo detras: se seguirian pintando en la ficha, se
     * seguirian pudiendo rellenar y nadie sabria de donde salen. Eso es un campo
     * zombi del core, no «conservar los datos».
     *
     * Apagar es la unica lectura en la que reinstalar RECUPERA lo que habia,
     * porque conserva el `id` de la definicion, que es de donde cuelga
     * `custom_field_values.field_id`. Ni un valor se toca.
     *
     * -----------------------------------------------------------------------
     * SOLO SE MARCA LO QUE ESTABA ENCENDIDO
     * -----------------------------------------------------------------------
     * El `WHERE ... AND is_active = 1` no es un ahorro: es LA distincion. Un
     * campo que el administrador ya habia apagado a mano se queda con
     * `deactivated_by_uninstall = 0`, asi que al reinstalar NO se reenciende.
     * Sin ese filtro, la reinstalacion reencenderia lo que una persona apago, y
     * eso es exactamente lo que la regla de la fase 4 impide.
     *
     * Las secciones NO se tocan: sus definiciones siguen existiendo y siguen
     * nombrandolas; al reinstalar vuelven a encenderse con su etiqueta intacta.
     *
     * @return array{ok:bool,error?:string,definitions_deactivated?:int}
     */
    public static function deactivateDefinitionsOwnedByModule(PDO $pdo, string $moduleSlug): array
    {
        $moduleSlug = strtolower(trim($moduleSlug));
        if ($moduleSlug === '' || !preg_match('/^[a-z0-9_]+$/', $moduleSlug)) {
            return ['ok' => false, 'error' => 'Slug de módulo inválido.'];
        }

        if (!self::customFieldsTableExists($pdo, 'custom_field_definitions')) {
            return ['ok' => true, 'definitions_deactivated' => 0];
        }

        $marca = isset(self::definitionColumns($pdo)['deactivated_by_uninstall']);

        try {
            $stmt = $pdo->prepare(
                'UPDATE custom_field_definitions SET is_active = 0'
                . ($marca ? ', deactivated_by_uninstall = 1' : '')
                . ', updated_at = CURRENT_TIMESTAMP'
                . ' WHERE owner_module_slug = :module_slug AND is_active = 1'
            );
            $stmt->execute([':module_slug' => $moduleSlug]);

            return ['ok' => true, 'definitions_deactivated' => $stmt->rowCount()];
        } catch (\Throwable $e) {
            error_log('[CustomFields] No se pudieron desactivar los campos de `' . $moduleSlug . '`: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudieron desactivar los campos extensibles: ' . $e->getMessage()];
        }
    }

    /**
     * LA REINSTALACION DEVUELVE LO QUE LA BAJA APAGO, Y SOLO ESO.
     *
     * La regla de la fase 4 -«el modulo crea, nunca actualiza», y sobre todo no
     * toca `is_active`- sigue en pie sin una sola excepcion: esto NO mira lo que
     * el manifiesto declara, mira la marca que puso la baja. Un campo apagado a
     * mano nunca la lleva, asi que nunca se reenciende por aqui.
     *
     * Sin la columna de la migracion 20260910_000205 no hace nada: una
     * instalacion antigua se comporta como antes -los campos se quedan apagados
     * y el administrador los enciende cuando quiera-, que es preferible a
     * reencender a ciegas todo lo del modulo.
     *
     * @param array<int,string> $moduleSlugs
     * @return array{ok:bool,error?:string,definitions_reactivated?:int}
     */
    public static function reactivateDefinitionsOwnedByModule(PDO $pdo, array $moduleSlugs): array
    {
        $slugs = [];
        foreach ($moduleSlugs as $slug) {
            $slug = strtolower(trim((string) $slug));
            if ($slug !== '' && preg_match('/^[a-z0-9_]+$/', $slug)) {
                $slugs[$slug] = $slug;
            }
        }
        if ($slugs === [] || !self::customFieldsTableExists($pdo, 'custom_field_definitions')) {
            return ['ok' => true, 'definitions_reactivated' => 0];
        }
        if (!isset(self::definitionColumns($pdo)['deactivated_by_uninstall'])) {
            return ['ok' => true, 'definitions_reactivated' => 0];
        }

        try {
            $placeholders = implode(',', array_fill(0, count($slugs), '?'));
            $stmt = $pdo->prepare(
                'UPDATE custom_field_definitions'
                . ' SET is_active = 1, deactivated_by_uninstall = 0, updated_at = CURRENT_TIMESTAMP'
                . ' WHERE deactivated_by_uninstall = 1 AND owner_module_slug IN (' . $placeholders . ')'
            );
            $stmt->execute(array_values($slugs));

            return ['ok' => true, 'definitions_reactivated' => $stmt->rowCount()];
        } catch (\Throwable $e) {
            error_log('[CustomFields] No se pudieron reactivar los campos desactivados por una baja: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudieron reactivar los campos extensibles.'];
        }
    }

    /**
     * SECCIONES QUE SE QUEDAN SIN NINGUN CAMPO TRAS UNA PURGA.
     *
     * -----------------------------------------------------------------------
     * LA INCOHERENCIA QUE CIERRA
     * -----------------------------------------------------------------------
     * `custom_field_sections` no la borraba NINGUNA rama, ni purgando. Una baja
     * con purga dejaba la etiqueta de una seccion cuyos campos ya no existen:
     * metadato apuntando a nada.
     *
     * -----------------------------------------------------------------------
     * PROPIEDAD DERIVADA, NO INVENTADA
     * -----------------------------------------------------------------------
     * La tabla NO tiene `owner_module_slug`, asi que no se puede preguntar «que
     * secciones son de este modulo» sin inventarselo. Lo que si se puede saber
     * con certeza es cual nombraban las definiciones que se acaban de borrar, y
     * cual de esas no la nombra ya ninguna definicion superviviente. Solo esas
     * se retiran. Una seccion vacia que el administrador creo a mano y que
     * ninguna definicion del modulo nombraba NO entra en el conjunto.
     *
     * Y es seguro por construccion: la propia cabecera de `deleteSection()` lo
     * dice -borrar metadato nunca puede perder un campo-. Aqui, ademas, no queda
     * campo que perder.
     *
     * El modo que CONSERVA datos no llama a esto: alli las definiciones siguen
     * existiendo, apagadas, y siguen nombrando su seccion.
     *
     * @param array<string,array{0:string,1:string}> $candidatas entity_type + section_key
     */
    private static function purgarSeccionesSinCampos(PDO $pdo, array $candidatas): int
    {
        if ($candidatas === [] || !self::customFieldsTableExists($pdo, 'custom_field_sections')) {
            return 0;
        }
        if (!isset(self::definitionColumns($pdo)['section_key'])) {
            return 0;
        }

        $sobreviven = $pdo->prepare(
            'SELECT 1 FROM custom_field_definitions'
            . ' WHERE entity_type = :entity_type AND section_key = :section_key LIMIT 1'
        );
        $borrar = $pdo->prepare(
            'DELETE FROM custom_field_sections WHERE entity_type = :entity_type AND section_key = :section_key'
        );

        $borradas = 0;
        foreach ($candidatas as [$entityType, $sectionKey]) {
            $sobreviven->execute([':entity_type' => $entityType, ':section_key' => $sectionKey]);
            if ($sobreviven->fetchColumn() !== false) {
                continue;
            }
            $borrar->execute([':entity_type' => $entityType, ':section_key' => $sectionKey]);
            $borradas += $borrar->rowCount();
        }

        return $borradas;
    }

    private static function customFieldsTableExists(PDO $pdo, string $table): bool
    {
        try {
            return self::customFieldsTableExistsOrFail($pdo, $table);
        } catch (\Throwable $e) {
            // Un sondeo que FALLA no es una tabla que FALTA, y las dos respuestas
            // salen por el mismo `bool`. Quien solo necesita decidir si pinta o no
            // pinta puede vivir con el `false`; lo que no puede es que sea mudo.
            error_log('[CustomFields] No se pudo comprobar la tabla `' . $table . '` (se asume ausente): ' . $e->getMessage());
            return false;
        }
    }

    /**
     * El mismo sondeo SIN red. Lo usa el camino destructivo, donde confundir
     * «no hay tabla» con «no se pudo preguntar» deja huerfanos irrecuperables.
     */
    private static function customFieldsTableExistsOrFail(PDO $pdo, string $table): bool
    {
        if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1");
            $stmt->execute([':table' => $table]);
            return (bool) $stmt->fetchColumn();
        }

        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table'
        );
        $stmt->execute([':table' => $table]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /* =====================================================================
     * SECCIONES
     * =====================================================================
     *
     * DECISION: COLUMNA **Y** TABLA, no una de las dos.
     *
     * Medido en los modulos que ya se pagaron secciones, y son TRES, no uno:
     *
     *   colaboradores        `col_profile_sections` (slug, nombre, icono, orden,
     *                        visible) + `col_custom_fields.seccion`
     *   docuinmo             `mod_docuinmo_sections` (slug, label, icon, orden,
     *                        visible, is_system) + `..._custom_fields.seccion`
     *   gestion_documental   `mod_gestdoc_sections` (identica) +
     *                        `..._custom_fields.seccion`
     *
     * Los tres pagan LAS DOS PIEZAS. Ninguno usa una columna suelta: la columna
     * lleva el SLUG en la definicion -para saber a que seccion pertenece un campo
     * sin una sola consulta mas- y la tabla lleva ETIQUETA Y ORDEN, que es lo que
     * un slug no puede dar: renombrar "Datos" a "Ficha", reordenar las pestanas o
     * traducirlas sin un UPDATE sobre cada definicion.
     *
     * Aqui la tabla es METADATO OPCIONAL, y eso es lo que la hace barata: una
     * seccion EXISTE porque una definicion la nombra. Sin fila en
     * `custom_field_sections` la seccion se pinta igual, con la etiqueta derivada
     * de su clave. Consecuencia directa: la migracion no siembra nada, y una base
     * recien migrada rinde exactamente lo que rendia antes.
     */

    /**
     * Clave de seccion normalizada. Vacia o invalida cae en `general`, que es
     * donde la migracion dejo todo lo que ya existia.
     */
    public static function normalizeSectionKey(string $sectionKey): string
    {
        $sectionKey = strtolower(trim($sectionKey));
        if ($sectionKey === '' || !preg_match('/^[a-z0-9_]+$/', $sectionKey)) {
            return self::DEFAULT_SECTION_KEY;
        }

        return $sectionKey;
    }

    /**
     * Etiqueta de una seccion sin fila declarada: la clave hecha legible.
     *
     * No inventa nombres bonitos ni traduce: convierte `datos_fiscales` en
     * `Datos fiscales`, que es verdad sin abrir un segundo catalogo de nombres
     * -el mismo criterio con el que la zona ensena la columna cruda de un campo
     * fijo en vez de fabricarle una etiqueta-.
     */
    public static function sectionFallbackLabel(string $sectionKey): string
    {
        $sectionKey = self::normalizeSectionKey($sectionKey);
        if ($sectionKey === self::DEFAULT_SECTION_KEY) {
            return self::DEFAULT_SECTION_LABEL;
        }

        return ucfirst(str_replace('_', ' ', $sectionKey));
    }

    /**
     * Secciones DECLARADAS de una superficie.
     *
     * Devuelve [] cuando la tabla todavia no existe -base sin la migracion
     * 20260817_000204-, que es el mismo estado que "ninguna declarada": la zona
     * sigue pintando con etiquetas derivadas.
     *
     * @return array<string,array<string,mixed>> section_key => fila
     */
    public static function getSections(PDO $pdo, string $entityType): array
    {
        $entityType = self::normalizeEntityType($entityType);
        if ($entityType === '' || !self::customFieldsTableExists($pdo, 'custom_field_sections')) {
            return [];
        }

        try {
            $stmt = $pdo->prepare('SELECT * FROM custom_field_sections WHERE entity_type = :entity_type ORDER BY sort_order ASC, id ASC');
            $stmt->execute([':entity_type' => $entityType]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }

        $sections = [];
        foreach ($rows as $row) {
            $key = self::normalizeSectionKey((string) ($row['section_key'] ?? ''));
            $sections[$key] = [
                'id' => (int) ($row['id'] ?? 0),
                'entity_type' => $entityType,
                'section_key' => $key,
                'label' => trim((string) ($row['label'] ?? '')) !== '' ? trim((string) $row['label']) : self::sectionFallbackLabel($key),
                'sort_order' => (int) ($row['sort_order'] ?? 100),
                'declared' => true,
            ];
        }

        return $sections;
    }

    /**
     * Junta definiciones y secciones en la lista ordenada que se pinta. Funcion
     * PURA: no consulta nada, asi que agrupar no cuesta ninguna consulta extra en
     * las vistas que ya leyeron sus definiciones.
     *
     * ORDEN, Y POR QUE ESE. Una seccion sin fila declarada se ordena al final
     * (1000) EXCEPTO `general`, que va la primera (-1). Ese detalle es lo que hace
     * que una base recien migrada rinda sus campos EN EL MISMO ORDEN que antes:
     * todas las definiciones que ya existian estan en `general`, asi que sin
     * ninguna seccion declarada la lista sale identica a la de hoy.
     *
     * @param array<int,array<string,mixed>> $definitions salida de `getDefinitions()`
     * @param array<string,array<string,mixed>> $sections salida de `getSections()`
     * @return array<int,array<string,mixed>>
     */
    public static function groupBySection(array $definitions, array $sections, bool $includeEmpty = false): array
    {
        $buckets = [];

        if ($includeEmpty) {
            foreach ($sections as $key => $section) {
                $buckets[$key] = ['section' => $section, 'definitions' => []];
            }
        }

        foreach ($definitions as $definition) {
            if (!is_array($definition)) {
                continue;
            }
            $key = self::normalizeSectionKey((string) ($definition['section_key'] ?? ''));
            if (!isset($buckets[$key])) {
                $buckets[$key] = [
                    'section' => $sections[$key] ?? [
                        'section_key' => $key,
                        'label' => self::sectionFallbackLabel($key),
                        'sort_order' => $key === self::DEFAULT_SECTION_KEY ? -1 : 1000,
                        'declared' => false,
                    ],
                    'definitions' => [],
                ];
            }
            $buckets[$key]['definitions'][] = $definition;
        }

        $grouped = array_values(array_map(static function (array $bucket): array {
            $section = $bucket['section'];
            return [
                'section_key' => (string) $section['section_key'],
                'label' => (string) $section['label'],
                'sort_order' => (int) $section['sort_order'],
                'declared' => (bool) ($section['declared'] ?? false),
                'definitions' => $bucket['definitions'],
            ];
        }, $buckets));

        usort($grouped, static function (array $a, array $b): int {
            return [$a['sort_order'], $a['section_key']] <=> [$b['sort_order'], $b['section_key']];
        });

        return $grouped;
    }

    /**
     * `getDefinitions()` + `getSections()` + agrupacion: DOS consultas, no una por
     * seccion. Es el atajo para las vistas que solo quieren pintar por pestanas.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function getSectionedDefinitions(PDO $pdo, string $entityType, bool $onlyActive = true, bool $includeEmpty = false): array
    {
        return self::groupBySection(
            self::getDefinitions($pdo, $entityType, $onlyActive),
            self::getSections($pdo, $entityType),
            $includeEmpty
        );
    }

    /**
     * Da de alta o edita la ETIQUETA Y EL ORDEN de una seccion, que es TODO lo
     * que la tabla guarda. Nunca mueve campos: la pertenencia vive en
     * `custom_field_definitions.section_key`, y apagar un campo es
     * `is_active` de la definicion, no de la seccion.
     */
    public static function upsertSection(PDO $pdo, array $payload): array
    {
        $entityType = self::normalizeEntityType((string) ($payload['entity_type'] ?? ''));
        if ($entityType === '') {
            return ['ok' => false, 'error' => 'entity_type inválido.'];
        }
        $sectionKeyRaw = strtolower(trim((string) ($payload['section_key'] ?? '')));
        if ($sectionKeyRaw === '' || !preg_match('/^[a-z0-9_]+$/', $sectionKeyRaw)) {
            return ['ok' => false, 'error' => 'section_key inválido: sólo minúsculas, dígitos y guion bajo.'];
        }
        $label = trim((string) ($payload['label'] ?? ''));
        if ($label === '') {
            return ['ok' => false, 'error' => 'La sección necesita una etiqueta.'];
        }
        $sortOrder = (int) ($payload['sort_order'] ?? 100);

        if (!self::customFieldsTableExists($pdo, 'custom_field_sections')) {
            return ['ok' => false, 'error' => 'Falta la migración 20260817_000204: todavía no existe la tabla de secciones.'];
        }

        try {
            $stmt = $pdo->prepare('SELECT id FROM custom_field_sections WHERE entity_type = :entity_type AND section_key = :section_key LIMIT 1');
            $stmt->execute([':entity_type' => $entityType, ':section_key' => $sectionKeyRaw]);
            $existingId = (int) ($stmt->fetchColumn() ?: 0);

            if ($existingId > 0) {
                $update = $pdo->prepare('UPDATE custom_field_sections
                    SET label = :label, sort_order = :sort_order, updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id');
                $update->execute([
                    ':label' => $label,
                    ':sort_order' => $sortOrder,
                    ':id' => $existingId,
                ]);

                return ['ok' => true, 'id' => $existingId];
            }

            $insert = $pdo->prepare('INSERT INTO custom_field_sections
                (entity_type, section_key, label, sort_order, created_at, updated_at)
                VALUES (:entity_type, :section_key, :label, :sort_order, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
            $insert->execute([
                ':entity_type' => $entityType,
                ':section_key' => $sectionKeyRaw,
                ':label' => $label,
                ':sort_order' => $sortOrder,
            ]);

            return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'No se pudo guardar la sección.'];
        }
    }

    /**
     * Retira la ETIQUETA de una seccion. Los campos que la nombran NO se tocan y
     * NO se quedan huerfanos: siguen en su `section_key` y pasan a pintarse con
     * la etiqueta derivada. Borrar metadato nunca puede perder un campo.
     */
    public static function deleteSection(PDO $pdo, string $entityType, string $sectionKey): array
    {
        $entityType = self::normalizeEntityType($entityType);
        $sectionKey = strtolower(trim($sectionKey));
        if ($entityType === '' || $sectionKey === '' || !preg_match('/^[a-z0-9_]+$/', $sectionKey)) {
            return ['ok' => false, 'error' => 'Sección inválida.'];
        }
        if (!self::customFieldsTableExists($pdo, 'custom_field_sections')) {
            return ['ok' => true, 'deleted' => 0];
        }

        try {
            $stmt = $pdo->prepare('DELETE FROM custom_field_sections WHERE entity_type = :entity_type AND section_key = :section_key');
            $stmt->execute([':entity_type' => $entityType, ':section_key' => $sectionKey]);

            return ['ok' => true, 'deleted' => $stmt->rowCount()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'No se pudo retirar la sección.'];
        }
    }

    /* =====================================================================
     * VALIDACION DECLARATIVA
     * ===================================================================== */

    /**
     * Reglas que admite un tipo. Lista vacia = ese tipo no admite ninguna.
     *
     * @return string[]
     */
    public static function validationRulesForType(string $fieldType): array
    {
        $fieldType = self::normalizeFieldType($fieldType);
        if (in_array($fieldType, self::TEXT_FAMILY_TYPES, true)) {
            return self::VALIDATION_RULES_BY_FAMILY['text'];
        }
        if (in_array($fieldType, self::NUMBER_FAMILY_TYPES, true)) {
            return self::VALIDATION_RULES_BY_FAMILY['number'];
        }

        return [];
    }

    /**
     * Normaliza `validation_json` contra el tipo, y RECHAZA lo que no aplica.
     *
     * @return array{ok:bool,json?:?string,rules?:array<string,mixed>,error?:string}
     */
    public static function normalizeValidationForStorage(string $raw, string $fieldType): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return ['ok' => true, 'json' => null, 'rules' => []];
        }

        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return ['ok' => false, 'error' => 'validation_json no es JSON válido: se espera un objeto como {"max_length":40}.'];
        }
        if ($decoded === []) {
            return ['ok' => true, 'json' => null, 'rules' => []];
        }

        $allowed = self::validationRulesForType($fieldType);
        $fieldType = self::normalizeFieldType($fieldType);
        if ($allowed === []) {
            return [
                'ok' => false,
                'error' => 'El tipo `' . $fieldType . '` no admite reglas de validación. Las admiten '
                    . implode(', ', self::TEXT_FAMILY_TYPES) . ' (min_length, max_length, pattern) y '
                    . implode(', ', self::NUMBER_FAMILY_TYPES) . ' (min, max).',
            ];
        }

        $rules = [];
        foreach ($decoded as $rule => $value) {
            $rule = strtolower(trim((string) $rule));
            if (!in_array($rule, $allowed, true)) {
                return [
                    'ok' => false,
                    'error' => 'Regla `' . $rule . '` no aplicable al tipo `' . $fieldType . '`. Admite: ' . implode(', ', $allowed) . '.',
                ];
            }

            if ($rule === 'min_length' || $rule === 'max_length') {
                if (!is_numeric($value) || (int) $value < 0) {
                    return ['ok' => false, 'error' => 'La regla `' . $rule . '` necesita un entero mayor o igual que cero.'];
                }
                $rules[$rule] = (int) $value;
                continue;
            }

            if ($rule === 'min' || $rule === 'max') {
                if (!is_numeric($value)) {
                    return ['ok' => false, 'error' => 'La regla `' . $rule . '` necesita un número.'];
                }
                $rules[$rule] = (float) $value;
                continue;
            }

            // `pattern`: se guarda SIN delimitadores y se ancla al usarla, para que
            // quien la escribe no pueda cambiar el modo de la expresion desde el
            // dato. Se compila aqui para que un patron roto se rechace al crear la
            // definicion y no al guardar la ficha de un cliente.
            $pattern = trim((string) $value);
            if ($pattern === '') {
                return ['ok' => false, 'error' => 'La regla `pattern` no puede estar vacía.'];
            }
            if (@preg_match(self::compilePattern($pattern), '') === false) {
                return ['ok' => false, 'error' => 'La regla `pattern` no es una expresión regular válida.'];
            }
            $rules['pattern'] = $pattern;
        }

        if (isset($rules['min_length'], $rules['max_length']) && $rules['max_length'] < $rules['min_length']) {
            return ['ok' => false, 'error' => '`max_length` no puede ser menor que `min_length`.'];
        }
        if (isset($rules['min'], $rules['max']) && $rules['max'] < $rules['min']) {
            return ['ok' => false, 'error' => '`max` no puede ser menor que `min`.'];
        }

        return [
            'ok' => true,
            'json' => json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rules' => $rules,
        ];
    }

    /** Ancla y compila un patron guardado. Un solo sitio, para no anclarlo de dos formas. */
    private static function compilePattern(string $pattern): string
    {
        return '#^(?:' . str_replace('#', '\\#', $pattern) . ')$#u';
    }

    /**
     * Aplica las reglas al valor YA NORMALIZADO -no a lo que llego del navegador-.
     *
     * Se mira `value_text` o `value_number` segun la familia, que es exactamente
     * la columna que `normalizeForStorage()` acaba de elegir: asi la validacion no
     * puede contradecir la normalizacion, que es la trampa que tendria mirar el
     * dato crudo.
     *
     * @return string|null mensaje de error, o null si pasa
     */
    private static function validateNormalizedValue(array $definition, array $normalized): ?string
    {
        $rules = is_array($definition['validation'] ?? null) ? $definition['validation'] : [];
        if ($rules === []) {
            return null;
        }

        $fieldType = self::normalizeFieldType((string) ($definition['field_type'] ?? 'text'));
        $label = trim((string) ($definition['label'] ?? ($definition['field_key'] ?? '')));

        if (in_array($fieldType, self::TEXT_FAMILY_TYPES, true)) {
            $text = (string) ($normalized['value_text'] ?? '');
            $length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
            if (isset($rules['min_length']) && $length < (int) $rules['min_length']) {
                return 'El campo personalizado "' . $label . '" necesita al menos ' . (int) $rules['min_length'] . ' caracteres.';
            }
            if (isset($rules['max_length']) && $length > (int) $rules['max_length']) {
                return 'El campo personalizado "' . $label . '" admite como mucho ' . (int) $rules['max_length'] . ' caracteres.';
            }
            if (isset($rules['pattern']) && trim((string) $rules['pattern']) !== '') {
                $match = @preg_match(self::compilePattern((string) $rules['pattern']), $text);
                if ($match !== 1) {
                    return 'El campo personalizado "' . $label . '" no tiene el formato esperado.';
                }
            }

            return null;
        }

        if (in_array($fieldType, self::NUMBER_FAMILY_TYPES, true)) {
            $number = (float) ($normalized['value_number'] ?? 0);
            if (isset($rules['min']) && $number < (float) $rules['min']) {
                return 'El campo personalizado "' . $label . '" no puede ser menor que ' . self::formatBound((float) $rules['min']) . '.';
            }
            if (isset($rules['max']) && $number > (float) $rules['max']) {
                return 'El campo personalizado "' . $label . '" no puede ser mayor que ' . self::formatBound((float) $rules['max']) . '.';
            }
        }

        return null;
    }

    /** Cota legible: sin decimales cuando es entera, para que el mensaje no diga "18.0". */
    private static function formatBound(float $bound): string
    {
        return $bound == (int) $bound ? (string) (int) $bound : (string) $bound;
    }

    /**
     * Atributos HTML que reproducen las reglas EN EL NAVEGADOR.
     *
     * El servidor sigue siendo la autoridad -`validateNormalizedValue()` corre
     * igual-, pero sin esto el usuario descubriria la regla despues de pulsar
     * guardar y perderia el contexto de lo que estaba escribiendo.
     *
     * @return array<string,string>
     */
    public static function validationHtmlAttributes(array $definition): array
    {
        $rules = is_array($definition['validation'] ?? null) ? $definition['validation'] : [];
        if ($rules === []) {
            return [];
        }
        $fieldType = self::normalizeFieldType((string) ($definition['field_type'] ?? 'text'));
        $attributes = [];

        if (in_array($fieldType, self::TEXT_FAMILY_TYPES, true)) {
            if (isset($rules['min_length'])) {
                $attributes['minlength'] = (string) (int) $rules['min_length'];
            }
            if (isset($rules['max_length'])) {
                $attributes['maxlength'] = (string) (int) $rules['max_length'];
            }
            if (isset($rules['pattern']) && trim((string) $rules['pattern']) !== '') {
                $attributes['pattern'] = (string) $rules['pattern'];
            }

            return $attributes;
        }

        if (in_array($fieldType, self::NUMBER_FAMILY_TYPES, true)) {
            if (isset($rules['min'])) {
                $attributes['min'] = self::formatBound((float) $rules['min']);
            }
            if (isset($rules['max'])) {
                $attributes['max'] = self::formatBound((float) $rules['max']);
            }
        }

        return $attributes;
    }

    /* =====================================================================
     * FASE 4 · LAS CLAVES `custom_fields` Y `custom_field_sections`
     *          DEL MANIFIESTO DE UN MODULO
     * ================================================================== */

    /**
     * Los tipos que el almacen sabe guardar. UN SOLO DUEÑO.
     *
     * `normalizeFieldType()` degrada a `text` cualquier tipo que no conozca, y
     * eso es exactamente lo que un manifiesto NO puede permitirse: los cinco
     * vocabularios de tipo que conviven en este CRM comparten solo cinco
     * nombres, asi que un modulo que escriba `checkbox` -el nombre que usan
     * proveedores, colaboradores, gestion_documental y docuinmo para lo que el
     * core llama `bool`- se encontraria con un campo de texto y ni un aviso.
     * `normalizeManifestDefinitions()` compara contra esta lista y RECHAZA.
     *
     * @return array<int,string>
     */
    public static function supportedTypes(): array
    {
        return self::SUPPORTED_TYPES;
    }

    /**
     * Normaliza `custom_field_sections[]` de un manifiesto.
     *
     * POR QUE ESTA CLAVE EXISTE, Y NO ES SIMETRIA. Medidos los nueve modulos
     * que hoy se pagan su propio sistema de campos, CINCO de ellos -proveedores,
     * colaboradores, sistema_seguimientos, gestion_documental y docuinmo- no
     * traen NI UNA definicion sembrada: sus campos los crea el administrador en
     * caliente. Lo que si traen sembrado, los cinco, son sus SECCIONES
     * (`prov_profile_sections`, `col_profile_sections`, `mod_gestdoc_sections`,
     * `mod_docuinmo_sections`). Una clave que solo supiera declarar campos les
     * serviria de nada.
     *
     * La seccion se declara AQUI y solo aqui; `custom_fields[].section_key` la
     * NOMBRA. Un campo puede nombrar una seccion no declarada -se pinta con la
     * etiqueta derivada de la clave, que es el contrato que fijo la fase 1-, de
     * modo que la etiqueta tiene un unico dueño.
     *
     * @param mixed $raw valor crudo de `$manifest['custom_field_sections']`
     * @param array<int,string> $allowedEntityTypes ver
     *        `CustomFieldSurfaceRegistry::manifestEntityTypeWhitelist()`
     * @return array{sections:array<int,array<string,mixed>>,errors:array<int,string>}
     */
    public static function normalizeManifestSections(mixed $raw, string $ownerModuleSlug, array $allowedEntityTypes): array
    {
        $ownerModuleSlug = strtolower(trim($ownerModuleSlug));
        if (!is_array($raw) || !array_is_list($raw)) {
            return ['sections' => [], 'errors' => ['`custom_field_sections` debe ser una lista de objetos.']];
        }
        if ($raw === []) {
            return ['sections' => [], 'errors' => ['`custom_field_sections` esta declarada pero vacia: no aporta ninguna seccion.']];
        }

        $sections = [];
        $errors = [];
        $seen = [];
        foreach ($raw as $index => $entry) {
            if (!is_array($entry)) {
                $errors[] = "custom_field_sections[{$index}] debe ser un objeto.";
                continue;
            }

            $entityType = self::normalizeEntityType((string) ($entry['entity_type'] ?? ''));
            if ($entityType === '') {
                $errors[] = "custom_field_sections[{$index}] `entity_type` invalido: solo [a-z0-9_].";
            } elseif (!in_array($entityType, $allowedEntityTypes, true)) {
                $errors[] = "custom_field_sections[{$index}] `entity_type` `{$entityType}` no es una superficie que este modulo pueda gobernar."
                    . ' Declara la superficie en `custom_field_surfaces[]` o usa una del core (' . implode(', ', $allowedEntityTypes) . ').';
            }

            $sectionKeyRaw = strtolower(trim((string) ($entry['section_key'] ?? '')));
            if ($sectionKeyRaw === '' || !preg_match('/^[a-z0-9_]+$/', $sectionKeyRaw)) {
                $errors[] = "custom_field_sections[{$index}] `section_key` invalido (`{$sectionKeyRaw}`): solo [a-z0-9_].";
            }

            $label = trim((string) ($entry['label'] ?? ''));
            if ($label === '') {
                $errors[] = "custom_field_sections[{$index}] `label` es obligatorio: sin el la seccion no aporta nada"
                    . ' que la etiqueta derivada de la clave no diera ya.';
            }

            if ($entityType === '' || $sectionKeyRaw === '' || $label === '') {
                continue;
            }

            $duplicateKey = $entityType . '::' . $sectionKeyRaw;
            if (isset($seen[$duplicateKey])) {
                $errors[] = "custom_field_sections[{$index}] repite la seccion `{$sectionKeyRaw}` de `{$entityType}`.";
                continue;
            }
            $seen[$duplicateKey] = true;

            $sections[] = [
                'entity_type' => $entityType,
                'section_key' => $sectionKeyRaw,
                'label' => $label,
                'sort_order' => (int) ($entry['order'] ?? 100),
                'owner_module_slug' => $ownerModuleSlug,
            ];
        }

        return ['sections' => $sections, 'errors' => $errors];
    }

    /**
     * Normaliza `custom_fields[]` de un manifiesto a cargas de `upsertDefinition()`.
     *
     * ---------------------------------------------------------------------
     * TODO O NADA, Y NO EN SILENCIO
     * ---------------------------------------------------------------------
     * El resto del cargador de manifiestos descarta CALLANDO -una vista sin
     * `permissions` desaparece y se lleva el modulo entero por delante-. Esta
     * clave hereda el criterio de `custom_field_surfaces`: cada rechazo vuelve
     * con su motivo para que el cargador lo escriba en el log y el validador lo
     * pinte en rojo.
     *
     * Y va un paso mas alla: si UNA entrada falla, NO SE APLICA NINGUNA. Media
     * declaracion de campos es peor que ninguna -un formulario al que le faltan
     * tres de cinco campos parece completo y no lo esta, y los tres que faltan
     * aparecerian de golpe el dia que alguien corrija el manifiesto-. Las
     * superficies si son independientes entre si, y por eso alli el descarte es
     * por entrada.
     *
     * ---------------------------------------------------------------------
     * LO QUE AQUI NO SE COMPRUEBA
     * ---------------------------------------------------------------------
     * La identidad (`identityKind()`) y el choque de propietario NO se miran
     * aqui: la primera la decide `upsertDefinition()` contra la fila almacenada
     * -la regla es direccional- y el segundo necesita la base. Este normalizador
     * es PURO a proposito, para que el validador de manifiestos pueda correr sin
     * conexion y aplique el mismo criterio que el cargador.
     *
     * @param mixed $raw valor crudo de `$manifest['custom_fields']`
     * @param array<int,string> $allowedEntityTypes ver
     *        `CustomFieldSurfaceRegistry::manifestEntityTypeWhitelist()`
     * @return array{definitions:array<int,array<string,mixed>>,errors:array<int,string>}
     */
    public static function normalizeManifestDefinitions(mixed $raw, string $ownerModuleSlug, array $allowedEntityTypes): array
    {
        $ownerModuleSlug = strtolower(trim($ownerModuleSlug));
        if ($ownerModuleSlug === '' || !preg_match('/^[a-z0-9_]+$/', $ownerModuleSlug)) {
            return ['definitions' => [], 'errors' => ['`custom_fields` necesita un slug de modulo valido como propietario.']];
        }
        if (!is_array($raw) || !array_is_list($raw)) {
            return ['definitions' => [], 'errors' => ['`custom_fields` debe ser una lista de objetos.']];
        }
        if ($raw === []) {
            return ['definitions' => [], 'errors' => ['`custom_fields` esta declarada pero vacia: no aporta ninguna definicion.']];
        }

        $definitions = [];
        $errors = [];
        $seen = [];
        foreach ($raw as $index => $entry) {
            if (!is_array($entry)) {
                $errors[] = "custom_fields[{$index}] debe ser un objeto.";
                continue;
            }
            $result = self::normalizeManifestDefinition($entry, $ownerModuleSlug, $allowedEntityTypes);
            foreach ($result['errors'] as $error) {
                $errors[] = "custom_fields[{$index}] {$error}";
            }
            if ($result['definition'] === null) {
                continue;
            }
            $definition = $result['definition'];
            $duplicateKey = $definition['entity_type'] . '::' . $definition['field_key'];
            if (isset($seen[$duplicateKey])) {
                $errors[] = "custom_fields[{$index}] repite `{$definition['field_key']}` en `{$definition['entity_type']}`;"
                    . ' la clave unica (entity_type, field_key) solo admite una.';
                continue;
            }
            $seen[$duplicateKey] = true;
            $definitions[] = $definition;
        }

        // Todo o nada: media declaracion no se aplica.
        if ($errors !== []) {
            return ['definitions' => [], 'errors' => $errors];
        }

        return ['definitions' => $definitions, 'errors' => []];
    }

    /**
     * Una entrada de `custom_fields[]`, con su motivo de rechazo si no vale.
     *
     * @param array<string,mixed> $entry
     * @param array<int,string> $allowedEntityTypes
     * @return array{definition:?array<string,mixed>,errors:array<int,string>}
     */
    private static function normalizeManifestDefinition(array $entry, string $ownerModuleSlug, array $allowedEntityTypes): array
    {
        $errors = [];

        $entityType = self::normalizeEntityType((string) ($entry['entity_type'] ?? ''));
        if ($entityType === '') {
            $errors[] = '`entity_type` invalido: solo [a-z0-9_].';
        } elseif (!in_array($entityType, $allowedEntityTypes, true)) {
            $errors[] = "`entity_type` `{$entityType}` no es una superficie que este modulo pueda gobernar."
                . ' Declara la superficie en `custom_field_surfaces[]` o usa una del core ('
                . implode(', ', $allowedEntityTypes) . ').';
        }

        $fieldKey = strtolower(trim((string) ($entry['field_key'] ?? '')));
        if ($fieldKey === '' || !preg_match('/^[a-z0-9_]+$/', $fieldKey)) {
            $errors[] = "`field_key` invalido (`{$fieldKey}`): solo [a-z0-9_].";
        }

        $label = trim((string) ($entry['label'] ?? ''));
        if ($label === '') {
            $errors[] = '`label` es obligatorio.';
        }

        // El tipo NO se degrada. Ver `supportedTypes()`.
        $fieldTypeRaw = strtolower(trim((string) ($entry['field_type'] ?? 'text')));
        if ($fieldTypeRaw === '') {
            $fieldTypeRaw = 'text';
        }
        $fieldType = '';
        if (!in_array($fieldTypeRaw, self::SUPPORTED_TYPES, true)) {
            $errors[] = "`field_type` `{$fieldTypeRaw}` no existe. El almacen admite: "
                . implode(', ', self::SUPPORTED_TYPES) . '.';
        } else {
            $fieldType = $fieldTypeRaw;
        }

        // `options` viaja como lista JSON de verdad, no como cadena con JSON
        // dentro: el manifiesto YA es JSON y anidar una segunda codificacion
        // solo anade una forma de equivocarse.
        $optionsJson = '';
        if (array_key_exists('options', $entry)) {
            if (!is_array($entry['options'])) {
                $errors[] = '`options` debe ser una lista.';
            } elseif ($entry['options'] !== []) {
                $optionsJson = (string) json_encode(array_values($entry['options']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        if (in_array($fieldType, self::OPTION_TYPES, true) && $optionsJson === '') {
            $errors[] = "`{$fieldType}` sin `options`: el control se pintaria sin ninguna opcion que elegir.";
        }

        $settingsJson = '';
        if (array_key_exists('settings', $entry)) {
            if (!is_array($entry['settings'])) {
                $errors[] = '`settings` debe ser un objeto.';
            } elseif ($entry['settings'] !== []) {
                $settingsJson = (string) json_encode($entry['settings'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        // La validacion se comprueba CON EL MISMO normalizador que aplica la
        // consola, para que un manifiesto no pueda declarar una regla que la
        // pantalla rechazaria.
        $validationJson = '';
        if (array_key_exists('validation', $entry)) {
            if (!is_array($entry['validation'])) {
                $errors[] = '`validation` debe ser un objeto.';
            } elseif ($entry['validation'] !== []) {
                $validationJson = (string) json_encode($entry['validation'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($fieldType !== '') {
                    $check = self::normalizeValidationForStorage($validationJson, $fieldType);
                    if (($check['ok'] ?? false) !== true) {
                        $errors[] = (string) ($check['error'] ?? '`validation` invalida.');
                    }
                }
            }
        }

        $sectionKeyRaw = strtolower(trim((string) ($entry['section_key'] ?? '')));
        if ($sectionKeyRaw !== '' && !preg_match('/^[a-z0-9_]+$/', $sectionKeyRaw)) {
            $errors[] = "`section_key` invalido (`{$sectionKeyRaw}`): solo [a-z0-9_].";
        }

        if ($errors !== []) {
            return ['definition' => null, 'errors' => $errors];
        }

        return [
            'definition' => [
                'owner_module_slug' => $ownerModuleSlug,
                'entity_type' => $entityType,
                'field_key' => $fieldKey,
                'label' => $label,
                'field_type' => $fieldType,
                'is_required' => ((bool) ($entry['required'] ?? false)) ? 1 : 0,
                'is_active' => 1,
                'sort_order' => (int) ($entry['order'] ?? 100),
                'options_json' => $optionsJson,
                'settings_json' => $settingsJson,
                'validation_json' => $validationJson,
                'section_key' => self::normalizeSectionKey($sectionKeyRaw),
            ],
            'errors' => [],
        ];
    }

    /**
     * ¿Que definicion falta, cual ya esta, y cual choca con otro dueño?
     *
     * ---------------------------------------------------------------------
     * QUE GANA EN CADA COLUMNA: EL MODULO CREA, NUNCA ACTUALIZA
     * ---------------------------------------------------------------------
     * Si la fila (entity_type, field_key) NO existe, se crea entera con lo que
     * el manifiesto declara. Si YA existe y es suya, NO SE TOCA NI UNA COLUMNA:
     * ni la etiqueta, ni el orden, ni la seccion, ni `is_required`, ni sobre
     * todo `is_active`.
     *
     * No es pereza, es el unico criterio que se puede sostener sin guardar una
     * linea base: sin ella, "el administrador cambio la etiqueta" y "el
     * administrador nunca la toco" son indistinguibles, y pisar la primera
     * borra trabajo sin preguntar. Reactivar en cada sincronizacion un campo
     * que alguien apago seria todavia peor: el CRM sincroniza en cada peticion.
     *
     * Y ES LA FORMA QUE YA APLICAN LOS DOS PRECEDENTES DE ESTE REPOSITORIO:
     * `sincronizarPermisosGrupo()` inserta la fila de permiso que falta y jamas
     * reescribe `is_allowed`; y el unico modulo que hoy siembra definiciones,
     * `energia`, cierra su INSERT con `ON DUPLICATE KEY UPDATE id = id`, que es
     * literalmente "crear si falta, no tocar si esta".
     *
     * El precio, dicho: un modulo NO puede corregir por manifiesto la etiqueta
     * de un campo que ya sembro. Tiene que renombrar la clave o pedirlo al
     * administrador.
     *
     * La tercera respuesta es el CHOQUE: la clave unica es (entity_type,
     * field_key) SIN propietario, asi que un modulo puede pedir una clave que ya
     * es del core o de otro modulo. Ni se adopta -al desinstalar se llevaria por
     * delante datos ajenos, porque `deleteDefinitionsOwnedByModule()` filtra por
     * propietario- ni se calla.
     *
     * @param array<int,array<string,mixed>> $declared salida de `normalizeManifestDefinitions()`
     * @return array{missing:array<int,array<string,mixed>>,present:int,conflicts:array<int,string>}
     */
    public static function planManifestDefinitions(PDO $pdo, array $declared): array
    {
        if ($declared === [] || !self::customFieldsTableExists($pdo, 'custom_field_definitions')) {
            return ['missing' => [], 'present' => 0, 'conflicts' => []];
        }

        $entityTypes = [];
        foreach ($declared as $definition) {
            $entityType = (string) ($definition['entity_type'] ?? '');
            if ($entityType !== '') {
                $entityTypes[$entityType] = true;
            }
        }
        if ($entityTypes === []) {
            return ['missing' => [], 'present' => 0, 'conflicts' => []];
        }

        $entityTypes = array_keys($entityTypes);
        try {
            $placeholders = implode(',', array_fill(0, count($entityTypes), '?'));
            $stmt = $pdo->prepare(
                'SELECT entity_type, field_key, owner_module_slug FROM custom_field_definitions'
                . ' WHERE entity_type IN (' . $placeholders . ')'
            );
            $stmt->execute($entityTypes);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return ['missing' => [], 'present' => 0, 'conflicts' => []];
        }

        $owners = [];
        foreach ($rows as $row) {
            $key = strtolower(trim((string) ($row['entity_type'] ?? '')))
                . '::' . strtolower(trim((string) ($row['field_key'] ?? '')));
            $owners[$key] = strtolower(trim((string) ($row['owner_module_slug'] ?? '')));
        }

        $missing = [];
        $present = 0;
        $conflicts = [];
        foreach ($declared as $definition) {
            $entityType = (string) ($definition['entity_type'] ?? '');
            $fieldKey = (string) ($definition['field_key'] ?? '');
            $owner = strtolower(trim((string) ($definition['owner_module_slug'] ?? '')));
            $key = $entityType . '::' . $fieldKey;
            if (!array_key_exists($key, $owners)) {
                $missing[] = $definition;
                continue;
            }
            if ($owners[$key] === $owner) {
                $present++;
                continue;
            }
            $conflicts[] = 'La definicion `' . $fieldKey . '` de `' . $entityType . '` ya existe y pertenece a `'
                . ($owners[$key] !== '' ? $owners[$key] : 'sin propietario') . '`, no a `' . $owner
                . '`. No se adopta: al desinstalar `' . $owner . '` se borrarian datos de su dueño.'
                . ' Renombra la clave en el manifiesto.';
        }

        return ['missing' => $missing, 'present' => $present, 'conflicts' => $conflicts];
    }

    /**
     * Secciones declaradas que TODAVIA no tienen fila.
     *
     * Mismo criterio que las definiciones y por el mismo motivo: `upsertSection()`
     * ACTUALIZA la etiqueta cuando la fila existe, y aplicarlo en cada
     * sincronizacion devolveria a su valor de fabrica el nombre que un
     * administrador hubiera cambiado. Aqui solo se crea lo que falta.
     *
     * @param array<int,array<string,mixed>> $declared salida de `normalizeManifestSections()`
     * @return array<int,array<string,mixed>>
     */
    public static function planManifestSections(PDO $pdo, array $declared): array
    {
        if ($declared === [] || !self::customFieldsTableExists($pdo, 'custom_field_sections')) {
            return [];
        }

        $entityTypes = [];
        foreach ($declared as $section) {
            $entityType = (string) ($section['entity_type'] ?? '');
            if ($entityType !== '') {
                $entityTypes[$entityType] = true;
            }
        }
        if ($entityTypes === []) {
            return [];
        }

        $existing = [];
        foreach (array_keys($entityTypes) as $entityType) {
            foreach (self::getSections($pdo, $entityType) as $sectionKey => $row) {
                $existing[$entityType . '::' . $sectionKey] = true;
            }
        }

        $missing = [];
        foreach ($declared as $section) {
            $key = (string) ($section['entity_type'] ?? '') . '::' . (string) ($section['section_key'] ?? '');
            if (!isset($existing[$key])) {
                $missing[] = $section;
            }
        }

        return $missing;
    }

    /* =====================================================================
     * REFERENCIA DE FICHERO
     * ===================================================================== */

    /**
     * ¿Existe esa fila de `core_media`?
     *
     * Sin la tabla -tenant sin Medios- se acepta: no se puede exigir integridad
     * contra algo que no esta instalado, y bloquear ahi dejaria el campo
     * inservible sin decir por que. Con la tabla presente se falla CERRADO: una
     * referencia que no existe se rechaza con su cifra en el mensaje.
     */
    private static function mediaReferenceExists(PDO $pdo, int $mediaId): bool
    {
        if ($mediaId <= 0) {
            return false;
        }
        if (!self::customFieldsTableExists($pdo, 'core_media')) {
            return true;
        }
        try {
            $stmt = $pdo->prepare('SELECT 1 FROM core_media WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $mediaId]);

            return (bool) $stmt->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Columnas reales de `custom_field_definitions`.
     *
     * SOLO SE CACHEA EL RESULTADO COMPLETO, y eso no es una micro-optimizacion:
     * es un defecto medido. Con cache incondicional, una conexion que preguntase
     * ANTES de que `MigrationRunner` aplicase 20260817_000204 se quedaba con la
     * lista vieja para siempre, y a partir de ahi `section_key` y
     * `validation_json` se dejaban de escribir EN SILENCIO -la definicion se
     * guardaba, y su seccion y sus reglas no-. Lo cazo
     * `tests/custom_field_sections_validation_journey_test.php`, que siembra
     * datos antes de migrar precisamente porque asi es una base viva.
     *
     * Mientras falte alguna de las dos se vuelve a mirar; en cuanto estan, se
     * cachea y no se pregunta mas.
     *
     * @return array<string,bool>
     */
    private static function definitionColumns(PDO $pdo): array
    {
        static $cache = [];
        $handle = spl_object_id($pdo);
        if (isset($cache[$handle])) {
            return $cache[$handle];
        }

        $columns = [];
        try {
            if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $rows = $pdo->query('PRAGMA table_info(custom_field_definitions)')->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($rows as $row) {
                    $name = trim((string) ($row['name'] ?? ''));
                    if ($name !== '') {
                        $columns[$name] = true;
                    }
                }
            } else {
                $rows = $pdo->query('SHOW COLUMNS FROM custom_field_definitions')->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($rows as $row) {
                    $name = trim((string) ($row['Field'] ?? ''));
                    if ($name !== '') {
                        $columns[$name] = true;
                    }
                }
            }
        } catch (\Throwable $e) {
            $columns = [];
        }

        if (isset($columns['section_key'], $columns['validation_json'])) {
            $cache[$handle] = $columns;
        }

        return $columns;
    }

    private static function normalizeEntityType(string $entityType): string
    {
        $entityType = strtolower(trim($entityType));
        if ($entityType === '' || !preg_match('/^[a-z0-9_]+(?::[a-z0-9_]+)?$/', $entityType)) {
            return '';
        }

        return $entityType;
    }

    private static function normalizeFieldType(string $type): string
    {
        $type = strtolower(trim($type));
        if (!in_array($type, self::SUPPORTED_TYPES, true)) {
            return 'text';
        }

        return $type;
    }

    private static function decodeJsonArray(string $json): array
    {
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function normalizeJsonForStorage(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return '__INVALID__';
        }
        return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function isEmptyValue(mixed $value): bool
    {
        if (is_array($value)) {
            return count($value) === 0;
        }
        if (is_bool($value)) {
            return false;
        }

        return trim((string) $value) === '';
    }

    private static function normalizeForStorage(mixed $value, string $fieldType): array
    {
        $fieldType = self::normalizeFieldType($fieldType);

        if ($fieldType === 'multiselect') {
            $arr = is_array($value) ? array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $value), static fn ($v) => $v !== '')) : [];
            if ($arr === []) {
                return self::emptyStorage();
            }
            return [
                'empty' => false,
                'value_text' => null,
                'value_number' => null,
                'value_date' => null,
                'value_datetime' => null,
                'value_json' => json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];
        }

        if ($fieldType === 'json') {
            if (is_array($value)) {
                if ($value === []) {
                    return self::emptyStorage();
                }
                return [
                    'empty' => false,
                    'value_text' => null,
                    'value_number' => null,
                    'value_date' => null,
                    'value_datetime' => null,
                    'value_json' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }

            $raw = trim((string) $value);
            if ($raw === '') {
                return self::emptyStorage();
            }
            return [
                'empty' => false,
                'value_text' => null,
                'value_number' => null,
                'value_date' => null,
                'value_datetime' => null,
                'value_json' => $raw,
            ];
        }

        /*
         * EL FICHERO SE GUARDA COMO REFERENCIA, NO COMO FICHERO.
         *
         * El valor de un campo `file` es el `id` de una fila de `core_media`, y
         * viaja por `value_number` porque es exactamente lo que esa columna es:
         * el carril numerico del almacen -por el que ya circula `bool`-. No se
         * inventa un segundo sistema de ficheros: `core_media` ya guarda ruta,
         * nombre, tipo, tamano, quien lo subio y su ambito de acceso, y
         * `actions/media/` ya tiene el camino de alta. Aqui solo se apunta.
         *
         * `saveEntityValues()` comprueba ademas que ese `id` EXISTA antes de
         * escribirlo: una referencia huerfana se rechaza con mensaje en vez de
         * quedar guardada apuntando a nada.
         */
        if ($fieldType === 'file') {
            $raw = trim((string) $value);
            if ($raw === '' || !ctype_digit($raw) || (int) $raw <= 0) {
                return self::emptyStorage();
            }
            return [
                'empty' => false,
                'value_text' => null,
                'value_number' => (float) (int) $raw,
                'value_date' => null,
                'value_datetime' => null,
                'value_json' => null,
            ];
        }

        if ($fieldType === 'bool') {
            $raw = is_bool($value) ? $value : in_array(strtolower(trim((string) $value)), ['1', 'true', 'on', 'yes', 'si'], true);
            return [
                'empty' => false,
                'value_text' => null,
                'value_number' => $raw ? 1 : 0,
                'value_date' => null,
                'value_datetime' => null,
                'value_json' => null,
            ];
        }

        if (in_array($fieldType, ['number', 'integer'], true)) {
            $raw = trim((string) $value);
            if ($raw === '' || !is_numeric($raw)) {
                return self::emptyStorage();
            }
            return [
                'empty' => false,
                'value_text' => null,
                'value_number' => (float) $raw,
                'value_date' => null,
                'value_datetime' => null,
                'value_json' => null,
            ];
        }

        if ($fieldType === 'date') {
            $raw = trim((string) $value);
            if ($raw === '') {
                return self::emptyStorage();
            }
            return [
                'empty' => false,
                'value_text' => null,
                'value_number' => null,
                'value_date' => $raw,
                'value_datetime' => null,
                'value_json' => null,
            ];
        }

        if ($fieldType === 'datetime') {
            $raw = trim((string) $value);
            if ($raw === '') {
                return self::emptyStorage();
            }
            return [
                'empty' => false,
                'value_text' => null,
                'value_number' => null,
                'value_date' => null,
                'value_datetime' => $raw,
                'value_json' => null,
            ];
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return self::emptyStorage();
        }

        return [
            'empty' => false,
            'value_text' => $raw,
            'value_number' => null,
            'value_date' => null,
            'value_datetime' => null,
            'value_json' => null,
        ];
    }

    private static function emptyStorage(): array
    {
        return [
            'empty' => true,
            'value_text' => null,
            'value_number' => null,
            'value_date' => null,
            'value_datetime' => null,
            'value_json' => null,
        ];
    }

    private static function extractStoredValue(array $row, string $fieldType): mixed
    {
        if ($fieldType === 'multiselect' || $fieldType === 'json') {
            $raw = (string) ($row['value_json'] ?? '');
            if (trim($raw) === '') {
                return null;
            }
            $decoded = json_decode($raw, true);
            return $decoded ?? $raw;
        }

        if ($fieldType === 'file') {
            if (!isset($row['value_number']) || $row['value_number'] === null || $row['value_number'] === '') {
                return null;
            }
            $mediaId = (int) round((float) $row['value_number']);
            return $mediaId > 0 ? $mediaId : null;
        }

        if ($fieldType === 'bool') {
            return ((float) ($row['value_number'] ?? 0)) > 0;
        }

        if (in_array($fieldType, ['number', 'integer'], true)) {
            if (!isset($row['value_number']) || $row['value_number'] === null || $row['value_number'] === '') {
                return null;
            }
            return $fieldType === 'integer' ? (int) round((float) $row['value_number']) : (float) $row['value_number'];
        }

        if ($fieldType === 'date') {
            $raw = trim((string) ($row['value_date'] ?? ''));
            return $raw === '' ? null : $raw;
        }

        if ($fieldType === 'datetime') {
            $raw = trim((string) ($row['value_datetime'] ?? ''));
            return $raw === '' ? null : $raw;
        }

        $raw = trim((string) ($row['value_text'] ?? ''));
        return $raw === '' ? null : $raw;
    }
}
