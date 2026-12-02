from __future__ import annotations

import base64
import hashlib
import hmac
import io
import json
import os
import re
import subprocess
import socket
import shutil
import sys
import tarfile
import tempfile
import threading
import zipfile
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timezone
from pathlib import Path
from typing import Any


def _resolve_script(stack_root: Path, script_name: str) -> Path | None:
    candidates = [
        stack_root / script_name,
        stack_root / "docker" / script_name,
    ]
    for path in candidates:
        if path.is_file():
            return path.resolve()
    return None


def _resolve_ops_entrypoint(stack_root: Path) -> Path | None:
    candidates = [
        stack_root / "ops.py",
        stack_root / "docker" / "ops.py",
    ]
    for path in candidates:
        if path.is_file():
            # CP_STACK_ROOT admite rutas relativas (por ejemplo, ".."). El
            # proceso hijo cambia cwd al directorio de ops.py, por lo que el
            # entrypoint debe ser absoluto para no resolver ".." una segunda vez.
            return path.resolve()
    return None


def _run_ops_command(stack_root: Path, args: list[str], extra_env: dict[str, str] | None = None) -> tuple[bool, str]:
    ops_entrypoint = _resolve_ops_entrypoint(stack_root)
    if ops_entrypoint is None:
        return False, f"No se encontro ops.py en {stack_root} ni {stack_root / 'docker'}"
    try:
        child_env = os.environ.copy()
        child_env.update({key: value for key, value in (extra_env or {}).items() if value})
        res = subprocess.run(
            [sys.executable, str(ops_entrypoint), *args],
            cwd=str(ops_entrypoint.parent),
            text=True,
            capture_output=True,
            check=True,
            env=child_env,
        )
        detail = ((res.stdout or "") + "\n" + (res.stderr or "")).strip()
        return True, detail[-4000:] if detail else "ok"
    except subprocess.CalledProcessError as exc:
        detail = ((exc.stdout or "") + "\n" + (exc.stderr or "")).strip()
        return False, detail[-4000:] if detail else f"exit {exc.returncode}"
    except OSError as exc:
        return False, f"No se pudo ejecutar ops.py: {exc}"


def provision_tenant(
    stack_root: Path,
    slug: str,
    domain: str,
    admin_name: str,
    admin_email: str,
    admin_password: str,
) -> tuple[bool, str]:
    return _run_ops_command(
        stack_root,
        [
            "crm",
            "deploy",
            "--tenant-slug",
            slug,
            "--domain",
            domain,
            "--admin-name",
            admin_name,
            "--admin-email",
            admin_email,
            "--admin-password",
            admin_password,
        ],
    )


def provision_tenant_via_deployer(
    stack_root: Path,
    payload: dict[str, str],
    integration_client: dict[str, str] | None = None,
) -> tuple[bool, str]:
    base_dir = str((stack_root / "tenants").resolve())
    tenant_port = (payload.get("tenant_port", "") or "").strip()
    if tenant_port == "" or tenant_port == "8180":
        tenant_port = str(find_available_port(8180))
    payload["tenant_port"] = tenant_port

    cmd = [
        "crm",
        "deploy",
        "--base-dir",
        base_dir,
        "--tenant-slug",
        payload.get("slug", ""),
        "--domain",
        payload.get("domain", ""),
        "--tenant-port",
        tenant_port,
        "--admin-name",
        payload.get("admin_name", "Administrador"),
        "--admin-email",
        payload.get("admin_email", ""),
        "--admin-password",
        payload.get("admin_password", ""),
        "--official-contact-name",
        payload.get("official_contact_name", ""),
        "--official-contact-email",
        payload.get("official_contact_email", ""),
        "--official-contact-phone",
        payload.get("official_contact_phone", ""),
        "--modules-allowed",
        payload.get("modules_allowed", ""),
        "--mariadb-container",
        payload.get("mariadb_container", "nexgestion_mariadb"),
        "--mariadb-root-password",
        payload.get("mariadb_root_password", ""),
        "--db-name",
        payload.get("db_name", ""),
        "--db-user",
        payload.get("db_user", ""),
        "--db-pass",
        payload.get("db_pass", ""),
    ]
    if str(payload.get("send_email", "1") or "1").strip().lower() not in {"0", "false", "no", "off"}:
        cmd.extend(
            [
                "--send-email",
                "--mail-to",
                payload.get("notify_email_to", payload.get("admin_email", "")),
            ]
        )
    return _run_ops_command(
        stack_root,
        cmd,
        {
            "NEX_INTEGRATION_CLIENT_ID": str((integration_client or {}).get("client_id") or ""),
            "NEX_INTEGRATION_CLIENT_SECRET": str((integration_client or {}).get("secret") or ""),
        },
    )


def pool_fill_via_deployer(
    stack_root: Path,
    *,
    resource_key: str = "",
    modules_allowed: str = "",
    tenant_port: str = "",
) -> tuple[bool, str, str]:
    """Llena un slot de reserva. Devuelve (ok, detalle, clave de recurso).

    La clave la genera `ops.py` si no se le impone, y la devuelve en la ultima
    linea con el formato estable `POOL_RESOURCE_KEY=<clave>`. Se parsea de ahi
    y no se adivina: el puerto y la clave pueden cambiar dentro del deploy si
    el que se pidio estaba ocupado.
    """
    base_dir = str((stack_root / "tenants").resolve())
    port = (tenant_port or "").strip() or str(find_available_port(8180))
    cmd = [
        "crm", "pool-fill",
        "--base-dir", base_dir,
        "--tenant-port", port,
        "--modules-allowed", (modules_allowed or "").strip(),
    ]
    key = (resource_key or "").strip()
    if key:
        cmd.extend(["--resource-key", key])
    ok, detail = _run_ops_command(stack_root, cmd)
    resolved = key
    for line in reversed((detail or "").splitlines()):
        if line.startswith("POOL_RESOURCE_KEY="):
            resolved = line.split("=", 1)[1].strip()
            break
    return ok, detail, resolved


def pool_claim_via_deployer(
    stack_root: Path,
    *,
    resource_key: str,
    payload: dict[str, str],
    integration_client: dict[str, str] | None = None,
) -> tuple[bool, str]:
    """Asigna un slot ya caliente a un cliente.

    Mismo contrato de entrada que `provision_tenant_via_deployer()` para que el
    trabajo del job sea intercambiable, pero sin `--tenant-port`, `--db-*` ni
    `--mariadb-*`: el slot ya tiene puerto y base de datos propios y no se
    tocan. Es justo lo que hace que reclamar cueste un reinicio.
    """
    base_dir = str((stack_root / "tenants").resolve())
    cmd = [
        "crm", "pool-claim",
        "--base-dir", base_dir,
        "--resource-key", resource_key,
        "--tenant-slug", payload.get("slug", ""),
        "--domain", payload.get("domain", ""),
        "--admin-name", payload.get("admin_name", "Administrador"),
        "--admin-email", payload.get("admin_email", ""),
        "--admin-password", payload.get("admin_password", ""),
        "--official-contact-name", payload.get("official_contact_name", ""),
        "--official-contact-email", payload.get("official_contact_email", ""),
        "--official-contact-phone", payload.get("official_contact_phone", ""),
        "--modules-allowed", payload.get("modules_allowed", ""),
    ]
    if str(payload.get("send_email", "1") or "1").strip().lower() not in {"0", "false", "no", "off"}:
        cmd.extend(["--send-email", "--mail-to", payload.get("notify_email_to", payload.get("admin_email", ""))])
    return _run_ops_command(
        stack_root,
        cmd,
        {
            "NEX_INTEGRATION_CLIENT_ID": str((integration_client or {}).get("client_id") or ""),
            "NEX_INTEGRATION_CLIENT_SECRET": str((integration_client or {}).get("secret") or ""),
        },
    )


