<?php

if (!function_exists('crm_permission_humanize')) {
    function crm_permission_humanize(string $value): string
    {
        $value = str_replace(['_', '-'], ' ', strtolower(trim($value)));
        return $value === '' ? 'Módulo' : mb_convert_case($value, MB_CASE_TITLE, 'UTF-8');
    }
}

if (!function_exists('crm_permission_action_label')) {
    function crm_permission_action_label(string $action): string
    {
        static $labels = [
            'ver' => 'Puede ver',
            'crear' => 'Puede crear',
            'editar' => 'Puede editar',
            'eliminar' => 'Puede eliminar',
            'gestionar' => 'Puede gestionar',
            'configurar' => 'Puede configurar',
            'activar' => 'Puede activar',
            'desactivar' => 'Puede desactivar',
            'abrir' => 'Puede abrir',
            'invitar' => 'Puede invitar',
            'publicar' => 'Puede publicar',
            'exportar' => 'Puede exportar',
            'importar' => 'Puede importar',
            'asignar' => 'Puede asignar',
            'responder' => 'Puede responder',
            'convertir' => 'Puede convertir',
            'duplicar' => 'Puede duplicar',
            'compartir' => 'Puede compartir',
            'aprobar' => 'Puede aprobar',
            'rechazar' => 'Puede rechazar',
            'pagar' => 'Puede pagar',
            'restaurar' => 'Puede restaurar',
            'purgar' => 'Puede eliminar definitivamente',
            'ver_general' => 'Puede ver la configuración general',
            'ver_keys' => 'Puede ver las claves API',
            'ver_webhooks' => 'Puede ver los webhooks',
            'ver_inbound' => 'Puede ver los registros entrantes',
            'ver_salud' => 'Puede ver la salud de la API',
            'ver_referencia' => 'Puede ver la referencia de la API',
            'abrir_laboratorio' => 'Puede abrir el laboratorio',
            'invitar_laboratorio' => 'Puede invitar al laboratorio',
            'publicar_laboratorio' => 'Puede publicar en el laboratorio',
        ];

        $action = strtolower(trim($action));
        return $labels[$action] ?? ('Puede ' . crm_permission_humanize($action));
    }
}

if (!function_exists('crm_permission_domain_label')) {
    function crm_permission_domain_label(string $domain, array $labels = []): string
    {
        return (string) ($labels[$domain] ?? crm_permission_humanize($domain));
    }
}
