#!/usr/bin/env python3
"""Auditoría de solo lectura para preparar la migración Iberlux → Energía.

No inserta, actualiza ni borra. Su salida JSON sirve como evidencia antes de
ejecutar el importador idempotente. Las credenciales se pasan por variables de
entorno o argumentos; nunca se guardan en este archivo.

Ejemplo:
  IBERLUX_DB_PASSWORD='...' python3 modules/energia/tools/iberlux_contracts_preflight.py \
    --host 127.0.0.1 --database ejemplo_origen --output /tmp/iberlux-preflight.json
"""

from __future__ import annotations

import argparse
import json
import os
import sys
from collections import Counter
from datetime import datetime, timezone
from pathlib import Path
from typing import Any, Iterable


REQUIRED_TABLES = (
    "contratos", "clientes", "comercializadoras", "tarifas", "usuarios",
    "gerencias", "comisiones_config", "comisiones_objetivos", "comisiones_reglas",
    "contratos_comisiones",
)
RELATION_TABLES = (
    "usuario_gerencias", "gerencia_comercializadora", "grupos",
    "gerencia_distribuciones", "gerencia_tramos", "gerencia_dist_gerentes",
)
SERVICE_MAP = {
    "luz": "electricidad", "gas": "gas", "fibra": "fibra", "caes": "caes",
    "dual": "mixto", "alarmas": "alarmas",
}
STATE_MAP = {
    "alta": "activo",
    "incidencia": "incidencia",
    "baja": "cancelado",
    "baja anticipada": "baja_anticipada",
    "scoring": "scoring",
    "no firmado": "no_firmado",
    "en trámite": "en_tramite",
    "en tramite": "en_tramite",
    "pendiente comprobación": "pendiente_comprobacion",
    "pendiente comprobacion": "pendiente_comprobacion",
    "pendiente de firma": "pendiente_firma",
    "contratado cae": "contratado_cae",
    "puente": "puente",
    "contratado": "contratado",
    "pendiente de preevaluación": "pendiente_preevaluacion",
    "pendiente de preevaluacion": "pendiente_preevaluacion",
    "viable": "viable",
    "no viable": "no_viable",
    "cortado": "cortado",
    "pendiente documentación": "pendiente_documentacion",
    "pendiente documentacion": "pendiente_documentacion",
    "titular incorrecto": "titular_incorrecto",
    "pendiente de verificación": "pendiente_verificacion",
    "pendiente de verificacion": "pendiente_verificacion",
    "pendiente sms": "pendiente_sms",
}
OPEN_PIPELINE_STATES = (
    "Alta", "Incidencia", "Scoring", "No firmado", "En Trámite",
    "Pendiente Comprobación", "Pendiente de Firma", "Contratado CAE",
    "PUENTE", "Contratado", "Pendiente de Preevaluación", "Viable",
    "Pendiente Documentación", "Pendiente de Verificación", "Pendiente SMS",
)


def query_one(cursor: Any, sql: str, params: Iterable[Any] = ()) -> int:
    cursor.execute(sql, tuple(params))
    row = cursor.fetchone()
    return int((row or {}).get("total", 0))


def rows(cursor: Any, sql: str, params: Iterable[Any] = ()) -> list[dict[str, Any]]:
    cursor.execute(sql, tuple(params))
    return list(cursor.fetchall() or [])


def table_exists(cursor: Any, table: str) -> bool:
    cursor.execute("SHOW TABLES LIKE %s", (table,))
    return cursor.fetchone() is not None


def top_values(cursor: Any, sql: str, limit: int = 20, params: Iterable[Any] = ()) -> list[dict[str, Any]]:
    return rows(cursor, sql + " LIMIT %s", tuple(params) + (limit,))


