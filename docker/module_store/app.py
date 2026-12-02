from __future__ import annotations

import hashlib
import html
import hmac
import json
import os
import secrets
import smtplib
import ssl
import time
from email.message import EmailMessage
from pathlib import Path
from typing import Any
from urllib.parse import urlencode
from urllib.request import Request, urlopen

from flask import Flask, jsonify, redirect, request, send_file, send_from_directory, session
from werkzeug.security import check_password_hash, generate_password_hash
from store_db import (
    ensure_root_admin,
    ensure_schema,
    load_catalog_state,
    load_categories_state,
    load_licenses_state,
    load_registrations_state,
    load_submissions_state,
    load_users_state,
    save_catalog_state,
    save_categories_state,
    save_licenses_state,
    save_registrations_state,
    save_submissions_state,
    save_users_state,
)

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = Path(os.environ.get("STORE_DATA_PATH", str(BASE_DIR / "data"))).resolve()
PACKAGES_DIR = Path(os.environ.get("STORE_PACKAGES_DIR", str(DATA_DIR / "packages"))).resolve()
PUBLIC_DIR = Path(os.environ.get("STORE_PUBLIC_DIR", str(DATA_DIR / "public"))).resolve()
BACKUP_DIR = Path(os.environ.get("STORE_BACKUP_DIR", str(DATA_DIR / "catalog" / "_backups"))).resolve()

STORE_SHARED_SECRET = os.environ.get("STORE_SHARED_SECRET", "")
STORE_ADMIN_TOKEN = os.environ.get("STORE_ADMIN_TOKEN", "")
STORE_SESSION_SECRET = os.environ.get("STORE_SESSION_SECRET", STORE_SHARED_SECRET or "change-me-store-session")
DOWNLOAD_TOKEN_TTL = int(os.environ.get("STORE_DOWNLOAD_TOKEN_TTL", "300"))
STORE_HOST = (os.environ.get("STORE_HOST", "store.nexgestion.es") or "").strip().lower()
PLUGINS_HOST = (os.environ.get("PLUGINS_HOST", "plugins.nexgestion.es") or "").strip().lower()
THEMES_HOST = (os.environ.get("THEMES_HOST", "themes.nexgestion.es") or "").strip().lower()
STORE_ADMIN_EMAIL = (os.environ.get("STORE_ADMIN_EMAIL", "admin@nexgestion.es") or "").strip().lower()
STORE_ADMIN_PASSWORD = os.environ.get("STORE_ADMIN_PASSWORD", "change_me_store_admin_password")
STORE_SESSION_COOKIE_DOMAIN = (os.environ.get("STORE_SESSION_COOKIE_DOMAIN", ".nexgestion.es") or "").strip()
STORE_TURNSTILE_SITE_KEY = (os.environ.get("STORE_TURNSTILE_SITE_KEY", "") or "").strip()
STORE_TURNSTILE_SECRET_KEY = (os.environ.get("STORE_TURNSTILE_SECRET_KEY", "") or "").strip()
STORE_REGISTER_MIN_SECONDS = int(os.environ.get("STORE_REGISTER_MIN_SECONDS", "3"))
STORE_VERIFY_CODE_TTL = int(os.environ.get("STORE_VERIFY_CODE_TTL", "1800"))

app = Flask(__name__)
app.secret_key = STORE_SESSION_SECRET
app.config["SESSION_COOKIE_NAME"] = "nex_store_sid"
app.config["SESSION_COOKIE_SAMESITE"] = "Lax"
app.config["SESSION_COOKIE_SECURE"] = True
if STORE_SESSION_COOKIE_DOMAIN != "":
    app.config["SESSION_COOKIE_DOMAIN"] = STORE_SESSION_COOKIE_DOMAIN


def ensure_paths() -> None:
    BACKUP_DIR.mkdir(parents=True, exist_ok=True)
    PACKAGES_DIR.mkdir(parents=True, exist_ok=True)
    PUBLIC_DIR.mkdir(parents=True, exist_ok=True)
    ensure_schema()
    _ensure_default_categories()
    if STORE_ADMIN_EMAIL != "" and STORE_ADMIN_PASSWORD != "":
        ensure_root_admin(STORE_ADMIN_EMAIL, generate_password_hash(STORE_ADMIN_PASSWORD))


def load_catalog() -> dict[str, Any]:
    ensure_paths()
    return load_catalog_state()


def save_catalog(data: dict[str, Any]) -> None:
    save_catalog_state(data)


def load_users() -> dict[str, Any]:
    ensure_paths()
    return load_users_state()


def save_users(data: dict[str, Any]) -> None:
    save_users_state(data)


def esc(value: Any) -> str:
    return html.escape(str(value if value is not None else ""), quote=True)


def load_submissions() -> dict[str, Any]:
    ensure_paths()
    return load_submissions_state()


def save_submissions(data: dict[str, Any]) -> None:
    save_submissions_state(data)


def load_registrations() -> dict[str, Any]:
    ensure_paths()
    return load_registrations_state()


def save_registrations(data: dict[str, Any]) -> None:
    save_registrations_state(data)


def load_licenses() -> dict[str, Any]:
    ensure_paths()
    return load_licenses_state()


def save_licenses(data: dict[str, Any]) -> None:
    save_licenses_state(data)


def load_categories() -> dict[str, Any]:
    ensure_paths()
    return load_categories_state()


def save_categories(data: dict[str, Any]) -> None:
    save_categories_state(data)


def _ensure_default_categories() -> None:
    current = load_categories_state().get("categories", [])
    if isinstance(current, list) and current:
        return
    save_categories_state(
        {
            "categories": [
                {"slug": "crm", "name": "CRM", "type": "plugin"},
                {"slug": "ventas", "name": "Ventas", "type": "plugin"},
                {"slug": "productividad", "name": "Productividad", "type": "plugin"},
                {"slug": "corporativo", "name": "Corporativo", "type": "theme"},
                {"slug": "minimal", "name": "Minimal", "type": "theme"},
            ]
        }
    )


def slugify(value: str) -> str:
    raw = (value or "").strip().lower()
    out = []
    last_dash = False
    for ch in raw:
        if ("a" <= ch <= "z") or ("0" <= ch <= "9"):
            out.append(ch)
            last_dash = False
            continue
        if ch in {" ", "_", "-", "/"} and not last_dash:
            out.append("-")
            last_dash = True
    slug = "".join(out).strip("-")
    return slug[:64]


def category_map_by_type() -> dict[str, list[dict[str, str]]]:
    rows = load_categories().get("categories", [])
    out: dict[str, list[dict[str, str]]] = {"plugin": [], "theme": []}
    if not isinstance(rows, list):
        return out
    for row in rows:
        if not isinstance(row, dict):
            continue
        ctype = str(row.get("type", "")).strip().lower()
        if ctype not in {"plugin", "theme"}:
            continue
        slug = slugify(str(row.get("slug", "")))
        name = str(row.get("name", "")).strip()
        if slug == "" or name == "":
            continue
        out[ctype].append({"slug": slug, "name": name, "type": ctype})
    for k in ["plugin", "theme"]:
        out[k] = sorted(out[k], key=lambda x: x["name"].lower())
    return out


def has_license(crm_id: str, slug: str) -> bool:
    return has_license_for_identity(crm_id, "", slug)


def has_license_for_identity(crm_id: str, email: str, slug: str) -> bool:
    if not crm_id and not email:
        return False
    licenses = load_licenses().get("licenses", [])
    slug = slug.strip().lower()
    crm_id = crm_id.strip().lower()
    email = email.strip().lower()
    for lic in licenses:
        lic_slug = str(lic.get("slug", "")).strip().lower()
        if lic_slug != slug:
            continue
        lic_crm = str(lic.get("crm_id", "")).strip().lower()
        lic_email = str(lic.get("email", "")).strip().lower()
        if crm_id != "" and lic_crm == crm_id:
            return True
        if email != "" and lic_email == email:
            return True
    return False


def grant_license(slug: str, crm_id: str, email: str, source: str = "manual") -> None:
    slug = slug.strip().lower()
    if slug == "":
        return
    crm_id = crm_id.strip().lower()
    email = email.strip().lower()
    db = load_licenses()
    rows = db.get("licenses", [])
    if not isinstance(rows, list):
        rows = []
    exists = any(
        isinstance(r, dict)
        and str(r.get("slug", "")).strip().lower() == slug
        and (
            (crm_id != "" and str(r.get("crm_id", "")).strip().lower() == crm_id)
            or (email != "" and str(r.get("email", "")).strip().lower() == email)
        )
        for r in rows
    )
    if exists:
        return
    rows.append({"slug": slug, "crm_id": crm_id, "email": email, "source": source, "created_at": int(time.time())})
    db["licenses"] = rows
    save_licenses(db)


def sign_download(path_rel: str, sha256: str, expires: int) -> str:
    payload = f"{path_rel}|{sha256}|{expires}"
    return hmac.new(STORE_SHARED_SECRET.encode("utf-8"), payload.encode("utf-8"), hashlib.sha256).hexdigest()


def sign_package_sha(sha256: str) -> str:
    return hmac.new(STORE_SHARED_SECRET.encode("utf-8"), sha256.encode("utf-8"), hashlib.sha256).hexdigest()


def verify_crm_signature() -> bool:
    if not STORE_SHARED_SECRET:
        return True
    crm_id = request.headers.get("X-CRM-ID", "").strip()
    ts = request.headers.get("X-CRM-TS", "").strip()
    sign = request.headers.get("X-CRM-SIGN", "").strip().lower()
    if not crm_id or not ts or not sign:
        return False
    try:
        ts_int = int(ts)
    except Exception:
        return False
    if abs(int(time.time()) - ts_int) > 300:
        return False
    body_raw = request.get_data(as_text=True) or ""
    canonical = f"{request.method}\n{request.path}" + (f"?{request.query_string.decode('utf-8')}" if request.query_string else "") + f"\n{ts}\n{body_raw}"
    expected = hmac.new(STORE_SHARED_SECRET.encode("utf-8"), canonical.encode("utf-8"), hashlib.sha256).hexdigest()
    return hmac.compare_digest(expected, sign)


def detect_view_type_from_host() -> str:
    forced = str(request.args.get("type", "")).strip().lower()
    if forced in {"plugin", "theme", "all"}:
        return forced
    host = (request.host.split(":", 1)[0] if request.host else "").strip().lower()
    if host == PLUGINS_HOST or host.startswith("plugins."):
        return "plugin"
    if host == THEMES_HOST or host.startswith("themes."):
        return "theme"
    return "all"


def smtp_send(subject: str, body: str, to_email: str) -> tuple[bool, str]:
    host = (os.environ.get("STORE_SMTP_HOST", "") or "").strip()
    port = int((os.environ.get("STORE_SMTP_PORT", "") or "587").strip())
    enc = (os.environ.get("STORE_SMTP_ENCRYPTION", "tls") or "tls").strip().lower()
    user = (os.environ.get("STORE_SMTP_USER", "") or "").strip()
    pwd = (os.environ.get("STORE_SMTP_PASS", "") or "").strip()
    from_email = (os.environ.get("STORE_SMTP_FROM_EMAIL", "") or "").strip()
    from_name = (os.environ.get("STORE_SMTP_FROM_NAME", "NEX Store") or "NEX Store").strip()
    if host == "" or from_email == "" or to_email.strip() == "":
        return False, "SMTP de Store incompleto"

    msg = EmailMessage()
    msg["Subject"] = subject
    msg["From"] = f"{from_name} <{from_email}>"
    msg["To"] = to_email.strip()
    msg.set_content(body)
    try:
        if enc == "ssl":
            with smtplib.SMTP_SSL(host, port, timeout=20, context=ssl.create_default_context()) as s:
                if user:
                    s.login(user, pwd)
                s.send_message(msg)
            return True, "ok"
        with smtplib.SMTP(host, port, timeout=20) as s:
            s.ehlo()
            if enc == "tls":
                s.starttls(context=ssl.create_default_context())
                s.ehlo()
            if user:
                s.login(user, pwd)
            s.send_message(msg)
        return True, "ok"
    except Exception as exc:
        return False, str(exc)


def store_turnstile_enabled() -> bool:
    return STORE_TURNSTILE_SITE_KEY != "" and STORE_TURNSTILE_SECRET_KEY != ""


def verify_turnstile_token(token: str, remote_ip: str = "") -> tuple[bool, str]:
    token = str(token or "").strip()
    if not store_turnstile_enabled():
        return True, "disabled"
    if token == "":
        return False, "Completa la verificación de seguridad."
    payload = urlencode(
        {
            "secret": STORE_TURNSTILE_SECRET_KEY,
            "response": token,
            "remoteip": remote_ip.strip(),
        }
    ).encode("utf-8")
    req = Request(
        "https://challenges.cloudflare.com/turnstile/v0/siteverify",
        data=payload,
        headers={"Content-Type": "application/x-www-form-urlencoded"},
        method="POST",
    )
    try:
        with urlopen(req, timeout=15) as resp:
            parsed = json.loads(resp.read().decode("utf-8"))
        if bool(parsed.get("success")):
            return True, "ok"
        errors = parsed.get("error-codes", [])
        if isinstance(errors, list) and errors:
            return False, "Turnstile rechazó la validación: " + ", ".join(str(x) for x in errors[:3])
        return False, "No se pudo validar Turnstile."
    except Exception as exc:
        return False, f"Fallo verificando Turnstile: {exc}"


def generate_store_verification_code() -> str:
    return f"{secrets.randbelow(1000000):06d}"


def send_store_verification_email(name: str, email: str, code: str) -> tuple[bool, str]:
    body = (
        f"Hola {name},\n\n"
        "Tu cuenta en NEX Store está casi lista.\n\n"
        f"Código de confirmación: {code}\n\n"
        f"Este código caduca en {max(1, STORE_VERIFY_CODE_TTL // 60)} minutos.\n"
        "Si no solicitaste esta cuenta, ignora este mensaje."
    )
    return smtp_send("Confirma tu cuenta de NEX Store", body, email)


