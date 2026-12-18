import logging
import resource
import sys
import time
import tracemalloc
from typing import Any

import numpy as np
from lightfm import LightFM
from scipy.sparse import coo_matrix, csr_matrix

from app.config import settings
from app.services.data_fetcher import data_fetcher
from app.services.interaction_buffer import interaction_buffer
from app.services.model_store import model_store
from app.services.cache_invalidator import flush_laravel_recommendation_cache


def _peak_rss_mb() -> float:
    """Return peak resident set size in MB (process-wide, monotonic non-decreasing).

    macOS reports ru_maxrss in bytes; Linux reports it in kilobytes.
    """
    rss = resource.getrusage(resource.RUSAGE_SELF).ru_maxrss
    divisor = 1024 * 1024 if sys.platform == "darwin" else 1024
    return round(rss / divisor, 1)

logger = logging.getLogger(__name__)


def _build_mappings(
    interactions: list[dict[str, Any]],
    products: list[dict[str, Any]],
) -> dict[str, Any]:
    """Build ID mappings between real IDs and internal LightFM indices."""
    # Collect all unique user and product IDs
    user_ids = sorted({int(r["customer_id"]) for r in interactions})
    product_ids_from_interactions = {int(r["product_id"]) for r in interactions}
    product_ids_from_catalog = {int(p["id"]) for p in products}
    product_ids = sorted(product_ids_from_interactions | product_ids_from_catalog)

    # Collect all category IDs for item features
    category_ids = set()
    for p in products:
        for cid in p.get("category_ids", []):
            category_ids.add(int(cid))
    category_ids = sorted(category_ids)

    user_to_idx = {uid: idx for idx, uid in enumerate(user_ids)}
    product_to_idx = {pid: idx for idx, pid in enumerate(product_ids)}
    category_to_idx = {cid: idx for idx, cid in enumerate(category_ids)}

    return {
        "user_ids": user_ids,
        "product_ids": product_ids,
        "category_ids": category_ids,
        "user_to_idx": user_to_idx,
        "product_to_idx": product_to_idx,
        "category_to_idx": category_to_idx,
    }


def _build_interaction_matrix(
    interactions: list[dict[str, Any]],
    mappings: dict[str, Any],
) -> coo_matrix:
    """Build sparse user-item interaction matrix with weights."""
    user_to_idx = mappings["user_to_idx"]
    product_to_idx = mappings["product_to_idx"]

    rows, cols, weights = [], [], []
    for r in interactions:
        uid = int(r["customer_id"])
        pid = int(r["product_id"])
        weight = float(r["weight"])

        if uid in user_to_idx and pid in product_to_idx:
            rows.append(user_to_idx[uid])
            cols.append(product_to_idx[pid])
            weights.append(max(weight, 0.0))  # LightFM needs non-negative weights

    n_users = len(mappings["user_ids"])
    n_items = len(mappings["product_ids"])

    return coo_matrix(
        (np.array(weights, dtype=np.float32), (np.array(rows), np.array(cols))),
        shape=(n_users, n_items),
    )


def _build_item_features(
    products: list[dict[str, Any]],
    mappings: dict[str, Any],
) -> csr_matrix | None:
    """Build item features matrix from product categories."""
    product_to_idx = mappings["product_to_idx"]
    category_to_idx = mappings["category_to_idx"]

    if not category_to_idx:
        return None

    n_items = len(mappings["product_ids"])
    n_features = n_items + len(mappings["category_ids"])  # identity + category features

    rows, cols, data = [], [], []

    # Identity features (each item is its own feature)
    for idx in range(n_items):
        rows.append(idx)
        cols.append(idx)
        data.append(1.0)

    # Category features
    for p in products:
        pid = int(p["id"])
        if pid not in product_to_idx:
            continue
        item_idx = product_to_idx[pid]
        for cid in p.get("category_ids", []):
            cid = int(cid)
            if cid in category_to_idx:
                rows.append(item_idx)
                cols.append(n_items + category_to_idx[cid])
                data.append(1.0)

    return csr_matrix(
        (np.array(data, dtype=np.float32), (np.array(rows), np.array(cols))),
        shape=(n_items, n_features),
    )


def _compute_popular_items(
    interactions: list[dict[str, Any]],
    top_n: int = 50,
) -> list[int]:
    """Compute globally popular items by total interaction weight."""
    item_weights: dict[int, float] = {}
    for r in interactions:
        pid = int(r["product_id"])
        weight = float(r["weight"])
        item_weights[pid] = item_weights.get(pid, 0.0) + weight

    sorted_items = sorted(item_weights.items(), key=lambda x: x[1], reverse=True)
    return [pid for pid, _ in sorted_items[:top_n]]