def inspect(cursor: Any) -> dict[str, Any]:
    available = {table: table_exists(cursor, table) for table in REQUIRED_TABLES}
    relation_tables = {table: table_exists(cursor, table) for table in RELATION_TABLES}
    missing = [table for table, exists in available.items() if not exists]
    if missing:
        return {"ok": False, "missing_tables": missing, "available_tables": available}

    service_distribution = top_values(
        cursor,
        "SELECT COALESCE(tipo_contrato, '') AS value, COUNT(*) AS total "
        "FROM contratos WHERE deleted_at IS NULL GROUP BY tipo_contrato ORDER BY total DESC",
    )
    state_distribution = top_values(
        cursor,
        "SELECT COALESCE(estado, '') AS value, COUNT(*) AS total "
        "FROM contratos WHERE deleted_at IS NULL GROUP BY estado ORDER BY total DESC",
    )
    raw_services = Counter(str(row.get("value") or "").strip().lower() for row in service_distribution)
    unsupported_services = sorted(value for value in raw_services if value and value not in SERVICE_MAP)
    raw_states = Counter(str(row.get("value") or "").strip().lower() for row in state_distribution)
    unsupported_states = sorted(value for value in raw_states if value and value not in STATE_MAP)

    pipeline_placeholders = ", ".join(["%s"] * len(OPEN_PIPELINE_STATES))
    quality = {
        "contracts_active": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL"),
        "contracts_archived": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos WHERE deleted_at IS NOT NULL"),
        "without_client": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL AND cliente_id IS NULL"),
        "without_carrier": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL AND comercializadora_id IS NULL"),
        "without_document": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL AND COALESCE(documento_numero, '') = ''"),
        "without_state": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL AND COALESCE(estado, '') = ''"),
        "without_primary_tariff_for_energy": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL AND tipo_contrato IN ('Luz','CAES','Dual') AND tarifa_id IS NULL"),
        "without_gas_tariff": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL AND tipo_contrato IN ('Gas','Dual') AND tarifa_gas_id IS NULL"),
        "without_cups_for_energy": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL AND tipo_contrato IN ('Luz','CAES','Dual') AND COALESCE(cups, '') = ''"),
        "without_cups_for_gas": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL AND tipo_contrato IN ('Gas','Dual') AND COALESCE(cups_gas, '') = ''"),
        "missing_created_date": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL AND fecha_creacion IS NULL AND created_at IS NULL"),
        "orphan_client": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos c LEFT JOIN clientes cl ON cl.id=c.cliente_id WHERE c.deleted_at IS NULL AND c.cliente_id IS NOT NULL AND cl.id IS NULL"),
        "orphan_carrier": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos c LEFT JOIN comercializadoras co ON co.id=c.comercializadora_id WHERE c.deleted_at IS NULL AND c.comercializadora_id IS NOT NULL AND co.id IS NULL"),
        "orphan_tariff": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos c LEFT JOIN tarifas t ON t.id=c.tarifa_id WHERE c.deleted_at IS NULL AND c.tarifa_id IS NOT NULL AND t.id IS NULL"),
        "duplicate_cups": query_one(cursor, "SELECT COUNT(*) AS total FROM (SELECT cups FROM contratos WHERE deleted_at IS NULL AND COALESCE(cups, '') <> '' GROUP BY cups HAVING COUNT(*) > 1) d"),
        "duplicate_cups_open_pipeline": query_one(cursor, "SELECT COUNT(*) AS total FROM (SELECT cups FROM contratos WHERE deleted_at IS NULL AND COALESCE(cups, '') <> '' AND estado IN (" + pipeline_placeholders + ") GROUP BY cups HAVING COUNT(*) > 1) d", OPEN_PIPELINE_STATES),
        "blocked": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL AND bloqueado=1"),
    }

    references = {
        "clients": query_one(cursor, "SELECT COUNT(*) AS total FROM clientes"),
        "carriers": query_one(cursor, "SELECT COUNT(*) AS total FROM comercializadoras"),
        "tariffs": query_one(cursor, "SELECT COUNT(*) AS total FROM tarifas"),
        "users": query_one(cursor, "SELECT COUNT(*) AS total FROM usuarios"),
        "gerencias": query_one(cursor, "SELECT COUNT(*) AS total FROM gerencias"),
        "commission_configs": query_one(cursor, "SELECT COUNT(*) AS total FROM comisiones_config"),
        "commission_objectives": query_one(cursor, "SELECT COUNT(*) AS total FROM comisiones_objetivos"),
        "commission_rules": query_one(cursor, "SELECT COUNT(*) AS total FROM comisiones_reglas"),
        "historical_commissions": query_one(cursor, "SELECT COUNT(*) AS total FROM contratos_comisiones"),
    }
    relationships: dict[str, Any] = {
        "available_tables": relation_tables,
        "user_gerencia_roles": [],
        "gerencia_carrier_links": 0,
        "legacy_distribution_rows": 0,
        "legacy_tramos_rows": 0,
        "legacy_manager_distribution_rows": 0,
        "groups": 0,
    }
    if relation_tables["usuario_gerencias"]:
        relationships["user_gerencia_roles"] = top_values(
            cursor,
            "SELECT COALESCE(rol, '') AS value, COUNT(*) AS total FROM usuario_gerencias GROUP BY rol ORDER BY total DESC",
        )
    if relation_tables["gerencia_comercializadora"]:
        relationships["gerencia_carrier_links"] = query_one(cursor, "SELECT COUNT(*) AS total FROM gerencia_comercializadora")
    if relation_tables["gerencia_distribuciones"]:
        relationships["legacy_distribution_rows"] = query_one(cursor, "SELECT COUNT(*) AS total FROM gerencia_distribuciones")
    if relation_tables["gerencia_tramos"]:
        relationships["legacy_tramos_rows"] = query_one(cursor, "SELECT COUNT(*) AS total FROM gerencia_tramos")
    if relation_tables["gerencia_dist_gerentes"]:
        relationships["legacy_manager_distribution_rows"] = query_one(cursor, "SELECT COUNT(*) AS total FROM gerencia_dist_gerentes")
    if relation_tables["grupos"]:
        relationships["groups"] = query_one(cursor, "SELECT COUNT(*) AS total FROM grupos")
    warnings: list[str] = []
    if unsupported_services:
        warnings.append("Tipos de contrato sin normalización: " + ", ".join(unsupported_services))
    if unsupported_states:
        warnings.append("Estados sin normalización: " + ", ".join(unsupported_states))
    if quality["orphan_client"] or quality["orphan_carrier"] or quality["orphan_tariff"]:
        warnings.append("Hay referencias huérfanas; deben resolverse mediante mapas de equivalencia antes de importar.")
    if quality["duplicate_cups_open_pipeline"]:
        warnings.append("Hay CUPS duplicados dentro del pipeline abierto; deben revisarse con la cola de desbloqueos antes del corte.")
    elif quality["duplicate_cups"]:
        warnings.append("Los CUPS duplicados detectados están fuera del pipeline abierto; se preservarán como histórico/renovación y no deben bloquear la carga por sí solos.")
    if quality["without_client"]:
        warnings.append("Existen contratos sin cliente Iberlux; el importador deberá crear un titular o dejarlos explícitamente en revisión.")
    missing_relation_tables = [table for table, exists in relation_tables.items() if not exists]
    if missing_relation_tables:
        warnings.append("Faltan relaciones organizativas en Iberlux: " + ", ".join(missing_relation_tables) + ". Deben tratarse explícitamente antes de importar usuarios y gerencias.")

    return {
        "ok": True,
        "available_tables": available,
        "quality": quality,
        "references": references,
        "relationships": relationships,
        "service_normalization": {row["value"]: SERVICE_MAP.get(str(row["value"] or "").strip().lower()) for row in service_distribution},
        "state_normalization": {row["value"]: STATE_MAP.get(str(row["value"] or "").strip().lower()) for row in state_distribution},
        "service_distribution": service_distribution,
        "state_distribution": state_distribution,
        "top_duplicate_cups": top_values(cursor, "SELECT cups AS value, COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL AND COALESCE(cups, '') <> '' GROUP BY cups HAVING COUNT(*) > 1 ORDER BY total DESC", 15),
        "top_duplicate_cups_open_pipeline": top_values(cursor, "SELECT cups AS value, COUNT(*) AS total FROM contratos WHERE deleted_at IS NULL AND COALESCE(cups, '') <> '' AND estado IN (" + pipeline_placeholders + ") GROUP BY cups HAVING COUNT(*) > 1 ORDER BY total DESC", 15, OPEN_PIPELINE_STATES),
        "warnings": warnings,
    }


