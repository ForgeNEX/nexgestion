<?php

declare(strict_types=1);

namespace App\Modules\EscuelaNatacion;

final class SwimOperations
{
    /** @var array<string, string> */
    public const MODALITIES = ['curso' => 'Curso', 'intensivo' => 'Intensivo'];

    /** @var array<string, string> */
    public const PROGRAMS = [
        'natacion' => 'Natación',
        'matronatacion' => 'Matronatación no clínica',
        'tecnificacion' => 'Tecnificación',
        'preparacion_pruebas' => 'Preparación de pruebas',
        'adultos' => 'Adultos',
    ];

    /** @var array<string, string> */
    public const OPERATIONAL_CATEGORIES = [
        'bebe' => 'Bebé',
        'nino' => 'Niño',
        'adolescente' => 'Adolescente',
        'adulto' => 'Adulto',
    ];

    /** @var array<string, string> */
    public const INCIDENT_CATEGORIES = [
        'instalacion' => 'Instalación',
        'material' => 'Material',
        'seguridad_piscina' => 'Seguridad de piscina',
        'organizacion' => 'Organización',
    ];

    /** @var array<string, string> */
    public const INCIDENT_STATUSES = [
        'abierta' => 'Abierta',
        'en_progreso' => 'En progreso',
        'resuelta' => 'Resuelta',
        'cerrada' => 'Cerrada',
    ];

    /** @var list<string> */
    private const CLINICAL_TERMS = [
        'acuaterapia', 'fisioterapia', 'diagnostico', 'diagnóstico', 'lesion', 'lesión',
        'gripe', 'medic', 'terapia', 'rehabilitacion', 'rehabilitación', 'patologia', 'patología',
        'conducta', 'disciplina', 'castigo', 'expulsion', 'expulsión',
    ];

    public static function isAllowedProgram(string $program): bool
    {
        return isset(self::PROGRAMS[strtolower(trim($program))]);
    }

    public static function isAllowedModality(string $modality): bool
    {
        return isset(self::MODALITIES[strtolower(trim($modality))]);
    }

    public static function isAllowedOperationalCategory(string $category): bool
    {
        $category = strtolower(trim($category));
        return $category === '' || isset(self::OPERATIONAL_CATEGORIES[$category]);
    }

    public static function isAllowedIncidentCategory(string $category): bool
    {
        return isset(self::INCIDENT_CATEGORIES[strtolower(trim($category))]);
    }

    public static function isAllowedIncidentStatus(string $status): bool
    {
        return isset(self::INCIDENT_STATUSES[strtolower(trim($status))]);
    }

    public static function containsClinicalText(string $text): bool
    {
        $normalized = mb_strtolower($text, 'UTF-8');
        foreach (self::CLINICAL_TERMS as $term) {
            if (str_contains($normalized, $term)) {
                return true;
            }
        }
        return false;
    }
}