def parse_media_urls(raw: str) -> list[str]:
    urls: list[str] = []
    for line in (raw or "").replace("\r", "\n").split("\n"):
        value = line.strip()
        if value == "":
            continue
        if value.startswith("http://") or value.startswith("https://"):
            urls.append(value)
    seen: set[str] = set()
    out: list[str] = []
    for u in urls:
        if u in seen:
            continue
        seen.add(u)
        out.append(u)
    return out[:12]


def is_admin() -> bool:
    return bool(session.get("store_auth", False) and session.get("store_role") == "admin")


def is_publisher() -> bool:
    return bool(session.get("store_auth", False) and session.get("store_role") in {"admin", "developer"})


def normalize_store_role(value: Any) -> str:
    role = str(value or "client").strip().lower()
    if role not in {"client", "developer", "admin"}:
        role = "client"
    return role


def normalize_store_group(value: Any, role: str) -> str:
    group = str(value or "").strip().lower()
    if group == "":
        return role
    return group[:64]


def normalize_store_status(value: Any) -> str:
    status = str(value or "active").strip().lower()
    if status not in {"active", "disabled", "pending"}:
        status = "active"
    return status


def store_role_label(role: str) -> str:
    return {
        "client": "Cliente",
        "developer": "Desarrollador",
        "admin": "Admin",
    }.get(role, role.capitalize())


def store_status_label(status: str) -> str:
    return {
        "active": "Activa",
        "disabled": "Desactivada",
        "pending": "Pendiente",
    }.get(status, status.capitalize())


def load_store_users_list() -> list[dict[str, Any]]:
    db = load_users()
    rows = db.get("users", [])
    if not isinstance(rows, list):
        rows = []
    changed = False
    normalized: list[dict[str, Any]] = []
    for raw in rows:
        if not isinstance(raw, dict):
            continue
        row = dict(raw)
        role = normalize_store_role(row.get("role", "client"))
        status = normalize_store_status(row.get("status", "active"))
        group = normalize_store_group(row.get("group", ""), role)
        if row.get("role") != role:
            row["role"] = role
            changed = True
        if row.get("status") != status:
            row["status"] = status
            changed = True
        if row.get("group") != group:
            row["group"] = group
            changed = True
        if not row.get("id"):
            row["id"] = secrets.token_hex(8)
            changed = True
        if bool(row.get("system_admin")):
            if row.get("role") != "admin":
                row["role"] = "admin"
                changed = True
            if row.get("group") != "admin":
                row["group"] = "admin"
                changed = True
            if row.get("status") != "active":
                row["status"] = "active"
                changed = True
        normalized.append(row)
    if STORE_ADMIN_EMAIL != "":
        root = next((u for u in normalized if str(u.get("email", "")).strip().lower() == STORE_ADMIN_EMAIL), None)
        if root is None:
            normalized.append(
                {
                    "id": secrets.token_hex(8),
                    "name": "Admin Store",
                    "email": STORE_ADMIN_EMAIL,
                    "password_hash": generate_password_hash(STORE_ADMIN_PASSWORD),
                    "role": "admin",
                    "group": "admin",
                    "status": "active",
                    "system_admin": True,
                    "created_at": int(time.time()),
                }
            )
            changed = True
        else:
            if not bool(root.get("system_admin")):
                root["system_admin"] = True
                changed = True
            if str(root.get("role", "")).strip().lower() != "admin":
                root["role"] = "admin"
                changed = True
            if str(root.get("group", "")).strip().lower() != "admin":
                root["group"] = "admin"
                changed = True
            if str(root.get("status", "")).strip().lower() != "active":
                root["status"] = "active"
                changed = True
            if str(root.get("password_hash", "")).strip() == "":
                root["password_hash"] = generate_password_hash(STORE_ADMIN_PASSWORD)
                changed = True
    if changed:
        db["users"] = normalized
        save_users(db)
    return normalized


def save_store_users_list(rows: list[dict[str, Any]]) -> None:
    save_users({"users": rows})


def find_store_user_by_id(user_id: str) -> dict[str, Any] | None:
    user_id = str(user_id or "").strip()
    if user_id == "":
        return None
    for row in load_store_users_list():
        if str(row.get("id", "")).strip() == user_id:
            return row
    return None


def load_catalog_modules() -> list[dict[str, Any]]:
    data = load_catalog()
    rows = data.get("modules", [])
    if not isinstance(rows, list):
        return []
    return [row for row in rows if isinstance(row, dict)]


def save_catalog_modules(rows: list[dict[str, Any]]) -> None:
    data = load_catalog()
    data["modules"] = rows
    save_catalog(data)


def find_catalog_module_by_slug(slug: str) -> dict[str, Any] | None:
    slug = str(slug or "").strip().lower()
    if slug == "":
        return None
    for row in load_catalog_modules():
        if str(row.get("slug", "")).strip().lower() == slug:
            return row
    return None


def web_layout(title: str, content: str) -> str:
    auth_link = "<a class='btn dark' href='/logout'>Cerrar Sesión</a>" if session.get("store_auth") else "<a class='btn dark' href='/login'>Entrar</a>"
    role = str(session.get("store_role", "")).strip().lower()
    admin_link = "<a class='btn dark' href='/admin'>Admin</a>" if role == "admin" else ""
    publisher_link = "<a class='btn dark' href='/publisher'>Panel Dev</a>" if role in {"admin", "developer"} else ""
    library_link = "<a class='btn dark' href='/library'>Biblioteca</a>" if session.get("store_auth") else ""
    hazte_dev_link = "<a class='btn dark' href='/hazte-desarrollador'>Hazte Desarrollador</a>" if role not in {"admin", "developer"} else ""
    return (
        "<!doctype html><html><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'>"
        f"<title>{title}</title>"
        "<script src='https://cdn.tailwindcss.com'></script>"
        "<script>tailwind.config={theme:{extend:{colors:{accent:'#FF3333'}}}}; </script>"
        "<link href='https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;600;700;800;900&display=swap' rel='stylesheet'>"
        "<style>"
        ":root{--primary:#000;--accent:#FF3333;--bg:#f4f4f5;--card-bg:#ffffff;--text:#000;--text-muted:#52525b;--border:#000}*{box-sizing:border-box}"
        "body{margin:0;font-family:'Space Grotesk',system-ui,-apple-system,sans-serif;background:var(--bg);color:var(--text);line-height:1.5;min-height:100vh;display:flex;flex-direction:column;overflow-x:hidden;}"
        ".top{position:sticky;top:0;background:var(--primary);color:#fff;border-bottom:4px solid var(--primary);z-index:100}"
        ".wrap{max-width:1200px;margin:0 auto;padding:24px}.brand{font-weight:900;letter-spacing:-.05em;font-size:32px;text-decoration:none;color:#fff;text-transform:uppercase;}.brand b{color:var(--accent)}"
        "main.wrap{flex:1;width:100%}"
        ".btn{padding:10px 20px;border-radius:0;border:3px solid var(--primary);background:#fff;color:var(--primary);text-decoration:none;font-weight:800;font-size:14px;text-transform:uppercase;transition:all 0.2s;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;box-shadow:4px 4px 0px 0px var(--primary)}"
        ".btn:hover{transform:translate(-2px,-2px);box-shadow:6px 6px 0px 0px var(--primary);}"
        ".btn:active{transform:translate(4px,4px);box-shadow:0px 0px 0px 0px var(--primary);}"
        ".btn.red{background:var(--accent);color:#fff;border-color:var(--primary);box-shadow:4px 4px 0px 0px var(--primary)}"
        ".btn.red:hover{box-shadow:6px 6px 0px 0px var(--primary);transform:translate(-2px,-2px);}"
        ".btn.red:active{box-shadow:0px 0px 0px 0px var(--primary);transform:translate(4px,4px);}"
        ".btn.dark{background:#000;color:#fff;border-color:#fff;box-shadow:4px 4px 0px 0px var(--accent)}"
        ".btn.dark:hover{box-shadow:6px 6px 0px 0px var(--accent);transform:translate(-2px,-2px);}"
        ".btn.dark:active{box-shadow:0px 0px 0px 0px var(--accent);transform:translate(4px,4px);}"
        ".card{background:var(--card-bg);border-radius:0;border:3px solid var(--primary);box-shadow:8px 8px 0px 0px var(--primary);overflow:hidden;transition:all 0.3s;display:flex;flex-direction:column;}"
        ".card:hover{transform:translate(-4px,-4px);box-shadow:12px 12px 0px 0px var(--accent)}"
        ".card-body{padding:24px;display:flex;flex-direction:column;flex:1;}"
        ".grid{display:grid;grid-template-columns:repeat(auto-fill, minmax(320px, 1fr));gap:40px;padding-bottom:40px}"
        ".cover{width:100%;height:220px;object-fit:cover;display:block;background:#f1f5f9;border-bottom:3px solid var(--primary)} .cover-empty{display:flex;align-items:center;justify-content:center;font-weight:900;color:var(--primary);font-size:42px;background:var(--accent);border-bottom:3px solid var(--primary);}"
        ".badge{padding:6px 12px;border-radius:0;border:3px solid var(--primary);font-size:12px;font-weight:900;background:var(--accent);color:#fff;text-transform:uppercase;box-shadow:3px 3px 0px 0px var(--primary);}"
        ".meta{display:flex;justify-content:space-between;align-items:center;margin-top:auto;padding-top:20px;border-top:3px dashed var(--border)}.muted{color:var(--text-muted);font-size:15px;font-weight:700}.row{display:flex;gap:12px;flex-wrap:wrap}"
        ".form-row{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px}.input,.textarea,.select{width:100%;padding:14px 18px;border-radius:0;border:3px solid var(--primary);background:#fff;font-family:inherit;font-size:16px;font-weight:700;transition:all 0.2s;box-shadow:4px 4px 0px 0px var(--primary)}.input:focus,.textarea:focus,.select:focus{outline:none;transform:translate(-2px,-2px);box-shadow:6px 6px 0px 0px var(--accent)}"
        ".textarea{min-height:140px;resize:vertical}.tabs{display:flex;gap:12px;margin-bottom:32px;width:100%;flex-wrap:wrap}"
        ".tab{padding:10px 24px;border-radius:0;border:3px solid transparent;color:var(--text-muted);text-decoration:none;font-weight:900;font-size:16px;transition:all 0.2s;text-transform:uppercase;}.tab.active{background:var(--primary);color:#fff;border-color:var(--primary);box-shadow:4px 4px 0px 0px var(--accent);transform:translate(-2px,-2px)}.tab:hover:not(.active){border-color:var(--primary);color:var(--primary);box-shadow:4px 4px 0px 0px var(--primary);transform:translate(-2px,-2px)}"
        ".foot{background:var(--primary);color:#fff;padding:48px 0;margin-top:auto;border-top:4px solid var(--accent)}.foot .wrap{font-size:15px;text-align:center;font-weight:900;letter-spacing:0.05em}"
        "table{width:100%;border-collapse:separate;border-spacing:0;background:#fff;border:3px solid var(--primary);box-shadow:8px 8px 0px 0px var(--primary);margin-bottom:32px}th,td{padding:20px;border-bottom:3px solid var(--primary);text-align:left;font-size:16px;font-weight:700}th{font-weight:900;color:var(--primary);text-transform:uppercase;font-size:15px;background:var(--accent);color:#fff}tr:last-child td{border-bottom:none}"
        ".pagination{display:flex;justify-content:center;gap:16px;margin-top:32px;margin-bottom:48px}.page-btn{padding:12px 20px;border-radius:0;border:3px solid var(--primary);background:#fff;color:var(--primary);text-decoration:none;font-weight:900;font-size:18px;box-shadow:4px 4px 0px 0px var(--primary);transition:all 0.2s}.page-btn.active{background:var(--accent);color:#fff;box-shadow:4px 4px 0px 0px var(--primary)}.page-btn:hover:not(.active){transform:translate(-2px,-2px);box-shadow:6px 6px 0px 0px var(--accent)}"
        "@media(max-width:768px){.grid{grid-template-columns:1fr}.form-row{grid-template-columns:1fr}.wrap{padding:20px}.brand{font-size:24px}}"
        "::-webkit-scrollbar { width: 14px; }"
        "::-webkit-scrollbar-track { background: var(--bg); border-left: 3px solid var(--primary); }"
        "::-webkit-scrollbar-thumb { background: var(--accent); border: 3px solid var(--primary); }"
        "::-webkit-scrollbar-thumb:hover { background: var(--primary); }"
        ".select { cursor: pointer; appearance: none; background-image: url('data:image/svg+xml;charset=US-ASCII,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22292.4%22%20height%3D%22292.4%22%3E%3Cpath%20fill%3D%22%23000000%22%20d%3D%22M287%2069.4a17.6%2017.6%200%200%200-13-5.4H18.4c-5%200-9.3%201.8-12.9%205.4A17.6%2017.6%200%200%200%200%2082.2c0%205%201.8%209.3%205.4%2012.9l128%20127.9c3.6%203.6%207.8%205.4%2012.8%205.4s9.2-1.8%2012.8-5.4L287%2095c3.5-3.5%205.4-7.8%205.4-12.8%200-5-1.9-9.2-5.5-12.8z%22%2F%3E%3C%2Fsvg%3E'); background-repeat: no-repeat; background-position: right 1rem top 50%; background-size: 0.85rem auto; padding-right: 3rem; }"
        "</style></head><body class='selection:bg-accent selection:text-white'>"
        "<header class='top'><div class='wrap row' style='justify-content:space-between;align-items:center'>"
        "<a href='/' class='brand hover:-translate-y-1 transition-transform'>NEX<b>STORE</b></a>"
        "<div class='row'>"
        f"<a class='btn dark' href='/'>Tienda</a>"
        f"{hazte_dev_link}"
        f"{admin_link}{publisher_link}{library_link}"
        f"{auth_link}"
        "</div></div></header>"
        f"<main class='wrap'>{content}</main>"
        "<footer class='foot'><div class='wrap'>"
        "<div style='display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:40px;text-align:left;margin-bottom:32px;font-size:16px;font-weight:700'>"
        "<div><h4 style='color:var(--accent);font-size:20px;font-weight:900;text-transform:uppercase;margin-bottom:16px;text-shadow:2px 2px 0px #000'>Sobre Nosotros</h4><p style='color:#a1a1aa;line-height:1.6'>NEXSTORE es el repositorio oficial de extensiones, plugins y temas para potenciar tu CRM Nexgestion. Creado con ❤️ por Forgenex.</p></div>"
        "<div><h4 style='color:var(--accent);font-size:20px;font-weight:900;text-transform:uppercase;margin-bottom:16px;text-shadow:2px 2px 0px #000'>Legal</h4><ul style='list-style:none;padding:0;margin:0;line-height:2'><li><a href='https://www.forgenex.com/terminos-del-servicio' target='_blank' rel='noopener noreferrer' style='color:#a1a1aa;text-decoration:none;transition:color .2s' onmouseover=\"this.style.color='#fff'\" onmouseout=\"this.style.color='#a1a1aa'\">Términos de Servicio</a></li><li><a href='https://www.forgenex.com/politicas-de-privacidad' target='_blank' rel='noopener noreferrer' style='color:#a1a1aa;text-decoration:none;transition:color .2s' onmouseover=\"this.style.color='#fff'\" onmouseout=\"this.style.color='#a1a1aa'\">Política de Privacidad</a></li><li><a href='https://www.forgenex.com/politicas-de-cookies' target='_blank' rel='noopener noreferrer' style='color:#a1a1aa;text-decoration:none;transition:color .2s' onmouseover=\"this.style.color='#fff'\" onmouseout=\"this.style.color='#a1a1aa'\">Política de Cookies</a></li></ul></div>"
        "<div><h4 style='color:var(--accent);font-size:20px;font-weight:900;text-transform:uppercase;margin-bottom:16px;text-shadow:2px 2px 0px #000'>Soporte</h4><ul style='list-style:none;padding:0;margin:0;line-height:2'><li><a href='https://www.nexgestion.es/index.php?page=docs-ext' target='_blank' rel='noopener noreferrer' style='color:#a1a1aa;text-decoration:none;transition:color .2s' onmouseover=\"this.style.color='#fff'\" onmouseout=\"this.style.color='#a1a1aa'\">Documentación Oficial</a></li><li><a href='https://www.forgenex.com/comunidad' target='_blank' rel='noopener noreferrer' style='color:#a1a1aa;text-decoration:none;transition:color .2s' onmouseover=\"this.style.color='#fff'\" onmouseout=\"this.style.color='#a1a1aa'\">Foros de la Comunidad</a></li></ul></div>"
        "</div>"
        "<div style='border-top:3px dashed #3f3f46;padding-top:24px;text-align:center;color:#71717a'>&copy; 2026 PLUGINS & TEMAS NEX. DESIGNED WITH BRUTALISM.</div>"
        "</div></footer>"
        "</body></html>"
    )


