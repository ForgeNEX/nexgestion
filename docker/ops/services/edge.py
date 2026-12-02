from __future__ import annotations

import http.cookiejar
import json
import re
import socket
import ssl
import time
import urllib.error
import urllib.parse
import urllib.request

from ..env import parse_bool


def detect_public_ip() -> str:
    for url in ("https://api.ipify.org", "https://ifconfig.me/ip"):
        try:
            with urllib.request.urlopen(url, timeout=6) as resp:
                ip = (resp.read().decode("utf-8", errors="ignore") or "").strip()
                if re.match(r"^[0-9a-fA-F:.]+$", ip):
                    return ip
        except Exception:
            continue
    return ""


def resolve_ips(hostname: str) -> set[str]:
    ips: set[str] = set()
    try:
        infos = socket.getaddrinfo(hostname, None)
    except Exception:
        return ips
    for info in infos:
        sockaddr = info[4]
        if not sockaddr:
            continue
        ip = str(sockaddr[0]).strip()
        if ip:
            ips.add(ip)
    return ips


def wait_dns_points_to_ip(hostname: str, expected_ip: str, timeout_s: int = 180, interval_s: int = 5) -> tuple[bool, str]:
    host = hostname.strip().lower()
    target = expected_ip.strip()
    if host == "" or target == "":
        return False, "hostname/ip vacios para espera DNS"
    deadline = time.time() + max(10, timeout_s)
    last_ips: set[str] = set()
    while time.time() < deadline:
        ips = resolve_ips(host)
        if ips:
            last_ips = ips
        if target in ips:
            return True, f"{host} ya resuelve a {target}"
        time.sleep(max(1, interval_s))
    observed = ",".join(sorted(last_ips)) if last_ips else "sin-respuesta"
    return False, f"{host} no resolvio a {target} en {timeout_s}s (resolvio: {observed})"


def infer_zone_from_domain(domain: str) -> str:
    parts = [p for p in domain.strip().lower().split(".") if p]
    if len(parts) >= 2:
        return ".".join(parts[-2:])
    return domain.strip().lower()


def cloudflare_upsert_a_record(cfg: dict[str, str], fqdn: str, ip: str) -> tuple[bool, str]:
    if not parse_bool(cfg.get("CLOUDFLARE_ENABLED"), False):
        return True, "Cloudflare desactivado"
    token = (cfg.get("CLOUDFLARE_API_TOKEN") or "").strip()
    if token == "":
        return False, "CLOUDFLARE_API_TOKEN vacio"
    if ip.strip() == "":
        return False, "IP publica no detectada para crear A record"

    zone_name = (cfg.get("CLOUDFLARE_ZONE_NAME") or "").strip().lower()
    if zone_name == "":
        zone_name = infer_zone_from_domain(fqdn)

    ttl_raw = (cfg.get("CLOUDFLARE_DNS_TTL") or "120").strip()
    try:
        ttl = int(ttl_raw)
    except ValueError:
        ttl = 120
    proxied = parse_bool(cfg.get("CLOUDFLARE_PROXIED"), False)
    strip_aaaa = parse_bool(cfg.get("CLOUDFLARE_STRIP_AAAA"), True)

    def cf_request(method: str, url: str, payload: dict | None = None) -> dict:
        headers = {
            "Authorization": f"Bearer {token}",
            "Content-Type": "application/json",
            "Accept": "application/json",
        }
        data = None
        if payload is not None:
            data = json.dumps(payload).encode("utf-8")
        req = urllib.request.Request(url, method=method, headers=headers, data=data)
        with urllib.request.urlopen(req, timeout=20) as resp:
            return json.loads(resp.read().decode("utf-8", errors="ignore") or "{}")

    base = "https://api.cloudflare.com/client/v4"
    try:
        zones = cf_request("GET", f"{base}/zones?name={zone_name}&status=active")
        zres = zones.get("result") or []
        if not isinstance(zres, list) or not zres:
            return False, f"No se encontro zona activa en Cloudflare: {zone_name}"
        zone_id = str((zres[0] or {}).get("id", "")).strip()
        if zone_id == "":
            return False, f"Zona sin id: {zone_name}"

        lookup = cf_request("GET", f"{base}/zones/{zone_id}/dns_records?type=A&name={fqdn}")
        records = lookup.get("result") or []
        payload = {
            "type": "A",
            "name": fqdn,
            "content": ip,
            "ttl": ttl,
            "proxied": proxied,
        }
        if isinstance(records, list) and records:
            rec_id = str((records[0] or {}).get("id", "")).strip()
            if rec_id == "":
                return False, f"Record A existente sin id para {fqdn}"
            updated = cf_request("PUT", f"{base}/zones/{zone_id}/dns_records/{rec_id}", payload)
            if updated.get("success") is True:
                msg = f"A record actualizado: {fqdn} -> {ip}"
                if strip_aaaa:
                    try:
                        aaaa_lookup = cf_request("GET", f"{base}/zones/{zone_id}/dns_records?type=AAAA&name={fqdn}")
                        aaaa_records = aaaa_lookup.get("result") or []
                        removed = 0
                        if isinstance(aaaa_records, list):
                            for record in aaaa_records:
                                rec6 = str((record or {}).get("id", "")).strip()
                                if rec6:
                                    deleted = cf_request("DELETE", f"{base}/zones/{zone_id}/dns_records/{rec6}")
                                    if deleted.get("success") is True:
                                        removed += 1
                        if removed > 0:
                            msg += f" | AAAA eliminados: {removed}"
                    except Exception as exc:
                        msg += f" | aviso AAAA: {exc}"
                return True, msg
            return False, f"Cloudflare update fail: {json.dumps(updated, ensure_ascii=False)[:260]}"
        created = cf_request("POST", f"{base}/zones/{zone_id}/dns_records", payload)
        if created.get("success") is True:
            return True, f"A record creado: {fqdn} -> {ip}"
        return False, f"Cloudflare create fail: {json.dumps(created, ensure_ascii=False)[:260]}"
    except Exception as exc:
        return False, f"Cloudflare error: {exc}"


