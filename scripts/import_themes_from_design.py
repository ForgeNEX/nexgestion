#!/usr/bin/env python3
"""
Convierte archivos design.md.*.txt con frontmatter YAML a JSON de tema.

Uso:
  python scripts/import_themes_from_design.py
  python scripts/import_themes_from_design.py --inputs PROMPTS/design.md.1.txt PROMPTS/design.md.2.txt
"""

from __future__ import annotations

import argparse
import json
import re
from pathlib import Path
from typing import Any


def slugify(value: str) -> str:
    slug = value.strip().lower()
    slug = re.sub(r"[^a-z0-9]+", "-", slug)
    return slug.strip("-")


def parse_scalar(raw: str) -> Any:
    value = raw.strip()
    if value.startswith('"') and value.endswith('"'):
        return value[1:-1]
    if value.startswith("'") and value.endswith("'"):
        return value[1:-1]
    if re.fullmatch(r"-?\d+", value):
        return int(value)
    if re.fullmatch(r"-?\d+\.\d+", value):
        return float(value)
    if value.lower() in ("true", "false"):
        return value.lower() == "true"
    return value


def parse_simple_yaml(frontmatter: str) -> dict[str, Any]:
    root: dict[str, Any] = {}
    stack: list[tuple[int, dict[str, Any]]] = [(-1, root)]

    for raw_line in frontmatter.splitlines():
        if not raw_line.strip():
            continue
        if raw_line.lstrip().startswith("#"):
            continue

        indent = len(raw_line) - len(raw_line.lstrip(" "))
        line = raw_line.strip()
        if ":" not in line:
            continue

        key, value = line.split(":", 1)
        key = key.strip()
        value = value.strip()

        while stack and indent <= stack[-1][0]:
            stack.pop()

        parent = stack[-1][1] if stack else root
        if value == "":
            obj: dict[str, Any] = {}
            parent[key] = obj
            stack.append((indent, obj))
        else:
            parent[key] = parse_scalar(value)

    return root


def normalize_keys(data: Any) -> Any:
    if isinstance(data, dict):
        out: dict[str, Any] = {}
        for key, value in data.items():
            normalized = str(key).replace("-", "_")
            out[normalized] = normalize_keys(value)
        return out
    if isinstance(data, list):
        return [normalize_keys(item) for item in data]
    return data


def extract_frontmatter(content: str) -> str:
    match = re.search(r"^---\s*\n(.*?)\n---\s*", content, flags=re.DOTALL | re.MULTILINE)
    if not match:
        raise ValueError("No se encontró frontmatter YAML delimitado por ---")
    return match.group(1)


def build_theme_payload(parsed: dict[str, Any]) -> dict[str, Any]:
    normalized = normalize_keys(parsed)
    name = str(normalized.get("name", "")).strip()
    if not name:
        color_tertiary = str(normalized.get("colors", {}).get("tertiary", "accent"))
        name = f"Tema {color_tertiary}"

    slug = slugify(name) or "theme"
    description = str(normalized.get("description", "")).strip()

    tokens_raw = {
        "colors": normalized.get("colors", {}),
        "typography": normalized.get("typography", {}),
        "rounded": normalized.get("rounded", {}),
        "spacing": normalized.get("spacing", {}),
        "components": normalized.get("components", {}),
    }
    tokens = to_canonical_tokens(tokens_raw)
    schema = detect_schema(tokens_raw)

    return {
        "slug": slug,
        "name": name,
        "description": description,
        "schema": schema,
        "tokens": tokens,
        "tokens_raw": tokens_raw,
    }


def detect_schema(tokens_raw: dict[str, Any]) -> str:
    colors = tokens_raw.get("colors", {}) if isinstance(tokens_raw.get("colors"), dict) else {}
    typography = tokens_raw.get("typography", {}) if isinstance(tokens_raw.get("typography"), dict) else {}

    if any(key in colors for key in ("canvas", "surface_card", "surface_soft")) or any(
        key in typography for key in ("display_xl", "display_lg", "label_uppercase", "body_md")
    ):
        return "design-v2"
    return "design-v1"


def pick_first(mapping: dict[str, Any], keys: list[str], fallback: Any) -> Any:
    for key in keys:
        value = mapping.get(key)
        if value not in (None, ""):
            return value
    return fallback