@app.get("/media/<path:subpath>")
def media_file(subpath: str) -> Any:
    return send_from_directory(str(PUBLIC_DIR), subpath)


@app.get("/")
def web_home() -> Any:
    view_type = detect_view_type_from_host()
    title = "Tienda" if view_type == "all" else ("Plugins" if view_type == "plugin" else "Temas")
    search_q = (request.args.get("q", "") or "").strip().lower()
    category_q = slugify((request.args.get("category", "") or "").strip().lower())
    categories = category_map_by_type()
    modules = load_catalog().get("modules", [])
    visible = []
    for m in modules:
        if str(m.get("status", "published")).strip().lower() != "published":
            continue
        item_type = str(m.get("type", "plugin")).strip().lower()
        if view_type in {"plugin", "theme"} and item_type != view_type:
            continue
        m_name = str(m.get("name", m.get("slug", ""))).strip().lower()
        m_desc = str(m.get("description", "")).strip().lower()
        m_cat = slugify(str(m.get("category_slug", "")).strip().lower())
        if category_q != "" and m_cat != category_q:
            continue
        if search_q != "" and (search_q not in m_name and search_q not in m_desc and search_q not in m_cat):
            continue
        visible.append(m)

    # Paginación
    try:
        page = int(request.args.get("p", "1"))
    except ValueError:
        page = 1
    per_page = 6
    total = len(visible)
    total_pages = (total + per_page - 1) // per_page if total > 0 else 1
    if page < 1: page = 1
    if page > total_pages: page = total_pages
    
    start_idx = (page - 1) * per_page
    end_idx = start_idx + per_page
    visible_paged = visible[start_idx:end_idx]

    tabs = (
        f"<a href='/?type=all#explorar-bar' class='tab {'active' if view_type == 'all' else ''}'>Tienda</a>"
        f"<a href='/?type=plugin#explorar-bar' class='tab {'active' if view_type == 'plugin' else ''}'>Plugins</a>"
        f"<a href='/?type=theme#explorar-bar' class='tab {'active' if view_type == 'theme' else ''}'>Temas</a>"
    )
    cards = []
    for m in visible_paged:
        name = str(m.get("name", m.get("slug", "item"))).strip()
        desc = str(m.get("description", "")).strip()
        cover = str(m.get("cover_image_url", "")).strip()
        screenshots = m.get("screenshots", [])
        if not isinstance(screenshots, list):
            screenshots = []
        gallery = [str(x).strip() for x in screenshots if str(x).strip() != ""]
        if cover != "" and cover not in gallery:
            gallery.insert(0, cover)
        dev = str(m.get("developer_name", "N/D")).strip()
        cat_slug = slugify(str(m.get("category_slug", "")).strip())
        category_html = (
            f"<p style='margin:8px 0 0;font-size:12px;color:var(--text-muted)'><strong>Categoría:</strong> {cat_slug}</p>"
            if cat_slug
            else ""
        )
        price_type = str(m.get("price_type", "free")).strip().lower()
        price_amount = str(m.get("price_amount", "0")).strip()
        currency = str(m.get("currency", "EUR")).strip().upper()
        version = str(m.get("version", "")).strip()
        price_label = "Gratis" if price_type == "free" else f"{price_amount} {currency}"
        owned = True if price_type == "free" else has_license_for_identity(session_crm_id, session_email, str(m.get("slug", "")))
        if price_type == "free":
            cta_html = "<span class='muted' style='font-size:12px'>Disponible para instalar en CRM</span>"
        elif not session.get("store_auth"):
            cta_html = "<a class='btn' href='/login'>Inicia sesión para comprar</a>"
        elif owned:
            cta_html = "<span class='badge' style='background:#dcfce7;color:#166534'>En tu biblioteca</span>"
        else:
            cta_html = f"<a class='btn red' href='/buy/{str(m.get('slug','')).strip().lower()}'>Comprar</a>"
        primary = gallery[0] if gallery else cover
        cover_html = f"<img src='{primary}' alt='{name}' class='cover'/>" if primary else "<div class='cover cover-empty'>NEX</div>"
        thumbs = ""
        if len(gallery) > 1:
            gallery_attr = json.dumps(gallery).replace('"', "&quot;")
            parts = []
            for idx, g in enumerate(gallery[:6]):
                parts.append(
                    f"<img src='{g}' alt='{name}' data-gallery='1' data-gallery-items='{gallery_attr}' data-gallery-index='{idx}' "
                    "style='width:44px;height:34px;object-fit:cover;border-radius:6px;border:1px solid var(--border);cursor:pointer'>"
                )
            thumbs = "<div class='row' style='margin-top:10px;gap:6px'>" + "".join(parts) + "</div>"
        cards.append(
            "<article class='card'>"
            f"{cover_html}<div class='card-body'><h3 style='margin:0 0 12px;font-size:24px;font-weight:900;text-transform:uppercase;color:var(--primary);line-height:1.1'>{name}</h3>"
            f"<p class='muted' style='margin:0;min-height:48px;font-size:15px;line-height:1.5'>{desc or 'Sin descripción'}</p>"
            f"{category_html}"
            f"<p style='margin:16px 0 0;font-size:14px;color:var(--text);font-weight:800'>By {dev}</p>"
            f"<div class='row' style='margin-top:16px;margin-bottom:16px'>{cta_html}</div>"
            f"{thumbs}"
            f"<div class='meta'><span class='badge'>{price_label}</span><span style='font-size:13px;font-weight:900;color:var(--primary);background:#f1f5f9;padding:4px 8px;border:2px solid var(--primary)'>v{version or 'n/a'}</span></div>"
            "</div></article>"
        )
    
    pagination_html = ""
    if total_pages > 1:
        btns = []
        for i in range(1, total_pages + 1):
            active_cls = "active" if i == page else ""
            btns.append(f"<a href='?type={view_type}&p={i}&q={search_q}&category={category_q}#explorar-bar' class='page-btn {active_cls}'>{i}</a>")
        pagination_html = f"<nav class='pagination'>{''.join(btns)}</nav>"

    chips_html = ""
    if view_type in {"plugin", "theme"}:
        current_type = "plugin" if view_type == "plugin" else "theme"
        chip_rows = [
            f"<a class='tab {'active' if category_q == '' else ''}' href='?type={view_type}&q={search_q}&category=#explorar-bar'>Todas</a>"
        ]
        for c in categories.get(current_type, []):
            c_slug = str(c.get("slug", "")).strip()
            c_name = str(c.get("name", c_slug)).strip()
            if c_slug == "":
                continue
            chip_rows.append(
                f"<a class='tab {'active' if category_q == c_slug else ''}' href='?type={view_type}&q={search_q}&category={c_slug}#explorar-bar'>{c_name}</a>"
            )
        chips_html = f"<nav class='tabs' style='margin-top:-14px'>{''.join(chip_rows)}</nav>"

    hero_html = ""
    if not search_q and not category_q:
        hero_html = (
            "<section style='margin:0 calc(-50vw + 50%) 48px;background:var(--primary);color:#fff;border-bottom:4px solid var(--primary);box-shadow:0 8px 0px 0px var(--accent);position:relative;overflow:hidden'>"
            "<div style='position:absolute;top:0;right:0;bottom:0;width:50%;background:repeating-linear-gradient(45deg,transparent,transparent 10px,rgba(255,51,51,0.1) 10px,rgba(255,51,51,0.1) 20px);z-index:0;pointer-events:none'></div>"
            "<div class='wrap' style='padding-top:64px;padding-bottom:64px;display:flex;flex-direction:column;align-items:flex-start;position:relative;z-index:1'>"
            "<span class='badge' style='margin-bottom:24px;background:#fff;color:var(--primary);border-color:#fff;box-shadow:4px 4px 0px 0px var(--accent);font-size:14px;padding:8px 16px'>⚡ NUEVO CATÁLOGO 2026</span>"
            "<h1 class='text-5xl md:text-7xl font-black uppercase tracking-tighter' style='margin:0 0 24px;line-height:1;text-shadow:4px 4px 0px var(--accent);max-width:900px'>POTENCIA TU CRM NEXGESTION</h1>"
            "<p style='font-size:22px;font-weight:600;max-width:800px;margin:0 0 40px;color:#d4d4d8;line-height:1.5'>Descubre decenas de módulos, plugins y temas diseñados exclusivamente para escalar tu negocio. Desde facturación avanzada hasta plataformas e-learning. Conecta, instala y domina tu industria.</p>"
            "<div class='row'>"
            "<button class='btn red' style='font-size:18px;padding:16px 32px' onclick=\"document.querySelector('#explorar-bar').scrollIntoView({behavior:'smooth'});\">EXPLORAR MÓDULOS</button>"
            "<a href='/register' class='btn' style='font-size:18px;padding:16px 32px'>CREAR CUENTA</a>"
            "</div>"
            "</div>"
            "</section>"
        )
    else:
        hero_html = f"<section style='margin:40px 0 32px'><h1 class='text-5xl md:text-7xl font-black uppercase tracking-tighter text-black' style='margin:0;line-height:1;text-shadow:4px 4px 0px var(--accent)'>{title}</h1></section>"

    content = (
        f"{hero_html}"
        f"<nav class='tabs' id='explorar-bar'>{tabs}</nav>"
        f"<form method='get' action='/#explorar-bar' class='row' style='margin-bottom:24px'>"
        f"<input type='hidden' name='type' value='{view_type}'>"
        f"<input class='input' name='q' value='{search_q}' placeholder='Buscar módulos...'>"
        f"<input type='hidden' name='category' value='{category_q}'>"
        "<button class='btn red' type='submit'>Explorar</button>"
        "</form>"
        f"{chips_html}"
        f"<section class='grid'>{''.join(cards) if cards else '<p class=muted>No hay elementos publicados en esta categoría.</p>'}</section>"
        f"{pagination_html}"
        "<div id='gallery-modal' style='display:none;position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:9999;align-items:center;justify-content:center;padding:20px'>"
        "<button id='gallery-close' class='btn dark' style='position:absolute;top:18px;right:18px'>Cerrar</button>"
        "<button id='gallery-prev' class='btn dark' style='position:absolute;left:18px;top:50%;transform:translateY(-50%)'>◀</button>"
        "<img id='gallery-image' src='' alt='' style='max-width:92vw;max-height:88vh;border-radius:10px;box-shadow:0 10px 40px rgba(0,0,0,.45)'>"
        "<button id='gallery-next' class='btn dark' style='position:absolute;right:18px;top:50%;transform:translateY(-50%)'>▶</button>"
        "</div>"
        "<script>(function(){const modal=document.getElementById('gallery-modal');if(!modal)return;const img=document.getElementById('gallery-image');"
        "const btnPrev=document.getElementById('gallery-prev');const btnNext=document.getElementById('gallery-next');const btnClose=document.getElementById('gallery-close');"
        "let items=[];let idx=0;function open(i){if(!items.length)return;idx=i<0?0:(i>=items.length?items.length-1:i);img.src=items[idx];modal.style.display='flex';}"
        "function close(){modal.style.display='none';img.src='';}function prev(){if(!items.length)return;idx=(idx-1+items.length)%items.length;img.src=items[idx];}"
        "function next(){if(!items.length)return;idx=(idx+1)%items.length;img.src=items[idx];}"
        "document.querySelectorAll('[data-gallery=\"1\"]').forEach(function(el){el.addEventListener('click',function(){try{items=JSON.parse(el.getAttribute('data-gallery-items')||'[]');}catch(e){items=[];}open(parseInt(el.getAttribute('data-gallery-index')||'0',10)||0);});});"
        "btnPrev.addEventListener('click',prev);btnNext.addEventListener('click',next);btnClose.addEventListener('click',close);modal.addEventListener('click',function(e){if(e.target===modal)close();});"
        "document.addEventListener('keydown',function(e){if(modal.style.display!=='flex')return;if(e.key==='Escape')close();if(e.key==='ArrowLeft')prev();if(e.key==='ArrowRight')next();});})();</script>"
    )
    return web_layout(f"NEX {title}", content)