def pool_retire_via_deployer(stack_root: Path, *, resource_key: str, force: bool = False) -> tuple[bool, str]:
    """Destruye un slot sin reclamar.

    No lleva salvaguarda propia a proposito: la comprobacion de que ese
    directorio no tiene un cliente dentro vive en `ops.py`
    (`pool_slot_is_unclaimed`), que es el unico sitio que puede leer el
    `.env.crm` real. Duplicarla aqui invitaria a que las dos se separasen.
    """
    cmd = [
        "crm", "pool-retire",
        "--base-dir", str((stack_root / "tenants").resolve()),
        "--resource-key", resource_key,
    ]
    if force:
        cmd.append("--force")
    return _run_ops_command(stack_root, cmd)


def grant_tenant_modules_via_deployer(stack_root: Path, tenant_slug: str, modules: list[str]) -> tuple[bool, str]:
    selected = sorted({str(item).strip().lower() for item in modules if str(item).strip()})
    if not selected:
        return False, "No hay módulos que conceder."
    return _run_ops_command(
        stack_root,
        ["crm", "grant-modules", "--base-dir", str((stack_root / "tenants").resolve()), "--tenant-slug", tenant_slug, "--modules", ",".join(selected)],
    )


def replace_tenant_modules_via_deployer(stack_root: Path, tenant_slug: str, modules: list[str]) -> tuple[bool, str]:
    selected = sorted({str(item).strip().lower() for item in modules if str(item).strip()})
    return _run_ops_command(
        stack_root,
        ["crm", "replace-modules", "--base-dir", str((stack_root / "tenants").resolve()), "--tenant-slug", tenant_slug, "--modules", ",".join(selected)],
    )


def sync_partner_delegate_via_deployer(
    stack_root: Path, tenant_slug: str, *, mode: str, partner_id: int, user_id: int, email: str, name: str,
) -> tuple[bool, str]:
    return _run_ops_command(
        stack_root,
        ['crm', 'sync-partner-delegate', '--base-dir', str((stack_root / 'tenants').resolve()), '--tenant-slug', tenant_slug,
         '--mode', mode, '--partner-id', str(partner_id), '--user-id', str(user_id), '--email', email, '--name', name],
    )


def deploy_partner_custom_module_zip(
    stack_root: Path,
    tenant_slug: str,
    zip_path: Path,
    *,
    forbidden_slugs: set[str] | None = None,
) -> tuple[bool, dict[str, Any] | str]:
    tenant_dir = stack_root / "tenants" / tenant_slug
    env_path = tenant_dir / ".env.crm"
    if not tenant_dir.exists() or not env_path.exists():
        return False, f"Tenant no encontrado en stack: {tenant_slug}"
    if not zip_path.exists() or not zip_path.is_file():
        return False, "No se encontró el ZIP recibido."

    forbidden = {str(item).strip().lower() for item in (forbidden_slugs or set()) if str(item).strip()}
    temp_root = Path(tempfile.mkdtemp(prefix="cp_partner_module_"))
    destination: Path | None = None
    backup_path: Path | None = None
    try:
        inspect = _extract_partner_module_zip(zip_path, temp_root)
        slug = str(inspect["slug"])
        if slug in forbidden:
            return False, f'El módulo "{slug}" pertenece al catálogo oficial y no puede gestionarse como custom.'
        module_path = Path(str(inspect["module_path"]))
        modules_custom_dir = tenant_dir / "modules_custom"
        modules_custom_dir.mkdir(parents=True, exist_ok=True)
        destination = modules_custom_dir / slug
        operation = "update" if destination.exists() else "install"
        if destination.exists():
            backup_path = modules_custom_dir / f".{slug}__backup_{datetime.now(timezone.utc).strftime('%Y%m%d%H%M%S%f')}"
            if backup_path.exists():
                shutil.rmtree(backup_path, ignore_errors=True)
            shutil.move(str(destination), str(backup_path))
        try:
            shutil.move(str(module_path), str(destination))
            _normalize_tree_permissions(destination)
        except Exception:
            if destination is not None and destination.exists():
                shutil.rmtree(destination, ignore_errors=True)
            if backup_path is not None and backup_path.exists():
                shutil.move(str(backup_path), str(destination))
            raise
        if backup_path is not None and backup_path.exists():
            shutil.rmtree(backup_path, ignore_errors=True)
        return True, {
            "slug": slug,
            "operation": operation,
            "target_path": str(destination),
            "tenant_slug": tenant_slug,
        }
    except Exception as exc:
        if destination is not None and destination.exists() and backup_path is not None and backup_path.exists():
            shutil.rmtree(destination, ignore_errors=True)
            shutil.move(str(backup_path), str(destination))
        return False, str(exc)
    finally:
        shutil.rmtree(temp_root, ignore_errors=True)


def find_available_port(start_port: int = 8180, max_tries: int = 500) -> int:
    port = start_port
    for _ in range(max_tries):
        with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
            s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
            try:
                s.bind(("0.0.0.0", port))
                return port
            except OSError:
                port += 1
                continue
    raise RuntimeError(f"No se encontro puerto libre desde {start_port} en {max_tries} intentos")


def _extract_partner_module_zip(zip_path: Path, extract_root: Path) -> dict[str, str]:
    if zip_path.suffix.lower() != ".zip":
        raise RuntimeError("El archivo debe ser ZIP.")
    try:
        with zipfile.ZipFile(zip_path) as archive:
            _validate_partner_module_zip(archive)
            archive.extractall(extract_root)
    except zipfile.BadZipFile as exc:
        raise RuntimeError(
            "El archivo no es un ZIP legible, o está truncado. Comprueba que subes el .zip "
            f"del módulo y que la subida terminó completa (detalle: {exc})."
        ) from exc
    manifest_info, motivos = _find_module_manifest(extract_root)
    if manifest_info is None:
        # Antes esto era un unico mensaje para cinco causas distintas (sin
        # manifest.json, ilegible, JSON roto, JSON que no es un objeto, slug
        # invalido). El partner no podia saber cual arreglar.
        if motivos:
            raise RuntimeError(
                "El ZIP no contiene un manifest.json utilizable: " + " ".join(motivos)
            )
        raise RuntimeError(
            "El ZIP no contiene ningún manifest.json. Comprime el módulo con su carpeta "
            "raíz incluida, con manifest.json dentro."
        )
    return manifest_info


