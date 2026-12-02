from __future__ import annotations

from ..context import StackContext
from .control import control_refresh
from .infra import infra_up
from .labs import deploy_labs
from .store import refresh_store


def _run_steps(steps: list[tuple[str, callable]]) -> int:
    steps = [
        *steps,
    ]
    for _name, runner in steps:
        code = runner()
        if code != 0:
            return code
    return 0


def global_services_update(context: StackContext) -> int:
    return _run_steps(
        [
            ("control", lambda: control_refresh(context, skip_infra=True)),
            ("labs", lambda: deploy_labs(context, pull=True, force_recreate=True, skip_infra=True, skip_edge=False)),
            ("store", lambda: refresh_store(context, build=False, skip_infra=True, skip_edge=False)),
        ]
    )


def global_update(context: StackContext) -> int:
    return _run_steps(
        [
            ("infra", lambda: infra_up(context, pull=True, recreate=True)),
            ("control", lambda: control_refresh(context, skip_infra=True)),
            ("labs", lambda: deploy_labs(context, pull=True, force_recreate=True, skip_infra=True, skip_edge=False)),
            ("store", lambda: refresh_store(context, build=False, skip_infra=True, skip_edge=False)),
        ]
    )