@app.get("/plugins")
def web_plugins() -> Any:
    args = dict(request.args)
    args["type"] = "plugin"
    q = urlencode({k: v for k, v in args.items() if str(k).strip() != ""})
    target = "/"
    if q:
        target += "?" + q
    return redirect(target)


@app.get("/themes")
def web_themes() -> Any:
    args = dict(request.args)
    args["type"] = "theme"
    q = urlencode({k: v for k, v in args.items() if str(k).strip() != ""})
    target = "/"
    if q:
        target += "?" + q
    return redirect(target)


@app.route("/register", methods=["GET", "POST"])
def register() -> Any:
    error = ""
    ok = ""
    turnstile_site_key = STORE_TURNSTILE_SITE_KEY
    if request.method == "POST":
        name = str(request.form.get("name", "")).strip()
        email = str(request.form.get("email", "")).strip().lower()
        password = str(request.form.get("password", "")).strip()
        honey = str(request.form.get("website", "")).strip()
        turnstile_token = str(request.form.get("cf-turnstile-response", "")).strip()
        rendered_at = int(session.get("store_register_ts", 0) or 0)
        elapsed = int(time.time()) - rendered_at if rendered_at > 0 else STORE_REGISTER_MIN_SECONDS
        role = str(request.form.get("role", "client")).strip().lower()
        if role not in {"client", "developer"}:
            role = "client"
        if honey != "":
            error = "Registro rechazado."
        elif elapsed < STORE_REGISTER_MIN_SECONDS:
            error = "Espera unos segundos antes de enviar el formulario."
        elif name == "" or email == "" or password == "":
            error = "Completa todos los campos."
        elif store_turnstile_enabled():
            turnstile_ok, turnstile_msg = verify_turnstile_token(turnstile_token, request.headers.get("CF-Connecting-IP", request.remote_addr or ""))
            if not turnstile_ok:
                error = turnstile_msg
        else:
            users = load_store_users_list()
            if any(str((u or {}).get("email", "")).strip().lower() == email for u in users):
                error = "Ese correo ya está registrado."
            else:
                verification_code = generate_store_verification_code()
                users.append(
                    {
                        "id": secrets.token_hex(8),
                        "name": name,
                        "email": email,
                        "password_hash": generate_password_hash(password),
                        "role": role,
                        "group": role,
                        "status": "pending",
                        "verification_code": verification_code,
                        "verification_expires_at": int(time.time()) + STORE_VERIFY_CODE_TTL,
                        "email_verified_at": None,
                        "created_at": int(time.time()),
                    }
                )
                save_store_users_list(users)
                ok = "Cuenta creada. Revisa tu email y confirma el código para activarla."
                smtp_send(
                    "Nuevo usuario registrado",
                    f"Nuevo registro {role}: {name} <{email}> · pendiente de confirmación",
                    STORE_ADMIN_EMAIL,
                )
                send_store_verification_email(name, email, verification_code)
                session["store_verify_email"] = email
                return redirect("/verify-account")
    session["store_register_ts"] = int(time.time())
    turnstile_html = ""
    if turnstile_site_key != "":
        turnstile_html = (
            f"<div class='cf-turnstile' data-sitekey='{esc(turnstile_site_key)}' style='margin:8px 0 4px'></div>"
            "<script src='https://challenges.cloudflare.com/turnstile/v0/api.js' async defer></script>"
        )
    content = (
        "<div class='card' style='max-width:500px;margin:40px auto'><div class='card-body'>"
        "<h1 style='margin:0 0 16px;font-size:24px;color:var(--primary)'>Registro</h1>"
        f"{f'<p style=color:#166534;font-weight:600>{ok}</p>' if ok else ''}"
        f"{f'<p style=color:#b91c1c;font-weight:600>{error}</p>' if error else ''}"
        "<form method='post' class='row' style='flex-direction:column'>"
        "<input class='input' name='name' placeholder='Nombre público' required>"
        "<input class='input' type='email' name='email' placeholder='Correo electrónico' required>"
        "<input class='input' type='password' name='password' placeholder='Contraseña' required>"
        "<select class='select' name='role' required><option value='client'>Cliente</option><option value='developer'>Desarrollador</option></select>"
        "<input class='input' name='website' autocomplete='off' tabindex='-1' style='position:absolute;left:-9999px;top:auto;width:1px;height:1px;opacity:0' aria-hidden='true'>"
        f"{turnstile_html}"
        "<button class='btn red' type='submit' style='width:100%'>Crear cuenta</button>"
        "</form><p class='muted' style='margin-top:16px;text-align:center'>¿Ya tienes cuenta? <a href='/login'>Inicia sesión</a></p></div></div>"
    )
    return web_layout("Registro", content)

@app.route("/hazte-desarrollador")
def route_hazte_desarrollador():
    html = (
        "<div style='max-width:900px;margin:0 auto;padding:64px 24px'>"
        "<span class='badge' style='margin-bottom:24px;background:var(--primary);color:#fff;border-color:var(--primary);box-shadow:4px 4px 0px 0px var(--accent);font-size:14px;padding:8px 16px'>NEXSTORE DEVELOPER</span>"
        "<h1 style='font-size:48px;font-weight:900;text-transform:uppercase;margin-bottom:24px;line-height:1.1;text-shadow:4px 4px 0px var(--accent)'>Únete al Ecosistema Modular de Nexgestion</h1>"
        "<p style='font-size:20px;margin-bottom:48px;line-height:1.6;font-weight:600;color:var(--text-muted)'>Desarrolla módulos y temas para uno de los CRM más potentes. Monetiza tu código, alcanza a cientos de empresas y sé parte de una comunidad impulsada por la innovación.</p>"
        
        "<div class='grid' style='grid-template-columns:repeat(auto-fit, minmax(320px, 1fr));gap:32px;margin-bottom:64px'>"
        "<div class='card' style='box-shadow:6px 6px 0px 0px var(--accent)'><div class='card-body'>"
        "<h3 style='font-size:24px;font-weight:900;margin:0 0 16px;text-transform:uppercase'>🚀 Alcance Global</h3>"
        "<p style='margin:0;font-size:16px;color:var(--text-muted);font-weight:600'>Pon tus creaciones frente a empresas que ya usan Nexgestion y buscan activamente expandir sus capacidades operativas.</p>"
        "</div></div>"
        "<div class='card' style='box-shadow:6px 6px 0px 0px var(--accent)'><div class='card-body'>"
        "<h3 style='font-size:24px;font-weight:900;margin:0 0 16px;text-transform:uppercase'>💰 Monetización Directa</h3>"
        "<p style='margin:0;font-size:16px;color:var(--text-muted);font-weight:600'>Fija tus propios precios o crea módulos gratuitos para ganar reputación. Tú decides cómo rentabilizar tu trabajo en la tienda.</p>"
        "</div></div>"
        "<div class='card' style='box-shadow:6px 6px 0px 0px var(--accent)'><div class='card-body'>"
        "<h3 style='font-size:24px;font-weight:900;margin:0 0 16px;text-transform:uppercase'>🧩 Arquitectura Sólida</h3>"
        "<p style='margin:0;font-size:16px;color:var(--text-muted);font-weight:600'>Un sistema de hooks, eventos y overrideing nativo que te permite inyectar funcionalidad profunda sin alterar el core del CRM.</p>"
        "</div></div>"
        "<div class='card' style='box-shadow:6px 6px 0px 0px var(--accent)'><div class='card-body'>"
        "<h3 style='font-size:24px;font-weight:900;margin:0 0 16px;text-transform:uppercase'>📚 Documentación Clara</h3>"
        "<p style='margin:0;font-size:16px;color:var(--text-muted);font-weight:600'>Manuales técnicos y referencias de la API siempre actualizados. Diseñados por desarrolladores para desarrolladores.</p>"
        "</div></div>"
        "</div>"

        "<div style='border:4px solid var(--primary);padding:40px;background:#fff;box-shadow:8px 8px 0px 0px var(--primary);margin-bottom:64px'>"
        "<h2 style='font-size:32px;font-weight:900;margin-bottom:24px;text-transform:uppercase'>Tus Primeros Pasos</h2>"
        "<p style='font-size:18px;margin-bottom:32px;font-weight:600;color:var(--text-muted)'>Para empezar a crear maravillas, te recomendamos revisar nuestra documentación oficial, donde encontrarás desde un Hello World hasta referencias complejas de la API interna:</p>"
        "<div class='row' style='gap:16px'>"
        "<a href='https://www.nexgestion.es/index.php?page=docs-api' target='_blank' class='btn dark' style='font-size:16px;padding:16px 24px'>📘 REFERENCIA DE LA API</a>"
        "<a href='https://www.nexgestion.es/index.php?page=docs-ext' target='_blank' class='btn dark' style='font-size:16px;padding:16px 24px'>🛠️ MANUAL TÉCNICO</a>"
        "</div>"
        "</div>"
        
        "<div style='text-align:center'>"
        "<p style='font-size:24px;font-weight:900;margin-bottom:24px;text-transform:uppercase'>¿Listo para publicar tu primer módulo?</p>"
        "<a href='/register' class='btn red' style='font-size:20px;padding:20px 40px'>CREAR CUENTA DE DESARROLLADOR</a>"
        "</div>"
        "</div>"
    )
    return web_layout("Hazte Desarrollador | NexStore", html)


@app.route("/login", methods=["GET", "POST"])
def login() -> Any:
    error = ""
    turnstile_site_key = STORE_TURNSTILE_SITE_KEY
    if request.method == "POST":
        email = str(request.form.get("email", "")).strip().lower()
        password = str(request.form.get("password", ""))
        honey = str(request.form.get("website", "")).strip()
        turnstile_token = str(request.form.get("cf-turnstile-response", "")).strip()
        if honey != "":
            error = "Acceso rechazado."
        elif store_turnstile_enabled():
            turnstile_ok, turnstile_msg = verify_turnstile_token(turnstile_token, request.headers.get("CF-Connecting-IP", request.remote_addr or ""))
            if not turnstile_ok:
                error = turnstile_msg
        if error == "":
            users = load_store_users_list()
            current = next((u for u in users if str((u or {}).get("email", "")).strip().lower() == email), None)
            if current and check_password_hash(str(current.get("password_hash", "")), password):
                if normalize_store_status(current.get("status", "active")) != "active":
                    error = "Cuenta desactivada o pendiente de activación."
                else:
                    user_role = normalize_store_role(current.get("role", "client"))
                    session["store_auth"] = True
                    session["store_email"] = email
                    session["store_name"] = str(current.get("name", email))
                    session["store_role"] = user_role
                    session["store_user_id"] = str(current.get("id", "")).strip()
                    if user_role in {"developer", "admin"}:
                        return redirect("/publisher")
                    return redirect("/library")
            elif error == "":
                error = "Credenciales inválidas"
    turnstile_html = ""
    if turnstile_site_key != "":
        turnstile_html = (
            f"<div class='cf-turnstile' data-sitekey='{esc(turnstile_site_key)}' style='margin:8px 0 4px'></div>"
            "<script src='https://challenges.cloudflare.com/turnstile/v0/api.js' async defer></script>"
        )
    content = (
        "<div class='card' style='max-width:400px;margin:60px auto'><div class='card-body'>"
        "<h1 style='margin:0 0 16px;font-size:24px;color:var(--primary)'>Acceso a la Tienda</h1>"
        f"{f'<p style=color:#b91c1c;font-weight:600>{error}</p>' if error else ''}"
        "<form method='post' class='row' style='flex-direction:column'>"
        "<input class='input' type='email' name='email' placeholder='Correo electrónico' required>"
        "<input class='input' type='password' name='password' placeholder='Contraseña' required>"
        "<input class='input' name='website' autocomplete='off' tabindex='-1' style='position:absolute;left:-9999px;top:auto;width:1px;height:1px;opacity:0' aria-hidden='true'>"
        f"{turnstile_html}"
        "<button class='btn red' type='submit' style='width:100%'>Entrar</button>"
        "</form><p class='muted' style='margin-top:16px;text-align:center'>¿No tienes cuenta? <a href='/register'>Regístrate</a></p></div></div>"
    )
    return web_layout("Acceso a la Tienda", content)