def main() -> int:
    parser = argparse.ArgumentParser(description="Preflight de solo lectura para contratos Iberlux.")
    parser.add_argument("--host", default=os.getenv("IBERLUX_DB_HOST", "127.0.0.1"))
    parser.add_argument("--port", type=int, default=int(os.getenv("IBERLUX_DB_PORT", "3306")))
    parser.add_argument("--database", default=os.getenv("IBERLUX_DB_NAME", "iberlux"))
    parser.add_argument("--user", default=os.getenv("IBERLUX_DB_USER", ""))
    parser.add_argument("--password", default=os.getenv("IBERLUX_DB_PASSWORD", ""))
    parser.add_argument("--output", help="Archivo JSON de salida; por defecto se escribe en stdout.")
    args = parser.parse_args()
    # Los ficheros de conexión históricos pueden venir de Windows (CRLF).
    # Normalizar aquí evita convertir un espacio o retorno de carro en parte del host.
    args.host = str(args.host).strip()
    args.database = str(args.database).strip()
    args.user = str(args.user).strip()
    args.password = str(args.password).strip()
    try:
        import pymysql  # type: ignore
    except ImportError:
        print("Falta pymysql. Instálalo en el entorno de migración: pip install pymysql", file=sys.stderr)
        return 2
    try:
        connection = pymysql.connect(host=args.host, port=args.port, user=args.user, password=args.password, database=args.database, cursorclass=pymysql.cursors.DictCursor, autocommit=True, read_timeout=30, write_timeout=30)
        with connection.cursor() as cursor:
            result = inspect(cursor)
        connection.close()
    except Exception as exc:  # connection details must not leak through the report
        print("No se pudo ejecutar el preflight de Iberlux: " + str(exc), file=sys.stderr)
        return 1
    result["generated_at"] = datetime.now(timezone.utc).isoformat()
    result["mode"] = "read_only_preflight"
    payload = json.dumps(result, ensure_ascii=False, indent=2) + "\n"
    if args.output:
        Path(args.output).write_text(payload, encoding="utf-8")
    else:
        sys.stdout.write(payload)
    return 0 if result.get("ok") else 3


if __name__ == "__main__":
    raise SystemExit(main())
