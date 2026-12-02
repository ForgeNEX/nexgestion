from __future__ import annotations

import importlib
import os
import re
from dataclasses import dataclass
from typing import Any


class StripeBillingError(RuntimeError):
    """Raised when the local Stripe billing configuration or API call is invalid."""


def stripe_object_value(obj: Any, key: str, default: Any = None) -> Any:
    """Lee respuestas dict de los tests y objetos tipados del SDK Stripe actual."""
    if isinstance(obj, dict):
        return obj.get(key, default)
    return getattr(obj, key, default)


@dataclass(frozen=True)
class StripeBillingConfig:
    secret_key: str
    webhook_secret: str
    currency: str
    trial_days: int

    @property
    def is_configured(self) -> bool:
        return self.secret_key != ""


def load_stripe_billing_config() -> StripeBillingConfig:
    currency = (os.environ.get("CP_STRIPE_CURRENCY", "eur") or "eur").strip().lower()
    if not re.fullmatch(r"[a-z]{3}", currency):
        raise StripeBillingError("CP_STRIPE_CURRENCY debe ser un código ISO de tres letras.")
    try:
        trial_days = int((os.environ.get("CP_STRIPE_TRIAL_DAYS", "14") or "14").strip())
    except ValueError as exc:
        raise StripeBillingError("CP_STRIPE_TRIAL_DAYS debe ser un número entero.") from exc
    if not 0 <= trial_days <= 365:
        raise StripeBillingError("CP_STRIPE_TRIAL_DAYS debe estar entre 0 y 365.")
    return StripeBillingConfig(
        secret_key=(os.environ.get("CP_STRIPE_SECRET_KEY", "") or "").strip(),
        webhook_secret=(os.environ.get("CP_STRIPE_WEBHOOK_SECRET", "") or "").strip(),
        currency=currency,
        trial_days=trial_days,
    )


def stripe_client(config: StripeBillingConfig | None = None) -> Any:
    resolved = config or load_stripe_billing_config()
    if not resolved.is_configured:
        raise StripeBillingError("Configura CP_STRIPE_SECRET_KEY antes de publicar una oferta.")
    try:
        stripe = importlib.import_module("stripe")
    except ImportError as exc:
        raise StripeBillingError("Falta la dependencia stripe. Ejecuta la instalación del control plane.") from exc
    stripe.api_key = resolved.secret_key
    return stripe


def create_stripe_product(stripe: Any, *, service_code: str, service_name: str, service_kind: str) -> str:
    product = stripe.Product.create(
        name=service_name,
        metadata={"control_plane_service_code": service_code, "control_plane_service_kind": service_kind},
    )
    product_id = str(stripe_object_value(product, "id", "") or "").strip()
    if product_id == "":
        raise StripeBillingError("Stripe no devolvió identificador de producto.")
    return product_id


def create_monthly_stripe_price(
    stripe: Any, *, product_id: str, offer_code: str, amount_cents: int, currency: str
) -> str:
    if amount_cents <= 0:
        raise StripeBillingError("El precio mensual debe ser mayor que cero.")
    price = stripe.Price.create(
        product=product_id,
        unit_amount=amount_cents,
        currency=currency,
        recurring={"interval": "month"},
        metadata={"control_plane_offer_code": offer_code},
    )
    price_id = str(stripe_object_value(price, "id", "") or "").strip()
    if price_id == "":
        raise StripeBillingError("Stripe no devolvió identificador de precio.")
    return price_id


def create_one_time_stripe_price(
    stripe: Any, *, product_id: str, offer_code: str, amount_cents: int, currency: str
) -> str:
    if amount_cents <= 0:
        raise StripeBillingError("El precio de pago único debe ser mayor que cero.")
    price = stripe.Price.create(
        product=product_id,
        unit_amount=amount_cents,
        currency=currency,
        metadata={"control_plane_offer_code": offer_code},
    )
    price_id = str(stripe_object_value(price, "id", "") or "").strip()
    if price_id == "":
        raise StripeBillingError("Stripe no devolvió identificador de precio.")
    return price_id


def create_subscription_checkout(
    stripe: Any,
    *,
    customer_id: str,
    price_id: str,
    trial_days: int,
    success_url: str,
    cancel_url: str,
    metadata: dict[str, str],
    discounts: list[dict[str, str]] | None = None,
    payment_method_collection: str = "always",
    missing_payment_method: str = "",
) -> Any:
    if trial_days < 0:
        raise StripeBillingError("La prueba no puede tener una duración negativa.")
    if payment_method_collection not in {"always", "if_required"}:
        raise StripeBillingError("La política de método de pago de Checkout no es válida.")
    if missing_payment_method and missing_payment_method not in {"cancel", "create_invoice", "pause"}:
        raise StripeBillingError("El comportamiento de la prueba sin método de pago no es válido.")
    if missing_payment_method and (trial_days <= 0 or payment_method_collection != "if_required"):
        raise StripeBillingError("El comportamiento sin método solo aplica a trials sin tarjeta.")
    payload: dict[str, Any] = {
        "mode": "subscription",
        "customer": customer_id,
        "line_items": [{"price": price_id, "quantity": 1}],
        "payment_method_collection": payment_method_collection,
        "subscription_data": {"metadata": metadata},
        "metadata": metadata,
        "success_url": success_url,
        "cancel_url": cancel_url,
    }
    if trial_days > 0:
        payload["subscription_data"]["trial_period_days"] = trial_days
    if missing_payment_method:
        payload["subscription_data"]["trial_settings"] = {
            "end_behavior": {"missing_payment_method": missing_payment_method},
        }
    if discounts:
        payload["discounts"] = discounts
    return stripe.checkout.Session.create(
        **payload,
    )