@app.route("/verify-account", methods=["GET", "POST"])
def verify_account() -> Any:
    error = ""
    ok = ""
    pref_email = str(session.get("store_verify_email", "")).strip().lower()
    if request.method == "POST":
        email = str(request.form.get("email", "")).strip().lower()
        code = str(request.form.get("code", "")).strip()
        users = load_store_users_list()
        current = next((u for u in users if str((u or {}).get("email", "")).strip().lower() == email), None)
        if not current:
            error = "No existe una cuenta pendiente con ese correo."
        elif normalize_store_status(current.get("status", "active")) == "active":
            ok = "La cuenta ya está activa. Ya puedes iniciar sesión."
        else:
            expected_code = str(current.get("verification_code", "")).strip()
            expires_at = int(current.get("verification_expires_at", 0) or 0)
            if expected_code == "" or expires_at <= 0:
                error = "La cuenta no tiene un código válido. Solicita reenvío."
            elif int(time.time()) > expires_at:
                error = "El código ha caducado. Solicita uno nuevo."
            elif code != expected_code:
                error = "Código incorrecto."
            else:
                current["status"] = "active"
                current["email_verified_at"] = int(time.time())
                current.pop("verification_code", None)
                current.pop("verification_expires_at", None)
                save_store_users_list(users)
                session.pop("store_verify_email", None)
                ok = "Cuenta verificada. Ya puedes iniciar sesión."
    content = (
        "<div class='card' style='max-width:500px;margin:40px auto'><div class='card-body'>"
        "<h1 style='margin:0 0 16px;font-size:24px;color:var(--primary)'>Confirmar cuenta</h1>"
        "<p class='muted' style='margin-top:0'>Introduce el código que te enviamos por email para activar tu cuenta.</p>"
        f"{f'<p style=color:#166534;font-weight:600>{ok}</p>' if ok else ''}"
        f"{f'<p style=color:#b91c1c;font-weight:600>{error}</p>' if error else ''}"
        "<form method='post' class='row' style='flex-direction:column'>"
        f"<input class='input' type='email' name='email' placeholder='Correo electrónico' required value='{esc(pref_email)}'>"
        "<input class='input' name='code' placeholder='Código de 6 dígitos' required maxlength='6'>"
        "<button class='btn red' type='submit' style='width:100%'>Confirmar cuenta</button>"
        "</form>"
        "<form method='post' action='/resend-verification' class='row' style='flex-direction:column;margin-top:12px'>"
        f"<input class='input' type='email' name='email' placeholder='Correo para reenviar código' required value='{esc(pref_email)}'>"
        "<button class='btn dark' type='submit' style='width:100%'>Reenviar código</button>"
        "</form>"
        "</div></div>"
    )
    return web_layout("Confirmar cuenta", content)


@app.post("/resend-verification")
def resend_verification() -> Any:
    email = str(request.form.get("email", "")).strip().lower()
    users = load_store_users_list()
    current = next((u for u in users if str((u or {}).get("email", "")).strip().lower() == email), None)
    if current and normalize_store_status(current.get("status", "active")) != "active":
        code = generate_store_verification_code()
        current["verification_code"] = code
        current["verification_expires_at"] = int(time.time()) + STORE_VERIFY_CODE_TTL
        save_store_users_list(users)
        send_store_verification_email(str(current.get("name", "Usuario")).strip() or "Usuario", email, code)
        session["store_verify_email"] = email
    return redirect("/verify-account")


@app.get("/logout")
def logout() -> Any:
    session.clear()
    return redirect("/")


@app.get("/publisher")
def publisher_home() -> Any:
    if not is_publisher():
        return redirect("/login")
    email = str(session.get("store_email", "")).strip().lower()
    subs = load_submissions().get("submissions", [])
    mine = [s for s in subs if str((s or {}).get("owner_email", "")).strip().lower() == email]
    rows = []
    for s in sorted(mine, key=lambda x: int((x or {}).get("created_at", 0)), reverse=True):
        rows.append(
            "<tr>"
            f"<td>{s.get('name','')}</td><td>{s.get('slug','')}</td><td>{s.get('type','')}</td><td>{s.get('category_slug','-')}</td><td>{s.get('version','')}</td><td>{s.get('status','pending')}</td>"
            "</tr>"
        )
    table = (
        "<table><thead><tr><th>Nombre</th><th>Slug</th><th>Tipo</th><th>Categoría</th><th>Versión</th><th>Estado</th></tr></thead>"
        f"<tbody>{''.join(rows) if rows else '<tr><td colspan=6 class=muted>Sin envíos aún.</td></tr>'}</tbody></table>"
    )
    content = (
        "<section style='margin:20px 0 14px' class='row'>"
        "<h1 style='margin:0;font-size:28px;font-weight:800;color:var(--primary);flex:1'>Panel de Desarrollador</h1>"
        "<a class='btn red' href='/publisher/submit'>Subir plugin/tema</a>"
        "</section>"
        f"<div class='card'><div class='card-body'>{table}</div></div>"
    )
    return web_layout("Panel de Desarrollador", content)


@app.get("/library")
def library_home() -> Any:
    if not session.get("store_auth", False):
        return redirect("/login")
    email = str(session.get("store_email", "")).strip().lower()
    crm_id = str(session.get("store_crm_id", "")).strip().lower()
    modules = load_catalog().get("modules", [])
    rows = []
    for m in modules:
        if str(m.get("status", "published")).strip().lower() != "published":
            continue
        slug = str(m.get("slug", "")).strip().lower()
        if not has_license_for_identity(crm_id, email, slug):
            continue
        rows.append(
            "<tr>"
            f"<td>{m.get('name', slug)}</td><td>{m.get('type', 'plugin')}</td><td>{m.get('version', 'n/a')}</td>"
            f"<td>{m.get('price_type', 'free')}</td>"
            "</tr>"
        )
    content = (
        "<section style='margin:20px 0 14px' class='row'>"
        "<h1 style='margin:0;font-size:28px;font-weight:800;color:var(--primary);flex:1'>Mi Biblioteca</h1>"
        "<a class='btn' href='/'>Ir a tienda</a>"
        "</section>"
        "<div class='card'><div class='card-body'>"
        "<table><thead><tr><th>Nombre</th><th>Tipo</th><th>Versión</th><th>Licencia</th></tr></thead>"
        f"<tbody>{''.join(rows) if rows else '<tr><td colspan=4 class=muted>No tienes productos comprados aún.</td></tr>'}</tbody></table>"
        "</div></div>"
    )
    return web_layout("Mi biblioteca", content)


@app.get("/buy/<slug>")
def buy_slug(slug: str) -> Any:
    if not session.get("store_auth", False):
        return redirect("/login")
    slug = slugify(slug)
    modules = load_catalog().get("modules", [])
    target = next((m for m in modules if str(m.get("slug", "")).strip().lower() == slug), None)
    if target is None:
        return "Producto no encontrado", 404
    if str(target.get("status", "published")).strip().lower() != "published":
        return "Producto no disponible", 404
    if str(target.get("price_type", "free")).strip().lower() == "free":
        return redirect("/library")
    email = str(session.get("store_email", "")).strip().lower()
    crm_id = str(session.get("store_crm_id", "")).strip().lower()
    grant_license(slug, crm_id, email, source="store_web_purchase")
    return redirect("/library")


@app.route("/publisher/submit", methods=["GET", "POST"])
def publisher_submit() -> Any:
    if not is_publisher():
        return redirect("/login")
    message, error = "", ""
    categories = category_map_by_type()
    if request.method == "POST":
        try:
            slug = str(request.form.get("slug", "")).strip().lower()
            name = str(request.form.get("name", "")).strip()
            description = str(request.form.get("description", "")).strip()
            module_type = str(request.form.get("type", "plugin")).strip().lower()
            version = str(request.form.get("version", "")).strip()
            price_type = str(request.form.get("price_type", "free")).strip().lower()
            price_amount = str(request.form.get("price_amount", "0")).strip()
            currency = str(request.form.get("currency", "EUR")).strip().upper()
            details = str(request.form.get("details", "")).strip()
            cover_url = str(request.form.get("cover_image_url", "")).strip()
            screenshots_urls_raw = str(request.form.get("screenshots_urls", "")).strip()
            category_slug = slugify(str(request.form.get("category_slug", "")).strip().lower())
            if not slug or not name or not version:
                raise RuntimeError("slug, nombre y versión son obligatorios")
            if module_type not in {"plugin", "theme"}:
                raise RuntimeError("type inválido")
            valid_categories = {str(c.get("slug", "")).strip() for c in categories.get(module_type, [])}
            if category_slug == "" or category_slug not in valid_categories:
                raise RuntimeError("Debes seleccionar una categoría válida para el tipo.")
            package = request.files.get("package_zip")
            if package is None or package.filename is None or package.filename.strip() == "":
                raise RuntimeError("Debes subir un ZIP")
            if not package.filename.lower().endswith(".zip"):
                raise RuntimeError("El archivo debe ser .zip")

            owner_email = str(session.get("store_email", "")).strip().lower()
            owner_name = str(session.get("store_name", owner_email)).strip()
            safe_zip_name = f"{slug}-{version}.zip"
            zip_rel = f"submissions/{slug}/{safe_zip_name}"
            zip_abs_dir = (PACKAGES_DIR / "submissions" / slug)
            zip_abs_dir.mkdir(parents=True, exist_ok=True)
            zip_abs_path = (zip_abs_dir / safe_zip_name).resolve()
            package.save(str(zip_abs_path))
            sha256 = hashlib.sha256(zip_abs_path.read_bytes()).hexdigest().lower()
            package_signature = sign_package_sha(sha256)

            cover_file = request.files.get("cover_file")
            if cover_file is not None and cover_file.filename and cover_file.filename.strip() != "":
                ext = Path(cover_file.filename).suffix.lower() or ".jpg"
                if ext not in {".jpg", ".jpeg", ".png", ".webp"}:
                    ext = ".jpg"
                cover_rel = f"covers/{slug}-{version}-{secrets.token_hex(4)}{ext}"
                cover_abs = (PUBLIC_DIR / cover_rel).resolve()
                cover_abs.parent.mkdir(parents=True, exist_ok=True)
                cover_file.save(str(cover_abs))
                cover_url = f"{request.host_url.rstrip('/')}/media/{cover_rel}"
            screenshots: list[str] = parse_media_urls(screenshots_urls_raw)
            if cover_url and cover_url not in screenshots:
                screenshots.insert(0, cover_url)
            screenshot_files = request.files.getlist("screenshots_files")
            for sf in screenshot_files:
                if sf is None or sf.filename is None or sf.filename.strip() == "":
                    continue
                ext = Path(sf.filename).suffix.lower() or ".jpg"
                if ext not in {".jpg", ".jpeg", ".png", ".webp"}:
                    continue
                rel = f"screenshots/{slug}-{version}-{secrets.token_hex(4)}{ext}"
                absf = (PUBLIC_DIR / rel).resolve()
                absf.parent.mkdir(parents=True, exist_ok=True)
                sf.save(str(absf))
                screenshots.append(f"{request.host_url.rstrip('/')}/media/{rel}")
            # max capturas por envío
            screenshots = screenshots[:12]
            if cover_url == "" and screenshots:
                cover_url = screenshots[0]

            db = load_submissions()
            subs = db.get("submissions", [])
            subs.append(
                {
                    "id": secrets.token_hex(10),
                    "owner_email": owner_email,
                    "owner_name": owner_name,
                    "type": module_type,
                    "slug": slug,
                    "name": name,
                    "description": description,
                    "details": details,
                    "category_slug": category_slug,
                    "version": version,
                    "price_type": price_type,
                    "price_amount": price_amount,
                    "currency": currency,
                    "cover_image_url": cover_url,
                    "screenshots": screenshots,
                    "package_path": zip_rel,
                    "sha256": sha256,
                    "signature": package_signature,
                    "status": "pending",
                    "created_at": int(time.time()),
                }
            )
            db["submissions"] = subs
            save_submissions(db)
            message = "Envío recibido. Queda pendiente revisión del admin."
            smtp_send(
                "Nuevo módulo pendiente de revisión",
                f"Publisher: {owner_name} <{owner_email}>\nMódulo: {name} ({slug}) v{version}\nTipo: {module_type}",
                STORE_ADMIN_EMAIL,
            )
        except Exception as exc:
            error = str(exc)

    content = (
        "<section style='margin:20px 0 14px' class='row'><h1 style='margin:0;font-size:28px;font-weight:800;color:var(--primary);flex:1'>Subir plugin/tema</h1>"
        "<a class='btn' href='/publisher'>Volver</a></section>"
        f"{f'<p style=color:#166534;font-weight:700>{message}</p>' if message else ''}"
        f"{f'<p style=color:#b91c1c;font-weight:700>{error}</p>' if error else ''}"
        "<div class='card'><div class='card-body'>"
        "<form method='post' enctype='multipart/form-data' class='row' style='flex-direction:column'>"
        "<div class='form-row'><input class='input' name='slug' placeholder='slug' required><input class='input' name='name' placeholder='Título' required></div>"
        "<div class='form-row'><select class='select' name='type'><option value='plugin'>Plugin</option><option value='theme'>Tema</option></select><input class='input' name='version' placeholder='1.0.0' required></div>"
        "<div class='form-row'><select class='select' name='category_slug' required>"
        "<option value=''>Selecciona categoría</option>"
        + "".join([f"<option value='{c['slug']}' data-ctype='plugin'>{c['name']}</option>" for c in categories.get("plugin", [])])
        + "".join([f"<option value='{c['slug']}' data-ctype='theme'>{c['name']}</option>" for c in categories.get("theme", [])]) +
        "</select><input class='input' value='Categoría obligatoria por tipo (plugin/tema)' readonly></div>"
        "<textarea class='textarea' name='description' placeholder='Descripción'></textarea>"
        "<textarea class='textarea' name='details' placeholder='Detalles'></textarea>"
        "<div class='form-row'><select class='select' name='price_type'><option value='free'>Gratis</option><option value='paid_one_time'>Pago único</option><option value='paid_subscription'>Suscripción</option></select><input class='input' name='price_amount' value='0' placeholder='Precio'></div>"
        "<div class='form-row'><input class='input' name='currency' value='EUR'><input class='input' name='cover_image_url' placeholder='URL portada principal (opcional)'></div>"
        "<textarea class='textarea' name='screenshots_urls' placeholder='URLs de capturas (una por línea, opcional)'></textarea>"
        "<div class='form-row'><input class='input' type='file' name='cover_file' accept='.jpg,.jpeg,.png,.webp'><input class='input' type='file' name='screenshots_files' accept='.jpg,.jpeg,.png,.webp' multiple></div>"
        "<div style='padding:12px;border:1px dashed var(--border);border-radius:8px;background:#fff'>"
        "<p style='margin:0 0 6px;font-weight:700;color:var(--primary)'>Archivo del producto (.zip)</p>"
        "<p class='muted' style='margin:0 0 10px;font-size:12px'>Sube aquí el paquete del plugin o del tema. Las fotos son aparte.</p>"
        "<input class='input' type='file' name='package_zip' accept='.zip' required>"
        "</div>"
        "<button class='btn red' type='submit' style='width:100%'>Enviar a revisión</button></form></div></div>"
        "<script>(function(){const typeSel=document.querySelector('select[name=\"type\"]');const catSel=document.querySelector('select[name=\"category_slug\"]');if(!typeSel||!catSel)return;"
        "function sync(){const t=typeSel.value;Array.from(catSel.options).forEach(function(o){if(!o.value){o.hidden=false;return;}const ct=o.getAttribute('data-ctype')||'';o.hidden=(ct!==t);if(o.hidden&&o.selected){catSel.value='';}});}typeSel.addEventListener('change',sync);sync();})();</script>"
    )
    return web_layout("Enviar módulo", content)


