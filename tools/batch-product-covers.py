#!/usr/bin/env python3
"""Generate ivory product covers with bounded WordPress worker concurrency."""

import argparse
from collections import Counter
from concurrent.futures import ThreadPoolExecutor, as_completed
from datetime import datetime, timezone
import json
from pathlib import Path
import subprocess
import time


class WordPressRestarting(RuntimeError):
    """The WordPress container changed while an operation was running."""


def wordpress(command, script, action, *args):
    for delay in (0, 5, 15, 30, 45):
        if delay:
            time.sleep(delay)
        completed = subprocess.run(
            [*command, action, *(str(arg) for arg in args)],
            capture_output=True,
            text=True,
            input=script,
            timeout=250,
            check=False,
        )
        if completed.returncode:
            detail = completed.stderr.strip().splitlines() or ["wordpress_command_failed"]
            if completed.returncode in (137, 143) or any(
                message in detail[-1]
                for message in ("is not running", "No such container", "is restarting")
            ):
                raise WordPressRestarting("wordpress_container_restarting")
            raise RuntimeError(detail[-1][:250])
        result = json.loads(completed.stdout.strip().splitlines()[-1])
        if result.get("status") != "busy":
            return result
    return result


def process_product(command, script, product_id, publish, finding=None, repair_action="repair"):
    stage = "generate" if finding is None else repair_action
    try:
        details = [] if finding is None else [finding]
        result = wordpress(command, script, stage, product_id, *details)
        if result["status"] != "ready" or not publish:
            return result
        attachment = result["attachment"]
        stage = "review"
        result = wordpress(command, script, stage, product_id, attachment)
        if result["status"] != "matched":
            return result
        stage = "publish"
        return wordpress(command, script, stage, product_id, attachment)
    except WordPressRestarting:
        return {"product": product_id, "status": "interrupted", "stage": stage}
    except (RuntimeError, ValueError, IndexError, OSError, subprocess.TimeoutExpired) as error:
        detail = "command_timed_out" if isinstance(error, subprocess.TimeoutExpired) else str(error)
        return {"product": product_id, "status": "error", "stage": stage, "details": detail[:250]}


def log(row):
    print(json.dumps({"time": datetime.now(timezone.utc).isoformat(), **row}, ensure_ascii=False), flush=True)


def completed_products(log_path, publish):
    if not log_path or not log_path.exists():
        return set()
    terminal = {"published", "needs_review", "no_usable_source", "source_incomplete", "no_matte_needed", "no_flat_photo"}
    if not publish:
        terminal.add("ready")
    finished = set()
    with log_path.open(encoding="utf-8") as history:
        for line in history:
            row = json.loads(line)
            if "product" in row and row["status"] in terminal:
                finished.add(row["product"])
    return finished


def repair_findings(log_paths, action="repair"):
    latest = {}
    feedback = {}
    for path in log_paths:
        with path.open(encoding="utf-8") as history:
            for line in history:
                row = json.loads(line)
                product = row.get("product")
                if product and row["time"] > latest.get(product, {}).get("time", ""):
                    latest[product] = row
                if product and row["status"] == "needs_review" and row.get("details"):
                    if row["time"] > feedback.get(product, {}).get("time", ""):
                        feedback[product] = row
    statuses = {"needs_review"}
    if action in {"recover", "matte", "reframe"}:
        statuses.add("source_incomplete")
    if action == "reframe":
        statuses.add("no_matte_needed")
    return {
        product: feedback.get(product, {}).get("details", "")
        for product, row in latest.items()
        if row["status"] in statuses
    }