def _validate_partner_module_zip(archive: zipfile.ZipFile) -> None:
    names = archive.namelist()
    if not names:
        raise RuntimeError("El ZIP está vacío.")
    if len(names) > 2500:
        raise RuntimeError("El ZIP contiene demasiados archivos para una entrega segura.")
    total_size = 0
    max_total = 120 * 1024 * 1024
    max_file = 25 * 1024 * 1024
    for info in archive.infolist():
        normalized = str(info.filename or "").replace("\\", "/")
        if normalized == "":
            raise RuntimeError("ZIP inválido: entrada sin nombre.")
        if "\x00" in normalized:
            raise RuntimeError("ZIP inválido: nombre de archivo malformado.")
        if normalized.startswith("/") or re.match(r"^[A-Za-z]:/", normalized):
            raise RuntimeError("ZIP inválido: contiene rutas absolutas.")
        for part in normalized.split("/"):
            if part == "..":
                raise RuntimeError("ZIP inválido: intento de path traversal detectado.")
        mode = (info.external_attr >> 16) & 0xF000
        if mode == 0xA000:
            raise RuntimeError("ZIP inválido: no se permiten enlaces simbólicos.")
        if info.file_size < 0 or info.file_size > max_file:
            raise RuntimeError("ZIP inválido: archivo demasiado grande para entrega segura.")
        total_size += int(info.file_size)
        if total_size > max_total:
            raise RuntimeError("ZIP inválido: tamaño total descomprimido excede el límite seguro.")


def _find_module_manifest(root_path: Path) -> tuple[dict[str, str] | None, list[str]]:
    """Localiza el manifest.json menos profundo y explica por que descarta el resto.

    Devuelve `(candidato, motivos)`. Los motivos solo se usan cuando no hay
    candidato: describen, uno por manifiesto descartado, por que no servia, de
    modo que el partner sepa que corregir en vez de recibir una negativa muda.

    OJO: el criterio aqui es MAS LAXO que el del CRM
    (`GestorModulos::diagnosticarContratoManifestModulo`), que ademas exige
    views/actions/permisos validos y que los ficheros declarados existan. Un ZIP
    aceptado aqui puede seguir siendo invisible en el CRM del tenant.
    """
    candidate: dict[str, str] | None = None
    candidate_depth = 10**9
    motivos: list[str] = []
    for manifest_path in sorted(root_path.rglob("manifest.json")):
        if not manifest_path.is_file():
            continue
        try:
            relativo = manifest_path.relative_to(root_path).as_posix()
        except ValueError:
            relativo = manifest_path.name
        try:
            decoded = json.loads(manifest_path.read_text(encoding="utf-8"))
        except OSError as exc:
            motivos.append(f"{relativo} no se pudo leer ({exc.strerror or exc}).")
            continue
        except UnicodeDecodeError:
            motivos.append(f"{relativo} no esta codificado en UTF-8.")
            continue
        except json.JSONDecodeError as exc:
            motivos.append(f"{relativo} no es JSON valido (linea {exc.lineno}, columna {exc.colno}).")
            continue
        if not isinstance(decoded, dict):
            motivos.append(f"{relativo} no contiene un objeto JSON en la raiz.")
            continue
        slug = str(decoded.get("slug") or "").strip().lower()
        if not slug:
            motivos.append(f"{relativo} no declara slug.")
            continue
        if not re.fullmatch(r"[a-z0-9_]+", slug):
            motivos.append(
                f"{relativo} declara el slug '{slug}', que no es valido "
                "(solo minusculas, numeros y guion bajo)."
            )
            continue
        module_path = manifest_path.parent
        relative = module_path.relative_to(root_path).as_posix()
        depth = relative.count("/")
        if depth < candidate_depth:
            candidate_depth = depth
            candidate = {"slug": slug, "module_path": str(module_path)}
    return candidate, motivos


def _normalize_tree_permissions(root: Path) -> None:
    if not root.exists():
        return
    try:
        os.chmod(root, 0o775)
    except Exception:
        pass
    for path in root.rglob("*"):
        try:
            os.chmod(path, 0o775 if path.is_dir() else 0o664)
        except Exception:
            pass
        if os.name == "posix":
            try:
                os.chown(path, 33, 33)
            except Exception:
                pass


def update_tenants_via_script(stack_root: Path, tag: str) -> tuple[bool, str]:
    base_dir = str((stack_root / "tenants").resolve())
    return _run_ops_command(stack_root, ["crm", "update", "--all", "--yes", "--base-dir", base_dir, "--tag", tag])


def tenant_support_summary(stack_root: Path, slug: str) -> dict[str, Any] | None:
    tenant_dir = stack_root / "tenants" / slug
    env_path = tenant_dir / ".env.crm"
    if not env_path.exists():
        return None
    env = _parse_env_file(env_path)
    domain = (env.get("TENANT_DOMAIN") or env.get("APP_HOST") or env.get("APP_DOMAIN") or "").strip()
    app_url = (env.get("APP_URL") or "").strip()
    db_name = (env.get("DB_DATABASE") or env.get("DB_NAME") or "").strip()
    db_user = (env.get("DB_USERNAME") or env.get("DB_USER") or "").strip()
    db_pass = (env.get("DB_PASSWORD") or env.get("DB_PASS") or "").strip()
    container_name = (env.get("TENANT_CONTAINER_NAME") or f"nexgestion_tenant_{slug}").strip()
    image = (env.get("CRM_IMAGE") or "").strip()
    tenant_port = (env.get("TENANT_PORT") or "").strip()
    return {
        "slug": slug,
        "path": str(tenant_dir),
        "env_path": str(env_path),
        "domain": domain,
        "app_url": app_url,
        "tenant_port": tenant_port,
        "container_name": container_name,
        "image": image,
        "db_name": db_name,
        "db_user": db_user,
        "db_pass_masked": _mask_secret(db_pass),
        "db_host": (env.get("DB_HOST") or "mariadb").strip(),
        "db_port": (env.get("DB_PORT") or "3306").strip(),
        "admin_name": (env.get("ADMIN_NAME") or env.get("ADMIN_CONTACT_NAME") or "").strip(),
        "admin_email": (env.get("ADMIN_EMAIL") or env.get("ADMIN_CONTACT_EMAIL") or "").strip(),
        "admin_mobile": (env.get("ADMIN_PHONE") or env.get("ADMIN_MOBILE") or env.get("ADMIN_CONTACT_PHONE") or "").strip(),
    }