@app.get("/admin")
def admin_home() -> Any:
    if not is_admin():
        return redirect("/login")
    users = load_store_users_list()
    catalog_modules = load_catalog_modules()
    users_q = str(request.args.get("users_q", "")).strip().lower()
    users_role = normalize_store_role(request.args.get("users_role", "")) if str(request.args.get("users_role", "")).strip() != "" else ""
    users_status = normalize_store_status(request.args.get("users_status", "")) if str(request.args.get("users_status", "")).strip() != "" else ""
    users_group = str(request.args.get("users_group", "")).strip().lower()
    categories = category_map_by_type()
    rows_cat = []
    for ctype in ["plugin", "theme"]:
        for c in categories.get(ctype, []):
            slug = str(c.get("slug", "")).strip()
            name = str(c.get("name", slug)).strip()
            rows_cat.append(
                "<tr>"
                f"<td>{ctype}</td><td>{name}</td><td>{slug}</td>"
                f"<td><a href='/admin/categories/edit?type={ctype}&slug={slug}'>Editar</a> | <a href='/admin/categories/delete?type={ctype}&slug={slug}'>Eliminar</a></td>"
                "</tr>"
            )
    subs_all = load_submissions().get("submissions", [])
    if not isinstance(subs_all, list):
        subs_all = []
    subs = [s for s in subs_all if str((s or {}).get("status", "pending")).strip().lower() == "pending"]
    rows = []
    for s in sorted(subs, key=lambda x: int((x or {}).get("created_at", 0)), reverse=True):
        sid = str(s.get("id", ""))
        download = f"/admin/submissions/{sid}/download"
        approve = f"/admin/submissions/{sid}/approve"
        reject = f"/admin/submissions/{sid}/reject"
        rows.append(
            "<tr>"
            f"<td>{s.get('name','')}</td><td>{s.get('owner_name','')}</td><td>{s.get('slug','')}</td><td>{s.get('version','')}</td><td>{s.get('status','pending')}</td>"
            f"<td><a href='{download}'>ZIP</a> | <a href='{approve}'>Aprobar</a> | <a href='{reject}'>Rechazar</a></td>"
            "</tr>"
        )
    table = (
        "<table><thead><tr><th>Nombre</th><th>Autor</th><th>Slug</th><th>Versión</th><th>Estado</th><th>Acciones</th></tr></thead>"
        f"<tbody>{''.join(rows) if rows else '<tr><td colspan=6 class=muted>Sin envíos</td></tr>'}</tbody></table>"
    )
    available_groups = sorted({normalize_store_group((u or {}).get("group", ""), normalize_store_role((u or {}).get("role", "client"))) for u in users})
    filtered_users = []
    for u in sorted(users, key=lambda x: int((x or {}).get("created_at", 0)), reverse=True):
        role = normalize_store_role((u or {}).get("role", "client"))
        group = normalize_store_group((u or {}).get("group", ""), role)
        status = normalize_store_status((u or {}).get("status", "active"))
        email = str((u or {}).get("email", "")).strip().lower()
        search_blob = f"{str((u or {}).get('name', '')).strip().lower()} {email} {group} {role} {status}"
        if users_q != "" and users_q not in search_blob:
            continue
        if users_role != "" and role != users_role:
            continue
        if users_status != "" and status != users_status:
            continue
        if users_group != "" and group != users_group:
            continue
        filtered_users.append(u)
    rows_users = []
    for u in filtered_users:
        uid = str((u or {}).get("id", "")).strip()
        role = normalize_store_role((u or {}).get("role", "client"))
        group = normalize_store_group((u or {}).get("group", ""), role)
        status = normalize_store_status((u or {}).get("status", "active"))
        email = str((u or {}).get("email", "")).strip().lower()
        published_count = sum(1 for mod in catalog_modules if str((mod or {}).get("developer_email", "")).strip().lower() == email)
        isRootAdmin = bool((u or {}).get("system_admin"))
        edit = f"/admin/users/{uid}/edit"
        delete = f"/admin/users/{uid}/delete"
        actions = f"<a href='{edit}'>Editar</a>"
        if not isRootAdmin:
            actions += f" | <a href='{delete}' onclick=\"return confirm('¿Eliminar esta cuenta?');\">Eliminar</a>"
        publications = f"{published_count} módulo(s)"
        if role == "developer" or published_count > 0:
            publications = f"<a href='/admin/users/{uid}/modules'>{published_count} módulo(s)</a>"
        quick_form = ""
        if not isRootAdmin:
            quick_form = (
                f"<form method='post' action='/admin/users/{uid}/quick' class='row' style='gap:8px;align-items:center;flex-wrap:wrap'>"
                f"<select class='select' name='role' style='min-width:130px;padding:8px 12px'><option value='client' {'selected' if role == 'client' else ''}>Cliente</option><option value='developer' {'selected' if role == 'developer' else ''}>Desarrollador</option><option value='admin' {'selected' if role == 'admin' else ''}>Admin</option></select>"
                f"<input class='input' name='group' value='{esc(group)}' placeholder='Grupo' style='min-width:130px;padding:8px 12px'>"
                f"<select class='select' name='status' style='min-width:140px;padding:8px 12px'><option value='active' {'selected' if status == 'active' else ''}>Activa</option><option value='pending' {'selected' if status == 'pending' else ''}>Pendiente</option><option value='disabled' {'selected' if status == 'disabled' else ''}>Desactivada</option></select>"
                "<button class='btn dark' type='submit' style='padding:8px 12px'>Aplicar</button>"
                "</form>"
            )
        else:
            quick_form = "<span class='muted'>Cuenta raíz del sistema</span>"
        rows_users.append(
            "<tr>"
            f"<td>{esc(u.get('name', ''))}</td>"
            f"<td>{esc(email)}</td>"
            f"<td>{esc(store_role_label(role))}</td>"
            f"<td>{esc(group)}</td>"
            f"<td>{esc(store_status_label(status))}</td>"
            f"<td>{publications}</td>"
            f"<td>{quick_form}</td>"
            f"<td>{actions}</td>"
            "</tr>"
        )
    group_options = ["<option value=''>Todos los grupos</option>"] + [
        f"<option value='{esc(group)}' {'selected' if users_group == group else ''}>{esc(group)}</option>" for group in available_groups
    ]
    users_table = (
        "<table><thead><tr><th>Nombre</th><th>Email</th><th>Tipo</th><th>Grupo</th><th>Estado</th><th>Publicaciones</th><th>Cambio rápido</th><th>Acciones</th></tr></thead>"
        f"<tbody>{''.join(rows_users) if rows_users else '<tr><td colspan=8 class=muted>Sin cuentas</td></tr>'}</tbody></table>"
    )
    content = (
        "<section style='margin:20px 0 14px' class='row'><h1 style='margin:0;font-size:34px;text-transform:uppercase;flex:1'>Revisión Admin</h1></section>"
        "<div class='card' style='margin-bottom:18px'><div class='card-body'>"
        "<div class='row' style='justify-content:space-between;align-items:center;margin-bottom:12px'>"
        "<h3 style='margin:0'>Cuentas del Store</h3>"
        "<a class='btn red' href='/admin/users/new'>Nueva cuenta</a>"
        "</div>"
        "<form method='get' action='/admin' class='form-row' style='margin-bottom:14px'>"
        f"<input class='input' name='users_q' value='{esc(users_q)}' placeholder='Buscar por nombre, email o grupo'>"
        f"<select class='select' name='users_role'><option value=''>Todos los tipos</option><option value='client' {'selected' if users_role == 'client' else ''}>Cliente</option><option value='developer' {'selected' if users_role == 'developer' else ''}>Desarrollador</option><option value='admin' {'selected' if users_role == 'admin' else ''}>Admin</option></select>"
        f"<select class='select' name='users_status'><option value=''>Todos los estados</option><option value='active' {'selected' if users_status == 'active' else ''}>Activa</option><option value='pending' {'selected' if users_status == 'pending' else ''}>Pendiente</option><option value='disabled' {'selected' if users_status == 'disabled' else ''}>Desactivada</option></select>"
        f"<select class='select' name='users_group'>{''.join(group_options)}</select>"
        "<div class='row' style='grid-column:1/-1;justify-content:flex-end'><a class='btn dark' href='/admin'>Limpiar</a><button class='btn red' type='submit'>Filtrar</button></div>"
        "</form>"
        f"{users_table}"
        "</div></div>"
        "<div class='card' style='margin-bottom:18px'><div class='card-body'>"
        "<h3 style='margin:0 0 10px'>Categorías</h3>"
        "<form method='post' action='/admin/categories/create' class='form-row'>"
        "<select class='select' name='type'><option value='plugin'>Plugin</option><option value='theme'>Tema</option></select>"
        "<input class='input' name='name' placeholder='Nombre categoría' required>"
        "<input class='input' name='slug' placeholder='slug (opcional)'>"
        "<button class='btn red' type='submit'>Agregar categoría</button>"
        "</form>"
        f"<table style='margin-top:10px'><thead><tr><th>Tipo</th><th>Nombre</th><th>Slug</th><th>Acciones</th></tr></thead><tbody>{''.join(rows_cat) if rows_cat else '<tr><td colspan=4 class=muted>Sin categorías</td></tr>'}</tbody></table>"
        "</div></div>"
        f"<div class='card'><div class='card-body'>{table}</div></div>"
    )
    return web_layout("Admin revisión", content)


@app.get("/admin/users/<user_id>/modules")
def admin_user_modules(user_id: str) -> Any:
    if not is_admin():
        return redirect("/login")
    user = find_store_user_by_id(user_id)
    if user is None:
        return redirect("/admin")
    email = str(user.get("email", "")).strip().lower()
    role = normalize_store_role(user.get("role", "client"))
    modules_q = str(request.args.get("q", "")).strip().lower()
    modules_type = str(request.args.get("type", "")).strip().lower()
    modules_status = str(request.args.get("status", "")).strip().lower()
    modules = [
        row for row in load_catalog_modules()
        if str((row or {}).get("developer_email", "")).strip().lower() == email
    ]
    if modules_type not in {"plugin", "theme"}:
        modules_type = ""
    if modules_status not in {"published", "hidden"}:
        modules_status = ""
    published_total = sum(1 for row in modules if str((row or {}).get("status", "published")).strip().lower() == "published")
    hidden_total = sum(1 for row in modules if str((row or {}).get("status", "published")).strip().lower() != "published")
    rows = []
    for row in sorted(modules, key=lambda x: str((x or {}).get("name", "")).strip().lower()):
        slug = str(row.get("slug", "")).strip().lower()
        name = str(row.get("name", slug)).strip()
        item_type = str(row.get("type", "plugin")).strip().lower()
        status = str(row.get("status", "draft")).strip().lower()
        search_blob = f"{name.lower()} {slug} {item_type} {status}"
        if modules_q and modules_q not in search_blob:
            continue
        if modules_type and item_type != modules_type:
            continue
        if modules_status and status != modules_status:
            continue
        status_label = "Publicado" if status == "published" else "Oculto"
        toggle_label = "Ocultar" if status == "published" else "Publicar"
        rows.append(
            "<tr>"
            f"<td>{esc(name)}</td>"
            f"<td>{esc(slug)}</td>"
            f"<td>{esc(item_type)}</td>"
            f"<td>{esc(str(row.get('version', '')))}</td>"
            f"<td>{esc(status_label)}</td>"
            f"<td><a href='/admin/modules/{slug}/toggle-visibility'>{toggle_label}</a> | <a href='/admin/modules/{slug}/delete' onclick=\"return confirm('¿Eliminar este módulo del catálogo?');\">Eliminar</a></td>"
            "</tr>"
        )
    content = (
        "<div class='card' style='max-width:1100px;margin:24px auto'><div class='card-body'>"
        "<div class='row' style='justify-content:space-between;align-items:center;margin-bottom:12px'>"
        f"<div><h2 style='margin:0'>Publicaciones del desarrollador</h2><p class='muted' style='margin:6px 0 0'>{esc(user.get('name', ''))} · {esc(email)} · {esc(store_role_label(role))}</p></div>"
        "<a class='btn dark' href='/admin'>Volver al admin</a>"
        "</div>"
        f"<div class='row' style='gap:12px;margin:0 0 18px'><span class='badge'>Total: {len(modules)}</span><span class='badge' style='background:#000'>Publicados: {published_total}</span><span class='badge' style='background:#52525b'>Ocultos: {hidden_total}</span></div>"
        "<form method='get' class='form-row' style='margin-bottom:18px'>"
        f"<input class='input' name='q' value='{esc(modules_q)}' placeholder='Buscar por nombre o slug'>"
        f"<select class='select' name='type'><option value=''>Todos los tipos</option><option value='plugin' {'selected' if modules_type == 'plugin' else ''}>Plugin</option><option value='theme' {'selected' if modules_type == 'theme' else ''}>Tema</option></select>"
        f"<select class='select' name='status'><option value=''>Todas las visibilidades</option><option value='published' {'selected' if modules_status == 'published' else ''}>Publicado</option><option value='hidden' {'selected' if modules_status == 'hidden' else ''}>Oculto</option></select>"
        "<div class='row' style='grid-column:1/-1;justify-content:flex-end'><a class='btn dark' href='?'>Limpiar</a><button class='btn red' type='submit'>Filtrar</button></div>"
        "</form>"
        "<table><thead><tr><th>Nombre</th><th>Slug</th><th>Tipo</th><th>Versión</th><th>Visibilidad</th><th>Acciones</th></tr></thead>"
        f"<tbody>{''.join(rows) if rows else '<tr><td colspan=6 class=muted>Este desarrollador no tiene módulos publicados.</td></tr>'}</tbody></table>"
        "</div></div>"
    )
    return web_layout("Publicaciones del desarrollador", content)


