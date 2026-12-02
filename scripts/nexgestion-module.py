#!/usr/bin/env python3
"""Build and attest a portable NEXGestion module ZIP through its tenant MCP."""
import argparse, hashlib, json, os, sys, urllib.request, zipfile
from pathlib import Path

FORMAT = "nexgestion-module-package/v1"
ATTESTATION = ".nexgestion-package.json"
EXCLUDED = {".git", "__pycache__", ATTESTATION}
DEVKIT_FORMAT = "nexgestion-module-devkit/v1"

def canonical(package):
    files = sorted(package["files"], key=lambda item: item["path"])
    payload = {"format": FORMAT, "slug": package["slug"], "version": package["version"], "files": files}
    raw = json.dumps(payload, ensure_ascii=False, separators=(",", ":")).encode()
    payload["package_sha256"] = hashlib.sha256(raw).hexdigest()
    return payload

def module_files(directory):
    if not directory.is_dir() or directory.is_symlink():
        raise ValueError("directory debe ser un directorio de módulo real")
    if not (directory / "manifest.json").is_file():
        raise ValueError("directory debe contener manifest.json")
    manifest = json.loads((directory / "manifest.json").read_text())
    if not isinstance(manifest.get("slug"), str) or not isinstance(manifest.get("version"), str):
        raise ValueError("manifest.json debe declarar slug y version")
    files, content = [], {}
    for path in sorted(directory.rglob("*")):
        relative = path.relative_to(directory)
        if path.is_symlink():
            raise ValueError(f"no se admiten enlaces simbólicos: {relative.as_posix()}")
        if not path.is_file() or any(part in EXCLUDED for part in relative.parts):
            continue
        relative = relative.as_posix()
        data = path.read_bytes()
        files.append({"path": relative, "sha256": hashlib.sha256(data).hexdigest(), "bytes": len(data)})
        content[relative] = data
    return canonical({"slug": manifest["slug"], "version": manifest["version"], "files": files}), content

def pack(args):
    directory = Path(args.directory).resolve()
    output = Path(args.output).resolve()
    try:
        output.relative_to(directory)
    except ValueError:
        pass
    else:
        raise ValueError("el ZIP de salida debe quedar fuera del directorio del módulo")
    package, content = module_files(directory)
    root = package["slug"]
    with zipfile.ZipFile(output, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
        for relative, data in content.items():
            info = zipfile.ZipInfo(f"{root}/{relative}", date_time=(1980, 1, 1, 0, 0, 0))
            info.external_attr = 0o100644 << 16
            archive.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED)
    print(json.dumps(package, ensure_ascii=False))

def package_from_zip(path):
    with zipfile.ZipFile(path) as archive:
        names = [name for name in archive.namelist() if not name.endswith("/")]
        if not names or len(names) != len(set(names)):
            raise ValueError("el ZIP no puede estar vacío ni contener entradas duplicadas")
        if any(name.startswith("/") or "\\" in name or "/../" in f"/{name}" or "/./" in f"/{name}" or "/" not in name for name in names):
            raise ValueError("el ZIP contiene rutas no permitidas")
        roots = {name.split("/", 1)[0] for name in names}
        if len(roots) != 1: raise ValueError("el ZIP debe tener una sola raíz")
        root = roots.pop()
        manifest = json.loads(archive.read(f"{root}/manifest.json"))
        files = []
        for name in names:
            relative = name.split("/", 1)[1]
            if relative == ATTESTATION: continue
            data = archive.read(name)
            files.append({"path": relative, "sha256": hashlib.sha256(data).hexdigest(), "bytes": len(data)})
    package = canonical({"slug": manifest["slug"], "version": manifest["version"], "files": files})
    if root != package["slug"]:
        raise ValueError("la raíz del ZIP no coincide con el slug del manifest")
    return root, package

def inspect(args):
    root, package = package_from_zip(Path(args.zip))
    with zipfile.ZipFile(args.zip) as archive:
        raw = archive.read(f"{root}/{ATTESTATION}") if f"{root}/{ATTESTATION}" in archive.namelist() else None
    attestation = json.loads(raw) if raw is not None else None
    print(json.dumps({"package": package, "attestation": attestation}, ensure_ascii=False))

def load_snapshot(path):
    snapshot = json.loads(Path(path).read_text())
    if not isinstance(snapshot, dict) or snapshot.get("format") != DEVKIT_FORMAT:
        raise ValueError("snapshot devkit no válido o de formato incompatible")
    if not isinstance(snapshot.get("contract_fingerprint"), str) or len(snapshot["contract_fingerprint"]) != 64:
        raise ValueError("snapshot sin contract_fingerprint válido")
    if not isinstance(snapshot.get("package_policy"), dict) or not isinstance(snapshot.get("module_spec"), dict):
        raise ValueError("snapshot sin política de paquete o ModuleSpec")
    return snapshot

