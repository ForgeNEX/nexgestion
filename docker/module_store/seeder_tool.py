import json
import os
import shutil
import time
import hashlib
import hmac
from pathlib import Path
from typing import List, Optional
from store_db import ensure_schema, load_catalog_state, load_categories_state, save_catalog_state, save_categories_state

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = Path(os.environ.get("STORE_DATA_PATH", str(BASE_DIR / "data"))).resolve()
PACKAGES_DIR = Path(os.environ.get("STORE_PACKAGES_DIR", str(DATA_DIR / "packages")))
PUBLIC_COVERS_DIR = Path(os.environ.get("STORE_PUBLIC_DIR", str(DATA_DIR / "public"))) / "covers"
SEEDER_DIR = BASE_DIR / "seeder"

STORE_SHARED_SECRET = os.environ.get("STORE_SHARED_SECRET", "")

def ensure_paths():
    PACKAGES_DIR.mkdir(parents=True, exist_ok=True)
    PUBLIC_COVERS_DIR.mkdir(parents=True, exist_ok=True)
    SEEDER_DIR.mkdir(parents=True, exist_ok=True)
    ensure_schema()

def sign_package_sha(sha256: str) -> str:
    if not STORE_SHARED_SECRET:
        return ""
    return hmac.new(STORE_SHARED_SECRET.encode("utf-8"), sha256.encode("utf-8"), hashlib.sha256).hexdigest()

def load_catalog() -> dict:
    data = load_catalog_state()
    categories = load_categories_state().get("categories", [])
    if "categories" not in data:
        data["categories"] = categories
    return data

def save_catalog(data: dict):
    ensure_paths()
    save_catalog_state({"modules": data.get("modules", [])})
    save_categories_state({"categories": data.get("categories", [])})

def export_to_seeder():
    """Exports DB into the seeder folder as physical files"""
    ensure_paths()
    catalog = load_catalog()
    modules = catalog.get("modules", [])
    
    print(f"Exportando {len(modules)} módulos a {SEEDER_DIR}...")
    
    for mod in modules:
        slug = str(mod.get("slug", "")).strip()
        if not slug: continue
        
        mod_dir = SEEDER_DIR / slug
        mod_dir.mkdir(parents=True, exist_ok=True)
        
        manifest_path = mod_dir / "manifest.json"
        manifest_path.write_text(json.dumps(mod, ensure_ascii=False, indent=2), encoding="utf-8")
        
        pkg_src = PACKAGES_DIR / slug
        pkg_dst = mod_dir / "packages"
        if pkg_src.exists() and pkg_src.is_dir():
            shutil.copytree(pkg_src, pkg_dst, dirs_exist_ok=True)
            
        print(f" [OK] Exportado: {slug}")
        
    print("¡Exportación completada con éxito! Ahora puedes hacer commit de la carpeta seeder.")

def get_files_by_ext(directory: Path, exts: List[str]) -> Optional[Path]:
    for ext in exts:
        for f in directory.rglob(f"*{ext}"):
            if f.is_file():
                return f
    return None

def import_from_seeder():
    """Imports modules from seeder folder into the active catalog DB"""
    ensure_paths()
    if not SEEDER_DIR.exists():
        print(f"No existe el directorio seeder: {SEEDER_DIR}")
        return
        
    catalog = load_catalog()
    # Vaciar DB de modulos para repoblar desde 0
    modules = []
    existing_slugs = {}
    
    categories = catalog.get("categories", [])
    if not isinstance(categories, list):
        categories = []
    existing_cats = {c.get("slug", "") for c in categories if isinstance(c, dict)}
    
    print(f"Importando módulos desde {SEEDER_DIR} a la base de datos (LIMPIEZA ACTIVADA)...")
    
    imported_count = 0
    for mod_dir in SEEDER_DIR.iterdir():
        if not mod_dir.is_dir():
            continue
            
        manifest_path = mod_dir / "manifest.json"
        if not manifest_path.exists():
            continue
            
        try:
            mod_data = json.loads(manifest_path.read_text(encoding="utf-8"))
            slug = str(mod_data.get("slug", "")).strip()
            if not slug:
                continue
                
            # AUTO-GENERATE MISSING DATA (ZIP & IMAGES)
            # 1. Image Cover Processing
            local_cover = get_files_by_ext(mod_dir, [".jpg", ".png", ".jpeg", ".webp"])
            if local_cover:
                # Si hay una imagen en la carpeta, la copiamos al directorio public y actualizamos JSON
                dest_cover_name = f"{slug}-cover{local_cover.suffix}"
                dest_cover_path = PUBLIC_COVERS_DIR / dest_cover_name
                shutil.copy2(local_cover, dest_cover_path)
                cover_url = f"/media/covers/{dest_cover_name}"
                mod_data["cover_image_url"] = cover_url
                mod_data["screenshots"] = [cover_url]
            
            # 2. Package ZIP Processing
            local_zip = get_files_by_ext(mod_dir, [".zip"])
            if local_zip:
                version = mod_data.get("version", "1.0.0")
                if "versions" not in mod_data or not isinstance(mod_data["versions"], list):
                    mod_data["versions"] = []
                
                # Calcular SHA256 y Firma
                sha256_hash = hashlib.sha256(local_zip.read_bytes()).hexdigest().lower()
                signature = sign_package_sha(sha256_hash)
                
                pkg_dst_dir = PACKAGES_DIR / slug
                pkg_dst_dir.mkdir(parents=True, exist_ok=True)
                dest_zip_name = f"{slug}-{version}.zip"
                dest_zip_path = pkg_dst_dir / dest_zip_name
                
                shutil.copy2(local_zip, dest_zip_path)
                
                package_path_str = f"{slug}/{dest_zip_name}"
                
                # Check if version exists, update it, else append
                v_found = False
                for v_entry in mod_data["versions"]:
                    if v_entry.get("version") == version:
                        v_entry["sha256"] = sha256_hash
                        v_entry["signature"] = signature
                        v_entry["package_path"] = package_path_str
                        v_found = True
                        break
                
                if not v_found:
                    mod_data["versions"].append({
                        "version": version,
                        "package_path": package_path_str,
                        "sha256": sha256_hash,
                        "signature": signature,
                        "published_at": int(time.time())
                    })
            
            # Insert or Update DB
            if slug in existing_slugs:
                existing_slugs[slug].update(mod_data)
                print(f" [OK] Actualizado: {slug}")
            else:
                modules.append(mod_data)
                existing_slugs[slug] = mod_data
                print(f" [OK] Insertado: {slug}")
                
            cat_slug = mod_data.get("category_slug")
            if cat_slug and cat_slug not in existing_cats:
                categories.append({
                    "slug": cat_slug,
                    "name": cat_slug.replace("-", " ").title()
                })
                existing_cats.add(cat_slug)
                print(f" [!] Creada nueva categoría: {cat_slug}")
                
            imported_count += 1
            
        except Exception as e:
            print(f" [ERROR] Falló al importar {mod_dir.name}: {e}")
            
    catalog["modules"] = modules
    catalog["categories"] = categories
    save_catalog(catalog)
    print(f"¡Importación completada! {imported_count} módulos procesados.")

if __name__ == "__main__":
    import sys
    action = sys.argv[1] if len(sys.argv) > 1 else ""
    if action == "export":
        export_to_seeder()
    elif action == "import":
        import_from_seeder()
    else:
        print("Uso: python seeder_tool.py [import|export]")