@app.get("/admin/modules/<slug>/toggle-visibility")
def admin_module_toggle_visibility(slug: str) -> Any:
    if not is_admin():
        return redirect("/login")
    target_slug = slugify(slug)
    modules = load_catalog_modules()
    target = next((row for row in modules if str(row.get("slug", "")).strip().lower() == target_slug), None)
    if target is not None:
        current_status = str(target.get("status", "published")).strip().lower()
        target["status"] = "hidden" if current_status == "published" else "published"
        save_catalog_modules(modules)
    return redirect(request.referrer or "/admin")


@app.get("/admin/modules/<slug>/delete")
def admin_module_delete(slug: str) -> Any:
    if not is_admin():
        return redirect("/login")
    target_slug = slugify(slug)
    modules = load_catalog_modules()
    modules = [row for row in modules if str(row.get("slug", "")).strip().lower() != target_slug]
    save_catalog_modules(modules)
    return redirect(request.referrer or "/admin")


@app.route("/admin/users/new", methods=["GET", "POST"])
def admin_user_new() -> Any:
    if not is_admin():
        return redirect("/login")
    error = ""
    if request.method == "POST":
        name = str(request.form.get("name", "")).strip()
        email = str(request.form.get("email", "")).strip().lower()
        password = str(request.form.get("password", "")).strip()
        role = normalize_store_role(request.form.get("role", "client"))
        group = normalize_store_group(request.form.get("group", ""), role)
        status = normalize_store_status(request.form.get("status", "active"))
        users = load_store_users_list()
        if name == "" or email == "" or password == "":
            error = "Nombre, email y contraseña son obligatorios."
        elif any(str((u or {}).get("email", "")).strip().lower() == email for u in users) or email == STORE_ADMIN_EMAIL:
            error = "Ese correo ya existe."
        else:
            users.append({
                "id": secrets.token_hex(8),
                "name": name,
                "email": email,
                "password_hash": generate_password_hash(password),
                "role": role,
                "group": group,
                "status": status,
                "created_at": int(time.time()),
            })
            save_store_users_list(users)
            return redirect("/admin")
    content = (
        "<div class='card' style='max-width:820px;margin:24px auto'><div class='card-body'>"
        "<h2 style='margin:0 0 12px'>Nueva cuenta</h2>"
        f"{f'<p style=color:#b91c1c;font-weight:700>{esc(error)}</p>' if error else ''}"
        "<form method='post' class='form-row'>"
        "<input class='input' name='name' placeholder='Nombre' required>"
        "<input class='input' type='email' name='email' placeholder='Correo electrónico' required>"
        "<input class='input' type='password' name='password' placeholder='Contraseña' required>"
        "<select class='select' name='role'><option value='client'>Cliente</option><option value='developer'>Desarrollador</option><option value='admin'>Admin</option></select>"
        "<input class='input' name='group' placeholder='Grupo (opcional, ej. reseller)'>"
        "<select class='select' name='status'><option value='active'>Activa</option><option value='pending'>Pendiente</option><option value='disabled'>Desactivada</option></select>"
        "<div class='row' style='grid-column:1/-1;justify-content:flex-end'><a class='btn dark' href='/admin'>Cancelar</a><button class='btn red' type='submit'>Crear cuenta</button></div>"
        "</form></div></div>"
    )
    return web_layout("Nueva cuenta", content)


@app.route("/admin/users/<user_id>/edit", methods=["GET", "POST"])
def admin_user_edit(user_id: str) -> Any:
    if not is_admin():
        return redirect("/login")
    user = find_store_user_by_id(user_id)
    if user is None:
        return redirect("/admin")
    error = ""
    isRootAdmin = bool(user.get("system_admin"))
    rootAdminNotice = ""
    if request.method == "POST":
        users = load_store_users_list()
        target = next((u for u in users if str(u.get("id", "")).strip() == user_id), None)
        if target is None:
            return redirect("/admin")
        name = str(request.form.get("name", "")).strip()
        email = str(request.form.get("email", "")).strip().lower()
        password = str(request.form.get("password", "")).strip()
        role = normalize_store_role(request.form.get("role", target.get("role", "client")))
        group = normalize_store_group(request.form.get("group", target.get("group", "")), role)
        status = normalize_store_status(request.form.get("status", target.get("status", "active")))
        if name == "" or email == "":
            error = "Nombre y email son obligatorios."
        elif ((not isRootAdmin) and any(str((u or {}).get("email", "")).strip().lower() == email and str((u or {}).get("id", "")) != user_id for u in users)) or (email == STORE_ADMIN_EMAIL and not isRootAdmin):
            error = "Ese correo ya está en uso."
        else:
            target["name"] = name
            if not isRootAdmin:
                target["email"] = email
                target["role"] = role
                target["group"] = group
                target["status"] = status
            if password != "":
                target["password_hash"] = generate_password_hash(password)
            save_store_users_list(users)
            if str(session.get("store_user_id", "")).strip() == user_id:
                session["store_name"] = name
                session["store_email"] = str(target.get("email", email)).strip().lower()
                session["store_role"] = normalize_store_role(target.get("role", role))
            return redirect("/admin")
        user = target
    role = normalize_store_role(user.get("role", "client"))
    group = normalize_store_group(user.get("group", ""), role)
    status = normalize_store_status(user.get("status", "active"))
    disabledAttr = "disabled" if isRootAdmin else ""
    if isRootAdmin:
        rootAdminNotice = "<p class='muted' style='margin-top:0'>Cuenta raíz del store. Solo se recomienda cambiar nombre o contraseña desde aquí.</p>"
    content = (
        "<div class='card' style='max-width:820px;margin:24px auto'><div class='card-body'>"
        "<h2 style='margin:0 0 12px'>Editar cuenta</h2>"
        f"{rootAdminNotice}"
        f"{f'<p style=color:#b91c1c;font-weight:700>{esc(error)}</p>' if error else ''}"
        "<form method='post' class='form-row'>"
        f"<input class='input' name='name' value='{esc(user.get('name', ''))}' placeholder='Nombre' required>"
        f"<input class='input' type='email' name='email' value='{esc(user.get('email', ''))}' placeholder='Correo electrónico' required {disabledAttr}>"
        "<input class='input' type='password' name='password' placeholder='Nueva contraseña (opcional)'>"
        f"<select class='select' name='role' {disabledAttr}>"
        f"<option value='client' {'selected' if role == 'client' else ''}>Cliente</option>"
        f"<option value='developer' {'selected' if role == 'developer' else ''}>Desarrollador</option>"
        f"<option value='admin' {'selected' if role == 'admin' else ''}>Admin</option>"
        "</select>"
        f"<input class='input' name='group' value='{esc(group)}' placeholder='Grupo' {disabledAttr}>"
        f"<select class='select' name='status' {disabledAttr}>"
        f"<option value='active' {'selected' if status == 'active' else ''}>Activa</option>"
        f"<option value='pending' {'selected' if status == 'pending' else ''}>Pendiente</option>"
        f"<option value='disabled' {'selected' if status == 'disabled' else ''}>Desactivada</option>"
        "</select>"
        "<div class='row' style='grid-column:1/-1;justify-content:flex-end'><a class='btn dark' href='/admin'>Cancelar</a><button class='btn red' type='submit'>Guardar cambios</button></div>"
        "</form></div></div>"
    )
    return web_layout("Editar cuenta", content)


@app.post("/admin/users/<user_id>/quick")
def admin_user_quick(user_id: str) -> Any:
    if not is_admin():
        return redirect("/login")
    users = load_store_users_list()
    target = next((u for u in users if str(u.get("id", "")).strip() == user_id), None)
    if target is None:
        return redirect("/admin")
    if bool(target.get("system_admin")):
        return redirect("/admin")
    role = normalize_store_role(request.form.get("role", target.get("role", "client")))
    group = normalize_store_group(request.form.get("group", target.get("group", "")), role)
    status = normalize_store_status(request.form.get("status", target.get("status", "active")))
    target["role"] = role
    target["group"] = group
    target["status"] = status
    save_store_users_list(users)
    return redirect("/admin")


@app.get("/admin/users/<user_id>/delete")
def admin_user_delete(user_id: str) -> Any:
    if not is_admin():
        return redirect("/login")
    users = load_store_users_list()
    target = next((u for u in users if str(u.get("id", "")).strip() == user_id), None)
    if target is None:
        return redirect("/admin")
    if bool(target.get("system_admin")):
        return redirect("/admin")
    users = [u for u in users if str(u.get("id", "")).strip() != user_id]
    save_store_users_list(users)
    return redirect("/admin")


@app.post("/admin/categories/create")
def admin_category_create() -> Any:
    if not is_admin():
        return redirect("/login")
    ctype = str(request.form.get("type", "")).strip().lower()
    name = str(request.form.get("name", "")).strip()
    slug = slugify(str(request.form.get("slug", "")).strip() or name)
    if ctype not in {"plugin", "theme"} or name == "" or slug == "":
        return redirect("/admin")
    db = load_categories()
    rows = db.get("categories", [])
    if not isinstance(rows, list):
        rows = []
    exists = any(
        isinstance(r, dict)
        and str(r.get("type", "")).strip().lower() == ctype
        and slugify(str(r.get("slug", "")).strip()) == slug
        for r in rows
    )
    if not exists:
        rows.append({"type": ctype, "name": name, "slug": slug})
        db["categories"] = rows
        save_categories(db)
    return redirect("/admin")


@app.route("/admin/categories/edit", methods=["GET", "POST"])
def admin_category_edit() -> Any:
    if not is_admin():
        return redirect("/login")
    ctype = str(request.values.get("type", "")).strip().lower()
    slug = slugify(str(request.values.get("slug", "")).strip())
    if ctype not in {"plugin", "theme"} or slug == "":
        return redirect("/admin")
    db = load_categories()
    rows = db.get("categories", [])
    if not isinstance(rows, list):
        rows = []
    target = None
    for r in rows:
        if not isinstance(r, dict):
            continue
        if str(r.get("type", "")).strip().lower() == ctype and slugify(str(r.get("slug", "")).strip()) == slug:
            target = r
            break
    if target is None:
        return redirect("/admin")
    if request.method == "POST":
        new_name = str(request.form.get("name", "")).strip()
        new_slug = slugify(str(request.form.get("new_slug", "")).strip() or new_name)
        if new_name != "" and new_slug != "":
            old_slug = str(target.get("slug", slug))
            target["name"] = new_name
            target["slug"] = new_slug
            db["categories"] = rows
            save_categories(db)
            catalog = load_catalog()
            mods = catalog.get("modules", [])
            if isinstance(mods, list):
                for m in mods:
                    if not isinstance(m, dict):
                        continue
                    if str(m.get("type", "")).strip().lower() == ctype and slugify(str(m.get("category_slug", "")).strip()) == slugify(old_slug):
                        m["category_slug"] = new_slug
                catalog["modules"] = mods
                save_catalog(catalog)
        return redirect("/admin")
    content = (
        "<div class='card' style='max-width:700px;margin:24px auto'><div class='card-body'>"
        "<h2 style='margin:0 0 12px'>Editar categoría</h2>"
        f"<form method='post' class='row' style='flex-direction:column'>"
        f"<input type='hidden' name='type' value='{ctype}'><input type='hidden' name='slug' value='{slug}'>"
        f"<input class='input' name='name' value='{str(target.get('name',''))}' required>"
        f"<input class='input' name='new_slug' value='{str(target.get('slug',''))}' required>"
        "<button class='btn red' type='submit'>Guardar</button></form>"
        "<p style='margin-top:10px'><a href='/admin'>Volver</a></p></div></div>"
    )
    return web_layout("Editar categoría", content)


@app.get("/admin/categories/delete")
def admin_category_delete() -> Any:
    if not is_admin():
        return redirect("/login")
    ctype = str(request.args.get("type", "")).strip().lower()
    slug = slugify(str(request.args.get("slug", "")).strip())
    if ctype not in {"plugin", "theme"} or slug == "":
        return redirect("/admin")
    db = load_categories()
    rows = db.get("categories", [])
    if not isinstance(rows, list):
        rows = []
    db["categories"] = [
        r for r in rows
        if not (isinstance(r, dict) and str(r.get("type", "")).strip().lower() == ctype and slugify(str(r.get("slug", "")).strip()) == slug)
    ]
    save_categories(db)
    return redirect("/admin")


def find_submission(sub_id: str) -> dict[str, Any] | None:
    subs = load_submissions().get("submissions", [])
    for s in subs:
        if str((s or {}).get("id", "")) == sub_id:
            return s
    return None


@app.get("/admin/submissions/<sub_id>/download")
def admin_download_submission(sub_id: str) -> Any:
    if not is_admin():
        return redirect("/login")
    s = find_submission(sub_id)
    if s is None:
        return "Submission no encontrado", 404
    abs_path = (PACKAGES_DIR / str(s.get("package_path", ""))).resolve()
    if not str(abs_path).startswith(str(PACKAGES_DIR.resolve())) or not abs_path.is_file():
        return "ZIP no encontrado", 404
    return send_file(abs_path, mimetype="application/zip", as_attachment=True)