def canonical_colors(colors_raw: dict[str, Any]) -> dict[str, Any]:
    return {
        "primary": pick_first(colors_raw, ["primary", "ink", "on_dark", "body_strong"], "#17191C"),
        "secondary": pick_first(colors_raw, ["secondary", "muted", "body"], "#636870"),
        "tertiary": pick_first(colors_raw, ["tertiary", "m_blue_dark", "bmw_blue", "electric_blue"], "#FF6A00"),
        "neutral": pick_first(colors_raw, ["neutral", "surface_soft", "canvas", "surface_card"], "#F2F3F5"),
        "surface": pick_first(colors_raw, ["surface", "surface_card", "surface_elevated"], "#FFFFFF"),
        "on_primary": pick_first(colors_raw, ["on_primary", "on_dark", "primary"], "#FFFFFF"),
    }


def canonical_typography(typography_raw: dict[str, Any]) -> dict[str, Any]:
    display = pick_first(
        typography_raw,
        ["display", "display_lg", "display_md", "display_sm", "title_lg"],
        {"fontFamily": "Space Grotesk"},
    )
    h1 = pick_first(
        typography_raw,
        ["h1", "display_md", "display_sm", "title_lg", "title_md"],
        {"fontFamily": "Space Grotesk"},
    )
    body = pick_first(
        typography_raw,
        ["body", "body_md", "body_sm", "title_md"],
        {"fontFamily": "Inter"},
    )
    label = pick_first(
        typography_raw,
        ["label", "label_uppercase", "nav_link", "caption"],
        {"fontFamily": "IBM Plex Mono"},
    )
    return {
        "display": display if isinstance(display, dict) else {"fontFamily": str(display)},
        "h1": h1 if isinstance(h1, dict) else {"fontFamily": str(h1)},
        "body": body if isinstance(body, dict) else {"fontFamily": str(body)},
        "label": label if isinstance(label, dict) else {"fontFamily": str(label)},
    }


def canonical_rounded(rounded_raw: dict[str, Any]) -> dict[str, Any]:
    return {
        "sm": pick_first(rounded_raw, ["sm", "xs", "none"], "3px"),
        "md": pick_first(rounded_raw, ["md", "sm", "xs"], "6px"),
        "lg": pick_first(rounded_raw, ["lg", "md", "sm", "full"], "10px"),
    }


def canonical_spacing(spacing_raw: dict[str, Any]) -> dict[str, Any]:
    return {
        "sm": pick_first(spacing_raw, ["sm", "xs", "xxs"], "8px"),
        "md": pick_first(spacing_raw, ["md", "sm", "xs"], "16px"),
        "lg": pick_first(spacing_raw, ["lg", "xl", "md"], "32px"),
    }


def to_canonical_tokens(tokens_raw: dict[str, Any]) -> dict[str, Any]:
    colors_raw = tokens_raw.get("colors", {}) if isinstance(tokens_raw.get("colors"), dict) else {}
    typography_raw = tokens_raw.get("typography", {}) if isinstance(tokens_raw.get("typography"), dict) else {}
    rounded_raw = tokens_raw.get("rounded", {}) if isinstance(tokens_raw.get("rounded"), dict) else {}
    spacing_raw = tokens_raw.get("spacing", {}) if isinstance(tokens_raw.get("spacing"), dict) else {}
    components_raw = tokens_raw.get("components", {}) if isinstance(tokens_raw.get("components"), dict) else {}

    return {
        "colors": canonical_colors(colors_raw),
        "typography": canonical_typography(typography_raw),
        "rounded": canonical_rounded(rounded_raw),
        "spacing": canonical_spacing(spacing_raw),
        "components": components_raw,
    }


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument(
        "--inputs",
        nargs="*",
        default=["PROMPTS/design.md.1.txt", "PROMPTS/design.md.2.txt", "PROMPTS/design.md.3.txt"],
    )
    parser.add_argument("--out-dir", default="themes")
    args = parser.parse_args()

    root = Path(__file__).resolve().parents[1]
    out_dir = root / args.out_dir
    out_dir.mkdir(parents=True, exist_ok=True)

    converted = 0
    for relative in args.inputs:
        source = root / relative
        if not source.exists():
            print(f"[WARN] No existe: {source}")
            continue

        content = source.read_text(encoding="utf-8")
        parsed = parse_simple_yaml(extract_frontmatter(content))
        payload = build_theme_payload(parsed)

        target = out_dir / f"{payload['slug']}.json"
        target.write_text(json.dumps(payload, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
        print(f"[OK] {source.name} -> {target.name}")
        converted += 1

    print(f"Temas convertidos: {converted}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
