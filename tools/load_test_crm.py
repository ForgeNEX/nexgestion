#!/usr/bin/env python3
"""Carga HTTP de solo lectura para una instancia CRM.

No crea, modifica ni borra datos. Para proteger instancias externas, solo permite
localhost por defecto; un host remoto exige --allow-remote de forma explícita.
"""

from __future__ import annotations

import argparse
import concurrent.futures
import json
import random
import ssl
import statistics
import sys
import time
from collections import defaultdict
from dataclasses import dataclass
from typing import Iterable
from urllib.error import HTTPError, URLError
from urllib.parse import urlparse
from urllib.request import Request, urlopen


LOCAL_HOSTS = {"localhost", "127.0.0.1", "::1"}


@dataclass(frozen=True)
class Target:
    label: str
    path: str


@dataclass
class Sample:
    label: str
    elapsed_ms: float
    status: int
    error: str = ""
    response_headers: dict[str, str] | None = None


def relevant_headers(headers: object) -> dict[str, str]:
    if not headers:
        return {}
    result: dict[str, str] = {}
    for name in ("X-RateLimit-Limit", "X-RateLimit-Remaining", "X-RateLimit-Policy", "Retry-After", "Server", "CF-RAY"):
        value = headers.get(name) if hasattr(headers, "get") else None
        if value:
            result[name] = str(value)
    return result


def percentile(values: list[float], q: float) -> float:
    if not values:
        return 0.0
    ordered = sorted(values)
    position = (len(ordered) - 1) * q
    lower, upper = int(position), min(int(position) + 1, len(ordered) - 1)
    if lower == upper:
        return ordered[lower]
    return ordered[lower] + (ordered[upper] - ordered[lower]) * (position - lower)


def latency_summary(samples: list[Sample]) -> dict[str, float]:
    values = [sample.elapsed_ms for sample in samples]
    return {
        "min": round(min(values), 2) if values else 0.0,
        "mean": round(statistics.fmean(values), 2) if values else 0.0,
        "p50": round(percentile(values, 0.50), 2),
        "p95": round(percentile(values, 0.95), 2),
        "p99": round(percentile(values, 0.99), 2),
        "max": round(max(values), 2) if values else 0.0,
    }


def scenario_targets(name: str) -> list[Target]:
    if name == "public":
        return [Target("health", "/api/v1/ping")]
    if name == "crm-read":
        return [
            Target("dashboard", "/api/v1/dashboard"),
            Target("tasks", "/api/v1/tasks?limit=25"),
            Target("calendar", "/api/v1/calendar/events?start=2026-01-01&end=2027-01-01"),
            Target("agent-health", "/api/v1/agent/health"),
        ]
    return [
        Target("staff-bootstrap", "/api/v1/staff/bootstrap"),
        Target("staff-tasks", "/api/v1/staff/tasks?limit=25"),
        Target("staff-modules", "/api/v1/staff/modules"),
    ]


def request_once(base_url: str, target: Target, headers: dict[str, str], timeout: float, context: ssl.SSLContext | None) -> Sample:
    started = time.perf_counter()
    try:
        request = Request(base_url + target.path, headers=headers, method="GET")
        with urlopen(request, timeout=timeout, context=context) as response:
            response.read()
            return Sample(target.label, (time.perf_counter() - started) * 1000, response.status, response_headers=relevant_headers(response.headers))
    except HTTPError as error:
        body = error.read(512).decode("utf-8", errors="replace").strip().replace("\n", " ")
        detail = body[:300] if body else str(error)
        return Sample(target.label, (time.perf_counter() - started) * 1000, error.code, detail, relevant_headers(error.headers))
    except (URLError, TimeoutError, OSError) as error:
        return Sample(target.label, (time.perf_counter() - started) * 1000, 0, str(error))


def worker(
    worker_id: int,
    stop_at: float,
    targets: list[Target],
    base_url: str,
    headers: dict[str, str],
    timeout: float,
    context: ssl.SSLContext | None,
    think_time_min: float,
    think_time_max: float,
) -> list[Sample]:
    samples: list[Sample] = []
    while time.monotonic() < stop_at:
        worker_headers = dict(headers)
        worker_headers["X-Load-Test-Worker"] = str(worker_id)
        samples.append(request_once(base_url, random.choice(targets), worker_headers, timeout, context))
        pause = random.uniform(think_time_min, think_time_max)
        if pause > 0:
            time.sleep(min(pause, max(0.0, stop_at - time.monotonic())))
    return samples


def validate_target(base_url: str, allow_remote: bool) -> str:
    parsed = urlparse(base_url)
    if parsed.scheme not in {"http", "https"} or not parsed.hostname:
        raise ValueError("--base-url debe incluir http(s) y host, por ejemplo http://127.0.0.1:8180")
    if parsed.hostname.lower() not in LOCAL_HOSTS and not allow_remote:
        raise ValueError("El destino no es local. Añade --allow-remote solo para un entorno autorizado.")
    return base_url.rstrip("/")