@app.get("/admin/submissions/<sub_id>/approve")
def admin_approve_submission(sub_id: str) -> Any:
    if not is_admin():
        return redirect("/login")
    db = load_submissions()
    subs = db.get("submissions", [])
    target = None
    for s in subs:
        if str((s or {}).get("id", "")) == sub_id:
            target = s
            break
    if target is None:
        return "Submission no encontrado", 404

    slug = str(target.get("slug", "")).strip().lower()
    catalog = load_catalog()
    modules = catalog.get("modules", [])
    if not isinstance(modules, list):
        modules = []
    existing = None
    for m in modules:
        if str(m.get("slug", "")).strip().lower() == slug:
            existing = m
            break
    version_entry = {
        "version": str(target.get("version", "")).strip(),
        "package_path": str(target.get("package_path", "")).replace("submissions/", ""),
        "sha256": str(target.get("sha256", "")).strip().lower(),
        "signature": str(target.get("signature", "")).strip().lower(),
        "published_at": int(time.time()),
    }
    # promote package location from submissions/slug -> slug/
    src = (PACKAGES_DIR / str(target.get("package_path", ""))).resolve()
    dst_rel = str(version_entry["package_path"])
    dst = (PACKAGES_DIR / dst_rel).resolve()
    dst.parent.mkdir(parents=True, exist_ok=True)
    if src.is_file() and str(src).startswith(str(PACKAGES_DIR.resolve())):
        src.replace(dst)
    version_entry["package_path"] = dst_rel

    if existing is None:
        modules.append(
            {
                "type": str(target.get("type", "plugin")).strip().lower(),
                "slug": slug,
                "name": str(target.get("name", slug)),
                "description": str(target.get("description", "")),
                "details": str(target.get("details", "")),
                "category_slug": slugify(str(target.get("category_slug", "")).strip()),
                "status": "published",
                "cover_image_url": str(target.get("cover_image_url", "")),
                "screenshots": target.get("screenshots", []),
                "developer_name": str(target.get("owner_name", "")),
                "developer_email": str(target.get("owner_email", "")),
                "price_type": str(target.get("price_type", "free")),
                "price_amount": str(target.get("price_amount", "0")),
                "currency": str(target.get("currency", "EUR")).upper(),
                "version": str(target.get("version", "")),
                "versions": [version_entry],
            }
        )
    else:
        existing["type"] = str(target.get("type", "plugin")).strip().lower()
        existing["name"] = str(target.get("name", slug))
        existing["description"] = str(target.get("description", ""))
        existing["details"] = str(target.get("details", ""))
        existing["category_slug"] = slugify(str(target.get("category_slug", "")).strip())
        existing["status"] = "published"
        existing["cover_image_url"] = str(target.get("cover_image_url", ""))
        existing["screenshots"] = target.get("screenshots", [])
        existing["developer_name"] = str(target.get("owner_name", ""))
        existing["developer_email"] = str(target.get("owner_email", ""))
        existing["price_type"] = str(target.get("price_type", "free"))
        existing["price_amount"] = str(target.get("price_amount", "0"))
        existing["currency"] = str(target.get("currency", "EUR")).upper()
        existing["version"] = str(target.get("version", ""))
        versions = existing.get("versions", [])
        if not isinstance(versions, list):
            versions = []
        versions = [v for v in versions if str((v or {}).get("version", "")).strip() != str(target.get("version", "")).strip()]
        versions.insert(0, version_entry)
        existing["versions"] = versions
    catalog["modules"] = modules
    save_catalog(catalog)

    target["status"] = "approved"
    target["approved_at"] = int(time.time())
    db["submissions"] = subs
    save_submissions(db)

    owner_email = str(target.get("owner_email", "")).strip()
    if owner_email:
        smtp_send("Módulo aprobado", f"Tu envío {target.get('name','')} ({slug}) fue aprobado y publicado.", owner_email)
    return redirect("/admin")


@app.get("/admin/submissions/<sub_id>/reject")
def admin_reject_submission(sub_id: str) -> Any:
    if not is_admin():
        return redirect("/login")
    db = load_submissions()
    subs = db.get("submissions", [])
    for s in subs:
        if str((s or {}).get("id", "")) == sub_id:
            s["status"] = "rejected"
            s["rejected_at"] = int(time.time())
            owner_email = str(s.get("owner_email", "")).strip()
            if owner_email:
                smtp_send("Módulo rechazado", f"Tu envío {s.get('name','')} fue rechazado por revisión manual.", owner_email)
            break
    db["submissions"] = subs
    save_submissions(db)
    return redirect("/admin")


@app.get("/api/v1/health")
def health() -> Any:
    return jsonify({"ok": True, "service": "module_store"})


@app.get("/api/v1/catalog")
def catalog() -> Any:
    data = load_catalog()
    requested_type = (request.args.get("type", "") or "").strip().lower()
    if requested_type not in {"plugin", "theme"}:
        view_type = detect_view_type_from_host()
        requested_type = "" if view_type == "all" else view_type
    modules = data.get("modules", [])
    filtered = []
    for m in modules:
        if str(m.get("status", "published")).strip().lower() != "published":
            continue
        item_type = str(m.get("type", "plugin")).strip().lower()
        if requested_type and item_type != requested_type:
            continue
        filtered.append(m)
    return jsonify({"ok": True, "modules": filtered, "type": requested_type or "all"})


@app.post("/api/v1/install-token")
def install_token() -> Any:
    if not verify_crm_signature():
        return jsonify({"ok": False, "error": "unauthorized"}), 401
    payload = request.get_json(silent=True) or {}
    slug = str(payload.get("slug", "")).strip().lower()
    version = str(payload.get("version", "")).strip()
    buyer_email = str(payload.get("buyer_email", "")).strip().lower()
    crm_id = str(request.headers.get("X-CRM-ID", "")).strip().lower()
    if not slug:
        return jsonify({"ok": False, "error": "slug requerido"}), 400
    modules = load_catalog().get("modules", [])
    selected: dict[str, Any] | None = None
    selected_module: dict[str, Any] | None = None
    for m in modules:
        if str(m.get("slug", "")).strip().lower() != slug:
            continue
        if str(m.get("status", "published")).strip().lower() != "published":
            continue
        versions = m.get("versions", [])
        if not isinstance(versions, list):
            continue
        if version:
            selected = next((v for v in versions if str(v.get("version", "")) == version), None)
        if selected is None and versions:
            selected = versions[0]
        if selected:
            selected_module = m
            break
    if selected is None:
        return jsonify({"ok": False, "error": "módulo/versión no publicado"}), 404
    if selected_module is not None:
        price_type = str(selected_module.get("price_type", "free")).strip().lower()
        if price_type != "free" and not has_license_for_identity(crm_id, buyer_email, slug):
            return jsonify({"ok": False, "error": "license_required"}), 403
    path_rel = str(selected.get("package_path", "")).strip().replace("\\", "/")
    sha256 = str(selected.get("sha256", "")).strip().lower()
    signature = str(selected.get("signature", "")).strip().lower()
    if not path_rel or not sha256:
        return jsonify({"ok": False, "error": "publicación inválida"}), 500
    expires = int(time.time()) + max(60, DOWNLOAD_TOKEN_TTL)
    token = sign_download(path_rel, sha256, expires)
    dl_url = f"{request.scheme}://{request.host}/api/v1/download?f={path_rel}&h={sha256}&e={expires}&t={token}"
    return jsonify({"ok": True, "download_url": dl_url, "sha256": sha256, "signature": signature, "expires_at": expires})


@app.get("/api/v1/download")
def download() -> Any:
    path_rel = str(request.args.get("f", "")).strip().replace("\\", "/")
    sha256 = str(request.args.get("h", "")).strip().lower()
    exp = int(str(request.args.get("e", "0")) or "0")
    tok = str(request.args.get("t", "")).strip().lower()
    if not path_rel or not sha256 or not tok or exp <= int(time.time()):
        return jsonify({"ok": False, "error": "token inválido"}), 403
    expected = sign_download(path_rel, sha256, exp)
    if not hmac.compare_digest(expected, tok):
        return jsonify({"ok": False, "error": "firma inválida"}), 403
    abs_path = (PACKAGES_DIR / path_rel).resolve()
    if not str(abs_path).startswith(str(PACKAGES_DIR.resolve())) or not abs_path.is_file():
        return jsonify({"ok": False, "error": "archivo no encontrado"}), 404
    return send_file(abs_path, mimetype="application/zip", as_attachment=True)


@app.post("/api/v1/admin/publish")
def publish_api() -> Any:
    token = request.headers.get("X-STORE-ADMIN-TOKEN", "")
    if not STORE_ADMIN_TOKEN or token != STORE_ADMIN_TOKEN:
        return jsonify({"ok": False, "error": "unauthorized"}), 401
    payload = request.get_json(silent=True) or {}
    module_entry = payload.get("module")
    if not isinstance(module_entry, dict):
        return jsonify({"ok": False, "error": "payload inválido"}), 400
    slug = str(module_entry.get("slug", "")).strip().lower()
    if not slug:
        return jsonify({"ok": False, "error": "slug requerido"}), 400
    catalog_data = load_catalog()
    modules = catalog_data.get("modules", [])
    if not isinstance(modules, list):
        modules = []
    modules = [m for m in modules if str(m.get("slug", "")).strip().lower() != slug]
    modules.append(module_entry)
    catalog_data["modules"] = modules
    save_catalog(catalog_data)
    return jsonify({"ok": True, "slug": slug})


@app.post("/api/v1/crm/register")
def crm_register() -> Any:
    token = request.headers.get("X-STORE-ADMIN-TOKEN", "")
    if not STORE_ADMIN_TOKEN or token != STORE_ADMIN_TOKEN:
        return jsonify({"ok": False, "error": "unauthorized"}), 401
    payload = request.get_json(silent=True) or {}
    crm_id = str(payload.get("crm_id", "")).strip().lower()
    tenant_slug = str(payload.get("tenant_slug", "")).strip().lower()
    tenant_domain = str(payload.get("tenant_domain", "")).strip().lower()
    admin_email = str(payload.get("admin_email", "")).strip().lower()
    if not crm_id:
        return jsonify({"ok": False, "error": "crm_id requerido"}), 400
    registry = load_registrations()
    rows = registry.get("crms", [])
    if not isinstance(rows, list):
        rows = []
    rows = [r for r in rows if str((r or {}).get("crm_id", "")).strip().lower() != crm_id]
    rows.append({"crm_id": crm_id, "tenant_slug": tenant_slug, "tenant_domain": tenant_domain, "admin_email": admin_email, "updated_at": int(time.time())})
    registry["crms"] = rows
    save_registrations(registry)
    return jsonify({"ok": True, "crm_id": crm_id})


@app.post("/api/v1/crm/sso-token")
def crm_sso_token() -> Any:
    if not verify_crm_signature():
        return jsonify({"ok": False, "error": "unauthorized"}), 401
    payload = request.get_json(silent=True) or {}
    crm_id = str(request.headers.get("X-CRM-ID", "")).strip().lower()
    email = str(payload.get("email", "")).strip().lower()
    view_type = str(payload.get("type", "plugin")).strip().lower()
    if view_type not in {"plugin", "theme", "all"}:
        view_type = "plugin"
    if crm_id == "" or email == "":
        return jsonify({"ok": False, "error": "crm/email requeridos"}), 400
    now = int(time.time())
    exp = now + 300
    nonce = secrets.token_urlsafe(18)
    token_payload = f"{crm_id}|{email}|{view_type}|{exp}|{nonce}"
    token = hmac.new(STORE_SHARED_SECRET.encode("utf-8"), token_payload.encode("utf-8"), hashlib.sha256).hexdigest()
    target_host = STORE_HOST
    if view_type == "plugin" and PLUGINS_HOST:
        target_host = PLUGINS_HOST
    elif view_type == "theme" and THEMES_HOST:
        target_host = THEMES_HOST
    sso_url = f"https://{target_host}/sso/login?crm_id={crm_id}&email={email}&type={view_type}&exp={exp}&n={nonce}&sig={token}"
    return jsonify({"ok": True, "sso_url": sso_url, "expires_at": exp})


@app.get("/sso/login")
def sso_login() -> Any:
    crm_id = str(request.args.get("crm_id", "")).strip().lower()
    email = str(request.args.get("email", "")).strip().lower()
    view_type = str(request.args.get("type", "plugin")).strip().lower()
    exp = int(str(request.args.get("exp", "0")) or "0")
    nonce = str(request.args.get("n", "")).strip()
    sig = str(request.args.get("sig", "")).strip().lower()
    if crm_id == "" or email == "" or nonce == "" or sig == "" or exp <= int(time.time()):
        return "SSO token inválido/expirado", 403
    payload = f"{crm_id}|{email}|{view_type}|{exp}|{nonce}"
    expected = hmac.new(STORE_SHARED_SECRET.encode("utf-8"), payload.encode("utf-8"), hashlib.sha256).hexdigest()
    if not hmac.compare_digest(expected, sig):
        return "SSO firma inválida", 403
    session["store_auth"] = True
    session["store_email"] = email
    session["store_name"] = email
    session["store_crm_id"] = crm_id
    users = load_store_users_list()
    current = next((u for u in users if str((u or {}).get("email", "")).strip().lower() == email), None)
    if current and normalize_store_status(current.get("status", "active")) != "active":
        return redirect("/login")
    role = normalize_store_role((current or {}).get("role", "client"))
    session["store_role"] = role
    if view_type == "theme":
        return redirect(f"https://{THEMES_HOST}/")
    if view_type == "plugin":
        return redirect(f"https://{PLUGINS_HOST}/")
    return redirect(f"https://{STORE_HOST}/")


if __name__ == "__main__":
    ensure_paths()
    app.run(host="0.0.0.0", port=int(os.environ.get("PORT", "8091")))
    session_email = str(session.get("store_email", "")).strip().lower()
    session_crm_id = str(session.get("store_crm_id", "")).strip().lower()