def tenant_fiscal_activity_state(stack_root: Path, slug: str) -> tuple[bool, str]:
    """Return fiscal activity for retention, failing safe when the tenant cannot be inspected."""
    tenant_dir = stack_root / "tenants" / slug
    env_path = tenant_dir / ".env.crm"
    if not env_path.exists():
        return True, "No se pudo verificar la actividad fiscal: falta .env.crm; se aplicará retención fiscal por seguridad."
    env = _parse_env_file(env_path)
    db_name = (env.get("DB_DATABASE") or env.get("DB_NAME") or "").strip()
    db_user = (env.get("DB_USERNAME") or env.get("DB_USER") or "").strip()
    db_pass = (env.get("DB_PASSWORD") or env.get("DB_PASS") or "").strip()
    if not db_name or not db_user:
        return True, "No se pudo verificar la actividad fiscal: faltan credenciales de base de datos; se aplicará retención fiscal por seguridad."

    mysql_container = _resolve_mysql_container((env.get("DB_HOST") or "mariadb").strip())
    try:
        records = _mysql_exec(
            mysql_container,
            db_user,
            db_pass,
            db_name,
            "SELECT COUNT(1) FROM billing_fiscal_records",
            allow_fail=True,
        )
        if records != "":
            return int(records.splitlines()[0].strip() or "0") > 0, "Ledger fiscal comprobado."

        issued = _mysql_exec(
            mysql_container,
            db_user,
            db_pass,
            db_name,
            "SELECT COUNT(1) FROM billing_invoices WHERE COALESCE(status, 'draft') <> 'draft'",
            allow_fail=True,
        )
        if issued != "":
            return int(issued.splitlines()[0].strip() or "0") > 0, "Facturas emitidas comprobadas en tenant legado."
    except (RuntimeError, ValueError) as exc:
        return True, f"No se pudo verificar la actividad fiscal ({exc}); se aplicará retención fiscal por seguridad."

    return True, "No se pudo comprobar el ledger fiscal; se aplicará retención fiscal por seguridad."


def list_tenant_backups(stack_root: Path, slug: str, limit: int = 20) -> list[dict[str, Any]]:
    backup_dir = _resolve_backup_dir(stack_root)
    if not backup_dir.exists():
        return []
    items: list[dict[str, Any]] = []
    for path in sorted(backup_dir.glob(f"{slug}_*.tar.gz"), key=lambda item: item.stat().st_mtime, reverse=True):
        stat = path.stat()
        items.append(
            {
                "name": path.name,
                "path": str(path),
                "size_bytes": int(stat.st_size),
                "updated_at": datetime.fromtimestamp(stat.st_mtime, tz=timezone.utc).strftime("%Y-%m-%d %H:%M:%S UTC"),
            }
        )
        if len(items) >= limit:
            break
    return items


def create_tenant_backup(stack_root: Path, slug: str) -> tuple[bool, str]:
    infra_env = _load_infra_env(stack_root)
    root_pw = (infra_env.get("MARIADB_ROOT_PASSWORD") or "").strip()
    if root_pw == "":
        return False, "Falta MARIADB_ROOT_PASSWORD en infra/.env"
    base_dir = str((stack_root / "tenants").resolve())
    backup_dir = str(_resolve_backup_dir(stack_root).resolve())
    return _run_ops_command(
        stack_root,
        [
            "crm",
            "backup",
            "--base-dir",
            base_dir,
            "--tenant",
            slug,
            "--output-dir",
            backup_dir,
            "--mariadb-container",
            "nexgestion_mariadb",
            "--mariadb-root-password",
            root_pw,
            "--yes",
        ],
    )


def archive_fichador_legal_records(stack_root: Path, slug: str) -> tuple[bool, str]:
    """Create an encrypted, integrity-verifiable Fichador archive before tenant destruction.

    The archive deliberately contains only the timekeeping module tables.  It is not a
    tenant backup and cannot be silently restored as one; the controller receives it
    as a legal evidence package when the service is closed.
    """
    tenant_dir = stack_root / "tenants" / slug
    env_path = tenant_dir / ".env.crm"
    if not env_path.exists():
        return False, f"No existe .env.crm para el tenant {slug}; no se puede custodiar Fichador."
    key_raw = (os.environ.get("CP_LEGAL_ARCHIVE_KEY") or "").strip()
    if key_raw == "":
        return False, "Falta CP_LEGAL_ARCHIVE_KEY; se bloquea la purga para no perder registros de Fichador."
    try:
        key = base64.urlsafe_b64decode(key_raw.encode("ascii"))
    except (ValueError, UnicodeEncodeError) as exc:
        return False, f"CP_LEGAL_ARCHIVE_KEY no está codificada en base64: {exc}"
    if len(key) != 32:
        return False, "CP_LEGAL_ARCHIVE_KEY debe contener exactamente 32 bytes para AES-256-GCM."
    try:
        from cryptography.hazmat.primitives.ciphers.aead import AESGCM
    except ImportError:
        return False, "Falta la dependencia cryptography; se bloquea la purga legal de Fichador."

    env = _parse_env_file(env_path)
    db_name = (env.get("DB_DATABASE") or env.get("DB_NAME") or "").strip()
    mariadb_container, root_pw = _resolve_infra_db_admin(stack_root)
    if db_name == "" or mariadb_container == "" or root_pw == "":
        return False, "Faltan datos de acceso de MariaDB; no se puede custodiar Fichador."

    table_names = [
        "time_clock_entries", "time_clock_staff", "time_clock_daily_summary", "time_clock_shifts",
        "time_clock_absences", "time_clock_audit_log", "time_clock_schedules", "time_clock_settings",
        "time_clock_monthly_statement",
    ]
    check = subprocess.run(
        ["docker", "exec", mariadb_container, "mariadb", "-uroot", f"-p{root_pw}", "-Nse", "SHOW TABLES LIKE 'time_clock_%'", db_name],
        cwd=str(stack_root), text=True, capture_output=True, check=False,
    )
    if check.returncode != 0:
        return False, "No se pudo comprobar el esquema de Fichador antes de la purga."
    existing_tables = set((check.stdout or "").splitlines())
    if "time_clock_entries" not in existing_tables:
        return True, "Fichador no estaba instalado; no se generó archivo legal."
    table_names = [table for table in table_names if table in existing_tables]

    dump = subprocess.run(
        ["docker", "exec", mariadb_container, "mariadb-dump", "-uroot", f"-p{root_pw}", "--single-transaction", "--skip-comments", db_name, *table_names],
        cwd=str(stack_root), capture_output=True, check=False,
    )
    if dump.returncode != 0 or not dump.stdout:
        return False, "No se pudo exportar el registro legal de Fichador; la purga queda bloqueada."

    timestamp = datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    manifest = {
        "schema": "nexgestion.fichador.legal-archive.v1",
        "tenant": slug,
        "created_at": timestamp,
        "tables": table_names,
        "dump_sha256": hashlib.sha256(dump.stdout).hexdigest(),
        "encryption": "AES-256-GCM",
    }
    manifest_bytes = json.dumps(manifest, ensure_ascii=False, sort_keys=True, separators=(",", ":")).encode("utf-8")
    manifest["manifest_hmac_sha256"] = hmac.new(key, manifest_bytes, hashlib.sha256).hexdigest()
    payload = io.BytesIO()
    with tarfile.open(fileobj=payload, mode="w:gz") as archive:
        dump_info = tarfile.TarInfo("fichador.sql")
        dump_info.size = len(dump.stdout)
        archive.addfile(dump_info, io.BytesIO(dump.stdout))
        manifest_full = json.dumps(manifest, ensure_ascii=False, sort_keys=True, indent=2).encode("utf-8")
        manifest_info = tarfile.TarInfo("manifest.json")
        manifest_info.size = len(manifest_full)
        archive.addfile(manifest_info, io.BytesIO(manifest_full))
    nonce = os.urandom(12)
    encrypted = AESGCM(key).encrypt(nonce, payload.getvalue(), slug.encode("utf-8"))
    output_dir = stack_root / "legal_archives" / "fichador" / slug
    output_dir.mkdir(parents=True, exist_ok=True)
    archive_path = output_dir / f"{timestamp}.fichador.aesgcm"
    sidecar_path = output_dir / f"{timestamp}.json"
    temp_path = archive_path.with_suffix(".tmp")
    temp_path.write_bytes(nonce + encrypted)
    temp_path.replace(archive_path)
    sidecar_path.write_text(json.dumps({
        "schema": manifest["schema"], "tenant": slug, "created_at": timestamp,
        "archive": archive_path.name, "archive_sha256": hashlib.sha256(archive_path.read_bytes()).hexdigest(),
        "dump_sha256": manifest["dump_sha256"], "manifest_hmac_sha256": manifest["manifest_hmac_sha256"],
    }, sort_keys=True, indent=2) + "\n", encoding="utf-8")
    return True, f"Archivo legal de Fichador creado: {archive_path.relative_to(stack_root)}"