def train_model() -> dict[str, Any]:
    """Full retrain: fetch all data from API, build model from scratch."""
    tracemalloc.start()
    start = time.time()
    phase: dict[str, float] = {}

    logger.info("Fetching interactions from API...")
    t0 = time.time()
    interactions = data_fetcher.fetch_interactions()
    phase["fetch_interactions_ms"] = round((time.time() - t0) * 1000, 1)
    if not interactions:
        tracemalloc.stop()
        raise ValueError("No interactions found — cannot train model")

    logger.info("Fetching products...")
    t0 = time.time()
    products = data_fetcher.fetch_products()
    phase["fetch_products_ms"] = round((time.time() - t0) * 1000, 1)

    # Build matrices
    logger.info("Building mappings and matrices...")
    t0 = time.time()
    mappings = _build_mappings(interactions, products)
    interaction_matrix = _build_interaction_matrix(interactions, mappings)
    item_features = _build_item_features(products, mappings)
    phase["build_ms"] = round((time.time() - t0) * 1000, 1)

    n_users = len(mappings["user_ids"])
    n_items = len(mappings["product_ids"])
    n_interactions = interaction_matrix.nnz

    logger.info(f"Matrix: {n_users} users x {n_items} items, {n_interactions} interactions")

    # Train model
    logger.info("Training LightFM model (loss=warp)...")
    model = LightFM(
        no_components=64,
        loss="warp",
        learning_rate=0.05,
        item_alpha=1e-6,
        user_alpha=1e-6,
        max_sampled=10,
    )
    t0 = time.time()
    model.fit(
        interaction_matrix,
        item_features=item_features,
        epochs=30,
        num_threads=settings.num_threads,
        verbose=True,
    )
    phase["fit_ms"] = round((time.time() - t0) * 1000, 1)

    # Compute popular items for fallback
    t0 = time.time()
    popular_items = _compute_popular_items(interactions)
    phase["popular_ms"] = round((time.time() - t0) * 1000, 1)

    # Save
    metadata = {
        "n_users": n_users,
        "n_items": n_items,
        "n_interactions": n_interactions,
        "n_categories": len(mappings["category_ids"]),
        "popular_items": popular_items,
    }
    t0 = time.time()
    model_store.save(model, mappings, item_features, metadata)
    phase["save_ms"] = round((time.time() - t0) * 1000, 1)

    # Invalidate Laravel recommendation cache so users see fresh results
    flush_laravel_recommendation_cache()

    # Drain buffer so buffered events don't trigger an unnecessary partial fit
    # (full retrain already includes all data from the DB)
    interaction_buffer.drain()

    duration = round(time.time() - start, 2)
    _, tm_peak = tracemalloc.get_traced_memory()
    tracemalloc.stop()
    logger.info(f"Full retrain completed in {duration}s")

    return {
        "n_users": n_users,
        "n_items": n_items,
        "n_interactions": n_interactions,
        "n_categories": len(mappings["category_ids"]),
        "duration_seconds": duration,
        "mode": "full",
        **phase,
        "tracemalloc_peak_mb": round(tm_peak / (1024 * 1024), 1),
        "process_peak_rss_mb": _peak_rss_mb(),
    }


def partial_fit_from_buffer() -> dict[str, Any] | None:
    """Drain the Kafka buffer and do a partial or full retrain.

    - If all user/product IDs in the buffer are already known to the model
      → fit_partial() on just the new interactions (fast, ~seconds).
    - If there are new IDs → full retrain (slower, but includes everything).
    - If no model is loaded yet → full retrain.

    Returns training stats dict, or None if the buffer was empty.
    """
    buffered = interaction_buffer.drain()
    if not buffered:
        return None

    # No model yet — need full retrain
    if not model_store.is_loaded:
        logger.info("No model loaded — falling back to full retrain")
        return train_model()

    mappings = model_store.mappings
    user_to_idx = mappings["user_to_idx"]
    product_to_idx = mappings["product_to_idx"]

    # Check if all IDs are known
    has_new_ids = False
    for event in buffered:
        if int(event["customer_id"]) not in user_to_idx:
            has_new_ids = True
            break
        if int(event["product_id"]) not in product_to_idx:
            has_new_ids = True
            break

    if has_new_ids:
        logger.info(
            f"Buffer has {len(buffered)} events with new user/product IDs "
            "— falling back to full retrain"
        )
        return train_model()

    # All IDs known — partial fit
    tracemalloc.start()
    start = time.time()
    phase: dict[str, float] = {}
    logger.info(f"Partial fit on {len(buffered)} buffered interactions")

    t0 = time.time()
    interaction_matrix = _build_interaction_matrix(buffered, mappings)
    phase["build_ms"] = round((time.time() - t0) * 1000, 1)

    t0 = time.time()
    model_store.model.fit_partial(
        interaction_matrix,
        item_features=model_store.item_features,
        epochs=10,
        num_threads=settings.num_threads,
        verbose=False,
    )
    phase["fit_ms"] = round((time.time() - t0) * 1000, 1)

    # Update popular items with new data
    t0 = time.time()
    all_interactions = data_fetcher.fetch_interactions()
    phase["fetch_interactions_ms"] = round((time.time() - t0) * 1000, 1)

    popular_items = _compute_popular_items(all_interactions)
    model_store.metadata["popular_items"] = popular_items
    model_store.metadata["n_interactions"] += interaction_matrix.nnz

    # Persist updated model
    t0 = time.time()
    model_store.save(
        model_store.model,
        mappings,
        model_store.item_features,
        model_store.metadata,
    )
    phase["save_ms"] = round((time.time() - t0) * 1000, 1)

    # Invalidate Laravel recommendation cache so users see fresh results
    flush_laravel_recommendation_cache()

    duration = round(time.time() - start, 2)
    _, tm_peak = tracemalloc.get_traced_memory()
    tracemalloc.stop()
    logger.info(f"Partial fit completed in {duration}s")

    return {
        "n_new_interactions": interaction_matrix.nnz,
        "duration_seconds": duration,
        "mode": "partial",
        **phase,
        "tracemalloc_peak_mb": round(tm_peak / (1024 * 1024), 1),
        "process_peak_rss_mb": _peak_rss_mb(),
    }