def create_private_contract_checkout(
    stripe: Any,
    *,
    customer_id: str,
    line_items: list[dict[str, Any]],
    success_url: str,
    cancel_url: str,
    metadata: dict[str, str],
) -> Any:
    """Crea un Checkout cerrado para una oferta privada de un tenant.

    Una sesión de suscripción puede combinar hasta 20 precios recurrentes y 20
    precios de pago único; los últimos solo aparecen en la factura inicial.
    Si el contrato solo tiene un pago único se usa ``payment`` para no crear
    una suscripción vacía.
    """
    if customer_id.strip() == "" or not line_items:
        raise StripeBillingError("Falta cliente o líneas para crear el Checkout privado.")
    normalized_items: list[dict[str, Any]] = []
    has_recurring = False
    for item in line_items:
        price_id = str(item.get("price_id") or "").strip()
        quantity = int(item.get("quantity") or 1)
        line_kind = str(item.get("line_kind") or "").strip().lower()
        if price_id == "" or quantity <= 0:
            raise StripeBillingError("Una línea del contrato privado no tiene un precio válido.")
        if line_kind not in {"recurring", "one_time"}:
            raise StripeBillingError("Una línea del contrato privado tiene un tipo no válido.")
        if line_kind == "recurring":
            has_recurring = True
        normalized_items.append({"price": price_id, "quantity": quantity})
    mode = "subscription" if has_recurring else "payment"
    payload: dict[str, Any] = {
        "mode": mode,
        "customer": customer_id,
        "line_items": normalized_items,
        "metadata": metadata,
        "success_url": success_url,
        "cancel_url": cancel_url,
    }
    if mode == "subscription":
        payload["payment_method_collection"] = "always"
        payload["subscription_data"] = {"metadata": metadata}
    return stripe.checkout.Session.create(**payload)


def expire_checkout_session(stripe: Any, session_id: str) -> Any:
    if session_id.strip() == "":
        raise StripeBillingError("Falta la sesión Checkout que se quiere expirar.")
    return stripe.checkout.Session.expire(session_id)


def add_invoice_item_from_price(
    stripe: Any,
    *,
    customer_id: str,
    invoice_id: str,
    price_id: str,
    metadata: dict[str, str],
    idempotency_key: str = "",
) -> Any:
    """Añade una línea de producto al borrador de factura indicado.

    Se usa al terminar una prueba: nunca se crea un invoice item pendiente al
    inicio de la prueba, por lo que cancelar antes del cobro no deja importes
    huérfanos que Stripe pueda cobrar después.
    """
    payload: dict[str, Any] = {
        "customer": customer_id,
        "invoice": invoice_id,
        "price": price_id,
        "quantity": 1,
        "metadata": metadata,
    }
    if idempotency_key.strip():
        payload["idempotency_key"] = idempotency_key.strip()
    return stripe.InvoiceItem.create(**payload)


def add_invoice_discount_item(
    stripe: Any,
    *,
    customer_id: str,
    invoice_id: str,
    amount_cents: int,
    currency: str,
    description: str,
    metadata: dict[str, str],
    idempotency_key: str = "",
) -> Any:
    if amount_cents <= 0:
        raise StripeBillingError("El descuento de factura debe ser positivo antes de aplicarlo.")
    payload: dict[str, Any] = {
        "customer": customer_id,
        "invoice": invoice_id,
        "amount": -amount_cents,
        "currency": currency.lower(),
        "description": description,
        "metadata": metadata,
    }
    if idempotency_key.strip():
        payload["idempotency_key"] = idempotency_key.strip()
    return stripe.InvoiceItem.create(**payload)


def create_one_time_checkout(
    stripe: Any,
    *,
    customer_id: str,
    price_id: str,
    success_url: str,
    cancel_url: str,
    metadata: dict[str, str],
) -> Any:
    if customer_id.strip() == "" or price_id.strip() == "":
        raise StripeBillingError("Falta cliente o precio para crear el Checkout del módulo.")
    return stripe.checkout.Session.create(
        mode="payment",
        customer=customer_id,
        line_items=[{"price": price_id, "quantity": 1}],
        metadata=metadata,
        success_url=success_url,
        cancel_url=cancel_url,
    )


def construct_webhook_event(stripe: Any, payload: bytes, signature: str, webhook_secret: str) -> Any:
    if webhook_secret.strip() == "":
        raise StripeBillingError("Configura CP_STRIPE_WEBHOOK_SECRET antes de recibir webhooks.")
    return stripe.Webhook.construct_event(payload, signature, webhook_secret)


def cancel_subscription_at_period_end(stripe: Any, subscription_id: str) -> Any:
    if subscription_id.strip() == "":
        raise StripeBillingError("Falta la suscripción Stripe que se quiere cancelar.")
    return stripe.Subscription.modify(subscription_id, cancel_at_period_end=True)


def cancel_subscription_now(stripe: Any, subscription_id: str) -> Any:
    if subscription_id.strip() == "":
        raise StripeBillingError("Falta la suscripción Stripe que se quiere cancelar.")
    return stripe.Subscription.cancel(subscription_id)


def create_customer_portal_session(stripe: Any, *, customer_id: str, return_url: str) -> str:
    if customer_id.strip() == "":
        raise StripeBillingError("Falta el cliente Stripe para abrir el portal de facturación.")
    session = stripe.billing_portal.Session.create(customer=customer_id, return_url=return_url)
    portal_url = str(stripe_object_value(session, "url", "") or "").strip()
    if portal_url == "":
        raise StripeBillingError("Stripe no devolvió la URL del portal de facturación.")
    return portal_url
