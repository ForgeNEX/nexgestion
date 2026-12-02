from __future__ import annotations


def section(title: str) -> None:
    print(f"\n=== {title} ===")


def info(message: str) -> None:
    print(message)


def warn(message: str) -> None:
    print(f"[warn] {message}")


def error(message: str) -> None:
    print(f"[error] {message}")