def restore_tenant_backup(
    stack_root: Path,
    backup_name: str,
    target_slug: str,
    target_port: str = "",
    image_tag: str = "",
) -> tuple[bool, str]:
    backup_dir = _resolve_backup_dir(stack_root)
    backup_path = backup_dir / backup_name
    if not backup_path.exists():
        return False, f"No existe backup: {backup_path}"

    infra_env = _load_infra_env(stack_root)
    root_pw = (infra_env.get("MARIADB_ROOT_PASSWORD") or "").strip()
    if root_pw == "":
        return False, "Falta MARIADB_ROOT_PASSWORD en infra/.env"

    cmd = [
        "crm",
        "restore",
        "--backup",
        str(backup_path.resolve()),
        "--base-dir",
        str((stack_root / "tenants").resolve()),
        "--tenant",
        target_slug,
        "--mariadb-container",
        (infra_env.get("MARIADB_CONTAINER") or "nexgestion_mariadb").strip() or "nexgestion_mariadb",
        "--mariadb-root-password",
        root_pw,
        "--yes",
    ]
    if target_port.strip():
        cmd.extend(["--tenant-port", target_port.strip()])
    if image_tag.strip():
        cmd.extend(["--image-tag", image_tag.strip()])

    return _run_ops_command(stack_root, cmd)


def rotate_tenant_db_password(stack_root: Path, slug: str, new_password: str) -> tuple[bool, str]:
    tenant_dir = stack_root / "tenants" / slug
    env_path = tenant_dir / ".env.crm"
    if not env_path.exists():
        return False, f"No existe .env.crm para tenant {slug}"
    env = _parse_env_file(env_path)
    db_user = (env.get("DB_USERNAME") or env.get("DB_USER") or "").strip()
    db_name = (env.get("DB_DATABASE") or env.get("DB_NAME") or "").strip()
    if db_user == "" or db_name == "":
        return False, "Faltan DB_USER/DB_NAME en .env.crm"

    infra_env = _load_infra_env(stack_root)
    root_pw = (infra_env.get("MARIADB_ROOT_PASSWORD") or "").strip()
    if root_pw == "":
        return False, "Falta MARIADB_ROOT_PASSWORD en infra/.env"

    mariadb_container = (infra_env.get("MARIADB_CONTAINER") or "nexgestion_mariadb").strip() or "nexgestion_mariadb"
    sql = (
        f"ALTER USER '{_sql_escape(db_user)}'@'%' IDENTIFIED BY '{_sql_escape(new_password)}';"
        f"GRANT ALL PRIVILEGES ON `{db_name}`.* TO '{_sql_escape(db_user)}'@'%';"
        "FLUSH PRIVILEGES;"
    )
    res = subprocess.run(
        [
            "docker",
            "exec",
            mariadb_container,
            "mariadb",
            "-uroot",
            f"-p{root_pw}",
            "-e",
            sql,
        ],
        cwd=str(stack_root),
        text=True,
        capture_output=True,
        check=False,
    )
    if res.returncode != 0:
        detail = (res.stderr or res.stdout or "").strip()
        return False, detail or f"mysql exit {res.returncode}"

    _upsert_env_value(env_path, "DB_PASS", new_password)
    _upsert_env_value(env_path, "DB_PASSWORD", new_password)
    restart = subprocess.run(
        ["docker", "compose", "--env-file", ".env.crm", "up", "-d", "--force-recreate", "app"],
        cwd=str(tenant_dir),
        text=True,
        capture_output=True,
        check=False,
    )
    if restart.returncode != 0:
        detail = (restart.stderr or restart.stdout or "").strip()
        return False, f"Password rotada pero el reinicio del tenant fallo: {detail}"
    tail = ((restart.stdout or "") + "\n" + (restart.stderr or "")).strip()
    return True, tail[-2000:] if tail else "Password MySQL rotada"


def provision_tenant_integration_client(stack_root: Path, slug: str, client_id: str, client_secret: str) -> tuple[bool, str]:
    normalized_slug = str(slug or "").strip().lower()
    if not re.fullmatch(r"[a-z0-9][a-z0-9_-]{0,62}", normalized_slug):
        return False, "Slug de tenant inválido"
    if not str(client_id or "").strip() or not str(client_secret or "").strip():
        return False, "Falta credencial de integración"
    tenants_root = (stack_root / "tenants").resolve()
    tenant_dir = (tenants_root / normalized_slug).resolve()
    if tenant_dir.parent != tenants_root or not tenant_dir.is_dir():
        return False, f"No existe el directorio del tenant {normalized_slug}"
    env_path = tenant_dir / ".env.crm"
    if not env_path.is_file():
        return False, f"No existe .env.crm para tenant {normalized_slug}"

    previous_env = env_path.read_text(encoding="utf-8")
    _upsert_env_value(env_path, "CONTROL_PLANE_INTEGRATION_CLIENT_ID", str(client_id).strip())
    _upsert_env_value(env_path, "CONTROL_PLANE_INTEGRATION_CLIENT_SECRET", str(client_secret).strip())
    restart = subprocess.run(
        ["docker", "compose", "--env-file", ".env.crm", "up", "-d", "--force-recreate", "app"],
        cwd=str(tenant_dir), text=True, capture_output=True, check=False,
    )
    if restart.returncode == 0:
        detail = ((restart.stdout or "") + "\n" + (restart.stderr or "")).strip()
        return True, detail[-2000:] if detail else "Credencial de integración instalada"

    env_path.write_text(previous_env, encoding="utf-8")
    rollback = subprocess.run(
        ["docker", "compose", "--env-file", ".env.crm", "up", "-d", "--force-recreate", "app"],
        cwd=str(tenant_dir), text=True, capture_output=True, check=False,
    )
    detail = (restart.stderr or restart.stdout or "").strip()
    rollback_detail = "ok" if rollback.returncode == 0 else "falló"
    return False, f"No se pudo instalar la credencial; .env restaurado, rollback={rollback_detail}: {detail[-1200:]}"