def npmplus_publish_proxy(
    tools: dict[str, str],
    domain: str,
    target_host: str,
    target_port: str,
    expected_public_ip: str = "",
) -> tuple[bool, str]:
    if not parse_bool(tools.get("NPMPLUS_ENABLED"), False):
        return True, "NPMplus desactivado"
    base = (tools.get("NPMPLUS_BASE_URL") or "").rstrip("/")
    email = tools.get("NPMPLUS_EMAIL", "").strip()
    password = tools.get("NPMPLUS_PASSWORD", "").strip()
    if base == "" or email == "" or password == "":
        return False, "Faltan NPMPLUS_BASE_URL/NPMPLUS_EMAIL/NPMPLUS_PASSWORD"

    verify_tls = parse_bool(tools.get("NPMPLUS_VERIFY_TLS"), False)
    cookie_jar = http.cookiejar.CookieJar()
    ssl_ctx = ssl.create_default_context() if verify_tls else ssl._create_unverified_context()
    opener = urllib.request.build_opener(
        urllib.request.HTTPCookieProcessor(cookie_jar),
        urllib.request.HTTPSHandler(context=ssl_ctx),
    )

    def api_json(method: str, url: str, payload: dict | None = None, token: str | None = None) -> tuple[object, dict[str, str]]:
        data = None
        if payload is not None:
            data = json.dumps(payload).encode("utf-8")
        headers = {"Content-Type": "application/json", "Accept": "application/json"}
        if token:
            headers["Authorization"] = f"Bearer {token}"
        req = urllib.request.Request(url, data=data, headers=headers, method=method)
        try:
            with opener.open(req, timeout=15) as resp:
                body = json.loads(resp.read().decode("utf-8", errors="ignore") or "{}")
                resp_headers = {k.lower(): v for k, v in resp.headers.items()}
                return body, resp_headers
        except urllib.error.HTTPError as exc:
            if exc.code not in (307, 308):
                raise
            location = (exc.headers.get("Location", "") or "").strip()
            if location == "":
                raise
            redirected_url = urllib.parse.urljoin(url, location)
            req2 = urllib.request.Request(redirected_url, data=data, headers=headers, method=method)
            with opener.open(req2, timeout=15) as resp2:
                body2 = json.loads(resp2.read().decode("utf-8", errors="ignore") or "{}")
                resp_headers2 = {k.lower(): v for k, v in resp2.headers.items()}
                return body2, resp_headers2

    def req_json(url: str, payload: dict, token: str | None = None) -> tuple[dict, dict[str, str]]:
        body, headers = api_json("POST", url, payload, token=token)
        if isinstance(body, dict):
            return body, headers
        return {}, headers

    def as_result_list(body: object) -> list[dict]:
        if isinstance(body, list):
            return [x for x in body if isinstance(x, dict)]
        if isinstance(body, dict):
            result = body.get("result")
            if isinstance(result, list):
                return [x for x in result if isinstance(x, dict)]
            data = body.get("data")
            if isinstance(data, list):
                return [x for x in data if isinstance(x, dict)]
        return []

    def extract_id(body: object) -> int:
        if isinstance(body, dict):
            for key in ("id", "certificate_id"):
                val = body.get(key)
                if isinstance(val, int) and val > 0:
                    return val
            for key in ("result", "data", "certificate"):
                nested = body.get(key)
                cid = extract_id(nested)
                if cid > 0:
                    return cid
        if isinstance(body, list):
            for item in body:
                cid = extract_id(item)
                if cid > 0:
                    return cid
        return 0

    def find_cert_id_for_domain(cert_list_body: object, wanted_domain: str) -> int:
        wanted = wanted_domain.strip().lower()
        for item in as_result_list(cert_list_body):
            names = item.get("domain_names") or []
            if not isinstance(names, list):
                continue
            normalized = [str(x).strip().lower() for x in names]
            if wanted in normalized:
                cid = extract_id(item)
                if cid > 0:
                    return cid
        return 0

    def find_proxy_for_domain(proxy_list_body: object, wanted_domain: str) -> tuple[int, dict]:
        wanted = wanted_domain.strip().lower()
        for item in as_result_list(proxy_list_body):
            names = item.get("domain_names") or []
            if not isinstance(names, list):
                continue
            normalized = [str(x).strip().lower() for x in names]
            if wanted in normalized:
                pid = extract_id(item)
                if pid > 0:
                    return pid, item
        return 0, {}

    def token_from_headers(resp_headers: dict[str, str]) -> str:
        auth = (resp_headers.get("authorization", "") or "").strip()
        if auth.lower().startswith("bearer "):
            return auth[7:].strip()
        if auth:
            return auth
        for key in ("x-access-token", "x-auth-token", "token"):
            value = (resp_headers.get(key, "") or "").strip()
            if value:
                return value
        set_cookie = (resp_headers.get("set-cookie", "") or "").strip()
        if set_cookie:
            match = re.search(r"(?:^|;\s*)(?:token|access_token|jwt)\s*=\s*([^;]+)", set_cookie, flags=re.IGNORECASE)
            if match:
                return (match.group(1) or "").strip()
        return ""

    token = ""
    auth_diag = ""
    try:
        auth, auth_headers = req_json(base + "/api/tokens", {"identity": email, "secret": password})
        token = str(auth.get("token", "")).strip() or str(auth.get("access_token", "")).strip()
        if token == "" and isinstance(auth.get("data"), dict):
            token = str((auth.get("data") or {}).get("token", "")).strip()
        if token == "":
            token = token_from_headers(auth_headers)
        if token == "":
            auth_diag = json.dumps(auth, ensure_ascii=False)[:320]
    except Exception as exc:
        auth_diag = str(exc)
    if token == "":
        try:
            auth2, auth2_headers = req_json(base + "/api/tokens", {"email": email, "password": password})
            token = str(auth2.get("token", "")).strip() or str(auth2.get("access_token", "")).strip()
            if token == "" and isinstance(auth2.get("data"), dict):
                token = str((auth2.get("data") or {}).get("token", "")).strip()
            if token == "":
                token = token_from_headers(auth2_headers)
            if token == "" and auth_diag == "":
                auth_diag = json.dumps(auth2, ensure_ascii=False)[:320]
        except Exception as exc:
            if auth_diag == "":
                auth_diag = str(exc)
    if token == "" and not any(True for _ in cookie_jar):
        msg = "NPMplus no devolvio token"
        if auth_diag:
            msg += f" | auth={auth_diag}"
        return False, msg

    scheme = (tools.get("NPMPLUS_SCHEME") or "http").strip().lower()
    if scheme not in {"http", "https"}:
        scheme = "http"
    acme_email = (tools.get("NPMPLUS_ACME_EMAIL") or "").strip()
    auto_tls = parse_bool(tools.get("NPMPLUS_AUTO_TLS"), True)
    tls_expected = auto_tls and "." in domain
    if tls_expected and acme_email == "":
        return False, "TLS automatico habilitado pero falta NPMPLUS_ACME_EMAIL"
    if tls_expected and expected_public_ip.strip():
        wait_s_raw = (tools.get("NPMPLUS_DNS_WAIT_SECONDS") or "180").strip()
        try:
            wait_s = int(wait_s_raw)
        except ValueError:
            wait_s = 180
        ok_dns, msg_dns = wait_dns_points_to_ip(domain, expected_public_ip.strip(), timeout_s=wait_s, interval_s=5)
        if not ok_dns:
            return False, f"DNS no propagado para TLS: {msg_dns}"
        print(f"NPMplus TLS precheck DNS: {msg_dns}")

    certificate_id: int | str = 0
    tls_note = ""
    if auto_tls and acme_email and "." in domain:
        try:
            existing, _ = api_json("GET", base + "/api/nginx/certificates", None, token=(token or None))
            certificate_id = find_cert_id_for_domain(existing, domain)
            if isinstance(certificate_id, int) and certificate_id > 0:
                tls_note = "cert existente reutilizado"
            if certificate_id == 0:
                cert_payload_variants = [
                    {"provider": "letsencrypt", "nice_name": domain, "domain_names": [domain]},
                    {
                        "provider": "letsencrypt",
                        "nice_name": domain,
                        "domain_names": [domain],
                        "letsencrypt_email": acme_email,
                        "letsencrypt_agree": True,
                    },
                    {
                        "provider": "letsencrypt",
                        "nice_name": domain,
                        "domain_names": [domain],
                        "letsencrypt_email": acme_email,
                        "letsencrypt_agree": True,
                        "dns_challenge": False,
                    },
                ]
                if parse_bool(tools.get("NPMPLUS_CERT_USE_META"), False):
                    cert_payload_variants.append(
                        {
                            "provider": "letsencrypt",
                            "nice_name": domain,
                            "domain_names": [domain],
                            "meta": {
                                "letsencrypt_email": acme_email,
                                "letsencrypt_agree": True,
                                "dns_challenge": False,
                            },
                        }
                    )
                create_errors: list[str] = []
                for cert_payload in cert_payload_variants:
                    try:
                        cert_created, _ = req_json(base + "/api/nginx/certificates", cert_payload, token=(token or None))
                        cid = extract_id(cert_created)
                        if cid > 0:
                            certificate_id = cid
                            tls_note = "cert solicitado a certbot"
                            break
                    except urllib.error.HTTPError as h_exc:
                        raw = h_exc.read().decode("utf-8", errors="ignore")
                        create_errors.append(f"HTTP {h_exc.code}: {raw[:180]}")
                    except Exception as exc:
                        create_errors.append(str(exc))
                if certificate_id == 0:
                    for _ in range(10):
                        time.sleep(2)
                        refreshed, _ = api_json("GET", base + "/api/nginx/certificates", None, token=(token or None))
                        cid2 = find_cert_id_for_domain(refreshed, domain)
                        if cid2 > 0:
                            certificate_id = cid2
                            tls_note = "cert solicitado a certbot (id detectado por listado)"
                            break
                if certificate_id == 0 and create_errors:
                    tls_note = f"solicitud cert fallo ({' | '.join(create_errors[:2])})"
        except Exception as exc:
            tls_note = f"sin TLS automatico ({exc})"

    def base_proxy_payload() -> dict[str, object]:
        return {
            "domain_names": [domain],
            "forward_scheme": scheme,
            "forward_host": target_host,
            "forward_port": int(target_port),
        }

    def proxy_create_payload_variants() -> list[dict[str, object]]:
        base_payload = base_proxy_payload()
        return [
            dict(base_payload),
            {**base_payload, "block_exploits": True},
            {**base_payload, "allow_websocket_upgrade": True},
            {**base_payload, "block_exploits": True, "allow_websocket_upgrade": True},
        ]

    def proxy_update_payload_variants() -> list[dict[str, object]]:
        base_payload = {**base_proxy_payload(), "block_exploits": True, "allow_websocket_upgrade": True}
        if not (isinstance(certificate_id, int) and certificate_id > 0):
            return [base_payload]
        return [
            {**base_payload, "certificate_id": certificate_id},
            {**base_payload, "certificate_id": certificate_id, "ssl_forced": True},
            {**base_payload, "certificate_id": certificate_id, "ssl_forced": True, "http2_support": True},
        ]

    def update_existing_proxy(proxy_id: int) -> tuple[bool, str]:
        errors: list[str] = []
        for update_payload in proxy_update_payload_variants():
            try:
                api_json("PUT", f"{base}/api/nginx/proxy-hosts/{proxy_id}", update_payload, token=(token or None))
                if isinstance(certificate_id, int) and certificate_id > 0:
                    return True, f"Proxy actualizado con TLS ({tls_note or 'certbot'})"
                return True, "Proxy actualizado"
            except urllib.error.HTTPError as exc:
                raw = exc.read().decode("utf-8", errors="ignore")
                errors.append(f"HTTP {exc.code}: {raw[:180]}")
            except Exception as exc:
                errors.append(str(exc))
        return False, " | ".join(errors[:2]) if errors else "No se pudo actualizar proxy"

    create_errors: list[str] = []
    created_proxy_id = 0
    try:
        hosts, _ = api_json("GET", base + "/api/nginx/proxy-hosts", None, token=(token or None))
        existing_proxy_id, _existing_proxy = find_proxy_for_domain(hosts, domain)
        if existing_proxy_id > 0:
            ok_update, msg_update = update_existing_proxy(existing_proxy_id)
            if ok_update:
                if isinstance(certificate_id, int) and certificate_id > 0:
                    return True, f"Proxy existente actualizado con TLS ({tls_note or 'certbot'})"
                if tls_expected:
                    return False, f"Proxy existente sin TLS: no se obtuvo certificado para {domain} ({tls_note or 'sin detalle'})"
                return True, "Proxy existente actualizado"
            return False, f"Proxy existente no pudo actualizarse: {msg_update}"

        for payload in proxy_create_payload_variants():
            try:
                created_body, _ = req_json(base + "/api/nginx/proxy-hosts", payload, token=(token or None))
                created_proxy_id = extract_id(created_body)
                break
            except urllib.error.HTTPError as exc:
                raw = exc.read().decode("utf-8", errors="ignore")
                create_errors.append(f"HTTP {exc.code}: {raw[:180]}")
            except Exception as exc:
                create_errors.append(str(exc))

        if created_proxy_id == 0:
            hosts, _ = api_json("GET", base + "/api/nginx/proxy-hosts", None, token=(token or None))
            created_proxy_id, _ = find_proxy_for_domain(hosts, domain)

        if created_proxy_id > 0 and isinstance(certificate_id, int) and certificate_id > 0:
            ok_update, msg_update = update_existing_proxy(created_proxy_id)
            if ok_update:
                return True, msg_update
            return False, f"Proxy creado pero TLS no pudo aplicarse: {msg_update}"
        if created_proxy_id > 0:
            if tls_expected:
                return False, f"No se obtuvo certificado TLS para {domain} ({tls_note or 'sin detalle'})"
            if tls_note:
                return True, f"Proxy creado en NPMplus ({tls_note})"
            return True, "Proxy creado en NPMplus (sin TLS automatico)"
        if create_errors:
            return False, f"Error NPMplus create: {' | '.join(create_errors[:2])}"
        return False, "Error NPMplus create: no se pudo confirmar el proxy"
    except urllib.error.HTTPError as exc:
        raw = exc.read().decode("utf-8", errors="ignore")
        if exc.code in (400, 409) and ("domain" in raw.lower() or "exists" in raw.lower() or "already" in raw.lower()):
            try:
                hosts, _ = api_json("GET", base + "/api/nginx/proxy-hosts", None, token=(token or None))
                proxy_id, _current = find_proxy_for_domain(hosts, domain)
                if proxy_id > 0:
                    ok_update, msg_update = update_existing_proxy(proxy_id)
                    if ok_update:
                        if isinstance(certificate_id, int) and certificate_id > 0:
                            return True, f"Proxy existente actualizado con TLS ({tls_note or 'certbot'})"
                        if tls_expected:
                            return False, f"Proxy existente sin TLS: no se obtuvo certificado para {domain} ({tls_note or 'sin detalle'})"
                        return True, "Proxy existente actualizado (sin TLS automatico)"
                    return False, f"Proxy existia pero no se pudo actualizar: {msg_update}"
            except Exception as up_exc:
                return False, f"Proxy existia pero no se pudo actualizar: {up_exc}"
            return True, "Proxy ya existia en NPMplus"
        return False, f"Error NPMplus {exc.code}: {raw[:240]}"
    except Exception as exc:
        return False, f"Error NPMplus: {exc}"
