#!/usr/bin/env python3
"""Benchmark LightFM recommender training across growing data sizes.

For each scenario (products, customers, behaviors) we:
  1. Reseed the DB via `php artisan app:seed-realistic-store --fresh --lean --quiet-bench`.
  2. Trigger a full retrain on the recommendations service.
  3. Capture per-phase timings (fetch / build / fit / save) + peak memory.
  4. Repeat N times and record the median row.

Stops automatically when a scenario exceeds --max-seconds or the API errors.

Prereqs:
  - Docker stack up (`docker compose ps` shows app, nginx, recommendations, mysql).
  - Recs service env TRAINING_MAX_INTERACTIONS bumped high enough for the largest
    scenario (e.g. 10_000_000). Bump in docker-compose / .env then
    `docker compose up -d --no-deps recommendations`.

Output: docs/benchmarks/recs_results.csv
"""

from __future__ import annotations

import argparse
import csv
import json
import os
import statistics
import subprocess
import sys
import time
from dataclasses import dataclass, field
from pathlib import Path

import httpx

ROOT = Path(__file__).resolve().parent.parent
DEFAULT_CSV = ROOT / "docs" / "benchmarks" / "recs_results.csv"

# Scenarios — gentle ramp; stops automatically on timeout/OOM.
DEFAULT_SCENARIOS: list[tuple[str, int, int, int]] = [
    # (label, products, customers, behaviors)
    ("S1", 500, 100, 5_000),
    ("S2", 1_000, 500, 20_000),
    ("S3", 2_000, 2_000, 100_000),
    ("S4", 5_000, 5_000, 250_000),
    ("S5", 10_000, 10_000, 500_000),
    ("S6", 20_000, 25_000, 1_000_000),
    ("S7", 50_000, 50_000, 2_000_000),
    ("S8", 100_000, 100_000, 5_000_000),
]

# Columns we want in the CSV.  Phase fields come back from the trainer.
CSV_FIELDS = [
    "scenario", "run", "ts",
    "products_seeded", "customers_seeded", "behaviors_seeded",
    "seed_seconds",
    "n_users", "n_items", "n_interactions", "n_categories",
    "duration_seconds",
    "fetch_interactions_ms", "fetch_products_ms",
    "build_ms", "fit_ms", "popular_ms", "save_ms",
    "tracemalloc_peak_mb", "process_peak_rss_mb",
]


@dataclass
class RunResult:
    scenario: str
    run: int
    seed_seconds: float
    train_payload: dict = field(default_factory=dict)


def run_seeder(products: int, customers: int, behaviors: int) -> float:
    """Reseed the DB inside the `app` container. Returns wall-clock seconds."""
    cmd = [
        "docker", "compose", "exec", "-T", "app",
        "php", "artisan", "app:seed-realistic-store",
        "--fresh", "--lean", "--quiet-bench",
        f"--products={products}",
        f"--customers={customers}",
        f"--behaviors={behaviors}",
    ]
    print(f"  $ {' '.join(cmd)}", flush=True)
    t0 = time.time()
    proc = subprocess.run(cmd, cwd=ROOT, capture_output=True, text=True)
    elapsed = round(time.time() - t0, 2)
    if proc.returncode != 0:
        sys.stderr.write(proc.stdout)
        sys.stderr.write(proc.stderr)
        raise RuntimeError(f"Seeder failed (rc={proc.returncode}) after {elapsed}s")
    print(f"  seeded in {elapsed}s", flush=True)
    return elapsed


def trigger_train(recs_url: str, timeout_s: float) -> dict:
    """POST /train. Returns the parsed JSON payload (includes per-phase timings)."""
    r = httpx.post(f"{recs_url}/train", timeout=timeout_s)
    r.raise_for_status()
    return r.json()


def median_row(rows: list[dict]) -> dict:
    """Pick the median row by duration_seconds (so we keep one real run, not a synthetic average)."""
    rows_sorted = sorted(rows, key=lambda r: r["duration_seconds"])
    return rows_sorted[len(rows_sorted) // 2]


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--laravel", default=os.getenv("LARAVEL_URL", "http://127.0.0.1:8000"))
    ap.add_argument("--recs", default=os.getenv("RECS_URL", "http://127.0.0.1:8001"))
    ap.add_argument("--runs", type=int, default=3, help="Repetitions per scenario (median wins)")
    ap.add_argument("--max-seconds", type=float, default=300.0,
                    help="Abort once a scenario's median exceeds this")
    ap.add_argument("--out", default=str(DEFAULT_CSV))
    ap.add_argument("--scenarios", help="Comma-separated subset, e.g. S1,S2,S3")
    args = ap.parse_args()

    # Pre-flight
    try:
        h = httpx.get(f"{args.recs}/health", timeout=5.0)
        h.raise_for_status()
    except Exception as e:
        sys.stderr.write(
            f"Recs service unreachable at {args.recs}: {e}\n"
            "Bring up the Docker stack first:\n"
            "  docker compose up -d recommendations app nginx mysql redis\n"
        )
        return 2

    scenarios = DEFAULT_SCENARIOS
    if args.scenarios:
        wanted = set(s.strip() for s in args.scenarios.split(","))
        scenarios = [s for s in scenarios if s[0] in wanted]

    out_path = Path(args.out)
    out_path.parent.mkdir(parents=True, exist_ok=True)
    new_file = not out_path.exists()
    f = open(out_path, "a", newline="")
    writer = csv.DictWriter(f, fieldnames=CSV_FIELDS)
    if new_file:
        writer.writeheader()
        f.flush()

    print(f"Writing results to {out_path}")
    print(f"Scenarios: {[s[0] for s in scenarios]}  runs={args.runs}  abort>{args.max_seconds}s")

    aborted = False
    for label, p, c, b in scenarios:
        if aborted:
            break
        print(f"\n=== {label}: {p} products / {c} customers / {b} behaviors ===")
        try:
            seed_seconds = run_seeder(p, c, b)
        except Exception as e:
            sys.stderr.write(f"  Seeder failed: {e}\n")
            aborted = True
            break

        rows: list[dict] = []
        for run_idx in range(1, args.runs + 1):
            print(f"  -- run {run_idx}/{args.runs}", flush=True)
            try:
                payload = trigger_train(args.recs, timeout_s=max(args.max_seconds * 1.5, 60))
            except httpx.HTTPError as e:
                sys.stderr.write(f"  train failed: {e}\n")
                aborted = True
                break

            row = {
                "scenario": label,
                "run": run_idx,
                "ts": int(time.time()),
                "products_seeded": p,
                "customers_seeded": c,
                "behaviors_seeded": b,
                "seed_seconds": seed_seconds,
            }
            for k in CSV_FIELDS:
                if k in row:
                    continue
                row[k] = payload.get(k)
            writer.writerow(row)
            f.flush()
            rows.append(row)
            print(
                f"     duration={row['duration_seconds']}s  "
                f"fit={row.get('fit_ms')}ms  fetch={row.get('fetch_interactions_ms')}ms  "
                f"rss={row.get('process_peak_rss_mb')}MB  "
                f"nnz={row.get('n_interactions')}",
                flush=True,
            )

            if row["duration_seconds"] > args.max_seconds:
                print(f"  duration > {args.max_seconds}s — stopping after this scenario", flush=True)
                aborted = True
                break

        if rows:
            med = median_row(rows)
            print(
                f"  median: {med['duration_seconds']}s  "
                f"(nnz={med.get('n_interactions')}, rss={med.get('process_peak_rss_mb')}MB)"
            )

    f.close()
    print(f"\nDone. Results in {out_path}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