def reset_tenant_admin_password(
    stack_root: Path,
    slug: str,
    admin_email: str,
    new_password: str,
) -> tuple[bool, str]:
    """Reset an existing tenant application admin without changing its stack."""
    normalized_slug = str(slug or "").strip().lower()
    if not re.fullmatch(r"[a-z0-9][a-z0-9_-]{0,62}", normalized_slug):
        return False, "Slug de tenant inválido"
    if not str(admin_email or "").strip() or not str(new_password or ""):
        return False, "Faltan email de administrador o nueva contraseña"
    if len(str(new_password)) < 8:
        return False, "La nueva contraseña debe tener al menos 8 caracteres"

    tenants_root = (stack_root / "tenants").resolve()
    tenant_dir = (tenants_root / normalized_slug).resolve()
    if tenant_dir.parent != tenants_root or not tenant_dir.is_dir():
        return False, f"No existe el directorio del tenant {normalized_slug}"
    env_path = tenant_dir / ".env.crm"
    if not env_path.exists():
        return False, f"No existe .env.crm para tenant {normalized_slug}"

    env = _parse_env_file(env_path)
    container_name = (env.get("TENANT_CONTAINER_NAME") or f"nexgestion_tenant_{normalized_slug}").strip()
    if not container_name:
        return False, "Falta TENANT_CONTAINER_NAME en .env.crm"
    db_driver = (env.get("DB_DRIVER") or "mysql").strip().lower() or "mysql"
    cmd = [
        "docker",
        "exec",
        container_name,
        "php",
        "bin/reset_tenant_admin_password.php",
        f"--admin-email={str(admin_email).strip().lower()}",
        f"--admin-password={new_password}",
        f"--db-driver={db_driver}",
    ]
    for option, key in (
        ("db-host", "DB_HOST"),
        ("db-port", "DB_PORT"),
        ("db-name", "DB_NAME"),
        ("db-user", "DB_USER"),
        ("db-pass", "DB_PASS"),
        ("db-path", "DB_PATH"),
    ):
        aliases = {
            "DB_NAME": ("DB_NAME", "DB_DATABASE"),
            "DB_USER": ("DB_USER", "DB_USERNAME"),
            "DB_PASS": ("DB_PASS", "DB_PASSWORD"),
        }.get(key, (key,))
        value = next((str(env.get(alias) or "").strip() for alias in aliases if str(env.get(alias) or "").strip()), "")
        if value:
            cmd.append(f"--{option}={value}")
    try:
        result = subprocess.run(
            cmd,
            cwd=str(tenant_dir),
            text=True,
            capture_output=True,
            check=False,
        )
    except OSError as exc:
        return False, f"No se pudo ejecutar el restablecimiento del tenant: {exc}"
    detail = ((result.stderr or "") + "\n" + (result.stdout or "")).strip()
    detail = detail.replace(str(new_password), "[redacted]")
    if result.returncode != 0:
        return False, detail[-2000:] if detail else f"reset tenant exit {result.returncode}"
    return True, detail[-2000:] if detail else "Contraseña de administrador restablecida"


def update_tenant_domain_settings(
    stack_root: Path,
    slug: str,
    domain: str,
    app_url: str = "",
) -> tuple[bool, str]:
    tenant_dir = stack_root / "tenants" / slug
    env_path = tenant_dir / ".env.crm"
    if not env_path.exists():
        return False, f"No existe .env.crm para tenant {slug}"
    env = _parse_env_file(env_path)
    tenant_port = (env.get("TENANT_PORT") or "8180").strip() or "8180"
    cleaned_domain = (domain or "").strip().lower()
    if cleaned_domain == "":
        return False, "Dominio requerido"
    final_url = (app_url or "").strip()
    if final_url == "":
        final_url = f"https://{cleaned_domain}"
    trusted = [f"https://{cleaned_domain}", f"{cleaned_domain}:{tenant_port}"]
    _upsert_env_value(env_path, "TENANT_DOMAIN", cleaned_domain)
    _upsert_env_value(env_path, "APP_URL", final_url)
    _upsert_env_value(env_path, "SESSION_COOKIE_DOMAIN", cleaned_domain)
    _upsert_env_value(env_path, "APP_TRUSTED_ORIGINS", ",".join(trusted))

    restart = subprocess.run(
        ["docker", "compose", "--env-file", ".env.crm", "up", "-d", "--force-recreate", "app"],
        cwd=str(tenant_dir),
        text=True,
        capture_output=True,
        check=False,
    )
    if restart.returncode != 0:
        detail = (restart.stderr or restart.stdout or "").strip()
        return False, f"Dominio actualizado en env pero reinicio falló: {detail}"
    tail = ((restart.stdout or "") + "\n" + (restart.stderr or "")).strip()
    return True, tail[-2000:] if tail else "Dominio actualizado"


def _probe_tenant_status(entry: Path) -> dict[str, Any]:
    status = "unknown"
    detail = ""
    try:
        ps = subprocess.run(
            ["docker", "compose", "--env-file", ".env.crm", "ps", "--status", "running", "-q"],
            cwd=str(entry),
            check=False,
            text=True,
            capture_output=True,
        )
        if ps.returncode == 0 and (ps.stdout or "").strip():
            status = "running"
        else:
            status = "stopped"
            detail = (ps.stderr or ps.stdout or "").strip()
    except Exception as exc:
        status = "error"
        detail = str(exc)
    return {
        "slug": entry.name,
        "path": str(entry),
        "status": status,
        "detail": detail[:240],
    }


def discover_tenants(stack_root: Path) -> list[dict[str, Any]]:
    base = stack_root / "tenants"
    if not base.exists():
        return []
    candidates: list[Path] = []
    for entry in sorted(base.iterdir(), key=lambda p: p.name):
        if not entry.is_dir():
            continue
        compose = entry / "docker-compose.yml"
        envf = entry / ".env.crm"
        if not compose.exists() or not envf.exists():
            continue
        candidates.append(entry)
    if not candidates:
        return []
    # Cada candidato dispara un "docker compose ps" (subproceso); con muchos
    # tenants la suma secuencial se nota como lag real al abrir la pestaña.
    # Se resuelven en paralelo (I/O-bound, libera el GIL en subprocess.run)
    # y pool.map conserva el orden ya ordenado por nombre.
    with ThreadPoolExecutor(max_workers=min(16, len(candidates))) as pool:
        return list(pool.map(_probe_tenant_status, candidates))


def _tenant_activity_row(stack_root: Path, tenant: dict[str, Any], now: datetime) -> dict[str, Any]:
    slug = tenant["slug"]
    tenant_dir = stack_root / "tenants" / slug
    env = _parse_env_file(tenant_dir / ".env.crm")
    db_driver = (env.get("DB_DRIVER") or "mysql").strip().lower()
    row: dict[str, Any] = {
        "slug": slug,
        "status": tenant.get("status", "unknown"),
        "clients_count": None,
        "last_admin_activity": None,
        "inactive_days": None,
        "activity_level": "unknown",
        "delete_candidate": False,
        "delete_reason": "",
        "error": "",
    }
    try:
        if db_driver == "mysql":
            _fill_mysql_activity(row, env, now)
        else:
            row["error"] = f"driver no soportado para lectura de actividad: {db_driver}"
        _classify_activity(row)
    except Exception as exc:
        row["error"] = str(exc)
        _classify_activity(row)
    return row


