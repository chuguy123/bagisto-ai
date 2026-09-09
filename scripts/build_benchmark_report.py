#!/usr/bin/env python3
"""Refresh the results table and charts in docs/BENCHMARK_RECS.md.

The doc carries hand-written analysis around the generated parts, so only the
region between the TABLE_BEGIN/TABLE_END markers is replaced. Without those
markers in the file we refuse to write rather than clobber the prose — pass
--force to emit a fresh skeleton instead.

For each scenario picks the median run by duration_seconds and emits:
  - A summary markdown table.
  - Three charts (PNG) if matplotlib is importable:
      1. duration_seconds vs n_interactions (log-log, full retrain).
      2. Phase breakdown stacked bars per scenario.
      3. Memory (peak RSS) vs n_interactions.
"""

from __future__ import annotations

import argparse
import csv
import statistics
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
CSV_PATH = ROOT / "docs" / "benchmarks" / "recs_results.csv"
MD_PATH = ROOT / "docs" / "BENCHMARK_RECS.md"
IMG_DIR = ROOT / "docs" / "benchmarks"

TABLE_BEGIN = "<!-- BENCHMARK:TABLE — сгенерировано scripts/build_benchmark_report.py, не править руками -->"
TABLE_END = "<!-- /BENCHMARK:TABLE -->"