def unit_running(unit):
    status = subprocess.run(
        ["systemctl", "show", unit, "--property=ActiveState", "--value"],
        capture_output=True,
        text=True,
        timeout=10,
        check=True,
    )
    return status.stdout.strip() in {"active", "activating", "reloading"}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--workers", type=int, default=4, choices=range(1, 9))
    parser.add_argument("--after", type=int, default=0, help="Start after this product ID.")
    parser.add_argument("--limit", type=int, help="Maximum number of products this run.")
    parser.add_argument("--publish", action="store_true", help="Publish covers that pass the product match.")
    parser.add_argument("--script", type=Path, help="Send the PHP command file through stdin to the WordPress runtime.")
    parser.add_argument("--resume", type=Path, help="Skip terminal results recorded in this JSONL log.")
    parser.add_argument("--repair-from", type=Path, action="append", default=[], help="Retry products flagged for visual review in these logs.")
    recovery = parser.add_mutually_exclusive_group()
    recovery.add_argument("--gallery-recovery", dest="action", action="store_const", const="recover", help="Use complementary gallery views for rejected and incomplete products in the input logs.")
    recovery.add_argument("--matte-recovery", dest="action", action="store_const", const="matte", help="Flatten transparent cover backgrounds onto ivory and review the result.")
    recovery.add_argument("--flat-photo-recovery", dest="action", action="store_const", const="reframe", help="Place rectangular supplier rug photos directly on ivory and review them.")
    parser.set_defaults(action="repair")
    parser.add_argument("--follow-unit", help="Continue checking the repair logs until this systemd job ends.")
    parser.add_argument("wordpress", nargs=argparse.REMAINDER, help="WordPress command prefix after --.")
    args = parser.parse_args()
    command = args.wordpress[1:] if args.wordpress[:1] == ["--"] else args.wordpress
    if not command or args.after < 0 or (args.limit is not None and args.limit < 1):
        parser.error("Pass a WordPress command prefix and a positive limit if specified.")
    if (args.follow_unit or args.action != "repair") and not args.repair_from:
        parser.error("Recovery modes and unit following require --repair-from.")
    script = args.script.read_text(encoding="utf-8") if args.script else None
    finished = completed_products(args.resume, args.publish)
    findings = repair_findings(args.repair_from, args.action)

    cursor = args.after
    last_product = cursor
    counts = Counter()
    consecutive_errors = 0
    reason = "finished"
    with ThreadPoolExecutor(max_workers=args.workers) as pool:
        while args.limit is None or sum(counts.values()) < args.limit:
            remaining = 100 if args.limit is None else min(100, args.limit - sum(counts.values()))
            if args.repair_from:
                ids = sorted(product for product in findings if product > args.after and product not in finished)[:remaining]
                if not ids and args.follow_unit and unit_running(args.follow_unit):
                    time.sleep(45)
                    findings = repair_findings(args.repair_from, args.action)
                    continue
                if not ids and args.follow_unit:
                    findings = repair_findings(args.repair_from, args.action)
                    ids = sorted(product for product in findings if product > args.after and product not in finished)[:remaining]
            else:
                try:
                    ids = wordpress(command, script, "list", cursor, remaining)["products"]
                except WordPressRestarting:
                    reason = "wordpress_container_restarting"
                    break
            if not ids:
                break
            cursor = ids[-1]
            ids = [item for item in ids if item not in finished]
            futures = [
                pool.submit(process_product, command, script, item, args.publish, findings.get(item), args.action)
                for item in ids
            ]
            for future in as_completed(futures):
                if future.cancelled():
                    continue
                result = future.result()
                status = result["status"]
                counts[status] += 1
                consecutive_errors = consecutive_errors + 1 if status == "error" else 0
                last_product = max(last_product, result["product"])
                finished.add(result["product"])
                log(result)
                if reason == "finished":
                    if status == "interrupted":
                        reason = "wordpress_container_restarting"
                    elif consecutive_errors >= max(6, args.workers * 2):
                        reason = "repeated_errors"
                    if reason != "finished":
                        for pending in futures:
                            pending.cancel()
            if reason != "finished":
                break
    log({"status": reason, "last_product": last_product, "counts": dict(counts)})
    if reason == "wordpress_container_restarting":
        return 75
    return 0 if reason == "finished" else 1


if __name__ == "__main__":
    raise SystemExit(main())