def tenant_activity_snapshot(stack_root: Path, tenants: list[dict[str, Any]] | None = None) -> list[dict[str, Any]]:
    if tenants is None:
        tenants = discover_tenants(stack_root)
    if not tenants:
        return []
    now = datetime.now(timezone.utc)
    # Cada tenant implica varios "docker exec ... mysql -e" (subprocesos) para
    # leer sus contadores de actividad; en secuencial escala linealmente con
    # el numero de tenants. Se resuelven en paralelo por tenant (cada tenant
    # sigue siendo secuencial internamente) para acotar el lag a la tenant
    # mas lenta en vez de a la suma de todas.
    with ThreadPoolExecutor(max_workers=min(16, len(tenants))) as pool:
        return list(pool.map(lambda tenant: _tenant_activity_row(stack_root, tenant, now), tenants))


def tenant_action(stack_root: Path, slug: str, action: str) -> tuple[bool, str]:
    tenant_dir = stack_root / "tenants" / slug
    if not tenant_dir.exists():
        return False, f"Tenant no encontrado: {slug}"
    if action not in {"start", "stop", "restart", "delete"}:
        return False, "Accion invalida"

    if action == "start":
        cmd = ["docker", "compose", "--env-file", ".env.crm", "up", "-d"]
    elif action == "stop":
        cmd = ["docker", "compose", "--env-file", ".env.crm", "stop"]
    elif action == "delete":
        ps = subprocess.run(
            ["docker", "compose", "--env-file", ".env.crm", "ps", "--status", "running", "-q"],
            cwd=str(tenant_dir),
            check=False,
            text=True,
            capture_output=True,
        )
        if ps.returncode == 0 and (ps.stdout or "").strip():
            return False, "Detén el tenant antes de eliminarlo."
        down_cmd = ["docker", "compose", "--env-file", ".env.crm", "down", "--remove-orphans"]
        try:
            subprocess.run(down_cmd, cwd=str(tenant_dir), check=False, text=True, capture_output=True)
            shutil.rmtree(tenant_dir)
            return True, "Tenant eliminado."
        except Exception as exc:
            return False, str(exc)
    else:
        cmd = ["docker", "compose", "--env-file", ".env.crm", "restart"]
    try:
        res = subprocess.run(cmd, cwd=str(tenant_dir), check=True, text=True, capture_output=True)
        return True, (res.stdout or "ok").strip()[-400:]
    except subprocess.CalledProcessError as exc:
        detail = (exc.stderr or exc.stdout or "").strip()
        return False, detail or f"exit {exc.returncode}"


def destroy_tenant_completely(stack_root: Path, slug: str) -> tuple[bool, str]:
    tenant_dir = stack_root / "tenants" / slug
    env_path = tenant_dir / ".env.crm"
    env = _parse_env_file(env_path) if env_path.exists() else {}
    db_name = (env.get("DB_DATABASE") or env.get("DB_NAME") or "").strip()
    db_user = (env.get("DB_USERNAME") or env.get("DB_USER") or "").strip()
    mariadb_container, root_pw = _resolve_infra_db_admin(stack_root)

    if tenant_dir.exists() and (tenant_dir / "docker-compose.yml").exists():
        subprocess.run(
            ["docker", "compose", "--env-file", ".env.crm", "down", "--remove-orphans", "-v"],
            cwd=str(tenant_dir),
            text=True,
            capture_output=True,
            check=False,
        )

    if tenant_dir.exists():
        shutil.rmtree(tenant_dir, ignore_errors=False)

    if db_name and db_user and (mariadb_container == "" or root_pw == ""):
        return False, "Faltan credenciales root de MariaDB para purgar DB demo"

    if db_name and db_user and mariadb_container and root_pw:
        sql = (
            f"DROP DATABASE IF EXISTS `{db_name}`;"
            f"DROP USER IF EXISTS '{_sql_escape(db_user)}'@'%';"
            f"DROP USER IF EXISTS '{_sql_escape(db_user)}'@'localhost';"
            "FLUSH PRIVILEGES;"
        )
        res = subprocess.run(
            [
                "docker",
                "exec",
                mariadb_container,
                "mariadb",
                "-uroot",
                f"-p{root_pw}",
                "-e",
                sql,
            ],
            cwd=str(stack_root),
            text=True,
            capture_output=True,
            check=False,
        )
        if res.returncode != 0:
            detail = (res.stderr or res.stdout or "").strip()
            return False, detail or f"mysql exit {res.returncode}"
    return True, "Tenant destruido completamente"


def _parse_env_file(path: Path) -> dict[str, str]:
    out: dict[str, str] = {}
    if not path.exists():
        return out
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, val = line.split("=", 1)
        out[key.strip()] = val.strip().strip('"').strip("'")
    return out


def _upsert_env_value(path: Path, key: str, value: str) -> None:
    lines = path.read_text(encoding="utf-8").splitlines() if path.exists() else []
    out: list[str] = []
    found = False
    for raw in lines:
        if "=" in raw and raw.split("=", 1)[0].strip() == key:
            out.append(f"{key}={value}")
            found = True
        else:
            out.append(raw)
    if not found:
        out.append(f"{key}={value}")
    path.write_text("\n".join(out).rstrip() + "\n", encoding="utf-8")


def _resolve_backup_dir(stack_root: Path) -> Path:
    candidates = [
        stack_root / "docker" / "backups",
        stack_root / "backups",
    ]
    for path in candidates:
        if path.exists():
            return path
    candidates[0].mkdir(parents=True, exist_ok=True)
    return candidates[0]


def _load_infra_env(stack_root: Path) -> dict[str, str]:
    candidates = [
        stack_root / "docker" / "infra" / ".env",
        stack_root / "infra" / ".env",
    ]
    for path in candidates:
        if path.exists():
            return _parse_env_file(path)
    return {}


def _resolve_infra_db_admin(stack_root: Path) -> tuple[str, str]:
    infra_env = _load_infra_env(stack_root)
    return (
        (infra_env.get("MARIADB_CONTAINER") or "nexgestion_mariadb").strip() or "nexgestion_mariadb",
        (infra_env.get("MARIADB_ROOT_PASSWORD") or "").strip(),
    )


def _sql_escape(value: str) -> str:
    return value.replace("\\", "\\\\").replace("'", "\\'")


def _mask_secret(value: str) -> str:
    secret = (value or "").strip()
    if secret == "":
        return ""
    if len(secret) <= 8:
        return "*" * len(secret)
    return f"{secret[:3]}{'*' * max(4, len(secret) - 6)}{secret[-3:]}"


