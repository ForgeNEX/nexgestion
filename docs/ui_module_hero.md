# Hero Universal de Modulos (`module_hero`)

Este documento define el estandar visual y tecnico del hero reutilizable para modulos core, externos y futuros.

## Objetivo

- Unificar cabecera de modulo en una sola pieza reutilizable.
- Mantener consistencia: acento de color, titulo, descripcion y acciones.
- Evitar variantes ad-hoc por vista.

Archivo del componente:

- `views/partials/module_hero.php`

## Contrato (variables de entrada)

Variables esperadas por el parcial:

- `$moduleHeroTitle` (`string`, requerido): titulo del modulo.
- `$moduleHeroKey` (`string`, opcional): clave de tema.
  - Valores soportados: `dashboard`, `clientes`, `prospectos`, `tareas`, `calendario`, `notas`, `media`, `tickets`.
- `$moduleHeroDescription` (`string`, opcional): descripcion corta bajo el titulo.
- `$moduleHeroActionsHtml` (`string`, opcional): bloque HTML con acciones del hero.
- `$moduleHeroSectionClass` (`string`, opcional): clases extra para el `<section>`.
- `$moduleHeroHideTitle` (`bool`, opcional, default `false`): oculta el titulo visual y lo deja solo accesible (`sr-only`).

## Reglas de UX

- El hero es el contenedor oficial de acciones principales del modulo.
- El titulo del modulo vive en el hero (salvo excepcion explicita con `moduleHeroHideTitle=true`).
- El acento de color lateral debe salir de `moduleHeroKey`; no hardcodear colores en vistas.
- No meter widgets/KPIs dentro del hero: van en bloques inferiores.
- Descripcion recomendada en 1 linea corta (contexto funcional).

## Patron de uso

```php
<?php ob_start(); ?>
    <button hx-get="router.php?view=mi_modulo&modo=lista" hx-target="#main-content" class="bg-tertiary px-5 h-9 rounded-md text-white">
        Ver listado
    </button>
<?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
<?php
    $moduleHeroKey = 'clientes';
    $moduleHeroTitle = 'Clientes';
    $moduleHeroDescription = 'Estado comercial de la cartera en tiempo real.';
    include __DIR__ . '/partials/module_hero.php';
?>
```

## Checklist para modulos nuevos

1. Definir `moduleHeroKey` valido.
2. Definir `moduleHeroTitle` (obligatorio).
3. Definir `moduleHeroDescription` (recomendado).
4. Mover botones principales a `$moduleHeroActionsHtml`.
5. No duplicar otro hero manual en la misma vista.

## Notas de mantenimiento

- Si se agrega un nuevo dominio/modulo con color propio, ampliar mapa `$moduleHeroAccentMap` en `module_hero.php`.
- Si el shell global muestra titulo superior, decidir por producto si:
  - se mantiene doble titulo, o
  - se usa `moduleHeroHideTitle=true` en vistas concretas.