def main(argv: Iterable[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Prueba de carga HTTP GET para CRM (sin escrituras).")
    parser.add_argument("--base-url", required=True, help="Ej.: http://127.0.0.1:8180")
    parser.add_argument("--scenario", choices=("public", "crm-read", "mobile-read"), default="public")
    parser.add_argument("--clients", type=int, default=40, help="Trabajadores concurrentes (1-200, por defecto 40).")
    parser.add_argument("--duration", type=int, default=180, help="Duración en segundos (por defecto 180).")
    parser.add_argument("--timeout", type=float, default=10.0, help="Timeout HTTP en segundos.")
    parser.add_argument("--think-time-min", type=float, default=0.75, help="Pausa mínima entre acciones de un trabajador.")
    parser.add_argument("--think-time-max", type=float, default=2.5, help="Pausa máxima entre acciones de un trabajador.")
    parser.add_argument("--api-key", default="", help="X-API-Key para escenario crm-read.")
    parser.add_argument("--staff-token", default="", help="X-Staff-Token para escenario mobile-read.")
    parser.add_argument("--allow-remote", action="store_true", help="Confirma una ejecución contra un host no local.")
    parser.add_argument("--insecure", action="store_true", help="Desactiva la validación TLS (solo staging).")
    parser.add_argument("--output", default="", help="Ruta opcional para el informe JSON.")
    args = parser.parse_args(argv)

    try:
        base_url = validate_target(args.base_url, args.allow_remote)
    except ValueError as error:
        parser.error(str(error))
    if not 1 <= args.clients <= 200 or args.duration <= 0 or args.timeout <= 0:
        parser.error("--clients debe estar entre 1 y 200; --duration y --timeout deben ser positivos.")
    if args.think_time_min < 0 or args.think_time_max < args.think_time_min:
        parser.error("El rango de think time debe ser positivo y ordenado.")
    if args.scenario == "crm-read" and not args.api_key:
        parser.error("crm-read requiere --api-key con scopes de lectura.")
    if args.scenario == "mobile-read" and not args.staff_token:
        parser.error("mobile-read requiere --staff-token válido.")

    headers = {"Accept": "application/json", "User-Agent": "NexgestionLoadTest/1.0"}
    if args.api_key:
        headers["X-API-Key"] = args.api_key
    if args.staff_token:
        headers["X-Staff-Token"] = args.staff_token
    context = ssl._create_unverified_context() if args.insecure else None
    targets = scenario_targets(args.scenario)
    stop_at = time.monotonic() + args.duration
    started = time.time()

    all_samples: list[Sample] = []
    with concurrent.futures.ThreadPoolExecutor(max_workers=args.clients) as executor:
        futures = [
            executor.submit(
                worker,
                worker_id,
                stop_at,
                targets,
                base_url,
                headers,
                args.timeout,
                context,
                args.think_time_min,
                args.think_time_max,
            )
            for worker_id in range(1, args.clients + 1)
        ]
        for future in concurrent.futures.as_completed(futures):
            all_samples.extend(future.result())

    elapsed = max(time.time() - started, 0.001)
    grouped: dict[str, list[Sample]] = defaultdict(list)
    for sample in all_samples:
        grouped[sample.label].append(sample)

    report: dict[str, object] = {
        "base_url": base_url,
        "scenario": args.scenario,
        "clients": args.clients,
        "duration_seconds": round(elapsed, 3),
        "think_time_seconds": {"min": args.think_time_min, "max": args.think_time_max},
        "requests": len(all_samples),
        "requests_per_second": round(len(all_samples) / elapsed, 2),
        "endpoints": {},
    }
    for label, samples in sorted(grouped.items()):
        successes = [sample for sample in samples if 200 <= sample.status < 400]
        failures = [sample for sample in samples if sample.status < 200 or sample.status >= 400]
        report["endpoints"][label] = {
            "requests": len(samples),
            "ok": len(successes),
            "errors": len(failures),
            "error_rate_pct": round((len(failures) / len(samples)) * 100, 2) if samples else 0.0,
            "latency_all_ms": latency_summary(samples),
            "latency_success_ms": latency_summary(successes),
            "status_codes": {str(code): sum(1 for sample in samples if sample.status == code) for code in sorted({sample.status for sample in samples})},
            "response_header_samples": {
                str(status): next(
                    (
                        (sample.response_headers or {})
                        for sample in samples
                        if sample.status == status and sample.response_headers
                    ),
                    {},
                )
                for status in sorted({sample.status for sample in samples})
            },
            "error_examples": list(dict.fromkeys(
                sample.error for sample in failures if sample.error
            ))[:3],
        }

    rendered = json.dumps(report, ensure_ascii=False, indent=2)
    print(rendered)
    if args.output:
        with open(args.output, "w", encoding="utf-8") as file:
            file.write(rendered + "\n")
    return 0 if all(sample.status and 200 <= sample.status < 400 for sample in all_samples) else 2


if __name__ == "__main__":
    sys.exit(main())