def _fill_mysql_activity(row: dict[str, Any], env: dict[str, str], now: datetime) -> None:
    db_name = (env.get("DB_DATABASE") or env.get("DB_NAME") or "").strip()
    db_user = (env.get("DB_USERNAME") or env.get("DB_USER") or "").strip()
    db_pass = (env.get("DB_PASSWORD") or env.get("DB_PASS") or "").strip()
    db_host = (env.get("DB_HOST") or "mariadb").strip()
    mysql_container = _resolve_mysql_container(db_host)
    if not db_name or not db_user:
        row["error"] = "faltan DB_NAME/DB_USER (o DB_DATABASE/DB_USERNAME) en .env.crm"
        return

    clients_q = "SELECT COUNT(*) FROM clients;"
    clients_raw = _mysql_exec(mysql_container, db_user, db_pass, db_name, clients_q)
    row["clients_count"] = _parse_int(clients_raw)

    audit_q = (
        "SELECT MAX(created_at) "
        "FROM core_audit_log "
        "WHERE actor_type='staff';"
    )
    active_sessions_q = "SELECT MAX(last_activity_at) FROM active_sessions;"
    ops_q = (
        "SELECT MAX(ts) FROM ("
        " SELECT MAX(created_at) AS ts FROM clients"
        " UNION ALL SELECT MAX(created_at) AS ts FROM prospects"
        " UNION ALL SELECT MAX(created_at) AS ts FROM tasks"
        " UNION ALL SELECT MAX(created_at) AS ts FROM core_notes"
        ") z;"
    )

    last_audit = _mysql_exec(mysql_container, db_user, db_pass, db_name, audit_q, allow_fail=True)
    last_session = _mysql_exec(mysql_container, db_user, db_pass, db_name, active_sessions_q, allow_fail=True)
    last_ops = _mysql_exec(mysql_container, db_user, db_pass, db_name, ops_q, allow_fail=True)
    chosen = _latest_ts(last_audit, last_session, last_ops)
    row["last_admin_activity"] = chosen
    if chosen:
        dt = _parse_dt_flexible(chosen)
        if dt is None:
            row["inactive_days"] = None
        else:
            row["inactive_days"] = max(0, int((now - dt).total_seconds() // 86400))


def _mysql_exec(
    container: str,
    user: str,
    password: str,
    database: str,
    query: str,
    allow_fail: bool = False,
) -> str:
    cli = _resolve_mysql_cli(container)
    cmd = [
        "docker",
        "exec",
        container,
        cli,
        "-N",
        "-B",
        f"-u{user}",
        f"-p{password}",
        database,
        "-e",
        query,
    ]
    res = subprocess.run(cmd, text=True, capture_output=True, check=False)
    if res.returncode != 0:
        if allow_fail:
            return ""
        detail = (res.stderr or res.stdout or "").strip()
        raise RuntimeError(detail or f"mysql exit {res.returncode}")
    return (res.stdout or "").strip()


_MYSQL_CLI_CACHE: dict[str, str] = {}
_MYSQL_CLI_CACHE_LOCK = threading.Lock()


def _resolve_mysql_cli(container: str) -> str:
    # El binario disponible (mysql/mariadb) no cambia en caliente dentro de
    # un contenedor ya arrancado; sin cachear, esto era otro subproceso mas
    # por cada una de las 4 consultas de actividad de cada tenant. Se
    # comprueba el cache dos veces (double-checked locking): la mayoria de
    # tenants comparten un unico contenedor MariaDB, y con el escaneo de
    # actividad ahora en paralelo, varios hilos pueden pedir el mismo
    # contenedor a la vez antes de que nadie lo haya resuelto todavia; el
    # lock evita que esa carrera dispare un subproceso por hilo. El proceso
    # del servidor se reinicia en cada despliegue (ver README), lo que ya
    # invalida este cache cuando cambia la imagen del contenedor.
    cached = _MYSQL_CLI_CACHE.get(container)
    if cached is not None:
        return cached
    with _MYSQL_CLI_CACHE_LOCK:
        cached = _MYSQL_CLI_CACHE.get(container)
        if cached is not None:
            return cached
        probe = subprocess.run(
            [
                "docker",
                "exec",
                container,
                "sh",
                "-lc",
                "command -v mysql >/dev/null 2>&1 && echo mysql || (command -v mariadb >/dev/null 2>&1 && echo mariadb || echo '')",
            ],
            text=True,
            capture_output=True,
            check=False,
        )
        cli = (probe.stdout or "").strip()
        if cli not in {"mysql", "mariadb"}:
            raise RuntimeError(f"no se encontro cliente mysql/mariadb dentro del contenedor {container}")
        _MYSQL_CLI_CACHE[container] = cli
        return cli


def _resolve_mysql_container(db_host: str) -> str:
    host = (db_host or "").strip()
    if host and host not in {"mariadb", "db", "mysql", "127.0.0.1", "localhost"}:
        return host
    return (
        _safe_env("CP_MARIADB_CONTAINER")
        or _safe_env("MARIADB_CONTAINER")
        or "nexgestion_mariadb"
    )


def _safe_env(key: str) -> str:
    import os

    return (os.environ.get(key, "") or "").strip()


def _parse_int(raw: str) -> int | None:
    val = (raw or "").strip()
    if not val:
        return None
    try:
        return int(val)
    except ValueError:
        return None


def _latest_ts(*timestamps: str) -> str | None:
    values = []
    for raw in timestamps:
        cleaned = _clean_ts(raw)
        if cleaned:
            values.append(cleaned)
    if not values:
        return None

    best = values[0]
    for current in values[1:]:
        dt_current = _parse_dt_flexible(current)
        dt_best = _parse_dt_flexible(best)
        if dt_current is None or dt_best is None:
            continue
        if dt_current > dt_best:
            best = current
    return best


def _classify_activity(row: dict[str, Any]) -> None:
    inactive_days = row.get("inactive_days")
    clients_count = row.get("clients_count")
    if row.get("error"):
        row["activity_level"] = "unknown"
        row["delete_candidate"] = False
        row["delete_reason"] = "sin datos confiables"
        return

    if inactive_days is None:
        row["activity_level"] = "unknown"
        row["delete_candidate"] = False
        row["delete_reason"] = "sin huella de actividad temporal util"
        return

    if inactive_days <= 14:
        row["activity_level"] = "active"
        row["delete_candidate"] = False
        row["delete_reason"] = ""
        return

    if inactive_days <= 45:
        row["activity_level"] = "warm"
        row["delete_candidate"] = False
        row["delete_reason"] = ""
        return

    row["activity_level"] = "inactive"
    if (clients_count or 0) <= 3 and inactive_days >= 90:
        row["delete_candidate"] = True
        row["delete_reason"] = f"{inactive_days}d sin actividad admin y bajo volumen ({clients_count or 0} clientes)"
    elif inactive_days >= 120:
        row["delete_candidate"] = True
        row["delete_reason"] = f"{inactive_days}d sin actividad admin"
    else:
        row["delete_candidate"] = False
        row["delete_reason"] = f"{inactive_days}d sin actividad admin"


def _clean_ts(raw: str) -> str:
    val = (raw or "").strip()
    if val.upper() in {"", "NULL", "(NULL)", "NONE"}:
        return ""
    return val


def _parse_dt_flexible(raw: str) -> datetime | None:
    value = _clean_ts(raw)
    if not value:
        return None
    formats = [
        "%Y-%m-%d %H:%M:%S",
        "%Y-%m-%d %H:%M:%S.%f",
        "%Y-%m-%dT%H:%M:%S",
        "%Y-%m-%dT%H:%M:%S.%f",
    ]
    for fmt in formats:
        try:
            return datetime.strptime(value, fmt).replace(tzinfo=timezone.utc)
        except ValueError:
            continue
    return None
