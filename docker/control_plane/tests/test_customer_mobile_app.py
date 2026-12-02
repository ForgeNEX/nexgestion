from __future__ import annotations

import json
import unittest
from pathlib import Path

from app import MOBILE_APP_PLAY_STORE_URL, customer_tenant_qr_payload, customer_tenant_qr_svg_data_uri, mobile_app_qr_svg_data_uri


class CustomerMobileAppTests(unittest.TestCase):
    def test_customer_account_template_contains_the_mobile_download_contract(self) -> None:
        template = (Path(__file__).resolve().parents[1] / "templates" / "customer_account.html").read_text(encoding="utf-8")

        self.assertIn("mobile_app_play_store_url", template)
        self.assertIn("mobile_app_qr_src", template)
        self.assertIn("Paso 1 · Escanea para descargar", template)
        self.assertIn("Paso 2 · Añade este CRM", template)
        self.assertIn("Ajustes → Destinos CRM → Escanear QR", template)
        self.assertIn("Continuar con Google", template)

    def test_customer_account_uses_a_separate_billing_tab_and_active_subscription_action(self) -> None:
        template = (Path(__file__).resolve().parents[1] / "templates" / "customer_account.html").read_text(encoding="utf-8")

        self.assertIn("url_for('customer_account', tab='billing')", template)
        self.assertIn("{% if account_tab == 'billing' %}", template)
        self.assertIn("Gestionar suscripción", template)
        self.assertIn("item['billing_status'] == 'active' and customer_billing_portal_available", template)

    def test_mobile_app_qr_is_local_or_falls_back_to_the_download_link(self) -> None:
        qr_source = mobile_app_qr_svg_data_uri()

        self.assertEqual(MOBILE_APP_PLAY_STORE_URL, "https://play.google.com/store/apps/details?id=com.forgenex.website&hl=es")
        self.assertTrue(not qr_source or qr_source.startswith("data:image/svg+xml;base64,"))

    def test_tenant_qr_requires_a_ready_tenant_and_contains_no_credentials(self) -> None:
        self.assertEqual(customer_tenant_qr_payload({"domain": "empresa.nexgestion.es", "ready": False}), "")
        payload = customer_tenant_qr_payload({"domain": "empresa.nexgestion.es", "business_name": "Empresa", "ready": True})
        self.assertEqual(json.loads(payload), {
            "type": "nexgestion.tenant-config",
            "version": 1,
            "tenant_url": "https://empresa.nexgestion.es",
            "tenant_name": "Empresa",
        })
        self.assertNotIn("password", payload)
        self.assertNotIn("token", payload)
        qr_source = customer_tenant_qr_svg_data_uri({"domain": "empresa.nexgestion.es", "business_name": "Empresa", "ready": True})
        self.assertTrue(not qr_source or qr_source.startswith("data:image/svg+xml;base64,"))


if __name__ == "__main__":
    unittest.main()
