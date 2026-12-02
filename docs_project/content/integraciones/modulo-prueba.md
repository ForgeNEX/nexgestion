# Módulo de prueba descargable: modulo-prueba.zip

> **Recurso de aprendizaje:** Hemos preparado un paquete completo con la estructura ideal para que puedas clonarlo y empezar tu propio desarrollo.

### 📦 Descarga directa
[**Descargar modulo-prueba.zip (Click aquí)**](modulo-prueba.zip)

---

## Qué incluye
- Manifest completo (`views`, `actions`, `mounts`, SQL install/uninstall).
- Vista principal con CRUD básico de notas internas.
- Widget de dashboard.
- Panel en ficha de cliente (`client.profile.panels`).
- Botón en settings (`admin.settings.modules`).

## Cómo instalarlo en un CRM
1. Copiar carpeta a `modules/modulo_prueba/`.
2. Ir a `Configuración > Módulos`.
3. Instalar.
4. Activar.
5. Asignar permisos del view `modulo_prueba_panel`.

## Checklist de prueba
- Entrar a vista “Módulo Prueba” desde sidebar.
- Crear nota y verificar listado.
- Ver widget en dashboard.
- Abrir ficha cliente y comprobar panel de prueba.
- Desinstalar con purge y validar que no falla por FK.
