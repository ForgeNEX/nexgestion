from __future__ import annotations

from dataclasses import dataclass
from pathlib import Path

from .context import StackContext
from .env import parse_env_file


@dataclass(frozen=True)
class ConfigLayer:
    name: str
    path: Path
    values: dict[str, str]


@dataclass(frozen=True)
class ResolvedConfig:
    scope: str
    values: dict[str, str]
    layers: tuple[ConfigLayer, ...]
    sources: dict[str, str]

    def get(self, key: str, default: str = "") -> str:
        return self.values.get(key, default)

    def require(self, *keys: str) -> list[str]:
        missing: list[str] = []
        for key in keys:
            if self.values.get(key, "").strip() == "":
                missing.append(key)
        return missing


def _load_layer(name: str, path: Path) -> ConfigLayer | None:
    values = parse_env_file(path)
    if not values:
        return None
    return ConfigLayer(name=name, path=path, values=values)


def _merge_layers(scope: str, layers: list[ConfigLayer]) -> ResolvedConfig:
    merged: dict[str, str] = {}
    sources: dict[str, str] = {}
    for layer in layers:
        for key, value in layer.values.items():
            if value.strip() == "" and key in merged:
                continue
            merged[key] = value
            sources[key] = layer.name
    return ResolvedConfig(scope=scope, values=merged, layers=tuple(layers), sources=sources)


def resolve_tools_config(context: StackContext) -> ResolvedConfig:
    layers: list[ConfigLayer] = []
    tools_example = _load_layer("tools.example", context.stack_root / ".env.tools.example")
    if tools_example:
        layers.append(tools_example)
    tools = _load_layer("tools", context.stack_root / ".env.tools")
    if tools:
        layers.append(tools)
    return _merge_layers("tools", layers)


def resolve_infra_config(context: StackContext) -> ResolvedConfig:
    layers: list[ConfigLayer] = []
    infra_example = _load_layer("infra.example", context.infra_dir / ".env.example")
    if infra_example:
        layers.append(infra_example)
    infra = _load_layer("infra", context.infra_dir / ".env")
    if infra:
        layers.append(infra)
    tools_example = _load_layer("tools.example", context.stack_root / ".env.tools.example")
    if tools_example:
        layers.append(tools_example)
    tools = _load_layer("tools", context.stack_root / ".env.tools")
    if tools:
        layers.append(tools)
    return _merge_layers("infra", layers)


def resolve_service_config(context: StackContext, service_name: str) -> ResolvedConfig:
    service_dir = context.stack_root / service_name
    layers: list[ConfigLayer] = []
    infra_example = _load_layer("infra.example", context.infra_dir / ".env.example")
    if infra_example:
        layers.append(infra_example)
    infra = _load_layer("infra", context.infra_dir / ".env")
    if infra:
        layers.append(infra)
    tools_example = _load_layer("tools.example", context.stack_root / ".env.tools.example")
    if tools_example:
        layers.append(tools_example)
    tools = _load_layer("tools", context.stack_root / ".env.tools")
    if tools:
        layers.append(tools)
    service_example = _load_layer(f"{service_name}.example", service_dir / ".env.example")
    if service_example:
        layers.append(service_example)
    service = _load_layer(service_name, service_dir / ".env")
    if service:
        layers.append(service)
    return _merge_layers(service_name, layers)


def resolve_tenant_template_config(context: StackContext) -> ResolvedConfig:
    layers: list[ConfigLayer] = []
    infra_example = _load_layer("infra.example", context.infra_dir / ".env.example")
    if infra_example:
        layers.append(infra_example)
    infra = _load_layer("infra", context.infra_dir / ".env")
    if infra:
        layers.append(infra)
    tenant_template_example = _load_layer("tenant-template.example", context.tenant_template_dir / ".env.crm.example")
    if tenant_template_example:
        layers.append(tenant_template_example)
    tenant_template = _load_layer("tenant-template", context.tenant_template_dir / ".env.crm")
    if tenant_template:
        layers.append(tenant_template)
    tenant_override = _load_layer("tenant-override", context.tenant_template_dir / ".env.override")
    if tenant_override:
        layers.append(tenant_override)
    return _merge_layers("tenant-template", layers)
