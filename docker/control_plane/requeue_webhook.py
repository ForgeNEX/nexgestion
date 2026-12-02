from __future__ import annotations

import argparse

from app import requeue_failed_stripe_webhook_event


def main() -> int:
    parser = argparse.ArgumentParser(description="Reencola un evento Stripe fallido de forma controlada.")
    parser.add_argument("--event-id", required=True, help="stripe_event_id en estado failed")
    args = parser.parse_args()
    ok, detail = requeue_failed_stripe_webhook_event(args.event_id)
    print(detail)
    return 0 if ok else 1


if __name__ == "__main__":
    raise SystemExit(main())
