from __future__ import annotations

"""Mensajes de rechazo del ZIP de modulo custom de partner.

El handler `partner_upload_custom_module` devuelve `str(detail)` tal cual al
partner, de modo que estos textos SON la interfaz de usuario. Antes, cinco
causas distintas (sin manifest.json, ilegible, JSON roto, raiz que no es un
objeto, slug invalido) compartian un unico mensaje mudo.

La ultima prueba deja anotada, en ejecutable, la divergencia con el CRM: el
control plane valida MENOS que `GestorModulos::diagnosticarContratoManifestModulo`.
"""

import json
import tempfile
import unittest
import zipfile
from pathlib import Path

from orchestrator import _extract_partner_module_zip

MANIFIESTO_VALIDO = {
    "slug": "demo_taller",
    "name": "Demo Taller",
    "version": "1.0.0",
    "views": [
        {
            "id": "demo_panel",
            "title": "Panel",
            "file": "panel.php",
            "permissions": {"ver": "Ver panel"},
        }
    ],
}


def _zip_con(contenidos: dict[str, str]) -> Path:
    destino = Path(tempfile.mkdtemp()) / "modulo.zip"
    with zipfile.ZipFile(destino, "w") as archive:
        for ruta, contenido in contenidos.items():
            archive.writestr(ruta, contenido)
    return destino


class PartnerModuleZipMessageTests(unittest.TestCase):
    def _extraer(self, contenidos: dict[str, str]) -> dict[str, str]:
        return _extract_partner_module_zip(_zip_con(contenidos), Path(tempfile.mkdtemp()))

    def test_zip_valido_se_acepta(self) -> None:
        info = self._extraer(
            {
                "demo_taller/manifest.json": json.dumps(MANIFIESTO_VALIDO),
                "demo_taller/views/panel.php": "<?php",
            }
        )
        self.assertEqual(info["slug"], "demo_taller")

    def test_json_roto_dice_que_el_json_esta_roto_y_donde(self) -> None:
        with self.assertRaises(RuntimeError) as ctx:
            self._extraer({"demo_taller/manifest.json": "{ roto"})
        mensaje = str(ctx.exception)
        self.assertIn("no es JSON valido", mensaje)
        self.assertIn("demo_taller/manifest.json", mensaje)

    def test_sin_manifest_dice_que_falta_el_manifest(self) -> None:
        with self.assertRaises(RuntimeError) as ctx:
            self._extraer({"demo_taller/views/panel.php": "<?php"})
        self.assertIn("no contiene ning", str(ctx.exception))

    def test_slug_invalido_nombra_el_slug_y_el_criterio(self) -> None:
        roto = dict(MANIFIESTO_VALIDO, slug="demo-taller")
        with self.assertRaises(RuntimeError) as ctx:
            self._extraer({"demo_taller/manifest.json": json.dumps(roto)})
        mensaje = str(ctx.exception)
        self.assertIn("demo-taller", mensaje)
        self.assertIn("guion bajo", mensaje)

    def test_sin_slug_lo_dice(self) -> None:
        with self.assertRaises(RuntimeError) as ctx:
            self._extraer({"demo_taller/manifest.json": json.dumps({"name": "x"})})
        self.assertIn("no declara slug", str(ctx.exception))

    def test_raiz_que_no_es_objeto_lo_dice(self) -> None:
        with self.assertRaises(RuntimeError) as ctx:
            self._extraer({"demo_taller/manifest.json": "[1, 2, 3]"})
        self.assertIn("objeto JSON", str(ctx.exception))

    def test_archivo_que_no_es_zip_lo_dice(self) -> None:
        destino = Path(tempfile.mkdtemp()) / "falso.zip"
        destino.write_text("no soy un zip", encoding="utf-8")
        with self.assertRaises(RuntimeError) as ctx:
            _extract_partner_module_zip(destino, Path(tempfile.mkdtemp()))
        self.assertIn("no es un ZIP legible", str(ctx.exception))

    def test_divergencia_conocida_con_el_crm(self) -> None:
        """El control plane acepta ZIPs que el CRM del tenant rechaza.

        No es el comportamiento deseado, es el estado actual documentado: aqui
        solo se valida el slug, mientras que
        `GestorModulos::diagnosticarContratoManifestModulo` exige ademas vistas
        con permisos, ficheros existentes y un unico manifest.json. Si algun dia
        se unifica el criterio, esta prueba debe fallar y actualizarse.
        """
        sin_vistas = {"slug": "demo_taller", "name": "Demo", "views": []}
        self.assertEqual(
            self._extraer({"demo_taller/manifest.json": json.dumps(sin_vistas)})["slug"],
            "demo_taller",
            "el control plane sigue aceptando un modulo sin vistas",
        )

        # Dos manifest.json: el CRM lo rechaza, aqui gana el menos profundo.
        info = self._extraer(
            {
                "demo_taller/manifest.json": json.dumps(MANIFIESTO_VALIDO),
                "demo_taller/views/panel.php": "<?php",
                "demo_taller/vendor/otro/manifest.json": json.dumps(
                    dict(MANIFIESTO_VALIDO, slug="otro_mod")
                ),
            }
        )
        self.assertEqual(info["slug"], "demo_taller")


if __name__ == "__main__":
    unittest.main()