def median_by_scenario(rows: list[dict]) -> list[dict]:
    by_scen: dict[str, list[dict]] = {}
    for r in rows:
        by_scen.setdefault(r["scenario"], []).append(r)
    out = []
    for scen, group in by_scen.items():
        group.sort(key=lambda r: float(r["duration_seconds"]))
        out.append(group[len(group) // 2])
    # Sort by scenario name (S1, S2, ...)
    out.sort(key=lambda r: r["scenario"])
    return out


def _f(row: dict, key: str, default: float | None = 0.0) -> float:
    v = row.get(key)
    if v in (None, "", "None"):
        return float(default) if default is not None else 0.0
    return float(v)


def _i(row: dict, key: str) -> int:
    v = row.get(key)
    if v in (None, "", "None"):
        return 0
    return int(float(v))


def make_charts(meds: list[dict]) -> list[str]:
    """Return list of image paths (relative to docs/) for inclusion in MD."""
    try:
        import matplotlib

        matplotlib.use("Agg")
        import matplotlib.pyplot as plt
    except Exception as e:
        print(f"matplotlib unavailable ({e}) — skipping charts", file=sys.stderr)
        return []

    IMG_DIR.mkdir(parents=True, exist_ok=True)
    paths: list[str] = []

    scenarios = [m["scenario"] for m in meds]
    nnz = [_i(m, "n_interactions") for m in meds]
    duration = [_f(m, "duration_seconds") for m in meds]
    fetch_ms = [_f(m, "fetch_interactions_ms") + _f(m, "fetch_products_ms") for m in meds]
    build_ms = [_f(m, "build_ms") for m in meds]
    fit_ms = [_f(m, "fit_ms") for m in meds]
    save_ms = [_f(m, "save_ms") + _f(m, "popular_ms") for m in meds]
    rss = [_f(m, "process_peak_rss_mb") for m in meds]

    # 1. Duration vs interactions (log-log)
    fig, ax = plt.subplots(figsize=(7, 4.5))
    ax.plot(nnz, duration, marker="o", linewidth=2)
    for x, y, lbl in zip(nnz, duration, scenarios):
        ax.annotate(lbl, (x, y), textcoords="offset points", xytext=(6, 4), fontsize=9)
    ax.set_xscale("log")
    ax.set_yscale("log")
    ax.set_xlabel("interactions (nnz)")
    ax.set_ylabel("full retrain duration (s)")
    ax.set_title("LightFM full retrain — duration vs interactions")
    ax.grid(True, which="both", alpha=0.3)
    out = IMG_DIR / "duration_vs_nnz.png"
    fig.tight_layout()
    fig.savefig(out, dpi=130)
    plt.close(fig)
    paths.append(out.name)

    # 2. Phase breakdown stacked bars
    fig, ax = plt.subplots(figsize=(7, 4.5))
    x = list(range(len(scenarios)))
    bottoms = [0.0] * len(scenarios)
    for label, series, color in [
        ("fetch", fetch_ms, "#5B8FF9"),
        ("build", build_ms, "#5AD8A6"),
        ("fit",   fit_ms,   "#F6BD16"),
        ("save+popular", save_ms, "#E8684A"),
    ]:
        ax.bar(x, series, bottom=bottoms, label=label, color=color)
        bottoms = [b + s for b, s in zip(bottoms, series)]
    ax.set_xticks(x)
    ax.set_xticklabels([f"{s}\n({n:,} nnz)" for s, n in zip(scenarios, nnz)], fontsize=8)
    ax.set_ylabel("duration (ms)")
    ax.set_title("Time per phase, per scenario")
    ax.legend()
    ax.grid(True, axis="y", alpha=0.3)
    out = IMG_DIR / "phases_stacked.png"
    fig.tight_layout()
    fig.savefig(out, dpi=130)
    plt.close(fig)
    paths.append(out.name)

    # 3. Peak RSS vs interactions
    fig, ax = plt.subplots(figsize=(7, 4.5))
    ax.plot(nnz, rss, marker="s", color="#E8684A", linewidth=2)
    for xv, yv, lbl in zip(nnz, rss, scenarios):
        ax.annotate(lbl, (xv, yv), textcoords="offset points", xytext=(6, 4), fontsize=9)
    ax.set_xscale("log")
    ax.set_xlabel("interactions (nnz)")
    ax.set_ylabel("peak process RSS (MB)")
    ax.set_title("Memory footprint vs interactions")
    ax.grid(True, which="both", alpha=0.3)
    out = IMG_DIR / "rss_vs_nnz.png"
    fig.tight_layout()
    fig.savefig(out, dpi=130)
    plt.close(fig)
    paths.append(out.name)

    return paths


def render_table(meds: list[dict]) -> str:
    header = (
        "| scenario | users | items | nnz | duration s | fetch ms | build ms | "
        "fit ms | save ms | RSS MB |\n"
        "|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|\n"
    )

    body_lines = []
    for m in meds:
        body_lines.append(
            "| {scen} | {u} | {i} | {n:,} | {dur:.2f} | {fetch:.0f} | {build:.0f} "
            "| {fit:.0f} | {save:.0f} | {rss:.0f} |".format(
                scen=m["scenario"],
                u=_i(m, "n_users"),
                i=_i(m, "n_items"),
                n=_i(m, "n_interactions"),
                dur=_f(m, "duration_seconds"),
                fetch=_f(m, "fetch_interactions_ms") + _f(m, "fetch_products_ms"),
                build=_f(m, "build_ms"),
                fit=_f(m, "fit_ms"),
                save=_f(m, "save_ms") + _f(m, "popular_ms"),
                rss=_f(m, "process_peak_rss_mb"),
            )
        )

    return header + chr(10).join(body_lines) + chr(10)


def write_markdown(meds: list[dict], rows_all: list[dict], img_names: list[str], force: bool) -> int:
    table = render_table(meds)
    img_md = "\n".join(f"![]({IMG_DIR.name}/{name})\n" for name in img_names)
    block = f"""{TABLE_BEGIN}

Источник: `{CSV_PATH.relative_to(ROOT)}` ({len(rows_all)} прогонов по {len(meds)} сценариям).
Каждая строка — **медиана** прогонов сценария по `duration_seconds`.

{table}
`fetch ms` = `fetch_interactions_ms + fetch_products_ms`
`save ms`  = `save_ms + popular_ms`

{img_md}
{TABLE_END}"""

    if MD_PATH.exists():
        existing = MD_PATH.read_text()
        if TABLE_BEGIN in existing and TABLE_END in existing:
            head = existing[: existing.index(TABLE_BEGIN)]
            tail = existing[existing.index(TABLE_END) + len(TABLE_END) :]
            MD_PATH.write_text(head + block + tail)
            print(f"Updated generated block in {MD_PATH}")
            return 0
        if not force:
            sys.stderr.write(
                f"{MD_PATH} has no {TABLE_BEGIN!r} markers.\n"
                "Refusing to overwrite hand-written analysis. Add the markers around\n"
                "the results table, or pass --force to replace the whole file.\n"
            )
            return 2

    MD_PATH.write_text(f"# Recommendation model — load test\n\n{block}\n")
    print(f"Wrote {MD_PATH}")
    return 0


def main() -> int:
    global CSV_PATH

    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument("--csv", default=str(CSV_PATH), help="results CSV to render")
    ap.add_argument("--force", action="store_true",
                    help="replace the whole markdown file even without markers")
    args = ap.parse_args()
    CSV_PATH = Path(args.csv).resolve()

    if not CSV_PATH.exists():
        sys.stderr.write(f"No CSV at {CSV_PATH}. Run scripts/benchmark_recs.py first.\n")
        return 2
    with open(CSV_PATH) as f:
        rows = list(csv.DictReader(f))
    if not rows:
        sys.stderr.write("CSV has no rows.\n")
        return 2
    meds = median_by_scenario(rows)
    imgs = make_charts(meds)
    return write_markdown(meds, rows, imgs, args.force)


if __name__ == "__main__":
    sys.exit(main())
