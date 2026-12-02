import os
import shutil

src_dir = r"Y:\proyectos\webs\www\crm_dehesa\docs\manuales\configuracion"
dest_dir = r"Y:\proyectos\webs\www\crm_dehesa\nexgestion\docs_user"

mapping = {
    "01_general.md": "16-config-general.md",
    "02_campos_personalizados.md": "17-config-campos-personalizados.md",
    "03_temas.md": "18-config-temas.md",
    "04_modulos.md": "19-config-modulos.md",
    "05_sidebar.md": "20-config-sidebar.md",
    "06_seguridad.md": "21-config-seguridad.md",
    "07_papelera.md": "22-config-papelera.md",
    "08_portal_clientes.md": "23-config-portal-clientes.md",
    "09_auditoria.md": "24-config-auditoria.md",
    "10_usuarios.md": "25-config-usuarios.md",
    "11_grupos.md": "26-config-grupos.md",
    "12_api_webhooks.md": "27-config-api-webhooks.md",
    "13_agentes_ia.md": "28-config-agentes-ia.md",
    "14_pagos.md": "29-config-pagos.md",
    "15_facturacion.md": "30-config-facturacion.md",
    "16_solicitudes_rgpd.md": "31-config-solicitudes-rgpd.md"
}

for src_file, dest_file in mapping.items():
    src_path = os.path.join(src_dir, src_file)
    dest_path = os.path.join(dest_dir, dest_file)
    if os.path.exists(src_path):
        shutil.copy2(src_path, dest_path)
        print(f"Copied {src_file} to {dest_file}")
    else:
        print(f"Not found: {src_path}")
