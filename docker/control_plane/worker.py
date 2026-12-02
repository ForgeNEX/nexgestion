from __future__ import annotations

import signal
import threading

from app import background_job_worker_loop


def main() -> int:
    stop_event = threading.Event()

    def request_shutdown(_signum: int, _frame: object) -> None:
        stop_event.set()

    signal.signal(signal.SIGTERM, request_shutdown)
    signal.signal(signal.SIGINT, request_shutdown)
    background_job_worker_loop(stop_event)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