def validate(args):
    snapshot = load_snapshot(args.snapshot)
    directory = Path(args.directory).resolve()
    package, _ = module_files(directory)
    issues = []
    manifest = json.loads((directory / "manifest.json").read_text())
    if manifest.get("slug") != package["slug"] or manifest.get("version") != package["version"]:
        issues.append("manifest no coincide con el índice canónico")
    if args.module_spec:
        spec = json.loads(Path(args.module_spec).read_text())
        definition = snapshot["module_spec"].get("definition", {})
        profiles = definition.get("properties", {}).get("profile", {}).get("enum", [])
        versions = definition.get("properties", {}).get("version", {}).get("enum", [])
        if spec.get("version") not in versions or spec.get("profile") not in profiles:
            issues.append("ModuleSpec no es compatible con el snapshot")
        if spec.get("profile") == "staff_crud":
            entity = spec.get("entity")
            if not isinstance(entity, dict) or not entity.get("singular") or not entity.get("plural") or not isinstance(entity.get("fields"), list) or not entity["fields"]:
                issues.append("ModuleSpec staff_crud requiere entity con singular, plural y fields")
    payload = {"valid": not issues, "contract_fingerprint": snapshot["contract_fingerprint"], "package": package, "issues": issues}
    print(json.dumps(payload, ensure_ascii=False))
    if issues: raise ValueError("validación local falló")

def smoke(args):
    validate(argparse.Namespace(directory=args.directory, snapshot=args.snapshot, module_spec=args.module_spec))
    pack(argparse.Namespace(directory=args.directory, output=args.output))
    inspect(argparse.Namespace(zip=args.output))

def mcp_call(endpoint, token, method, params):
    payload = {"jsonrpc":"2.0", "id":"nexgestion-devkit", "method":method, "params":params}
    request = urllib.request.Request(endpoint, data=json.dumps(payload).encode(), headers={"Authorization":f"Bearer {token}", "Content-Type":"application/json", "Accept":"application/json, text/event-stream", "MCP-Protocol-Version":"2025-06-18"})
    with urllib.request.urlopen(request, timeout=30) as response: result = json.load(response)
    if isinstance(result.get("error"), dict): raise ValueError(str(result["error"].get("message", "MCP rechazó la petición")))
    content = result.get("result", {}).get("content", [{}])[0].get("text", "")
    if result.get("result", {}).get("isError"): raise ValueError(str(content or "MCP rechazó la petición"))
    try: return json.loads(content)
    except json.JSONDecodeError as error: raise ValueError("MCP devolvió JSON inválido") from error

def compatibility(args):
    snapshot = load_snapshot(args.snapshot)
    token = args.token or os.environ.get("MCP_TOKEN", "")
    if not token: raise ValueError("indica --token o MCP_TOKEN")
    context = mcp_call(args.endpoint, token, "tools/call", {"name":"get_platform_context", "arguments":{}}).get("platform_context", {})
    policy = mcp_call(args.endpoint, token, "tools/call", {"name":"get_package_policy", "arguments":{}}).get("policy", {})
    current = context.get("contract_fingerprint", "")
    expected_policy = snapshot["package_policy"]
    expected_crm = snapshot.get("target", {}).get("crm", {}).get("version")
    current_crm = context.get("crm", {}).get("version")
    compatible = current == snapshot["contract_fingerprint"] and current_crm == expected_crm and all(policy.get(key) == expected_policy.get(key) for key in ("format", "key_id", "policy_version"))
    print(json.dumps({"compatible": compatible, "snapshot_fingerprint": snapshot["contract_fingerprint"], "current_fingerprint": current, "snapshot_crm_version": expected_crm, "current_crm_version": current_crm, "refresh_required": not compatible}, ensure_ascii=False))
    if not compatible: raise ValueError("el snapshot o la política de paquete han caducado; descárgalo de nuevo")

def attest(args):
    root, package = package_from_zip(args.zip)
    token = args.token or os.environ.get("MCP_TOKEN", "")
    if not token: raise ValueError("indica --token o MCP_TOKEN")
    attestation = mcp_call(args.endpoint, token, "tools/call", {"name":"attest_module_package", "arguments":{"package":package}}).get("attestation")
    if not isinstance(attestation, dict): raise ValueError("el MCP no devolvió una atestación válida")
    with zipfile.ZipFile(args.zip, "a", compression=zipfile.ZIP_DEFLATED) as archive:
        if f"{root}/{ATTESTATION}" in archive.namelist(): raise ValueError("el ZIP ya contiene una atestación")
        archive.writestr(f"{root}/{ATTESTATION}", json.dumps(attestation, separators=(",", ":")))
    print(json.dumps(attestation, ensure_ascii=False))

parser = argparse.ArgumentParser()
sub = parser.add_subparsers(required=True)
p = sub.add_parser("pack"); p.add_argument("directory"); p.add_argument("output"); p.set_defaults(run=pack)
a = sub.add_parser("attest"); a.add_argument("zip"); a.add_argument("--endpoint", required=True); a.add_argument("--token"); a.set_defaults(run=attest)
i = sub.add_parser("inspect"); i.add_argument("zip"); i.set_defaults(run=inspect)
v = sub.add_parser("validate"); v.add_argument("directory"); v.add_argument("--snapshot", required=True); v.add_argument("--module-spec"); v.set_defaults(run=validate)
s = sub.add_parser("smoke"); s.add_argument("directory"); s.add_argument("output"); s.add_argument("--snapshot", required=True); s.add_argument("--module-spec"); s.set_defaults(run=smoke)
c = sub.add_parser("compatibility"); c.add_argument("snapshot"); c.add_argument("--endpoint", required=True); c.add_argument("--token"); c.set_defaults(run=compatibility)
try: args = parser.parse_args(); args.run(args)
except Exception as error: print(f"nexgestion-module: {error}", file=sys.stderr); sys.exit(1)
